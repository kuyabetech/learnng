<?php
session_start();
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    $_SESSION['error'] = "Access denied. Instructor role required.";
    header("Location: ../login.php");
    exit;
}

// Allowed categories
$categories = [
    'tech'      => 'Technology & IT',
    'business'  => 'Business & Finance',
    'jamb'      => 'JAMB/WAEC Prep',
    'design'    => 'Design & Creativity',
    'language'  => 'Languages',
    'personal'  => 'Personal Development'
];

// Default form values
$formData = [
    'title'       => '',
    'description' => '',
    'price'       => '0.00',
    'category'    => 'tech'
];

$error = '';
$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Invalid security token. Please refresh and try again.";
    } else {
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price_raw   = trim($_POST['price'] ?? '0');
        $category    = $_POST['category'] ?? 'tech';
        $thumbnail   = null;

        // Validation
        if (empty($title)) {
            $error = "Course title is required.";
        } elseif (strlen($title) < 5 || strlen($title) > 150) {
            $error = "Title must be between 5 and 150 characters.";
        }

        // Duplicate check
        if (!$error) {
            $dup = $pdo->prepare("SELECT 1 FROM courses WHERE instructor_id = ? AND title = ?");
            $dup->execute([$user['id'], $title]);
            if ($dup->fetchColumn()) {
                $error = "You already have a course with this title.";
            }
        }

        // Price
        if (!$error) {
            $price = filter_var($price_raw, FILTER_VALIDATE_FLOAT);
            if ($price === false || $price < 0) {
                $error = "Invalid price. Must be a non-negative number.";
            } else {
                $price = number_format($price, 2, '.', '');
            }
        }

        if (!$error && !isset($categories[$category])) {
            $error = "Invalid category.";
        }

        // Thumbnail (optional)
        if (!$error && !empty($_FILES['thumbnail']['name'])) {
            $upload = handleThumbnailUpload($_FILES['thumbnail']);
            if ($upload['success']) {
                $thumbnail = $upload['path'];
            } else {
                $error = $upload['error'];
            }
        }

        // Save
        if (!$error) {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO courses 
                    (instructor_id, title, description, price, category, thumbnail, created_at, is_published)
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), 0)
                ");
                $stmt->execute([$user['id'], $title, $description, $price, $category, $thumbnail]);

                $course_id = $pdo->lastInsertId();

              /*  // Default module
                $pdo->prepare("
                    INSERT INTO modules (course_id, title, sort_order, created_at)
                    VALUES (?, 'Introduction', 1, NOW())
                ")->execute([$course_id]);

                $pdo->commit();
*/
                // Refresh CSRF
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['success'] = "Course created successfully!";
                header("Location: manage-lessons.php?course=$course_id");
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Database error: " . htmlspecialchars($e->getMessage());
                error_log("Course creation failed: " . $e->getMessage());
            }
        }

        $formData = compact('title', 'description', 'price_raw', 'category');
    }
}

// ────────────────────────────────────────────────
// Thumbnail handler
// ────────────────────────────────────────────────
function handleThumbnailUpload($file) {
    $res = ['success' => false, 'path' => null, 'error' => ''];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $res['error'] = 'Upload error: ' . ($file['error'] === UPLOAD_ERR_NO_FILE ? 'No file selected' : 'Server error');
        return $res;
    }

    $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowed)) {
        $res['error'] = "Only JPG, PNG, GIF, WebP allowed.";
        return $res;
    }

    if ($file['size'] > 5*1024*1024) {
        $res['error'] = "File too large (max 5MB).";
        return $res;
    }

    $dir = '../uploads/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $res['error'] = "Cannot create upload directory.";
        return $res;
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg';
    $name = 'thumb_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $path = $dir . $name;

    if (move_uploaded_file($file['tmp_name'], $path)) {
        $res['success'] = true;
        $res['path'] = 'uploads/' . $name;
    } else {
        $res['error'] = "Failed to save file.";
    }

    return $res;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Course • LearnNG</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --success: #06d6a0;
            --danger: #ef476f;
            --light: #f8f9fa;
            --dark: #1f2937;
            --gray: #6b7280;
            --border: #e5e7eb;
            --radius: 10px;
            --shadow: 0 4px 16px rgba(0,0,0,0.08);
        }

        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family: system-ui, sans-serif;
            background: #f9fafb;
            color: var(--dark);
            min-height: 100vh;
        }

        /* ── Navbar ── */
        .navbar {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 64px;
            background: white;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            padding: 0 1.25rem;
            z-index: 1000;
        }

        .navbar-brand {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--primary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* ── Sidebar ── */
        .sidebar {
            position: fixed;
            top: 64px; bottom: 0; left: -280px;
            width: 280px;
            background: var(--dark);
            color: white;
            transition: left 0.3s ease;
            z-index: 999;
            overflow-y: auto;
        }

        .sidebar.open { left: 0; }

        .sidebar-header {
            padding: 1.25rem 1.5rem;
            font-weight: 700;
            border-bottom: 1px solid rgba(255,255,255,0.12);
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.5rem;
            color: #d1d5db;
            text-decoration: none;
        }

        .nav-item:hover, .nav-item.active {
            background: rgba(255,255,255,0.08);
            color: white;
        }

        /* ── Main ── */
        .main {
            margin-top: 64px;
            padding: 1.5rem;
        }

        .menu-toggle {
            background: none;
            border: none;
            font-size: 1.6rem;
            color: var(--dark);
            cursor: pointer;
            margin-right: 1rem;
        }

        /* ── Content ── */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        @media (min-width: 992px) {
            .container { grid-template-columns: 3fr 2fr; }
        }

        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 1.8rem;
        }

        h1, h2 { margin-bottom: 1.5rem; }

        .form-group { margin-bottom: 1.6rem; }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            font-size: 0.95rem;
        }

        input, textarea, select {
            width: 100%;
            padding: 0.8rem 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 1rem;
        }

        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67,97,238,0.15);
        }

        textarea { min-height: 140px; resize: vertical; }

        .price-group { position: relative; }
        .price-group input { padding-left: 2.8rem; }

        .price-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
        }

        .btn {
            padding: 0.8rem 1.6rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-secondary { background: var(--gray); color: white; }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
        .alert-danger  { background: #fee2e2; color: #991b1b; }
        .alert-success { background: #dcfce7; color: #166534; }

        .thumbnail-preview {
            width: 100%;
            max-width: 320px;
            height: 180px;
            border: 2px dashed var(--border);
            border-radius: 8px;
            margin-top: 0.6rem;
            background: var(--light);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .thumbnail-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .preview-card {
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
        }

        .preview-thumb {
            height: 200px;
            background: linear-gradient(135deg, var(--primary), #3a0ca3);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3.5rem;
        }

        .preview-thumb img { width: 100%; height: 100%; object-fit: cover; }

        @media (max-width: 576px) {
            .main { padding: 1rem; }
            .card { padding: 1.4rem; }
            .btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar">
    <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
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
    <a href="create-course.php" class="nav-item active">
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
    <div style="margin-top:2.5rem; padding:0 1.5rem;">
        <a href="../logout.php" class="nav-item" style="color:#f87171;">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</aside>

<!-- Main Content -->
<main class="main">
    <h1 style="margin-bottom:1.5rem;">Create New Course</h1>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div class="container">
        <!-- Form Section -->
        <div class="card">
            <h2><i class="fas fa-edit"></i> Course Details</h2>

            <form method="POST" enctype="multipart/form-data" id="courseForm">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <div class="form-group">
                    <label for="title">Course Title <span style="color:var(--danger);">*</span></label>
                    <input type="text" id="title" name="title" 
                           value="<?= htmlspecialchars($formData['title']) ?>" 
                           required maxlength="150" placeholder="e.g. Complete Python Bootcamp">
                </div>

                <div class="form-group">
                    <label for="category">Category <span style="color:var(--danger);">*</span></label>
                    <select id="category" name="category" required>
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?= $key ?>" <?= $formData['category'] === $key ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="price">Price (₦) <span style="color:var(--danger);">*</span></label>
                    <div class="price-group">
                        <i class="fas fa-coins price-icon"></i>
                        <input type="number" id="price" name="price" step="0.01" min="0" 
                               value="<?= htmlspecialchars($formData['price']) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="6" 
                              placeholder="What will students learn?"><?= htmlspecialchars($formData['description']) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="thumbnail">Thumbnail (optional)</label>
                    <input type="file" id="thumbnail" name="thumbnail" accept="image/*">
                    <div class="thumbnail-preview" id="thumbPreview">
                        <i class="fas fa-image" style="font-size:3rem;color:var(--gray);"></i>
                    </div>
                </div>

                <div style="display:flex; gap:1rem; flex-wrap:wrap; margin-top:2rem;">
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="fas fa-save"></i> Create Course
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="history.back()">
                        <i class="fas fa-arrow-left"></i> Cancel
                    </button>
                </div>
            </form>
        </div>

        <!-- Preview Section -->
        <div class="card">
            <h2><i class="fas fa-eye"></i> Live Preview</h2>
            <div class="preview-card">
                <div class="preview-thumb" id="previewThumb">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <div class="preview-body">
                    <h3 id="previewTitle" style="margin:0 0 0.8rem;">Course Title</h3>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
                        <span id="previewCategory" style="color:var(--gray);">Category</span>
                        <strong id="previewPrice" style="color:var(--primary);">₦0.00</strong>
                    </div>
                    <p id="previewDesc" style="color:var(--gray);">
                        Your course description will appear here...
                    </p>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
// Preview updates
function updatePreview() {
    document.getElementById('previewTitle').textContent = document.getElementById('title').value || 'Course Title';
    document.getElementById('previewDesc').textContent  = document.getElementById('description').value || 'Your course description...';
    document.getElementById('previewPrice').textContent = '₦' + Number(document.getElementById('price').value || 0).toFixed(2);
    document.getElementById('previewCategory').textContent = document.querySelector('#category option:checked')?.textContent || 'Category';
}

// Thumbnail preview
document.getElementById('thumbnail')?.addEventListener('change', e => {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = ev => {
            document.getElementById('thumbPreview').innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
            document.getElementById('previewThumb').innerHTML = `<img src="${ev.target.result}" alt="Course">`;
        };
        reader.readAsDataURL(file);
    }
});

['title','description','price','category'].forEach(id => {
    document.getElementById(id)?.addEventListener('input', updatePreview);
});

// Submit loading state
document.getElementById('courseForm')?.addEventListener('submit', () => {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating...';
});

// Sidebar toggle
document.getElementById('menuToggle')?.addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
});
</script>
</body>
</html>