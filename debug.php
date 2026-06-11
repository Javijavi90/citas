<?php
/**
 * Diagnóstico de AgendlyApp
 * Abre este archivo en tu navegador para ver los datos de tu sesión actual.
 */
session_start();

echo "<h2>Diagnóstico de Sesión</h2>";
echo "<p><strong>Perfil actual:</strong> [" . (isset($_SESSION['perfil']) ? $_SESSION['perfil'] : 'NO DEFINIDO') . "]</p>";
echo "<p><strong>ID Usuario:</strong> " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'NO DEFINIDO') . "</p>";
echo "<p><strong>ID Empresa:</strong> " . (isset($_SESSION['empresa_id']) ? $_SESSION['empresa_id'] : 'NO DEFINIDO') . "</p>";
echo "<p><strong>Nombre Empresa:</strong> " . (isset($_SESSION['nombre_empresa']) ? $_SESSION['nombre_empresa'] : 'NO DEFINIDO') . "</p>";

echo "<hr>";
echo "<h3>Instrucciones:</h3>";
echo "<ul>
    <li>Si el perfil NO dice 'superadmin', significa que el usuario en la BD no tiene el rol correcto o no has cerrado sesión y vuelto a entrar.</li>
    <li>Si dice 'superadmin' pero el dashboard no te muestra la Consola Maestra, asegúrate de haber subido la última versión de <b>dashboard.php</b>.</li>
</ul>";
?>
