<?php
/**
 * Cron Plan Reminders — AgendlyApp / JJCreators
 *
 * Compatible con PHP 5.6 y PHP 8.4.
 *
 * Este script automatiza el envío de recordatorios preventivos y urgentes de vencimiento de planes:
 * - 7 días antes (09:00 AM) -> Correo + WhatsApp (Preventivo)
 * - 3 días antes (10:00 AM) -> Correo + WhatsApp (Urgente)
 * - Día de expiración (08:30 AM) -> Correo + WhatsApp (Urgente / Último Día)
 *
 * Ejecutar mediante cron en cPanel:
 * Comando: php /home/usuario/public_html/SistemaDeGestion/php/notifications/cron_plan_reminders.php
 * Frecuencia recomendada: Cada 10 o 30 minutos.
 */

// Permitir ejecución por línea de comandos (CLI) o vía HTTP con una clave
if (php_sapi_name() !== 'cli' && !isset($_GET['cron_key'])) {
    http_response_code(403);
    echo "Acceso denegado.";
    exit;
}

// Inclusión de archivos de configuración y librerías
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../plan_guard.php';
require_once __DIR__ . '/../../librerias/whatsapp/envioWhatsapp.php';

// Ajustar Zona Horaria si está definida en la configuración
if (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '' && function_exists('date_default_timezone_set')) {
    @date_default_timezone_set(APP_TIMEZONE);
}

$db = getDBConnection();
if (!$db) {
    log_plan_cron("ERROR: No se pudo conectar a la base de datos.");
    exit;
}

log_plan_cron("=== Inicio de ejecución de recordatorios de planes ===");

try {
    $hoyYmd = date('Y-m-d');
    $horaActual = date('H:i');
    log_plan_cron("Fecha actual: " . $hoyYmd . " | Hora actual: " . $horaActual);

    // Obtener todas las empresas que no estén desactivadas
    $stmt = $db->query("
        SELECT id, nombre_empresa, plan, estado_plan, expiracion_prueba, fecha_fin_plan, correo 
        FROM empresas 
        WHERE estado_plan <> 'desactivado'
    ");
    $empresas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($empresas) === 0) {
        log_plan_cron("No se encontraron empresas activas para procesar.");
        exit;
    }

    log_plan_cron("Procesando " . count($empresas) . " empresas...");

    foreach ($empresas as $empresa) {
        $plan = $empresa['plan'];
        
        // Determinar fecha de expiración según el plan
        $fechaVenc = null;
        if ($plan === 'inicio_gratis') {
            $fechaVenc = $empresa['expiracion_prueba'];
        } else {
            $fechaVenc = $empresa['fecha_fin_plan'];
        }

        if (empty($fechaVenc)) {
            continue;
        }

        // Normalizar fechas y obtener la diferencia en días
        $fechaVencYmd = date('Y-m-d', strtotime($fechaVenc));
        $diffSeconds = strtotime($fechaVencYmd) - strtotime($hoyYmd);
        $diffDays = (int) round($diffSeconds / 86400);

        // Mapear los hitos (milestones) de envío de recordatorios
        $milestone = null;
        $horaIdeal = '';
        if ($diffDays === 7) {
            $milestone = 7;
            $horaIdeal = '09:00';
        } elseif ($diffDays === 3) {
            $milestone = 3;
            $horaIdeal = '10:00';
        } elseif ($diffDays === 0) {
            $milestone = 0;
            $horaIdeal = '08:30';
        }

        // Si no coincide con ningún hito, saltar
        if ($milestone === null) {
            continue;
        }

        // Comprobar si ya pasó la hora ideal para el envío del hito correspondiente
        if ($horaActual < $horaIdeal) {
            log_plan_cron("Empresa #{$empresa['id']} ({$empresa['nombre_empresa']}): Hito de {$milestone} días califica para hoy, pero aún no es la hora ideal ({$horaIdeal}). Saltando por ahora.");
            continue;
        }

        // Validar si ya se envió el recordatorio exitosamente para este hito y fecha de vencimiento
        $stmtCheck = $db->prepare("
            SELECT id 
            FROM recordatorios_planes_enviados 
            WHERE empresa_id = :empresa_id 
              AND fecha_vencimiento = :venc 
              AND dias_antes = :dias 
              AND estado = 'exitoso'
            LIMIT 1
        ");
        $stmtCheck->execute(array(
            ':empresa_id' => $empresa['id'],
            ':venc' => $fechaVencYmd . ' 00:00:00',
            ':dias' => $milestone
        ));
        
        if ($stmtCheck->fetch()) {
            // Ya fue enviado exitosamente en una corrida anterior
            continue;
        }

        log_plan_cron("Empresa #{$empresa['id']} ({$empresa['nombre_empresa']}): Preparando recordatorio de {$milestone} días antes (Expiración: {$fechaVencYmd}).");

        // 1. Obtener datos del usuario administrador de la empresa
        $stmtAdmin = $db->prepare("
            SELECT id, nombre, apellido, correo, telefono 
            FROM usuarios 
            WHERE empresa_id = :empresa_id 
              AND perfil IN ('administrador', 'superadmin') 
              AND estado = 'activo' 
            ORDER BY id ASC 
            LIMIT 1
        ");
        $stmtAdmin->execute(array(':empresa_id' => $empresa['id']));
        $admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

        $nombreUsuario = '';
        $emailDestino = '';
        $telefonoDestino = '';

        if ($admin) {
            $nombreUsuario = trim((string)$admin['nombre'] . ' ' . (string)$admin['apellido']);
            if ($nombreUsuario === '') {
                $nombreUsuario = $admin['nombre'];
            }
            $emailDestino = $admin['correo'];
            $telefonoDestino = $admin['telefono'];
        }

        // Fallbacks si no se encuentra usuario administrador activo o datos incompletos
        if (empty($nombreUsuario)) {
            $nombreUsuario = $empresa['nombre_empresa'];
        }
        if (empty($emailDestino)) {
            $emailDestino = $empresa['correo'];
        }

        $fechaExpFormat = date('d/m/Y', strtotime($fechaVenc));

        $emailSent = false;
        $waSent = false;

        // 2. Enviar Correo Electrónico
        if (!empty($emailDestino) && filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
            $emailSent = sendPlanReminderEmail($nombreUsuario, $fechaExpFormat, $milestone, $emailDestino);
        } else {
            log_plan_cron("  Empresa #{$empresa['id']}: No se pudo enviar correo por no contar con un destinatario válido.");
        }

        // 3. Enviar WhatsApp (Evolution API)
        if (!empty($telefonoDestino)) {
            $waSent = sendPlanReminderWhatsApp($nombreUsuario, $fechaExpFormat, $milestone, $telefonoDestino);
            if ($waSent) {
                // Registrar el incremento del contador de la empresa
                incrementWhatsAppCounter($db, $empresa['id'], isset($admin['id']) ? $admin['id'] : null);
            }
        } else {
            log_plan_cron("  Empresa #{$empresa['id']}: No se pudo enviar WhatsApp por no contar con un teléfono válido.");
        }

        // 4. Registrar estado en la base de datos
        $estado = ($emailSent || $waSent) ? 'exitoso' : 'fallido';
        $canal = 'ambos';
        if ($emailSent && !$waSent) {
            $canal = 'correo';
        } elseif (!$emailSent && $waSent) {
            $canal = 'whatsapp';
        }

        $stmtInsert = $db->prepare("
            INSERT INTO recordatorios_planes_enviados (empresa_id, plan, fecha_vencimiento, dias_antes, canal, estado, fecha_envio)
            VALUES (:empresa_id, :plan, :venc, :dias, :canal, :estado, NOW())
            ON DUPLICATE KEY UPDATE estado = :estado2, canal = :canal2, fecha_envio = NOW()
        ");
        $stmtInsert->execute(array(
            ':empresa_id' => $empresa['id'],
            ':plan' => $plan,
            ':venc' => $fechaVencYmd . ' 00:00:00',
            ':dias' => $milestone,
            ':canal' => $canal,
            ':estado' => $estado,
            ':canal2' => $canal,
            ':estado2' => $estado
        ));

        log_plan_cron("Hito {$milestone} días finalizado para Empresa #{$empresa['id']} ({$empresa['nombre_empresa']}). Resultado: " . strtoupper($estado) . " (Canal: {$canal})");
    }

} catch (Exception $e) {
    log_plan_cron("ERROR GENERAL DEL CRON: " . $e->getMessage());
}

log_plan_cron("=== Fin de ejecución de recordatorios de planes ===\n");

// =========================================================================
// FUNCIONES DE ENVÍO DE EMAIL
// =========================================================================

/**
 * Envía el correo utilizando el motor inteligente sendEmailSmart de PHPMailer / Legacy / mail()
 */
function sendPlanReminderEmail($nombreUsuario, $fechaExpiracion, $diasAntes, $emailDestino) {
    $subject = '';
    $bodyText = '';

    if ($diasAntes === 7) {
        $subject = "{$nombreUsuario}, tu plan en JJCreators está por vencer ⏳";
        $bodyText = "Hola, {$nombreUsuario}.<br><br>
Te saludamos desde JJCreators. Esperamos que estés disfrutando al máximo de nuestras herramientas y servicios.<br><br>
Queremos recordarte que tu plan actual vencerá el próximo <strong>{$fechaExpiracion}</strong>. Para evitar cualquier interrupción en tu cuenta o la suspensión del servicio, te invitamos a gestionar tu renovación con tiempo.<br><br>
Para renovar, por favor ponte en contacto con nuestro equipo de atención escribiendo a <strong>ventas@bddcomando.net</strong> o respondiendo directamente a este correo para indicarte los métodos de pago disponibles.<br><br>
¡Estamos listos para ayudarte a continuar con nosotros!<br><br>
Atentamente,<br>
El equipo de JJCreators";
    } else {
        // 3 días o día de expiración (0 días)
        $subject = "⚠️ ¡Últimos días! Renueva tu acceso en JJCreators";
        $bodyText = "Hola, {$nombreUsuario}.<br><br>
Te escribimos de parte del equipo de JJCreators para recordarte que tu plan expira el <strong>{$fechaExpiracion}</strong> (o hoy mismo si ya es la fecha límite).<br><br>
Para no perder el acceso a tus herramientas y datos guardados, es necesario coordinar tu renovación a la brevedad. Ponte en contacto directo con nosotros escribiendo a <strong>ventas@bddcomando.net</strong>.<br><br>
Si ya realizaste tu pago o estás en proceso de transferencia, por favor envíanos el comprobante por esta misma vía para procesar tu activación de inmediato.<br><br>
Saludos cordiales,<br>
El equipo de JJCreators";
    }

    // Encapsular en una plantilla HTML Premium de JJCreators
    $htmlBody = "
<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>JJCreators</title>
</head>
<body style='margin: 0; padding: 0; background-color: #F4F6FB; font-family: Arial, sans-serif; color: #1E293B;'>
    <table align='center' border='0' cellpadding='0' cellspacing='0' width='100%' style='max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 16px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05); overflow: hidden; margin-top: 40px; margin-bottom: 40px;'>
        <tr>
            <td style='padding: 30px 40px; background: linear-gradient(135deg, #1E1B4B 0%, #312E81 100%); text-align: center;'>
                <h1 style='margin: 0; color: #ffffff; font-size: 24px; font-weight: bold; letter-spacing: 0.5px;'>JJCreators</h1>
            </td>
        </tr>
        <tr>
            <td style='padding: 40px; font-size: 16px; line-height: 1.6; color: #334155;'>
                {$bodyText}
            </td>
        </tr>
        <tr>
            <td style='padding: 20px 40px; background-color: #F8FAFC; border-top: 1px solid #E2E8F0; text-align: center; font-size: 12px; color: #64748B;'>
                Este es un mensaje automático enviado por el sistema de gestión de JJCreators.<br>
                Por favor, no responda directamente a este correo automático.
            </td>
        </tr>
    </table>
</body>
</html>";

    $result = sendPlanEmailSmart($emailDestino, $subject, $htmlBody);
    if ($result['success']) {
        log_plan_cron("  [EMAIL] Enviado exitosamente a {$emailDestino}.");
        return true;
    } else {
        log_plan_cron("  [EMAIL] Falló el envío a {$emailDestino}. Error: " . $result['error']);
        return false;
    }
}

/**
 * Intento inteligente de envío de correo en tres capas para asegurar el funcionamiento en cualquier hosting
 */
function sendPlanEmailSmart($to, $subject, $body) {
    // Capa 1: PHPMailer del Vendor moderno (si está disponible)
    if (!empty(SMTP_HOST) && !empty(SMTP_USER)) {
        $vendorResult = sendPlanEmailViaVendor($to, $subject, $body);
        if ($vendorResult['success']) {
            return $vendorResult;
        }
    }

    // Capa 2: PHPMailer Legacy del proyecto (si está disponible)
    $legacyResult = sendPlanEmailViaLegacy($to, $subject, $body);
    if ($legacyResult['success']) {
        return $legacyResult;
    }

    // Capa 3: mail() nativo de PHP
    $mailResult = sendPlanEmailViaMail($to, $subject, $body);
    if ($mailResult['success']) {
        return $mailResult;
    }

    return array('success' => false, 'error' => $legacyResult['error'] . ' | ' . $mailResult['error']);
}

function sendPlanEmailViaVendor($to, $subject, $body) {
    $phpmailerPath = __DIR__ . '/../../vendor/PHPMailer/PHPMailer.php';
    if (!file_exists($phpmailerPath)) {
        return array('success' => false, 'error' => 'PHPMailer vendor no encontrado.');
    }

    require_once $phpmailerPath;
    require_once __DIR__ . '/../../vendor/PHPMailer/SMTP.php';
    require_once __DIR__ . '/../../vendor/PHPMailer/Exception.php';

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((SMTP_FROM !== '' ? SMTP_FROM : SMTP_USER), SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
        return array('success' => true, 'error' => '');
    } catch (Exception $e) {
        return array('success' => false, 'error' => 'Vendor PHPMailer: ' . $e->getMessage());
    }
}

function sendPlanEmailViaLegacy($to, $subject, $body) {
    $correoDir = dirname(__FILE__) . '/../../librerias/correo';
    $classPhpMailer = $correoDir . '/class.phpmailer.php';
    $classSmtp = $correoDir . '/class.smtp.php';
    $functionsMail = $correoDir . '/fns_mail.php';

    if (!file_exists($classPhpMailer) || !file_exists($classSmtp) || !file_exists($functionsMail)) {
        return array('success' => false, 'error' => 'Mailer legacy no encontrado.');
    }

    ob_start();
    require_once $classSmtp;
    require_once $classPhpMailer;
    require_once $functionsMail;

    if (!function_exists('enviar_mail')) {
        ob_end_clean();
        return array('success' => false, 'error' => 'Funcion enviar_mail no disponible.');
    }

    $dest = array('Principal' => $to);

    $fromEmail = '';
    if (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') {
        $fromEmail = trim((string) SMTP_FROM);
    } elseif (defined('SMTP_USER') && trim((string) SMTP_USER) !== '') {
        $fromEmail = trim((string) SMTP_USER);
    } else {
        $fromEmail = 'agendamiento@bddcomando.net';
    }

    $de = array();
    $de[defined('SITE_NAME') ? SITE_NAME : 'Sistema'] = $fromEmail;

    $ok = enviar_mail($de, $dest, normalizePlanEmailSubject($subject), $body);
    ob_end_clean();

    if ($ok) {
        return array('success' => true, 'error' => '');
    }
    return array('success' => false, 'error' => 'Fallo envio por mailer legacy.');
}

function sendPlanEmailViaMail($to, $subject, $body) {
    $fromName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'JJCreators';
    $fromEmail = '';
    if (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') {
        $fromEmail = trim((string) SMTP_FROM);
    } elseif (defined('SMTP_USER') && trim((string) SMTP_USER) !== '') {
        $fromEmail = trim((string) SMTP_USER);
    } else {
        $fromEmail = 'ventas@bddcomando.net';
    }

    $headers = "From: " . $fromName . " <" . $fromEmail . ">\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

    $ok = @mail($to, normalizePlanEmailSubject($subject), $body, $headers);
    if ($ok) {
        return array('success' => true, 'error' => '');
    }
    return array('success' => false, 'error' => 'mail() devolvio false.');
}

function normalizePlanEmailSubject($subject) {
    $subject = (string) $subject;
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

// =========================================================================
// FUNCIONES DE ENVÍO DE WHATSAPP
// =========================================================================

/**
 * Envía el mensaje de WhatsApp a través del endpoint Evolution API
 */
function sendPlanReminderWhatsApp($nombreUsuario, $fechaExpiracion, $diasAntes, $telefonoDestino) {
    $textoMsg = '';

    if ($diasAntes === 7) {
        $textoMsg = "Hola, *{$nombreUsuario}*. 👋 Te saludamos de parte del equipo de *JJCreators*. \n\nQueremos recordarte con tiempo que tu plan actual vencerá el próximo *{$fechaExpiracion}*. Para evitar interrupciones en tu servicio, puedes coordinar tu renovación desde ya escribiendo a *ventas@bddcomando.net* o respondiendo directamente a este mensaje. \n\n¡Que tengas un excelente día! 😊";
    } elseif ($diasAntes === 3) {
        $textoMsg = "Hola, *{$nombreUsuario}*. 👋 Te saludamos de parte del equipo de *JJCreators*. \n\nTe recordamos que tu plan está próximo a vencer este *{$fechaExpiracion}*. Para evitar cortes en tu servicio y coordinar los detalles de tu renovación, por favor ponte en contacto con nosotros escribiendo a *ventas@bddcomando.net* o respondiendo directamente a este mensaje. ¡Estamos atentos! 👍";
    } else {
        // Día de expiración (0 días)
        $textoMsg = "Hola, *{$nombreUsuario}*. ⚠️ Tu plan en *JJCreators* vence *hoy mismo*. \n\nPara no perder el acceso a tus herramientas y datos guardados, recuerda que debes reportar tu renovación. Ponte en contacto de inmediato escribiendo a *ventas@bddcomando.net* o escríbenos por este chat para indicarte las cuentas disponibles. \n\n¡Evita la suspensión de tu cuenta hoy! ⏳";
    }

    $res = enviarWhatsappTexto($telefonoDestino, $textoMsg);
    if (isset($res['success']) && $res['success']) {
        log_plan_cron("  [WHATSAPP] Enviado exitosamente a {$telefonoDestino}.");
        return true;
    } else {
        $err = isset($res['error']) ? (string)$res['error'] : 'Error desconocido';
        log_plan_cron("  [WHATSAPP] Falló el envío a {$telefonoDestino}. Error: {$err}");
        return false;
    }
}

// =========================================================================
// LOGS Y AUDITORÍA
// =========================================================================

function log_plan_cron($message) {
    $logFile = __DIR__ . '/../../logs/cron_plan_reminders.log';
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $ts = date('Y-m-d H:i:s');
    $line = '[' . $ts . '] ' . $message . "\n";
    
    $fh = @fopen($logFile, 'ab');
    if ($fh) {
        @fwrite($fh, $line);
        if (function_exists('fflush')) {
            @fflush($fh);
        }
        @fclose($fh);
    } else {
        @error_log('[plan_cron] ' . $message);
    }
    
    // Imprimir también si se ejecuta de forma interactiva
    if (php_sapi_name() === 'cli') {
        echo $line;
    }
}
?>
