<?php
/**
 * QuickPOS – Cashier Dashboard (cashier/index.php)
 * Clean, minimal, theme-aware. Role: cashier | admin.
 * Features: session management, today's stats, recent sales,
 *           customer CRU, low stock alert, product lookup.
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
require_once '../includes/class.CashManagement.php';
require_once '../includes/class.Product.php';

check_login();
check_role(['cashier', 'admin']);

global $pdo;
$cashManagement = new CashManagement($pdo);
$productModel   = new Product($pdo);
$userModel      = new User($pdo);

$currentUser = $userModel->getUserById((int)($_SESSION['user_id'] ?? 0));
if (!$currentUser) { session_destroy(); header('Location: ../login.php'); exit; }

$userName   = htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname']);
$cashier_id = (int)$_SESSION['user_id'];
$today      = date('Y-m-d');
$sym        = $currencySymbol ?? 'K';

// ── Session auto-management ───────────────────────────────────────────────────
$activeSession = $cashManagement->getActiveSession($cashier_id);
if (!empty($activeSession)) {
    $hoursDiff   = (time() - strtotime($activeSession['start_time'])) / 3600;
    $sessionDate = date('Y-m-d', strtotime($activeSession['start_time']));
    if ($hoursDiff >= 24 || $sessionDate !== $today) {
        $cashManagement->closeSession($activeSession['id']);
        $activeSession = null;
    }
}
if (empty($activeSession)) {
    $newId = $cashManagement->startSession($cashier_id, 0.00);
    if ($newId) $activeSession = $cashManagement->getActiveSession($cashier_id);
}
$hasSession = !empty($activeSession);

// ── POST handlers ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_expense' && $hasSession) {
        $ok = $cashManagement->addExpense($activeSession['id'], (float)$_POST['amount'], trim($_POST['description']??''), $_POST['expense_type']??'other');
        $_SESSION[$ok?'flash_ok':'flash_err'] = $ok ? 'Expense recorded.' : 'Failed to record expense.';
        header('Location: index.php'); exit;
    }

    if ($action === 'close_session' && $hasSession) {
        $ok = $cashManagement->closeSession($activeSession['id'], (float)($_POST['closing_cash']??0), trim($_POST['notes']??''));
        $_SESSION[$ok?'flash_ok':'flash_err'] = $ok ? 'Session closed.' : 'Failed to close session.';
        header('Location: index.php'); exit;
    }

    // Customer CRU (JSON response)
    if ($action === 'save_customer') {
        header('Content-Type: application/json');
        try {
            $id = (int)($_POST['id']??0);
            $d  = ['firstname'=>trim($_POST['firstname']??''),'lastname'=>trim($_POST['lastname']??''),
                   'phone'=>trim($_POST['phone']??''),'email'=>trim($_POST['email']??'')];
            if (!$d['firstname']) { echo json_encode(['ok'=>false,'msg'=>'First name required']); exit; }
            if ($id) {
                $pdo->prepare("UPDATE users SET firstname=?,lastname=?,phone=?,email=? WHERE id=? AND role='client'")
                    ->execute([$d['firstname'],$d['lastname'],$d['phone'],$d['email'],$id]);
                echo json_encode(['ok'=>true,'msg'=>'Customer updated']);
            } else {
                $pdo->prepare("INSERT INTO users (firstname,lastname,phone,email,password,role) VALUES (?,?,?,?,?,?)")
                    ->execute([$d['firstname'],$d['lastname'],$d['phone'],$d['email']??'cashier_'.time().'@noemail.local',password_hash(bin2hex(random_bytes(8)),PASSWORD_DEFAULT),'client']);
                echo json_encode(['ok'=>true,'msg'=>'Customer added','id'=>$pdo->lastInsertId()]);
            }
        } catch(Exception $e){ echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
        exit;
    }

    if ($action === 'search_customers') {
        header('Content-Type: application/json');
        $q = '%'.trim($_POST['q']??'').'%';
        $rows = $pdo->prepare("SELECT id,firstname,lastname,phone,email FROM users WHERE role='client' AND (firstname LIKE ? OR lastname LIKE ? OR phone LIKE ? OR email LIKE ?) LIMIT 20");
        $rows->execute([$q,$q,$q,$q]);
        echo json_encode(['ok'=>true,'customers'=>$rows->fetchAll()]);
        exit;
    }
}

// ── Dashboard data ─────────────────────────────────────────────────────────────
try {
    $allSalesData  = $cashManagement->getTodayCashSales($cashier_id, $today);
} catch(Exception $e){ $allSalesData=[]; }

$todaySales    = (float)($allSalesData['total_sales']      ?? 0);
$cashSales     = (float)($allSalesData['cash_sales']       ?? 0);
$txnCount      = (int)  ($allSalesData['transaction_count']?? 0);
$expenses      = (float)($allSalesData['total_expenses']   ?? 0);
$expectedCash  = (float)($activeSession['starting_cash']   ?? 0) + $cashSales - $expenses;

// Remove debug output that was leaking into page
$sessionExpenses = $hasSession ? $cashManagement->getSessionExpenses($activeSession['id']) : [];

try {
    $lowStockCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE quantity <= COALESCE(reorder_point,5) AND quantity>=0 AND is_active=1")->fetchColumn();
} catch(Exception $e){ $lowStockCount=0; }

try {
    $recentSales = $pdo->prepare("SELECT s.id,s.sale_time,s.total_amount,s.payment_method,CONCAT(u.firstname,' ',u.lastname) as customer
        FROM sales s LEFT JOIN users u ON s.user_id=u.id
        WHERE DATE(s.sale_time)=? AND s.cashier_id=?
        ORDER BY s.sale_time DESC LIMIT 15");
    $recentSales->execute([$today,$cashier_id]);
    $recentSales = $recentSales->fetchAll();
} catch(Exception $e){ $recentSales=[]; }

$pmIcons = ['cash'=>'💵','mobile_money'=>'📱','card'=>'💳','bank_transfer'=>'🏦','credit'=>'💰'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cashier – <?= $userName ?> | QuickPOS</title>
<script src="../assets/js/theme.js"></script>
<link  rel="stylesheet" href="../assets/css/themes.css">
<link  href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root { --sans: 'Plus Jakarta Sans', system-ui, sans-serif; }
body  { font-family: var(--sans); background: var(--bg); color: var(--text); min-height: 100vh; }

/* Nav */
.c-nav {
    background: var(--surface); border-bottom: 1px solid var(--border);
    padding: 0 20px; height: 56px; display: flex; align-items: center;
    justify-content: space-between; position: sticky; top: 0; z-index: 100;
    backdrop-filter: blur(16px);
}
.c-nav-logo { font-size: 17px; font-weight: 800; color: var(--accent); }
.c-nav-logo span { color: var(--accent2); }
.c-nav-logo em { font-size: 11px; color: var(--muted); font-style: normal; font-weight: 500; margin-left: 5px; }
.c-nav-right { display: flex; align-items: center; gap: 10px; }

.session-dot { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700;
    padding: 4px 10px; border-radius: 99px; }
.session-on  { background: rgba(34,197,94,.15); color: var(--success); }
.session-off { background: var(--surface2); color: var(--muted); }
.session-dot::before { content:''; width:7px; height:7px; border-radius:50%; background:currentColor; animation: pulse-dot 1.8s infinite; }
@keyframes pulse-dot { 0%,100%{opacity:1} 50%{opacity:.35} }

/* Main layout */
.c-main { max-width: 1100px; margin: 0 auto; padding: 24px 16px; }

/* Flash messages */
.flash { padding: 12px 16px; border-radius: var(--radius); margin-bottom: 16px; font-size: 14px; font-weight: 600; }
.flash-ok  { background: rgba(34,197,94,.12);  color: var(--success); border: 1px solid rgba(34,197,94,.25); }
.flash-err { background: rgba(255,92,106,.12); color: var(--danger);  border: 1px solid rgba(255,92,106,.25); }

/* Welcome */
.c-welcome { margin-bottom: 24px; }
.c-welcome h2 { font-size: 22px; font-weight: 800; }
.c-welcome p  { font-size: 13px; color: var(--muted); margin-top: 2px; }

/* KPI grid */
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px,1fr)); gap: 14px; margin-bottom: 24px; }
.kpi { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
    padding: 16px; display: flex; flex-direction: column; gap: 4px; }
.kpi-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--muted); }
.kpi-val { font-size: 22px; font-weight: 800; font-family: 'IBM Plex Mono', monospace; }
.kpi-sub { font-size: 11px; color: var(--muted); }
.kv-green  { color: var(--success); }
.kv-accent { color: var(--accent); }
.kv-orange { color: var(--warning); }
.kv-red    { color: var(--danger); }

/* Action cards */
.action-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px,1fr)); gap: 14px; margin-bottom: 28px; }
.ac {
    background: var(--card); border: 1.5px solid var(--border); border-radius: var(--radius);
    padding: 20px 16px; cursor: pointer; text-align: center;
    transition: all .18s; text-decoration: none; color: var(--text);
    display: flex; flex-direction: column; align-items: center; gap: 8px;
}
.ac:hover { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 5%, var(--card));
    transform: translateY(-2px); box-shadow: 0 6px 20px var(--shadow-sm); }
.ac .icon { font-size: 28px; }
.ac .title { font-size: 13px; font-weight: 700; }
.ac .desc  { font-size: 11px; color: var(--muted); line-height: 1.4; }
.ac.primary  { border-color: var(--accent);  background: color-mix(in srgb, var(--accent) 8%, var(--card)); }
.ac.danger   { border-color: var(--danger);  background: color-mix(in srgb, var(--danger) 5%, var(--card)); }
.ac.warning  { border-color: var(--warning); background: color-mix(in srgb, var(--warning) 5%, var(--card)); }

/* Section headers */
.sec-hdr { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em;
    color: var(--muted); margin-bottom: 10px; margin-top: 24px; display: flex; align-items: center; gap: 8px; }
.sec-hdr::after { content:''; flex:1; height:1px; background:var(--border); }

/* Recent sales table */
.rs-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.rs-table th { text-align: left; padding: 8px 12px; font-size: 10px; font-weight: 700;
    text-transform: uppercase; letter-spacing: .06em; color: var(--muted);
    background: var(--surface2); border-bottom: 1px solid var(--border); }
.rs-table td { padding: 10px 12px; border-bottom: 1px solid var(--border); color: var(--text2); }
.rs-table tbody tr:last-child td { border-bottom: none; }
.rs-table tbody tr:hover td { background: var(--surface2); }

/* Modal */
.mo { display:none; position:fixed; inset:0; background:rgba(0,0,0,.65); backdrop-filter:blur(6px);
    z-index:500; align-items:center; justify-content:center; padding:16px; }
.mo.open { display:flex; }
.mb { background:var(--surface); border:1px solid var(--border); border-radius:20px;
    padding:28px; width:100%; max-width:440px; box-shadow:0 24px 64px var(--shadow);
    animation: modalPop .22s cubic-bezier(.34,1.56,.64,1) forwards; }
@keyframes modalPop { from{opacity:0;transform:scale(.9)} to{opacity:1;transform:scale(1)} }
.mb h3 { font-size:17px; font-weight:800; margin-bottom:16px; }
.fl  { display:flex; flex-direction:column; gap:10px; }
.fl label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); }
.fl input, .fl select, .fl textarea {
    background:var(--input-bg); border:1.5px solid var(--border); border-radius:8px;
    color:var(--text); padding:9px 12px; font-size:13px; font-family:var(--sans); outline:none; width:100%;
}
.fl input:focus, .fl select:focus { border-color:var(--accent); }
.ma { display:flex; gap:8px; justify-content:flex-end; margin-top:16px; }

/* Product search */
.ps-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(160px,1fr)); gap:10px; max-height:360px; overflow-y:auto; }
.ps-card { background:var(--card); border:1px solid var(--border); border-radius:var(--radius);
    padding:12px; font-size:12px; cursor:default; }
.ps-card .psn { font-weight:700; margin-bottom:4px; line-height:1.3; }
.ps-card .psp { font-size:13px; font-weight:800; color:var(--accent2); font-family:monospace; }
.ps-card .psq { font-size:11px; margin-top:3px; }
.psq-ok  { color:var(--success); }
.psq-low { color:var(--warning); }
.psq-oos { color:var(--danger); }

/* Responsive */
@media(max-width:600px) { .action-grid{grid-template-columns:1fr 1fr;} .kpi-grid{grid-template-columns:1fr 1fr;} }
</style>
</head>
<body>

<nav class="c-nav">
    <div class="c-nav-logo">Quick<span>POS</span> <em>Cashier</em></div>
    <div class="c-nav-right">
        <span class="session-dot <?= $hasSession?'session-on':'session-off' ?>">
            <?= $hasSession ? 'Session Active' : 'No Session' ?>
        </span>
        <!-- Theme toggle -->
        <div style="display:flex;align-items:center;gap:2px;background:var(--surface2);border:1px solid var(--border);border-radius:99px;padding:3px 4px">
            <button data-theme-btn="dark"  style="background:none;border:none;cursor:pointer;padding:3px 6px;border-radius:99px;font-size:12px;opacity:.65" title="Dark">🌙</button>
            <button data-theme-btn="light" style="background:none;border:none;cursor:pointer;padding:3px 6px;border-radius:99px;font-size:12px;opacity:.65" title="Light">☀️</button>
            <button data-theme-btn="glass" style="background:none;border:none;cursor:pointer;padding:3px 6px;border-radius:99px;font-size:12px;opacity:.65" title="Glass">✨</button>
        </div>
        <span style="font-size:12px;color:var(--muted)"><?= $userName ?></span>
        <a href="../logout.php" class="btn btn-danger" style="padding:5px 12px;font-size:12px">Logout</a>
    </div>
</nav>

<main class="c-main">

<?php if (isset($_SESSION['flash_ok'])): ?>
<div class="flash flash-ok">✓ <?= htmlspecialchars($_SESSION['flash_ok']); unset($_SESSION['flash_ok']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['flash_err'])): ?>
<div class="flash flash-err">✕ <?= htmlspecialchars($_SESSION['flash_err']); unset($_SESSION['flash_err']); ?></div>
<?php endif; ?>
<?php /* legacy keys */ if(isset($_SESSION['success_message'])){ echo '<div class="flash flash-ok">'.htmlspecialchars($_SESSION['success_message']).'</div>'; unset($_SESSION['success_message']); } ?>
<?php if(isset($_SESSION['error_message']))  { echo '<div class="flash flash-err">'.htmlspecialchars($_SESSION['error_message']).'</div>'; unset($_SESSION['error_message']); } ?>

<!-- Welcome -->
<div class="c-welcome">
    <h2>Good <?= date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= explode(' ',$userName)[0] ?> 👋</h2>
    <p><?= date('l, d F Y') ?> &nbsp;·&nbsp; <?= $hasSession ? 'Session started '.date('g:i A', strtotime($activeSession['start_time'])) : 'No active session' ?></p>
</div>

<!-- KPIs -->
<div class="kpi-grid">
    <div class="kpi">
        <div class="kpi-lbl">Today's Sales</div>
        <div class="kpi-val kv-accent"><?= $sym . number_format($todaySales,2) ?></div>
        <div class="kpi-sub"><?= $txnCount ?> transaction<?= $txnCount!==1?'s':'' ?></div>
    </div>
    <div class="kpi">
        <div class="kpi-lbl">Cash Sales</div>
        <div class="kpi-val kv-green"><?= $sym . number_format($cashSales,2) ?></div>
        <div class="kpi-sub">Cash transactions</div>
    </div>
    <div class="kpi">
        <div class="kpi-lbl">Expected Cash</div>
        <div class="kpi-val kv-orange"><?= $sym . number_format($expectedCash,2) ?></div>
        <div class="kpi-sub">Starting + cash sales − expenses</div>
    </div>
    <div class="kpi">
        <div class="kpi-lbl">Expenses</div>
        <div class="kpi-val kv-red"><?= $sym . number_format($expenses,2) ?></div>
        <div class="kpi-sub">Petty cash today</div>
    </div>
    <?php if ($lowStockCount > 0): ?>
    <div class="kpi" style="border-color:var(--warning)">
        <div class="kpi-lbl">⚠ Low Stock</div>
        <div class="kpi-val kv-orange"><?= $lowStockCount ?></div>
        <div class="kpi-sub">Items at/below reorder point</div>
    </div>
    <?php endif; ?>
</div>

<!-- Action cards -->
<div class="sec-hdr">Quick Actions</div>
<div class="action-grid">
    <a href="../pos.php" class="ac primary">
        <span class="icon">🧾</span>
        <div class="title">Point of Sale</div>
        <div class="desc">Start new sale</div>
    </a>
    <a href="daily_sales.php" class="ac">
        <span class="icon">📊</span>
        <div class="title">Today's Sales</div>
        <div class="desc">View transactions</div>
    </a>
    <button class="ac" onclick="openModal('customerModal')">
        <span class="icon">👥</span>
        <div class="title">Customers</div>
        <div class="desc">Search / add clients</div>
    </button>
    <button class="ac" onclick="openModal('productModal')">
        <span class="icon">🔍</span>
        <div class="title">Product Lookup</div>
        <div class="desc">Check prices & stock</div>
    </button>
    <?php if ($hasSession): ?>
    <button class="ac warning" onclick="openModal('expenseModal')">
        <span class="icon">💸</span>
        <div class="title">Add Expense</div>
        <div class="desc">Petty cash / withdrawal</div>
    </button>
    <button class="ac danger" onclick="openModal('closeModal')">
        <span class="icon">🔒</span>
        <div class="title">Close Session</div>
        <div class="desc">End & reconcile cash</div>
    </button>
    <?php endif; ?>
</div>

<!-- Recent sales -->
<?php if (!empty($recentSales)): ?>
<div class="sec-hdr">Today's Transactions (<?= count($recentSales) ?>)</div>
<div class="card" style="overflow:hidden">
    <table class="rs-table">
        <thead>
            <tr><th>#</th><th>Time</th><th>Customer</th><th>Amount</th><th>Method</th></tr>
        </thead>
        <tbody>
        <?php foreach ($recentSales as $s): ?>
        <tr>
            <td style="font-family:monospace;font-weight:700">#<?= $s['id'] ?></td>
            <td><?= date('g:i A', strtotime($s['sale_time'])) ?></td>
            <td><?= htmlspecialchars($s['customer'] ?: 'Walk-in') ?></td>
            <td style="font-family:monospace;font-weight:700;color:var(--success)"><?= $sym . number_format($s['total_amount'],2) ?></td>
            <td><?= ($pmIcons[$s['payment_method']] ?? '💳') . ' ' . ucfirst(str_replace('_',' ',$s['payment_method']??'')) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- Session expenses -->
<?php if ($hasSession && !empty($sessionExpenses)): ?>
<div class="sec-hdr">Session Expenses (<?= count($sessionExpenses) ?>)</div>
<div class="card" style="overflow:hidden">
    <table class="rs-table">
        <thead><tr><th>Description</th><th>Type</th><th>Amount</th><th>Time</th></tr></thead>
        <tbody>
        <?php foreach ($sessionExpenses as $e): ?>
        <tr>
            <td><?= htmlspecialchars($e['description']??'') ?></td>
            <td><?= htmlspecialchars(ucfirst(str_replace('_',' ',$e['expense_type']??''))) ?></td>
            <td style="color:var(--danger);font-weight:700"><?= $sym . number_format($e['amount'],2) ?></td>
            <td style="font-size:11px;color:var(--muted)"><?= date('g:i A', strtotime($e['created_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

</main>

<!-- ══ ADD EXPENSE MODAL ══ -->
<div id="expenseModal" class="mo">
<div class="mb">
    <h3>💸 Add Expense</h3>
    <form method="POST" class="fl">
        <input type="hidden" name="action" value="add_expense">
        <div>
            <label>Amount (<?= $sym ?>)</label>
            <input type="number" name="amount" step="0.01" min="0.01" required placeholder="0.00">
        </div>
        <div>
            <label>Description</label>
            <input type="text" name="description" required placeholder="e.g. Bought office supplies">
        </div>
        <div>
            <label>Type</label>
            <select name="expense_type">
                <option value="petty_cash">Petty Cash</option>
                <option value="refund">Refund</option>
                <option value="withdrawal">Withdrawal</option>
                <option value="other">Other</option>
            </select>
        </div>
        <div class="ma">
            <button type="button" class="btn btn-ghost" onclick="closeModal('expenseModal')">Cancel</button>
            <button type="submit" class="btn btn-warning">Record Expense</button>
        </div>
    </form>
</div>
</div>

<!-- ══ CLOSE SESSION MODAL ══ -->
<div id="closeModal" class="mo">
<div class="mb">
    <h3>🔒 Close Session</h3>
    <div style="background:var(--surface2);border-radius:10px;padding:14px;margin-bottom:16px;font-size:13px">
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
            <span style="color:var(--muted)">Starting Cash</span>
            <strong><?= $sym . number_format($activeSession['starting_cash']??0,2) ?></strong>
        </div>
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
            <span style="color:var(--muted)">Cash Sales</span>
            <strong style="color:var(--success)"><?= $sym . number_format($cashSales,2) ?></strong>
        </div>
        <div style="display:flex;justify-content:space-between;margin-bottom:6px">
            <span style="color:var(--muted)">Expenses</span>
            <strong style="color:var(--danger)">(<?= $sym . number_format($expenses,2) ?>)</strong>
        </div>
        <div style="display:flex;justify-content:space-between;border-top:1px solid var(--border);padding-top:8px;font-weight:800">
            <span>Expected in Drawer</span>
            <span style="color:var(--accent2)"><?= $sym . number_format($expectedCash,2) ?></span>
        </div>
    </div>
    <form method="POST" class="fl">
        <input type="hidden" name="action" value="close_session">
        <div>
            <label>Actual Cash in Drawer (<?= $sym ?>)</label>
            <input type="number" name="closing_cash" step="0.01" min="0" required placeholder="<?= number_format($expectedCash,2) ?>" value="<?= number_format($expectedCash,2) ?>">
        </div>
        <div>
            <label>Notes (optional)</label>
            <input type="text" name="notes" placeholder="Any discrepancy notes...">
        </div>
        <div class="ma">
            <button type="button" class="btn btn-ghost" onclick="closeModal('closeModal')">Cancel</button>
            <button type="submit" class="btn btn-danger" onclick="return confirm('Close session now?')">Close Session</button>
        </div>
    </form>
</div>
</div>

<!-- ══ CUSTOMER MODAL ══ -->
<div id="customerModal" class="mo">
<div class="mb" style="max-width:520px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <h3 style="margin:0">👥 Customers</h3>
        <button onclick="closeModal('customerModal')" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <!-- Search -->
    <div style="display:flex;gap:8px;margin-bottom:14px">
        <input type="text" id="custSearch" class="qinput" placeholder="Search name, phone, email…" oninput="searchCustomers(this.value)">
        <button class="btn btn-primary" onclick="showCustForm()" style="white-space:nowrap">+ New</button>
    </div>
    <!-- Results -->
    <div id="custResults" style="max-height:220px;overflow-y:auto;margin-bottom:14px">
        <p style="color:var(--muted);font-size:13px;text-align:center;padding:16px">Type to search customers…</p>
    </div>
    <!-- Add/Edit form (hidden by default) -->
    <div id="custForm" style="display:none;border-top:1px solid var(--border);padding-top:14px">
        <p style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:10px" id="custFormTitle">Add Customer</p>
        <input type="hidden" id="cust_id">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
            <div><label style="font-size:11px;font-weight:700;color:var(--muted);display:block;margin-bottom:3px">First Name *</label>
                <input type="text" id="cust_fn" class="qinput" placeholder="First name"></div>
            <div><label style="font-size:11px;font-weight:700;color:var(--muted);display:block;margin-bottom:3px">Last Name</label>
                <input type="text" id="cust_ln" class="qinput" placeholder="Last name"></div>
            <div><label style="font-size:11px;font-weight:700;color:var(--muted);display:block;margin-bottom:3px">Phone</label>
                <input type="tel" id="cust_ph" class="qinput" placeholder="+260..."></div>
            <div><label style="font-size:11px;font-weight:700;color:var(--muted);display:block;margin-bottom:3px">Email</label>
                <input type="email" id="cust_em" class="qinput" placeholder="email@…"></div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
            <button class="btn btn-ghost" onclick="hideCustForm()">Cancel</button>
            <button class="btn btn-primary" onclick="saveCustomer()">Save Customer</button>
        </div>
    </div>
</div>
</div>

<!-- ══ PRODUCT LOOKUP MODAL ══ -->
<div id="productModal" class="mo">
<div class="mb" style="max-width:640px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <h3 style="margin:0">🔍 Product Lookup</h3>
        <button onclick="closeModal('productModal')" style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <input type="text" id="prodSearch" class="qinput" placeholder="Search product name or SKU…" oninput="filterProds(this.value)" style="margin-bottom:14px">
    <div id="prodGrid" class="ps-grid">
        <?php
        try {
            $ps = $pdo->query("SELECT id,item_name,sku,selling_price,quantity,COALESCE(reorder_point,5) as rp FROM products WHERE is_active=1 ORDER BY item_name LIMIT 80");
            foreach ($ps->fetchAll() as $p):
                $qty = (int)$p['quantity'];
                $rp  = (int)$p['rp'];
                $cls = $qty<=0?'psq-oos':($qty<=$rp?'psq-low':'psq-ok');
                $txt = $qty<=0?'Out of stock':($qty<=$rp?"Low: $qty left":"In stock: $qty");
        ?>
        <div class="ps-card" data-name="<?= strtolower(htmlspecialchars($p['item_name'])) ?>" data-sku="<?= strtolower(htmlspecialchars($p['sku']??'')) ?>">
            <div class="psn"><?= htmlspecialchars($p['item_name']) ?></div>
            <div style="font-size:10px;color:var(--muted);margin-bottom:3px"><?= htmlspecialchars($p['sku']??'') ?></div>
            <div class="psp"><?= $sym . number_format($p['selling_price'],2) ?></div>
            <div class="psq <?= $cls ?>"><?= $txt ?></div>
        </div>
        <?php endforeach; } catch(Exception $e){ echo '<p style="color:var(--muted);font-size:13px">Could not load products.</p>'; } ?>
    </div>
</div>
</div>

<script>
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

document.querySelectorAll('.mo').forEach(m => m.addEventListener('click', e => { if(e.target===m) m.classList.remove('open'); }));
document.addEventListener('keydown', e => { if(e.key==='Escape') document.querySelectorAll('.mo.open').forEach(m=>m.classList.remove('open')); });

// Product filter
function filterProds(q) {
    q = q.toLowerCase();
    document.querySelectorAll('.ps-card').forEach(c => {
        const show = !q || c.dataset.name.includes(q) || c.dataset.sku.includes(q);
        c.style.display = show ? '' : 'none';
    });
}

// Customer search
let custTimer;
function searchCustomers(q) {
    clearTimeout(custTimer);
    if (q.length < 2) { document.getElementById('custResults').innerHTML = '<p style="color:var(--muted);font-size:13px;text-align:center;padding:12px">Type at least 2 characters…</p>'; return; }
    custTimer = setTimeout(async () => {
        const fd = new FormData(); fd.append('action','search_customers'); fd.append('q',q);
        const d = await (await fetch('', {method:'POST', body:fd})).json();
        if (!d.ok || !d.customers.length) {
            document.getElementById('custResults').innerHTML = '<p style="color:var(--muted);font-size:13px;text-align:center;padding:12px">No customers found.</p>'; return;
        }
        document.getElementById('custResults').innerHTML = d.customers.map(c => `
            <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 10px;border:1px solid var(--border);border-radius:8px;margin-bottom:6px;background:var(--card)">
                <div>
                    <div style="font-weight:600;font-size:13px">${c.firstname} ${c.lastname}</div>
                    <div style="font-size:11px;color:var(--muted)">${c.phone||''} ${c.email||''}</div>
                </div>
                <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick="editCustomer(${JSON.stringify(c).replace(/"/g,'&quot;')})">Edit</button>
            </div>
        `).join('');
    }, 300);
}

function showCustForm() {
    document.getElementById('custFormTitle').textContent = 'Add Customer';
    document.getElementById('cust_id').value = '';
    ['cust_fn','cust_ln','cust_ph','cust_em'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('custForm').style.display = 'block';
}
function hideCustForm() { document.getElementById('custForm').style.display = 'none'; }
function editCustomer(c) {
    document.getElementById('custFormTitle').textContent = 'Edit Customer';
    document.getElementById('cust_id').value = c.id;
    document.getElementById('cust_fn').value = c.firstname||'';
    document.getElementById('cust_ln').value = c.lastname||'';
    document.getElementById('cust_ph').value = c.phone||'';
    document.getElementById('cust_em').value = c.email||'';
    document.getElementById('custForm').style.display = 'block';
}
async function saveCustomer() {
    const fd = new FormData();
    fd.append('action','save_customer');
    fd.append('id',   document.getElementById('cust_id').value);
    fd.append('firstname', document.getElementById('cust_fn').value);
    fd.append('lastname',  document.getElementById('cust_ln').value);
    fd.append('phone',     document.getElementById('cust_ph').value);
    fd.append('email',     document.getElementById('cust_em').value);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if (d.ok) { showToast(d.msg,'success'); hideCustForm(); document.getElementById('custSearch').value=''; document.getElementById('custResults').innerHTML='<p style="color:var(--muted);font-size:13px;text-align:center;padding:12px">Customer saved ✓</p>'; }
    else showToast(d.msg||'Error','error');
}

// Highlight active theme btns
(function(){
    function hl(){ const t=document.documentElement.getAttribute('data-theme')||'dark'; document.querySelectorAll('[data-theme-btn]').forEach(b=>{ b.style.opacity=b.dataset.themeBtn===t?'1':'.65'; b.style.boxShadow=b.dataset.themeBtn===t?'0 0 0 2px var(--accent)':'none'; }); }
    hl(); new MutationObserver(hl).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
})();
</script>
</body>
</html>
