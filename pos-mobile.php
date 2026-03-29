<?php
/**
 * QuickPOS Mobile Point of Sale (POS) Interface (pos-mobile.php)
 * Optimized for mobile devices and tablets with touch-first interface.
 */

// =========================================================================
// 1. CORE INCLUDES
// =========================================================================
require_once 'includes/db_connect.php'; 
require_once 'includes/functions.php'; 
require_once 'includes/class.User.php'; 
require_once 'includes/class.Product.php'; 
require_once 'includes/class.Sale.php';

// =========================================================================
// 2. SECURITY CHECK 
// =========================================================================
check_login();
check_role(['admin', 'cashier']);

// =========================================================================
// 3. INITIALIZE MODELS AND DATABASE
// =========================================================================
global $pdo;
$productModel = new Product($pdo);
$saleModel = new Sale($pdo);
$userModel = new User($pdo);

$saleModel->initializeDatabase();

// =========================================================================
// 4. FETCH DATA
// =========================================================================
$products = $productModel->getAllActiveProducts();
$categories = $productModel->getAllCategories();

$taxRate = (float)($saleModel->getSetting('tax_rate') ?? 0.00); 
$currencySymbol = htmlspecialchars($saleModel->getSetting('currency_symbol') ?? '$');
$storeName = htmlspecialchars($saleModel->getSetting('store_name') ?? 'QuickPOS Store');

$currentUserId = $_SESSION['user_id'] ?? null;
$currentUser = $currentUserId ? $userModel->getUserById($currentUserId) : null;
$currentUserName = isset($currentUser['firstname']) ? htmlspecialchars($currentUser['firstname'] . ' ' . $currentUser['lastname']) : 'Cashier';

// Prepare data for JavaScript
$productsJson = json_encode($products);
$categoriesJson = json_encode($categories);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= $storeName ?> - Mobile POS</title>
    
    <!-- PWA Meta Tags -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#4F46E5">
    
    <!-- Load Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- iOS-inspired Inter font -->
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    
    <style>
        :root {
            --primary-color: #4F46E5;
            --primary-light: #818CF8;
            --success-color: #10B981;
            --danger-color: #EF4444;
            --warning-color: #F59E0B;
            --bg-color: #F9FAFB;
            --card-bg: #FFFFFF;
            --text-primary: #111827;
            --text-secondary: #6B7280;
            --border-color: #E5E7EB;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --ios-radius: 12px;
            --ios-blur: 20px;
        }
        
        * {
            -webkit-tap-highlight-color: transparent;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-color);
            color: var(--text-primary);
            overscroll-behavior: none;
            overflow-x: hidden;
        }
        
        /* iOS-style elements */
        .ios-card {
            background: var(--card-bg);
            border-radius: var(--ios-radius);
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-color);
            backdrop-filter: blur(var(--ios-blur));
            -webkit-backdrop-filter: blur(var(--ios-blur));
        }
        
        .ios-input {
            background: rgba(255, 255, 255, 0.8);
            border-radius: 10px;
            border: 1px solid var(--border-color);
            padding: 12px 16px;
            font-size: 16px;
            transition: all 0.2s;
        }
        
        .ios-input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
            outline: none;
        }
        
        .ios-button {
            border-radius: 12px;
            padding: 14px 20px;
            font-weight: 600;
            font-size: 16px;
            border: none;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
        }
        
        .ios-button:active {
            transform: scale(0.98);
        }
        
        .ios-button-primary {
            background: var(--primary-color);
            color: white;
        }
        
        .ios-button-success {
            background: var(--success-color);
            color: white;
        }
        
        .ios-button-danger {
            background: var(--danger-color);
            color: white;
        }
        
        .ios-button-secondary {
            background: #F3F4F6;
            color: var(--text-primary);
        }
        
        /* Bottom sheet for cart */
        .bottom-sheet {
            position: fixed;
            bottom: -100%;
            left: 0;
            right: 0;
            background: var(--card-bg);
            border-radius: 20px 20px 0 0;
            box-shadow: 0 -10px 30px rgba(0, 0, 0, 0.1);
            transition: bottom 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 100;
            max-height: 85vh;
        }
        
        .bottom-sheet.open {
            bottom: 0;
        }
        
        .bottom-sheet-handle {
            width: 40px;
            height: 4px;
            background: #D1D5DB;
            border-radius: 2px;
            margin: 12px auto;
        }
        
        /* Modal backdrop */
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            z-index: 999;
            display: none;
        }
        
        .modal-backdrop.active {
            display: block;
        }
        
        /* Status bar area for iOS */
        .status-bar {
            height: 44px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 16px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        }
        
        .time {
            font-weight: 600;
            font-size: 15px;
        }
        
        /* Swipe actions */
        .swipe-action {
            transition: transform 0.2s;
        }
        
        .swipe-action:active {
            transform: scale(0.95);
        }
        
        /* Custom scrollbar for mobile */
        .mobile-scroll {
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        
        .mobile-scroll::-webkit-scrollbar {
            display: none;
        }
        
        /* Keyboard handling */
        @media (max-height: 600px) {
            .compact-mode {
                padding-top: 8px !important;
            }
            
            .compact-mode h2 {
                margin-bottom: 8px !important;
            }
        }
    </style>
</head>
<body class="pb-safe" style="padding-bottom: env(safe-area-inset-bottom);">

<!-- iOS Status Bar -->
<div class="status-bar">
    <div class="time" id="currentTime">9:41</div>
</div>

<main class="pt-12 pb-20 px-4 max-w-md mx-auto">
    
    <!-- Header -->
    <header class="py-4 mb-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900"><?= $storeName ?></h1>
                <p class="text-sm text-gray-600">Cashier: <?= $currentUserName ?></p>
            </div>
            <div class="flex items-center gap-2">
                <a href="cashier/index.php" class="ios-button ios-button-secondary px-3 py-2 text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
                <button id="cartToggle" class="ios-button ios-button-primary px-3 py-2 text-sm relative">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span id="cartCount" class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full h-5 w-5 flex items-center justify-center">0</span>
                </button>
            </div>
        </div>
    </header>

    <!-- Quick Stats -->
    <div class="ios-card p-4 mb-6">
        <div class="grid grid-cols-3 gap-4 text-center">
            <div>
                <p class="text-sm text-gray-600">Subtotal</p>
                <p id="mobileSubtotal" class="text-lg font-bold"><?= $currencySymbol ?>0.00</p>
            </div>
            <div>
                <p class="text-sm text-gray-600">Tax</p>
                <p id="mobileTax" class="text-lg font-bold"><?= $currencySymbol ?>0.00</p>
            </div>
            <div>
                <p class="text-sm text-gray-600">Total</p>
                <p id="mobileTotal" class="text-2xl font-bold text-primary"><?= $currencySymbol ?>0.00</p>
            </div>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="mb-6">
        <div class="relative mb-4">
            <input type="text" 
                   id="mobileSearch" 
                   placeholder="Search products or scan barcode..." 
                   class="ios-input w-full pl-12"
                   autocomplete="off">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 absolute left-4 top-1/2 transform -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
        </div>
        
        <div class="flex gap-2 overflow-x-auto mobile-scroll pb-2">
            <button class="category-chip ios-button-secondary px-4 py-2 whitespace-nowrap rounded-full text-sm" data-category="">All</button>
            <?php foreach ($categories as $category): ?>
                <button class="category-chip ios-button-secondary px-4 py-2 whitespace-nowrap rounded-full text-sm" 
                        data-category="<?php echo htmlspecialchars($category['category_name']); ?>">
                    <?php echo htmlspecialchars($category['category_name']); ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Product Grid -->
    <div class="mb-20">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-semibold">Products</h2>
            <span id="productCount" class="text-sm text-gray-600"><?= count($products) ?> items</span>
        </div>
        
        <div id="productGridMobile" class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            <!-- Products will be loaded here -->
        </div>
        
        <div id="noProductsMessage" class="hidden text-center py-12">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto text-gray-400 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <p class="text-gray-600">No products found</p>
            <p class="text-sm text-gray-500 mt-1">Try a different search or category</p>
        </div>
    </div>

</main>

<!-- Bottom Cart Sheet -->
<div id="cartSheet" class="bottom-sheet">
    <div class="bottom-sheet-handle"></div>
    
    <div class="px-6 pt-2 pb-6">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-bold">Current Cart</h2>
            <button id="closeCart" class="text-gray-500 p-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        
        <div id="cartItemsMobile" class="mobile-scroll max-h-[50vh] overflow-y-auto mb-4">
            <!-- Cart items will appear here -->
            <div id="emptyCartMobile" class="text-center py-8">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto text-gray-300 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <p class="text-gray-500">Your cart is empty</p>
                <p class="text-sm text-gray-400 mt-1">Add products to get started</p>
            </div>
        </div>
        
        <!-- Cart Summary -->
        <div class="ios-card p-4 mb-4">
            <div class="space-y-2">
                <div class="flex justify-between">
                    <span class="text-gray-600">Subtotal</span>
                    <span id="sheetSubtotal" class="font-medium"><?= $currencySymbol ?>0.00</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Tax (<?= number_format($taxRate * 100, 2) ?>%)</span>
                    <span id="sheetTax" class="font-medium"><?= $currencySymbol ?>0.00</span>
                </div>
                <div class="flex justify-between text-lg font-bold pt-2 border-t border-gray-200">
                    <span>TOTAL</span>
                    <span id="sheetTotal" class="text-primary"><?= $currencySymbol ?>0.00</span>
                </div>
            </div>
        </div>
        
        <!-- Amount Tendered Input -->
        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-2">Amount Tendered</label>
            <div class="relative">
                <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500"><?= $currencySymbol ?></span>
                <input type="number" 
                       step="0.01" 
                       id="mobileAmountTendered" 
                       value="0.00"
                       class="ios-input w-full pl-10 text-lg text-center"
                       placeholder="0.00">
            </div>
        </div>
        
        <!-- Change Due -->
        <div class="ios-card p-4 mb-4 bg-green-50 border-green-200">
            <div class="flex justify-between items-center">
                <span class="text-gray-700 font-medium">Change Due</span>
                <span id="mobileChangeDue" class="text-2xl font-bold text-green-600"><?= $currencySymbol ?>0.00</span>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="grid grid-cols-2 gap-3">
            <button id="mobileCancelSale" class="ios-button ios-button-danger">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
                Clear
            </button>
            <button id="mobileCompleteSale" class="ios-button ios-button-success" disabled>
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                Complete
            </button>
        </div>
    </div>
</div>

<!-- Modal Backdrop -->
<div id="modalBackdrop" class="modal-backdrop"></div>

<!-- Modal for Receipt Options -->
<div id="receiptModal" class="bottom-sheet" style="z-index: 1001;">
    <div class="bottom-sheet-handle"></div>
    <div class="p-6">
        <h3 class="text-xl font-bold mb-4">Sale Complete!</h3>
        <p id="receiptMessage" class="text-gray-600 mb-6">Sale recorded successfully.</p>
        
        <div class="space-y-3">
            <button id="printReceipt" class="ios-button ios-button-primary w-full">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print Receipt
            </button>
            <button id="newSale" class="ios-button ios-button-secondary w-full">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
                New Sale
            </button>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="fixed inset-0 bg-black bg-opacity-50 backdrop-filter backdrop-blur-sm flex items-center justify-center z-50 hidden">
    <div class="bg-white p-8 rounded-2xl shadow-2xl text-center">
        <div class="w-16 h-16 border-4 border-primary border-t-transparent rounded-full animate-spin mx-auto mb-4"></div>
        <p class="text-lg font-semibold">Processing Sale...</p>
        <p class="text-gray-600 text-sm mt-2">Please wait</p>
    </div>
</div>

<!-- Bottom Navigation -->
<nav class="fixed bottom-0 left-0 right-0 bg-white border-t border-gray-200 py-3 px-6 flex justify-around safe-bottom" style="padding-bottom: calc(12px + env(safe-area-inset-bottom));">
    <button id="quickDiscount" class="flex flex-col items-center text-gray-600 p-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span class="text-xs mt-1">Discount</span>
    </button>
    
    <button id="quickTender" class="flex flex-col items-center text-gray-600 p-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
        </svg>
        <span class="text-xs mt-1">Tender</span>
    </button>
    
    <button id="viewReports" class="flex flex-col items-center text-gray-600 p-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
        </svg>
        <span class="text-xs mt-1">Reports</span>
    </button>
    
    <a href="logout.php" class="flex flex-col items-center text-gray-600 p-2">
        <svg xmlns="http://www.w3.org2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
        </svg>
        <span class="text-xs mt-1">Logout</span>
    </a>
</nav>

<script>
// --- Data and State ---
const productsData = <?php echo $productsJson; ?>;
const taxRate = <?= $taxRate ?>; 
const currencySymbol = '<?= $currencySymbol ?>'; 
const cashierName = '<?= $currentUserName ?>';
const storeName = '<?= $storeName ?>';

let cart = [];
let subtotal = 0;
let tax = 0;
let total = 0;
let changeDue = 0;

// --- DOM Elements ---
const productGridMobile = document.getElementById('productGridMobile');
const cartItemsMobile = document.getElementById('cartItemsMobile');
const emptyCartMobile = document.getElementById('emptyCartMobile');
const cartCount = document.getElementById('cartCount');
const cartSheet = document.getElementById('cartSheet');
const closeCart = document.getElementById('closeCart');
const cartToggle = document.getElementById('cartToggle');
const mobileSearch = document.getElementById('mobileSearch');
const categoryChips = document.querySelectorAll('.category-chip');
const mobileSubtotal = document.getElementById('mobileSubtotal');
const mobileTax = document.getElementById('mobileTax');
const mobileTotal = document.getElementById('mobileTotal');
const sheetSubtotal = document.getElementById('sheetSubtotal');
const sheetTax = document.getElementById('sheetTax');
const sheetTotal = document.getElementById('sheetTotal');
const mobileAmountTendered = document.getElementById('mobileAmountTendered');
const mobileChangeDue = document.getElementById('mobileChangeDue');
const mobileCompleteSale = document.getElementById('mobileCompleteSale');
const mobileCancelSale = document.getElementById('mobileCancelSale');
const loadingOverlay = document.getElementById('loadingOverlay');
const receiptModal = document.getElementById('receiptModal');
const printReceipt = document.getElementById('printReceipt');
const newSaleBtn = document.getElementById('newSale');
const productCount = document.getElementById('productCount');
const noProductsMessage = document.getElementById('noProductsMessage');
const quickDiscount = document.getElementById('quickDiscount');
const quickTender = document.getElementById('quickTender');

// --- HELPER FUNCTIONS ---

function getProductPrice(product) {
    const price = product.price || product.unit_price || product.selling_price || product.item_price || 0;
    return parseFloat(price) || 0;
}

function getProductName(product) {
    const name = product.product_name || product.name || product.title || product.item_name;
    return name ? String(name) : product.sku || 'Unknown Product';
}

function formatPrice(price) {
    return `${currencySymbol}${parseFloat(price).toFixed(2)}`;
}

function showCartSheet() {
    cartSheet.classList.add('open');
    document.getElementById('modalBackdrop').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function hideCartSheet() {
    cartSheet.classList.remove('open');
    document.getElementById('modalBackdrop').classList.remove('active');
    document.body.style.overflow = '';
}

function showReceiptModal(message) {
    document.getElementById('receiptMessage').textContent = message;
    receiptModal.classList.add('open');
    document.getElementById('modalBackdrop').classList.add('active');
}

function hideReceiptModal() {
    receiptModal.classList.remove('open');
    document.getElementById('modalBackdrop').classList.remove('active');
}

function showLoading() {
    loadingOverlay.classList.remove('hidden');
}

function hideLoading() {
    loadingOverlay.classList.add('hidden');
}

// --- CORE FUNCTIONS ---

function getFilteredProducts() {
    const searchInput = mobileSearch.value.toLowerCase();
    const activeCategory = document.querySelector('.category-chip.active')?.dataset.category || '';
    
    return productsData.filter(product => {
        const name = getProductName(product).toLowerCase();
        const sku = (product.sku || '').toLowerCase();
        const category = product.category_name || '';
        
        const nameMatch = name.includes(searchInput) || sku.includes(searchInput);
        const categoryMatch = !activeCategory || category === activeCategory;
        
        return nameMatch && categoryMatch;
    });
}

function renderProductCards() {
    const filteredProducts = getFilteredProducts();
    productGridMobile.innerHTML = '';
    
    productCount.textContent = `${filteredProducts.length} items`;
    
    if (filteredProducts.length === 0) {
        noProductsMessage.classList.remove('hidden');
        return;
    }
    
    noProductsMessage.classList.add('hidden');
    
    filteredProducts.forEach(product => {
        const price = getProductPrice(product);
        const name = getProductName(product);
        const sku = product.sku || 'N/A';
        
        const productCard = document.createElement('div');
        productCard.className = 'ios-card p-3 swipe-action';
        productCard.onclick = () => addProductToCartMobile(product.sku);
        productCard.innerHTML = `
            <div class="aspect-square bg-gray-100 rounded-lg mb-2 flex items-center justify-center overflow-hidden">
                ${product.image_url ? 
                    `<img src="${product.image_url}" alt="${name}" class="w-full h-full object-cover">` :
                    `<svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>`
                }
            </div>
            <p class="text-xs text-gray-500 font-medium truncate">SKU: ${sku}</p>
            <p class="text-sm font-semibold truncate mb-1">${name}</p>
            <p class="text-lg font-bold text-primary">${formatPrice(price)}</p>
            <div class="absolute bottom-2 right-2 bg-primary text-white rounded-full p-1">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                </svg>
            </div>
        `;
        productGridMobile.appendChild(productCard);
    });
}

function addProductToCartMobile(sku) {
    const product = productsData.find(p => p.sku === sku);
    if (!product) return;
    
    let cartItem = cart.find(item => item.sku === sku);
    const price = getProductPrice(product);
    const name = getProductName(product);
    
    if (cartItem) {
        cartItem.quantity += 1;
    } else {
        cart.push({
            sku: product.sku,
            name: name,
            price: price,
            quantity: 1
        });
    }
    
    updateCartDisplay();
    mobileSearch.value = '';
    renderProductCards();
    
    // Show cart sheet if it's the first item
    if (cart.length === 1) {
        showCartSheet();
    }
    
    // Haptic feedback (if available)
    if (navigator.vibrate) {
        navigator.vibrate(50);
    }
}

function removeCartItem(sku) {
    cart = cart.filter(item => item.sku !== sku);
    updateCartDisplay();
    
    if (cart.length === 0) {
        hideCartSheet();
    }
}

function updateCartQuantity(sku, newQuantity) {
    const cartItem = cart.find(item => item.sku === sku);
    if (!cartItem) return;
    
    const quantity = parseInt(newQuantity);
    if (quantity > 0) {
        cartItem.quantity = quantity;
    } else {
        removeCartItem(sku);
        return;
    }
    
    updateCartDisplay();
}

function updateCartDisplay() {
    // Update cart count badge
    const totalItems = cart.reduce((sum, item) => sum + item.quantity, 0);
    cartCount.textContent = totalItems;
    
    // Update cart items list
    cartItemsMobile.innerHTML = '';
    
    if (cart.length === 0) {
        cartItemsMobile.appendChild(emptyCartMobile);
        emptyCartMobile.classList.remove('hidden');
        mobileCompleteSale.disabled = true;
    } else {
        emptyCartMobile.classList.add('hidden');
        mobileCompleteSale.disabled = false;
        
        cart.forEach(item => {
            const itemTotal = item.price * item.quantity;
            const cartItem = document.createElement('div');
            cartItem.className = 'flex items-center justify-between p-3 border-b border-gray-100 last:border-0';
            cartItem.innerHTML = `
                <div class="flex-1">
                    <p class="font-medium truncate">${item.name}</p>
                    <p class="text-sm text-gray-600">${formatPrice(item.price)} each</p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="flex items-center bg-gray-100 rounded-lg">
                        <button class="quantity-minus px-3 py-1 text-gray-600" data-sku="${item.sku}">−</button>
                        <input type="text" value="${item.quantity}" 
                               class="w-12 text-center bg-transparent py-1 quantity-display" 
                               readonly>
                        <button class="quantity-plus px-3 py-1 text-gray-600" data-sku="${item.sku}">+</button>
                    </div>
                    <p class="font-bold min-w-[60px] text-right">${formatPrice(itemTotal)}</p>
                    <button class="remove-item text-red-500 p-1" data-sku="${item.sku}">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                </div>
            `;
            cartItemsMobile.appendChild(cartItem);
        });
        
        // Attach event listeners to new buttons
        document.querySelectorAll('.quantity-minus').forEach(btn => {
            btn.onclick = (e) => {
                const sku = e.target.dataset.sku;
                const cartItem = cart.find(item => item.sku === sku);
                if (cartItem && cartItem.quantity > 1) {
                    cartItem.quantity -= 1;
                    updateCartDisplay();
                }
            };
        });
        
        document.querySelectorAll('.quantity-plus').forEach(btn => {
            btn.onclick = (e) => {
                const sku = e.target.dataset.sku;
                const cartItem = cart.find(item => item.sku === sku);
                if (cartItem) {
                    cartItem.quantity += 1;
                    updateCartDisplay();
                }
            };
        });
        
        document.querySelectorAll('.remove-item').forEach(btn => {
            btn.onclick = (e) => removeCartItem(e.target.closest('button').dataset.sku);
        });
    }
    
    calculateTotals();
}

function calculateTotals() {
    subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    tax = subtotal * taxRate;
    total = subtotal + tax;
    
    const amountTendered = parseFloat(mobileAmountTendered.value) || 0;
    changeDue = amountTendered - total;
    
    // Update displays
    mobileSubtotal.textContent = formatPrice(subtotal);
    mobileTax.textContent = formatPrice(tax);
    mobileTotal.textContent = formatPrice(total);
    
    sheetSubtotal.textContent = formatPrice(subtotal);
    sheetTax.textContent = formatPrice(tax);
    sheetTotal.textContent = formatPrice(total);
    
    // Update change due
    if (changeDue < 0) {
        mobileChangeDue.textContent = `${formatPrice(Math.abs(changeDue))} (SHORT)`;
        mobileChangeDue.classList.remove('text-green-600');
        mobileChangeDue.classList.add('text-red-600');
        mobileCompleteSale.disabled = true;
    } else {
        mobileChangeDue.textContent = formatPrice(changeDue);
        mobileChangeDue.classList.remove('text-red-600');
        mobileChangeDue.classList.add('text-green-600');
        mobileCompleteSale.disabled = cart.length === 0 || amountTendered < total;
    }
}

async function completeSaleMobile() {
    if (cart.length === 0 || parseFloat(mobileAmountTendered.value) < total) {
        alert('Cannot complete sale. Check cart and amount tendered.');
        return;
    }
    
    showLoading();
    
    const saleData = {
        action: 'save_sale',
        cart: cart,
        subtotal: subtotal.toFixed(2),
        tax: tax.toFixed(2),
        total: total.toFixed(2),
        amount_tendered: parseFloat(mobileAmountTendered.value).toFixed(2),
        change_due: changeDue.toFixed(2),
        tax_rate: taxRate,
        cashier_name: cashierName,
        store_name: storeName,
        timestamp: new Date().toISOString()
    };
    
    try {
        const response = await fetch('process_sale.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(saleData)
        });
        
        const result = await response.json();
        hideLoading();
        
        if (result.success) {
            const saleId = result.sale_id;
            const isOffline = String(saleId).startsWith('TEMP_');
            
            let message = `Sale ${isOffline ? '(Offline) ' : ''}#${saleId} recorded successfully!`;
            message += `\nTotal: ${formatPrice(total)}`;
            message += `\nChange: ${formatPrice(changeDue)}`;
            
            if (isOffline) {
                message += '\n\n⚠️ Offline mode - sync when online';
            }
            
            showReceiptModal(message);
            
            // Store the sale ID for receipt printing
            printReceipt.onclick = () => {
                window.open(`receipt.php?sale_id=${saleId}&offline=${isOffline ? '1' : '0'}`, '_blank');
            };
            
        } else {
            alert('Error: ' + result.message);
        }
    } catch (error) {
        hideLoading();
        alert('Network error. Trying offline mode...');
        
        // Offline fallback
        const tempSaleId = 'TEMP_' + Date.now();
        const offlineSales = JSON.parse(localStorage.getItem('offlineSales') || '[]');
        offlineSales.push({
            id: tempSaleId,
            data: saleData,
            timestamp: new Date().toISOString()
        });
        localStorage.setItem('offlineSales', JSON.stringify(offlineSales));
        
        const message = `Sale (Offline) #${tempSaleId} recorded!\nTotal: ${formatPrice(total)}\nChange: ${formatPrice(changeDue)}\n\n⚠️ Offline mode - sync when online`;
        showReceiptModal(message);
        
        printReceipt.onclick = () => {
            window.open(`receipt.php?sale_id=${tempSaleId}&offline=1`, '_blank');
        };
    }
}

function cancelSaleMobile() {
    if (cart.length === 0) {
        cart = [];
        updateCartDisplay();
        hideCartSheet();
        return;
    }
    
    if (confirm('Clear current sale and empty cart?')) {
        cart = [];
        mobileAmountTendered.value = '0.00';
        updateCartDisplay();
        hideCartSheet();
        mobileSearch.focus();
    }
}

function applyDiscountMobile() {
    const discountPercent = prompt('Enter discount percentage (0-100):');
    if (!discountPercent || isNaN(discountPercent)) return;
    
    const percent = parseFloat(discountPercent);
    if (percent < 0 || percent > 100) {
        alert('Discount must be between 0-100%');
        return;
    }
    
    const applyToAll = confirm(`Apply ${percent}% discount to all items? (OK = Yes, Cancel = Subtotal only)`);
    
    if (applyToAll) {
        cart.forEach(item => {
            const discountAmount = item.price * (percent / 100);
            item.price = item.price - discountAmount;
            item.discountApplied = true;
        });
    } else {
        cart.discountPercent = percent;
        cart.discountApplied = true;
    }
    
    updateCartDisplay();
    alert(`${percent}% discount applied`);
}

// --- EVENT LISTENERS ---

cartToggle.addEventListener('click', showCartSheet);
closeCart.addEventListener('click', hideCartSheet);

mobileSearch.addEventListener('input', renderProductCards);

categoryChips.forEach(chip => {
    chip.addEventListener('click', function() {
        categoryChips.forEach(c => c.classList.remove('active', 'ios-button-primary'));
        this.classList.add('active', 'ios-button-primary');
        this.classList.remove('ios-button-secondary');
        renderProductCards();
    });
});

mobileAmountTendered.addEventListener('input', calculateTotals);

mobileCompleteSale.addEventListener('click', completeSaleMobile);
mobileCancelSale.addEventListener('click', cancelSaleMobile);

printReceipt.addEventListener('click', () => {
    hideReceiptModal();
    hideCartSheet();
});

newSaleBtn.addEventListener('click', () => {
    hideReceiptModal();
    hideCartSheet();
    cart = [];
    mobileAmountTendered.value = '0.00';
    updateCartDisplay();
    mobileSearch.focus();
});

quickDiscount.addEventListener('click', applyDiscountMobile);

quickTender.addEventListener('click', () => {
    showCartSheet();
    setTimeout(() => {
        mobileAmountTendered.focus();
        mobileAmountTendered.select();
    }, 300);
});

// Close modals when clicking backdrop
document.getElementById('modalBackdrop').addEventListener('click', function() {
    hideCartSheet();
    hideReceiptModal();
});

// Prevent modal close when clicking inside
cartSheet.addEventListener('click', e => e.stopPropagation());
receiptModal.addEventListener('click', e => e.stopPropagation());

// Update current time
function updateTime() {
    const now = new Date();
    document.getElementById('currentTime').textContent = 
        now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
}
setInterval(updateTime, 60000);
updateTime();

// Handle barcode scanning
let barcodeBuffer = '';
let lastKeyTime = 0;

mobileSearch.addEventListener('keydown', function(e) {
    const currentTime = new Date().getTime();
    
    if (currentTime - lastKeyTime > 100) {
        barcodeBuffer = '';
    }
    
    if (e.key.length === 1 && /[a-zA-Z0-9]/.test(e.key)) {
        barcodeBuffer += e.key;
    }
    
    lastKeyTime = currentTime;
    
    // Check for Enter key (barcode scanner usually sends Enter after barcode)
    if (e.key === 'Enter' && barcodeBuffer.length > 3) {
        e.preventDefault();
        
        // Try to find product by SKU
        const product = productsData.find(p => 
            p.sku && p.sku.toLowerCase() === barcodeBuffer.toLowerCase()
        );
        
        if (product) {
            addProductToCartMobile(product.sku);
            barcodeBuffer = '';
            this.value = '';
        }
    }
});

// Swipe to delete cart items
let touchStartX = 0;
let touchStartY = 0;

cartItemsMobile.addEventListener('touchstart', function(e) {
    touchStartX = e.touches[0].clientX;
    touchStartY = e.touches[0].clientY;
});

cartItemsMobile.addEventListener('touchend', function(e) {
    const touchEndX = e.changedTouches[0].clientX;
    const touchEndY = e.changedTouches[0].clientY;
    
    const diffX = touchStartX - touchEndX;
    const diffY = touchStartY - touchEndY;
    
    // Horizontal swipe with minimal vertical movement
    if (Math.abs(diffX) > 50 && Math.abs(diffY) < 30) {
        const cartItem = e.target.closest('.flex.items-center');
        if (cartItem && diffX > 0) { // Swipe left
            const removeBtn = cartItem.querySelector('.remove-item');
            if (removeBtn) {
                removeCartItem(removeBtn.dataset.sku);
            }
        }
    }
});

// Initialize
window.onload = function() {
    renderProductCards();
    updateCartDisplay();
    mobileSearch.focus();
    
    // Initialize category chips
    categoryChips[0].classList.add('active', 'ios-button-primary');
    categoryChips[0].classList.remove('ios-button-secondary');
    
    // Check for offline sales
    const offlineSales = JSON.parse(localStorage.getItem('offlineSales') || '[]');
    if (offlineSales.length > 0) {
        const indicator = document.createElement('div');
        indicator.className = 'fixed top-16 left-1/2 transform -translate-x-1/2 bg-yellow-500 text-white px-4 py-2 rounded-lg shadow-lg z-50';
        indicator.textContent = `⚠️ ${offlineSales.length} offline sales pending sync`;
        document.body.appendChild(indicator);
        
        setTimeout(() => indicator.remove(), 5000);
    }
    
    // Add PWA install prompt
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js').catch(console.error);
    }
};
</script>

</body>
</html>