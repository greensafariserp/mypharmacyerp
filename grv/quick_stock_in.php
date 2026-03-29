<?php
/**
 * QuickPOS Quick Stock-In (quick_stock_in.php)
 * Fast product entry with GRV generation - Accessible by admin & cashier
 */

// Correct paths - assuming this file is in /grv/ directory
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 

// Check if Product class exists, if not load it
if (!class_exists('Product')) {
    require_once '../includes/class.Product.php';
}

// Check login and allow both admin and cashier roles
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

/*/ Check role - you can customize this
$allowed_roles = ['admin', 'cashier', 'manager'];
if (!in_array($_SESSION['role'] ?? '', $allowed_roles)) {
    die('Access denied. You need admin or cashier privileges.');
}*/

global $pdo;

// Check if GRV tables exist, create them if not
$tables_exist = $pdo->query("SHOW TABLES LIKE 'grv_records'")->rowCount() > 0;
if (!$tables_exist) {
    // Create GRV tables
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS grv_records (
            id INT AUTO_INCREMENT PRIMARY KEY,
            grv_number VARCHAR(20) UNIQUE,
            supplier VARCHAR(255),
            received_by VARCHAR(100),
            notes TEXT,
            total_amount DECIMAL(10,2) DEFAULT 0,
            pdf_path VARCHAR(255),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            created_by INT
        )
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS grv_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            grv_id INT,
            product_name VARCHAR(255),
            sku VARCHAR(100),
            quantity INT,
            unit_price DECIMAL(10,2),
            amount DECIMAL(10,2),
            product_id INT NULL,
            FOREIGN KEY (grv_id) REFERENCES grv_records(id) ON DELETE CASCADE
        )
    ");
}

// Initialize Product model
$productModel = new Product($pdo);

// Generate next GRV number
function get_next_grv_number() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT MAX(id) as max_id FROM grv_records");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $next_id = ($result['max_id'] ?? 0) + 1;
        return date('ymd') . sprintf('%04d', $next_id);
    } catch (Exception $e) {
        return date('ymd') . '0001';
    }
}

$grv_number = get_next_grv_number();

// Generate SKU helper function
function generate_sku($product_name) {
    $prefix = strtoupper(substr(preg_replace('/[^a-z]/i', '', $product_name), 0, 3));
    $random = mt_rand(1000, 9999);
    return $prefix . $random;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if items array exists
    $items = [];
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'items') === 0) {
            parse_str($key, $output);
            if (isset($output['items'])) {
                $items = $output['items'];
            }
        }
    }
    
    // Alternative way to get items if above doesn't work
    if (empty($items) && isset($_POST['item_name'])) {
        // Handle single item form submission (fallback)
        $items[] = [
            'name' => $_POST['item_name'] ?? '',
            'sku' => $_POST['sku'] ?? '',
            'quantity' => $_POST['quantity'] ?? 1,
            'cost_price' => $_POST['cost_price'] ?? 0
        ];
    }
    
    $supplier = sanitize_input($_POST['supplier'] ?? '');
    $received_by = sanitize_input($_POST['received_by'] ?? $_SESSION['user_name'] ?? '');
    $notes = sanitize_input($_POST['notes'] ?? '');
    
    // Debug: Check what we received
    error_log("Items received: " . print_r($items, true));
    error_log("Supplier: $supplier");
    
    // Validate
    if (empty($items) || empty($supplier)) {
        $_SESSION['error'] = 'Please add at least one product and enter supplier name';
        header('Location: quick_stock_in.php');
        exit;
    }
    
    // Start transaction
    $pdo->beginTransaction();
    
    try {
        // 1. Create GRV record
        $stmt = $pdo->prepare("
            INSERT INTO grv_records 
            (grv_number, supplier, received_by, notes, created_by) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$grv_number, $supplier, $received_by, $notes, $_SESSION['user_id']]);
        $grv_id = $pdo->lastInsertId();
        
        $total_amount = 0;
        $processed_items = [];
        
        // 2. Process each item
        foreach ($items as $item) {
            if (empty($item['name'])) continue;
            
            $name = sanitize_input($item['name']);
            $sku = !empty($item['sku']) ? sanitize_input($item['sku']) : generate_sku($name);
            $quantity = intval($item['quantity']);
            $cost_price = floatval($item['cost_price']);
            $selling_price = !empty($item['selling_price']) ? floatval($item['selling_price']) : $cost_price * 1.5;
            $amount = $quantity * $cost_price;
            $total_amount += $amount;
            
            // Check if product exists
            $stmt = $pdo->prepare("SELECT * FROM Products WHERE sku = ? OR item_name = ?");
            $stmt->execute([$sku, $name]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            $product_id = null;
            
            if ($product) {
                // Update existing product
                $updateStmt = $pdo->prepare("UPDATE Products SET quantity = quantity + ? WHERE id = ?");
                $updateStmt->execute([$quantity, $product['id']]);
                $product_id = $product['id'];
            } else {
                // Create new product
                $newData = [
                    'item_name' => $name,
                    'sku' => $sku,
                    'selling_price' => $selling_price,
                    'cost_price' => $cost_price,
                    'quantity' => $quantity,
                    'category_id' => 1,
                    'is_active' => 1
                ];
                
                // Use createProduct method or direct SQL
                if (method_exists($productModel, 'createProduct')) {
                    $product_id = $productModel->createProduct($newData);
                } else {
                    // Direct SQL fallback
                    $insertStmt = $pdo->prepare("
                        INSERT INTO Products (item_name, sku, selling_price, cost_price, quantity, category_id, is_active) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insertStmt->execute([
                        $newData['item_name'],
                        $newData['sku'],
                        $newData['selling_price'],
                        $newData['cost_price'],
                        $newData['quantity'],
                        $newData['category_id'],
                        $newData['is_active']
                    ]);
                    $product_id = $pdo->lastInsertId();
                }
            }
            
            // Save GRV item
            $stmt = $pdo->prepare("
                INSERT INTO grv_items 
                (grv_id, product_name, sku, quantity, unit_price, amount, product_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$grv_id, $name, $sku, $quantity, $cost_price, $amount, $product_id]);
            
            $processed_items[] = [
                'name' => $name,
                'sku' => $sku,
                'quantity' => $quantity,
                'cost_price' => $cost_price,
                'amount' => $amount
            ];
        }
        
        // Update GRV total amount
        $stmt = $pdo->prepare("UPDATE grv_records SET total_amount = ? WHERE id = ?");
        $stmt->execute([$total_amount, $grv_id]);
        
        $pdo->commit();
        
        // Success - redirect
        $_SESSION['success'] = "Stock added successfully! GRV #$grv_number generated.";
        $_SESSION['last_grv'] = [
            'id' => $grv_id,
            'number' => $grv_number,
            'supplier' => $supplier,
            'total' => $total_amount,
            'items' => $processed_items
        ];
        header("Location: ../grv_success.php?id=$grv_id");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error: " . $e->getMessage();
        error_log("GRV Error: " . $e->getMessage());
        header('Location: quick_stock_in.php');
        exit;
    }
}

// Get recent GRVs for sidebar
function get_recent_grvs($limit = 5) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT grv_number, supplier, received_by, total_amount, created_at 
            FROM grv_records 
            ORDER BY created_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quick Stock-In | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .floating-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
        }
        .product-search-result:hover {
            background-color: #e8f4ff;
            cursor: pointer;
        }
        .numeric-input {
            text-align: right;
        }
    </style>
</head>
<body class="bg-gray-100">
    <!-- Simple Header -->
    <div class="bg-white shadow">
        <div class="max-w-7xl mx-auto px-4 py-3">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-xl font-bold text-gray-800">
                        <i class="fas fa-boxes mr-2"></i>Quick Stock-In
                    </h1>
                    <p class="text-sm text-gray-600">GRV #: <strong><?php echo $grv_number; ?></strong></p>
                </div>
                <div class="flex items-center space-x-4">
                    <span class="text-sm text-gray-600">
                        <i class="fas fa-user mr-1"></i><?php echo $_SESSION['user_name'] ?? 'User'; ?>
                    </span>
                    <a href="../dashboard.php" class="text-blue-600">
                        <i class="fas fa-home"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Status Messages -->
    <div class="max-w-7xl mx-auto mt-4 px-4">
        <?php if (isset($_SESSION['error'])): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-4">
                <div class="flex">
                    <div class="py-1">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                    </div>
                    <div>
                        <?php 
                            echo $_SESSION['error'];
                            unset($_SESSION['error']);
                        ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="max-w-4xl mx-auto px-4 py-6">
        <div class="bg-white rounded-xl shadow-lg p-6">
            <!-- Simple Form for Testing -->
            <form method="POST" id="stockForm">
                <!-- Supplier Info -->
                <div class="mb-8 p-4 bg-blue-50 rounded-lg">
                    <h3 class="font-bold text-lg text-gray-800 mb-4">Supplier Information</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Supplier Name *</label>
                            <input type="text" name="supplier" 
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   placeholder="ABC Wholesalers" 
                                   required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Received By</label>
                            <input type="text" name="received_by" 
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   value="<?php echo $_SESSION['user_name'] ?? ''; ?>"
                                   placeholder="Your name">
                        </div>
                    </div>
                </div>
                
                <!-- Single Product Entry (Simple Version) -->
                <div class="mb-8">
                    <h3 class="font-bold text-lg text-gray-800 mb-4">Product Information</h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Product Name *</label>
                            <input type="text" name="item_name" 
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   placeholder="Enter product name" 
                                   required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">SKU (optional)</label>
                            <input type="text" name="sku" 
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   placeholder="SKU or barcode">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Quantity *</label>
                            <input type="number" name="quantity" 
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   value="1" min="1" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Unit Cost ($) *</label>
                            <input type="number" name="cost_price" step="0.01" min="0"
                                   class="w-full border border-gray-300 rounded-lg p-3" 
                                   placeholder="0.00" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Total</label>
                            <div class="w-full border border-gray-300 rounded-lg p-3 bg-gray-50">
                                <span id="totalDisplay">$0.00</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Notes -->
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Notes (optional)</label>
                        <textarea name="notes" 
                                  class="w-full border border-gray-300 rounded-lg p-3" 
                                  rows="2" 
                                  placeholder="Additional notes..."></textarea>
                    </div>
                </div>
                
                <!-- Submit Button -->
                <div class="text-center">
                    <button type="submit" 
                            class="px-8 py-4 bg-green-600 text-white rounded-xl hover:bg-green-700 text-lg font-bold shadow-lg">
                        <i class="fas fa-save mr-2"></i>Save Stock & Generate GRV
                    </button>
                    <p class="text-sm text-gray-600 mt-2">
                        This will add the product to inventory and create a Goods Received Voucher
                    </p>
                </div>
            </form>
            
            <!-- Quick Links -->
            <div class="mt-8 pt-6 border-t">
                <h4 class="font-bold text-gray-700 mb-3">Quick Actions</h4>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <a href="mobile_stock_in.php" 
                       class="p-3 bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100 text-center">
                        <i class="fas fa-mobile-alt mb-2"></i><br>
                        Mobile Version
                    </a>
                    <a href="../admin/product_list.php" 
                       class="p-3 bg-green-50 text-green-700 rounded-lg hover:bg-green-100 text-center">
                        <i class="fas fa-boxes mb-2"></i><br>
                        View Products
                    </a>
                    <a href="../grv_records.php" 
                       class="p-3 bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 text-center">
                        <i class="fas fa-history mb-2"></i><br>
                        GRV History
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Calculate total in real-time
        document.addEventListener('DOMContentLoaded', function() {
            const quantityInput = document.querySelector('input[name="quantity"]');
            const costInput = document.querySelector('input[name="cost_price"]');
            const totalDisplay = document.getElementById('totalDisplay');
            
            function calculateTotal() {
                const quantity = parseFloat(quantityInput.value) || 0;
                const cost = parseFloat(costInput.value) || 0;
                const total = quantity * cost;
                totalDisplay.textContent = '$' + total.toFixed(2);
            }
            
            quantityInput.addEventListener('input', calculateTotal);
            costInput.addEventListener('input', calculateTotal);
            
            // Initial calculation
            calculateTotal();
        });
        
        // Form validation
        document.getElementById('stockForm').addEventListener('submit', function(e) {
            const supplier = this.querySelector('input[name="supplier"]').value.trim();
            const productName = this.querySelector('input[name="item_name"]').value.trim();
            
            if (!supplier) {
                e.preventDefault();
                alert('Please enter supplier name');
                this.querySelector('input[name="supplier"]').focus();
                return;
            }
            
            if (!productName) {
                e.preventDefault();
                alert('Please enter product name');
                this.querySelector('input[name="item_name"]').focus();
                return;
            }
            
            // Show loading
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Processing...';
            submitBtn.disabled = true;
        });
    </script>
</body>
</html>