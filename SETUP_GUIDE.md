# QuickPOS ERP — Phase 2 Setup Guide

## What's New in This Release

### 1. Database Config (Auto-Detect)
`includes/db_connect.php` now automatically detects localhost vs production:
- **XAMPP/localhost** → `localhost`, `root`, `""` (empty password), database: `quickpos`
- **Production** → InfinityFree credentials (unchanged)

No changes needed — just extract and run.

---

## ⚡ Quick Setup Steps

### Step 1: Import SQL Migrations (REQUIRED)
Run both SQL files in this order via phpMyAdmin or MySQL CLI:

```
1. accounting_migration.sql   ← Accounting module (COA, Journals, AR, AP)
2. phase2_migration.sql       ← Phase 2 additions (reorder points, online orders, etc.)
```

### Step 2: Extract Files
Extract the zip into your web root:
- **XAMPP**: `C:/xampp/htdocs/quickpos/` or `/opt/lampp/htdocs/quickpos/`
- **Online**: Upload to your `htdocs/` folder via FTP

### Step 3: Access the System
- **Admin**: `http://localhost/quickpos/admin/`
- **POS**: `http://localhost/quickpos/pos.php`
- **Cashier**: `http://localhost/quickpos/cashier/`
- **Online Store**: `http://localhost/quickpos/store/`

---

## What Was Implemented

### Phase 1 ✅ (Previous Release)
- Auto localhost/production DB detection
- 3-Theme Engine: Dark 🌙 / Light ☀️ / Glass ✨
- Admin nav with inline theme switcher
- Accounting Module (Chart of Accounts, Double-Entry Journals, AR, AP, Balance Sheet, P&L, VAT)
- Payment Methods configuration
- `accounting_migration.sql`

### Phase 2 ✅ (This Release)

#### Stock Management
- **Per-product reorder points** — set individual low-stock thresholds per item
- **AP/AR transfer recognition** — stock transfers now create journal entries
- Low stock tab shows per-item thresholds with inline editing

#### POS Fixes
- **Keyboard fully working** — physical keyboard types into tender field
- F1=Search, F8=Focus tender, F9=Complete sale, F10=Cancel
- **Payment methods from DB** — POS loads your configured payment methods
- Payment instructions shown when non-cash method selected
- Cart reset now uses first DB payment method

#### Online Store
- **Delivery address capture** at checkout
- **Additional notes** field
- **Payment method selection** with bank/mobile money instructions shown
- **Order confirmation** with payment details
- **Receipt download** as text file
- Orders saved to `online_orders` table
- Admin **Online Orders** page for order management & dispatch tracking

#### Cashier Portal
- Completely rebuilt — clean minimal UI
- Theme-aware (respects Dark/Light/Glass)
- Session auto-management fixed (no lingering "expected cash pending")
- Customer CRU directly from cashier portal
- Product lookup with stock levels
- Today's transactions table
- Session expenses list
- Clean flash messages (no debug output)

#### Activity Log
- `log_activity()` helper added to `functions.php`
- Logged automatically on: sales, purchases, stock transfers, order status changes, permission updates

#### User Permissions
- Each user now has a **Permissions** button in User Management
- Checkbox UI for granular permission assignment
- Select All / Clear All
- Permissions stored in `user_permissions` table

#### Offline Sync (Phase 6)
- **Service Worker** (`sw.js`) registered automatically
- **IndexedDB** queue for offline sales — survives page refresh
- Background sync when reconnected
- Falls back to localStorage if IndexedDB unavailable
- Sync badge shows pending count

#### Sales by Payment Mode
- Breakdown widget on Sales admin page
- Shows % share, transaction count, and revenue per payment method
- Progress bar visualization

#### Admin Dashboard
- Theme engine applied system-wide
- All admin pages respect Dark/Light/Glass theme
- Online Orders module added to dashboard grid

#### Purchases
- **Supplier Invoice Number** field added
- **Due Date** field for AP bill auto-creation
- Creating a purchase now auto-creates an AP bill in accounting module

---

## Theme System

Three themes selectable from admin nav (🌙 ☀️ ✨ buttons):

| Theme | Description |
|-------|-------------|
| **Dark** | Deep navy dark mode — default |
| **Light** | Clean white professional |
| **Glass** | iOS 18 glassmorphism — frosted cards, liquid ripple animations, round buttons |

Theme syncs to DB → all users on same server see same theme.
Falls back to localStorage when offline.

---

## Payment Methods Setup

Go to **Admin → Accounting → Payment Methods** to:
- Add Mobile Money with bank account details
- Add Bank Transfer with account numbers
- These instructions appear at POS and Online Store checkout

---

## Low Stock Alerts

Go to **Admin → Stock → Low Stock** to:
- Set per-product reorder points (default: 5 units)
- Set reorder quantities
- Changes save immediately without page reload

---

## Credentials (Default)
- **Admin**: admin0@quickpos.com / (your password)
- **Cashier**: cashier@quickpos.com / (your password)

---

## File Structure (New Files)
```
quickpos/
├── accounting_migration.sql     ← Run first
├── phase2_migration.sql         ← Run second
├── sw.js                        ← Service worker for offline sync
├── assets/
│   ├── css/themes.css           ← 3-theme engine CSS
│   └── js/
│       ├── theme.js             ← Theme engine JS
│       └── offline-sync.js      ← IndexedDB offline queue
├── admin/
│   ├── accounting.php           ← Full accounting module
│   ├── online_orders.php        ← Store order management
│   ├── admin_nav.php            ← Updated nav with theme switcher
│   └── ajax/get_theme.php       ← Theme sync API
└── store/
    └── submit_order.php         ← Order submission endpoint
```
