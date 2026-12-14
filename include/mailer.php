<?php

function env_load(string $path): void {
    static $loaded = false;
    if ($loaded || !is_file($path)) return;
    $loaded = true;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ((str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
        }
    }
}

function mail_settings(): ?array {
    env_load(__DIR__ . '/../.env');
    $file = __DIR__ . '/../config/mail.php';
    return is_file($file) ? require $file : null;
}

/**
 * Send an email over SMTP. Supports implicit TLS (465) and STARTTLS (25/587).
 * Returns true only when the server accepted the message.
 */
function send_mail(array $cfg, string $to, string $subject, string $body): bool {
    $host = (string)($cfg['host'] ?? '');
    $port = (int)($cfg['port'] ?? 465);
    $user = (string)($cfg['username'] ?? '');
    $pass = (string)($cfg['password'] ?? '');
    $from = (string)($cfg['from'] ?? $user);
    $fromName = (string)($cfg['from_name'] ?? 'Pastil sa Daet');

    if ($host === '' || $user === '' || $pass === '') {
        error_log('Mail error: SMTP settings are incomplete (host/username/password missing).');
        return false;
    }

    $timeout = 15;
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout);
    if (!$socket) {
        error_log("Mail error: connect failed ($errno) $errstr");
        return false;
    }
    stream_set_timeout($socket, $timeout);

    try {
        $smtp = new SmtpSession($socket, $host, $user, $pass, $port !== 465);

        $message = "Date: " . date(DATE_RFC2822) . "\r\n"
                 . "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <$from>\r\n"
                 . "To: <$to>\r\n"
                 . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n"
                 . "Content-Transfer-Encoding: base64\r\n\r\n"
                 . chunk_split(base64_encode($body));

        $smtp->mailFrom($from);
        $smtp->rcptTo($to);
        $smtp->data($message);
        $smtp->quit();
        return true;
    } catch (Throwable $e) {
        error_log('Mail error: ' . $e->getMessage());
        return false;
    } finally {
        fclose($socket);
    }
}

class SmtpSession {
    private $socket;
    private string $ehloResponse = '';

    public function __construct($socket, string $host, string $user, string $pass, bool $startTls) {
        $this->socket = $socket;
        $greeting = $this->expect([220]);
        if (str_contains($greeting, 'ESMTP')) {
            $this->ehlo($host);
        } else {
            $this->command('HELO ' . $host, [250]);
        }

        // STARTTLS only when the server actually advertises it (Mailpit and other
        // plain local relays don't, and answer 502 to the command)
        if ($startTls && preg_match('/^250[ -]STARTTLS/im', $this->ehloResponse)) {
            $this->command('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS negotiation failed');
            }
            $this->ehlo($host);
        }

        // Only authenticate when the server actually offers AUTH
        if (preg_match('/^250[ -]AUTH[ =]?/im', $this->ehloResponse) || preg_match('/^250[ -]AUTH[ =]?/im', $greeting)) {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($user), [334]);
            $this->command(base64_encode($pass), [235]);
        }
    }

    private function ehlo(string $host): void {
        $this->ehloResponse = $this->command('EHLO ' . $host, [250]);
    }

    public function mailFrom(string $from): void {
        $this->command('MAIL FROM:<' . $from . '>', [250]);
    }

    public function rcptTo(string $to): void {
        $this->command('RCPT TO:<' . $to . '>', [250, 251]);
    }

    public function data(string $message): void {
        $this->command('DATA', [354]);
        // Dot-stuffing: lines starting with a period get an extra period (RFC 5321 4.5.2)
        $message = preg_replace('/^\./m', '..', $message);
        fwrite($this->socket, $message . "\r\n.\r\n");
        $this->expect([250]);
    }

    public function quit(): void {
        try {
            $this->command('QUIT', [221]);
        } catch (Throwable $e) {
            // Server may have already closed the connection; message was accepted
        }
    }

    private function command(string $cmd, array $codes): string {
        if (fwrite($this->socket, $cmd . "\r\n") === false) {
            throw new RuntimeException('SMTP connection lost while sending: ' . strtok($cmd, ' '));
        }
        return $this->expect($codes);
    }

    private function expect(array $codes): string {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                $code = (int)substr($line, 0, 3);
                if (!in_array($code, $codes, true)) {
                    throw new RuntimeException("SMTP $code after " . strtok($response, "\r\n") . ' (expected ' . implode('/', $codes) . ')');
                }
                return $response;
            }
        }
        throw new RuntimeException('SMTP connection closed unexpectedly: ' . trim($response));
    }
}
