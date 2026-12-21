/**
 * @pakacge system.js.views
 */
$( function() {
	$('#tabs').tabs();
	Pendientes();
	CProgramadas();
	Rechazos();
	Aceptaciones();
	PresupuestosPendientes();
	var dates = $( "#fecha_desde, #fecha_hasta" ).datepicker({
		showOn: "button",
		buttonImage: sImg + "calendar.gif",
		buttonImageOnly: true,
		onSelect: function( selectedDate ) {
			var option = this.id == "fecha_desde" ? "minDate" : "maxDate",
			instance = $( this ).data( "datepicker" ),
			date = $.datepicker.parseDate(
			instance.settings.dateFormat ||
			$.datepicker._defaults.dateFormat,
			selectedDate, instance.settings );
			dates.not( this ).datepicker( "option", option, date );
		}
	});
	

	$.datepicker.regional['es'] = {
		closeText : 'Cerrar',
		prevText : '&#x3c;Ant',
		nextText : 'Sig&#x3e;',
		currentText : 'Hoy',
		monthNames : ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
		monthNamesShort : ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
		dayNames : ['Domingo', 'Lunes', 'Martes', 'Mi&eacute;rcoles', 'Jueves', 'Viernes', 'S&aacute;bado'],
		dayNamesShort : ['Dom', 'Lun', 'Mar', 'Mi&eacute;', 'Juv', 'Vie', 'S&aacute;b'],
		dayNamesMin : ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'S&aacute;'],
		weekHeader : 'Sm',
		dateFormat : 'dd/mm/yy',
		firstDay : 1,
		isRTL : false,
		showMonthAfterYear : false,
		yearSuffix : ''
	};
	$.datepicker.setDefaults($.datepicker.regional['es']);
	$( "#fecha_desde" ).datepicker( "option", "dateFormat", "yy-mm-dd" );
	$( "#fecha_hasta" ).datepicker( "option", "dateFormat", "yy-mm-dd" );
	
	$('#cobros').dialog({
			autoOpen: false,
			position: 'top',
			width: "50%",
			height: 500,
			buttons: {
				"Aceptar": function() { 
					Enviar(); 
				},					
				"Cancelar": function() {
					$(this).dialog("close"); 
				}	
			}
		});
});


/**
 *Aceptaciones Formales 
 */
function Aceptaciones() {
	strUrl_Proceso = sUrlP + "PendientesRevision/1";
	$.ajax({
		url : strUrl_Proceso,
		dataType : "json",
		success : function(oEsq) {
			Grid = new TGrid(oEsq,'PendientesRevision','');
			Grid.SetName("PendientesRevision");			
			Grid.SetNumeracion(true);
			Grid.Generar();
		}
	});
}


function verPresupuestoBuzon(cedula) {
	window.location = sUrlP + "registrar?cedula=" + encodeURIComponent(cedula) + "&presupuesto=1";
}

function esquemaPresupuestosBuzon(lista) {
	var cabezera = {
		1: { titulo: "Nro", atributos: "width:50px", buscar: 0 },
		2: { titulo: "Fecha", atributos: "width:140px", buscar: 0 },
		3: { titulo: "Cedula", atributos: "width:90px", buscar: 0 },
		4: { titulo: "Cliente", atributos: "width:280px", buscar: 0 },
		5: { titulo: "Contratos", atributos: "width:80px" },
		6: { titulo: "Total", atributos: "width:90px" },
		7: { titulo: "Ver", tipo: "enlace", funcion: "verPresupuestoBuzon", parametro: "3", metodo: 1, ruta: sUrl + "system/img/botones/abrir.png", atributos: "width:40px;text-align:center;", mantiene: 0 }
	};
	var cuerpo = {};
	$.each(lista, function(i, item) {
		cuerpo[i + 1] = {
			1: item.id,
			2: item.fecha,
			3: item.cedula,
			4: item.nombre,
			5: item.contratos,
			6: Number(item.total).toFixed(2),
			7: ""
		};
	});
	return { Cabezera: cabezera, Cuerpo: cuerpo, Paginador: 10, Origen: "json" };
}

function PresupuestosPendientes() {
	$.ajax({
		url: sUrlP + "listarPresupuestosPendientes",
		type: "POST",
		dataType: "json",
		success: function(resp) {
			if (!resp || !resp.ok) {
				$("#PresupuestosPendientes").html((resp && resp.msg) ? resp.msg : "No se pudieron cargar los presupuestos pendientes.");
				return;
			}
			if (!resp.presupuestos || resp.presupuestos.length === 0) {
				$("#PresupuestosPendientes").html("No hay presupuestos pendientes.");
				return;
			}
			var grid = new TGrid(esquemaPresupuestosBuzon(resp.presupuestos), "PresupuestosPendientes", "");
			grid.SetName("PresupuestosPendientes");
			grid.SetNumeracion(true);
			grid.Generar();
		},
		error: function() {
			$("#PresupuestosPendientes").html("No se pudieron cargar los presupuestos pendientes.");
		}
	});
}

function Pendientes() {
	strUrl_Proceso = sUrlP + "Pendientes";
	$.ajax({
		url : strUrl_Proceso,
		dataType : "json",
		success : function(oEsq) {
			Grid = new TGrid(oEsq,'Pendientes','');
			Grid.SetName("Pendientes");			
			Grid.SetNumeracion(true);
			Grid.Generar();
		}
	});
}

function CProgramadas() {
	strUrl_Proceso = sUrlP + "CProgramadas";
	$.ajax({
		url : strUrl_Proceso,
		dataType : "json",
		success : function(oEsq2) {//alert(oEsq2.sql);
			Grid3 = new TGrid(oEsq2,'C_Programadas','');
			Grid3.SetName("Programadas");			
			Grid3.SetNumeracion(true);
			Grid3.SetXls(true);
			Grid3.Generar();
		}
	});
}

function Rechazos() {
	 
	strUrl_Proceso = sUrlP + "Rechazos";
	$.ajax({
		url : strUrl_Proceso,
		dataType : "json",
		success : function(oEsq) {
			Grid2 = new TGrid(oEsq,'Rechazos','');
			Grid2.SetName("Rechazos");
			Grid2.SetNumeracion(true);
			Grid2.Generar();
		}
	});
}

function Cargar_Monto(voucher,factura){
	strUrl_Proceso = sUrlP + "DataSource_Cobros_Programadas";
	$("#txtVoucher").val(voucher);
	$("#txtFactura").val(factura);
	$.ajax({
			url: strUrl_Proceso,
			type: 'POST',
			data: 'voucher=' + voucher + '&factura=' + factura,
			dataType : "json",
			success: function(oEsqCobros) {
				GridC = new TGrid(oEsqCobros,'tabla_cobros','COBROS REALIZADOS');
				GridC.SetName("COBROS");
				GridC.SetNumeracion(true);
				GridC.Generar();
				$('#cobros').html(htm);				
		} 
	});
	$('#cobros').dialog("open");	
}

function Enviar(){
	strUrl_Proceso = sUrlP + "Agregar_Cobros_Programadas";
	var voucher = $("#txtVoucher").val();
	var factura = $("#txtFactura").val();
	var monto = $("#txtmontocobrado").val();		
	var diaC = $("#txtDiaCobro").val();
	var mesC = $("#txtMesCobro").val();
	var anoC = $("#txtAnoCobro").val();
	var fecha = anoC + "-" + mesC + "-" + diaC;
	var observa = $("#txtDescripcion").val();
	var referencia = $("#txtReferencia").val();
	$("#msj_alertas").html('POR FAVOR ESPERE MIENTRAS SE CARGA EL COBRO');
	$("#msj_alertas").dialog("open");
	$.ajax({
		url: strUrl_Proceso,
		type: 'POST',
		data: 'voucher=' + voucher + '&fecha=' + fecha + '&observa=' + observa + '&cuota=' + monto + '&referencia=' + referencia + '&factura=' + factura,
		success: function(htm) {
			$("#msj_alertas").html(htm);
			Cargar_Monto(voucher);		 	
		}					
	})
}
