<?php
require '../config.php';
requireLogin();

// Rate limiting function - MOVE TO TOP LEVEL
function checkRateLimit($key, $limit = 5, $timeout = 60) {
    $rateKey = 'rate_' . $key;
    $now = time();
    
    if (!isset($_SESSION[$rateKey])) {
        $_SESSION[$rateKey] = [
            'count' => 1,
            'first' => $now,
            'last' => $now
        ];
        return true;
    }
    
    $rateData = $_SESSION[$rateKey];
    
    // Reset if timeout passed
    if ($now - $rateData['first'] > $timeout) {
        $_SESSION[$rateKey] = [
            'count' => 1,
            'first' => $now,
            'last' => $now
        ];
        return true;
    }
    
    // Check if limit exceeded
    if ($rateData['count'] >= $limit) {
        return false;
    }
    
    // Increment count
    $rateData['count']++;
    $rateData['last'] = $now;
    $_SESSION[$rateKey] = $rateData;
    return true;
}

// Validate CSRF token for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csrf_token'])) {
    if ($_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Invalid security token. Please try again.";
        header("Location: enrolled-courses.php");
        exit;
    }
}

$user = currentUser($pdo);
if (!$user || $user['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

// Get course ID
$course_id = isset($_GET['course']) ? (int)$_GET['course'] : 0;
if (!$course_id) {
    $_SESSION['msg'] = "Course not specified.";
    header("Location: enrolled-courses.php");
    exit;
}

try {
    // Check if lesson_access table exists, create if not
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'lesson_access'")->fetch();
    if (!$tableCheck) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lesson_access (
                id INT PRIMARY KEY AUTO_INCREMENT,
                user_id INT NOT NULL,
                lesson_id INT NOT NULL,
                started_at DATETIME NOT NULL,
                last_accessed DATETIME NOT NULL,
                total_seconds INT DEFAULT 0,
                UNIQUE KEY unique_user_lesson (user_id, lesson_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
            )
        ");
    }
    
    // Check if lesson_notes table exists, create if not
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'lesson_notes'")->fetch();
    if (!$tableCheck) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lesson_notes (
                user_id INT NOT NULL,
                lesson_id INT NOT NULL,
                note_text TEXT,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, lesson_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
            )
        ");
    }
    
    // Check if lesson_discussions table exists, create if not
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'lesson_discussions'")->fetch();
    if (!$tableCheck) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lesson_discussions (
                id INT PRIMARY KEY AUTO_INCREMENT,
                lesson_id INT NOT NULL,
                user_id INT NOT NULL,
                parent_id INT DEFAULT NULL,
                content TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (parent_id) REFERENCES lesson_discussions(id) ON DELETE CASCADE
            )
        ");
    }

    // Verify paid enrollment
    $check = $pdo->prepare("SELECT paid FROM enrollments WHERE user_id = ? AND course_id = ?");
    $check->execute([$_SESSION['user_id'], $course_id]);
    $enrollment = $check->fetch();

    if (!$enrollment || !$enrollment['paid']) {
        $_SESSION['msg'] = "You must be enrolled and paid to access this course.";
        header("Location: enrolled-courses.php");
        exit;
    }

    // Get course details
    $courseStmt = $pdo->prepare("SELECT id, title, description FROM courses WHERE id = ?");
    $courseStmt->execute([$course_id]);
    $course = $courseStmt->fetch();

    if (!$course) {
        http_response_code(404);
        exit("<h2>Course not found</h2>");
    }

    // Get all modules for this course with lesson counts
    $modulesStmt = $pdo->prepare("
        SELECT m.id, m.title, m.description, m.sort_order,
               (SELECT COUNT(*) FROM lessons l WHERE l.module_id = m.id) as lesson_count
        FROM modules m 
        WHERE m.course_id = ? 
        ORDER BY m.sort_order ASC, m.title ASC
    ");
    $modulesStmt->execute([$course_id]);
    $modules = $modulesStmt->fetchAll(PDO::FETCH_ASSOC);

    // Get all lessons for this course, grouped by module
    $lessonsStmt = $pdo->prepare("
        SELECT l.id, l.title, l.content_type, l.content_url, 
               l.has_playground, l.playground_type, l.order_num, l.module_id,
               m.title as module_title
        FROM lessons l
        LEFT JOIN modules m ON l.module_id = m.id
        WHERE l.course_id = ? 
        ORDER BY 
            CASE WHEN m.sort_order IS NULL THEN 999 ELSE m.sort_order END,
            m.title,
            l.order_num ASC, 
            l.id ASC
    ");
    $lessonsStmt->execute([$course_id]);
    $allLessons = $lessonsStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($allLessons)) {
        $_SESSION['msg'] = "This course has no lessons yet.";
        header("Location: enrolled-courses.php");
        exit;
    }

    // Get current lesson ID
    $lesson_id = isset($_GET['lesson']) ? (int)$_GET['lesson'] : 0;
    if (!$lesson_id) {
        $lesson_id = $allLessons[0]['id'];
        header("Location: lessons.php?course=$course_id&lesson=$lesson_id");
        exit;
    }

    // Find current lesson
    $currentLesson = null;
    $currentIndex = null;
    foreach ($allLessons as $i => $lesson) {
        if ($lesson['id'] == $lesson_id) {
            $currentLesson = $lesson;
            $currentIndex = $i;
            break;
        }
    }
    
    if (!$currentLesson) {
        $_SESSION['msg'] = "Invalid lesson.";
        header("Location: lessons.php?course=$course_id");
        exit;
    }

    // Sequential access check (considering modules)
    $canAccess = ($currentIndex === 0);
    if (!$canAccess && $currentIndex !== null) {
        $prevLessonId = $allLessons[$currentIndex - 1]['id'];
        $progStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
        $progStmt->execute([$_SESSION['user_id'], $prevLessonId]);
        $canAccess = $progStmt->fetchColumn() == 1;
    }

    // Mark as Complete with rate limiting
    $is_completed = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_complete'])) {
        $submitted_lesson_id = isset($_POST['lesson_id']) ? (int)$_POST['lesson_id'] : 0;
        
        // Rate limiting check
        $completeRateKey = 'lesson_complete_' . $_SESSION['user_id'] . '_' . $submitted_lesson_id;
        if (!checkRateLimit($completeRateKey, 1, 10)) {
            $_SESSION['msg'] = "Please wait before marking as complete again.";
            header("Location: lessons.php?course=$course_id&lesson=$lesson_id");
            exit;
        }
        
        if ($submitted_lesson_id === $lesson_id && $canAccess) {
            $stmt = $pdo->prepare("
                INSERT INTO progress (user_id, lesson_id, completed, completed_at)
                VALUES (?, ?, 1, NOW())
                ON DUPLICATE KEY UPDATE completed = 1, completed_at = NOW()
            ");
            $stmt->execute([$_SESSION['user_id'], $lesson_id]);
            $_SESSION['msg'] = "Lesson marked as complete!";
            header("Location: lessons.php?course=$course_id&lesson=$lesson_id");
            exit;
        }
    }

    // Check if current lesson is completed
    $compStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
    $compStmt->execute([$_SESSION['user_id'], $lesson_id]);
    $is_completed = $compStmt->fetchColumn() == 1;

    // Course progress by modules
    $totalLessons = count($allLessons);
    $completedLessons = 0;
    
    // Module progress tracking
    $moduleProgress = [];
    $completedModules = 0;
    
    if ($totalLessons > 0) {
        // Get completed lessons count
        $compCount = $pdo->prepare("
            SELECT COUNT(*) 
            FROM progress p
            JOIN lessons l ON p.lesson_id = l.id
            WHERE p.user_id = ? AND l.course_id = ? AND p.completed = 1
        ");
        $compCount->execute([$_SESSION['user_id'], $course_id]);
        $completedLessons = (int)$compCount->fetchColumn();
        
        // Calculate module progress
        foreach ($modules as $module) {
            $moduleLessonStmt = $pdo->prepare("
                SELECT l.id 
                FROM lessons l 
                WHERE l.module_id = ? AND l.course_id = ?
            ");
            $moduleLessonStmt->execute([$module['id'], $course_id]);
            $moduleLessons = $moduleLessonStmt->fetchAll(PDO::FETCH_COLUMN);
            
            $completedModuleLessons = 0;
            if (!empty($moduleLessons)) {
                $placeholders = str_repeat('?,', count($moduleLessons) - 1) . '?';
                $completedModuleStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM progress 
                    WHERE user_id = ? AND lesson_id IN ($placeholders) AND completed = 1
                ");
                $completedModuleStmt->execute(array_merge([$_SESSION['user_id']], $moduleLessons));
                $completedModuleLessons = (int)$completedModuleStmt->fetchColumn();
            }
            
            $moduleTotal = count($moduleLessons);
            $modulePercent = $moduleTotal > 0 ? round(($completedModuleLessons / $moduleTotal) * 100) : 0;
            
            $moduleProgress[$module['id']] = [
                'total' => $moduleTotal,
                'completed' => $completedModuleLessons,
                'percent' => $modulePercent,
                'is_completed' => ($moduleTotal > 0 && $completedModuleLessons === $moduleTotal)
            ];
            
            if ($moduleTotal > 0 && $completedModuleLessons === $moduleTotal) {
                $completedModules++;
            }
        }
    }
    
    $progressPercent = $totalLessons > 0 ? round(($completedLessons / $totalLessons) * 100) : 0;

    // Personal note
    $personal_note = '';
    $noteStmt = $pdo->prepare("SELECT note_text FROM lesson_notes WHERE user_id = ? AND lesson_id = ?");
    $noteStmt->execute([$_SESSION['user_id'], $lesson_id]);
    $note = $noteStmt->fetch();
    if ($note) {
        $personal_note = $note['note_text'];
    }

    // Certificate eligibility
    $hasCertificate = false;
    if ($progressPercent === 100) {
        $certCheck = $pdo->prepare("SELECT id FROM certificates WHERE user_id = ? AND course_id = ?");
        $certCheck->execute([$_SESSION['user_id'], $course_id]);
        $hasCertificate = (bool)$certCheck->fetchColumn();
    }

    // Quiz logic
    $quizId = null;
    $quizTaken = false;
    $quizScore = null;

    // Check for lesson-specific quiz first
    $quizCheck = $pdo->prepare("SELECT id FROM quizzes WHERE course_id = ? AND lesson_id = ? LIMIT 1");
    $quizCheck->execute([$course_id, $lesson_id]);
    $quizRow = $quizCheck->fetch();

    if (!$quizRow) {
        // Check for course-wide quiz
        $quizCheck = $pdo->prepare("SELECT id FROM quizzes WHERE course_id = ? AND lesson_id IS NULL LIMIT 1");
        $quizCheck->execute([$course_id]);
        $quizRow = $quizCheck->fetch();
    }

    if ($quizRow) {
        $quizId = $quizRow['id'];
        $attemptCheck = $pdo->prepare("
            SELECT completed, score 
            FROM quiz_attempts 
            WHERE user_id = ? AND quiz_id = ?
            ORDER BY completed_at DESC 
            LIMIT 1
        ");
        $attemptCheck->execute([$_SESSION['user_id'], $quizId]);
        $attempt = $attemptCheck->fetch();

        if ($attempt) {
            $quizTaken = (bool)$attempt['completed'];
            $quizScore = $attempt['score'];
        }
    }

    // Upcoming live classes
    $upcomingClasses = [];
    $liveStmt = $pdo->prepare("
        SELECT * FROM live_classes 
        WHERE course_id = ? AND start_time > NOW()
        ORDER BY start_time ASC
        LIMIT 3
    ");
    $liveStmt->execute([$course_id]);
    $upcomingClasses = $liveStmt->fetchAll(PDO::FETCH_ASSOC);

    // Discussions for current lesson
    $discussions = [];
    try {
        $discussionStmt = $pdo->prepare("
            SELECT d.*, u.name as user_name, u.avatar
            FROM lesson_discussions d
            JOIN users u ON u.id = d.user_id
            WHERE d.lesson_id = ? AND d.parent_id IS NULL
            ORDER BY d.created_at DESC
            LIMIT 10
        ");
        $discussionStmt->execute([$lesson_id]);
        $discussions = $discussionStmt->fetchAll();

        // Get reply counts for each discussion
        $discussionCounts = [];
        foreach ($discussions as $discussion) {
            $replyStmt = $pdo->prepare("SELECT COUNT(*) as count FROM lesson_discussions WHERE parent_id = ?");
            $replyStmt->execute([$discussion['id']]);
            $discussionCounts[$discussion['id']] = $replyStmt->fetchColumn();
        }
    } catch (Exception $e) {
        // If discussions fail, just continue without them
        $discussions = [];
        $discussionCounts = [];
    }

    // Time tracking - Initialize or update
    $timeSpent = 0;
    try {
        $timeStmt = $pdo->prepare("
            INSERT INTO lesson_access (user_id, lesson_id, started_at, last_accessed, total_seconds)
            VALUES (?, ?, NOW(), NOW(), 0)
            ON DUPLICATE KEY UPDATE last_accessed = NOW()
        ");
        $timeStmt->execute([$_SESSION['user_id'], $lesson_id]);
        
        // Get current time spent
        $getTimeStmt = $pdo->prepare("SELECT total_seconds FROM lesson_access WHERE user_id = ? AND lesson_id = ?");
        $getTimeStmt->execute([$_SESSION['user_id'], $lesson_id]);
        $timeData = $getTimeStmt->fetch();
        $timeSpent = $timeData ? $timeData['total_seconds'] : 0;
    } catch (Exception $e) {
        // If time tracking fails, just continue without it
        $timeSpent = 0;
    }

} catch (Exception $e) {
    error_log("Lessons page error: " . $e->getMessage());
    
    // Show user-friendly error
    echo "<!DOCTYPE html>
    <html>
    <head>
        <title>Error - LearnNG</title>
        <style>
            body { font-family: Arial, sans-serif; text-align: center; padding: 50px; background: #f8f9fa; }
            .error-container { max-width: 600px; margin: 0 auto; }
            h1 { color: #dc2626; }
            .btn { display: inline-block; margin-top: 20px; padding: 12px 24px; 
                   background: #4361ee; color: white; text-decoration: none; 
                   border-radius: 6px; font-weight: 600; }
            .btn:hover { background: #3a56d4; }
            .logo { font-size: 24px; color: #4361ee; font-weight: bold; margin-bottom: 20px; }
        </style>
    </head>
    <body>
        <div class='error-container'>
            <div class='logo'>LearnNG</div>
            <h1>Oops! Something went wrong</h1>
            <p>" . (defined('DEBUG_MODE') && DEBUG_MODE ? htmlspecialchars($e->getMessage()) : "Our team has been notified. Please try again later.") . "</p>
            <a href='../index.php' class='btn'>Return to Home</a>
        </div>
    </body>
    </html>";
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= htmlspecialchars($currentLesson['title']) ?> • <?= htmlspecialchars($course['title']) ?> • LearnNG</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/codemirror.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --success: #06d6a0;
            --warning: #ff9e00;
            --danger: #ef476f;
            --light: #f8f9fa;
            --dark: #212529;
            --gray: #6c757d;
            --radius: 12px;
            --shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            font-family: system-ui, -apple-system, sans-serif;
            background: #f8f9ff;
            color: var(--dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .skip-link {
            position: absolute;
            top: -40px;
            left: 0;
            background: var(--primary);
            color: white;
            padding: 8px;
            z-index: 1001;
            text-decoration: none;
        }
        .skip-link:focus {
            top: 0;
        }

        .navbar { 
            position:fixed; top:0; left:0; right:0; height:64px; 
            background:white; box-shadow:0 2px 10px rgba(0,0,0,0.08); 
            z-index:1000; display:flex; align-items:center; padding:0 1.5rem; 
        }
        .navbar-brand { 
            font-size:1.4rem; font-weight:800; color:var(--primary); 
            text-decoration:none; display:flex; align-items:center; gap:10px; 
        }
        .menu-toggle { 
            display:none; font-size:1.6rem; background:none; border:none; 
            color:var(--dark); cursor:pointer; padding:8px; border-radius:4px;
        }
        .menu-toggle:hover { background:#f0f0f0; }

        .sidebar { 
            width:280px; background:var(--dark); color:white; 
            position:fixed; top:64px; bottom:0; left:0; 
            overflow-y:auto; transition:transform 0.3s ease; z-index:900; 
        }
        .sidebar-header { 
            padding:1.25rem 1.5rem; font-weight:700; 
            border-bottom:1px solid rgba(255,255,255,0.12); 
            background:rgba(0,0,0,0.25); 
        }
        
        /* Module styling in sidebar */
        .module-section {
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 0.5rem;
        }
        
        .module-header {
            padding: 1rem 1.5rem;
            background: rgba(255,255,255,0.05);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background 0.2s;
        }
        
        .module-header:hover {
            background: rgba(255,255,255,0.08);
        }
        
        .module-header h4 {
            margin: 0;
            font-size: 0.95rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .module-progress {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.7);
            background: rgba(255,255,255,0.1);
            padding: 2px 8px;
            border-radius: 12px;
        }
        
        .module-lessons {
            display: none;
            padding: 0 1rem 0.5rem 1rem;
        }
        
        .module-lessons.expanded {
            display: block;
        }
        
        .module-check {
            color: var(--success);
            margin-right: 5px;
        }

        .lesson-item { 
            display:flex; align-items:center; gap:12px; padding:1rem 1.5rem; 
            color:#d1d5db; text-decoration:none; transition:all 0.2s; 
            border-left:4px solid transparent; 
        }
        .lesson-item:hover:not(.locked) { 
            background:rgba(255,255,255,0.08); color:white; 
            border-left-color:var(--primary); 
        }
        .lesson-item.active { 
            background:var(--primary); color:white; border-left-color:white; 
        }
        .lesson-item.locked { 
            color:#6b7280; pointer-events:none; opacity:0.6; 
        }
        .check-icon, .lock-icon { margin-left:auto; font-size:1.1rem; }

        .main-content { 
            margin-left:280px; margin-top:64px; flex:1; padding:2rem; 
            background:#f8f9ff; 
        }

        @media (max-width:991px) {
            .sidebar { transform:translateX(-100%); width:300px; }
            .sidebar.open { transform:translateX(0); }
            .menu-toggle { display:block; }
            .main-content { margin-left:0; padding:1.25rem; }
        }

        .course-header { 
            display:flex; justify-content:space-between; align-items:flex-start; 
            margin-bottom:2.5rem; flex-wrap:wrap; gap:1.5rem; 
        }
        .course-title { font-size:1.8rem; font-weight:700; }

        .progress-box { width:100%; max-width:340px; }
        .progress-text { 
            display:flex; justify-content:space-between; font-size:0.9rem; 
            color:var(--gray); margin-bottom:0.6rem; 
        }
        .progress-bar-outer { 
            height:10px; background:#e5e7eb; border-radius:5px; overflow:hidden; 
        }
        .progress-bar-inner { 
            height:100%; background:linear-gradient(90deg, var(--primary), #60a5fa); 
            transition:width 0.8s ease; 
        }
        
        /* Module badge in lesson header */
        .module-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            background: #e3f2fd;
            color: #1565c0;
            border-radius: 20px;
            font-size: 0.85rem;
            margin-left: 10px;
            vertical-align: middle;
        }
        
        .module-badge i {
            font-size: 0.8rem;
        }

        .lesson-content-area { 
            background:white; border-radius:var(--radius); box-shadow:var(--shadow); 
            padding:2rem; min-height:500px; margin-bottom:2rem;
        }
        .content-frame { 
            width:100%; min-height:480px; border:none; border-radius:8px; 
            overflow:hidden; 
        }
        .locked-notice { 
            background:#fffbeb; border-left:5px solid var(--warning); 
            padding:1.5rem; border-radius:8px; margin:2rem 0; 
        }

        .live-classes-box { 
            background:#ecfeff; border-radius:var(--radius); padding:1.5rem; 
            margin-bottom:2rem; 
        }
        .live-item { 
            background:white; padding:1.25rem; border-radius:8px; 
            margin-bottom:1rem; box-shadow:0 2px 6px rgba(0,0,0,0.05); 
        }

        .quiz-section { 
            margin-top:2rem; padding:1.5rem; background:#fffbeb; 
            border-radius:12px; border-left:5px solid var(--warning); 
        }
        .quiz-taken { 
            background:#ecfdf5; border-left-color:var(--success); 
        }
        .quiz-grade { 
            font-size:1.4rem; font-weight:700; color:var(--success); margin:0.8rem 0; 
        }

        .notes-section, .playground-section, .discussion-section {
            margin-top:2.5rem;
            padding:1.5rem;
            background:#f8fafc;
            border-radius:12px;
            border:1px solid #e2e8f0;
        }

        .playground-header {
            display:flex;
            justify-content:space-between;
            align-items:center;
            margin-bottom:1rem;
            padding-bottom:0.8rem;
            border-bottom:1px solid #e2e8f0;
        }

        .playground-body {
            display:flex;
            flex-direction:column;
            height:500px;
        }

        .editor-wrapper, .output-wrapper {
            flex:1;
            border:1px solid #ddd;
            border-radius:6px;
            overflow:hidden;
        }

        .editor-wrapper { margin-bottom:1rem; }
        .output-wrapper { background:#1e1e1e; color:#d4d4d4; padding:1rem; font-family:monospace; overflow:auto; }

        .action-buttons {
            display:flex;
            gap:1rem;
            flex-wrap:wrap;
            margin-top:2rem;
        }

        .btn {
            padding:0.9rem 1.6rem;
            border-radius:8px;
            font-weight:600;
            cursor:pointer;
            display:inline-flex;
            align-items:center;
            gap:8px;
            text-decoration:none;
            transition:all 0.2s;
            border:none;
            font-size:1rem;
        }

        .btn-primary { background:var(--primary); color:white; }
        .btn-primary:hover { background:var(--primary-dark); }

        .btn-outline { 
            border:2px solid var(--primary); color:var(--primary); 
            background:transparent; 
        }
        .btn-outline:hover { background:rgba(67,97,238,0.08); }

        .btn-complete { 
            background:<?= $is_completed ? 'var(--success)' : '#e5e7eb' ?>; 
            color:<?= $is_completed ? 'white' : 'var(--dark)' ?>; 
        }

        .btn-quiz { background:var(--warning); color:var(--dark); }
        .btn-certificate { background:var(--success); color:white; }
        .btn-danger { background:var(--danger); color:white; }

        .discussion-item {
            background:white;
            border-radius:8px;
            padding:1.5rem;
            margin-bottom:1rem;
            box-shadow:0 2px 8px rgba(0,0,0,0.05);
        }

        .discussion-header {
            display:flex;
            align-items:center;
            gap:12px;
            margin-bottom:1rem;
        }

        .discussion-header .avatar {
            width:40px;
            height:40px;
            border-radius:50%;
            object-fit:cover;
        }

        .discussion-content {
            line-height:1.6;
            margin-bottom:1rem;
        }

        .discussion-reply {
            margin-left:3rem;
            padding-left:1rem;
            border-left:2px solid #e5e7eb;
            margin-bottom:1rem;
        }

        .reply-form {
            margin-top:1rem;
            display:none;
        }

        .reply-form.active {
            display:block;
        }

        .time-tracking {
            background:#f8fafc;
            padding:0.75rem 1rem;
            border-radius:8px;
            display:inline-flex;
            align-items:center;
            gap:8px;
            font-size:0.9rem;
            color:var(--gray);
        }

        .offline-notice {
            position:fixed;
            bottom:20px;
            right:20px;
            background:var(--warning);
            color:white;
            padding:12px 20px;
            border-radius:8px;
            box-shadow:0 4px 12px rgba(0,0,0,0.15);
            display:none;
            z-index:1000;
        }

        .online-status {
            position:fixed;
            top:70px;
            right:20px;
            padding:6px 12px;
            border-radius:4px;
            font-size:0.8rem;
            font-weight:600;
        }

        .online-status.online { background:var(--success); color:white; }
        .online-status.offline { background:var(--danger); color:white; }

        .message-box {
            padding: 1rem;
            margin: 1rem 0;
            border-radius: var(--radius);
            border-left: 4px solid;
        }

        .message-success {
            background: #ecfdf5;
            border-left-color: var(--success);
        }

        .message-error {
            background: #fef2f2;
            border-left-color: var(--danger);
        }

        @media (max-width:576px) {
            .course-title { font-size:1.5rem; }
            .action-buttons { flex-direction:column; }
            .main-content { padding:1rem; }
        }
    </style>
</head>
<body>
    <!-- Skip to content link -->
    <a href="#main-content" class="skip-link">Skip to main content</a>

    <!-- Online/Offline Status -->
    <div id="onlineStatus" class="online-status">
        <i class="fas fa-circle"></i> <span>Online</span>
    </div>

    <!-- Offline Notice -->
    <div id="offlineNotice" class="offline-notice">
        <i class="fas fa-wifi"></i> You're currently offline. Some features may be limited.
    </div>

    <!-- Navbar -->
    <nav class="navbar" role="navigation" aria-label="Main navigation">
        <button class="menu-toggle" id="menuToggle" aria-expanded="false" aria-controls="sidebar" aria-label="Toggle menu">
            <i class="fas fa-bars"></i>
        </button>
        <a href="../index.php" class="navbar-brand">
            <i class="fas fa-graduation-cap" aria-hidden="true"></i> 
            <span>LearnNG</span>
        </a>
        <div class="time-tracking">
            <i class="far fa-clock"></i>
            Time spent: <span id="timeDisplay"><?= gmdate("H:i:s", $timeSpent) ?></span>
        </div>
    </nav>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar" role="complementary" aria-label="Course lessons">
        <div class="sidebar-header">
            <h2><?= htmlspecialchars($course['title']) ?></h2>
        </div>
        <nav aria-label="Lesson navigation">
            <?php 
            // Group lessons by module
            $groupedLessons = [];
            $unassignedLessons = [];
            
            foreach ($allLessons as $lesson) {
                if ($lesson['module_id']) {
                    $groupedLessons[$lesson['module_id']][] = $lesson;
                } else {
                    $unassignedLessons[] = $lesson;
                }
            }
            
            // Display modules with their lessons
            foreach ($modules as $module): 
                if (isset($groupedLessons[$module['id']])): 
                    $moduleComplete = isset($moduleProgress[$module['id']]) && $moduleProgress[$module['id']]['is_completed'];
            ?>
                <div class="module-section">
                    <div class="module-header" onclick="toggleModule('module-<?= $module['id'] ?>')">
                        <h4>
                            <?php if ($moduleComplete): ?>
                                <i class="fas fa-check-circle module-check"></i>
                            <?php endif; ?>
                            <?= htmlspecialchars($module['title']) ?>
                        </h4>
                        <span class="module-progress">
                            <?php if (isset($moduleProgress[$module['id']])): ?>
                                <?= $moduleProgress[$module['id']]['completed'] ?>/<?= $moduleProgress[$module['id']]['total'] ?>
                            <?php else: ?>
                                0/<?= count($groupedLessons[$module['id']]) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="module-lessons" id="module-<?= $module['id'] ?>">
                        <?php foreach ($groupedLessons[$module['id']] as $idx => $lesson): ?>
                            <?php
                                // Determine if lesson is accessible
                                $isAccessible = false;
                                $lessonCompleted = false;
                                
                                // Check if this is the first lesson in the module
                                if ($idx === 0) {
                                    // First lesson in module - check if previous module is completed
                                    $prevModuleId = null;
                                    $prevModuleIndex = null;
                                    
                                    // Find previous module
                                    foreach ($modules as $i => $mod) {
                                        if ($mod['id'] == $module['id']) {
                                            $prevModuleIndex = $i;
                                            break;
                                        }
                                    }
                                    
                                    if ($prevModuleIndex > 0) {
                                        $prevModule = $modules[$prevModuleIndex - 1];
                                        $isAccessible = isset($moduleProgress[$prevModule['id']]) && $moduleProgress[$prevModule['id']]['is_completed'];
                                    } else {
                                        $isAccessible = true; // First module
                                    }
                                } else {
                                    // Check if previous lesson in same module is completed
                                    $prevLessonId = $groupedLessons[$module['id']][$idx - 1]['id'];
                                    $pStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
                                    $pStmt->execute([$_SESSION['user_id'], $prevLessonId]);
                                    $isAccessible = $pStmt->fetchColumn() == 1;
                                }
                                
                                $cStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
                                $cStmt->execute([$_SESSION['user_id'], $lesson['id']]);
                                $lessonCompleted = $cStmt->fetchColumn() == 1;
                            ?>
                            <a href="<?= $isAccessible ? "lessons.php?course=$course_id&lesson={$lesson['id']}" : '#' ?>"
                               class="lesson-item <?= $lesson['id'] == $lesson_id ? 'active' : '' ?> <?= !$isAccessible ? 'locked' : '' ?>"
                               aria-current="<?= $lesson['id'] == $lesson_id ? 'page' : 'false' ?>"
                               aria-label="<?= htmlspecialchars($lesson['title']) ?><?= $lessonCompleted ? ', completed' : '' ?>">
                                <span class="lesson-icon" aria-hidden="true">
                                    <?php
                                        switch ($lesson['content_type']) {
                                            case 'video': echo '<i class="fas fa-video"></i>'; break;
                                            case 'pdf':   echo '<i class="fas fa-file-pdf"></i>'; break;
                                            default:      echo '<i class="fas fa-file-alt"></i>'; break;
                                        }
                                    ?>
                                </span>
                                <?= htmlspecialchars($lesson['title']) ?>
                                <?php if ($lessonCompleted): ?>
                                    <span class="check-icon"><i class="fas fa-check-circle"></i></span>
                                <?php elseif (!$isAccessible): ?>
                                    <span class="lock-icon"><i class="fas fa-lock"></i></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php 
                endif; 
            endforeach;
            
            // Display unassigned lessons (no module)
            if (!empty($unassignedLessons)): 
            ?>
                <div class="module-section">
                    <div class="module-header" onclick="toggleModule('module-unassigned')">
                        <h4><i class="fas fa-layer-group"></i> Unassigned Lessons</h4>
                        <span class="module-progress">
                            <?php 
                                $unassignedCompleted = 0;
                                foreach ($unassignedLessons as $lesson) {
                                    $cStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
                                    $cStmt->execute([$_SESSION['user_id'], $lesson['id']]);
                                    if ($cStmt->fetchColumn() == 1) $unassignedCompleted++;
                                }
                                echo $unassignedCompleted . '/' . count($unassignedLessons);
                            ?>
                        </span>
                    </div>
                    <div class="module-lessons" id="module-unassigned">
                        <?php foreach ($unassignedLessons as $idx => $lesson): ?>
                            <?php
                                // Determine if lesson is accessible
                                $isAccessible = false;
                                $lessonCompleted = false;
                                
                                // Check if this is the first unassigned lesson
                                if ($idx === 0) {
                                    // Check if all modules are completed
                                    $allModulesCompleted = true;
                                    foreach ($modules as $module) {
                                        if (isset($moduleProgress[$module['id']]) && !$moduleProgress[$module['id']]['is_completed']) {
                                            $allModulesCompleted = false;
                                            break;
                                        }
                                    }
                                    $isAccessible = $allModulesCompleted;
                                } else {
                                    // Check if previous unassigned lesson is completed
                                    $prevLessonId = $unassignedLessons[$idx - 1]['id'];
                                    $pStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
                                    $pStmt->execute([$_SESSION['user_id'], $prevLessonId]);
                                    $isAccessible = $pStmt->fetchColumn() == 1;
                                }
                                
                                $cStmt = $pdo->prepare("SELECT completed FROM progress WHERE user_id = ? AND lesson_id = ?");
                                $cStmt->execute([$_SESSION['user_id'], $lesson['id']]);
                                $lessonCompleted = $cStmt->fetchColumn() == 1;
                            ?>
                            <a href="<?= $isAccessible ? "lessons.php?course=$course_id&lesson={$lesson['id']}" : '#' ?>"
                               class="lesson-item <?= $lesson['id'] == $lesson_id ? 'active' : '' ?> <?= !$isAccessible ? 'locked' : '' ?>"
                               aria-current="<?= $lesson['id'] == $lesson_id ? 'page' : 'false' ?>"
                               aria-label="<?= htmlspecialchars($lesson['title']) ?><?= $lessonCompleted ? ', completed' : '' ?>">
                                <span class="lesson-icon" aria-hidden="true">
                                    <?php
                                        switch ($lesson['content_type']) {
                                            case 'video': echo '<i class="fas fa-video"></i>'; break;
                                            case 'pdf':   echo '<i class="fas fa-file-pdf"></i>'; break;
                                            default:      echo '<i class="fas fa-file-alt"></i>'; break;
                                        }
                                    ?>
                                </span>
                                <?= htmlspecialchars($lesson['title']) ?>
                                <?php if ($lessonCompleted): ?>
                                    <span class="check-icon"><i class="fas fa-check-circle"></i></span>
                                <?php elseif (!$isAccessible): ?>
                                    <span class="lock-icon"><i class="fas fa-lock"></i></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </nav>
    </aside>

    <main id="main-content" class="main-content" role="main" tabindex="-1">

        <!-- Display messages -->
        <?php if (isset($_SESSION['msg']) && $_SESSION['msg']): ?>
            <div class="message-box message-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['msg']) ?>
            </div>
            <?php unset($_SESSION['msg']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error']) && $_SESSION['error']): ?>
            <div class="message-box message-error">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']) ?>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <?php if (!$canAccess): ?>
            <div class="lesson-content-area">
                <div class="locked-notice">
                    <h3><i class="fas fa-lock"></i> Lesson Locked</h3>
                    <p>Complete the previous lesson to unlock this one.</p>
                    <?php if ($currentIndex > 0): ?>
                        <a href="lessons.php?course=<?= $course_id ?>&lesson=<?= $allLessons[$currentIndex-1]['id'] ?>" class="btn btn-outline">
                            ← Previous Lesson
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>

            <!-- Upcoming Live Classes -->
            <?php if ($upcomingClasses): ?>
                <div class="live-classes-box">
                    <h3 class="live-title"><i class="fas fa-video"></i> Upcoming Live Sessions</h3>
                    <?php foreach ($upcomingClasses as $class): ?>
                        <div class="live-item">
                            <strong><?= htmlspecialchars($class['title']) ?></strong>
                            <div style="margin:6px 0; color:#4b5563;">
                                <?= date('M j, Y • g:i A', strtotime($class['start_time'])) ?> WAT
                                • <?= $class['duration_minutes'] ?> min
                            </div>
                            <a href="live-class.php?class=<?= $class['id'] ?>" class="btn btn-primary" style="font-size:0.95rem;">
                                <i class="fas fa-video"></i> Join Live Class
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Course Header -->
            <div class="course-header">
                <div>
                    <h1 class="course-title"><?= htmlspecialchars($currentLesson['title']) ?></h1>
                    <div style="color:var(--gray); margin-top:0.5rem; display: flex; align-items: center; gap: 10px;">
                        <?= ucfirst($currentLesson['content_type']) ?> 
                        • Lesson <?= $currentIndex + 1 ?> of <?= $totalLessons ?>
                        <?php if (!empty($currentLesson['module_title'])): ?>
                            <span class="module-badge">
                                <i class="fas fa-layer-group"></i> <?= htmlspecialchars($currentLesson['module_title']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="progress-box">
                    <div class="progress-text">
                        <span>Course Progress</span>
                        <span><?= $completedLessons ?>/<?= $totalLessons ?> • <?= $progressPercent ?>%</span>
                    </div>
                    <div class="progress-bar-outer">
                        <div class="progress-bar-inner" style="width:<?= $progressPercent ?>%;"></div>
                    </div>
                    <div style="margin-top:1rem; text-align:right;">
                        <a href="export-progress.php?course=<?= $course_id ?>" class="btn btn-outline" style="font-size:0.9rem;">
                            <i class="fas fa-download"></i> Export Progress
                        </a>
                    </div>
                </div>
            </div>

            <!-- Module Progress Summary -->
            <?php if (!empty($modules)): ?>
                <div style="background: white; border-radius: var(--radius); padding: 1.5rem; margin-bottom: 2rem; box-shadow: var(--shadow);">
                    <h3 style="margin-bottom: 1rem; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-chart-bar"></i> Module Progress
                    </h3>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem;">
                        <?php foreach ($modules as $module): ?>
                            <?php if (isset($moduleProgress[$module['id']])): ?>
                                <div style="padding: 1rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                                        <strong style="font-size: 0.95rem;"><?= htmlspecialchars($module['title']) ?></strong>
                                        <?php if ($moduleProgress[$module['id']]['is_completed']): ?>
                                            <span style="color: var(--success);"><i class="fas fa-check-circle"></i></span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--gray); margin-bottom: 0.5rem;">
                                        <span><?= $moduleProgress[$module['id']]['completed'] ?>/<?= $moduleProgress[$module['id']]['total'] ?> lessons</span>
                                        <span><?= $moduleProgress[$module['id']]['percent'] ?>%</span>
                                    </div>
                                    <div style="height: 6px; background: #e5e7eb; border-radius: 3px; overflow: hidden;">
                                        <div style="height: 100%; background: var(--primary); width: <?= $moduleProgress[$module['id']]['percent'] ?>%;"></div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Lesson Content -->
            <div class="lesson-content-area">
                <?php if ($currentLesson['content_type'] === 'video'): ?>
                    <?php
                        $url = trim($currentLesson['content_url'] ?? '');
                        if ($url) {
                            preg_match('%(?:youtube\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i', $url, $m);
                            $videoId = $m[1] ?? '';
                            if ($videoId) {
                                echo '<iframe class="content-frame" src="https://www.youtube.com/embed/' . $videoId . '?rel=0" frameborder="0" allowfullscreen title="YouTube video player"></iframe>';
                            } else {
                                echo '<p style="color:#dc2626;">Invalid video URL.</p>';
                            }
                        } else {
                            echo '<p>No video available.</p>';
                        }
                    ?>
                <?php elseif ($currentLesson['content_type'] === 'pdf'): ?>
                    <?php if (!empty($currentLesson['content_url'])): ?>
                        <iframe 
                            src="../<?= htmlspecialchars($currentLesson['content_url']) ?>"
                            class="content-frame"
                            title="PDF Document: <?= htmlspecialchars($currentLesson['title']) ?>"
                        ></iframe>
                    <?php else: ?>
                        <p>No PDF attached.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <div style="white-space:pre-wrap; line-height:1.8; font-size:1.05rem;">
                        <?= nl2br(htmlspecialchars($currentLesson['content_url'] ?: 'No text content yet.')) ?>
                    </div>
                <?php endif; ?>

                <!-- Quiz Section -->
                <?php if ($quizId): ?>
                    <div class="quiz-section <?= $quizTaken ? 'quiz-taken' : '' ?>">
                        <h3><i class="fas fa-question-circle"></i> Lesson Quiz</h3>

                        <?php if (!$quizTaken): ?>
                            <p>Test your understanding of this lesson.</p>
                            <a href="take-quiz.php?quiz=<?= (int)$quizId ?>" class="btn btn-quiz">
                                <i class="fas fa-play-circle"></i> Take Quiz
                            </a>
                        <?php else: ?>
                            <p><strong>Quiz Completed!</strong></p>
                            <?php if ($quizScore !== null): ?>
                                <div class="quiz-grade">
                                    Your Score: <?= $quizScore ?>%
                                </div>
                            <?php endif; ?>
                            <a href="take-quiz.php?quiz=<?= (int)$quizId ?>" class="btn btn-outline" style="margin-top:1rem;">
                                <i class="fas fa-redo"></i> Retake Quiz
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Playground -->
                <?php if ($currentLesson['has_playground']): ?>
                    <div class="playground-section">
                        <div class="playground-header">
                            <span><i class="fas fa-code"></i> Interactive Playground</span>
                            <div class="playground-controls">
                                <button id="runCode" class="btn btn-primary btn-sm"><i class="fas fa-play"></i> Run</button>
                                <button id="clearOutput" class="btn btn-outline btn-sm"><i class="fas fa-eraser"></i> Clear</button>
                                <button id="resetCode" class="btn btn-outline btn-sm"><i class="fas fa-undo"></i> Reset</button>
                            </div>
                        </div>

                        <div class="playground-body">
                            <div class="editor-wrapper">
                                <textarea id="codeEditor"></textarea>
                            </div>
                            <div class="output-wrapper">
                                <pre id="outputConsole">Output will appear here...</pre>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Personal Notes -->
                <div class="notes-section">
                    <h3><i class="fas fa-sticky-note"></i> Your Personal Notes</h3>
                    <form method="post" action="save-note.php" id="notesForm">
                        <textarea name="note" rows="5" placeholder="Write your personal notes..." 
                                  style="width:100%; padding:12px; border:1px solid #ddd; border-radius:8px; resize:vertical;"
                                  id="notesTextarea"><?= htmlspecialchars($personal_note) ?></textarea>
                        <input type="hidden" name="lesson_id" value="<?= $lesson_id ?>">
                        <input type="hidden" name="course_id" value="<?= $course_id ?>">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <div style="margin-top:1rem; display:flex; gap:1rem; align-items:center;">
                            <button type="submit" class="btn btn-outline">
                                <i class="fas fa-save"></i> Save Note
                            </button>
                            <span id="notesStatus" style="color:var(--gray); font-size:0.9rem;"></span>
                        </div>
                    </form>
                </div>

                <!-- Discussion Section -->
                <div class="discussion-section">
                    <h3><i class="fas fa-comments"></i> Lesson Discussion</h3>
                    
                    <!-- Discussion form -->
                    <form method="post" action="post-discussion.php" class="discussion-form" id="discussionForm">
                        <input type="hidden" name="lesson_id" value="<?= $lesson_id ?>">
                        <input type="hidden" name="course_id" value="<?= $course_id ?>">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <textarea name="content" rows="3" placeholder="Ask a question or share your thoughts..." required></textarea>
                        <button type="submit" class="btn btn-primary">Post Comment</button>
                    </form>
                    
                    <!-- Discussions list -->
                    <div class="discussions-list" id="discussionsList">
                        <?php if (empty($discussions)): ?>
                            <p style="color:var(--gray); text-align:center; padding:2rem;">No discussions yet. Be the first to comment!</p>
                        <?php else: ?>
                            <?php foreach ($discussions as $discussion): ?>
                                <div class="discussion-item" id="discussion-<?= $discussion['id'] ?>">
                                    <div class="discussion-header">
                                        <img src="<?= htmlspecialchars($discussion['avatar'] ?: '../assets/default-avatar.png') ?>" 
                                             alt="<?= htmlspecialchars($discussion['user_name']) ?>" 
                                             class="avatar">
                                        <div>
                                            <strong><?= htmlspecialchars($discussion['user_name']) ?></strong>
                                            <small><?= date('M j, Y g:i A', strtotime($discussion['created_at'])) ?></small>
                                        </div>
                                    </div>
                                    <div class="discussion-content">
                                        <?= nl2br(htmlspecialchars($discussion['content'])) ?>
                                    </div>
                                    
                                    <!-- Reply button -->
                                    <button class="btn btn-outline btn-sm reply-toggle" 
                                            data-discussion-id="<?= $discussion['id'] ?>">
                                        <i class="fas fa-reply"></i> Reply 
                                        (<?= $discussionCounts[$discussion['id']] ?? 0 ?>)
                                    </button>
                                    
                                    <!-- Reply form -->
                                    <form method="post" action="post-discussion.php" 
                                          class="reply-form" 
                                          id="replyForm-<?= $discussion['id'] ?>">
                                        <input type="hidden" name="lesson_id" value="<?= $lesson_id ?>">
                                        <input type="hidden" name="parent_id" value="<?= $discussion['id'] ?>">
                                        <input type="hidden" name="course_id" value="<?= $course_id ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <textarea name="content" rows="2" placeholder="Write a reply..." required></textarea>
                                        <button type="submit" class="btn btn-outline btn-sm">Post Reply</button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="action-buttons">
                    <form method="post" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="lesson_id" value="<?= (int)$lesson_id ?>">
                        <button type="submit" name="mark_complete" class="btn btn-complete" <?= $is_completed ? 'disabled' : '' ?>>
                            <?php if ($is_completed): ?>
                                <i class="fas fa-check-circle"></i> Completed
                            <?php else: ?>
                                <i class="fas fa-check"></i> Mark as Complete
                            <?php endif; ?>
                        </button>
                    </form>

                    <?php if ($currentIndex > 0): ?>
                        <a href="lessons.php?course=<?= $course_id ?>&lesson=<?= $allLessons[$currentIndex-1]['id'] ?>" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Previous
                        </a>
                    <?php endif; ?>

                    <?php if ($currentIndex < count($allLessons) - 1 && $is_completed): ?>
                        <a href="lessons.php?course=<?= $course_id ?>&lesson=<?= $allLessons[$currentIndex+1]['id'] ?>" class="btn btn-primary">
                            Next <i class="fas fa-arrow-right"></i>
                        </a>
                    <?php elseif ($currentIndex === count($allLessons) - 1 && $is_completed): ?>
                        <button class="btn btn-primary" onclick="alert('Congratulations! You have completed the entire course.')">
                            <i class="fas fa-trophy"></i> Course Complete!
                        </button>
                    <?php endif; ?>

                    <?php if ($hasCertificate): ?>
                        <a href="view-certificate.php?course=<?= $course_id ?>" class="btn btn-certificate" target="_blank">
                            <i class="fas fa-download"></i> Download Certificate
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/codemirror.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/mode/javascript/javascript.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/mode/htmlmixed/htmlmixed.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/mode/css/css.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.18/mode/python/python.min.js"></script>

    <?php if ($currentLesson['has_playground'] && $currentLesson['playground_type'] === 'python'): ?>
        <script src="https://cdn.jsdelivr.net/pyodide/v0.26.1/full/pyodide.js"></script>
    <?php endif; ?>

    <script>
        // Mobile sidebar toggle
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.createElement('div');
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:800;display:none;';
        document.body.appendChild(overlay);

        function toggleSidebar() {
            const isOpen = sidebar.classList.toggle('open');
            overlay.style.display = isOpen ? 'block' : 'none';
            menuToggle.setAttribute('aria-expanded', isOpen);
            document.body.style.overflow = isOpen ? 'hidden' : '';
        }

        menuToggle.addEventListener('click', toggleSidebar);
        overlay.addEventListener('click', toggleSidebar);

        // Module toggle in sidebar
        function toggleModule(moduleId) {
            const moduleElement = document.getElementById(moduleId);
            moduleElement.classList.toggle('expanded');
        }

        // Expand the module containing the current lesson
        document.addEventListener('DOMContentLoaded', function() {
            const activeLesson = document.querySelector('.lesson-item.active');
            if (activeLesson) {
                const moduleSection = activeLesson.closest('.module-lessons');
                if (moduleSection) {
                    moduleSection.classList.add('expanded');
                }
            }
        });

        document.querySelectorAll('.lesson-item').forEach(item => {
            item.addEventListener('click', () => {
                if (window.innerWidth <= 991) toggleSidebar();
            });
        });

        // Online/Offline detection
        function updateOnlineStatus() {
            const statusElement = document.getElementById('onlineStatus');
            const offlineNotice = document.getElementById('offlineNotice');
            
            if (navigator.onLine) {
                statusElement.innerHTML = '<i class="fas fa-circle"></i> <span>Online</span>';
                statusElement.className = 'online-status online';
                offlineNotice.style.display = 'none';
            } else {
                statusElement.innerHTML = '<i class="fas fa-circle"></i> <span>Offline</span>';
                statusElement.className = 'online-status offline';
                offlineNotice.style.display = 'block';
            }
        }

        window.addEventListener('online', updateOnlineStatus);
        window.addEventListener('offline', updateOnlineStatus);
        updateOnlineStatus();

        // Time tracking
        let totalTime = <?= $timeSpent ?>;
        const timeDisplay = document.getElementById('timeDisplay');
        
        function updateTimeDisplay() {
            const hours = Math.floor(totalTime / 3600);
            const minutes = Math.floor((totalTime % 3600) / 60);
            const seconds = totalTime % 60;
            
            timeDisplay.textContent = 
                hours.toString().padStart(2, '0') + ':' +
                minutes.toString().padStart(2, '0') + ':' +
                seconds.toString().padStart(2, '0');
        }
        
        // Send periodic time updates
        setInterval(() => {
            totalTime++;
            updateTimeDisplay();
            
            // Send update to server every 30 seconds
            if (totalTime % 30 === 0 && navigator.onLine) {
                fetch('update-lesson-time.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        lesson_id: <?= $lesson_id ?>,
                        time_spent: 30,
                        csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                    })
                }).catch(err => console.error('Time tracking failed:', err));
            }
        }, 1000);
        
        updateTimeDisplay();

        // Playground logic
        <?php if ($currentLesson['has_playground']): ?>
            const editor = CodeMirror.fromTextArea(document.getElementById('codeEditor'), {
                lineNumbers: true,
                mode: "<?= $currentLesson['playground_type'] === 'python' ? 'python' : 'htmlmixed' ?>",
                theme: "default",
                indentUnit: 2,
                tabSize: 2,
                autofocus: true,
                viewportMargin: Infinity,
                lineWrapping: true
            });

            let defaultCode = "// Welcome to the playground!\nconsole.log('Hello from LearnNG!');";

            <?php if ($currentLesson['playground_type'] === 'python'): ?>
                defaultCode = `# Welcome to Python Playground!
print('Hello from LearnNG!')

# Try some Python code
numbers = [1, 2, 3, 4, 5]
print('Sum:', sum(numbers))

def greet(name):
    return f'Hello, {name}!'

print(greet('Learner'))`;
            <?php elseif ($currentLesson['playground_type'] === 'html'): ?>
                defaultCode = `<!DOCTYPE html>
<html>
<head>
    <title>My Page</title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            text-align: center; 
            padding: 50px; 
            background: linear-gradient(135deg, #4361ee, #3a56d4);
            color: white;
        }
        h1 { 
            color: white; 
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        .container {
            background: rgba(255,255,255,0.1);
            padding: 30px;
            border-radius: 15px;
            backdrop-filter: blur(10px);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Hello from LearnNG!</h1>
        <p>Edit this HTML/CSS/JS code and click Run to see changes.</p>
    </div>
    <script>
        console.log('JavaScript is running!');
        document.addEventListener('click', () => {
            alert('You clicked the page!');
        });
    <\/script>
</body>
</html>`;
            <?php endif; ?>

            editor.setValue(defaultCode);

            // Execution timeout
            const EXECUTION_TIMEOUT = 5000;

            async function executeCodeWithTimeout(code, timeout) {
                const controller = new AbortController();
                const timeoutId = setTimeout(() => controller.abort(), timeout);

                try {
                    <?php if ($currentLesson['playground_type'] === 'python'): ?>
                        if (!window.pyodide) {
                            output.textContent += '> Loading Python environment...\n';
                            window.pyodide = await loadPyodide({
                                indexURL: "https://cdn.jsdelivr.net/pyodide/v0.26.1/full/"
                            });
                        }
                        
                        const result = await Promise.race([
                            pyodide.runPythonAsync(code),
                            new Promise((_, reject) => 
                                setTimeout(() => reject(new Error('Execution timeout')), timeout)
                            )
                        ]);
                        
                        return result !== undefined ? String(result) : '';
                    <?php else: ?>
                        // HTML/JS execution
                        return await Promise.race([
                            executeHTMLCode(code),
                            new Promise((_, reject) => 
                                setTimeout(() => reject(new Error('Execution timeout')), timeout)
                            )
                        ]);
                    <?php endif; ?>
                } catch (err) {
                    if (err.name === 'AbortError') {
                        throw new Error('Execution timed out after ' + (timeout/1000) + ' seconds');
                    }
                    throw err;
                } finally {
                    clearTimeout(timeoutId);
                }
            }

            async function executeHTMLCode(code) {
                return new Promise((resolve, reject) => {
                    const iframe = document.createElement('iframe');
                    iframe.style.display = 'none';
                    document.body.appendChild(iframe);
                    
                    const cleanup = () => {
                        if (iframe.parentNode) {
                            document.body.removeChild(iframe);
                        }
                    };
                    
                    const iframeTimeout = setTimeout(() => {
                        cleanup();
                        reject(new Error('Iframe execution timeout'));
                    }, EXECUTION_TIMEOUT);
                    
                    iframe.onload = function() {
                        try {
                            const logs = [];
                            const originalConsole = iframe.contentWindow.console;
                            
                            // Override console methods
                            ['log', 'error', 'warn', 'info'].forEach(method => {
                                iframe.contentWindow.console[method] = function(...args) {
                                    logs.push(`[${method.toUpperCase()}] ` + args.join(' '));
                                };
                            });
                            
                            // Write content
                            iframe.contentDocument.open();
                            iframe.contentDocument.write(code);
                            iframe.contentDocument.close();
                            
                            setTimeout(() => {
                                clearTimeout(iframeTimeout);
                                cleanup();
                                resolve(logs.join('\n') || '(No console output)');
                            }, 100);
                        } catch (err) {
                            clearTimeout(iframeTimeout);
                            cleanup();
                            reject(err);
                        }
                    };
                    
                    iframe.src = 'about:blank';
                });
            }

            document.getElementById('runCode').addEventListener('click', async () => {
                const code = editor.getValue();
                const output = document.getElementById('outputConsole');
                const runButton = document.getElementById('runCode');
                
                runButton.disabled = true;
                runButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Running...';
                
                try {
                    output.textContent = '> Running code...\n';
                    const result = await executeCodeWithTimeout(code, EXECUTION_TIMEOUT);
                    output.textContent += result + '\n';
                } catch (err) {
                    output.textContent += 'Error: ' + err.message + '\n';
                } finally {
                    runButton.disabled = false;
                    runButton.innerHTML = '<i class="fas fa-play"></i> Run';
                }
            });

            document.getElementById('clearOutput').addEventListener('click', () => {
                document.getElementById('outputConsole').textContent = '';
            });

            document.getElementById('resetCode').addEventListener('click', () => {
                if (confirm('Reset to default code?')) {
                    editor.setValue(defaultCode);
                }
            });
        <?php endif; ?>

        // Discussion reply toggle
        document.querySelectorAll('.reply-toggle').forEach(button => {
            button.addEventListener('click', function() {
                const discussionId = this.getAttribute('data-discussion-id');
                const replyForm = document.getElementById(`replyForm-${discussionId}`);
                replyForm.classList.toggle('active');
                this.style.display = 'none';
            });
        });

        // Auto-save notes
        const notesTextarea = document.getElementById('notesTextarea');
        const notesForm = document.getElementById('notesForm');
        const notesStatus = document.getElementById('notesStatus');
        
        if (notesTextarea) {
            let saveTimeout;
            
            notesTextarea.addEventListener('input', () => {
                clearTimeout(saveTimeout);
                notesStatus.textContent = 'Unsaved changes...';
                
                saveTimeout = setTimeout(() => {
                    if (navigator.onLine) {
                        const formData = new FormData(notesForm);
                        
                        fetch('save-note.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                notesStatus.textContent = 'Saved automatically';
                                setTimeout(() => {
                                    notesStatus.textContent = '';
                                }, 2000);
                            }
                        })
                        .catch(err => {
                            notesStatus.textContent = 'Failed to save. Working offline.';
                        });
                    } else {
                        notesStatus.textContent = 'Working offline - will sync when online';
                    }
                }, 2000);
            });
        }

        // Auto-hide messages after 5 seconds
        setTimeout(() => {
            const messages = document.querySelectorAll('.message-box');
            messages.forEach(msg => {
                msg.style.opacity = '0';
                msg.style.transition = 'opacity 0.5s';
                setTimeout(() => msg.remove(), 500);
            });
        }, 5000);

        // Save time tracking on page unload
        window.addEventListener('beforeunload', () => {
            if (navigator.sendBeacon && navigator.onLine) {
                const data = JSON.stringify({
                    lesson_id: <?= $lesson_id ?>,
                    time_spent: totalTime % 30 || 1,
                    csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                });
                
                navigator.sendBeacon('update-lesson-time.php', data);
            }
        });
    </script>
</body>
</html>