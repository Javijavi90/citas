<?php
/**
 * Banner Helper — Maneja el cierre de banners de planes en la sesión
 * Compatible con PHP 5.6
 */
require_once '../config.php';
requireLogin();

$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($action === 'close') {
    $_SESSION['banner_closed'] = true;
    header('Content-Type: application/json');
    echo json_encode(array('success' => true, 'message' => 'Banner marcado como cerrado para esta sesión.'));
    exit;
}

header('Content-Type: application/json');
echo json_encode(array('success' => false, 'message' => 'Acción no válida.'));
exit;
