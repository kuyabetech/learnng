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

// Fetch quizzes
$quizzes = $pdo->prepare("
    SELECT q.*, 
           COUNT(DISTINCT qa.id) as total_questions,
           COUNT(DISTINCT att.id) as total_attempts
    FROM quizzes q
    LEFT JOIN questions qa ON q.id = qa.quiz_id
    LEFT JOIN quiz_attempts att ON q.id = att.quiz_id
    WHERE q.course_id = ?
    GROUP BY q.id
    ORDER BY q.created_at DESC
");
$quizzes->execute([$course_id]);
$quizList = $quizzes->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Manage Quizzes • <?= htmlspecialchars($course['title']) ?></title>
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
      font-family: 'Segoe UI', sans-serif;
      background: #f5f7ff;
      padding-top: 60px;
    }

    .navbar {
      position: fixed; top: 0; width: 100%;
      background: white; padding: 1rem 2rem;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
      display: flex; align-items: center;
    }
    .container {
      max-width: 900px; margin: 0 auto; padding: 2rem;
    }
    .header {
      display: flex; justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .title h1 {
      font-size: 1.8rem; margin-bottom: 0.25rem;
    }
    .btn {
      display: inline-block;
      padding: 0.75rem 1.5rem;
      background: var(--primary);
      color: white;
      text-decoration: none;
      border-radius: 8px;
      font-weight: 600;
      transition: background 0.2s;
    }
    .btn:hover { background: var(--primary-dark); }

    .quiz-card {
      background: white; padding: 1.5rem;
      border-radius: var(--radius);
      margin-bottom: 1.5rem;
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    .quiz-header {
      display: flex; justify-content: space-between;
      margin-bottom: 1rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .quiz-title {
      font-size: 1.25rem; font-weight: 700;
      color: var(--dark);
    }
    .quiz-meta {
      display: flex; gap: 1.5rem;
      color: var(--gray);
      font-size: 0.9rem;
    }
    .actions a {
      margin-left: 1rem;
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }
    .empty { text-align: center; padding: 3rem; color: var(--gray); }
  </style>
</head>
<body>
  <nav class="navbar">
    <a href="../public/index.php" style="font-weight:800; color:var(--primary);">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <div class="container">
    <div class="header">
      <div class="title">
        <h1><i class="fas fa-question-circle"></i> Manage Quizzes</h1>
        <p>For course: <strong><?= htmlspecialchars($course['title']) ?></strong></p>
      </div>
      <a href="create-quiz.php?course=<?= $course_id ?>" class="btn">
        <i class="fas fa-plus"></i> New Quiz
      </a>
    </div>

    <?php if ($quizList): ?>
      <?php foreach ($quizList as $quiz): ?>
        <div class="quiz-card">
          <div class="quiz-header">
            <div>
              <div class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></div>
              <div style="color:var(--gray); margin-top:0.25rem;"><?= htmlspecialchars(substr($quiz['description'], 0, 100)) ?>...</div>
            </div>
            <div class="quiz-meta">
              <span><?= $quiz['total_questions'] ?> questions</span>
              <span><?= $quiz['total_attempts'] ?> attempts</span>
              <span>Pass: <?= $quiz['passing_score'] ?>%</span>
            </div>
          </div>
          <div class="actions">
            <a href="edit-quiz.php?id=<?= $quiz['id'] ?>">Edit</a>
            <a href="view-results.php?quiz=<?= $quiz['id'] ?>">View Results</a>
            <!-- Delete with confirmation -->
            <a href="#" style="color:var(--danger);" onclick="confirmDelete(<?= $quiz['id'] ?>)">Delete</a>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="empty">
        <i class="fas fa-question-circle" style="font-size:3rem; margin-bottom:1rem;"></i>
        <h3>No quizzes yet</h3>
        <p>Create your first quiz to test student knowledge.</p>
      </div>
    <?php endif; ?>
  </div>

  <script>
    function confirmDelete(quizId) {
      if (confirm("Are you sure you want to delete this quiz? This cannot be undone.")) {
        window.location.href = 'delete-quiz.php?id=' + quizId;
      }
    }
  </script>
</body>
</html>