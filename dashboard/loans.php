<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Get filter parameters
$status = sanitizeInput($_GET['status'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$whereClause = "WHERE l.user_id = ?";
$params = [$userId];

if (!empty($status)) {
    $whereClause .= " AND l.status = ?";
    $params[] = $status;
}

// Get total count
$totalCount = $db->fetchRow(
    "SELECT COUNT(*) as count FROM loans l $whereClause",
    $params
)['count'];

// Get loans with pagination
$loans = $db->fetchAll(
    "SELECT l.*, lt.name as loan_type_name, lt.interest_rate as type_interest_rate
     FROM loans l 
     JOIN loan_types lt ON l.loan_type_id = lt.id 
     $whereClause 
     ORDER BY l.created_at DESC 
     LIMIT $limit OFFSET $offset",
    $params
);

// Calculate pagination
$totalPages = ceil($totalCount / $limit);

// Get loan statistics
$stats = $db->fetchRow(
    "SELECT 
        COUNT(*) as total_loans,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_loans,
        COUNT(CASE WHEN status IN ('approved', 'active') THEN 1 END) as active_loans,
        COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_loans,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_loans,
        COALESCE(SUM(CASE WHEN status IN ('approved', 'active') THEN balance_remaining ELSE 0 END), 0) as total_outstanding
     FROM loans 
     WHERE user_id = ?",
    [$userId]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Loans - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <button class="navbar-toggler me-2" type="button" id="sidebarToggle">
                <i class="fas fa-bars"></i>
            </button>
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-coins me-2"></i><?= APP_NAME ?>
            </a>
            <div class="ms-auto">
                <a href="apply-loan.php" class="btn btn-success me-2">
                    <i class="fas fa-plus-circle me-1"></i>Apply for Loan
                </a>
                <a href="index.php" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-money-bill-wave me-2"></i>My Loans</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        <i class="fas fa-home me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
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
                    <a class="nav-link" href="calculator.php">
                        <i class="fas fa-calculator me-2"></i>Calculator
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <!-- Page Header -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2><i class="fas fa-money-bill-wave me-2"></i>My Loans</h2>
                            <p class="text-muted">Manage and track your loan applications</p>
                        </div>
                        <a href="apply-loan.php" class="btn btn-primary">
                            <i class="fas fa-plus-circle me-2"></i>Apply for New Loan
                        </a>
                    </div>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-info animate__animated animate__fadeInUp">
                        <div class="stat-content text-center">
                            <h4 class="stat-number"><?= $stats['total_loans'] ?></h4>
                            <p class="stat-label">Total Loans</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-warning animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="stat-content text-center">
                            <h4 class="stat-number"><?= $stats['pending_loans'] ?></h4>
                            <p class="stat-label">Pending</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-success animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="stat-content text-center">
                            <h4 class="stat-number"><?= $stats['active_loans'] ?></h4>
                            <p class="stat-label">Active</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-primary animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="stat-content text-center">
                            <h4 class="stat-number"><?= $stats['completed_loans'] ?></h4>
                            <p class="stat-label">Completed</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-danger animate__animated animate__fadeInUp animate__delay-4s">
                        <div class="stat-content text-center">
                            <h4 class="stat-number"><?= $stats['rejected_loans'] ?></h4>
                            <p class="stat-label">Rejected</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-4 col-6 mb-3">
                    <div class="stat-card stat-card-warning animate__animated animate__fadeInUp animate__delay-5s">
                        <div class="stat-content text-center">
                            <h4 class="stat-number text-truncate" style="font-size: 1.2rem;"><?= formatCurrency($stats['total_outstanding']) ?></h4>
                            <p class="stat-label">Outstanding</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters and Search -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <div class="btn-group" role="group">
                        <a href="loans.php" class="btn <?= empty($status) ? 'btn-primary' : 'btn-outline-primary' ?>">All</a>
                        <a href="loans.php?status=pending" class="btn <?= $status === 'pending' ? 'btn-warning' : 'btn-outline-warning' ?>">Pending</a>
                        <a href="loans.php?status=approved" class="btn <?= $status === 'approved' ? 'btn-info' : 'btn-outline-info' ?>">Approved</a>
                        <a href="loans.php?status=active" class="btn <?= $status === 'active' ? 'btn-success' : 'btn-outline-success' ?>">Active</a>
                        <a href="loans.php?status=completed" class="btn <?= $status === 'completed' ? 'btn-primary' : 'btn-outline-primary' ?>">Completed</a>
                        <a href="loans.php?status=rejected" class="btn <?= $status === 'rejected' ? 'btn-danger' : 'btn-outline-danger' ?>">Rejected</a>
                    </div>
                </div>
                <div class="col-md-6 text-end">
                    <span class="text-muted">Showing <?= count($loans) ?> of <?= $totalCount ?> loans</span>
                </div>
            </div>

            <!-- Loans List -->
            <div class="card animate__animated animate__fadeInUp">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-list me-2"></i>Loan History
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($loans)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">No loans found</h5>
                            <p class="text-muted">
                                <?php if (empty($status)): ?>
                                    You haven't applied for any loans yet.
                                <?php else: ?>
                                    No loans found with status "<?= ucfirst($status) ?>".
                                <?php endif; ?>
                            </p>
                            <a href="apply-loan.php" class="btn btn-primary">
                                <i class="fas fa-plus-circle me-2"></i>Apply for Your First Loan
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Loan Number</th>
                                        <th>Type</th>
                                        <th>Amount</th>
                                        <th>Duration</th>
                                        <th>Monthly Payment</th>
                                        <th>Status</th>
                                        <th>Applied Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($loans as $loan): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($loan['loan_number']) ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-dark">
                                                    <?= htmlspecialchars($loan['loan_type_name']) ?>
                                                </span>
                                            </td>
                                            <td><strong><?= formatCurrency($loan['amount']) ?></strong></td>
                                            <td><?= $loan['duration_months'] ?> months</td>
                                            <td><?= formatCurrency($loan['monthly_payment']) ?></td>
                                            <td>
                                                <span class="badge bg-<?= 
                                                    $loan['status'] === 'approved' || $loan['status'] === 'active' ? 'success' :
                                                    ($loan['status'] === 'pending' ? 'warning' :
                                                    ($loan['status'] === 'completed' ? 'info' : 'danger'))
                                                ?>">
                                                    <?= ucfirst($loan['status']) ?>
                                                </span>
                                            </td>
                                            <td><?= date('M j, Y', strtotime($loan['created_at'])) ?></td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="loan-details.php?id=<?= $loan['id'] ?>" 
                                                       class="btn btn-outline-primary" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($loan['status'] === 'active'): ?>
                                                        <a href="make-payment.php?loan_id=<?= $loan['id'] ?>" 
                                                           class="btn btn-success" title="Make Payment">
                                                            <i class="fas fa-credit-card"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if ($loan['status'] === 'pending'): ?>
                                                        <button class="btn btn-outline-danger" 
                                                                onclick="cancelLoan(<?= $loan['id'] ?>)" title="Cancel Application">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <nav class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page - 1 ?><?= $status ? '&status=' . $status : '' ?>">
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                            <a class="page-link" href="?page=<?= $i ?><?= $status ? '&status=' . $status : '' ?>">
                                                <?= $i ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page + 1 ?><?= $status ? '&status=' . $status : '' ?>">
                                                <i class="fas fa-chevron-right"></i>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        function cancelLoan(loanId) {
            if (confirm('Are you sure you want to cancel this loan application? This action cannot be undone.')) {
                fetch('ajax/cancel-loan.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ loan_id: loanId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        dashboard.showToast('Loan application cancelled successfully', 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        dashboard.showToast(data.message || 'Failed to cancel loan application', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    dashboard.showToast('An error occurred. Please try again.', 'error');
                });
            }
        }

        // Initialize tooltips
        document.addEventListener('DOMContentLoaded', function() {
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[title]'));
            tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        });
    </script>
</body>
</html>