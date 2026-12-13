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

        $pdo->prepare("INSERT INTO users (username, full_name, email, phone_number, password, role, email_verified)
                       VALUES (?, ?, ?, ?, ?, 'customer', 1)")
            ->execute([mb_substr($email[1], 0, 50), $name, $email[1], $mobile[1],
                       password_hash($password, PASSWORD_DEFAULT)]);
        sign_in((int)$pdo->lastInsertId(), $name);
        reply(true, 'Account created.');
    }

    if ($action === 'forgot') {
        if (!$identity || $identity[0] !== 'email') reply(false, 'Enter a valid email address.');

        require __DIR__ . '/mailer.php';
        $mail     = mail_settings();
        $is_local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        if (!$mail && !$is_local) reply(false, 'Password reset email is not set up yet.');

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND role = 'customer'");
        $stmt->execute([$identity[1]]);
        $user = $stmt->fetch();

        $recent = $pdo->prepare('SELECT 1 FROM password_resets WHERE user_id = ? AND created_at > ?');
        $recent->execute([$user['id'] ?? 0, date('Y-m-d H:i:s', time() - 120)]);

        if ($user && !$recent->fetch()) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('REPLACE INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$user['id'], hash('sha256', $token),
                           date('Y-m-d H:i:s', time() + 1800), date('Y-m-d H:i:s')]);

            $base = rtrim($mail['app_url'] ?? 'http://localhost/Pastil%20sa%20Daet', '/');
            $link = "$base/costumer/reset-password.html?token=$token";

            if ($mail) {
                send_mail($mail, $identity[1], 'Reset your password',
                    "Use this link to reset your Pastil sa Daet password:\n$link\n\n"
                    . "It expires in 30 minutes. If you did not ask for this, ignore this email.");
            } else {
                error_log("Password reset link (local testing): $link");
            }
        }
        reply(true);
    }

    if ($action === 'reset') {
        if (strlen($password) < 8 || strlen($password) > 72) reply(false, 'Use a password with 8 to 72 characters.');
        if ($password !== $field('confirmPassword')) reply(false, 'Passwords do not match.');

        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND expires_at > ? FOR UPDATE');
        $stmt->execute([hash('sha256', $field('token')), date('Y-m-d H:i:s')]);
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

    if ($action === 'login') {
        // Rate limiting: track failed attempts per identity
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $identityKey = $identity ? $identity[1] : 'unknown';
        $now = date('Y-m-d H:i:s');

        // Count failures for this identity+IP in last 10 minutes
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) as cnt FROM admin_audit_log
             WHERE user_type = ? AND user_id = ? AND created_at > ? AND metadata LIKE ?'
        );
        $likePattern = "%identity:%$identityKey%";
        $stmt->execute([$ip, $identityKey, $now, $likePattern]);
        $failCount = (int)$stmt->fetch()['cnt'];

        // Also count from the same IP in last 10 minutes (broader guard)
        $ipStmt = $pdo->prepare(
            'SELECT COUNT(*) as cnt FROM admin_audit_log
             WHERE user_type = ? AND user_id = ? AND created_at > ? AND metadata LIKE ?'
        );
        $ipLikePattern = "%ip:%$ip%";
        $ipStmt->execute([$ip, $ip, $now, $ipLikePattern]);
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
            // Log failed attempt
            $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute(['admin', $identityKey ?? 0, 'login_failed', 'identity:' . ($identityKey ?? ''), $now]);
            $message = 'Wrong email/mobile number or password.';
            if ($cooldownSeconds > 0) {
                $message .= ' Please wait ' . $cooldownSeconds . ' seconds before trying again.';
            }
            reply(false, $message, [], 429);
        }

        // Log successful login
        $pdo->prepare('INSERT INTO admin_audit_log (user_type, user_id, action, metadata, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute(['admin', ($user['id'] ?? 0), 'login_success', 'identity:' . ($identityKey ?? ''), $now]);

        sign_in((int)$user['id'], $user['full_name']);
        reply(true, 'Signed in.');
    }

    reply(false, 'Invalid request.', [], 400);
} catch (PDOException $e) {
    error_log($e->getMessage());
    reply(false, 'Something went wrong. Please try again.', [], 500);
}
