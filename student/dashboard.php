<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

try {
    // Fix 1: Add this line to disable ONLY_FULL_GROUP_BY temporarily
    $pdo->exec("SET SESSION sql_mode = (SELECT REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', ''))");
    
    // Fix 2: Modified query with proper aggregation
    $stmt = $pdo->prepare("
        SELECT 
            c.id,
            c.title,
            c.description,
            c.price,
            c.thumbnail,
            u.username AS instructor,
            e.paid,
            e.enrolled_at,
            (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) as total_lessons,
            (SELECT COUNT(*) FROM progress p 
             JOIN lessons l ON p.lesson_id = l.id 
             WHERE p.user_id = ? AND l.course_id = c.id AND p.completed = 1) as completed_lessons
        FROM enrollments e
        JOIN courses c ON e.course_id = c.id
        JOIN users u ON c.instructor_id = u.id
        WHERE e.user_id = ?
        ORDER BY e.enrolled_at DESC
    ");
    $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
    $enrolled_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate stats
    $total_courses = count($enrolled_courses);
    $total_lessons = 0;
    $total_completed = 0;
    
    foreach ($enrolled_courses as $course) {
        $total_lessons += $course['total_lessons'];
        $total_completed += $course['completed_lessons'];
    }
    
    $overall_progress = $total_lessons > 0 ? round(($total_completed / $total_lessons) * 100) : 0;
    
} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $enrolled_courses = [];
    $total_courses = 0;
    $total_lessons = 0;
    $total_completed = 0;
    $overall_progress = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Dashboard • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --danger: #ef476f;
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

    /* Dashboard Header */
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
    }
    .stat-icon {
      width: 50px;
      height: 50px;
      background: rgba(67, 97, 238, 0.1);
      color: var(--primary);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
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

    /* Courses Section */
    .section-title {
      font-size: 1.4rem;
      margin: 2rem 0 1.25rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .courses-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 1.5rem;
    }
    .course-card {
      background: white;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
      transition: transform 0.25s;
    }
    .course-card:hover {
      transform: translateY(-4px);
    }
    
    .course-header {
      height: 150px;
      background: linear-gradient(135deg, #4361ee, #3a56d4);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      position: relative;
      overflow: hidden;
    }
    
    .course-header img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    
    .course-header .placeholder {
      font-size: 2.5rem;
    }
    
    .course-body {
      padding: 1.5rem;
    }
    .course-title {
      font-size: 1.15rem;
      margin-bottom: 0.5rem;
      color: var(--dark);
    }
    .course-meta {
      display: flex;
      justify-content: space-between;
      color: var(--gray);
      font-size: 0.9rem;
      margin: 0.5rem 0;
    }
    .status-badge {
      font-size: 0.85rem;
      padding: 0.25rem 0.6rem;
      border-radius: 50px;
      font-weight: 600;
    }
    .status-paid {
      background: rgba(6, 214, 160, 0.15);
      color: #06d6a0;
    }
    .status-pending {
      background: rgba(255, 158, 0, 0.15);
      color: #ff9e00;
    }
    .progress-bar {
      height: 6px;
      background: #e9ecef;
      border-radius: 3px;
      margin: 0.75rem 0;
      overflow: hidden;
    }
    .progress-fill {
      height: 100%;
      background: var(--primary);
      border-radius: 3px;
    }
    .view-btn {
      display: block;
      width: 100%;
      text-align: center;
      padding: 0.6rem;
      background: var(--light);
      color: var(--primary);
      text-decoration: none;
      border-radius: 8px;
      font-weight: 600;
      margin-top: 0.75rem;
      transition: background 0.2s;
    }
    .view-btn:hover {
      background: #e9ecef;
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
      <div class="avatar"><?= strtoupper(substr($user['username'] ?? 'GU', 0, 2)) ?></div>
      <div class="profile-name"><?= htmlspecialchars($user['username'] ?? 'Guest') ?></div>
    </div>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Student Dashboard</div>
    <a href="dashboard.php" class="nav-item active">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="enrolled-courses.php" class="nav-item">
      <i class="fas fa-book"></i> My Courses
    </a>
    <a href="live-class.php" class="nav-item">
      <i class="fas fa-tv"></i> Live Class
    </a>
    <a href="achievements.php" class="nav-item">
      <i class="fas fa-trophy"></i> Achievements
    </a>
    <a href="profile.php" class="nav-item">
      <i class="fas fa-cog"></i> Settings
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1>Welcome back, <?= htmlspecialchars($user['username'] ?? 'Student') ?>!</h1>
      <p>Continue your learning journey</p>
    </div>

    <!-- Stats Overview -->
    <div class="stats">
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-book"></i></div>
        <div class="stat-value"><?= $total_courses ?></div>
        <div class="stat-label">Enrolled Courses</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
        <div class="stat-value"><?= $overall_progress ?>%</div>
        <div class="stat-label">Overall Progress</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fas fa-graduation-cap"></i></div>
        <div class="stat-value"><?= $total_completed ?>/<?= $total_lessons ?></div>
        <div class="stat-label">Lessons Completed</div>
      </div>
    </div>

    <!-- Enrolled Courses -->
    <h2 class="section-title"><i class="fas fa-book-open"></i> My Courses</h2>
    <?php if ($enrolled_courses && count($enrolled_courses) > 0): ?>
      <div class="courses-grid">
        <?php foreach ($enrolled_courses as $course): ?>
          <?php
          $progressPercent = $course['total_lessons'] > 0 ? 
              round(($course['completed_lessons'] / $course['total_lessons']) * 100) : 0;
          ?>
          <div class="course-card">
            <div class="course-header">
              <?php if (!empty($course['thumbnail'])): ?>
                <img src="../<?= htmlspecialchars($course['thumbnail']) ?>" alt="<?= htmlspecialchars($course['title']) ?>">
              <?php else: ?>
                <div class="placeholder">
                  <i class="fas fa-graduation-cap"></i>
                </div>
              <?php endif; ?>
            </div>
            
            <div class="course-body">
              <h3 class="course-title"><?= htmlspecialchars($course['title']) ?></h3>
              <div class="course-meta">
                <span><?= htmlspecialchars($course['instructor']) ?></span>
                <span class="status-badge <?= $course['paid'] ? 'status-paid' : 'status-pending' ?>">
                  <?= $course['paid'] ? 'Paid' : 'Payment Pending' ?>
                </span>
              </div>
              
              <div style="margin: 0.75rem 0;">
                <div style="display:flex; justify-content:space-between; font-size:0.85rem; color:var(--gray);">
                  <span>Progress</span>
                  <span><?= $course['completed_lessons'] ?>/<?= $course['total_lessons'] ?></span>
                </div>
                <div class="progress-bar">
                  <div class="progress-fill" style="width: <?= $progressPercent ?>%;"></div>
                </div>
              </div>

              <?php if ($course['paid']): ?>
                <a href="lessons.php?course=<?= $course['id'] ?>" class="view-btn">
                  <?= $progressPercent > 0 ? 'Continue Learning' : 'Start Course' ?>
                </a>
              <?php else: ?>
                <a href="checkout.php?course_id=<?= $course['id'] ?>" class="view-btn" style="background:var(--warning);color:var(--dark);">
                  Complete Payment (₦<?= number_format($course['price'], 2) ?>)
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-book-open"></i>
        <h3>You haven't enrolled in any courses yet</h3>
        <p>Visit the <a href="../courses.php" style="color:var(--primary);">course catalog</a> to get started!</p>
      </div>
    <?php endif; ?>

    <div class="footer-note">
      Need help? Contact support@learng.ng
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
    
    // Auto-hide success messages
    setTimeout(() => {
      const messages = document.querySelectorAll('.alert');
      messages.forEach(msg => {
        msg.style.opacity = '0';
        setTimeout(() => msg.remove(), 500);
      });
    }, 3000);
  </script>
</body>
</html>