<?php
/**
 * GoHighLevel Integration — AgendlyApp
 * Envía notificaciones WhatsApp vía webhook de GoHighLevel
 * 
 * ============================================================
 * CONFIGURACIÓN EN GO HIGH LEVEL:
 * ============================================================
 * 
 * 1. Inicia sesión en tu cuenta GoHighLevel (https://app.gohighlevel.com)
 * 
 * 2. Ve a Settings > API Keys y copia tu API Key.
 *    Pégala en config.php como GHL_API_KEY.
 * 
 * 3. Crea un nuevo Workflow:
 *    - Trigger: "Webhook" (Inbound Webhook)
 *    - Copia la URL del webhook que genera GHL
 *    - Pégala en config.php como GHL_WEBHOOK_URL
 * 
 * 4. En el workflow, agrega las siguientes acciones:
 *    a. "Send WhatsApp" action
 *    b. En el mensaje, usa las variables del webhook:
 *       - {{contact.phone}} — Teléfono destino
 *       - {{trigger.event_name}} — Nombre del evento
 *       - {{trigger.event_date}} — Fecha
 *       - {{trigger.event_time}} — Hora
 *       - {{trigger.message}} — Mensaje completo
 * 
 * 5. Plantilla de mensaje sugerida:
 *    "📅 *Recordatorio - {{trigger.company_name}}*
 *     
 *     Evento: {{trigger.event_name}}
 *     Fecha: {{trigger.event_date}}
 *     Hora: {{trigger.event_time}}
 *     
 *     {{trigger.message}}"
 * 
 * 6. Activa el workflow y publica.
 * 
 * 7. Para agregar contactos automáticamente a GHL,
 *    puedes usar la API de contactos (v2):
 *    POST https://services.leadconnectorhq.com/contacts/
 *    Headers: Authorization: Bearer {API_KEY}, Version: 2021-07-28
 * 
 * ============================================================
 */

/**
 * Enviar datos al webhook de GoHighLevel
 * 
 * @param array $data Datos del evento/recordatorio
 * @return bool true si se envió correctamente
 */
function sendGHLWebhook($data) {
    $webhookUrl = GHL_WEBHOOK_URL;

    if (empty($webhookUrl)) {
        return false;
    }

    $payload = json_encode($data);

    $ch = curl_init($webhookUrl);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Content-Length: ' . strlen($payload)
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        error_log("GHL Webhook Error: " . $error);
        return false;
    }

    // GHL webhooks typically return 200 on success
    if ($httpCode >= 200 && $httpCode < 300) {
        return true;
    }

    error_log("GHL Webhook HTTP $httpCode: $response");
    return false;
}

/**
 * Crear o actualizar contacto en GoHighLevel via API v2
 * Útil para registrar nuevas empresas/usuarios en GHL
 * 
 * @param array $contactData [firstName, lastName, email, phone, companyName]
 * @return array|false Contact data or false on failure
 */
function createGHLContact($contactData) {
    $apiKey = GHL_API_KEY;
    $locationId = GHL_LOCATION_ID;

    if (empty($apiKey) || empty($locationId)) {
        return false;
    }

    $url = 'https://services.leadconnectorhq.com/contacts/';

    $payload = json_encode(array(
        'firstName' => isset($contactData['firstName']) ? $contactData['firstName'] : '',
        'lastName' => isset($contactData['lastName']) ? $contactData['lastName'] : '',
        'email' => isset($contactData['email']) ? $contactData['email'] : '',
        'phone' => isset($contactData['phone']) ? $contactData['phone'] : '',
        'companyName' => isset($contactData['companyName']) ? $contactData['companyName'] : '',
        'locationId' => $locationId,
        'source' => 'AgendlyApp',
        'tags' => array('agendapro-user')
    ));

    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
            'Version: 2021-07-28'
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode >= 200 && $httpCode < 300) {
        return json_decode($response, true);
    }

    error_log("GHL Create Contact HTTP $httpCode: $response");
    return false;
}
?>
