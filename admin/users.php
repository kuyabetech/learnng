<?php
require '../config.php';
requireLogin();

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle search and filters
$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? 'active';

// Build query with filters
$query = "
    SELECT 
        u.id,
        u.username,
        u.email,
        u.name,
        u.role,
        u.avatar,
        u.created_at,
        u.last_login,
        (SELECT COUNT(*) FROM courses WHERE instructor_id = u.id) as course_count,
        (SELECT COUNT(*) FROM enrollments WHERE user_id = u.id) as enrollment_count,
        (SELECT COUNT(*) FROM enrollments WHERE user_id = u.id AND paid = 1) as paid_enrollments,
        (SELECT COUNT(*) FROM progress p JOIN lessons l ON p.lesson_id = l.id JOIN courses c ON l.course_id = c.id WHERE p.user_id = u.id AND p.completed = 1) as completed_lessons
    FROM users u
    WHERE 1=1
";

$params = [];

// Apply search filter
if (!empty($search)) {
    $query .= " AND (u.username LIKE ? OR u.email LIKE ? OR u.name LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Apply role filter
if (!empty($role_filter) && in_array($role_filter, ['admin', 'instructor', 'student'])) {
    $query .= " AND u.role = ?";
    $params[] = $role_filter;
}

// Apply status filter (active/inactive based on last login)
if ($status_filter === 'active') {
    $query .= " AND (u.last_login IS NOT NULL AND u.last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY))";
} elseif ($status_filter === 'inactive') {
    $query .= " AND (u.last_login IS NULL OR u.last_login < DATE_SUB(NOW(), INTERVAL 30 DAY))";
}

// Add sorting
$sort_by = $_GET['sort'] ?? 'created_at';
$sort_order = $_GET['order'] ?? 'desc';
$allowed_sort = ['username', 'email', 'role', 'created_at', 'last_login', 'course_count', 'enrollment_count'];
$sort_by = in_array($sort_by, $allowed_sort) ? $sort_by : 'created_at';
$sort_order = $sort_order === 'asc' ? 'asc' : 'desc';
$query .= " ORDER BY $sort_by $sort_order";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_users = count($users);
$admins = count(array_filter($users, fn($u) => $u['role'] === 'admin'));
$instructors = count(array_filter($users, fn($u) => $u['role'] === 'instructor'));
$students = count(array_filter($users, fn($u) => $u['role'] === 'student'));
$active_users = count(array_filter($users, fn($u) => 
    $u['last_login'] && strtotime($u['last_login']) >= strtotime('-30 days')
));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Users • LearnNG</title>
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
    .stat-admin .stat-value { color: var(--warning); }
    .stat-instructor .stat-value { color: var(--info); }
    .stat-student .stat-value { color: var(--success); }
    .stat-active .stat-value { color: var(--primary); }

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

    /* Users Table */
    .users-table {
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

    /* User Info */
    .user-info {
      display: flex;
      align-items: center;
      gap: 1rem;
    }
    .user-avatar {
      width: 50px;
      height: 50px;
      border-radius: 50%;
      object-fit: cover;
      border: 3px solid var(--light);
    }
    .user-details h4 {
      font-weight: 600;
      margin-bottom: 0.25rem;
      color: var(--dark);
    }
    .user-details p {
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
    .badge-admin { background: rgba(255, 158, 0, 0.15); color: var(--warning); }
    .badge-instructor { background: rgba(17, 138, 178, 0.15); color: var(--info); }
    .badge-student { background: rgba(6, 214, 160, 0.15); color: var(--success); }
    .badge-active { background: rgba(67, 97, 238, 0.15); color: var(--primary); }
    .badge-inactive { background: rgba(108, 117, 125, 0.15); color: var(--gray); }

    /* Stats Badges */
    .stats-badges {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    .stat-badge {
      padding: 0.25rem 0.5rem;
      border-radius: 4px;
      font-size: 0.75rem;
      display: inline-flex;
      align-items: center;
      gap: 4px;
      background: var(--light);
      color: var(--dark);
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
      .users-table {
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
    <a href="users.php" class="nav-item active">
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
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="page-header">
      <h1><i class="fas fa-users"></i> Manage Users</h1>
      <p class="page-subtitle">View and manage all users on the platform</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-value"><?= $total_users ?></div>
        <div class="stat-label">Total Users</div>
      </div>
      <div class="stat-card stat-admin">
        <div class="stat-value"><?= $admins ?></div>
        <div class="stat-label">Administrators</div>
      </div>
      <div class="stat-card stat-instructor">
        <div class="stat-value"><?= $instructors ?></div>
        <div class="stat-label">Instructors</div>
      </div>
      <div class="stat-card stat-student">
        <div class="stat-value"><?= $students ?></div>
        <div class="stat-label">Students</div>
      </div>
      <div class="stat-card stat-active">
        <div class="stat-value"><?= $active_users ?></div>
        <div class="stat-label">Active (30 days)</div>
      </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
      <div class="filter-header">
        <div class="filter-title">
          <i class="fas fa-filter"></i> Filter Users
        </div>
        <div>
          <a href="users.php" class="btn btn-outline">
            <i class="fas fa-redo"></i> Reset Filters
          </a>
        </div>
      </div>
      
      <form method="get" class="filter-form">
        <div class="filter-group">
          <label for="search">Search</label>
          <input type="text" id="search" name="search" 
                 placeholder="Search by username, email, or name..." 
                 value="<?= htmlspecialchars($search) ?>">
        </div>
        
        <div class="filter-group">
          <label for="role">Role</label>
          <select id="role" name="role">
            <option value="">All Roles</option>
            <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Administrator</option>
            <option value="instructor" <?= $role_filter === 'instructor' ? 'selected' : '' ?>>Instructor</option>
            <option value="student" <?= $role_filter === 'student' ? 'selected' : '' ?>>Student</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="status">Status</label>
          <select id="status" name="status">
            <option value="all">All Users</option>
            <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Active (Last 30 days)</option>
            <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
        
        <div class="filter-group">
          <label for="sort">Sort By</label>
          <select id="sort" name="sort">
            <option value="created_at" <?= $sort_by === 'created_at' ? 'selected' : '' ?>>Date Created</option>
            <option value="username" <?= $sort_by === 'username' ? 'selected' : '' ?>>Username</option>
            <option value="email" <?= $sort_by === 'email' ? 'selected' : '' ?>>Email</option>
            <option value="role" <?= $sort_by === 'role' ? 'selected' : '' ?>>Role</option>
            <option value="last_login" <?= $sort_by === 'last_login' ? 'selected' : '' ?>>Last Login</option>
            <option value="course_count" <?= $sort_by === 'course_count' ? 'selected' : '' ?>>Courses Created</option>
            <option value="enrollment_count" <?= $sort_by === 'enrollment_count' ? 'selected' : '' ?>>Enrollments</option>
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
          <a href="add-user.php" class="btn btn-success">
            <i class="fas fa-plus"></i> Add User
          </a>
        </div>
      </form>
    </div>

    <!-- Users Table -->
    <div class="users-table">
      <?php if (empty($users)): ?>
        <div class="empty-state">
          <i class="fas fa-users"></i>
          <h3>No Users Found</h3>
          <p>No users match your search criteria.</p>
          <a href="users.php" class="btn btn-primary" style="margin-top: 1rem;">
            <i class="fas fa-redo"></i> Clear Filters
          </a>
        </div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th>User</th>
              <th>Role & Status</th>
              <th>Activity</th>
              <th>Statistics</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $user): 
              $is_active = $user['last_login'] && strtotime($user['last_login']) >= strtotime('-30 days');
            ?>
              <tr>
                <td>
                  <div class="user-info">
                    <img src="<?= htmlspecialchars($user['avatar'] ?: '../assets/default-avatar.png') ?>" 
                         alt="<?= htmlspecialchars($user['username']) ?>" 
                         class="user-avatar">
                    <div class="user-details">
                      <h4><?= htmlspecialchars($user['name'] ?: $user['username']) ?></h4>
                      <p><?= htmlspecialchars($user['email']) ?></p>
                      <p style="font-size: 0.85rem; color: var(--gray); margin-top: 0.25rem;">
                        <i class="far fa-calendar"></i> Joined: <?= date('M j, Y', strtotime($user['created_at'])) ?>
                      </p>
                    </div>
                  </div>
                </td>
                
                <td>
                  <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <span class="badge badge-<?= $user['role'] ?>">
                      <i class="fas fa-<?= $user['role'] === 'admin' ? 'shield-alt' : ($user['role'] === 'instructor' ? 'chalkboard-teacher' : 'user') ?>"></i>
                      <?= ucfirst($user['role']) ?>
                    </span>
                    
                    <span class="badge <?= $is_active ? 'badge-active' : 'badge-inactive' ?>">
                      <i class="fas fa-<?= $is_active ? 'check-circle' : 'times-circle' ?>"></i>
                      <?= $is_active ? 'Active' : 'Inactive' ?>
                    </span>
                    
                    <?php if ($user['last_login']): ?>
                      <div style="font-size: 0.85rem; color: var(--gray);">
                        <i class="fas fa-sign-in-alt"></i> 
                        Last login: <?= date('M j, g:i a', strtotime($user['last_login'])) ?>
                      </div>
                    <?php else: ?>
                      <div style="font-size: 0.85rem; color: var(--gray);">
                        <i class="fas fa-exclamation-circle"></i> Never logged in
                      </div>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <?php if ($user['role'] === 'instructor'): ?>
                      <span class="stat-badge">
                        <i class="fas fa-book"></i> <?= $user['course_count'] ?> courses created
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'student'): ?>
                      <span class="stat-badge">
                        <i class="fas fa-graduation-cap"></i> <?= $user['completed_lessons'] ?> lessons completed
                      </span>
                    <?php endif; ?>
                    
                    <span class="stat-badge">
                      <i class="fas fa-users"></i> <?= $user['enrollment_count'] ?> enrollments
                    </span>
                    
                    <?php if ($user['paid_enrollments'] > 0): ?>
                      <span class="stat-badge" style="background: rgba(6, 214, 160, 0.1); color: var(--success);">
                        <i class="fas fa-check-circle"></i> <?= $user['paid_enrollments'] ?> paid enrollments
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div class="stats-badges">
                    <?php if ($user['course_count'] > 0): ?>
                      <span class="stat-badge" style="background: rgba(239, 71, 111, 0.1); color: var(--danger);">
                        <i class="fas fa-book"></i> Courses: <?= $user['course_count'] ?>
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($user['enrollment_count'] > 0): ?>
                      <span class="stat-badge" style="background: rgba(67, 97, 238, 0.1); color: var(--primary);">
                        <i class="fas fa-users"></i> Enrollments: <?= $user['enrollment_count'] ?>
                      </span>
                    <?php endif; ?>
                    
                    <?php if ($user['completed_lessons'] > 0): ?>
                      <span class="stat-badge" style="background: rgba(6, 214, 160, 0.1); color: var(--success);">
                        <i class="fas fa-check-circle"></i> Completed: <?= $user['completed_lessons'] ?>
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                
                <td>
                  <div class="actions">
                    <a href="edit-user.php?id=<?= $user['id'] ?>" 
                       class="btn btn-sm btn-primary"
                       title="Edit User">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    
                    <?php if ($user['role'] === 'instructor'): ?>
                      <a href="courses.php?instructor=<?= $user['id'] ?>" 
                         class="btn btn-sm btn-info"
                         title="View Courses">
                        <i class="fas fa-book"></i> Courses
                      </a>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'student'): ?>
                      <a href="student-progress.php?id=<?= $user['id'] ?>" 
                         class="btn btn-sm btn-warning"
                         title="View Progress">
                        <i class="fas fa-chart-line"></i> Progress
                      </a>
                    <?php endif; ?>
                    
                    <button class="btn btn-sm btn-danger"
                            onclick="confirmDelete(<?= $user['id'] ?>, '<?= htmlspecialchars(addslashes($user['username'])) ?>')"
                            title="Delete User">
                      <i class="fas fa-trash"></i> Delete
                    </button>
                  </div>
                  
                  <div style="margin-top: 0.5rem; display: flex; gap: 0.25rem; flex-wrap: wrap;">
                    <?php if ($user['role'] !== 'admin'): ?>
                      <form method="post" action="change-role.php" style="display: inline;">
                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="new_role" value="admin">
                        <button type="submit" class="btn btn-sm btn-outline" 
                                style="font-size: 0.75rem; padding: 0.3rem 0.6rem;"
                                onclick="return confirm('Make <?= htmlspecialchars($user['username']) ?> an admin?')">
                          <i class="fas fa-shield-alt"></i> Make Admin
                        </button>
                      </form>
                    <?php endif; ?>
                    
                    <?php if ($user['role'] === 'student'): ?>
                      <form method="post" action="change-role.php" style="display: inline;">
                        <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="new_role" value="instructor">
                        <button type="submit" class="btn btn-sm btn-outline" 
                                style="font-size: 0.75rem; padding: 0.3rem 0.6rem;"
                                onclick="return confirm('Make <?= htmlspecialchars($user['username']) ?> an instructor?')">
                          <i class="fas fa-chalkboard-teacher"></i> Make Instructor
                        </button>
                      </form>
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
    <?php if (!empty($users)): ?>
      <div style="background: white; padding: 1rem; border-radius: var(--radius); box-shadow: var(--shadow-light);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
          <div>
            <strong><?= $total_users ?></strong> users found
            <?php if ($search || $role_filter || $status_filter !== 'all'): ?>
              <span style="color: var(--gray); font-size: 0.9rem;">
                (filtered from total)
              </span>
            <?php endif; ?>
          </div>
          
          <div style="display: flex; gap: 2rem; font-size: 0.9rem;">
            <div>
              <strong><?= $admins ?></strong> admins
              <span style="color: var(--gray);">•</span>
              <strong><?= $instructors ?></strong> instructors
              <span style="color: var(--gray);">•</span>
              <strong><?= $students ?></strong> students
            </div>
            
            <div>
              <strong><?= $active_users ?></strong> active users
              <span style="color: var(--gray);">•</span>
              <strong><?= $total_users - $active_users ?></strong> inactive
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
          <i class="fas fa-exclamation-triangle"></i> Delete User
        </h3>
      </div>
      <div style="margin-bottom: 1.5rem; color: var(--gray);">
        <p>Are you sure you want to delete <strong id="deleteUserName"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This will permanently delete:
        </p>
        <ul style="margin-left: 1.5rem; margin-top: 0.5rem; color: var(--gray); font-size: 0.9rem;">
          <li>User account and profile</li>
          <li>All courses created (if instructor)</li>
          <li>All enrollments and progress</li>
          <li>All submissions and certificates</li>
        </ul>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 1rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone!
        </p>
      </div>
      <div style="display: flex; gap: 1rem; justify-content: flex-end;">
        <form method="post" action="delete-user.php" id="deleteForm">
          <input type="hidden" name="user_id" id="delete_user_id">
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
    function confirmDelete(userId, userName) {
      document.getElementById('deleteUserName').textContent = userName;
      document.getElementById('delete_user_id').value = userId;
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
    const filterSelects = document.querySelectorAll('#role, #status, #sort, #order');
    filterSelects.forEach(select => {
      select.addEventListener('change', function() {
        if (this.value) {
          this.closest('form').submit();
        }
      });
    });

    // Highlight inactive users
    document.querySelectorAll('tr').forEach(row => {
      const inactiveBadge = row.querySelector('.badge-inactive');
      if (inactiveBadge) {
        row.style.borderLeft = '4px solid var(--gray)';
        row.style.opacity = '0.8';
      }
    });
  </script>
</body>
</html>