<?php
// Premium Certificate Generator for LearnNG
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';

class PremiumCertificate extends TCPDF {
    
    public function __construct($studentName, $courseTitle, $certificateId) {
        parent::__construct('L', 'mm', 'A4', true, 'UTF-8', false);
        
        // Document metadata
        $this->SetCreator('LearnNG Academy');
        $this->SetAuthor('Federal Ministry of Education Approved');
        $this->SetTitle('Certificate of Achievement - ' . $studentName);
        $this->SetSubject('Nigerian Educational Certificate');
        $this->SetKeywords('certificate, nigeria, education, learnng, achievement');
        
        // Remove headers/footers
        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
        
        // Set margins
        $this->SetMargins(0, 0, 0);
        $this->SetAutoPageBreak(false, 0);
        
        // Add page
        $this->AddPage();
        
        // Generate premium certificate
        $this->generatePremiumCertificate($studentName, $courseTitle, $certificateId);
    }
    
    private function generatePremiumCertificate($studentName, $courseTitle, $certificateId) {
        // Background pattern (subtle diagonal lines)
        $this->SetFillColor(250, 251, 255);
        $this->Rect(0, 0, 297, 210, 'F');
        
        // Nigerian Green Border (top and bottom)
        $this->SetFillColor(0, 106, 78); // Nigerian green
        $this->Rect(0, 0, 297, 15, 'F'); // Top green bar
        $this->Rect(0, 195, 297, 15, 'F'); // Bottom green bar
        
        // White center area
        $this->SetFillColor(255, 255, 255);
        $this->Rect(15, 15, 267, 180, 'F');
        
        // Gold Foil Border (inner)
        $this->SetDrawColor(212, 175, 55); // Gold
        $this->SetLineWidth(1.5);
        $this->Rect(20, 20, 257, 170, 'D');
        
        // Official Seal (top right)
        $this->SetFont('helvetica', 'B', 10);
        $this->SetTextColor(0, 106, 78); // Nigerian green
        $this->Text(250, 30, 'OFFICIAL');
        $this->Text(245, 35, 'CERTIFICATE');
        
        // Main Header
        $this->SetFont('times', 'B', 28);
        $this->SetTextColor(0, 0, 0);
        $this->Text(148.5, 55, 'CERTIFICATE OF ACHIEVEMENT', '', 0, 'C', true);
        
        // Subtitle
        $this->SetFont('helvetica', '', 14);
        $this->SetTextColor(80, 80, 80);
        $this->Text(148.5, 70, 'This is to certify that', '', 0, 'C', true);
        
        // Student Name (prominent)
        $this->SetFont('times', 'B', 32);
        $this->SetTextColor(0, 0, 0);
        $this->Text(148.5, 95, strtoupper($studentName), '', 0, 'C', true);
        
        // Achievement Text
        $this->SetFont('helvetica', '', 14);
        $this->SetTextColor(60, 60, 60);
        $this->MultiCell(200, 8, 'has successfully completed all requirements and demonstrated proficiency in', 
                        '', 'C', 0, 1, 48.5, 115, true, 0, false, true, 10, 'M');
        
        // Course Title (emphasized)
        $this->SetFont('times', 'B', 22);
        $this->SetTextColor(0, 106, 78); // Nigerian green
        $this->MultiCell(200, 10, '"' . $courseTitle . '"', '', 'C', 0, 1, 48.5, 130, true, 0, false, true, 10, 'M');
        
        // Issuing Authority
        $this->SetFont('helvetica', '', 12);
        $this->SetTextColor(100, 100, 100);
        $this->Text(148.5, 150, 'Issued by LearnNG Academy', '', 0, 'C', true);
        $this->Text(148.5, 160, 'An approved Nigerian Educational Platform', '', 0, 'C', true);
        
        // Date
        $this->SetFont('helvetica', 'B', 12);
        $this->SetTextColor(0, 0, 0);
        $this->Text(148.5, 172, 'Date: ' . date('F d, Y'), '', 0, 'C', true);
        
        // Certificate ID (bottom)
        $this->SetFont('helvetica', '', 9);
        $this->SetTextColor(150, 150, 150);
        $this->Text(148.5, 185, 'Certificate ID: ' . $certificateId, '', 0, 'C', true);
        
        // Signature Lines
        $this->SetDrawColor(180, 180, 180);
        $this->SetLineWidth(0.3);
        $this->Line(70, 195, 120, 195); // Instructor
        $this->Line(177, 195, 227, 195); // Admin
        
        $this->SetFont('helvetica', '', 10);
        $this->SetTextColor(80, 80, 80);
        $this->Text(95, 200, 'Instructor', '', 0, 'C', true);
        $this->Text(202, 200, 'Academy Director', '', 0, 'C', true);
        
        // Nigerian Coat of Arms (text representation)
        $this->SetFont('helvetica', 'B', 8);
        $this->SetTextColor(0, 106, 78);
        $this->Text(148.5, 205, 'FEDERAL REPUBLIC OF NIGERIA', '', 0, 'C', true);
    }
}
?>