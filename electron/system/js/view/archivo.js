$(function() {
	$("#modal_numero").dialog({
		autoOpen : false,
		modal : true,
		width : 380,
		title : 'Archivo',
		close : function() {
			limpiar();
		},
		buttons : {
			"Aceptar" : function() {
				$(this).dialog('close');
			}
		}
	});
	$("#cedula").keypress(function(e) {
		if (e.which == 13) {
			e.preventDefault();
			consulta_cliente();
		}
	});
	$("#cedula").focus();
});

var consulta_seq = 0;

/*
 * Al consultar la cedula:
 * - si ya tiene archivo, muestra solo el numero
 * - si no tiene, muestra el combo de ubicacion para guardar
 */
function consulta_cliente() {
	var cedula = $.trim($("#cedula").val());
	var seq = ++consulta_seq;
	ocultar_bloques();
	if (cedula === '') {
		$("#historial").html("");
		return false;
	}
	$.ajax({
		url : sUrlP + "Consulta_Numero_Carchivo",
		data : {
			cedula : cedula
		},
		type : 'POST',
		dataType : "json",
		success : function(o) {
			if (seq !== consulta_seq) {
				return;
			}
			if (o.existe == 1) {
				$("#numero_existente").text(o.numero);
				$("#bloque_existente").show();
			} else {
				$("#ubicacion").val('');
				$("#bloque_nuevo").show();
			}
			carga_historial(cedula);
		}
	});
	return false;
}

function carga_historial(cedula) {
	$.ajax({
		url : sUrlP + "Consulta_Carchivo",
		data : {
			cedula : cedula
		},
		type : 'POST',
		dataType : "json",
		success : function(oEsq) {
			$("#historial").html("");
			if (oEsq.msj == 1) {
				Grid = new TGrid(oEsq, 'historial', 'Historial Cliente ' + cedula);
				Grid.SetName("Historial");
				Grid.Generar();
			} else {
				$("#historial").html("No posee registros en el historial");
			}
		}
	});
}

/*
 * Guarda el archivo de un cliente nuevo y muestra el numero asignado en un modal
 */
function guardar() {
	var cedula = $.trim($("#cedula").val());
	var ubc = $("#ubicacion option:selected").val();
	if (cedula === '') {
		mostrar_modal('Aviso', 'Debe indicar la cedula');
		return false;
	}
	// Si no se selecciona ubicacion, el servidor asigna Merida (Principal)
	$.ajax({
		url : sUrlP + "Guarda_Carchivo",
		data : {
			cedula : cedula,
			ubicacion : ubc
		},
		type : 'POST',
		dataType : "json",
		success : function(o) {
			if (o.ok == 1) {
				mostrar_modal('Archivo registrado', 'Se asigno el numero de archivo:', o.numero);
			} else if (o.numero) {
				mostrar_modal('Archivo existente', o.msj + '. Numero de archivo:', o.numero);
			} else {
				mostrar_modal('Aviso', o.msj);
			}
		}
	});
	return false;
}

function mostrar_modal(titulo, texto, numero) {
	$("#modal_numero").dialog('option', 'title', titulo);
	$("#modal_texto").text(texto);
	$("#modal_numero_valor").text(numero ? numero : '');
	$("#modal_numero").dialog('open');
}

function ocultar_bloques() {
	$("#bloque_existente").hide();
	$("#bloque_nuevo").hide();
	$("#numero_existente").text('');
}

function limpiar() {
	$("#cedula").val('');
	$("#ubicacion").val('');
	ocultar_bloques();
	$("#historial").html("");
	$("#cedula").focus();
}
