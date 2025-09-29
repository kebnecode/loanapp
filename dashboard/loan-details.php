<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];
$loanId = intval($_GET['id'] ?? 0);

// Get loan details with type information
$loan = $db->fetchRow(
    "SELECT l.*, lt.name as loan_type_name, lt.description as loan_type_description,
            u.first_name, u.last_name, u.email,
            approver.first_name as approver_first_name, approver.last_name as approver_last_name
     FROM loans l 
     JOIN loan_types lt ON l.loan_type_id = lt.id 
     JOIN users u ON l.user_id = u.id
     LEFT JOIN users approver ON l.approved_by = approver.id
     WHERE l.id = ? AND l.user_id = ?",
    [$loanId, $userId]
);

if (!$loan) {
    redirect('loans.php');
    exit;
}

// Get payment history
$payments = $db->fetchAll(
    "SELECT * FROM payments 
     WHERE loan_id = ? 
     ORDER BY payment_date DESC",
    [$loanId]
);

// Get documents
$documents = $db->fetchAll(
    "SELECT * FROM loan_documents 
     WHERE loan_id = ? 
     ORDER BY uploaded_at DESC",
    [$loanId]
);

// Calculate loan progress
$totalPayments = array_sum(array_map(function($p) { 
    return $p['payment_status'] === 'completed' ? $p['amount'] : 0; 
}, $payments));

$progressPercentage = $loan['total_amount'] > 0 ? (($loan['total_amount'] - $loan['balance_remaining']) / $loan['total_amount']) * 100 : 0;

// Calculate next payment due date
$nextPaymentDue = null;
if ($loan['status'] === 'active' && $loan['next_payment_date']) {
    $nextPaymentDue = strtotime($loan['next_payment_date']);
    $isOverdue = $nextPaymentDue < time();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Details - <?= APP_NAME ?></title>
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
                <?php if ($loan['status'] === 'active'): ?>
                    <a href="make-payment.php?loan_id=<?= $loan['id'] ?>" class="btn btn-success me-2">
                        <i class="fas fa-credit-card me-1"></i>Make Payment
                    </a>
                <?php endif; ?>
                <a href="loans.php" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Back to Loans
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-file-alt me-2"></i>Loan Details</h5>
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
                    <a class="nav-link" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="documents.php">
                        <i class="fas fa-file-alt me-2"></i>Documents
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <!-- Loan Header -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card bg-primary text-white animate__animated animate__fadeInDown">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h3 class="mb-2">
                                        <i class="fas fa-file-contract me-2"></i>
                                        Loan #<?= htmlspecialchars($loan['loan_number']) ?>
                                    </h3>
                                    <p class="mb-2"><?= htmlspecialchars($loan['loan_type_name']) ?> - <?= formatCurrency($loan['amount']) ?></p>
                                    <span class="badge bg-light text-dark fs-6">
                                        Status: <?= ucfirst($loan['status']) ?>
                                    </span>
                                </div>
                                <div class="col-md-4 text-md-end">
                                    <?php if ($loan['status'] === 'active'): ?>
                                        <div class="mb-2">
                                            <small>Progress</small>
                                            <div class="progress bg-light mt-1" style="height: 8px;">
                                                <div class="progress-bar bg-success" style="width: <?= $progressPercentage ?>%"></div>
                                            </div>
                                            <small><?= number_format($progressPercentage, 1) ?>% Complete</small>
                                        </div>
                                    <?php endif; ?>
                                    <div class="fs-4 fw-bold">
                                        <?php if ($loan['status'] === 'active'): ?>
                                            Balance: <?= formatCurrency($loan['balance_remaining']) ?>
                                        <?php else: ?>
                                            <?= formatCurrency($loan['amount']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Loan Information -->
                <div class="col-lg-8">
                    <!-- Basic Information -->
                    <div class="card mb-4 animate__animated animate__fadeInLeft">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-info-circle me-2"></i>Loan Information
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <table class="table table-borderless">
                                        <tr>
                                            <td><strong>Loan Number:</strong></td>
                                            <td><?= htmlspecialchars($loan['loan_number']) ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Loan Type:</strong></td>
                                            <td><?= htmlspecialchars($loan['loan_type_name']) ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Principal Amount:</strong></td>
                                            <td><?= formatCurrency($loan['amount']) ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Interest Rate:</strong></td>
                                            <td><?= $loan['interest_rate'] ?>% per annum</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Duration:</strong></td>
                                            <td><?= $loan['duration_months'] ?> months</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Monthly Payment:</strong></td>
                                            <td><?= formatCurrency($loan['monthly_payment']) ?></td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="col-md-6">
                                    <table class="table table-borderless">
                                        <tr>
                                            <td><strong>Total Amount:</strong></td>
                                            <td><?= formatCurrency($loan['total_amount']) ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Processing Fee:</strong></td>
                                            <td><?= formatCurrency($loan['processing_fee']) ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Balance Remaining:</strong></td>
                                            <td class="<?= $loan['balance_remaining'] > 0 ? 'text-warning' : 'text-success' ?>">
                                                <?= formatCurrency($loan['balance_remaining']) ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td><strong>Payments Made:</strong></td>
                                            <td><?= $loan['payments_made'] ?> / <?= $loan['duration_months'] ?></td>
                                        </tr>
                                        <tr>
                                            <td><strong>Application Date:</strong></td>
                                            <td><?= date('M j, Y H:i', strtotime($loan['created_at'])) ?></td>
                                        </tr>
                                        <?php if ($loan['approved_at']): ?>
                                            <tr>
                                                <td><strong>Approved Date:</strong></td>
                                                <td><?= date('M j, Y H:i', strtotime($loan['approved_at'])) ?></td>
                                            </tr>
                                        <?php endif; ?>
                                    </table>
                                </div>
                            </div>

                            <?php if (!empty($loan['purpose'])): ?>
                                <div class="mt-3">
                                    <h6><strong>Purpose:</strong></h6>
                                    <p class="text-muted"><?= htmlspecialchars($loan['purpose']) ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($loan['rejection_reason'])): ?>
                                <div class="alert alert-danger mt-3">
                                    <h6><i class="fas fa-exclamation-triangle me-2"></i>Rejection Reason:</h6>
                                    <p class="mb-0"><?= htmlspecialchars($loan['rejection_reason']) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Payment History -->
                    <div class="card mb-4 animate__animated animate__fadeInLeft animate__delay-1s">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-history me-2"></i>Payment History
                            </h5>
                            <span class="badge bg-primary"><?= count($payments) ?> payments</span>
                        </div>
                        <div class="card-body">
                            <?php if (empty($payments)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                                    <h6 class="text-muted">No payments yet</h6>
                                    <p class="text-muted">Payment history will appear here once you make payments</p>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Amount</th>
                                                <th>Method</th>
                                                <th>Reference</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($payments as $payment): ?>
                                                <tr>
                                                    <td><?= date('M j, Y H:i', strtotime($payment['payment_date'])) ?></td>
                                                    <td><strong><?= formatCurrency($payment['amount']) ?></strong></td>
                                                    <td>
                                                        <span class="badge bg-light text-dark">
                                                            <?= ucwords(str_replace('_', ' ', $payment['payment_method'])) ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <small class="text-muted font-monospace">
                                                            <?= htmlspecialchars($payment['payment_reference']) ?>
                                                        </small>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-<?= 
                                                            $payment['payment_status'] === 'completed' ? 'success' : 
                                                            ($payment['payment_status'] === 'pending' ? 'warning' : 'danger')
                                                        ?>">
                                                            <?= ucfirst($payment['payment_status']) ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Documents -->
                    <div class="card animate__animated animate__fadeInLeft animate__delay-2s">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-paperclip me-2"></i>Documents
                            </h5>
                            <?php if ($loan['status'] === 'approved'): ?>
                                <button class="btn btn-sm btn-outline-primary" onclick="uploadDocument()">
                                    <i class="fas fa-upload me-1"></i>Upload Document
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if (empty($documents)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                                    <h6 class="text-muted">No documents uploaded</h6>
                                    <?php if ($loan['status'] === 'approved'): ?>
                                        <p class="text-muted">Upload required documents to complete your loan process</p>
                                        <button class="btn btn-primary" onclick="uploadDocument()">
                                            <i class="fas fa-upload me-2"></i>Upload Documents
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach ($documents as $document): ?>
                                        <div class="col-md-6 mb-3">
                                            <div class="card border">
                                                <div class="card-body p-3">
                                                    <div class="d-flex align-items-center">
                                                        <div class="flex-shrink-0 me-3">
                                                            <i class="fas fa-file-alt fa-2x text-primary"></i>
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <h6 class="mb-1"><?= htmlspecialchars($document['document_name']) ?></h6>
                                                            <small class="text-muted">
                                                                <?= ucwords(str_replace('_', ' ', $document['document_type'])) ?>
                                                            </small>
                                                            <br>
                                                            <small class="text-muted">
                                                                Uploaded: <?= date('M j, Y', strtotime($document['uploaded_at'])) ?>
                                                            </small>
                                                        </div>
                                                        <div class="flex-shrink-0">
                                                            <a href="#" class="btn btn-sm btn-outline-primary">
                                                                <i class="fas fa-download"></i>
                                                            </a>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Sidebar Information -->
                <div class="col-lg-4">
                    <!-- Quick Actions -->
                    <?php if ($loan['status'] === 'active'): ?>
                        <div class="card mb-4 animate__animated animate__fadeInRight">
                            <div class="card-header">
                                <h6 class="card-title">
                                    <i class="fas fa-bolt me-2"></i>Quick Actions
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="make-payment.php?loan_id=<?= $loan['id'] ?>" class="btn btn-success">
                                        <i class="fas fa-credit-card me-2"></i>Make Payment
                                    </a>
                                    <a href="payment-schedule.php?loan_id=<?= $loan['id'] ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-calendar-alt me-2"></i>Payment Schedule
                                    </a>
                                    <button class="btn btn-outline-info" onclick="downloadLoanStatement()">
                                        <i class="fas fa-download me-2"></i>Download Statement
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Next Payment -->
                    <?php if ($loan['status'] === 'active' && $nextPaymentDue): ?>
                        <div class="card mb-4 animate__animated animate__fadeInRight animate__delay-1s">
                            <div class="card-header">
                                <h6 class="card-title">
                                    <i class="fas fa-clock me-2"></i>Next Payment Due
                                </h6>
                            </div>
                            <div class="card-body text-center">
                                <div class="fs-4 fw-bold <?= isset($isOverdue) && $isOverdue ? 'text-danger' : 'text-primary' ?>">
                                    <?= formatCurrency($loan['monthly_payment']) ?>
                                </div>
                                <div class="<?= isset($isOverdue) && $isOverdue ? 'text-danger' : 'text-muted' ?>">
                                    Due: <?= date('M j, Y', $nextPaymentDue) ?>
                                    <?php if (isset($isOverdue) && $isOverdue): ?>
                                        <br><small><i class="fas fa-exclamation-triangle"></i> Overdue</small>
                                    <?php endif; ?>
                                </div>
                                <a href="make-payment.php?loan_id=<?= $loan['id'] ?>" 
                                   class="btn btn-success btn-sm mt-3">
                                    Pay Now
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Loan Summary -->
                    <div class="card mb-4 animate__animated animate__fadeInRight animate__delay-2s">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-chart-pie me-2"></i>Loan Summary
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <small class="text-muted">Principal Amount</small>
                                <div class="fs-5 fw-bold text-primary"><?= formatCurrency($loan['amount']) ?></div>
                            </div>
                            
                            <div class="mb-3">
                                <small class="text-muted">Total Interest</small>
                                <div class="fs-5 fw-bold text-info">
                                    <?= formatCurrency($loan['total_amount'] - $loan['amount']) ?>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <small class="text-muted">Total Paid</small>
                                <div class="fs-5 fw-bold text-success">
                                    <?= formatCurrency($totalPayments) ?>
                                </div>
                            </div>
                            
                            <?php if ($loan['status'] === 'active'): ?>
                                <div class="progress mb-2" style="height: 10px;">
                                    <div class="progress-bar bg-success" style="width: <?= $progressPercentage ?>%"></div>
                                </div>
                                <small class="text-muted"><?= number_format($progressPercentage, 1) ?>% Complete</small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Contact Support -->
                    <div class="card animate__animated animate__fadeInRight animate__delay-3s">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-life-ring me-2"></i>Need Help?
                            </h6>
                        </div>
                        <div class="card-body">
                            <p class="text-muted small">Have questions about your loan? Our support team is here to help.</p>
                            <div class="d-grid gap-2">
                                <a href="support.php" class="btn btn-outline-primary btn-sm">
                                    <i class="fas fa-comments me-2"></i>Contact Support
                                </a>
                                <a href="tel:+234-800-LOANAPP" class="btn btn-outline-success btn-sm">
                                    <i class="fas fa-phone me-2"></i>Call Us
                                </a>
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
        function uploadDocument() {
            dashboard.showModal('Upload Document', `
                <form id="documentUploadForm" enctype="multipart/form-data">
                    <input type="hidden" name="loan_id" value="<?= $loan['id'] ?>">
                    
                    <div class="mb-3">
                        <label for="document_type" class="form-label">Document Type</label>
                        <select class="form-select" name="document_type" required>
                            <option value="">Select Document Type</option>
                            <option value="identity">Identity Document</option>
                            <option value="income_proof">Proof of Income</option>
                            <option value="bank_statement">Bank Statement</option>
                            <option value="collateral">Collateral Documents</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label for="document_file" class="form-label">Select File</label>
                        <input type="file" class="form-control" name="document_file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                        <small class="text-muted">Accepted formats: PDF, JPG, PNG, DOC, DOCX (Max: 5MB)</small>
                    </div>
                    
                    <div class="text-end">
                        <button type="button" class="btn btn-secondary me-2" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload me-2"></i>Upload
                        </button>
                    </div>
                </form>
            `, 'modal-lg');
            
            document.getElementById('documentUploadForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const button = this.querySelector('button[type="submit"]');
                
                button.disabled = true;
                button.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Uploading...';
                
                fetch('ajax/upload-document.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        dashboard.showToast('Document uploaded successfully', 'success');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        dashboard.showToast(data.message || 'Upload failed', 'error');
                        button.disabled = false;
                        button.innerHTML = '<i class="fas fa-upload me-2"></i>Upload';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    dashboard.showToast('Upload failed. Please try again.', 'error');
                    button.disabled = false;
                    button.innerHTML = '<i class="fas fa-upload me-2"></i>Upload';
                });
            });
        }
        
        function downloadLoanStatement() {
            window.open('generate-statement.php?loan_id=<?= $loan['id'] ?>', '_blank');
        }
    </script>
</body>
</html>