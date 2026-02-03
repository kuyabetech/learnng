<?php
// index.php - LearnNG Landing Page (adapted to your real DB structure)
require_once 'config.php';  // should contain $pdo = new PDO(...)

session_start();
$isLoggedIn = !empty($_SESSION['user_id']);

// ─── Get real stats ───
try {
    $totalCourses     = $pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn() ?: 0;
    $totalStudents    = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn() ?: 0;
    $totalInstructors = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'instructor'")->fetchColumn() ?: 0;
} catch (Exception $e) {
    $totalCourses = $totalStudents = $totalInstructors = 0;
}

// ─── Search handling ───
$search = trim($_GET['search'] ?? '');
$sql = "
    SELECT 
        c.id, c.title, c.description, c.category, c.thumbnail,
        u.username AS instructor_name
    FROM courses c
    LEFT JOIN users u ON c.instructor_id = u.id
    WHERE 1=1
";

$params = [];
if ($search !== '') {
    $sql .= " AND (c.title LIKE ? OR c.description LIKE ?)";
    $params = ["%$search%", "%$search%"];
}

$sql .= " ORDER BY c.id DESC LIMIT 12";   // latest first, reasonable limit

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $courses = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>LearnNG – Online Courses for Nigerians</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css"
        integrity="sha512-Kc323vGBEqzTmouAECnVceyQqyqdsSiqLQISBL29aUW4U/M7pSPA/gEUZQqv1cwx4OnYxTxve5UMg5GT6L4JJg=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />

  <style>
    :root {
      --primary: #4361ee;
      --primary-dark: #364fc7;
      --text: #0f172a;
      --text-light: #64748b;
      --bg: #ffffff;
      --bg-soft: #f8fafc;
      --border: #e2e8f0;
      --radius: 12px;
      --shadow: 0 6px 20px rgba(0,0,0,0.08);
    }

    * { margin:0; padding:0; box-sizing:border-box; }
    body {
      font-family: system-ui, sans-serif;
      line-height: 1.6;
      color: var(--text);
      background: var(--bg);
    }

    header {
      position: fixed;
      inset: 0 0 auto 0;
      height: 76px;
      background: white;
      border-bottom: 1px solid var(--border);
      z-index: 1000;
      box-shadow: var(--shadow);
    }

    .nav-container {
      max-width: 1400px;
      margin: 0 auto;
      padding: 0 24px;
      height: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .logo {
      font-size: 1.8rem;
      font-weight: 800;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 10px;
    }

    nav ul {
      display: flex;
      gap: 40px;
      list-style: none;
    }

    nav a, nav-item{
      color: var(--text-light);
      font-weight: 600;
      text-decoration: none!important;
    }

    nav a:hover, nav a.active { color: var(--primary); }

    .auth-group {
      display: flex;
      gap: 16px;
      align-items: center;
    }

    .btn {
      padding: 10px 24px;
      border-radius: 10px;
      font-weight: 600;
      text-decoration: none;
      transition: all .2s;
    }

    .btn-primary { background: var(--primary); color: white; }
    .btn-primary:hover { background: var(--primary-dark); }

    .btn-outline { border: 1px solid var(--primary); color: var(--primary); }
    .btn-outline:hover { background: rgba(67,97,238,0.07); }

    .menu-toggle { display:none; font-size:1.9rem; background:none; border:none; color:var(--text); cursor:pointer; }

    .mobile-menu {
      position: fixed;
      top: 76px; right: 0; bottom: 0;
      width: 300px;
      background: white;
      transform: translateX(100%);
      transition: transform .4s ease;
      z-index: 999;
      padding: 40px 24px;
      display: flex;
      flex-direction: column;
      gap: 28px;
      box-shadow: -8px 0 30px rgba(0,0,0,0.18);
    }
.nav-item{
  
}
    .mobile-menu.open { transform: translateX(0); }

    .overlay {
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.55);
      opacity: 0;
      pointer-events: none;
      transition: opacity .4s;
      z-index: 998;
    }

    .overlay.open { opacity: 1; pointer-events: all; }

    main { padding-top: 100px; }

    .hero {
      padding: 100px 24px 120px;
      text-align: center;
      background: linear-gradient(135deg, #f0f4ff 0%, #e0e7ff 100%);
    }

    .hero h1 { font-size: clamp(2.6rem, 7.5vw, 4.2rem); font-weight: 800; line-height: 1.12; margin-bottom: 1.4rem; }

    .hero p { font-size: 1.3rem; color: var(--text-light); max-width: 720px; margin: 0 auto 2.8rem; }

    .hero .actions { display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; }

    .stats { padding: 80px 24px; background: white; text-align: center; }

    .stats-grid {
      max-width: 1200px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 48px;
    }

    .stat-icon { font-size: 3rem; color: var(--primary); margin-bottom: 1rem; }
    .stat-number { font-size: 3rem; font-weight: 800; }
    .stat-label { color: var(--text-light); font-size: 1.15rem; }

    .search-section { padding: 60px 24px; background: var(--bg-soft); text-align: center; }

    .search-box { max-width: 720px; margin: 0 auto 32px; }

    .search-form { display: flex; gap: 12px; flex-wrap: wrap; justify-content: center; }

    .search-input {
      flex: 1;
      min-width: 300px;
      padding: 16px 20px;
      font-size: 1.1rem;
      border: 2px solid var(--border);
      border-radius: 12px;
    }

    .search-btn {
      background: var(--primary);
      color: white;
      border: none;
      padding: 16px 36px;
      border-radius: 12px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
    }

    .categories {
      display: flex;
      flex-wrap: wrap;
      gap: 14px;
      justify-content: center;
      max-width: 1000px;
      margin: 20px auto 0;
    }

    .category-pill {
      background: white;
      border: 1px solid var(--border);
      padding: 10px 22px;
      border-radius: 50px;
      font-weight: 600;
      color: var(--text-light);
      transition: all .2s;
    }

    .category-pill:hover {
      border-color: var(--primary);
      color: var(--primary);
      background: rgba(67,97,238,0.05);
    }

    .section-title { text-align: center; font-size: 2.6rem; margin-bottom: 1rem; }
    .section-subtitle { text-align: center; color: var(--text-light); font-size: 1.2rem; max-width: 680px; margin: 0 auto 3rem; }

    .course-grid {
      max-width: 1400px;
      margin: 0 auto;
      padding: 0 24px 100px;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
      gap: 32px;
    }

    .course-card {
      background: white;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: var(--shadow);
      transition: transform .25s, box-shadow .25s;
    }

    .course-card:hover {
      transform: translateY(-10px);
      box-shadow: 0 16px 40px rgba(0,0,0,0.12);
    }

    .course-thumb {
      height: 180px;
      background: linear-gradient(135deg, var(--primary), #60a5fa);
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 5rem;
      background-size: cover;
      background-position: center;
    }

    .course-body { padding: 24px; }

    .course-badge {
      display: inline-block;
      padding: 6px 14px;
      border-radius: 50px;
      font-size: 0.9rem;
      font-weight: 700;
      margin-bottom: 12px;
      background: #e0f2fe;
      color: #0369a1;
    }

    .course-title { font-size: 1.35rem; margin-bottom: 12px; line-height: 1.35; font-weight: 700; }

    .course-instructor { color: var(--text-light); font-size: 0.98rem; margin-bottom: 8px; }

    .course-desc {
      color: #475569;
      font-size: 0.97rem;
      line-height: 1.5;
      display: -webkit-box;
      -webkit-line-clamp: 3;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
.view-course-btn {
  display: block;
  width: 100%;
  margin-top: 20px;
  padding: 12px;
  background: transparent;
  border: 2px solid var(--primary);
  color: var(--primary);
  text-align: center;
  text-decoration: none;
  border-radius: 8px;
  font-weight: 600;
  font-size: 1rem;
  transition: all 0.25s;
}

.view-course-btn:hover {
  background: var(--primary);
  color: white;
  transform: translateY(-2px);
}
    .big-cta {
      padding: 120px 24px;
      background: linear-gradient(135deg, var(--primary), #60a5fa);
      color: white;
      text-align: center;
    }

    .big-cta h2 { font-size: 3rem; margin-bottom: 1.5rem; }

    footer {
      background: #0f172a;
      color: #cbd5e1;
      padding: 80px 24px 40px;
      text-align: center;
    }

    .footer-links a { color: #94a3b8; margin: 0 14px; text-decoration: none; }
    .footer-links a:hover { color: white; }

    @media (max-width: 992px) {
      nav ul,
      .auth-group > *:not(.menu-toggle) { display: none; }
      .menu-toggle { display: block; }
      .search-form { flex-direction: column; }
  <section class="big-cta">
    }
  </style>
</head>
<body>

<header>
  <div class="nav-container">
    <a href="./" class="logo">
      <i class="fa-solid fa-graduation-cap"></i> LearnNG
    </a>

    <nav>
      <ul>
        <li><a href="course.php" class="active nav-item">Courses</a></li>
        <li><a href="#"class="nav-item">Teach</a></li>
        <li><a href="#"class="nav-item">Pricing</a></li>
        <li><a href="#"class="nav-item">About</a></li>
      </ul>
    </nav>

    <div class="auth-group">
      <?php if ($isLoggedIn): ?>
        <a href="/student/dashboard.php" class="btn btn-primary">Dashboard</a>
      <?php else: ?>
        <a href="/login.php" class="btn btn-outline">Log in</a>
        <a href="/signup.php" class="btn btn-primary">Sign up</a>
      <?php endif; ?>
      <button class="menu-toggle" id="menuToggle"><i class="fa-solid fa-bars"></i></button>
    </div>
  </div>
</header>

<div class="overlay" id="overlay"></div>
<div class="mobile-menu" id="mobileMenu">
  <a href="#courses">Courses</a>
  <a href="#">Teach on LearnNG</a>
  <a href="#">Pricing</a>
  <a href="#">About</a>
  <hr style="border-color:var(--border);margin:20px 0;">
  <?php if ($isLoggedIn): ?>
    <a href="/student/dashboard.php" class="btn btn-primary" style="display:block;text-align:center;">Dashboard</a>
  <?php else: ?>
    <a href="/login.php" class="btn btn-outline" style="display:block;text-align:center;">Log in</a>
    <a href="/signup.php" class="btn btn-primary" style="display:block;text-align:center;">Sign up free</a>
  <?php endif; ?>
</div>

<main>

  <section class="hero">
    <h1>Learn In-Demand Skills<br>from Nigerian Experts</h1>
    <p>Practical online courses built for students, professionals and career builders in Nigeria.</p>
    <div class="actions">
      <a href="#courses" class="btn btn-primary">Explore Courses</a>
      <a href="#" class="btn btn-outline">How It Works</a>
    </div>
  </section>

  <section class="stats">
    <div class="stats-grid">
      <div><div class="stat-icon"><i class="fa-solid fa-users"></i></div><div class="stat-number"><?= number_format($totalStudents) ?></div><div class="stat-label">Students</div></div>
      <div><div class="stat-icon"><i class="fa-solid fa-chalkboard-user"></i></div><div class="stat-number"><?= number_format($totalInstructors) ?></div><div class="stat-label">Instructors</div></div>
      <div><div class="stat-icon"><i class="fa-solid fa-book-open"></i></div><div class="stat-number"><?= number_format($totalCourses) ?></div><div class="stat-label">Courses</div></div>
    </div>
  </section>

  <section class="search-section">
    <form class="search-box" method="get">
      <div class="search-form">
        <input type="text" name="search" class="search-input" placeholder="Search courses..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="search-btn"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
      </div>
    </form>

    <div class="categories">
      <div class="category-pill">All</div>
      <div class="category-pill">Tech</div>
      <div class="category-pill">Language</div>
      <div class="category-pill">Business</div>
      <div class="category-pill">Design</div>
    </div>
  </section>

<section class="courses-section" id="courses">
    <h2 class="section-title">Available Courses</h2>
    <p class="section-subtitle">
      <?= $search ? "Results for “" . htmlspecialchars($search) . "”" : "Start learning today — high-demand skills for Nigerians" ?>
    </p>

    <?php if (empty($courses)): ?>
      <p style="text-align:center; color:var(--text-light); font-size:1.2rem; padding:80px 20px;">
        <i class="fa-solid fa-book-open fa-3x" style="opacity:0.3; margin-bottom:24px; display:block;"></i><br>
        No courses found matching your search.<br>
        Try different keywords or <a href="index.php">clear search</a>.
      </p>
    <?php else: ?>
      <div class="course-grid">
        <?php foreach ($courses as $c): ?>
        <div class="course-card">
          <div class="course-thumb" style="<?= !empty($c['thumbnail']) ? 'background-image:url(' . htmlspecialchars($c['thumbnail']) . ');' : '' ?>">
            <?php if (empty($c['thumbnail'])): ?>
              <i class="fa-solid fa-graduation-cap"></i>
            <?php endif; ?>
          </div>
          <div class="course-body">
            <span class="course-badge"><?= htmlspecialchars(ucfirst($c['category'] ?? 'General')) ?></span>
            
            <h3 class="course-title"><?= htmlspecialchars($c['title']) ?></h3>
            
            <div class="course-instructor">
              <i class="fa-solid fa-user-tie" style="margin-right:6px; font-size:0.9rem;"></i>
              <?= htmlspecialchars($c['instructor_name'] ?? 'Instructor') ?>
            </div>

            <div class="course-desc">
              <?= htmlspecialchars(substr($c['description'] ?? 'No description available.', 0, 110)) ?>
              <?= strlen($c['description'] ?? '') > 110 ? '...' : '' ?>
            </div>

            <!-- NEW: View button -->
            <a href="course.php?id=<?= (int)$c['id'] ?>" class="view-course-btn">
              <i class="fa-solid fa-eye" style="margin-right:8px;"></i> View Course
            </a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
   <section class="big-cta">
    <h2>Ready to Start Learning?</h2>
    <p>Join thousands of Nigerians building better careers</p>
    <a href="register.php" class="btn btn-primary" style="font-size:1.3rem; padding:18px 48px; margin-top:2rem;">
      Create Free Account →
    </a>
  </section>

  <footer>
    <p>© <?= date('Y') ?> LearnNG – Quality education for Nigerians</p>
    <div class="footer-links" style="margin:28px 0;">
      <a href="course.php">Courses</a> •
      <a href="#">Teach</a> •
      <a href="#">Pricing</a> •
      <a href="#">Blog</a> •
      <a href="#">Help</a> •
      <a href="#">Privacy</a> •
      <a href="#">Terms</a>
    </div>
    <div>Developed By KVERIFY DIGITAL SOLUTIONS</div>
  </footer>

</main>

<script>
const menuToggle = document.getElementById('menuToggle');
const mobileMenu  = document.getElementById('mobileMenu');
const overlay     = document.getElementById('overlay');

menuToggle.addEventListener('click', () => {
  mobileMenu.classList.toggle('open');
  overlay.classList.toggle('open');
  document.body.style.overflow = mobileMenu.classList.contains('open') ? 'hidden' : '';
});

overlay.addEventListener('click', () => {
  mobileMenu.classList.remove('open');
  overlay.classList.remove('open');
  document.body.style.overflow = '';
});
</script>
<!-- PWA Support -->
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#4361ee">

<!-- iOS support -->
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="LearnNG">
<link rel="apple-touch-icon" href="/assets/icons/icon-192x192.png">

<script>
  // Register service worker
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/service-worker.js')
        .then(registration => {
          console.log('Service Worker registered with scope:', registration.scope);
        })
        .catch(error => {
          console.log('Service Worker registration failed:', error);
        });
    });
  }

  // Prompt to install (optional – shows after some interaction)
  let deferredPrompt;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    // You can show your own "Add to Home Screen" button here
  });
</script>
</body>
</html>