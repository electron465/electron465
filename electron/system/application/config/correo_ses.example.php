<?php if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
| Plantilla de configuración del envío de correos por Amazon SES.
|
| Copie este archivo como "correo_ses.php" en esta misma carpeta y complete
| los valores. "correo_ses.php" tiene la clave SMTP: NO se sube a git
| (está en .gitignore) y debe crearse a mano en cada servidor.
*/

// Servidor SMTP (endpoint de SES / Mail Manager).
$config['correo_ses']['host'] = 'xxxxxxxx.fips.xxxx.mail-manager-smtp.amazonaws.com';
// 587 = STARTTLS ('tls') | 465 = SSL directo ('ssl').
$config['correo_ses']['puerto'] = 587;
$config['correo_ses']['seguridad'] = 'tls';

// Credenciales SMTP.
$config['correo_ses']['usuario'] = 'inp-xxxxxxxxxxxxxxxxxxxxxxxxxx';
$config['correo_ses']['clave'] = '';

// Remitente: debe ser una dirección del dominio verificado en SES.
$config['correo_ses']['remitente_email'] = 'notificaciones@su-dominio.com';
$config['correo_ses']['remitente_nombre'] = 'Electron 465';
// Opcional: a dónde llegan las respuestas ('' = al remitente).
$config['correo_ses']['responder_a'] = '';

// Segundos máximos esperando al servidor SMTP.
$config['correo_ses']['timeout'] = 20;

// Rebotes y quejas (Correo_eventos): ARN de los temas SNS de los que se
// aceptan avisos en /index.php/ses_eventos/sns. Vacío = no se acepta ninguno.
// Ej.: 'arn:aws:sns:us-east-1:684435809073:ses-electron-rebotes'
$config['correo_ses']['sns_topics'] = array();
