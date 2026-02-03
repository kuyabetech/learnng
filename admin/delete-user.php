<?php
require '../config.php';
requireLogin();

if ($_SESSION['role'] !== 'admin') {
    http_response_code(403);
    exit('Access denied');
}

$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$user_id || $user_id == $_SESSION['user_id']) {
    $_SESSION['msg'] = "Invalid user ID.";
    header("Location: users.php");
    exit;
}

try {
    // Delete user (CASCADE will handle enrollments, progress, etc.)
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    
    $_SESSION['msg'] = "User deleted successfully.";
} catch (PDOException $e) {
    $_SESSION['msg'] = "Error deleting user.";
}

header("Location: users.php");
exit;
?>