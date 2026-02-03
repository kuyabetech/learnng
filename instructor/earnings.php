<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

/* ──────────────────────────────
   Period Filters
─────────────────────────────── */
$period = $_GET['period'] ?? 'monthly';
$year   = (int)($_GET['year'] ?? date('Y'));
$month  = (int)($_GET['month'] ?? date('n'));

switch ($period) {
    case 'daily':
        $start_date = date('Y-m-d');
        $end_date   = date('Y-m-d', strtotime('+1 day'));
        $sql_format = '%Y-%m-%d';
        break;
    case 'weekly':
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date   = date('Y-m-d', strtotime('sunday this week +1 day'));
        $sql_format = '%Y-%m-%d';
        break;
    case 'yearly':
        $start_date = "$year-01-01";
        $end_date   = "$year-12-31";
        $sql_format = '%Y';
        break;
    case 'monthly':
    default:
        $start_date = date('Y-m-01', mktime(0,0,0,$month,1,$year));
        $end_date   = date('Y-m-t',   mktime(0,0,0,$month,1,$year));
        $sql_format = '%Y-%m';
        break;
}

/* ──────────────────────────────
   Earnings grouped data
─────────────────────────────── */
$earningsStmt = $pdo->prepare("
    SELECT DATE_FORMAT(e.payment_date, ?) AS period,
           COUNT(e.id) AS enrollments,
           SUM(c.price) AS revenue,
           AVG(c.price) AS avg_payment,
           c.id AS course_id,
           c.title AS course_title,
           COUNT(DISTINCT e.user_id) AS unique_students
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ?
      AND e.paid = 1
      AND e.payment_date BETWEEN ? AND ?
    GROUP BY period, c.id
    ORDER BY period DESC, revenue DESC
");
$earningsStmt->execute([$sql_format, $user['id'], $start_date, $end_date]);
$earnings_data = $earningsStmt->fetchAll(PDO::FETCH_ASSOC);

/* Totals & aggregations */
$total_revenue = $total_enrollments = 0;
$course_revenue = $period_revenue = [];

foreach ($earnings_data as $row) {
    $total_revenue     += $row['revenue'] ?? 0;
    $total_enrollments += $row['enrollments'] ?? 0;

    $cid = $row['course_id'];
    $course_revenue[$cid]['title']       = $course_revenue[$cid]['title']       ?? $row['course_title'];
    $course_revenue[$cid]['revenue']     = ($course_revenue[$cid]['revenue']     ?? 0) + ($row['revenue'] ?? 0);
    $course_revenue[$cid]['enrollments'] = ($course_revenue[$cid]['enrollments'] ?? 0) + ($row['enrollments'] ?? 0);

    $per = $row['period'];
    $period_revenue[$per]['revenue']     = ($period_revenue[$per]['revenue']     ?? 0) + ($row['revenue'] ?? 0);
    $period_revenue[$per]['enrollments'] = ($period_revenue[$per]['enrollments'] ?? 0) + ($row['enrollments'] ?? 0);
}

uasort($course_revenue, fn($a,$b) => $b['revenue'] <=> $a['revenue']);

/* Payment methods */
$methodsStmt = $pdo->prepare("
    SELECT e.payment_method,
           COUNT(*) AS transactions,
           SUM(c.price) AS total_amount
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ?
      AND e.paid = 1
      AND e.payment_date BETWEEN ? AND ?
    GROUP BY e.payment_method
    ORDER BY total_amount DESC
");
$methodsStmt->execute([$user['id'], $start_date, $end_date]);
$payment_methods = $methodsStmt->fetchAll(PDO::FETCH_ASSOC);

/* Recent transactions (last 10) */
$recentStmt = $pdo->prepare("
    SELECT e.id, e.payment_date, e.payment_method, c.title AS course_title,
           u.username, u.email, c.price
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    JOIN users u ON u.id = e.user_id
    WHERE c.instructor_id = ? AND e.paid = 1
    ORDER BY e.payment_date DESC
    LIMIT 10
");
$recentStmt->execute([$user['id']]);
$recent_transactions = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

/* Available years for filter */
$yearsStmt = $pdo->prepare("
    SELECT DISTINCT YEAR(e.payment_date) AS y
    FROM enrollments e JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ? AND e.paid = 1
    ORDER BY y DESC
");
$yearsStmt->execute([$user['id']]);
$available_years = $yearsStmt->fetchAll(PDO::FETCH_COLUMN);

/* Monthly growth (last 12 months) */
$growthStmt = $pdo->prepare("
    SELECT DATE_FORMAT(e.payment_date, '%Y-%m') AS month,
           SUM(c.price) AS revenue
    FROM enrollments e
    JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ? AND e.paid = 1
    GROUP BY month
    ORDER BY month DESC
    LIMIT 12
");
$growthStmt->execute([$user['id']]);
$monthly_growth = $growthStmt->fetchAll(PDO::FETCH_ASSOC);

$growth_percentage = 0;
if (count($monthly_growth) >= 2 && $monthly_growth[1]['revenue'] > 0) {
    $growth_percentage = (($monthly_growth[0]['revenue'] - $monthly_growth[1]['revenue']) / $monthly_growth[1]['revenue']) * 100;
}

/* Payout info (if table exists) */
$payout_info = ['total_paid' => 0, 'last_payout' => null];
if ($pdo->query("SHOW TABLES LIKE 'instructor_payouts'")->rowCount() > 0) {
    $payoutStmt = $pdo->prepare("
        SELECT SUM(amount) AS total_paid,
               MAX(paid_at) AS last_payout
        FROM instructor_payouts
        WHERE instructor_id = ? AND status = 'completed'
    ");
    $payoutStmt->execute([$user['id']]);
    $payout_info = $payoutStmt->fetch(PDO::FETCH_ASSOC) ?: $payout_info;
}

$available_for_payout = $total_revenue - ($payout_info['total_paid'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Earnings • LearnNG</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --success: #06d6a0;
            --warning: #ff9e00;
            --light: #f8f9fa;
            --dark: #1f2937;
            --gray: #6b7280;
            --border: #e5e7eb;
            --radius: 12px;
            --shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family: system-ui, sans-serif;
            background: #f9fafb;
            color: var(--dark);
            line-height: 1.5;
            min-height: 100vh;
        }

        /* ── Navbar ── */
        .navbar {
            position: fixed;
            top: 0; left: 0; right: 0;
            height: 64px;
            background: white;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            padding: 0 1rem;
            z-index: 1000;
        }

        .navbar-brand {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--primary);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* ── Sidebar ── */
        .sidebar {
            position: fixed;
            top: 64px; bottom: 0; left: -280px;
            width: 280px;
            background: var(--dark);
            color: white;
            transition: left 0.3s ease;
            z-index: 999;
            overflow-y: auto;
        }

        .sidebar.open { left: 0; }

        .sidebar-header {
            padding: 1.25rem 1.5rem;
            font-weight: 700;
            border-bottom: 1px solid rgba(255,255,255,0.12);
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.5rem;
            color: #d1d5db;
            text-decoration: none;
        }

        .nav-item:hover, .nav-item.active {
            background: rgba(255,255,255,0.08);
            color: white;
        }

        /* ── Main ── */
        .main {
            margin-top: 64px;
            padding: 1.25rem;
        }

        .menu-toggle {
            background: none;
            border: none;
            font-size: 1.6rem;
            color: var(--dark);
            cursor: pointer;
            margin-right: 1rem;
        }

        /* ── Stats ── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.25rem;
            margin: 1.5rem 0 2rem;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius);
            padding: 1.5rem;
            box-shadow: var(--shadow);
            text-align: center;
            position: relative;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            inset: 0 0 auto 0;
            height: 4px;
            border-radius: var(--radius) var(--radius) 0 0;
        }

        .stat-card.revenue::before    { background: var(--success); }
        .stat-card.enrollments::before { background: var(--primary); }
        .stat-card.payout::before      { background: var(--warning); }
        .stat-card.growth::before      { background: var(--danger); }

        .stat-value {
            font-size: clamp(1.6rem, 5vw, 2.2rem);
            font-weight: 800;
            margin: 0.6rem 0 0.3rem;
        }

        .stat-label {
            font-size: 0.92rem;
            color: var(--gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .growth-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 600;
        }

        .growth-badge.positive { background: #dcfce7; color: #166534; }
        .growth-badge.negative { background: #fee2e2; color: #991b1b; }

        /* ── Filters ── */
        .filter-bar {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 1.25rem;
            margin-bottom: 2rem;
            display: flex;
            flex-wrap: wrap;
            gap: 1.1rem;
            align-items: flex-end;
        }

        .filter-group {
            flex: 1 1 180px;
            min-width: 160px;
        }

        .filter-group label {
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 0.45rem;
            display: block;
        }

        select {
            width: 100%;
            padding: 0.7rem 1rem;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.97rem;
            background: white;
        }

        /* ── Chart ── */
        .chart-container {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
            margin-bottom: 2rem;
            position: relative;
        }

        .chart-container canvas {
            max-height: 360px;
        }

        /* ── Cards & Lists ── */
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 1.5rem;
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .card-header h3 {
            margin: 0;
            font-size: 1.25rem;
        }

        .list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid var(--border);
        }

        .list-item:last-child { border-bottom: none; }

        .item-info {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .item-title {
            font-weight: 600;
        }

        .item-meta {
            font-size: 0.88rem;
            color: var(--gray);
        }

        .item-value {
            font-weight: 700;
            color: var(--success);
            white-space: nowrap;
        }

        /* ── Recent table (scrollable on mobile) ── */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            min-width: 600px;
            border-collapse: collapse;
        }

        th, td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            background: #f3f4f6;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
            color: #4b5563;
        }

        /* ── Buttons ── */
        .btn {
            padding: 0.7rem 1.4rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover { background: var(--primary-dark); }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover { background: #059c7d; }

        /* ── Responsive ── */
        @media (max-width: 992px) {
            .sidebar { left: -280px; }
            .sidebar.open { left: 0; }
            .main { padding: 1rem 0.9rem; }
        }

        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); }
            .filter-bar { flex-direction: column; gap: 1rem; }
            .filter-group { min-width: 100%; }
            .btn { width: 100%; justify-content: center; }
            .chart-container canvas { max-height: 320px; }
            .card-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 480px) {
            .stat-value { font-size: 1.7rem; }
            .navbar-brand { font-size: 1.2rem; }
            .main { padding: 0.9rem 0.7rem; }
        }
    </style>
</head>
<body>

<nav class="navbar">
    <button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>
    <a href="../index.php" class="navbar-brand">
        <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
</nav>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Instructor Dashboard</div>
    <a href="dashboard.php" class="nav-item"><i class="fas fa-home"></i> Dashboard</a>
    <a href="create-course.php" class="nav-item"><i class="fas fa-plus-circle"></i> Create Course</a>
    <a href="manage-lessons.php?course=all" class="nav-item"><i class="fas fa-book"></i> Manage Lessons</a>
    <a href="quizzes.php?course=all" class="nav-item"><i class="fas fa-question-circle"></i> Manage Quizzes</a>
    <a href="enrollments.php" class="nav-item"><i class="fas fa-users"></i> Enrollments</a>
    <a href="earnings.php" class="nav-item active"><i class="fas fa-chart-line"></i> Earnings</a>
    <div style="margin-top:2.5rem;padding:0 1.5rem;">
        <a href="../logout.php" class="nav-item" style="color:#f87171;">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</aside>

<main class="main">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1.5rem;">
        <div>
            <h1 style="margin:0; font-size:clamp(1.6rem,5vw,2rem);">Earnings Dashboard</h1>
            <p style="color:var(--gray); margin:0.4rem 0 0;">Track revenue & growth</p>
        </div>
        <?php if ($available_for_payout > 0): ?>
            <a href="request-payout.php" class="btn btn-success">
                <i class="fas fa-money-bill-wave"></i> Request Payout (₦<?= number_format($available_for_payout, 0) ?>)
            </a>
        <?php endif; ?>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card revenue">
            <div class="stat-value">₦<?= number_format($total_revenue, 0) ?></div>
            <div class="stat-label">
                <span>Total Revenue</span>
                <span><?= date('M Y', strtotime($start_date)) ?></span>
            </div>
        </div>
        <div class="stat-card enrollments">
            <div class="stat-value"><?= number_format($total_enrollments) ?></div>
            <div class="stat-label">
                <span>Paid Enrollments</span>
                <span>₦<?= number_format($total_revenue / max(1, $total_enrollments), 0) ?>/ea</span>
            </div>
        </div>
        <div class="stat-card payout">
            <div class="stat-value">₦<?= number_format($available_for_payout, 0) ?></div>
            <div class="stat-label">
                <span>Available for Payout</span>
                <?php if ($payout_info['last_payout']): ?>
                    <span>Last: <?= date('M j', strtotime($payout_info['last_payout'])) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="stat-card growth">
            <div class="stat-value"><?= round($growth_percentage, 1) ?>%</div>
            <div class="stat-label">
                <span>MoM Growth</span>
                <span class="growth-badge <?= $growth_percentage >= 0 ? 'positive' : 'negative' ?>">
                    <i class="fas fa-arrow-<?= $growth_percentage >= 0 ? 'up' : 'down' ?>"></i>
                    <?= abs(round($growth_percentage, 1)) ?>%
                </span>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" class="filter-bar">
        <div class="filter-group">
            <label for="period">Period</label>
            <select name="period" id="period">
                <option value="daily"   <?= $period==='daily'   ?'selected':'' ?>>Daily</option>
                <option value="weekly"  <?= $period==='weekly'  ?'selected':'' ?>>Weekly</option>
                <option value="monthly" <?= $period==='monthly' ?'selected':'' ?>>Monthly</option>
                <option value="yearly"  <?= $period==='yearly'  ?'selected':'' ?>>Yearly</option>
            </select>
        </div>

        <?php if (in_array($period, ['monthly','yearly'])): ?>
        <div class="filter-group">
            <label for="year">Year</label>
            <select name="year" id="year">
                <?php foreach ($available_years as $y): ?>
                <option value="<?= $y ?>" <?= $year==$y?'selected':'' ?>><?= $y ?></option>
                <?php endforeach; ?>
                <?php if (!in_array(date('Y'), $available_years)): ?>
                <option value="<?= date('Y') ?>" <?= $year==date('Y')?'selected':'' ?>><?= date('Y') ?></option>
                <?php endif; ?>
            </select>
        </div>
        <?php endif; ?>

        <?php if ($period === 'monthly'): ?>
        <div class="filter-group">
            <label for="month">Month</label>
            <select name="month" id="month">
                <?php for ($m=1; $m<=12; $m++): ?>
                <option value="<?= $m ?>" <?= $month==$m?'selected':'' ?>>
                    <?= date('F', mktime(0,0,0,$m,1)) ?>
                </option>
                <?php endfor; ?>
            </select>
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary">
            <i class="fas fa-filter"></i> Filter
        </button>
    </form>

    <!-- Chart -->
    <div class="chart-container">
        <h3 style="margin:0 0 1.2rem;">Revenue Trend</h3>
        <div style="position:relative; height:320px; width:100%;">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>

    <!-- Cards Grid -->
    <div class="card-grid">
        <!-- Top Courses -->
        <div class="card">
            <div class="card-header">
                <h3>Top Courses</h3>
                <span><?= count($course_revenue) ?> course<?= count($course_revenue) != 1 ? 's' : '' ?></span>
            </div>
            <?php if ($course_revenue): ?>
            <div>
                <?php $i = 0; foreach ($course_revenue as $cid => $c): if (++$i > 6) break; ?>
                <div class="list-item">
                    <div class="item-info">
                        <div class="item-title"><?= htmlspecialchars($c['title']) ?></div>
                        <div class="item-meta"><?= number_format($c['enrollments']) ?> enrollment<?= $c['enrollments'] != 1 ? 's' : '' ?></div>
                    </div>
                    <div class="item-value">₦<?= number_format($c['revenue'], 0) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p style="text-align:center; color:var(--gray); padding:2rem 0;">No earnings yet</p>
            <?php endif; ?>
        </div>

        <!-- Payment Methods -->
        <div class="card">
            <div class="card-header">
                <h3>Payment Methods</h3>
                <span><?= count($payment_methods) ?> method<?= count($payment_methods) != 1 ? 's' : '' ?></span>
            </div>
            <?php if ($payment_methods): ?>
            <div>
                <?php foreach ($payment_methods as $m): ?>
                <div class="list-item">
                    <div class="item-info">
                        <div class="item-title"><?= htmlspecialchars(ucfirst($m['payment_method'] ?: 'Other')) ?></div>
                        <div class="item-meta"><?= number_format($m['transactions']) ?> transaction<?= $m['transactions'] != 1 ? 's' : '' ?></div>
                    </div>
                    <div class="item-value">₦<?= number_format($m['total_amount'], 0) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p style="text-align:center; color:var(--gray); padding:2rem 0;">No payments recorded</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Transactions -->
<div class="card">
    <div class="card-header">
        <h3>Recent Transactions</h3>
        <a href="enrollments.php" class="btn btn-primary">View All</a>
    </div>
    <?php if ($recent_transactions): ?>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Course</th>
                    <th>Amount</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recent_transactions as $t): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($t['username'] ?? '—') ?></strong><br>
                        <small style="color:var(--gray);">
                            <?= htmlspecialchars($t['email'] ?? '—') ?>
                        </small>
                    </td>
                    <td><?= htmlspecialchars($t['course_title'] ?? 'Untitled') ?></td>
                    <td>
                        <strong>₦<?= number_format($t['price'] ?? 0, 0) ?></strong>
                    </td>
                    <td>
                        <?php
                        $ts = !empty($t['payment_date']) ? strtotime($t['payment_date']) : false;
                        ?>
                        <?= $ts ? date('M j, Y', $ts) : '<span style="color:#9ca3af;">—</span>' ?><br>
                        <small><?= $ts ? date('g:i A', $ts) : '—' ?></small>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p style="text-align:center; color:var(--gray); padding:2rem 0;">No recent transactions</p>
    <?php endif; ?>
</div>
</main>

<script>
// Sidebar toggle
document.getElementById('menuToggle')?.addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
});

// Chart
const ctx = document.getElementById('revenueChart');
if (ctx) {
    const data = <?= json_encode($monthly_growth) ?>;
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: data.map(d => d.month).reverse(),
            datasets: [{
                label: 'Revenue (₦)',
                data: data.map(d => d.revenue).reverse(),
                borderColor: 'rgb(67,97,238)',
                backgroundColor: 'rgba(67,97,238,0.12)',
                borderWidth: 2.5,
                tension: 0.35,
                fill: true,
                pointRadius: 3,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => '₦' + ctx.parsed.y.toLocaleString()
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: v => '₦' + v.toLocaleString()
                    },
                    grid: { color: 'rgba(0,0,0,0.04)' }
                },
                x: { grid: { display: false } }
            }
        }
    });
}
</script>
</body>
</html>