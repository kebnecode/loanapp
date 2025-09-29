<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Get user statistics
$userStats = [
    'total_loans' => 0,
    'active_loans' => 0,
    'completed_loans' => 0,
    'total_borrowed' => 0,
    'total_paid' => 0,
    'pending_amount' => 0
];

// Get loan statistics
$loanStats = $db->fetchRow(
    "SELECT 
        COUNT(*) as total_loans,
        COUNT(CASE WHEN status IN ('active', 'approved') THEN 1 END) as active_loans,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_loans,
        COALESCE(SUM(amount), 0) as total_borrowed,
        COALESCE(SUM(CASE WHEN status = 'active' THEN balance_remaining ELSE 0 END), 0) as pending_amount
     FROM loans WHERE user_id = ?",
    [$userId]
);

if ($loanStats) {
    $userStats = array_merge($userStats, $loanStats);
}

// Get total payments made
$paymentStats = $db->fetchRow(
    "SELECT COALESCE(SUM(amount), 0) as total_paid 
     FROM payments 
     WHERE user_id = ? AND payment_status = 'completed'",
    [$userId]
);

if ($paymentStats) {
    $userStats['total_paid'] = $paymentStats['total_paid'];
}

// Get recent loans
$recentLoans = $db->fetchAll(
    "SELECT id, loan_number, amount, status, created_at, next_payment_date, monthly_payment
     FROM loans 
     WHERE user_id = ? 
     ORDER BY created_at DESC 
     LIMIT 5",
    [$userId]
);

// Get recent payments
$recentPayments = $db->fetchAll(
    "SELECT p.amount, p.payment_date, p.payment_status, l.loan_number
     FROM payments p
     JOIN loans l ON p.loan_id = l.id
     WHERE p.user_id = ?
     ORDER BY p.payment_date DESC
     LIMIT 5",
    [$userId]
);

// Get notifications
$notifications = $db->fetchAll(
    "SELECT id, title, message, type, is_read, created_at
     FROM notifications 
     WHERE user_id = ? 
     ORDER BY created_at DESC 
     LIMIT 10",
    [$userId]
);

$unreadCount = count(array_filter($notifications, function($n) { return !$n['is_read']; }));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <!-- Sidebar Toggle -->
            <button class="navbar-toggler me-2" type="button" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            
            <!-- Brand -->
            <a class="navbar-brand" href="#">
                <i class="fas fa-coins me-2"></i><?= APP_NAME ?>
            </a>
            
            <!-- Mobile Toggle -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <!-- Navigation Items -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <!-- Notifications -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle position-relative" href="#" id="notificationsDropdown" 
                           role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-bell"></i>
                            <?php if ($unreadCount > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    <?= $unreadCount ?><span class="visually-hidden">unread messages</span>
                                </span>
                            <?php endif; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown">
                            <li class="dropdown-header d-flex justify-content-between align-items-center">
                                <span>Notifications</span>
                                <small><?= $unreadCount ?> unread</small>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <?php if (empty($notifications)): ?>
                                <li class="px-3 py-2 text-muted text-center">No notifications</li>
                            <?php else: ?>
                                <?php foreach (array_slice($notifications, 0, 5) as $notification): ?>
                                    <li>
                                        <a class="dropdown-item notification-item <?= $notification['is_read'] ? '' : 'unread' ?>" 
                                           href="#" onclick="markNotificationRead(<?= $notification['id'] ?>)">
                                            <div class="d-flex align-items-start">
                                                <div class="notification-icon me-2">
                                                    <i class="fas fa-<?= 
                                                        $notification['type'] === 'success' ? 'check-circle text-success' :
                                                        ($notification['type'] === 'warning' ? 'exclamation-triangle text-warning' :
                                                        ($notification['type'] === 'error' ? 'times-circle text-danger' : 'info-circle text-info'))
                                                    ?>"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-1"><?= htmlspecialchars($notification['title']) ?></h6>
                                                    <p class="mb-1 small text-muted"><?= htmlspecialchars($notification['message']) ?></p>
                                                    <small class="text-muted"><?= date('M j, H:i', strtotime($notification['created_at'])) ?></small>
                                                </div>
                                            </div>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li class="text-center">
                                    <a class="dropdown-item" href="notifications.php">View all notifications</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    
                    <!-- User Menu -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" 
                           role="button" data-bs-toggle="dropdown">
                            <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?>&background=random" 
                                 class="rounded-circle me-2" width="32" height="32">
                            <span class="d-none d-md-inline"><?= htmlspecialchars($_SESSION['first_name']) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li class="dropdown-header">
                                <div class="text-center">
                                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?>&background=random&size=60" 
                                         class="rounded-circle mb-2" width="60" height="60">
                                    <div class="fw-bold"><?= htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?></div>
                                    <small class="text-muted"><?= htmlspecialchars($_SESSION['email']) ?></small>
                                </div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i>Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-tachometer-alt me-2"></i>Dashboard</h5>
        </div>
        
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link active" href="index.php">
                        <i class="fas fa-home me-2"></i>Overview
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
                        <span class="badge bg-primary ms-auto"><?= $userStats['total_loans'] ?></span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="apply-loan.php">
                        <i class="fas fa-plus-circle me-2"></i>Apply for Loan
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="documents.php">
                        <i class="fas fa-file-alt me-2"></i>Documents
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="calculator.php">
                        <i class="fas fa-calculator me-2"></i>Loan Calculator
                    </a>
                </li>
                
                <li class="nav-divider"></li>
                <li class="nav-header">Account</li>
                
                <li class="nav-item">
                    <a class="nav-link" href="profile.php">
                        <i class="fas fa-user me-2"></i>Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="support.php">
                        <i class="fas fa-life-ring me-2"></i>Support
                    </a>
                </li>
                
                <?php if (isAdmin()): ?>
                    <li class="nav-divider"></li>
                    <li class="nav-header">Administration</li>
                    
                    <li class="nav-item">
                        <a class="nav-link" href="../admin/">
                            <i class="fas fa-shield-alt me-2"></i>Admin Panel
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <!-- Welcome Section -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="welcome-card animate__animated animate__fadeInDown">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <h2 class="welcome-title">Welcome back, <?= htmlspecialchars($_SESSION['first_name']) ?>! 👋</h2>
                                <p class="welcome-text">Here's an overview of your financial journey with us.</p>
                            </div>
                            <div class="col-md-4 text-md-end">
                                <a href="apply-loan.php" class="btn btn-primary btn-lg">
                                    <i class="fas fa-plus-circle me-2"></i>Apply for Loan
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-primary animate__animated animate__fadeInUp">
                        <div class="stat-icon">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= $userStats['total_loans'] ?></h3>
                            <p class="stat-label">Total Loans</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-success animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="stat-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= formatCurrency($userStats['total_borrowed']) ?></h3>
                            <p class="stat-label">Total Borrowed</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-info animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="stat-icon">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= formatCurrency($userStats['total_paid']) ?></h3>
                            <p class="stat-label">Total Paid</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="stat-card stat-card-warning animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <h3 class="stat-number"><?= formatCurrency($userStats['pending_amount']) ?></h3>
                            <p class="stat-label">Pending Balance</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="row">
                <div class="col-lg-8 mb-4">
                    <div class="card h-100 animate__animated animate__fadeInLeft">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-money-bill-wave me-2"></i>Recent Loans
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($recentLoans)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                    <h6 class="text-muted">No loans yet</h6>
                                    <p class="text-muted">Apply for your first loan to get started</p>
                                    <a href="apply-loan.php" class="btn btn-primary">Apply Now</a>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Loan Number</th>
                                                <th>Amount</th>
                                                <th>Status</th>
                                                <th>Next Payment</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recentLoans as $loan): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= htmlspecialchars($loan['loan_number']) ?></strong>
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
                                                    <td>
                                                        <?php if ($loan['next_payment_date']): ?>
                                                            <?= date('M j, Y', strtotime($loan['next_payment_date'])) ?>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <a href="loan-details.php?id=<?= $loan['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <?php if ($loan['status'] === 'active' && $loan['monthly_payment'] > 0): ?>
                                                            <a href="make-payment.php?loan_id=<?= $loan['id'] ?>" class="btn btn-sm btn-success ms-1">
                                                                <i class="fas fa-credit-card"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="text-end">
                                    <a href="loans.php" class="btn btn-outline-primary">View All Loans</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4 mb-4">
                    <div class="card h-100 animate__animated animate__fadeInRight">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-credit-card me-2"></i>Recent Payments
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($recentPayments)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                                    <h6 class="text-muted">No payments yet</h6>
                                    <p class="text-muted small">Payment history will appear here</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recentPayments as $payment): ?>
                                    <div class="payment-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-1"><?= formatCurrency($payment['amount']) ?></h6>
                                                <small class="text-muted"><?= htmlspecialchars($payment['loan_number']) ?></small>
                                            </div>
                                            <div class="text-end">
                                                <span class="badge bg-<?= $payment['payment_status'] === 'completed' ? 'success' : ($payment['payment_status'] === 'pending' ? 'warning' : 'danger') ?>">
                                                    <?= ucfirst($payment['payment_status']) ?>
                                                </span>
                                                <div class="small text-muted"><?= date('M j', strtotime($payment['payment_date'])) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <div class="text-end mt-3">
                                    <a href="payments.php" class="btn btn-outline-primary btn-sm">View All</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        function markNotificationRead(notificationId) {
            fetch('ajax/mark-notification-read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ notification_id: notificationId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update UI
                    location.reload();
                }
            })
            .catch(error => console.error('Error:', error));
        }
    </script>
</body>
</html>