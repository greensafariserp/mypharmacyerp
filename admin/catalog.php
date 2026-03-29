<?php
/**
 * QuickPOS ERP – Catalog (admin/catalog.php)
 * Tabs: Products | Add Product | Variations | Categories | Brands | Units
 *       Warranties | Price Groups | Update Price | Import | Print Labels
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.User.php';
check_login();
check_role(['admin']);

global $pdo;
$tab = $_GET['tab'] ?? 'products';
$currencySymbol = $currencySymbol ?? 'R';

/* ── AJAX / POST ──────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    try {

        /* ── Products ── */
        if ($action === 'save_product') {
            $id = (int)($_POST['id'] ?? 0);
            $d = [
                'item_name'    => trim($_POST['item_name'] ?? ''),
                'generic_name' => trim($_POST['generic_name'] ?? ''),
                'sku'          => trim($_POST['sku'] ?? ''),
                'category_id'  => (int)($_POST['category_id'] ?? 0) ?: null,
                'cost_price'   => (float)($_POST['cost_price'] ?? 0),
                'selling_price'=> (float)($_POST['selling_price'] ?? 0),
                'quantity'     => (int)($_POST['quantity'] ?? 0),
                'description'  => trim($_POST['description'] ?? ''),
                'is_active'    => (int)($_POST['is_active'] ?? 1),
                'is_prescription_only' => (int)($_POST['is_prescription_only'] ?? 0),
            ];
            if (empty($d['item_name'])) { echo json_encode(['ok'=>false,'msg'=>'Name required']); exit; }
            if ($id) {
                $sets = implode(',', array_map(fn($k) => "`$k`=:$k", array_keys($d)));
                $pdo->prepare("UPDATE products SET $sets WHERE id=:id")->execute(array_merge($d, ['id'=>$id]));
            } else {
                $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($d)));
                $vals = implode(',', array_map(fn($k) => ":$k", array_keys($d)));
                $pdo->prepare("INSERT INTO products ($cols) VALUES ($vals)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_product') {
            $pdo->prepare("UPDATE products SET is_active=0 WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'update_price') {
            $id   = (int)$_POST['id'];
            $cost = (float)$_POST['cost_price'];
            $sell = (float)$_POST['selling_price'];
            $pdo->prepare("UPDATE products SET cost_price=?,selling_price=? WHERE id=?")->execute([$cost,$sell,$id]);
            echo json_encode(['ok'=>true]);

        /* ── Categories ── */
        } elseif ($action === 'save_category') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['category_name'] ?? '');
            if ($id) {
                $pdo->prepare("UPDATE categories SET category_name=? WHERE id=?")->execute([$name,$id]);
            } else {
                $pdo->prepare("INSERT INTO categories (category_name) VALUES (?)")->execute([$name]);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_category') {
            $pdo->prepare("DELETE FROM categories WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        /* ── Brands ── */
        } elseif ($action === 'save_brand') {
            $id = (int)($_POST['id'] ?? 0);
            $d  = ['name'=>trim($_POST['name']??''), 'description'=>trim($_POST['description']??'')];
            if ($id) {
                $pdo->prepare("UPDATE brands SET name=:name,description=:description WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO brands (name,description) VALUES (:name,:description)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_brand') {
            $pdo->prepare("DELETE FROM brands WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        /* ── Units ── */
        } elseif ($action === 'save_unit') {
            $id = (int)($_POST['id'] ?? 0);
            $d  = ['name'=>trim($_POST['name']??''), 'abbreviation'=>trim($_POST['abbreviation']??'')];
            if ($id) {
                $pdo->prepare("UPDATE units SET name=:name,abbreviation=:abbreviation WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO units (name,abbreviation) VALUES (:name,:abbreviation)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_unit') {
            $pdo->prepare("DELETE FROM units WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        /* ── Warranties ── */
        } elseif ($action === 'save_warranty') {
            $id = (int)($_POST['id'] ?? 0);
            $d  = ['name'=>trim($_POST['name']??''),'duration_months'=>(int)($_POST['duration_months']??12),'description'=>trim($_POST['description']??'')];
            if ($id) {
                $pdo->prepare("UPDATE warranties SET name=:name,duration_months=:duration_months,description=:description WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO warranties (name,duration_months,description) VALUES (:name,:duration_months,:description)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_warranty') {
            $pdo->prepare("DELETE FROM warranties WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        /* ── Price Groups ── */
        } elseif ($action === 'save_price_group') {
            $id = (int)($_POST['id'] ?? 0);
            $d  = ['name'=>trim($_POST['name']??''), 'description'=>trim($_POST['description']??'')];
            if ($id) {
                $pdo->prepare("UPDATE selling_price_groups SET name=:name,description=:description WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO selling_price_groups (name,description) VALUES (:name,:description)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        /* ── Variations ── */
        } elseif ($action === 'save_variation') {
            $id = (int)($_POST['id'] ?? 0);
            $d  = ['product_id'=>(int)$_POST['product_id'],'variation_name'=>trim($_POST['variation_name']??''),
                   'variation_value'=>trim($_POST['variation_value']??''),
                   'additional_price'=>(float)($_POST['additional_price']??0),
                   'sku'=>trim($_POST['sku']??''), 'quantity'=>(int)($_POST['quantity']??0)];
            if ($id) {
                $pdo->prepare("UPDATE product_variations SET product_id=:product_id,variation_name=:variation_name,variation_value=:variation_value,additional_price=:additional_price,sku=:sku,quantity=:quantity WHERE id=:id")->execute(array_merge($d,['id'=>$id]));
            } else {
                $pdo->prepare("INSERT INTO product_variations (product_id,variation_name,variation_value,additional_price,sku,quantity) VALUES (:product_id,:variation_name,:variation_value,:additional_price,:sku,:quantity)")->execute($d);
            }
            echo json_encode(['ok'=>true]);

        } elseif ($action === 'delete_variation') {
            $pdo->prepare("DELETE FROM product_variations WHERE id=?")->execute([$_POST['id']]);
            echo json_encode(['ok'=>true]);

        /* ── Import Products CSV ── */
        } elseif ($action === 'import_products') {
            $count = 0; $errors = [];
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
                $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = array_map('strtolower', fgetcsv($fh));
                while (($row = fgetcsv($fh)) !== false) {
                    $m = array_combine($header, array_pad($row, count($header), ''));
                    try {
                        $pdo->prepare("INSERT INTO products (item_name,sku,cost_price,selling_price,quantity,description) VALUES (?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE cost_price=VALUES(cost_price),selling_price=VALUES(selling_price),quantity=VALUES(quantity)")
                            ->execute([$m['item_name']??$m['name']??'', $m['sku']??'',
                                       (float)($m['cost_price']??0), (float)($m['selling_price']??0),
                                       (int)($m['quantity']??0), $m['description']??'']);
                        $count++;
                    } catch (Exception $e) { $errors[] = $e->getMessage(); }
                }
                fclose($fh);
            }
            echo json_encode(['ok'=>true,'msg'=>"Imported $count products.".($errors?" Errors: ".count($errors):'')]);

        /* ── Import Opening Stock ── */
        } elseif ($action === 'import_opening_stock') {
            $count = 0;
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === 0) {
                $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
                $header = array_map('strtolower', fgetcsv($fh));
                while (($row = fgetcsv($fh)) !== false) {
                    $m = array_combine($header, array_pad($row, count($header), ''));
                    $sku = trim($m['sku']??'');
                    $qty = (int)($m['quantity']??$m['qty']??0);
                    if ($sku && $qty) {
                        $pdo->prepare("UPDATE products SET quantity=? WHERE sku=?")->execute([$qty,$sku]);
                        $count++;
                    }
                }
                fclose($fh);
            }
            echo json_encode(['ok'=>true,'msg'=>"Updated $count product stock levels."]);
        }

    } catch (Exception $e) {
        echo json_encode(['ok'=>false,'msg'=>$e->getMessage()]);
    }
    exit;
}

/* ── Load data ──────────────────────────────────────────────── */
$products   = $pdo->query("SELECT p.*,c.category_name FROM products p LEFT JOIN categories c ON p.category_id=c.id WHERE p.is_active=1 ORDER BY p.item_name")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY category_name")->fetchAll();
$brands     = $pdo->query("SELECT * FROM brands ORDER BY name")->fetchAll();
$units      = $pdo->query("SELECT * FROM units ORDER BY name")->fetchAll();
$warranties = $pdo->query("SELECT * FROM warranties ORDER BY name")->fetchAll();
$priceGrps  = $pdo->query("SELECT * FROM selling_price_groups ORDER BY name")->fetchAll();
$variations = $pdo->query("SELECT pv.*,p.item_name FROM product_variations pv JOIN products p ON pv.product_id=p.id ORDER BY p.item_name,pv.variation_name")->fetchAll();

$totalProducts  = count($products);
$totalStockValue= array_sum(array_map(fn($p)=>$p['quantity']*$p['cost_price'], $products));
$lowStockCount  = count(array_filter($products, fn($p)=>$p['quantity']<=5));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<script src="../assets/js/theme.js"></script>
<link rel="stylesheet" href="../assets/css/themes.css">
<style>body{background:var(--bg)!important;color:var(--text)!important}.bg-white{background:var(--card)!important;color:var(--text)!important}table thead{background:var(--surface2)!important}table tbody tr:hover td{background:var(--surface2)!important}.border{border-color:var(--border)!important}.text-gray-700,.text-gray-800,.text-gray-900{color:var(--text)!important}.text-gray-400,.text-gray-500,.text-gray-600{color:var(--muted)!important}</style><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Catalog | QuickPOS</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
<style>
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text)}
.tab-btn{padding:.45rem 1rem;border-radius:.5rem;font-size:.8rem;font-weight:600;cursor:pointer;transition:all .15s;white-space:nowrap}
.tab-btn.active{background:#059669;color:#fff}
.tab-btn:not(.active){background:#d1fae5;color:#065f46}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:100;align-items:center;justify-content:center}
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

<!-- KPIs -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <?php $kpis=[
        ['l'=>'Active Products', 'v'=>$totalProducts,                                     'c'=>'bg-emerald-50 text-emerald-700','i'=>'📦'],
        ['l'=>'Stock Value',     'v'=>$currencySymbol.number_format($totalStockValue,2),  'c'=>'bg-teal-50 text-teal-700',     'i'=>'💰'],
        ['l'=>'Low Stock',       'v'=>$lowStockCount,                                     'c'=>'bg-amber-50 text-amber-700',   'i'=>'⚠️'],
        ['l'=>'Categories',      'v'=>count($categories),                                 'c'=>'bg-cyan-50 text-cyan-700',     'i'=>'🏷'],
    ]; foreach($kpis as $k): ?>
    <div class="<?= $k['c'] ?> rounded-xl p-4 flex items-center gap-3">
        <span class="text-2xl"><?= $k['i'] ?></span>
        <div><p class="text-xs opacity-70"><?= $k['l'] ?></p><p class="text-xl font-bold"><?= $k['v'] ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Tab Bar -->
<div class="flex flex-wrap gap-1.5 mb-6 bg-emerald-50 p-3 rounded-xl border border-emerald-100">
    <?php $tabs=['products'=>'📋 Products','add'=>'➕ Add Product','update_price'=>'💲 Update Price',
                 'variations'=>'🔀 Variations','categories'=>'🏷 Categories','brands'=>'™ Brands',
                 'units'=>'📐 Units','warranties'=>'🛡 Warranties','price_groups'=>'💎 Price Groups',
                 'import'=>'📥 Import','labels'=>'🏷 Print Labels'];
    foreach($tabs as $k=>$v): ?>
    <button class="tab-btn <?= $tab===$k?'active':'' ?>" onclick="switchTab('<?= $k ?>')"><?= $v ?></button>
    <?php endforeach; ?>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: PRODUCTS LIST -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-products" class="tab-panel <?= $tab!=='products'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">All Active Products (<?= $totalProducts ?>)</h2>
        <button onclick="switchTabDirect('add')" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Product</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblProducts" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>SKU</th><th>Name</th><th>Category</th><th>Cost</th><th>Sell Price</th><th>Qty</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($products as $p): ?>
        <tr>
            <td><?= $p['id'] ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
            <td class="font-medium max-w-xs truncate"><?= htmlspecialchars($p['item_name']) ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs bg-emerald-100 text-emerald-700"><?= htmlspecialchars($p['category_name']??'—') ?></span></td>
            <td><?= $currencySymbol.number_format((float)$p['cost_price'],2) ?></td>
            <td class="font-semibold"><?= $currencySymbol.number_format((float)$p['selling_price'],2) ?></td>
            <td class="font-bold <?= $p['quantity']==0?'text-red-600':($p['quantity']<=5?'text-amber-600':'text-emerald-700') ?>"><?= $p['quantity'] ?></td>
            <td><span class="px-2 py-0.5 rounded-full text-xs <?= $p['is_active']?'bg-green-100 text-green-700':'bg-gray-100 text-gray-500' ?>"><?= $p['is_active']?'Active':'Inactive' ?></span></td>
            <td class="whitespace-nowrap">
                <button onclick='openProductModal(<?= json_encode($p) ?>)' class="text-emerald-600 hover:underline text-xs mr-1">Edit</button>
                <button onclick="openPriceModal(<?= $p['id'].','.floatval($p['cost_price']).','.floatval($p['selling_price']) ?>)" class="text-blue-500 hover:underline text-xs mr-1">Price</button>
                <button onclick="delProduct(<?= $p['id'] ?>)" class="text-red-400 hover:underline text-xs">Archive</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: ADD / EDIT PRODUCT (inline form) -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-add" class="tab-panel <?= $tab!=='add'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 max-w-2xl">
    <h2 class="font-bold text-gray-700 text-lg mb-5">Add New Product</h2>
    <form id="addProductForm" class="space-y-4">
        <input type="hidden" name="action" value="save_product">
        <input type="hidden" name="id" value="0">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="label">Product Name *</label><input name="item_name" class="inp" required></div>
            <div><label class="label">Generic / Alt Name</label><input name="generic_name" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label">SKU / Barcode</label><input name="sku" class="inp" placeholder="Auto-generate if blank"></div>
            <div><label class="label">Category</label>
                <select name="category_id" class="inp">
                    <option value="">— None —</option>
                    <?php foreach($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-3 gap-4">
            <div><label class="label">Cost Price</label><input name="cost_price" type="number" step="0.01" class="inp" value="0" required></div>
            <div><label class="label">Selling Price</label><input name="selling_price" type="number" step="0.01" class="inp" value="0" required></div>
            <div><label class="label">Opening Stock Qty</label><input name="quantity" type="number" class="inp" value="0"></div>
        </div>
        <div><label class="label">Description</label><textarea name="description" class="inp h-20"></textarea></div>
        <div class="flex gap-6">
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="is_prescription_only" value="1" class="rounded">
                <span>Prescription Only</span>
            </label>
            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded">
                <span>Active</span>
            </label>
        </div>
        <div id="addProdResult"></div>
        <button type="submit" class="w-full sm:w-auto bg-emerald-600 text-white px-8 py-2.5 rounded-xl font-bold hover:bg-emerald-700 transition">Save Product</button>
    </form>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: UPDATE PRICE -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-update_price" class="tab-panel <?= $tab!=='update_price'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">Update Prices</h2>
    <p class="text-sm text-gray-500 mb-4">Click <strong>Edit Price</strong> on any row to update cost and selling price inline.</p>
    <div class="overflow-x-auto">
    <table id="tblPrices" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>SKU</th><th>Product</th><th>Category</th><th>Cost Price</th><th>Sell Price</th><th>Margin %</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($products as $p):
            $margin = $p['selling_price']>0 ? round((($p['selling_price']-$p['cost_price'])/$p['selling_price'])*100,1) : 0; ?>
        <tr id="prow-<?= $p['id'] ?>">
            <td><?= $p['id'] ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($p['sku']??'—') ?></td>
            <td class="font-medium"><?= htmlspecialchars($p['item_name']) ?></td>
            <td><?= htmlspecialchars($p['category_name']??'—') ?></td>
            <td id="cost-<?= $p['id'] ?>" class="font-semibold"><?= $currencySymbol.number_format((float)$p['cost_price'],2) ?></td>
            <td id="sell-<?= $p['id'] ?>" class="font-semibold text-emerald-700"><?= $currencySymbol.number_format((float)$p['selling_price'],2) ?></td>
            <td class="<?= $margin>=30?'text-green-600':($margin>=15?'text-amber-600':'text-red-500') ?> font-semibold"><?= $margin ?>%</td>
            <td><button onclick="openPriceModal(<?= $p['id'].','.floatval($p['cost_price']).','.floatval($p['selling_price']) ?>)" class="text-blue-600 hover:underline text-xs">Edit Price</button></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: VARIATIONS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-variations" class="tab-panel <?= $tab!=='variations'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Product Variations (<?= count($variations) ?>)</h2>
        <button onclick="openVarModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Variation</button>
    </div>
    <div class="overflow-x-auto">
    <table id="tblVariations" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase">
            <tr><th>ID</th><th>Product</th><th>Variation</th><th>Value</th><th>SKU</th><th>Extra Price</th><th>Qty</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($variations as $v): ?>
        <tr>
            <td><?= $v['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($v['item_name']) ?></td>
            <td><span class="px-2 py-0.5 bg-purple-100 text-purple-700 rounded-full text-xs"><?= htmlspecialchars($v['variation_name']) ?></span></td>
            <td><?= htmlspecialchars($v['variation_value']) ?></td>
            <td class="font-mono text-xs"><?= htmlspecialchars($v['sku']??'—') ?></td>
            <td><?= $v['additional_price']>0?'+'.$currencySymbol.number_format((float)$v['additional_price'],2):'—' ?></td>
            <td class="font-bold"><?= $v['quantity'] ?></td>
            <td>
                <button onclick='openVarModal(<?= json_encode($v) ?>)' class="text-emerald-600 hover:underline text-xs mr-1">Edit</button>
                <button onclick="delVar(<?= $v['id'] ?>)" class="text-red-400 hover:underline text-xs">Del</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: CATEGORIES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-categories" class="tab-panel <?= $tab!=='categories'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Product Categories (<?= count($categories) ?>)</h2>
        <button onclick="openCatModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Category</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($categories as $c):
        $cnt=$pdo->query("SELECT COUNT(*) FROM products WHERE category_id={$c['id']} AND is_active=1")->fetchColumn(); ?>
    <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-4 flex justify-between items-center">
        <div>
            <p class="font-bold text-gray-800"><?= htmlspecialchars($c['category_name']) ?></p>
            <p class="text-xs text-emerald-700 mt-1"><?= $cnt ?> product<?= $cnt!=1?'s':'' ?></p>
        </div>
        <div class="flex gap-2">
            <button onclick='openCatModal(<?= json_encode($c) ?>)' class="text-emerald-600 text-xs hover:underline">Edit</button>
            <button onclick="delCat(<?= $c['id'] ?>)" class="text-red-400 text-xs hover:underline">Del</button>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: BRANDS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-brands" class="tab-panel <?= $tab!=='brands'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Brands (<?= count($brands) ?>)</h2>
        <button onclick="openBrandModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Brand</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <?php foreach ($brands as $b): ?>
    <div class="border border-gray-200 rounded-xl p-4 flex flex-col gap-2">
        <div class="w-10 h-10 bg-emerald-100 rounded-full flex items-center justify-center text-lg">™</div>
        <p class="font-bold text-gray-800"><?= htmlspecialchars($b['name']) ?></p>
        <p class="text-xs text-gray-500"><?= htmlspecialchars($b['description']??'') ?></p>
        <div class="flex gap-2 mt-auto">
            <button onclick='openBrandModal(<?= json_encode($b) ?>)' class="text-emerald-600 text-xs hover:underline">Edit</button>
            <button onclick="delBrand(<?= $b['id'] ?>)" class="text-red-400 text-xs hover:underline">Delete</button>
        </div>
    </div>
    <?php endforeach; ?>
    <?php if(empty($brands)): ?>
    <div class="col-span-4 text-center py-12 text-gray-400">No brands yet. <button onclick="openBrandModal()" class="text-emerald-600 underline">Add first brand</button></div>
    <?php endif; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: UNITS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-units" class="tab-panel <?= $tab!=='units'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Units of Measure (<?= count($units) ?>)</h2>
        <button onclick="openUnitModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Unit</button>
    </div>
    <table id="tblUnits" class="w-full display compact">
        <thead class="bg-gray-50 text-xs text-gray-600 uppercase"><tr><th>ID</th><th>Name</th><th>Abbreviation</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($units as $u): ?>
        <tr>
            <td><?= $u['id'] ?></td>
            <td class="font-medium"><?= htmlspecialchars($u['name']) ?></td>
            <td><code class="bg-gray-100 px-2 py-0.5 rounded text-xs"><?= htmlspecialchars($u['abbreviation']) ?></code></td>
            <td>
                <button onclick='openUnitModal(<?= json_encode($u) ?>)' class="text-emerald-600 hover:underline text-xs mr-1">Edit</button>
                <button onclick="delUnit(<?= $u['id'] ?>)" class="text-red-400 hover:underline text-xs">Del</button>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: WARRANTIES -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-warranties" class="tab-panel <?= $tab!=='warranties'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Warranties (<?= count($warranties) ?>)</h2>
        <button onclick="openWarrantyModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Warranty</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <?php foreach ($warranties as $w): ?>
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4">
        <div class="flex justify-between items-start">
            <div>
                <p class="font-bold text-gray-800">🛡 <?= htmlspecialchars($w['name']) ?></p>
                <p class="text-2xl font-bold text-blue-600 mt-1"><?= $w['duration_months'] ?> <span class="text-sm font-normal text-gray-500">months</span></p>
                <p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($w['description']??'') ?></p>
            </div>
            <div class="flex gap-2">
                <button onclick='openWarrantyModal(<?= json_encode($w) ?>)' class="text-blue-600 text-xs hover:underline">Edit</button>
                <button onclick="delWarranty(<?= $w['id'] ?>)" class="text-red-400 text-xs hover:underline">Del</button>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: PRICE GROUPS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-price_groups" class="tab-panel <?= $tab!=='price_groups'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex justify-between items-center mb-4">
        <h2 class="font-semibold text-gray-700">Selling Price Groups (<?= count($priceGrps) ?>)</h2>
        <button onclick="openPGModal()" class="bg-emerald-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">+ Add Group</button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <?php foreach ($priceGrps as $g): ?>
    <div class="bg-gradient-to-br from-emerald-50 to-teal-50 border border-emerald-100 rounded-xl p-4 flex justify-between items-center">
        <div>
            <p class="font-bold text-gray-800 text-lg">💎 <?= htmlspecialchars($g['name']) ?></p>
            <p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars($g['description']??'') ?></p>
        </div>
        <button onclick='openPGModal(<?= json_encode($g) ?>)' class="text-emerald-600 text-xs hover:underline">Edit</button>
    </div>
    <?php endforeach; ?>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: IMPORT -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-import" class="tab-panel <?= $tab!=='import'?'hidden':'' ?>">
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

    <!-- Import Products -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="font-semibold text-gray-700 mb-1">Import Products</h2>
        <p class="text-xs text-gray-500 mb-4">CSV: <code class="bg-gray-100 px-1 rounded">item_name, sku, cost_price, selling_price, quantity, description</code></p>
        <form id="importProdForm" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="action" value="import_products">
            <div><label class="label">CSV File</label><input type="file" name="csv_file" accept=".csv" class="inp" required></div>
            <button type="submit" class="w-full bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-emerald-700">Import Products</button>
        </form>
        <div id="impProdResult" class="mt-3"></div>
        <div class="mt-4 pt-4 border-t">
            <a href="data:text/csv;charset=utf-8,item_name,sku,cost_price,selling_price,quantity,description%0AParacetamol 500mg,SKU001,5.00,12.00,100,Pain reliever"
               download="products_template.csv"
               class="inline-block border border-emerald-300 text-emerald-700 text-sm px-4 py-1.5 rounded-lg hover:bg-emerald-50">⬇ Download Template</a>
        </div>
    </div>

    <!-- Import Opening Stock -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h2 class="font-semibold text-gray-700 mb-1">Import Opening Stock</h2>
        <p class="text-xs text-gray-500 mb-4">CSV: <code class="bg-gray-100 px-1 rounded">sku, quantity</code> — updates existing products by SKU</p>
        <form id="importStockForm" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="action" value="import_opening_stock">
            <div><label class="label">CSV File</label><input type="file" name="csv_file" accept=".csv" class="inp" required></div>
            <button type="submit" class="w-full bg-teal-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-teal-700">Import Stock</button>
        </form>
        <div id="impStockResult" class="mt-3"></div>
        <div class="mt-4 pt-4 border-t">
            <a href="data:text/csv;charset=utf-8,sku,quantity%0ASKU001,100%0ASKU002,50"
               download="opening_stock_template.csv"
               class="inline-block border border-teal-300 text-teal-700 text-sm px-4 py-1.5 rounded-lg hover:bg-teal-50">⬇ Download Template</a>
        </div>
    </div>
</div>
</div>

<!-- ═══════════════════════════════════════════════════════════ -->
<!-- TAB: PRINT LABELS -->
<!-- ═══════════════════════════════════════════════════════════ -->
<div id="tab-labels" class="tab-panel <?= $tab!=='labels'?'hidden':'' ?>">
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h2 class="font-semibold text-gray-700 mb-4">🏷 Print Barcode / Price Labels</h2>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div>
            <div class="mb-3">
                <label class="label">Select Products</label>
                <select id="labelProductSel" class="inp" multiple size="10">
                    <?php foreach($products as $p): ?>
                    <option value="<?= $p['id'] ?>" data-name="<?= htmlspecialchars($p['item_name']) ?>" data-sku="<?= htmlspecialchars($p['sku']??'') ?>" data-price="<?= $p['selling_price'] ?>">
                        <?= htmlspecialchars($p['item_name']) ?> — <?= $currencySymbol.number_format((float)$p['selling_price'],2) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-400 mt-1">Hold Ctrl/Cmd to select multiple</p>
            </div>
            <div class="grid grid-cols-2 gap-3 mb-3">
                <div><label class="label">Label Size</label>
                    <select id="labelSize" class="inp">
                        <option value="small">Small (38×25mm)</option>
                        <option value="medium" selected>Medium (60×40mm)</option>
                        <option value="large">Large (100×50mm)</option>
                    </select>
                </div>
                <div><label class="label">Copies per Product</label>
                    <input id="labelCopies" type="number" min="1" value="1" class="inp">
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm mb-4 cursor-pointer">
                <input type="checkbox" id="labelShowBarcode" checked class="rounded">
                <span>Show barcode (SKU)</span>
            </label>
            <button onclick="generateLabels()" class="w-full bg-emerald-600 text-white py-2.5 rounded-xl font-bold hover:bg-emerald-700">Generate Labels</button>
        </div>
        <!-- Preview -->
        <div>
            <p class="label mb-2">Preview</p>
            <div id="labelPreview" class="border-2 border-dashed border-gray-200 rounded-xl min-h-64 p-4 bg-gray-50 flex flex-wrap gap-3 overflow-y-auto max-h-96">
                <p class="text-gray-400 text-sm m-auto">Select products and click Generate</p>
            </div>
            <button onclick="window.print()" class="mt-3 w-full border border-gray-300 text-gray-600 py-2 rounded-lg text-sm hover:bg-gray-50">🖨 Print</button>
        </div>
    </div>
</div>
</div>

</main>

<!-- ══════════════ MODALS ══════════════ -->

<!-- Product Modal -->
<div id="productModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-lg mx-4 p-6 max-h-[90vh] overflow-y-auto">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Edit Product</h3>
    <form id="productForm" class="space-y-3">
        <input type="hidden" name="action" value="save_product">
        <input type="hidden" name="id" id="prodId" value="0">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Name *</label><input name="item_name" id="pName" class="inp" required></div>
            <div><label class="label">Generic Name</label><input name="generic_name" id="pGeneric" class="inp"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">SKU</label><input name="sku" id="pSku" class="inp"></div>
            <div><label class="label">Category</label>
                <select name="category_id" id="pCat" class="inp">
                    <option value="">— None —</option>
                    <?php foreach($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div><label class="label">Cost Price</label><input name="cost_price" id="pCost" type="number" step="0.01" class="inp"></div>
            <div><label class="label">Sell Price</label><input name="selling_price" id="pSell" type="number" step="0.01" class="inp"></div>
            <div><label class="label">Quantity</label><input name="quantity" id="pQty" type="number" class="inp"></div>
        </div>
        <div><label class="label">Description</label><textarea name="description" id="pDesc" class="inp h-16"></textarea></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('productModal')" class="flex-1 border border-gray-300 py-2 rounded-lg text-sm text-gray-600">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Price Modal -->
<div id="priceModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Update Price</h3>
    <form id="priceForm" class="space-y-3">
        <input type="hidden" name="action" value="update_price">
        <input type="hidden" name="id" id="priceId">
        <div><label class="label">Cost Price</label><input name="cost_price" id="priceCost" type="number" step="0.01" class="inp" required></div>
        <div><label class="label">Selling Price</label><input name="selling_price" id="priceSell" type="number" step="0.01" class="inp" required></div>
        <div id="priceMargin" class="text-center text-sm font-semibold text-emerald-700 py-1"></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold">Update</button>
            <button type="button" onclick="closeModal('priceModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Variation Modal -->
<div id="varModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 p-6">
    <h3 class="text-lg font-bold mb-4 text-gray-800">Product Variation</h3>
    <form id="varForm" class="space-y-3">
        <input type="hidden" name="action" value="save_variation">
        <input type="hidden" name="id" id="varId" value="0">
        <div><label class="label">Product</label>
            <select name="product_id" id="varProd" class="inp">
                <?php foreach($products as $p): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['item_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Variation Name</label><input name="variation_name" id="varName" class="inp" placeholder="e.g. Color, Size"></div>
            <div><label class="label">Value</label><input name="variation_value" id="varValue" class="inp" placeholder="e.g. Red, XL"></div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">SKU</label><input name="sku" id="varSku" class="inp"></div>
            <div><label class="label">Extra Price</label><input name="additional_price" id="varPrice" type="number" step="0.01" class="inp" value="0"></div>
        </div>
        <div><label class="label">Quantity</label><input name="quantity" id="varQty" type="number" class="inp" value="0"></div>
        <div class="flex gap-2 pt-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('varModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Category Modal -->
<div id="catModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Category</h3>
    <form id="catForm" class="space-y-3">
        <input type="hidden" name="action" value="save_category">
        <input type="hidden" name="id" id="catId" value="0">
        <div><label class="label">Category Name</label><input name="category_name" id="catName" class="inp" required></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('catModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Brand Modal -->
<div id="brandModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Brand</h3>
    <form id="brandForm" class="space-y-3">
        <input type="hidden" name="action" value="save_brand">
        <input type="hidden" name="id" id="brandId" value="0">
        <div><label class="label">Brand Name</label><input name="name" id="brandName" class="inp" required></div>
        <div><label class="label">Description</label><textarea name="description" id="brandDesc" class="inp h-16"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('brandModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Unit Modal -->
<div id="unitModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Unit of Measure</h3>
    <form id="unitForm" class="space-y-3">
        <input type="hidden" name="action" value="save_unit">
        <input type="hidden" name="id" id="unitId" value="0">
        <div><label class="label">Name</label><input name="name" id="unitName" class="inp" required></div>
        <div><label class="label">Abbreviation</label><input name="abbreviation" id="unitAbbr" class="inp" required placeholder="e.g. kg, ml, ea"></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('unitModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Warranty Modal -->
<div id="warrantyModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Warranty</h3>
    <form id="warrantyForm" class="space-y-3">
        <input type="hidden" name="action" value="save_warranty">
        <input type="hidden" name="id" id="wId" value="0">
        <div><label class="label">Name</label><input name="name" id="wName" class="inp" required></div>
        <div><label class="label">Duration (months)</label><input name="duration_months" id="wDuration" type="number" min="1" class="inp" value="12"></div>
        <div><label class="label">Description</label><textarea name="description" id="wDesc" class="inp h-16"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('warrantyModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<!-- Price Group Modal -->
<div id="pgModal" class="modal-overlay">
<div class="bg-white rounded-2xl shadow-xl w-full max-w-xs mx-4 p-6">
    <h3 class="text-lg font-bold mb-4">Price Group</h3>
    <form id="pgForm" class="space-y-3">
        <input type="hidden" name="action" value="save_price_group">
        <input type="hidden" name="id" id="pgId" value="0">
        <div><label class="label">Name</label><input name="name" id="pgName" class="inp" required></div>
        <div><label class="label">Description</label><textarea name="description" id="pgDesc" class="inp h-16"></textarea></div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 bg-emerald-600 text-white py-2 rounded-lg text-sm font-semibold">Save</button>
            <button type="button" onclick="closeModal('pgModal')" class="flex-1 border py-2 rounded-lg text-sm">Cancel</button>
        </div>
    </form>
</div>
</div>

<style>
@media print {
    body > *:not(#printLabels){display:none!important}
    #printLabels{display:flex!important;flex-wrap:wrap;gap:4px}
}
.label-sm{width:38mm;height:25mm;border:1px solid #ccc;font-size:8px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2px;text-align:center}
.label-md{width:60mm;height:40mm;border:1px solid #ccc;font-size:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:4px;text-align:center}
.label-lg{width:100mm;height:50mm;border:1px solid #ccc;font-size:12px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:6px;text-align:center}
</style>
<div id="printLabels" style="display:none"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script>
const dtO={pageLength:20,dom:'Bfrtip',buttons:['csv','excel','print']};
$('#tblProducts').DataTable({...dtO,order:[[0,'desc']]});
$('#tblPrices').DataTable({...dtO,order:[[0,'asc']]});
$('#tblVariations').DataTable(dtO);
$('#tblUnits').DataTable(dtO);

function switchTab(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    event.target.classList.add('active');
    history.replaceState(null,'','?tab='+t);
}
function switchTabDirect(t){
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.add('hidden'));
    document.getElementById('tab-'+t).classList.remove('hidden');
    document.querySelectorAll('.tab-btn').forEach(b=>{b.classList.toggle('active',b.textContent.toLowerCase().includes(t==='add'?'add product':t))});
    history.replaceState(null,'','?tab='+t);
}
function closeModal(id){document.getElementById(id).classList.remove('open')}
function openModal(id){document.getElementById(id).classList.add('open')}

/* ── Product ── */
function openProductModal(p){
    document.getElementById('prodId').value=p.id;
    document.getElementById('pName').value=p.item_name||'';
    document.getElementById('pGeneric').value=p.generic_name||'';
    document.getElementById('pSku').value=p.sku||'';
    document.getElementById('pCat').value=p.category_id||'';
    document.getElementById('pCost').value=p.cost_price||0;
    document.getElementById('pSell').value=p.selling_price||0;
    document.getElementById('pQty').value=p.quantity||0;
    document.getElementById('pDesc').value=p.description||'';
    openModal('productModal');
}
document.getElementById('productForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
document.getElementById('addProductForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json();
    const d=document.getElementById('addProdResult');
    d.innerHTML=`<div class="p-3 ${j.ok?'bg-green-50 text-green-700 border-green-200':'bg-red-50 text-red-700 border-red-200'} border rounded-lg text-sm mt-2">${j.ok?'✅ Product saved!':j.msg}</div>`;
    if(j.ok){e.target.reset();setTimeout(()=>d.innerHTML='',3000);}
});
function delProduct(id){if(!confirm('Archive product?')) return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_product',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Price ── */
function openPriceModal(id,cost,sell){
    document.getElementById('priceId').value=id;
    document.getElementById('priceCost').value=cost;
    document.getElementById('priceSell').value=sell;
    updateMargin();
    openModal('priceModal');
}
function updateMargin(){
    const c=parseFloat(document.getElementById('priceCost').value)||0;
    const s=parseFloat(document.getElementById('priceSell').value)||0;
    const m=s>0?((s-c)/s*100).toFixed(1):0;
    document.getElementById('priceMargin').textContent=`Margin: ${m}%`;
}
document.getElementById('priceCost').addEventListener('input',updateMargin);
document.getElementById('priceSell').addEventListener('input',updateMargin);
document.getElementById('priceForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});

/* ── Variation ── */
function openVarModal(v=null){
    document.getElementById('varId').value=v?v.id:0;
    document.getElementById('varProd').value=v?v.product_id:'';
    document.getElementById('varName').value=v?v.variation_name:'';
    document.getElementById('varValue').value=v?v.variation_value:'';
    document.getElementById('varSku').value=v?v.sku:'';
    document.getElementById('varPrice').value=v?v.additional_price:0;
    document.getElementById('varQty').value=v?v.quantity:0;
    openModal('varModal');
}
document.getElementById('varForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delVar(id){if(!confirm('Delete variation?'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_variation',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Category ── */
function openCatModal(c=null){
    document.getElementById('catId').value=c?c.id:0;
    document.getElementById('catName').value=c?c.category_name:'';
    openModal('catModal');
}
document.getElementById('catForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delCat(id){if(!confirm('Delete category? Products will be uncategorised.'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_category',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Brand ── */
function openBrandModal(b=null){
    document.getElementById('brandId').value=b?b.id:0;
    document.getElementById('brandName').value=b?b.name:'';
    document.getElementById('brandDesc').value=b?b.description:'';
    openModal('brandModal');
}
document.getElementById('brandForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delBrand(id){if(!confirm('Delete brand?'))return;
    fetch('',{method:'POST',body:new URLSearchParams({action:'delete_brand',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});
}

/* ── Unit ── */
function openUnitModal(u=null){
    document.getElementById('unitId').value=u?u.id:0;
    document.getElementById('unitName').value=u?u.name:'';
    document.getElementById('unitAbbr').value=u?u.abbreviation:'';
    openModal('unitModal');
}
document.getElementById('unitForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delUnit(id){fetch('',{method:'POST',body:new URLSearchParams({action:'delete_unit',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});}

/* ── Warranty ── */
function openWarrantyModal(w=null){
    document.getElementById('wId').value=w?w.id:0;
    document.getElementById('wName').value=w?w.name:'';
    document.getElementById('wDuration').value=w?w.duration_months:12;
    document.getElementById('wDesc').value=w?w.description:'';
    openModal('warrantyModal');
}
document.getElementById('warrantyForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});
function delWarranty(id){fetch('',{method:'POST',body:new URLSearchParams({action:'delete_warranty',id})}).then(r=>r.json()).then(j=>{if(j.ok)location.reload()});}

/* ── Price Group ── */
function openPGModal(g=null){
    document.getElementById('pgId').value=g?g.id:0;
    document.getElementById('pgName').value=g?g.name:'';
    document.getElementById('pgDesc').value=g?g.description:'';
    openModal('pgModal');
}
document.getElementById('pgForm').addEventListener('submit',async e=>{
    e.preventDefault();
    const r=await fetch('',{method:'POST',body:new FormData(e.target)});
    const j=await r.json(); if(j.ok)location.reload(); else alert(j.msg);
});

/* ── Import ── */
['importProdForm','importStockForm'].forEach((fid,i)=>{
    document.getElementById(fid).addEventListener('submit',async e=>{
        e.preventDefault();
        const r=await fetch('',{method:'POST',body:new FormData(e.target)});
        const j=await r.json();
        const rid=i===0?'impProdResult':'impStockResult';
        document.getElementById(rid).innerHTML=`<div class="p-3 ${j.ok?'bg-green-50 text-green-700':'bg-red-50 text-red-700'} border rounded-lg text-sm">${j.msg||'Done'}</div>`;
        if(j.ok) setTimeout(()=>location.reload(),2500);
    });
});

/* ── Labels ── */
function generateLabels(){
    const sel=document.getElementById('labelProductSel');
    const size=document.getElementById('labelSize').value;
    const copies=parseInt(document.getElementById('labelCopies').value)||1;
    const showBarcode=document.getElementById('labelShowBarcode').checked;
    const opts=[...sel.selectedOptions];
    if(!opts.length){alert('Select at least one product.');return;}
    const prev=document.getElementById('labelPreview');
    const print=document.getElementById('printLabels');
    prev.innerHTML=''; print.innerHTML='';
    const cls=size==='small'?'label-sm':size==='large'?'label-lg':'label-md';
    opts.forEach(o=>{
        for(let i=0;i<copies;i++){
            const html=`<div class="${cls} rounded-lg">
                <div style="font-weight:700;font-size:1.1em;margin-bottom:2px">${o.dataset.name.substring(0,25)}</div>
                ${showBarcode?`<div style="letter-spacing:2px;font-family:monospace;font-size:.85em;opacity:.7">${o.dataset.sku||'—'}</div>`:''}
                <div style="font-size:1.4em;font-weight:900;color:#059669;margin-top:4px"><?= $currencySymbol ?>${parseFloat(o.dataset.price).toFixed(2)}</div>
            </div>`;
            prev.insertAdjacentHTML('beforeend',html);
            print.insertAdjacentHTML('beforeend',html);
        }
    });
    print.style.display='flex';
}

document.querySelectorAll('.modal-overlay').forEach(o=>o.addEventListener('click',e=>{if(e.target===o)o.classList.remove('open')}));
</script>
</body>
</html>
