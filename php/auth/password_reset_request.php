<?php
/**
 * Solicitud de enlace para restablecer contraseña (correo + BCC soporte).
 * Compatible con PHP 5.3+.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/mensajes_envio_log.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Método no permitido.');
}

$correo = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');

if (empty($correo) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 'Indique un correo electrónico válido.');
}

$msgOk = 'Si el correo se encuentra registrado en nuestro sistema, le enviaremos las instrucciones para restablecer su contraseña. Revise también la carpeta de correo no deseado.';

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión. Intente nuevamente más tarde.');
}

function agendamiento_generate_reset_token_raw()
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = @openssl_random_pseudo_bytes(32);
        if ($b !== false && strlen($b) === 32) {
            return bin2hex($b);
        }
    }
    if (function_exists('hash')) {
        return hash('sha256', uniqid('', true) . microtime(true) . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''));
    }
    return sha1(uniqid(mt_rand(), true) . microtime(true));
}

try {
    $stmt = $db->prepare("SELECT id, empresa_id, nombre, apellido, correo FROM usuarios WHERE correo = :c LIMIT 1");
    $stmt->execute(array(':c' => $correo));
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        jsonResponse(true, $msgOk, array());
    }

    $nombreCompleto = trim((isset($user['nombre']) ? $user['nombre'] : '') . ' ' . (isset($user['apellido']) ? $user['apellido'] : ''));
    if ($nombreCompleto === '') {
        $nombreCompleto = 'Usuario';
    }

    $rawToken = agendamiento_generate_reset_token_raw();
    if (!preg_match('/^[a-f0-9]{40,64}$/i', $rawToken)) {
        error_log('password_reset_request: token generation unexpected format');
        jsonResponse(false, 'No se pudo procesar la solicitud en este momento. Intente nuevamente.');
    }
    $tokenHash = hash('sha256', $rawToken);

    $db->beginTransaction();

    $del = $db->prepare("DELETE FROM password_reset_tokens WHERE usuario_id = :uid AND used_at IS NULL");
    $del->execute(array(':uid' => $user['id']));

    $ins = $db->prepare("
        INSERT INTO password_reset_tokens (usuario_id, token_hash, expires_at, used_at, created_at)
        VALUES (:uid, :th, DATE_ADD(NOW(), INTERVAL 24 HOUR), NULL, NOW())
    ");
    $ins->execute(array(
        ':uid' => $user['id'],
        ':th'  => $tokenHash
    ));

    $db->commit();

    $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'AgendlyApp';
    if ($siteUrl === '') {
        $siteUrl = 'https://www.bddcomando.net/agendamiento';
    }
    $resetUrl = $siteUrl . '/restablecer_clave.php?t=' . $rawToken;

    $correoDir = dirname(__FILE__) . '/../../librerias/correo';
    $classSmtp = $correoDir . '/class.smtp.php';
    $classPhpMailer = $correoDir . '/class.phpmailer.php';
    $functionsMail = $correoDir . '/fns_mail.php';

    $mailOk = false;
    if (file_exists($classSmtp) && file_exists($classPhpMailer) && file_exists($functionsMail)) {
        try {
            if (!class_exists('PHPMailer')) {
                require_once $classSmtp;
                require_once $classPhpMailer;
            }
            require_once $functionsMail;
            if (function_exists('enviar_mail_solicitud_reinicio_clave')) {
                $mailOk = enviar_mail_solicitud_reinicio_clave(
                    $user['correo'],
                    $nombreCompleto,
                    $resetUrl,
                    $siteName
                );
            }
        } catch (Exception $e) {
            error_log('password_reset_request mail: ' . $e->getMessage());
        }
    }

    if (!$mailOk) {
        error_log('password_reset_request: fallo SMTP para usuario_id=' . $user['id']);
    } else {
        $eidLog = isset($user['empresa_id']) ? (int) $user['empresa_id'] : null;
        mensajes_envio_log_insert($db, 'correo', 1, 'reinicio_clave_solicitud', $eidLog);
    }

    jsonResponse(true, $msgOk, array());

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('password_reset_request DB: ' . $e->getMessage());
    jsonResponse(false, 'No se pudo procesar la solicitud en este momento. Si el problema persiste, contacte a soporte@bddcomando.net.');
}
