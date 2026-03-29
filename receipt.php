<?php
/**
 * receipt.php - Optimized for BT-58 58mm Thermal Printer
 */

require_once 'includes/db_connect.php';
require_once 'includes/class.Sale.php';

// Get sale ID from URL
$saleId = isset($_GET['sale_id']) ? (int)$_GET['sale_id'] : 0;

if (!$saleId) {
    die('Invalid sale ID');
}

// Initialize sale model and get sale data
$saleModel = new Sale($pdo);
$sale = $saleModel->getSaleById($saleId);

if (!$sale) {
    die('Sale not found');
}

// Get store settings
$storeName = $saleModel->getSetting('store_name') ?? 'QuickPOS Store';
$storeAddress = $saleModel->getSetting('store_address') ?? '123 Main St, Anytown';
$currencySymbol = $saleModel->getSetting('currency_symbol') ?? '$';
// Check if this is an offline receipt
$isOffline = isset($_GET['offline']) && $_GET['offline'] == '1';

// Truncate store name if too long for 58mm printer
$storeName = strlen($storeName) > 30 ? substr($storeName, 0, 27) . '...' : $storeName;
$storeAddress = strlen($storeAddress) > 30 ? substr($storeAddress, 0, 27) . '...' : $storeAddress;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
<script src="assets/js/theme.js"></script>
<link rel="stylesheet" href="assets/css/themes.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt #<?= $saleId ?></title>
    <style>
        /* Reset for thermal printer compatibility */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-weight: normal;
        }
        
        body {
            font-family: 'Courier New', monospace, 'Arial Narrow', sans-serif;
            font-size: 10px; /* Smaller font for 58mm */
            line-height: 1;
            width: 58mm; /* Changed from 80mm to 58mm */
            max-width: 58mm;
            margin: 0 auto;
            padding: 1mm; /* Reduced padding */
            background: white;
            color: #000;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            text-rendering: geometricPrecision; /* Better for thermal */
            font-smooth: never;
            -webkit-font-smoothing: none;
        }
        
        .receipt {
            width: 100%;
            max-width: 48mm; /* Effective printing width */
            margin: 0 auto;
        }
        
        /* Center alignment for all text */
        .center {
            text-align: center;
        }
        
        .header {
            text-align: center;
            margin-bottom: 3px;
            border-bottom: 1px solid #000;
            padding-bottom: 3px;
        }
        
        .store-name {
            font-weight: bold;
            font-size: 11px;
            margin-bottom: 1px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .store-address {
            font-size: 8px;
            margin-bottom: 2px;
            line-height: 1;
        }
        
        .receipt-title {
            font-weight: bold;
            font-size: 10px;
            margin: 2px 0;
            text-transform: uppercase;
        }
        
        .sale-info {
            margin: 4px 0;
            font-size: 9px;
            line-height: 1.1;
        }
        
        .sale-info div {
            margin: 1px 0;
        }
        
        /* Compact items table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 3px 0;
            font-size: 9px;
            table-layout: fixed; /* Fixed layout for consistent columns */
        }
        
        .items-table th {
            text-align: left;
            border-bottom: 1px solid #000;
            padding: 1px 0;
            font-weight: bold;
            font-size: 8px;
            text-transform: uppercase;
        }
        
        .items-table td {
            padding: 1px 0;
            border-bottom: 1px dashed #888;
            vertical-align: top;
            line-height: 1;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        /* Column widths optimized for 48mm */
        .items-table .item-name {
            width: 55%; /* Reduced from 60% */
            max-width: 55%;
            word-break: break-word;
        }
        
        .items-table .item-qty {
            width: 15%;
            text-align: center;
            max-width: 15%;
        }
        
        .items-table .item-price {
            width: 30%; /* Increased from 25% */
            text-align: right;
            max-width: 30%;
        }
        
        /* Truncate long item names */
        .item-name {
            max-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: normal;
            font-size: 8px;
        }
        
        .totals {
            margin: 5px 0;
            border-top: 1px solid #000;
            padding-top: 3px;
            font-size: 9px;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            margin: 1px 0;
            line-height: 1.1;
        }
        
        .total-row.grand-total {
            font-weight: bold;
            font-size: 10px;
            border-top: 1px solid #000;
            padding-top: 2px;
            margin-top: 3px;
        }
        
        .payment-info {
            margin: 5px 0;
            border-top: 1px solid #000;
            padding-top: 3px;
            font-size: 9px;
        }
        
        .footer {
            text-align: center;
            margin-top: 5px;
            border-top: 1px solid #000;
            padding-top: 3px;
            font-size: 7px; /* Smaller footer */
            line-height: 1;
        }
        
        .footer div {
            margin: 1px 0;
        }
        
        /* Barcode - smaller and simpler */
        .barcode {
            text-align: center;
            margin: 4px 0;
            font-family: 'Libre Barcode 39', monospace, 'Courier New';
            font-size: 18px; /* Smaller barcode */
            line-height: 1;
            height: 15px;
            overflow: hidden;
        }
        
        /* Offline warning - compact */
        .offline-warning {
            text-align: center;
            background: #000;
            color: white;
            padding: 1px;
            margin: 2px 0;
            font-size: 7px;
            font-weight: bold;
            line-height: 1;
        }
        
        /* Print-specific styles */
        @media print {
            body {
                width: 58mm !important;
                max-width: 58mm !important;
                margin: 0 !important;
                padding: 0 !important;
                font-size: 10px !important;
                line-height: 1 !important;
            }
            
            .receipt {
                width: 48mm !important;
                max-width: 48mm !important;
                padding: 1mm !important;
            }
            
            /* Remove all spacing and borders for thermal printing */
            * {
                margin: 0 !important;
                padding: 0 !important;
                line-height: 1 !important;
            }
            
            /* Simplify borders for thermal printer */
            .header, .footer, .totals, .payment-info {
                border-width: 1px !important;
            }
            
            .items-table th, .items-table td {
                padding: 0 !important;
                line-height: 1 !important;
            }
            
            /* Ensure no page breaks */
            .receipt {
                page-break-inside: avoid;
                break-inside: avoid;
            }
            
            /* Hide non-printable elements */
            .no-print, .print-button {
                display: none !important;
            }
            
            /* Force monospace font for consistency */
            body, td, th, div {
                font-family: 'Courier New', monospace !important;
                font-size: 9px !important;
            }
        }
        
        /* Print button styling */
        .print-button {
            padding: 8px 15px;
            font-size: 12px;
            cursor: pointer;
            font-weight: bold;
            background: #000;
            color: white;
            border: none;
            border-radius: 2px;
            margin: 3px;
        }
        
        .button-container {
            text-align: center;
            margin-top: 10px;
        }
    </style>
    <!-- Simplified barcode font -->
    <link href="https://fonts.googleapis.com/css2?family=Libre+Barcode+39&text=0123456789*&display=swap" rel="stylesheet">
</head>
<body>
    <div class="receipt">
        <!-- Header -->
        <div class="header">
            <div class="store-name"><?= htmlspecialchars($storeName) ?></div>
            <?php if ($isOffline): ?>
            <div class="offline-warning">⚠ OFFLINE COPY</div>
            <?php endif; ?>
            <div class="store-address"><?= htmlspecialchars($storeAddress) ?></div>
            <div class="receipt-title">SALES RECEIPT</div>
        </div>
        
        <!-- Sale Information -->
        <div class="sale-info center">
            <div><strong>#<?= $saleId ?></strong> <?= date('M j, Y g:i A', strtotime($sale['sale_date'])) ?></div>
            <div>Cashier: <?= htmlspecialchars($_SESSION['user_name'] ?? 'System') ?></div>
        </div>
        
        <!-- Items - Compact -->
        <table class="items-table">
            <thead>
                <tr>
                    <th class="item-name">ITEM</th>
                    <th class="item-qty">QTY</th>
                    <th class="item-price">AMT</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                foreach ($sale['items'] as $item): 
                    // Truncate item name if too long
                    $itemName = htmlspecialchars($item['name']);
                    if (strlen($itemName) > 20) {
                        $itemName = substr($itemName, 0, 17) . '...';
                    }
                ?>
                <tr>
                    <td class="item-name"><?= $itemName ?></td>
                    <td class="item-qty"><?= $item['quantity'] ?></td>
                    <td class="item-price"><?= $currencySymbol ?><?= number_format($item['item_total'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Totals - Compact -->
        <div class="totals">
            <div class="total-row">
                <span>Subtotal:</span>
                <span><?= $currencySymbol ?><?= number_format($sale['subtotal'], 2) ?></span>
            </div>
            <?php if ($sale['tax'] > 0): ?>
            <div class="total-row">
                <span>Tax:</span>
                <span><?= $currencySymbol ?><?= number_format($sale['tax'], 2) ?></span>
            </div>
            <?php endif; ?>
            <div class="total-row grand-total">
                <span>TOTAL:</span>
                <span><?= $currencySymbol ?><?= number_format($sale['total'], 2) ?></span>
            </div>
        </div>
        
        <!-- Payment Information -->
        <div class="payment-info">
            <div class="total-row">
                <span>Paid:</span>
                <span><?= $currencySymbol ?><?= number_format($sale['amount_tendered'], 2) ?></span>
            </div>
            <div class="total-row">
                <span>Change:</span>
                <span><?= $currencySymbol ?><?= number_format($sale['change_due'], 2) ?></span>
            </div>
        </div>
        
        <!-- Barcode -->
        <div class="barcode">*<?= $saleId ?>*</div>
        
        <!-- Footer -->
        <div class="footer">
            <div>Thank you for your business!</div>
            <div>Returns: 7 days with receipt</div>
            <div>Tel: +263 77 000 0001</div>
            <div><?= date('Y-m-d H:i:s') ?></div>
        </div>
    </div>
    
    <!-- Print Controls -->
    <div class="no-print button-container">
        <button onclick="printReceipt()" class="print-button">Print Receipt</button>
        <button onclick="window.close()" class="print-button" style="background: #666;">Close</button>
    </div>

    <script>
        // Simple print function
        function printReceipt() {
            // Thermal printers work best with minimal JS
            setTimeout(function() {
                window.print();
            }, 100);
        }
        
        // Auto-print on load (optional)
        window.onload = function() {
            // Optional: uncomment to auto-print
            // setTimeout(printReceipt, 500);
        };
        
        // Handle print completion
        window.onafterprint = function() {
            // Optional: auto-close after printing
            // setTimeout(function() {
            //     window.close();
            // }, 500);
        };
    </script>
</body>
</html>