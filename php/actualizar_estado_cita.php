<?php
require_once 'config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cita_id = (int)($_POST['cita_id'] ?? 0);
    $estado = sanitize($_POST['estado'] ?? '');

    if ($cita_id > 0 && in_array($estado, ['confirmada', 'cancelada'])) {
        $db = getDBConnection();
        $stmt = $db->prepare("UPDATE citas SET estado = ? WHERE id = ?");
        if ($stmt->execute([$estado, $cita_id])) {
            header("Location: ../dashboard.php?msg=cita_updated&view=citas");
            exit;
        }
    }
}
header("Location: ../dashboard.php?error=1");
exit;
