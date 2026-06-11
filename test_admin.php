<?php
require 'php/config.php';
$db = getDBConnection();
if (!$db) die("Error al conectar a DB");

try {
    $stmt = $db->prepare("
        SELECT e.id, e.nombre_empresa, e.correo, e.plan, e.estado_plan, e.expiracion_prueba, e.created_at,
               (SELECT COUNT(*) FROM usuarios u LEFT JOIN usuarios_desactivados ud ON u.id = ud.usuario_id WHERE u.empresa_id = e.id AND ud.usuario_id IS NULL) as total_usuarios,
               (SELECT COUNT(*) FROM sucursales WHERE empresa_id = e.id) as total_sucursales,
               (SELECT COUNT(*) FROM eventos WHERE empresa_id = e.id) as total_agendamientos
        FROM empresas e
        WHERE e.id != 999
        ORDER BY e.id DESC
    ");
    $stmt->execute();
    echo "¡La consulta funcionó correctamente! Todo está bien con la BD.<br>";
    echo "Total empresas: " . count($stmt->fetchAll());
} catch (PDOException $e) {
    echo "<strong>ERROR DE BASE DE DATOS:</strong><br>";
    echo $e->getMessage();
}
?>
