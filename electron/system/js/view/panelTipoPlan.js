$(function() {
	$("#btnGuardarPlan").click(guardarTipoPlan);
	$("#btnLimpiarPlan").click(limpiarTipoPlan);
	listarTiposPlan();
});

function listarTiposPlan() {
	$.ajax({
		url: sUrlP + "listarTiposPlan",
		type: "POST",
		dataType: "json",
		success: function(resp) {
			var html = "";
			if (!resp.ok) {
				$("#planMensaje").text(resp.msg || "No se pudieron cargar los planes.");
				return;
			}
			$.each(resp.planes, function(i, plan) {
				html += "<tr>";
				html += "<td>" + plan.nombre + "</td>";
				html += "<td>" + plan.porcentaje + " %</td>";
				html += "<td><a href=\"#\" onclick=\"editarTipoPlan(" + plan.id + ", '" + String(plan.nombre).replace(/'/g, "") + "', '" + plan.porcentaje + "'); return false;\">Modificar</a></td>";
				html += "</tr>";
			});
			$("#tablaPlanes tbody").html(html);
		}
	});
}

function editarTipoPlan(id, nombre, porcentaje) {
	$("#planId").val(id);
	$("#planNombre").val(nombre);
	$("#planPorcentaje").val(porcentaje);
}

function limpiarTipoPlan() {
	$("#planId").val("0");
	$("#planNombre").val("");
	$("#planPorcentaje").val("");
	$("#planMensaje").text("");
}

function guardarTipoPlan() {
	$.ajax({
		url: sUrlP + "guardarTipoPlan",
		type: "POST",
		dataType: "json",
		data: {
			id: $("#planId").val(),
			nombre: $("#planNombre").val(),
			porcentaje: $("#planPorcentaje").val()
		},
		success: function(resp) {
			$("#planMensaje").text(resp.msg || "");
			if (resp.ok) {
				limpiarTipoPlan();
				listarTiposPlan();
			}
		}
	});
}
