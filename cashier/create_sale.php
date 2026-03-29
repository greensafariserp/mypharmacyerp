<?php
/**
 * Create Sale Page
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

check_login();
check_role(['cashier', 'admin']);

// Get customer ID
if (!isset($_GET['customer_id']) || !is_numeric($_GET['customer_id'])) {
    $_SESSION['error_message'] = 'Customer ID required';
    header('Location: customer_search.php');
    exit;
}

$customer_id = intval($_GET['customer_id']);

// Get customer details
$stmt = $pdo->prepare("SELECT * FROM Users WHERE id = ? AND role = 'client'");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    $_SESSION['error_message'] = 'Customer not found';
    header('Location: customer_search.php');
    exit;
}

// Get products
$products = $pdo->query("SELECT * FROM Products WHERE is_active = 1 AND quantity > 0 ORDER BY item_name")->fetchAll(PDO::FETCH_ASSOC);

// Get currency symbol
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);
$currencySymbol = $config['currency_symbol'] ?? 'R';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = $_POST['items'] ?? [];
    $payment_method = sanitize_input($_POST['payment_method'] ?? 'cash');
    $amount_paid = floatval($_POST['amount_paid'] ?? 0);
    $notes = sanitize_input($_POST['notes'] ?? '');
    
    if (empty($items)) {
        $_SESSION['error_message'] = 'Please add at least one item';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Calculate total
            $subtotal = 0;
            foreach ($items as $item) {
                if (isset($item['product_id'], $item['quantity'])) {
                    $product_stmt = $pdo->prepare("SELECT selling_price, quantity FROM Products WHERE id = ?");
                    $product_stmt->execute([$item['product_id']]);
                    $product = $product_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($product) {
                        $price = $product['selling_price'];
                        $quantity = intval($item['quantity']);
                        $available_qty = $product['quantity'];
                        
                        if ($quantity > $available_qty) {
                            throw new Exception("Insufficient stock for product. Available: $available_qty");
                        }
                        
                        $subtotal += ($price * $quantity);
                    }
                }
            }
            
            $total_amount = $subtotal; // Add tax if applicable
            
            // Check if amount paid is sufficient
            if ($amount_paid < $total_amount) {
                throw new Exception("Amount paid must be at least the total amount ($currencySymbol" . number_format($total_amount, 2) . ")");
            }
            
            // Generate receipt number
            $receipt_number = 'REC-' . date('YmdHis') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
            
            // Get cashier session
            $session_stmt = $pdo->prepare("SELECT id FROM cashier_sessions WHERE cashier_id = ? AND status = 'active' LIMIT 1");
            $session_stmt->execute([$_SESSION['user_id']]);
            $session = $session_stmt->fetch(PDO::FETCH_ASSOC);
            $session_id = $session ? $session['id'] : null;
            
            // Calculate change
            $change_given = $amount_paid - $total_amount;
            
            // Insert sale
            $stmt = $pdo->prepare("
                INSERT INTO sales (user_id, cashier_id, session_id, subtotal, total_amount, 
                                  amount_paid, change_given, payment_method, status, receipt_number, sale_time, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed', ?, NOW(), ?)
            ");
            
            $stmt->execute([
                $customer_id,
                $_SESSION['user_id'],
                $session_id,
                $subtotal,
                $total_amount,
                $amount_paid,
                $change_given,
                $payment_method,
                $receipt_number,
                $notes
            ]);
            
            $sale_id = $pdo->lastInsertId();
            
            // Insert sale items and update stock
            foreach ($items as $item) {
                if (isset($item['product_id'], $item['quantity'])) {
                    $product_stmt = $pdo->prepare("SELECT item_name, selling_price, cost_price FROM Products WHERE id = ?");
                    $product_stmt->execute([$item['product_id']]);
                    $product = $product_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($product) {
                        // Insert sale item
                        $stmt = $pdo->prepare("
                            INSERT INTO sale_items (sale_id, product_id, item_name, quantity, unit_price, cost_price)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        
                        $quantity = intval($item['quantity']);
                        $unit_price = $product['selling_price'];
                        $cost_price = $product['cost_price'] ?? 0;
                        
                        $stmt->execute([
                            $sale_id,
                            $item['product_id'],
                            $product['item_name'],
                            $quantity,
                            $unit_price,
                            $cost_price
                        ]);
                        
                        // Update stock
                        $update_stmt = $pdo->prepare("UPDATE Products SET quantity = quantity - ? WHERE id = ?");
                        $update_stmt->execute([$quantity, $item['product_id']]);
                    }
                }
            }
            
            $pdo->commit();
            
            $_SESSION['success_message'] = "Sale created successfully! Receipt #: $receipt_number";
            header("Location: customer_profile.php?id=$customer_id");
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error_message'] = 'Failed to create sale: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Sale | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
</head>
<body class="bg-gray-100">
    <div class="container mx-auto p-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold">Create New Sale</h1>
                <a href="customer_profile.php?id=<?php echo $customer_id; ?>" class="text-blue-600 hover:text-blue-800">
                    <i class="fas fa-arrow-left mr-1"></i> Back to Profile
                </a>
            </div>
            
            <!-- Display messages -->
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                    <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                    <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="saleForm">
                <div class="mb-6">
                    <h2 class="text-lg font-semibold mb-3">Customer: <?php echo htmlspecialchars($customer['firstname'] . ' ' . $customer['lastname']); ?></h2>
                </div>
                
<!-- Add Item Section -->
<div class="mb-6 p-4 border rounded bg-gray-50">
    <h3 class="text-lg font-semibold mb-3">Add New Item</h3>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-gray-700 mb-1">Search Product</label>
            <select id="productSearch" class="product-search w-full">
                <option value="">Type to search products...</option>
                <?php foreach ($products as $product): ?>
                <option value="<?php echo $product['id']; ?>" 
                        data-name="<?php echo htmlspecialchars($product['item_name']); ?>"
                        data-price="<?php echo $product['selling_price']; ?>"
                        data-stock="<?php echo $product['quantity']; ?>"
                        data-sku="<?php echo htmlspecialchars($product['sku'] ?? ''); ?>">
                    <?php echo htmlspecialchars($product['item_name']); ?> 
                    (SKU: <?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?>)
                    - <?php echo $currencySymbol . number_format($product['selling_price'], 2); ?>
                    (Stock: <?php echo $product['quantity']; ?>)
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-gray-700 mb-1">Quantity</label>
            <input type="number" id="itemQuantity" value="1" min="1" class="w-full border rounded p-2">
        </div>
        <div class="flex items-end">
            <button type="button" onclick="addItem()" class="bg-green-500 text-white px-4 py-2 rounded w-full">
                <i class="fas fa-plus mr-2"></i> Add to Sale
            </button>
        </div>
    </div>
</div>

<!-- Items Table -->
<div class="mb-6">
    <h3 class="text-lg font-semibold mb-3">Sale Items</h3>
    <div class="overflow-x-auto">
        <table class="w-full border">
            <thead class="bg-gray-100">
                <tr>
                    <th class="p-3 text-left">Product</th>
                    <th class="p-3 text-left">Quantity</th>
                    <th class="p-3 text-left">Unit Price</th>
                    <th class="p-3 text-left">Total</th>
                    <th class="p-3 text-left">Actions</th>
                </tr>
            </thead>
            <tbody id="itemsTable">
                <!-- Items will be added here -->
            </tbody>
        </table>
    </div>
    <div id="noItemsMessage" class="text-center py-8 text-gray-500">
        <i class="fas fa-shopping-cart text-4xl mb-3"></i>
        <p>No items added yet. Search for products above.</p>
    </div>
</div>
                
                <!-- Payment Information -->
                <div class="mb-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 mb-2">Payment Method</label>
                        <select name="payment_method" class="w-full border rounded p-2">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="eft">EFT</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Amount Paid</label>
                        <input type="number" name="amount_paid" id="amountPaid" step="0.01" min="0" 
                               class="w-full border rounded p-2" onchange="updateChange()">
                    </div>
                </div>
                
                <!-- Notes -->
                <div class="mb-6">
                    <label class="block text-gray-700 mb-2">Notes</label>
                    <textarea name="notes" rows="3" class="w-full border rounded p-2"></textarea>
                </div>
                
                <!-- Totals -->
                <div class="mb-6 bg-gray-50 p-4 rounded">
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-700">Subtotal:</span>
                            <span id="subtotalAmount" class="font-medium"><?php echo $currencySymbol; ?>0.00</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-700">Total:</span>
                            <span id="totalAmount" class="text-green-600 font-bold text-lg"><?php echo $currencySymbol; ?>0.00</span>
                        </div>
                        <div class="flex justify-between border-t pt-2">
                            <span class="text-gray-700">Amount Paid:</span>
                            <span id="paidAmount" class="text-blue-600"><?php echo $currencySymbol; ?>0.00</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-700">Change:</span>
                            <span id="changeAmount" class="text-red-600 font-bold"><?php echo $currencySymbol; ?>0.00</span>
                        </div>
                    </div>
                </div>
                
                <!-- Submit -->
                <div class="flex justify-end space-x-3">
                    <a href="customer_profile.php?id=<?php echo $customer_id; ?>" class="bg-gray-500 text-white px-6 py-2 rounded">Cancel</a>
                    <button type="submit" class="bg-green-600 text-white px-6 py-2 rounded">Create Sale</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        let items = [];
        const currencySymbol = '<?php echo $currencySymbol; ?>';
        
        // Initialize Select2
        $(document).ready(function() {
            $('.product-search').select2({
                placeholder: "Type to search products...",
                allowClear: true,
                width: '100%',
                templateResult: formatProduct,
                templateSelection: formatProductSelection
            });
        });
        
        function formatProduct(product) {
            if (!product.id) {
                return product.text;
            }
            const $product = $('<span></span>');
            const name = $(product.element).data('name') || product.text;
            const sku = $(product.element).data('sku') || '';
            const price = $(product.element).data('price') || 0;
            const stock = $(product.element).data('stock') || 0;
            
            $product.append('<div class="font-medium">' + name + '</div>');
            if (sku) {
                $product.append('<div class="text-sm text-gray-500">SKU: ' + sku + '</div>');
            }
            $product.append('<div class="text-sm">Price: ' + currencySymbol + parseFloat(price).toFixed(2) + ' | Stock: ' + stock + '</div>');
            
            return $product;
        }
        
        function formatProductSelection(product) {
            if (!product.id) {
                return product.text;
            }
            const name = $(product.element).data('name') || product.text;
            return name;
        }
        
        function addItem() {
            const select = $('#productSearch');
            const selectedOption = select.select2('data')[0];
            
            if (!selectedOption || !selectedOption.id) {
                alert('Please select a product');
                return;
            }
            
            const productId = selectedOption.id;
            const productName = $(selectedOption.element).data('name');
            const productPrice = parseFloat($(selectedOption.element).data('price'));
            const productStock = parseInt($(selectedOption.element).data('stock'));
            const quantity = parseInt($('#itemQuantity').val()) || 1;
            
            if (quantity > productStock) {
                alert('Quantity exceeds available stock! Available: ' + productStock);
                return;
            }
            
            // Check if item already exists
            const existingItemIndex = items.findIndex(item => item.product_id == productId);
            if (existingItemIndex > -1) {
                // Update existing item quantity
                items[existingItemIndex].quantity += quantity;
                if (items[existingItemIndex].quantity > productStock) {
                    alert('Total quantity exceeds available stock! Available: ' + productStock);
                    items[existingItemIndex].quantity -= quantity;
                    return;
                }
            } else {
                // Add new item
                items.push({
                    product_id: productId,
                    name: productName,
                    price: productPrice,
                    quantity: quantity,
                    stock: productStock
                });
            }
            
            renderItems();
            updateTotal();
            
            // Reset form
            select.val(null).trigger('change');
            $('#itemQuantity').val(1);
        }
        
        function renderItems() {
            const table = document.getElementById('itemsTable');
            const noItemsMessage = document.getElementById('noItemsMessage');
            
            if (items.length === 0) {
                table.innerHTML = '';
                noItemsMessage.style.display = 'block';
                return;
            }
            
            noItemsMessage.style.display = 'none';
            table.innerHTML = '';
            
            items.forEach((item, index) => {
                const subtotal = item.price * item.quantity;
                const row = document.createElement('tr');
                row.className = 'border-b hover:bg-gray-50';
                row.innerHTML = `
                    <td class="p-3">
                        <input type="hidden" name="items[${index}][product_id]" value="${item.product_id}">
                        <input type="hidden" name="items[${index}][quantity]" value="${item.quantity}">
                        ${item.name}
                    </td>
                    <td class="p-3">
                        <div class="flex items-center">
                            <button type="button" onclick="updateQuantity(${index}, -1)" class="px-2 py-1 border rounded-l">-</button>
                            <input type="number" value="${item.quantity}" min="1" max="${item.stock}" 
                                   onchange="changeQuantity(${index}, this.value)" 
                                   class="w-16 text-center border-y px-2 py-1">
                            <button type="button" onclick="updateQuantity(${index}, 1)" class="px-2 py-1 border rounded-r">+</button>
                        </div>
                    </td>
                    <td class="p-3">${currencySymbol}${item.price.toFixed(2)}</td>
                    <td class="p-3 font-medium">${currencySymbol}${subtotal.toFixed(2)}</td>
                    <td class="p-3">
                        <button type="button" onclick="removeItem(${index})" class="text-red-600 hover:text-red-800">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                `;
                table.appendChild(row);
            });
        }
        
        function updateQuantity(index, change) {
            const item = items[index];
            const newQuantity = item.quantity + change;
            
            if (newQuantity < 1) {
                return;
            }
            
            if (newQuantity > item.stock) {
                alert('Quantity exceeds available stock! Available: ' + item.stock);
                return;
            }
            
            item.quantity = newQuantity;
            renderItems();
            updateTotal();
        }
        
        function changeQuantity(index, value) {
            const item = items[index];
            const newQuantity = parseInt(value) || 1;
            
            if (newQuantity < 1) {
                item.quantity = 1;
            } else if (newQuantity > item.stock) {
                alert('Quantity exceeds available stock! Available: ' + item.stock);
                item.quantity = item.stock;
            } else {
                item.quantity = newQuantity;
            }
            
            renderItems();
            updateTotal();
        }
        
        function removeItem(index) {
            items.splice(index, 1);
            renderItems();
            updateTotal();
        }
        
        function updateTotal() {
            let total = 0;
            items.forEach(item => {
                total += (item.price * item.quantity);
            });
            
            document.getElementById('totalAmount').textContent = currencySymbol + total.toFixed(2);
        }
    </script>
</body>
</html>