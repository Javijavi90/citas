<?php
/**
 * Admin — AgendlyApp
 * Cambiar contraseña + Agregar usuarios (solo admin)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../plan_guard.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión a BD.');
}

$empresaId = $_SESSION['empresa_id'];
$userId = $_SESSION['user_id'];
$perfil = isset($_SESSION['perfil']) ? strtolower($_SESSION['perfil']) : '';

// Permitir GET para algunas acciones de lectura y POST para el resto
$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'POST' && $method !== 'GET') {
    jsonResponse(false, 'Método no permitido.');
}

$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';

// ==========================================
// CAMBIAR CONTRASEÑA
// ==========================================
if ($action === 'change_password') {
    $passActual = isset($_POST['pass_actual']) ? $_POST['pass_actual'] : '';
    $passNueva = isset($_POST['pass_nueva']) ? $_POST['pass_nueva'] : '';

    if (empty($passActual) || empty($passNueva)) {
        jsonResponse(false, 'Ambos campos son obligatorios.');
    }

    if (strlen($passNueva) < 8) {
        jsonResponse(false, 'La nueva contraseña debe tener al menos 8 caracteres.');
    }

    try {
        // Get current password hash
        $stmt = $db->prepare("SELECT clave FROM usuarios WHERE id = :id");
        $stmt->execute(array(':id' => $userId));
        $user = $stmt->fetch();

        if (!$user) {
            jsonResponse(false, 'Usuario no encontrado.');
        }

        // Verify current password
        if (!password_verify($passActual, $user['clave'])) {
            jsonResponse(false, 'La contraseña actual es incorrecta.');
        }

        // Update password
        $newHash = password_hash($passNueva, PASSWORD_BCRYPT);
        $stmt = $db->prepare("UPDATE usuarios SET clave = :clave, updated_at = NOW() WHERE id = :id");
        $stmt->execute(array(':clave' => $newHash, ':id' => $userId));

        jsonResponse(true, 'Contraseña actualizada correctamente.');

    } catch (PDOException $e) {
        error_log("Change password error: " . $e->getMessage());
        jsonResponse(false, 'Error al cambiar contraseña.');
    }
}

// ==========================================
// AGREGAR NUEVO USUARIO
// ==========================================
if ($action === 'add_user') {
    requireAdmin();

    // --- Restriccion de Plan: verificar si puede crear usuarios ---
    $canAdd = canCreateUser($db, $empresaId);
    if (!$canAdd['allowed']) {
        jsonResponse(false, $canAdd['reason']);
    }

    $nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
    $apellido = sanitize(isset($_POST['apellido']) ? $_POST['apellido'] : '');
    $telefono = sanitize(isset($_POST['telefono']) ? $_POST['telefono'] : '');
    $correo = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');
    $nombreUsuario = sanitize(isset($_POST['nombre_usuario']) ? $_POST['nombre_usuario'] : '');
    $clave = isset($_POST['clave']) ? $_POST['clave'] : '';
    $perfil = sanitize(isset($_POST['perfil']) ? $_POST['perfil'] : '');

    // Lista de campos obligatorios y sus etiquetas para mensajes de error
    $requiredFields = array(
        'nombre' => 'Nombre',
        'apellido' => 'Apellido',
        'telefono' => 'Teléfono',
        'correo' => 'Correo Electrónico',
        'nombre_usuario' => 'Nombre de Usuario',
        'clave' => 'Contraseña',
        'perfil' => 'Perfil'
    );

    foreach ($requiredFields as $field => $label) {
        $val = isset($_POST[$field]) ? $_POST[$field] : '';
        if (trim($val) === '') {
            jsonResponse(false, "El campo $label es obligatorio.");
        }
    }

    if (strlen($clave) < 8) {
        jsonResponse(false, 'La contraseña debe tener al menos 8 caracteres.');
    }

    if (!in_array($perfil, array('administrador', 'estandar'))) {
        jsonResponse(false, 'Perfil no válido. Use: administrador o estandar.');
    }

    try {
        // Check if username already exists
        $stmt = $db->prepare("SELECT id FROM usuarios WHERE nombre_usuario = :usuario LIMIT 1");
        $stmt->execute(array(':usuario' => $nombreUsuario));

        if ($stmt->fetch()) {
            jsonResponse(false, 'El nombre de usuario ya existe. Elige otro.');
        }

        // Create user
        $claveHash = password_hash($clave, PASSWORD_BCRYPT);

        $stmt = $db->prepare("
            INSERT INTO usuarios (empresa_id, nombre, apellido, telefono, correo, nombre_usuario, clave, perfil, created_at)
            VALUES (:empresa_id, :nombre, :apellido, :telefono, :correo, :usuario, :clave, :perfil, NOW())
        ");
        $stmt->execute(array(
            ':empresa_id' => $empresaId,
            ':nombre' => $nombre,
            ':apellido' => $apellido,
            ':telefono' => $telefono,
            ':correo' => $correo,
            ':usuario' => $nombreUsuario,
            ':clave' => $claveHash,
            ':perfil' => $perfil
        ));

        $newUserId = $db->lastInsertId();

        // Guardar sucursales asociadas
        $sucursalIds = isset($_POST['sucursales']) ? explode(',', $_POST['sucursales']) : array();
        if (!empty($sucursalIds)) {
            $stmtUs = $db->prepare("INSERT INTO usuarios_sucursales (usuario_id, sucursal_id) VALUES (:u, :s)");
            foreach ($sucursalIds as $sid) {
                if (!empty($sid)) {
                    $stmtUs->execute(array(':u' => $newUserId, ':s' => (int)$sid));
                }
            }
        }

        jsonResponse(true, "Usuario '$nombreUsuario' creado exitosamente.", array(
            'user_id' => $newUserId
        ));

    } catch (PDOException $e) {
        error_log("Add user error: " . $e->getMessage());
        jsonResponse(false, 'Error al crear usuario.');
    }
}

// ==========================================
// AGREGAR NUEVA SUCURSAL
// ==========================================
if ($action === 'add_branch') {
    requireAdmin();
    $nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
    $direccion = sanitize(isset($_POST['direccion']) ? $_POST['direccion'] : '');
    $responsable = sanitize(isset($_POST['responsable']) ? $_POST['responsable'] : '');
    $contacto = sanitize(isset($_POST['contacto']) ? $_POST['contacto'] : '');

    $requiredFields = array(
        'nombre' => 'Nombre',
        'direccion' => 'Dirección',
        'responsable' => 'Responsable',
        'contacto' => 'Teléfono de Contacto'
    );

    foreach ($requiredFields as $field => $label) {
        $val = isset($_POST[$field]) ? $_POST[$field] : '';
        if (trim($val) === '') {
            jsonResponse(false, "El campo $label es obligatorio.");
        }
    }

    // --- Restriccion de Plan: verificar si puede crear sucursales ---
    if ($perfil !== 'superadmin') {
        $canAdd = canCreateBranch($db, $empresaId);
        if (!$canAdd['allowed']) {
            jsonResponse(false, $canAdd['reason']);
        }
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO sucursales (empresa_id, nombre, direccion, responsable, contacto, created_at)
            VALUES (:empresa_id, :nombre, :direccion, :responsable, :contacto, NOW())
        ");
        $stmt->execute(array(
            ':empresa_id' => $empresaId,
            ':nombre' => $nombre,
            ':direccion' => $direccion,
            ':responsable' => $responsable,
            ':contacto' => $contacto
        ));

        $newBranchId = $db->lastInsertId();

        // Guardar usuarios asociados
        $userIds = isset($_POST['usuarios']) ? explode(',', $_POST['usuarios']) : array();
        if (!empty($userIds)) {
            $stmtUs = $db->prepare("INSERT INTO usuarios_sucursales (usuario_id, sucursal_id) VALUES (:u, :s)");
            foreach ($userIds as $uid) {
                if (!empty($uid)) {
                    $stmtUs->execute(array(':u' => (int)$uid, ':s' => $newBranchId));
                }
            }
        }

        jsonResponse(true, "Sucursal '$nombre' creada exitosamente.", array('branch_id' => $newBranchId));

    } catch (PDOException $e) {
        error_log("Add branch error: " . $e->getMessage());
        jsonResponse(false, 'Error al registrar sucursal.');
    }
}

// ==========================================
// LISTAR USUARIOS (Para gestión)
// ==========================================
if ($action === 'list_users') {
    requireAdmin();
    
    // Si es superadmin y viene empresa_id por GET, filtramos por esa empresa.
    // Si es superadmin y NO viene empresa_id, mostramos todos (1=1).
    // Si NO es superadmin, siempre filtramos por su propia empresa.
    $targetEmpresa = ($perfil === 'superadmin' && isset($_GET['empresa_id'])) ? (int)$_GET['empresa_id'] : $empresaId;
    
    $where = "u.empresa_id = :empresa_id";
    $params = array(':empresa_id' => $targetEmpresa);

    if ($perfil === 'superadmin' && !isset($_GET['empresa_id'])) {
        $where = "1=1";
        $params = array();
    }

    try {
        $stmt = $db->prepare("
            SELECT u.id, u.nombre, u.apellido, u.telefono, u.correo, u.nombre_usuario, u.perfil, u.created_at,
                   (SELECT GROUP_CONCAT(sucursal_id) FROM usuarios_sucursales WHERE usuario_id = u.id) as sucursales,
                   CASE WHEN ud.usuario_id IS NOT NULL THEN 1 ELSE 0 END as esta_desactivado,
                   e.nombre_empresa
            FROM usuarios u
            JOIN empresas e ON u.empresa_id = e.id
            LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id
            WHERE $where 
            ORDER BY u.nombre ASC
        ");
        $stmt->execute($params);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        jsonResponse(true, 'Lista de usuarios cargada.', array('data' => $users));

    } catch (PDOException $e) {
        error_log("List users error: " . $e->getMessage());
        jsonResponse(false, 'Error al cargar lista de usuarios.');
    }
}

// ==========================================
// ACTUALIZAR USUARIO EXISTENTE
// ==========================================
if ($action === 'update_user') {
    requireAdmin();
    $targetUserId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
    $apellido = sanitize(isset($_POST['apellido']) ? $_POST['apellido'] : '');
    $telefono = sanitize(isset($_POST['telefono']) ? $_POST['telefono'] : '');
    $correo = sanitize(isset($_POST['correo']) ? $_POST['correo'] : '');
    $nombreUsuario = sanitize(isset($_POST['nombre_usuario']) ? $_POST['nombre_usuario'] : '');
    $perfilTarget = sanitize(isset($_POST['perfil']) ? $_POST['perfil'] : '');
    $clave = isset($_POST['clave']) ? $_POST['clave'] : '';

    if (!$targetUserId || empty($nombre) || empty($apellido) || empty($telefono) || empty($correo) || empty($nombreUsuario) || empty($perfilTarget)) {
        jsonResponse(false, 'Faltan campos obligatorios para la actualización.');
    }

    // En plan gratuito, el usuario no puede cambiar el perfil de su propia cuenta.
    if (isset($_SESSION['plan']) && $_SESSION['plan'] === 'inicio_gratis' && $targetUserId === $userId) {
        $perfilTarget = isset($_SESSION['perfil']) ? $_SESSION['perfil'] : $perfilTarget;
    }

    try {
        // Verificar que el usuario pertenece a la misma empresa
        $stmt = $db->prepare("SELECT id, perfil FROM usuarios WHERE id = :id AND empresa_id = :emp_id");
        $stmt->execute(array(':id' => $targetUserId, ':emp_id' => $empresaId));
        $targetUserRecord = $stmt->fetch();
        
        if (!$targetUserRecord) {
            jsonResponse(false, 'Usuario no encontrado o sin permisos.');
        }

        // Proteger el perfil superadmin
        if ($targetUserRecord['perfil'] === 'superadmin') {
            $perfilTarget = 'superadmin';
        } else if ($perfilTarget === 'superadmin' && $targetUserRecord['perfil'] !== 'superadmin') {
            jsonResponse(false, 'No se puede ascender a superadmin a un usuario regular.');
        }

        // Verificar si el nombre de usuario ya existe en OTRO registro
        $stmt = $db->prepare("SELECT id FROM usuarios WHERE nombre_usuario = :user AND id <> :id LIMIT 1");
        $stmt->execute(array(':user' => $nombreUsuario, ':id' => $targetUserId));
        if ($stmt->fetch()) {
            jsonResponse(false, 'El nombre de usuario ya está en uso por otra persona.');
        }

        // Construir query dinámico (contraseña opcional)
        $sql = "UPDATE usuarios SET nombre = :nom, apellido = :ape, telefono = :tel, correo = :correo, nombre_usuario = :user, perfil = :perf, updated_at = NOW()";
        $params = array(
            ':nom' => $nombre,
            ':ape' => $apellido,
            ':tel' => $telefono,
            ':correo' => $correo,
            ':user' => $nombreUsuario,
            ':perf' => $perfilTarget,
            ':id' => $targetUserId
        );

        if (!empty($clave)) {
            if (strlen($clave) < 8) {
                jsonResponse(false, 'La nueva contraseña debe tener al menos 8 caracteres.');
            }
            $sql .= ", clave = :clave";
            $params[':clave'] = password_hash($clave, PASSWORD_BCRYPT);
        }

        $sql .= " WHERE id = :id";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        // Sincronizar sucursales
        $sucursalIds = isset($_POST['sucursales']) ? explode(',', $_POST['sucursales']) : array();
        // Borrar actuales
        $stmtDel = $db->prepare("DELETE FROM usuarios_sucursales WHERE usuario_id = :uid");
        $stmtDel->execute(array(':uid' => $targetUserId));
        // Insertar nuevas
        if (!empty($sucursalIds)) {
            $stmtIns = $db->prepare("INSERT INTO usuarios_sucursales (usuario_id, sucursal_id) VALUES (:u, :s)");
            foreach ($sucursalIds as $sid) {
                if (!empty($sid)) {
                    $stmtIns->execute(array(':u' => $targetUserId, ':s' => (int)$sid));
                }
            }
        }

        jsonResponse(true, 'Usuario actualizado correctamente.');

    } catch (PDOException $e) {
        error_log("Update user error: " . $e->getMessage());
        jsonResponse(false, 'Error al actualizar usuario.');
    }
}

// ==========================================
// LISTAR SUCURSALES (Para gestión)
// ==========================================
if ($action === 'list_branches') {
    requireAdmin();
    try {
        $where = "s.empresa_id = :empresa_id";
        $params = array(':empresa_id' => $empresaId);
        $join = "";
        $selectExtra = "";

        if ($perfil === 'superadmin') {
            $where = "1=1";
            $params = array();
            $join = "JOIN empresas e ON s.empresa_id = e.id";
            $selectExtra = ", e.nombre_empresa";
        }

        $stmt = $db->prepare("
            SELECT s.id, s.nombre, s.direccion, s.responsable, s.contacto, s.created_at,
                   (SELECT GROUP_CONCAT(usuario_id) FROM usuarios_sucursales WHERE sucursal_id = s.id) as usuarios
                   $selectExtra
            FROM sucursales s
            $join
            WHERE $where 
            ORDER BY s.nombre ASC
        ");
        $stmt->execute($params);
        $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

        jsonResponse(true, 'Lista de sucursales cargada.', array('data' => $branches));

    } catch (PDOException $e) {
        error_log("List branches error: " . $e->getMessage());
        jsonResponse(false, 'Error al cargar lista de sucursales.');
    }
}

// ==========================================
// ACTUALIZAR SUCURSAL EXISTENTE
// ==========================================
if ($action === 'update_branch') {
    requireAdmin();
    $targetBranchId = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
    $direccion = sanitize(isset($_POST['direccion']) ? $_POST['direccion'] : '');
    $responsable = sanitize(isset($_POST['responsable']) ? $_POST['responsable'] : '');
    $contacto = sanitize(isset($_POST['contacto']) ? $_POST['contacto'] : '');

    if (!$targetBranchId || empty($nombre) || empty($direccion) || empty($responsable) || empty($contacto)) {
        jsonResponse(false, 'Todos los campos son obligatorios para actualizar.');
    }

    try {
        // Verificar que la sucursal pertenece a la misma empresa (excepto superadmin)
        if ($perfil !== 'superadmin') {
            $stmt = $db->prepare("SELECT id FROM sucursales WHERE id = :id AND empresa_id = :emp_id");
            $stmt->execute(array(':id' => $targetBranchId, ':emp_id' => $empresaId));
            if (!$stmt->fetch()) {
                jsonResponse(false, 'Sucursal no encontrada o sin permisos.');
            }
        }

        $stmt = $db->prepare("
            UPDATE sucursales 
            SET nombre = :nom, direccion = :dir, responsable = :res, contacto = :con, updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute(array(
            ':nom' => $nombre,
            ':dir' => $direccion,
            ':res' => $responsable,
            ':con' => $contacto,
            ':id' => $targetBranchId
        ));

        // Sincronizar usuarios
        $userIds = isset($_POST['usuarios']) ? explode(',', $_POST['usuarios']) : array();
        // Borrar actuales
        $stmtDel = $db->prepare("DELETE FROM usuarios_sucursales WHERE sucursal_id = :sid");
        $stmtDel->execute(array(':sid' => $targetBranchId));
        // Insertar nuevos
        if (!empty($userIds)) {
            $stmtIns = $db->prepare("INSERT INTO usuarios_sucursales (usuario_id, sucursal_id) VALUES (:u, :s)");
            foreach ($userIds as $uid) {
                if (!empty($uid)) {
                    $stmtIns->execute(array(':u' => (int)$uid, ':s' => $targetBranchId));
                }
            }
        }

        jsonResponse(true, 'Sucursal actualizada correctamente.');

    } catch (PDOException $e) {
        error_log("Update branch error: " . $e->getMessage());
        jsonResponse(false, 'Error al actualizar sucursal.');
    }
}

// ==========================================
// DESACTIVAR USUARIO
// ==========================================
if ($action === 'deactivate_user') {
    requireAdmin();
    $targetUserId = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if (!$targetUserId) {
        jsonResponse(false, 'ID de usuario no proporcionado.');
    }

    try {
        // No se puede desactivar a sí mismo
        if ($targetUserId === $userId) {
            jsonResponse(false, 'No puedes desactivar tu propia cuenta.');
        }

        // Verificar pertenencia a la empresa
        $stmt = $db->prepare("SELECT id FROM usuarios WHERE id = :id AND empresa_id = :emp_id");
        $stmt->execute(array(':id' => $targetUserId, ':emp_id' => $empresaId));
        if (!$stmt->fetch()) {
            jsonResponse(false, 'Usuario no encontrado o sin permisos.');
        }

        $stmt = $db->prepare("INSERT IGNORE INTO usuarios_desactivados (usuario_id) VALUES (:uid)");
        $stmt->execute(array(':uid' => $targetUserId));

        jsonResponse(true, 'Usuario desactivado correctamente.');

    } catch (PDOException $e) {
        error_log("Deactivate user error: " . $e->getMessage());
        jsonResponse(false, 'Error al desactivar usuario.');
    }
}

// ==========================================
// ACTIVAR USUARIO
// ==========================================
if ($action === 'activate_user') {
    requireAdmin();
    $targetUserId = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if (!$targetUserId) {
        jsonResponse(false, 'ID de usuario no proporcionado.');
    }

    try {
        $stmt = $db->prepare("DELETE FROM usuarios_desactivados WHERE usuario_id = :uid");
        $stmt->execute(array(':uid' => $targetUserId));

        jsonResponse(true, 'Usuario activado correctamente.');

    } catch (PDOException $e) {
        error_log("Activate user error: " . $e->getMessage());
        jsonResponse(false, 'Error al activar usuario.');
    }
}

// ==========================================
// DESCONECTAR ZOOM
// ==========================================
if ($action === 'disconnect_zoom') {
    try {
        $stmt = $db->prepare("DELETE FROM zoom_tokens WHERE usuario_id = :uid");
        $stmt->execute(array(':uid' => $userId));
        jsonResponse(true, 'Cuenta de Zoom desconectada correctamente.');
    } catch (PDOException $e) {
        error_log("Disconnect Zoom error: " . $e->getMessage());
        jsonResponse(false, 'Error al desconectar Zoom.');
    }
}

// ==========================================
// DESCONECTAR GOOGLE (Meet / Calendar tokens)
// ==========================================
if ($action === 'disconnect_google_meet') {
    try {
        $stmt = $db->prepare("DELETE FROM google_tokens WHERE usuario_id = :uid");
        $stmt->execute(array(':uid' => $userId));
        jsonResponse(true, 'Cuenta de Google (Meet) desconectada correctamente.');
    } catch (PDOException $e) {
        error_log("Disconnect Google error: " . $e->getMessage());
        jsonResponse(false, 'Error al desconectar Google.');
    }
}

// ==========================================
// ACCIONES DE CONSOLA MAESTRA (SUPERADMIN)
// ==========================================
if ($action === 'list_all_companies') {
    requireSuperAdmin();

    try {
        $stmt = $db->prepare("
            SELECT e.id, e.nombre_empresa, e.correo, e.plan, e.estado_plan,
                   e.expiracion_prueba, e.fecha_inicio_plan, e.fecha_fin_plan, e.created_at,
                   u_creador.nombre as creador_nombre, u_creador.apellido as creador_apellido,
                   (SELECT telefono FROM usuarios WHERE empresa_id = e.id AND perfil = 'administrador' LIMIT 1) as telefono,
                   (SELECT COUNT(*) FROM usuarios u LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id WHERE u.empresa_id = e.id AND ud.usuario_id IS NULL) as total_usuarios,
                   (SELECT COUNT(*) FROM sucursales WHERE empresa_id = e.id) as total_sucursales,
                   (SELECT COUNT(*) FROM eventos WHERE empresa_id = e.id) as total_agendamientos
            FROM empresas e
            LEFT JOIN usuarios u_creador ON e.creado_por = u_creador.id
            WHERE e.id != 999
            ORDER BY e.id DESC
        ");
        $stmt->execute();
        $companies = $stmt->fetchAll();

        jsonResponse(true, 'Lista de empresas cargada.', array('data' => $companies));
    } catch (PDOException $e) {
        error_log("Admin Master list error: " . $e->getMessage());
        jsonResponse(false, 'Error al obtener lista global de empresas.');
    }
}

// ==========================================
// SUPERADMIN: OBTENER DETALLES DE EMPRESA
// ==========================================
if ($action === 'get_company_details') {
    requireSuperAdmin();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    try {
        $stmt = $db->prepare("
            SELECT id, nombre_empresa, correo, plan, estado_plan,
                   expiracion_prueba, fecha_inicio_plan, fecha_fin_plan, periodo_gracia_activo
            FROM empresas WHERE id = :id
        ");
        $stmt->execute(array(':id' => $id));
        $company = $stmt->fetch();
        
        if ($company) {
            // Obtener restricciones y uso del plan
            $restrictions = getPlanRestrictions($db, $id);
            $company['plan_info'] = $restrictions;

            // Obtener el ultimo recibo registrado para esta empresa
            $stmtR = $db->prepare("
                SELECT numero_recibo, fecha_registro
                FROM pagos_recibos
                WHERE empresa_id = :id
                ORDER BY fecha_registro DESC
                LIMIT 1
            ");
            $stmtR->execute(array(':id' => $id));
            $ultimoRecibo = $stmtR->fetch();
            $company['ultimo_recibo'] = $ultimoRecibo ? $ultimoRecibo['numero_recibo'] : '';

            jsonResponse(true, 'Detalles obtenidos.', array('data' => $company));
        } else {
            jsonResponse(false, 'Empresa no encontrada.');
        }
    } catch (PDOException $e) {
        jsonResponse(false, 'Error: ' . $e->getMessage());
    }
}

// ==========================================
// SUPERADMIN: REGISTRAR NUEVA EMPRESA
// ==========================================
if ($action === 'register_company') {
    requireSuperAdmin();

    $nombreEmpresa   = sanitize(isset($_POST['nombre_empresa'])   ? $_POST['nombre_empresa']   : '');
    $nombre          = sanitize(isset($_POST['nombre'])           ? $_POST['nombre']            : '');
    $apellido        = sanitize(isset($_POST['apellido'])         ? $_POST['apellido']          : '');
    $rif             = sanitize(isset($_POST['rif'])              ? $_POST['rif']               : '');
    $telPrefijo      = sanitize(isset($_POST['telefono_prefijo']) ? $_POST['telefono_prefijo']  : '');
    $telNumero       = sanitize(isset($_POST['telefono'])         ? $_POST['telefono']          : '');
    $direccion       = sanitize(isset($_POST['direccion'])        ? $_POST['direccion']         : '');
    $correo          = sanitize(isset($_POST['correo'])           ? $_POST['correo']            : '');
    $plan            = sanitize(isset($_POST['plan'])             ? $_POST['plan']              : '');
    $clave           = isset($_POST['clave'])         ? $_POST['clave']         : '';
    $claveConfirm    = isset($_POST['clave_confirm']) ? $_POST['clave_confirm'] : '';

    // Validaciones
    if (empty($nombreEmpresa) || empty($nombre) || empty($apellido) || empty($rif) ||
        empty($telPrefijo) || empty($telNumero) || empty($direccion) || empty($correo) ||
        empty($plan) || empty($clave)) {
        jsonResponse(false, 'Todos los campos son obligatorios.');
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, 'El correo electrónico no es válido.');
    }

    if ($clave !== $claveConfirm) {
        jsonResponse(false, 'Las contraseñas no coinciden.');
    }

    if (strlen($clave) < 8) {
        jsonResponse(false, 'La contraseña debe tener al menos 8 caracteres.');
    }

    $planesValidos = array('inicio_gratis', 'emprendedor', 'profesional', 'empresarial');
    if (!in_array($plan, $planesValidos)) {
        jsonResponse(false, 'Plan no válido.');
    }

    // Generar nombre de usuario desde correo (parte antes del @)
    $correoPartes = explode('@', $correo);
    $usernameBase = preg_replace('/[^a-z0-9_]/', '', strtolower($correoPartes[0]));
    if (empty($usernameBase)) $usernameBase = 'admin';

    try {
        // Verificar duplicado de correo
        $stmt = $db->prepare("SELECT id FROM usuarios WHERE correo = :correo LIMIT 1");
        $stmt->execute(array(':correo' => $correo));
        if ($stmt->fetch()) {
            jsonResponse(false, 'Ya existe un usuario registrado con ese correo electrónico.');
        }

        // Asegurar username único
        $username = $usernameBase;
        $suffix = 1;
        while (true) {
            $stmtU = $db->prepare("SELECT id FROM usuarios WHERE nombre_usuario = :u LIMIT 1");
            $stmtU->execute(array(':u' => $username));
            if (!$stmtU->fetch()) break;
            $username = $usernameBase . $suffix;
            $suffix++;
        }

        $db->beginTransaction();

        // Determinar estado y fechas según plan
        $estadoPlan = ($plan === 'inicio_gratis') ? 'prueba' : 'activo';
        $expiracion = ($plan === 'inicio_gratis') ? date('Y-m-d H:i:s', strtotime('+14 days')) : null;
        $fechaInicioStr = 'NOW()';
        $fechaFinStr = ($plan !== 'inicio_gratis') ? date('Y-m-d H:i:s', strtotime('+1 month')) : null;

        $stmt = $db->prepare("
            INSERT INTO empresas (nombre_empresa, rif, direccion, correo, plan, estado_plan, expiracion_prueba, fecha_inicio_plan, fecha_fin_plan, creado_por, created_at)
            VALUES (:nombre, :rif, :dir, :correo, :plan, :estado, :expira, NOW(), :fecha_fin, :creado_por, NOW())
        ");
        $stmt->execute(array(
            ':nombre'    => $nombreEmpresa,
            ':rif'       => $rif,
            ':dir'       => $direccion,
            ':correo'    => $correo,
            ':plan'      => $plan,
            ':estado'    => $estadoPlan,
            ':expira'    => $expiracion,
            ':fecha_fin' => $fechaFinStr,
            ':creado_por' => $userId
        ));
        $empresaId = $db->lastInsertId();
        
        // Registrar historial inicial
        $histFechaFin = ($plan === 'inicio_gratis') ? $expiracion : $fechaFinStr;
        $stmtH = $db->prepare("
            INSERT INTO historial_planes (empresa_id, plan, estado_plan, fecha_inicio, fecha_fin, modificado_por)
            VALUES (:emp, :plan, :estado, NOW(), :fecha_fin, :admin)
        ");
        $stmtH->execute(array(
            ':emp'       => $empresaId,
            ':plan'      => $plan,
            ':estado'    => $estadoPlan,
            ':fecha_fin' => $histFechaFin,
            ':admin'     => $_SESSION['user_id']
        ));


        $claveHash = password_hash($clave, PASSWORD_BCRYPT);
        $telefono = $telPrefijo . $telNumero;
        $estado = 'pendiente';

        $stmt = $db->prepare("
            INSERT INTO usuarios (empresa_id, nombre, apellido, telefono, nombre_usuario, clave, correo, perfil, estado, created_at)
            VALUES (:emp, :nombre, :apellido, :telefono, :usuario, :clave, :correo, 'administrador', :estado, NOW())
        ");
        $stmt->execute(array(
            ':emp'      => $empresaId,
            ':nombre'   => $nombre,
            ':apellido' => $apellido,
            ':telefono' => $telefono,
            ':usuario'  => $username,
            ':clave'    => $claveHash,
            ':correo'   => $correo,
            ':estado'   => $estado
        ));

        $newUserId = $db->lastInsertId();

        $db->commit();

        // Enviar correo de verificación al nuevo administrador
        require_once __DIR__ . '/../auth/email_verificacion_send.php';
        enviar_verificacion_email($db, $newUserId, $correo, $nombre, $empresaId);

        jsonResponse(true, 'Empresa registrada exitosamente. Se ha enviado un correo de activación a ' . $correo, array(
            'empresa_id' => $empresaId,
            'username'   => $username
        ));

    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log("Register company error: " . $e->getMessage());
        jsonResponse(false, 'Error al registrar la empresa: ' . $e->getMessage());
    }
}

// ==========================================
// SUPERADMIN: ACTUALIZAR PLAN DE EMPRESA
// ==========================================
if ($action === 'update_company_plan') {
    requireSuperAdmin();
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $nombre = sanitize(isset($_POST['nombre']) ? $_POST['nombre'] : '');
    $email = sanitize(isset($_POST['email']) ? $_POST['email'] : '');
    $plan = sanitize(isset($_POST['plan']) ? $_POST['plan'] : '');
    $expiracion = !empty($_POST['expiracion']) ? $_POST['expiracion'] . ' 23:59:59' : null;
    $fechaInicioPlan = !empty($_POST['fecha_inicio_plan']) ? $_POST['fecha_inicio_plan'] : null;
    $numeroRecibo = sanitize(isset($_POST['numero_recibo']) ? $_POST['numero_recibo'] : '');
    $estadoPlanActual = sanitize(isset($_POST['estado_plan_actual']) ? $_POST['estado_plan_actual'] : '');

    if (!$id || empty($nombre) || empty($email) || empty($plan)) {
        jsonResponse(false, 'Faltan datos obligatorios.');
    }

    // Validar que el plan sea valido
    $planesValidos = array('inicio_gratis', 'emprendedor', 'profesional', 'empresarial');
    if (!in_array($plan, $planesValidos)) {
        jsonResponse(false, 'Plan no valido.');
    }

    $graciaActiva = isset($_POST['periodo_gracia_activo']) ? (int)$_POST['periodo_gracia_activo'] : 0;

    // Planes pagos (emprendedor, profesional, empresarial):
    // usan fecha_inicio_plan + fecha_fin_plan (= inicio + 1 mes exacto)
    // NO se toca expiracion_prueba
    $planesConFecha = array('emprendedor', 'profesional', 'empresarial');
    $esPlanPago = in_array($plan, $planesConFecha);

    $fechaFinPlan = null;
    $fechaFinPlanManual = !empty($_POST['fecha_fin_plan']) ? $_POST['fecha_fin_plan'] . ' 23:59:59' : null;

    if ($estadoPlanActual === 'desactivado') {
        $estadoPlan = 'desactivado';
    } else {
        $estadoPlan = $esPlanPago ? 'activo' : 'prueba';
    }

    if ($esPlanPago) {
        if ($fechaFinPlanManual) {
            // Si el usuario editó la fecha fin manualmente, usarla directamente
            $fechaFinPlan = $fechaFinPlanManual;
        } elseif (!empty($fechaInicioPlan)) {
            // Si no, calcular automaticamente: fecha_inicio + 1 mes exacto (PHP 5.6 compatible)
            $tsInicio = strtotime($fechaInicioPlan);
            $fechaFinPlan = date('Y-m-d H:i:s', strtotime('+1 month', $tsInicio));
        }
        // expiracion_prueba no se modifica para planes pagos
        $expiracion = null;
    } else {
        // Plan inicio_gratis
        $estadoPlan = 'prueba';
        $fechaInicioPlan = null;
        $fechaFinPlan = null;
        if (empty($expiracion)) {
            $stmtE = $db->prepare("SELECT expiracion_prueba FROM empresas WHERE id = :id");
            $stmtE->execute(array(':id' => $id));
            $emp = $stmtE->fetch();
            $expiracion = isset($emp['expiracion_prueba']) ? $emp['expiracion_prueba'] : date('Y-m-d H:i:s', strtotime('+14 days'));
        }
    }

    try {
        if ($esPlanPago) {
            // Plan pago: actualizar fecha_inicio_plan y fecha_fin_plan, NO expiracion_prueba
            $sql = "
                UPDATE empresas
                SET nombre_empresa = :nombre,
                    correo = :email,
                    plan = :plan,
                    estado_plan = :estado,
                    fecha_inicio_plan = COALESCE(:fecha_inicio, fecha_inicio_plan),
                    fecha_fin_plan = :fecha_fin,
                    periodo_gracia_activo = :gracia
                WHERE id = :id
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute(array(
                ':nombre' => $nombre,
                ':email' => $email,
                ':plan' => $plan,
                ':estado' => $estadoPlan,
                ':fecha_inicio' => $fechaInicioPlan,
                ':fecha_fin' => $fechaFinPlan,
                ':gracia' => $graciaActiva,
                ':id' => $id
            ));
        } else {
            // Plan gratis: actualizar expiracion_prueba y limpiar fecha_fin_plan
            $sql = "
                UPDATE empresas
                SET nombre_empresa = :nombre,
                    correo = :email,
                    plan = :plan,
                    estado_plan = :estado,
                    expiracion_prueba = :expiracion,
                    fecha_inicio_plan = NOW(),
                    fecha_fin_plan = NULL,
                    periodo_gracia_activo = :gracia
                WHERE id = :id
            ";
            $stmt = $db->prepare($sql);
            $stmt->execute(array(
                ':nombre' => $nombre,
                ':email' => $email,
                ':plan' => $plan,
                ':estado' => $estadoPlan,
                ':expiracion' => $expiracion,
                ':gracia' => $graciaActiva,
                ':id' => $id
            ));
        }

        // Guardar recibo si se proporciono
        if (!empty($numeroRecibo)) {
            $stmtR = $db->prepare("
                INSERT INTO pagos_recibos (empresa_id, numero_recibo, plan_asociado, fecha_inicio, fecha_fin, fecha_registro)
                VALUES (:empresa_id, :numero_recibo, :plan, :fecha_inicio, :fecha_fin, NOW())
            ");
            $stmtR->execute(array(
                ':empresa_id' => $id,
                ':numero_recibo' => $numeroRecibo,
                ':plan' => $plan,
                ':fecha_inicio' => $fechaInicioPlan,
                ':fecha_fin' => $fechaFinPlan
            ));
        }
        
        // Preparar fechas para el historial
        $histFechaInicio = $esPlanPago ? $fechaInicioPlan : date('Y-m-d H:i:s');
        $histFechaFin = $esPlanPago ? $fechaFinPlan : $expiracion;

        // Registrar en historial siempre que se actualice el plan
        $stmtH = $db->prepare("
            INSERT INTO historial_planes (empresa_id, plan, estado_plan, fecha_inicio, fecha_fin, numero_recibo, modificado_por)
            VALUES (:empresa_id, :plan, :estado, :fecha_inicio, :fecha_fin, :numero_recibo, :modificado_por)
        ");
        $stmtH->execute(array(
            ':empresa_id'    => $id,
            ':plan'          => $plan,
            ':estado'        => $estadoPlan,
            ':fecha_inicio'  => $histFechaInicio,
            ':fecha_fin'     => $histFechaFin,
            ':numero_recibo' => $numeroRecibo,
            ':modificado_por'=> $_SESSION['user_id']
        ));
        
        jsonResponse(true, 'Empresa actualizada correctamente. Plan: ' . $plan);

    } catch (PDOException $e) {
        jsonResponse(false, 'Error al actualizar: ' . $e->getMessage());
    }
}

// ==========================================
// SUPERADMIN: OBTENER USO DEL PLAN DE EMPRESA
// ==========================================
if ($action === 'get_plan_usage') {
    requireSuperAdmin();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if (!$id) {
        jsonResponse(false, 'ID de empresa requerido.');
    }

    try {
        $restrictions = getPlanRestrictions($db, $id);
        jsonResponse(true, 'Uso del plan obtenido.', array('data' => $restrictions));
    } catch (Exception $e) {
        jsonResponse(false, 'Error: ' . $e->getMessage());
    }
}

// ==========================================
// SUPERADMIN: ACTIVAR/DESACTIVAR EMPRESA
// ==========================================
if ($action === 'toggle_company_status') {
    requireSuperAdmin();
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $status = isset($_POST['status']) ? $_POST['status'] : ''; // 'activo' o 'desactivado'

    if (!$id || !in_array($status, array('activo', 'desactivado'))) {
        jsonResponse(false, 'Datos incompletos o inválidos.');
    }

    try {
        $newStatus = ($status === 'activo') ? 'activo' : 'desactivado';
        $stmt = $db->prepare("UPDATE empresas SET estado_plan = :status WHERE id = :id");
        $stmt->execute(array(':status' => $newStatus, ':id' => $id));

        $msg = ($newStatus === 'activo') ? 'Empresa activada correctamente.' : 'Empresa desactivada correctamente.';
        jsonResponse(true, $msg);
    } catch (PDOException $e) {
        error_log("Toggle company status error: " . $e->getMessage());
        jsonResponse(false, 'Error al cambiar estatus de la empresa.');
    }
}

// ==========================================
// SUPERADMIN: OBTENER HISTORIAL DE PLANES
// ==========================================
if ($action === 'get_company_plan_history') {
    requireSuperAdmin();
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if (!$id) {
        jsonResponse(false, 'ID de empresa no válido.');
    }
    
    try {
        $stmt = $db->prepare("
            SELECT h.*, u.nombre as admin_nombre, u.apellido as admin_apellido
            FROM historial_planes h
            LEFT JOIN usuarios u ON h.modificado_por = u.id
            WHERE h.empresa_id = :id
            ORDER BY h.fecha_cambio DESC
        ");
        $stmt->execute(array(':id' => $id));
        $historial = $stmt->fetchAll();
        
        jsonResponse(true, 'Historial obtenido.', array('data' => $historial));
    } catch (PDOException $e) {
        jsonResponse(false, 'Error al obtener historial: ' . $e->getMessage());
    }
}

// ==========================================
// SUPERADMIN: Estadísticas correo / WhatsApp por día
// ==========================================
if ($action === 'superadmin_mensajes_envio_stats') {
    requireSuperAdmin();
    if ($method !== 'POST') {
        jsonResponse(false, 'Método no permitido.');
    }

    $d1 = isset($_POST['fecha_inicio']) ? trim($_POST['fecha_inicio']) : '';
    $d2 = isset($_POST['fecha_fin']) ? trim($_POST['fecha_fin']) : '';

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d1) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d2)) {
        jsonResponse(false, 'Indique fechas válidas (AAAA-MM-DD).');
    }

    $t1 = strtotime($d1 . ' 00:00:00');
    $t2 = strtotime($d2 . ' 23:59:59');
    if ($t1 === false || $t2 === false || $t1 > $t2) {
        jsonResponse(false, 'El rango de fechas no es válido.');
    }

    $maxSeg = 366 * 86400;
    if (($t2 - $t1) > $maxSeg) {
        jsonResponse(false, 'El rango máximo permitido es de 366 días.');
    }

    require_once __DIR__ . '/../helpers/mensajes_envio_log.php';

    $merge = array();
    $t = $t1;
    while ($t <= $t2) {
        $k = date('Y-m-d', $t);
        $merge[$k] = array(
            'fecha' => $k,
            'correos' => 0,
            'whatsapp' => 0
        );
        $t = strtotime('+1 day', $t);
    }

    $totCorreo = 0;
    $totWa = 0;

    try {
        $sqlN = "
            SELECT DATE(n.enviada_en) AS dia, n.tipo AS tipo_raw, COUNT(*) AS total
            FROM notificaciones n
            WHERE n.estado = 'enviada'
              AND n.enviada_en IS NOT NULL
              AND n.tipo IN ('email','whatsapp')
              AND DATE(n.enviada_en) BETWEEN :d1 AND :d2
            GROUP BY DATE(n.enviada_en), n.tipo
        ";
        $st = $db->prepare($sqlN);
        $st->execute(array(':d1' => $d1, ':d2' => $d2));
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $dia = isset($row['dia']) ? $row['dia'] : '';
            if ($dia === '' || !isset($merge[$dia])) {
                continue;
            }
            $cnt = isset($row['total']) ? (int) $row['total'] : 0;
            if (isset($row['tipo_raw']) && $row['tipo_raw'] === 'email') {
                $merge[$dia]['correos'] += $cnt;
                $totCorreo += $cnt;
            } elseif (isset($row['tipo_raw']) && $row['tipo_raw'] === 'whatsapp') {
                $merge[$dia]['whatsapp'] += $cnt;
                $totWa += $cnt;
            }
        }
    } catch (PDOException $e) {
        error_log('superadmin_mensajes_envio_stats notif: ' . $e->getMessage());
    }

    if (mensajes_envio_log_tabla_existe($db)) {
        try {
            $sqlL = "
                SELECT DATE(l.created_at) AS dia, l.canal, SUM(l.piezas) AS total
                FROM mensajes_envio_log l
                WHERE DATE(l.created_at) BETWEEN :d1 AND :d2
                GROUP BY DATE(l.created_at), l.canal
            ";
            $st2 = $db->prepare($sqlL);
            $st2->execute(array(':d1' => $d1, ':d2' => $d2));
            while ($row = $st2->fetch(PDO::FETCH_ASSOC)) {
                $dia = isset($row['dia']) ? $row['dia'] : '';
                if ($dia === '' || !isset($merge[$dia])) {
                    continue;
                }
                $cnt = isset($row['total']) ? (int) $row['total'] : 0;
                if (isset($row['canal']) && $row['canal'] === 'correo') {
                    $merge[$dia]['correos'] += $cnt;
                    $totCorreo += $cnt;
                } elseif (isset($row['canal']) && $row['canal'] === 'whatsapp') {
                    $merge[$dia]['whatsapp'] += $cnt;
                    $totWa += $cnt;
                }
            }
        } catch (PDOException $e) {
            error_log('superadmin_mensajes_envio_stats log: ' . $e->getMessage());
        }
    }

    $byDay = array_values($merge);

    jsonResponse(true, 'Estadísticas listas.', array(
        'by_day' => $byDay,
        'totales' => array(
            'correos' => $totCorreo,
            'whatsapp' => $totWa
        ),
        'fecha_inicio' => $d1,
        'fecha_fin' => $d2
    ));
}

jsonResponse(false, 'Acción no válida o recurso denegado.');
?>
