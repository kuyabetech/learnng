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

// Fetch quiz + course info
$stmt = $pdo->prepare("
    SELECT q.*, c.title AS course_title, c.id AS course_id
    FROM quizzes q
    JOIN courses c ON q.course_id = c.id
    WHERE q.id = ?
");
$stmt->execute([$quiz_id]);
$quiz = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quiz) {
    $_SESSION['msg'] = "Quiz not found.";
    header("Location: dashboard.php");
    exit;
}

// Block if already attempted
$attempt = $pdo->prepare("SELECT id FROM quiz_attempts WHERE user_id = ? AND quiz_id = ?");
$attempt->execute([$user['id'], $quiz_id]);
if ($attempt->fetch()) {
    $_SESSION['msg'] = "You've already completed this quiz.";
    header("Location: course.php?course=" . $quiz['course_id']);
    exit;
}

// Fetch questions
$qStmt = $pdo->prepare("
    SELECT id, question_text
    FROM questions
    WHERE quiz_id = ?
    ORDER BY id
");
$qStmt->execute([$quiz_id]);
$questions = $qStmt->fetchAll(PDO::FETCH_ASSOC);

if (!$questions) {
    $_SESSION['msg'] = "This quiz has no questions.";
    header("Location: dashboard.php");
    exit;
}

// Fetch options for each question
foreach ($questions as &$q) {
    $opt = $pdo->prepare("
        SELECT id, option_text
        FROM options
        WHERE question_id = ?
        ORDER BY id
    ");
    $opt->execute([$q['id']]);
    $q['options'] = $opt->fetchAll(PDO::FETCH_ASSOC);
}
unset($q);

// Timer in seconds (default 10 minutes)
$timeLimit = (int)($quiz['time_limit'] ?? 600);

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($quiz['title']) ?> • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --danger: #ef4444;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
    }

    * { margin:0; padding:0; box-sizing:border-box; }
    body {
      font-family: system-ui, sans-serif;
      background: #f8f9ff;
      color: var(--dark);
      min-height: 100vh;
      padding-top: 80px;
    }

    .navbar {
      position: fixed;
      top: 0; left: 0; right: 0;
      height: 70px;
      background: white;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
      z-index: 1000;
      display: flex;
      align-items: center;
      padding: 0 1.5rem;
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

    .container {
      max-width: 900px;
      margin: 0 auto;
      padding: 1.5rem;
    }

    .quiz-header {
      text-align: center;
      margin-bottom: 2.5rem;
    }

    .quiz-title {
      font-size: 2rem;
      margin-bottom: 0.5rem;
    }

    .quiz-info {
      color: var(--gray);
      font-size: 1rem;
    }

    .timer-box {
      position: fixed;
      top: 80px;
      right: 20px;
      background: white;
      padding: 12px 20px;
      border-radius: 50px;
      box-shadow: var(--shadow);
      font-weight: 600;
      z-index: 999;
      font-size: 1.1rem;
      transition: all 0.3s;
    }

    .timer-warning {
      color: var(--danger);
      animation: pulse 1s infinite;
    }

    @keyframes pulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.05); }
    }

    .question-card {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      margin-bottom: 2rem;
      box-shadow: var(--shadow);
    }

    .question-text {
      font-size: 1.25rem;
      font-weight: 600;
      margin-bottom: 1.5rem;
    }

    .option-label {
      display: block;
      padding: 1rem;
      margin-bottom: 0.75rem;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.2s;
    }

    .option-label:hover {
      border-color: var(--primary);
      background: rgba(67,97,238,0.05);
    }

    .option-label input {
      margin-right: 12px;
    }

    .submit-btn {
      background: var(--primary);
      color: white;
      border: none;
      padding: 1rem 2.5rem;
      border-radius: 50px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
      display: block;
      margin: 2rem auto 0;
      transition: all 0.2s;
    }

    .submit-btn:hover:not(:disabled) {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }

    .submit-btn:disabled {
      background: #cbd5e1;
      cursor: not-allowed;
    }

    @media (max-width: 768px) {
      .container { padding: 1rem; }
      .quiz-title { font-size: 1.6rem; }
      .question-card { padding: 1.5rem; }
      .timer-box { right: 10px; top: 80px; font-size: 1rem; padding: 8px 14px; }
    }
  </style>
</head>
<body>

  <!-- Navbar -->
  <nav class="navbar">
    <a href="../index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <!-- Timer -->
  <div class="timer-box" id="timerBox">
    ⏱ Time left: <span id="timer"><?= gmdate("i:s", $timeLimit) ?></span>
  </div>

  <div class="container">
    <div class="quiz-header">
      <h1 class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></h1>
      <p class="quiz-info">
        Course: <?= htmlspecialchars($quiz['course_title']) ?><br>
        Questions: <?= count($questions) ?> • 
        Passing score: <?= (int)$quiz['passing_score'] ?>%
      </p>
    </div>

    <form method="post" action="process-quiz.php" id="quizForm">
      <!-- CSRF protection -->
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="quiz_id" value="<?= (int)$quiz_id ?>">

      <?php foreach ($questions as $i => $q): ?>
        <div class="question-card">
          <div class="question-text">
            Question <?= $i + 1 ?> of <?= count($questions) ?>: 
            <?= htmlspecialchars($q['question_text']) ?>
          </div>

          <?php foreach ($q['options'] as $opt): ?>
            <label class="option-label">
              <input type="radio" name="answers[<?= $q['id'] ?>]" value="<?= $opt['id'] ?>" required>
              <?= htmlspecialchars($opt['option_text']) ?>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>

      <button type="submit" class="submit-btn" id="submitBtn">Submit Quiz</button>
    </form>
  </div>

  <script>
    let timeLeft = <?= $timeLimit ?>;

    const timerEl   = document.getElementById('timer');
    const timerBox  = document.getElementById('timerBox');
    const form      = document.getElementById('quizForm');
    const submitBtn = document.getElementById('submitBtn');

    function updateTimer() {
      if (timeLeft < 0) return;

      const minutes = Math.floor(timeLeft / 60);
      const seconds = timeLeft % 60;

      timerEl.textContent = minutes.toString().padStart(2, '0') + ':' + seconds.toString().padStart(2, '0');

      if (timeLeft <= 60) {
        timerBox.classList.add('timer-warning');
      }

      if (timeLeft <= 0) {
        alert("Time's up! Submitting your quiz automatically.");
        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting...';
        form.submit();
        clearInterval(timerInterval);
      }

      timeLeft--;
    }

    // Start timer
    updateTimer();
    const timerInterval = setInterval(updateTimer, 1000);

    // Prevent double submit
    form.addEventListener('submit', () => {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Submitting...';
      clearInterval(timerInterval);
    });

    // Warn before leaving
    window.addEventListener('beforeunload', (e) => {
      e.preventDefault();
      e.returnValue = '';
    });

    // Basic back protection
    history.pushState(null, null, location.href);
    window.onpopstate = () => history.go(1);
  </script>

</body>
</html>