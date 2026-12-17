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
			$cambio = false;
			foreach ($reemplazos as $busca => $valor) {
				if ($this->sustituirPieza($piezas, $busca, $valor)) {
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
			"SELECT cantidad, numero_cuotas, monto_cuota, fecha_solicitud, nomina_procedencia
			FROM t_clientes_creditos
			WHERE documento_id = " . (int) $cedula . "
			AND numero_factura = '" . $factura . "'
			AND cantidad != 0"
		);
		if ($lineas->num_rows() == 0) {
			show_error('No hay un crédito activo en esa factura.', 404);
			return;
		}
		$plan = 0;
		$fecha = '';
		$nomina = '';
		$total = 0;
		foreach ($lineas->result() as $linea) {
			$total += (float) $linea->cantidad;
			$este = $this->planDeLinea($linea->cantidad, $linea->numero_cuotas, $linea->monto_cuota);
			if ($este === 0) {
				continue;
			}
			if ($plan !== 0 && $plan !== $este) {
				show_error('La factura mezcla financiamientos de montos distintos.', 400);
				return;
			}
			$plan = $este;
			$fecha = $linea->fecha_solicitud;
			if (trim((string) $linea->nomina_procedencia) !== '') {
				$nomina = trim($linea->nomina_procedencia);
			}
		}
		if ($plan === 0) {
			show_error(
				'Esta factura no corresponde a un financiamiento de 100, 150, 200 o 300 dólares. El total registrado es ' . number_format($total, 2, ',', '.') . '.',
				404
			);
			return;
		}
		$plantilla = APPPATH . 'formatos/solicitud_' . $plan . '.docx';
		if (!is_file($plantilla)) {
			show_error('No está la plantilla del anexo.', 500);
			return;
		}
		$datos = $this->datosAnexo($cedula, $nomina);
		if (!$datos) {
			show_error('No se encontró la persona.', 404);
			return;
		}
		$cuando = $this->partesFecha($fecha);
		$letras = array(100 => 'CIEN', 150 => 'CIENTO CINCUENTA', 200 => 'DOSCIENTOS', 300 => 'TRESCIENTOS');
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
		$xml = $this->llenar($xml, 'Banco de Nómina:', array(str_repeat('_', 40) => $datos['banco']));
		$xml = $this->llenar($xml, 'Cuenta (20', array(str_repeat('_', 43) => $datos['cuenta']));
		$xml = $this->llenar($xml, 'capital neto solicitado', array(
			str_repeat('_', 42) => $letras[$plan],
			str_repeat('_', 10) => number_format($plan, 2, ',', ''),
		));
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

		$nombre = 'anexo-' . $plan . '-' . $cedula . '.docx';
		header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
		header('Content-Disposition: attachment; filename="' . $nombre . '"');
		header('Content-Length: ' . filesize($tmp));
		header('Cache-Control: no-store');
		readfile($tmp);
		@unlink($tmp);
		exit;
	}

	function planDeLinea($cantidad, $cuotas, $cuota) {
		$clave = (int) round($cantidad) . '|' . (int) $cuotas . '|' . (int) round($cuota);
		$planes = array(
			'192|12|16' => 100,
			'288|12|24' => 150,
			'384|12|32' => 200,
			'576|18|32' => 300,
			'100|12|16' => 100,
			'150|12|24' => 150,
			'200|12|32' => 200,
			'300|18|32' => 300,
		);
		return isset($planes[$clave]) ? $planes[$clave] : 0;
	}

	function datosAnexo($cedula, $nomina) {
		$consulta = $this->db->query(
			"SELECT p.documento_id, p.nacionalidad, p.primer_nombre, p.segundo_nombre,
				p.primer_apellido, p.segundo_apellido, p.direccion, p.municipio, p.calle,
				p.avenida, p.sector, p.ciudad, p.ubicacion, p.telefono, p.celular, p.correo,
				p.rif, p.estado_civil, p.fecha_nacimiento, p.cargo_actual, p.fecha_ingreso,
				p.banco_1, p.cuenta_1, p.titular, i.nombre AS institucion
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
