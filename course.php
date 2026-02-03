<?php
require 'config.php';

$course_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$course_id) {
    http_response_code(400);
    exit("<h2>Invalid course ID</h2>");
}

// Fetch course + instructor
$stmt = $pdo->prepare("
    SELECT c.*, u.username AS instructor_name 
    FROM courses c
    JOIN users u ON c.instructor_id = u.id
    WHERE c.id = ?
");
$stmt->execute([$course_id]);
$course = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    http_response_code(404);
    exit("<h2>Course not found</h2>");
}

// Category mapping
$categories = [
    'tech'      => 'Technology & IT',
    'business'  => 'Business & Finance',
    'jamb'      => 'JAMB/WAEC Prep',
    'design'    => 'Design & Creativity',
    'language'  => 'Languages',
    'personal'  => 'Personal Development'
];
$category_label = $categories[$course['category']] ?? 'General';

// Enrollment status
$is_enrolled = false;
$is_paid     = false;
if (isLoggedIn()) {
    $check = $pdo->prepare("SELECT paid FROM enrollments WHERE user_id = ? AND course_id = ?");
    $check->execute([$_SESSION['user_id'], $course_id]);
    $enrollment = $check->fetch();
    if ($enrollment) {
        $is_enrolled = true;
        $is_paid     = (bool)$enrollment['paid'];
    }
}

// Current user info for navbar
$current_user = currentUser($pdo);
$user_role    = $current_user['role'] ?? null;
$user_name    = $current_user['username'] ?? 'Guest';
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($course['title']) ?> • LearnNG</title>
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
      font-family: 'Segoe UI', system-ui, sans-serif;
      background: #f5f7ff;
      color: var(--dark);
      line-height: 1.6;
      padding-top: 70px;
    }

    /* ──────────────── Navbar ──────────────── */
    .navbar {
      position: fixed;
      top: 0; left: 0; right: 0;
      height: 70px;
      background: white;
      box-shadow: 0 2px 10px rgba(0,0,0,0.08);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 1.5rem;
      z-index: 1000;
      transition: box-shadow 0.3s;
    }

    .navbar.scrolled {
      box-shadow: 0 4px 20px rgba(0,0,0,0.12);
    }

    .navbar-brand {
      font-size: 1.5rem;
      font-weight: 800;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .nav-links {
      display: flex;
      align-items: center;
      gap: 2.5rem;
    }

    .nav-links a {
      color: var(--dark);
      text-decoration: none;
      font-weight: 500;
      transition: color 0.2s;
    }

    .nav-links a:hover,
    .nav-links a.active {
      color: var(--primary);
    }

    .auth-section {
      display: flex;
      align-items: center;
      gap: 1.2rem;
    }

    .user-btn {
      background: var(--primary);
      color: white;
      border: none;
      padding: 0.6rem 1.2rem;
      border-radius: 50px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: background 0.2s;
    }

    .user-btn:hover {
      background: var(--primary-dark);
    }

    .dropdown-menu {
      position: absolute;
      top: 100%;
      right: 0;
      background: white;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      min-width: 180px;
      margin-top: 10px;
      padding: 0.5rem 0;
      display: none;
    }

    .dropdown-menu.show {
      display: block;
    }

    .dropdown-item {
      display: block;
      padding: 0.7rem 1.2rem;
      color: var(--dark);
      text-decoration: none;
      transition: background 0.2s;
    }

    .dropdown-item:hover {
      background: var(--light);
      color: var(--primary);
    }

    .dropdown-divider {
      height: 1px;
      background: var(--border);
      margin: 0.3rem 0;
    }

    .hamburger {
      display: none;
      font-size: 1.6rem;
      cursor: pointer;
      color: var(--dark);
    }

    @media (max-width: 992px) {
      .nav-links {
        display: none;
        flex-direction: column;
        position: absolute;
        top: 70px;
        left: 0;
        right: 0;
        background: white;
        padding: 1.5rem;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
      }

      .nav-links.active {
        display: flex;
      }

      .hamburger {
        display: block;
      }
    }

    /* ──────────────── Page Content ──────────────── */
    .container {
      max-width: 1000px;
      margin: 0 auto;
      padding: 2rem;
      display: grid;
      grid-template-columns: 2fr 1fr;
      gap: 2rem;
    }

    @media (max-width: 900px) {
      .container {
        grid-template-columns: 1fr;
      }
    }

    .main-content h1 {
      font-size: 2rem;
      margin-bottom: 1rem;
      color: var(--dark);
    }

    .course-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 1.2rem;
      margin: 1rem 0 1.5rem;
      color: var(--gray);
      font-size: 0.95rem;
    }

    .meta-item {
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .category-badge {
      background: var(--light);
      color: var(--primary);
      padding: 0.2rem 0.6rem;
      border-radius: 50px;
      font-weight: 600;
      font-size: 0.85rem;
    }

    .course-thumb {
      width: 100%;
      height: 220px;
      border-radius: var(--radius);
      overflow: hidden;
      margin-bottom: 2rem;
      background: linear-gradient(135deg, #4361ee, #3a0ca3);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 4rem;
    }

    .course-thumb img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .section {
      margin-bottom: 2.5rem;
    }

    .section h2 {
      font-size: 1.4rem;
      margin-bottom: 1.2rem;
      color: var(--dark);
      padding-bottom: 0.5rem;
      border-bottom: 1px solid var(--border);
    }

    .instructor-card {
      background: white;
      padding: 1.4rem;
      border-radius: var(--radius);
      box-shadow: 0 4px 10px rgba(0,0,0,0.05);
    }

    .instructor-name {
      font-weight: 700;
      margin-bottom: 0.4rem;
    }

    .enroll-panel {
      background: white;
      padding: 2rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      position: sticky;
      top: 80px;
    }

    .price-tag {
      text-align: center;
      margin-bottom: 1.5rem;
    }

    .price {
      font-size: 2rem;
      font-weight: 800;
      color: var(--primary);
    }

    .price-free {
      color: var(--success);
    }

    .price-note {
      color: var(--gray);
      font-size: 0.9rem;
      margin-top: 0.5rem;
    }

    .btn {
      display: block;
      width: 100%;
      padding: 0.9rem;
      text-align: center;
      border-radius: 50px;
      font-weight: 700;
      font-size: 1.05rem;
      cursor: pointer;
      text-decoration: none;
      margin-bottom: 1rem;
      transition: all 0.25s;
    }

    .btn-enroll    { background: var(--primary); color: white; box-shadow: 0 4px 12px rgba(67,97,238,0.3); }
    .btn-enroll:hover    { background: var(--primary-dark); transform: translateY(-2px); }
    .btn-continue  { background: var(--success); color: white; box-shadow: 0 4px 12px rgba(6,214,160,0.3); }
    .btn-continue:hover  { background: #05c18f; transform: translateY(-2px); }
    .btn-login     { background: var(--warning); color: var(--dark); box-shadow: 0 4px 12px rgba(255,158,0,0.3); }
    .btn-login:hover     { background: #e68f00; transform: translateY(-2px); }

    .lesson-list {
      list-style: none;
    }

    .lesson-item {
      display: flex;
      gap: 12px;
      padding: 0.8rem 0;
      border-bottom: 1px solid var(--border);
    }

    .lesson-item:last-child {
      border-bottom: none;
    }

    .lesson-icon {
      width: 32px;
      height: 32px;
      background: var(--light);
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--primary);
      flex-shrink: 0;
    }

    .lesson-info h3 {
      font-size: 1rem;
      font-weight: 600;
      margin-bottom: 0.2rem;
    }

    .lesson-type {
      font-size: 0.8rem;
      color: var(--gray);
    }

    @media (max-width: 600px) {
      .container { padding: 1.5rem; }
      .course-thumb { height: 180px; }
    }
  </style>
</head>
<body>

  <!-- ──────────────── Navbar ──────────────── -->
  <nav class="navbar" id="navbar">
    <a href="index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>

    <div class="nav-links" id="navLinks">
      <a href="index.php">Home</a>
      <a href="courses.php">Courses</a>
      <?php if (isLoggedIn()): ?>
        <a href="../student/dashboard.php">My Learning</a>
        <?php if ($user_role === 'instructor'): ?>
          <a href="../instructor/dashboard.php">Teach</a>
        <?php elseif ($user_role === 'admin'): ?>
          <a href="../admin/dashboard.php">Admin</a>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="auth-section">
      <?php if (isLoggedIn()): ?>
        <div class="user-dropdown">
          <button class="user-btn" id="userBtn">
            <i class="fas fa-user-circle"></i>
            <?= htmlspecialchars($user_name) ?>
          </button>
          <div class="dropdown-menu" id="dropdownMenu">
            <a href="../student/profile.php" class="dropdown-item">Profile</a>
            <a href="../student/dashboard.php" class="dropdown-item">Dashboard</a>
            <div class="dropdown-divider"></div>
            <a href="../logout.php" class="dropdown-item">Logout</a>
          </div>
        </div>
      <?php else: ?>
        <a href="login.php" class="auth-btn">Log In</a>
        <a href="register.php" class="auth-btn" style="background:var(--success);">Sign Up</a>
      <?php endif; ?>
    </div>

    <div class="hamburger" id="hamburger">
      <i class="fas fa-bars"></i>
    </div>
  </nav>

  <!-- ──────────────── Page Content ──────────────── -->
  <div class="container">
    <div class="main-content">
      <!-- Thumbnail -->
      <div class="course-thumb">
        <?php if (!empty($course['thumbnail'])): ?>
          <img src="../<?= htmlspecialchars($course['thumbnail']) ?>" alt="<?= htmlspecialchars($course['title']) ?>">
        <?php else: ?>
          <i class="fas fa-graduation-cap"></i>
        <?php endif; ?>
      </div>

      <!-- Title -->
      <h1><?= htmlspecialchars($course['title']) ?></h1>

      <!-- Meta -->
      <div class="course-meta">
        <div class="meta-item">
          <i class="fas fa-folder"></i>
          <span class="category-badge"><?= htmlspecialchars($category_label) ?></span>
        </div>
        <div class="meta-item">
          <i class="fas fa-user"></i>
          <span><?= htmlspecialchars($course['instructor_name']) ?></span>
        </div>
        <div class="meta-item">
          <i class="fas fa-calendar-alt"></i>
          <span><?= date('M Y', strtotime($course['created_at'])) ?></span>
        </div>
      </div>

      <!-- Description -->
      <div class="section">
        <h2>About This Course</h2>
        <p><?= nl2br(htmlspecialchars($course['description'])) ?></p>
      </div>

      <!-- Instructor -->
      <div class="section">
        <h2>Instructor</h2>
        <div class="instructor-card">
          <div class="instructor-name"><?= htmlspecialchars($course['instructor_name']) ?></div>
          <p>Certified educator with real-world industry experience.</p>
        </div>
      </div>

      <!-- Lessons Preview -->
      <div class="section">
        <h2>Course Content</h2>
        <?php
        $lessons = $pdo->prepare("
            SELECT title, content_type 
            FROM lessons 
            WHERE course_id = ? 
            ORDER BY order_num 
            LIMIT 5
        ");
        $lessons->execute([$course_id]);
        $lessonList = $lessons->fetchAll();
        ?>
        <?php if ($lessonList): ?>
          <ul class="lesson-list">
            <?php foreach ($lessonList as $lesson): ?>
              <li class="lesson-item">
                <div class="lesson-icon">
                  <?php
                  switch ($lesson['content_type']) {
                    case 'video': echo '<i class="fas fa-video"></i>'; break;
                    case 'pdf':   echo '<i class="fas fa-file-pdf"></i>'; break;
                    default:      echo '<i class="fas fa-font"></i>'; break;
                  }
                  ?>
                </div>
                <div class="lesson-info">
                  <h3><?= htmlspecialchars($lesson['title']) ?></h3>
                  <div class="lesson-type"><?= ucfirst($lesson['content_type']) ?> lesson</div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if (count($lessonList) === 5): ?>
            <p style="color:var(--gray); margin-top:1rem; font-size:0.9rem;">
              + More lessons available after enrollment
            </p>
          <?php endif; ?>
        <?php else: ?>
          <p>No lessons have been added yet.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Enrollment Sidebar -->
    <div class="enroll-panel">
      <div class="price-tag">
        <div style="font-size:0.9rem; color:var(--gray);">COURSE PRICE</div>
        <div class="price <?= $course['price'] == 0 ? 'price-free' : '' ?>">
          <?= $course['price'] > 0 ? '₦' . number_format($course['price'], 2) : 'FREE' ?>
        </div>
        <div class="price-note">
          <?= $course['price'] > 0 ? 'One-time payment • Lifetime access' : 'Enroll now at no cost' ?>
        </div>
      </div>

      <!-- Action Button -->
      <?php if ($is_enrolled): ?>
        <?php if ($is_paid): ?>
          <a href="../student/lessons.php?course=<?= $course_id ?>" class="btn btn-continue">
            <i class="fas fa-play-circle"></i> Continue Learning
          </a>
        <?php else: ?>
          <a href="../student/checkout.php?course_id=<?= $course_id ?>" class="btn btn-login">
            <i class="fas fa-lock"></i> Complete Payment
          </a>
        <?php endif; ?>
      <?php else: ?>
        <?php if (isLoggedIn()): ?>
          <form method="post" action="../enroll.php">
            <input type="hidden" name="course_id" value="<?= $course_id ?>">
            <button type="submit" class="btn btn-enroll">
              <i class="fas fa-user-plus"></i> Enroll Now
            </button>
          </form>
        <?php else: ?>
          <a href="login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-login">
            <i class="fas fa-sign-in-alt"></i> Log In to Enroll
          </a>
        <?php endif; ?>
      <?php endif; ?>

      <div style="text-align:center; margin-top:1.5rem; color:var(--gray); font-size:0.85rem;">
        <i class="fas fa-lock"></i> Secure payments powered by Paystack
      </div>
    </div>
  </div>

  <!-- JavaScript for navbar interactivity -->
  <script>
    // Hamburger menu
    const hamburger = document.getElementById('hamburger');
    const navLinks = document.getElementById('navLinks');
    hamburger?.addEventListener('click', () => {
      navLinks.classList.toggle('active');
    });

    // User dropdown
    const userBtn = document.getElementById('userBtn');
    const dropdownMenu = document.getElementById('dropdownMenu');
    if (userBtn && dropdownMenu) {
      userBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        dropdownMenu.classList.toggle('show');
      });

      document.addEventListener('click', (e) => {
        if (!userBtn.contains(e.target)) {
          dropdownMenu.classList.remove('show');
        }
      });
    }

    // Navbar shadow on scroll
    window.addEventListener('scroll', () => {
      const navbar = document.getElementById('navbar');
      navbar.classList.toggle('scrolled', window.scrollY > 50);
    });
  </script>

</body>
</html>