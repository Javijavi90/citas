<?php
require_once 'config.php';
requireLogin();
header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');

if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$db = getDBConnection();

// Search by id_historia (Historia Medica) or identificacion
$stmt = $db->prepare("SELECT * FROM pacientes WHERE identificacion LIKE ? OR id_historia = ? ORDER BY id_historia DESC LIMIT 10");
$term = "%" . $q . "%";
$stmt->execute([$term, (int)$q]);

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($results);
