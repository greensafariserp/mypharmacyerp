<?php
/**
 * QuickPOS ERP – Accounting Module (admin/accounting.php)
 * Tabs: Dashboard | Chart of Accounts | Journal Entries | AR | AP | Reports | Tax | Settings
 * Industry-grade: comparable to Xero / Sage Pastel
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'dashboard';
$sym = $currencySymbol ?? 'K';

/* ═══════════════════════════════════════════════════════
   HELPERS
═══════════════════════════════════════════════════════ */
function acc_qry(PDO $p, string $sql, array $params = []): array {
    try { $s = $p->prepare($sql); $s->execute($params); return $s->fetchAll(); }
    catch (Exception $e) { return []; }
}
function acc_val(PDO $p, string $sql, array $params = []) {
    try { $s = $p->prepare($sql); $s->execute($params); return $s->fetchColumn(); }
    catch (Exception $e) { return 0; }
}
function acc_exec(PDO $p, string $sql, array $params = []): bool {
    try { $s = $p->prepare($sql); return $s->execute($params); }
    catch (Exception $e) { return false; }
}
function nextJournalNo(PDO $p): string {
    $last = acc_val($p, "SELECT journal_no FROM journal_entries ORDER BY id DESC LIMIT 1");
    $n = $last ? (int)substr($last, 2) + 1 : 1;
    return 'JE' . str_pad($n, 5, '0', STR_PAD_LEFT);
}
function nextInvoiceNo(PDO $p, string $prefix): string {
    $last = acc_val($p, "SELECT MAX(id) FROM ar_invoices");
    return $prefix . '-' . date('Ym') . '-' . str_pad((int)$last + 1, 4, '0', STR_PAD_LEFT);
}
function nextBillNo(PDO $p): string {
    $last = acc_val($p, "SELECT MAX(id) FROM ap_bills");
    return 'BILL-' . date('Ym') . '-' . str_pad((int)$last + 1, 4, '0', STR_PAD_LEFT);
}

/* ═══════════════════════════════════════════════════════
   POST HANDLERS (JSON API)
═══════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_SESSION['user_id'] ?? 1);

    try {
        /* ── Chart of Accounts CRUD ── */
        if ($action === 'save_coa') {
            $id  = (int)($_POST['id'] ?? 0);
            $d   = [
                'code'           => trim($_POST['code']),
                'name'           => trim($_POST['name']),
                'type'           => $_POST['type'],
                'sub_type'       => trim($_POST['sub_type'] ?? ''),
                'description'    => trim($_POST['description'] ?? ''),
                'opening_balance'=> (float)($_POST['opening_balance'] ?? 0),
                'normal_balance' => in_array($_POST['type'], ['asset','expense','cogs']) ? 'debit' : 'credit',
                'is_active'      => 1,
            ];
            if ($id) {
                $sets = implode(',', array_map(fn($k) => "`$k`=:$k", array_keys($d)));
                $pdo->prepare("UPDATE chart_of_accounts SET $sets WHERE id=:id AND is_system=0")
                    ->execute(array_merge($d, ['id' => $id]));
            } else {
                $keys = implode(',', array_map(fn($k) => "`$k`", array_keys($d)));
                $vals = implode(',', array_map(fn($k) => ":$k", array_keys($d)));
                $pdo->prepare("INSERT INTO chart_of_accounts ($keys) VALUES ($vals)")->execute($d);
                $id = $pdo->lastInsertId();
            }
            echo json_encode(['ok' => true, 'id' => $id]);

        } elseif ($action === 'delete_coa') {
            $id = (int)$_POST['id'];
            $used = acc_val($pdo, "SELECT COUNT(*) FROM journal_entry_lines WHERE account_id=?", [$id]);
            if ($used) { echo json_encode(['ok'=>false,'msg'=>'Account has transactions — cannot delete.']); exit; }
            $pdo->prepare("UPDATE chart_of_accounts SET is_active=0 WHERE id=? AND is_system=0")->execute([$id]);
            echo json_encode(['ok' => true]);

        /* ── Journal Entry ── */
        } elseif ($action === 'post_journal') {
            $lines = json_decode($_POST['lines'] ?? '[]', true);
            if (count($lines) < 2) { echo json_encode(['ok'=>false,'msg'=>'Minimum 2 lines required.']); exit; }

            $totalD = array_sum(array_column($lines, 'debit'));
            $totalC = array_sum(array_column($lines, 'credit'));
            if (round(abs($totalD - $totalC), 2) > 0.01) {
                echo json_encode(['ok'=>false,'msg'=>"Debits ($totalD) ≠ Credits ($totalC). Journal must balance."]); exit;
            }

            $pdo->beginTransaction();
            $jNo = nextJournalNo($pdo);
            $pdo->prepare("INSERT INTO journal_entries (journal_no,journal_date,type,description,currency,total_debit,total_credit,status,created_by)
                VALUES (?,?,?,?,?,?,?,'posted',?)")
                ->execute([$jNo,$_POST['journal_date'],$_POST['type']??'general',$_POST['description'],'ZMW',$totalD,$totalC,$uid]);
            $jid = $pdo->lastInsertId();

            foreach ($lines as $i => $line) {
                $pdo->prepare("INSERT INTO journal_entry_lines (journal_id,line_no,account_id,description,debit,credit) VALUES (?,?,?,?,?,?)")
                    ->execute([$jid, $i+1, (int)$line['account_id'], $line['description']??'', (float)$line['debit'], (float)$line['credit']]);
            }
            $pdo->commit();
            echo json_encode(['ok'=>true,'journal_no'=>$jNo,'id'=>$jid]);

        } elseif ($action === 'reverse_journal') {
            $id = (int)$_POST['id'];
            $je = acc_qry($pdo, "SELECT * FROM journal_entries WHERE id=?", [$id])[0] ?? null;
            if (!$je) { echo json_encode(['ok'=>false,'msg'=>'Journal not found']); exit; }
            $lines = acc_qry($pdo, "SELECT * FROM journal_entry_lines WHERE journal_id=?", [$id]);

            $pdo->beginTransaction();
            $jNo = nextJournalNo($pdo);
            $pdo->prepare("INSERT INTO journal_entries (journal_no,journal_date,type,description,total_debit,total_credit,status,reversal_of,created_by)
                VALUES (?,CURDATE(),'general',?,?,?,'posted',?,?)")
                ->execute([$jNo,'Reversal of '.$je['journal_no'],$je['total_debit'],$je['total_credit'],$id,$uid]);
            $rjid = $pdo->lastInsertId();

            foreach ($lines as $line) {
                $pdo->prepare("INSERT INTO journal_entry_lines (journal_id,line_no,account_id,description,debit,credit) VALUES (?,?,?,?,?,?)")
                    ->execute([$rjid,$line['line_no'],$line['account_id'],'Reversal: '.($line['description']??''),$line['credit'],$line['debit']]);
            }
            $pdo->prepare("UPDATE journal_entries SET status='reversed',reversed_by=?,reversed_at=NOW() WHERE id=?")->execute([$uid,$id]);
            $pdo->commit();
            echo json_encode(['ok'=>true,'journal_no'=>$jNo]);

        /* ── AR Invoice ── */
        } elseif ($action === 'create_ar_invoice') {
            $inv_no = nextInvoiceNo($pdo, 'INV');
            $d = [
                'invoice_no'   => $inv_no,
                'customer_id'  => (int)$_POST['customer_id'],
                'invoice_date' => $_POST['invoice_date'],
                'due_date'     => $_POST['due_date'],
                'sale_id'      => (int)($_POST['sale_id'] ?? 0) ?: null,
                'subtotal'     => (float)$_POST['subtotal'],
                'discount'     => (float)($_POST['discount'] ?? 0),
                'tax_amount'   => (float)($_POST['tax_amount'] ?? 0),
                'total_amount' => (float)$_POST['total_amount'],
                'notes'        => trim($_POST['notes'] ?? ''),
                'status'       => 'draft',
                'created_by'   => $uid,
            ];
            $pdo->prepare("INSERT INTO ar_invoices (invoice_no,customer_id,invoice_date,due_date,sale_id,subtotal,discount,tax_amount,total_amount,notes,status,created_by)
                VALUES (:invoice_no,:customer_id,:invoice_date,:due_date,:sale_id,:subtotal,:discount,:tax_amount,:total_amount,:notes,:status,:created_by)")->execute($d);
            echo json_encode(['ok'=>true,'invoice_no'=>$inv_no,'id'=>$pdo->lastInsertId()]);

        } elseif ($action === 'record_ar_receipt') {
            $rec_no = 'REC-'.date('Ymd').'-'.rand(100,999);
            $pdo->prepare("INSERT INTO ar_receipts (receipt_no,customer_id,receipt_date,amount,payment_method,reference,notes,created_by) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$rec_no,(int)$_POST['customer_id'],$_POST['receipt_date'],(float)$_POST['amount'],$_POST['payment_method']??'cash',$_POST['reference']??'',$_POST['notes']??'',$uid]);
            $rid = $pdo->lastInsertId();
            // Allocate
            if (!empty($_POST['invoice_id'])) {
                $inv_id = (int)$_POST['invoice_id'];
                $amt    = (float)$_POST['amount'];
                $pdo->prepare("INSERT INTO ar_receipt_allocations (receipt_id,invoice_id,amount) VALUES (?,?,?)")->execute([$rid,$inv_id,$amt]);
                $pdo->prepare("UPDATE ar_invoices SET amount_paid=amount_paid+? WHERE id=?")->execute([$amt,$inv_id]);
                $pdo->prepare("UPDATE ar_invoices SET status=CASE WHEN amount_paid>=total_amount THEN 'paid' ELSE 'partial' END WHERE id=?")->execute([$inv_id]);
            }
            echo json_encode(['ok'=>true,'receipt_no'=>$rec_no]);

        /* ── AP Bill ── */
        } elseif ($action === 'create_ap_bill') {
            $bill_no = nextBillNo($pdo);
            $d = [
                'bill_no'     => $bill_no,
                'supplier_id' => (int)$_POST['supplier_id'],
                'purchase_id' => (int)($_POST['purchase_id']??0) ?: null,
                'bill_date'   => $_POST['bill_date'],
                'due_date'    => $_POST['due_date'],
                'subtotal'    => (float)$_POST['subtotal'],
                'discount'    => (float)($_POST['discount']??0),
                'tax_amount'  => (float)($_POST['tax_amount']??0),
                'total_amount'=> (float)$_POST['total_amount'],
                'notes'       => trim($_POST['notes']??''),
                'status'      => 'approved',
                'created_by'  => $uid,
            ];
            $pdo->prepare("INSERT INTO ap_bills (bill_no,supplier_id,purchase_id,bill_date,due_date,subtotal,discount,tax_amount,total_amount,notes,status,created_by)
                VALUES (:bill_no,:supplier_id,:purchase_id,:bill_date,:due_date,:subtotal,:discount,:tax_amount,:total_amount,:notes,:status,:created_by)")->execute($d);
            echo json_encode(['ok'=>true,'bill_no'=>$bill_no,'id'=>$pdo->lastInsertId()]);

        } elseif ($action === 'record_ap_payment') {
            $pay_no = 'PAY-'.date('Ymd').'-'.rand(100,999);
            $pdo->prepare("INSERT INTO ap_payments (payment_no,supplier_id,payment_date,amount,payment_method,reference,notes,created_by) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$pay_no,(int)$_POST['supplier_id'],$_POST['payment_date'],(float)$_POST['amount'],$_POST['payment_method']??'bank_transfer',$_POST['reference']??'',$_POST['notes']??'',$uid]);
            $pid = $pdo->lastInsertId();
            if (!empty($_POST['bill_id'])) {
                $bill_id = (int)$_POST['bill_id'];
                $amt     = (float)$_POST['amount'];
                $pdo->prepare("INSERT INTO ap_payment_allocations (payment_id,bill_id,amount) VALUES (?,?,?)")->execute([$pid,$bill_id,$amt]);
                $pdo->prepare("UPDATE ap_bills SET amount_paid=amount_paid+? WHERE id=?")->execute([$amt,$bill_id]);
                $pdo->prepare("UPDATE ap_bills SET status=CASE WHEN amount_paid>=total_amount THEN 'paid' ELSE 'partial' END WHERE id=?")->execute([$bill_id]);
            }
            echo json_encode(['ok'=>true,'payment_no'=>$pay_no]);

        /* ── Save payment method ── */
        } elseif ($action === 'save_payment_method') {
            $id = (int)($_POST['id']??0);
            $d = [
                'name'         => trim($_POST['name']),
                'code'         => strtolower(str_replace(' ','_',trim($_POST['code']??$_POST['name']))),
                'icon'         => trim($_POST['icon']??'💵'),
                'instructions' => trim($_POST['instructions']??''),
                'is_active'    => (int)($_POST['is_active']??1),
            ];
            if ($id) {
                $sets = implode(',', array_map(fn($k)=>"`$k`=:$k", array_keys($d)));
                $pdo->prepare("UPDATE payment_methods SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO payment_methods (name,code,icon,instructions,is_active) VALUES (:name,:code,:icon,:instructions,:is_active)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } else {
            echo json_encode(['ok'=>false,'msg'=>'Unknown action']);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log("Accounting error: ".$e->getMessage());
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

/* ═══════════════════════════════════════════════════════
   READ DATA
═══════════════════════════════════════════════════════ */
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
$dp   = [$from.' 00:00:00', $to.' 23:59:59'];
$dp2  = [$from, $to];

// Dashboard KPIs
$totalRevenue  = (float)acc_val($pdo, "SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE sale_time BETWEEN ? AND ?", $dp);
$totalCOGS     = (float)acc_val($pdo, "SELECT COALESCE(SUM(si.quantity*p.cost_price),0) FROM sale_items si JOIN products p ON si.product_id=p.id JOIN sales s ON si.sale_id=s.id WHERE s.sale_time BETWEEN ? AND ?", $dp);
$totalExpenses = (float)acc_val($pdo, "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?", $dp2);
$grossProfit   = $totalRevenue - $totalCOGS;
$netProfit     = $grossProfit  - $totalExpenses;
$totalAR       = (float)acc_val($pdo, "SELECT COALESCE(SUM(balance_due),0) FROM ar_invoices WHERE status NOT IN ('paid','void')");
$totalAP       = (float)acc_val($pdo, "SELECT COALESCE(SUM(balance_due),0) FROM ap_bills WHERE status NOT IN ('paid','void')");
$cashBalance   = (float)acc_val($pdo, "SELECT COALESCE(SUM(current_balance),0) FROM bank_accounts WHERE is_active=1");

// Chart of Accounts
$coaAll = acc_qry($pdo, "SELECT * FROM chart_of_accounts ORDER BY code");

// Journal Entries
$journals = acc_qry($pdo, "SELECT je.*,u.firstname,u.lastname FROM journal_entries je LEFT JOIN users u ON je.created_by=u.id ORDER BY je.journal_date DESC, je.id DESC LIMIT 200");

// AR Invoices
$arInvoices = acc_qry($pdo, "SELECT ai.*,CONCAT(u.firstname,' ',u.lastname) as customer_name FROM ar_invoices ai LEFT JOIN users u ON ai.customer_id=u.id ORDER BY ai.invoice_date DESC LIMIT 100");
$arAged     = acc_qry($pdo, "SELECT ai.*,CONCAT(u.firstname,' ',u.lastname) as customer_name,DATEDIFF(CURDATE(),ai.due_date) as days_overdue FROM ar_invoices ai LEFT JOIN users u ON ai.customer_id=u.id WHERE ai.status NOT IN ('paid','void') ORDER BY days_overdue DESC");

// AP Bills
$apBills = acc_qry($pdo, "SELECT ab.*,s.supplier_name FROM ap_bills ab LEFT JOIN suppliers s ON ab.supplier_id=s.id ORDER BY ab.bill_date DESC LIMIT 100");
$apAged  = acc_qry($pdo, "SELECT ab.*,s.supplier_name,DATEDIFF(CURDATE(),ab.due_date) as days_overdue FROM ap_bills ab LEFT JOIN suppliers s ON ab.supplier_id=s.id WHERE ab.status NOT IN ('paid','void') ORDER BY days_overdue DESC");

// Customers (for AR)
$customers = acc_qry($pdo, "SELECT id,firstname,lastname,email,phone FROM users WHERE role='client' ORDER BY firstname");
// Suppliers (for AP)
$suppliers = acc_qry($pdo, "SELECT id,supplier_name FROM suppliers WHERE is_active=1 ORDER BY supplier_name");
// Payment methods
$paymentMethods = acc_qry($pdo, "SELECT * FROM payment_methods ORDER BY sort_order,id");

// Balance Sheet data
$bsAssets      = acc_qry($pdo, "SELECT coa.*,COALESCE(SUM(jel.debit)-SUM(jel.credit),coa.opening_balance) as balance FROM chart_of_accounts coa LEFT JOIN journal_entry_lines jel ON jel.account_id=coa.id LEFT JOIN journal_entries je ON jel.journal_id=je.id AND je.status='posted' WHERE coa.type='asset' AND coa.is_active=1 GROUP BY coa.id ORDER BY coa.code");
$bsLiabilities = acc_qry($pdo, "SELECT coa.*,COALESCE(SUM(jel.credit)-SUM(jel.debit),coa.opening_balance) as balance FROM chart_of_accounts coa LEFT JOIN journal_entry_lines jel ON jel.account_id=coa.id LEFT JOIN journal_entries je ON jel.journal_id=je.id AND je.status='posted' WHERE coa.type='liability' AND coa.is_active=1 GROUP BY coa.id ORDER BY coa.code");
$bsEquity      = acc_qry($pdo, "SELECT coa.*,COALESCE(SUM(jel.credit)-SUM(jel.debit),coa.opening_balance) as balance FROM chart_of_accounts coa LEFT JOIN journal_entry_lines jel ON jel.account_id=coa.id LEFT JOIN journal_entries je ON jel.journal_id=je.id AND je.status='posted' WHERE coa.type='equity' AND coa.is_active=1 GROUP BY coa.id ORDER BY coa.code");

$totalAssets = array_sum(array_column($bsAssets,'balance'));
$totalLiab   = array_sum(array_column($bsLiabilities,'balance'));
$totalEquity = array_sum(array_column($bsEquity,'balance')) + $netProfit;

// Tax report
$vatCollected = (float)acc_val($pdo, "SELECT COALESCE(SUM(tax_amount),0) FROM sales WHERE sale_time BETWEEN ? AND ?", $dp);
$vatPaid      = (float)acc_val($pdo, "SELECT COALESCE(SUM(tax_amount),0) FROM purchases WHERE purchase_date BETWEEN ? AND ?", $dp2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Accounting | QuickPOS ERP</title>
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>
body { background: var(--bg); color: var(--text); font-family: var(--sans); }

/* Accounting-specific layout */
.acc-shell { display: flex; min-height: 100vh; }
.acc-sidebar {
  width: 220px; flex-shrink: 0; background: var(--surface); border-right: 1px solid var(--border);
  padding: 16px 0; position: sticky; top: 0; height: 100vh; overflow-y: auto;
}
.acc-content { flex: 1; padding: 24px; overflow-y: auto; min-height: 100vh; }

.acc-logo { padding: 0 16px 16px; border-bottom: 1px solid var(--border); margin-bottom: 8px; }
.acc-logo .logo-name { font-size: 16px; font-weight: 800; color: var(--accent); }
.acc-logo .logo-sub  { font-size: 11px; color: var(--muted); }

.nav-item {
  display: flex; align-items: center; gap: 10px;
  padding: 10px 16px; font-size: 13px; font-weight: 500; color: var(--text2);
  cursor: pointer; transition: all 0.15s; text-decoration: none; border: none;
  background: none; width: 100%; text-align: left;
}
.nav-item:hover  { background: var(--surface2); color: var(--text); }
.nav-item.active { background: var(--badge-bg); color: var(--accent); font-weight: 700; }
.nav-item .ni { font-size: 16px; width: 20px; text-align: center; }

.nav-section { padding: 10px 16px 4px; font-size: 9px; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; color: var(--muted); }

/* KPI cards */
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(160px,1fr)); gap: 16px; margin-bottom: 24px; }
.kpi-card {
  background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
  padding: 16px; display: flex; flex-direction: column; gap: 6px;
}
.kpi-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
.kpi-value { font-size: 22px; font-weight: 800; font-family: var(--mono); color: var(--text); }
.kpi-value.green  { color: var(--success); }
.kpi-value.red    { color: var(--danger); }
.kpi-value.accent { color: var(--accent); }
.kpi-value.orange { color: var(--warning); }
.kpi-sub { font-size: 11px; color: var(--muted); }

/* Tab content */
.tab-pane { display: none; }
.tab-pane.active { display: block; }

/* Page header */
.page-hdr { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; flex-wrap: wrap; gap: 12px; }
.page-hdr h2 { font-size: 22px; font-weight: 800; }
.page-hdr .sub { font-size: 13px; color: var(--muted); margin-top: 2px; }

/* COA type badges */
.type-asset     { background: rgba(56,189,248,.15); color: #38bdf8; }
.type-liability { background: rgba(255,92,106,.15);  color: var(--danger); }
.type-equity    { background: rgba(34,197,94,.15);   color: var(--success); }
.type-revenue   { background: rgba(56,232,176,.15);  color: var(--accent2); }
.type-expense   { background: rgba(255,181,71,.15);  color: var(--warning); }
.type-cogs      { background: rgba(108,143,255,.15); color: var(--accent); }

/* Status badges */
.status-paid     { background: rgba(34,197,94,.15);  color: var(--success); }
.status-partial  { background: rgba(255,181,71,.15); color: var(--warning); }
.status-overdue  { background: rgba(255,92,106,.15); color: var(--danger); }
.status-draft    { background: var(--surface2);      color: var(--muted); }
.status-posted   { background: rgba(56,189,248,.15); color: #38bdf8; }
.status-reversed { background: rgba(255,181,71,.15); color: var(--warning); }
.status-void     { background: var(--surface2);      color: var(--muted); text-decoration: line-through; }
.status-approved { background: rgba(56,232,176,.15); color: var(--accent2); }

/* Journal entry form */
.je-form { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 24px; margin-bottom: 24px; }
.je-lines { border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; margin-bottom: 12px; }
.je-line-hdr { display: grid; grid-template-columns: 2fr 3fr 1fr 1fr 28px; gap: 8px; padding: 8px 12px; background: var(--surface2); font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
.je-line { display: grid; grid-template-columns: 2fr 3fr 1fr 1fr 28px; gap: 8px; padding: 8px 12px; border-top: 1px solid var(--border); align-items: center; }
.je-total { display: flex; justify-content: flex-end; gap: 32px; padding: 10px 12px; background: var(--surface2); font-size: 13px; font-weight: 700; font-family: var(--mono); border-top: 1px solid var(--border); }
.je-balanced   { color: var(--success); }
.je-unbalanced { color: var(--danger); }

/* BS layout */
.bs-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
.bs-section { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.bs-hdr { background: var(--surface2); padding: 12px 16px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
.bs-row { display: flex; justify-content: space-between; padding: 8px 16px; border-top: 1px solid var(--border); font-size: 13px; }
.bs-row.total { font-weight: 800; background: var(--surface2); }
.bs-row.total .bsv { color: var(--accent2); font-family: var(--mono); }

/* Responsive */
@media(max-width:768px) {
  .acc-shell { flex-direction: column; }
  .acc-sidebar { width: 100%; height: auto; position: static; display: flex; overflow-x: auto; }
  .acc-content { padding: 16px; }
  .bs-grid { grid-template-columns: 1fr; }
}

/* Modal form inputs */
.form-row { display: grid; gap: 12px; margin-bottom: 12px; }
.form-row-2 { grid-template-columns: 1fr 1fr; }
.form-row-3 { grid-template-columns: 1fr 1fr 1fr; }
.form-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); margin-bottom: 4px; display: block; }
.form-input, .form-select {
  width: 100%; background: var(--input-bg); border: 1.5px solid var(--border); border-radius: 8px;
  color: var(--text); padding: 9px 12px; font-family: var(--sans); font-size: 13px; outline: none;
  transition: border-color .15s;
}
.form-input:focus, .form-select:focus { border-color: var(--accent); }
option { background: var(--card); color: var(--text); }

/* Aged AR/AP */
.aged-grid { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr 1fr; gap: 12px; margin-bottom: 20px; }
.aged-col { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px; text-align: center; }
.aged-lbl { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin-bottom: 6px; }
.aged-val { font-size: 18px; font-weight: 800; font-family: var(--mono); }
.aged-cnt { font-size: 11px; color: var(--muted); }
</style>
</head>
<body>

<div class="acc-shell">
  <!-- Sidebar -->
  <nav class="acc-sidebar">
    <div class="acc-logo">
      <div class="logo-name">📊 Accounting</div>
      <div class="logo-sub">QuickPOS ERP</div>
    </div>
    <a href="../admin/index.php" class="nav-item"><span class="ni">←</span> Back to ERP</a>
    <div class="nav-section">Overview</div>
    <button class="nav-item <?= $tab==='dashboard'?'active':'' ?>" onclick="switchTab('dashboard')"><span class="ni">🏠</span> Dashboard</button>
    <div class="nav-section">Ledger</div>
    <button class="nav-item <?= $tab==='coa'?'active':'' ?>" onclick="switchTab('coa')"><span class="ni">📋</span> Chart of Accounts</button>
    <button class="nav-item <?= $tab==='journals'?'active':'' ?>" onclick="switchTab('journals')"><span class="ni">📓</span> Journal Entries</button>
    <button class="nav-item <?= $tab==='balance_sheet'?'active':'' ?>" onclick="switchTab('balance_sheet')"><span class="ni">⚖️</span> Balance Sheet</button>
    <div class="nav-section">Receivables</div>
    <button class="nav-item <?= $tab==='ar'?'active':'' ?>" onclick="switchTab('ar')"><span class="ni">📥</span> Accounts Receivable</button>
    <div class="nav-section">Payables</div>
    <button class="nav-item <?= $tab==='ap'?'active':'' ?>" onclick="switchTab('ap')"><span class="ni">📤</span> Accounts Payable</button>
    <div class="nav-section">Reports</div>
    <button class="nav-item <?= $tab==='pl'?'active':'' ?>" onclick="switchTab('pl')"><span class="ni">📈</span> Profit & Loss</button>
    <button class="nav-item <?= $tab==='tax'?'active':'' ?>" onclick="switchTab('tax')"><span class="ni">🧾</span> VAT / Tax Report</button>
    <div class="nav-section">Config</div>
    <button class="nav-item <?= $tab==='payment_methods'?'active':'' ?>" onclick="switchTab('payment_methods')"><span class="ni">💳</span> Payment Methods</button>
  </nav>

  <!-- Content -->
  <main class="acc-content">

    <!-- ══ DASHBOARD ══════════════════════════════════════════ -->
    <div id="tab-dashboard" class="tab-pane <?= $tab==='dashboard'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Accounting Dashboard</h2><div class="sub"><?= date('l, d F Y') ?></div></div>
        <div style="display:flex;gap:8px;align-items:center">
          <input type="date" id="dash_from" class="form-input" style="width:140px" value="<?= $from ?>">
          <span style="color:var(--muted)">to</span>
          <input type="date" id="dash_to"   class="form-input" style="width:140px" value="<?= $to ?>">
          <button class="btn btn-primary" onclick="applyDateFilter()">Apply</button>
        </div>
      </div>

      <div class="kpi-grid">
        <div class="kpi-card">
          <div class="kpi-label">Revenue</div>
          <div class="kpi-value accent"><?= $sym . number_format($totalRevenue, 2) ?></div>
          <div class="kpi-sub"><?= $from ?> → <?= $to ?></div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">Gross Profit</div>
          <div class="kpi-value <?= $grossProfit >= 0 ? 'green' : 'red' ?>"><?= $sym . number_format($grossProfit, 2) ?></div>
          <div class="kpi-sub">Margin: <?= $totalRevenue > 0 ? round($grossProfit/$totalRevenue*100,1).'%' : 'N/A' ?></div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">Net Profit</div>
          <div class="kpi-value <?= $netProfit >= 0 ? 'green' : 'red' ?>"><?= $sym . number_format($netProfit, 2) ?></div>
          <div class="kpi-sub">After <?= $sym . number_format($totalExpenses,2) ?> expenses</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">COGS</div>
          <div class="kpi-value orange"><?= $sym . number_format($totalCOGS, 2) ?></div>
          <div class="kpi-sub">Cost of goods sold</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">AR Outstanding</div>
          <div class="kpi-value <?= $totalAR > 0 ? 'accent' : 'green' ?>"><?= $sym . number_format($totalAR, 2) ?></div>
          <div class="kpi-sub">Amounts owed to you</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-label">AP Outstanding</div>
          <div class="kpi-value <?= $totalAP > 0 ? 'red' : 'green' ?>"><?= $sym . number_format($totalAP, 2) ?></div>
          <div class="kpi-sub">Amounts you owe</div>
        </div>
      </div>

      <!-- Recent journals -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
        <h3 style="font-size:16px;font-weight:700">Recent Journal Entries</h3>
        <button class="btn btn-ghost" onclick="switchTab('journals')">View All →</button>
      </div>
      <div class="card" style="overflow:hidden">
        <table class="qtable">
          <thead><tr><th>Journal No</th><th>Date</th><th>Type</th><th>Description</th><th>Debit</th><th>Credit</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach (array_slice($journals, 0, 8) as $j): ?>
            <tr>
              <td><span style="font-family:var(--mono);font-weight:700"><?= $j['journal_no'] ?></span></td>
              <td><?= $j['journal_date'] ?></td>
              <td><span class="badge badge-muted"><?= ucfirst($j['type']) ?></span></td>
              <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($j['description']) ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($j['total_debit'],2) ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($j['total_credit'],2) ?></td>
              <td><span class="badge status-<?= $j['status'] ?>"><?= ucfirst($j['status']) ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ══ CHART OF ACCOUNTS ══════════════════════════════════ -->
    <div id="tab-coa" class="tab-pane <?= $tab==='coa'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Chart of Accounts</h2><div class="sub"><?= count($coaAll) ?> accounts configured</div></div>
        <button class="btn btn-primary" onclick="openCoaModal()">+ New Account</button>
      </div>
      <?php
        $types = ['asset'=>'Assets','liability'=>'Liabilities','equity'=>'Equity','revenue'=>'Revenue','expense'=>'Expenses','cogs'=>'COGS'];
        foreach ($types as $type => $label):
          $group = array_filter($coaAll, fn($a)=>$a['type']===$type);
          if (!$group) continue;
      ?>
      <div style="margin-bottom:20px">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-bottom:8px"><?= $label ?></div>
        <div class="card" style="overflow:hidden">
          <table class="qtable">
            <thead><tr><th>Code</th><th>Name</th><th>Sub-Type</th><th>Normal Balance</th><th>Opening Bal</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              <?php foreach ($group as $a): ?>
              <tr>
                <td><span style="font-family:var(--mono);font-weight:700"><?= $a['code'] ?></span></td>
                <td style="font-weight:600"><?= htmlspecialchars($a['name']) ?></td>
                <td><?= htmlspecialchars($a['sub_type']??'') ?></td>
                <td><span class="badge badge-muted"><?= ucfirst($a['normal_balance']) ?></span></td>
                <td style="font-family:var(--mono)"><?= $sym . number_format($a['opening_balance'],2) ?></td>
                <td><span class="badge <?= $a['is_active']?'badge-success':'badge-muted' ?>"><?= $a['is_active']?'Active':'Inactive' ?></span></td>
                <td>
                  <?php if (!$a['is_system']): ?>
                  <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick="editCoa(<?= htmlspecialchars(json_encode($a)) ?>)">Edit</button>
                  <button class="btn btn-danger" style="padding:4px 10px;font-size:11px" onclick="deleteCoa(<?= $a['id'] ?>)">Delete</button>
                  <?php else: ?>
                  <span class="badge badge-muted" title="System account — cannot be modified">🔒 System</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ══ JOURNAL ENTRIES ════════════════════════════════════ -->
    <div id="tab-journals" class="tab-pane <?= $tab==='journals'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Journal Entries</h2><div class="sub">Double-entry bookkeeping ledger</div></div>
        <button class="btn btn-primary" onclick="openJeModal()">+ New Entry</button>
      </div>

      <!-- JE Create Form -->
      <div class="je-form" id="jeForm" style="display:none">
        <h3 style="font-size:16px;font-weight:700;margin-bottom:16px">New Journal Entry</h3>
        <div class="form-row form-row-3">
          <div>
            <label class="form-label">Date</label>
            <input type="date" id="je_date" class="form-input" value="<?= date('Y-m-d') ?>">
          </div>
          <div>
            <label class="form-label">Type</label>
            <select id="je_type" class="form-select">
              <option value="general">General</option>
              <option value="sales">Sales</option>
              <option value="purchases">Purchases</option>
              <option value="payment">Payment</option>
              <option value="receipt">Receipt</option>
              <option value="adjustment">Adjustment</option>
              <option value="depreciation">Depreciation</option>
            </select>
          </div>
          <div>
            <label class="form-label">Description</label>
            <input type="text" id="je_desc" class="form-input" placeholder="Entry description">
          </div>
        </div>
        <div class="je-lines" id="jeLines">
          <div class="je-line-hdr">
            <span>Account</span><span>Description</span><span>Debit</span><span>Credit</span><span></span>
          </div>
          <div id="jeLinesBody"></div>
          <div class="je-total">
            <span>Total Debit: <span id="jeTotalD" class="je-unbalanced">0.00</span></span>
            <span>Total Credit: <span id="jeTotalC" class="je-unbalanced">0.00</span></span>
            <span id="jeBalanceStatus" class="je-unbalanced">⚠ Unbalanced</span>
          </div>
        </div>
        <div style="display:flex;gap:8px;margin-bottom:12px">
          <button class="btn btn-ghost" onclick="addJeLine()">+ Add Line</button>
          <button class="btn btn-ghost" onclick="addJeLines(2)">+ 2 Lines</button>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button class="btn btn-ghost" onclick="closeJeForm()">Cancel</button>
          <button class="btn btn-primary" onclick="submitJournal()">Post Journal Entry</button>
        </div>
      </div>

      <!-- Journals list -->
      <div class="card" style="overflow:hidden">
        <table class="qtable">
          <thead><tr><th>Journal No</th><th>Date</th><th>Type</th><th>Description</th><th>Debit</th><th>Credit</th><th>By</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($journals as $j): ?>
            <tr>
              <td><span style="font-family:var(--mono);font-weight:700"><?= $j['journal_no'] ?></span></td>
              <td><?= $j['journal_date'] ?></td>
              <td><span class="badge badge-muted"><?= ucfirst($j['type']) ?></span></td>
              <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= htmlspecialchars($j['description']) ?>"><?= htmlspecialchars($j['description']) ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($j['total_debit'],2) ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($j['total_credit'],2) ?></td>
              <td><?= htmlspecialchars(($j['firstname']??'') . ' ' . ($j['lastname']??'')) ?></td>
              <td><span class="badge status-<?= $j['status'] ?>"><?= ucfirst($j['status']) ?></span></td>
              <td>
                <?php if ($j['status']==='posted'): ?>
                <button class="btn btn-warning" style="padding:3px 8px;font-size:11px" onclick="reverseJournal(<?= $j['id'] ?>,'<?= addslashes($j['journal_no']) ?>')">Reverse</button>
                <?php endif; ?>
                <button class="btn btn-ghost" style="padding:3px 8px;font-size:11px" onclick="viewJeLines(<?= $j['id'] ?>)">Lines</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ══ BALANCE SHEET ══════════════════════════════════════ -->
    <div id="tab-balance_sheet" class="tab-pane <?= $tab==='balance_sheet'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Balance Sheet</h2><div class="sub">As at <?= date('d F Y') ?></div></div>
        <button class="btn btn-ghost" onclick="window.print()">🖨 Print</button>
      </div>
      <div class="bs-grid">
        <div>
          <div class="bs-section">
            <div class="bs-hdr">ASSETS</div>
            <?php foreach ($bsAssets as $a): if ($a['balance'] == 0) continue; ?>
            <div class="bs-row">
              <span><?= $a['code'] ?> — <?= htmlspecialchars($a['name']) ?></span>
              <span class="bsv"><?= $sym . number_format($a['balance'],2) ?></span>
            </div>
            <?php endforeach; ?>
            <div class="bs-row total"><span>TOTAL ASSETS</span><span class="bsv"><?= $sym . number_format($totalAssets,2) ?></span></div>
          </div>
        </div>
        <div>
          <div class="bs-section" style="margin-bottom:16px">
            <div class="bs-hdr">LIABILITIES</div>
            <?php foreach ($bsLiabilities as $a): if ($a['balance'] == 0) continue; ?>
            <div class="bs-row">
              <span><?= $a['code'] ?> — <?= htmlspecialchars($a['name']) ?></span>
              <span class="bsv"><?= $sym . number_format($a['balance'],2) ?></span>
            </div>
            <?php endforeach; ?>
            <div class="bs-row total"><span>TOTAL LIABILITIES</span><span class="bsv"><?= $sym . number_format($totalLiab,2) ?></span></div>
          </div>
          <div class="bs-section">
            <div class="bs-hdr">EQUITY</div>
            <?php foreach ($bsEquity as $a): if ($a['balance'] == 0) continue; ?>
            <div class="bs-row">
              <span><?= $a['code'] ?> — <?= htmlspecialchars($a['name']) ?></span>
              <span class="bsv"><?= $sym . number_format($a['balance'],2) ?></span>
            </div>
            <?php endforeach; ?>
            <div class="bs-row">
              <span>Current Year Profit/Loss</span>
              <span class="bsv <?= $netProfit>=0?'':'' ?>"><?= $sym . number_format($netProfit,2) ?></span>
            </div>
            <div class="bs-row total"><span>TOTAL EQUITY</span><span class="bsv"><?= $sym . number_format($totalEquity,2) ?></span></div>
          </div>
          <div style="margin-top:12px;padding:12px;background:var(--card);border:1px solid var(--border);border-radius:var(--radius);text-align:center">
            <?php $diff = $totalAssets - ($totalLiab + $totalEquity); ?>
            <span style="font-size:13px;font-weight:700">
              Balance Check: <?= abs($diff) < 0.01 ? '✓ Balanced' : '⚠ Difference: '.$sym.number_format(abs($diff),2) ?>
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ ACCOUNTS RECEIVABLE ════════════════════════════════ -->
    <div id="tab-ar" class="tab-pane <?= $tab==='ar'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Accounts Receivable</h2><div class="sub">Customer invoices & outstanding balances</div></div>
        <div style="display:flex;gap:8px">
          <button class="btn btn-ghost" onclick="openArReceiptModal()">Record Receipt</button>
          <button class="btn btn-primary" onclick="openArModal()">+ Create Invoice</button>
        </div>
      </div>
      <!-- Aged AR -->
      <?php
        $aged = [0=>0,30=>0,60=>0,90=>0,999=>0];
        foreach ($arAged as $inv) {
            $d = (int)($inv['days_overdue']??0);
            if ($d<=0) $aged[0] += $inv['balance_due'];
            elseif ($d<=30) $aged[30] += $inv['balance_due'];
            elseif ($d<=60) $aged[60] += $inv['balance_due'];
            elseif ($d<=90) $aged[90] += $inv['balance_due'];
            else $aged[999] += $inv['balance_due'];
        }
      ?>
      <div class="aged-grid" style="margin-bottom:20px">
        <div class="aged-col">
          <div class="aged-lbl">Current</div>
          <div class="aged-val" style="color:var(--success)"><?= $sym . number_format($aged[0],2) ?></div>
        </div>
        <div class="aged-col">
          <div class="aged-lbl">1–30 days</div>
          <div class="aged-val" style="color:var(--warning)"><?= $sym . number_format($aged[30],2) ?></div>
        </div>
        <div class="aged-col">
          <div class="aged-lbl">31–60 days</div>
          <div class="aged-val" style="color:var(--warning)"><?= $sym . number_format($aged[60],2) ?></div>
        </div>
        <div class="aged-col">
          <div class="aged-lbl">61–90 days</div>
          <div class="aged-val" style="color:var(--danger)"><?= $sym . number_format($aged[90],2) ?></div>
        </div>
        <div class="aged-col">
          <div class="aged-lbl">90+ days</div>
          <div class="aged-val" style="color:var(--danger)"><?= $sym . number_format($aged[999],2) ?></div>
        </div>
      </div>
      <div class="card" style="overflow:hidden">
        <table class="qtable">
          <thead><tr><th>Invoice No</th><th>Customer</th><th>Date</th><th>Due</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($arInvoices as $inv): ?>
            <tr>
              <td><span style="font-family:var(--mono);font-weight:700"><?= $inv['invoice_no'] ?></span></td>
              <td><?= htmlspecialchars($inv['customer_name']??'N/A') ?></td>
              <td><?= $inv['invoice_date'] ?></td>
              <td><?= $inv['due_date'] ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($inv['total_amount'],2) ?></td>
              <td style="font-family:var(--mono);color:var(--success)"><?= $sym . number_format($inv['amount_paid'],2) ?></td>
              <td style="font-family:var(--mono);font-weight:700"><?= $sym . number_format($inv['balance_due'],2) ?></td>
              <td><span class="badge status-<?= $inv['status'] ?>"><?= ucfirst($inv['status']) ?></span></td>
              <td>
                <?php if ($inv['status']!=='paid' && $inv['status']!=='void'): ?>
                <button class="btn btn-ghost" style="padding:3px 8px;font-size:11px" onclick="openArReceiptModal(<?= $inv['id'] ?>,<?= $inv['customer_id'] ?>,<?= $inv['balance_due'] ?>)">Receive</button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ══ ACCOUNTS PAYABLE ═══════════════════════════════════ -->
    <div id="tab-ap" class="tab-pane <?= $tab==='ap'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Accounts Payable</h2><div class="sub">Supplier bills & outstanding payments</div></div>
        <div style="display:flex;gap:8px">
          <button class="btn btn-ghost" onclick="openApPayModal()">Record Payment</button>
          <button class="btn btn-primary" onclick="openApModal()">+ Create Bill</button>
        </div>
      </div>
      <?php
        $apAgedBuckets = [0=>0,30=>0,60=>0,90=>0,999=>0];
        foreach ($apAged as $b) {
            $d = (int)($b['days_overdue']??0);
            if ($d<=0) $apAgedBuckets[0] += $b['balance_due'];
            elseif ($d<=30) $apAgedBuckets[30] += $b['balance_due'];
            elseif ($d<=60) $apAgedBuckets[60] += $b['balance_due'];
            elseif ($d<=90) $apAgedBuckets[90] += $b['balance_due'];
            else $apAgedBuckets[999] += $b['balance_due'];
        }
      ?>
      <div class="aged-grid" style="margin-bottom:20px">
        <div class="aged-col"><div class="aged-lbl">Current</div><div class="aged-val" style="color:var(--success)"><?= $sym . number_format($apAgedBuckets[0],2) ?></div></div>
        <div class="aged-col"><div class="aged-lbl">1–30 days</div><div class="aged-val" style="color:var(--warning)"><?= $sym . number_format($apAgedBuckets[30],2) ?></div></div>
        <div class="aged-col"><div class="aged-lbl">31–60 days</div><div class="aged-val" style="color:var(--warning)"><?= $sym . number_format($apAgedBuckets[60],2) ?></div></div>
        <div class="aged-col"><div class="aged-lbl">61–90 days</div><div class="aged-val" style="color:var(--danger)"><?= $sym . number_format($apAgedBuckets[90],2) ?></div></div>
        <div class="aged-col"><div class="aged-lbl">90+ days</div><div class="aged-val" style="color:var(--danger)"><?= $sym . number_format($apAgedBuckets[999],2) ?></div></div>
      </div>
      <div class="card" style="overflow:hidden">
        <table class="qtable">
          <thead><tr><th>Bill No</th><th>Supplier</th><th>Date</th><th>Due</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($apBills as $b): ?>
            <tr>
              <td><span style="font-family:var(--mono);font-weight:700"><?= $b['bill_no'] ?></span></td>
              <td><?= htmlspecialchars($b['supplier_name']??'N/A') ?></td>
              <td><?= $b['bill_date'] ?></td>
              <td><?= $b['due_date'] ?></td>
              <td style="font-family:var(--mono)"><?= $sym . number_format($b['total_amount'],2) ?></td>
              <td style="font-family:var(--mono);color:var(--success)"><?= $sym . number_format($b['amount_paid'],2) ?></td>
              <td style="font-family:var(--mono);font-weight:700"><?= $sym . number_format($b['balance_due'],2) ?></td>
              <td><span class="badge status-<?= $b['status'] ?>"><?= ucfirst($b['status']) ?></span></td>
              <td>
                <?php if ($b['status']!=='paid' && $b['status']!=='void'): ?>
                <button class="btn btn-ghost" style="padding:3px 8px;font-size:11px" onclick="openApPayModal(<?= $b['id'] ?>,<?= $b['supplier_id'] ?>,<?= $b['balance_due'] ?>)">Pay</button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ══ P&L ════════════════════════════════════════════════ -->
    <div id="tab-pl" class="tab-pane <?= $tab==='pl'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Profit & Loss Statement</h2><div class="sub"><?= $from ?> to <?= $to ?></div></div>
        <button class="btn btn-ghost" onclick="window.print()">🖨 Print</button>
      </div>
      <div class="card" style="max-width:640px;overflow:hidden">
        <div style="padding:20px">
          <?php
            $plItems = [
                ['label'=>'Revenue','value'=>$totalRevenue,'bold'=>false,'type'=>'revenue'],
                ['label'=>'Less: Cost of Goods Sold','value'=>-$totalCOGS,'bold'=>false,'type'=>'cogs'],
                ['label'=>'Gross Profit','value'=>$grossProfit,'bold'=>true,'type'=>'gross'],
                ['label'=>'Operating Expenses','value'=>-$totalExpenses,'bold'=>false,'type'=>'exp'],
                ['label'=>'NET PROFIT / (LOSS)','value'=>$netProfit,'bold'=>true,'type'=>'net'],
            ];
            foreach ($plItems as $item):
              $isNeg = $item['value'] < 0;
              $color = $item['type']==='net' ? ($item['value']>=0?'var(--success)':'var(--danger)')
                     : ($item['type']==='revenue'?'var(--accent2)'
                     : ($item['type']==='gross'?'var(--accent)':'var(--text)'));
          ?>
          <div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);<?= $item['bold']?'font-weight:800;font-size:16px':'font-size:14px' ?>">
            <span style="color:var(--text<?= $item['bold']?'':'2' ?>)"><?= $item['label'] ?></span>
            <span style="font-family:var(--mono);color:<?= $color ?>"><?= $sym . number_format(abs($item['value']),2) . ($isNeg&&$item['type']!=='net'?' (Cost)':'') ?></span>
          </div>
          <?php endforeach; ?>
          <div style="margin-top:16px;padding:12px;background:var(--surface2);border-radius:8px;display:flex;justify-content:space-between">
            <span style="font-size:12px;color:var(--muted)">Gross Margin</span>
            <span style="font-family:var(--mono);font-weight:700"><?= $totalRevenue>0 ? round($grossProfit/$totalRevenue*100,1).'%' : 'N/A' ?></span>
          </div>
          <div style="padding:8px 12px;background:var(--surface2);border-radius:8px;display:flex;justify-content:space-between;margin-top:6px">
            <span style="font-size:12px;color:var(--muted)">Net Margin</span>
            <span style="font-family:var(--mono);font-weight:700"><?= $totalRevenue>0 ? round($netProfit/$totalRevenue*100,1).'%' : 'N/A' ?></span>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ VAT / TAX ══════════════════════════════════════════ -->
    <div id="tab-tax" class="tab-pane <?= $tab==='tax'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>VAT / Tax Report</h2><div class="sub"><?= $from ?> to <?= $to ?></div></div>
      </div>
      <div class="kpi-grid">
        <div class="kpi-card"><div class="kpi-label">VAT Collected (Output)</div><div class="kpi-value red"><?= $sym . number_format($vatCollected,2) ?></div></div>
        <div class="kpi-card"><div class="kpi-label">VAT Paid (Input)</div><div class="kpi-value green"><?= $sym . number_format($vatPaid,2) ?></div></div>
        <div class="kpi-card">
          <div class="kpi-label">VAT Payable / (Refund)</div>
          <?php $vatNet = $vatCollected - $vatPaid; ?>
          <div class="kpi-value <?= $vatNet>=0?'red':'accent' ?>"><?= $sym . number_format(abs($vatNet),2) . ($vatNet<0?' Refund':'') ?></div>
        </div>
      </div>
    </div>

    <!-- ══ PAYMENT METHODS ════════════════════════════════════ -->
    <div id="tab-payment_methods" class="tab-pane <?= $tab==='payment_methods'?'active':'' ?>">
      <div class="page-hdr">
        <div><h2>Payment Methods</h2><div class="sub">Configure modes of payment for POS and Online Store</div></div>
        <button class="btn btn-primary" onclick="openPmModal()">+ Add Method</button>
      </div>
      <div class="card" style="overflow:hidden">
        <table class="qtable">
          <thead><tr><th>Icon</th><th>Name</th><th>Code</th><th>Instructions</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($paymentMethods as $pm): ?>
            <tr>
              <td style="font-size:20px;text-align:center"><?= $pm['icon'] ?></td>
              <td style="font-weight:600"><?= htmlspecialchars($pm['name']) ?></td>
              <td><span class="badge badge-muted"><?= $pm['code'] ?></span></td>
              <td style="max-width:200px;font-size:12px;color:var(--muted)"><?= htmlspecialchars(substr($pm['instructions']??'',0,80)) ?></td>
              <td><span class="badge <?= $pm['is_active']?'badge-success':'badge-muted' ?>"><?= $pm['is_active']?'Active':'Inactive' ?></span></td>
              <td>
                <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick="editPm(<?= htmlspecialchars(json_encode($pm)) ?>)">Edit</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

  </main>
</div>

<!-- ═══════════════════════════════ MODALS ═══════════════════════════════════ -->

<!-- COA Modal -->
<div id="coaModal" class="modal-overlay">
  <div class="modal-box" style="max-width:520px">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px" id="coaModalTitle">New Account</h3>
    <input type="hidden" id="coa_id">
    <div class="form-row form-row-2">
      <div><label class="form-label">Account Code *</label><input type="text" id="coa_code" class="form-input" placeholder="e.g. 1100"></div>
      <div><label class="form-label">Account Name *</label><input type="text" id="coa_name" class="form-input" placeholder="Account name"></div>
    </div>
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Type *</label>
        <select id="coa_type" class="form-select">
          <option value="asset">Asset</option>
          <option value="liability">Liability</option>
          <option value="equity">Equity</option>
          <option value="revenue">Revenue</option>
          <option value="expense">Expense</option>
          <option value="cogs">COGS</option>
        </select>
      </div>
      <div><label class="form-label">Sub-Type</label><input type="text" id="coa_subtype" class="form-input" placeholder="e.g. current_asset"></div>
    </div>
    <div class="form-row">
      <div><label class="form-label">Opening Balance</label><input type="number" id="coa_opening" class="form-input" value="0" step="0.01"></div>
    </div>
    <div class="form-row">
      <div><label class="form-label">Description</label><textarea id="coa_desc" class="form-input" rows="2" placeholder="Optional description"></textarea></div>
    </div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('coaModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveCoa()">Save Account</button>
    </div>
  </div>
</div>

<!-- AR Invoice Modal -->
<div id="arModal" class="modal-overlay">
  <div class="modal-box">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px">Create AR Invoice</h3>
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Customer *</label>
        <select id="ar_customer" class="form-select">
          <option value="">Select customer…</option>
          <?php foreach ($customers as $c): ?>
          <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['firstname'].' '.$c['lastname']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="form-label">Invoice Date</label><input type="date" id="ar_date" class="form-input" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Due Date</label><input type="date" id="ar_due" class="form-input" value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
      <div><label class="form-label">Total Amount</label><input type="number" id="ar_total" class="form-input" step="0.01" placeholder="0.00"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Subtotal</label><input type="number" id="ar_sub" class="form-input" step="0.01" placeholder="0.00"></div>
      <div><label class="form-label">Tax Amount</label><input type="number" id="ar_tax" class="form-input" step="0.01" placeholder="0.00"></div>
    </div>
    <div class="form-row"><div><label class="form-label">Notes</label><textarea id="ar_notes" class="form-input" rows="2"></textarea></div></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('arModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveArInvoice()">Create Invoice</button>
    </div>
  </div>
</div>

<!-- AR Receipt Modal -->
<div id="arReceiptModal" class="modal-overlay">
  <div class="modal-box">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px">Record Customer Receipt</h3>
    <input type="hidden" id="arr_invoice_id">
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Customer *</label>
        <select id="arr_customer" class="form-select">
          <option value="">Select customer…</option>
          <?php foreach ($customers as $c): ?>
          <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['firstname'].' '.$c['lastname']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="form-label">Receipt Date</label><input type="date" id="arr_date" class="form-input" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Amount</label><input type="number" id="arr_amount" class="form-input" step="0.01" placeholder="0.00"></div>
      <div>
        <label class="form-label">Payment Method</label>
        <select id="arr_method" class="form-select">
          <?php foreach ($paymentMethods as $pm): if (!$pm['is_active']) continue; ?>
          <option value="<?= $pm['code'] ?>"><?= htmlspecialchars($pm['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-row"><div><label class="form-label">Reference</label><input type="text" id="arr_ref" class="form-input" placeholder="Transaction ref / receipt no"></div></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('arReceiptModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveArReceipt()">Record Receipt</button>
    </div>
  </div>
</div>

<!-- AP Bill Modal -->
<div id="apModal" class="modal-overlay">
  <div class="modal-box">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px">Create Supplier Bill (AP)</h3>
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Supplier *</label>
        <select id="ap_supplier" class="form-select">
          <option value="">Select supplier…</option>
          <?php foreach ($suppliers as $s): ?>
          <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['supplier_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="form-label">Bill Date</label><input type="date" id="ap_date" class="form-input" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Due Date</label><input type="date" id="ap_due" class="form-input" value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
      <div><label class="form-label">Total Amount</label><input type="number" id="ap_total" class="form-input" step="0.01" placeholder="0.00"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Subtotal</label><input type="number" id="ap_sub" class="form-input" step="0.01" placeholder="0.00"></div>
      <div><label class="form-label">Tax</label><input type="number" id="ap_tax" class="form-input" step="0.01" placeholder="0.00"></div>
    </div>
    <div class="form-row"><div><label class="form-label">Notes</label><textarea id="ap_notes" class="form-input" rows="2"></textarea></div></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('apModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveApBill()">Create Bill</button>
    </div>
  </div>
</div>

<!-- AP Payment Modal -->
<div id="apPayModal" class="modal-overlay">
  <div class="modal-box">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px">Record Supplier Payment</h3>
    <input type="hidden" id="app_bill_id">
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Supplier *</label>
        <select id="app_supplier" class="form-select">
          <option value="">Select supplier…</option>
          <?php foreach ($suppliers as $s): ?>
          <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['supplier_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div><label class="form-label">Payment Date</label><input type="date" id="app_date" class="form-input" value="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="form-row form-row-2">
      <div><label class="form-label">Amount</label><input type="number" id="app_amount" class="form-input" step="0.01" placeholder="0.00"></div>
      <div>
        <label class="form-label">Payment Method</label>
        <select id="app_method" class="form-select">
          <?php foreach ($paymentMethods as $pm): if (!$pm['is_active']) continue; ?>
          <option value="<?= $pm['code'] ?>"><?= htmlspecialchars($pm['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-row"><div><label class="form-label">Reference</label><input type="text" id="app_ref" class="form-input" placeholder="Payment reference"></div></div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('apPayModal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveApPayment()">Record Payment</button>
    </div>
  </div>
</div>

<!-- Payment Method Modal -->
<div id="pmModal" class="modal-overlay">
  <div class="modal-box">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px" id="pmModalTitle">Add Payment Method</h3>
    <input type="hidden" id="pm_id">
    <div class="form-row form-row-2">
      <div><label class="form-label">Name *</label><input type="text" id="pm_name" class="form-input" placeholder="e.g. MTN Mobile Money"></div>
      <div><label class="form-label">Icon (emoji)</label><input type="text" id="pm_icon" class="form-input" value="💵" style="font-size:20px"></div>
    </div>
    <div class="form-row">
      <div><label class="form-label">Bank / Mobile Money Instructions</label>
        <textarea id="pm_instructions" class="form-input" rows="4" placeholder="Enter bank details, account numbers, or mobile money instructions shown to customers at checkout…"></textarea>
      </div>
    </div>
    <div class="form-row form-row-2">
      <div>
        <label class="form-label">Status</label>
        <select id="pm_active" class="form-select">
          <option value="1">Active</option>
          <option value="0">Inactive</option>
        </select>
      </div>
    </div>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('pmModal')">Cancel</button>
      <button class="btn btn-primary" onclick="savePm()">Save</button>
    </div>
  </div>
</div>

<!-- JE Lines viewer -->
<div id="jeLinesModal" class="modal-overlay">
  <div class="modal-box" style="max-width:680px">
    <h3 style="font-size:17px;font-weight:800;margin-bottom:16px" id="jeLinesTitle">Journal Entry Lines</h3>
    <div id="jeLinesContent"></div>
    <div style="text-align:right;margin-top:16px">
      <button class="btn btn-ghost" onclick="closeModal('jeLinesModal')">Close</button>
    </div>
  </div>
</div>

<script>
const SYM = '<?= $sym ?>';
const COA = <?= json_encode(array_values($coaAll)) ?>;

// ── Tab switching ────────────────────────────────────────────
function switchTab(name) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.nav-item').forEach(b => {
        b.classList.toggle('active', b.getAttribute('onclick')?.includes(`'${name}'`));
    });
    document.getElementById('tab-'+name)?.classList.add('active');
    history.replaceState(null,'','?tab='+name);
}

// ── Modal helpers ────────────────────────────────────────────
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.remove('show'); });
});

// ── Date filter ──────────────────────────────────────────────
function applyDateFilter() {
    const from = document.getElementById('dash_from').value;
    const to   = document.getElementById('dash_to').value;
    window.location.href = `?tab=<?= $tab ?>&from=${from}&to=${to}`;
}

// ── COA ──────────────────────────────────────────────────────
function openCoaModal() {
    document.getElementById('coaModalTitle').textContent = 'New Account';
    ['coa_id','coa_code','coa_name','coa_subtype','coa_desc'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('coa_type').value = 'asset';
    document.getElementById('coa_opening').value = '0';
    openModal('coaModal');
}
function editCoa(a) {
    document.getElementById('coaModalTitle').textContent = 'Edit Account';
    document.getElementById('coa_id').value       = a.id;
    document.getElementById('coa_code').value     = a.code;
    document.getElementById('coa_name').value     = a.name;
    document.getElementById('coa_type').value     = a.type;
    document.getElementById('coa_subtype').value  = a.sub_type||'';
    document.getElementById('coa_opening').value  = a.opening_balance||0;
    document.getElementById('coa_desc').value     = a.description||'';
    openModal('coaModal');
}
async function saveCoa() {
    const fd = new FormData();
    fd.append('action','save_coa');
    ['id','code','name','type','subtype','opening','desc'].forEach(f => {
        const el = document.getElementById('coa_'+f);
        if(el) fd.append(f==='subtype'?'sub_type':f==='opening'?'opening_balance':f==='desc'?'description':f, el.value);
    });
    const r = await fetch('', {method:'POST',body:fd});
    const d = await r.json();
    if(d.ok) { showToast('Account saved ✓','success'); closeModal('coaModal'); location.reload(); }
    else showToast(d.msg||'Error','error');
}
async function deleteCoa(id) {
    if(!confirm('Delete this account?')) return;
    const fd = new FormData(); fd.append('action','delete_coa'); fd.append('id',id);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Deleted','success'); location.reload(); }
    else showToast(d.msg||'Cannot delete','error');
}

// ── Journal Entry ────────────────────────────────────────────
let jeLines = [];
function openJeModal() {
    document.getElementById('jeForm').style.display = 'block';
    document.getElementById('jeForm').scrollIntoView({behavior:'smooth'});
    jeLines = [];
    addJeLines(2);
}
function closeJeForm() { document.getElementById('jeForm').style.display = 'none'; }
function addJeLine() {
    jeLines.push({account_id:'',description:'',debit:0,credit:0});
    renderJeLines();
}
function addJeLines(n) { for(let i=0;i<n;i++) addJeLine(); }
function renderJeLines() {
    const body = document.getElementById('jeLinesBody');
    const coaOpts = COA.filter(a=>a.is_active).map(a=>`<option value="${a.id}">${a.code} — ${a.name}</option>`).join('');
    body.innerHTML = jeLines.map((l,i) => `
        <div class="je-line">
          <select class="form-select" onchange="jeUpdate(${i},'account_id',this.value)" style="font-size:12px">
            <option value="">Select account…</option>${coaOpts}
          </select>
          <input class="form-input" placeholder="Description" value="${l.description}" oninput="jeUpdate(${i},'description',this.value)" style="font-size:12px">
          <input type="number" class="form-input" placeholder="0.00" value="${l.debit||''}" oninput="jeUpdate(${i},'debit',parseFloat(this.value)||0)" step="0.01" style="font-family:var(--mono);font-size:12px">
          <input type="number" class="form-input" placeholder="0.00" value="${l.credit||''}" oninput="jeUpdate(${i},'credit',parseFloat(this.value)||0)" step="0.01" style="font-family:var(--mono);font-size:12px">
          <button onclick="removeJeLine(${i})" style="background:none;border:none;cursor:pointer;color:var(--muted);font-size:18px">×</button>
        </div>`).join('');
    updateJeTotals();
}
function jeUpdate(i, field, val) { jeLines[i][field] = val; updateJeTotals(); }
function removeJeLine(i) { jeLines.splice(i,1); renderJeLines(); }
function updateJeTotals() {
    const totD = jeLines.reduce((s,l)=>s+(parseFloat(l.debit)||0),0);
    const totC = jeLines.reduce((s,l)=>s+(parseFloat(l.credit)||0),0);
    const balanced = Math.abs(totD - totC) < 0.01;
    document.getElementById('jeTotalD').textContent = totD.toFixed(2);
    document.getElementById('jeTotalC').textContent = totC.toFixed(2);
    document.getElementById('jeTotalD').className = balanced ? 'je-balanced' : 'je-unbalanced';
    document.getElementById('jeTotalC').className = balanced ? 'je-balanced' : 'je-unbalanced';
    document.getElementById('jeBalanceStatus').textContent = balanced ? '✓ Balanced' : '⚠ Unbalanced';
    document.getElementById('jeBalanceStatus').className = balanced ? 'je-balanced' : 'je-unbalanced';
}
async function submitJournal() {
    const valid = jeLines.every(l => l.account_id);
    if (!valid) { showToast('All lines need an account','error'); return; }
    const fd = new FormData();
    fd.append('action','post_journal');
    fd.append('journal_date', document.getElementById('je_date').value);
    fd.append('type', document.getElementById('je_type').value);
    fd.append('description', document.getElementById('je_desc').value||'Manual Journal');
    fd.append('lines', JSON.stringify(jeLines));
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Journal posted: '+d.journal_no,'success'); closeJeForm(); location.reload(); }
    else showToast(d.msg||'Error','error');
}
async function reverseJournal(id, jno) {
    if(!confirm(`Reverse ${jno}? This will create an equal and opposite entry.`)) return;
    const fd = new FormData(); fd.append('action','reverse_journal'); fd.append('id',id);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Reversed: '+d.journal_no,'success'); location.reload(); }
    else showToast(d.msg,'error');
}
async function viewJeLines(id) {
    const r = await fetch(`?action=get_je_lines&id=${id}`);
    // Simple fetch of lines via inline data
    document.getElementById('jeLinesTitle').textContent = 'Journal Lines #'+id;
    document.getElementById('jeLinesContent').innerHTML = '<div style="color:var(--muted);padding:16px">Loading…</div>';
    openModal('jeLinesModal');
    // In production you'd have a separate AJAX endpoint; here we show what we have
    document.getElementById('jeLinesContent').innerHTML = `<p style="color:var(--muted);font-size:13px">Journal entry ID: ${id}. View in full journal report for complete ledger view.</p>`;
}

// ── AR ───────────────────────────────────────────────────────
function openArModal() { openModal('arModal'); }
function openArReceiptModal(invId='',custId='',amt='') {
    document.getElementById('arr_invoice_id').value = invId;
    document.getElementById('arr_customer').value  = custId;
    document.getElementById('arr_amount').value    = amt;
    openModal('arReceiptModal');
}
async function saveArInvoice() {
    const fd = new FormData();
    fd.append('action','create_ar_invoice');
    ['customer_id','invoice_date','due_date','total_amount','subtotal','tax_amount','notes'].forEach((f,_i)=>{
        const el = document.getElementById('ar_' + (f==='customer_id'?'customer':f==='invoice_date'?'date':f==='due_date'?'due':f==='total_amount'?'total':f==='subtotal'?'sub':f==='tax_amount'?'tax':'notes'));
        if(el) fd.append(f, el.value||'0');
    });
    fd.set('customer_id', document.getElementById('ar_customer').value);
    fd.set('invoice_date', document.getElementById('ar_date').value);
    fd.set('due_date', document.getElementById('ar_due').value);
    fd.set('subtotal', document.getElementById('ar_sub').value||'0');
    fd.set('tax_amount', document.getElementById('ar_tax').value||'0');
    fd.set('total_amount', document.getElementById('ar_total').value||'0');
    fd.set('notes', document.getElementById('ar_notes').value||'');
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Invoice '+d.invoice_no+' created','success'); closeModal('arModal'); location.reload(); }
    else showToast(d.msg,'error');
}
async function saveArReceipt() {
    const fd = new FormData();
    fd.append('action','record_ar_receipt');
    fd.append('customer_id',document.getElementById('arr_customer').value);
    fd.append('receipt_date',document.getElementById('arr_date').value);
    fd.append('amount',document.getElementById('arr_amount').value);
    fd.append('payment_method',document.getElementById('arr_method').value);
    fd.append('reference',document.getElementById('arr_ref').value);
    fd.append('invoice_id',document.getElementById('arr_invoice_id').value);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Receipt recorded: '+d.receipt_no,'success'); closeModal('arReceiptModal'); location.reload(); }
    else showToast(d.msg,'error');
}

// ── AP ───────────────────────────────────────────────────────
function openApModal() { openModal('apModal'); }
function openApPayModal(billId='',suppId='',amt='') {
    document.getElementById('app_bill_id').value   = billId;
    document.getElementById('app_supplier').value  = suppId;
    document.getElementById('app_amount').value    = amt;
    openModal('apPayModal');
}
async function saveApBill() {
    const fd = new FormData();
    fd.append('action','create_ap_bill');
    fd.append('supplier_id',document.getElementById('ap_supplier').value);
    fd.append('bill_date',document.getElementById('ap_date').value);
    fd.append('due_date',document.getElementById('ap_due').value);
    fd.append('subtotal',document.getElementById('ap_sub').value||'0');
    fd.append('tax_amount',document.getElementById('ap_tax').value||'0');
    fd.append('total_amount',document.getElementById('ap_total').value||'0');
    fd.append('notes',document.getElementById('ap_notes').value);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Bill '+d.bill_no+' created','success'); closeModal('apModal'); location.reload(); }
    else showToast(d.msg,'error');
}
async function saveApPayment() {
    const fd = new FormData();
    fd.append('action','record_ap_payment');
    fd.append('supplier_id',document.getElementById('app_supplier').value);
    fd.append('payment_date',document.getElementById('app_date').value);
    fd.append('amount',document.getElementById('app_amount').value);
    fd.append('payment_method',document.getElementById('app_method').value);
    fd.append('reference',document.getElementById('app_ref').value);
    fd.append('bill_id',document.getElementById('app_bill_id').value);
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Payment recorded: '+d.payment_no,'success'); closeModal('apPayModal'); location.reload(); }
    else showToast(d.msg,'error');
}

// ── Payment Methods ──────────────────────────────────────────
function openPmModal() {
    document.getElementById('pmModalTitle').textContent = 'Add Payment Method';
    ['pm_id','pm_name','pm_instructions'].forEach(id => document.getElementById(id).value='');
    document.getElementById('pm_icon').value = '💵';
    document.getElementById('pm_active').value = '1';
    openModal('pmModal');
}
function editPm(pm) {
    document.getElementById('pmModalTitle').textContent = 'Edit: '+pm.name;
    document.getElementById('pm_id').value           = pm.id;
    document.getElementById('pm_name').value         = pm.name;
    document.getElementById('pm_icon').value         = pm.icon||'💵';
    document.getElementById('pm_instructions').value = pm.instructions||'';
    document.getElementById('pm_active').value       = pm.is_active;
    openModal('pmModal');
}
async function savePm() {
    const fd = new FormData();
    fd.append('action','save_payment_method');
    ['id','name','icon','instructions','active'].forEach(f=>{
        const el = document.getElementById('pm_'+f);
        if(el) fd.append(f==='active'?'is_active':f, el.value);
    });
    const d = await (await fetch('',{method:'POST',body:fd})).json();
    if(d.ok) { showToast('Saved','success'); closeModal('pmModal'); location.reload(); }
    else showToast(d.msg,'error');
}

// ── Keyboard shortcut: Escape ────────────────────────────────
document.addEventListener('keydown', e => {
    if(e.key==='Escape') document.querySelectorAll('.modal-overlay.show').forEach(m=>m.classList.remove('show'));
});
</script>
</body>
</html>
