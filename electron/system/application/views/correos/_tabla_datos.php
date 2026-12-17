<?php
/**
 * Componente reutilizable: recuadro con pares "etiqueta: valor".
 * Uso dentro de una plantilla:
 *   echo $this->load->view('correos/_tabla_datos', array('filas' => array(
 *       'Cédula' => 'V-12.345.678', 'Monto' => 'Bs. 1.000,00',
 *   ), 'destacar' => 'Monto'), true);
 * 'destacar' (opcional): etiqueta cuya fila se resalta (ej. el monto).
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$destacar = isset($destacar) ? $destacar : '';
?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
	style="margin:18px 0;border:1px solid #e3e8ee;border-radius:10px;border-collapse:separate;background-color:#fafbfc;">
<?php $i = 0; foreach ($filas as $etiqueta => $valor): $resaltar = ($etiqueta === $destacar); ?>
	<tr>
		<td style="padding:11px 16px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#6b7785;<?php echo $i > 0 ? 'border-top:1px solid #e3e8ee;' : ''; ?>" width="42%">
			<?php echo $e($etiqueta); ?>
		</td>
		<td align="right" style="padding:11px 16px;font-family:Arial,Helvetica,sans-serif;font-size:<?php echo $resaltar ? '17px' : '14px'; ?>;font-weight:bold;color:<?php echo $resaltar ? '#004a7e' : '#2b3742'; ?>;<?php echo $i > 0 ? 'border-top:1px solid #e3e8ee;' : ''; ?>">
			<?php echo $e($valor); ?>
		</td>
	</tr>
<?php $i++; endforeach; ?>
</table>
