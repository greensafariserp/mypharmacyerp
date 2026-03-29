<?php
/**
 * QuickPOS - Print Layby as PDF
 * File: cashier/print_layby.php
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

// Check if layby ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid layby ID');
}

$layby_id = intval($_GET['id']);

// Get configuration settings
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);

$siteName = !empty($config['site_name']) ? $config['site_name'] : 'QuickPOS';
$shopName = !empty($config['shop_name']) ? $config['shop_name'] : 'QuickPOS Store';
$shopAddress = !empty($config['shop_address']) ? $config['shop_address'] : '123 Business Street, City, State 12345';
$shopPhone = !empty($config['phone']) ? $config['phone'] : '(123) 456-7890';
$shopEmail = !empty($config['email']) ? $config['email'] : 'info@quickpos.com';
$currencySymbol = !empty($config['currency_symbol']) ? $config['currency_symbol'] : 'R';

// Get layby details
try {
    $stmt = $pdo->prepare("
        SELECT l.*, 
               c.firstname as customer_first, c.lastname as customer_last, c.email as customer_email, 
               c.phone as customer_phone, c.address as customer_address,
               u.firstname as cashier_first, u.lastname as cashier_last
        FROM laybys l
        LEFT JOIN Users c ON l.customer_id = c.id
        LEFT JOIN Users u ON l.cashier_id = u.id
        WHERE l.id = ?
    ");
    $stmt->execute([$layby_id]);
    $layby = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$layby) {
        die('Layby not found');
    }
    
    // Get layby items
    $stmt = $pdo->prepare("SELECT * FROM layby_items WHERE layby_id = ? ORDER BY id");
    $stmt->execute([$layby_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get layby payments
    $stmt = $pdo->prepare("SELECT * FROM layby_payments WHERE layby_id = ? ORDER BY created_at DESC");
    $stmt->execute([$layby_id]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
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
$pdf->SetTitle('Layby Agreement #' . $layby['layby_number']);
$pdf->SetSubject('Layby Agreement');

// Remove default header/footer
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Set margins with more space
$pdf->SetMargins(15, 20, 15);
$pdf->SetAutoPageBreak(TRUE, 25);

// Add a page
$pdf->AddPage();

// Colors
$primaryColor = array(147, 51, 234); // Purple
$secondaryColor = array(107, 114, 128); // Gray-500
$accentColor = array(239, 68, 68); // Red for important items
$warningColor = array(234, 88, 12); // Orange for warnings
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

// Layby Header with improved spacing
$pdf->SetFont('helvetica', 'B', 24);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 10, 'LAYBY AGREEMENT', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 12);
$pdf->SetTextColor($secondaryColor[0], $secondaryColor[1], $secondaryColor[2]);
$pdf->Cell(0, 5, 'Agreement #: ' . $layby['layby_number'], 0, 1, 'C');
$pdf->Ln(12);

// Details Container with two columns
$startY = $pdf->GetY();

// Left Column - Customer Details
$pdf->SetFont('helvetica', 'B', 12);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(90, 8, 'Customer Details:', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(90, 6, $layby['customer_first'] . ' ' . $layby['customer_last'], 0, 1);
if (!empty($layby['customer_email'])) {
    $pdf->Cell(90, 6, 'Email: ' . $layby['customer_email'], 0, 1);
}
if (!empty($layby['customer_phone'])) {
    $pdf->Cell(90, 6, 'Phone: ' . $layby['customer_phone'], 0, 1);
}
if (!empty($layby['customer_address'])) {
    $pdf->MultiCell(90, 6, 'Address: ' . $layby['customer_address'], 0, 'L');
}

// Calculate height used by left column
$leftColumnHeight = $pdf->GetY() - $startY;
$pdf->SetY($startY);

// Right Column - Layby Details
$pdf->SetX(115);
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(80, 8, 'Layby Details:', 0, 1);
$pdf->SetFont('helvetica', '', 10);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Agreement Date: ' . date('F j, Y', strtotime($layby['created_at'])), 0, 1);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Due Date: ' . date('F j, Y', strtotime($layby['due_date'])), 0, 1);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Payment Plan: ' . ucfirst($layby['payment_plan']), 0, 1);
$pdf->SetX(115);
$pdf->Cell(80, 6, 'Prepared By: ' . $layby['cashier_first'] . ' ' . $layby['cashier_last'], 0, 1);

// Set Y position for next content
$rightColumnHeight = $pdf->GetY() - $startY;
$pdf->SetY(max($startY + $leftColumnHeight, $startY + $rightColumnHeight) + 15);

// Items Table with improved spacing - FIXED VERSION
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(0, 8, 'Layby Items:', 0, 1);
$pdf->Ln(5);

// Table Header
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

// Items - FIXED APPROACH
$totalAmount = 0;
$rowFill = false;

foreach ($items as $index => $item) {
    $itemTotal = $item['quantity'] * $item['unit_price'];
    $totalAmount += $itemTotal;
    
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
    
    // DESCRIPTION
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

// Summary section with clear hierarchy
$pdf->Ln(10);
$pdf->SetFont('helvetica', '', 11);

// Total Amount
$pdf->Cell(150, 8, 'Total Amount:', 0, 0, 'R');
$pdf->Cell(30, 8, $currencySymbol . number_format($layby['total_amount'], 2), 1, 1, 'R');

// Deposit
$pdf->Cell(150, 8, 'Deposit Paid:', 0, 0, 'R');
$pdf->Cell(30, 8, $currencySymbol . number_format($layby['deposit_amount'], 2), 1, 1, 'R');

// Balance Due with emphasis
$pdf->SetFont('helvetica', 'B', 12);
$pdf->SetFillColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(150, 12, 'BALANCE DUE:', 0, 0, 'R', true);
$pdf->Cell(30, 12, $currencySymbol . number_format($layby['balance_amount'], 2), 1, 1, 'R', true);

$pdf->Ln(15);
$pdf->SetTextColor(0, 0, 0);

// Divider line before payment sections
$pdf->SetDrawColor($borderColor[0], $borderColor[1], $borderColor[2]);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(8);

// Payment History (if exists)
if (!empty($payments)) {
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
    $pdf->Cell(0, 8, 'Payment History:', 0, 1);
    $pdf->Ln(5);
    
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetFillColor($lightGray[0], $lightGray[1], $lightGray[2]);
    $pdf->SetTextColor(0, 0, 0);
    
    // Payment table headers - FIXED VERSION
    $paymentColWidths = array(40, 35, 35, 70);
    $pdf->Cell($paymentColWidths[0], 8, 'Date', 1, 0, 'C', true);
    $pdf->Cell($paymentColWidths[1], 8, 'Amount', 1, 0, 'C', true);
    $pdf->Cell($paymentColWidths[2], 8, 'Method', 1, 0, 'C', true);
    $pdf->Cell($paymentColWidths[3], 8, 'Notes', 1, 1, 'C', true);
    
    $pdf->SetFont('helvetica', '', 9);
    
    $totalPaid = 0;
    $paymentRowFill = false;
    foreach ($payments as $payment) {
        $totalPaid += $payment['amount'];
        
        // Alternate row colors
        $fillColor = $paymentRowFill ? array(250, 250, 250) : array(255, 255, 255);
        $pdf->SetFillColor($fillColor[0], $fillColor[1], $fillColor[2]);
        
        // Get starting Y position for this payment row
        $startPaymentRowY = $pdf->GetY();
        
        // Calculate maximum lines needed for notes
        $notesLines = $pdf->getNumLines($payment['notes'], $paymentColWidths[3]);
        $maxLines = max($notesLines, 1);
        $paymentRowHeight = $maxLines * 4; // 4mm per line
        
        // DATE
        $pdf->Cell($paymentColWidths[0], $paymentRowHeight, date('M j, Y', strtotime($payment['created_at'])), 1, 0, 'C', true);
        
        // AMOUNT
        $pdf->Cell($paymentColWidths[1], $paymentRowHeight, $currencySymbol . number_format($payment['amount'], 2), 1, 0, 'R', true);
        
        // METHOD
        $pdf->Cell($paymentColWidths[2], $paymentRowHeight, ucfirst($payment['payment_method']), 1, 0, 'C', true);
        
        // NOTES - Use MultiCell with proper positioning
        $currentX = $pdf->GetX();
        $currentY = $pdf->GetY();
        
        $pdf->MultiCell($paymentColWidths[3], $paymentRowHeight, substr($payment['notes'], 0, 30), 1, 'L', true);
        
        // Reset position for next row
        $pdf->SetXY($currentX + $paymentColWidths[3], $startPaymentRowY + $paymentRowHeight);
        
        $paymentRowFill = !$paymentRowFill;
    }
    
    // Reset Y position after payment table
    $pdf->SetY($pdf->GetY());
    
    // Total paid summary
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell(110, 8, 'Total Paid:', 0, 0, 'R');
    $pdf->Cell(35, 8, $currencySymbol . number_format($totalPaid, 2), 0, 0, 'R');
    $pdf->Cell(35, 8, '', 0, 1);
    
    $pdf->Ln(10);
}

// Payment Schedule
$pdf->SetFont('helvetica', 'B', 12);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 8, 'Payment Schedule:', 0, 1);
$pdf->Ln(5);

$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(0, 0, 0);

// Calculate payment schedule based on payment plan
$startDate = new DateTime($layby['created_at']);
$dueDate = new DateTime($layby['due_date']);
$balance = $layby['balance_amount'];
$remainingDays = $dueDate->diff($startDate)->days;

switch ($layby['payment_plan']) {
    case 'weekly':
        $numPayments = ceil($remainingDays / 7);
        $paymentAmount = ceil(($balance / $numPayments) * 100) / 100; // Round up to 2 decimals
        $schedule = "• Weekly payments of " . $currencySymbol . number_format($paymentAmount, 2);
        $schedule .= "\n• Number of payments: " . $numPayments;
        $schedule .= "\n• Payment due every Friday";
        $schedule .= "\n• First payment due: " . $startDate->modify('next friday')->format('F j, Y');
        break;
        
    case 'biweekly':
        $numPayments = ceil($remainingDays / 14);
        $paymentAmount = ceil(($balance / $numPayments) * 100) / 100;
        $schedule = "• Bi-weekly payments of " . $currencySymbol . number_format($paymentAmount, 2);
        $schedule .= "\n• Number of payments: " . $numPayments;
        $schedule .= "\n• Payment due every 2nd Friday";
        $schedule .= "\n• First payment due: " . $startDate->modify('next friday')->format('F j, Y');
        break;
        
    case 'monthly':
        $numPayments = ceil($remainingDays / 30);
        $paymentAmount = ceil(($balance / $numPayments) * 100) / 100;
        $schedule = "• Monthly payments of " . $currencySymbol . number_format($paymentAmount, 2);
        $schedule .= "\n• Number of payments: " . $numPayments;
        $schedule .= "\n• Payment due on the 1st of each month";
        $schedule .= "\n• First payment due: " . $startDate->modify('first day of next month')->format('F j, Y');
        break;
        
    default:
        $schedule = "• Custom payment plan";
        $schedule .= "\n• Balance due by: " . date('F j, Y', strtotime($layby['due_date']));
        $schedule .= "\n• Contact store for payment schedule";
}

$pdf->MultiCell(0, 6, $schedule, 0, 'L');
$pdf->Ln(12);

// Notes section if exists
if (!empty($layby['notes'])) {
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
    $pdf->Cell(0, 8, 'Additional Notes:', 0, 1);
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->MultiCell(0, 6, $layby['notes'], 0, 'L');
    $pdf->Ln(8);
}

// Terms and Conditions section
$pdf->SetDrawColor($borderColor[0], $borderColor[1], $borderColor[2]);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(8);

$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetTextColor($primaryColor[0], $primaryColor[1], $primaryColor[2]);
$pdf->Cell(0, 8, 'Terms and Conditions:', 0, 1);
$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(0, 0, 0);

// Use stored terms or default terms
$terms = !empty($layby['terms']) ? $layby['terms'] : 
    "1. A minimum deposit of 20% is required to secure the layby.\n" .
    "2. The balance must be paid in full by " . date('F j, Y', strtotime($layby['due_date'])) . ".\n" .
    "3. All items will be reserved upon receipt of deposit.\n" .
    "4. Failure to make payments may result in cancellation of the layby agreement.\n" .
    "5. A cancellation fee of 10% may apply if the layby is cancelled.\n" .
    "6. Refunds will be issued as store credit only.\n" .
    "7. Items cannot be collected until full payment is received.\n" .
    "8. The store reserves the right to adjust prices if the layby period exceeds 6 months.";

$termsArray = explode("\n", $terms);
foreach ($termsArray as $term) {
    $term = trim($term);
    if (!empty($term)) {
        $pdf->MultiCell(0, 5, $term, 0, 'L');
    }
}

$pdf->Ln(10);

// Important Notice with warning color
$pdf->SetFillColor(254, 252, 232); // Yellow-50
$pdf->SetDrawColor(250, 204, 21); // Yellow-400
$pdf->SetLineWidth(0.5);
$noticeBoxHeight = 25;
$noticeBoxY = $pdf->GetY();
$pdf->Rect(15, $noticeBoxY, 180, $noticeBoxHeight, 'DF');

$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor($warningColor[0], $warningColor[1], $warningColor[2]);
$pdf->SetXY(20, $noticeBoxY + 5);
$pdf->Cell(0, 6, 'IMPORTANT NOTICE:', 0, 1);
$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetX(20);
$notice = "Items purchased on layby will be held for a maximum of 6 months from the date of this agreement. " .
          "If the balance is not paid in full within this period, the layby will be cancelled and " .
          "a cancellation fee may apply. The deposit may be forfeited.";
$pdf->MultiCell(170, 5, $notice, 0, 'L');

$pdf->SetY($noticeBoxY + $noticeBoxHeight + 5);

// Signature area with proper alignment
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(0, 0, 0);

// Left signature box
$pdf->Cell(90, 6, 'Customer Signature:', 0, 0, 'L');
$pdf->Cell(90, 6, 'Store Representative:', 0, 1, 'R');
$pdf->Cell(90, 20, '', 'B', 0, 'L');
$pdf->Cell(90, 20, '', 'B', 1, 'R');
$pdf->Cell(90, 6, 'Date: _________________________', 0, 0, 'L');
$pdf->Cell(90, 6, 'Date: ' . date('F j, Y'), 0, 1, 'R');

$pdf->Ln(10);

// Footer information
$pdf->SetFont('helvetica', 'I', 8);
$pdf->SetTextColor($secondaryColor[0], $secondaryColor[1], $secondaryColor[2]);
$pdf->MultiCell(0, 4, 'This is a computer-generated document. No physical signature is required for validation.', 0, 'C');
$pdf->Cell(0, 4, 'For any inquiries, please contact us at ' . $shopEmail . ' or call ' . $shopPhone, 0, 1, 'C');

// Bottom footer
$pdf->SetY(-20);
$pdf->SetFont('helvetica', 'I', 7);
$pdf->SetTextColor(156, 163, 175);
$pdf->Cell(0, 5, 'Document generated on: ' . date('F j, Y H:i:s'), 0, 1, 'C');
$pdf->Cell(0, 5, 'Page ' . $pdf->PageNo() . ' of {nb}', 0, 1, 'C');

// Output PDF
$pdf->Output('Layby_Agreement_' . $layby['layby_number'] . '.pdf', 'I');
?>