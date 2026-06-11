<?php
/**
 * Cron de recordatorios - AgendlyApp (PHP 5.3 compatible)
 *
 * Tres entradas (no mezclar responsabilidades en cPanel si prefieres claridad):
 * - cron_reminders_send_only.php     → solo enviar pendientes (cada 1–5 min).
 * - cron_reminders_autofill_2min.php → solo crear filas automaticas 2 min antes (cada 5–15 min).
 * - cron_reminders.php (este)        → por defecto solo envios; el autofill se fuerza aparte.
 *
 * Uso: php .../cron_reminders.php  o  curl .../cron_reminders.php?cron_key=...
 */

$isCronLoadOnly = (defined('CRON_REMINDERS_LOAD_ONLY_FUNCTIONS') && CRON_REMINDERS_LOAD_ONLY_FUNCTIONS);

if (!$isCronLoadOnly && php_sapi_name() !== 'cli' && !isset($_GET['cron_key'])) {
    header('HTTP/1.1 403 Forbidden');
    echo 'Acceso denegado.';
    exit;
}

// El cron no necesita sesion; config.php haria session_start y el lock del archivo de sesion puede colgar el proceso.
// No definir en modo CRON_REMINDERS_LOAD_ONLY (inclusion solo de funciones desde otro script con sesion web activa).
if (!$isCronLoadOnly && !defined('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST')) {
    define('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST', true);
}

require_once __DIR__ . '/../config.php';
// Solo en ejecucion directa del cron (no en CRON_REMINDERS_LOAD_ONLY desde agenda): liberar sesion si config la abrio.
if (!$isCronLoadOnly) {
    if (function_exists('session_status')) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
    } elseif (session_id() !== '') {
        @session_write_close();
    }
}
require_once __DIR__ . '/../helpers/reminder_fecha_envio.php';
require_once __DIR__ . '/../plan_guard.php';

// Cron CLI a menudo usa date.timezone=UTC en php.ini; sin esto date() y MySQL pueden desalinearse de APP_TIMEZONE.
if (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '' && function_exists('date_default_timezone_set')) {
    date_default_timezone_set(APP_TIMEZONE);
}

// Debug directo por URL para validar que ESTE archivo corre en hosting.
if (!$isCronLoadOnly && isset($_GET['debug']) && $_GET['debug'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $skew = (defined('APP_SERVER_CLOCK_SKEW_MINUTES')) ? (int) APP_SERVER_CLOCK_SKEW_MINUTES : 0;
    $tzDbg = reminder_get_datetime_zone();
    $dtRaw = new DateTime('now', $tzDbg);
    $tRaw = $dtRaw->format('Y-m-d H:i:s');
    $tReg = reminder_now_app_tz_string();
    echo json_encode(array(
        'ok' => true,
        'script' => 'cron_reminders.php',
        'version' => '2026-05-10-v26',
        'php_version' => phpversion(),
        'sapi' => php_sapi_name(),
        'APP_TIMEZONE' => (defined('APP_TIMEZONE') ? APP_TIMEZONE : ''),
        'date_default_timezone_get' => function_exists('date_default_timezone_get') ? date_default_timezone_get() : '',
        'time_php_default' => date('Y-m-d H:i:s'),
        'time_datetime_sin_skew' => $tRaw,
        'time_app_tz' => $tReg,
        'time_same_as_registration' => $tReg,
        'time_utc_gmt' => gmdate('Y-m-d H:i:s'),
        'APP_SERVER_CLOCK_SKEW_MINUTES' => $skew,
        'nota' => 'time_datetime_sin_skew = lo que PHP cree que es "ahora" en APP_TIMEZONE. time_app_tz aplica APP_SERVER_CLOCK_SKEW_MINUTES (por defecto -60 en Santiago): debe acercarse a tu reloj real en Chile. fecha_envio al registrar sigue usando solo fecha/hora del evento + computeReminderFechaEnvio.'
    ));
    exit;
}

require_once __DIR__ . '/../../librerias/whatsapp/envioWhatsapp.php';
require_once __DIR__ . '/../../librerias/whatsapp/plantillas_whatsapp.php';

if (!$isCronLoadOnly) {

// Debug puntual de una notificación WhatsApp (sin esperar al cron completo)
if (isset($_GET['debug_notif'])) {
    $notifId = (int) $_GET['debug_notif'];
    header('Content-Type: application/json; charset=utf-8');
    if ($notifId <= 0) {
        echo json_encode(array('ok' => false, 'error' => 'debug_notif invalido'));
        exit;
    }

    $db = getDBConnection();
    if (!$db) {
        echo json_encode(array('ok' => false, 'error' => 'No se pudo conectar a la base de datos'));
        exit;
    }
    cron_reminders_apply_mysql_timezone($db);

    try {
        $st = $db->prepare("
            SELECT
                n.id, n.evento_id, n.empresa_id, n.tipo, n.repetir_minutos, n.veces_enviado, n.fecha_envio, n.is_automatic,
                e.nombre_evento, e.fecha, e.hora, e.notif_horas, e.notif_minutos,
                e.descripcion, e.cliente_correo, e.invitado_telefono, e.meeting_link,
                u.correo AS creador_correo, u.nombre AS creador_nombre, u.apellido AS creador_apellido, u.telefono AS creador_telefono,
                emp.nombre_empresa, emp.correo AS empresa_correo
            FROM notificaciones n
            JOIN eventos e ON n.evento_id = e.id
            LEFT JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON n.empresa_id = emp.id
            WHERE n.id = :id
            LIMIT 1
        ");
        $st->execute(array(':id' => $notifId));
        $notif = $st->fetch();

        if (!$notif) {
            echo json_encode(array('ok' => false, 'error' => 'Notificacion no encontrada'));
            exit;
        }

        if ($notif['tipo'] !== 'whatsapp') {
            echo json_encode(array('ok' => false, 'error' => 'La notificacion no es tipo whatsapp', 'tipo' => $notif['tipo']));
            exit;
        }

        $nh = isset($notif['notif_horas']) ? (int) $notif['notif_horas'] : 1;
        $nm = isset($notif['notif_minutos']) ? (int) $notif['notif_minutos'] : 0;
        $expectedFe = computeReminderFechaEnvio($notif['fecha'], $notif['hora'], $nh, $nm);
        $dueNow = reminder_is_due_now($notif['fecha'], $notif['hora'], $nh, $nm);

        $res = sendReminderWhatsApp($db, $notif);
        echo json_encode(array(
            'ok' => true,
            'debug_notif' => $notifId,
            'hora_app_tz' => reminder_now_app_tz_string(),
            'hora_php_default' => date('Y-m-d H:i:s'),
            'fecha_envio_bd' => isset($notif['fecha_envio']) ? $notif['fecha_envio'] : '',
            'fecha_envio_esperada' => ($expectedFe !== false) ? $expectedFe : null,
            'reminder_due' => $dueNow,
            'result' => $res
        ));
        exit;
    } catch (Exception $e) {
        echo json_encode(array('ok' => false, 'error' => $e->getMessage()));
        exit;
    }
}

// Evita solapes: cerrojo distinto por modo (envio vs autofill) para que no se bloqueen entre si.
$cronRemindersLockFh = null;
$cronLockBasename = 'cron_reminders.lock';
if (defined('CRON_REMINDERS_SEND_ONLY') && CRON_REMINDERS_SEND_ONLY) {
    $cronLockBasename = 'cron_reminders_send.lock';
} elseif (defined('CRON_REMINDERS_AUTOFILL_ONLY') && CRON_REMINDERS_AUTOFILL_ONLY) {
    $cronLockBasename = 'cron_reminders_autofill.lock';
}
$cronRemindersLockPath = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . $cronLockBasename;
$cronRemindersLockFh = @fopen($cronRemindersLockPath, 'c+');
if (!$cronRemindersLockFh) {
    $cronRemindersLockPath = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'agendly_' . $cronLockBasename;
    $cronRemindersLockFh = @fopen($cronRemindersLockPath, 'c+');
}
if ($cronRemindersLockFh && function_exists('flock')) {
    if (!@flock($cronRemindersLockFh, LOCK_EX | LOCK_NB)) {
        log_cron_reminders('WARN: cron_reminders ya en ejecucion (cerrojo); se omite esta invocacion.');
        @fclose($cronRemindersLockFh);
        $cronRemindersLockFh = null;
        exit;
    }
    if (function_exists('register_shutdown_function')) {
        register_shutdown_function(
            function () use (&$cronRemindersLockFh) {
                if (is_resource($cronRemindersLockFh)) {
                    @flock($cronRemindersLockFh, LOCK_UN);
                    @fclose($cronRemindersLockFh);
                    $cronRemindersLockFh = null;
                }
            }
        );
    }
}

$mysqlTzName = (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '') ? trim((string) APP_TIMEZONE) : 'America/Santiago';

$cronForceAutofillInMain = false;
if (!$isCronLoadOnly) {
    if (defined('CRON_REMINDERS_RUN_AUTOFILL_IN_MAIN') && CRON_REMINDERS_RUN_AUTOFILL_IN_MAIN) {
        $cronForceAutofillInMain = true;
    } elseif (isset($_GET['run_autofill']) && $_GET['run_autofill'] === '1') {
        $cronForceAutofillInMain = true;
    }
}

$cronModeEtiqueta = 'solo-envios';
if (defined('CRON_REMINDERS_AUTOFILL_ONLY') && CRON_REMINDERS_AUTOFILL_ONLY) {
    $cronModeEtiqueta = 'solo-autofill-2min';
} elseif ($cronForceAutofillInMain) {
    $cronModeEtiqueta = 'envios+autofill';
}
log_cron_reminders('=== Inicio cron_reminders (' . $cronModeEtiqueta . ') ===');

// Evita cortes a ~30 s en socket PHP↔MySQL del hosting (2006 tras esperas largas).
if (function_exists('ini_set')) {
    @ini_set('default_socket_timeout', '120');
}
// Sin esto el cron puede colgarse indefinido (consulta/envio) y el cerrojo bloquea todas las demas invocaciones.
$cronRemindersMaxSeconds = (defined('CRON_REMINDERS_MAX_SECONDS') && (int) CRON_REMINDERS_MAX_SECONDS > 0)
    ? (int) CRON_REMINDERS_MAX_SECONDS
    : 300;
if (function_exists('set_time_limit')) {
    @set_time_limit($cronRemindersMaxSeconds);
}
if (function_exists('ini_set')) {
    @ini_set('max_execution_time', (string) $cronRemindersMaxSeconds);
}

$cronRemindersDbMaxAttempts = 3;
$cronRemindersDbAttempt = 0;
while ($cronRemindersDbAttempt < $cronRemindersDbMaxAttempts) {
    $cronRemindersDbAttempt++;
    try {
        $db = getDBConnection();
        if (!$db) {
            log_cron_reminders('ERROR: No se pudo conectar a la base de datos.');
            break;
        }
        cron_reminders_apply_mysql_timezone($db);
        cron_reminders_mysql_session_tune($db);

        // Misma referencia que al INSERT de fecha_envio (PHP + APP_TIMEZONE). NOW() en MySQL se alinea con cron_reminders_apply_mysql_timezone.
        $ahoraApp = reminder_now_app_tz_string();
        $dbNowStmt = $db->query('SELECT NOW() AS now_db');
        $dbNowRow = $dbNowStmt ? $dbNowStmt->fetch() : null;
        $nowDb = ($dbNowRow && isset($dbNowRow['now_db'])) ? $dbNowRow['now_db'] : '';
        log_cron_reminders('Ahora APP_TZ (PHP): ' . $ahoraApp . ' | MySQL NOW(): ' . $nowDb . ' (sesion ' . $mysqlTzName . ')');
        $tzCron = reminder_get_datetime_zone();
        $dtVencido = new DateTime($ahoraApp, $tzCron);
        $dtVencido->modify('-6 minutes');
        $limiteEventoVencido = $dtVencido->format('Y-m-d H:i:s');

        $fechaLimiteProg = cron_reminders_fecha_limite_eventos($ahoraApp, $tzCron);

        // Acote de fecha del evento: incluir unos dias hacia atras respecto a "hoy" civil (APP_TIMEZONE).
        // Si solo se usara e.fecha >= hoy, los pendientes de ayer quedan fuera del SELECT al cambiar el dia
        // (cron caido, cerrojo, etc.) y permanecen pendientes para siempre aunque fecha_envio ya paso.
        // Sigue acotado por e.fecha <= fecha_lim (hoy app tz + 120d) y por el UPDATE de vencidas + limite_vencido en el SELECT.
        $fechaHoyYmd = substr($ahoraApp, 0, 10);
        $dtMinVenc = new DateTime($fechaHoyYmd, $tzCron);
        $dtMinVenc->modify('-90 days');
        $fechaMinEventoVencidas = $dtMinVenc->format('Y-m-d');

        // El cron principal queda en modo solo-envios por defecto para evitar
        // que el autofill 2min bloquee el lock del proceso principal.
        $onlySend = true;
        if (defined('CRON_REMINDERS_SEND_ONLY') && CRON_REMINDERS_SEND_ONLY) {
            $onlySend = true;
        } elseif ($cronForceAutofillInMain) {
            $onlySend = false;
        }
        $onlyAutofill = (defined('CRON_REMINDERS_AUTOFILL_ONLY') && CRON_REMINDERS_AUTOFILL_ONLY);

        $autoCreated = 0;
        if (!$onlySend) {
            log_cron_reminders('Cron fase: autofill recordatorios 2 min (inicio).');
            $autoCreated = ensureAutomatic2MinuteNotifications($db, $ahoraApp, $fechaLimiteProg, $fechaHoyYmd);
            if ($autoCreated > 0) {
                log_cron_reminders('Cron autofill: filas nuevas=' . $autoCreated);
            }
            log_cron_reminders('Cron fase: autofill recordatorios 2 min (fin).');
        }

        if ($onlyAutofill) {
            log_cron_reminders('=== Fin cron_reminders (solo autofill) ===');
            exit;
        }

        // Autofill ligero para el cron de cada minuto:
        // solo asegura recordatorios automaticos de 2 min en eventos cercanos,
        // sin recorrer todo el calendario ni bloquear la fase principal de envios.
        $autoCreatedInline = ensureAutomatic2MinuteNotificationsDueSoon($db, $ahoraApp, $tzCron);
        if ($autoCreatedInline > 0) {
            log_cron_reminders('Cron autofill ligero 2min: filas nuevas=' . $autoCreatedInline);
        }

        log_cron_reminders('Cron fase: envios pendientes (UPDATE vencidas + SELECT + enviar).');

        // Limpiar pendientes vencidos con tolerancia, para no perder recordatorios si el cron corre cada 5 minutos.
        log_cron_reminders('Cron paso: preparando UPDATE notificaciones vencidas.');
        $expiredStmt = $db->prepare("
            UPDATE notificaciones n
            JOIN eventos e ON n.evento_id = e.id
            SET n.estado = 'fallida'
            WHERE n.estado = 'pendiente'
              AND e.fecha >= :fecha_min_venc
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) < :limite_vencido
        ");
        log_cron_reminders('Cron paso: ejecutando UPDATE vencidas.');
        $expiredStmt->execute(array(
            ':limite_vencido' => $limiteEventoVencido,
            ':fecha_min_venc' => $fechaMinEventoVencidas,
        ));
        $expiredCount = (int) $expiredStmt->rowCount();
        if ($expiredCount > 0) {
            log_cron_reminders('Pendientes vencidas marcadas como fallida: ' . $expiredCount);
        }
        log_cron_reminders('Cron paso: marcar vencidas listo.');

        // Pendientes, ya toca enviar (fecha_envio vs misma hora que al crear), evento aun no ocurre.
        log_cron_reminders('Cron paso: preparando SELECT notificaciones pendientes.');
        $stmt = $db->prepare("
            SELECT
                n.id, n.evento_id, n.empresa_id, n.tipo, n.repetir_minutos, n.veces_enviado, n.fecha_envio, n.is_automatic,
                e.nombre_evento, e.fecha, e.hora, e.notif_horas, e.notif_minutos,
                e.descripcion, e.cliente_correo, e.invitado_telefono, e.meeting_link,
                u.correo AS creador_correo, u.nombre AS creador_nombre, u.apellido AS creador_apellido, u.telefono AS creador_telefono,
                emp.nombre_empresa, emp.correo AS empresa_correo, emp.plan
            FROM notificaciones n
            JOIN eventos e ON n.evento_id = e.id
            LEFT JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON n.empresa_id = emp.id
            WHERE n.estado = 'pendiente'
              AND n.fecha_envio <= :ahora1
              AND e.fecha >= DATE_SUB(:fecha_hoy, INTERVAL 7 DAY)
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) >= :limite_vencido
              AND e.fecha <= :fecha_lim
              AND (e.estado IS NULL OR e.estado <> 'cancelado')
            ORDER BY n.fecha_envio ASC, n.id ASC
            LIMIT 200
        ");
        log_cron_reminders('Cron paso: ejecutando SELECT pendientes.');
        $stmt->execute(array(
            ':ahora1' => $ahoraApp,
            ':fecha_hoy' => $fechaHoyYmd,
            ':limite_vencido' => $limiteEventoVencido,
            ':fecha_lim' => $fechaLimiteProg
        ));
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        log_cron_reminders('Cron paso: consulta pendientes listo, filas=' . (is_array($notifications) ? count($notifications) : 0) . '.');

        if (!$notifications || count($notifications) === 0) {
            log_cron_reminders('No hay notificaciones pendientes.');
            log_cron_reminders('=== Fin cron_reminders (' . $cronModeEtiqueta . ') ===');
            exit;
        }

        log_cron_reminders('Pendientes encontradas: ' . count($notifications));

        cron_reminders_process_pending_rows($db, $notifications);
        break;
    } catch (Exception $e) {
        if (cron_reminders_is_mysql_gone_away($e) && $cronRemindersDbAttempt < $cronRemindersDbMaxAttempts) {
            log_cron_reminders('WARN: MySQL conexion perdida (2006); reintento ' . $cronRemindersDbAttempt . '/' . $cronRemindersDbMaxAttempts . '.');
            continue;
        }
        log_cron_reminders('ERROR general: ' . $e->getMessage());
        break;
    }
}

log_cron_reminders('=== Fin cron_reminders (' . $cronModeEtiqueta . ') ===');

} // !$isCronLoadOnly

/**
 * Fecha maxima (Y-m-d) de evento para SELECT de pendientes y autofill 2 min.
 * Debe basarse en el mismo instante que reminder_now_app_tz_string() (incl. skew).
 * Ventana amplia: recordatorios con hasta 7 dias de anticipacion + margen.
 */
function cron_reminders_fecha_limite_eventos($ahoraApp, $tzCron) {
    $dtLim = DateTime::createFromFormat('Y-m-d H:i:s', $ahoraApp, $tzCron);
    if (!$dtLim) {
        $dtLim = new DateTime('now', $tzCron);
    }
    $dtLim->add(new DateInterval('P120D'));
    return $dtLim->format('Y-m-d');
}

function cron_reminders_apply_mysql_timezone($db) {
    if (!$db) {
        return;
    }
    $mysqlTzName = (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '') ? trim((string) APP_TIMEZONE) : 'America/Santiago';
    try {
        $db->exec('SET time_zone = ' . $db->quote($mysqlTzName));
        return;
    } catch (Exception $e) {
        // siguiente estrategia
    }
    try {
        $db->exec("SET time_zone = 'America/Santiago'");
        return;
    } catch (Exception $e3) {
        // siguiente estrategia
    }
    // Sin tablas timezone de MySQL: alinear NOW() al offset actual de PHP (DST America/Santiago, etc.)
    try {
        if (class_exists('DateTimeZone') && class_exists('DateTime')) {
            $tzPhp = new DateTimeZone($mysqlTzName);
            $dtPhp = new DateTime('now', $tzPhp);
            $offsetP = $dtPhp->format('P');
            if ($offsetP !== '' && $offsetP !== '+00:00') {
                $db->exec('SET time_zone = ' . $db->quote($offsetP));
                log_cron_reminders('WARN: zona IANA no disponible en MySQL; SET time_zone a offset PHP ' . $offsetP . '.');
                return;
            }
        }
    } catch (Exception $e4) {
        // ultimo recurso fijo
    }
    try {
        $db->exec("SET time_zone = '-03:00'");
        log_cron_reminders('WARN: time_zone por nombre no disponible; se usa offset -03:00 (sin alinear DST).');
    } catch (Exception $e2) {
        log_cron_reminders('WARN: no se pudo aplicar time_zone en MySQL: ' . $e2->getMessage());
    }
}

/**
 * Alarga timeouts de sesión en MySQL si el hosting lo permite (reduce 2006 por net_read ~30s o wait_timeout bajo).
 */
function cron_reminders_mysql_session_tune($db) {
    if (!$db) {
        return;
    }
    $tune = array(
        'SET SESSION wait_timeout = 600',
        'SET SESSION interactive_timeout = 600',
        'SET SESSION net_read_timeout = 120',
        'SET SESSION net_write_timeout = 120',
        // Evita bloqueos eternos en INSERT/SELECT de notificaciones (auto 2 min).
        'SET SESSION innodb_lock_wait_timeout = 20',
    );
    foreach ($tune as $sql) {
        try {
            $db->exec($sql);
        } catch (Exception $e) {
            // Sin privilegio o variable distinta en la version del servidor
        }
    }
}

function cron_reminders_is_mysql_gone_away($e) {
    if ($e === null || !($e instanceof Exception)) {
        return false;
    }
    if ($e instanceof PDOException) {
        $info = $e->errorInfo;
        if (is_array($info) && isset($info[1]) && (int) $info[1] === 2006) {
            return true;
        }
        $code = $e->getCode();
        if ($code === 2006 || (is_string($code) && $code === '2006')) {
            return true;
        }
    }
    $msg = $e->getMessage();
    if (strpos($msg, '2006') !== false) {
        return true;
    }
    if (stripos($msg, 'gone away') !== false) {
        return true;
    }
    if (stripos($msg, 'Lost connection') !== false) {
        return true;
    }
    if (stripos($msg, 'terminado de forma inesperada') !== false) {
        return true;
    }
    return false;
}

function cron_reminders_process_pending_rows($db, $notifications) {
    if (!$db || !$notifications || count($notifications) === 0) {
        return;
    }

    foreach ($notifications as $notif) {
        $sent = false;
        $error = '';
        $tipoRaw = isset($notif['tipo']) ? (string) $notif['tipo'] : '';
        $tipoN = strtolower(trim($tipoRaw));

        log_cron_reminders(
            'Procesando #' . $notif['id'] .
            ' tipo=' . $tipoRaw .
            ' fecha_envio=' . $notif['fecha_envio'] .
            ' evento=' . $notif['nombre_evento'] .
            ' (' . $notif['fecha'] . ' ' . $notif['hora'] . ')'
        );

        if ($tipoN === 'email') {
            $emailResult = sendReminderEmail($notif, true);
            if (!empty($emailResult['skip_silent'])) {
                continue;
            }
            $sent = isset($emailResult['success']) ? (bool) $emailResult['success'] : false;
            $error = isset($emailResult['error']) ? $emailResult['error'] : '';
        } elseif ($tipoN === 'whatsapp') {
            $waResult = sendReminderWhatsApp($db, $notif, true);
            if (!empty($waResult['skip_silent'])) {
                continue;
            }
            $sent = isset($waResult['success']) ? (bool)$waResult['success'] : false;
            $error = isset($waResult['error']) ? (string)$waResult['error'] : '';
        } elseif ($tipoN === 'ambos') {
            $emailResult = sendReminderEmail($notif, true);
            if (!empty($emailResult['skip_silent'])) {
                continue;
            }
            $waResult = sendReminderWhatsApp($db, $notif, true);
            if (!empty($waResult['skip_silent'])) {
                continue;
            }

            $emailOk = isset($emailResult['success']) ? (bool) $emailResult['success'] : false;
            $waOk = isset($waResult['success']) ? (bool) $waResult['success'] : false;

            $sent = ($emailOk && $waOk);

            $errors = array();
            if (!$emailOk) {
                $errors[] = 'email: ' . (isset($emailResult['error']) ? (string)$emailResult['error'] : 'sin detalle');
            }
            if (!$waOk) {
                $errors[] = 'whatsapp: ' . (isset($waResult['error']) ? (string)$waResult['error'] : 'sin detalle');
            }
            $error = implode(' | ', $errors);
        } else {
            $error = 'Tipo de notificacion no soportado: ' . $tipoRaw;
        }

        if ($sent) {
            if ((int) $notif['repetir_minutos'] > 0) {
                $eventDateTime = $notif['fecha'] . ' ' . normalizeHour($notif['hora']) . ':00';
                $eventTs = strtotime($eventDateTime);
                $nextSend = date('Y-m-d H:i:s', time() + ((int) $notif['repetir_minutos'] * 60));

                if ($eventTs !== false && time() < $eventTs && strtotime($nextSend) < $eventTs) {
                    $up = $db->prepare("
                        UPDATE notificaciones
                        SET fecha_envio = :next, veces_enviado = veces_enviado + 1
                        WHERE id = :id
                    ");
                    $up->execute(array(':next' => $nextSend, ':id' => $notif['id']));
                    log_cron_reminders('OK #' . $notif['id'] . ' (' . $notif['tipo'] . ') - repeticion programada ' . $nextSend);
                    continue;
                }
            }

            $enviadaEn = reminder_now_app_tz_string();
            $up = $db->prepare("
                UPDATE notificaciones
                SET estado = 'enviada', enviada_en = :env, veces_enviado = veces_enviado + 1
                WHERE id = :id
            ");
            $up->execute(array(':id' => $notif['id'], ':env' => $enviadaEn));
            log_cron_reminders('OK #' . $notif['id'] . ' (' . $notif['tipo'] . ') enviada.');
        } else {
            markNotificationFailed($db, (int)$notif['id'], $error);
            log_cron_reminders('FAIL #' . $notif['id'] . ' (' . $notif['tipo'] . ') - ' . $error);
        }
    }
}

/**
 * Después de crear/actualizar un evento, intenta enviar recordatorios ya vencidos para ese evento.
 * Evita perder ventanas de pocos minutos si el cron del servidor corre cada 5 minutos.
 */
function cron_reminders_dispatch_pending_for_event($db, $eventId) {
    if (!$db) {
        return;
    }
    $eventId = (int) $eventId;
    if ($eventId <= 0) {
        return;
    }

    cron_reminders_apply_mysql_timezone($db);

    try {
        $ahoraApp = reminder_now_app_tz_string();
        $tzCron = reminder_get_datetime_zone();
        $dtVencido = new DateTime($ahoraApp, $tzCron);
        $dtVencido->modify('-6 minutes');
        $limiteEventoVencido = $dtVencido->format('Y-m-d H:i:s');

        $fechaLimiteProg = cron_reminders_fecha_limite_eventos($ahoraApp, $tzCron);

        $fechaHoyYmd = substr($ahoraApp, 0, 10);
        $dtMinVenc = new DateTime($fechaHoyYmd, $tzCron);
        $dtMinVenc->modify('-90 days');
        $fechaMinEventoVencidas = $dtMinVenc->format('Y-m-d');

        log_cron_reminders('Post-guardado: antes de recordatorios auto 2 min.');
        $autoCreated = ensureAutomatic2MinuteNotifications($db, $ahoraApp, $fechaLimiteProg, $fechaHoyYmd);
        if ($autoCreated > 0) {
            log_cron_reminders('Post-guardado: recordatorios automaticos 2 min creados: ' . $autoCreated);
        }

        $expiredStmt = $db->prepare("
            UPDATE notificaciones n
            JOIN eventos e ON n.evento_id = e.id
            SET n.estado = 'fallida'
            WHERE n.estado = 'pendiente'
              AND e.fecha >= :fecha_min_venc
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) < :limite_vencido
        ");
        $expiredStmt->execute(array(
            ':limite_vencido' => $limiteEventoVencido,
            ':fecha_min_venc' => $fechaMinEventoVencidas,
        ));

        $stmt = $db->prepare("
            SELECT
                n.id, n.evento_id, n.empresa_id, n.tipo, n.repetir_minutos, n.veces_enviado, n.fecha_envio, n.is_automatic,
                e.nombre_evento, e.fecha, e.hora, e.notif_horas, e.notif_minutos,
                e.descripcion, e.cliente_correo, e.invitado_telefono, e.meeting_link,
                u.correo AS creador_correo, u.nombre AS creador_nombre, u.apellido AS creador_apellido, u.telefono AS creador_telefono,
                emp.nombre_empresa, emp.correo AS empresa_correo, emp.plan
            FROM notificaciones n
            JOIN eventos e ON n.evento_id = e.id
            LEFT JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON n.empresa_id = emp.id
            WHERE n.estado = 'pendiente'
              AND n.evento_id = :eid
              AND n.fecha_envio <= :ahora1
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) >= :limite_vencido
              AND e.fecha <= :fecha_lim
              AND (e.estado IS NULL OR e.estado <> 'cancelado')
            ORDER BY n.fecha_envio ASC, n.id ASC
            LIMIT 200
        ");
        $stmt->execute(array(
            ':eid' => $eventId,
            ':ahora1' => $ahoraApp,
            ':limite_vencido' => $limiteEventoVencido,
            ':fecha_lim' => $fechaLimiteProg
        ));
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$notifications || count($notifications) === 0) {
            return;
        }

        log_cron_reminders('Post-guardado evento ' . $eventId . ': pendientes inmediatas ' . count($notifications));
        cron_reminders_process_pending_rows($db, $notifications);
    } catch (Exception $e) {
        log_cron_reminders('ERROR post-guardado recordatorios: ' . $e->getMessage());
    }
}

function sendReminderEmail($notif, $skipScheduleGuard = false) {
    if (!$skipScheduleGuard) {
        $nh = isset($notif['notif_horas']) ? (int) $notif['notif_horas'] : 1;
        $nm = isset($notif['notif_minutos']) ? (int) $notif['notif_minutos'] : 0;
        if (!reminder_is_due_now($notif['fecha'], $notif['hora'], $nh, $nm)) {
            log_cron_reminders('GUARD email #' . (isset($notif['id']) ? $notif['id'] : '?') . ' aun no toca (evento ' . $notif['fecha'] . ' ' . $notif['hora'] . ' h=' . $nh . ' m=' . $nm . ').');
            return array('success' => false, 'error' => '', 'skip_silent' => true);
        }
    }

    $subject = 'Recordatorio de agendamiento: ' . (isset($notif['nombre_evento']) ? $notif['nombre_evento'] : '');
    $body = buildReminderEmailHtml($notif);

    $recipients = buildReminderRecipients($notif);
    if (count($recipients) === 0) {
        return array('success' => false, 'error' => 'No hay correos validos para recordatorio.');
    }
    log_cron_reminders('Destinatarios email #' . $notif['id'] . ': ' . implode(', ', $recipients));

    $to = $recipients[0];
    $cc = array();
    $i = 1;
    while ($i < count($recipients)) {
        $cc[] = $recipients[$i];
        $i++;
    }

    return sendEmailSmart($to, $subject, $body, $cc);
}

function buildReminderRecipients($notif) {
    $all = array();

    $creator = isset($notif['creador_correo']) ? trim((string) $notif['creador_correo']) : '';
    if ($creator !== '' && filter_var($creator, FILTER_VALIDATE_EMAIL)) {
        $all[] = $creator;
    }

    $empresa = isset($notif['empresa_correo']) ? trim((string) $notif['empresa_correo']) : '';
    if ($empresa !== '' && filter_var($empresa, FILTER_VALIDATE_EMAIL)) {
        $all[] = $empresa;
    }

    $clientes = cron_reminders_parse_email_list(isset($notif['cliente_correo']) ? $notif['cliente_correo'] : '');
    foreach ($clientes as $c) {
        $all[] = $c;
    }

    return array_values(array_unique($all));
}

function buildReminderEmailHtml($notif) {
    $empresa = htmlspecialchars(isset($notif['nombre_empresa']) ? $notif['nombre_empresa'] : '');
    $evento = htmlspecialchars(isset($notif['nombre_evento']) ? $notif['nombre_evento'] : '');
    $fecha = isset($notif['fecha']) ? date('d/m/Y', strtotime($notif['fecha'])) : '';
    $hora = htmlspecialchars(isset($notif['hora']) ? $notif['hora'] : '');
    $desc = htmlspecialchars(isset($notif['descripcion']) ? $notif['descripcion'] : '');
    $link = isset($notif['meeting_link']) ? $notif['meeting_link'] : '';
    $isAuto = isset($notif['is_automatic']) && $notif['is_automatic'] == 1;
    $sistema = defined('SITE_NAME') ? SITE_NAME : 'AgendlyApp';

    $intro = $isAuto 
        ? "El evento <strong>$evento</strong> comenzará en <strong>2 minutos</strong>."
        : "Le recordamos su próximo agendamiento programado.";

    $ctaLink = "";
    if ($isAuto && !empty($link)) {
        $ctaLink = "
            <div style='margin-top: 20px; text-align: center;'>
                <a href='$link' style='background: #4f46e5; color: #ffffff; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: bold;'>Unirse a la reunión</a>
            </div>";
    }

    return "
    <!DOCTYPE html>
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Arial, sans-serif; background: #f4f6fb; padding: 24px;'>
        <div style='max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px;'>
            <h2 style='margin: 0 0 8px; color: #334155;'>" . ($isAuto ? "¡Su evento comienza pronto!" : "Recordatorio de agendamiento") . "</h2>
            <p style='margin: 0 0 18px; color: #64748b;'>$intro</p>

            <div style='background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px;'>
                <p style='margin: 0 0 8px;'><strong>Titulo:</strong> $evento</p>
                <p style='margin: 0 0 8px;'><strong>Fecha:</strong> $fecha</p>
                <p style='margin: 0 0 8px;'><strong>Hora:</strong> $hora</p>
                " . ($desc !== '' ? "<p style='margin: 0;'><strong>Descripcion:</strong> $desc</p>" : "") . "
                " . (!$isAuto && !empty($link) ? "<p style='margin: 8px 0 0;'><strong>Link:</strong> <a href='$link'>$link</a></p>" : "") . "
            </div>

            $ctaLink

            <p style='margin: 18px 0 6px; color: #64748b; font-size: 13px;'>Este correo fue enviado desde <strong>$sistema</strong>.</p>
            <p style='margin: 0; color: #94a3b8; font-size: 12px;'>No responder este correo. Mensaje generado automaticamente.</p>
        </div>
    </body>
    </html>";
}

function sendReminderWhatsApp($db, $notif, $skipScheduleGuard = false) {
    $event = fetchEventForWhatsApp($db, (int)$notif['evento_id']);
    if (!$event) {
        $msg = 'evento no encontrado';
        log_cron_reminders('FAIL WhatsApp notif #' . $notif['id'] . ': ' . $msg);
        return array('success' => false, 'error' => $msg, 'destinos' => array(), 'attempts' => array());
    }

    if (!$skipScheduleGuard) {
        $nhEv = isset($event['notif_horas']) ? (int) $event['notif_horas'] : 1;
        $nmEv = isset($event['notif_minutos']) ? (int) $event['notif_minutos'] : 0;
        if (!reminder_is_due_now($event['fecha'], $event['hora'], $nhEv, $nmEv)) {
            log_cron_reminders(
                'GUARD WA #' . $notif['id'] . ' aun no toca (evento ' . $event['fecha'] . ' ' . $event['hora'] .
                ' h=' . $nhEv . ' m=' . $nmEv . ' ahora_app_tz=' . reminder_now_app_tz_string() . ').'
            );
            return array(
                'success' => false,
                'error' => '',
                'skip_silent' => true,
                'destinos' => array(),
                'attempts' => array()
            );
        }
    }

    $destinosInfo = buildWhatsAppDestinationsFromEvent($db, $event);
    if (count($destinosInfo) === 0) {
        $msg = 'sin destinatarios validos';
        log_cron_reminders('FAIL WhatsApp notif #' . $notif['id'] . ': ' . $msg);
        return array('success' => false, 'error' => $msg, 'destinos' => array(), 'attempts' => array());
    }

    $ok = 0;
    $fails = array();
    $attempts = array();
    $destinos = array();
    foreach ($destinosInfo as $d) {
        $destinos[] = $d['telefono'];
    }
    foreach ($destinosInfo as $dest) {
        $numero = $dest['telefono'];
        $nombre = $dest['nombre'];
        
        // Pasar is_automatic al evento para que buildReminderWhatsAppMessageFromEvent lo use
        $eventForMsg = $event;
        $eventForMsg['is_automatic'] = isset($notif['is_automatic']) ? $notif['is_automatic'] : 0;
        
        $mensaje = buildReminderWhatsAppMessageFromEvent($eventForMsg, $nombre);
        $res = enviarWhatsappTexto($numero, $mensaje);
        if (isset($res['success']) && $res['success']) {
            $ok++;
            log_cron_reminders('OK WhatsApp notif #' . $notif['id'] . ' destino ' . $numero);
            $attempts[] = array('telefono' => $numero, 'success' => true);
            incrementWhatsAppCounter($db, $event['empresa_id'], $event['usuario_id']);
        } else {
            $detail = '';
            if (is_array($res)) {
                $detail = isset($res['error']) ? (string)$res['error'] : '';
                if ($detail === '' && isset($res['response'])) {
                    $detail = (string)$res['response'];
                }
            }
            $fails[] = $numero . ($detail !== '' ? ': ' . $detail : '');
            log_cron_reminders('FAIL WhatsApp notif #' . $notif['id'] . ' destino ' . $numero . ($detail !== '' ? ' -> ' . $detail : ''));
            $attempts[] = array('telefono' => $numero, 'success' => false, 'error' => $detail);
        }
    }

    // Exigir exito en TODOS los destinos (si no, la fila no debe quedar enviada: alguien se queda sin recordatorio).
    $totalDest = count($destinosInfo);
    if ($totalDest > 0 && $ok === $totalDest) {
        return array('success' => true, 'error' => '', 'destinos' => $destinos, 'attempts' => $attempts);
    }
    if ($ok > 0 && $ok < $totalDest) {
        $err = 'envio parcial: ' . $ok . ' de ' . $totalDest . ' OK';
        if (count($fails) > 0) {
            $err .= ' [' . implode(' | ', $fails) . ']';
        }
        return array('success' => false, 'error' => $err, 'destinos' => $destinos, 'attempts' => $attempts);
    }
    $err = 'todos los destinos fallaron';
    if (count($fails) > 0) {
        $err .= ' [' . implode(' | ', $fails) . ']';
    }
    return array('success' => false, 'error' => $err, 'destinos' => $destinos, 'attempts' => $attempts);
}

function fetchEventForWhatsApp($db, $eventId) {
    try {
        $stmt = $db->prepare("
            SELECT e.id, e.empresa_id, e.usuario_id, e.nombre_evento, e.fecha, e.hora, e.notif_horas, e.notif_minutos,
                   e.descripcion, e.meeting_link,
                   e.invitado_nombre, e.invitado_telefono,
                   u.telefono AS creador_telefono, u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                   emp.nombre_empresa
            FROM eventos e
            JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON e.empresa_id = emp.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $stmt->execute(array(':id' => $eventId));
        return $stmt->fetch();
    } catch (Exception $e) {
        return false;
    }
}

function buildWhatsAppDestinationsFromEvent($db, $event) {
    $destinos = array();

    $creadorTelefono = normalizarNumeroWhatsapp(isset($event['creador_telefono']) ? $event['creador_telefono'] : '');
    if ($creadorTelefono !== '') {
        $creadorNombre = trim((string)(isset($event['creador_nombre']) ? $event['creador_nombre'] : '') . ' ' . (string)(isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
        $destinos[$creadorTelefono] = array('telefono' => $creadorTelefono, 'nombre' => $creadorNombre);
    }

    try {
        $st = $db->prepare("SELECT nombre, telefono FROM evento_invitados WHERE evento_id = :id ORDER BY id ASC");
        $st->execute(array(':id' => (int)$event['id']));
        $rows = $st->fetchAll();
        foreach ($rows as $r) {
            $tel = normalizarNumeroWhatsapp(isset($r['telefono']) ? $r['telefono'] : '');
            if ($tel === '') {
                continue;
            }
            if (!isset($destinos[$tel])) {
                $destinos[$tel] = array(
                    'telefono' => $tel,
                    'nombre' => isset($r['nombre']) ? trim((string)$r['nombre']) : ''
                );
            }
        }
    } catch (Exception $e) {
        // Tabla ausente o error de lectura: se usa solo legacy mas abajo
    }

    // Misma regla que sendInstantWhatsAppInvites: siempre sumar invitado legacy del evento
    // (si la tabla evento_invitados existe pero esta vacia, antes aqui no se agregaba nadie).
    $legacyTel = normalizarNumeroWhatsapp(isset($event['invitado_telefono']) ? $event['invitado_telefono'] : '');
    if ($legacyTel !== '' && !isset($destinos[$legacyTel])) {
        $destinos[$legacyTel] = array(
            'telefono' => $legacyTel,
            'nombre' => isset($event['invitado_nombre']) ? trim((string)$event['invitado_nombre']) : ''
        );
    }

    return array_values($destinos);
}

function markNotificationFailed($db, $notifId, $errorText) {
    $errorText = trim((string)$errorText);
    if ($errorText === '') {
        $errorText = 'Fallo sin detalle';
    }

    // Intento 1: guardar detalle si existe columna ultimo_error
    try {
        $up = $db->prepare("
            UPDATE notificaciones
            SET estado = 'fallida', veces_enviado = veces_enviado + 1, ultimo_error = :err
            WHERE id = :id
        ");
        $up->execute(array(':id' => $notifId, ':err' => $errorText));
        return;
    } catch (Exception $e) {
        // Fallback sin ultimo_error
    }

    try {
        $up = $db->prepare("
            UPDATE notificaciones
            SET estado = 'fallida', veces_enviado = veces_enviado + 1
            WHERE id = :id
        ");
        $up->execute(array(':id' => $notifId));
    } catch (Exception $e) {
        // Evitar romper cron por error de update
    }
}

function notificationColumnExistsCron($db, $columnName) {
    static $cache = array();
    $columnName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $columnName);
    if ($columnName === '') {
        return false;
    }
    if (isset($cache[$columnName])) {
        return $cache[$columnName];
    }
    try {
        $stmt = $db->query("SHOW COLUMNS FROM notificaciones LIKE " . $db->quote($columnName));
        $cache[$columnName] = ($stmt && $stmt->fetch()) ? true : false;
    } catch (Exception $e) {
        if (cron_reminders_is_mysql_gone_away($e)) {
            throw $e;
        }
        $cache[$columnName] = false;
    }
    return $cache[$columnName];
}

function ensureAutomatic2MinuteNotifications($db, $ahoraApp, $fechaLimiteProg, $fechaHoyYmd = null) {
    if ($fechaHoyYmd === null || trim((string) $fechaHoyYmd) === '') {
        $fechaHoyYmd = substr($ahoraApp, 0, 10);
    }
    if (!notificationColumnExistsCron($db, 'is_automatic')) {
        log_cron_reminders('WARN: columna is_automatic no existe; no se puede asegurar recordatorio automatico de 2 minutos.');
        return 0;
    }
    log_cron_reminders('Cron auto2min: columna is_automatic ok; consultando eventos activos.');

    $created = 0;
    try {
        $eventsStmt = $db->prepare("
            SELECT e.id, e.empresa_id, e.fecha, e.hora
            FROM eventos e
            WHERE e.estado = 'activo'
              AND e.fecha >= :fecha_hoy
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) > :ahora
              AND e.fecha <= :fecha_lim
            ORDER BY e.fecha ASC, e.hora ASC
            LIMIT 300
        ");
        $eventsStmt->execute(array(
            ':fecha_hoy' => $fechaHoyYmd,
            ':ahora' => $ahoraApp,
            ':fecha_lim' => $fechaLimiteProg,
        ));
        $events = $eventsStmt->fetchAll();
        $eventsTotal = is_array($events) ? count($events) : 0;
        log_cron_reminders('Cron auto2min: consulta eventos lista, filas=' . $eventsTotal . '.');
        if (!$events || $eventsTotal === 0) {
            if (isset($eventsStmt) && is_object($eventsStmt)) {
                try {
                    $eventsStmt->closeCursor();
                } catch (Exception $e) {
                }
            }
            $eventsStmt = null;
            return 0;
        }

        $existsStmt = $db->prepare("
            SELECT id
            FROM notificaciones
            WHERE evento_id = :evento_id
              AND tipo = :tipo
              AND is_automatic = 1
            LIMIT 1
        ");
        $insertStmt = $db->prepare("
            INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, is_automatic, created_at)
            VALUES (:evento_id, :empresa_id, :fecha_envio, :tipo, 'pendiente', 0, 1, NOW())
        ");

        $nIter = 0;
        foreach ($events as $ev) {
            $nIter++;
            if ($eventsTotal <= 25) {
                log_cron_reminders(
                    'Cron auto2min: evento ' . $nIter . '/' . $eventsTotal . ' id=' . (int) $ev['id']
                );
            }
            if ($nIter % 50 === 0) {
                log_cron_reminders('Cron auto2min: bucle progreso ' . $nIter . '/' . $eventsTotal . '.');
            }
            if ($nIter % 25 === 0) {
                $db->query('SELECT 1');
            }
            $fechaEnvio = computeReminderFechaEnvio($ev['fecha'], $ev['hora'], 0, 2);
            if ($fechaEnvio === false) {
                if ($eventsTotal <= 25) {
                    log_cron_reminders(
                        'Cron auto2min: evento id=' . (int) $ev['id'] . ' sin fecha_envio calculable, se omite.'
                    );
                }
                continue;
            }
            $tipos = array('email', 'whatsapp');
            foreach ($tipos as $tipo) {
                if ($eventsTotal <= 25) {
                    log_cron_reminders('Cron auto2min:   comprobando tipo=' . $tipo . ' evento_id=' . (int) $ev['id']);
                }
                $existsStmt->execute(array(
                    ':evento_id' => $ev['id'],
                    ':tipo' => $tipo
                ));
                if ($existsStmt->fetch()) {
                    continue;
                }
                $insertStmt->execute(array(
                    ':evento_id' => $ev['id'],
                    ':empresa_id' => $ev['empresa_id'],
                    ':fecha_envio' => $fechaEnvio,
                    ':tipo' => $tipo
                ));
                $created++;
            }
        }
        log_cron_reminders('Cron auto2min: bucle terminado, creadas=' . $created . '.');
        if (isset($eventsStmt) && is_object($eventsStmt)) {
            try {
                $eventsStmt->closeCursor();
            } catch (Exception $e) {
            }
        }
        if (isset($existsStmt) && is_object($existsStmt)) {
            try {
                $existsStmt->closeCursor();
            } catch (Exception $e) {
            }
        }
        if (isset($insertStmt) && is_object($insertStmt)) {
            try {
                $insertStmt->closeCursor();
            } catch (Exception $e) {
            }
        }
        $eventsStmt = null;
        $existsStmt = null;
        $insertStmt = null;
    } catch (Exception $e) {
        if (isset($eventsStmt) && is_object($eventsStmt)) {
            try {
                $eventsStmt->closeCursor();
            } catch (Exception $e2) {
            }
        }
        if (isset($existsStmt) && is_object($existsStmt)) {
            try {
                $existsStmt->closeCursor();
            } catch (Exception $e2) {
            }
        }
        if (isset($insertStmt) && is_object($insertStmt)) {
            try {
                $insertStmt->closeCursor();
            } catch (Exception $e2) {
            }
        }
        $eventsStmt = null;
        $existsStmt = null;
        $insertStmt = null;
        if (cron_reminders_is_mysql_gone_away($e)) {
            throw $e;
        }
        log_cron_reminders('ERROR creando recordatorios automaticos de 2 minutos: ' . $e->getMessage());
    }

    return $created;
}

function ensureAutomatic2MinuteNotificationsDueSoon($db, $ahoraApp, $tzCron) {
    if (!notificationColumnExistsCron($db, 'is_automatic')) {
        return 0;
    }

    $created = 0;

    try {
        $dtNow = DateTime::createFromFormat('Y-m-d H:i:s', $ahoraApp, $tzCron);
        if (!$dtNow) {
            $dtNow = new DateTime('now', $tzCron);
        }
        $dtLimit = clone $dtNow;
        $dtLimit->modify('+10 minutes');

        $windowStart = $dtNow->format('Y-m-d H:i:s');
        $windowEnd = $dtLimit->format('Y-m-d H:i:s');
        $fechaHoy = $dtNow->format('Y-m-d');

        $stmt = $db->prepare("
            SELECT
                e.id,
                e.empresa_id,
                e.fecha,
                e.hora,
                MAX(CASE WHEN n.tipo = 'email' THEN 1 ELSE 0 END) AS has_auto_email,
                MAX(CASE WHEN n.tipo = 'whatsapp' THEN 1 ELSE 0 END) AS has_auto_whatsapp
            FROM eventos e
            LEFT JOIN notificaciones n
                ON n.evento_id = e.id
               AND n.is_automatic = 1
               AND n.tipo IN ('email', 'whatsapp')
            WHERE e.estado = 'activo'
              AND e.fecha >= :fecha_hoy
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) > :window_start
              AND CONCAT(e.fecha, ' ', DATE_FORMAT(e.hora, '%H:%i:%s')) <= :window_end
            GROUP BY e.id, e.empresa_id, e.fecha, e.hora
            ORDER BY e.fecha ASC, e.hora ASC
            LIMIT 50
        ");
        $stmt->execute(array(
            ':fecha_hoy' => $fechaHoy,
            ':window_start' => $windowStart,
            ':window_end' => $windowEnd,
        ));
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$events || count($events) === 0) {
            return 0;
        }

        $insertStmt = $db->prepare("
            INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, is_automatic, created_at)
            VALUES (:evento_id, :empresa_id, :fecha_envio, :tipo, 'pendiente', 0, 1, NOW())
        ");

        foreach ($events as $ev) {
            $fechaEnvio = computeReminderFechaEnvio($ev['fecha'], $ev['hora'], 0, 2);
            if ($fechaEnvio === false) {
                continue;
            }

            if (!(int) $ev['has_auto_email']) {
                $insertStmt->execute(array(
                    ':evento_id' => $ev['id'],
                    ':empresa_id' => $ev['empresa_id'],
                    ':fecha_envio' => $fechaEnvio,
                    ':tipo' => 'email'
                ));
                $created++;
            }

            if (!(int) $ev['has_auto_whatsapp']) {
                $insertStmt->execute(array(
                    ':evento_id' => $ev['id'],
                    ':empresa_id' => $ev['empresa_id'],
                    ':fecha_envio' => $fechaEnvio,
                    ':tipo' => 'whatsapp'
                ));
                $created++;
            }
        }
    } catch (Exception $e) {
        if (cron_reminders_is_mysql_gone_away($e)) {
            throw $e;
        }
        log_cron_reminders('WARN autofill ligero 2min: ' . $e->getMessage());
    }

    return $created;
}

function sendEmailSmart($to, $subject, $body, $cc) {
    if (!is_array($cc)) {
        $cc = array();
    }

    if (!empty(SMTP_HOST) && !empty(SMTP_USER)) {
        $vendorResult = sendEmailViaVendor($to, $subject, $body, $cc);
        if ($vendorResult['success']) {
            return $vendorResult;
        }
    }

    $legacyResult = sendEmailViaLegacy($to, $subject, $body, $cc);
    if ($legacyResult['success']) {
        return $legacyResult;
    }

    $mailResult = sendEmailViaMail($to, $subject, $body, $cc);
    if ($mailResult['success']) {
        return $mailResult;
    }

    return array('success' => false, 'error' => $legacyResult['error'] . ' | ' . $mailResult['error']);
}

function sendEmailViaVendor($to, $subject, $body, $cc) {
    require_once __DIR__ . '/../helpers/mail_vendor.php';
    return agendly_send_email_via_vendor($to, $subject, $body, $cc);
}

function sendEmailViaLegacy($to, $subject, $body, $cc) {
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

    $dest = array();
    $dest['Principal'] = $to;
    $idx = 1;
    foreach ($cc as $ccEmail) {
        $dest['Copia ' . $idx] = $ccEmail;
        $idx++;
    }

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

    $ok = enviar_mail($de, $dest, cron_reminders_normalize_email_subject($subject), $body);
    ob_end_clean();

    if ($ok) {
        return array('success' => true, 'error' => '');
    }
    return array('success' => false, 'error' => 'Fallo envio por mailer legacy.');
}

function sendEmailViaMail($to, $subject, $body, $cc) {
    $fromName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'AgendlyApp';
    $fromEmail = '';
    if (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') {
        $fromEmail = trim((string) SMTP_FROM);
    } elseif (defined('SMTP_USER') && trim((string) SMTP_USER) !== '') {
        $fromEmail = trim((string) SMTP_USER);
    } else {
        $fromEmail = 'agendamiento@bddcomando.net';
    }

    $headers = "From: " . $fromName . " <" . $fromEmail . ">\r\n";
    if (count($cc) > 0) {
        $headers .= "Cc: " . implode(',', $cc) . "\r\n";
    }
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

    $ok = @mail($to, cron_reminders_normalize_email_subject($subject), $body, $headers);
    if ($ok) {
        return array('success' => true, 'error' => '');
    }
    return array('success' => false, 'error' => 'mail() devolvio false.');
}

function cron_reminders_parse_email_list($raw) {
    $list = array();
    $parts = explode(',', (string) $raw);
    foreach ($parts as $p) {
        $email = trim($p);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $list[] = $email;
        }
    }
    return array_values(array_unique($list));
}

function cron_reminders_normalize_email_subject($subject) {
    $subject = (string) $subject;
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

function normalizeHour($hora) {
    $hora = trim((string) $hora);
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $hora)) {
        return substr($hora, 0, 5);
    }
    return $hora;
}

function log_cron_reminders($message) {
    $logFile = __DIR__ . '/../../logs/cron_reminders.log';
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $ts = date('Y-m-d H:i:s');
    $line = '[' . $ts . '] ' . $message . "\n";
    // fopen+fflush: en algunos hostings file_put_contents al mismo log queda bufferizado y el log "parece" cortado
    // hasta que el proceso termina (o nunca si el proceso cuelga antes).
    $fh = @fopen($logFile, 'ab');
    if ($fh) {
        @fwrite($fh, $line);
        if (function_exists('fflush')) {
            @fflush($fh);
        }
        @fclose($fh);
    } else {
        @error_log('[agendly_cron] ' . $message);
    }
}
