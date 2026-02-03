<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

// Define display categories
$categories = [
    'tech' => 'Technology & IT',
    'business' => 'Business & Finance', 
    'jamb' => 'JAMB/WAEC Prep',
    'design' => 'Design & Creativity',
    'language' => 'Languages',
    'personal' => 'Personal Development'
];

$coursesStmt = $pdo->prepare("
    SELECT 
        c.id,
        c.title,
        c.price,
        CASE c.is_published
            WHEN 1 THEN 'published'
            ELSE 'draft'
        END AS status,
        c.category,
        c.thumbnail,
        c.created_at,
        COUNT(DISTINCT e.id) AS total_enrollments,
        SUM(CASE WHEN e.paid = 1 THEN 1 ELSE 0 END) AS paid_enrollments,
        COALESCE(AVG(qa.score), 0) AS avg_quiz_score
    FROM courses c
    LEFT JOIN enrollments e ON e.course_id = c.id
    LEFT JOIN quizzes q ON q.course_id = c.id
    LEFT JOIN quiz_attempts qa ON qa.quiz_id = q.id
    WHERE c.instructor_id = ?
    GROUP BY c.id, c.title, c.price, c.is_published, c.category, c.thumbnail, c.created_at
    ORDER BY 
        CASE c.is_published
            WHEN 1 THEN 1
            ELSE 2
        END,
        c.created_at DESC
");
$coursesStmt->execute([$user['id']]);
$courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate stats
$totalCourses = count($courses);
$totalEnrollments = 0;
$totalPaid = 0;
$totalRevenue = 0;

foreach ($courses as $course) {
    $totalEnrollments += (int)($course['total_enrollments'] ?? 0);
    $totalPaid += (int)($course['paid_enrollments'] ?? 0);
    $totalRevenue += (float)($course['price'] ?? 0) * (int)($course['paid_enrollments'] ?? 0);
}

// Average quiz score
$avgScores = [];
foreach ($courses as $course) {
    $score = (float)($course['avg_quiz_score'] ?? 0);
    if ($score > 0) $avgScores[] = $score;
}
$overallAvgScore = !empty($avgScores) ? round(array_sum($avgScores)/count($avgScores), 1) : 0;

// Fetch upcoming live classes safely
$upcomingClasses = [];
try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'live_classes'");
    if ($tableCheck->rowCount() > 0) {
        $liveStmt = $pdo->prepare("
            SELECT lc.*, c.title AS course_title
            FROM live_classes lc
            JOIN courses c ON lc.course_id = c.id
            WHERE lc.instructor_id = ? AND lc.start_time > NOW()
            ORDER BY lc.start_time ASC
            LIMIT 5
        ");
        $liveStmt->execute([$user['id']]);
        $upcomingClasses = $liveStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log("Live classes fetch error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Instructor Dashboard • LearnNG</title>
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
      padding: 0 2rem;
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

    /* SIDEBAR */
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
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
    }

    .sidebar-header {
      padding: 1.25rem 1.5rem;
      border-bottom: 1px solid rgba(255,255,255,0.1);
      font-weight: 700;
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
      color: white;
    }

    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
    }
    @media (max-width: 992px) {
      .main { margin-left: 0; }
    }

    /* MOBILE MENU TOGGLE */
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
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .page-title h1 {
      font-size: 1.8rem;
      margin-bottom: 0.25rem;
    }
    .welcome-msg {
      color: var(--gray);
      font-size: 0.95rem;
    }

    .stats-grid {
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
      text-align: center;
      transition: transform 0.2s;
    }
    .stat-card:hover {
      transform: translateY(-5px);
    }
    .stat-value {
      font-size: 2rem;
      font-weight: 700;
      color: var(--primary);
      margin: 0.5rem 0;
    }
    .stat-label {
      font-size: 0.9rem;
      color: var(--gray);
    }
    .stat-revenue .stat-value { color: var(--success); }
    .stat-enrollments .stat-value { color: var(--warning); }
    .stat-score .stat-value { color: var(--danger); }

    /* Live Classes */
    .live-section {
      background: #fff8e6;
      padding: 1.5rem;
      border-radius: var(--radius);
      margin-bottom: 2.5rem;
    }
    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .section-title h2 {
      font-size: 1.4rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .live-class {
      background: white;
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      transition: transform 0.2s;
    }
    .live-class:hover {
      transform: translateX(5px);
    }
    .live-info h4 {
      margin-bottom: 0.25rem;
      color: var(--dark);
    }
    .live-time {
      font-size: 0.9rem;
      color: var(--gray);
    }
    .btn-live {
      background: var(--warning);
      color: var(--dark);
      border: none;
      padding: 0.5rem 1rem;
      border-radius: 6px;
      font-weight: 600;
      text-decoration: none;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      gap: 6px;
      transition: background 0.2s;
    }
    .btn-live:hover {
      background: #e68a00;
    }

    .btn {
      padding: 0.5rem 1rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 6px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.9rem;
      transition: background 0.2s;
    }
    .btn:hover {
      background: var(--primary-dark);
    }
    .btn-primary {
      background: var(--primary);
      color: white;
    }
    .btn-secondary {
      background: var(--gray);
    }
    .btn-secondary:hover {
      background: #5a6268;
    }
    .btn-success {
      background: var(--success);
    }
    .btn-success:hover {
      background: #05c592;
    }
    .btn-danger {
      background: var(--danger);
    }
    .btn-danger:hover {
      background: #d32f2f;
    }
    .btn-sm {
      padding: 0.4rem 0.75rem;
      font-size: 0.85rem;
    }
    .empty-state {
      text-align: center;
      padding: 3rem;
      color: var(--gray);
      background: white;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }

    /* Responsive Table */
    .table-responsive {
      overflow-x: auto;
      margin-bottom: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }
    .courses-table {
      width: 100%;
      background: white;
      border-collapse: collapse;
      min-width: 700px;
    }
    .courses-table th,
    .courses-table td {
      padding: 1rem;
      text-align: left;
      border-bottom: 1px solid var(--border);
    }
    .courses-table th {
      background: var(--light);
      font-weight: 600;
      color: var(--dark);
      position: sticky;
      top: 0;
    }
    .courses-table tr:last-child td {
      border-bottom: none;
    }
    .courses-table tr:hover {
      background: #f8f9fa;
    }
    .actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    /* Course Status Badge */
    .status-badge {
      padding: 0.25rem 0.75rem;
      border-radius: 50px;
      font-size: 0.85rem;
      font-weight: 600;
      display: inline-block;
    }
    .status-draft {
      background: #fff3cd;
      color: #856404;
    }
    .status-published {
      background: #d4edda;
      color: #155724;
    }
    .status-archived {
      background: #f8d7da;
      color: #721c24;
    }

    /* Mobile Cards */
    .mobile-cards {
      display: none;
      flex-direction: column;
      gap: 1.5rem;
    }
    .course-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      border-left: 4px solid var(--primary);
    }
    .course-card.draft {
      border-left-color: var(--warning);
    }
    .course-card.archived {
      border-left-color: var(--gray);
      opacity: 0.8;
    }
    .course-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 1rem;
    }
    .course-title {
      font-size: 1.1rem;
      font-weight: 600;
      color: var(--dark);
      margin-bottom: 0.5rem;
    }
    .course-category {
      font-size: 0.85rem;
      color: var(--gray);
      margin-bottom: 0.5rem;
    }
    .course-detail {
      display: flex;
      justify-content: space-between;
      margin: 0.75rem 0;
      font-size: 0.95rem;
    }
    .label {
      font-weight: 600;
      color: var(--gray);
    }
    .value {
      font-weight: 600;
      color: var(--primary);
    }
    .course-actions {
      display: flex;
      gap: 0.5rem;
      margin-top: 1rem;
      flex-wrap: wrap;
    }

    @media (max-width: 768px) {
      .table-responsive { display: none; }
      .mobile-cards { display: flex; }
    }

    @media (max-width: 600px) {
      .navbar { padding: 0 1rem; }
      .main { padding: 1.5rem; }
      .page-header { flex-direction: column; }
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
      }
      .stat-card {
        padding: 1rem;
      }
      .stat-value {
        font-size: 1.5rem;
      }
    }

    @media (max-width: 480px) {
      .stats-grid {
        grid-template-columns: 1fr;
      }
    }

    /* Quick Actions */
    .quick-actions {
      display: flex;
      gap: 1rem;
      margin-bottom: 2rem;
      flex-wrap: wrap;
    }

    /* Filter Tabs */
    .filter-tabs {
      display: flex;
      gap: 0.5rem;
      margin-bottom: 1.5rem;
      border-bottom: 1px solid var(--border);
      padding-bottom: 0.5rem;
    }
    .filter-tab {
      padding: 0.5rem 1rem;
      background: none;
      border: none;
      color: var(--gray);
      font-weight: 600;
      cursor: pointer;
      border-radius: 6px;
      transition: all 0.2s;
    }
    .filter-tab:hover {
      background: var(--light);
    }
    .filter-tab.active {
      background: var(--primary);
      color: white;
    }

    /* Course Thumbnail */
    .course-thumb {
      width: 60px;
      height: 40px;
      border-radius: 6px;
      object-fit: cover;
      background: linear-gradient(120deg, #4361ee, #3a0ca3);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 1.2rem;
    }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <button class="menu-toggle" id="menuToggle">☰</button>
    <a href="../index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Instructor Dashboard</div>
    <a href="dashboard.php" class="nav-item active">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="create-course.php" class="nav-item">
      <i class="fas fa-plus-circle"></i> Create Course
    </a>
    <a href="manage-lessons.php?course=all" class="nav-item">
      <i class="fas fa-book"></i> Manage Lessons
    </a>
    <a href="quizzes.php?course=all" class="nav-item">
      <i class="fas fa-question-circle"></i> Manage Quizzes
    </a>
    <a href="schedule-live.php" class="nav-item">
      <i class="fas fa-video"></i> Schedule Live Class
    </a>
    <a href="enrollments.php" class="nav-item">
      <i class="fas fa-users"></i> Enrollments
    </a>
    <a href="earnings.php" class="nav-item">
      <i class="fas fa-chart-line"></i> Earnings
    </a>
    <div style="margin-top: 2rem; padding: 0 1.5rem;">
      <a href="../logout.php" class="nav-item" style="background: rgba(239, 71, 111, 0.2); color: white;">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </div>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <!-- Session Messages -->
    <?php if (isset($_SESSION['success'])): ?>
      <div style="background: #d4edda; color: #155724; padding: 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-check-circle"></i> 
        <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
      </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
      <div style="background: #f8d7da; color: #721c24; padding: 1rem; border-radius: var(--radius); margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-exclamation-circle"></i> 
        <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>

    <div class="page-header">
      <div class="page-title">
        <h1>Welcome Back, <?= htmlspecialchars($user['username'] ?? $user['full_name'] ?? 'Instructor') ?>!</h1>
        <p class="welcome-msg">Manage your courses and track student progress</p>
      </div>
      <a href="create-course.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> New Course
      </a>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
      <a href="create-course.php" class="btn">
        <i class="fas fa-plus-circle"></i> Create Course
      </a>
      <a href="schedule-live.php" class="btn btn-secondary">
        <i class="fas fa-video"></i> Schedule Live
      </a>
      <a href="enrollments.php" class="btn btn-success">
        <i class="fas fa-users"></i> View Enrollments
      </a>
      <a href="earnings.php" class="btn" style="background: var(--warning);">
        <i class="fas fa-chart-line"></i> View Earnings
      </a>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-value"><?= $totalCourses ?></div>
        <div class="stat-label">Total Courses</div>
      </div>
      <div class="stat-card stat-enrollments">
        <div class="stat-value"><?= $totalEnrollments ?></div>
        <div class="stat-label">Total Enrollments</div>
      </div>
      <div class="stat-card stat-revenue">
        <div class="stat-value">₦<?= number_format($totalRevenue, 2) ?></div>
        <div class="stat-label">Total Revenue</div>
      </div>
      <div class="stat-card stat-score">
        <div class="stat-value"><?= $overallAvgScore ?>%</div>
        <div class="stat-label">Avg Quiz Score</div>
      </div>
    </div>

    <!-- Live Classes -->
    <?php if ($upcomingClasses): ?>
      <div class="live-section">
        <div class="section-header">
          <div class="section-title">
            <h2><i class="fas fa-video"></i> Upcoming Live Classes</h2>
          </div>
          <span><?= count($upcomingClasses) ?> class(es)</span>
        </div>
        <?php foreach ($upcomingClasses as $class): ?>
          <div class="live-class">
            <div class="live-info">
              <h4><?= htmlspecialchars($class['title'] ?? 'Untitled Class') ?></h4>
              <div class="live-time">
                <?= date('M j, Y g:i A', strtotime($class['start_time'] ?? 'now')) ?> (WAT) • 
                <?= $class['duration_minutes'] ?? 60 ?> mins
              </div>
              <small><?= htmlspecialchars($class['course_title'] ?? 'Unknown Course') ?></small>
            </div>
            <a href="live-class.php?class=<?= $class['id'] ?>" class="btn-live">
              <i class="fas fa-video"></i> Join
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <!-- Courses -->
    <div class="section-header">
      <div class="section-title">
        <h2>Your Courses</h2>
      </div>
      <span><?= $totalCourses ?> course(s)</span>
    </div>

    <!-- Filter Tabs -->
    <?php 
    $publishedCount = 0;
    $draftCount = 0;
    $archivedCount = 0;
    
    foreach ($courses as $course) {
        $status = $course['status'] ?? 'draft';
        if ($status === 'published') $publishedCount++;
        if ($status === 'draft') $draftCount++;
        if ($status === 'archived') $archivedCount++;
    }
    ?>
    <div class="filter-tabs">
      <button class="filter-tab active" onclick="filterCourses('all')">All (<?= $totalCourses ?>)</button>
      <button class="filter-tab" onclick="filterCourses('published')">Published (<?= $publishedCount ?>)</button>
      <button class="filter-tab" onclick="filterCourses('draft')">Draft (<?= $draftCount ?>)</button>
      <button class="filter-tab" onclick="filterCourses('archived')">Archived (<?= $archivedCount ?>)</button>
    </div>

    <?php if ($courses): ?>
      <!-- Desktop Table -->
      <div class="table-responsive">
        <table class="courses-table">
          <thead>
            <tr>
              <th>Course</th>
              <th>Category</th>
              <th>Price</th>
              <th>Enrollments</th>
              <th>Status</th>
              <th>Score</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($courses as $course): 
              $course_price = (float)($course['price'] ?? 0);
              $total_enrollments = (int)($course['total_enrollments'] ?? 0);
              $paid_enrollments = (int)($course['paid_enrollments'] ?? 0);
              $avg_score = (float)($course['avg_quiz_score'] ?? 0);
              $course_status = $course['status'] ?? 'draft';
              $course_category = $categories[$course['category'] ?? 'tech'] ?? 'Technology & IT';
            ?>
              <tr class="course-row" data-status="<?= $course_status ?>">
                <td>
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <?php if (!empty($course['thumbnail'])): ?>
                      <img src="../<?= htmlspecialchars($course['thumbnail']) ?>" 
                           alt="Thumbnail" 
                           class="course-thumb"
                           onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                      <div class="course-thumb" style="display: none;">
                        <i class="fas fa-graduation-cap"></i>
                      </div>
                    <?php else: ?>
                      <div class="course-thumb">
                        <i class="fas fa-graduation-cap"></i>
                      </div>
                    <?php endif; ?>
                    <div>
                      <strong><?= htmlspecialchars($course['title']) ?></strong><br>
                      <small>Created: <?= date('M j, Y', strtotime($course['created_at'])) ?></small>
                    </div>
                  </div>
                </td>
                <td>
                  <small><?= htmlspecialchars($course_category) ?></small>
                </td>
                <td>₦<?= number_format($course_price, 2) ?></td>
                <td>
                  <div style="font-size: 0.9rem;">
                    <div>Total: <strong><?= $total_enrollments ?></strong></div>
                    <div>Paid: <strong><?= $paid_enrollments ?></strong></div>
                  </div>
                </td>
                <td>
                  <span class="status-badge status-<?= $course_status ?>">
                    <?= ucfirst($course_status) ?>
                  </span>
                </td>
                <td>
                  <?php if ($avg_score > 0): ?>
                    <strong><?= round($avg_score) ?>%</strong>
                  <?php else: ?>
                    <span style="color: var(--gray);">N/A</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="actions">
                    <a href="manage-lessons.php?course=<?= $course['id'] ?>" class="btn btn-sm" title="Manage Lessons">
                      <i class="fas fa-book"></i>
                    </a>
                    <a href="edit-course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-success" title="Edit Course">
                      <i class="fas fa-edit"></i>
                    </a>
                    <a href="../course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-secondary" title="View Course" target="_blank">
                      <i class="fas fa-eye"></i>
                    </a>
                    <a href="enrollments.php?course=<?= $course['id'] ?>" class="btn btn-sm" title="View Enrollments">
                      <i class="fas fa-users"></i>
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Mobile Cards -->
      <div class="mobile-cards">
        <?php foreach ($courses as $course): 
          $course_price = (float)($course['price'] ?? 0);
          $total_enrollments = (int)($course['total_enrollments'] ?? 0);
          $paid_enrollments = (int)($course['paid_enrollments'] ?? 0);
          $avg_score = (float)($course['avg_quiz_score'] ?? 0);
          $course_status = $course['status'] ?? 'draft';
          $course_category = $categories[$course['category'] ?? 'tech'] ?? 'Technology & IT';
        ?>
          <div class="course-card <?= $course_status ?>" data-status="<?= $course_status ?>">
            <div class="course-header">
              <div>
                <div class="course-title"><?= htmlspecialchars($course['title']) ?></div>
                <div class="course-category"><?= htmlspecialchars($course_category) ?></div>
                <span class="status-badge status-<?= $course_status ?>">
                  <?= ucfirst($course_status) ?>
                </span>
              </div>
              <small><?= date('M j, Y', strtotime($course['created_at'])) ?></small>
            </div>
            
            <div class="course-detail">
              <span class="label">Price:</span>
              <span class="value">₦<?= number_format($course_price, 2) ?></span>
            </div>
            <div class="course-detail">
              <span class="label">Enrollments:</span>
              <span class="value"><?= $total_enrollments ?> (<?= $paid_enrollments ?> paid)</span>
            </div>
            <div class="course-detail">
              <span class="label">Avg Score:</span>
              <span class="value">
                <?php if ($avg_score > 0): ?>
                  <?= round($avg_score) ?>%
                <?php else: ?>
                  N/A
                <?php endif; ?>
              </span>
            </div>
            
            <div class="course-actions">
              <a href="manage-lessons.php?course=<?= $course['id'] ?>" class="btn btn-sm">
                <i class="fas fa-book"></i> Lessons
              </a>
              <a href="edit-course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-success">
                <i class="fas fa-edit"></i> Edit
              </a>
              <a href="../course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-secondary" target="_blank">
                <i class="fas fa-eye"></i> View
              </a>
              <a href="enrollments.php?course=<?= $course['id'] ?>" class="btn btn-sm">
                <i class="fas fa-users"></i> Students
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-book-open" style="font-size:3rem; margin-bottom:1rem; color: var(--gray);"></i>
        <h3>No Courses Yet</h3>
        <p>Create your first course to get started.</p>
        <a href="create-course.php" class="btn btn-primary" style="margin-top:1rem;">
          <i class="fas fa-plus"></i> Create Course
        </a>
      </div>
    <?php endif; ?>
  </main>

  <!-- SIDEBAR TOGGLE SCRIPT -->
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const menuToggle = document.getElementById('menuToggle');
      const sidebar = document.getElementById('sidebar');
      
      if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', () => {
          sidebar.classList.toggle('open');
        });
        
        // Close sidebar when clicking outside (mobile)
        document.addEventListener('click', function(e) {
          if (window.innerWidth <= 992 && 
              !sidebar.contains(e.target) && 
              e.target !== menuToggle) {
            sidebar.classList.remove('open');
          }
        });
      }

      // Handle image loading errors
      document.querySelectorAll('img.course-thumb').forEach(img => {
        img.addEventListener('error', function() {
          this.style.display = 'none';
          const fallback = this.nextElementSibling;
          if (fallback && fallback.classList.contains('course-thumb')) {
            fallback.style.display = 'flex';
          }
        });
      });
    });

    // Course filtering function
    function filterCourses(status) {
      // Update active tab
      document.querySelectorAll('.filter-tab').forEach(tab => {
        tab.classList.remove('active');
      });
      event.target.classList.add('active');
      
      // Filter table rows
      const rows = document.querySelectorAll('.course-row, .mobile-cards .course-card');
      rows.forEach(row => {
        if (status === 'all' || row.getAttribute('data-status') === status) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });
    }

    // Show delete confirmation
    function confirmDelete(courseId, courseTitle) {
      if (confirm(`Are you sure you want to delete "${courseTitle}"?\n\nThis action cannot be undone and will delete all course content, lessons, and student data.`)) {
        window.location.href = `delete-course.php?id=${courseId}`;
      }
    }
  </script>
</body>
</html>