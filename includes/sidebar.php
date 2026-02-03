<?php
// Ensure $user and $pdo are available
if (!isset($user) || !isset($pdo)) {
    die("Sidebar requires \$user and \$pdo");
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-header">
    <div class="avatar"><?= strtoupper(substr($user['username'], 0, 2)) ?></div>
    <div>
      <div class="sidebar-username"><?= htmlspecialchars($user['username']) ?></div>
      <div class="sidebar-role"><?= ucfirst($user['role']) ?></div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <a href="dashboard.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
      <i class="fas fa-home"></i> Dashboard
    </a>
    <a href="enrolled-courses.php" class="nav-item <?= basename($_SERVER['PHP_SELF']) === 'enrolled-courses.php' ? 'active' : '' ?>">
      <i class="fas fa-book"></i> My Courses
    </a>
    <a href="#" class="nav-item">
      <i class="fas fa-trophy"></i> Achievements
    </a>
    <a href="#" class="nav-item">
      <i class="fas fa-cog"></i> Settings
    </a>
    <a href="../logout.php" class="nav-item">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </nav>
</aside>
