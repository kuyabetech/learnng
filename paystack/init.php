<?php
//paystack/init.php
require '../config.php';  // or wherever your PDO + session + isLoggedIn() are

if (!isLoggedIn()) {
    header("Location: ../login.php?redirect=" . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$course_id = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT);
if (!$course_id) {
    http_response_code(400);
    exit("Invalid course ID");
}

// Re-fetch course price (security)
$stmt = $pdo->prepare("SELECT price, title FROM courses WHERE id = ?");
$stmt->execute([$course_id]);
$course = $stmt->fetch();

if (!$course || $course['price'] <= 0) {
    // If free or invalid → redirect or error
    header("Location: ../course.php?id=$course_id");
    exit;
}

// Check enrollment exists but not paid
$check = $pdo->prepare("SELECT id FROM enrollments WHERE user_id = ? AND course_id = ? AND paid = 0");
$check->execute([$_SESSION['user_id'], $course_id]);
if (!$check->fetch()) {
    // Not enrolled or already paid → shouldn't reach here, but safety
    header("Location: ../course.php?id=$course_id");
    exit;
}

// Amount in **kobo** (smallest unit)
$amount_kobo = (int)($course['price'] * 100);

// Prepare Paystack payload
$payload = [
    'email'       => $_SESSION['user_email'] ?? 'user@example.com',  // must have user email!
    'amount'      => $amount_kobo,
    'currency'    => 'NGN',
    'reference'   => 'course_' . $course_id . '_' . time() . '_' . uniqid(), // unique!
    'callback_url'=> PAYSTACK_CALLBACK_URL . '?ref=' . urlencode($reference) . '&course=' . $course_id,
    'metadata'    => [
        'course_id'   => $course_id,
        'user_id'     => $_SESSION['user_id'],
        'custom_fields' => [
            ['display_name' => "Course", 'variable_name' => 'course_title', 'value' => $course['title']]
        ]
    ]
    // Optional: 'channels' => ['card', 'bank_transfer', 'ussd', 'qr'],
];

// Initialize transaction via Paystack API
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://api.paystack.co/transaction/initialize");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer " . PAYSTACK_SECRET_KEY,
    "Content-Type: application/json",
    "Cache-Control: no-cache"
]);

$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if ($err) {
    die("cURL error: " . $err);
}

$data = json_decode($response, true);

if (!$data || !isset($data['status']) || !$data['status']) {
    // Handle error (log $data['message'])
    die("Payment initialization failed: " . ($data['message'] ?? 'Unknown error'));
}

// Redirect user to Paystack hosted checkout
header("Location: " . $data['data']['authorization_url']);
exit;