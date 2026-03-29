<?php
// Simple navbar for both admin and cashier
?>
<nav class="bg-white shadow">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex justify-between items-center h-16">
            <!-- Logo/Home -->
            <div class="flex items-center">
                <a href="dashboard.php" class="text-xl font-bold text-gray-800">
                    <i class="fas fa-cash-register mr-2"></i>QuickPOS
                </a>
            </div>
            
            <!-- Navigation Links -->
            <div class="flex items-center space-x-6">
                <?php if (isset($_SESSION['role'])): ?>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="admin/" class="text-gray-600 hover:text-gray-900">Admin Panel</a>
                    <?php endif; ?>
                    
                    <a href="quick_stock_in.php" class="text-blue-600 font-medium hover:text-blue-800">
                        <i class="fas fa-boxes mr-1"></i>Quick Stock-In
                    </a>
                    
                    <a href="grv_records.php" class="text-gray-600 hover:text-gray-900">
                        <i class="fas fa-file-invoice mr-1"></i>GRV Records
                    </a>
                    
                    <a href="pos.php" class="text-gray-600 hover:text-gray-900">
                        <i class="fas fa-shopping-cart mr-1"></i>POS
                    </a>
                    
                    <!-- User Dropdown -->
                    <div class="relative group">
                        <button class="flex items-center space-x-2 text-gray-700 hover:text-gray-900">
                            <i class="fas fa-user-circle text-xl"></i>
                            <span><?php echo $_SESSION['user_name'] ?? 'User'; ?></span>
                            <i class="fas fa-chevron-down text-xs"></i>
                        </button>
                        <div class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg py-2 hidden group-hover:block">
                            <a href="profile.php" class="block px-4 py-2 text-gray-700 hover:bg-gray-100">
                                <i class="fas fa-user mr-2"></i>Profile
                            </a>
                            <a href="logout.php" class="block px-4 py-2 text-red-600 hover:bg-gray-100">
                                <i class="fas fa-sign-out-alt mr-2"></i>Logout
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>