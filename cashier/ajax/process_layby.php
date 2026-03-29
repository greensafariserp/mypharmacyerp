<?php
/**
 * QuickPOS - Process Layby Creation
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
        $deposit_amount = floatval($_POST['deposit_amount']);
        $due_date = $_POST['due_date'];
        $payment_plan = $_POST['payment_plan'];
        $terms = $_POST['terms'] ?? '';
        $layby_items = json_decode($_POST['layby_items'], true);
        
        if (empty($layby_items)) {
            throw new Exception('No items in layby');
        }
        
        // Calculate total
        $total_amount = array_sum(array_column($layby_items, 'subtotal'));
        $balance_amount = $total_amount - $deposit_amount;
        
        if ($deposit_amount < $total_amount * 0.2) {
            throw new Exception('Minimum deposit is 20% of total amount');
        }
        
        // Generate layby number
        $layby_number = 'L' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        
        // Insert layby
        $sql = "INSERT INTO laybys (customer_id, cashier_id, layby_number, total_amount, deposit_amount, 
                                   balance_amount, due_date, payment_plan, terms) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $customer_id, $cashier_id, $layby_number, $total_amount, $deposit_amount,
            $balance_amount, $due_date, $payment_plan, $terms
        ]);
        $layby_id = $pdo->lastInsertId();
        
        // Insert layby items
        $itemSql = "INSERT INTO layby_items (layby_id, product_id, product_name, unit_price, quantity, subtotal) 
                    VALUES (?, ?, ?, ?, ?, ?)";
        $itemStmt = $pdo->prepare($itemSql);
        
        foreach ($layby_items as $item) {
            $itemStmt->execute([
                $layby_id,
                $item['id'],
                $item['name'],
                $item['unit_price'],
                $item['quantity'],
                $item['subtotal']
            ]);
            
            // Reserve stock
            $pdo->prepare("UPDATE Products SET quantity = quantity - ? WHERE id = ?")
                ->execute([$item['quantity'], $item['id']]);
        }
        
        // Record initial deposit payment
        if ($deposit_amount > 0) {
            $paymentSql = "INSERT INTO layby_payments (layby_id, amount, payment_method) VALUES (?, ?, 'cash')";
            $pdo->prepare($paymentSql)->execute([$layby_id, $deposit_amount]);
        }
        
        $pdo->commit();
        
        $_SESSION['success_message'] = "Layby #$layby_number created successfully with $$deposit_amount deposit!";
        header("Location: customer_search.php?customer_id=$customer_id");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Failed to create layby: " . $e->getMessage();
        header("Location: customer_search.php");
        exit;
    }
} else {
    $_SESSION['error_message'] = "Invalid request method.";
    header("Location: customer_search.php");
    exit;
}