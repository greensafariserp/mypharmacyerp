<?php
/**
 * Add Payment to Layby Page
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

session_start();
check_login();
check_role(['cashier', 'admin']);

// Get layby ID and customer ID
if (!isset($_GET['layby_id']) || !is_numeric($_GET['layby_id'])) {
    $_SESSION['error_message'] = 'Layby ID required';
    header('Location: customer_search.php');
    exit;
}

if (!isset($_GET['customer_id']) || !is_numeric($_GET['customer_id'])) {
    $_SESSION['error_message'] = 'Customer ID required';
    header('Location: customer_search.php');
    exit;
}

$layby_id = intval($_GET['layby_id']);
$customer_id = intval($_GET['customer_id']);

// Get layby details
$stmt = $pdo->prepare("
    SELECT l.*, c.firstname, c.lastname 
    FROM laybys l 
    LEFT JOIN Users c ON l.customer_id = c.id 
    WHERE l.id = ? AND l.customer_id = ? AND l.status = 'active'
");
$stmt->execute([$layby_id, $customer_id]);
$layby = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$layby) {
    $_SESSION['error_message'] = 'Layby not found or not active';
    header("Location: customer_profile.php?id=$customer_id");
    exit;
}

// Get currency symbol
$configStmt = $pdo->query("SELECT * FROM Configuration LIMIT 1");
$config = $configStmt->fetch(PDO::FETCH_ASSOC);
$currencySymbol = $config['currency_symbol'] ?? 'R';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_method = sanitize_input($_POST['payment_method'] ?? 'cash');
    $notes = sanitize_input($_POST['notes'] ?? '');
    
    if ($amount <= 0) {
        $_SESSION['error_message'] = 'Amount must be greater than 0';
    } elseif ($amount > $layby['balance_amount']) {
        $_SESSION['error_message'] = "Amount cannot exceed balance ($currencySymbol" . number_format($layby['balance_amount'], 2) . ")";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Insert payment
            $stmt = $pdo->prepare("
                INSERT INTO layby_payments (layby_id, amount, payment_method, notes, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([$layby_id, $amount, $payment_method, $notes]);
            
            // Update layby balance
            $new_balance = $layby['balance_amount'] - $amount;
            $stmt = $pdo->prepare("UPDATE laybys SET balance_amount = ? WHERE id = ?");
            $stmt->execute([$new_balance, $layby_id]);
            
            // Check if completed
            if ($new_balance <= 0) {
                $stmt = $pdo->prepare("UPDATE laybys SET status = 'completed', completed_at = NOW() WHERE id = ?");
                $stmt->execute([$layby_id]);
            }
            
            $pdo->commit();
            
            $_SESSION['success_message'] = "Payment of $currencySymbol" . number_format($amount, 2) . " added successfully!";
            header("Location: customer_profile.php?id=$customer_id");
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error_message'] = 'Failed to add payment: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Layby Payment | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100">
    <div class="container mx-auto p-4">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-2xl font-bold">Add Payment to Layby</h1>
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
            
            <form method="POST" id="paymentForm">
                <div class="mb-6">
                    <h2 class="text-lg font-semibold mb-3">Layby Details</h2>
                    <div class="bg-gray-50 p-4 rounded">
                        <p><strong>Layby #:</strong> <?php echo $layby['layby_number']; ?></p>
                        <p><strong>Customer:</strong> <?php echo htmlspecialchars($layby['firstname'] . ' ' . $layby['lastname']); ?></p>
                        <p><strong>Total Amount:</strong> <?php echo $currencySymbol . number_format($layby['total_amount'], 2); ?></p>
                        <p><strong>Deposit Paid:</strong> <?php echo $currencySymbol . number_format($layby['deposit_amount'], 2); ?></p>
                        <p><strong>Current Balance:</strong> <span class="text-red-600 font-bold"><?php echo $currencySymbol . number_format($layby['balance_amount'], 2); ?></span></p>
                    </div>
                </div>
                
                <!-- Payment Information -->
                <div class="mb-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 mb-2">Payment Amount</label>
                        <input type="number" name="amount" id="amount" step="0.01" min="0.01" 
                               max="<?php echo $layby['balance_amount']; ?>"
                               class="w-full border rounded p-2" 
                               onchange="validateAmount()">
                        <p class="text-sm text-gray-500 mt-1">Max: <?php echo $currencySymbol . number_format($layby['balance_amount'], 2); ?></p>
                    </div>
                    <div>
                        <label class="block text-gray-700 mb-2">Payment Method</label>
                        <select name="payment_method" class="w-full border rounded p-2">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="eft">EFT</option>
                        </select>
                    </div>
                </div>
                
                <!-- Notes -->
                <div class="mb-6">
                    <label class="block text-gray-700 mb-2">Notes</label>
                    <textarea name="notes" rows="3" class="w-full border rounded p-2" placeholder="Payment notes..."></textarea>
                </div>
                
                <!-- New Balance Preview -->
                <div class="mb-6 bg-gray-50 p-4 rounded">
                    <h3 class="text-lg font-semibold mb-3">After Payment</h3>
                    <div class="space-y-2">
                        <div class="flex justify-between">
                            <span class="text-gray-700">Current Balance:</span>
                            <span class="text-red-600"><?php echo $currencySymbol . number_format($layby['balance_amount'], 2); ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-700">Payment Amount:</span>
                            <span id="paymentDisplay" class="text-blue-600"><?php echo $currencySymbol; ?>0.00</span>
                        </div>
                        <div class="flex justify-between border-t pt-2">
                            <span class="text-gray-700 font-bold">New Balance:</span>
                            <span id="newBalance" class="text-green-600 font-bold"><?php echo $currencySymbol . number_format($layby['balance_amount'], 2); ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Submit -->
                <div class="flex justify-end space-x-3">
                    <a href="customer_profile.php?id=<?php echo $customer_id; ?>" class="bg-gray-500 text-white px-6 py-2 rounded">Cancel</a>
                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded">Add Payment</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const currencySymbol = '<?php echo $currencySymbol; ?>';
        const currentBalance = <?php echo $layby['balance_amount']; ?>;
        
        function validateAmount() {
            const amountInput = document.getElementById('amount');
            let amount = parseFloat(amountInput.value) || 0;
            const maxAmount = <?php echo $layby['balance_amount']; ?>;
            
            if (amount > maxAmount) {
                amount = maxAmount;
                amountInput.value = maxAmount.toFixed(2);
            }
            
            const newBalance = currentBalance - amount;
            
            document.getElementById('paymentDisplay').textContent = currencySymbol + amount.toFixed(2);
            document.getElementById('newBalance').textContent = currencySymbol + newBalance.toFixed(2);
            
            if (newBalance <= 0) {
                document.getElementById('newBalance').className = 'text-green-600 font-bold';
            } else {
                document.getElementById('newBalance').className = 'text-orange-600 font-bold';
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            validateAmount();
        });
    </script>
</body>
</html>