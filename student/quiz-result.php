<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

$quiz_id = filter_input(INPUT_GET, 'quiz', FILTER_VALIDATE_INT);
if (!$quiz_id) {
    $_SESSION['msg'] = "Quiz not found.";
    header("Location: dashboard.php");
    exit;
}

// Fetch quiz details
$quizStmt = $pdo->prepare("
    SELECT q.id, q.title, q.passing_score, q.course_id, c.title AS course_title
    FROM quizzes q
    JOIN courses c ON q.course_id = c.id
    WHERE q.id = ?
");
$quizStmt->execute([$quiz_id]);
$quiz = $quizStmt->fetch();

if (!$quiz) {
    $_SESSION['msg'] = "Quiz not found.";
    header("Location: dashboard.php");
    exit;
}

// Get result from session (set in process-quiz.php)
if (!isset($_SESSION['quiz_result'])) {
    $_SESSION['msg'] = "No quiz result found.";
    header("Location: course.php?course=" . $quiz['course_id']);
    exit;
}

$result = $_SESSION['quiz_result'];
$score = $result['score'];
$passing_score = $result['passing_score'];
$passed = $result['passed'];
$course_id = $result['course_id'];

// Fetch questions and user's answers
$questions = $pdo->prepare("
    SELECT 
        q.id, 
        q.question_text,
        o.option_text AS selected_option,
        co.option_text AS correct_option,
        CASE WHEN co.id = uo.id THEN 1 ELSE 0 END as is_correct
    FROM questions q
    LEFT JOIN options uo ON uo.question_id = q.id 
        AND uo.id = (
            SELECT oa.id 
            FROM options oa 
            WHERE oa.question_id = q.id 
            AND FIND_IN_SET(oa.id, ?)
        )
    LEFT JOIN options co ON co.question_id = q.id AND co.is_correct = 1
    WHERE q.quiz_id = ?
    ORDER BY q.id
");

// Reconstruct user's answer IDs from session or attempt
$attempt = $pdo->prepare("SELECT * FROM quiz_attempts WHERE user_id = ? AND quiz_id = ?");
$attempt->execute([$_SESSION['user_id'], $quiz_id]);
$attemptData = $attempt->fetch();

// For simplicity, we'll show only score and pass/fail
// (Full answer review requires storing selected options in attempts table)
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Quiz Result • <?= htmlspecialchars($quiz['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --success: #06d6a0;
      --danger: #ef476f;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Segoe UI', sans-serif;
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
      max-width: 800px;
      margin: 0 auto;
      padding: 2rem;
    }

    .result-card {
      background: white;
      padding: 3rem 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      text-align: center;
    }

    .result-icon {
      font-size: 5rem;
      margin-bottom: 1.5rem;
    }
    .result-pass .result-icon { color: var(--success); }
    .result-fail .result-icon { color: var(--danger); }

    .result-title {
      font-size: 2rem;
      margin-bottom: 1rem;
    }
    .result-score {
      font-size: 3rem;
      font-weight: 800;
      color: var(--primary);
      margin: 1rem 0;
    }
    .result-message {
      font-size: 1.1rem;
      color: var(--gray);
      margin-bottom: 2rem;
    }

    .btn {
      display: inline-block;
      padding: 0.75rem 2rem;
      background: var(--primary);
      color: white;
      text-decoration: none;
      border-radius: 50px;
      font-weight: 600;
      transition: background 0.2s;
    }
    .btn:hover {
      background: #3a56d4;
    }
    .btn-outline {
      background: transparent;
      border: 2px solid var(--primary);
      color: var(--primary);
    }
    .btn-outline:hover {
      background: var(--light);
    }

    .actions {
      display: flex;
      justify-content: center;
      gap: 1rem;
      flex-wrap: wrap;
    }

    @media (max-width: 600px) {
      .navbar { padding: 0 1rem; }
      .container { padding: 1.5rem; }
      .result-score { font-size: 2.5rem; }
    }
  </style>
</head>
<body>

  <nav class="navbar">
    <a href="../public/index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <div class="container">
    <div class="result-card <?= $passed ? 'result-pass' : 'result-fail' ?>">
      <div class="result-icon">
        <?php if ($passed): ?>
          <i class="fas fa-check-circle"></i>
        <?php else: ?>
          <i class="fas fa-times-circle"></i>
        <?php endif; ?>
      </div>

      <h1 class="result-title">
        <?= $passed ? 'Congratulations!' : 'Keep Trying!' ?>
      </h1>

      <div class="result-score"><?= $score ?>%</div>

      <p class="result-message">
        <?php if ($passed): ?>
          You passed the quiz! Great job.
        <?php else: ?>
          You scored below the passing mark (<?= $passing_score ?>%). Review the lesson and try again.
        <?php endif; ?>
      </p>

      <div class="actions">
        <a href="course.php?course=<?= $course_id ?>" class="btn">
          <i class="fas fa-book"></i> Back to Course
        </a>
        <?php if (!$passed): ?>
          <a href="take-quiz.php?quiz=<?= $quiz_id ?>" class="btn btn-outline">
            <i class="fas fa-redo"></i> Retake Quiz
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

</body>
</html>