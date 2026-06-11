<?php
$numero = '';
$mensaje = '';

if(isset($data['from'])) {
    $numero = $data['from'];
}

if(isset($data['message'])) {
    $mensaje = strtoupper(trim($data['message']));
}

/*
----------------------------------
RESPUESTA SI
----------------------------------
*/

if($mensaje == 'SI') {

    $texto = "✅ Su hora fue confirmada correctamente.";

    enviarWhatsapp($numero, $texto);

}

/*
----------------------------------
RESPUESTA NO
----------------------------------
*/

if($mensaje == 'NO') {

    $texto = "❌ Su hora fue cancelada correctamente.";

    enviarWhatsapp($numero, $texto);

}

http_response_code(200);

echo 'OK';

/*
----------------------------------
FUNCION ENVIAR WHATSAPP
----------------------------------
*/

function enviarWhatsapp($numero, $texto)
{

    $url = "https://TU_URL_API/message/sendText/JJ_Nueva_Prueba";
    $apikey = "TU_API_KEY";

    $data = [
        "number" => $numero,
        "text" => $texto
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "apikey: $apikey"
    ]);

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    curl_exec($ch);

    curl_close($ch);
}