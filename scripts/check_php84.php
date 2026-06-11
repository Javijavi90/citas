<?php
/**
 * Comprobación rápida de compatibilidad PHP 8.x — ejecutar en CLI:
 *   php scripts/check_php84.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$errors = array();
$warnings = array();

echo 'PHP ' . PHP_VERSION . ' (' . PHP_SAPI . ')' . PHP_EOL;

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    $errors[] = 'Se requiere PHP 8.2.0 o superior (objetivo 8.4).';
}

$extensions = array('pdo', 'pdo_mysql', 'curl', 'json', 'mbstring', 'openssl', 'session');
foreach ($extensions as $ext) {
    if (!extension_loaded($ext)) {
        $errors[] = 'Extensión faltante: ' . $ext;
    }
}

require_once $root . '/php/env_loader.php';

$configOk = true;
try {
    define('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST', true);
    require_once $root . '/php/config.php';
} catch (Throwable $e) {
    $configOk = false;
    $errors[] = 'config.php: ' . $e->getMessage();
}

if ($configOk) {
    echo 'config.php: OK' . PHP_EOL;
}

$vendorAutoload = $root . '/vendor/autoload.php';
if (is_readable($vendorAutoload)) {
    require_once $root . '/php/helpers/mail_vendor.php';
    if (agendly_composer_autoload()) {
        echo 'PHPMailer vendor (Composer): OK' . PHP_EOL;
    } else {
        $warnings[] = 'vendor/autoload.php existe pero PHPMailer no cargó.';
    }
} else {
    $warnings[] = 'vendor/ no instalado. Ejecuta: composer install --no-dev (recomendado en producción).';
}

$legacyMailer = $root . '/librerias/correo/class.phpmailer.php';
if (is_readable($legacyMailer)) {
    require_once $root . '/librerias/correo/class.smtp.php';
    require_once $legacyMailer;
    $m = new PHPMailer();
    $encoded = $m->EncodeQPphp("linea uno\nlinea dos");
    if ($encoded === '') {
        $warnings[] = 'EncodeQPphp devolvió cadena vacía (revisar legacy mailer).';
    } else {
        echo 'PHPMailer legacy (each parcheado): OK' . PHP_EOL;
    }
}

if (is_readable($root . '/.env')) {
    echo '.env: presente' . PHP_EOL;
} else {
    $warnings[] = 'Sin archivo .env (se usan valores por defecto de config.php).';
}

foreach ($warnings as $w) {
    echo 'AVISO: ' . $w . PHP_EOL;
}
foreach ($errors as $e) {
    echo 'ERROR: ' . $e . PHP_EOL;
}

exit(count($errors) > 0 ? 1 : 0);
