<?php
require_once __DIR__ . '/../config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

/**
 * ==============================
 * SECURITY & INPUT VALIDATION
 * ==============================
 */
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
    $_SESSION['msg'] = "Invalid request. Please try again.";
    header("Location: dashboard.php");
    exit;
}

// Regenerate CSRF token after use
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$quiz_id = (int)($_POST['quiz_id'] ?? 0);
$answers = $_POST['answers'] ?? [];

if ($quiz_id <= 0 || empty($answers)) {
    $_SESSION['msg'] = "Invalid quiz submission.";
    header("Location: dashboard.php");
    exit;
}

try {
    // Begin transaction
    $pdo->beginTransaction();

    /** Fetch quiz + course + lesson info */
    $stmt = $pdo->prepare("
        SELECT q.*, c.title AS course_title, c.id AS course_id,
               q.lesson_id
        FROM quizzes q
        JOIN courses c ON c.id = q.course_id
        WHERE q.id = ?
    ");
    $stmt->execute([$quiz_id]);
    $quiz = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$quiz) {
        throw new Exception("Quiz not found");
    }

    /** Fetch correct answers */
    $correctAnswers = [];
    $stmt = $pdo->prepare("
        SELECT q.id AS question_id, o.id AS option_id
        FROM questions q
        JOIN options o ON o.question_id = q.id
        WHERE q.quiz_id = ? AND o.is_correct = 1
    ");
    $stmt->execute([$quiz_id]);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $correctAnswers[$row['question_id']] = $row['option_id'];
    }

    /** Calculate score */
    $totalQuestions = count($correctAnswers);
    $correct = 0;

    foreach ($answers as $question_id => $option_id) {
        if (
            isset($correctAnswers[$question_id]) &&
            (int)$correctAnswers[$question_id] === (int)$option_id
        ) {
            $correct++;
        }
    }

    $score = $totalQuestions > 0
        ? round(($correct / $totalQuestions) * 100)
        : 0;

    /** Save quiz attempt */
    $stmt = $pdo->prepare("
        INSERT INTO quiz_attempts (user_id, quiz_id, score, completed)
        VALUES (?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE
            score = VALUES(score),
            completed = 1,
            completed_at = NOW()
    ");
    $stmt->execute([$_SESSION['user_id'], $quiz_id, $score]);

    /** Auto-complete lesson if quiz passed and linked to a lesson */
    $passingScore = (int)($quiz['passing_score'] ?? 70);
    if (!empty($quiz['lesson_id']) && $score >= $passingScore) {
        $stmt = $pdo->prepare("
            INSERT INTO progress (user_id, lesson_id, completed)
            VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE completed = 1
        ");
        $stmt->execute([$_SESSION['user_id'], $quiz['lesson_id']]);
    }

    /** Check if entire course is now complete */
    checkCourseCompletion($pdo, $_SESSION['user_id'], $quiz['course_id']);

    /** Store result in session for result page */
    $_SESSION['quiz_result'] = [
        'score'         => $score,
        'passing_score' => $passingScore,
        'passed'        => $score >= $passingScore,
        'course_id'     => $quiz['course_id'],
        'quiz_id'       => $quiz_id,
        'total_questions' => $totalQuestions,
        'correct'       => $correct
    ];

    // Commit transaction
    $pdo->commit();

    // Redirect to result page
    header("Location: quiz-result.php?quiz=" . $quiz_id);
    exit;

} catch (Throwable $e) {
    // Rollback on error
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("QUIZ PROCESS ERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString());

    $_SESSION['msg'] = "An error occurred while processing your quiz. Please try again.";
    header("Location: dashboard.php");
    exit;
}

/**
 * ==============================
 * Check if course is fully completed
 * ==============================
 */
function checkCourseCompletion(PDO $pdo, int $user_id, int $course_id): void
{
    $total = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE course_id = ?");
    $total->execute([$course_id]);
    $totalLessons = (int)$total->fetchColumn();

    if ($totalLessons === 0) return;

    $done = $pdo->prepare("
        SELECT COUNT(*)
        FROM progress p
        JOIN lessons l ON l.id = p.lesson_id
        WHERE p.user_id = ? AND l.course_id = ? AND p.completed = 1
    ");
    $done->execute([$user_id, $course_id]);
    $completed = (int)$done->fetchColumn();

    if ($completed >= $totalLessons) {
        issueCertificate($pdo, $user_id, $course_id);
    }
}

/**
 * ==============================
 * Issue certificate (PDF generation)
 * ==============================
 */
function issueCertificate(PDO $pdo, int $user_id, int $course_id): void
{
    // Prevent duplicates
    $check = $pdo->prepare("SELECT id FROM certificates WHERE user_id = ? AND course_id = ?");
    $check->execute([$user_id, $course_id]);
    if ($check->fetch()) return;

    // Directory setup
    $certDir = __DIR__ . '/../certificates/';
    if (!is_dir($certDir)) {
        mkdir($certDir, 0755, true);
    }

    // Get user & course info
    $userStmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $userStmt->execute([$user_id]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    $courseStmt = $pdo->prepare("SELECT title FROM courses WHERE id = ?");
    $courseStmt->execute([$course_id]);
    $course = $courseStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !$course) return;

    // Unique certificate ID
    $certificateId = 'LNG-' . strtoupper(substr(md5(time() . $user_id . $course_id), 0, 8));
    $filename = "certificate_{$user_id}_{$course_id}_" . time() . ".pdf";
    $fullPath = $certDir . $filename;

    // Generate PDF (using your existing PremiumCertificate class)
    require_once __DIR__ . '/../includes/certificate.php';
    $pdf = new PremiumCertificate($user['username'], $course['title'], $certificateId);
    $pdf->Output($fullPath, 'F');

    // Save record
    $stmt = $pdo->prepare("
        INSERT INTO certificates (user_id, course_id, certificate_url, certificate_id)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $course_id, 'certificates/' . $filename, $certificateId]);
}