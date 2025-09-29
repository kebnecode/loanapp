<?php
require_once '../config/config.php';
requireAdmin();

$db = getDB();
$errors = [];
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_status') {
            $loanId = intval($_POST['loan_id'] ?? 0);
            $status = sanitizeInput($_POST['status'] ?? '');
            $reason = sanitizeInput($_POST['reason'] ?? '');
            
            if ($loanId && in_array($status, ['approved', 'rejected', 'active', 'completed', 'defaulted'])) {
                try {
                    $db->beginTransaction();
                    
                    $loan = $db->fetchRow(
                        "SELECT l.*, u.email, u.first_name, u.last_name 
                         FROM loans l JOIN users u ON l.user_id = u.id WHERE l.id = ?",
                        [$loanId]
                    );
                    
                    if ($loan) {
                        $db->update(
                            "UPDATE loans SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?",
                            [$status, $reason, $loanId]
                        );
                        
                        if ($status === 'approved') {
                            $db->update(
                                "UPDATE loans SET 
                                 approved_date = NOW(),
                                 balance_remaining = amount + interest_amount,
                                 next_payment_date = DATE_ADD(CURDATE(), INTERVAL 1 MONTH)
                                 WHERE id = ?",
                                [$loanId]
                            );
                        }
                        
                        $notificationMessage = match($status) {
                            'approved' => 'Your loan application has been approved!',
                            'rejected' => 'Your loan application has been rejected. ' . ($reason ? "Reason: {$reason}" : ''),
                            default => "Your loan status has been updated to {$status}."
                        };
                        
                        $db->insert(
                            "INSERT INTO notifications (user_id, title, message, type, related_loan_id) 
                             VALUES (?, ?, ?, ?, ?)",
                            [
                                $loan['user_id'],
                                'Loan Status Update',
                                $notificationMessage,
                                $status === 'approved' ? 'success' : ($status === 'rejected' ? 'warning' : 'info'),
                                $loanId
                            ]
                        );
                        
                        $db->commit();
                        logActivity("Admin updated loan #{$loanId} status to {$status}");
                        $success = "Loan status updated successfully!";
                    }
                } catch (Exception $e) {
                    $db->rollback();
                    $errors[] = 'Failed to update loan status.';
                }
            }
        }
    }
}

// Get filters and pagination
$search = sanitizeInput($_GET['search'] ?? '');
$statusFilter = sanitizeInput($_GET['status'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

$whereClause = "WHERE 1=1";
$params = [];

if ($search) {
    $whereClause .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR l.loan_number LIKE ?)";
    $searchTerm = "%{$search}%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
}

if ($statusFilter) {
    $whereClause .= " AND l.status = ?";
    $params[] = $statusFilter;
}

$totalCount = $db->fetchRow(
    "SELECT COUNT(*) as count FROM loans l JOIN users u ON l.user_id = u.id {$whereClause}",
    $params
)['count'];

$totalPages = ceil($totalCount / $limit);

$loans = $db->fetchAll(
    "SELECT l.*, u.first_name, u.last_name, u.email,
     COALESCE(SUM(CASE WHEN p.payment_status = 'completed' THEN p.amount ELSE 0 END), 0) as total_paid
     FROM loans l 
     JOIN users u ON l.user_id = u.id
     LEFT JOIN payments p ON l.id = p.loan_id
     {$whereClause}
     GROUP BY l.id
     ORDER BY l.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

$stats = $db->fetchRow(
    "SELECT 
     COUNT(*) as total_loans,
     COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_loans,
     COUNT(CASE WHEN status = 'active' THEN 1 END) as active_loans,
     COALESCE(SUM(CASE WHEN status IN ('approved', 'active', 'completed') THEN amount ELSE 0 END), 0) as total_disbursed
     FROM loans"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Management - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .admin-navbar { background: linear-gradient(135deg, #dc3545, #c82333); }
        .admin-sidebar { background: #fff; min-height: 100vh; box-shadow: 2px 0 4px rgba(0,0,0,0.1); }
        .admin-content { margin-left: 250px; padding: 20px; padding-top: 80px; }
        .stat-card { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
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
                <a href="../dashboard/" class="btn btn-outline-light me-2">
                    <i class="fas fa-user me-1"></i>Dashboard
                </a>
                <a href="../auth/logout.php" class="btn btn-outline-light">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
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
                    <a class="nav-link text-dark active" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->
    <div class="admin-content">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $error): ?>
                    <div><?= $error ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-warning border-4">
                    <div class="card-body">
                        <h5 class="text-warning"><?= number_format($stats['pending_loans']) ?></h5>
                        <p class="text-muted mb-0">Pending Review</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-success border-4">
                    <div class="card-body">
                        <h5 class="text-success"><?= number_format($stats['active_loans']) ?></h5>
                        <p class="text-muted mb-0">Active Loans</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card stat-card border-start border-primary border-4">
                    <div class="card-body">
                        <h5 class="text-primary"><?= formatCurrency($stats['total_disbursed']) ?></h5>
                        <p class="text-muted mb-0">Total Disbursed</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Loans Table -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-money-bill-wave me-2"></i>Loan Management</h5>
            </div>
            
            <!-- Filters -->
            <div class="card-body border-bottom">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <input type="text" class="form-control" name="search" placeholder="Search..." 
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-3">
                        <select class="form-select" name="status">
                            <option value="">All Status</option>
                            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                    </div>
                </form>
            </div>
            
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Loan #</th>
                            <th>Borrower</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($loans)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-4">No loans found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($loans as $loan): ?>
                                <tr>
                                    <td><?= htmlspecialchars($loan['loan_number']) ?></td>
                                    <td><?= htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']) ?></td>
                                    <td><?= formatCurrency($loan['amount']) ?></td>
                                    <td>
                                        <span class="badge bg-<?= match($loan['status']) {
                                            'pending' => 'warning',
                                            'approved' => 'info',
                                            'active' => 'success',
                                            'completed' => 'primary',
                                            'rejected' => 'danger',
                                            default => 'secondary'
                                        } ?>">
                                            <?= ucfirst($loan['status']) ?>
                                        </span>
                                    </td>
                                    <td><?= date('M j, Y', strtotime($loan['created_at'])) ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <a href="loan-details.php?id=<?= $loan['id'] ?>" class="btn btn-outline-primary">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($loan['status'] === 'pending'): ?>
                                                <button class="btn btn-outline-success" onclick="updateStatus(<?= $loan['id'] ?>, 'approved')">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button class="btn btn-outline-danger" onclick="updateStatus(<?= $loan['id'] ?>, 'rejected')">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-outline-secondary" onclick="updateStatus(<?= $loan['id'] ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Status Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Update Loan Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="loan_id" id="statusLoanId">
                        
                        <div class="mb-3">
                            <select class="form-select" name="status" required>
                                <option value="">Select Status</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                                <option value="active">Active</option>
                                <option value="completed">Completed</option>
                                <option value="defaulted">Defaulted</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <textarea class="form-control" name="reason" rows="3" 
                                      placeholder="Reason/Notes (Optional)"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });

        function updateStatus(loanId, status = '') {
            document.getElementById('statusLoanId').value = loanId;
            if (status) {
                document.querySelector('select[name="status"]').value = status;
            }
            new bootstrap.Modal(document.getElementById('statusModal')).show();
        }
    </script>
</body>
</html>