<?php
require '../config.php';
requireLogin();

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$instructor_id = $_GET['instructor'] ?? '';
$min_price = $_GET['min_price'] ?? '';
$max_price = $_GET['max_price'] ?? '';
$has_modules = $_GET['has_modules'] ?? '';
$has_lessons = $_GET['has_lessons'] ?? '';

// Build query with filters
$query = "
    SELECT 
        c.id,
        c.title,
        c.price,
        c.description,
        u.id as instructor_id,
        u.username AS instructor,
        u.email as instructor_email,
        c.created_at,
        (SELECT COUNT(*) FROM modules WHERE course_id = c.id) as module_count,
        (SELECT COUNT(*) FROM lessons WHERE course_id = c.id) as lesson_count,
        (SELECT COUNT(*) FROM quizzes WHERE course_id = c.id) as quiz_count,
        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id) as enrollment_count,
        (SELECT COUNT(*) FROM enrollments WHERE course_id = c.id AND paid = 1) as paid_enrollments
    FROM courses c
    JOIN users u ON c.instructor_id = u.id
    WHERE 1=1
";

$params = [];

// Apply search filter
if (!empty($search)) {
    $query .= " AND (c.title LIKE ? OR c.description LIKE ? OR u.username LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Apply instructor filter
if (!empty($instructor_id)) {
    $query .= " AND c.instructor_id = ?";
    $params[] = $instructor_id;
}

// Apply price filters
if (!empty($min_price) && is_numeric($min_price)) {
    $query .= " AND c.price >= ?";
    $params[] = $min_price;
}

if (!empty($max_price) && is_numeric($max_price)) {
    $query .= " AND c.price <= ?";
    $params[] = $max_price;
}

// Apply module filter
if ($has_modules === 'yes') {
    $query .= " AND (SELECT COUNT(*) FROM modules WHERE course_id = c.id) > 0";
} elseif ($has_modules === 'no') {
    $query .= " AND (SELECT COUNT(*) FROM modules WHERE course_id = c.id) = 0";
}

// Apply lesson filter
if ($has_lessons === 'yes') {
    $query .= " AND (SELECT COUNT(*) FROM lessons WHERE course_id = c.id) > 0";
} elseif ($has_lessons === 'no') {
    $query .= " AND (SELECT COUNT(*) FROM lessons WHERE course_id = c.id) = 0";
}

// Add sorting
$sort_by = $_GET['sort'] ?? 'created_at';
$sort_order = $_GET['order'] ?? 'desc';
$allowed_sort = ['title', 'price', 'created_at', 'enrollment_count', 'lesson_count', 'module_count'];
$sort_by = in_array($sort_by, $allowed_sort) ? $sort_by : 'created_at';
$sort_order = $sort_order === 'asc' ? 'asc' : 'desc';
$query .= " ORDER BY $sort_by $sort_order";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get instructors for filter dropdown
$instructors = $pdo->query("
    SELECT u.id, u.username, COUNT(c.id) as course_count
    FROM users u
    LEFT JOIN courses c ON u.id = c.instructor_id
    WHERE u.role = 'instructor'
    GROUP BY u.id, u.username
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_courses = count($courses);
$total_revenue = array_sum(array_column($courses, 'price'));
$total_enrollments = array_sum(array_column($courses, 'enrollment_count'));
$total_paid_enrollments = array_sum(array_column($courses, 'paid_enrollments'));
$courses_with_modules = count(array_filter($courses, fn($c) => $c['module_count'] > 0));
$courses_without_modules = count(array_filter($courses, fn($c) => $c['module_count'] == 0));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Courses • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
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

    /* Mobile Menu Toggle */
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
    .stat-revenue .stat-value { color: var(--success); }
    .stat-enrollments .stat-value { color: var(--warning); }
    .stat-modules .stat-value { color: var(--info); }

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

    /* Courses Table */
    .courses-table {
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

    /* Course Info */
    .course-title {
      font-weight: 600;
      margin-bottom: 0.25rem;
      color: var(--dark);
    }
    .course-description {
      font-size: 0.9rem;
      color: var(--gray);
      margin-bottom: 0.5rem;
      line-height: 1.4;
    }
    .course-meta {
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

    /* Badges */
    .badge {
      padding: 0.25rem 0.75rem;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }
    .badge-success { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-warning { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-info { background: rgba(17, 138, 178, 0.15); color: var(--info); }
    .badge-danger { background: rgba(239, 71, 111, 0.15); color: var(--danger); }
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
      .courses-table {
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

    /* Pagination */
    .pagination {
      display: flex;
      justify-content: center;
      gap: 0.5rem;
      margin-top: 2rem;
    }
    .page-link {
      padding: 0.5rem 1rem;
      background: white;
      border: 1px solid var(--border);
      border-radius: 6px;
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }
    .page-link:hover {
      background: var(--primary);
      color: white;
    }
    .page-link.active {
      background: var(--primary);
      color: white;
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
    <a href="courses.php" class="nav-item active">
      <i class="fas fa-book"></i> Manage Courses
    </a>
    <a href="modules.php" class="nav-item">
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
      <h1><i class="fas fa-book"></i> Manage Courses</h1>
      <p class="page-subtitle">View and manage all courses on the platform</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-value"><?= $total_courses ?></div>
        <div class="stat-label">Total Courses</div>
      </div>
      <div class="stat-card stat-revenue">
        <div class="stat-value">₦<?= number_format($total_revenue, 0) ?></div>
        <div class="stat-label">Potential Revenue</div>
      </div>
      <div class="stat-card stat-enrollments">
        <div class="stat-value"><?= $total_enrollments ?></div>
        <div class="stat-label">Total Enrollments</div>
      </div>
      <div class="stat-card stat-modules">
        <div class="stat-value"><?= $courses_with_modules ?></div>
        <div class="stat-label">Courses with Modules</div>
      </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <div class="filter-header">
        <div class="filter-title">
          <i class="fas fa-filter"></i> Filter Courses
        </div>
        <div>
          <a href="courses.php" class="btn btn-outline">
            <i class="fas fa-redo"></i> Reset Filters
          </a>
        </div>
      </div>
      
      <form method="get" class="filter-form">
        <div class="filter-group">
          <label for="search">Search</label>
          <input type="text" id="search" name="search" 
                 placeholder="Search by title, description, or instructor..." 
                 value="<?= htmlspecialchars($search) ?>">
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
          <label for="min_price">Min Price</label>
          <input type="number" id="min_price" name="min_price" 
                 placeholder="0" min="0" step="0.01"
                 value="<?= htmlspecialchars($min_price) ?>">
        </div>
        
        <div class="filter-group">
          <label for="max_price">Max Price</label>
          <input type="number" id="max_price" name="max_price" 
                 placeholder="100000" min="0" step="0.01"
                 value="<?= htmlspecialchars($max_price) ?>">
        </div>
        
        <div class="filter-group">
          <label for="has_modules">Has Modules</label>
          <select id="has_modules" name="has_modules">
            <option value="">All</option>
            <option value="yes" <?= $has_modules === 'yes' ? 'selected' : '' ?>>With Modules</option>
            <option value="no" <?= $has_modules === 'no' ? 'selected' : '' ?>>Without Modules</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="has_lessons">Has Lessons</label>
          <select id="has_lessons" name="has_lessons">
            <option value="">All</option>
            <option value="yes" <?= $has_lessons === 'yes' ? 'selected' : '' ?>>With Lessons</option>
            <option value="no" <?= $has_lessons === 'no' ? 'selected' : '' ?>>Without Lessons</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="sort">Sort By</label>
          <select id="sort" name="sort">
            <option value="created_at" <?= $sort_by === 'created_at' ? 'selected' : '' ?>>Date Created</option>
            <option value="title" <?= $sort_by === 'title' ? 'selected' : '' ?>>Title</option>
            <option value="price" <?= $sort_by === 'price' ? 'selected' : '' ?>>Price</option>
            <option value="enrollment_count" <?= $sort_by === 'enrollment_count' ? 'selected' : '' ?>>Enrollments</option>
            <option value="lesson_count" <?= $sort_by === 'lesson_count' ? 'selected' : '' ?>>Lessons</option>
            <option value="module_count" <?= $sort_by === 'module_count' ? 'selected' : '' ?>>Modules</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="order">Order</label>
          <select id="order" name="order">
            <option value="desc" <?= $sort_order === 'desc' ? 'selected' : '' ?>>Descending</option>
            <option value="asc" <?= $sort_order === 'asc' ? 'selected' : '' ?>>Ascending</option>
          </select>
        </div>
        
        <div class="filter-actions">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-search"></i> Apply Filters
          </button>
          <a href="add-course.php" class="btn btn-success">
            <i class="fas fa-plus"></i> Add Course
          </a>
        </div>
      </form>
    </div>

    <!-- Courses Table -->
    <div class="courses-table">
      <?php if (empty($courses)): ?>
        <div class="empty-state">
          <i class="fas fa-book"></i>
          <h3>No Courses Found</h3>
          <p>No courses match your search criteria.</p>
          <a href="courses.php" class="btn btn-primary" style="margin-top: 1rem;">
            <i class="fas fa-redo"></i> Clear Filters
          </a>
        </div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>Course</th>
              <th>Instructor</th>
              <th>Price</th>
              <th>Stats</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($courses as $course): ?>
              <tr>
                <td>
                  <div class="course-title"><?= htmlspecialchars($course['title']) ?></div>
                  <?php if ($course['description']): ?>
                    <div class="course-description">
                      <?= htmlspecialchars(substr($course['description'], 0, 100)) ?>...
                    </div>
                  <?php endif; ?>
                  <div class="course-meta">
                    <span class="meta-item">
                      <i class="far fa-calendar"></i>
                      <?= date('M j, Y', strtotime($course['created_at'])) ?>
                    </span>
                    <?php if ($course['module_count'] > 0): ?>
                      <span class="meta-item">
                        <i class="fas fa-layer-group"></i>
                        <?= $course['module_count'] ?> module(s)
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div style="font-weight: 600;"><?= htmlspecialchars($course['instructor']) ?></div>
                  <div style="font-size: 0.85rem; color: var(--gray);">
                    <?= htmlspecialchars($course['instructor_email']) ?>
                  </div>
                </td>
                
                <td>
                  <div style="font-weight: 700; color: var(--dark);">
                    ₦<?= number_format($course['price'], 2) ?>
                  </div>
                  <div style="font-size: 0.85rem; color: var(--success); margin-top: 0.25rem;">
                    <i class="fas fa-users"></i> <?= $course['paid_enrollments'] ?> paid
                  </div>
                </td>
                
                <td>
                  <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <span class="badge badge-primary">
                      <i class="fas fa-users"></i> <?= $course['enrollment_count'] ?> enrollments
                    </span>
                    <span class="badge badge-info">
                      <i class="fas fa-chalkboard"></i> <?= $course['lesson_count'] ?> lessons
                    </span>
                    <span class="badge badge-warning">
                      <i class="fas fa-question-circle"></i> <?= $course['quiz_count'] ?> quizzes
                    </span>
                    <?php if ($course['module_count'] > 0): ?>
                      <span class="badge badge-success">
                        <i class="fas fa-layer-group"></i> <?= $course['module_count'] ?> modules
                      </span>
                    <?php else: ?>
                      <span class="badge badge-danger">
                        <i class="fas fa-exclamation-circle"></i> No modules
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div class="actions">
                    <a href="../public/course.php?id=<?= $course['id'] ?>" 
                       target="_blank" 
                       class="btn btn-sm btn-outline"
                       title="Preview Course">
                      <i class="fas fa-eye"></i>
                    </a>
                    
                    <a href="../instructor/edit-course.php?id=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-primary"
                       title="Edit Course">
                      <i class="fas fa-edit"></i>
                    </a>
                    
                    <a href="manage-modules.php?course=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-info"
                       title="Manage Modules">
                      <i class="fas fa-layer-group"></i>
                    </a>
                    
                    <a href="../instructor/manage-lessons.php?course=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-warning"
                       title="Manage Lessons">
                      <i class="fas fa-chalkboard"></i>
                    </a>
                    
                    <button class="btn btn-sm btn-danger"
                            onclick="confirmDelete(<?= $course['id'] ?>, '<?= htmlspecialchars(addslashes($course['title'])) ?>')"
                            title="Delete Course">
                      <i class="fas fa-trash"></i>
                    </button>
                  </div>
                  
                  <div style="margin-top: 0.5rem; display: flex; gap: 0.25rem; flex-wrap: wrap;">
                    <a href="../instructor/quizzes.php?course=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-outline"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-question-circle"></i> Quizzes
                    </a>
                    
                    <a href="../instructor/enrollments.php?course=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-outline"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-users"></i> Enrollments
                    </a>
                    
                    <a href="reports.php?course=<?= $course['id'] ?>" 
                       class="btn btn-sm btn-outline"
                       style="font-size: 0.75rem; padding: 0.3rem 0.6rem;">
                      <i class="fas fa-chart-line"></i> Reports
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
    <?php if (!empty($courses)): ?>
      <div style="background: white; padding: 1rem; border-radius: var(--radius); box-shadow: var(--shadow-light);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
          <div>
            <strong><?= $total_courses ?></strong> courses found
            <?php if ($search || $instructor_id || $min_price || $max_price): ?>
              <span style="color: var(--gray); font-size: 0.9rem;">
                (filtered from total)
              </span>
            <?php endif; ?>
          </div>
          
          <div style="display: flex; gap: 2rem; font-size: 0.9rem;">
            <div>
              <strong><?= $courses_with_modules ?></strong> with modules
              <span style="color: var(--gray);">•</span>
              <strong><?= $courses_without_modules ?></strong> without modules
            </div>
            
            <div>
              <strong><?= $total_paid_enrollments ?></strong> paid enrollments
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
          <i class="fas fa-exclamation-triangle"></i> Delete Course
        </h3>
      </div>
      <div style="margin-bottom: 1.5rem; color: var(--gray);">
        <p>Are you sure you want to delete <strong id="deleteCourseTitle"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This will permanently delete:
        </p>
        <ul style="margin-left: 1.5rem; margin-top: 0.5rem; color: var(--gray); font-size: 0.9rem;">
          <li>All modules in this course</li>
          <li>All lessons and their content</li>
          <li>All quizzes and questions</li>
          <li>All student progress and submissions</li>
          <li>All enrollments and payment records</li>
        </ul>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 1rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone!
        </p>
      </div>
      <div style="display: flex; gap: 1rem; justify-content: flex-end;">
        <form method="post" action="delete-course.php" id="deleteForm">
          <input type="hidden" name="course_id" id="delete_course_id">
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
    function confirmDelete(courseId, courseTitle) {
      document.getElementById('deleteCourseTitle').textContent = courseTitle;
      document.getElementById('delete_course_id').value = courseId;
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
    const filterSelects = document.querySelectorAll('#instructor, #has_modules, #has_lessons, #sort, #order');
    filterSelects.forEach(select => {
      select.addEventListener('change', function() {
        if (this.value) {
          this.closest('form').submit();
        }
      });
    });

    // Highlight courses with no modules
    document.querySelectorAll('tr').forEach(row => {
      const moduleCount = row.querySelector('.badge-danger') ? 0 : 1;
      if (moduleCount === 0) {
        row.style.borderLeft = '4px solid var(--danger)';
      }
    });
  </script>
</body>
</html>