<?php
require_once '../config/config.php';

// Ensure user is admin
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
            $userId = intval($_POST['user_id'] ?? 0);
            $status = sanitizeInput($_POST['status'] ?? '');
            
            if ($userId && in_array($status, ['active', 'suspended', 'inactive'])) {
                try {
                    $updated = $db->update(
                        "UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?",
                        [$status, $userId]
                    );
                    
                    if ($updated) {
                        logActivity("Admin updated user #{$userId} status to {$status}");
                        $success = 'User status updated successfully!';
                    }
                } catch (Exception $e) {
                    $errors[] = 'Failed to update user status.';
                }
            }
        } elseif ($action === 'delete_user') {
            $userId = intval($_POST['user_id'] ?? 0);
            
            if ($userId && $userId != $_SESSION['user_id']) {
                try {
                    $db->beginTransaction();
                    
                    // Check for active loans
                    $activeLoans = $db->fetchRow(
                        "SELECT COUNT(*) as count FROM loans WHERE user_id = ? AND status IN ('pending', 'approved', 'active')",
                        [$userId]
                    );
                    
                    if ($activeLoans['count'] > 0) {
                        $errors[] = 'Cannot delete user with active loans.';
                    } else {
                        // Delete related records first
                        $db->execute("DELETE FROM notifications WHERE user_id = ?", [$userId]);
                        $db->execute("DELETE FROM audit_logs WHERE user_id = ?", [$userId]);
                        $db->execute("DELETE FROM payments WHERE user_id = ?", [$userId]);
                        $db->execute("DELETE FROM loans WHERE user_id = ?", [$userId]);
                        $db->execute("DELETE FROM users WHERE id = ?", [$userId]);
                        
                        $db->commit();
                        logActivity("Admin deleted user #{$userId}");
                        $success = 'User deleted successfully!';
                    }
                } catch (Exception $e) {
                    $db->rollback();
                    $errors[] = 'Failed to delete user.';
                }
            }
        }
    }
}

// Get filters
$search = sanitizeInput($_GET['search'] ?? '');
$statusFilter = sanitizeInput($_GET['status'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Build query
$whereClause = "WHERE 1=1";
$params = [];

if ($search) {
    $whereClause .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR username LIKE ?)";
    $searchTerm = "%{$search}%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

if ($statusFilter) {
    $whereClause .= " AND status = ?";
    $params[] = $statusFilter;
}

// Get total count
$totalCount = $db->fetchRow(
    "SELECT COUNT(*) as count FROM users {$whereClause}",
    $params
)['count'];

$totalPages = ceil($totalCount / $limit);

// Get users
$users = $db->fetchAll(
    "SELECT u.*, 
     COUNT(l.id) as total_loans,
     COUNT(CASE WHEN l.status = 'active' THEN 1 END) as active_loans,
     COALESCE(SUM(CASE WHEN l.status = 'completed' THEN l.amount ELSE 0 END), 0) as total_borrowed
     FROM users u
     LEFT JOIN loans l ON u.id = l.user_id
     {$whereClause}
     GROUP BY u.id
     ORDER BY u.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// Get statistics
$stats = $db->fetchRow(
    "SELECT 
     COUNT(*) as total_users,
     COUNT(CASE WHEN status = 'active' THEN 1 END) as active_users,
     COUNT(CASE WHEN status = 'suspended' THEN 1 END) as suspended_users,
     COUNT(CASE WHEN DATE(created_at) = CURDATE() THEN 1 END) as new_today
     FROM users"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --admin-primary: #dc3545;
            --admin-secondary: #6c757d;
        }
        
        body {
            background-color: #f8f9fa;
        }
        
        .admin-navbar {
            background: linear-gradient(135deg, var(--admin-primary), #c82333);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .admin-sidebar {
            background: #fff;
            min-height: 100vh;
            box-shadow: 2px 0 4px rgba(0,0,0,0.1);
        }
        
        .admin-content {
            margin-left: 250px;
            padding: 20px;
            padding-top: 80px;
        }
        
        .stat-card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
        }
        
        .status-badge {
            font-size: 0.875em;
        }
        
        @media (max-width: 768px) {
            .admin-content {
                margin-left: 0;
            }
            
            .admin-sidebar {
                position: fixed;
                left: -250px;
                transition: left 0.3s;
                z-index: 1000;
            }
            
            .admin-sidebar.show {
                left: 0;
            }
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
                    <i class="fas fa-user me-1"></i>User Dashboard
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
            <h6 class="text-muted mb-3">MAIN NAVIGATION</h6>
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link text-dark" href="index.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark active" href="users.php">
                        <i class="fas fa-users me-2"></i>Users
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="reports.php">
                        <i class="fas fa-chart-bar me-2"></i>Reports
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-dark" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->
    <div class="admin-content">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger animate__animated animate__shakeX">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= $error ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success animate__animated animate__bounceIn">
                <i class="fas fa-check-circle me-2"></i>
                <?= $success ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-primary border-4 animate__animated animate__fadeInUp">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h5 class="card-title text-primary mb-1"><?= number_format($stats['total_users']) ?></h5>
                                <p class="card-text text-muted mb-0">Total Users</p>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-success border-4 animate__animated animate__fadeInUp animate__delay-1s">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h5 class="card-title text-success mb-1"><?= number_format($stats['active_users']) ?></h5>
                                <p class="card-text text-muted mb-0">Active Users</p>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-user-check fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-warning border-4 animate__animated animate__fadeInUp animate__delay-2s">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h5 class="card-title text-warning mb-1"><?= number_format($stats['suspended_users']) ?></h5>
                                <p class="card-text text-muted mb-0">Suspended</p>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-user-times fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stat-card border-start border-info border-4 animate__animated animate__fadeInUp animate__delay-3s">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <h5 class="card-title text-info mb-1"><?= number_format($stats['new_today']) ?></h5>
                                <p class="card-text text-muted mb-0">New Today</p>
                            </div>
                            <div class="text-info">
                                <i class="fas fa-user-plus fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Users Management -->
        <div class="card animate__animated animate__fadeInUp">
            <div class="card-header">
                <div class="row align-items-center">
                    <div class="col">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-users me-2"></i>User Management
                        </h5>
                    </div>
                    <div class="col-auto">
                        <a href="add-user.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus me-1"></i>Add User
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Filters -->
            <div class="card-body border-bottom">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <input type="text" class="form-control" name="search" placeholder="Search users..." 
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-3">
                        <select class="form-select" name="status">
                            <option value="">All Status</option>
                            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                            <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-outline-primary w-100">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                    </div>
                    <div class="col-md-2">
                        <a href="users.php" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-times me-1"></i>Clear
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Users Table -->
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>User</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th>Loans</th>
                                <th>Total Borrowed</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No users found</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['first_name'] . ' ' . $user['last_name']) ?>&size=40&background=3498db&color=fff" 
                                                     class="rounded-circle user-avatar me-3">
                                                <div>
                                                    <div class="fw-bold"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></div>
                                                    <small class="text-muted">@<?= htmlspecialchars($user['username']) ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <div><?= htmlspecialchars($user['email']) ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($user['phone']) ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?= $user['status'] === 'active' ? 'success' : ($user['status'] === 'suspended' ? 'warning' : 'secondary') ?> status-badge">
                                                <?= ucfirst($user['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="text-center">
                                                <div class="fw-bold"><?= $user['total_loans'] ?></div>
                                                <small class="text-muted"><?= $user['active_loans'] ?> active</small>
                                            </div>
                                        </td>
                                        <td><?= formatCurrency($user['total_borrowed']) ?></td>
                                        <td>
                                            <div><?= date('M j, Y', strtotime($user['created_at'])) ?></div>
                                            <small class="text-muted"><?= date('g:i A', strtotime($user['created_at'])) ?></small>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="user-details.php?id=<?= $user['id'] ?>" class="btn btn-outline-primary" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <button type="button" class="btn btn-outline-warning" 
                                                        onclick="changeStatus(<?= $user['id'] ?>, '<?= $user['status'] ?>')" title="Change Status">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button type="button" class="btn btn-outline-danger" 
                                                            onclick="deleteUser(<?= $user['id'] ?>, '<?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>')" title="Delete User">
                                                        <i class="fas fa-trash"></i>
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
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="card-footer">
                    <nav aria-label="Users pagination">
                        <ul class="pagination pagination-sm justify-content-center mb-0">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">
                                        <?= $i ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">
                                        <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Change Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Change User Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="statusForm">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="user_id" id="statusUserId">
                        
                        <p>Select new status for the user:</p>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="status" value="active" id="statusActive">
                            <label class="form-check-label" for="statusActive">
                                <i class="fas fa-check-circle text-success me-2"></i>Active
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="status" value="suspended" id="statusSuspended">
                            <label class="form-check-label" for="statusSuspended">
                                <i class="fas fa-pause-circle text-warning me-2"></i>Suspended
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="status" value="inactive" id="statusInactive">
                            <label class="form-check-label" for="statusInactive">
                                <i class="fas fa-times-circle text-secondary me-2"></i>Inactive
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete User Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" id="deleteForm">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" id="deleteUserId">
                        
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Warning!</strong> This action cannot be undone.
                        </div>
                        
                        <p>Are you sure you want to delete user <strong id="deleteUserName"></strong>?</p>
                        <p class="text-muted">This will also delete all associated data including loans, payments, and notifications.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar toggle
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });

        // Change status function
        function changeStatus(userId, currentStatus) {
            document.getElementById('statusUserId').value = userId;
            document.getElementById('status' + currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1)).checked = true;
            new bootstrap.Modal(document.getElementById('statusModal')).show();
        }

        // Delete user function
        function deleteUser(userId, userName) {
            document.getElementById('deleteUserId').value = userId;
            document.getElementById('deleteUserName').textContent = userName;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }

        // Auto-hide alerts
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>