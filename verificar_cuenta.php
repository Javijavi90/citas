<?php
/**
 * Procesador de verificación de cuenta (enlace de activación).
 * Compatible con PHP 5.6.
 */
require_once __DIR__ . '/php/config.php';

header('Content-Type: text/html; charset=utf-8');

function agendamiento_verify_escape($s) {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function agendamiento_verify_layout($title, $innerHtml) {
    $t = agendamiento_verify_escape($title);
    $site = defined('SITE_NAME') ? agendamiento_verify_escape(SITE_NAME) : 'AgendlyApp';
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . $t . ' — ' . $site . '</title>';
    echo '<link rel="stylesheet" href="css/landing.css">';
    echo '<style>
        .verify-wrap{max-width:480px;margin:60px auto;padding:32px;background:#fff;border-radius:20px;box-shadow:0 20px 50px rgba(15,23,42,.15);text-align:center;}
        .verify-wrap h1{font-size:1.5rem;margin:0 0 16px;color:#0f172a;}
        .verify-wrap p{color:#475569;line-height:1.6;font-size:16px;margin-bottom:24px;}
        .verify-wrap .btn{display:inline-block;padding:14px 28px;border-radius:12px;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;transition:all 0.2s;}
        .verify-wrap .btn:hover{background:#4338ca;transform:translateY(-1px);}
        .icon-box{width:64px;height:64px;background:#f0fdf4;color:#16a34a;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:32px;}
        .icon-box.err{background:#fef2f2;color:#dc2626;}
    </style></head><body style="background:#f8fafc; font-family: system-ui, -apple-system, sans-serif;">';
    echo '<div class="verify-wrap">' . $innerHtml . '</div></body></html>';
}

$token = isset($_GET['t']) ? trim($_GET['t']) : '';

if ($token === '' || !preg_match('/^[a-f0-9]{40,64}$/i', $token)) {
    agendamiento_verify_layout('Enlace no válido', '
        <div class="icon-box err">×</div>
        <h1>Enlace no válido</h1>
        <p>El enlace de activación no es válido o está mal formado. Por favor, verifique el correo que le enviamos.</p>
        <a class="btn" href="index.html">Volver al inicio</a>
    ');
    exit;
}

$db = getDBConnection();
if (!$db) {
    agendamiento_verify_layout('Error', '<h1>Error de sistema</h1><p>No se pudo conectar a la base de datos. Intente más tarde.</p>');
    exit;
}

$tokenHash = hash('sha256', $token);

try {
    $db->beginTransaction();

    // Buscar el token
    $stmt = $db->prepare("
        SELECT id, usuario_id 
        FROM email_verification_tokens 
        WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW()
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute(array(':h' => $tokenHash));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $db->rollBack();
        agendamiento_verify_layout('Enlace expirado', '
            <div class="icon-box err">!</div>
            <h1>Enlace no disponible</h1>
            <p>El enlace de activación ya fue utilizado o ha expirado (tienen una validez de 48 horas).</p>
            <a class="btn" href="index.html">Ir al inicio</a>
        ');
        exit;
    }

    $userId = (int)$row['usuario_id'];
    $tokenId = (int)$row['id'];

    // 1. Activar al usuario
    $upUser = $db->prepare("UPDATE usuarios SET estado = 'activo' WHERE id = :id LIMIT 1");
    $upUser->execute(array(':id' => $userId));

    // 2. Marcar token como usado
    $upToken = $db->prepare("UPDATE email_verification_tokens SET used_at = NOW() WHERE id = :id LIMIT 1");
    $upToken->execute(array(':id' => $tokenId));

    // 3. Obtener datos para iniciar sesión automática
    $stmtUser = $db->prepare("
        SELECT u.*, e.nombre_empresa, e.plan, e.estado_plan, e.expiracion_prueba 
        FROM usuarios u
        JOIN empresas e ON u.empresa_id = e.id
        WHERE u.id = :id LIMIT 1
    ");
    $stmtUser->execute(array(':id' => $userId));
    $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);

    $db->commit();

    // Iniciar sesión (Copied logic from register.php)
    if ($userData) {
        $_SESSION['user_id'] = $userData['id'];
        $_SESSION['empresa_id'] = $userData['empresa_id'];
        $_SESSION['perfil'] = $userData['perfil'];
        $_SESSION['nombre'] = $userData['nombre'];
        $_SESSION['apellido'] = $userData['apellido'];
        $_SESSION['nombre_usuario'] = $userData['nombre_usuario'];
        $_SESSION['correo'] = $userData['correo'];
        $_SESSION['nombre_empresa'] = !empty($userData['nombre_empresa']) ? $userData['nombre_empresa'] : 'Mi Empresa';
        $_SESSION['plan'] = $userData['plan'];
        $_SESSION['estado_plan'] = $userData['estado_plan'];
        $_SESSION['expiracion_prueba'] = $userData['expiracion_prueba'];
    }

    agendamiento_verify_layout('¡Cuenta Activada!', '
        <div class="icon-box">✓</div>
        <h1>¡Cuenta activada con éxito!</h1>
        <p>Tu correo ha sido verificado correctamente. Ya puedes comenzar a gestionar tus citas y clientes.</p>
        <a class="btn" href="dashboard.php">Ir a mi Agenda</a>
    ');
    exit;

} catch (PDOException $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('verificar_cuenta Error: ' . $e->getMessage());
    agendamiento_verify_layout('Error', '<h1>Error</h1><p>Hubo un problema al activar tu cuenta. Por favor, contacta a soporte.</p>');
    exit;
}
?>
