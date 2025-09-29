<?php
require_once '../config/config.php';
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid token']);
        exit;
    }
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'mark_read') {
        $notificationId = intval($_POST['notification_id'] ?? 0);
        
        if ($notificationId) {
            $updated = $db->update(
                "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?",
                [$notificationId, $userId]
            );
            
            echo json_encode(['success' => $updated > 0]);
            exit;
        }
    } elseif ($action === 'mark_all_read') {
        $updated = $db->update(
            "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0",
            [$userId]
        );
        
        echo json_encode(['success' => true, 'updated' => $updated]);
        exit;
    } elseif ($action === 'delete') {
        $notificationId = intval($_POST['notification_id'] ?? 0);
        
        if ($notificationId) {
            $deleted = $db->update(
                "DELETE FROM notifications WHERE id = ? AND user_id = ?",
                [$notificationId, $userId]
            );
            
            echo json_encode(['success' => $deleted > 0]);
            exit;
        }
    }
}

// Get filters
$filter = sanitizeInput($_GET['filter'] ?? 'all');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query conditions
$whereClause = "WHERE user_id = ?";
$params = [$userId];

if ($filter === 'unread') {
    $whereClause .= " AND is_read = 0";
} elseif ($filter === 'important') {
    $whereClause .= " AND type IN ('warning', 'error')";
}

// Get total count
$totalCount = $db->fetchRow(
    "SELECT COUNT(*) as count FROM notifications {$whereClause}",
    $params
)['count'];

$totalPages = ceil($totalCount / $limit);

// Get notifications
$notifications = $db->fetchAll(
    "SELECT n.*, l.loan_number 
     FROM notifications n 
     LEFT JOIN loans l ON n.related_loan_id = l.id 
     {$whereClause}
     ORDER BY n.created_at DESC 
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

// Get notification counts
$counts = $db->fetchRow(
    "SELECT 
     COUNT(*) as total,
     COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread,
     COUNT(CASE WHEN type IN ('warning', 'error') THEN 1 END) as important
     FROM notifications 
     WHERE user_id = ?",
    [$userId]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
    <style>
        .notification-item {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        
        .notification-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }
        
        .notification-item.unread {
            background-color: #e3f2fd;
            border-left-color: #2196f3;
        }
        
        .notification-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-actions {
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .notification-item:hover .notification-actions {
            opacity: 1;
        }
        
        .filter-tabs {
            border-bottom: 2px solid #e9ecef;
            margin-bottom: 20px;
        }
        
        .filter-tab {
            padding: 10px 20px;
            color: #6c757d;
            text-decoration: none;
            border-bottom: 2px solid transparent;
            transition: all 0.3s ease;
        }
        
        .filter-tab.active {
            color: #007bff;
            border-bottom-color: #007bff;
        }
        
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
        }
        
        .notification-modal .modal-body {
            max-height: 70vh;
            overflow-y: auto;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .notification-enter {
            animation: slideInRight 0.5s ease;
        }
    </style>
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
                <a href="index.php" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-bell me-2"></i>Notifications</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        <i class="fas fa-home me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="notifications.php">
                        <i class="fas fa-bell me-2"></i>Notifications
                        <?php if ($counts['unread'] > 0): ?>
                            <span class="badge bg-danger ms-auto"><?= $counts['unread'] ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="profile.php">
                        <i class="fas fa-user me-2"></i>Profile
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <!-- Header -->
            <div class="row mb-4">
                <div class="col">
                    <h2 class="animate__animated animate__fadeInDown">
                        <i class="fas fa-bell me-2"></i>Notifications
                    </h2>
                    <p class="text-muted">Stay updated with your loan activities and system updates</p>
                </div>
                <div class="col-auto">
                    <button class="btn btn-outline-primary me-2" onclick="markAllAsRead()">
                        <i class="fas fa-check-double me-2"></i>Mark All Read
                    </button>
                    <button class="btn btn-outline-secondary" onclick="refreshNotifications()">
                        <i class="fas fa-sync-alt me-2"></i>Refresh
                    </button>
                </div>
            </div>

            <!-- Notification Counts -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card border-0 shadow-sm animate__animated animate__fadeInUp">
                        <div class="card-body text-center">
                            <div class="text-primary mb-2">
                                <i class="fas fa-inbox fa-2x"></i>
                            </div>
                            <h4 class="text-primary"><?= $counts['total'] ?></h4>
                            <p class="text-muted mb-0">Total Notifications</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card border-0 shadow-sm animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="card-body text-center">
                            <div class="text-warning mb-2">
                                <i class="fas fa-envelope fa-2x"></i>
                            </div>
                            <h4 class="text-warning"><?= $counts['unread'] ?></h4>
                            <p class="text-muted mb-0">Unread</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card border-0 shadow-sm animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="card-body text-center">
                            <div class="text-danger mb-2">
                                <i class="fas fa-exclamation-triangle fa-2x"></i>
                            </div>
                            <h4 class="text-danger"><?= $counts['important'] ?></h4>
                            <p class="text-muted mb-0">Important</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card border-0 shadow-sm animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="card-body text-center">
                            <div class="text-success mb-2">
                                <i class="fas fa-bell-slash fa-2x"></i>
                            </div>
                            <h4 class="text-success"><?= $counts['total'] - $counts['unread'] ?></h4>
                            <p class="text-muted mb-0">Read</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Tabs -->
            <div class="filter-tabs animate__animated animate__fadeInLeft">
                <a href="?filter=all" class="filter-tab <?= $filter === 'all' ? 'active' : '' ?>">
                    <i class="fas fa-inbox me-2"></i>All Notifications
                </a>
                <a href="?filter=unread" class="filter-tab <?= $filter === 'unread' ? 'active' : '' ?>">
                    <i class="fas fa-envelope me-2"></i>Unread (<?= $counts['unread'] ?>)
                </a>
                <a href="?filter=important" class="filter-tab <?= $filter === 'important' ? 'active' : '' ?>">
                    <i class="fas fa-exclamation-triangle me-2"></i>Important
                </a>
            </div>

            <!-- Notifications List -->
            <div class="card border-0 shadow-sm animate__animated animate__fadeInUp">
                <div class="card-body p-0">
                    <?php if (empty($notifications)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No notifications found</h5>
                            <p class="text-muted">You're all caught up! Check back later for updates.</p>
                        </div>
                    <?php else: ?>
                        <div class="notification-list" id="notificationList">
                            <?php foreach ($notifications as $index => $notification): ?>
                                <div class="notification-item p-3 border-bottom <?= !$notification['is_read'] ? 'unread' : '' ?> animate__animated animate__fadeInRight" 
                                     style="animation-delay: <?= $index * 0.1 ?>s"
                                     data-notification-id="<?= $notification['id'] ?>">
                                    <div class="d-flex align-items-start">
                                        <div class="notification-icon bg-<?= match($notification['type']) {
                                            'success' => 'success',
                                            'warning' => 'warning', 
                                            'error' => 'danger',
                                            'info' => 'info',
                                            default => 'primary'
                                        } ?> text-white">
                                            <i class="fas <?= match($notification['type']) {
                                                'success' => 'fa-check',
                                                'warning' => 'fa-exclamation-triangle',
                                                'error' => 'fa-times-circle',
                                                'info' => 'fa-info-circle',
                                                default => 'fa-bell'
                                            } ?>"></i>
                                        </div>
                                        
                                        <div class="notification-content">
                                            <h6 class="mb-1"><?= htmlspecialchars($notification['title']) ?></h6>
                                            <p class="text-muted mb-2"><?= htmlspecialchars($notification['message']) ?></p>
                                            
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted">
                                                    <i class="fas fa-clock me-1"></i>
                                                    <?= date('M j, Y g:i A', strtotime($notification['created_at'])) ?>
                                                    <?php if ($notification['loan_number']): ?>
                                                        | Loan: <?= htmlspecialchars($notification['loan_number']) ?>
                                                    <?php endif; ?>
                                                </small>
                                                
                                                <div class="notification-actions">
                                                    <?php if (!$notification['is_read']): ?>
                                                        <button class="btn btn-sm btn-outline-primary me-1" 
                                                                onclick="markAsRead(<?= $notification['id'] ?>)" title="Mark as read">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-outline-secondary me-1" 
                                                            onclick="viewNotification(<?= $notification['id'] ?>)" title="View details">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger" 
                                                            onclick="deleteNotification(<?= $notification['id'] ?>)" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <div class="card-footer">
                        <nav aria-label="Notifications pagination">
                            <ul class="pagination pagination-sm justify-content-center mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page - 1 ?>&filter=<?= $filter ?>">
                                            <i class="fas fa-chevron-left"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?>&filter=<?= $filter ?>">
                                            <?= $i ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?= $page + 1 ?>&filter=<?= $filter ?>">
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
    </div>

    <!-- Notification Detail Modal -->
    <div class="modal fade" id="notificationModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content notification-modal">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Notification Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalBody">
                    <!-- Content will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Mark notification as read
        async function markAsRead(notificationId) {
            try {
                const response = await fetch('notifications.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: 'mark_read',
                        notification_id: notificationId,
                        csrf_token: '<?= generateCSRFToken() ?>'
                    })
                });
                
                const result = await response.json();
                if (result.success) {
                    const item = document.querySelector(`[data-notification-id="${notificationId}"]`);
                    item.classList.remove('unread');
                    item.querySelector('.btn-outline-primary')?.remove();
                    showToast('Notification marked as read', 'success');
                }
            } catch (error) {
                showToast('Failed to mark as read', 'error');
            }
        }

        // Mark all notifications as read
        async function markAllAsRead() {
            try {
                const response = await fetch('notifications.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: 'mark_all_read',
                        csrf_token: '<?= generateCSRFToken() ?>'
                    })
                });
                
                const result = await response.json();
                if (result.success) {
                    document.querySelectorAll('.notification-item.unread').forEach(item => {
                        item.classList.remove('unread');
                        item.querySelector('.btn-outline-primary')?.remove();
                    });
                    showToast(`${result.updated} notifications marked as read`, 'success');
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (error) {
                showToast('Failed to mark all as read', 'error');
            }
        }

        // Delete notification
        async function deleteNotification(notificationId) {
            if (!confirm('Are you sure you want to delete this notification?')) return;
            
            try {
                const response = await fetch('notifications.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: 'delete',
                        notification_id: notificationId,
                        csrf_token: '<?= generateCSRFToken() ?>'
                    })
                });
                
                const result = await response.json();
                if (result.success) {
                    const item = document.querySelector(`[data-notification-id="${notificationId}"]`);
                    item.style.transition = 'all 0.3s ease';
                    item.style.transform = 'translateX(100%)';
                    item.style.opacity = '0';
                    setTimeout(() => item.remove(), 300);
                    showToast('Notification deleted', 'success');
                }
            } catch (error) {
                showToast('Failed to delete notification', 'error');
            }
        }

        // View notification details
        function viewNotification(notificationId) {
            // In a real implementation, you would fetch full details
            const modal = new bootstrap.Modal(document.getElementById('notificationModal'));
            modal.show();
        }

        // Refresh notifications
        function refreshNotifications() {
            location.reload();
        }

        // Show toast notification
        function showToast(message, type = 'info') {
            const toastContainer = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast align-items-center text-white bg-${type === 'success' ? 'success' : type === 'error' ? 'danger' : 'primary'} border-0`;
            toast.setAttribute('role', 'alert');
            toast.innerHTML = `
                <div class="d-flex">
                    <div class="toast-body">
                        <i class="fas ${type === 'success' ? 'fa-check' : type === 'error' ? 'fa-times' : 'fa-info'} me-2"></i>
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            `;
            
            toastContainer.appendChild(toast);
            const bsToast = new bootstrap.Toast(toast);
            bsToast.show();
            
            // Auto remove after showing
            toast.addEventListener('hidden.bs.toast', () => toast.remove());
        }

        // Auto-refresh every 30 seconds
        setInterval(() => {
            if (document.hidden) return;
            
            fetch('notifications.php?' + new URLSearchParams({
                filter: '<?= $filter ?>',
                ajax: '1'
            }))
            .then(response => response.text())
            .then(html => {
                // In a real implementation, you would update only the notification list
            });
        }, 30000);
    </script>
</body>
</html>