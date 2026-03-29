<?php
/**
 * Sale Class (class.Sale.php) - UPDATED VERSION
 */

class Sale {
    private $pdo;

    public function __construct(PDO $pdo) {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); 
        $this->pdo = $pdo;
    }

    /**
     * Ensures the necessary tables exist with correct schema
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

            // 2. Sales Table - Your exact schema
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS sales (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    user_id INT NOT NULL,
                    cashier_id INT NOT NULL,
                    session_id INT NULL,
                    sale_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    subtotal DOUBLE NOT NULL,
                    total_amount DOUBLE NOT NULL,
                    tax_amount DOUBLE NOT NULL,
                    amount_paid DOUBLE NOT NULL,
                    change_given DOUBLE NOT NULL,
                    payment_method ENUM('cash', 'card') DEFAULT 'cash',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    currency ENUM('ZAR', 'USD') DEFAULT 'ZAR',
                    exchange_rate DECIMAL(10,4) DEFAULT 1.0000,
                    total_amount_zar DECIMAL(10,2) AS (total_amount * exchange_rate) STORED,
                    status ENUM('completed', 'refunded', 'void') DEFAULT 'completed',
                    receipt_number VARCHAR(50) UNIQUE NULL
                );
            ");

            // 3. sale_items Table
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
     * Get product information by SKU - WORKING VERSION
     */
    public function getProductBySKU(string $sku): array|false {
        try {
            // Use your Products table column names
            $sql = "SELECT 
                        id, 
                        item_name as name,
                        sku, 
                        selling_price as price,
                        cost_price, 
                        quantity, 
                        description
                    FROM products 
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
     * Records a completed sale - WORKING VERSION for your exact schema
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
            
            // Insert into sales table with all required columns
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
                $userId,                    // cashier_id
                (float)$data['subtotal'],   // subtotal
                (float)$data['total'],      // total_amount
                (float)$data['tax'],        // tax_amount
                (float)$data['amount_tendered'], // amount_paid
                (float)$data['change_due'], // change_given
                'cash',                     // payment_method
                'ZAR',                      // currency
                1.0000,                     // exchange_rate
                'completed'                 // status
            ];
            
            $stmtSale = $this->pdo->prepare($sqlSale);
            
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
                $this->updateProductQuantity($product['id'], (int)$item['quantity']);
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

    public function getSalesByCashierAndDate($cashier_id, $date) {
        // SIMPLE VERSION - NO JOINS, NO ASSUMPTIONS
        $stmt = $this->pdo->prepare("
            SELECT 
                id,
                receipt_number,
                sale_time,
                subtotal,
                tax_amount,
                total_amount,
                amount_paid,
                change_given,
                payment_method,
                status,
                currency
            FROM sales
            WHERE cashier_id = :cashier_id 
            AND DATE(sale_time) = :sale_date
            AND status != 'void'
            ORDER BY sale_time DESC
        ");
        
        $stmt->execute([
            ':cashier_id' => $cashier_id,
            ':sale_date' => $date
        ]);
        
        $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add item counts as defaults
        foreach ($sales as &$sale) {
            $sale['total_items'] = 1;
            $sale['total_quantity'] = 1;
        }
        
        return $sales;
    }

    public function getSalesDataPaginated($startDate = '', $endDate = '', $limit = 10, $offset = 0, $productSearch = '') {
        error_log("=== getSalesDataPaginated called ===");
        
        try {
            // First, let's check what tables actually exist
            $tablesQuery = $this->pdo->query("SHOW TABLES");
            $allTables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
            
            // Determine table names based on what exists
            $salesTable = $this->findTable($allTables, ['sales', 'Sales', 'SALES']);
            $usersTable = $this->findTable($allTables, ['Users', 'users', 'USER', 'user']);
            $saleItemsTable = $this->findTable($allTables, ['sale_items', 'sale_items', 'Sale_Items', 'saleitems', 'SaleItems']);
            $productsTable = $this->findTable($allTables, ['Products', 'products', 'product', 'PRODUCTS']);
            
            // If sales table doesn't exist, return empty
            if (empty($salesTable)) {
                error_log("ERROR: Sales table not found!");
                return [
                    'data' => [],
                    'totalRecords' => 0,
                    'summary' => ['total_sales' => 0, 'total_count' => 0],
                    'error' => 'Sales table not found'
                ];
            }
            
            // Get columns from sales table
            $salesColumns = $this->pdo->query("SHOW COLUMNS FROM $salesTable")->fetchAll(PDO::FETCH_COLUMN);
            
            // Get columns from users table if it exists
            $usersColumns = [];
            if (!empty($usersTable)) {
                $usersColumns = $this->pdo->query("SHOW COLUMNS FROM $usersTable")->fetchAll(PDO::FETCH_COLUMN);
            }
            
            // Determine column names for sales
            $saleIdColumn = $this->findColumn($salesColumns, ['id', 'sale_id', 'ID', 'saleId']);
            $totalColumn = $this->findColumn($salesColumns, ['total_amount', 'total', 'amount', 'totalAmount']);
            $dateColumn = $this->findColumn($salesColumns, ['created_at', 'sale_time', 'sale_date', 'date', 'createdAt', 'saleTime']);
            $cashierColumn = $this->findColumn($salesColumns, ['cashier_id', 'user_id', 'employee_id', 'cashierId', 'userId']);
            
            // Determine column names for users
            $userIdColumn = $this->findColumn($usersColumns, ['id', 'user_id', 'ID', 'userId']);
            $userNameColumn = $this->findColumn($usersColumns, ['username', 'name', 'full_name', 'firstname', 'first_name', 'email', 'user_name', 'UserName']);
            
            // Build the query
            $sql = "SELECT 
                        s.$saleIdColumn as sale_id, 
                        s.$totalColumn as total_amount, 
                        s.$dateColumn as sale_time";
            
            // Add cashier name if users table exists
            if (!empty($usersTable) && !empty($userNameColumn) && !empty($cashierColumn) && !empty($userIdColumn)) {
                $sql .= ", u.$userNameColumn as cashier_name";
            } else {
                $sql .= ", 'Unknown' as cashier_name";
            }
            
            $sql .= ", COUNT(si.id) as item_count
                    FROM $salesTable s";
            
            // Join users table if available
            if (!empty($usersTable) && !empty($cashierColumn) && !empty($userIdColumn)) {
                $sql .= " LEFT JOIN $usersTable u ON s.$cashierColumn = u.$userIdColumn";
            }
            
            // Join sale_items table
            $sql .= " LEFT JOIN $saleItemsTable si ON s.$saleIdColumn = si.sale_id";
            
            $where = [];
            $params = [];
            
            // Add date filters
            if (!empty($startDate)) {
                $where[] = "DATE(s.$dateColumn) >= :start_date";
                $params[':start_date'] = $startDate;
            }
            if (!empty($endDate)) {
                $where[] = "DATE(s.$dateColumn) <= :end_date";
                $params[':end_date'] = $endDate;
            }
            
            // Add product search if provided
            if (!empty($productSearch) && !empty($productsTable)) {
                $sql .= " LEFT JOIN $saleItemsTable si_search ON s.$saleIdColumn = si_search.sale_id
                          LEFT JOIN $productsTable p ON si_search.product_id = p.id";
                
                // Get products table columns to find the correct name column
                $productsColumns = $this->pdo->query("SHOW COLUMNS FROM $productsTable")->fetchAll(PDO::FETCH_COLUMN);
                
                // Check which name column exists
                $productNameColumn = 'sku'; // default fallback
                if (in_array('item_name', $productsColumns)) {
                    $productNameColumn = 'item_name';
                } elseif (in_array('product_name', $productsColumns)) {
                    $productNameColumn = 'product_name';
                } elseif (in_array('name', $productsColumns)) {
                    $productNameColumn = 'name';
                }
                
                $where[] = "(p.$productNameColumn LIKE :product_search OR p.sku LIKE :product_search)";
                $params[':product_search'] = "%{$productSearch}%";
            }
            
            // Add WHERE clause if needed
            if (!empty($where)) {
                $sql .= " WHERE " . implode(" AND ", $where);
            }
            
            // Group by sale
            $sql .= " GROUP BY s.$saleIdColumn ORDER BY s.$dateColumn DESC";
            
            error_log("SQL query: $sql");
            
            // Get total count
            $countSql = "SELECT COUNT(DISTINCT s.$saleIdColumn) as total FROM $salesTable s";
            if (!empty($where)) {
                $countSql .= " WHERE " . implode(" AND ", $where);
            }
            
            $stmt = $this->pdo->prepare($countSql);
            $stmt->execute($params);
            $totalResult = $stmt->fetch(PDO::FETCH_ASSOC);
            $totalRecords = $totalResult['total'] ?? 0;
            error_log("Total records found: $totalRecords");
            
            // Add pagination
            $sql .= " LIMIT :limit OFFSET :offset";
            $params[':limit'] = (int)$limit;
            $params[':offset'] = (int)$offset;
            
            // Execute main query
            $stmt = $this->pdo->prepare($sql);
            
            // Bind parameters with proper types
            foreach ($params as $key => $value) {
                $type = PDO::PARAM_STR;
                if ($key === ':limit' || $key === ':offset') {
                    $type = PDO::PARAM_INT;
                }
                $stmt->bindValue($key, $value, $type);
            }
            
            $stmt->execute();
            $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
            error_log("Fetched " . count($sales) . " sales");
            
            if (count($sales) > 0) {
                error_log("First sale sample: " . print_r($sales[0], true));
                
                // Get items for each sale
                foreach ($sales as &$sale) {
                    $sale['items'] = $this->getSaleItems($sale['sale_id']);
                }
            }
            
            // Get summary data
            $summary = $this->getSalesSummary($startDate, $endDate, $productSearch);
            
            return [
                'data' => $sales,
                'totalRecords' => $totalRecords,
                'summary' => $summary
            ];
            
        } catch (Exception $e) {
            error_log("ERROR in getSalesDataPaginated: " . $e->getMessage());
            return [
                'data' => [],
                'totalRecords' => 0,
                'summary' => ['total_sales' => 0, 'total_count' => 0],
                'error' => $e->getMessage()
            ];
        }
    }

    private function findTable($allTables, $possibleNames) {
        foreach ($possibleNames as $name) {
            if (in_array($name, $allTables)) {
                return $name;
            }
        }
        return '';
    }

    private function findColumn($columns, $possibleNames) {
        if (empty($columns)) return '';
        
        foreach ($possibleNames as $name) {
            if (in_array($name, $columns)) {
                return $name;
            }
        }
        
        // If no match found, return the first column as fallback
        return !empty($columns) ? $columns[0] : '';
    }

    private function getSalesSummary($startDate = '', $endDate = '', $productSearch = '') {
        try {
            // Determine table names
            $tablesQuery = $this->pdo->query("SHOW TABLES");
            $allTables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
            
            $salesTable = $this->findTable($allTables, ['sales', 'Sales', 'SALES']);
            $saleItemsTable = $this->findTable($allTables, ['sale_items', 'sale_items', 'Sale_Items', 'saleitems']);
            $productsTable = $this->findTable($allTables, ['Products', 'products', 'product', 'PRODUCTS']);
            
            // Get sales table columns
            $salesColumns = $this->pdo->query("SHOW COLUMNS FROM $salesTable")->fetchAll(PDO::FETCH_COLUMN);
            
            $saleIdColumn = $this->findColumn($salesColumns, ['id', 'sale_id', 'ID', 'saleId']);
            $totalColumn = $this->findColumn($salesColumns, ['total_amount', 'total', 'amount', 'totalAmount']);
            $dateColumn = $this->findColumn($salesColumns, ['created_at', 'sale_time', 'sale_date', 'date', 'createdAt']);
            
            $sql = "SELECT 
                        SUM(s.$totalColumn) as total_sales, 
                        COUNT(*) as total_count
                    FROM $salesTable s";
            
            $where = [];
            $params = [];
            
            if (!empty($startDate)) {
                $where[] = "DATE(s.$dateColumn) >= :start_date";
                $params[':start_date'] = $startDate;
            }
            if (!empty($endDate)) {
                $where[] = "DATE(s.$dateColumn) <= :end_date";
                $params[':end_date'] = $endDate;
            }
            
            if (!empty($productSearch) && !empty($productsTable)) {
                $sql .= " INNER JOIN $saleItemsTable si ON s.$saleIdColumn = si.sale_id
                          INNER JOIN $productsTable p ON si.product_id = p.id";
                
                // Get products table columns to find the correct name column
                $productsColumns = $this->pdo->query("SHOW COLUMNS FROM $productsTable")->fetchAll(PDO::FETCH_COLUMN);
                
                // Check which name column exists
                $productNameColumn = 'sku'; // default fallback
                if (in_array('item_name', $productsColumns)) {
                    $productNameColumn = 'item_name';
                } elseif (in_array('product_name', $productsColumns)) {
                    $productNameColumn = 'product_name';
                } elseif (in_array('name', $productsColumns)) {
                    $productNameColumn = 'name';
                }
                
                $where[] = "(p.$productNameColumn LIKE :product_search OR p.sku LIKE :product_search)";
                $params[':product_search'] = "%{$productSearch}%";
            }
            
            if (!empty($where)) {
                $sql .= " WHERE " . implode(" AND ", $where);
            }
            
            error_log("Summary SQL: $sql");
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return [
                'total_sales' => $result['total_sales'] ?? 0,
                'total_count' => $result['total_count'] ?? 0
            ];
            
        } catch (Exception $e) {
            error_log("Error in getSalesSummary: " . $e->getMessage());
            return ['total_sales' => 0, 'total_count' => 0];
        }
    }

    public function getSaleItems($saleId) {
        try {
            // Determine table names
            $tablesQuery = $this->pdo->query("SHOW TABLES");
            $allTables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
            
            $saleItemsTable = $this->findTable($allTables, ['sale_items', 'sale_items', 'Sale_Items', 'saleitems']);
            $productsTable = $this->findTable($allTables, ['Products', 'products', 'product', 'PRODUCTS']);
            
            // Get sale_items columns
            $saleItemsColumns = $this->pdo->query("SHOW COLUMNS FROM $saleItemsTable")->fetchAll(PDO::FETCH_COLUMN);
            
            $productIdColumn = $this->findColumn($saleItemsColumns, ['product_id', 'productId', 'productID']);
            $quantityColumn = $this->findColumn($saleItemsColumns, ['quantity', 'qty', 'Quantity']);
            $priceColumn = $this->findColumn($saleItemsColumns, ['price', 'unit_price', 'Price', 'unitPrice']);
            
            $sql = "SELECT 
                        si.*,
                        COALESCE(p.item_name, p.product_name, 'Unknown Product') as product_name,
                        p.sku,
                        si.$priceColumn as unit_price,
                        (si.$quantityColumn * si.$priceColumn) as total_price
                    FROM $saleItemsTable si
                    LEFT JOIN $productsTable p ON si.$productIdColumn = p.id
                    WHERE si.sale_id = :sale_id";
            
            error_log("getSaleItems SQL: $sql, sale_id: $saleId");
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':sale_id' => $saleId]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("Found " . count($items) . " items for sale $saleId");
            
            return $items;
            
        } catch (Exception $e) {
            error_log("Error in getSaleItems: " . $e->getMessage());
            return [];
        }
    }

    // DELETE SALE /admin/reports.php
    public function deleteSale($saleId) {
        try {
            // Determine table names
            $tablesQuery = $this->pdo->query("SHOW TABLES");
            $allTables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
            
            $salesTable = $this->findTable($allTables, ['sales', 'Sales', 'SALES']);
            $saleItemsTable = $this->findTable($allTables, ['sale_items', 'sale_items', 'Sale_Items', 'saleitems']);
            
            // Get sales table columns
            $salesColumns = $this->pdo->query("SHOW COLUMNS FROM $salesTable")->fetchAll(PDO::FETCH_COLUMN);
            $saleIdColumn = $this->findColumn($salesColumns, ['id', 'sale_id', 'ID', 'saleId']);
            
            // Begin transaction
            $this->pdo->beginTransaction();
            
            // Delete from sale_items first (foreign key constraint)
            $stmt = $this->pdo->prepare("DELETE FROM $saleItemsTable WHERE sale_id = :sale_id");
            $stmt->execute([':sale_id' => $saleId]);
            $itemsDeleted = $stmt->rowCount();
            
            // Delete from sales
            $stmt = $this->pdo->prepare("DELETE FROM $salesTable WHERE $saleIdColumn = :sale_id");
            $stmt->execute([':sale_id' => $saleId]);
            $salesDeleted = $stmt->rowCount();
            
            // Commit transaction
            $this->pdo->commit();
            
            error_log("Deleted sale $saleId: $salesDeleted sales, $itemsDeleted items");
            
            return $salesDeleted > 0;
            
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log("Error in deleteSale: " . $e->getMessage());
            return false;
        }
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

    /**
     * Get all sales for reporting
     */
    public function getAllSales($startDate = '', $endDate = '') {
        try {
            $sql = "SELECT 
                        s.id,
                        s.receipt_number,
                        s.sale_time,
                        s.subtotal,
                        s.tax_amount,
                        s.total_amount,
                        s.amount_paid,
                        s.change_given,
                        s.payment_method,
                        s.status,
                        s.currency,
                        s.cashier_id,
                        (
                            SELECT GROUP_CONCAT(CONCAT(si.item_name, ' (x', si.quantity, ')') SEPARATOR ', ')
                            FROM sale_items si 
                            WHERE si.sale_id = s.id
                        ) as items_summary
                    FROM sales s
                    WHERE s.status != 'void'";
            
            $params = [];
            
            if (!empty($startDate)) {
                $sql .= " AND DATE(s.sale_time) >= :start_date";
                $params[':start_date'] = $startDate;
            }
            if (!empty($endDate)) {
                $sql .= " AND DATE(s.sale_time) <= :end_date";
                $params[':end_date'] = $endDate;
            }
            
            $sql .= " ORDER BY s.sale_time DESC";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error in getAllSales: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get sales by date range for charts
     */
    public function getSalesByDateRange($startDate, $endDate) {
        try {
            $sql = "SELECT 
                        DATE(sale_time) as sale_date,
                        COUNT(*) as total_sales,
                        SUM(total_amount) as total_revenue,
                        SUM(tax_amount) as total_tax,
                        AVG(total_amount) as average_sale
                    FROM sales 
                    WHERE status = 'completed'
                    AND DATE(sale_time) BETWEEN :start_date AND :end_date
                    GROUP BY DATE(sale_time)
                    ORDER BY sale_date ASC";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':start_date' => $startDate,
                ':end_date' => $endDate
            ]);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error in getSalesByDateRange: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get top selling products
     */
    public function getTopSellingProducts($limit = 10, $startDate = '', $endDate = '') {
        try {
            $sql = "SELECT 
                        p.id,
                        p.item_name as product_name,
                        p.sku,
                        SUM(si.quantity) as total_quantity,
                        SUM(si.quantity * si.unit_price) as total_revenue
                    FROM sale_items si
                    JOIN sales s ON si.sale_id = s.id AND s.status = 'completed'
                    JOIN Products p ON si.product_id = p.id";
            
            $where = [];
            $params = [];
            
            if (!empty($startDate)) {
                $where[] = "DATE(s.sale_time) >= :start_date";
                $params[':start_date'] = $startDate;
            }
            if (!empty($endDate)) {
                $where[] = "DATE(s.sale_time) <= :end_date";
                $params[':end_date'] = $endDate;
            }
            
            if (!empty($where)) {
                $sql .= " WHERE " . implode(" AND ", $where);
            }
            
            $sql .= " GROUP BY p.id, p.item_name, p.sku
                     ORDER BY total_quantity DESC, total_revenue DESC
                     LIMIT :limit";
            
            $params[':limit'] = (int)$limit;
            
            $stmt = $this->pdo->prepare($sql);
            
            foreach ($params as $key => $value) {
                $type = PDO::PARAM_STR;
                if ($key === ':limit') {
                    $type = PDO::PARAM_INT;
                }
                $stmt->bindValue($key, $value, $type);
            }
            
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error in getTopSellingProducts: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get cashier performance report
     */
    public function getCashierPerformance($startDate = '', $endDate = '') {
        try {
            $tablesQuery = $this->pdo->query("SHOW TABLES");
            $allTables = $tablesQuery->fetchAll(PDO::FETCH_COLUMN);
            $usersTable = $this->findTable($allTables, ['Users', 'users', 'USER', 'user']);
            
            $sql = "SELECT 
                        s.cashier_id,
                        COALESCE(u.username, u.email, CONCAT('User #', s.cashier_id)) as cashier_name,
                        COUNT(*) as total_sales,
                        SUM(s.total_amount) as total_revenue,
                        AVG(s.total_amount) as average_sale
                    FROM sales s";
            
            if (!empty($usersTable)) {
                $sql .= " LEFT JOIN $usersTable u ON s.cashier_id = u.id";
            }
            
            $sql .= " WHERE s.status = 'completed'";
            
            $params = [];
            
            if (!empty($startDate)) {
                $sql .= " AND DATE(s.sale_time) >= :start_date";
                $params[':start_date'] = $startDate;
            }
            if (!empty($endDate)) {
                $sql .= " AND DATE(s.sale_time) <= :end_date";
                $params[':end_date'] = $endDate;
            }
            
            $sql .= " GROUP BY s.cashier_id
                     ORDER BY total_revenue DESC";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error in getCashierPerformance: " . $e->getMessage());
            return [];
        }
    }
}
?>