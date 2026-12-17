<?php
/**
 * Diseño base de TODOS los correos (encabezado con logo, cuerpo, pie).
 * No se usa directo: Correo_ses::enviarPlantilla() renderiza la plantilla
 * del correo (views/correos/<plantilla>.php) y la mete aquí en $contenido.
 *
 * Variables:
 *   $contenido   HTML ya renderizado de la plantilla (obligatorio)
 *   $titulo      Título grande del correo
 *   $preheader   Texto corto que los clientes de correo muestran junto al asunto
 *   $boton       array('texto' => ..., 'url' => ...) — botón opcional
 *   $logo_src    'cid:...' en el correo real, URL http en la vista previa
 *
 * Reglas de HTML para correo (Gmail/Outlook no soportan CSS moderno):
 * tablas para maquetar, estilos en línea, ancho máximo 600px, sin JS,
 * sin fuentes externas, imágenes con width/alt explícitos.
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$azul = '#004a7e';
$rojo = '#da0b1f';
$titulo = isset($titulo) ? $titulo : '';
$preheader = isset($preheader) ? $preheader : '';
$boton = isset($boton) && is_array($boton) && !empty($boton['url']) ? $boton : null;
$logo_src = isset($logo_src) ? $logo_src : '';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="x-apple-disable-message-reformatting">
<title><?php echo $e($titulo); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#eef1f5;">
<?php if ($preheader !== ''): ?>
<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#eef1f5;"><?php echo $e($preheader); ?>&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;</div>
<?php endif; ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef1f5;">
	<tr>
		<td align="center" style="padding:32px 12px;">
			<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"
				style="width:100%;max-width:600px;background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dde3ea;">
				<!-- Franja de marca -->
				<tr>
					<td style="height:6px;line-height:6px;font-size:0;background-color:<?php echo $azul; ?>;">&nbsp;</td>
				</tr>
				<!-- Encabezado -->
				<tr>
					<td align="center" style="padding:28px 32px 16px 32px;">
						<?php if ($logo_src !== ''): ?>
						<img src="<?php echo $e($logo_src); ?>" width="120" alt="Grupo Electrón 465"
							style="display:block;width:120px;max-width:120px;height:auto;border:0;outline:none;text-decoration:none;">
						<?php else: ?>
						<span style="font-family:Arial,Helvetica,sans-serif;font-size:22px;font-weight:bold;color:<?php echo $azul; ?>;">Grupo Electrón 465</span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td align="center" style="padding:0 32px;">
						<table role="presentation" cellpadding="0" cellspacing="0" border="0">
							<tr><td style="width:56px;height:3px;line-height:3px;font-size:0;background-color:<?php echo $rojo; ?>;border-radius:2px;">&nbsp;</td></tr>
						</table>
					</td>
				</tr>
				<?php if ($titulo !== ''): ?>
				<tr>
					<td align="center" style="padding:20px 40px 4px 40px;font-family:Arial,Helvetica,sans-serif;font-size:22px;line-height:30px;font-weight:bold;color:<?php echo $azul; ?>;">
						<?php echo $e($titulo); ?>
					</td>
				</tr>
				<?php endif; ?>
				<!-- Contenido -->
				<tr>
					<td style="padding:20px 40px 8px 40px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:24px;color:#33414e;">
						<?php echo $contenido; ?>
					</td>
				</tr>
				<?php if ($boton): ?>
				<tr>
					<td align="center" style="padding:16px 40px 8px 40px;">
						<table role="presentation" cellpadding="0" cellspacing="0" border="0">
							<tr>
								<td align="center" style="border-radius:8px;background-color:<?php echo $azul; ?>;">
									<a href="<?php echo $e($boton['url']); ?>" target="_blank"
										style="display:inline-block;padding:13px 30px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:8px;">
										<?php echo $e(isset($boton['texto']) ? $boton['texto'] : 'Ver más'); ?>
									</a>
								</td>
							</tr>
						</table>
					</td>
				</tr>
				<?php endif; ?>
				<tr><td style="height:28px;line-height:28px;font-size:0;">&nbsp;</td></tr>
				<!-- Pie -->
				<tr>
					<td style="padding:22px 40px;background-color:#f6f8fa;border-top:1px solid #e6ebf0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#7b8794;" align="center">
						<strong style="color:#4a5866;">Grupo Electrón 465 C.A.</strong> &middot; RIF J-29837846-8<br>
						Este es un correo automático, por favor no responda a este mensaje.<br>
						&copy; <?php echo date('Y'); ?> Grupo Electrón 465. Todos los derechos reservados.
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
