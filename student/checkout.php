<?php
// student/checkout.php
require '../config.php';
requireLogin();

$course_id = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);
if (!$course_id) {
    $_SESSION['msg'] = "Invalid course selection.";
    header("Location: ../student/enrolled-courses.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.price, c.thumbnail
    FROM courses c
    WHERE c.id = ? AND c.price > 0
");
$stmt->execute([$course_id]);
$course = $stmt->fetch();

if (!$course) {
    $_SESSION['msg'] = "Course not found or it's free.";
    header("Location: ../student/enrolled-courses.php");
    exit;
}

// Optional: already paid check
$check = $pdo->prepare("
    SELECT paid FROM enrollments 
    WHERE user_id = ? AND course_id = ?
");
$check->execute([$_SESSION['user_id'], $course_id]);
$enrollment = $check->fetch();

if ($enrollment && $enrollment['paid']) {
    $_SESSION['msg'] = "You already have access to this course.";
    header("Location: ../student/lessons.php?course=$course_id");
    exit;
}

$msg = $_SESSION['msg'] ?? null;
unset($_SESSION['msg']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Checkout - <?= htmlspecialchars($course['title']) ?> • LearnNG</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --success: #06d6a0;
      --danger: #ef476f;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --radius: 12px;
      --shadow: 0 6px 16px rgba(0,0,0,0.08);
    }
    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: linear-gradient(135deg, #f5f7ff, #eef2ff);
      min-height: 100vh;
      margin: 0;
      padding: 1.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .container {
      background: white;
      max-width: 500px;
      width: 100%;
      padding: 2.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
    }
    .header {
      text-align: center;
      margin-bottom: 2rem;
    }
    .header h1 {
      color: var(--primary);
      font-size: 1.8rem;
      margin-bottom: 0.5rem;
    }
    .course-card {
      background: var(--light);
      border-radius: var(--radius);
      padding: 1.5rem;
      margin-bottom: 2rem;
      display: flex;
      flex-direction: column;
      gap: 1rem;
    }
    .course-title {
      font-size: 1.4rem;
      font-weight: 600;
      color: var(--dark);
    }
    .price {
      font-size: 2rem;
      font-weight: 800;
      color: var(--primary);
      text-align: center;
    }
    .price-note {
      text-align: center;
      color: var(--gray);
      font-size: 0.95rem;
    }
    .btn-pay {
      width: 100%;
      padding: 1rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 50px;
      font-size: 1.15rem;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.25s;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
    }
    .btn-pay:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
    }
    .btn-pay:disabled {
      background: #a5b4fc;
      cursor: not-allowed;
    }
    .alert {
      padding: 1rem;
      border-radius: 8px;
      margin-bottom: 1.5rem;
      text-align: center;
    }
    .alert-success { background: #d4edda; color: #155724; }
    .alert-danger  { background: #f8d7da; color: #721c24; }
    .back-link {
      display: block;
      text-align: center;
      margin-top: 1.5rem;
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }
  </style>
</head>
<body>

  <div class="container">
    <div class="header">
      <h1><i class="fas fa-lock"></i> Secure Checkout</h1>
      <p>Complete your payment to unlock full access</p>
    </div>

    <?php if ($msg): ?>
      <div class="alert <?= strpos($msg, 'success') !== false ? 'alert-success' : 'alert-danger' ?>">
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <div class="course-card">
      <h2 class="course-title"><?= htmlspecialchars($course['title']) ?></h2>
      <div class="price">₦<?= number_format($course['price'], 2) ?></div>
      <div class="price-note">
        One-time payment • Lifetime access • Secure via Paystack
      </div>
    </div>

    <form action="../paystack/init.php" method="GET">
      <input type="hidden" name="course_id" value="<?= $course_id ?>">
      <button type="submit" id="payButton" class="btn-pay">
        <i class="fas fa-credit-card"></i> Pay ₦<?= number_format($course['price'], 0) ?> with Paystack
      </button>
    </form>

    <a href="../course.php?id=<?= $course_id ?>" class="back-link">
      ← Back to Course Preview
    </a>
  </div>

  <script>
    // Optional: simple loading state
//    document.getElementById('payButton').addEventListener('click', function() {
//      this.disabled = true;
//      this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
//    });
  </script>

</body>
</html>