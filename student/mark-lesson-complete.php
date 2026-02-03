<?php
require '../config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Validate session
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

header('Content-Type: application/json');

// Validate lesson ID
$lesson_id = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
if (!$lesson_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid lesson ID']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

try {
    // Verify access: lesson → course → enrollment (paid)
    $stmt = $pdo->prepare("
        SELECT 1 
        FROM lessons l
        JOIN courses c ON l.course_id = c.id
        JOIN enrollments e ON c.id = e.course_id
        WHERE l.id = ? AND e.user_id = ? AND e.paid = 1
    ");
    $stmt->execute([$lesson_id, $user_id]);
    
    if (!$stmt->fetchColumn()) {
        echo json_encode(['success' => false, 'message' => 'Access denied']);
        exit;
    }

    // Save completion
    $stmt = $pdo->prepare("
        INSERT INTO progress (user_id, lesson_id, completed, completed_at)
        VALUES (?, ?, 1, NOW())
        ON DUPLICATE KEY UPDATE completed = 1, completed_at = NOW()
    ");
    $stmt->execute([$user_id, $lesson_id]);
    
    echo json_encode(['success' => true, 'message' => 'Lesson marked as complete']);

} catch (PDOException $e) {
    error_log("Auto-complete error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Failed to save progress']);
}
?>