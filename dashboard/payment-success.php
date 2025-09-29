<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];
$reference = sanitizeInput($_GET['reference'] ?? '');

// Get payment details
$payment = null;
$loan = null;

if (!empty($reference)) {
    $payment = $db->fetchRow(
        "SELECT p.*, l.loan_number, l.balance_remaining, lt.name as loan_type_name
         FROM payments p
         JOIN loans l ON p.loan_id = l.id
         JOIN loan_types lt ON l.loan_type_id = lt.id
         WHERE p.payment_reference = ? AND p.user_id = ?",
        [$reference, $userId]
    );
    
    if ($payment) {
        $loan = $db->fetchRow(
            "SELECT * FROM loans WHERE id = ?",
            [$payment['loan_id']]
        );
    }
}

// Get success message from session
$successMessage = $_SESSION['payment_success'] ?? '';
unset($_SESSION['payment_success']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="../dashboard/index.php">
                <i class="fas fa-coins me-2"></i><?= APP_NAME ?>
            </a>
            <div class="ms-auto">
                <a href="../dashboard/index.php" class="btn btn-outline-light">
                    <i class="fas fa-home me-1"></i>Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content" style="margin-left: 0; padding-top: 100px;">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <!-- Success Message -->
                    <div class="card text-center animate__animated animate__bounceIn">
                        <div class="card-body py-5">
                            <div class="success-icon mb-4">
                                <i class="fas fa-check-circle fa-5x text-success animate__animated animate__pulse animate__infinite"></i>
                            </div>
                            
                            <h2 class="text-success mb-3">Payment Successful!</h2>
                            
                            <?php if ($successMessage): ?>
                                <p class="lead text-muted mb-4"><?= $successMessage ?></p>
                            <?php else: ?>
                                <p class="lead text-muted mb-4">Your payment has been processed successfully.</p>
                            <?php endif; ?>
                            
                            <?php if ($payment): ?>
                                <div class="row justify-content-center mb-4">
                                    <div class="col-md-6">
                                        <div class="card bg-light">
                                            <div class="card-body">
                                                <h5 class="card-title">Payment Details</h5>
                                                <table class="table table-borderless">
                                                    <tr>
                                                        <td><strong>Amount Paid:</strong></td>
                                                        <td class="text-success fw-bold"><?= formatCurrency($payment['amount']) ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><strong>Transaction Ref:</strong></td>
                                                        <td class="font-monospace"><?= htmlspecialchars($payment['payment_reference']) ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><strong>Loan Number:</strong></td>
                                                        <td><?= htmlspecialchars($payment['loan_number']) ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><strong>Payment Date:</strong></td>
                                                        <td><?= date('M j, Y H:i', strtotime($payment['payment_date'])) ?></td>
                                                    </tr>
                                                    <?php if ($loan): ?>
                                                        <tr>
                                                            <td><strong>Remaining Balance:</strong></td>
                                                            <td><?= formatCurrency($loan['balance_remaining']) ?></td>
                                                        </tr>
                                                    <?php endif; ?>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="d-flex flex-wrap justify-content-center gap-3">
                                <?php if ($payment): ?>
                                    <a href="../dashboard/loan-details.php?id=<?= $payment['loan_id'] ?>" class="btn btn-primary">
                                        <i class="fas fa-file-alt me-2"></i>View Loan Details
                                    </a>
                                    <button onclick="downloadReceipt()" class="btn btn-outline-success">
                                        <i class="fas fa-download me-2"></i>Download Receipt
                                    </button>
                                <?php endif; ?>
                                <a href="../dashboard/payments.php" class="btn btn-outline-primary">
                                    <i class="fas fa-history me-2"></i>Payment History
                                </a>
                                <a href="../dashboard/index.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-home me-2"></i>Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($loan && $loan['balance_remaining'] <= 0): ?>
                        <!-- Loan Completion Celebration -->
                        <div class="card mt-4 border-success animate__animated animate__fadeInUp animate__delay-1s">
                            <div class="card-body text-center bg-light-success">
                                <i class="fas fa-trophy fa-3x text-warning mb-3"></i>
                                <h4 class="text-success">Congratulations! 🎉</h4>
                                <p class="text-success">You have successfully completed your loan repayment!</p>
                                <div class="mt-3">
                                    <button onclick="shareCelebration()" class="btn btn-success me-2">
                                        <i class="fas fa-share me-2"></i>Share Achievement
                                    </button>
                                    <a href="../dashboard/apply-loan.php" class="btn btn-outline-primary">
                                        <i class="fas fa-plus-circle me-2"></i>Apply for Another Loan
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Next Steps -->
                    <div class="card mt-4 animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-info-circle me-2"></i>What's Next?
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4 text-center mb-3">
                                    <i class="fas fa-bell fa-2x text-primary mb-2"></i>
                                    <h6>Stay Updated</h6>
                                    <p class="text-muted small">You'll receive notifications about your loan status and upcoming payments.</p>
                                </div>
                                <div class="col-md-4 text-center mb-3">
                                    <i class="fas fa-calendar-alt fa-2x text-info mb-2"></i>
                                    <h6>Set Reminders</h6>
                                    <p class="text-muted small">Mark your next payment date on your calendar to avoid late fees.</p>
                                </div>
                                <div class="col-md-4 text-center mb-3">
                                    <i class="fas fa-life-ring fa-2x text-success mb-2"></i>
                                    <h6>Need Help?</h6>
                                    <p class="text-muted small">Our support team is available 24/7 to assist you.</p>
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
        function downloadReceipt() {
            <?php if ($payment): ?>
                window.open('../dashboard/generate-receipt.php?reference=<?= $payment['payment_reference'] ?>', '_blank');
            <?php else: ?>
                dashboard.showToast('Receipt not available', 'warning');
            <?php endif; ?>
        }
        
        function shareCelebration() {
            if (navigator.share) {
                navigator.share({
                    title: '<?= APP_NAME ?> - Loan Completed!',
                    text: 'I just completed my loan repayment with <?= APP_NAME ?>! 🎉',
                    url: window.location.origin
                });
            } else {
                // Fallback for browsers that don't support Web Share API
                const text = 'I just completed my loan repayment with <?= APP_NAME ?>! 🎉';
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text);
                    dashboard.showToast('Message copied to clipboard!', 'success');
                } else {
                    dashboard.showToast('Congratulations on completing your loan!', 'success');
                }
            }
        }
        
        // Auto-redirect after 30 seconds (optional)
        // setTimeout(function() {
        //     window.location.href = '../dashboard/index.php';
        // }, 30000);
        
        // Confetti animation (optional)
        document.addEventListener('DOMContentLoaded', function() {
            // Add some celebratory effects
            const successIcon = document.querySelector('.success-icon i');
            if (successIcon) {
                successIcon.addEventListener('animationend', function() {
                    // Add sparkle effect or other animations
                });
            }
            
            // Add custom styles
            const style = document.createElement('style');
            style.textContent = `
                .bg-light-success {
                    background-color: rgba(40, 167, 69, 0.1) !important;
                }
                .success-icon {
                    animation: bounce 2s infinite;
                }
                @keyframes bounce {
                    0%, 100% { transform: translateY(0); }
                    50% { transform: translateY(-10px); }
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>