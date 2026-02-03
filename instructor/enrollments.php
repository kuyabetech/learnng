<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

$course_filter = (int)($_GET['course'] ?? 0);
$status_filter = $_GET['status'] ?? 'all';
$search_query  = trim($_GET['search'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));
$per_page      = 20;
$offset        = ($page - 1) * $per_page;

$coursesStmt = $pdo->prepare("SELECT id, title FROM courses WHERE instructor_id = ? ORDER BY title");
$coursesStmt->execute([$user['id']]);
$instructor_courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

$baseQuery = "
    FROM enrollments e
    JOIN users u ON u.id = e.user_id
    JOIN courses c ON c.id = e.course_id
    LEFT JOIN quizzes q ON q.course_id = e.course_id
    LEFT JOIN quiz_attempts qa ON qa.quiz_id = q.id AND qa.user_id = e.user_id
    WHERE c.instructor_id = ?
";
$params = [$user['id']];

if ($course_filter > 0) { $baseQuery .= " AND e.course_id = ?"; $params[] = $course_filter; }
if ($status_filter === 'paid')    { $baseQuery .= " AND e.paid = 1"; }
elseif ($status_filter === 'unpaid') { $baseQuery .= " AND e.paid = 0"; }
elseif (in_array($status_filter, ['active','cancelled'])) { $baseQuery .= " AND e.status = ?"; $params[] = $status_filter; }

if ($search_query !== '') {
    $baseQuery .= " AND (u.username LIKE ? OR u.email LIKE ? OR c.title LIKE ?)";
    $search = "%$search_query%";
    array_push($params, $search, $search, $search);
}

$countStmt = $pdo->prepare("SELECT COUNT(DISTINCT e.id) $baseQuery");
$countStmt->execute($params);
$total_enrollments = (int)$countStmt->fetchColumn();
$total_pages = max(1, ceil($total_enrollments / $per_page));

$dataStmt = $pdo->prepare("
    SELECT e.id, e.user_id, e.course_id, e.enrolled_at, e.paid, e.payment_method, e.transaction_id, e.payment_date,
           e.status AS enrollment_status, u.username, u.email, c.title AS course_title, c.price AS course_price,
           COUNT(DISTINCT qa.id) AS quizzes_taken, ROUND(AVG(qa.score),2) AS avg_quiz_score,
           MAX(qa.completed_at) AS last_quiz_date
    $baseQuery GROUP BY e.id ORDER BY e.enrolled_at DESC LIMIT ? OFFSET ?
");
$dataStmt->execute(array_merge($params, [$per_page, $offset]));
$enrollments = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

$statsStmt = $pdo->prepare("
    SELECT COUNT(*) total_enrollments,
           SUM(e.paid = 1) paid_enrollments,
           SUM(CASE WHEN e.paid=1 THEN c.price ELSE 0 END) total_revenue,
           ROUND(AVG(CASE WHEN e.paid=1 THEN c.price END),2) avg_payment
    FROM enrollments e JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ?
");
$statsStmt->execute([$user['id']]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enrollments-'.date('Y-m-d').'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student','Email','Course','Enrolled','Status','Price','Paid','Method','Quizzes','Avg Score']);
    foreach ($enrollments as $e) {
        fputcsv($out, [
            $e['username'], $e['email'], $e['course_title'],
            $e['enrolled_at'] ? date('Y-m-d',strtotime($e['enrolled_at'])) : '-',
            $e['paid'] ? 'Paid' : 'Unpaid',
            '₦'.number_format($e['course_price'],2),
            $e['paid'] ? 'Yes' : 'No',
            $e['payment_method'] ?: '-',
            $e['quizzes_taken'] ?? 0,
            $e['avg_quiz_score'] ? $e['avg_quiz_score'].'%' : '-'
        ]);
    }
    fclose($out); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enrollments • LearnNG</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
:root {
    --primary:#4361ee; --primary-dark:#3a56d4;
    --success:#06d6a0; --warning:#ff9e00; --danger:#ef476f;
    --bg:#f9fafb; --card:#ffffff; --text:#111827; --text-light:#6b7280;
    --border:#e5e7eb; --radius:12px; --shadow:0 4px 12px rgba(0,0,0,0.06);
}

* { margin:0; padding:0; box-sizing:border-box; }
body {
    font-family:system-ui,sans-serif;
    background:var(--bg);
    color:var(--text);
    line-height:1.5;
    min-height:100vh;
}

.navbar {
    position:fixed; top:0; left:0; right:0;
    height:60px; background:white; border-bottom:1px solid var(--border);
    display:flex; align-items:center; padding:0 1rem; z-index:1000;
}

.navbar-brand { font-size:1.3rem; font-weight:700; color:var(--primary); text-decoration:none; display:flex; align-items:center; gap:0.5rem; }

.sidebar {
    position:fixed; top:60px; bottom:0; left:-280px;
    width:280px; background:#111827; color:white;
    transition: left 0.3s ease; z-index:999; overflow-y:auto;
}

.sidebar.open { left:0; }

.sidebar a { color:#d1d5db; text-decoration:none; }
.nav-item {
    display:flex; align-items:center; gap:0.8rem;
    padding:1rem 1.5rem; transition:0.2s;
}
.nav-item:hover, .nav-item.active { background:rgba(255,255,255,0.1); color:white; }

.main {
    margin-top:60px; padding:1.25rem;
    transition: margin-left 0.3s;
}

.menu-toggle {
    font-size:1.5rem; background:none; border:none; color:var(--text);
    cursor:pointer; margin-right:1rem;
}

/* Stats */
.stats-grid {
    display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
    gap:1rem; margin:1.5rem 0;
}
.stat-card {
    background:white; border-radius:var(--radius); padding:1.25rem;
    box-shadow:var(--shadow); text-align:center;
}
.stat-value { font-size:1.8rem; font-weight:700; color:var(--primary); }
.stat-label  { font-size:0.9rem; color:var(--text-light); margin-top:0.3rem; }

/* Filter */
.filter-bar {
    background:white; border-radius:var(--radius); box-shadow:var(--shadow);
    padding:1.25rem; margin-bottom:1.5rem;
    display:flex; flex-direction:column; gap:1rem;
}
.filter-group label { font-weight:600; font-size:0.9rem; margin-bottom:0.4rem; display:block; }
.filter-group input, .filter-group select {
    width:100%; padding:0.7rem; border:1px solid var(--border);
    border-radius:8px; font-size:0.95rem;
}
.btn {
    padding:0.7rem 1.3rem; border:none; border-radius:8px;
    font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:0.5rem;
}
.btn-primary  { background:var(--primary); color:white; }
.btn-primary:hover { background:var(--primary-dark); }
.btn-success  { background:var(--success); color:white; }
.btn-outline  { background:transparent; border:1px solid var(--border); }

/* Table → Cards */
.table-container { margin-bottom:2rem; }
.table { width:100%; border-collapse:collapse; background:white; border-radius:var(--radius); overflow:hidden; box-shadow:var(--shadow); }

@media (min-width: 801px) {
    .table thead { background:#f3f4f6; }
    .table th, .table td { padding:1rem; text-align:left; border-bottom:1px solid var(--border); }
    .table th { font-weight:600; text-transform:uppercase; font-size:0.85rem; color:#4b5563; }
}

@media (max-width: 800px) {
    .sidebar { width:280px; }
    .main { padding:1rem 0.8rem; }
    .stats-grid { grid-template-columns:1fr; }
    .filter-bar { padding:1rem; }
    .btn { width:100%; justify-content:center; }

    .table thead { display:none; }
    .table tbody, .table tr, .table td { display:block; }
    .table tr { margin-bottom:1.2rem; border-radius:var(--radius); overflow:hidden; box-shadow:var(--shadow); background:white; }
    .table td {
        padding:0.9rem 1.2rem; border:none; border-bottom:1px solid var(--border);
        position:relative; padding-left:50%;
        text-align:right;
    }
    .table td::before {
        content:attr(data-label);
        position:absolute; left:1.2rem; width:45%; text-align:left;
        font-weight:600; color:#4b5563;
    }
    .table td:last-child { border-bottom:none; }
    .table td[data-label="Student"] {
        background:#f8fafc; text-align:left; padding-left:1.2rem; font-weight:600;
    }
    .table td[data-label="Student"]::before { display:none; }
}

/* Pagination */
.pagination {
    display:flex; flex-wrap:wrap; justify-content:center; gap:0.5rem; margin:2rem 0;
}
.page-link {
    padding:0.6rem 1rem; border:1px solid var(--border); border-radius:8px;
    text-decoration:none; color:#374151; min-width:44px; text-align:center;
}
.page-link.active { background:var(--primary); color:white; border-color:var(--primary); }

/* Empty */
.empty-state { text-align:center; padding:4rem 1rem; color:var(--text-light); }
.empty-state i { font-size:3.5rem; margin-bottom:1rem; opacity:0.6; }

@media (max-width: 500px) {
    .stat-value { font-size:1.6rem; }
    .navbar-brand { font-size:1.2rem; }
}
</style>
</head>
<body>

<nav class="navbar">
    <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
    <a href="../index.php" class="navbar-brand"><i class="fas fa-graduation-cap"></i> LearnNG</a>
</nav>

<aside class="sidebar" id="sidebar">
    <div style="padding:1.5rem; font-weight:700; border-bottom:1px solid #374151;">Instructor</div>
    <a href="dashboard.php" class="nav-item"><i class="fas fa-home"></i> Dashboard</a>
    <a href="enrollments.php" class="nav-item active"><i class="fas fa-users"></i> Enrollments</a>
    <!-- other links -->
    <a href="../logout.php" class="nav-item" style="margin-top:2rem; color:#f87171;"><i class="fas fa-sign-out-alt"></i> Logout</a>
</aside>

<main class="main">

    <h1 style="margin-bottom:0.5rem;">Enrollments</h1>
    <p style="color:var(--text-light); margin-bottom:1.5rem;">Manage your course students</p>

    <a href="?export=csv<?= $course_filter?'&course='.$course_filter:''?><?= $status_filter!=='all'?'&status='.$status_filter:''?><?= $search_query?'&search='.urlencode($search_query):'' ?>"
       class="btn btn-success" style="margin-bottom:1.5rem;">
        <i class="fas fa-download"></i> Export CSV
    </a>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?= number_format($stats['total_enrollments']) ?></div><div class="stat-label">Total</div></div>
        <div class="stat-card"><div class="stat-value"><?= number_format($stats['paid_enrollments']) ?></div><div class="stat-label">Paid</div></div>
        <div class="stat-card"><div class="stat-value">₦<?= number_format($stats['total_revenue']) ?></div><div class="stat-label">Revenue</div></div>
    </div>

    <form class="filter-bar" method="GET">
        <div class="filter-group">
            <label for="course">Course</label>
            <select name="course" id="course">
                <option value="0">All Courses</option>
                <?php foreach($instructor_courses as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $course_filter==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="status">Status</label>
            <select name="status" id="status">
                <option value="all">All</option>
                <option value="paid"    <?= $status_filter=='paid'?'selected':'' ?>>Paid</option>
                <option value="unpaid"  <?= $status_filter=='unpaid'?'selected':'' ?>>Unpaid</option>
                <option value="active"  <?= $status_filter=='active'?'selected':'' ?>>Active</option>
                <option value="cancelled"<?= $status_filter=='cancelled'?'selected':'' ?>>Cancelled</option>
            </select>
        </div>

        <div class="filter-group">
            <label for="search">Search</label>
            <input type="text" name="search" id="search" value="<?= htmlspecialchars($search_query) ?>" placeholder="Name / email">
        </div>

        <div style="display:flex; gap:0.8rem; flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
            <a href="enrollments.php" class="btn btn-outline"><i class="fas fa-undo"></i> Clear</a>
        </div>
    </form>

    <?php if ($enrollments): ?>
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Student</th><th>Course</th><th>Enrolled</th><th>Status</th><th>Price</th><th>Progress</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($enrollments as $e):
                $paid = $e['paid'];
                $name = $e['username'];
            ?>
                <tr>
                    <td data-label="Student">
                        <strong><?= htmlspecialchars($name) ?></strong><br>
                        <small style="color:var(--text-light);"><?= htmlspecialchars($e['email']) ?></small>
                    </td>
                    <td data-label="Course"><?= htmlspecialchars($e['course_title']) ?></td>
                    <td data-label="Enrolled">
                        <?= $e['enrolled_at'] ? date('M j, Y', strtotime($e['enrolled_at'])) : '—' ?>
                    </td>
                    <td data-label="Status">
                        <span style="padding:0.35em 0.8em; border-radius:999px; font-size:0.85rem; background:<?= $paid?'#dcfce7':'#fef3c7' ?>; color:<?= $paid?'#166534':'#92400e' ?>;">
                            <?= $paid ? 'Paid' : 'Unpaid' ?>
                        </span>
                    </td>
                    <td data-label="Price">₦<?= number_format($e['course_price'],0) ?></td>
                    <td data-label="Progress">
                        <?= $e['quizzes_taken'] ?? 0 ?> quizzes<br>
                        <?= $e['avg_quiz_score'] ? $e['avg_quiz_score'].'%' : '—' ?>
                    </td>
                    <td data-label="Actions">
                        <a href="student-progress.php?user=<?= $e['user_id'] ?>&course=<?= $e['course_id'] ?>" class="btn btn-primary" style="font-size:0.9rem; padding:0.5rem 1rem;">
                            View
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?>
        <a href="?page=<?= $page-1 ?><?= $course_filter?'&course='.$course_filter:'' ?><?= $status_filter!=='all'?'&status='.$status_filter:'' ?><?= $search_query?'&search='.urlencode($search_query):'' ?>" class="page-link">← Prev</a>
        <?php endif; ?>
        <?php for($i = max(1,$page-2); $i <= min($total_pages,$page+2); $i++): ?>
        <a href="?page=<?= $i ?><?= $course_filter?'&course='.$course_filter:'' ?><?= $status_filter!=='all'?'&status='.$status_filter:'' ?><?= $search_query?'&search='.urlencode($search_query):'' ?>"
           class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($page < $total_pages): ?>
        <a href="?page=<?= $page+1 ?><?= $course_filter?'&course='.$course_filter:'' ?><?= $status_filter!=='all'?'&status='.$status_filter:'' ?><?= $search_query?'&search='.urlencode($search_query):'' ?>" class="page-link">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="empty-state">
        <i class="fas fa-users-slash"></i>
        <h3>No enrollments found</h3>
        <p>Try changing filters or create a new course.</p>
    </div>
    <?php endif; ?>

</main>

<script>
document.getElementById('menuToggle').addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
});
</script>
</body>
</html>