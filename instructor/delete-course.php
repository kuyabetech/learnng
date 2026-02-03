<?php
require '../config.php';
requireLogin();

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'instructor') {
    header("Location: ../login.php");
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = "Invalid request method.";
    header("Location: dashboard.php");
    exit;
}

// CSRF protection
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    $_SESSION['error'] = "Security token invalid.";
    header("Location: dashboard.php");
    exit;
}

// Get course ID
$course_id = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;
if (!$course_id) {
    $_SESSION['error'] = "Course not specified.";
    header("Location: dashboard.php");
    exit;
}

// Verify the instructor owns the course
$checkStmt = $pdo->prepare("SELECT id, title, thumbnail FROM courses WHERE id = ? AND instructor_id = ?");
$checkStmt->execute([$course_id, $user['id']]);
$course = $checkStmt->fetch(PDO::FETCH_ASSOC);

if (!$course) {
    $_SESSION['error'] = "Course not found or you don't have permission to delete it.";
    header("Location: dashboard.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Delete thumbnail file if it exists
    if (!empty($course['thumbnail']) && file_exists('../' . $course['thumbnail'])) {
        @unlink('../' . $course['thumbnail']);
    }

    // Helper function to delete safely
    function safeDelete(PDO $pdo, string $sql, array $params = []) {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }

    // Delete related data in proper order
    $tablesToDelete = [
        // table => column check (if needed)
        'quiz_attempts' => 'course_id',
        'quizzes' => 'course_id',
        'quiz_questions' => ['quiz_id', 'quizzes'], // join with quizzes
        'lesson_discussions' => ['lesson_id', 'lessons'],
        'lesson_files' => ['lesson_id', 'lessons'],
        'lessons' => 'course_id',
        'modules' => 'course_id',
        'enrollments' => 'course_id'
    ];

    foreach ($tablesToDelete as $table => $info) {
        $tableCheck = $pdo->query("SHOW TABLES LIKE '$table'");
        if ($tableCheck->rowCount() === 0) continue;

        if (is_array($info)) {
            [$col, $joinTable] = $info;
            $colCheck = $pdo->query("SHOW COLUMNS FROM $table LIKE '$col'");
            if ($colCheck->rowCount() === 0) continue;

            safeDelete($pdo, "DELETE t FROM $table t JOIN $joinTable j ON t.$col = j.id WHERE j.course_id = ?", [$course_id]);
        } else {
            $colCheck = $pdo->query("SHOW COLUMNS FROM $table LIKE '$info'");
            if ($colCheck->rowCount() === 0) continue;

            safeDelete($pdo, "DELETE FROM $table WHERE $info = ?", [$course_id]);
        }
    }

    // Delete the course itself
    $deleteStmt = $pdo->prepare("DELETE FROM courses WHERE id = ?");
    $deleteStmt->execute([$course_id]);

    if ($deleteStmt->rowCount() > 0) {
        $pdo->commit();

        // Optional cache invalidation
        if (isset($cache) && is_object($cache) && method_exists($cache, 'delete')) {
            $cache->delete("course_{$course_id}");
            $cache->delete("courses_instructor_{$user['id']}");
            $cache->delete("all_courses");
        }

        $_SESSION['success'] = "Course '{$course['title']}' has been permanently deleted.";

        // Optional logging
        if (function_exists('logActivity')) {
            logActivity($user['id'], 'deleted_course', [
                'course_id' => $course_id,
                'course_title' => $course['title']
            ]);
        }

        header("Location: dashboard.php");
        exit;
    } else {
        $pdo->rollBack();
        $_SESSION['error'] = "Failed to delete course. Please try again.";
        header("Location: edit-course.php?id={$course_id}");
        exit;
    }

} catch (PDOException $e) {
    $pdo->rollBack();
    error_log("Course deletion failed: " . $e->getMessage());
    $_SESSION['error'] = "Error deleting course. Please check if all related data exists.";
    header("Location: edit-course.php?id={$course_id}");
    exit;
}
?>