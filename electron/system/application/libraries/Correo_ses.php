<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Envío de correos por Amazon SES (SMTP) — funcionalidad independiente, no
 * reemplaza (todavía) los envíos existentes por Gmail/mail().
 *
 * Uso desde cualquier controlador o modelo:
 *
 *   $this->load->library('correo_ses');
 *   $res = $this->correo_ses->enviar(
 *       'cliente@correo.com',               // string o array de destinatarios
 *       'Asunto',
 *       '<p>Cuerpo en HTML</p>',
 *       array(                              // opcional
 *           'texto'      => 'Versión texto plano',
 *           'cc'         => array('a@x.com'),
 *           'bcc'        => array('b@x.com'),
 *           'adjuntos'   => array('/ruta/archivo.pdf' => 'Estado de cuenta.pdf'),
 *           'responder_a'=> 'cobranza@su-dominio.com',
 *           'origen'     => 'estado_cuenta', // etiqueta para el historial
 *       )
 *   );
 *   if (!$res['ok']) { ... $res['msg'] ... }
 *
 * Con el diseño corporativo (recomendado) — views/correos/<plantilla>.php:
 *
 *   $res = $this->correo_ses->enviarPlantilla('cliente@correo.com', 'Pago registrado',
 *       'aviso_cobro', array('nombre' => 'Ana', 'cedula' => 'V-1', ...),
 *       array('titulo' => 'Pago registrado', 'boton' => array('texto' => 'Ver', 'url' => 'https://...'))
 *   );
 *
 * La configuración (servidor, usuario, clave, remitente) vive en
 * config/correo_ses.php — ese archivo tiene la clave y NO está en git; la
 * plantilla es config/correo_ses.example.php. Cada envío queda registrado en
 * t_correos_enviados (sin el cuerpo del correo).
 */
class Correo_ses {

    const TABLA_LOG = 't_correos_enviados';
    const CID_LOGO = 'logo_electron465';

    private $CI;
    private $cfg = null;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->database();
    }

    /**
     * @return array ['ok'=>bool,'msg'=>string,'detalle'=>string(log SMTP),'ms'=>int]
     */
    public function enviar($para, $asunto, $html, $opciones = array()) {
        $inicio = microtime(true);
        $destinos = $this->normalizarLista($para);
        $origen = isset($opciones['origen']) ? (string) $opciones['origen'] : '';

        $cc = $this->normalizarLista(isset($opciones['cc']) ? $opciones['cc'] : array());
        $bcc = $this->normalizarLista(isset($opciones['bcc']) ? $opciones['bcc'] : array());

        // Correos bloqueados por rebote permanente o queja (Correo_eventos):
        // no se les vuelve a enviar — reenviarles daña la reputación de la
        // cuenta de SES y puede hacer que AWS la suspenda.
        $bloqueados = $this->correosBloqueados(array_merge($destinos, $cc, $bcc));
        if (!empty($bloqueados)) {
            $destinos = $this->quitarBloqueados($destinos, $bloqueados);
            $cc = $this->quitarBloqueados($cc, $bloqueados);
            $bcc = $this->quitarBloqueados($bcc, $bloqueados);
        }

        $error = $this->validarConfig();
        if ($error === '' && empty($destinos)) {
            $error = !empty($bloqueados)
                ? 'No se envió: destinatario bloqueado por rebote o queja (' . implode(', ', $bloqueados) . ').'
                : 'No se indicó ningún destinatario válido.';
        }
        if ($error !== '') {
            $this->registrar(!empty($destinos) ? $destinos : $bloqueados, $asunto, $origen, false, $error, $inicio);
            return array('ok' => false, 'msg' => $error, 'detalle' => '', 'ms' => 0);
        }

        $cfg = $this->config();
        $mail = $this->crearMailer($cfg, !empty($opciones['debug']));

        $nivelBuffer = ob_get_level();
        try {
            $mail->SetFrom($cfg['remitente_email'], $cfg['remitente_nombre']);
            $responder = !empty($opciones['responder_a']) ? $opciones['responder_a'] : $cfg['responder_a'];
            if ($responder !== '') {
                $mail->AddReplyTo($responder);
            }
            foreach ($destinos as $d) {
                $mail->AddAddress($d);
            }
            foreach ($cc as $d) {
                $mail->AddCC($d);
            }
            foreach ($bcc as $d) {
                $mail->AddBCC($d);
            }
            if (!empty($opciones['adjuntos']) && is_array($opciones['adjuntos'])) {
                foreach ($opciones['adjuntos'] as $ruta => $nombre) {
                    if (is_int($ruta)) {
                        $ruta = $nombre;
                        $nombre = basename($nombre);
                    }
                    $mail->AddAttachment($ruta, $nombre);
                }
            }

            if (!empty($opciones['embebidas']) && is_array($opciones['embebidas'])) {
                foreach ($opciones['embebidas'] as $cid => $ruta) {
                    $mail->AddEmbeddedImage($ruta, $cid, basename($ruta), 'base64', $this->tipoImagen($ruta));
                }
            }

            // No se usa MsgHTML(): en esta versión de PHPMailer trata
            // cualquier src que no sea http(s) — incluido "cid:..." — como
            // ruta de archivo y falla al intentar adjuntarlo.
            $mail->Subject = $asunto;
            $mail->IsHTML(true);
            $mail->Body = $html;
            $mail->AltBody = !empty($opciones['texto']) ? $opciones['texto'] : $this->textoPlano($html);

            ob_start();
            $ok = $mail->Send();
            $detalle = $this->limpiarLog(ob_get_clean(), $cfg);
            $msg = $ok ? 'Correo enviado.' : ('No se pudo enviar: ' . $mail->ErrorInfo);
            if ($ok && !empty($bloqueados)) {
                $msg .= ' Se omitieron destinatarios bloqueados: ' . implode(', ', $bloqueados) . '.';
            }
        } catch (Exception $e) {
            $detalle = $this->limpiarLog(ob_get_level() > $nivelBuffer ? ob_get_clean() : '', $cfg);
            $ok = false;
            $msg = 'No se pudo enviar: ' . $e->getMessage();
        }
        $this->cerrar($mail);

        $ms = $this->registrar($destinos, $asunto, $origen, $ok, $ok ? '' : $msg, $inicio);
        return array('ok' => $ok, 'msg' => $msg, 'detalle' => $detalle, 'ms' => $ms);
    }

    /**
     * Envía un correo con el diseño corporativo (views/correos/layout.php)
     * y el contenido de views/correos/<plantilla>.php.
     *
     * @param array $datos   Variables para la plantilla.
     * @param array $diseno  'titulo', 'preheader', 'boton' => ['texto','url'].
     * @param array $opciones Igual que enviar() (cc, bcc, adjuntos, origen...).
     */
    public function enviarPlantilla($para, $asunto, $plantilla, $datos = array(), $diseno = array(), $opciones = array()) {
        $html = $this->renderizar($plantilla, $datos, $diseno, false);
        if ($html === null) {
            return array('ok' => false, 'msg' => 'No existe la plantilla de correo "' . $plantilla . '".', 'detalle' => '', 'ms' => 0);
        }
        if (!isset($opciones['embebidas'])) {
            $opciones['embebidas'] = array();
        }
        $opciones['embebidas'][self::CID_LOGO] = $this->rutaLogo();
        if (!isset($opciones['origen'])) {
            $opciones['origen'] = $plantilla;
        }
        return $this->enviar($para, $asunto, $html, $opciones);
    }

    /**
     * HTML final de una plantilla. $vistaPrevia = true usa la URL http del
     * logo (para verlo en el navegador); en el correo real va embebido (cid).
     *
     * @return string|null null si la plantilla no existe.
     */
    public function renderizar($plantilla, $datos = array(), $diseno = array(), $vistaPrevia = true) {
        $plantilla = preg_replace('/[^a-z0-9_]/i', '', (string) $plantilla);
        if ($plantilla === '' || !is_file(APPPATH . 'views/correos/' . $plantilla . '.php')) {
            return null;
        }
        $contenido = $this->CI->load->view('correos/' . $plantilla, $datos, true);
        return $this->CI->load->view('correos/layout', array(
            'contenido' => $contenido,
            'titulo' => isset($diseno['titulo']) ? $diseno['titulo'] : '',
            'preheader' => isset($diseno['preheader']) ? $diseno['preheader'] : '',
            'boton' => isset($diseno['boton']) ? $diseno['boton'] : null,
            'logo_src' => $vistaPrevia ? (__IMG__ . 'correo/logo_correo.jpg') : ('cid:' . self::CID_LOGO),
        ), true);
    }

    /**
     * Solo conecta y se autentica contra el servidor SMTP, sin enviar nada.
     *
     * @return array ['ok'=>bool,'msg'=>string,'detalle'=>string,'ms'=>int]
     */
    public function probarConexion() {
        $inicio = microtime(true);
        $error = $this->validarConfig(false);
        if ($error !== '') {
            return array('ok' => false, 'msg' => $error, 'detalle' => '', 'ms' => 0);
        }
        $cfg = $this->config();
        $mail = $this->crearMailer($cfg, true);
        $nivelBuffer = ob_get_level();
        try {
            ob_start();
            $ok = $mail->SmtpConnect();
            $detalle = $this->limpiarLog(ob_get_clean(), $cfg);
            $msg = $ok ? 'Conexión y autenticación correctas.' : ('Falló la conexión: ' . $mail->ErrorInfo);
        } catch (Exception $e) {
            $detalle = $this->limpiarLog(ob_get_level() > $nivelBuffer ? ob_get_clean() : '', $cfg);
            $ok = false;
            $msg = 'Falló la conexión: ' . $e->getMessage();
        }
        $this->cerrar($mail);
        return array('ok' => $ok, 'msg' => $msg, 'detalle' => $detalle, 'ms' => (int) round((microtime(true) - $inicio) * 1000));
    }

    /** Configuración visible (sin la clave) — para mostrarla en pantalla. */
    public function resumenConfig() {
        $cfg = $this->config();
        if ($cfg === null) {
            return array('existe' => false);
        }
        return array(
            'existe' => true,
            'host' => $cfg['host'],
            'puerto' => $cfg['puerto'],
            'seguridad' => $cfg['seguridad'],
            'usuario' => $cfg['usuario'],
            'clave_cargada' => $cfg['clave'] !== '',
            'remitente_email' => $cfg['remitente_email'],
            'remitente_nombre' => $cfg['remitente_nombre'],
            'responder_a' => $cfg['responder_a'],
            'error' => $this->validarConfig(),
        );
    }

    public function historial($limite = 50) {
        $this->asegurarTabla();
        $limite = max(1, min(500, (int) $limite));
        return $this->CI->db->query(
            'SELECT oid, fecha, usuario, para, asunto, origen, ok, error, ms FROM ' . self::TABLA_LOG
            . ' ORDER BY oid DESC LIMIT ' . $limite
        )->result();
    }

    // ------------------------------------------------------------------

    private function config() {
        if ($this->cfg !== null) {
            return $this->cfg;
        }
        $ruta = APPPATH . 'config/correo_ses.php';
        if (!is_readable($ruta)) {
            return null;
        }
        $config = array();
        include $ruta;
        $c = isset($config['correo_ses']) ? $config['correo_ses'] : array();
        $this->cfg = array(
            'host' => trim(isset($c['host']) ? $c['host'] : ''),
            'puerto' => (int) (isset($c['puerto']) ? $c['puerto'] : 587),
            'seguridad' => strtolower(trim(isset($c['seguridad']) ? $c['seguridad'] : 'tls')),
            'usuario' => trim(isset($c['usuario']) ? $c['usuario'] : ''),
            'clave' => isset($c['clave']) ? (string) $c['clave'] : '',
            'remitente_email' => trim(isset($c['remitente_email']) ? $c['remitente_email'] : ''),
            'remitente_nombre' => trim(isset($c['remitente_nombre']) ? $c['remitente_nombre'] : ''),
            'responder_a' => trim(isset($c['responder_a']) ? $c['responder_a'] : ''),
            'timeout' => (int) (isset($c['timeout']) ? $c['timeout'] : 20),
        );
        return $this->cfg;
    }

    /** '' si la configuración sirve; si no, el motivo. */
    private function validarConfig($exigirRemitente = true) {
        $cfg = $this->config();
        if ($cfg === null) {
            return 'Falta el archivo config/correo_ses.php (copie correo_ses.example.php y complételo).';
        }
        if ($cfg['host'] === '' || $cfg['usuario'] === '' || $cfg['clave'] === '') {
            return 'Configuración incompleta en config/correo_ses.php: host, usuario y clave son obligatorios.';
        }
        if ($exigirRemitente) {
            $rem = $cfg['remitente_email'];
            if (!filter_var($rem, FILTER_VALIDATE_EMAIL) || stripos($rem, 'su-dominio') !== false) {
                return 'Configure en config/correo_ses.php un remitente (remitente_email) del dominio verificado en SES.';
            }
        }
        return '';
    }

    private function crearMailer($cfg, $debug) {
        require_once APPPATH . 'libraries/PHPMail/class.phpmailer.php';
        // PHPMailer 5.2.4 solo carga class.smtp.php dentro de Send(); para
        // SmtpConnect() directo (probarConexion) hay que cargarla aquí.
        require_once APPPATH . 'libraries/PHPMail/class.smtp.php';
        $mail = new PHPMailer(true);
        $mail->IsSMTP();
        $mail->Host = $cfg['host'];
        $mail->Port = $cfg['puerto'];
        if (in_array($cfg['seguridad'], array('tls', 'ssl'), true)) {
            $mail->SMTPSecure = $cfg['seguridad'];
        }
        $mail->SMTPAuth = true;
        $mail->Username = $cfg['usuario'];
        $mail->Password = $cfg['clave'];
        $mail->Timeout = $cfg['timeout'];
        $mail->CharSet = 'UTF-8';
        $mail->SMTPDebug = $debug ? 2 : 0;
        return $mail;
    }

    /** Quita del log SMTP cualquier rastro del usuario/clave (texto o base64). */
    private function limpiarLog($log, $cfg) {
        $log = (string) $log;
        foreach (array($cfg['clave'], base64_encode($cfg['clave']), base64_encode("\0" . $cfg['usuario'] . "\0" . $cfg['clave'])) as $secreto) {
            if ($secreto !== '') {
                $log = str_replace($secreto, '********', $log);
            }
        }
        return trim(strip_tags(str_replace(array('<br />', '<br>'), "\n", $log)));
    }

    /**
     * Cierra la conexión SMTP sin dejar salida: con SMTPDebug activo,
     * PHPMailer imprime el "221 Bye" del servidor y eso rompería la
     * respuesta JSON del panel.
     */
    private function cerrar($mail) {
        ob_start();
        $mail->SmtpClose();
        ob_end_clean();
    }

    private function rutaLogo() {
        return BASEPATH . 'img/correo/logo_correo.jpg';
    }

    private function tipoImagen($ruta) {
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $tipos = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif');
        return isset($tipos[$ext]) ? $tipos[$ext] : 'application/octet-stream';
    }

    /** Versión texto plano del HTML (para clientes que no muestran HTML). */
    private function textoPlano($html) {
        $txt = preg_replace('/<(head|title|style|script)[^>]*>.*?<\/\1>/si', '', $html);
        $txt = preg_replace('/<br\s*\/?>|<\/(p|tr|div|h[1-6])>/i', "\n", $txt);
        $txt = html_entity_decode(strip_tags($txt), ENT_QUOTES, 'UTF-8');
        $txt = preg_replace("/[ \t]+/", ' ', $txt);
        $txt = preg_replace("/\n\s*\n+/", "\n\n", $txt);
        return trim($txt);
    }

    private function correosBloqueados(array $correos) {
        if (empty($correos)) {
            return array();
        }
        $this->CI->load->library('correo_eventos');
        return $this->CI->correo_eventos->filtrarInvalidos($correos);
    }

    private function quitarBloqueados(array $lista, array $bloqueados) {
        $salida = array();
        foreach ($lista as $c) {
            if (!in_array(strtolower($c), $bloqueados, true)) {
                $salida[] = $c;
            }
        }
        return $salida;
    }

    private function normalizarLista($valor) {
        if (!is_array($valor)) {
            $valor = preg_split('/[;,]/', (string) $valor);
        }
        $lista = array();
        foreach ($valor as $v) {
            $v = trim((string) $v);
            if ($v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $lista[] = $v;
            }
        }
        return array_values(array_unique($lista));
    }

    private function asegurarTabla() {
        $this->CI->db->query('CREATE TABLE IF NOT EXISTS `' . self::TABLA_LOG . '` (
            `oid` INT NOT NULL AUTO_INCREMENT,
            `fecha` DATETIME NOT NULL,
            `usuario` VARCHAR(64) NOT NULL DEFAULT \'\',
            `para` VARCHAR(500) NOT NULL DEFAULT \'\',
            `asunto` VARCHAR(255) NOT NULL DEFAULT \'\',
            `origen` VARCHAR(64) NOT NULL DEFAULT \'\',
            `ok` TINYINT(1) NOT NULL DEFAULT 0,
            `error` TEXT NULL,
            `ms` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`oid`),
            KEY `idx_fecha` (`fecha`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
    }

    /** @return int milisegundos que tomó el envío */
    private function registrar($destinos, $asunto, $origen, $ok, $error, $inicio) {
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $this->asegurarTabla();
        $usuario = '';
        if (isset($this->CI->session)) {
            $usuario = (string) $this->CI->session->userdata('usuario');
        }
        date_default_timezone_set('America/Caracas');
        $this->CI->db->insert(self::TABLA_LOG, array(
            'fecha' => date('Y-m-d H:i:s'),
            'usuario' => substr($usuario, 0, 64),
            'para' => substr(implode(', ', $destinos), 0, 500),
            'asunto' => substr((string) $asunto, 0, 255),
            'origen' => substr($origen, 0, 64),
            'ok' => $ok ? 1 : 0,
            'error' => $error,
            'ms' => $ms,
        ));
        return $ms;
    }
}
