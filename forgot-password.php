<?php
session_start();
require 'config.php';

// Load PHPMailer
require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            // Rate limiting: max 1 request per email per hour
            $rateKey = 'forgot_password_' . md5($email);
            if (isset($_SESSION[$rateKey]) && time() - $_SESSION[$rateKey] < 3600) {
                $error = 'Please wait before requesting another reset link.';
            } else {
                // Look for the user
                $stmt = $pdo->prepare("SELECT id, username FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // Generic success message (prevents email enumeration)
                $success = "If an account with this email exists, you will receive a password reset link shortly. Please check your inbox and spam/junk folder.";

                if ($user) {
                    // Rate limit this email
                    $_SESSION[$rateKey] = time();

                    // Clean up expired tokens first
                    $pdo->prepare("DELETE FROM password_resets WHERE expires_at < NOW()")->execute();

                    // Invalidate previous reset tokens for this user
                    $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$user['id']]);

                    // Generate secure token
                    $token_plain = bin2hex(random_bytes(32));
                    $token_hash  = hash('sha256', $token_plain);
                    $expires_at  = date('Y-m-d H:i:s', time() + 3600); // 1 hour

                    // Store hashed token
                    $pdo->prepare("
                        INSERT INTO password_resets (user_id, token_hash, expires_at)
                        VALUES (?, ?, ?)
                    ")->execute([$user['id'], $token_hash, $expires_at]);

                    // Build reset link (USE YOUR ACTUAL DOMAIN)
                    $reset_link = "https://learng.ng/reset-password.php?token=" . urlencode($token_plain);

                    // Send email
                    sendPasswordResetEmail($email, $user['username'], $reset_link);
                }
            }
        } catch (PDOException $e) {
            error_log("Forgot password DB error: " . $e->getMessage());
            $error = 'A system error occurred. Please try again later.';
        }
    }
}

function sendPasswordResetEmail($email, $username, $resetLink) {
    try {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD; // Define this in config.php
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        // Recipients
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($email, $username);

        // Content
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = 'LearnNG Password Reset Request';
        $mail->Body    = '
        <html>
        <body style="font-family:Arial,sans-serif; line-height:1.6; color:#333; max-width:600px; margin:0 auto; padding:20px;">
            <div style="text-align:center; margin-bottom:30px;">
                <h1 style="color:#4361ee; font-size:24px;">LearnNG</h1>
            </div>
            <h2 style="color:#4361ee;">Password Reset Request</h2>
            <p>Hello ' . htmlspecialchars($username) . ',</p>
            <p>We received a request to reset your LearnNG account password.</p>
            <p style="text-align:center; margin:30px 0;">
                <a href="' . $resetLink . '" style="background:#4361ee; color:white; padding:14px 32px; text-decoration:none; border-radius:50px; font-weight:bold; display:inline-block;">
                    Reset My Password
                </a>
            </p>
            <p>This link will expire in <strong>60 minutes</strong> for your security.</p>
            <p>If you did not request this reset, please ignore this email — your account remains secure.</p>
            <p>Best regards,<br><strong>LearnNG Team</strong></p>
            <hr style="border:none; border-top:1px solid #eee; margin:20px 0;">
            <small style="color:#777; font-size:12px;">This is an automated message. Please do not reply.</small>
        </body>
        </html>';

        $mail->AltBody = "Hello,\n\nReset your password here: $resetLink\n\nThis link expires in 1 hour.\n\nIf this wasn't you, ignore this email.";
        $mail->send();
        
    } catch (Exception $e) {
        error_log("PHPMailer Error: " . $mail->ErrorInfo);
        // Silent failure - don't reveal email existence
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --danger: #ef476f;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --border: #dee2e6;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
    }
    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: linear-gradient(135deg, #f5f7ff, #eef2ff);
      min-height: 100vh;
      margin: 0;
      padding: 1.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .container {
      background: white;
      max-width: 480px;
      width: 100%;
      padding: 2.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }
    h1 {
      color: var(--primary);
      text-align: center;
      font-size: 1.9rem;
      margin-bottom: 0.5rem;
    }
    p.intro {
      text-align: center;
      color: var(--gray);
      margin-bottom: 2rem;
    }
    .form-group {
      margin-bottom: 1.6rem;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: var(--dark);
    }
    input {
      width: 100%;
      padding: 0.9rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
    }
    input:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(67,97,238,0.15);
    }
    .btn {
      width: 100%;
      padding: 0.95rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 50px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.25s;
    }
    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }
    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      text-align: center;
    }
    .alert-success { background: #d4edda; color: #155724; }
    .alert-danger  { background: #f8d7da; color: #721c24; }
    .back-link {
      text-align: center;
      margin-top: 1.5rem;
    }
    .back-link a {
      color: var(--primary);
      font-weight: 600;
      text-decoration: none;
    }
  </style>
</head>
<body>
  <div class="container">
    <h1><i class="fas fa-key"></i> Reset Password</h1>
    <p class="intro">Enter your email to receive a reset link.</p>

    <?php if ($success): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <?php if (!$success): ?>
      <form method="post" autocomplete="off">
        <div class="form-group">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email" required autofocus placeholder="you@example.com">
        </div>
        <button type="submit" class="btn">
          <i class="fas fa-paper-plane"></i> Send Reset Link
        </button>
      </form>
    <?php endif; ?>

    <div class="back-link">
      <a href="login.php"><i class="fas fa-arrow-left"></i> Back to Login</a>
    </div>
  </div>
</body>
</html>