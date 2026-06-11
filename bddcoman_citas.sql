-- Base de Datos para Sistema de Citas Odontológicas (Centro Odontológico la Pachamama)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `doctores`
--

CREATE TABLE `doctores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `correo` varchar(150) NOT NULL,
  `telefono` varchar(50) NOT NULL,
  `password` varchar(100) NOT NULL,
  `perfil` enum('admin','doctor') NOT NULL DEFAULT 'doctor',
  `dias_atencion` varchar(100) DEFAULT 'Lunes,Martes,Miercoles,Jueves,Viernes',
  `hora_inicio` time DEFAULT '09:00:00',
  `hora_fin` time DEFAULT '15:00:00',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Volcado de datos para la tabla `doctores`
--

INSERT INTO `doctores` (`id`, `nombre`, `apellido`, `correo`, `telefono`, `password`, `perfil`, `dias_atencion`, `hora_inicio`, `hora_fin`, `created_at`) VALUES
(1, 'Admin', 'Pachamama', 'admin@pachamama.com', '04268548696', SHA1('0d0nt0l0g14'), 'admin', '', NULL, NULL, CURRENT_TIMESTAMP),
(2, 'Javier', 'Sanz', 'javier@pachamama.com', '+584123116586', SHA1('doctor123'), 'doctor', 'Lunes,Martes,Miercoles,Jueves,Viernes', '09:00:00', '15:00:00', CURRENT_TIMESTAMP),
(3, 'Jose', 'Care', 'jose@pachamama.com', '+56975425653', SHA1('doctor123'), 'doctor', 'Lunes,Martes,Miercoles,Jueves,Viernes', '09:00:00', '15:00:00', CURRENT_TIMESTAMP);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `citas`
--

CREATE TABLE `citas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `paciente_nombre` varchar(100) NOT NULL,
  `paciente_apellido` varchar(100) NOT NULL,
  `paciente_telefono` varchar(50) NOT NULL,
  `paciente_correo` varchar(150) DEFAULT NULL,
  `doctor_id` int(11) NOT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL,
  `motivo` text NOT NULL,
  `estado` enum('pendiente','confirmada','cancelada') NOT NULL DEFAULT 'pendiente',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  FOREIGN KEY (`doctor_id`) REFERENCES `doctores`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pacientes`
--

CREATE TABLE `pacientes` (
  `id_historia` int(11) NOT NULL AUTO_INCREMENT,
  `identificacion` varchar(50) NOT NULL,
  `nombre_completo` varchar(150) NOT NULL,
  `motivo_consulta` text NOT NULL,
  `informe_medico` text NOT NULL,
  `diagnostico` text NOT NULL,
  `tratamiento` text NOT NULL,
  `evolucion` text NOT NULL,
  `examenes_url` varchar(255) DEFAULT NULL,
  `doctor_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_historia`),
  FOREIGN KEY (`doctor_id`) REFERENCES `doctores`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

COMMIT;
