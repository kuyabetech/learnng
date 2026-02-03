-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Feb 01, 2026 at 06:32 PM
-- Server version: 5.7.34
-- PHP Version: 8.3.21

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `online_courses`
--

-- --------------------------------------------------------

--
-- Table structure for table `achievements`
--

CREATE TABLE `achievements` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text,
  `badge_icon` varchar(100) NOT NULL,
  `condition_type` varchar(50) NOT NULL,
  `condition_value` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text,
  `icon` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `name`, `description`, `icon`, `created_at`) VALUES
(1, 'Technology', 'Web development, programming, and IT courses', 'fas fa-laptop-code', '2026-01-30 19:19:48'),
(2, 'Business', 'Business, entrepreneurship, and management courses', 'fas fa-briefcase', '2026-01-30 19:19:48'),
(3, 'Academics', 'JAMB, WAEC, and academic preparation courses', 'fas fa-graduation-cap', '2026-01-30 19:19:48'),
(4, 'Creative Arts', 'Design, photography, and creative courses', 'fas fa-palette', '2026-01-30 19:19:48'),
(5, 'Personal Development', 'Soft skills and personal growth courses', 'fas fa-user-grow', '2026-01-30 19:19:48'),
(6, 'Languages', 'English, French, and other language courses', 'fas fa-language', '2026-01-30 19:19:48');

-- --------------------------------------------------------

--
-- Table structure for table `certificates`
--

CREATE TABLE `certificates` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `certificate_url` varchar(255) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `certificates`
--

INSERT INTO `certificates` (`id`, `user_id`, `course_id`, `issued_at`, `certificate_url`) VALUES
(1, 2, 1, '2026-01-17 09:22:19', 'certificates/certificate_2_1_1768641739.pdf'),
(2, 6, 2, '2026-01-29 22:00:36', 'certificates/certificate_6_2_1769724036.pdf'),
(3, 6, 1, '2026-01-29 22:10:56', 'certificates/certificate_6_1_1769724655.pdf'),
(4, 2, 4, '2026-01-30 13:49:08', 'certificates/certificate_2_4_1769780948.pdf'),
(5, 9, 2, '2026-01-30 14:04:26', 'certificates/certificate_9_2_1769781866.pdf'),
(6, 6, 5, '2026-01-30 18:31:48', 'certificates/certificate_6_5_1769797908.pdf'),
(7, 2, 5, '2026-01-30 18:48:54', 'certificates/certificate_2_5_1769798934.pdf');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int(11) NOT NULL,
  `instructor_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `category` varchar(50) DEFAULT 'tech',
  `thumbnail` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT '0.00',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `category_id` int(11) DEFAULT NULL,
  `is_featured` tinyint(1) DEFAULT '0',
  `is_published` tinyint(1) DEFAULT '1',
  `level` enum('beginner','intermediate','advanced') DEFAULT 'beginner',
  `tags` varchar(255) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `instructor_id`, `title`, `description`, `category`, `thumbnail`, `price`, `created_at`, `category_id`, `is_featured`, `is_published`, `level`, `tags`) VALUES
(1, 1, 'Python for Beginners', 'No problem 👍\r\nBelow is the same Table of Contents with all dotted leaders removed, clean and acceptable for SIWES submission.\r\n\r\n\r\n---\r\n\r\nTABLE OF CONTENTS\r\n\r\nTitle Page i\r\nDeclaration ii\r\nCertification iii\r\nAcknowledgements iv\r\nAbstract v\r\nTable of Contents vi\r\nList of Figures vii\r\nList of Tables viii\r\n\r\n\r\n---\r\n\r\nCHAPTER ONE: INTRODUCTION\r\n\r\n1.1 History of SIWES 1\r\n1.2 Aims and Objectives of SIWES 3\r\n1.3 Scope of SIWES 4\r\n1.4 Objectives and Scope of Technology Incubation Centre Birnin Kebbi 5\r\n1.5 Scope of Technology Incubation Centre Birnin Kebbi 6\r\n1.6 Scheme of Technology Incubation Centre Birnin Kebbi 7\r\n1.7 Departments at Technology Incubation Centre Birnin Kebbi 8\r\n1.8 Branches of Technology Incubation Centre Birnin Kebbi 9\r\n1.9 Organizational Structure of the Organization 10\r\n1.10 Major Shareholders of the Organization 11\r\n1.11 Procurement of Raw Materials 12\r\n\r\n\r\n---\r\n\r\nCHAPTER TWO: PROCESS AND LABORATORY OPERATIONS\r\n\r\n2.0 Products Carried Out at TIC Birnin Kebbi 14\r\n2.1 Yogurt Production 15\r\n2.1.1 Precautions Taken in Yogurt Production 17\r\n2.1.2 Bacteria/Starter Culture Used in Yogurt Production 18\r\n2.1.3 Raw Materials for Yogurt Production 20\r\n2.1.4 Equipment Used for Yogurt Production 21\r\n2.1.5 Procedure for Yogurt Production 24\r\n2.1.6 Flow Chart for Yogurt Production 26\r\n2.1.7 Steps Involved in Yogurt Production 27\r\n2.1.8 Chemistry Behind Yogurt Production 29\r\n2.1.9 Yogurt Quality Control and Safety Measures 31\r\n\r\n2.2 Liquid Detergent Production 33\r\n2.2.1 Raw Materials for Liquid Detergent Production 34\r\n2.2.2 Method of Production of Liquid Detergent 35\r\n\r\n2.3 Safety Precautions and Regulations at TIC 37\r\n2.3.1 Chemical Safety 38\r\n2.3.2 Fire Safety 39\r\n2.3.3 Emergency Procedures 40\r\n\r\n2.4 Laboratory Equipment and Their Uses 41\r\n2.4.1 Soxhlet Apparatus 42\r\n2.4.2 Spectrophotometer 43\r\n2.4.3 Beaker 44\r\n2.4.4 Electronic Stirrer 45\r\n2.4.5 pH Meter 46\r\n\r\n\r\n---\r\n\r\nCHAPTER THREE: MARKETING\r\n\r\n3.1 Costing 48\r\n3.2 Promotion and Sales of TIC Products 50\r\n\r\n\r\n---\r\n\r\nCHAPTER FOUR: CONCLUSION AND RECOMMENDATIONS\r\n\r\n4.1 Conclusion 52\r\n4.2 Recommendations 53\r\n\r\n\r\n---\r\n\r\nREFERENCES\r\n\r\nReferences 55\r\n\r\n\r\n---\r\n\r\n⚠️ Important note\r\n\r\nIf your supervisor prefers no dots, this format is correct.\r\nIf Word still shows dots automatically, remove them by:\r\n\r\nReferences → Table of Contents → Custom TOC → Tab leader → None\r\n\r\n\r\n---\r\n\r\nIf you want, I can:\r\n\r\nAdjust page numbers to match your document\r\n\r\nInsert this TOC directly into your DOCX\r\n\r\nFormat everything exactly to KSUSTA SIWES standard\r\n\r\n\r\nJust tell me 👍', 'tech', NULL, 0.00, '2026-01-15 06:57:28', NULL, 0, 1, 'beginner', NULL),
(2, 1, 'Python Master Class', 'This is the python python master class course', 'tech', 'uploads/thumb_1768464356_e59aa45110f63cb0.jpg', 0.00, '2026-01-15 08:05:56', NULL, 0, 1, 'beginner', NULL),
(3, 1, 'Web Dev', 'This is the web dev master class course', 'tech', 'uploads/thumb_1768498060_d09bef4711dfcfb9.jpg', 10000.00, '2026-01-15 17:27:40', NULL, 0, 1, 'beginner', NULL),
(4, 7, 'English', 'This is the web dev master class course', 'language', NULL, 0.00, '2026-01-29 22:16:59', NULL, 0, 1, 'beginner', NULL),
(5, 7, 'Machine Learning: From Fundamentals to Real-World Applications', 'This course provides a comprehensive introduction to Machine Learning (ML), guiding learners from core concepts to practical implementation using real-world datasets. Students will learn how machines learn from data, build predictive models, and apply machine learning techniques to solve problems across industries such as healthcare, finance, business, and science.\r\nThe course emphasizes hands-on learning with Python, covering data preprocessing, model training, evaluation, and deployment. By the end of the course, learners will have the skills to design, train, and evaluate machine learning models and integrate them into real applications.', 'tech', 'uploads/thumb_1769794212_08b40f9e6712c829.jpg', 0.00, '2026-01-30 17:30:12', NULL, 0, 1, 'beginner', NULL),
(6, 7, 'Data Science with Python: From Data to Insight', 'This course introduces learners to Data Science using Python, focusing on how to collect, clean, analyze, visualize, and interpret data to make informed decisions. Students will gain hands-on experience working with real-world datasets and learn how data-driven insights power modern applications in business, science, and technology.\r\nThe course blends theory with practical coding, enabling learners to transform raw data into meaningful information using industry-standard tools and techniques.', 'tech', 'uploads/thumb_1769840720_bb5c0d908ce07d86.jpg', 0.00, '2026-01-31 06:25:20', NULL, 0, 1, 'beginner', NULL),
(7, 7, 'Web Development with HTML, CSS, and JavaScript', 'This course introduces learners to modern web development, teaching them how to design and build responsive, interactive websites from scratch. Students will learn the core technologies of the web—HTML for structure, CSS for styling, and JavaScript for interactivity—and apply them to real-world projects.\r\nThe course emphasizes hands-on practice and best practices used by professional web developers.', 'tech', 'uploads/thumb_1769880400_bd0235095f65001b.jpg', 0.00, '2026-01-31 17:26:40', NULL, 0, 1, 'beginner', NULL),
(8, 5, 'Cybersecurity Fundamentals: Protecting Systems and Data', 'This course introduces learners to the core principles of cybersecurity, focusing on how to protect computers, networks, and data from cyber threats. Students will learn common attack methods, security best practices, and how organizations secure digital systems.\r\nThe course blends theory with practical awareness, preparing learners for further studies or entry-level roles in cybersecurity and IT security.', 'tech', 'uploads/thumb_1769883868_462a211e2aa48202.jpg', 0.00, '2026-01-31 18:24:28', NULL, 0, 1, 'beginner', NULL),
(9, 5, 'Mobile App Development with Flutter & Dart', 'This course teaches learners how to build modern, high-performance mobile applications using Flutter and Dart. Students will learn how to create a single codebase that runs on Android and iOS, design beautiful user interfaces, manage app state, and connect apps to backend services.', 'tech', 'uploads/thumb_1769896533_cd5700cd7ba194a3.jpeg', 0.00, '2026-01-31 21:55:33', NULL, 0, 1, 'beginner', NULL),
(10, 5, 'Mobile App Development with Flutter & Dart', 'This course teaches learners how to build modern, high-performance mobile applications using Flutter and Dart. Students will learn how to create a single codebase that runs on Android and iOS, design beautiful user interfaces, manage app state, and connect apps to backend services.', 'tech', 'uploads/thumb_1769896548_1041b99ebfb075f8.jpeg', 10000.00, '2026-01-31 21:55:48', NULL, 0, 1, 'beginner', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `course_ratings`
--

CREATE TABLE `course_ratings` (
  `id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `rating` tinyint(4) NOT NULL,
  `review` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `enrolled_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid` tinyint(1) DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `user_id`, `course_id`, `enrolled_at`, `paid`) VALUES
(1, 2, 1, '2026-01-15 07:10:55', 1),
(2, 1, 2, '2026-01-15 08:19:56', 1),
(3, 2, 2, '2026-01-15 08:25:01', 1),
(4, 2, 3, '2026-01-15 17:28:46', 0),
(5, 3, 2, '2026-01-18 11:29:54', 1),
(6, 3, 3, '2026-01-18 12:22:15', 0),
(7, 6, 2, '2026-01-29 21:59:27', 1),
(8, 6, 1, '2026-01-29 22:10:15', 1),
(9, 6, 4, '2026-01-29 22:24:36', 1),
(10, 2, 4, '2026-01-30 13:48:47', 1),
(11, 9, 4, '2026-01-30 14:02:17', 1),
(12, 9, 2, '2026-01-30 14:03:54', 1),
(13, 6, 5, '2026-01-30 17:55:04', 1),
(14, 9, 5, '2026-01-30 18:39:03', 1),
(15, 2, 5, '2026-01-30 18:48:33', 1),
(16, 3, 4, '2026-01-30 19:00:01', 1),
(17, 6, 6, '2026-01-31 06:37:44', 1),
(18, 6, 7, '2026-01-31 17:31:30', 1),
(19, 2, 7, '2026-01-31 17:33:08', 1),
(20, 6, 8, '2026-01-31 19:06:56', 1),
(21, 6, 10, '2026-01-31 21:58:09', 0),
(22, 9, 10, '2026-02-01 06:51:46', 0),
(23, 6, 9, '2026-02-01 07:35:53', 1);

-- --------------------------------------------------------

--
-- Table structure for table `lessons`
--

CREATE TABLE `lessons` (
  `id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `content_type` enum('text','video','pdf') DEFAULT 'text',
  `content_url` text,
  `order_num` int(11) DEFAULT '1',
  `has_playground` tinyint(1) DEFAULT '0',
  `playground_type` enum('html','js','python') DEFAULT NULL,
  `max_score` int(11) NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `lessons`
--

INSERT INTO `lessons` (`id`, `course_id`, `title`, `content_type`, `content_url`, `order_num`, `has_playground`, `playground_type`, `max_score`) VALUES
(1, 1, 'VARIABLE', 'pdf', 'uploads/lesson_1768463972_a71cb7b638990e4c.pdf', 1, 0, NULL, 0),
(2, 2, 'Variable', 'text', 'This is to certify that this Students’ Industrial Work Experience Scheme (SIWES) report titled “Yogurt Production and Liquid Soap at Technology Incubation Centre (TIC), Birnin Kebbi” was carried out and written by SUNDAY NDUBUEZE MMESOMA  with Admission Number 2210201053, of the Department of Pure and Industrial Chemistry, Kebbi State University of Science and Technology, Aliero. The report has been read, supervised, and approved as meeting the requirements for the award of Bachelor of Science (B.Sc.) degree.', 1, 0, NULL, 0),
(3, 2, 'Functions', 'text', '<?php\r\nrequire \'../config.php\';\r\nrequireLogin();\r\n\r\n// Verify instructor role\r\n$user = currentUser($pdo);\r\nif (!$user || $user[\'role\'] !== \'instructor\') {\r\n    header(\"Location: ../login.php\");\r\n    exit;\r\n}\r\n\r\n// Validate course ID\r\n$course_id = filter_input(INPUT_GET, \'course\', FILTER_VALIDATE_INT);\r\nif (!$course_id) {\r\n    $_SESSION[\'msg\'] = \"Course not specified.\";\r\n    header(\"Location: dashboard.php\");\r\n    exit;\r\n}\r\n\r\n// Verify instructor owns this course\r\n$stmt = $pdo->prepare(\"SELECT title FROM courses WHERE id = ? AND instructor_id = ?\");\r\n$stmt->execute([$course_id, $user[\'id\']]);\r\n$course = $stmt->fetch();\r\n\r\nif (!$course) {\r\n    $_SESSION[\'msg\'] = \"You don\'t have permission to manage this course.\";\r\n    header(\"Location: dashboard.php\");\r\n    exit;\r\n}\r\n\r\n$msg = \'\';\r\n$error = \'\';\r\n\r\n// Handle lesson submission\r\nif ($_SERVER[\'REQUEST_METHOD\'] === \'POST\') {\r\n    $title = trim($_POST[\'title\'] ?? \'\');\r\n    $content_type = $_POST[\'content_type\'] ?? \'text\';\r\n    $order_num = max(1, (int)($_POST[\'order_num\'] ?? 1));\r\n    $content_url = \'\';\r\n\r\n    // Validate title\r\n    if (empty($title)) {\r\n        $error = \"Lesson title is required.\";\r\n    } else {\r\n        if ($content_type === \'text\') {\r\n            // Text content\r\n            $content_url = trim($_POST[\'text_content\'] ?? \'\');\r\n        } elseif ($content_type === \'video\') {\r\n            // YouTube URL validation\r\n            $url = trim($_POST[\'video_url\'] ?? \'\');\r\n            if (empty($url)) {\r\n                $error = \"Please provide a YouTube URL.\";\r\n            } else {\r\n                // Basic YouTube URL check\r\n                if (!preg_match(\'%(?:youtube\\.com|youtu\\.be)%\', $url)) {\r\n                    $error = \"Only YouTube URLs are supported (e.g., https://youtube.com/watch?v=...).\";\r\n                } else {\r\n                    $content_url = $url;\r\n                }\r\n            }\r\n        } elseif ($content_type === \'pdf\') {\r\n            // PDF upload\r\n            if (empty($_FILES[\'pdf_file\'][\'name\'])) {\r\n                $error = \"Please select a PDF file to upload.\";\r\n            } else {\r\n                $file = $_FILES[\'pdf_file\'];\r\n                \r\n                // Check for upload errors\r\n                if ($file[\'error\'] !== UPLOAD_ERR_OK) {\r\n                    $upload_errors = [\r\n                        UPLOAD_ERR_INI_SIZE => \'File too large (exceeds PHP upload limit).\',\r\n                        UPLOAD_ERR_FORM_SIZE => \'File too large (exceeds form limit).\',\r\n                        UPLOAD_ERR_PARTIAL => \'File partially uploaded.\',\r\n                        UPLOAD_ERR_NO_FILE => \'No file selected.\',\r\n                        UPLOAD_ERR_NO_TMP_DIR => \'Missing temporary folder.\',\r\n                        UPLOAD_ERR_CANT_WRITE => \'Failed to write file to disk.\',\r\n                        UPLOAD_ERR_EXTENSION => \'File upload stopped by extension.\'\r\n                    ];\r\n                    $error = \"Upload failed: \" . ($upload_errors[$file[\'error\']] ?? \'Unknown error.\');\r\n                } \r\n                // Validate file type\r\n                elseif ($file[\'type\'] !== \'application/pdf\') {\r\n                    $error = \"Only PDF files are allowed. Please upload a .pdf file.\";\r\n                } \r\n                // Validate file size (20MB)\r\n                elseif ($file[\'size\'] > 20 * 1024 * 1024) {\r\n                    $error = \"File too large. Maximum size: 20MB.\";\r\n                } else {\r\n                    // Ensure uploads directory exists\r\n                    $uploadDir = \'../uploads/\';\r\n                    if (!is_dir($uploadDir)) {\r\n                        if (!mkdir($uploadDir, 0755, true)) {\r\n                            $error = \"Failed to create \'uploads\' folder. Check directory permissions.\";\r\n                        }\r\n                    }\r\n                    \r\n                    if (!$error) {\r\n                        // Generate unique filename\r\n                        $ext = pathinfo($file[\'name\'], PATHINFO_EXTENSION);\r\n                        $filename = \'lesson_\' . time() . \'_\' . bin2hex(random_bytes(8)) . \'.\' . $ext;\r\n                        $targetPath = $uploadDir . $filename;\r\n                        \r\n                        // Move uploaded file\r\n                        if (move_uploaded_file($file[\'tmp_name\'], $targetPath)) {\r\n                            $content_url = \'uploads/\' . $filename;\r\n                        } else {\r\n                            $error = \"Failed to save file. Check that the \'uploads\' folder is writable.\";\r\n                        }\r\n                    }\r\n                }\r\n            }\r\n        }\r\n\r\n        // Save to database if no errors\r\n        if (!$error) {\r\n            try {\r\n                $stmt = $pdo->prepare(\"\r\n                    INSERT INTO lessons (course_id, title, content_type, content_url, order_num)\r\n                    VALUES (?, ?, ?, ?, ?)\r\n                \");\r\n                $stmt->execute([$course_id, $title, $content_type, $content_url, $order_num]);\r\n                $msg = \"Lesson added successfully!\";\r\n                // Clear POST data to reset form\r\n                $_POST = [];\r\n            } catch (PDOException $e) {\r\n                $error = \"Database error: Unable to save lesson. Please try again.\";\r\n                error_log(\"Lesson DB Error: \" . $e->getMessage());\r\n            }\r\n        }\r\n    }\r\n}\r\n\r\n// Fetch existing lessons\r\n$lessonsStmt = $pdo->prepare(\"SELECT * FROM lessons WHERE course_id = ? ORDER BY order_num, id\");\r\n$lessonsStmt->execute([$course_id]);\r\n$lessons = $lessonsStmt->fetchAll(PDO::FETCH_ASSOC);\r\n?>\r\n<!DOCTYPE html>\r\n<html lang=\"en\">\r\n<head>\r\n  <meta charset=\"UTF-8\" />\r\n  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\r\n  <title>Manage Lessons • <?= htmlspecialchars($course[\'title\']) ?></title>\r\n  <link rel=\"stylesheet\" href=\"https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css\" />\r\n  <style>\r\n    :root {\r\n      --primary: #4361ee;\r\n      --primary-dark: #3a56d4;\r\n      --success: #06d6a0;\r\n      --danger: #ef476f;\r\n      --light: #f8f9fa;\r\n      --dark: #212529;\r\n      --gray: #6c757d;\r\n      --border: #dee2e6;\r\n      --radius: 12px;\r\n      --shadow: 0 6px 16px rgba(0,0,0,0.08);\r\n    }\r\n\r\n    * { margin: 0; padding: 0; box-sizing: border-box; }\r\n    body {\r\n      font-family: \'Segoe UI\', system-ui, sans-serif;\r\n      background-color: #f5f7ff;\r\n      color: var(--dark);\r\n      padding-top: 60px;\r\n    }\r\n\r\n    .navbar {\r\n      position: fixed;\r\n      top: 0;\r\n      left: 0;\r\n      right: 0;\r\n      height: 60px;\r\n      background: white;\r\n      box-shadow: 0 2px 10px rgba(0,0,0,0.08);\r\n      display: flex;\r\n      align-items: center;\r\n      padding: 0 2rem;\r\n      z-index: 100;\r\n    }\r\n    .navbar-brand {\r\n      font-size: 1.3rem;\r\n      font-weight: 800;\r\n      color: var(--primary);\r\n      text-decoration: none;\r\n      display: flex;\r\n      align-items: center;\r\n      gap: 8px;\r\n    }\r\n    .container {\r\n      max-width: 900px;\r\n      margin: 0 auto;\r\n      padding: 2rem;\r\n    }\r\n    .page-header {\r\n      margin-bottom: 2rem;\r\n    }\r\n    .page-header h1 {\r\n      font-size: 1.8rem;\r\n      margin-bottom: 0.5rem;\r\n    }\r\n    .breadcrumb {\r\n      color: var(--gray);\r\n      margin-bottom: 1.5rem;\r\n    }\r\n    .breadcrumb a {\r\n      color: var(--primary);\r\n      text-decoration: none;\r\n    }\r\n\r\n    .alert {\r\n      padding: 1rem;\r\n      border-radius: 8px;\r\n      margin-bottom: 1.5rem;\r\n      font-weight: 600;\r\n    }\r\n    .alert-success {\r\n      background: #e8f5f0;\r\n      color: #047a5f;\r\n      border-left: 4px solid var(--success);\r\n    }\r\n    .alert-danger {\r\n      background: #fdf2f5;\r\n      color: #c2255c;\r\n      border-left: 4px solid var(--danger);\r\n    }\r\n\r\n    .form-group {\r\n      margin-bottom: 1.5rem;\r\n    }\r\n    label {\r\n      display: block;\r\n      margin-bottom: 0.5rem;\r\n      font-weight: 600;\r\n    }\r\n    input, textarea, select {\r\n      width: 100%;\r\n      padding: 0.75rem;\r\n      border: 1px solid var(--border);\r\n      border-radius: 8px;\r\n      font-size: 1rem;\r\n    }\r\n    input:focus, textarea:focus, select:focus {\r\n      outline: none;\r\n      border-color: var(--primary);\r\n    }\r\n    .btn {\r\n      display: inline-block;\r\n      padding: 0.75rem 1.5rem;\r\n      background: var(--primary);\r\n      color: white;\r\n      border: none;\r\n      border-radius: 8px;\r\n      font-weight: 600;\r\n      cursor: pointer;\r\n      text-decoration: none;\r\n    }\r\n    .btn:hover {\r\n      background: var(--primary-dark);\r\n    }\r\n\r\n    .lessons-list {\r\n      margin-top: 2.5rem;\r\n    }\r\n    .lesson-card {\r\n      background: white;\r\n      padding: 1.25rem;\r\n      border-radius: var(--radius);\r\n      margin-bottom: 1rem;\r\n      box-shadow: 0 2px 8px rgba(0,0,0,0.05);\r\n    }\r\n    .lesson-header {\r\n      display: flex;\r\n      align-items: center;\r\n      gap: 12px;\r\n      margin-bottom: 0.5rem;\r\n    }\r\n    .lesson-icon {\r\n      width: 36px;\r\n      height: 36px;\r\n      background: var(--light);\r\n      border-radius: 8px;\r\n      display: flex;\r\n      align-items: center;\r\n      justify-content: center;\r\n      color: var(--primary);\r\n    }\r\n    .lesson-title {\r\n      font-weight: 700;\r\n      font-size: 1.1rem;\r\n      color: var(--dark);\r\n    }\r\n    .lesson-meta {\r\n      display: flex;\r\n      gap: 1.5rem;\r\n      color: var(--gray);\r\n      font-size: 0.9rem;\r\n      margin: 0.5rem 0;\r\n    }\r\n    .lesson-content-preview {\r\n      color: var(--gray);\r\n      font-size: 0.95rem;\r\n      margin: 0.5rem 0;\r\n      max-width: 500px;\r\n    }\r\n\r\n    @media (max-width: 600px) {\r\n      .navbar { padding: 0 1rem; }\r\n      .container { padding: 1.5rem; }\r\n    }\r\n  </style>\r\n</head>\r\n<body>\r\n\r\n  <nav class=\"navbar\">\r\n    <a href=\"../public/index.php\" class=\"navbar-brand\">\r\n      <i class=\"fas fa-graduation-cap\"></i> LearnNG\r\n    </a>\r\n  </nav>\r\n\r\n  <div class=\"container\">\r\n    <div class=\"breadcrumb\">\r\n      <a href=\"dashboard.php\">Dashboard</a> > \r\n      Manage Lessons\r\n    </div>\r\n\r\n    <div class=\"page-header\">\r\n      <h1><i class=\"fas fa-chalkboard\"></i> Manage Lessons</h1>\r\n      <p>For course: <strong><?= htmlspecialchars($course[\'title\']) ?></strong></p>\r\n    </div>\r\n\r\n    <?php if ($msg): ?>\r\n      <div class=\"alert alert-success\"><?= htmlspecialchars($msg) ?></div>\r\n    <?php endif; ?>\r\n    <?php if ($error): ?>\r\n      <div class=\"alert alert-danger\"><?= htmlspecialchars($error) ?></div>\r\n    <?php endif; ?>\r\n\r\n    <!-- Add Lesson Form -->\r\n    <form method=\"post\" enctype=\"multipart/form-data\">\r\n      <div class=\"form-group\">\r\n        <label for=\"title\">Lesson Title *</label>\r\n        <input \r\n          type=\"text\" \r\n          id=\"title\" \r\n          name=\"title\" \r\n          value=\"<?= htmlspecialchars($_POST[\'title\'] ?? \'\') ?>\" \r\n          required\r\n        >\r\n      </div>\r\n\r\n      <div class=\"form-group\">\r\n        <label for=\"content_type\">Content Type *</label>\r\n        <select \r\n          id=\"content_type\" \r\n          name=\"content_type\" \r\n          onchange=\"toggleContentFields()\"\r\n          required\r\n        >\r\n          <option value=\"text\" <?= (($_POST[\'content_type\'] ?? \'text\') === \'text\') ? \'selected\' : \'\' ?>>Text</option>\r\n          <option value=\"video\" <?= (($_POST[\'content_type\'] ?? \'\') === \'video\') ? \'selected\' : \'\' ?>>YouTube Video</option>\r\n          <option value=\"pdf\" <?= (($_POST[\'content_type\'] ?? \'\') === \'pdf\') ? \'selected\' : \'\' ?>>PDF Document</option>\r\n        </select>\r\n      </div>\r\n\r\n      <!-- Text Content -->\r\n      <div class=\"form-group\" id=\"text_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'text\') !== \'text\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>Lesson Content (Text)</label>\r\n        <textarea \r\n          name=\"text_content\" \r\n          rows=\"6\"\r\n          placeholder=\"Enter your lesson content...\"\r\n        ><?= htmlspecialchars($_POST[\'text_content\'] ?? \'\') ?></textarea>\r\n      </div>\r\n\r\n      <!-- Video URL -->\r\n      <div class=\"form-group\" id=\"video_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'\') !== \'video\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>YouTube URL *</label>\r\n        <input \r\n          type=\"url\" \r\n          name=\"video_url\" \r\n          placeholder=\"https://www.youtube.com/watch?v=...\"\r\n          value=\"<?= htmlspecialchars($_POST[\'video_url\'] ?? \'\') ?>\"\r\n        >\r\n        <small style=\"color:var(--gray); display:block; margin-top:0.25rem;\">\r\n          Paste the full YouTube watch URL (e.g., https://youtube.com/watch?v=...)\r\n        </small>\r\n      </div>\r\n\r\n      <!-- PDF Upload -->\r\n      <div class=\"form-group\" id=\"pdf_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'\') !== \'pdf\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>Upload PDF *</label>\r\n        <input \r\n          type=\"file\" \r\n          name=\"pdf_file\" \r\n          accept=\".pdf\"\r\n        >\r\n        <small style=\"color:var(--gray); display:block; margin-top:0.25rem;\">\r\n          Max size: 20MB | PDF only\r\n        </small>\r\n      </div>\r\n\r\n      <div class=\"form-group\">\r\n        <label for=\"order_num\">Order Number</label>\r\n        <input \r\n          type=\"number\" \r\n          id=\"order_num\" \r\n          name=\"order_num\" \r\n          value=\"<?= (int)($_POST[\'order_num\'] ?? 1) ?>\" \r\n          min=\"1\"\r\n        >\r\n        <small style=\"color:var(--gray);\">\r\n          Lessons are sorted by this number (lowest first)\r\n        </small>\r\n      </div>\r\n\r\n      <button type=\"submit\" class=\"btn\">\r\n        <i class=\"fas fa-plus-circle\"></i> Add Lesson\r\n      </button>\r\n    </form>\r\n\r\n    <!-- Existing Lessons -->\r\n    <div class=\"lessons-list\">\r\n      <h2>Existing Lessons (<?= count($lessons) ?>)</h2>\r\n      <?php if ($lessons): ?>\r\n        <?php foreach ($lessons as $lesson): ?>\r\n          <div class=\"lesson-card\">\r\n            <div class=\"lesson-header\">\r\n              <div class=\"lesson-icon\">\r\n                <?php\r\n                switch ($lesson[\'content_type\']) {\r\n                    case \'video\': echo \'<i class=\"fas fa-video\"></i>\'; break;\r\n                    case \'pdf\':   echo \'<i class=\"fas fa-file-pdf\"></i>\'; break;\r\n                    default:      echo \'<i class=\"fas fa-font\"></i>\'; break;\r\n                }\r\n                ?>\r\n              </div>\r\n              <div class=\"lesson-title\"><?= htmlspecialchars($lesson[\'title\']) ?></div>\r\n            </div>\r\n            <div class=\"lesson-meta\">\r\n              <span><?= ucfirst($lesson[\'content_type\']) ?> Lesson</span>\r\n              <span>Order: <?= $lesson[\'order_num\'] ?></span>\r\n            </div>\r\n            <div class=\"lesson-content-preview\">\r\n              <?php if ($lesson[\'content_type\'] === \'text\'): ?>\r\n                <?= nl2br(htmlspecialchars(substr($lesson[\'content_url\'], 0, 120))) ?>...\r\n              <?php elseif ($lesson[\'content_type\'] === \'video\'): ?>\r\n                YouTube: <?= htmlspecialchars(parse_url($lesson[\'content_url\'], PHP_URL_HOST) ?? \'youtube.com\') ?>\r\n              <?php else: ?>\r\n                PDF: <?= htmlspecialchars(basename($lesson[\'content_url\'])) ?>\r\n              <?php endif; ?>\r\n            </div>\r\n          </div>\r\n        <?php endforeach; ?>\r\n      <?php else: ?>\r\n        <p>No lessons added yet. Start by creating your first lesson above.</p>\r\n      <?php endif; ?>\r\n    </div>\r\n  </div>\r\n\r\n  <script>\r\n    function toggleContentFields() {\r\n      const type = document.getElementById(\'content_type\').value;\r\n      document.getElementById(\'text_field\').style.display = type === \'text\' ? \'block\' : \'none\';\r\n      document.getElementById(\'video_field\').style.display = type === \'video\' ? \'block\' : \'none\';\r\n      document.getElementById(\'pdf_field\').style.display = type === \'pdf\' ? \'block\' : \'none\';\r\n    }\r\n\r\n    // Initialize on page load\r\n    document.addEventListener(\'DOMContentLoaded\', toggleContentFields);\r\n  </script>\r\n</body>\r\n</html>', 1, 0, NULL, 0),
(4, 2, 'Class', 'text', '<?php\r\nrequire \'../config.php\';\r\nrequireLogin();\r\n\r\n// Verify instructor role\r\n$user = currentUser($pdo);\r\nif (!$user || $user[\'role\'] !== \'instructor\') {\r\n    header(\"Location: ../login.php\");\r\n    exit;\r\n}\r\n\r\n// Validate course ID\r\n$course_id = filter_input(INPUT_GET, \'course\', FILTER_VALIDATE_INT);\r\nif (!$course_id) {\r\n    $_SESSION[\'msg\'] = \"Course not specified.\";\r\n    header(\"Location: dashboard.php\");\r\n    exit;\r\n}\r\n\r\n// Verify instructor owns this course\r\n$stmt = $pdo->prepare(\"SELECT title FROM courses WHERE id = ? AND instructor_id = ?\");\r\n$stmt->execute([$course_id, $user[\'id\']]);\r\n$course = $stmt->fetch();\r\n\r\nif (!$course) {\r\n    $_SESSION[\'msg\'] = \"You don\'t have permission to manage this course.\";\r\n    header(\"Location: dashboard.php\");\r\n    exit;\r\n}\r\n\r\n$msg = \'\';\r\n$error = \'\';\r\n\r\n// Handle lesson submission\r\nif ($_SERVER[\'REQUEST_METHOD\'] === \'POST\') {\r\n    $title = trim($_POST[\'title\'] ?? \'\');\r\n    $content_type = $_POST[\'content_type\'] ?? \'text\';\r\n    $order_num = max(1, (int)($_POST[\'order_num\'] ?? 1));\r\n    $content_url = \'\';\r\n\r\n    // Validate title\r\n    if (empty($title)) {\r\n        $error = \"Lesson title is required.\";\r\n    } else {\r\n        if ($content_type === \'text\') {\r\n            // Text content\r\n            $content_url = trim($_POST[\'text_content\'] ?? \'\');\r\n        } elseif ($content_type === \'video\') {\r\n            // YouTube URL validation\r\n            $url = trim($_POST[\'video_url\'] ?? \'\');\r\n            if (empty($url)) {\r\n                $error = \"Please provide a YouTube URL.\";\r\n            } else {\r\n                // Basic YouTube URL check\r\n                if (!preg_match(\'%(?:youtube\\.com|youtu\\.be)%\', $url)) {\r\n                    $error = \"Only YouTube URLs are supported (e.g., https://youtube.com/watch?v=...).\";\r\n                } else {\r\n                    $content_url = $url;\r\n                }\r\n            }\r\n        } elseif ($content_type === \'pdf\') {\r\n            // PDF upload\r\n            if (empty($_FILES[\'pdf_file\'][\'name\'])) {\r\n                $error = \"Please select a PDF file to upload.\";\r\n            } else {\r\n                $file = $_FILES[\'pdf_file\'];\r\n                \r\n                // Check for upload errors\r\n                if ($file[\'error\'] !== UPLOAD_ERR_OK) {\r\n                    $upload_errors = [\r\n                        UPLOAD_ERR_INI_SIZE => \'File too large (exceeds PHP upload limit).\',\r\n                        UPLOAD_ERR_FORM_SIZE => \'File too large (exceeds form limit).\',\r\n                        UPLOAD_ERR_PARTIAL => \'File partially uploaded.\',\r\n                        UPLOAD_ERR_NO_FILE => \'No file selected.\',\r\n                        UPLOAD_ERR_NO_TMP_DIR => \'Missing temporary folder.\',\r\n                        UPLOAD_ERR_CANT_WRITE => \'Failed to write file to disk.\',\r\n                        UPLOAD_ERR_EXTENSION => \'File upload stopped by extension.\'\r\n                    ];\r\n                    $error = \"Upload failed: \" . ($upload_errors[$file[\'error\']] ?? \'Unknown error.\');\r\n                } \r\n                // Validate file type\r\n                elseif ($file[\'type\'] !== \'application/pdf\') {\r\n                    $error = \"Only PDF files are allowed. Please upload a .pdf file.\";\r\n                } \r\n                // Validate file size (20MB)\r\n                elseif ($file[\'size\'] > 20 * 1024 * 1024) {\r\n                    $error = \"File too large. Maximum size: 20MB.\";\r\n                } else {\r\n                    // Ensure uploads directory exists\r\n                    $uploadDir = \'../uploads/\';\r\n                    if (!is_dir($uploadDir)) {\r\n                        if (!mkdir($uploadDir, 0755, true)) {\r\n                            $error = \"Failed to create \'uploads\' folder. Check directory permissions.\";\r\n                        }\r\n                    }\r\n                    \r\n                    if (!$error) {\r\n                        // Generate unique filename\r\n                        $ext = pathinfo($file[\'name\'], PATHINFO_EXTENSION);\r\n                        $filename = \'lesson_\' . time() . \'_\' . bin2hex(random_bytes(8)) . \'.\' . $ext;\r\n                        $targetPath = $uploadDir . $filename;\r\n                        \r\n                        // Move uploaded file\r\n                        if (move_uploaded_file($file[\'tmp_name\'], $targetPath)) {\r\n                            $content_url = \'uploads/\' . $filename;\r\n                        } else {\r\n                            $error = \"Failed to save file. Check that the \'uploads\' folder is writable.\";\r\n                        }\r\n                    }\r\n                }\r\n            }\r\n        }\r\n\r\n        // Save to database if no errors\r\n        if (!$error) {\r\n            try {\r\n                $stmt = $pdo->prepare(\"\r\n                    INSERT INTO lessons (course_id, title, content_type, content_url, order_num)\r\n                    VALUES (?, ?, ?, ?, ?)\r\n                \");\r\n                $stmt->execute([$course_id, $title, $content_type, $content_url, $order_num]);\r\n                $msg = \"Lesson added successfully!\";\r\n                // Clear POST data to reset form\r\n                $_POST = [];\r\n            } catch (PDOException $e) {\r\n                $error = \"Database error: Unable to save lesson. Please try again.\";\r\n                error_log(\"Lesson DB Error: \" . $e->getMessage());\r\n            }\r\n        }\r\n    }\r\n}\r\n\r\n// Fetch existing lessons\r\n$lessonsStmt = $pdo->prepare(\"SELECT * FROM lessons WHERE course_id = ? ORDER BY order_num, id\");\r\n$lessonsStmt->execute([$course_id]);\r\n$lessons = $lessonsStmt->fetchAll(PDO::FETCH_ASSOC);\r\n?>\r\n<!DOCTYPE html>\r\n<html lang=\"en\">\r\n<head>\r\n  <meta charset=\"UTF-8\" />\r\n  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\r\n  <title>Manage Lessons • <?= htmlspecialchars($course[\'title\']) ?></title>\r\n  <link rel=\"stylesheet\" href=\"https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css\" />\r\n  <style>\r\n    :root {\r\n      --primary: #4361ee;\r\n      --primary-dark: #3a56d4;\r\n      --success: #06d6a0;\r\n      --danger: #ef476f;\r\n      --light: #f8f9fa;\r\n      --dark: #212529;\r\n      --gray: #6c757d;\r\n      --border: #dee2e6;\r\n      --radius: 12px;\r\n      --shadow: 0 6px 16px rgba(0,0,0,0.08);\r\n    }\r\n\r\n    * { margin: 0; padding: 0; box-sizing: border-box; }\r\n    body {\r\n      font-family: \'Segoe UI\', system-ui, sans-serif;\r\n      background-color: #f5f7ff;\r\n      color: var(--dark);\r\n      padding-top: 60px;\r\n    }\r\n\r\n    .navbar {\r\n      position: fixed;\r\n      top: 0;\r\n      left: 0;\r\n      right: 0;\r\n      height: 60px;\r\n      background: white;\r\n      box-shadow: 0 2px 10px rgba(0,0,0,0.08);\r\n      display: flex;\r\n      align-items: center;\r\n      padding: 0 2rem;\r\n      z-index: 100;\r\n    }\r\n    .navbar-brand {\r\n      font-size: 1.3rem;\r\n      font-weight: 800;\r\n      color: var(--primary);\r\n      text-decoration: none;\r\n      display: flex;\r\n      align-items: center;\r\n      gap: 8px;\r\n    }\r\n    .container {\r\n      max-width: 900px;\r\n      margin: 0 auto;\r\n      padding: 2rem;\r\n    }\r\n    .page-header {\r\n      margin-bottom: 2rem;\r\n    }\r\n    .page-header h1 {\r\n      font-size: 1.8rem;\r\n      margin-bottom: 0.5rem;\r\n    }\r\n    .breadcrumb {\r\n      color: var(--gray);\r\n      margin-bottom: 1.5rem;\r\n    }\r\n    .breadcrumb a {\r\n      color: var(--primary);\r\n      text-decoration: none;\r\n    }\r\n\r\n    .alert {\r\n      padding: 1rem;\r\n      border-radius: 8px;\r\n      margin-bottom: 1.5rem;\r\n      font-weight: 600;\r\n    }\r\n    .alert-success {\r\n      background: #e8f5f0;\r\n      color: #047a5f;\r\n      border-left: 4px solid var(--success);\r\n    }\r\n    .alert-danger {\r\n      background: #fdf2f5;\r\n      color: #c2255c;\r\n      border-left: 4px solid var(--danger);\r\n    }\r\n\r\n    .form-group {\r\n      margin-bottom: 1.5rem;\r\n    }\r\n    label {\r\n      display: block;\r\n      margin-bottom: 0.5rem;\r\n      font-weight: 600;\r\n    }\r\n    input, textarea, select {\r\n      width: 100%;\r\n      padding: 0.75rem;\r\n      border: 1px solid var(--border);\r\n      border-radius: 8px;\r\n      font-size: 1rem;\r\n    }\r\n    input:focus, textarea:focus, select:focus {\r\n      outline: none;\r\n      border-color: var(--primary);\r\n    }\r\n    .btn {\r\n      display: inline-block;\r\n      padding: 0.75rem 1.5rem;\r\n      background: var(--primary);\r\n      color: white;\r\n      border: none;\r\n      border-radius: 8px;\r\n      font-weight: 600;\r\n      cursor: pointer;\r\n      text-decoration: none;\r\n    }\r\n    .btn:hover {\r\n      background: var(--primary-dark);\r\n    }\r\n\r\n    .lessons-list {\r\n      margin-top: 2.5rem;\r\n    }\r\n    .lesson-card {\r\n      background: white;\r\n      padding: 1.25rem;\r\n      border-radius: var(--radius);\r\n      margin-bottom: 1rem;\r\n      box-shadow: 0 2px 8px rgba(0,0,0,0.05);\r\n    }\r\n    .lesson-header {\r\n      display: flex;\r\n      align-items: center;\r\n      gap: 12px;\r\n      margin-bottom: 0.5rem;\r\n    }\r\n    .lesson-icon {\r\n      width: 36px;\r\n      height: 36px;\r\n      background: var(--light);\r\n      border-radius: 8px;\r\n      display: flex;\r\n      align-items: center;\r\n      justify-content: center;\r\n      color: var(--primary);\r\n    }\r\n    .lesson-title {\r\n      font-weight: 700;\r\n      font-size: 1.1rem;\r\n      color: var(--dark);\r\n    }\r\n    .lesson-meta {\r\n      display: flex;\r\n      gap: 1.5rem;\r\n      color: var(--gray);\r\n      font-size: 0.9rem;\r\n      margin: 0.5rem 0;\r\n    }\r\n    .lesson-content-preview {\r\n      color: var(--gray);\r\n      font-size: 0.95rem;\r\n      margin: 0.5rem 0;\r\n      max-width: 500px;\r\n    }\r\n\r\n    @media (max-width: 600px) {\r\n      .navbar { padding: 0 1rem; }\r\n      .container { padding: 1.5rem; }\r\n    }\r\n  </style>\r\n</head>\r\n<body>\r\n\r\n  <nav class=\"navbar\">\r\n    <a href=\"../public/index.php\" class=\"navbar-brand\">\r\n      <i class=\"fas fa-graduation-cap\"></i> LearnNG\r\n    </a>\r\n  </nav>\r\n\r\n  <div class=\"container\">\r\n    <div class=\"breadcrumb\">\r\n      <a href=\"dashboard.php\">Dashboard</a> > \r\n      Manage Lessons\r\n    </div>\r\n\r\n    <div class=\"page-header\">\r\n      <h1><i class=\"fas fa-chalkboard\"></i> Manage Lessons</h1>\r\n      <p>For course: <strong><?= htmlspecialchars($course[\'title\']) ?></strong></p>\r\n    </div>\r\n\r\n    <?php if ($msg): ?>\r\n      <div class=\"alert alert-success\"><?= htmlspecialchars($msg) ?></div>\r\n    <?php endif; ?>\r\n    <?php if ($error): ?>\r\n      <div class=\"alert alert-danger\"><?= htmlspecialchars($error) ?></div>\r\n    <?php endif; ?>\r\n\r\n    <!-- Add Lesson Form -->\r\n    <form method=\"post\" enctype=\"multipart/form-data\">\r\n      <div class=\"form-group\">\r\n        <label for=\"title\">Lesson Title *</label>\r\n        <input \r\n          type=\"text\" \r\n          id=\"title\" \r\n          name=\"title\" \r\n          value=\"<?= htmlspecialchars($_POST[\'title\'] ?? \'\') ?>\" \r\n          required\r\n        >\r\n      </div>\r\n\r\n      <div class=\"form-group\">\r\n        <label for=\"content_type\">Content Type *</label>\r\n        <select \r\n          id=\"content_type\" \r\n          name=\"content_type\" \r\n          onchange=\"toggleContentFields()\"\r\n          required\r\n        >\r\n          <option value=\"text\" <?= (($_POST[\'content_type\'] ?? \'text\') === \'text\') ? \'selected\' : \'\' ?>>Text</option>\r\n          <option value=\"video\" <?= (($_POST[\'content_type\'] ?? \'\') === \'video\') ? \'selected\' : \'\' ?>>YouTube Video</option>\r\n          <option value=\"pdf\" <?= (($_POST[\'content_type\'] ?? \'\') === \'pdf\') ? \'selected\' : \'\' ?>>PDF Document</option>\r\n        </select>\r\n      </div>\r\n\r\n      <!-- Text Content -->\r\n      <div class=\"form-group\" id=\"text_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'text\') !== \'text\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>Lesson Content (Text)</label>\r\n        <textarea \r\n          name=\"text_content\" \r\n          rows=\"6\"\r\n          placeholder=\"Enter your lesson content...\"\r\n        ><?= htmlspecialchars($_POST[\'text_content\'] ?? \'\') ?></textarea>\r\n      </div>\r\n\r\n      <!-- Video URL -->\r\n      <div class=\"form-group\" id=\"video_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'\') !== \'video\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>YouTube URL *</label>\r\n        <input \r\n          type=\"url\" \r\n          name=\"video_url\" \r\n          placeholder=\"https://www.youtube.com/watch?v=...\"\r\n          value=\"<?= htmlspecialchars($_POST[\'video_url\'] ?? \'\') ?>\"\r\n        >\r\n        <small style=\"color:var(--gray); display:block; margin-top:0.25rem;\">\r\n          Paste the full YouTube watch URL (e.g., https://youtube.com/watch?v=...)\r\n        </small>\r\n      </div>\r\n\r\n      <!-- PDF Upload -->\r\n      <div class=\"form-group\" id=\"pdf_field\" style=\"<?= (($_POST[\'content_type\'] ?? \'\') !== \'pdf\') ? \'display:none;\' : \'\' ?>\">\r\n        <label>Upload PDF *</label>\r\n        <input \r\n          type=\"file\" \r\n          name=\"pdf_file\" \r\n          accept=\".pdf\"\r\n        >\r\n        <small style=\"color:var(--gray); display:block; margin-top:0.25rem;\">\r\n          Max size: 20MB | PDF only\r\n        </small>\r\n      </div>\r\n\r\n      <div class=\"form-group\">\r\n        <label for=\"order_num\">Order Number</label>\r\n        <input \r\n          type=\"number\" \r\n          id=\"order_num\" \r\n          name=\"order_num\" \r\n          value=\"<?= (int)($_POST[\'order_num\'] ?? 1) ?>\" \r\n          min=\"1\"\r\n        >\r\n        <small style=\"color:var(--gray);\">\r\n          Lessons are sorted by this number (lowest first)\r\n        </small>\r\n      </div>\r\n\r\n      <button type=\"submit\" class=\"btn\">\r\n        <i class=\"fas fa-plus-circle\"></i> Add Lesson\r\n      </button>\r\n    </form>\r\n\r\n    <!-- Existing Lessons -->\r\n    <div class=\"lessons-list\">\r\n      <h2>Existing Lessons (<?= count($lessons) ?>)</h2>\r\n      <?php if ($lessons): ?>\r\n        <?php foreach ($lessons as $lesson): ?>\r\n          <div class=\"lesson-card\">\r\n            <div class=\"lesson-header\">\r\n              <div class=\"lesson-icon\">\r\n                <?php\r\n                switch ($lesson[\'content_type\']) {\r\n                    case \'video\': echo \'<i class=\"fas fa-video\"></i>\'; break;\r\n                    case \'pdf\':   echo \'<i class=\"fas fa-file-pdf\"></i>\'; break;\r\n                    default:      echo \'<i class=\"fas fa-font\"></i>\'; break;\r\n                }\r\n                ?>\r\n              </div>\r\n              <div class=\"lesson-title\"><?= htmlspecialchars($lesson[\'title\']) ?></div>\r\n            </div>\r\n            <div class=\"lesson-meta\">\r\n              <span><?= ucfirst($lesson[\'content_type\']) ?> Lesson</span>\r\n              <span>Order: <?= $lesson[\'order_num\'] ?></span>\r\n            </div>\r\n            <div class=\"lesson-content-preview\">\r\n              <?php if ($lesson[\'content_type\'] === \'text\'): ?>\r\n                <?= nl2br(htmlspecialchars(substr($lesson[\'content_url\'], 0, 120))) ?>...\r\n              <?php elseif ($lesson[\'content_type\'] === \'video\'): ?>\r\n                YouTube: <?= htmlspecialchars(parse_url($lesson[\'content_url\'], PHP_URL_HOST) ?? \'youtube.com\') ?>\r\n              <?php else: ?>\r\n                PDF: <?= htmlspecialchars(basename($lesson[\'content_url\'])) ?>\r\n              <?php endif; ?>\r\n            </div>\r\n          </div>\r\n        <?php endforeach; ?>\r\n      <?php else: ?>\r\n        <p>No lessons added yet. Start by creating your first lesson above.</p>\r\n      <?php endif; ?>\r\n    </div>\r\n  </div>\r\n\r\n  <script>\r\n    function toggleContentFields() {\r\n      const type = document.getElementById(\'content_type\').value;\r\n      document.getElementById(\'text_field\').style.display = type === \'text\' ? \'block\' : \'none\';\r\n      document.getElementById(\'video_field\').style.display = type === \'video\' ? \'block\' : \'none\';\r\n      document.getElementById(\'pdf_field\').style.display = type === \'pdf\' ? \'block\' : \'none\';\r\n    }\r\n\r\n    // Initialize on page load\r\n    document.addEventListener(\'DOMContentLoaded\', toggleContentFields);\r\n  </script>\r\n</body>\r\n</html>', 2, 0, NULL, 0),
(5, 1, 'Data Types', 'video', 'https://youtu.be/ppsCxnNm-JI?si=Kv21fEbWNR6DsU74', 2, 0, NULL, 0),
(6, 1, 'Functions', 'video', 'https://youtu.be/zvzjaqMBEso?si=sWVV2tStgcbK1k_Q', 3, 0, NULL, 0),
(7, 1, 'Files Handler', 'video', 'https://youtu.be/BRrem1k3904?si=b0Oh5NKd0pUk70PF', 4, 0, NULL, 0),
(8, 4, 'Noun', 'pdf', 'uploads/lesson_1769725064_8f44573035b2f039.pdf', 1, 0, NULL, 0),
(9, 4, 'Pronoun', 'pdf', 'uploads/lesson_1769725107_e2d2fa0072456600.pdf', 2, 0, NULL, 0),
(10, 5, 'Fundamentals of Machine Learning and Artificial Intelligence', 'video', 'https://youtu.be/7IgVGSaQPaw?si=LBb-Xdu7L1c_zebi', 1, 0, NULL, 0),
(11, 5, 'Supervised, Unsupervised, and Reinforcement Learning techniques', 'video', 'https://youtu.be/7IgVGSaQPaw?si=LBb-Xdu7L1c_zebi', 2, 0, NULL, 0),
(12, 6, 'What is Data Science?', 'text', 'Data Science is the field that focuses on extracting knowledge and insights from data. It combines statistics, programming, and domain knowledge to solve real-world problems. Data scientists work with structured and unstructured data to discover patterns, trends, and relationships.\r\nKey Points:\r\nUses data to make decisions\r\nCombines math, programming, and business/science knowledge\r\nDrives modern technology (Netflix, banks, hospitals)', 1, 0, NULL, 0),
(13, 6, 'Data Science vs Machine Learning vs AI', 'text', 'Artificial Intelligence (AI): Making machines behave intelligently\r\nMachine Learning (ML): Teaching machines to learn from data\r\nData Science: Using data to gain insights and support decisions\r\nExample:\r\nAI = Self-driving car\r\nML = Object detection model\r\nData Science = Analyzing driving data to improve safety', 2, 0, NULL, 0),
(14, 6, 'Real-World Applications of Data Science', 'text', 'Data Science is used in:\r\nHealthcare (disease prediction)\r\nFinance (fraud detection)\r\nBusiness (sales forecasting)\r\nEducation (student performance analysis)\r\nChemistry & science (reaction analysis)', 3, 0, NULL, 0),
(15, 6, 'Data Science Workflow', 'text', '1. Problem definition\r\n2. Data collection\r\n3. Data cleaning\r\n4. Data analysis\r\n5. Modeling\r\n6. Evaluation\r\n7. Deployment', 4, 0, NULL, 0),
(16, 6, 'Python Basics for Data Analysis', 'text', 'Python is widely used in data science because it is:\r\nEasy to read\r\nPowerful\r\nRich in libraries\r\nTopics Covered:\r\nVariables\r\nData types\r\nLists & dictionaries\r\nLoops & functions', 5, 0, NULL, 0),
(17, 7, 'How the Web Works', 'text', 'The web works using a client–server model.\r\nClient: Your browser (Chrome, Firefox, etc.)\r\nServer: A computer that stores websites\r\nRequest: Browser asks for a webpage\r\nResponse: Server sends HTML, CSS, JS files\r\nKey Terms:\r\nURL – website address\r\nHTTP/HTTPS – communication protocol\r\nBrowser – displays web pages', 1, 0, NULL, 0),
(18, 7, 'Frontend vs Backend', 'text', 'Frontend: What users see (HTML, CSS, JavaScript)\r\nBackend: Logic & database (PHP, Python, Node.js)', 2, 0, NULL, 0),
(19, 8, 'Virus', 'pdf', 'uploads/lesson_1769886978_00f1b5c9983cc1ba.pdf', 1, 0, NULL, 0),
(20, 10, 'Dart', 'video', 'https://youtu.be/2wTRQqoDM1A?si=BqHZhTD5re_Hc6Ur', 1, 0, NULL, 0),
(21, 9, 'Dart', 'text', 'Thais and the use to measures are not only authorizes to', 1, 0, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `lesson_notes`
--

CREATE TABLE `lesson_notes` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `note_text` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `lesson_notes`
--

INSERT INTO `lesson_notes` (`id`, `user_id`, `lesson_id`, `note_text`, `updated_at`) VALUES
(1, 6, 13, 'This is quite funny', '2026-02-01 07:27:31'),
(2, 6, 19, '5tsggsv', '2026-02-01 08:04:27');

-- --------------------------------------------------------

--
-- Table structure for table `lesson_playground_code`
--

CREATE TABLE `lesson_playground_code` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `code_text` text,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `live_classes`
--

CREATE TABLE `live_classes` (
  `id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `instructor_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `meeting_id` varchar(100) DEFAULT NULL,
  `join_url` text,
  `host_url` text,
  `start_url` text,
  `meeting_password` varchar(50) DEFAULT NULL,
  `start_time` datetime NOT NULL,
  `duration_minutes` int(11) DEFAULT '60',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reminded` tinyint(4) DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `live_classes`
--

INSERT INTO `live_classes` (`id`, `course_id`, `instructor_id`, `title`, `description`, `meeting_id`, `join_url`, `host_url`, `start_url`, `meeting_password`, `start_time`, `duration_minutes`, `created_at`, `reminded`) VALUES
(1, 7, 7, 'Basic of web development', 'Beginners with no web development experience\r\nStudents and aspiring web developers\r\nDesigners who want to learn coding\r\nEntrepreneurs who want to build their own websites', '81992215603', NULL, NULL, NULL, 'aJa2LZ', '2026-01-31 19:46:00', 60, '2026-01-31 18:05:53', 0),
(2, 8, 5, 'Cyber', '', '81147924153', 'https://us05web.zoom.us/j/81147924153?pwd=4TldvIDPOZ9Qti4D1Q7XFaxsYFBZHw.1', 'https://us05web.zoom.us/s/81147924153?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4MTE0NzkyNDE1MyIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6IjhiM2NkOGYyMTBkZTQ4OTI4ZTgyZWFhZGNjZWM2OGY5Iiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5ODk0MDY5LCJpYXQiOjE3Njk4ODY4NjksImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.ARkcfAlmBsbQeFb2LZWMvr-Ont4_4qlH8CYw1WEcSF8', NULL, '8ypzgF', '2026-01-31 20:15:00', 60, '2026-01-31 19:14:31', 0),
(3, 8, 5, 'What is Genetic', '', '84719861835', 'https://us05web.zoom.us/j/84719861835?pwd=DUlEEg1HBnwLZZh3XkH61HbiMU70Jk.1', 'https://us05web.zoom.us/s/84719861835?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4NDcxOTg2MTgzNSIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6IjQwZjQxNjJlZTA2MDRhODNhNWRlODZlMjhiYTgxN2E2Iiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5ODk0MjQ0LCJpYXQiOjE3Njk4ODcwNDQsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.ibTzvQ037yxc2f0b_DZP2pHA3L0ovRfkhacplXiIXTo', NULL, 'iPn71e', '2026-01-31 20:17:00', 60, '2026-01-31 19:17:26', 0),
(4, 8, 5, 'What is Genetic', '', '89530544878', 'https://us05web.zoom.us/j/89530544878?pwd=QcGgSSPanzi0F426gXENaAbpFpwY0F.1', 'https://us05web.zoom.us/s/89530544878?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4OTUzMDU0NDg3OCIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6IjNlZjliZDEzMzg3OTQwYTNhNjM2NjFlOWY3NzhiNzJjIiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5ODk0MjY2LCJpYXQiOjE3Njk4ODcwNjYsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.Rj63RgXCGZFlLQsyOwTMA-mNkPQcmemiclLbu9ORh24', NULL, 'Kui55U', '2026-01-31 20:20:00', 60, '2026-01-31 19:17:48', 0),
(5, 8, 5, 'What is Genetic', '', '89100108463', 'https://us05web.zoom.us/j/89100108463?pwd=gNvbbZN1zEO5VtiaHdUCaleq2l5Gth.1', 'https://us05web.zoom.us/s/89100108463?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4OTEwMDEwODQ2MyIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6ImMxM2Y1NmVjNmQwZjRjMzE4NjI5NWYxM2U1MzI5ZjdlIiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5ODk0MzI5LCJpYXQiOjE3Njk4ODcxMjksImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.MIQYVhSwaazPv4DD7ByPVO5s1fNchmUzEc-KLU-WfkY', NULL, '0FvpWm', '2026-01-31 20:20:00', 60, '2026-01-31 19:18:51', 0),
(6, 8, 5, 'What is Genetic', '', '87668438985', 'https://us05web.zoom.us/j/87668438985?pwd=nSNd1TFaaU42adt2EFCWmjkU8grlJo.1', 'https://us05web.zoom.us/s/87668438985?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4NzY2ODQzODk4NSIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6IjY1ZjRiNWE3ODUyYzRkZDZiYzRmNjY1MzgzMzYwZmJmIiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5ODk0MzUxLCJpYXQiOjE3Njk4ODcxNTEsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.LFmBPDqUq5qSXRgqMln1W7S9jLhP7TykSNIAg4qmzFs', NULL, 'rg5T9t', '2026-01-31 20:20:00', 60, '2026-01-31 19:19:13', 0),
(7, 7, 7, 'Html basic', '', '88305842678', 'https://us05web.zoom.us/j/88305842678?pwd=WXI5NaC3aTfgRrGDu36BwLFkpUUMJT.1', 'https://us05web.zoom.us/s/88305842678?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4ODMwNTg0MjY3OCIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6ImFmMTliNDg1NGE3ZTQ3NWRhNWI5NjdiNzVkZDI3NGI1Iiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5OTAwNzgyLCJpYXQiOjE3Njk4OTM1ODIsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.hIqnwf_jmXi8cdIrrPX35Knnj5fGwVr1JwbpCLrpgbE', NULL, '3TEGu3', '2026-01-31 22:10:00', 60, '2026-01-31 21:06:24', 0),
(8, 8, 5, 'Create web page using html, css and js', '', '89842987162', 'https://us05web.zoom.us/j/89842987162?pwd=MdZgDfiZDi1nEUG3dDfJr8KW2TZblL.1', 'https://us05web.zoom.us/s/89842987162?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4OTg0Mjk4NzE2MiIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6Ijg4NWFjOTM4ZDUxODQ2YzdiNzUwZmQwNjE1YThiMjNjIiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5OTcwNDI1LCJpYXQiOjE3Njk5NjMyMjUsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.2wHU24C2JRZmEwZSmYHPhtKo-tTqgYyFI9sbFZPYyNs', NULL, 'a1HR7E', '2026-02-01 17:29:00', 60, '2026-02-01 16:27:05', 0),
(9, 8, 5, 'Virus', '', '83038269628', 'https://us05web.zoom.us/j/83038269628?pwd=4Jg155Gc3ibHMKvP80jPa39JYhTDqZ.1', 'https://us05web.zoom.us/s/83038269628?zak=eyJ0eXAiOiJKV1QiLCJzdiI6IjAwMDAwMiIsInptX3NrbSI6InptX28ybSIsImFsZyI6IkhTMjU2In0.eyJpc3MiOiJ3ZWIiLCJjbHQiOjAsIm1udW0iOiI4MzAzODI2OTYyOCIsImF1ZCI6ImNsaWVudHNtIiwidWlkIjoiSDd4S004RTFRVnVIWGxBVFpyU0xfdyIsInppZCI6ImUwMWYwYjZjM2JhYTRjODBiOTIyYWNiMTA3Y2VjMDQzIiwic2siOiIwIiwic3R5IjoxLCJ3Y2QiOiJ1czA1IiwiZXhwIjoxNzY5OTcxMzQ1LCJpYXQiOjE3Njk5NjQxNDUsImFpZCI6IkFjc3FDSFM0VEF5U0lRYW1xcFJKU0EiLCJjaWQiOiIifQ.mjC2v_KpJrxYZYziTkjZRpFicI0kyDKa9FbSFLxqYsc', NULL, '7nrER7', '2026-02-01 17:45:00', 60, '2026-02-01 16:42:25', 0);

-- --------------------------------------------------------

--
-- Table structure for table `options`
--

CREATE TABLE `options` (
  `id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `option_text` text NOT NULL,
  `is_correct` tinyint(1) DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `options`
--

INSERT INTO `options` (`id`, `question_id`, `option_text`, `is_correct`) VALUES
(1, 1, 'By declared it', 1),
(2, 1, 'By assigned it', 0),
(3, 2, 'This types of data use in python', 1),
(4, 2, 'By declared it', 0),
(5, 3, '1', 1),
(6, 3, '2', 0),
(7, 4, '2', 0),
(8, 4, '6', 1),
(9, 5, 'R', 0),
(10, 5, 'B', 1),
(11, 6, 'By declared it', 1),
(12, 6, 'This types of data use in python', 0),
(13, 7, 'A noun is a name of person, animal, place  or things.', 1),
(14, 7, 'A noun is a name of animal only', 0),
(15, 8, 'MUHAMMAD, Goats, Bida, Table', 1),
(16, 8, 'Nothing', 0),
(17, 9, 'A way to manually program computers', 0),
(18, 9, 'A branch of AI that allows systems to learn from data', 1),
(19, 9, 'A database management system', 0),
(20, 9, 'A hardware technology', 0),
(21, 10, 'Customer clustering', 0),
(22, 10, 'Market basket analysis', 0),
(23, 10, 'Spam email detection', 1),
(24, 10, 'Dimensionality reduction', 0),
(25, 11, 'Only inputs', 0),
(26, 11, 'Only outputs', 0),
(27, 11, 'Inputs and correct outputs', 1),
(28, 11, 'Random values', 0),
(29, 12, 'A way to manually program computers', 0),
(30, 12, 'A branch of AI that allows systems to learn from data', 1),
(31, 12, 'A database management system', 0),
(32, 12, 'A hardware technology', 0),
(33, 13, 'Writing computer programs', 0),
(34, 13, 'Designing websites', 0),
(35, 13, 'Extracting insights from data', 1),
(36, 13, 'Building hardware', 0),
(37, 14, 'Data Science', 0),
(38, 14, 'Artificial Intelligence', 0),
(39, 14, 'Machine Learning', 1),
(40, 14, 'Robotics', 0),
(41, 15, 'Data visualization', 0),
(42, 15, 'Making machines behave intelligently', 1),
(43, 15, 'Cleaning datasets', 0),
(44, 15, 'Writing Python scripts', 0),
(45, 16, 'VS Code', 0),
(46, 16, 'PyCharm', 0),
(47, 16, 'Jupyter Notebook', 1),
(48, 16, 'Notepad', 0),
(49, 17, 'Display websites', 0),
(50, 17, 'Store and send web files', 1),
(51, 17, 'Write code', 0),
(52, 17, 'Design pages', 0),
(53, 18, 'Python', 0),
(54, 18, 'PHP', 0),
(55, 18, 'HTML', 1),
(56, 18, 'MySQL', 0),
(57, 19, 'True', 1),
(58, 19, 'False', 0),
(59, 20, 'Vsggsg', 1),
(60, 20, 'Gsgsg', 0);

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `used` tinyint(1) DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `user_id`, `token_hash`, `expires_at`, `created_at`, `used`) VALUES
(22, 5, '10df45cfc07b43c8a4a673b8445ff701d5fbf2712984ba3a05ced18ec2d51bcb', '2026-02-01 09:05:03', '2026-02-01 08:05:03', 0),
(21, 1, 'dd52b933fbacc98bdca275ba18aedf6ffd0dcd80b15e9c76f7c83e373fb68787', '2026-02-01 09:04:53', '2026-02-01 08:04:53', 0);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) DEFAULT 'NGN',
  `payment_method` varchar(20) DEFAULT 'paystack',
  `reference` varchar(100) NOT NULL,
  `status` enum('pending','success','failed') DEFAULT 'pending',
  `metadata` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `progress`
--

CREATE TABLE `progress` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `lesson_id` int(11) NOT NULL,
  `completed` tinyint(1) DEFAULT '0',
  `completed_at` timestamp NULL DEFAULT NULL,
  `max_score` int(11) NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `progress`
--

INSERT INTO `progress` (`id`, `user_id`, `lesson_id`, `completed`, `completed_at`, `max_score`) VALUES
(1, 2, 1, 1, NULL, 0),
(2, 2, 2, 1, '2026-01-17 09:12:48', 0),
(3, 2, 3, 1, '2026-01-17 09:13:28', 0),
(4, 2, 4, 1, '2026-01-17 09:13:56', 0),
(5, 2, 5, 1, '2026-01-17 09:14:27', 0),
(6, 2, 6, 1, '2026-01-17 09:14:32', 0),
(7, 2, 7, 1, '2026-01-17 09:14:36', 0),
(8, 3, 2, 1, NULL, 0),
(9, 3, 3, 1, NULL, 0),
(10, 3, 4, 1, NULL, 0),
(11, 6, 2, 1, NULL, 0),
(12, 6, 3, 1, NULL, 0),
(13, 6, 4, 1, NULL, 0),
(14, 6, 1, 1, NULL, 0),
(15, 6, 5, 1, NULL, 0),
(16, 6, 6, 1, NULL, 0),
(17, 6, 7, 1, NULL, 0),
(18, 6, 8, 1, NULL, 0),
(19, 6, 9, 1, NULL, 0),
(20, 2, 8, 1, NULL, 0),
(21, 2, 9, 1, NULL, 0),
(22, 9, 8, 1, NULL, 0),
(23, 9, 9, 1, NULL, 0),
(24, 9, 2, 1, NULL, 0),
(25, 9, 3, 1, NULL, 0),
(26, 9, 4, 1, NULL, 0),
(27, 6, 10, 1, NULL, 0),
(28, 6, 11, 1, NULL, 0),
(29, 9, 10, 1, NULL, 0),
(30, 9, 11, 1, NULL, 0),
(31, 2, 10, 1, NULL, 0),
(32, 2, 11, 1, NULL, 0),
(33, 3, 8, 1, NULL, 0),
(34, 3, 9, 1, NULL, 0),
(35, 6, 12, 1, '2026-02-01 07:59:12', 0),
(36, 6, 13, 1, NULL, 0),
(37, 6, 14, 1, NULL, 0),
(38, 6, 15, 1, NULL, 0),
(39, 6, 16, 1, NULL, 0),
(40, 6, 17, 1, NULL, 0),
(41, 6, 18, 1, NULL, 0),
(42, 2, 17, 1, NULL, 0),
(43, 2, 18, 1, NULL, 0),
(44, 6, 19, 1, '2026-02-01 07:19:14', 0),
(45, 6, 21, 1, '2026-02-01 07:37:43', 0);

-- --------------------------------------------------------

--
-- Table structure for table `questions`
--

CREATE TABLE `questions` (
  `id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `question_text` text NOT NULL,
  `question_type` enum('multiple_choice','true_false') DEFAULT 'multiple_choice',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `questions`
--

INSERT INTO `questions` (`id`, `quiz_id`, `question_text`, `question_type`, `created_at`) VALUES
(1, 1, 'How to set variable', 'multiple_choice', '2026-01-15 10:18:33'),
(2, 2, 'What is data type?', 'multiple_choice', '2026-01-17 09:45:55'),
(3, 4, 'What', 'multiple_choice', '2026-01-17 09:54:01'),
(4, 4, 'This', 'multiple_choice', '2026-01-17 09:54:18'),
(5, 4, 'Thsvs', 'multiple_choice', '2026-01-17 09:54:35'),
(6, 5, 'Functions', 'multiple_choice', '2026-01-17 09:58:11'),
(7, 6, 'What is a Noun,', 'multiple_choice', '2026-01-29 22:27:31'),
(8, 6, 'Examples of a noun', 'multiple_choice', '2026-01-29 22:28:55'),
(9, 7, 'What is Machine Learning?', 'multiple_choice', '2026-01-30 17:51:26'),
(10, 7, 'Which of the following is an example of supervised learning?', 'multiple_choice', '2026-01-30 17:52:35'),
(11, 7, 'In supervised learning, the training data contains:', 'multiple_choice', '2026-01-30 17:53:40'),
(12, 7, 'What is Machine Learning?', 'multiple_choice', '2026-01-30 17:53:46'),
(13, 8, 'What is Data Science mainly concerned with?', 'multiple_choice', '2026-01-31 06:33:05'),
(14, 8, 'Which field focuses on teaching machines to learn from data?', 'multiple_choice', '2026-01-31 06:34:31'),
(15, 8, 'Which of the following best describes Artificial Intelligence (AI)?', 'multiple_choice', '2026-01-31 06:35:46'),
(16, 8, 'Which tool is most commonly used for interactive data analysis in Python?', 'multiple_choice', '2026-01-31 06:36:46'),
(17, 9, 'What is the role of a web server?', 'multiple_choice', '2026-01-31 17:29:52'),
(18, 9, 'Which technology is used for frontend development?', 'multiple_choice', '2026-01-31 17:30:32'),
(19, 9, 'True or False: Backend handles database and logic.', 'multiple_choice', '2026-01-31 17:31:08'),
(20, 10, 'Thhsbsv', 'multiple_choice', '2026-02-01 07:37:21');

-- --------------------------------------------------------

--
-- Table structure for table `quizzes`
--

CREATE TABLE `quizzes` (
  `id` int(11) NOT NULL,
  `course_id` int(11) NOT NULL,
  `lesson_id` int(11) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `passing_score` tinyint(4) DEFAULT '70',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `quizzes`
--

INSERT INTO `quizzes` (`id`, `course_id`, `lesson_id`, `title`, `description`, `passing_score`, `created_at`) VALUES
(1, 1, NULL, 'What is varaible', '', 70, '2026-01-15 10:16:49'),
(6, 4, NULL, 'Noun', 'Quiz on s noun', 70, '2026-01-29 22:25:51'),
(5, 2, NULL, 'Functions', '', 70, '2026-01-17 09:57:23'),
(7, 5, NULL, 'Machine Learning', 'This course provides a comprehensive introduction to Machine Learning (ML), guiding learners from core concepts to practical implementation using real-world datasets. Students will learn how machines learn from data, build predictive models, and apply machine learning techniques to solve problems across industries such as healthcare, finance, business, and science.\r\nThe course emphasizes hands-on learning with Python, covering data preprocessing, model training, evaluation, and deployment. By the end of the course, learners will have the skills to design, train, and evaluate machine learning models and integrate them into real applications.', 70, '2026-01-30 17:50:22'),
(8, 6, NULL, 'Data Science with Python – Quiz', '', 70, '2026-01-31 06:32:08'),
(9, 7, NULL, 'Web development', '', 70, '2026-01-31 17:29:00'),
(10, 9, NULL, 'Thsvsv', '', 70, '2026-02-01 07:37:11');

-- --------------------------------------------------------

--
-- Table structure for table `quiz_attempts`
--

CREATE TABLE `quiz_attempts` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `quiz_id` int(11) NOT NULL,
  `completed` tinyint(1) DEFAULT '0',
  `score` tinyint(4) NOT NULL,
  `completed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `selected_options` text,
  `max_score` int(11) NOT NULL DEFAULT '0'
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `quiz_attempts`
--

INSERT INTO `quiz_attempts` (`id`, `user_id`, `quiz_id`, `completed`, `score`, `completed_at`, `selected_options`, `max_score`) VALUES
(1, 2, 1, 1, 100, '2026-01-17 09:22:19', NULL, 0),
(2, 2, 2, 0, 100, '2026-01-17 09:46:40', NULL, 0),
(3, 2, 5, 0, 100, '2026-01-18 06:37:47', NULL, 0),
(4, 3, 5, 0, 100, '2026-01-18 11:30:11', NULL, 0),
(5, 6, 5, 0, 100, '2026-01-29 22:00:36', NULL, 0),
(6, 6, 1, 0, 100, '2026-01-29 22:10:55', NULL, 0),
(7, 2, 6, 0, 100, '2026-01-30 13:49:08', NULL, 0),
(8, 9, 6, 0, 100, '2026-01-30 14:02:35', NULL, 0),
(9, 9, 5, 0, 100, '2026-01-30 14:04:26', NULL, 0),
(10, 6, 7, 0, 75, '2026-01-30 18:31:48', NULL, 0),
(11, 9, 7, 0, 100, '2026-01-30 18:39:26', NULL, 0),
(12, 2, 7, 0, 100, '2026-01-30 18:48:54', NULL, 0),
(13, 3, 6, 0, 100, '2026-01-30 19:00:14', NULL, 0),
(14, 6, 8, 0, 100, '2026-01-31 06:39:23', NULL, 0),
(15, 6, 6, 0, 100, '2026-01-31 16:22:29', NULL, 0),
(16, 6, 9, 1, 67, '2026-01-31 17:32:18', NULL, 0),
(17, 6, 10, 1, 100, '2026-02-01 07:58:01', NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','instructor','admin') DEFAULT 'student',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `phone` varchar(20) DEFAULT NULL,
  `bio` text,
  `profile_picture` varchar(255) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `role`, `created_at`, `phone`, `bio`, `profile_picture`) VALUES
(1, 'Usman', 'kuyabe3232@gmail.com', '$2y$10$8B1x2Nn/1hHornKMzsBVI.CxoA8r/Y/CYKAI6Kb7.nzL3JWnnYuLi', 'instructor', '2026-01-15 06:56:15', NULL, NULL, NULL),
(2, 'Abdullah Ameer', 'j.doe@student.university.edu', '$2y$10$pfleO9PgVTAhONl6mcc38eftr8yIiQ.tFbSgKZC4.l5TJgwEev49K', 'student', '2026-01-15 07:02:25', '09034095385', '', NULL),
(3, 'Abdullah Ibrahim', 'abdulmuminalhajiisah49@gmail.com', '$2y$10$UHJVn8BO2LZBSEzkSJhAju9ipihpVCslTFpIyrRuc15b/5krXSike', 'student', '2026-01-17 16:58:11', NULL, NULL, NULL),
(4, 'admin', 'admin@learnng.ng', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '2026-01-17 17:15:42', NULL, NULL, NULL),
(5, 'ISAH ABDULLAHI', 'kuyabetech@gmail.com', '$2y$10$PznMCtv862xxBLisw2vMyuFPhZqucrXwMTZGqexr7r/WhSuS/y45i', 'instructor', '2026-01-18 16:24:19', NULL, NULL, NULL),
(6, 'IBRAHIM YUSUF', 'user@gmail.com', '$2y$10$CFMIl/Jacv7nTPgUS/.2PeMAIXSrWzQTn6ahSRU2NHZ16FqLwJepq', 'student', '2026-01-29 21:56:13', '09034095385', '', NULL),
(7, 'Dr. SALIM YAKUBU', 'user1@gmail.com', '$2y$10$9hjVfA0mdCVrlg3gEJKQ6O.SOAVxU1M5yJL8PBdlsoaW6QcypqGCO', 'instructor', '2026-01-29 22:15:13', NULL, NULL, NULL),
(9, 'Yakubu Abba', 'abba@gmail.com', '$2y$10$z4yTrMp4ElidcWHWFKclF.SGt.yIQjlXFceTlnXAmsm3snvJM9DJq', 'student', '2026-01-30 14:01:52', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `user_achievements`
--

CREATE TABLE `user_achievements` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `achievement_id` int(11) NOT NULL,
  `earned_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `achievements`
--
ALTER TABLE `achievements`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `certificates`
--
ALTER TABLE `certificates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_cert` (`user_id`,`course_id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `instructor_id` (`instructor_id`);

--
-- Indexes for table `course_ratings`
--
ALTER TABLE `course_ratings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_rating` (`course_id`,`student_id`),
  ADD KEY `idx_course_ratings_course_id` (`course_id`),
  ADD KEY `idx_course_ratings_student_id` (`student_id`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`,`course_id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `lessons`
--
ALTER TABLE `lessons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`);

--
-- Indexes for table `lesson_notes`
--
ALTER TABLE `lesson_notes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_note` (`user_id`,`lesson_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `lesson_playground_code`
--
ALTER TABLE `lesson_playground_code`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_lesson` (`user_id`,`lesson_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `live_classes`
--
ALTER TABLE `live_classes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `instructor_id` (`instructor_id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `start_time` (`start_time`);

--
-- Indexes for table `options`
--
ALTER TABLE `options`
  ADD PRIMARY KEY (`id`),
  ADD KEY `question_id` (`question_id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_reference` (`reference`);

--
-- Indexes for table `progress`
--
ALTER TABLE `progress`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`,`lesson_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quiz_id` (`quiz_id`);

--
-- Indexes for table `quizzes`
--
ALTER TABLE `quizzes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `course_id` (`course_id`),
  ADD KEY `lesson_id` (`lesson_id`);

--
-- Indexes for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_attempt` (`user_id`,`quiz_id`),
  ADD KEY `quiz_id` (`quiz_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `user_achievements`
--
ALTER TABLE `user_achievements`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_badge` (`user_id`,`achievement_id`),
  ADD KEY `achievement_id` (`achievement_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `achievements`
--
ALTER TABLE `achievements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `certificates`
--
ALTER TABLE `certificates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `course_ratings`
--
ALTER TABLE `course_ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `lessons`
--
ALTER TABLE `lessons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `lesson_notes`
--
ALTER TABLE `lesson_notes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `lesson_playground_code`
--
ALTER TABLE `lesson_playground_code`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `live_classes`
--
ALTER TABLE `live_classes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `options`
--
ALTER TABLE `options`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=61;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `progress`
--
ALTER TABLE `progress`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=46;

--
-- AUTO_INCREMENT for table `questions`
--
ALTER TABLE `questions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `quizzes`
--
ALTER TABLE `quizzes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `quiz_attempts`
--
ALTER TABLE `quiz_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `user_achievements`
--
ALTER TABLE `user_achievements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
