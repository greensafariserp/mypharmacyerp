<?php
/**
 * QuickPOS GRV Success Page (grv_success.php)
 * Shows success message and PDF download options
 */
session_start();
require_once 'includes/db_connect.php'; 
require_once 'includes/functions.php';

check_login();
check_role(['admin', 'cashier']);

$grv_id = $_GET['id'] ?? 0;

// Get GRV details
global $pdo;
$stmt = $pdo->prepare("SELECT * FROM grv_records WHERE id = ?");
$stmt->execute([$grv_id]);
$grv = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$grv) {
    header('Location: quick_stock_in.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>GRV Generated Successfully | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-green-50 to-blue-50 min-h-screen">
    <div class="max-w-3xl mx-auto px-4 py-16 text-center">
        <!-- Success Icon -->
        <div class="w-24 h-24 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <i class="fas fa-check-circle text-5xl text-green-600"></i>
        </div>
        
        <!-- Success Message -->
        <h1 class="text-3xl font-bold text-gray-800 mb-4">✅ GRV Generated Successfully!</h1>
        <p class="text-lg text-gray-600 mb-8">
            Goods Received Voucher <strong>#<?php echo $grv['grv_number']; ?></strong> has been created and stock has been updated.
        </p>
        
        <!-- GRV Details Card -->
        <div class="bg-white rounded-xl shadow-lg p-6 mb-8 text-left">
            <h3 class="font-bold text-xl mb-4">GRV Details</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <p class="text-gray-600">GRV Number:</p>
                    <p class="font-bold"><?php echo $grv['grv_number']; ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Supplier:</p>
                    <p class="font-bold"><?php echo htmlspecialchars($grv['supplier']); ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Received By:</p>
                    <p class="font-bold"><?php echo htmlspecialchars($grv['received_by']); ?></p>
                </div>
                <div>
                    <p class="text-gray-600">Total Amount:</p>
                    <p class="font-bold text-green-600">$<?php echo number_format($grv['total_amount'], 2); ?></p>
                </div>
                <div class="md:col-span-2">
                    <p class="text-gray-600">Date:</p>
                    <p class="font-bold"><?php echo date('d/m/Y H:i', strtotime($grv['created_at'])); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="flex flex-col md:flex-row justify-center space-y-4 md:space-y-0 md:space-x-6">
            <a href="grv/<?php echo $grv['grv_number']; ?>.pdf" 
               target="_blank"
               class="px-6 py-3 bg-red-600 text-white rounded-lg hover:bg-red-700">
                <i class="fas fa-file-pdf mr-2"></i>View PDF
            </a>
            
            <a href="grv/<?php echo $grv['grv_number']; ?>.pdf" 
               download="GRV_<?php echo $grv['grv_number']; ?>.pdf"
               class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-download mr-2"></i>Download PDF
            </a>
            
            <a href="quick_stock_in.php" 
               class="px-6 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700">
                <i class="fas fa-plus mr-2"></i>New Stock-In
            </a>
            
            <a href="grv_records.php" 
               class="px-6 py-3 bg-gray-600 text-white rounded-lg hover:bg-gray-700">
                <i class="fas fa-list mr-2"></i>View All GRVs
            </a>
        </div>
        
        <!-- Quick Print (for thermal printers) -->
        <div class="mt-12">
            <a href="print_grv.php?id=<?php echo $grv_id; ?>" 
               target="_blank"
               class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                <i class="fas fa-print mr-2"></i>Print Thermal Copy
            </a>
        </div>
    </div>
</body>
</html>