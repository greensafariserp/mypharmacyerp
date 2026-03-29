<?php
/**
 * QuickPOS - Process Quote Creation
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login();
check_role(['cashier', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        
        $customer_id = intval($_POST['customer_id']);
        $cashier_id = intval($_POST['cashier_id']);
        $valid_until = $_POST['valid_until'];
        $notes = $_POST['notes'] ?? '';
        $quote_items = json_decode($_POST['quote_items'], true);
        
        if (empty($quote_items)) {
            throw new Exception('No items in quote');
        }
        
        // Generate quote number
        $quote_number = 'Q' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Calculate total
        $total_amount = array_sum(array_column($quote_items, 'subtotal'));
        
        // Insert quote
        $sql = "INSERT INTO quotes (customer_id, cashier_id, quote_number, total_amount, valid_until, notes) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$customer_id, $cashier_id, $quote_number, $total_amount, $valid_until, $notes]);
        $quote_id = $pdo->lastInsertId();
        
        // Insert quote items
        $itemSql = "INSERT INTO quote_items (quote_id, product_id, product_name, unit_price, quantity, subtotal) 
                    VALUES (?, ?, ?, ?, ?, ?)";
        $itemStmt = $pdo->prepare($itemSql);
        
        foreach ($quote_items as $item) {
            $itemStmt->execute([
                $quote_id,
                $item['id'],
                $item['name'],
                $item['unit_price'],
                $item['quantity'],
                $item['subtotal']
            ]);
            
            // Reserve stock (optional)
            // $pdo->prepare("UPDATE Products SET quantity = quantity - ? WHERE id = ?")
            //     ->execute([$item['quantity'], $item['id']]);
        }
        
        $pdo->commit();
        
        $_SESSION['success_message'] = "Quote #$quote_number created successfully!";
        header("Location: customer_search.php?customer_id=$customer_id");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to create quote: " . $e->getMessage();
        header("Location: customer_search.php");
        exit;
    }
} else {
    $_SESSION['error_message'] = "Invalid request method.";
    header("Location: customer_search.php");
    exit;
}