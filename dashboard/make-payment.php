<?php
require_once '../config/config.php';
require_once '../config/paystack.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];
$loanId = intval($_GET['loan_id'] ?? 0);

// Get loan details
$loan = $db->fetchRow(
    "SELECT l.*, lt.name as loan_type_name, u.first_name, u.last_name, u.email
     FROM loans l 
     JOIN loan_types lt ON l.loan_type_id = lt.id 
     JOIN users u ON l.user_id = u.id
     WHERE l.id = ? AND l.user_id = ? AND l.status = 'active'",
    [$loanId, $userId]
);

if (!$loan) {
    redirect('loans.php');
    exit;
}

// Calculate payment details
$monthlyPayment = $loan['monthly_payment'];
$minimumPayment = $monthlyPayment * 0.5; // 50% of monthly payment as minimum
$maximumPayment = $loan['balance_remaining']; // Can't pay more than remaining balance

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        $paymentAmount = floatval($_POST['payment_amount'] ?? 0);
        $paymentType = sanitizeInput($_POST['payment_type'] ?? 'monthly_payment');

        // Validation
        if ($paymentAmount <= 0) {
            $errors[] = 'Please enter a valid payment amount.';
        } elseif ($paymentAmount < $minimumPayment) {
            $errors[] = 'Minimum payment amount is ' . formatCurrency($minimumPayment);
        } elseif ($paymentAmount > $maximumPayment) {
            $errors[] = 'Cannot pay more than outstanding balance of ' . formatCurrency($maximumPayment);
        }

        if (empty($errors)) {
            try {
                // Initialize Paystack payment
                $result = initializeLoanPayment($loanId, $paymentAmount, $userId, $paymentType);
                
                if ($result['success']) {
                    // Redirect to Paystack payment page
                    redirect($result['authorization_url']);
                } else {
                    $errors[] = $result['message'] ?? 'Payment initialization failed';
                }
                
            } catch (Exception $e) {
                logActivity("Payment initialization error: " . $e->getMessage(), 'ERROR');
                $errors[] = 'Payment initialization failed. Please try again.';
            }
        }
    }
}

// Get Paystack public key for frontend
$paystack = new PaystackAPI();
$paystackPublicKey = $paystack->getPublicKey();

// Get recent payments for this loan
$recentPayments = $db->fetchAll(
    "SELECT * FROM payments 
     WHERE loan_id = ? 
     ORDER BY payment_date DESC 
     LIMIT 5",
    [$loanId]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Make Payment - <?= APP_NAME ?></title>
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
                <a href="loan-details.php?id=<?= $loan['id'] ?>" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Back to Loan Details
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-credit-card me-2"></i>Make Payment</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        <i class="fas fa-home me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="payments.php">
                        <i class="fas fa-credit-card me-2"></i>Payments
                    </a>
                </li>
            </ul>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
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

            <div class="row">
                <!-- Payment Form -->
                <div class="col-lg-8">
                    <!-- Loan Information -->
                    <div class="card mb-4 animate__animated animate__fadeInLeft">
                        <div class="card-header bg-primary text-white">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-file-contract me-2"></i>
                                Loan #<?= htmlspecialchars($loan['loan_number']) ?>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <p><strong>Loan Type:</strong> <?= htmlspecialchars($loan['loan_type_name']) ?></p>
                                    <p><strong>Monthly Payment:</strong> <?= formatCurrency($monthlyPayment) ?></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Outstanding Balance:</strong> <span class="text-warning"><?= formatCurrency($loan['balance_remaining']) ?></span></p>
                                    <p><strong>Next Payment Date:</strong> <?= $loan['next_payment_date'] ? date('M j, Y', strtotime($loan['next_payment_date'])) : 'N/A' ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Form -->
                    <div class="card animate__animated animate__fadeInLeft animate__delay-1s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-credit-card me-2"></i>Payment Details
                            </h5>
                        </div>
                        <div class="card-body">
                            <!-- Payment Method Selection -->
                            <div class="row mb-4">
                                <div class="col-12">
                                    <h6>Select Payment Method</h6>
                                    <div class="payment-methods">
                                        <div class="payment-method-card active" onclick="selectPaymentMethod('paystack', this)">
                                            <input type="radio" name="payment_method" value="paystack" id="paystack" checked class="d-none">
                                            <div class="payment-method-content">
                                                <i class="fas fa-credit-card fa-2x text-primary mb-2"></i>
                                                <h6>Card Payment</h6>
                                                <small class="text-muted">Pay with Debit/Credit Card via Paystack</small>
                                                <div class="mt-2">
                                                    <img src="https://paystack.com/assets/img/payments/visa.png" alt="Visa" height="20" class="me-1">
                                                    <img src="https://paystack.com/assets/img/payments/mastercard.png" alt="Mastercard" height="20" class="me-1">
                                                    <img src="https://paystack.com/assets/img/payments/verve.png" alt="Verve" height="20">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Payment Form -->
                            <form method="POST" id="paymentForm">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                
                                <div class="row">
                                    <div class="col-md-8">
                                        <div class="form-floating mb-3">
                                            <input type="number" class="form-control" id="payment_amount" name="payment_amount" 
                                                   min="<?= $minimumPayment ?>" max="<?= $maximumPayment ?>" 
                                                   step="0.01" value="<?= $monthlyPayment ?>" required>
                                            <label for="payment_amount">Payment Amount (<?= CURRENCY_SYMBOL ?>)</label>
                                            <div class="form-text">
                                                Minimum: <?= formatCurrency($minimumPayment) ?> | 
                                                Maximum: <?= formatCurrency($maximumPayment) ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-floating mb-3">
                                            <select class="form-select" id="payment_type" name="payment_type">
                                                <option value="monthly_payment">Monthly Payment</option>
                                                <option value="partial_payment">Partial Payment</option>
                                                <option value="full_payment">Full Payment</option>
                                            </select>
                                            <label for="payment_type">Payment Type</label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quick Amount Buttons -->
                                <div class="mb-3">
                                    <label class="form-label">Quick Select:</label>
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-outline-primary" onclick="setAmount(<?= $minimumPayment ?>)">
                                            Minimum<br><small><?= formatCurrency($minimumPayment) ?></small>
                                        </button>
                                        <button type="button" class="btn btn-outline-success" onclick="setAmount(<?= $monthlyPayment ?>)">
                                            Monthly<br><small><?= formatCurrency($monthlyPayment) ?></small>
                                        </button>
                                        <button type="button" class="btn btn-outline-info" onclick="setAmount(<?= $maximumPayment ?>)">
                                            Full Balance<br><small><?= formatCurrency($maximumPayment) ?></small>
                                        </button>
                                    </div>
                                </div>

                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" id="agree_payment_terms" required>
                                    <label class="form-check-label" for="agree_payment_terms">
                                        I confirm the payment details above and authorize the transaction
                                    </label>
                                </div>

                                <div class="d-grid">
                                    <button type="submit" class="btn btn-success btn-lg" id="payButton">
                                        <i class="fas fa-lock me-2"></i>
                                        Proceed to Secure Payment
                                    </button>
                                </div>
                            </form>

                            <!-- Alternative Payment Methods -->
                            <div class="text-center mt-4">
                                <div class="divider">
                                    <span class="divider-text">Other Payment Methods</span>
                                </div>
                                <div class="row mt-3">
                                    <div class="col-md-6">
                                        <div class="card border">
                                            <div class="card-body text-center py-3">
                                                <i class="fas fa-university fa-2x text-info mb-2"></i>
                                                <h6>Bank Transfer</h6>
                                                <small class="text-muted">Transfer to our bank account</small>
                                                <br>
                                                <button class="btn btn-outline-info btn-sm mt-2" onclick="showBankDetails()">
                                                    View Details
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card border">
                                            <div class="card-body text-center py-3">
                                                <i class="fas fa-mobile-alt fa-2x text-success mb-2"></i>
                                                <h6>USSD Payment</h6>
                                                <small class="text-muted">Pay with your mobile phone</small>
                                                <br>
                                                <button class="btn btn-outline-success btn-sm mt-2" onclick="showUSSDCodes()">
                                                    View Codes
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Payment Summary & History -->
                <div class="col-lg-4">
                    <!-- Payment Summary -->
                    <div class="card mb-4 animate__animated animate__fadeInRight">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-calculator me-2"></i>Payment Summary
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="payment-summary">
                                <div class="summary-item">
                                    <span>Payment Amount:</span>
                                    <span class="fw-bold text-primary" id="summaryAmount"><?= formatCurrency($monthlyPayment) ?></span>
                                </div>
                                <div class="summary-item">
                                    <span>Transaction Fee:</span>
                                    <span class="text-muted" id="transactionFee">₦0.00</span>
                                </div>
                                <hr>
                                <div class="summary-item">
                                    <span class="fw-bold">Total:</span>
                                    <span class="fw-bold fs-5 text-success" id="totalAmount"><?= formatCurrency($monthlyPayment) ?></span>
                                </div>
                            </div>
                            
                            <div class="alert alert-info mt-3">
                                <small>
                                    <i class="fas fa-info-circle me-1"></i>
                                    After successful payment, your loan balance will be updated automatically.
                                </small>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Payments -->
                    <div class="card animate__animated animate__fadeInRight animate__delay-1s">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-history me-2"></i>Recent Payments
                            </h6>
                        </div>
                        <div class="card-body">
                            <?php if (empty($recentPayments)): ?>
                                <div class="text-center py-3">
                                    <i class="fas fa-receipt fa-2x text-muted mb-2"></i>
                                    <p class="text-muted small">No payments yet</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($recentPayments as $payment): ?>
                                    <div class="payment-history-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <div class="fw-bold"><?= formatCurrency($payment['amount']) ?></div>
                                                <small class="text-muted"><?= date('M j, Y', strtotime($payment['payment_date'])) ?></small>
                                            </div>
                                            <span class="badge bg-<?= 
                                                $payment['payment_status'] === 'completed' ? 'success' : 
                                                ($payment['payment_status'] === 'pending' ? 'warning' : 'danger')
                                            ?>">
                                                <?= ucfirst($payment['payment_status']) ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <div class="text-center mt-3">
                                    <a href="payments.php" class="btn btn-outline-primary btn-sm">
                                        View All Payments
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bank Details Modal -->
    <div class="modal fade" id="bankDetailsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bank Transfer Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Use your loan number as the payment reference
                    </div>
                    <table class="table table-borderless">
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
                        <tr>
                            <td><strong>Reference:</strong></td>
                            <td class="font-monospace"><?= $loan['loan_number'] ?></td>
                        </tr>
                    </table>
                    <div class="alert alert-warning">
                        <small><i class="fas fa-exclamation-triangle me-1"></i>
                        Please contact support after making the transfer for verification.</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        let paystackPublicKey = '<?= $paystackPublicKey ?>';
        
        function selectPaymentMethod(method, element) {
            document.querySelectorAll('.payment-method-card').forEach(card => {
                card.classList.remove('active');
            });
            element.classList.add('active');
            document.getElementById(method).checked = true;
        }
        
        function setAmount(amount) {
            document.getElementById('payment_amount').value = amount.toFixed(2);
            updateSummary();
        }
        
        function updateSummary() {
            const amount = parseFloat(document.getElementById('payment_amount').value) || 0;
            const fee = amount * 0.015; // 1.5% transaction fee (example)
            const total = amount + fee;
            
            document.getElementById('summaryAmount').textContent = formatCurrency(amount);
            document.getElementById('transactionFee').textContent = formatCurrency(fee);
            document.getElementById('totalAmount').textContent = formatCurrency(total);
        }
        
        function formatCurrency(amount) {
            return new Intl.NumberFormat('en-NG', {
                style: 'currency',
                currency: 'NGN',
                minimumFractionDigits: 2
            }).format(amount);
        }
        
        function showBankDetails() {
            new bootstrap.Modal(document.getElementById('bankDetailsModal')).show();
        }
        
        function showUSSDCodes() {
            dashboard.showModal('USSD Payment Codes', `
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Dial any of these codes from your registered phone number
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="card border mb-2">
                            <div class="card-body text-center py-2">
                                <img src="https://cdn.gtbank.com/assets/images/gtb-logo.png" alt="GTB" height="30" class="mb-1">
                                <div class="font-monospace fw-bold">*737#</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border mb-2">
                            <div class="card-body text-center py-2">
                                <img src="https://www.zenithbank.com/assets/images/zenith-logo.png" alt="Zenith" height="30" class="mb-1">
                                <div class="font-monospace fw-bold">*966#</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border mb-2">
                            <div class="card-body text-center py-2">
                                <img src="https://www.accessbankplc.com/assets/images/access-logo.png" alt="Access" height="30" class="mb-1">
                                <div class="font-monospace fw-bold">*901#</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card border mb-2">
                            <div class="card-body text-center py-2">
                                <img src="https://www.firstbanknigeria.com/assets/images/fbn-logo.png" alt="First Bank" height="30" class="mb-1">
                                <div class="font-monospace fw-bold">*894#</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="alert alert-warning mt-3">
                    <small><i class="fas fa-exclamation-triangle me-1"></i>
                    Follow the prompts and use loan number <strong><?= $loan['loan_number'] ?></strong> as reference</small>
                </div>
            `, 'modal-lg');
        }
        
        // Event listeners
        document.getElementById('payment_amount').addEventListener('input', updateSummary);
        
        document.getElementById('payment_type').addEventListener('change', function() {
            const paymentType = this.value;
            const amountInput = document.getElementById('payment_amount');
            
            if (paymentType === 'full_payment') {
                amountInput.value = <?= $maximumPayment ?>;
            } else {
                amountInput.value = <?= $monthlyPayment ?>;
            }
            updateSummary();
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateSummary();
            
            // Add payment method styles
            const style = document.createElement('style');
            style.textContent = `
                .payment-methods {
                    display: flex;
                    gap: 1rem;
                    flex-wrap: wrap;
                }
                .payment-method-card {
                    flex: 1;
                    min-width: 200px;
                    border: 2px solid #e9ecef;
                    border-radius: 10px;
                    padding: 1rem;
                    text-align: center;
                    cursor: pointer;
                    transition: all 0.3s ease;
                }
                .payment-method-card:hover {
                    border-color: #3498db;
                    box-shadow: 0 4px 8px rgba(52, 152, 219, 0.2);
                }
                .payment-method-card.active {
                    border-color: #3498db;
                    background-color: rgba(52, 152, 219, 0.05);
                }
                .payment-summary .summary-item {
                    display: flex;
                    justify-content: space-between;
                    padding: 0.5rem 0;
                }
                .payment-history-item {
                    padding: 0.75rem 0;
                    border-bottom: 1px solid #e9ecef;
                }
                .payment-history-item:last-child {
                    border-bottom: none;
                }
                .divider {
                    text-align: center;
                    position: relative;
                    margin: 1rem 0;
                }
                .divider:before {
                    content: '';
                    position: absolute;
                    top: 50%;
                    left: 0;
                    right: 0;
                    height: 1px;
                    background: #dee2e6;
                }
                .divider-text {
                    background: white;
                    padding: 0 1rem;
                    color: #6c757d;
                    font-size: 0.875rem;
                    position: relative;
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>