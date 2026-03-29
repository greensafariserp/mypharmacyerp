<?php
// mobile_success.php


if (!isset($_SESSION['last_grv_mobile'])) {
    header('Location: mobile_stock_in.php');
    exit;
}

$grv = $_SESSION['last_grv_mobile'];
$grv_id = $_SESSION['last_grv_mobile_id'] ?? 0;

// Connect to database to get full GRV info for PDF
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

global $pdo;
if ($grv_id) {
    $stmt = $pdo->prepare("SELECT * FROM grv_records WHERE id = ?");
    $stmt->execute([$grv_id]);
    $grv_details = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($grv_details) {
        $grv['number'] = $grv_details['grv_number'];
        $grv['supplier'] = $grv_details['supplier'];
        $grv['created_at'] = $grv_details['created_at'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Success | QuickPOS Mobile</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @media (max-width: 640px) {
            .btn-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .btn {
            padding: 14px;
            border-radius: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            margin-bottom: 10px;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: #3b82f6;
            color: white;
        }
        
        .btn-primary:hover {
            background: #2563eb;
        }
        
        .btn-success {
            background: #10b981;
            color: white;
        }
        
        .btn-success:hover {
            background: #059669;
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .btn-secondary {
            background: #6b7280;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #4b5563;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-lg p-6 w-full max-w-md">
        <!-- Success Icon -->
        <div class="text-center mb-6">
            <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-check text-4xl text-green-600"></i>
            </div>
            <h1 class="text-2xl font-bold text-gray-800">Success!</h1>
            <p class="text-gray-600 mt-2">Stock added successfully</p>
        </div>
        
        <!-- GRV Details -->
        <div class="bg-gray-50 rounded-xl p-4 mb-6">
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-600">GRV Number:</span>
                    <span class="font-bold"><?php echo $grv['number']; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Supplier:</span>
                    <span class="font-bold"><?php echo htmlspecialchars($grv['supplier']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Total Amount:</span>
                    <span class="font-bold text-green-600">$<?php echo number_format($grv['total'], 2); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Items:</span>
                    <span class="font-bold"><?php echo count($grv['items']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">Date:</span>
                    <span class="font-bold"><?php echo date('d/m/Y H:i', strtotime($grv['created_at'] ?? 'now')); ?></span>
                </div>
            </div>
        </div>
        
        <!-- PDF Actions Section -->
        <div class="mb-6">
            <h3 class="font-bold text-gray-700 mb-3 text-center">
                <i class="fas fa-file-pdf mr-2"></i>GRV Document
            </h3>
            
            <div class="space-y-3">
                <!-- View PDF (opens in new tab) -->
                <a href="grv_pdf.php?id=<?php echo $grv_id; ?>&action=view" 
                   target="_blank"
                   class="btn btn-danger">
                    <i class="fas fa-eye mr-2"></i>View PDF Voucher
                </a>
                
                <!-- Download PDF -->
                <a href="grv_pdf.php?id=<?php echo $grv_id; ?>&action=download" 
                   class="btn btn-primary">
                    <i class="fas fa-download mr-2"></i>Download PDF
                </a>
                
                <!-- Print Thermal Copy -->
                <a href="print_grv.php?id=<?php echo $grv_id; ?>" 
                   target="_blank"
                   class="btn btn-secondary">
                    <i class="fas fa-print mr-2"></i>Print Thermal Copy
                </a>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="space-y-3">
            <a href="mobile_stock_in.php" 
               class="btn btn-success">
                <i class="fas fa-plus mr-2"></i>Add More Stock
            </a>
            
            <a href="dashboard.php" 
               class="btn bg-gray-200 text-gray-800 hover:bg-gray-300">
                <i class="fas fa-home mr-2"></i>Back to Dashboard
            </a>
            
            <a href="grv_records.php" 
               class="btn bg-purple-600 text-white hover:bg-purple-700">
                <i class="fas fa-history mr-2"></i>View All GRVs
            </a>
        </div>
        
        <!-- Auto-redirect notice -->
        <div class="mt-6 text-center text-sm text-gray-500">
            <p><i class="fas fa-info-circle mr-1"></i> 
                Will return to stock-in in <span id="countdown">10</span> seconds
            </p>
        </div>
    </div>

    <script>
        // Auto-refresh countdown
        let seconds = 10;
        const countdownElement = document.getElementById('countdown');
        
        const countdown = setInterval(() => {
            seconds--;
            countdownElement.textContent = seconds;
            
            if (seconds <= 0) {
                clearInterval(countdown);
                window.location.href = 'mobile_stock_in.php';
            }
        }, 1000);
        
        // Cancel auto-redirect if user interacts with page
        document.addEventListener('click', function() {
            clearInterval(countdown);
            document.getElementById('countdown').textContent = 'stopped';
        });
        
        // Handle back button
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                window.location.href = 'mobile_stock_in.php';
            }
        });
    </script>
</body>
</html>
<?php
// Clear session data after showing
unset($_SESSION['last_grv_mobile']);
unset($_SESSION['last_grv_mobile_id']);
?>