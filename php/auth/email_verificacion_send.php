<?php
/**
 * Sistema de envío de correos de verificación para AgendlyApp
 * Compatible con PHP 5.6
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/mensajes_envio_log.php';

/**
 * Genera un token, lo guarda y envía el correo de verificación
 */
function enviar_verificacion_email($db, $userId, $correo, $nombre, $empresaId) {
    // 1. Generar token único
    $token_raw = bin2hex(openssl_random_pseudo_bytes(32));
    $token_hash = hash('sha256', $token_raw);
    $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));

    try {
        // 2. Guardar en base de datos
        $stmt = $db->prepare("INSERT INTO email_verification_tokens (usuario_id, token_hash, expires_at) VALUES (:uid, :thash, :exp)");
        $stmt->execute(array(
            ':uid'   => $userId,
            ':thash' => $token_hash,
            ':exp'   => $expires
        ));

        // 3. Construir URL de activación
        $baseUrl = defined('SITE_URL') ? SITE_URL : 'https://www.bddcomando.net/agendamiento/';
        $activationUrl = rtrim($baseUrl, '/') . '/verificar_cuenta.php?t=' . $token_raw;

        // 4. Cargar librerías de PHPMailer
        $correoDir = dirname(__FILE__) . '/../../librerias/correo';
        $classSmtp = $correoDir . '/class.smtp.php';
        $classPhpMailer = $correoDir . '/class.phpmailer.php';
        $functionsMail = $correoDir . '/fns_mail.php';

        if (file_exists($classSmtp) && file_exists($classPhpMailer) && file_exists($functionsMail)) {
            if (!class_exists('PHPMailer')) {
                require_once $classSmtp;
                require_once $classPhpMailer;
            }
            require_once $functionsMail;
            
            // Usamos la implementación manual con las credenciales probadas
            return enviar_mail_verificacion_manual($correo, $nombre, $activationUrl, 'AgendlyApp');
        } else {
            error_log("No se encontraron las librerías de PHPMailer en: " . $correoDir);
            return false;
        }

    } catch (Exception $e) {
        error_log("Error en enviar_verificacion_email: " . $e->getMessage());
        return false;
    }
}

/**
 * Implementación manual de envío usando PHPMailer con credenciales de bddcomando.net
 */
function enviar_mail_verificacion_manual($correo, $nombre, $activationUrl, $siteName) {
    if (!class_exists('PHPMailer')) return false;

    $mail = new PHPMailer();
    try {
        $mail->IsSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = "ssl";
        $mail->Host = "mail.bddcomando.net";
        $mail->Port = 465;
        $mail->Username = "agendamiento@bddcomando.net";
        $mail->Password = "Caracas2026.*";
        $mail->SMTPDebug = 0; // Importante para no romper el JSON del register.php

        $mail->From = $mail->Username;
        $mail->FromName = $siteName;
        $mail->AddAddress($correo, $nombre);
        $mail->AddBCC("soporte@bddcomando.net", "Soporte");
        
        $mail->IsHTML(true);
        $mail->Subject = $siteName . " — Verifica tu cuenta";
        
        $html = "<html><body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>";
        $html .= "<div style='max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #eee; border-radius: 10px;'>";
        $html .= "<h2 style='color: #4f46e5;'>¡Hola, " . htmlspecialchars($nombre) . "!</h2>";
        $html .= "<p>Gracias por registrarte en <strong>" . htmlspecialchars($siteName) . "</strong>. Para comenzar a usar tu cuenta y activar tus 15 días de prueba, por favor confirma tu dirección de correo electrónico haciendo clic en el siguiente botón:</p>";
        $html .= "<p style='text-align: center; margin: 30px 0;'>";
        $html .= "<a href='" . $activationUrl . "' style='background-color: #4f46e5; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>Verificar mi cuenta</a>";
        $html .= "</p>";
        $html .= "<p style='font-size: 0.9em; color: #666;'>Si el botón no funciona, puedes copiar y pegar este enlace en tu navegador:<br>" . $activationUrl . "</p>";
        $html .= "<hr style='border: 0; border-top: 1px solid #eee; margin: 20px 0;'>";
        $html .= "<p style='font-size: 0.8em; color: #999;'>Este enlace expirará en 48 horas. Si no creaste esta cuenta, puedes ignorar este mensaje.</p>";
        $html .= "</div></body></html>";
        
        $mail->Body = $html;
        $mail->AltBody = "Hola " . $nombre . ",\n\nVerifica tu cuenta en " . $siteName . " haciendo clic en este enlace: " . $activationUrl;

        return @$mail->Send();
    } catch (Exception $e) {
        error_log("Error PHPMailer: " . $e->getMessage());
        return false;
    }
}
