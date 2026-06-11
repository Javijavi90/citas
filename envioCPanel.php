<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/php/config.php';

$url = defined('WHATSAPP_API_URL') ? WHATSAPP_API_URL : '';
$apikey = defined('WHATSAPP_API_KEY') ? WHATSAPP_API_KEY : '';

if ($url === '' || $apikey === '') {
    exit('Falta configurar WHATSAPP_API_URL o WHATSAPP_API_KEY.');
}

$data = array(
    'number' => '56975425653', // Tu número real
    'text' => 'Prueba desde cPanel con Debug'
);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    'Content-Type: application/json',
    'apikey: ' . $apikey
));
// Ignorar errores de certificado para la prueba
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 

$response = curl_exec($ch);

if(curl_errno($ch)) {
    echo 'Error de cURL: ' . curl_error($ch);
} else {
    echo "<h3>Respuesta:</h3>";
    echo "<pre>$response</pre>";
}

curl_close($ch);