<?php
/**
 * Panel de control (módulos nuevos, sin tocar cooperativa.php).
 */
if (!isset($_SESSION)) {
    session_start();
}
date_default_timezone_set('America/Caracas');

class panel extends Controller {

    public function __construct() {
        parent::__construct();
        $this->load->database();
        $this->load->helper('url');
        $this->load->model('CMenu');
        $this->load->library('session');
    }

    private function login() {
        redirect('cooperativa/login');
    }

    function panelDolar() {
        if ($this->session->userdata('usuario')) {
            $data['Menu'] = $this->CMenu->getHtml_Menu($this->session->userdata('nivel'));
            $data['Nivel'] = $this->session->userdata('nivel');
            $this->load->view('panel/panelDolar', $data);
        } else {
            $this->login();
        }
    }

    function getPrecioDolarEstado() {
        if (!$this->session->userdata('usuario')) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada'));
            return;
        }
        $this->load->model('mprecio_dolar', 'MPrecio_dolar');
        $banco = isset($_POST['banco']) ? $_POST['banco'] : '';
        $estado = $this->MPrecio_dolar->getEstadoPanel($banco);
        $estado['ok'] = true;
        echo json_encode($estado);
    }

    /**
     * Registro obligatorio de ambas tasas (BCV y Cobranza) en una sola operación.
     */
    function guardarPrecioDolar() {
        if (!$this->session->userdata('usuario')) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada'));
            return;
        }
        $this->load->model('mprecio_dolar', 'MPrecio_dolar');
        $precioBcv = isset($_POST['precio_bcv']) ? $_POST['precio_bcv'] : '';
        $precioCobranza = isset($_POST['precio_cobranza']) ? $_POST['precio_cobranza'] : '';
        $fecha = isset($_POST['fecha']) ? $_POST['fecha'] : '';
        $banco = isset($_POST['banco']) ? $_POST['banco'] : '';
        $usuario = $this->session->userdata('usuario');
        echo json_encode($this->MPrecio_dolar->guardarAmbos($precioBcv, $precioCobranza, $usuario, $fecha, $banco));
    }

    /**
     * Precio del dólar vigente (consumido por cobranza TXT Bolívares y otros módulos).
     * Por defecto BCV; se puede pedir 'cobranza' vía POST 'tipo', y el banco propio vía
     * POST 'banco' (si no se indica, General; un banco sin tasa propia devuelve ok=false).
     */
    function getPrecioDolarVigente() {
        $this->load->model('mprecio_dolar', 'MPrecio_dolar');
        $tipo = isset($_POST['tipo']) ? $_POST['tipo'] : MPrecio_dolar::TIPO_BCV;
        $banco = isset($_POST['banco']) ? $_POST['banco'] : '';
        $row = $this->MPrecio_dolar->getPrecioActivo($tipo, $banco);
        if ($row) {
            echo json_encode(array('ok' => true, 'precio' => (float) $row->precio, 'fecha' => $row->fecha));
        } else {
            echo json_encode(array('ok' => false, 'precio' => 0, 'fecha' => ''));
        }
    }

    // ------------------------------------------------------------------
    // Correo SES — pantalla de prueba del envío por Amazon SES
    // (libraries/Correo_ses.php). Mismo nivel de acceso que el menú
    // "Panel de Control".
    // ------------------------------------------------------------------

    private function puedeAdministrarCorreo() {
        $nivel = $this->session->userdata('nivel');
        return $this->session->userdata('usuario')
            && (in_array((int) $nivel, array(0, 8, 9), true) || $this->session->userdata('usuario') == 'carlos');
    }

    function panelCorreo() {
        if (!$this->session->userdata('usuario')) {
            $this->login();
            return;
        }
        if (!$this->puedeAdministrarCorreo()) {
            echo 'No tiene permiso para acceder a este módulo.';
            return;
        }
        $data['Menu'] = $this->CMenu->getHtml_Menu($this->session->userdata('nivel'));
        $data['Nivel'] = $this->session->userdata('nivel');
        $this->load->view('panel/panelCorreo', $data);
    }

    function getCorreoEstado() {
        if (!$this->puedeAdministrarCorreo()) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada o sin permiso'));
            return;
        }
        $this->load->library('correo_ses');
        $this->load->library('correo_eventos');
        echo json_encode(array(
            'ok' => true,
            'config' => $this->correo_ses->resumenConfig(),
            'plantillas' => $this->plantillasCorreo(),
            'historial' => $this->correo_ses->historial(30),
            'bloqueados' => $this->correo_eventos->listarInvalidos(100),
            'eventos' => $this->correo_eventos->listarEventos(30),
        ));
    }

    function desbloquearCorreo() {
        if (!$this->puedeAdministrarCorreo()) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada o sin permiso'));
            return;
        }
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
        $this->load->library('correo_eventos');
        $ok = $email !== '' && $this->correo_eventos->desbloquear($email, $this->session->userdata('usuario'));
        echo json_encode(array('ok' => $ok, 'msg' => $ok ? 'Correo desbloqueado.' : 'No se encontró ese correo bloqueado.'));
    }

    /**
     * Simula un aviso de SES (rebote permanente o queja) para un correo, sin
     * pasar por AWS — para probar el bloqueo en local, donde SNS no puede
     * llegar. Usa el mismo procesamiento que los avisos reales.
     */
    function simularEventoCorreo() {
        if (!$this->puedeAdministrarCorreo()) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada o sin permiso'));
            return;
        }
        $email = isset($_POST['email']) ? trim($_POST['email']) : '';
        $tipo = isset($_POST['tipo']) && $_POST['tipo'] === 'Complaint' ? 'Complaint' : 'Bounce';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(array('ok' => false, 'msg' => 'Correo inválido.'));
            return;
        }
        $mensaje = array(
            'notificationType' => $tipo,
            'mail' => array('messageId' => 'SIMULADO-' . date('YmdHis')),
        );
        if ($tipo === 'Bounce') {
            $mensaje['bounce'] = array(
                'bounceType' => 'Permanent', 'bounceSubType' => 'General',
                'bouncedRecipients' => array(array('emailAddress' => $email, 'diagnosticCode' => 'Simulado desde el panel por ' . $this->session->userdata('usuario'))),
            );
        } else {
            $mensaje['complaint'] = array(
                'complaintFeedbackType' => 'abuse',
                'complainedRecipients' => array(array('emailAddress' => $email)),
            );
        }
        $this->load->library('correo_eventos');
        $this->correo_eventos->procesarNotificacionSes($mensaje);
        echo json_encode(array('ok' => true, 'msg' => 'Evento simulado: ' . $email . ' quedó bloqueado.'));
    }

    function probarConexionCorreo() {
        if (!$this->puedeAdministrarCorreo()) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada o sin permiso'));
            return;
        }
        $this->load->library('correo_ses');
        echo json_encode($this->correo_ses->probarConexion());
    }

    /** Plantillas disponibles: views/correos/*.php (sin layout ni componentes "_"). */
    private function plantillasCorreo() {
        $lista = array();
        foreach (glob(APPPATH . 'views/correos/*.php') as $ruta) {
            $nombre = basename($ruta, '.php');
            if ($nombre !== 'layout' && $nombre[0] !== '_') {
                $lista[] = $nombre;
            }
        }
        sort($lista);
        return $lista;
    }

    /**
     * Datos de ejemplo para probar/previsualizar cada plantilla. Al crear una
     * plantilla nueva, agregue aquí su caso para verla en el panel.
     */
    private function ejemploCorreo($plantilla, $mensaje = '') {
        $usuario = $this->session->userdata('usuario');
        $ejemplos = array(
            'prueba' => array(
                'asunto' => 'Prueba de correo — Electron 465',
                'diseno' => array('titulo' => 'Correo de prueba', 'preheader' => 'El envío por Amazon SES funciona.'),
                'datos' => array(
                    'mensaje' => $mensaje !== '' ? $mensaje : 'Este es un correo de prueba enviado desde la plataforma.',
                    'usuario' => $usuario,
                    'fecha' => date('d/m/Y h:i a'),
                    'servidor' => 'Amazon SES',
                ),
            ),
            'aviso_cobro' => array(
                'asunto' => 'Pago registrado — Grupo Electrón 465',
                'diseno' => array(
                    'titulo' => 'Pago registrado',
                    'preheader' => 'Registramos un pago a su crédito.',
                    'boton' => array('texto' => 'Consultar mi estado de cuenta', 'url' => 'https://grupoelectron465.com'),
                ),
                'datos' => array(
                    'nombre' => 'María Pérez',
                    'cedula' => 'V-12.345.678',
                    'contrato' => 'N-00001234',
                    'fecha' => date('d/m/Y'),
                    'monto' => 'Bs. 34.800,00',
                    'saldo' => 'USD 240,00',
                ),
            ),
        );
        if (isset($ejemplos[$plantilla])) {
            return $ejemplos[$plantilla];
        }
        return array('asunto' => 'Prueba de plantilla ' . $plantilla, 'diseno' => array('titulo' => $plantilla), 'datos' => array());
    }

    /**
     * Vista previa en el navegador: panel/vistaPreviaCorreo/<plantilla>[/<marca>].
     * El segundo segmento solo evita la caché del iframe — no se usa "?t=":
     * con un solo parámetro GET, CodeIgniter toma su nombre como la URI y da 404.
     */
    function vistaPreviaCorreo($plantilla = 'prueba', $marca = '') {
        if (!$this->puedeAdministrarCorreo()) {
            echo 'Sesión expirada o sin permiso';
            return;
        }
        $this->load->library('correo_ses');
        $ej = $this->ejemploCorreo($plantilla);
        $html = $this->correo_ses->renderizar($plantilla, $ej['datos'], $ej['diseno'], true);
        echo $html !== null ? $html : 'No existe la plantilla "' . htmlspecialchars($plantilla) . '".';
    }

    function enviarCorreoPrueba() {
        if (!$this->puedeAdministrarCorreo()) {
            echo json_encode(array('ok' => false, 'msg' => 'Sesión expirada o sin permiso'));
            return;
        }
        $para = isset($_POST['para']) ? trim($_POST['para']) : '';
        $plantilla = isset($_POST['plantilla']) ? trim($_POST['plantilla']) : 'prueba';
        if (!in_array($plantilla, $this->plantillasCorreo(), true)) {
            $plantilla = 'prueba';
        }
        $mensaje = isset($_POST['mensaje']) ? trim($_POST['mensaje']) : '';
        $ej = $this->ejemploCorreo($plantilla, $mensaje);
        $asunto = isset($_POST['asunto']) && trim($_POST['asunto']) !== '' ? trim($_POST['asunto']) : $ej['asunto'];

        $this->load->library('correo_ses');
        echo json_encode($this->correo_ses->enviarPlantilla($para, $asunto, $plantilla, $ej['datos'], $ej['diseno'], array(
            'origen' => 'prueba_panel:' . $plantilla,
            'debug' => true,
        )));
    }
}
