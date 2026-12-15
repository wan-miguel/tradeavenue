<?php
/**
 * forgot_password.php
 * Fully optimized for Hostinger environment.
 */

// Enable error reporting to catch issues during setup (Disable in final production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

// 1. Database Connection
require_once 'db_connect.php';
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
    exit;
}

// 2. PHPMailer Autoload (Using absolute path to prevent 500 errors)
$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    echo json_encode(['status' => 'error', 'message' => 'Mailer system missing. Please upload the vendor folder.']);
    exit;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// ── CONFIG ────────────────────────────────────────────────────────────────────
// Mail settings live in mail_config.php (not committed). Copy mail_config.example.php to get started.
@include __DIR__ . '/mail_config.php';
if (!defined('TOKEN_EXPIRY_MINS')) { define('TOKEN_EXPIRY_MINS', 30); }
// ─────────────────────────────────────────────────────────────────────────────

$input = json_decode(file_get_contents('php://input'), true);
$email = trim($input['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
    exit;
}

// 3. User Lookup (Using 'recovery_email' as per your setup requirements)
$stmt = $conn->prepare("SELECT user_id, full_name FROM users WHERE recovery_email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Security: Return success even if email not found
if (!$user) {
    echo json_encode([
        'status'  => 'success',
        'message' => 'If that email is registered, a reset link has been sent. Check your inbox.'
    ]);
    exit;
}

// 4. Token Generation & Storage
$conn->query("DELETE FROM password_resets WHERE user_id = " . (int)$user['user_id']);

$token     = bin2hex(random_bytes(32));
$expiresAt = date('Y-m-d H:i:s', strtotime('+' . TOKEN_EXPIRY_MINS . ' minutes'));

$stmt = $conn->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
$stmt->bind_param("iss", $user['user_id'], $token, $expiresAt);

if (!$stmt->execute()) {
    echo json_encode(['status' => 'error', 'message' => 'Failed to generate reset token.']);
    exit;
}
$stmt->close();

$resetLink = SYSTEM_URL . '/reset_password.php?token=' . $token;

// 5. Send Email
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_FROM_ADDRESS;
    $mail->Password   = MAIL_APP_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // Bypass SSL verification issues common on shared hosting
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
    $mail->addAddress($email, $user['full_name']);
    $mail->isHTML(true);
    $mail->Subject = 'TradeAvenue — Password Reset Request';
    $mail->Body    = buildEmailBody($user['full_name'], $resetLink, TOKEN_EXPIRY_MINS);
    $mail->AltBody = "Hi {$user['full_name']}, reset your password here: {$resetLink}";

    $mail->send();

    echo json_encode([
        'status'  => 'success',
        'message' => 'Reset link sent! Check your inbox.'
    ]);

} catch (Exception $e) {
    error_log('Mailer error: ' . $mail->ErrorInfo);
    echo json_encode(['status' => 'error', 'message' => 'Mailer Error: ' . $mail->ErrorInfo]);
}

// ── Email HTML Template ───────────────────────────────────────────────────────
function buildEmailBody($name, $resetLink, $expiryMins) {
    return <<<HTML
<!DOCTYPE html>
<html>
<body style="margin:0;padding:0;background:#0a0a0a;font-family:Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#0a0a0a;padding:40px 20px;">
    <tr><td align="center">
      <table width="520" cellpadding="0" cellspacing="0" style="background:#111;border:1px solid #1e1e1e;border-radius:16px;overflow:hidden;color:#fff;">
        <tr><td style="background:linear-gradient(135deg,#0d4f0e,#168217);padding:32px;text-align:center;">
          <div style="font-size:24px;font-weight:bold;letter-spacing:2px;">TRADEAVENUE</div>
        </td></tr>
        <tr><td style="padding:40px;">
          <p>Hi <strong>{$name}</strong>,</p>
          <p style="color:#aaa;">You requested a password reset. This link expires in {$expiryMins} minutes.</p>
          <div style="text-align:center;padding:20px 0;">
            <a href="{$resetLink}" style="background:#168217;color:#fff;padding:15px 30px;text-decoration:none;border-radius:8px;font-weight:bold;">Reset My Password</a>
          </div>
          <p style="font-size:12px;color:#555;">If you didn't request this, please ignore this email.</p>
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}