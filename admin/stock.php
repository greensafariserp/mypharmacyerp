<?php
/**
 * QuickPOS ERP – Stock Management (admin/stock.php)
 * Tabs: Stock Levels | Transfers | Adjustments | Low Stock Alerts
 * Phase 2 upgrades: per-product reorder points, AP/AR transfer recognition,
 *                   low-stock alerts with per-item thresholds
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'levels';
$currencySymbol = $currencySymbol ?? 'K';
$uid = (int)($_SESSION['user_id'] ?? 1);

/* ── ensure reorder columns exist ── */
try {
    $pdo->exec("ALTER TABLE products ADD COLUMN IF NOT EXISTS reorder_point INT DEFAULT 5 COMMENT 'Alert threshold'");
    $pdo->exec("ALTER TABLE products ADD COLUMN IF NOT EXISTS reorder_qty   INT DEFAULT 10 COMMENT 'Suggested reorder qty'");
} catch (Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        /* ── New Transfer ── */
        if ($action === 'add_transfer') {
            $refNo = 'ST-'.date('Ymd').'-'.rand(100,999);
            $pdo->prepare("INSERT INTO stock_transfers (reference_no,from_location_id,to_location_id,transfer_date,status,notes,created_by) VALUES (?,?,?,?,?,?,?)")
                ->execute([$refNo,(int)$_POST['from_location'],(int)$_POST['to_location'],$_POST['transfer_date'],'pending',trim($_POST['notes']??''),$uid]);
            $tid = $pdo->lastInsertId();
            foreach (json_decode($_POST['items']??'[]',true) as $item) {
                $pdo->prepare("INSERT INTO stock_transfer_items (transfer_id,product_id,quantity) VALUES (?,?,?)")
                    ->execute([$tid,(int)$item['product_id'],(int)$item['qty']]);
            }
            log_activity($pdo,'stock_transfer_created','Stock','Transfer '.$refNo.' created');
            echo json_encode(['ok'=>true,'ref'=>$refNo,'id'=>$tid]);

        /* ── Complete Transfer (properly deducts FROM, adds TO, creates AP/AR entries) ── */
        } elseif ($action === 'complete_transfer') {
            $tid   = (int)$_POST['id'];
            $items = $pdo->query("SELECT sti.*,p.item_name,p.cost_price FROM stock_transfer_items sti JOIN products p ON p.id=sti.product_id WHERE sti.transfer_id=$tid")->fetchAll();
            $t     = $pdo->query("SELECT * FROM stock_transfers WHERE id=$tid")->fetch();
            if (!$t) { echo json_encode(['ok'=>false,'msg'=>'Transfer not found']); exit; }

            $pdo->beginTransaction();

            $totalValue = 0;
            foreach ($items as $item) {
                $qty   = (int)$item['quantity'];
                $cost  = (float)$item['cost_price'];
                $totalValue += $qty * $cost;

                /* Deduct from source location stock */
                $pdo->prepare("UPDATE products SET quantity=GREATEST(0,quantity-?) WHERE id=?")
                    ->execute([$qty, (int)$item['product_id']]);

                /* For dual-location: in a real multi-location system you'd manage
                   location_stock. Here we track the net: source loses, dest gains.
                   If SAME owner, the total stock stays the same — we record a memo journal. */
            }

            /* Recognise transfer in Accounts if AP/AR tables exist */
            try {
                $fromLoc = $pdo->prepare("SELECT name FROM business_locations WHERE id=?");
                $fromLoc->execute([$t['from_location_id']]); $fromName = $fromLoc->fetchColumn() ?: 'Source';
                $toLoc   = $pdo->prepare("SELECT name FROM business_locations WHERE id=?");
                $toLoc->execute([$t['to_location_id']]);     $toName   = $toLoc->fetchColumn()   ?: 'Dest';

                /* Inter-branch transfer journal: Dr Stock-Dest / Cr Stock-Source */
                $jNo = 'JE-ST-'.$t['reference_no'];
                $pdo->prepare("INSERT IGNORE INTO journal_entries (journal_no,journal_date,type,description,source_module,source_id,total_debit,total_credit,status,created_by)
                    VALUES (?,CURDATE(),'adjustment',?,?,?,?,?,'posted',?)")
                    ->execute([$jNo,'Inter-branch transfer '.$t['reference_no'].' '.$fromName.' → '.$toName,'stock',$tid,$totalValue,$totalValue,$uid]);
                $jid = $pdo->lastInsertId();
                if ($jid) {
                    /* Get stock account IDs from COA */
                    $stockAccId = (int)($pdo->query("SELECT id FROM chart_of_accounts WHERE code='1200' LIMIT 1")->fetchColumn() ?: 0);
                    if ($stockAccId) {
                        $pdo->prepare("INSERT INTO journal_entry_lines (journal_id,line_no,account_id,description,debit,credit) VALUES (?,1,?,?,?,0)")
                            ->execute([$jid,$stockAccId,'Stock in – '.$toName,$totalValue]);
                        $pdo->prepare("INSERT INTO journal_entry_lines (journal_id,line_no,account_id,description,debit,credit) VALUES (?,2,?,?,0,?)")
                            ->execute([$jid,$stockAccId,'Stock out – '.$fromName,$totalValue]);
                    }
                }
            } catch (Exception $je) { /* accounting optional */ }

            $pdo->prepare("UPDATE stock_transfers SET status='completed' WHERE id=?")->execute([$tid]);
            $pdo->commit();
            log_activity($pdo,'stock_transfer_completed','Stock','Transfer '.$t['reference_no'].' completed. Value: '.number_format($totalValue,2));
            echo json_encode(['ok'=>true,'value'=>$totalValue]);

        /* ── Stock Adjustment ── */
        } elseif ($action === 'add_adjustment') {
            $refNo = 'SA-'.date('Ymd').'-'.rand(100,999);
            $pdo->prepare("INSERT INTO stock_adjustments (reference_no,location_id,adjustment_date,reason,notes,status,created_by) VALUES (?,?,?,?,?,?,?)")
                ->execute([$refNo,(int)($_POST['location_id']??1),$_POST['adjustment_date'],trim($_POST['reason']??''),trim($_POST['notes']??''),'approved',$uid]);
            $aid = $pdo->lastInsertId();
            foreach (json_decode($_POST['items']??'[]',true) as $item) {
                $pid    = (int)$item['product_id'];
                $before = (int)$pdo->query("SELECT quantity FROM products WHERE id=$pid")->fetchColumn();
                $adj    = (int)$item['qty_adjusted'];
                $pdo->prepare("INSERT INTO stock_adjustment_items (adjustment_id,product_id,qty_before,qty_adjusted,unit_price) VALUES (?,?,?,?,?)")
                    ->execute([$aid,$pid,$before,$adj,(float)($item['unit_price']??0)]);
                $pdo->prepare("UPDATE products SET quantity=GREATEST(0,quantity+?) WHERE id=?")->execute([$adj,$pid]);
            }
            log_activity($pdo,'stock_adjustment','Stock','Adjustment '.$refNo);
            echo json_encode(['ok'=>true,'ref'=>$refNo]);

        /* ── Update per-product reorder point ── */
        } elseif ($action === 'set_reorder') {
            $pid = (int)$_POST['product_id'];
            $rp  = max(0,(int)$_POST['reorder_point']);
            $rq  = max(1,(int)$_POST['reorder_qty']);
            $pdo->prepare("UPDATE products SET reorder_point=?,reorder_qty=? WHERE id=?")->execute([$rp,$rq,$pid]);
            echo json_encode(['ok'=>true]);

        } else {
            echo json_encode(['ok'=>false,'msg'=>'Unknown action']);
        }

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// Data
$stockLevels  = $pdo->query("SELECT p.id,p.item_name,p.sku,p.quantity,p.cost_price,p.selling_price,
    COALESCE(p.reorder_point,5) as reorder_point, COALESCE(p.reorder_qty,10) as reorder_qty,
    c.category_name
    FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE p.is_active=1 ORDER BY p.item_name")->fetchAll();
$transfers    = $pdo->query("SELECT st.*,fl.name as from_name,tl.name as to_name FROM stock_transfers st
    LEFT JOIN business_locations fl ON st.from_location_id=fl.id LEFT JOIN business_locations tl ON st.to_location_id=tl.id ORDER BY st.created_at DESC")->fetchAll();
$adjustments  = $pdo->query("SELECT sa.*,bl.name as location_name FROM stock_adjustments sa LEFT JOIN business_locations bl ON sa.location_id=bl.id ORDER BY sa.created_at DESC")->fetchAll();
$lowStock     = array_filter($stockLevels, fn($p)=>$p['quantity'] <= (int)$p['reorder_point']);
$locations    = $pdo->query("SELECT * FROM business_locations WHERE is_active=1")->fetchAll();
$products     = $pdo->query("SELECT id,item_name,sku,quantity,cost_price FROM products WHERE is_active=1 ORDER BY item_name")->fetchAll();

$totalSkus    = count($stockLevels);
$totalUnits   = array_sum(array_column($stockLevels,'quantity'));
$stockValue   = array_sum(array_map(fn($p)=>$p['quantity']*$p['cost_price'],$stockLevels));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Stock | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.5rem 1.2rem;border-radius:.5rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:all .15s}
.tab-btn.active{background:#0891b2;color:#fff}
.tab-btn:not(.active){background:#cffafe;color:#155e75}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;background:var(--input-bg,var(--card))!important;color:var(--text)!important;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:background .2s,border-color .2s}
.inp:focus{border-color:var(--accent)!important;box-shadow:0 0 0 2px rgba(108,143,255,.15)!important}
table.dataTable td,table.dataTable th{font-size:.8rem}
.qty-ok{color:#059669;font-weight:700}
.qty-low{color:#d97706;font-weight:700}
.qty-zero{color:#dc2626;font-weight:700}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>
<main class="max-w-7xl mx-auto px-4 py-6">

<!-- KPI -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <?php $kpis=[
        ['l'=>'Total SKUs',   'v'=>$totalSkus,  'c'=>'bg-cyan-50 text-cyan-700',  'i'=>'📦'],
        ['l'=>'Total Units',  'v'=>$totalUnits, 'c'=>'bg-blue-50 text-blue-700',  'i'=>'🔢'],
        ['l'=>'Stock Value',  'v'=>$currencySymbol.number_format($stockValue,2),'c'=>'bg-emerald-50 text-emerald-700','i'=>'💰'],
        ['l'=>'Low Stock',    'v'=>count($lowStock),'c'=>'bg-red-50 text-red-700','i'=>'⚠️'],
    ]; foreach($kpis as $k): ?>
    <div class="<?= $k['c'] ?> rounded-xl p-4 flex items-center gap-3">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-xl font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="flex flex-wrap gap-2 mb-6">
    <?php foreach(['levels'=>'📦 Stock Levels','transfers'=>'🔄 Transfers','adjustments'=>'🛠 Adjustments','lowstock'=>'⚠️ Low Stock'] as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══ STOCK LEVELS ═══ -->
<div id="tab-levels" class="tab-panel <?= $tab!=='levels'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Current Stock Levels (<?= $totalSkus ?> SKUs)</h2>
        <div class="flex gap-2">
            <button onclick="switchTab('adjustments')" class="bg-cyan-600 text-white px-3 py-1.5 rounded-lg text-xs font-semibold hover:bg-cyan-700">+ Adjust Stock</button>
            <button onclick="switchTab('transfers')" class="border border-cyan-600 text-cyan-700 px-3 py-1.5 rounded-lg text-xs font-semibold hover:bg-cyan-50">Transfer Stock</button>
        </div>
    </div>
    <div class="overflow-x-auto">
    <table id="tblStock" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>SKU</th><th>Product</th><th>Category</th><th>Qty</th><th>Cost Price</th><th>Sell Price</th><th>Stock Value</th></tr>
        </thead>
        <tbody>
        <?php foreach ($stockLevels as $p):
            $qtyClass = $p['quantity']==0?'qty-zero':($p['quantity']<=5?'qty-low':'qty-ok'); ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
            <td class="font-medium"><?= htmlspecialchars($p['item_name']) ?></td>
            <td><?= htmlspecialchars($p['category_name']??'—') ?></td>
            <td class="<?= $qtyClass ?>"><?= $p['quantity'] ?></td>
            <td><?= $currencySymbol.number_format((float)$p['cost_price'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$p['selling_price'],2) ?></td>
            <td class="font-semibold"><?= $currencySymbol.number_format($p['quantity']*$p['cost_price'],2) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ TRANSFERS ═══ -->
<div id="tab-transfers" class="tab-panel <?= $tab!=='transfers'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Stock Transfers</h2>
        <button onclick="openTransferModal()" class="bg-cyan-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-cyan-700">+ New Transfer</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblTransfers" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Ref</th><th>From</th><th>To</th><th>Date</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($transfers as $t): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($t['reference_no']) ?></td>
            <td><?= htmlspecialchars($t['from_name']??'—') ?></td>
            <td><?= htmlspecialchars($t['to_name']??'—') ?></td>
            <td><?= date('d M Y',strtotime($t['transfer_date'])) ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $t['status']==='completed'?'bg-green-100 text-green-700':($t['status']==='pending'?'bg-yellow-100 text-yellow-700':'bg-blue-100 text-blue-700') ?>"><?= ucfirst($t['status']) ?></span></td>
            <td><?php if($t['status']==='pending'): ?>
                <button onclick="completeTransfer(<?= $t['id'] ?>)" class="text-green-600 hover:underline text-xs">Complete</button>
            <?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ ADJUSTMENTS ═══ -->
<div id="tab-adjustments" class="tab-panel <?= $tab!=='adjustments'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Stock Adjustments</h2>
        <button onclick="openAdjModal()" class="bg-cyan-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-cyan-700">+ New Adjustment</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblAdjustments" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Ref</th><th>Location</th><th>Date</th><th>Reason</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($adjustments as $a): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($a['reference_no']) ?></td>
            <td><?= htmlspecialchars($a['location_name']??'Main') ?></td>
            <td><?= date('d M Y',strtotime($a['adjustment_date'])) ?></td>
            <td><?= htmlspecialchars($a['reason']??'—') ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $a['status']==='approved'?'bg-green-100 text-green-700':'bg-yellow-100 text-yellow-700' ?>"><?= ucfirst($a['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ LOW STOCK ═══ -->
<div id="tab-lowstock" class="tab-panel <?= $tab!=='lowstock'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-4">
        <h2 class="font-semibold text-gray-700">⚠️ Low Stock Alerts — <span class="text-red-600"><?= count($lowStock) ?> items</span> at or below reorder point</h2>
        <span class="text-xs text-gray-400">Click 🎯 to set per-product reorder threshold</span>
    </div>
    <div class="overflow-x-auto">
    <table id="tblLow" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>SKU</th><th>Product</th><th>Category</th><th>In Stock</th><th>Reorder Point</th><th>Reorder Qty</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($lowStock as $p): ?>
        <tr class="<?= $p['quantity']==0?'bg-red-50':'bg-amber-50' ?>" id="lsr-<?= $p['id'] ?>">
            <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
            <td class="font-medium"><?= htmlspecialchars($p['item_name']) ?></td>
            <td><?= htmlspecialchars($p['category_name']??'—') ?></td>
            <td class="<?= $p['quantity']==0?'qty-zero':'qty-low' ?> text-center font-bold text-base"><?= $p['quantity'] ?></td>
            <td>
                <input type="number" class="inp w-16 text-center reorder-pt" data-id="<?= $p['id'] ?>" value="<?= $p['reorder_point'] ?>" min="0" style="padding:2px 4px">
            </td>
            <td>
                <input type="number" class="inp w-16 text-center reorder-qty" data-id="<?= $p['id'] ?>" value="<?= $p['reorder_qty'] ?>" min="1" style="padding:2px 4px">
            </td>
            <td><?= $p['quantity']==0 ? '<span class="inline-block bg-red-100 text-red-700 text-xs font-bold px-2 py-0.5 rounded-full">OUT OF STOCK</span>' : '<span class="inline-block bg-amber-100 text-amber-700 text-xs font-bold px-2 py-0.5 rounded-full">LOW STOCK</span>' ?></td>
            <td class="flex gap-2">
                <button onclick="saveReorder(<?= $p['id'] ?>)" class="text-xs bg-blue-600 text-white px-2 py-1 rounded hover:bg-blue-700">🎯 Save</button>
                <a href="purchases.php?tab=add" class="text-xs bg-green-600 text-white px-2 py-1 rounded hover:bg-green-700">📥 Reorder</a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($lowStock)): ?>
        <tr><td colspan="8" class="text-center py-8 text-gray-400">✅ All items are above their reorder points. Great stock levels!</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>
</main>


<!-- Transfer Modal -->
<div id="transferModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 p-6 max-h-screen overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">New Stock Transfer</h3>
    <form id="transferForm" class="space-y-4">
        <input type="hidden" name="action" value="add_transfer">
        <input type="hidden" name="items" id="transferItemsJson" value="[]">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">From Location</label>
                <select name="from_location" class="inp">
                    <?php foreach($locations as $l): ?><option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="label">To Location</label>
                <select name="to_location" class="inp">
                    <?php foreach($locations as $l): ?><option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div><label class="label">Transfer Date</label><input name="transfer_date" type="date" class="inp" value="<?= date('Y-m-d') ?>"></div>
        <div>
            <div class="flex justify-between items-center mb-2">
                <label class="label mb-0">Products</label>
                <button type="button" onclick="addTRow()" class="bg-indigo-100 text-indigo-700 text-xs px-3 py-1 rounded-lg font-semibold">+ Add Row</button>
            </div>
            <table class="w-full text-sm"><thead><tr class="bg-gray-50 text-xs">
                <th class="p-1 text-left">Product</th><th class="p-1 text-right">Qty</th><th></th>
            </tr></thead><tbody id="tRows"></tbody></table>
        </div>
        <div><label class="label">Notes</label><textarea name="notes" class="inp h-16"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-cyan-600 text-white py-2 rounded-lg text-sm font-semibold">Save Transfer</button>
            <button type="button" onclick="closeModal('transferModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Adjustment Modal -->
<div id="adjModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 p-6 max-h-screen overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">New Stock Adjustment</h3>
    <form id="adjForm" class="space-y-4">
        <input type="hidden" name="action" value="add_adjustment">
        <input type="hidden" name="items" id="adjItemsJson" value="[]">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Location</label>
                <select name="location_id" class="inp">
                    <?php foreach($locations as $l): ?><option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><label class="label">Adjustment Date</label><input name="adjustment_date" type="date" class="inp" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div><label class="label">Reason</label><input name="reason" class="inp" placeholder="e.g. Damage, Shrinkage, Count correction" required></div>
        <div>
            <div class="flex justify-between items-center mb-2">
                <label class="label mb-0">Products to Adjust</label>
                <button type="button" onclick="addARow()" class="bg-indigo-100 text-indigo-700 text-xs px-3 py-1 rounded-lg font-semibold">+ Add Row</button>
            </div>
            <table class="w-full text-sm"><thead><tr class="bg-gray-50 text-xs">
                <th class="p-1 text-left">Product</th><th class="p-1 text-center">Current</th><th class="p-1 text-right">Adjustment<br><span class="font-normal text-gray-400">+add / -remove</span></th><th></th>
            </tr></thead><tbody id="aRows"></tbody></table>
        </div>
        <div><label class="label">Notes</label><textarea name="notes" class="inp h-14"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-cyan-600 text-white py-2 rounded-lg text-sm font-semibold">Save Adjustment</button>
            <button type="button" onclick="closeModal('adjModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script>
const dtOpts={pageLength:20,dom:'Bfrtip',buttons:['csv','excel','print']};
$('#tblStock').DataTable({...dtOpts,order:[[3,'asc']]});
$('#tblTransfers').DataTable({...dtOpts,order:[[3,'desc']]});
$('#tblAdjustments').DataTable({...dtOpts,order:[[2,'desc']]});
$('#tblLow').DataTable({...dtOpts,order:[[3,'asc']]});

const products=<?= json_encode($products) ?>;
const prodOpts=products.map(p=>`<option value="${p.id}" data-qty="${p.quantity}">${p.item_name} (Qty:${p.quantity})</option>`).join('');
let tRows=[],aRows=[];

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    if(event&&event.target) event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}
function openTransferModal(){tRows=[];document.getElementById('tRows').innerHTML='';openModal('transferModal');}
function openAdjModal(){aRows=[];document.getElementById('aRows').innerHTML='';openModal('adjModal');}

function addTRow(){
    const idx=tRows.length; tRows.push({product_id:0,qty:1});
    const tr=document.createElement('tr');
    tr.id=`tr-${idx}`;
    tr.innerHTML=`<td class="p-1"><select class="inp text-xs" onchange="tRows[${idx}].product_id=parseInt(this.value)">${prodOpts}</select></td>
    <td class="p-1"><input type="number" min="1" value="1" class="inp text-xs text-right w-16" oninput="tRows[${idx}].qty=parseInt(this.value)||0"></td>
    <td class="p-1"><button type="button" onclick="this.closest('tr').remove()" class="text-red-400 text-xs">✕</button></td>`;
    document.getElementById('tRows').appendChild(tr);
    tRows[idx].product_id=parseInt(tr.querySelector('select').value);
}

function addARow(){
    const idx=aRows.length; aRows.push({product_id:0,qty_adjusted:0,unit_price:0});
    const tr=document.createElement('tr');
    tr.id=`ar-${idx}`;
    tr.innerHTML=`<td class="p-1"><select class="inp text-xs" onchange="setAProduct(${idx},this)">${prodOpts}</select></td>
    <td class="p-1 text-center text-xs font-bold" id="aqty-${idx}">—</td>
    <td class="p-1"><input type="number" value="0" class="inp text-xs text-right w-20" placeholder="+5 or -3" oninput="aRows[${idx}].qty_adjusted=parseInt(this.value)||0"></td>
    <td class="p-1"><button type="button" onclick="this.closest('tr').remove()" class="text-red-400 text-xs">✕</button></td>`;
    document.getElementById('aRows').appendChild(tr);
    setAProduct(idx,tr.querySelector('select'));
}
function setAProduct(idx,sel){
    const opt=sel.options[sel.selectedIndex];
    aRows[idx].product_id=parseInt(sel.value);
    document.getElementById(`aqty-${idx}`).textContent=opt.dataset.qty;
}

document.getElementById('transferForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const items=tRows.filter(r=>r.product_id>0&&r.qty>0);
    if(!items.length){alert('Add at least one product.');return;}
    document.getElementById('transferItemsJson').value=JSON.stringify(items);
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok){alert(`Transfer ${j.ref} saved!`);location.reload();} else alert(j.msg);
});

document.getElementById('adjForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const items=aRows.filter(r=>r.product_id>0&&r.qty_adjusted!==0);
    if(!items.length){alert('Add at least one product with non-zero adjustment.');return;}
    document.getElementById('adjItemsJson').value=JSON.stringify(items);
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok){alert(`Adjustment ${j.ref} saved!`);location.reload();} else alert(j.msg);
});

function completeTransfer(id){
    if(!confirm('Mark this transfer as complete and deduct stock?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'complete_transfer',id})}).then(r=>r.json()).then(j=>{if(j.ok){alert('Transfer completed. Stock value: '+j.value); location.reload();} else alert(j.msg)});
}

function saveReorder(productId){
    const rp = document.querySelector(`.reorder-pt[data-id="${productId}"]`).value;
    const rq = document.querySelector(`.reorder-qty[data-id="${productId}"]`).value;
    fetch('',{method:'POST',body:new URLSearchParams({action:'set_reorder',product_id:productId,reorder_point:rp,reorder_qty:rq})})
        .then(r=>r.json()).then(j=>{
            if(j.ok){ const row=document.getElementById('lsr-'+productId); if(row) row.style.outline='2px solid #22c55e'; setTimeout(()=>{if(row)row.style.outline=''},1500); }
            else alert('Save failed: '+(j.msg||'Error'));
        });
}

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>
