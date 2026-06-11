<?php

function citas_webhook_handle_doctor_reply($db, $telefono, $mensajeCmd) {
    // 1. Verificar si el número pertenece a un doctor registrado.
    $stmt = $db->prepare("SELECT id, nombre, apellido FROM doctores WHERE telefono LIKE :tel AND perfil = 'doctor'");
    // Buscamos con un LIKE flexible para evitar problemas con prefijos de países si vienen diferentes (aunque se debe normalizar).
    $telNormalizado = '%' . substr($telefono, -9);
    $stmt->execute([':tel' => $telNormalizado]);
    $doctor = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doctor) {
        // No es un doctor registrado. No interceptamos, devolvemos false para que lo procesen otros módulos.
        return false;
    }

    $doctorId = $doctor['id'];

    // 2. Buscar la cita pendiente más reciente de este doctor.
    $stmt = $db->prepare("SELECT id, paciente_nombre, paciente_apellido, paciente_telefono, fecha, hora 
                          FROM citas 
                          WHERE doctor_id = :did AND estado = 'pendiente' 
                          ORDER BY created_at ASC LIMIT 1");
    $stmt->execute([':did' => $doctorId]);
    $cita = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cita) {
        // El doctor respondió 3 o 4, pero no tiene citas pendientes. 
        // Interceptamos para no molestar a los otros sistemas.
        citas_webhook_reply($telefono, "No tienes citas pendientes por confirmar o cancelar en este momento.");
        return true;
    }

    $citaId = $cita['id'];
    $nombrePaciente = $cita['paciente_nombre'] . ' ' . $cita['paciente_apellido'];
    $fechaCompleta = date('d-m-Y', strtotime($cita['fecha'])) . ' a las ' . $cita['hora'];
    $nombreDoctor = $doctor['nombre'] . ' ' . $doctor['apellido'];
    
    // El paciente_telefono debe formatearse si es necesario.
    $telPaciente = $cita['paciente_telefono'];

    if ($mensajeCmd === '3') {
        // Confirmar cita
        $upd = $db->prepare("UPDATE citas SET estado = 'confirmada' WHERE id = :id");
        $upd->execute([':id' => $citaId]);

        // Avisar al doctor
        citas_webhook_reply($telefono, "Has CONFIRMADO exitosamente la cita de *$nombrePaciente* para el *$fechaCompleta*.");

        // Mensaje al paciente
        $msjPaciente = "Hola *$nombrePaciente*, este es un mensaje automatico. Tu cita para el *$fechaCompleta* con el Dr *$nombreDoctor* ha sido confirmada. Te esperamos en *Centro Odontologico la Pachamama*, donde tu salud es nuestra prioridad.\n\nEste mensaje fue generado de forma automatica. No responder.";
        citas_webhook_reply($telPaciente, $msjPaciente);

    } elseif ($mensajeCmd === '4') {
        // Cancelar cita
        $upd = $db->prepare("UPDATE citas SET estado = 'cancelada' WHERE id = :id");
        $upd->execute([':id' => $citaId]);

        // Avisar al doctor
        citas_webhook_reply($telefono, "Has CANCELADO la cita de *$nombrePaciente* para el *$fechaCompleta*.");

        // Mensaje al paciente
        $msjPaciente = "Hola *$nombrePaciente*, lamentablemente nuestros especialistas no estan disponibles para la fecha indicada, puedes elegir otra fecha ingresando a nuestra web, o comunicarte con nosotros al numero *04268548696* para confirmar los horarios disponibles. Lamentamos las molestias que esto pueda ocasionar. Contactenos y con gusto le atenderemos.";
        citas_webhook_reply($telPaciente, $msjPaciente);
    }

    return true; // Interceptado con éxito
}

function citas_webhook_reply($numero, $mensaje) {
    $url = WHATSAPP_API_URL;
    $apiKey = WHATSAPP_API_KEY;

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
}
