<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QuickPOS ERP — Full User Guide</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=IBM+Plex+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ── Base ──────────────────────────────────────────────────── */
:root {
  --bg:       #0d1117;
  --bg2:      #080b10;
  --surface:  #161b22;
  --card:     #1c2128;
  --border:   #30363d;
  --text:     #e6edf3;
  --muted:    #8b949e;
  --accent:   #58a6ff;
  --green:    #3fb950;
  --yellow:   #d29922;
  --red:      #f85149;
  --purple:   #bc8cff;
  --teal:     #39d353;
  --orange:   #f0883e;
  --mono:     'IBM Plex Mono', monospace;
  --sans:     'Inter', system-ui, sans-serif;
  --radius:   10px;
}
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { scroll-behavior: smooth; }
body {
  font-family: var(--sans);
  background: var(--bg);
  color: var(--text);
  font-size: 15px;
  line-height: 1.7;
  display: flex;
}

/* ── Sidebar ────────────────────────────────────────────────── */
.sidebar {
  width: 280px;
  flex-shrink: 0;
  background: var(--surface);
  border-right: 1px solid var(--border);
  height: 100vh;
  position: sticky;
  top: 0;
  overflow-y: auto;
  padding: 24px 0 40px;
}
.sidebar::-webkit-scrollbar { width: 4px; }
.sidebar::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }

.sidebar-logo {
  padding: 0 20px 20px;
  border-bottom: 1px solid var(--border);
  margin-bottom: 12px;
}
.sidebar-logo .name { font-size: 18px; font-weight: 800; color: var(--accent); letter-spacing: -.4px; }
.sidebar-logo .name span { color: var(--green); }
.sidebar-logo .sub { font-size: 11px; color: var(--muted); margin-top: 2px; }

.nav-section {
  padding: 10px 20px 4px;
  font-size: 9.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .1em;
  color: var(--muted);
}
.nav-link {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 7px 20px;
  font-size: 13px;
  font-weight: 500;
  color: var(--muted);
  text-decoration: none;
  transition: all .12s;
  border-left: 2px solid transparent;
}
.nav-link:hover { color: var(--text); background: rgba(255,255,255,.04); }
.nav-link.active { color: var(--accent); border-left-color: var(--accent); background: rgba(88,166,255,.07); font-weight: 600; }
.nav-link .ni { font-size: 14px; width: 18px; text-align: center; flex-shrink: 0; }
.nav-link .badge {
  margin-left: auto;
  font-size: 9px;
  font-weight: 700;
  padding: 1px 6px;
  border-radius: 99px;
  background: rgba(88,166,255,.15);
  color: var(--accent);
}

/* ── Main content ────────────────────────────────────────────── */
.main {
  flex: 1;
  min-width: 0;
  padding: 0 0 80px;
}

/* ── Hero ──────────────────────────────────────────────────── */
.hero {
  background: linear-gradient(135deg, #0d1117 0%, #161b22 50%, #1a2332 100%);
  border-bottom: 1px solid var(--border);
  padding: 60px 48px 48px;
  position: relative;
  overflow: hidden;
}
.hero::before {
  content: '';
  position: absolute;
  top: -60px; right: -60px;
  width: 400px; height: 400px;
  background: radial-gradient(circle, rgba(88,166,255,.08) 0%, transparent 70%);
  pointer-events: none;
}
.hero::after {
  content: '';
  position: absolute;
  bottom: -40px; left: 40%;
  width: 300px; height: 300px;
  background: radial-gradient(circle, rgba(63,185,80,.06) 0%, transparent 70%);
  pointer-events: none;
}
.hero-tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(88,166,255,.1);
  border: 1px solid rgba(88,166,255,.2);
  border-radius: 99px;
  padding: 4px 14px;
  font-size: 12px;
  font-weight: 600;
  color: var(--accent);
  margin-bottom: 20px;
}
.hero h1 {
  font-size: 42px;
  font-weight: 900;
  letter-spacing: -1.5px;
  line-height: 1.1;
  margin-bottom: 16px;
}
.hero h1 span { color: var(--accent); }
.hero p {
  font-size: 17px;
  color: var(--muted);
  max-width: 580px;
  line-height: 1.6;
  margin-bottom: 28px;
}
.hero-links {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
.hl {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 9px 18px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
  transition: all .15s;
}
.hl-primary { background: var(--accent); color: #fff; }
.hl-primary:hover { filter: brightness(1.1); transform: translateY(-1px); }
.hl-ghost  { background: var(--card); color: var(--text); border: 1px solid var(--border); }
.hl-ghost:hover  { border-color: var(--accent); color: var(--accent); }
.hl-green  { background: rgba(63,185,80,.15); color: var(--green); border: 1px solid rgba(63,185,80,.25); }
.hl-green:hover  { background: rgba(63,185,80,.25); }
.hl-purple { background: rgba(188,140,255,.12); color: var(--purple); border: 1px solid rgba(188,140,255,.25); }
.hl-purple:hover { background: rgba(188,140,255,.22); }

/* ── Section ─────────────────────────────────────────────────── */
.section {
  padding: 48px 48px 0;
  max-width: 960px;
}
.section + .section { padding-top: 56px; }

.section-anchor { display: block; position: relative; top: -80px; visibility: hidden; }

.section-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 28px;
  padding-bottom: 16px;
  border-bottom: 1px solid var(--border);
}
.section-icon {
  width: 44px; height: 44px;
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: 22px;
  flex-shrink: 0;
}
.section-header h2 { font-size: 24px; font-weight: 800; letter-spacing: -.4px; }
.section-header p  { font-size: 13px; color: var(--muted); margin-top: 2px; }

/* ── Cards ────────────────────────────────────────────────────── */
.card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  margin-bottom: 16px;
}
.card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 14px;
  margin-bottom: 20px;
}
.feature-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 18px;
  transition: border-color .15s, transform .15s;
}
.feature-card:hover { border-color: var(--accent); transform: translateY(-2px); }
.fc-icon { font-size: 24px; margin-bottom: 10px; }
.fc-title { font-size: 14px; font-weight: 700; margin-bottom: 5px; }
.fc-desc  { font-size: 12.5px; color: var(--muted); line-height: 1.5; }

/* ── Steps ────────────────────────────────────────────────────── */
.steps { counter-reset: step; display: flex; flex-direction: column; gap: 0; }
.step {
  display: flex;
  gap: 16px;
  padding: 16px 0;
  border-bottom: 1px solid var(--border);
  counter-increment: step;
}
.step:last-child { border-bottom: none; }
.step-num {
  width: 28px; height: 28px;
  border-radius: 50%;
  background: rgba(88,166,255,.15);
  color: var(--accent);
  font-size: 12px;
  font-weight: 800;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
  margin-top: 2px;
  font-family: var(--mono);
}
.step-content h4 { font-size: 14px; font-weight: 700; margin-bottom: 4px; }
.step-content p  { font-size: 13px; color: var(--muted); }
.step-content p strong { color: var(--text); }

/* ── Key table ────────────────────────────────────────────────── */
.key-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.key-table th {
  text-align: left; padding: 8px 14px;
  background: var(--surface);
  font-size: 10px; font-weight: 700; text-transform: uppercase;
  letter-spacing: .06em; color: var(--muted);
  border-bottom: 1px solid var(--border);
}
.key-table td { padding: 10px 14px; border-bottom: 1px solid var(--border); }
.key-table tbody tr:last-child td { border-bottom: none; }
.key-table tbody tr:hover td { background: rgba(255,255,255,.03); }
kbd {
  display: inline-block;
  background: var(--surface);
  border: 1px solid var(--border);
  border-bottom: 2px solid var(--border);
  border-radius: 5px;
  padding: 2px 8px;
  font-family: var(--mono);
  font-size: 11px;
  font-weight: 600;
  color: var(--text);
  white-space: nowrap;
}

/* ── Badges ────────────────────────────────────────────────────── */
.badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 2px 8px; border-radius: 99px;
  font-size: 11px; font-weight: 700; white-space: nowrap;
}
.b-admin   { background: rgba(188,140,255,.15); color: var(--purple); }
.b-cashier { background: rgba(88,166,255,.15);  color: var(--accent); }
.b-client  { background: rgba(63,185,80,.15);   color: var(--green); }
.b-new     { background: rgba(240,136,62,.15);  color: var(--orange); border: 1px solid rgba(240,136,62,.3); }
.b-tip     { background: rgba(57,211,83,.1);    color: var(--teal); }

/* ── Info boxes ────────────────────────────────────────────────── */
.info-box {
  border-radius: var(--radius);
  padding: 14px 18px;
  margin: 16px 0;
  font-size: 13px;
  line-height: 1.6;
  display: flex;
  gap: 12px;
  align-items: flex-start;
}
.info-box .ib-icon { font-size: 18px; flex-shrink: 0; margin-top: 1px; }
.ib-blue   { background: rgba(88,166,255,.08); border: 1px solid rgba(88,166,255,.2); }
.ib-green  { background: rgba(63,185,80,.08);  border: 1px solid rgba(63,185,80,.2); }
.ib-yellow { background: rgba(210,153,34,.08); border: 1px solid rgba(210,153,34,.25); color: var(--yellow); }
.ib-red    { background: rgba(248,81,73,.08);  border: 1px solid rgba(248,81,73,.2);  color: var(--red); }

/* ── Module link rows ────────────────────────────────────────────── */
.module-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 16px;
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 8px;
  margin-bottom: 8px;
  flex-wrap: wrap;
  gap: 10px;
}
.mr-left { display: flex; align-items: center; gap: 12px; }
.mr-icon { font-size: 20px; width: 32px; text-align: center; }
.mr-title { font-size: 14px; font-weight: 700; }
.mr-desc  { font-size: 12px; color: var(--muted); }
.mr-link {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 5px 12px; border-radius: 6px;
  font-size: 12px; font-weight: 700;
  text-decoration: none;
  background: rgba(88,166,255,.12);
  color: var(--accent);
  border: 1px solid rgba(88,166,255,.2);
  transition: all .12s;
  white-space: nowrap;
}
.mr-link:hover { background: rgba(88,166,255,.22); }

/* ── Divider ──────────────────────────────────────────────────── */
.divider {
  border: none;
  border-top: 1px solid var(--border);
  margin: 40px 0 0;
}

/* ── Role table ──────────────────────────────────────────────────── */
.role-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 14px;
  margin-bottom: 20px;
}
.role-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 18px;
}
.role-card .rc-title { font-size: 15px; font-weight: 800; margin-bottom: 10px; }
.role-card ul { list-style: none; }
.role-card ul li {
  font-size: 12.5px;
  color: var(--muted);
  padding: 3px 0;
  border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 7px;
}
.role-card ul li:last-child { border-bottom: none; }
.role-card ul li::before { content: '✓'; color: var(--green); font-size: 10px; font-weight: 700; flex-shrink: 0; }
.role-card ul li.no::before { content: '✗'; color: var(--red); }

/* ── Theme preview ───────────────────────────────────────────────── */
.theme-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 12px; margin-bottom: 20px; }
.theme-swatch {
  border-radius: 10px;
  overflow: hidden;
  border: 1px solid var(--border);
  cursor: default;
}
.ts-preview { height: 80px; display: flex; align-items: center; justify-content: center; font-size: 28px; }
.ts-label { padding: 10px 14px; background: var(--card); }
.ts-label .tsn { font-size: 13px; font-weight: 700; }
.ts-label .tsd { font-size: 11px; color: var(--muted); margin-top: 2px; }

.ts-dark   .ts-preview { background: #0f1117; }
.ts-light  .ts-preview { background: #f0f4fa; }
.ts-glass  .ts-preview {
  background: linear-gradient(135deg, rgba(108,143,255,.2), rgba(56,232,176,.1));
  backdrop-filter: blur(20px);
}

/* ── Footer ──────────────────────────────────────────────────────── */
footer {
  border-top: 1px solid var(--border);
  padding: 32px 48px;
  margin-top: 60px;
  font-size: 12px;
  color: var(--muted);
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}

/* ── Scrollbar ────────────────────────────────────────────────────── */
::-webkit-scrollbar { width: 5px; }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 4px; }

/* ── Responsive ──────────────────────────────────────────────────── */
@media (max-width: 900px) {
  .sidebar { display: none; }
  .section { padding: 28px 20px 0; }
  .hero    { padding: 36px 20px 28px; }
  .hero h1 { font-size: 28px; }
  .role-grid { grid-template-columns: 1fr; }
  .theme-grid { grid-template-columns: 1fr 1fr; }
  footer { padding: 24px 20px; }
}

/* ── Print ────────────────────────────────────────────────────────── */
@media print {
  .sidebar { display: none; }
  body { background: #fff; color: #000; }
  .hero { background: #f8fafc; border-color: #ddd; }
  .card, .feature-card, .module-row { border-color: #ddd; background: #fafafa; }
}

/* ── Active nav highlight on scroll ───────────────────────────────── */
.toc-progress {
  position: fixed;
  top: 0; left: 280px; right: 0;
  height: 2px;
  background: var(--border);
  z-index: 100;
}
.toc-progress-bar {
  height: 100%;
  background: var(--accent);
  width: 0%;
  transition: width .1s;
}
</style>
</head>
<body>

<!-- Progress bar -->
<div class="toc-progress"><div class="toc-progress-bar" id="progressBar"></div></div>

<!-- ════════════ SIDEBAR ════════════ -->
<nav class="sidebar">
  <div class="sidebar-logo">
    <div class="name">Quick<span>POS</span></div>
    <div class="sub">Complete ERP User Guide</div>
  </div>

  <div class="nav-section">Getting Started</div>
  <a href="#overview"    class="nav-link active"><span class="ni">🏠</span> System Overview</a>
  <a href="#login"       class="nav-link"><span class="ni">🔐</span> Logging In</a>
  <a href="#roles"       class="nav-link"><span class="ni">👥</span> User Roles</a>
  <a href="#themes"      class="nav-link"><span class="ni">🎨</span> Themes & UI</a>

  <div class="nav-section">Admin Modules</div>
  <a href="#dashboard"   class="nav-link"><span class="ni">📊</span> Dashboard</a>
  <a href="#pos"         class="nav-link"><span class="ni">🧾</span> Point of Sale</a>
  <a href="#catalog"     class="nav-link"><span class="ni">📦</span> Products & Catalog</a>
  <a href="#purchases"   class="nav-link"><span class="ni">🛒</span> Purchases</a>
  <a href="#stock"       class="nav-link"><span class="ni">🏭</span> Stock Management</a>
  <a href="#sales"       class="nav-link"><span class="ni">💰</span> Sales & Invoicing</a>
  <a href="#crm"         class="nav-link"><span class="ni">🤝</span> CRM & Partners</a>
  <a href="#expenses"    class="nav-link"><span class="ni">💸</span> Expenses</a>
  <a href="#accounting"  class="nav-link"><span class="ni">📒</span> Accounting <span class="badge b-new">New</span></a>
  <a href="#reports"     class="nav-link"><span class="ni">📈</span> Reports</a>
  <a href="#users"       class="nav-link"><span class="ni">👤</span> User Management</a>
  <a href="#system"      class="nav-link"><span class="ni">⚙️</span> System Settings</a>

  <div class="nav-section">Portals</div>
  <a href="#cashier"     class="nav-link"><span class="ni">🖥️</span> Cashier Portal</a>
  <a href="#store"       class="nav-link"><span class="ni">🏪</span> Online Store</a>
  <a href="#orders"      class="nav-link"><span class="ni">📬</span> Online Orders <span class="badge b-new">New</span></a>

  <div class="nav-section">Reference</div>
  <a href="#keyboard"    class="nav-link"><span class="ni">⌨️</span> Keyboard Shortcuts</a>
  <a href="#offline"     class="nav-link"><span class="ni">📡</span> Offline Mode</a>
  <a href="#glossary"    class="nav-link"><span class="ni">📖</span> Glossary</a>
  <a href="#faq"         class="nav-link"><span class="ni">❓</span> FAQ</a>
</nav>

<!-- ════════════ MAIN ════════════ -->
<main class="main">

<!-- Hero -->
<section class="hero">
  <div class="hero-tag">📘 Full User Guide · Version 2.0</div>
  <h1>QuickPOS <span>ERP</span><br>Complete User Guide</h1>
  <p>Everything you need to operate your pharmacy ERP — from ringing up a sale at the POS to reconciling your accounts. Every module, every button, explained.</p>
  <div class="hero-links">
    <a href="/admin/" class="hl hl-primary">🖥 Open Admin Dashboard</a>
    <a href="/pos.php" class="hl hl-green">🧾 Open POS</a>
    <a href="/cashier/" class="hl hl-ghost">👤 Cashier Portal</a>
    <a href="/store/" class="hl hl-purple">🏪 Online Store</a>
  </div>
</section>

<!-- ─── OVERVIEW ─────────────────────────────────────────────── -->
<span class="section-anchor" id="overview"></span>
<div class="section">
  <div class="section-header">
    <div class="section-icon" style="background:rgba(88,166,255,.1)">🏠</div>
    <div><h2>System Overview</h2><p>What QuickPOS ERP is and how all the pieces connect</p></div>
  </div>

  <p style="margin-bottom:18px;color:var(--muted)">QuickPOS ERP is a full pharmacy management system with five main areas that work together:</p>

  <div class="card-grid">
    <div class="feature-card">
      <div class="fc-icon">🧾</div>
      <div class="fc-title">Point of Sale (POS)</div>
      <div class="fc-desc">Fast touchscreen and keyboard sales terminal. Handles cash, mobile money, card payments. Full offline support with auto-sync.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">🖥️</div>
      <div class="fc-title">Admin ERP Dashboard</div>
      <div class="fc-desc">Full business management — products, purchases, stock, sales history, expenses, accounting, reports, and system settings.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">👤</div>
      <div class="fc-title">Cashier Portal</div>
      <div class="fc-desc">Simplified view for till operators. Session management, customer lookup, today's sales summary, and expense recording.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">🏪</div>
      <div class="fc-title">Online Store</div>
      <div class="fc-desc">Public-facing product catalogue with shopping cart, checkout, delivery address capture, mobile money instructions, and receipt download.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">📒</div>
      <div class="fc-title">Accounting Module</div>
      <div class="fc-desc">Full double-entry bookkeeping. Chart of accounts, journal entries, AR/AP ledgers, balance sheet, P&L, and VAT reporting.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">📡</div>
      <div class="fc-title">Offline Sync</div>
      <div class="fc-desc">Sales recorded offline when internet drops. Auto-synced to server when connection returns. IndexedDB + Service Worker.</div>
    </div>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">💡</span>
    <div><strong>Two-location setup:</strong> If you run two branches (e.g. Lusaka + Livingstone), each can have its own XAMPP install running offline. The online server acts as the master sync point. Stock transfers between locations are recognised as inter-branch movements with proper accounting entries.</div>
  </div>
</div>

<!-- ─── LOGIN ──────────────────────────────────────────────── -->
<span class="section-anchor" id="login"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(63,185,80,.1)">🔐</div>
    <div><h2>Logging In</h2><p>Access credentials and entry points</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left">
      <span class="mr-icon">🔑</span>
      <div><div class="mr-title">Login Page</div><div class="mr-desc">Enter your email and password to access your role-specific portal</div></div>
    </div>
    <a href="quickpos/login.php" class="mr-link">Open Login →</a>
  </div>

  <div class="card" style="margin-top:16px">
    <table class="key-table">
      <thead><tr><th>Role</th><th>Default Email</th><th>Goes To</th></tr></thead>
      <tbody>
        <tr><td><span class="badge b-admin">Admin</span></td><td><code style="font-family:var(--mono);font-size:12px"><a href="/cdn-cgi/l/email-protection" class="__cf_email__" data-cfemail="d5b4b1b8bcbbe595a4a0bcb6bea5baa6fbb6bab8">[email&#160;protected]</a></code></td><td>Admin ERP Dashboard</td></tr>
        <tr><td><span class="badge b-cashier">Cashier</span></td><td><code style="font-family:var(--mono);font-size:12px"><a href="/cdn-cgi/l/email-protection" class="__cf_email__" data-cfemail="87e4e6f4efeee2f5c7f6f2eee4ecf7e8f4a9e4e8ea">[email&#160;protected]</a></code></td><td>Cashier Portal</td></tr>
        <tr><td><span class="badge b-client">Client</span></td><td>Set when adding customer</td><td>Account not active (store only)</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-yellow">
    <span class="ib-icon">⚠️</span>
    <div><strong>Change default passwords immediately.</strong> Go to Admin → User Management → Edit user → set a strong password before going live.</div>
  </div>
</div>

<!-- ─── ROLES ──────────────────────────────────────────────── -->
<span class="section-anchor" id="roles"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(188,140,255,.1)">👥</div>
    <div><h2>User Roles & Permissions</h2><p>What each type of user can see and do</p></div>
  </div>

  <div class="role-grid">
    <div class="role-card" style="border-color:rgba(188,140,255,.3)">
      <div class="rc-title"><span class="badge b-admin">🛡 Admin</span></div>
      <ul>
        <li>Full ERP dashboard access</li>
        <li>Add / edit / delete products</li>
        <li>Manage purchases & suppliers</li>
        <li>Stock transfers & adjustments</li>
        <li>Full accounting module</li>
        <li>All reports</li>
        <li>User & permission management</li>
        <li>System settings & themes</li>
        <li>Access POS as cashier</li>
        <li>View & manage online orders</li>
      </ul>
    </div>
    <div class="role-card" style="border-color:rgba(88,166,255,.3)">
      <div class="rc-title"><span class="badge b-cashier">🧾 Cashier</span></div>
      <ul>
        <li>Access POS terminal</li>
        <li>Process sales & returns</li>
        <li>Add / search customers</li>
        <li>View today's sales</li>
        <li>Record petty cash expenses</li>
        <li>Open / close daily session</li>
        <li>Product price lookup</li>
        <li class="no">Cannot access Admin ERP</li>
        <li class="no">Cannot edit products/prices</li>
        <li class="no">Cannot view accounting</li>
      </ul>
    </div>
    <div class="role-card" style="border-color:rgba(63,185,80,.3)">
      <div class="rc-title"><span class="badge b-client">🛍 Client</span></div>
      <ul>
        <li>Browse online store</li>
        <li>Add items to cart</li>
        <li>Place orders with delivery info</li>
        <li>Receive order receipt</li>
        <li class="no">No admin access</li>
        <li class="no">No POS access</li>
        <li class="no">No cashier access</li>
      </ul>
    </div>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">🔑</span>
    <div><strong>Granular permissions:</strong> Go to <a href="quickpos/admin/user_management.php" style="color:var(--accent)">Admin → User Management</a>, find any cashier or staff user, and click <strong>Permissions</strong> to grant or restrict access to specific modules (e.g. allow a cashier to view reports but not edit products).</div>
  </div>
</div>

<!-- ─── THEMES ──────────────────────────────────────────────── -->
<span class="section-anchor" id="themes"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(240,136,62,.1)">🎨</div>
    <div><h2>Themes & UI Customisation</h2><p>Switch between 3 visual styles from any screen</p></div>
  </div>

  <div class="theme-grid">
    <div class="theme-swatch ts-dark">
      <div class="ts-preview">🌙</div>
      <div class="ts-label"><div class="tsn">Dark Mode</div><div class="tsd">Deep navy — default. Best for long shifts, low-light environments.</div></div>
    </div>
    <div class="theme-swatch ts-light">
      <div class="ts-preview" style="color:#374151">☀️</div>
      <div class="ts-label"><div class="tsn">Light Mode</div><div class="tsd">Clean white. Best for bright environments and printing screenshots.</div></div>
    </div>
    <div class="theme-swatch ts-glass">
      <div class="ts-preview">✨</div>
      <div class="ts-label"><div class="tsn">Glassmorphism</div><div class="tsd">iOS 18-style frosted glass. Liquid ripple animations, round buttons.</div></div>
    </div>
  </div>

  <p style="color:var(--muted);font-size:13px;margin-bottom:14px">To switch theme, click the <strong>🌙 ☀️ ✨</strong> buttons in the top-right of any admin or POS page. The theme syncs to the database and applies to all pages instantly.</p>

  <div class="info-box ib-green">
    <span class="ib-icon">💡</span>
    <div>As a reseller, each client can have their own theme. The active theme is stored in the database — just set it once in Admin and it applies to everyone on that installation.</div>
  </div>
</div>

<!-- ─── DASHBOARD ────────────────────────────────────────────── -->
<span class="section-anchor" id="dashboard"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(88,166,255,.1)">📊</div>
    <div><h2>Admin Dashboard</h2><p>Your daily overview at a glance</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🏠</span>
      <div><div class="mr-title">ERP Dashboard</div><div class="mr-desc">Revenue, sales count, low stock alerts, expense totals — all today's KPIs</div></div>
    </div>
    <a href="quickpos/admin/index.php" class="mr-link">Open Dashboard →</a>
  </div>

  <div class="card">
    <p style="font-size:13px;font-weight:700;margin-bottom:12px">Dashboard KPI Cards</p>
    <table class="key-table">
      <thead><tr><th>Card</th><th>What it shows</th></tr></thead>
      <tbody>
        <tr><td>💰 Revenue Today</td><td>Total sales amount for today (completed sales only)</td></tr>
        <tr><td>🧾 Sales Today</td><td>Number of completed transactions today</td></tr>
        <tr><td>⚠️ Low Stock Items</td><td>Products at or below their individual reorder point</td></tr>
        <tr><td>💸 Expenses (Month)</td><td>Total expenses recorded this calendar month</td></tr>
      </tbody>
    </table>
  </div>

  <p style="color:var(--muted);font-size:13px">Click any module card to jump directly into that area. The <strong>Open POS</strong> button in the top right takes you straight to the till.</p>
</div>

<!-- ─── POS ────────────────────────────────────────────────── -->
<span class="section-anchor" id="pos"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(63,185,80,.1)">🧾</div>
    <div><h2>Point of Sale (POS)</h2><p>The main sales terminal — ringing up customers</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🧾</span>
      <div><div class="mr-title">POS Terminal</div><div class="mr-desc">Full touchscreen + keyboard sales interface</div></div>
    </div>
    <a href="quickpos/pos.php" class="mr-link">Open POS →</a>
  </div>

  <div class="card" style="margin-top:16px">
    <p style="font-size:13px;font-weight:700;margin-bottom:14px">How to Process a Sale — Step by Step</p>
    <div class="steps">
      <div class="step">
        <div class="step-num">1</div>
        <div class="step-content"><h4>Find a product</h4><p>Type in the <strong>Search box</strong> (top left) to filter by name or SKU, or click a product card directly. Use the <strong>Category dropdown</strong> to filter by type.</p></div>
      </div>
      <div class="step">
        <div class="step-num">2</div>
        <div class="step-content"><h4>Add to cart</h4><p>Click any product card to add it. Press <kbd>1</kbd>–<kbd>9</kbd> on keyboard to add the corresponding card. Use <strong>+/−</strong> buttons in cart to adjust quantity, or type directly in the quantity field.</p></div>
      </div>
      <div class="step">
        <div class="step-num">3</div>
        <div class="step-content"><h4>Select customer (optional)</h4><p>Search by name or phone in the <strong>Customer</strong> box on the right. Click <strong>+ Add</strong> to create a new customer on the spot. Leave blank for walk-in sales.</p></div>
      </div>
      <div class="step">
        <div class="step-num">4</div>
        <div class="step-content"><h4>Choose payment method</h4><p>Select <strong>Cash, Mobile Money, Card,</strong> or any other configured method. If bank or mobile money instructions are set up, they appear automatically below the buttons.</p></div>
      </div>
      <div class="step">
        <div class="step-num">5</div>
        <div class="step-content"><h4>Enter amount tendered</h4><p>Use the <strong>on-screen numpad</strong> or type directly on the keyboard. The system calculates change automatically. Quick-amount buttons (e.g. K100, K200) appear above the numpad.</p></div>
      </div>
      <div class="step">
        <div class="step-num">6</div>
        <div class="step-content"><h4>Complete the sale</h4><p>Click <strong>✓ Complete Sale</strong> or press <kbd>F9</kbd>. A receipt link appears — click to print or view. The cart clears automatically ready for the next sale.</p></div>
      </div>
    </div>
  </div>

  <div class="card" style="margin-top:16px">
    <p style="font-size:13px;font-weight:700;margin-bottom:12px">POS Keyboard Shortcuts</p>
    <table class="key-table">
      <thead><tr><th>Key</th><th>Action</th></tr></thead>
      <tbody>
        <tr><td><kbd>F1</kbd></td><td>Focus product search box</td></tr>
        <tr><td><kbd>F8</kbd></td><td>Focus amount tendered field</td></tr>
        <tr><td><kbd>F9</kbd> or <kbd>F12</kbd></td><td>Complete / process sale</td></tr>
        <tr><td><kbd>F10</kbd></td><td>Cancel / clear cart</td></tr>
        <tr><td><kbd>1</kbd> – <kbd>9</kbd></td><td>Add corresponding product card to cart</td></tr>
        <tr><td><kbd>Enter</kbd> (in search)</td><td>Add first matching product</td></tr>
        <tr><td><kbd>Escape</kbd> (in search)</td><td>Clear search filter</td></tr>
        <tr><td><kbd>0</kbd>–<kbd>9</kbd>, <kbd>.</kbd></td><td>Type amount into numpad (when not in a field)</td></tr>
        <tr><td><kbd>Backspace</kbd></td><td>Delete last digit from numpad</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-green">
    <span class="ib-icon">📡</span>
    <div><strong>Offline mode:</strong> If internet drops mid-shift, the POS keeps working. Sales are saved locally and automatically uploaded when the connection returns. A yellow banner shows how many sales are pending sync.</div>
  </div>
</div>

<!-- ─── CATALOG ─────────────────────────────────────────────── -->
<span class="section-anchor" id="catalog"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(57,211,83,.1)">📦</div>
    <div><h2>Products & Catalog</h2><p>Managing your full product database</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">📦</span><div><div class="mr-title">Product Catalog</div><div class="mr-desc">Products, categories, brands, units, price groups, labels</div></div></div>
    <a href="quickpos/admin/catalog.php" class="mr-link">Open Catalog →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>📦 Products</td><td>Add, edit, delete products. Set SKU, cost price, selling price, category, description, reorder point</td></tr>
        <tr><td>🏷 Categories</td><td>Create product categories (e.g. Antibiotics, Analgesics, Vitamins)</td></tr>
        <tr><td>🏭 Brands</td><td>Manage supplier brands and manufacturers</td></tr>
        <tr><td>📏 Units</td><td>Define units of measure (Each, Box, Strip, mL, kg…)</td></tr>
        <tr><td>💲 Price Groups</td><td>Create pricing tiers (e.g. Wholesale, Retail, Staff)</td></tr>
        <tr><td>🔖 Labels</td><td>Configure barcode label layouts for shelf printing</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">⚠️</span>
    <div><strong>Reorder Points:</strong> Set a per-product minimum stock level. When stock drops to or below this number, the item appears in the Low Stock Alerts tab (<a href="quickpos/admin/stock.php?tab=lowstock" style="color:var(--accent)">Stock → Low Stock</a>). Default is 5 units.</div>
  </div>
</div>

<!-- ─── PURCHASES ────────────────────────────────────────────── -->
<span class="section-anchor" id="purchases"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(240,136,62,.1)">🛒</div>
    <div><h2>Purchases</h2><p>Receiving stock from suppliers, GRVs, returns, and payments</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🛒</span><div><div class="mr-title">Purchases Module</div><div class="mr-desc">Purchase orders, GRVs, returns, supplier payments</div></div></div>
    <a href="quickpos/admin/purchases.php" class="mr-link">Open Purchases →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>📋 List Purchases</td><td>View all purchase orders with supplier, status, total, and paid amounts</td></tr>
        <tr><td>➕ Add Purchase</td><td>Create a new purchase order — select supplier, add line items with qty & unit price, enter <strong>Supplier Invoice No.</strong> and due date</td></tr>
        <tr><td>↩ Purchase Returns</td><td>Record items returned to a supplier with reason and amount</td></tr>
        <tr><td>💳 Purchase Payments</td><td>Record payments made to suppliers against outstanding purchase orders</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-green">
    <span class="ib-icon">📒</span>
    <div><strong>Auto AP Bill:</strong> When you create a purchase order, an <strong>Accounts Payable bill</strong> is automatically created in the Accounting module — so your payables ledger stays current without double-entry.</div>
  </div>
</div>

<!-- ─── STOCK ──────────────────────────────────────────────── -->
<span class="section-anchor" id="stock"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(56,189,248,.1)">🏭</div>
    <div><h2>Stock Management</h2><p>Stock levels, transfers between branches, adjustments, and low stock alerts</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🏭</span><div><div class="mr-title">Stock Module</div><div class="mr-desc">All inventory management in one place</div></div></div>
    <a href="quickpos/admin/stock.php" class="mr-link">Open Stock →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>📦 Stock Levels</td><td>View every product's current quantity, cost price, selling price, and category. Export to CSV/Excel.</td></tr>
        <tr><td>🔄 Transfers</td><td>Move stock between locations (e.g. Lusaka branch → Livingstone branch). Creates an accounting journal entry for the transfer value.</td></tr>
        <tr><td>🛠 Adjustments</td><td>Correct stock counts after stocktake. Enter qty adjustments (+/-). System records before/after values.</td></tr>
        <tr><td>⚠️ Low Stock Alerts</td><td>All items at or below their reorder point. <strong>Set per-product reorder thresholds inline</strong> — type a new number and click 🎯 Save. Click 📥 Reorder to create a purchase order.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">🔄</span>
    <div><strong>Inter-branch transfers (two dispensaries):</strong> Both locations are owned by one owner but treated as separate financial entities. When you complete a transfer, the system automatically creates a <strong>journal entry</strong> — debiting stock-in at the receiving location and crediting stock-out at the sending location — so both Accounts Payable and Receivable are recognised correctly.</div>
  </div>
</div>

<!-- ─── SALES ──────────────────────────────────────────────── -->
<span class="section-anchor" id="sales"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(99,102,241,.1)">💰</div>
    <div><h2>Sales & Invoicing</h2><p>Full sales history, smart invoices, quotes, returns, and discounts</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🧾</span><div><div class="mr-title">Sales & POS Module</div><div class="mr-desc">All sales records, invoicing, quotes, returns, shipments, discounts</div></div></div>
    <a href="quickpos/admin/sales_pos.php" class="mr-link">Open Sales →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>📋 All Sales</td><td>Complete transaction history with date filter. View individual sales, void or purge records. <strong>Sales by Payment Mode</strong> breakdown bar shows revenue per method.</td></tr>
        <tr><td>🧾 Smart Invoice</td><td>Create professional invoices manually (not via POS). Add customer, line items, tax, discount, and print/email.</td></tr>
        <tr><td>🖥 POS Sessions</td><td>View all cashier sessions — opening cash, closing cash, total sales, discrepancies.</td></tr>
        <tr><td>📝 Drafts / Laybys</td><td>Saved incomplete sales (laybys). View payment history and outstanding balances.</td></tr>
        <tr><td>📄 Quotations</td><td>Create price quotes. Convert accepted quotes into completed sales.</td></tr>
        <tr><td>↩ Sell Returns</td><td>Process customer returns. Stock is automatically added back.</td></tr>
        <tr><td>🚚 Shipments</td><td>Track delivery status for orders dispatched.</td></tr>
        <tr><td>🏷 Discounts</td><td>Create fixed or percentage discount codes. Set minimum order value and validity dates.</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- ─── CRM ────────────────────────────────────────────────── -->
<span class="section-anchor" id="crm"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(56,232,176,.1)">🤝</div>
    <div><h2>CRM & Partners</h2><p>Customers, suppliers, and contact management</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🤝</span><div><div class="mr-title">CRM Module</div><div class="mr-desc">Suppliers, customers, groups, and contact import</div></div></div>
    <a href="quickpos/admin/crm.php" class="mr-link">Open CRM →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>🏭 Suppliers</td><td>Add/edit suppliers — name, contact, address, payment terms, VAT number. Used in Purchase Orders.</td></tr>
        <tr><td>👥 Customers</td><td>Full customer database — name, phone, email, address, medical notes (allergies, conditions), purchase history.</td></tr>
        <tr><td>🏷 Customer Groups</td><td>Group customers by type (e.g. Wholesale, Retail, Staff) and assign group-level discounts.</td></tr>
        <tr><td>📥 Import Contacts</td><td>Bulk import customers or suppliers via CSV.</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- ─── EXPENSES ─────────────────────────────────────────────── -->
<span class="section-anchor" id="expenses"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(248,81,73,.1)">💸</div>
    <div><h2>Expenses</h2><p>Track all business outgoings</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">💸</span><div><div class="mr-title">Expenses Module</div><div class="mr-desc">Record, categorise, and report on all expenses</div></div></div>
    <a href="quickpos/admin/expenses.php" class="mr-link">Open Expenses →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>📋 List Expenses</td><td>All recorded expenses with date, category, amount, and notes. Filter by date range.</td></tr>
        <tr><td>➕ Add Expense</td><td>Record an expense — select category (Rent, Utilities, Salary, etc.), enter amount, date, and description.</td></tr>
        <tr><td>🏷 Expense Categories</td><td>Create custom expense categories to match your chart of accounts.</td></tr>
      </tbody>
    </table>
  </div>
  <p style="color:var(--muted);font-size:13px;margin-top:12px">Cashiers can also record petty cash expenses directly from their portal for session-level cash management.</p>
</div>

<!-- ─── ACCOUNTING ───────────────────────────────────────────── -->
<span class="section-anchor" id="accounting"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(88,166,255,.1)">📒</div>
    <div><h2>Accounting Module <span class="badge b-new">New</span></h2><p>Full double-entry bookkeeping — comparable to Xero / Sage Pastel</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">📒</span><div><div class="mr-title">Accounting</div><div class="mr-desc">Chart of Accounts, Journals, AR, AP, Balance Sheet, P&L, VAT</div></div></div>
    <a href="quickpos/admin/accounting.php" class="mr-link">Open Accounting →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Section</th><th>What it does</th></tr></thead>
      <tbody>
        <tr><td>🏠 Dashboard</td><td>Revenue, gross profit, net profit, AR outstanding, AP outstanding at a glance. Date range filter.</td></tr>
        <tr><td>📋 Chart of Accounts</td><td>70+ pre-seeded accounts (Assets, Liabilities, Equity, Revenue, Expenses, COGS). Add, edit, or deactivate. System accounts are locked. Codes follow standard accounting numbering (1000–6900).</td></tr>
        <tr><td>📓 Journal Entries</td><td>Create manual double-entry journals. System validates that debits = credits before posting. Reverse any posted entry with one click — creates a mirror entry automatically.</td></tr>
        <tr><td>⚖️ Balance Sheet</td><td>Real-time balance sheet — Assets vs Liabilities + Equity. Shows balance check to confirm it balances. Print-ready.</td></tr>
        <tr><td>📥 Accounts Receivable</td><td>Create customer invoices, record receipts, allocate payments to invoices. Aged debtor analysis — Current / 1-30 / 31-60 / 61-90 / 90+ days.</td></tr>
        <tr><td>📤 Accounts Payable</td><td>Create supplier bills, record payments, allocate to bills. Aged creditor analysis. Automatically populated when you create a Purchase Order.</td></tr>
        <tr><td>📈 Profit & Loss</td><td>Revenue, COGS, Gross Profit, Operating Expenses, Net Profit. Shows gross margin % and net margin %.</td></tr>
        <tr><td>🧾 VAT / Tax Report</td><td>VAT collected (output), VAT paid (input), net VAT payable or refund due. Filter by date range.</td></tr>
        <tr><td>💳 Payment Methods</td><td>Configure all accepted payment methods — add bank account details and mobile money instructions that appear on POS and online store checkout.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">💡</span>
    <div><strong>Payment Method Instructions:</strong> Go to <a href="quickpos/admin/accounting.php?tab=payment_methods" style="color:var(--accent)">Accounting → Payment Methods</a>, click Edit on Mobile Money, and enter your bank account number, branch, and any reference instructions. These appear automatically at POS and at online store checkout when the customer selects that method.</div>
  </div>
</div>

<!-- ─── REPORTS ──────────────────────────────────────────────── -->
<span class="section-anchor" id="reports"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(210,153,34,.1)">📈</div>
    <div><h2>Reports Hub</h2><p>15+ business intelligence reports</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">📈</span><div><div class="mr-title">Reports Hub</div><div class="mr-desc">P&L, tax, stock, sales rep, trending products, and more</div></div></div>
    <a href="quickpos/admin/reports_hub.php" class="mr-link">Open Reports →</a>
  </div>

  <div class="card-grid" style="margin-top:14px">
    <div class="feature-card"><div class="fc-icon">📊</div><div class="fc-title">Profit & Loss</div><div class="fc-desc">Revenue, COGS, gross profit, expenses, net profit with margin percentages.</div></div>
    <div class="feature-card"><div class="fc-icon">🛒</div><div class="fc-title">Purchase & Sale</div><div class="fc-desc">Daily purchase vs sales comparison chart. Spot overbuying or underselling.</div></div>
    <div class="feature-card"><div class="fc-icon">🧾</div><div class="fc-title">Tax Report</div><div class="fc-desc">Total VAT collected, period-by-period breakdown for ZRA filing.</div></div>
    <div class="feature-card"><div class="fc-icon">🏭</div><div class="fc-title">Stock Report</div><div class="fc-desc">Full inventory valuation at cost and selling price.</div></div>
    <div class="feature-card"><div class="fc-icon">📦</div><div class="fc-title">Trending Products</div><div class="fc-desc">Best and worst selling items by period. Useful for purchasing decisions.</div></div>
    <div class="feature-card"><div class="fc-icon">👥</div><div class="fc-title">Customer Report</div><div class="fc-desc">Top customers by spend. Lifetime value and frequency.</div></div>
    <div class="feature-card"><div class="fc-icon">🏭</div><div class="fc-title">Supplier Report</div><div class="fc-desc">Spend by supplier, outstanding payables, payment history.</div></div>
    <div class="feature-card"><div class="fc-icon">💳</div><div class="fc-title">Payment Methods</div><div class="fc-desc">Revenue split by cash, mobile money, card — for daily reconciliation.</div></div>
  </div>

  <p style="color:var(--muted);font-size:13px">All reports support date range filtering. Most can be exported to CSV or Excel using the buttons above each table.</p>
</div>

<!-- ─── USERS ──────────────────────────────────────────────── -->
<span class="section-anchor" id="users"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(188,140,255,.1)">👤</div>
    <div><h2>User Management</h2><p>Add staff, set roles, configure granular permissions</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">👤</span><div><div class="mr-title">User Management</div><div class="mr-desc">Users, roles, commission agents, customer groups</div></div></div>
    <a href="quickpos/admin/user_management.php" class="mr-link">Open User Management →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you can do</th></tr></thead>
      <tbody>
        <tr><td>👤 Users</td><td>Add/edit/delete staff. Set name, email, phone, role. Click <strong>Permissions</strong> on any user to set granular module access.</td></tr>
        <tr><td>🛡 Roles</td><td>Create custom roles beyond the built-in Admin/Cashier/Client.</td></tr>
        <tr><td>💰 Commission Agents</td><td>Track sales representatives with configurable commission rates (%).</td></tr>
        <tr><td>🏷 Customer Groups</td><td>Group customers and set group-level discount percentages.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">🔑</span>
    <div>
      <strong>Setting permissions for a cashier:</strong>
      <ol style="margin-top:8px;padding-left:18px;font-size:13px;line-height:1.8">
        <li>Go to User Management → Users tab</li>
        <li>Find the cashier and click <strong>Permissions</strong></li>
        <li>Check the boxes for what they should access (e.g. "View Reports", "View Stock")</li>
        <li>Click <strong>Save Permissions</strong></li>
      </ol>
    </div>
  </div>
</div>

<!-- ─── SYSTEM ──────────────────────────────────────────────── -->
<span class="section-anchor" id="system"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(100,116,139,.1)">⚙️</div>
    <div><h2>System Settings</h2><p>Configure every aspect of the business</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">⚙️</span><div><div class="mr-title">System Settings</div><div class="mr-desc">Business details, locations, invoicing, barcodes, tax rates, e-commerce, activity log</div></div></div>
    <a href="quickpos/admin/system.php" class="mr-link">Open Settings →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Tab</th><th>What you configure</th></tr></thead>
      <tbody>
        <tr><td>🏢 Business</td><td>Store name, address, phone, email, VAT number, currency symbol, default tax rate, financial year start</td></tr>
        <tr><td>📍 Locations</td><td>Add / edit physical branches. Each location used in stock transfers.</td></tr>
        <tr><td>🧾 Invoice Settings</td><td>Invoice prefix (e.g. INV-), footer text, payment terms, whether to show tax & barcode on receipt</td></tr>
        <tr><td>📊 Barcode Settings</td><td>Barcode type (CODE128, QR), label dimensions, font size for shelf labels</td></tr>
        <tr><td>% Tax Rates</td><td>Add multiple tax rates (VAT 16%, Zero Rated, Exempt). Set a default rate.</td></tr>
        <tr><td>📧 Notifications</td><td>Configure notification message templates for customer communications</td></tr>
        <tr><td>🛒 E-Commerce</td><td>Online store settings — store title, banner, primary colour, show/hide prices, out-of-stock visibility, products per page, store mode (Catalogue vs Checkout)</td></tr>
        <tr><td>📋 Activity Log</td><td>Full audit trail of every action in the system — who did what and when. Filter and export. Clear old entries.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-yellow">
    <span class="ib-icon">🖼️</span>
    <div><strong>Pharmacy logo:</strong> Upload your logo under <strong>Business Settings</strong>. It appears on invoices, receipts, and the online store header automatically.</div>
  </div>
</div>

<!-- ─── CASHIER PORTAL ────────────────────────────────────────── -->
<span class="section-anchor" id="cashier"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(88,166,255,.1)">🖥️</div>
    <div><h2>Cashier Portal</h2><p>Simple, clean dashboard for till operators</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🖥️</span><div><div class="mr-title">Cashier Dashboard</div><div class="mr-desc">Minimal interface built for speed at the till</div></div></div>
    <a href="quickpos/cashier/" class="mr-link">Open Cashier Portal →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Feature</th><th>Description</th></tr></thead>
      <tbody>
        <tr><td>📊 KPI Cards</td><td>Today's sales total, cash sales, expected cash in drawer, expenses at a glance</td></tr>
        <tr><td>🧾 Open POS</td><td>One click to jump to the full POS terminal</td></tr>
        <tr><td>📋 Today's Sales</td><td>List of all transactions for today's session with time, customer, amount, and payment method</td></tr>
        <tr><td>👥 Customer CRU</td><td>Search existing customers or add new ones. Edit name, phone, email directly from cashier portal.</td></tr>
        <tr><td>🔍 Product Lookup</td><td>Search any product by name or SKU to check price and stock level — without opening the POS</td></tr>
        <tr><td>💸 Add Expense</td><td>Record petty cash, refunds, withdrawals against the current session</td></tr>
        <tr><td>🔒 Close Session</td><td>Shows expected cash (starting + cash sales − expenses). Enter actual cash counted to close session and record any overage or shortage.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="info-box ib-green">
    <span class="ib-icon">⚡</span>
    <div><strong>Session auto-management:</strong> Sessions start automatically when a cashier logs in. Old sessions (from previous day or 24+ hours) are automatically closed. Expected cash is correctly calculated at all times — no more phantom "pending" amounts after session close.</div>
  </div>
</div>

<!-- ─── ONLINE STORE ──────────────────────────────────────────── -->
<span class="section-anchor" id="store"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(56,232,176,.1)">🏪</div>
    <div><h2>Online Store</h2><p>Public-facing customer storefront — accessible by anyone with the link</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">🏪</span><div><div class="mr-title">Online Store</div><div class="mr-desc">Customer-facing product catalogue and checkout</div></div></div>
    <a href="quickpos/store/" class="mr-link" target="_blank">Open Store →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <p style="font-size:13px;font-weight:700;margin-bottom:14px">Customer Journey — From Browse to Receipt</p>
    <div class="steps">
      <div class="step">
        <div class="step-num">1</div>
        <div class="step-content"><h4>Browse products</h4><p>Customers search by name, filter by category, sort by price or stock. Products show price and in-stock status.</p></div>
      </div>
      <div class="step">
        <div class="step-num">2</div>
        <div class="step-content"><h4>Add to cart</h4><p>Tap any product to add to cart. Tap again to increase quantity. Cart icon shows running total. Cart does not pop open automatically — it opens when the customer wants.</p></div>
      </div>
      <div class="step">
        <div class="step-num">3</div>
        <div class="step-content"><h4>Review cart</h4><p>Open cart drawer to see all items with quantities and prices. Adjust quantities or remove items. See running total.</p></div>
      </div>
      <div class="step">
        <div class="step-num">4</div>
        <div class="step-content"><h4>Proceed to checkout</h4><p>Enter <strong>full name, phone number</strong> (required), email, <strong>delivery address</strong>, and any additional notes (e.g. allergies, specific instructions).</p></div>
      </div>
      <div class="step">
        <div class="step-num">5</div>
        <div class="step-content"><h4>Select payment method</h4><p>Choose from configured methods (Mobile Money, Bank Transfer, Cash on Delivery, etc.). The <strong>bank account details and payment instructions</strong> appear immediately below the selection.</p></div>
      </div>
      <div class="step">
        <div class="step-num">6</div>
        <div class="step-content"><h4>Place order</h4><p>Cart is cleared. Order confirmation shows payment instructions again with a <strong>reference number</strong> to use when paying. Customer can <strong>download a receipt</strong> as a text file.</p></div>
      </div>
    </div>
  </div>

  <div class="info-box ib-blue">
    <span class="ib-icon">⚙️</span>
    <div><strong>Configure the store:</strong> Go to <a href="quickpos/admin/system.php?tab=ecommerce" style="color:var(--accent)">System → E-Commerce</a> to set store mode (Catalogue Only vs Full Checkout), primary colour, banner text, products per page, and whether to show prices and out-of-stock items.</div>
  </div>
</div>

<!-- ─── ONLINE ORDERS ────────────────────────────────────────── -->
<span class="section-anchor" id="orders"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(57,211,83,.1)">📬</div>
    <div><h2>Online Orders Management <span class="badge b-new">New</span></h2><p>Track, confirm, and dispatch store orders from admin</p></div>
  </div>

  <div class="module-row">
    <div class="mr-left"><span class="mr-icon">📬</span><div><div class="mr-title">Online Orders</div><div class="mr-desc">Manage all orders placed through the online store</div></div></div>
    <a href="quickpos/admin/online_orders.php" class="mr-link">Open Orders →</a>
  </div>

  <div class="card" style="margin-top:14px">
    <table class="key-table">
      <thead><tr><th>Order Status</th><th>Meaning / Action</th></tr></thead>
      <tbody>
        <tr><td>🟡 Pending</td><td>New order just placed. Customer has been shown payment instructions. Click <strong>✓ Confirm</strong> once payment is verified.</td></tr>
        <tr><td>🟢 Confirmed</td><td>Payment verified. Order is being prepared. Click <strong>🚚 Dispatch</strong> when sent out.</td></tr>
        <tr><td>🔵 Processing</td><td>Being prepared / packed.</td></tr>
        <tr><td>🟣 Dispatched</td><td>Sent to customer. Click <strong>✓ Delivered</strong> when delivered.</td></tr>
        <tr><td>✅ Delivered</td><td>Complete. Final state.</td></tr>
        <tr><td>🔴 Cancelled</td><td>Order cancelled. Click ✕ on any order to cancel.</td></tr>
      </tbody>
    </table>
  </div>

  <p style="color:var(--muted);font-size:13px;margin-top:12px">Click <strong>View</strong> on any order to see the full order details — customer info, delivery address, all items with prices, payment method, and instructions. Use the status filter tabs to focus on Pending or Dispatched orders.</p>
</div>

<!-- ─── KEYBOARD SHORTCUTS ────────────────────────────────────── -->
<span class="section-anchor" id="keyboard"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(100,116,139,.1)">⌨️</div>
    <div><h2>Keyboard Shortcuts</h2><p>Work faster without touching the mouse</p></div>
  </div>

  <p style="color:var(--muted);font-size:13px;margin-bottom:14px;font-weight:700">POS Terminal</p>
  <div class="card" style="margin-bottom:16px">
    <table class="key-table">
      <thead><tr><th style="width:180px">Shortcut</th><th>Action</th><th>Works When</th></tr></thead>
      <tbody>
        <tr><td><kbd>F1</kbd></td><td>Focus product search & select all</td><td>Anywhere on POS</td></tr>
        <tr><td><kbd>F8</kbd></td><td>Focus tender amount field</td><td>Anywhere on POS</td></tr>
        <tr><td><kbd>F9</kbd> / <kbd>F12</kbd></td><td>Complete / process sale</td><td>When cart has items and tender ≥ total</td></tr>
        <tr><td><kbd>F10</kbd></td><td>Cancel sale (clears cart)</td><td>When cart has items</td></tr>
        <tr><td><kbd>1</kbd> – <kbd>9</kbd></td><td>Add product card 1–9 to cart</td><td>No input focused</td></tr>
        <tr><td><kbd>Enter</kbd></td><td>Add first search result to cart</td><td>Search field focused</td></tr>
        <tr><td><kbd>0</kbd>–<kbd>9</kbd>, <kbd>.</kbd></td><td>Enter amount digits</td><td>Tender field or no focus</td></tr>
        <tr><td><kbd>Backspace</kbd></td><td>Delete last numpad digit</td><td>Tender field focused</td></tr>
        <tr><td><kbd>Delete</kbd> / <kbd>Esc</kbd></td><td>Clear entire tender amount</td><td>Tender field focused</td></tr>
        <tr><td><kbd>Escape</kbd></td><td>Clear search / close modal</td><td>Search focused / modal open</td></tr>
      </tbody>
    </table>
  </div>

  <p style="color:var(--muted);font-size:13px;margin-bottom:14px;font-weight:700">Accounting Module</p>
  <div class="card">
    <table class="key-table">
      <thead><tr><th style="width:180px">Shortcut</th><th>Action</th></tr></thead>
      <tbody>
        <tr><td><kbd>Escape</kbd></td><td>Close any open modal</td></tr>
        <tr><td><kbd>Enter</kbd></td><td>Confirm modal action</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- ─── OFFLINE MODE ─────────────────────────────────────────── -->
<span class="section-anchor" id="offline"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(57,211,83,.1)">📡</div>
    <div><h2>Offline Mode & Sync</h2><p>Keep selling when the internet drops</p></div>
  </div>

  <div class="card-grid">
    <div class="feature-card">
      <div class="fc-icon">💾</div>
      <div class="fc-title">Automatic Offline Capture</div>
      <div class="fc-desc">If the internet drops mid-sale, the POS saves the transaction to local IndexedDB storage. Sale is not lost. A yellow badge shows pending count.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">🔄</div>
      <div class="fc-title">Auto Sync on Reconnect</div>
      <div class="fc-desc">The moment internet returns, all queued sales upload to the server automatically. No manual action needed. Background sync every 30 seconds.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">🏪</div>
      <div class="fc-title">XAMPP Local + Online Server</div>
      <div class="fc-desc">Run XAMPP at the shop as the primary terminal. It connects to the online database. If online goes down, XAMPP keeps working and syncs when back online.</div>
    </div>
    <div class="feature-card">
      <div class="fc-icon">⚡</div>
      <div class="fc-title">Service Worker Cache</div>
      <div class="fc-desc">Core POS assets (CSS, JS, fonts) are cached by the service worker so the POS loads instantly even with slow internet.</div>
    </div>
  </div>

  <div class="info-box ib-yellow">
    <span class="ib-icon">⚠️</span>
    <div><strong>Two-branch sync setup:</strong> Both Lusaka and Livingstone branches should have their <code style="font-family:var(--mono);font-size:12px">db_connect.php</code> pointing to the <strong>same online database</strong>. Each branch runs locally on XAMPP but writes to the shared cloud DB. If cloud is unavailable, sales queue locally and sync when cloud reconnects.</div>
  </div>
</div>

<!-- ─── GLOSSARY ────────────────────────────────────────────── -->
<span class="section-anchor" id="glossary"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(56,189,248,.1)">📖</div>
    <div><h2>Glossary</h2><p>Common terms used throughout the system</p></div>
  </div>

  <div class="card">
    <table class="key-table">
      <thead><tr><th>Term</th><th>Meaning</th></tr></thead>
      <tbody>
        <tr><td><strong>POS</strong></td><td>Point of Sale — the till/checkout terminal where sales are processed</td></tr>
        <tr><td><strong>GRV</strong></td><td>Goods Received Voucher — document confirming stock received from a supplier</td></tr>
        <tr><td><strong>SKU</strong></td><td>Stock Keeping Unit — unique code identifying each product</td></tr>
        <tr><td><strong>Reorder Point</strong></td><td>Minimum stock level before a low-stock alert is triggered</td></tr>
        <tr><td><strong>Layby</strong></td><td>A sale put on hold / saved as a draft for a customer who pays in instalments</td></tr>
        <tr><td><strong>COA</strong></td><td>Chart of Accounts — the master list of all accounting accounts</td></tr>
        <tr><td><strong>AR</strong></td><td>Accounts Receivable — money customers owe to you</td></tr>
        <tr><td><strong>AP</strong></td><td>Accounts Payable — money you owe to suppliers</td></tr>
        <tr><td><strong>Journal Entry</strong></td><td>A double-entry bookkeeping record — every debit has an equal credit</td></tr>
        <tr><td><strong>P&L</strong></td><td>Profit & Loss statement — summarises revenue and costs over a period</td></tr>
        <tr><td><strong>VAT</strong></td><td>Value Added Tax — collected from customers, paid to ZRA</td></tr>
        <tr><td><strong>Session</strong></td><td>A cashier's shift — opened at start of day with opening cash, closed at end</td></tr>
        <tr><td><strong>Expected Cash</strong></td><td>Starting cash + cash sales − petty cash expenses = what should be in the drawer</td></tr>
        <tr><td><strong>Glassmorphism</strong></td><td>iOS-style UI with frosted glass cards, blur effects, and liquid animations</td></tr>
        <tr><td><strong>Service Worker</strong></td><td>Browser background script that enables offline mode and asset caching</td></tr>
        <tr><td><strong>IndexedDB</strong></td><td>Browser-based database used to store offline sales queue</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- ─── FAQ ───────────────────────────────────────────────────── -->
<span class="section-anchor" id="faq"></span>
<div class="section">
  <hr class="divider">
  <div class="section-header" style="margin-top:48px">
    <div class="section-icon" style="background:rgba(240,136,62,.1)">❓</div>
    <div><h2>Frequently Asked Questions</h2><p>Quick answers to common questions</p></div>
  </div>

  <?php
  $faqs = [
    ["How do customers access the online store?",
     "Share the direct URL: <code>http://yourdomain.com/quickpos/store/</code> or <code>http://localhost/quickpos/store/</code> on XAMPP. No login required — it's a public storefront. You can put this link on WhatsApp, Facebook, or a QR code."],

    ["How do I add my pharmacy logo?",
     "Go to <a href='quickpos/admin/system.php?tab=business'>System → Business Settings</a>. Upload your logo there — it will appear on invoices, receipts, and the online store header automatically."],

    ["The keyboard isn't working at POS?",
     "Make sure no other input field is focused (click somewhere neutral on the page first). Then digits type into the numpad. F1 focuses search, F8 focuses the tender field. Both accept keyboard input directly."],

    ["How do I set bank / mobile money details that show at checkout?",
     "Go to <a href='quickpos/admin/accounting.php?tab=payment_methods'>Accounting → Payment Methods</a>. Click Edit on Mobile Money or Bank Transfer and fill in the instructions field. Save — they will appear automatically on the POS and online store."],

    ["How do I add a new payment method?",
     "Go to <a href='quickpos/admin/accounting.php?tab=payment_methods'>Accounting → Payment Methods</a> → click + Add Method. Set the name, icon (emoji), and instructions. It will appear on both POS and the online store checkout."],

    ["Can two branches share the same database?",
     "Yes. Point both XAMPP installations to the same online database credentials in <code>includes/db_connect.php</code>. Both branches read and write to the same cloud database. Stock transfers between them are recorded as separate financial movements."],

    ["Sales are showing as 'pending sync' — what does that mean?",
     "The POS was offline when those sales were made. They're saved locally. Once internet reconnects, they upload automatically within 30 seconds. You can also force a sync by refreshing the POS page."],

    ["Why does the admin dashboard show a white background when I switch themes?",
     "Make sure you're using the updated files from Phase 2. The theme engine injects CSS variables into all admin pages. If using the old files, the Tailwind CSS hard-coded white backgrounds override the theme. The new files fix this."],

    ["How do I process a purchase return?",
     "Go to <a href='quickpos/admin/purchases.php?tab=returns'>Purchases → Purchase Returns</a>. Select the original purchase, enter the return date, reason, and amount. The system logs it against the original PO."],

    ["How do I close a cashier session?",
     "From the <a href='quickpos/cashier/'>Cashier Portal</a>, click <strong>🔒 Close Session</strong>. Count your physical cash and enter the amount. The system shows expected vs actual and records any overage or shortage."],

    ["How do I change the online store primary colour?",
     "Go to <a href='quickpos/admin/system.php?tab=ecommerce'>System → E-Commerce</a>. Change the primary colour hex code. Save — the store updates immediately."],

    ["Where is the activity log?",
     "Go to <a href='quickpos/admin/system.php?tab=activity'>System → Activity Log</a>. Every significant action (sales, purchases, stock transfers, logins, permission changes) is logged with timestamp, user, and description."],
  ];
  ?>
  <?php foreach ($faqs as $i => $faq): ?>
  <div class="card" style="margin-bottom:10px;cursor:pointer" onclick="this.querySelector('.faq-ans').style.display=this.querySelector('.faq-ans').style.display==='block'?'none':'block'">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
      <p style="font-size:14px;font-weight:600"><?= $faq[0] ?></p>
      <span style="font-size:18px;color:var(--muted);flex-shrink:0">⌄</span>
    </div>
    <div class="faq-ans" style="display:none;margin-top:10px;font-size:13px;color:var(--muted);line-height:1.7;padding-top:10px;border-top:1px solid var(--border)">
      <?= $faq[1] ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<footer>
  <span>QuickPOS ERP · User Guide v2.0 · &copy; <?= date('Y') ?></span>
  <div style="display:flex;gap:16px">
    <a href="quickpos/admin/" style="color:var(--muted);text-decoration:none;font-size:12px">Admin Dashboard</a>
    <a href="quickpos/pos.php" style="color:var(--muted);text-decoration:none;font-size:12px">POS Terminal</a>
    <a href="quickpos/cashier/" style="color:var(--muted);text-decoration:none;font-size:12px">Cashier Portal</a>
    <a href="quickpos/store/" style="color:var(--muted);text-decoration:none;font-size:12px">Online Store</a>
  </div>
</footer>

</main>

<script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script><script>
// ── Reading progress bar ───────────────────────────────────
window.addEventListener('scroll', () => {
  const doc   = document.documentElement;
  const total = doc.scrollHeight - doc.clientHeight;
  const pct   = total > 0 ? (doc.scrollTop / total) * 100 : 0;
  document.getElementById('progressBar').style.width = pct + '%';
});

// ── Sidebar active link on scroll ─────────────────────────
const sections  = document.querySelectorAll('.section-anchor');
const navLinks  = document.querySelectorAll('.nav-link');
const observer  = new IntersectionObserver(entries => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      const id = entry.target.id;
      navLinks.forEach(l => {
        l.classList.toggle('active', l.getAttribute('href') === '#' + id);
      });
    }
  });
}, { rootMargin: '-20% 0px -70% 0px' });

sections.forEach(s => observer.observe(s));

// ── Smooth scroll for all # links ───────�