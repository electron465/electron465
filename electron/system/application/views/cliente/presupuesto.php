<style>
	#presupuestoBox { width: 100%; box-sizing: border-box; }
	#presupuestoBox .linea-presupuesto { box-sizing: border-box; width: 100%; }
	#presupuestoBox .formulario { width: 100%; }
	#presupuestoBox .pre-nomina, #presupuestoBox .pre-linaje { width: 100%; max-width: 640px; }
	#presupuestoPendientes { margin-top: 18px; }
	#presupuestoPendientes h3 { margin: 0 0 8px; color: #6b4a1b; font-size: 14px; }
	#presupuestoLista { width: 100%; }
	#presupuestoLista .TGrid img { width: 16px; height: 16px; }
	#presupuestoBox .linea-presupuesto { border: 1px solid #d7c4a3; background: #fffaf2; border-radius: 8px; margin: 10px 0; padding: 10px 12px; }
	#presupuestoBox .linea-presupuesto legend { color: #6b4a1b; font-weight: bold; padding: 0 6px; }
	#presupuestoBox .acciones-pre { margin: 12px 0; }
	#presupuestoBox .btn-pre { margin-right: 6px; padding: 7px 12px; border: 1px solid #8a6840; border-radius: 6px; background: #f7f1e6; color: #4a3414; cursor: pointer; font-weight: bold; }
	#presupuestoBox .btn-pre:hover { background: #efe0c4; }
	#presupuestoBox .btn-pre:active { background: #e2cfaa; }
	#presupuestoBox .btn-pre-crear { background: #6b4a1b; color: #fff; border-color: #6b4a1b; }
	#presupuestoBox .btn-pre-crear:hover { background: #573c16; }
	#presupuestoBox .btn-pre[disabled] { opacity: 0.65; cursor: wait; }
	#presupuestoEstado { display: none; margin: 8px 0; padding: 8px 10px; border-radius: 6px; background: #fff4d8; color: #6b4a1b; }
	#presupuestoEstado img { vertical-align: middle; margin-right: 6px; }
	#presupuestoEstado.error { background: #fdecea; color: #8a1c13; }
	#presupuestoEstado.ok { background: #e7f6ea; color: #1d6b32; }
	.pre-resultado { margin-top: 10px; }
	.pre-contrato { border: 1px solid #c9b48a; border-radius: 8px; overflow: hidden; background: #fff; }
	.pre-acordeon { width: 100%; margin: 0; padding: 8px 12px; border: 0; background: #6b4a1b; color: #fff; font-size: 13px; text-align: left; cursor: pointer; }
	.pre-acordeon span { float: right; font-weight: normal; }
	.pre-datos { width: 100%; border-collapse: collapse; }
	.pre-datos td { padding: 6px 10px; border-bottom: 1px solid #f0e6d4; font-size: 12px; }
	.pre-datos td.eti { width: 150px; color: #6b4a1b; }
	.pre-datos td.num { text-align: right; font-weight: bold; }
	.pre-pagos { width: 100%; border-collapse: collapse; }
	.pre-pagos th { background: #f3e6cf; color: #6b4a1b; padding: 6px; font-size: 12px; text-align: left; }
	.pre-pagos td { padding: 5px 8px; border-bottom: 1px solid #f0e6d4; font-size: 12px; }
	.pre-pagos tr:nth-child(even) td { background: #fffaf2; }
	.pre-pagos td.num { text-align: right; }
	.pre-total { padding: 8px 12px; background: #f7f1e6; font-weight: bold; }
</style>
<div id="presupuestoBox">
	<p>La nómina y el linaje salen de la ficha del cliente consultado.</p>
	<div id="presupuestoLineas"></div>
	<p class="acciones-pre">
		<input type="button" class="btn-pre" id="btnPresupuestoAgregar" value="Agregar otro tipo de contrato">
		<input type="button" class="btn-pre" id="btnPresupuestoGenerar" value="Generar">
		<input type="button" class="btn-pre" id="btnPresupuestoGuardar" value="Guardar" style="display:none;">
		<input type="button" class="btn-pre btn-pre-crear" id="btnPresupuestoCrear" value="Crear" style="display:none;">
	</p>
	<div id="presupuestoEstado"></div>
	<div id="presupuestoResumen"></div>
	<div id="presupuestoPendientes">
		<h3>Presupuestos pendientes</h3>
		<div id="presupuestoLista">Cargando presupuestos pendientes...</div>
	</div>
</div>
