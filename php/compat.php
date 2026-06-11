<?php
/**
 * Compatibilidad PHP 8.x (8.2–8.4) — AgendlyApp
 * Cargado desde env_loader.php antes que config.php.
 */

if (!function_exists('agendly_require_php_version')) {
    /**
     * @param string $minimum Versión mínima, p. ej. '8.2.0'
     */
    function agendly_require_php_version(string $minimum = '8.2.0'): void
    {
        if (version_compare(PHP_VERSION, $minimum, '>=')) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'AgendlyApp requiere PHP ' . $minimum . ' o superior. Actual: ' . PHP_VERSION . PHP_EOL);
            exit(1);
        }
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Servicio no disponible: se requiere PHP ' . $minimum . ' o superior.';
        exit;
    }
}

if (!function_exists('ag_env')) {
    function ag_env(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }
        $fromGetenv = getenv($key);
        return $fromGetenv !== false ? (string) $fromGetenv : $default;
    }
}

if (!function_exists('ag_h')) {
    /** Escapa HTML; acepta null sin advertencias (PHP 8.1+). */
    function ag_h(?string $value, int $flags = ENT_QUOTES, string $encoding = 'UTF-8'): string
    {
        return htmlspecialchars((string) $value, $flags, $encoding);
    }
}
