<?php
// reset-password.php
session_start();
require 'config.php';

$error = '';
$success = '';
$token = $_GET['token'] ?? '';

if (empty($token)) {
    $error = 'Invalid or missing token.';
} else {
    try {
        $token_hash = hash('sha256', $token);

        $stmt = $pdo->prepare("
            SELECT pr.user_id, u.email, u.username
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token_hash = ? AND pr.expires_at > NOW() AND pr.used = 0
        ");
        $stmt->execute([$token_hash]);
        $reset = $stmt->fetch();

        if (!$reset) {
            $error = 'This reset link is invalid, expired, or has already been used.';
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = $_POST['password'] ?? '';
            $confirm  = $_POST['confirm']  ?? '';

            if (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters long.';
            } elseif ($password !== $confirm) {
                $error = 'Passwords do not match.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Update password
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                    ->execute([$hashed_password, $reset['user_id']]);

                // Mark token as used + delete it
                $pdo->prepare("DELETE FROM password_resets WHERE token_hash = ?")
                    ->execute([$token_hash]);

                $success = 'Your password has been reset successfully. You can now log in.';
            }
        }
    } catch (PDOException $e) {
        error_log("Reset password error: " . $e->getMessage());
        $error = 'A system error occurred. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Reset Password • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <!-- Reuse same styles as above – copy or externalize -->
  <style> /* paste the same :root + body + container + ... styles here */ </style>
</head>
<body>
  <div class="container">
    <header>
      <h1><i class="fas fa-lock"></i> Set New Password</h1>
      <p>Choose a strong new password for your account.</p>
    </header>

    <?php if ($success): ?>
      <div class="alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
        <p style="margin-top:1rem;"><a href="login.php" class="btn" style="display:inline-block; padding:0.8rem 1.5rem;">Go to Login</a></p>
      </div>
    <?php elseif ($error): ?>
      <div class="alert-danger">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
      <p style="text-align:center;"><a href="forgot-password.php">Request a new reset link</a></p>
    <?php else: ?>
      <form method="post">
        <div class="form-group">
          <label for="password">New Password</label>
          <input type="password" id="password" name="password" required minlength="8">
        </div>

        <div class="form-group">
          <label for="confirm">Confirm New Password</label>
          <input type="password" id="confirm" name="confirm" required minlength="8">
        </div>

        <button type="submit" class="btn">
          <i class="fas fa-save"></i> Reset Password
        </button>
      </form>
    <?php endif; ?>

    <div class="back-link" style="margin-top:2rem;">
      <a href="login.php"><i class="fas fa-arrow-left"></i> Back to Login</a>
    </div>
  </div>
  
  <!-- PWA Support -->
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#4361ee">

<!-- iOS support -->
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="LearnNG">
<link rel="apple-touch-icon" href="/assets/icons/icon-192x192.png">

<script>
  // Register service worker
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/service-worker.js')
        .then(registration => {
          console.log('Service Worker registered with scope:', registration.scope);
        })
        .catch(error => {
          console.log('Service Worker registration failed:', error);
        });
    });
  }

  // Prompt to install (optional – shows after some interaction)
  let deferredPrompt;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    // You can show your own "Add to Home Screen" button here
  });
</script>
</body>
</html>