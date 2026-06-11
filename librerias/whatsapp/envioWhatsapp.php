<?php
/**
 * Envio de WhatsApp (compatible con PHP 5.3)
 * Uso:
 *   require_once 'librerias/whatsapp/envioWhatsapp.php';
 *   $res = enviarWhatsappTexto('56912345678', 'Hola');
 */

if (!function_exists('enviarWhatsappTexto')) {
    function enviarWhatsappTexto($numero, $texto) {
        $numero = normalizarNumeroWhatsapp($numero);
        $texto = trim((string) $texto);

        if ($numero === '' || $texto === '') {
            return array('success' => false, 'error' => 'Numero o texto vacio.');
        }

        // Permite definir credenciales desde config.php o desde variables de entorno.
        $url = '';
        if (defined('WHATSAPP_API_URL') && trim((string) WHATSAPP_API_URL) !== '') {
            $url = trim((string) WHATSAPP_API_URL);
        } elseif (getenv('WHATSAPP_API_URL')) {
            $url = trim((string) getenv('WHATSAPP_API_URL'));
        } elseif (defined('WHATSAPP_TUNNEL_BASE') && trim((string) WHATSAPP_TUNNEL_BASE) !== '') {
            $instance = defined('WHATSAPP_INSTANCE') && trim((string) WHATSAPP_INSTANCE) !== '' ? trim((string) WHATSAPP_INSTANCE) : 'JJ_Nueva_Prueba';
            $url = rtrim(trim((string) WHATSAPP_TUNNEL_BASE), '/') . '/message/sendText/' . $instance;
        } elseif (getenv('WHATSAPP_TUNNEL_BASE')) {
            $instanceEnv = getenv('WHATSAPP_INSTANCE') ? trim((string) getenv('WHATSAPP_INSTANCE')) : 'JJ_Nueva_Prueba';
            $url = rtrim(trim((string) getenv('WHATSAPP_TUNNEL_BASE')), '/') . '/message/sendText/' . $instanceEnv;
        } else {
            return array('success' => false, 'error' => 'WHATSAPP_API_URL no configurada.');
        }

        $apiKey = '';
        if (defined('WHATSAPP_API_KEY') && trim((string) WHATSAPP_API_KEY) !== '') {
            $apiKey = trim((string) WHATSAPP_API_KEY);
        } elseif (getenv('WHATSAPP_API_KEY')) {
            $apiKey = trim((string) getenv('WHATSAPP_API_KEY'));
        } else {
            return array('success' => false, 'error' => 'WHATSAPP_API_KEY no configurada.');
        }

        $data = array(
            'number' => $numero,
            'text' => $texto
        );

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json',
            'apikey: ' . $apiKey
        ));
        // Mantiene compatibilidad con entornos donde asi venia funcionando.
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        // Sin timeout, curl puede colgarse minutos si la API/tunel no responde; el cron mantiene flock y bloquea el resto de ejecuciones.
        $connT = (defined('WHATSAPP_CURL_CONNECT_TIMEOUT') && (int) WHATSAPP_CURL_CONNECT_TIMEOUT > 0) ? (int) WHATSAPP_CURL_CONNECT_TIMEOUT : 12;
        $totT = (defined('WHATSAPP_CURL_TIMEOUT') && (int) WHATSAPP_CURL_TIMEOUT > 0) ? (int) WHATSAPP_CURL_TIMEOUT : 35;
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connT);
        curl_setopt($ch, CURLOPT_TIMEOUT, $totT);

        $response = curl_exec($ch);
        $curlError = curl_errno($ch) ? curl_error($ch) : '';
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError !== '') {
            return array('success' => false, 'error' => 'Error cURL: ' . $curlError);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            return array('success' => false, 'error' => 'HTTP ' . $httpCode . ' => ' . (string) $response);
        }

        $apiCheck = interpretarCuerpoRespuestaWhatsappApi($response);
        if (!$apiCheck['ok']) {
            return array(
                'success' => false,
                'error' => 'API: ' . (isset($apiCheck['error']) ? $apiCheck['error'] : 'respuesta no exitosa'),
                'response' => (string) $response,
                'http_code' => $httpCode
            );
        }

        return array('success' => true, 'response' => (string) $response, 'http_code' => $httpCode);
    }
}

/**
 * Muchas APIs devuelven HTTP 200 con JSON { "error": "..." } o "success": false.
 * Sin esto el cron marcaba enviada aunque WhatsApp no hubiera salido.
 */
if (!function_exists('interpretarCuerpoRespuestaWhatsappApi')) {
    function interpretarCuerpoRespuestaWhatsappApi($responseBody) {
        $body = trim((string) $responseBody);
        if ($body === '') {
            return array('ok' => true, 'error' => '');
        }
        $j = json_decode($body, true);
        if (!is_array($j)) {
            return array('ok' => true, 'error' => '');
        }
        if (array_key_exists('success', $j) && $j['success'] === false) {
            $msg = '';
            if (isset($j['message'])) {
                $msg = is_string($j['message']) ? $j['message'] : json_encode($j['message']);
            }
            return array('ok' => false, 'error' => $msg !== '' ? $msg : 'success=false');
        }
        if (isset($j['error'])) {
            if (is_string($j['error']) && trim($j['error']) !== '') {
                return array('ok' => false, 'error' => $j['error']);
            }
            if (is_array($j['error']) && count($j['error']) > 0) {
                return array('ok' => false, 'error' => json_encode($j['error']));
            }
        }
        return array('ok' => true, 'error' => '');
    }
}

if (!function_exists('normalizarNumeroWhatsapp')) {
    function normalizarNumeroWhatsapp($numero) {
        $numero = (string) $numero;
        $soloDigitos = preg_replace('/[^0-9]/', '', $numero);
        return trim((string) $soloDigitos);
    }
}