<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

// Fetch certificates with course info
$certificates = $pdo->prepare("
    SELECT 
        c.id AS cert_id,
        c.certificate_url,
        co.title AS course_title,
        co.price
    FROM certificates c
    JOIN courses co ON c.course_id = co.id
    WHERE c.user_id = ?
    ORDER BY c.issued_at DESC
");
$certificates->execute([$_SESSION['user_id']]);
$certList = $certificates->fetchAll(PDO::FETCH_ASSOC);

// Fetch completed courses count
$completedStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT l.course_id) 
    FROM lessons l
    JOIN progress p ON l.id = p.lesson_id
    WHERE p.user_id = ? AND p.completed = 1
");
$completedStmt->execute([$_SESSION['user_id']]);
$completedCourses = (int)$completedStmt->fetchColumn();

// Fetch total lessons completed
$totalLessons = $pdo->prepare("
    SELECT COUNT(*) 
    FROM progress 
    WHERE user_id = ? AND completed = 1
");
$totalLessons->execute([$_SESSION['user_id']]);
$lessonsCompleted = (int)$totalLessons->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Achievements • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --warning: #ff9e00;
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
    .profile {
      display: flex;
      align-items: center;
      gap: 12px;
      cursor: pointer;
    }
    .avatar {
      width: 40px;
      height: 40px;
      background: var(--primary);
      color: white;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: bold;
    }
    .profile-name {
      font-weight: 600;
      color: var(--dark);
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
    .nav-item i {
      width: 24px;
      text-align: center;
    }

    /* Main Content */
    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
    }
    @media (max-width: 992px) {
      .sidebar {
        transform: translateX(-100%);
      }
      .sidebar.open {
        transform: translateX(0);
      }
      .main {
        margin-left: 0;
      }
    }

    /* Mobile Toggle */
    .menu-toggle {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--dark);
      cursor: pointer;
    }
    @media (max-width: 992px) {
      .menu-toggle {
        display: block;
      }
      .navbar {
        padding-left: 1rem;
      }
    }

    /* Page Header */
    .page-header {
      margin-bottom: 2rem;
    }
    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark);
      margin-bottom: 0.25rem;
    }
    .page-header p {
      color: var(--gray);
    }

    /* Stats Cards */
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2.5rem;
    }
    .stat-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      text-align: center;
    }
    .stat-icon {
      width: 50px;
      height: 50px;
      background: rgba(6, 214, 160, 0.1);
      color: var(--success);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
      margin: 0 auto;
    }
    .stat-value {
      font-size: 1.8rem;
      font-weight: 800;
      color: var(--dark);
    }
    .stat-label {
      color: var(--gray);
      font-size: 0.95rem;
    }

    /* Certificates Section */
    .section-title {
      font-size: 1.4rem;
      margin: 2rem 0 1.25rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .certificates-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 1.5rem;
    }
    .cert-card {
      background: white;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
      transition: transform 0.25s;
    }
    .cert-card:hover {
      transform: translateY(-4px);
    }
    .cert-thumb {
      width: 100%;
      height: 160px;
      background: linear-gradient(120deg, #4361ee, #3a0ca3);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 3rem;
    }
    .cert-body {
      padding: 1.5rem;
    }
    .cert-title {
      font-size: 1.15rem;
      margin-bottom: 0.5rem;
      color: var(--dark);
    }
    .cert-actions {
      display: flex;
      gap: 0.75rem;
      margin-top: 1rem;
    }
    .btn {
      flex: 1;
      padding: 0.6rem;
      background: var(--light);
      color: var(--primary);
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      text-align: center;
      transition: background 0.2s;
    }
    .btn:hover {
      background: #e9ecef;
    }
    .btn-primary {
      background: var(--primary);
      color: white;
    }
    .btn-primary:hover {
      background: var(--primary-dark);
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 3rem;
      color: var(--gray);
    }
    .empty-state i {
      font-size: 3rem;
      margin-bottom: 1rem;
      color: var(--light-gray);
    }

    /* Footer Note */
    .footer-note {
      margin-top: 3rem;
      text-align: center;
      color: var(--gray);
      font-size: 0.9rem;
    }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
    <a href="../index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
    <div class="profile">
      <div class="avatar"><?= strtoupper(substr($user['username'], 0, 2)) ?></div>
      <div class="profile-name"><?= htmlspecialchars($user['username']) ?></div>
    </div>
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
    <a href="achievements.php" class="nav-item active">
      <i class="fas fa-trophy"></i> Achievements
    </a>
    <a href="#" class="nav-item">
      <i class="fas fa-cog"></i> Settings
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-trophy"></i> My Achievements</h1>
      <p>Celebrate your learning milestones</p>
    </div>

    <!-- Stats Overview -->
    <div class="stats">
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-certificate"></i></div>
        <div class="stat-value"><?= count($certList) ?></div>
        <div class="stat-label">Certificates Earned</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-graduation-cap"></i></div>
        <div class="stat-value"><?= $completedCourses ?></div>
        <div class="stat-label">Courses Completed</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?= $lessonsCompleted ?></div>
        <div class="stat-label">Lessons Finished</div>
      </div>
    </div>

    <!-- Certificates -->
    <h2 class="section-title"><i class="fas fa-certificate"></i> My Certificates</h2>
    <?php if ($certList): ?>
      <div class="certificates-grid">
        <?php foreach ($certList as $cert): ?>
          <div class="cert-card">
            <div class="cert-thumb">
              <i class="fas fa-certificate"></i>
            </div>
            <div class="cert-body">
              <h3 class="cert-title"><?= htmlspecialchars($cert['course_title']) ?></h3>
              <div class="cert-actions">
                <a href="view-certificate.php?course=<?= $cert['course_id'] ?? $cert['cert_id'] ?>" class="btn btn-primary">
                  <i class="fas fa-eye"></i> View
                </a>
                <a href="../<?= htmlspecialchars($cert['certificate_url']) ?>" class="btn" target="_blank">
                  <i class="fas fa-download"></i> Download
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-certificate"></i>
        <h3>No Certificates Yet</h3>
        <p>Complete a course to earn your first certificate!</p>
      </div>
    <?php endif; ?>

    <div class="footer-note">
      Keep learning — your next achievement is just around the corner!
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