<?php
/**
 * QuickPOS Admin Sales Reports (admin/reports.php)
 * Displays sales data with filtering, pagination, and export options.
 */

// Core Includes
require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.User.php'; 
require_once '../includes/class.Sale.php';
require_once '../includes/class.Product.php'; 

// Security Check (Must be logged in as an Admin)
check_login();
check_role(['admin']);

global $pdo;
$saleModel = new Sale($pdo);
$currencySymbol = htmlspecialchars($saleModel->getSetting('currency_symbol') ?? '$');

// --- HTML Rendering ---
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Reports | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        .data-table-container { 
            max-height: 60vh;
            overflow-y: auto; 
            -webkit-overflow-scrolling: touch;
        }
        .modal { display: none; }
        .modal.active { display: flex; }
        .receipt-table th { background-color: #f3f4f6; }
        .badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .badge-cash {
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-card {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .badge-completed {
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-refunded {
            background-color: #fef3c7;
            color: #92400e;
        }
        .badge-void {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .table-row-hover:hover {
            background-color: #f1f5f9;
        }
    </style>
</head>
<body class="min-h-screen">

    <?php include 'admin_nav.php'; // Display the consistent navigation bar ?>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <h2 class="text-4xl font-light text-gray-900 mb-6">Sales Reports</h2>
        
        <!-- Summary and Filtering Controls -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100 mb-8">
            <h3 class="text-xl font-semibold text-gray-800 mb-4">Report Filter & Summary</h3>
            
            <form method="GET" class="flex flex-wrap items-end gap-4 mb-6">
                <!-- Date Range Selection -->
                <div>
                    <label for="start_date" class="block text-sm font-medium text-gray-700">Start Date</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'))); ?>" 
                           class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm p-2">
                </div>
                <div>
                    <label for="end_date" class="block text-sm font-medium text-gray-700">End Date</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($_GET['end_date'] ?? date('Y-m-d')); ?>" 
                           class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm p-2">
                </div>
                
                <!-- Payment Method Filter -->
                <div>
                    <label for="payment_method" class="block text-sm font-medium text-gray-700">Payment Method</label>
                    <select id="payment_method" name="payment_method" 
                            class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm p-2">
                        <option value="">All Methods</option>
                        <option value="cash" <?php echo ($_GET['payment_method'] ?? '') === 'cash' ? 'selected' : ''; ?>>Cash</option>
                        <option value="card" <?php echo ($_GET['payment_method'] ?? '') === 'card' ? 'selected' : ''; ?>>Card</option>
                        <option value="mobile" <?php echo ($_GET['payment_method'] ?? '') === 'mobile' ? 'selected' : ''; ?>>Mobile</option>
                    </select>
                </div>
                
                <!-- Search -->
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700">Search</label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                           placeholder="Sale ID or Product Name..."
                           class="mt-1 block w-full rounded-lg border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm p-2">
                </div>
                
                <!-- Filter Buttons -->
                <div class="flex items-end space-x-2">
                    <button type="submit" 
                            class="px-4 py-2 bg-indigo-600 text-white font-medium rounded-lg hover:bg-indigo-700 transition duration-150 shadow-md">
                        <i class="fas fa-filter mr-2"></i>Apply Filters
                    </button>
                    <a href="reports.php" 
                       class="px-4 py-2 bg-gray-200 text-gray-700 font-medium rounded-lg hover:bg-gray-300 transition duration-150">
                        <i class="fas fa-redo mr-2"></i>Reset
                    </a>
                </div>
            </form>
            
            <?php
            // Process filter parameters
            $startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
            $endDate = $_GET['end_date'] ?? date('Y-m-d');
            $paymentMethod = $_GET['payment_method'] ?? '';
            $searchTerm = $_GET['search'] ?? '';
            
            // Build WHERE clause
            $whereClauses = ["1=1"];
            $params = [];
            
            if (!empty($startDate) && !empty($endDate)) {
                $whereClauses[] = "DATE(s.sale_time) BETWEEN :start_date AND :end_date";
                $params[':start_date'] = $startDate;
                $params[':end_date'] = $endDate;
            }
            
            if (!empty($paymentMethod)) {
                $whereClauses[] = "s.payment_method = :payment_method";
                $params[':payment_method'] = $paymentMethod;
            }
            
            if (!empty($searchTerm)) {
                if (is_numeric($searchTerm)) {
                    $whereClauses[] = "s.id LIKE :search_id";
                    $params[':search_id'] = "%$searchTerm%";
                } else {
                    // Search by product name in sale items
                    $whereClauses[] = "s.id IN (SELECT DISTINCT si.sale_id FROM sale_items si 
                                       JOIN Products p ON si.product_id = p.id 
                                       WHERE p.item_name LIKE :search_name)";
                    $params[':search_name'] = "%$searchTerm%";
                }
            }
            
            $whereSQL = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";
            
            // Get total count for pagination
            $countSql = "SELECT COUNT(*) as total FROM sales s $whereSQL";
            $stmt = $pdo->prepare($countSql);
            $stmt->execute($params);
            $totalCount = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
            
            // Pagination
            $perPage = 20;
            $currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
            $totalPages = ceil($totalCount / $perPage);
            $offset = ($currentPage - 1) * $perPage;
            
            // Fetch sales with items
            $salesSql = "SELECT 
                            s.id, 
                            s.total_amount, 
                            s.sale_time, 
                            s.payment_method,
                            s.subtotal,
                            s.tax_amount,
                            s.amount_paid,
                            s.change_given,
                            s.status,
                            s.receipt_number,
                            s.currency,
                            s.cashier_id,
                            u.firstname as cashier_name,
                            (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) as item_count,
                            (SELECT GROUP_CONCAT(p.item_name SEPARATOR ', ') 
                             FROM sale_items si 
                             JOIN Products p ON si.product_id = p.id 
                             WHERE si.sale_id = s.id 
                             LIMIT 3) as product_names
                         FROM sales s 
                         LEFT JOIN Users u ON s.cashier_id = u.id 
                         $whereSQL
                         ORDER BY s.sale_time DESC 
                         LIMIT :offset, :perPage";
            
            $stmt = $pdo->prepare($salesSql);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
            
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            
            $stmt->execute();
            $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get summary totals (revenue only)
            $summarySql = "SELECT 
                            COUNT(*) as transaction_count,
                            COALESCE(SUM(total_amount), 0) as total_sales,
                            COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END), 0) as cash_sales,
                            COALESCE(SUM(CASE WHEN payment_method = 'card' THEN total_amount ELSE 0 END), 0) as card_sales,
                            COALESCE(SUM(CASE WHEN payment_method = 'mobile' THEN total_amount ELSE 0 END), 0) as mobile_sales
                         FROM sales 
                         WHERE DATE(sale_time) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($summarySql);
            $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
            $summary = $stmt->fetch(PDO::FETCH_ASSOC);

            // Profit & loss: revenue vs cost of goods (COGS) over the same period
            $plSql = "SELECT 
                            COALESCE(SUM(si.quantity * si.unit_price), 0) AS revenue,
                            COALESCE(SUM(si.quantity * si.cost_price), 0) AS cogs
                      FROM sale_items si
                      JOIN sales s ON si.sale_id = s.id
                      WHERE DATE(s.sale_time) BETWEEN :start_date AND :end_date";
            $stmt = $pdo->prepare($plSql);
            $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
            $pl = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['revenue' => 0, 'cogs' => 0];
            $revenue = (float)($pl['revenue'] ?? 0);
            $cogs = (float)($pl['cogs'] ?? 0);
            $profit = $revenue - $cogs;
            $margin = $revenue > 0 ? ($profit / $revenue) * 100 : 0;
            
            // Get payment method totals
            $paymentSql = "SELECT 
                            payment_method,
                            COUNT(*) as count,
                            COALESCE(SUM(total_amount), 0) as total
                         FROM sales 
                         WHERE DATE(sale_time) BETWEEN :start_date AND :end_date
                         GROUP BY payment_method";
            
            $stmt = $pdo->prepare($paymentSql);
            $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
            $paymentTotals = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <!-- Financial Summary -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 text-center mt-6 border-t pt-4">
                <div class="p-4 bg-blue-50 rounded-lg border border-blue-100">
                    <p class="text-sm font-medium text-gray-600">Total Sales (Revenue)</p>
                    <p class="text-2xl font-bold text-blue-700">
                        <?php echo $currencySymbol; ?><?php echo number_format($revenue, 2); ?>
                    </p>
                </div>
                <div class="p-4 bg-rose-50 rounded-lg border border-rose-100">
                    <p class="text-sm font-medium text-gray-600">Cost of Goods (COGS)</p>
                    <p class="text-2xl font-bold text-rose-700">
                        <?php echo $currencySymbol; ?><?php echo number_format($cogs, 2); ?>
                    </p>
                </div>
                <div class="p-4 bg-green-50 rounded-lg border border-green-100">
                    <p class="text-sm font-medium text-gray-600">Gross Profit</p>
                    <p class="text-2xl font-bold text-green-700">
                        <?php echo $currencySymbol; ?><?php echo number_format($profit, 2); ?>
                    </p>
                </div>
                <div class="p-4 bg-indigo-50 rounded-lg border border-indigo-100">
                    <p class="text-sm font-medium text-gray-600">Profit Margin</p>
                    <p class="text-2xl font-bold text-indigo-700">
                        <?php echo number_format($margin, 1); ?>%
                    </p>
                </div>
            </div>
        </div>
        
        <!-- Payment Method Breakdown -->
        <?php if (!empty($paymentTotals)): ?>
        <div class="mb-8">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Payment Method Breakdown</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <?php foreach ($paymentTotals as $payment): 
                    $badgeClass = 'badge-cash';
                    if ($payment['payment_method'] === 'card') $badgeClass = 'badge-card';
                    elseif ($payment['payment_method'] === 'mobile') $badgeClass = 'badge-mobile';
                ?>
                <div class="bg-white rounded-lg border border-gray-200 p-4 shadow-sm">
                    <div class="flex justify-between items-center">
                        <div>
                            <span class="badge <?php echo $badgeClass; ?> mb-2">
                                <?php echo ucfirst(htmlspecialchars($payment['payment_method'])); ?>
                            </span>
                            <p class="text-sm text-gray-600"><?php echo $payment['count']; ?> transactions</p>
                        </div>
                        <div class="text-right">
                            <p class="text-lg font-bold text-gray-900"><?php echo $currencySymbol; ?><?php echo number_format($payment['total'], 2); ?></p>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Sales Data Table -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-4">
                <h3 class="text-xl font-semibold text-gray-800">Transactions</h3>
                <p class="text-sm text-gray-600 mt-1 sm:mt-0">
                    Showing <?php echo count($sales); ?> of <?php echo $totalCount; ?> transactions
                </p>
            </div>
            
            <?php if (count($sales) > 0): ?>
            <div class="data-table-container">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50 sticky top-0">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sale Details</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Product(s)</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cashier</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($sales as $sale): 
                            $badgeClass = 'badge-cash';
                            if ($sale['payment_method'] === 'card') $badgeClass = 'badge-card';
                            elseif ($sale['payment_method'] === 'mobile') $badgeClass = 'badge-mobile';
                            
                            $statusBadgeClass = 'badge-completed';
                            if ($sale['status'] === 'refunded') $statusBadgeClass = 'badge-refunded';
                            elseif ($sale['status'] === 'void') $statusBadgeClass = 'badge-void';
                            
                            // Get all products for this sale
                            $productsSql = "SELECT si.*, p.item_name 
                                          FROM sale_items si 
                                          JOIN Products p ON si.product_id = p.id 
                                          WHERE si.sale_id = ? 
                                          ORDER BY si.id";
                            $stmt = $pdo->prepare($productsSql);
                            $stmt->execute([$sale['id']]);
                            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                            
                            // Format product names
                            $productNames = [];
                            foreach ($products as $product) {
                                $productNames[] = htmlspecialchars($product['item_name']);
                            }
                            $displayProducts = implode(', ', array_slice($productNames, 0, 3));
                            if (count($productNames) > 3) {
                                $displayProducts .= ' +' . (count($productNames) - 3) . ' more';
                            }
                        ?>
                        <tr class="table-row-hover">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php if (!empty($sale['receipt_number'])): ?>
                                        Receipt #<?php echo htmlspecialchars($sale['receipt_number']); ?>
                                    <?php else: ?>
                                        Sale #<?php echo $sale['id']; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?php echo date('M j, Y g:i A', strtotime($sale['sale_time'])); ?>
                                </div>
                                <div class="text-xs text-gray-400 mt-1">
                                    <?php echo $sale['item_count']; ?> item<?php echo $sale['item_count'] != 1 ? 's' : ''; ?>
                                    <?php if (!empty($sale['currency']) && $sale['currency'] !== 'ZAR'): ?>
                                        • <?php echo $sale['currency']; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm">
                                    <?php if (!empty($products)): ?>
                                        <?php foreach ($products as $index => $product): ?>
                                            <div class="mb-1">
                                                <span class="font-medium"><?php echo htmlspecialchars($product['item_name']); ?></span>
                                                <span class="text-gray-500 text-xs ml-2">x<?php echo $product['quantity']; ?> @ <?php echo $currencySymbol; ?><?php echo number_format($product['unit_price'], 2); ?></span>
                                            </div>
                                            <?php if ($index == 2 && count($products) > 3): ?>
                                                <div class="text-xs text-gray-500 mt-1">
                                                    +<?php echo (count($products) - 3); ?> more item<?php echo (count($products) - 3) != 1 ? 's' : ''; ?>
                                                </div>
                                                <?php break; ?>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-gray-400">No products found</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($sale['cashier_name'] ?? 'Unknown'); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="badge <?php echo $badgeClass; ?>">
                                    <?php echo ucfirst(htmlspecialchars($sale['payment_method'] ?? 'cash')); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-lg font-bold text-green-600"><?php echo $currencySymbol; ?><?php echo number_format($sale['total_amount'], 2); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="badge <?php echo $statusBadgeClass; ?>">
                                    <?php echo ucfirst(htmlspecialchars($sale['status'] ?? 'completed')); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <button onclick="viewSaleReceipt(<?php echo $sale['id']; ?>)" 
                                        class="text-indigo-600 hover:text-indigo-900 mr-4">
                                    <i class="fas fa-eye mr-1"></i>View
                                </button>
                                <?php if ($sale['status'] === 'completed'): ?>
                                <a href="../receipt.php?sale_id=<?php echo $sale['id']; ?>" target="_blank"
                                   class="text-blue-600 hover:text-blue-900">
                                    <i class="fas fa-receipt mr-1"></i>Receipt
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="px-6 py-4 border-t border-gray-200">
                <div class="flex items-center justify-between">
                    <div class="text-sm text-gray-700">
                        Page <span class="font-medium"><?php echo $currentPage; ?></span> of <span class="font-medium"><?php echo $totalPages; ?></span>
                    </div>
                    <div class="flex space-x-2">
                        <!-- Previous Button -->
                        <?php if ($currentPage > 1): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage - 1])); ?>" 
                           class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                            Previous
                        </a>
                        <?php endif; ?>
                        
                        <!-- Page Numbers -->
                        <?php 
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPages, $currentPage + 2);
                        
                        for ($page = $startPage; $page <= $endPage; $page++): 
                        ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page])); ?>" 
                           class="relative inline-flex items-center px-4 py-2 border text-sm font-medium rounded-md <?php echo $page == $currentPage ? 'bg-blue-600 text-white border-blue-600' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50'; ?>">
                            <?php echo $page; ?>
                        </a>
                        <?php endfor; ?>
                        
                        <!-- Next Button -->
                        <?php if ($currentPage < $totalPages): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $currentPage + 1])); ?>" 
                           class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                            Next
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">No sales found</h3>
                <p class="mt-1 text-sm text-gray-500">
                    No sales found for the selected period.
                </p>
                <div class="mt-6">
                    <a href="reports.php" 
                       class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="fas fa-redo mr-2"></i>Reset Filters
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Sale Receipt Modal -->
    <div id="saleReceiptModal" class="modal fixed inset-0 items-center justify-center p-4 bg-black bg-opacity-60 backdrop-blur-sm z-50">
        <div class="bg-white p-6 rounded-xl shadow-2xl w-full max-w-2xl">
            <h3 id="modalTitle" class="text-2xl font-bold mb-3 text-indigo-600">Sale Receipt</h3>
            <div id="modalItems" class="mb-4 max-h-96 overflow-y-auto">
                <!-- Receipt will be loaded here -->
            </div>
            <div class="flex justify-end space-x-3">
                <button id="printReceiptBtn" class="px-4 py-2 bg-indigo-600 text-white font-semibold rounded-lg hover:bg-indigo-700 transition">
                    <i class="fas fa-print mr-1"></i>Print Receipt
                </button>
                <button id="closeReceiptModal" class="px-4 py-2 bg-gray-500 text-white font-semibold rounded-lg hover:bg-gray-600 transition">
                    <i class="fas fa-times mr-1"></i>Close
                </button>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        };

        let currentSaleId = null;

        // View sale receipt with AJAX
        async function viewSaleReceipt(saleId) {
            currentSaleId = saleId;
            
            // Show loading
            document.getElementById('modalItems').innerHTML = `
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl text-blue-600"></i>
                    <p class="mt-2 text-gray-600">Loading receipt...</p>
                </div>
            `;
            
            openModal('saleReceiptModal');
            
            try {
                const response = await fetch(`ajax/get_receipt_data.php?sale_id=${saleId}`);
                const data = await response.json();
                
                if (data.success && data.data) {
                    const saleData = data.data.sale;
                    const items = data.data.items || [];
                    const currency = data.data.currency || '<?php echo $currencySymbol; ?>';
                    
                    document.getElementById('modalTitle').textContent = `Sale #${saleId} - Receipt`;
                    
                    // Build receipt display
                    let receiptHtml = `
                        <div class="bg-white rounded-lg border border-gray-200 p-4">
                            <div class="text-center mb-4">
                                <h4 class="font-bold text-lg">QUICK POS RECEIPT</h4>
                                <p class="text-sm text-gray-600">Sale #${saleId}</p>
                                <p class="text-sm text-gray-600">${formatDateTime(saleData.sale_time)}</p>
                                <p class="text-sm text-gray-600">Cashier: ${saleData.cashier_name || 'Unknown'}</p>
                            </div>
                            
                            <div class="border-t border-b border-gray-200 py-2">
                                <table class="w-full receipt-table">
                                    <thead>
                                        <tr class="text-left text-xs font-medium text-gray-500 uppercase">
                                            <th class="pb-1 px-2">Item</th>
                                            <th class="pb-1 px-2 text-right">Qty</th>
                                            <th class="pb-1 px-2 text-right">Price</th>
                                            <th class="pb-1 px-2 text-right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                    `;
                    
                    let subtotal = 0;
                    items.forEach((item, index) => {
                        const unitPrice = parseFloat(item.unit_price) || parseFloat(item.price) || 0;
                        const quantity = parseInt(item.quantity) || 1;
                        const itemTotal = unitPrice * quantity;
                        subtotal += itemTotal;
                        
                        const itemName = item.item_name || item.product_name || item.name || 'Unknown Item';
                        
                        receiptHtml += `
                            <tr class="${index % 2 === 0 ? 'bg-gray-50' : 'bg-white'}">
                                <td class="py-2 px-2 text-sm">
                                    <div class="font-medium">${escapeHtml(itemName)}</div>
                                    ${item.sku ? `<div class="text-xs text-gray-500">${item.sku}</div>` : ''}
                                </td>
                                <td class="py-2 px-2 text-sm text-right">${quantity}</td>
                                <td class="py-2 px-2 text-sm text-right">${currency}${unitPrice.toFixed(2)}</td>
                                <td class="py-2 px-2 text-sm font-medium text-right">${currency}${itemTotal.toFixed(2)}</td>
                            </tr>
                        `;
                    });
                    
                    // Calculate tax and total
                    const tax = parseFloat(saleData.tax_amount) || 0;
                    const total = parseFloat(saleData.total_amount) || subtotal;
                    const amountPaid = parseFloat(saleData.amount_paid) || total;
                    const changeGiven = parseFloat(saleData.change_given) || 0;
                    
                    receiptHtml += `
                                    </tbody>
                                </table>
                            </div>
                            
                            <div class="mt-4 space-y-1 text-sm">
                                <div class="flex justify-between">
                                    <span class="font-medium">Subtotal:</span>
                                    <span>${currency}${subtotal.toFixed(2)}</span>
                                </div>
                    `;
                    
                    if (tax > 0) {
                        receiptHtml += `
                                <div class="flex justify-between">
                                    <span class="font-medium">Tax:</span>
                                    <span>${currency}${tax.toFixed(2)}</span>
                                </div>
                        `;
                    }
                    
                    receiptHtml += `
                                <div class="flex justify-between border-t pt-2 mt-2">
                                    <span class="font-bold text-lg">TOTAL:</span>
                                    <span class="font-bold text-lg">${currency}${total.toFixed(2)}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="font-medium">Amount Paid:</span>
                                    <span>${currency}${amountPaid.toFixed(2)}</span>
                                </div>
                                ${changeGiven > 0 ? `
                                <div class="flex justify-between">
                                    <span class="font-medium">Change Given:</span>
                                    <span>${currency}${changeGiven.toFixed(2)}</span>
                                </div>
                                ` : ''}
                                <div class="flex justify-between mt-2 pt-2 border-t">
                                    <span class="font-medium">Payment Method:</span>
                                    <span class="font-medium">${saleData.payment_method || 'Cash'}</span>
                                </div>
                            </div>
                            
                            <div class="mt-6 text-center text-xs text-gray-500">
                                <p>Thank you for your purchase!</p>
                                <p>Receipt ID: ${saleId}</p>
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('modalItems').innerHTML = receiptHtml;
                } else {
                    document.getElementById('modalItems').innerHTML = `
                        <div class="text-center py-8">
                            <i class="fas fa-exclamation-triangle text-2xl text-red-500"></i>
                            <p class="mt-2 text-gray-600">${data.message || 'Failed to load receipt.'}</p>
                        </div>
                    `;
                }
            } catch (error) {
                console.error('Error loading receipt:', error);
                document.getElementById('modalItems').innerHTML = `
                    <div class="text-center py-8">
                        <i class="fas fa-exclamation-triangle text-2xl text-red-500"></i>
                        <p class="mt-2 text-gray-600">Error loading receipt. Please try again.</p>
                    </div>
                `;
            }
        }

        // Print receipt
        document.getElementById('printReceiptBtn').addEventListener('click', () => {
            if (currentSaleId) {
                const receiptWindow = window.open(`../receipt.php?sale_id=${currentSaleId}`, '_blank');
                if (receiptWindow) {
                    receiptWindow.focus();
                } else {
                    alert('Popup blocked! Please allow popups to print receipts.');
                }
            }
        });

        // Close modal
        document.getElementById('closeReceiptModal').addEventListener('click', () => {
            closeModal('saleReceiptModal');
        });

        // Utility functions
        function formatDateTime(dateTime) {
            if (!dateTime) return 'N/A';
            const date = new Date(dateTime);
            return date.toLocaleString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Set default dates if not set
        document.addEventListener('DOMContentLoaded', function() {
            const startDate = document.getElementById('start_date');
            const endDate = document.getElementById('end_date');
            
            if (!startDate.value) {
                const sevenDaysAgo = new Date();
                sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 7);
                startDate.value = sevenDaysAgo.toISOString().split('T')[0];
            }
            
            if (!endDate.value) {
                endDate.value = new Date().toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>
