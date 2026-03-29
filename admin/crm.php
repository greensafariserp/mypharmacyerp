<?php
/**
 * QuickPOS ERP – CRM & Partners (admin/crm.php)
 * Tabs: Suppliers | Customers | Customer Groups | Import
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'suppliers';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_supplier') {
            $id = (int)($_POST['id'] ?? 0);
            $d = ['supplier_name'=>trim($_POST['supplier_name']??''),'company'=>trim($_POST['company']??''),
                  'email'=>trim($_POST['email']??''),'phone'=>trim($_POST['phone']??''),
                  'address'=>trim($_POST['address']??''),'city'=>trim($_POST['city']??''),
                  'country'=>trim($_POST['country']??''),'tax_number'=>trim($_POST['tax_number']??''),
                  'credit_limit'=>(float)($_POST['credit_limit']??0),'is_active'=>(int)($_POST['is_active']??1),
                  'notes'=>trim($_POST['notes']??'')];
            if ($id) {
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE suppliers SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $c=implode(',',array_map(fn($k)=>"`$k`",array_keys($d)));
                $v=implode(',',array_map(fn($k)=>":$k",array_keys($d)));
                $pdo->prepare("INSERT INTO suppliers ($c) VALUES ($v)")->execute($d);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_customer') {
            $id = (int)($_POST['id'] ?? 0);
            $d = ['customer_name'=>trim($_POST['customer_name']??''),'company'=>trim($_POST['company']??''),
                  'email'=>trim($_POST['email']??''),'phone'=>trim($_POST['phone']??''),
                  'address'=>trim($_POST['address']??''),'city'=>trim($_POST['city']??''),
                  'country'=>trim($_POST['country']??''),'customer_group_id'=>(int)($_POST['customer_group_id']??1),
                  'credit_limit'=>(float)($_POST['credit_limit']??0),'is_active'=>(int)($_POST['is_active']??1),
                  'notes'=>trim($_POST['notes']??'')];
            if ($id) {
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE customers SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $c=implode(',',array_map(fn($k)=>"`$k`",array_keys($d)));
                $v=implode(',',array_map(fn($k)=>":$k",array_keys($d)));
                $pdo->prepare("INSERT INTO customers ($c) VALUES ($v)")->execute($d);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_supplier') {
            $pdo->prepare("UPDATE suppliers SET is_active=0 WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_customer') {
            $pdo->prepare("UPDATE customers SET is_active=0 WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'import_contacts') {
            // CSV import handler
            $type = $_POST['contact_type'] ?? 'customer';
            $count = 0;
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
                $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = fgetcsv($fh);
                while (($row = fgetcsv($fh)) !== false) {
                    $mapped = array_combine(array_map('strtolower',$header), $row);
                    if ($type === 'supplier') {
                        $pdo->prepare("INSERT IGNORE INTO suppliers (supplier_name,email,phone,company,city,country) VALUES (?,?,?,?,?,?)")
                            ->execute([$mapped['name']??$mapped['supplier_name']??'', $mapped['email']??'', $mapped['phone']??'', $mapped['company']??'', $mapped['city']??'', $mapped['country']??'']);
                    } else {
                        $pdo->prepare("INSERT IGNORE INTO customers (customer_name,email,phone,company,city,country) VALUES (?,?,?,?,?,?)")
                            ->execute([$mapped['name']??$mapped['customer_name']??'', $mapped['email']??'', $mapped['phone']??'', $mapped['company']??'', $mapped['city']??'', $mapped['country']??'']);
                    }
                    $count++;
                }
                fclose($fh);
            }
            echo json_encode(['ok'=>true,'msg'=>"Imported $count contacts."]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

$suppliers = $pdo->query("SELECT * FROM suppliers WHERE is_active=1 ORDER BY supplier_name")->fetchAll();
$customers = $pdo->query("SELECT c.*,cg.name as group_name FROM customers c LEFT JOIN customer_groups cg ON c.customer_group_id=cg.id WHERE c.is_active=1 ORDER BY c.customer_name")->fetchAll();
$cgroups   = $pdo->query("SELECT * FROM customer_groups ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM & Partners | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.5rem 1.2rem;border-radius:.5rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:all .15s}
.tab-btn.active{background:#2563eb;color:#fff}
.tab-btn:not(.active){background:#dbeafe;color:#1d4ed8}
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
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-bold text-gray-800">🤝 CRM & Partners</h1>
</div>

<div class="flex flex-wrap gap-2 mb-6">
    <?php foreach(['suppliers'=>'Suppliers','customers'=>'Customers','groups'=>'Customer Groups','import'=>'Import Contacts'] as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══ SUPPLIERS ═══ -->
<div id="tab-suppliers" class="tab-panel <?= $tab!=='suppliers'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Suppliers (<?= count($suppliers) ?>)</h2>
        <button onclick="openSupModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-blue-700">+ Add Supplier</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblSuppliers" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Name</th><th>Company</th><th>Email</th><th>Phone</th><th>City</th><th>Balance</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($suppliers as $s): ?>
        <tr>
            <td><?= $s['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($s['supplier_name']) ?></td>
            <td><?= htmlspecialchars($s['company']??'—') ?></td>
            <td><?= htmlspecialchars($s['email']??'—') ?></td>
            <td><?= htmlspecialchars($s['phone']??'—') ?></td>
            <td><?= htmlspecialchars($s['city']??'—') ?></td>
            <td class="text-right"><?= number_format((float)$s['current_balance'],2) ?></td>
            <td>
                <button onclick='openSupModal(<?= json_encode($s) ?>)' class="text-blue-600 hover:underline text-xs mr-2">Edit</button>
                <button onclick="delSupplier(<?= $s['id'] ?>)" class="text-red-500 hover:underline text-xs">Archive</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ CUSTOMERS ═══ -->
<div id="tab-customers" class="tab-panel <?= $tab!=='customers'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Customers (<?= count($customers) ?>)</h2>
        <button onclick="openCustModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-blue-700">+ Add Customer</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblCustomers" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Name</th><th>Company</th><th>Email</th><th>Phone</th><th>Group</th><th>City</th><th>Balance</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($customers as $c): ?>
        <tr>
            <td><?= $c['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($c['customer_name']) ?></td>
            <td><?= htmlspecialchars($c['company']??'—') ?></td>
            <td><?= htmlspecialchars($c['email']??'—') ?></td>
            <td><?= htmlspecialchars($c['phone']??'—') ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs bg-blue-100 text-blue-700"><?= htmlspecialchars($c['group_name']??'General') ?></span></td>
            <td><?= htmlspecialchars($c['city']??'—') ?></td>
            <td class="text-right"><?= number_format((float)$c['current_balance'],2) ?></td>
            <td>
                <button onclick='openCustModal(<?= json_encode($c) ?>)' class="text-blue-600 hover:underline text-xs mr-2">Edit</button>
                <button onclick="delCustomer(<?= $c['id'] ?>)" class="text-red-500 hover:underline text-xs">Archive</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ GROUPS ═══ -->
<div id="tab-groups" class="tab-panel <?= $tab!=='groups'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">Customer Groups</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($cgroups as $g): ?>
        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 border border-blue-100 rounded-xl p-4">
            <div class="flex justify-between items-start">
                <div>
                    <p class="font-bold text-gray-800 text-lg"><?= htmlspecialchars($g['name']) ?></p>
                    <p class="text-blue-600 font-semibold text-sm"><?= $g['discount_percent'] ?>% discount</p>
                    <p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($g['description']??'') ?></p>
                </div>
                <span class="bg-blue-100 text-blue-700 rounded-full text-xs px-2 py-0.5">
                    <?= $pdo->query("SELECT COUNT(*) FROM customers WHERE customer_group_id={$g['id']}")->fetchColumn() ?> customers
                </span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="text-sm text-gray-500 mt-4">Manage groups in <a href="user_management.php?tab=groups" class="text-blue-600 underline">User Management → Customer Groups</a>.</p>
</div>
</div>

<!-- ═══ IMPORT ═══ -->
<div id="tab-import" class="tab-panel <?= $tab!=='import'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 max-w-xl">
    <h2 class="font-semibold text-gray-700 mb-4">Import Contacts via CSV</h2>
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-4 text-sm text-blue-800">
        <p class="font-semibold mb-1">CSV Format Required:</p>
        <code class="text-xs">name, email, phone, company, city, country</code>
        <p class="mt-2 text-xs">First row must be the header. UTF-8 encoding recommended.</p>
    </div>
    <form id="importForm" class="space-y-4" enctype="multipart/form-data">
        <input type="hidden" name="action" value="import_contacts">
        <div>
            <label class="label">Contact Type</label>
            <select name="contact_type" class="inp">
                <option value="customer">Customers</option>
                <option value="supplier">Suppliers</option>
            </select>
        </div>
        <div>
            <label class="label">CSV File</label>
            <input type="file" name="csv_file" accept=".csv" class="inp" required>
        </div>
        <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-blue-700">Import</button>
    </form>
    <div id="importResult" class="mt-4 hidden"></div>

    <!-- Download template -->
    <div class="mt-6 border-t pt-4">
        <p class="text-sm text-gray-600 font-medium mb-2">Download CSV Template:</p>
        <a href="data:text/csv;charset=utf-8,name,email,phone,company,city,country%0AJohn Doe,john@example.com,+260977000001,ACME Ltd,Lusaka,Zambia"
           download="contacts_template.csv"
           class="inline-block border border-blue-300 text-blue-700 text-sm px-4 py-1.5 rounded-lg hover:bg-blue-50 transition">
            ⬇ Download Template
        </a>
    </div>
</div>
</div>

</main>

<!-- ══ Supplier Modal ══ -->
<div id="supModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 p-6 max-h-screen overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Supplier</h3>
    <form id="supForm" class="space-y-3">
        <input type="hidden" name="action" value="save_supplier">
        <input type="hidden" name="id" id="supId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Name*</label><input name="supplier_name" id="sName" class="inp" required></div>
            <div><label class="label">Company</label><input name="company" id="sCompany" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Email</label><input name="email" id="sEmail" type="email" class="inp"></div>
            <div><label class="label">Phone</label><input name="phone" id="sPhone" class="inp"></div>
        </div>
        <div><label class="label">Address</label><textarea name="address" id="sAddress" class="inp h-16"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">City</label><input name="city" id="sCity" class="inp"></div>
            <div><label class="label">Country</label><input name="country" id="sCountry" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Tax Number</label><input name="tax_number" id="sTax" class="inp"></div>
            <div><label class="label">Credit Limit</label><input name="credit_limit" id="sCreditLimit" type="number" step="0.01" class="inp" value="0"></div>
        </div>
        <div><label class="label">Notes</label><textarea name="notes" id="sNotes" class="inp h-16"></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('supModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- ══ Customer Modal ══ -->
<div id="custModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 p-6 max-h-screen overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Customer</h3>
    <form id="custForm" class="space-y-3">
        <input type="hidden" name="action" value="save_customer">
        <input type="hidden" name="id" id="custId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Name*</label><input name="customer_name" id="cName" class="inp" required></div>
            <div><label class="label">Company</label><input name="company" id="cCompany" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Email</label><input name="email" id="cEmail" type="email" class="inp"></div>
            <div><label class="label">Phone</label><input name="phone" id="cPhone" class="inp"></div>
        </div>
        <div><label class="label">Address</label><textarea name="address" id="cAddress" class="inp h-16"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">City</label><input name="city" id="cCity" class="inp"></div>
            <div><label class="label">Country</label><input name="country" id="cCountry" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Group</label>
                <select name="customer_group_id" id="cGroup" class="inp">
                    <?php foreach ($cgroups as $g): ?>
                    <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="label">Credit Limit</label><input name="credit_limit" id="cCredit" type="number" step="0.01" class="inp" value="0"></div>
        </div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('custModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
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
$('#tblSuppliers').DataTable({...dtOpts,order:[[0,'desc']]});
$('#tblCustomers').DataTable({...dtOpts,order:[[0,'desc']]});

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

function openSupModal(s=null){
    ['sName','sCompany','sEmail','sPhone','sAddress','sCity','sCountry','sTax','sNotes'].forEach(f=>document.getElementById(f).value='');
    document.getElementById('supId').value=0;
    document.getElementById('sCreditLimit').value=0;
    if(s){
        document.getElementById('supId').value=s.id;
        document.getElementById('sName').value=s.supplier_name||'';
        document.getElementById('sCompany').value=s.company||'';
        document.getElementById('sEmail').value=s.email||'';
        document.getElementById('sPhone').value=s.phone||'';
        document.getElementById('sAddress').value=s.address||'';
        document.getElementById('sCity').value=s.city||'';
        document.getElementById('sCountry').value=s.country||'';
        document.getElementById('sTax').value=s.tax_number||'';
        document.getElementById('sCreditLimit').value=s.credit_limit||0;
        document.getElementById('sNotes').value=s.notes||'';
    }
    openModal('supModal');
}
document.getElementById('supForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});
function delSupplier(id){if(!confirm('Archive supplier?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_supplier',id})}).then(r=>r.json()).then(j=>{if(j.ok) location.reload()});
}

function openCustModal(c=null){
    ['cName','cCompany','cEmail','cPhone','cAddress','cCity','cCountry'].forEach(f=>document.getElementById(f).value='');
    document.getElementById('custId').value=0;
    document.getElementById('cCredit').value=0;
    if(c){
        document.getElementById('custId').value=c.id;
        document.getElementById('cName').value=c.customer_name||'';
        document.getElementById('cCompany').value=c.company||'';
        document.getElementById('cEmail').value=c.email||'';
        document.getElementById('cPhone').value=c.phone||'';
        document.getElementById('cAddress').value=c.address||'';
        document.getElementById('cCity').value=c.city||'';
        document.getElementById('cCountry').value=c.country||'';
        document.getElementById('cGroup').value=c.customer_group_id||1;
        document.getElementById('cCredit').value=c.credit_limit||0;
    }
    openModal('custModal');
}
document.getElementById('custForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});
function delCustomer(id){if(!confirm('Archive customer?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_customer',id})}).then(r=>r.json()).then(j=>{if(j.ok) location.reload()});
}

document.getElementById('importForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const fd=new FormData(e.target);
    const r=await fetch('',{method:'POST',body:fd});
    const j=await r.json();
    const div=document.getElementById('importResult');
    div.classList.remove('hidden');
    div.innerHTML=`<div class="p-3 ${j.ok?'bg-green-50 text-green-700 border-green-200':'bg-red-50 text-red-700 border-red-200'} border rounded-lg text-sm">${j.msg||'Done'}</div>`;
    if(j.ok) setTimeout(()=>location.reload(),2000);
});

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>
