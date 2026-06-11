<?php
/**
 * Registro (cuenta personal / empresa) — AgendlyApp
 * Compatible con PHP 5.3+ (array(), password_compat vía config).
 *
 * Modelo de negocio: cada cuenta tiene una fila en `empresas` (plan inicio_gratis)
 * y el primer usuario es `administrador`, coherente con el esquema actual (empresa_id NOT NULL).
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/mensajes_envio_log.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Método no permitido.');
}

// 1. CAPTURA — Sincronizado con landing.js (nombre_empresa, rif, direccion) y nombres legacy
$nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
$apellido = sanitize(isset($_POST['apellido']) ? $_POST['apellido'] : '');
$telefono_prefijo = sanitize(isset($_POST['telefono_prefijo']) ? $_POST['telefono_prefijo'] : '');
$telefono = sanitize(isset($_POST['telefono']) ? $_POST['telefono'] : '');

$identificacion = '';
if (!empty($_POST['identificacion'])) {
    $identificacion = sanitize($_POST['identificacion']);
} elseif (!empty($_POST['rif'])) {
    $identificacion = sanitize($_POST['rif']);
}

$direccion = '';
if (!empty($_POST['direccion_residencia'])) {
    $direccion = sanitize($_POST['direccion_residencia']);
} elseif (!empty($_POST['direccion'])) {
    $direccion = sanitize($_POST['direccion']);
}

$correo         = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');
$nombre_usuario = sanitize(isset($_POST['nombre_usuario']) ? $_POST['nombre_usuario'] : '');
$clave          = isset($_POST['clave']) ? $_POST['clave'] : '';

// --- LÓGICA DE REENVÍO DE LINK ---
if (isset($_POST['resend']) && $_POST['resend'] == '1') {
    if (empty($correo) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, 'Correo no válido para reenvío.');
    }
    $db = getDBConnection();
    $stmt = $db->prepare("SELECT id, nombre, empresa_id, estado FROM usuarios WHERE correo = :c LIMIT 1");
    $stmt->execute(array(':c' => $correo));
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(false, 'El correo no está registrado.');
    }
    if ($user['estado'] !== 'pendiente') {
        jsonResponse(false, 'Esta cuenta ya está activa o no requiere verificación.');
    }

    require_once __DIR__ . '/email_verification_send.php';
    $mailOk = enviar_verificacion_email($db, $user['id'], $correo, $user['nombre'], $user['empresa_id']);
    
    if ($mailOk) {
        jsonResponse(true, 'Enlace de activación reenviado correctamente.');
    } else {
        jsonResponse(false, 'No se pudo enviar el correo en este momento.');
    }
    exit;
}
// ---------------------------------

// Validaciones (formulario público exige nombre, apellido, identificación, teléfono y dirección)
if (empty($nombre) || empty($apellido) || empty($identificacion) || empty($telefono_prefijo) || empty($telefono) || empty($direccion)
    || empty($correo) || empty($nombre_usuario) || empty($clave)) {
    jsonResponse(false, 'Los campos obligatorios están vacíos.');
}

if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 'Correo electrónico no válido.');
}

if (strlen($clave) < 8) {
    jsonResponse(false, 'La contraseña debe tener al menos 8 caracteres.');
}

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error crítico: No se pudo conectar a la base de datos.');
}

try {
    // Duplicados: dos consultas evitan rarezas de PDO nativo con OR y placeholders
    $stmt = $db->prepare("SELECT id FROM usuarios WHERE correo = :correo LIMIT 1");
    $stmt->execute(array(':correo' => $correo));
    if ($stmt->fetch()) {
        jsonResponse(false, 'El correo o nombre de usuario ya está registrado.');
    }
    $stmt = $db->prepare("SELECT id FROM usuarios WHERE nombre_usuario = :usuario LIMIT 1");
    $stmt->execute(array(':usuario' => $nombre_usuario));
    if ($stmt->fetch()) {
        jsonResponse(false, 'El correo o nombre de usuario ya está registrado.');
    }

    $db->beginTransaction();

    $nombreCompleto = trim($nombre . ' ' . $apellido);
    $stmt = $db->prepare("
        INSERT INTO empresas (nombre_empresa, rif, direccion, correo, plan, estado_plan, expiracion_prueba, fecha_inicio_plan, created_at)
        VALUES (:nombre, :rif, :dir, :correo, 'inicio_gratis', 'prueba', DATE_ADD(NOW(), INTERVAL 15 DAY), NOW(), NOW())
    ");
    $stmt->execute(array(
        ':nombre' => $nombreCompleto,
        ':rif'    => $identificacion,
        ':dir'    => $direccion,
        ':correo' => $correo
    ));
    $empresaId = $db->lastInsertId();

    $perfil = 'administrador';
    $estado = 'pendiente';

    $claveHash = password_hash($clave, PASSWORD_BCRYPT);
    $stmt = $db->prepare("
        INSERT INTO usuarios (empresa_id, nombre, apellido, telefono, nombre_usuario, clave, correo, perfil, estado, created_at)
        VALUES (:empresa_id, :nombre, :apellido, :telefono, :usuario, :clave, :correo, :perfil, :estado, NOW())
    ");

    $stmt->execute(array(
        ':empresa_id' => $empresaId,
        ':nombre'     => $nombre,
        ':apellido'   => $apellido,
        ':telefono'   => $telefono_prefijo . $telefono,
        ':usuario'    => $nombre_usuario,
        ':clave'      => $claveHash,
        ':correo'     => $correo,
        ':perfil'     => $perfil,
        ':estado'     => $estado
    ));

    $userId = $db->lastInsertId();

    $db->commit();

    // Enviamos el correo de verificación (reemplaza al de bienvenida inmediata)
    require_once __DIR__ . '/email_verificacion_send.php';
    $mailOk = enviar_verificacion_email($db, $userId, $correo, $nombre, $empresaId);

    if (!$mailOk) {
        error_log('Register Verification Email: fallo al enviar a ' . $correo);
    }

    jsonResponse(true, '¡Registro exitoso! Por favor, revisa tu correo para activar tu cuenta.', array(
        'requires_verification' => true,
        'email' => $correo
    ));

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Register Error: ' . $e->getMessage());
    jsonResponse(false, 'Error de Base de Datos: ' . $e->getMessage());
}
