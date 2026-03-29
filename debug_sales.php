<?php
require_once 'includes/db_connect.php';

echo "<pre>";
echo "=== VERIFYING ACTUAL TABLE STRUCTURES ===\n\n";

try {
    $tables = ['sales', 'Sales_Items', 'Users', 'Products', 'settings'];
    
    foreach ($tables as $table) {
        echo "Table: $table\n";
        echo str_repeat("-", 40) . "\n";
        
        try {
            $structure = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($structure as $column) {
                echo "  - {$column['Field']} ({$column['Type']})";
                if ($column['Null'] == 'NO') echo " NOT NULL";
                if ($column['Key'] == 'PRI') echo " PRIMARY KEY";
                if ($column['Extra'] == 'auto_increment') echo " AUTO_INCREMENT";
                echo "\n";
            }
        } catch (Exception $e) {
            echo "  ERROR: " . $e->getMessage() . "\n";
        }
        echo "\n";
    }
    
    // Test insertion with correct table names
    echo "TESTING INSERTION WITH CORRECT TABLE NAMES:\n";
    echo str_repeat("-", 50) . "\n";
    
    $pdo->beginTransaction();
    
    // Insert into sales
    $stmt = $pdo->prepare("INSERT INTO sales (user_id, subtotal, total_amount, tax_amount, amount_paid, change_given) VALUES (?, ?, ?, ?, ?, ?)");
    $result = $stmt->execute([1, 100.00, 105.00, 5.00, 110.00, 5.00]);
    
    if ($result) {
        $saleId = $pdo->lastInsertId();
        echo "✓ sales table: INSERTED record #$saleId\n";
        
        // Insert into Sales_Items
        $stmt = $pdo->prepare("INSERT INTO Sales_Items (sale_id, product_id, item_name, quantity, unit_price, cost_price) VALUES (?, ?, ?, ?, ?, ?)");
        $result = $stmt->execute([$saleId, 1, 'Test Product', 2, 50.00, 25.00]);
        
        if ($result) {
            echo "✓ Sales_Items table: INSERTED item successfully\n";
            echo "✓ COMPLETE SUCCESS!\n";
        } else {
            $error = $stmt->errorInfo();
            echo "✗ Sales_Items table: FAILED - " . $error[2] . "\n";
        }
    } else {
        $error = $stmt->errorInfo();
        echo "✗ sales table: FAILED - " . $error[2] . "\n";
    }
    
    $pdo->rollBack();
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    if (isset($pdo)) {
        $pdo->rollBack();
    }
}

echo "</pre>";
?>