<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

// Fetch enrolled courses
$stmt = $pdo->prepare("
    SELECT 
        c.id, 
        c.title, 
        c.description, 
        c.price, 
        u.username AS instructor,
        e.paid
    FROM enrollments e
    JOIN courses c ON e.course_id = c.id
    JOIN users u ON c.instructor_id = u.id
    WHERE e.user_id = ?
    ORDER BY e.enrolled_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$enrolled_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>My Courses • LearnNG</title>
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
      --border: #dee2e6;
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
    .menu-toggle {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--dark);
      cursor: pointer;
      margin-right: 1rem;
    }

    .sidebar {
      width: 260px;
      background: var(--dark);
      color: white;
      padding-top: 70px;
      position: fixed;
      height: 100vh;
      overflow-y: auto;
      transition: transform 0.3s ease;
      z-index: 90;
    }
    .sidebar-header {
      padding: 1.25rem 1.5rem;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .nav-item {
      padding: 0.85rem 1.5rem;
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #adb5bd;
      transition: background 0.2s;
    }
    .nav-item:hover, .nav-item.active {
      background: rgba(255,255,255,0.1);
    }

    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
    }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
      .main { margin-left: 0; }
      .menu-toggle { display: block; }
    }

    .page-header h1 {
      font-size: 1.8rem;
      margin-bottom: 0.25rem;
    }
    .page-header p {
      color: var(--gray);
      margin-bottom: 1.5rem;
    }

    .courses-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 1.8rem;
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
    .course-body {
      padding: 1.5rem;
    }
    .course-title {
      font-size: 1.25rem;
      margin-bottom: 0.5rem;
      color: var(--dark);
    }
    .course-desc {
      color: var(--gray);
      font-size: 0.95rem;
      margin-bottom: 1rem;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .course-meta {
      display: flex;
      justify-content: space-between;
      color: var(--gray);
      font-size: 0.9rem;
      margin-bottom: 1rem;
    }
    .instructor {
      font-weight: 600;
      color: var(--primary);
    }
    .status-badge {
      font-size: 0.85rem;
      padding: 0.25rem 0.6rem;
      border-radius: 50px;
      font-weight: 600;
    }
    .status-paid { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .status-pending { background: rgba(255, 158, 0, 0.15); color: var(--warning); }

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
    .progress-label {
      font-size: 0.85rem;
      color: var(--gray);
      margin-bottom: 1rem;
    }

    .action-btn {
      display: block;
      width: 100%;
      text-align: center;
      padding: 0.65rem;
      border-radius: 8px;
      font-weight: 600;
      text-decoration: none;
      margin-top: 0.5rem;
      transition: background 0.2s;
    }
    .btn-continue { background: var(--light); color: var(--primary); }
    .btn-continue:hover { background: #e9ecef; }
    .btn-pay { background: var(--warning); color: var(--dark); }
    .btn-pay:hover { background: #e68f00; }
    .btn-certificate { background: var(--success); color: white; }
    .btn-certificate:hover { background: #05c18f; }
    .btn-quiz { background: var(--primary); color: white; }
    .btn-quiz:hover { background: var(--primary-dark); }

    .empty-state {
      text-align: center;
      padding: 4rem 2rem;
      color: var(--gray);
    }
    .empty-state i {
      font-size: 4rem;
      margin-bottom: 1.5rem;
      color: #e9ecef;
    }

    @media (max-width: 600px) {
      .navbar { padding: 0 1rem; }
      .main { padding: 1.5rem; }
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
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Student Dashboard</div>
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="enrolled-courses.php" class="nav-item active">
      <i class="fas fa-book"></i> My Courses
    </a>
    <a href="achievements.php" class="nav-item">
      <i class="fas fa-trophy"></i> Achievements
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-book"></i> My Enrolled Courses</h1>
      <p>All your courses in one place</p>
    </div>

    <?php if ($enrolled_courses): ?>
      <div class="courses-grid">
        <?php foreach ($enrolled_courses as $course): ?>
          <?php
          // Calculate progress
          $totalLessons = 0;
          $completedLessons = 0;
          $progressPercent = 0;
          
          $lessonCount = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE course_id = ?");
          $lessonCount->execute([$course['id']]);
          $totalLessons = (int)$lessonCount->fetchColumn();
          
          if ($totalLessons > 0) {
              $compCount = $pdo->prepare("
                  SELECT COUNT(*) 
                  FROM progress p
                  JOIN lessons l ON p.lesson_id = l.id
                  WHERE p.user_id = ? AND l.course_id = ? AND p.completed = 1
              ");
              $compCount->execute([$_SESSION['user_id'], $course['id']]);
              $completedLessons = (int)$compCount->fetchColumn();
              $progressPercent = round(($completedLessons / $totalLessons) * 100);
          }
          
          // Check for certificate
          $certExists = false;
          if ($totalLessons > 0 && $progressPercent == 100) {
              $certCheck = $pdo->prepare("SELECT id FROM certificates WHERE user_id = ? AND course_id = ?");
              $certCheck->execute([$_SESSION['user_id'], $course['id']]);
              $certExists = (bool)$certCheck->fetch();
          }
          
          // Check for quizzes
          $hasQuiz = false;
          $quizId = null;
          if ($totalLessons > 0) {
              $quizCheck = $pdo->prepare("
                  SELECT id FROM quizzes 
                  WHERE course_id = ? 
                  LIMIT 1
              ");
              $quizCheck->execute([$course['id']]);
              $quizRow = $quizCheck->fetch();
              if ($quizRow) {
                  $hasQuiz = true;
                  $quizId = $quizRow['id'];
              }
          }
          ?>

          <div class="course-card">
            <div class="course-body">
              <h3 class="course-title"><?= htmlspecialchars($course['title']) ?></h3>
              <p class="course-desc"><?= nl2br(htmlspecialchars(substr($course['description'], 0, 150))) ?>...</p>
              
              <div class="course-meta">
                <span class="instructor"><?= htmlspecialchars($course['instructor']) ?></span>
                <span class="status-badge <?= $course['paid'] ? 'status-paid' : 'status-pending' ?>">
                  <?= $course['paid'] ? 'Paid' : 'Payment Pending' ?>
                </span>
              </div>

              <?php if ($course['paid'] && $totalLessons > 0): ?>
                <div class="progress-label">
                  Progress: <?= $completedLessons ?>/<?= $totalLessons ?> lessons
                </div>
                <div class="progress-bar">
                  <div class="progress-fill" style="width: <?= $progressPercent ?>%;"></div>
                </div>
              <?php endif; ?>

              <?php if (!$course['paid']): ?>
                <a href="checkout.php?course_id=<?= $course['id'] ?>" class="action-btn btn-pay">
                  <i class="fas fa-lock"></i> Complete Payment (₦<?= number_format($course['price'], 2) ?>)
                </a>
              <?php elseif ($certExists): ?>
                <a href="view-certificate.php?course=<?= $course['id'] ?>" class="action-btn btn-certificate">
                  <i class="fas fa-certificate"></i> View Certificate
                </a>
              <?php else: ?>
                <a href="course.php?course=<?= $course['id'] ?>" class="action-btn btn-continue">
                  <i class="fas fa-play-circle"></i> <?= $progressPercent > 0 ? 'Continue Learning' : 'Start Course' ?>
                </a>
                
                <?php if ($hasQuiz): ?>
                  <a href="take-quiz.php?quiz=<?= $quizId ?>" class="action-btn btn-quiz" style="margin-top:0.5rem;">
                    <i class="fas fa-question-circle"></i> Take Quiz
                  </a>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-book-open"></i>
        <h3>No Enrolled Courses Yet</h3>
        <p>Visit the <a href="../public/index.php" style="color:var(--primary);">course catalog</a> to get started!</p>
      </div>
    <?php endif; ?>
  </main>

  <script>
    function toggleSidebar() {
      document.getElementById('sidebar').classList.toggle('open');
    }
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