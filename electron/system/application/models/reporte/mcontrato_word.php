<?php
/**
 * Arma el contrato de financiamiento a partir de la plantilla Word.
 */
class MContrato_word extends Model {

	function descargar($cedula, $factura = null) {
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		if ($cedula === '') {
			show_error('Cédula inválida.', 400);
			return;
		}
		$persona = $this->persona($cedula);
		if (!$persona) {
			show_error('No se encontró la persona.', 404);
			return;
		}
		$cuando = $this->partesFecha($this->fechaContrato($cedula, $factura));
		$plantilla = APPPATH . 'formatos/contrato_financiamiento.docx';
		if (!is_file($plantilla)) {
			show_error('No está la plantilla del contrato.', 500);
			return;
		}
		$reemplazos = array(
			'MEDINA MEDINA ANA CAROLINA' => $persona['nombre'],
			'V-23.493.153' => $persona['cedula'],
			'Sector Agua blanca carretera principal casa s/n Municipio Andres Bello, La azulita estado Mérida' => $persona['direccion'],
			'Ministerio del Poder Popular de Educación' => $persona['institucion'],
		);
		$tmp = tempnam(sys_get_temp_dir(), 'contrato');
		if (!copy($plantilla, $tmp)) {
			show_error('No se pudo preparar el contrato.', 500);
			return;
		}
		$zip = new ZipArchive();
		if ($zip->open($tmp) !== true) {
			@unlink($tmp);
			show_error('No se pudo abrir la plantilla.', 500);
			return;
		}
		$xml = $zip->getFromName('word/document.xml');
		$xml = $this->reemplazar($xml, $reemplazos);
		$xml = $this->reemplazar($xml, array(
			'anacmedina1194@gmail.com' => $persona['correo'],
		));
		if ($cuando['anio'] !== '') {
			$xml = $this->llenar($xml, 'Se otorgan y firman', array(
				'16' => $cuando['dia'],
				'diciembre ' => $cuando['mes'] . ' ',
				'2026.' => $cuando['anio'] . '.',
			));
		}
		$zip->addFromString('word/document.xml', $xml);
		$zip->close();

		$nombre = 'contrato-' . $cedula . '.docx';
		header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		header('Content-Disposition: attachment; filename="' . $nombre . '"');
		header('Content-Length: ' . filesize($tmp));
		header('Cache-Control: no-store');
		readfile($tmp);
		@unlink($tmp);
		exit;
	}

	function persona($cedula) {
		$consulta = $this->db->query(
			"SELECT p.documento_id, p.nacionalidad, p.primer_nombre, p.segundo_nombre,
				p.primer_apellido, p.segundo_apellido, p.direccion, p.municipio, p.calle,
				p.avenida, p.sector, p.ciudad, p.ubicacion, p.correo, i.nombre AS institucion
			FROM t_personas p
			LEFT JOIN t_institucion i ON i.id = p.insti
			WHERE p.documento_id = " . (int) $cedula . " LIMIT 1"
		);
		if ($consulta->num_rows() == 0) {
			return null;
		}
		$row = $consulta->row();
		$nombre = trim(preg_replace('/\s+/', ' ',
			$row->primer_apellido . ' ' . $row->segundo_apellido . ' ' .
			$row->primer_nombre . ' ' . $row->segundo_nombre
		));
		$institucion = trim((string) $row->institucion);
		if ($institucion === '') {
			$nomina = $this->db->query(
				"SELECT nomina_procedencia FROM t_clientes_creditos
				WHERE documento_id = " . (int) $cedula . "
				AND nomina_procedencia <> '' ORDER BY fecha_solicitud DESC LIMIT 1"
			);
			if ($nomina->num_rows() > 0) {
				$institucion = trim($nomina->row()->nomina_procedencia);
			}
		}
		return array(
			'nombre' => $this->utf8($nombre),
			'cedula' => $this->cedula($row->nacionalidad, $row->documento_id),
			'direccion' => $this->direccion($row),
			'institucion' => $this->utf8($institucion),
			'correo' => $this->utf8(trim((string) $row->correo)),
		);
	}

	function fechaContrato($cedula, $factura) {
		$factura = strtoupper(trim(strip_tags(urldecode((string) $factura))));
		$factura = preg_replace('/[^A-Z0-9\-]/', '', $factura);
		if ($factura !== '') {
			$consulta = $this->db->query(
				"SELECT MIN(fecha_solicitud) AS fecha FROM t_clientes_creditos
				WHERE documento_id = " . (int) $cedula . "
				AND numero_factura = '" . $factura . "'
				AND fecha_solicitud > '1900-01-01'"
			);
			if ($consulta->num_rows() > 0 && $consulta->row()->fecha) {
				return $consulta->row()->fecha;
			}
		}
		$consulta = $this->db->query(
			"SELECT fecha_solicitud AS fecha FROM t_clientes_creditos
			WHERE documento_id = " . (int) $cedula . "
			AND fecha_solicitud > '1900-01-01'
			ORDER BY fecha_solicitud DESC LIMIT 1"
		);
		if ($consulta->num_rows() > 0) {
			return $consulta->row()->fecha;
		}
		return '';
	}

	function cedula($nacionalidad, $numero) {
		$nac = strtoupper(trim((string) $nacionalidad));
		if ($nac === '') {
			$nac = 'V';
		}
		$digitos = preg_replace('/\D/', '', (string) $numero);
		return $nac . '-' . number_format((float) $digitos, 0, '', '.');
	}

	function direccion($row) {
		$partes = explode('|', (string) $row->sector);
		$sector = isset($partes[0]) ? trim($partes[0]) : '';
		$ciudad = isset($partes[1]) ? trim($partes[1]) : '';
		$estado = isset($partes[2]) ? trim($partes[2]) : '';
		if ($ciudad === '') {
			$ciudad = trim((string) $row->ciudad);
		}
		if ($estado === '') {
			$estado = trim((string) $row->ubicacion);
		}
		$trozos = array();
		if ($sector !== '') {
			$trozos[] = 'Sector ' . $sector;
		}
		if (trim((string) $row->avenida) !== '') {
			$trozos[] = trim($row->avenida);
		}
		if (trim((string) $row->calle) !== '') {
			$trozos[] = trim($row->calle);
		}
		if (trim((string) $row->direccion) !== '') {
			$trozos[] = 'casa ' . trim($row->direccion);
		}
		if (trim((string) $row->municipio) !== '') {
			$trozos[] = 'Municipio ' . trim($row->municipio);
		}
		$texto = implode(' ', $trozos);
		if ($ciudad !== '') {
			$texto .= ($texto === '' ? '' : ', ') . $ciudad;
		}
		if ($estado !== '') {
			$texto .= ' estado ' . $estado;
		}
		return $this->utf8(trim($texto));
	}

	function reemplazar($xml, $reemplazos) {
		$resultado = preg_replace_callback('/<w:p[ >].*?<\/w:p>/s', function ($parrafo) use ($reemplazos) {
			$bloque = $parrafo[0];
			if (!preg_match_all('/<w:t([^>]*)>([^<]*)<\/w:t>/', $bloque, $textos, PREG_SET_ORDER)) {
				return $bloque;
			}
			$piezas = array();
			foreach ($textos as $nodo) {
				$piezas[] = html_entity_decode($nodo[2], ENT_QUOTES, 'UTF-8');
			}
			if (!$this->sustituirOriginal($piezas, $reemplazos)) {
				return $bloque;
			}
			$i = 0;
			return preg_replace_callback('/<w:t([^>]*)>([^<]*)<\/w:t>/', function ($nodo) use (&$i, $piezas) {
				$texto = $piezas[$i];
				$i++;
				$attrs = $nodo[1];
				if ($texto !== '' && ($texto[0] === ' ' || substr($texto, -1) === ' ') && strpos($attrs, 'xml:space') === false) {
					$attrs .= ' xml:space="preserve"';
				}
				return '<w:t' . $attrs . '>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</w:t>';
			}, $bloque);
		}, $xml);
		return $resultado === null ? $xml : $resultado;
	}

	function sustituirOriginal(&$piezas, $reemplazos) {
		$texto = implode('', $piezas);
		$marcas = array();
		foreach ($reemplazos as $busca => $valor) {
			$busca = (string) $busca;
			$valor = (string) $valor;
			if ($busca === '') {
				continue;
			}
			$desde = 0;
			$largo = strlen($busca);
			while (($pos = strpos($texto, $busca, $desde)) !== false) {
				$marcas[] = array('pos' => $pos, 'fin' => $pos + $largo, 'valor' => $valor);
				$desde = $pos + $largo;
			}
		}
		if (count($marcas) === 0) {
			return false;
		}
		usort($marcas, function ($a, $b) {
			if ($a['pos'] !== $b['pos']) {
				return $a['pos'] < $b['pos'] ? -1 : 1;
			}
			$largoA = $a['fin'] - $a['pos'];
			$largoB = $b['fin'] - $b['pos'];
			if ($largoA === $largoB) {
				return 0;
			}
			return $largoA > $largoB ? -1 : 1;
		});
		$elegidas = array();
		$hasta = -1;
		foreach ($marcas as $marca) {
			if ($marca['pos'] < $hasta) {
				continue;
			}
			$elegidas[] = $marca;
			$hasta = $marca['fin'];
		}
		usort($elegidas, function ($a, $b) {
			return $a['pos'] > $b['pos'] ? -1 : 1;
		});
		foreach ($elegidas as $marca) {
			$this->sustituirEn($piezas, $marca['pos'], $marca['fin'], $marca['valor']);
		}
		return true;
	}

	function sustituirEn(&$piezas, $pos, $fin, $valor) {
		$cursor = 0;
		$escrito = false;
		foreach ($piezas as $k => $pieza) {
			$largo = strlen($pieza);
			$inicio = $cursor;
			$cursor += $largo;
			if ($cursor <= $pos || $inicio >= $fin) {
				continue;
			}
			$desde = max(0, $pos - $inicio);
			$hasta = min($largo, $fin - $inicio);
			$prefijo = substr($pieza, 0, $desde);
			$sufijo = substr($pieza, $hasta);
			$piezas[$k] = $escrito ? $sufijo : ($prefijo . $valor . $sufijo);
			$escrito = true;
		}
	}

	function sustituirPieza(&$piezas, $busca, $valor) {
		$busca = (string) $busca;
		$valor = (string) $valor;
		if ($busca === '') {
			return false;
		}
		$pos = strpos(implode('', $piezas), $busca);
		if ($pos === false) {
			return false;
		}
		$fin = $pos + strlen($busca);
		$cursor = 0;
		$escrito = false;
		foreach ($piezas as $k => $pieza) {
			$largo = strlen($pieza);
			$inicio = $cursor;
			$cursor += $largo;
			if ($cursor <= $pos || $inicio >= $fin) {
				continue;
			}
			$desde = max(0, $pos - $inicio);
			$hasta = min($largo, $fin - $inicio);
			$prefijo = substr($pieza, 0, $desde);
			$sufijo = substr($pieza, $hasta);
			$piezas[$k] = $escrito ? $sufijo : ($prefijo . $valor . $sufijo);
			$escrito = true;
		}
		return true;
	}

	function anexo($cedula, $factura) {
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		$factura = strtoupper(trim(strip_tags(urldecode((string) $factura))));
		$factura = preg_replace('/[^A-Z0-9\-]/', '', $factura);
		if ($cedula === '' || $factura === '') {
			show_error('Falta la cédula o la factura.', 400);
			return;
		}
		$lineas = $this->db->query(
			"SELECT cantidad, monto_operacion, numero_cuotas, periocidad, fecha_solicitud, nomina_procedencia
			FROM t_clientes_creditos
			WHERE documento_id = " . (int) $cedula . "
			AND numero_factura = '" . $factura . "'
			AND cantidad != 0"
		);
		if ($lineas->num_rows() == 0) {
			show_error('No hay un crédito activo en esa factura.', 404);
			return;
		}
		$capital = 0;
		$cuotas = 0;
		$mayor = -1;
		$periocidad = 4;
		$fecha = '';
		$nomina = '';
		foreach ($lineas->result() as $linea) {
			$pedido = (float) $linea->monto_operacion;
			$capital += $pedido;
			if ($pedido >= $mayor) {
				$mayor = $pedido;
				$cuotas = (int) $linea->numero_cuotas;
				$periocidad = $linea->periocidad;
			}
			if ($fecha === '' || $linea->fecha_solicitud < $fecha) {
				$fecha = $linea->fecha_solicitud;
			}
			if (trim((string) $linea->nomina_procedencia) !== '') {
				$nomina = trim($linea->nomina_procedencia);
			}
		}
		if ($capital <= 0 || $cuotas < 1) {
			show_error('Esta factura no tiene el monto solicitado o el número de cuotas.', 404);
			return;
		}
		$plantilla = APPPATH . 'formatos/solicitud_100.docx';
		if (!is_file($plantilla)) {
			show_error('No está la plantilla del anexo.', 500);
			return;
		}
		$this->asegurarIngresoMensual();
		$datos = $this->datosAnexo($cedula, $nomina);
		if (!$datos) {
			show_error('No se encontró la persona.', 404);
			return;
		}
		$cuando = $this->partesFecha($fecha);
		$interes = round($capital * 0.01 * $cuotas, 2);
		$cargo = round($capital * 0.30, 2);
		$comision = round($capital * 0.20, 2);
		$total = round($capital + $interes + $cargo + $cargo + $comision, 2);
		$cuota = round($total / $cuotas, 2);
		$xml = '';
		$tmp = tempnam(sys_get_temp_dir(), 'anexo');
		if (!copy($plantilla, $tmp)) {
			show_error('No se pudo preparar el anexo.', 500);
			return;
		}
		$zip = new ZipArchive();
		if ($zip->open($tmp) !== true) {
			@unlink($tmp);
			show_error('No se pudo abrir la plantilla.', 500);
			return;
		}
		$xml = $zip->getFromName('word/document.xml');
		$xml = $this->llenar($xml, 'FECHA DE SOLICITUD', array(
			'____ / ____ / 202___' => $cuando['corta'],
		));
		$xml = $this->llenar($xml, 'Nombres y Apellidos:', array(str_repeat('_', 41) => $datos['nombre']));
		$xml = $this->llenar($xml, 'Cédula de Identidad:', array('V-' . str_repeat('_', 21) => $datos['cedula']));
		$xml = $this->llenar($xml, 'RIF:', array(str_repeat('_', 37) => $datos['rif']));
		$xml = $this->llenar($xml, 'Estado Civil:', array(str_repeat('_', 29) => $datos['civil']));
		$xml = $this->llenar($xml, 'Fecha de Nacimiento:', array('____ / ____ / ___________' => $datos['nacimiento']));
		$xml = $this->llenar($xml, 'Teléfono Principal', array(str_repeat('_', 40) => $datos['telefono']));
		$xml = $this->llenar($xml, 'Teléfono Alternativo:', array(str_repeat('_', 41) => $datos['telefono2']));
		$xml = $this->llenar($xml, 'Correo Electrónico:', array(str_repeat('_', 40) => $datos['correo']));
		$xml = $this->llenar($xml, 'Dirección de Habitación:', array(str_repeat('_', 41) => $datos['direccion']));
		$xml = $this->llenar($xml, 'Organismo / Institución', array(str_repeat('_', 40) => $datos['institucion']));
		$xml = $this->llenar($xml, 'Cargo / Jerarquía:', array(str_repeat('_', 43) => $datos['cargo']));
		$xml = $this->llenar($xml, 'Antigüedad:', array(str_repeat('_', 32) => $datos['antiguedad']));
		$xml = $this->llenar($xml, 'IngresoMensual:', array(str_repeat('_', 30) => $datos['ingreso']));
		$xml = $this->llenar($xml, 'Banco de Nómina:', array(str_repeat('_', 40) => $datos['banco']));
		$xml = $this->llenar($xml, 'Cuenta (20', array(str_repeat('_', 43) => $datos['cuenta']));
		$xml = $this->llenar($xml, 'capital neto solicitado', array(
			str_repeat('_', 42) => $this->letras($capital),
			str_repeat('_', 10) => $this->usd($capital),
		));
		$xml = $this->reemplazar($xml, array(
			'Suma total aceptada (12 cuotas mensuales de $16,00 USD c/u)' => 'Suma total aceptada (' . $cuotas . ' cuotas mensuales de $' . $this->usd($cuota) . ' USD c/u)',
			'cada una de las doce (12) cuotas mensuales de dieciseises dólares ($16,00 USD)' => 'cada una de las ' . $this->letrasCuotas($cuotas) . ' (' . $cuotas . ') cuotas mensuales de ' . $this->letrasDolares($cuota) . ' ($' . $this->usd($cuota) . ' USD)',
			'durante 12 meses' => 'durante ' . $cuotas . ' meses',
			'plazo fijo (12 meses)' => 'plazo fijo (' . $cuotas . ' meses)',
			'12 Meses Consecutivos' => $cuotas . ' Meses Consecutivos',
			'$100,00 USD' => '$' . $this->usd($capital) . ' USD',
			'$100,00' => '$' . $this->usd($capital),
			'$16,00 USD' => '$' . $this->usd($cuota) . ' USD',
			'$12,00' => '$' . $this->usd($interes),
			'$30,00' => '$' . $this->usd($cargo),
			'$20,00' => '$' . $this->usd($comision),
			'$192,00' => '$' . $this->usd($total),
		));
		$xml = $this->reemplazarIgual($xml, 'Mensual', $this->periodicidad($periocidad));
		if ($datos['condicion'] !== '') {
			$xml = $this->llenar($xml, 'Condición:', array($datos['condicion'] => $datos['condicion_marca']));
		}
		$xml = $this->llenar($xml, 'Nombre y Apellido:', array(str_repeat('_', 32) => $datos['nombre']));
		$xml = $this->llenar($xml, 'C.I. N', array('V-' . str_repeat('_', 20) => $datos['cedula']));
		$xml = $this->llenar($xml, 'ciudadano(a)', array(
			str_repeat('_', 50) => $datos['nombre'],
			'V-' . str_repeat('_', 18) => $datos['cedula'],
			str_repeat('_', 22) => $datos['telefono'],
			str_repeat('_', 38) => $datos['correo'],
		));
		$xml = $this->llenar($xml, 'ENTENDIDO Y CONFORME', array(
			str_repeat('_', 6) => $cuando['dia'],
			str_repeat('_', 16) => $cuando['mes'],
			'202___' => $cuando['anio'],
		));
		$zip->addFromString('word/document.xml', $xml);
		$zip->close();

		$nombre = 'anexo-' . $cedula . '.docx';
		header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		header('Content-Disposition: attachment; filename="' . $nombre . '"');
		header('Content-Length: ' . filesize($tmp));
		header('Cache-Control: no-store');
		readfile($tmp);
		@unlink($tmp);
		exit;
	}

	function letrasCuotas($n) {
		return $this->minusculas($this->letrasEntero((int) $n));
	}

	function letrasDolares($numero) {
		$numero = round((float) $numero, 2);
		$entero = (int) floor($numero + 0.00001);
		$centavos = (int) round(($numero - $entero) * 100);
		$texto = $this->minusculas($this->letrasEntero($entero));
		if ($centavos > 0) {
			$texto .= ' con ' . str_pad((string) $centavos, 2, '0', STR_PAD_LEFT) . '/100';
		}
		return $texto . ($entero === 1 && $centavos === 0 ? ' dólar' : ' dólares');
	}

	function minusculas($texto) {
		$texto = strtolower($texto);
		return strtr($texto, array('Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ú' => 'ú', 'Ü' => 'ü', 'Ñ' => 'ñ'));
	}

	function usd($numero) {
		return number_format(round((float) $numero, 2), 2, ',', '.');
	}

	function periodicidad($codigo) {
		$mapa = array(
			'0' => 'Semanal',
			'1' => 'Catorcenal',
			'2' => 'Quincenal',
			'3' => 'Quincenal',
			'4' => 'Mensual',
			'5' => 'Mensual',
			'6' => 'Mensual',
			'7' => 'Anual',
			'8' => 'Mensual',
			'9' => 'Mensual',
		);
		$codigo = (string) $codigo;
		return isset($mapa[$codigo]) ? $mapa[$codigo] : 'Mensual';
	}

	function letras($numero) {
		$numero = round((float) $numero, 2);
		$entero = (int) floor($numero + 0.00001);
		$centavos = (int) round(($numero - $entero) * 100);
		$texto = $this->letrasEntero($entero);
		if ($centavos > 0) {
			$texto .= ' CON ' . str_pad((string) $centavos, 2, '0', STR_PAD_LEFT) . '/100';
		}
		return $texto;
	}

	function letrasEntero($n) {
		$n = (int) $n;
		if ($n === 0) {
			return 'CERO';
		}
		if ($n === 100) {
			return 'CIEN';
		}
		$partes = array();
		if ($n >= 1000000) {
			$millones = (int) floor($n / 1000000);
			$partes[] = $millones === 1 ? 'UN MILLÓN' : $this->letrasEntero($millones) . ' MILLONES';
			$n %= 1000000;
		}
		if ($n >= 1000) {
			$miles = (int) floor($n / 1000);
			$partes[] = $miles === 1 ? 'MIL' : $this->letrasEntero($miles) . ' MIL';
			$n %= 1000;
		}
		if ($n > 0) {
			$partes[] = $this->letrasCientos($n);
		}
		return implode(' ', $partes);
	}

	function letrasCientos($n) {
		$cientos = array('', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS');
		$decenas = array('', '', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA');
		$unidades = array('', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE');
		$texto = '';
		if ($n >= 100) {
			$texto .= $n === 100 ? 'CIEN' : $cientos[(int) floor($n / 100)];
			$n %= 100;
			if ($n > 0) {
				$texto .= ' ';
			}
		}
		if ($n >= 30) {
			$texto .= $decenas[(int) floor($n / 10)];
			$resto = $n % 10;
			if ($resto > 0) {
				$texto .= ' Y ' . $unidades[$resto];
			}
		} else if ($n >= 20) {
			$veinti = array(0 => 'VEINTE', 1 => 'VEINTIÚN', 2 => 'VEINTIDÓS', 3 => 'VEINTITRÉS', 4 => 'VEINTICUATRO', 5 => 'VEINTICINCO', 6 => 'VEINTISÉIS', 7 => 'VEINTISIETE', 8 => 'VEINTIOCHO', 9 => 'VEINTINUEVE');
			$texto .= $veinti[$n - 20];
		} else if ($n > 0) {
			$texto .= $unidades[$n];
		}
		return $texto;
	}

	function reemplazarIgual($xml, $actual, $nuevo) {
		if ($nuevo === '' || $nuevo === $actual) {
			return $xml;
		}
		$resultado = preg_replace_callback('/<w:p[ >].*?<\/w:p>/s', function ($parrafo) use ($actual, $nuevo) {
			$bloque = $parrafo[0];
			if (!preg_match_all('/<w:t([^>]*)>([^<]*)<\/w:t>/', $bloque, $textos, PREG_SET_ORDER)) {
				return $bloque;
			}
			$piezas = array();
			foreach ($textos as $nodo) {
				$piezas[] = html_entity_decode($nodo[2], ENT_QUOTES, 'UTF-8');
			}
			if (trim(implode('', $piezas)) !== $actual) {
				return $bloque;
			}
			$piezas[0] = $nuevo;
			for ($k = 1; $k < count($piezas); $k++) {
				$piezas[$k] = '';
			}
			$i = 0;
			return preg_replace_callback('/<w:t([^>]*)>([^<]*)<\/w:t>/', function ($nodo) use (&$i, $piezas) {
				$texto = $piezas[$i];
				$i++;
				return '<w:t' . $nodo[1] . '>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</w:t>';
			}, $bloque);
		}, $xml);
		return $resultado === null ? $xml : $resultado;
	}

	function asegurarIngresoMensual() {
		$columna = $this->db->query("SHOW COLUMNS FROM t_personas LIKE 'ingreso_mensual'");
		if ($columna && $columna->num_rows() > 0) {
			return;
		}
		$modo = $this->db->query("SELECT @@SESSION.sql_mode AS modo")->row()->modo;
		$this->db->query("SET SESSION sql_mode = ''");
		$this->db->query("ALTER TABLE t_personas ADD COLUMN ingreso_mensual DECIMAL(15,3) NULL DEFAULT NULL");
		$this->db->query("SET SESSION sql_mode = '" . $this->db->escape_str($modo) . "'");
	}

	function ingresoTexto($valor) {
		if ($valor === null || $valor === '') {
			return '';
		}
		$numero = round((float) $valor, 2);
		if ($numero <= 0) {
			return '';
		}
		return number_format($numero, 2, ',', '.');
	}

	function datosAnexo($cedula, $nomina) {
		$consulta = $this->db->query(
			"SELECT p.documento_id, p.nacionalidad, p.primer_nombre, p.segundo_nombre,
				p.primer_apellido, p.segundo_apellido, p.direccion, p.municipio, p.calle,
				p.avenida, p.sector, p.ciudad, p.ubicacion, p.telefono, p.celular, p.correo,
				p.rif, p.estado_civil, p.fecha_nacimiento, p.cargo_actual, p.fecha_ingreso,
				p.banco_1, p.cuenta_1, p.titular, p.ingreso_mensual, i.nombre AS institucion
			FROM t_personas p
			LEFT JOIN t_institucion i ON i.id = p.insti
			WHERE p.documento_id = " . (int) $cedula . " LIMIT 1"
		);
		if ($consulta->num_rows() == 0) {
			return null;
		}
		$row = $consulta->row();
		$nombre = trim(preg_replace('/\s+/', ' ',
			$row->primer_apellido . ' ' . $row->segundo_apellido . ' ' .
			$row->primer_nombre . ' ' . $row->segundo_nombre
		));
		$institucion = trim((string) $row->institucion);
		if ($institucion === '') {
			$institucion = $nomina;
		}
		$tels = explode('|', (string) $row->telefono);
		$principal = trim($tels[0]);
		$alterno = isset($tels[1]) ? trim($tels[1]) : '';
		if ($principal === '') {
			$principal = trim((string) $row->celular);
		}
		$banco = trim((string) $row->banco_1);
		if ($banco === '----------') {
			$banco = '';
		}
		$nacimiento = $this->partesFecha($row->fecha_nacimiento);
		$condicion = '';
		$marca = '';
		if ((string) $row->titular === '1') {
			$condicion = '[  ] Jubilado';
			$marca = '[X] Jubilado';
		} else if ((string) $row->titular === '0') {
			$condicion = '[  ] Fijo';
			$marca = '[X] Fijo';
		}
		return array(
			'nombre' => $this->utf8($nombre),
			'cedula' => $this->cedula($row->nacionalidad, $row->documento_id),
			'rif' => $this->utf8(trim((string) $row->rif)),
			'civil' => $this->utf8($this->civil($row->estado_civil)),
			'nacimiento' => $nacimiento['corta'],
			'telefono' => $this->utf8($principal),
			'telefono2' => $this->utf8($alterno),
			'correo' => $this->utf8(trim((string) $row->correo)),
			'direccion' => $this->direccion($row),
			'institucion' => $this->utf8($institucion),
			'cargo' => $this->utf8(trim((string) $row->cargo_actual)),
			'antiguedad' => $this->antiguedad($row->fecha_ingreso),
			'ingreso' => $this->ingresoTexto($row->ingreso_mensual),
			'banco' => $this->utf8($banco),
			'cuenta' => $this->utf8(trim((string) $row->cuenta_1)),
			'condicion' => $condicion,
			'condicion_marca' => $marca,
		);
	}

	function civil($valor) {
		$mapa = array(
			'1' => 'SOLTERO (A)',
			'2' => 'CASADO (A)',
			'3' => 'DIVORCIADO (A)',
			'4' => 'VIUDO (A)',
		);
		$valor = trim((string) $valor);
		if (isset($mapa[$valor])) {
			return $mapa[$valor];
		}
		if ($valor === '' || $valor === '0') {
			return '';
		}
		return $valor;
	}

	function antiguedad($fecha) {
		$partes = $this->partesFecha($fecha);
		if ($partes['anio'] === '') {
			return '';
		}
		$anos = (int) date('Y') - (int) $partes['anio'];
		if ((int) date('n') < (int) date('n', strtotime($fecha)) || ((int) date('n') === (int) date('n', strtotime($fecha)) && (int) date('j') < (int) date('j', strtotime($fecha)))) {
			$anos--;
		}
		if ($anos < 0) {
			$anos = 0;
		}
		return $anos . ' años';
	}

	function partesFecha($fecha) {
		$vacio = array('corta' => '', 'dia' => '', 'mes' => '', 'anio' => '');
		$fecha = trim((string) $fecha);
		if ($fecha === '' || strpos($fecha, '0000') === 0) {
			return $vacio;
		}
		$tiempo = strtotime($fecha);
		if ($tiempo === false || (int) date('Y', $tiempo) < 1900) {
			return $vacio;
		}
		$meses = array(1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre');
		return array(
			'corta' => date('j', $tiempo) . ' / ' . date('n', $tiempo) . ' / ' . date('Y', $tiempo),
			'dia' => date('j', $tiempo),
			'mes' => $meses[(int) date('n', $tiempo)],
			'anio' => date('Y', $tiempo),
		);
	}

	function llenar($xml, $marca, $reemplazos) {
		$orden = array();
		foreach ($reemplazos as $busca => $valor) {
			if ($valor === '' || $valor === null) {
				continue;
			}
			$busca = (string) $busca;
			$orden[] = array($busca, (string) $valor, strlen($busca));
		}
		if (count($orden) === 0) {
			return $xml;
		}
		usort($orden, function ($a, $b) {
			return $b[2] - $a[2];
		});
		$resultado = preg_replace_callback('/<w:p[ >].*?<\/w:p>/s', function ($parrafo) use ($marca, $orden) {
			$bloque = $parrafo[0];
			if (!preg_match_all('/<w:t([^>]*)>([^<]*)<\/w:t>/', $bloque, $textos, PREG_SET_ORDER)) {
				return $bloque;
			}
			$piezas = array();
			foreach ($textos as $nodo) {
				$piezas[] = html_entity_decode($nodo[2], ENT_QUOTES, 'UTF-8');
			}
			if (strpos(implode('', $piezas), $marca) === false) {
				return $bloque;
			}
			$cambio = false;
			foreach ($orden as $item) {
				if ($this->sustituirPieza($piezas, $item[0], $item[1])) {
					$cambio = true;
				}
			}
			if (!$cambio) {
				return $bloque;
			}
			$i = 0;
			return preg_replace_callback('/<w:t([^>]*)>([^<]*)<\/w:t>/', function ($nodo) use (&$i, $piezas) {
				$texto = $piezas[$i];
				$i++;
				$attrs = $nodo[1];
				if ($texto !== '' && ($texto[0] === ' ' || substr($texto, -1) === ' ') && strpos($attrs, 'xml:space') === false) {
					$attrs .= ' xml:space="preserve"';
				}
				return '<w:t' . $attrs . '>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</w:t>';
			}, $bloque);
		}, $xml);
		return $resultado === null ? $xml : $resultado;
	}

	function utf8($texto) {
		$texto = (string) $texto;
		if ($texto === '' || mb_check_encoding($texto, 'UTF-8')) {
			return $texto;
		}
		return mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
	}
}
