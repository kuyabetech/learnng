<?php
require '../config.php';
requireLogin();

// Verify instructor role
$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$lesson_id = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
$module_id = filter_input(INPUT_POST, 'module_id', FILTER_VALIDATE_INT);
$course_id = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);

if (!$lesson_id || !$course_id) {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
    exit;
}

// Verify instructor owns this course
$courseStmt = $pdo->prepare("SELECT id FROM courses WHERE id = ? AND instructor_id = ?");
$courseStmt->execute([$course_id, $user['id']]);
$course = $courseStmt->fetch();

if (!$course) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Verify lesson belongs to this course
$lessonStmt = $pdo->prepare("SELECT id FROM lessons WHERE id = ? AND course_id = ?");
$lessonStmt->execute([$lesson_id, $course_id]);
$lesson = $lessonStmt->fetch();

if (!$lesson) {
    echo json_encode(['success' => false, 'error' => 'Lesson not found']);
    exit;
}

// If module_id is 0 or null, unassign the lesson
if ($module_id === 0 || $module_id === null) {
    $updateStmt = $pdo->prepare("UPDATE lessons SET module_id = NULL WHERE id = ?");
    $updateStmt->execute([$lesson_id]);
    echo json_encode(['success' => true, 'message' => 'Lesson unassigned']);
    exit;
}

// Verify module belongs to this course
$moduleStmt = $pdo->prepare("SELECT id FROM modules WHERE id = ? AND course_id = ?");
$moduleStmt->execute([$module_id, $course_id]);
$module = $moduleStmt->fetch();

if (!$module) {
    echo json_encode(['success' => false, 'error' => 'Module not found']);
    exit;
}

// Assign lesson to module
try {
    $updateStmt = $pdo->prepare("UPDATE lessons SET module_id = ? WHERE id = ?");
    $updateStmt->execute([$module_id, $lesson_id]);
    echo json_encode(['success' => true, 'message' => 'Lesson assigned to module']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>