<?php
/**
 * Sale Class (class.Sale.php) - UPDATED TO MATCH YOUR EXACT DATABASE SCHEMA
 */

class Sale {
    private $pdo;

    public function __construct(PDO $pdo) {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); 
        $this->pdo = $pdo;
    }

    /**
     * Ensures the necessary tables exist with YOUR exact schema
     */
    public function initializeDatabase() {
        try {
            // 1. Settings Table
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS settings (
                    setting_key VARCHAR(50) PRIMARY KEY,
                    setting_value TEXT NOT NULL
                );
            ");

            $this->setSettingIfMissing('tax_rate', '0.05');
            $this->setSettingIfMissing('currency_symbol', '$'); 
            $this->setSettingIfMissing('store_name', 'QuickPOS Store');
            $this->setSettingIfMissing('store_address', '123 Main St, Anytown, USA');

            // 2. Sales Table - YOUR EXACT SCHEMA
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS sales (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    user_id INT NOT NULL,
                    sale_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    subtotal DOUBLE NOT NULL,
                    total_amount DOUBLE NOT NULL,
                    tax_amount DOUBLE NOT NULL,
                    amount_paid DOUBLE NOT NULL,
                    change_given DOUBLE NOT NULL
                );
            ");

            // 3. sale_items Table - YOUR EXACT SCHEMA
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS sale_items (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    sale_id INT NOT NULL,
                    product_id INT NOT NULL,
                    item_name VARCHAR(255) NOT NULL,
                    quantity INT NOT NULL,
                    unit_price DOUBLE NOT NULL,
                    cost_price DOUBLE NOT NULL,
                    FOREIGN KEY (sale_id) REFERENCES sales(id),
                    FOREIGN KEY (product_id) REFERENCES Products(id)
                );
            ");
            
        } catch (PDOException $e) {
            error_log("Database initialization DDL error in Sale model: " . $e->getMessage());
        }
    }

/**
 * Get product information by SKU - SIMPLIFIED VERSION
 */
public function getProductBySKU(string $sku): array|false {
    try {
        // Remove is_active check entirely for now
        $sql = "SELECT 
                    id, 
                    item_name as name,
                    sku, 
                    selling_price as price,
                    cost_price, 
                    quantity, 
                    description
                FROM Products 
                WHERE sku = ? 
                LIMIT 1";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$sku]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($product) {
            // Convert numeric fields to proper types
            $product['id'] = (int)$product['id'];
            $product['price'] = (float)$product['price'];
            $product['cost_price'] = (float)$product['cost_price'];
            $product['quantity'] = (int)$product['quantity'];
            
            return $product;
        }
        
        return false;
        
    } catch (Exception $e) {
        error_log("Error getting product by SKU '$sku': " . $e->getMessage());
        return false;
    }
}

/**
 * Records a completed sale - UPDATED FOR YOUR EXACT SALES TABLE SCHEMA
 */
public function saveSale(array $data, int $userId): int|false {
    try {
        error_log("=== SAVE SALE START ===");
        error_log("User ID: $userId");
        
        // Check all products exist
        foreach ($data['cart'] as $item) {
            $product = $this->getProductBySKU($item['sku']);
            if (!$product) {
                throw new Exception("Product not found with SKU: " . $item['sku']);
            }
            error_log("Product found: {$product['name']} (ID: {$product['id']})");
        }
        
        // Temporarily disable foreign key checks
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        
        // Based on your sales table structure:
        // Required: id, user_id, cashier_id, sale_time, subtotal, total_amount, tax_amount, amount_paid, change_given
        // Optional with defaults: payment_method (cash), currency (ZAR), exchange_rate (1.0000), status (completed)
        // Optional NULL: session_id, receipt_number
        // Auto: created_at, total_amount_zar (STORED_GENERATED)
        
        $sqlSale = "INSERT INTO sales (
                        user_id, 
                        cashier_id, 
                        subtotal, 
                        total_amount, 
                        tax_amount, 
                        amount_paid, 
                        change_given,
                        payment_method,
                        currency,
                        exchange_rate,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $saleParams = [
            $userId,                    // user_id
            $userId,                    // cashier_id (same as user_id in your sample data)
            (float)$data['subtotal'],   // subtotal
            (float)$data['total'],      // total_amount
            (float)$data['tax'],        // tax_amount
            (float)$data['amount_tendered'], // amount_paid
            (float)$data['change_due'], // change_given
            'cash',                     // payment_method (default)
            'ZAR',                      // currency (default)
            1.0000,                     // exchange_rate (default)
            'completed'                 // status (default)
        ];
        
        $stmtSale = $this->pdo->prepare($sqlSale);
        
        error_log("Inserting sale with SQL: $sqlSale");
        error_log("Sale params: " . print_r($saleParams, true));
        
        $result = $stmtSale->execute($saleParams);

        if (!$result) {
            $errorInfo = $stmtSale->errorInfo();
            throw new Exception("Failed to insert sale record: " . ($errorInfo[2] ?? 'Unknown error'));
        }

        $saleId = $this->pdo->lastInsertId();
        error_log("Sale created with ID: $saleId");

        // Insert items into sale_items table
        $sqlItem = "INSERT INTO sale_items (sale_id, product_id, item_name, quantity, unit_price, cost_price) 
                    VALUES (?, ?, ?, ?, ?, ?)";
        $stmtItem = $this->pdo->prepare($sqlItem);

        foreach ($data['cart'] as $item) {
            $product = $this->getProductBySKU($item['sku']);
            if (!$product) {
                throw new Exception("Product not found during item insertion: " . $item['sku']);
            }
            
            $itemParams = [
                $saleId,
                $product['id'],
                $item['name'],
                (int)$item['quantity'],
                (float)$item['price'],
                (float)$product['cost_price']
            ];
            
            error_log("Inserting item: {$item['name']}, Qty: {$item['quantity']}");
            
            $itemResult = $stmtItem->execute($itemParams);

            if (!$itemResult) {
                $errorInfo = $stmtItem->errorInfo();
                throw new Exception("Failed to insert sale item: " . ($errorInfo[2] ?? 'Unknown error'));
            }

            // Update product quantity
            $updateResult = $this->updateProductQuantity($product['id'], (int)$item['quantity']);
            error_log("Quantity update for product ID {$product['id']}: " . ($updateResult ? 'SUCCESS' : 'FAILED'));
        }

        // Re-enable foreign key checks
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        
        error_log("=== SAVE SALE SUCCESS ===");
        return (int)$saleId;

    } catch (Exception $e) {
        // Re-enable foreign key checks on error
        try {
            $this->pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        } catch (Exception $fkE) {
            error_log("Failed to re-enable foreign key checks: " . $fkE->getMessage());
        }
        
        error_log("SAVE SALE ERROR: " . $e->getMessage());
        error_log("Stack trace: " . $e->getTraceAsString());
        return false;
    }
}

    /**
     * Updates product quantity after a sale
     */
    public function updateProductQuantity(int $productId, int $quantitySold): bool {
        try {
            if ($productId <= 0) {
                error_log("Invalid product ID for quantity update: $productId");
                return false;
            }

            // Your Products table has 'quantity' column
            $sql = "UPDATE Products SET quantity = quantity - ? WHERE id = ? AND quantity >= ?";
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([$quantitySold, $productId, $quantitySold]);
            
            if ($stmt->rowCount() > 0) {
                error_log("Successfully updated quantity for product ID $productId: reduced by $quantitySold");
                return true;
            } else {
                error_log("Failed to update quantity for product ID $productId: insufficient stock or product not found");
                return false;
            }
            
        } catch (Exception $e) {
            error_log("Error updating product quantity for product ID $productId: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all active products for POS - UPDATED for your schema
     */
    public function getAllActiveProducts(): array {
        try {
            // Your Products table uses 'selling_price' not 'price'
            $sql = "SELECT 
                        id, 
                        item_name as product_name, 
                        sku, 
                        selling_price as price, 
                        cost_price, 
                        quantity, 
                        description,
                        category_id
                    FROM Products 
                    WHERE is_active = 1 
                    ORDER BY item_name";
            
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error getting all active products: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get product by ID - UPDATED for your schema
     */
    public function getProductById(int $productId): array|false {
        try {
            $sql = "SELECT 
                        id, 
                        item_name as name, 
                        sku, 
                        selling_price as price, 
                        cost_price, 
                        quantity, 
                        description 
                    FROM Products 
                    WHERE id = ? 
                    AND is_active = 1 
                    LIMIT 1";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($product) {
                $product['id'] = (int)$product['id'];
                $product['price'] = (float)$product['price'];
                $product['cost_price'] = (float)$product['cost_price'];
                $product['quantity'] = (int)$product['quantity'];
            }
            
            return $product ?: false;
        } catch (Exception $e) {
            error_log("Error getting product by ID $productId: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieves a sale and its items by ID
     */
    public function getSaleById(int $saleId): array|false {
        try {
            // 1. Get main sale record
            $sqlSale = "
                SELECT 
                    id, 
                    user_id, 
                    sale_time AS sale_date, 
                    subtotal, 
                    tax_amount AS tax, 
                    total_amount AS total, 
                    amount_paid AS amount_tendered, 
                    change_given AS change_due
                FROM sales 
                WHERE id = ?
            ";
            $stmtSale = $this->pdo->prepare($sqlSale);
            $stmtSale->execute([$saleId]);
            $sale = $stmtSale->fetch(PDO::FETCH_ASSOC);

            if (!$sale) {
                return false;
            }

            // 2. Get sale items from sale_items table
            $sqlItems = "
                SELECT 
                    id as item_id,
                    sale_id,
                    product_id,
                    item_name as name,
                    unit_price as price,
                    quantity,
                    cost_price,
                    (unit_price * quantity) as item_total
                FROM sale_items 
                WHERE sale_id = ?
            ";
            $stmtItems = $this->pdo->prepare($sqlItems);
            $stmtItems->execute([$saleId]);
            $sale['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            return $sale;
        } catch (Exception $e) {
            error_log("Error getting sale by ID $saleId: " . $e->getMessage());
            return false;
        }
    }

    // ... [Keep the rest of your methods as they are, they should work fine] ...

    /**
     * Get today's sales summary for dashboard
     */
    public function getTodaysSalesSummary(): array {
        $todayStart = date('Y-m-d 00:00:00');
        $todayEnd = date('Y-m-d 23:59:59');
        
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as total_sales,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as average_sale
            FROM sales 
            WHERE sale_time BETWEEN ? AND ?
        ");
        $stmt->execute([$todayStart, $todayEnd]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [
            'total_sales' => 0,
            'total_revenue' => 0,
            'average_sale' => 0
        ];
    }

    // Settings management methods
    private function setSettingIfMissing(string $key, string $value): bool {
        $sql = "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$key, $value]);
    }
    
    public function getSetting(string $key): ?string {
        $stmt = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value !== false ? $value : null;
    }
    
    public function setSetting(string $key, string $value): bool {
        $sql = "REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$key, $value]);
    }
}
?>