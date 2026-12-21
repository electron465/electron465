var presupuestoCantidad = 0;
var presupuestoCliente = { nominas: [], linajes: [], nomina: "", linaje: "" };
var presupuestoGenerado = false;
var presupuestoMostrado = false;
var presupuestoRecalculo = null;

$(function() {
	$("#btnPresupuestoAgregar").click(function() {
		agregarLineaPresupuesto();
		marcarPresupuestoGenerado(false);
	});
	$("#btnPresupuestoGenerar").click(function() {
		enviarPresupuesto(false);
	});
	$("#btnPresupuestoCrear").click(function() {
		enviarPresupuesto(true);
	});
	$("#btnPresupuestoGuardar").click(function() {
		guardarPresupuesto();
	});
	$("#presupuestoLineas").delegate(".pre-meses, .pre-dia, .pre-mes, .pre-ano, .pre-periocidad", "change", function() {
		var caja = $(this).closest(".linea-presupuesto");
		if ($(this).hasClass("pre-periocidad")) {
			posicionarDiaCobro(caja);
		}
		calcularFinCobro(caja);
	});
	$("#presupuestoLineas").delegate("input, select", "change keyup", function() {
		marcarPresupuestoGenerado(false);
	});
	$("#presupuestoLineas").delegate(".pre-monto, .pre-cuota", "keyup change", function() {
		programarRecalculoPresupuesto();
	});
	$("#presupuestoLineas").delegate(".pre-meses", "change", function() {
		programarRecalculoPresupuesto();
	});
	if ($("#presupuestoLineas").children().length === 0) {
		agregarLineaPresupuesto();
	}
	$("#tabs ul li a[href='#tabs-5']").click(function() {
		cargarDatosPresupuestoCliente();
		cargarPresupuestosPendientes();
	});
	abrirPresupuestoDesdeBuzon();
	cargarPresupuestosPendientes();
});

function parametroUrl(nombre) {
	var busqueda = window.location.search.replace(/^\?/, "").split("&");
	for (var i = 0; i < busqueda.length; i++) {
		var partes = busqueda[i].split("=");
		if (decodeURIComponent(partes[0] || "") === nombre) {
			return decodeURIComponent(partes[1] || "");
		}
	}
	return "";
}

function abrirPresupuestoDesdeBuzon() {
	var cedula = parametroUrl("cedula").replace(/\D/g, "");
	if (!cedula || parametroUrl("presupuesto") !== "1") {
		return;
	}
	$("#txtCedula").val(cedula);
	if (typeof consultar_clientes === "function") {
		consultar_clientes();
	}
	$("#tabs").tabs("option", "selected", 1);
}

function cargarDatosPresupuestoCliente() {
	var cedula = $("#txtCedula").val();
	if (!cedula) {
		presupuestoCliente = { nominas: [], linajes: [], nomina: "", linaje: "" };
		aplicarDatosPresupuestoCliente();
		return;
	}
	$.ajax({
		url: sUrlP + "datosPresupuestoCliente",
		type: "POST",
		dataType: "json",
		data: { cedula: cedula },
		success: function(resp) {
			if (!resp.ok) {
				presupuestoCliente = { nominas: [], linajes: [], nomina: "", linaje: "" };
			} else {
				presupuestoCliente = resp;
			}
			aplicarDatosPresupuestoCliente();
		}
	});
}

function aplicarDatosPresupuestoCliente() {
	$(".linea-presupuesto").each(function() {
		var caja = $(this);
		caja.find(".pre-nomina").html(opcionesNomina());
		caja.find(".pre-linaje").html(opcionesLinaje());
		if (presupuestoCliente.nomina) {
			caja.find(".pre-nomina").val(presupuestoCliente.nomina);
		}
		if (presupuestoCliente.linaje) {
			caja.find(".pre-linaje").val(presupuestoCliente.linaje);
		}
	});
}

function opcionesNomina() {
	return opcionesCliente(presupuestoCliente.nominas, "Consulte el cliente");
}

function opcionesLinaje() {
	return opcionesCliente(presupuestoCliente.linajes, "Consulte el cliente");
}

function opcionesCliente(lista, vacio) {
	var html = "";
	if (!lista || lista.length === 0) {
		return "<option value=\"\">" + vacio + "</option>";
	}
	$.each(lista, function(i, nombre) {
		html += "<option>" + nombre + "</option>";
	});
	return html;
}

function opcionesNumero(desde, hasta, texto) {
	var html = "<option value=\"0\">" + texto + "</option>";
	for (var i = desde; i <= hasta; i++) {
		html += "<option value=\"" + i + "\">" + i + "</option>";
	}
	return html;
}

function agregarLineaPresupuesto() {
	presupuestoCantidad++;
	var n = presupuestoCantidad;
	var hoy = new Date();
	var html = "<fieldset class=\"linea-presupuesto\" data-linea=\"" + n + "\">";
	html += "<legend>Contrato " + n + "</legend>";
	html += "<table class=\"formulario\" style=\"width:100%;\">";
	html += "<tr><td style=\"width:180px;\">Monto a solicitar:</td><td><input type=\"text\" class=\"pre-monto\" style=\"width:140px;\"></td></tr>";
	html += "<tr><td>Meses:</td><td><select class=\"pre-meses\" style=\"width:80px;\">" + opcionesNumero(1, 100, "Meses") + "</select></td></tr>";
	html += "<tr><td>Monto por cuota:</td><td><input type=\"text\" class=\"pre-cuota\" style=\"width:140px;\"></td></tr>";
	html += "<tr><td>Tipo de contrato:</td><td><select class=\"pre-tipo\" style=\"width:260px;\">";
	html += "<option value=\"0\">UNICO</option>";
	html += "<option value=\"1\">ESPECIAL - AGUINALDOS</option>";
	html += "<option value=\"2\">ESPECIAL - VACACIONES</option>";
	html += "<option value=\"7\">ESPECIAL - COSECHAEXPRESS</option>";
	html += "</select></td></tr>";
	html += "<tr><td>Nómina:</td><td><select class=\"pre-nomina\">" + opcionesNomina() + "</select></td></tr>";
	html += "<tr><td>Linaje:</td><td><select class=\"pre-linaje\">" + opcionesLinaje() + "</select></td></tr>";
	html += "<tr><td>Periodicidad:</td><td><select class=\"pre-periocidad\" style=\"width:220px;\">";
	html += "<option value=\"4\">MENSUAL</option>";
	html += "<option value=\"9\">MENSUAL- BONOEXPRESS</option>";
	html += "<option value=\"0\">SEMANAL</option>";
	html += "<option value=\"2\">QUINCENAL 15 - 30</option>";
	html += "<option value=\"3\">QUINCENAL 10 - 25</option>";
	html += "<option value=\"5\">Mensual - 15</option>";
	html += "<option value=\"6\">Mensual - 30</option>";
	html += "<option value=\"9\" data-dia=\"25\">MENSUAL-25</option>";
	html += "</select></td></tr>";
	html += "<tr><td>Inicio de cobro:</td><td>";
	html += "<select class=\"pre-dia\" style=\"width:70px;\">" + opcionesNumero(1, 31, "Día") + "</select> ";
	html += "<select class=\"pre-mes\" style=\"width:70px;\">" + opcionesNumero(1, 12, "Mes") + "</select> ";
	html += "<select class=\"pre-ano\" style=\"width:80px;\">" + opcionesNumero(2022, 2030, "Año") + "</select>";
	html += "</td></tr>";
	html += "<tr><td>Fin de cobro:</td><td>";
	html += "<select class=\"pre-fin-dia\" style=\"width:70px;\" disabled=\"disabled\">" + opcionesNumero(1, 31, "Día") + "</select> ";
	html += "<select class=\"pre-fin-mes\" style=\"width:70px;\" disabled=\"disabled\">" + opcionesNumero(1, 12, "Mes") + "</select> ";
	html += "<select class=\"pre-fin-ano\" style=\"width:80px;\" disabled=\"disabled\">" + opcionesNumero(2022, 2040, "Año") + "</select>";
	html += "</td></tr>";
	html += "</table><div class=\"pre-resultado\"></div></fieldset>";
	$("#presupuestoLineas").append(html);
	var caja = $("#presupuestoLineas .linea-presupuesto").filter(":last");
	caja.find(".pre-meses").val("12");
	caja.find(".pre-periocidad").val("4");
	caja.find(".pre-dia").val(String(hoy.getDate()));
	caja.find(".pre-mes").val(String(hoy.getMonth() + 1));
	caja.find(".pre-ano").val(String(hoy.getFullYear()));
	if (presupuestoCliente.nomina) {
		caja.find(".pre-nomina").val(presupuestoCliente.nomina);
	}
	if (presupuestoCliente.linaje) {
		caja.find(".pre-linaje").val(presupuestoCliente.linaje);
	}
	calcularFinCobro(caja);
}

function calcularFinCobro(caja) {
	var meses = parseInt(caja.find(".pre-meses").val(), 10);
	var dia = parseInt(caja.find(".pre-dia").val(), 10);
	var mes = parseInt(caja.find(".pre-mes").val(), 10);
	var ano = parseInt(caja.find(".pre-ano").val(), 10);
	var periocidad = caja.find(".pre-periocidad").val();
	if (!meses || !dia || !mes || !ano) {
		caja.find(".pre-fin-dia, .pre-fin-mes, .pre-fin-ano").val("0");
		return;
	}
	var bases = { "0": 0.25, "2": 0.5, "3": 0.5, "4": 1, "5": 1, "6": 1, "9": 1 };
	var base = bases[periocidad] || 1;
	var tiempo = (meses - 1) * base;
	var picado = String(tiempo).split(".");
	var anoFin = parseInt(parseInt(picado[0], 10) / 12, 10) + ano;
	var mesPaso = parseInt(picado[0], 10) % 12;
	var diaFin = dia;
	if (picado[1] === "25") {
		diaFin += 7;
	} else if (picado[1] === "5") {
		diaFin += 15;
	} else if (picado[1] === "75") {
		diaFin += 21;
	}
	if (diaFin > 30) {
		mesPaso += 1;
		diaFin -= 30;
	}
	var suma = mesPaso + mes;
	if (suma > 12) {
		anoFin += 1;
		mesPaso = suma - 12;
	} else {
		mesPaso = suma;
	}
	var ultimo = new Date(anoFin, mesPaso, 0).getDate();
	if (diaFin > ultimo) {
		diaFin = ultimo;
	}
	if (caja.find(".pre-fin-ano option[value='" + anoFin + "']").length === 0) {
		caja.find(".pre-fin-ano").append($("<option></option>").val(String(anoFin)).text(String(anoFin)));
	}
	caja.find(".pre-fin-dia").val(String(diaFin));
	caja.find(".pre-fin-mes").val(String(mesPaso));
	caja.find(".pre-fin-ano").val(String(anoFin));
}

function posicionarDiaCobro(caja) {
	var opcion = caja.find(".pre-periocidad option:selected");
	var periocidad = opcion.val();
	var dia = opcion.attr("data-dia") || "";
	if (periocidad === "2" || periocidad === "5") {
		dia = "15";
	} else if (periocidad === "3") {
		dia = "10";
	} else if (periocidad === "6") {
		dia = "30";
	}
	if (dia !== "") {
		caja.find(".pre-dia").val(dia);
	}
}

function leerLineasPresupuesto() {
	var lineas = [];
	$("#presupuestoLineas .linea-presupuesto").each(function() {
		var caja = $(this);
		posicionarDiaCobro(caja);
		var dia = caja.find(".pre-dia").val();
		var mes = caja.find(".pre-mes").val();
		var ano = caja.find(".pre-ano").val();
		var inicio = "";
		if (dia !== "0" && mes !== "0" && ano !== "0") {
			var ultimo = new Date(parseInt(ano, 10), parseInt(mes, 10), 0).getDate();
			if (parseInt(dia, 10) > ultimo) {
				dia = String(ultimo);
			}
			inicio = ano + "-" + (mes.length < 2 ? "0" + mes : mes) + "-" + (dia.length < 2 ? "0" + dia : dia);
		}
		lineas.push({
			monto: caja.find(".pre-monto").val(),
			cuota: caja.find(".pre-cuota").val(),
			tipo: caja.find(".pre-tipo").val(),
			nomina: caja.find(".pre-nomina").val(),
			linaje: caja.find(".pre-linaje").val(),
			meses: caja.find(".pre-meses").val(),
			periocidad: caja.find(".pre-periocidad").val(),
			periocidad_nombre: caja.find(".pre-periocidad option:selected").text(),
			inicio: inicio
		});
	});
	return lineas;
}

function estadoPresupuesto(texto, clase, cargando) {
	var html = "";
	if (cargando) {
		html += "<img src=\"" + sUrl + "system/img/cargando.gif\" alt=\"\">";
	}
	html += texto;
	$("#presupuestoEstado").removeClass("error ok").addClass(clase || "").html(html).show();
}

function marcarPresupuestoGenerado(generado) {
	presupuestoGenerado = generado;
	if (generado) {
		$("#btnPresupuestoCrear").show();
		$("#btnPresupuestoGuardar").show();
	} else {
		$("#btnPresupuestoCrear").hide();
		$("#btnPresupuestoGuardar").hide();
	}
}

function programarRecalculoPresupuesto() {
	if (!presupuestoMostrado) {
		return;
	}
	if (presupuestoRecalculo) {
		clearTimeout(presupuestoRecalculo);
	}
	presupuestoRecalculo = setTimeout(function() {
		recalcularPresupuesto();
	}, 400);
}

function presupuestoListoParaCalculo() {
	var listo = true;
	$(".linea-presupuesto").each(function() {
		var caja = $(this);
		if (!$.trim(caja.find(".pre-monto").val()) || !$.trim(caja.find(".pre-cuota").val()) || caja.find(".pre-meses").val() === "0") {
			listo = false;
		}
	});
	return listo;
}

function recalcularPresupuesto() {
	if (!presupuestoMostrado || !presupuestoListoParaCalculo()) {
		return;
	}
	estadoPresupuesto("Recalculando el plan de pagos...", "", true);
	$.ajax({
		url: sUrlP + "calcularPresupuesto",
		type: "POST",
		dataType: "json",
		data: {
			cedula: $("#txtCedula").val(),
			lineas: JSON.stringify(leerLineasPresupuesto())
		},
		success: function(resp) {
			if (!resp || !resp.ok) {
				marcarPresupuestoGenerado(false);
				estadoPresupuesto((resp && resp.msg) ? resp.msg : "No se pudo recalcular el plan.", "error", false);
				return;
			}
			mostrarResumenPresupuesto(resp, false);
			marcarPresupuestoGenerado(true);
			estadoPresupuesto("Plan recalculado.", "ok", false);
		},
		error: function() {
			marcarPresupuestoGenerado(false);
			estadoPresupuesto("No se pudo recalcular el plan.", "error", false);
		}
	});
}

function botonesPresupuesto(activos) {
	$("#btnPresupuestoAgregar, #btnPresupuestoGenerar, #btnPresupuestoCrear, #btnPresupuestoGuardar").attr("disabled", !activos);
	$("#btnPresupuestoGenerar").val(activos ? "Generar" : "Generando...");
	$("#btnPresupuestoCrear").val(activos ? "Crear" : "Creando...");
	$("#btnPresupuestoGuardar").val(activos ? "Guardar" : "Guardando...");
}

function limpiarContratoPresupuesto() {
	if (presupuestoRecalculo) {
		clearTimeout(presupuestoRecalculo);
		presupuestoRecalculo = null;
	}
	presupuestoMostrado = false;
	presupuestoCantidad = 0;
	$("#presupuestoLineas").empty();
	$("#presupuestoResumen").empty();
	$("#presupuestoEstado").hide().removeClass("error ok").html("");
	agregarLineaPresupuesto();
	marcarPresupuestoGenerado(false);
}

function guardarPresupuesto() {
	var cedula = $("#txtCedula").val();
	if (!cedula) {
		modalPresupuesto("Indique la cédula del cliente.");
		return;
	}
	if (!presupuestoGenerado) {
		modalPresupuesto("Primero genere el plan de pagos.");
		return;
	}
	botonesPresupuesto(false);
	modalPresupuesto("<img src=\"" + sUrl + "system/img/cargando.gif\" alt=\"\"> Guardando el presupuesto...", {});
	$.ajax({
		url: sUrlP + "guardarPresupuesto",
		type: "POST",
		dataType: "json",
		data: {
			cedula: cedula,
			lineas: JSON.stringify(leerLineasPresupuesto())
		},
		success: function(resp) {
			if (!resp || !resp.ok) {
				modalPresupuesto((resp && resp.msg) ? resp.msg : "No se pudo guardar el presupuesto.");
				return;
			}
			limpiarContratoPresupuesto();
			cargarPresupuestosPendientes();
			modalPresupuesto(resp.msg + "<br>Presupuesto " + resp.id + ".");
		},
		error: function() {
			modalPresupuesto("No se pudo guardar el presupuesto. Intente de nuevo.");
		},
		complete: function() {
			botonesPresupuesto(true);
		}
	});
}

function descargarPresupuestoLista(id) {
	window.open(sUrlP + "descargarPresupuesto/" + id, "_blank");
}

function esquemaPresupuestosPendientes(lista) {
	var cabezera = {
		1: { titulo: "Nro", atributos: "width:40px", buscar: 0 },
		2: { titulo: "Fecha", atributos: "width:120px", buscar: 0 },
		3: { titulo: "Cedula", atributos: "width:80px", buscar: 0 },
		4: { titulo: "Cliente", atributos: "width:280px", buscar: 0 },
		5: { titulo: "Contratos", atributos: "width:70px" },
		6: { titulo: "Total", atributos: "width:70px" },
		7: { titulo: "PDF", tipo: "enlace", funcion: "descargarPresupuestoLista", parametro: "1", metodo: 1, ruta: sUrl + "system/img/pdf.png", atributos: "width:36px;text-align:center;", mantiene: 0 },
		8: { titulo: "Crear", tipo: "enlace", funcion: "crearPresupuestoGuardado", parametro: "1", metodo: 1, ruta: sUrl + "system/img/botones/aceptar1.png", atributos: "width:40px;text-align:center;", mantiene: 0 },
		9: { titulo: "Eliminar", tipo: "enlace", funcion: "eliminarPresupuestoGuardado", parametro: "1", metodo: 1, ruta: sUrl + "system/img/botones/quitar.png", atributos: "width:52px;text-align:center;", mantiene: 0 }
	};
	var cuerpo = {};
	$.each(lista, function(i, item) {
		cuerpo[i + 1] = {
			1: item.id,
			2: item.fecha,
			3: item.cedula,
			4: item.nombre,
			5: item.contratos,
			6: dinero(item.total),
			7: "",
			8: "",
			9: ""
		};
	});
	return { Cabezera: cabezera, Cuerpo: cuerpo, Paginador: 10, Origen: "json" };
}

function cargarPresupuestosPendientes() {
	if ($("#presupuestoLista").length === 0) {
		return;
	}
	$.ajax({
		url: sUrlP + "listarPresupuestosPendientes",
		type: "POST",
		dataType: "json",
		data: {
			cedula: $("#txtCedula").val() || ""
		},
		success: function(resp) {
			if (!resp || !resp.ok) {
				$("#presupuestoLista").html((resp && resp.msg) ? resp.msg : "No se pudieron cargar los presupuestos pendientes.");
				return;
			}
			if (!resp.presupuestos || resp.presupuestos.length === 0) {
				$("#presupuestoLista").html("No hay presupuestos pendientes.");
				return;
			}
			if (typeof TGrid !== "function") {
				$("#presupuestoLista").html("No se pudo cargar la tabla de presupuestos.");
				return;
			}
			var grid = new TGrid(esquemaPresupuestosPendientes(resp.presupuestos), "presupuestoLista", "");
			grid.SetName("PresupuestosPendientes");
			grid.SetNumeracion(true);
			grid.Generar();
		},
		error: function() {
			$("#presupuestoLista").html("No se pudieron cargar los presupuestos pendientes.");
		}
	});
}

function eliminarPresupuestoGuardado(id) {
	modalPresupuesto("Se eliminará este presupuesto pendiente.", {
		"Cancelar": function() {
			$(this).dialog("close");
		},
		"Eliminar": function() {
			$(this).dialog("close");
			modalPresupuesto("<img src=\"" + sUrl + "system/img/cargando.gif\" alt=\"\"> Eliminando el presupuesto...", {});
			$.ajax({
				url: sUrlP + "eliminarPresupuesto",
				type: "POST",
				dataType: "json",
				data: { id: id },
				success: function(resp) {
					if (!resp || !resp.ok) {
						modalPresupuesto((resp && resp.msg) ? resp.msg : "No se pudo eliminar el presupuesto.");
						return;
					}
					cargarPresupuestosPendientes();
					modalPresupuesto(resp.msg);
				},
				error: function() {
					modalPresupuesto("No se pudo eliminar el presupuesto. Intente de nuevo.");
				}
			});
		}
	});
}

function crearPresupuestoGuardado(id) {
	modalPresupuesto("Se creará el contrato de este presupuesto y dejará de estar pendiente.", {
		"Cancelar": function() {
			$(this).dialog("close");
		},
		"Crear contrato": function() {
			$(this).dialog("close");
			modalPresupuesto("<img src=\"" + sUrl + "system/img/cargando.gif\" alt=\"\"> Creando el contrato...", {});
			$.ajax({
				url: sUrlP + "crearPresupuestoGuardado",
				type: "POST",
				dataType: "json",
				data: { id: id },
				success: function(resp) {
					if (!resp || !resp.ok) {
						modalPresupuesto((resp && resp.msg) ? resp.msg : "No se pudo crear el contrato.");
						return;
					}
					cargarPresupuestosPendientes();
					var contratos = [];
					$.each(resp.lineas || [], function(i, linea) {
						if (linea.contrato_id) {
							contratos.push(linea.contrato_id);
						}
					});
					modalPresupuesto(resp.msg + "<br>Factura " + resp.factura + ".<br>Contrato " + contratos.join(", ") + ".");
				},
				error: function() {
					modalPresupuesto("No se pudo crear el contrato. Intente de nuevo.");
				}
			});
		}
	});
}

function modalPresupuesto(texto, botones) {
	$("#msj_alertas").html(texto);
	$("#msj_alertas").dialog({
		modal: true,
		width: 460,
		buttons: botones || {
			"Cerrar": function() {
				$(this).dialog("close");
			}
		}
	});
	$("#msj_alertas").dialog("open");
}

function enviarPresupuesto(crear) {
	var cedula = $("#txtCedula").val();
	if (!cedula) {
		modalPresupuesto("Indique la cédula del cliente.");
		return;
	}
	if (crear) {
		if (!presupuestoGenerado) {
			modalPresupuesto("Primero genere el plan de pagos.");
			return;
		}
		modalPresupuesto("Se crearán los contratos y quedarán asignados a este cliente.", {
			"Cancelar": function() {
				$(this).dialog("close");
			},
			"Crear contratos": function() {
				$(this).dialog("close");
				ejecutarPresupuesto(true);
			}
		});
		return;
	}
	ejecutarPresupuesto(false);
}

function ejecutarPresupuesto(crear) {
	var cedula = $("#txtCedula").val();
	botonesPresupuesto(false);
	modalPresupuesto("<img src=\"" + sUrl + "system/img/cargando.gif\" alt=\"\"> " + (crear ? "Creando los contratos y asignándolos al cliente..." : "Generando el plan de pagos..."), {});
	$.ajax({
		url: sUrlP + (crear ? "crearPresupuesto" : "calcularPresupuesto"),
		type: "POST",
		dataType: "json",
		data: {
			cedula: cedula,
			lineas: JSON.stringify(leerLineasPresupuesto())
		},
		success: function(resp) {
			if (!resp || !resp.ok) {
				if (!crear) {
					marcarPresupuestoGenerado(false);
				}
				modalPresupuesto((resp && resp.msg) ? resp.msg : "No se pudo completar el presupuesto.");
				return;
			}
			mostrarResumenPresupuesto(resp, crear);
			presupuestoMostrado = !crear;
			marcarPresupuestoGenerado(!crear);
			if (crear) {
				var contratos = [];
				$.each(resp.lineas, function(i, linea) {
					if (linea.contrato_id) {
						contratos.push(linea.contrato_id);
					}
				});
				if (contratos.length > 0) {
					var nomina = resp.lineas[0].nomina;
					var linaje = resp.lineas[0].linaje;
					if (nomina && $("#txtNominaProcedencia option").filter(function() { return $(this).val() === nomina; }).length === 0) {
						$("#txtNominaProcedencia").append($("<option></option>").val(nomina).text(nomina));
					}
					if (linaje && $("#txtCobrado option").filter(function() { return $(this).val() === linaje; }).length === 0) {
						$("#txtCobrado").append($("<option></option>").val(linaje).text(linaje));
					}
					$("#txtNumero_Contrato").val(contratos[0]);
					if (typeof consultar_creditos === "function") {
						consultar_creditos();
					}
					$("#tabs").tabs("select", "#tabs-2");
				}
				$.ajax({
					url: sUrlP + "DataSource_Cliente_Creditos",
					type: "POST",
					data: "documento_id=" + cedula,
					success: function(htm) {
						$("#divCreditos").show();
						$("#divCreditosInformacion").html(htm);
					}
				});
				modalPresupuesto(resp.msg + "<br>Factura " + resp.factura + ".<br>Contrato " + contratos.join(", ") + ".");
			} else {
				modalPresupuesto("Plan generado. Ábralo en cada contrato.");
			}
		},
		error: function() {
			if (!crear) {
				marcarPresupuestoGenerado(false);
			}
			modalPresupuesto("No se pudo crear el contrato. Intente de nuevo.");
		},
		complete: function() {
			botonesPresupuesto(true);
		}
	});
}

function dinero(valor) {
	return Number(valor).toFixed(2);
}

function mostrarResumenPresupuesto(resp, creado) {
	$("#presupuestoResumen").html(creado ? "<p><strong>" + resp.msg + "</strong> Factura " + resp.factura + ".</p>" : "");
	$(".linea-presupuesto").each(function(i) {
		var linea = resp.lineas[i];
		var caja = $(this).find(".pre-resultado");
		if (!linea) {
			caja.html("");
			return;
		}
		var titulo = "Plan de pagos";
		if (linea.contrato_id) {
			titulo += " · " + linea.contrato_id;
		}
		titulo += " · " + dinero(linea.total);
		var html = "<div class=\"pre-contrato\">";
		html += "<button type=\"button\" class=\"pre-acordeon\">" + titulo + " <span>Ocultar</span></button>";
		html += "<div class=\"pre-cuerpo\">";
		html += "<table class=\"pre-datos\">";
		html += filaDato("Tipo", linea.tipo_nombre);
		html += filaDato("Nómina", linea.nomina);
		html += filaDato("Linaje", linea.linaje);
		html += filaDato("Monto solicitado", dinero(linea.capital));
		html += filaDato("Periodicidad", linea.periocidad_nombre);
		html += filaDato("Inicio de cobro", linea.inicio);
		html += filaDato("Fin de cobro", linea.fin || "");
		html += filaDato("Total a pagar", dinero(linea.total));
		html += filaDato("Cuota", dinero(linea.cuota) + " · " + linea.meses + " meses");
		html += "</table>";
		html += "<table class=\"pre-pagos\"><tr><th>Cuota</th><th>Fecha</th><th>Monto</th></tr>";
		$.each(linea.pagos || [], function(p, pago) {
			html += "<tr><td>Cuota " + pago.numero + "</td><td>" + pago.fecha + "</td><td class=\"num\">" + dinero(pago.monto) + "</td></tr>";
		});
		html += "</table>";
		html += "<div class=\"pre-total\">Total del plan: " + dinero(linea.total) + "</div>";
		html += "</div></div>";
		caja.html(html);
	});
	$(".pre-acordeon").click(function() {
		var cuerpo = $(this).next(".pre-cuerpo");
		cuerpo.toggle();
		$(this).find("span").text(cuerpo.is(":visible") ? "Ocultar" : "Ver plan");
	});
}

function filaDato(etiqueta, valor) {
	return "<tr><td class=\"eti\">" + etiqueta + "</td><td class=\"num\">" + valor + "</td></tr>";
}
