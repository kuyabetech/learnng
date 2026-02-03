<?php
// send-reminders.php - Run this via cron job every 15 minutes

require 'config.php';
require 'email.php';

// Find live classes starting in the next 60-75 minutes
$now = new DateTime();
$oneHourLater = clone $now;
$oneHourLater->modify('+60 minutes');
$seventyFiveMinutesLater = clone $now;
$seventyFiveMinutesLater->modify('+75 minutes');

$stmt = $pdo->prepare("
    SELECT 
        lc.id, lc.title, lc.start_time, lc.meeting_id,
        c.title AS course_title, c.id AS course_id
    FROM live_classes lc
    JOIN courses c ON lc.course_id = c.id
    WHERE lc.start_time BETWEEN ? AND ?
");
$stmt->execute([
    $oneHourLater->format('Y-m-d H:i:s'),
    $seventyFiveMinutesLater->format('Y-m-d H:i:s')
]);
$classes = $stmt->fetchAll();

foreach ($classes as $class) {
    // Get all enrolled students
    $students = $pdo->prepare("
        SELECT u.email, u.username
        FROM enrollments e
        JOIN users u ON e.user_id = u.id
        WHERE e.course_id = ? AND e.paid = 1
    ");
    $students->execute([$class['course_id']]);
    
    while ($student = $students->fetch()) {
        $zoomLink = "https://zoom.us/j/" . $class['meeting_id'];
        sendLiveClassReminder(
            $student['email'],
            $student['username'],
            $class['title'],
            $class['course_title'],
            $class['start_time'],
            $zoomLink
        );
    }
    
    // Mark as reminded (prevent duplicate emails)
    $pdo->prepare("UPDATE live_classes SET reminded = 1 WHERE id = ?")
         ->execute([$class['id']]);
}
?>