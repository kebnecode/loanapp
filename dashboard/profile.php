<?php
require_once '../config/config.php';

// Ensure user is logged in
requireLogin();

$db = getDB();
$userId = $_SESSION['user_id'];

// Get user information
$user = $db->fetchRow(
    "SELECT * FROM users WHERE id = ?",
    [$userId]
);

if (!$user) {
    redirect('../auth/logout.php');
    exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        if ($action === 'update_profile') {
            // Update profile information
            $firstName = sanitizeInput($_POST['first_name'] ?? '');
            $lastName = sanitizeInput($_POST['last_name'] ?? '');
            $phone = sanitizeInput($_POST['phone'] ?? '');
            $address = sanitizeInput($_POST['address'] ?? '');
            $dateOfBirth = sanitizeInput($_POST['date_of_birth'] ?? '');
            $gender = sanitizeInput($_POST['gender'] ?? '');
            $occupation = sanitizeInput($_POST['occupation'] ?? '');
            $monthlyIncome = floatval($_POST['monthly_income'] ?? 0);
            $identificationType = sanitizeInput($_POST['identification_type'] ?? '');
            $identificationNumber = sanitizeInput($_POST['identification_number'] ?? '');

            // Validation
            if (empty($firstName)) {
                $errors[] = 'First name is required.';
            }
            if (empty($lastName)) {
                $errors[] = 'Last name is required.';
            }
            if (empty($phone)) {
                $errors[] = 'Phone number is required.';
            }

            if (empty($errors)) {
                try {
                    $updated = $db->update(
                        "UPDATE users SET 
                         first_name = ?, last_name = ?, phone = ?, address = ?, 
                         date_of_birth = ?, gender = ?, occupation = ?, monthly_income = ?,
                         identification_type = ?, identification_number = ?, updated_at = NOW()
                         WHERE id = ?",
                        [
                            $firstName, $lastName, $phone, $address, $dateOfBirth,
                            $gender, $occupation, $monthlyIncome, $identificationType,
                            $identificationNumber, $userId
                        ]
                    );

                    if ($updated) {
                        // Update session data
                        $_SESSION['first_name'] = $firstName;
                        $_SESSION['last_name'] = $lastName;
                        
                        // Refresh user data
                        $user = $db->fetchRow("SELECT * FROM users WHERE id = ?", [$userId]);
                        
                        logActivity("User updated profile information");
                        $success = 'Profile updated successfully!';
                    } else {
                        $errors[] = 'No changes were made to your profile.';
                    }
                } catch (Exception $e) {
                    logActivity("Profile update error: " . $e->getMessage(), 'ERROR');
                    $errors[] = 'Failed to update profile. Please try again.';
                }
            }
        } elseif ($action === 'change_password') {
            // Change password
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            // Validation
            if (empty($currentPassword)) {
                $errors[] = 'Current password is required.';
            } elseif (!password_verify($currentPassword, $user['password'])) {
                $errors[] = 'Current password is incorrect.';
            }

            if (empty($newPassword)) {
                $errors[] = 'New password is required.';
            } elseif (strlen($newPassword) < 6) {
                $errors[] = 'New password must be at least 6 characters long.';
            }

            if ($newPassword !== $confirmPassword) {
                $errors[] = 'New passwords do not match.';
            }

            if (empty($errors)) {
                try {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    
                    $updated = $db->update(
                        "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?",
                        [$hashedPassword, $userId]
                    );

                    if ($updated) {
                        logActivity("User changed password");
                        $success = 'Password changed successfully!';
                    } else {
                        $errors[] = 'Failed to change password.';
                    }
                } catch (Exception $e) {
                    logActivity("Password change error: " . $e->getMessage(), 'ERROR');
                    $errors[] = 'Failed to change password. Please try again.';
                }
            }
        }
    }
}

// Get user statistics
$userStats = $db->fetchRow(
    "SELECT 
        COUNT(*) as total_loans,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_loans,
        COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) as total_repaid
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
    <title>Profile - <?= APP_NAME ?></title>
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
                <a href="index.php" class="btn btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Dashboard
                </a>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5><i class="fas fa-user me-2"></i>Profile</h5>
        </div>
        <nav class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">
                        <i class="fas fa-home me-2"></i>Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="profile.php">
                        <i class="fas fa-user me-2"></i>Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="loans.php">
                        <i class="fas fa-money-bill-wave me-2"></i>My Loans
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
                <!-- Profile Overview -->
                <div class="col-lg-4">
                    <!-- Profile Card -->
                    <div class="card mb-4 animate__animated animate__fadeInLeft">
                        <div class="card-body text-center">
                            <div class="profile-avatar mb-3">
                                <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['first_name'] . ' ' . $user['last_name']) ?>&size=120&background=3498db&color=fff" 
                                     class="rounded-circle" width="120" height="120">
                            </div>
                            <h4><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h4>
                            <p class="text-muted"><?= htmlspecialchars($user['email']) ?></p>
                            <span class="badge bg-<?= $user['status'] === 'active' ? 'success' : 'warning' ?> mb-3">
                                <?= ucfirst($user['status']) ?>
                            </span>
                            
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="profile-stat">
                                        <h5 class="text-primary"><?= $userStats['total_loans'] ?></h5>
                                        <small class="text-muted">Total Loans</small>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="profile-stat">
                                        <h5 class="text-success"><?= $userStats['active_loans'] ?></h5>
                                        <small class="text-muted">Active</small>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="profile-stat">
                                        <h5 class="text-info"><?= formatCurrency($userStats['total_repaid']) ?></h5>
                                        <small class="text-muted">Repaid</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Info -->
                    <div class="card animate__animated animate__fadeInLeft animate__delay-1s">
                        <div class="card-header">
                            <h6 class="card-title">
                                <i class="fas fa-info-circle me-2"></i>Account Information
                            </h6>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless table-sm">
                                <tr>
                                    <td><i class="fas fa-user text-muted me-2"></i>Username:</td>
                                    <td class="fw-bold"><?= htmlspecialchars($user['username']) ?></td>
                                </tr>
                                <tr>
                                    <td><i class="fas fa-calendar text-muted me-2"></i>Member Since:</td>
                                    <td><?= date('M j, Y', strtotime($user['created_at'])) ?></td>
                                </tr>
                                <tr>
                                    <td><i class="fas fa-clock text-muted me-2"></i>Last Updated:</td>
                                    <td><?= date('M j, Y', strtotime($user['updated_at'])) ?></td>
                                </tr>
                                <tr>
                                    <td><i class="fas fa-shield-alt text-muted me-2"></i>Role:</td>
                                    <td><span class="badge bg-info"><?= ucfirst($user['role']) ?></span></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Profile Forms -->
                <div class="col-lg-8">
                    <!-- Profile Information -->
                    <div class="card mb-4 animate__animated animate__fadeInRight">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-edit me-2"></i>Personal Information
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="profileForm">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                <input type="hidden" name="action" value="update_profile">
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                                   value="<?= htmlspecialchars($user['first_name']) ?>" required>
                                            <label for="first_name">First Name</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="text" class="form-control" id="last_name" name="last_name" 
                                                   value="<?= htmlspecialchars($user['last_name']) ?>" required>
                                            <label for="last_name">Last Name</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="tel" class="form-control" id="phone" name="phone" 
                                                   value="<?= htmlspecialchars($user['phone']) ?>" required>
                                            <label for="phone">Phone Number</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                                   value="<?= $user['date_of_birth'] ?>">
                                            <label for="date_of_birth">Date of Birth</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <select class="form-select" id="gender" name="gender">
                                                <option value="">Select Gender</option>
                                                <option value="male" <?= $user['gender'] === 'male' ? 'selected' : '' ?>>Male</option>
                                                <option value="female" <?= $user['gender'] === 'female' ? 'selected' : '' ?>>Female</option>
                                                <option value="other" <?= $user['gender'] === 'other' ? 'selected' : '' ?>>Other</option>
                                            </select>
                                            <label for="gender">Gender</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="text" class="form-control" id="occupation" name="occupation" 
                                                   value="<?= htmlspecialchars($user['occupation']) ?>">
                                            <label for="occupation">Occupation</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-floating mb-3">
                                    <textarea class="form-control" id="address" name="address" 
                                              style="height: 100px"><?= htmlspecialchars($user['address']) ?></textarea>
                                    <label for="address">Address</label>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="number" class="form-control" id="monthly_income" name="monthly_income" 
                                                   value="<?= $user['monthly_income'] ?>" step="0.01" min="0">
                                            <label for="monthly_income">Monthly Income (<?= CURRENCY_SYMBOL ?>)</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <select class="form-select" id="identification_type" name="identification_type">
                                                <option value="">Select ID Type</option>
                                                <option value="national_id" <?= $user['identification_type'] === 'national_id' ? 'selected' : '' ?>>National ID</option>
                                                <option value="passport" <?= $user['identification_type'] === 'passport' ? 'selected' : '' ?>>Passport</option>
                                                <option value="drivers_license" <?= $user['identification_type'] === 'drivers_license' ? 'selected' : '' ?>>Driver's License</option>
                                            </select>
                                            <label for="identification_type">Identification Type</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-floating mb-3">
                                    <input type="text" class="form-control" id="identification_number" name="identification_number" 
                                           value="<?= htmlspecialchars($user['identification_number']) ?>">
                                    <label for="identification_number">Identification Number</label>
                                </div>

                                <div class="text-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Update Profile
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="card animate__animated animate__fadeInRight animate__delay-1s">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-lock me-2"></i>Change Password
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="passwordForm">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="form-floating mb-3">
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    <label for="current_password">Current Password</label>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="password" class="form-control" id="new_password" name="new_password" 
                                                   minlength="6" required>
                                            <label for="new_password">New Password</label>
                                        </div>
                                        <div class="password-strength mb-3">
                                            <div class="password-strength-bar" id="passwordStrengthBar"></div>
                                        </div>
                                        <small class="text-muted" id="passwordStrengthText">Password strength</small>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-floating mb-3">
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                                   minlength="6" required>
                                            <label for="confirm_password">Confirm New Password</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Password Requirements:</strong>
                                    <ul class="mb-0 mt-2">
                                        <li>At least 6 characters long</li>
                                        <li>Mix of letters, numbers, and symbols recommended</li>
                                        <li>Should be different from your current password</li>
                                    </ul>
                                </div>

                                <div class="text-end">
                                    <button type="submit" class="btn btn-warning">
                                        <i class="fas fa-key me-2"></i>Change Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/dashboard.js"></script>
    <script>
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

        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            const result = checkPasswordStrength(password);
            
            const strengthBar = document.getElementById('passwordStrengthBar');
            const strengthText = document.getElementById('passwordStrengthText');
            
            strengthBar.style.width = result.strength + '%';
            strengthBar.style.backgroundColor = result.color;
            strengthText.textContent = result.feedback;
            strengthText.style.color = result.color;
        });

        // Confirm password validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (password !== confirmPassword && confirmPassword.length > 0) {
                this.classList.add('is-invalid');
            } else {
                this.classList.remove('is-invalid');
            }
        });

        // Form validation
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            if (!dashboard.validateForm(this)) {
                e.preventDefault();
            }
        });

        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                dashboard.showToast('Passwords do not match', 'error');
            }
        });

        // Add custom styles
        document.addEventListener('DOMContentLoaded', function() {
            const style = document.createElement('style');
            style.textContent = `
                .profile-avatar {
                    position: relative;
                }
                .profile-stat {
                    padding: 0.5rem 0;
                }
                .password-strength {
                    height: 5px;
                    background: #dee2e6;
                    border-radius: 3px;
                    overflow: hidden;
                }
                .password-strength-bar {
                    height: 100%;
                    transition: all 0.3s ease;
                    border-radius: 3px;
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>