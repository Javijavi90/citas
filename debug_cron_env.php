<?php
require_once __DIR__ . '/php/config.php';

$db = getDBConnection();

header('Content-Type: text/plain; charset=utf-8');

echo "FILE: " . __FILE__ . "\n";
echo "DB_HOST: " . (defined('DB_HOST') ? DB_HOST : 'no definida') . "\n";
echo "DB_NAME (const): " . (defined('DB_NAME') ? DB_NAME : 'no definida') . "\n";

if (!$db) {
    echo "DB_CONN: FALLIDA\n";
    exit;
}

echo "DB_CONN: OK\n";

try {
    $row = $db->query("SELECT DATABASE() AS db")->fetch();
    echo "DATABASE() real: " . (isset($row['db']) ? $row['db'] : 'N/A') . "\n";
} catch (Exception $e) {
    echo "DATABASE() real: ERROR -> " . $e->getMessage() . "\n";
}

try {
    $st = $db->query("SHOW COLUMNS FROM notificaciones LIKE 'ultimo_error'");
    echo "Columna ultimo_error existe: " . (($st && $st->fetch()) ? 'SI' : 'NO') . "\n";
} catch (Exception $e) {
    echo "Columna ultimo_error existe: ERROR -> " . $e->getMessage() . "\n";
}

echo "PHP_VERSION: " . phpversion() . "\n";
echo "SAPI: " . php_sapi_name() . "\n";
