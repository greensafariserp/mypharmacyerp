<?php
/**
 * QuickPOS Admin – Online Orders (admin/online_orders.php)
 * View, confirm, dispatch and manage store orders
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);
global $pdo;

$sym = $currencySymbol ?? 'K';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'update_status') {
            $id     = (int)$_POST['id'];
            $status = $_POST['status'] ?? 'pending';
            $payStatus = $_POST['payment_status'] ?? null;
            $pdo->prepare("UPDATE online_orders SET status=? WHERE id=?")->execute([$status,$id]);
            if ($payStatus) $pdo->prepare("UPDATE online_orders SET payment_status=? WHERE id=?")->execute([$payStatus,$id]);
            log_activity($pdo,'online_order_status','Store','Order #'.$id.' → '.$status);
            echo json_encode(['ok'=>true]);
        }
    } catch(Exception $e){ echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
    exit;
}

// Ensure table exists
try { $pdo->exec("CREATE TABLE IF NOT EXISTS online_orders (id INT NOT NULL AUTO_INCREMENT, order_no VARCHAR(40) NOT NULL UNIQUE, customer_name VARCHAR(150) NOT NULL, customer_phone VARCHAR(40) NOT NULL, customer_email VARCHAR(150) DEFAULT NULL, delivery_address TEXT, delivery_notes TEXT, items_json LONGTEXT NOT NULL, subtotal DECIMAL(15,2) NOT NULL, tax_amount DECIMAL(15,2) DEFAULT 0, total_amount DECIMAL(15,2) NOT NULL, payment_method VARCHAR(50) DEFAULT 'mobile_money', payment_status ENUM('pending','confirmed','failed') DEFAULT 'pending', status ENUM('pending','confirmed','processing','dispatched','delivered','cancelled') DEFAULT 'pending', notes TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); } catch(Exception $e){}

$statusFilter = $_GET['status'] ?? '';
$sql = "SELECT * FROM online_orders" . ($statusFilter ? " WHERE status=?" : "") . " ORDER BY created_at DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($statusFilter ? [$statusFilter] : []);
$orders = $stmt->fetchAll();

$counts = [];
try {
    $cntStmt = $pdo->query("SELECT status,COUNT(*) as cnt FROM online_orders GROUP BY status");
    foreach ($cntStmt->fetchAll() as $r) $counts[$r['status']] = $r['cnt'];
} catch(Exception $e){}

$totalRevenue = (float)($pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM online_orders WHERE status NOT IN ('cancelled')")->fetchColumn());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border,.border-gray-100{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Online Orders | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
.status-pending{background:#fef3c7;color:#92400e}
.status-confirmed{background:#d1fae5;color:#065f46}
.status-processing{background:#dbeafe;color:#1e40af}
.status-dispatched{background:#ede9fe;color:#5b21b6}
.status-delivered{background:#d1fae5;color:#065f46;font-weight:700}
.status-cancelled{background:#fee2e2;color:#991b1b}
.pay-pending{background:#fef3c7;color:#92400e}
.pay-confirmed{background:#d1fae5;color:#065f46}
.pay-failed{background:#fee2e2;color:#991b1b}
</style>
</head>
<body class="min-h-screen">
<?php include 'admin_nav.php'; ?>
<main class="max-w-7xl mx-auto px-4 py-6">

<div class="flex flex-wrap justify-between items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">🏪 Online Store Orders</h1>
        <p class="text-sm text-gray-500 mt-0.5">Total revenue from store: <?= $sym . number_format($totalRevenue,2) ?></p>
    </div>
</div>

<!-- Status filter tabs -->
<div class="flex flex-wrap gap-2 mb-5">
    <?php
    $statuses = [''=>'All', 'pending'=>'Pending', 'confirmed'=>'Confirmed', 'processing'=>'Processing', 'dispatched'=>'Dispatched', 'delivered'=>'Delivered', 'cancelled'=>'Cancelled'];
    foreach ($statuses as $s => $l):
        $cnt = $s ? ($counts[$s]??0) : array_sum($counts);
        $active = $statusFilter === $s;
    ?>
    <a href="?status=<?= $s ?>" class="px-4 py-1.5 rounded-full text-sm font-semibold border transition <?= $active?'bg-indigo-600 text-white border-indigo-600':'bg-white text-gray-600 border-gray-200 hover:border-indigo-400' ?>">
        <?= $l ?><?= $cnt ? ' <span class="ml-1 text-xs '.($active?'text-white opacity-80':'text-gray-400').'">('.$cnt.')</span>' : '' ?>
    </a>
    <?php endforeach; ?>
</div>

<!-- Orders table -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
<table class="w-full text-sm">
    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
        <tr>
            <th class="px-4 py-3 text-left">Order No</th>
            <th class="px-4 py-3 text-left">Customer</th>
            <th class="px-4 py-3 text-left">Contact</th>
            <th class="px-4 py-3 text-left">Address</th>
            <th class="px-4 py-3 text-right">Total</th>
            <th class="px-4 py-3 text-left">Payment</th>
            <th class="px-4 py-3 text-left">Status</th>
            <th class="px-4 py-3 text-left">Date</th>
            <th class="px-4 py-3 text-left">Actions</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
    <tr class="border-t border-gray-50 hover:bg-gray-50">
        <td class="px-4 py-3 font-mono font-bold text-indigo-600"><?= htmlspecialchars($o['order_no']) ?></td>
        <td class="px-4 py-3 font-medium"><?= htmlspecialchars($o['customer_name']) ?></td>
        <td class="px-4 py-3 text-gray-500">
            <div><?= htmlspecialchars($o['customer_phone']) ?></div>
            <?php if ($o['customer_email']): ?><div class="text-xs"><?= htmlspecialchars($o['customer_email']) ?></div><?php endif; ?>
        </td>
        <td class="px-4 py-3 text-gray-500 text-xs max-w-32 truncate" title="<?= htmlspecialchars($o['delivery_address']??'') ?>"><?= htmlspecialchars(substr($o['delivery_address']??'—',0,50)) ?></td>
        <td class="px-4 py-3 text-right font-bold font-mono"><?= $sym . number_format($o['total_amount'],2) ?></td>
        <td class="px-4 py-3">
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold pay-<?= $o['payment_status'] ?>"><?= ucfirst($o['payment_status']) ?></span>
            <div class="text-xs text-gray-400 mt-0.5"><?= ucfirst(str_replace('_',' ',$o['payment_method'])) ?></div>
        </td>
        <td class="px-4 py-3">
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold status-<?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span>
        </td>
        <td class="px-4 py-3 text-gray-400 text-xs"><?= date('d M Y g:i A', strtotime($o['created_at'])) ?></td>
        <td class="px-4 py-3">
            <div class="flex gap-1 flex-wrap">
                <button onclick="viewOrder(<?= htmlspecialchars(json_encode($o)) ?>)" class="text-xs bg-gray-100 hover:bg-gray-200 px-2 py-1 rounded font-medium">View</button>
                <?php if ($o['status']==='pending'): ?>
                <button onclick="updateStatus(<?= $o['id'] ?>,'confirmed','confirmed')" class="text-xs bg-green-100 text-green-700 hover:bg-green-200 px-2 py-1 rounded font-medium">✓ Confirm</button>
                <?php elseif ($o['status']==='confirmed' || $o['status']==='processing'): ?>
                <button onclick="updateStatus(<?= $o['id'] ?>,'dispatched',null)" class="text-xs bg-blue-100 text-blue-700 hover:bg-blue-200 px-2 py-1 rounded font-medium">🚚 Dispatch</button>
                <?php elseif ($o['status']==='dispatched'): ?>
                <button onclick="updateStatus(<?= $o['id'] ?>,'delivered',null)" class="text-xs bg-purple-100 text-purple-700 hover:bg-purple-200 px-2 py-1 rounded font-medium">✓ Delivered</button>
                <?php endif; ?>
                <?php if (!in_array($o['status'],['delivered','cancelled'])): ?>
                <button onclick="updateStatus(<?= $o['id'] ?>,'cancelled',null)" class="text-xs bg-red-100 text-red-700 hover:bg-red-200 px-2 py-1 rounded font-medium">✕</button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    <?php if (empty($orders)): ?>
    <tr><td colspan="9" class="text-center py-12 text-gray-400">No orders found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>
</main>

<!-- Order detail modal -->
<div id="orderModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden items-center justify-center p-4" onclick="if(event.target===this)this.classList.add('hidden')">
<div class="bg-white rounded-2xl p-6 max-w-lg w-full max-h-screen overflow-y-auto" style="background:var(--surface);color:var(--text)">
    <div class="flex justify-between items-center mb-4">
        <h3 class="text-lg font-bold" id="omTitle">Order Details</h3>
        <button onclick="document.getElementById('orderModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl">✕</button>
    </div>
    <div id="omBody"></div>
</div>
</div>

<script>
function viewOrder(o) {
    const items = JSON.parse(o.items_json || '[]');
    document.getElementById('omTitle').textContent = 'Order: ' + o.order_no;
    const sym = '<?= $sym ?>';
    document.getElementById('omBody').innerHTML = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;font-size:13px">
            <div><span style="color:var(--muted);font-size:11px;text-transform:uppercase">Customer</span><div style="font-weight:600">${o.customer_name}</div></div>
            <div><span style="color:var(--muted);font-size:11px;text-transform:uppercase">Phone</span><div style="font-weight:600">${o.customer_phone}</div></div>
            ${o.delivery_address ? `<div style="grid-column:1/-1"><span style="color:var(--muted);font-size:11px;text-transform:uppercase">Delivery Address</span><div>${o.delivery_address}</div></div>` : ''}
            ${o.delivery_notes ? `<div style="grid-column:1/-1"><span style="color:var(--muted);font-size:11px;text-transform:uppercase">Notes</span><div>${o.delivery_notes}</div></div>` : ''}
        </div>
        <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-bottom:14px">
            ${items.map(i => `<div style="display:flex;justify-content:space-between;padding:8px 12px;border-bottom:1px solid var(--border);font-size:13px"><span>${i.name||'Product'} × ${i.qty}</span><span style="font-weight:700">${sym}${((i.price||0)*(i.qty||1)).toFixed(2)}</span></div>`).join('')}
            <div style="display:flex;justify-content:space-between;padding:10px 12px;font-weight:800;font-size:15px"><span>Total</span><span style="color:var(--accent2)">${sym}${parseFloat(o.total_amount).toFixed(2)}</span></div>
        </div>
        <div style="font-size:12px;color:var(--muted)">Payment: ${o.payment_method.replace('_',' ')} · Status: ${o.payment_status} · Order status: ${o.status}</div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px">Placed: ${new Date(o.created_at).toLocaleString()}</div>
    `;
    document.getElementById('orderModal').classList.remove('hidden');
    document.getElementById('orderModal').style.display = 'flex';
}
async function updateStatus(id, status, payStatus) {
    const fd = new FormData();
    fd.append('action','update_status'); fd.append('id',id); fd.append('status',status);
    if (payStatus) fd.append('payment_status', payStatus);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if (d.ok) location.reload(); else alert('Error: '+(d.msg||'Failed'));
}
</script>
</body>
</html>
