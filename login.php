<?php
// ==================== CONFIG & SETTINGS FIRST ====================
ini_set('session.cookie_lifetime', 0);           // default: until browser closes
ini_set('session.gc_maxlifetime', 86400);        // 24 hours (server side)

// If you want "Remember Me" sessions to last 30 days when checked
if (isset($_POST['remember'])) {
    ini_set('session.cookie_lifetime', 60*60*24*30);     // 30 days
    ini_set('session.gc_maxlifetime', 60*60*24*30);
}

session_start();

require 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $remember = !empty($_POST['remember']);

    // Basic input validation
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (empty($password)) {
        $error = 'Password is required.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, username, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                // === SUCCESSFUL LOGIN ===

                // Prevent session fixation
                session_regenerate_id(true);

                // Set session variables
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['logged_in'] = true;           // extra safety flag

                // You can also store last login time, IP, etc.

                // Role-based redirect
                $redirect = null;
                switch (strtolower($user['role'])) {
                    case 'admin':
                        $redirect = '../admin/dashboard.php';
                        break;
                    case 'instructor':
                        $redirect = '../instructor/dashboard.php';
                        break;
                    case 'student':
                        $redirect = '../student/dashboard.php';
                        break;
                }

                if ($redirect) {
                    header("Location: $redirect");
                    exit;
                } else {
                    $error = 'Invalid or unknown user role.';
                }
            } else {
                $error = 'Invalid email or password.';
            }
        } catch (PDOException $e) {
            // In production: log error, don't show to user
            $error = 'A system error occurred. Please try again later.';
            error_log("Login DB error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Log In • LearnNG</title>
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
      max-width: 500px;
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
    input[type="email"],
    input[type="password"] {
      width: 100%;
      padding: 0.85rem 0.85rem 0.85rem 2.8rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
      transition: all 0.25s;
    }
    input:focus {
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
    .extra-options {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.9rem;
      margin-bottom: 1.5rem;
    }
    .remember-me {
      display: flex;
      align-items: center;
      gap: 6px;
      color: var(--gray);
    }
    .remember-me input {
      margin: 0;
      width: auto;
    }
    .forgot-password a {
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }
    .forgot-password a:hover {
      text-decoration: underline;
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
      background: #fdf2f5;
      color: #c2255c;
      border-left: 4px solid var(--danger);
    }
    .divider {
      text-align: center;
      margin: 1.5rem 0;
      color: var(--gray);
      position: relative;
      font-size: 0.9rem;
    }
    .divider::before,
    .divider::after {
      content: "";
      position: absolute;
      top: 50%;
      width: 40%;
      height: 1px;
      background: var(--border);
    }
    .divider::before { left: 0; }
    .divider::after { right: 0; }
    .signup-link {
      text-align: center;
      margin-top: 1.5rem;
      font-size: 0.95rem;
      color: var(--gray);
    }
    .signup-link a {
      color: var(--primary);
      font-weight: 600;
      text-decoration: none;
    }
    .signup-link a:hover {
      text-decoration: underline;
    }
    @media (max-width: 500px) {
      .container {
        padding: 1.8rem;
      }
      header h1 {
        font-size: 1.5rem;
      }
      .extra-options {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.5rem;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <h1><i class="fas fa-sign-in-alt"></i> Welcome Back</h1>
      <p>Sign in to continue your learning journey.</p>
    </header>

    <?php if ($error): ?>
      <div class="alert">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <form method="post">
      <div class="form-group">
        <label for="email"><i class="fas fa-envelope input-icon"></i> Email Address</label>
        <input type="email" id="email" name="email" required placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label for="password"><i class="fas fa-lock input-icon"></i> Password</label>
        <input type="password" id="password" name="password" required placeholder="••••••">
        <button type="button" class="toggle-password" onclick="togglePassword()">
          <i class="fas fa-eye"></i>
        </button>
      </div>

      <div class="extra-options">
        <label class="remember-me">
          <input type="checkbox" name="remember"> Remember me
        </label>
        <div class="forgot-password">
          <a href="forgot-password.php" >
            <i class="fas fa-question-circle"></i> Forgot password?
          </a>
        </div>
      </div>

      <button type="submit" class="btn">
        <i class="fas fa-arrow-right-to-bracket"></i> Log In
      </button>
    </form>

    <div class="divider">or</div>

    <div class="signup-link">
      Don’t have an account? <a href="register.php"><i class="fas fa-user-plus"></i> Create one</a>
    </div>
  </div>

  <script>
    function togglePassword() {
      const field = document.getElementById('password');
      const icon = field.nextElementSibling.querySelector('i');
      if (field.type === 'password') {
        field.type = 'text';
        icon.className = 'fas fa-eye-slash';
      } else {
        field.type = 'password';
        icon.className = 'fas fa-eye';
      }
    }
  </script>
</body>
</html>