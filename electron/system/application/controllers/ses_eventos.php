<?php
/**
 * Endpoint PÚBLICO (sin sesión) que recibe de Amazon SNS los rebotes y
 * quejas de los correos enviados por SES:
 *
 *   https://<dominio>/index.php/ses_eventos/sns
 *
 * No requiere login porque lo llama AWS; la seguridad está en
 * Correo_eventos::recibirSns() (firma de SNS + TopicArn permitido).
 */
class ses_eventos extends Controller {

    public function __construct() {
        parent::__construct();
    }

    function index() {
        $this->sns();
    }

    function sns() {
        if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') !== 'POST') {
            $this->responder(405, 'Use POST.');
            return;
        }
        $this->load->library('correo_eventos');
        $res = $this->correo_eventos->recibirSns(file_get_contents('php://input'));
        $this->responder($res['http'], $res['msg']);
    }

    private function responder($http, $msg) {
        $textos = array(200 => 'OK', 400 => 'Bad Request', 403 => 'Forbidden', 405 => 'Method Not Allowed', 502 => 'Bad Gateway');
        header('HTTP/1.1 ' . (int) $http . ' ' . (isset($textos[$http]) ? $textos[$http] : ''));
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
    }
}
