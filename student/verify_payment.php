<?php
require '../config.php';

$reference = $_GET['reference'] ?? $_GET['ref'] ?? null;  // Paystack uses 'reference'
$course_id = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);

if (!$reference || !$course_id) {
    http_response_code(400);
    exit("Invalid request");
}

// Verify transaction
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://api.paystack.co/transaction/verify/" . urlencode($reference));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer " . PAYSTACK_SECRET_KEY,
    "Cache-Control: no-cache"
]);

$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);

if (!$data || !isset($data['status']) || !$data['status'] || $data['data']['status'] !== 'success') {
    // Payment failed / cancelled
    // You can redirect back with error
    header("Location: ../course.php?id=$course_id&msg=payment_failed");
    exit;
}

// Success → update enrollment
$update = $pdo->prepare("UPDATE enrollments SET paid = 1, payment_ref = ?, paid_at = NOW() WHERE user_id = ? AND course_id = ?");
$update->execute([$reference, $_SESSION['user_id'], $course_id]);

// Optional: log, send email, etc.

// Redirect to success / continue learning
header("Location: ../student/lessons.php?course=$course_id&msg=payment_success");
exit;