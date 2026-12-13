<?php
/**
 * Servicio de correo electrónico transaccional (Patrón Singleton).
 * Implementa cliente SMTP nativo sobre sockets TLS/SSL sin dependencias externas,
 * con respaldo seguro en modo demostración cuando no hay credenciales SMTP configuradas.
 */
class MailService {
    private static ?MailService $instance = null;
    private array $config = [];

    private function __construct() {
        $dotEnvCfg = $this->cargarDotEnv(__DIR__ . '/../../.env');
        $mailCfg   = $this->cargarArchivoConfig(__DIR__ . '/../config/mail-config.php');
        $dbCfg     = $this->cargarArchivoConfig(__DIR__ . '/../config/db-config.php');

        $getVal = static function(string $key, string $default = '') use ($dotEnvCfg, $mailCfg, $dbCfg): string {
            $env = getenv($key);
            if ($env !== false && $env !== '') {
                return (string)$env;
            }
            if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
                return (string)$_ENV[$key];
            }
            if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
                return (string)$_SERVER[$key];
            }
            if (isset($dotEnvCfg[$key]) && $dotEnvCfg[$key] !== '') {
                return (string)$dotEnvCfg[$key];
            }
            if (isset($mailCfg[$key]) && $mailCfg[$key] !== '') {
                return (string)$mailCfg[$key];
            }
            if ((strpos($key, 'SMTP_') === 0 || $key === 'APP_URL') && isset($dbCfg[$key]) && $dbCfg[$key] !== '') {
                return (string)$dbCfg[$key];
            }
            return $default;
        };

        $host   = trim($getVal('SMTP_HOST'));
        $user   = trim($getVal('SMTP_USER'));
        $pass   = (string)$getVal('SMTP_PASS');
        if ($host !== '' && stripos($host, 'gmail.com') !== false) {
            $pass = preg_replace('/\s+/', '', $pass);
        }

        $from = trim($getVal('SMTP_FROM'));
        if ($from === '' && $user !== '' && filter_var($user, FILTER_VALIDATE_EMAIL)) {
            $from = $user;
        }
        if ($from === '') {
            $serverHost = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
            if (preg_match('/^([a-z0-9\-]+)\.alwaysdata\.net$/i', $serverHost, $m)) {
                $from = strtolower($m[1]) . '@alwaysdata.net';
            } else {
                $from = 'utell@alwaysdata.net';
            }
        }

        $appUrl = trim($getVal('APP_URL'));
        if ($appUrl === '') {
            $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
            if ($origin !== '' && preg_match('#^https?://[a-z0-9.\-:]+$#i', $origin)) {
                $appUrl = $origin;
            } else {
                $appUrl = 'https://utell-zeta.vercel.app';
            }
        }

        $this->config = [
            'host'      => $host,
            'port'      => (int)($getVal('SMTP_PORT', '587') ?: 587),
            'user'      => $user,
            'pass'      => $pass,
            'secure'    => strtolower(trim($getVal('SMTP_SECURE', 'tls'))),
            'from'      => $from,
            'from_name' => trim($getVal('SMTP_FROM_NAME', 'U-Tell Comunidad Universitaria')),
            'app_url'   => rtrim($appUrl, '/'),
        ];
    }

    private function cargarDotEnv(string $path): array {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $vars = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1));
            $len = strlen($v);
            if ($len >= 2 && (($v[0] === '"' && $v[$len - 1] === '"') || ($v[0] === "'" && $v[$len - 1] === "'"))) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '') {
                $vars[$k] = $v;
            }
        }
        return $vars;
    }

    private function cargarArchivoConfig(string $path): array {
        if (!is_file($path)) {
            return [];
        }
        $loaded = require $path;
        return is_array($loaded) ? $loaded : [];
    }

    private function __clone() {}

    public static function getInstance(): MailService {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function estaConfiguradoSmtp(): bool {
        return $this->config['host'] !== ''
            && $this->config['user'] !== ''
            && $this->config['pass'] !== '';
    }

    /**
     * Genera el cuerpo HTML UTF-8 del correo de confirmación con código OTP y botón de verificación.
     */
    public function construirHtmlConfirmacion(
        string $nombre,
        string $codigo,
        string $verifyUrl,
        string $tipoPerfil = 'Estudiante'
    ): string {
        $nombreSafe = htmlspecialchars(trim($nombre) ?: 'Usuario', ENT_QUOTES, 'UTF-8');
        $codigoSafe = htmlspecialchars(trim($codigo), ENT_QUOTES, 'UTF-8');
        $urlSafe    = htmlspecialchars(trim($verifyUrl), ENT_QUOTES, 'UTF-8');
        $perfilSafe = htmlspecialchars(trim($tipoPerfil) ?: 'Estudiante', ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <title>Confirmación de cuenta - U-Tell</title>
</head>
<body style="margin:0;padding:0;background:#F8FAFC;font-family:Arial,Helvetica,sans-serif;color:#1E293B;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:28px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#FFFFFF;border-radius:16px;border:1px solid #E2E8F0;overflow:hidden;">
          <tr>
            <td style="background:#E55A2B;padding:24px 28px;color:#FFFFFF;">
              <h1 style="margin:0;font-size:22px;letter-spacing:-0.3px;">U-Tell</h1>
              <p style="margin:4px 0 0;font-size:13px;opacity:0.92;">Comunidad Universitaria — Confirmación de Cuenta</p>
            </td>
          </tr>
          <tr>
            <td style="padding:28px;">
              <p style="margin:0 0 12px;font-size:15px;">Hola <strong>{$nombreSafe}</strong>,</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#475569;">
                Recibimos tu solicitud de registro en <strong>U-Tell</strong> con perfil <strong>{$perfilSafe}</strong>.
                Para activar tu cuenta e iniciar sesión, ingresá el siguiente código de verificación de 6 dígitos o hacé clic en el botón:
              </p>
              <div style="margin:20px 0;padding:18px;background:#FFF7ED;border:1px dashed #FB923C;border-radius:12px;text-align:center;">
                <span style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#9A3412;font-weight:bold;margin-bottom:6px;">
                  Código de Confirmación
                </span>
                <span style="font-size:30px;font-weight:bold;letter-spacing:6px;color:#C2410C;font-family:monospace;">
                  {$codigoSafe}
                </span>
              </div>
              <div style="text-align:center;margin:24px 0;">
                <a href="{$urlSafe}" style="display:inline-block;background:#E55A2B;color:#FFFFFF;text-decoration:none;font-weight:bold;font-size:14px;padding:12px 26px;border-radius:10px;">
                  Confirmar mi cuenta en U-Tell
                </a>
              </div>
              <p style="margin:0;font-size:12px;line-height:1.5;color:#64748B;">
                Este código tiene una vigencia de 24 horas. Si el botón no funciona, copiá y pegá este enlace en tu navegador:<br />
                <a href="{$urlSafe}" style="color:#E55A2B;word-break:break-all;">{$urlSafe}</a>
              </p>
            </td>
          </tr>
          <tr>
            <td style="padding:16px 28px;background:#F1F5F9;font-size:11px;color:#64748B;text-align:center;">
              U-Tell • Plataforma Universitaria Colaborativa (UAI Rosario)
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    public function puedeUsarMailNativo(): bool {
        if (PHP_SAPI === 'cli' || !function_exists('mail')) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            return trim((string)ini_get('sendmail_path')) !== '';
        }
        return true;
    }

    /**
     * Envía el correo de confirmación usando SMTP TLS/SSL o mail() nativo del servidor.
     */
    public function enviarConfirmacionRegistro(
        string $emailDestino,
        string $nombre,
        string $codigo,
        string $tokenJwt,
        string $tipoPerfil = 'Estudiante'
    ): array {
        $verifyUrl = $this->config['app_url']
            . '/?verificar=' . urlencode($tokenJwt)
            . '&email=' . urlencode($emailDestino);

        $asunto    = 'Confirmá tu cuenta en U-Tell';
        $html      = $this->construirHtmlConfirmacion($nombre, $codigo, $verifyUrl, $tipoPerfil);
        $smtpError = null;

        if ($this->estaConfiguradoSmtp()) {
            try {
                $this->enviarPorSmtp($emailDestino, $asunto, $html);
                return [
                    'enviado'      => true,
                    'modo'         => 'smtp',
                    'destinatario' => $emailDestino,
                    'verifyUrl'    => $verifyUrl,
                    'error'        => null,
                ];
            } catch (Exception $e) {
                $smtpError = $e->getMessage();
                error_log('MailService SMTP error: ' . $smtpError);
            }
        }

        if ($this->puedeUsarMailNativo() && $this->enviarPorMailNativo($emailDestino, $asunto, $html)) {
            return [
                'enviado'      => true,
                'modo'         => 'mail_nativo',
                'destinatario' => $emailDestino,
                'verifyUrl'    => $verifyUrl,
                'error'        => null,
            ];
        }

        return [
            'enviado'      => false,
            'modo'         => 'demo',
            'destinatario' => $emailDestino,
            'verifyUrl'    => $verifyUrl,
            'error'        => $smtpError ?? 'SMTP no configurado',
        ];
    }

    private function enviarPorMailNativo(string $to, string $subject, string $htmlBody): bool {
        $fromEmail = filter_var($this->config['from'], FILTER_VALIDATE_EMAIL)
            ? $this->config['from']
            : 'utell@alwaysdata.net';
        $fromName  = str_replace(["\r", "\n"], '', $this->config['from_name']);
        $toClean   = str_replace(["\r", "\n"], '', trim($to));
        $subjEnc   = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $fromEnc   = '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>';
        $hostMsgId = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['SERVER_NAME'] ?? '') ?: 'utell.alwaysdata.net';
        $msgId     = '<' . bin2hex(random_bytes(8)) . '@' . $hostMsgId . '>';

        $headers = [
            "Date: " . date('r'),
            "Message-ID: {$msgId}",
            "From: {$fromEnc}",
            "Reply-To: <{$fromEmail}>",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];
        $headersStr = implode("\r\n", $headers);
        $body       = chunk_split(base64_encode($htmlBody));

        $ok = @mail($toClean, $subjEnc, $body, $headersStr, '-f ' . $fromEmail);
        if (!$ok) {
            $ok = @mail($toClean, $subjEnc, $body, $headersStr);
        }
        return (bool)$ok;
    }

    private function enviarPorSmtp(string $to, string $subject, string $htmlBody): void {
        $host   = $this->config['host'];
        $port   = $this->config['port'];
        $secure = $this->config['secure'];
        $remote = ($secure === 'ssl' || $port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";

        $sinCaLocal = DIRECTORY_SEPARATOR === '\\'
            && trim((string)ini_get('openssl.cafile')) === ''
            && trim((string)ini_get('openssl.capath')) === '';

        $sslOptions = [
            'peer_name'        => $host,
            'SNI_enabled'      => true,
            'verify_peer'      => !$sinCaLocal,
            'verify_peer_name' => !$sinCaLocal,
        ];
        $context = stream_context_create(['ssl' => $sslOptions]);

        $socket = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new RuntimeException("No se pudo conectar al servidor SMTP ({$errno}: {$errstr}).");
        }

        stream_set_timeout($socket, 10);

        $readResp = static function($sock): string {
            $resp = '';
            while (($line = fgets($sock, 515)) !== false) {
                $resp .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $resp;
        };

        $expect = static function($sock, array $codes) use ($readResp): string {
            $resp = $readResp($sock);
            $code = (int)substr($resp, 0, 3);
            if (!in_array($code, $codes, true)) {
                throw new RuntimeException("Error SMTP inesperado: " . trim($resp));
            }
            return $resp;
        };

        $cmd = static function($sock, string $line, array $codes) use ($expect): string {
            fwrite($sock, $line . "\r\n");
            return $expect($sock, $codes);
        };

        try {
            $expect($socket, [220]);
            $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: 'utell.alwaysdata.net';
            $cmd($socket, "EHLO {$ehloHost}", [250]);

            if ($secure === 'tls' && $port !== 465) {
                $cmd($socket, 'STARTTLS', [220]);
                $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
                if (!$cryptoOk) {
                    throw new RuntimeException('No se pudo negociar STARTTLS con el servidor SMTP.');
                }
                $cmd($socket, "EHLO {$ehloHost}", [250]);
            }

            $cmd($socket, 'AUTH LOGIN', [334]);
            $cmd($socket, base64_encode($this->config['user']), [334]);
            $cmd($socket, base64_encode($this->config['pass']), [235]);

            $fromEmail = $this->config['from'];
            $fromName  = str_replace(["\r", "\n"], '', $this->config['from_name']);
            $toClean   = str_replace(["\r", "\n"], '', trim($to));
            $subjEnc   = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $fromEnc   = '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>';
            $msgId     = '<' . bin2hex(random_bytes(8)) . '@' . $ehloHost . '>';

            $cmd($socket, "MAIL FROM:<{$fromEmail}>", [250]);
            $cmd($socket, "RCPT TO:<{$toClean}>", [250, 251]);
            $cmd($socket, 'DATA', [354]);

            $headers = [
                "Date: " . date('r'),
                "Message-ID: {$msgId}",
                "From: {$fromEnc}",
                "Reply-To: <{$fromEmail}>",
                "To: <{$toClean}>",
                "Subject: {$subjEnc}",
                "MIME-Version: 1.0",
                "Content-Type: text/html; charset=UTF-8",
                "Content-Transfer-Encoding: base64",
            ];
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody));
            // Dot-stuffing por RFC 5321
            $payload = preg_replace('/^\./m', '..', $payload);
            fwrite($socket, $payload . "\r\n.\r\n");
            $expect($socket, [250]);
            $cmd($socket, 'QUIT', [221]);
        } finally {
            @fclose($socket);
        }
    }
}
