<html>
<head>
	<?php $this->load->view("incluir/cabezera.php"); ?>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>view/panelCorreo.js?v=<?php echo time(); ?>"></script>
	<style>
		.box-correo { border:1px solid #ccc; border-radius:8px; padding:16px; margin:12px 0; background:#fafafa; max-width:900px; }
		.box-correo.ok { border-color:#2e7d32; background:#f1f8e9; }
		.box-correo.warn { border-color:#ef6c00; background:#fff3e0; }
		.box-correo.error { border-color:#c62828; background:#ffebee; }
		.tabla-correo { width:100%; max-width:900px; border-collapse:collapse; margin-top:8px; }
		.tabla-correo th, .tabla-correo td { border:1px solid #ddd; padding:6px 8px; font-size:13px; text-align:left; vertical-align:top; }
		.tabla-correo th { background:#eee; }
		.tabla-correo tr.fallo { background:#ffebee; }
		.log-smtp { white-space:pre-wrap; font-family:monospace; font-size:12px; background:#263238; color:#eceff1;
			padding:10px; border-radius:6px; max-height:260px; overflow:auto; max-width:900px; }
	</style>
</head>
<body>
<div id="cabecera"><br>
	<?php $this->load->view("menu/buscar.php"); ?>
	<?php echo $Menu; ?>
</div>
<div id="medio">
	<div id="msj_alertas"></div>
	<h2 class="demoHeaders">Correo SES</h2>
	<h3>Usuario: <?php echo $this->session->userdata('usuario'); ?> — <?php echo date('Y/m/d H:i'); ?></h3>

	<div id="estado_config" class="box-correo warn">
		<p>Cargando configuración...</p>
	</div>

	<div class="box-correo">
		<button type="button" id="btnProbarConexion" onclick="probarConexionCorreo();">Probar conexión (no envía)</button>
		<span style="font-size:12px;color:#555;margin-left:8px;">Conecta y se autentica contra el servidor SMTP de SES.</span>
	</div>

	<div class="box-correo">
		<table class="formulario">
			<tr>
				<td style="width:160px;">Plantilla</td>
				<td>
					<select id="cmbPlantillaCorreo" class="inputxt" style="width:240px;" onchange="cambiarPlantillaCorreo();"></select>
					<span style="font-size:12px;color:#555;margin-left:8px;">Se envía con datos de ejemplo.</span>
				</td>
			</tr>
			<tr>
				<td>Para (*)</td>
				<td><input type="text" id="txtCorreoPara" class="inputxt" style="width:420px;" placeholder="correo@ejemplo.com (varios: separados por coma)" /></td>
			</tr>
			<tr>
				<td>Asunto</td>
				<td><input type="text" id="txtCorreoAsunto" class="inputxt" style="width:420px;" placeholder="(asunto de la plantilla)" /></td>
			</tr>
			<tr>
				<td>Mensaje<br><small style="color:#777;">(solo plantilla "prueba")</small></td>
				<td><textarea id="txtCorreoMensaje" class="inputxt" style="width:420px;height:110px;"
					placeholder="Este es un correo de prueba enviado desde la plataforma por Amazon SES."></textarea></td>
			</tr>
		</table>
		<br>
		<button type="button" id="btnEnviarPrueba" onclick="enviarCorreoPrueba();">Enviar correo de prueba</button>
	</div>

	<h3 style="margin-top:16px;">Vista previa del diseño</h3>
	<iframe id="vista_previa_correo" style="width:100%;max-width:900px;height:720px;border:1px solid #ccc;border-radius:8px;background:#eef1f5;"></iframe>

	<div id="resultado_correo" style="display:none;">
		<div id="resultado_msg" class="box-correo"></div>
		<h3>Detalle de la conversación SMTP</h3>
		<div id="resultado_log" class="log-smtp"></div>
	</div>

	<h3 style="margin-top:16px;">Últimos envíos</h3>
	<div id="contenedor_historial_correo"></div>

	<h3 style="margin-top:24px;">Correos bloqueados (rebote permanente o queja)</h3>
	<p style="font-size:12px;color:#555;max-width:900px;">
		A estos correos ya no se les envía nada. Desbloquee solo si el cliente corrigió o confirmó su correo.
	</p>
	<div id="contenedor_bloqueados_correo"></div>

	<div class="box-correo" style="margin-top:12px;">
		<strong>Simular aviso de AWS (prueba local)</strong><br>
		<input type="text" id="txtCorreoSimular" class="inputxt" style="width:300px;" placeholder="correo@ejemplo.com" />
		<select id="cmbTipoSimular" class="inputxt">
			<option value="Bounce">Rebote permanente</option>
			<option value="Complaint">Queja (spam)</option>
		</select>
		<button type="button" onclick="simularEventoCorreo();">Simular</button>
		<br><small style="color:#777;">Bloquea el correo igual que un aviso real de SES, sin pasar por AWS.</small>
	</div>

	<h3 style="margin-top:16px;">Avisos recibidos de AWS</h3>
	<div id="contenedor_eventos_correo"></div>
</div>
</body>
</html>
