<?php
/**
 * QuickPOS - Get Sale Details (cashier/get_sale_details.php)
 * Returns sale details in JSON format for AJAX requests.
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

// Security Check
check_login();
check_role(['cashier', 'admin']);

header('Content-Type: application/json');

if (!isset($_GET['sale_id']) || !is_numeric($_GET['sale_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid sale ID']);
    exit;
}

$sale_id = intval($_GET['sale_id']);
$cashier_id = isset($_GET['cashier_id']) ? intval($_GET['cashier_id']) : $_SESSION['user_id'];

try {
    // Get sale details
    $sql = "SELECT 
                s.id, 
                s.total_amount, 
                s.sale_time, 
                s.payment_method,
                s.subtotal,
                s.tax_amount,
                s.amount_paid,
                s.change_given,
                s.status,
                s.receipt_number,
                s.currency
            FROM sales s 
            WHERE s.id = ? AND s.cashier_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sale_id, $cashier_id]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$sale) {
        echo json_encode(['success' => false, 'message' => 'Sale not found or access denied']);
        exit;
    }
    
    // Get sale items with product names
    $itemsSql = "SELECT 
                    si.*,
                    p.item_name as product_name
                 FROM sale_items si
                 JOIN Products p ON si.product_id = p.id
                 WHERE si.sale_id = ?
                 ORDER BY si.id";
    
    $stmt = $pdo->prepare($itemsSql);
    $stmt->execute([$sale_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'sale' => $sale,
        'items' => $items
    ]);
    
} catch (PDOException $e) {
    error_log("Get Sale Details Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}