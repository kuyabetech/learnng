<?php
require '../config.php';
requireLogin();

$course_id = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
if (!$course_id) exit;

$stmt = $pdo->prepare("
    SELECT certificate_url 
    FROM certificates 
    WHERE user_id = ? AND course_id = ?
");
$stmt->execute([$_SESSION['user_id'], $course_id]);
$cert = $stmt->fetch();

if (!$cert || !file_exists('../' . $cert['certificate_url'])) {
    $_SESSION['msg'] = "Certificate not found.";
    header("Location: enrolled-courses.php");
    exit;
}

// Redirect to PDF
header('Content-Type: application/pdf');
readfile('../' . $cert['certificate_url']);
exit;
?>