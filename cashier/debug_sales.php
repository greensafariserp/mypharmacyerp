<?php
/**
 * Debug Dashboard - Helps identify issues with cashier dashboard
 */

require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 
require_once '../includes/class.CashManagement.php'; 

// Security Check
check_login();
check_role(['cashier', 'admin']);

$cashier_id = $_SESSION['user_id'];
$today = date('Y-m-d');

echo "<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Debug</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .debug-section { 
            background: #f5f5f5; 
            border: 1px solid #ddd; 
            margin: 20px 0; 
            padding: 15px; 
            border-radius: 5px;
        }
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
        .warning { color: orange; font-weight: bold; }
        .info { color: blue; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        tr:nth-child(even) { background-color: #f2f2f2; }
        pre { background: #333; color: #fff; padding: 10px; border-radius: 5px; }
    </style>
</head>
<body>
    <h1>Cashier Dashboard Debug Report</h1>
    <p><strong>Cashier ID:</strong> {$cashier_id}</p>
    <p><strong>Today's Date:</strong> {$today}</p>
    <p><strong>Current Time:</strong> " . date('Y-m-d H:i:s') . "</p>";

// Initialize Cash Management
$cashManagement = new CashManagement($pdo);

// Section 1: Check Database Connection
echo "<div class='debug-section'>
        <h2>1. Database Connection Check</h2>";

try {
    $stmt = $pdo->query("SELECT 1");
    if ($stmt->fetchColumn() == 1) {
        echo "<p class='success'>✓ Database connection successful</p>";
    } else {
        echo "<p class='error'>✗ Database connection failed</p>";
    }
} catch (PDOException $e) {
    echo "<p class='error'>✗ Database connection error: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Section 2: Check Active Session
echo "<div class='debug-section'>
        <h2>2. Cashier Session Check</h2>";

$activeSession = $cashManagement->getActiveSession($cashier_id);

if ($activeSession) {
    echo "<p class='success'>✓ Active session found</p>";
    echo "<table>
            <tr><th>Session ID</th><td>" . $activeSession['id'] . "</td></tr>
            <tr><th>Start Time</th><td>" . $activeSession['start_time'] . "</td></tr>
            <tr><th>Starting Cash</th><td>" . $activeSession['starting_cash'] . "</td></tr>
            <tr><th>Status</th><td>" . $activeSession['status'] . "</td></tr>
          </table>";
} else {
    echo "<p class='warning'>⚠ No active session found for cashier</p>";
}

echo "</div>";

// Section 3: Test Sales Queries Directly
echo "<div class='debug-section'>
        <h2>3. Sales Data Analysis for Today ({$today})</h2>";

// Test 1: Count all sales today
$sql = "SELECT COUNT(*) as total_count, 
               COALESCE(SUM(total_amount), 0) as total_amount,
               MIN(sale_time) as first_sale,
               MAX(sale_time) as last_sale
        FROM sales 
        WHERE cashier_id = ? 
        AND DATE(sale_time) = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$cashier_id, $today]);
$salesSummary = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<h3>Overall Sales Today</h3>";
if ($salesSummary['total_count'] > 0) {
    echo "<table>
            <tr><th>Total Transactions</th><td class='success'>" . $salesSummary['total_count'] . "</td></tr>
            <tr><th>Total Amount</th><td class='success'>" . $salesSummary['total_amount'] . "</td></tr>
            <tr><th>First Sale</th><td>" . $salesSummary['first_sale'] . "</td></tr>
            <tr><th>Last Sale</th><td>" . $salesSummary['last_sale'] . "</td></tr>
          </table>";
} else {
    echo "<p class='warning'>⚠ No sales found for today</p>";
}

// Test 2: Check sales by payment method
$sql = "SELECT 
            payment_method,
            COUNT(*) as transaction_count,
            COALESCE(SUM(total_amount), 0) as total_amount,
            GROUP_CONCAT(DISTINCT DATE(sale_time)) as sale_dates
        FROM sales 
        WHERE cashier_id = ? 
        AND DATE(sale_time) = ?
        GROUP BY payment_method
        ORDER BY total_amount DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$cashier_id, $today]);
$paymentMethods = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Sales by Payment Method</h3>";
if (count($paymentMethods) > 0) {
    echo "<table>
            <tr>
                <th>Payment Method</th>
                <th>Transaction Count</th>
                <th>Total Amount</th>
                <th>Sale Dates</th>
            </tr>";
    
    foreach ($paymentMethods as $method) {
        $paymentMethod = $method['payment_method'] ?: 'NULL/Empty';
        echo "<tr>
                <td>" . htmlspecialchars($paymentMethod) . "</td>
                <td>" . $method['transaction_count'] . "</td>
                <td>" . $method['total_amount'] . "</td>
                <td>" . $method['sale_dates'] . "</td>
              </tr>";
    }
    echo "</table>";
    
    // Check for cash specifically
    $cashFound = false;
    foreach ($paymentMethods as $method) {
        if (strtolower($method['payment_method']) == 'cash') {
            $cashFound = true;
            echo "<p class='success'>✓ Cash payments found: " . $method['total_amount'] . " from " . $method['transaction_count'] . " transactions</p>";
        }
    }
    
    if (!$cashFound) {
        echo "<p class='warning'>⚠ No 'cash' payment method found (checking all variations)...</p>";
        
        // Check for any variation of cash
        $sql = "SELECT COUNT(*) as cash_count, 
                       COALESCE(SUM(total_amount), 0) as cash_total
                FROM sales 
                WHERE cashier_id = ? 
                AND DATE(sale_time) = ?
                AND LOWER(payment_method) LIKE '%cash%'";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$cashier_id, $today]);
        $cashVariations = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($cashVariations['cash_count'] > 0) {
            echo "<p class='info'>Found " . $cashVariations['cash_count'] . " transactions with 'cash' in payment_method totaling " . $cashVariations['cash_total'] . "</p>";
        }
    }
} else {
    echo "<p class='warning'>⚠ No sales with any payment method for today</p>";
}

echo "</div>";

// Section 4: Test CashManagement Class Methods
echo "<div class='debug-section'>
        <h2>4. CashManagement Class Method Tests</h2>";

// Test getTodayCashSales method
echo "<h3>getTodayCashSales() Method</h3>";
try {
    $todaySalesData = $cashManagement->getTodayCashSales($cashier_id);
    echo "<pre>" . print_r($todaySalesData, true) . "</pre>";
    
    if ($todaySalesData['cash_sales'] > 0) {
        echo "<p class='success'>✓ getTodayCashSales() returns cash sales: " . $todaySalesData['cash_sales'] . "</p>";
    } else {
        echo "<p class='warning'>⚠ getTodayCashSales() returns 0 cash sales</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>✗ getTodayCashSales() error: " . $e->getMessage() . "</p>";
}

// Test getCashSalesByDate method (new method)
echo "<h3>getCashSalesByDate() Method</h3>";
try {
    if (method_exists($cashManagement, 'getCashSalesByDate')) {
        $cashSalesByDate = $cashManagement->getCashSalesByDate($cashier_id, $today);
        echo "<pre>" . print_r($cashSalesByDate, true) . "</pre>";
        
        if ($cashSalesByDate['cash_sales'] > 0) {
            echo "<p class='success'>✓ getCashSalesByDate() returns cash sales: " . $cashSalesByDate['cash_sales'] . "</p>";
        } else {
            echo "<p class='warning'>⚠ getCashSalesByDate() returns 0 cash sales</p>";
        }
    } else {
        echo "<p class='error'>✗ getCashSalesByDate() method does not exist in CashManagement class</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>✗ getCashSalesByDate() error: " . $e->getMessage() . "</p>";
}

echo "</div>";

// Section 5: Expenses Check
echo "<div class='debug-section'>
        <h2>5. Expenses Analysis</h2>";

if ($activeSession) {
    // Get expenses from cash_expenses table
    $sql = "SELECT 
                COUNT(*) as expense_count,
                COALESCE(SUM(amount), 0) as total_amount,
                MIN(created_at) as first_expense,
                MAX(created_at) as last_expense
            FROM cash_expenses 
            WHERE session_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$activeSession['id']]);
    $expenseSummary = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "<h3>Expenses for Session #" . $activeSession['id'] . "</h3>";
    echo "<table>
            <tr><th>Total Expenses</th><td>" . $expenseSummary['expense_count'] . "</td></tr>
            <tr><th>Total Amount</th><td>" . $expenseSummary['total_amount'] . "</td></tr>
            <tr><th>First Expense</th><td>" . $expenseSummary['first_expense'] . "</td></tr>
            <tr><th>Last Expense</th><td>" . $expenseSummary['last_expense'] . "</td></tr>
          </table>";
    
    // List individual expenses
    $sql = "SELECT * FROM cash_expenses WHERE session_id = ? ORDER BY created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$activeSession['id']]);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($expenses) > 0) {
        echo "<h4>Individual Expenses</h4>
              <table>
                <tr>
                    <th>ID</th>
                    <th>Amount</th>
                    <th>Description</th>
                    <th>Type</th>
                    <th>Created At</th>
                </tr>";
        
        foreach ($expenses as $expense) {
            echo "<tr>
                    <td>" . $expense['id'] . "</td>
                    <td>" . $expense['amount'] . "</td>
                    <td>" . htmlspecialchars($expense['description']) . "</td>
                    <td>" . $expense['expense_type'] . "</td>
                    <td>" . $expense['created_at'] . "</td>
                  </tr>";
        }
        echo "</table>";
    }
    
    // Test getSessionExpenses method
    echo "<h3>getSessionExpenses() Method Test</h3>";
    try {
        $sessionExpenses = $cashManagement->getSessionExpenses($activeSession['id']);
        echo "<p>Method returned " . count($sessionExpenses) . " expenses</p>";
        echo "<pre>" . print_r($sessionExpenses, true) . "</pre>";
    } catch (Exception $e) {
        echo "<p class='error'>✗ getSessionExpenses() error: " . $e->getMessage() . "</p>";
    }
} else {
    echo "<p class='warning'>⚠ Cannot check expenses - no active session</p>";
}

echo "</div>";

// Section 6: Database Schema Check
echo "<div class='debug-section'>
        <h2>6. Database Schema Verification</h2>";

$tablesToCheck = ['sales', 'cashier_sessions', 'cash_expenses'];

foreach ($tablesToCheck as $table) {
    echo "<h3>Table: {$table}</h3>";
    
    try {
        // Check if table exists
        $sql = "SHOW TABLES LIKE ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$table]);
        
        if ($stmt->rowCount() > 0) {
            echo "<p class='success'>✓ Table '{$table}' exists</p>";
            
            // Show table structure
            $sql = "DESCRIBE {$table}";
            $stmt = $pdo->query($sql);
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "<table>
                    <tr>
                        <th>Field</th>
                        <th>Type</th>
                        <th>Null</th>
                        <th>Key</th>
                        <th>Default</th>
                        <th>Extra</th>
                    </tr>";
            
            foreach ($columns as $column) {
                echo "<tr>
                        <td>" . $column['Field'] . "</td>
                        <td>" . $column['Type'] . "</td>
                        <td>" . $column['Null'] . "</td>
                        <td>" . $column['Key'] . "</td>
                        <td>" . $column['Default'] . "</td>
                        <td>" . $column['Extra'] . "</td>
                      </tr>";
            }
            echo "</table>";
        } else {
            echo "<p class='error'>✗ Table '{$table}' does not exist</p>";
        }
    } catch (PDOException $e) {
        echo "<p class='error'>✗ Error checking table '{$table}': " . $e->getMessage() . "</p>";
    }
}

echo "</div>";

// Section 7: Sample Data from Last 7 Days
echo "<div class='debug-section'>
        <h2>7. Sales Data from Last 7 Days</h2>";

$sql = "SELECT 
            DATE(sale_time) as sale_date,
            COUNT(*) as transaction_count,
            COALESCE(SUM(total_amount), 0) as total_amount,
            GROUP_CONCAT(DISTINCT payment_method) as payment_methods
        FROM sales 
        WHERE cashier_id = ? 
        AND sale_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(sale_time)
        ORDER BY sale_date DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$cashier_id]);
$recentSales = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($recentSales) > 0) {
    echo "<table>
            <tr>
                <th>Date</th>
                <th>Transactions</th>
                <th>Total Amount</th>
                <th>Payment Methods Used</th>
            </tr>";
    
    foreach ($recentSales as $sale) {
        $highlight = ($sale['sale_date'] == $today) ? "style='background-color: #e6ffe6;'" : "";
        echo "<tr {$highlight}>
                <td>" . $sale['sale_date'] . "</td>
                <td>" . $sale['transaction_count'] . "</td>
                <td>" . $sale['total_amount'] . "</td>
                <td>" . htmlspecialchars($sale['payment_methods']) . "</td>
              </tr>";
    }
    echo "</table>";
} else {
    echo "<p class='warning'>⚠ No sales found for this cashier in the last 7 days</p>";
}

echo "</div>";

// Section 8: Quick Fix Suggestions
echo "<div class='debug-section'>
        <h2>8. Common Issues & Fixes</h2>
        
        <h3>Based on the debug results:</h3>
        
        <p><strong>If no sales show for today:</strong></p>
        <ul>
            <li>Check if sales were actually made today</li>
            <li>Verify cashier_id in sales table matches your user ID ({$cashier_id})</li>
            <li>Check timezone settings between PHP and MySQL</li>
        </ul>
        
        <p><strong>If sales exist but cash_sales is 0:</strong></p>
        <ul>
            <li>Check payment_method column values in sales table</li>
            <li>They might be 'Cash', 'CASH', 'cash', or something else</li>
            <li>Try updating queries to use: <code>LOWER(payment_method) = 'cash'</code></li>
        </ul>
        
        <p><strong>If expenses don't show:</strong></p>
        <ul>
            <li>Make sure expenses are linked to the correct session_id</li>
            <li>Check cash_expenses table has data</li>
        </ul>
        
        <p><strong>Quick SQL test:</strong></p>
        <pre>
-- Check sales with different payment methods:
SELECT DISTINCT payment_method FROM sales WHERE cashier_id = {$cashier_id};

-- Check today's sales with any payment method:
SELECT * FROM sales 
WHERE cashier_id = {$cashier_id} 
AND DATE(sale_time) = '{$today}';

-- Check cash expenses:
SELECT * FROM cash_expenses WHERE session_id = " . ($activeSession ? $activeSession['id'] : 'NULL') . ";
        </pre>
</div>";

echo "</body></html>";