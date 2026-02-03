<?php
require 'config.php';
requireLogin();

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$course_id = filter_input(INPUT_POST, 'course_id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

// Validate input
if (!$course_id) {
    $_SESSION['msg'] = "Invalid course selection.";
    header("Location: public/index.php");
    exit;
}

try {
    // Start transaction for data consistency
    $pdo->beginTransaction();

    // 1. Verify course exists
    $stmt = $pdo->prepare("SELECT id, title, price FROM courses WHERE id = ?");
    $stmt->execute([$course_id]);
    $course = $stmt->fetch();

    if (!$course) {
        $_SESSION['msg'] = "Course not found.";
        header("Location: public/index.php");
        exit;
    }

    // 2. Check if user is already enrolled (any status)
    $check = $pdo->prepare("SELECT paid FROM enrollments WHERE user_id = ? AND course_id = ?");
    $check->execute([$user_id, $course_id]);
    $existing = $check->fetch();

    if ($existing) {
        // Already enrolled — handle based on payment status
        if ($existing['paid']) {
            $_SESSION['msg'] = "You are already enrolled in this course.";
        } else {
            $_SESSION['msg'] = "Payment pending. Please complete your payment to access the course.";
        }
        header("Location: student/enrolled-courses.php");
        $pdo->commit();
        exit;
    }

    // 3. Enroll: free vs paid logic
    if ($course['price'] <= 0) {
        // Free course → grant immediate access
        $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, course_id, paid) VALUES (?, ?, 1)");
        $stmt->execute([$user_id, $course_id]);
        $_SESSION['msg'] = "Enrolled successfully! Start learning now.";
        header("Location: student/enrolled-courses.php");
    } else {
        // Paid course → create pending enrollment
        $stmt = $pdo->prepare("INSERT INTO enrollments (user_id, course_id, paid) VALUES (?, ?, 0)");
        $stmt->execute([$user_id, $course_id]);
        header("Location: student/checkout.php?course_id=" . $course_id);
    }

    $pdo->commit();

} catch (PDOException $e) {
    // Rollback on error
    $pdo->rollback();
    error_log("Enrollment error: " . $e->getMessage());
    $_SESSION['msg'] = "An unexpected error occurred. Please try again.";
    header("Location: course.php?id=" . $course_id);
    exit;
}