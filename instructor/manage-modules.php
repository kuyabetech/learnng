<?php
require '../config.php';
requireLogin();

// Verify instructor role
$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

// Validate course ID
$course_id = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
if (!$course_id) {
    $_SESSION['error'] = "Course not specified.";
    header("Location: dashboard.php");
    exit;
}

// Verify instructor owns this course
$courseStmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND instructor_id = ?");
$courseStmt->execute([$course_id, $user['id']]);
$course = $courseStmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['error'] = "You don't have permission to manage this course.";
    header("Location: dashboard.php");
    exit;
}

$msg = '';
$error = '';
$edit_mode = false;
$edit_module_id = null;
$edit_module = null;

// Check if we're editing a module
if (isset($_GET['edit'])) {
    $edit_module_id = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($edit_module_id) {
        $editStmt = $pdo->prepare("SELECT * FROM modules WHERE id = ? AND course_id = ?");
        $editStmt->execute([$edit_module_id, $course_id]);
        $edit_module = $editStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($edit_module) {
            $edit_mode = true;
        } else {
            $_SESSION['error'] = "Module not found.";
            header("Location: manage-modules.php?course=" . $course_id);
            exit;
        }
    }
}

// Handle module deletion
if (isset($_GET['delete'])) {
    $delete_module_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
    if ($delete_module_id) {
        // Verify module belongs to this course
        $deleteStmt = $pdo->prepare("SELECT * FROM modules WHERE id = ? AND course_id = ?");
        $deleteStmt->execute([$delete_module_id, $course_id]);
        $module_to_delete = $deleteStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($module_to_delete) {
            try {
                // Check if module has lessons
                $lessonCountStmt = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE module_id = ?");
                $lessonCountStmt->execute([$delete_module_id]);
                $lesson_count = $lessonCountStmt->fetchColumn();
                
                if ($lesson_count > 0) {
                    // Move lessons to another module or ask for confirmation
                    if (isset($_GET['confirm']) && $_GET['confirm'] === 'true') {
                        // Move lessons to the first available module
                        $otherModuleStmt = $pdo->prepare("SELECT id FROM modules WHERE course_id = ? AND id != ? ORDER BY sort_order LIMIT 1");
                        $otherModuleStmt->execute([$course_id, $delete_module_id]);
                        $other_module = $otherModuleStmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($other_module) {
                            // Move lessons to other module
                            $moveStmt = $pdo->prepare("UPDATE lessons SET module_id = ? WHERE module_id = ?");
                            $moveStmt->execute([$other_module['id'], $delete_module_id]);
                        } else {
                            // No other module, set lessons to null
                            $nullStmt = $pdo->prepare("UPDATE lessons SET module_id = NULL WHERE module_id = ?");
                            $nullStmt->execute([$delete_module_id]);
                        }
                        
                        // Now delete the module
                        $deleteStmt = $pdo->prepare("DELETE FROM modules WHERE id = ?");
                        $deleteStmt->execute([$delete_module_id]);
                        
                        $_SESSION['success'] = "Module deleted successfully. Lessons have been moved.";
                        header("Location: manage-modules.php?course=" . $course_id);
                        exit;
                    } else {
                        // Show confirmation message
                        $_SESSION['warning'] = "This module contains {$lesson_count} lesson(s). Are you sure you want to delete it? Lessons will be moved to another module.";
                        header("Location: manage-modules.php?course=" . $course_id . "&delete=" . $delete_module_id . "&confirm=true");
                        exit;
                    }
                } else {
                    // No lessons, safe to delete
                    $deleteStmt = $pdo->prepare("DELETE FROM modules WHERE id = ?");
                    $deleteStmt->execute([$delete_module_id]);
                    
                    $_SESSION['success'] = "Module deleted successfully!";
                    header("Location: manage-modules.php?course=" . $course_id);
                    exit;
                }
            } catch (PDOException $e) {
                $_SESSION['error'] = "Error deleting module: " . $e->getMessage();
                header("Location: manage-modules.php?course=" . $course_id);
                exit;
            }
        }
    }
}

// Handle module reordering
if (isset($_POST['reorder_modules'])) {
    $order_data = json_decode($_POST['order_data'], true);
    
    try {
        $pdo->beginTransaction();
        
        foreach ($order_data as $item) {
            $stmt = $pdo->prepare("UPDATE modules SET sort_order = ? WHERE id = ? AND course_id = ?");
            $stmt->execute([$item['order'], $item['id'], $course_id]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true]);
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// Handle module submission (add or edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['reorder_modules'])) {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $sort_order = max(1, (int)($_POST['sort_order'] ?? 1));
    $is_published = isset($_POST['is_published']) ? 1 : 0;
    $is_edit = isset($_POST['module_id']);

    // Validate title
    if (empty($title)) {
        $error = "Module title is required.";
    } elseif (strlen($title) > 200) {
        $error = "Module title must be less than 200 characters.";
    } else {
        try {
            if ($is_edit) {
                // Update existing module
                $stmt = $pdo->prepare("
                    UPDATE modules 
                    SET title = ?, description = ?, sort_order = ?, is_published = ?
                    WHERE id = ? AND course_id = ?
                ");
                $stmt->execute([$title, $description, $sort_order, $is_published, $_POST['module_id'], $course_id]);
                $msg = "Module updated successfully!";
                $edit_mode = false;
            } else {
                // Insert new module
                $stmt = $pdo->prepare("
                    INSERT INTO modules (course_id, title, description, sort_order, is_published)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$course_id, $title, $description, $sort_order, $is_published]);
                $msg = "Module created successfully!";
            }
            
            // Clear POST data to reset form
            $_POST = [];
            
        } catch (PDOException $e) {
            $error = "Database error: Unable to save module. Please try again.";
            error_log("Module DB Error: " . $e->getMessage());
        }
    }
}

// Fetch all modules for this course
$modulesStmt = $pdo->prepare("
    SELECT m.*, 
           COUNT(l.id) as lesson_count,
           SUM(CASE WHEN l.content_type = 'video' THEN 1 ELSE 0 END) as video_count,
           SUM(CASE WHEN l.content_type = 'text' THEN 1 ELSE 0 END) as text_count,
           SUM(CASE WHEN l.content_type = 'pdf' THEN 1 ELSE 0 END) as pdf_count
    FROM modules m
    LEFT JOIN lessons l ON m.id = l.module_id
    WHERE m.course_id = ?
    GROUP BY m.id
    ORDER BY m.sort_order, m.id
");
$modulesStmt->execute([$course_id]);
$modules = $modulesStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch lessons without module for unassigned section
$unassignedStmt = $pdo->prepare("
    SELECT l.* 
    FROM lessons l
    WHERE l.course_id = ? AND l.module_id IS NULL
    ORDER BY l.order_num, l.id
");
$unassignedStmt->execute([$course_id]);
$unassigned_lessons = $unassignedStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Modules • <?= htmlspecialchars($course['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js"></script>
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

    /* Sidebar */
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

    .container {
      max-width: 1000px;
      margin: 0 auto;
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
    .breadcrumb {
      color: var(--gray);
      margin-bottom: 1.5rem;
      font-size: 0.9rem;
    }
    .breadcrumb a {
      color: var(--primary);
      text-decoration: none;
    }

    /* Alerts */
    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .alert-success {
      background: #e8f5f0;
      color: #047a5f;
      border-left: 4px solid var(--success);
    }
    .alert-danger {
      background: #fdf2f5;
      color: #c2255c;
      border-left: 4px solid var(--danger);
    }
    .alert-warning {
      background: #fff8e6;
      color: #cc8c00;
      border-left: 4px solid var(--warning);
    }

    /* Form Styling */
    .form-card {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }

    .form-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .form-header h2 {
      font-size: 1.4rem;
      display: flex;
      align-items: center;
      gap: 10px;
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

    input, textarea, select {
      width: 100%;
      padding: 0.85rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
      font-family: inherit;
    }

    input:focus, textarea:focus, select:focus {
      outline: none;
      border-color: var(--primary);
    }

    textarea {
      min-height: 100px;
      resize: vertical;
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 0.85rem 1.75rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      transition: background 0.2s, transform 0.2s;
    }

    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }

    .btn-success {
      background: var(--success);
    }

    .btn-success:hover {
      background: #05c592;
    }

    .btn-secondary {
      background: var(--gray);
    }

    .btn-secondary:hover {
      background: #5a6268;
    }

    .btn-danger {
      background: var(--danger);
    }

    .btn-danger:hover {
      background: #d32f2f;
    }

    .btn-sm {
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .btn-xs {
      padding: 0.25rem 0.75rem;
      font-size: 0.8rem;
    }

    /* Modules List */
    .modules-section {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }

    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .section-header h2 {
      font-size: 1.4rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .modules-list {
      display: flex;
      flex-direction: column;
      gap: 1rem;
    }

    .module-card {
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 1.5rem;
      background: var(--light);
      transition: transform 0.2s, box-shadow 0.2s;
      cursor: move;
    }

    .module-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 20px rgba(0,0,0,0.1);
    }

    .module-card.dragging {
      opacity: 0.5;
    }

    .module-card.unpublished {
      opacity: 0.7;
      background: #f8f9fa;
    }

    .module-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 1rem;
    }

    .module-info {
      flex: 1;
    }

    .module-title {
      font-size: 1.2rem;
      font-weight: 700;
      color: var(--dark);
      margin-bottom: 0.5rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .module-description {
      color: var(--gray);
      font-size: 0.95rem;
      margin: 0.5rem 0;
      line-height: 1.6;
    }

    .module-meta {
      display: flex;
      gap: 1.5rem;
      color: var(--gray);
      font-size: 0.9rem;
      margin: 0.5rem 0;
    }

    .module-actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    .module-lessons {
      margin-top: 1rem;
      padding: 1rem;
      background: white;
      border-radius: 6px;
      border: 1px solid var(--border);
    }

    .lessons-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1rem;
    }

    .lesson-list {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }

    .lesson-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0.75rem;
      background: var(--light);
      border-radius: 6px;
      border: 1px solid var(--border);
    }

    .lesson-title {
      font-weight: 600;
      color: var(--dark);
    }

    .lesson-type {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 0.25rem 0.75rem;
      border-radius: 50px;
      font-size: 0.85rem;
    }

    .lesson-type.text { background: #e3f2fd; color: #1565c0; }
    .lesson-type.video { background: #ffebee; color: #c62828; }
    .lesson-type.pdf { background: #e8f5e9; color: #2e7d32; }

    .lesson-actions {
      display: flex;
      gap: 0.5rem;
    }

    /* Unassigned Lessons */
    .unassigned-section {
      background: #fff8e6;
      padding: 2rem;
      border-radius: var(--radius);
      margin-bottom: 2rem;
    }

    .unassigned-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .unassigned-header h2 {
      font-size: 1.4rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    /* Status Badge */
    .status-badge {
      padding: 0.25rem 0.75rem;
      border-radius: 50px;
      font-size: 0.85rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .status-published {
      background: #d4edda;
      color: #155724;
    }

    .status-draft {
      background: #fff3cd;
      color: #856404;
    }

    /* Drag Handle */
    .drag-handle {
      cursor: move;
      color: var(--gray);
      padding: 0.5rem;
      border-radius: 4px;
      transition: background 0.2s;
    }

    .drag-handle:hover {
      background: var(--border);
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 3rem;
      color: var(--gray);
    }

    /* Modal */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0,0,0,0.5);
      z-index: 1000;
      align-items: center;
      justify-content: center;
    }

    .modal-content {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      max-width: 500px;
      width: 90%;
    }

    .modal-header {
      margin-bottom: 1.5rem;
    }

    .modal-title {
      font-size: 1.3rem;
      color: var(--danger);
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .modal-body {
      margin-bottom: 1.5rem;
      color: var(--gray);
    }

    .modal-actions {
      display: flex;
      gap: 1rem;
      justify-content: flex-end;
    }

    /* Checkbox */
    .checkbox-group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .checkbox-group input[type="checkbox"] {
      width: auto;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .main {
        padding: 1.5rem;
      }
      
      .form-card, .modules-section, .unassigned-section {
        padding: 1.5rem;
      }
      
      .module-header, .lessons-header {
        flex-direction: column;
        gap: 1rem;
      }
      
      .module-actions, .lesson-actions {
        width: 100%;
        justify-content: flex-start;
      }
      
      .module-meta {
        flex-wrap: wrap;
        gap: 0.75rem;
      }
    }

    @media (max-width: 480px) {
      .btn {
        width: 100%;
        justify-content: center;
      }
      
      .modal-actions {
        flex-direction: column;
      }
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
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="edit-course.php?id=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-edit"></i> Edit Course
    </a>
    <a href="manage-modules.php?course=<?= $course_id ?>" class="nav-item active">
      <i class="fas fa-layer-group"></i> Manage Modules
    </a>
    <a href="manage-lessons.php?course=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-book"></i> Manage Lessons
    </a>
    <a href="quizzes.php?course=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-question-circle"></i> Manage Quizzes
    </a>
    <a href="schedule-live.php?course=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-video"></i> Schedule Live Class
    </a>
    <a href="enrollments.php?course=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-users"></i> Enrollments
    </a>
    <div style="margin-top: 2rem; padding: 0 1.5rem;">
      <a href="../logout.php" class="nav-item" style="background: rgba(239, 71, 111, 0.2); color: white;">
        <i class="fas fa-sign-out-alt"></i> Logout
      </a>
    </div>
  </aside>

  <!-- Main Content -->
  <main class="main">
    <div class="container">
      <!-- Breadcrumb -->
      <div class="breadcrumb">
        <a href="dashboard.php">Dashboard</a> &gt; 
        <a href="edit-course.php?id=<?= $course_id ?>"><?= htmlspecialchars($course['title']) ?></a> &gt; 
        Manage Modules
      </div>

      <!-- Session Messages -->
      <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> 
          <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
        </div>
      <?php endif; ?>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i> 
          <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
      <?php endif; ?>

      <?php if (isset($_SESSION['warning'])): ?>
        <div class="alert alert-warning">
          <i class="fas fa-exclamation-triangle"></i> 
          <?= htmlspecialchars($_SESSION['warning']); unset($_SESSION['warning']); ?>
        </div>
      <?php endif; ?>

      <div class="page-header">
        <h1><i class="fas fa-layer-group"></i> Course Modules</h1>
        <p>Organize lessons into modules for: <strong><?= htmlspecialchars($course['title']) ?></strong></p>
      </div>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <!-- Add/Edit Module Form -->
      <div class="form-card">
        <div class="form-header">
          <h2>
            <i class="fas fa-<?= $edit_mode ? 'edit' : 'plus-circle' ?>"></i>
            <?= $edit_mode ? 'Edit Module' : 'Create New Module' ?>
          </h2>
          <?php if ($edit_mode): ?>
            <a href="manage-modules.php?course=<?= $course_id ?>" class="btn btn-secondary btn-sm">
              <i class="fas fa-times"></i> Cancel Edit
            </a>
          <?php endif; ?>
        </div>

        <form method="post" id="moduleForm">
          <?php if ($edit_mode): ?>
            <input type="hidden" name="module_id" value="<?= $edit_module['id'] ?>">
          <?php endif; ?>

          <div class="form-group">
            <label for="title">Module Title *</label>
            <input 
              type="text" 
              id="title" 
              name="title" 
              value="<?= htmlspecialchars($edit_mode ? $edit_module['title'] : ($_POST['title'] ?? '')) ?>" 
              required
              placeholder="e.g., Introduction to Web Development"
            >
          </div>

          <div class="form-group">
            <label for="description">Description (Optional)</label>
            <textarea 
              id="description" 
              name="description" 
              rows="3"
              placeholder="Brief description of what this module covers..."
            ><?= htmlspecialchars($edit_mode ? $edit_module['description'] : ($_POST['description'] ?? '')) ?></textarea>
          </div>

          <div class="form-group">
            <label for="sort_order">Order Number</label>
            <input 
              type="number" 
              id="sort_order" 
              name="sort_order" 
              value="<?= $edit_mode ? $edit_module['sort_order'] : ((int)($_POST['sort_order'] ?? count($modules) + 1)) ?>" 
              min="1"
            >
            <small style="color:var(--gray);">
              Modules are sorted by this number (lowest first). Drag to reorder below.
            </small>
          </div>

          <div class="form-group">
            <div class="checkbox-group">
              <input 
                type="checkbox" 
                id="is_published" 
                name="is_published" 
                <?= ($edit_mode ? $edit_module['is_published'] : ($_POST['is_published'] ?? 1)) ? 'checked' : '' ?>
              >
              <label for="is_published" style="display: inline; margin-bottom: 0;">
                Publish this module (visible to students)
              </label>
            </div>
          </div>

          <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 2rem;">
            <button type="submit" class="btn btn-success">
              <i class="fas fa-<?= $edit_mode ? 'save' : 'plus-circle' ?>"></i>
              <?= $edit_mode ? 'Update Module' : 'Create Module' ?>
            </button>
            
            <?php if ($edit_mode): ?>
              <button type="button" 
                      class="btn btn-danger" 
                      onclick="showDeleteModal(<?= $edit_module['id'] ?>, '<?= htmlspecialchars(addslashes($edit_module['title'])) ?>')">
                <i class="fas fa-trash"></i> Delete Module
              </button>
            <?php endif; ?>
            
            <a href="manage-modules.php?course=<?= $course_id ?>" class="btn btn-secondary">
              <i class="fas fa-times"></i> Cancel
            </a>
          </div>
        </form>
      </div>

      <!-- Modules List -->
      <div class="modules-section">
        <div class="section-header">
          <h2><i class="fas fa-list-ol"></i> Course Modules</h2>
          <div class="btn btn-sm" onclick="saveModuleOrder()">
            <i class="fas fa-save"></i> Save Order
          </div>
        </div>

        <div class="modules-list" id="modulesList">
          <?php if ($modules): ?>
            <?php foreach ($modules as $module): ?>
              <div class="module-card <?= !$module['is_published'] ? 'unpublished' : '' ?>" 
                   data-id="<?= $module['id'] ?>" 
                   data-order="<?= $module['sort_order'] ?>">
                <div class="module-header">
                  <div class="module-info">
                    <div class="module-title">
                      <span class="drag-handle">
                        <i class="fas fa-grip-vertical"></i>
                      </span>
                      <?= htmlspecialchars($module['title']) ?>
                      <span class="status-badge status-<?= $module['is_published'] ? 'published' : 'draft' ?>">
                        <i class="fas fa-<?= $module['is_published'] ? 'eye' : 'eye-slash' ?>"></i>
                        <?= $module['is_published'] ? 'Published' : 'Draft' ?>
                      </span>
                      <span style="background: var(--primary); color: white; padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.85rem;">
                        <i class="fas fa-book"></i> <?= $module['lesson_count'] ?> lesson<?= $module['lesson_count'] != 1 ? 's' : '' ?>
                      </span>
                    </div>
                    
                    <?php if ($module['description']): ?>
                      <div class="module-description">
                        <?= nl2br(htmlspecialchars($module['description'])) ?>
                      </div>
                    <?php endif; ?>
                    
                    <div class="module-meta">
                      <span>
                        <i class="fas fa-sort-numeric-down"></i> Order: <?= $module['sort_order'] ?>
                      </span>
                      <span>
                        <i class="fas fa-video"></i> Videos: <?= $module['video_count'] ?>
                      </span>
                      <span>
                        <i class="fas fa-font"></i> Texts: <?= $module['text_count'] ?>
                      </span>
                      <span>
                        <i class="fas fa-file-pdf"></i> PDFs: <?= $module['pdf_count'] ?>
                      </span>
                      <span>
                        <i class="fas fa-calendar"></i> Created: <?= date('M j, Y', strtotime($module['created_at'])) ?>
                      </span>
                    </div>
                  </div>
                  
                  <div class="module-actions">
                    <a href="manage-modules.php?course=<?= $course_id ?>&edit=<?= $module['id'] ?>" 
                       class="btn btn-success btn-sm"
                       title="Edit Module">
                      <i class="fas fa-edit"></i> Edit
                    </a>
                    <button type="button" 
                            class="btn btn-danger btn-sm"
                            onclick="showDeleteModal(<?= $module['id'] ?>, '<?= htmlspecialchars(addslashes($module['title'])) ?>')"
                            title="Delete Module">
                      <i class="fas fa-trash"></i> Delete
                    </button>
                    <a href="manage-lessons.php?course=<?= $course_id ?>&module=<?= $module['id'] ?>" 
                       class="btn btn-sm"
                       title="Manage Lessons">
                      <i class="fas fa-book"></i> Lessons
                    </a>
                  </div>
                </div>
                
                <?php 
                // Fetch lessons for this module
                $moduleLessonsStmt = $pdo->prepare("SELECT * FROM lessons WHERE module_id = ? ORDER BY order_num, id");
                $moduleLessonsStmt->execute([$module['id']]);
                $module_lessons = $moduleLessonsStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
                
                <?php if ($module_lessons): ?>
                  <div class="module-lessons">
                    <div class="lessons-header">
                      <h3 style="font-size: 1rem;">Lessons in this module:</h3>
                      <a href="manage-lessons.php?course=<?= $course_id ?>&module=<?= $module['id'] ?>" class="btn btn-xs">
                        <i class="fas fa-plus"></i> Add Lesson
                      </a>
                    </div>
                    
                    <div class="lesson-list">
                      <?php foreach ($module_lessons as $lesson): ?>
                        <div class="lesson-item">
                          <div class="lesson-title">
                            <?= htmlspecialchars($lesson['title']) ?>
                          </div>
                          <div style="display: flex; align-items: center; gap: 1rem;">
                            <span class="lesson-type <?= $lesson['content_type'] ?>">
                              <?php
                              $icon = 'fas fa-font';
                              if ($lesson['content_type'] === 'video') $icon = 'fas fa-video';
                              if ($lesson['content_type'] === 'pdf') $icon = 'fas fa-file-pdf';
                              ?>
                              <i class="<?= $icon ?>"></i>
                              <?= ucfirst($lesson['content_type']) ?>
                            </span>
                            <div class="lesson-actions">
                              <a href="manage-lessons.php?course=<?= $course_id ?>&edit=<?= $lesson['id'] ?>" 
                                 class="btn btn-xs btn-success"
                                 title="Edit Lesson">
                                <i class="fas fa-edit"></i>
                              </a>
                              <a href="manage-lessons.php?course=<?= $course_id ?>&delete=<?= $lesson['id'] ?>" 
                                 class="btn btn-xs btn-danger"
                                 title="Delete Lesson"
                                 onclick="return confirm('Delete this lesson?')">
                                <i class="fas fa-trash"></i>
                              </a>
                            </div>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php else: ?>
                  <div style="text-align: center; padding: 1rem; color: var(--gray);">
                    <i class="fas fa-book-open"></i> No lessons in this module yet.
                    <a href="manage-lessons.php?course=<?= $course_id ?>&module=<?= $module['id'] ?>" style="margin-left: 0.5rem; color: var(--primary);">
                      Add first lesson
                    </a>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty-state">
              <i class="fas fa-layer-group" style="font-size: 3rem; margin-bottom: 1rem; color: var(--gray);"></i>
              <h3>No Modules Yet</h3>
              <p>Create your first module using the form above.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Unassigned Lessons -->
      <?php if ($unassigned_lessons): ?>
        <div class="unassigned-section">
          <div class="unassigned-header">
            <h2><i class="fas fa-exclamation-triangle"></i> Unassigned Lessons</h2>
            <span><?= count($unassigned_lessons) ?> lesson<?= count($unassigned_lessons) !== 1 ? 's' : '' ?></span>
          </div>
          
          <div class="lesson-list">
            <?php foreach ($unassigned_lessons as $lesson): ?>
              <div class="lesson-item">
                <div class="lesson-title">
                  <?= htmlspecialchars($lesson['title']) ?>
                </div>
                <div style="display: flex; align-items: center; gap: 1rem;">
                  <span class="lesson-type <?= $lesson['content_type'] ?>">
                    <?php
                    $icon = 'fas fa-font';
                    if ($lesson['content_type'] === 'video') $icon = 'fas fa-video';
                    if ($lesson['content_type'] === 'pdf') $icon = 'fas fa-file-pdf';
                    ?>
                    <i class="<?= $icon ?>"></i>
                    <?= ucfirst($lesson['content_type']) ?>
                  </span>
                  <select class="assign-module-select" data-lesson-id="<?= $lesson['id'] ?>"
                          onchange="assignLessonToModule(<?= $lesson['id'] ?>, this.value)">
                    <option value="">Assign to module...</option>
                    <?php foreach ($modules as $module): ?>
                      <option value="<?= $module['id'] ?>"><?= htmlspecialchars($module['title']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <div class="lesson-actions">
                    <a href="manage-lessons.php?course=<?= $course_id ?>&edit=<?= $lesson['id'] ?>" 
                       class="btn btn-xs btn-success"
                       title="Edit Lesson">
                      <i class="fas fa-edit"></i>
                    </a>
                    <a href="manage-lessons.php?course=<?= $course_id ?>&delete=<?= $lesson['id'] ?>" 
                       class="btn btn-xs btn-danger"
                       title="Delete Lesson"
                       onclick="return confirm('Delete this lesson?')">
                      <i class="fas fa-trash"></i>
                    </a>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <!-- Delete Confirmation Modal -->
  <div class="modal" id="deleteModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title">
          <i class="fas fa-exclamation-triangle"></i> Delete Module
        </h3>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete <strong id="moduleTitle"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone.
          Any lessons in this module will be moved to unassigned.
        </p>
      </div>
      <div class="modal-actions">
        <a href="#" id="confirmDelete" class="btn btn-danger">
          <i class="fas fa-trash"></i> Yes, Delete
        </a>
        <button type="button" class="btn btn-secondary" onclick="hideDeleteModal()">
          <i class="fas fa-times"></i> Cancel
        </button>
      </div>
    </div>
  </div>

  <script>
    // Initialize Sortable for module ordering
    document.addEventListener('DOMContentLoaded', function() {
      const modulesList = document.getElementById('modulesList');
      if (modulesList) {
        Sortable.create(modulesList, {
          animation: 150,
          handle: '.drag-handle',
          ghostClass: 'dragging',
          onEnd: function() {
            // Update order numbers visually
            const modules = modulesList.querySelectorAll('.module-card');
            modules.forEach((module, index) => {
              module.setAttribute('data-order', index + 1);
              const orderSpan = module.querySelector('.module-meta span:first-child');
              if (orderSpan) {
                orderSpan.innerHTML = `<i class="fas fa-sort-numeric-down"></i> Order: ${index + 1}`;
              }
            });
          }
        });
      }
      
      // Sidebar toggle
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
    });

    // Save module order to database
    function saveModuleOrder() {
      const modules = document.querySelectorAll('.module-card');
      const orderData = [];
      
      modules.forEach((module, index) => {
        const moduleId = module.getAttribute('data-id');
        orderData.push({
          id: moduleId,
          order: index + 1
        });
      });
      
      // Show loading
      const saveBtn = document.querySelector('[onclick="saveModuleOrder()"]');
      const originalHtml = saveBtn.innerHTML;
      saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
      saveBtn.disabled = true;
      
      // Send to server
      fetch('', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'reorder_modules=1&order_data=' + JSON.stringify(orderData)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showNotification('Module order saved successfully!', 'success');
        } else {
          showNotification('Error saving order: ' + data.error, 'error');
        }
      })
      .catch(error => {
        showNotification('Network error: ' + error.message, 'error');
      })
      .finally(() => {
        saveBtn.innerHTML = originalHtml;
        saveBtn.disabled = false;
      });
    }

    // Assign lesson to module
    function assignLessonToModule(lessonId, moduleId) {
      if (!moduleId) return;
      
      // Show loading
      const select = document.querySelector(`select[data-lesson-id="${lessonId}"]`);
      const originalHtml = select.innerHTML;
      select.innerHTML = '<option value="">Assigning...</option>';
      select.disabled = true;
      
      // Send to server
      fetch('assign-lesson.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'lesson_id=' + lessonId + '&module_id=' + moduleId + '&course_id=<?= $course_id ?>'
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showNotification('Lesson assigned to module!', 'success');
          // Remove the lesson item from unassigned list
          const lessonItem = select.closest('.lesson-item');
          if (lessonItem) {
            lessonItem.remove();
          }
        } else {
          showNotification('Error: ' + data.error, 'error');
          select.innerHTML = originalHtml;
          select.disabled = false;
        }
      })
      .catch(error => {
        showNotification('Network error: ' + error.message, 'error');
        select.innerHTML = originalHtml;
        select.disabled = false;
      });
    }

    // Delete modal functions
    function showDeleteModal(moduleId, moduleTitle) {
      document.getElementById('moduleTitle').textContent = moduleTitle;
      document.getElementById('confirmDelete').href = `manage-modules.php?course=<?= $course_id ?>&delete=${moduleId}`;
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

    // Notification function
    function showNotification(message, type = 'success') {
      const alert = document.createElement('div');
      alert.className = `alert alert-${type}`;
      alert.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
        ${message}
      `;
      
      const container = document.querySelector('.container');
      const firstAlert = container.querySelector('.alert');
      if (firstAlert) {
        container.insertBefore(alert, firstAlert);
      } else {
        const pageHeader = document.querySelector('.page-header');
        container.insertBefore(alert, pageHeader.nextSibling);
      }
      
      // Auto remove after 5 seconds
      setTimeout(() => {
        alert.remove();
      }, 5000);
    }

    // Warn before leaving if there's unsaved changes in form
    let formChanged = false;
    const form = document.getElementById('moduleForm');
    
    if (form) {
      const initialValues = {};
      ['title', 'description', 'sort_order'].forEach(field => {
        const element = form.elements[field];
        if (element) {
          initialValues[field] = element.value;
        }
      });

      form.addEventListener('input', function() {
        formChanged = true;
      });

      form.addEventListener('submit', function() {
        formChanged = false;
      });

      window.addEventListener('beforeunload', function(e) {
        if (formChanged) {
          e.preventDefault();
          e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
        }
      });
    }
  </script>
</body>
</html>