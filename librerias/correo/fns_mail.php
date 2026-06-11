<?php
	function enviar_mail($de,$para,$asunto,$cuerpo,$archivo='')
	{
		global $cuerpo_enviado;
		if(is_array($de))
		{
			foreach ($de as $de_nombre => $de_correo)
			{
		    }
		}
		else
		{
			$de_correo = $de;
			$de_nombre = $de_correo;
		}
		$cuerpo = str_replace("\r\n", '<br>',$cuerpo);
		//cambiar fuente de texto al cuerpo
		$cuerpo = '<font face="Verdana" size="2">'.$cuerpo.'</font>';
		$cuerpo = '<html><head>'.$cuerpo.'</body></html>';
		// Enviarlo
		$mail = new PHPMailer();
		$mail->IsSMTP();                                   // send via SMTP
		$mail->CharSet = "UTF-8";
		$mail->Encoding = "base64";
		$mail->Port = 465;                   // set the SMTP port for the GMAIL server
		$mail->Host = "mail.bddcomando.net"; //"mail.langer.cl"; // SMTP servers pueden ser 2 "mail.arquicomp.org;smtp2.site.com"
		//$mail->SMTPDebug  = 1; 
		$mail->SMTPAuth = true;     // turn on SMTP authentication
		//$mail->SMTPSecure = "tls";
		$mail->SMTPSecure = "ssl"; 
		$mail->Username = "agendamiento@bddcomando.net";  // SMTP username
		$mail->Password = "Caracas2026.*"; // SMTP password
		// Remitente siempre desde la cuenta autenticada (mejor entregabilidad SPF/DKIM)
		$mail->From     = $mail->Username;
		if($archivo) 
		{
            $mail->AddAttachment($archivo);
	   	}
		//$mail->From     = $de;
		//$mail->FromName = "CREAWEB";
		if (is_array($de))
		{
			foreach ($de as $de_nombre => $de_correo)
			{
				$mail->FromName = $de_nombre;
			}
		}
		else
		{
			$mail->FromName = $de_nombre;
		}
		if (is_array($para))
		{
			foreach ($para as $nombre => $correo)
			{
				$mail->AddAddress($correo,$nombre);
			}
		}
		else
		$mail->AddAddress($para);
		if (is_array($de))
		{
			foreach ($de as $de_nombre => $de_correo)
			{
				$mail->AddReplyTo($de_correo,$de_nombre);
				
			}
		}
		else
		{
			$de_correo = $de;
			$de_nombre = $de_correo;
			$mail->AddReplyTo($de_correo,$de_nombre);
		}
		$mail->WordWrap = 50;                              // set word wrap
		//$mail->AddAttachment("/var/tmp/file.tar.gz");      // attachment
		//$mail->AddAttachment("/tmp/image.jpg", "new.jpg");
		$mail->IsHTML(true);                               // send as HTML
		//agregar copia oculta
		//$mail->AddReplyTo('dte.langer@gmail.com','');
		$mail->Subject  =  $asunto;
		$mail->Body     =  $cuerpo;
		$mail->AltBody  =  strip_tags($cuerpo);
		if(!$mail->Send())
		return false;
		else
		$cuerpo_enviado = $cuerpo;
		return true;
	}

	/**
	 * Envío SMTP exclusivo del formulario de contacto/soporte.
	 * Usa cuenta soporte@bddcomando.net. No modifica enviar_mail() (agendamiento@bddcomando.net).
	 *
	 * @param string $para Correo destino (p. ej. soporte@bddcomando.net)
	 * @param string $asunto
	 * @param string $cuerpo_html Cuerpo HTML completo
	 * @param string $reply_to_email Correo del visitante (solo Reply-To en el correo a soporte)
	 * @param string $reply_to_nombre Nombre del visitante
	 * @return bool
	 */
	function enviar_mail_soporte($para, $asunto, $cuerpo_html, $reply_to_email, $reply_to_nombre)
	{
		$smtp_user = 'soporte@bddcomando.net';
		$smtp_pass = 'JOSEcare2901';

		$reply_to_email = trim($reply_to_email);
		$reply_to_nombre = trim(str_replace(array("\r", "\n", "\0"), ' ', $reply_to_nombre));
		if ($reply_to_nombre === '') {
			$reply_to_nombre = $reply_to_email;
		}

		$mail = new PHPMailer();
		$mail->IsSMTP();
		$mail->CharSet = 'UTF-8';
		$mail->Encoding = 'base64';
		$mail->Port = 465;
		$mail->Host = 'mail.bddcomando.net';
		$mail->SMTPAuth = true;
		$mail->SMTPSecure = 'ssl';
		$mail->Username = $smtp_user;
		$mail->Password = $smtp_pass;
		$mail->From = $smtp_user;
		$mail->FromName = 'AgendlyApp — Contacto';
		$mail->AddAddress($para);
		$mail->AddReplyTo($reply_to_email, $reply_to_nombre);
		$mail->WordWrap = 50;
		$mail->IsHTML(true);
		$mail->Subject = $asunto;
		$mail->Body = $cuerpo_html;
		$mail->AltBody = strip_tags($cuerpo_html);

		if (!$mail->Send()) {
			return false;
		}
		return true;
	}

	/**
	 * Correo automático al usuario que envió el formulario de contacto (no incluye el contenido del mensaje).
	 */
	function enviar_mail_soporte_confirmacion($correo_usuario, $nombre)
	{
		$smtp_user = 'soporte@bddcomando.net';
		$smtp_pass = 'JOSEcare2901';

		$correo_usuario = trim($correo_usuario);
		if ($correo_usuario === '' || !filter_var($correo_usuario, FILTER_VALIDATE_EMAIL)) {
			return false;
		}

		$nombre = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($nombre)));
		if ($nombre === '') {
			$nombre = 'Hola';
		}
		$nombre_h = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');

		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>';
		$html .= '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;">';
		$html .= '<div style="background:#0f172a;color:#e2e8f0;padding:30px;border-radius:12px;">';
		$html .= '<h2 style="color:#a5b4fc;margin-top:0;">AgendlyApp</h2>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Hola ' . $nombre_h . ',</p>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Tu correo fue recibido correctamente. Pronto estaremos comunicándonos contigo.</p>';
		$html .= '<p style="font-size:14px;color:#94a3b8;margin-top:24px;">Este es un mensaje automático; por favor no respondas a este correo si tu consulta ya quedó registrada en el formulario. Para respondernos puedes escribir a <a href="mailto:soporte@bddcomando.net" style="color:#a5b4fc;">soporte@bddcomando.net</a>.</p>';
		$html .= '<p style="font-size:12px;color:#64748b;margin-top:20px;">— Equipo AgendlyApp</p>';
		$html .= '</div></div></body></html>';

		$mail = new PHPMailer();
		$mail->IsSMTP();
		$mail->CharSet = 'UTF-8';
		$mail->Encoding = 'base64';
		$mail->Port = 465;
		$mail->Host = 'mail.bddcomando.net';
		$mail->SMTPAuth = true;
		$mail->SMTPSecure = 'ssl';
		$mail->Username = $smtp_user;
		$mail->Password = $smtp_pass;
		$mail->From = $smtp_user;
		$mail->FromName = 'AgendlyApp';
		$mail->AddAddress($correo_usuario, $nombre);
		$mail->AddReplyTo($smtp_user, 'Soporte AgendlyApp');
		$mail->WordWrap = 50;
		$mail->IsHTML(true);
		$mail->Subject = 'AgendlyApp — Hemos recibido tu mensaje';
		$mail->Body = $html;
		$mail->AltBody = 'Hola ' . $nombre . ",\n\nTu correo fue recibido correctamente. Pronto estaremos comunicándonos contigo.\n\n— Equipo AgendlyApp";

		if (!$mail->Send()) {
			return false;
		}
		return true;
	}

	/**
	 * Bienvenida tras el primer registro (cuenta nueva).
	 * Envía al usuario y copia oculta (BCC) a soporte@bddcomando.net.
	 * Misma cuenta SMTP que enviar_mail() (agendamiento@bddcomando.net).
	 *
	 * @param string $correo_usuario
	 * @param string $nombre_completo
	 * @param string $nombre_usuario
	 * @param string $nombre_empresa
	 * @param string $site_url URL pública de la app (p. ej. SITE_URL)
	 * @param string $site_name Nombre del producto (p. ej. SITE_NAME)
	 * @return bool
	 */
	function enviar_mail_bienvenida_registro($correo_usuario, $nombre_completo, $nombre_usuario, $nombre_empresa, $site_url, $site_name)
	{
		$smtp_user = 'agendamiento@bddcomando.net';
		$smtp_pass = 'Caracas2026.*';
		$soporte_bcc = 'soporte@bddcomando.net';

		$correo_usuario = trim($correo_usuario);
		if ($correo_usuario === '' || !filter_var($correo_usuario, FILTER_VALIDATE_EMAIL)) {
			return false;
		}

		$nombre_completo = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($nombre_completo)));
		if ($nombre_completo === '') {
			$nombre_completo = 'Usuario';
		}
		$nombre_usuario = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($nombre_usuario)));
		if ($nombre_usuario === '') {
			$nombre_usuario = '-';
		}
		$nombre_empresa = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($nombre_empresa)));
		if ($nombre_empresa === '') {
			$nombre_empresa = '-';
		}
		$site_name = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($site_name)));
		if ($site_name === '') {
			$site_name = 'AgendlyApp';
		}
		$site_url = trim($site_url);
		if ($site_url === '') {
			$site_url = 'https://www.bddcomando.net/agendamiento';
		}
		$site_url = rtrim($site_url, '/');

		$nh = htmlspecialchars($nombre_completo, ENT_QUOTES, 'UTF-8');
		$uh = htmlspecialchars($nombre_usuario, ENT_QUOTES, 'UTF-8');
		$eh = htmlspecialchars($nombre_empresa, ENT_QUOTES, 'UTF-8');
		$sh = htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8');
		$login_url = htmlspecialchars($site_url . '/index.html', ENT_QUOTES, 'UTF-8');

		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>';
		$html .= '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;">';
		$html .= '<div style="background:#0f172a;color:#e2e8f0;padding:30px;border-radius:12px;">';
		$html .= '<h2 style="color:#a5b4fc;margin-top:0;">' . $sh . '</h2>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Hola ' . $nh . ',</p>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Le damos la bienvenida a <strong>' . $sh . '</strong>. Su cuenta ha sido activada correctamente y ya puede iniciar sesión, conectar Zoom o Google Meet si lo desea, y comenzar a gestionar sus agendamientos con comodidad.</p>';
		$html .= '<div style="margin-top:22px;padding:18px 20px;border-left:4px solid #6366f1;background:rgba(99,102,241,0.12);border-radius:0 8px 8px 0;">';
		$html .= '<p style="font-size:15px;line-height:1.65;color:#e2e8f0;margin:0 0 10px 0;"><strong>Su plan de acceso</strong></p>';
		$html .= '<p style="font-size:15px;line-height:1.65;color:#cbd5e1;margin:0;">Actualmente dispone de un <strong>período de prueba gratuito de 15 días</strong>, con el que podrá explorar las funcionalidades principales de la plataforma sin coste durante ese plazo.</p>';
		$html .= '<p style="font-size:15px;line-height:1.65;color:#cbd5e1;margin:12px 0 0 0;">Si, una vez conocida la herramienta, desea <strong>contratar un plan</strong> adaptado a su volumen de trabajo o requiere <strong>información comercial</strong>, puede ponerse en contacto con nosotros; con gusto le orientaremos y le propondremos la opción que mejor se ajuste a sus necesidades.</p>';
		$html .= '<p style="font-size:15px;line-height:1.65;color:#a5b4fc;margin:14px 0 0 0;">Correo de contacto: <a href="mailto:soporte@bddcomando.net" style="color:#a5b4fc;">soporte@bddcomando.net</a></p>';
		$html .= '</div>';
		$html .= '<p style="font-size:15px;line-height:1.6;color:#cbd5e1;margin-top:16px;">';
		$html .= '<strong>Usuario:</strong> ' . $uh . '<br>';
		$html .= '<strong>Empresa / cuenta:</strong> ' . $eh . '<br>';
		$html .= '<strong>Correo:</strong> ' . htmlspecialchars($correo_usuario, ENT_QUOTES, 'UTF-8');
		$html .= '</p>';
		$html .= '<p style="font-size:15px;line-height:1.6;margin-top:20px;"><a href="' . $login_url . '" style="display:inline-block;background:#6366f1;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;">Acceder al inicio de sesión</a></p>';
		$html .= '<p style="font-size:14px;color:#94a3b8;margin-top:24px;">Si no solicitó esta cuenta, puede ignorar este mensaje o escribirnos a <a href="mailto:soporte@bddcomando.net" style="color:#a5b4fc;">soporte@bddcomando.net</a>.</p>';
		$html .= '<p style="font-size:12px;color:#64748b;margin-top:20px;">— Equipo ' . $sh . '</p>';
		$html .= '</div></div></body></html>';

		$alt = 'Hola ' . $nombre_completo . ",\n\n";
		$alt .= "Le damos la bienvenida a " . $site_name . ". Su cuenta ha sido activada correctamente.\n\n";
		$alt .= "Su plan de acceso\n";
		$alt .= "Dispone de un período de prueba gratuito de 15 días para explorar las funcionalidades principales de la plataforma.\n\n";
		$alt .= "Si desea contratar un plan o solicitar información comercial, escriba a soporte@bddcomando.net; con gusto le orientaremos y le propondremos la opción que mejor se ajuste a sus necesidades.\n\n";
		$alt .= "Datos de su cuenta:\n";
		$alt .= "Usuario: " . $nombre_usuario . "\n";
		$alt .= "Empresa: " . $nombre_empresa . "\n";
		$alt .= "Correo: " . $correo_usuario . "\n\n";
		$alt .= "Inicio de sesión: " . $site_url . "/index.html\n\n";
		$alt .= "Si no solicitó esta cuenta, puede ignorar este mensaje.\n\n";
		$alt .= "— Equipo " . $site_name;

		$mail = new PHPMailer();
		$mail->IsSMTP();
		$mail->CharSet = 'UTF-8';
		$mail->Encoding = 'base64';
		$mail->Port = 465;
		$mail->Host = 'mail.bddcomando.net';
		$mail->SMTPAuth = true;
		$mail->SMTPSecure = 'ssl';
		$mail->Username = $smtp_user;
		$mail->Password = $smtp_pass;
		$mail->From = $smtp_user;
		$mail->FromName = $site_name;
		$mail->AddAddress($correo_usuario, $nombre_completo);
		$mail->AddBCC($soporte_bcc, 'Soporte');
		$mail->AddReplyTo($smtp_user, $site_name);
		$mail->WordWrap = 50;
		$mail->IsHTML(true);
		$mail->Subject = $site_name . ' — Bienvenida, tu cuenta está lista';
		$mail->Body = $html;
		$mail->AltBody = $alt;

		if (!$mail->Send()) {
			return false;
		}
		return true;
	}

	/**
	 * Solicitud de restablecimiento de contraseña (enlace de un solo uso).
	 * Destinatario: el usuario. BCC: soporte@bddcomando.net.
	 *
	 * @param string $correo_usuario
	 * @param string $nombre_completo
	 * @param string $reset_url URL completa con token (GET t=...)
	 * @param string $site_name
	 * @return bool
	 */
	function enviar_mail_solicitud_reinicio_clave($correo_usuario, $nombre_completo, $reset_url, $site_name)
	{
		$smtp_user = 'agendamiento@bddcomando.net';
		$smtp_pass = 'Caracas2026.*';
		$soporte_bcc = 'soporte@bddcomando.net';

		$correo_usuario = trim($correo_usuario);
		if ($correo_usuario === '' || !filter_var($correo_usuario, FILTER_VALIDATE_EMAIL)) {
			return false;
		}

		$nombre_completo = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($nombre_completo)));
		if ($nombre_completo === '') {
			$nombre_completo = 'Usuario';
		}
		$site_name = trim(str_replace(array("\r", "\n", "\0"), ' ', strip_tags($site_name)));
		if ($site_name === '') {
			$site_name = 'AgendlyApp';
		}
		$reset_url = trim($reset_url);
		if ($reset_url === '') {
			return false;
		}

		$nh = htmlspecialchars($nombre_completo, ENT_QUOTES, 'UTF-8');
		$sh = htmlspecialchars($site_name, ENT_QUOTES, 'UTF-8');
		$link_h = htmlspecialchars($reset_url, ENT_QUOTES, 'UTF-8');

		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>';
		$html .= '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;padding:20px;">';
		$html .= '<div style="background:#0f172a;color:#e2e8f0;padding:30px;border-radius:12px;">';
		$html .= '<h2 style="color:#a5b4fc;margin-top:0;">' . $sh . '</h2>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Estimado/a ' . $nh . ',</p>';
		$html .= '<p style="font-size:16px;line-height:1.6;">Hemos recibido una <strong>solicitud para restablecer la contraseña</strong> asociada a su cuenta en ' . $sh . '. Si usted realizó esta solicitud, utilice el botón siguiente para definir una nueva contraseña de forma segura.</p>';
		$html .= '<p style="font-size:15px;line-height:1.65;color:#cbd5e1;margin-top:18px;">El enlace es <strong>válido por un tiempo limitado</strong> y solo puede utilizarse <strong>una vez</strong>. Si el enlace ya fue usado o expiró, deberá solicitar un nuevo restablecimiento desde la página de inicio de sesión.</p>';
		$html .= '<p style="font-size:15px;line-height:1.6;margin-top:22px;"><a href="' . $link_h . '" style="display:inline-block;background:#6366f1;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;">Restablecer contraseña</a></p>';
		$html .= '<p style="font-size:13px;line-height:1.5;color:#94a3b8;margin-top:16px;word-break:break-all;">Si el botón no funciona, copie y pegue esta dirección en su navegador:<br><span style="color:#cbd5e1;">' . $link_h . '</span></p>';
		$html .= '<p style="font-size:14px;color:#94a3b8;margin-top:24px;">Si no solicitó esta cuenta, puede ignorar este mensaje o escribirnos a <a href="mailto:soporte@bddcomando.net" style="color:#a5b4fc;">soporte@bddcomando.net</a>.</p>';
		$html .= '<p style="font-size:12px;color:#64748b;margin-top:20px;">— Equipo ' . $sh . '</p>';
		$html .= '</div></div></body></html>';

		$alt = "Estimado/a " . $nombre_completo . ",\n\n";
		$alt .= "Solicitud de restablecimiento de contraseña en " . $site_name . ".\n\n";
		$alt .= "Si usted lo solicitó, abra este enlace en su navegador (válido por tiempo limitado, un solo uso):\n";
		$alt .= $reset_url . "\n\n";
		$alt .= "Si no solicitó esta cuenta, puede ignorar este mensaje o escribirnos a soporte@bddcomando.net.\n\n";
		$alt .= "— Equipo " . $site_name;

		$mail = new PHPMailer();
		$mail->IsSMTP();
		$mail->CharSet = 'UTF-8';
		$mail->Encoding = 'base64';
		$mail->Port = 465;
		$mail->Host = 'mail.bddcomando.net';
		$mail->SMTPAuth = true;
		$mail->SMTPSecure = 'ssl';
		$mail->Username = $smtp_user;
		$mail->Password = $smtp_pass;
		$mail->From = $smtp_user;
		$mail->FromName = $site_name;
		$mail->AddAddress($correo_usuario, $nombre_completo);
		$mail->AddBCC($soporte_bcc, 'Soporte');
		$mail->AddReplyTo($smtp_user, $site_name);
		$mail->WordWrap = 50;
		$mail->IsHTML(true);
		$mail->Subject = $site_name . ' — Restablecimiento de contraseña';
		$mail->Body = $html;
		$mail->AltBody = $alt;

		if (!$mail->Send()) {
			return false;
		}
		return true;
	}
?>