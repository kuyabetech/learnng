<?php
// test-certificate.php - Simple certificate test
session_start();
require "../config.php";
// Get user and course data (replace with real IDs for testing)
$user_id = 1; // Replace with your student ID
$course_id = 1; // Replace with your course ID

// Get user and course details
$userStmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
$userStmt->execute([$user_id]);
$user = $userStmt->fetch(PDO::FETCH_ASSOC);

$courseStmt = $pdo->prepare("SELECT title FROM courses WHERE id = ?");
$courseStmt->execute([$course_id]);
$course = $courseStmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !$course) {
    die("User or course not found");
}

// Ensure certificates directory exists
$certDir = __DIR__ . '/certificates/';
if (!is_dir($certDir)) {
    if (!mkdir($certDir, 0755, true)) {
        die("Cannot create certificates directory");
    }
}

// Check if writable
if (!is_writable($certDir)) {
    die("Certificates directory is not writable");
}

// Load TCPDF
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';

// Create PDF
$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('LearnNG');
$pdf->SetAuthor('LearnNG Academy');
$pdf->SetTitle('Test Certificate');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false, 0);
$pdf->AddPage();

// Simple content
$pdf->SetFont('helvetica', 'B', 24);
$pdf->Cell(0, 40, 'CERTIFICATE OF COMPLETION', 0, 1, 'C');

$pdf->SetFont('helvetica', '', 14);
$pdf->Ln(10);
$pdf->Cell(0, 10, 'This certifies that', 0, 1, 'C');

$pdf->SetFont('times', 'B', 22);
$pdf->Cell(0, 15, strtoupper($user['username']), 0, 1, 'C');

$pdf->SetFont('helvetica', '', 14);
$pdf->Cell(0, 10, 'has completed the course', 0, 1, 'C');

$pdf->SetFont('times', 'B', 18);
$pdf->Cell(0, 15, $course['title'], 0, 1, 'C');

// Save to file
$filename = "test_certificate_" . time() . ".pdf";
$fullPath = $certDir . $filename;

if ($pdf->Output($fullPath, 'F')) {
    echo "✅ SUCCESS! Certificate generated at:<br>";
    echo "<strong>" . realpath($fullPath) . "</strong><br><br>";
    echo "<a href='certificates/" . $filename . "' target='_blank'>View Certificate</a>";
} else {
    echo "❌ FAILED to generate certificate";
}
?>