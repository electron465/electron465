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
				p.primer_apellido, p.segundo_apellido, p.direccion, p.municipio, p.parroquia,
				p.urbanizacion, p.calle, p.avenida, p.sector, p.ciudad, p.ubicacion,
				p.correo, i.nombre AS institucion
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
		$nac = preg_replace('/[^A-Z]/', '', $nac);
		if ($nac === '') {
			$nac = 'V';
		}
		$digitos = preg_replace('/\D/', '', (string) $numero);
		return $nac . '-' . number_format((float) $digitos, 0, '', '.');
	}

	function direccion($row) {
		$partes = explode('|', (string) $row->sector);
		$sector = isset($partes[0]) ? $this->valorDireccion($partes[0]) : '';
		$ciudad = isset($partes[1]) ? $this->valorDireccion($partes[1]) : '';
		$estado = isset($partes[2]) ? $this->valorDireccion($partes[2]) : '';
		if ($ciudad === '') {
			$ciudad = $this->valorDireccion(isset($row->ciudad) ? $row->ciudad : '');
		}
		if ($estado === '') {
			$estado = $this->valorDireccion(isset($row->ubicacion) ? $row->ubicacion : '');
		}
		$trozos = array();
		$urbanizacion = $this->valorDireccion(isset($row->urbanizacion) ? $row->urbanizacion : '');
		$parroquia = $this->valorDireccion(isset($row->parroquia) ? $row->parroquia : '');
		if ($urbanizacion !== '') {
			$trozos[] = $this->etiquetarDireccion($urbanizacion, 'Urbanización');
		}
		if ($parroquia !== '') {
			$trozos[] = $this->etiquetarDireccion($parroquia, 'Parroquia');
		}
		if ($sector !== '') {
			$trozos[] = $this->etiquetarDireccion($sector, 'Sector');
		}
		$avenida = $this->valorDireccion(isset($row->avenida) ? $row->avenida : '');
		$calle = $this->valorDireccion(isset($row->calle) ? $row->calle : '');
		$direccion = $this->valorDireccion(isset($row->direccion) ? $row->direccion : '');
		$municipio = $this->valorDireccion(isset($row->municipio) ? $row->municipio : '');
		if ($avenida !== '') {
			$trozos[] = $this->etiquetarDireccion($avenida, 'Avenida');
		}
		if ($calle !== '') {
			$trozos[] = $this->etiquetarDireccion($calle, 'Calle');
		}
		if ($direccion !== '') {
			$trozos[] = $this->etiquetarDireccion($direccion, 'Casa Nro.');
		}
		if ($municipio !== '') {
			$trozos[] = $this->etiquetarDireccion($municipio, 'Municipio');
		}
		if ($ciudad !== '') {
			$trozos[] = $this->etiquetarDireccion($ciudad, 'Ciudad');
		}
		if ($estado !== '') {
			$trozos[] = $this->etiquetarDireccion($estado, 'Estado');
		}
		$texto = implode(', ', $trozos);
		return $this->utf8(trim($texto));
	}

	function valorDireccion($valor) {
		$valor = trim((string) $valor);
		if ($valor === '') {
			return '';
		}
		$normalizado = mb_strtoupper($valor, 'UTF-8');
		$normalizado = trim($normalizado);
		if (in_array($normalizado, array('NO', 'NO POSEE', 'NO TIENE', 'N/A', 'NA', 'S/N', 'SN', '-', '--', '----------', 'NULL'), true)) {
			return '';
		}
		return $valor;
	}

	function etiquetarDireccion($valor, $etiqueta) {
		$valor = trim((string) $valor);
		$etiqueta = trim((string) $etiqueta);
		if ($valor === '' || $etiqueta === '') {
			return $valor;
		}
		if (preg_match('/^' . preg_quote($etiqueta, '/') . '\b/i', $valor)) {
			return $valor;
		}
		return $etiqueta . ' ' . $valor;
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
			"SELECT cantidad, monto_operacion, numero_cuotas, periocidad, fecha_solicitud, fecha_inicio_cobro, nomina_procedencia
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
		$inicio = '';
		$nomina = '';
		foreach ($lineas->result() as $linea) {
			$pedido = (float) $linea->monto_operacion;
			$capital += $pedido;
			if ($pedido >= $mayor) {
				$mayor = $pedido;
				$cuotas = (int) $linea->numero_cuotas;
				$periocidad = $linea->periocidad;
				$inicio = (string) $linea->fecha_inicio_cobro;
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
		$xml = $this->insertarAnexoA($zip, $xml, $datos, $total, $cuota, $cuotas, $periocidad, $inicio , $nomina);
		$xml = $this->negritaDatos($xml, $datos, $nomina);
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

	function insertarAnexoA($zip, $xml, $datos, $total, $cuota, $cuotas, $periocidad, $inicio, $nomina = '') {
		$plantilla = APPPATH . 'formatos/anexo_a.docx';
		if (!is_file($plantilla)) {
			show_error('No está la plantilla del Anexo A.', 500);
			return $xml;
		}
		$origen = new ZipArchive();
		if ($origen->open($plantilla) !== true) {
			show_error('No se pudo abrir el Anexo A.', 500);
			return $xml;
		}
		$hoja = $origen->getFromName('word/document.xml');
		$imagen = $origen->getFromName('word/media/image1.png');
		$origen->close();
		if ($hoja === false) {
			return $xml;
		}
		$hoja = str_replace('r:embed="rId7"', 'r:embed="rIdAnexoA"', $hoja);
		$fechas = $this->fechasCuotas($inicio, $cuotas, $periocidad);
		$inicioTexto = count($fechas) > 0 ? str_replace(' ', '', $fechas[0]) : '';
		$hoja = $this->llenar($hoja, 'Yo,', array(
			str_repeat('_', 68) => $datos['direccion'],
			str_repeat('_', 50) => $datos['nombre'],
			str_repeat('_', 42) => $nomina,
			str_repeat('_', 26) => $datos['cargo'],
			'V-' . str_repeat('_', 18) => $datos['cedula'],
		));
		$cambios = array(
			'TRESCIENTOS OCHENTA Y CUATRO DÓLARES DE LOS ESTADOS UNIDOS DE AMÉRICA ($384,00 USD)' => $this->letras($total) . ' DÓLARES DE LOS ESTADOS UNIDOS DE AMÉRICA ($' . $this->usd($total) . ' USD)',
			'$384,00 USD' => '$' . $this->usd($total) . ' USD',
			'$32,00 USD' => '$' . $this->usd($cuota) . ' USD',
			'12 Cuotas' => $cuotas . ' Cuotas',
		);
		if ($inicioTexto !== '') {
			$cambios['____/____/202__'] = $inicioTexto;
		}
		$hoja = $this->reemplazar($hoja, $cambios);
		$hoja = $this->reemplazarIgual($hoja, 'Mensual', $this->periodicidad($periocidad));
		$hoja = $this->llenar($hoja, 'Nombre y Apellido:', array(str_repeat('_', 32) => $datos['nombre']));
		$hoja = $this->llenar($hoja, 'C.I. N', array('V-' . str_repeat('_', 20) => $datos['cedula']));
		$fragmento = $this->cronogramaAnexoA($hoja, $cuotas, $cuota, $total, $fechas);
		if ($fragmento === '') {
			return $xml;
		}
		if ($imagen !== false && strpos($xml, 'rIdAnexoA') === false) {
			$rels = $zip->getFromName('word/_rels/document.xml.rels');
			if ($rels && strpos($rels, 'rIdAnexoA') === false) {
				$rels = str_replace(
					'</Relationships>',
					'<Relationship Id="rIdAnexoA" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/anexo_a.png"/></Relationships>',
					$rels
				);
				$zip->addFromString('word/_rels/document.xml.rels', $rels);
				$zip->addFromString('word/media/anexo_a.png', $imagen);
			}
		}
		$salto = '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
		$abre = strpos($xml, '<w:document');
		$cierra = $abre === false ? false : strpos($xml, '>', $abre);
		if ($cierra !== false) {
			$apertura = substr($xml, $abre, $cierra - $abre);
			$extra = '';
			if (strpos($apertura, 'xmlns:a=') === false) {
				$extra .= ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"';
			}
			if (strpos($apertura, 'xmlns:pic=') === false) {
				$extra .= ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
			}
			if (strpos($apertura, 'xmlns:a14=') === false) {
				$extra .= ' xmlns:a14="http://schemas.microsoft.com/office/drawing/2010/main"';
			}
			if ($extra !== '') {
				$xml = substr($xml, 0, $cierra) . $extra . substr($xml, $cierra);
			}
		}
		$pos = strpos($xml, 'ANEXO');
		if ($pos === false) {
			return $xml . $salto . $fragmento;
		}
		$corte = substr($xml, 0, $pos);
		$inicioP = false;
		foreach (array('<w:p ', '<w:p>') as $marca) {
			$hallado = strrpos($corte, $marca);
			if ($hallado !== false && ($inicioP === false || $hallado > $inicioP)) {
				$inicioP = $hallado;
			}
		}
		if ($inicioP === false) {
			return $xml;
		}
		$antes = substr($xml, max(0, $inicioP - 500), min(500, $inicioP));
		$prefijo = strpos($antes, 'w:type="page"') === false ? $salto : '';
		return substr($xml, 0, $inicioP) . $prefijo . $fragmento . $salto . substr($xml, $inicioP);
	}

	function cronogramaAnexoA($xml, $cuotas, $cuota, $total, $fechas) {
		$dom = new DOMDocument();
		$dom->preserveWhiteSpace = true;
		$dom->formatOutput = false;
		$errores = libxml_use_internal_errors(true);
		$cargo = $dom->loadXML($xml);
		libxml_clear_errors();
		libxml_use_internal_errors($errores);
		if (!$cargo) {
			return '';
		}
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		$tablas = $dom->getElementsByTagNameNS($espacio, 'tbl');
		if ($tablas->length >= 2) {
		$tabla = $tablas->item(1);
		$filas = array();
		foreach ($tabla->childNodes as $nodo) {
			if ($nodo->localName === 'tr') {
				$filas[] = $nodo;
			}
		}
		if (count($filas) >= 2) {
		$muestra = $filas[1];
		for ($i = count($filas) - 1; $i >= 1; $i--) {
			$tabla->removeChild($filas[$i]);
		}
		$base = round((float) $cuota, 2);
		$acumulado = 0;
		for ($n = 1; $n <= $cuotas; $n++) {
			$fila = $muestra->cloneNode(true);
			$celdas = array();
			foreach ($fila->childNodes as $nodo) {
				if ($nodo->localName === 'tc') {
					$celdas[] = $nodo;
				}
			}
			$monto = $base;
			if ($n === (int) $cuotas) {
				$monto = round($total - $acumulado, 2);
			} else {
				$acumulado = round($acumulado + $base, 2);
			}
			$fecha = isset($fechas[$n - 1]) ? $fechas[$n - 1] : '';
			if (isset($celdas[0])) {
				$this->textoCelda($celdas[0], sprintf('Cuota %02d', $n));
			}
			if (isset($celdas[1])) {
				$this->textoCelda($celdas[1], $fecha);
			}
			if (isset($celdas[2])) {
				$this->textoCelda($celdas[2], '$' . $this->usd($monto));
			}
			$tabla->appendChild($fila);
		}
		}
		}
		$this->fuenteAnexoA($dom);
		$this->quitarNegritaFirma($dom);
		$partes = array();
		$firma = false;
		$cuerpo = $dom->getElementsByTagNameNS($espacio, 'body')->item(0);
		foreach ($cuerpo->childNodes as $nodo) {
			if ($nodo->nodeType !== XML_ELEMENT_NODE || $nodo->localName === 'sectPr') {
				continue;
			}
			if ($firma) {
				break;
			}
			$partes[] = $dom->saveXML($nodo);
			if (strpos($nodo->textContent, 'Firma:') !== false) {
				$firma = true;
			}
		}
		return implode('', $partes);
	}

	function quitarNegritaFirma($dom) {
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		foreach ($dom->getElementsByTagNameNS($espacio, 'p') as $parrafo) {
			$texto = $parrafo->textContent;
			if (strpos($texto, 'Nombre y Apellido:') === false && strpos($texto, 'C.I. N') === false && strpos($texto, 'Firma:') === false) {
				continue;
			}
			$negritas = array();
			foreach ($parrafo->getElementsByTagNameNS($espacio, 'b') as $nodo) {
				$negritas[] = $nodo;
			}
			foreach ($parrafo->getElementsByTagNameNS($espacio, 'bCs') as $nodo) {
				$negritas[] = $nodo;
			}
			foreach ($negritas as $nodo) {
				if ($nodo->parentNode) {
					$nodo->parentNode->removeChild($nodo);
				}
			}
		}
	}

	function textoCelda($celda, $texto) {
		$escrito = false;
		foreach ($celda->getElementsByTagNameNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 't') as $nodo) {
			$nodo->nodeValue = $escrito ? '' : $texto;
			if (!$escrito && trim($texto) !== $texto) {
				$nodo->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
			}
			$escrito = true;
		}
	}

	function fuenteAnexoA($dom) {
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		foreach ($dom->getElementsByTagNameNS($espacio, 'r') as $run) {
			$estilo = null;
			foreach ($run->childNodes as $hijo) {
				if ($hijo->localName === 'rPr') {
					$estilo = $hijo;
					break;
				}
			}
			if ($estilo === null) {
				$estilo = $dom->createElementNS($espacio, 'w:rPr');
				if ($run->firstChild) {
					$run->insertBefore($estilo, $run->firstChild);
				} else {
					$run->appendChild($estilo);
				}
			}
			$tieneFuente = false;
			$tieneTamano = false;
			foreach ($estilo->childNodes as $hijo) {
				if ($hijo->localName === 'rFonts') {
					$tieneFuente = true;
				}
				if ($hijo->localName === 'sz') {
					$tieneTamano = true;
				}
			}
			if (!$tieneFuente) {
				$fuente = $dom->createElementNS($espacio, 'w:rFonts');
				$fuente->setAttributeNS($espacio, 'w:ascii', 'Calibri');
				$fuente->setAttributeNS($espacio, 'w:hAnsi', 'Calibri');
				$fuente->setAttributeNS($espacio, 'w:cs', 'Calibri');
				$estilo->appendChild($fuente);
			}
			if (!$tieneTamano) {
				$tamano = $dom->createElementNS($espacio, 'w:sz');
				$tamano->setAttributeNS($espacio, 'w:val', '19');
				$estilo->appendChild($tamano);
				$tamanoCs = $dom->createElementNS($espacio, 'w:szCs');
				$tamanoCs->setAttributeNS($espacio, 'w:val', '19');
				$estilo->appendChild($tamanoCs);
			}
		}
	}

	function negritaDatos($xml, $datos, $nomina = '') {
		$valores = array();
		foreach (array('nombre', 'cedula', 'direccion', 'institucion', 'cargo', 'telefono', 'correo', 'rif') as $clave) {
			$valor = isset($datos[$clave]) ? trim((string) $datos[$clave]) : '';
			if (strlen($valor) >= 3) {
				$valores[$valor] = $valor;
			}
		}
		$nomina = trim((string) $nomina);
		if (strlen($nomina) >= 3) {
			$valores[$nomina] = $nomina;
		}
		$valores['J-29837846-8'] = 'J-29837846-8';
		if (count($valores) === 0) {
			return $xml;
		}
		$valores = array_values($valores);
		usort($valores, function ($a, $b) {
			$la = strlen($a);
			$lb = strlen($b);
			if ($la === $lb) {
				return 0;
			}
			return $la > $lb ? -1 : 1;
		});
		$abre = strpos($xml, '<w:document');
		$cierra = $abre === false ? false : strpos($xml, '>', $abre);
		$declaracion = ($abre === false || $cierra === false) ? 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"' : trim(substr($xml, $abre + 12, $cierra - $abre - 12));
		$resultado = preg_replace_callback('/<w:p[ >].*?<\/w:p>/s', function ($parrafo) use ($valores, $declaracion) {
			$plano = html_entity_decode(strip_tags($parrafo[0]), ENT_QUOTES, 'UTF-8');
			$presente = false;
			foreach ($valores as $valor) {
				if (strpos($plano, $valor) !== false) {
					$presente = true;
					break;
				}
			}
			if (!$presente) {
				return $parrafo[0];
			}
			return $this->negritaParrafo($parrafo[0], $valores, $declaracion);
		}, $xml);
		return $resultado === null ? $xml : $resultado;
	}

	function negritaParrafo($xmlParrafo, $valores, $declaracion) {
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		$dom = new DOMDocument();
		$dom->preserveWhiteSpace = true;
		$dom->formatOutput = false;
		$errores = libxml_use_internal_errors(true);
		$cargo = $dom->loadXML('<?xml version="1.0" encoding="UTF-8"?><w:document ' . $declaracion . '>' . $xmlParrafo . '</w:document>');
		libxml_clear_errors();
		libxml_use_internal_errors($errores);
		if (!$cargo) {
			return $xmlParrafo;
		}
		$parrafo = $dom->getElementsByTagNameNS($espacio, 'p')->item(0);
		if (!$parrafo) {
			return $xmlParrafo;
		}
		$nodos = array();
		foreach ($parrafo->getElementsByTagNameNS($espacio, 't') as $nodo) {
			$nodos[] = $nodo;
		}
		$texto = '';
		$mapa = array();
		foreach ($nodos as $nodo) {
			$pieza = $nodo->textContent;
			$mapa[] = array('nodo' => $nodo, 'inicio' => strlen($texto));
			$texto .= $pieza;
		}
		$rangos = array();
		foreach ($valores as $valor) {
			$desde = 0;
			$largo = strlen($valor);
			while (($pos = strpos($texto, $valor, $desde)) !== false) {
				$fin = $pos + $largo;
				$choca = false;
				foreach ($rangos as $rango) {
					if ($pos < $rango['fin'] && $fin > $rango['pos']) {
						$choca = true;
						break;
					}
				}
				if (!$choca) {
					$rangos[] = array('pos' => $pos, 'fin' => $fin);
				}
				$desde = $fin;
			}
		}
		if (count($rangos) === 0) {
			return $xmlParrafo;
		}
		foreach ($mapa as $item) {
			$this->partirTextoNegrita($dom, $item['nodo'], $item['inicio'], $rangos);
		}
		$guardado = $dom->saveXML($parrafo);
		return $guardado === false ? $xmlParrafo : $guardado;
	}

	function partirTextoNegrita($dom, $nodo, $inicio, $rangos) {
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		$texto = $nodo->textContent;
		$largo = strlen($texto);
		if ($largo === 0) {
			return;
		}
		$cortes = array(0, $largo);
		foreach ($rangos as $rango) {
			$desde = $rango['pos'] - $inicio;
			$hasta = $rango['fin'] - $inicio;
			if ($hasta <= 0 || $desde >= $largo) {
				continue;
			}
			$cortes[] = max(0, $desde);
			$cortes[] = min($largo, $hasta);
		}
		$cortes = array_values(array_unique($cortes));
		sort($cortes);
		$segmentos = array();
		for ($i = 0; $i < count($cortes) - 1; $i++) {
			if ($cortes[$i] === $cortes[$i + 1]) {
				continue;
			}
			$trozo = substr($texto, $cortes[$i], $cortes[$i + 1] - $cortes[$i]);
			$medio = $inicio + $cortes[$i];
			$negrita = false;
			foreach ($rangos as $rango) {
				if ($medio >= $rango['pos'] && $medio < $rango['fin']) {
					$negrita = true;
					break;
				}
			}
			$segmentos[] = array($trozo, $negrita);
		}
		if (count($segmentos) === 0) {
			return;
		}
		$run = $nodo->parentNode;
		while ($run && $run->localName !== 'r') {
			$run = $run->parentNode;
		}
		if (!$run || !$run->parentNode) {
			return;
		}
		if (count($segmentos) === 1) {
			if ($segmentos[0][1]) {
				$this->marcarNegrita($dom, $run);
			}
			return;
		}
		$padre = $run->parentNode;
		$siguiente = $run->nextSibling;
		$nodo->nodeValue = $segmentos[0][0];
		$this->conservarEspacios($nodo, $segmentos[0][0]);
		if ($segmentos[0][1]) {
			$this->marcarNegrita($dom, $run);
		}
		for ($i = 1; $i < count($segmentos); $i++) {
			$nuevo = $run->cloneNode(true);
			$textos = array();
			foreach ($nuevo->getElementsByTagNameNS($espacio, 't') as $textoNodo) {
				$textos[] = $textoNodo;
			}
			if (count($textos) === 0) {
				continue;
			}
			$textos[0]->nodeValue = $segmentos[$i][0];
			$this->conservarEspacios($textos[0], $segmentos[$i][0]);
			for ($k = 1; $k < count($textos); $k++) {
				$textos[$k]->nodeValue = '';
			}
			if ($segmentos[$i][1]) {
				$this->marcarNegrita($dom, $nuevo);
			} else {
				$this->quitarNegritaRun($nuevo);
			}
			$padre->insertBefore($nuevo, $siguiente);
		}
	}

	function marcarNegrita($dom, $run) {
		$espacio = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
		$estilo = null;
		foreach ($run->childNodes as $hijo) {
			if ($hijo->localName === 'rPr') {
				$estilo = $hijo;
				break;
			}
		}
		if ($estilo === null) {
			$estilo = $dom->createElementNS($espacio, 'w:rPr');
			if ($run->firstChild) {
				$run->insertBefore($estilo, $run->firstChild);
			} else {
				$run->appendChild($estilo);
			}
		}
		foreach ($estilo->childNodes as $hijo) {
			if ($hijo->localName === 'b') {
				return;
			}
		}
		$estilo->appendChild($dom->createElementNS($espacio, 'w:b'));
		$estilo->appendChild($dom->createElementNS($espacio, 'w:bCs'));
	}

	function quitarNegritaRun($run) {
		$quitar = array();
		foreach ($run->childNodes as $hijo) {
			if ($hijo->localName !== 'rPr') {
				continue;
			}
			foreach ($hijo->childNodes as $marca) {
				if ($marca->localName === 'b' || $marca->localName === 'bCs') {
					$quitar[] = $marca;
				}
			}
		}
		foreach ($quitar as $marca) {
			if ($marca->parentNode) {
				$marca->parentNode->removeChild($marca);
			}
		}
	}

	function conservarEspacios($nodo, $texto) {
		if ($texto !== '' && ($texto[0] === ' ' || substr($texto, -1) === ' ')) {
			if (!$nodo->hasAttributeNS('http://www.w3.org/XML/1998/namespace', 'space')) {
				$nodo->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
			}
		}
	}

	function fechasCuotas($fecha, $cuotas, $periocidad) {
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $fecha, $partes)) {
			return array();
		}
		if ((int) $partes[1] < 1901) {
			return array();
		}
		$bases = array(
			'0' => 0.25,
			'1' => 0.5,
			'2' => 0.5,
			'3' => 0.5,
			'4' => 1,
			'5' => 3,
			'6' => 6,
			'7' => 12,
			'8' => 1,
			'9' => 1,
		);
		$codigo = (string) $periocidad;
		$base = isset($bases[$codigo]) ? $bases[$codigo] : 1;
		$diaInicio = (int) $partes[3];
		$mesInicio = (int) $partes[2];
		$anoInicio = (int) $partes[1];
		$fechas = array();
		for ($i = 1; $i <= $cuotas; $i++) {
			$tiempo = ($i - 1) * $base;
			$picado = explode('.', (string) $tiempo);
			$ano = (int) ($picado[0] / 12) + $anoInicio;
			$mes = ((int) $picado[0]) % 12;
			$dia = $diaInicio;
			if (isset($picado[1])) {
				if ($picado[1] === '25') {
					$dia += 7;
				} else if ($picado[1] === '5') {
					$dia += 15;
				} else if ($picado[1] === '75') {
					$dia += 21;
				}
			}
			if ($dia > 30) {
				$mes += 1;
				$dia -= 30;
			}
			$suma = $mes + $mesInicio;
			if ($suma > 12) {
				$ano += 1;
				$mes = $suma - 12;
			} else {
				$mes = $suma;
			}
			$fechas[] = sprintf('%02d / %02d / %04d', $dia, $mes, $ano);
		}
		return $fechas;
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
				p.primer_apellido, p.segundo_apellido, p.direccion, p.municipio, p.parroquia,
				p.urbanizacion, p.calle, p.avenida, p.sector, p.ciudad, p.ubicacion,
				p.telefono, p.celular, p.correo,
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
		$condicionTexto = '';
		if ((string) $row->titular === '1') {
			$condicion = '[  ] Jubilado';
			$marca = '[X] Jubilado';
			$condicionTexto = 'Jubilado / Pensionado';
		} else if ((string) $row->titular === '0') {
			$condicion = '[  ] Fijo';
			$marca = '[X] Fijo';
			$condicionTexto = 'Fijo';
		} else {
			$condicionTexto = trim((string) $row->cargo_actual);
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
			'condicion_texto' => $this->utf8($condicionTexto),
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
