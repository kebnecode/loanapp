<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Get loan types
$loanTypes = $db->fetchAll("SELECT * FROM loan_types WHERE is_active = 1 ORDER BY name");

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        // Sanitize input
        $loanTypeId = intval($_POST['loan_type_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $duration = intval($_POST['duration_months'] ?? 0);
        $purpose = sanitizeInput($_POST['purpose'] ?? '');

        // Get loan type details
        $loanType = null;
        if ($loanTypeId > 0) {
            $loanType = $db->fetchRow(
                "SELECT * FROM loan_types WHERE id = ? AND is_active = 1",
                [$loanTypeId]
            );
        }

        // Validation
        if (!$loanType) {
            $errors[] = 'Please select a valid loan type.';
        }

        if ($amount <= 0) {
            $errors[] = 'Please enter a valid loan amount.';
        } elseif ($loanType && ($amount < $loanType['min_amount'] || $amount > $loanType['max_amount'])) {
            $errors[] = sprintf('Loan amount must be between %s and %s for this loan type.', 
                formatCurrency($loanType['min_amount']), formatCurrency($loanType['max_amount']));
        }

        if ($duration <= 0) {
            $errors[] = 'Please enter a valid duration.';
        } elseif ($loanType && $duration > $loanType['max_duration_months']) {
            $errors[] = sprintf('Maximum duration for this loan type is %d months.', $loanType['max_duration_months']);
        }

        if (empty($purpose)) {
            $errors[] = 'Please provide the purpose of the loan.';
        }

        // Check if user has any pending/active loans (optional business rule)
        $existingLoan = $db->fetchRow(
            "SELECT id FROM loans WHERE user_id = ? AND status IN ('pending', 'active') LIMIT 1",
            [$userId]
        );

        if ($existingLoan) {
            $errors[] = 'You already have a pending or active loan. Please complete it before applying for a new one.';
        }

        // Calculate loan details
        if (empty($errors) && $loanType) {
            $interestRate = $loanType['interest_rate'];
            $monthlyPayment = calculateMonthlyPayment($amount, $interestRate, $duration);
            $totalAmount = $monthlyPayment * $duration;
            $processingFee = ($amount * $loanType['processing_fee_percentage']) / 100;
            $loanNumber = generateLoanNumber();

            try {
                $db->beginTransaction();

                // Create loan record
                $loanId = $db->insert(
                    "INSERT INTO loans (
                        user_id, loan_type_id, loan_number, amount, interest_rate, 
                        duration_months, monthly_payment, total_amount, processing_fee, 
                        purpose, status, balance_remaining
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $userId, $loanTypeId, $loanNumber, $amount, $interestRate,
                        $duration, $monthlyPayment, $totalAmount, $processingFee,
                        $purpose, LOAN_STATUS_PENDING, $totalAmount
                    ]
                );

                // Create notification for user
                $db->insert(
                    "INSERT INTO notifications (user_id, title, message, type, related_loan_id) 
                     VALUES (?, ?, ?, ?, ?)",
                    [
                        $userId,
                        'Loan Application Submitted',
                        "Your loan application #{$loanNumber} for " . formatCurrency($amount) . " has been submitted successfully and is under review.",
                        'info',
                        $loanId
                    ]
                );

                // Create notification for admins
                $admins = $db->fetchAll("SELECT id FROM users WHERE role = 'admin'");
                foreach ($admins as $admin) {
                    $db->insert(
                        "INSERT INTO notifications (user_id, title, message, type, related_loan_id) 
                         VALUES (?, ?, ?, ?, ?)",
                        [
                            $admin['id'],
                            'New Loan Application',
                            "A new loan application #{$loanNumber} for " . formatCurrency($amount) . " has been submitted by " . $_SESSION['first_name'] . " " . $_SESSION['last_name'] . ".",
                            'warning',
                            $loanId
                        ]
                    );
                }

                $db->commit();

                logActivity("User submitted loan application: #{$loanNumber} for " . formatCurrency($amount));

                $success = "Your loan application has been submitted successfully! Application number: {$loanNumber}";

            } catch (Exception $e) {
                $db->rollback();
                logActivity("Error submitting loan application: " . $e->getMessage(), 'ERROR');
                $errors[] = 'An error occurred while submitting your application. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply for Loan - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation (same as dashboard) -->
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
                    <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-plus-circle me-2"></i>Apply for Loan</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        <i class="fas fa-home me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="apply-loan.php">
                        <i class="fas fa-plus-circle me-2"></i>Apply for Loan
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="calculator.php">
                        <i class="fas fa-calculator me-2"></i>Loan Calculator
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
                    <div class="mt-2">
                        <a href="loans.php" class="btn btn-success btn-sm me-2">View My Loans</a>
                        <a href="index.php" class="btn btn-outline-success btn-sm">Back to Dashboard</a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row">
                <!-- Loan Application Form -->
                <div class="col-lg-8">
                    <div class="card animate__animated animate__fadeInLeft">
                        <div class="card-header">
                            <h4 class="card-title">
                                <i class="fas fa-file-alt me-2"></i>Loan Application Form
                            </h4>
                            <p class="text-muted mb-0">Fill out the form below to apply for a loan</p>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="loanApplicationForm">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                
                                <!-- Step 1: Loan Type -->
                                <div class="form-step active" id="step1">
                                    <h5 class="mb-3">
                                        <span class="badge bg-primary rounded-pill me-2">1</span>
                                        Choose Loan Type
                                    </h5>
                                    
                                    <div class="row">
                                        <?php foreach ($loanTypes as $type): ?>
                                            <div class="col-md-6 mb-3">
                                                <div class="loan-type-card" onclick="selectLoanType(<?= $type['id'] ?>, this)">
                                                    <input type="radio" name="loan_type_id" value="<?= $type['id'] ?>" 
                                                           id="loan_type_<?= $type['id'] ?>" class="d-none">
                                                    <label for="loan_type_<?= $type['id'] ?>" class="w-100">
                                                        <div class="loan-type-header">
                                                            <h6><?= htmlspecialchars($type['name']) ?></h6>
                                                            <small class="text-primary"><?= $type['interest_rate'] ?>% Annual Rate</small>
                                                        </div>
                                                        <div class="loan-type-body">
                                                            <p class="text-muted small"><?= htmlspecialchars($type['description']) ?></p>
                                                            <div class="loan-type-details">
                                                                <div class="d-flex justify-content-between">
                                                                    <span>Amount Range:</span>
                                                                    <strong><?= formatCurrency($type['min_amount']) ?> - <?= formatCurrency($type['max_amount']) ?></strong>
                                                                </div>
                                                                <div class="d-flex justify-content-between">
                                                                    <span>Max Duration:</span>
                                                                    <strong><?= $type['max_duration_months'] ?> months</strong>
                                                                </div>
                                                                <div class="d-flex justify-content-between">
                                                                    <span>Processing Fee:</span>
                                                                    <strong><?= $type['processing_fee_percentage'] ?>%</strong>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <div class="text-end">
                                        <button type="button" class="btn btn-primary" onclick="nextStep(2)" disabled id="nextBtn1">
                                            Next <i class="fas fa-arrow-right ms-1"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Step 2: Loan Details -->
                                <div class="form-step" id="step2">
                                    <h5 class="mb-3">
                                        <span class="badge bg-primary rounded-pill me-2">2</span>
                                        Loan Details
                                    </h5>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-floating mb-3">
                                                <input type="number" class="form-control" id="amount" name="amount" 
                                                       placeholder="Loan Amount" min="0" step="0.01" required>
                                                <label for="amount">Loan Amount (<?= CURRENCY_SYMBOL ?>)</label>
                                                <div class="form-text" id="amountRange"></div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-floating mb-3">
                                                <select class="form-select" id="duration_months" name="duration_months" required>
                                                    <option value="">Select Duration</option>
                                                </select>
                                                <label for="duration_months">Duration (Months)</label>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-floating mb-3">
                                        <textarea class="form-control" id="purpose" name="purpose" 
                                                  style="height: 100px" placeholder="Purpose" required></textarea>
                                        <label for="purpose">Purpose of Loan</label>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between">
                                        <button type="button" class="btn btn-outline-secondary" onclick="prevStep(1)">
                                            <i class="fas fa-arrow-left me-1"></i> Previous
                                        </button>
                                        <button type="button" class="btn btn-primary" onclick="nextStep(3)" id="nextBtn2">
                                            Next <i class="fas fa-arrow-right ms-1"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Step 3: Review & Submit -->
                                <div class="form-step" id="step3">
                                    <h5 class="mb-3">
                                        <span class="badge bg-primary rounded-pill me-2">3</span>
                                        Review & Submit
                                    </h5>
                                    
                                    <div class="review-section mb-4">
                                        <h6>Loan Summary</h6>
                                        <div class="table-responsive">
                                            <table class="table table-bordered">
                                                <tr>
                                                    <td><strong>Loan Type:</strong></td>
                                                    <td id="reviewLoanType">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Loan Amount:</strong></td>
                                                    <td id="reviewAmount">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Duration:</strong></td>
                                                    <td id="reviewDuration">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Interest Rate:</strong></td>
                                                    <td id="reviewInterestRate">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Monthly Payment:</strong></td>
                                                    <td id="reviewMonthlyPayment">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Total Amount:</strong></td>
                                                    <td id="reviewTotalAmount">-</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Processing Fee:</strong></td>
                                                    <td id="reviewProcessingFee">-</td>
                                                </tr>
                                            </table>
                                        </div>
                                    </div>
                                    
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" id="agree_terms" required>
                                        <label class="form-check-label" for="agree_terms">
                                            I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms and Conditions</a>
                                            and understand the loan repayment obligations.
                                        </label>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between">
                                        <button type="button" class="btn btn-outline-secondary" onclick="prevStep(2)">
                                            <i class="fas fa-arrow-left me-1"></i> Previous
                                        </button>
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-paper-plane me-1"></i> Submit Application
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Loan Calculator -->
                <div class="col-lg-4">
                    <div class="card animate__animated animate__fadeInRight">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-calculator me-2"></i>Loan Calculator
                            </h5>
                        </div>
                        <div class="card-body">
                            <div id="calculatorResults">
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-calculator fa-3x mb-3"></i>
                                    <p>Select loan type and enter details to see calculations</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Loan Types Info -->
                    <div class="card mt-3">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-info-circle me-2"></i>Required Documents
                            </h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled">
                                <li><i class="fas fa-check text-success me-2"></i>Valid ID (National ID/Passport/Driver's License)</li>
                                <li><i class="fas fa-check text-success me-2"></i>Proof of Income</li>
                                <li><i class="fas fa-check text-success me-2"></i>Bank Statement (Last 3 months)</li>
                                <li><i class="fas fa-check text-success me-2"></i>Passport Photograph</li>
                            </ul>
                            <div class="alert alert-info mt-3">
                                <small><i class="fas fa-info-circle me-1"></i>
                                Documents can be uploaded after loan approval.</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Terms Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Terms and Conditions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6>Loan Agreement Terms</h6>
                    <p>By applying for this loan, you agree to the following terms:</p>
                    <ol>
                        <li>You will repay the loan according to the agreed schedule.</li>
                        <li>Late payments may incur additional fees.</li>
                        <li>The loan is subject to our standard terms and conditions.</li>
                        <li>All information provided must be accurate and verifiable.</li>
                        <li>We reserve the right to approve or reject any loan application.</li>
                    </ol>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
        let currentStep = 1;
        let selectedLoanType = null;
        let loanTypes = <?= json_encode($loanTypes) ?>;
        
        function selectLoanType(typeId, element) {
            // Remove previous selection
            document.querySelectorAll('.loan-type-card').forEach(card => {
                card.classList.remove('selected');
            });
            
            // Add selection to current card
            element.classList.add('selected');
            document.getElementById(`loan_type_${typeId}`).checked = true;
            
            // Store selected loan type
            selectedLoanType = loanTypes.find(type => type.id == typeId);
            
            // Enable next button
            document.getElementById('nextBtn1').disabled = false;
            
            // Update amount range and duration options
            updateLoanDetails();
        }
        
        function updateLoanDetails() {
            if (!selectedLoanType) return;
            
            const amountInput = document.getElementById('amount');
            const durationSelect = document.getElementById('duration_months');
            const amountRange = document.getElementById('amountRange');
            
            // Update amount constraints
            amountInput.min = selectedLoanType.min_amount;
            amountInput.max = selectedLoanType.max_amount;
            amountRange.textContent = `Range: ${formatCurrency(selectedLoanType.min_amount)} - ${formatCurrency(selectedLoanType.max_amount)}`;
            
            // Update duration options
            durationSelect.innerHTML = '<option value="">Select Duration</option>';
            for (let i = 1; i <= selectedLoanType.max_duration_months; i++) {
                const option = document.createElement('option');
                option.value = i;
                option.textContent = `${i} month${i > 1 ? 's' : ''}`;
                durationSelect.appendChild(option);
            }
        }
        
        function nextStep(step) {
            if (validateCurrentStep()) {
                document.getElementById(`step${currentStep}`).classList.remove('active');
                currentStep = step;
                document.getElementById(`step${currentStep}`).classList.add('active');
                
                if (step === 3) {
                    updateReview();
                }
            }
        }
        
        function prevStep(step) {
            document.getElementById(`step${currentStep}`).classList.remove('active');
            currentStep = step;
            document.getElementById(`step${currentStep}`).classList.add('active');
        }
        
        function validateCurrentStep() {
            if (currentStep === 1) {
                return selectedLoanType !== null;
            } else if (currentStep === 2) {
                const amount = parseFloat(document.getElementById('amount').value);
                const duration = parseInt(document.getElementById('duration_months').value);
                const purpose = document.getElementById('purpose').value.trim();
                
                if (!amount || amount < selectedLoanType.min_amount || amount > selectedLoanType.max_amount) {
                    alert('Please enter a valid amount within the allowed range.');
                    return false;
                }
                
                if (!duration || duration > selectedLoanType.max_duration_months) {
                    alert('Please select a valid duration.');
                    return false;
                }
                
                if (!purpose) {
                    alert('Please provide the purpose of the loan.');
                    return false;
                }
                
                return true;
            }
            return true;
        }
        
        function updateReview() {
            if (!selectedLoanType) return;
            
            const amount = parseFloat(document.getElementById('amount').value);
            const duration = parseInt(document.getElementById('duration_months').value);
            const purpose = document.getElementById('purpose').value;
            
            const monthlyPayment = calculateMonthlyPayment(amount, selectedLoanType.interest_rate, duration);
            const totalAmount = monthlyPayment * duration;
            const processingFee = (amount * selectedLoanType.processing_fee_percentage) / 100;
            
            document.getElementById('reviewLoanType').textContent = selectedLoanType.name;
            document.getElementById('reviewAmount').textContent = formatCurrency(amount);
            document.getElementById('reviewDuration').textContent = `${duration} month${duration > 1 ? 's' : ''}`;
            document.getElementById('reviewInterestRate').textContent = `${selectedLoanType.interest_rate}% per annum`;
            document.getElementById('reviewMonthlyPayment').textContent = formatCurrency(monthlyPayment);
            document.getElementById('reviewTotalAmount').textContent = formatCurrency(totalAmount);
            document.getElementById('reviewProcessingFee').textContent = formatCurrency(processingFee);
            
            // Update calculator
            updateCalculator();
        }
        
        function updateCalculator() {
            if (!selectedLoanType) return;
            
            const amount = parseFloat(document.getElementById('amount').value) || 0;
            const duration = parseInt(document.getElementById('duration_months').value) || 0;
            
            if (amount > 0 && duration > 0) {
                const monthlyPayment = calculateMonthlyPayment(amount, selectedLoanType.interest_rate, duration);
                const totalAmount = monthlyPayment * duration;
                const totalInterest = totalAmount - amount;
                const processingFee = (amount * selectedLoanType.processing_fee_percentage) / 100;
                
                document.getElementById('calculatorResults').innerHTML = `
                    <div class="calculator-result">
                        <div class="result-item">
                            <span class="result-label">Monthly Payment:</span>
                            <span class="result-value text-primary">${formatCurrency(monthlyPayment)}</span>
                        </div>
                        <div class="result-item">
                            <span class="result-label">Total Amount:</span>
                            <span class="result-value">${formatCurrency(totalAmount)}</span>
                        </div>
                        <div class="result-item">
                            <span class="result-label">Total Interest:</span>
                            <span class="result-value">${formatCurrency(totalInterest)}</span>
                        </div>
                        <div class="result-item">
                            <span class="result-label">Processing Fee:</span>
                            <span class="result-value">${formatCurrency(processingFee)}</span>
                        </div>
                    </div>
                `;
            }
        }
        
        function calculateMonthlyPayment(principal, annualRate, months) {
            const monthlyRate = annualRate / 100 / 12;
            if (monthlyRate === 0) {
                return principal / months;
            }
            return principal * (monthlyRate * Math.pow(1 + monthlyRate, months)) / (Math.pow(1 + monthlyRate, months) - 1);
        }
        
        function formatCurrency(amount) {
            return new Intl.NumberFormat('en-NG', {
                style: 'currency',
                currency: 'NGN',
                minimumFractionDigits: 2
            }).format(amount);
        }
        
        // Event listeners
        document.getElementById('amount').addEventListener('input', updateCalculator);
        document.getElementById('duration_months').addEventListener('change', updateCalculator);
        
        // Initialize sidebar
        document.addEventListener('DOMContentLoaded', function() {
            // Add loan type card styles
            const style = document.createElement('style');
            style.textContent = `
                .loan-type-card {
                    border: 2px solid #e9ecef;
                    border-radius: 10px;
                    padding: 1rem;
                    cursor: pointer;
                    transition: all 0.3s ease;
                    height: 100%;
                }
                .loan-type-card:hover {
                    border-color: #3498db;
                    box-shadow: 0 4px 8px rgba(52, 152, 219, 0.2);
                }
                .loan-type-card.selected {
                    border-color: #3498db;
                    background-color: rgba(52, 152, 219, 0.05);
                }
                .loan-type-header h6 {
                    margin-bottom: 0.5rem;
                    color: #2c3e50;
                }
                .loan-type-details {
                    margin-top: 0.5rem;
                    font-size: 0.875rem;
                }
                .calculator-result .result-item {
                    display: flex;
                    justify-content: space-between;
                    padding: 0.5rem 0;
                    border-bottom: 1px solid #e9ecef;
                }
                .calculator-result .result-item:last-child {
                    border-bottom: none;
                }
                .result-value {
                    font-weight: 600;
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>