<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

$msg = '';
$error = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if (empty($username) || empty($email)) {
        $error = "Username and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {
        // Handle profile picture upload
        $profilePicture = $user['profile_picture'];
        if (!empty($_FILES['profile_picture']['name'])) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            $maxSize = 2 * 1024 * 1024; // 2MB
            
            if ($_FILES['profile_picture']['size'] > $maxSize) {
                $error = "File too large. Max 2MB allowed.";
            } elseif (!in_array($_FILES['profile_picture']['type'], $allowedTypes)) {
                $error = "Only JPG, PNG, or GIF files allowed.";
            } else {
                // Generate unique filename
                $ext = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $newFilename = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
                $uploadPath = '../uploads/profiles/' . $newFilename;
                
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $uploadPath)) {
                    // Delete old profile picture
                    if ($user['profile_picture'] && file_exists('../uploads/profiles/' . $user['profile_picture'])) {
                        unlink('../uploads/profiles/' . $user['profile_picture']);
                    }
                    $profilePicture = $newFilename;
                } else {
                    $error = "Failed to upload profile picture.";
                }
            }
        }

        if (!$error) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET username = ?, email = ?, phone = ?, bio = ?, profile_picture = ?
                    WHERE id = ?
                ");
                $stmt->execute([$username, $email, $phone, $bio, $profilePicture, $_SESSION['user_id']]);
                
                // Update session
                $_SESSION['username'] = $username;
                $msg = "Profile updated successfully!";
                // Refresh user data
                $user = currentUser($pdo);
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                    $error = "Email already in use.";
                } else {
                    $error = "Error updating profile.";
                }
            }
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $error = "All password fields are required.";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "New passwords do not match.";
    } elseif (strlen($newPassword) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        // Verify current password
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $hashedPassword = $stmt->fetchColumn();
        
        if (!password_verify($currentPassword, $hashedPassword)) {
            $error = "Current password is incorrect.";
        } else {
            try {
                $newHashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$newHashedPassword, $_SESSION['user_id']]);
                $msg = "Password changed successfully!";
            } catch (PDOException $e) {
                $error = "Error changing password.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>My Profile • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --sidebar-bg: #2b2d42;
      --sidebar-text: #e4e4e7;
      --sidebar-hover: #3a3d5a;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background-color: #f5f7ff;
      color: var(--dark);
      display: flex;
      min-height: 100vh;
    }

    /* Navbar */
    .navbar {
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      height: 60px;
      background: white;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 1.5rem;
      z-index: 100;
    }
    .navbar-brand {
      font-size: 1.3rem;
      font-weight: 800;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    /* Sidebar */
    .sidebar {
      width: 260px;
      background: var(--sidebar-bg);
      color: var(--sidebar-text);
      padding-top: 70px;
      position: fixed;
      height: 100vh;
      overflow-y: auto;
      transition: transform 0.3s ease;
      z-index: 90;
    }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
    }

    .sidebar-header {
      padding: 1.25rem 1.5rem;
      font-size: 1.1rem;
      font-weight: 700;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .nav-item {
      padding: 0.85rem 1.5rem;
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: var(--sidebar-text);
      transition: background 0.2s;
    }
    .nav-item:hover, .nav-item.active {
      background: var(--sidebar-hover);
      color: white;
    }

    /* Main Content */
    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
    }
    @media (max-width: 992px) {
      .main { margin-left: 0; }
    }

    .menu-toggle {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--dark);
      cursor: pointer;
      margin-right: 1rem;
    }
    @media (max-width: 992px) {
      .menu-toggle { display: block; }
    }

    .page-header {
      margin-bottom: 2rem;
    }
    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark);
      margin-bottom: 0.25rem;
    }

    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      font-weight: 600;
    }
    .alert-success {
      background: #e8f5f0;
      color: #047a5f;
    }
    .alert-danger {
      background: #fdf2f5;
      color: #c2255c;
    }

    .profile-section {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 2rem;
    }
    @media (max-width: 768px) {
      .profile-section {
        grid-template-columns: 1fr;
      }
    }

    .card {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }
    .card-title {
      font-size: 1.3rem;
      margin-bottom: 1.5rem;
      padding-bottom: 0.75rem;
      border-bottom: 1px solid var(--light);
      color: var(--dark);
    }

    .profile-picture {
      text-align: center;
      margin-bottom: 1.5rem;
    }
    .profile-img {
      width: 120px;
      height: 120px;
      border-radius: 50%;
      object-fit: cover;
      border: 3px solid var(--primary);
      margin-bottom: 1rem;
    }
    .file-input {
      width: 100%;
      padding: 0.5rem;
      border: 1px dashed var(--gray);
      border-radius: 8px;
      background: var(--light);
    }

    .form-group {
      margin-bottom: 1.5rem;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: var(--dark);
    }
    input, textarea {
      width: 100%;
      padding: 0.85rem;
      border: 1px solid #dee2e6;
      border-radius: 8px;
      font-size: 1rem;
    }
    input:focus, textarea:focus {
      outline: none;
      border-color: var(--primary);
    }
    textarea {
      min-height: 100px;
      resize: vertical;
    }

    .btn {
      padding: 0.75rem 1.5rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .btn:hover {
      background: var(--primary-dark);
    }
    .btn-outline {
      background: transparent;
      border: 1px solid var(--primary);
      color: var(--primary);
    }
    .btn-outline:hover {
      background: var(--light);
    }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
    <a href="../public/index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Student Dashboard</div>
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="enrolled-courses.php" class="nav-item">
      <i class="fas fa-book"></i> My Courses
    </a>
    <a href="achievements.php" class="nav-item">
      <i class="fas fa-trophy"></i> Achievements
    </a>
    <a href="profile.php" class="nav-item active">
      <i class="fas fa-user"></i> My Profile
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-user"></i> My Profile</h1>
    </div>

    <?php if ($msg): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <div class="profile-section">
      <!-- Profile Picture & Basic Info -->
      <div class="card">
        <h2 class="card-title">Profile Picture</h2>
        <div class="profile-picture">
          <?php if ($user['profile_picture']): ?>
            <img src="../uploads/profiles/<?= htmlspecialchars($user['profile_picture']) ?>" alt="Profile" class="profile-img">
          <?php else: ?>
            <div class="profile-img" style="display:flex;align-items:center;justify-content:center;background:#e9ecef;">
              <i class="fas fa-user" style="font-size:2rem;color:var(--gray);"></i>
            </div>
          <?php endif; ?>
        </div>
        
        <form method="post" enctype="multipart/form-data">
          <div class="form-group">
            <label for="profile_picture">Upload New Picture</label>
            <input type="file" name="profile_picture" id="profile_picture" accept="image/*" class="file-input">
            <small style="color:var(--gray);">JPG, PNG, or GIF (Max 2MB)</small>
          </div>
          
          <div class="form-group">
            <label for="username">Full Name</label>
            <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
          </div>
          
          <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
          </div>
          
          <div class="form-group">
            <label for="phone">Phone Number</label>
            <input type="tel" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="+234...">
          </div>
          
          <div class="form-group">
            <label for="bio">Bio</label>
            <textarea name="bio" placeholder="Tell us about yourself..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
          </div>
          
          <button type="submit" name="update_profile" class="btn">
            <i class="fas fa-save"></i> Save Changes
          </button>
        </form>
      </div>

      <!-- Change Password -->
      <div class="card">
        <h2 class="card-title">Change Password</h2>
        <form method="post">
          <div class="form-group">
            <label for="current_password">Current Password</label>
            <input type="password" name="current_password" required>
          </div>
          
          <div class="form-group">
            <label for="new_password">New Password</label>
            <input type="password" name="new_password" minlength="6" required>
          </div>
          
          <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>
            <input type="password" name="confirm_password" minlength="6" required>
          </div>
          
          <button type="submit" name="change_password" class="btn btn-outline">
            <i class="fas fa-key"></i> Change Password
          </button>
        </form>
      </div>
    </div>
  </main>

  <script>
    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      sidebar.classList.toggle('open');
    }

    // Close sidebar when clicking outside (mobile)
    document.addEventListener('click', function(e) {
      const sidebar = document.getElementById('sidebar');
      const toggle = document.querySelector('.menu-toggle');
      if (window.innerWidth <= 992 && !sidebar.contains(e.target) && e.target !== toggle) {
        sidebar.classList.remove('open');
      }
    });
  </script>
</body>
</html>