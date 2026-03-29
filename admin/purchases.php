<?php
/**
 * QuickPOS ERP – Purchases (admin/purchases.php)
 * Tabs: List | Add Purchase | Returns | Payments
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'list';
$currencySymbol = $currencySymbol ?? 'R';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_purchase') {
            $refNo = 'PO-' . date('Ymd') . '-' . rand(100,999);
            // Ensure supplier_invoice_no column exists
            try { $pdo->exec("ALTER TABLE purchases ADD COLUMN IF NOT EXISTS supplier_invoice_no VARCHAR(100) DEFAULT NULL"); } catch(Exception $e){}
            $d = ['reference_no'=>$refNo,'supplier_id'=>(int)$_POST['supplier_id'],
                  'purchase_date'=>$_POST['purchase_date'],'subtotal'=>(float)$_POST['subtotal'],
                  'discount_amount'=>(float)($_POST['discount_amount']??0),'tax_amount'=>(float)($_POST['tax_amount']??0),
                  'total_amount'=>(float)$_POST['total_amount'],'payment_status'=>'unpaid',
                  'status'=>'ordered','notes'=>trim($_POST['notes']??''),'created_by'=>$_SESSION['user_id'],
                  'supplier_invoice_no'=>trim($_POST['supplier_invoice_no']??'')];
            $pdo->prepare("INSERT INTO purchases (reference_no,supplier_id,purchase_date,subtotal,discount_amount,tax_amount,total_amount,payment_status,status,notes,created_by,supplier_invoice_no)
                VALUES (:reference_no,:supplier_id,:purchase_date,:subtotal,:discount_amount,:tax_amount,:total_amount,:payment_status,:status,:notes,:created_by,:supplier_invoice_no)")->execute($d);
            $pid = $pdo->lastInsertId();
            // Insert items
            $products = json_decode($_POST['items']??'[]', true);
            foreach ($products as $item) {
                $pdo->prepare("INSERT INTO purchase_items (purchase_id,product_id,quantity,unit_price,total) VALUES (?,?,?,?,?)")
                    ->execute([$pid,$item['product_id'],$item['qty'],$item['unit_price'],$item['total']]);
                // Update stock
                $pdo->prepare("UPDATE products SET quantity=quantity+? WHERE id=?")->execute([$item['qty'],$item['product_id']]);
            }
            // Auto-create AP bill if accounting tables exist
            try {
                $dueDate = trim($_POST['due_date'] ?? date('Y-m-d', strtotime('+30 days')));
                $billNo  = 'BILL-'.$refNo;
                $pdo->prepare("INSERT IGNORE INTO ap_bills (bill_no,supplier_id,purchase_id,bill_date,due_date,subtotal,tax_amount,total_amount,status,created_by)
                    VALUES (?,?,?,?,?,?,?,?,'approved',?)")
                    ->execute([$billNo,(int)$_POST['supplier_id'],$pid,$_POST['purchase_date'],$dueDate,
                               (float)$_POST['subtotal'],(float)($_POST['tax_amount']??0),(float)$_POST['total_amount'],$_SESSION['user_id']]);
            } catch(Exception $ap) {}
            log_activity($pdo, 'purchase_created', 'Purchases', 'PO '.$refNo.' created — total: '.(float)$_POST['total_amount']);
            echo json_encode(['ok'=>true,'ref'=>$refNo,'id'=>$pid]);
        } elseif ($action === 'update_status') {
            $pdo->prepare("UPDATE purchases SET status=:status,payment_status=:pay WHERE id=:id")
                ->execute(['status'=>$_POST['status'],'pay'=>$_POST['payment_status'],'id'=>(int)$_POST['id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'add_return') {
            $d=['purchase_id'=>(int)$_POST['purchase_id'],'return_date'=>$_POST['return_date'],
                'reason'=>trim($_POST['reason']??''),'total_amount'=>(float)$_POST['total_amount'],
                'status'=>'pending','created_by'=>$_SESSION['user_id']];
            $pdo->prepare("INSERT INTO purchase_returns (purchase_id,return_date,reason,total_amount,status,created_by) VALUES (:purchase_id,:return_date,:reason,:total_amount,:status,:created_by)")->execute($d);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'add_payment') {
            $d=['purchase_id'=>(int)$_POST['purchase_id'],'payment_date'=>$_POST['payment_date'],
                'amount'=>(float)$_POST['amount'],'payment_method'=>$_POST['payment_method'],
                'reference'=>trim($_POST['reference']??''),'created_by'=>$_SESSION['user_id']];
            $pdo->prepare("INSERT INTO purchase_payments (purchase_id,payment_date,amount,payment_method,reference,created_by) VALUES (:purchase_id,:payment_date,:amount,:payment_method,:reference,:created_by)")->execute($d);
            // Update paid amount
            $paid=$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM purchase_payments WHERE purchase_id=?");
            $paid->execute([$d['purchase_id']]); $totalPaid=$paid->fetchColumn();
            $total=$pdo->prepare("SELECT total_amount FROM purchases WHERE id=?");
            $total->execute([$d['purchase_id']]); $totalAmt=$total->fetchColumn();
            $status = $totalPaid >= $totalAmt ? 'paid' : ($totalPaid > 0 ? 'partial' : 'unpaid');
            $pdo->prepare("UPDATE purchases SET amount_paid=?,payment_status=? WHERE id=?")->execute([$totalPaid,$status,$d['purchase_id']]);
            echo json_encode(['ok'=>true,'payment_status'=>$status]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$purchases = $pdo->query("SELECT p.*,s.supplier_name FROM purchases p LEFT JOIN suppliers s ON p.supplier_id=s.id ORDER BY p.created_at DESC")->fetchAll();
$returns   = $pdo->query("SELECT pr.*,p.reference_no,s.supplier_name FROM purchase_returns pr JOIN purchases p ON pr.purchase_id=p.id LEFT JOIN suppliers s ON p.supplier_id=s.id ORDER BY pr.created_at DESC")->fetchAll();
$payments  = $pdo->query("SELECT pp.*,p.reference_no,s.supplier_name FROM purchase_payments pp JOIN purchases p ON pp.purchase_id=p.id LEFT JOIN suppliers s ON p.supplier_id=s.id ORDER BY pp.created_at DESC")->fetchAll();
$suppliers = $pdo->query("SELECT id,supplier_name FROM suppliers WHERE is_active=1 ORDER BY supplier_name")->fetchAll();
$products  = $pdo->query("SELECT id,item_name,sku,cost_price FROM products WHERE is_active=1 ORDER BY item_name")->fetchAll();

$totalPurchases = array_sum(array_column($purchases,'total_amount'));
$totalPaid      = array_sum(array_column($purchases,'amount_paid'));
$totalOwing     = $totalPurchases - $totalPaid;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Purchases | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.5rem 1.2rem;border-radius:.5rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:all .15s}
.tab-btn.active{background:#d97706;color:#fff}
.tab-btn:not(.active){background:#fef3c7;color:#92400e}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;background:var(--input-bg,var(--card))!important;color:var(--text)!important;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:background .2s,border-color .2s}
.inp:focus{border-color:var(--accent)!important;box-shadow:0 0 0 2px rgba(108,143,255,.15)!important}
table.dataTable td,table.dataTable th{font-size:.8rem}
.status-paid{background:#dcfce7;color:#166534}
.status-partial{background:#fef9c3;color:#854d0e}
.status-unpaid{background:#fee2e2;color:#991b1b}
.status-ordered{background:#dbeafe;color:#1e40af}
.status-received{background:#dcfce7;color:#166534}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>
<main class="max-w-7xl mx-auto px-4 py-6">

<!-- KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <?php $kpis=[
        ['l'=>'Total Purchases','v'=>$currencySymbol.number_format($totalPurchases,2),'c'=>'bg-orange-50 text-orange-700','i'=>'🛒'],
        ['l'=>'Amount Paid',    'v'=>$currencySymbol.number_format($totalPaid,2),     'c'=>'bg-green-50 text-green-700', 'i'=>'✅'],
        ['l'=>'Amount Owing',  'v'=>$currencySymbol.number_format($totalOwing,2),    'c'=>'bg-red-50 text-red-700',    'i'=>'⏳'],
    ]; foreach($kpis as $k): ?>
    <div class="<?= $k['c'] ?> rounded-xl p-4 flex items-center gap-3">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-xl font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="flex flex-wrap gap-2 mb-6">
    <?php foreach(['list'=>'📋 List Purchases','add'=>'➕ Add Purchase','returns'=>'↩ Purchase Returns','payments'=>'💳 Payments'] as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══ LIST ═══ -->
<div id="tab-list" class="tab-panel <?= $tab!=='list'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">All Purchases (<?= count($purchases) ?>)</h2>
        <button onclick="switchTab('add')" class="bg-amber-500 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-amber-600">+ New Purchase</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblPurchases" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Ref #</th><th>Supplier</th><th>Date</th><th>Total</th><th>Paid</th><th>Status</th><th>Payment</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($purchases as $p): ?>
        <tr>
            <td class="font-mono text-xs"><?= htmlspecialchars($p['reference_no']) ?></td>
            <td><?= htmlspecialchars($p['supplier_name']??'Walk-in') ?></td>
            <td><?= date('d M Y',strtotime($p['purchase_date'])) ?></td>
            <td class="font-semibold"><?= $currencySymbol.number_format((float)$p['total_amount'],2) ?></td>
            <td><?= $currencySymbol.number_format((float)$p['amount_paid'],2) ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs status-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs status-<?= $p['payment_status'] ?>"><?= ucfirst($p['payment_status']) ?></span></td>
            <td class="whitespace-nowrap">
                <button onclick='openPaymentModal(<?= $p['id'] ?>, "<?= htmlspecialchars($p['reference_no']) ?>")' class="text-green-600 hover:underline text-xs mr-1">Pay</button>
                <button onclick='openReturnModal(<?= $p['id'] ?>, "<?= htmlspecialchars($p['reference_no']) ?>")' class="text-orange-500 hover:underline text-xs">Return</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ ADD PURCHASE ═══ -->
<div id="tab-add" class="tab-panel <?= $tab!=='add'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">New Purchase Order</h2>
    <form id="purchaseForm" class="space-y-5">
        <input type="hidden" name="action" value="add_purchase">
        <input type="hidden" name="items" id="itemsJson" value="[]">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div><label class="label">Supplier</label>
                <select name="supplier_id" id="poSupplier" class="inp">
                    <option value="">-- Select Supplier --</option>
                    <?php foreach ($suppliers as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['supplier_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="label">Purchase Date</label><input name="purchase_date" type="date" class="inp" value="<?= date('Y-m-d') ?>" required></div>
            <div><label class="label">Supplier Invoice No.</label><input name="supplier_invoice_no" id="poInvoiceNo" class="inp" placeholder="e.g. INV-2026-001"></div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="label">Notes</label><input name="notes" class="inp" placeholder="Optional notes"></div>
            <div><label class="label">Due Date (for AP bill)</label><input name="due_date" type="date" class="inp" value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
        </div>

        <!-- Product Line Items -->
        <div>
            <div class="flex justify-between items-center mb-2">
                <h3 class="font-semibold text-gray-700 text-sm">Line Items</h3>
                <button type="button" onclick="addPORow()" class="bg-indigo-100 text-indigo-700 text-xs px-3 py-1 rounded-lg font-semibold hover:bg-indigo-200">+ Add Row</button>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full text-sm border-collapse">
                <thead><tr class="bg-gray-50 text-xs text-gray-600">
                    <th class="p-2 text-left">Product</th><th class="p-2 text-right">Qty</th><th class="p-2 text-right">Unit Price</th><th class="p-2 text-right">Total</th><th class="p-2"></th>
                </tr></thead>
                <tbody id="poRows"></tbody>
            </table>
            </div>
        </div>

        <!-- Totals -->
        <div class="flex justify-end">
            <div class="w-64 space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-gray-600">Subtotal</span><span id="poSubtotal" class="font-semibold">0.00</span></div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">Discount</span>
                    <input name="discount_amount" id="poDiscount" type="number" step="0.01" value="0" class="inp w-24 text-right" oninput="calcTotals()">
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-gray-600">Tax</span>
                    <input name="tax_amount" id="poTax" type="number" step="0.01" value="0" class="inp w-24 text-right" oninput="calcTotals()">
                </div>
                <div class="flex justify-between border-t pt-2 font-bold text-base">
                    <span>Total</span><span id="poTotal" class="text-amber-700">0.00</span>
                </div>
            </div>
        </div>
        <input type="hidden" name="subtotal" id="poSubInput" value="0">
        <input type="hidden" name="total_amount" id="poTotalInput" value="0">

        <button type="submit" class="w-full sm:w-auto bg-amber-500 text-white px-8 py-2.5 rounded-xl text-sm font-bold hover:bg-amber-600 transition">Save Purchase Order</button>
    </form>
</div>
</div>

<!-- ═══ RETURNS ═══ -->
<div id="tab-returns" class="tab-panel <?= $tab!=='returns'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">Purchase Returns</h2>
    <div class="overflow-x-auto">
    <table id="tblReturns" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>PO Ref</th><th>Supplier</th><th>Return Date</th><th>Amount</th><th>Reason</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php foreach ($returns as $r): ?>
        <tr>
            <td><?= $r['id'] ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($r['reference_no']) ?></td>
            <td><?= htmlspecialchars($r['supplier_name']??'—') ?></td>
            <td><?= date('d M Y',strtotime($r['return_date'])) ?></td>
            <td><?= $currencySymbol.number_format((float)$r['total_amount'],2) ?></td>
            <td class="max-w-xs truncate"><?= htmlspecialchars($r['reason']??'—') ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $r['status']==='approved'?'bg-green-100 text-green-700':'bg-yellow-100 text-yellow-700' ?>"><?= ucfirst($r['status']) ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ PAYMENTS ═══ -->
<div id="tab-payments" class="tab-panel <?= $tab!=='payments'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">Purchase Payments</h2>
    <div class="overflow-x-auto">
    <table id="tblPayments" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>PO Ref</th><th>Supplier</th><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th></tr>
        </thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
        <tr>
            <td><?= $p['id'] ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($p['reference_no']) ?></td>
            <td><?= htmlspecialchars($p['supplier_name']??'—') ?></td>
            <td><?= date('d M Y',strtotime($p['payment_date'])) ?></td>
            <td class="font-semibold text-green-700"><?= $currencySymbol.number_format((float)$p['amount'],2) ?></td>
            <td><?= ucfirst(str_replace('_',' ',$p['payment_method'])) ?></td>
            <td><?= htmlspecialchars($p['reference']??'—') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>
</main>

<!-- Payment Modal -->
<div id="paymentModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Record Payment</h3>
    <form id="paymentForm" class="space-y-3">
        <input type="hidden" name="action" value="add_payment">
        <input type="hidden" name="purchase_id" id="pmtPurchaseId">
        <p class="text-sm text-gray-500">PO: <span id="pmtRef" class="font-mono font-semibold text-gray-700"></span></p>
        <div><label class="label">Payment Date</label><input name="payment_date" type="date" class="inp" value="<?= date('Y-m-d') ?>"></div>
        <div><label class="label">Amount</label><input name="amount" type="number" step="0.01" class="inp" required></div>
        <div><label class="label">Method</label>
            <select name="payment_method" class="inp">
                <option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option>
                <option value="cheque">Cheque</option><option value="card">Card</option>
            </select>
        </div>
        <div><label class="label">Reference</label><input name="reference" class="inp"></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-green-600 text-white py-2 rounded-lg text-sm font-semibold">Record</button>
            <button type="button" onclick="closeModal('paymentModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Return Modal -->
<div id="returnModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Record Return</h3>
    <form id="returnForm" class="space-y-3">
        <input type="hidden" name="action" value="add_return">
        <input type="hidden" name="purchase_id" id="retPurchaseId">
        <p class="text-sm text-gray-500">PO: <span id="retRef" class="font-mono font-semibold text-gray-700"></span></p>
        <div><label class="label">Return Date</label><input name="return_date" type="date" class="inp" value="<?= date('Y-m-d') ?>"></div>
        <div><label class="label">Amount</label><input name="total_amount" type="number" step="0.01" class="inp" required></div>
        <div><label class="label">Reason</label><textarea name="reason" class="inp h-20"></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-orange-500 text-white py-2 rounded-lg text-sm font-semibold">Submit</button>
            <button type="button" onclick="closeModal('returnModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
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
const dtOpts={pageLength:15,dom:'Bfrtip',buttons:['csv','excel','print']};
$('#tblPurchases').DataTable({...dtOpts,order:[[2,'desc']]});
$('#tblReturns').DataTable(dtOpts);
$('#tblPayments').DataTable({...dtOpts,order:[[3,'desc']]});

const products=<?= json_encode($products) ?>;
let poRows=[];

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

// PO Line Items
function addPORow(){
    const idx=poRows.length; poRows.push({product_id:0,qty:1,unit_price:0,total:0});
    const opts=products.map(p=>`<option value="${p.id}" data-price="${p.cost_price}">${p.item_name} (${p.sku||''})</option>`).join('');
    const tr=document.createElement('tr');
    tr.className='border-b border-gray-100';
    tr.id=`row-${idx}`;
    tr.innerHTML=`
        <td class="p-1"><select class="inp text-xs" onchange="rowProduct(${idx},this)">${opts}</select></td>
        <td class="p-1"><input type="number" min="1" value="1" class="inp text-xs text-right w-16" oninput="rowQty(${idx},this)"></td>
        <td class="p-1"><input type="number" step="0.01" value="0" class="inp text-xs text-right w-24" id="up-${idx}" oninput="rowPrice(${idx},this)"></td>
        <td class="p-1 text-right font-semibold text-xs text-amber-700" id="rt-${idx}">0.00</td>
        <td class="p-1"><button type="button" onclick="removeRow(${idx})" class="text-red-400 text-xs hover:text-red-600">✕</button></td>`;
    document.getElementById('poRows').appendChild(tr);
    // auto-set price
    const sel=tr.querySelector('select');
    rowProduct(idx,sel);
}
function rowProduct(idx,sel){
    const opt=sel.options[sel.selectedIndex];
    poRows[idx].product_id=parseInt(sel.value);
    poRows[idx].unit_price=parseFloat(opt.dataset.price||0);
    document.getElementById(`up-${idx}`).value=poRows[idx].unit_price.toFixed(2);
    recalcRow(idx);
}
function rowQty(idx,inp){poRows[idx].qty=parseFloat(inp.value)||0;recalcRow(idx);}
function rowPrice(idx,inp){poRows[idx].unit_price=parseFloat(inp.value)||0;recalcRow(idx);}
function recalcRow(idx){
    poRows[idx].total=poRows[idx].qty*poRows[idx].unit_price;
    const el=document.getElementById(`rt-${idx}`);
    if(el) el.textContent=poRows[idx].total.toFixed(2);
    calcTotals();
}
function removeRow(idx){
    const el=document.getElementById(`row-${idx}`);
    if(el){el.remove();poRows[idx]={product_id:0,qty:0,unit_price:0,total:0};}
    calcTotals();
}
function calcTotals(){
    const sub=poRows.reduce((s,r)=>s+(r.total||0),0);
    const disc=parseFloat(document.getElementById('poDiscount').value)||0;
    const tax=parseFloat(document.getElementById('poTax').value)||0;
    const tot=sub-disc+tax;
    document.getElementById('poSubtotal').textContent=sub.toFixed(2);
    document.getElementById('poTotal').textContent=tot.toFixed(2);
    document.getElementById('poSubInput').value=sub.toFixed(2);
    document.getElementById('poTotalInput').value=tot.toFixed(2);
}

document.getElementById('purchaseForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const items=poRows.filter(r=>r.product_id>0&&r.qty>0);
    if(!items.length){alert('Add at least one product.');return;}
    document.getElementById('itemsJson').value=JSON.stringify(items);
    const fd=new FormData(e.target);
    const r=await fetch('',{method:'POST',body:fd});
    const j=await r.json();
    if(j.ok){alert(`Purchase Order ${j.ref} saved!`);location.reload();}
    else alert(j.msg||'Error');
});

function openPaymentModal(id,ref){
    document.getElementById('pmtPurchaseId').value=id;
    document.getElementById('pmtRef').textContent=ref;
    openModal('paymentModal');
}
document.getElementById('paymentForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});

function openReturnModal(id,ref){
    document.getElementById('retPurchaseId').value=id;
    document.getElementById('retRef').textContent=ref;
    openModal('returnModal');
}
document.getElementById('returnForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>
