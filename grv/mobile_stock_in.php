<?php
/**
 * QuickPOS Mobile Stock-In (mobile_stock_in.php)
 * Mobile-optimized version for phones/tablets
 */


// Debug mode
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Update paths
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 

// Check if Product class exists
if (!class_exists('Product')) {
    require_once '../includes/class.Product.php';
}

// Check login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

global $pdo;
$productModel = new Product($pdo);


// Generate next GRV number
function get_next_grv_number_mobile() {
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

$grv_number = get_next_grv_number_mobile();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // DEBUG: See what we're receiving
    error_log("POST data: " . print_r($_POST, true));
    
    // Collect all items
    $items = [];
    
    // Method 1: Check for array format
    if (isset($_POST['items']) && is_array($_POST['items'])) {
        $items = $_POST['items'];
    } 
    // Method 2: Check for numbered items (item_0, item_1, etc)
    else {
        $i = 0;
        while (isset($_POST["item_name_$i"])) {
            if (!empty($_POST["item_name_$i"])) {
                $items[] = [
                    'name' => $_POST["item_name_$i"],
                    'sku' => $_POST["item_sku_$i"] ?? '',
                    'quantity' => $_POST["item_quantity_$i"] ?? 1,
                    'cost_price' => $_POST["item_cost_$i"] ?? 0
                ];
            }
            $i++;
        }
    }
    
    // Method 3: Check for JSON string
    if (empty($items) && isset($_POST['items_json'])) {
        $items = json_decode($_POST['items_json'], true);
    }
    
    $supplier = sanitize_input($_POST['supplier'] ?? '');
    $received_by = sanitize_input($_POST['received_by'] ?? $_SESSION['user_name'] ?? '');
    
    error_log("Items to process: " . print_r($items, true));
    error_log("Supplier: $supplier");
    
    // Validate
    if (empty($items) || empty($supplier)) {
        $_SESSION['mobile_error'] = 'Please add at least one product and enter supplier name';
        header('Location: mobile_stock_in.php');
        exit;
    }
    
    $pdo->beginTransaction();
    
    try {
        // Create GRV record
        $stmt = $pdo->prepare("
            INSERT INTO grv_records 
            (grv_number, supplier, received_by, created_by) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$grv_number, $supplier, $received_by, $_SESSION['user_id']]);
        $grv_id = $pdo->lastInsertId();
        // After $pdo->commit(); add:
$_SESSION['last_grv_mobile_id'] = $grv_id; // Save the ID for PDF generation

        $total_amount = 0;
        
        // Process each item
        foreach ($items as $item) {
            if (empty($item['name'])) continue;
            
            $name = sanitize_input($item['name']);
            $quantity = intval($item['quantity']);
            $cost_price = floatval($item['cost_price']);
            $amount = $quantity * $cost_price;
            $total_amount += $amount;
            
            // Generate SKU if not provided
            $sku = !empty($item['sku']) ? sanitize_input($item['sku']) : generate_mobile_sku($name);
            
            // Check if product exists in Products table (capital P)
            $stmt = $pdo->prepare("SELECT * FROM Products WHERE sku = ? OR item_name = ?");
            $stmt->execute([$sku, $name]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($product) {
                // Update existing product
                $new_qty = $product['quantity'] + $quantity;
                $updateStmt = $pdo->prepare("UPDATE Products SET quantity = ? WHERE id = ?");
                $updateStmt->execute([$new_qty, $product['id']]);
                $product_id = $product['id'];
            } else {
                // Create new product
                $selling_price = $cost_price * 1.5;
                $insertStmt = $pdo->prepare("
                    INSERT INTO Products 
                    (item_name, sku, selling_price, cost_price, quantity, category_id, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->execute([
                    $name, $sku, $selling_price, $cost_price, $quantity, 1, 1
                ]);
                $product_id = $pdo->lastInsertId();
            }
            
            // Save GRV item
            $stmt = $pdo->prepare("
                INSERT INTO grv_items 
                (grv_id, product_name, sku, quantity, unit_price, amount, product_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$grv_id, $name, $sku, $quantity, $cost_price, $amount, $product_id]);
        }
        
        // Update GRV total
        $stmt = $pdo->prepare("UPDATE grv_records SET total_amount = ? WHERE id = ?");
        $stmt->execute([$total_amount, $grv_id]);
        
        $pdo->commit();
        
        $_SESSION['mobile_success'] = "Stock added! GRV #$grv_number";
        $_SESSION['last_grv_mobile'] = [
            'number' => $grv_number,
            'supplier' => $supplier,
            'total' => $total_amount,
            'items' => $items
        ];
        
        header('Location: mobile_success.php');
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['mobile_error'] = "Error: " . $e->getMessage();
        error_log("Mobile Stock-In Error: " . $e->getMessage());
        header('Location: mobile_stock_in.php');
        exit;
    }
}

function generate_mobile_sku($name) {
    $prefix = strtoupper(substr(preg_replace('/[^a-z]/i', '', $name), 0, 3));
    return $prefix . mt_rand(100, 999);
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mobile Stock-In | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
            background: #f3f4f6;
        }
        
        .card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .input-field {
            width: 100%;
            padding: 14px;
            border: 2px solid #d1d5db;
            border-radius: 12px;
            font-size: 16px;
            margin-bottom: 12px;
        }
        
        .input-field:focus {
            outline: none;
            border-color: #3b82f6;
        }
        
        .btn {
            padding: 14px 20px;
            border-radius: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            border: none;
            font-size: 16px;
        }
        
        .btn-primary {
            background: #3b82f6;
            color: white;
        }
        
        .btn-success {
            background: #10b981;
            color: white;
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .item-card {
            background: #f9fafb;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
            position: relative;
        }
        
        .remove-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #ef4444;
            color: white;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            font-size: 14px;
        }
        
        .floating-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: #10b981;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
            border: none;
            z-index: 100;
        }
        
        .total-display {
            font-size: 24px;
            font-weight: bold;
            color: #10b981;
            text-align: center;
            padding: 16px;
            background: #f0fdf4;
            border-radius: 12px;
            margin: 16px 0;
        }
        
        .label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="bg-white shadow-md sticky top-0 z-50">
        <div class="px-4 py-3">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-lg font-bold text-gray-800">
                        <i class="fas fa-mobile-alt mr-2"></i>Mobile Stock-In
                    </h1>
                    <p class="text-xs text-gray-600">GRV #<?php echo $grv_number; ?></p>
                </div>
                <div>
                    <span class="text-sm text-gray-600">
                        <i class="fas fa-user mr-1"></i><?php echo $_SESSION['user_name'] ?? 'User'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Messages -->
    <?php if (isset($_SESSION['mobile_error'])): ?>
        <div class="px-4 mt-2">
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg">
                <?php 
                    echo $_SESSION['mobile_error'];
                    unset($_SESSION['mobile_error']);
                ?>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['mobile_success'])): ?>
        <div class="px-4 mt-2">
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg">
                <?php 
                    echo $_SESSION['mobile_success'];
                    unset($_SESSION['mobile_success']);
                ?>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Main Form -->
    <div class="p-4">
        <form id="mobileForm" method="POST">
            <!-- Supplier Card -->
            <div class="card mb-4">
                <h2 class="text-lg font-bold mb-4">
                    <i class="fas fa-truck mr-2"></i>Supplier Details
                </h2>
                
                <div>
                    <label class="label">Supplier Name *</label>
                    <input type="text" name="supplier" 
                           class="input-field" 
                           placeholder="Enter supplier name" 
                           required>
                </div>
                
                <div>
                    <label class="label">Received By</label>
                    <input type="text" name="received_by" 
                           class="input-field" 
                           value="<?php echo $_SESSION['user_name'] ?? ''; ?>"
                           placeholder="Your name">
                </div>
                
                <div>
                    <label class="label">Date</label>
                    <input type="text" 
                           class="input-field bg-gray-100" 
                           value="<?php echo date('d/m/Y H:i'); ?>" 
                           readonly>
                </div>
            </div>
            
            <!-- Products Card -->
            <div class="card">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-lg font-bold">
                        <i class="fas fa-boxes mr-2"></i>Products
                    </h2>
                    <button type="button" onclick="addNewItem()" 
                            class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm">
                        <i class="fas fa-plus mr-1"></i>Add Item
                    </button>
                </div>
                
                <!-- Items Container -->
                <div id="itemsContainer">
                    <!-- Items will be added here by JavaScript -->
                </div>
                
                <!-- Total -->
                <div class="total-display">
                    Total: <span id="mobileTotal">$0.00</span>
                </div>
                
                <!-- Submit Button -->
                <button type="button" onclick="submitForm()" 
                        class="btn btn-success mt-4">
                    <i class="fas fa-check mr-2"></i>Save Stock & Generate GRV
                </button>
            </div>
            
            <!-- Hidden inputs for item count and JSON data -->
            <input type="hidden" name="item_count" id="itemCount" value="0">
            <input type="hidden" name="items_json" id="itemsJson" value="">
        </form>
    </div>
    
    <!-- Floating Add Button -->
    <button class="floating-btn" onclick="addNewItem()">
        <i class="fas fa-plus"></i>
    </button>

    <script>
        let itemCounter = 0;
        let items = [];
        
        // Add new item
        function addNewItem(productData = null) {
            const container = document.getElementById('itemsContainer');
            const id = itemCounter++;
            
            const itemHtml = `
                <div class="item-card" id="item-${id}">
                    <button type="button" class="remove-btn" onclick="removeItem(${id})">
                        <i class="fas fa-times"></i>
                    </button>
                    
                    <div class="mb-3">
                        <label class="label">Product Name *</label>
                        <input type="text" 
                               class="input-field product-name" 
                               placeholder="Enter product name" 
                               required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="label">SKU (optional)</label>
                        <input type="text" 
                               class="input-field product-sku" 
                               placeholder="SKU or barcode">
                    </div>
                    
                    <div class="grid-2 mb-3">
                        <div>
                            <label class="label">Quantity</label>
                            <input type="number" 
                                   class="input-field product-quantity" 
                                   min="1" value="1">
                        </div>
                        <div>
                            <label class="label">Unit Cost ($)</label>
                            <input type="number" 
                                   class="input-field product-cost" 
                                   step="0.01" min="0" 
                                   placeholder="0.00">
                        </div>
                    </div>
                    
                    <div class="text-right font-medium">
                        Amount: <span class="text-green-600 item-amount">$0.00</span>
                    </div>
                </div>
            `;
            
            container.insertAdjacentHTML('beforeend', itemHtml);
            
            // If product data provided, populate fields
            if (productData) {
                const item = document.getElementById(`item-${id}`);
                item.querySelector('.product-name').value = productData.name || '';
                item.querySelector('.product-sku').value = productData.sku || '';
                item.querySelector('.product-quantity').value = productData.quantity || 1;
                item.querySelector('.product-cost').value = productData.cost_price || '';
                
                // Trigger calculation
                updateItemAmount(id);
            }
            
            // Add event listeners for real-time calculation
            const itemElement = document.getElementById(`item-${id}`);
            itemElement.querySelector('.product-quantity').addEventListener('input', () => updateItemAmount(id));
            itemElement.querySelector('.product-cost').addEventListener('input', () => updateItemAmount(id));
            
            // Update total
            updateTotal();
            
            // Scroll to new item
            setTimeout(() => {
                itemElement.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }, 100);
        }
        
        // Remove item
        function removeItem(id) {
            const item = document.getElementById(`item-${id}`);
            if (item) {
                item.remove();
                updateTotal();
            }
        }
        
        // Update item amount
        function updateItemAmount(id) {
            const item = document.getElementById(`item-${id}`);
            if (!item) return;
            
            const quantity = parseFloat(item.querySelector('.product-quantity').value) || 0;
            const cost = parseFloat(item.querySelector('.product-cost').value) || 0;
            const amount = quantity * cost;
            
            item.querySelector('.item-amount').textContent = `$${amount.toFixed(2)}`;
            updateTotal();
        }
        
        // Update total
        function updateTotal() {
            let total = 0;
            
            for (let i = 0; i < itemCounter; i++) {
                const item = document.getElementById(`item-${i}`);
                if (item) {
                    const amountText = item.querySelector('.item-amount').textContent;
                    const amount = parseFloat(amountText.replace('$', '')) || 0;
                    total += amount;
                }
            }
            
            document.getElementById('mobileTotal').textContent = `$${total.toFixed(2)}`;
        }
        
        // Prepare form data for submission
        function collectItems() {
            items = [];
            
            for (let i = 0; i < itemCounter; i++) {
                const item = document.getElementById(`item-${i}`);
                if (item) {
                    const name = item.querySelector('.product-name').value.trim();
                    if (name) {
                        items.push({
                            name: name,
                            sku: item.querySelector('.product-sku').value.trim(),
                            quantity: parseFloat(item.querySelector('.product-quantity').value) || 1,
                            cost_price: parseFloat(item.querySelector('.product-cost').value) || 0
                        });
                    }
                }
            }
            
            return items;
        }
        
        // Submit form
        function submitForm() {
            const items = collectItems();
            const supplier = document.querySelector('input[name="supplier"]').value.trim();
            
            // Validate
            if (!supplier) {
                alert('Please enter supplier name');
                document.querySelector('input[name="supplier"]').focus();
                return;
            }
            
            if (items.length === 0) {
                alert('Please add at least one product');
                return;
            }
            
            // Show confirmation
            if (!confirm(`Save ${items.length} product(s) and generate GRV?`)) {
                return;
            }
            
            // Prepare hidden inputs
            document.getElementById('itemCount').value = items.length;
            document.getElementById('itemsJson').value = JSON.stringify(items);
            
            // Also add items as numbered inputs for compatibility
            items.forEach((item, index) => {
                // Create hidden inputs for each item
                ['name', 'sku', 'quantity', 'cost_price'].forEach(field => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = `item_${field}_${index}`;
                    input.value = item[field] || '';
                    document.getElementById('mobileForm').appendChild(input);
                });
            });
            
            // Submit the form
            document.getElementById('mobileForm').submit();
        }
        
        // Quick product search (placeholder)
        function quickSearch() {
            const query = prompt('Search product by name or SKU:');
            if (query && query.length > 2) {
                // In a real app, you would make an AJAX call here
                alert('Search feature coming soon! For now, add products manually.');
            }
        }
        
        // Initialize with one item
        window.addEventListener('DOMContentLoaded', () => {
            addNewItem();
        });
        
        // Handle back button
        window.addEventListener('beforeunload', function(e) {
            const items = collectItems();
            if (items.length > 0) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
                return e.returnValue;
            }
        });
    </script>
</body>
</html>