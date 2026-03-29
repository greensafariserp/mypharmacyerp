<?php
/**
 * Print Receipt (cashier/print_receipt.php)
 */

require_once '../includes/db_connect.php'; 
require_once '../includes/functions.php'; 

check_login();
check_role(['cashier', 'admin']);

$sale_id = $_GET['id'] ?? 0;
$cashier_id = $_SESSION['user_id'];

// Similar to sale_details.php but with print-friendly styling
// You can copy the sale_details.php and modify for printing
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt #<?php echo $sale_id; ?></title>
    <style>
        @media print {
            body { margin: 0; padding: 0; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <!-- Add your receipt printing logic here -->
    <p>Receipt printing for sale #<?php echo $sale_id; ?></p>
    <button onclick="window.print()" class="no-print">Print</button>
</body>
</html>