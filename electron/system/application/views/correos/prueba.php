<?php
/**
 * Plantilla: correo de prueba (Panel → Correo SES).
 * Variables: $mensaje, $usuario, $fecha, $servidor
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<p style="margin:0 0 14px 0;">Hola,</p>
<p style="margin:0 0 14px 0;"><?php echo nl2br($e($mensaje)); ?></p>
<p style="margin:0 0 4px 0;">Si recibiste este correo, el envío por <strong>Amazon SES</strong> está funcionando correctamente.</p>
<?php echo $this->load->view('correos/_tabla_datos', array('filas' => array(
	'Enviado por' => $usuario,
	'Fecha' => $fecha,
	'Servidor' => $servidor,
)), true); ?>
