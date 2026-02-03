<?php
require '../config.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate CSRF for non-beacon requests
    if (!isset($_SERVER['HTTP_X_CSRF_TOKEN']) || $_SERVER['HTTP_X_CSRF_TOKEN'] !== $_SESSION['csrf_token']) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        exit;
    }
    
    $lesson_id = filter_var($data['lesson_id'] ?? 0, FILTER_VALIDATE_INT);
    $time_spent = filter_var($data['time_spent'] ?? 0, FILTER_VALIDATE_INT);
    
    if ($lesson_id && $time_spent > 0) {
        try {
            $stmt = $pdo->prepare("
                UPDATE lesson_access 
                SET total_seconds = total_seconds + ?, last_accessed = NOW()
                WHERE user_id = ? AND lesson_id = ?
            ");
            $stmt->execute([$time_spent, $_SESSION['user_id'], $lesson_id]);
            
            echo json_encode(['success' => true, 'time_added' => $time_spent]);
        } catch (Exception $e) {
            error_log("Time tracking error: " . $e->getMessage());
            echo json_encode(['error' => 'Database error']);
        }
    } else {
        echo json_encode(['error' => 'Invalid data']);
    }
}
?>