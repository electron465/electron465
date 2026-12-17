<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

/**
 * Rebotes y quejas de Amazon SES (vía SNS).
 *
 * Flujo: SES → tema SNS → POST a /index.php/ses_eventos/sns → aquí.
 *   - Rebote PERMANENTE o queja: el correo pasa a t_correos_invalidos y
 *     Correo_ses deja de enviarle (hasta que se desbloquee en el panel).
 *   - Rebote TRANSITORIO (buzón lleno, etc.): solo se registra.
 *   - Todo evento queda en t_correos_eventos.
 *
 * Seguridad: solo se acepta un mensaje si la firma de SNS es válida (con el
 * certificado público de AWS) y si su TopicArn está en la lista
 * 'sns_topics' de config/correo_ses.php. Cualquier otro POST se rechaza.
 */
class Correo_eventos {

    const TABLA_EVENTOS = 't_correos_eventos';
    const TABLA_INVALIDOS = 't_correos_invalidos';

    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->database();
        $this->asegurarTablas();
    }

    /**
     * Procesa el cuerpo crudo de un POST de SNS.
     *
     * @return array ['http' => int, 'msg' => string]
     */
    public function recibirSns($cuerpo) {
        $sns = json_decode((string) $cuerpo, true);
        if (!is_array($sns) || empty($sns['Type'])) {
            return array('http' => 400, 'msg' => 'Mensaje SNS inválido.');
        }

        $topics = $this->topicsPermitidos();
        $topic = isset($sns['TopicArn']) ? $sns['TopicArn'] : '';
        if (empty($topics) || !in_array($topic, $topics, true)) {
            error_log('[correo_eventos] TopicArn no permitido: ' . $topic);
            return array('http' => 403, 'msg' => 'Tema SNS no permitido.');
        }
        if (!$this->firmaValida($sns)) {
            error_log('[correo_eventos] Firma SNS inválida (TopicArn ' . $topic . ')');
            return array('http' => 403, 'msg' => 'Firma SNS inválida.');
        }

        if ($sns['Type'] === 'SubscriptionConfirmation') {
            return $this->confirmarSuscripcion($sns);
        }
        if ($sns['Type'] === 'UnsubscribeConfirmation') {
            $this->registrarEvento('SNS', 'Unsubscribe', '', $topic, '');
            return array('http' => 200, 'msg' => 'OK');
        }
        if ($sns['Type'] !== 'Notification') {
            return array('http' => 200, 'msg' => 'Tipo ignorado.');
        }

        $mensaje = json_decode(isset($sns['Message']) ? $sns['Message'] : '', true);
        if (!is_array($mensaje)) {
            return array('http' => 200, 'msg' => 'Notificación sin contenido SES.');
        }
        $n = $this->procesarNotificacionSes($mensaje);
        return array('http' => 200, 'msg' => 'OK (' . $n . ' destinatario(s))');
    }

    /**
     * Procesa el JSON de SES (bounce / complaint / delivery), venga de SNS o
     * de la simulación del panel.
     *
     * @return int destinatarios afectados
     */
    public function procesarNotificacionSes(array $m) {
        $tipo = isset($m['notificationType']) ? $m['notificationType']
            : (isset($m['eventType']) ? $m['eventType'] : '');
        $messageId = isset($m['mail']['messageId']) ? $m['mail']['messageId'] : '';
        $n = 0;

        if ($tipo === 'Bounce' && isset($m['bounce'])) {
            $b = $m['bounce'];
            $subtipo = (isset($b['bounceType']) ? $b['bounceType'] : '')
                . (isset($b['bounceSubType']) ? '/' . $b['bounceSubType'] : '');
            $permanente = isset($b['bounceType']) && $b['bounceType'] === 'Permanent';
            foreach ((array) (isset($b['bouncedRecipients']) ? $b['bouncedRecipients'] : array()) as $r) {
                $email = isset($r['emailAddress']) ? $r['emailAddress'] : '';
                $detalle = isset($r['diagnosticCode']) ? $r['diagnosticCode'] : '';
                $this->registrarEvento('Bounce', $subtipo, $email, $messageId, $detalle);
                if ($permanente) {
                    $this->bloquear($email, 'Rebote permanente (' . $subtipo . ')', $detalle);
                }
                $n++;
            }
        } elseif ($tipo === 'Complaint' && isset($m['complaint'])) {
            $c = $m['complaint'];
            $subtipo = isset($c['complaintFeedbackType']) ? $c['complaintFeedbackType'] : 'abuse';
            foreach ((array) (isset($c['complainedRecipients']) ? $c['complainedRecipients'] : array()) as $r) {
                $email = isset($r['emailAddress']) ? $r['emailAddress'] : '';
                $this->registrarEvento('Complaint', $subtipo, $email, $messageId, '');
                $this->bloquear($email, 'Queja / marcado como spam (' . $subtipo . ')', '');
                $n++;
            }
        } elseif ($tipo === 'Delivery' && isset($m['delivery'])) {
            foreach ((array) (isset($m['delivery']['recipients']) ? $m['delivery']['recipients'] : array()) as $email) {
                $this->registrarEvento('Delivery', '', $email, $messageId, '');
                $n++;
            }
        } else {
            $this->registrarEvento($tipo !== '' ? $tipo : 'Desconocido', '', '', $messageId, '');
        }
        return $n;
    }

    /** @return array correos (en minúscula) que NO deben recibir más envíos. */
    public function filtrarInvalidos(array $correos) {
        if (empty($correos)) {
            return array();
        }
        $esc = array();
        foreach ($correos as $c) {
            $esc[] = $this->CI->db->escape(strtolower(trim($c)));
        }
        $rs = $this->CI->db->query('SELECT email FROM ' . self::TABLA_INVALIDOS
            . ' WHERE activo = 1 AND email IN (' . implode(',', $esc) . ')');
        $bloqueados = array();
        foreach ($rs->result() as $row) {
            $bloqueados[] = $row->email;
        }
        return $bloqueados;
    }

    public function listarInvalidos($limite = 100) {
        $limite = max(1, min(500, (int) $limite));
        return $this->CI->db->query('SELECT email, motivo, detalle, veces, primera_fecha, ultima_fecha FROM '
            . self::TABLA_INVALIDOS . ' WHERE activo = 1 ORDER BY ultima_fecha DESC LIMIT ' . $limite)->result();
    }

    public function listarEventos($limite = 50) {
        $limite = max(1, min(500, (int) $limite));
        return $this->CI->db->query('SELECT oid, fecha, tipo, subtipo, email, message_id, detalle FROM '
            . self::TABLA_EVENTOS . ' ORDER BY oid DESC LIMIT ' . $limite)->result();
    }

    /** Desbloquea un correo (p. ej. el cliente corrigió su buzón). */
    public function desbloquear($email, $usuario) {
        $email = strtolower(trim($email));
        $this->CI->db->query('UPDATE ' . self::TABLA_INVALIDOS . ' SET activo = 0, desbloqueado_por = '
            . $this->CI->db->escape(substr((string) $usuario, 0, 64)) . ', desbloqueado_fecha = '
            . $this->CI->db->escape($this->ahora()) . ' WHERE email = ' . $this->CI->db->escape($email));
        $ok = $this->CI->db->affected_rows() > 0;
        if ($ok) {
            $this->registrarEvento('Desbloqueo', '', $email, '', 'Por ' . $usuario);
        }
        return $ok;
    }

    // ------------------------------------------------------------------

    private function confirmarSuscripcion($sns) {
        $url = isset($sns['SubscribeURL']) ? $sns['SubscribeURL'] : '';
        if (!$this->esUrlAws($url, 'sns')) {
            return array('http' => 400, 'msg' => 'SubscribeURL inválida.');
        }
        $resp = $this->httpGet($url);
        $ok = $resp !== false && strpos($resp, 'ConfirmSubscriptionResult') !== false;
        $this->registrarEvento('SNS', $ok ? 'Suscripción confirmada' : 'Error al confirmar', '',
            isset($sns['TopicArn']) ? $sns['TopicArn'] : '', $ok ? '' : substr((string) $resp, 0, 500));
        return array('http' => $ok ? 200 : 502, 'msg' => $ok ? 'Suscripción confirmada.' : 'No se pudo confirmar.');
    }

    /** Verifica la firma de SNS (SignatureVersion 1 = SHA1, 2 = SHA256). */
    private function firmaValida($sns) {
        $certUrl = isset($sns['SigningCertURL']) ? $sns['SigningCertURL'] : '';
        if (!$this->esUrlAws($certUrl, 'sns') || substr($certUrl, -4) !== '.pem' || empty($sns['Signature'])) {
            return false;
        }
        $version = isset($sns['SignatureVersion']) ? (string) $sns['SignatureVersion'] : '1';
        $algoritmo = $version === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;

        if ($sns['Type'] === 'Notification') {
            $campos = array('Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type');
        } else {
            $campos = array('Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type');
        }
        $texto = '';
        foreach ($campos as $campo) {
            if (isset($sns[$campo])) {
                $texto .= $campo . "\n" . $sns[$campo] . "\n";
            }
        }

        $cert = $this->certificado($certUrl);
        if ($cert === false) {
            return false;
        }
        $clave = openssl_pkey_get_public($cert);
        if (!$clave) {
            return false;
        }
        return openssl_verify($texto, base64_decode($sns['Signature']), $clave, $algoritmo) === 1;
    }

    /** Certificado de firma de SNS, con caché en disco (cambia muy poco). */
    private function certificado($url) {
        $cache = BASEPATH . 'cache/sns_' . md5($url) . '.pem';
        if (is_readable($cache) && filemtime($cache) > time() - 86400) {
            return file_get_contents($cache);
        }
        $pem = $this->httpGet($url);
        if ($pem === false || strpos($pem, 'BEGIN CERTIFICATE') === false) {
            return false;
        }
        @file_put_contents($cache, $pem);
        return $pem;
    }

    /** Solo https y dominios de AWS: sns.<región>.amazonaws.com. */
    private function esUrlAws($url, $servicio) {
        $partes = parse_url((string) $url);
        if (!$partes || !isset($partes['scheme'], $partes['host']) || $partes['scheme'] !== 'https') {
            return false;
        }
        return (bool) preg_match('/^' . $servicio . '\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', strtolower($partes['host']));
    }

    private function httpGet($url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ));
        $resp = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($resp !== false && $http >= 200 && $http < 300) ? $resp : false;
    }

    private function topicsPermitidos() {
        $ruta = APPPATH . 'config/correo_ses.php';
        if (!is_readable($ruta)) {
            return array();
        }
        $config = array();
        include $ruta;
        $t = isset($config['correo_ses']['sns_topics']) ? $config['correo_ses']['sns_topics'] : array();
        return array_values(array_filter(array_map('trim', (array) $t)));
    }

    private function bloquear($email, $motivo, $detalle) {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return;
        }
        $ahora = $this->CI->db->escape($this->ahora());
        $this->CI->db->query('INSERT INTO ' . self::TABLA_INVALIDOS
            . ' (email, motivo, detalle, veces, primera_fecha, ultima_fecha, activo) VALUES ('
            . $this->CI->db->escape($email) . ',' . $this->CI->db->escape(substr($motivo, 0, 255)) . ','
            . $this->CI->db->escape(substr((string) $detalle, 0, 1000)) . ',1,' . $ahora . ',' . $ahora . ',1)'
            . ' ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), detalle = VALUES(detalle), veces = veces + 1,'
            . ' ultima_fecha = VALUES(ultima_fecha), activo = 1');
    }

    private function registrarEvento($tipo, $subtipo, $email, $messageId, $detalle) {
        $this->CI->db->insert(self::TABLA_EVENTOS, array(
            'fecha' => $this->ahora(),
            'tipo' => substr((string) $tipo, 0, 32),
            'subtipo' => substr((string) $subtipo, 0, 64),
            'email' => substr(strtolower(trim((string) $email)), 0, 255),
            'message_id' => substr((string) $messageId, 0, 255),
            'detalle' => substr((string) $detalle, 0, 1000),
        ));
    }

    private function ahora() {
        date_default_timezone_set('America/Caracas');
        return date('Y-m-d H:i:s');
    }

    private function asegurarTablas() {
        $this->CI->db->query('CREATE TABLE IF NOT EXISTS `' . self::TABLA_EVENTOS . '` (
            `oid` INT NOT NULL AUTO_INCREMENT,
            `fecha` DATETIME NOT NULL,
            `tipo` VARCHAR(32) NOT NULL DEFAULT \'\',
            `subtipo` VARCHAR(64) NOT NULL DEFAULT \'\',
            `email` VARCHAR(255) NOT NULL DEFAULT \'\',
            `message_id` VARCHAR(255) NOT NULL DEFAULT \'\',
            `detalle` TEXT NULL,
            PRIMARY KEY (`oid`),
            KEY `idx_email` (`email`),
            KEY `idx_fecha` (`fecha`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
        $this->CI->db->query('CREATE TABLE IF NOT EXISTS `' . self::TABLA_INVALIDOS . '` (
            `email` VARCHAR(255) NOT NULL,
            `motivo` VARCHAR(255) NOT NULL DEFAULT \'\',
            `detalle` TEXT NULL,
            `veces` INT NOT NULL DEFAULT 1,
            `primera_fecha` DATETIME NOT NULL,
            `ultima_fecha` DATETIME NOT NULL,
            `activo` TINYINT(1) NOT NULL DEFAULT 1,
            `desbloqueado_por` VARCHAR(64) NOT NULL DEFAULT \'\',
            `desbloqueado_fecha` DATETIME NULL,
            PRIMARY KEY (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
    }
}
