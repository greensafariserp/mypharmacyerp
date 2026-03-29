<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/class.CashManagement.php';

check_login();
check_role(['admin', 'manager']);

$cashManager = new CashManagement($pdo);
$manager_id = $_SESSION['user_id'];

// --- AJAX Endpoint Handler ---
// This handles the request from the JavaScript function openReportDetailsModal
if (($_GET['action'] ?? '') === 'get_report_details' && isset($_GET['id'])) {
    $report_id = intval($_GET['id']);
    // Note: The CashManagement class relies on the cashier_id being stored in day_end_reports 
    // or retrieving it via the session_id to get the user name.
    $reportDetails = $cashManager->getReportDetails($report_id);

    header('Content-Type: application/json');
    if ($reportDetails) {
        // Map data structure for JavaScript readability and consistency
        $response = [
            'id' => $reportDetails['id'],
            'session_id' => $reportDetails['session_id'],
            'report_date' => $reportDetails['report_date'],
            'cashier_name' => $reportDetails['cashier_name'],
            'manager_name' => $reportDetails['manager_name'] ?? 'N/A',
            'status' => $reportDetails['status'],
            'expected_cash' => floatval($reportDetails['expected_cash']),
            'actual_cash' => floatval($reportDetails['actual_cash']),
            'variance' => floatval($reportDetails['variance']),
            'start_float' => floatval($reportDetails['start_float']),
            'cash_sales' => floatval($reportDetails['total_cash_sales']),
            // Assuming total_expenses in the report is equivalent to payouts/deductions
            'cash_refunds' => 0.00, 
            'cash_payouts' => floatval($reportDetails['total_expenses']), 
            'manager_notes' => $reportDetails['manager_notes'],
            'generated_at' => $reportDetails['created_at'] // Timestamp of report generation
        ];
        echo json_encode($response);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Report not found']);
    }
    exit;
}
// --- END AJAX Endpoint Handler ---

// Get pending sessions (for reconciliation)
$pendingSessions = $cashManager->getPendingSessions();

// Get the last 4 recent closed reports for the summary cards
$recentReports = $cashManager->getRecentReports(4); 

// Get ALL closed reports for the comprehensive table view
$allClosedReports = $cashManager->getAllClosedReports();

// Handle report generation
if (($_POST['action'] ?? '') === 'generate_report') {
    $session_id = intval($_POST['session_id']);
    $report_date = $_POST['report_date'];
    
    if ($cashManager->generateDayEndReport($session_id, $manager_id, $report_date)) {
        header("Location: admin_dayend_reports.php?message=report_generated");
        exit;
    } else {
         $error_message = "Failed to generate report.";
    }
}

// Handle report approval
if (($_POST['action'] ?? '') === 'approve_report') {
    $report_id = intval($_POST['report_id']);
    $notes = $_POST['manager_notes'] ?? '';
    
    if ($cashManager->approveReport($report_id, $notes)) {
        header("Location: admin_dayend_reports.php?message=report_approved");
        exit;
    } else {
         $error_message = "Failed to approve report.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Day-End Reports | QuickPOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Hide scrollbar for non-mobile devices but allow scroll */
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;  /* IE and Edge */
            scrollbar-width: none;  /* Firefox */
        }
    </style>
</head>
<body class="bg-gray-50">
    <?php include_once 'admin_nav.php'; // Assuming admin navigation exists ?>
    
    <div class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900">Day-End Cash Reports</h1>
            <p class="text-gray-600">Review and reconcile cashier sessions and reports.</p>
        </div>
        
        <?php if (isset($error_message)): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
              <strong class="font-bold">Error!</strong>
              <span class="block sm:inline"><?php echo htmlspecialchars($error_message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Last 4 Closed Reports Cards (Max 4) -->
        <?php if (!empty($recentReports)): ?>
            <div class="bg-white rounded-xl shadow-sm border p-6 mb-8">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">Recent Reports Overview</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <?php foreach ($recentReports as $report): 
                        $varianceColor = $report['variance'] >= 0 ? 'text-green-600 bg-green-50' : 'text-red-600 bg-red-50';
                    ?>
                    <div class="border rounded-xl p-5 shadow-lg transition-all hover:shadow-xl bg-gray-50">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-semibold text-gray-500">
                                <?php echo date('M j, Y', strtotime($report['report_date'])); ?>
                            </span>
                            <span class="px-2 py-0.5 text-xs rounded-full 
                                <?php echo $report['status'] === 'approved' ? 'bg-green-200 text-green-800' : 
                                       ($report['status'] === 'disputed' ? 'bg-red-200 text-red-800' : 'bg-yellow-200 text-yellow-800'); ?>">
                                <?php echo ucfirst($report['status']); ?>
                            </span>
                        </div>
                        <p class="text-lg font-bold text-gray-900 truncate mb-1">
                            <?php echo htmlspecialchars($report['cashier_name']); ?>
                        </p>
                        
                        <div class="mt-4 pt-4 border-t border-gray-200">
                            <p class="text-sm text-gray-600">Variance</p>
                            <div class="flex justify-between items-center mt-1 p-2 rounded-lg <?php echo $varianceColor; ?>">
                                <span class="font-bold text-lg">
                                    <?php echo $currencySymbol.number_format(abs($report['variance']), 2); ?>
                                </span>
                                <span class="text-sm font-medium">
                                    <?php echo $report['variance'] >= 0 ? 'Over' : 'Short'; ?>
                                </span>
                            </div>
                        </div>

                        <!-- FIX: Changed button to call openReportDetailsModal() -->
                        <button onclick="openReportDetailsModal(<?php echo $report['id']; ?>)" 
                            class="w-full mt-4 bg-indigo-500 text-white py-2 rounded-lg text-sm hover:bg-indigo-600 transition-colors shadow-md">
                            View Details
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Pending Sessions -->
        <div class="bg-white rounded-xl shadow-sm border p-6 mb-8">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-semibold text-gray-900">Pending Reconciliation</h2>
                <span class="bg-red-100 text-red-800 px-3 py-1 rounded-full text-sm font-medium">
                    <?php echo count($pendingSessions); ?> pending
                </span>
            </div>

            <?php if (empty($pendingSessions)): ?>
                <div class="text-center py-8 text-gray-500">
                    No closed sessions require reconciliation.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach ($pendingSessions as $session): ?>
                    <div class="border rounded-xl p-5 hover:shadow-lg transition-shadow bg-white">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <h3 class="font-semibold text-gray-900">Session #<?php echo $session['id']; ?></h3>
                                <p class="text-sm text-gray-600">Cashier: <?php echo htmlspecialchars($session['cashier_name']); ?></p>
                            </div>
                            <span class="bg-yellow-100 text-yellow-800 px-2 py-1 rounded text-xs font-medium">
                                Pending
                            </span>
                        </div>
                        
                        <div class="space-y-2 text-sm mt-4">
                            <div class="flex justify-between">
                                <span>Expected Cash:</span>
                                <span class="font-medium"><?php echo $currencySymbol.number_format($session['expected_cash'], 2); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span>Actual Cash:</span>
                                <span class="font-medium"><?php echo $currencySymbol.number_format($session['actual_cash'], 2); ?></span>
                            </div>
                            <div class="flex justify-between border-t pt-2 mt-2">
                                <span>Variance:</span>
                                <?php $pendingVarianceColor = $session['variance'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>
                                <span class="font-bold <?php echo $pendingVarianceColor; ?>">
                                    <?php echo $currencySymbol.number_format(abs($session['variance']), 2); ?>
                                    <?php echo $session['variance'] >= 0 ? 'Over' : 'Short'; ?>
                                </span>
                            </div>
                        </div>

                        <div class="mt-5 flex space-x-2">
                            <button onclick="openGenerateReportModal(<?php echo $session['id']; ?>)" 
                                class="flex-1 bg-indigo-600 text-white py-2 rounded-lg text-sm hover:bg-indigo-700 transition-colors shadow-md">
                                Generate Report
                            </button>
                            <!-- Note: Session Details is currently a placeholder as requested. We focus on Report Details. -->
                            <button onclick="alert('Session details view is a placeholder.')" 
                                class="px-3 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-100 transition-colors">
                                Details
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- All Closed Reports Table (Uses getAllClosedReports()) -->
        <div class="bg-white rounded-xl shadow-sm border p-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-6">All Closed Reports (<?php echo count($allClosedReports); ?>)</h2>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Report Date</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Session ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Cashier</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expected</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actual</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Variance</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($allClosedReports as $report): ?>
                        <tr>
                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo date('M j, Y', strtotime($report['report_date'])); ?></td>
                            <td class="px-4 py-3 text-sm text-gray-500">#<?php echo htmlspecialchars($report['session_id']); ?></td>
                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo htmlspecialchars($report['cashier_name']); ?></td>
                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo $currencySymbol.number_format($report['expected_cash'], 2); ?></td>
                            <td class="px-4 py-3 text-sm text-gray-900"><?php echo $currencySymbol.number_format($report['actual_cash'], 2); ?></td>
                            <td class="px-4 py-3 text-sm font-medium <?php echo $report['variance'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo $currencySymbol.number_format(abs($report['variance']), 2); ?>
                                <?php echo $report['variance'] >= 0 ? 'Over' : 'Short'; ?>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?php echo $report['status'] === 'approved' ? 'bg-green-100 text-green-800' : 
                                           ($report['status'] === 'disputed' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'); ?>">
                                    <?php echo ucfirst($report['status']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <?php if ($report['status'] === 'pending'): ?>
                                    <button onclick="openApproveReportModal(<?php echo $report['id']; ?>)" 
                                        class="text-indigo-600 hover:text-indigo-900 font-medium">
                                        Review
                                    </button>
                                <?php else: ?>
                                    <button onclick="openReportDetailsModal(<?php echo $report['id']; ?>)" 
                                        class="text-gray-600 hover:text-gray-900 font-medium">
                                        View
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if (empty($allClosedReports)): ?>
                <div class="text-center py-8 text-gray-500">
                    No day-end reports have been generated yet.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modals (INCLUDED DIRECTLY TO PREVENT FILE PATH ERROR) -->
    <!-- Modal 1: Generate Report Modal -->
    <div id="generate-report-modal" class="hidden fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg overflow-hidden">
            <div class="p-6">
                <h3 class="text-xl font-bold text-gray-900 mb-4 border-b pb-2">Generate Day-End Report</h3>
                <form action="admin_dayend_reports.php" method="POST">
                    <input type="hidden" name="action" value="generate_report">
                    <input type="hidden" name="session_id" id="session-id">
                    
                    <div class="mb-4">
                        <label for="report-date" class="block text-sm font-medium text-gray-700 mb-1">Report Date</label>
                        <input type="date" id="report-date" name="report_date" value="<?php echo date('Y-m-d'); ?>" required
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500">
                    </div>
                    
                    <p class="text-sm text-gray-600 mb-6">Confirm the date for this session's day-end report before generation. This action creates the official record.</p>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('generate-report-modal')" 
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300 transition-colors">
                            Cancel
                        </button>
                        <button type="submit" 
                            class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors">
                            Generate Report
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal 2: Approve Report Modal -->
    <div id="approve-report-modal" class="hidden fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg overflow-hidden">
            <div class="p-6">
                <h3 class="text-xl font-bold text-gray-900 mb-4 border-b pb-2">Approve Day-End Report</h3>
                <form action="admin_dayend_reports.php" method="POST">
                    <input type="hidden" name="action" value="approve_report">
                    <input type="hidden" name="report_id" id="report-id-approve">
                    
                    <p class="text-sm text-gray-600 mb-4">By approving this report, you confirm that the reconciliation is complete and correct.</p>
                    
                    <div class="mb-6">
                        <label for="manager-notes" class="block text-sm font-medium text-gray-700 mb-1">Manager Notes (Optional)</label>
                        <textarea id="manager-notes" name="manager_notes" rows="3"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-indigo-500 focus:border-indigo-500"
                            placeholder="e.g., Confirmed cash deposit."></textarea>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('approve-report-modal')" 
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300 transition-colors">
                            Cancel
                        </button>
                        <button type="submit" 
                            class="px-4 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700 transition-colors">
                            Approve Report
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal 3: Report Details Modal (New) -->
    <div id="report-details-modal" class="hidden fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden transform transition-all">
            
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-6 border-b border-gray-200 bg-gray-50">
                <h3 id="report-details-title" class="text-2xl font-bold text-gray-900 truncate">Report Details</h3>
                <button type="button" onclick="closeModal('report-details-modal')" 
                    class="text-gray-400 hover:text-gray-600 transition-colors">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Body (Content filled by JS/AJAX) -->
            <div id="report-details-body" class="p-6 overflow-y-auto no-scrollbar flex-grow">
                <div class="text-center py-12 text-gray-500">
                    Select a report to view details.
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="p-4 border-t border-gray-200 bg-gray-50 flex justify-end">
                <button type="button" onclick="closeModal('report-details-modal')" 
                    class="px-6 py-2 text-base font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors shadow-lg">
                    Close
                </button>
            </div>
        </div>
    </div>
    
    <script>
        const currencySymbol = '<?php echo $currencySymbol; ?>';

        function openGenerateReportModal(sessionId) {
            document.getElementById('session-id').value = sessionId;
            document.getElementById('generate-report-modal').classList.remove('hidden');
        }

        function openApproveReportModal(reportId) {
            document.getElementById('report-id-approve').value = reportId; 
            document.getElementById('approve-report-modal').classList.remove('hidden');
        }

        function openReportDetailsModal(reportId) {
            fetchReportDetails(reportId);
        }

        function formatCurrency(amount) {
            return currencySymbol + parseFloat(amount).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }
        
        function fetchReportDetails(reportId) {
            const modalTitle = document.getElementById('report-details-title');
            const modalBody = document.getElementById('report-details-body');
            const modal = document.getElementById('report-details-modal');
            const apiUrl = `admin_dayend_reports.php?action=get_report_details&id=${reportId}`;

            // Show loading state
            modalTitle.textContent = 'Loading Report Details...';
            modalBody.innerHTML = '<div class="text-center py-12"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mx-auto"></div></div>';
            modal.classList.remove('hidden');

            fetch(apiUrl)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                // Determine variance color and sign
                const variance = data.variance;
                const isOver = variance >= 0;
                const varianceColor = isOver ? 'border-green-400 bg-green-50' : 'border-red-400 bg-red-50';
                const varianceTextColor = isOver ? 'text-green-800' : 'text-red-800';
                const varianceSign = isOver ? 'Over' : 'Short';

                // Populate Modal with data
                modalTitle.textContent = `Day-End Report # ${data.id}`;
                modalBody.innerHTML = `
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-4 border-b pb-4">
                            <div>
                                <p class="text-sm font-medium text-gray-500">Cashier / Session</p>
                                <p class="text-lg font-semibold text-gray-900">${data.cashier_name} (S#${data.session_id})</p>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-500">Status</p>
                                <span class="text-lg font-bold px-3 py-1 rounded-full ${data.status === 'approved' ? 'bg-green-100 text-green-800' : data.status === 'disputed' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'}">
                                    ${data.status.toUpperCase()}
                                </span>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-4 border-b pb-4">
                            <div>
                                <p class="text-sm font-medium text-gray-500">Report Date</p>
                                <p class="text-base font-medium text-gray-900">${new Date(data.report_date).toLocaleDateString()}</p>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-500">Generated By</p>
                                <p class="text-base font-medium text-gray-900">${data.manager_name}</p>
                            </div>
                             <div>
                                <p class="text-sm font-medium text-gray-500">Generation Time</p>
                                <p class="text-base font-medium text-gray-900">${new Date(data.generated_at).toLocaleTimeString()}</p>
                            </div>
                        </div>

                        <h3 class="text-lg font-semibold text-gray-800 pt-2">Financial Breakdown</h3>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="p-3 bg-indigo-50 rounded-lg">
                                <p class="text-sm font-medium text-indigo-700">Starting Float</p>
                                <p class="text-lg font-bold text-indigo-900">${formatCurrency(data.start_float)}</p>
                            </div>
                            <div class="p-3 bg-green-50 rounded-lg">
                                <p class="text-sm font-medium text-green-700">Cash Sales</p>
                                <p class="text-lg font-bold text-green-900">${formatCurrency(data.cash_sales)}</p>
                            </div>
                            <div class="p-3 bg-red-50 rounded-lg">
                                <p class="text-sm font-medium text-red-700">Cash Refunds</p>
                                <p class="text-lg font-bold text-red-900">${formatCurrency(data.cash_refunds)}</p>
                            </div>
                            <div class="p-3 bg-yellow-50 rounded-lg">
                                <p class="text-sm font-medium text-yellow-700">Cash Payouts/Expenses</p>
                                <p class="text-lg font-bold text-yellow-900">${formatCurrency(data.cash_payouts)}</p>
                            </div>
                        </div>

                        <h3 class="text-lg font-semibold text-gray-800 pt-2">Reconciliation Summary</h3>
                        <div class="grid grid-cols-3 gap-4">
                             <div class="p-4 rounded-lg border border-gray-300">
                                <p class="text-sm font-medium text-gray-500">Expected Cash</p>
                                <p class="text-xl font-bold text-gray-900">${formatCurrency(data.expected_cash)}</p>
                            </div>
                            <div class="p-4 rounded-lg border border-gray-300">
                                <p class="text-sm font-medium text-gray-500">Actual Cash</p>
                                <p class="text-xl font-bold text-gray-900">${formatCurrency(data.actual_cash)}</p>
                            </div>
                            <div class="p-4 rounded-lg border ${varianceColor}">
                                <p class="text-sm font-medium ${varianceTextColor}">Variance</p>
                                <p class="text-xl font-bold ${varianceTextColor}">
                                    ${formatCurrency(Math.abs(data.variance))}
                                    <span class="text-base font-medium">(${varianceSign})</span>
                                </p>
                            </div>
                        </div>

                        <h3 class="text-lg font-semibold text-gray-800 pt-2">Manager Notes</h3>
                        <div class="p-4 bg-gray-100 rounded-lg text-gray-700 italic">
                            ${data.manager_notes || 'No notes provided.'}
                        </div>
                    </div>
                `;
            })
            .catch(error => {
                console.error('Error fetching report details:', error);
                modalTitle.textContent = 'Error';
                modalBody.innerHTML = '<p class="text-red-600 text-center py-8">Could not load report details. Please try again. Check console for error details.</p>';
            });
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }
    </script>
</body>
</html>