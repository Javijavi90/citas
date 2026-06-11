<?php
require_once 'php/config.php';
requireLogin();

$id_historia = (int)($_GET['id'] ?? 0);

if ($id_historia <= 0) {
    die("ID de Historia inválido.");
}

$db = getDBConnection();
$stmt = $db->prepare("
    SELECT p.*, d.nombre as doc_nombre, d.apellido as doc_apellido 
    FROM pacientes p
    JOIN doctores d ON p.doctor_id = d.id
    WHERE p.id_historia = ?
");
$stmt->execute([$id_historia]);
$paciente = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paciente) {
    die("Paciente no encontrado.");
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historia Médica #<?php echo $paciente['id_historia']; ?> - <?php echo htmlspecialchars($paciente['nombre_completo']); ?></title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            body { background-color: #fff; }
            .no-print { display: none !important; }
            .print-container { max-width: 100%; margin: 0; padding: 0; box-shadow: none; border: none; }
            .page-break { page-break-before: always; }
        }
        body { background-color: #f3f4f6; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; }
        .print-container { max-width: 800px; margin: 40px auto; background: #fff; padding: 40px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
    </style>
</head>
<body class="text-gray-800">
    
    <div class="text-center mb-8 no-print">
        <button onclick="window.print()" class="bg-teal-600 hover:bg-teal-700 text-white px-6 py-2 rounded-md font-bold text-lg shadow-md transition">
            <svg class="w-5 h-5 inline-block mr-2 -mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
            Imprimir / Guardar como PDF
        </button>
    </div>

    <div class="print-container">
        <!-- Header -->
        <div class="flex justify-between items-center border-b-2 border-teal-800 pb-4 mb-6">
            <div class="flex items-center">
                <!-- If you have a real logo, place its URL here -->
                <div class="w-16 h-16 bg-teal-800 rounded-full flex items-center justify-center text-white mr-4">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-teal-900 uppercase">C.O. La Pachamama</h1>
                    <p class="text-sm text-gray-600">Avenida la Paz, Calle 5 con transversal 3, Torre Panamericana</p>
                    <p class="text-sm text-gray-600">Teléfono: 04268548696</p>
                </div>
            </div>
            <div class="text-right">
                <h2 class="text-xl font-bold text-gray-800">Historia Médica</h2>
                <p class="text-lg text-teal-700 font-bold">N° <?php echo str_pad($paciente['id_historia'], 6, '0', STR_PAD_LEFT); ?></p>
                <p class="text-sm text-gray-500">Fecha: <?php echo date('d/m/Y', strtotime($paciente['created_at'])); ?></p>
            </div>
        </div>

        <!-- Doctor Info -->
        <div class="mb-6 bg-teal-50 p-3 rounded text-sm text-teal-900 border border-teal-100">
            <strong>Especialista Tratante:</strong> Dr(a). <?php echo htmlspecialchars($paciente['doc_nombre'] . ' ' . $paciente['doc_apellido']); ?>
        </div>

        <!-- Patient Info -->
        <h3 class="text-lg font-bold border-b border-gray-300 pb-1 mb-3 text-gray-800">1. Datos del Paciente</h3>
        <div class="grid grid-cols-2 gap-4 mb-6">
            <div>
                <span class="text-xs text-gray-500 block uppercase tracking-wide">Nombre Completo</span>
                <span class="font-semibold text-lg"><?php echo htmlspecialchars($paciente['nombre_completo']); ?></span>
            </div>
            <div>
                <span class="text-xs text-gray-500 block uppercase tracking-wide">Identificación / Cédula</span>
                <span class="font-semibold text-lg"><?php echo htmlspecialchars($paciente['identificacion']); ?></span>
            </div>
        </div>

        <!-- Clinical Details -->
        <h3 class="text-lg font-bold border-b border-gray-300 pb-1 mb-3 text-gray-800">2. Evaluación Clínica</h3>
        
        <div class="mb-4">
            <span class="text-xs text-gray-500 block uppercase tracking-wide mb-1">Motivo de la Consulta</span>
            <p class="text-gray-800 bg-gray-50 p-3 rounded text-sm whitespace-pre-wrap"><?php echo htmlspecialchars($paciente['motivo_consulta']); ?></p>
        </div>

        <div class="mb-4">
            <span class="text-xs text-gray-500 block uppercase tracking-wide mb-1">Informe Médico</span>
            <p class="text-gray-800 bg-gray-50 p-3 rounded text-sm whitespace-pre-wrap"><?php echo !empty($paciente['informe_medico']) ? htmlspecialchars($paciente['informe_medico']) : 'No especificado.'; ?></p>
        </div>

        <div class="mb-4">
            <span class="text-xs text-gray-500 block uppercase tracking-wide mb-1">Diagnóstico</span>
            <p class="text-gray-800 bg-gray-50 p-3 rounded text-sm whitespace-pre-wrap"><?php echo htmlspecialchars($paciente['diagnostico']); ?></p>
        </div>

        <div class="mb-4">
            <span class="text-xs text-gray-500 block uppercase tracking-wide mb-1">Tratamiento</span>
            <p class="text-gray-800 bg-gray-50 p-3 rounded text-sm whitespace-pre-wrap"><?php echo !empty($paciente['tratamiento']) ? htmlspecialchars($paciente['tratamiento']) : 'No especificado.'; ?></p>
        </div>

        <div class="mb-8">
            <span class="text-xs text-gray-500 block uppercase tracking-wide mb-1">Evolución</span>
            <p class="text-gray-800 bg-gray-50 p-3 rounded text-sm whitespace-pre-wrap"><?php echo !empty($paciente['evolucion']) ? htmlspecialchars($paciente['evolucion']) : 'No especificado.'; ?></p>
        </div>

        <!-- Footer / Signature -->
        <div class="mt-16 pt-8 text-center w-1/2 mx-auto">
            <div class="border-t border-gray-400 mb-2"></div>
            <p class="font-bold text-gray-800">Dr(a). <?php echo htmlspecialchars($paciente['doc_nombre'] . ' ' . $paciente['doc_apellido']); ?></p>
            <p class="text-sm text-gray-500">Firma y Sello</p>
        </div>
        
    </div>

    <script>
        // Si el usuario quiere impresión inmediata al abrir, descomentar:
        // window.onload = function() { window.print(); }
    </script>
</body>
</html>
