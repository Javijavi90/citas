<?php
/**
 * Verificación de Código — AgendlyApp
 * Valida código → registra empresa y usuario admin → auto-login
 */
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Método no permitido.');
}

$correo = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');
$codigo = sanitize(isset($_POST['codigo']) ? $_POST['codigo'] : '');

if (empty($correo) || empty($codigo)) {
    jsonResponse(false, 'Correo y código son requeridos.');
}

if (strlen($codigo) !== 6) {
    jsonResponse(false, 'El código debe tener 6 dígitos.');
}

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión a BD.');
}

try {
    // Buscar código válido
    $stmt = $db->prepare("
        SELECT id, codigo, expira_en, intentos 
        FROM codigos_verificacion 
        WHERE correo = :correo AND usado = 0 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute(array(':correo' => $correo));
    $record = $stmt->fetch();

    if (!$record) {
        jsonResponse(false, 'No se encontró un código pendiente para este correo. Solicita uno nuevo.');
    }

    // Check expiry
    if (strtotime($record['expira_en']) < time()) {
        jsonResponse(false, 'El código ha expirado. Solicita uno nuevo.');
    }

    // Check max attempts (5)
    if ($record['intentos'] >= 5) {
        jsonResponse(false, 'Has superado el número máximo de intentos. Solicita un nuevo código.');
    }

    // Validate code
    if ($record['codigo'] !== $codigo) {
        // Increment attempts
        $stmt = $db->prepare("UPDATE codigos_verificacion SET intentos = intentos + 1 WHERE id = :id");
        $stmt->execute(array(':id' => $record['id']));

        $remaining = 5 - ($record['intentos'] + 1);
        jsonResponse(false, "Código incorrecto. Te quedan $remaining intentos.");
    }

    // ✅ Code is valid! — Register the company and user
    // Get temp data from session
    $tempData = isset($_SESSION['registro_temp']) ? $_SESSION['registro_temp'] : null;

    if (!$tempData || $tempData['correo'] !== $correo) {
        jsonResponse(false, 'Sesión de registro expirada. Por favor, vuelve a registrarte.');
    }

    $db->beginTransaction();

    // 1. Insert empresa
    $stmt = $db->prepare("
        INSERT INTO empresas (nombre_empresa, rif, direccion, correo, created_at) 
        VALUES (:nombre, :rif, :dir, :correo, NOW())
    ");
    $stmt->execute(array(
        ':nombre' => $tempData['nombre_empresa'],
        ':rif' => $tempData['rif'],
        ':dir' => $tempData['direccion'],
        ':correo' => $tempData['correo']
    ));
    $empresaId = $db->lastInsertId();

    // 2. Insert usuario administrador
    $stmt = $db->prepare("
        INSERT INTO usuarios (empresa_id, nombre, apellido, nombre_usuario, clave, correo, perfil, created_at)
        VALUES (:empresa_id, :nombre, '', :usuario, :clave, :correo, 'administrador', NOW())
    ");
    $stmt->execute(array(
        ':empresa_id' => $empresaId,
        ':nombre' => $tempData['nombre_empresa'],
        ':usuario' => $tempData['nombre_usuario'],
        ':clave' => $tempData['clave_hash'],
        ':correo' => $tempData['correo']
    ));
    $userId = $db->lastInsertId();

    // 3. Mark code as used
    $stmt = $db->prepare("UPDATE codigos_verificacion SET usado = 1 WHERE id = :id");
    $stmt->execute(array(':id' => $record['id']));

    $db->commit();

    // 4. Auto-login
    $_SESSION['user_id'] = $userId;
    $_SESSION['empresa_id'] = $empresaId;
    $_SESSION['perfil'] = 'administrador';
    $_SESSION['nombre_usuario'] = $tempData['nombre_usuario'];
    $_SESSION['nombre_empresa'] = $tempData['nombre_empresa'];
    $_SESSION['correo'] = $tempData['correo'];

    // Clear temp data
    unset($_SESSION['registro_temp']);

    jsonResponse(true, '¡Registro exitoso! Bienvenido a AgendlyApp.', array(
        'redirect' => 'dashboard.php'
    ));

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log("Verification error: " . $e->getMessage());
    jsonResponse(false, 'Error interno del servidor.');
}
?>
