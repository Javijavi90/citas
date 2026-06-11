<?php
/**
 * Log opcional de envíos (correo / WhatsApp) para estadísticas de superadmin.
 * Si la tabla mensajes_envio_log no existe, las funciones no hacen nada.
 * Compatible con PHP 5.3+.
 */

function mensajes_envio_log_tabla_existe($db)
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = false;
    try {
        $st = $db->query("SHOW TABLES LIKE 'mensajes_envio_log'");
        if ($st && $st->fetch()) {
            $cache = true;
        }
    } catch (Exception $e) {
        $cache = false;
    }
    return $cache;
}

/**
 * @param PDO $db
 * @param string $canal correo|whatsapp
 * @param int $piezas
 * @param string $origen
 * @param int|null $empresaId
 */
function mensajes_envio_log_insert($db, $canal, $piezas, $origen, $empresaId)
{
    if (!$db) {
        return;
    }
    if (!mensajes_envio_log_tabla_existe($db)) {
        return;
    }
    $piezas = (int) $piezas;
    if ($piezas < 1) {
        return;
    }
    if ($canal !== 'correo' && $canal !== 'whatsapp') {
        return;
    }
    $origen = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $origen);
    if (strlen($origen) > 64) {
        $origen = substr($origen, 0, 64);
    }
    $eid = null;
    if ($empresaId !== null && $empresaId !== '') {
        $eid = (int) $empresaId;
        if ($eid <= 0) {
            $eid = null;
        }
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO mensajes_envio_log (canal, piezas, origen, empresa_id, created_at)
            VALUES (:c, :p, :o, :e, NOW())
        ");
        $stmt->bindValue(':c', $canal, PDO::PARAM_STR);
        $stmt->bindValue(':p', $piezas, PDO::PARAM_INT);
        $stmt->bindValue(':o', $origen, PDO::PARAM_STR);
        if ($eid === null) {
            $stmt->bindValue(':e', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':e', $eid, PDO::PARAM_INT);
        }
        $stmt->execute();
    } catch (Exception $e) {
        error_log('mensajes_envio_log_insert: ' . $e->getMessage());
    }
}
