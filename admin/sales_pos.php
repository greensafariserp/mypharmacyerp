<?php
/**
 * QuickPOS ERP – Sales & POS (admin/sales_pos.php)
 * Tabs: All Sales | Smart Invoice | POS List | Drafts
 *       Quotations | Sell Returns | Shipments | Discounts | Import Sales
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab  = $_GET['tab'] ?? 'all_sales';
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$currencySymbol = $currencySymbol ?? 'R';

/* ── POST handlers ─────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_quote') {
            $customerId = (int)$_POST['customer_id'];
            $notes      = trim($_POST['notes'] ?? '');
            $validUntil = $_POST['valid_until'] ?? date('Y-m-d', strtotime('+30 days'));
            $items      = json_decode($_POST['items_json'] ?? '[]', true);
            if (empty($items)) { echo json_encode(['ok'=>false,'msg'=>'Add at least one item.']); exit; }
            $subtotal = 0;
            foreach($items as $it) $subtotal += (float)$it['subtotal'];
            $quoteNum = 'QUO-'.date('Ymd').'-'.strtoupper(substr(uniqid(),6));
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO quotes (quote_number,customer_id,cashier_id,total_amount,status,valid_until,notes,created_at) VALUES (?,?,?,?,'pending',?,?,NOW())")->execute([$quoteNum,$customerId,$_SESSION['user_id'],$subtotal,$validUntil,$notes]);
            $qid = $pdo->lastInsertId();
            foreach ($items as $it) {
                $pdo->prepare("INSERT INTO quote_items (quote_id,product_id,product_name,unit_price,quantity,subtotal) VALUES (?,?,?,?,?,?)")->execute([$qid,$it['product_id']??null,$it['name'],$it['unit_price'],$it['qty'],$it['subtotal']]);
            }
            $pdo->commit();
            echo json_encode(['ok'=>true,'msg'=>'Quote '.$quoteNum.' created.']);
        } elseif ($action === 'update_quote_status') {
            $allowed = ['pending','approved','rejected','converted','expired'];
            $status  = in_array($_POST['status']??'', $allowed) ? $_POST['status'] : 'pending';
            $pdo->prepare("UPDATE quotes SET status=? WHERE id=?")->execute([$status,(int)$_POST['quote_id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_quote') {
            $pdo->prepare("DELETE FROM quote_items WHERE quote_id=?")->execute([(int)$_POST['id']]);
            $pdo->prepare("DELETE FROM quotes WHERE id=?")->execute([(int)$_POST['id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_return') {
            $d=['sale_id'=>(int)$_POST['sale_id'],'return_date'=>$_POST['return_date'],
                'reason'=>trim($_POST['reason']??''),'total_refund'=>(float)$_POST['total_refund'],
                'refund_method'=>$_POST['refund_method']??'cash','status'=>'pending',
                'created_by'=>$_SESSION['user_id']];
            $pdo->prepare("INSERT INTO sell_returns (sale_id,return_date,reason,total_refund,refund_method,status,created_by) VALUES (:sale_id,:return_date,:reason,:total_refund,:refund_method,:status,:created_by)")->execute($d);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'save_shipment') {
            $id=(int)($_POST['id']??0);
            $d=['sale_id'=>(int)$_POST['sale_id'],'tracking_number'=>trim($_POST['tracking_number']??''),
                'carrier'=>trim($_POST['carrier']??''),'shipped_date'=>$_POST['shipped_date']??null,
                'estimated_delivery'=>$_POST['estimated_delivery']??null,'status'=>$_POST['status']??'pending',
                'notes'=>trim($_POST['notes']??'')];
            if($id){
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE shipments SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO shipments (sale_id,tracking_number,carrier,shipped_date,estimated_delivery,status,notes) VALUES (:sale_id,:tracking_number,:carrier,:shipped_date,:estimated_delivery,:status,:notes)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'save_discount') {
            $id=(int)($_POST['id']??0);
            $d=['name'=>trim($_POST['name']??''),'discount_type'=>$_POST['discount_type']??'percentage',
                'amount'=>(float)$_POST['amount'],'min_order_value'=>(float)($_POST['min_order_value']??0),
                'applies_to'=>$_POST['applies_to']??'all','start_date'=>$_POST['start_date']??null,
                'end_date'=>$_POST['end_date']??null,'is_active'=>(int)($_POST['is_active']??1)];
            if($id){
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE discounts SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO discounts (name,discount_type,amount,min_order_value,applies_to,start_date,end_date,is_active) VALUES (:name,:discount_type,:amount,:min_order_value,:applies_to,:start_date,:end_date,:is_active)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_discount') {
            $pdo->prepare("DELETE FROM discounts WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'void_sale') {
            // Soft delete — keeps audit trail, excluded from all reports
            $sid    = (int)$_POST['sale_id'];
            $reason = trim($_POST['void_reason'] ?? 'No reason given');
            if (!$sid) { echo json_encode(['ok'=>false,'msg'=>'Invalid sale ID']); exit; }
            // allow re-void just updates reason
            $pdo->prepare("UPDATE sales SET status='void', void_reason=?, voided_by=?, voided_at=NOW() WHERE id=?")
                ->execute([$reason, $_SESSION['user_id'], $sid]);
            // Restore stock for each item in the sale
            $items = $pdo->prepare("SELECT product_id, quantity FROM sale_items WHERE sale_id=?");
            $items->execute([$sid]);
            foreach ($items->fetchAll() as $it) {
                $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id=?")->execute([$it['quantity'], $it['product_id']]);
            }
            echo json_encode(['ok'=>true, 'msg'=>'Sale #'.$sid.' voided. Stock restored.']);

        } elseif ($action === 'purge_sale') {
            // Hard cascade delete — completely removes sale from all tables
            $sid    = (int)$_POST['sale_id'];
            $reason = trim($_POST['purge_reason'] ?? '');
            if (!$sid) { echo json_encode(['ok'=>false,'msg'=>'Invalid sale ID']); exit; }
            $chk = $pdo->prepare("SELECT id, status FROM sales WHERE id=?");
            $chk->execute([$sid]); $row = $chk->fetch();
            if (!$row) { echo json_encode(['ok'=>false,'msg'=>'Sale not found']); exit; }
            $pdo->beginTransaction();
            try {
                if ($row['status'] !== 'void') {
                    $items = $pdo->prepare("SELECT product_id, quantity FROM sale_items WHERE sale_id=?");
                    $items->execute([$sid]);
                    foreach ($items->fetchAll() as $it) {
                        $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id=?")->execute([$it['quantity'], $it['product_id']]);
                    }
                }
                foreach (['smart_invoice_items','sell_returns','shipments','sale_payments','sale_items'] as $tbl) {
                    $pdo->prepare("DELETE FROM `$tbl` WHERE sale_id=?")->execute([$sid]);
                }
                $pdo->prepare("DELETE FROM sales WHERE id=?")->execute([$sid]);
                $pdo->commit();
                try {
                    $pdo->prepare("INSERT INTO activity_log (user_id, action, subject_type, subject_id, description, created_at) VALUES (?,?,?,?,?,NOW())")
                        ->execute([$_SESSION['user_id'], 'PURGE', 'sale', $sid, 'Sale #'.$sid.' permanently purged. Reason: '.$reason]);
                } catch(Exception $le) { /* activity_log optional */ }
                echo json_encode(['ok'=>true,'msg'=>'Sale #'.$sid.' permanently purged from all tables. Stock restored.']);
            } catch(Exception $e) {
                $pdo->rollBack();
                throw $e;
            }

        } elseif ($action === 'get_sale_items') {
            $sid = (int)$_POST['sale_id'];
            $saleStmt = $pdo->prepare("SELECT s.*, c.firstname AS cashier_first, c.lastname AS cashier_last, cu.firstname AS cust_first, cu.lastname AS cust_last, vu.firstname AS void_first, vu.lastname AS void_last FROM sales s LEFT JOIN users c ON s.cashier_id=c.id LEFT JOIN users cu ON s.user_id=cu.id LEFT JOIN users vu ON s.voided_by=vu.id WHERE s.id=?");
            $saleStmt->execute([$sid]); $saleData = $saleStmt->fetch(PDO::FETCH_ASSOC);
            if (!$saleData) { echo json_encode(['ok'=>false,'msg'=>'Sale not found']); exit; }
            $itemsStmt = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id=?");
            $itemsStmt->execute([$sid]); $itemsData = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok'=>true,'sale'=>$saleData,'items'=>$itemsData]);

        } elseif ($action === 'submit_smart_invoice') {
            $saleId = (int)$_POST['sale_id'];
            $invNum = 'SI-'.date('Ymd').'-'.str_pad($saleId,6,'0',STR_PAD_LEFT);
            $pdo->prepare("INSERT INTO smart_invoice_items (sale_id,invoice_number,status,submitted_at) VALUES (?,?,'submitted',NOW())
                ON DUPLICATE KEY UPDATE invoice_number=VALUES(invoice_number),status='submitted',submitted_at=NOW()")
                ->execute([$saleId,$invNum]);
            echo json_encode(['ok'=>true,'invoice_number'=>$invNum]);

        } elseif ($action === 'import_sales') {
            $count=0;
            if(isset($_FILES['csv_file'])&&$_FILES['csv_file']['error']===0){
                $fh=fopen($_FILES['csv_file']['tmp_name'],'r');
                $header=array_map('strtolower',fgetcsv($fh));
                while(($row=fgetcsv($fh))!==false){
                    $m=array_combine($header,array_pad($row,count($header),''));
                    $pdo->prepare("INSERT INTO sales (user_id,cashier_id,sale_time,subtotal,total_amount,tax_amount,amount_paid,change_given,payment_method)
                        VALUES (?,?,?,?,?,?,?,?,?)")
                        ->execute([1,$_SESSION['user_id'],$m['sale_time']??date('Y-m-d H:i:s'),
                                   (float)($m['subtotal']??0),(float)($m['total_amount']??0),
                                   (float)($m['tax_amount']??0),(float)($m['amount_paid']??0),
                                   (float)($m['change_given']??0),$m['payment_method']??'cash']);
                    $count++;
                }
                fclose($fh);
            }
            echo json_encode(['ok'=>true,'msg'=>"Imported $count sales records."]);
        }
    } catch(Exception $e){ echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
    exit;
}

/* ── Load data ─────────────────────────────────────────────── */
$dp  = [$from.' 00:00:00',$to.' 23:59:59'];

$showVoided = isset($_GET['show_voided']) && $_GET['show_voided'] === '1';
$statusFilter = $showVoided ? '' : "AND s.status NOT IN ('void','purged')";
$salesStmt = $pdo->prepare("SELECT s.*, c.firstname AS cashier_first, c.lastname AS cashier_last, cu.firstname AS cust_first, cu.lastname AS cust_last FROM sales s LEFT JOIN users c ON s.cashier_id=c.id LEFT JOIN users cu ON s.user_id=cu.id WHERE s.sale_time BETWEEN ? AND ? $statusFilter ORDER BY s.sale_time DESC");
$salesStmt->execute($dp); $sales = $salesStmt->fetchAll();
$voidCount = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE sale_time BETWEEN ? AND ? AND status IN ('void','purged')");
$voidCount->execute($dp); $voidCount = (int)$voidCount->fetchColumn();

$quotes = $pdo->query("SELECT q.*,u.firstname,u.lastname FROM quotes q LEFT JOIN users u ON q.customer_id=u.id ORDER BY q.created_at DESC LIMIT 200")->fetchAll();

$returns = $pdo->query("SELECT sr.*,s.total_amount as sale_total FROM sell_returns sr JOIN sales s ON sr.sale_id=s.id ORDER BY sr.created_at DESC LIMIT 200")->fetchAll();

$shipments= $pdo->query("SELECT sh.*,s.total_amount FROM shipments sh LEFT JOIN sales s ON sh.sale_id=s.id ORDER BY sh.created_at DESC LIMIT 200")->fetchAll();

$discounts= $pdo->query("SELECT * FROM discounts ORDER BY created_at DESC")->fetchAll();

$smartInv = $pdo->query("SELECT si.*,s.total_amount FROM smart_invoice_items si JOIN sales s ON si.sale_id=s.id ORDER BY si.created_at DESC LIMIT 200")->fetchAll();

$laybys   = $pdo->query("SELECT l.*,u.firstname,u.lastname FROM laybys l LEFT JOIN users u ON l.customer_id=u.id ORDER BY l.created_at DESC LIMIT 100")->fetchAll();
$customers = $pdo->query("SELECT id,firstname,lastname,email FROM users WHERE role='client' ORDER BY firstname,lastname")->fetchAll();
$products  = $pdo->query("SELECT id,item_name,sku,selling_price,quantity FROM products WHERE is_active=1 ORDER BY item_name")->fetchAll();

$activeSales  = array_filter($sales, fn($s)=>($s['status']??'completed')==='completed');
$totalRevenue = array_sum(array_column($activeSales,'total_amount'));
$totalSales   = count($activeSales);
$avgSale      = $totalSales>0?$totalRevenue/$totalSales:0;
$cashSales    = array_sum(array_column(array_filter($activeSales,fn($s)=>$s['payment_method']==='cash'),'total_amount'));
$cardSales    = array_sum(array_column(array_filter($activeSales,fn($s)=>in_array($s['payment_method'],['card'])),'total_amount'));

// Sales by payment mode - dynamic breakdown from DB
$salesByMode = [];
try {
    $mbStmt = $pdo->prepare("SELECT payment_method, COUNT(*) as cnt, SUM(total_amount) as total FROM sales WHERE DATE(sale_time)=? AND status='completed' GROUP BY payment_method ORDER BY total DESC");
    $mbStmt->execute([$from ?? date('Y-m-d')]);
    $salesByMode = $mbStmt->fetchAll();
} catch(Exception $e){ $salesByMode=[]; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sales & POS | QuickPOS</title>
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.bg-white{background:var(--card)!important;color:var(--text)!important}
table thead{background:var(--surface2)!important}
table tbody tr:hover td{background:var(--surface2)!important}
.border{border-color:var(--border)!important}
.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}
.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}
.tab-btn{padding:.45rem 1rem;border-radius:.5rem;font-size:.8rem;font-weight:600;cursor:pointer;transition:all .15s;white-space:nowrap}
.tab-btn.active{background:#4f46e5;color:#fff}
.tab-btn:not(.active){background:#e0e7ff;color:#3730a3}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;background:var(--input-bg,var(--card))!important;color:var(--text)!important;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:background .2s,border-color .2s}
.inp:focus{border-color:var(--accent)!important;box-shadow:0 0 0 2px rgba(108,143,255,.15)!important}
table.dataTable td,table.dataTable th{font-size:.8rem}
.dt-toolbar{padding:0 0 4px 0}
.dt-btn{display:inline-block;padding:4px 10px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:6px;font-size:.72rem;font-weight:600;color:#475569;cursor:pointer;margin-right:3px}
.dt-btn:hover{background:#e2e8f0}
.dt-search input{border:1px solid #d1d5db;border-radius:8px;padding:5px 12px;font-size:.8rem;outline:none;min-width:220px}
.dt-search input:focus{border-color:#6366f1;box-shadow:0 0 0 2px #e0e7ff}
.dt-footer{padding:4px 0 0 0}
.dataTables_paginate .paginate_button{padding:3px 9px;border-radius:6px;cursor:pointer;font-size:.75rem;display:inline-block}
.dataTables_paginate .paginate_button.current{background:#4f46e5;color:#fff!important;border-radius:6px}
.dataTables_paginate .paginate_button:hover:not(.current){background:#e0e7ff}
.badge{padding:.15rem .6rem;border-radius:999px;font-size:.7rem;font-weight:700;display:inline-block}
.b-cash{background:#dcfce7;color:#166534}.b-card{background:#dbeafe;color:#1e40af}
.b-mobile{background:#fef3c7;color:#92400e}.b-void{background:#fee2e2;color:#991b1b}
.b-completed{background:#dcfce7;color:#166534}.b-pending{background:#fef9c3;color:#854d0e}
.b-active{background:#dbeafe;color:#1e40af}.b-cancelled{background:#fee2e2;color:#991b1b}
</style>

<?php
/*
 * ─────────────────────────────────────────────────────────────
 * FIX: Define switchTab + tabTables EARLY in <head> as an
 *      inline script so it is always available before any
 *      onclick="switchTab(...)" handler can fire.
 *
 *      initDT is also declared here with a no-op guard so the
 *      reference inside switchTab never throws; the real body
 *      script below overwrites it once jQuery/DataTables load.
 * ─────────────────────────────────────────────────────────────
 */
?>
<script>
// ── Declared early so onclick handlers always resolve them ──
var dtInited = {};

// Lightweight stub – replaced by full version once jQuery loads
function initDT(id, extraOpts) {
    // no-op until jQuery + DataTables are ready
    // The real implementation overwrites this function below.
}

var TAB_TABLES = {
    'all_sales':     'tblSales',
    'smart_invoice': 'tblSmartInv',
    'pos_list':      'tblPOSSessions',
    'drafts':        'tblLaybys',
    'quotations':    'tblQuotes',
    'returns':       'tblReturns',
    'shipments':     'tblShipments'
};

function switchTab(t, btn) {
    document.querySelectorAll('.tab-panel').forEach(function(p){ p.classList.add('hidden'); });
    var panel = document.getElementById('tab-' + t);
    if (panel) panel.classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(function(b){ b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    history.replaceState(null, '', '?tab=' + t + '&from=<?= $from ?>&to=<?= $to ?>');
    var tid = TAB_TABLES[t];
    if (tid) setTimeout(function(){ initDT(tid); }, 80);
}

function openModal(id)  { var el=document.getElementById(id); if(el) el.classList.add('open'); }
function closeModal(id) { var el=document.getElementById(id); if(el) el.classList.remove('open'); }
</script>
</head>
<body>
<?php include 'admin_nav.php'; ?>

<main class="max-w-7xl mx-auto px-4 py-6">

<!-- Date filter + KPI -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5">
    <div class="flex gap-2 text-sm items-center">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
            <input type="date" name="from" value="<?= $from ?>" class="border border-gray-300 rounded-lg px-2 py-1 text-sm">
            <span class="text-gray-500">→</span>
            <input type="date" name="to" value="<?= $to ?>" class="border border-gray-300 rounded-lg px-2 py-1 text-sm">
            <button type="submit" class="bg-indigo-600 text-white px-3 py-1 rounded-lg text-xs font-semibold">Filter</button>
        </form>
    </div>
    <a href="../pos.php" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-xl text-sm font-bold transition shadow flex items-center gap-1.5">🖥 Open POS</a>
</div>

<!-- KPI -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
    <?php $kpis=[
        ['l'=>'Revenue',    'v'=>$currencySymbol.number_format($totalRevenue,2),'c'=>'bg-indigo-50 text-indigo-700','i'=>'💰'],
        ['l'=>'Sale Count', 'v'=>$totalSales,                                   'c'=>'bg-blue-50 text-blue-700',   'i'=>'🧾'],
        ['l'=>'Avg Sale',   'v'=>$currencySymbol.number_format($avgSale,2),     'c'=>'bg-purple-50 text-purple-700','i'=>'📊'],
        ['l'=>'Cash Sales', 'v'=>$currencySymbol.number_format($cashSales,2),   'c'=>'bg-emerald-50 text-emerald-700','i'=>'💵'],
    ]; foreach($kpis as $k): ?>
    <div class="<?= $k['c'] ?> rounded-xl p-4 flex items-center gap-3">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-xl font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Sales by Payment Mode -->
<?php if (!empty($salesByMode)): ?>
<div class="mb-6 bg-white rounded-xl border border-gray-100 p-4">
    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">💳 Sales by Payment Mode</p>
    <div class="flex flex-wrap gap-3">
        <?php
        $pmIcons2=['cash'=>'💵','mobile_money'=>'📱','card'=>'💳','bank_transfer'=>'🏦','credit'=>'💰'];
        foreach($salesByMode as $m):
            $pct = $totalRevenue>0 ? round($m['total']/$totalRevenue*100,1) : 0;
        ?>
        <div class="flex-1 min-w-36 bg-gray-50 rounded-xl p-3 border border-gray-100">
            <div class="flex items-center gap-2 mb-1">
                <span><?= $pmIcons2[$m['payment_method']] ?? '💳' ?></span>
                <span class="text-sm font-semibold text-gray-700"><?= ucfirst(str_replace('_',' ',$m['payment_method'])) ?></span>
                <span class="ml-auto text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full font-bold"><?= $pct ?>%</span>
            </div>
            <p class="text-lg font-bold text-gray-900"><?= $currencySymbol . number_format($m['total'],2) ?></p>
            <p class="text-xs text-gray-400"><?= $m['cnt'] ?> transaction<?= $m['cnt']!=1?'s':'' ?></p>
            <div class="mt-2 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                <div class="h-full bg-indigo-500 rounded-full" style="width:<?= $pct ?>%"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Tab Bar -->
<div class="flex flex-wrap gap-1.5 mb-6 bg-indigo-50 p-3 rounded-xl border border-indigo-100">
    <?php $tabs=['all_sales'=>'📋 All Sales','smart_invoice'=>'🧾 Smart Invoice','pos_list'=>'🖥 POS Sessions',
                 'drafts'=>'📝 Drafts/Laybys','quotations'=>'📄 Quotations','returns'=>'↩ Sell Returns',
                 'shipments'=>'🚚 Shipments','discounts'=>'🏷 Discounts','import_sales'=>'📥 Import'];
    foreach($tabs as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>',this)"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- ALL SALES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-all_sales" class="tab-panel <?= $tab!=='all_sales'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-4">
        <div>
            <h2 class="font-semibold text-gray-700">All Sales — <?= date('d M',strtotime($from)) ?> to <?= date('d M Y',strtotime($to)) ?></h2>
            <p class="text-xs text-gray-400 mt-0.5"><?= $totalSales ?> active sale<?= $totalSales!==1?'s':'' ?>
                <?php if($voidCount>0): ?> · <span class="text-red-400 font-semibold"><?= $voidCount ?> voided/purged</span><?php endif; ?></p>
        </div>
        <div class="flex items-center gap-3">
            <?php if($voidCount>0): ?>
            <a href="?tab=all_sales&from=<?= $from ?>&to=<?= $to ?>&show_voided=<?= $showVoided?'0':'1' ?>"
               class="text-xs border border-red-300 text-red-600 px-3 py-1.5 rounded-lg hover:bg-red-50 font-medium transition">
                <?= $showVoided?'🙈 Hide Voided':'👁 Show Voided ('.$voidCount.')' ?>
            </a>
            <?php endif; ?>
        </div>
    </div>
    <div class="overflow-x-auto">
    <table id="tblSales" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Date/Time</th><th>Customer</th><th>Cashier</th><th>Subtotal</th><th>Tax</th><th>Total</th><th>Method</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sales as $s): ?>
        <tr class="<?= ($s['status']??'')==='void'?'opacity-50 bg-red-50 line-through-none':'' ?>">
            <td class="font-mono">#<?= $s['id'] ?></td>
            <td><?= date('d M Y H:i',strtotime($s['sale_time'])) ?></td>
            <td><?= htmlspecialchars(trim(($s['cust_first']??'').' '.($s['cust_last']??''))?:('Walk-in')) ?></td>
            <td class="text-gray-500 text-xs"><?= htmlspecialchars(trim(($s['cashier_first']??'').' '.($s['cashier_last']??''))?: '—') ?></td>
            <td><?= $currencySymbol.number_format((float)$s['subtotal'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$s['tax_amount'],2) ?></td>
            <td class="font-bold"><?= $currencySymbol.number_format((float)$s['total_amount'],2) ?></td>
            <td><span class="badge b-<?= in_array($s['payment_method'],['cash','card','mobile'])?$s['payment_method']:'card' ?>"><?= ucfirst($s['payment_method']) ?></span></td>
            <td>
                <?php $st=$s['status']??'completed';
                $stBadge=['completed'=>'b-completed','void'=>'b-void','refunded'=>'b-mobile','purged'=>'b-void'];?>
                <span class="badge <?= $stBadge[$st]??'b-pending' ?>"><?= ucfirst($st) ?></span>
            </td>
            <td class="whitespace-nowrap">
                <button onclick="openSalePreview(<?= $s['id'] ?>)" class="text-slate-600 hover:underline text-xs mr-1">👁 View</button>
                <?php if(($s['status']??'completed')==='completed'): ?>
                <button onclick="openReturnModal(<?= $s['id'] ?>,<?= $s['total_amount'] ?>)" class="text-orange-500 hover:underline text-xs mr-1">Return</button>
                <button onclick="submitSmartInv(<?= $s['id'] ?>)" class="text-blue-500 hover:underline text-xs mr-1">e-Invoice</button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- SMART INVOICE -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-smart_invoice" class="tab-panel <?= $tab!=='smart_invoice'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <div>
            <h2 class="font-semibold text-gray-700">Smart Invoice / ZRA e-Invoice</h2>
            <p class="text-xs text-gray-500 mt-1">Electronic invoices submitted to the tax authority. Click <strong>e-Invoice</strong> on any sale to submit.</p>
        </div>
        <span class="bg-blue-100 text-blue-700 text-xs font-semibold px-3 py-1 rounded-full"><?= count($smartInv) ?> submitted</span>
    </div>

    <!-- Stats row -->
    <div class="grid grid-cols-3 gap-4 mb-5">
        <?php
        $siPending  = count(array_filter($smartInv,fn($i)=>$i['status']==='pending'));
        $siSubmitted= count(array_filter($smartInv,fn($i)=>$i['status']==='submitted'));
        $siAccepted = count(array_filter($smartInv,fn($i)=>$i['status']==='accepted'));
        ?>
        <div class="bg-yellow-50 rounded-xl p-3 text-center"><p class="text-2xl font-bold text-yellow-700"><?= $siPending ?></p><p class="text-xs text-gray-500">Pending</p></div>
        <div class="bg-blue-50 rounded-xl p-3 text-center"><p class="text-2xl font-bold text-blue-700"><?= $siSubmitted ?></p><p class="text-xs text-gray-500">Submitted</p></div>
        <div class="bg-green-50 rounded-xl p-3 text-center"><p class="text-2xl font-bold text-green-700"><?= $siAccepted ?></p><p class="text-xs text-gray-500">Accepted</p></div>
    </div>

    <div class="overflow-x-auto">
    <table id="tblSmartInv" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Invoice #</th><th>Sale ID</th><th>Sale Total</th><th>Status</th><th>Submitted At</th></tr>
        </thead>
        <tbody>
        <?php foreach ($smartInv as $i): ?>
        <tr>
            <td class="font-mono text-xs font-semibold"><?= htmlspecialchars($i['invoice_number']??'—') ?></td>
            <td>#<?= $i['sale_id'] ?></td>
            <td><?= $currencySymbol.number_format((float)$i['total_amount'],2) ?></td>
            <td><span class="badge b-<?= $i['status']==='accepted'?'completed':($i['status']==='submitted'?'active':'pending') ?>"><?= ucfirst($i['status']) ?></span></td>
            <td><?= $i['submitted_at']?date('d M Y H:i',strtotime($i['submitted_at'])):'—' ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($smartInv)): ?>
        <tr><td colspan="5" class="text-center py-8 text-gray-400">No smart invoices yet. Submit from All Sales tab.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- POS SESSIONS LIST -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-pos_list" class="tab-panel <?= $tab!=='pos_list'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">POS Sessions</h2>
    <?php $sessions=$pdo->query("SELECT cs.*,u.firstname,u.lastname,
        (SELECT COUNT(*) FROM sales WHERE session_id=cs.id) as sale_count,
        (SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE session_id=cs.id) as session_total
        FROM cashier_sessions cs LEFT JOIN users u ON cs.cashier_id=u.id ORDER BY cs.start_time DESC LIMIT 100")->fetchAll(); ?>
    <div class="overflow-x-auto">
    <table id="tblPOSSessions" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Session</th><th>Cashier</th><th>Started</th><th>Ended</th><th>Sales</th><th>Total</th><th>Starting Cash</th><th>Actual Cash</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach($sessions as $s): ?>
        <tr>
            <td>#<?= $s['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars(($s['firstname']??'').' '.($s['lastname']??'')) ?></td>
            <td><?= date('d M Y H:i',strtotime($s['start_time'])) ?></td>
            <td><?= $s['end_time']?date('d M Y H:i',strtotime($s['end_time'])):'<span class="badge b-active">Active</span>' ?></td>
            <td class="font-bold"><?= $s['sale_count'] ?></td>
            <td class="font-bold text-emerald-700"><?= $currencySymbol.number_format((float)$s['session_total'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$s['starting_cash'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$s['actual_cash'],2) ?></td>
            <td><span class="badge b-<?= $s['status'] ?>"><?= ucfirst($s['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- DRAFTS / LAYBYS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-drafts" class="tab-panel <?= $tab!=='drafts'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">Drafts & Laybys (<?= count($laybys) ?>)</h2>
    <div class="overflow-x-auto">
    <table id="tblLaybys" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Layby #</th><th>Customer</th><th>Total</th><th>Deposit</th><th>Balance</th><th>Due Date</th><th>Plan</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach($laybys as $l): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($l['layby_number']??'—') ?></td>
            <td class="font-medium"><?= htmlspecialchars(($l['firstname']??'').' '.($l['lastname']??'Customer')) ?></td>
            <td><?= $currencySymbol.number_format((float)$l['total_amount'],2) ?></td>
            <td class="text-green-600"><?= $currencySymbol.number_format((float)$l['deposit_amount'],2) ?></td>
            <td class="font-bold text-red-600"><?= $currencySymbol.number_format((float)$l['balance_amount'],2) ?></td>
            <td><?= date('d M Y',strtotime($l['due_date'])) ?></td>
            <td><?= ucfirst($l['payment_plan']) ?></td>
            <td><span class="badge b-<?= $l['status'] ?>"><?= ucfirst($l['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- QUOTATIONS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-quotations" class="tab-panel <?= $tab!=='quotations'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Quotations (<?= count($quotes) ?>)</h2>
        <button onclick="openQuoteModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ New Quote</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblQuotes" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Quote #</th><th>Customer</th><th>Total</th><th>Valid Until</th><th>Status</th><th>Created</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach($quotes as $q): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($q['quote_number']??'Q-'.$q['id']) ?></td>
            <td class="font-medium"><?= htmlspecialchars(($q['firstname']??'').' '.($q['lastname']??'Customer')) ?></td>
            <td class="font-semibold"><?= $currencySymbol.number_format((float)$q['total_amount'],2) ?></td>
            <td class="<?= strtotime($q['valid_until'])<time()?'text-red-500 font-semibold':'' ?>"><?= date('d M Y',strtotime($q['valid_until'])) ?></td>
            <td>
                <?php $qsc=['pending'=>'b-pending','approved'=>'b-completed','rejected'=>'b-void','converted'=>'b-active','expired'=>'b-void'];?>
                <span class="badge <?= $qsc[$q['status']]??'b-pending' ?>"><?= ucfirst($q['status']) ?></span>
            </td>
            <td><?= date('d M Y',strtotime($q['created_at'])) ?></td>
            <td class="whitespace-nowrap">
                <button onclick="openQuoteStatusModal(<?= $q['id'] ?>,'<?= $q['status'] ?>')" class="text-slate-600 hover:underline text-xs mr-1">Status</button>
                <button onclick="printQuote(<?= $q['id'] ?>)" class="text-indigo-500 hover:underline text-xs mr-1">Print</button>
                <button onclick="delQuote(<?= $q['id'] ?>)" class="text-red-400 hover:underline text-xs">Delete</button>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($quotes)): ?>
        <tr><td colspan="7" class="text-center py-8 text-gray-400">No quotes yet. Click <strong>+ New Quote</strong> to create one.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- SELL RETURNS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-returns" class="tab-panel <?= $tab!=='returns'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Sell Returns (<?= count($returns) ?>)</h2>
        <button onclick="openReturnModal()" class="bg-orange-500 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-orange-600">+ New Return</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblReturns" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Sale ID</th><th>Return Date</th><th>Refund Amount</th><th>Method</th><th>Reason</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach($returns as $r): ?>
        <tr>
            <td><?= $r['id'] ?></td>
            <td>#<?= $r['sale_id'] ?></td>
            <td><?= date('d M Y',strtotime($r['return_date'])) ?></td>
            <td class="font-bold text-orange-600"><?= $currencySymbol.number_format((float)$r['total_refund'],2) ?></td>
            <td><?= ucfirst(str_replace('_',' ',$r['refund_method'])) ?></td>
            <td class="max-w-xs truncate text-xs"><?= htmlspecialchars($r['reason']??'—') ?></td>
            <td><span class="badge b-<?= $r['status']==='approved'?'completed':'pending' ?>"><?= ucfirst($r['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- SHIPMENTS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-shipments" class="tab-panel <?= $tab!=='shipments'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Shipments (<?= count($shipments) ?>)</h2>
        <button onclick="openShipModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ New Shipment</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblShipments" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Sale</th><th>Tracking</th><th>Carrier</th><th>Shipped</th><th>Est. Delivery</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach($shipments as $s): ?>
        <tr>
            <td><?= $s['id'] ?></td>
            <td>#<?= $s['sale_id'] ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($s['tracking_number']??'—') ?></td>
            <td><?= htmlspecialchars($s['carrier']??'—') ?></td>
            <td><?= $s['shipped_date']?date('d M Y',strtotime($s['shipped_date'])):'—' ?></td>
            <td><?= $s['estimated_delivery']?date('d M Y',strtotime($s['estimated_delivery'])):'—' ?></td>
            <td><span class="badge b-<?= $s['status']==='delivered'?'completed':($s['status']==='shipped'||$s['status']==='in_transit'?'active':'pending') ?>"><?= ucfirst(str_replace('_',' ',$s['status'])) ?></span></td>
            <td><button onclick='openShipModal(<?= json_encode($s) ?>)' class="text-indigo-600 hover:underline text-xs">Edit</button></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- DISCOUNTS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-discounts" class="tab-panel <?= $tab!=='discounts'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Discounts (<?= count($discounts) ?>)</h2>
        <button onclick="openDiscModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ Add Discount</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
    <?php foreach($discounts as $d):
        $isActive=$d['is_active']&&(!$d['end_date']||strtotime($d['end_date'])>=time()); ?>
    <div class="border <?= $isActive?'border-indigo-200 bg-indigo-50':'border-gray-200 bg-gray-50 opacity-70' ?> rounded-xl p-4">
        <div class="flex justify-between items-start mb-2">
            <div>
                <p class="font-bold text-gray-800"><?= htmlspecialchars($d['name']) ?></p>
                <p class="text-2xl font-black <?= $isActive?'text-indigo-700':'text-gray-400' ?> mt-1">
                    <?= $d['discount_type']==='percentage'?$d['amount'].'%':$currencySymbol.number_format((float)$d['amount'],2) ?>
                </p>
            </div>
            <span class="badge <?= $isActive?'b-active':'b-cancelled' ?>"><?= $isActive?'Active':'Inactive' ?></span>
        </div>
        <div class="text-xs text-gray-500 space-y-0.5">
            <p>Applies to: <?= ucfirst(str_replace('_',' ',$d['applies_to'])) ?></p>
            <?php if($d['min_order_value']>0): ?><p>Min order: <?= $currencySymbol.number_format((float)$d['min_order_value'],2) ?></p><?php endif; ?>
            <?php if($d['start_date']||$d['end_date']): ?><p>Valid: <?= $d['start_date']?date('d M Y',strtotime($d['start_date'])):'—' ?> → <?= $d['end_date']?date('d M Y',strtotime($d['end_date'])):'Open' ?></p><?php endif; ?>
        </div>
        <div class="flex gap-2 mt-3">
            <button onclick='openDiscModal(<?= json_encode($d) ?>)' class="text-indigo-600 text-xs hover:underline">Edit</button>
            <button onclick="delDiscount(<?= $d['id'] ?>)" class="text-red-400 text-xs hover:underline">Delete</button>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if(empty($discounts)): ?>
    <div class="col-span-3 py-12 text-center text-gray-400">No discounts yet. <button onclick="openDiscModal()" class="text-indigo-600 underline">Create first discount</button></div>
    <?php endif; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- IMPORT SALES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-import_sales" class="tab-panel <?= $tab!=='import_sales'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 max-w-lg">
    <h2 class="font-semibold text-gray-700 mb-2">Import Sales (Historical)</h2>
    <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-4 mb-4 text-sm text-indigo-800">
        <p class="font-semibold mb-1">CSV Format:</p>
        <code class="text-xs">sale_time, subtotal, total_amount, tax_amount, amount_paid, change_given, payment_method</code>
    </div>
    <form id="importSalesForm" enctype="multipart/form-data" class="space-y-3">
        <input type="hidden" name="action" value="import_sales">
        <div><label class="label">CSV File</label><input type="file" name="csv_file" accept=".csv" class="inp" required></div>
        <button type="submit" class="w-full bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Import Sales</button>
    </form>
    <div id="importSalesResult" class="mt-3"></div>
    <div class="mt-4 pt-4 border-t">
        <a href="data:text/csv;charset=utf-8,sale_time,subtotal,total_amount,tax_amount,amount_paid,change_given,payment_method%0A2026-01-15 10:30:00,100.00,115.00,15.00,115.00,0.00,cash"
           download="sales_import_template.csv"
           class="inline-block border border-indigo-300 text-indigo-700 text-sm px-4 py-1.5 rounded-lg hover:bg-indigo-50">⬇ Download Template</a>
    </div>
</div>
</div>

</main>

<!-- ══════════ MODALS ══════════ -->

<!-- Sale Preview Modal -->
<div id="salePreviewModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
    <div class="flex justify-between items-start mb-4">
        <h3 class="text-lg font-bold text-gray-800">🧾 Sale Details</h3>
        <button onclick="closeModal('salePreviewModal')" class="text-gray-400 hover:text-gray-600 text-xl leading-none">✕</button>
    </div>
    <div id="salePreviewLoading" class="py-12 text-center text-gray-400">Loading…</div>
    <div id="salePreviewContent" class="hidden">
        <!-- Void/Purge info banner -->
        <div id="spVoidBanner" class="hidden mb-3 rounded-xl border border-red-300 bg-red-50 p-3 text-sm">
            <p class="font-bold text-red-700">⛔ <span id="spVoidTitle"></span></p>
            <p class="text-red-600 mt-0.5">Reason: <span id="spVoidReason" class="italic"></span></p>
            <p class="text-red-500 text-xs mt-0.5">By <span id="spVoidBy"></span> on <span id="spVoidAt"></span></p>
        </div>
        <!-- Header info grid -->
        <div class="grid grid-cols-2 gap-3 text-sm mb-4 pb-4 border-b">
            <div><span class="text-gray-500">Sale #</span><span id="spId" class="font-bold ml-1"></span></div>
            <div><span class="text-gray-500">Status</span><span id="spStatus" class="font-bold ml-1"></span></div>
            <div><span class="text-gray-500">Date</span><span id="spDate" class="font-medium ml-1"></span></div>
            <div><span class="text-gray-500">Method</span><span id="spMethod" class="font-medium ml-1"></span></div>
            <div><span class="text-gray-500">Customer</span><span id="spCustomer" class="font-medium ml-1"></span></div>
            <div><span class="text-gray-500">Cashier</span><span id="spCashier" class="font-medium ml-1"></span></div>
        </div>
        <!-- Items table -->
        <table class="w-full text-sm mb-4">
            <thead><tr class="bg-gray-50 text-xs text-gray-500 uppercase">
                <th class="px-3 py-2 text-left">Item</th>
                <th class="px-3 py-2 text-center">Qty</th>
                <th class="px-3 py-2 text-right">Unit Price</th>
                <th class="px-3 py-2 text-right">Total</th>
            </tr></thead>
            <tbody id="spItemsBody"></tbody>
        </table>
        <!-- Totals -->
        <div class="border-t pt-3 text-sm space-y-1">
            <div class="flex justify-between"><span class="text-gray-500">Subtotal</span><span id="spSubtotal" class="font-medium"></span></div>
            <div class="flex justify-between"><span class="text-gray-500">Tax</span><span id="spTax" class="font-medium"></span></div>
            <div class="flex justify-between text-base font-bold"><span>Total</span><span id="spTotal" class="text-indigo-700"></span></div>
            <div class="flex justify-between"><span class="text-gray-500">Paid</span><span id="spPaid" class="font-medium text-green-600"></span></div>
            <div class="flex justify-between"><span class="text-gray-500">Change</span><span id="spChange" class="font-medium"></span></div>
        </div>
    </div>
    <!-- Action buttons -->
    <div id="salePreviewActions" class="hidden mt-5 pt-4 border-t space-y-3">
        <div class="flex gap-2">
            <button onclick="printSaleReceipt()" class="flex-1 bg-indigo-600 text-white py-2 rounded-xl text-sm font-semibold hover:bg-indigo-700">🖨 Print Receipt</button>
            <button onclick="closeModal('salePreviewModal')" class="flex-1 border border-gray-300 py-2 rounded-xl text-sm">Close</button>
        </div>
        <!-- Void section -->
        <div id="spVoidSection" class="border border-orange-200 rounded-xl p-3 bg-orange-50">
            <p class="text-xs font-bold text-orange-700 mb-2">⚠️ VOID SALE — Soft delete. Kept for audit, excluded from reports. Stock is restored.</p>
            <div class="flex gap-2">
                <input id="spVoidReasonInput" class="inp flex-1 text-sm" placeholder="Reason for voiding (required)…">
                <button id="spVoidBtn" onclick="voidFromPreview()" class="bg-orange-500 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-orange-600 shrink-0">Void</button>
            </div>
        </div>
        <!-- Purge section -->
        <div id="spPurgeSection" class="border border-red-300 rounded-xl p-3 bg-red-50">
            <p class="text-xs font-bold text-red-700 mb-1">🗑 PERMANENT PURGE — Deletes this sale from ALL tables including smart invoices, returns & shipments. Cannot be undone.</p>
            <p class="text-xs text-red-500 mb-2">Use only for genuine data entry mistakes (e.g. test sale, wrong entry).</p>
            <div class="flex gap-2">
                <input id="spPurgeReasonInput" class="inp flex-1 text-sm border-red-300" placeholder="Reason for purging (required)…">
                <button id="spPurgeBtn" onclick="purgeFromPreview()" class="bg-red-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-red-700 shrink-0">Purge</button>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Quote Status Modal -->
<div id="quoteStatusModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Update Quote Status</h3>
    <input type="hidden" id="qsQuoteId" value="">
    <div class="space-y-2 mb-5">
        <?php foreach(['pending'=>['🕐','Pending','b-pending'],'approved'=>['✅','Approved','b-completed'],'rejected'=>['❌','Rejected','b-void'],'converted'=>['🔄','Converted to Sale','b-active'],'expired'=>['⏰','Expired','b-void']] as $sv=>[$ico,$sl,$bc]): ?>
        <button onclick="setQuoteStatus('<?= $sv ?>')"
                class="w-full text-left px-4 py-2.5 rounded-xl border border-gray-200 hover:border-indigo-400 hover:bg-indigo-50 text-sm font-medium flex items-center gap-2 transition">
            <span><?= $ico ?></span> <?= $sl ?>
        </button>
        <?php endforeach; ?>
    </div>
    <button onclick="closeModal('quoteStatusModal')" class="w-full border border-gray-300 py-2 rounded-xl text-sm">Cancel</button>
</div>
</div>

<!-- Quote Modal -->
<div id="quoteModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">📄 Create New Quote</h3>
    <div id="quoteModalMsg" class="mb-2"></div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div>
            <label class="label">Customer *</label>
            <select id="qCustomer" class="inp">
                <option value="">— Select Customer —</option>
                <?php foreach($customers as $c): ?>
                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['firstname'].' '.$c['lastname']) ?> (<?= htmlspecialchars($c['email']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="label">Valid Until</label>
            <input type="date" id="qValidUntil" class="inp" value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
        </div>
    </div>

    <!-- Product picker -->
    <div class="flex gap-2 mb-3">
        <select id="qProductPicker" class="inp flex-1">
            <option value="">— Add a product —</option>
            <?php foreach($products as $p): ?>
            <option value="<?= $p['id'] ?>"
                    data-name="<?= htmlspecialchars($p['item_name']) ?>"
                    data-price="<?= $p['selling_price'] ?>"
                    data-stock="<?= $p['quantity'] ?>">
                <?= htmlspecialchars($p['item_name']) ?>
                <?= $p['sku']?'('.$p['sku'].')':'' ?>
                — <?= $currencySymbol.number_format($p['selling_price'],2) ?>
                (Stock: <?= $p['quantity'] ?>)
            </option>
            <?php endforeach; ?>
        </select>
        <button type="button" onclick="qAddProduct()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700 shrink-0">+ Add</button>
    </div>

    <!-- Items table -->
    <div class="border border-gray-200 rounded-xl overflow-hidden mb-4">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                <tr><th class="px-3 py-2 text-left">Product</th><th class="px-3 py-2">Price</th><th class="px-3 py-2">Qty</th><th class="px-3 py-2">Total</th><th class="px-3 py-2"></th></tr>
            </thead>
            <tbody id="qItemsBody">
                <tr id="qEmptyRow"><td colspan="5" class="text-center py-6 text-gray-400">No items added yet.</td></tr>
            </tbody>
        </table>
    </div>

    <!-- Summary + actions -->
    <div class="flex items-end justify-between gap-4">
        <div class="flex-1">
            <label class="label">Notes</label>
            <textarea id="qNotes" class="inp h-14" placeholder="Optional notes for the customer…"></textarea>
        </div>
        <div class="text-right shrink-0">
            <p class="text-xs text-gray-500 mb-0.5">Quote Total</p>
            <p id="qTotal" class="text-3xl font-black text-indigo-700"><?= $currencySymbol ?>0.00</p>
        </div>
    </div>
    <div class="flex gap-2 mt-4">
        <button type="button" onclick="submitQuote()" class="flex-1 bg-indigo-600 text-white py-2.5 rounded-xl font-bold text-sm hover:bg-indigo-700">💾 Save Quote</button>
        <button type="button" onclick="closeModal('quoteModal')" class="flex-1 border border-gray-300 py-2 rounded-xl text-sm">Cancel</button>
    </div>
</div>
</div>

<!-- Return Modal -->
<div id="returnModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">↩ Record Sell Return</h3>
    <form id="returnForm" class="space-y-3">
        <input type="hidden" name="action" value="save_return">
        <div><label class="label">Sale ID</label><input name="sale_id" id="retSaleId" type="number" class="inp" required></div>
        <div><label class="label">Return Date</label><input name="return_date" type="date" class="inp" value="<?= date('Y-m-d') ?>"></div>
        <div><label class="label">Refund Amount</label><input name="total_refund" id="retAmount" type="number" step="0.01" class="inp" required></div>
        <div><label class="label">Refund Method</label>
            <select name="refund_method" class="inp">
                <option value="cash">Cash</option><option value="card">Card</option><option value="credit_note">Credit Note</option>
            </select>
        </div>
        <div><label class="label">Reason</label><textarea name="reason" class="inp h-16"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-orange-500 text-white py-2 rounded-lg text-sm font-semibold">Submit Return</button>
            <button type="button" onclick="closeModal('returnModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Shipment Modal -->
<div id="shipModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">🚚 Shipment</h3>
    <form id="shipForm" class="space-y-3">
        <input type="hidden" name="action" value="save_shipment">
        <input type="hidden" name="id" id="shipId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Sale ID</label><input name="sale_id" id="shipSaleId" type="number" class="inp" required></div>
            <div><label class="label">Carrier</label><input name="carrier" id="shipCarrier" class="inp" placeholder="DHL, FedEx…"></div>
        </div>
        <div><label class="label">Tracking Number</label><input name="tracking_number" id="shipTracking" class="inp"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Shipped Date</label><input name="shipped_date" id="shipDate" type="date" class="inp"></div>
            <div><label class="label">Est. Delivery</label><input name="estimated_delivery" id="shipEst" type="date" class="inp"></div>
        </div>
        <div><label class="label">Status</label>
            <select name="status" id="shipStatus" class="inp">
                <option value="pending">Pending</option><option value="shipped">Shipped</option>
                <option value="in_transit">In Transit</option><option value="delivered">Delivered</option><option value="returned">Returned</option>
            </select>
        </div>
        <div><label class="label">Notes</label><textarea name="notes" id="shipNotes" class="inp h-14"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('shipModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Discount Modal -->
<div id="discModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">🏷 Discount</h3>
    <form id="discForm" class="space-y-3">
        <input type="hidden" name="action" value="save_discount">
        <input type="hidden" name="id" id="discId" value="0">
        <div><label class="label">Name</label><input name="name" id="discName" class="inp" required></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Type</label>
                <select name="discount_type" id="discType" class="inp">
                    <option value="percentage">Percentage %</option><option value="fixed">Fixed Amount</option>
                </select>
            </div>
            <div><label class="label">Amount</label><input name="amount" id="discAmount" type="number" step="0.01" class="inp" required></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Min Order Value</label><input name="min_order_value" id="discMin" type="number" step="0.01" class="inp" value="0"></div>
            <div><label class="label">Applies To</label>
                <select name="applies_to" id="discApplies" class="inp">
                    <option value="all">All Sales</option><option value="category">Category</option>
                    <option value="product">Product</option><option value="customer_group">Customer Group</option>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Start Date</label><input name="start_date" id="discStart" type="date" class="inp"></div>
            <div><label class="label">End Date</label><input name="end_date" id="discEnd" type="date" class="inp"></div>
        </div>
        <div><label class="label">Status</label>
            <select name="is_active" id="discActive" class="inp"><option value="1">Active</option><option value="0">Inactive</option></select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('discModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- ══════════ SCRIPTS ══════════ -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
// ── Now that jQuery + DataTables are loaded, overwrite the stub initDT ──
initDT = function(id, extraOpts) {
    if (dtInited[id]) return;
    if ($.fn.DataTable.isDataTable('#' + id)) { $('#' + id).DataTable().destroy(); }
    var base = {
        pageLength: 25,
        lengthMenu: [[10,25,50,100,250,-1],['10','25','50','100','250','All']],
        dom: '<"dt-toolbar flex flex-wrap items-center justify-between gap-2 mb-3"<"flex gap-1"B><"dt-search"f>>rt<"dt-footer flex items-center justify-between mt-3 text-xs text-gray-500"<i><p>>',
        buttons: [
            {extend:'csv',   text:'CSV',   className:'dt-btn'},
            {extend:'excel', text:'Excel', className:'dt-btn'},
            {extend:'print', text:'Print', className:'dt-btn'}
        ],
        language: {
            search: '', searchPlaceholder: '🔍 Search…', lengthMenu: 'Show _MENU_',
            info: '_START_–_END_ of _TOTAL_ records', paginate: {previous:'‹', next:'›'}
        },
        order: [[0,'desc']]
    };
    $('#' + id).DataTable(Object.assign({}, base, extraOpts || {}));
    dtInited[id] = true;
};

// Init the current tab's DataTable on DOM ready
$(function(){
    var ct  = '<?= $tab ?>';
    var tid = TAB_TABLES[ct];
    if (tid) setTimeout(function(){ initDT(tid); }, 80);
});

/* ── Quotes ── */
var qItems   = [];
var qCurrSym = '<?= $currencySymbol ?>';

function openQuoteModal() {
    qItems = [];
    document.getElementById('qCustomer').value = '';
    document.getElementById('qNotes').value = '';
    document.getElementById('qProductPicker').value = '';
    var msg = document.getElementById('quoteModalMsg');
    if (msg) msg.innerHTML = '';
    renderQItems();
    openModal('quoteModal');
}

function qAddProduct() {
    var sel = document.getElementById('qProductPicker');
    var opt = sel.options[sel.selectedIndex];
    if (!opt.value) { alert('Select a product first.'); return; }
    var existing = qItems.find(function(i){ return i.product_id == opt.value; });
    if (existing) {
        existing.qty++;
        existing.subtotal = existing.qty * existing.unit_price;
    } else {
        qItems.push({
            product_id: opt.value,
            name:       opt.getAttribute('data-name'),
            unit_price: parseFloat(opt.getAttribute('data-price')),
            qty:        1,
            subtotal:   parseFloat(opt.getAttribute('data-price')),
            stock:      parseInt(opt.getAttribute('data-stock'))
        });
    }
    sel.value = '';
    renderQItems();
}

function qRemove(idx) { qItems.splice(idx, 1); renderQItems(); }

function qUpdateQty(idx, val) {
    var qty = Math.max(1, parseInt(val) || 1);
    if (qItems[idx].stock > 0 && qty > qItems[idx].stock) {
        alert('Only ' + qItems[idx].stock + ' in stock.'); return;
    }
    qItems[idx].qty     = qty;
    qItems[idx].subtotal = qty * qItems[idx].unit_price;
    renderQItems();
}

function renderQItems() {
    var tbody = document.getElementById('qItemsBody');
    if (!qItems.length) {
        tbody.innerHTML = '<tr id="qEmptyRow"><td colspan="5" class="text-center py-6 text-gray-400">No items added yet.</td></tr>';
        document.getElementById('qTotal').textContent = qCurrSym + '0.00';
        return;
    }
    var total = 0;
    tbody.innerHTML = qItems.map(function(it, i){
        total += it.subtotal;
        return '<tr class="border-t border-gray-100">'
            + '<td class="px-3 py-2 text-sm font-medium">' + it.name + '</td>'
            + '<td class="px-3 py-2 text-center text-sm">' + qCurrSym + it.unit_price.toFixed(2) + '</td>'
            + '<td class="px-3 py-2 text-center">'
            + '<input type="number" value="' + it.qty + '" min="1" onchange="qUpdateQty(' + i + ',this.value)"'
            + ' class="w-14 border border-gray-300 rounded px-1 py-0.5 text-center text-sm"></td>'
            + '<td class="px-3 py-2 text-center text-sm font-bold">' + qCurrSym + it.subtotal.toFixed(2) + '</td>'
            + '<td class="px-3 py-2 text-center"><button onclick="qRemove(' + i + ')" class="text-red-400 hover:text-red-600 text-xs">✕</button></td>'
            + '</tr>';
    }).join('');
    document.getElementById('qTotal').textContent = qCurrSym + total.toFixed(2);
}

async function submitQuote() {
    var customerId = document.getElementById('qCustomer').value;
    if (!customerId) { alert('Please select a customer.'); return; }
    if (!qItems.length) { alert('Add at least one item.'); return; }
    var payload = new FormData();
    payload.append('action',      'save_quote');
    payload.append('customer_id', customerId);
    payload.append('valid_until', document.getElementById('qValidUntil').value);
    payload.append('notes',       document.getElementById('qNotes').value);
    payload.append('items_json',  JSON.stringify(qItems));
    var btn = document.querySelector('#quoteModal button[onclick="submitQuote()"]');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
    try {
        var r = await fetch('', {method:'POST', body: payload});
        var j = await r.json();
        if (j.ok) { closeModal('quoteModal'); location.reload(); }
        else {
            var msg = document.getElementById('quoteModalMsg');
            if (msg) msg.innerHTML = '<div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg p-2 mb-2">❌ ' + j.msg + '</div>';
        }
    } catch(e) { alert('Network error: ' + e.message); }
    finally { if (btn) { btn.disabled = false; btn.textContent = '💾 Save Quote'; } }
}

function delQuote(id) {
    if (!confirm('Delete this quote? This cannot be undone.')) return;
    fetch('', {method:'POST', body: new URLSearchParams({action:'delete_quote', id:id})})
        .then(function(r){ return r.json(); })
        .then(function(j){ if (j.ok) location.reload(); else alert('Error deleting quote'); });
}

function printQuote(id) {
    window.open('../cashier/print_quote.php?id=' + id, '_blank');
}

/* ── Return ── */
function openReturnModal(saleId, amount) {
    document.getElementById('retSaleId').value = saleId || '';
    document.getElementById('retAmount').value = amount  || '';
    openModal('returnModal');
}
document.getElementById('returnForm').addEventListener('submit', async function(e){
    e.preventDefault();
    var r = await fetch('', {method:'POST', body: new FormData(e.target)});
    var j = await r.json();
    if (j.ok) location.reload(); else alert(j.msg);
});

/* ── Smart Invoice ── */
async function submitSmartInv(saleId) {
    if (!confirm('Submit sale #' + saleId + ' to Smart Invoice / ZRA?')) return;
    var r = await fetch('', {method:'POST', body: new URLSearchParams({action:'submit_smart_invoice', sale_id:saleId})});
    var j = await r.json();
    if (j.ok) { alert('✅ Invoice ' + j.invoice_number + ' submitted!'); location.reload(); }
    else alert('Error: ' + j.msg);
}

/* ── Sale Preview + Void + Purge + Print ── */
var spCurrentSaleId = null;
var spCurrentSale   = null;
var spCurr          = '<?= $currencySymbol ?>';

async function openSalePreview(saleId) {
    spCurrentSaleId = saleId;
    spCurrentSale   = null;
    document.getElementById('salePreviewLoading').classList.remove('hidden');
    document.getElementById('salePreviewContent').classList.add('hidden');
    document.getElementById('salePreviewActions').classList.add('hidden');
    var vri = document.getElementById('spVoidReasonInput');
    var pri = document.getElementById('spPurgeReasonInput');
    if (vri) vri.value = '';
    if (pri) pri.value = '';
    openModal('salePreviewModal');
    try {
        var r = await fetch('', {method:'POST', body: new URLSearchParams({action:'get_sale_items', sale_id: saleId})});
        var j = await r.json();
        if (!j.ok) { alert('Error: ' + j.msg); closeModal('salePreviewModal'); return; }
        spCurrentSale = j.sale;
        var s = j.sale, items = j.items;

        document.getElementById('spId').textContent       = '#' + s.id;
        document.getElementById('spDate').textContent     = s.sale_time ? s.sale_time.substring(0,16) : '—';
        document.getElementById('spCustomer').textContent = (s.cust_first||s.cust_last) ? ((s.cust_first||'')+' '+(s.cust_last||'')).trim() : 'Walk-in';
        document.getElementById('spCashier').textContent  = (s.cashier_first||s.cashier_last) ? ((s.cashier_first||'')+' '+(s.cashier_last||'')).trim() : '—';
        document.getElementById('spMethod').textContent   = s.payment_method ? s.payment_method.charAt(0).toUpperCase()+s.payment_method.slice(1) : '—';
        document.getElementById('spSubtotal').textContent = spCurr + parseFloat(s.subtotal||0).toFixed(2);
        document.getElementById('spTax').textContent      = spCurr + parseFloat(s.tax_amount||0).toFixed(2);
        document.getElementById('spTotal').textContent    = spCurr + parseFloat(s.total_amount||0).toFixed(2);
        document.getElementById('spPaid').textContent     = spCurr + parseFloat(s.amount_paid||0).toFixed(2);
        document.getElementById('spChange').textContent   = spCurr + parseFloat(s.change_given||0).toFixed(2);

        var stColors = {completed:'text-green-700 bg-green-100', void:'text-red-700 bg-red-100', refunded:'text-yellow-700 bg-yellow-100'};
        var st = s.status || 'completed';
        document.getElementById('spStatus').innerHTML = '<span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold '+(stColors[st]||'text-gray-600 bg-gray-100')+'">'+st.charAt(0).toUpperCase()+st.slice(1)+'</span>';

        var tbody = document.getElementById('spItemsBody');
        tbody.innerHTML = items.length ? items.map(function(it){
            return '<tr class="border-t border-gray-100">'
                + '<td class="px-3 py-2 font-medium">' + (it.product_name||it.item_name||'Item') + '</td>'
                + '<td class="px-3 py-2 text-center">' + it.quantity + '</td>'
                + '<td class="px-3 py-2 text-right">' + spCurr + parseFloat(it.unit_price||0).toFixed(2) + '</td>'
                + '<td class="px-3 py-2 text-right font-semibold">' + spCurr + parseFloat(it.subtotal||0).toFixed(2) + '</td>'
                + '</tr>';
        }).join('') : '<tr><td colspan="4" class="text-center py-4 text-gray-400 text-xs">No line items recorded.</td></tr>';

        var isVoid    = st === 'void';
        var voidBanner = document.getElementById('spVoidBanner');
        if (voidBanner) {
            voidBanner.classList.toggle('hidden', !isVoid);
            if (isVoid) {
                document.getElementById('spVoidTitle').textContent  = 'VOIDED';
                document.getElementById('spVoidReason').textContent = s.void_reason || 'No reason recorded';
                document.getElementById('spVoidBy').textContent     = (s.void_first||s.void_last) ? ((s.void_first||'')+' '+(s.void_last||'')).trim() : 'Unknown';
                document.getElementById('spVoidAt').textContent     = s.voided_at ? s.voided_at.substring(0,16) : '—';
            }
        }
        var voidSec = document.getElementById('spVoidSection');
        if (voidSec) voidSec.classList.toggle('hidden', isVoid);

        document.getElementById('salePreviewLoading').classList.add('hidden');
        document.getElementById('salePreviewContent').classList.remove('hidden');
        document.getElementById('salePreviewActions').classList.remove('hidden');
    } catch(e) { alert('Network error: ' + e.message); closeModal('salePreviewModal'); }
}

function printSaleReceipt() {
    if (!spCurrentSaleId || !spCurrentSale) return;
    var s     = spCurrentSale;
    var tbody = document.getElementById('spItemsBody').innerHTML;
    var storeName = '<?= addslashes(getSetting($pdo,"store_name") ?: "QuickPOS") ?>';
    var storeAddr = '<?= addslashes(getSetting($pdo,"store_address") ?: "") ?>';
    var w = window.open('', '_blank', 'width=440,height=700');
    w.document.write('<!DOCTYPE html><html><head><title>Receipt #'+s.id+'</title>'
    +'<style>'
    +'*{box-sizing:border-box}body{font-family:"Courier New",monospace;font-size:12px;padding:16px;max-width:320px;margin:0 auto}'
    +'h2{text-align:center;margin:4px 0;font-size:15px}p{margin:2px 0;font-size:11px}'
    +'hr{border:none;border-top:1px dashed #666;margin:6px 0}'
    +'table{width:100%;border-collapse:collapse;margin:4px 0}'
    +'th{text-align:left;font-size:10px;text-transform:uppercase;border-bottom:1px solid #999;padding:2px 0}'
    +'td{padding:3px 0;font-size:11px;vertical-align:top}.r{text-align:right}.c{text-align:center}'
    +'.total-row{font-weight:bold;font-size:13px;border-top:1px solid #333;padding-top:4px;margin-top:2px}'
    +'.voided{background:#fee;color:#c00;font-weight:bold;text-align:center;padding:6px;border:2px dashed #c00;margin:6px 0;font-size:13px}'
    +'@media print{.noprint{display:none}body{padding:4px}}'
    +'</style></head><body>'
    +'<h2>'+storeName+'</h2>'
    +'<p class="c" style="font-size:10px">'+storeAddr+'</p>'
    +'<hr>'
    +(s.status==='void'?'<div class="voided">⛔ VOIDED — NOT A VALID RECEIPT</div>':'')
    +'<p><b>Receipt #'+s.id+'</b></p>'
    +'<p>Date: '+(s.sale_time?s.sale_time.substring(0,16):'')+'</p>'
    +'<p>Customer: '+((s.cust_first||s.cust_last)?((s.cust_first||'')+' '+(s.cust_last||'')).trim():'Walk-in')+'</p>'
    +'<p>Cashier: '+(((s.cashier_first||'')+' '+(s.cashier_last||'')).trim()||'—')+'</p>'
    +'<hr>'
    +'<table>'
    +'<thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Total</th></tr></thead>'
    +'<tbody>'+tbody.replace(/<button[^>]*?>.*?<\/button>/gs,'').replace(/class="[^"]*"/g,'')+'</tbody>'
    +'</table>'
    +'<hr>'
    +'<p>Subtotal: <span style="float:right">'+spCurr+parseFloat(s.subtotal||0).toFixed(2)+'</span></p>'
    +'<p>Tax: <span style="float:right">'+spCurr+parseFloat(s.tax_amount||0).toFixed(2)+'</span></p>'
    +'<p class="total-row">TOTAL: <span style="float:right">'+spCurr+parseFloat(s.total_amount||0).toFixed(2)+'</span></p>'
    +'<p>Paid ('+( s.payment_method||'')+' ): <span style="float:right">'+spCurr+parseFloat(s.amount_paid||0).toFixed(2)+'</span></p>'
    +'<p>Change: <span style="float:right">'+spCurr+parseFloat(s.change_given||0).toFixed(2)+'</span></p>'
    +'<hr>'
    +'<p class="c" style="font-size:10px">Thank you for shopping with us!</p>'
    +'<p class="c" style="font-size:9px;color:#999">Printed: '+new Date().toLocaleString()+'</p>'
    +'<div class="noprint" style="margin-top:12px;text-align:center">'
    +'<button onclick="window.print()" style="padding:8px 20px;font-size:13px;cursor:pointer">🖨 Print</button>'
    +'<button onclick="window.close()" style="padding:8px 16px;font-size:13px;margin-left:6px;cursor:pointer">✕ Close</button>'
    +'</div>'
    +'</body></html>');
    w.document.close();
    setTimeout(function(){ w.print(); }, 600);
}

async function voidFromPreview() {
    var reasonEl = document.getElementById('spVoidReasonInput');
    var reason   = reasonEl.value.trim();
    if (!reason) { reasonEl.style.borderColor='#ef4444'; reasonEl.focus(); alert('Please enter a reason for voiding.'); return; }
    if (!confirm('VOID sale #'+spCurrentSaleId+'?\n\nReason: '+reason+'\n\n• Sale kept for audit trail\n• Excluded from all reports\n• Stock quantities restored\n\nContinue?')) return;
    var btn = document.getElementById('spVoidBtn');
    btn.disabled = true; btn.textContent = 'Voiding…';
    try {
        var r = await fetch('', {method:'POST', body: new URLSearchParams({action:'void_sale', sale_id:spCurrentSaleId, void_reason:reason})});
        var j = await r.json();
        if (j.ok) { closeModal('salePreviewModal'); location.reload(); }
        else { alert('Error: ' + j.msg); btn.disabled = false; btn.textContent = 'Void'; }
    } catch(e) { alert('Network error'); btn.disabled = false; btn.textContent = 'Void'; }
}

async function purgeFromPreview() {
    var reasonEl = document.getElementById('spPurgeReasonInput');
    var reason   = reasonEl.value.trim();
    if (!reason) { reasonEl.style.borderColor='#dc2626'; reasonEl.focus(); alert('Please enter a reason for purging.'); return; }
    if (!confirm('⚠️ PERMANENT PURGE — Sale #'+spCurrentSaleId+'\n\nReason: '+reason+'\n\nPermanently deletes:\n• Sale record & all line items\n• Payments, returns, shipments, smart invoices\n• Stock will be restored\n\nCANNOT BE UNDONE. Continue?')) return;
    if (!confirm('FINAL CONFIRMATION: Permanently purge sale #'+spCurrentSaleId+'?')) return;
    var btn = document.getElementById('spPurgeBtn');
    btn.disabled = true; btn.textContent = 'Purging…';
    try {
        var r = await fetch('', {method:'POST', body: new URLSearchParams({action:'purge_sale', sale_id:spCurrentSaleId, purge_reason:reason})});
        var j = await r.json();
        if (j.ok) { alert('✅ ' + j.msg); closeModal('salePreviewModal'); location.reload(); }
        else { alert('Error: ' + j.msg); btn.disabled = false; btn.textContent = 'Purge'; }
    } catch(e) { alert('Network error'); btn.disabled = false; btn.textContent = 'Purge'; }
}

/* ── Quote Status Modal ── */
function openQuoteStatusModal(id, currentStatus) {
    document.getElementById('qsQuoteId').value = id;
    openModal('quoteStatusModal');
}
function setQuoteStatus(status) {
    var id = document.getElementById('qsQuoteId').value;
    fetch('', {method:'POST', body: new URLSearchParams({action:'update_quote_status', quote_id:id, status:status})})
        .then(function(r){ return r.json(); })
        .then(function(j){ if (j.ok) { closeModal('quoteStatusModal'); location.reload(); } else alert('Failed'); });
}

/* ── Shipment ── */
function openShipModal(s) {
    s = s || null;
    document.getElementById('shipId').value       = s ? s.id            : 0;
    document.getElementById('shipSaleId').value   = s ? s.sale_id       : '';
    document.getElementById('shipCarrier').value  = s ? s.carrier       : '';
    document.getElementById('shipTracking').value = s ? s.tracking_number : '';
    document.getElementById('shipDate').value     = s ? s.shipped_date  : '';
    document.getElementById('shipEst').value      = s ? s.estimated_delivery : '';
    document.getElementById('shipStatus').value   = s ? s.status        : 'pending';
    document.getElementById('shipNotes').value    = s ? s.notes         : '';
    openModal('shipModal');
}
document.getElementById('shipForm').addEventListener('submit', async function(e){
    e.preventDefault();
    var r = await fetch('', {method:'POST', body: new FormData(e.target)});
    var j = await r.json();
    if (j.ok) location.reload(); else alert(j.msg);
});

/* ── Discount ── */
function openDiscModal(d) {
    d = d || null;
    document.getElementById('discId').value      = d ? d.id             : 0;
    document.getElementById('discName').value    = d ? d.name           : '';
    document.getElementById('discType').value    = d ? d.discount_type  : 'percentage';
    document.getElementById('discAmount').value  = d ? d.amount         : '';
    document.getElementById('discMin').value     = d ? d.min_order_value : 0;
    document.getElementById('discApplies').value = d ? d.applies_to     : 'all';
    document.getElementById('discStart').value   = d ? d.start_date     : '';
    document.getElementById('discEnd').value     = d ? d.end_date       : '';
    document.getElementById('discActive').value  = d ? d.is_active      : 1;
    openModal('discModal');
}
document.getElementById('discForm').addEventListener('submit', async function(e){
    e.preventDefault();
    var r = await fetch('', {method:'POST', body: new FormData(e.target)});
    var j = await r.json();
    if (j.ok) location.reload(); else alert(j.msg);
});
function delDiscount(id) {
    if (!confirm('Delete discount?')) return;
    fetch('', {method:'POST', body: new URLSearchParams({action:'delete_discount', id:id})})
        .then(function(r){ return r.json(); })
        .then(function(j){ if (j.ok) location.reload(); });
}

/* ── Import ── */
document.getElementById('importSalesForm').addEventListener('submit', async function(e){
    e.preventDefault();
    var r = await fetch('', {method:'POST', body: new FormData(e.target)});
    var j = await r.json();
    document.getElementById('importSalesResult').innerHTML =
        '<div class="p-3 '+(j.ok?'bg-green-50 text-green-700':'bg-red-50 text-red-700')+' border rounded-lg text-sm">'+(j.msg||'Done')+'</div>';
    if (j.ok) setTimeout(function(){ location.reload(); }, 2500);
});

/* ── Close modals on backdrop click ── */
document.querySelectorAll('.modal-overlay').forEach(function(o){
    o.addEventListener('click', function(e){ if (e.target === o) o.classList.remove('open'); });
});
</script>
</body>
</html>