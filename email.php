<?php
// email.php - Styled email template

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function sendLiveClassReminder($toEmail, $toName, $classTitle, $courseTitle, $startTime, $zoomLink) {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'your_email@gmail.com';  // Your Gmail
        $mail->Password   = 'your_app_password';     // Gmail App Password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Recipients
        $mail->setFrom('noreply@learng.ng', 'LearnNG');
        $mail->addAddress($toEmail, $toName);

        // Content
        $mail->isHTML(true);
        $mail->Subject = "🔔 Live Class Reminder: $classTitle";
        
        // Convert to WAT
        $watTime = date('M j, Y g:i A', strtotime($startTime));
        
        $mail->Body = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Live Class Reminder</title>
            <style>
                @import url("https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap");
                
                body {
                    margin: 0;
                    padding: 0;
                    background-color: #f5f7ff;
                    font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                }
                .container {
                    max-width: 650px;
                    margin: 0 auto;
                    background: white;
                    border-radius: 16px;
                    overflow: hidden;
                    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
                }
                .header {
                    background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
                    color: white;
                    padding: 30px 20px;
                    text-align: center;
                }
                .logo {
                    font-size: 24px;
                    font-weight: 800;
                    margin-bottom: 10px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    gap: 10px;
                }
                .logo i {
                    background: white;
                    color: #4361ee;
                    width: 36px;
                    height: 36px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                .content {
                    padding: 30px;
                }
                .greeting {
                    font-size: 18px;
                    margin-bottom: 20px;
                    color: #212529;
                }
                .reminder-box {
                    background: #f8f9ff;
                    border-left: 4px solid #4361ee;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 25px 0;
                }
                .class-title {
                    font-size: 20px;
                    font-weight: 700;
                    color: #212529;
                    margin-bottom: 10px;
                }
                .detail-row {
                    display: flex;
                    margin: 12px 0;
                    font-size: 15px;
                }
                .detail-label {
                    font-weight: 600;
                    color: #4361ee;
                    min-width: 80px;
                }
                .detail-value {
                    color: #495057;
                }
                .btn-container {
                    text-align: center;
                    margin: 30px 0;
                }
                .join-btn {
                    display: inline-block;
                    background: #4361ee;
                    color: white !important;
                    text-decoration: none;
                    padding: 14px 32px;
                    border-radius: 50px;
                    font-weight: 700;
                    font-size: 16px;
                    transition: all 0.3s ease;
                    box-shadow: 0 4px 12px rgba(67, 97, 238, 0.3);
                }
                .join-btn:hover {
                    background: #3a56d4;
                    transform: translateY(-2px);
                    box-shadow: 0 6px 16px rgba(67, 97, 238, 0.4);
                }
                .footer {
                    text-align: center;
                    padding: 20px;
                    color: #6c757d;
                    font-size: 14px;
                    border-top: 1px solid #e9ecef;
                }
                .footer p {
                    margin: 5px 0;
                }
                .timezone-note {
                    background: #fff8e6;
                    padding: 12px;
                    border-radius: 8px;
                    margin-top: 20px;
                    font-size: 14px;
                    color: #856404;
                }
                
                /* Mobile Responsive */
                @media (max-width: 600px) {
                    .container {
                        border-radius: 0;
                    }
                    .content {
                        padding: 20px;
                    }
                    .header {
                        padding: 25px 15px;
                    }
                    .detail-row {
                        flex-direction: column;
                        gap: 4px;
                    }
                    .detail-label {
                        min-width: auto;
                    }
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <div class="logo">
                        <i class="fas fa-graduation-cap"></i>
                        LearnNG
                    </div>
                    <h1>🔔 Live Class Reminder</h1>
                </div>
                
                <div class="content">
                    <div class="greeting">
                        Hello ' . htmlspecialchars($toName) . ',
                    </div>
                    
                    <p>Your live class is starting soon! Don\'t miss this interactive session.</p>
                    
                    <div class="reminder-box">
                        <div class="class-title">' . htmlspecialchars($classTitle) . '</div>
                        <div class="detail-row">
                            <span class="detail-label">Course:</span>
                            <span class="detail-value">' . htmlspecialchars($courseTitle) . '</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Date & Time:</span>
                            <span class="detail-value">' . $watTime . ' (WAT)</span>
                        </div>
                    </div>
                    
                    <div class="timezone-note">
                        ⏰ All times are in West Africa Time (WAT). Please join 5 minutes early.
                    </div>
                    
                    <div class="btn-container">
                        <a href="' . htmlspecialchars($zoomLink) . '" class="join-btn">
                            Join Live Class
                        </a>
                    </div>
                    
                    <p>See you there!<br><strong>The LearnNG Team</strong></p>
                </div>
                
                <div class="footer">
                    <p>© ' . date('Y') . ' LearnNG. Made with ❤️ in Nigeria.</p>
                    <p>You\'re receiving this because you\'re enrolled in this course.</p>
                </div>
            </div>
        </body>
        </html>
        ';
        
        $mail->AltBody = "
        LIVE CLASS REMINDER
        
        Hello {$toName},
        
        Your live class is starting soon!
        
        Class: {$classTitle}
        Course: {$courseTitle}
        Date & Time: {$watTime} (WAT)
        
        Join here: {$zoomLink}
        
        See you there!
        The LearnNG Team
        
        © " . date('Y') . " LearnNG. Made in Nigeria.
        ";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Email failed: " . $mail->ErrorInfo);
        return false;
    }
}
?>