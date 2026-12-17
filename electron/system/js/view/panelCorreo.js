$(function() {
	$("#mpanel").addClass('active');
	$("#scorreo").addClass('active');
	cargarEstadoCorreo();
});

function escaparHtml(texto) {
	return $("<div>").text(texto === null || texto === undefined ? "" : String(texto)).html();
}

function cargarEstadoCorreo() {
	$.ajax({
		url: sUrlPanel + "getCorreoEstado",
		type: "POST",
		dataType: "json",
		success: function(data) {
			if (!data || data.ok === false) {
				$("#estado_config").attr("class", "box-correo error").html("<p>" + escaparHtml(data && data.msg ? data.msg : "Error al cargar.") + "</p>");
				return;
			}
			renderConfig(data.config);
			renderPlantillas(data.plantillas || []);
			renderHistorial(data.historial || []);
			renderBloqueados(data.bloqueados || []);
			renderEventos(data.eventos || []);
		},
		error: function() {
			$("#estado_config").attr("class", "box-correo error").html("<p>No se pudo conectar con el servidor.</p>");
		}
	});
}

function renderConfig(cfg) {
	if (!cfg || !cfg.existe) {
		$("#estado_config").attr("class", "box-correo error")
			.html("<strong>Sin configurar.</strong> Falta el archivo <code>config/correo_ses.php</code> en el servidor.");
		return;
	}
	var html = "<strong>Configuración actual</strong><br>";
	html += "Servidor: <b>" + escaparHtml(cfg.host) + ":" + escaparHtml(cfg.puerto) + "</b> (" + escaparHtml(cfg.seguridad || "sin cifrado") + ")<br>";
	html += "Usuario SMTP: <b>" + escaparHtml(cfg.usuario) + "</b> — clave " + (cfg.clave_cargada ? "cargada" : "<b style='color:#c62828'>NO cargada</b>") + "<br>";
	html += "Remitente: <b>" + escaparHtml(cfg.remitente_nombre) + " &lt;" + escaparHtml(cfg.remitente_email) + "&gt;</b>";
	if (cfg.responder_a) {
		html += "<br>Responder a: <b>" + escaparHtml(cfg.responder_a) + "</b>";
	}
	if (cfg.error) {
		html += "<br><br><b style='color:#c62828'>⚠ " + escaparHtml(cfg.error) + "</b>";
	}
	$("#estado_config").attr("class", "box-correo " + (cfg.error ? "warn" : "ok")).html(html);
}

function renderPlantillas(lista) {
	var $cmb = $("#cmbPlantillaCorreo");
	var actual = $cmb.val() || "prueba";
	$cmb.empty();
	$.each(lista, function(i, nombre) {
		$cmb.append($("<option>").val(nombre).text(nombre));
	});
	if ($.inArray(actual, lista) >= 0) {
		$cmb.val(actual);
	}
	if (!$("#vista_previa_correo").attr("src")) {
		cambiarPlantillaCorreo();
	}
}

function cambiarPlantillaCorreo() {
	var plantilla = $("#cmbPlantillaCorreo").val() || "prueba";
	$("#vista_previa_correo").attr("src", sUrlPanel + "vistaPreviaCorreo/" + encodeURIComponent(plantilla) + "/" + Date.now());
}

function renderHistorial(lista) {
	if (!lista.length) {
		$("#contenedor_historial_correo").html("<p>Todavía no hay envíos registrados.</p>");
		return;
	}
	var html = "<table class='tabla-correo'><thead><tr>";
	html += "<th>Fecha</th><th>Usuario</th><th>Para</th><th>Asunto</th><th>Origen</th><th>Resultado</th><th>ms</th>";
	html += "</tr></thead><tbody>";
	$.each(lista, function(i, row) {
		var ok = parseInt(row.ok, 10) === 1;
		html += "<tr" + (ok ? "" : " class='fallo'") + ">";
		html += "<td>" + escaparHtml(row.fecha) + "</td>";
		html += "<td>" + escaparHtml(row.usuario || "-") + "</td>";
		html += "<td>" + escaparHtml(row.para || "-") + "</td>";
		html += "<td>" + escaparHtml(row.asunto) + "</td>";
		html += "<td>" + escaparHtml(row.origen || "-") + "</td>";
		html += "<td>" + (ok ? "Enviado" : "Falló: " + escaparHtml(row.error)) + "</td>";
		html += "<td>" + escaparHtml(row.ms) + "</td>";
		html += "</tr>";
	});
	html += "</tbody></table>";
	$("#contenedor_historial_correo").html(html);
}

function mostrarResultado(data) {
	var ok = data && data.ok;
	var msg = data && data.msg ? data.msg : "Sin respuesta del servidor.";
	if (data && data.ms) {
		msg += " (" + data.ms + " ms)";
	}
	$("#resultado_msg").attr("class", "box-correo " + (ok ? "ok" : "error")).html("<strong>" + escaparHtml(msg) + "</strong>");
	$("#resultado_log").text(data && data.detalle ? data.detalle : "(sin detalle)");
	$("#resultado_correo").show();
}

function probarConexionCorreo() {
	$("#btnProbarConexion").prop("disabled", true);
	$("#carga_busqueda").dialog("open");
	$.ajax({
		url: sUrlPanel + "probarConexionCorreo",
		type: "POST",
		dataType: "json",
		timeout: 60000,
		success: function(data) {
			mostrarResultado(data);
		},
		error: function() {
			mostrarResultado({ ok: false, msg: "Error o tiempo de espera agotado al probar la conexión." });
		},
		complete: function() {
			$("#carga_busqueda").dialog("close");
			$("#btnProbarConexion").prop("disabled", false);
		}
	});
}

function enviarCorreoPrueba() {
	var para = $.trim($("#txtCorreoPara").val());
	if (para === "") {
		alert("Indique al menos un destinatario.");
		$("#txtCorreoPara").focus();
		return;
	}
	$("#btnEnviarPrueba").prop("disabled", true);
	$("#carga_busqueda").dialog("open");
	$.ajax({
		url: sUrlPanel + "enviarCorreoPrueba",
		type: "POST",
		data: {
			para: para,
			plantilla: $("#cmbPlantillaCorreo").val() || "prueba",
			asunto: $("#txtCorreoAsunto").val(),
			mensaje: $("#txtCorreoMensaje").val()
		},
		dataType: "json",
		timeout: 90000,
		success: function(data) {
			mostrarResultado(data);
		},
		error: function() {
			mostrarResultado({ ok: false, msg: "Error o tiempo de espera agotado al enviar." });
		},
		complete: function() {
			$("#carga_busqueda").dialog("close");
			$("#btnEnviarPrueba").prop("disabled", false);
			cargarEstadoCorreo();
		}
	});
}

function renderBloqueados(lista) {
	if (!lista.length) {
		$("#contenedor_bloqueados_correo").html("<p>No hay correos bloqueados.</p>");
		return;
	}
	var html = "<table class='tabla-correo'><thead><tr>";
	html += "<th>Correo</th><th>Motivo</th><th>Detalle</th><th>Veces</th><th>Último aviso</th><th></th>";
	html += "</tr></thead><tbody>";
	$.each(lista, function(i, row) {
		html += "<tr>";
		html += "<td>" + escaparHtml(row.email) + "</td>";
		html += "<td>" + escaparHtml(row.motivo) + "</td>";
		html += "<td>" + escaparHtml(row.detalle || "-") + "</td>";
		html += "<td>" + escaparHtml(row.veces) + "</td>";
		html += "<td>" + escaparHtml(row.ultima_fecha) + "</td>";
		html += "<td><button type='button' class='btn-desbloquear' data-email='" + escaparHtml(row.email) + "'>Desbloquear</button></td>";
		html += "</tr>";
	});
	html += "</tbody></table>";
	$("#contenedor_bloqueados_correo").html(html);
	$("#contenedor_bloqueados_correo .btn-desbloquear").on("click", function() {
		desbloquearCorreo($(this).data("email"));
	});
}

function renderEventos(lista) {
	if (!lista.length) {
		$("#contenedor_eventos_correo").html("<p>Todavía no se ha recibido ningún aviso.</p>");
		return;
	}
	var html = "<table class='tabla-correo'><thead><tr>";
	html += "<th>Fecha</th><th>Tipo</th><th>Subtipo</th><th>Correo</th><th>Detalle</th>";
	html += "</tr></thead><tbody>";
	$.each(lista, function(i, row) {
		var malo = row.tipo === "Bounce" || row.tipo === "Complaint";
		html += "<tr" + (malo ? " class='fallo'" : "") + ">";
		html += "<td>" + escaparHtml(row.fecha) + "</td>";
		html += "<td>" + escaparHtml(row.tipo) + "</td>";
		html += "<td>" + escaparHtml(row.subtipo || "-") + "</td>";
		html += "<td>" + escaparHtml(row.email || "-") + "</td>";
		html += "<td>" + escaparHtml(row.detalle || "-") + "</td>";
		html += "</tr>";
	});
	html += "</tbody></table>";
	$("#contenedor_eventos_correo").html(html);
}

function desbloquearCorreo(email) {
	if (!confirm("¿Desbloquear " + email + "? Se le volverán a enviar correos.")) {
		return;
	}
	$.ajax({
		url: sUrlPanel + "desbloquearCorreo",
		type: "POST",
		data: { email: email },
		dataType: "json",
		success: function(data) {
			alert(data && data.msg ? data.msg : "Listo.");
			cargarEstadoCorreo();
		},
		error: function() {
			alert("Error al desbloquear.");
		}
	});
}

function simularEventoCorreo() {
	var email = $.trim($("#txtCorreoSimular").val());
	if (email === "") {
		alert("Indique el correo.");
		return;
	}
	$.ajax({
		url: sUrlPanel + "simularEventoCorreo",
		type: "POST",
		data: { email: email, tipo: $("#cmbTipoSimular").val() },
		dataType: "json",
		success: function(data) {
			alert(data && data.msg ? data.msg : "Listo.");
			cargarEstadoCorreo();
		},
		error: function() {
			alert("Error al simular el evento.");
		}
	});
}
