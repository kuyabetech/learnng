<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../zoom.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

$course_id = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
if (!$course_id) {
    $_SESSION['msg'] = "Course not specified.";
    header("Location: dashboard.php");
    exit;
}

// Fetch instructor's courses for dropdown
$coursesStmt = $pdo->prepare("SELECT id, title FROM courses WHERE instructor_id = ? ORDER BY title");
$coursesStmt->execute([$user['id']]);
$courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

$successMessage = $errorMessage = null;
$createdMeeting = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $date        = $_POST['date'] ?? '';
    $time        = $_POST['time'] ?? '';
    $duration    = (int)($_POST['duration'] ?? 60);

    // Server-side validation
    if (empty($title)) {
        $errorMessage = "Session title is required.";
    } elseif (empty($date) || empty($time)) {
        $errorMessage = "Date and time are required.";
    } elseif ($duration < 15 || $duration > 480) {
        $errorMessage = "Duration must be between 15 and 480 minutes.";
    } else {
        $start_time_local = "$date $time:00";

        // Create Zoom meeting
        $zoomMeeting = createZoomMeeting($title, $start_time_local, $duration, 'Africa/Lagos');

        if (isset($zoomMeeting['error'])) {
            $errorMessage = $zoomMeeting['error'];
        } else {
            // Save to DB
            $stmt = $pdo->prepare("
                INSERT INTO live_classes (
                    course_id, instructor_id, title, description,
                    start_time, duration_minutes,
                    meeting_id, join_url, host_url, meeting_password
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $course_id,
                $user['id'],
                $title,
                $description,
                $start_time_local,
                $duration,
                $zoomMeeting['id'] ?? null,
                $zoomMeeting['join_url'] ?? null,
                $zoomMeeting['start_url'] ?? null,
                $zoomMeeting['password'] ?? null
            ]);

            $_SESSION['msg'] = "Live class scheduled successfully!";
            header("Location: manage-lessons.php?course=$course_id");
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Schedule Live Class • LearnNG</title>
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

    * { margin:0; padding:0; box-sizing:border-box; }
    body {
      font-family: system-ui, sans-serif;
      background: #f5f7ff;
      color: var(--dark);
      min-height: 100vh;
    }

    .navbar {
      position: fixed;
      top: 0; left: 0; right: 0;
      height: 70px;
      background: white;
      box-shadow: 0 2px 12px rgba(0,0,0,0.08);
      z-index: 1000;
      display: flex;
      align-items: center;
      padding: 0 2rem;
    }

    .navbar-brand {
      font-size: 1.4rem;
      font-weight: 800;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .sidebar {
      width: 260px;
      background: var(--dark);
      color: white;
      position: fixed;
      top: 70px; bottom: 0; left: 0;
      overflow-y: auto;
      transition: transform 0.3s;
      z-index: 900;
    }

    .sidebar-header {
      padding: 1.25rem 1.5rem;
      font-weight: 700;
      border-bottom: 1px solid rgba(255,255,255,0.12);
    }

    .nav-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 1rem 1.5rem;
      color: #adb5bd;
      text-decoration: none;
      transition: all 0.2s;
    }

    .nav-item:hover, .nav-item.active {
      background: rgba(255,255,255,0.1);
      color: white;
    }

    .main-content {
      margin-left: 260px;
      margin-top: 70px;
      padding: 2rem;
    }

    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
      .main-content { margin-left: 0; }
    }

    .container {
      max-width: 800px;
      margin: 0 auto;
      background: white;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 2.5rem;
    }

    h1 {
      color: var(--primary);
      text-align: center;
      margin-bottom: 2rem;
    }

    .alert {
      padding: 1rem 1.5rem;
      border-radius: 8px;
      margin-bottom: 2rem;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .alert-success { background: #d4edda; color: #155724; }
    .alert-danger  { background: #f8d7da; color: #721c24; }

    .form-group {
      margin-bottom: 1.8rem;
    }

    label {
      display: block;
      margin-bottom: 0.6rem;
      font-weight: 600;
    }

    input, select, textarea {
      width: 100%;
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
    }

    .datetime-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1.5rem;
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

    @media (max-width: 600px) {
      .datetime-row { grid-template-columns: 1fr; }
    }

    .btn {
      padding: 0.9rem 2rem;
      border-radius: 50px;
      font-weight: 600;
      cursor: pointer;
      border: none;
      transition: all 0.2s;
    }

    .btn-primary {
      background: var(--primary);
      color: white;
    }

    .btn-primary:hover {
      background: var(--primary-dark);
    }

    .btn-secondary {
      background: var(--light);
      border: 1px solid var(--border);
      color: var(--primary);
    }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <button class="menu-toggle" id="menuToggle">☰</button>
    <a href="../public/index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Instructor Panel</div>
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="create-course.php" class="nav-item">
      <i class="fas fa-plus-circle"></i> Create Course
    </a>
    <a href="schedule-live.php?course=<?= $course_id ?>" class="nav-item active">
      <i class="fas fa-video"></i> Schedule Live Class
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <!-- Main Content -->
  <main class="main-content">
    <div class="container">
      <h1>Schedule a New Live Class</h1>

      <?php if ($successMessage): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> <?= htmlspecialchars($successMessage) ?>
        </div>
      <?php endif; ?>

      <?php if ($errorMessage): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($errorMessage) ?>
        </div>
      <?php endif; ?>

      <form method="post" novalidate>
        <div class="form-group">
          <label for="course_id">Select Course *</label>
          <select name="course_id" id="course_id" required>
            <option value="">-- Choose Course --</option>
            <?php foreach ($courses as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $c['id'] == $course_id ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="title">Live Class Title *</label>
          <input 
            type="text" 
            id="title" 
            name="title" 
            required 
            placeholder="e.g. Live Q&A: CSS Flexbox & Grid"
            value="<?= htmlspecialchars($_POST['title'] ?? '') ?>"
          >
        </div>

        <div class="form-group">
          <label for="description">Description / Agenda (optional)</label>
          <textarea 
            id="description" 
            name="description" 
            rows="4"
            placeholder="Topics to cover, goals, etc..."
          ><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="datetime-row">
          <div class="form-group">
            <label for="date">Date *</label>
            <input 
              type="date" 
              id="date" 
              name="date" 
              required 
              min="<?= date('Y-m-d') ?>"
              value="<?= htmlspecialchars($_POST['date'] ?? '') ?>"
            >
          </div>
          <div class="form-group">
            <label for="time">Time (WAT) *</label>
            <input 
              type="time" 
              id="time" 
              name="time" 
              required 
              value="<?= htmlspecialchars($_POST['time'] ?? '') ?>"
            >
          </div>
        </div>

        <div class="form-group">
          <label for="duration">Duration (minutes) *</label>
          <select id="duration" name="duration" required>
            <option value="30"  <?= ($_POST['duration'] ?? 60) == 30  ? 'selected' : '' ?>>30 min</option>
            <option value="60"  <?= ($_POST['duration'] ?? 60) == 60  ? 'selected' : '' ?>>60 min</option>
            <option value="90"  <?= ($_POST['duration'] ?? 60) == 90  ? 'selected' : '' ?>>90 min</option>
            <option value="120" <?= ($_POST['duration'] ?? 60) == 120 ? 'selected' : '' ?>>120 min</option>
          </select>
        </div>

        <div style="text-align:center;">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-video"></i> Schedule Live Class
          </button>
        </div>
      </form>
    </div>
  </main>

  <!-- Mobile Sidebar Toggle -->
  <script>
    document.getElementById('menuToggle')?.addEventListener('click', () => {
      document.getElementById('sidebar').classList.toggle('open');
    });
  </script>
</body>
</html>