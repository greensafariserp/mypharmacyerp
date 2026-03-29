<?php
class CashManagement {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function startSession($cashier_id, $starting_cash) {
        $sql = "INSERT INTO cashier_sessions (cashier_id, start_time, starting_cash, status) VALUES (?, NOW(), ?, 'active')";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$cashier_id, $starting_cash]) ? $this->pdo->lastInsertId() : false;
    }

    public function getActiveSession($cashier_id) {
        $sql = "SELECT * FROM cashier_sessions WHERE cashier_id = ? AND status = 'active' ORDER BY start_time DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function addExpense($session_id, $amount, $description, $type) {
        $sql = "INSERT INTO cash_expenses (session_id, amount, description, expense_type, created_at) VALUES (?, ?, ?, ?, NOW())";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([$session_id, $amount, $description, $type]);
    }

    public function getSessionExpenses($session_id) {
        $sql = "SELECT * FROM cash_expenses WHERE session_id = ? ORDER BY created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$session_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get cash sales and expenses for a specific date
     * This is the main method used by the dashboard
     */
    public function getCashSalesByDate($cashier_id, $date) {
        $cash_sales = $this->getSalesByPaymentMethodAndDate($cashier_id, 'cash', $date);
        $total_expenses = $this->getExpensesByDate($cashier_id, $date);
        
        return [
            'cash_sales' => $cash_sales,
            'total_expenses' => $total_expenses
        ];
    }

    /**
     * Get today's cash sales using PHP date (not CURDATE())
     * This ensures timezone consistency
     */
    public function getTodayCashSales($cashier_id, $date = null) {
        // Use provided date or current PHP date
        $today = $date ?: date('Y-m-d');
        
        // Get actual sales data
        $cash_sales = $this->getSalesByPaymentMethodAndDate($cashier_id, 'cash', $today);
        $card_sales = $this->getSalesByPaymentMethodAndDate($cashier_id, 'card', $today);
        $total_sales = $this->getTotalSalesByDate($cashier_id, $today);
        $transaction_count = $this->getTransactionCountByDate($cashier_id, $today);
        $expenses = $this->getExpensesByDate($cashier_id, $today);

        return [
            'total_sales' => $total_sales,
            'cash_sales' => $cash_sales,
            'card_sales' => $card_sales,
            'total_expenses' => $expenses,
            'transaction_count' => $transaction_count
        ];
    }

    // Helper method for sales by payment method and date
    private function getSalesByPaymentMethodAndDate($cashier_id, $payment_method, $date) {
        $sql = "SELECT COALESCE(SUM(total_amount), 0) as total_sales
                FROM sales 
                WHERE cashier_id = ? 
                AND LOWER(payment_method) = LOWER(?)
                AND DATE(sale_time) = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id, $payment_method, $date]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (float)$result['total_sales'];
    }

    // Helper method for total sales by date
    private function getTotalSalesByDate($cashier_id, $date) {
        $sql = "SELECT COALESCE(SUM(total_amount), 0) as total_sales
                FROM sales 
                WHERE cashier_id = ? 
                AND DATE(sale_time) = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id, $date]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (float)$result['total_sales'];
    }

    // Helper method for transaction count by date
    private function getTransactionCountByDate($cashier_id, $date) {
        $sql = "SELECT COUNT(*) as transaction_count
                FROM sales 
                WHERE cashier_id = ? 
                AND DATE(sale_time) = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id, $date]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)$result['transaction_count'];
    }

    // Helper method for expenses by date
    private function getExpensesByDate($cashier_id, $date) {
        $sql = "SELECT COALESCE(SUM(ce.amount), 0) as total_expenses
                FROM cash_expenses ce
                JOIN cashier_sessions cs ON ce.session_id = cs.id
                WHERE cs.cashier_id = ? AND DATE(ce.created_at) = ?";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id, $date]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (float)$result['total_expenses'];
    }

    public function closeSession($session_id, $actual_cash = null, $notes = '') {
        // Get session
        $session = $this->getSessionById($session_id);
        
        // Get session date from start_time
        $session_date = date('Y-m-d', strtotime($session['start_time']));
        
        // Get sales data for the session date
        $sales_data = $this->getTodayCashSales($session['cashier_id'], $session_date);
        
        $expected_cash = $session['starting_cash'] + $sales_data['cash_sales'] - $sales_data['total_expenses'];
        
        // If actual cash is provided, calculate variance
        if ($actual_cash !== null) {
            $variance = $actual_cash - $expected_cash;
            $cash_shortage = $variance < 0 ? abs($variance) : 0;
            $cash_overage = $variance > 0 ? $variance : 0;

            $sql = "UPDATE cashier_sessions 
                    SET end_time = NOW(), 
                        actual_cash = ?,
                        expected_cash = ?,
                        cash_shortage = ?,
                        cash_overage = ?,
                        status = 'closed',
                        notes = ?
                    WHERE id = ?";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                $actual_cash, 
                $expected_cash, 
                $cash_shortage, 
                $cash_overage, 
                $notes, 
                $session_id
            ]);
        } else {
            // Just close the session without cash reconciliation (for auto-close)
            $sql = "UPDATE cashier_sessions 
                    SET end_time = NOW(), 
                        status = 'closed',
                        notes = CONCAT('Auto-closed: ', COALESCE(notes, ''))
                    WHERE id = ?";
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$session_id]);
        }
    }

    public function getPendingSessions() {
        $sql = "SELECT cs.*, 
                       CONCAT(u.firstname, ' ', u.lastname) as cashier_name,
                       (cs.starting_cash + 
                        (SELECT COALESCE(SUM(s.total_amount), 0) 
                         FROM sales s 
                         WHERE s.cashier_id = cs.cashier_id 
                         AND DATE(s.sale_time) = DATE(cs.start_time)
                         AND LOWER(s.payment_method) = 'cash') -
                        (SELECT COALESCE(SUM(ce.amount), 0) 
                         FROM cash_expenses ce 
                         WHERE ce.session_id = cs.id)
                       ) as expected_cash_calc,
                       cs.actual_cash,
                       (cs.actual_cash - (cs.starting_cash + 
                        (SELECT COALESCE(SUM(s.total_amount), 0) 
                         FROM sales s 
                         WHERE s.cashier_id = cs.cashier_id 
                         AND DATE(s.sale_time) = DATE(cs.start_time)
                         AND LOWER(s.payment_method) = 'cash') -
                        (SELECT COALESCE(SUM(ce.amount), 0) 
                         FROM cash_expenses ce 
                         WHERE ce.session_id = cs.id)
                       )) as variance
                FROM cashier_sessions cs
                JOIN Users u ON cs.cashier_id = u.id
                WHERE cs.status = 'closed' 
                AND NOT EXISTS (SELECT 1 FROM day_end_reports WHERE session_id = cs.id)
                ORDER BY cs.end_time DESC";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function($session) {
            $session['expected_cash'] = $session['expected_cash_calc'];
            unset($session['expected_cash_calc']);
            return $session;
        }, $sessions);
    }

    public function generateDayEndReport($session_id, $manager_id, $report_date) {
        $session = $this->getSessionById($session_id);
        $session_date = date('Y-m-d', strtotime($session['start_time']));
        $sales_data = $this->getTodayCashSales($session['cashier_id'], $session_date);
        
        $variance = $session['actual_cash'] - $session['expected_cash'];

        $sql = "INSERT INTO day_end_reports 
                (session_id, cashier_id, manager_id, total_sales, total_cash_sales, total_card_sales, 
                 total_expenses, expected_cash, actual_cash, variance, report_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            $session_id, 
            $session['cashier_id'],
            $manager_id, 
            $sales_data['total_sales'], 
            $sales_data['cash_sales'], 
            $sales_data['card_sales'],
            $sales_data['total_expenses'], 
            $session['expected_cash'], 
            $session['actual_cash'],
            $variance, 
            $report_date
        ]);
    }

    public function approveReport($report_id, $manager_notes) {
        $sql = "UPDATE day_end_reports SET status = 'approved', manager_notes = ? WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        
        if ($stmt->execute([$manager_notes, $report_id])) {
            $sql = "UPDATE cashier_sessions cs
                    JOIN day_end_reports der ON cs.id = der.session_id
                    SET cs.status = 'reconciled'
                    WHERE der.id = ?";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$report_id]);
        }
        return false;
    }

    private function getSessionById($session_id) {
        $sql = "SELECT * FROM cashier_sessions WHERE id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$session_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getRecentReports($limit = 4) {
        try {
            $sql = "SELECT der.*, 
                       CONCAT(u.firstname, ' ', u.lastname) as cashier_name,
                       cs.start_time,
                       cs.end_time
                FROM day_end_reports der
                JOIN cashier_sessions cs ON der.session_id = cs.id
                JOIN Users u ON cs.cashier_id = u.id
                ORDER BY der.created_at DESC
                LIMIT :limit";
        
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error fetching recent reports: " . $e->getMessage());
            return [];
        }
    }
    
    public function getAllClosedReports(): array {
        try {
            $sql = "SELECT der.*, 
                       CONCAT(u.firstname, ' ', u.lastname) as cashier_name,
                       cs.start_time,
                       cs.end_time
                FROM day_end_reports der
                JOIN cashier_sessions cs ON der.session_id = cs.id
                JOIN Users u ON cs.cashier_id = u.id
                ORDER BY der.report_date DESC, der.id DESC";
        
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error fetching all closed reports: " . $e->getMessage());
            return [];
        }
    }

    public function getReportDetails(int $reportId): ?array {
        try {
            $sql = "
                SELECT 
                    r.*, 
                    cs.start_time,
                    cs.end_time,
                    cs.starting_cash as start_float,
                    uc.username as cashier_name,
                    CONCAT(um.firstname, ' ', um.lastname) as manager_name
                FROM day_end_reports r
                JOIN cashier_sessions cs ON r.session_id = cs.id
                JOIN users uc ON r.cashier_id = uc.id
                LEFT JOIN users um ON r.manager_id = um.id
                WHERE r.id = :id
            ";
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindParam(':id', $reportId, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        } catch (PDOException $e) {
            error_log("Error fetching report details: " . $e->getMessage());
            return null;
        }
    }

    public function hasActiveSession($cashier_id) {
        $sql = "SELECT COUNT(*) as count FROM cashier_sessions WHERE cashier_id = ? AND status = 'active'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['count'] > 0;
    }

    public function getCashierSessions($cashier_id) {
        $sql = "SELECT cs.*,
                       (SELECT COALESCE(SUM(amount), 0) FROM cash_expenses WHERE session_id = cs.id) as total_expenses,
                       (SELECT COALESCE(SUM(total_amount), 0) 
                        FROM sales 
                        WHERE cashier_id = cs.cashier_id 
                        AND DATE(sale_time) = DATE(cs.start_time)
                        AND LOWER(payment_method) = 'cash') as cash_sales
                FROM cashier_sessions cs 
                WHERE cashier_id = ? 
                ORDER BY start_time DESC 
                LIMIT 10";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cashier_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSessionSummary($session_id) {
        $session = $this->getSessionById($session_id);
        if (!$session) return null;

        $session_date = date('Y-m-d', strtotime($session['start_time']));
        $sales_data = $this->getTodayCashSales($session['cashier_id'], $session_date);
        $expenses = $this->getSessionExpenses($session_id);
        $total_expenses = array_sum(array_column($expenses, 'amount'));

        return [
            'session' => $session,
            'sales' => $sales_data,
            'expenses' => $expenses,
            'expected_cash' => $session['starting_cash'] + $sales_data['cash_sales'] - $total_expenses
        ];
    }

    public function getTodaysSession($cashier_id, $date) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM cashier_sessions 
            WHERE cashier_id = ? 
            AND DATE(start_time) = ? 
            AND status = 'active'
            ORDER BY start_time DESC 
            LIMIT 1
        ");
        $stmt->execute([$cashier_id, $date]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
?>