<?php

require_once __DIR__ . '/../mailer.php';
require_once __DIR__ . '/SmsService.php';

/**
 * OTP-based phone verification. OTPs are 6 random digits, stored only as a
 * sha256 hash, expire in 10 minutes, are single-use, and both requests and
 * verify attempts are rate-limited. All clock comparisons run inside SQL so
 * PHP and MySQL timezones can never disagree.
 */
class PhoneVerificationService {
    private const OTP_TTL_SECONDS     = 600;   // 10 minutes
    private const RESEND_COOLDOWN     = 60;    // 60s between OTP sends
    private const MAX_SEND_ATTEMPTS   = 5;     // per hour
    private const MAX_VERIFY_ATTEMPTS = 5;     // per OTP window

    private PDO $pdo;
    private SmsService $sms;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
        $this->sms = new SmsService();
    }

    public function smsConfigured(): bool {
        return $this->sms->isConfigured();
    }

    /** Normalize any PH mobile format (09…, +639…, 639…, spaced) to 09XXXXXXXXX. */
    public static function normalize_ph_mobile(string $text): ?string {
        $number = preg_replace('/[\s\-()]/', '', trim($text));
        if ($number === '') return null;
        $number = preg_replace('/^\+63/', '0', $number);
        $number = preg_replace('/^63(?=9\d{9}$)/', '0', $number);
        return preg_match('/^09\d{9}$/', $number) ? $number : null;
    }

    /** E.164 form for providers: +639XXXXXXXXX */
    public static function to_e164(string $normalized): string {
        return '+63' . substr($normalized, 1);
    }

    /**
     * Generate, store (hashed) and send an OTP for the user's phone number.
     * Returns [ok => bool, message => string].
     */
    public function request_otp(int $userId): array {
        $stmt = $this->pdo->prepare('SELECT phone_number, phone_verified, phone_verification_sent_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) return [false, 'Account not found.'];
        if ((int)$user['phone_verified'] === 1) return [false, 'This phone number is already verified.'];

        // Cooldown: one send per minute
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE id = ? AND phone_verification_sent_at > NOW() - INTERVAL ' . self::RESEND_COOLDOWN . ' SECOND');
        $stmt->execute([$userId]);
        if ($stmt->fetch()) {
            return [false, 'Please wait ' . self::RESEND_COOLDOWN . ' seconds before requesting another code.'];
        }

        // Hourly cap
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE id = ? AND phone_verification_sent_at > NOW() - INTERVAL 1 HOUR AND phone_verification_send_count >= ' . self::MAX_SEND_ATTEMPTS);
        $stmt->execute([$userId]);
        if ($stmt->fetch()) {
            return [false, 'Too many verification codes requested. Try again later.'];
        }

        if (!$this->sms->isConfigured()) {
            return [false, 'Phone verification is not available right now. Please contact the store.'];
        }

        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = hash('sha256', $otp);

        $this->pdo->prepare(
            'UPDATE users
             SET phone_verification_token_hash = ?,
                 phone_verification_expires_at = NOW() + INTERVAL ' . self::OTP_TTL_SECONDS . ' SECOND,
                 phone_verification_sent_at = NOW(),
                 phone_verification_send_count = IF(NOW() - INTERVAL 1 HOUR > phone_verification_sent_at, 1, phone_verification_send_count + 1),
                 phone_verification_attempts = 0
             WHERE id = ?'
        )->execute([$hash, $userId]);

        $text = "Your Pastil sa Daet verification code is $otp. It expires in "
              . intdiv(self::OTP_TTL_SECONDS, 60) . " minutes. Do not share this code.";
        $sent = $this->sms->send(self::to_e164($user['phone_number']), $text);
        if (!$sent) {
            // Roll the stored OTP back out so it can't be used
            $this->pdo->prepare('UPDATE users SET phone_verification_token_hash = NULL, phone_verification_expires_at = NULL WHERE id = ?')
                ->execute([$userId]);
            return [false, 'The verification code could not be sent right now. Please try again in a minute.'];
        }
        return [true, 'A verification code was sent to your phone.'];
    }

    /**
     * Check an OTP. On success marks the phone verified and clears the OTP.
     * Returns [ok => bool, message => string].
     */
    public function verify_otp(int $userId, string $code): array {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) return [false, 'Enter the 6-digit code from the SMS.'];

        $stmt = $this->pdo->prepare(
            'SELECT phone_number, phone_verification_token_hash, phone_verification_attempts, phone_verification_expires_at
             FROM users WHERE id = ? AND phone_verified = 0
               AND phone_verification_token_hash IS NOT NULL
               AND phone_verification_expires_at > NOW()
             FOR UPDATE'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return [false, 'That code has expired or is not valid. Request a new one.'];
        }

        if ((int)$row['phone_verification_attempts'] >= self::MAX_VERIFY_ATTEMPTS) {
            $this->pdo->prepare('UPDATE users SET phone_verification_token_hash = NULL, phone_verification_expires_at = NULL, phone_verification_attempts = 0 WHERE id = ?')
                ->execute([$userId]);
            return [false, 'Too many incorrect attempts. Request a new code.'];
        }

        if (!hash_equals($row['phone_verification_token_hash'], hash('sha256', $code))) {
            $this->pdo->prepare('UPDATE users SET phone_verification_attempts = phone_verification_attempts + 1 WHERE id = ?')
                ->execute([$userId]);
            return [false, 'That code is not correct. Check the SMS and try again.'];
        }

        $this->pdo->prepare(
            'UPDATE users
             SET phone_verified = 1,
                 phone_verified_at = NOW(),
                 phone_verification_token_hash = NULL,
                 phone_verification_expires_at = NULL,
                 phone_verification_attempts = 0
             WHERE id = ?'
        )->execute([$userId]);
        return [true, 'Phone number verified.'];
    }
}
