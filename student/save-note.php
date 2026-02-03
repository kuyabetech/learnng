<?php
require '../config.php';
requireLogin();
validateCSRF();

header('Content-Type: application/json');

$lesson_id = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
$course_id = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
$note = trim($_POST['note'] ?? '');

if (!$lesson_id || !$course_id) {
    echo json_encode(['success' => false, 'error' => 'Invalid data']);
    exit;
}

// Verify user has access to this lesson
$check = $pdo->prepare("
    SELECT 1 FROM enrollments e
    JOIN lessons l ON l.course_id = e.course_id
    WHERE e.user_id = ? AND e.paid = 1 AND l.id = ?
");
$check->execute([$_SESSION['user_id'], $lesson_id]);

if (!$check->fetch()) {
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO lesson_notes (user_id, lesson_id, note_text, updated_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE note_text = VALUES(note_text), updated_at = NOW()
    ");
    $stmt->execute([$_SESSION['user_id'], $lesson_id, $note]);
    
    // Invalidate cache
    $cache->delete("lessons_course_{$course_id}_user_{$_SESSION['user_id']}");
    
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    error_log("Note save error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Database error']);
}
?>