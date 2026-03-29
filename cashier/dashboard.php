<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.CashManagement.php';

check_login();
check_role(['cashier', 'admin']);

$cashManager = new CashManagement($pdo);
$cashier_id = $_SESSION['user_id'];
$cashier_name = $_SESSION['username'] ?? 'Cashier';

// Get current active session
$currentSession = $cashManager->getActiveSession($cashier_id);
$expenses = $currentSession ? $cashManager->getSessionExpenses($currentSession['id']) : [];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'start_session') {
        $starting_cash = floatval($_POST['starting_cash']);
        $session_id = $cashManager->startSession($cashier_id, $starting_cash);
        if ($session_id) {
            header("Location: dashboard.php?message=session_started");
            exit;
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'add_expense') {
        $amount = floatval($_POST['amount']);
        $description = $_POST['description'];
        $type = $_POST['expense_type'];
        
        if ($currentSession && $cashManager->addExpense($currentSession['id'], $amount, $description, $type)) {
            header("Location: dashboard.php?message=expense_added");
            exit;
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'close_session') {
        $actual_cash = floatval($_POST['actual_cash']);
        $notes = $_POST['notes'] ?? '';
        
        if ($currentSession && $cashManager->closeSession($currentSession['id'], $actual_cash, $notes)) {
            header("Location: dashboard.php?message=session_closed");
            exit;
        }
    }
}

// For demo purposes - in real system you'd get this from actual sales data
$todaySales = $cashManager->getTodayCashSales($cashier_id);

// Calculate expected cash
$expected_cash = 0;
if ($currentSession) {
    $expected_cash = $currentSession['starting_cash'] + $todaySales['cash_sales'] - $todaySales['total_expenses'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <script src="../assets/js/theme.js"></script>
    <link rel="stylesheet" href="../assets/css/themes.css">
    <style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white,.bg-blue-50,.bg-green-50,.bg-indigo-50{background:var(--card)!important}table thead{background:var(--surface2)!important}table tbody tr:hover{background:var(--surface2)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}.border,.border-gray-100,.border-gray-200{border-color:var(--border)!important}.shadow-sm{box-shadow:0 1px 6px var(--shadow-sm)!important}</style>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cashier Dashboard | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">
    <!-- Simple Header -->
    <header class="bg-white shadow-sm border-b">
        <div class="max-w-6xl mx-auto px-4 py-3 flex justify-between items-center">
            <h1 class="text-xl font-bold text-gray-800">Cashier Dashboard</h1>
            <div class="flex items-center space-x-4">
                <span class="text-sm text-gray-600">Welcome, <?php echo htmlspecialchars($cashier_name); ?></span>
                <a href="../logout.php" class="text-red-600 hover:text-red-800 text-sm">
                    Logout
                </a>
            </div>
        </div>
    </header>

    <div class="max-w-4xl mx-auto p-6">
        <!-- Status Messages -->
        <?php if (isset($_GET['message'])): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                <?php
                $messages = [
                    'session_started' => 'Cash session started successfully!',
                    'expense_added' => 'Expense recorded successfully!',
                    'session_closed' => 'Session closed and ready for manager review!'
                ];
                echo $messages[$_GET['message']] ?? 'Action completed successfully!';
                ?>
            </div>
        <?php endif; ?>

        <!-- Demo Notice -->
        <div class="bg-blue-100 border border-blue-400 text-blue-700 px-4 py-3 rounded mb-6">
            <p class="text-sm"><strong>Note:</strong> This is a demo cash management system. Sales data is estimated for demonstration purposes.</p>
        </div>

        <!-- Session Status Card -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <!-- Session Info -->
            <div class="bg-white rounded-lg shadow-sm border p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Cash Session</h3>
                
                <?php if (!$currentSession): ?>
                    <div class="text-center py-4">
                        <p class="text-gray-600 mb-4">No active cash session</p>
                        <button onclick="openStartSessionModal()" class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">
                            Start Cash Session
                        </button>
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">Started:</span>
                            <span class="font-medium"><?php echo date('h:i A', strtotime($currentSession['start_time'])); ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Starting Cash:</span>
                            <span class="font-medium">$<?php echo number_format($currentSession['starting_cash'], 2); ?></span>
                        </div>
                        <div class="flex justify-between border-t pt-2">
                            <span class="text-gray-600 font-semibold">Expected Cash:</span>
                            <span class="font-bold text-green-600">
                                $<?php echo number_format($expected_cash, 2); ?>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quick Actions -->
            <div class="bg-white rounded-lg shadow-sm border p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Quick Actions</h3>
                <div class="space-y-3">
                    <?php if ($currentSession): ?>
                        <button onclick="openAddExpenseModal()" class="w-full bg-yellow-500 text-white py-2 rounded hover:bg-yellow-600">
                            Add Cash Expense
                        </button>
                        <button onclick="openCloseSessionModal()" class="w-full bg-red-600 text-white py-2 rounded hover:bg-red-700">
                            Close Session
                        </button>
                    <?php else: ?>
                        <button onclick="openStartSessionModal()" class="w-full bg-indigo-600 text-white py-2 rounded hover:bg-indigo-700">
                            Start New Session
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Today's Summary -->
            <div class="bg-white rounded-lg shadow-sm border p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Today's Summary</h3>
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Total Sales:</span>
                        <span class="font-medium">$<?php echo number_format($todaySales['total_sales'], 2); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Cash Sales:</span>
                        <span class="font-medium">$<?php echo number_format($todaySales['cash_sales'], 2); ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Card Sales:</span>
                        <span class="font-medium">$<?php echo number_format($todaySales['card_sales'], 2); ?></span>
                    </div>
                    <div class="flex justify-between border-t pt-2">
                        <span class="text-gray-600">Expenses:</span>
                        <span class="font-medium text-red-600">$<?php echo number_format($todaySales['total_expenses'], 2); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Expenses List -->
        <?php if ($currentSession && !empty($expenses)): ?>
        <div class="bg-white rounded-lg shadow-sm border p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Cash Expenses</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Time</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td class="px-4 py-2 text-sm text-gray-900"><?php echo date('h:i A', strtotime($expense['created_at'])); ?></td>
                            <td class="px-4 py-2 text-sm text-gray-900"><?php echo htmlspecialchars($expense['description']); ?></td>
                            <td class="px-4 py-2 text-sm text-gray-900">
                                <span class="px-2 py-1 text-xs rounded bg-yellow-100 text-yellow-800">
                                    <?php echo ucfirst(str_replace('_', ' ', $expense['expense_type'])); ?>
                                </span>
                            </td>
                            <td class="px-4 py-2 text-sm font-medium text-red-600">-$<?php echo number_format($expense['amount'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- No Expenses Message -->
        <?php if ($currentSession && empty($expenses)): ?>
        <div class="bg-white rounded-lg shadow-sm border p-6 text-center">
            <p class="text-gray-500">No expenses recorded for this session yet.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modals -->
    <!-- Start Session Modal -->
    <div id="start-session-modal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <h3 class="text-lg font-semibold mb-4">Start Cash Session</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="start_session">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Starting Cash Amount</label>
                        <input type="number" name="starting_cash" step="0.01" min="0" required 
                               class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500"
                               placeholder="0.00">
                    </div>
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('start-session-modal')" class="px-4 py-2 border border-gray-300 rounded text-sm hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded text-sm hover:bg-indigo-700">
                            Start Session
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Expense Modal -->
    <div id="add-expense-modal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <h3 class="text-lg font-semibold mb-4">Add Cash Expense</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="add_expense">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount</label>
                        <input type="number" name="amount" step="0.01" min="0.01" required 
                               class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500"
                               placeholder="0.00">
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                        <input type="text" name="description" required 
                               class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500" 
                               placeholder="e.g., Petty cash, Refund, etc.">
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Expense Type</label>
                        <select name="expense_type" class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <option value="petty_cash">Petty Cash</option>
                            <option value="refund">Refund</option>
                            <option value="withdrawal">Withdrawal</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('add-expense-modal')" class="px-4 py-2 border border-gray-300 rounded text-sm hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 bg-yellow-600 text-white rounded text-sm hover:bg-yellow-700">
                            Add Expense
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Close Session Modal -->
    <div id="close-session-modal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <h3 class="text-lg font-semibold mb-4">Close Cash Session</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="close_session">
                    <div class="mb-4 p-3 bg-gray-50 rounded">
                        <p class="text-sm text-gray-600">Expected Cash: <span id="expected-cash-display" class="font-semibold">$<?php echo number_format($expected_cash, 2); ?></span></p>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Actual Cash Counted</label>
                        <input type="number" name="actual_cash" step="0.01" min="0" required 
                               class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500"
                               placeholder="0.00">
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Notes (Optional)</label>
                        <textarea name="notes" rows="3" 
                                  class="w-full border border-gray-300 rounded px-3 py-2 focus:ring-indigo-500 focus:border-indigo-500"
                                  placeholder="Any notes about the session..."></textarea>
                    </div>
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('close-session-modal')" class="px-4 py-2 border border-gray-300 rounded text-sm hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded text-sm hover:bg-red-700">
                            Close Session
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openStartSessionModal() {
            document.getElementById('start-session-modal').classList.remove('hidden');
        }

        function openAddExpenseModal() {
            document.getElementById('add-expense-modal').classList.remove('hidden');
        }

        function openCloseSessionModal() {
            document.getElementById('expected-cash-display').textContent = '$<?php echo number_format($expected_cash, 2); ?>';
            document.getElementById('close-session-modal').classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        // Close modal when clicking outside
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('fixed')) {
                e.target.classList.add('hidden');
            }
        });
    </script>
</body>
</html>