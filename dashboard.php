<?php
require_once 'php/config.php';

// Force login check
requireLogin();

$db = getDBConnection();
$userId = $_SESSION['user_id'];
$perfil = $_SESSION['perfil']; // 'admin' o 'doctor'
$nombreCompleto = $_SESSION['nombre_completo'] ?? 'Usuario';
$view = $_GET['view'] ?? 'citas'; // 'citas' o 'pacientes'

// Handle Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: login.php");
    exit;
}

// ----------------------------------------------------
// Lógica de Admin (Gestión de Doctores)
// ----------------------------------------------------
if ($perfil === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action_doctor'])) {
        $action = $_POST['action_doctor'];
        
        if ($action === 'add') {
            $nombre = sanitize($_POST['nombre']);
            $apellido = sanitize($_POST['apellido']);
            $correo = sanitize($_POST['correo']);
            $telefono = sanitize($_POST['telefono']);
            $dias = sanitize($_POST['dias']);
            $h_inicio = sanitize($_POST['hora_inicio']);
            $h_fin = sanitize($_POST['hora_fin']);
            $pass = sha1($_POST['password']);
            
            $stmt = $db->prepare("INSERT INTO doctores (nombre, apellido, correo, telefono, password, perfil, dias_atencion, hora_inicio, hora_fin) VALUES (?, ?, ?, ?, ?, 'doctor', ?, ?, ?)");
            $stmt->execute([$nombre, $apellido, $correo, $telefono, $pass, $dias, $h_inicio, $h_fin]);
            
            header("Location: dashboard.php?msg=doctor_added&view=citas");
            exit;
        } elseif ($action === 'delete') {
            $id = (int)$_POST['doctor_id'];
            $stmt = $db->prepare("DELETE FROM doctores WHERE id = ?");
            $stmt->execute([$id]);
            header("Location: dashboard.php?msg=doctor_deleted&view=citas");
            exit;
        } elseif ($action === 'edit') {
            $id = (int)$_POST['doctor_id'];
            $nombre = sanitize($_POST['nombre']);
            $apellido = sanitize($_POST['apellido']);
            $correo = sanitize($_POST['correo']);
            $telefono = sanitize($_POST['telefono']);
            $dias = sanitize($_POST['dias']);
            $h_inicio = sanitize($_POST['hora_inicio']);
            $h_fin = sanitize($_POST['hora_fin']);
            
            if (!empty($_POST['password'])) {
                $pass = sha1($_POST['password']);
                $stmt = $db->prepare("UPDATE doctores SET nombre=?, apellido=?, correo=?, telefono=?, dias_atencion=?, hora_inicio=?, hora_fin=?, password=? WHERE id=?");
                $stmt->execute([$nombre, $apellido, $correo, $telefono, $dias, $h_inicio, $h_fin, $pass, $id]);
            } else {
                $stmt = $db->prepare("UPDATE doctores SET nombre=?, apellido=?, correo=?, telefono=?, dias_atencion=?, hora_inicio=?, hora_fin=? WHERE id=?");
                $stmt->execute([$nombre, $apellido, $correo, $telefono, $dias, $h_inicio, $h_fin, $id]);
            }
            header("Location: dashboard.php?msg=doctor_updated&view=citas");
            exit;
        }
    }
}

// ----------------------------------------------------
// Obtención de Datos para las Vistas
// ----------------------------------------------------

$citas = [];
$doctores = [];

if ($perfil === 'admin') {
    // Admin ve todas las citas y todos los doctores
    $stmtCitas = $db->query("SELECT c.*, d.nombre as doc_nombre, d.apellido as doc_apellido FROM citas c JOIN doctores d ON c.doctor_id = d.id ORDER BY c.fecha DESC, c.hora DESC");
    $citas = $stmtCitas->fetchAll(PDO::FETCH_ASSOC);
    
    $stmtDocs = $db->query("SELECT * FROM doctores WHERE perfil = 'doctor' ORDER BY nombre ASC");
    $doctores = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Doctor ve solo sus citas
    $stmtCitas = $db->prepare("SELECT c.*, d.nombre as doc_nombre, d.apellido as doc_apellido FROM citas c JOIN doctores d ON c.doctor_id = d.id WHERE c.doctor_id = ? ORDER BY c.fecha DESC, c.hora DESC");
    $stmtCitas->execute([$userId]);
    $citas = $stmtCitas->fetchAll(PDO::FETCH_ASSOC);
}

// Helpers para UI
function getStatusBadge($estado) {
    if ($estado === 'pendiente') return '<span class="px-2 py-1 bg-yellow-100 text-yellow-800 rounded-full text-xs font-semibold">Pendiente</span>';
    if ($estado === 'confirmada') return '<span class="px-2 py-1 bg-green-100 text-green-800 rounded-full text-xs font-semibold">Confirmada</span>';
    if ($estado === 'cancelada') return '<span class="px-2 py-1 bg-red-100 text-red-800 rounded-full text-xs font-semibold">Cancelada</span>';
    return '';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - C.O. Pachamama</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        teal: { 50: '#f0fdfa', 500: '#14b8a6', 600: '#0d9488', 900: '#134e4a' }
                    },
                    fontFamily: { sans: ['Outfit', 'sans-serif'] }
                }
            }
        }
    </script>
    <style>
        .sidebar-active { background-color: #115e59; border-left: 4px solid #14b8a6; }
    </style>
</head>
<body class="bg-gray-100 font-sans h-screen flex overflow-hidden">

    <!-- Sidebar Lateral -->
    <aside class="w-64 bg-teal-900 shadow-xl flex flex-col hidden md:flex h-full">
        <div class="h-16 flex items-center px-6 bg-teal-950">
            <i class="fas fa-tooth text-teal-400 text-2xl mr-3"></i>
            <span class="text-white font-bold text-lg">Pachamama</span>
        </div>
        
        <div class="p-4 mt-2">
            <p class="text-teal-200 text-xs font-bold uppercase tracking-wider mb-2">Panel Médico</p>
            <ul class="space-y-2 text-white text-sm font-medium">
                <li>
                    <a href="?view=citas" class="flex items-center px-4 py-3 rounded-md hover:bg-teal-800 transition <?php echo $view === 'citas' ? 'sidebar-active' : ''; ?>">
                        <i class="far fa-calendar-alt w-6"></i>
                        <span>Citas</span>
                    </a>
                </li>
                <li>
                    <a href="?view=pacientes" class="flex items-center px-4 py-3 rounded-md hover:bg-teal-800 transition <?php echo $view === 'pacientes' ? 'sidebar-active' : ''; ?>">
                        <i class="fas fa-users w-6"></i>
                        <span>Pacientes</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <div class="mt-auto p-4 border-t border-teal-800">
            <div class="flex items-center text-white mb-4 px-2">
                <i class="fas fa-user-circle text-2xl mr-3 text-teal-400"></i>
                <div class="flex flex-col">
                    <span class="text-sm font-bold truncate max-w-[150px]"><?php echo htmlspecialchars($nombreCompleto); ?></span>
                    <span class="text-xs text-teal-300"><?php echo ucfirst($perfil); ?></span>
                </div>
            </div>
            <a href="?action=logout" class="flex items-center justify-center w-full bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-md text-sm font-bold transition-colors">
                <i class="fas fa-sign-out-alt mr-2"></i>Cerrar Sesión
            </a>
        </div>
    </aside>

    <!-- Contenido Principal -->
    <div class="flex-1 flex flex-col h-full overflow-hidden">
        
        <!-- Topbar Mobile -->
        <nav class="bg-teal-900 shadow-md md:hidden">
            <div class="px-4">
                <div class="flex justify-between h-16 items-center">
                    <div class="flex items-center text-white">
                        <i class="fas fa-tooth text-teal-400 text-2xl mr-3"></i>
                        <span class="font-bold text-lg">Pachamama</span>
                    </div>
                    <div class="flex space-x-2">
                        <a href="?view=citas" class="text-white text-sm p-2 <?php echo $view==='citas'?'bg-teal-800 rounded':''; ?>"><i class="far fa-calendar-alt"></i></a>
                        <a href="?view=pacientes" class="text-white text-sm p-2 <?php echo $view==='pacientes'?'bg-teal-800 rounded':''; ?>"><i class="fas fa-users"></i></a>
                        <a href="?action=logout" class="text-red-400 p-2"><i class="fas fa-sign-out-alt"></i></a>
                    </div>
                </div>
            </div>
        </nav>

        <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
            
            <!-- Notificaciones -->
            <?php if (isset($_GET['msg'])): ?>
                <div class="bg-green-50 border-l-4 border-green-500 p-4 mb-6 rounded shadow-sm">
                    <div class="flex">
                        <div class="flex-shrink-0"><i class="fas fa-check-circle text-green-500"></i></div>
                        <div class="ml-3"><p class="text-sm text-green-700">Operación realizada con éxito.</p></div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($view === 'citas'): ?>
                <!-- VISTA DE CITAS -->
                <?php if ($perfil === 'admin'): ?>
                    <!-- SECCION ADMIN: GESTIÓN DE DOCTORES -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-8">
                        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                            <h3 class="text-lg font-bold text-gray-800"><i class="fas fa-user-md mr-2 text-teal-600"></i>Gestión de Especialistas</h3>
                            <button onclick="document.getElementById('modalAddDoctor').classList.remove('hidden')" class="bg-teal-600 hover:bg-teal-700 text-white px-4 py-2 rounded-md text-sm font-semibold transition">
                                <i class="fas fa-plus mr-2"></i>Agregar Doctor
                            </button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-gray-500">
                                <thead class="bg-gray-50 text-gray-700 uppercase">
                                    <tr>
                                        <th class="px-6 py-3">Nombre</th>
                                        <th class="px-6 py-3">Contacto</th>
                                        <th class="px-6 py-3">Horario</th>
                                        <th class="px-6 py-3 text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($doctores as $doc): ?>
                                    <tr class="bg-white border-b hover:bg-gray-50">
                                        <td class="px-6 py-4 font-medium text-gray-900">Dr(a). <?php echo htmlspecialchars($doc['nombre'] . ' ' . $doc['apellido']); ?></td>
                                        <td class="px-6 py-4">
                                            <i class="fas fa-phone text-xs text-gray-400 mr-1"></i> <?php echo htmlspecialchars($doc['telefono']); ?><br>
                                            <i class="fas fa-envelope text-xs text-gray-400 mr-1"></i> <?php echo htmlspecialchars($doc['correo']); ?>
                                        </td>
                                        <td class="px-6 py-4 text-xs">
                                            <?php echo htmlspecialchars($doc['dias_atencion']); ?><br>
                                            <?php echo substr($doc['hora_inicio'],0,5); ?> - <?php echo substr($doc['hora_fin'],0,5); ?>
                                        </td>
                                        <td class="px-6 py-4 text-right space-x-2">
                                            <form method="POST" action="dashboard.php" class="inline" onsubmit="return confirm('¿Seguro que desea eliminar a este especialista?');">
                                                <input type="hidden" name="action_doctor" value="delete">
                                                <input type="hidden" name="doctor_id" value="<?php echo $doc['id']; ?>">
                                                <button type="submit" class="text-red-500 hover:text-red-700 p-1"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php if (count($doctores) === 0): ?>
                                    <tr><td colspan="4" class="px-6 py-4 text-center text-gray-500">No hay especialistas registrados.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- SECCION COMUN: LISTA DE CITAS -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-lg font-bold text-gray-800"><i class="far fa-calendar-alt mr-2 text-teal-600"></i>Citas Registradas</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-500">
                            <thead class="bg-gray-50 text-gray-700 uppercase">
                                <tr>
                                    <th class="px-6 py-3">Fecha y Hora</th>
                                    <th class="px-6 py-3">Paciente</th>
                                    <th class="px-6 py-3">Contacto</th>
                                    <?php if ($perfil === 'admin'): ?><th class="px-6 py-3">Doctor</th><?php endif; ?>
                                    <th class="px-6 py-3 text-center">Estado</th>
                                    <th class="px-6 py-3 text-center">Detalle</th>
                                    <th class="px-6 py-3 text-center">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($citas as $cita): ?>
                                <tr class="bg-white border-b hover:bg-gray-50">
                                    <td class="px-6 py-4 font-medium text-gray-900 whitespace-nowrap">
                                        <?php echo date('d/m/Y', strtotime($cita['fecha'])); ?> <br>
                                        <span class="text-teal-600"><i class="far fa-clock mr-1"></i><?php echo substr($cita['hora'],0,5); ?></span>
                                    </td>
                                    <td class="px-6 py-4 font-medium text-gray-900">
                                        <?php echo htmlspecialchars($cita['paciente_nombre'] . ' ' . $cita['paciente_apellido']); ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <?php echo htmlspecialchars($cita['paciente_telefono']); ?>
                                    </td>
                                    <?php if ($perfil === 'admin'): ?>
                                    <td class="px-6 py-4 text-gray-600">
                                        Dr. <?php echo htmlspecialchars($cita['doc_apellido']); ?>
                                    </td>
                                    <?php endif; ?>
                                    <td class="px-6 py-4 text-center">
                                        <?php echo getStatusBadge($cita['estado']); ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <button onclick="showDetails(<?php echo htmlspecialchars(json_encode($cita)); ?>)" class="text-teal-600 hover:text-teal-900 bg-teal-50 hover:bg-teal-100 rounded-full w-8 h-8 inline-flex items-center justify-center transition">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </td>
                                    <td class="px-6 py-4 text-center space-x-1">
                                        <?php if ($cita['estado'] === 'pendiente'): ?>
                                            <!-- Botones para confirmar/cancelar cita (solo mostrados si es el doctor asignado o si prefieren que el admin también) -->
                                            <form method="POST" action="php/actualizar_estado_cita.php" class="inline">
                                                <input type="hidden" name="cita_id" value="<?php echo $cita['id']; ?>">
                                                <input type="hidden" name="estado" value="confirmada">
                                                <button type="submit" title="Aceptar Cita" class="text-white bg-green-500 hover:bg-green-600 rounded-md w-8 h-8 inline-flex items-center justify-center transition"><i class="fas fa-check"></i></button>
                                            </form>
                                            <form method="POST" action="php/actualizar_estado_cita.php" class="inline">
                                                <input type="hidden" name="cita_id" value="<?php echo $cita['id']; ?>">
                                                <input type="hidden" name="estado" value="cancelada">
                                                <button type="submit" title="Cancelar Cita" class="text-white bg-red-500 hover:bg-red-600 rounded-md w-8 h-8 inline-flex items-center justify-center transition"><i class="fas fa-times"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-gray-300">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (count($citas) === 0): ?>
                                <tr><td colspan="<?php echo $perfil === 'admin' ? 7 : 6; ?>" class="px-6 py-4 text-center text-gray-500">No hay citas registradas.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php elseif ($view === 'pacientes'): ?>
                <!-- VISTA DE PACIENTES -->
                <div class="mb-6 flex flex-col md:flex-row justify-between items-center gap-4">
                    <h2 class="text-2xl font-bold text-gray-800">Gestión de Pacientes</h2>
                    <button onclick="document.getElementById('modalAddPaciente').classList.remove('hidden')" class="bg-teal-600 hover:bg-teal-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition shadow-sm flex items-center">
                        <i class="fas fa-user-plus mr-2"></i> Registrar Nuevo Paciente
                    </button>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-8">
                    <div class="px-6 py-6 border-b border-gray-200 bg-gray-50">
                        <h3 class="text-lg font-bold text-gray-800 mb-4"><i class="fas fa-search mr-2 text-teal-600"></i>Buscar Paciente</h3>
                        <div class="relative">
                            <input type="text" id="searchInput" placeholder="Escribe el Número de Historia Médica o Identificación..." class="w-full px-4 py-3 pl-12 border border-gray-300 rounded-lg focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition shadow-sm">
                            <i class="fas fa-search absolute left-4 top-3.5 text-gray-400 text-lg"></i>
                        </div>
                    </div>
                    <div class="p-6">
                        <div id="searchResults" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div class="col-span-full text-center text-gray-500 py-8">
                                <i class="fas fa-users text-4xl mb-3 text-gray-300"></i>
                                <p>Ingresa un dato arriba para buscar en el historial médico.</p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
        </main>
    </div>

    <!-- MODAL AGREGAR DOCTOR (Solo Admin) -->
    <?php if ($perfil === 'admin'): ?>
    <div id="modalAddDoctor" class="fixed inset-0 z-50 hidden bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center">
                <h3 class="font-bold text-lg text-gray-900">Nuevo Especialista</h3>
                <button onclick="document.getElementById('modalAddDoctor').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="dashboard.php" class="p-6 space-y-4">
                <input type="hidden" name="action_doctor" value="add">
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="block text-xs font-medium text-gray-700 mb-1">Nombre</label><input type="text" name="nombre" required class="w-full px-3 py-2 border rounded-md focus:ring-teal-500 focus:border-teal-500 text-sm"></div>
                    <div><label class="block text-xs font-medium text-gray-700 mb-1">Apellido</label><input type="text" name="apellido" required class="w-full px-3 py-2 border rounded-md focus:ring-teal-500 focus:border-teal-500 text-sm"></div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="block text-xs font-medium text-gray-700 mb-1">Teléfono</label><input type="text" name="telefono" required class="w-full px-3 py-2 border rounded-md focus:ring-teal-500 focus:border-teal-500 text-sm"></div>
                    <div><label class="block text-xs font-medium text-gray-700 mb-1">Correo</label><input type="email" name="correo" required class="w-full px-3 py-2 border rounded-md focus:ring-teal-500 focus:border-teal-500 text-sm"></div>
                </div>
                <div><label class="block text-xs font-medium text-gray-700 mb-1">Contraseña</label><input type="password" name="password" required class="w-full px-3 py-2 border rounded-md text-sm"></div>
                <div class="pt-4 flex justify-end space-x-2">
                    <button type="button" onclick="document.getElementById('modalAddDoctor').classList.add('hidden')" class="px-4 py-2 border rounded-md text-sm font-medium hover:bg-gray-50">Cancelar</button>
                    <button type="submit" class="px-4 py-2 bg-teal-600 text-white rounded-md text-sm font-medium hover:bg-teal-700">Guardar</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- MODAL DE DETALLES DE CITA -->
    <div id="modalDetails" class="fixed inset-0 z-50 hidden bg-gray-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-teal-50">
                <h3 class="font-bold text-lg text-teal-900">Detalles de la Cita</h3>
                <button onclick="document.getElementById('modalDetails').classList.add('hidden')" class="text-teal-700 hover:text-teal-900"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-6 space-y-4 text-sm">
                <div class="flex justify-between border-b pb-2"><span class="text-gray-500">Paciente:</span><span class="font-medium text-gray-900" id="det_paciente"></span></div>
                <div class="flex justify-between border-b pb-2"><span class="text-gray-500">Contacto:</span><span class="font-medium text-gray-900" id="det_contacto"></span></div>
                <div class="flex justify-between border-b pb-2"><span class="text-gray-500">Fecha y Hora:</span><span class="font-medium text-gray-900" id="det_fecha"></span></div>
                <div class="flex justify-between border-b pb-2"><span class="text-gray-500">Estado:</span><span class="font-medium" id="det_estado"></span></div>
                <div><span class="text-gray-500 block mb-1">Motivo:</span><p class="bg-gray-50 p-3 rounded-lg border border-gray-100 text-gray-800" id="det_motivo"></p></div>
            </div>
            <div class="px-6 py-4 bg-gray-50 text-right">
                <button onclick="document.getElementById('modalDetails').classList.add('hidden')" class="px-4 py-2 bg-gray-200 text-gray-800 rounded-md text-sm font-medium hover:bg-gray-300">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- MODAL REGISTRAR PACIENTE -->
    <div id="modalAddPaciente" class="fixed inset-0 z-[60] hidden bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center bg-teal-50">
                <h3 class="font-bold text-xl text-teal-900"><i class="fas fa-notes-medical mr-2"></i>Registrar Historia Médica</h3>
                <button onclick="document.getElementById('modalAddPaciente').classList.add('hidden')" class="text-teal-700 hover:text-teal-900"><i class="fas fa-times text-xl"></i></button>
            </div>
            <div class="p-6 overflow-y-auto flex-1">
                <form method="POST" action="php/procesar_paciente.php" enctype="multipart/form-data" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Datos Personales -->
                        <div class="space-y-4">
                            <h4 class="font-semibold text-gray-700 border-b pb-2">Datos del Paciente</h4>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Identificación / Cédula *</label><input type="text" name="identificacion" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></div>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Nombre Completo *</label><input type="text" name="nombre_completo" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></div>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Motivo de la Consulta *</label><textarea name="motivo_consulta" required rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></textarea></div>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Informe Médico</label><textarea name="informe_medico" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></textarea></div>
                        </div>
                        <!-- Diagnostico y Examenes -->
                        <div class="space-y-4">
                            <h4 class="font-semibold text-gray-700 border-b pb-2">Evaluación Clínica</h4>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Diagnóstico *</label><textarea name="diagnostico" required rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></textarea></div>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Tratamiento</label><textarea name="tratamiento" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></textarea></div>
                            <div><label class="block text-sm font-medium text-gray-700 mb-1">Evolución</label><textarea name="evolucion" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-teal-500 focus:border-teal-500"></textarea></div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Adjuntar Exámenes (PDF, JPG)</label>
                                <input type="file" name="examenes" accept=".pdf, .jpg, .jpeg, .png" class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100 border border-gray-300 rounded-md">
                            </div>
                        </div>
                    </div>
                    <div class="pt-4 border-t flex justify-end space-x-3">
                        <button type="button" onclick="document.getElementById('modalAddPaciente').classList.add('hidden')" class="px-5 py-2.5 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="submit" class="px-5 py-2.5 bg-teal-600 text-white rounded-md text-sm font-bold hover:bg-teal-700 shadow-md">Guardar y Generar N° Historia</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL DETALLE PACIENTE -->
    <div id="modalDetallePaciente" class="fixed inset-0 z-[60] hidden bg-gray-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center bg-teal-50">
                <h3 class="font-bold text-xl text-teal-900">Historia Médica <span id="view_id_historia" class="text-teal-600 ml-2"></span></h3>
                <button onclick="document.getElementById('modalDetallePaciente').classList.add('hidden')" class="text-teal-700 hover:text-teal-900"><i class="fas fa-times text-xl"></i></button>
            </div>
            <div class="p-6 overflow-y-auto flex-1 text-sm text-gray-800 space-y-4">
                <div class="grid grid-cols-2 gap-4 bg-gray-50 p-4 rounded-lg border border-gray-100">
                    <div><span class="text-gray-500 block text-xs">Identificación:</span><span id="view_identificacion" class="font-bold text-base"></span></div>
                    <div><span class="text-gray-500 block text-xs">Nombre Completo:</span><span id="view_nombre" class="font-bold text-base"></span></div>
                    <div><span class="text-gray-500 block text-xs">Fecha Registro:</span><span id="view_fecha"></span></div>
                </div>
                <div><h4 class="font-bold text-teal-800 mb-1">Motivo de Consulta</h4><p id="view_motivo" class="bg-white p-3 border rounded-md"></p></div>
                <div><h4 class="font-bold text-teal-800 mb-1">Informe Médico</h4><p id="view_informe" class="bg-white p-3 border rounded-md"></p></div>
                <div><h4 class="font-bold text-teal-800 mb-1">Diagnóstico</h4><p id="view_diagnostico" class="bg-white p-3 border rounded-md"></p></div>
                <div><h4 class="font-bold text-teal-800 mb-1">Tratamiento</h4><p id="view_tratamiento" class="bg-white p-3 border rounded-md"></p></div>
                <div><h4 class="font-bold text-teal-800 mb-1">Evolución</h4><p id="view_evolucion" class="bg-white p-3 border rounded-md"></p></div>
                <div id="view_examenes_container" class="hidden mt-4">
                    <a id="view_examenes_btn" href="#" target="_blank" class="inline-flex items-center px-4 py-2 bg-blue-50 text-blue-700 border border-blue-200 rounded-md font-medium hover:bg-blue-100 transition">
                        <i class="fas fa-file-medical-alt mr-2"></i> Ver Exámenes Adjuntos
                    </a>
                </div>
            </div>
            <div class="px-6 py-4 bg-gray-50 border-t flex justify-between">
                <a id="btn_export_pdf" href="#" target="_blank" class="px-5 py-2.5 bg-gray-800 text-white rounded-md text-sm font-bold hover:bg-gray-900 shadow-sm flex items-center">
                    <i class="fas fa-file-pdf mr-2"></i> Exportar PDF
                </a>
                <button onclick="document.getElementById('modalDetallePaciente').classList.add('hidden')" class="px-5 py-2.5 bg-gray-300 text-gray-800 rounded-md text-sm font-medium hover:bg-gray-400">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
        function showDetails(cita) {
            document.getElementById('det_paciente').innerText = cita.paciente_nombre + ' ' + cita.paciente_apellido;
            document.getElementById('det_contacto').innerText = cita.paciente_telefono;
            
            const d = new Date(cita.fecha + 'T00:00:00');
            document.getElementById('det_fecha').innerText = d.toLocaleDateString('es-ES') + ' a las ' + cita.hora.substring(0,5);
            
            document.getElementById('det_motivo').innerText = cita.motivo;
            
            let estadoHtml = '';
            if(cita.estado === 'pendiente') estadoHtml = '<span class="text-yellow-600 font-bold">Pendiente</span>';
            if(cita.estado === 'confirmada') estadoHtml = '<span class="text-green-600 font-bold">Confirmada</span>';
            if(cita.estado === 'cancelada') estadoHtml = '<span class="text-red-600 font-bold">Cancelada</span>';
            document.getElementById('det_estado').innerHTML = estadoHtml;
            
            document.getElementById('modalDetails').classList.remove('hidden');
        }

        // Live Search Logic
        const searchInput = document.getElementById('searchInput');
        if(searchInput) {
            searchInput.addEventListener('input', function() {
                const q = this.value.trim();
                const container = document.getElementById('searchResults');
                if(q.length < 2) {
                    container.innerHTML = '<div class="col-span-full text-center text-gray-500 py-8"><i class="fas fa-users text-4xl mb-3 text-gray-300"></i><p>Ingresa un dato arriba para buscar en el historial médico.</p></div>';
                    return;
                }

                fetch('php/buscar_paciente.php?q=' + encodeURIComponent(q))
                .then(res => res.json())
                .then(data => {
                    if(data.length === 0) {
                        container.innerHTML = '<div class="col-span-full text-center text-gray-500 py-8">No se encontraron pacientes.</div>';
                        return;
                    }
                    let html = '';
                    data.forEach(p => {
                        // Safe inject
                        const pJson = JSON.stringify(p).replace(/"/g, '&quot;');
                        html += `
                        <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm hover:shadow-md transition">
                            <div class="flex justify-between items-start mb-2">
                                <span class="bg-teal-100 text-teal-800 text-xs font-bold px-2 py-1 rounded">H.M. #${p.id_historia}</span>
                                <span class="text-gray-400 text-xs">${new Date(p.created_at).toLocaleDateString()}</span>
                            </div>
                            <h4 class="font-bold text-gray-800 text-lg truncate">${p.nombre_completo}</h4>
                            <p class="text-gray-500 text-sm mb-4">ID: ${p.identificacion}</p>
                            <button onclick="verPaciente(${pJson})" class="w-full py-2 bg-teal-50 text-teal-700 rounded-md font-medium text-sm hover:bg-teal-100 transition border border-teal-200">
                                <i class="fas fa-folder-open mr-1"></i> Ver Historial
                            </button>
                        </div>
                        `;
                    });
                    container.innerHTML = html;
                });
            });
        }

        function verPaciente(p) {
            document.getElementById('view_id_historia').innerText = '#' + p.id_historia;
            document.getElementById('view_identificacion').innerText = p.identificacion;
            document.getElementById('view_nombre').innerText = p.nombre_completo;
            document.getElementById('view_fecha').innerText = new Date(p.created_at).toLocaleDateString();
            document.getElementById('view_motivo').innerText = p.motivo_consulta || '-';
            document.getElementById('view_informe').innerText = p.informe_medico || '-';
            document.getElementById('view_diagnostico').innerText = p.diagnostico || '-';
            document.getElementById('view_tratamiento').innerText = p.tratamiento || '-';
            document.getElementById('view_evolucion').innerText = p.evolucion || '-';
            
            const examenesContainer = document.getElementById('view_examenes_container');
            const examenesBtn = document.getElementById('view_examenes_btn');
            if(p.examenes_url) {
                examenesBtn.href = p.examenes_url;
                examenesContainer.classList.remove('hidden');
            } else {
                examenesContainer.classList.add('hidden');
            }

            document.getElementById('btn_export_pdf').href = 'historia_pdf.php?id=' + p.id_historia;

            document.getElementById('modalDetallePaciente').classList.remove('hidden');
        }
    </script>
</body>
</html>
