<?php
/**
 * QuickPOS Cashier - Daily Sales Report (cashier/daily_sales.php)
 * Shows all sales transactions made by the cashier.
 */

require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
require_once '../includes/class.CashManagement.php';
require_once '../includes/class.Product.php';

// Security Check (Must be logged in as Cashier or Admin)
check_login();
check_role(['cashier', 'admin']);

// Initialize models
$userModel = new User($pdo);
$cashManagement = new CashManagement($pdo);
$productModel = new Product($pdo);

// Fetch current user
$currentUser = $userModel->getUserById($_SESSION['user_id']);
$userName = htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname']);
$cashier_id = $_SESSION['user_id'];

// Get filter parameters
$date = $_GET['date'] ?? date('Y-m-d');
$payment_method = $_GET['payment_method'] ?? '';
$search_term = $_GET['search'] ?? '';

// Build WHERE clause for filtering
$whereClauses = ["s.cashier_id = :cashier_id"];
$params = [':cashier_id' => $cashier_id];

if (!empty($date)) {
    $whereClauses[] = "DATE(s.sale_time) = :date";
    $params[':date'] = $date;
}

if (!empty($payment_method) && $payment_method !== 'all') {
    $whereClauses[] = "s.payment_method = :payment_method";
    $params[':payment_method'] = $payment_method;
}

if (!empty($search_term)) {
    if (is_numeric($search_term)) {
        $whereClauses[] = "s.id LIKE :search";
        $params[':search'] = "%$search_term%";
    } else {
        // Search by product name in sale items
        $whereClauses[] = "s.id IN (SELECT DISTINCT si.sale_id FROM sale_items si 
                                   JOIN Products p ON si.product_id = p.id 
                                   WHERE p.item_name LIKE :search)";
        $params[':search'] = "%$search_term%";
    }
}

$whereSQL = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

// Fetch sales data with filters
try {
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

    // Fetch sales with item count and first product name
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
                    (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) as item_count,
                    (SELECT p.item_name FROM sale_items si 
                     JOIN Products p ON si.product_id = p.id 
                     WHERE si.sale_id = s.id LIMIT 1) as first_product_name
                 FROM sales s 
                 $whereSQL
                 ORDER BY s.sale_time DESC 
                 LIMIT :offset, :perPage";

    $stmt = $pdo->prepare($salesSql);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
    
    // Bind other parameters
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    
    $stmt->execute();
    $sales = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get today's totals
    $todaySql = "SELECT 
                    COUNT(*) as transaction_count,
                    COALESCE(SUM(total_amount), 0) as total_sales,
                    COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END), 0) as cash_sales,
                    COALESCE(SUM(CASE WHEN payment_method = 'card' THEN total_amount ELSE 0 END), 0) as card_sales
                 FROM sales 
                 WHERE cashier_id = ? AND DATE(sale_time) = ?";
    
    $stmt = $pdo->prepare($todaySql);
    $stmt->execute([$cashier_id, $date]);
    $todayTotals = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Add mobile_sales as 0 since your system doesn't have it
    $todayTotals['mobile_sales'] = 0;

    // Get payment method totals for selected date
    $paymentTotalsSql = "SELECT 
                            payment_method,
                            COUNT(*) as count,
                            COALESCE(SUM(total_amount), 0) as total
                         FROM sales 
                         WHERE cashier_id = ? AND DATE(sale_time) = ?
                         GROUP BY payment_method";
    
    $stmt = $pdo->prepare($paymentTotalsSql);
    $stmt->execute([$cashier_id, $date]);
    $paymentTotals = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get unique payment methods for filter dropdown
    $paymentMethodsSql = "SELECT DISTINCT payment_method FROM sales WHERE cashier_id = ? ORDER BY payment_method";
    $stmt = $pdo->prepare($paymentMethodsSql);
    $stmt->execute([$cashier_id]);
    $uniquePaymentMethods = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

} catch (PDOException $e) {
    error_log("Daily Sales Error: " . $e->getMessage());
    $sales = [];
    $todayTotals = ['transaction_count' => 0, 'total_sales' => 0, 'cash_sales' => 0, 'card_sales' => 0, 'mobile_sales' => 0];
    $paymentTotals = [];
    $uniquePaymentMethods = [];
    $totalCount = 0;
    $totalPages = 1;
    $currentPage = 1;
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
    <title>Daily Sales | QuickPOS Cashier</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Add SheetJS for Excel export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <!-- Add jsPDF for PDF export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.25/jspdf.plugin.autotable.min.js"></script>
    <style>
        body{background:var(--bg)!important;color:var(--text)!important}
        .table-row-hover:hover {
            background-color: #f1f5f9;
        }
        .stats-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stats-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }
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
        .product-name {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background-color: white !important;
            }
            main {
                padding: 0 !important;
                max-width: 100% !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            th, td {
                padding: 8px !important;
                border: 1px solid #ddd !important;
            }
        }
    </style>
</head>
<body class="min-h-screen">
    <!-- Header -->
    <header class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-10 no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center space-x-4 mb-4 sm:mb-0">
                    <a href="index.php" class="text-blue-600 hover:text-blue-800 transition duration-150">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </a>
                    <div>
                        <h1 class="text-xl font-bold text-gray-900">Daily Sales Report</h1>
                        <p class="text-sm text-gray-600">View and filter your sales transactions</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4 text-sm">
                    <span class="text-gray-600">Welcome, <?php echo $userName; ?></span>
                    <span class="text-gray-500">|</span>
                    <a href="../logout.php" class="text-red-600 hover:text-red-800 transition duration-150">
                        <i class="fas fa-sign-out-alt mr-1"></i>Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <!-- Success/Error Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></span>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative" role="alert">
                <span class="block sm:inline"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></span>
            </div>
        <?php endif; ?>

        <!-- Today's Summary Cards -->
        <div class="mb-8">
            <h2 class="text-2xl font-light text-gray-900 mb-4">Sales Summary for <?php echo date('F j, Y', strtotime($date)); ?></h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="stats-card bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-lg bg-blue-100 text-blue-600 mr-4">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-600">Transactions</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $todayTotals['transaction_count']; ?></p>
                        </div>
                    </div>
                </div>

                <div class="stats-card bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-lg bg-green-100 text-green-600 mr-4">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Sales</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $currencySymbol;?><?php echo number_format($todayTotals['total_sales'], 2); ?></p>
                        </div>
                    </div>
                </div>

                <div class="stats-card bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-lg bg-emerald-100 text-emerald-600 mr-4">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-600">Cash Sales</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $currencySymbol;?><?php echo number_format($todayTotals['cash_sales'], 2); ?></p>
                        </div>
                    </div>
                </div>

                <div class="stats-card bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-lg bg-indigo-100 text-indigo-600 mr-4">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-600">Card Sales</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $currencySymbol;?><?php echo number_format($todayTotals['card_sales'], 2); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="mb-8 bg-white rounded-xl shadow-sm border border-gray-100 p-6 no-print">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">Filter Transactions</h2>
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label for="date" class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                    <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <div>
                    <label for="payment_method" class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                    <select id="payment_method" name="payment_method" 
                            class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                        <option value="all">All Methods</option>
                        <?php foreach ($uniquePaymentMethods as $method): ?>
                            <option value="<?php echo htmlspecialchars($method); ?>" <?php echo $payment_method === $method ? 'selected' : ''; ?>>
                                <?php echo ucfirst(htmlspecialchars($method)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search_term); ?>" 
                           placeholder="Sale ID or Product Name..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <div class="flex items-end space-x-2">
                    <button type="submit" 
                            class="w-full px-4 py-2 bg-blue-600 text-white font-medium rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="fas fa-filter mr-2"></i>Apply Filters
                    </button>
                    <a href="daily_sales.php" 
                       class="px-4 py-2 bg-gray-200 text-gray-700 font-medium rounded-md hover:bg-gray-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500">
                        <i class="fas fa-redo mr-2"></i>Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Payment Method Breakdown -->
        <?php if (!empty($paymentTotals)): ?>
        <div class="mb-8 no-print">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Payment Method Breakdown for <?php echo date('F j, Y', strtotime($date)); ?></h3>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <?php foreach ($paymentTotals as $payment): 
                    $badgeClass = 'badge-cash';
                    if ($payment['payment_method'] === 'card') $badgeClass = 'badge-card';
                ?>
                <div class="bg-white rounded-lg border border-gray-200 p-4">
                    <div class="flex justify-between items-center">
                        <div>
                            <span class="badge <?php echo $badgeClass; ?> mb-2">
                                <?php echo ucfirst(htmlspecialchars($payment['payment_method'])); ?>
                            </span>
                            <p class="text-sm text-gray-600"><?php echo $payment['count']; ?> transactions</p>
                        </div>
                        <div class="text-right">
                            <p class="text-lg font-bold text-gray-900"><?php echo $currencySymbol;?><?php echo number_format($payment['total'], 2); ?></p>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Export and Print Buttons -->
        <div class="mb-8 bg-white rounded-xl shadow-sm border border-gray-100 p-6 no-print">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Export & Print Options</h3>
            <div class="flex flex-wrap gap-4">
                <button onclick="exportToExcel()" 
                        class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-green-600 hover:bg-green-700">
                    <i class="fas fa-file-excel mr-2"></i>Export to Excel
                </button>
                <button onclick="exportToPDF()" 
                        class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-red-600 hover:bg-red-700">
                    <i class="fas fa-file-pdf mr-2"></i>Export to PDF
                </button>
                <button onclick="window.print()" 
                        class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                    <i class="fas fa-print mr-2"></i>Print Report
                </button>
                <button onclick="exportToCSV()" 
                        class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                    <i class="fas fa-file-csv mr-2"></i>Export to CSV
                </button>
            </div>
        </div>

        <!-- Sales Table -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-xl font-semibold text-gray-900">Sales Transactions</h2>
                    <p class="text-sm text-gray-600 mt-1 sm:mt-0">
                        Showing <?php echo count($sales); ?> of <?php echo $totalCount; ?> transactions
                    </p>
                </div>
            </div>

            <?php if (count($sales) > 0): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200" id="salesTable">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sale Details</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Product(s)</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($sales as $sale): 
                            $badgeClass = 'badge-cash';
                            if ($sale['payment_method'] === 'card') $badgeClass = 'badge-card';
                            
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
                                                <span class="text-gray-500 text-xs ml-2">x<?php echo $product['quantity']; ?> @ <?php echo $currencySymbol;?><?php echo number_format($product['unit_price'], 2); ?></span>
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
                                <span class="badge <?php echo $badgeClass; ?>">
                                    <?php echo ucfirst(htmlspecialchars($sale['payment_method'] ?? 'cash')); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-lg font-bold text-green-600"><?php echo $currencySymbol;?><?php echo number_format($sale['total_amount'], 2); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="badge <?php echo $statusBadgeClass; ?>">
                                    <?php echo ucfirst(htmlspecialchars($sale['status'] ?? 'completed')); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium no-print">
                                <button onclick="viewSaleDetails(<?php echo $sale['id']; ?>)" 
                                        class="text-blue-600 hover:text-blue-900 mr-4">
                                    <i class="fas fa-eye mr-1"></i>View
                                </button>
                                <?php if ($sale['status'] === 'completed'): ?>
                                <a href="../receipt.php?sale_id=<?php echo $sale['id']; ?>" target="_blank"
                                   class="text-indigo-600 hover:text-indigo-900">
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
            <div class="px-6 py-4 border-t border-gray-200 no-print">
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
                    <?php echo empty($date) || $date === date('Y-m-d') ? 
                        "You haven't made any sales for " . date('F j, Y', strtotime($date)) : 
                        "No sales found for " . date('F j, Y', strtotime($date)); ?>
                </p>
                <div class="mt-6">
                    <a href="daily_sales.php" 
                       class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        <i class="fas fa-redo mr-2"></i>Reset Filters
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="mt-12 py-4 border-t border-gray-200 no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center text-sm text-gray-500">
            &copy; <?php echo date('Y'); ?> QuickPOS - Cashier Panel. All rights reserved.
        </div>
    </footer>

    <!-- Sale Details Modal -->
    <div id="saleDetailsModal" class="modal fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full hidden z-50">
        <div class="relative top-20 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex justify-between items-center pb-3 border-b">
                    <h3 class="text-xl font-semibold text-gray-900">Sale Details</h3>
                    <button onclick="closeModal('saleDetailsModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                
                <div id="saleDetailsContent" class="mt-4">
                    <!-- Sale details will be loaded here via JavaScript -->
                </div>
                
                <div class="flex justify-end pt-4">
                    <button onclick="closeModal('saleDetailsModal')" 
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md transition duration-200">
                        Close
                    </button>
                    <button onclick="printSaleDetails()" 
                            class="px-4 py-2 text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 rounded-md transition duration-200 ml-2">
                        <i class="fas fa-print mr-1"></i>Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.remove('hidden');
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.add('hidden');
            }
        }

        // View sale details with proper AJAX call
        function viewSaleDetails(saleId) {
            // Show loading
            document.getElementById('saleDetailsContent').innerHTML = `
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl text-blue-600"></i>
                    <p class="mt-2 text-gray-600">Loading sale details...</p>
                </div>
            `;
            
            openModal('saleDetailsModal');
            
            // Fetch sale details via AJAX
            fetch(`/ajax/get_sale_details.php?sale_id=${saleId}&cashier_id=<?php echo $cashier_id; ?>`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        const sale = data.sale;
                        const items = data.items;
                        
                        let itemsHtml = '';
                        if (items && items.length > 0) {
                            items.forEach(item => {
                                itemsHtml += `
                                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                                        <td class="py-3 px-2">${escapeHtml(item.product_name || 'Unknown Product')}</td>
                                        <td class="py-3 px-2 text-center">${item.quantity || 1}</td>
                                        <td class="py-3 px-2 text-right">$${parseFloat(item.unit_price || 0).toFixed(2)}</td>
                                        <td class="py-3 px-2 text-right">$${parseFloat(item.subtotal || 0).toFixed(2)}</td>
                                    </tr>
                                `;
                            });
                        } else {
                            itemsHtml = `
                                <tr>
                                    <td colspan="4" class="py-3 px-2 text-center text-gray-500">No items found for this sale</td>
                                </tr>
                            `;
                        }
                        
                        document.getElementById('saleDetailsContent').innerHTML = `
                            <div class="space-y-6" id="saleDetailsPrint">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="bg-gray-50 p-4 rounded-lg">
                                        <h4 class="font-medium text-gray-900 mb-2">Sale Information</h4>
                                        <div class="space-y-1 text-sm">
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Sale ID:</span>
                                                <span class="font-medium">#${sale.id}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Receipt #:</span>
                                                <span class="font-medium">${sale.receipt_number || 'N/A'}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Date & Time:</span>
                                                <span>${new Date(sale.sale_time).toLocaleString()}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Payment Method:</span>
                                                <span class="font-medium">${sale.payment_method || 'cash'}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Status:</span>
                                                <span class="font-medium ${sale.status === 'completed' ? 'text-green-600' : sale.status === 'refunded' ? 'text-yellow-600' : 'text-red-600'}">${sale.status || 'completed'}</span>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="bg-gray-50 p-4 rounded-lg">
                                        <h4 class="font-medium text-gray-900 mb-2">Amount Details</h4>
                                        <div class="space-y-1 text-sm">
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Subtotal:</span>
                                                <span class="font-medium">$${parseFloat(sale.subtotal || 0).toFixed(2)}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Tax Amount:</span>
                                                <span class="font-medium">$${parseFloat(sale.tax_amount || 0).toFixed(2)}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Total Amount:</span>
                                                <span class="font-bold">$${parseFloat(sale.total_amount || 0).toFixed(2)}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Amount Paid:</span>
                                                <span class="font-medium">$${parseFloat(sale.amount_paid || 0).toFixed(2)}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-gray-600">Change Given:</span>
                                                <span class="font-medium">$${parseFloat(sale.change_given || 0).toFixed(2)}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div>
                                    <h4 class="font-medium text-gray-900 mb-3">Items Purchased (${items.length} items)</h4>
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-gray-200">
                                            <thead class="bg-gray-100">
                                                <tr>
                                                    <th class="py-2 px-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                                                    <th class="py-2 px-2 text-center text-xs font-medium text-gray-500 uppercase">Qty</th>
                                                    <th class="py-2 px-2 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                                                    <th class="py-2 px-2 text-right text-xs font-medium text-gray-500 uppercase">Subtotal</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${itemsHtml}
                                                <tr class="border-t border-gray-300 font-bold">
                                                    <td colspan="3" class="py-3 px-2 text-right">Total:</td>
                                                    <td class="py-3 px-2 text-right text-green-600">$${parseFloat(sale.total_amount).toFixed(2)}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        `;
                    } else {
                        document.getElementById('saleDetailsContent').innerHTML = `
                            <div class="text-center py-8">
                                <i class="fas fa-exclamation-triangle text-2xl text-red-500"></i>
                                <p class="mt-2 text-gray-600">${data.message || 'Failed to load sale details.'}</p>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    document.getElementById('saleDetailsContent').innerHTML = `
                        <div class="text-center py-8">
                            <i class="fas fa-exclamation-triangle text-2xl text-red-500"></i>
                            <p class="mt-2 text-gray-600">Error loading sale details. Please try again.</p>
                            <p class="text-sm text-gray-500 mt-1">Make sure get_sale_details.php exists and is working.</p>
                        </div>
                    `;
                });
        }

        // Print sale details
        function printSaleDetails() {
            const content = document.getElementById('saleDetailsPrint');
            if (!content) return;
            
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>Sale Details</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        h3 { color: #333; border-bottom: 2px solid #4F46E5; padding-bottom: 10px; }
                        .section { margin-bottom: 20px; }
                        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                        th { background-color: #f3f4f6; padding: 8px; text-align: left; border: 1px solid #ddd; }
                        td { padding: 8px; border: 1px solid #ddd; }
                        .total-row { font-weight: bold; background-color: #f0fdf4; }
                        .amount { text-align: right; }
                    </style>
                </head>
                <body>
                    ${content.innerHTML}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        // Export functions
        function exportToExcel() {
            const table = document.getElementById('salesTable');
            const ws = XLSX.utils.table_to_sheet(table);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Sales Report");
            
            const dateStr = '<?php echo date("Y-m-d"); ?>';
            XLSX.writeFile(wb, `sales_report_${dateStr}.xlsx`);
        }

        function exportToCSV() {
            const table = document.getElementById('salesTable');
            const ws = XLSX.utils.table_to_sheet(table);
            const csv = XLSX.utils.sheet_to_csv(ws);
            
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement("a");
            const url = URL.createObjectURL(blob);
            
            link.setAttribute("href", url);
            link.setAttribute("download", `sales_report_${new Date().toISOString().split('T')[0]}.csv`);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        function exportToPDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF('p', 'pt', 'a4');
            const dateStr = '<?php echo date("F j, Y"); ?>';
            
            // Title
            doc.setFontSize(18);
            doc.text(`Sales Report - ${dateStr}`, 40, 40);
            
            // Summary
            doc.setFontSize(12);
            doc.text(`Transactions: <?php echo $todayTotals['transaction_count']; ?>`, 40, 70);
            doc.text(`Total Sales: <?php echo $currencySymbol;?><?php echo number_format($todayTotals['total_sales'], 2); ?>`, 40, 90);
            doc.text(`Cash Sales: <?php echo $currencySymbol;?><?php echo number_format($todayTotals['cash_sales'], 2); ?>`, 40, 110);
            doc.text(`Card Sales: <?php echo $currencySymbol;?><?php echo number_format($todayTotals['card_sales'], 2); ?>`, 40, 130);
            
            // Table data
            const table = document.getElementById('salesTable');
            const rows = table.querySelectorAll('tbody tr');
            const data = [];
            
            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                if (cells.length > 0) {
                    const rowData = [];
                    // Skip actions column (last one)
                    for (let i = 0; i < cells.length - 1; i++) {
                        rowData.push(cells[i].innerText.trim());
                    }
                    data.push(rowData);
                }
            });
            
            // Table headers
            const headers = [];
            const ths = table.querySelectorAll('thead th');
            ths.forEach((th, index) => {
                if (index < ths.length - 1) { // Skip actions column
                    headers.push(th.innerText.trim());
                }
            });
            
            // Add table
            doc.autoTable({
                head: [headers],
                body: data,
                startY: 150,
                styles: { fontSize: 9 },
                headStyles: { fillColor: [79, 70, 229] }
            });
            
            doc.save(`sales_report_${dateStr.replace(/ /g, '_')}.pdf`);
        }

        // Simple HTML escape function
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Initialize date picker to today if empty
        document.addEventListener('DOMContentLoaded', function() {
            const dateInput = document.getElementById('date');
            if (!dateInput.value) {
                dateInput.value = new Date().toISOString().split('T')[0];
            }
        });
    </script>
</body>
</html>