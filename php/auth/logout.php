<?php
/**
 * Logout — AgendlyApp
 */
require_once __DIR__ . '/../config.php';

// Destroy session
$_SESSION = array();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

// Redirect to landing page
header('Location: ../../index.html');
exit;
?>
