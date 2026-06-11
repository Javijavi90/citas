<?php
/**
 * Envío SMTP vía PHPMailer instalado con Composer (vendor/phpmailer/phpmailer).
 */

function agendly_composer_autoload(): bool
{
    static $loaded = false;
    if ($loaded) {
        return class_exists('PHPMailer\\PHPMailer\\PHPMailer');
    }
    $autoload = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_readable($autoload)) {
        return false;
    }
    require_once $autoload;
    $loaded = true;
    return true;
}

/**
 * @param array<int, string> $cc
 * @return array{success: bool, error: string}
 */
function agendly_send_email_via_vendor($to, $subject, $body, $cc)
{
    if (!is_array($cc)) {
        $cc = array();
    }
    if (!agendly_composer_autoload()) {
        return array('success' => false, 'error' => 'PHPMailer vendor no encontrado (composer install).');
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $from = (defined('SMTP_FROM') && trim((string) SMTP_FROM) !== '') ? SMTP_FROM : SMTP_USER;
        $mail->setFrom($from, SMTP_FROM_NAME);
        $mail->addAddress($to);
        foreach ($cc as $ccEmail) {
            if (trim((string) $ccEmail) !== '') {
                $mail->addCC($ccEmail);
            }
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->send();
        return array('success' => true, 'error' => '');
    } catch (Throwable $e) {
        return array('success' => false, 'error' => 'Vendor PHPMailer: ' . $e->getMessage());
    }
}
