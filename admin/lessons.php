<?php
require '../config.php';
requireLogin();

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$course_id = $_GET['course'] ?? '';
$module_id = $_GET['module'] ?? '';
$content_type = $_GET['content_type'] ?? '';
$instructor_id = $_GET['instructor'] ?? '';

// Build query with filters
$query = "
    SELECT 
        l.id,
        l.title,
        l.content_type,
        l.content_url,
        l.order_num,
        l.has_playground,
        l.playground_type,
        l.created_at,
        c.id as course_id,
        c.title as course_title,
        m.id as module_id,
        m.title as module_title,
        u.id as instructor_id,
        u.username as instructor_name,
        (SELECT COUNT(DISTINCT p.user_id) FROM progress p WHERE p.lesson_id = l.id AND p.completed = 1) as students_completed,
        (SELECT AVG(la.total_seconds) FROM lesson_access la WHERE la.lesson_id = l.id) as avg_time_spent
    FROM lessons l
    JOIN courses c ON l.course_id = c.id
    LEFT JOIN modules m ON l.module_id = m.id
    JOIN users u ON c.instructor_id = u.id
    WHERE 1=1
";

$params = [];

// Apply search filter
if (!empty($search)) {
    $query .= " AND (l.title LIKE ? OR l.content_url LIKE ? OR c.title LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Apply course filter
if (!empty($course_id) && is_numeric($course_id)) {
    $query .= " AND l.course_id = ?";
    $params[] = $course_id;
}

// Apply module filter
if (!empty($module_id) && is_numeric($module_id)) {
    $query .= " AND l.module_id = ?";
    $params[] = $module_id;
}

// Apply content type filter
if (!empty($content_type) && in_array($content_type, ['text', 'video', 'pdf'])) {
    $query .= " AND l.content_type = ?";
    $params[] = $content_type;
}

// Apply instructor filter
if (!empty($instructor_id) && is_numeric($instructor_id)) {
    $query .= " AND c.instructor_id = ?";
    $params[] = $instructor_id;
}

// Add sorting
$sort_by = $_GET['sort'] ?? 'order_num';
$sort_order = $_GET['order'] ?? 'asc';
$allowed_sort = ['title', 'order_num', 'created_at', 'content_type', 'students_completed', 'avg_time_spent'];
$sort_by = in_array($sort_by, $allowed_sort) ? $sort_by : 'order_num';
$sort_order = $sort_order === 'asc' ? 'asc' : 'desc';
$query .= " ORDER BY $sort_by $sort_order";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$lessons = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get courses, modules, and instructors for filters
$courses = $pdo->query("
    SELECT c.id, c.title, u.username as instructor
    FROM courses c
    JOIN users u ON c.instructor_id = u.id
    ORDER BY c.title
")->fetchAll(PDO::FETCH_ASSOC);

$modules = $pdo->query("
    SELECT m.id, m.title, c.title as course_title
    FROM modules m
    JOIN courses c ON m.course_id = c.id
    ORDER BY m.title
")->fetchAll(PDO::FETCH_ASSOC);

$instructors = $pdo->query("
    SELECT u.id, u.username, COUNT(c.id) as course_count
    FROM users u
    LEFT JOIN courses c ON u.id = c.instructor_id
    WHERE u.role = 'instructor'
    GROUP BY u.id, u.username
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_lessons = count($lessons);
$text_lessons = count(array_filter($lessons, fn($l) => $l['content_type'] === 'text'));
$video_lessons = count(array_filter($lessons, fn($l) => $l['content_type'] === 'video'));
$pdf_lessons = count(array_filter($lessons, fn($l) => $l['content_type'] === 'pdf'));
$playground_lessons = count(array_filter($lessons, fn($l) => $l['has_playground'] == 1));
$assigned_lessons = count(array_filter($lessons, fn($l) => $l['module_id'] !== null));
$unassigned_lessons = count(array_filter($lessons, fn($l) => $l['module_id'] === null));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Lessons • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    /* ... (same base CSS as modules.php) ... */
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --danger: #ef476f;
      --warning: #ff9e00;
      --info: #118ab2;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --border: #dee2e6;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
      --shadow-light: 0 2px 8px rgba(0,0,0,0.05);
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
      box-shadow: var(--shadow);
      display: flex;
      align-items: center;
      padding: 0 2rem;
      z-index: 1000;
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

    .sidebar {
      width: 260px;
      background: linear-gradient(180deg, var(--dark), #1a1d23);
      color: white;
      padding-top: 70px;
      position: fixed;
      height: 100vh;
      overflow-y: auto;
      transition: transform 0.3s ease;
      z-index: 900;
    }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
    }

    .sidebar-header {
      padding: 1.25rem 1.5rem;
      border-bottom: 1px solid rgba(255,255,255,0.1);
      font-weight: 700;
      background: rgba(0,0,0,0.2);
    }
    .nav-item {
      padding: 0.85rem 1.5rem;
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #adb5bd;
      transition: all 0.2s;
      border-left: 4px solid transparent;
    }
    .nav-item:hover, .nav-item.active {
      background: rgba(255,255,255,0.1);
      color: white;
      border-left-color: var(--primary);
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
      margin-bottom: 0.5rem;
      color: var(--dark);
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .page-subtitle {
      color: var(--gray);
      font-size: 0.95rem;
    }

    /* Stats Cards */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }
    .stat-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow-light);
      text-align: center;
    }
    .stat-value {
      font-size: 2rem;
      font-weight: 700;
      color: var(--primary);
      margin-bottom: 0.5rem;
    }
    .stat-label {
      font-size: 0.9rem;
      color: var(--gray);
    }
    .stat-total .stat-value { color: var(--primary); }
    .stat-text .stat-value { color: var(--info); }
    .stat-video .stat-value { color: var(--danger); }
    .stat-pdf .stat-value { color: var(--warning); }
    .stat-playground .stat-value { color: var(--success); }
    .stat-assigned .stat-value { color: var(--success); }
    .stat-unassigned .stat-value { color: var(--danger); }

    /* Filter Section */
    .filter-section {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }
    .filter-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .filter-title {
      font-size: 1.2rem;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .filter-form {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
    }
    .filter-group {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .filter-group label {
      font-size: 0.9rem;
      font-weight: 600;
      color: var(--dark);
    }
    .filter-group input, .filter-group select {
      padding: 0.75rem;
      border: 1px solid var(--border);
      border-radius: 6px;
      font-size: 0.95rem;
    }
    .filter-actions {
      display: flex;
      gap: 1rem;
      align-items: flex-end;
    }

    /* Lessons Table */
    .lessons-table {
      background: white;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }
    table {
      width: 100%;
      border-collapse: collapse;
    }
    th {
      background: var(--light);
      padding: 1.25rem;
      text-align: left;
      font-weight: 600;
      color: var(--dark);
      font-size: 0.9rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    td {
      padding: 1.25rem;
      border-bottom: 1px solid var(--border);
    }
    tr:last-child td {
      border-bottom: none;
    }
    tr:hover td {
      background: #f8f9fa;
    }

    /* Lesson Info */
    .lesson-info {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .lesson-title {
      font-weight: 600;
      color: var(--dark);
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .lesson-content-preview {
      font-size: 0.9rem;
      color: var(--gray);
      line-height: 1.4;
      max-width: 300px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    .lesson-meta {
      display: flex;
      gap: 1rem;
      font-size: 0.85rem;
      color: var(--gray);
    }
    .meta-item {
      display: flex;
      align-items: center;
      gap: 5px;
    }

    /* Course Info */
    .course-info {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .course-title {
      font-weight: 600;
      color: var(--primary);
    }
    .module-info {
      font-size: 0.9rem;
      color: var(--info);
    }
    .instructor-name {
      font-size: 0.85rem;
      color: var(--gray);
    }

    /* Badges */
    .badge {
      padding: 0.35rem 0.75rem;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }
    .badge-text { background: rgba(17, 138, 178, 0.15); color: var(--info); }
    .badge-video { background: rgba(239, 71, 111, 0.15); color: var(--danger); }
    .badge-pdf { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-playground { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-assigned { background: rgba(67, 97, 238, 0.15); color: var(--primary); }
    .badge-unassigned { background: rgba(108, 117, 125, 0.15); color: var(--gray); }

    /* Progress Bar */
    .progress-container {
      width: 100%;
      background: var(--light);
      border-radius: 4px;
      overflow: hidden;
      height: 8px;
      margin-top: 0.5rem;
    }
    .progress-bar {
      height: 100%;
      background: var(--success);
      border-radius: 4px;
      transition: width 0.3s ease;
    }

    /* Buttons */
    .btn {
      padding: 0.5rem 1rem;
      border-radius: 6px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.85rem;
      border: none;
      transition: all 0.2s;
    }
    .btn:hover {
      transform: translateY(-1px);
    }
    .btn-sm { padding: 0.4rem 0.8rem; font-size: 0.8rem; }
    .btn-primary { background: var(--primary); color: white; }
    .btn-primary:hover { background: var(--primary-dark); }
    .btn-outline { 
      background: transparent; 
      border: 1px solid var(--primary); 
      color: var(--primary); 
    }
    .btn-outline:hover { background: rgba(67, 97, 238, 0.1); }
    .btn-success { background: var(--success); color: white; }
    .btn-danger { background: var(--danger); color: white; }
    .btn-warning { background: var(--warning); color: white; }
    .btn-info { background: var(--info); color: white; }

    /* Actions */
    .actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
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
      opacity: 0.5;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .main {
        padding: 1.5rem;
      }
      .filter-form {
        grid-template-columns: 1fr;
      }
      .lessons-table {
        overflow-x: auto;
      }
      table {
        min-width: 800px;
      }
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 576px) {
      .stats-grid {
        grid-template-columns: 1fr;
      }
      .actions {
        flex-direction: column;
      }
      .btn {
        width: 100%;
        justify-content: center;
      }
    }

    /* Content Type Icons */
    .content-type-icon {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1rem;
    }
    .icon-text { background: rgba(17, 138, 178, 0.1); color: var(--info); }
    .icon-video { background: rgba(239, 71, 111, 0.1); color: var(--danger); }
    .icon-pdf { background: rgba(255, 158, 0, 0.1); color: var(--warning); }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <button class="menu-toggle" id="menuToggle">
      <i class="fas fa-bars"></i>
    </button>
    <a href="../public/index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG Admin
    </a>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Admin Dashboard</div>
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>
    <a href="users.php" class="nav-item">
      <i class="fas fa-users"></i> Manage Users
    </a>
    <a href="courses.php" class="nav-item">
      <i class="fas fa-book"></i> Manage Courses
    </a>
    <a href="modules.php" class="nav-item">
      <i class="fas fa-layer-group"></i> Manage Modules
    </a>
    <a href="lessons.php" class="nav-item active">
      <i class="fas fa-chalkboard"></i> Manage Lessons
    </a>
    <a href="quizzes.php" class="nav-item">
      <i class="fas fa-question-circle"></i> Manage Quizzes
    </a>
    <a href="live-classes.php" class="nav-item">
      <i class="fas fa-video"></i> Live Classes
    </a>
    <a href="payments.php" class="nav-item">
      <i class="fas fa-credit-card"></i> Payments
    </a>
    <a href="certificates.php" class="nav-item">
      <i class="fas fa-certificate"></i> Certificates
    </a>
    <a href="reports.php" class="nav-item">
      <i class="fas fa-chart-line"></i> Reports
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-chalkboard"></i> Manage Lessons</h1>
      <p class="page-subtitle">View and manage all lessons across the platform</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
      <div class="stat-card stat-total">
        <div class="stat-value"><?= $total_lessons ?></div>
        <div class="stat-label">Total Lessons</div>
      </div>
      <div class="stat-card stat-text">
        <div class="stat-value"><?= $text_lessons ?></div>
        <div class="stat-label">Text Lessons</div>
      </div>
      <div class="stat-card stat-video">
        <div class="stat-value"><?= $video_lessons ?></div>
        <div class="stat-label">Video Lessons</div>
      </div>
      <div class="stat-card stat-pdf">
        <div class="stat-value"><?= $pdf_lessons ?></div>
        <div class="stat-label">PDF Lessons</div>
      </div>
      <div class="stat-card stat-playground">
        <div class="stat-value"><?= $playground_lessons ?></div>
        <div class="stat-label">Playground Lessons</div>
      </div>
      <div class="stat-card stat-assigned">
        <div class="stat-value"><?= $assigned_lessons ?></div>
        <div class="stat-label">Assigned to Modules</div>
      </div>
      <div class="stat-card stat-unassigned">
        <div class="stat-value"><?= $unassigned_lessons ?></div>
        <div class="stat-label">Unassigned Lessons</div>
      </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <div class="filter-header">
        <div class="filter-title">
          <i class="fas fa-filter"></i> Filter Lessons
        </div>
        <div>
          <a href="lessons.php" class="btn btn-outline">
            <i class="fas fa-redo"></i> Reset Filters
          </a>
        </div>
      </div>
      
      <form method="get" class="filter-form">
        <div class="filter-group">
          <label for="search">Search</label>
          <input type="text" id="search" name="search" 
                 placeholder="Search by lesson title, content, or course..." 
                 value="<?= htmlspecialchars($search) ?>">
        </div>
        
        <div class="filter-group">
          <label for="course">Course</label>
          <select id="course" name="course">
            <option value="">All Courses</option>
            <?php foreach ($courses as $course): ?>
              <option value="<?= $course['id'] ?>" 
                <?= $course_id == $course['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($course['title']) ?> 
                (<?= htmlspecialchars($course['instructor']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="module">Module</label>
          <select id="module" name="module">
            <option value="">All Modules</option>
            <option value="0" <?= $module_id === '0' ? 'selected' : '' ?>>Unassigned Lessons</option>
            <?php foreach ($modules as $module): ?>
              <option value="<?= $module['id'] ?>" 
                <?= $module_id == $module['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($module['title']) ?> 
                (<?= htmlspecialchars($module['course_title']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="content_type">Content Type</label>
          <select id="content_type" name="content_type">
            <option value="">All Types</option>
            <option value="text" <?= $content_type === 'text' ? 'selected' : '' ?>>Text</option>
            <option value="video" <?= $content_type === 'video' ? 'selected' : '' ?>>Video</option>
            <option value="pdf" <?= $content_type === 'pdf' ? 'selected' : '' ?>>PDF</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="instructor">Instructor</label>
          <select id="instructor" name="instructor">
            <option value="">All Instructors</option>
            <?php foreach ($instructors as $instructor): ?>
              <option value="<?= $instructor['id'] ?>" 
                <?= $instructor_id == $instructor['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($instructor['username']) ?> 
                (<?= $instructor['course_count'] ?> courses)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="sort">Sort By</label>
          <select id="sort" name="sort">
            <option value="order_num" <?= $sort_by === 'order_num' ? 'selected' : '' ?>>Order Number</option>
            <option value="title" <?= $sort_by === 'title' ? 'selected' : '' ?>>Title</option>
            <option value="created_at" <?= $sort_by === 'created_at' ? 'selected' : '' ?>>Date Created</option>
            <option value="content_type" <?= $sort_by === 'content_type' ? 'selected' : '' ?>>Content Type</option>
            <option value="students_completed" <?= $sort_by === 'students_completed' ? 'selected' : '' ?>>Students Completed</option>
            <option value="avg_time_spent" <?= $sort_by === 'avg_time_spent' ? 'selected' : '' ?>>Avg Time Spent</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="order">Order</label>
          <select id="order" name="order">
            <option value="asc" <?= $sort_order === 'asc' ? 'selected' : '' ?>>Ascending</option>
            <option value="desc" <?= $sort_order === 'desc' ? 'selected' : '' ?>>Descending</option>
          </select>
        </div>
        
        <div class="filter-actions">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-search"></i> Apply Filters
          </button>
          <a href="add-lesson.php" class="btn btn-success">
            <i class="fas fa-plus"></i> Add Lesson
          </a>
        </div>
      </form>
    </div>

    <!-- Lessons Table -->
    <div class="lessons-table">
      <?php if (empty($lessons)): ?>
        <div class="empty-state">
          <i class="fas fa-chalkboard"></i>
          <h3>No Lessons Found</h3>
          <p>No lessons match your search criteria.</p>
          <a href="lessons.php" class="btn btn-primary" style="margin-top: 1rem;">
            <i class="fas fa-redo"></i> Clear Filters
          </a>
        </div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Lesson</th>
              <th>Course & Module</th>
              <th>Type & Stats</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($lessons as $lesson): ?>
              <tr>
                <td>
                  <div class="lesson-info">
                    <div class="lesson-title">
                      <div class="content-type-icon icon-<?= $lesson['content_type'] ?>">
                        <?php if ($lesson['content_type'] === 'text'): ?>
                          <i class="fas fa-font"></i>
                        <?php elseif ($lesson['content_type'] === 'video'): ?>
                          <i class="fas fa-video"></i>
                        <?php else: ?>
                          <i class="fas fa-file-pdf"></i>
                        <?php endif; ?>
                      </div>
                      <?= htmlspecialchars($lesson['title']) ?>
                      <span style="font-size: 0.8rem; color: var(--gray);">
                        (Order: <?= $lesson['order_num'] ?>)
                      </span>
                    </div>
                    
                    <div class="lesson-content-preview">
                      <?php 
                        $preview = $lesson['content_url'];
                        if (strlen($preview) > 50) {
                          $preview = substr($preview, 0, 50) . '...';
                        }
                        echo htmlspecialchars($preview);
                      ?>
                    </div>
                    
                    <div class="lesson-meta">
                      <span class="meta-item">
                        <i class="far fa-calendar"></i>
                        Created: <?= date('M j, Y', strtotime($lesson['created_at'])) ?>
                      </span>
                      
                      <?php if ($lesson['has_playground']): ?>
                        <span class="meta-item">
                          <i class="fas fa-code"></i>
                          Playground: <?= ucfirst($lesson['playground_type']) ?>
                        </span>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                
                <td>
                  <div class="course-info">
                    <div class="course-title">
                      <i class="fas fa-book"></i>
                      <?= htmlspecialchars($lesson['course_title']) ?>
                    </div>
                    
                    <?php if ($lesson['module_title']): ?>
                      <div class="module-info">
                        <i class="fas fa-layer-group"></i>
                        Module: <?= htmlspecialchars($lesson['module_title']) ?>
                      </div>
                    <?php else: ?>
                      <div style="color: var(--danger); font-size: 0.9rem;">
                        <i class="fas fa-exclamation-circle"></i> Not assigned to any module
                      </div>
                    <?php endif; ?>
                    
                    <div class="instructor-name">
                      <i class="fas fa-chalkboard-teacher"></i>
                      Instructor: <?= htmlspecialchars($lesson['instructor_name']) ?>
                    </div>
                  </div>
                </td>
                
                <td>
                  <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <span class="badge badge-<?= $lesson['content_type'] ?>">
                      <?php if ($lesson['content_type'] === 'text'): ?>
                        <i class="fas fa-font"></i> Text
                      <?php elseif ($lesson['content_type'] === 'video'): ?>
                        <i class="fas fa-video"></i> Video
                      <?php else: ?>
                        <i class="fas fa-file-pdf"></i> PDF
                      <?php endif; ?>
                    </span>
                    
                    <?php if ($lesson['module_title']): ?>
                      <span class="badge badge-assigned">
                        <i class="fas fa-layer-group"></i> Module Assigned
                      </span>
                    <?php else: ?>
                      <span class="badge badge-unassigned">
                        <i class="fas fa-exclamation-circle"></i> Unassigned
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($lesson['has_playground']): ?>
                      <span class="badge badge-playground">
                        <i class="fas fa-code"></i> Playground
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($lesson['students_completed'] > 0): ?>
                      <div style="margin-top: 0.5rem;">
                        <div style="font-size: 0.85rem; color: var(--gray); margin-bottom: 0.25rem;">
                          <i class="fas fa-users"></i> <?= $lesson['students_completed'] ?> students completed
                        </div>
                        <div class="progress-container">
                          <div class="progress-bar" style="width: <?= min(100, ($lesson['students_completed'] / 100) * 100) ?>%;"></div>
                        </div>
                      </div>
                    <?php endif; ?>
                    
                    <?php if ($lesson['avg_time_spent']): ?>
                      <div style="font-size: 0.85rem; color: var(--info); margin-top: 0.25rem;">
                        <i class="far fa-clock"></i> Avg: <?= gmdate("H:i:s", $lesson['avg_time_spent']) ?> spent
                      </div>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div class="actions">
                    <a href="edit-lesson.php?id=<?= $lesson['id'] ?>" 
                       class="btn btn-sm btn-primary"
                       title="Edit Lesson">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    
                    <a href="preview-lesson.php?id=<?= $lesson['id'] ?>" 
                       target="_blank"
                       class="btn btn-sm btn-outline"
                       title="Preview Lesson">
                      <i class="fas fa-eye"></i> Preview
                    </a>
                    
                    <?php if ($lesson['content_type'] === 'pdf' && $lesson['content_url']): ?>
                      <a href="../<?= htmlspecialchars($lesson['content_url']) ?>" 
                         target="_blank"
                         class="btn btn-sm btn-info"
                         title="View PDF">
                        <i class="fas fa-file-pdf"></i> PDF
                      </a>
                    <?php endif; ?>
                    
                    <button class="btn btn-sm btn-danger"
                            onclick="confirmDelete(<?= $lesson['id'] ?>, '<?= htmlspecialchars(addslashes($lesson['title'])) ?>')"
                            title="Delete Lesson">
                      <i class="fas fa-trash"></i> Delete
                    </button>
                  </div>
                  
                  <div style="margin-top: 0.5rem; display: flex; gap: 0.25rem; flex-wrap: wrap;">
                    <a href="../instructor/manage-lessons.php?course=<?= $lesson['course_id'] ?>&edit=<?= $lesson['id'] ?>" 
                       class="btn btn-sm btn-outline"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-edit"></i> Quick Edit
                    </a>
                    
                    <?php if (!$lesson['module_id']): ?>
                      <a href="../instructor/manage-lessons.php?course=<?= $lesson['course_id'] ?>&edit=<?= $lesson['id'] ?>#module_id" 
                         class="btn btn-sm btn-success"
                         style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                        <i class="fas fa-layer-group"></i> Assign Module
                      </a>
                    <?php endif; ?>
                    
                    <a href="reports.php?lesson=<?= $lesson['id'] ?>" 
                       class="btn btn-sm btn-warning"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-chart-line"></i> Analytics
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Summary -->
    <?php if (!empty($lessons)): ?>
      <div style="background: white; padding: 1rem; border-radius: var(--radius); box-shadow: var(--shadow-light);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
          <div>
            <strong><?= $total_lessons ?></strong> lessons found
            <?php if ($search || $course_id || $module_id || $content_type || $instructor_id): ?>
              <span style="color: var(--gray); font-size: 0.9rem;">
                (filtered from total)
              </span>
            <?php endif; ?>
          </div>
          
          <div style="display: flex; gap: 2rem; font-size: 0.9rem;">
            <div>
              <strong><?= $text_lessons ?></strong> text
              <span style="color: var(--gray);">•</span>
              <strong><?= $video_lessons ?></strong> video
              <span style="color: var(--gray);">•</span>
              <strong><?= $pdf_lessons ?></strong> PDF
            </div>
            
            <div>
              <strong><?= $assigned_lessons ?></strong> assigned
              <span style="color: var(--gray);">•</span>
              <strong><?= $unassigned_lessons ?></strong> unassigned
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </main>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
    <div style="background: white; padding: 2rem; border-radius: var(--radius); max-width: 500px; width: 90%;">
      <div style="margin-bottom: 1.5rem;">
        <h3 style="font-size: 1.3rem; color: var(--danger); display: flex; align-items: center; gap: 10px;">
          <i class="fas fa-exclamation-triangle"></i> Delete Lesson
        </h3>
      </div>
      <div style="margin-bottom: 1.5rem; color: var(--gray);">
        <p>Are you sure you want to delete <strong id="deleteLessonTitle"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This will permanently delete:
        </p>
        <ul style="margin-left: 1.5rem; margin-top: 0.5rem; color: var(--gray); font-size: 0.9rem;">
          <li>Lesson content and files</li>
          <li>Student progress and submissions</li>
          <li>Discussion threads and comments</li>
          <li>Quiz results associated with this lesson</li>
        </ul>
        <?php if ($lesson['content_type'] === 'pdf' && $lesson['content_url']): ?>
          <p style="color: var(--warning); font-size: 0.9rem; margin-top: 0.5rem;">
            <i class="fas fa-file-pdf"></i> PDF file will also be deleted from server
          </p>
        <?php endif; ?>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 1rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone!
        </p>
      </div>
      <div style="display: flex; gap: 1rem; justify-content: flex-end;">
        <form method="post" action="delete-lesson.php" id="deleteForm">
          <input type="hidden" name="lesson_id" id="delete_lesson_id">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
          <button type="submit" class="btn btn-danger">
            <i class="fas fa-trash"></i> Yes, Delete Permanently
          </button>
        </form>
        <button type="button" class="btn btn-outline" onclick="hideDeleteModal()">
          <i class="fas fa-times"></i> Cancel
        </button>
      </div>
    </div>
  </div>

  <script>
    // Mobile sidebar toggle
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.createElement('div');
    overlay.style.cssText = `
      position: fixed; top: 0; left: 0; right: 0; bottom: 0;
      background: rgba(0,0,0,0.5); z-index: 800; display: none;
      cursor: pointer;
    `;
    document.body.appendChild(overlay);

    function toggleSidebar() {
      const isOpen = sidebar.classList.toggle('open');
      overlay.style.display = isOpen ? 'block' : 'none';
      document.body.style.overflow = isOpen ? 'hidden' : '';
    }

    menuToggle.addEventListener('click', toggleSidebar);
    overlay.addEventListener('click', toggleSidebar);

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', (e) => {
      if (window.innerWidth <= 992 && 
          !sidebar.contains(e.target) && 
          e.target !== menuToggle && 
          sidebar.classList.contains('open')) {
        toggleSidebar();
      }
    });

    // Resize handler
    window.addEventListener('resize', () => {
      if (window.innerWidth > 992) {
        sidebar.classList.remove('open');
        overlay.style.display = 'none';
        document.body.style.overflow = '';
      }
    });

    // Delete confirmation modal
    function confirmDelete(lessonId, lessonTitle) {
      document.getElementById('deleteLessonTitle').textContent = lessonTitle;
      document.getElementById('delete_lesson_id').value = lessonId;
      document.getElementById('deleteModal').style.display = 'flex';
    }

    function hideDeleteModal() {
      document.getElementById('deleteModal').style.display = 'none';
    }

    // Close modal when clicking outside
    document.getElementById('deleteModal').addEventListener('click', function(e) {
      if (e.target === this) {
        hideDeleteModal();
      }
    });

    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        hideDeleteModal();
      }
      if (e.key === '/' && e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
        e.preventDefault();
        document.getElementById('search').focus();
      }
    });

    // Auto-submit form when filters change
    const filterSelects = document.querySelectorAll('#course, #module, #content_type, #instructor, #sort, #order');
    filterSelects.forEach(select => {
      select.addEventListener('change', function() {
        if (this.value) {
          this.closest('form').submit();
        }
      });
    });

    // Highlight unassigned lessons
    document.querySelectorAll('tr').forEach(row => {
      const unassignedBadge = row.querySelector('.badge-unassigned');
      if (unassignedBadge) {
        row.style.borderLeft = '4px solid var(--danger)';
        row.style.opacity = '0.9';
      }
    });

    // Update module dropdown based on course selection
    const courseSelect = document.getElementById('course');
    const moduleSelect = document.getElementById('module');
    
    courseSelect.addEventListener('change', function() {
      if (this.value) {
        // In a real implementation, you would fetch modules for this course via AJAX
        // For now, we'll just enable/disable the module filter
        if (this.value) {
          moduleSelect.disabled = false;
        } else {
          moduleSelect.disabled = true;
          moduleSelect.value = '';
        }
      }
    });
  </script>
</body>
</html>