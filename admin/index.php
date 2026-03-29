<?php
/**
 * QuickPOS ERP Admin Dashboard (admin/index.php)
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';

check_login();
check_role(['admin']);

global $pdo;
$userModel = new User($pdo);
$currentUser = $userModel->getUserById((int)($_SESSION['user_id'] ?? 0));
$userName = ($currentUser && isset($currentUser['firstname']))
    ? htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname'])
    : 'Admin';

// ── Quick stats ──────────────────────────────────────────────
$stats = [];
try {
    $stats['products']  = $pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn();
    $stats['sales_today'] = $pdo->query("SELECT COUNT(*) FROM sales WHERE DATE(sale_time)=CURDATE()")->fetchColumn();
    $stats['revenue_today'] = $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(sale_time)=CURDATE()")->fetchColumn();
    $stats['low_stock'] = $pdo->query("SELECT COUNT(*) FROM products WHERE quantity<=5 AND is_active=1")->fetchColumn();
    $stats['users']     = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['suppliers'] = $pdo->query("SELECT COUNT(*) FROM suppliers WHERE is_active=1")->fetchColumn() ?? 0;
    $stats['purchases_pending'] = $pdo->query("SELECT COUNT(*) FROM purchases WHERE payment_status!='paid'")->fetchColumn() ?? 0;
    $stats['expenses_month'] = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date)=MONTH(CURDATE())")->fetchColumn() ?? 0;
} catch (Exception $e) {
    $stats = array_fill_keys(['products','sales_today','revenue_today','low_stock','users','suppliers','purchases_pending','expenses_month'], 0);
}

$currencySymbol = $currencySymbol ?? 'R';

$groups = [
    [
        'title' => 'User Management',
        'url'   => 'user_management.php',
        'color' => 'from-violet-600 to-purple-700',
        'icon'  => '👤',
        'modules' => ['Users', 'Roles', 'Commission Agents', 'Customer Groups'],
        'badge' => $stats['users'] . ' users',
    ],
    [
        'title' => 'CRM & Partners',
        'url'   => 'crm.php',
        'color' => 'from-blue-600 to-blue-700',
        'icon'  => '🤝',
        'modules' => ['Suppliers', 'Customers', 'Customer Groups', 'Import Contacts'],
        'badge' => $stats['suppliers'] . ' suppliers',
    ],
    [
        'title' => 'Catalog',
        'url'   => 'catalog.php',
        'color' => 'from-emerald-600 to-teal-700',
        'icon'  => '📦',
        'modules' => ['Products', 'Variations', 'Units', 'Categories', 'Brands', 'Warranties', 'Price Groups', 'Import', 'Labels'],
        'badge' => $stats['products'] . ' products',
    ],
    [
        'title' => 'Purchases',
        'url'   => 'purchases.php',
        'color' => 'from-orange-500 to-amber-600',
        'icon'  => '🛒',
        'modules' => ['List Purchases', 'Add Purchase', 'Purchase Returns', 'Purchase Payments'],
        'badge' => $stats['purchases_pending'] . ' pending',
    ],
    [
        'title' => 'Sales & POS',
        'url'   => 'sales_pos.php',
        'color' => 'from-indigo-600 to-blue-700',
        'icon'  => '🧾',
        'modules' => ['All Sales', 'Add Sale', 'Smart Invoice', 'POS List', 'Drafts', 'Quotations', 'Returns', 'Discounts', 'Shipments'],
        'badge' => $stats['sales_today'] . ' sales today',
    ],
    [
        'title' => 'Stock',
        'url'   => 'stock.php',
        'color' => 'from-cyan-600 to-sky-700',
        'icon'  => '🏭',
        'modules' => ['Stock Transfers', 'Stock Adjustments', 'Stock Report', 'Low Stock Alerts'],
        'badge' => $stats['low_stock'] . ' low stock',
    ],
    [
        'title' => 'Expenses',
        'url'   => 'expenses.php',
        'color' => 'from-rose-600 to-red-700',
        'icon'  => '💸',
        'modules' => ['List Expenses', 'Add Expense', 'Expense Categories'],
        'badge' => $currencySymbol . number_format((float)$stats['expenses_month'], 2) . ' this month',
    ],
    [
        'title' => 'Reports',
        'url'   => 'reports_hub.php',
        'color' => 'from-amber-500 to-yellow-600',
        'icon'  => '📊',
        'modules' => ['P&L', 'Purchase & Sale', 'Tax', 'Stock', 'Trending', 'Sales Rep', 'Register', '15+ reports'],
        'badge' => 'P&L, Tax, Stock & more',
    ],
    [
        'title' => 'Online Orders',
        'url'   => 'online_orders.php',
        'color' => 'from-teal-600 to-cyan-700',
        'icon'  => '🏪',
        'modules' => ['Pending Orders', 'Confirm & Dispatch', 'Delivery Tracking', 'Order History'],
        'badge' => 'Store orders',
    ],
    [
        'title' => 'System',
        'url'   => 'system.php',
        'color' => 'from-gray-600 to-slate-700',
        'icon'  => '⚙️',
        'modules' => ['Business Settings', 'Locations', 'Invoice Settings', 'Barcode', 'Tax Rates', 'Notification Templates', 'Activity Log', 'E-commerce'],
        'badge' => 'Settings & config',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ERP Dashboard | QuickPOS</title>
<script src="../assets/js/theme.js"></script>
<link  rel="stylesheet" href="../assets/css/themes.css">
<script src="https://cdn.tailwindcss.com"></script>
<style>
/* Dashboard theme overrides — respect CSS vars */
body { font-family: 'Inter', system-ui, sans-serif; background: var(--bg); color: var(--text); }
.group-card { transition: all .2s; }
.group-card:hover { transform: translateY(-3px); box-shadow: 0 12px 30px var(--shadow); }
.chip { background: rgba(255,255,255,.15); border-radius: 999px; padding: 1px 8px; font-size: 11px; white-space: nowrap; }

/* KPI cards theme-aware */
.kpi-box { background: var(--card) !important; border: 1px solid var(--border) !important; color: var(--text) !important; }
.kpi-box p { color: var(--muted) !important; }
.kpi-box .kv { color: var(--text) !important; }

/* Quick links theme-aware */
.ql-link { background: var(--card) !important; border-color: var(--border) !important; color: var(--text) !important; }
.ql-link:hover { border-color: var(--accent) !important; }

/* Section title */
.sec-title { color: var(--text2) !important; }

/* Glass theme extra glow on group cards */
[data-theme="glass"] .group-card {
    backdrop-filter: blur(16px);
    border: 1px solid rgba(255,255,255,.12) !important;
}
</style>
</head>
<body class="min-h-screen">

<?php include 'admin_nav.php'; ?>

<main class="max-w-7xl mx-auto px-4 py-8">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-800">Welcome back, <?= $userName ?> 👋</h1>
            <p class="text-gray-500 mt-1"><?= date('l, d F Y') ?></p>
        </div>
        <a href="../pos.php" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-xl font-semibold transition shadow">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 11h.01M12 11h.01M15 11h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Open POS
        </a>
    </div>

    <!-- KPI Row -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-8">
        <?php $kpis = [
            ['label'=>'Revenue Today',    'value'=>$currencySymbol.number_format((float)$stats['revenue_today'],2), 'color'=>'text-emerald-600','bg'=>'bg-emerald-50','icon'=>'💰'],
            ['label'=>'Sales Today',      'value'=>$stats['sales_today'],     'color'=>'text-indigo-600', 'bg'=>'bg-indigo-50',  'icon'=>'🧾'],
            ['label'=>'Low Stock Items',  'value'=>$stats['low_stock'],       'color'=>'text-rose-600',   'bg'=>'bg-rose-50',    'icon'=>'⚠️'],
            ['label'=>'Expenses (Month)', 'value'=>$currencySymbol.number_format((float)$stats['expenses_month'],2),'color'=>'text-amber-600','bg'=>'bg-amber-50','icon'=>'💸'],
        ]; ?>
        <?php foreach ($kpis as $k): ?>
        <div class="<?= $k['bg'] ?> rounded-xl p-4 flex items-center gap-3">
            <span class="text-2xl"><?= $k['icon'] ?></span>
            <div>
                <p class="text-xs text-gray-500"><?= $k['label'] ?></p>
                <p class="<?= $k['color'] ?> font-bold text-lg leading-tight"><?= $k['value'] ?></p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Module Groups Grid -->
    <h2 class="text-lg font-semibold text-gray-700 mb-4">ERP Modules</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($groups as $g): ?>
        <a href="<?= $g['url'] ?>"
           class="group-card bg-gradient-to-br <?= $g['color'] ?> text-white rounded-2xl p-5 flex flex-col gap-3 hover:shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <span class="text-3xl"><?= $g['icon'] ?></span>
                    <h3 class="text-xl font-bold mt-1"><?= $g['title'] ?></h3>
                </div>
                <span class="chip opacity-80"><?= $g['badge'] ?></span>
            </div>
            <div class="flex flex-wrap gap-1 mt-1">
                <?php foreach ($g['modules'] as $m): ?>
                <span class="chip"><?= $m ?></span>
                <?php endforeach; ?>
            </div>
            <div class="flex items-center justify-end text-sm font-semibold opacity-90 mt-1">
                Open Module →
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Quick Links Row -->
    <div class="mt-8 grid grid-cols-2 sm:grid-cols-4 gap-3">
        <?php $quick = [
            ['label'=>'Add Product',    'url'=>'catalog.php?tab=add',       'icon'=>'➕'],
            ['label'=>'New Purchase',   'url'=>'purchases.php?tab=add',     'icon'=>'📥'],
            ['label'=>'Add Customer',   'url'=>'crm.php?tab=customers',     'icon'=>'👥'],
            ['label'=>'P&L Report',     'url'=>'reports_hub.php?tab=pl',    'icon'=>'📈'],
        ]; ?>
        <?php foreach ($quick as $q): ?>
        <a href="<?= $q['url'] ?>" class="bg-white rounded-xl border border-gray-200 hover:border-indigo-400 hover:shadow p-3 flex items-center gap-2 text-sm font-medium text-gray-700 transition">
            <span class="text-lg"><?= $q['icon'] ?></span><?= $q['label'] ?>
        </a>
        <?php endforeach; ?>
    </div>
</main>

<footer class="mt-12 py-4 border-t border-gray-200 text-center text-xs text-gray-400">
    &copy; <?= date('Y') ?> QuickPOS ERP &mdash; All rights reserved.
</footer>
</body>
</html>
