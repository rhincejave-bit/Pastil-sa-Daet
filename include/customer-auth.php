<?php
// Customer sign-in
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-store');

function reply(bool $ok, string $message = '', array $extra = [], int $code = 200): void {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message] + $extra);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    reply(true, '', ['name' => isset($_SESSION['user_id']) ? $_SESSION['user_name'] : null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    reply(false, 'Invalid request.', [], 400);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    reply(false, 'Invalid request.', [], 400);
}

// CSRF token validation
$csrfToken = is_string($input['csrf_token'] ?? null) ? $input['csrf_token'] : '';
$sessionCsrf = $_SESSION['csrf_token'] ?? '';
if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $csrfToken)) {
    reply(false, 'Invalid or missing CSRF token.', [], 403);
}

$field  = fn(string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
$action = $field('action');

if ($action === 'logout') {
    unset($_SESSION['user_logged_in'], $_SESSION['user_id'], $_SESSION['user_name']);
    session_regenerate_id(true);
    reply(true);
}

require __DIR__ . '/../db/pastil_db.php';
require __DIR__ . '/mailer.php';
require_once __DIR__ . '/verification/PhoneVerificationService.php';

function read_identity(string $text): ?array {
    $text = trim($text);
    if (strpos($text, '@') !== false) {
        return filter_var($text, FILTER_VALIDATE_EMAIL) ? ['email', strtolower($text)] : null;
    }
    $number = preg_replace('/[\s\-()]/', '', $text);
    $number = preg_replace('/^\+?63(?=9\d{9}$)/', '0', $number);
    return preg_match('/^09\d{9}$/', $number) ? ['phone_number', $number] : null;
}

function sign_in(int $id, string $name): void {
    session_regenerate_id(true);
    $_SESSION['user_logged_in'] = true;
    $_SESSION['user_id']   = $id;
    $_SESSION['user_name'] = $name;
}

try {
    $identity = read_identity($field('identity'));
    $password = $field('password');

    if ($action === 'register') {
        $name   = trim($field('fullName'));
        $mobile = read_identity($field('mobile'));
        $email  = read_identity($field('email'));
        if ($name === '' || mb_strlen($name) > 100) reply(false, 'Enter your full name (up to 100 characters).');
        if (!$mobile || $mobile[0] !== 'phone_number') reply(false, 'Enter an 11-digit mobile number (09XXXXXXXXX).');
        if (!$email || $email[0] !== 'email') reply(false, 'Enter a valid email address.');
        if (strlen($password) < 8 || strlen($password) > 72) reply(false, 'Use a password with 8 to 72 characters.');
        if ($password !== $field('confirmPassword')) reply(false, 'Passwords do not match.');
        if ($field('agree') === '') reply(false, 'Please agree to the Privacy Policy.');

        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? OR phone_number = ?');
        $stmt->execute([$email[1], $mobile[1]]);
        if ($stmt->fetch()) reply(false, 'An account already uses that email or mobile number.');

        $token = bin2hex(random_bytes(32));
        $pdo->prepare("INSERT INTO users (username, full_name, email, phone_number, password, role, email_verified, verification_token, email_verification_sent_at)
                       VALUES (?, ?, ?, ?, ?, 'customer', 0, ?, NOW())")
            ->execute([mb_substr($email[1], 0, 50), $name, $email[1], $mobile[1],
                       password_hash($password, PASSWORD_DEFAULT), $token]);
        $userId = (int)$pdo->lastInsertId();

        $base = rtrim($_SERVER['HTTP_HOST'] ?? 'localhost', '/');
        $verifyLink = "http://$base/Pastil%20sa%20Daet/costumer/verify-email.html?token=$token";

        $mail = mail_settings();
        $devMode = ($_ENV['MAIL_DEV_MODE'] ?? '') === '1';
        if ($mail && $mail['username'] !== '' && $mail['password'] !== '') {
            $sent = send_mail($mail, $email[1], 'Verify your Pastil sa Daet account',
                "Welcome to Pastil sa Daet, $name!\n\n"
                . "Use this link to verify your account:\n$verifyLink\n\n"
                . "It expires in 24 hours. If you did not request this, ignore this email.");
            if (!$sent) {
                error_log("Verify email FAILED for user $userId. Link: $verifyLink");
                reply(false, 'Your account was created, but the verification email could not be sent. '
                    . 'Please use the Resend Verification option on the next page.', ['email_sent' => false, 'user_id' => $userId]);
            }
            reply(true, 'Account created. Please check your email to verify your address.', ['email_sent' => true, 'user_id' => $userId]);
        }

        if ($devMode) {
            error_log("Verify link (dev mode, no SMTP configured): $verifyLink");
            reply(true, 'Account created. Email delivery is not configured on this server; '
                . 'a verification link was logged by the system. Contact the store for help verifying.',
                ['email_sent' => false, 'user_id' => $userId]);
        }

        reply(false, 'Your account could not be created because email delivery is not configured. Please try again later.', [], 500);
    }

    if ($action === 'forgot') {
        if (!$identity || $identity[0] !== 'email') reply(false, 'Enter a valid email address.');

        $mail     = mail_settings();
        $is_local = ($_ENV['MAIL_DEV_MODE'] ?? '') === '1';

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'customer'");
        $stmt->execute([$identity[1]]);
        $user = $stmt->fetch();

        $recent = $pdo->prepare('SELECT 1 FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 120 SECOND');
        $recent->execute([$user['id'] ?? 0]);

        if ($user && !$recent->fetch()) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('REPLACE INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, NOW() + INTERVAL 30 MINUTE, NOW())')
                ->execute([$user['id'], hash('sha256', $token)]);

            $base = rtrim($mail['app_url'] ?? 'http://localhost/Pastil%20sa%20Daet', '/');
            $link = "$base/costumer/reset-password.html?token=$token";

            if ($mail && $mail['username'] !== '' && $mail['password'] !== '') {
                $sent = send_mail($mail, $identity[1], 'Reset your password',
                    "Use this link to reset your Pastil sa Daet password:\n$link\n\n"
                    . "It expires in 30 minutes. If you did not ask for this, ignore this email.");
                if (!$sent) error_log("Password reset email FAILED for user {$user['id']}. Link: $link");
            } else {
                error_log("Password reset link (dev mode): $link");
            }
        }
        reply(true);
    }

    if ($action === 'reset') {
        if (strlen($password) < 8 || strlen($password) > 72) reply(false, 'Use a password with 8 to 72 characters.');
        if ($password !== $field('confirmPassword')) reply(false, 'Passwords do not match.');

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW() FOR UPDATE');
        $stmt->execute([hash('sha256', $field('token'))]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            reply(false, 'This reset link is invalid or has expired. Request a new one.');
        }
        $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['user_id']]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$row['user_id']]);
        $pdo->commit();
        reply(true);
    }

    if ($action === 'verify-email') {
        $token = $field('token');
        if (!$token) reply(false, 'Missing verification token.', [], 400);

        $pdo->beginTransaction();
        // Expiry is enforced in SQL (NOW() - INTERVAL 24 HOUR) so the sent_at
        // clock and the expiry clock can never disagree on timezone.
        $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE verification_token = ? AND email_verified = 0 AND email_verification_sent_at > NOW() - INTERVAL 24 HOUR FOR UPDATE");
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if (!$user) {
            $pdo->rollBack();
            // Distinguish expired from invalid without leaking which tokens exist.
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE verification_token = ? AND email_verified = 0");
            $stmt->execute([$token]);
            if ((int)$stmt->fetchColumn() > 0) {
                reply(false, 'Verification link has expired. Request a new one.', [], 400);
            }
            reply(false, 'Invalid or already verified token.', [], 400);
        }

        $pdo->prepare('UPDATE users SET email_verified = 1, verification_token = NULL, email_verification_sent_at = NULL WHERE id = ?')
            ->execute([$user['id']]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]); // cleanup
        $pdo->commit();

        sign_in((int)$user['id'], $user['full_name']);
        reply(true, 'Email verified. You are now logged in.');
    }

    if ($action === 'login') {
        // Rate limiting: identity in metadata, IP in ip_address — user_id
        // stays an integer (never an email address or phone number).
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $identityKey = $identity ? $identity[1] : 'unknown';

        // Count failures for this identity in last 10 minutes (SQL-side clock)
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) as cnt FROM admin_audit_log
             WHERE action = 'login_failed' AND metadata = ? AND created_at > NOW() - INTERVAL 10 MINUTE"
        );
        $stmt->execute(['identity:' . $identityKey]);
        $failCount = (int)$stmt->fetch()['cnt'];

        // Also count from the same IP in last 10 minutes (broader guard)
        $ipStmt = $pdo->prepare(
            "SELECT COUNT(*) as cnt FROM admin_audit_log
             WHERE action = 'login_failed' AND ip_address = ? AND created_at > NOW() - INTERVAL 10 MINUTE"
        );
        $ipStmt->execute([$ip]);
        $ipFailCount = (int)$ipStmt->fetch()['cnt'];

        // If too many failures from this IP, short cooldown
        $cooldownSeconds = 0;
        if ($ipFailCount >= 10) {
            $cooldownSeconds = 30;
        }

        // If this identity has 5+ failures in 10 min, require cooldown
        if ($failCount >= 5 && $cooldownSeconds === 0) {
            $cooldownSeconds = 30;
        }

        if ($cooldownSeconds > 0) {
            reply(false, 'Too many attempts. Please wait ' . $cooldownSeconds . ' seconds before trying again.', [], 429);
        }

        $user = null;
        if ($identity) {
            [$column, $value] = $identity;
            $stmt = $pdo->prepare("SELECT id, full_name, password FROM users WHERE $column = ? AND role = 'customer' LIMIT 1");
            $stmt->execute([$value]);
            $user = $stmt->fetch();
        }

        if (!$user || !password_verify($password, $user['password'])) {
            // Log failed attempt (user_id 0 = no matching account)
            $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, ip_address) VALUES (?, ?, ?, ?, ?)')
                ->execute(['customer', 0, 'login_failed', 'identity:' . $identityKey, $ip]);
            $message = 'Wrong email/mobile number or password.';
            if ($cooldownSeconds > 0) {
                $message .= ' Please wait ' . $cooldownSeconds . ' seconds before trying again.';
            }
            reply(false, $message, [], 401);
        }

        // Log successful login
        $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, ip_address) VALUES (?, ?, ?, ?, ?)')
            ->execute(['customer', (int)$user['id'], 'login_success', 'identity:' . $identityKey, $ip]);

        sign_in((int)$user['id'], $user['full_name']);
        reply(true, 'Signed in.');
    }

    if ($action === 'resend-verification') {
        // Prefer the signed-in session; fall back to an explicit identifier
        $identityKey = $field('identityKey');
        if (!$identityKey && empty($_SESSION['user_id'])) {
            reply(false, 'Missing identifier.', [], 400);
        }

        if (!empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare("SELECT id, email, verification_token, email_verified, email_verification_sent_at FROM users WHERE id = ?");
            $stmt->execute([(int)$_SESSION['user_id']]);
            $user = $stmt->fetch();
            if (!$user) {
                reply(false, 'No account found for this session. Sign in and try again.', [], 404);
            }
        } else {
            // Unauthenticated resend: only accept a well-formed email and reply
            // generically so the endpoint can't be used to discover which
            // emails have accounts.
            if (!filter_var($identityKey, FILTER_VALIDATE_EMAIL)) {
                reply(false, 'Enter a valid email address to resend the verification link.');
            }
            $stmt = $pdo->prepare("SELECT id, email, verification_token, email_verified, email_verification_sent_at FROM users WHERE email = ? AND role = 'customer'");
            $stmt->execute([strtolower($identityKey)]);
            $user = $stmt->fetch();
            if (!$user || $user['email_verified'] === 1) {
                reply(true, 'If that address needs verification, a new link has been sent.');
            }
        }

        if ($user['email_verified'] == 1) {
            reply(false, 'This account is already verified.', [], 400);
        }

        // Only resend if no recent resend (rate limit 60 seconds). Compared in
        // SQL so the write (NOW()) and read use the same clock.
        $recent = $pdo->prepare('SELECT 1 FROM verification_resends WHERE user_id = ? AND created_at > NOW() - INTERVAL 60 SECOND');
        $recent->execute([$user['id']]);
        if ($recent->fetch()) {
            reply(false, 'Please wait 60 seconds before requesting another verification email.', [], 429);
        }

        // Generate new token and update user (refresh the 24h expiry clock too)
        $token = bin2hex(random_bytes(32));
        $pdo->prepare("UPDATE users SET verification_token = ?, email_verification_sent_at = NOW() WHERE id = ?")
            ->execute([$token, $user['id']]);
        // Record this resend
        $pdo->prepare('INSERT INTO verification_resends (user_id, created_at) VALUES (?, NOW())')
            ->execute([$user['id']]);

        $base = rtrim($_SERVER['HTTP_HOST'] ?? 'localhost', '/');
        $verifyLink = "http://$base/Pastil%20sa%20Daet/costumer/verify-email.html?token=$token";

        $mail = mail_settings();
        $devMode = ($_ENV['MAIL_DEV_MODE'] ?? '') === '1';
        if ($mail && $mail['username'] !== '' && $mail['password'] !== '') {
            $sent = send_mail($mail, $user['email'], 'Verify your Pastil sa Daet account',
                "Use this link to verify your account:\n$verifyLink\n\n"
                . "It expires in 24 hours. If you did not request this, ignore this email.");
            if (!$sent) {
                error_log("Resend verify email FAILED for user {$user['id']}. Link: $verifyLink");
                reply(false, 'The verification email could not be sent right now. Please try again in a minute.', [], 502);
            }
            reply(true, 'A new verification link has been sent to your email address.');
        }

        if ($devMode) {
            error_log("Resend verify link (dev mode, no SMTP configured): $verifyLink");
            reply(true, 'A new verification link was generated and logged by the system (email delivery is not configured).');
        }

        reply(false, 'The verification email could not be sent right now. Please try again later.', [], 502);
    }

    if ($action === 'request-phone-otp') {
        if (empty($_SESSION['user_id'])) reply(false, 'Sign in first.', [], 401);
        $svc = new PhoneVerificationService($pdo);
        [$ok, $message] = $svc->request_otp((int)$_SESSION['user_id']);
        // Never report success when the SMS was not sent (ce04 P4)
        reply($ok, $message, [], $ok ? 200 : 429);
    }

    if ($action === 'verify-phone-otp') {
        if (empty($_SESSION['user_id'])) reply(false, 'Sign in first.', [], 401);
        $svc = new PhoneVerificationService($pdo);
        [$ok, $message] = $svc->verify_otp((int)$_SESSION['user_id'], $field('code'));
        reply($ok, $message, [], $ok ? 200 : 400);
    }

    if ($action === 'phone-status') {
        if (empty($_SESSION['user_id'])) reply(false, 'Sign in first.', [], 401);
        $stmt = $pdo->prepare('SELECT phone_verified, phone_number FROM users WHERE id = ?');
        $stmt->execute([(int)$_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row) reply(false, 'Account not found.', [], 404);
        $svc = new PhoneVerificationService($pdo);
        reply(true, '', [
            'phone_verified' => (int)$row['phone_verified'] === 1,
            // Masked: only enough for the user to recognise their own number
            'phone_masked' => $row['phone_number'] === '' ? ''
                : substr($row['phone_number'], 0, 2) . '****' . substr($row['phone_number'], -3),
            'sms_available' => $svc->smsConfigured(),
        ]);
    }

    reply(false, 'Invalid request.', [], 400);
} catch (PDOException $e) {
    error_log($e->getMessage());
    reply(false, 'Something went wrong. Please try again.', [], 500);
}
