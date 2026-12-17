<?php
/**
 * Arma el contrato de financiamiento a partir de la plantilla Word.
 */
class MContrato_word extends Model {

	function descargar($cedula) {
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
		$zip->addFromString('word/document.xml', $this->reemplazar($xml, $reemplazos));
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
				p.avenida, p.sector, p.ciudad, p.ubicacion, i.nombre AS institucion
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
		);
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
			if (!preg_match_all('/<w:t[^>]*>([^<]*)<\/w:t>/', $bloque, $textos) || count($textos[0]) === 0) {
				return $bloque;
			}
			$original = html_entity_decode(implode('', $textos[1]), ENT_QUOTES, 'UTF-8');
			$nuevo = $original;
			foreach ($reemplazos as $busca => $valor) {
				$nuevo = str_replace($busca, $valor, $nuevo);
			}
			if ($nuevo === $original) {
				return $bloque;
			}
			$puesto = false;
			return preg_replace_callback('/<w:t([^>]*)>([^<]*)<\/w:t>/', function ($nodo) use (&$puesto, $nuevo) {
				$contenido = $puesto ? '' : htmlspecialchars($nuevo, ENT_QUOTES, 'UTF-8');
				$puesto = true;
				return '<w:t' . $nodo[1] . '>' . $contenido . '</w:t>';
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
