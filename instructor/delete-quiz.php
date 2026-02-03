<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    exit;
}

$quiz_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$quiz_id) {
    $_SESSION['msg'] = "Invalid quiz.";
    header("Location: dashboard.php");
    exit;
}

// Verify ownership
$stmt = $pdo->prepare("
    SELECT c.instructor_id 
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

try {
    // Deleting quiz will cascade to questions & options
    $stmt = $pdo->prepare("DELETE FROM quizzes WHERE id = ?");
    $stmt->execute([$quiz_id]);
    $_SESSION['msg'] = "Quiz deleted successfully.";
} catch (PDOException $e) {
    $_SESSION['msg'] = "Error deleting quiz.";
}

header("Location: quizzes.php?course=" . $_GET['course'] ?? $quiz['course_id']);
exit;