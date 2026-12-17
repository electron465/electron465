<?php
/**
 *  @author
 *  @package SaGem.system.application.model
 *  @version 1.0.0
 */
class MArchivo extends Model {

	/**
	 * Numero del archivo
	 * @var int
	 */
	var $numero;

	/**
	 * Cedula cedula
	 * @var int
	 */
	var $cedula;

	/**
	 * Nombre banco
	 * @var string
	 */
	var $banco;

	/**
	 * nomina
	 * @var string
	 */
	var $nomina;

	/**
	 * contratos
	 * @var string
	 */
	var $contratos;

	/**
	 * tipo (cancelado o activo)
	 * @var int
	 */
	var $tipo;

	/**
	 * empresa (cooperativa o grupo)
	 * @var int
	 */
	var $empresa;
	
	/**
	 * ubicacion
	 * @var string
	 */
	var $ubicacion;

	function __construct() {
		parent::__construct();

	}

	function Guardar($arr) {
		$msj = '';
		if ($this -> db -> insert('t_archivo', $arr)) {
			$msj = "Se ha registrado con exito...";
		} else {
			$msj = "No se pudo registrar con exito";
		}
		return $msj;

	}

	/**
	 * Numero de archivo que ya tiene la cedula (o null si no tiene).
	 * Si tiene varios, devuelve el de numero mas alto (el mas reciente).
	 */
	function Numero_Por_Cedula($ced) {
		$q = $this -> db -> query("SELECT numero FROM t_archivo WHERE cedula = ? ORDER BY CAST(numero AS UNSIGNED) DESC LIMIT 1", array((int) $ced));
		if ($q -> num_rows() > 0) {
			return $q -> row() -> numero;
		}
		return null;
	}

	/**
	 * Siguiente numero de archivo, tomado de un contador (t_archivo_consecutivo).
	 * Arranca en 320 (ultimo numero real antes de este cambio) y cada llamada suma 1.
	 * El UPDATE con LAST_INSERT_ID es atomico: dos guardados no reciben el mismo numero.
	 */
	function Siguiente_Numero() {
		$this -> db -> query("CREATE TABLE IF NOT EXISTS t_archivo_consecutivo (id INT NOT NULL PRIMARY KEY, valor INT NOT NULL) ENGINE=InnoDB");
		$this -> db -> query("INSERT IGNORE INTO t_archivo_consecutivo (id, valor) VALUES (1, 320)");
		$this -> db -> query("UPDATE t_archivo_consecutivo SET valor = LAST_INSERT_ID(valor + 1) WHERE id = 1");
		$q = $this -> db -> query("SELECT LAST_INSERT_ID() AS n");
		return (int) $q -> row() -> n;
	}

	/**
	 * Lista de ubicaciones (t_ubicacion) para el combo.
	 */
	function Ubicaciones() {
		$lista = array();
		$q = $this -> db -> query("SELECT descripcion FROM t_ubicacion ORDER BY descripcion");
		foreach ($q -> result() as $fila) {
			$lista[] = $fila -> descripcion;
		}
		return $lista;
	}

	/**
	 * Registra el archivo de una cedula nueva con el siguiente numero.
	 * Si no se indica ubicacion se asigna Merida (Principal).
	 * Si la cedula ya tiene archivo, no crea nada y devuelve el numero existente.
	 */
	function Registrar($ced, $ubicacion) {
		$respuesta = array('ok' => 0, 'numero' => '', 'msj' => '');
		if ($ced === '') {
			$respuesta['msj'] = 'Debe indicar la cedula';
			return $respuesta;
		}
		if ($ubicacion === '') {
			$ubicacion = 'Merida (Principal)';
		}
		$ubi = $this -> db -> query("SELECT descripcion FROM t_ubicacion WHERE descripcion = ?", array($ubicacion));
		if ($ubi -> num_rows() == 0) {
			$respuesta['msj'] = 'La ubicacion seleccionada no es valida';
			return $respuesta;
		}

		// Bloqueo para que dos guardados simultaneos no tomen el mismo numero
		$lock = $this -> db -> query("SELECT GET_LOCK('t_archivo_numero', 15) AS ok") -> row() -> ok;
		if ($lock != 1) {
			$respuesta['msj'] = 'El sistema esta ocupado, intente de nuevo';
			return $respuesta;
		}

		$existente = $this -> Numero_Por_Cedula($ced);
		if ($existente !== null) {
			$respuesta['numero'] = $existente;
			$respuesta['msj'] = 'Esta cedula ya tiene archivo';
		} else {
			$numero = $this -> Siguiente_Numero();
			$datos = array(
					'numero' => $numero,
					'cedula' => (int) $ced,
					'banco' => '',
					'nomina' => '',
					'contratos' => '',
					'observa' => '',
					'entregado' => '',
					'recibido' => '',
					'fecha' => date('Y-m-d'),
					'tipo' => 0,
					'empresa' => 0,
					'ubicacion' => $ubicacion,
					'perfil' => ''
			);
			if ($this -> db -> insert('t_archivo', $datos)) {
				$respuesta['ok'] = 1;
				$respuesta['numero'] = $numero;
				$respuesta['msj'] = 'Archivo registrado';
			} else {
				$respuesta['msj'] = 'No se pudo registrar el archivo';
			}
		}
		$this -> db -> query("SELECT RELEASE_LOCK('t_archivo_numero')");
		return $respuesta;
	}

	function Historial_Cliente($ced) {
		$archivo = "SELECT numero,cedula,CONCAT(primer_nombre,' ',segundo_nombre,' ',primer_apellido,' ',segundo_apellido)as nombre,
		banco,nomina,contratos,observa,entregado,recibido,fecha,t_archivo.ubicacion,perfil,
		IF(tipo=0,'Cancelado','Activo')as Tipo,IF(empresa=1,'Grupo','Cooperativa')as Empresa 
		FROM t_archivo
		LEFT JOIN t_personas ON t_archivo.cedula = t_personas.documento_id 
		WHERE cedula=" . $ced;
		$arc = $this -> db -> query($archivo);
		$can = $arc -> num_rows();
		if ($can > 0) {
			$Object = array("Cabezera" => $arc -> list_fields(), "Cuerpo" => $arc -> result(), "Origen" => "Mysql", "msj" => 1);
		}else{
			$Object = array("msj" => 0);
		}
		return json_encode($Object);
	}
	
	function Historial_Cliente_Json($ced) {
		$archivo = "SELECT numero,cedula,CONCAT(primer_nombre,' ',segundo_nombre,' ',primer_apellido,' ',segundo_apellido)as nombre,
		banco,nomina,contratos,observa,entregado,recibido,fecha,t_archivo.ubicacion,perfil,
		IF(tipo=0,'Cancelado','Activo')as tipo,IF(empresa=1,'Grupo','Cooperativa')as empresa 
		FROM t_archivo
		LEFT JOIN t_personas ON t_archivo.cedula = t_personas.documento_id 
		WHERE cedula=" . $ced;
		$filas = array();
		$oCabezera[1] = array("titulo" => "Numero", "atributos" => "width:80px");
		$oCabezera[2] = array("titulo" => "Cedula", "atributos" => "width:100px", "buscar" => 0);
		$oCabezera[3] = array("titulo" => "Nombre", "atributos" => "width:250px");
		$oCabezera[4] = array("titulo" => "Banco", "atributos" => "width:100px");
		$oCabezera[5] = array("titulo" => "Nomina", "atributos" => "width:120px");
		$oCabezera[6] = array("titulo" => "Contratos");
		$oCabezera[7] = array("titulo" => "Observacion", "tipo" => "textArea", "atributos" => "width:120px");
		$oCabezera[8] = array("titulo" => "Entregado","tipo" => "texto");
		$oCabezera[9] = array("titulo" => "Recibido","tipo" => "texto");
		$oCabezera[10] = array("titulo" => "Fecha","tipo" => "calendario");
		$oCabezera[11] = array("titulo" => "Ubicacion","tipo" => "combo");
		$oCabezera[12] = array("titulo" => "Perfil","tipo" => "combo");
		$oCabezera[13] = array("titulo" => "Empresa");
		$oCabezera[14] = array("titulo" => "Tipo");
		$oCabezera[15] = array("titulo" => "#", "tipo" => "bimagen", "funcion" => "Modificar_Carchivo", "parametro" => "1,2,7,8,9,10,11,12", "ruta" => __IMG__ . "botones/aceptar1.png","mantiene"=>1);
		
		$arc = $this -> db -> query($archivo);
		$can = $arc -> num_rows();
		$i=0;
		if ($can > 0) {
			$valores = array('' => 'SELECCIONE Ubiciacion');
			$ubica = $this -> db -> query("SELECT descripcion FROM t_ubicacion");
			foreach ($ubica -> result() as $ubc) {
				$valores[$ubc -> descripcion] = $ubc -> descripcion;
			}
			$valores1 = array('' => 'SELECCIONE');
			$perfil = $this -> db -> query("SELECT nombre FROM t_perfil");
			foreach ($perfil -> result() as $per) {
				$valores1[$per -> nombre] = $per -> nombre;
			}
			foreach ($arc -> result() as $row) {
				$i++;
				$fila[$i] = array("1" => $row -> numero,"2" => $row -> cedula, "3"=> $row -> nombre,"4" => $row -> banco,"5" => $row -> nomina,
									"6" => $row -> contratos,"7" => $row -> observa,"8" => $row -> entregado,"9" => $row -> recibido,"10" => $row -> fecha,
									"11" => $row -> ubicacion,"12" => $row -> perfil,"13" => $row -> empresa,"14" => $row -> tipo,"15"=>"");	
			}
			$objetos = array("11" => $valores,"12"=> $valores1);
			$Object = array("Cabezera" => $oCabezera, "Cuerpo" => $fila, "Origen" => "json", "Objetos" => $objetos,"msj"=>1);
		}else{
			$Object = array("msj" => 0);
		}
		return json_encode($Object);
	}

}
?>