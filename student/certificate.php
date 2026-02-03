<?php
require '../config.php';
requireLogin();

$course_id = filter_input(INPUT_GET, 'course', FILTER_VALIDATE_INT);
if (!$course_id) exit;

// Verify certificate exists
$stmt = $pdo->prepare("
    SELECT c.certificate_url, co.title AS course_title, u.username
    FROM certificates c
    JOIN courses co ON c.course_id = co.id
    JOIN users u ON c.user_id = u.id
    WHERE c.user_id = ? AND c.course_id = ?
");
$stmt->execute([$_SESSION['user_id'], $course_id]);
$cert = $stmt->fetch();

if (!$cert) {
    $_SESSION['msg'] = "Certificate not found.";
    header("Location: enrolled-courses.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Certificate • <?= htmlspecialchars($cert['course_title']) ?></title>
  <style>
    body { 
      font-family: 'Georgia', serif; 
      background: white; 
      margin: 0; 
      padding: 2cm;
    }
    .certificate {
      width: 21cm;
      height: 29.7cm;
      padding: 2cm;
      text-align: center;
      border: 20px solid #gold;
      position: relative;
    }
    .header { 
      font-size: 24px; 
      color: #gold; 
      margin-bottom: 1cm; 
    }
    .title { 
      font-size: 36px; 
      font-weight: bold; 
      margin: 1cm 0; 
    }
    .body { 
      font-size: 18px; 
      line-height: 1.8; 
      margin: 1cm 0; 
    }
    .recipient { 
      font-size: 28px; 
      font-weight: bold; 
      margin: 1cm 0; 
      color: #333; 
    }
    .course { 
      font-size: 22px; 
      margin: 1cm 0; 
    }
    .date { 
      margin-top: 2cm; 
      font-style: italic; 
    }
    .seal {
      position: absolute;
      bottom: 2cm;
      right: 2cm;
      font-size: 12px;
      color: #888;
    }
    @media print {
      body { padding: 0; }
      .certificate { border: none; box-shadow: none; }
    }
  </style>
</head>
<body>
  <div class="certificate">
    <div class="header">Certificate of Achievement</div>
    <div class="title">This is to certify that</div>
    <div class="recipient"><?= htmlspecialchars($cert['username']) ?></div>
    <div class="body">has successfully completed the course</div>
    <div class="course">“<?= htmlspecialchars($cert['course_title']) ?>”</div>
    <div class="body">and demonstrated outstanding commitment to learning.</div>
    <div class="date"><?= date('F d, Y') ?></div>
    <div class="seal">Issued by LearnNG • learnng.ng</div>
  </div>

  <script>
    window.onload = function() {
      if (window.location.search.includes('print=1')) {
        window.print();
      }
    };
  </script>
</body>
</html>