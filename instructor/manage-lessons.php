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
    $_SESSION['msg'] = "Course not specified.";
    header("Location: dashboard.php");
    exit;
}

// Verify instructor owns this course
$stmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND instructor_id = ?");
$stmt->execute([$course_id, $user['id']]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['msg'] = "You don't have permission to manage this course.";
    header("Location: dashboard.php");
    exit;
}

// Get module filter if specified
$module_id = filter_input(INPUT_GET, 'module', FILTER_VALIDATE_INT);
$module_filter = $module_id !== null ? $module_id : null;

// Get all modules for this course
$modulesStmt = $pdo->prepare("SELECT * FROM modules WHERE course_id = ? ORDER BY sort_order, title");
$modulesStmt->execute([$course_id]);
$all_modules = $modulesStmt->fetchAll(PDO::FETCH_ASSOC);

$msg = '';
$error = '';
$edit_mode = false;
$edit_lesson_id = null;
$edit_lesson = null;

// Check if we're editing a lesson
if (isset($_GET['edit'])) {
    $edit_lesson_id = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($edit_lesson_id) {
        $editStmt = $pdo->prepare("
            SELECT l.*, m.title as module_title 
            FROM lessons l 
            LEFT JOIN modules m ON l.module_id = m.id 
            WHERE l.id = ? AND l.course_id = ?
        ");
        $editStmt->execute([$edit_lesson_id, $course_id]);
        $edit_lesson = $editStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($edit_lesson) {
            $edit_mode = true;
        } else {
            $_SESSION['error'] = "Lesson not found.";
            header("Location: manage-lessons.php?course=" . $course_id);
            exit;
        }
    }
}

// Handle lesson deletion
if (isset($_GET['delete'])) {
    $delete_lesson_id = filter_input(INPUT_GET, 'delete', FILTER_VALIDATE_INT);
    if ($delete_lesson_id) {
        // Verify lesson belongs to this course
        $deleteStmt = $pdo->prepare("SELECT * FROM lessons WHERE id = ? AND course_id = ?");
        $deleteStmt->execute([$delete_lesson_id, $course_id]);
        $lesson_to_delete = $deleteStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($lesson_to_delete) {
            try {
                // Delete lesson discussions first if they exist
                $pdo->prepare("DELETE FROM lesson_discussions WHERE lesson_id = ?")->execute([$delete_lesson_id]);
                
                // Delete lesson files if it's a PDF
                if ($lesson_to_delete['content_type'] === 'pdf' && $lesson_to_delete['content_url']) {
                    $file_path = '../' . $lesson_to_delete['content_url'];
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
                
                // Delete the lesson
                $deleteStmt = $pdo->prepare("DELETE FROM lessons WHERE id = ?");
                $deleteStmt->execute([$delete_lesson_id]);
                
                $_SESSION['success'] = "Lesson deleted successfully!";
                header("Location: manage-lessons.php?course=" . $course_id);
                exit;
            } catch (PDOException $e) {
                $_SESSION['error'] = "Error deleting lesson: " . $e->getMessage();
                header("Location: manage-lessons.php?course=" . $course_id);
                exit;
            }
        }
    }
}

// Handle lesson submission (add or edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $content_type = $_POST['content_type'] ?? 'text';
    $order_num = max(1, (int)($_POST['order_num'] ?? 1));
    $content_url = '';
    $is_edit = isset($_POST['lesson_id']);
    
    // Handle module assignment
    $module_id_post = !empty($_POST['module_id']) ? (int)$_POST['module_id'] : null;
    if ($module_id_post === 0) $module_id_post = null; // Handle "0" as unassigned
    
    // Validate module belongs to course if provided
    if ($module_id_post) {
        $moduleCheck = $pdo->prepare("SELECT id FROM modules WHERE id = ? AND course_id = ?");
        $moduleCheck->execute([$module_id_post, $course_id]);
        if (!$moduleCheck->fetch()) {
            $module_id_post = null; // Invalid module
        }
    }

    // Validate title
    if (empty($title)) {
        $error = "Lesson title is required.";
    } else {
        if ($content_type === 'text') {
            // Text content
            $content_url = trim($_POST['text_content'] ?? '');
        } elseif ($content_type === 'video') {
            // YouTube URL validation
            $url = trim($_POST['video_url'] ?? '');
            if (empty($url)) {
                $error = "Please provide a YouTube URL.";
            } else {
                // Basic YouTube URL check
                if (!preg_match('%(?:youtube\.com|youtu\.be)%', $url)) {
                    $error = "Only YouTube URLs are supported (e.g., https://youtube.com/watch?v=...).";
                } else {
                    $content_url = $url;
                }
            }
        } elseif ($content_type === 'pdf') {
            // Handle PDF upload or existing file
            if (isset($_FILES['pdf_file']['name']) && !empty($_FILES['pdf_file']['name'])) {
                // New file upload
                $file = $_FILES['pdf_file'];
                
                // Check for upload errors
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $upload_errors = [
                        UPLOAD_ERR_INI_SIZE => 'File too large (exceeds PHP upload limit).',
                        UPLOAD_ERR_FORM_SIZE => 'File too large (exceeds form limit).',
                        UPLOAD_ERR_PARTIAL => 'File partially uploaded.',
                        UPLOAD_ERR_NO_FILE => 'No file selected.',
                        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
                        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                        UPLOAD_ERR_EXTENSION => 'File upload stopped by extension.'
                    ];
                    $error = "Upload failed: " . ($upload_errors[$file['error']] ?? 'Unknown error.');
                } 
                // Validate file type
                elseif ($file['type'] !== 'application/pdf') {
                    $error = "Only PDF files are allowed. Please upload a .pdf file.";
                } 
                // Validate file size (20MB)
                elseif ($file['size'] > 20 * 1024 * 1024) {
                    $error = "File too large. Maximum size: 20MB.";
                } else {
                    // Ensure uploads directory exists
                    $uploadDir = '../uploads/';
                    if (!is_dir($uploadDir)) {
                        if (!mkdir($uploadDir, 0755, true)) {
                            $error = "Failed to create 'uploads' folder. Check directory permissions.";
                        }
                    }
                    
                    if (!$error) {
                        // Generate unique filename
                        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $filename = 'lesson_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        $targetPath = $uploadDir . $filename;
                        
                        // Move uploaded file
                        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                            $content_url = 'uploads/' . $filename;
                            
                            // Delete old PDF file if editing
                            if ($is_edit && isset($_POST['old_content_url']) && $_POST['old_content_url']) {
                                $old_file = '../' . $_POST['old_content_url'];
                                if (file_exists($old_file)) {
                                    unlink($old_file);
                                }
                            }
                        } else {
                            $error = "Failed to save file. Check that the 'uploads' folder is writable.";
                        }
                    }
                }
            } elseif ($is_edit && isset($_POST['old_content_url'])) {
                // Keep existing file when editing
                $content_url = $_POST['old_content_url'];
            } else {
                $error = "Please select a PDF file to upload.";
            }
        }

        // Save to database if no errors
        if (!$error) {
            try {
                if ($is_edit) {
                    // Update existing lesson
                    $stmt = $pdo->prepare("
                        UPDATE lessons 
                        SET title = ?, content_type = ?, content_url = ?, order_num = ?, module_id = ?
                        WHERE id = ? AND course_id = ?
                    ");
                    $stmt->execute([$title, $content_type, $content_url, $order_num, $module_id_post, $_POST['lesson_id'], $course_id]);
                    $msg = "Lesson updated successfully!";
                    $edit_mode = false;
                } else {
                    // Insert new lesson
                    $stmt = $pdo->prepare("
                        INSERT INTO lessons (course_id, module_id, title, content_type, content_url, order_num)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$course_id, $module_id_post, $title, $content_type, $content_url, $order_num]);
                    $msg = "Lesson added successfully!";
                }
                
                // Clear POST data to reset form
                $_POST = [];
                
                // Redirect to refresh module filter if needed
                if ($module_filter !== null && !$is_edit) {
                    header("Location: manage-lessons.php?course=$course_id&module=$module_filter");
                    exit;
                }
                
            } catch (PDOException $e) {
                $error = "Database error: Unable to save lesson. Please try again.";
                error_log("Lesson DB Error: " . $e->getMessage());
            }
        }
    }
}

// Fetch lessons based on module filter
if ($module_filter !== null) {
    if ($module_filter == 0) {
        // Show unassigned lessons
        $lessonsStmt = $pdo->prepare("
            SELECT l.*, m.title as module_title 
            FROM lessons l 
            LEFT JOIN modules m ON l.module_id = m.id 
            WHERE l.course_id = ? AND l.module_id IS NULL 
            ORDER BY l.order_num, l.id
        ");
        $lessonsStmt->execute([$course_id]);
    } else {
        // Show lessons for specific module
        $lessonsStmt = $pdo->prepare("
            SELECT l.*, m.title as module_title 
            FROM lessons l 
            LEFT JOIN modules m ON l.module_id = m.id 
            WHERE l.course_id = ? AND l.module_id = ? 
            ORDER BY l.order_num, l.id
        ");
        $lessonsStmt->execute([$course_id, $module_filter]);
    }
} else {
    // Show all lessons with module info
    $lessonsStmt = $pdo->prepare("
        SELECT l.*, m.title as module_title 
        FROM lessons l 
        LEFT JOIN modules m ON l.module_id = m.id 
        WHERE l.course_id = ? 
        ORDER BY 
            CASE WHEN m.sort_order IS NULL THEN 999 ELSE m.sort_order END,
            m.title,
            l.order_num, 
            l.id
    ");
    $lessonsStmt->execute([$course_id]);
}
$lessons = $lessonsStmt->fetchAll(PDO::FETCH_ASSOC);

// Get unassigned lessons count
$unassignedStmt = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE course_id = ? AND module_id IS NULL");
$unassignedStmt->execute([$course_id]);
$unassigned_count = $unassignedStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Lessons • <?= htmlspecialchars($course['title']) ?></title>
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
      max-width: 1200px;
      margin: 0 auto;
    }

    .page-header {
      margin-bottom: 1.5rem;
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
      box-shadow: 0 2px 8px rgba(0,0,0,0.1);
      text-align: center;
    }
    .stat-number {
      font-size: 2rem;
      font-weight: 700;
      color: var(--primary);
      margin-bottom: 0.5rem;
    }
    .stat-label {
      color: var(--gray);
      font-size: 0.9rem;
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

    /* Module Filter */
    .filter-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }
    .filter-header {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 1rem;
    }
    .filter-header h3 {
      font-size: 1.2rem;
      color: var(--dark);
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
      min-height: 120px;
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

    /* Lessons List */
    .lessons-list {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }

    .lessons-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .lessons-header h2 {
      font-size: 1.4rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .lessons-count {
      background: var(--light);
      padding: 0.5rem 1rem;
      border-radius: 50px;
      font-weight: 600;
      color: var(--primary);
    }

    .lesson-card {
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 1.5rem;
      margin-bottom: 1rem;
      transition: transform 0.2s, box-shadow 0.2s;
    }

    .lesson-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 20px rgba(0,0,0,0.1);
    }

    .lesson-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 1rem;
    }

    .lesson-info {
      flex: 1;
    }

    .lesson-title {
      font-size: 1.2rem;
      font-weight: 700;
      color: var(--dark);
      margin-bottom: 0.5rem;
    }

    .lesson-meta {
      display: flex;
      gap: 1rem;
      color: var(--gray);
      font-size: 0.9rem;
      margin: 0.5rem 0;
      flex-wrap: wrap;
      align-items: center;
    }

    .lesson-type {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 0.25rem 0.75rem;
      background: var(--light);
      border-radius: 50px;
      font-size: 0.85rem;
    }

    .lesson-type.text { background: #e3f2fd; color: #1565c0; }
    .lesson-type.video { background: #ffebee; color: #c62828; }
    .lesson-type.pdf { background: #e8f5e9; color: #2e7d32; }

    .module-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 0.25rem 0.75rem;
      border-radius: 50px;
      font-size: 0.85rem;
    }
    .module-badge.assigned { background: #e3f2fd; color: #1565c0; }
    .module-badge.unassigned { background: #f5f5f5; color: #757575; }

    .lesson-actions {
      display: flex;
      gap: 0.5rem;
      flex-wrap: wrap;
    }

    .lesson-content-preview {
      color: var(--gray);
      font-size: 0.95rem;
      margin: 1rem 0;
      line-height: 1.6;
      padding: 0.75rem;
      background: var(--light);
      border-radius: 6px;
    }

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

    /* Responsive */
    @media (max-width: 768px) {
      .main {
        padding: 1.5rem;
      }
      
      .form-card, .lessons-list, .filter-card {
        padding: 1.5rem;
      }
      
      .lesson-header {
        flex-direction: column;
        gap: 1rem;
      }
      
      .lesson-actions {
        width: 100%;
        justify-content: flex-start;
      }
      
      .stats-grid {
        grid-template-columns: 1fr;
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
    <a href="create-course.php" class="nav-item">
      <i class="fas fa-plus-circle"></i> Create Course
    </a>
    <a href="manage-lessons.php?course=<?= $course_id ?>" class="nav-item active">
      <i class="fas fa-book"></i> Manage Lessons
    </a>
    <a href="manage-modules.php?course=<?= $course_id ?>" class="nav-item">
      <i class="fas fa-layer-group"></i> Manage Modules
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
    <div class="container">
      <!-- Breadcrumb -->
      <div class="breadcrumb">
        <a href="dashboard.php">Dashboard</a> &gt; 
        <a href="edit-course.php?id=<?= $course_id ?>"><?= htmlspecialchars($course['title']) ?></a> &gt; 
        Manage Lessons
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

      <div class="page-header">
        <h1><i class="fas fa-chalkboard"></i> Manage Lessons</h1>
        <p>For course: <strong><?= htmlspecialchars($course['title']) ?></strong></p>
      </div>

      <!-- Quick Stats -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-number"><?= count($lessons) ?></div>
          <div class="stat-label">Total Lessons</div>
        </div>
        <div class="stat-card">
          <div class="stat-number"><?= count($all_modules) ?></div>
          <div class="stat-label">Modules</div>
        </div>
        <div class="stat-card">
          <div class="stat-number"><?= $unassigned_count ?></div>
          <div class="stat-label">Unassigned Lessons</div>
        </div>
        <div class="stat-card">
          <a href="manage-modules.php?course=<?= $course_id ?>" class="btn" style="display: block;">
            <i class="fas fa-layer-group"></i> Manage Modules
          </a>
        </div>
      </div>

      <?php if ($msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>
      
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <!-- Module Filter -->
      <div class="filter-card">
        <div class="filter-header">
          <i class="fas fa-filter"></i>
          <h3>Filter Lessons</h3>
        </div>
        <form method="get" class="form-inline" style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
          <input type="hidden" name="course" value="<?= $course_id ?>">
          <select name="module" id="module_filter" style="flex: 1; min-width: 250px; padding: 0.75rem;" 
                  onchange="this.form.submit()">
            <option value="">All Lessons</option>
            <option value="0" <?= ($module_filter ?? '') === '0' ? 'selected' : '' ?>>
              Unassigned Lessons (<?= $unassigned_count ?>)
            </option>
            <?php foreach ($all_modules as $module): 
              $moduleLessonStmt = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE module_id = ?");
              $moduleLessonStmt->execute([$module['id']]);
              $lessonCount = $moduleLessonStmt->fetchColumn();
            ?>
              <option value="<?= $module['id'] ?>" 
                <?= ($module_filter ?? '') == $module['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($module['title']) ?>
                (<?= $lessonCount ?> lesson<?= $lessonCount !== 1 ? 's' : '' ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($module_filter !== null): ?>
            <a href="manage-lessons.php?course=<?= $course_id ?>" class="btn btn-secondary">
              <i class="fas fa-times"></i> Clear Filter
            </a>
          <?php endif; ?>
        </form>
        <?php if ($module_filter !== null): ?>
          <div style="margin-top: 1rem; padding: 0.75rem; background: #e8f5e9; border-radius: 6px; color: #2e7d32;">
            <i class="fas fa-info-circle"></i>
            Showing 
            <?php if ($module_filter == 0): ?>
              unassigned lessons
            <?php else: 
              $currentModule = null;
              foreach ($all_modules as $mod) {
                if ($mod['id'] == $module_filter) {
                  $currentModule = $mod;
                  break;
                }
              }
            ?>
              lessons from module: <strong><?= htmlspecialchars($currentModule['title'] ?? 'Unknown') ?></strong>
            <?php endif; ?>
            (<?= count($lessons) ?> lesson<?= count($lessons) !== 1 ? 's' : '' ?>)
          </div>
        <?php endif; ?>
      </div>

      <!-- Add/Edit Lesson Form -->
      <div class="form-card">
        <div class="form-header">
          <h2>
            <i class="fas fa-<?= $edit_mode ? 'edit' : 'plus-circle' ?>"></i>
            <?= $edit_mode ? 'Edit Lesson' : 'Add New Lesson' ?>
          </h2>
          <?php if ($edit_mode): ?>
            <a href="manage-lessons.php?course=<?= $course_id ?><?= $module_filter !== null ? '&module=' . $module_filter : '' ?>" 
               class="btn btn-secondary btn-sm">
              <i class="fas fa-times"></i> Cancel Edit
            </a>
          <?php endif; ?>
        </div>

        <form method="post" enctype="multipart/form-data">
          <?php if ($edit_mode): ?>
            <input type="hidden" name="lesson_id" value="<?= $edit_lesson['id'] ?>">
            <?php if ($edit_lesson['content_type'] === 'pdf' && $edit_lesson['content_url']): ?>
              <input type="hidden" name="old_content_url" value="<?= htmlspecialchars($edit_lesson['content_url']) ?>">
            <?php endif; ?>
          <?php endif; ?>

          <div class="form-group">
            <label for="title">Lesson Title *</label>
            <input 
              type="text" 
              id="title" 
              name="title" 
              value="<?= htmlspecialchars($edit_mode ? $edit_lesson['title'] : ($_POST['title'] ?? '')) ?>" 
              required
              placeholder="e.g., Introduction to PHP Basics"
            >
          </div>

          <div class="form-group">
            <label for="content_type">Content Type *</label>
            <select 
              id="content_type" 
              name="content_type" 
              onchange="toggleContentFields()"
              required
            >
              <option value="text" <?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? 'text')) === 'text') ? 'selected' : '' ?>>Text</option>
              <option value="video" <?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? '')) === 'video') ? 'selected' : '' ?>>YouTube Video</option>
              <option value="pdf" <?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? '')) === 'pdf') ? 'selected' : '' ?>>PDF Document</option>
            </select>
          </div>

          <!-- Text Content -->
          <div class="form-group" id="text_field" style="<?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? 'text')) !== 'text') ? 'display:none;' : '' ?>">
            <label>Lesson Content (Text) *</label>
            <textarea 
              name="text_content" 
              rows="6"
              placeholder="Enter your lesson content..."
            ><?= htmlspecialchars($edit_mode ? $edit_lesson['content_url'] : ($_POST['text_content'] ?? '')) ?></textarea>
          </div>

          <!-- Video URL -->
          <div class="form-group" id="video_field" style="<?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? '')) !== 'video') ? 'display:none;' : '' ?>">
            <label>YouTube URL *</label>
            <input 
              type="url" 
              name="video_url" 
              placeholder="https://www.youtube.com/watch?v=..."
              value="<?= htmlspecialchars($edit_mode ? $edit_lesson['content_url'] : ($_POST['video_url'] ?? '')) ?>"
            >
            <small style="color:var(--gray); display:block; margin-top:0.25rem;">
              Paste the full YouTube watch URL (e.g., https://youtube.com/watch?v=...)
            </small>
          </div>

          <!-- PDF Upload -->
          <div class="form-group" id="pdf_field" style="<?= (($edit_mode ? $edit_lesson['content_type'] : ($_POST['content_type'] ?? '')) !== 'pdf') ? 'display:none;' : '' ?>">
            <label><?= $edit_mode && $edit_lesson['content_url'] ? 'Replace PDF File (optional)' : 'Upload PDF *' ?></label>
            <input 
              type="file" 
              name="pdf_file" 
              accept=".pdf"
            >
            <?php if ($edit_mode && $edit_lesson['content_url']): ?>
              <div style="margin-top: 0.5rem; padding: 0.75rem; background: var(--light); border-radius: 6px;">
                <i class="fas fa-file-pdf" style="color: var(--danger);"></i>
                Current file: <?= htmlspecialchars(basename($edit_lesson['content_url'])) ?>
                <a href="../<?= htmlspecialchars($edit_lesson['content_url']) ?>" target="_blank" style="margin-left: 1rem; color: var(--primary);">
                  <i class="fas fa-eye"></i> View
                </a>
              </div>
            <?php endif; ?>
            <small style="color:var(--gray); display:block; margin-top:0.25rem;">
              Max size: 20MB | PDF only
            </small>
          </div>

          <div class="form-group">
            <label for="order_num">Order Number</label>
            <input 
              type="number" 
              id="order_num" 
              name="order_num" 
              value="<?= $edit_mode ? $edit_lesson['order_num'] : ((int)($_POST['order_num'] ?? count($lessons) + 1)) ?>" 
              min="1"
            >
            <small style="color:var(--gray);">
              Lessons are sorted by this number (lowest first)
            </small>
          </div>

          <!-- Module Assignment -->
          <div class="form-group">
            <label for="module_id">Assign to Module (Optional)</label>
            <select id="module_id" name="module_id" class="form-control">
              <option value="">-- No module (unassigned) --</option>
              <option value="0" <?= (($edit_mode ? $edit_lesson['module_id'] : ($_POST['module_id'] ?? '')) === '0') ? 'selected' : '' ?>>
                -- Unassigned --
              </option>
              <?php if (!empty($all_modules)): ?>
                <?php foreach ($all_modules as $module): ?>
                  <option value="<?= $module['id'] ?>" 
                    <?= (($edit_mode ? $edit_lesson['module_id'] : ($_POST['module_id'] ?? '')) == $module['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($module['title']) ?>
                    <?php
                    // Get count of lessons in this module
                    $moduleLessonStmt = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE module_id = ?");
                    $moduleLessonStmt->execute([$module['id']]);
                    $lessonCount = $moduleLessonStmt->fetchColumn();
                    if ($lessonCount > 0): ?>
                      (<?= $lessonCount ?> lesson<?= $lessonCount !== 1 ? 's' : '' ?>)
                    <?php endif; ?>
                  </option>
                <?php endforeach; ?>
              <?php else: ?>
                <option disabled>-- No modules created yet --</option>
              <?php endif; ?>
            </select>
            <small style="color:var(--gray);">
              <a href="manage-modules.php?course=<?= $course_id ?>" style="color: var(--primary);">
                <i class="fas fa-cogs"></i> Create or manage modules
              </a>
            </small>
          </div>

          <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 2rem;">
            <button type="submit" class="btn btn-success">
              <i class="fas fa-<?= $edit_mode ? 'save' : 'plus-circle' ?>"></i>
              <?= $edit_mode ? 'Update Lesson' : 'Add Lesson' ?>
            </button>
            
            <?php if ($edit_mode): ?>
              <button type="button" class="btn btn-danger" onclick="showDeleteModal(<?= $edit_lesson['id'] ?>, '<?= htmlspecialchars(addslashes($edit_lesson['title'])) ?>')">
                <i class="fas fa-trash"></i> Delete Lesson
              </button>
            <?php endif; ?>
            
            <a href="manage-lessons.php?course=<?= $course_id ?><?= $module_filter !== null ? '&module=' . $module_filter : '' ?>" 
               class="btn btn-secondary">
              <i class="fas fa-times"></i> Cancel
            </a>
          </div>
        </form>
      </div>

      <!-- Existing Lessons -->
      <div class="lessons-list">
        <div class="lessons-header">
          <h2><i class="fas fa-list-ol"></i> Course Lessons</h2>
          <div class="lessons-count">
            <?php if ($module_filter !== null): ?>
              <?= count($lessons) ?> lesson<?= count($lessons) !== 1 ? 's' : '' ?>
              <?php if ($module_filter == 0): ?>
                (unassigned)
              <?php else: 
                $currentModule = null;
                foreach ($all_modules as $mod) {
                  if ($mod['id'] == $module_filter) {
                    $currentModule = $mod;
                    break;
                  }
                }
              ?>
                in "<?= htmlspecialchars($currentModule['title'] ?? 'Unknown') ?>"
              <?php endif; ?>
            <?php else: ?>
              <?= count($lessons) ?> lesson<?= count($lessons) !== 1 ? 's' : '' ?>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($lessons): ?>
          <?php foreach ($lessons as $lesson): ?>
            <div class="lesson-card">
              <div class="lesson-header">
                <div class="lesson-info">
                  <div class="lesson-title">
                    <?= htmlspecialchars($lesson['title']) ?>
                    <?php if ($lesson['content_type'] === 'text' && empty($lesson['content_url'])): ?>
                      <span style="color: var(--warning); font-size: 0.8rem; margin-left: 0.5rem;">
                        <i class="fas fa-exclamation-triangle"></i> Empty content
                      </span>
                    <?php endif; ?>
                  </div>
                  
                  <div class="lesson-meta">
                    <span class="lesson-type <?= $lesson['content_type'] ?>">
                      <?php
                      $icon = 'fas fa-font';
                      if ($lesson['content_type'] === 'video') $icon = 'fas fa-video';
                      if ($lesson['content_type'] === 'pdf') $icon = 'fas fa-file-pdf';
                      ?>
                      <i class="<?= $icon ?>"></i>
                      <?= ucfirst($lesson['content_type']) ?>
                    </span>
                    
                    <span class="module-badge <?= !empty($lesson['module_title']) ? 'assigned' : 'unassigned' ?>">
                      <?php if (!empty($lesson['module_title'])): ?>
                        <i class="fas fa-layer-group"></i> <?= htmlspecialchars($lesson['module_title']) ?>
                      <?php else: ?>
                        <i class="fas fa-ban"></i> Unassigned
                      <?php endif; ?>
                    </span>
                    
                    <span>
                      <i class="fas fa-sort-numeric-down"></i> Order: <?= $lesson['order_num'] ?>
                    </span>
                    
                    <span>
                      <i class="fas fa-calendar"></i> Created: 
                      <?= !empty($lesson['created_at']) ? date('M j, Y', strtotime($lesson['created_at'])) : '—' ?>
                    </span>
                  </div>
                </div>
                
                <div class="lesson-actions">
                  <a href="manage-lessons.php?course=<?= $course_id ?>&edit=<?= $lesson['id'] ?><?= $module_filter !== null ? '&module=' . $module_filter : '' ?>" 
                     class="btn btn-success btn-sm"
                     title="Edit Lesson">
                    <i class="fas fa-edit"></i> Edit
                  </a>
                  <button type="button" 
                          class="btn btn-danger btn-sm"
                          onclick="showDeleteModal(<?= $lesson['id'] ?>, '<?= htmlspecialchars(addslashes($lesson['title'])) ?>')"
                          title="Delete Lesson">
                    <i class="fas fa-trash"></i> Delete
                  </button>
                  <?php if ($lesson['content_type'] === 'pdf' && $lesson['content_url']): ?>
                    <a href="../<?= htmlspecialchars($lesson['content_url']) ?>" 
                       class="btn btn-sm"
                       target="_blank"
                       title="View PDF">
                      <i class="fas fa-eye"></i> View
                    </a>
                  <?php endif; ?>
                </div>
              </div>
              
              <div class="lesson-content-preview">
                <?php if ($lesson['content_type'] === 'text'): ?>
                  <?php if (!empty($lesson['content_url'])): ?>
                    <?= nl2br(htmlspecialchars(substr($lesson['content_url'], 0, 200))) ?>...
                  <?php else: ?>
                    <span style="color: var(--gray); font-style: italic;">No content added yet</span>
                  <?php endif; ?>
                <?php elseif ($lesson['content_type'] === 'video'): ?>
                  <i class="fas fa-link"></i> 
                  <?= htmlspecialchars($lesson['content_url']) ?>
                <?php else: ?>
                  <i class="fas fa-file-pdf"></i> 
                  PDF Document: <?= htmlspecialchars(basename($lesson['content_url'])) ?>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <i class="fas fa-chalkboard-teacher" style="font-size: 3rem; margin-bottom: 1rem; color: var(--gray);"></i>
            <h3>No Lessons Found</h3>
            <p>
              <?php if ($module_filter !== null): ?>
                <?php if ($module_filter == 0): ?>
                  There are no unassigned lessons.
                <?php else: ?>
                  This module doesn't have any lessons yet.
                <?php endif; ?>
              <?php else: ?>
                Create your first lesson using the form above.
              <?php endif; ?>
            </p>
            <?php if ($module_filter !== null): ?>
              <a href="manage-lessons.php?course=<?= $course_id ?>" class="btn" style="margin-top: 1rem;">
                <i class="fas fa-list"></i> View All Lessons
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <!-- Delete Confirmation Modal -->
  <div class="modal" id="deleteModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title">
          <i class="fas fa-exclamation-triangle"></i> Delete Lesson
        </h3>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete <strong id="lessonTitle"></strong>?</p>
        <p style="color: var(--danger); font-size: 0.9rem; margin-top: 0.5rem;">
          <i class="fas fa-exclamation-circle"></i> This action cannot be undone.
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
    // Toggle content fields based on selected type
    function toggleContentFields() {
      const type = document.getElementById('content_type').value;
      document.getElementById('text_field').style.display = type === 'text' ? 'block' : 'none';
      document.getElementById('video_field').style.display = type === 'video' ? 'block' : 'none';
      document.getElementById('pdf_field').style.display = type === 'pdf' ? 'block' : 'none';
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
      toggleContentFields();
      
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

    // Delete modal functions
    function showDeleteModal(lessonId, lessonTitle) {
      document.getElementById('lessonTitle').textContent = lessonTitle;
      document.getElementById('confirmDelete').href = `manage-lessons.php?course=<?= $course_id ?>&delete=${lessonId}<?= $module_filter !== null ? '&module=' . $module_filter : '' ?><?= $edit_mode ? '&edit=' . $edit_lesson_id : '' ?>`;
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

    // Warn before leaving if there's unsaved changes in form
    let formChanged = false;
    const form = document.querySelector('form');
    
    if (form) {
      const initialValues = {};
      ['title', 'content_type', 'text_content', 'video_url', 'order_num', 'module_id'].forEach(field => {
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