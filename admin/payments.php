<?php
require '../config.php';
requireLogin();

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Fetch all payments with user & course info
$payments = $pdo->query("
    SELECT 
        e.id as enrollment_id,
        e.user_id,
        e.course_id,
        e.paid,
        e.payment_ref,
        e.enrolled_at,
        u.username as student,
        c.title as course,
        c.price
    FROM enrollments e
    JOIN users u ON e.user_id = u.id
    JOIN courses c ON e.course_id = c.id
    ORDER BY e.enrolled_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$totalRevenue = 0;
$paidCount = 0;
foreach ($payments as $p) {
    if ($p['paid']) {
        $totalRevenue += $p['price'];
        $paidCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Payment Logs • LearnNG</title>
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

    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Segoe UI', system-ui, sans-serif;
      background-color: #f5f7ff;
      color: var(--dark);
      display: flex;
      min-height: 100vh;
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

    .sidebar {
      width: 260px;
      background: var(--dark);
      color: white;
      padding-top: 70px;
      position: fixed;
      height: 100vh;
      overflow-y: auto;
      transition: transform 0.3s ease;
      z-index: 90;
    }
    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .sidebar.open { transform: translateX(0); }
    }

    .sidebar-header {
      padding: 1.25rem 1.5rem;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .nav-item {
      padding: 0.85rem 1.5rem;
      display: flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #adb5bd;
      transition: background 0.2s;
    }
    .nav-item:hover, .nav-item.active {
      background: rgba(255,255,255,0.1);
    }

    .main {
      flex: 1;
      margin-left: 260px;
      margin-top: 60px;
      padding: 2rem;
    }
    @media (max-width: 992px) {
      .main { margin-left: 0; }
    }

    .page-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }
    .page-title h1 {
      font-size: 1.8rem;
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2rem;
    }
    .stat-card {
      background: white;
      padding: 1.5rem;
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      text-align: center;
    }
    .stat-value {
      font-size: 2rem;
      font-weight: 700;
      color: var(--primary);
      margin: 0.5rem 0;
    }
    .stat-label {
      font-size: 0.9rem;
      color: var(--gray);
    }
    .stat-revenue .stat-value { color: var(--success); }
    .stat-paid .stat-value { color: var(--warning); }

    table {
      width: 100%;
      background: white;
      border-radius: var(--radius);
      overflow: hidden;
      box-shadow: var(--shadow);
    }
    th {
      background: var(--light);
      padding: 1.25rem;
      text-align: left;
      font-weight: 600;
    }
    td {
      padding: 1.25rem;
      border-bottom: 1px solid var(--border);
    }
    tr:last-child td {
      border-bottom: none;
    }

    .status-badge {
      padding: 0.25rem 0.6rem;
      border-radius: 50px;
      font-size: 0.8rem;
      font-weight: 600;
    }
    .badge-paid {
      background: rgba(6, 214, 160, 0.15);
      color: var(--success);
    }
    .badge-pending {
      background: rgba(255, 158, 0, 0.15);
      color: var(--warning);
    }

    .btn {
      padding: 0.5rem 1rem;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 6px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
  </style>
</head>
<body>

  <nav class="navbar">
    <a href="../public/index.php" class="navbar-brand">
      <i class="fas fa-graduation-cap"></i> LearnNG
    </a>
  </nav>

  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">Admin Dashboard</div>
    <a href="dashboard.php" class="nav-item">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="users.php" class="nav-item">
      <i class="fas fa-users"></i> Manage Users
    </a>
    <a href="courses.php" class="nav-item">
      <i class="fas fa-book"></i> Manage Courses
    </a>
    <a href="payments.php" class="nav-item active">
      <i class="fas fa-credit-card"></i> Payments
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </aside>

  <main class="main">
    <div class="page-header">
      <div class="page-title">
        <h1><i class="fas fa-credit-card"></i> Payment Logs</h1>
      </div>
      <span><?= count($payments) ?> enrollments</span>
    </div>

    <!-- Stats Summary -->
    <div class="stats-grid">
      <div class="stat-card stat-revenue">
        <div class="stat-value">₦<?= number_format($totalRevenue, 2) ?></div>
        <div class="stat-label">Total Revenue</div>
      </div>
      <div class="stat-card stat-paid">
        <div class="stat-value"><?= $paidCount ?></div>
        <div class="stat-label">Paid Enrollments</div>
      </div>
      <div class="stat-card">
        <div class="stat-value"><?= count($payments) - $paidCount ?></div>
        <div class="stat-label">Pending Payments</div>
      </div>
    </div>

    <!-- Payments Table -->
    <table>
      <thead>
        <tr>
          <th>Student</th>
          <th>Course</th>
          <th>Amount</th>
          <th>Status</th>
          <th>Payment Ref</th>
          <th>Date</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $payment): ?>
          <tr>
            <td><?= htmlspecialchars($payment['student']) ?></td>
            <td><?= htmlspecialchars($payment['course']) ?></td>
            <td>₦<?= number_format($payment['price'], 2) ?></td>
            <td>
              <span class="status-badge <?= $payment['paid'] ? 'badge-paid' : 'badge-pending' ?>">
                <?= $payment['paid'] ? 'Paid' : 'Pending' ?>
              </span>
            </td>
            <td>
              <?php if ($payment['payment_ref']): ?>
                <code><?= htmlspecialchars(substr($payment['payment_ref'], 0, 12)) ?>...</code>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
            <td><?= date('M j, Y', strtotime($payment['enrolled_at'])) ?></td>
            <td>
              <?php if (!$payment['paid']): ?>
                <button class="btn" style="background:#ff9e00;" onclick="markAsPaid(<?= $payment['enrollment_id'] ?>)">
                  Mark Paid
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </ main>

  <script>
    function markAsPaid(enrollmentId) {
      if (confirm("Mark this enrollment as paid?")) {
        // In a real app, this would call a PHP endpoint
        alert("Payment marked as paid!");
        location.reload();
      }
    }

    // Mobile sidebar toggle
    const menuToggle = document.createElement('button');
    menuToggle.innerHTML = '☰';
    menuToggle.style.cssText = `
      display: none; background: none; border: none; font-size: 1.5rem;
      color: var(--dark); margin-right: 1rem;
    `;
    document.querySelector('.navbar').prepend(menuToggle);

    const sidebar = document.getElementById('sidebar');
    const overlay = document.createElement('div');
    overlay.style.cssText = `
      position: fixed; top: 0; left: 0; right: 0; bottom: 0;
      background: rgba(0,0,0,0.5); z-index: 80; display: none;
    `;
    document.body.appendChild(overlay);

    function toggleSidebar() {
      sidebar.classList.toggle('open');
      overlay.style.display = sidebar.classList.contains('open') ? 'block' : 'none';
    }

    menuToggle.addEventListener('click', toggleSidebar);
    overlay.addEventListener('click', toggleSidebar);

    window.addEventListener('resize', () => {
      if (window.innerWidth > 992) {
        sidebar.classList.remove('open');
        overlay.style.display = 'none';
      }
    });
  </script>
</body>
</html>