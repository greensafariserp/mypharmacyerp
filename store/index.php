<?php
/**
 * QuickPOS ERP – Public Storefront (store/index.php)
 * Mobile-friendly, Alpine.js powered (no full-page reload on search/filter)
 */
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

global $pdo;

function getS(PDO $p, string $k, string $d = ''): string {
    try { $s = $p->prepare("SELECT setting_value FROM settings WHERE setting_key=?"); $s->execute([$k]); return (string)($s->fetchColumn() ?: $d); }
    catch (Exception $e) { return $d; }
}

$storeName    = getS($pdo, 'store_name',       'QuickPOS Store');
$storeBanner  = getS($pdo, 'ecom_banner_text', 'Quality products, delivered.');
$storeTitle   = getS($pdo, 'ecom_store_title', $storeName);
$primaryColor = getS($pdo, 'ecom_primary_color', '#059669');
$showPrices   = getS($pdo, 'ecom_show_prices', '1') === '1';
$showOOS      = getS($pdo, 'ecom_show_out_of_stock', '0') === '1';
$perPage      = max(4, (int)getS($pdo, 'ecom_products_per_page', '16'));
$storeMode    = getS($pdo, 'ecom_mode', 'catalog');
$storePhone   = getS($pdo, 'store_phone', '');
$storeEmail   = getS($pdo, 'store_email', '');
$storeAddress = getS($pdo, 'store_address', '');

// Currency – use secondary as primary display, USD as reference
try {
    $cfgStmt = $pdo->query("SELECT base_currency, secondary_currency, currency, currency_symbol FROM Configuration WHERE id = 1");
    $cfg = $cfgStmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) { $cfg = []; }

$settingSymbol = getS($pdo, 'currency_symbol', '');
$storeCurrency = $settingSymbol ?: ($cfg['currency_symbol'] ?? 'K');
$secondaryCode = $cfg['secondary_currency'] ?? ($cfg['currency'] ?? 'ZMW');
$baseCode      = $cfg['base_currency'] ?? 'USD';

// Fetch ALL active products once for Alpine to use client-side
$whereAll = 'p.is_active = 1' . ($showOOS ? '' : ' AND p.quantity > 0');
$allProdsStmt = $pdo->query("
    SELECT p.id, p.item_name, p.sku, p.selling_price, p.quantity, p.description,
           c.category_name, p.category_id
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $whereAll
    ORDER BY p.item_name ASC
");
$allProducts = $allProdsStmt->fetchAll(PDO::FETCH_ASSOC);

// Categories with counts
$catStmt = $pdo->query("
    SELECT c.id, c.category_name,
           (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1"
    . ($showOOS ? '' : ' AND p.quantity > 0') . ") as cnt
    FROM categories c HAVING cnt > 0 ORDER BY c.category_name
");
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$totalProducts = count($allProducts);
$productsJson  = json_encode($allProducts);
$categoriesJson = json_encode($categories);
?>
<!DOCTYPE html>
<html lang="en" x-data="store()" x-init="init()">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($storeTitle) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
<style>
:root {
    --primary: <?= htmlspecialchars($primaryColor) ?>;
    --primary-rgb: 5,150,105;
    --primary-dark: color-mix(in srgb, var(--primary) 80%, black);
    --primary-light: color-mix(in srgb, var(--primary) 12%, white);
    --text: #111827;
    --muted: #6b7280;
    --border: #e5e7eb;
    --surface: #f9fafb;
    --white: #ffffff;
    --radius: 12px;
    --shadow: 0 2px 12px rgba(0,0,0,.06);
    --shadow-lg: 0 8px 40px rgba(0,0,0,.12);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--surface);color:var(--text);line-height:1.6}
::-webkit-scrollbar{width:5px}
::-webkit-scrollbar-thumb{background:var(--primary);border-radius:99px}

/* ── NAV ── */
nav{position:sticky;top:0;z-index:100;background:rgba(255,255,255,.92);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-bottom:1px solid var(--border);padding:0 1.5rem;display:flex;align-items:center;justify-content:space-between;height:60px;box-shadow:0 1px 8px rgba(0,0,0,.05)}
.nav-brand{font-family:'DM Serif Display',serif;font-size:1.4rem;color:var(--primary);text-decoration:none}
.nav-right{display:flex;align-items:center;gap:.75rem}
.nav-search-wrap{display:flex;align-items:center;background:var(--surface);border:1.5px solid var(--border);border-radius:99px;padding:.3rem .65rem .3rem .9rem;gap:.4rem;transition:border .2s,box-shadow .2s}
.nav-search-wrap:focus-within{border-color:var(--primary);box-shadow:0 0 0 3px var(--primary-light)}
.nav-search-wrap input{border:none;background:transparent;outline:none;font-family:inherit;font-size:.85rem;width:160px;color:var(--text)}
@media(max-width:480px){.nav-search-wrap input{width:100px}}
.nav-search-wrap button{background:none;border:none;cursor:pointer;color:var(--muted);display:flex;align-items:center;padding:2px}
.cart-btn{position:relative;background:var(--primary);color:#fff;border:none;cursor:pointer;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1rem;transition:background .2s,transform .15s}
.cart-btn:hover{background:var(--primary-dark);transform:scale(1.08)}
.cart-count{position:absolute;top:-4px;right:-4px;background:#ef4444;color:#fff;font-size:.6rem;font-weight:700;width:16px;height:16px;border-radius:50%;display:flex;align-items:center;justify-content:center}

/* ── HERO ── */
.hero{background:linear-gradient(135deg,var(--primary) 0%,var(--primary-dark) 100%);color:#fff;padding:3rem 1.5rem 2.5rem;position:relative;overflow:hidden}
.hero::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/svg%3E")}
.hero-inner{max-width:1200px;margin:0 auto;position:relative;display:flex;justify-content:space-between;align-items:center;gap:2rem;flex-wrap:wrap}
.hero-text h1{font-family:'DM Serif Display',serif;font-size:clamp(1.8rem,4.5vw,3rem);line-height:1.1;margin-bottom:.6rem;letter-spacing:-.02em}
.hero-text p{font-size:1rem;opacity:.85;max-width:460px;font-weight:300}
.hero-stats{display:flex;gap:1.5rem;flex-wrap:wrap}
.hero-stat{text-align:center}
.hero-stat span{display:block;font-size:1.6rem;font-weight:700;font-family:'DM Serif Display',serif}
.hero-stat small{font-size:.72rem;opacity:.7;text-transform:uppercase;letter-spacing:.06em}

/* ── SEARCH BAR below hero ── */
.main-search-bar{max-width:1200px;margin:-1.25rem auto 0;padding:0 1.5rem;position:relative;z-index:10}
.msb-inner{background:#fff;border-radius:var(--radius);box-shadow:var(--shadow-lg);padding:.6rem .6rem .6rem 1.1rem;display:flex;align-items:center;gap:.6rem;border:1.5px solid transparent;transition:border-color .2s}
.msb-inner:focus-within{border-color:var(--primary)}
.msb-inner input{flex:1;border:none;outline:none;font-family:inherit;font-size:.95rem;color:var(--text);background:transparent}
.msb-btn{padding:.55rem 1.1rem;background:var(--primary);color:#fff;border:none;border-radius:8px;font-family:inherit;font-size:.85rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:background .15s}
.msb-btn:hover{background:var(--primary-dark)}
.msb-clear{background:none;border:none;cursor:pointer;color:var(--muted);font-size:1.1rem;padding:4px 6px;border-radius:6px}
.msb-clear:hover{color:var(--text)}

/* ── LAYOUT ── */
.page-wrap{max-width:1200px;margin:2rem auto;padding:0 1.5rem;display:grid;grid-template-columns:220px 1fr;gap:1.75rem}
@media(max-width:768px){.page-wrap{grid-template-columns:1fr}.sidebar{display:none}}

/* ── SIDEBAR ── */
.sidebar{position:sticky;top:76px;align-self:start}
.scard{background:var(--white);border-radius:var(--radius);border:1px solid var(--border);padding:1.1rem;margin-bottom:1rem;box-shadow:var(--shadow)}
.scard-title{font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:var(--muted);margin-bottom:.65rem}
.cat-item{display:flex;justify-content:space-between;align-items:center;padding:.38rem .55rem;border-radius:.5rem;cursor:pointer;font-size:.85rem;transition:background .15s,color .15s;border:none;background:transparent;width:100%;text-align:left;color:var(--text)}
.cat-item:hover{background:var(--primary-light);color:var(--primary)}
.cat-item.active{background:var(--primary);color:#fff;font-weight:600}
.cat-item .cnt{font-size:.68rem;background:rgba(0,0,0,.07);padding:.1rem .4rem;border-radius:99px}
.cat-item.active .cnt{background:rgba(255,255,255,.25)}
.sort-select{width:100%;border:1px solid var(--border);border-radius:.5rem;padding:.4rem .7rem;font-family:inherit;font-size:.8rem;background:var(--white);cursor:pointer;outline:none;color:var(--text)}
.sort-select:focus{border-color:var(--primary)}

/* ── TOOLBAR ── */
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.result-text{font-size:.85rem;color:var(--muted)}
.result-text strong{color:var(--text)}
.view-toggle{display:flex;gap:.25rem}
.view-btn{width:30px;height:30px;border-radius:.4rem;border:1px solid var(--border);background:var(--white);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:.85rem;color:var(--muted);transition:all .15s}
.view-btn.active{background:var(--primary);border-color:var(--primary);color:#fff}

/* ── SEARCH BADGE ── */
.search-badge{display:inline-flex;align-items:center;gap:.4rem;background:var(--primary-light);color:var(--primary);border:1px solid var(--primary);border-radius:99px;padding:.18rem .65rem;font-size:.78rem;font-weight:600;margin-bottom:.85rem}
.search-badge button{background:none;border:none;cursor:pointer;color:var(--primary);font-weight:700;font-size:.85rem;line-height:1;padding:0 0 0 4px}

/* ── PRODUCT GRID ── */
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(185px,1fr));gap:1.1rem}
.product-grid.list-view{grid-template-columns:1fr}
.prod-card{background:var(--white);border-radius:var(--radius);border:1px solid var(--border);overflow:hidden;transition:transform .2s,box-shadow .2s,border-color .2s;cursor:pointer;position:relative}
.prod-card:hover{transform:translateY(-3px);box-shadow:var(--shadow-lg);border-color:var(--primary)}
.badge-oos{position:absolute;top:.55rem;left:.55rem;background:#ef4444;color:#fff;font-size:.58rem;font-weight:700;padding:.12rem .45rem;border-radius:99px;text-transform:uppercase;letter-spacing:.05em}
.badge-cat{position:absolute;top:.55rem;right:.55rem;background:rgba(255,255,255,.9);font-size:.58rem;font-weight:600;padding:.12rem .45rem;border-radius:99px;color:var(--primary);border:1px solid var(--primary-light);max-width:88px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.prod-img{width:100%;height:130px;background:linear-gradient(135deg,var(--primary-light) 0%,#f0fdf4 100%);display:flex;align-items:center;justify-content:center;font-size:2.8rem}
.prod-body{padding:.8rem}
.prod-name{font-size:.85rem;font-weight:600;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;margin-bottom:.25rem}
.prod-sku{font-size:.65rem;color:var(--muted);font-family:monospace;margin-bottom:.4rem}
.prod-price{font-family:'DM Serif Display',serif;font-size:1.1rem;color:var(--primary);margin-bottom:.35rem}
.prod-stock{font-size:.68rem;color:var(--muted);margin-bottom:.65rem}
.prod-stock.low{color:#f59e0b}
.prod-stock.oos{color:#ef4444}
.add-btn{width:100%;padding:.45rem;background:var(--primary);color:#fff;border:none;border-radius:.55rem;font-family:inherit;font-size:.78rem;font-weight:700;cursor:pointer;transition:background .15s,transform .1s}
.add-btn:hover{background:var(--primary-dark);transform:scale(1.02)}
.add-btn:active{transform:scale(.97)}
.add-btn.catalog-btn{background:var(--surface);color:var(--primary);border:1px solid var(--primary)}
/* List view */
.product-grid.list-view .prod-card{display:flex;flex-direction:row}
.product-grid.list-view .prod-img{width:90px;height:90px;flex-shrink:0;border-radius:0}
.product-grid.list-view .prod-body{display:flex;align-items:center;gap:.75rem;flex:1;padding:.6rem .85rem}
.product-grid.list-view .prod-body > div:first-child{flex:1}
/* Pagination */
.pagination{display:flex;gap:.35rem;justify-content:center;margin-top:2rem;flex-wrap:wrap}
.page-btn{min-width:34px;height:34px;border-radius:.45rem;border:1px solid var(--border);background:var(--white);cursor:pointer;font-family:inherit;font-size:.82rem;color:var(--text);display:flex;align-items:center;justify-content:center;transition:all .15s;padding:0 .55rem}
.page-btn:hover{border-color:var(--primary);color:var(--primary)}
.page-btn.active{background:var(--primary);border-color:var(--primary);color:#fff;font-weight:700}
.page-btn:disabled{opacity:.35;cursor:default}
/* Empty */
.empty-state{text-align:center;padding:3rem 1rem;grid-column:1/-1}
.empty-state .es-icon{font-size:3.5rem;margin-bottom:.75rem}
.empty-state h3{font-size:1.15rem;margin-bottom:.4rem}
.empty-state p{color:var(--muted);font-size:.9rem}
/* Cart drawer */
.cart-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;backdrop-filter:blur(2px)}
.cart-overlay.open{display:block}
.cart-drawer{position:fixed;top:0;right:0;bottom:0;width:min(420px,100vw);background:var(--white);box-shadow:var(--shadow-lg);z-index:201;display:flex;flex-direction:column;transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
.cart-drawer.open{transform:translateX(0)}
.cart-header{padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.cart-header h3{font-family:'DM Serif Display',serif;font-size:1.2rem}
.cart-close{background:none;border:none;cursor:pointer;font-size:1.2rem;color:var(--muted);line-height:1}
.cart-items{flex:1;overflow-y:auto;padding:.85rem 1.4rem}
.cart-item{display:flex;gap:.85rem;align-items:center;padding:.65rem 0;border-bottom:1px solid var(--border)}
.cart-item:last-child{border-bottom:none}
.ci-img{width:48px;height:48px;background:var(--primary-light);border-radius:.45rem;display:flex;align-items:center;justify-content:center;font-size:1.4rem;flex-shrink:0}
.ci-info{flex:1}
.ci-name{font-size:.82rem;font-weight:600;line-height:1.3}
.ci-price{font-size:.78rem;color:var(--primary);font-weight:700;margin-top:.12rem}
.ci-qty{display:flex;align-items:center;gap:.3rem;margin-top:.3rem}
.qty-btn{width:22px;height:22px;border-radius:.35rem;border:1px solid var(--border);background:var(--surface);cursor:pointer;font-size:.9rem;display:flex;align-items:center;justify-content:center;transition:all .15s}
.qty-btn:hover{border-color:var(--primary);color:var(--primary)}
.qty-val{font-size:.82rem;font-weight:700;min-width:18px;text-align:center}
.remove-btn{background:none;border:none;cursor:pointer;color:#ef4444;font-size:.8rem;margin-left:auto}
.cart-empty-msg{text-align:center;padding:2.5rem 1rem;color:var(--muted)}
.cart-empty-msg span{font-size:2.8rem;display:block;margin-bottom:.65rem}
.cart-footer{padding:1.1rem 1.4rem;border-top:1px solid var(--border)}
.cart-total{display:flex;justify-content:space-between;align-items:center;margin-bottom:.85rem}
.cart-total span{font-size:.88rem;color:var(--muted)}
.cart-total strong{font-family:'DM Serif Display',serif;font-size:1.4rem;color:var(--primary)}
.checkout-btn{width:100%;padding:.8rem;background:var(--primary);color:#fff;border:none;border-radius:.7rem;font-family:inherit;font-size:.95rem;font-weight:700;cursor:pointer;transition:background .15s}
.checkout-btn:hover{background:var(--primary-dark)}
.checkout-btn:disabled{opacity:.5;cursor:not-allowed}
/* Product modal */
.prod-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:300;align-items:center;justify-content:center;padding:1rem;backdrop-filter:blur(4px)}
.prod-overlay.open{display:flex}
.prod-modal{background:var(--white);border-radius:1.1rem;max-width:520px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:var(--shadow-lg)}
.pm-img{width:100%;height:200px;background:linear-gradient(135deg,var(--primary-light),#f0fdf4);display:flex;align-items:center;justify-content:center;font-size:4.5rem;border-radius:1.1rem 1.1rem 0 0}
.pm-body{padding:1.35rem}
.pm-cat{font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--primary);margin-bottom:.3rem}
.pm-name{font-family:'DM Serif Display',serif;font-size:1.5rem;line-height:1.2;margin-bottom:.4rem}
.pm-desc{font-size:.88rem;color:var(--muted);margin-bottom:.85rem;line-height:1.7}
.pm-price{font-family:'DM Serif Display',serif;font-size:1.85rem;color:var(--primary);margin-bottom:1.1rem}
.pm-actions{display:flex;gap:.65rem}
.close-modal-btn{background:var(--surface);border:1px solid var(--border);color:var(--text);border-radius:.55rem;padding:.55rem .85rem;font-family:inherit;cursor:pointer;font-size:.82rem}
/* Toast */
.toast-wrap{position:fixed;bottom:1.25rem;left:50%;transform:translateX(-50%);z-index:500;display:flex;flex-direction:column;gap:.4rem;pointer-events:none}
.toast{background:var(--text);color:#fff;padding:.55rem 1.1rem;border-radius:99px;font-size:.82rem;font-weight:500;box-shadow:var(--shadow-lg);pointer-events:auto}
/* Footer */
footer{background:var(--text);color:rgba(255,255,255,.7);margin-top:4rem;padding:2.5rem 1.5rem 1.25rem}
.footer-inner{max-width:1200px;margin:0 auto}
.footer-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1.75rem;margin-bottom:1.75rem}
.footer-brand{font-family:'DM Serif Display',serif;font-size:1.4rem;color:#fff;margin-bottom:.4rem}
.footer-h{font-size:.67rem;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.35);margin-bottom:.6rem}
.footer-links a{display:block;color:rgba(255,255,255,.6);text-decoration:none;font-size:.83rem;margin-bottom:.3rem;transition:color .15s}
.footer-links a:hover{color:#fff}
.footer-bottom{border-top:1px solid rgba(255,255,255,.1);padding-top:1.1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.4rem;font-size:.76rem}
/* Loading overlay */
.grid-loading{display:flex;align-items:center;justify-content:center;padding:3rem;grid-column:1/-1;color:var(--muted);gap:.6rem;font-size:.9rem}
/* Spinner */
.spin{animation:spin .8s linear infinite;display:inline-block}
@keyframes spin{to{transform:rotate(360deg)}}
/* Mobile filter bar */
.mobile-filter-bar{display:none;background:var(--white);border-bottom:1px solid var(--border);padding:.65rem 1.25rem;gap:.5rem;overflow-x:auto;scrollbar-width:none}
.mobile-filter-bar::-webkit-scrollbar{display:none}
@media(max-width:768px){.mobile-filter-bar{display:flex}}
.mf-btn{flex-shrink:0;padding:.38rem .85rem;border-radius:99px;border:1.5px solid var(--border);background:var(--white);font-family:inherit;font-size:.78rem;font-weight:600;cursor:pointer;color:var(--muted);white-space:nowrap}
.mf-btn.active{border-color:var(--primary);color:var(--primary);background:var(--primary-light)}
</style>
</head>
<body>

<!-- NAV -->
<nav>
    <a class="nav-brand" href="index.php">🌿 <?= htmlspecialchars($storeName) ?></a>
    <div class="nav-right">
        <div class="nav-search-wrap">
            <input type="text" placeholder="Search…" x-model="searchInput" @input.debounce.300ms="onSearch()" @keydown.enter.prevent="onSearch()" autocomplete="off">
            <button @click="onSearch()" title="Search">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            </button>
        </div>
        <?php if ($storeMode === 'checkout'): ?>
        <button class="cart-btn" @click="openCart()" aria-label="Cart">
            🛒
            <span class="cart-count" x-text="cartCount" x-show="cartCount > 0"></span>
        </button>
        <?php endif; ?>
    </div>
</nav>

<!-- Mobile category pills -->
<div class="mobile-filter-bar">
    <button class="mf-btn" :class="{active: activeCat === null}" @click="filterByCat(null)">All</button>
    <?php foreach ($categories as $c): ?>
    <button class="mf-btn" :class="{active: activeCat === <?= $c['id'] ?>}" @click="filterByCat(<?= $c['id'] ?>)"><?= htmlspecialchars($c['category_name']) ?></button>
    <?php endforeach; ?>
</div>

<!-- HERO -->
<section class="hero">
    <div class="hero-inner">
        <div class="hero-text">
            <h1><?= htmlspecialchars($storeTitle) ?></h1>
            <p><?= htmlspecialchars($storeBanner) ?></p>
        </div>
        <div class="hero-stats">
            <div class="hero-stat"><span><?= $totalProducts ?></span><small>Products</small></div>
            <div class="hero-stat"><span><?= count($categories) ?></span><small>Categories</small></div>
            <?php if ($storeMode === 'checkout'): ?><div class="hero-stat"><span>Fast</span><small>Checkout</small></div><?php endif; ?>
        </div>
    </div>
</section>

<!-- Floating search bar -->
<div class="main-search-bar">
    <div class="msb-inner">
        <svg width="16" height="16" fill="none" stroke="var(--muted)" stroke-width="2" viewBox="0 0 24 24" style="flex-shrink:0"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        <input type="text" placeholder="Search products by name, SKU or category…" x-model="searchInput" @input.debounce.300ms="onSearch()" @keydown.enter.prevent="onSearch()" autocomplete="off" style="font-size:.92rem">
        <button class="msb-clear" x-show="searchInput" @click="clearSearch()" title="Clear search">✕</button>
        <button class="msb-btn" @click="onSearch()">Search</button>
    </div>
</div>

<!-- MAIN -->
<div class="page-wrap">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="scard">
            <div class="scard-title">Categories</div>
            <button class="cat-item" :class="{active: activeCat === null}" @click="filterByCat(null)">
                All Products <span class="cnt"><?= $totalProducts ?></span>
            </button>
            <?php foreach ($categories as $c): ?>
            <button class="cat-item" :class="{active: activeCat === <?= $c['id'] ?>}" @click="filterByCat(<?= $c['id'] ?>)">
                <?= htmlspecialchars($c['category_name']) ?> <span class="cnt"><?= $c['cnt'] ?></span>
            </button>
            <?php endforeach; ?>
        </div>
        <div class="scard">
            <div class="scard-title">Sort By</div>
            <select class="sort-select" x-model="sortBy" @change="applyFilters()">
                <option value="name">Name A→Z</option>
                <option value="name_desc">Name Z→A</option>
                <option value="price_asc">Price Low→High</option>
                <option value="price_desc">Price High→Low</option>
                <option value="stock_desc">Most Stock</option>
            </select>
        </div>
        <?php if ($storePhone || $storeEmail || $storeAddress): ?>
        <div class="scard">
            <div class="scard-title">Contact</div>
            <?php if ($storePhone): ?><p style="font-size:.78rem;color:var(--muted);margin-bottom:.35rem">📞 <?= htmlspecialchars($storePhone) ?></p><?php endif; ?>
            <?php if ($storeEmail): ?><p style="font-size:.78rem;color:var(--muted);margin-bottom:.35rem">✉ <?= htmlspecialchars($storeEmail) ?></p><?php endif; ?>
            <?php if ($storeAddress): ?><p style="font-size:.78rem;color:var(--muted);line-height:1.4">📍 <?= nl2br(htmlspecialchars($storeAddress)) ?></p><?php endif; ?>
        </div>
        <?php endif; ?>
    </aside>

    <!-- Products -->
    <main>
        <!-- Toolbar -->
        <div class="toolbar">
            <p class="result-text">
                <strong x-text="filtered.length"></strong> product<span x-show="filtered.length !== 1">s</span>
                <span x-show="activeCat !== null"> in <strong x-text="activeCatName"></strong></span>
            </p>
            <div class="view-toggle">
                <button class="view-btn" :class="{active: viewMode==='grid'}" @click="viewMode='grid'" title="Grid">⊞</button>
                <button class="view-btn" :class="{active: viewMode==='list'}" @click="viewMode='list'" title="List">☰</button>
            </div>
        </div>

        <!-- Search badge -->
        <div class="search-badge" x-show="activeSearch">
            🔍 Results for "<span x-text="activeSearch"></span>"
            <button @click="clearSearch()">✕</button>
        </div>

        <!-- Product grid -->
        <div :class="['product-grid', viewMode==='list' ? 'list-view' : '']">
            <!-- Loading -->
            <div class="grid-loading" x-show="loading">
                <span class="spin">⟳</span> Loading…
            </div>
            <!-- Empty -->
            <div class="empty-state" x-show="!loading && paged.length === 0">
                <div class="es-icon">🔍</div>
                <h3>No products found</h3>
                <p x-text="activeSearch ? 'Try a different search term.' : 'No products in this category.'"></p>
            </div>
            <!-- Cards -->
            <template x-for="p in paged" :key="p.id">
                <div class="prod-card" @click="openModal(p)">
                    <span class="badge-oos" x-show="parseInt(p.quantity) <= 0">Out of Stock</span>
                    <span class="badge-cat" x-show="p.category_name" x-text="p.category_name"></span>
                    <div class="prod-img" x-text="getEmoji(p.item_name)"></div>
                    <div class="prod-body">
                        <div>
                            <p class="prod-name" x-text="p.item_name"></p>
                            <p class="prod-sku" x-show="p.sku" x-text="p.sku"></p>
                            <?php if ($showPrices): ?>
                            <p class="prod-price" x-text="`<?= htmlspecialchars($storeCurrency) ?>${parseFloat(p.selling_price||0).toFixed(2)}`"></p>
                            <?php endif; ?>
                            <p class="prod-stock" :class="{low: parseInt(p.quantity) > 0 && parseInt(p.quantity) <= 5, oos: parseInt(p.quantity) <= 0}"
                                x-text="parseInt(p.quantity) <= 0 ? '⚠ Out of stock' : parseInt(p.quantity) <= 5 ? `⚡ Only ${p.quantity} left` : `✓ In stock`"></p>
                        </div>
                        <?php if ($storeMode === 'checkout'): ?>
                        <button class="add-btn" x-show="parseInt(p.quantity) > 0" @click.stop="addToCart(p)">Add to Cart</button>
                        <?php else: ?>
                        <button class="add-btn catalog-btn" @click.stop="openModal(p)">View Details</button>
                        <?php endif; ?>
                    </div>
                </div>
            </template>
        </div>

        <!-- Pagination -->
        <div class="pagination" x-show="totalPages > 1">
            <button class="page-btn" :disabled="currentPage === 1" @click="goPage(currentPage - 1)">‹</button>
            <template x-for="n in pageNumbers" :key="n">
                <button class="page-btn" :class="{active: n === currentPage}" @click="goPage(n)" x-text="n"></button>
            </template>
            <button class="page-btn" :disabled="currentPage === totalPages" @click="goPage(currentPage + 1)">›</button>
        </div>
    </main>
</div>

<!-- Product Modal -->
<div class="prod-overlay" :class="{open: modalOpen}" @click.self="closeModal()">
    <div class="prod-modal" x-show="modalProduct">
        <div class="pm-img" x-text="modalProduct ? getEmoji(modalProduct.item_name) : '📦'"></div>
        <div class="pm-body">
            <p class="pm-cat" x-text="modalProduct?.category_name"></p>
            <h2 class="pm-name" x-text="modalProduct?.item_name"></h2>
            <p class="pm-desc" x-text="modalProduct?.description || 'No description available.'"></p>
            <?php if ($showPrices): ?>
            <p class="pm-price" x-text="modalProduct ? `<?= htmlspecialchars($storeCurrency) ?>${parseFloat(modalProduct.selling_price||0).toFixed(2)}` : ''"></p>
            <?php endif; ?>
            <div class="pm-actions">
                <?php if ($storeMode === 'checkout'): ?>
                <button class="add-btn" x-show="modalProduct && parseInt(modalProduct.quantity) > 0" @click="addToCart(modalProduct); closeModal()" style="flex:1">🛒 Add to Cart</button>
                <?php else: ?>
                <span style="font-size:.84rem;color:var(--muted)" x-text="modalProduct && parseInt(modalProduct.quantity) > 0 ? '✓ In stock – enquire via contact details above' : '⚠ Currently out of stock'"></span>
                <?php endif; ?>
                <button class="close-modal-btn" @click="closeModal()">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Cart Drawer -->
<?php if ($storeMode === 'checkout'): ?>
<div class="cart-overlay" :class="{open: cartOpen}" @click="closeCart()"></div>
<div class="cart-drawer" :class="{open: cartOpen}">
    <div class="cart-header">
        <h3>🛒 Your Cart <span x-show="cartCount>0" style="font-size:.85rem;font-weight:500;color:#6b7280" x-text="`(${cartCount} items)`"></span></h3>
        <button class="cart-close" @click="closeCart()">✕</button>
    </div>
    <div class="cart-items">
        <div class="cart-empty-msg" x-show="cart.length === 0"><span>🛒</span>Your cart is empty</div>
        <template x-for="item in cart" :key="item.id">
            <div class="cart-item">
                <div class="ci-img" x-text="getEmoji(item.name)"></div>
                <div class="ci-info">
                    <p class="ci-name" x-text="item.name"></p>
                    <p class="ci-price" x-text="`<?= htmlspecialchars($storeCurrency) ?>${item.price.toFixed(2)}`"></p>
                    <div class="ci-qty">
                        <button class="qty-btn" @click="changeQty(item.id, -1)">−</button>
                        <span class="qty-val" x-text="item.qty"></span>
                        <button class="qty-btn" @click="changeQty(item.id, 1)">+</button>
                        <button class="remove-btn" @click="removeFromCart(item.id)">✕</button>
                    </div>
                </div>
                <div style="font-size:.9rem;font-weight:700;color:var(--primary);white-space:nowrap" x-text="`<?= htmlspecialchars($storeCurrency) ?>${(item.price*item.qty).toFixed(2)}`"></div>
            </div>
        </template>
    </div>
    <div class="cart-footer">
        <div class="cart-total">
            <span>Total</span>
            <strong x-text="`<?= htmlspecialchars($storeCurrency) ?>${cartTotal.toFixed(2)}`"></strong>
        </div>
        <button class="checkout-btn" :disabled="cart.length === 0" @click="doCheckout()">Proceed to Checkout →</button>
    </div>
</div>

<!-- ── CHECKOUT MODAL ── -->
<div class="cart-overlay" :class="{open: checkoutOpen}" @click="checkoutStep===1 && closeCheckout()" style="z-index:210"></div>
<div x-show="checkoutOpen" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:leave="transition ease-in duration-200"
     style="position:fixed;top:0;right:0;bottom:0;width:min(500px,100vw);background:#fff;z-index:211;display:flex;flex-direction:column;box-shadow:-4px 0 40px rgba(0,0,0,.2);overflow-y:auto">

    <!-- Step 1: Checkout form -->
    <div x-show="checkoutStep===1" style="padding:24px;flex:1">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
            <h3 style="font-size:1.2rem;font-weight:700">Checkout</h3>
            <button @click="closeCheckout()" style="background:none;border:none;font-size:1.4rem;cursor:pointer;color:#6b7280">✕</button>
        </div>

        <!-- Order summary -->
        <div style="background:#f9fafb;border-radius:10px;padding:14px;margin-bottom:20px">
            <p style="font-size:.8rem;font-weight:700;text-transform:uppercase;color:#6b7280;margin-bottom:10px">Order Summary</p>
            <template x-for="item in cart" :key="item.id">
                <div style="display:flex;justify-content:space-between;font-size:.85rem;padding:3px 0">
                    <span x-text="`${item.name} × ${item.qty}`" style="color:#374151"></span>
                    <span x-text="`<?= htmlspecialchars($storeCurrency) ?>${(item.price*item.qty).toFixed(2)}`" style="font-weight:600"></span>
                </div>
            </template>
            <div style="border-top:1px solid #e5e7eb;margin-top:10px;padding-top:10px;display:flex;justify-content:space-between;font-weight:700">
                <span>Total</span>
                <span style="color:var(--primary)" x-text="`<?= htmlspecialchars($storeCurrency) ?>${cartTotal.toFixed(2)}`"></span>
            </div>
        </div>

        <!-- Customer details -->
        <div style="margin-bottom:16px">
            <p style="font-size:.8rem;font-weight:700;text-transform:uppercase;color:#6b7280;margin-bottom:10px">Your Details</p>
            <div style="display:grid;gap:10px">
                <div>
                    <label style="font-size:.75rem;font-weight:600;color:#374151;display:block;margin-bottom:3px">Full Name *</label>
                    <input x-model="orderForm.name" type="text" placeholder="John Doe" style="width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none" @focus="$el.style.borderColor='var(--primary)'" @blur="$el.style.borderColor='#d1d5db'">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div>
                        <label style="font-size:.75rem;font-weight:600;color:#374151;display:block;margin-bottom:3px">Phone *</label>
                        <input x-model="orderForm.phone" type="tel" placeholder="+260..." style="width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none" @focus="$el.style.borderColor='var(--primary)'" @blur="$el.style.borderColor='#d1d5db'">
                    </div>
                    <div>
                        <label style="font-size:.75rem;font-weight:600;color:#374151;display:block;margin-bottom:3px">Email</label>
                        <input x-model="orderForm.email" type="email" placeholder="you@email.com" style="width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none" @focus="$el.style.borderColor='var(--primary)'" @blur="$el.style.borderColor='#d1d5db'">
                    </div>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:600;color:#374151;display:block;margin-bottom:3px">Delivery Address</label>
                    <textarea x-model="orderForm.address" placeholder="Street, area, city..." rows="2" style="width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none;resize:vertical" @focus="$el.style.borderColor='var(--primary)'" @blur="$el.style.borderColor='#d1d5db'"></textarea>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:600;color:#374151;display:block;margin-bottom:3px">Additional Notes</label>
                    <input x-model="orderForm.notes" type="text" placeholder="Allergies, special instructions..." style="width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:9px 12px;font-size:.9rem;outline:none" @focus="$el.style.borderColor='var(--primary)'" @blur="$el.style.borderColor='#d1d5db'">
                </div>
            </div>
        </div>

        <!-- Payment method selection -->
        <div style="margin-bottom:20px">
            <p style="font-size:.8rem;font-weight:700;text-transform:uppercase;color:#6b7280;margin-bottom:10px">Payment Method</p>
            <div style="display:grid;gap:8px">
                <template x-for="pm in <?= json_encode($pmRows) ?>" :key="pm.code">
                    <label :for="'pm_'+pm.code" style="display:flex;align-items:center;gap:10px;padding:11px 14px;border:2px solid;border-radius:10px;cursor:pointer;transition:all .15s"
                           :style="orderForm.payMethod===pm.code ? 'border-color:var(--primary);background:var(--primary-light)' : 'border-color:#e5e7eb;background:#fff'">
                        <input type="radio" :id="'pm_'+pm.code" :value="pm.code" x-model="orderForm.payMethod" style="display:none">
                        <span x-text="pm.icon" style="font-size:1.3rem"></span>
                        <span x-text="pm.name" style="font-weight:600;font-size:.9rem"></span>
                        <span x-show="orderForm.payMethod===pm.code" style="margin-left:auto;color:var(--primary);font-size:1rem">✓</span>
                    </label>
                </template>
            </div>
        </div>

        <button class="checkout-btn" :disabled="submitting || !orderForm.name || !orderForm.phone" @click="submitOrder()"
                style="width:100%;padding:14px;font-size:1rem">
            <span x-show="!submitting">Place Order →</span>
            <span x-show="submitting">⏳ Placing order…</span>
        </button>
    </div>

    <!-- Step 2: Confirmation + Payment instructions -->
    <div x-show="checkoutStep===2 && orderResult" style="padding:24px;flex:1">
        <div style="text-align:center;margin-bottom:24px">
            <div style="font-size:3rem;margin-bottom:10px">🎉</div>
            <h3 style="font-size:1.3rem;font-weight:800;color:#111827">Order Placed!</h3>
            <p style="color:#6b7280;font-size:.9rem;margin-top:6px" x-text="`Order No: ${orderResult?.order_no}`"></p>
        </div>

        <!-- Payment instructions -->
        <div x-show="orderResult?.payment_instructions" style="background:#f0fdf4;border:1.5px solid #86efac;border-radius:12px;padding:16px;margin-bottom:16px">
            <p style="font-size:.8rem;font-weight:700;text-transform:uppercase;color:#16a34a;margin-bottom:8px">💳 Payment Instructions</p>
            <p style="font-size:.85rem;font-weight:700;color:#374151;margin-bottom:6px" x-text="orderResult?.payment_method_name"></p>
            <pre style="font-size:.83rem;color:#374151;white-space:pre-wrap;font-family:inherit;line-height:1.6" x-text="orderResult?.payment_instructions"></pre>
            <p style="font-size:.8rem;color:#16a34a;margin-top:8px;font-weight:600">Reference: <span x-text="orderResult?.order_no"></span></p>
        </div>

        <!-- Total due -->
        <div style="background:#fff;border:1.5px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:16px">
            <div style="display:flex;justify-content:space-between;font-size:.9rem;margin-bottom:6px">
                <span style="color:#6b7280">Subtotal</span>
                <span x-text="`${orderResult?.currency}${orderResult?.subtotal?.toFixed(2)}`"></span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:.9rem;margin-bottom:10px">
                <span style="color:#6b7280">Tax</span>
                <span x-text="`${orderResult?.currency}${orderResult?.tax?.toFixed(2)}`"></span>
            </div>
            <div style="display:flex;justify-content:space-between;font-size:1.1rem;font-weight:800;border-top:1px solid #e5e7eb;padding-top:10px">
                <span>Total Due</span>
                <span style="color:var(--primary)" x-text="`${orderResult?.currency}${orderResult?.total?.toFixed(2)}`"></span>
            </div>
        </div>

        <div style="display:grid;gap:10px">
            <button @click="downloadReceipt()" style="width:100%;padding:12px;background:var(--primary);color:#fff;border:none;border-radius:10px;font-size:.95rem;font-weight:700;cursor:pointer">
                📥 Download Receipt
            </button>
            <button @click="closeCheckout()" style="width:100%;padding:12px;background:#f3f4f6;color:#374151;border:none;border-radius:10px;font-size:.9rem;font-weight:600;cursor:pointer">
                Continue Shopping
            </button>
        </div>

        <p style="text-align:center;font-size:.8rem;color:#9ca3af;margin-top:16px">We'll confirm your order via phone/email shortly.</p>
    </div>
</div>

<?php endif; ?>

<!-- Footer -->
<footer>
    <div class="footer-inner">
        <div class="footer-grid">
            <div>
                <p class="footer-brand">🌿 <?= htmlspecialchars($storeName) ?></p>
                <p style="font-size:.83rem;line-height:1.6"><?= htmlspecialchars($storeBanner) ?></p>
            </div>
            <div>
                <p class="footer-h">Shop</p>
                <div class="footer-links">
                    <a href="index.php">All Products</a>
                    <?php foreach (array_slice($categories, 0, 5) as $c): ?>
                    <a href="javascript:void(0)"><?= htmlspecialchars($c['category_name']) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <p class="footer-h">Contact</p>
                <div class="footer-links">
                    <?php if ($storePhone): ?><a href="tel:<?= $storePhone ?>">📞 <?= htmlspecialchars($storePhone) ?></a><?php endif; ?>
                    <?php if ($storeEmail): ?><a href="mailto:<?= $storeEmail ?>">✉ <?= htmlspecialchars($storeEmail) ?></a><?php endif; ?>
                    <?php if ($storeAddress): ?><a href="#">📍 <?= htmlspecialchars($storeAddress) ?></a><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= date('Y') ?> <?= htmlspecialchars($storeName) ?>. All rights reserved.</span>
            <span style="font-size:.7rem;opacity:.5">Powered by QuickPOS ERP</span>
        </div>
    </div>
</footer>

<div class="toast-wrap" id="toastWrap"></div>

<script>
const ALL_PRODUCTS  = <?= $productsJson ?>;
const ALL_CATS      = <?= $categoriesJson ?>;
const CURRENCY      = '<?= htmlspecialchars($storeCurrency) ?>';
const MODE          = '<?= $storeMode ?>';
const SHOW_PRICES   = <?= $showPrices ? 'true' : 'false' ?>;
const PER_PAGE      = <?= $perPage ?>;
const STORE_PHONE   = '<?= htmlspecialchars($storePhone) ?>';
const STORE_EMAIL   = '<?= htmlspecialchars($storeEmail) ?>';
<?php
try {
    $pmRows = $pdo->query("SELECT code,name,icon,instructions FROM payment_methods WHERE is_active=1 ORDER BY sort_order,id")->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e){ $pmRows=[]; }
if(empty($pmRows)) $pmRows=[['code'=>'mobile_money','name'=>'Mobile Money','icon'=>'📱','instructions'=>''],['code'=>'cash','name'=>'Cash on Delivery','icon'=>'💵','instructions'=>'']];
echo 'const PAYMENT_METHODS = '.json_encode($pmRows).';';
?>

function getEmoji(name) {
    const n = (name||'').toLowerCase();
    if (n.includes('tablet')||n.includes('cap')) return '💊';
    if (n.includes('syrup')||n.includes('liquid')) return '🧴';
    if (n.includes('cream')||n.includes('gel')) return '🫙';
    if (n.includes('vitamin')) return '🌟';
    if (n.includes('mask')) return '😷';
    if (n.includes('injection')||n.includes('syringe')) return '💉';
    return '📦';
}

function store() {
    return {
        // Data
        allProducts: ALL_PRODUCTS,
        filtered: [],
        paged: [],
        loading: false,

        // Filters
        searchInput: '',
        activeSearch: '',
        activeCat: null,
        sortBy: 'name',

        // Pagination
        currentPage: 1,
        totalPages: 1,
        pageNumbers: [],

        // UI
        viewMode: 'grid',
        modalOpen: false,
        modalProduct: null,
        cartOpen: false,

        // Checkout
        checkoutOpen: false,
        checkoutStep: 1,   // 1=form, 2=confirmation
        submitting: false,
        orderResult: null,
        orderForm: {
            name: '', phone: '', email: '', address: '', notes: '',
            payMethod: PAYMENT_METHODS[0]?.code || 'mobile_money'
        },

        // Cart
        cart: [],

        get cartCount() { return this.cart.reduce((s,i) => s+i.qty, 0); },
        get cartTotal() { return this.cart.reduce((s,i) => s+i.price*i.qty, 0); },
        get activeCatName() {
            if (!this.activeCat) return 'All';
            const c = ALL_CATS.find(x => x.id == this.activeCat);
            return c ? c.category_name : 'Unknown';
        },

        init() {
            const saved = localStorage.getItem('storeView');
            if (saved) this.viewMode = saved;
            this.cart = JSON.parse(localStorage.getItem('qpos_store_cart') || '[]');
            this.applyFilters();
            this.$watch('viewMode', v => localStorage.setItem('storeView', v));
        },

        onSearch() {
            this.activeSearch = this.searchInput.trim();
            this.currentPage = 1;
            this.applyFilters();
        },

        clearSearch() {
            this.searchInput = '';
            this.activeSearch = '';
            this.currentPage = 1;
            this.applyFilters();
        },

        filterByCat(catId) {
            this.activeCat = catId;
            this.currentPage = 1;
            this.applyFilters();
        },

        applyFilters() {
            this.loading = true;
            // Use requestAnimationFrame to allow Alpine to update UI
            requestAnimationFrame(() => {
                let result = [...this.allProducts];

                // Category filter
                if (this.activeCat !== null) {
                    result = result.filter(p => p.category_id == this.activeCat);
                }

                // Search filter
                const q = this.activeSearch.toLowerCase();
                if (q) {
                    result = result.filter(p =>
                        (p.item_name||'').toLowerCase().includes(q) ||
                        (p.sku||'').toLowerCase().includes(q) ||
                        (p.category_name||'').toLowerCase().includes(q) ||
                        (p.description||'').toLowerCase().includes(q)
                    );
                }

                // Sort
                result.sort((a, b) => {
                    switch (this.sortBy) {
                        case 'name_desc': return (b.item_name||'').localeCompare(a.item_name||'');
                        case 'price_asc': return parseFloat(a.selling_price||0) - parseFloat(b.selling_price||0);
                        case 'price_desc': return parseFloat(b.selling_price||0) - parseFloat(a.selling_price||0);
                        case 'stock_desc': return parseInt(b.quantity||0) - parseInt(a.quantity||0);
                        default: return (a.item_name||'').localeCompare(b.item_name||'');
                    }
                });

                this.filtered = result;
                this.totalPages = Math.max(1, Math.ceil(result.length / PER_PAGE));
                if (this.currentPage > this.totalPages) this.currentPage = 1;
                this.updatePaged();
                this.loading = false;
            });
        },

        updatePaged() {
            const start = (this.currentPage - 1) * PER_PAGE;
            this.paged = this.filtered.slice(start, start + PER_PAGE);
            // Page numbers (show at most 5 around current)
            const total = this.totalPages;
            const cur = this.currentPage;
            let pages = [];
            for (let i = Math.max(1, cur-2); i <= Math.min(total, cur+2); i++) pages.push(i);
            this.pageNumbers = pages;
        },

        goPage(n) {
            if (n < 1 || n > this.totalPages) return;
            this.currentPage = n;
            this.updatePaged();
            window.scrollTo({top: 0, behavior: 'smooth'});
        },

        // Modal
        openModal(p) {
            this.modalProduct = p;
            this.modalOpen = true;
            document.body.style.overflow = 'hidden';
        },
        closeModal() {
            this.modalOpen = false;
            document.body.style.overflow = '';
        },

        // Cart
        openCart() {
            this.cartOpen = true;
            document.body.style.overflow = 'hidden';
        },
        closeCart() {
            this.cartOpen = false;
            document.body.style.overflow = '';
        },
        addToCart(p) {
            const id = parseInt(p.id);
            const ex = this.cart.find(i => i.id === id);
            if (ex) {
                ex.qty = Math.min(ex.qty + 1, parseInt(p.quantity) || 99);
            } else {
                this.cart.push({ id, name: p.item_name, price: parseFloat(p.selling_price||0), qty: 1, max: parseInt(p.quantity)||99 });
            }
            this.saveCart();
            toast('✓ ' + p.item_name + ' added to cart');
            if (MODE === 'checkout') this.openCart();
        },
        removeFromCart(id) {
            this.cart = this.cart.filter(i => i.id !== id);
            this.saveCart();
        },
        changeQty(id, delta) {
            const item = this.cart.find(i => i.id === id);
            if (!item) return;
            const nq = Math.max(1, Math.min(item.qty + delta, item.max));
            item.qty = nq;
            this.saveCart();
        },
        saveCart() {
            localStorage.setItem('qpos_store_cart', JSON.stringify(this.cart));
        },
        doCheckout() {
            if (!this.cart.length) return;
            this.checkoutStep = 1;
            this.checkoutOpen = true;
            document.body.style.overflow = 'hidden';
        },
        closeCheckout() {
            this.checkoutOpen = false;
            this.checkoutStep = 1;
            document.body.style.overflow = '';
        },
        async submitOrder() {
            if (!this.orderForm.name || !this.orderForm.phone) {
                alert('Please enter your name and phone number.'); return;
            }
            this.submitting = true;
            try {
                const payload = {
                    customer_name:    this.orderForm.name,
                    customer_phone:   this.orderForm.phone,
                    customer_email:   this.orderForm.email,
                    delivery_address: this.orderForm.address,
                    delivery_notes:   this.orderForm.notes,
                    payment_method:   this.orderForm.payMethod,
                    items: this.cart.map(i => ({id:i.id, qty:i.qty}))
                };
                const r = await fetch('submit_order.php', {
                    method:'POST',
                    headers:{'Content-Type':'application/json'},
                    body: JSON.stringify(payload)
                });
                const d = await r.json();
                if (!d.ok) { alert('Error: '+(d.msg||'Could not place order')); return; }
                this.orderResult = d;
                this.checkoutStep = 2;
                // Clear cart after success
                this.cart = [];
                this.saveCart();
            } catch(err) {
                alert('Network error. Please try again.');
            } finally { this.submitting = false; }
        },
        downloadReceipt() {
            if (!this.orderResult) return;
            const d = this.orderResult;
            const lines = d.items.map(i => `  ${i.name} x${i.qty} .............. ${d.currency}${(i.price*i.qty).toFixed(2)}`).join('\n');
            const receipt = [
                '═══════════════════════════════════',
                `          ${d.store_name}`,
                d.store_address ? `   ${d.store_address}` : '',
                d.store_phone   ? `   Tel: ${d.store_phone}` : '',
                '═══════════════════════════════════',
                `Order No : ${d.order_no}`,
                `Date     : ${new Date().toLocaleString()}`,
                `Customer : ${d.customer.name}`,
                `Phone    : ${d.customer.phone}`,
                d.customer.address ? `Address  : ${d.customer.address}` : '',
                '───────────────────────────────────',
                'ITEMS:',
                lines,
                '───────────────────────────────────',
                `Subtotal : ${d.currency}${d.subtotal.toFixed(2)}`,
                `Tax      : ${d.currency}${d.tax.toFixed(2)}`,
                `TOTAL    : ${d.currency}${d.total.toFixed(2)}`,
                '───────────────────────────────────',
                `Payment  : ${d.payment_method_name}`,
                d.payment_instructions ? '\nPAYMENT DETAILS:\n'+d.payment_instructions : '',
                '═══════════════════════════════════',
                'Thank you for your order!',
            ].filter(l=>l!=='').join('\n');

            const blob = new Blob([receipt], {type:'text/plain'});
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `receipt-${d.order_no}.txt`;
            a.click();
        },

        getEmoji
    };
}

function toast(msg) {
    const w = document.getElementById('toastWrap');
    const t = document.createElement('div'); t.className = 'toast'; t.textContent = msg;
    w.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        // Alpine will handle via the overlay click, but also dispatch event
    }
});
</script>
</body>
</html>