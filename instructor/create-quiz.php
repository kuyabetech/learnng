<?php
require '../config.php';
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

// Verify ownership
$stmt = $pdo->prepare("SELECT title FROM courses WHERE id = ? AND instructor_id = ?");
$stmt->execute([$course_id, $user['id']]);
$course = $stmt->fetch();

if (!$course) {
    $_SESSION['msg'] = "Access denied.";
    header("Location: dashboard.php");
    exit;
}

// Fetch lessons for this course
$lessonsStmt = $pdo->prepare("SELECT id, title FROM lessons WHERE course_id = ? ORDER BY order_num");
$lessonsStmt->execute([$course_id]);
$lessons = $lessonsStmt->fetchAll(PDO::FETCH_ASSOC);

$msg = '';
$error = '';

// Handle quiz creation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $passing_score = (int)($_POST['passing_score'] ?? 70);
    $lesson_id = !empty($_POST['lesson_id']) ? (int)$_POST['lesson_id'] : null;

    if (empty($title)) {
        $error = "Quiz title is required.";
    } elseif ($passing_score < 0 || $passing_score > 100) {
        $error = "Passing score must be between 0 and 100.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO quizzes (course_id, lesson_id, title, description, passing_score)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$course_id, $lesson_id, $title, $description, $passing_score]);
            
            $quiz_id = $pdo->lastInsertId();
            $_SESSION['msg'] = "Quiz created successfully!";
            header("Location: edit-quiz.php?id=" . $quiz_id);
            exit;
        } catch (PDOException $e) {
            $error = "Error saving quiz. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Create Quiz • <?= htmlspecialchars($course['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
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
      padding-top: 60px;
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

    .form-group {
      margin-bottom: 1.5rem;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
    }
    input, textarea, select {
      width: 100%;
      padding: 0.85rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
      transition: border-color 0.2s;
    }
    input:focus, textarea:focus, select:focus {
      outline: none;
      border-color: var(--primary);
    }
    textarea {
      min-height: 120px;
      resize: vertical;
    }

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
      box-shadow: 0 4px 10px rgba(67, 97, 238, 0.3);
    }
    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }
    .btn-secondary {
      background: var(--gray);
      box-shadow: 0 4px 10px rgba(108, 117, 125, 0.2);
    }
    .btn-secondary:hover {
      background: #5a6268;
    }

    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      font-weight: 600;
    }
    .alert-danger {
      background: #fdf2f5;
      color: #c2255c;
      border-left: 4px solid var(--danger);
    }

    /* Preview Styles */
    .preview-card {
      border: 1px solid var(--border);
      border-radius: var(--radius);
      overflow: hidden;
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
      min-height: 2.5rem;
    }
    .preview-desc {
      color: var(--gray);
      line-height: 1.6;
      min-height: 6rem;
    }
    .preview-meta {
      display: flex;
      justify-content: space-between;
      color: var(--gray);
      font-size: 0.9rem;
      margin-top: 1rem;
    }
    .preview-badge {
      display: inline-block;
      padding: 0.25rem 0.6rem;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 700;
    }
    .badge-lesson { background: rgba(67, 97, 238, 0.1); color: var(--primary); }
    .badge-course { background: rgba(108, 117, 125, 0.1); color: var(--gray); }

    @media (max-width: 600px) {
      .navbar { padding: 0 1rem; }
      .container { padding: 1.5rem; }
      .btn {
        width: 100%;
        justify-content: center;
      }
    }
  </style>
</head>
<body>

  <nav class="navbar">
    <a href="../index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <div class="container">
    <div class="form-section">
      <h2><i class="fas fa-edit"></i> Create New Quiz</h2>

      <?php if ($error): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="post">
        <div class="form-group">
          <label for="title">Quiz Title *</label>
          <input 
            type="text" 
            id="title" 
            name="title" 
            value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" 
            placeholder="e.g. JavaScript Fundamentals Quiz"
            required
            oninput="updatePreview()"
          >
        </div>

        <div class="form-group">
          <label for="lesson_id">Assign to Lesson (Optional)</label>
          <select 
            id="lesson_id" 
            name="lesson_id"
            oninput="updatePreview()"
          >
            <option value="">None (course-level quiz)</option>
            <?php foreach ($lessons as $lesson): ?>
              <option value="<?= $lesson['id'] ?>" <?= (($_POST['lesson_id'] ?? '') == $lesson['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($lesson['title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <small style="color:var(--gray); display:block; margin-top:0.25rem;">
            Assign to a specific lesson or leave as course-level quiz
          </small>
        </div>

        <div class="form-group">
          <label for="description">Description</label>
          <textarea 
            id="description" 
            name="description" 
            placeholder="Describe what this quiz covers..."
            oninput="updatePreview()"
          ><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label for="passing_score">Passing Score (%) *</label>
          <input 
            type="number" 
            id="passing_score" 
            name="passing_score" 
            value="<?= (int)($_POST['passing_score'] ?? 70) ?>" 
            min="0" 
            max="100"
            placeholder="70"
            required
            oninput="updatePreview()"
          >
          <small style="color:var(--gray);">
            Students must score at least this % to pass
          </small>
        </div>

        <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
          <button type="submit" class="btn">
            <i class="fas fa-save"></i> Create Quiz
          </button>
          <a href="quizzes.php?course=<?= $course_id ?>" class="btn btn-secondary">
            <i class="fas fa-times"></i> Cancel
          </a>
        </div>
      </form>
    </div>

    <div class="preview-section">
      <h2><i class="fas fa-eye"></i> Live Preview</h2>
      <div class="preview-card">
        <div class="preview-header">
          <div class="preview-title" id="previewTitle">Quiz Title</div>
          <div class="preview-desc" id="previewDesc">Add a description...</div>
          <div class="preview-meta">
            <span id="previewType">Course-Level Quiz</span>
            <span>Passing: <strong id="previewScore">70%</strong></span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    function updatePreview() {
      const title = document.getElementById('title').value || 'Quiz Title';
      const desc = document.getElementById('description').value || 'Add a description...';
      const score = parseInt(document.getElementById('passing_score').value) || 70;
      const lessonSelect = document.getElementById('lesson_id');
      const lessonText = lessonSelect.options[lessonSelect.selectedIndex].text;

      document.getElementById('previewTitle').textContent = title;
      document.getElementById('previewDesc').textContent = desc;
      document.getElementById('previewScore').textContent = score + '%';
      
      if (lessonSelect.value) {
        document.getElementById('previewType').innerHTML = 
          '<span class="preview-badge badge-lesson">Lesson: ' + lessonText + '</span>';
      } else {
        document.getElementById('previewType').innerHTML = 
          '<span class="preview-badge badge-course">Course-Level Quiz</span>';
      }
    }

    // Initialize preview
    document.addEventListener('DOMContentLoaded', updatePreview);
  </script>
</body>
</html>