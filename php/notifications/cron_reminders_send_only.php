<?php
/**
 * Cron SOLO envío de recordatorios pendientes (sin autofill de 2 min).
 *
 * cPanel (cada 1–5 min recomendado):
 *   php /ruta/agendamiento/php/notifications/cron_reminders_send_only.php
 * o por HTTP:
 *   curl "https://tudominio/agendamiento/php/notifications/cron_reminders_send_only.php?cron_key=TU_CLAVE"
 */
if (php_sapi_name() !== 'cli' && !isset($_GET['cron_key'])) {
    header('HTTP/1.1 403 Forbidden');
    echo 'Acceso denegado.';
    exit;
}
if (!defined('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST')) {
    define('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST', true);
}
if (!defined('CRON_REMINDERS_SEND_ONLY')) {
    define('CRON_REMINDERS_SEND_ONLY', true);
}
require_once __DIR__ . '/cron_reminders.php';
