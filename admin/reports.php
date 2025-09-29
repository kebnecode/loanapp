<?php
require_once '../config/config.php';
requireAdmin();

$db = getDB();

// Get date range filters
$startDate = sanitizeInput($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitizeInput($_GET['end_date'] ?? date('Y-m-t'));
$reportType = sanitizeInput($_GET['report_type'] ?? 'overview');

// Loan Statistics
$loanStats = $db->fetchRow(
    "SELECT 
     COUNT(*) as total_applications,
     COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
     COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
     COUNT(CASE WHEN status = 'active' THEN 1 END) as active_count,
     COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
     COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
     COUNT(CASE WHEN status = 'defaulted' THEN 1 END) as defaulted_count,
     COALESCE(SUM(amount), 0) as total_amount_requested,
     COALESCE(SUM(CASE WHEN status IN ('approved', 'active', 'completed') THEN amount ELSE 0 END), 0) as total_disbursed,
     COALESCE(AVG(amount), 0) as average_loan_amount
     FROM loans 
     WHERE DATE(created_at) BETWEEN ? AND ?",
    [$startDate, $endDate]
);

// Payment Statistics
$paymentStats = $db->fetchRow(
    "SELECT 
     COUNT(*) as total_payments,
     COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as successful_payments,
     COUNT(CASE WHEN payment_status = 'failed' THEN 1 END) as failed_payments,
     COALESCE(SUM(CASE WHEN payment_status = 'completed' THEN amount ELSE 0 END), 0) as total_collected,
     COALESCE(AVG(CASE WHEN payment_status = 'completed' THEN amount ELSE NULL END), 0) as average_payment
     FROM payments 
     WHERE DATE(created_at) BETWEEN ? AND ?",
    [$startDate, $endDate]
);

// User Statistics
$userStats = $db->fetchRow(
    "SELECT 
     COUNT(*) as new_registrations,
     COUNT(CASE WHEN status = 'active' THEN 1 END) as active_users
     FROM users 
     WHERE DATE(created_at) BETWEEN ? AND ?",
    [$startDate, $endDate]
);

// Monthly trends
$monthlyTrends = $db->fetchAll(
    "SELECT 
     DATE_FORMAT(created_at, '%Y-%m') as month,
     COUNT(*) as loan_count,
     COALESCE(SUM(amount), 0) as total_amount
     FROM loans 
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
     ORDER BY month ASC"
);

// Top borrowers
$topBorrowers = $db->fetchAll(
    "SELECT 
     u.first_name, u.last_name, u.email,
     COUNT(l.id) as loan_count,
     COALESCE(SUM(l.amount), 0) as total_borrowed,
     COALESCE(SUM(CASE WHEN l.status = 'completed' THEN l.amount ELSE 0 END), 0) as total_repaid
     FROM users u
     LEFT JOIN loans l ON u.id = l.user_id
     WHERE l.created_at BETWEEN ? AND ?
     GROUP BY u.id
     HAVING loan_count > 0
     ORDER BY total_borrowed DESC
     LIMIT 10",
    [$startDate, $endDate]
);

// Loan type breakdown
$loanTypes = $db->fetchAll(
    "SELECT 
     type,
     COUNT(*) as count,
     COALESCE(SUM(amount), 0) as total_amount
     FROM loans 
     WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY type
     ORDER BY count DESC",
    [$startDate, $endDate]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .admin-navbar { background: linear-gradient(135deg, #dc3545, #c82333); }
        .admin-sidebar { background: #fff; min-height: 100vh; box-shadow: 2px 0 4px rgba(0,0,0,0.1); }
        .admin-content { margin-left: 250px; padding: 20px; padding-top: 80px; }
        .report-card { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .chart-container { height: 300px; }
        @media (max-width: 768px) {
            .admin-content { margin-left: 0; }
            .admin-sidebar { position: fixed; left: -250px; transition: left 0.3s; z-index: 1000; }
            .admin-sidebar.show { left: 0; }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark admin-navbar fixed-top">
        <div class="container-fluid">
            <button class="navbar-toggler me-2" type="button" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-shield-alt me-2"></i>Admin Panel
            </a>
            <div class="ms-auto">
                <a href="../dashboard/" class="btn btn-outline-light me-2">Dashboard</a>
                <a href="../auth/logout.php" class="btn btn-outline-light">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="admin-sidebar" id="sidebar">
        <div class="p-3">
            <h6 class="text-muted mb-3">NAVIGATION</h6>
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link text-dark" href="index.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="users.php">
                        <i class="fas fa-users me-2"></i>Users
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark active" href="reports.php">
                        <i class="fas fa-chart-bar me-2"></i>Reports
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->
    <div class="admin-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-chart-bar me-2"></i>Reports & Analytics</h2>
            <button class="btn btn-primary" onclick="exportReport()">
                <i class="fas fa-download me-2"></i>Export Report
            </button>
        </div>

        <!-- Filters -->
        <div class="card report-card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" name="start_date" value="<?= $startDate ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" name="end_date" value="<?= $endDate ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Report Type</label>
                        <select class="form-select" name="report_type">
                            <option value="overview" <?= $reportType === 'overview' ? 'selected' : '' ?>>Overview</option>
                            <option value="loans" <?= $reportType === 'loans' ? 'selected' : '' ?>>Loans</option>
                            <option value="payments" <?= $reportType === 'payments' ? 'selected' : '' ?>>Payments</option>
                            <option value="users" <?= $reportType === 'users' ? 'selected' : '' ?>>Users</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Key Metrics -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card report-card border-start border-primary border-4">
                    <div class="card-body">
                        <h4 class="text-primary"><?= number_format($loanStats['total_applications']) ?></h4>
                        <p class="text-muted mb-0">Total Applications</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card report-card border-start border-success border-4">
                    <div class="card-body">
                        <h4 class="text-success"><?= formatCurrency($loanStats['total_disbursed']) ?></h4>
                        <p class="text-muted mb-0">Total Disbursed</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card report-card border-start border-info border-4">
                    <div class="card-body">
                        <h4 class="text-info"><?= formatCurrency($paymentStats['total_collected']) ?></h4>
                        <p class="text-muted mb-0">Total Collected</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card report-card border-start border-warning border-4">
                    <div class="card-body">
                        <h4 class="text-warning"><?= number_format($userStats['new_registrations']) ?></h4>
                        <p class="text-muted mb-0">New Users</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-lg-6">
                <div class="card report-card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Loan Status Distribution</h6>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="loanStatusChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card report-card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Monthly Loan Trends</h6>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="monthlyTrendChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Data Tables -->
        <div class="row">
            <div class="col-lg-6">
                <div class="card report-card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Top Borrowers</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Loans</th>
                                        <th>Total Borrowed</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topBorrowers as $borrower): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($borrower['first_name'] . ' ' . $borrower['last_name']) ?></td>
                                            <td><?= $borrower['loan_count'] ?></td>
                                            <td><?= formatCurrency($borrower['total_borrowed']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card report-card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Loan Types Breakdown</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Type</th>
                                        <th>Count</th>
                                        <th>Total Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($loanTypes as $type): ?>
                                        <tr>
                                            <td><?= ucfirst($type['type']) ?></td>
                                            <td><?= $type['count'] ?></td>
                                            <td><?= formatCurrency($type['total_amount']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });

        // Loan Status Chart
        const loanStatusCtx = document.getElementById('loanStatusChart').getContext('2d');
        new Chart(loanStatusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pending', 'Approved', 'Active', 'Completed', 'Rejected', 'Defaulted'],
                datasets: [{
                    data: [
                        <?= $loanStats['pending_count'] ?>,
                        <?= $loanStats['approved_count'] ?>,
                        <?= $loanStats['active_count'] ?>,
                        <?= $loanStats['completed_count'] ?>,
                        <?= $loanStats['rejected_count'] ?>,
                        <?= $loanStats['defaulted_count'] ?>
                    ],
                    backgroundColor: ['#ffc107', '#17a2b8', '#28a745', '#007bff', '#dc3545', '#6c757d']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        // Monthly Trend Chart
        const monthlyTrendCtx = document.getElementById('monthlyTrendChart').getContext('2d');
        new Chart(monthlyTrendCtx, {
            type: 'line',
            data: {
                labels: [<?= '"' . implode('","', array_column($monthlyTrends, 'month')) . '"' ?>],
                datasets: [{
                    label: 'Loan Applications',
                    data: [<?= implode(',', array_column($monthlyTrends, 'loan_count')) ?>],
                    borderColor: '#007bff',
                    backgroundColor: 'rgba(0, 123, 255, 0.1)',
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });

        function exportReport() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'csv');
            window.open(`export-report.php?${params.toString()}`, '_blank');
        }
    </script>
</body>
</html>