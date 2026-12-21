<?php
/**
 * Presupuesto: calcula el crédito y crea los contratos del cliente.
 * El alta copia el mismo registro que Datos del crédito.
 */
class MPresupuesto extends Model {

	function asegurarTabla() {
		$tabla = $this->db->query("SHOW TABLES LIKE 't_tipo_plan'");
		if ($tabla && $tabla->num_rows() > 0) {
			return;
		}
		$this->db->query(
			"CREATE TABLE t_tipo_plan (
				id INT NOT NULL AUTO_INCREMENT,
				nombre VARCHAR(80) NOT NULL,
				porcentaje DECIMAL(8,3) NOT NULL,
				activo TINYINT NOT NULL DEFAULT 1,
				PRIMARY KEY (id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		$this->db->insert('t_tipo_plan', array(
			'nombre' => 'Plan 30%',
			'porcentaje' => 30,
			'activo' => 1,
		));
	}

	function datosCliente($cedula) {
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		if ($cedula === '') {
			return array('ok' => false, 'msg' => 'Indique la cédula del cliente.');
		}
		$consulta = $this->db->query(
			"SELECT p.banco_1, p.banco_2, i.nombre AS institucion
			FROM t_personas p
			LEFT JOIN t_institucion i ON i.id = p.insti
			WHERE p.documento_id = " . (int) $cedula . " LIMIT 1"
		);
		if (!$consulta || $consulta->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'Consulte primero al cliente.');
		}
		$persona = $consulta->row();
		$nominas = array();
		$linajes = array();
		$this->agregarDato($nominas, $persona->institucion);
		$this->agregarDato($linajes, $persona->banco_1);
		$this->agregarDato($linajes, $persona->banco_2);
		$credito = $this->db->query(
			"SELECT nomina_procedencia, cobrado_en FROM t_clientes_creditos
			WHERE documento_id = " . (int) $cedula . "
			ORDER BY credito_id DESC LIMIT 1"
		);
		$nomina = trim((string) $persona->institucion);
		$linaje = trim((string) $persona->banco_1);
		if ($credito && $credito->num_rows() > 0) {
			$ultimo = $credito->row();
			$this->agregarDato($nominas, $ultimo->nomina_procedencia);
			$this->agregarDato($linajes, $ultimo->cobrado_en);
			if (trim((string) $ultimo->nomina_procedencia) !== '') {
				$nomina = trim((string) $ultimo->nomina_procedencia);
			}
			if (trim((string) $ultimo->cobrado_en) !== '') {
				$linaje = trim((string) $ultimo->cobrado_en);
			}
		}
		return array(
			'ok' => true,
			'nominas' => $nominas,
			'linajes' => $linajes,
			'nomina' => $nomina,
			'linaje' => $linaje,
		);
	}

	function agregarDato(&$lista, $valor) {
		$valor = trim((string) $valor);
		if ($valor === '' || $valor === '----------' || $valor === '0') {
			return;
		}
		if (!in_array($valor, $lista, true)) {
			$lista[] = $valor;
		}
	}

	function listarPlanes($soloActivos = false) {
		$this->asegurarTabla();
		$sql = "SELECT id, nombre, porcentaje, activo FROM t_tipo_plan";
		if ($soloActivos) {
			$sql .= " WHERE activo = 1";
		}
		$sql .= " ORDER BY nombre";
		$consulta = $this->db->query($sql);
		$planes = array();
		if ($consulta) {
			foreach ($consulta->result() as $fila) {
				$planes[] = array(
					'id' => (int) $fila->id,
					'nombre' => $fila->nombre,
					'porcentaje' => (float) $fila->porcentaje,
					'activo' => (int) $fila->activo,
				);
			}
		}
		return $planes;
	}

	function guardarPlan($id, $nombre, $porcentaje) {
		$this->asegurarTabla();
		$nombre = trim((string) $nombre);
		$porcentaje = str_replace(',', '.', trim((string) $porcentaje));
		if ($nombre === '' || !is_numeric($porcentaje) || (float) $porcentaje < 0) {
			return array('ok' => false, 'msg' => 'Indique el nombre del plan y un porcentaje válido.');
		}
		$datos = array(
			'nombre' => $nombre,
			'porcentaje' => round((float) $porcentaje, 3),
			'activo' => 1,
		);
		$id = (int) $id;
		if ($id > 0) {
			$this->db->where('id', $id);
			$this->db->update('t_tipo_plan', $datos);
		} else {
			$this->db->insert('t_tipo_plan', $datos);
			$id = (int) $this->db->insert_id();
		}
		return array('ok' => true, 'msg' => 'Plan guardado.', 'id' => $id);
	}

	function calcularLineas($lineas) {
		if (!is_array($lineas) || count($lineas) === 0) {
			return array('ok' => false, 'msg' => 'Agregue al menos un contrato.');
		}
		$resumen = array();
		foreach ($lineas as $indice => $linea) {
			$calculo = $this->calcularLinea($linea, $indice + 1);
			if (!$calculo['ok']) {
				return $calculo;
			}
			$resumen[] = $calculo['linea'];
		}
		return array('ok' => true, 'lineas' => $resumen);
	}

	function calcularLinea($linea, $numero) {
		$capital = $this->monto(isset($linea['monto']) ? $linea['monto'] : '');
		$cuota = $this->monto(isset($linea['cuota']) ? $linea['cuota'] : '');
		$meses = (int) (isset($linea['meses']) ? $linea['meses'] : 0);
		$periocidad = isset($linea['periocidad']) ? (string) $linea['periocidad'] : '';
		$tipo = isset($linea['tipo']) ? (string) $linea['tipo'] : '';
		$nomina = trim(isset($linea['nomina']) ? (string) $linea['nomina'] : '');
		$linaje = trim(isset($linea['linaje']) ? (string) $linea['linaje'] : '');
		$inicio = trim(isset($linea['inicio']) ? (string) $linea['inicio'] : '');
		$formas = $this->formas();
		$periodos = $this->periocidades();
		if ($capital <= 0) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita el monto a solicitar.');
		}
		if ($meses < 1 || $meses > 100) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita la cantidad de meses.');
		}
		if ($cuota <= 0) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita el monto por cuota.');
		}
		if (!isset($formas[$tipo])) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita el tipo de contrato.');
		}
		if ($nomina === '' || $nomina === '----------') {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita la nómina.');
		}
		if ($linaje === '' || $linaje === '----------') {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita el linaje.');
		}
		if (!isset($periodos[$periocidad])) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita la periodicidad.');
		}
		$periocidadNombre = trim(isset($linea['periocidad_nombre']) ? (string) $linea['periocidad_nombre'] : '');
		if ($periocidadNombre === '') {
			$periocidadNombre = $periodos[$periocidad];
		}
		if (!$this->fechaValida($inicio)) {
			return array('ok' => false, 'msg' => 'El contrato ' . $numero . ' necesita la fecha de inicio de cobro.');
		}
		$inicio = $this->posicionarInicio($inicio, $periocidad);
		$total = round($cuota * $meses, 2);
		$pagos = $this->planPagos($inicio, $meses, $cuota, $total, $periocidad);
		$fin = '';
		if (count($pagos) > 0) {
			$ultima = explode('/', $pagos[count($pagos) - 1]['fecha']);
			$fin = $ultima[2] . '-' . $ultima[1] . '-' . $ultima[0];
		}
		return array(
			'ok' => true,
			'linea' => array(
				'pagos' => $pagos,
				'tipo' => $tipo,
				'tipo_nombre' => $formas[$tipo],
				'forma_contrato' => (int) $tipo,
				'directa' => 0,
				'nomina' => $nomina,
				'linaje' => $linaje,
				'meses' => $meses,
				'periocidad' => (int) $periocidad,
				'periocidad_nombre' => $periocidadNombre,
				'inicio' => $inicio,
				'fin' => $fin,
				'capital' => $capital,
				'total' => $total,
				'cuota' => $cuota,
			),
		);
	}

	function crear($cedula, $lineas, $sesion) {
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		if ($cedula === '') {
			return array('ok' => false, 'msg' => 'Indique la cédula del cliente.');
		}
		$persona = $this->db->query("SELECT documento_id FROM t_personas WHERE documento_id = " . (int) $cedula . " LIMIT 1");
		if (!$persona || $persona->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'Primero registre o busque al cliente. El contrato se asigna a una cédula ya guardada.');
		}
		$calculo = $this->calcularLineas($lineas);
		if (!$calculo['ok']) {
			return $calculo;
		}
		$factura = $this->siguienteFactura();
		$hoy = date('Y-m-d');
		$creados = array();
		foreach ($calculo['lineas'] as $linea) {
			$contrato = $this->siguienteContrato();
			$fila = array(
				'documento_id' => (int) $cedula,
				'contrato_id' => $contrato,
				'fecha_solicitud' => $hoy,
				'fecha_inicio_cobro' => $linea['inicio'],
				'motivo' => 2,
				'cantidad' => $linea['total'],
				'monto_total' => $linea['total'],
				'numero_cuotas' => $linea['meses'],
				'periocidad' => $linea['periocidad'],
				'nomina_procedencia' => $linea['nomina'],
				'monto_cuota' => $linea['cuota'],
				'condicion' => 0,
				'num_operacion' => '',
				'fecha_operacion' => $hoy,
				'forma_contrato' => $linea['forma_contrato'],
				'empresa' => 1,
				'cobrado_en' => $linea['linaje'],
				'observaciones' => '',
				'numero_factura' => $factura,
				'monto_operacion' => $linea['capital'],
				'estatus' => 1,
				'serial' => '',
				'estado_verificado' => 0,
				'codigo_n' => $sesion['ubicacion'],
				'codigo_n_a' => $sesion['usuario'],
				'expediente_c' => $sesion['usuario'],
				'marca_consulta' => 5,
				'ncheque' => '',
				'mcheque' => 0,
				'numero_control' => '',
			);
			$nivel = (int) $sesion['nivel'];
			if ($nivel === 0 || $nivel === 5 || $nivel === 3 || $nivel === 18 || $nivel === 1) {
				$fila['estado_verificado'] = 4;
			}
			$depurar = $this->db->db_debug;
			$this->db->db_debug = false;
			$guardo = $this->db->insert('t_clientes_creditos', $fila);
			$this->db->db_debug = $depurar;
			if (!$guardo) {
				return array('ok' => false, 'msg' => 'No se pudo crear el contrato ' . $contrato . '. Intente de nuevo.');
			}
			$linea['contrato_id'] = $contrato;
			$linea['numero_factura'] = $factura;
			$creados[] = $linea;
		}
		$this->db->query("INSERT IGNORE INTO t_aceptado (documento_id) VALUES ('" . (int) $cedula . "')");
		return array(
			'ok' => true,
			'msg' => 'Se crearon ' . count($creados) . ' contrato(s) y quedaron asignados al cliente.',
			'factura' => $factura,
			'lineas' => $creados,
		);
	}

	function formas() {
		return array(
			'0' => 'UNICO',
			'1' => 'ESPECIAL - AGUINALDOS',
			'2' => 'ESPECIAL - VACACIONES',
			'7' => 'ESPECIAL - COSECHAEXPRESS',
		);
	}

	function periocidades() {
		return array(
			'4' => 'MENSUAL',
			'9' => 'MENSUAL- BONOEXPRESS',
			'0' => 'SEMANAL',
			'2' => 'QUINCENAL 15 - 30',
			'3' => 'QUINCENAL 10 - 25',
			'5' => 'Mensual - 15',
			'6' => 'Mensual - 30',
			'9' => 'MENSUAL-25',
		);
	}

	function diaCobro($periocidad) {
		$dias = array(
			'2' => 15,
			'3' => 10,
			'5' => 15,
			'6' => 30,
		);
		return isset($dias[$periocidad]) ? $dias[$periocidad] : 0;
	}

	function posicionarInicio($inicio, $periocidad) {
		$dia = $this->diaCobro($periocidad);
		if ($dia < 1) {
			return $inicio;
		}
		$partes = explode('-', $inicio);
		$ultimo = (int) date('t', strtotime($partes[0] . '-' . $partes[1] . '-01'));
		if ($dia > $ultimo) {
			$dia = $ultimo;
		}
		return sprintf('%04d-%02d-%02d', (int) $partes[0], (int) $partes[1], $dia);
	}

	function monto($valor) {
		$valor = trim((string) $valor);
		$valor = str_replace(' ', '', $valor);
		if (strpos($valor, ',') !== false) {
			$valor = str_replace('.', '', $valor);
			$valor = str_replace(',', '.', $valor);
		}
		if (!is_numeric($valor)) {
			return 0;
		}
		return round((float) $valor, 2);
	}

	function planPagos($inicio, $meses, $cuota, $total, $periocidad) {
		$bases = array(
			'0' => 0.25,
			'2' => 0.5,
			'3' => 0.5,
			'4' => 1,
			'5' => 1,
			'6' => 1,
			'9' => 1,
		);
		$base = isset($bases[$periocidad]) ? $bases[$periocidad] : 1;
		$partes = explode('-', $inicio);
		$diaInicio = (int) $partes[2];
		$mesInicio = (int) $partes[1];
		$anoInicio = (int) $partes[0];
		$pagos = array();
		$acumulado = 0;
		for ($i = 1; $i <= $meses; $i++) {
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
			$ultimo = (int) date('t', strtotime(sprintf('%04d-%02d-01', $ano, $mes)));
			if ($dia > $ultimo) {
				$dia = $ultimo;
			}
			$monto = $cuota;
			if ($i === (int) $meses) {
				$monto = round($total - $acumulado, 2);
			} else {
				$acumulado = round($acumulado + $cuota, 2);
			}
			$pagos[] = array(
				'numero' => $i,
				'fecha' => sprintf('%02d/%02d/%04d', $dia, $mes, $ano),
				'monto' => $monto,
			);
		}
		return $pagos;
	}

	function fechaValida($fecha) {
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
			return false;
		}
		$partes = explode('-', $fecha);
		return checkdate((int) $partes[1], (int) $partes[2], (int) $partes[0]);
	}

	function siguienteContrato() {
		$consulta = $this->db->query("SELECT MAX(CAST(SUBSTRING(contrato_id, 3) AS UNSIGNED)) AS cantidad FROM t_clientes_creditos WHERE contrato_id LIKE 'N-%'");
		$actual = 0;
		if ($consulta && $consulta->num_rows() > 0) {
			$actual = (int) $consulta->row()->cantidad;
		}
		$estado = $this->db->query("SELECT MAX(CAST(SUBSTRING(oidc, 3) AS UNSIGNED)) AS cantidad FROM t_estadoejecucion WHERE oidc LIKE 'N-%'");
		if ($estado && $estado->num_rows() > 0 && (int) $estado->row()->cantidad > $actual) {
			$actual = (int) $estado->row()->cantidad;
		}
		do {
			$actual++;
			$contrato = 'N-' . str_pad((string) $actual, 8, '0', STR_PAD_LEFT);
			$existe = $this->db->query("SELECT contrato_id FROM t_clientes_creditos WHERE contrato_id = '" . $contrato . "' LIMIT 1");
			$ocupado = $this->db->query("SELECT oidc FROM t_estadoejecucion WHERE oidc = '" . $contrato . "' LIMIT 1");
		} while (($existe && $existe->num_rows() > 0) || ($ocupado && $ocupado->num_rows() > 0));
		return $contrato;
	}

	function siguienteFactura() {
		$consulta = $this->db->query("SELECT numero_factura FROM t_clientes_creditos WHERE numero_factura REGEXP '^F[0-9]{6}$' ORDER BY credito_id DESC LIMIT 1");
		$actual = 0;
		if ($consulta && $consulta->num_rows() > 0) {
			$actual = (int) substr($consulta->row()->numero_factura, 1);
		}
		do {
			$actual++;
			$factura = 'F' . str_pad((string) $actual, 6, '0', STR_PAD_LEFT);
			$existe = $this->db->query("SELECT contrato_id FROM t_clientes_creditos WHERE numero_factura = '" . $factura . "' LIMIT 1");
		} while ($existe && $existe->num_rows() > 0);
		return $factura;
	}

	function asegurarSolicitudes() {
		$this->db->query(
			"CREATE TABLE IF NOT EXISTS t_presupuesto_solicitud (
				id INT NOT NULL AUTO_INCREMENT,
				documento_id INT NOT NULL,
				fecha DATETIME NOT NULL,
				estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
				usuario VARCHAR(80) NOT NULL,
				ubicacion VARCHAR(80) NOT NULL,
				factura VARCHAR(20) NOT NULL DEFAULT '',
				total DECIMAL(14,2) NOT NULL DEFAULT 0,
				PRIMARY KEY (id),
				KEY estado (estado),
				KEY documento_id (documento_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		$this->db->query(
			"CREATE TABLE IF NOT EXISTS t_presupuesto_solicitud_linea (
				id INT NOT NULL AUTO_INCREMENT,
				solicitud_id INT NOT NULL,
				orden INT NOT NULL,
				monto DECIMAL(14,2) NOT NULL,
				meses INT NOT NULL,
				cuota DECIMAL(14,2) NOT NULL,
				tipo VARCHAR(10) NOT NULL,
				tipo_nombre VARCHAR(80) NOT NULL,
				nomina VARCHAR(180) NOT NULL,
				linaje VARCHAR(180) NOT NULL,
				periocidad INT NOT NULL,
				periocidad_nombre VARCHAR(80) NOT NULL,
				inicio DATE NOT NULL,
				fin DATE NOT NULL,
				total DECIMAL(14,2) NOT NULL,
				contrato_id VARCHAR(20) NOT NULL DEFAULT '',
				pagos TEXT NOT NULL,
				PRIMARY KEY (id),
				KEY solicitud_id (solicitud_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	function guardarSolicitud($cedula, $lineas, $sesion) {
		$this->asegurarSolicitudes();
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		if ($cedula === '') {
			return array('ok' => false, 'msg' => 'Indique la cédula del cliente.');
		}
		$persona = $this->db->query("SELECT documento_id FROM t_personas WHERE documento_id = " . (int) $cedula . " LIMIT 1");
		if (!$persona || $persona->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'Primero consulte al cliente. El presupuesto se guarda a una cédula ya registrada.');
		}
		$calculo = $this->calcularLineas($lineas);
		if (!$calculo['ok']) {
			return $calculo;
		}
		$total = 0;
		foreach ($calculo['lineas'] as $linea) {
			$total += $linea['total'];
		}
		$this->db->insert('t_presupuesto_solicitud', array(
			'documento_id' => (int) $cedula,
			'fecha' => date('Y-m-d H:i:s'),
			'estado' => 'pendiente',
			'usuario' => isset($sesion['usuario']) ? $sesion['usuario'] : '',
			'ubicacion' => isset($sesion['ubicacion']) ? $sesion['ubicacion'] : '',
			'factura' => '',
			'total' => round($total, 2),
		));
		$id = (int) $this->db->insert_id();
		if ($id < 1) {
			return array('ok' => false, 'msg' => 'No se pudo guardar el presupuesto.');
		}
		foreach ($calculo['lineas'] as $indice => $linea) {
			$this->db->insert('t_presupuesto_solicitud_linea', array(
				'solicitud_id' => $id,
				'orden' => $indice + 1,
				'monto' => $linea['capital'],
				'meses' => $linea['meses'],
				'cuota' => $linea['cuota'],
				'tipo' => $linea['tipo'],
				'tipo_nombre' => $linea['tipo_nombre'],
				'nomina' => $linea['nomina'],
				'linaje' => $linea['linaje'],
				'periocidad' => $linea['periocidad'],
				'periocidad_nombre' => $linea['periocidad_nombre'],
				'inicio' => $linea['inicio'],
				'fin' => $linea['fin'],
				'total' => $linea['total'],
				'contrato_id' => '',
				'pagos' => json_encode($linea['pagos']),
			));
		}
		return array('ok' => true, 'msg' => 'Presupuesto guardado. Quedó pendiente.', 'id' => $id);
	}

	function listarPendientes($cedula = '') {
		$this->asegurarSolicitudes();
		$filtro = '';
		$cedula = preg_replace('/\D/', '', (string) $cedula);
		if ($cedula !== '') {
			$filtro = " AND s.documento_id = " . (int) $cedula;
		}
		$consulta = $this->db->query(
			"SELECT s.id, s.documento_id, s.fecha, s.total, s.usuario,
				CONCAT(p.primer_nombre, ' ', p.segundo_nombre, ' ', p.primer_apellido, ' ', p.segundo_apellido) AS nombre,
				(SELECT COUNT(*) FROM t_presupuesto_solicitud_linea l WHERE l.solicitud_id = s.id) AS contratos
			FROM t_presupuesto_solicitud s
			LEFT JOIN t_personas p ON p.documento_id = s.documento_id
			WHERE s.estado = 'pendiente'" . $filtro . "
			ORDER BY s.id DESC"
		);
		$lista = array();
		if ($consulta) {
			foreach ($consulta->result() as $fila) {
				$lista[] = array(
					'id' => (int) $fila->id,
					'cedula' => $fila->documento_id,
					'nombre' => trim(preg_replace('/\s+/', ' ', $fila->nombre)),
					'fecha' => $fila->fecha,
					'total' => (float) $fila->total,
					'contratos' => (int) $fila->contratos,
					'usuario' => $fila->usuario,
				);
			}
		}
		return array('ok' => true, 'presupuestos' => $lista);
	}

	function lineasDeSolicitud($id) {
		$consulta = $this->db->query("SELECT * FROM t_presupuesto_solicitud_linea WHERE solicitud_id = " . (int) $id . " ORDER BY orden ASC");
		$lineas = array();
		if ($consulta) {
			foreach ($consulta->result() as $fila) {
				$lineas[] = array(
					'monto' => $fila->monto,
					'cuota' => $fila->cuota,
					'tipo' => $fila->tipo,
					'nomina' => $fila->nomina,
					'linaje' => $fila->linaje,
					'meses' => $fila->meses,
					'periocidad' => (string) $fila->periocidad,
					'periocidad_nombre' => $fila->periocidad_nombre,
					'inicio' => $fila->inicio,
				);
			}
		}
		return $lineas;
	}

	function crearDesdeSolicitud($id, $sesion) {
		$this->asegurarSolicitudes();
		$id = (int) $id;
		$consulta = $this->db->query("SELECT * FROM t_presupuesto_solicitud WHERE id = " . $id . " LIMIT 1");
		if (!$consulta || $consulta->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'No se encontró el presupuesto.');
		}
		$solicitud = $consulta->row();
		if ($solicitud->estado !== 'pendiente') {
			return array('ok' => false, 'msg' => 'Ese presupuesto ya no está pendiente.');
		}
		$lineas = $this->lineasDeSolicitud($id);
		$creado = $this->crear($solicitud->documento_id, $lineas, $sesion);
		if (!$creado['ok']) {
			return $creado;
		}
		$this->db->where('id', $id);
		$this->db->update('t_presupuesto_solicitud', array(
			'estado' => 'creado',
			'factura' => $creado['factura'],
		));
		foreach ($creado['lineas'] as $indice => $linea) {
			if (!empty($linea['contrato_id'])) {
				$this->db->where('solicitud_id', $id);
				$this->db->where('orden', $indice + 1);
				$this->db->update('t_presupuesto_solicitud_linea', array('contrato_id' => $linea['contrato_id']));
			}
		}
		$creado['cedula'] = $solicitud->documento_id;
		$creado['solicitud_id'] = $id;
		return $creado;
	}

	function eliminarSolicitud($id) {
		$this->asegurarSolicitudes();
		$id = (int) $id;
		if ($id < 1) {
			return array('ok' => false, 'msg' => 'No se encontró el presupuesto.');
		}
		$consulta = $this->db->query("SELECT estado FROM t_presupuesto_solicitud WHERE id = " . $id . " LIMIT 1");
		if (!$consulta || $consulta->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'No se encontró el presupuesto.');
		}
		if ($consulta->row()->estado !== 'pendiente') {
			return array('ok' => false, 'msg' => 'Ese presupuesto ya no está pendiente.');
		}
		$this->db->query("DELETE FROM t_presupuesto_solicitud_linea WHERE solicitud_id = " . $id);
		$this->db->query("DELETE FROM t_presupuesto_solicitud WHERE id = " . $id . " AND estado = 'pendiente'");
		return array('ok' => true, 'msg' => 'Presupuesto eliminado.');
	}

	function datosDescarga($id) {
		$this->asegurarSolicitudes();
		$id = (int) $id;
		$consulta = $this->db->query("SELECT * FROM t_presupuesto_solicitud WHERE id = " . $id . " LIMIT 1");
		if (!$consulta || $consulta->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'No se encontró el presupuesto.');
		}
		$solicitud = $consulta->row();
		$persona = $this->db->query(
			"SELECT p.documento_id, p.primer_nombre, p.segundo_nombre, p.primer_apellido, p.segundo_apellido,
				p.rif, p.nacionalidad, p.fecha_nacimiento, p.telefono, p.celular, p.correo, p.direccion,
				p.ciudad, p.municipio, p.cargo_actual, p.ingreso_mensual, i.nombre AS institucion
			FROM t_personas p
			LEFT JOIN t_institucion i ON i.id = p.insti
			WHERE p.documento_id = " . (int) $solicitud->documento_id . " LIMIT 1"
		);
		if (!$persona || $persona->num_rows() === 0) {
			return array('ok' => false, 'msg' => 'No se encontró el cliente del presupuesto.');
		}
		$cliente = $persona->row();
		$lineas = array();
		$detalle = $this->db->query("SELECT * FROM t_presupuesto_solicitud_linea WHERE solicitud_id = " . $id . " ORDER BY orden ASC");
		if ($detalle) {
			foreach ($detalle->result() as $fila) {
				$pagos = json_decode($fila->pagos, true);
				$lineas[] = array(
					'tipo_nombre' => $fila->tipo_nombre,
					'nomina' => $fila->nomina,
					'linaje' => $fila->linaje,
					'capital' => (float) $fila->monto,
					'meses' => (int) $fila->meses,
					'cuota' => (float) $fila->cuota,
					'periocidad_nombre' => $fila->periocidad_nombre,
					'inicio' => $fila->inicio,
					'fin' => $fila->fin,
					'total' => (float) $fila->total,
					'pagos' => is_array($pagos) ? $pagos : array(),
				);
			}
		}
		return array(
			'ok' => true,
			'solicitud' => array(
				'id' => (int) $solicitud->id,
				'fecha' => $solicitud->fecha,
				'estado' => $solicitud->estado,
				'total' => (float) $solicitud->total,
				'usuario' => $solicitud->usuario,
			),
			'cliente' => array(
				'cedula' => $cliente->documento_id,
				'nombre' => trim($cliente->primer_nombre . ' ' . $cliente->segundo_nombre . ' ' . $cliente->primer_apellido . ' ' . $cliente->segundo_apellido),
				'rif' => $cliente->rif,
				'nacionalidad' => $cliente->nacionalidad,
				'fecha_nacimiento' => $cliente->fecha_nacimiento,
				'telefono' => $cliente->telefono,
				'celular' => $cliente->celular,
				'correo' => $cliente->correo,
				'direccion' => $cliente->direccion,
				'ciudad' => $cliente->ciudad,
				'municipio' => $cliente->municipio,
				'cargo' => $cliente->cargo_actual,
				'ingreso_mensual' => $cliente->ingreso_mensual,
				'institucion' => $cliente->institucion,
			),
			'lineas' => $lineas,
		);
	}
}
