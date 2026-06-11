<?php
/**
 * Login — AgendlyApp
 * Valida credenciales y establece sesión
 */
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Método no permitido.');
}

$usuario = sanitize(isset($_POST['usuario']) ? $_POST['usuario'] : '');
$clave = isset($_POST['clave']) ? $_POST['clave'] : '';

if (empty($usuario) || empty($clave)) {
    jsonResponse(false, 'Usuario y contraseña son requeridos.');
}

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión a la base de datos.');
}

try {
    // Search by username or email
    // Placeholders posicionales: en algunos hosts PDO nativo (EMULATE_PREPARES false)
    // arroja HY093 con dos nombres distintos enlazados al mismo valor en un OR.
    $stmt = $db->prepare("
        SELECT u.id, u.empresa_id, u.nombre, u.apellido, u.nombre_usuario, u.clave, u.correo, u.perfil, u.estado,
               e.nombre_empresa, e.estado_plan, e.expiracion_prueba, e.plan,
               CASE WHEN ud.usuario_id IS NOT NULL THEN 1 ELSE 0 END as esta_desactivado
        FROM usuarios u
        JOIN empresas e ON u.empresa_id = e.id
        LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id
        WHERE u.nombre_usuario = ? OR u.correo = ?
        LIMIT 1
    ");
    $stmt->execute(array($usuario, $usuario));

    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(false, 'Usuario no encontrado.');
    }

    if ($user['estado'] === 'pendiente') {
        jsonResponse(false, 'Tu cuenta está pendiente de activación. Por favor, revisa tu correo electrónico para activarla.');
    }

    if ($user['esta_desactivado']) {
        jsonResponse(false, 'Esta cuenta de usuario ha sido desactivada. Contacta al administrador.');
    }

    // REQUERIMIENTO: Bloquear login si la empresa está desactivada
    if ($user['estado_plan'] === 'desactivado') {
        jsonResponse(false, 'El usuario no puede iniciar sesión, por favor contacte con soporte@bddcomando.net');
    }

    // Si la prueba expiró (Próxima fase, pero preparamos la sesión)
    $_SESSION['estado_plan'] = $user['estado_plan'];
    $_SESSION['expiracion_prueba'] = $user['expiracion_prueba'];

    // Verify password
    if (!password_verify($clave, $user['clave'])) {
        jsonResponse(false, 'Contraseña incorrecta.');
    }

    // --- PLAN Y RESTRICCIONES (Fase 3) ---
    // Ya NO bloqueamos el login por plan expirado.
    // El usuario puede entrar en modo lectura.
    // El SuperAdmin (empresa 999) siempre tiene acceso total.
    // -------------------------------------

    // Set session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['empresa_id'] = $user['empresa_id'];
    $_SESSION['perfil'] = $user['perfil'];
    $_SESSION['nombre_usuario'] = $user['nombre_usuario'];
    $_SESSION['nombre'] = $user['nombre'];
    $_SESSION['apellido'] = isset($user['apellido']) ? $user['apellido'] : '';
    $_SESSION['nombre_empresa'] = $user['nombre_empresa'];
    $_SESSION['correo'] = $user['correo'];
    $_SESSION['plan'] = isset($user['plan']) ? $user['plan'] : 'inicio_gratis';

    // Update last login
    $stmt = $db->prepare("UPDATE usuarios SET last_login = NOW() WHERE id = :id");
    $stmt->execute(array(':id' => $user['id']));

    jsonResponse(true, '¡Bienvenido, ' . htmlspecialchars($user['nombre']) . '!', array(
        'redirect' => 'dashboard.php',
        'perfil' => $user['perfil']
    ));

} catch (PDOException $e) {
    error_log("Login error: " . $e->getMessage());
    jsonResponse(false, 'Error interno del servidor.');
}
?>
