<?php
require_once '../config/config.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect('/loanapp/dashboard/');
}

$errors = [];
$success = '';
$formData = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        // Sanitize input data
        $formData = [
            'username' => sanitizeInput($_POST['username'] ?? ''),
            'email' => sanitizeInput($_POST['email'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'confirm_password' => $_POST['confirm_password'] ?? '',
            'first_name' => sanitizeInput($_POST['first_name'] ?? ''),
            'last_name' => sanitizeInput($_POST['last_name'] ?? ''),
            'phone' => sanitizeInput($_POST['phone'] ?? ''),
            'address' => sanitizeInput($_POST['address'] ?? ''),
            'date_of_birth' => sanitizeInput($_POST['date_of_birth'] ?? ''),
            'gender' => sanitizeInput($_POST['gender'] ?? ''),
            'occupation' => sanitizeInput($_POST['occupation'] ?? ''),
            'monthly_income' => floatval($_POST['monthly_income'] ?? 0),
            'identification_type' => sanitizeInput($_POST['identification_type'] ?? ''),
            'identification_number' => sanitizeInput($_POST['identification_number'] ?? '')
        ];

        // Validation
        if (empty($formData['username'])) {
            $errors[] = 'Username is required.';
        } elseif (strlen($formData['username']) < 3) {
            $errors[] = 'Username must be at least 3 characters long.';
        }

        if (empty($formData['email'])) {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (empty($formData['password'])) {
            $errors[] = 'Password is required.';
        } elseif (strlen($formData['password']) < 6) {
            $errors[] = 'Password must be at least 6 characters long.';
        }

        if ($formData['password'] !== $formData['confirm_password']) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($formData['first_name'])) {
            $errors[] = 'First name is required.';
        }

        if (empty($formData['last_name'])) {
            $errors[] = 'Last name is required.';
        }

        if (empty($formData['phone'])) {
            $errors[] = 'Phone number is required.';
        }

        if (empty($formData['date_of_birth'])) {
            $errors[] = 'Date of birth is required.';
        }

        // Check if username or email already exists
        if (empty($errors)) {
            $db = getDB();
            
            $existingUser = $db->fetchRow(
                "SELECT id FROM users WHERE username = ? OR email = ?",
                [$formData['username'], $formData['email']]
            );

            if ($existingUser) {
                $errors[] = 'Username or email already exists.';
            }
        }

        // Create user if no errors
        if (empty($errors)) {
            try {
                $hashedPassword = password_hash($formData['password'], PASSWORD_DEFAULT);
                $verificationToken = bin2hex(random_bytes(32));

                $userId = $db->insert(
                    "INSERT INTO users (username, email, password, first_name, last_name, phone, address, 
                     date_of_birth, gender, occupation, monthly_income, identification_type, 
                     identification_number, verification_token) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $formData['username'], $formData['email'], $hashedPassword, $formData['first_name'],
                        $formData['last_name'], $formData['phone'], $formData['address'], $formData['date_of_birth'],
                        $formData['gender'], $formData['occupation'], $formData['monthly_income'],
                        $formData['identification_type'], $formData['identification_number'], $verificationToken
                    ]
                );

                if ($userId) {
                    // Log the registration
                    logActivity("New user registered: {$formData['username']} ({$formData['email']})");
                    
                    // Create welcome notification
                    $db->insert(
                        "INSERT INTO notifications (user_id, title, message, type) 
                         VALUES (?, ?, ?, ?)",
                        [
                            $userId,
                            'Welcome to ' . APP_NAME,
                            'Your account has been created successfully. You can now apply for loans.',
                            'success'
                        ]
                    );

                    $success = 'Registration successful! You can now log in with your credentials.';
                    $formData = []; // Clear form data
                }
            } catch (Exception $e) {
                logActivity("Registration error: " . $e->getMessage(), 'ERROR');
                $errors[] = 'Registration failed. Please try again.';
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
    <title>Register - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --accent-color: #e74c3c;
            --success-color: #27ae60;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .register-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        
        .register-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            overflow: hidden;
            max-width: 800px;
            width: 100%;
        }
        
        .register-header {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem;
            text-align: center;
        }
        
        .register-body {
            padding: 2rem;
        }
        
        .form-floating {
            margin-bottom: 1rem;
        }
        
        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
        }
        
        .btn-register {
            background: linear-gradient(45deg, var(--secondary-color), #2980b9);
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 50px;
            color: white;
            transition: all 0.3s ease;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(52, 152, 219, 0.3);
            color: white;
        }
        
        .form-step {
            display: none;
        }
        
        .form-step.active {
            display: block;
            animation: fadeInRight 0.5s ease;
        }
        
        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 2rem;
        }
        
        .step {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #dee2e6;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 10px;
            font-weight: bold;
            transition: all 0.3s ease;
        }
        
        .step.active {
            background: var(--secondary-color);
            color: white;
            transform: scale(1.1);
        }
        
        .step.completed {
            background: var(--success-color);
            color: white;
        }
        
        .step-line {
            width: 50px;
            height: 2px;
            background: #dee2e6;
            margin-top: 19px;
            transition: all 0.3s ease;
        }
        
        .step-line.active {
            background: var(--secondary-color);
        }
        
        @keyframes fadeInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        .alert {
            border-radius: 15px;
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .alert-success {
            background: linear-gradient(45deg, #27ae60, #2ecc71);
            color: white;
        }
        
        .alert-danger {
            background: linear-gradient(45deg, #e74c3c, #c0392b);
            color: white;
        }
        
        .password-strength {
            height: 5px;
            background: #dee2e6;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            transition: all 0.3s ease;
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="container">
            <div class="register-card animate__animated animate__fadeInUp">
                <div class="register-header">
                    <h2><i class="fas fa-user-plus me-2"></i>Create Account</h2>
                    <p class="mb-0">Join thousands of satisfied customers</p>
                </div>
                
                <div class="register-body">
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
                            <br>
                            <a href="login.php" class="text-white fw-bold">Click here to login</a>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="registrationForm">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                        
                        <!-- Step Indicator -->
                        <div class="step-indicator">
                            <div class="step active" id="step1">1</div>
                            <div class="step-line" id="line1"></div>
                            <div class="step" id="step2">2</div>
                            <div class="step-line" id="line2"></div>
                            <div class="step" id="step3">3</div>
                        </div>

                        <!-- Step 1: Basic Information -->
                        <div class="form-step active" id="formStep1">
                            <h5 class="mb-3"><i class="fas fa-user me-2"></i>Basic Information</h5>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="username" name="username" 
                                               value="<?= htmlspecialchars($formData['username'] ?? '') ?>" required>
                                        <label for="username"><i class="fas fa-user me-2"></i>Username</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?= htmlspecialchars($formData['email'] ?? '') ?>" required>
                                        <label for="email"><i class="fas fa-envelope me-2"></i>Email Address</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="password" class="form-control" id="password" name="password" required>
                                        <label for="password"><i class="fas fa-lock me-2"></i>Password</label>
                                    </div>
                                    <div class="password-strength">
                                        <div class="password-strength-bar" id="passwordStrengthBar"></div>
                                    </div>
                                    <small class="text-muted" id="passwordStrengthText">Password strength</small>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                        <label for="confirm_password"><i class="fas fa-lock me-2"></i>Confirm Password</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="text-end">
                                <button type="button" class="btn btn-register" onclick="nextStep(2)">
                                    Next <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Step 2: Personal Information -->
                        <div class="form-step" id="formStep2">
                            <h5 class="mb-3"><i class="fas fa-id-card me-2"></i>Personal Information</h5>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="first_name" name="first_name" 
                                               value="<?= htmlspecialchars($formData['first_name'] ?? '') ?>" required>
                                        <label for="first_name"><i class="fas fa-user me-2"></i>First Name</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="last_name" name="last_name" 
                                               value="<?= htmlspecialchars($formData['last_name'] ?? '') ?>" required>
                                        <label for="last_name"><i class="fas fa-user me-2"></i>Last Name</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?= htmlspecialchars($formData['phone'] ?? '') ?>" required>
                                        <label for="phone"><i class="fas fa-phone me-2"></i>Phone Number</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                               value="<?= htmlspecialchars($formData['date_of_birth'] ?? '') ?>" required>
                                        <label for="date_of_birth"><i class="fas fa-calendar me-2"></i>Date of Birth</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-floating">
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <option value="male" <?= ($formData['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                                    <option value="female" <?= ($formData['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                                    <option value="other" <?= ($formData['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                                </select>
                                <label for="gender"><i class="fas fa-venus-mars me-2"></i>Gender</label>
                            </div>
                            
                            <div class="form-floating">
                                <textarea class="form-control" id="address" name="address" style="height: 100px"><?= htmlspecialchars($formData['address'] ?? '') ?></textarea>
                                <label for="address"><i class="fas fa-map-marker-alt me-2"></i>Address</label>
                            </div>
                            
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(1)">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </button>
                                <button type="button" class="btn btn-register" onclick="nextStep(3)">
                                    Next <i class="fas fa-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Step 3: Employment & Identification -->
                        <div class="form-step" id="formStep3">
                            <h5 class="mb-3"><i class="fas fa-briefcase me-2"></i>Employment & Identification</h5>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="occupation" name="occupation" 
                                               value="<?= htmlspecialchars($formData['occupation'] ?? '') ?>">
                                        <label for="occupation"><i class="fas fa-briefcase me-2"></i>Occupation</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="number" class="form-control" id="monthly_income" name="monthly_income" 
                                               value="<?= $formData['monthly_income'] ?? '' ?>" step="0.01" min="0">
                                        <label for="monthly_income"><i class="fas fa-money-bill me-2"></i>Monthly Income (<?= CURRENCY_SYMBOL ?>)</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <select class="form-select" id="identification_type" name="identification_type">
                                            <option value="">Select ID Type</option>
                                            <option value="national_id" <?= ($formData['identification_type'] ?? '') === 'national_id' ? 'selected' : '' ?>>National ID</option>
                                            <option value="passport" <?= ($formData['identification_type'] ?? '') === 'passport' ? 'selected' : '' ?>>Passport</option>
                                            <option value="drivers_license" <?= ($formData['identification_type'] ?? '') === 'drivers_license' ? 'selected' : '' ?>>Driver's License</option>
                                        </select>
                                        <label for="identification_type"><i class="fas fa-id-card me-2"></i>Identification Type</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="identification_number" name="identification_number" 
                                               value="<?= htmlspecialchars($formData['identification_number'] ?? '') ?>">
                                        <label for="identification_number"><i class="fas fa-hashtag me-2"></i>ID Number</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="terms" name="terms" required>
                                <label class="form-check-label" for="terms">
                                    I agree to the <a href="#" class="text-decoration-none">Terms and Conditions</a> 
                                    and <a href="#" class="text-decoration-none">Privacy Policy</a>
                                </label>
                            </div>
                            
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-outline-secondary" onclick="prevStep(2)">
                                    <i class="fas fa-arrow-left me-2"></i>Previous
                                </button>
                                <button type="submit" class="btn btn-register">
                                    <i class="fas fa-user-plus me-2"></i>Create Account
                                </button>
                            </div>
                        </div>
                    </form>
                    
                    <div class="text-center mt-3">
                        <p class="mb-0">Already have an account? <a href="login.php" class="text-decoration-none fw-bold">Login here</a></p>
                        <a href="/loanapp/" class="text-decoration-none text-muted">
                            <i class="fas fa-arrow-left me-2"></i>Back to Home
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentStep = 1;

        function nextStep(step) {
            if (validateCurrentStep()) {
                // Hide current step
                document.getElementById(`formStep${currentStep}`).classList.remove('active');
                document.getElementById(`step${currentStep}`).classList.remove('active');
                document.getElementById(`step${currentStep}`).classList.add('completed');
                
                if (currentStep < 3) {
                    document.getElementById(`line${currentStep}`).classList.add('active');
                }

                // Show next step
                currentStep = step;
                document.getElementById(`formStep${currentStep}`).classList.add('active');
                document.getElementById(`step${currentStep}`).classList.add('active');
            }
        }

        function prevStep(step) {
            // Hide current step
            document.getElementById(`formStep${currentStep}`).classList.remove('active');
            document.getElementById(`step${currentStep}`).classList.remove('active');
            
            if (currentStep > 1) {
                document.getElementById(`line${currentStep - 1}`).classList.remove('active');
            }

            // Show previous step
            currentStep = step;
            document.getElementById(`formStep${currentStep}`).classList.add('active');
            document.getElementById(`step${currentStep}`).classList.add('active');
            document.getElementById(`step${currentStep}`).classList.remove('completed');
        }

        function validateCurrentStep() {
            const stepDiv = document.getElementById(`formStep${currentStep}`);
            const requiredInputs = stepDiv.querySelectorAll('input[required], select[required]');
            let isValid = true;

            requiredInputs.forEach(input => {
                if (!input.value.trim()) {
                    input.classList.add('is-invalid');
                    isValid = false;
                } else {
                    input.classList.remove('is-invalid');
                }
            });

            // Additional validation for step 1
            if (currentStep === 1) {
                const password = document.getElementById('password').value;
                const confirmPassword = document.getElementById('confirm_password').value;
                
                if (password !== confirmPassword) {
                    document.getElementById('confirm_password').classList.add('is-invalid');
                    isValid = false;
                }
            }

            return isValid;
        }

        // Password strength checker
        function checkPasswordStrength(password) {
            let strength = 0;
            let feedback = 'Weak';
            let color = '#e74c3c';

            if (password.length >= 6) strength += 1;
            if (password.match(/[a-z]/)) strength += 1;
            if (password.match(/[A-Z]/)) strength += 1;
            if (password.match(/[0-9]/)) strength += 1;
            if (password.match(/[^A-Za-z0-9]/)) strength += 1;

            switch (strength) {
                case 0:
                case 1:
                    feedback = 'Very Weak';
                    color = '#e74c3c';
                    break;
                case 2:
                    feedback = 'Weak';
                    color = '#f39c12';
                    break;
                case 3:
                    feedback = 'Fair';
                    color = '#f1c40f';
                    break;
                case 4:
                    feedback = 'Good';
                    color = '#27ae60';
                    break;
                case 5:
                    feedback = 'Strong';
                    color = '#16a085';
                    break;
            }

            return { strength: (strength / 5) * 100, feedback, color };
        }

        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const result = checkPasswordStrength(password);
            
            const strengthBar = document.getElementById('passwordStrengthBar');
            const strengthText = document.getElementById('passwordStrengthText');
            
            strengthBar.style.width = result.strength + '%';
            strengthBar.style.backgroundColor = result.color;
            strengthText.textContent = result.feedback;
            strengthText.style.color = result.color;
        });

        // Real-time validation
        document.querySelectorAll('input[required], select[required]').forEach(input => {
            input.addEventListener('blur', function() {
                if (!this.value.trim()) {
                    this.classList.add('is-invalid');
                } else {
                    this.classList.remove('is-invalid');
                }
            });
        });

        // Confirm password validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (password !== confirmPassword && confirmPassword.length > 0) {
                this.classList.add('is-invalid');
            } else {
                this.classList.remove('is-invalid');
            }
        });
    </script>
</body>
</html>