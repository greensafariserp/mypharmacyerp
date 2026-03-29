<?php
/**
 * QuickPOS ERP Admin Navigation (admin/admin_nav.php)
 * Theme-aware | includes Accounting module link | theme switcher
 */

if (!function_exists('getLinkClasses')) {
    function getLinkClasses(string $file, string $currentPage): string {
        return ($file === $currentPage)
            ? 'nav-active whitespace-nowrap'
            : 'nav-link whitespace-nowrap';
    }
}

$currentPage = basename($_SERVER['PHP_SELF']);

$navGroups = [
    ['label'=>'Dashboard',   'page'=>'index.php',           'icon'=>'🏠'],
    ['label'=>'Users',       'page'=>'user_management.php', 'icon'=>'👤'],
    ['label'=>'CRM',         'page'=>'crm.php',             'icon'=>'🤝'],
    ['label'=>'Catalog',     'page'=>'catalog.php',         'icon'=>'📦'],
    ['label'=>'Purchases',   'page'=>'purchases.php',       'icon'=>'🛒'],
    ['label'=>'Sales',       'page'=>'sales_pos.php',       'icon'=>'🧾'],
    ['label'=>'Stock',       'page'=>'stock.php',           'icon'=>'🏭'],
    ['label'=>'Accounting',  'page'=>'accounting.php',      'icon'=>'📊'],
    ['label'=>'Expenses',    'page'=>'expenses.php',        'icon'=>'💸'],
    ['label'=>'Reports',     'page'=>'reports_hub.php',     'icon'=>'📈'],
    ['label'=>'Orders',      'page'=>'online_orders.php',   'icon'=>'🏪'],
    ['label'=>'System',      'page'=>'system.php',          'icon'=>'⚙️'],
];
?>
<script src="../assets/js/theme.js"></script>
<link  rel="stylesheet" href="../assets/css/themes.css">
<nav id="adminNav">
    <div class="nav-inner">
        <a href="index.php" class="nav-logo">Quick<span>POS</span> <em>ERP</em></a>
        <div class="nav-links" id="navLinks">
            <?php foreach ($navGroups as $g): ?>
            <a href="<?= $g['page'] ?>" class="<?= getLinkClasses($g['page'], $currentPage) ?>">
                <?= $g['icon'] ?> <?= $g['label'] ?>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="nav-right">
            <div class="theme-switcher" title="Switch UI theme">
                <button class="ts-btn" data-theme-btn="dark"  title="Dark">🌙</button>
                <button class="ts-btn" data-theme-btn="light" title="Light">☀️</button>
                <button class="ts-btn" data-theme-btn="glass" title="Glass">✨</button>
            </div>
            <a href="../pos.php" class="nav-pos-btn">▶ POS</a>
            <a href="../store/index.php" target="_blank" class="nav-store-btn">🏪 Store</a>
            <a href="../logout.php" class="nav-logout">Logout</a>
        </div>
        <button class="nav-burger" onclick="document.getElementById('navLinks').classList.toggle('open')">
            <span></span><span></span><span></span>
        </button>
    </div>
</nav>
<style>
#adminNav {
    background: var(--nav-bg, #13171f);
    border-bottom: 1px solid var(--nav-border, #22283a);
    position: sticky; top: 0; z-index: 400;
    backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
    transition: background .25s, border-color .25s;
}
.nav-inner { display: flex; align-items: center; gap: 6px; padding: 0 16px; height: 52px; }
.nav-logo { font-size:16px;font-weight:800;color:var(--accent);text-decoration:none;margin-right:8px;white-space:nowrap;flex-shrink:0; }
.nav-logo span { color: var(--accent2); }
.nav-logo em { font-style:normal;font-size:10px;color:var(--muted);font-weight:500;margin-left:4px; }
.nav-links { display:flex;align-items:center;gap:2px;flex:1;overflow-x:auto;scrollbar-width:none; }
.nav-links::-webkit-scrollbar { display:none; }
.nav-link,.nav-active { display:inline-flex;align-items:center;gap:4px;padding:6px 10px;border-radius:7px;font-size:12px;font-weight:600;text-decoration:none;transition:all .15s;white-space:nowrap;color:var(--text2); }
.nav-link:hover { background:var(--surface2);color:var(--text); }
.nav-active { background:var(--badge-bg);color:var(--accent); }
.nav-right { display:flex;align-items:center;gap:8px;flex-shrink:0;margin-left:8px; }
.theme-switcher { display:flex;align-items:center;gap:2px;background:var(--surface);border:1px solid var(--border);border-radius:999px;padding:3px 4px; }
.ts-btn { background:none;border:none;cursor:pointer;padding:3px 6px;border-radius:999px;font-size:13px;line-height:1;transition:background .15s;opacity:.65; }
.ts-btn:hover { background:var(--surface2);opacity:1; }
.ts-btn.active { background:var(--surface2);opacity:1;box-shadow:0 0 0 2px var(--accent); }
.nav-pos-btn { background:var(--accent);color:#fff;padding:5px 12px;border-radius:7px;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap;transition:filter .15s; }
.nav-pos-btn:hover { filter:brightness(1.15); }
.nav-store-btn { background:var(--accent2);color:#000;padding:5px 12px;border-radius:7px;font-size:12px;font-weight:700;text-decoration:none;white-space:nowrap; }
.nav-logout { font-size:12px;color:var(--muted);text-decoration:none; }
.nav-logout:hover { color:var(--danger); }
.nav-burger { display:none;flex-direction:column;gap:4px;background:none;border:none;cursor:pointer;padding:6px;flex-shrink:0; }
.nav-burger span { display:block;width:20px;height:2px;background:var(--text2);border-radius:2px; }
@media(max-width:768px) {
    .nav-links { display:none;position:absolute;top:52px;left:0;right:0;background:var(--surface);border-bottom:1px solid var(--border);flex-direction:column;padding:8px;gap:4px;z-index:300; }
    .nav-links.open { display:flex; }
    .nav-burger { display:flex; }
    .nav-store-btn { display:none; }
}
[data-theme="glass"] #adminNav { background:rgba(10,14,28,.80);border-bottom-color:rgba(255,255,255,.08); }
</style>
<script>
(function(){
    function highlightTheme(){
        const t = document.documentElement.getAttribute('data-theme')||'dark';
        document.querySelectorAll('.ts-btn').forEach(b=>b.classList.toggle('active',b.dataset.themeBtn===t));
    }
    highlightTheme();
    new MutationObserver(highlightTheme).observe(document.documentElement,{attributes:true,attributeFilter:['data-theme']});
})();
</script>
