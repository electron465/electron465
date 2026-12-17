<html>
<head>
	<link href="<?php echo __CSS__ ?>tgrid/TGrid.css" rel="stylesheet" type="text/css" media="screen"/>
	<link href="<?php echo __CSS__ ?>tgrid/TGridPrint.css" rel="stylesheet" type="text/css" media="print"/>

	<?php $this -> load -> view("incluir/cabezera.php"); ?>

	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>tgrid/func.js"></script>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>tgrid/tgrid.js"></script>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>tgrid/paginador.js"></script>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>tgrid/xls.js"></script>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>gvistas/gvista.js"></script>
	<script type="text/javascript" src="<?php echo __JSVIEW__ ?>view/archivo.js"></script>
</head>
<body>
	<div id="cabecera"><br>
		<?php $this -> load -> view("menu/buscar.php"); ?>
		<?php echo $Menu; ?>
	</div>
	<div id="medio" >
		<div id="msj_alertas"></div>
		<h2 class="demoHeaders">Archivo (Historial General de Clientes)</h2><br>
		<h3>Usuario Conectado: <?php echo $this -> session -> userdata('usuario'); ?> Fecha: <?php echo date("Y/m/d"); ?></h3><br>

		<div style="margin:10px 0;">
			<label for="cedula"><strong>Cedula o Rif:</strong></label>
			<input type="text" id="cedula" maxlength="12" autocomplete="off" style="width:180px;" />
			<button type="button" onclick="consulta_cliente()">Buscar</button>
		</div>

		<!-- Cliente que ya tiene archivo: solo se muestra el numero -->
		<div id="bloque_existente" style="display:none; margin:10px 0; font-size:16px;">
			Numero de archivo: <strong id="numero_existente"></strong>
		</div>

		<!-- Cliente nuevo: seleccionar ubicacion y guardar -->
		<div id="bloque_nuevo" style="display:none; margin:10px 0;">
			<label for="ubicacion"><strong>Ubicacion:</strong></label>
			<select id="ubicacion" style="width:220px;">
				<option value="">SELECCIONE UBICACION</option>
				<?php foreach ($ubicaciones as $ubc) { ?>
				<option value="<?php echo htmlspecialchars($ubc, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($ubc, ENT_QUOTES, 'UTF-8'); ?></option>
				<?php } ?>
			</select>
			<button type="button" onclick="guardar()">Guardar</button>
		</div>

		<br><h2>Historial:</h2><br>
		<div id='historial'></div>
	</div>

	<!-- Modal con el numero asignado -->
	<div id="modal_numero" style="display:none;">
		<p id="modal_texto" style="font-size:15px;"></p>
		<p style="text-align:center; font-size:26px;"><strong id="modal_numero_valor"></strong></p>
	</div>
</body>
</html>
