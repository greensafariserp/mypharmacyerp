<?php
/**
 * QuickPOS GRV Records (grv_records.php)
 * View all Goods Received Vouchers
 */
session_start();
require_once 'includes/db_connect.php'; 
require_once 'includes/functions.php';

check_login();
check_role(['admin', 'cashier']);

// Get all GRVs with pagination
global $pdo;
$page = $_GET['page'] ?? 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Count total records
$stmt = $pdo->query("SELECT COUNT(*) as total FROM grv_records");
$total_records = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_records / $limit);

// Get GRVs
$stmt = $pdo->prepare("
    SELECT gr.*, u.username as created_by_name 
    FROM grv_records gr 
    LEFT JOIN users u ON gr.created_by = u.id 
    ORDER BY gr.created_at DESC 
    LIMIT ? OFFSET ?
");
$stmt->execute([$limit, $offset]);
$grvs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>GRV Records | QuickPOS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.tailwindcss.min.css">
</head>
<body class="bg-gray-100">
    <?php include_once 'includes/navbar.php'; ?>
    
    <div class="max-w-7xl mx-auto px-4 py-8">
        <div class="flex justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-800">Goods Received Vouchers</h1>
                <p class="text-gray-600">All stock receipt records</p>
            </div>
            <a href="quick_stock_in.php" 
               class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-plus mr-2"></i>New Stock-In
            </a>
        </div>
        
        <div class="bg-white rounded-xl shadow overflow-hidden">
            <table id="grvTable" class="min-w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="py-3 px-6 text-left">GRV #</th>
                        <th class="py-3 px-6 text-left">Date</th>
                        <th class="py-3 px-6 text-left">Supplier</th>
                        <th class="py-3 px-6 text-left">Received By</th>
                        <th class="py-3 px-6 text-left">Items</th>
                        <th class="py-3 px-6 text-left">Total</th>
                        <th class="py-3 px-6 text-left">Created By</th>
                        <th class="py-3 px-6 text-left">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($grvs as $grv): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="py-4 px-6">
                            <span class="font-mono font-bold"><?php echo $grv['grv_number']; ?></span>
                        </td>
                        <td class="py-4 px-6"><?php echo date('d/m/Y', strtotime($grv['created_at'])); ?></td>
                        <td class="py-4 px-6"><?php echo htmlspecialchars($grv['supplier']); ?></td>
                        <td class="py-4 px-6"><?php echo htmlspecialchars($grv['received_by']); ?></td>
                        <td class="py-4 px-6">
                            <?php 
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM grv_items WHERE grv_id = ?");
                                $stmt->execute([$grv['id']]);
                                $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                                echo $count;
                            ?>
                        </td>
                        <td class="py-4 px-6 font-bold text-green-600">
                            $<?php echo number_format($grv['total_amount'], 2); ?>
                        </td>
                        <td class="py-4 px-6"><?php echo $grv['created_by_name']; ?></td>
                        <td class="py-4 px-6">
                            <a href="grv_view.php?no=<?php echo $grv['grv_number']; ?>" 
                               class="text-blue-600 hover:text-blue-800 mr-3">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="grv/<?php echo $grv['grv_number']; ?>.pdf" 
                               target="_blank"
                               class="text-red-600 hover:text-red-800 mr-3">
                                <i class="fas fa-file-pdf"></i>
                            </a>
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                            <a href="grv_delete.php