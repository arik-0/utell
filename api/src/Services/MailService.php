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
        $fileCfg = [];
        $cfgPath = __DIR__ . '/../config/mail-config.php';
        if (is_file($cfgPath)) {
            $loaded = require $cfgPath;
            if (is_array($loaded)) {
                $fileCfg = $loaded;
            }
        }

        $getVal = static function(string $key, string $default = '') use ($fileCfg): string {
            $env = getenv($key);
            if ($env !== false && $env !== '') {
                return (string)$env;
            }
            return isset($fileCfg[$key]) ? (string)$fileCfg[$key] : $default;
        };

        $this->config = [
            'host'      => trim($getVal('SMTP_HOST')),
            'port'      => (int)($getVal('SMTP_PORT', '587') ?: 587),
            'user'      => trim($getVal('SMTP_USER')),
            'pass'      => $getVal('SMTP_PASS'),
            'secure'    => strtolower(trim($getVal('SMTP_SECURE', 'tls'))),
            'from'      => trim($getVal('SMTP_FROM')),
            'from_name' => trim($getVal('SMTP_FROM_NAME', 'U-Tell Comunidad Universitaria')),
            'app_url'   => rtrim(trim($getVal('APP_URL', 'https://utell-zeta.vercel.app')), '/'),
        ];

        if ($this->config['from'] === '' && $this->config['user'] !== '') {
            $this->config['from'] = $this->config['user'];
        }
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

    /**
     * Envía el correo de confirmación de cuenta usando SMTP TLS/SSL o retorna modo demo seguro.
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

        if (!$this->estaConfiguradoSmtp()) {
            return [
                'enviado'      => false,
                'modo'         => 'demo',
                'destinatario' => $emailDestino,
                'verifyUrl'    => $verifyUrl,
                'error'        => null,
            ];
        }

        $asunto = 'Confirmá tu cuenta en U-Tell';
        $html   = $this->construirHtmlConfirmacion($nombre, $codigo, $verifyUrl, $tipoPerfil);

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
            error_log('MailService SMTP fallback: ' . $e->getMessage());
            return [
                'enviado'      => false,
                'modo'         => 'demo',
                'destinatario' => $emailDestino,
                'verifyUrl'    => $verifyUrl,
                'error'        => $e->getMessage(),
            ];
        }
    }

    private function enviarPorSmtp(string $to, string $subject, string $htmlBody): void {
        $host   = $this->config['host'];
        $port   = $this->config['port'];
        $secure = $this->config['secure'];
        $remote = ($secure === 'ssl' || $port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";

        $socket = @stream_socket_client($remote, $errno, $errstr, 8, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            throw new RuntimeException("No se pudo conectar al servidor SMTP ({$errno}: {$errstr}).");
        }

        stream_set_timeout($socket, 8);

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
            $ehloHost = $_SERVER['SERVER_NAME'] ?? 'localhost';
            $cmd($socket, "EHLO {$ehloHost}", [250]);

            if ($secure === 'tls' && $port !== 465) {
                $cmd($socket, 'STARTTLS', [220]);
                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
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
            $toClean   = str_replace(["\r", "\n"], '', $to);
            $subjEnc   = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $fromEnc   = '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>';

            $cmd($socket, "MAIL FROM:<{$fromEmail}>", [250]);
            $cmd($socket, "RCPT TO:<{$toClean}>", [250, 251]);
            $cmd($socket, 'DATA', [354]);

            $headers = [
                "Date: " . date('r'),
                "From: {$fromEnc}",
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
