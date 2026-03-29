<?php
/**
 * QuickPOS ERP – Expenses (admin/expenses.php)
 * Tabs: List | Add Expense | Categories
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
        if ($action === 'save_expense') {
            $id = (int)($_POST['id'] ?? 0);
            $d = ['expense_category_id'=>(int)$_POST['expense_category_id'],
                  'expense_date'=>$_POST['expense_date'],'amount'=>(float)$_POST['amount'],
                  'description'=>trim($_POST['description']??''),'payment_method'=>$_POST['payment_method']??'cash',
                  'reference'=>trim($_POST['reference']??''),'created_by'=>$_SESSION['user_id']];
            if ($id) {
                $pdo->prepare("UPDATE expenses SET expense_category_id=:expense_category_id,expense_date=:expense_date,amount=:amount,description=:description,payment_method=:payment_method,reference=:reference WHERE id=:id")
                    ->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO expenses (expense_category_id,expense_date,amount,description,payment_method,reference,created_by) VALUES (:expense_category_id,:expense_date,:amount,:description,:payment_method,:reference,:created_by)")->execute($d);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_expense') {
            $pdo->prepare("DELETE FROM expenses WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_category') {
            $id=(int)($_POST['id']??0);
            $d=['name'=>trim($_POST['name']??''),'description'=>trim($_POST['description']??'')];
            if($id){
                $pdo->prepare("UPDATE expense_categories SET name=:name,description=:description WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO expense_categories (name,description) VALUES (:name,:description)")->execute($d);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_category') {
            $pdo->prepare("DELETE FROM expense_categories WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$expenses    = $pdo->query("SELECT e.*,ec.name as category_name FROM expenses e LEFT JOIN expense_categories ec ON e.expense_category_id=ec.id ORDER BY e.expense_date DESC")->fetchAll();
$categories  = $pdo->query("SELECT * FROM expense_categories ORDER BY name")->fetchAll();

$totalMonth  = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date)=MONTH(CURDATE())")->fetchColumn();
$totalYear   = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE YEAR(expense_date)=YEAR(CURDATE())")->fetchColumn();
$totalAll    = array_sum(array_column($expenses,'amount'));

// Group by category for chart
$byCategory = [];
foreach ($expenses as $e) { $byCategory[$e['category_name']??'Other'] = ($byCategory[$e['category_name']??'Other']??0) + $e['amount']; }
arsort($byCategory);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Expenses | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.5rem 1.2rem;border-radius:.5rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:all .15s}
.tab-btn.active{background:#e11d48;color:#fff}
.tab-btn:not(.active){background:#ffe4e6;color:#9f1239}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;background:var(--input-bg,var(--card))!important;color:var(--text)!important;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:background .2s,border-color .2s}
.inp:focus{border-color:var(--accent)!important;box-shadow:0 0 0 2px rgba(108,143,255,.15)!important}
table.dataTable td,table.dataTable th{font-size:.8rem}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>
<main class="max-w-7xl mx-auto px-4 py-6">

<!-- KPI -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <?php $kpis=[
        ['l'=>'This Month','v'=>$currencySymbol.number_format((float)$totalMonth,2),'c'=>'bg-rose-50 text-rose-700','i'=>'📅'],
        ['l'=>'This Year', 'v'=>$currencySymbol.number_format((float)$totalYear,2), 'c'=>'bg-pink-50 text-pink-700', 'i'=>'📆'],
        ['l'=>'All Time',  'v'=>$currencySymbol.number_format($totalAll,2),          'c'=>'bg-red-50 text-red-700',  'i'=>'💸'],
    ]; foreach($kpis as $k): ?>
    <div class="<?= $k['c'] ?> rounded-xl p-4 flex items-center gap-3">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-xl font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="flex flex-wrap gap-2 mb-6">
    <?php foreach(['list'=>'📋 List Expenses','add'=>'➕ Add Expense','categories'=>'🏷 Categories'] as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══ LIST ═══ -->
<div id="tab-list" class="tab-panel <?= $tab!=='list'?'hidden':'' ?>">
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Main table -->
    <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex justify-between items-center mb-4">
            <h2 class="font-semibold text-gray-700">All Expenses (<?= count($expenses) ?>)</h2>
            <button onclick="openExpModal()" class="bg-rose-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-rose-700">+ Add Expense</button>
        </div>
        <div class="overflow-x-auto">
        <table id="tblExpenses" class="w-full display compact">
            <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
                <tr><th>Date</th><th>Category</th><th>Description</th><th>Amount</th><th>Method</th><th>Ref</th><th>Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($expenses as $e): ?>
            <tr>
                <td><?= date('d M Y',strtotime($e['expense_date'])) ?></td>
                <td><span class="px-2 py-0.5 rounded-full text-xs bg-rose-100 text-rose-700"><?= htmlspecialchars($e['category_name']??'Other') ?></span></td>
                <td class="max-w-xs truncate"><?= htmlspecialchars($e['description']??'—') ?></td>
                <td class="font-semibold text-rose-700"><?= $currencySymbol.number_format((float)$e['amount'],2) ?></td>
                <td><?= ucfirst(str_replace('_',' ',$e['payment_method'])) ?></td>
                <td><?= htmlspecialchars($e['reference']??'—') ?></td>
                <td>
                    <button onclick='openExpModal(<?= json_encode($e) ?>)' class="text-indigo-600 hover:underline text-xs mr-1">Edit</button>
                    <button onclick="delExp(<?= $e['id'] ?>)" class="text-red-500 hover:underline text-xs">Del</button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <!-- Breakdown by category -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="font-semibold text-gray-700 mb-4">By Category</h2>
        <div class="space-y-3">
        <?php $maxCat=max(array_values($byCategory)+[1]); foreach($byCategory as $name=>$amt): ?>
        <div>
            <div class="flex justify-between text-sm mb-1">
                <span class="text-gray-600 font-medium truncate"><?= htmlspecialchars($name) ?></span>
                <span class="font-semibold text-rose-700 ml-2"><?= $currencySymbol.number_format($amt,2) ?></span>
            </div>
            <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full bg-rose-400 rounded-full" style="width:<?= min(100,($amt/$maxCat)*100) ?>%"></div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
    </div>
</div>
</div>

<!-- ═══ ADD EXPENSE ═══ -->
<div id="tab-add" class="tab-panel <?= $tab!=='add'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 max-w-lg">
    <h2 class="font-semibold text-gray-700 mb-4">Add New Expense</h2>
    <form id="quickExpForm" class="space-y-4">
        <input type="hidden" name="action" value="save_expense">
        <input type="hidden" name="id" value="0">
        <div><label class="label">Category</label>
            <select name="expense_category_id" class="inp" required>
                <option value="">-- Select Category --</option>
                <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Date</label><input name="expense_date" type="date" class="inp" value="<?= date('Y-m-d') ?>" required></div>
            <div><label class="label">Amount</label><input name="amount" type="number" step="0.01" class="inp" required></div>
        </div>
        <div><label class="label">Description</label><textarea name="description" class="inp h-20"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Payment Method</label>
                <select name="payment_method" class="inp">
                    <option value="cash">Cash</option>
                    <option value="card">Card</option>
                    <option value="bank_transfer">Bank Transfer</option>
                </select>
            </div>
            <div><label class="label">Reference</label><input name="reference" class="inp" placeholder="Invoice / receipt #"></div>
        </div>
        <button type="submit" class="w-full bg-rose-600 text-white py-2.5 rounded-xl text-sm font-bold hover:bg-rose-700">Save Expense</button>
    </form>
</div>
</div>

<!-- ═══ CATEGORIES ═══ -->
<div id="tab-categories" class="tab-panel <?= $tab!=='categories'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Expense Categories</h2>
        <button onclick="openCatModal()" class="bg-rose-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-rose-700">+ Add Category</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($categories as $c):
        $total=$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_category_id={$c['id']}")->fetchColumn();
        $count=$pdo->query("SELECT COUNT(*) FROM expenses WHERE expense_category_id={$c['id']}")->fetchColumn();
    ?>
    <div class="border border-gray-200 rounded-xl p-4">
        <div class="flex justify-between items-start mb-2">
            <div>
                <p class="font-semibold text-gray-800"><?= htmlspecialchars($c['name']) ?></p>
                <p class="text-xs text-gray-400"><?= htmlspecialchars($c['description']??'') ?></p>
            </div>
            <div class="flex gap-1">
                <button onclick='openCatModal(<?= json_encode($c) ?>)' class="text-indigo-600 text-xs hover:underline">Edit</button>
                <button onclick="delCat(<?= $c['id'] ?>)" class="text-red-500 text-xs hover:underline ml-1">Del</button>
            </div>
        </div>
        <div class="bg-rose-50 rounded-lg p-2 text-center">
            <p class="text-rose-700 font-bold text-sm"><?= $currencySymbol.number_format((float)$total,2) ?></p>
            <p class="text-xs text-gray-500"><?= $count ?> expense<?= $count!=1?'s':'' ?></p>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>
</main>

<!-- Expense Modal -->
<div id="expModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800" id="expModalTitle">Expense</h3>
    <form id="expForm" class="space-y-3">
        <input type="hidden" name="action" value="save_expense">
        <input type="hidden" name="id" id="expId" value="0">
        <div><label class="label">Category</label>
            <select name="expense_category_id" id="expCat" class="inp" required>
                <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Date</label><input name="expense_date" id="expDate" type="date" class="inp" required></div>
            <div><label class="label">Amount</label><input name="amount" id="expAmount" type="number" step="0.01" class="inp" required></div>
        </div>
        <div><label class="label">Description</label><textarea name="description" id="expDesc" class="inp h-16"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Method</label>
                <select name="payment_method" id="expMethod" class="inp">
                    <option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank Transfer</option>
                </select>
            </div>
            <div><label class="label">Reference</label><input name="reference" id="expRef" class="inp"></div>
        </div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-rose-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('expModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Category Modal -->
<div id="catModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Expense Category</h3>
    <form id="catForm" class="space-y-3">
        <input type="hidden" name="action" value="save_category">
        <input type="hidden" name="id" id="catId" value="0">
        <div><label class="label">Name</label><input name="name" id="catName" class="inp" required></div>
        <div><label class="label">Description</label><textarea name="description" id="catDesc" class="inp h-16"></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-rose-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('catModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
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
$('#tblExpenses').DataTable({pageLength:20,dom:'Bfrtip',buttons:['csv','excel','print'],order:[[0,'desc']]});

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

function openExpModal(e=null){
    document.getElementById('expId').value=e?e.id:0;
    document.getElementById('expCat').value=e?e.expense_category_id:'';
    document.getElementById('expDate').value=e?e.expense_date:'<?= date('Y-m-d') ?>';
    document.getElementById('expAmount').value=e?e.amount:'';
    document.getElementById('expDesc').value=e?e.description:'';
    document.getElementById('expMethod').value=e?e.payment_method:'cash';
    document.getElementById('expRef').value=e?e.reference:'';
    document.getElementById('expModalTitle').textContent=e?'Edit Expense':'Add Expense';
    openModal('expModal');
}
document.getElementById('expForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});
document.getElementById('quickExpForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok){alert('Expense saved!');location.reload();} else alert(j.msg);
});
function delExp(id){if(!confirm('Delete expense?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_expense',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

function openCatModal(c=null){
    document.getElementById('catId').value=c?c.id:0;
    document.getElementById('catName').value=c?c.name:'';
    document.getElementById('catDesc').value=c?c.description:'';
    openModal('catModal');
}
document.getElementById('catForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});
function delCat(id){if(!confirm('Delete category?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_category',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload();else alert(j.msg||'Category has expenses')});
}

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>
