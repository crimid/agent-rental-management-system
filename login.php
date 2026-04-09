<?php
session_start();
require_once "config/db.php";

// Redirect if already logged in
if (isset($_SESSION['user'])) {
    if ($_SESSION['user']['role'] === 'tenant') {
        header("Location: tenant_dashboard.php");
    } else {
        header("Location: agent_dashboard.php");
    }
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'active'");
        mysqli_stmt_bind_param($stmt, "ss", $username, $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'id'            => $user['id'],
                'name'          => $user['name'],
                'username'      => $user['username'],
                'email'         => $user['email'],
                'role'          => $user['role'],
                'profile_image' => $user['profile_image'] ?? null,
                'phone'         => $user['phone'] ?? null
            ];

            if ($user['role'] === 'tenant') {
                $tenant_stmt = mysqli_prepare($conn, "
                    SELECT t.*, h.name as house_name, h.address as house_address, h.rent_amount as house_rent
                    FROM tenants t
                    LEFT JOIN houses h ON t.house_id = h.id
                    WHERE t.user_id = ?
                ");
                mysqli_stmt_bind_param($tenant_stmt, "i", $user['id']);
                mysqli_stmt_execute($tenant_stmt);
                $tenant_result = mysqli_stmt_get_result($tenant_stmt);
                $tenant_info = mysqli_fetch_assoc($tenant_result);
                mysqli_stmt_close($tenant_stmt);

                $_SESSION['user']['tenant'] = $tenant_info ?: [
                    'id'               => null,
                    'house_id'         => null,
                    'house_name'       => 'Not Assigned',
                    'lease_start_date' => null,
                    'lease_end_date'   => null,
                    'rent_amount'      => 0,
                    'payment_due_day'  => 5
                ];
            }

            $update_stmt = mysqli_prepare($conn, "UPDATE users SET last_login = NOW() WHERE id = ?");
            mysqli_stmt_bind_param($update_stmt, "i", $user['id']);
            mysqli_stmt_execute($update_stmt);
            mysqli_stmt_close($update_stmt);

            header("Location: " . ($user['role'] === 'tenant' ? "tenant_dashboard.php" : "agent_dashboard.php"));
            exit();
        } else {
            $error = "Invalid username or password";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Login - Rental Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #0f0c1a;
            position: relative;
            overflow-y: auto;  /* FIXED: Allow scrolling */
            overflow-x: hidden;
            padding: 40px 0;
        }

        canvas#particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1;
            pointer-events: none; /* FIXED: Allow clicking through canvas */
        }

        .login-container {
            width: 100%;
            max-width: 430px;
            padding: 20px;
            position: relative;
            z-index: 2;
            margin: auto;
        }

        .login-card {
            background: #ffffff;
            border-radius: 24px;
            overflow: visible; /* FIXED: Allow content to be visible */
            box-shadow: 0 40px 100px rgba(0,0,0,0.5), 0 0 0 1px rgba(212,175,55,0.15);
            animation: slideUp .5s cubic-bezier(.16,1,.3,1);
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(40px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* Hero banner */
        .hero {
            position: relative;
            height: 150px;
            overflow: hidden;
        }

        .hero-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            filter: brightness(.85);
        }

        .hero-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(to bottom, rgba(15,12,26,.2) 0%, rgba(15,12,26,.75) 100%);
        }

        .hero-logo {
            position: absolute;
            bottom: -28px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 60px;
            background: linear-gradient(145deg, #c9a84c, #f5d98b, #a8752a);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 24px;
            border: 3px solid #fff;
            box-shadow: 0 6px 24px rgba(201,168,76,.55), 0 0 0 1px rgba(212,175,55,.3);
            z-index: 3;
        }

        .hero-title {
            position: absolute;
            bottom: 30px;
            left: 0;
            right: 0;
            text-align: center;
            color: rgba(255,255,255,.85);
            font-size: 12px;
            font-weight: 500;
            letter-spacing: 2px;
            text-transform: uppercase;
            text-shadow: 0 1px 4px rgba(0,0,0,.4);
        }

        /* Card body */
        .card-body-inner {
            padding: 46px 34px 34px;
        }

        .login-header {
            text-align: center;
            margin-bottom: 22px;
        }

        .login-header h2 {
            font-size: 23px;
            font-weight: 700;
            color: #1a1625;
            margin-bottom: 4px;
        }

        .login-header p {
            color: #9a8fa8;
            font-size: 13px;
            letter-spacing: .3px;
        }

        /* Role selector */
        .role-selector {
            display: flex;
            gap: 8px;
            margin-bottom: 22px;
            background: #f6f4fb;
            border-radius: 14px;
            padding: 5px;
        }

        .role-option {
            flex: 1;
            text-align: center;
            padding: 10px 8px;
            border-radius: 10px;
            cursor: pointer;
            transition: all .3s;
            border: 1.5px solid transparent;
        }

        .role-option.active {
            background: #fff;
            box-shadow: 0 4px 14px rgba(168,117,42,.18);
            border-color: rgba(201,168,76,.25);
        }

        .role-option i {
            font-size: 17px;
            display: block;
            margin-bottom: 4px;
            color: #bbb;
            transition: color .3s;
        }

        .role-option span {
            font-size: 12px;
            font-weight: 600;
            color: #bbb;
            transition: color .3s;
        }

        .role-option.agent.active i,
        .role-option.agent.active span { color: #a8752a; }

        .role-option.tenant.active i,
        .role-option.tenant.active span { color: #7c5cbf; }

        /* Form inputs */
        .form-group {
            position: relative;
            margin-bottom: 18px;
        }

        .form-group input {
            width: 100%;
            height: 52px;
            padding: 18px 46px 6px 46px;
            border: 1.5px solid #ece8f5;
            border-radius: 13px;
            font-size: 14px;
            background: #faf9fd;
            transition: all .3s;
            outline: none;
            color: #1a1625;
        }

        .form-group input:focus {
            border-color: #c9a84c;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(201,168,76,.1);
        }

        .form-group label {
            position: absolute;
            left: 46px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            color: #b0a8bf;
            pointer-events: none;
            transition: all .25s;
        }

        .form-group input:focus ~ label,
        .form-group input.filled ~ label {
            top: 12px;
            transform: translateY(0);
            font-size: 10px;
            color: #a8752a;
            font-weight: 600;
            letter-spacing: .6px;
            text-transform: uppercase;
        }

        .form-group .input-icon {
            position: absolute;
            left: 15px;
            top: 26px;
            color: #c9bdd8;
            font-size: 14px;
            transition: color .3s;
        }

        .form-group input:focus ~ label ~ .input-icon { color: #c9a84c; }

        .form-group .toggle-password {
            position: absolute;
            right: 15px;
            top: 26px;
            color: #c9bdd8;
            cursor: pointer;
            font-size: 13px;
            transition: color .3s;
        }

        .form-group .toggle-password:hover { color: #a8752a; }

        /* Password strength */
        .strength-bar {
            height: 3px;
            border-radius: 2px;
            margin-top: 6px;
            display: flex;
            gap: 3px;
        }

        .strength-bar span {
            flex: 1;
            border-radius: 2px;
            background: #ece8f5;
            transition: background .4s;
        }

        .strength-bar.s1 span:nth-child(1) { background: #e55; }
        .strength-bar.s2 span:nth-child(-n+2) { background: #f97316; }
        .strength-bar.s3 span:nth-child(-n+3) { background: #c9a84c; }
        .strength-bar.s4 span { background: #3dbf82; }

        /* Form options */
        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 7px;
            cursor: pointer;
        }

        .remember-me input[type="checkbox"] {
            accent-color: #a8752a;
            width: 16px;
            height: 16px;
        }

        .remember-me span { font-size: 13px; color: #7a6d8a; }

        .forgot-password {
            color: #a8752a;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            transition: color .2s;
        }

        .forgot-password:hover { color: #c9a84c; }

        /* Login button */
        .btn-login {
            width: 100%;
            height: 52px;
            background: linear-gradient(135deg, #1a1625 0%, #2d2445 50%, #1a1625 100%);
            color: #f5d98b;
            border: none;
            border-radius: 13px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: all .3s;
            letter-spacing: .4px;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, #c9a84c, #f5d98b, #a8752a);
            opacity: 0;
            transition: opacity .4s;
        }

        .btn-login:hover::before { opacity: 1; }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 32px rgba(201,168,76,.35);
            color: #1a1625;
        }

        .btn-login:active { transform: translateY(0); }

        .btn-login span {
            position: relative;
            z-index: 1;
            transition: color .3s;
        }

        /* Alert */
        .alert {
            padding: 13px 16px;
            border-radius: 12px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 9px;
            font-size: 13px;
            animation: slideDown .3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-8px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .alert-danger {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        /* Divider */
        .divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 18px 0;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(to right, transparent, #ece8f5);
        }

        .divider::after {
            background: linear-gradient(to left, transparent, #ece8f5);
        }

        .divider span {
            font-size: 11px;
            color: #c0b8d0;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        /* Demo credentials */
        .demo-credentials {
            padding: 14px;
            background: linear-gradient(135deg, rgba(201,168,76,.06), rgba(168,117,42,.04));
            border-radius: 13px;
            border: 1px solid rgba(201,168,76,.2);
        }

        .demo-credentials h4 {
            font-size: 11px;
            font-weight: 600;
            color: #a8752a;
            margin-bottom: 9px;
            display: flex;
            align-items: center;
            gap: 5px;
            text-transform: uppercase;
            letter-spacing: .6px;
        }

        .demo-item {
            font-size: 12px;
            color: #7a6d8a;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .demo-item i { color: #c9a84c; width: 14px; }

        /* Register link */
        .register-link {
            text-align: center;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #f0ecf8;
        }

        .register-link p { font-size: 13px; color: #9a8fa8; }

        .register-link a {
            color: #a8752a;
            font-weight: 600;
            text-decoration: none;
        }

        .register-link a:hover { color: #c9a84c; }

        /* Responsive */
        @media (max-width: 480px) {
            .login-container { padding: 10px; }
            .card-body-inner { padding: 44px 22px 28px; }
            .form-options { flex-direction: column; gap: 12px; align-items: flex-start; }
        }
    </style>
</head>
<body>

<canvas id="particles"></canvas>

<div class="login-container">
    <div class="login-card">

        <!-- Hero banner with house image -->
        <div class="hero">
            <img class="hero-img"
                 src="https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=800&q=80"
                 alt="Houses"
                 onerror="this.style.background='linear-gradient(135deg,#1a1625,#2d2445)';this.removeAttribute('src');">
            <div class="hero-overlay"></div>
            <div class="hero-title">Rental Management System</div>
            <div class="hero-logo"><i class="fas fa-building"></i></div>
        </div>

        <div class="card-body-inner">

            <div class="login-header">
                <h2>Welcome Back</h2>
                <p>Sign in to your account to continue</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <!-- Role selector -->
            <div class="role-selector">
                <div class="role-option agent active" onclick="setRole('agent')">
                    <i class="fas fa-user-tie"></i><span>Agent</span>
                </div>
                <div class="role-option tenant" onclick="setRole('tenant')">
                    <i class="fas fa-user"></i><span>Tenant</span>
                </div>
            </div>

            <form method="POST" action="" id="loginForm">

                <div class="form-group">
                    <input type="text"
                           id="username"
                           name="username"
                           required
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                           oninput="checkFilled(this)">
                    <label for="username">Username or Email</label>
                    <i class="fas fa-envelope input-icon"></i>
                </div>

                <div class="form-group">
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           oninput="checkFilled(this); updateStrength(this.value)">
                    <label for="password">Password</label>
                    <i class="fas fa-lock input-icon"></i>
                    <i class="fas fa-eye toggle-password" onclick="togglePassword()"></i>
                    <div class="strength-bar" id="strengthBar">
                        <span></span><span></span><span></span><span></span>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember">
                        <span>Remember me</span>
                    </label>
                    <a href="forgot_password.php" class="forgot-password">
                        <i class="fas fa-question-circle"></i> Forgot Password?
                    </a>
                </div>

                <button type="submit" class="btn-login" id="loginBtn">
                    <span><i class="fas fa-sign-in-alt"></i> Sign In</span>
                </button>

            </form>

            <div class="divider"><span>demo access</span></div>

            <div class="demo-credentials">
                <h4><i class="fas fa-key"></i> Demo Credentials</h4>
                <div class="demo-item"><i class="fas fa-user-tie"></i><strong>Agent:</strong>&nbsp;johnagent / password123</div>
                <div class="demo-item"><i class="fas fa-user-tie"></i><strong>Agent:</strong>&nbsp;sarahagent / password123</div>
                <div class="demo-item"><i class="fas fa-user"></i><strong>Tenant:</strong>&nbsp;michael / password123</div>
                <div class="demo-item"><i class="fas fa-user"></i><strong>Tenant:</strong>&nbsp;emily / password123</div>
            </div>

            <div class="register-link">
                <p>Don't have an account? <a href="register.php">Register here</a></p>
            </div>

        </div><!-- /.card-body-inner -->
    </div><!-- /.login-card -->
</div><!-- /.login-container -->

<script>
    /* Floating label helper */
    function checkFilled(el) {
        el.classList.toggle('filled', el.value.length > 0);
    }

    /* Role selector */
    function setRole(role) {
        document.querySelectorAll('.role-option').forEach(o => o.classList.remove('active'));
        document.querySelector('.role-option.' + role).classList.add('active');
        const u = document.getElementById('username');
        const p = document.getElementById('password');
        u.value = role === 'agent' ? 'johnagent' : 'michael';
        p.value = 'password123';
        checkFilled(u);
        checkFilled(p);
        updateStrength(p.value);
    }

    /* Password visibility */
    function togglePassword() {
        const field = document.getElementById('password');
        const icon  = document.querySelector('.toggle-password');
        if (field.type === 'password') {
            field.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            field.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
        }
    }

    /* Password strength bar */
    function updateStrength(v) {
        let s = 0;
        if (v.length >= 6)  s++;
        if (v.length >= 10) s++;
        if (/[A-Z]/.test(v) && /[0-9]/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v)) s++;
        const bar = document.getElementById('strengthBar');
        bar.className = 'strength-bar' + (s ? ' s' + s : '');
    }

    /* Form submit loading state */
    document.getElementById('loginForm').addEventListener('submit', function (e) {
        const u = document.getElementById('username').value.trim();
        const p = document.getElementById('password').value;
        if (!u || !p) {
            e.preventDefault();
            return;
        }
        const btn = document.getElementById('loginBtn');
        btn.style.opacity = '.75';
        btn.style.pointerEvents = 'none';
        btn.querySelector('span').innerHTML = '<i class="fas fa-spinner fa-spin"></i> Signing in...';
    });

    /* Default role on load */
    window.addEventListener('load', () => setRole('agent'));

    /* Particle canvas - with better performance */
    const cv = document.getElementById('particles');
    const ctx = cv.getContext('2d');
    let W, H, pts = [];

    function resize() {
        W = cv.width = window.innerWidth;
        H = cv.height = window.innerHeight;
    }
    resize();
    window.addEventListener('resize', resize);

    for (let i = 0; i < 40; i++) {
        pts.push({
            x: Math.random() * (W || 1920),
            y: Math.random() * (H || 1080),
            r: Math.random() * 1.5 + 0.5,
            vx: (Math.random() - 0.5) * 0.2,
            vy: (Math.random() - 0.5) * 0.2,
            gold: Math.random() > 0.7
        });
    }

    function drawParticles() {
        if (!W || !H) return;
        ctx.clearRect(0, 0, W, H);

        pts.forEach(p => {
            p.x += p.vx;
            p.y += p.vy;
            if (p.x < 0 || p.x > W) p.vx *= -1;
            if (p.y < 0 || p.y > H) p.vy *= -1;
            p.x = Math.max(0, Math.min(W, p.x));
            p.y = Math.max(0, Math.min(H, p.y));
            
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = p.gold ? 'rgba(212,175,55,0.5)' : 'rgba(255,255,255,0.12)';
            ctx.fill();
        });

        requestAnimationFrame(drawParticles);
    }
    
    if (W && H) drawParticles();
</script>

</body>
</html>