<?php

require_once __DIR__ . '/SmsProviderInterface.php';

/**
 * Facade over the configured SmsProviderInterface implementation. Credentials
 * come from .env (SMS_PROVIDER, SMS_* keys); with none present the service is
 * explicitly "not configured" and every send is refused — the app must never
 * pretend an SMS went out.
 */
class SmsService {
    private ?SmsProviderInterface $provider;

    public function __construct() {
        env_load(__DIR__ . '/../../.env');
        $this->provider = self::make_provider();
    }

    private static function make_provider(): ?SmsProviderInterface {
        $name = strtolower(trim($_ENV['SMS_PROVIDER'] ?? ''));
        if ($name === '' || $name === 'none' || $name === 'disabled') {
            return null;
        }
        switch ($name) {
            case 'log':
                // Development-only provider: writes the message to the PHP
                // error log instead of a real network. Never configured in
                // production (see .env.example).
                return new class implements SmsProviderInterface {
                    public function send(string $to, string $text): bool {
                        error_log("SMS (log provider) to $to: $text");
                        return true;
                    }
                    public function isConfigured(): bool {
                        return true;
                    }
                };
            case 'twilio':
                $sid   = $_ENV['TWILIO_ACCOUNT_SID'] ?? '';
                $token = $_ENV['TWILIO_AUTH_TOKEN'] ?? '';
                $from  = $_ENV['TWILIO_FROM_NUMBER'] ?? '';
                if ($sid === '' || $token === '' || $from === '') return null;
                return new class($sid, $token, $from) implements SmsProviderInterface {
                    public function __construct(private string $sid, private string $token, private string $from) {}
                    public function send(string $to, string $text): bool {
                        $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json");
                        curl_setopt_array($ch, [
                            CURLOPT_POST           => true,
                            CURLOPT_POSTFIELDS     => http_build_query(['To' => $to, 'From' => $this->from, 'Body' => $text]),
                            CURLOPT_USERPWD        => $this->sid . ':' . $this->token,
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_TIMEOUT        => 15,
                        ]);
                        $body = curl_exec($ch);
                        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                        $err  = curl_error($ch);
                        curl_close($ch);
                        if ($code >= 200 && $code < 300) return true;
                        error_log("Twilio SMS failed (HTTP $code): $err " . substr((string)$body, 0, 300));
                        return false;
                    }
                    public function isConfigured(): bool {
                        return true;
                    }
                };
            case 'semaphore':
                $key  = $_ENV['SEMAPHORE_API_KEY'] ?? '';
                $from = $_ENV['SEMAPHORE_SENDER_NAME'] ?? 'PastilDaet';
                if ($key === '') return null;
                return new class($key, $from) implements SmsProviderInterface {
                    public function __construct(private string $key, private string $from) {}
                    public function send(string $to, string $text): bool {
                        $ch = curl_init('https://api.semaphore.co/api/v4/messages');
                        curl_setopt_array($ch, [
                            CURLOPT_POST           => true,
                            CURLOPT_POSTFIELDS     => http_build_query(['apikey' => $this->key, 'number' => $to, 'message' => $text, 'sendername' => $this->from]),
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_TIMEOUT        => 15,
                        ]);
                        $body = curl_exec($ch);
                        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                        $err  = curl_error($ch);
                        curl_close($ch);
                        if ($code >= 200 && $code < 300) return true;
                        error_log("Semaphore SMS failed (HTTP $code): $err " . substr((string)$body, 0, 300));
                        return false;
                    }
                    public function isConfigured(): bool {
                        return true;
                    }
                };
            default:
                error_log("SMS error: unknown SMS_PROVIDER '$name' in .env — SMS disabled.");
                return null;
        }
    }

    /** True when a real provider with credentials is configured. */
    public function isConfigured(): bool {
        return $this->provider !== null && $this->provider->isConfigured();
    }

    public function send(string $to, string $text): bool {
        if (!$this->isConfigured()) {
            error_log('SMS error: no SMS provider configured — message not sent.');
            return false;
        }
        return $this->provider->send($to, $text);
    }
}
