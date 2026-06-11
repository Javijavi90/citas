<?php
require_once 'config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDBConnection();
    
    $identificacion = sanitize($_POST['identificacion'] ?? '');
    $nombre = sanitize($_POST['nombre_completo'] ?? '');
    $motivo = sanitize($_POST['motivo_consulta'] ?? '');
    $informe = sanitize($_POST['informe_medico'] ?? '');
    $diagnostico = sanitize($_POST['diagnostico'] ?? '');
    $tratamiento = sanitize($_POST['tratamiento'] ?? '');
    $evolucion = sanitize($_POST['evolucion'] ?? '');
    $doctor_id = $_SESSION['user_id'];
    
    $examenes_url = null;
    
    // Subir archivo si existe
    if (isset($_FILES['examenes']) && $_FILES['examenes']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../examenes/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $fileExt = strtolower(pathinfo($_FILES['examenes']['name'], PATHINFO_EXTENSION));
        if (in_array($fileExt, ['pdf', 'jpg', 'jpeg', 'png'])) {
            $fileName = uniqid('examen_') . '.' . $fileExt;
            $destPath = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES['examenes']['tmp_name'], $destPath)) {
                $examenes_url = 'examenes/' . $fileName;
            }
        }
    }
    
    $stmt = $db->prepare("INSERT INTO pacientes (identificacion, nombre_completo, motivo_consulta, informe_medico, diagnostico, tratamiento, evolucion, examenes_url, doctor_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    if ($stmt->execute([$identificacion, $nombre, $motivo, $informe, $diagnostico, $tratamiento, $evolucion, $examenes_url, $doctor_id])) {
        header("Location: ../dashboard.php?msg=paciente_added&view=pacientes");
        exit;
    } else {
        header("Location: ../dashboard.php?error=paciente_failed&view=pacientes");
        exit;
    }
}
header("Location: ../dashboard.php");
exit;
