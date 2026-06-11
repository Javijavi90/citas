<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/php/config.php';

$url = defined('WHATSAPP_API_URL') ? WHATSAPP_API_URL : '';
$apikey = defined('WHATSAPP_API_KEY') ? WHATSAPP_API_KEY : '';

if ($url === '' || $apikey === '') {
    exit('Falta configurar WHATSAPP_API_URL o WHATSAPP_API_KEY.');
}

$numero = "56994359799";

$mensaje = "Hola Mery 👋\n\n" .
            "Tienes una reserva mañana a las 15:00 hrs.\n\n" .
            "Responde:\n" .
            "SI para confirmar\n" .
            "NO para cancelar";

$data = array(
    "number" => $numero,
    "text" => $mensaje
);

$ch = curl_init($url);

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    "Content-Type: application/json",
    "apikey: " . $apikey
));

curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);

if(curl_errno($ch)) {
    echo 'Error cURL: ' . curl_error($ch);
} else {
    echo '<pre>';
    print_r($response);
    echo '</pre>';
}

curl_close($ch);