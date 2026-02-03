<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

// Get course ID from URL
$course_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$course_id) {
    $_SESSION['error'] = "Course not specified.";
    header("Location: dashboard.php");
    exit;
}

// Fetch course details
$courseStmt = $pdo->prepare("SELECT * FROM courses WHERE id = ? AND instructor_id = ?");
$courseStmt->execute([$course_id, $user['id']]);
$course = $courseStmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['error'] = "Course not found or you don't have permission to edit it.";
    header("Location: dashboard.php");
    exit;
}

// Categories
$categories = [
    'tech' => 'Technology & IT',
    'business' => 'Business & Finance', 
    'jamb' => 'JAMB/WAEC Prep',
    'design' => 'Design & Creativity',
    'language' => 'Languages',
    'personal' => 'Personal Development'
];

// Initialize variables
$error = '';
$formData = $course;
$thumbnail_path = $course['thumbnail'] ?? null;

// Handle POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Security token invalid. Please try again.";
    } else {
        // Sanitize inputs
        $formData['title'] = trim($_POST['title'] ?? '');
        $formData['description'] = trim($_POST['description'] ?? '');
        $formData['category'] = $_POST['category'] ?? 'tech';
        $formData['status'] = $_POST['status'] ?? 'draft';
        $formData['price'] = trim($_POST['price'] ?? '0');

        // Validate title
        if (empty($formData['title'])) {
            $error = "Course title is required.";
        } elseif (strlen($formData['title']) < 3) {
            $error = "Title must be at least 3 characters.";
        } elseif (strlen($formData['title']) > 200) {
            $error = "Title must be less than 200 characters.";
        }

        // Validate description
        if (!$error && strlen($formData['description']) > 5000) {
            $error = "Description is too long (max 5000 characters).";
        }

        // Validate price
        $price = 0.00;
        if (!$error) {
            if (!is_numeric($formData['price']) || $formData['price'] < 0) {
                $error = "Please enter a valid price (non-negative number).";
            } else {
                $price = number_format((float)$formData['price'], 2, '.', '');
                if ($price > 9999999.99) {
                    $error = "Price is too high.";
                }
            }
        }

        // Validate category
        if (!$error && !array_key_exists($formData['category'], $categories)) {
            $error = "Invalid category selected.";
        }

        // Validate status
        $valid_statuses = ['draft', 'published', 'archived'];
        if (!$error && !in_array($formData['status'], $valid_statuses)) {
            $error = "Invalid status selected.";
        }

        // Handle thumbnail upload
        if (!$error && !empty($_FILES['thumbnail']['name'])) {
            $uploadResult = handleThumbnailUpload($_FILES['thumbnail']);
            if ($uploadResult['success']) {
                if ($thumbnail_path && file_exists('../' . $thumbnail_path)) {
                    unlink('../' . $thumbnail_path);
                }
                $thumbnail_path = $uploadResult['path'];
            } else {
                $error = $uploadResult['error'];
            }
        }

        // Remove thumbnail if requested
        if (!$error && isset($_POST['remove_thumbnail']) && $_POST['remove_thumbnail'] == '1') {
            if ($thumbnail_path && file_exists('../' . $thumbnail_path)) {
                unlink('../' . $thumbnail_path);
            }
            $thumbnail_path = null;
        }

        // Update course
        if (!$error) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE courses 
                    SET title = ?, description = ?, price = ?, category = ?, thumbnail = ?, status = ?, updated_at = NOW()
                    WHERE id = ? AND instructor_id = ?
                ");

                $stmt->execute([
                    $formData['title'],
                    $formData['description'],
                    $price,
                    $formData['category'],
                    $thumbnail_path,
                    $formData['status'],
                    $course_id,
                    $user['id']
                ]);

                $errInfo = $stmt->errorInfo();
                if ($errInfo[0] !== '00000') {
                    error_log("Course update failed: " . print_r($errInfo, true));
                    $error = "Error updating course. Please try again.";
                } else {
                    $_SESSION['success'] = "Course updated successfully!";
                    if (isset($cache) && is_object($cache) && method_exists($cache, 'delete')) {
                        $cache->delete("course_{$course_id}");
                        $cache->delete("courses_instructor_{$user['id']}");
                    }
                    header("Location: edit-course.php?id=" . $course_id);
                    exit;
                }

            } catch (PDOException $e) {
                error_log("Course update exception: " . $e->getMessage());
                $error = "Error updating course. Please try again.";
            }
        }
    }
}

// Thumbnail upload function
function handleThumbnailUpload($file) {
    $result = ['success' => false, 'path' => null, 'error' => ''];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'File size exceeds server limit.',
            UPLOAD_ERR_FORM_SIZE => 'File size exceeds form limit.',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension.'
        ];
        $result['error'] = $uploadErrors[$file['error']] ?? 'Unknown upload error.';
        return $result;
    }

    $allowedTypes = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
    $mimeType = mime_content_type($file['tmp_name']);

    if (!array_key_exists($mimeType, $allowedTypes)) {
        $result['error'] = "Invalid file type. Allowed: JPG, PNG, GIF, WebP.";
        return $result;
    }

    if ($file['size'] > 5*1024*1024) {
        $result['error'] = "File too large. Max 5MB.";
        return $result;
    }

    $uploadDir = '../uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $result['error'] = "Failed to create upload directory.";
        return $result;
    }

    $filename = 'thumb_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
    $target = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        $result['error'] = "Failed to save uploaded file.";
        return $result;
    }

    $result['success'] = true;
    $result['path'] = 'uploads/' . $filename;
    return $result;
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Edit Course • LearnNG</title>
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
  }

        /* Course Header */
        .course-header {
            background: white;
            padding: 2rem;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .course-info h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }

        .course-meta {
            display: flex;
            gap: 1.5rem;
            color: var(--gray);
            font-size: 0.9rem;
        }

        .course-meta span {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .course-actions {
            display: flex;
            gap: 1rem;
        }

        /* Container */
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 2rem;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }
        @media (max-width: 900px) {
            .container {
                grid-template-columns: 1fr;
            }
        }

        .form-section, .preview-section {
            background: white;
            padding: 2rem;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .form-section h2, .preview-section h2 {
            margin-bottom: 1.5rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Form Elements */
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
            transition: border-color 0.2s;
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

        .price-input {
            position: relative;
        }

        .price-input i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .price-input input {
            padding-left: 2.5rem;
        }

        /* Thumbnail Preview */
        .thumbnail-preview {
            width: 100%;
            max-width: 300px;
            height: 160px;
            border: 2px dashed var(--border);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0.5rem 0;
            overflow: hidden;
            background: var(--light);
            position: relative;
        }

        .thumbnail-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .thumbnail-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .thumbnail-action-btn {
            padding: 0.5rem 1rem;
            background: var(--light);
            border: 1px solid var(--border);
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.2s;
        }

        .thumbnail-action-btn:hover {
            background: var(--border);
        }

        /* Status Badge */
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

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 0.85rem 1.75rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
            text-decoration: none;
            font-family: inherit;
        }

        .btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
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

        .btn-success {
            background: var(--success);
        }

        .btn-success:hover {
            background: #05c592;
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

        .alert-danger {
            background: #fdf2f5;
            color: #c2255c;
            border-left: 4px solid var(--danger);
        }

        .alert-success {
            background: #f0fdf4;
            color: #16a34a;
            border-left: 4px solid var(--success);
        }

        .alert-warning {
            background: #fff8e6;
            color: #cc8c00;
            border-left: 4px solid var(--warning);
        }

        /* Preview Card */
        .preview-card {
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            background: white;
        }

        .preview-thumb {
            width: 100%;
            height: 180px;
            background: linear-gradient(120deg, #4361ee, #3a0ca3);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            position: relative;
        }

        .preview-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .preview-header {
            padding: 1.5rem;
            background: var(--light);
        }

        .preview-title {
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--dark);
            word-break: break-word;
        }

        .preview-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: var(--gray);
            font-size: 0.9rem;
            margin-bottom: 0.75rem;
        }

        .preview-price {
            font-size: 1.3rem;
            font-weight: 800;
            color: var(--primary);
        }

        .preview-body {
            padding: 1.5rem;
        }

        .preview-desc {
            color: var(--gray);
            line-height: 1.6;
            word-break: break-word;
        }

        /* Stats */
        .course-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid var(--border);
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            background: var(--light);
            border-radius: 8px;
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.85rem;
            color: var(--gray);
        }

        /* Danger Zone */
        .danger-zone {
            background: #fdf2f5;
            border: 1px solid #f8d7da;
            border-radius: var(--radius);
            padding: 2rem;
            margin-top: 2rem;
        }

        .danger-zone h3 {
            color: var(--danger);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .danger-zone p {
            color: var(--gray);
            margin-bottom: 1.5rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .form-section, .preview-section {
                padding: 1.5rem;
            }
            
            .course-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .course-actions {
                width: 100%;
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
        <a href="manage-lessons.php?course=<?= $course_id ?>" class="nav-item">
            <i class="fas fa-book"></i> Manage Lessons
        </a>
        <a href="quizzes.php?course=<?= $course_id ?>" class="nav-item">
            <i class="fas fa-question-circle"></i> Manage Quizzes
        </a>
        <a href="enrollments.php?course=<?= $course_id ?>" class="nav-item">
            <i class="fas fa-users"></i> View Enrollments
        </a>
        <a href="edit-course.php?id=<?= $course_id ?>" class="nav-item active">
            <i class="fas fa-edit"></i> Edit Course
        </a>
        <div style="margin-top: 2rem; padding: 0 1.5rem;">
            <a href="../logout.php" class="nav-item" style="background: rgba(239, 71, 111, 0.2);">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main">
        <!-- Course Header -->
        <div class="course-header">
            <div class="course-info">
                <h1>Edit Course: <?= htmlspecialchars($course['title']) ?></h1>
                <div class="course-meta">
                    <span>
                        <i class="fas fa-calendar"></i>
                        Created: <?= date('M j, Y', strtotime($course['created_at'])) ?>
                    </span>
                    <span>
                        <i class="fas fa-sync-alt"></i>
                        Updated: <?= date('M j, Y', strtotime($course['updated_at'] ?? $course['created_at'])) ?>
                    </span>
                   <span>
    <i class="fas fa-tag"></i>
    <span class="status-badge status-<?= $course['status'] ?? 'draft' ?>">
        <?= ucfirst($course['status'] ?? 'draft') ?>
    </span>
</span>
                </div>
            </div>
            <div class="course-actions">
                <a href="manage-lessons.php?course=<?= $course_id ?>" class="btn btn-secondary">
                    <i class="fas fa-book"></i> Manage Lessons
                </a>
                <a href="../course.php?id=<?= $course_id ?>" class="btn" target="_blank">
                    <i class="fas fa-eye"></i> View Course
                </a>
            </div>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> 
                <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="container">
            <div class="form-section">
                <h2><i class="fas fa-edit"></i> Edit Course Details</h2>

                <form method="post" id="courseForm" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    
                    <div class="form-group">
                        <label for="title">Course Title *</label>
                        <input 
                            type="text" 
                            id="title" 
                            name="title" 
                            value="<?= htmlspecialchars($formData['title']) ?>" 
                            placeholder="e.g. Web Development for Beginners"
                            required
                            maxlength="200"
                            oninput="updatePreview()"
                        >
                        <div class="character-count" id="titleCount"><?= strlen($formData['title']) ?>/200 characters</div>
                    </div>

                    <div class="form-group">
                        <label for="category">Category *</label>
                        <select 
                            id="category" 
                            name="category"
                            onchange="updatePreview()"
                            required
                        >
                            <?php foreach ($categories as $key => $label): ?>
                                <option value="<?= $key ?>" <?= ($formData['category'] === $key) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea 
                            id="description" 
                            name="description" 
                            placeholder="Describe what students will learn..."
                            maxlength="5000"
                            oninput="updatePreview()"
                        ><?= htmlspecialchars($formData['description']) ?></textarea>
                        <div class="character-count" id="descCount"><?= strlen($formData['description'] ?? '') ?>/5000 characters</div>
                    </div>

                    <div class="form-group">
                        <label for="price">Price (₦) *</label>
                        <div class="price-input">
                            <i class="fas fa-coins"></i>
                            <input 
                                type="number" 
                                id="price" 
                                name="price" 
                                value="<?= htmlspecialchars($formData['price']) ?>" 
                                min="0" 
                                step="0.01"
                                placeholder="0.00"
                                oninput="updatePreview()"
                                required
                            >
                        </div>
                        <small style="color:var(--gray);">Set to 0 for free course</small>
                    </div>

                    <div class="form-group">
                        <label for="status">Course Status</label>
                        <select id="status" name="status">
                            <option value="draft" <?= ($formData['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                            <option value="published" <?= ($formData['status'] ?? 'draft') === 'published' ? 'selected' : '' ?>>Published</option>
                            <option value="archived" <?= ($formData['status'] ?? 'draft') === 'archived' ? 'selected' : '' ?>>Archived</option>
                        </select>
                        <small style="color:var(--gray);">
                            Draft: Only you can see<br>
                            Published: Available to students<br>
                            Archived: Hidden from students
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="thumbnail">Course Thumbnail</label>
                        <?php if ($formData['thumbnail']): ?>
                            <div class="thumbnail-preview" id="thumbPreview">
                                <img src="../<?= htmlspecialchars($formData['thumbnail']) ?>" alt="Course Thumbnail">
                            </div>
                            <div class="thumbnail-actions">
                                <label class="thumbnail-action-btn">
                                    <i class="fas fa-upload"></i> Change
                                    <input type="file" 
                                           id="thumbnail" 
                                           name="thumbnail" 
                                           accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                           style="display: none;"
                                           onchange="previewThumbnail(this)">
                                </label>
                                <button type="button" 
                                        class="thumbnail-action-btn"
                                        onclick="document.getElementById('removeThumbnail').value='1'; document.getElementById('thumbPreview').innerHTML='<i class=\'fas fa-image\'></i>';">
                                    <i class="fas fa-trash"></i> Remove
                                </button>
                                <input type="hidden" id="removeThumbnail" name="remove_thumbnail" value="0">
                            </div>
                        <?php else: ?>
                            <input 
                                type="file" 
                                id="thumbnail" 
                                name="thumbnail" 
                                accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                onchange="previewThumbnail(this)"
                            >
                            <div class="thumbnail-preview" id="thumbPreview">
                                <i class="fas fa-image"></i>
                            </div>
                        <?php endif; ?>
                        <small style="color:var(--gray);">Max: 5MB | JPG, PNG, GIF, WebP | Recommended: 1200x800px</small>
                    </div>

                    <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 2rem;">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save"></i> Update Course
                        </button>
                        <button type="button" class="btn" onclick="window.location.href='manage-lessons.php?course=<?= $course_id ?>'">
                            <i class="fas fa-book"></i> Go to Lessons
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>

                <!-- Course Stats -->
                <?php 
                // Fetch course statistics
                $statsStmt = $pdo->prepare("
                    SELECT 
                        COUNT(DISTINCT e.user_id) as total_students,
                        SUM(CASE WHEN e.paid = 1 THEN 1 ELSE 0 END) as paid_students,
                        COALESCE(SUM(CASE WHEN e.paid = 1 THEN e.payment_amount ELSE 0 END), 0) as total_revenue,
                        COUNT(DISTINCT l.id) as total_lessons,
                        COUNT(DISTINCT q.id) as total_quizzes
                    FROM courses c
                    LEFT JOIN enrollments e ON c.id = e.course_id
                    LEFT JOIN lessons l ON c.id = l.course_id
                    LEFT JOIN quizzes q ON c.id = q.course_id
                    WHERE c.id = ?
                ");
                $statsStmt->execute([$course_id]);
                $course_stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
                ?>

                <div class="course-stats">
                    <div class="stat-item">
                        <div class="stat-value"><?= $course_stats['total_students'] ?? 0 ?></div>
                        <div class="stat-label">Students</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $course_stats['paid_students'] ?? 0 ?></div>
                        <div class="stat-label">Paid</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">₦<?= number_format($course_stats['total_revenue'] ?? 0, 2) ?></div>
                        <div class="stat-label">Revenue</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $course_stats['total_lessons'] ?? 0 ?></div>
                        <div class="stat-label">Lessons</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $course_stats['total_quizzes'] ?? 0 ?></div>
                        <div class="stat-label">Quizzes</div>
                    </div>
                </div>

                <!-- Danger Zone -->
                <div class="danger-zone">
                    <h3><i class="fas fa-exclamation-triangle"></i> Danger Zone</h3>
                    <p>Once you delete a course, there is no going back. Please be certain.</p>
                    <button type="button" 
                            class="btn btn-danger" 
                            onclick="showDeleteModal()">
                        <i class="fas fa-trash"></i> Delete This Course
                    </button>
                </div>
            </div>

            <div class="preview-section">
                <h2><i class="fas fa-eye"></i> Live Preview</h2>
                <div class="preview-card">
                    <div class="preview-thumb" id="previewThumb">
                        <?php if ($formData['thumbnail']): ?>
                            <img src="../<?= htmlspecialchars($formData['thumbnail']) ?>" alt="Course Thumbnail">
                        <?php else: ?>
                            <i class="fas fa-graduation-cap"></i>
                        <?php endif; ?>
                    </div>
                    <div class="preview-header">
                        <div class="preview-title" id="previewTitle"><?= htmlspecialchars($formData['title']) ?></div>
                        <div class="preview-meta">
                            <span id="previewCategory"><?= htmlspecialchars($categories[$formData['category']] ?? 'Technology & IT') ?></span>
                            <span class="preview-price" id="previewPrice">₦<?= number_format((float)$formData['price'], 2) ?></span>
                        </div>
                    </div>
                    <div class="preview-body">
                        <div class="preview-desc" id="previewDesc">
                            <?= nl2br(htmlspecialchars($formData['description'] ?: 'Add a description...')) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Delete Modal -->
    <div id="deleteModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
        <div style="background: white; padding: 2rem; border-radius: var(--radius); max-width: 500px; width: 90%;">
            <h3 style="color: var(--danger); margin-bottom: 1rem;">
                <i class="fas fa-exclamation-triangle"></i> Delete Course
            </h3>
            <p style="margin-bottom: 1.5rem; color: var(--gray);">
                Are you sure you want to delete <strong><?= htmlspecialchars($course['title']) ?></strong>? 
                This action cannot be undone and will permanently delete:
            </p>
            <ul style="margin-bottom: 1.5rem; padding-left: 1.5rem; color: var(--danger);">
                <li>All lessons and content</li>
                <li>All quizzes and questions</li>
                <li>Student enrollment data</li>
                <li>Course thumbnail and files</li>
            </ul>
            <p style="margin-bottom: 1.5rem; color: var(--gray);">
                <strong>Warning:</strong> Students who purchased this course will lose access.
            </p>
            <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                <form method="post" action="delete-course.php" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="course_id" value="<?= $course_id ?>">
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Yes, Delete Course
                    </button>
                </form>
                <button type="button" class="btn btn-secondary" onclick="hideDeleteModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
            </div>
        </div>
    </div>

    <script>
        // Update live preview
        function updatePreview() {
            const title = document.getElementById('title').value || 'Your course title';
            const desc = document.getElementById('description').value || 'Add a description...';
            const price = parseFloat(document.getElementById('price').value) || 0;
            const categoryKey = document.getElementById('category').value;
            const categories = <?= json_encode($categories) ?>;
            const category = categories[categoryKey] || 'Technology & IT';

            document.getElementById('previewTitle').textContent = title;
            document.getElementById('previewDesc').textContent = desc;
            document.getElementById('previewCategory').textContent = category;
            document.getElementById('previewPrice').textContent = '₦' + price.toFixed(2);
        }

        // Thumbnail preview
        function previewThumbnail(input) {
            const preview = document.getElementById('thumbPreview');
            const previewThumb = document.getElementById('previewThumb');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Thumbnail">`;
                    previewThumb.innerHTML = `<img src="${e.target.result}" alt="Course Thumbnail">`;
                    
                    // Reset remove thumbnail flag
                    document.getElementById('removeThumbnail').value = '0';
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Delete modal functions
        function showDeleteModal() {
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

        // Warn before leaving if there's unsaved changes
        let formChanged = false;
        const form = document.getElementById('courseForm');
        const initialValues = {};
        
        // Store initial form values
        ['title', 'category', 'description', 'price', 'status'].forEach(field => {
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

        // Sidebar toggle
        document.addEventListener('DOMContentLoaded', function() {
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.getElementById('sidebar');
            
            if (menuToggle && sidebar) {
                menuToggle.addEventListener('click', () => {
                    sidebar.classList.toggle('open');
                });
            }

            // Initialize character counters
            updateCharacterCount('title', 'titleCount', 200);
            updateCharacterCount('description', 'descCount', 5000);
        });

        function updateCharacterCount(inputId, countId, maxLength) {
            const input = document.getElementById(inputId);
            const countElement = document.getElementById(countId);
            if (input && countElement) {
                const length = input.value.length;
                countElement.textContent = `${length}/${maxLength} characters`;
                if (length > maxLength * 0.9) {
                    countElement.style.color = 'var(--danger)';
                } else if (length > maxLength * 0.75) {
                    countElement.style.color = 'orange';
                } else {
                    countElement.style.color = 'var(--gray)';
                }
            }
        }
    </script>
</body>
</html>