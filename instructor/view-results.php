<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../public/login.php");
    exit;
}

$quiz_id = filter_input(INPUT_GET, 'quiz', FILTER_VALIDATE_INT);
if (!$quiz_id) {
    $_SESSION['msg'] = "Quiz not specified.";
    header("Location: dashboard.php");
    exit;
}

// Verify instructor owns this quiz
$stmt = $pdo->prepare("
    SELECT q.title, c.title AS course_title, c.instructor_id
    FROM quizzes q
    JOIN courses c ON q.course_id = c.id
    WHERE q.id = ?
");
$stmt->execute([$quiz_id]);
$quiz = $stmt->fetch();

if (!$quiz || $quiz['instructor_id'] != $user['id']) {
    $_SESSION['msg'] = "Access denied.";
    header("Location: dashboard.php");
    exit;
}

// Fetch all student attempts
$stmt = $pdo->prepare("
    SELECT 
        ua.username AS student_name,
        att.score,
        att.completed_at,
        CASE WHEN att.score >= ? THEN 'Passed' ELSE 'Failed' END as status
    FROM quiz_attempts att
    JOIN users ua ON att.user_id = ua.id
    WHERE att.quiz_id = ?
    ORDER BY att.score DESC, att.completed_at ASC
");
$stmt->execute([$quiz['passing_score'] ?? 70, $quiz_id]);
$results = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Quiz Results • <?= htmlspecialchars($quiz['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --success: #06d6a0;
      --danger: #ef476f;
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
      margin-bottom: 2rem;
    }
    .header h1 {
      font-size: 1.8rem; margin-bottom: 0.25rem;
    }
    .quiz-info {
      display: flex; justify-content: space-between;
      color: var(--gray);
      font-size: 0.95rem;
      margin-bottom: 1.5rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .stats {
      display: flex; gap: 1.5rem;
      margin-bottom: 2rem;
      flex-wrap: wrap;
    }
    .stat-card {
      background: white; padding: 1rem;
      border-radius: var(--radius);
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
      min-width: 120px;
    }
    .stat-value {
      font-size: 1.5rem; font-weight: 700;
      color: var(--primary);
    }
    .stat-label {
      font-size: 0.85rem; color: var(--gray);
    }

    table {
      width: 100%;
      background: white;
      border-collapse: collapse;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    th {
      background: var(--light);
      padding: 1rem;
      text-align: left;
      font-weight: 600;
      color: var(--dark);
    }
    td {
      padding: 1rem;
      border-top: 1px solid var(--border);
    }
    .status-pass {
      color: var(--success);
      font-weight: 600;
    }
    .status-fail {
      color: var(--danger);
      font-weight: 600;
    }
    .empty { text-align: center; padding: 3rem; color: var(--gray); }
    .btn-back {
      display: inline-block;
      background: var(--gray);
      color: white;
      padding: 0.5rem 1.25rem;
      border-radius: 8px;
      text-decoration: none;
      font-weight: 600;
      margin-top: 1.5rem;
    }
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
      <h1><i class="fas fa-chart-bar"></i> Quiz Results</h1>
      <div class="quiz-info">
        <div><strong><?= htmlspecialchars($quiz['title']) ?></strong></div>
        <div>Course: <?= htmlspecialchars($quiz['course_title']) ?></div>
        <div>Passing Score: <?= $quiz['passing_score'] ?? 70 ?>%</div>
      </div>
    </div>

    <?php if ($results): ?>
      <?php
      $total = count($results);
      $passed = array_filter($results, fn($r) => $r['status'] === 'Passed');
      $pass_count = count($passed);
      $avg_score = array_sum(array_column($results, 'score')) / $total;
      ?>

      <div class="stats">
        <div class="stat-card">
          <div class="stat-value"><?= $total ?></div>
          <div class="stat-label">Total Attempts</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?= $pass_count ?></div>
          <div class="stat-label">Passed</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?= round($avg_score) ?>%</div>
          <div class="stat-label">Average Score</div>
        </div>
      </div>

      <table>
        <thead>
          <tr>
            <th>Student</th>
            <th>Score</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($results as $result): ?>
            <tr>
              <td><?= htmlspecialchars($result['student_name']) ?></td>
              <td><?= $result['score'] ?>%</td>
              <td class="<?= $result['status'] === 'Passed' ? 'status-pass' : 'status-fail' ?>">
                <?= $result['status'] ?>
              </td>
              <td><?= date('M j, Y', strtotime($result['completed_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <div class="empty">
        <i class="fas fa-chart-bar" style="font-size:3rem; margin-bottom:1rem;"></i>
        <h3>No quiz attempts yet</h3>
        <p>Students will appear here after they take the quiz.</p>
      </div>
    <?php endif; ?>

    <a href="quizzes.php?course=<?= $_GET['course'] ?? '' ?>" class="btn-back">
      <i class="fas fa-arrow-left"></i> Back to Quizzes
    </a>
  </div>
</body>
</html>