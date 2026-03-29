<?php
// grv_pdf.php - In your root directory
session_start();
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$grv_id = $_GET['id'] ?? 0;
$action = $_GET['action'] ?? 'view';

// Get GRV details
global $pdo;
$stmt = $pdo->prepare("
    SELECT gr.*, u.username 
    FROM grv_records gr 
    LEFT JOIN users u ON gr.created_by = u.id 
    WHERE gr.id = ?
");
$stmt->execute([$grv_id]);
$grv = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$grv) {
    die('GRV not found');
}

// Get GRV items
$stmt = $pdo->prepare("SELECT * FROM grv_items WHERE grv_id = ?");
$stmt->execute([$grv_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Check if PDF exists, generate if not
$pdf_filename = 'grv_' . $grv['grv_number'] . '.pdf';
$pdf_path = 'grv/' . $pdf_filename;

if (!file_exists($pdf_path)) {
    // Generate PDF on the fly
    require_once 'includes/class.PDFGenerator.php';
    
    try {
        $pdfGenerator = new PDFGenerator();
        $pdf_path = $pdfGenerator->generateGRV($grv, $items, 'F', $pdf_filename);
    } catch (Exception $e) {
        // Fallback: output simple HTML
        header('Content-Type: text/html');
        echo "<h1>PDF Generation Error</h1><p>" . $e->getMessage() . "</p>";
        exit;
    }
}

// Output PDF with appropriate headers
if ($action === 'download') {
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="GRV_' . $grv['grv_number'] . '.pdf"');
    header('Content-Length: ' . filesize($pdf_path));
} else {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="GRV_' . $grv['grv_number'] . '.pdf"');
}

readfile($pdf_path);
exit;
?>