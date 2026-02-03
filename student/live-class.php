<?php
require '../config.php';
requireLogin();

$class_id = filter_input(INPUT_GET, 'class', FILTER_VALIDATE_INT);
if (!$class_id) {
    $_SESSION['msg'] = "Class not found.";
    header("Location: dashboard.php");
    exit;
}

// Fetch live class details
$stmt = $pdo->prepare("
    SELECT lc.*, c.title AS course_title, u.username AS instructor
    FROM live_classes lc
    JOIN courses c ON lc.course_id = c.id
    JOIN users u ON lc.instructor_id = u.id
    WHERE lc.id = ?
");
$stmt->execute([$class_id]);
$liveClass = $stmt->fetch();

if (!$liveClass) {
    $_SESSION['msg'] = "Class not found.";
    header("Location: dashboard.php");
    exit;
}

// Check enrollment
$enrolled = $pdo->prepare("SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ?");
$enrolled->execute([$_SESSION['user_id'], $liveClass['course_id']]);
if (!$enrolled->fetch()) {
    $_SESSION['msg'] = "You must be enrolled in this course to join.";
    header("Location: dashboard.php");
    exit;
}

// Determine if class is live
$now = new DateTime();
$start = new DateTime($liveClass['start_time']);
$isLive = $now >= $start;

// Countdown seconds (0 if already live)
$countdownSeconds = $isLive ? 0 : max(0, $start->getTimestamp() - $now->getTimestamp());

// Zoom SDK credentials (use your own from Zoom Marketplace → SDK tab)
$zoomSDKKey    = 'YOUR_ZOOM_SDK_KEY';     // ← Replace
$zoomSDKSecret = 'YOUR_ZOOM_SDK_SECRET';  // ← Replace

// Generate SDK signature (client-side safe)
$signature = '';
if ($liveClass['meeting_id']) {
    $time = time() * 1000;
    $message = $zoomSDKKey . $liveClass['meeting_id'] . $time . 0; // role 0 = participant
    $hash = hash_hmac('sha256', $message, $zoomSDKSecret, true);
    $signature = base64_encode($zoomSDKKey . '.' . $liveClass['meeting_id'] . '.' . $time . '.0.' . $hash);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Join Live Class • <?= htmlspecialchars($liveClass['title'] ?? 'Live Session') ?></title>

  <!-- Zoom Web SDK v3.1.6 -->
  <script src="https://source.zoom.us/3.1.6/lib/vendor/react.min.js"></script>
  <script src="https://source.zoom.us/3.1.6/lib/vendor/react-dom.min.js"></script>
  <script src="https://source.zoom.us/3.1.6/lib/vendor/redux.min.js"></script>
  <script src="https://source.zoom.us/3.1.6/lib/vendor/redux-thunk.min.js"></script>
  <script src="https://source.zoom.us/3.1.6/lib/vendor/lodash.min.js"></script>
  <script src="https://source.zoom.us/zoom-meeting-3.1.6.min.js"></script>

  <style>
    :root {
      --primary: #4361ee;
      --success: #06d6a0;
      --warning: #ff9e00;
      --danger: #ef4444;
      --light: #f8f9fa;
      --dark: #212529;
      --gray: #6c757d;
      --radius: 12px;
      --shadow: 0 6px 20px rgba(0,0,0,0.08);
    }

    body {
      margin: 0;
      font-family: system-ui, sans-serif;
      background: #f8f9ff;
      color: var(--dark);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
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

    .main-container {
      margin-top: 80px;
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
    }

    .card {
      background: white;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 2.5rem;
      max-width: 700px;
      width: 100%;
      text-align: center;
    }

    h1 {
      color: var(--primary);
      margin-bottom: 1.5rem;
    }

    .countdown {
      font-size: 4rem;
      font-weight: bold;
      color: var(--primary);
      margin: 2rem 0;
      letter-spacing: 5px;
    }

    .status-message {
      font-size: 1.3rem;
      margin: 1.5rem 0;
      padding: 1.2rem;
      border-radius: 10px;
    }

    .status-upcoming { background: #fff3cd; color: #856404; }
    .status-live     { background: #d4edda; color: #155724; }

    .btn-join {
      background: var(--success);
      color: white;
      border: none;
      padding: 1.2rem 3rem;
      border-radius: 50px;
      font-size: 1.3rem;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 12px;
      transition: all 0.2s;
      text-decoration: none;
    }

    .btn-join:hover {
      background: #059669;
      transform: translateY(-3px);
      box-shadow: 0 10px 25px rgba(6,214,160,0.3);
    }

    #zmmtg-root { display: none; }

    @media (max-width: 576px) {
      .countdown { font-size: 2.8rem; }
      .btn-join { font-size: 1.1rem; padding: 1rem 2rem; }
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

  <div class="main-container">
    <div class="card">
      <h1><?= htmlspecialchars($liveClass['title'] ?? 'Live Class') ?></h1>

      <div class="class-info" style="margin-bottom: 2rem; color: var(--gray);">
        Course: <?= htmlspecialchars($liveClass['course_title'] ?? 'N/A') ?><br>
        Instructor: <?= htmlspecialchars($liveClass['instructor'] ?? 'N/A') ?><br>
        Scheduled: <?= date('M j, Y • g:i A', strtotime($liveClass['start_time'] ?? '')) ?> WAT
      </div>

      <?php if (!$isLive): ?>
        <div class="status-message status-upcoming">
          <i class="fas fa-clock fa-2x" style="margin-bottom: 1rem;"></i><br>
          Class starts in
        </div>

        <div class="countdown" id="countdown">
          <?= gmdate('H:i:s', $countdownSeconds) ?>
        </div>

        <p style="color: var(--gray); font-size: 1.1rem;">
          You will be able to join automatically when the class begins.
        </p>
      <?php else: ?>
        <div class="status-message status-live">
          <i class="fas fa-video fa-2x" style="margin-bottom: 1rem;"></i><br>
          The live class is now in session!
        </div>

        <a href="<?= htmlspecialchars($liveClass['join_url'] ?? '#') ?>" class="btn-join" target="_blank">
          <i class="fas fa-video"></i> Join Live Class Now
        </a>

        <p style="margin-top: 1.5rem; color: var(--gray);">
          Click above to enter the Zoom meeting.
        </p>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$isLive): ?>
  <script>
    let seconds = <?= $countdownSeconds ?>;

    function updateCountdown() {
      if (seconds <= 0) {
        location.reload(); // Switch to join mode
        return;
      }

      const h = Math.floor(seconds / 3600);
      const m = Math.floor((seconds % 3600) / 60);
      const s = seconds % 60;

      document.getElementById('countdown').textContent = 
        h.toString().padStart(2, '0') + ':' +
        m.toString().padStart(2, '0') + ':' +
        s.toString().padStart(2, '0');

      seconds--;
    }

    updateCountdown();
    setInterval(updateCountdown, 1000);
  </script>
  <?php endif; ?>

</body>
</html>