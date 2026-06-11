<?php
/**
 * Formulario y confirmación de restablecimiento de contraseña (enlace de un solo uso).
 * Compatible con PHP 5.3+.
 */
require_once __DIR__ . '/php/config.php';

header('Content-Type: text/html; charset=utf-8');

function agendamiento_reset_escape($s)
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function agendamiento_reset_layout($title, $innerHtml)
{
    $t = agendamiento_reset_escape($title);
    $site = defined('SITE_NAME') ? agendamiento_reset_escape(SITE_NAME) : 'AgendlyApp';
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . $t . ' — ' . $site . '</title>';
    echo '<link rel="stylesheet" href="css/landing.css">';
    echo '<style>.reset-wrap{max-width:440px;margin:48px auto;padding:24px;background:#fff;border-radius:16px;box-shadow:0 10px 40px rgba(15,23,42,.12);}';
    echo '.reset-wrap h1{font-size:1.35rem;margin:0 0 12px;color:#0f172a;} .reset-wrap p{color:#475569;line-height:1.55;font-size:15px;}';
    echo '.reset-wrap .btn{display:inline-block;margin-top:16px;padding:12px 20px;border-radius:10px;background:#6366f1;color:#fff;text-decoration:none;font-weight:600;}';
    echo '.reset-form label{display:block;margin-top:14px;font-weight:600;color:#334155;font-size:14px;}';
    echo '.reset-form input{width:100%;box-sizing:border-box;padding:12px;border:1px solid #e2e8f0;border-radius:10px;margin-top:6px;font-size:15px;}';
    echo '.reset-msg{margin-top:14px;padding:12px;border-radius:10px;font-size:14px;} .reset-msg.err{background:#fef2f2;color:#b91c1c;} .reset-msg.ok{background:#ecfdf5;color:#047857;}';
    echo '</style></head><body style="background:#f1f5f9;">';
    echo '<div class="reset-wrap">' . $innerHtml . '</div></body></html>';
}

$tokenGet = isset($_GET['t']) ? trim($_GET['t']) : '';
$tokenPost = isset($_POST['t']) ? trim($_POST['t']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $tokenPost;
    $clave = isset($_POST['nueva_clave']) ? $_POST['nueva_clave'] : '';
    $clave2 = isset($_POST['nueva_clave_confirm']) ? $_POST['nueva_clave_confirm'] : '';

    if ($token === '' || !preg_match('/^[a-f0-9]{40,64}$/i', $token)) {
        agendamiento_reset_layout('Enlace no válido', '<h1>Enlace no válido</h1><p>El enlace de restablecimiento no es válido. Solicite uno nuevo desde la página de inicio de sesión.</p><a class="btn" href="index.html">Volver al inicio</a>');
        exit;
    }

    if (strlen($clave) < 8) {
        agendamiento_reset_layout('Restablecer contraseña', '<h1>Nueva contraseña</h1><p class="reset-msg err">La contraseña debe tener al menos 8 caracteres.</p>' . agendamiento_reset_form_html($token));
        exit;
    }
    if ($clave !== $clave2) {
        agendamiento_reset_layout('Restablecer contraseña', '<h1>Nueva contraseña</h1><p class="reset-msg err">Las contraseñas no coinciden.</p>' . agendamiento_reset_form_html($token));
        exit;
    }

    $db = getDBConnection();
    if (!$db) {
        agendamiento_reset_layout('Error', '<h1>Error de sistema</h1><p>No se pudo conectar a la base de datos. Intente más tarde o contacte a soporte@bddcomando.net.</p><a class="btn" href="index.html">Volver al inicio</a>');
        exit;
    }

    $tokenHash = hash('sha256', $token);

    try {
        $db->beginTransaction();

        $stmt = $db->prepare("
            SELECT id, usuario_id
            FROM password_reset_tokens
            WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW()
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute(array(':h' => $tokenHash));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $db->rollBack();
            agendamiento_reset_layout('Enlace no disponible', '<h1>Enlace no disponible</h1><p>El enlace de restablecimiento no es válido, <strong>ya fue utilizado</strong> o ha expirado. Debe solicitar un <strong>nuevo</strong> correo de restablecimiento desde la página de inicio de sesión.</p><a class="btn" href="index.html">Volver al inicio</a>');
            exit;
        }

        $uid = (int) $row['usuario_id'];
        $tid = (int) $row['id'];

        $claveHash = password_hash($clave, PASSWORD_BCRYPT);
        $up = $db->prepare("UPDATE usuarios SET clave = :c WHERE id = :id LIMIT 1");
        $up->execute(array(':c' => $claveHash, ':id' => $uid));

        $mark = $db->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL LIMIT 1");
        $mark->execute(array(':id' => $tid));

        if ($mark->rowCount() !== 1) {
            $db->rollBack();
            agendamiento_reset_layout('Enlace no disponible', '<h1>Enlace no disponible</h1><p>El enlace ya no puede utilizarse. Solicite un nuevo restablecimiento desde la página de inicio de sesión.</p><a class="btn" href="index.html">Volver al inicio</a>');
            exit;
        }

        $db->commit();

        agendamiento_reset_layout('Contraseña actualizada', '<h1>Contraseña actualizada</h1><p>Su contraseña se ha restablecido correctamente. Ya puede iniciar sesión con la nueva clave.</p><a class="btn" href="index.html">Ir al inicio de sesión</a>');
        exit;

    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('restablecer_clave POST: ' . $e->getMessage());
        agendamiento_reset_layout('Error', '<h1>Error</h1><p>No se pudo completar el cambio. Intente nuevamente o contacte a soporte@bddcomando.net.</p><a class="btn" href="index.html">Volver al inicio</a>');
        exit;
    }
}

function agendamiento_reset_form_html($tokenRaw)
{
    $tv = agendamiento_reset_escape($tokenRaw);
    $html = '<form class="reset-form" method="post" action="restablecer_clave.php">';
    $html .= '<input type="hidden" name="t" value="' . $tv . '">';
    $html .= '<label for="nueva_clave">Nueva contraseña</label>';
    $html .= '<input type="password" id="nueva_clave" name="nueva_clave" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres">';
    $html .= '<label for="nueva_clave_confirm">Repita la contraseña</label>';
    $html .= '<input type="password" id="nueva_clave_confirm" name="nueva_clave_confirm" required minlength="8" autocomplete="new-password" placeholder="Confirme la contraseña">';
    $html .= '<button type="submit" class="btn" style="border:0;cursor:pointer;width:100%;margin-top:20px;">Guardar nueva contraseña</button>';
    $html .= '</form>';
    return $html;
}

if ($tokenGet === '' || !preg_match('/^[a-f0-9]{40,64}$/i', $tokenGet)) {
    agendamiento_reset_layout('Restablecer contraseña', '<h1>Restablecer contraseña</h1><p>Debe abrir el enlace que recibió por correo. Si el enlace ya no funciona, solicite uno nuevo desde la opción «Olvidé mi contraseña» en la página de inicio de sesión.</p><a class="btn" href="index.html">Ir al inicio</a>');
    exit;
}

$db = getDBConnection();
if (!$db) {
    agendamiento_reset_layout('Error', '<h1>Error de sistema</h1><p>No se pudo verificar el enlace. Intente más tarde.</p><a class="btn" href="index.html">Volver al inicio</a>');
    exit;
}

$tokenHash = hash('sha256', $tokenGet);
try {
    $stmt = $db->prepare("
        SELECT id FROM password_reset_tokens
        WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute(array(':h' => $tokenHash));
    $ok = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('restablecer_clave GET: ' . $e->getMessage());
    $ok = false;
}

if (!$ok) {
    agendamiento_reset_layout('Enlace no disponible', '<h1>Enlace no disponible</h1><p>El enlace de restablecimiento no es válido, <strong>ya fue utilizado</strong> o ha expirado. Debe solicitar un <strong>nuevo</strong> correo desde la página de inicio de sesión.</p><a class="btn" href="index.html">Volver al inicio</a>');
    exit;
}

agendamiento_reset_layout('Restablecer contraseña', '<h1>Nueva contraseña</h1><p>Indique su nueva contraseña y confírmela. Este enlace solo puede usarse una vez.</p>' . agendamiento_reset_form_html($tokenGet));
exit;
