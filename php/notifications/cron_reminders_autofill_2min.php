<?php
/**
 * Cron SOLO creación de recordatorios automáticos (2 min antes del evento).
 * No envía correos ni WhatsApp.
 *
 * cPanel (cada 5–15 min suele bastar):
 *   php /ruta/agendamiento/php/notifications/cron_reminders_autofill_2min.php
 * o por HTTP:
 *   curl "https://tudominio/agendamiento/php/notifications/cron_reminders_autofill_2min.php?cron_key=TU_CLAVE"
 */
if (php_sapi_name() !== 'cli' && !isset($_GET['cron_key'])) {
    header('HTTP/1.1 403 Forbidden');
    echo 'Acceso denegado.';
    exit;
}
if (!defined('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST')) {
    define('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST', true);
}
if (!defined('CRON_REMINDERS_AUTOFILL_ONLY')) {
    define('CRON_REMINDERS_AUTOFILL_ONLY', true);
}
require_once __DIR__ . '/cron_reminders.php';
