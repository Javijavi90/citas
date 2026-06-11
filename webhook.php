<?php
/**
 * Webhook WhatsApp - creacion guiada de agendamientos presenciales.
 * Compatible con PHP 5.3.
 */

require_once __DIR__ . '/php/config.php';
require_once __DIR__ . '/php/plan_guard.php';
require_once __DIR__ . '/php/helpers/reminder_fecha_envio.php';
require_once __DIR__ . '/librerias/whatsapp/envioWhatsapp.php';
require_once __DIR__ . '/librerias/whatsapp/plantillas_whatsapp.php';

$db = getDBConnection();
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$numero = wa_webhook_extract_number($data);
$mensajeOriginal = wa_webhook_extract_message($data);
$mensaje = trim((string) $mensajeOriginal);
$mensajeCmd = strtoupper($mensaje);

if (!$db) {
    wa_webhook_reply($numero, 'No se pudo conectar con el sistema. Intenta nuevamente mas tarde.');
    wa_webhook_finish();
}

wa_webhook_ensure_session_table($db);

$telefono = normalizarNumeroWhatsapp($numero);
if ($telefono === '' || $mensaje === '') {
    wa_webhook_finish();
}

$usuario = wa_webhook_find_user_by_phone($db, $telefono);
if (!$usuario) {
    wa_webhook_reply($telefono, 'Este numero no esta autorizado para crear agendamientos. Debe estar registrado como usuario activo en AgendlyApp.');
    wa_webhook_finish();
}

if ($mensajeCmd === 'AYUDA') {
    wa_webhook_reply($telefono, wa_webhook_help_message());
    wa_webhook_finish();
}

if ($mensajeCmd === 'CANCELAR') {
    wa_webhook_delete_session($db, $telefono);
    wa_webhook_reply($telefono, 'Solicitud cancelada. Puedes enviar AGENDAR para iniciar un nuevo agendamiento presencial.');
    wa_webhook_finish();
}

$session = wa_webhook_get_session($db, $telefono);

if ($mensajeCmd === 'ESTADO') {
    if (!$session) {
        wa_webhook_reply($telefono, 'No tienes un agendamiento en curso. Envia AGENDAR para comenzar.');
    } else {
        wa_webhook_reply($telefono, wa_webhook_status_message($session));
    }
    wa_webhook_finish();
}

if (!$session) {
    if (strpos($mensajeCmd, 'AGENDAR') === 0 && $mensajeCmd !== 'AGENDAR') {
        $parseError = '';
        $oneShot = wa_webhook_parse_agendar_un_mensaje($mensaje, $parseError);
        if ($oneShot === false) {
            wa_webhook_reply($telefono, wa_webhook_format_parse_error($parseError));
            wa_webhook_finish();
        }
        if (wa_webhook_has_exact_overlap($db, (int) $usuario['empresa_id'], (int) $usuario['id'], $oneShot['fecha'], $oneShot['hora'])) {
            wa_webhook_reply($telefono, 'Ya tienes un agendamiento ese dia a esa hora. Cambia la hora e intenta nuevamente.');
            wa_webhook_finish();
        }
        $createdOneShot = wa_webhook_create_event($db, $usuario, $oneShot);
        if (!$createdOneShot['success']) {
            wa_webhook_reply($telefono, isset($createdOneShot['error']) ? $createdOneShot['error'] : 'No se pudo crear el agendamiento.');
            wa_webhook_finish();
        }
        wa_webhook_reply($telefono, 'Agendamiento presencial creado correctamente.' . "\n\n" . wa_webhook_event_summary($oneShot));
    } elseif ($mensajeCmd === 'AGENDAR') {
        wa_webhook_save_session($db, $telefono, $usuario, 'esperando_agendamiento_completo', array());
        wa_webhook_reply($telefono, 'Hola ' . wa_webhook_user_name($usuario) . ". Usa este formato corto con punto y coma (;):\n\n" . wa_webhook_full_agendar_template());
    } else {
        wa_webhook_reply($telefono, 'Para crear un agendamiento presencial envia AGENDAR o envia el agendamiento completo. Para ver instrucciones envia AYUDA.');
    }
    wa_webhook_finish();
}

$payload = wa_webhook_session_payload($session);
$estado = isset($session['estado']) ? $session['estado'] : '';

if (strpos($mensajeCmd, 'AGENDAR') === 0 && $mensajeCmd !== 'AGENDAR') {
    $parseErrorFromSession = '';
    $oneShotFromSession = wa_webhook_parse_agendar_un_mensaje($mensaje, $parseErrorFromSession);
    if ($oneShotFromSession === false) {
        wa_webhook_reply($telefono, wa_webhook_format_parse_error($parseErrorFromSession));
        wa_webhook_finish();
    }
    if (wa_webhook_has_exact_overlap($db, (int) $usuario['empresa_id'], (int) $usuario['id'], $oneShotFromSession['fecha'], $oneShotFromSession['hora'])) {
        wa_webhook_reply($telefono, 'Ya tienes un agendamiento ese dia a esa hora. Cambia la hora e intenta nuevamente.');
        wa_webhook_finish();
    }
    $createdFromSession = wa_webhook_create_event($db, $usuario, $oneShotFromSession);
    if (!$createdFromSession['success']) {
        wa_webhook_reply($telefono, isset($createdFromSession['error']) ? $createdFromSession['error'] : 'No se pudo crear el agendamiento.');
        wa_webhook_finish();
    }
    wa_webhook_delete_session($db, $telefono);
    wa_webhook_reply($telefono, 'Agendamiento presencial creado correctamente.' . "\n\n" . wa_webhook_event_summary($oneShotFromSession));
    wa_webhook_finish();
}

if ($estado === 'esperando_agendamiento_completo') {
    $parseErrorSession = '';
    $oneShotSession = wa_webhook_parse_agendar_un_mensaje($mensaje, $parseErrorSession);
    if ($oneShotSession === false) {
        wa_webhook_reply($telefono, wa_webhook_format_parse_error($parseErrorSession));
        wa_webhook_finish();
    }
    if (wa_webhook_has_exact_overlap($db, (int) $usuario['empresa_id'], (int) $usuario['id'], $oneShotSession['fecha'], $oneShotSession['hora'])) {
        wa_webhook_reply($telefono, 'Ya tienes un agendamiento ese dia a esa hora. Cambia la hora e intenta nuevamente.');
        wa_webhook_finish();
    }
    $createdSession = wa_webhook_create_event($db, $usuario, $oneShotSession);
    if (!$createdSession['success']) {
        wa_webhook_reply($telefono, isset($createdSession['error']) ? $createdSession['error'] : 'No se pudo crear el agendamiento.');
        wa_webhook_finish();
    }
    wa_webhook_delete_session($db, $telefono);
    wa_webhook_reply($telefono, 'Agendamiento presencial creado correctamente.' . "\n\n" . wa_webhook_event_summary($oneShotSession));
    wa_webhook_finish();
}

if ($estado === 'esperando_nombre') {
    if (strlen($mensaje) < 3) {
        wa_webhook_reply($telefono, 'Indica un nombre de evento mas descriptivo. Ejemplo: Reunion con cliente.');
        wa_webhook_finish();
    }
    $payload['nombre_evento'] = wa_webhook_clean_text($mensaje, 120);
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_fecha', $payload);
    wa_webhook_reply($telefono, 'Indica la fecha en formato DD-MM-YYYY. Ejemplo: 15-05-2026.');
    wa_webhook_finish();
}

if ($estado === 'esperando_fecha') {
    $fecha = wa_webhook_parse_date($mensaje);
    if ($fecha === false) {
        wa_webhook_reply($telefono, 'La fecha no es valida. Usa el formato DD-MM-YYYY. Ejemplo: 15-05-2026.');
        wa_webhook_finish();
    }
    $payload['fecha'] = $fecha;
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_hora', $payload);
    wa_webhook_reply($telefono, 'Indica la hora en formato HH:MM. Ejemplo: 14:30.');
    wa_webhook_finish();
}

if ($estado === 'esperando_hora') {
    $hora = wa_webhook_parse_time($mensaje);
    if ($hora === false) {
        wa_webhook_reply($telefono, 'La hora no es valida. Usa el formato HH:MM. Ejemplo: 14:30.');
        wa_webhook_finish();
    }
    if (!isset($payload['fecha']) || !wa_webhook_datetime_is_future($payload['fecha'], $hora)) {
        wa_webhook_reply($telefono, 'La fecha y hora ya pasaron. Indica otra hora o envia CANCELAR para empezar de nuevo.');
        wa_webhook_finish();
    }
    if (wa_webhook_has_exact_overlap($db, (int) $usuario['empresa_id'], (int) $usuario['id'], $payload['fecha'], $hora)) {
        wa_webhook_reply($telefono, 'Ya tienes un agendamiento ese dia a esa hora. Indica otra hora.');
        wa_webhook_finish();
    }
    $payload['hora'] = $hora;
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_descripcion', $payload);
    wa_webhook_reply($telefono, 'Indica una descripcion o responde OMITIR.');
    wa_webhook_finish();
}

if ($estado === 'esperando_descripcion') {
    $payload['descripcion'] = ($mensajeCmd === 'OMITIR') ? '' : wa_webhook_clean_text($mensaje, 500);
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_invitados', $payload);
    wa_webhook_reply($telefono, "Indica invitados en formato:\nNombre, telefono, correo\n\nPuedes separar varios con punto y coma (;), o responder OMITIR.");
    wa_webhook_finish();
}

if ($estado === 'esperando_invitados') {
    if ($mensajeCmd === 'OMITIR') {
        $payload['invitados'] = array();
    } else {
        $invitados = wa_webhook_parse_invitados($mensaje);
        if ($invitados === false) {
            wa_webhook_reply($telefono, "No pude leer los invitados. Usa:\nNombre, telefono, correo\n\nEjemplo: Maria Perez, 56911111111, maria@correo.com\nO responde OMITIR.");
            wa_webhook_finish();
        }
        $payload['invitados'] = $invitados;
    }
    if (!isset($payload['notificaciones']) || !is_array($payload['notificaciones'])) {
        $payload['notificaciones'] = array();
    }
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorios', $payload);
    wa_webhook_reply($telefono, "Deseas agregar recordatorios?\n\nResponde SI para agregar uno o NO para continuar sin recordatorios.");
    wa_webhook_finish();
}

if ($estado === 'esperando_recordatorios') {
    if ($mensajeCmd === 'NO' || $mensajeCmd === 'OMITIR') {
        if (!isset($payload['notificaciones']) || !is_array($payload['notificaciones'])) {
            $payload['notificaciones'] = array();
        }
        wa_webhook_save_session($db, $telefono, $usuario, 'confirmacion', $payload);
        wa_webhook_reply($telefono, wa_webhook_confirmation_message($payload));
        wa_webhook_finish();
    }
    if ($mensajeCmd === 'SI') {
        $payload['_recordatorio_actual'] = array();
        wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorio_horas', $payload);
        wa_webhook_reply($telefono, "Cuantas horas antes quieres el recordatorio?\n\nResponde un numero de 0 a 168.\nEjemplo: 1\n\nSi quieres solo minutos, responde 0.");
        wa_webhook_finish();
    }

    $recordatorios = wa_webhook_parse_recordatorios($mensaje);
    if ($recordatorios !== false) {
        $payload['notificaciones'] = $recordatorios;
        wa_webhook_save_session($db, $telefono, $usuario, 'confirmacion', $payload);
        wa_webhook_reply($telefono, wa_webhook_confirmation_message($payload));
        wa_webhook_finish();
    }

    wa_webhook_reply($telefono, 'Responde SI para agregar recordatorios o NO para omitirlos.');
    wa_webhook_finish();
}

if ($estado === 'esperando_recordatorio_horas') {
    $horas = wa_webhook_parse_int_range($mensaje, 0, 168);
    if ($horas === false) {
        wa_webhook_reply($telefono, 'Indica solo un numero de horas entre 0 y 168. Ejemplo: 1');
        wa_webhook_finish();
    }
    $payload['_recordatorio_actual'] = array('horas_antes' => $horas);
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorio_minutos', $payload);
    wa_webhook_reply($telefono, "Cuantos minutos antes?\n\nResponde un numero de 0 a 59.\nEjemplo: 30");
    wa_webhook_finish();
}

if ($estado === 'esperando_recordatorio_minutos') {
    $minutos = wa_webhook_parse_int_range($mensaje, 0, 59);
    if ($minutos === false) {
        wa_webhook_reply($telefono, 'Indica solo un numero de minutos entre 0 y 59. Ejemplo: 30');
        wa_webhook_finish();
    }
    $actual = isset($payload['_recordatorio_actual']) && is_array($payload['_recordatorio_actual']) ? $payload['_recordatorio_actual'] : array();
    $horas = isset($actual['horas_antes']) ? (int) $actual['horas_antes'] : 0;
    if (($horas * 60) + $minutos <= 0) {
        wa_webhook_reply($telefono, 'El recordatorio debe ser al menos 1 minuto antes. Indica los minutos nuevamente.');
        wa_webhook_finish();
    }
    $actual['minutos_antes'] = $minutos;
    $payload['_recordatorio_actual'] = $actual;
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorio_canal', $payload);
    wa_webhook_reply($telefono, "Por que canal deseas enviar el recordatorio?\n\n1. WhatsApp\n2. Correo\n3. Ambos\n\nResponde 1, 2 o 3.");
    wa_webhook_finish();
}

if ($estado === 'esperando_recordatorio_canal') {
    $canal = wa_webhook_parse_canal_recordatorio($mensajeCmd);
    if ($canal === false) {
        wa_webhook_reply($telefono, 'Canal no valido. Responde 1 para WhatsApp, 2 para Correo o 3 para Ambos.');
        wa_webhook_finish();
    }
    if (!isset($payload['notificaciones']) || !is_array($payload['notificaciones'])) {
        $payload['notificaciones'] = array();
    }
    $actual = isset($payload['_recordatorio_actual']) && is_array($payload['_recordatorio_actual']) ? $payload['_recordatorio_actual'] : array();
    $actual['canal'] = $canal;
    $payload['notificaciones'][] = $actual;
    unset($payload['_recordatorio_actual']);
    wa_webhook_save_session($db, $telefono, $usuario, 'esperando_otro_recordatorio', $payload);
    wa_webhook_reply($telefono, "Recordatorio agregado: " . wa_webhook_recordatorios_label(array($actual)) . ".\n\nDeseas agregar otro recordatorio?\nResponde SI o NO.");
    wa_webhook_finish();
}

if ($estado === 'esperando_otro_recordatorio') {
    if ($mensajeCmd === 'SI') {
        $payload['_recordatorio_actual'] = array();
        wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorio_horas', $payload);
        wa_webhook_reply($telefono, "Cuantas horas antes quieres el siguiente recordatorio?\n\nResponde un numero de 0 a 168.");
        wa_webhook_finish();
    }
    if ($mensajeCmd === 'NO' || $mensajeCmd === 'OMITIR') {
        wa_webhook_save_session($db, $telefono, $usuario, 'confirmacion', $payload);
        wa_webhook_reply($telefono, wa_webhook_confirmation_message($payload));
        wa_webhook_finish();
    }
    wa_webhook_reply($telefono, 'Responde SI para agregar otro recordatorio o NO para continuar.');
    wa_webhook_finish();
}

if ($estado === 'esperando_recordatorios_formato_anterior') {
    if ($mensajeCmd === 'NO' || $mensajeCmd === 'OMITIR') {
        $payload['notificaciones'] = array();
    } else {
        $recordatorios = wa_webhook_parse_recordatorios($mensaje);
        if ($recordatorios === false) {
            wa_webhook_reply($telefono, "No pude leer los recordatorios. Usa ejemplos como:\n30M WHATSAPP\n1H CORREO\n2H AMBOS\n\nO responde NO para omitir.");
            wa_webhook_finish();
        }
        $payload['notificaciones'] = $recordatorios;
    }
    wa_webhook_save_session($db, $telefono, $usuario, 'confirmacion', $payload);
    wa_webhook_reply($telefono, wa_webhook_confirmation_message($payload));
    wa_webhook_finish();
}

if ($estado === 'confirmacion') {
    if (!array_key_exists('notificaciones', $payload)) {
        wa_webhook_save_session($db, $telefono, $usuario, 'esperando_recordatorios', $payload);
        wa_webhook_reply($telefono, "Antes de confirmar, deseas agregar recordatorios?\n\nResponde SI para agregar uno o NO para continuar sin recordatorios.");
        wa_webhook_finish();
    }

    if ($mensajeCmd !== 'CONFIRMAR') {
        wa_webhook_reply($telefono, 'Responde CONFIRMAR para crear el agendamiento o CANCELAR para descartarlo.');
        wa_webhook_finish();
    }

    $created = wa_webhook_create_event($db, $usuario, $payload);
    if (!$created['success']) {
        wa_webhook_reply($telefono, isset($created['error']) ? $created['error'] : 'No se pudo crear el agendamiento.');
        wa_webhook_finish();
    }

    wa_webhook_delete_session($db, $telefono);
    wa_webhook_reply($telefono, 'Agendamiento presencial creado correctamente.' . "\n\n" . wa_webhook_event_summary($payload));
    wa_webhook_finish();
}

wa_webhook_reply($telefono, 'No pude continuar el flujo. Envia CANCELAR y luego AGENDAR para comenzar de nuevo.');
wa_webhook_finish();

function wa_webhook_finish() {
    http_response_code(200);
    echo 'OK';
    exit;
}

function wa_webhook_extract_message($data) {
    if (is_array($data) && isset($data['data']) && isset($data['data']['message'])) {
        $m = $data['data']['message'];
        if (isset($m['conversation'])) {
            return (string) $m['conversation'];
        }
        if (isset($m['extendedTextMessage']) && isset($m['extendedTextMessage']['text'])) {
            return (string) $m['extendedTextMessage']['text'];
        }
    }
    if (is_array($data) && isset($data['message'])) {
        return (string) $data['message'];
    }
    return '';
}

function wa_webhook_extract_number($data) {
    $jid = '';
    if (is_array($data) && isset($data['data']) && isset($data['data']['key']) && isset($data['data']['key']['remoteJid'])) {
        $jid = (string) $data['data']['key']['remoteJid'];
    } elseif (is_array($data) && isset($data['from'])) {
        $jid = (string) $data['from'];
    }
    $tmp = explode('@', $jid);
    return isset($tmp[0]) ? $tmp[0] : '';
}

function wa_webhook_reply($numero, $texto) {
    $numero = normalizarNumeroWhatsapp($numero);
    if ($numero === '' || trim((string) $texto) === '') {
        return;
    }
    $res = enviarWhatsappTexto($numero, $texto);
    if (!isset($res['success']) || !$res['success']) {
        error_log('webhook whatsapp reply error: ' . (isset($res['error']) ? $res['error'] : 'sin detalle'));
    }
}

function wa_webhook_ensure_session_table($db) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS whatsapp_agendamiento_sesiones (
                id INT NOT NULL AUTO_INCREMENT,
                telefono VARCHAR(32) NOT NULL,
                usuario_id INT NOT NULL,
                empresa_id INT NOT NULL,
                estado VARCHAR(50) NOT NULL,
                payload_json TEXT NULL,
                intentos INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_telefono (telefono),
                KEY idx_expires (expires_at)
            ) DEFAULT CHARSET=utf8mb4
        ");
    } catch (Exception $e) {
        error_log('webhook ensure session table: ' . $e->getMessage());
    }
}

function wa_webhook_find_user_by_phone($db, $telefono) {
    $telefono = normalizarNumeroWhatsapp($telefono);
    if ($telefono === '') {
        return false;
    }
    try {
        $stmt = $db->query("
            SELECT u.id, u.empresa_id, u.nombre, u.apellido, u.correo, u.telefono, u.perfil
            FROM usuarios u
            LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id
            WHERE ud.usuario_id IS NULL
              AND u.telefono IS NOT NULL
              AND TRIM(u.telefono) <> ''
        ");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stored = normalizarNumeroWhatsapp(isset($row['telefono']) ? $row['telefono'] : '');
            if (wa_webhook_phone_matches($telefono, $stored)) {
                return $row;
            }
        }
    } catch (Exception $e) {
        error_log('webhook find user: ' . $e->getMessage());
    }
    return false;
}

function wa_webhook_phone_matches($incoming, $stored) {
    $incoming = normalizarNumeroWhatsapp($incoming);
    $stored = normalizarNumeroWhatsapp($stored);
    if ($incoming === '' || $stored === '') {
        return false;
    }
    if ($incoming === $stored) {
        return true;
    }
    if (strlen($incoming) >= 9 && strlen($stored) >= 9) {
        return substr($incoming, -9) === substr($stored, -9);
    }
    return false;
}

function wa_webhook_get_session($db, $telefono) {
    try {
        $stmt = $db->prepare("DELETE FROM whatsapp_agendamiento_sesiones WHERE expires_at < NOW()");
        $stmt->execute();
        $stmt = $db->prepare("SELECT * FROM whatsapp_agendamiento_sesiones WHERE telefono = :tel LIMIT 1");
        $stmt->execute(array(':tel' => $telefono));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (Exception $e) {
        error_log('webhook get session: ' . $e->getMessage());
        return false;
    }
}

function wa_webhook_save_session($db, $telefono, $usuario, $estado, $payload) {
    $json = json_encode($payload);
    $expires = date('Y-m-d H:i:s', time() + (30 * 60));
    try {
        $stmt = $db->prepare("
            INSERT INTO whatsapp_agendamiento_sesiones
                (telefono, usuario_id, empresa_id, estado, payload_json, intentos, created_at, updated_at, expires_at)
            VALUES
                (:tel, :uid, :eid, :estado, :payload, 0, NOW(), NOW(), :expires)
            ON DUPLICATE KEY UPDATE
                usuario_id = VALUES(usuario_id),
                empresa_id = VALUES(empresa_id),
                estado = VALUES(estado),
                payload_json = VALUES(payload_json),
                intentos = intentos + 1,
                updated_at = NOW(),
                expires_at = VALUES(expires_at)
        ");
        $stmt->execute(array(
            ':tel' => $telefono,
            ':uid' => (int) $usuario['id'],
            ':eid' => (int) $usuario['empresa_id'],
            ':estado' => $estado,
            ':payload' => $json,
            ':expires' => $expires
        ));
    } catch (Exception $e) {
        error_log('webhook save session: ' . $e->getMessage());
    }
}

function wa_webhook_delete_session($db, $telefono) {
    try {
        $stmt = $db->prepare("DELETE FROM whatsapp_agendamiento_sesiones WHERE telefono = :tel");
        $stmt->execute(array(':tel' => $telefono));
    } catch (Exception $e) {
        error_log('webhook delete session: ' . $e->getMessage());
    }
}

function wa_webhook_session_payload($session) {
    $raw = isset($session['payload_json']) ? $session['payload_json'] : '';
    $payload = json_decode($raw, true);
    return is_array($payload) ? $payload : array();
}

function wa_webhook_clean_text($text, $max) {
    $text = trim(strip_tags((string) $text));
    $text = preg_replace('/\s+/', ' ', $text);
    if (strlen($text) > $max) {
        $text = substr($text, 0, $max);
    }
    return $text;
}

function wa_webhook_parse_date($text) {
    $text = trim((string) $text);
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $text, $m)) {
        if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m2)) {
        if (checkdate((int) $m2[2], (int) $m2[3], (int) $m2[1])) {
            return $text;
        }
    }
    return false;
}

function wa_webhook_parse_time($text) {
    $text = trim((string) $text);
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $text, $m)) {
        return false;
    }
    $h = (int) $m[1];
    $i = (int) $m[2];
    if ($h < 0 || $h > 23 || $i < 0 || $i > 59) {
        return false;
    }
    return str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
}

function wa_webhook_parse_int_range($text, $min, $max) {
    $text = trim((string) $text);
    if (!preg_match('/^\d+$/', $text)) {
        return false;
    }
    $num = (int) $text;
    if ($num < $min || $num > $max) {
        return false;
    }
    return $num;
}

function wa_webhook_parse_canal_recordatorio($text) {
    $text = strtoupper(trim((string) $text));
    if ($text === '1' || $text === 'WHATSAPP' || $text === 'WA') {
        return 'whatsapp';
    }
    if ($text === '2' || $text === 'CORREO' || $text === 'EMAIL') {
        return 'correo';
    }
    if ($text === '3' || $text === 'AMBOS') {
        return 'ambos';
    }
    return false;
}

function wa_webhook_datetime_is_future($fecha, $hora) {
    $tz = wa_webhook_timezone();
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $fecha . ' ' . $hora . ':00', $tz);
    if (!$dt) {
        return false;
    }
    $now = new DateTime('now', $tz);
    return $dt->getTimestamp() > $now->getTimestamp();
}

function wa_webhook_timezone() {
    $tzName = defined('APP_TIMEZONE') ? APP_TIMEZONE : 'America/Santiago';
    try {
        return new DateTimeZone($tzName);
    } catch (Exception $e) {
        return new DateTimeZone('America/Santiago');
    }
}

function wa_webhook_parse_invitados($text) {
    $text = trim((string) $text);
    if ($text === '') {
        return false;
    }
    $items = explode(';', $text);
    $out = array();
    foreach ($items as $item) {
        $parts = explode(',', $item);
        $nombre = isset($parts[0]) ? wa_webhook_clean_text($parts[0], 120) : '';
        $telefono = isset($parts[1]) ? normalizarNumeroWhatsapp($parts[1]) : '';
        $correo = isset($parts[2]) ? trim((string) $parts[2]) : '';
        if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if ($nombre === '' && $telefono === '' && $correo === '') {
            continue;
        }
        $out[] = array('nombre' => $nombre, 'telefono' => $telefono, 'correo' => $correo);
    }
    return count($out) > 0 ? $out : false;
}

function wa_webhook_parse_agendar_un_mensaje($text, &$error) {
    $error = '';
    $original = trim((string) $text);
    $body = trim(preg_replace('/^AGENDAR\s*/i', '', $original));
    if ($body === '') {
        $error = 'Falta el contenido del agendamiento despues de AGENDAR.';
        return false;
    }

    $payload = array(
        'descripcion' => '',
        'invitados' => array(),
        'notificaciones' => array()
    );

    if (strpos($body, ';') !== false) {
        $parts = preg_split('/\s*;\s*/', $body);
        if (count($parts) < 3) {
            $error = 'Faltan datos. Minimo debes enviar: evento; fecha; hora.';
            return false;
        }
        $payload['nombre_evento'] = wa_webhook_clean_text(isset($parts[0]) ? $parts[0] : '', 120);
        $payload['fecha'] = wa_webhook_parse_date(isset($parts[1]) ? $parts[1] : '');
        $payload['hora'] = wa_webhook_parse_time(isset($parts[2]) ? $parts[2] : '');
        $payload['descripcion'] = isset($parts[3]) ? wa_webhook_clean_text($parts[3], 500) : '';
        $rest = (count($parts) > 4) ? array_slice($parts, 4) : array();
        if (count($rest) > 0) {
            if (strtoupper(trim((string) $rest[0])) === 'OMITIR' || strtoupper(trim((string) $rest[0])) === 'NO') {
                $recordatorioDespuesOmitir = trim(implode(';', array_slice($rest, 1)));
                if ($recordatorioDespuesOmitir !== '') {
                    $notifsOmitir = wa_webhook_parse_recordatorios($recordatorioDespuesOmitir);
                    if ($notifsOmitir !== false) {
                        $payload['notificaciones'] = $notifsOmitir;
                    } else {
                        $error = 'El recordatorio esta mal escrito. Usa HH:MM, por ejemplo 00:15 o 01:00. Tambien puedes usar 01:00 CORREO o 01:00 AMBOS.';
                        return false;
                    }
                }
            } elseif (wa_webhook_parse_recordatorios(implode(';', $rest)) !== false) {
                $payload['notificaciones'] = wa_webhook_parse_recordatorios(implode(';', $rest));
            } elseif (count($rest) >= 3) {
                $invSemicolon = wa_webhook_parse_invitados(trim($rest[0]) . ', ' . trim($rest[1]) . ', ' . trim($rest[2]));
                if ($invSemicolon !== false) {
                    $payload['invitados'] = $invSemicolon;
                } else {
                    $error = 'El invitado esta mal escrito. Usa: Nombre; telefono; correo. Ejemplo: Johana; 584127006387; correo@dominio.com.';
                    return false;
                }
                $recordatoriosRestantes = trim(implode(';', array_slice($rest, 3)));
                if ($recordatoriosRestantes !== '') {
                    $notifsRestantes = wa_webhook_parse_recordatorios($recordatoriosRestantes);
                    if ($notifsRestantes !== false) {
                        $payload['notificaciones'] = $notifsRestantes;
                    } else {
                        $error = 'El recordatorio esta mal escrito. Usa HH:MM, por ejemplo 00:15 o 01:00. Tambien puedes usar 01:00 CORREO o 01:00 AMBOS.';
                        return false;
                    }
                }
            } else {
                $invComas = wa_webhook_parse_invitados($rest[0]);
                if ($invComas !== false) {
                    $payload['invitados'] = $invComas;
                    $recordatorioDespuesInvitado = trim(implode(';', array_slice($rest, 1)));
                    if ($recordatorioDespuesInvitado !== '') {
                        $notifsDespuesInvitado = wa_webhook_parse_recordatorios($recordatorioDespuesInvitado);
                        if ($notifsDespuesInvitado !== false) {
                            $payload['notificaciones'] = $notifsDespuesInvitado;
                        } else {
                            $error = 'El recordatorio esta mal escrito. Usa HH:MM, por ejemplo 00:15 o 01:00. Tambien puedes usar 01:00 CORREO o 01:00 AMBOS.';
                            return false;
                        }
                    }
                } else {
                    $error = 'Despues de la descripcion debes enviar un recordatorio, OMITIR, o el invitado como Nombre; telefono; correo.';
                    return false;
                }
            }
        }
    } elseif (strpos($body, '|') !== false) {
        $parts = explode('|', $body);
        if (count($parts) < 3) {
            $error = 'Faltan datos. Minimo debes enviar: evento; fecha; hora.';
            return false;
        }
        $payload['nombre_evento'] = wa_webhook_clean_text(isset($parts[0]) ? $parts[0] : '', 120);
        $payload['fecha'] = wa_webhook_parse_date(isset($parts[1]) ? $parts[1] : '');
        $payload['hora'] = wa_webhook_parse_time(isset($parts[2]) ? $parts[2] : '');
        $payload['descripcion'] = isset($parts[3]) ? wa_webhook_clean_text($parts[3], 500) : '';
        if (isset($parts[4]) && trim($parts[4]) !== '' && strtoupper(trim($parts[4])) !== 'OMITIR') {
            $inv = wa_webhook_parse_invitados($parts[4]);
            if ($inv !== false) {
                $payload['invitados'] = $inv;
            } else {
                $error = 'El invitado esta mal escrito. Usa: Nombre, telefono, correo. Ejemplo: Johana, 584127006387, correo@dominio.com. Si no hay invitados escribe OMITIR.';
                return false;
            }
        }
        if (isset($parts[5]) && trim($parts[5]) !== '' && strtoupper(trim($parts[5])) !== 'NO') {
            $notifs = wa_webhook_parse_recordatorios($parts[5]);
            if ($notifs !== false) {
                $payload['notificaciones'] = $notifs;
            } else {
                $error = 'El recordatorio esta mal escrito. Usa HH:MM, por ejemplo 00:15 o 01:00. Tambien puedes usar 01:00 CORREO o 01:00 AMBOS.';
                return false;
            }
        }
    } else {
        $lines = preg_split('/\r\n|\r|\n/', $body);
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || strpos($line, ':') === false) {
                continue;
            }
            $pair = explode(':', $line, 2);
            $key = wa_webhook_label_key($pair[0]);
            $value = trim($pair[1]);
            if ($key === 'evento') {
                $payload['nombre_evento'] = wa_webhook_clean_text($value, 120);
            } elseif ($key === 'fecha') {
                $payload['fecha'] = wa_webhook_parse_date($value);
            } elseif ($key === 'hora') {
                $payload['hora'] = wa_webhook_parse_time($value);
            } elseif ($key === 'descripcion') {
                $payload['descripcion'] = (strtoupper($value) === 'OMITIR') ? '' : wa_webhook_clean_text($value, 500);
            } elseif ($key === 'invitados') {
                if (strtoupper($value) !== 'OMITIR' && strtoupper($value) !== 'NO') {
                    $inv2 = wa_webhook_parse_invitados($value);
                    if ($inv2 !== false) {
                        $payload['invitados'] = $inv2;
                    } else {
                        $error = 'El invitado esta mal escrito. Usa: Nombre, telefono, correo. Ejemplo: Johana, 584127006387, correo@dominio.com. Si no hay invitados escribe OMITIR.';
                        return false;
                    }
                }
            } elseif ($key === 'recordatorio' || $key === 'recordatorios') {
                if (strtoupper($value) !== 'NO' && strtoupper($value) !== 'OMITIR') {
                    $notifs2 = wa_webhook_parse_recordatorios($value);
                    if ($notifs2 !== false) {
                        $payload['notificaciones'] = $notifs2;
                    } else {
                        $error = 'El recordatorio esta mal escrito. Usa HH:MM, por ejemplo 00:15 o 01:00. Tambien puedes usar 01:00 CORREO o 01:00 AMBOS.';
                        return false;
                    }
                }
            }
        }
    }

    if (empty($payload['nombre_evento'])) {
        $error = 'Falta el nombre del evento. Debe ir antes del primer punto y coma.';
        return false;
    }
    if (empty($payload['fecha'])) {
        $error = 'La fecha no es valida. Usa DD-MM-YYYY, por ejemplo 09-05-2026.';
        return false;
    }
    if (empty($payload['hora'])) {
        $error = 'La hora no es valida. Usa HH:MM, por ejemplo 20:00.';
        return false;
    }
    if (!wa_webhook_datetime_is_future($payload['fecha'], $payload['hora'])) {
        $error = 'La fecha y hora ya pasaron. Debes indicar una fecha y hora futura.';
        return false;
    }
    return $payload;
}

function wa_webhook_format_parse_error($error) {
    $error = trim((string) $error);
    if ($error === '') {
        $error = 'El formato no coincide con los datos esperados.';
    }
    return "No se creo el agendamiento porque: " . $error . "\n\nFormato:\n" . wa_webhook_full_agendar_template();
}

function wa_webhook_label_key($label) {
    $label = strtolower(trim((string) $label));
    $label = str_replace(array('á','é','í','ó','ú'), array('a','e','i','o','u'), $label);
    $label = preg_replace('/[^a-z]/', '', $label);
    if ($label === 'nombre' || $label === 'evento' || $label === 'titulo') {
        return 'evento';
    }
    if ($label === 'fecha') {
        return 'fecha';
    }
    if ($label === 'hora') {
        return 'hora';
    }
    if ($label === 'descripcion' || $label === 'detalle') {
        return 'descripcion';
    }
    if ($label === 'invitado' || $label === 'invitados') {
        return 'invitados';
    }
    if ($label === 'recordatorio') {
        return 'recordatorio';
    }
    if ($label === 'recordatorios' || $label === 'notificacion' || $label === 'notificaciones') {
        return 'recordatorios';
    }
    return $label;
}

function wa_webhook_parse_recordatorios($text) {
    $text = trim((string) $text);
    if ($text === '') {
        return false;
    }
    $items = explode(';', $text);
    $out = array();
    $seen = array();
    foreach ($items as $item) {
        $item = strtoupper(trim((string) $item));
        if ($item === '') {
            continue;
        }
        $horas = 0;
        $minutos = 0;
        if (preg_match('/^(\d{1,3}):(\d{2})(\s+(WHATSAPP|CORREO|AMBOS))?$/', $item, $hm)) {
            $horas = (int) $hm[1];
            $minutos = (int) $hm[2];
            $canal = (isset($hm[4]) && trim($hm[4]) !== '') ? strtolower($hm[4]) : 'whatsapp';
            if ($horas > 168 || $minutos > 59 || (($horas * 60) + $minutos <= 0)) {
                return false;
            }
        } else {
            if (!preg_match('/^(\d+)\s*(M|MIN|MINUTO|MINUTOS|H|HR|HORA|HORAS)\s+(WHATSAPP|CORREO|AMBOS)$/', $item, $m)) {
                return false;
            }
            $num = (int) $m[1];
            $unit = $m[2];
            $canal = strtolower($m[3]);
            if ($num <= 0) {
                return false;
            }
            if ($unit === 'H' || $unit === 'HR' || $unit === 'HORA' || $unit === 'HORAS') {
                if ($num > 168) {
                    return false;
                }
                $horas = $num;
            } else {
                if ($num > 59) {
                    return false;
                }
                $minutos = $num;
            }
        }
        $fp = $horas . '|' . $minutos . '|' . $canal;
        if (isset($seen[$fp])) {
            continue;
        }
        $seen[$fp] = true;
        $out[] = array('horas_antes' => $horas, 'minutos_antes' => $minutos, 'canal' => $canal);
    }
    return count($out) > 0 ? $out : false;
}

function wa_webhook_has_exact_overlap($db, $empresaId, $userId, $fecha, $hora) {
    try {
        $stmt = $db->prepare("
            SELECT id
            FROM eventos
            WHERE empresa_id = :eid
              AND usuario_id = :uid
              AND fecha = :fecha
              AND TIME_FORMAT(hora, '%H:%i') = :hora
              AND estado = 'activo'
            LIMIT 1
        ");
        $stmt->execute(array(':eid' => $empresaId, ':uid' => $userId, ':fecha' => $fecha, ':hora' => $hora));
        return $stmt->fetch() ? true : false;
    } catch (Exception $e) {
        error_log('webhook overlap: ' . $e->getMessage());
        return false;
    }
}

function wa_webhook_create_event($db, $usuario, $payload) {
    $empresaId = (int) $usuario['empresa_id'];
    $userId = (int) $usuario['id'];

    if (!isset($payload['nombre_evento']) || !isset($payload['fecha']) || !isset($payload['hora'])) {
        return array('success' => false, 'error' => 'Faltan datos para crear el agendamiento.');
    }

    $canCreate = canCreateEvent($db, $empresaId);
    if (!isset($canCreate['allowed']) || !$canCreate['allowed']) {
        return array('success' => false, 'error' => isset($canCreate['reason']) ? $canCreate['reason'] : 'No puedes crear agendamientos.');
    }

    $invitados = isset($payload['invitados']) && is_array($payload['invitados']) ? $payload['invitados'] : array();
    $notificaciones = isset($payload['notificaciones']) && is_array($payload['notificaciones']) ? $payload['notificaciones'] : array();
    $legacy = wa_webhook_first_legacy_inv($invitados);
    $clienteCorreo = wa_webhook_cliente_correo($invitados);
    $legacyNotif = count($notificaciones) > 0 ? $notificaciones[0] : array('horas_antes' => 0, 'minutos_antes' => 0, 'canal' => 'ninguno');

    $tx = false;
    try {
        $db->beginTransaction();
        $tx = true;

        $stmt = $db->prepare("
            INSERT INTO eventos (empresa_id, usuario_id, nombre_evento, fecha, hora, descripcion,
                                 meeting_type, meeting_id, meeting_link, cliente_correo,
                                 invitado_nombre, invitado_telefono, invitado_correo,
                                 notif_horas, notif_minutos, notif_repetir, notif_canal, created_at)
            VALUES (:empresa_id, :usuario_id, :nombre, :fecha, :hora, :desc,
                    'presencial', NULL, NULL, :c_correo,
                    :i_nombre, :i_telefono, :i_correo,
                    :notif_h, :notif_m, 0, :notif_canal, NOW())
        ");
        $stmt->execute(array(
            ':empresa_id' => $empresaId,
            ':usuario_id' => $userId,
            ':nombre' => $payload['nombre_evento'],
            ':fecha' => $payload['fecha'],
            ':hora' => $payload['hora'],
            ':desc' => isset($payload['descripcion']) ? $payload['descripcion'] : '',
            ':c_correo' => $clienteCorreo,
            ':i_nombre' => $legacy[0],
            ':i_telefono' => $legacy[1],
            ':i_correo' => $legacy[2],
            ':notif_h' => isset($legacyNotif['horas_antes']) ? (int) $legacyNotif['horas_antes'] : 0,
            ':notif_m' => isset($legacyNotif['minutos_antes']) ? (int) $legacyNotif['minutos_antes'] : 0,
            ':notif_canal' => isset($legacyNotif['canal']) ? $legacyNotif['canal'] : 'ninguno'
        ));

        $eventId = (int) $db->lastInsertId();
        wa_webhook_replace_invitados($db, $eventId, $invitados);
        wa_webhook_replace_evento_notificaciones($db, $eventId, $notificaciones);
        wa_webhook_create_configured_reminders($db, $eventId, $empresaId, $payload['fecha'], $payload['hora'], $notificaciones);
        wa_webhook_create_auto_reminders($db, $eventId, $empresaId, $payload['fecha'], $payload['hora']);

        $db->commit();
        $tx = false;

        wa_webhook_send_instant_email($db, $eventId);
        wa_webhook_send_instant_whatsapp($db, $eventId);

        return array('success' => true, 'event_id' => $eventId);
    } catch (Exception $e) {
        if ($tx) {
            $db->rollBack();
        }
        error_log('webhook create event: ' . $e->getMessage());
        return array('success' => false, 'error' => 'No se pudo crear el agendamiento. Intenta nuevamente.');
    }
}

function wa_webhook_first_legacy_inv($invitados) {
    if (!is_array($invitados) || count($invitados) === 0) {
        return array('', '', '');
    }
    $f = $invitados[0];
    return array(
        isset($f['nombre']) ? $f['nombre'] : '',
        isset($f['telefono']) ? $f['telefono'] : '',
        isset($f['correo']) ? $f['correo'] : ''
    );
}

function wa_webhook_cliente_correo($invitados) {
    $emails = array();
    if (!is_array($invitados)) {
        return '';
    }
    foreach ($invitados as $row) {
        $correo = isset($row['correo']) ? trim((string) $row['correo']) : '';
        if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL) && !in_array($correo, $emails, true)) {
            $emails[] = $correo;
        }
    }
    return implode(', ', $emails);
}

function wa_webhook_replace_invitados($db, $eventId, $invitados) {
    if (!wa_webhook_table_exists($db, 'evento_invitados') || !is_array($invitados) || count($invitados) === 0) {
        return;
    }
    try {
        $ins = $db->prepare("
            INSERT INTO evento_invitados (evento_id, nombre, telefono, correo, created_at)
            VALUES (:eid, :nom, :tel, :cor, NOW())
        ");
        foreach ($invitados as $row) {
            $ins->execute(array(
                ':eid' => $eventId,
                ':nom' => isset($row['nombre']) ? $row['nombre'] : '',
                ':tel' => isset($row['telefono']) ? $row['telefono'] : '',
                ':cor' => isset($row['correo']) ? $row['correo'] : ''
            ));
        }
    } catch (Exception $e) {
        error_log('webhook invitados: ' . $e->getMessage());
    }
}

function wa_webhook_replace_evento_notificaciones($db, $eventId, $notificaciones) {
    if (!wa_webhook_table_exists($db, 'evento_notificaciones') || !is_array($notificaciones) || count($notificaciones) === 0) {
        return;
    }
    try {
        $ins = $db->prepare("
            INSERT INTO evento_notificaciones (evento_id, horas_antes, minutos_antes, canal, created_at)
            VALUES (:eid, :h, :m, :c, NOW())
        ");
        foreach ($notificaciones as $row) {
            $ins->execute(array(
                ':eid' => $eventId,
                ':h' => isset($row['horas_antes']) ? (int) $row['horas_antes'] : 0,
                ':m' => isset($row['minutos_antes']) ? (int) $row['minutos_antes'] : 0,
                ':c' => isset($row['canal']) ? $row['canal'] : 'ambos'
            ));
        }
    } catch (Exception $e) {
        error_log('webhook evento_notificaciones: ' . $e->getMessage());
    }
}

function wa_webhook_create_configured_reminders($db, $eventId, $empresaId, $fecha, $hora, $notificaciones) {
    if (!is_array($notificaciones) || count($notificaciones) === 0) {
        return;
    }
    foreach ($notificaciones as $n) {
        $horas = isset($n['horas_antes']) ? (int) $n['horas_antes'] : 0;
        $minutos = isset($n['minutos_antes']) ? (int) $n['minutos_antes'] : 0;
        $canal = isset($n['canal']) ? $n['canal'] : 'ambos';
        if (($horas * 60) + $minutos <= 0 || !in_array($canal, array('whatsapp', 'correo', 'ambos'), true)) {
            continue;
        }
        $fechaEnvio = computeReminderFechaEnvio($fecha, $hora, $horas, $minutos);
        if ($fechaEnvio === false) {
            continue;
        }
        $tipos = array();
        if ($canal === 'correo' || $canal === 'ambos') {
            $tipos[] = 'email';
        }
        if ($canal === 'whatsapp' || $canal === 'ambos') {
            $tipos[] = 'whatsapp';
        }
        foreach ($tipos as $tipo) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, created_at)
                    VALUES (:eid, :emp, :fecha_envio, :tipo, 'pendiente', 0, NOW())
                ");
                $stmt->execute(array(':eid' => $eventId, ':emp' => $empresaId, ':fecha_envio' => $fechaEnvio, ':tipo' => $tipo));
            } catch (Exception $e) {
                error_log('webhook configured reminder: ' . $e->getMessage());
            }
        }
    }
}

function wa_webhook_create_auto_reminders($db, $eventId, $empresaId, $fecha, $hora) {
    $fechaEnvio = computeReminderFechaEnvio($fecha, $hora, 0, 2);
    if ($fechaEnvio === false) {
        return;
    }
    $hasAuto = wa_webhook_column_exists($db, 'notificaciones', 'is_automatic');
    $tipos = array('email', 'whatsapp');
    foreach ($tipos as $tipo) {
        try {
            if ($hasAuto) {
                $stmt = $db->prepare("
                    INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, is_automatic, created_at)
                    VALUES (:eid, :emp, :fecha_envio, :tipo, 'pendiente', 0, 1, NOW())
                ");
            } else {
                $stmt = $db->prepare("
                    INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, created_at)
                    VALUES (:eid, :emp, :fecha_envio, :tipo, 'pendiente', 0, NOW())
                ");
            }
            $stmt->execute(array(':eid' => $eventId, ':emp' => $empresaId, ':fecha_envio' => $fechaEnvio, ':tipo' => $tipo));
        } catch (Exception $e) {
            error_log('webhook auto reminder: ' . $e->getMessage());
        }
    }
}

function wa_webhook_load_event_for_notifications($db, $eventId) {
    try {
        $stmt = $db->prepare("
            SELECT e.*,
                   u.correo AS creador_correo,
                   u.telefono AS creador_telefono,
                   u.nombre AS creador_nombre,
                   u.apellido AS creador_apellido,
                   u.nombre_usuario AS creador_usuario,
                   emp.nombre_empresa
            FROM eventos e
            JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON e.empresa_id = emp.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $stmt->execute(array(':id' => $eventId));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : false;
    } catch (Exception $e) {
        error_log('webhook load event notification: ' . $e->getMessage());
        return false;
    }
}

function wa_webhook_send_instant_email($db, $eventId) {
    $event = wa_webhook_load_event_for_notifications($db, $eventId);
    if (!$event) {
        return array('success' => false, 'error' => 'Evento no encontrado.');
    }
    $recipients = array();
    $creator = isset($event['creador_correo']) ? trim((string) $event['creador_correo']) : '';
    if ($creator !== '' && filter_var($creator, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = $creator;
    }
    $clientEmails = wa_webhook_parse_email_list(isset($event['cliente_correo']) ? $event['cliente_correo'] : '');
    foreach ($clientEmails as $email) {
        if (!in_array($email, $recipients, true)) {
            $recipients[] = $email;
        }
    }
    if (count($recipients) === 0) {
        return array('success' => false, 'error' => 'Sin correos validos.');
    }

    $to = $recipients[0];
    $cc = array();
    for ($i = 1; $i < count($recipients); $i++) {
        $cc[] = $recipients[$i];
    }

    $subject = 'Agendamiento registrado: ' . (isset($event['nombre_evento']) ? $event['nombre_evento'] : '');
    $body = wa_webhook_build_email_body($event);
    return wa_webhook_send_email($to, $subject, $body, $cc);
}

function wa_webhook_send_instant_whatsapp($db, $eventId) {
    $event = wa_webhook_load_event_for_notifications($db, $eventId);
    if (!$event) {
        return array('success' => false, 'error' => 'Evento no encontrado.');
    }

    $destinos = array();
    $nombres = array();
    $creadorTel = normalizarNumeroWhatsapp(isset($event['creador_telefono']) ? $event['creador_telefono'] : '');
    if ($creadorTel !== '') {
        $destinos[] = $creadorTel;
        $nombres[$creadorTel] = trim((string) (isset($event['creador_nombre']) ? $event['creador_nombre'] : '') . ' ' . (isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
    }

    $rows = wa_webhook_get_event_invitados($db, $eventId);
    if (count($rows) === 0) {
        $rows[] = array(
            'nombre' => isset($event['invitado_nombre']) ? $event['invitado_nombre'] : '',
            'telefono' => isset($event['invitado_telefono']) ? $event['invitado_telefono'] : ''
        );
    }
    foreach ($rows as $row) {
        $tel = normalizarNumeroWhatsapp(isset($row['telefono']) ? $row['telefono'] : '');
        if ($tel !== '' && !in_array($tel, $destinos, true)) {
            $destinos[] = $tel;
            $nombres[$tel] = isset($row['nombre']) ? trim((string) $row['nombre']) : '';
        }
    }

    $ok = 0;
    foreach ($destinos as $numero) {
        $nombre = isset($nombres[$numero]) ? $nombres[$numero] : '';
        $mensaje = buildWhatsAppInviteMessage($event, $nombre, 'registrado');
        $res = enviarWhatsappTexto($numero, $mensaje);
        if (isset($res['success']) && $res['success']) {
            $ok++;
            if (function_exists('incrementWhatsAppCounter')) {
                incrementWhatsAppCounter($db, (int) $event['empresa_id'], (int) $event['usuario_id']);
            }
        }
    }

    return array('success' => $ok > 0, 'error' => $ok > 0 ? '' : 'No se pudo enviar WhatsApp.');
}

function wa_webhook_get_event_invitados($db, $eventId) {
    $rows = array();
    if (!wa_webhook_table_exists($db, 'evento_invitados')) {
        return $rows;
    }
    try {
        $stmt = $db->prepare("SELECT nombre, telefono, correo FROM evento_invitados WHERE evento_id = :id ORDER BY id ASC");
        $stmt->execute(array(':id' => $eventId));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }
    } catch (Exception $e) {
        error_log('webhook get invitados: ' . $e->getMessage());
    }
    return $rows;
}

function wa_webhook_parse_email_list($raw) {
    $out = array();
    $parts = explode(',', (string) $raw);
    foreach ($parts as $p) {
        $email = trim($p);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !in_array($email, $out, true)) {
            $out[] = $email;
        }
    }
    return $out;
}

function wa_webhook_build_email_body($event) {
    $empresa = htmlspecialchars(isset($event['nombre_empresa']) ? $event['nombre_empresa'] : '');
    $nombre = htmlspecialchars(isset($event['nombre_evento']) ? $event['nombre_evento'] : '');
    $fecha = isset($event['fecha']) ? date('d/m/Y', strtotime($event['fecha'])) : '';
    $hora = htmlspecialchars(isset($event['hora']) ? $event['hora'] : '');
    $desc = htmlspecialchars(isset($event['descripcion']) ? $event['descripcion'] : '');
    $creador = trim((string) (isset($event['creador_nombre']) ? $event['creador_nombre'] : '') . ' ' . (isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
    if ($creador === '') {
        $creador = isset($event['creador_usuario']) ? $event['creador_usuario'] : 'Usuario del sistema';
    }
    $creador = htmlspecialchars($creador);
    $sistema = defined('SITE_NAME') ? SITE_NAME : 'AgendlyApp';

    return "<!DOCTYPE html><html><head><meta charset='UTF-8'></head><body style='font-family: Arial, sans-serif; background:#f4f6fb; padding:24px;'>" .
        "<div style='max-width:560px;margin:0 auto;background:#fff;border-radius:12px;padding:24px;'>" .
        "<h2 style='margin:0 0 8px;color:#334155;'>Agendamiento registrado</h2>" .
        "<p style='margin:0 0 18px;color:#64748b;'>" . $empresa . "</p>" .
        "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:16px;'>" .
        "<p><strong>Responsable:</strong> " . $creador . "</p>" .
        "<p><strong>Evento:</strong> " . $nombre . "</p>" .
        "<p><strong>Fecha:</strong> " . $fecha . "</p>" .
        "<p><strong>Hora:</strong> " . $hora . "</p>" .
        ($desc !== '' ? "<p><strong>Descripcion:</strong> " . $desc . "</p>" : "") .
        "<p><strong>Tipo:</strong> Presencial</p>" .
        "</div>" .
        "<p style='color:#64748b;font-size:13px;'>Este correo fue enviado desde <strong>" . htmlspecialchars($sistema) . "</strong>.</p>" .
        "</div></body></html>";
}

function wa_webhook_send_email($to, $subject, $body, $cc) {
    if (!is_array($cc)) {
        $cc = array();
    }
    $legacy = wa_webhook_send_email_legacy($to, $subject, $body, $cc);
    if ($legacy['success']) {
        return $legacy;
    }

    $fromName = defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'AgendlyApp';
    $fromEmail = '';
    if (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') {
        $fromEmail = trim((string) SMTP_FROM);
    } elseif (defined('SMTP_USER') && trim((string) SMTP_USER) !== '') {
        $fromEmail = trim((string) SMTP_USER);
    } else {
        $fromEmail = 'agendamiento@bddcomando.net';
    }

    $headers = "From: " . $fromName . " <" . $fromEmail . ">\r\n";
    if (count($cc) > 0) {
        $headers .= "Cc: " . implode(',', $cc) . "\r\n";
    }
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $ok = @mail($to, wa_webhook_normalize_email_subject($subject), $body, $headers);
    return array('success' => $ok ? true : false, 'error' => $ok ? '' : 'mail() devolvio false.');
}

function wa_webhook_send_email_legacy($to, $subject, $body, $cc) {
    $correoDir = __DIR__ . '/librerias/correo';
    $classPhpMailer = $correoDir . '/class.phpmailer.php';
    $classSmtp = $correoDir . '/class.smtp.php';
    $functionsMail = $correoDir . '/fns_mail.php';
    if (!file_exists($classPhpMailer) || !file_exists($classSmtp) || !file_exists($functionsMail)) {
        return array('success' => false, 'error' => 'Mailer legacy no encontrado.');
    }
    ob_start();
    require_once $classSmtp;
    require_once $classPhpMailer;
    require_once $functionsMail;
    if (!function_exists('enviar_mail')) {
        ob_end_clean();
        return array('success' => false, 'error' => 'Funcion enviar_mail no disponible.');
    }
    $dest = array();
    $dest['Principal'] = $to;
    $idx = 1;
    foreach ($cc as $ccEmail) {
        $dest['Copia ' . $idx] = $ccEmail;
        $idx++;
    }
    $fromEmail = (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') ? trim((string) SMTP_FROM) : 'agendamiento@bddcomando.net';
    $de = array();
    $de[defined('SITE_NAME') ? SITE_NAME : 'Sistema'] = $fromEmail;
    $ok = enviar_mail($de, $dest, wa_webhook_normalize_email_subject($subject), $body);
    ob_end_clean();
    return array('success' => $ok ? true : false, 'error' => $ok ? '' : 'Fallo envio legacy.');
}

function wa_webhook_normalize_email_subject($subject) {
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader((string) $subject, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode((string) $subject) . '?=';
}

function wa_webhook_table_exists($db, $table) {
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
    if ($table === '') {
        return false;
    }
    try {
        $stmt = $db->query("SHOW TABLES LIKE " . $db->quote($table));
        return ($stmt && $stmt->fetch()) ? true : false;
    } catch (Exception $e) {
        return false;
    }
}

function wa_webhook_column_exists($db, $table, $column) {
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
    if ($table === '' || $column === '') {
        return false;
    }
    try {
        $stmt = $db->query("SHOW COLUMNS FROM " . $table . " LIKE " . $db->quote($column));
        return ($stmt && $stmt->fetch()) ? true : false;
    } catch (Exception $e) {
        return false;
    }
}

function wa_webhook_user_name($usuario) {
    $name = trim((string) (isset($usuario['nombre']) ? $usuario['nombre'] : ''));
    return $name !== '' ? $name : 'usuario';
}

function wa_webhook_help_message() {
    return "Puedes crear un agendamiento presencial con una linea, separando datos con ;\n\n" .
        wa_webhook_full_agendar_template() . "\n\n" .
        "Orden: evento; fecha; hora; descripcion; invitado; telefono; correo; recordatorio\n" .
        "Si no hay invitados usa OMITIR. Si no pones canal, el recordatorio sale por WhatsApp.\n" .
        "Varios recordatorios al final: 01:30; 01:00 CORREO\n\n" .
        "Comandos: AGENDAR, ESTADO, CANCELAR, AYUDA.";
}

function wa_webhook_full_agendar_template() {
    return "AGENDAR Reunion con cliente; 09-05-2026; 18:00; Seguimiento; Maria; 56911111111; maria@correo.com; 01:00";
}

function wa_webhook_status_message($session) {
    $estado = isset($session['estado']) ? $session['estado'] : '';
    return 'Tienes un agendamiento en curso. Estado actual: ' . $estado . ".\nEnvia CANCELAR para descartarlo o continua respondiendo el dato solicitado.";
}

function wa_webhook_confirmation_message($payload) {
    return "Confirma el agendamiento presencial:\n\n" .
        wa_webhook_event_summary($payload) .
        "\n\nResponde CONFIRMAR para crearlo o CANCELAR para descartarlo.";
}

function wa_webhook_event_summary($payload) {
    $fecha = isset($payload['fecha']) ? wa_webhook_format_date($payload['fecha']) : '';
    $hora = isset($payload['hora']) ? $payload['hora'] : '';
    $nombre = isset($payload['nombre_evento']) ? $payload['nombre_evento'] : '';
    $desc = isset($payload['descripcion']) && $payload['descripcion'] !== '' ? $payload['descripcion'] : 'Sin descripcion';
    $inv = isset($payload['invitados']) && is_array($payload['invitados']) ? count($payload['invitados']) : 0;
    $notifs = isset($payload['notificaciones']) && is_array($payload['notificaciones']) ? wa_webhook_recordatorios_label($payload['notificaciones']) : 'Sin recordatorios configurados';
    return "Evento: " . $nombre . "\n" .
        "Fecha: " . $fecha . "\n" .
        "Hora: " . $hora . "\n" .
        "Tipo: Presencial\n" .
        "Descripcion: " . $desc . "\n" .
        "Invitados: " . $inv . "\n" .
        "Recordatorios: " . $notifs;
}

function wa_webhook_recordatorios_label($notificaciones) {
    if (!is_array($notificaciones) || count($notificaciones) === 0) {
        return 'Sin recordatorios configurados';
    }
    $parts = array();
    foreach ($notificaciones as $n) {
        $h = isset($n['horas_antes']) ? (int) $n['horas_antes'] : 0;
        $m = isset($n['minutos_antes']) ? (int) $n['minutos_antes'] : 0;
        $canal = isset($n['canal']) ? strtoupper((string) $n['canal']) : 'AMBOS';
        $tiempo = $h > 0 ? ($h . 'H') : ($m . 'M');
        $parts[] = $tiempo . ' ' . $canal;
    }
    return implode(', ', $parts);
}

function wa_webhook_format_date($ymd) {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $ymd, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    return (string) $ymd;
}