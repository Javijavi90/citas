<?php
require_once 'php/config.php';

if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = sanitize($_POST['nombre'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($nombre) || empty($password)) {
        $error = 'Por favor, ingrese su usuario y contraseña.';
    } else {
        $db = getDBConnection();
        if ($db) {
            $stmt = $db->prepare("SELECT id, nombre, apellido, perfil, password FROM doctores WHERE nombre = :nom LIMIT 1");
            $stmt->execute([':nom' => $nombre]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Validar SHA1 (Como se indicó en los requerimientos)
            if ($user && $user['password'] === sha1($password)) {
                // Iniciar sesión
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['perfil'] = strtolower($user['perfil']); // 'admin' o 'doctor'
                $_SESSION['nombre_completo'] = $user['nombre'] . ' ' . $user['apellido'];
                
                // Redirigir al dashboard
                header("Location: dashboard.php");
                exit;
            } else {
                $error = 'Usuario o contraseña incorrectos.';
            }
        } else {
            $error = 'Error de conexión a la base de datos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Centro Odontológico la Pachamama</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        teal: {
                            50: '#f0fdfa',
                            500: '#14b8a6',
                            600: '#0d9488',
                            900: '#134e4a',
                        }
                    },
                    fontFamily: {
                        sans: ['Outfit', 'sans-serif'],
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-gray-50 flex items-center justify-center min-h-screen font-sans">

    <div class="bg-white p-10 rounded-3xl shadow-xl w-full max-w-md border border-gray-100">
        <div class="text-center mb-8">
            <img src="img/logo.png" alt="Logo Pachamama" class="h-16 mx-auto mb-4 bg-teal-50 rounded-lg p-2">
            <h2 class="text-2xl font-bold text-gray-900">Acceso al Panel</h2>
            <p class="text-sm text-gray-500 mt-1">Doctores y Administración</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 p-4 rounded-xl text-sm mb-6 flex items-center">
                <i class="fas fa-exclamation-circle mr-2 text-red-500"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="space-y-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Usuario (Nombre)</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <input type="text" name="nombre" required class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none bg-gray-50" placeholder="Ej. OdontoAdmin">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Contraseña</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                        <i class="fas fa-lock text-gray-400"></i>
                    </div>
                    <input type="password" name="password" required class="w-full pl-10 pr-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none bg-gray-50" placeholder="••••••••">
                </div>
            </div>

            <button type="submit" class="w-full bg-teal-600 hover:bg-teal-700 text-white px-6 py-3 rounded-xl font-bold shadow-lg hover:shadow-teal-500/40 transition-all transform hover:-translate-y-0.5 text-lg">
                Iniciar Sesión
            </button>
        </form>
        
        <div class="mt-6 text-center">
            <a href="index.php" class="text-teal-600 hover:text-teal-800 text-sm font-medium"><i class="fas fa-arrow-left mr-1"></i> Volver a la página principal</a>
        </div>
    </div>

</body>
</html>
