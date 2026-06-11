<?php
/**
 * Plan Guard — Motor de restricciones de planes SaaS
 * AgendlyApp
 *
 * Compatible con PHP 5.6 estricto.
 * Todas las funciones usan array() y sintaxis compatible.
 *
 * Lógica de fechas:
 *  - Plan Inicio Gratis: usa expiracion_prueba (14 días de trial)
 *  - Planes Pagos (basico, profesional, empresarial): usan fecha_inicio_plan + fecha_fin_plan
 *    fecha_fin_plan = fecha_inicio_plan + 1 mes exacto (calculado al guardar en admin.php)
 */

require_once __DIR__ . '/config.php';

/**
 * Planes que tienen vencimiento mensual (pagos)
 */
/**
 * Planes que tienen vencimiento mensual (pagos)
 */
$PLANES_PAGOS = array('emprendedor', 'profesional', 'empresarial');

/**
 * Obtener los limites del plan de una empresa
 * Incluye fecha_inicio_plan y fecha_fin_plan para planes pagos
 */
function getPlanLimits($db, $empresaId) {
    $stmt = $db->prepare("
        SELECT pl.*, e.plan, e.estado_plan, e.expiracion_prueba,
               e.fecha_inicio_plan, e.fecha_fin_plan, e.periodo_gracia_activo,
               e.created_at, e.whatsapp_enviados, e.max_whatsapp_cuenta
        FROM empresas e
        LEFT JOIN plan_limites pl ON pl.plan = e.plan
        WHERE e.id = :empresa_id
        LIMIT 1
    ");
    $stmt->execute(array(':empresa_id' => $empresaId));
    $row = $stmt->fetch();

    if (!$row) {
        return false;
    }

    return $row;
}

/**
 * Contar los usuarios actuales de una empresa
 */
function countCompanyUsers($db, $empresaId) {
    $stmt = $db->prepare("
        SELECT COUNT(*) as total
        FROM usuarios u
        LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id
        WHERE u.empresa_id = :empresa_id
          AND ud.usuario_id IS NULL
    ");
    $stmt->execute(array(':empresa_id' => $empresaId));
    $row = $stmt->fetch();
    return isset($row['total']) ? (int) $row['total'] : 0;
}

/**
 * Contar las sucursales actuales de una empresa
 */
function countCompanySucursales($db, $empresaId) {
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM sucursales WHERE empresa_id = :empresa_id");
    $stmt->execute(array(':empresa_id' => $empresaId));
    $row = $stmt->fetch();
    return isset($row['total']) ? (int) $row['total'] : 0;
}

/**
 * Contar los agendamientos (eventos) creados por una empresa en el mes actual
 */
function countCompanyAgendamientos($db, $empresaId) {
    $stmt = $db->prepare("
        SELECT COUNT(*) as total 
        FROM eventos 
        WHERE empresa_id = :empresa_id 
          AND YEAR(created_at) = YEAR(CURDATE()) 
          AND MONTH(created_at) = MONTH(CURDATE())
    ");
    $stmt->execute(array(':empresa_id' => $empresaId));
    $row = $stmt->fetch();
    return isset($row['total']) ? (int) $row['total'] : 0;
}

/**
 * Determinar si un plan es de pago (mensual)
 */
function esPlanPago($plan) {
    return in_array($plan, array('emprendedor', 'profesional', 'empresarial'));
}

/**
 * Verificar si el periodo del plan ha expirado
 * - Plan Inicio Gratis: verifica expiracion_prueba
 * - Planes Pagos: verifica fecha_fin_plan (si está seteada)
 */
function isTrialExpired($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return true;
    }

    $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
    $ahora = date('Y-m-d H:i:s');

    if (esPlanPago($plan)) {
        // Planes pagos: vencen cuando fecha_fin_plan está en el pasado (si existe)
        $fechaFin = isset($limits['fecha_fin_plan']) ? $limits['fecha_fin_plan'] : null;
        if (empty($fechaFin)) {
            return false;
        }

        // REQUERIMIENTO: Durante el periodo de gracia NO HAY BLOQUEOS.
        $diasGracia = 0;
        if ($plan === 'emprendedor' || $plan === 'profesional') {
            $diasGracia = 3;
        } else if ($plan === 'empresarial') {
            $diasGracia = 7;
        }

        if ($diasGracia > 0) {
            $fechaVencReal = date('Y-m-d H:i:s', strtotime($fechaFin . " + $diasGracia days"));
            return ($ahora > $fechaVencReal);
        }

        return ($ahora > $fechaFin);
    }

    // Plan inicio_gratis: usa expiracion_prueba
    $expiracion = isset($limits['expiracion_prueba']) ? $limits['expiracion_prueba'] : null;
    if (empty($expiracion)) {
        return false;
    }

    return ($ahora > $expiracion);
}

/**
 * Calcular días restantes del plan
 * - Plan Inicio Gratis: usa expiracion_prueba
 * - Planes Pagos: usa fecha_fin_plan
 * @return int días restantes (0 si ya expiró, -1 si no tiene límite)
 */
function getTrialDaysRemaining($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) return 0;

    $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
    $ahora = new DateTime();
    $ahora->setTime(0, 0, 0); // Establecer hoy a medianoche 00:00:00

    if (esPlanPago($plan)) {
        $fechaFin = isset($limits['fecha_fin_plan']) ? $limits['fecha_fin_plan'] : null;
        if (empty($fechaFin)) return -1;

        $fechaExpira = new DateTime($fechaFin);
        $fechaExpira->setTime(23, 59, 59); // Forzar expiración al final del día
        
        // Si ya pasó la fecha de fin, pero hay gracia, los días restantes son los de la gracia
        if ($ahora > $fechaExpira) {
            $graciaActiva = isset($limits['periodo_gracia_activo']) ? (int)$limits['periodo_gracia_activo'] === 1 : false;
            $diasGracia = isset($limits['periodo_gracia_dias']) ? (int)$limits['periodo_gracia_dias'] : 0;

            if ($graciaActiva && $diasGracia > 0) {
                $fechaFinGracia = new DateTime($fechaFin);
                $fechaFinGracia->modify("+$diasGracia days");
                $fechaFinGracia->setTime(23, 59, 59);
                if ($ahora > $fechaFinGracia) return 0;
                
                $diffSecs = $fechaFinGracia->getTimestamp() - $ahora->getTimestamp();
                return (int)ceil($diffSecs / 86400);
            }
            return 0;
        }

        $diffSecs = $fechaExpira->getTimestamp() - $ahora->getTimestamp();
        return (int)ceil($diffSecs / 86400);
    }

    // Plan inicio_gratis
    $expiracion = isset($limits['expiracion_prueba']) ? $limits['expiracion_prueba'] : null;
    if (empty($expiracion)) return -1;

    $fechaExpira = new DateTime($expiracion);
    $fechaExpira->setTime(23, 59, 59); // Forzar expiración al final del día
    if ($ahora > $fechaExpira) return 0;

    $diffSecs = $fechaExpira->getTimestamp() - $ahora->getTimestamp();
    return (int)ceil($diffSecs / 86400);
}

/**
 * Obtener información detallada del periodo de gracia
 */
function getGracePeriodStatus($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits || !esPlanPago($limits['plan'])) {
        return array('activo' => false, 'en_gracia' => false, 'dias_restantes' => 0);
    }
    // REQUERIMIENTO: Periodos de gracia fijos
    $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
    $diasConfig = 0;
    if ($plan === 'emprendedor' || $plan === 'profesional') {
        $diasConfig = 3;
    } else if ($plan === 'empresarial') {
        $diasConfig = 7;
    }
    
    if ($diasConfig <= 0) {
        return array('activo' => false, 'en_gracia' => false, 'dias_restantes' => 0);
    }

    $fechaFin = isset($limits['fecha_fin_plan']) ? $limits['fecha_fin_plan'] : null;
    if (empty($fechaFin)) return array('activo' => true, 'en_gracia' => false, 'dias_restantes' => 0);

    $ahora = new DateTime();
    $venc = new DateTime($fechaFin);
    
    // Si aún no vence, no estamos en gracia
    if ($ahora <= $venc) {
        return array('activo' => true, 'en_gracia' => false, 'dias_restantes' => 0);
    }

    $vencGracia = new DateTime($fechaFin);
    $vencGracia->modify("+$diasConfig days");

    if ($ahora > $vencGracia) {
        return array('activo' => true, 'en_gracia' => true, 'expirado' => true, 'dias_restantes' => 0);
    }

    // Calcular días restantes de gracia
    $diff = $ahora->diff($vencGracia);
    $diasRestantes = (int)$diff->days;
    // Si quedan horas/minutos, contamos el día actual como 1
    if ($diff->h > 0 || $diff->i > 0) {
        $diasRestantes++;
    }

    return array(
        'activo' => true, 
        'en_gracia' => true, 
        'expirado' => false,
        'dias_totales' => $diasConfig,
        'dias_restantes' => $diasRestantes,
        'fecha_fin_gracia' => $vencGracia->format('Y-m-d H:i:s')
    );
}

/**
 * Obtener la fecha de vencimiento según el tipo de plan
 * Usado para mostrar en banners
 */
function getFechaVencimiento($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) return null;

    $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';

    if (esPlanPago($plan)) {
        return isset($limits['fecha_fin_plan']) ? $limits['fecha_fin_plan'] : null;
    }

    return isset($limits['expiracion_prueba']) ? $limits['expiracion_prueba'] : null;
}

/**
 * Verificar si la empresa puede crear un nuevo evento
 * Al expirar: devuelve allowed=false con modo lectura
 */
function canCreateEvent($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return array('allowed' => false, 'reason' => 'Empresa no encontrada.');
    }

    if (isTrialExpired($db, $empresaId)) {
        $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
        $planName = ($plan === 'inicio_gratis') ? 'periodo de prueba' : 'plan ' . ucfirst($plan);
        return array(
            'allowed' => false,
            'expired' => true,
            'reason' => 'Tu ' . $planName . ' ha vencido. Contacta a soporte en ventas@bddcomando.net para renovar tu suscripción y continuar gestionando tus agendamientos.'
        );
    }

    // Verificar limite de agendamientos (0 = ilimitado)
    $maxAgendamientos = isset($limits['max_agendamientos']) ? (int) $limits['max_agendamientos'] : 0;
    if ($maxAgendamientos > 0) {
        $actual = countCompanyAgendamientos($db, $empresaId);
        if ($actual >= $maxAgendamientos) {
            return array(
                'allowed' => false,
                'reason' => 'Has alcanzado el límite de ' . $maxAgendamientos . ' agendamientos de tu plan. Contacta a soporte para ampliar tu suscripción.'
            );
        }
    }

    return array('allowed' => true, 'reason' => '');
}

/**
 * Verificar si la empresa puede crear un nuevo usuario
 */
function canCreateUser($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return array('allowed' => false, 'reason' => 'Empresa no encontrada.');
    }

    if (isTrialExpired($db, $empresaId)) {
        $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
        $planName = ($plan === 'inicio_gratis') ? 'periodo de prueba' : 'plan ' . ucfirst($plan);
        return array(
            'allowed' => false,
            'expired' => true,
            'reason' => 'Tu ' . $planName . ' ha vencido. Contacta a soporte en ventas@bddcomando.net para renovar tu suscripción y continuar administrando usuarios.'
        );
    }

    // Verificar limite de usuarios (0 = ilimitado)
    $maxUsuarios = isset($limits['max_usuarios']) ? (int) $limits['max_usuarios'] : 0;
    if ($maxUsuarios > 0) {
        $actual = countCompanyUsers($db, $empresaId);
        if ($actual >= $maxUsuarios) {
            return array(
                'allowed' => false,
                'reason' => 'Has alcanzado el límite de ' . $maxUsuarios . ' usuario(s) de tu plan. Actualiza tu plan para agregar más usuarios.'
            );
        }
    }

    return array('allowed' => true, 'reason' => '');
}

/**
 * Verificar si la empresa puede crear una nueva sucursal
 */
function canCreateBranch($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return array('allowed' => false, 'reason' => 'Empresa no encontrada.');
    }

    if (isTrialExpired($db, $empresaId)) {
        $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
        $planName = ($plan === 'inicio_gratis') ? 'periodo de prueba' : 'plan ' . ucfirst($plan);
        return array(
            'allowed' => false,
            'expired' => true,
            'reason' => 'Tu ' . $planName . ' ha vencido. Contacta a soporte en ventas@bddcomando.net para renovar tu suscripción y continuar administrando sucursales.'
        );
    }

    // Verificar limite de sucursales (0 = ilimitado)
    $maxSucursales = isset($limits['max_sucursales']) ? (int) $limits['max_sucursales'] : 0;
    if ($maxSucursales > 0) {
        $actual = countCompanySucursales($db, $empresaId);
        if ($actual >= $maxSucursales) {
            return array(
                'allowed' => false,
                'reason' => 'Has alcanzado el límite de ' . $maxSucursales . ' sucursal(es) de tu plan. Actualiza tu plan para agregar más.'
            );
        }
    }

    return array('allowed' => true, 'reason' => '');
}

/**
 * Verificar si el plan de la empresa permite Zoom
 */
function canUseZoom($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return false;
    }
    return isset($limits['zoom_habilitado']) && (int) $limits['zoom_habilitado'] === 1;
}

/**
 * Motivo de bloqueo de WhatsApp por plan/cuota (vacio = permitido).
 * Sin limitacion por plan: siempre se intenta enviar (fallos reales por API, destinatarios, etc.).
 */
function getWhatsAppBlockReason($db, $empresaId) {
    return '';
}

/**
 * WhatsApp disponible siempre desde el punto de vista de planes (sin cupos ni flags por plan).
 */
function canUseWhatsApp($db, $empresaId) {
    return true;
}

/**
 * Incrementa el contador de WhatsApp de la empresa y usuario
 */
function incrementWhatsAppCounter($db, $empresaId, $usuarioId = null) {
    try {
        $st = $db->prepare("UPDATE empresas SET whatsapp_enviados = whatsapp_enviados + 1 WHERE id = :id");
        $st->execute(array(':id' => $empresaId));
        
        if ($usuarioId) {
            $stU = $db->prepare("UPDATE usuarios SET whatsapp_enviados = whatsapp_enviados + 1 WHERE id = :id");
            $stU->execute(array(':id' => $usuarioId));
        }
    } catch (Exception $e) {
        // Ignorar para no romper el flujo
    }
}

/**
 * Verificar si la empresa puede modificar/eliminar eventos (modo lectura post-expiración)
 */
function canModifyEvents($db, $empresaId) {
    if (isTrialExpired($db, $empresaId)) {
        return array(
            'allowed' => false,
            'expired' => true,
            'reason' => 'Tu plan ha vencido. Contacta a soporte para renovar tu suscripción.'
        );
    }
    return array('allowed' => true, 'reason' => '');
}

/**
 * Obtener resumen completo de restricciones y uso para una empresa
 * Incluye fechas de inicio y fin para planes pagos
 */
function getPlanRestrictions($db, $empresaId) {
    $limits = getPlanLimits($db, $empresaId);
    if (!$limits) {
        return array(
            'plan' => 'inicio_gratis',
            'nombre_plan' => 'Plan Prueba 15 Días',
            'expirado' => true,
            'dias_restantes' => 0,
            'fecha_inicio_plan' => null,
            'fecha_fin_plan' => null,
            'fecha_vencimiento' => null,
            'max_usuarios' => 20,
            'max_sucursales' => 5,
            'max_agendamientos' => 0,
            'usuarios_actuales' => 0,
            'sucursales_actuales' => 0,
            'agendamientos_actuales' => 0,
            'zoom_habilitado' => true,
            'whatsapp_habilitado' => true
        );
    }

    $plan = isset($limits['plan']) ? $limits['plan'] : 'inicio_gratis';
    $nombrePlan = isset($limits['nombre_display']) ? $limits['nombre_display'] : 'Plan Inicio Gratis';
    $maxU = isset($limits['max_usuarios']) ? (int) $limits['max_usuarios'] : 0;
    $maxS = isset($limits['max_sucursales']) ? (int) $limits['max_sucursales'] : 0;
    $maxA = isset($limits['max_agendamientos']) ? (int) $limits['max_agendamientos'] : 0;
    $duracion = isset($limits['duracion_dias']) ? (int) $limits['duracion_dias'] : 0;

    $diasRestantes = getTrialDaysRemaining($db, $empresaId);
    $expirado = isTrialExpired($db, $empresaId);

    // Fecha de vencimiento según tipo de plan
    $fechaInicioPlan = isset($limits['fecha_inicio_plan']) ? $limits['fecha_inicio_plan'] : null;
    $fechaFinPlan = isset($limits['fecha_fin_plan']) ? $limits['fecha_fin_plan'] : null;
    $expiracionPrueba = isset($limits['expiracion_prueba']) ? $limits['expiracion_prueba'] : null;

    // Fecha de vencimiento a mostrar en el UI
    $fechaVencimiento = esPlanPago($plan) ? $fechaFinPlan : $expiracionPrueba;

    $usuariosActuales = countCompanyUsers($db, $empresaId);
    $sucursalesActuales = countCompanySucursales($db, $empresaId);
    $agendamientosActuales = countCompanyAgendamientos($db, $empresaId);

    $grace = getGracePeriodStatus($db, $empresaId);

    return array(
        'plan' => $plan,
        'nombre_plan' => $nombrePlan,
        'expirado' => $expirado,
        'dias_restantes' => $diasRestantes,
        'duracion_dias' => $duracion,
        'fecha_inicio_plan' => $fechaInicioPlan,
        'fecha_fin_plan' => $fechaFinPlan,
        'fecha_vencimiento' => $fechaVencimiento,
        'max_usuarios' => $maxU,
        'max_sucursales' => $maxS,
        'max_agendamientos' => $maxA,
        'usuarios_actuales' => $usuariosActuales,
        'sucursales_actuales' => $sucursalesActuales,
        'agendamientos_actuales' => $agendamientosActuales,
        'zoom_habilitado' => isset($limits['zoom_habilitado']) && (int) $limits['zoom_habilitado'] === 1,
        'whatsapp_habilitado' => isset($limits['whatsapp_habilitado']) && (int) $limits['whatsapp_habilitado'] === 1,
        'whatsapp_enviados' => isset($limits['whatsapp_enviados']) ? (int) $limits['whatsapp_enviados'] : 0,
        'max_whatsapp_cuenta' => isset($limits['max_whatsapp_cuenta']) ? (int) $limits['max_whatsapp_cuenta'] : 5,
        'gracia' => $grace
    );
}
