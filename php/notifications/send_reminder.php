<?php
/**
 * Send Reminder — AgendlyApp
 * Cron job script: ejecutar cada 5 minutos desde el hosting
 * 
 * Configurar en cPanel > Cron Jobs:
 * Comando: php /home/usuario/public_html/SistemaDeGestion/php/notifications/send_reminder.php
 * Frecuencia: cada 5 minutos.
 * 
 * Este script:
 * 1. Busca notificaciones pendientes cuya fecha_envio <= ahora
 * 2. Envía por correo (PHPMailer/mail)
 * 3. Envía por WhatsApp (GoHighLevel webhook)
 * 4. Marca como enviada o gestiona repeticiones
 */

// Allow CLI execution only (or cron)
if (php_sapi_name() !== 'cli' && !isset($_GET['cron_key'])) {
    // Simple security: require a key if called via HTTP
    http_response_code(403);
    echo "Acceso denegado.";
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/reminder_fecha_envio.php';
require_once __DIR__ . '/../../librerias/whatsapp/plantillas_whatsapp.php';

if (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '' && function_exists('date_default_timezone_set')) {
    date_default_timezone_set(APP_TIMEZONE);
}

$db = getDBConnection();
if (!$db) {
    log_cron("ERROR: No se pudo conectar a la BD.");
    exit;
}

$mysqlTzName = (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '') ? trim((string) APP_TIMEZONE) : 'America/Santiago';
try {
    $db->exec('SET time_zone = ' . $db->quote($mysqlTzName));
} catch (Exception $e) {
    try {
        $db->exec("SET time_zone = 'America/Santiago'");
    } catch (Exception $e2) {
        try {
            $db->exec("SET time_zone = '-03:00'");
        } catch (Exception $e3) {
            log_cron('WARN: no se pudo SET time_zone en MySQL.');
        }
    }
}

log_cron("=== Inicio de ejecución de recordatorios ===");

try {
    $ahoraApp = reminder_now_app_tz_string();
    $nw = $db->query('SELECT NOW() AS t');
    $nwr = $nw ? $nw->fetch() : null;
    log_cron('Ahora APP_TZ (PHP): ' . $ahoraApp . ' | MySQL NOW(): ' . (isset($nwr['t']) ? $nwr['t'] : ''));
    $tzCron = reminder_get_datetime_zone();
    $dtVencido = new DateTime($ahoraApp, $tzCron);
    $dtVencido->modify('-6 minutes');
    $limiteEventoVencido = $dtVencido->format('Y-m-d H:i:s');

    $stmt = $db->prepare("
        SELECT n.id, n.evento_id, n.empresa_id, n.tipo, n.repetir_minutos, n.veces_enviado,
               e.nombre_evento, e.fecha, e.hora, e.descripcion, e.meeting_link,
               e.invitado_nombre, e.invitado_telefono,
               emp.nombre_empresa, emp.correo AS empresa_correo,
               u.nombre AS creador_nombre, u.apellido AS creador_apellido, u.telefono AS creador_telefono
        FROM notificaciones n
        JOIN eventos e ON n.evento_id = e.id
        JOIN empresas emp ON n.empresa_id = emp.id
        JOIN usuarios u ON e.usuario_id = u.id
        WHERE n.estado = 'pendiente'
          AND n.fecha_envio <= :ahora1
          AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) >= :limite_vencido
        ORDER BY n.fecha_envio ASC
        LIMIT 50
    ");
    $stmt->execute(array(':ahora1' => $ahoraApp, ':limite_vencido' => $limiteEventoVencido));
    $notifications = $stmt->fetchAll();

    if (count($notifications) === 0) {
        log_cron("No hay notificaciones pendientes.");
        exit;
    }

    log_cron("Encontradas " . count($notifications) . " notificaciones para enviar.");

    foreach ($notifications as $notif) {
        $sent = false;

        if ($notif['tipo'] === 'email') {
            $sent = sendEmailReminder($notif);
        } elseif ($notif['tipo'] === 'whatsapp') {
            $sent = sendWhatsAppReminder($notif);
        }

        if ($sent) {
            // Check if should repeat
            if ($notif['repetir_minutos'] > 0) {
                // Check if event hasn't passed
                $eventDateTime = $notif['fecha'] . ' ' . $notif['hora'] . ':00';
                $eventTimestamp = strtotime($eventDateTime);

                if (time() < $eventTimestamp) {
                    // Schedule next repeat
                    $nextSend = date('Y-m-d H:i:s', time() + ($notif['repetir_minutos'] * 60));

                    // Only if next send is before the event
                    if (strtotime($nextSend) < $eventTimestamp) {
                        $stmt = $db->prepare("
                            UPDATE notificaciones 
                            SET fecha_envio = :next, veces_enviado = veces_enviado + 1
                            WHERE id = :id
                        ");
                        $stmt->execute(array(':next' => $nextSend, ':id' => $notif['id']));
                        log_cron("  → Repetición programada para: $nextSend");
                        continue;
                    }
                }
            }

            // Mark as sent (misma hora civil que fecha_envio al programar; no usar NOW() de MySQL en hosting con TZ desfasada)
            $enviadaEn = reminder_now_app_tz_string();
            $stmt = $db->prepare("
                UPDATE notificaciones 
                SET estado = 'enviada', enviada_en = :env, veces_enviado = veces_enviado + 1
                WHERE id = :id
            ");
            $stmt->execute(array(':id' => $notif['id'], ':env' => $enviadaEn));
            log_cron("  ✓ Notificación #{$notif['id']} ({$notif['tipo']}) enviada.");
        } else {
            // Mark as failed
            $stmt = $db->prepare("
                UPDATE notificaciones SET estado = 'fallida', veces_enviado = veces_enviado + 1 WHERE id = :id
            ");
            $stmt->execute(array(':id' => $notif['id']));
            log_cron("  ✗ Notificación #{$notif['id']} ({$notif['tipo']}) FALLÓ.");
        }
    }

} catch (PDOException $e) {
    log_cron("ERROR PDO: " . $e->getMessage());
}

log_cron("=== Fin de ejecución ===\n");

// ==========================================
// ENVIAR EMAIL
// ==========================================
function sendEmailReminder($notif) {
    if (empty(SMTP_HOST) || empty(SMTP_USER)) {
        log_cron("  SMTP no configurado. Saltando email.");
        return false;
    }

    $to = $notif['empresa_correo'];
    $subject = "Recordatorio: " . $notif['nombre_evento'];
    $body = getReminderEmailHTML($notif);

    require_once __DIR__ . '/../helpers/mail_vendor.php';
    $vendorResult = agendly_send_email_via_vendor($to, $subject, $body, array());
    if ($vendorResult['success']) {
        return true;
    }
    if (agendly_composer_autoload()) {
        log_cron('  PHPMailer error: ' . $vendorResult['error']);
    }

    // Fallback to mail()
    $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

    return @mail($to, $subject, $body, $headers);
}

// ==========================================
// ENVIAR WHATSAPP (GoHighLevel)
// ==========================================
function sendWhatsAppReminder($notif) {
    if (empty(GHL_WEBHOOK_URL)) {
        log_cron("  GoHighLevel webhook no configurado. Saltando WhatsApp.");
        return false;
    }

    $waTexto = buildWhatsAppMensajeRecordatorio($notif, '');

    // Prepare payload for GHL webhook
    $payload = array(
        'contact_phone' => '',
        'event_name' => $notif['nombre_evento'],
        'event_date' => $notif['fecha'],
        'event_time' => $notif['hora'],
        'company_name' => $notif['nombre_empresa'],
        'message' => $waTexto
    );

    // Call GoHighLevel integration
    require_once __DIR__ . '/../integrations/gohighlevel.php';
    return sendGHLWebhook($payload);
}

// ==========================================
// EMAIL TEMPLATE
// ==========================================
function getReminderEmailHTML($notif) {
    $fecha = date('d/m/Y', strtotime($notif['fecha']));
    $hora = $notif['hora'];
    $nombre = htmlspecialchars($notif['nombre_evento']);
    $desc = htmlspecialchars(isset($notif['descripcion']) ? $notif['descripcion'] : '');
    $empresa = htmlspecialchars($notif['nombre_empresa']);

    return "
    <!DOCTYPE html>
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Inter, Arial, sans-serif; background: #F4F6FB; padding: 40px 20px;'>
        <div style='max-width: 500px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);'>
            <h1 style='color: #4F6DF5; font-size: 22px; text-align: center; margin-bottom: 8px;'>⏰ Recordatorio</h1>
            <p style='text-align: center; color: #8E92A8; margin-bottom: 30px;'>$empresa</p>
            
            <div style='background: #F8F9FE; border-radius: 12px; padding: 24px; margin-bottom: 24px;'>
                <h2 style='margin: 0 0 12px; color: #1A1D2E; font-size: 18px;'>$nombre</h2>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>📅 <strong>Fecha:</strong> $fecha</p>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>🕐 <strong>Hora:</strong> $hora</p>
                " . ($desc ? "<p style='margin: 12px 0 0; color: #8E92A8; font-size: 14px; border-top: 1px solid #E2E5F0; padding-top: 12px;'>$desc</p>" : "") . "
            </div>
            
            <p style='text-align: center; color: #8E92A8; font-size: 13px;'>Este es un recordatorio automático de AgendlyApp.</p>
        </div>
    </body>
    </html>";
}

// ==========================================
// LOGGING
// ==========================================
function log_cron($message) {
    $logFile = __DIR__ . '/../../logs/cron_reminders.log';
    $logDir = dirname($logFile);

    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND | LOCK_EX);
}
?>
