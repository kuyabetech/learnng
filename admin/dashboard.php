<?php
require '../config.php';
requireLogin();

// Only allow admin role
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Fetch basic stats
$stats = [
    'total_users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'total_instructors' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'instructor'")->fetchColumn(),
    'total_students' => $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn(),
    'total_courses' => $pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn(),
    'total_modules' => $pdo->query("SELECT COUNT(*) FROM modules")->fetchColumn(),
    'total_lessons' => $pdo->query("SELECT COUNT(*) FROM lessons")->fetchColumn(),
    'total_quizzes' => $pdo->query("SELECT COUNT(*) FROM quizzes")->fetchColumn(),
    'total_enrollments' => $pdo->query("SELECT COUNT(*) FROM enrollments")->fetchColumn(),
    'total_paid' => $pdo->query("SELECT COUNT(*) FROM enrollments WHERE paid = 1")->fetchColumn(),
    'total_revenue' => $pdo->query("SELECT SUM(c.price) FROM enrollments e JOIN courses c ON e.course_id = c.id WHERE e.paid = 1")->fetchColumn(),
    'live_classes' => $pdo->query("SELECT COUNT(*) FROM live_classes WHERE start_time > NOW()")->fetchColumn(),
    'certificates_issued' => $pdo->query("SELECT COUNT(*) FROM certificates")->fetchColumn(),
];

// Check if courses table has status column
try {
    $checkStatusColumn = $pdo->query("SHOW COLUMNS FROM courses LIKE 'status'")->fetch();
    if ($checkStatusColumn) {
        $stats['active_courses'] = $pdo->query("SELECT COUNT(*) FROM courses WHERE status = 'active'")->fetchColumn();
        $stats['pending_courses'] = $pdo->query("SELECT COUNT(*) FROM courses WHERE status = 'pending'")->fetchColumn();
    } else {
        // Default values if status column doesn't exist
        $stats['active_courses'] = $stats['total_courses'];
        $stats['pending_courses'] = 0;
    }
} catch (Exception $e) {
    // If there's an error, use defaults
    $stats['active_courses'] = $stats['total_courses'];
    $stats['pending_courses'] = 0;
}

// Get average completion rate
try {
    $completionRateQuery = $pdo->query("
        SELECT 
            ROUND(AVG(completion_rate), 2) as avg_completion
        FROM (
            SELECT 
                c.id,
                c.title,
                COUNT(DISTINCT l.id) as total_lessons,
                COUNT(DISTINCT p.lesson_id) as completed_lessons,
                CASE 
                    WHEN COUNT(DISTINCT l.id) = 0 THEN 0
                    ELSE ROUND((COUNT(DISTINCT p.lesson_id) * 100.0 / COUNT(DISTINCT l.id)), 2)
                END as completion_rate
            FROM courses c
            LEFT JOIN lessons l ON c.id = l.course_id
            LEFT JOIN progress p ON l.id = p.lesson_id
            GROUP BY c.id, c.title
        ) as course_completion
    ");
    $avgCompletionRate = $completionRateQuery->fetchColumn() ?? 0;
} catch (Exception $e) {
    $avgCompletionRate = 0;
}

// Get module statistics
try {
    $moduleStatsQuery = $pdo->query("
        SELECT 
            COUNT(DISTINCT m.id) as total_modules,
            ROUND(AVG(lesson_count), 1) as avg_lessons_per_module,
            MAX(lesson_count) as max_lessons_module,
            MIN(lesson_count) as min_lessons_module
        FROM (
            SELECT 
                m.id,
                COUNT(l.id) as lesson_count
            FROM modules m
            LEFT JOIN lessons l ON m.id = l.module_id
            GROUP BY m.id
        ) as module_data
    ");
    $moduleStats = $moduleStatsQuery->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $moduleStats = [
        'total_modules' => 0,
        'avg_lessons_per_module' => 0,
        'max_lessons_module' => 0,
        'min_lessons_module' => 0
    ];
}

// Get platform growth (last 30 days)
try {
    $growthQuery = $pdo->query("
        SELECT 
            (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as new_users_30d,
            (SELECT COUNT(*) FROM courses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as new_courses_30d,
            (SELECT COUNT(*) FROM enrollments WHERE enrolled_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as new_enrollments_30d,
            (SELECT COUNT(*) FROM lessons WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as new_lessons_30d
    ");
    $growthStats = $growthQuery->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $growthStats = [
        'new_users_30d' => 0,
        'new_courses_30d' => 0,
        'new_enrollments_30d' => 0,
        'new_lessons_30d' => 0
    ];
}

// Get top courses by enrollment
try {
    $topCoursesQuery = $pdo->query("
        SELECT 
            c.id,
            c.title,
            c.price,
            u.username as instructor,
            COUNT(e.id) as enrollment_count,
            COUNT(CASE WHEN e.paid = 1 THEN 1 END) as paid_enrollments,
            SUM(CASE WHEN e.paid = 1 THEN c.price ELSE 0 END) as revenue
        FROM courses c
        JOIN users u ON c.instructor_id = u.id
        LEFT JOIN enrollments e ON c.id = e.course_id
        GROUP BY c.id, c.title, c.price, u.username
        ORDER BY enrollment_count DESC
        LIMIT 5
    ");
    $topCourses = $topCoursesQuery->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $topCourses = [];
}

// Get recent activities
try {
    $recentUsers = $pdo->query("
        SELECT id, username, email, role, created_at 
        FROM users 
        ORDER BY created_at DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recentUsers = [];
}

try {
    $recentCourses = $pdo->query("
        SELECT c.id, c.title, c.price, u.username as instructor, c.created_at
        FROM courses c
        JOIN users u ON c.instructor_id = u.id
        ORDER BY c.created_at DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recentCourses = [];
}

try {
    $recentModules = $pdo->query("
        SELECT m.id, m.title, c.title as course_title, u.username as instructor, m.created_at
        FROM modules m
        JOIN courses c ON m.course_id = c.id
        JOIN users u ON c.instructor_id = u.id
        ORDER BY m.created_at DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recentModules = [];
}

// Get system alerts
$systemAlerts = [];

// Check for courses with few or no lessons
try {
    $lowLessonCourses = $pdo->query("
        SELECT c.id, c.title, COUNT(l.id) as lesson_count
        FROM courses c
        LEFT JOIN lessons l ON c.id = l.course_id
        GROUP BY c.id, c.title
        HAVING lesson_count = 0 OR lesson_count < 3
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($lowLessonCourses as $course) {
        if ($course['lesson_count'] == 0) {
            $systemAlerts[] = [
                'type' => 'warning',
                'message' => "Course '{$course['title']}' has no lessons",
                'icon' => 'fas fa-book',
                'link' => "edit-course.php?id={$course['id']}"
            ];
        } elseif ($course['lesson_count'] < 3) {
            $systemAlerts[] = [
                'type' => 'info',
                'message' => "Course '{$course['title']}' has only {$course['lesson_count']} lesson(s)",
                'icon' => 'fas fa-book',
                'link' => "manage-lessons.php?course={$course['id']}"
            ];
        }
    }
} catch (Exception $e) {
    // Skip if error
}

// Check for modules without lessons
try {
    $emptyModules = $pdo->query("
        SELECT m.id, m.title, c.title as course_title
        FROM modules m
        JOIN courses c ON m.course_id = c.id
        LEFT JOIN lessons l ON m.id = l.module_id
        WHERE l.id IS NULL
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($emptyModules as $module) {
        $systemAlerts[] = [
            'type' => 'warning',
            'message' => "Module '{$module['title']}' in course '{$module['course_title']}' has no lessons",
            'icon' => 'fas fa-layer-group',
            'link' => "manage-modules.php?course={$module['id']}"
        ];
    }
} catch (Exception $e) {
    // Skip if error
}

// Check for lessons without modules
try {
    $unassignedLessons = $pdo->query("
        SELECT COUNT(*) as count
        FROM lessons
        WHERE module_id IS NULL
    ")->fetchColumn();

    if ($unassignedLessons > 0) {
        $systemAlerts[] = [
            'type' => 'info',
            'message' => "{$unassignedLessons} lesson(s) are not assigned to any module",
            'icon' => 'fas fa-layer-group',
            'link' => "courses.php"
        ];
    }
} catch (Exception $e) {
    // Skip if error
}

// Check for users with incomplete profiles
try {
    $incompleteProfiles = $pdo->query("
        SELECT COUNT(*) as count
        FROM users
        WHERE name IS NULL OR name = ''
    ")->fetchColumn();

    if ($incompleteProfiles > 0) {
        $systemAlerts[] = [
            'type' => 'info',
            'message' => "{$incompleteProfiles} user(s) have incomplete profiles",
            'icon' => 'fas fa-user',
            'link' => "users.php"
        ];
    }
} catch (Exception $e) {
    // Skip if error
}

// Check for unpaid enrollments
try {
    $unpaidEnrollments = $pdo->query("
        SELECT COUNT(*) as count
        FROM enrollments
        WHERE paid = 0
    ")->fetchColumn();

    if ($unpaidEnrollments > 0) {
        $systemAlerts[] = [
            'type' => 'warning',
            'message' => "{$unpaidEnrollments} unpaid enrollment(s)",
            'icon' => 'fas fa-credit-card',
            'link' => "payments.php"
        ];
    }
} catch (Exception $e) {
    // Skip if error
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Admin Dashboard • LearnNG</title>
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
    .navbar-actions {
      margin-left: auto;
      display: flex;
      align-items: center;
      gap: 1rem;
    }
    .welcome-text {
      color: var(--gray);
      font-size: 0.9rem;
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
    .nav-item i {
      width: 20px;
      text-align: center;
    }

    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
      background: #f5f7ff;
    }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
      .main { margin-left: 0; }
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

    /* Stats Grid */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2.5rem;
    }
    .stat-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      position: relative;
      overflow: hidden;
      transition: transform 0.2s, box-shadow 0.2s;
    }
    .stat-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }
    .stat-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 4px;
      height: 100%;
      background: var(--primary);
    }
    .stat-card.stat-revenue::before { background: var(--success); }
    .stat-card.stat-users::before { background: var(--warning); }
    .stat-card.stat-courses::before { background: var(--danger); }
    .stat-card.stat-modules::before { background: var(--info); }
    
    .stat-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 1rem;
    }
    .stat-icon {
      width: 48px;
      height: 48px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.5rem;
    }
    .stat-icon.users { background: rgba(255, 158, 0, 0.1); color: var(--warning); }
    .stat-icon.courses { background: rgba(239, 71, 111, 0.1); color: var(--danger); }
    .stat-icon.modules { background: rgba(17, 138, 178, 0.1); color: var(--info); }
    .stat-icon.revenue { background: rgba(6, 214, 160, 0.1); color: var(--success); }
    .stat-icon.lessons { background: rgba(67, 97, 238, 0.1); color: var(--primary); }
    
    .stat-value {
      font-size: 2rem;
      font-weight: 800;
      color: var(--dark);
      line-height: 1;
      margin: 0.5rem 0;
    }
    .stat-label {
      font-size: 0.9rem;
      color: var(--gray);
      margin-bottom: 0.5rem;
    }
    .stat-trend {
      font-size: 0.8rem;
      padding: 0.25rem 0.5rem;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }
    .trend-up { background: rgba(6, 214, 160, 0.1); color: var(--success); }
    .trend-down { background: rgba(239, 71, 111, 0.1); color: var(--danger); }

    /* Growth Stats */
    .growth-stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }
    .growth-card {
      background: white;
      padding: 1.25rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow-light);
      text-align: center;
    }
    .growth-card h4 {
      font-size: 0.9rem;
      color: var(--gray);
      margin-bottom: 0.5rem;
    }
    .growth-value {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--primary);
    }

    /* Sections */
    .section {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }
    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid var(--light);
    }
    .section-title h2 {
      font-size: 1.3rem;
      display: flex;
      align-items: center;
      gap: 10px;
      color: var(--dark);
    }

    /* Alerts */
    .alerts-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }
    .alert-card {
      background: white;
      padding: 1.25rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow-light);
      border-left: 4px solid;
      display: flex;
      align-items: flex-start;
      gap: 1rem;
    }
    .alert-card.warning { border-left-color: var(--warning); }
    .alert-card.info { border-left-color: var(--info); }
    .alert-card.success { border-left-color: var(--success); }
    .alert-card.danger { border-left-color: var(--danger); }
    .alert-icon {
      width: 40px;
      height: 40px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.2rem;
    }
    .warning .alert-icon { background: rgba(255, 158, 0, 0.1); color: var(--warning); }
    .info .alert-icon { background: rgba(17, 138, 178, 0.1); color: var(--info); }
    .success .alert-icon { background: rgba(6, 214, 160, 0.1); color: var(--success); }
    .danger .alert-icon { background: rgba(239, 71, 111, 0.1); color: var(--danger); }
    .alert-content {
      flex: 1;
    }
    .alert-message {
      margin-bottom: 0.5rem;
      font-size: 0.95rem;
    }
    .alert-link {
      font-size: 0.85rem;
      color: var(--primary);
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }

    /* Tables */
    table {
      width: 100%;
      border-collapse: collapse;
    }
    th {
      background: var(--light);
      padding: 1rem;
      text-align: left;
      font-weight: 600;
      color: var(--dark);
      font-size: 0.9rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    td {
      padding: 1rem;
      border-bottom: 1px solid var(--border);
      font-size: 0.95rem;
    }
    tr:last-child td {
      border-bottom: none;
    }
    tr:hover td {
      background: #f8f9fa;
    }
    
    .badge {
      padding: 0.35rem 0.75rem;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }
    .badge-instructor { background: rgba(67, 97, 238, 0.15); color: var(--primary); }
    .badge-student { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-admin { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-success { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-warning { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-danger { background: rgba(239, 71, 111, 0.15); color: var(--danger); }
    .badge-info { background: rgba(17, 138, 178, 0.15); color: var(--info); }

    /* Actions */
    .actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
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

    /* Quick Actions */
    .quick-actions {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 2rem;
    }
    .action-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow-light);
      text-align: center;
      transition: all 0.2s;
      cursor: pointer;
    }
    .action-card:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow);
    }
    .action-icon {
      width: 60px;
      height: 60px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 1rem;
      font-size: 1.8rem;
    }
    .action-1 .action-icon { background: rgba(67, 97, 238, 0.1); color: var(--primary); }
    .action-2 .action-icon { background: rgba(6, 214, 160, 0.1); color: var(--success); }
    .action-3 .action-icon { background: rgba(239, 71, 111, 0.1); color: var(--danger); }
    .action-4 .action-icon { background: rgba(255, 158, 0, 0.1); color: var(--warning); }
    
    .action-title {
      font-weight: 600;
      margin-bottom: 0.5rem;
      color: var(--dark);
    }
    .action-desc {
      font-size: 0.85rem;
      color: var(--gray);
    }

    /* Mobile Menu */
    .menu-toggle {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--dark);
      cursor: pointer;
      padding: 8px;
      border-radius: 4px;
    }
    .menu-toggle:hover {
      background: rgba(0,0,0,0.05);
    }

    /* Responsive */
    @media (max-width: 1200px) {
      .alerts-grid {
        grid-template-columns: 1fr;
      }
    }
    @media (max-width: 992px) {
      .menu-toggle { display: block; }
      .navbar { padding: 0 1rem; }
      .main { padding: 1.5rem; }
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
      .quick-actions {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    @media (max-width: 768px) {
      .stats-grid {
        grid-template-columns: 1fr;
      }
      .quick-actions {
        grid-template-columns: 1fr;
      }
    }
    @media (max-width: 576px) {
      .quick-actions {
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
    <a href="../index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG Admin
    </a>
    <div class="navbar-actions">
      <span class="welcome-text">Welcome, Admin</span>
      <a href="../logout.php" class="btn btn-sm btn-outline">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </div>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Admin Dashboard</div>
    <a href="dashboard.php" class="nav-item active">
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
    <a href="settings.php" class="nav-item">
      <i class="fas fa-cog"></i> Settings
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-tachometer-alt"></i> Admin Dashboard</h1>
      <p class="page-subtitle">Overview of your learning platform's performance and statistics</p>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
      <div class="action-card action-1" onclick="window.location.href='add-user.php'">
        <div class="action-icon">
          <i class="fas fa-user-plus"></i>
        </div>
        <div class="action-title">Add New User</div>
        <div class="action-desc">Create instructor or student account</div>
      </div>
      <div class="action-card action-2" onclick="window.location.href='add-course.php'">
        <div class="action-icon">
          <i class="fas fa-plus-circle"></i>
        </div>
        <div class="action-title">Create Course</div>
        <div class="action-desc">Add new course to platform</div>
      </div>
      <div class="action-card action-3" onclick="window.location.href='reports.php'">
        <div class="action-icon">
          <i class="fas fa-chart-bar"></i>
        </div>
        <div class="action-title">View Reports</div>
        <div class="action-desc">Generate detailed analytics</div>
      </div>
      <div class="action-card action-4" onclick="window.location.href='settings.php'">
        <div class="action-icon">
          <i class="fas fa-cogs"></i>
        </div>
        <div class="action-title">Settings</div>
        <div class="action-desc">Configure platform settings</div>
      </div>
    </div>

    <!-- System Alerts -->
    <?php if (!empty($systemAlerts)): ?>
      <div class="section">
        <div class="section-header">
          <div class="section-title">
            <h2><i class="fas fa-exclamation-circle"></i> System Alerts</h2>
          </div>
        </div>
        <div class="alerts-grid">
          <?php foreach ($systemAlerts as $alert): ?>
            <div class="alert-card <?= $alert['type'] ?>">
              <div class="alert-icon">
                <i class="<?= $alert['icon'] ?>"></i>
              </div>
              <div class="alert-content">
                <div class="alert-message"><?= htmlspecialchars($alert['message']) ?></div>
                <a href="<?= $alert['link'] ?>" class="alert-link">
                  <i class="fas fa-arrow-right"></i> Take Action
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- Stats Overview -->
    <div class="section">
      <div class="section-header">
        <div class="section-title">
          <h2><i class="fas fa-chart-bar"></i> Platform Overview</h2>
        </div>
      </div>
      <div class="stats-grid">
        <div class="stat-card stat-users">
          <div class="stat-header">
            <div>
              <div class="stat-label">Total Users</div>
              <div class="stat-value"><?= $stats['total_users'] ?></div>
            </div>
            <div class="stat-icon users">
              <i class="fas fa-users"></i>
            </div>
          </div>
          <div class="stat-trend trend-up">
            <i class="fas fa-arrow-up"></i>
            <?= $growthStats['new_users_30d'] ?> new (30d)
          </div>
        </div>

        <div class="stat-card stat-courses">
          <div class="stat-header">
            <div>
              <div class="stat-label">Total Courses</div>
              <div class="stat-value"><?= $stats['total_courses'] ?></div>
            </div>
            <div class="stat-icon courses">
              <i class="fas fa-book"></i>
            </div>
          </div>
          <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
            <span class="badge badge-success"><?= $stats['active_courses'] ?> active</span>
            <span class="badge badge-warning"><?= $stats['pending_courses'] ?> pending</span>
          </div>
        </div>

        <div class="stat-card stat-modules">
          <div class="stat-header">
            <div>
              <div class="stat-label">Modules & Lessons</div>
              <div class="stat-value"><?= $stats['total_modules'] ?></div>
            </div>
            <div class="stat-icon modules">
              <i class="fas fa-layer-group"></i>
            </div>
          </div>
          <div style="margin-top: 0.5rem;">
            <div style="font-size: 0.9rem; color: var(--gray);">
              <i class="fas fa-chalkboard"></i> <?= $stats['total_lessons'] ?> lessons total
            </div>
            <div style="font-size: 0.85rem; color: var(--gray); margin-top: 0.25rem;">
              Avg: <?= $moduleStats['avg_lessons_per_module'] ?? 0 ?> lessons/module
            </div>
          </div>
        </div>

        <div class="stat-card stat-revenue">
          <div class="stat-header">
            <div>
              <div class="stat-label">Total Revenue</div>
              <div class="stat-value">₦<?= number_format($stats['total_revenue'] ?? 0, 0) ?></div>
            </div>
            <div class="stat-icon revenue">
              <i class="fas fa-money-bill-wave"></i>
            </div>
          </div>
          <div style="margin-top: 0.5rem; font-size: 0.9rem;">
            <span style="color: var(--success);">
              <i class="fas fa-check-circle"></i> <?= $stats['total_paid'] ?> paid enrollments
            </span>
          </div>
        </div>
      </div>

      <!-- Growth Stats -->
      <div class="growth-stats">
        <div class="growth-card">
          <h4>New Users (30 days)</h4>
          <div class="growth-value">+<?= $growthStats['new_users_30d'] ?></div>
        </div>
        <div class="growth-card">
          <h4>New Courses (30 days)</h4>
          <div class="growth-value">+<?= $growthStats['new_courses_30d'] ?></div>
        </div>
        <div class="growth-card">
          <h4>New Enrollments (30 days)</h4>
          <div class="growth-value">+<?= $growthStats['new_enrollments_30d'] ?></div>
        </div>
        <div class="growth-card">
          <h4>Avg Completion Rate</h4>
          <div class="growth-value"><?= $avgCompletionRate ?>%</div>
        </div>
      </div>
    </div>

    <!-- Top Courses -->
    <?php if (!empty($topCourses)): ?>
      <div class="section">
        <div class="section-header">
          <div class="section-title">
            <h2><i class="fas fa-crown"></i> Top Courses by Enrollment</h2>
          </div>
          <a href="courses.php?sort=enrollments" class="btn btn-outline">View All Courses</a>
        </div>
        <table>
          <thead>
            <tr>
              <th>Course Title</th>
              <th>Instructor</th>
              <th>Enrollments</th>
              <th>Revenue</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topCourses as $course): ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($course['title']) ?></strong>
                  <div style="font-size: 0.85rem; color: var(--gray); margin-top: 2px;">
                    ₦<?= number_format($course['price'], 2) ?>
                  </div>
                </td>
                <td><?= htmlspecialchars($course['instructor']) ?></td>
                <td>
                  <div><?= $course['enrollment_count'] ?> total</div>
                  <div style="font-size: 0.85rem; color: var(--success);">
                    <?= $course['paid_enrollments'] ?> paid
                  </div>
                </td>
                <td>
                  <strong style="color: var(--success);">₦<?= number_format($course['revenue'] ?? 0, 2) ?></strong>
                </td>
                <td>
                  <div class="actions">
                    <a href="../public/course.php?id=<?= $course['id'] ?>" target="_blank" class="btn btn-sm btn-outline">
                      <i class="fas fa-eye"></i> Preview
                    </a>
                    <a href="edit-course.php?id=<?= $course['id'] ?>" class="btn btn-sm btn-primary">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <!-- Recent Activities -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
      <!-- Recent Users -->
      <?php if (!empty($recentUsers)): ?>
        <div class="section">
          <div class="section-header">
            <div class="section-title">
              <h2><i class="fas fa-user-plus"></i> Recent Users</h2>
            </div>
            <a href="users.php" class="btn btn-sm">View All</a>
          </div>
          <table>
            <thead>
              <tr>
                <th>Username</th>
                <th>Role</th>
                <th>Joined</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentUsers as $user): ?>
                <tr>
                  <td>
                    <div style="font-weight: 600;"><?= htmlspecialchars($user['username']) ?></div>
                    <div style="font-size: 0.8rem; color: var(--gray);"><?= htmlspecialchars($user['email']) ?></div>
                  </td>
                  <td>
                    <span class="badge badge-<?= $user['role'] ?>">
                      <?= ucfirst($user['role']) ?>
                    </span>
                  </td>
                  <td><?= date('M j', strtotime($user['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <!-- Recent Courses -->
      <?php if (!empty($recentCourses)): ?>
        <div class="section">
          <div class="section-header">
            <div class="section-title">
              <h2><i class="fas fa-plus-circle"></i> Recent Courses</h2>
            </div>
            <a href="courses.php" class="btn btn-sm">View All</a>
          </div>
          <table>
            <thead>
              <tr>
                <th>Course</th>
                <th>Instructor</th>
                <th>Price</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentCourses as $course): ?>
                <tr>
                  <td>
                    <div style="font-weight: 600;"><?= htmlspecialchars($course['title']) ?></div>
                    <div style="font-size: 0.8rem; color: var(--gray);">
                      <?= date('M j', strtotime($course['created_at'])) ?>
                    </div>
                  </td>
                  <td><?= htmlspecialchars($course['instructor']) ?></td>
                  <td>₦<?= number_format($course['price'], 2) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Recent Modules -->
    <?php if (!empty($recentModules)): ?>
      <div class="section">
        <div class="section-header">
          <div class="section-title">
            <h2><i class="fas fa-layer-group"></i> Recent Modules</h2>
          </div>
          <a href="modules.php" class="btn btn-outline">View All Modules</a>
        </div>
        <table>
          <thead>
            <tr>
              <th>Module Title</th>
              <th>Course</th>
              <th>Instructor</th>
              <th>Created</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentModules as $module): ?>
              <tr>
                <td><?= htmlspecialchars($module['title']) ?></td>
                <td><?= htmlspecialchars($module['course_title']) ?></td>
                <td><?= htmlspecialchars($module['instructor']) ?></td>
                <td><?= date('M j, Y', strtotime($module['created_at'])) ?></td>
                <td>
                  <div class="actions">
                    <a href="edit-module.php?id=<?= $module['id'] ?>" class="btn btn-sm btn-primary">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

  </main>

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

    // Auto-refresh dashboard every 60 seconds
    setInterval(() => {
      if (document.hasFocus() && window.location.pathname.includes('dashboard.php')) {
        location.reload();
      }
    }, 60000);

    // Action card hover effects
    document.querySelectorAll('.action-card').forEach(card => {
      card.addEventListener('mouseenter', function() {
        this.style.transform = 'translateY(-5px)';
        this.style.boxShadow = '0 10px 30px rgba(0,0,0,0.15)';
      });
      card.addEventListener('mouseleave', function() {
        this.style.transform = 'translateY(0)';
        this.style.boxShadow = 'var(--shadow-light)';
      });
    });

    // Stat card hover effects
    document.querySelectorAll('.stat-card').forEach(card => {
      card.addEventListener('mouseenter', function() {
        this.style.transform = 'translateY(-5px)';
        this.style.boxShadow = '0 10px 30px rgba(0,0,0,0.15)';
      });
      card.addEventListener('mouseleave', function() {
        this.style.transform = 'translateY(0)';
        this.style.boxShadow = 'var(--shadow)';
      });
    });
  </script>
</body>
</html>