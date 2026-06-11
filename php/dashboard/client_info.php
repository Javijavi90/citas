<?php
/**
 * Client Info — AgendlyApp
 * GET: obtener datos de la empresa
 * POST: actualizar datos de la empresa (solo admin)
 */
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión a BD.');
}

$empresaId = $_SESSION['empresa_id'];

// ---- GET: Obtener datos ----
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['action']) ? $_GET['action'] : '') === 'get') {
    try {
        $stmt = $db->prepare("SELECT nombre, apellido, correo, telefono, nombre_usuario FROM usuarios WHERE id = :user_id LIMIT 1");
        $stmt->execute(array(':user_id' => $_SESSION['user_id']));
        $user = $stmt->fetch();

        $stmt = $db->prepare("SELECT nombre_empresa, rif, direccion, correo FROM empresas WHERE id = :empresa_id LIMIT 1");
        $stmt->execute(array(':empresa_id' => $empresaId));
        $empresa = $stmt->fetch();

        if ($user && $empresa) {
            jsonResponse(true, 'Datos obtenidos.', array('user' => $user, 'empresa' => $empresa));
        } else {
            jsonResponse(false, 'No se encontraron datos de usuario o empresa.');
        }
    } catch (PDOException $e) {
        error_log("Client info GET error: " . $e->getMessage());
        jsonResponse(false, 'Error al obtener datos.');
    }
}

// ---- POST: Actualizar datos ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdmin();

    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action !== 'update') {
        jsonResponse(false, 'Acción no válida.');
    }

    $nombre_empresa = sanitize(isset($_POST['nombre_empresa']) ? $_POST['nombre_empresa'] : '');
    $rif = sanitize(isset($_POST['rif']) ? $_POST['rif'] : '');
    $direccion = sanitize(isset($_POST['direccion']) ? $_POST['direccion'] : '');
    $correo = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');

    if (empty($nombre_empresa) || empty($rif) || empty($direccion) || empty($correo)) {
        jsonResponse(false, 'Todos los campos son obligatorios.');
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, 'Correo electrónico no válido.');
    }

    try {
        // Check if email/rif already used by another company
        $stmt = $db->prepare("
            SELECT id FROM empresas 
            WHERE (rif = :rif OR correo = :correo) AND id != :empresa_id 
            LIMIT 1
        ");
        $stmt->execute(array(
            ':rif' => $rif,
            ':correo' => $correo,
            ':empresa_id' => $empresaId
        ));

        if ($stmt->fetch()) {
            jsonResponse(false, 'El RIF o correo ya está registrado por otra empresa.');
        }

        // Update empresa
        $stmt = $db->prepare("
            UPDATE empresas 
            SET nombre_empresa = :nombre, rif = :rif, direccion = :dir, correo = :correo, updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(array(
            ':nombre' => $nombre_empresa,
            ':rif' => $rif,
            ':dir' => $direccion,
            ':correo' => $correo,
            ':id' => $empresaId
        ));

        // Update session
        $_SESSION['nombre_empresa'] = $nombre_empresa;
        $_SESSION['correo'] = $correo;

        jsonResponse(true, 'Información actualizada correctamente.');

    } catch (PDOException $e) {
        error_log("Client info UPDATE error: " . $e->getMessage());
        jsonResponse(false, 'Error al actualizar datos.');
    }
}

jsonResponse(false, 'Solicitud no válida.');
?>
