<?php
/**
 * Configuración de Base de Datos y constantes del sistema — AgendlyApp
 *
 * Requiere PHP 8.2+ (objetivo producción: 8.4).
 */

require_once __DIR__ . '/env_loader.php';

$__agMinPhp = ag_env('AGENDLY_MIN_PHP', '8.2.0');
agendly_require_php_version($__agMinPhp);
unset($__agMinPhp);

// ==========================================
// CONFIGURACIÓN DE BASE DE DATOS
// ==========================================
define('DB_HOST', ag_env('DB_HOST', 'localhost'));
define('DB_NAME', ag_env('DB_NAME', 'bddcoman_agenda'));
define('DB_USER', ag_env('DB_USER', 'bddcoman_JJGestion_0x2'));
define('DB_PASS', ag_env('DB_PASS', '4G3nd40x2'));
define('DB_CHARSET', ag_env('DB_CHARSET', 'utf8mb4'));

// Zona horaria de negocio
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', ag_env('APP_TIMEZONE', 'America/Santiago'));
}
if (function_exists('date_default_timezone_set')) {
    @date_default_timezone_set(APP_TIMEZONE);
}

if (!defined('APP_SERVER_CLOCK_SKEW_MINUTES')) {
    define('APP_SERVER_CLOCK_SKEW_MINUTES', (int) ag_env('APP_SERVER_CLOCK_SKEW_MINUTES', '0'));
}

// ==========================================
// CONFIGURACIÓN SMTP (Correo Electrónico)
// ==========================================
define('SMTP_HOST', ag_env('SMTP_HOST', ''));
define('SMTP_PORT', (int) ag_env('SMTP_PORT', '587'));
define('SMTP_USER', ag_env('SMTP_USER', ''));
define('SMTP_PASS', ag_env('SMTP_PASS', ''));
define('SMTP_FROM', ag_env('SMTP_FROM', ''));
define('SMTP_FROM_NAME', ag_env('SMTP_FROM_NAME', 'Sistema de Agendamiento'));

// ==========================================
// CONFIGURACIÓN GO HIGH LEVEL (WhatsApp)
// ==========================================
define('GHL_API_KEY', ag_env('GHL_API_KEY', ''));
define('GHL_WEBHOOK_URL', ag_env('GHL_WEBHOOK_URL', ''));
define('GHL_LOCATION_ID', ag_env('GHL_LOCATION_ID', ''));

$__whatsappLocal = dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'whatsapp' . DIRECTORY_SEPARATOR . 'config.local.php';
if (is_readable($__whatsappLocal)) {
    require_once $__whatsappLocal;
}
unset($__whatsappLocal);

if (!defined('WHATSAPP_INSTANCE')) {
    define('WHATSAPP_INSTANCE', ag_env('WHATSAPP_INSTANCE', 'JJ_Nueva_Prueba'));
}
if (!defined('WHATSAPP_TUNNEL_BASE')) {
    define('WHATSAPP_TUNNEL_BASE', ag_env('WHATSAPP_TUNNEL_BASE', 'https://trust-surgeons-far-immune.trycloudflare.com'));
}
if (!defined('WHATSAPP_API_URL')) {
    define('WHATSAPP_API_URL', rtrim(WHATSAPP_TUNNEL_BASE, '/') . '/message/sendText/' . WHATSAPP_INSTANCE);
}
if (!defined('WHATSAPP_API_KEY')) {
    define('WHATSAPP_API_KEY', ag_env('WHATSAPP_API_KEY', '429683C4C977415CAAFCCE10F7D57E11'));
}

if (!defined('SITE_NAME')) {
    define('SITE_NAME', ag_env('SITE_NAME', 'AgendlyApp'));
}
if (!defined('SITE_URL')) {
    define('SITE_URL', ag_env('SITE_URL', 'https://www.bddcomando.net/agendamiento'));
}

// ==========================================
// CONFIGURACIÓN GENERAL
// ==========================================
define('VERIFICATION_CODE_EXPIRY', 15);
define('SESSION_LIFETIME', 28800);
define('CRON_INTERVAL', 5);

// ==========================================
// CONEXIÓN PDO A BASE DE DATOS
// ==========================================
function getDBConnection() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        );
        return new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        return null;
    }
}

// ==========================================
// INICIAR SESIÓN Y FUNCIONES AUXILIARES
// ==========================================
$agendlySkipSession = (defined('AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST') && AGENDLY_SKIP_PHP_SESSION_FOR_THIS_REQUEST);
if (!$agendlySkipSession && session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params(array(
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

function isLoggedIn() { return isset($_SESSION['user_id']); }
function isAdmin() {
    if (!isset($_SESSION['perfil'])) return false;
    $p = strtolower($_SESSION['perfil']);
    return ($p === 'administrador' || $p === 'admin' || $p === 'superadmin');
}
function isSuperAdmin() { return isset($_SESSION['perfil']) && strtolower($_SESSION['perfil']) === 'superadmin'; }

function requireLogin() {
    if (!isLoggedIn()) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            http_response_code(401);
            echo json_encode(array('success' => false, 'message' => 'session_expired'));
            exit;
        }
        header('Location: login.php?error=session');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'No tienes permisos para esta acción'));
        exit;
    }
}

function requireSuperAdmin() {
    requireLogin();
    if (!isSuperAdmin()) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'Acceso restringido: Solo para SuperAdministrador'));
        exit;
    }
}

function jsonResponse($success, $message, $data = null) {
    if ($data === null) $data = array();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo json_encode(array_merge(array('success' => $success, 'message' => $message), $data));
    exit;
}

function sanitize($input) { return ag_h(trim((string) $input)); }

function generateVerificationCode($length = 6) {
    $max = (int) pow(10, $length) - 1;
    if ($max < 1) $max = 1;
    if (function_exists('random_int')) { $n = random_int(0, $max); } else { $n = mt_rand(0, $max); }
    return str_pad((string) $n, $length, '0', STR_PAD_LEFT);
}
?>