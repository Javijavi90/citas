<?php
/**
 * Agenda / Eventos — AgendlyApp
 * GET: obtener eventos del mes
 * POST: crear, actualizar, eliminar eventos
 * 
 * Reglas de permisos:
 * - Todos los usuarios pueden crear y ver eventos
 * - Solo administradores pueden modificar o eliminar eventos
 * - Todos comparten el mismo calendario por empresa
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/reminder_fecha_envio.php';
require_once __DIR__ . '/../helpers/mensajes_envio_log.php';
require_once __DIR__ . '/../plan_guard.php';
require_once __DIR__ . '/../../librerias/whatsapp/envioWhatsapp.php';
require_once __DIR__ . '/../../librerias/whatsapp/plantillas_whatsapp.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();

$db = getDBConnection();
if (!$db) {
    jsonResponse(false, 'Error de conexión a BD.');
}

$empresaId = $_SESSION['empresa_id'];
$userId = $_SESSION['user_id'];
$perfil = isset($_SESSION['perfil']) ? strtolower($_SESSION['perfil']) : '';

/**
 * Responde JSON y opcionalmente ejecuta un callback tras flush (correo/WhatsApp de confirmación).
 * Los recordatorios programados (1 h antes, etc.) los procesa el cron: cron_reminders_send_only.php o cron_reminders.php.
 *
 * @param PDO   $db
 * @param int   $eventId
 * @param bool  $success
 * @param string $message
 * @param array $data
 * @param callable|null $afterFlushCallback Tras enviar JSON: correo/WhatsApp (no bloquea la UI).
 */
function agenda_emit_json_and_dispatch_reminders($db, $eventId, $success, $message, $data, $afterFlushCallback = null) {
    if ($data === null) {
        $data = array();
    }
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo json_encode(array_merge(array(
        'success' => $success,
        'message' => $message
    ), $data));

    if (function_exists('ob_get_level')) {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
    }
    @flush();
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }

    $eventId = (int) $eventId;
    if (!$success || !$db || $eventId <= 0) {
        exit;
    }

    if ($afterFlushCallback !== null && is_callable($afterFlushCallback)) {
        // En algunos hostings/proxies, seguir ejecutando SMTP/WhatsApp en la misma fase HTTP
        // hace que el cliente reciba "Failed to fetch" aunque el JSON ya se haya generado.
        // El shutdown corre tras cerrar la respuesta al navegador.
        if (function_exists('register_shutdown_function')) {
            register_shutdown_function(
                function () use ($afterFlushCallback, $db, $eventId) {
                    @ignore_user_abort(true);
                    if (function_exists('set_time_limit')) {
                        @set_time_limit(120);
                    }
                    try {
                        call_user_func($afterFlushCallback, $db, (int) $eventId);
                    } catch (Exception $e) {
                        error_log('agenda_emit_json afterFlush: ' . $e->getMessage());
                    }
                }
            );
        } else {
            @ignore_user_abort(true);
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
            call_user_func($afterFlushCallback, $db, $eventId);
        }
    }

    exit;
}
// ==========================================
// GET: Obtener eventos del mes
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = isset($_GET['action']) ? $_GET['action'] : '';

    if ($action === 'get') {
        $year = intval(isset($_GET['year']) ? $_GET['year'] : date('Y'));
        $month = str_pad(intval(isset($_GET['month']) ? $_GET['month'] : date('m')), 2, '0', STR_PAD_LEFT);

        // Get first and last day of month
        $startDate = "$year-$month-01";
        $endDate = date('Y-m-t', strtotime($startDate));

        try {
            $where = "e.estado = 'activo' AND e.fecha BETWEEN :start AND :end";
            $params = array(':start' => $startDate, ':end' => $endDate);

            // Privacidad: ningun perfil puede consultar agendamientos fuera de su empresa de sesion.
            $where .= " AND e.empresa_id = :empresa_id";
            $params[':empresa_id'] = $empresaId;

            $verTodosLosUsuarios = (
                ($perfil === 'administrador' || $perfil === 'superadmin') &&
                isset($_GET['todos_usuarios']) &&
                $_GET['todos_usuarios'] === '1'
            );

            if ($verTodosLosUsuarios || $perfil === 'superadmin') {
                // Administrador/superadmin: agenda de la empresa, nunca global.
            } elseif (!empty($_GET['user_id']) && $perfil === 'administrador') {
                // Solo el Administrador puede usar este filtro, siempre acotado a su empresa por la condicion anterior.
                $where .= " AND e.usuario_id = :filtro_usuario";
                $params[':filtro_usuario'] = (int)$_GET['user_id'];
            } else {
                // Usuario regular: solo eventos propios.
                $where .= " AND e.usuario_id = :usuario_id";
                $params[':usuario_id'] = $userId;
            }


            $stmt = $db->prepare("
                SELECT e.id, e.nombre_evento, e.fecha, e.hora, e.descripcion,
                       e.notif_horas, e.notif_minutos, e.notif_repetir,
                       e.notif_canal,
                       e.meeting_type, e.meeting_link, e.cliente_correo,
                       e.invitado_nombre, e.invitado_telefono, e.invitado_correo,
                       e.usuario_id, u.nombre_usuario, u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                       emp.nombre_empresa
                FROM eventos e
                JOIN usuarios u ON e.usuario_id = u.id
                JOIN empresas emp ON e.empresa_id = emp.id
                WHERE $where
                ORDER BY e.fecha ASC, e.hora ASC
            ");
            $stmt->execute($params);

            $events = $stmt->fetchAll();
            attachInvitadosToEvents($db, $events);

            jsonResponse(true, 'Eventos obtenidos.', array('events' => $events));

        } catch (PDOException $e) {
            error_log("Agenda GET error: " . $e->getMessage());
            jsonResponse(false, 'Error al obtener eventos.');
        }
    }

    // Get single event
    if ($action === 'get_one') {
        $eventId = intval(isset($_GET['event_id']) ? $_GET['event_id'] : 0);

        if ($perfil === 'superadmin') {
            // Superadmin solo puede ver eventos de su empresa de sesion.
            $stmt = $db->prepare("SELECT * FROM eventos WHERE id = :id AND empresa_id = :empresa_id AND estado = 'activo' LIMIT 1");
            $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId));
        } else {
            $stmt = $db->prepare("SELECT * FROM eventos WHERE id = :id AND empresa_id = :empresa_id AND usuario_id = :usuario_id AND estado = 'activo' LIMIT 1");
            $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId, ':usuario_id' => $userId));
        }
        $event = $stmt->fetch();

        if ($event) {
            $oneList = array($event);
            attachInvitadosToEvents($db, $oneList);
            $event = $oneList[0];
            jsonResponse(true, 'Evento obtenido.', array('event' => $event));
        } else {
            jsonResponse(false, 'Evento no encontrado.');
        }
    }
}

// ==========================================
// POST: Crear / Actualizar / Eliminar
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    // ---- CREAR ----
    if ($action === 'create') {
        $nombre = sanitize(isset($_POST['nombre_evento']) ? $_POST['nombre_evento'] : '');
        $fecha = sanitize(isset($_POST['fecha']) ? $_POST['fecha'] : '');
        $hora = normalizeHoraServidor(sanitize(isset($_POST['hora']) ? $_POST['hora'] : ''));
        $descripcion = sanitize(isset($_POST['descripcion']) ? $_POST['descripcion'] : '');
        $meetingType = sanitize(isset($_POST['meeting_type']) ? $_POST['meeting_type'] : 'presencial');

        $invitados = parseInvitadosFromPost();
        $notificaciones = agendaEnsureNotificacionesIfEmpty(parseNotificacionesFromPost());

        // Primera ventana → columnas legacy en eventos (coherente con filas en notificaciones)
        $legacyNotif = count($notificaciones) > 0 ? $notificaciones[0] : array('horas_antes' => 0, 'minutos_antes' => 0, 'canal' => 'ninguno');
        $notifHoras = $legacyNotif['horas_antes'];
        $notifMinutos = $legacyNotif['minutos_antes'];
        $notifRepetir = 0; // Se eliminó repetir del frontend
        $notifCanal = $legacyNotif['canal'];

        $invitados = parseInvitadosFromPost();
        $clienteCorreo = buildClienteCorreoFromInvitados($invitados);
        if ($clienteCorreo === '') {
            $clienteCorreo = sanitize(isset($_POST['cliente_correo']) ? $_POST['cliente_correo'] : '');
        }
        $legacyInv = firstLegacyInvitadoFields($invitados);
        $invitadoNombre = $legacyInv[0];
        $invitadoTelefono = $legacyInv[1];
        $invitadoCorreo = $legacyInv[2];

        if (empty($nombre) || empty($fecha) || empty($hora)) {
            jsonResponse(false, 'Nombre, fecha y hora son obligatorios.');
        }

        // --- Restriccion de Plan: verificar si puede crear eventos ---
        $canCreate = canCreateEvent($db, $empresaId);
        if (!$canCreate['allowed']) {
            jsonResponse(false, $canCreate['reason']);
        }

        // Validate date format
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            jsonResponse(false, 'Formato de fecha no válido.');
        }

        // Validate time format (tras normalizar HH:MM:SS -> HH:MM)
        if (!preg_match('/^\d{2}:\d{2}$/', $hora)) {
            jsonResponse(false, 'Formato de hora no válido.');
        }

        // Validate not in the past
        $today = date('Y-m-d');
        if ($fecha < $today) {
            jsonResponse(false, 'No se pueden crear eventos en fechas pasadas.');
        }

        $confirmarSolapeProximo = (isset($_POST['confirmar_solape_hora_proximo']) && $_POST['confirmar_solape_hora_proximo'] === '1');
        $valInv = agendaValidarInvitadosInternosTodos($db, $empresaId, $invitados, $fecha, $hora, $confirmarSolapeProximo, 0);
        if (!$valInv['ok']) {
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'invalid_user') {
                jsonResponse(false, $valInv['mensaje']);
            }
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'exacto') {
                jsonResponse(false, $valInv['mensaje'], isset($valInv['payload']) ? $valInv['payload'] : array());
            }
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'cercano') {
                jsonResponse(false, $valInv['mensaje'], isset($valInv['payload']) ? $valInv['payload'] : array());
            }
            jsonResponse(false, isset($valInv['mensaje']) ? $valInv['mensaje'] : 'No se puede validar disponibilidad.');
        }

        $targetEmpresaId = $empresaId;

        // --- Lógica Zoom ---
        $meetingId = null;
        $meetingLink = null;
        if ($meetingType === 'zoom') {
            require_once __DIR__ . '/../integrations/zoom.php';
            $zoomMeeting = createZoomMeeting($userId, array(
                'nombre' => $nombre,
                'fecha' => $fecha,
                'hora' => $hora,
                'descripcion' => $descripcion
            ));
            
            if ($zoomMeeting) {
                $meetingId = $zoomMeeting['id'];
                $meetingLink = $zoomMeeting['join_url'];
            } else {
                // Si falla zoom, podríamos avisar, pero seguiremos para no bloquear el agendamiento
                // Opcional: jsonResponse(false, 'Error al crear reunión en Zoom. Verifica tu conexión.');
            }
        } elseif ($meetingType === 'google_meet') {
            require_once __DIR__ . '/../integrations/google_oauth_lib.php';
            $gm = google_oauth_create_event_with_meet($userId, array(
                'title' => $nombre,
                'date' => $fecha,
                'time' => $hora,
                'description' => $descripcion
            ));
            if ($gm) {
                $meetingId = isset($gm['event_id']) ? $gm['event_id'] : null;
                $meetingLink = isset($gm['meet_url']) ? $gm['meet_url'] : null;
            }
        }

        $txActive = false;
        try {
            $db->beginTransaction();
            $txActive = true;

            $stmt = $db->prepare("
                INSERT INTO eventos (empresa_id, usuario_id, nombre_evento, fecha, hora, descripcion,
                                     meeting_type, meeting_id, meeting_link, cliente_correo,
                                     invitado_nombre, invitado_telefono, invitado_correo,
                                     notif_horas, notif_minutos, notif_repetir, notif_canal, created_at)
                VALUES (:empresa_id, :usuario_id, :nombre, :fecha, :hora, :desc,
                        :m_type, :m_id, :m_link, :c_correo,
                        :i_nombre, :i_telefono, :i_correo,
                        :notif_h, :notif_m, :notif_r, :notif_canal, NOW())
            ");
            $stmt->execute(array(
                ':empresa_id' => $empresaId,
                ':usuario_id' => $userId,
                ':nombre' => $nombre,
                ':fecha' => $fecha,
                ':hora' => $hora,
                ':desc' => $descripcion,
                ':m_type' => $meetingType,
                ':m_id' => $meetingId,
                ':m_link' => $meetingLink,
                ':c_correo' => $clienteCorreo,
                ':i_nombre' => $invitadoNombre,
                ':i_telefono' => $invitadoTelefono,
                ':i_correo' => $invitadoCorreo,
                ':notif_h' => $notifHoras,
                ':notif_m' => $notifMinutos,
                ':notif_r' => $notifRepetir,
                ':notif_canal' => $notifCanal
            ));

            $newId = $db->lastInsertId();

            replaceEventoInvitados($db, $newId, $invitados);
            replaceEventoNotificaciones($db, $newId, $notificaciones);

            $notifRes = createNotificationRecords($db, $newId, $empresaId, $fecha, $hora, $notificaciones);
            if (!$notifRes['success']) {
                throw new PDOException('RECORDATORIO_DB: ' . (isset($notifRes['error']) ? $notifRes['error'] : 'No se pudo crear el recordatorio.'));
            }
            $autoNotifRes = createAutomatic2MinuteNotificationRecords($db, $newId, $empresaId, $fecha, $hora);
            if (!$autoNotifRes['success']) {
                throw new PDOException('RECORDATORIO_DB: ' . (isset($autoNotifRes['error']) ? $autoNotifRes['error'] : 'No se pudo crear el recordatorio automatico.'));
            }

            $db->commit();
            $txActive = false;

            $agendamientosActuales = countCompanyAgendamientos($db, $targetEmpresaId);

            $waSinTel = agendaMensajeAvisoWhatsappSinTelefono($db, (int) $newId);

            @ignore_user_abort(true);
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
            $waInstant = sendInstantWhatsAppInvites($db, (int) $newId, 'registrado');
            $emInstant = sendInstantEventEmails($db, (int) $newId, 'registrado');

            agenda_emit_json_and_dispatch_reminders($db, (int) $newId, true, 'Evento creado exitosamente.', array(
                'event_id' => $newId,
                'meeting_link' => $meetingLink,
                'background_notify' => false,
                'email_sent' => !empty($emInstant['success']),
                'email_error' => isset($emInstant['error']) ? (string) $emInstant['error'] : '',
                'whatsapp_sent' => !empty($waInstant['success']),
                'whatsapp_error' => isset($waInstant['error']) ? (string) $waInstant['error'] : '',
                'notif_programadas' => (isset($notifRes['rows']) ? (int) $notifRes['rows'] : 0) + (isset($autoNotifRes['rows']) ? (int) $autoNotifRes['rows'] : 0),
                'notif_skip' => isset($notifRes['skipped']) ? $notifRes['skipped'] : '',
                'notif_fecha_envio' => isset($notifRes['fecha_envio']) ? $notifRes['fecha_envio'] : '',
                'agendamientos_mes' => $agendamientosActuales,
                'recordatorio_whatsapp_aviso' => $waSinTel
            ), null);

        } catch (PDOException $e) {
            if ($txActive) {
                $db->rollBack();
            }
            error_log("Agenda CREATE error: " . $e->getMessage());
            $msg = $e->getMessage();
            if (strpos($msg, 'RECORDATORIO_DB:') === 0) {
                jsonResponse(false, 'Error al programar recordatorios: ' . trim(substr($msg, strlen('RECORDATORIO_DB:'))));
            }
            jsonResponse(false, 'Error al crear evento.');
        }
    }

    // ---- ACTUALIZAR ----
    if ($action === 'update') {


        $eventId = intval(isset($_POST['event_id']) ? $_POST['event_id'] : 0);
        $nombre = sanitize(isset($_POST['nombre_evento']) ? $_POST['nombre_evento'] : '');
        $fecha = sanitize(isset($_POST['fecha']) ? $_POST['fecha'] : '');
        $hora = normalizeHoraServidor(sanitize(isset($_POST['hora']) ? $_POST['hora'] : ''));
        $descripcion = sanitize(isset($_POST['descripcion']) ? $_POST['descripcion'] : '');
        $meetingType = sanitize(isset($_POST['meeting_type']) ? $_POST['meeting_type'] : 'presencial');

        $invitados = parseInvitadosFromPost();
        $notificaciones = parseNotificacionesFromPost();

        $legacyNotif = count($notificaciones) > 0 ? $notificaciones[0] : array('horas_antes' => 0, 'minutos_antes' => 0, 'canal' => 'ninguno');
        $notifHoras = $legacyNotif['horas_antes'];
        $notifMinutos = $legacyNotif['minutos_antes'];
        $notifRepetir = 0;
        $notifCanal = $legacyNotif['canal'];

        $invitados = parseInvitadosFromPost();
        $clienteCorreo = buildClienteCorreoFromInvitados($invitados);
        if ($clienteCorreo === '') {
            $clienteCorreo = sanitize(isset($_POST['cliente_correo']) ? $_POST['cliente_correo'] : '');
        }
        $legacyInv = firstLegacyInvitadoFields($invitados);
        $invitadoNombre = $legacyInv[0];
        $invitadoTelefono = $legacyInv[1];
        $invitadoCorreo = $legacyInv[2];

        if (!$eventId || empty($nombre) || empty($fecha) || empty($hora)) {
            jsonResponse(false, 'Datos incompletos para actualizar.');
        }

        // --- Restriccion de Plan: verificar si puede modificar ---
        $canModify = canModifyEvents($db, $empresaId);
        if (!$canModify['allowed']) {
            jsonResponse(false, $canModify['reason']);
        }

        // Validate not in the past
        $today = date('Y-m-d');
        if ($fecha < $today) {
            jsonResponse(false, 'No se pueden mover eventos a fechas pasadas.');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            jsonResponse(false, 'Formato de fecha no válido.');
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $hora)) {
            jsonResponse(false, 'Formato de hora no válido.');
        }

        $confirmarSolapeProximo = (isset($_POST['confirmar_solape_hora_proximo']) && $_POST['confirmar_solape_hora_proximo'] === '1');
        $valInv = agendaValidarInvitadosInternosTodos($db, $empresaId, $invitados, $fecha, $hora, $confirmarSolapeProximo, $eventId);
        if (!$valInv['ok']) {
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'invalid_user') {
                jsonResponse(false, $valInv['mensaje']);
            }
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'exacto') {
                jsonResponse(false, $valInv['mensaje'], isset($valInv['payload']) ? $valInv['payload'] : array());
            }
            if (isset($valInv['tipo']) && $valInv['tipo'] === 'cercano') {
                jsonResponse(false, $valInv['mensaje'], isset($valInv['payload']) ? $valInv['payload'] : array());
            }
            jsonResponse(false, isset($valInv['mensaje']) ? $valInv['mensaje'] : 'No se puede validar disponibilidad.');
        }

        $txUpdate = false;
        try {
            // Datos previos: core del evento + legacy invitados (diff de contactos)
            if ($perfil === 'superadmin') {
                $stmt = $db->prepare("SELECT id, nombre_evento, fecha, hora, descripcion, invitado_nombre, invitado_telefono, invitado_correo, empresa_id FROM eventos WHERE id = :id AND empresa_id = :empresa_id");
                $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId));
            } else {
                $stmt = $db->prepare("SELECT id, nombre_evento, fecha, hora, descripcion, invitado_nombre, invitado_telefono, invitado_correo, empresa_id FROM eventos WHERE id = :id AND empresa_id = :empresa_id AND usuario_id = :usuario_id");
                $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId, ':usuario_id' => $userId));
            }
            $prevEvent = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$prevEvent) {
                jsonResponse(false, 'Evento no encontrado.');
            }

            // Para superadmin, usamos la empresa_id del evento para contadores y recordatorios
            $targetEmpresaId = ($perfil === 'superadmin') ? $prevEvent['empresa_id'] : $empresaId;

            $prevInvList = agendaCargarInvitadosAntesDeGuardar($db, $eventId, $prevEvent);

            $db->beginTransaction();
            $txUpdate = true;

            $stmt = $db->prepare("
                UPDATE eventos 
                SET nombre_evento = :nombre, fecha = :fecha, hora = :hora, descripcion = :desc,
                    meeting_type = :m_type, cliente_correo = :c_correo,
                    invitado_nombre = :i_nombre, invitado_telefono = :i_telefono, invitado_correo = :i_correo,
                    notif_horas = :notif_h, notif_minutos = :notif_m, notif_repetir = :notif_r, notif_canal = :notif_canal,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute(array(
                ':nombre' => $nombre,
                ':fecha' => $fecha,
                ':hora' => $hora,
                ':desc' => $descripcion,
                ':m_type' => $meetingType,
                ':c_correo' => $clienteCorreo,
                ':i_nombre' => $invitadoNombre,
                ':i_telefono' => $invitadoTelefono,
                ':i_correo' => $invitadoCorreo,
                ':notif_h' => $notifHoras,
                ':notif_m' => $notifMinutos,
                ':notif_r' => $notifRepetir,
                ':notif_canal' => $notifCanal,
                ':id' => $eventId
            ));

            replaceEventoInvitados($db, $eventId, $invitados);
            replaceEventoNotificaciones($db, $eventId, $notificaciones);

            $notifRes = updateNotificationRecords($db, $eventId, $fecha, $hora, $notificaciones);
            if (!$notifRes['success']) {
                throw new PDOException('RECORDATORIO_DB: ' . (isset($notifRes['error']) ? $notifRes['error'] : 'No se pudo actualizar el recordatorio.'));
            }
            $autoNotifRes = createAutomatic2MinuteNotificationRecords($db, $eventId, $targetEmpresaId, $fecha, $hora);
            if (!$autoNotifRes['success']) {
                throw new PDOException('RECORDATORIO_DB: ' . (isset($autoNotifRes['error']) ? $autoNotifRes['error'] : 'No se pudo actualizar el recordatorio automatico.'));
            }

            $db->commit();
            $txUpdate = false;

            $agendamientosActuales = countCompanyAgendamientos($db, $targetEmpresaId);

            $waSinTel = agendaMensajeAvisoWhatsappSinTelefono($db, (int) $eventId);

            @ignore_user_abort(true);
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
            $envioInstantaneo = agendaTituloFechaHoraCambiaron($prevEvent, $nombre, $fecha, $hora, $descripcion);
            $coreChanges = agendaConstruirCambiosCoreParaWhatsapp($prevEvent, $nombre, $fecha, $hora, $descripcion);
            $diffInvitados = agendaDiferenciarInvitados($prevInvList, $invitados);
            $instantRes = agendaProcesarNotificacionesUpdate($db, $eventId, $envioInstantaneo, $diffInvitados, $coreChanges);

            agenda_emit_json_and_dispatch_reminders($db, (int) $eventId, true, 'Evento actualizado correctamente.', array(
                'background_notify' => false,
                'email_sent' => !empty($instantRes['email_sent']),
                'email_error' => isset($instantRes['email_error']) ? (string) $instantRes['email_error'] : '',
                'whatsapp_sent' => !empty($instantRes['whatsapp_sent']),
                'whatsapp_error' => isset($instantRes['whatsapp_error']) ? (string) $instantRes['whatsapp_error'] : '',
                'instant_notify_skipped' => !empty($instantRes['instant_notify_skipped']),
                'notif_programadas' => (isset($notifRes['rows']) ? (int) $notifRes['rows'] : 0) + (isset($autoNotifRes['rows']) ? (int) $autoNotifRes['rows'] : 0),
                'notif_skip' => isset($notifRes['skipped']) ? $notifRes['skipped'] : '',
                'notif_fecha_envio' => isset($notifRes['fecha_envio']) ? $notifRes['fecha_envio'] : '',
                'agendamientos_mes' => $agendamientosActuales,
                'recordatorio_whatsapp_aviso' => $waSinTel
            ), null);

        } catch (PDOException $e) {
            if ($txUpdate) {
                $db->rollBack();
            }
            error_log("Agenda UPDATE error: " . $e->getMessage());
            $msg = $e->getMessage();
            if (strpos($msg, 'RECORDATORIO_DB:') === 0) {
                jsonResponse(false, 'Error al programar recordatorios: ' . trim(substr($msg, strlen('RECORDATORIO_DB:'))));
            }
            jsonResponse(false, 'Error al actualizar evento.');
        }
    }

    // ---- ELIMINAR ----
    if ($action === 'delete') {


        $eventId = intval(isset($_POST['event_id']) ? $_POST['event_id'] : 0);

        if (!$eventId) {
            jsonResponse(false, 'ID de evento requerido.');
        }

        // --- Restriccion de Plan: verificar si puede eliminar ---
        $canModify = canModifyEvents($db, $empresaId);
        if (!$canModify['allowed']) {
            jsonResponse(false, $canModify['reason']);
        }

        try {
            // Verify ownership before deleting
            if ($perfil === 'superadmin') {
                $stmt = $db->prepare("SELECT id, empresa_id FROM eventos WHERE id = :id AND empresa_id = :empresa_id");
                $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId));
            } else {
                $stmt = $db->prepare("SELECT id, empresa_id FROM eventos WHERE id = :id AND empresa_id = :empresa_id AND usuario_id = :usuario_id");
                $stmt->execute(array(':id' => $eventId, ':empresa_id' => $empresaId, ':usuario_id' => $userId));
            }
            $targetEvent = $stmt->fetch();
            if (!$targetEvent) {
                jsonResponse(false, 'Evento no encontrado o sin permisos.');
            }
            $targetEmpresaId = $targetEvent['empresa_id'];

            // Avisar cancelación antes de eliminar datos relacionados
            $waResult = sendInstantWhatsAppInvites($db, $eventId, 'cancelado');

            // Delete associated notifications first
            $stmt = $db->prepare("DELETE FROM notificaciones WHERE evento_id = :id");
            $stmt->execute(array(':id' => $eventId));

            if (eventoInvitadosTableExists($db)) {
                $stmt = $db->prepare("DELETE FROM evento_invitados WHERE evento_id = :id");
                $stmt->execute(array(':id' => $eventId));
            }

            // Delete event (Soft delete)
            $stmt = $db->prepare("UPDATE eventos SET estado = 'cancelado' WHERE id = :id");
            $stmt->execute(array(':id' => $eventId));

            if ($stmt->rowCount() > 0) {
                $agendamientosActuales = countCompanyAgendamientos($db, $targetEmpresaId);
                
                jsonResponse(true, 'Evento eliminado.', array(
                    'whatsapp_sent' => isset($waResult['success']) ? (bool) $waResult['success'] : false,
                    'whatsapp_error' => isset($waResult['error']) ? $waResult['error'] : '',
                    'agendamientos_mes' => $agendamientosActuales
                ));
            } else {
                jsonResponse(false, 'Evento no encontrado o sin permisos.');
            }

        } catch (PDOException $e) {
            error_log("Agenda DELETE error: " . $e->getMessage());
            jsonResponse(false, 'Error al eliminar evento.');
        }
    }
}

jsonResponse(false, 'Solicitud no válida.');

// ==========================================
// HELPER: WhatsApp recordatorios requieren telefono (creador o invitados)
// ==========================================
function agendaEventoTieneTelefonoParaWhatsappRecordatorio($db, $eventId) {
    $eventId = (int) $eventId;
    if ($eventId <= 0 || !$db) {
        return false;
    }
    if (!function_exists('normalizarNumeroWhatsapp')) {
        return false;
    }
    try {
        $st = $db->prepare("
            SELECT e.invitado_telefono, u.telefono AS creador_telefono
            FROM eventos e
            INNER JOIN usuarios u ON e.usuario_id = u.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $st->execute(array(':id' => $eventId));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if (normalizarNumeroWhatsapp(isset($row['invitado_telefono']) ? $row['invitado_telefono'] : '') !== '') {
                return true;
            }
            if (normalizarNumeroWhatsapp(isset($row['creador_telefono']) ? $row['creador_telefono'] : '') !== '') {
                return true;
            }
        }
    } catch (Exception $e) {
        return false;
    }
    try {
        $st2 = $db->prepare("SELECT telefono FROM evento_invitados WHERE evento_id = :id");
        $st2->execute(array(':id' => $eventId));
        while ($r = $st2->fetch(PDO::FETCH_ASSOC)) {
            if (normalizarNumeroWhatsapp(isset($r['telefono']) ? $r['telefono'] : '') !== '') {
                return true;
            }
        }
    } catch (Exception $e) {
        // Tabla opcional u error de lectura
    }
    return false;
}

/**
 * Texto de aviso si no hay destinatarios WA (mismo criterio que el cron al enviar recordatorios).
 */
function agendaMensajeAvisoWhatsappSinTelefono($db, $eventId) {
    if (agendaEventoTieneTelefonoParaWhatsappRecordatorio($db, $eventId)) {
        return '';
    }
    return 'No hay ningun telefono valido para WhatsApp (ni en tu usuario ni en invitados). Los recordatorios por WhatsApp no se podran enviar: configura tu telefono en el perfil o agrega invitados con telefono. Revisa tambien que el cron de recordatorios este activo en el hosting.';
}

// ==========================================
// HELPER: Create notification record
// (fecha_envio: computeReminderFechaEnvio en php/helpers/reminder_fecha_envio.php)
// ==========================================
function createNotificationRecord($db, $eventId, $empresaId, $fecha, $hora, $horasAntes, $minutosAntes, $repetir, $canal) {
    $result = array('success' => true, 'error' => '', 'rows' => 0, 'skipped' => '', 'fecha_envio' => '');
    try {
        if (!in_array($canal, array('whatsapp', 'correo', 'ambos', 'ninguno'), true)) {
            $canal = 'ambos';
        }
        if ($canal === 'ninguno') {
            $result['skipped'] = 'canal_ninguno';
            return $result;
        }

        if (((int) $horasAntes * 60) + (int) $minutosAntes <= 0) {
            $result['skipped'] = 'sin_ventana_recordatorio';
            return $result;
        }

        $notifDateTime = computeReminderFechaEnvio($fecha, $hora, (int) $horasAntes, (int) $minutosAntes);
        if ($notifDateTime === false) {
            $result['success'] = false;
            $result['error'] = 'Fecha u hora del evento invalida.';
            return $result;
        }
        $result['fecha_envio'] = $notifDateTime;

        if ($canal === 'correo' || $canal === 'ambos') {
            $stmt = $db->prepare("
                INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, created_at)
                VALUES (:evento_id, :empresa_id, :fecha_envio, 'email', 'pendiente', :repetir, NOW())
            ");
            $stmt->execute(array(
                ':evento_id' => $eventId,
                ':empresa_id' => $empresaId,
                ':fecha_envio' => $notifDateTime,
                ':repetir' => $repetir
            ));
            $result['rows']++;
        }

        if ($canal === 'whatsapp' || $canal === 'ambos') {
            $stmt = $db->prepare("
                INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, created_at)
                VALUES (:evento_id, :empresa_id, :fecha_envio, 'whatsapp', 'pendiente', :repetir, NOW())
            ");
            $stmt->execute(array(
                ':evento_id' => $eventId,
                ':empresa_id' => $empresaId,
                ':fecha_envio' => $notifDateTime,
                ':repetir' => $repetir
            ));
            $result['rows']++;
        }
        return $result;
    } catch (PDOException $e) {
        error_log("Create notification error: " . $e->getMessage());
        return array('success' => false, 'error' => $e->getMessage(), 'rows' => 0, 'skipped' => '');
    }
}

function notificationColumnExists($db, $columnName) {
    static $cache = array();
    $columnName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $columnName);
    if ($columnName === '') {
        return false;
    }
    if (isset($cache[$columnName])) {
        return $cache[$columnName];
    }
    try {
        $stmt = $db->query("SHOW COLUMNS FROM notificaciones LIKE " . $db->quote($columnName));
        $cache[$columnName] = ($stmt && $stmt->fetch()) ? true : false;
    } catch (Exception $e) {
        $cache[$columnName] = false;
    }
    return $cache[$columnName];
}

function createAutomatic2MinuteNotificationRecords($db, $eventId, $empresaId, $fecha, $hora) {
    $result = array('success' => true, 'error' => '', 'rows' => 0, 'skipped' => '', 'fecha_envio' => '');
    $notifDateTime = computeReminderFechaEnvio($fecha, $hora, 0, 2);
    if ($notifDateTime === false) {
        $result['success'] = false;
        $result['error'] = 'Fecha u hora del evento invalida para recordatorio automatico.';
        return $result;
    }
    $result['fecha_envio'] = $notifDateTime;

    try {
        $hasAutomaticColumn = notificationColumnExists($db, 'is_automatic');
        $tipos = array('email', 'whatsapp');
        foreach ($tipos as $tipo) {
            if ($hasAutomaticColumn) {
                $stmt = $db->prepare("
                    INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, is_automatic, created_at)
                    VALUES (:evento_id, :empresa_id, :fecha_envio, :tipo, 'pendiente', 0, 1, NOW())
                ");
            } else {
                $stmt = $db->prepare("
                    INSERT INTO notificaciones (evento_id, empresa_id, fecha_envio, tipo, estado, repetir_minutos, created_at)
                    VALUES (:evento_id, :empresa_id, :fecha_envio, :tipo, 'pendiente', 0, NOW())
                ");
            }
            $stmt->execute(array(
                ':evento_id' => $eventId,
                ':empresa_id' => $empresaId,
                ':fecha_envio' => $notifDateTime,
                ':tipo' => $tipo
            ));
            $result['rows']++;
        }
    } catch (PDOException $e) {
        error_log("Create automatic 2 minute notification error: " . $e->getMessage());
        return array('success' => false, 'error' => $e->getMessage(), 'rows' => 0, 'skipped' => '', 'fecha_envio' => $notifDateTime);
    }

    return $result;
}

// ==========================================
// HELPER: Create multiple notification records
// ==========================================
function createNotificationRecords($db, $eventId, $empresaId, $fecha, $hora, $notificaciones) {
    $aggrResult = array('success' => true, 'error' => '', 'rows' => 0, 'skipped' => '', 'fecha_envio' => '');
    if (!is_array($notificaciones) || count($notificaciones) === 0) {
        return $aggrResult;
    }
    foreach ($notificaciones as $n) {
        $horas = isset($n['horas_antes']) ? (int) $n['horas_antes'] : 1;
        $minutos = isset($n['minutos_antes']) ? (int) $n['minutos_antes'] : 0;
        $canal = isset($n['canal']) ? $n['canal'] : 'ambos';
        
        $res = createNotificationRecord($db, $eventId, $empresaId, $fecha, $hora, $horas, $minutos, 0, $canal);
        if (!$res['success']) {
            return $res; // Stop on first error
        }
        $aggrResult['rows'] += $res['rows'];
        if ($res['skipped']) {
            $aggrResult['skipped'] .= $res['skipped'] . '; ';
        }
        if ($res['fecha_envio']) {
            $aggrResult['fecha_envio'] = $res['fecha_envio']; // Keep the last one for backward compatibility in response
        }
    }
    return $aggrResult;
}

// ==========================================
// HELPER: Update multiple notification records
// ==========================================
function updateNotificationRecords($db, $eventId, $fecha, $hora, $notificaciones) {
    try {
        $stmt = $db->prepare("DELETE FROM notificaciones WHERE evento_id = :id AND estado = 'pendiente'");
        $stmt->execute(array(':id' => $eventId));

        $stmt = $db->prepare("SELECT empresa_id FROM eventos WHERE id = :id");
        $stmt->execute(array(':id' => $eventId));
        $event = $stmt->fetch();

        if ($event) {
            return createNotificationRecords($db, $eventId, $event['empresa_id'], $fecha, $hora, $notificaciones);
        }
        return array('success' => false, 'error' => 'Evento no encontrado al actualizar recordatorios.', 'rows' => 0, 'skipped' => '');
    } catch (PDOException $e) {
        error_log("Update notification error: " . $e->getMessage());
        return array('success' => false, 'error' => $e->getMessage(), 'rows' => 0, 'skipped' => '');
    }
}

/**
 * Indica si al actualizar cambió título, fecha, hora o descripción del agendamiento.
 * Solo en ese caso deben enviarse notificaciones inmediatas (correo/WhatsApp).
 * Cambios solo en invitados, notificaciones, reunión, etc. → false.
 *
 * @param array $filaAnterior  nombre_evento, fecha, hora, descripcion desde la BD antes del UPDATE
 */
function agendaTituloFechaHoraCambiaron($filaAnterior, $nombre, $fecha, $hora, $descripcion) {
    if (!is_array($filaAnterior)) {
        return true;
    }
    $antNombre = trim((string) (isset($filaAnterior['nombre_evento']) ? $filaAnterior['nombre_evento'] : ''));
    $antFecha = trim((string) (isset($filaAnterior['fecha']) ? $filaAnterior['fecha'] : ''));
    $antHora = normalizeHoraServidor(isset($filaAnterior['hora']) ? $filaAnterior['hora'] : '');
    $antDesc = trim((string) (isset($filaAnterior['descripcion']) ? $filaAnterior['descripcion'] : ''));

    $nuevoNombre = trim((string) $nombre);
    $nuevaFecha = trim((string) $fecha);
    $nuevaHora = normalizeHoraServidor($hora);
    $nuevaDesc = trim((string) $descripcion);

    if (strlen($antFecha) >= 10) {
        $antFecha = substr($antFecha, 0, 10);
    }

    return ($antNombre !== $nuevoNombre) || ($antFecha !== $nuevaFecha) || ($antHora !== $nuevaHora) || ($antDesc !== $nuevaDesc);
}

/**
 * Lista de cambios (antes/después) para usar en plantilla WA al actualizar.
 */
function agendaConstruirCambiosCoreParaWhatsapp($filaAnterior, $nombre, $fecha, $hora, $descripcion) {
    $out = array();
    if (!is_array($filaAnterior)) {
        return $out;
    }
    $antNombre = trim((string) (isset($filaAnterior['nombre_evento']) ? $filaAnterior['nombre_evento'] : ''));
    $antFechaRaw = trim((string) (isset($filaAnterior['fecha']) ? $filaAnterior['fecha'] : ''));
    $antHoraRaw = normalizeHoraServidor(isset($filaAnterior['hora']) ? $filaAnterior['hora'] : '');
    $antDesc = trim((string) (isset($filaAnterior['descripcion']) ? $filaAnterior['descripcion'] : ''));

    $nuevoNombre = trim((string) $nombre);
    $nuevaFechaRaw = trim((string) $fecha);
    $nuevaHoraRaw = normalizeHoraServidor($hora);
    $nuevaDesc = trim((string) $descripcion);

    if (strlen($antFechaRaw) >= 10) {
        $antFechaRaw = substr($antFechaRaw, 0, 10);
    }
    if (strlen($nuevaFechaRaw) >= 10) {
        $nuevaFechaRaw = substr($nuevaFechaRaw, 0, 10);
    }

    $fmtFecha = function ($f) {
        if (!is_string($f) || trim($f) === '') {
            return '';
        }
        $ts = strtotime($f);
        if ($ts === false) {
            return trim((string)$f);
        }
        return date('d/m/Y', $ts);
    };
    $fmtHora = function ($h) {
        $h = normalizeHoraServidor($h);
        if (!is_string($h)) {
            return '';
        }
        return trim((string)$h);
    };

    if ($antNombre !== $nuevoNombre) {
        $out[] = array('campo' => 'Evento', 'antes' => $antNombre, 'despues' => $nuevoNombre);
    }
    if ($antFechaRaw !== $nuevaFechaRaw) {
        $out[] = array('campo' => 'Fecha', 'antes' => $fmtFecha($antFechaRaw), 'despues' => $fmtFecha($nuevaFechaRaw));
    }
    if ($antHoraRaw !== $nuevaHoraRaw) {
        $out[] = array('campo' => 'Hora', 'antes' => $fmtHora($antHoraRaw), 'despues' => $fmtHora($nuevaHoraRaw));
    }
    if ($antDesc !== $nuevaDesc) {
        $out[] = array('campo' => 'Descripción', 'antes' => $antDesc, 'despues' => $nuevaDesc);
    }
    return $out;
}

/**
 * Clave estable para comparar filas de invitado (correo, tel o nombre).
 */
function agendaInvitadoClave($row) {
    if (!is_array($row)) {
        return 'n:';
    }
    $uvPref = 0;
    if (isset($row['usuario_vinculado_id'])) {
        $uvPref = (int) $row['usuario_vinculado_id'];
    }
    if ($uvPref <= 0 && isset($row['usuario_id'])) {
        $uvPref = (int) $row['usuario_id'];
    }
    if ($uvPref > 0) {
        return 'u:' . $uvPref;
    }
    $c = trim(strtolower((string) (isset($row['correo']) ? $row['correo'] : '')));
    if ($c !== '' && function_exists('filter_var') && filter_var($c, FILTER_VALIDATE_EMAIL)) {
        return 'e:' . $c;
    }
    if (function_exists('normalizarNumeroWhatsapp')) {
        $t = normalizarNumeroWhatsapp(isset($row['telefono']) ? $row['telefono'] : '');
    } else {
        $t = preg_replace('/[^0-9]/', '', (string) (isset($row['telefono']) ? $row['telefono'] : ''));
    }
    if ($t !== '') {
        return 't:' . $t;
    }
    $n = trim((string) (isset($row['nombre']) ? $row['nombre'] : ''));
    if (function_exists('mb_strtolower')) {
        $n = mb_strtolower($n, 'UTF-8');
    } else {
        $n = strtolower($n);
    }
    return 'n:' . $n;
}

/**
 * Lista de invitados antes de guardar: tabla evento_invitados o fila legacy en eventos.
 */
function agendaCargarInvitadosAntesDeGuardar($db, $eventId, $filaEvento) {
    $fromTable = fetchEventoInvitadosRows($db, $eventId);
    if (is_array($fromTable) && count($fromTable) > 0) {
        return $fromTable;
    }
    if (!is_array($filaEvento)) {
        return array();
    }
    $n = trim((string) (isset($filaEvento['invitado_nombre']) ? $filaEvento['invitado_nombre'] : ''));
    $t = isset($filaEvento['invitado_telefono']) ? preg_replace('/[^0-9]/', '', (string) $filaEvento['invitado_telefono']) : '';
    $c = trim((string) (isset($filaEvento['invitado_correo']) ? $filaEvento['invitado_correo'] : ''));
    if ($n === '' && $t === '' && $c === '') {
        return array();
    }
    return array(
        array('nombre' => $n, 'telefono' => $t, 'correo' => $c)
    );
}

/**
 * @return array agregados, eliminados, sin_cambio (filas de la lista nueva)
 */
function agendaDiferenciarInvitados($anteriores, $nuevos) {
    $anteriores = is_array($anteriores) ? $anteriores : array();
    $nuevos = is_array($nuevos) ? $nuevos : array();
    $mapOld = array();
    foreach ($anteriores as $r) {
        $k = agendaInvitadoClave($r);
        if (!isset($mapOld[$k])) {
            $mapOld[$k] = array();
        }
        $mapOld[$k][] = $r;
    }
    $mapNew = array();
    foreach ($nuevos as $r) {
        $k = agendaInvitadoClave($r);
        if (!isset($mapNew[$k])) {
            $mapNew[$k] = array();
        }
        $mapNew[$k][] = $r;
    }
    $todosKey = array();
    foreach (array_keys($mapOld) as $k) {
        $todosKey[$k] = true;
    }
    foreach (array_keys($mapNew) as $k) {
        $todosKey[$k] = true;
    }
    $eliminados = array();
    $agregados = array();
    $sinCambio = array();
    foreach (array_keys($todosKey) as $k) {
        $ol = isset($mapOld[$k]) ? $mapOld[$k] : array();
        $nw = isset($mapNew[$k]) ? $mapNew[$k] : array();
        $oc = count($ol);
        $nc = count($nw);
        $comun = ($oc < $nc) ? $oc : $nc;
        for ($i = 0; $i < $comun; $i++) {
            if (isset($nw[$i])) {
                $sinCambio[] = $nw[$i];
            }
        }
        for ($i = $comun; $i < $oc; $i++) {
            if (isset($ol[$i])) {
                $eliminados[] = $ol[$i];
            }
        }
        for ($i = $comun; $i < $nc; $i++) {
            if (isset($nw[$i])) {
                $agregados[] = $nw[$i];
            }
        }
    }
    return array(
        'agregados' => $agregados,
        'eliminados' => $eliminados,
        'sin_cambio' => $sinCambio
    );
}

/**
 * Carga el evento con datos del creador/empresa (misma forma que notificaciones instantáneas).
 */
function agendaCargarEventoParaNotif($db, $eventId) {
    try {
        $stmt = $db->prepare("
            SELECT e.*,
                   u.correo as creador_correo,
                   u.nombre as creador_nombre,
                   u.apellido as creador_apellido,
                   u.nombre_usuario as creador_usuario,
                   u.telefono AS creador_telefono,
                   emp.nombre_empresa
            FROM eventos e
            JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON e.empresa_id = emp.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $stmt->execute(array(':id' => $eventId));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Correo a filas concretas de invitado (misma plantilla; registrado o cancelado).
 */
function agendaEnviarCorreoAFilasInvitado($db, $eventId, $rows, $tipo) {
    $event = agendaCargarEventoParaNotif($db, $eventId);
    if (!$event) {
        return array('success' => false, 'error' => 'No se encontró el evento para enviar correo.');
    }
    if (!is_array($rows) || count($rows) === 0) {
        return array('success' => false, 'error' => 'Sin destinatarios.');
    }
    $vistos = array();
    $ok = 0;
    $ultimoError = '';
    foreach ($rows as $r) {
        $correo = isset($r['correo']) ? trim((string) $r['correo']) : '';
        if ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $k = strtolower($correo);
        if (isset($vistos[$k])) {
            continue;
        }
        $vistos[$k] = true;
        $sub = ($tipo === 'cancelado') ? 'cancelado' : 'registrado';
        $rMail = sendInternalEmail(
            $correo,
            "Agendamiento " . $sub . ": " . (isset($event['nombre_evento']) ? $event['nombre_evento'] : '') ,
            $event,
            null,
            $tipo
        );
        if (isset($rMail['success']) && $rMail['success']) {
            $ok++;
        } else {
            $ultimoError = isset($rMail['error']) ? $rMail['error'] : 'Error al enviar.';
        }
    }
    if ($ok > 0) {
        return array('success' => true, 'error' => $ultimoError);
    }
    return array('success' => false, 'error' => $ultimoError !== '' ? $ultimoError : 'No hay correos válidos entre los contactos indicados.');
}

/**
 * WhatsApp a filas de invitado (no incluye creador salvo $incluirCreador).
 */
function agendaEnviarWhatsappAFilasInvitado($db, $event, $rows, $tipo, $incluirCreador, $updateChanges) {
    if (!$event || !is_array($rows)) {
        return array('success' => false, 'error' => 'Datos incompletos para WhatsApp.');
    }
    $destinos = array();
    $nombresPorTelefono = array();
    if ($incluirCreador) {
        $creadorTelefono = normalizarNumeroWhatsapp(isset($event['creador_telefono']) ? $event['creador_telefono'] : '');
        if ($creadorTelefono !== '') {
            $destinos[] = $creadorTelefono;
            $n = trim((string) (isset($event['creador_nombre']) ? $event['creador_nombre'] : '') . ' ' . (isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
            $nombresPorTelefono[$creadorTelefono] = $n;
        }
    }
    foreach ($rows as $r) {
        $tel = normalizarNumeroWhatsapp(isset($r['telefono']) ? $r['telefono'] : '');
        if ($tel === '' || in_array($tel, $destinos, true)) {
            continue;
        }
        $destinos[] = $tel;
        $nombresPorTelefono[$tel] = isset($r['nombre']) ? trim((string) $r['nombre']) : '';
    }
    if (count($destinos) === 0) {
        return array('success' => false, 'error' => 'No hay numeros de WhatsApp validos.');
    }
    $okCount = 0;
    $fallos = array();
    foreach ($destinos as $numero) {
        $destinatarioNombre = isset($nombresPorTelefono[$numero]) ? $nombresPorTelefono[$numero] : '';
        $eventForMsg = $event;
        if ($tipo === 'actualizado' && is_array($updateChanges) && count($updateChanges) > 0) {
            $eventForMsg['_wa_update_changes'] = $updateChanges;
        }
        $mensaje = buildWhatsAppInviteMessage($eventForMsg, $destinatarioNombre, $tipo);
        $res = enviarWhatsappTexto($numero, $mensaje);
        if (isset($res['success']) && $res['success']) {
            $okCount++;
            incrementWhatsAppCounter($db, $event['empresa_id'], $event['usuario_id']);
        } else {
            $fallos[] = $numero;
        }
    }
    if ($okCount > 0) {
        return array('success' => true, 'error' => count($fallos) > 0 ? 'Algunos numeros fallaron: ' . implode(', ', $fallos) : '');
    }
    return array('success' => false, 'error' => 'No se pudo enviar WhatsApp a los destinos.');
}

/**
 * Recolecta correos (válidos) de filas de invitado.
 */
function agendaCorreosEnFilas($rows) {
    $out = array();
    if (!is_array($rows)) {
        return $out;
    }
    foreach ($rows as $r) {
        $c = isset($r['correo']) ? trim((string) $r['correo']) : '';
        if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL) && !in_array($c, $out, true)) {
            $out[] = $c;
        }
    }
    return $out;
}

/**
 * "Actualizado" solo a creador + invitados que no se agregaron en esta edición.
 */
function agendaEnviarActualizadoCoreSinInvitadosNuevos($db, $eventId, $filasInvitadosSinCambio, $updateChanges) {
    $event = agendaCargarEventoParaNotif($db, $eventId);
    if (!$event) {
        return array('email' => array('success' => false, 'error' => 'Evento no encontrado.'), 'wa' => array('success' => false, 'error' => ''));
    }
    $creadorCorreo = trim((string) (isset($event['creador_correo']) ? $event['creador_correo'] : ''));
    $correos = array();
    if (filter_var($creadorCorreo, FILTER_VALIDATE_EMAIL)) {
        $correos[] = $creadorCorreo;
    }
    $extra = agendaCorreosEnFilas($filasInvitadosSinCambio);
    foreach ($extra as $c) {
        if (!in_array($c, $correos, true)) {
            $correos[] = $c;
        }
    }
    if (count($correos) === 0) {
        $emailRes = array('success' => false, 'error' => 'No hay correos válidos para notificación de actualización.');
    } else {
        $primary = $correos[0];
        $cc = array();
        for ($i = 1; $i < count($correos); $i++) {
            $cc[] = $correos[$i];
        }
        $subjectAction = 'actualizado';
        $emailRes = sendInternalEmail(
            $primary,
            "Agendamiento " . $subjectAction . ": " . (isset($event['nombre_evento']) ? $event['nombre_evento'] : ''),
            $event,
            $cc,
            'actualizado'
        );
    }
    $waRes = agendaEnviarWhatsappACreadorEInvitados($db, $event, is_array($filasInvitadosSinCambio) ? $filasInvitadosSinCambio : array(), $updateChanges);
    return array('email' => $emailRes, 'wa' => $waRes);
}

/**
 * WhatsApp "actualizado" a creador + teléfonos de invitados (filas) sin otra lógica.
 */
function agendaEnviarWhatsappACreadorEInvitados($db, $event, $filasInvitados, $updateChanges) {
    $rows = is_array($filasInvitados) ? $filasInvitados : array();
    return agendaEnviarWhatsappAFilasInvitado($db, $event, $rows, 'actualizado', true, $updateChanges);
}

/**
 * Tras un UPDATE: envíos a invitados añadidos (registrado), eliminados (cancelado) y, si aplica, actualizado a quienes ya estaban.
 *
 * @return array email_sent, email_error, whatsapp_sent, whatsapp_error, instant_notify_skipped
 */
function agendaProcesarNotificacionesUpdate($db, $eventId, $envioInstantaneoCore, $diffInvitado, $updateChanges) {
    $emailSent = false;
    $emailError = '';
    $waSent = false;
    $waError = '';

    if (!is_array($diffInvitado)) {
        $diffInvitado = array('agregados' => array(), 'eliminados' => array(), 'sin_cambio' => array());
    }
    $eliminados = isset($diffInvitado['eliminados']) ? $diffInvitado['eliminados'] : array();
    $agregados = isset($diffInvitado['agregados']) ? $diffInvitado['agregados'] : array();
    $sinCambio = isset($diffInvitado['sin_cambio']) ? $diffInvitado['sin_cambio'] : array();
    $hayCambioInvitados = (count($eliminados) > 0 || count($agregados) > 0);

    $evForWa = agendaCargarEventoParaNotif($db, $eventId);

    if (count($eliminados) > 0) {
        $eRes = agendaEnviarCorreoAFilasInvitado($db, $eventId, $eliminados, 'cancelado');
        if (isset($eRes['success']) && $eRes['success']) {
            $emailSent = true;
        } else {
            $emailError = isset($eRes['error']) ? $eRes['error'] : 'Error envío cancelación (correo).';
        }
        if ($evForWa) {
            $wRes = agendaEnviarWhatsappAFilasInvitado($db, $evForWa, $eliminados, 'cancelado', false, array());
            if (isset($wRes['success']) && $wRes['success']) {
                $waSent = true;
            } else {
                $waError = isset($wRes['error']) ? $wRes['error'] : '';
            }
        }
    }

    if (count($agregados) > 0) {
        $eRes2 = agendaEnviarCorreoAFilasInvitado($db, $eventId, $agregados, 'registrado');
        if (isset($eRes2['success']) && $eRes2['success']) {
            $emailSent = true;
        } elseif ($emailError === '' && isset($eRes2['error'])) {
            $emailError = $eRes2['error'];
        }
        if ($evForWa) {
            $wRes2 = agendaEnviarWhatsappAFilasInvitado($db, $evForWa, $agregados, 'registrado', false, array());
            if (isset($wRes2['success']) && $wRes2['success']) {
                $waSent = true;
            } elseif ($waError === '' && isset($wRes2['error'])) {
                $waError = $wRes2['error'];
            }
        }
    }

    if ($envioInstantaneoCore) {
        if ($hayCambioInvitados) {
            $r = agendaEnviarActualizadoCoreSinInvitadosNuevos($db, $eventId, $sinCambio, $updateChanges);
            $eR = isset($r['email']) ? $r['email'] : array();
            if (isset($eR['success']) && $eR['success']) {
                $emailSent = true;
            } elseif ($emailError === '' && isset($eR['error'])) {
                $emailError = $eR['error'];
            }
            $wR = isset($r['wa']) ? $r['wa'] : array();
            if (isset($wR['success']) && $wR['success']) {
                $waSent = true;
            } elseif ($waError === '' && isset($wR['error'])) {
                $waError = $wR['error'];
            }
        } else {
            $er = sendInstantEventEmails($db, $eventId, 'actualizado');
            if (isset($er['success']) && $er['success']) {
                $emailSent = true;
            } else {
                if ($emailError === '') {
                    $emailError = isset($er['error']) ? $er['error'] : '';
                }
            }
            $wr = sendInstantWhatsAppInvites($db, $eventId, 'actualizado', $updateChanges);
            if (isset($wr['success']) && $wr['success']) {
                $waSent = true;
            } else {
                if ($waError === '') {
                    $waError = isset($wr['error']) ? $wr['error'] : '';
                }
            }
        }
    }

    $skipped = (!$envioInstantaneoCore) && (count($eliminados) === 0) && (count($agregados) === 0);

    return array(
        'email_sent' => $emailSent,
        'email_error' => $emailError,
        'whatsapp_sent' => $waSent,
        'whatsapp_error' => $waError,
        'instant_notify_skipped' => $skipped
    );
}

/**
 * Algunos navegadores envian type=time como HH:MM:SS; el backend validaba solo HH:MM
 * y buildEventTimestamp fallaba silenciosamente al crear notificaciones.
 */
function normalizeHoraServidor($hora) {
    $hora = trim((string) $hora);
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $hora)) {
        return substr($hora, 0, 5);
    }
    return $hora;
}

function buildEventTimestamp($fecha, $hora) {
    $fecha = trim((string) $fecha);
    $hora = normalizeHoraServidor(trim((string) $hora));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return false;
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $hora)) {
        return false;
    }

    $tzName = defined('APP_TIMEZONE') ? APP_TIMEZONE : 'America/Santiago';
    $tz = null;
    try {
        $tz = new DateTimeZone($tzName);
    } catch (Exception $e) {
        try {
            $tz = new DateTimeZone('America/Santiago');
        } catch (Exception $e2) {
            return false;
        }
    }

    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $fecha . ' ' . $hora . ':00', $tz);
    if (!$dt) {
        return false;
    }
    return (int) $dt->getTimestamp();
}

/** Segundos: solape cercano ±1 hora (no incluye igualdad horaria exacta, que va aparte). */
function agendaVentanaProximidadSegundos() {
    return 3600;
}

/** Campo opcional usuario_vinculado_id en evento_invitados (ejecutar ALTER en MySQL si quieres persistir el vínculo). */
function eventoInvitadosUsuarioColumnExists($db) {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        $st = $db->query("SHOW COLUMNS FROM evento_invitados LIKE 'usuario_vinculado_id'");
        $cache = ($st && $st->fetch()) ? true : false;
    } catch (Exception $e) {
        $cache = false;
    }
    return $cache;
}

function agendaNombreCompletoUsuario($nombre, $apellido) {
    $n = trim((string) $nombre);
    $a = trim((string) $apellido);
    $t = $n;
    if ($a !== '') {
        $t = ($t === '') ? $a : ($t . ' ' . $a);
    }
    return trim($t);
}

/**
 * ID de usuarios internos vinculados en filas de invitados (parseInvitadosFromPost).
 */
function agendaInvitadosIdsInternosUnicos($invitados) {
    $out = array();
    if (!is_array($invitados)) {
        return $out;
    }
    foreach ($invitados as $row) {
        if (!is_array($row)) {
            continue;
        }
        $uid = 0;
        if (isset($row['usuario_vinculado_id'])) {
            $uid = (int) $row['usuario_vinculado_id'];
        }
        if ($uid <= 0 && isset($row['usuario_id'])) {
            $uid = (int) $row['usuario_id'];
        }
        if ($uid > 0) {
            $out[$uid] = $uid;
        }
    }
    return array_values($out);
}

/**
 * Comprueba que el usuario interno exista, esté activo y pertenezca a la empresa.
 */
function agendaObtenerUsuarioEmpresaActivo($db, $usuarioId, $empresaId) {
    $st = $db->prepare("
        SELECT u.id, u.nombre, u.apellido
        FROM usuarios u
        LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id
        WHERE u.id = :id AND u.empresa_id = :eid AND ud.usuario_id IS NULL
        LIMIT 1
    ");
    $st->execute(array(':id' => $usuarioId, ':eid' => $empresaId));
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ? $r : false;
}

/**
 * Formato H:i:s para mensajes (columna hora en eventos suele ser HH:MM).
 */
function agendaHoraParaDisplayHIS($horaDb) {
    $h = normalizeHoraServidor((string) $horaDb);
    if (preg_match('/^\d{2}:\d{2}$/', $h)) {
        return $h . ':00';
    }
    if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $h)) {
        return $h;
    }
    return $h;
}

/**
 * Valida citas del usuario creador (eventos.usuario_id) frente a fecha/hora propuesta.
 *
 * @return array ok(tipo), mensaje, payload para JSON (overlap_kind, etc.)
 */
function agendaValidarOcupacionUsuarioCreador($db, $empresaId, $usuarioInternoId, $fecha, $hora, $confirmadoSolapeProximo, $excludeEventId) {
    $result = array('ok' => true, 'mensaje' => '', 'tipo' => 'ok', 'payload' => array());

    $urow = agendaObtenerUsuarioEmpresaActivo($db, $usuarioInternoId, $empresaId);
    if ($urow === false) {
        $result['ok'] = false;
        $result['tipo'] = 'invalid_user';
        $result['mensaje'] = 'El usuario interno seleccionado no pertenece a tu empresa o no está activo.';
        return $result;
    }

    $nombreCompleto = agendaNombreCompletoUsuario(isset($urow['nombre']) ? $urow['nombre'] : '', isset($urow['apellido']) ? $urow['apellido'] : '');
    if ($nombreCompleto === '') {
        $nombreCompleto = 'Usuario #' . $usuarioInternoId;
    }

    $tsNuevo = buildEventTimestamp($fecha, $hora);
    if ($tsNuevo === false) {
        $result['ok'] = false;
        $result['tipo'] = 'fecha_hora_invalida';
        $result['mensaje'] = 'Fecha u hora no válidas para validar disponibilidad.';
        return $result;
    }

    $sql = "
        SELECT id, fecha, hora
        FROM eventos
        WHERE empresa_id = :eid AND usuario_id = :uid AND estado = 'activo'
    ";
    $params = array(':eid' => $empresaId, ':uid' => $usuarioInternoId);
    if ($excludeEventId !== null && (int) $excludeEventId > 0) {
        $sql .= ' AND id != :exclude_id';
        $params[':exclude_id'] = (int) $excludeEventId;
    }
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $result['ok'] = false;
        $result['tipo'] = 'db_error';
        $result['mensaje'] = 'Error al comprobar la agenda del colaborador.';
        return $result;
    }

    $exactoEv = false;
    $cercanoEv = false;
    $minDiffProx = agendaVentanaProximidadSegundos() + 1;

    foreach ($rows as $ev) {
        $fEv = isset($ev['fecha']) ? (string) $ev['fecha'] : '';
        $hEvNorm = normalizeHoraServidor(isset($ev['hora']) ? $ev['hora'] : '');
        $hPed = normalizeHoraServidor($hora);

        if ($fEv === $fecha && $hPed === $hEvNorm) {
            $exactoEv = $ev;
            break;
        }

        $tsEv = buildEventTimestamp($fEv, isset($ev['hora']) ? $ev['hora'] : '00:00');
        if ($tsEv === false) {
            continue;
        }

        $diff = abs((int) $tsNuevo - (int) $tsEv);
        if ($diff > 0 && $diff <= agendaVentanaProximidadSegundos()) {
            if ($diff < $minDiffProx) {
                $minDiffProx = $diff;
                $cercanoEv = $ev;
            }
        }
    }

    if ($exactoEv !== false) {
        $result['ok'] = false;
        $result['tipo'] = 'exacto';
        $result['mensaje'] = 'No se puede agendar: ' . $nombreCompleto . ' ya tiene un agendamiento el mismo día a la misma hora.';
        $result['payload'] = array(
            'overlap_kind' => 'exacto',
            'invitado_nombre_completo' => $nombreCompleto,
            'conflicto_fecha' => isset($exactoEv['fecha']) ? $exactoEv['fecha'] : '',
            'conflicto_hora' => isset($exactoEv['hora']) ? $exactoEv['hora'] : ''
        );
        return $result;
    }

    if ($cercanoEv !== false) {
        $fFmt = isset($cercanoEv['fecha']) ? $cercanoEv['fecha'] : $fecha;
        $dtFmt = false;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fFmt)) {
            $dtFmt = DateTime::createFromFormat('Y-m-d', $fFmt);
        }
        $fechaDmY = $fFmt;
        if ($dtFmt instanceof DateTime) {
            $fechaDmY = $dtFmt->format('d-m-Y');
        }

        $horaHis = agendaHoraParaDisplayHIS(isset($cercanoEv['hora']) ? $cercanoEv['hora'] : '');
        $result['mensaje'] = $nombreCompleto . ' tiene un agendamiento cercano el ' . $fechaDmY . ' a las ' . $horaHis . '.';
        if (!$confirmadoSolapeProximo) {
            $result['ok'] = false;
            $result['tipo'] = 'cercano';
            $result['payload'] = array(
                'overlap_kind' => 'cercano',
                'requiere_confirmacion' => true,
                'invitado_nombre_completo' => $nombreCompleto,
                'conflicto_fecha_dmy' => $fechaDmY,
                'conflicto_hora_his' => $horaHis
            );
            return $result;
        }
    }

    return $result;
}

/**
 * Ejecuta la validación para todos los invitados internos de la lista.
 */
function agendaValidarInvitadosInternosTodos($db, $empresaId, $invitados, $fecha, $hora, $confirmadoSolapeProximo, $excludeEventId) {
    $ids = agendaInvitadosIdsInternosUnicos($invitados);
    if (count($ids) === 0) {
        return array('ok' => true, 'mensaje' => '', 'tipo' => 'ok', 'payload' => array());
    }

    foreach ($ids as $uid) {
        $v = agendaValidarOcupacionUsuarioCreador($db, $empresaId, (int) $uid, $fecha, $hora, $confirmadoSolapeProximo, $excludeEventId);
        if (!$v['ok']) {
            return $v;
        }
    }

    return array('ok' => true, 'mensaje' => '', 'tipo' => 'ok', 'payload' => array());
}

// ==========================================
// HELPER: Send instant emails (Creator + Clients)
// ==========================================
function sendInstantEventEmails($db, $eventId, $tipo = 'registrado') {
    try {
        $stmt = $db->prepare("
            SELECT e.*,
                   u.correo as creador_correo,
                   u.nombre as creador_nombre,
                   u.apellido as creador_apellido,
                   u.nombre_usuario as creador_usuario,
                   emp.nombre_empresa
            FROM eventos e
            JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON e.empresa_id = emp.id
            WHERE e.id = :id
        ");
        $stmt->execute(array(':id' => $eventId));
        $event = $stmt->fetch();

        if (!$event) {
            return array('success' => false, 'error' => 'No se encontró el evento para enviar correo.');
        }

        $mainRecipient = trim((string) $event['creador_correo']);
        $copyRecipients = parseEmailList(isset($event['cliente_correo']) ? $event['cliente_correo'] : '');

        // Armar lista final de destinatarios válidos:
        // - primero el creador si su correo es válido
        // - luego los correos de copia válidos
        $finalRecipients = array();
        if (filter_var($mainRecipient, FILTER_VALIDATE_EMAIL)) {
            $finalRecipients[] = $mainRecipient;
        }
        foreach ($copyRecipients as $cc) {
            if (!in_array($cc, $finalRecipients, true)) {
                $finalRecipients[] = $cc;
            }
        }

        if (count($finalRecipients) === 0) {
            return array('success' => false, 'error' => 'No hay correos válidos para enviar notificación.');
        }

        // Enviar al primero como principal y al resto como copia
        $primaryRecipient = $finalRecipients[0];
        $finalCcs = array();
        for ($i = 1; $i < count($finalRecipients); $i++) {
            $finalCcs[] = $finalRecipients[$i];
        }

        $subjectAction = ($tipo === 'actualizado') ? 'actualizado' : 'registrado';
        $resMail = sendInternalEmail($primaryRecipient, "Agendamiento " . $subjectAction . ": " . $event['nombre_evento'], $event, $finalCcs, $tipo);
        if (isset($resMail['success']) && $resMail['success'] && isset($event['empresa_id'])) {
            $origen = 'evento_instantaneo_' . (($tipo === 'cancelado') ? 'cancelado' : (($tipo === 'actualizado') ? 'actualizado' : 'registrado'));
            mensajes_envio_log_insert($db, 'correo', 1, $origen, (int) $event['empresa_id']);
        }
        return $resMail;

    } catch (PDOException $e) {
        error_log("Instant email error: " . $e->getMessage());
        return array('success' => false, 'error' => 'Error al preparar envío de correo.');
    }
}

function sendInternalEmail($to, $subject, $event, $copyRecipients = null, $tipo = 'registrado') {
    if ($copyRecipients === null) {
        $copyRecipients = array();
    }

    // Definir variables para el template
    $fechaFmt = date('d/m/Y', strtotime($event['fecha']));
    $hora = $event['hora'];
    $nombre = htmlspecialchars($event['nombre_evento']);
    $desc = htmlspecialchars($event['descripcion']);
    $empresa = htmlspecialchars($event['nombre_empresa']);
    $link = $event['meeting_link'];
    $meetingType = isset($event['meeting_type']) ? strtolower((string) $event['meeting_type']) : '';
    $meetingLabel = 'reunión virtual';
    $joinButtonColor = '#4F6DF5';
    $linkHelpText = 'El enlace contiene los datos de acceso.';
    if ($meetingType === 'zoom') {
        $meetingLabel = 'reunión de Zoom';
        $joinButtonColor = '#2D8CFF';
        $linkHelpText = 'ID de reunión disponible en el link.';
    } elseif ($meetingType === 'google_meet') {
        $meetingLabel = 'reunión de Google Meet';
        $joinButtonColor = '#0F9D58';
        $linkHelpText = 'Accede con tu cuenta de Google desde el enlace.';
    }
    $creadorNombre = trim((string) (isset($event['creador_nombre']) ? $event['creador_nombre'] : ''));
    $creadorApellido = trim((string) (isset($event['creador_apellido']) ? $event['creador_apellido'] : ''));
    $creadorUsuario = trim((string) (isset($event['creador_usuario']) ? $event['creador_usuario'] : ''));
    $creadorTexto = trim($creadorNombre . ' ' . $creadorApellido);
    if ($creadorTexto === '') {
        $creadorTexto = $creadorUsuario !== '' ? $creadorUsuario : 'Usuario del sistema';
    }
    $sistema = defined('SITE_NAME') ? SITE_NAME : 'Agendamiento';

    if ($tipo === 'cancelado') {
        $tituloCorreo = 'Agendamiento cancelado';
    } else {
        $tituloCorreo = ($tipo === 'actualizado') ? '¡Agendamiento actualizado!' : '¡Agendado con éxito!';
    }
    $accionTexto = ($tipo === 'actualizado') ? 'actualizó' : 'creó';

    if ($tipo === 'cancelado') {
        $body = "
    <!DOCTYPE html>
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Inter, Arial, sans-serif; background: #F4F6FB; padding: 40px 20px;'>
        <div style='max-width: 500px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);'>
            <h1 style='color: #E11D48; font-size: 22px; text-align: center;'>" . $tituloCorreo . "</h1>
            <p style='text-align: center; color: #8E92A8; margin-bottom: 30px;'>$empresa</p>
            <p style='color: #5A5F7A; margin-bottom: 20px; text-align: center;'>Se ha <strong>cancelado</strong> tu participación o el agendamiento asociado al siguiente evento (ya no aplica la reunión para ti con estos datos):</p>
            <div style='background: #FEF2F2; border-radius: 12px; padding: 24px; margin-bottom: 24px; border: 1px solid #FECACA;'>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>👤 <strong>Organizador:</strong> " . htmlspecialchars($creadorTexto) . "</p>
                <h2 style='margin: 0 0 12px; color: #1A1D2E; font-size: 18px;'>$nombre</h2>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>📅 <strong>Fecha prevista:</strong> $fechaFmt</p>
                <p style='margin: 0; color: #5A5F7A;'>🕐 <strong>Hora prevista:</strong> $hora</p>
            </div>
            <p style='text-align: center; color: #8E92A8; font-size: 13px; margin-bottom: 6px;'>Este correo fue enviado desde <strong>" . htmlspecialchars($sistema) . "</strong>.</p>
            <p style='text-align: center; color: #8E92A8; font-size: 12px; margin: 0;'>No responder este correo. Mensaje generado automáticamente.</p>
        </div>
    </body>
    </html>";
    } else {
    $body = "
    <!DOCTYPE html>
    <html>
    <head><meta charset='UTF-8'></head>
    <body style='font-family: Inter, Arial, sans-serif; background: #F4F6FB; padding: 40px 20px;'>
        <div style='max-width: 500px; margin: 0 auto; background: #fff; border-radius: 16px; padding: 40px; box-shadow: 0 4px 20px rgba(0,0,0,0.06);'>
            <h1 style='color: #4F6DF5; font-size: 22px; text-align: center;'>" . $tituloCorreo . "</h1>
            <p style='text-align: center; color: #8E92A8; margin-bottom: 30px;'>$empresa</p>
            
            <div style='background: #F8F9FE; border-radius: 12px; padding: 24px; margin-bottom: 24px;'>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>👤 <strong>Usuario que " . $accionTexto . ":</strong> " . htmlspecialchars($creadorTexto) . "</p>
                <h2 style='margin: 0 0 12px; color: #1A1D2E; font-size: 18px;'>$nombre</h2>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>📅 <strong>Fecha:</strong> $fechaFmt</p>
                <p style='margin: 0 0 8px; color: #5A5F7A;'>🕐 <strong>Hora:</strong> $hora</p>
                " . ($desc ? "<p style='margin: 12px 0 0; color: #8E92A8; font-size: 14px; border-top: 1px solid #E2E5F0; padding-top: 12px;'>$desc</p>" : "") . "
                
                " . ($link ? "
                <div style='margin-top: 20px; padding-top: 20px; border-top: 2px dashed #E2E5F0; text-align: center;'>
                    <p style='margin-bottom: 15px; color: #1A1D2E; font-weight: 600;'>Únete a la " . htmlspecialchars($meetingLabel, ENT_QUOTES, 'UTF-8') . ":</p>
                    <a href='$link' style='display: inline-block; background: " . $joinButtonColor . "; color: #fff; padding: 12px 25px; border-radius: 8px; text-decoration: none; font-weight: bold;'>Unirse a la Reunión</a>
                    <p style='margin-top: 10px; font-size: 12px; color: #8E92A8;'>" . htmlspecialchars($linkHelpText, ENT_QUOTES, 'UTF-8') . "</p>
                </div>" : "") . "
            </div>
            
            <p style='text-align: center; color: #8E92A8; font-size: 13px; margin-bottom: 6px;'>Este correo fue enviado desde <strong>" . htmlspecialchars($sistema) . "</strong>.</p>
            <p style='text-align: center; color: #8E92A8; font-size: 12px; margin: 0;'>No responder este correo. Mensaje generado automáticamente.</p>
        </div>
    </body>
    </html>";
    }

    return sendEmailHandcrafted($to, $subject, $body, $copyRecipients);
}

function sendEmailHandcrafted($to, $subject, $body, $copyRecipients = null) {
    if ($copyRecipients === null) {
        $copyRecipients = array();
    }

    if (empty(SMTP_HOST) || empty(SMTP_USER)) {
        // Fallback 1: mailer legacy de la carpeta librerias
        $legacyResult = sendEmailWithLegacyMailer($to, $subject, $body, $copyRecipients);
        if ($legacyResult['success']) {
            return $legacyResult;
        }

        // Fallback 2: mail() nativo
        $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">\r\n";
        if (count($copyRecipients) > 0) {
            $headers .= "Cc: " . implode(',', $copyRecipients) . "\r\n";
        }
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        if (@mail($to, $subject, $body, $headers)) {
            return array('success' => true, 'error' => '');
        }
        return array('success' => false, 'error' => 'No hay SMTP configurado y falló el envío de correo.');
    }

    require_once __DIR__ . '/../helpers/mail_vendor.php';
    if (agendly_composer_autoload()) {
        $vendorResult = agendly_send_email_via_vendor($to, $subject, $body, $copyRecipients);
        if ($vendorResult['success']) {
            return $vendorResult;
        }
        error_log('Instant email PHPMailer error: ' . $vendorResult['error']);
    }
    
    // Fallback si no existe PHPMailer en vendor
    $legacyResult = sendEmailWithLegacyMailer($to, $subject, $body, $copyRecipients);
    if ($legacyResult['success']) {
        return $legacyResult;
    }

    $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">\r\n";
    if (count($copyRecipients) > 0) {
        $headers .= "Cc: " . implode(',', $copyRecipients) . "\r\n";
    }
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    if (@mail($to, $subject, $body, $headers)) {
        return array('success' => true, 'error' => '');
    }
    return array('success' => false, 'error' => 'No se encontró PHPMailer en vendor ni funcionó el fallback.');
}

function parseEmailList($rawEmails) {
    $result = array();
    $items = explode(',', (string) $rawEmails);
    foreach ($items as $item) {
        $email = trim($item);
        if ($email === '') {
            continue;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $result[] = $email;
        }
    }
    return array_values(array_unique($result));
}

function sendEmailWithLegacyMailer($to, $subject, $body, $copyRecipients) {
    $legacyOutputStarted = true;
    ob_start();

    $correoDir = dirname(__FILE__) . '/../../librerias/correo';
    $classPhpMailer = $correoDir . '/class.phpmailer.php';
    $classSmtp = $correoDir . '/class.smtp.php';
    $functionsMail = $correoDir . '/fns_mail.php';

    if (!file_exists($classPhpMailer) || !file_exists($classSmtp) || !file_exists($functionsMail)) {
        if ($legacyOutputStarted) {
            ob_end_clean();
        }
        return array('success' => false, 'error' => 'No se encontró mailer legacy en librerias/correo.');
    }

    try {
        if (!class_exists('PHPMailer')) {
            require_once $classSmtp;
            require_once $classPhpMailer;
        }
        require_once $functionsMail;
    } catch (Exception $e) {
        if ($legacyOutputStarted) {
            ob_end_clean();
        }
        return array('success' => false, 'error' => 'Error cargando librerías de correo.');
    }

    if (!function_exists('enviar_mail')) {
        if ($legacyOutputStarted) {
            ob_end_clean();
        }
        return array('success' => false, 'error' => 'No está disponible la función enviar_mail().');
    }

    $destinatarios = array();
    $destinatarios['Principal'] = $to;
    foreach ($copyRecipients as $idx => $ccEmail) {
        $destinatarios['Copia ' . ($idx + 1)] = $ccEmail;
    }

    $fromEmail = '';
    if (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') {
        $fromEmail = trim((string) SMTP_FROM);
    } elseif (defined('SMTP_USER') && trim((string) SMTP_USER) !== '') {
        $fromEmail = trim((string) SMTP_USER);
    }
    if ($fromEmail === '') {
        $fromEmail = 'agendamiento@bddcomando.net';
    }

    $de = array();
    $de[defined('SITE_NAME') ? SITE_NAME : 'Sistema'] = $fromEmail;

    $subjectLegacy = normalizeEmailSubject($subject);
    $ok = enviar_mail($de, $destinatarios, $subjectLegacy, $body);
    if ($legacyOutputStarted) {
        ob_end_clean();
    }
    if ($ok) {
        return array('success' => true, 'error' => '');
    }

    return array('success' => false, 'error' => 'Fallo el envío con librerias/correo.');
}

function normalizeEmailSubject($subject) {
    $subject = (string) $subject;

    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    }

    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

function eventoInvitadosTableExists($db) {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        $st = $db->query("SHOW TABLES LIKE 'evento_invitados'");
        $cache = ($st && $st->fetch()) ? true : false;
    } catch (Exception $e) {
        $cache = false;
    }
    return $cache;
}

function parseInvitadosFromPost() {
    $raw = isset($_POST['invitados_json']) ? (string) $_POST['invitados_json'] : '';
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = array();
    }
    $out = array();
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $nombre = sanitize(isset($row['nombre']) ? $row['nombre'] : '');
        $telefono = isset($row['telefono']) ? preg_replace('/[^0-9]/', '', (string) $row['telefono']) : '';
        $correo = sanitize(isset($row['correo']) ? $row['correo'] : '');
        $nombre = trim((string) $nombre);
        $correo = trim((string) $correo);
        $uvId = 0;
        if (isset($row['usuario_vinculado_id'])) {
            $uvId = (int) $row['usuario_vinculado_id'];
        }
        if ($uvId <= 0 && isset($row['usuario_id'])) {
            $uvId = (int) $row['usuario_id'];
        }
        if ($nombre === '' && $telefono === '' && $correo === '' && $uvId <= 0) {
            continue;
        }
        $fila = array('nombre' => $nombre, 'telefono' => $telefono, 'correo' => $correo);
        if ($uvId > 0) {
            $fila['usuario_vinculado_id'] = $uvId;
        }
        $out[] = $fila;
    }
    if (count($out) === 0) {
        $n = sanitize(isset($_POST['invitado_nombre']) ? $_POST['invitado_nombre'] : '');
        $t = isset($_POST['invitado_telefono']) ? preg_replace('/[^0-9]/', '', (string) $_POST['invitado_telefono']) : '';
        $c = sanitize(isset($_POST['invitado_correo']) ? $_POST['invitado_correo'] : '');
        $n = trim((string) $n);
        $c = trim((string) $c);
        if ($n !== '' || $t !== '' || $c !== '') {
            $out[] = array('nombre' => $n, 'telefono' => $t, 'correo' => $c);
        }
    }
    return $out;
}

function buildClienteCorreoFromInvitados($invitados) {
    $emails = array();
    foreach ($invitados as $row) {
        $c = isset($row['correo']) ? trim((string) $row['correo']) : '';
        if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL)) {
            if (!in_array($c, $emails, true)) {
                $emails[] = $c;
            }
        }
    }
    return implode(', ', $emails);
}

function firstLegacyInvitadoFields($invitados) {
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

function replaceEventoInvitados($db, $eventId, $invitados) {
    if (!eventoInvitadosTableExists($db)) {
        return;
    }
    try {
        $stmt = $db->prepare("DELETE FROM evento_invitados WHERE evento_id = :eid");
        $stmt->execute(array(':eid' => $eventId));
        if (!is_array($invitados) || count($invitados) === 0) {
            return;
        }
        $hasUv = eventoInvitadosUsuarioColumnExists($db);
        if ($hasUv) {
            $ins = $db->prepare("
                INSERT INTO evento_invitados (evento_id, nombre, telefono, correo, usuario_vinculado_id, created_at)
                VALUES (:eid, :nom, :tel, :cor, :uv, NOW())
            ");
        } else {
            $ins = $db->prepare("
                INSERT INTO evento_invitados (evento_id, nombre, telefono, correo, created_at)
                VALUES (:eid, :nom, :tel, :cor, NOW())
            ");
        }
        foreach ($invitados as $row) {
            $uv = null;
            if (isset($row['usuario_vinculado_id']) && (int) $row['usuario_vinculado_id'] > 0) {
                $uv = (int) $row['usuario_vinculado_id'];
            }
            $params = array(
                ':eid' => $eventId,
                ':nom' => isset($row['nombre']) ? $row['nombre'] : '',
                ':tel' => isset($row['telefono']) ? $row['telefono'] : '',
                ':cor' => isset($row['correo']) ? $row['correo'] : ''
            );
            if ($hasUv) {
                $params[':uv'] = $uv;
                $ins->execute($params);
            } else {
                $ins->execute($params);
            }
        }
    } catch (Exception $e) {
        error_log('replaceEventoInvitados: ' . $e->getMessage());
    }
}

function getInvitadosForEventIds($db, $eventIds) {
    $map = array();
    if (!eventoInvitadosTableExists($db)) {
        return $map;
    }
    $ids = array();
    foreach ($eventIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);
    if (count($ids) === 0) {
        return $map;
    }
    $ph = array();
    $params = array();
    foreach ($ids as $i => $id) {
        $k = ':e' . $i;
        $ph[] = $k;
        $params[$k] = $id;
    }
    $cols = "id, evento_id, nombre, telefono, correo";
    if (eventoInvitadosUsuarioColumnExists($db)) {
        $cols .= ", usuario_vinculado_id";
    }
    $sql = "SELECT " . $cols . " FROM evento_invitados WHERE evento_id IN (" . implode(',', $ph) . ") ORDER BY evento_id ASC, id ASC";
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $eid = (int) $row['evento_id'];
            if (!isset($map[$eid])) {
                $map[$eid] = array();
            }
            $entry = array(
                'id' => $row['id'],
                'nombre' => $row['nombre'],
                'telefono' => $row['telefono'],
                'correo' => $row['correo']
            );
            if (array_key_exists('usuario_vinculado_id', $row) && (int) $row['usuario_vinculado_id'] > 0) {
                $entry['usuario_vinculado_id'] = (int) $row['usuario_vinculado_id'];
            }
            $map[$eid][] = $entry;
        }
    } catch (Exception $e) {
        error_log('getInvitadosForEventIds: ' . $e->getMessage());
    }
    return $map;
}

function eventoNotificacionesTableExists($db) {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    try {
        $st = $db->query("SHOW TABLES LIKE 'evento_notificaciones'");
        $cache = ($st && $st->fetch()) ? true : false;
    } catch (Exception $e) {
        $cache = false;
    }
    return $cache;
}

function parseNotificacionNumber($row, $keys, $defaultValue) {
    foreach ($keys as $k) {
        if (is_array($row) && array_key_exists($k, $row)) {
            return intval($row[$k]);
        }
    }
    return intval($defaultValue);
}

function parseNotificacionString($row, $keys, $defaultValue) {
    foreach ($keys as $k) {
        if (is_array($row) && array_key_exists($k, $row)) {
            return sanitize($row[$k]);
        }
    }
    return sanitize($defaultValue);
}

/**
 * Unifica canal (mayusculas, alias email/mail) para que coincida con createNotificationRecord y la columna tipo.
 */
function normalizeNotificacionCanal($canalRaw) {
    $c = strtolower(trim((string) $canalRaw));
    if ($c === 'email' || $c === 'e-mail' || $c === 'mail' || $c === 'correo electronico') {
        $c = 'correo';
    }
    if ($c === 'wa' || $c === 'whats') {
        $c = 'whatsapp';
    }
    if (!in_array($c, array('whatsapp', 'correo', 'ambos', 'ninguno'), true)) {
        return 'ambos';
    }
    return $c;
}

function parseNotificacionesFromPost() {
    $raw = isset($_POST['notificaciones_json']) ? (string) $_POST['notificaciones_json'] : '';
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = array();
    }
    $out = array();
    $seen = array();
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }

        // Compatibilidad: acepta formatos legacy/camelCase/snake_case.
        $horas = parseNotificacionNumber($row, array('horas_antes', 'horasAntes', 'horas'), 0);
        $minutos = parseNotificacionNumber($row, array('minutos_antes', 'minutosAntes', 'minutos'), 0);
        $canal = normalizeNotificacionCanal(parseNotificacionString($row, array('canal', 'tipo', 'channel'), 'ninguno'));

        if ($horas < 0) $horas = 0;
        if ($horas > 168) $horas = 168;
        if ($minutos < 0) $minutos = 0;
        if ($minutos > 59) $minutos = 59;

        if (($horas * 60) + $minutos <= 0) {
            continue;
        }

        // Evita duplicados exactos (misma ventana/canal) que generan envíos repetidos.
        $fingerprint = $horas . '|' . $minutos . '|' . $canal;
        if (isset($seen[$fingerprint])) {
            continue;
        }
        $seen[$fingerprint] = true;

        $out[] = array('horas_antes' => $horas, 'minutos_antes' => $minutos, 'canal' => $canal);
    }
    if (count($out) === 0) {
        $horas = intval(isset($_POST['notif_horas']) ? $_POST['notif_horas'] : 0);
        $minutos = intval(isset($_POST['notif_minutos']) ? $_POST['notif_minutos'] : 0);
        // Sin notif_canal en POST (fetch/FormData nuevo): asumir ambos; 'ninguno' omitiria filas aunque haya horas.
        $canal = normalizeNotificacionCanal(isset($_POST['notif_canal']) ? $_POST['notif_canal'] : 'ambos');
        if ($horas < 0) {
            $horas = 0;
        }
        if ($horas > 168) {
            $horas = 168;
        }
        if ($minutos < 0) {
            $minutos = 0;
        }
        if ($minutos > 59) {
            $minutos = 59;
        }
        if ((($horas * 60) + $minutos) > 0) {
            $out[] = array('horas_antes' => $horas, 'minutos_antes' => $minutos, 'canal' => $canal);
        }
    }
    return $out;
}

/**
 * Solo en alta de evento: si el cliente no envió ninguna ventana (lista vacía), programa en BD 1 h antes correo+WhatsApp.
 * El modal puede ir sin filas visibles; aquí solo se persisten las notificaciones para el cron.
 * En actualización no se usa: si el usuario borra todas las filas, no se reinyecta 1 h.
 * Si vienen notif_horas / notif_minutos por POST legacy con total > 0, se respetan.
 */
function agendaEnsureNotificacionesIfEmpty($notificaciones) {
    if (!is_array($notificaciones)) {
        $notificaciones = array();
    }
    if (count($notificaciones) > 0) {
        return $notificaciones;
    }
    $nh = intval(isset($_POST['notif_horas']) ? $_POST['notif_horas'] : 0);
    $nm = intval(isset($_POST['notif_minutos']) ? $_POST['notif_minutos'] : 0);
    if ($nh < 0) {
        $nh = 0;
    }
    if ($nh > 168) {
        $nh = 168;
    }
    if ($nm < 0) {
        $nm = 0;
    }
    if ($nm > 59) {
        $nm = 59;
    }
    $nc = normalizeNotificacionCanal(isset($_POST['notif_canal']) ? $_POST['notif_canal'] : 'ambos');
    if (($nh * 60) + $nm > 0) {
        return array(array('horas_antes' => $nh, 'minutos_antes' => $nm, 'canal' => $nc));
    }
    return array(array('horas_antes' => 1, 'minutos_antes' => 0, 'canal' => 'ambos'));
}

function replaceEventoNotificaciones($db, $eventId, $notificaciones) {
    if (!eventoNotificacionesTableExists($db)) {
        return;
    }
    try {
        $stmt = $db->prepare("DELETE FROM evento_notificaciones WHERE evento_id = :eid");
        $stmt->execute(array(':eid' => $eventId));
        if (!is_array($notificaciones) || count($notificaciones) === 0) {
            return;
        }
        $ins = $db->prepare("
            INSERT INTO evento_notificaciones (evento_id, horas_antes, minutos_antes, canal, created_at)
            VALUES (:eid, :h, :m, :c, NOW())
        ");
        foreach ($notificaciones as $row) {
            $ins->execute(array(
                ':eid' => $eventId,
                ':h' => isset($row['horas_antes']) ? $row['horas_antes'] : 1,
                ':m' => isset($row['minutos_antes']) ? $row['minutos_antes'] : 0,
                ':c' => isset($row['canal']) ? $row['canal'] : 'ambos'
            ));
        }
    } catch (Exception $e) {
        error_log('replaceEventoNotificaciones: ' . $e->getMessage());
    }
}

function getNotificacionesForEventIds($db, $eventIds) {
    $map = array();
    if (!eventoNotificacionesTableExists($db)) {
        return $map;
    }
    $ids = array();
    foreach ($eventIds as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);
    if (count($ids) === 0) {
        return $map;
    }
    $ph = array();
    $params = array();
    foreach ($ids as $i => $id) {
        $k = ':e' . $i;
        $ph[] = $k;
        $params[$k] = $id;
    }
    $sql = "SELECT id, evento_id, horas_antes, minutos_antes, canal FROM evento_notificaciones WHERE evento_id IN (" . implode(',', $ph) . ") ORDER BY evento_id ASC, id ASC";
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $eid = (int) $row['evento_id'];
            if (!isset($map[$eid])) {
                $map[$eid] = array();
            }
            $map[$eid][] = $row;
        }
    } catch (Exception $e) {
        error_log('getNotificacionesForEventIds: ' . $e->getMessage());
    }
    return $map;
}

/**
 * Si no hay filas en evento_notificaciones, arma notificaciones_config desde columnas legacy de eventos
 * (misma semantica que openEventForEdit en calendar.js). Asi el usuario ve la ventana guardada al abrir el evento.
 */
function agendaNotificacionesConfigFromEventColumns($ev) {
    if (!is_array($ev)) {
        return array();
    }
    $nh = isset($ev['notif_horas']) ? (int) $ev['notif_horas'] : 0;
    $nm = isset($ev['notif_minutos']) ? (int) $ev['notif_minutos'] : 0;
    if (($nh * 60) + $nm <= 0) {
        return array();
    }
    $nc = normalizeNotificacionCanal(isset($ev['notif_canal']) ? $ev['notif_canal'] : 'ambos');
    if ($nc === 'ninguno') {
        $nc = 'ambos';
    }
    $eid = isset($ev['id']) ? (int) $ev['id'] : 0;
    return array(array(
        'id' => 0,
        'evento_id' => $eid,
        'horas_antes' => $nh,
        'minutos_antes' => $nm,
        'canal' => $nc,
    ));
}

function attachInvitadosToEvents($db, &$events) {
    if (!is_array($events) || count($events) === 0) {
        return;
    }
    $ids = array();
    foreach ($events as $ev) {
        if (isset($ev['id'])) {
            $ids[] = (int) $ev['id'];
        }
    }
    $map = getInvitadosForEventIds($db, $ids);
    $notifMap = getNotificacionesForEventIds($db, $ids);
    
    foreach ($events as $k => $ev) {
        $eid = isset($ev['id']) ? (int) $ev['id'] : 0;
        $inv = isset($map[$eid]) ? $map[$eid] : array();
        $notifs = isset($notifMap[$eid]) ? $notifMap[$eid] : array();
        if (!is_array($notifs)) {
            $notifs = array();
        }
        if (count($notifs) === 0) {
            $fromCols = agendaNotificacionesConfigFromEventColumns($ev);
            if (count($fromCols) > 0) {
                $notifs = $fromCols;
            }
        }

        $events[$k]['invitados'] = $inv;
        $events[$k]['notificaciones_config'] = $notifs;
        
        if (count($inv) > 0) {
            $first = $inv[0];
            $events[$k]['invitado_nombre'] = $first['nombre'];
            $events[$k]['invitado_telefono'] = $first['telefono'];
            $events[$k]['invitado_correo'] = $first['correo'];
        }
    }
}

function fetchEventoInvitadosRows($db, $eventId) {
    if (!eventoInvitadosTableExists($db)) {
        return array();
    }
    try {
        $cols = "nombre, telefono, correo";
        if (eventoInvitadosUsuarioColumnExists($db)) {
            $cols .= ", usuario_vinculado_id";
        }
        $st = $db->prepare("SELECT " . $cols . " FROM evento_invitados WHERE evento_id = :id ORDER BY id ASC");
        $st->execute(array(':id' => $eventId));
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return array();
    }
}

function sendInstantWhatsAppInvites($db, $eventId, $tipo = 'registrado', $updateChanges = array()) {
    try {
        $stmt = $db->prepare("
            SELECT e.id, e.empresa_id, e.usuario_id, e.nombre_evento, e.fecha, e.hora, e.descripcion, e.meeting_link, e.meeting_type,
                   e.invitado_nombre, e.invitado_telefono, e.invitado_correo,
                   u.telefono AS creador_telefono, u.nombre AS creador_nombre, u.apellido AS creador_apellido,
                   emp.nombre_empresa
            FROM eventos e
            JOIN usuarios u ON e.usuario_id = u.id
            JOIN empresas emp ON e.empresa_id = emp.id
            WHERE e.id = :id
            LIMIT 1
        ");
        $stmt->execute(array(':id' => $eventId));
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$event) {
            return array('success' => false, 'error' => 'No se encontro el evento para WhatsApp.');
        }

        $creadorTelefono = trim((string) $event['creador_telefono']);
        $creadorTelefono = normalizarNumeroWhatsapp($creadorTelefono);

        $invitadosPorTelefono = array();
        $rows = fetchEventoInvitadosRows($db, $eventId);
        foreach ($rows as $r) {
            $tel = normalizarNumeroWhatsapp(isset($r['telefono']) ? $r['telefono'] : '');
            if ($tel === '') {
                continue;
            }
            $nom = isset($r['nombre']) ? trim((string) $r['nombre']) : '';
            if (!isset($invitadosPorTelefono[$tel])) {
                $invitadosPorTelefono[$tel] = $nom;
            }
        }
        if (count($invitadosPorTelefono) === 0) {
            $legacyTel = normalizarNumeroWhatsapp(isset($event['invitado_telefono']) ? $event['invitado_telefono'] : '');
            if ($legacyTel !== '') {
                $invitadosPorTelefono[$legacyTel] = isset($event['invitado_nombre']) ? trim((string) $event['invitado_nombre']) : '';
            }
        }

        $destinos = array();
        if ($creadorTelefono !== '') {
            $destinos[] = $creadorTelefono;
        }
        foreach ($invitadosPorTelefono as $tel => $nom) {
            if ($tel !== '' && !in_array($tel, $destinos, true)) {
                $destinos[] = $tel;
            }
        }

        if (count($destinos) === 0) {
            return array('success' => false, 'error' => 'No hay numeros de WhatsApp validos.');
        }

        $fallos = array();
        $okCount = 0;
        foreach ($destinos as $numero) {
            $destinatarioNombre = '';
            if ($creadorTelefono !== '' && $numero === $creadorTelefono) {
                $destinatarioNombre = trim((string) $event['creador_nombre'] . ' ' . (string) $event['creador_apellido']);
            } elseif (isset($invitadosPorTelefono[$numero])) {
                $destinatarioNombre = $invitadosPorTelefono[$numero];
            }
            $eventForMsg = $event;
            if ($tipo === 'actualizado' && is_array($updateChanges) && count($updateChanges) > 0) {
                $eventForMsg['_wa_update_changes'] = $updateChanges;
            }
            $mensaje = buildWhatsAppInviteMessage($eventForMsg, $destinatarioNombre, $tipo);
            $res = enviarWhatsappTexto($numero, $mensaje);
            if (isset($res['success']) && $res['success']) {
                $okCount++;
                incrementWhatsAppCounter($db, $event['empresa_id'], $event['usuario_id']);
            } else {
                $detail = '';
                if (is_array($res)) {
                    $detail = isset($res['error']) ? trim((string) $res['error']) : '';
                    if ($detail === '' && isset($res['response'])) {
                        $detail = trim((string) $res['response']);
                        if (strlen($detail) > 280) {
                            $detail = substr($detail, 0, 280) . '...';
                        }
                    }
                }
                $fallos[] = ($detail !== '') ? ($numero . ': ' . $detail) : $numero;
            }
        }

        if ($okCount === 0) {
            $msg = count($fallos) > 0 ? implode(' | ', $fallos) : 'No se pudo enviar WhatsApp a los destinos.';
            return array('success' => false, 'error' => $msg);
        }

        $origenWa = 'evento_instantaneo_wa_' . (($tipo === 'cancelado') ? 'cancelado' : (($tipo === 'actualizado') ? 'actualizado' : 'registrado'));
        mensajes_envio_log_insert($db, 'whatsapp', (int) $okCount, $origenWa, (int) $event['empresa_id']);

        return array('success' => true, 'error' => count($fallos) > 0 ? 'Algunos numeros fallaron: ' . implode(' | ', $fallos) : '');
    } catch (Exception $e) {
        error_log('Instant WhatsApp error: ' . $e->getMessage());
        return array('success' => false, 'error' => 'Error al preparar WhatsApp.');
    }
}

?>
