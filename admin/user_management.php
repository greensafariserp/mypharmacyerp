<?php
/**
 * QuickPOS ERP – User Management (admin/user_management.php)
 * Tabs: Users | Roles | Commission Agents | Customer Groups
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';

check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'users';

// ── AJAX / POST handlers ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_user') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'firstname' => trim($_POST['firstname'] ?? ''),
                'lastname'  => trim($_POST['lastname']  ?? ''),
                'email'     => trim($_POST['email']     ?? ''),
                'phone'     => trim($_POST['phone']     ?? ''),
                'role'      => $_POST['role']  ?? 'cashier',
            ];
            if ($id) {
                $sets = implode(',', array_map(fn($k) => "`$k`=:$k", array_keys($data)));
                $stmt = $pdo->prepare("UPDATE users SET $sets WHERE id=:id");
                $data['id'] = $id;
                $stmt->execute($data);
                echo json_encode(['ok'=>true,'msg'=>'User updated.']);
            } else {
                if (empty($_POST['password'])) { echo json_encode(['ok'=>false,'msg'=>'Password required.']); exit; }
                $data['password'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $cols = implode(',', array_map(fn($k)=>"`$k`", array_keys($data)));
                $vals = implode(',', array_map(fn($k)=>":$k", array_keys($data)));
                $pdo->prepare("INSERT INTO users ($cols) VALUES ($vals)")->execute($data);
                echo json_encode(['ok'=>true,'msg'=>'User created.']);
            }
        } elseif ($action === 'delete_user') {
            $id = (int)$_POST['id'];
            if ($id === (int)$_SESSION['user_id']) { echo json_encode(['ok'=>false,'msg'=>'Cannot delete yourself.']); exit; }
            $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_role') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'name'        => trim($_POST['name'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
                'permissions' => trim($_POST['permissions'] ?? '[]'),
            ];
            if ($id) {
                $pdo->prepare("UPDATE roles SET name=:name, description=:description, permissions=:permissions WHERE id=:id")
                    ->execute(array_merge($data, ['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO roles (name,description,permissions) VALUES (:name,:description,:permissions)")->execute($data);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'delete_role') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM roles WHERE id=? AND is_system=0")->execute([$id]);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_agent') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'name'            => trim($_POST['name'] ?? ''),
                'email'           => trim($_POST['email'] ?? ''),
                'phone'           => trim($_POST['phone'] ?? ''),
                'commission_rate' => (float)($_POST['commission_rate'] ?? 5),
                'is_active'       => (int)($_POST['is_active'] ?? 1),
            ];
            if ($id) {
                $sets = implode(',', array_map(fn($k)=>"`$k`=:$k", array_keys($data)));
                $pdo->prepare("UPDATE commission_agents SET $sets WHERE id=:id")->execute(array_merge($data, ['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO commission_agents (name,email,phone,commission_rate,is_active) VALUES (:name,:email,:phone,:commission_rate,:is_active)")->execute($data);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_group') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'name'             => trim($_POST['name'] ?? ''),
                'discount_percent' => (float)($_POST['discount_percent'] ?? 0),
                'description'      => trim($_POST['description'] ?? ''),
            ];
            if ($id) {
                $pdo->prepare("UPDATE customer_groups SET name=:name, discount_percent=:discount_percent, description=:description WHERE id=:id")->execute(array_merge($data, ['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO customer_groups (name,discount_percent,description) VALUES (:name,:discount_percent,:description)")->execute($data);
            }
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'save_permissions') {
            $uid  = (int)$_POST['user_id'];
            $perms = json_decode($_POST['permissions'] ?? '[]', true);
            if (!is_array($perms)) $perms = [];
            $pdo->prepare("DELETE FROM user_permissions WHERE user_id=?")->execute([$uid]);
            foreach (array_unique($perms) as $p) {
                if (trim($p)) $pdo->prepare("INSERT INTO user_permissions (user_id,permission) VALUES (?,?)")->execute([$uid, trim($p)]);
            }
            log_activity($pdo,'permissions_updated','Users','Permissions updated for user #'.$uid);
            echo json_encode(['ok'=>true]);
        } elseif ($action === 'get_permissions') {
            $uid = (int)$_POST['user_id'];
            $rows = $pdo->prepare("SELECT permission FROM user_permissions WHERE user_id=?");
            $rows->execute([$uid]);
            echo json_encode(['ok'=>true,'permissions'=>array_column($rows->fetchAll(),'permission')]);
        }
    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

// ── Load data ────────────────────────────────────────────────────────────────
$users   = $pdo->query("SELECT id,firstname,lastname,email,phone,role,date_created FROM users ORDER BY date_created DESC")->fetchAll();
$roles   = $pdo->query("SELECT * FROM roles ORDER BY id")->fetchAll();
$agents  = $pdo->query("SELECT * FROM commission_agents ORDER BY name")->fetchAll();
$cgroups = $pdo->query("SELECT * FROM customer_groups ORDER BY name")->fetchAll();

// All available permissions
$allPermissions = [
    'dashboard'       => 'View Dashboard',
    'sales.view'      => 'View Sales',
    'sales.create'    => 'Create Sales',
    'sales.refund'    => 'Process Refunds',
    'stock.view'      => 'View Stock',
    'stock.adjust'    => 'Adjust Stock',
    'stock.transfer'  => 'Transfer Stock',
    'purchases.view'  => 'View Purchases',
    'purchases.create'=> 'Create Purchases',
    'customers.view'  => 'View Customers',
    'customers.edit'  => 'Edit Customers',
    'products.view'   => 'View Products',
    'products.edit'   => 'Edit Products',
    'reports.view'    => 'View Reports',
    'accounting.view' => 'View Accounting',
    'accounting.edit' => 'Edit Accounting',
    'expenses.view'   => 'View Expenses',
    'expenses.create' => 'Create Expenses',
    'users.manage'    => 'Manage Users',
    'settings.edit'   => 'Edit Settings',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Management | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.5rem 1.2rem;border-radius:.5rem;font-size:.875rem;font-weight:600;cursor:pointer;transition:all .15s}
.tab-btn.active{background:#4f46e5;color:#fff}
.tab-btn:not(.active){background:#e0e7ff;color:#3730a3}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
table.dataTable td,table.dataTable th{font-size:.8rem}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>

<main class="max-w-7xl mx-auto px-4 py-6">
<div class="flex items-center justify-between mb-6">
    <h1 class="text-2xl font-bold text-gray-800">👤 User Management</h1>
</div>

<!-- Tabs -->
<div class="flex flex-wrap gap-2 mb-6" id="tabBar">
    <?php foreach (['users'=>'Users','roles'=>'Roles','agents'=>'Commission Agents','groups'=>'Customer Groups'] as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══ USERS TAB ═══ -->
<div id="tab-users" class="tab-panel <?= $tab!=='users'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">All Users</h2>
        <button onclick="openUserModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ Add User</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblUsers" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Created</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
            <td><?= $u['id'] ?></td>
            <td><?= htmlspecialchars($u['firstname'].' '.$u['lastname']) ?></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><?= htmlspecialchars($u['phone'] ?? '—') ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= $u['role']==='admin'?'bg-violet-100 text-violet-700':'bg-blue-100 text-blue-700' ?>"><?= ucfirst($u['role']) ?></span></td>
            <td><?= date('d M Y', strtotime($u['date_created'])) ?></td>
            <td>
                <button onclick='openUserModal(<?= json_encode($u) ?>)' class="text-indigo-600 hover:underline text-xs mr-2">Edit</button>
                <button onclick="openPermModal(<?= $u['id'] ?>,'<?= htmlspecialchars(addslashes($u['firstname'].' '.$u['lastname'])) ?>')" class="text-purple-600 hover:underline text-xs mr-2">Permissions</button>
                <button onclick="delUser(<?= $u['id'] ?>)" class="text-red-500 hover:underline text-xs">Delete</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ ROLES TAB ═══ -->
<div id="tab-roles" class="tab-panel <?= $tab!=='roles'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Roles & Permissions</h2>
        <button onclick="openRoleModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ Add Role</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblRoles" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Name</th><th>Description</th><th>System</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($roles as $r): ?>
        <tr>
            <td><?= $r['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($r['name']) ?></td>
            <td><?= htmlspecialchars($r['description'] ?? '—') ?></td>
            <td><?= $r['is_system']?'<span class="text-xs bg-gray-100 px-2 py-0.5 rounded-full">System</span>':'Custom' ?></td>
            <td>
                <button onclick='openRoleModal(<?= json_encode($r) ?>)' class="text-indigo-600 hover:underline text-xs mr-2">Edit</button>
                <?php if (!$r['is_system']): ?>
                <button onclick="delRole(<?= $r['id'] ?>)" class="text-red-500 hover:underline text-xs">Delete</button>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ AGENTS TAB ═══ -->
<div id="tab-agents" class="tab-panel <?= $tab!=='agents'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Sales Commission Agents</h2>
        <button onclick="openAgentModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ Add Agent</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblAgents" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Rate %</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($agents as $a): ?>
        <tr>
            <td><?= $a['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($a['name']) ?></td>
            <td><?= htmlspecialchars($a['email'] ?? '—') ?></td>
            <td><?= htmlspecialchars($a['phone'] ?? '—') ?></td>
            <td><?= $a['commission_rate'] ?>%</td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $a['is_active']?'bg-green-100 text-green-700':'bg-gray-100 text-gray-500' ?>"><?= $a['is_active']?'Active':'Inactive' ?></span></td>
            <td><button onclick='openAgentModal(<?= json_encode($a) ?>)' class="text-indigo-600 hover:underline text-xs">Edit</button></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══ GROUPS TAB ═══ -->
<div id="tab-groups" class="tab-panel <?= $tab!=='groups'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Customer Groups</h2>
        <button onclick="openGroupModal()" class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">+ Add Group</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
        <?php foreach ($cgroups as $g): ?>
        <div class="border border-gray-200 rounded-xl p-4 flex justify-between items-start">
            <div>
                <p class="font-semibold text-gray-800"><?= htmlspecialchars($g['name']) ?></p>
                <p class="text-sm text-gray-500"><?= $g['discount_percent'] ?>% discount</p>
                <p class="text-xs text-gray-400 mt-1"><?= htmlspecialchars($g['description'] ?? '') ?></p>
            </div>
            <button onclick='openGroupModal(<?= json_encode($g) ?>)' class="text-indigo-600 hover:underline text-xs">Edit</button>
        </div>
        <?php endforeach; ?>
    </div>
</div>
</div>

</main>

<!-- ══ User Modal ══ -->
<div id="userModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800" id="userModalTitle">Add User</h3>
    <form id="userForm" class="space-y-3">
        <input type="hidden" name="action" value="save_user">
        <input type="hidden" name="id" id="userId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">First Name</label><input name="firstname" id="uFirstname" class="inp" required></div>
            <div><label class="label">Last Name</label><input name="lastname" id="uLastname" class="inp" required></div>
        </div>
        <div><label class="label">Email</label><input name="email" id="uEmail" type="email" class="inp" required></div>
        <div><label class="label">Phone</label><input name="phone" id="uPhone" class="inp"></div>
        <div><label class="label">Role</label>
            <select name="role" id="uRole" class="inp">
                <option value="cashier">Cashier</option>
                <option value="admin">Admin</option>
            </select>
        </div>
        <div id="pwField"><label class="label">Password</label><input name="password" id="uPassword" type="password" class="inp" placeholder="Leave blank to keep current"></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-indigo-700">Save</button>
            <button type="button" onclick="closeModal('userModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- ══ Role Modal ══ -->
<div id="roleModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Role</h3>
    <form id="roleForm" class="space-y-3">
        <input type="hidden" name="action" value="save_role">
        <input type="hidden" name="id" id="roleId" value="0">
        <div><label class="label">Name</label><input name="name" id="rName" class="inp" required></div>
        <div><label class="label">Description</label><textarea name="description" id="rDesc" class="inp h-20"></textarea></div>
        <div><label class="label">Permissions (JSON array)</label><textarea name="permissions" id="rPerms" class="inp h-20 font-mono text-xs" placeholder='["sales.view","stock"]'></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('roleModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- ══ Agent Modal ══ -->
<div id="agentModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Commission Agent</h3>
    <form id="agentForm" class="space-y-3">
        <input type="hidden" name="action" value="save_agent">
        <input type="hidden" name="id" id="agentId" value="0">
        <div><label class="label">Name</label><input name="name" id="aName" class="inp" required></div>
        <div><label class="label">Email</label><input name="email" id="aEmail" type="email" class="inp"></div>
        <div><label class="label">Phone</label><input name="phone" id="aPhone" class="inp"></div>
        <div><label class="label">Commission Rate (%)</label><input name="commission_rate" id="aRate" type="number" step="0.01" class="inp" value="5"></div>
        <div><label class="label">Status</label>
            <select name="is_active" id="aActive" class="inp">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('agentModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- ══ Group Modal ══ -->
<div id="groupModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Customer Group</h3>
    <form id="groupForm" class="space-y-3">
        <input type="hidden" name="action" value="save_group">
        <input type="hidden" name="id" id="groupId" value="0">
        <div><label class="label">Name</label><input name="name" id="gName" class="inp" required></div>
        <div><label class="label">Discount %</label><input name="discount_percent" id="gDiscount" type="number" step="0.01" class="inp" value="0"></div>
        <div><label class="label">Description</label><textarea name="description" id="gDesc" class="inp h-20"></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('groupModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<style>
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;background:var(--input-bg,var(--card))!important;color:var(--text)!important;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:background .2s,border-color .2s}
.inp:focus{border-color:var(--accent)!important;box-shadow:0 0 0 2px rgba(108,143,255,.15)!important}
</style>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

<script>
const dtOpts = {
    pageLength:15,
    dom:'Bfrtip',
    buttons:['csv','excel','print'],
    responsive:true
};
$('#tblUsers').DataTable({...dtOpts,order:[[0,'desc']]});
$('#tblRoles').DataTable(dtOpts);
$('#tblAgents').DataTable(dtOpts);

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>{
        b.classList.toggle('active', b.textContent.toLowerCase().includes(t==='agents'?'commission':t==='groups'?'customer':t));
    });
    history.replaceState(null,'','?tab='+t);
}

function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

// ── USER ──
function openUserModal(u=null){
    document.getElementById('userId').value=u?u.id:0;
    document.getElementById('uFirstname').value=u?u.firstname:'';
    document.getElementById('uLastname').value=u?u.lastname:'';
    document.getElementById('uEmail').value=u?u.email:'';
    document.getElementById('uPhone').value=u?u.phone:'';
    document.getElementById('uRole').value=u?u.role:'cashier';
    document.getElementById('userModalTitle').textContent=u?'Edit User':'Add User';
    openModal('userModal');
}
document.getElementById('userForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const fd=new FormData(e.target);
    const r=await fetch('',{method:'POST',body:fd});
    const j=await r.json();
    alert(j.msg||'Saved'); if(j.ok) location.reload();
});
function delUser(id){if(!confirm('Delete this user?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_user',id})})
    .then(r=>r.json()).then(j=>{if(j.ok) location.reload(); else alert(j.msg)});
}

// ── ROLE ──
function openRoleModal(r=null){
    document.getElementById('roleId').value=r?r.id:0;
    document.getElementById('rName').value=r?r.name:'';
    document.getElementById('rDesc').value=r?r.description:'';
    document.getElementById('rPerms').value=r?r.permissions:'[]';
    openModal('roleModal');
}
document.getElementById('roleForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});
function delRole(id){if(!confirm('Delete role?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_role',id})}).then(r=>r.json()).then(j=>{if(j.ok) location.reload()});
}

// ── AGENT ──
function openAgentModal(a=null){
    document.getElementById('agentId').value=a?a.id:0;
    document.getElementById('aName').value=a?a.name:'';
    document.getElementById('aEmail').value=a?a.email:'';
    document.getElementById('aPhone').value=a?a.phone:'';
    document.getElementById('aRate').value=a?a.commission_rate:5;
    document.getElementById('aActive').value=a?a.is_active:1;
    openModal('agentModal');
}
document.getElementById('agentForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});

// ── GROUP ──
function openGroupModal(g=null){
    document.getElementById('groupId').value=g?g.id:0;
    document.getElementById('gName').value=g?g.name:'';
    document.getElementById('gDiscount').value=g?g.discount_percent:0;
    document.getElementById('gDesc').value=g?g.description:'';
    openModal('groupModal');
}
document.getElementById('groupForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok) location.reload(); else alert(j.msg);
});

// Close modals on overlay click
document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o) o.classList.remove('open')}));

// ── Permissions Modal ─────────────────────────────────────────────────────────
const ALL_PERMS = <?= json_encode($allPermissions) ?>;

function openPermModal(userId, userName) {
    document.getElementById('permUserId').value   = userId;
    document.getElementById('permUserName').textContent = 'Permissions for: ' + userName;
    // Fetch current permissions
    fetch('', {method:'POST', body: new URLSearchParams({action:'get_permissions', user_id: userId})})
        .then(r=>r.json()).then(d => {
            const current = d.permissions || [];
            const grid    = document.getElementById('permGrid');
            grid.innerHTML = Object.entries(ALL_PERMS).map(([code, label]) => `
                <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--border,#d1d5db);border-radius:7px;cursor:pointer;background:${current.includes(code)?'rgba(99,102,241,.08)':''}">
                    <input type="checkbox" value="${code}" ${current.includes(code)?'checked':''} style="width:14px;height:14px;accent-color:#6366f1">
                    <span style="font-size:13px;font-weight:500">${label}</span>
                    <span style="font-size:10px;color:#9ca3af;margin-left:auto;font-family:monospace">${code}</span>
                </label>
            `).join('');
        });
    openModal('permModal');
}
async function savePermissions() {
    const uid   = document.getElementById('permUserId').value;
    const perms = [...document.querySelectorAll('#permGrid input:checked')].map(c=>c.value);
    const fd = new FormData();
    fd.append('action','save_permissions');
    fd.append('user_id', uid);
    fd.append('permissions', JSON.stringify(perms));
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { alert('Permissions saved ✓'); closeModal('permModal'); }
    else alert('Error: '+(d.msg||'Failed'));
}
function toggleAllPerms(check) {
    document.querySelectorAll('#permGrid input[type=checkbox]').forEach(c=>c.checked=check);
}
</script>

<!-- Permissions Modal -->
<div id="permModal" class="modal-overlay">
<div style="background:#fff;border-radius:16px;padding:24px;width:100%;max-width:580px;box-shadow:0 24px 64px rgba(0,0,0,.2);max-height:90vh;overflow-y:auto">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
        <h3 style="font-size:16px;font-weight:800;color:#111827" id="permUserName">User Permissions</h3>
        <button onclick="closeModal('permModal')" style="background:none;border:none;font-size:20px;cursor:pointer;color:#6b7280">✕</button>
    </div>
    <p style="font-size:12px;color:#6b7280;margin-bottom:16px">Check permissions to grant access. Admins always have full access regardless.</p>
    <input type="hidden" id="permUserId">
    <div style="display:flex;gap:8px;margin-bottom:12px">
        <button onclick="toggleAllPerms(true)"  style="font-size:11px;padding:4px 10px;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;background:#fff">✓ Select All</button>
        <button onclick="toggleAllPerms(false)" style="font-size:11px;padding:4px 10px;border:1px solid #d1d5db;border-radius:6px;cursor:pointer;background:#fff">✗ Clear All</button>
    </div>
    <div id="permGrid" style="display:grid;gap:6px;grid-template-columns:1fr 1fr;max-height:360px;overflow-y:auto"></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
        <button onclick="closeModal('permModal')" style="padding:8px 18px;border:1px solid #d1d5db;border-radius:8px;cursor:pointer;background:#fff;font-size:13px">Cancel</button>
        <button onclick="savePermissions()" style="padding:8px 18px;background:#6366f1;color:#fff;border:none;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600">Save Permissions</button>
    </div>
</div>
</div>

</body>
</html>
