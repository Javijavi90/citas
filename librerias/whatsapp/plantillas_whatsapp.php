<?php
/**
 * Plantillas de texto para WhatsApp (inmediatas y recordatorios).
 * Si nombre_empresa coincide con nombre + apellido del creador, se trata como
 * cuenta personal: no se usa redacción tipo "en [empresa]".
 */

if (!function_exists('whatsapp_plantilla_normalizar')) {
    function whatsapp_plantilla_normalizar($s) {
        $s = trim(preg_replace('/\s+/', ' ', (string) $s));
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($s, 'UTF-8');
        }
        return strtolower($s);
    }
}

/**
 * True cuando el nombre de empresa no aporta identidad distinta al usuario (registro personal).
 */
function whatsapp_cuenta_es_personal_misma_que_empresa($nombreEmpresa, $creadorNombre, $creadorApellido) {
    $emp = whatsapp_plantilla_normalizar($nombreEmpresa);
    $creador = trim((string) $creadorNombre . ' ' . (string) $creadorApellido);
    $nom = whatsapp_plantilla_normalizar($creador);
    if ($nom === '') {
        return false;
    }
    return $emp === $nom;
}

function whatsapp_plantilla_nombre_creador($event) {
    $n = trim((string) (isset($event['creador_nombre']) ? $event['creador_nombre'] : '') . ' ' .
        (string) (isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
    return $n !== '' ? $n : 'el organizador';
}

/**
 * Línea corta de contexto (empresa o persona), sin "agendamiento en X" duplicado.
 */
function whatsapp_plantilla_contexto_instantaneo($event, $tipo) {
    $emp = isset($event['nombre_empresa']) ? trim((string) $event['nombre_empresa']) : '';
    if ($emp === '') {
        $emp = 'Empresa';
    }
    $creador = whatsapp_plantilla_nombre_creador($event);
    $personal = whatsapp_cuenta_es_personal_misma_que_empresa(
        $emp,
        isset($event['creador_nombre']) ? $event['creador_nombre'] : '',
        isset($event['creador_apellido']) ? $event['creador_apellido'] : ''
    );

    if ($personal) {
        if ($tipo === 'cancelado') {
            return 'Cita a nombre de *' . $creador . '*.';
        }
        return 'Cita a cargo de *' . $creador . '*.';
    }

    if ($tipo === 'cancelado') {
        return 'Cita vinculada a *' . $emp . '*.';
    }
    return 'Cita vinculada a *' . $emp . '*.';
}

function whatsapp_plantilla_saludo($destinatarioNombre) {
    $n = trim((string) $destinatarioNombre);
    if ($n !== '') {
        return 'Estimado/a *' . $n . '*,';
    }
    return 'Estimado/a usuario/a,';
}

function whatsapp_plantilla_resumen_cambios_actualizacion($event) {
    $changes = isset($event['_wa_update_changes']) && is_array($event['_wa_update_changes'])
        ? $event['_wa_update_changes']
        : array();
    if (count($changes) === 0) {
        return '';
    }
    $partes = array();
    foreach ($changes as $ch) {
        if (!is_array($ch)) {
            continue;
        }
        $campo = isset($ch['campo']) ? trim((string)$ch['campo']) : '';
        $antes = isset($ch['antes']) ? trim((string)$ch['antes']) : '';
        $despues = isset($ch['despues']) ? trim((string)$ch['despues']) : '';
        if ($campo === '' || ($antes === '' && $despues === '')) {
            continue;
        }
        if ($antes !== '' && $despues !== '') {
            $partes[] = $campo . ': de "' . $antes . '" a "' . $despues . '"';
        } elseif ($despues !== '') {
            $partes[] = $campo . ': ahora "' . $despues . '"';
        } else {
            $partes[] = $campo . ': antes "' . $antes . '"';
        }
    }
    return implode("\n", $partes);
}

function whatsapp_plantilla_descripcion_linea($event) {
    $desc = isset($event['descripcion']) ? trim((string)$event['descripcion']) : '';
    if ($desc === '') {
        return '';
    }
    $desc = preg_replace('/\s+/', ' ', $desc);
    return '*Descripción:* ' . $desc;
}

function whatsapp_plantilla_cambio_incluye_descripcion($event) {
    $changes = isset($event['_wa_update_changes']) && is_array($event['_wa_update_changes'])
        ? $event['_wa_update_changes']
        : array();
    foreach ($changes as $ch) {
        if (!is_array($ch)) {
            continue;
        }
        $campo = isset($ch['campo']) ? trim((string)$ch['campo']) : '';
        if ($campo === 'Descripción' || $campo === 'Descripcion') {
            return true;
        }
    }
    return false;
}

/**
 * Nuevo, actualizado o cancelado (misma firma que el antiguo buildWhatsAppInviteMessage).
 */
function buildWhatsAppInviteMessage($event, $destinatarioNombre, $tipo) {
    $titulo = isset($event['nombre_evento']) ? $event['nombre_evento'] : 'Evento';
    $fecha = isset($event['fecha']) ? date('d/m/Y', strtotime($event['fecha'])) : '';
    $hora = isset($event['hora']) ? $event['hora'] : '';
    $creador = whatsapp_plantilla_nombre_creador($event);
    $personal = whatsapp_cuenta_es_personal_misma_que_empresa(
        isset($event['nombre_empresa']) ? $event['nombre_empresa'] : '',
        isset($event['creador_nombre']) ? $event['creador_nombre'] : '',
        isset($event['creador_apellido']) ? $event['creador_apellido'] : ''
    );

    $lineas = array();
    $lineas[] = whatsapp_plantilla_saludo($destinatarioNombre);
    $lineas[] = '';

    if ($tipo === 'actualizado') {
        if ($personal) {
            $lineas[] = 'Le informamos *actualización* de la siguiente cita:';
        } else {
            $lineas[] = 'Le informamos *actualización* de la siguiente cita ' .
                '(*' . (isset($event['nombre_empresa']) ? trim((string) $event['nombre_empresa']) : 'Empresa') . '*):';
        }
    } elseif ($tipo === 'cancelado') {
        $lineas[] = 'Le informamos la *cancelación* del siguiente agendamiento:';
    } else {
        // 'registrado' u otros: alta de cita
        $lineas[] = 'Le confirmamos un *nuevo agendamiento*:';
    }

    $lineas[] = '';
    if ($tipo !== 'actualizado' || $personal) {
        $lineas[] = whatsapp_plantilla_contexto_instantaneo($event, $tipo);
        $lineas[] = '';
    }

    $lineas[] = '━━━━━━━━━━━━━━━━';
    $resumenCambios = ($tipo === 'actualizado') ? whatsapp_plantilla_resumen_cambios_actualizacion($event) : '';
    if ($tipo === 'actualizado') {
        $lineas[] = '*Evento:* ' . $titulo;
        if ($resumenCambios !== '') {
            $lineas[] = $resumenCambios;
        }
        if (whatsapp_plantilla_cambio_incluye_descripcion($event)) {
            $lineaDescUpd = whatsapp_plantilla_descripcion_linea($event);
            if ($lineaDescUpd !== '') {
                $lineas[] = $lineaDescUpd;
            }
        }
    } else {
        $lineas[] = '*Evento:* ' . $titulo;
        $lineas[] = '*Fecha:* ' . $fecha;
        $lineas[] = '*Hora:* ' . $hora;
        $lineaDesc = whatsapp_plantilla_descripcion_linea($event);
        if ($lineaDesc !== '') {
            $lineas[] = $lineaDesc;
        }
    }
    if (!empty($event['meeting_link']) && $tipo !== 'cancelado') {
        $lineas[] = '*Enlace de reunión:* ' . $event['meeting_link'];
    }
    if ($tipo === 'cancelado') {
        $lineas[] = '';
        $lineas[] = 'Este compromiso *ya no está activo* en el calendario.';
    }
    if (!$personal) {
        $lineas[] = '*Responsable / registro:* ' . $creador;
    } else {
        $lineas[] = '*Contacto:* ' . $creador;
    }
    $lineas[] = '━━━━━━━━━━━━━━━━';
    $lineas[] = '';
    $lineas[] = 'Mensaje automático. *AgendlyApp*';
    return implode("\n", $lineas);
}

/**
 * Recordatorios programados (cron con Evolution).
 */
function buildWhatsAppMensajeRecordatorio($event, $destinatarioNombre) {
    $emp = isset($event['nombre_empresa']) ? trim((string) $event['nombre_empresa']) : 'Empresa';
    $titulo = isset($event['nombre_evento']) ? $event['nombre_evento'] : 'Evento';
    $fecha = isset($event['fecha']) ? date('d/m/Y', strtotime($event['fecha'])) : '';
    $hora = isset($event['hora']) ? $event['hora'] : '';
    $creador = whatsapp_plantilla_nombre_creador($event);
    $personal = whatsapp_cuenta_es_personal_misma_que_empresa(
        $emp,
        isset($event['creador_nombre']) ? $event['creador_nombre'] : '',
        isset($event['creador_apellido']) ? $event['creador_apellido'] : ''
    );

    $lineas = array();
    $lineas[] = whatsapp_plantilla_saludo($destinatarioNombre);
    $lineas[] = '';
    $lineas[] = '🔔 *Recordatorio de cita*';
    $lineas[] = '';
    if ($personal) {
        $lineas[] = 'Le recordamos un compromiso próximo con *' . $creador . '*.';
    } else {
        $lineas[] = 'Le recordamos un compromiso programado a nombre de *' . $emp . '*.';
    }
    $lineas[] = '';
    $lineas[] = '━━━━━━━━━━━━━━━━';
    $lineas[] = '*Evento:* ' . $titulo;
    $lineas[] = '*Fecha:* ' . $fecha;
    $lineas[] = '*Hora:* ' . $hora;
    $lineaDesc = whatsapp_plantilla_descripcion_linea($event);
    if ($lineaDesc !== '') {
        $lineas[] = $lineaDesc;
    }
    if (!empty($event['meeting_link'])) {
        $lineas[] = '*Enlace de reunión:* ' . $event['meeting_link'];
    }
    if (!$personal) {
        $lineas[] = '*Organizador / registro:* ' . $creador;
    } else {
        $lineas[] = '*Contacto:* ' . $creador;
    }
    $lineas[] = '━━━━━━━━━━━━━━━━';
    $lineas[] = '';
    $lineas[] = 'Mensaje automático. *AgendlyApp*';
    return implode("\n", $lineas);
}

/**
 * Recordatorio de 2 minutos (Mandatorio).
 */
function buildWhatsApp2MinuteReminderMessage($event, $destinatarioNombre) {
    $titulo = isset($event['nombre_evento']) ? $event['nombre_evento'] : 'Evento';
    $meetingLink = !empty($event['meeting_link']) ? $event['meeting_link'] : '';

    $lineas = array();
    $lineas[] = whatsapp_plantilla_saludo($destinatarioNombre);
    $lineas[] = '';
    $lineas[] = '⏰ *Recordatorio de inicio*';
    $lineas[] = '';
    $lineas[] = 'El evento *' . $titulo . '* comenzará en *2 minutos*.';
    $lineas[] = '';
    
    if ($meetingLink !== '') {
        $lineas[] = 'Puede unirse a la reunión a través del siguiente enlace:';
        $lineas[] = $meetingLink;
        $lineas[] = '';
    } else {
        $lineas[] = 'Le deseamos una excelente jornada.';
        $lineas[] = '';
    }
    
    $lineas[] = '¡Nos vemos pronto!';
    $lineas[] = '';
    $lineas[] = 'Mensaje automático. *AgendlyApp*';
    
    return implode("\n", $lineas);
}

/** @see buildWhatsAppMensajeRecordatorio */
function buildReminderWhatsAppMessageFromEvent($event, $destinatarioNombre) {
    if (isset($event['is_automatic']) && $event['is_automatic'] == 1) {
        return buildWhatsApp2MinuteReminderMessage($event, $destinatarioNombre);
    }
    return buildWhatsAppMensajeRecordatorio($event, $destinatarioNombre);
}

