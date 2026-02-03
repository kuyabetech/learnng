<?php
// Enable error reporting for debugging (disable in production)
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Set a custom error handler
function handleError($errno, $errstr, $errfile, $errline) {
    error_log("Error [$errno]: $errstr in $errfile on line $errline");
    return true;
}
set_error_handler('handleError');

// Start output buffering
ob_start();

try {
    require '../config.php';
    
    // Check if session exists
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Validate session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception("User not authenticated.");
    }
    
    requireLogin();
    validateCSRF();
    
    // Debug logging
    error_log("Discussion post attempt by user: " . $_SESSION['user_id']);
    
    // Validate and sanitize inputs
    $lesson_id = filter_input(INPUT_POST, 'lesson_id', FILTER_VALIDATE_INT);
    $course_id = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
    $parent_id = filter_input(INPUT_POST, 'parent_id', FILTER_VALIDATE_INT, ['options' => ['default' => null]]);
    $content = trim($_POST['content'] ?? '');
    
    // Log received data (sanitized for logs)
    error_log("Received data - Lesson: $lesson_id, Course: $course_id, Parent: $parent_id");
    
    // Validation
    if (!$lesson_id || !$course_id) {
        throw new Exception("Invalid lesson or course ID. Lesson: $lesson_id, Course: $course_id");
    }
    
    if (empty($content)) {
        throw new Exception("Discussion content cannot be empty.");
    }
    
    // Content length validation
    if (strlen($content) < 3) {
        throw new Exception("Discussion content too short.");
    }
    
    if (strlen($content) > 5000) {
        throw new Exception("Discussion content too long.");
    }
    
    // Check if PDO connection exists
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception("Database connection not available.");
    }
    
    // Rate limiting
    if (function_exists('checkRateLimit')) {
        $rateKey = 'discussion_post_' . $_SESSION['user_id'];
        if (!checkRateLimit($rateKey, 3, 60)) {
            throw new Exception("Rate limit exceeded.");
        }
    }
    
    // Verify user access
    $check = $pdo->prepare("
        SELECT 1 FROM enrollments e
        JOIN lessons l ON l.course_id = e.course_id
        WHERE e.user_id = ? AND e.paid = 1 AND l.id = ? AND l.course_id = ?
    ");
    
    if (!$check) {
        throw new Exception("Failed to prepare access check query.");
    }
    
    $check->execute([$_SESSION['user_id'], $lesson_id, $course_id]);
    
    if (!$check->fetch()) {
        throw new Exception("Access denied. User not enrolled or not paid.");
    }
    
    // Sanitize content
    $allowed_tags = '<p><br><strong><em><u><a><code><pre><ul><ol><li>';
    $sanitized_content = strip_tags($content, $allowed_tags);
    $sanitized_content = preg_replace('/(\r?\n){3,}/', "\n\n", $sanitized_content);
    
    // Insert discussion
    $stmt = $pdo->prepare("
        INSERT INTO lesson_discussions (lesson_id, user_id, parent_id, content, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    
    if (!$stmt) {
        $errorInfo = $pdo->errorInfo();
        throw new Exception("Failed to prepare insert query: " . ($errorInfo[2] ?? 'Unknown error'));
    }
    
    $success = $stmt->execute([
        $lesson_id, 
        $_SESSION['user_id'], 
        $parent_id, 
        $sanitized_content
    ]);
    
    if (!$success) {
        $errorInfo = $stmt->errorInfo();
        throw new Exception("Failed to execute insert: " . ($errorInfo[2] ?? 'Unknown error'));
    }
    
    $new_discussion_id = $pdo->lastInsertId();
    error_log("Discussion posted successfully. ID: $new_discussion_id");
    
    // Invalidate cache if cache system exists
    if (isset($cache) && is_object($cache) && method_exists($cache, 'delete')) {
        try {
            $cache->delete("discussions_lesson_{$lesson_id}");
            $cache->delete("lessons_course_{$course_id}_user_{$_SESSION['user_id']}");
        } catch (Exception $cacheError) {
            error_log("Cache invalidation failed: " . $cacheError->getMessage());
            // Continue even if cache fails
        }
    }
    
    // Set success message
    $_SESSION['msg'] = "Discussion posted successfully.";
    $_SESSION['msg_type'] = "success";
    
    // Clear any previous output
    ob_clean();
    
    // Redirect
    $redirect_url = "lessons.php?course=" . urlencode($course_id) . "&lesson=" . urlencode($lesson_id);
    header("Location: $redirect_url");
    exit;
    
} catch (Exception $e) {
    // Log the full error
    error_log("CRITICAL ERROR in discussion_post.php: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Clear output buffer
    ob_clean();
    
    // Store error in session for display
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['error'] = "An error occurred while posting your discussion.";
        $_SESSION['error_details'] = $e->getMessage(); // Only for debugging
        $_SESSION['error_trace'] = $e->getTraceAsString(); // Only for debugging
        
        // Try to redirect back
        if (isset($course_id) && isset($lesson_id)) {
            $redirect_url = "lessons.php?course=" . urlencode($course_id) . "&lesson=" . urlencode($lesson_id);
            header("Location: $redirect_url");
            exit;
        }
    }
    
    // If we can't redirect, show error page
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Error - LearnNG</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                background: #f5f5f5; 
                margin: 0; 
                padding: 20px;
            }
            .error-container { 
                max-width: 600px; 
                margin: 50px auto; 
                background: white; 
                padding: 30px; 
                border-radius: 8px; 
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                text-align: center;
            }
            h1 { color: #d32f2f; }
            .btn { 
                display: inline-block; 
                padding: 10px 20px; 
                background: #2196F3; 
                color: white; 
                text-decoration: none; 
                border-radius: 4px; 
                margin-top: 20px;
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <h1>Oops! Something went wrong</h1>
            <p>We're sorry, but there was an error posting your discussion.</p>
            
            <!-- Only show detailed error in development -->
            <?php if (defined('ENVIRONMENT') && ENVIRONMENT === 'development'): ?>
                <div style="text-align: left; margin: 20px 0; padding: 15px; background: #ffeaea; border-left: 4px solid #d32f2f;">
                    <strong>Error:</strong> <?php echo htmlspecialchars($e->getMessage()); ?><br>
                    <small>File: <?php echo htmlspecialchars($e->getFile()); ?>:<?php echo $e->getLine(); ?></small>
                </div>
            <?php endif; ?>
            
            <p>Our team has been notified. Please try again later.</p>
            <a href="/" class="btn">Return to Home</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}
?>