<?php
/**
 * Enviar formulario de contacto por email
 * Compatible con PHP 5.6
 */

// Desactivar reporte de errores para evitar que advertencias rompan el JSON
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('success' => false, 'message' => 'Método no permitido.'));
    exit;
}

$nombre        = isset($_POST['nombre'])          ? trim(strip_tags($_POST['nombre']))          : '';
$prefix        = isset($_POST['codigo_pais'])     ? trim(strip_tags($_POST['codigo_pais']))     : '';
$telefono      = isset($_POST['telefono'])        ? trim(strip_tags($_POST['telefono']))        : '';
$correo_rem    = isset($_POST['correo_remitente']) ? trim(strip_tags($_POST['correo_remitente'])) : '';
$asunto        = isset($_POST['asunto'])           ? trim(strip_tags($_POST['asunto']))          : '';
$descripcion   = isset($_POST['descripcion'])      ? trim(strip_tags($_POST['descripcion']))     : '';
$correo_dest   = 'soporte@bddcomando.net';

// Combinar teléfono y prefijo
$telefono_completo = ($prefix !== '' ? $prefix . ' ' : '') . $telefono;

// Validaciones
if ($nombre === '' || $correo_rem === '' || $asunto === '') {
    echo json_encode(array('success' => false, 'message' => 'Todos los campos marcados como obligatorios son necesarios.'));
    exit;
}

if (!filter_var($correo_rem, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(array('success' => false, 'message' => 'El correo electrónico no es válido.'));
    exit;
}

// Construir cuerpo del correo en HTML
$body = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:20px;background-color:#f8fafc;">';
$body .= '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.1);border:1px solid #e2e8f0;">';
$body .= '<div style="background:#0f172a;color:#ffffff;padding:30px;text-align:center;">';
$body .= '<h2 style="margin:0;color:#6366f1;">AgendlyApp</h2>';
$body .= '<p style="margin:10px 0 0;font-size:16px;">Nueva consulta de Plan</p>';
$body .= '</div>';
$body .= '<div style="padding:30px;color:#334155;">';
$body .= '<p style="margin-bottom:10px;"><strong style="color:#6366f1;">Nombre:</strong> ' . htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') . '</p>';
if ($telefono !== '') {
    $body .= '<p style="margin-bottom:10px;"><strong style="color:#6366f1;">Teléfono:</strong> ' . htmlspecialchars($telefono_completo, ENT_QUOTES, 'UTF-8') . '</p>';
}

$body .= '<p style="margin-bottom:20px;"><strong style="color:#6366f1;">Correo:</strong> ' . htmlspecialchars($correo_rem, ENT_QUOTES, 'UTF-8') . '</p>';
$body .= '<p style="margin-bottom:10px;"><strong style="color:#6366f1;">Asunto:</strong> ' . htmlspecialchars($asunto, ENT_QUOTES, 'UTF-8') . '</p>';
$body .= '<div style="background:#f1f5f9;padding:20px;border-radius:8px;border-left:4px solid #6366f1;margin:20px 0;">';
$body .= '<p style="margin:0;line-height:1.6;">' . nl2br(htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8')) . '</p>';
$body .= '</div>';

$body .= '</div>';
$body .= '<div style="background:#f8fafc;padding:20px;text-align:center;border-top:1px solid #e2e8f0;">';
$body .= '<p style="margin:0;font-size:12px;color:#94a3b8;">Mensaje enviado desde el formulario de planes de AgendlyApp</p>';
$body .= '</div>';
$body .= '</div></body></html>';

// Headers del correo
$headers  = 'MIME-Version: 1.0' . "\r\n";
$headers .= 'Content-type: text/html; charset=UTF-8' . "\r\n";
$headers .= 'From: AgendlyApp Support <noreply@bddcomando.net>' . "\r\n";
$headers .= 'Reply-To: ' . $correo_rem . "\r\n";
$headers .= 'X-Mailer: PHP/' . phpversion();

// Asunto del correo
$email_subject = '[AgendlyApp Plan] ' . $asunto;

// Intentar enviar
$enviado = @mail($correo_dest, $email_subject, $body, $headers);

if ($enviado) {
    echo json_encode(array('success' => true, 'message' => '¡Consulta enviada con éxito! Un asesor te contactará pronto.'));
} else {
    // Si falla mail(), enviamos success false pero con JSON válido
    echo json_encode(array('success' => false, 'message' => 'No se pudo enviar el correo. Por favor intenta más tarde o escribe a soporte@bddcomando.net'));
}

