<?php
/**
 * QuickPOS - Print Quote as PDF
 * File: cashier/print_quote.php
 * Enhanced Version with Better Layout - Fixed Table Issue
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security Check
check_login();
check_role(['cashier', 'admin']);

// Check if quote ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid quote ID');
}

$quote_id = intval($_GET['id']);

// Get configuration settings
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);

$siteName = !empty($config['site_name']) ? $config['site_name'] : 'QuickPOS';
$shopName = !empty($config['shop_name']) ? $config['shop_name'] : 'QuickPOS Store';
$shopAddress = !empty($config['shop_address']) ? $config['shop_address'] : '123 Business Street, City, State 12345';
$shopPhone = !empty($config['phone']) ? $config['phone'] : '(123) 456-7890';
$shopEmail = !empty($config['email']) ? $config['email'] : 'info@quickpos.com';
$currencySymbol = !empty($config['currency_symbol']) ? $config['currency_symbol'] : 'R';

// Get tax settings
$taxRate = isset($config['tax_rate']) ? floatval($config['tax_rate']) : 0;
$taxEnabled = isset($config['tax_enabled']) ? boolval($config['tax_enabled']) : false;

// Get quote details
try {
    $stmt = $pdo->prepare("
        SELECT q.*, 
               c.firstname as customer_first, c.lastname as customer_last, c.email as customer_email, 
               c.phone as customer_phone, c.address as customer_address,
               u.firstname as cashier_first, u.lastname as cashier_last
        FROM quotes q
        LEFT JOIN Users c ON q.customer_id = c.id
        LEFT JOIN Users u ON q.cashier_id = u.id
        WHERE q.id = ?
    ");
    $stmt->execute([$quote_id]);
    $quote = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$quote) {
        die('Quote not found');
    }
    
    // Get quote items
    $stmt = $pdo->prepare("SELECT * FROM quote_items WHERE quote_id = ? ORDER BY id");
    $stmt->execute([$quote_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die('Database error: ' . $e->getMessage());
}

// Include TCPDF library
require_once('../includes/tcpdf/tcpdf.php');

// Create new PDF document
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);

// Set document information
$pdf->SetCreator($siteName);
$pdf->SetAuthor($shopName);
$pdf->SetTitle('Quote #' . $quote['quote_number']);
$pdf->SetSubject('Quote');

// Remove default header/footer
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Set margins with more space
$pdf->SetMargins(15, 20, 15);
$pdf->SetAutoPageBreak(TRUE, 25);

// Add a page
$pdf->AddPage();

// Colors
$primaryColor = array(59, 130, 246); // Blue
$secondaryColor = array(107, 114, 128); // Gray-500
$accentColor = array(239, 68, 68); // Red for important items
$lightGray = array(243, 244, 246); // Gray-100
$borderColor = array(229, 231, 235); // Gray-200

// Company Header with better spacing
$pdf->SetFont('helvetica', 'B', 18);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 10, $shopName, 0, 1, 'L');
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor($secondaryColor[0], $secondaryColor[1], $secondaryColor[2]);
$pdf->Cell(0, 5, $siteName . ' - Professional Point of Sale System', 0, 1, 'L');
$pdf->Cell(0, 5, $shopAddress, 0, 1, 'L');
$pdf->Cell(0, 5, 'Phone: ' . $shopPhone . ' | Email: ' . $shopEmail, 0, 1, 'L');
$pdf->Ln(5);

// Divider line
$pdf->SetDrawColor($borderColor[0], $borderColor[1], $borderColor[2]);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(10);

// Quote Header with improved spacing
$pdf->SetFont('helvetica', 'B', 24);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 10, 'QUOTE', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 12);
$pdf->SetTextColor($secondaryColor[0], $secondaryColor[1], $secondaryColor[2]);
$pdf->Cell(0, 5, 'Quote #: ' . $quote['quote_number'], 0, 1, 'C');
$pdf->Ln(12);

// Details Container with two columns
$startY = $pdf->GetY();

// Left Column - Customer Details
$pdf->SetFont('helvetica', 'B', 12);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(90, 8, 'Customer Details:', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(90, 6, $quote['customer_first'] . ' ' . $quote['customer_last'], 0, 1);
if (!empty($quote['customer_email'])) {
    $pdf->Cell(90, 6, 'Email: ' . $quote['customer_email'], 0, 1);
}
if (!empty($quote['customer_phone'])) {
    $pdf->Cell(90, 6, 'Phone: ' . $quote['customer_phone'], 0, 1);
}
if (!empty($quote['customer_address'])) {
    $pdf->MultiCell(90, 6, 'Address: ' . $quote['customer_address'], 0, 'L');
}

// Calculate height used by left column
$leftColumnHeight = $pdf->GetY() - $startY;
$pdf->SetY($startY);

// Right Column - Quote Details
$pdf->SetX(115);
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(80, 8, 'Quote Details:', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Quote Date: ' . date('F j, Y', strtotime($quote['created_at'])), 0, 1);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Valid Until: ' . date('F j, Y', strtotime($quote['valid_until'])), 0, 1);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Prepared By: ' . $quote['cashier_first'] . ' ' . $quote['cashier_last'], 0, 1);

// Set Y position for next content (use whichever column was longer)
$rightColumnHeight = $pdf->GetY() - $startY;
$pdf->SetY(max($startY + $leftColumnHeight, $startY + $rightColumnHeight) + 15);

// Items Table with improved spacing - FIXED VERSION
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(0, 8, 'Items Quoted:', 0, 1);
$pdf->Ln(5);

// Table Header with better visual separation
$pdf->SetFillColor($lightGray[0], $lightGray[1], $lightGray[2]);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetDrawColor($borderColor[0], $borderColor[1], $borderColor[2]);
$pdf->SetLineWidth(0.3);

// Table headers with better column widths
$colWidths = array(100, 20, 30, 30); // Define column widths
$pdf->Cell($colWidths[0], 10, 'Description', 1, 0, 'L', true);
$pdf->Cell($colWidths[1], 10, 'Qty', 1, 0, 'C', true);
$pdf->Cell($colWidths[2], 10, 'Unit Price', 1, 0, 'R', true);
$pdf->Cell($colWidths[3], 10, 'Total', 1, 1, 'R', true);

$pdf->SetFont('helvetica', '', 10);

// Items - SIMPLIFIED FIXED APPROACH
$total = 0;
$rowFill = false;

foreach ($items as $index => $item) {
    $itemTotal = $item['quantity'] * $item['unit_price'];
    $total += $itemTotal;
    
    // Alternate row background
    $fillColor = $rowFill ? array(250, 250, 250) : array(255, 255, 255);
    $pdf->SetFillColor($fillColor[0], $fillColor[1], $fillColor[2]);
    
    // Get starting Y position for this row
    $startRowY = $pdf->GetY();
    
    // Calculate maximum lines needed for this row
    $descLines = $pdf->getNumLines($item['product_name'], $colWidths[0]);
    $maxLines = max($descLines, 1); // At least 1 line
    
    // Calculate row height based on max lines
    $rowHeight = $maxLines * 5; // 5mm per line
    
    // DESCRIPTION - Use Cell for proper alignment
    $pdf->MultiCell($colWidths[0], $rowHeight, $item['product_name'], 1, 'L', true, 0);
    
    // Store X position after description
    $xAfterDesc = $pdf->GetX();
    $yAfterDesc = $pdf->GetY();
    
    // QUANTITY - Position relative to row start
    $pdf->SetXY($xAfterDesc, $startRowY);
    $pdf->Cell($colWidths[1], $rowHeight, $item['quantity'], 1, 0, 'C', true);
    
    // UNIT PRICE
    $pdf->SetXY($xAfterDesc + $colWidths[1], $startRowY);
    $pdf->Cell($colWidths[2], $rowHeight, $currencySymbol . number_format($item['unit_price'], 2), 1, 0, 'R', true);
    
    // TOTAL
    $pdf->SetXY($xAfterDesc + $colWidths[1] + $colWidths[2], $startRowY);
    $pdf->Cell($colWidths[3], $rowHeight, $currencySymbol . number_format($itemTotal, 2), 1, 1, 'R', true);
    
    // Move Y position down for next row based on actual height used
    $pdf->SetY($startRowY + $rowHeight);
    
    $rowFill = !$rowFill; // Toggle row fill for next row
}

// Reset Y position after table
$pdf->SetY($pdf->GetY());

// Totals section with better visual hierarchy
$pdf->Ln(10);
$pdf->SetFont('helvetica', '', 11);

// Subtotal
$pdf->Cell(150, 8, 'Subtotal:', 0, 0, 'R');
$pdf->Cell(30, 8, $currencySymbol . number_format($total, 2), 1, 1, 'R');

// Tax (if enabled)
if ($taxEnabled && $taxRate > 0) {
    $taxAmount = $total * ($taxRate / 100);
    $pdf->Cell(150, 8, 'Tax (' . $taxRate . '%):', 0, 0, 'R');
    $pdf->Cell(30, 8, $currencySymbol . number_format($taxAmount, 2), 1, 1, 'R');
    
    $grandTotal = $total + $taxAmount;
} else {
    $grandTotal = $total;
}

// Grand Total with emphasis
$pdf->SetFont('helvetica', 'B', 12);
$pdf->SetFillColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(150, 12, 'TOTAL AMOUNT:', 0, 0, 'R', true);
$pdf->Cell(30, 12, $currencySymbol . number_format($grandTotal, 2), 1, 1, 'R', true);

$pdf->Ln(15);
$pdf->SetTextColor(0, 0, 0);

// Notes section if exists
if (!empty($quote['notes'])) {
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
    $pdf->Cell(0, 8, 'Notes:', 0, 1);
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->MultiCell(0, 6, $quote['notes'], 0, 'L');
    $pdf->Ln(8);
}

// Terms and Conditions with clear separation
$pdf->SetDrawColor($borderColor[0], $borderColor[1], $borderColor[2]);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(8);

$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 8, 'Terms and Conditions:', 0, 1);
$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(0, 0, 0);

$terms = array(
    "This quote is valid until " . date('F j, Y', strtotime($quote['valid_until'])) . ".",
    "Prices are subject to change without notice.",
    "All items are subject to availability.",
    "Payment terms: 50% deposit required to secure order.",
    "For any inquiries, please contact us at " . $shopEmail . " or call " . $shopPhone . "."
);

foreach ($terms as $term) {
    $pdf->Cell(5, 5, '', 0, 0);
    $pdf->Cell(5, 5, '•', 0, 0);
    $pdf->MultiCell(0, 5, ' ' . $term, 0, 'L');
}

$pdf->Ln(12);

// Footer message
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor($secondaryColor[0], $secondaryColor[1], $secondaryColor[2]);
$pdf->Cell(0, 6, 'Thank you for your business!', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 8);
$pdf->Cell(0, 6, $siteName . ' - Professional Point of Sale System', 0, 1, 'C');

// Signature area with proper alignment
$pdf->Ln(15);
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(0, 0, 0);

// Left signature box
$pdf->Cell(90, 6, 'Customer Signature:', 0, 0, 'L');
$pdf->Cell(90, 6, 'Authorized Signature:', 0, 1, 'R');
$pdf->Cell(90, 20, '', 'B', 0, 'L');
$pdf->Cell(90, 20, '', 'B', 1, 'R');
$pdf->Cell(90, 6, 'Date: _________________________', 0, 0, 'L');
$pdf->Cell(90, 6, 'Date: ' . date('F j, Y'), 0, 1, 'R');

// Bottom footer
$pdf->SetY(-20);
$pdf->SetFont('helvetica', 'I', 7);
$pdf->SetTextColor(156, 163, 175);
$pdf->Cell(0, 5, 'Document generated on: ' . date('F j, Y H:i:s'), 0, 1, 'C');
$pdf->Cell(0, 5, 'Page ' . $pdf->PageNo() . ' of {nb}', 0, 1, 'C');

// Output PDF
$pdf->Output('Quote_' . $quote['quote_number'] . '.pdf', 'I');
?>