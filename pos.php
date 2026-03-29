<?php
/**
 * QuickPOS – Point of Sale (Redesigned v2)
 */
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';
require_once 'includes/class.User.php';
require_once 'includes/class.Product.php';
require_once 'includes/class.Sale.php';

check_login();
check_role(['admin', 'cashier']);

global $pdo;
$productModel = new Product($pdo);
$saleModel    = new Sale($pdo);
$userModel    = new User($pdo);
$saleModel->initializeDatabase();

// Force FETCH_ASSOC so json_encode doesn't get duplicate numeric keys
$rawProducts = $productModel->getAllActiveProducts();
$products = [];
foreach ($rawProducts as $row) {
    $products[] = array_filter($row, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
}

$rawCategories = $productModel->getAllCategories();
$categories = [];
foreach ($rawCategories as $row) {
    $categories[] = array_filter($row, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
}

$taxRate   = (float)($saleModel->getSetting('tax_rate') ?? 0.00);
$storeName = htmlspecialchars($saleModel->getSetting('store_name') ?? 'QuickPOS');

// Multi-currency
try {
    $cfgStmt = $pdo->query("SELECT base_currency, secondary_currency, currency, currency_symbol FROM Configuration WHERE id = 1");
    $cfg = $cfgStmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (\PDOException $e) { $cfg = []; }

$settingSymbol           = $saleModel->getSetting('currency_symbol') ?? null;
$baseCurrencyCode        = $cfg['base_currency']      ?? 'USD';
$secondaryCurrencyCode   = $cfg['secondary_currency'] ?? ($cfg['currency'] ?? 'ZMW');
$secondaryCurrencySymbol = $settingSymbol ?? ($cfg['currency_symbol'] ?? 'K');
$baseCurrencySymbol      = ($baseCurrencyCode === 'USD') ? '$' : $secondaryCurrencySymbol;

$fxRate = 1.0;
try {
    $rateStmt = $pdo->prepare("SELECT rate FROM fx_rates WHERE base_currency=? AND counter_currency=? ORDER BY fetched_at DESC LIMIT 1");
    $rateStmt->execute([$baseCurrencyCode, $secondaryCurrencyCode]);
    $r = $rateStmt->fetchColumn();
    if ($r !== false && (float)$r > 0) $fxRate = (float)$r;
} catch (\PDOException $e) {}

$currentUserId   = $_SESSION['user_id'] ?? null;
$currentUser     = $currentUserId ? $userModel->getUserById($currentUserId) : null;
$currentUserName = $currentUser ? htmlspecialchars($currentUser['firstname'].' '.$currentUser['lastname']) : 'Cashier';

$ajaxBase = 'cashier/ajax';

// Fetch payment methods from DB (with fallback)
try {
    $pmStmt = $pdo->query("SELECT code,name,icon,instructions FROM payment_methods WHERE is_active=1 ORDER BY sort_order,id");
    $paymentMethodsDB = $pmStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $paymentMethodsDB = []; }
if (empty($paymentMethodsDB)) {
    $paymentMethodsDB = [
        ['code'=>'cash',         'name'=>'Cash',         'icon'=>'💵','instructions'=>''],
        ['code'=>'mobile_money', 'name'=>'Mobile Money', 'icon'=>'📱','instructions'=>''],
        ['code'=>'card',         'name'=>'Card/Swipe',   'icon'=>'💳','instructions'=>''],
    ];
}
$paymentMethodsJson = json_encode($paymentMethodsDB, JSON_UNESCAPED_UNICODE);

$productsJson   = json_encode(array_values($products),   JSON_UNESCAPED_UNICODE);
$categoriesJson = json_encode(array_values($categories), JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= $storeName ?> – POS</title>
<script src="assets/js/theme.js"></script>
<link  rel="stylesheet" href="assets/css/themes.css">
<script src="assets/js/offline-sync.js" defer></script>
<style>
/* ═══════════════════════════════════════════════
   QuickPOS — Single clean style block
   Font: system-ui (no Google Fonts dependency)
   All colours use CSS vars from themes.css
═══════════════════════════════════════════════ */

/* ── Base ──────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; }
body {
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
  background: var(--bg);
  color: var(--text);
  overflow: hidden;
  font-size: 15px;
  line-height: 1.4;
  transition: background .25s, color .25s;
}
@media(max-width:900px){ body { overflow: auto; } }

/* ── Layout shell ───────────────────────────── */
.pos-shell {
  display: grid;
  grid-template-columns: 1fr 360px;
  height: 100vh;
}
@media(max-width:900px){
  .pos-shell { grid-template-columns: 1fr; height: auto; }
  .sidebar { order: -1; }
}

/* ── Left panel ─────────────────────────────── */
.panel-left {
  display: flex;
  flex-direction: column;
  height: 100vh;
  overflow: hidden;
  padding: 12px 10px 12px 14px;
  gap: 9px;
}
@media(max-width:900px){ .panel-left { height: auto; overflow: visible; } }

/* ── Header ──────────────────────────────────── */
.pos-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-shrink: 0;
}
.brand { font-size: 20px; font-weight: 800; color: var(--accent); letter-spacing: -.5px; }
.brand span { color: var(--accent2); }
.cashier-badge {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 7px;
  padding: 4px 10px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

/* ── Search row ──────────────────────────────── */
.search-row { display: flex; gap: 8px; flex-shrink: 0; position: relative; }
.sw { position: relative; flex: 1; }
.sw input {
  width: 100%;
  background: var(--card);
  border: 1.5px solid var(--border);
  border-radius: var(--radius);
  color: var(--text);
  padding: 11px 14px 11px 38px;
  font-size: 15px;
  outline: none;
  transition: border-color .2s;
}
.sw input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(108,143,255,.12); }
.sw input::placeholder { color: var(--muted); }
.sw .si {
  position: absolute; left: 12px; top: 50%;
  transform: translateY(-50%);
  color: var(--muted); pointer-events: none; font-size: 17px;
}
.cat-sel {
  background: var(--card);
  border: 1.5px solid var(--border);
  border-radius: var(--radius);
  color: var(--text);
  padding: 11px 12px;
  font-size: 14px;
  outline: none;
  cursor: pointer;
  min-width: 130px;
}
.cat-sel:focus { border-color: var(--accent); }
option { background: var(--card); color: var(--text); }

/* ── Search dropdown ─────────────────────────── */
.search-dropdown {
  position: absolute;
  top: calc(100% + 4px);
  left: 0;
  right: 144px;
  background: var(--surface);
  border: 1.5px solid var(--accent);
  border-radius: var(--radius);
  z-index: 300;
  max-height: 300px;
  overflow-y: auto;
  box-shadow: 0 10px 40px var(--shadow);
  display: none;
}
.search-dropdown.show { display: block; }
.sd-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 16px;
  cursor: pointer;
  border-bottom: 1px solid var(--border);
  transition: background .1s;
  gap: 10px;
  outline: none;          /* we draw our own focus ring */
}
.sd-item:last-child { border-bottom: none; }
.sd-item:hover,
.sd-item:focus,
.sd-item.sd-active {
  background: color-mix(in srgb, var(--accent) 12%, var(--card));
  border-left: 3px solid var(--accent);
  padding-left: 13px;     /* compensate for 3px left border */
}
.sd-item .sdi-name  { font-size: 14px; font-weight: 700; color: var(--text); flex: 1; line-height: 1.3; }
.sd-item .sdi-sku   { font-size: 11px; color: var(--muted); margin-top: 2px; }
.sd-item .sdi-price { font-size: 15px; font-weight: 800; color: var(--accent2); white-space: nowrap; }
.sd-item .sdi-stock { font-size: 11px; text-align: right; margin-top: 2px; }
.sd-item .sdi-stock.oos  { color: var(--danger); }
.sd-item .sdi-stock.low  { color: var(--warning); }
.sd-item .sdi-stock.ok   { color: var(--success); }
.sd-no-results { padding: 16px; text-align: center; color: var(--muted); font-size: 14px; }
.search-dropdown::-webkit-scrollbar { width: 4px; }
.search-dropdown::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }

/* ── Quick Select row ───────────────────────── */
.quick-row-wrap { flex-shrink: 0; }
.quick-row-lbl {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .07em;
  color: var(--muted);
  margin-bottom: 6px;
}
.quick-row {
  display: flex;
  gap: 7px;
  overflow-x: auto;
  padding-bottom: 4px;
  scrollbar-width: none;
}
.quick-row::-webkit-scrollbar { display: none; }
.qp-btn {
  flex-shrink: 0;
  background: var(--card);
  border: 1.5px solid var(--border);
  border-radius: 10px;
  padding: 8px 11px;
  cursor: pointer;
  transition: all .15s;
  text-align: center;
  min-width: 90px;
  max-width: 120px;
  -webkit-tap-highlight-color: transparent;
}
.qp-btn:hover  { border-color: var(--accent); transform: translateY(-1px); box-shadow: 0 4px 12px var(--shadow-sm); }
.qp-btn:active { transform: scale(.95); }
/* Product name on quick card — READABLE */
.qp-btn .qpn {
  font-size: 13px;
  font-weight: 700;
  color: var(--text);
  line-height: 1.35;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  margin-bottom: 3px;
}
/* Price on quick card */
.qp-btn .qpp {
  font-size: 14px;
  font-weight: 800;
  color: var(--accent2);
}

/* ── Section label ───────────────────────────── */
.sec-lbl {
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .07em;
  color: var(--muted);
}

/* ── Cart ────────────────────────────────────── */
.cart-sect { flex: 1; display: flex; flex-direction: column; min-height: 0; gap: 6px; }
.cart-hdr {
  display: grid;
  grid-template-columns: 1fr 90px 92px 86px 30px;
  gap: 4px;
  padding: 7px 12px;
  background: var(--surface);
  border-radius: 8px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .06em;
  color: var(--muted);
  flex-shrink: 0;
}
.cart-body {
  flex: 1;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.cart-body::-webkit-scrollbar { width: 3px; }
.cart-body::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }
.c-empty {
  text-align: center;
  padding: 40px 0;
  color: var(--muted);
  font-size: 14px;
}
.c-empty .icon { font-size: 38px; margin-bottom: 10px; opacity: .25; display: block; }
.crow {
  display: grid;
  grid-template-columns: 1fr 90px 92px 86px 30px;
  gap: 4px;
  padding: 9px 12px;
  background: var(--card);
  border-radius: 9px;
  align-items: center;
  border: 1px solid var(--border);
}
.crow:hover { background: color-mix(in srgb, var(--accent) 4%, var(--card)); }
.crow .cn {
  font-size: 14px;
  font-weight: 600;
  color: var(--text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.crow .csk { font-size: 11px; color: var(--muted); }
.qw { display: flex; align-items: center; gap: 3px; }
.qb {
  width: 26px; height: 26px;
  border-radius: 6px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
  font-size: 16px;
  display: flex; align-items: center; justify-content: center;
}
.qb:hover { border-color: var(--accent); color: var(--accent); background: rgba(108,143,255,.08); }
.qi {
  width: 36px; height: 26px;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 6px;
  text-align: center;
  color: var(--text);
  font-size: 13px;
  outline: none;
}
.qi:focus { border-color: var(--accent); }
.cu { font-size: 12px; color: var(--muted); text-align: right; }
.ct { font-size: 14px; font-weight: 700; color: var(--text); text-align: right; }
.cdel {
  width: 26px; height: 26px;
  border-radius: 6px;
  border: none;
  background: none;
  color: var(--muted);
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  font-size: 17px;
}
.cdel:hover { color: var(--danger); background: rgba(255,92,106,.1); }

/* ── Right sidebar ────────────────────────────── */
.sidebar {
  background: var(--surface);
  border-left: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  height: 100vh;
  overflow-y: auto;
  padding: 14px;
  transition: background .25s, border-color .25s;
}
@media(max-width:900px){
  .sidebar { height: auto; border-left: none; border-bottom: 1px solid var(--border); }
}
.sidebar::-webkit-scrollbar { width: 3px; }

/* ── Customer search ──────────────────────────── */
.cl-lbl {
  font-size: 11px; font-weight: 700; text-transform: uppercase;
  letter-spacing: .07em; color: var(--muted); margin-bottom: 6px;
}
.cl-strip {
  background: var(--card);
  border: 1.5px solid var(--border);
  border-radius: var(--radius);
  padding: 9px 12px;
  margin-bottom: 12px;
  position: relative;
}
.cl-inp {
  width: 100%; background: transparent; border: none;
  color: var(--text); padding: 2px 0; font-size: 14px; outline: none;
}
.cl-inp::placeholder { color: var(--muted); }
.cl-sel { display: flex; align-items: center; gap: 8px; }
.cl-av {
  width: 30px; height: 30px; border-radius: 50%;
  background: var(--accent); color: #fff;
  font-size: 11px; font-weight: 800;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.cl-inf .nm { font-size: 14px; font-weight: 600; color: var(--text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cl-inf .ph { font-size: 12px; color: var(--muted); }
.cl-clr { background: none; border: none; color: var(--muted); cursor: pointer; font-size: 18px; }
.cl-clr:hover { color: var(--danger); }
.cl-dd {
  position: absolute; top: 100%; left: 0; right: 0; z-index: 200;
  background: var(--card); border: 1.5px solid var(--border);
  border-radius: var(--radius); margin-top: 3px;
  max-height: 200px; overflow-y: auto; display: none;
  box-shadow: 0 8px 32px var(--shadow);
}
.cl-dd.show { display: block; }
.di {
  padding: 9px 12px; cursor: pointer;
  display: flex; align-items: center; gap: 8px;
  border-bottom: 1px solid var(--border);
  transition: background .12s;
}
.di:last-child { border-bottom: none; }
.di:hover { background: var(--surface); }
.di .dav {
  width: 24px; height: 24px; border-radius: 50%;
  background: var(--accent); color: #fff;
  font-size: 10px; font-weight: 800;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.di .dn { font-size: 13px; font-weight: 600; color: var(--text); }
.di .dp { font-size: 11px; color: var(--muted); }
.d-add {
  padding: 9px 12px; cursor: pointer;
  color: var(--accent); font-size: 13px; font-weight: 600;
  display: flex; align-items: center; gap: 5px;
  border-top: 1px solid var(--border);
}
.d-add:hover { background: rgba(108,143,255,.08); }

/* ── Currency toggle ──────────────────────────── */
.cur-row { display: flex; gap: 6px; margin-bottom: 12px; }
.cur-btn {
  flex: 1; padding: 8px; border-radius: 8px;
  border: 1.5px solid var(--border);
  background: var(--card); color: var(--text);
  font-size: 12px; font-weight: 700;
  cursor: pointer; transition: all .2s; text-align: center;
}
.cur-btn.active {
  border-color: var(--accent2);
  color: var(--accent2);
  background: rgba(56,232,176,.1);
}

/* ── Totals block ─────────────────────────────── */
.tot-blk {
  background: var(--card); border: 1.5px solid var(--border);
  border-radius: var(--radius); padding: 12px; margin-bottom: 12px;
}
.tr { display: flex; justify-content: space-between; align-items: baseline; padding: 4px 0; }
.tr .tl { font-size: 13px; color: var(--muted); }
.tr .tv { font-size: 14px; font-weight: 600; color: var(--text); }
.tr.tot { border-top: 1px solid var(--border); margin-top: 6px; padding-top: 10px; }
.tr.tot .tl { font-size: 14px; font-weight: 700; color: var(--text); }
.tr.tot .tv { font-size: 22px; font-weight: 800; color: var(--accent2); }
.ref { font-size: 11px; color: var(--muted); text-align: right; }

/* ── Payment method buttons ───────────────────── */
.pm-lbl {
  font-size: 11px; font-weight: 700; text-transform: uppercase;
  letter-spacing: .07em; color: var(--muted); margin-bottom: 6px;
}
.pm-row { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.pmb {
  flex: 1; min-width: 72px;
  padding: 8px 6px;
  border-radius: 9px;
  border: 1.5px solid var(--border);
  background: var(--card);
  color: var(--text);          /* ← was var(--muted) causing white-on-white */
  font-size: 12px; font-weight: 700;
  cursor: pointer; transition: all .18s; text-align: center;
  display: flex; flex-direction: column; align-items: center; gap: 3px;
}
.pmb .pi { font-size: 18px; }
.pmb:hover { border-color: var(--accent); background: rgba(108,143,255,.07); }
.pmb.active {
  border-color: var(--accent);
  color: var(--accent);
  background: rgba(108,143,255,.1);
  font-weight: 800;
}

/* ── Tender / numpad ──────────────────────────── */
.t-lbl {
  font-size: 11px; font-weight: 700; text-transform: uppercase;
  letter-spacing: .07em; color: var(--muted); margin-bottom: 6px;
}
.t-inp {
  width: 100%; background: var(--bg);
  border: 2px solid var(--border); border-radius: var(--radius);
  color: var(--text); padding: 12px;
  font-size: 22px; font-weight: 800;
  text-align: right; outline: none; transition: border-color .2s; margin-bottom: 8px;
}
.t-inp:focus { border-color: var(--accent); }
.qa-row { display: grid; grid-template-columns: repeat(4,1fr); gap: 5px; margin-bottom: 10px; }
.qab {
  padding: 7px 4px; border-radius: 7px;
  border: 1px solid var(--border);
  background: var(--card);
  color: var(--text);         /* ← explicit text colour */
  font-size: 11px; font-weight: 700;
  cursor: pointer; transition: all .12s; text-align: center;
}
.qab:hover, .qab:active { border-color: var(--accent2); color: var(--accent2); background: rgba(56,232,176,.07); }

.np { display: grid; grid-template-columns: repeat(3,1fr); gap: 5px; margin-bottom: 12px; }
.npb {
  padding: 13px; border-radius: 9px;
  border: 1px solid var(--border);
  background: var(--card);
  color: var(--text);         /* ← always readable */
  font-size: 17px; font-weight: 700;
  cursor: pointer; transition: background .1s, transform .1s; text-align: center;
  -webkit-tap-highlight-color: transparent; user-select: none;
}
.npb:hover  { background: color-mix(in srgb, var(--accent) 8%, var(--card)); }
.npb:active { transform: scale(.92); }
.npb.npc { color: var(--warning); border-color: rgba(255,181,71,.3); }
.npb.npb2 { color: var(--danger);  border-color: rgba(255,92,106,.3); }

/* ── Change display ───────────────────────────── */
.chg {
  display: flex; justify-content: space-between; align-items: center;
  background: var(--card); border: 1.5px solid var(--border);
  border-radius: var(--radius); padding: 10px 14px; margin-bottom: 12px;
}
.chg .cl2 { font-size: 13px; color: var(--muted); font-weight: 600; }
.chg .cv  { font-size: 20px; font-weight: 800; color: var(--accent2); }
.chg.short .cv { color: var(--danger); }
.chg.short { border-color: var(--danger); }

/* ── Action buttons ───────────────────────────── */
.act-row { display: grid; grid-template-columns: 1fr 2fr; gap: 8px; }
.btn {
  border: none; border-radius: var(--radius);
  padding: 13px 10px; font-size: 14px; font-weight: 700;
  cursor: pointer; transition: all .15s;
  display: flex; align-items: center; justify-content: center;
  gap: 5px; text-align: center;
}
.btn-x {
  background: rgba(255,92,106,.1);
  color: var(--danger);
  border: 1.5px solid rgba(255,92,106,.35);
}
.btn-x:hover { background: rgba(255,92,106,.2); }
.btn-ok {
  background: var(--accent);
  color: #fff;              /* ← always white text on blue */
  font-size: 15px;
}
.btn-ok:hover  { filter: brightness(1.1); }
.btn-ok:disabled {
  background: var(--border);
  color: var(--muted);
  cursor: not-allowed;
}

/* ── Payment instructions ─────────────────────── */
#pmInstructions {
  background: var(--card);
  border: 1.5px solid var(--accent2);
  border-radius: var(--radius);
  padding: 10px 12px;
  margin-bottom: 10px;
  font-size: 12px;
  color: var(--text);        /* ← readable */
  white-space: pre-wrap;
  line-height: 1.6;
}

/* ── Modal ────────────────────────────────────── */
.mo {
  display: none; position: fixed; inset: 0;
  background: rgba(0,0,0,.72); backdrop-filter: blur(5px);
  z-index: 500; align-items: center; justify-content: center; padding: 18px;
}
.mo.show { display: flex; }
.mb {
  background: var(--surface); border: 1px solid var(--border);
  border-radius: 16px; padding: 26px;
  width: 100%; max-width: 440px;
  box-shadow: 0 20px 60px var(--shadow);
}
.mt { font-size: 18px; font-weight: 800; color: var(--text); margin-bottom: 8px; }
.mm { font-size: 14px; color: var(--muted); margin-bottom: 16px; line-height: 1.6; }
.ma { display: flex; gap: 8px; justify-content: flex-end; }
.mbtn {
  padding: 9px 20px; border-radius: 8px; border: none;
  font-size: 13px; font-weight: 700; cursor: pointer;
}
.mok { background: var(--accent); color: #fff; }
.mno { background: var(--surface2,var(--card)); color: var(--text); border: 1px solid var(--border); }
.finp {
  width: 100%; background: var(--card);
  border: 1.5px solid var(--border); border-radius: 8px;
  color: var(--text); padding: 9px 12px; font-size: 14px; outline: none;
}
.finp:focus { border-color: var(--accent); }
.finp::placeholder { color: var(--muted); }

/* ── Sync badge ───────────────────────────────── */
.sync-badge {
  position: fixed; top: 10px; left: 50%; transform: translateX(-50%);
  background: var(--warning); color: #000;
  padding: 5px 14px; border-radius: 99px;
  font-size: 11px; font-weight: 700; display: none; z-index: 300; white-space: nowrap;
}

/* ── Theme toggle inline ──────────────────────── */
.theme-toggle-row {
  display: flex; align-items: center; gap: 2px;
  background: var(--card); border: 1px solid var(--border);
  border-radius: 99px; padding: 3px 4px;
}
.theme-toggle-row button {
  background: none; border: none; cursor: pointer;
  padding: 3px 7px; border-radius: 99px; font-size: 13px;
  transition: background .12s;
}
.theme-toggle-row button:hover { background: var(--surface); }

/* ── Scrollbar ────────────────────────────────── */
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-track { background: transparent; }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }

/* ── Light theme surface shadows ─────────────── */
[data-theme="light"] .crow     { box-shadow: 0 1px 4px rgba(0,0,0,.06); }
[data-theme="light"] .sidebar  { box-shadow: -4px 0 20px rgba(0,0,0,.07); }
[data-theme="light"] .tot-blk  { box-shadow: 0 2px 12px rgba(0,0,0,.05); }
[data-theme="light"] .npb      { box-shadow: 0 1px 3px rgba(0,0,0,.08); }

/* ── Glass theme extras ───────────────────────── */
[data-theme="glass"] .sidebar     { backdrop-filter: blur(24px); }
[data-theme="glass"] .qp-btn      { backdrop-filter: blur(10px); }
[data-theme="glass"] .npb:active  { transform: scale(.90); }
</style>
</head>
<body>
<div id="syncBadge" class="sync-badge"></div>

<div class="pos-shell">

  <!-- ════ LEFT: Search + Quick Row + Cart (BIG) ════ -->
  <div class="panel-left">

    <!-- Header -->
    <header class="pos-header">
      <div style="display:flex;align-items:center;gap:8px">
        <div class="brand">Quick<span>POS</span></div>
        <a href="cashier/index.php" style="font-size:11px;color:var(--muted);text-decoration:none;background:var(--card);border:1px solid var(--border);border-radius:6px;padding:3px 9px">← Back</a>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <div style="display:flex;align-items:center;gap:2px;background:var(--card);border:1px solid var(--border);border-radius:99px;padding:3px 4px">
          <button data-theme-btn="dark"  style="background:none;border:none;cursor:pointer;padding:2px 6px;border-radius:99px;font-size:12px" title="Dark">🌙</button>
          <button data-theme-btn="light" style="background:none;border:none;cursor:pointer;padding:2px 6px;border-radius:99px;font-size:12px" title="Light">☀️</button>
          <button data-theme-btn="glass" style="background:none;border:none;cursor:pointer;padding:2px 6px;border-radius:99px;font-size:12px" title="Glass">✨</button>
        </div>
        <span class="cashier-badge">👤 <?= $currentUserName ?></span>
        <span id="clk" style="font-family:var(--mono);font-size:11px;color:var(--muted)"></span>
      </div>
    </header>

    <!-- Search row with live dropdown -->
    <div class="search-row" id="searchRow">
      <div class="sw">
        <span class="si">⌕</span>
        <input type="text" id="productSearch" placeholder="Search product name or SKU… (F1)" autocomplete="off" inputmode="search">
        <!-- Dropdown search results -->
        <div id="searchDropdown" class="search-dropdown"></div>
      </div>
      <select id="categoryFilter" class="cat-sel">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= htmlspecialchars($cat['category_name'] ?? '') ?>"><?= htmlspecialchars($cat['category_name'] ?? '') ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Quick-select products row (top-8 or most recently added) -->
    <div class="quick-row-wrap">
      <div class="quick-row-lbl">⚡ Quick Select</div>
      <div class="quick-row" id="quickRow"></div>
    </div>

    <!-- Cart — takes all remaining space -->
    <div class="cart-sect">
      <div class="sec-lbl" style="display:flex;align-items:center;justify-content:space-between">
        <span>🛒 Cart <span id="cartCnt" style="color:var(--accent);font-family:var(--mono)"></span></span>
        <span id="cartTotal2" style="font-family:var(--mono);font-size:12px;color:var(--muted)"></span>
      </div>
      <div class="cart-hdr">
        <span>Item</span><span style="text-align:center">Qty</span><span style="text-align:right">Unit</span><span style="text-align:right">Total</span><span></span>
      </div>
      <div id="cartBody" class="cart-body">
        <div class="c-empty"><div class="icon">🛒</div>Search or click Quick Select above to add items</div>
      </div>
    </div>

  </div>

  <!-- ════ RIGHT: Payment Sidebar ════ -->
  <aside class="sidebar">

    <!-- Customer -->
    <div class="cl-lbl">Customer (optional)</div>
    <div class="cl-strip" id="clStrip">
      <div id="clSearchWrap">
        <input type="text" id="clSearch" class="cl-inp" placeholder="Search name or phone…" autocomplete="off">
      </div>
      <div id="clDd" class="cl-dd"></div>
      <div id="clChosen" style="display:none">
        <div class="cl-sel">
          <div class="cl-av" id="clAv"></div>
          <div class="cl-inf">
            <div class="nm" id="clNm"></div>
            <div class="ph" id="clPh"></div>
          </div>
          <button class="cl-clr" id="clClear">×</button>
        </div>
      </div>
    </div>

    <!-- Currency toggle -->
    <div class="cur-row">
      <button class="cur-btn active" id="curS" onclick="setCur('sec')"><?= htmlspecialchars($secondaryCurrencyCode) ?> (<?= htmlspecialchars($secondaryCurrencySymbol) ?>)</button>
      <button class="cur-btn" id="curB" onclick="setCur('base')"><?= htmlspecialchars($baseCurrencyCode) ?> (<?= htmlspecialchars($baseCurrencySymbol) ?>)</button>
    </div>

    <!-- Totals -->
    <div class="tot-blk">
      <div class="tr"><span class="tl">Subtotal</span><span class="tv" id="dSub">—</span></div>
      <div class="tr"><span class="tl">Tax (<?= number_format($taxRate*100,2) ?>%)</span><span class="tv" id="dTax">—</span></div>
      <div class="tr tot">
        <span class="tl">TOTAL</span>
        <div>
          <div class="tv" id="dTot">—</div>
          <div class="ref" id="dRef"></div>
        </div>
      </div>
    </div>

    <!-- Payment method -->
    <div class="pm-lbl">Payment Method</div>
    <div class="pm-row" id="pmRow">
      <?php foreach ($paymentMethodsDB as $i => $pm): ?>
      <button class="pmb <?= $i===0?'active':'' ?>" data-pm="<?= htmlspecialchars($pm['code']) ?>"
              data-instructions="<?= htmlspecialchars($pm['instructions']??'') ?>">
        <span class="pi"><?= $pm['icon'] ?></span><?= htmlspecialchars($pm['name']) ?>
      </button>
      <?php endforeach; ?>
    </div>
    <div id="pmInstructions" style="display:none;background:var(--card);border:1.5px solid var(--accent2);border-radius:var(--radius);padding:9px 12px;margin-bottom:9px;font-size:11px;color:var(--text2);white-space:pre-wrap;line-height:1.5"></div>

    <!-- Tender -->
    <div class="t-lbl">Amount Tendered <span id="tCurLbl" style="color:var(--accent2);font-family:var(--mono)"></span></div>
    <input type="tel" id="tenderInp" class="t-inp" placeholder="0.00" inputmode="decimal" autocomplete="off">

    <!-- Quick amounts -->
    <div class="qa-row" id="qaRow"></div>

    <!-- Numpad -->
    <div class="np">
      <button class="npb" data-k="7">7</button>
      <button class="npb" data-k="8">8</button>
      <button class="npb" data-k="9">9</button>
      <button class="npb" data-k="4">4</button>
      <button class="npb" data-k="5">5</button>
      <button class="npb" data-k="6">6</button>
      <button class="npb" data-k="1">1</button>
      <button class="npb" data-k="2">2</button>
      <button class="npb" data-k="3">3</button>
      <button class="npb npc" data-k="clear">CLR</button>
      <button class="npb" data-k="0">0</button>
      <button class="npb npb2" data-k="back">⌫</button>
    </div>

    <!-- Change -->
    <div class="chg" id="chgBar">
      <span class="cl2">Change Due</span>
      <span class="cv" id="dChg">—</span>
    </div>

    <!-- Actions -->
    <div class="act-row">
      <button class="btn btn-x" id="cancelBtn">✕ Cancel<br><small style="font-weight:400;font-size:9px">F10</small></button>
      <button class="btn btn-ok" id="completeBtn" disabled>✓ Complete Sale<br><small style="font-weight:400;font-size:9px">F9</small></button>
    </div>

    <div style="text-align:center;margin-top:8px;font-size:10px;color:var(--muted)">
      <a href="logout.php" style="color:var(--muted);text-decoration:none">Logout</a>
      &nbsp;·&nbsp; F1 Search &nbsp;·&nbsp; F8 Tender &nbsp;·&nbsp; F9 Complete
    </div>

  </aside>
</div>

<!-- Modal -->
<div id="modal" class="mo">
  <div class="mb">
    <div class="mt" id="mTitle"></div>
    <div class="mm" id="mMsg"></div>
    <div class="ma">
      <button class="mbtn mno" id="mNo" style="display:none">Cancel</button>
      <button class="mbtn mok" id="mOk">OK</button>
    </div>
  </div>
</div>
<script>
// ═══════════════════════════════════════════════
// DATA  (PHP → JS)
// ═══════════════════════════════════════════════
const PRODS  = <?= $productsJson ?>;
const TAX    = <?= $taxRate ?>;
const BASE_CODE = '<?= $baseCurrencyCode ?>';
const SEC_CODE  = '<?= $secondaryCurrencyCode ?>';
const BASE_SYM  = '<?= $baseCurrencySymbol ?>';
const SEC_SYM   = '<?= htmlspecialchars($secondaryCurrencySymbol) ?>';
const FX        = <?= $fxRate ?>;
const CASHIER   = '<?= $currentUserName ?>';
const STORE     = '<?= $storeName ?>';
const AJAX_BASE = '<?= $ajaxBase ?>';
const PAYMENT_METHODS = <?= $paymentMethodsJson ?>;

console.log('Products loaded:', PRODS.length, PRODS[0] || 'EMPTY');

// ═══════════════════════════════════════════════
// THEME TOGGLE — handled by assets/js/theme.js
// ThemeEngine.cycle() / ThemeEngine.set(theme)
// ═══════════════════════════════════════════════

// ═══════════════════════════════════════════════
// STATE
// ═══════════════════════════════════════════════
let cart = [], cur = 'sec', pm = 'cash', client = null, npStr = '';
let sub = 0, tax = 0, tot = 0, chg = 0;

// ═══════════════════════════════════════════════
// CURRENCY
// ═══════════════════════════════════════════════
const sym  = () => cur === 'sec' ? SEC_SYM : BASE_SYM;
const disp = (s) => cur === 'base' && FX > 0 ? s / FX : s;
const fmt  = (s) => sym() + disp(s).toFixed(2);

function setCur(mode) {
    cur = mode;
    document.getElementById('curS').classList.toggle('active', mode === 'sec');
    document.getElementById('curB').classList.toggle('active', mode === 'base');
    document.getElementById('tCurLbl').textContent = mode === 'sec' ? SEC_CODE : BASE_CODE;
    renderProds();
    renderCart();
}

// ═══════════════════════════════════════════════
// PRODUCT HELPERS
// ═══════════════════════════════════════════════
function prodPrice(p) {
    const usd = parseFloat(p.price_usd);
    if (!isNaN(usd) && usd > 0 && FX > 0) return usd * FX;
    return parseFloat(p.selling_price || p.price || p.unit_price || 0) || 0;
}
function prodName(p) {
    return String(p.item_name || p.product_name || p.name || p.sku || '?');
}
function filtered() {
    const q   = (document.getElementById('productSearch').value || '').toLowerCase().trim();
    const cat = (document.getElementById('categoryFilter').value || '').trim();
    return PRODS.filter(p => {
        const n = prodName(p).toLowerCase();
        const s = (p.sku || '').toLowerCase();
        const c = (p.category_name || '');
        return (!q || n.includes(q) || s.includes(q)) && (!cat || c === cat);
    });
}

// ═══════════════════════════════════════════════
// QUICK-SELECT ROW (top products by qty or first 10)
// ═══════════════════════════════════════════════
function renderQuickRow() {
    const row = document.getElementById('quickRow');
    if (!row) return;
    // Prefer high-stock, in-stock items sorted by name
    const top = PRODS
        .filter(p => parseInt(p.quantity || 0) > 0)
        .sort((a, b) => parseInt(b.quantity||0) - parseInt(a.quantity||0))
        .slice(0, 12);
    if (!top.length) { row.innerHTML = '<span style="color:var(--muted);font-size:12px;padding:4px 8px">No products in stock</span>'; return; }
    row.innerHTML = top.map(p => {
        const price = disp(prodPrice(p)).toFixed(2);
        const name  = prodName(p);
        const safe  = name.replace(/'/g, "\\'").replace(/"/g, '&quot;');
        return `<button class="qp-btn" onclick="addToCart('${(p.sku||'').replace(/'/g,"\\'")}')">
            <div class="qpn" title="${safe}">${name.length > 14 ? name.slice(0,13)+'…' : name}</div>
            <div class="qpp">${sym()}${price}</div>
        </button>`;
    }).join('');
}

// ═══════════════════════════════════════════════
// SEARCH DROPDOWN (live results while typing)
// ═══════════════════════════════════════════════
function renderSearchDropdown(q) {
    const dd = document.getElementById('searchDropdown');
    if (!q || q.length < 1) { dd.classList.remove('show'); return; }
    const results = filtered().slice(0, 20);
    if (!results.length) {
        dd.innerHTML = `<div class="sd-no-results">No products matching "${q}"</div>`;
        dd.classList.add('show'); return;
    }
    dd.innerHTML = results.map(p => {
        const qty   = parseInt(p.quantity || 0);
        const rp    = parseInt(p.reorder_point || 5);
        const sClass = qty <= 0 ? 'oos' : qty <= rp ? 'low' : 'ok';
        const sText  = qty <= 0 ? '✗ Out of stock' : qty <= rp ? `⚠ ${qty} left` : `✓ ${qty}`;
        const price  = disp(prodPrice(p)).toFixed(2);
        const name   = prodName(p);
        const safeSku = (p.sku||'').replace(/'/g,"\'");
        return `<div class="sd-item${qty<=0?' oos-row':''}" tabindex="0" data-sku="${p.sku||''}" onclick="pickFromSearch('${safeSku}')">
            <div>
                <div class="sdi-name">${name}</div>
                <div class="sdi-sku">${p.sku||''}</div>
            </div>
            <div style="text-align:right">
                <div class="sdi-price">${sym()}${price}</div>
                <div class="sdi-stock ${sClass}">${sText}</div>
            </div>
        </div>`;
    }).join('');
    dd.classList.add('show');
}

function pickFromSearch(sku) {
    addToCart(sku);
    const inp = document.getElementById('productSearch');
    inp.value = '';
    document.getElementById('searchDropdown').classList.remove('show');
    inp.focus();
}

// Hide dropdown on outside click
document.addEventListener('click', e => {
    if (!document.getElementById('searchRow').contains(e.target)) {
        document.getElementById('searchDropdown').classList.remove('show');
    }
});

// Legacy (kept for keyboard shortcut compatibility)
function renderProds() {
    renderSearchDropdown(document.getElementById('productSearch').value.trim());
    const cnt = filtered().length;
    const el = document.getElementById('prodCnt');
    if (el) el.textContent = cnt ? `(${cnt})` : '';
}

// ═══════════════════════════════════════════════
// CART
// ═══════════════════════════════════════════════
function addToCart(sku) {
    if (!sku) return;
    const p = PRODS.find(x => x.sku === sku);
    if (!p) { console.warn('SKU not found:', sku); return; }
    const existing = cart.find(x => x.sku === sku);
    const price = prodPrice(p);
    if (existing) {
        existing.qty++;
    } else {
        cart.push({ sku, name: prodName(p), price, qty: 1 });
    }
    renderCart();
    document.getElementById('productSearch').value = '';
    renderProds();
    document.getElementById('productSearch').focus();
}

function removeItem(sku) {
    cart = cart.filter(x => x.sku !== sku);
    renderCart();
}

function setQty(sku, val) {
    const item = cart.find(x => x.sku === sku);
    if (!item) return;
    const q = parseInt(val);
    if (q > 0) item.qty = q; else { removeItem(sku); return; }
    renderCart();
}

function renderCart() {
    const box = document.getElementById('cartBody');
    const cnt = cart.reduce((s, i) => s + i.qty, 0);
    document.getElementById('cartCnt').textContent = cnt ? `(${cnt} items)` : '';

    if (!cart.length) {
        box.innerHTML = '<div class="c-empty"><div class="icon">🛒</div>Search or click Quick Select above to add items</div>';
        document.getElementById('completeBtn').disabled = true;
        document.getElementById('cartTotal2').textContent = '';
        recalc();
        return;
    }

    box.innerHTML = cart.map(item => {
        const u = disp(item.price).toFixed(2);
        const t = disp(item.price * item.qty).toFixed(2);
        const sk = (item.sku||'').replace(/'/g,"\\'");
        return `<div class="crow">
            <div><div class="cn" title="${item.name}">${item.name}</div><div class="csk">${item.sku}</div></div>
            <div class="qw">
                <button class="qb" onclick="setQty('${sk}',${item.qty-1})">−</button>
                <input class="qi" type="number" min="1" value="${item.qty}" onchange="setQty('${sk}',this.value)">
                <button class="qb" onclick="setQty('${sk}',${item.qty+1})">+</button>
            </div>
            <div class="cu">${sym()}${u}</div>
            <div class="ct">${sym()}${t}</div>
            <button class="cdel" onclick="removeItem('${sk}')">×</button>
        </div>`;
    }).join('');

    recalc();
    // Show running subtotal in cart header
    const runSub = disp(cart.reduce((s,i)=>s+i.price*i.qty,0)).toFixed(2);
    document.getElementById('cartTotal2').textContent = `Subtotal: ${sym()}${runSub}`;
}

// ═══════════════════════════════════════════════
// RECALCULATE
// ═══════════════════════════════════════════════
function recalc() {
    sub = cart.reduce((s, i) => s + i.price * i.qty, 0);
    tax = sub * TAX;
    tot = sub + tax;

    const tendered = getTendered();
    chg = tendered - tot;

    document.getElementById('dSub').textContent = sym() + disp(sub).toFixed(2);
    document.getElementById('dTax').textContent = sym() + disp(tax).toFixed(2);
    document.getElementById('dTot').textContent = sym() + disp(tot).toFixed(2);

    if (cur === 'sec' && FX > 0) {
        document.getElementById('dRef').textContent = `(${BASE_SYM}${(tot/FX).toFixed(2)} ${BASE_CODE})`;
    } else {
        document.getElementById('dRef').textContent = `(${SEC_SYM}${tot.toFixed(2)} ${SEC_CODE})`;
    }

    renderQA();

    const chgEl  = document.getElementById('dChg');
    const chgBar = document.getElementById('chgBar');
    if (!cart.length || tendered === 0) {
        chgEl.textContent = '—'; chgBar.className = 'chg';
    } else if (chg < 0) {
        chgEl.textContent = `${sym()}${disp(Math.abs(chg)).toFixed(2)} SHORT`; chgBar.className = 'chg short';
    } else {
        chgEl.textContent = sym() + disp(chg).toFixed(2); chgBar.className = 'chg';
    }

    const canDo = cart.length > 0 && (pm !== 'cash' || chg >= 0);
    document.getElementById('completeBtn').disabled = !canDo;
}

function getTendered() {
    const v = parseFloat(npStr) || 0;
    return cur === 'base' && FX > 0 ? v * FX : v;
}

// ═══════════════════════════════════════════════
// QUICK AMOUNTS
// ═══════════════════════════════════════════════
function renderQA() {
    const row = document.getElementById('qaRow');
    if (!cart.length) { row.innerHTML = ''; return; }
    const totD = disp(tot);
    const steps = [totD, Math.ceil(totD/50)*50, Math.ceil(totD/100)*100, Math.ceil(totD/500)*500];
    const unique = [...new Set(steps.map(x => Math.round(x)))].slice(0, 4);
    row.innerHTML = unique.map(a =>
        `<button class="qab" data-amt="${a}">${sym()}${a.toLocaleString()}</button>`
    ).join('');
}

// ═══════════════════════════════════════════════
// NUMPAD
// ═══════════════════════════════════════════════
function npKey(k) {
    if (k === 'clear') {
        npStr = '';
    } else if (k === 'back') {
        npStr = npStr.slice(0, -1);
    } else if (k === '.') {
        if (!npStr.includes('.')) npStr += '.';
    } else {
        const parts = npStr.split('.');
        if (parts.length > 1 && parts[1].length >= 2) return;
        npStr += k;
    }
    document.getElementById('tenderInp').value = npStr || '';
    recalc();
}

function setTender(displayAmt) {
    npStr = String(displayAmt);
    document.getElementById('tenderInp').value = npStr;
    recalc();
}

// ═══════════════════════════════════════════════
// PAYMENT METHOD
// ═══════════════════════════════════════════════
function setPM(mode) {
    pm = mode;
    document.querySelectorAll('.pmb').forEach(b => b.classList.toggle('active', b.dataset.pm === mode));
    // Show payment instructions if present
    const btn = document.querySelector(`.pmb[data-pm="${mode}"]`);
    const instr = btn ? (btn.dataset.instructions || '') : '';
    const instrEl = document.getElementById('pmInstructions');
    if (instr.trim()) {
        instrEl.textContent = instr;
        instrEl.style.display = 'block';
    } else {
        instrEl.style.display = 'none';
    }
    if (mode !== 'cash') {
        npStr = disp(tot).toFixed(2);
        document.getElementById('tenderInp').value = npStr;
    }
    recalc();
}

// ═══════════════════════════════════════════════
// CLIENT SEARCH
// ═══════════════════════════════════════════════
let clTimer = null;
function initClientSearch() {
    const inp = document.getElementById('clSearch');
    const dd  = document.getElementById('clDd');

    inp.addEventListener('input', () => {
        clearTimeout(clTimer);
        const q = inp.value.trim();
        if (q.length < 2) { dd.classList.remove('show'); return; }
        clTimer = setTimeout(() => doClientSearch(q), 300);
    });

    document.getElementById('clClear').addEventListener('click', clearClient);

    document.addEventListener('click', e => {
        if (!document.getElementById('clStrip').contains(e.target)) dd.classList.remove('show');
    });
}

function doClientSearch(q) {
    fetch(`${AJAX_BASE}/search_clients.php?q=${encodeURIComponent(q)}`)
        .then(r => r.json())
        .then(d => renderClientDd(q, d.clients || []))
        .catch(() => renderClientDd(q, []));
}

function renderClientDd(q, clients) {
    const dd = document.getElementById('clDd');
    let html = clients.map(c => {
        const name = `${c.firstname||''} ${c.lastname||''}`.trim();
        const ini  = name.split(' ').map(w => (w[0]||'').toUpperCase()).join('').slice(0,2) || '?';
        const ph   = c.phone || c.email || '';
        const sname = name.replace(/'/g, "\\'");
        const sph   = ph.replace(/'/g, "\\'");
        return `<div class="di" onclick="pickClient(${c.id},'${sname}','${sph}')">
            <div class="dav">${ini}</div>
            <div><div class="dn">${name}</div><div class="dp">${ph}</div></div>
        </div>`;
    }).join('');
    const sq = q.replace(/'/g, "\\'").replace(/"/g, '&quot;');
    html += `<div class="d-add" onclick="addClientModal('${sq}')">＋ Add "${q.replace(/"/g,'&quot;')}" as client</div>`;
    dd.innerHTML = html;
    dd.classList.add('show');
}

function pickClient(id, name, phone) {
    client = { id, name, phone };
    const ini = name.split(' ').map(w => (w[0]||'').toUpperCase()).join('').slice(0,2) || '?';
    document.getElementById('clAv').textContent = ini;
    document.getElementById('clNm').textContent = name;
    document.getElementById('clPh').textContent = phone || 'No phone';
    document.getElementById('clSearchWrap').style.display = 'none';
    document.getElementById('clChosen').style.display = 'block';
    document.getElementById('clDd').classList.remove('show');
}

function clearClient() {
    client = null;
    document.getElementById('clSearchWrap').style.display = 'block';
    document.getElementById('clChosen').style.display = 'none';
    document.getElementById('clSearch').value = '';
}

function addClientModal(prefill) {
    document.getElementById('clDd').classList.remove('show');
    const parts = prefill.split(' ');
    const fn = parts[0] || '';
    const ln = parts.slice(1).join(' ') || '';
    showModal('Add New Client',
        `<div style="display:flex;flex-direction:column;gap:8px;margin-top:6px">
         <input id="nfn" class="finp" placeholder="First name *" value="${fn}">
         <input id="nln" class="finp" placeholder="Last name" value="${ln}">
         <input id="nph" class="finp" placeholder="Phone">
         <input id="nem" class="finp" placeholder="Email (optional)">
         </div>`,
        true,
        submitNewClient
    );
}

function submitNewClient() {
    const fn = (document.getElementById('nfn')?.value||'').trim();
    const ln = (document.getElementById('nln')?.value||'').trim();
    const ph = (document.getElementById('nph')?.value||'').trim();
    const em = (document.getElementById('nem')?.value||'').trim();
    if (!fn) { showModal('Error','First name is required.'); return; }
    const fd = new FormData();
    fd.append('firstname', fn); fd.append('lastname', ln || '');
    fd.append('phone', ph); fd.append('role', 'client');
    fd.append('email', em || `pos_${Date.now()}@noemail.local`);
    fetch(`cashier/ajax/add_customer.php`, { method:'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) { pickClient(d.customer_id, `${fn} ${ln}`.trim(), ph); showModal('✓ Added',`${fn} added.`); }
            else showModal('Error', d.message || 'Could not add client.');
        })
        .catch(() => showModal('Error','Network error.'));
}

// ═══════════════════════════════════════════════
// COMPLETE SALE
// ═══════════════════════════════════════════════
async function completeSale() {
    if (!cart.length) return;
    if (pm === 'cash' && chg < 0) { showModal('Insufficient Tender','Amount tendered is less than total.'); return; }

    const saleData = {
        action: 'save_sale',
        cart,
        subtotal:        sub.toFixed(2),
        tax:             tax.toFixed(2),
        total:           tot.toFixed(2),
        amount_tendered: (pm !== 'cash' ? tot : getTendered()).toFixed(2),
        change_due:      (pm !== 'cash' ? 0 : chg).toFixed(2),
        payment_method:  pm,
        client_id:       client ? client.id : null,
        currency:        SEC_CODE,
        exchange_rate:   FX,
        tax_rate:        TAX,
        cashier_name:    CASHIER,
        store_name:      STORE,
        timestamp:       new Date().toISOString()
    };

    const btn = document.getElementById('completeBtn');
    btn.disabled = true; btn.textContent = '⏳ Processing…';

    try {
        const ctrl = new AbortController();
        const tid  = setTimeout(() => ctrl.abort(), 10000);
        const resp = await fetch('process_sale.php', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify(saleData), signal: ctrl.signal
        });
        clearTimeout(tid);
        const result = await resp.json();
        if (!result.success) throw new Error(result.message || 'Sale failed');

        const sid = result.sale_id;
        const chgTxt = pm === 'cash' ? `<br>Change: <strong>${sym()}${disp(chg).toFixed(2)}</strong>` : '';
        showModal('✓ Sale Complete',
            `Sale #${sid} recorded.<br>Total: <strong>${sym()}${disp(tot).toFixed(2)}</strong>${chgTxt}<br><br><a href="javascript:openReceipt('${sid}')" style="color:var(--accent)">🖨 Print Receipt</a>`
        );
        resetPOS();

    } catch(err) {
        if (err.name === 'AbortError' || err.message === 'Failed to fetch') {
            const tid2 = 'TEMP_' + Date.now();
            storeOffline(saleData, tid2);
            showModal('⚠ Offline Sale',`Saved offline as #${tid2}. Will sync when reconnected.`);
            resetPOS();
        } else {
            showModal('Error', err.message || 'Could not complete sale.');
        }
    } finally {
        const b = document.getElementById('completeBtn');
        if (b) { b.textContent = '✓ Complete Sale'; b.disabled = false; recalc(); }
    }
}

function resetPOS() {
    cart = []; client = null;
    pm = (PAYMENT_METHODS[0]?.code) || 'cash';
    npStr = '';
    document.getElementById('tenderInp').value = '';
    document.getElementById('pmInstructions').style.display = 'none';
    document.querySelectorAll('.pmb').forEach((b,i) => b.classList.toggle('active', i === 0));
    clearClient();
    renderCart();
    renderProds();
    document.getElementById('productSearch').focus();
}

function cancelSale() {
    if (!cart.length) return;
    showModal('Cancel Sale','Clear current cart?', true, resetPOS);
}

function openReceipt(sid) {
    const off = String(sid).startsWith('TEMP_');
    window.open(`receipt.php?sale_id=${sid}&offline=${off?1:0}`, '_blank', 'width=420,height=720');
}

// ═══════════════════════════════════════════════
// OFFLINE — IndexedDB + localStorage dual queue
// ═══════════════════════════════════════════════
function storeOffline(data, id) {
    // Use new IndexedDB sync engine if available
    if (window.QPosSyncOffline) {
        window.QPosSyncOffline.queue(data).then(() => {
            window.QPosSyncOffline.badge();
        });
    }
    // Also keep localStorage fallback
    const s = JSON.parse(localStorage.getItem('qpos_off')||'[]');
    s.push({id, data, ts: new Date().toISOString()});
    localStorage.setItem('qpos_off', JSON.stringify(s));
    updateSyncBadge();
}
function updateSyncBadge() {
    const el = document.getElementById('syncBadge');
    if (!el) return;
    const s = JSON.parse(localStorage.getItem('qpos_off')||'[]');
    if (s.length) { el.textContent = `🔄 ${s.length} pending sync`; el.style.display='block'; }
    else el.style.display='none';
}
async function syncOffline() {
    // Prefer new engine
    if (window.QPosSyncOffline) {
        await window.QPosSyncOffline.sync();
    }
    // Legacy localStorage fallback
    const s = JSON.parse(localStorage.getItem('qpos_off')||'[]');
    if (!s.length) return;
    const rem = [];
    for (const x of s) {
        try {
            const r = await fetch('process_sale.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(x.data)});
            const d = await r.json();
            if (!d.success || String(d.sale_id).startsWith('TEMP_')) rem.push(x);
        } catch { rem.push(x); }
    }
    localStorage.setItem('qpos_off', JSON.stringify(rem));
    updateSyncBadge();
}
window.addEventListener('online', syncOffline);
setInterval(() => { if (navigator.onLine) syncOffline(); }, 30000);


// ═══════════════════════════════════════════════
// MODAL
// ═══════════════════════════════════════════════
let _cb = null;
function showModal(title, msg, hasCancel=false, okCb=null) {
    _cb = okCb;
    document.getElementById('mTitle').innerHTML = title;
    document.getElementById('mMsg').innerHTML   = msg;
    document.getElementById('mNo').style.display = hasCancel ? '' : 'none';
    document.getElementById('modal').classList.add('show');
}
function closeModal(ok) {
    document.getElementById('modal').classList.remove('show');
    if (ok && _cb) _cb();
}
document.getElementById('mOk').onclick = () => closeModal(true);
document.getElementById('mNo').onclick = () => closeModal(false);

// ═══════════════════════════════════════════════
// KEYBOARD — fully fixed
// ═══════════════════════════════════════════════
document.addEventListener('keydown', e => {
    if (document.getElementById('modal').classList.contains('show')) {
        if (e.key === 'Escape') closeModal(false);
        if (e.key === 'Enter')  closeModal(true);
        return;
    }
    // F-keys always work regardless of focus
    if (e.key === 'F1')  { e.preventDefault(); document.getElementById('productSearch').focus(); document.getElementById('productSearch').select(); return; }
    if (e.key === 'F8')  { e.preventDefault(); document.getElementById('tenderInp').focus(); document.getElementById('tenderInp').select(); return; }
    if (e.key === 'F9' || e.key === 'F12') { e.preventDefault(); if (!document.getElementById('completeBtn').disabled) completeSale(); return; }
    if (e.key === 'F10') { e.preventDefault(); cancelSale(); return; }

    const active = document.activeElement;

    // If focused on tender input — allow digits and control keys
    if (active === document.getElementById('tenderInp')) {
        if (/^\d$/.test(e.key) || e.key === '.') {
            e.preventDefault();
            npKey(e.key);
        } else if (e.key === 'Backspace') {
            e.preventDefault(); npKey('back');
        } else if (e.key === 'Delete' || e.key === 'Escape') {
            e.preventDefault(); npKey('clear');
        } else if (e.key === 'Enter') {
            e.preventDefault(); if (!document.getElementById('completeBtn').disabled) completeSale();
        }
        return;
    }

    // Product search
    if (active === document.getElementById('productSearch')) {
        if (e.key === 'Escape') { document.getElementById('productSearch').value = ''; renderProds(); }
        return;
    }

    // Nowhere specific focused — numeric 1-9 selects product cards
    if (!['INPUT','SELECT','TEXTAREA'].includes(active.tagName)) {
        const k = parseInt(e.key);
        if (k >= 1 && k <= 9) {
            const cards = document.querySelectorAll('.pc:not(.oos)');
            if (cards[k-1]) { const sku = cards[k-1].getAttribute('data-sku'); if (sku) addToCart(sku); }
        }
        // Digits route to numpad when not in a field
        if (/^\d$/.test(e.key) || e.key === '.') { e.preventDefault(); npKey(e.key); }
        if (e.key === 'Backspace') { e.preventDefault(); npKey('back'); }
        if (e.key === 'Enter' && !document.getElementById('completeBtn').disabled) completeSale();
    }
});

// ═══════════════════════════════════════════════
// CLOCK
// ═══════════════════════════════════════════════
function tick() { document.getElementById('clk').textContent = new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'}); }
setInterval(tick, 1000);

// ═══════════════════════════════════════════════
// INIT
// ═══════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {

    // Theme toggle — handled by theme.js via data-theme-btn delegation

    // Search — show dropdown as you type
    const searchInp = document.getElementById('productSearch');
    searchInp.addEventListener('input', () => {
        renderSearchDropdown(searchInp.value.trim());
    });
    searchInp.addEventListener('keydown', e => {
        const dd = document.getElementById('searchDropdown');
        const items = [...dd.querySelectorAll('.sd-item')];

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!dd.classList.contains('show')) return;
            if (items.length) items[0].focus();
            return;
        }
        if (e.key === 'Enter') {
            e.preventDefault();
            // If an item is active (focused), select it; otherwise pick first result
            const active = dd.querySelector('.sd-item.sd-active');
            if (active) {
                pickFromSearch(active.dataset.sku); return;
            }
            const f = filtered();
            if (f.length >= 1) pickFromSearch(f[0].sku);
            return;
        }
        if (e.key === 'Escape') {
            searchInp.value = '';
            dd.classList.remove('show');
        }
    });

    // Full keyboard nav inside the dropdown
    document.getElementById('searchDropdown').addEventListener('keydown', e => {
        const dd    = document.getElementById('searchDropdown');
        const items = [...dd.querySelectorAll('.sd-item')];
        const cur   = document.activeElement;
        const idx   = items.indexOf(cur);

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (idx < items.length - 1) items[idx + 1].focus();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (idx > 0) items[idx - 1].focus();
            else { searchInp.focus(); }  // wrap back to search box
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (cur && cur.dataset.sku !== undefined) pickFromSearch(cur.dataset.sku);
        } else if (e.key === 'Escape') {
            dd.classList.remove('show');
            searchInp.focus();
        }

        // Highlight active item
        items.forEach(i => i.classList.remove('sd-active'));
        if (document.activeElement !== searchInp) {
            const newIdx = items.indexOf(document.activeElement);
            if (newIdx >= 0) items[newIdx].classList.add('sd-active');
        }
    });

    // Category filter
    document.getElementById('categoryFilter').addEventListener('change', () => {
        renderSearchDropdown(searchInp.value.trim());
    });

    // Numpad – event delegation
    document.querySelector('.np').addEventListener('click', e => {
        e.preventDefault();
        const btn = e.target.closest('.npb');
        if (!btn) return;
        const k = btn.getAttribute('data-k');
        if (k) npKey(k);
    });

    // Tender input – allow direct keyboard typing (syncs npStr)
    document.getElementById('tenderInp').addEventListener('input', function() {
        npStr = this.value.replace(/[^0-9.]/g, '');
        const parts = npStr.split('.');
        if (parts.length > 2) npStr = parts[0]+'.'+parts.slice(1).join('');
        if (parts.length === 2 && parts[1].length > 2) npStr = parts[0]+'.'+parts[1].slice(0,2);
        this.value = npStr;
        recalc();
    });

    // Quick amounts
    document.getElementById('qaRow').addEventListener('click', e => {
        const btn = e.target.closest('.qab');
        if (!btn) return;
        setTender(parseFloat(btn.getAttribute('data-amt')));
    });

    // Payment method buttons — dynamic, event delegation
    document.getElementById('pmRow').addEventListener('click', e => {
        const btn = e.target.closest('.pmb');
        if (btn) setPM(btn.dataset.pm);
    });

    // Currency buttons
    document.getElementById('curS').addEventListener('click', () => setCur('sec'));
    document.getElementById('curB').addEventListener('click', () => setCur('base'));

    // Action buttons
    document.getElementById('completeBtn').addEventListener('click', completeSale);
    document.getElementById('cancelBtn').addEventListener('click', cancelSale);

    // Client search
    initClientSearch();

    // Init render
    setCur('sec');
    renderQuickRow();
    renderCart();
    recalc();
    tick();
    updateSyncBadge();
    syncOffline();
    searchInp.focus();

    console.log('POS ready. Products:', PRODS.length);
});
</script>
</body>
</html>