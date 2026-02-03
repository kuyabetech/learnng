<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../public/login.php");
    exit;
}

$quiz_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$quiz_id) {
    $_SESSION['msg'] = "Quiz not specified.";
    header("Location: dashboard.php");
    exit;
}

// Verify ownership
$stmt = $pdo->prepare("
    SELECT q.*, c.title AS course_title, c.instructor_id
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

$msg = '';
$error = '';

// Handle new question submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['question_text'])) {
    $question_text = trim($_POST['question_text'] ?? '');
    $options = $_POST['options'] ?? [];
    $correct_index = (int)($_POST['correct_option'] ?? -1);

    if (empty($question_text)) {
        $error = "Question text is required.";
    } elseif (count($options) < 2) {
        $error = "At least 2 options are required.";
    } elseif ($correct_index < 0 || $correct_index >= count($options)) {
        $error = "Please select a correct answer.";
    } else {
        try {
            // Insert question
            $stmt = $pdo->prepare("INSERT INTO questions (quiz_id, question_text) VALUES (?, ?)");
            $stmt->execute([$quiz_id, $question_text]);
            $question_id = $pdo->lastInsertId();

            // Insert options
            foreach ($options as $i => $opt_text) {
                if (trim($opt_text)) {
                    $is_correct = ($i == $correct_index) ? 1 : 0;
                    $stmt = $pdo->prepare("INSERT INTO options (question_id, option_text, is_correct) VALUES (?, ?, ?)");
                    $stmt->execute([$question_id, trim($opt_text), $is_correct]);
                }
            }
            $msg = "Question added successfully!";
            // Clear POST to avoid resubmission
            $_POST = [];
        } catch (PDOException $e) {
            $error = "Error saving question. Please try again.";
        }
    }
}

// Fetch existing questions with options
$questions = $pdo->prepare("
    SELECT 
        q.id, 
        q.question_text,
        o.id as option_id,
        o.option_text,
        o.is_correct
    FROM questions q
    LEFT JOIN options o ON q.id = o.question_id
    WHERE q.quiz_id = ?
    ORDER BY q.id, o.id
");
$questions->execute([$quiz_id]);
$questionList = [];

while ($row = $questions->fetch()) {
    if (!isset($questionList[$row['id']])) {
        $questionList[$row['id']] = [
            'id' => $row['id'],
            'text' => $row['question_text'],
            'options' => []
        ];
    }
    if ($row['option_id']) {
        $questionList[$row['id']]['options'][] = [
            'id' => $row['option_id'],
            'text' => $row['option_text'],
            'is_correct' => $row['is_correct']
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Edit Quiz • <?= htmlspecialchars($quiz['title']) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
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
    }

    .page-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .quiz-title h1 {
      font-size: 1.6rem;
      margin-bottom: 0.25rem;
    }
    .quiz-meta {
      display: flex;
      gap: 1.5rem;
      color: var(--gray);
      font-size: 0.95rem;
    }

    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      font-weight: 600;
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

    .form-section, .questions-section {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      margin-bottom: 2rem;
    }
    .form-section h2, .questions-section h2 {
      margin-bottom: 1.5rem;
      color: var(--dark);
    }

    .form-group {
      margin-bottom: 1.5rem;
    }
    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
    }
    input, textarea {
      width: 100%;
      padding: 0.85rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 1rem;
    }
    input:focus, textarea:focus {
      outline: none;
      border-color: var(--primary);
    }

    .option-row {
      display: flex;
      gap: 1rem;
      margin-bottom: 0.75rem;
      align-items: center;
    }
    .option-input {
      flex: 1;
    }
    .btn-add-option {
      background: var(--gray);
      color: white;
      border: none;
      width: 36px;
      height: 36px;
      border-radius: 50%;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .btn-add-option:hover {
      background: #5a6268;
    }

    .correct-radio {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-top: 0.5rem;
    }

    .question-card {
      background: var(--light);
      padding: 1.5rem;
      border-radius: var(--radius);
      margin-bottom: 1.5rem;
    }
    .question-header {
      display: flex;
      justify-content: space-between;
      margin-bottom: 1rem;
    }
    .question-text {
      font-weight: 600;
      margin-bottom: 1rem;
      color: var(--dark);
    }
    .option-item {
      padding: 0.75rem;
      background: white;
      border-radius: 8px;
      margin-bottom: 0.5rem;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .option-correct {
      color: var(--success);
      font-weight: 600;
    }
    .option-incorrect {
      color: var(--gray);
    }

    .actions {
      display: flex;
      gap: 1rem;
      flex-wrap: wrap;
    }
    .btn {
      padding: 0.75rem 1.5rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 8px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      text-decoration: none;
    }
    .btn:hover {
      background: var(--primary-dark);
    }
    .btn-secondary {
      background: var(--gray);
    }
    .btn-secondary:hover {
      background: #5a6268;
    }

    @media (max-width: 600px) {
      .navbar { padding: 0 1rem; }
      .container { padding: 1.5rem; }
      .page-header { flex-direction: column; align-items: stretch; }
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
    <div class="page-header">
      <div class="quiz-title">
        <h1><i class="fas fa-edit"></i> Edit Quiz</h1>
        <p><?= htmlspecialchars($quiz['course_title']) ?></p>
      </div>
      <div class="quiz-meta">
        <span><i class="fas fa-question-circle"></i> <?= count($questionList) ?> Questions</span>
        <span><i class="fas fa-trophy"></i> Passing: <?= $quiz['passing_score'] ?>%</span>
      </div>
    </div>

    <?php if ($msg): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <!-- Add New Question -->
    <div class="form-section">
      <h2><i class="fas fa-plus-circle"></i> Add New Question</h2>
      <form method="post">
        <div class="form-group">
          <label>Question *</label>
          <textarea 
            name="question_text" 
            rows="3" 
            placeholder="Enter your question..."
            required
          ><?= htmlspecialchars($_POST['question_text'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label>Options *</label>
          <div id="options-container">
            <div class="option-row">
              <input type="text" name="options[]" placeholder="Option 1" required>
              <button type="button" class="btn-add-option" onclick="removeOption(this)">−</button>
            </div>
            <div class="option-row">
              <input type="text" name="options[]" placeholder="Option 2" required>
              <button type="button" class="btn-add-option" onclick="removeOption(this)">−</button>
            </div>
          </div>
          <button type="button" class="btn btn-secondary" style="margin-top:1rem;" onclick="addOption()">
            <i class="fas fa-plus"></i> Add Option
          </button>
        </div>

        <div class="correct-radio">
          <label>Select Correct Answer:</label>
          <div id="radio-buttons" style="display:flex; gap:1rem; margin-top:0.5rem;">
            <label><input type="radio" name="correct_option" value="0" required> Option 1</label>
            <label><input type="radio" name="correct_option" value="1" required> Option 2</label>
          </div>
        </div>

        <button type="submit" class="btn" style="margin-top:1.5rem;">
          <i class="fas fa-save"></i> Add Question
        </button>
      </form>
    </div>

    <!-- Existing Questions -->
    <div class="questions-section">
      <h2><i class="fas fa-list"></i> Existing Questions (<?= count($questionList) ?>)</h2>
      
      <?php if ($questionList): ?>
        <?php foreach ($questionList as $q): ?>
          <div class="question-card">
            <div class="question-header">
              <span>Question <?= array_search($q, $questionList) + 1 ?></span>
            </div>
            <div class="question-text"><?= htmlspecialchars($q['text']) ?></div>
            <?php foreach ($q['options'] as $opt): ?>
              <div class="option-item">
                <span><?= htmlspecialchars($opt['text']) ?></span>
                <span class="<?= $opt['is_correct'] ? 'option-correct' : 'option-incorrect' ?>">
                  <?= $opt['is_correct'] ? '<i class="fas fa-check"></i> Correct' : 'Incorrect' ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <p>No questions added yet.</p>
      <?php endif; ?>
    </div>

    <div class="actions">
      <a href="quizzes.php?course=<?= $quiz['course_id'] ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Quizzes
      </a>
      <a href="../public/course.php?id=<?= $quiz['course_id'] ?>" target="_blank" class="btn">
        <i class="fas fa-eye"></i> Preview Course
      </a>
    </div>
  </div>

  <script>
    let optionCount = 2;

    function addOption() {
      const container = document.getElementById('options-container');
      const radioContainer = document.getElementById('radio-buttons');
      
      const div = document.createElement('div');
      div.className = 'option-row';
      div.innerHTML = `
        <input type="text" name="options[]" placeholder="Option ${optionCount + 1}" required>
        <button type="button" class="btn-add-option" onclick="removeOption(this)">−</button>
      `;
      container.appendChild(div);
      
      const radio = document.createElement('label');
      radio.innerHTML = `<input type="radio" name="correct_option" value="${optionCount}" required> Option ${optionCount + 1}`;
      radioContainer.appendChild(radio);
      
      optionCount++;
    }

    function removeOption(button) {
      if (document.querySelectorAll('.option-row').length <= 2) {
        alert('At least 2 options are required.');
        return;
      }
      button.parentElement.remove();
      // Note: Radio buttons aren't removed for simplicity
    }

    // Initialize radio buttons
    document.addEventListener('DOMContentLoaded', () => {
      const radios = document.querySelectorAll('input[name="correct_option"]');
      radios.forEach((radio, index) => {
        radio.value = index;
        radio.nextElementSibling.textContent = `Option ${index + 1}`;
      });
    });
  </script>
</body>
</html>