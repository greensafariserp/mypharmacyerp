<?php
/**
 * QuickPOS ERP – System (admin/system.php)
 * Tabs: Business Settings | Locations | Invoice Settings | Barcode Settings
 *       Tax Rates | Notification Templates | Activity Log | E-commerce
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'business';
$currencySymbol = $currencySymbol ?? 'R';

/* ── Helper ── */
function setSetting(PDO $pdo, string $key, string $value): void {
    $pdo->prepare("INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=?")->execute([$key,$value,$value]);
}
function getSetting(PDO $pdo, string $key, string $default=''): string {
    try { $v=$pdo->prepare("SELECT setting_value FROM settings WHERE setting_key=?"); $v->execute([$key]); return (string)($v->fetchColumn()?:$default); }
    catch(Exception $e){ return $default; }
}

/* ── POST ─────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        if ($action === 'save_business') {
            $fields = ['store_name','store_address','store_phone','store_email','store_city',
                       'store_country','store_vat_number','currency_symbol','tax_rate','financial_year_start'];
            foreach ($fields as $f) {
                if (isset($_POST[$f])) setSetting($pdo, $f, trim($_POST[$f]));
            }
            // Also update configuration table
            if (isset($_POST['store_name'])) {
                try { $pdo->prepare("UPDATE configuration SET shop_name=?,shop_address=?,phone=?,email=? WHERE id=1")
                    ->execute([$_POST['store_name'],$_POST['store_address'],$_POST['store_phone']??'',$_POST['store_email']??'']); }
                catch(Exception $e){}
            }
            echo json_encode(['ok'=>true,'msg'=>'Business settings saved.']);

        } elseif ($action === 'save_location') {
            $id = (int)($_POST['id']??0);
            $d  = ['name'=>trim($_POST['name']??''),'address'=>trim($_POST['address']??''),
                   'city'=>trim($_POST['city']??''),'phone'=>trim($_POST['phone']??''),
                   'email'=>trim($_POST['email']??''),'is_active'=>(int)($_POST['is_active']??1)];
            if ($id) {
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE business_locations SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO business_locations (name,address,city,phone,email,is_active) VALUES (:name,:address,:city,:phone,:email,:is_active)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_location') {
            $pdo->prepare("UPDATE business_locations SET is_active=0 WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'save_invoice_settings') {
            $fields=['invoice_prefix','invoice_footer','invoice_notes','invoice_logo','invoice_show_tax',
                     'invoice_show_barcode','invoice_terms','receipt_header','receipt_footer'];
            foreach($fields as $f){ if(isset($_POST[$f])) setSetting($pdo,$f,trim($_POST[$f])); }
            echo json_encode(['ok'=>true,'msg'=>'Invoice settings saved.']);

        } elseif ($action === 'save_barcode_settings') {
            $fields=['barcode_type','barcode_width','barcode_height','barcode_font_size',
                     'label_width','label_height','label_cols','label_rows'];
            foreach($fields as $f){ if(isset($_POST[$f])) setSetting($pdo,$f,trim($_POST[$f])); }
            echo json_encode(['ok'=>true,'msg'=>'Barcode settings saved.']);

        } elseif ($action === 'save_tax_rate') {
            $id=(int)($_POST['id']??0);
            $d=['name'=>trim($_POST['name']??''),'rate_percent'=>(float)$_POST['rate_percent'],
                'is_default'=>(int)($_POST['is_default']??0),'is_active'=>(int)($_POST['is_active']??1)];
            if($d['is_default']){
                $pdo->query("UPDATE tax_rates SET is_default=0"); // clear existing default
            }
            if($id){
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE tax_rates SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO tax_rates (name,rate_percent,is_default,is_active) VALUES (:name,:rate_percent,:is_default,:is_active)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_tax_rate') {
            $pdo->prepare("DELETE FROM tax_rates WHERE id=? AND is_default=0")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'save_template') {
            $id=(int)($_POST['id']??0);
            $d=['name'=>trim($_POST['name']??''),'type'=>$_POST['type']??'email',
                'subject'=>trim($_POST['subject']??''),'body'=>trim($_POST['body']??''),
                'variables'=>trim($_POST['variables']??'[]'),'is_active'=>(int)($_POST['is_active']??1)];
            if($id){
                $sets=implode(',',array_map(fn($k)=>"`$k`=:$k",array_keys($d)));
                $pdo->prepare("UPDATE notification_templates SET $sets WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO notification_templates (name,type,subject,body,variables,is_active) VALUES (:name,:type,:subject,:body,:variables,:is_active)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_template') {
            $pdo->prepare("DELETE FROM notification_templates WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'save_ecommerce') {
            $fields=['ecom_mode','ecom_show_out_of_stock','ecom_allow_backorders','ecom_store_title',
                     'ecom_banner_text','ecom_primary_color','ecom_products_per_page','ecom_show_prices'];
            foreach($fields as $f){ if(isset($_POST[$f])) setSetting($pdo,$f,trim($_POST[$f])); }
            echo json_encode(['ok'=>true,'msg'=>'E-commerce settings saved.']);

        } elseif ($action === 'clear_activity_log') {
            $days=(int)($_POST['days']??30);
            $pdo->prepare("DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)")->execute([$days]);
            echo json_encode(['ok'=>true,'msg'=>"Cleared logs older than $days days."]);
        }

    } catch(Exception $e){ echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]); }
    exit;
}

/* ── Load data ────────────────────────────────────────────── */
$locations  = $pdo->query("SELECT * FROM business_locations WHERE is_active=1 ORDER BY name")->fetchAll();
$taxRates   = $pdo->query("SELECT * FROM tax_rates ORDER BY rate_percent")->fetchAll();
$templates  = $pdo->query("SELECT * FROM notification_templates ORDER BY type,name")->fetchAll();
$actLog     = $pdo->query("SELECT al.*,u.firstname,u.lastname FROM activity_log al LEFT JOIN users u ON al.user_id=u.id ORDER BY al.created_at DESC LIMIT 500")->fetchAll();

// Settings
$storeSettings = [
    'store_name'           => getSetting($pdo,'store_name','QuickPOS'),
    'store_address'        => getSetting($pdo,'store_address',''),
    'store_phone'          => getSetting($pdo,'store_phone',''),
    'store_email'          => getSetting($pdo,'store_email',''),
    'store_city'           => getSetting($pdo,'store_city',''),
    'store_country'        => getSetting($pdo,'store_country',''),
    'store_vat_number'     => getSetting($pdo,'store_vat_number',''),
    'currency_symbol'      => getSetting($pdo,'currency_symbol','R'),
    'tax_rate'             => getSetting($pdo,'tax_rate','15'),
    'financial_year_start' => getSetting($pdo,'financial_year_start','01-01'),
];
$invSettings = [
    'invoice_prefix'      => getSetting($pdo,'invoice_prefix','INV-'),
    'invoice_footer'      => getSetting($pdo,'invoice_footer','Thank you for your business!'),
    'invoice_notes'       => getSetting($pdo,'invoice_notes',''),
    'invoice_terms'       => getSetting($pdo,'invoice_terms','Payment due within 30 days.'),
    'invoice_show_tax'    => getSetting($pdo,'invoice_show_tax','1'),
    'invoice_show_barcode'=> getSetting($pdo,'invoice_show_barcode','1'),
    'receipt_header'      => getSetting($pdo,'receipt_header',''),
    'receipt_footer'      => getSetting($pdo,'receipt_footer',''),
];
$barcodeSettings = [
    'barcode_type'      => getSetting($pdo,'barcode_type','CODE128'),
    'label_width'       => getSetting($pdo,'label_width','60'),
    'label_height'      => getSetting($pdo,'label_height','40'),
    'label_cols'        => getSetting($pdo,'label_cols','3'),
    'label_rows'        => getSetting($pdo,'label_rows','8'),
    'barcode_font_size' => getSetting($pdo,'barcode_font_size','10'),
];
$ecomSettings = [
    'ecom_mode'               => getSetting($pdo,'ecom_mode','catalog'),
    'ecom_store_title'        => getSetting($pdo,'ecom_store_title','Online Store'),
    'ecom_banner_text'        => getSetting($pdo,'ecom_banner_text','Welcome to our store'),
    'ecom_primary_color'      => getSetting($pdo,'ecom_primary_color','#4f46e5'),
    'ecom_products_per_page'  => getSetting($pdo,'ecom_products_per_page','12'),
    'ecom_show_out_of_stock'  => getSetting($pdo,'ecom_show_out_of_stock','0'),
    'ecom_allow_backorders'   => getSetting($pdo,'ecom_allow_backorders','0'),
    'ecom_show_prices'        => getSetting($pdo,'ecom_show_prices','1'),
];

$totalLogEntries = count($actLog);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>System Settings | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:#f1f5f9}
.tab-btn{padding:.45rem 1rem;border-radius:.5rem;font-size:.8rem;font-weight:600;cursor:pointer;transition:all .15s;white-space:nowrap}
.tab-btn.active{background:#475569;color:#fff}
.tab-btn:not(.active){background:#e2e8f0;color:#334155}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.label{display:block;font-size:.75rem;font-weight:600;color:#374151;margin-bottom:2px}
.inp{width:100%;border:1px solid #d1d5db;border-radius:.5rem;padding:.4rem .75rem;font-size:.875rem;outline:none;transition:border .15s}
.inp:focus{border-color:#64748b;box-shadow:0 0 0 2px #e2e8f0}
.card{background:#fff;border-radius:1rem;border:1px solid #e5e7eb;padding:1.25rem}
.save-btn{background:#475569;color:#fff;padding:.5rem 1.5rem;border-radius:.75rem;font-weight:700;font-size:.875rem;transition:background .15s}
.save-btn:hover{background:#334155}
table.dataTable td,table.dataTable th{font-size:.78rem}
.toggle-check{position:relative;width:3rem;height:1.5rem;cursor:pointer}
.toggle-check input{opacity:0;width:0;height:0}
.slider{position:absolute;inset:0;background:#d1d5db;border-radius:9999px;transition:.3s}
.slider::before{content:'';position:absolute;width:1.1rem;height:1.1rem;left:.2rem;bottom:.2rem;background:#fff;border-radius:50%;transition:.3s}
input:checked + .slider{background:#475569}
input:checked + .slider::before{transform:translateX(1.5rem)}
</style>
</head>
<body>
<?php include 'admin_nav.php'; ?>

<main class="max-w-5xl mx-auto px-4 py-6">
<div class="flex items-center justify-between mb-5">
    <h1 class="text-2xl font-bold text-gray-800">⚙️ System Settings</h1>
</div>

<!-- Tab Bar -->
<div class="flex flex-wrap gap-1.5 mb-6 bg-slate-100 p-3 rounded-xl border border-slate-200">
    <?php $sysTabs=['business'=>'🏢 Business','locations'=>'📍 Locations','invoice'=>'🧾 Invoice',
                    'barcode'=>'📊 Barcode','tax_rates'=>'% Tax Rates','templates'=>'📧 Notifications',
                    'activity'=>'📋 Activity Log','ecommerce'=>'🛒 E-Commerce'];
    foreach($sysTabs as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- BUSINESS SETTINGS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-business" class="tab-panel <?= $tab!=='business'?'hidden':'' ?>">
<div class="card">
    <h2 class="font-bold text-gray-700 text-lg mb-5">🏢 Business Information</h2>
    <form id="businessForm" class="space-y-5">
        <input type="hidden" name="action" value="save_business">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="label">Store / Business Name</label><input name="store_name" class="inp" value="<?= htmlspecialchars($storeSettings['store_name']) ?>" required></div>
            <div><label class="label">VAT / Tax Number</label><input name="store_vat_number" class="inp" value="<?= htmlspecialchars($storeSettings['store_vat_number']) ?>"></div>
        </div>
        <div><label class="label">Address</label><textarea name="store_address" class="inp h-16"><?= htmlspecialchars($storeSettings['store_address']) ?></textarea></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label">City</label><input name="store_city" class="inp" value="<?= htmlspecialchars($storeSettings['store_city']) ?>"></div>
            <div><label class="label">Country</label><input name="store_country" class="inp" value="<?= htmlspecialchars($storeSettings['store_country']) ?>"></div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label">Phone</label><input name="store_phone" class="inp" value="<?= htmlspecialchars($storeSettings['store_phone']) ?>"></div>
            <div><label class="label">Email</label><input name="store_email" type="email" class="inp" value="<?= htmlspecialchars($storeSettings['store_email']) ?>"></div>
        </div>
        <div class="grid grid-cols-3 gap-4">
            <div><label class="label">Currency Symbol</label><input name="currency_symbol" class="inp" value="<?= htmlspecialchars($storeSettings['currency_symbol']) ?>" maxlength="5"></div>
            <div><label class="label">Default Tax Rate (%)</label><input name="tax_rate" type="number" step="0.01" class="inp" value="<?= htmlspecialchars($storeSettings['tax_rate']) ?>"></div>
            <div><label class="label">Financial Year Start</label><input name="financial_year_start" class="inp" value="<?= htmlspecialchars($storeSettings['financial_year_start']) ?>" placeholder="MM-DD e.g. 04-01"></div>
        </div>
        <div id="bizResult"></div>
        <button type="submit" class="save-btn">💾 Save Business Settings</button>
    </form>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- BUSINESS LOCATIONS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-locations" class="tab-panel <?= $tab!=='locations'?'hidden':'' ?>">
<div class="card">
    <div class="flex justify-between items-center mb-5">
        <h2 class="font-bold text-gray-700 text-lg">📍 Business Locations</h2>
        <button onclick="openLocModal()" class="save-btn">+ Add Location</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <?php foreach($locations as $l): ?>
    <div class="border border-gray-200 rounded-xl p-4 hover:border-slate-400 transition">
        <div class="flex justify-between items-start">
            <div>
                <p class="font-bold text-gray-800 text-base">📍 <?= htmlspecialchars($l['name']) ?></p>
                <p class="text-sm text-gray-500 mt-1"><?= htmlspecialchars($l['address']??'') ?><?= $l['city']?', '.htmlspecialchars($l['city']):'' ?></p>
                <?php if($l['phone']): ?><p class="text-xs text-gray-400 mt-0.5">📞 <?= htmlspecialchars($l['phone']) ?></p><?php endif; ?>
                <?php if($l['email']): ?><p class="text-xs text-gray-400">✉ <?= htmlspecialchars($l['email']) ?></p><?php endif; ?>
            </div>
            <span class="bg-green-100 text-green-700 text-xs px-2 py-0.5 rounded-full font-semibold">Active</span>
        </div>
        <div class="flex gap-2 mt-3">
            <button onclick='openLocModal(<?= json_encode($l) ?>)' class="text-slate-600 text-xs hover:underline">Edit</button>
            <button onclick="deleteLoc(<?= $l['id'] ?>)" class="text-red-400 text-xs hover:underline">Archive</button>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- INVOICE SETTINGS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-invoice" class="tab-panel <?= $tab!=='invoice'?'hidden':'' ?>">
<div class="card">
    <h2 class="font-bold text-gray-700 text-lg mb-5">🧾 Invoice & Receipt Settings</h2>
    <form id="invoiceForm" class="space-y-5">
        <input type="hidden" name="action" value="save_invoice_settings">
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label">Invoice Prefix</label><input name="invoice_prefix" class="inp" value="<?= htmlspecialchars($invSettings['invoice_prefix']) ?>" placeholder="INV-"></div>
            <div class="flex items-end gap-6 pb-1">
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="hidden" name="invoice_show_tax" value="0">
                    <input type="checkbox" name="invoice_show_tax" value="1" <?= $invSettings['invoice_show_tax']==='1'?'checked':'' ?> class="rounded">
                    Show Tax on Invoice
                </label>
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="hidden" name="invoice_show_barcode" value="0">
                    <input type="checkbox" name="invoice_show_barcode" value="1" <?= $invSettings['invoice_show_barcode']==='1'?'checked':'' ?> class="rounded">
                    Show Barcode
                </label>
            </div>
        </div>
        <div><label class="label">Invoice Terms & Conditions</label><textarea name="invoice_terms" class="inp h-20"><?= htmlspecialchars($invSettings['invoice_terms']) ?></textarea></div>
        <div><label class="label">Invoice Notes / Footer</label><textarea name="invoice_footer" class="inp h-20"><?= htmlspecialchars($invSettings['invoice_footer']) ?></textarea></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label">Receipt Header Text</label><textarea name="receipt_header" class="inp h-20"><?= htmlspecialchars($invSettings['receipt_header']) ?></textarea></div>
            <div><label class="label">Receipt Footer Text</label><textarea name="receipt_footer" class="inp h-20"><?= htmlspecialchars($invSettings['receipt_footer']) ?></textarea></div>
        </div>
        <div id="invResult"></div>
        <button type="submit" class="save-btn">💾 Save Invoice Settings</button>
    </form>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- BARCODE SETTINGS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-barcode" class="tab-panel <?= $tab!=='barcode'?'hidden':'' ?>">
<div class="card">
    <h2 class="font-bold text-gray-700 text-lg mb-5">📊 Barcode & Label Settings</h2>
    <form id="barcodeForm" class="space-y-5">
        <input type="hidden" name="action" value="save_barcode_settings">
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
            <div><label class="label">Barcode Type</label>
                <select name="barcode_type" class="inp">
                    <?php foreach(['CODE128'=>'CODE 128','CODE39'=>'CODE 39','EAN13'=>'EAN-13','QR'=>'QR Code','UPCA'=>'UPC-A'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $barcodeSettings['barcode_type']===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label class="label">Label Width (mm)</label><input name="label_width" type="number" class="inp" value="<?= htmlspecialchars($barcodeSettings['label_width']) ?>"></div>
            <div><label class="label">Label Height (mm)</label><input name="label_height" type="number" class="inp" value="<?= htmlspecialchars($barcodeSettings['label_height']) ?>"></div>
            <div><label class="label">Labels per Row</label><input name="label_cols" type="number" class="inp" value="<?= htmlspecialchars($barcodeSettings['label_cols']) ?>"></div>
            <div><label class="label">Rows per Page</label><input name="label_rows" type="number" class="inp" value="<?= htmlspecialchars($barcodeSettings['label_rows']) ?>"></div>
            <div><label class="label">Font Size (px)</label><input name="barcode_font_size" type="number" class="inp" value="<?= htmlspecialchars($barcodeSettings['barcode_font_size']) ?>"></div>
        </div>
        <!-- Live Preview -->
        <div class="bg-gray-50 border border-dashed border-gray-300 rounded-xl p-6 flex items-center justify-center">
            <div class="text-center">
                <div class="inline-block border-4 border-gray-800 px-4 py-2 rounded text-xs font-mono" style="letter-spacing:4px">|||||||||||||||</div>
                <p class="text-xs font-mono font-bold mt-1">SKU-001234</p>
                <p class="text-sm font-bold mt-1">Product Name</p>
                <p class="text-base font-black text-emerald-700"><?= $currencySymbol ?>0.00</p>
            </div>
        </div>
        <div id="barcodeResult"></div>
        <button type="submit" class="save-btn">💾 Save Barcode Settings</button>
    </form>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAX RATES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-tax_rates" class="tab-panel <?= $tab!=='tax_rates'?'hidden':'' ?>">
<div class="card">
    <div class="flex justify-between items-center mb-5">
        <h2 class="font-bold text-gray-700 text-lg">% Tax Rates</h2>
        <button onclick="openTaxModal()" class="save-btn">+ Add Tax Rate</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblTaxRates" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>Name</th><th>Rate %</th><th>Default</th><th>Active</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach($taxRates as $t): ?>
        <tr>
            <td class="font-semibold"><?= htmlspecialchars($t['name']) ?></td>
            <td class="text-lg font-bold text-slate-700"><?= $t['rate_percent'] ?>%</td>
            <td><?= $t['is_default']?'<span class="bg-slate-700 text-white text-xs px-2 py-0.5 rounded-full">Default</span>':'—' ?></td>
            <td><?= $t['is_active']?'<span class="bg-green-100 text-green-700 text-xs px-2 py-0.5 rounded-full">Active</span>':'<span class="bg-gray-100 text-gray-500 text-xs px-2 py-0.5 rounded-full">Inactive</span>' ?></td>
            <td>
                <button onclick='openTaxModal(<?= json_encode($t) ?>)' class="text-slate-600 hover:underline text-xs mr-1">Edit</button>
                <?php if(!$t['is_default']): ?>
                <button onclick="delTax(<?= $t['id'] ?>)" class="text-red-400 hover:underline text-xs">Delete</button>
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
<!-- NOTIFICATION TEMPLATES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-templates" class="tab-panel <?= $tab!=='templates'?'hidden':'' ?>">
<div class="card">
    <div class="flex justify-between items-center mb-5">
        <div>
            <h2 class="font-bold text-gray-700 text-lg">📧 Notification Templates</h2>
            <p class="text-xs text-gray-500 mt-0.5">Use <code class="bg-gray-100 px-1 rounded">{{variable}}</code> for dynamic content</p>
        </div>
        <button onclick="openTemplateModal()" class="save-btn">+ Add Template</button>
    </div>
    <div class="space-y-4">
    <?php foreach($templates as $t): ?>
    <div class="border border-gray-200 rounded-xl p-4 hover:border-slate-400 transition">
        <div class="flex justify-between items-start">
            <div class="flex-1 mr-4">
                <div class="flex items-center gap-2 mb-1">
                    <p class="font-bold text-gray-800"><?= htmlspecialchars($t['name']) ?></p>
                    <span class="text-xs px-2 py-0.5 rounded-full font-semibold <?= $t['type']==='email'?'bg-blue-100 text-blue-700':($t['type']==='sms'?'bg-amber-100 text-amber-700':'bg-green-100 text-green-700') ?>"><?= strtoupper($t['type']) ?></span>
                    <?php if(!$t['is_active']): ?><span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">Inactive</span><?php endif; ?>
                </div>
                <?php if($t['subject']): ?><p class="text-sm font-medium text-gray-600 mb-1">Subject: <?= htmlspecialchars($t['subject']) ?></p><?php endif; ?>
                <p class="text-xs text-gray-400 line-clamp-2"><?= htmlspecialchars(substr($t['body'],0,120)).(strlen($t['body'])>120?'…':'') ?></p>
                <?php if($t['variables']): ?>
                <div class="flex flex-wrap gap-1 mt-2">
                    <?php $vars=json_decode($t['variables'],true)??[]; foreach($vars as $v): ?>
                    <code class="bg-gray-100 text-gray-600 text-xs px-1.5 py-0.5 rounded">{{<?= htmlspecialchars($v) ?>}}</code>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="flex gap-2 shrink-0">
                <button onclick='openTemplateModal(<?= json_encode($t) ?>)' class="text-slate-600 text-xs hover:underline">Edit</button>
                <button onclick="delTemplate(<?= $t['id'] ?>)" class="text-red-400 text-xs hover:underline">Delete</button>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- ACTIVITY LOG -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-activity" class="tab-panel <?= $tab!=='activity'?'hidden':'' ?>">
<div class="card">
    <div class="flex justify-between items-center mb-4">
        <div>
            <h2 class="font-bold text-gray-700 text-lg">📋 Activity Log</h2>
            <p class="text-xs text-gray-500"><?= $totalLogEntries ?> entries shown (latest 500)</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="text-sm text-gray-500">Clear older than:</span>
            <select id="clearDays" class="border border-gray-300 rounded-lg px-2 py-1 text-sm">
                <option value="30">30 days</option><option value="60">60 days</option>
                <option value="90">90 days</option><option value="180">180 days</option>
            </select>
            <button onclick="clearLog()" class="bg-red-100 text-red-700 px-3 py-1.5 rounded-lg text-xs font-semibold hover:bg-red-200">Clear</button>
        </div>
    </div>
    <div class="overflow-x-auto">
    <table id="tblActivity" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>User</th><th>Module</th><th>Action</th><th>Description</th><th>IP</th><th>Date/Time</th></tr>
        </thead>
        <tbody>
        <?php foreach($actLog as $l):
            $logUser = trim(($l['firstname']??'').' '.($l['lastname']??'')) ?: 'System';
            $logModule = htmlspecialchars($l['module'] ?? '—', ENT_QUOTES, 'UTF-8');
            $logAction = htmlspecialchars($l['action'] ?? '—', ENT_QUOTES, 'UTF-8');
            $logDesc   = htmlspecialchars(mb_substr($l['description'] ?? '—', 0, 80), ENT_QUOTES, 'UTF-8');
            $logIp     = htmlspecialchars($l['ip_address'] ?? '—', ENT_QUOTES, 'UTF-8');
            $logTime   = !empty($l['created_at']) ? date('d M Y H:i', strtotime($l['created_at'])) : '—';
        ?>
        <tr>
            <td><?= (int)$l['id'] ?></td>
            <td><?= htmlspecialchars($logUser, ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= $logModule ?></td>
            <td><?= $logAction ?></td>
            <td><?= $logDesc ?></td>
            <td><?= $logIp ?></td>
            <td><?= $logTime ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($actLog)): ?><tr><td colspan="7" class="text-center py-8 text-gray-400">No activity recorded yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- E-COMMERCE STOREFRONT -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-ecommerce" class="tab-panel <?= $tab!=='ecommerce'?'hidden':'' ?>">
<div class="space-y-5">
    <div class="card">
        <h2 class="font-bold text-gray-700 text-lg mb-5">🛒 E-Commerce Storefront Settings</h2>
        <form id="ecomForm" class="space-y-5">
            <input type="hidden" name="action" value="save_ecommerce">
            <!-- Mode -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="label">Store Mode</label>
                    <div class="flex gap-3 mt-1">
                        <?php foreach(['catalog'=>'Catalog Only (no orders)','checkout'=>'Full Checkout (take orders)'] as $v=>$l): ?>
                        <label class="flex items-center gap-2 cursor-pointer text-sm">
                            <input type="radio" name="ecom_mode" value="<?= $v ?>" <?= $ecomSettings['ecom_mode']===$v?'checked':'' ?> class="accent-slate-700">
                            <?= $l ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div><label class="label">Products per Page</label>
                    <select name="ecom_products_per_page" class="inp">
                        <?php foreach([8,12,16,24,36] as $n): ?><option value="<?= $n ?>" <?= $ecomSettings['ecom_products_per_page']==(string)$n?'selected':'' ?>><?= $n ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="label">Store Title</label><input name="ecom_store_title" class="inp" value="<?= htmlspecialchars($ecomSettings['ecom_store_title']) ?>"></div>
                <div><label class="label">Hero Banner Text</label><input name="ecom_banner_text" class="inp" value="<?= htmlspecialchars($ecomSettings['ecom_banner_text']) ?>"></div>
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="label">Primary Color</label>
                    <div class="flex gap-2 items-center">
                        <input type="color" name="ecom_primary_color" id="colorPicker" value="<?= htmlspecialchars($ecomSettings['ecom_primary_color']) ?>" class="h-10 w-16 rounded border border-gray-300 cursor-pointer">
                        <input id="colorHex" class="inp" value="<?= htmlspecialchars($ecomSettings['ecom_primary_color']) ?>" readonly>
                    </div>
                </div>
                <div class="flex flex-col gap-3 justify-end pb-1">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="hidden" name="ecom_show_out_of_stock" value="0">
                        <input type="checkbox" name="ecom_show_out_of_stock" value="1" <?= $ecomSettings['ecom_show_out_of_stock']==='1'?'checked':'' ?> class="rounded accent-slate-700">
                        Show Out-of-Stock Products
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="hidden" name="ecom_allow_backorders" value="0">
                        <input type="checkbox" name="ecom_allow_backorders" value="1" <?= $ecomSettings['ecom_allow_backorders']==='1'?'checked':'' ?> class="rounded accent-slate-700">
                        Allow Backorders
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="hidden" name="ecom_show_prices" value="0">
                        <input type="checkbox" name="ecom_show_prices" value="1" <?= $ecomSettings['ecom_show_prices']==='1'?'checked':'' ?> class="rounded accent-slate-700">
                        Show Prices Publicly
                    </label>
                </div>
            </div>
            <div id="ecomResult"></div>
            <div class="flex gap-3">
                <button type="submit" class="save-btn">💾 Save E-Commerce Settings</button>
                <a href="../index.php" target="_blank" class="border border-slate-400 text-slate-700 px-4 py-2 rounded-xl text-sm font-semibold hover:bg-slate-50 transition">🔗 View Storefront</a>
            </div>
        </form>
    </div>

    <!-- Storefront Preview -->
    <div class="card">
        <h2 class="font-bold text-gray-700 text-lg mb-4">Storefront Preview</h2>
        <div id="storePreview" class="border border-gray-200 rounded-xl overflow-hidden">
            <!-- Simulated storefront header -->
            <div id="previewHeader" class="p-4 text-white text-center" style="background:<?= htmlspecialchars($ecomSettings['ecom_primary_color']) ?>">
                <h3 class="text-xl font-bold"><?= htmlspecialchars($ecomSettings['ecom_store_title']) ?></h3>
                <p class="text-sm opacity-90 mt-1"><?= htmlspecialchars($ecomSettings['ecom_banner_text']) ?></p>
            </div>
            <div class="p-4 bg-gray-50">
                <div class="grid grid-cols-3 gap-3">
                    <?php $previewProds=$pdo->query("SELECT * FROM products WHERE is_active=1 AND quantity>0 LIMIT 3")->fetchAll();
                    foreach($previewProds as $pp): ?>
                    <div class="bg-white rounded-lg border border-gray-200 p-3 text-center shadow-sm">
                        <div class="w-full h-16 bg-gray-100 rounded-lg mb-2 flex items-center justify-center text-2xl">📦</div>
                        <p class="font-semibold text-xs text-gray-800 truncate"><?= htmlspecialchars($pp['item_name']) ?></p>
                        <?php if($ecomSettings['ecom_show_prices']==='1'): ?>
                        <p class="font-bold text-sm mt-1" style="color:<?= htmlspecialchars($ecomSettings['ecom_primary_color']) ?>"><?= $currencySymbol.number_format((float)$pp['selling_price'],2) ?></p>
                        <?php endif; ?>
                        <button class="mt-2 text-xs text-white px-3 py-1 rounded-full w-full" style="background:<?= htmlspecialchars($ecomSettings['ecom_primary_color']) ?>">
                            <?= $ecomSettings['ecom_mode']==='checkout'?'Add to Cart':'View'?>
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="text-center text-xs text-gray-400 mt-3">Showing <?= count($previewProds) ?> of <?= $pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn() ?> products</p>
            </div>
        </div>
    </div>
</div>
</div>

</main>

<!-- ══════════════ MODALS ══════════════ -->

<!-- Location Modal -->
<div id="locModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Business Location</h3>
    <form id="locForm" class="space-y-3">
        <input type="hidden" name="action" value="save_location">
        <input type="hidden" name="id" id="locId" value="0">
        <div><label class="label">Location Name *</label><input name="name" id="locName" class="inp" required></div>
        <div><label class="label">Address</label><textarea name="address" id="locAddress" class="inp h-16"></textarea></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">City</label><input name="city" id="locCity" class="inp"></div>
            <div><label class="label">Phone</label><input name="phone" id="locPhone" class="inp"></div>
        </div>
        <div><label class="label">Email</label><input name="email" id="locEmail" type="email" class="inp"></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 save-btn">Save</button>
            <button type="button" onclick="closeModal('locModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Tax Rate Modal -->
<div id="taxModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Tax Rate</h3>
    <form id="taxForm" class="space-y-3">
        <input type="hidden" name="action" value="save_tax_rate">
        <input type="hidden" name="id" id="taxId" value="0">
        <div><label class="label">Name</label><input name="name" id="taxName" class="inp" required placeholder="e.g. VAT 15%"></div>
        <div><label class="label">Rate (%)</label><input name="rate_percent" id="taxRate" type="number" step="0.01" class="inp" required></div>
        <div class="flex gap-6">
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="is_default" id="taxDefault" value="1" class="rounded">
                Set as Default
            </label>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="is_active" id="taxActive" value="1" checked class="rounded">
                Active
            </label>
        </div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 save-btn">Save</button>
            <button type="button" onclick="closeModal('taxModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Notification Template Modal -->
<div id="templateModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xl mx-4 p-6 max-h-[90vh] overflow-y-auto">
    <h3 class="text-lg font-bold mb-4">Notification Template</h3>
    <form id="templateForm" class="space-y-3">
        <input type="hidden" name="action" value="save_template">
        <input type="hidden" name="id" id="tmplId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Name</label><input name="name" id="tmplName" class="inp" required></div>
            <div><label class="label">Type</label>
                <select name="type" id="tmplType" class="inp">
                    <option value="email">Email</option><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option>
                </select>
            </div>
        </div>
        <div><label class="label">Subject (email only)</label><input name="subject" id="tmplSubject" class="inp" placeholder="Leave blank for SMS/WhatsApp"></div>
        <div><label class="label">Body</label><textarea name="body" id="tmplBody" class="inp h-32" required></textarea></div>
        <div>
            <label class="label">Available Variables (JSON array)</label>
            <input name="variables" id="tmplVars" class="inp font-mono text-xs" placeholder='["customer_name","total_amount","shop_name"]'>
            <p class="text-xs text-gray-400 mt-1">Use <code>{{variable_name}}</code> in the body to insert dynamic values.</p>
        </div>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" name="is_active" id="tmplActive" value="1" checked class="rounded">
            Active
        </label>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 save-btn">Save Template</button>
            <button type="button" onclick="closeModal('templateModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm">Cancel</button>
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
$('#tblTaxRates').DataTable({pageLength:10,dom:'frtip'});
$('#tblActivity').DataTable({pageLength:25,dom:'Bfrtip',buttons:['csv','excel'],order:[[0,'desc']]});

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

function showResult(id,j){
    const el=document.getElementById(id);
    if(!el) return;
    el.innerHTML=`<div class="p-3 ${j.ok?'bg-green-50 text-green-700 border-green-200':'bg-red-50 text-red-700 border-red-200'} border rounded-lg text-sm mt-2">${j.ok?'✅ '+j.msg:'❌ '+j.msg}</div>`;
    if(j.ok) setTimeout(()=>el.innerHTML='',4000);
}

/* ── Settings Forms ── */
['businessForm','invoiceForm','barcodeForm','ecomForm'].forEach((fid,i)=>{
    const resIds=['bizResult','invResult','barcodeResult','ecomResult'];
    const f=document.getElementById(fid);
    if(!f) return;
    f.addEventListener('submit',async e=>{
        e.preventDefault();
        const r=await fetch('',{method:'POST',body:new FormData(e.target)});
        const j=await r.json(); showResult(resIds[i],j);
    });
});

/* ── Color Picker ── */
const cp=document.getElementById('colorPicker'),ch=document.getElementById('colorHex');
if(cp&&ch){
    cp.addEventListener('input',()=>{
        ch.value=cp.value;
        document.getElementById('previewHeader').style.background=cp.value;
    });
}

/* ── Location ── */
function openLocModal(l=null){
    document.getElementById('locId').value=l?l.id:0;
    document.getElementById('locName').value=l?l.name:'';
    document.getElementById('locAddress').value=l?l.address:'';
    document.getElementById('locCity').value=l?l.city:'';
    document.getElementById('locPhone').value=l?l.phone:'';
    document.getElementById('locEmail').value=l?l.email:'';
    openModal('locModal');
}
document.getElementById('locForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function deleteLoc(id){if(!confirm('Archive location?'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_location',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Tax Rates ── */
function openTaxModal(t=null){
    document.getElementById('taxId').value=t?t.id:0;
    document.getElementById('taxName').value=t?t.name:'';
    document.getElementById('taxRate').value=t?t.rate_percent:'';
    document.getElementById('taxDefault').checked=t&&t.is_default==1;
    document.getElementById('taxActive').checked=!t||t.is_active==1;
    openModal('taxModal');
}
document.getElementById('taxForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delTax(id){if(!confirm('Delete tax rate?'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_tax_rate',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload(); else alert('Cannot delete default rate')});
}

/* ── Templates ── */
function openTemplateModal(t=null){
    document.getElementById('tmplId').value=t?t.id:0;
    document.getElementById('tmplName').value=t?t.name:'';
    document.getElementById('tmplType').value=t?t.type:'email';
    document.getElementById('tmplSubject').value=t?t.subject:'';
    document.getElementById('tmplBody').value=t?t.body:'';
    document.getElementById('tmplVars').value=t?t.variables:'[]';
    document.getElementById('tmplActive').checked=!t||t.is_active==1;
    openModal('templateModal');
}
document.getElementById('templateForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delTemplate(id){if(!confirm('Delete template?'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_template',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Activity Log ── */
function clearLog(){
    const days=document.getElementById('clearDays').value;
    if(!confirm(`Clear activity log entries older than ${days} days?`)) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'clear_activity_log',days})})
        .then(r=>r.json()).then(j=>{alert(j.msg);if(j.ok)location.reload();});
}

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>