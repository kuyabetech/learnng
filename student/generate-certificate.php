<?php
// generate-certificate.php - Professional certificate generator

require_once 'tcpdf/tcpdf.php';

class LearnNGCertificate extends TCPDF {
    public function __construct($studentName, $courseTitle, $issueDate, $certId) {
        parent::__construct('L', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document info
        $this->SetCreator('LearnNG');
        $this->SetAuthor('LearnNG Academy');
        $this->SetTitle('Certificate of Completion');
        $this->SetSubject('Certificate for ' . $studentName);
        $this->SetKeywords('certificate, learnng, nigeria');
        
        // Remove default header/footer
        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
        
        // Set margins
        $this->SetMargins(0, 0, 0);
        $this->SetAutoPageBreak(false, 0);
        
        // Add page
        $this->AddPage();
        
        // Generate certificate
        $this->generateCertificate($studentName, $courseTitle, $issueDate, $certId);
    }
    
    private function generateCertificate($studentName, $courseTitle, $issueDate, $certId) {
        // Gold border
        $this->SetDrawColor(212, 175, 55); // Gold color
        $this->SetLineWidth(2);
        $this->Rect(10, 10, 277, 190, 'D');
        
        // Background pattern (optional)
        // $this->Image('assets/cert-bg.png', 15, 15, 267, 180, '', '', '', false, 300, '', false, false, 0);
        
        // Header
        $this->SetFont('helvetica', 'B', 24);
        $this->SetTextColor(67, 97, 238); // LearnNG blue
        $this->Text(148.5, 45, 'CERTIFICATE OF ACHIEVEMENT', '', 0, 'C', true);
        
        // Subtitle
        $this->SetFont('helvetica', '', 14);
        $this->SetTextColor(100, 100, 100);
        $this->Text(148.5, 60, 'This is to certify that', '', 0, 'C', true);
        
        // Student name
        $this->SetFont('times', 'B', 28);
        $this->SetTextColor(0, 0, 0);
        $this->Text(148.5, 85, strtoupper($studentName), '', 0, 'C', true);
        
        // Course completion text
        $this->SetFont('helvetica', '', 14);
        $this->SetTextColor(80, 80, 80);
        $this->MultiCell(200, 8, 'has successfully completed the course', '', 'C', 0, 1, 48.5, 105, true, 0, false, true, 10, 'M');
        
        // Course title
        $this->SetFont('times', 'B', 20);
        $this->SetTextColor(67, 97, 238);
        $this->MultiCell(200, 10, '"' . $courseTitle . '"', '', 'C', 0, 1, 48.5, 120, true, 0, false, true, 10, 'M');
        
        // Issue date
        $this->SetFont('helvetica', '', 12);
        $this->SetTextColor(120, 120, 120);
        $this->Text(148.5, 145, 'Issued by LearnNG Academy', '', 0, 'C', true);
        $this->Text(148.5, 155, 'On ' . $issueDate, '', 0, 'C', true);
        
        // Certificate ID
        $this->SetFont('helvetica', '', 10);
        $this->SetTextColor(150, 150, 150);
        $this->Text(148.5, 165, 'Certificate ID: ' . $certId, '', 0, 'C', true);
        
        // Signatures
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('helvetica', '', 11);
        $this->Text(70, 185, 'Instructor Signature', '', 0, 'C', true);
        $this->Text(227, 185, 'Admin Signature', '', 0, 'C', true);
        
        // LearnNG logo (optional)
        // $this->Image('assets/logo.png', 140, 20, 20, 20, 'PNG', '', 'T', false, 300, '', false, false, 0, false, false, false);
    }
}

// Usage example
if (isset($_GET['student']) && isset($_GET['course'])) {
    $studentName = $_GET['student'];
    $courseTitle = $_GET['course'];
    $issueDate = date('F d, Y');
    $certId = 'LNG-' . strtoupper(substr(md5(time()), 0, 8));
    
    $pdf = new LearnNGCertificate($studentName, $courseTitle, $issueDate, $certId);
    $pdf->Output('certificate_' . time() . '.pdf', 'I'); // 'I' = inline view, 'D' = download
}
?>