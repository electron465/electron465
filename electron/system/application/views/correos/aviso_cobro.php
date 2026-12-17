<?php
/**
 * Plantilla de EJEMPLO: aviso de cobro registrado (todavía no se usa en
 * ningún flujo — sirve de modelo para los correos reales).
 * Variables: $nombre, $cedula, $contrato, $monto, $fecha, $saldo
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<p style="margin:0 0 14px 0;">Estimado(a) <strong><?php echo $e($nombre); ?></strong>,</p>
<p style="margin:0 0 4px 0;">Le informamos que hemos registrado el siguiente pago a su crédito:</p>
<?php echo $this->load->view('correos/_tabla_datos', array('filas' => array(
	'Cédula' => $cedula,
	'Contrato' => $contrato,
	'Fecha del cobro' => $fecha,
	'Monto cobrado' => $monto,
	'Saldo pendiente' => $saldo,
), 'destacar' => 'Monto cobrado'), true); ?>
<p style="margin:0;">Gracias por mantener su crédito al día.</p>
