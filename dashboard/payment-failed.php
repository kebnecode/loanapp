<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];
$reference = sanitizeInput($_GET['reference'] ?? '');

// Get payment details if available
$payment = null;
$loan = null;

if (!empty($reference)) {
    $payment = $db->fetchRow(
        "SELECT p.*, l.loan_number, l.id as loan_id, lt.name as loan_type_name
         FROM payments p
         JOIN loans l ON p.loan_id = l.id
         JOIN loan_types lt ON l.loan_type_id = lt.id
         WHERE p.payment_reference = ? AND p.user_id = ?",
        [$reference, $userId]
    );
}

// Get error message from session
$errorMessage = $_SESSION['payment_error'] ?? 'Payment could not be completed. Please try again.';
unset($_SESSION['payment_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Failed - <?= APP_NAME ?></title>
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
                    <!-- Error Message -->
                    <div class="card text-center animate__animated animate__shakeX">
                        <div class="card-body py-5">
                            <div class="error-icon mb-4">
                                <i class="fas fa-times-circle fa-5x text-danger"></i>
                            </div>
                            
                            <h2 class="text-danger mb-3">Payment Failed</h2>
                            
                            <p class="lead text-muted mb-4"><?= htmlspecialchars($errorMessage) ?></p>
                            
                            <?php if ($payment): ?>
                                <div class="row justify-content-center mb-4">
                                    <div class="col-md-6">
                                        <div class="card bg-light">
                                            <div class="card-body">
                                                <h5 class="card-title">Payment Details</h5>
                                                <table class="table table-borderless">
                                                    <tr>
                                                        <td><strong>Amount:</strong></td>
                                                        <td class="fw-bold"><?= formatCurrency($payment['amount']) ?></td>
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
                                                        <td><strong>Status:</strong></td>
                                                        <td><span class="badge bg-danger">Failed</span></td>
                                                    </tr>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="d-flex flex-wrap justify-content-center gap-3">
                                <?php if ($payment): ?>
                                    <a href="make-payment.php?loan_id=<?= $payment['loan_id'] ?>" class="btn btn-primary">
                                        <i class="fas fa-redo me-2"></i>Try Again
                                    </a>
                                <?php endif; ?>
                                <a href="../dashboard/loans.php" class="btn btn-outline-primary">
                                    <i class="fas fa-money-bill-wave me-2"></i>My Loans
                                </a>
                                <button onclick="contactSupport()" class="btn btn-outline-info">
                                    <i class="fas fa-life-ring me-2"></i>Contact Support
                                </button>
                                <a href="../dashboard/index.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-home me-2"></i>Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Common Issues and Solutions -->
                    <div class="card mt-4 animate__animated animate__fadeInUp animate__delay-1s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-question-circle me-2"></i>Common Issues & Solutions
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="issue-item mb-3">
                                        <div class="d-flex">
                                            <i class="fas fa-credit-card text-warning me-3 mt-1"></i>
                                            <div>
                                                <h6>Insufficient Funds</h6>
                                                <p class="text-muted small">Ensure your account has sufficient balance and try again.</p>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="issue-item mb-3">
                                        <div class="d-flex">
                                            <i class="fas fa-wifi text-warning me-3 mt-1"></i>
                                            <div>
                                                <h6>Network Issues</h6>
                                                <p class="text-muted small">Check your internet connection and retry the payment.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="issue-item mb-3">
                                        <div class="d-flex">
                                            <i class="fas fa-ban text-warning me-3 mt-1"></i>
                                            <div>
                                                <h6>Card Declined</h6>
                                                <p class="text-muted small">Contact your bank to enable online transactions or use another card.</p>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="issue-item mb-3">
                                        <div class="d-flex">
                                            <i class="fas fa-clock text-warning me-3 mt-1"></i>
                                            <div>
                                                <h6>Transaction Timeout</h6>
                                                <p class="text-muted small">The transaction took too long to complete. Please try again.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Alternative Payment Methods -->
                    <div class="card mt-4 animate__animated animate__fadeInUp animate__delay-2s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-exchange-alt me-2"></i>Try Alternative Payment Methods
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4 text-center mb-3">
                                    <div class="card border h-100">
                                        <div class="card-body">
                                            <i class="fas fa-university fa-3x text-info mb-3"></i>
                                            <h6>Bank Transfer</h6>
                                            <p class="text-muted small">Transfer directly from your bank account</p>
                                            <button onclick="showBankDetails()" class="btn btn-outline-info btn-sm">
                                                View Details
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-4 text-center mb-3">
                                    <div class="card border h-100">
                                        <div class="card-body">
                                            <i class="fas fa-mobile-alt fa-3x text-success mb-3"></i>
                                            <h6>USSD Payment</h6>
                                            <p class="text-muted small">Pay using your mobile phone</p>
                                            <button onclick="showUSSDCodes()" class="btn btn-outline-success btn-sm">
                                                View Codes
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-4 text-center mb-3">
                                    <div class="card border h-100">
                                        <div class="card-body">
                                            <i class="fas fa-building fa-3x text-warning mb-3"></i>
                                            <h6>Branch Payment</h6>
                                            <p class="text-muted small">Visit any of our branch locations</p>
                                            <button onclick="showBranches()" class="btn btn-outline-warning btn-sm">
                                                Find Branch
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Support Information -->
                    <div class="card mt-4 animate__animated animate__fadeInUp animate__delay-3s">
                        <div class="card-header bg-info text-white">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-life-ring me-2"></i>Need Immediate Help?
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <h6><i class="fas fa-phone text-success me-2"></i>Call Support</h6>
                                    <p class="text-muted">Available 24/7</p>
                                    <a href="tel:+234-800-LOANAPP" class="btn btn-success btn-sm">
                                        <i class="fas fa-phone me-2"></i>+234-800-LOANAPP
                                    </a>
                                </div>
                                <div class="col-md-6">
                                    <h6><i class="fas fa-envelope text-primary me-2"></i>Email Support</h6>
                                    <p class="text-muted">We'll respond within 24 hours</p>
                                    <a href="mailto:support@loanapp.com" class="btn btn-primary btn-sm">
                                        <i class="fas fa-envelope me-2"></i>support@loanapp.com
                                    </a>
                                </div>
                            </div>
                            
                            <div class="alert alert-info mt-3 mb-0">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Important:</strong> If money was deducted from your account but payment failed, 
                                please contact support immediately with your transaction reference: 
                                <code><?= htmlspecialchars($reference) ?></code>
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
        function contactSupport() {
            dashboard.showModal('Contact Support', `
                <div class="text-center">
                    <p>Choose how you'd like to contact our support team:</p>
                    <div class="d-grid gap-2">
                        <a href="tel:+234-800-LOANAPP" class="btn btn-success">
                            <i class="fas fa-phone me-2"></i>Call Now: +234-800-LOANAPP
                        </a>
                        <a href="mailto:support@loanapp.com?subject=Payment Failed - ${reference}" class="btn btn-primary">
                            <i class="fas fa-envelope me-2"></i>Email Support
                        </a>
                        <a href="../dashboard/support.php" class="btn btn-info">
                            <i class="fas fa-comments me-2"></i>Live Chat
                        </a>
                    </div>
                    <div class="alert alert-warning mt-3">
                        <small><strong>Reference:</strong> <?= htmlspecialchars($reference) ?></small>
                    </div>
                </div>
            `);
        }
        
        function showBankDetails() {
            dashboard.showModal('Bank Transfer Details', `
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Use your loan number as the payment reference
                </div>
                <table class="table table-bordered">
                    <tr>
                        <td><strong>Bank Name:</strong></td>
                        <td>First Bank of Nigeria</td>
                    </tr>
                    <tr>
                        <td><strong>Account Name:</strong></td>
                        <td><?= APP_NAME ?> Limited</td>
                    </tr>
                    <tr>
                        <td><strong>Account Number:</strong></td>
                        <td class="font-monospace">3085642017</td>
                    </tr>
                    <?php if ($payment): ?>
                    <tr>
                        <td><strong>Reference:</strong></td>
                        <td class="font-monospace"><?= htmlspecialchars($payment['loan_number']) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Amount:</strong></td>
                        <td class="fw-bold"><?= formatCurrency($payment['amount']) ?></td>
                    </tr>
                    <?php endif; ?>
                </table>
                <div class="alert alert-warning">
                    <small><i class="fas fa-exclamation-triangle me-1"></i>
                    Please contact support after making the transfer for verification.</small>
                </div>
            `, 'modal-lg');
        }
        
        function showUSSDCodes() {
            dashboard.showModal('USSD Payment Codes', `
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Dial any of these codes from your registered phone number
                </div>
                <div class="row">
                    <div class="col-6 mb-2">
                        <div class="card text-center">
                            <div class="card-body py-2">
                                <strong>GTBank</strong><br>
                                <code>*737#</code>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 mb-2">
                        <div class="card text-center">
                            <div class="card-body py-2">
                                <strong>Zenith Bank</strong><br>
                                <code>*966#</code>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 mb-2">
                        <div class="card text-center">
                            <div class="card-body py-2">
                                <strong>Access Bank</strong><br>
                                <code>*901#</code>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 mb-2">
                        <div class="card text-center">
                            <div class="card-body py-2">
                                <strong>First Bank</strong><br>
                                <code>*894#</code>
                            </div>
                        </div>
                    </div>
                </div>
                <?php if ($payment): ?>
                <div class="alert alert-warning mt-3">
                    <small><i class="fas fa-exclamation-triangle me-1"></i>
                    Use reference: <strong><?= htmlspecialchars($payment['loan_number']) ?></strong></small>
                </div>
                <?php endif; ?>
            `, 'modal-lg');
        }
        
        function showBranches() {
            dashboard.showModal('Branch Locations', `
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Visit any of our branches to make your payment in person
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-body">
                                <h6><i class="fas fa-map-marker-alt text-primary me-2"></i>Lagos Office</h6>
                                <p class="text-muted small mb-1">Victoria Island, Lagos</p>
                                <p class="text-muted small mb-1"><i class="fas fa-phone me-1"></i>+234-01-2345678</p>
                                <p class="text-muted small"><i class="fas fa-clock me-1"></i>Mon-Fri: 8AM-5PM</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-body">
                                <h6><i class="fas fa-map-marker-alt text-primary me-2"></i>Abuja Office</h6>
                                <p class="text-muted small mb-1">Wuse II, Abuja</p>
                                <p class="text-muted small mb-1"><i class="fas fa-phone me-1"></i>+234-09-8765432</p>
                                <p class="text-muted small"><i class="fas fa-clock me-1"></i>Mon-Fri: 8AM-5PM</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="alert alert-warning">
                    <small><i class="fas fa-exclamation-triangle me-1"></i>
                    Please bring a valid ID and mention your loan number when visiting.</small>
                </div>
            `, 'modal-lg');
        }
        
        // Add auto-retry option after 30 seconds (optional)
        let retryCountdown = 30;
        const retryButton = document.querySelector('.btn-primary');
        
        function updateRetryButton() {
            if (retryCountdown > 0) {
                retryButton.innerHTML = `<i class="fas fa-clock me-2"></i>Auto-retry in ${retryCountdown}s`;
                retryCountdown--;
                setTimeout(updateRetryButton, 1000);
            } else {
                retryButton.innerHTML = '<i class="fas fa-redo me-2"></i>Try Again';
                retryButton.classList.add('animate__animated', 'animate__pulse');
            }
        }
        
        // Uncomment to enable auto-retry countdown
        // updateRetryButton();
    </script>
</body>
</html>