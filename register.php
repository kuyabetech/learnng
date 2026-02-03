<?php
require 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic CSRF check (add generateCSRFToken() to config.php if not present)
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        die('Invalid request.');
    }

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $role = in_array($_POST['role'] ?? '', ['student', 'instructor']) ? $_POST['role'] : 'student';

    // Validation
    if (!$username || strlen($username) < 3) {
        $error = 'Username must be at least 3 characters.';
    } elseif (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        try {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$username, $email, $hashed, $role]);
            $success = 'Account created successfully! Redirecting to login...';
            // Auto-redirect after 2 seconds
            header("Refresh: 2; url=login.php");
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $error = 'Email or username already exists.';
            } else {
                $error = 'Registration failed. Please try again later.';
            }
        }
    }
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Create Account • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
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

    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: linear-gradient(135deg, #f5f7ff 0%, #eef2ff 100%);
      color: var(--dark);
      padding: 1.5rem;
      min-height: 100vh;
      display: flex;
      align-items: center;
    }
    .container {
      max-width: 600px;
      width: 100%;
      background: white;
      padding: 2.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin: 0 auto;
    }
    header {
      text-align: center;
      margin-bottom: 2rem;
    }
    header h1 {
      font-size: 1.8rem;
      color: var(--primary);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 12px;
    }
    .form-group {
      margin-bottom: 1.5rem;
      position: relative;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      font-size: 0.95rem;
      color: var(--dark);
    }
    input, select {
      width: 100%;
      padding: 0.85rem 0.85rem 0.85rem 2.8rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
      transition: all 0.25s;
    }
    input:focus, select:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.15);
    }
    .input-icon {
      position: absolute;
      left: 1rem;
      top: 50%;
      transform: translateY(-50%);
      color: var(--gray);
    }
    .toggle-password {
      position: absolute;
      right: 1rem;
      top: 50%;
      transform: translateY(-50%);
      background: none;
      border: none;
      color: var(--gray);
      cursor: pointer;
      font-size: 1.1rem;
    }
    .toggle-password:hover {
      color: var(--primary);
    }
    .role-hint {
      font-size: 0.85rem;
      color: var(--gray);
      margin-top: 0.35rem;
      padding-left: 2.8rem;
    }
    .password-strength {
      height: 6px;
      background: #e9ecef;
      border-radius: 3px;
      margin-top: 0.5rem;
      overflow: hidden;
    }
    .strength-bar {
      height: 100%;
      width: 0%;
      transition: width 0.3s, background 0.3s;
      border-radius: 3px;
    }
    .btn {
      width: 100%;
      padding: 0.85rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 50px;
      font-size: 1.05rem;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      transition: all 0.25s;
      box-shadow: 0 4px 10px rgba(67, 97, 238, 0.3);
    }
    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
      box-shadow: 0 6px 14px rgba(67, 97, 238, 0.4);
    }
    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .alert-danger {
      background: #fdf2f5;
      color: #c2255c;
      border-left: 4px solid var(--danger);
    }
    .alert-success {
      background: #e8f5f0;
      color: #047a5f;
      border-left: 4px solid var(--success);
    }
    .footer-link {
      text-align: center;
      margin-top: 1.5rem;
      font-size: 0.95rem;
      color: var(--gray);
    }
    .footer-link a {
      color: var(--primary);
      font-weight: 600;
    }
    @media (max-width: 500px) {
      .container {
        padding: 1.8rem;
      }
      header h1 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <h1><i class="fas fa-user-plus"></i> Create Your Account</h1>
    </header>

    <?php if ($error): ?>
      <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
      </div>
    <?php endif; ?>

    <form method="post" id="registerForm">
      <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

      <div class="form-group">
        <label for="username"><i class="fas fa-user input-icon"></i> Username</label>
        <input type="text" id="username" name="username" required minlength="3" placeholder="e.g. john_doe">
      </div>

      <div class="form-group">
        <label for="email"><i class="fas fa-envelope input-icon"></i> Email Address</label>
        <input type="email" id="email" name="email" required placeholder="you@example.com">
      </div>

      <div class="form-group">
        <label for="password"><i class="fas fa-lock input-icon"></i> Password</label>
        <input type="password" id="password" name="password" required minlength="6" placeholder="••••••">
        <button type="button" class="toggle-password" onclick="togglePassword('password')">
          <i class="fas fa-eye"></i>
        </button>
        <div class="password-strength">
          <div class="strength-bar" id="strengthBar"></div>
        </div>
      </div>

      <div class="form-group">
        <label for="confirm_password"><i class="fas fa-lock input-icon"></i> Confirm Password</label>
        <input type="password" id="confirm_password" name="confirm_password" required placeholder="••••••">
        <button type="button" class="toggle-password" onclick="togglePassword('confirm_password')">
          <i class="fas fa-eye"></i>
        </button>
      </div>

      <div class="form-group">
        <label for="role"><i class="fas fa-user-tie input-icon"></i> I am a:</label>
        <select id="role" name="role" onchange="updateRoleHint()">
          <option value="student">Student</option>
          <option value="instructor">Instructor</option>
        </select>
        <p class="role-hint" id="roleHint">Enroll in courses and track your learning progress.</p>
      </div>

      <button type="submit" class="btn">
        <i class="fas fa-user-check"></i> Register Account
      </button>
    </form>

    <div class="footer-link">
      Already have an account? <a href="login.php"><i class="fas fa-sign-in-alt"></i> Log In</a>
    </div>
  </div>

  <script>
    // Toggle password visibility
    function togglePassword(fieldId) {
      const field = document.getElementById(fieldId);
      const icon = field.nextElementSibling.querySelector('i');
      if (field.type === 'password') {
        field.type = 'text';
        icon.className = 'fas fa-eye-slash';
      } else {
        field.type = 'password';
        icon.className = 'fas fa-eye';
      }
    }

    // Update role hint dynamically
    function updateRoleHint() {
      const role = document.getElementById('role').value;
      const hint = document.getElementById('roleHint');
      if (role === 'instructor') {
        hint.textContent = 'Create and sell your own courses to students.';
      } else {
        hint.textContent = 'Enroll in courses and track your learning progress.';
      }
    }

    // Password strength meter
    document.getElementById('password').addEventListener('input', function() {
      const password = this.value;
      const bar = document.getElementById('strengthBar');
      let strength = 0;

      if (password.length >= 6) strength += 25;
      if (/[A-Z]/.test(password)) strength += 25;
      if (/[0-9]/.test(password)) strength += 25;
      if (/[^A-Za-z0-9]/.test(password)) strength += 25;

      bar.style.width = strength + '%';
      if (strength < 50) bar.style.backgroundColor = '#ef476f';
      else if (strength < 75) bar.style.backgroundColor = '#ffd166';
      else bar.style.backgroundColor = '#06d6a0';
    });
  </script>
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