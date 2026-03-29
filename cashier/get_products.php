<?php
// get_products.php
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';

check_login();
check_role(['cashier', 'admin']);

header('Content-Type: application/json');

try {
    $stmt = $pdo->prepare("
        SELECT p.*, c.category_name 
        FROM Products p 
        LEFT JOIN Categories c ON p.category_id = c.id 
        WHERE p.is_active = 1 
        ORDER BY p.item_name
    ");
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($products);
} catch (PDOException $e) {
    echo json_encode([]);
}
?>