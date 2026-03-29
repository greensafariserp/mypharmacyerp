<?php
/**
 * Convert Quote to Sale Page
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

session_start();
check_login();
check_role(['cashier', 'admin']);

// Get quote ID and customer ID
if (!isset($_GET['quote_id']) || !is_numeric($_GET['quote_id'])) {
    $_SESSION['error_message'] = 'Quote ID required';
    header('Location: customer_search.php');
    exit;
}

if (!isset($_GET['customer_id']) || !is_numeric($_GET['customer_id'])) {
    $_SESSION['error_message'] = 'Customer ID required';
    header('Location: customer_search.php');
    exit;
}

$quote_id = intval($_GET['quote_id']);
$customer_id = intval($_GET['customer_id']);

// Get quote details
$stmt = $pdo->prepare("
    SELECT q.*, c.firstname, c.lastname 
    FROM quotes q 
    LEFT JOIN Users c ON q.customer_id = c.id 
    WHERE q.id = ? AND q.customer_id = ? AND q.status = 'pending'
");
$stmt->execute([$quote_id, $customer_id]);
$quote = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quote) {
    $_SESSION['error_message'] = 'Quote not found or already converted';
    header("Location: customer_profile.php?id=$customer_id");
    exit;
}

// Get quote items
$stmt = $pdo->prepare("SELECT * FROM quote_items WHERE quote_id = ?");
$stmt->execute([$quote_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get currency symbol
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);
$currencySymbol = $config['currency_symbol'] ?? 'R';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_method = sanitize_input($_POST['payment_method'] ?? 'cash');
    $amount_paid = floatval($_POST['amount_paid'] ?? 0);
    $notes = sanitize_input($_POST['notes'] ?? '');
    
    try {
        $pdo->beginTransaction();
        
        $total_amount = $quote['total_amount'];
        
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
        
        $combined_notes = ($notes ? $notes . ' ' : '') . ' (Converted from Quote #' . $quote['quote_number'] . ')';
        
        $stmt->execute([
            $customer_id,
            $_SESSION['user_id'],
            $session_id,
            $total_amount,
            $total_amount,
            $amount_paid,
            $change_given,
            $payment_method,
            $receipt_number,
            $combined_notes
        ]);
        
        $sale_id = $pdo->lastInsertId();
        
        // Insert sale items and update stock
        foreach ($items as $item) {
            // Insert sale item
            $stmt = $pdo->prepare("
                INSERT INTO sale_items (sale_id, product_id, item_name, quantity, unit_price, cost_price)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            // Get cost price if available
            $cost_price = 0;
            if ($item['product_id']) {
                $cost_stmt = $pdo->prepare("SELECT cost_price FROM Products WHERE id = ?");
                $cost_stmt->execute([$item['product_id']]);
                $cost = $cost_stmt->fetch(PDO::FETCH_ASSOC);
                $cost_price = $cost ? $cost['cost_price'] : 0;
            }
            
            $stmt->execute([
                $sale_id,
                $item['product_id'],
                $item['product_name'],
                $item['quantity'],
                $item['unit_price'],
                $cost_price
            ]);
            
            // Update stock if product exists
            if ($item['product_id']) {
                $update_stmt = $pdo->prepare("UPDATE Products SET quantity = quantity - ? WHERE id = ?");
                $update_stmt->execute([$item['quantity'], $item['product_id']]);
            }
        }
        
        // Update quote status
        $stmt = $pdo->prepare("UPDATE quotes SET status = 'converted', converted_at = NOW() WHERE id = ?");
        $stmt->execute([$quote_id]);
        
        $pdo->commit();
        
        $_SESSION['success_message'] = "Quote converted to sale successfully! Receipt #: $receipt_number";
        header("Location: customer_profile.php?id=$customer_id");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = 'Failed to convert quote: ' . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Convert Quote to Sale | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">
    <div class="container mx-auto p-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold">Convert Quote to Sale</h1>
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
            
            <form method="POST" id="convertForm">
                <div class="mb-6">
                    <h2 class="text-lg font-semibold mb-3">Quote Details</h2>
                    <div class="bg-gray-50 p-4 rounded">
                        <p><strong>Quote #:</strong> <?php echo $quote['quote_number']; ?></p>
                        <p><strong>Customer:</strong> <?php echo htmlspecialchars($quote['firstname'] . ' ' . $quote['lastname']); ?></p>
                        <p><strong>Total Amount:</strong> <span class="text-blue-600 font-bold"><?php echo $currencySymbol . number_format($quote['total_amount'], 2); ?></span></p>
                    </div>
                </div>
                
                <!-- Items from Quote -->
                <div class="mb-6">
                    <h3 class="text-lg font-semibold mb-3">Items from Quote</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full border">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="p-3 text-left">Item</th>
                                    <th class="p-3 text-left">Quantity</th>
                                    <th class="p-3 text-left">Unit Price</th>
                                    <th class="p-3 text-left">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                <tr class="border-b">
                                    <td class="p-3"><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td class="p-3"><?php echo $item['quantity']; ?></td>
                                    <td class="p-3"><?php echo $currencySymbol . number_format($item['unit_price'], 2); ?></td>
                                    <td class="p-3"><?php echo $currencySymbol . number_format($item['subtotal'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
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
                        <input type="number" name="amount_paid" id="amountPaid" step="0.01" min="<?php echo $quote['total_amount']; ?>" 
                               value="<?php echo number_format($quote['total_amount'], 2); ?>"
                               class="w-full border rounded p-2" onchange="updateChange()">
                    </div>
                </div>
                
                <!-- Notes -->
                <div class="mb-6">
                    <label class="block text-gray-700 mb-2">Additional Notes</label>
                    <textarea name="notes" rows="3" class="w-full border rounded p-2"></textarea>
                </div>
                
                <!-- Totals -->
                <div class="mb-6 bg-gray-50 p-4 rounded">
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-700">Quote Total:</span>
                            <span id="quoteTotal" class="font-medium"><?php echo $currencySymbol . number_format($quote['total_amount'], 2); ?></span>
                        </div>
                        <div class="flex justify-between border-t pt-2">
                            <span class="text-gray-700">Amount Paid:</span>
                            <span id="paidAmount" class="text-blue-600"><?php echo $currencySymbol . number_format($quote['total_amount'], 2); ?></span>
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
                    <button type="submit" class="bg-green-600 text-white px-6 py-2 rounded">Convert to Sale</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const currencySymbol = '<?php echo $currencySymbol; ?>';
        const quoteTotal = <?php echo $quote['total_amount']; ?>;
        
        function updateChange() {
            const amountPaid = parseFloat(document.getElementById('amountPaid').value) || 0;
            const change = Math.max(0, amountPaid - quoteTotal);
            
            document.getElementById('paidAmount').textContent = currencySymbol + amountPaid.toFixed(2);
            document.getElementById('changeAmount').textContent = currencySymbol + change.toFixed(2);
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateChange();
        });
    </script>
</body>
</html>