<html>
<head>
	<?php $this->load->view("incluir/cabezera.php"); ?>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>view/panelTipoPlan.js?v=20261221"></script>
	<style>
		.box-plan { border:1px solid #ccc; border-radius:8px; padding:16px; margin:12px 0; background:#fafafa; max-width:720px; }
		.tabla-plan { width:100%; max-width:720px; border-collapse:collapse; margin-top:8px; }
		.tabla-plan th, .tabla-plan td { border:1px solid #ddd; padding:6px 8px; font-size:13px; text-align:left; }
		.tabla-plan th { background:#eee; }
	</style>
</head>
<body>
<div id="cabecera"><br>
	<?php $this->load->view("menu/buscar.php"); ?>
	<?php echo $Menu; ?>
</div>
<div id="medio">
	<div id="msj_alertas"></div>
	<h2 class="demoHeaders">Tipos de plan</h2>
	<h3>Usuario: <?php echo $this->session->userdata('usuario'); ?> — <?php echo date('Y/m/d'); ?></h3>
	<div class="box-plan">
		<input type="hidden" id="planId" value="0">
		<table class="formulario">
			<tr>
				<td style="width:140px;">Nombre del plan:</td>
				<td><input type="text" id="planNombre" style="width:280px;"></td>
			</tr>
			<tr>
				<td>Porcentaje del plan:</td>
				<td><input type="text" id="planPorcentaje" style="width:80px;"> %</td>
			</tr>
			<tr>
				<td></td>
				<td>
					<input type="button" id="btnGuardarPlan" value="Guardar plan">
					<input type="button" id="btnLimpiarPlan" value="Nuevo">
				</td>
			</tr>
		</table>
		<p id="planMensaje"></p>
	</div>
	<table class="tabla-plan" id="tablaPlanes">
		<thead>
			<tr><th>Plan</th><th>Porcentaje</th><th></th></tr>
		</thead>
		<tbody></tbody>
	</table>
</div>
</body>
</html>
