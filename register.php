<?php
session_start();
require_once "config/db.php";

// Redirect if already logged in
if (isset($_SESSION['user'])) {
    header("Location: " . ($_SESSION['user']['role'] === 'tenant' ? 'tenant_dashboard.php' : 'dashboard.php'));
    exit();
}

$error = '';
$success = '';
$form_data = [
    'name' => '',
    'username' => '',
    'email' => '',
    'phone' => '',
    'role' => 'tenant' // default
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Get and sanitize inputs
    $form_data['name'] = trim($_POST['name'] ?? '');
    $form_data['username'] = trim($_POST['username'] ?? '');
    $form_data['email'] = trim($_POST['email'] ?? '');
    $form_data['phone'] = trim($_POST['phone'] ?? '');
    $form_data['role'] = $_POST['role'] ?? 'tenant';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $terms = isset($_POST['terms']);

    $errors = [];

    // Validation
    if (empty($form_data['name'])) $errors[] = "Full name is required.";
    elseif (strlen($form_data['name']) < 3) $errors[] = "Name must be at least 3 characters.";

    if (empty($form_data['username'])) $errors[] = "Username is required.";
    elseif (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $form_data['username'])) {
        $errors[] = "Username must be 3-20 characters and can only contain letters, numbers, and underscores.";
    } else {
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ?");
        mysqli_stmt_bind_param($check, "s", $form_data['username']);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) $errors[] = "Username already taken.";
        mysqli_stmt_close($check);
    }

    if (empty($form_data['email'])) $errors[] = "Email is required.";
    elseif (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format.";
    else {
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($check, "s", $form_data['email']);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) $errors[] = "Email already registered.";
        mysqli_stmt_close($check);
    }

    if ($form_data['role'] === 'tenant' && empty($form_data['phone'])) {
        $errors[] = "Phone number is required for tenants.";
    } elseif (!empty($form_data['phone']) && !preg_match('/^[0-9]{10,15}$/', $form_data['phone'])) {
        $errors[] = "Invalid phone number (10-15 digits only).";
    }

    if (empty($password)) $errors[] = "Password is required.";
    elseif (strlen($password) < 8) $errors[] = "Password must be at least 8 characters.";
    elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $password)) {
        $errors[] = "Password must contain at least one uppercase, one lowercase, and one number.";
    }

    if ($password !== $confirm_password) $errors[] = "Passwords do not match.";

    if (!$terms) $errors[] = "You must agree to the terms and conditions.";

    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare($conn,
                "INSERT INTO users (name, username, email, phone, password, role, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'active', NOW())"
            );
            mysqli_stmt_bind_param($stmt, "ssssss", $form_data['name'], $form_data['username'], $form_data['email'], $form_data['phone'], $hashed_password, $form_data['role']);
            mysqli_stmt_execute($stmt);
            $user_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($form_data['role'] === 'tenant') {
                $stmt2 = mysqli_prepare($conn,
                    "INSERT INTO tenants (user_id, name, email, phone, status, created_at)
                     VALUES (?, ?, ?, ?, 'pending', NOW())"
                );
                mysqli_stmt_bind_param($stmt2, "isss", $user_id, $form_data['name'], $form_data['email'], $form_data['phone']);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);
            }

            mysqli_commit($conn);
            $success = "Registration successful! You can now <a href='login.php'>login here</a>.";
            $form_data = ['name' => '', 'username' => '', 'email' => '', 'phone' => '', 'role' => 'tenant'];
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors[] = "Registration failed: " . $e->getMessage();
        }
    }

    if (!empty($errors)) $error = implode("<br>", $errors);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - Rental Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #0f0c1a;
        background-image: linear-gradient(rgba(15,12,26,0.65),rgba(15,12,26,0.65)),
            url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
        background-size: cover; background-position: center; background-attachment: fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .register-container {
            width: 100%;
            max-width: 600px;
            margin: 20px auto;
        }

        .register-card {
            background: rgba(255,255,255,0.96); backdrop-filter: blur(16px);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.5s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .register-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 32px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(102, 126, 234, 0.7);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(102, 126, 234, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(102, 126, 234, 0);
            }
        }

        .register-header h2 {
            font-size: 28px;
            font-weight: 700;
            color: #333;
            margin-bottom: 5px;
        }

        .register-header p {
            color: #666;
            font-size: 14px;
        }

        /* Role Selector - clearly visible selection */
        .role-selector {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
        }

        .role-card {
            flex: 1;
            background: #f8f9fa;
            border: 2px solid transparent;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .role-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #ddd;
        }

        /* Selected state - distinct visual */
        .role-card.selected {
            border-color: #667eea;
            background: white;
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.3);
        }

        .role-card.selected .role-icon {
            transform: scale(1.05);
        }

        .role-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 24px;
            color: white;
            transition: transform 0.3s;
        }

        .role-icon.agent {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .role-icon.tenant {
            background: linear-gradient(135deg, #06d6a0 0%, #1b9aaa 100%);
        }

        .role-card h4 {
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }

        .role-card p {
            font-size: 12px;
            color: #666;
            margin: 0;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #555;
            font-size: 14px;
        }

        .input-group {
            position: relative;
        }

        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            z-index: 10;
        }

        .input-group .toggle-password {
            left: auto;
            right: 15px;
            cursor: pointer;
        }

        .form-control {
            width: 100%;
            height: 50px;
            padding: 10px 15px 10px 45px;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.1);
        }

        .password-strength {
            margin-top: 10px;
        }

        .strength-meter {
            display: flex;
            gap: 5px;
            margin-bottom: 5px;
        }

        .strength-bar {
            height: 5px;
            flex: 1;
            background: #e0e0e0;
            border-radius: 3px;
            transition: all 0.3s;
        }

        .strength-text {
            font-size: 12px;
            color: #666;
        }

        .terms-checkbox {
            margin: 20px 0;
        }

        .checkbox-container {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 14px;
            color: #666;
        }

        .checkbox-container input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .checkbox-container a {
            color: #667eea;
            text-decoration: none;
        }

        .checkbox-container a:hover {
            text-decoration: underline;
        }

        .btn-register {
            width: 100%;
            height: 50px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        }

        .btn-register:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .alert {
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-danger {
            background: #fee2e2;
            color: #ef4444;
            border: 1px solid #fecaca;
        }

        .alert-success {
            background: #d1fae5;
            color: #10b981;
            border: 1px solid #a7f3d0;
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
        }

        .login-link p {
            color: #666;
            font-size: 14px;
        }

        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .register-card {
                padding: 30px 20px;
            }
            .role-selector {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-card">
            <div class="register-header">
                <div class="logo">
                    <i class="fas fa-building"></i>
                </div>
                <h2>Create Account</h2>
                <p>Join our rental management community</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= $error ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?= $success ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="registerForm">
                <!-- Role Selection -->
                <div class="role-selector">
                    <div class="role-card <?= $form_data['role'] === 'agent' ? 'selected' : '' ?>" id="card-agent" onclick="selectRole('agent')">
                        <div class="role-icon agent">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <h4>Property Agent</h4>
                        <p>Manage properties & tenants</p>
                        <input type="radio" name="role" value="agent" id="roleAgent" <?= $form_data['role'] === 'agent' ? 'checked' : '' ?> style="display: none;">
                    </div>
                    <div class="role-card <?= $form_data['role'] === 'tenant' ? 'selected' : '' ?>" id="card-tenant" onclick="selectRole('tenant')">
                        <div class="role-icon tenant">
                            <i class="fas fa-user"></i>
                        </div>
                        <h4>Tenant</h4>
                        <p>Rent a property</p>
                        <input type="radio" name="role" value="tenant" id="roleTenant" <?= $form_data['role'] === 'tenant' ? 'checked' : '' ?> style="display: none;">
                    </div>
                </div>

                <!-- Form Fields -->
                <div class="form-group">
                    <label>Full Name <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-user"></i>
                        <input type="text" class="form-control" name="name" value="<?= htmlspecialchars($form_data['name']) ?>" placeholder="John Doe" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Username <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-at"></i>
                        <input type="text" class="form-control" name="username" value="<?= htmlspecialchars($form_data['username']) ?>" placeholder="johndoe123" pattern="[a-zA-Z0-9_]{3,20}" title="3-20 characters, letters, numbers, underscores" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Email <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-envelope"></i>
                        <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($form_data['email']) ?>" placeholder="john@example.com" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Phone <span class="text-danger" id="phoneRequired" style="<?= $form_data['role'] === 'tenant' ? '' : 'display: none;' ?>">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-phone"></i>
                        <input type="tel" class="form-control" name="phone" id="phoneField" value="<?= htmlspecialchars($form_data['phone']) ?>" placeholder="0712345678" pattern="[0-9]{10,15}" title="10-15 digits" <?= $form_data['role'] === 'tenant' ? 'required' : '' ?>>
                    </div>
                </div>

                <div class="form-group">
                    <label>Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="password" id="password" placeholder="Create a strong password" required>
                        <i class="fas fa-eye toggle-password" onclick="togglePassword('password')"></i>
                    </div>
                    <div class="password-strength">
                        <div class="strength-meter">
                            <div class="strength-bar" id="strength1"></div>
                            <div class="strength-bar" id="strength2"></div>
                            <div class="strength-bar" id="strength3"></div>
                            <div class="strength-bar" id="strength4"></div>
                        </div>
                        <span class="strength-text" id="strengthText">Enter password</span>
                    </div>
                </div>

                <div class="form-group">
                    <label>Confirm Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <i class="fas fa-lock"></i>
                        <input type="password" class="form-control" name="confirm_password" id="confirm_password" placeholder="Confirm your password" required>
                        <i class="fas fa-eye toggle-password" onclick="togglePassword('confirm_password')"></i>
                    </div>
                    <div id="passwordMatch" class="mt-1" style="font-size: 12px;"></div>
                </div>

                <div class="terms-checkbox">
                    <label class="checkbox-container">
                        <input type="checkbox" name="terms" required>
                        <span>I agree to the <a href="#" target="_blank">Terms of Service</a> and <a href="#" target="_blank">Privacy Policy</a></span>
                    </label>
                </div>

                <button type="submit" class="btn-register" id="registerBtn">
                    <i class="fas fa-user-plus"></i>
                    Create Account
                </button>
            </form>

            <div class="login-link">
                <p>Already have an account? <a href="login.php">Sign in here</a></p>
            </div>
        </div>
    </div>

    <script>
        // Role selection function
        function selectRole(role) {
            // Update radio buttons
            document.getElementById('roleAgent').checked = (role === 'agent');
            document.getElementById('roleTenant').checked = (role === 'tenant');

            // Update card styles
            const agentCard = document.getElementById('card-agent');
            const tenantCard = document.getElementById('card-tenant');

            if (role === 'agent') {
                agentCard.classList.add('selected');
                tenantCard.classList.remove('selected');
            } else {
                tenantCard.classList.add('selected');
                agentCard.classList.remove('selected');
            }

            // Update phone field requirement
            const phoneRequired = document.getElementById('phoneRequired');
            const phoneField = document.getElementById('phoneField');
            if (role === 'tenant') {
                phoneRequired.style.display = 'inline';
                phoneField.setAttribute('required', 'required');
            } else {
                phoneRequired.style.display = 'none';
                phoneField.removeAttribute('required');
            }
        }

        // Toggle password visibility
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling; // The toggle icon is next sibling
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password strength checker
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const bars = document.querySelectorAll('.strength-bar');
            const strengthText = document.getElementById('strengthText');

            // Reset bars
            bars.forEach(bar => bar.style.background = '#e0e0e0');

            if (password.length === 0) {
                strengthText.textContent = 'Enter password';
                return;
            }

            let strength = 0;
            if (password.length >= 8) strength++;
            if (password.length >= 10) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^a-zA-Z0-9]/.test(password)) strength++;

            strength = Math.min(strength, 4);

            for (let i = 0; i < strength; i++) {
                if (strength <= 2) {
                    bars[i].style.background = '#ef4444';
                } else if (strength === 3) {
                    bars[i].style.background = '#f59e0b';
                } else {
                    bars[i].style.background = '#10b981';
                }
            }

            const texts = ['Weak', 'Fair', 'Good', 'Strong'];
            strengthText.textContent = texts[strength - 1] || 'Weak';
        });

        // Password match checker
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirm = this.value;
            const matchDiv = document.getElementById('passwordMatch');

            if (confirm.length === 0) {
                matchDiv.innerHTML = '';
                matchDiv.style.color = '';
            } else if (password === confirm) {
                matchDiv.innerHTML = '<i class="fas fa-check-circle text-success"></i> Passwords match';
                matchDiv.style.color = '#10b981';
            } else {
                matchDiv.innerHTML = '<i class="fas fa-times-circle text-danger"></i> Passwords do not match';
                matchDiv.style.color = '#ef4444';
            }
        });

        // Form validation and loading state
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;

            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }

            // Disable button to prevent double submission
            document.getElementById('registerBtn').disabled = true;
            document.getElementById('registerBtn').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating Account...';
        });
    </script>
</body>
</html>