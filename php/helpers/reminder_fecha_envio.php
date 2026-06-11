<?php
/**
 * Calculo unico de fecha/hora de envio de recordatorios (hora civil del evento en APP_TIMEZONE
 * menos horas/minutos de anticipacion). Usado por agenda (INSERT) y por cron (disparo).
 * Compatible PHP 5.3+.
 */

if (!function_exists('reminder_normalize_hora')) {
    function reminder_normalize_hora($hora) {
        $hora = trim((string) $hora);
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $hora)) {
            return substr($hora, 0, 5);
        }
        return $hora;
    }
}

if (!function_exists('reminder_get_datetime_zone')) {
    function reminder_get_datetime_zone() {
        if (defined('APP_TIMEZONE') && trim((string) APP_TIMEZONE) !== '') {
            try {
                return new DateTimeZone(APP_TIMEZONE);
            } catch (Exception $e) {
            }
        }
        try {
            return new DateTimeZone('America/Santiago');
        } catch (Exception $e2) {
            return new DateTimeZone('UTC');
        }
    }
}

/**
 * Hora actual como Y-m-d H:i:s en la MISMA zona que computeReminderFechaEnvio (DateTime + reminder_get_datetime_zone).
 * Asi el cron y el alta en agenda comparten la misma referencia que fecha_envio al registrar.
 * APP_SERVER_CLOCK_SKEW_MINUTES (opcional en config): minutos a sumar al instante (ej. -60 solo si el hosting lo exige).
 */
if (!function_exists('reminder_now_app_tz_string')) {
    function reminder_now_app_tz_string() {
        $tz = reminder_get_datetime_zone();
        $dt = new DateTime('now', $tz);
        $skewMin = (defined('APP_SERVER_CLOCK_SKEW_MINUTES')) ? (int) APP_SERVER_CLOCK_SKEW_MINUTES : 0;
        if ($skewMin !== 0) {
            $dt->modify(($skewMin > 0 ? '+' : '') . (int) $skewMin . ' minutes');
        }
        return $dt->format('Y-m-d H:i:s');
    }
}

/**
 * @param string $fechaYmd YYYY-MM-DD
 * @param string $hora HH:MM o HH:MM:SS
 * @param int $horasAntes
 * @param int $minutosAntes
 * @return string|false 'Y-m-d H:i:s' en la misma zona civil del evento
 */
if (!function_exists('computeReminderFechaEnvio')) {
    function computeReminderFechaEnvio($fechaYmd, $hora, $horasAntes, $minutosAntes) {
        $fechaYmd = trim((string) $fechaYmd);
        $hora = reminder_normalize_hora($hora);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaYmd)) {
            return false;
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $hora)) {
            return false;
        }
        $totalMinutes = ((int) $horasAntes * 60) + (int) $minutosAntes;
        if ($totalMinutes <= 0) {
            return false;
        }
        $tz = reminder_get_datetime_zone();
        $dtEvent = DateTime::createFromFormat('Y-m-d H:i:s', $fechaYmd . ' ' . $hora . ':00', $tz);
        if (!$dtEvent) {
            return false;
        }
        $dtSend = clone $dtEvent;
        $dtSend->modify('-' . (int) $totalMinutes . ' minutes');
        return $dtSend->format('Y-m-d H:i:s');
    }
}

/**
 * True si la hora actual en APP_TIMEZONE ya llego o paso el instante de envio del recordatorio.
 * Barrera final para no mandar WhatsApp/correo "de recordatorio" pegado al alta.
 */
if (!function_exists('reminder_is_due_now')) {
    function reminder_is_due_now($fechaYmd, $hora, $horasAntes, $minutosAntes) {
        $exp = computeReminderFechaEnvio($fechaYmd, $hora, $horasAntes, $minutosAntes);
        if ($exp === false) {
            return false;
        }
        $tz = reminder_get_datetime_zone();
        $dtNow = new DateTime('now', $tz);
        $skewMin = (defined('APP_SERVER_CLOCK_SKEW_MINUTES')) ? (int) APP_SERVER_CLOCK_SKEW_MINUTES : 0;
        if ($skewMin !== 0) {
            $dtNow->modify(($skewMin > 0 ? '+' : '') . (int) $skewMin . ' minutes');
        }
        try {
            $dtExp = new DateTime(trim((string) $exp), $tz);
        } catch (Exception $e) {
            return false;
        }
        return ($dtNow->getTimestamp() >= $dtExp->getTimestamp());
    }
}
