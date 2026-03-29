<?php
/**
 * QuickPOS ERP – Reports Hub (admin/reports_hub.php)
 * 15+ reports: P&L, Purchase & Sale, Tax, Supplier/Customer,
 * Stock, Adjustments, Trending, Items, Product Buy/Sell,
 * Payments, Expense, Register, Sales Rep, Activity Log
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab  = $_GET['tab'] ?? 'pl';
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$currencySymbol = $currencySymbol ?? 'R';

// ── Helper ────────────────────────────────────────────────────
function qFetch(PDO $pdo, string $sql, array $params=[]): array {
    try { $s=$pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); }
    catch(Exception $e){ return []; }
}
function qVal(PDO $pdo, string $sql, array $params=[]) {
    try { $s=$pdo->prepare($sql); $s->execute($params); return $s->fetchColumn(); }
    catch(Exception $e){ return 0; }
}

// Date params reused
$dp = [$from.' 00:00:00', $to.' 23:59:59'];
$dp2= [$from, $to];

// ── P&L ──────────────────────────────────────────────────────
$totalRevenue = qVal($pdo,"SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE sale_time BETWEEN ? AND ?", $dp);
$totalCOGS    = qVal($pdo,"SELECT COALESCE(SUM(si.quantity*p.cost_price),0) FROM sale_items si JOIN products p ON si.product_id=p.id JOIN sales s ON si.sale_id=s.id WHERE s.sale_time BETWEEN ? AND ?", $dp);
$totalExpenses= qVal($pdo,"SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?", $dp2);
$grossProfit  = $totalRevenue - $totalCOGS;
$netProfit    = $grossProfit - $totalExpenses;
$grossMargin  = $totalRevenue>0 ? round(($grossProfit/$totalRevenue)*100,1) : 0;

// ── Purchase & Sale ───────────────────────────────────────────
$purchaseSale = qFetch($pdo,"
    SELECT DATE(s.sale_time) as day,
           COALESCE(SUM(s.total_amount),0) as sale_total,
           COALESCE((SELECT SUM(p2.total_amount) FROM purchases p2 WHERE p2.purchase_date=DATE(s.sale_time)),0) as purchase_total
    FROM sales s WHERE s.sale_time BETWEEN ? AND ?
    GROUP BY DATE(s.sale_time) ORDER BY day", $dp);

// ── Tax ───────────────────────────────────────────────────────
$taxReport = qFetch($pdo,"SELECT DATE(sale_time) as day, COALESCE(SUM(tax_amount),0) as tax_collected, COUNT(*) as sale_count FROM sales WHERE sale_time BETWEEN ? AND ? GROUP BY DATE(sale_time) ORDER BY day", $dp);
$totalTax  = array_sum(array_column($taxReport,'tax_collected'));

// ── Supplier & Customer ───────────────────────────────────────
$supplierReport = qFetch($pdo,"SELECT s.supplier_name, COUNT(p.id) as orders, COALESCE(SUM(p.total_amount),0) as total_purchased, COALESCE(SUM(p.amount_paid),0) as total_paid FROM suppliers s LEFT JOIN purchases p ON p.supplier_id=s.id WHERE s.is_active=1 GROUP BY s.id ORDER BY total_purchased DESC");
$customerReport = qFetch($pdo,"SELECT u.firstname, u.lastname, u.email, COUNT(s.id) as sales_count, COALESCE(SUM(s.total_amount),0) as total_spent FROM users u JOIN sales s ON s.user_id=u.id WHERE s.sale_time BETWEEN ? AND ? GROUP BY u.id ORDER BY total_spent DESC", $dp);

// ── Stock ─────────────────────────────────────────────────────
$stockReport = qFetch($pdo,"SELECT p.sku, p.item_name, c.category_name, p.quantity, p.cost_price, p.selling_price, (p.quantity*p.cost_price) as stock_value FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE p.is_active=1 ORDER BY p.item_name");

// ── Stock Adjustment ─────────────────────────────────────────
$adjReport = qFetch($pdo,"SELECT sa.reference_no, sa.adjustment_date, sa.reason, COUNT(sai.id) as items_adjusted, SUM(ABS(sai.qty_adjusted)) as total_units FROM stock_adjustments sa LEFT JOIN stock_adjustment_items sai ON sai.adjustment_id=sa.id GROUP BY sa.id ORDER BY sa.adjustment_date DESC LIMIT 200");

// ── Trending Products ─────────────────────────────────────────
$trending = qFetch($pdo,"SELECT p.item_name, p.sku, SUM(si.quantity) as units_sold, SUM(si.total_price) as revenue FROM sale_items si JOIN products p ON si.product_id=p.id JOIN sales s ON si.sale_id=s.id WHERE s.sale_time BETWEEN ? AND ? GROUP BY p.id ORDER BY units_sold DESC LIMIT 30", $dp);

// ── Items Report ──────────────────────────────────────────────
$itemsReport = qFetch($pdo,"SELECT p.item_name, p.sku, c.category_name, SUM(si.quantity) as units_sold, COALESCE(SUM(si.total_price),0) as revenue, COALESCE(SUM(si.quantity*p.cost_price),0) as cogs, COALESCE(SUM(si.total_price - si.quantity*p.cost_price),0) as profit FROM sale_items si JOIN products p ON si.product_id=p.id LEFT JOIN categories c ON p.category_id=c.id JOIN sales s ON si.sale_id=s.id WHERE s.sale_time BETWEEN ? AND ? GROUP BY p.id ORDER BY revenue DESC", $dp);

// ── Sell Payments ─────────────────────────────────────────────
$sellPayments = qFetch($pdo,"SELECT payment_method, COUNT(*) as count, COALESCE(SUM(total_amount),0) as total FROM sales WHERE sale_time BETWEEN ? AND ? GROUP BY payment_method ORDER BY total DESC", $dp);

// ── Expense Report ────────────────────────────────────────────
$expReport = qFetch($pdo,"SELECT ec.name as category, SUM(e.amount) as total, COUNT(*) as count FROM expenses e LEFT JOIN expense_categories ec ON e.expense_category_id=ec.id WHERE e.expense_date BETWEEN ? AND ? GROUP BY ec.id ORDER BY total DESC", $dp2);

// ── Register Report ───────────────────────────────────────────
$registerReport = qFetch($pdo,"SELECT cs.id, u.firstname, u.lastname, cs.start_time, cs.end_time, cs.starting_cash, cs.actual_cash, cs.status FROM cashier_sessions cs LEFT JOIN users u ON cs.cashier_id=u.id ORDER BY cs.start_time DESC LIMIT 100");

// ── Sales Rep ────────────────────────────────────────────────
$salesRepReport = qFetch($pdo,"SELECT u.firstname, u.lastname, u.role, COUNT(s.id) as sales_count, COALESCE(SUM(s.total_amount),0) as total_sales FROM users u LEFT JOIN sales s ON s.cashier_id=u.id WHERE s.sale_time BETWEEN ? AND ? GROUP BY u.id ORDER BY total_sales DESC", $dp);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports Hub | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.4rem 1rem;border-radius:.4rem;font-size:.8rem;font-weight:600;cursor:pointer;transition:all .15s;white-space:nowrap}
.tab-btn.active{background:#b45309;color:#fff}
.tab-btn:not(.active){background:#fef3c7;color:#92400e}
table.dataTable td,table.dataTable th{font-size:.78rem}
.kpi-card{border-radius:1rem;padding:1rem 1.25rem;display:flex;align-items:center;gap:.75rem}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>
<main class="max-w-7xl mx-auto px-4 py-6">
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold text-gray-800">📊 Reports Hub</h1>
    <!-- Date Range Filter -->
    <form method="GET" class="flex items-center gap-2 text-sm">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
        <label class="text-gray-600 font-medium">From:</label>
        <input type="date" name="from" value="<?= $from ?>" class="border border-gray-300 rounded-lg px-2 py-1 text-sm">
        <label class="text-gray-600 font-medium">To:</label>
        <input type="date" name="to" value="<?= $to ?>" class="border border-gray-300 rounded-lg px-2 py-1 text-sm">
        <button type="submit" class="bg-amber-600 text-white px-3 py-1 rounded-lg text-xs font-semibold hover:bg-amber-700">Apply</button>
    </form>
</div>

<!-- Report Tabs -->
<div class="flex flex-wrap gap-1.5 mb-6 bg-amber-50 p-3 rounded-xl border border-amber-100">
<?php $reports=[
    'pl'=>'📈 P&L','pvsale'=>'📊 Purchase & Sale','tax'=>'🧾 Tax',
    'supplier_cust'=>'🤝 Supplier & Customer','cust_group'=>'👥 Customer Groups',
    'stock'=>'📦 Stock','adj'=>'🛠 Stock Adj','trending'=>'🔥 Trending',
    'items'=>'📋 Items','prod_sell'=>'💰 Product Sell','sell_pay'=>'💳 Sell Payments',
    'expense'=>'💸 Expenses','register'=>'🖥 Register','sales_rep'=>'👤 Sales Rep',
]; foreach($reports as $k=>$v): ?>
<button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
<?php endforeach; ?>
</div>

<!-- ═══ P&L ═══ -->
<div id="tab-pl" class="tab-panel <?= $tab!=='pl'?'hidden':'' ?>">
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <?php $kpis=[
        ['l'=>'Revenue','v'=>$currencySymbol.number_format((float)$totalRevenue,2),'c'=>'bg-emerald-50 text-emerald-700','i'=>'💰'],
        ['l'=>'COGS',   'v'=>$currencySymbol.number_format((float)$totalCOGS,2),   'c'=>'bg-orange-50 text-orange-700', 'i'=>'🏭'],
        ['l'=>'Gross Profit','v'=>$currencySymbol.number_format((float)$grossProfit,2),'c'=>'bg-blue-50 text-blue-700','i'=>'📈'],
        ['l'=>'Net Profit',  'v'=>$currencySymbol.number_format((float)$netProfit,2),  'c'=>($netProfit>=0?'bg-green-50 text-green-700':'bg-red-50 text-red-700'),'i'=>($netProfit>=0?'✅':'❌')],
    ]; foreach($kpis as $k): ?>
    <div class="kpi-card <?= $k['c'] ?>">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-lg font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-3">P&L Summary (<?= date('d M',strtotime($from)) ?> – <?= date('d M Y',strtotime($to)) ?>)</h2>
        <table class="w-full text-sm">
            <?php $rows=[
                ['Revenue',             $currencySymbol.number_format((float)$totalRevenue,2), 'text-emerald-700'],
                ['Cost of Goods (COGS)',$currencySymbol.number_format((float)$totalCOGS,2), 'text-orange-600'],
                ['Gross Profit',        $currencySymbol.number_format((float)$grossProfit,2), 'text-blue-700 font-bold'],
                ['Gross Margin',        $grossMargin.'%', 'text-blue-500'],
                ['Operating Expenses',  $currencySymbol.number_format((float)$totalExpenses,2), 'text-rose-600'],
                ['Net Profit',          $currencySymbol.number_format((float)$netProfit,2), ($netProfit>=0?'text-green-700':'text-red-700').' font-bold text-lg'],
            ]; ?>
            <?php foreach($rows as [$l,$v,$c]): ?>
            <tr class="border-b border-gray-100">
                <td class="py-2 text-gray-600"><?= $l ?></td>
                <td class="py-2 text-right <?= $c ?>"><?= $v ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-3">Revenue vs Expenses</h2>
        <canvas id="plChart" height="200"></canvas>
    </div>
</div>
</div>

<!-- ═══ PURCHASE & SALE ═══ -->
<div id="tab-pvsale" class="tab-panel <?= $tab!=='pvsale'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Purchase vs Sale by Day</h2>
    <canvas id="pvChart" height="120" class="mb-5"></canvas>
    <div class="overflow-x-auto">
    <table id="tblPvS" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Date</th><th>Sales Total</th><th>Purchases Total</th><th>Difference</th></tr>
        </thead>
        <tbody>
        <?php foreach ($purchaseSale as $r):
            $diff=$r['sale_total']-$r['purchase_total']; ?>
        <tr>
            <td><?= date('d M Y',strtotime($r['day'])) ?></td>
            <td class="text-emerald-700 font-semibold"><?= $currencySymbol.number_format((float)$r['sale_total'],2) ?></td>
            <td class="text-orange-600 font-semibold"><?= $currencySymbol.number_format((float)$r['purchase_total'],2) ?></td>
            <td class="<?= $diff>=0?'text-green-600':'text-red-600' ?> font-semibold"><?= $currencySymbol.number_format($diff,2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ TAX ═══ -->
<div id="tab-tax" class="tab-panel <?= $tab!=='tax'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold">Tax Report — Total Collected: <span class="text-amber-700"><?= $currencySymbol.number_format((float)$totalTax,2) ?></span></h2>
    </div>
    <div class="overflow-x-auto">
    <table id="tblTax" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Date</th><th>Sales Count</th><th>Tax Collected</th></tr>
        </thead>
        <tbody>
        <?php foreach ($taxReport as $r): ?>
        <tr>
            <td><?= date('d M Y',strtotime($r['day'])) ?></td>
            <td><?= $r['sale_count'] ?></td>
            <td class="font-semibold text-amber-700"><?= $currencySymbol.number_format((float)$r['tax_collected'],2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ SUPPLIER & CUSTOMER ═══ -->
<div id="tab-supplier_cust" class="tab-panel <?= $tab!=='supplier_cust'?'hidden':'' ?>">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-4">Supplier Report</h2>
        <div class="overflow-x-auto">
        <table id="tblSup" class="w-full display compact">
            <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                <tr><th>Supplier</th><th>Orders</th><th>Purchased</th><th>Paid</th><th>Owing</th></tr>
            </thead>
            <tbody>
            <?php foreach ($supplierReport as $r): $owing=$r['total_purchased']-$r['total_paid']; ?>
            <tr>
                <td class="font-medium"><?= htmlspecialchars($r['supplier_name']) ?></td>
                <td><?= $r['orders'] ?></td>
                <td><?= $currencySymbol.number_format((float)$r['total_purchased'],2) ?></td>
                <td class="text-green-600"><?= $currencySymbol.number_format((float)$r['total_paid'],2) ?></td>
                <td class="<?= $owing>0?'text-red-600':'text-gray-400' ?>"><?= $currencySymbol.number_format($owing,2) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-4">Top Customers</h2>
        <div class="overflow-x-auto">
        <table id="tblCustRep" class="w-full display compact">
            <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                <tr><th>Customer</th><th>Email</th><th>Sales</th><th>Total Spent</th></tr>
            </thead>
            <tbody>
            <?php foreach ($customerReport as $r): ?>
            <tr>
                <td class="font-medium"><?= htmlspecialchars($r['firstname'].' '.$r['lastname']) ?></td>
                <td><?= htmlspecialchars($r['email']) ?></td>
                <td><?= $r['sales_count'] ?></td>
                <td class="font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$r['total_spent'],2) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
</div>

<!-- ═══ CUSTOMER GROUPS ═══ -->
<div id="tab-cust_group" class="tab-panel <?= $tab!=='cust_group'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Customer Groups Report</h2>
    <?php $cgReport=$pdo->query("SELECT cg.name,cg.discount_percent,COUNT(c.id) as member_count FROM customer_groups cg LEFT JOIN customers c ON c.customer_group_id=cg.id GROUP BY cg.id")->fetchAll(); ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <?php foreach($cgReport as $g): ?>
    <div class="bg-gradient-to-br from-amber-50 to-yellow-50 border border-amber-100 rounded-xl p-4 text-center">
        <p class="font-bold text-gray-800 text-lg"><?= htmlspecialchars($g['name']) ?></p>
        <p class="text-3xl font-bold text-amber-700 my-2"><?= $g['member_count'] ?></p>
        <p class="text-xs text-gray-500">customers</p>
        <p class="mt-1 text-sm text-amber-600 font-semibold"><?= $g['discount_percent'] ?>% discount</p>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══ STOCK ═══ -->
<div id="tab-stock" class="tab-panel <?= $tab!=='stock'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Stock Report — Value: <?= $currencySymbol.number_format(array_sum(array_column($stockReport,'stock_value')),2) ?></h2>
    <div class="overflow-x-auto">
    <table id="tblStockRep" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>SKU</th><th>Product</th><th>Category</th><th>Qty</th><th>Cost</th><th>Sell Price</th><th>Stock Value</th></tr>
        </thead>
        <tbody>
        <?php foreach ($stockReport as $p): ?>
        <tr class="<?= $p['quantity']==0?'bg-red-50':($p['quantity']<=5?'bg-yellow-50':'') ?>">
            <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
            <td><?= htmlspecialchars($p['item_name']) ?></td>
            <td><?= htmlspecialchars($p['category_name']??'—') ?></td>
            <td class="font-bold <?= $p['quantity']==0?'text-red-600':($p['quantity']<=5?'text-amber-600':'text-emerald-700') ?>"><?= $p['quantity'] ?></td>
            <td><?= $currencySymbol.number_format((float)$p['cost_price'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$p['selling_price'],2) ?></td>
            <td class="font-semibold"><?= $currencySymbol.number_format((float)$p['stock_value'],2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ STOCK ADJUSTMENT ═══ -->
<div id="tab-adj" class="tab-panel <?= $tab!=='adj'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Stock Adjustment Report</h2>
    <div class="overflow-x-auto">
    <table id="tblAdjRep" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Reference</th><th>Date</th><th>Reason</th><th>Items</th><th>Units Adjusted</th></tr>
        </thead>
        <tbody>
        <?php foreach ($adjReport as $r): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($r['reference_no']) ?></td>
            <td><?= date('d M Y',strtotime($r['adjustment_date'])) ?></td>
            <td><?= htmlspecialchars($r['reason']??'—') ?></td>
            <td><?= $r['items_adjusted'] ?></td>
            <td class="font-semibold"><?= $r['total_units'] ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ TRENDING ═══ -->
<div id="tab-trending" class="tab-panel <?= $tab!=='trending'?'hidden':'' ?>">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-4">🔥 Trending Products (Top 30)</h2>
        <div class="overflow-x-auto">
        <table id="tblTrend" class="w-full display compact">
            <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                <tr><th>Rank</th><th>Product</th><th>SKU</th><th>Units Sold</th><th>Revenue</th></tr>
            </thead>
            <tbody>
            <?php foreach ($trending as $i=>$p): ?>
            <tr>
                <td class="font-bold text-amber-600">#<?= $i+1 ?></td>
                <td class="font-medium"><?= htmlspecialchars($p['item_name']) ?></td>
                <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
                <td class="font-bold"><?= number_format($p['units_sold']) ?></td>
                <td class="font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$p['revenue'],2) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-3">Top 10 by Revenue</h2>
        <canvas id="trendChart" height="250"></canvas>
    </div>
</div>
</div>

<!-- ═══ ITEMS ═══ -->
<div id="tab-items" class="tab-panel <?= $tab!=='items'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Items Report</h2>
    <div class="overflow-x-auto">
    <table id="tblItems" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Product</th><th>SKU</th><th>Category</th><th>Units Sold</th><th>Revenue</th><th>COGS</th><th>Profit</th><th>Margin%</th></tr>
        </thead>
        <tbody>
        <?php foreach ($itemsReport as $r):
            $margin=$r['revenue']>0?round(($r['profit']/$r['revenue'])*100,1):0; ?>
        <tr>
            <td class="font-medium"><?= htmlspecialchars($r['item_name']) ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($r['sku']??'—') ?></td>
            <td><?= htmlspecialchars($r['category_name']??'—') ?></td>
            <td><?= number_format($r['units_sold']) ?></td>
            <td><?= $currencySymbol.number_format((float)$r['revenue'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$r['cogs'],2) ?></td>
            <td class="<?= $r['profit']>=0?'text-green-600':'text-red-600' ?> font-semibold"><?= $currencySymbol.number_format((float)$r['profit'],2) ?></td>
            <td class="<?= $margin>=20?'text-green-600':($margin>=10?'text-amber-600':'text-red-600') ?>"><?= $margin ?>%</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ PRODUCT SELL ═══ -->
<div id="tab-prod_sell" class="tab-panel <?= $tab!=='prod_sell'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Product Sell Report</h2>
    <?php /* Reuse items report data */ ?>
    <div class="overflow-x-auto">
    <table id="tblProdSell" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Product</th><th>SKU</th><th>Category</th><th>Units Sold</th><th>Revenue</th></tr>
        </thead>
        <tbody>
        <?php foreach ($itemsReport as $r): ?>
        <tr>
            <td class="font-medium"><?= htmlspecialchars($r['item_name']) ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($r['sku']??'—') ?></td>
            <td><?= htmlspecialchars($r['category_name']??'—') ?></td>
            <td><?= number_format($r['units_sold']) ?></td>
            <td class="font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$r['revenue'],2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ SELL PAYMENTS ═══ -->
<div id="tab-sell_pay" class="tab-panel <?= $tab!=='sell_pay'?'hidden':'' ?>">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-4">Sell Payment Methods</h2>
        <table class="w-full text-sm">
            <thead><tr class="bg-gray-50 text-xs text-gray-600 uppercase">
                <th class="p-2 text-left">Method</th><th class="p-2 text-right">Count</th><th class="p-2 text-right">Total</th>
            </tr></thead>
            <tbody>
            <?php foreach ($sellPayments as $r): ?>
            <tr class="border-b border-gray-100">
                <td class="p-2 font-medium"><?= ucfirst(str_replace('_',' ',$r['payment_method'])) ?></td>
                <td class="p-2 text-right"><?= $r['count'] ?></td>
                <td class="p-2 text-right font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$r['total'],2) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="bg-white rounded-2xl shadow-sm border p-5">
        <h2 class="font-semibold mb-3">Payment Mix</h2>
        <canvas id="payChart" height="200"></canvas>
    </div>
</div>
</div>

<!-- ═══ EXPENSE ═══ -->
<div id="tab-expense" class="tab-panel <?= $tab!=='expense'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Expense Report — Total: <?= $currencySymbol.number_format(array_sum(array_column($expReport,'total')),2) ?></h2>
    <div class="overflow-x-auto">
    <table id="tblExpRep" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Category</th><th>Count</th><th>Total</th><th>% of Total</th></tr>
        </thead>
        <tbody>
        <?php $expTotal=array_sum(array_column($expReport,'total'))+0.0001; foreach ($expReport as $r): ?>
        <tr>
            <td class="font-medium"><?= htmlspecialchars($r['category']??'Other') ?></td>
            <td><?= $r['count'] ?></td>
            <td class="font-semibold text-rose-600"><?= $currencySymbol.number_format((float)$r['total'],2) ?></td>
            <td><?= round(($r['total']/$expTotal)*100,1) ?>%</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ REGISTER ═══ -->
<div id="tab-register" class="tab-panel <?= $tab!=='register'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Register / Session Report</h2>
    <div class="overflow-x-auto">
    <table id="tblReg" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Session ID</th><th>Cashier</th><th>Start</th><th>End</th><th>Starting Cash</th><th>Actual Cash</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($registerReport as $r): ?>
        <tr>
            <td>#<?= $r['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars(($r['firstname']??'').' '.($r['lastname']??'')) ?></td>
            <td><?= date('d M Y H:i',strtotime($r['start_time'])) ?></td>
            <td><?= $r['end_time']?date('d M Y H:i',strtotime($r['end_time'])):'Active' ?></td>
            <td><?= $currencySymbol.number_format((float)$r['starting_cash'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$r['actual_cash'],2) ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $r['status']==='active'?'bg-green-100 text-green-700':'bg-gray-100 text-gray-600' ?>"><?= ucfirst($r['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ SALES REP ═══ -->
<div id="tab-sales_rep" class="tab-panel <?= $tab!=='sales_rep'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border p-5">
    <h2 class="font-semibold mb-4">Sales Representative Report</h2>
    <div class="overflow-x-auto">
    <table id="tblSalesRep" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Name</th><th>Role</th><th>Sales Count</th><th>Total Sales</th><th>Avg Sale</th></tr>
        </thead>
        <tbody>
        <?php foreach ($salesRepReport as $r):
            $avg=$r['sales_count']>0?$r['total_sales']/$r['sales_count']:0; ?>
        <tr>
            <td class="font-medium"><?= htmlspecialchars($r['firstname'].' '.$r['lastname']) ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs bg-indigo-100 text-indigo-700"><?= ucfirst($r['role']) ?></span></td>
            <td><?= number_format($r['sales_count']) ?></td>
            <td class="font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$r['total_sales'],2) ?></td>
            <td><?= $currencySymbol.number_format($avg,2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script>
const dtO={pageLength:20,dom:'Bfrtip',buttons:['csv','excel','print']};
['tblPvS','tblTax','tblSup','tblCustRep','tblStockRep','tblAdjRep','tblItems','tblProdSell','tblExpRep','tblReg','tblSalesRep'].forEach(id=>$('#'+id).DataTable(dtO));
$('#tblTrend').DataTable({...dtO,order:[[3,'desc']]});

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t+'&from=<?= $from ?>&to=<?= $to ?>');
}

// P&L Chart
const plCtx=document.getElementById('plChart');
if(plCtx){new Chart(plCtx,{type:'bar',data:{
    labels:['Revenue','COGS','Gross Profit','Expenses','Net Profit'],
    datasets:[{data:[<?= $totalRevenue ?>,<?= $totalCOGS ?>,<?= $grossProfit ?>,<?= $totalExpenses ?>,<?= $netProfit ?>],
    backgroundColor:['#10b981','#f97316','#3b82f6','#f43f5e',<?= $netProfit>=0?'\'#16a34a\'':'\'#dc2626\'' ?>]}]},
    options:{plugins:{legend:{display:false}},scales:{y:{ticks:{callback:v=>'<?= $currencySymbol ?>'+v.toLocaleString()}}}}})}

// Purchase vs Sale Chart
const pvCtx=document.getElementById('pvChart');
if(pvCtx){
    const pvData=<?= json_encode($purchaseSale) ?>;
    new Chart(pvCtx,{type:'line',data:{
        labels:pvData.map(r=>r.day),
        datasets:[{label:'Sales',data:pvData.map(r=>r.sale_total),borderColor:'#10b981',backgroundColor:'rgba(16,185,129,.1)',fill:true,tension:.3},
                  {label:'Purchases',data:pvData.map(r=>r.purchase_total),borderColor:'#f97316',backgroundColor:'rgba(249,115,22,.1)',fill:true,tension:.3}]},
        options:{plugins:{legend:{position:'top'}},scales:{y:{ticks:{callback:v=>'<?= $currencySymbol ?>'+v.toLocaleString()}}}}});
}

// Trending Chart
const trCtx=document.getElementById('trendChart');
if(trCtx){
    const tr=<?= json_encode(array_slice($trending,0,10)) ?>;
    new Chart(trCtx,{type:'bar',data:{
        labels:tr.map(p=>p.item_name.substring(0,20)),
        datasets:[{label:'Revenue',data:tr.map(p=>p.revenue),backgroundColor:'#f59e0b'}]},
        options:{indexAxis:'y',plugins:{legend:{display:false}},scales:{x:{ticks:{callback:v=>'<?= $currencySymbol ?>'+v.toLocaleString()}}}}})}

// Payment Chart
const payCtx=document.getElementById('payChart');
if(payCtx){
    const pd=<?= json_encode($sellPayments) ?>;
    new Chart(payCtx,{type:'doughnut',data:{
        labels:pd.map(p=>p.payment_method),
        datasets:[{data:pd.map(p=>p.total),backgroundColor:['#10b981','#3b82f6','#f59e0b','#8b5cf6']}]},
        options:{plugins:{legend:{position:'bottom'}}}})}
</script>
</body>
</html>
