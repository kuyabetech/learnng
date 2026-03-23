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
$instructor_id = $_GET['instructor'] ?? '';
$has_lessons = $_GET['has_lessons'] ?? '';

// Build query with filters
$query = "
    SELECT 
        m.id,
        m.title,
        m.description,
        m.sort_order,
        m.created_at,
        c.id as course_id,
        c.title as course_title,
        c.price as course_price,
        u.id as instructor_id,
        u.username as instructor_name,
        (SELECT COUNT(*) FROM lessons WHERE module_id = m.id) as lesson_count,
        (SELECT COUNT(DISTINCT p.user_id) FROM progress p JOIN lessons l ON p.lesson_id = l.id WHERE l.module_id = m.id AND p.completed = 1) as students_completed
    FROM modules m
    JOIN courses c ON m.course_id = c.id
    JOIN users u ON c.instructor_id = u.id
    WHERE 1=1
";

$params = [];

// Apply search filter
if (!empty($search)) {
    $query .= " AND (m.title LIKE ? OR m.description LIKE ? OR c.title LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Apply course filter
if (!empty($course_id) && is_numeric($course_id)) {
    $query .= " AND m.course_id = ?";
    $params[] = $course_id;
}

// Apply instructor filter
if (!empty($instructor_id) && is_numeric($instructor_id)) {
    $query .= " AND c.instructor_id = ?";
    $params[] = $instructor_id;
}

// Apply lessons filter
if ($has_lessons === 'yes') {
    $query .= " AND (SELECT COUNT(*) FROM lessons WHERE module_id = m.id) > 0";
} elseif ($has_lessons === 'no') {
    $query .= " AND (SELECT COUNT(*) FROM lessons WHERE module_id = m.id) = 0";
}

// Add sorting
$sort_by = $_GET['sort'] ?? 'sort_order';
$sort_order = $_GET['order'] ?? 'asc';
$allowed_sort = ['title', 'sort_order', 'created_at', 'lesson_count', 'students_completed'];
$sort_by = in_array($sort_by, $allowed_sort) ? $sort_by : 'sort_order';
$sort_order = $sort_order === 'asc' ? 'asc' : 'desc';
$query .= " ORDER BY $sort_by $sort_order";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get courses and instructors for filters
$courses = $pdo->query("
    SELECT c.id, c.title, u.username as instructor
    FROM courses c
    JOIN users u ON c.instructor_id = u.id
    ORDER BY c.title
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
$total_modules = count($modules);
$modules_with_lessons = count(array_filter($modules, fn($m) => $m['lesson_count'] > 0));
$modules_without_lessons = count(array_filter($modules, fn($m) => $m['lesson_count'] == 0));
$total_lessons_in_modules = array_sum(array_column($modules, 'lesson_count'));
$avg_lessons_per_module = $total_modules > 0 ? round($total_lessons_in_modules / $total_modules, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Modules • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    /* ... (same base CSS as users.php) ... */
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
    .stat-modules .stat-value { color: var(--info); }
    .stat-lessons .stat-value { color: var(--success); }
    .stat-empty .stat-value { color: var(--danger); }
    .stat-avg .stat-value { color: var(--warning); }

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

    /* Modules Table */
    .modules-table {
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

    /* Module Info */
    .module-info {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .module-title {
      font-weight: 600;
      color: var(--dark);
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .module-description {
      font-size: 0.9rem;
      color: var(--gray);
      line-height: 1.4;
    }
    .module-meta {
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
    .instructor-name {
      font-size: 0.9rem;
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
    .badge-success { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-warning { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-danger { background: rgba(239, 71, 111, 0.15); color: var(--danger); }
    .badge-info { background: rgba(17, 138, 178, 0.15); color: var(--info); }
    .badge-primary { background: rgba(67, 97, 238, 0.15); color: var(--primary); }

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
      .modules-table {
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
    <a href="modules.php" class="nav-item active">
      <i class="fas fa-layer-group"></i> Manage Modules
    </a>
    <a href="lessons.php" class="nav-item">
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
      <h1><i class="fas fa-layer-group"></i> Manage Modules</h1>
      <p class="page-subtitle">Organize and manage course modules across the platform</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
      <div class="stat-card stat-modules">
        <div class="stat-value"><?= $total_modules ?></div>
        <div class="stat-label">Total Modules</div>
      </div>
      <div class="stat-card stat-lessons">
        <div class="stat-value"><?= $modules_with_lessons ?></div>
        <div class="stat-label">Modules with Lessons</div>
      </div>
      <div class="stat-card stat-empty">
        <div class="stat-value"><?= $modules_without_lessons ?></div>
        <div class="stat-label">Empty Modules</div>
      </div>
      <div class="stat-card stat-avg">
        <div class="stat-value"><?= $avg_lessons_per_module ?></div>
        <div class="stat-label">Avg Lessons/Module</div>
      </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <div class="filter-header">
        <div class="filter-title">
          <i class="fas fa-filter"></i> Filter Modules
        </div>
        <div>
          <a href="modules.php" class="btn btn-outline">
            <i class="fas fa-redo"></i> Reset Filters
          </a>
        </div>
      </div>
      
      <form method="get" class="filter-form">
        <div class="filter-group">
          <label for="search">Search</label>
          <input type="text" id="search" name="search" 
                 placeholder="Search by module title, description, or course..." 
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
          <label for="has_lessons">Has Lessons</label>
          <select id="has_lessons" name="has_lessons">
            <option value="">All Modules</option>
            <option value="yes" <?= $has_lessons === 'yes' ? 'selected' : '' ?>>With Lessons</option>
            <option value="no" <?= $has_lessons === 'no' ? 'selected' : '' ?>>Without Lessons</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="sort">Sort By</label>
          <select id="sort" name="sort">
            <option value="sort_order" <?= $sort_by === 'sort_order' ? 'selected' : '' ?>>Sort Order</option>
            <option value="title" <?= $sort_by === 'title' ? 'selected' : '' ?>>Title</option>
            <option value="created_at" <?= $sort_by === 'created_at' ? 'selected' : '' ?>>Date Created</option>
            <option value="lesson_count" <?= $sort_by === 'lesson_count' ? 'selected' : '' ?>>Lesson Count</option>
            <option value="students_completed" <?= $sort_by === 'students_completed' ? 'selected' : '' ?>>Students Completed</option>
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
          <a href="add-module.php" class="btn btn-success">
            <i class="fas fa-plus"></i> Add Module
          </a>
        </div>
      </form>
    </div>

    <!-- Modules Table -->
    <div class="modules-table">
      <?php if (empty($modules)): ?>
        <div class="empty-state">
          <i class="fas fa-layer-group"></i>
          <h3>No Modules Found</h3>
          <p>No modules match your search criteria.</p>
          <a href="modules.php" class="btn btn-primary" style="margin-top: 1rem;">
            <i class="fas fa-redo"></i> Clear Filters
          </a>
        </div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Module</th>
              <th>Course & Instructor</th>
              <th>Statistics</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($modules as $module): ?>
              <tr>
                <td>
                  <div class="module-info">
                    <div class="module-title">
                      <i class="fas fa-layer-group"></i>
                      <?= htmlspecialchars($module['title']) ?>
                      <span style="font-size: 0.8rem; color: var(--gray);">
                        (Order: <?= $module['sort_order'] ?>)
                      </span>
                    </div>
                    
                    <?php if ($module['description']): ?>
                      <div class="module-description">
                        <?= htmlspecialchars(substr($module['description'], 0, 100)) ?>...
                      </div>
                    <?php endif; ?>
                    
                    <div class="module-meta">
                      <span class="meta-item">
                        <i class="far fa-calendar"></i>
                        Created: <?= date('M j, Y', strtotime($module['created_at'])) ?>
                      </span>
                    </div>
                  </div>
                </td>
                
                <td>
                  <div class="course-info">
                    <div class="course-title">
                      <i class="fas fa-book"></i>
                      <?= htmlspecialchars($module['course_title']) ?>
                    </div>
                    <div class="instructor-name">
                      <i class="fas fa-chalkboard-teacher"></i>
                      <?= htmlspecialchars($module['instructor_name']) ?>
                    </div>
                    <div style="font-size: 0.85rem; color: var(--success); margin-top: 0.25rem;">
                      <i class="fas fa-money-bill-wave"></i>
                      ₦<?= number_format($module['course_price'], 2) ?>
                    </div>
                  </div>
                </td>
                
                <td>
                  <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <?php if ($module['lesson_count'] > 0): ?>
                      <span class="badge badge-success">
                        <i class="fas fa-chalkboard"></i> <?= $module['lesson_count'] ?> lessons
                      </span>
                    <?php else: ?>
                      <span class="badge badge-danger">
                        <i class="fas fa-exclamation-circle"></i> No lessons
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($module['students_completed'] > 0): ?>
                      <span class="badge badge-info">
                        <i class="fas fa-users"></i> <?= $module['students_completed'] ?> students completed
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($module['lesson_count'] > 0): ?>
                      <div style="margin-top: 0.5rem;">
                        <div style="font-size: 0.85rem; color: var(--gray); margin-bottom: 0.25rem;">
                          Student Progress
                        </div>
                        <div class="progress-container">
                          <div class="progress-bar" style="width: <?= min(100, ($module['students_completed'] / 50) * 100) ?>%;"></div>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div class="actions">
                    <a href="edit-module.php?id=<?= $module['id'] ?>" 
                       class="btn btn-sm btn-primary"
                       title="Edit Module">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    
                    <a href="manage-lessons.php?course=<?= $module['course_id'] ?>&module=<?= $module['id'] ?>" 
                       class="btn btn-sm btn-warning"
                       title="Manage Lessons">
                      <i class="fas fa-chalkboard"></i> Lessons
                    </a>
                    
                    <a href="../public/course.php?id=<?= $module['course_id'] ?>#module-<?= $module['id'] ?>" 
                       target="_blank"
                       class="btn btn-sm btn-outline"
                       title="Preview Module">
                      <i class="fas fa-eye"></i> Preview
                    </a>
                    
                    <button class="btn btn-sm btn-danger"
                            onclick="confirmDelete(<?= $module['id'] ?>, '<?= htmlspecialchars(addslashes($module['title'])) ?>')"
                            title="Delete Module">
                      <i class="fas fa-trash"></i> Delete
                    </button>
                  </div>
                  
                  <div style="margin-top: 0.5rem; display: flex; gap: 0.25rem; flex-wrap: wrap;">
                    <a href="manage-modules.php?course=<?= $module['course_id'] ?>" 
                       class="btn btn-sm btn-outline"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-list"></i> All Modules in Course
                    </a>
                    
                    <?php if ($module['lesson_count'] == 0): ?>
                      <a href="../instructor/manage-lessons.php?course=<?= $module['course_id'] ?>&module=<?= $module['id'] ?>" 
                         class="btn btn-sm btn-success"
                         style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                        <i class="fas fa-plus"></i> Add Lessons
                      </a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Summary -->
    <?php if (!empty($modules)): ?>
      <div style="background: white; padding: 1rem; border-radius: var(--radius); box-shadow: var(--shadow-light);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
          <div>
            <strong><?= $total_modules ?></strong> modules found
            <?php if ($search || $course_id || $instructor_id || $has_lessons): ?>
              <span style="color: var(--gray); font-size: 0.9rem;">
                (filtered from total)
              </span>
            <?php endif; ?>
          </div>
          
          <div style="display: flex; gap: 2rem; font-size: 0.9rem;">
            <div>
              <strong><?= $modules_with_lessons ?></strong> with lessons
              <span style="color: var(--gray);">•</span>
              <strong><?= $modules_without_lessons ?></strong> empty
            </div>
            
            <div>
              <strong><?= $total_lessons_in_modules ?></strong> total lessons
              <span style="color: var(--gray);">•</span>
              Avg: <strong><?= $avg_lessons_per_module ?></strong> per module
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
          <i class="fas fa-exclamation-triangle"></i> Delete Module
        </h3>
      </div>
      <div style="margin-bottom: 1.5rem; color: var(--gray);">
        <p>Are you sure you want to delete <strong id="deleteModuleTitle"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This will affect:
        </p>
        <ul style="margin-left: 1.5rem; margin-top: 0.5rem; color: var(--gray); font-size: 0.9rem;">
          <li>All lessons in this module will become unassigned</li>
          <li>Student progress tracking for these lessons</li>
          <li>Course structure and navigation</li>
        </ul>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 1rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone!
        </p>
      </div>
      <div style="display: flex; gap: 1rem; justify-content: flex-end;">
        <form method="post" action="delete-module.php" id="deleteForm">
          <input type="hidden" name="module_id" id="delete_module_id">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
          <button type="submit" class="btn btn-danger">
            <i class="fas fa-trash"></i> Yes, Delete Module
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
    function confirmDelete(moduleId, moduleTitle) {
      document.getElementById('deleteModuleTitle').textContent = moduleTitle;
      document.getElementById('delete_module_id').value = moduleId;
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
    const filterSelects = document.querySelectorAll('#course, #instructor, #has_lessons, #sort, #order');
    filterSelects.forEach(select => {
      select.addEventListener('change', function() {
        if (this.value) {
          this.closest('form').submit();
        }
      });
    });

    // Highlight empty modules
    document.querySelectorAll('tr').forEach(row => {
      const emptyBadge = row.querySelector('.badge-danger');
      if (emptyBadge && emptyBadge.textContent.includes('No lessons')) {
        row.style.borderLeft = '4px solid var(--danger)';
        row.style.opacity = '0.9';
      }
    });

    // Sort order indicator
    const sortSelect = document.getElementById('sort');
    const orderSelect = document.getElementById('order');
    
    function updateSortIndicator() {
      const sortValue = sortSelect.value;
      const orderValue = orderSelect.value;
      
      // You could add visual indicators here
      console.log(`Sorting by ${sortValue} in ${orderValue} order`);
    }
    
    sortSelect.addEventListener('change', updateSortIndicator);
    orderSelect.addEventListener('change', updateSortIndicator);
  </script>
</body>
</html>