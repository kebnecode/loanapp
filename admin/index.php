<?php
require_once '../config/config.php';

// Ensure user is admin
requireAdmin();

$db = getDB();

// Get system statistics
$systemStats = $db->fetchRow(
    "SELECT 
        (SELECT COUNT(*) FROM users) as total_users,
        (SELECT COUNT(*) FROM users WHERE status = 'active') as active_users,
        (SELECT COUNT(*) FROM users WHERE role = 'admin') as admin_users,
        (SELECT COUNT(*) FROM loans) as total_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'pending') as pending_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'active') as active_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'completed') as completed_loans,
        (SELECT COUNT(*) FROM payments WHERE payment_status = 'completed') as total_payments,
        (SELECT COALESCE(SUM(amount), 0) FROM loans WHERE status IN ('active', 'completed')) as total_disbursed,
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_status = 'completed') as total_collected,
        (SELECT COALESCE(SUM(balance_remaining), 0) FROM loans WHERE status = 'active') as total_outstanding"
);

// Get recent activities
$recentLoans = $db->fetchAll(
    "SELECT l.*, u.first_name, u.last_name, u.email, lt.name as loan_type_name
     FROM loans l
     JOIN users u ON l.user_id = u.id
     JOIN loan_types lt ON l.loan_type_id = lt.id
     ORDER BY l.created_at DESC
     LIMIT 10"
);

$recentUsers = $db->fetchAll(
    "SELECT id, username, first_name, last_name, email, status, created_at
     FROM users 
     WHERE role = 'user'
     ORDER BY created_at DESC
     LIMIT 10"
);

$recentPayments = $db->fetchAll(
    "SELECT p.*, l.loan_number, u.first_name, u.last_name
     FROM payments p
     JOIN loans l ON p.loan_id = l.id
     JOIN users u ON p.user_id = u.id
     WHERE p.payment_status = 'completed'
     ORDER BY p.payment_date DESC
     LIMIT 10"
);

// Get monthly statistics for charts
$monthlyStats = $db->fetchAll(
    "SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as loan_count,
        SUM(amount) as loan_amount
     FROM loans 
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
     ORDER BY month"
);

$paymentStats = $db->fetchAll(
    "SELECT 
        DATE_FORMAT(payment_date, '%Y-%m') as month,
        COUNT(*) as payment_count,
        SUM(amount) as payment_amount
     FROM payments 
     WHERE payment_status = 'completed' AND payment_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
     GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
     ORDER BY month"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger fixed-top">
        <div class="container-fluid">
            <button class="navbar-toggler me-2" type="button" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-shield-alt me-2"></i>Admin Panel
            </a>
            <div class="ms-auto">
                <a href="../dashboard/" class="btn btn-outline-light me-2">
                    <i class="fas fa-user me-1"></i>User Dashboard
                </a>
                <a href="../auth/logout.php" class="btn btn-outline-light">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header bg-danger text-white">
            <h5><i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link active" href="index.php">
                        <i class="fas fa-home me-2"></i>Overview
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="users.php">
                        <i class="fas fa-users me-2"></i>Users
                        <span class="badge bg-primary ms-auto"><?= $systemStats['total_users'] ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>Loans
                        <span class="badge bg-warning ms-auto"><?= $systemStats['pending_loans'] ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loan-types.php">
                        <i class="fas fa-tags me-2"></i>Loan Types
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="reports.php">
                        <i class="fas fa-chart-bar me-2"></i>Reports
                    </a>
                </li>
                
                <li class="nav-divider"></li>
                <li class="nav-header">System</li>
                
                <li class="nav-item">
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cogs me-2"></i>Settings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="audit-logs.php">
                        <i class="fas fa-history me-2"></i>Audit Logs
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <!-- Welcome Section -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="welcome-card bg-danger animate__animated animate__fadeInDown">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="welcome-title">
                                    <i class="fas fa-shield-alt me-2"></i>
                                    Admin Dashboard
                                </h2>
                                <p class="welcome-text">System overview and management controls</p>
                            </div>
                            <div class="col-md-4 text-md-end">
                                <div class="text-white">
                                    <div class="fs-5">Welcome back, <?= htmlspecialchars($_SESSION['first_name']) ?>!</div>
                                    <small><?= date('l, F j, Y') ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Key Metrics -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-primary animate__animated animate__fadeInUp">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= number_format($systemStats['total_users']) ?></h3>
                            <p class="stat-label">Total Users</p>
                            <small class="text-muted"><?= $systemStats['active_users'] ?> active</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-warning animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= number_format($systemStats['pending_loans']) ?></h3>
                            <p class="stat-label">Pending Loans</p>
                            <small class="text-muted">Require approval</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-success animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="stat-icon">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number" style="font-size: 1.5rem;"><?= formatCurrency($systemStats['total_disbursed']) ?></h3>
                            <p class="stat-label">Total Disbursed</p>
                            <small class="text-muted"><?= $systemStats['total_loans'] ?> loans</small>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-info animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="stat-icon">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number" style="font-size: 1.5rem;"><?= formatCurrency($systemStats['total_collected']) ?></h3>
                            <p class="stat-label">Total Collected</p>
                            <small class="text-muted"><?= $systemStats['total_payments'] ?> payments</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="row mb-4">
                <div class="col-lg-8">
                    <div class="card animate__animated animate__fadeInLeft">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-chart-line me-2"></i>Loan & Payment Trends
                            </h5>
                        </div>
                        <div class="card-body">
                            <canvas id="trendsChart" height="300"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card animate__animated animate__fadeInRight">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-chart-pie me-2"></i>Loan Status Distribution
                            </h5>
                        </div>
                        <div class="card-body">
                            <canvas id="statusChart" height="300"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Activity Tables -->
            <div class="row">
                <div class="col-lg-6">
                    <div class="card animate__animated animate__fadeInLeft animate__delay-1s">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-file-alt me-2"></i>Recent Loan Applications
                            </h5>
                            <a href="loans.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover table-sm">
                                    <thead>
                                        <tr>
                                            <th>Applicant</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($recentLoans, 0, 5) as $loan): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($loan['first_name'] . ' ' . $loan['last_name']) ?>&size=32" 
                                                             class="rounded-circle me-2" width="32" height="32">
                                                        <div>
                                                            <div class="fw-bold"><?= htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']) ?></div>
                                                            <small class="text-muted"><?= htmlspecialchars($loan['email']) ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?= formatCurrency($loan['amount']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= 
                                                        $loan['status'] === 'approved' || $loan['status'] === 'active' ? 'success' :
                                                        ($loan['status'] === 'pending' ? 'warning' :
                                                        ($loan['status'] === 'completed' ? 'info' : 'danger'))
                                                    ?>">
                                                        <?= ucfirst($loan['status']) ?>
                                                    </span>
                                                </td>
                                                <td><?= date('M j', strtotime($loan['created_at'])) ?></td>
                                                <td>
                                                    <a href="loan-details.php?id=<?= $loan['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card animate__animated animate__fadeInRight animate__delay-1s">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-credit-card me-2"></i>Recent Payments
                            </h5>
                            <a href="payments.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover table-sm">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Amount</th>
                                            <th>Loan#</th>
                                            <th>Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($recentPayments, 0, 5) as $payment): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($payment['first_name'] . ' ' . $payment['last_name']) ?>&size=24" 
                                                             class="rounded-circle me-2" width="24" height="24">
                                                        <small><?= htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']) ?></small>
                                                    </div>
                                                </td>
                                                <td class="text-success fw-bold"><?= formatCurrency($payment['amount']) ?></td>
                                                <td><small class="text-muted"><?= htmlspecialchars($payment['loan_number']) ?></small></td>
                                                <td><?= date('M j', strtotime($payment['payment_date'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-bolt me-2"></i>Quick Actions
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-3 col-md-6 text-center mb-3">
                                    <a href="loans.php?status=pending" class="btn btn-warning btn-lg w-100">
                                        <i class="fas fa-clock fa-2x mb-2"></i>
                                        <div>Review Pending Loans</div>
                                        <small><?= $systemStats['pending_loans'] ?> waiting</small>
                                    </a>
                                </div>
                                <div class="col-lg-3 col-md-6 text-center mb-3">
                                    <a href="users.php" class="btn btn-primary btn-lg w-100">
                                        <i class="fas fa-users fa-2x mb-2"></i>
                                        <div>Manage Users</div>
                                        <small><?= $systemStats['total_users'] ?> registered</small>
                                    </a>
                                </div>
                                <div class="col-lg-3 col-md-6 text-center mb-3">
                                    <a href="reports.php" class="btn btn-info btn-lg w-100">
                                        <i class="fas fa-chart-bar fa-2x mb-2"></i>
                                        <div>Generate Reports</div>
                                        <small>Analytics & insights</small>
                                    </a>
                                </div>
                                <div class="col-lg-3 col-md-6 text-center mb-3">
                                    <a href="settings.php" class="btn btn-secondary btn-lg w-100">
                                        <i class="fas fa-cogs fa-2x mb-2"></i>
                                        <div>System Settings</div>
                                        <small>Configure system</small>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Initialize charts
        document.addEventListener('DOMContentLoaded', function() {
            initializeTrendsChart();
            initializeStatusChart();
        });

        function initializeTrendsChart() {
            const ctx = document.getElementById('trendsChart').getContext('2d');
            
            const monthlyData = <?= json_encode($monthlyStats) ?>;
            const paymentData = <?= json_encode($paymentStats) ?>;
            
            const labels = [];
            const loanAmounts = [];
            const paymentAmounts = [];
            
            // Prepare data for last 6 months
            for (let i = 5; i >= 0; i--) {
                const date = new Date();
                date.setMonth(date.getMonth() - i);
                const monthKey = date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0');
                
                labels.push(date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' }));
                
                const loanMonth = monthlyData.find(m => m.month === monthKey);
                const paymentMonth = paymentData.find(m => m.month === monthKey);
                
                loanAmounts.push(loanMonth ? parseFloat(loanMonth.loan_amount) : 0);
                paymentAmounts.push(paymentMonth ? parseFloat(paymentMonth.payment_amount) : 0);
            }

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Loans Disbursed',
                            data: loanAmounts,
                            borderColor: '#e74c3c',
                            backgroundColor: 'rgba(231, 76, 60, 0.1)',
                            tension: 0.4,
                            fill: true
                        },
                        {
                            label: 'Payments Collected',
                            data: paymentAmounts,
                            borderColor: '#27ae60',
                            backgroundColor: 'rgba(39, 174, 96, 0.1)',
                            tension: 0.4,
                            fill: true
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '₦' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }

        function initializeStatusChart() {
            const ctx = document.getElementById('statusChart').getContext('2d');
            
            const data = {
                labels: ['Pending', 'Active', 'Completed', 'Rejected'],
                datasets: [{
                    data: [
                        <?= $systemStats['pending_loans'] ?>,
                        <?= $systemStats['active_loans'] ?>,
                        <?= $systemStats['completed_loans'] ?>,
                        <?= $systemStats['total_loans'] - $systemStats['pending_loans'] - $systemStats['active_loans'] - $systemStats['completed_loans'] ?>
                    ],
                    backgroundColor: [
                        '#f39c12',
                        '#27ae60',
                        '#3498db',
                        '#e74c3c'
                    ]
                }]
            };

            new Chart(ctx, {
                type: 'doughnut',
                data: data,
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }

        // Auto-refresh data every 5 minutes
        setInterval(function() {
            location.reload();
        }, 300000);
    </script>
</body>
</html>