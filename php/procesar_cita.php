<?php
require_once 'config.php';

// Habilitar reporte de errores para debug, o capturar todo
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');

$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Datos inválidos.']);
    exit;
}

$nombre = trim($data['nombre'] ?? '');
$apellido = trim($data['apellido'] ?? '');
$telefono = trim($data['telefono'] ?? '');
$correo = trim($data['correo'] ?? '');
$doctor_id = (int)($data['doctor_id'] ?? 0);
$fecha = trim($data['fecha'] ?? '');
$hora = trim($data['hora'] ?? '');
$motivo = trim($data['motivo'] ?? '');

if (empty($nombre) || empty($apellido) || empty($telefono) || empty($doctor_id) || empty($fecha) || empty($hora) || empty($motivo)) {
    echo json_encode(['success' => false, 'message' => 'Todos los campos obligatorios deben ser completados.']);
    exit;
}

$db = getDBConnection();
if (!$db) {
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la base de datos.']);
    exit;
}

try {
    // 1. Obtener datos del doctor
    $stmt = $db->prepare("SELECT nombre, apellido, telefono FROM doctores WHERE id = :id AND perfil = 'doctor'");
    $stmt->execute([':id' => $doctor_id]);
    $doctor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doctor) {
        echo json_encode(['success' => false, 'message' => 'Doctor seleccionado no válido.']);
        exit;
    }

    // 2. Insertar cita en estado 'pendiente'
    $ins = $db->prepare("INSERT INTO citas (paciente_nombre, paciente_apellido, paciente_telefono, paciente_correo, doctor_id, fecha, hora, motivo, estado) 
                         VALUES (:nom, :ape, :tel, :cor, :doc, :fec, :hor, :mot, 'pendiente')");
    $ins->execute([
        ':nom' => $nombre,
        ':ape' => $apellido,
        ':tel' => $telefono,
        ':cor' => $correo,
        ':doc' => $doctor_id,
        ':fec' => $fecha,
        ':hor' => $hora,
        ':mot' => $motivo
    ]);
    
    $cita_id = $db->lastInsertId();

    // 3. Enviar mensaje de WhatsApp al Doctor
    $fechaCompleta = date('d-m-Y', strtotime($fecha)) . ' a las ' . $hora;
    $nombrePaciente = $nombre . ' ' . $apellido;
    $nombreDoctor = $doctor['nombre'] . ' ' . $doctor['apellido'];
    $telDoctor = $doctor['telefono'];

    $msjDoctor = "Hola Dr. *$nombreDoctor*, se ha registrado una cita a nombre de *$nombrePaciente* para el dia *$fechaCompleta*.\n\nMotivo: *$motivo*\n\nPor favor indique *3* para confirmar la cita, o *4* PARA CANCELARLA.";

    enviarWhatsAppMensaje($telDoctor, $msjDoctor);

    // 4. Enviar correo al paciente si dejó su correo
    if (!empty($correo) && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        enviarCorreoPaciente($correo, $nombrePaciente, $fechaCompleta, $nombreDoctor);
    }

    echo json_encode(['success' => true, 'message' => 'Cita registrada con éxito.']);
} catch (Exception $e) {
    error_log("Error al procesar cita: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error interno del servidor.']);
}

// Funciones Auxiliares para Whatsapp y Correo

function enviarWhatsAppMensaje($numero, $mensaje) {
    $url = WHATSAPP_API_URL; // Configurado en config.php
    $apiKey = WHATSAPP_API_KEY;

    // Normalizar número (quitar + y espacios)
    $numero = preg_replace('/[^0-9]/', '', $numero);

    $data = [
        "number" => $numero,
        "options" => [
            "delay" => 1200,
            "presence" => "composing"
        ],
        "textMessage" => [
            "text" => $mensaje
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'apikey: ' . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

function enviarCorreoPaciente($correoDestino, $nombrePaciente, $fechaCompleta, $nombreDoctor) {
    // Si tienes un sistema SMTP configurado (PHPMailer en librerias, etc) lo puedes usar.
    // Usaremos la función mail nativa para este ejemplo, asumiendo un entorno genérico.
    $asunto = "Solicitud de Cita - Centro Odontológico la Pachamama";
    
    $logoUrl = rtrim(SITE_URL, '/') . '/img/logo.png';
    
    $html = "
    <html>
    <head><style>body{font-family:Arial,sans-serif;}</style></head>
    <body style='background:#f9f9f9; padding:20px;'>
        <div style='background:#ffffff; max-width:600px; margin:auto; padding:30px; border-radius:10px; box-shadow:0 0 10px rgba(0,0,0,0.1);'>
            <div style='text-align:center;'>
                <img src='{$logoUrl}' alt='Logo Pachamama' style='max-height:80px;'>
                <h2 style='color:#0d9488;'>Solicitud de Cita Recibida</h2>
            </div>
            <p>Hola <strong>{$nombrePaciente}</strong>,</p>
            <p>Hemos recibido tu solicitud de cita para el <strong>{$fechaCompleta}</strong> con el Dr. <strong>{$nombreDoctor}</strong>.</p>
            <p>En breve nos comunicaremos contigo vía WhatsApp para confirmar tu cita.</p>
            <hr style='border:none; border-top:1px solid #eee; margin:20px 0;'>
            <h4 style='color:#134e4a; margin-bottom:5px;'>Centro Odontológico la Pachamama</h4>
            <p style='color:#666; font-size:14px; margin-top:0;'>
                <strong>Teléfono:</strong> 04268548696<br>
                <strong>Dirección:</strong> Avenida la Paz, Calle 5 con transversal 3, Torre Panamericana<br>
                <strong>Atención:</strong> Lunes a Viernes de 9am a 3pm.
            </p>
        </div>
    </body>
    </html>
    ";

    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: Centro Odontológico la Pachamama <noreply@bddcomando.net>" . "\r\n";

    @mail($correoDestino, $asunto, $html, $headers);
}
