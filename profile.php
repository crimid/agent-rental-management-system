<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'tenant') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$message = '';
$error = '';

// Fetch current user data
$query = mysqli_prepare($conn, "SELECT name, username, email, phone FROM users WHERE id = ?");
mysqli_stmt_bind_param($query, "i", $user_id);
mysqli_stmt_execute($query);
$result = mysqli_stmt_get_result($query);
$user = mysqli_fetch_assoc($result);
mysqli_stmt_close($query);

// Handle update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Validate
    if (empty($name) || empty($email)) {
        $error = "Name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } else {
        // Check if email already used by another user
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? AND id != ?");
        mysqli_stmt_bind_param($check, "si", $email, $user_id);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) {
            $error = "Email already in use by another account.";
        }
        mysqli_stmt_close($check);
    }

    if (empty($error)) {
        // If changing password, verify current
        if (!empty($new_password)) {
            // Verify current password
            $pass_check = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ?");
            mysqli_stmt_bind_param($pass_check, "i", $user_id);
            mysqli_stmt_execute($pass_check);
            $pass_result = mysqli_stmt_get_result($pass_check);
            $pass_row = mysqli_fetch_assoc($pass_result);
            mysqli_stmt_close($pass_check);

            if (!password_verify($current_password, $pass_row['password'])) {
                $error = "Current password is incorrect.";
            } elseif (strlen($new_password) < 8) {
                $error = "New password must be at least 8 characters.";
            } elseif ($new_password !== $confirm_password) {
                $error = "New passwords do not match.";
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $update = mysqli_prepare($conn, "UPDATE users SET name=?, email=?, phone=?, password=? WHERE id=?");
                mysqli_stmt_bind_param($update, "ssssi", $name, $email, $phone, $hashed, $user_id);
            }
        } else {
            // No password change
            $update = mysqli_prepare($conn, "UPDATE users SET name=?, email=?, phone=? WHERE id=?");
            mysqli_stmt_bind_param($update, "sssi", $name, $email, $phone, $user_id);
        }

        if (empty($error) && isset($update)) {
            if (mysqli_stmt_execute($update)) {
                $message = "Profile updated successfully.";
                // Update session
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                $_SESSION['user']['phone'] = $phone;
            } else {
                $error = "Update failed: " . mysqli_error($conn);
            }
            mysqli_stmt_close($update);
        }
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4">My Profile</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post">
                    <div class="mb-3">
                        <label>Name</label>
                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Username</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled>
                        <small class="text-muted">Username cannot be changed.</small>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Phone</label>
                        <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone']) ?>" pattern="[0-9]{10,15}" title="10-15 digits">
                    </div>
                    <hr>
                    <h5>Change Password (leave blank to keep current)</h5>
                    <div class="mb-3">
                        <label>Current Password</label>
                        <input type="password" name="current_password" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label>New Password</label>
                        <input type="password" name="new_password" class="form-control" minlength="8">
                    </div>
                    <div class="mb-3">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-primary">Update Profile</button>
                </form>
            </div>
        </div>
    </div>
</div>

?>
<style>
/* ── Premium House Background Theme ── */
body {
    background: #0f0c1a;
    background-image:
        linear-gradient(rgba(15,12,26,0.70), rgba(15,12,26,0.70)),
        url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
    background-size: cover;
    background-position: center;
    background-attachment: fixed;
    min-height: 100vh;
}

/* Frosted-glass cards */
.card, .modal-content, .list-group-item {
    background: rgba(255,255,255,0.93) !important;
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.18) !important;
    box-shadow: 0 8px 32px rgba(0,0,0,0.28) !important;
    border-radius: 16px !important;
}

/* Card headers — dark navy/gold */
.card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95)) !important;
    color: #f5d98b !important;
    border-bottom: 1px solid rgba(212,175,55,0.3) !important;
    border-radius: 16px 16px 0 0 !important;
    font-weight: 600;
}
.card-header h5, .card-header h4, .card-header h3,
.card-header .modal-title { color: #f5d98b !important; }

/* Page headings */
.container-fluid > h2,
.container-fluid > h3,
.container-fluid > h4,
.content h2, .content h3, .content h4 {
    color: #f5d98b !important;
    text-shadow: 0 2px 8px rgba(0,0,0,0.5);
    font-weight: 700;
}

/* Buttons */
.btn-primary, .btn-primary:focus {
    background: linear-gradient(135deg, #1a1625, #2d2445) !important;
    border: 1px solid rgba(201,168,76,0.45) !important;
    color: #f5d98b !important;
    font-weight: 600;
    transition: all 0.3s;
    border-radius: 10px !important;
}
.btn-primary:hover {
    background: linear-gradient(135deg, #c9a84c, #f5d98b, #a8752a) !important;
    color: #1a1625 !important;
    box-shadow: 0 8px 20px rgba(201,168,76,0.4) !important;
    transform: translateY(-1px);
    border-color: transparent !important;
}

.btn-secondary {
    background: rgba(255,255,255,0.18) !important;
    border: 1px solid rgba(255,255,255,0.35) !important;
    color: #333 !important;
    border-radius: 10px !important;
    transition: all 0.3s;
}
.btn-secondary:hover { background: rgba(255,255,255,0.35) !important; }

.btn-info, .btn-info:focus {
    background: linear-gradient(135deg,#4cc9f0,#4895ef) !important;
    border:none !important; color:#fff !important;
    border-radius:10px !important;
}
.btn-danger, .btn-danger:focus {
    background: linear-gradient(135deg,#e55,#c00) !important;
    border:none !important; color:#fff !important;
    border-radius:10px !important;
}
.btn-success, .btn-success:focus {
    background: linear-gradient(135deg,#06d6a0,#1b9aaa) !important;
    border:none !important; color:#fff !important;
    border-radius:10px !important;
}
.btn-outline-primary {
    border-color: rgba(201,168,76,0.6) !important;
    color: #a8752a !important;
    border-radius:10px !important;
}
.btn-outline-primary:hover {
    background: linear-gradient(135deg,#c9a84c,#a8752a) !important;
    color:#fff !important;
}
.btn-outline-danger {
    border-color: rgba(220,53,69,0.6) !important;
    color: #dc3545 !important;
    border-radius:10px !important;
}
.btn-outline-danger:hover { background:#dc3545 !important; color:#fff !important; }

/* Forms */
.form-control, .form-select {
    background: rgba(255,255,255,0.92) !important;
    border: 1.5px solid rgba(201,168,76,0.25) !important;
    border-radius: 10px !important;
    color: #1a1625 !important;
    transition: all 0.3s;
}
.form-control:focus, .form-select:focus {
    border-color: #c9a84c !important;
    box-shadow: 0 0 0 3px rgba(201,168,76,0.15) !important;
    background: #fff !important;
}
label { color: #f0e8d0 !important; font-weight: 500; font-size: 13px; }

/* Tables */
.table thead th {
    background: rgba(26,22,37,0.08) !important;
    color: #1a1625 !important;
    font-weight: 600;
    font-size: 0.82rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid rgba(201,168,76,0.25) !important;
}
.table tbody tr:hover { background: rgba(201,168,76,0.07) !important; }
.table td { border-bottom: 1px solid rgba(0,0,0,0.06) !important; vertical-align: middle; }

/* Badges */
.badge.bg-success  { background: linear-gradient(135deg,#06d6a0,#1b9aaa) !important; }
.badge.bg-warning  { background: linear-gradient(135deg,#c9a84c,#a8752a) !important; color:#fff !important; }
.badge.bg-danger   { background: linear-gradient(135deg,#e55,#c00) !important; }
.badge.bg-info     { background: linear-gradient(135deg,#4cc9f0,#4895ef) !important; }
.badge.bg-primary  { background: linear-gradient(135deg,#1a1625,#2d2445) !important; color:#f5d98b !important; }
.badge.bg-secondary { background: rgba(100,90,120,0.75) !important; }

/* Alerts */
.alert { border-radius: 12px !important; }
.alert-success { background:rgba(6,214,160,0.15) !important; border:1px solid rgba(6,214,160,0.4) !important; color:#065f46 !important; }
.alert-danger  { background:rgba(229,85,85,0.12) !important; border:1px solid rgba(229,85,85,0.4) !important; color:#7f1d1d !important; }
.alert-warning { background:rgba(201,168,76,0.13) !important; border:1px solid rgba(201,168,76,0.4) !important; color:#78350f !important; }
.alert-info    { background:rgba(72,149,239,0.12) !important; border:1px solid rgba(72,149,239,0.35) !important; color:#1e3a5f !important; }

/* Modal */
.modal-header { background:linear-gradient(135deg,#1a1625,#2d2445) !important; color:#f5d98b !important; border-bottom:1px solid rgba(212,175,55,0.3) !important; border-radius:16px 16px 0 0 !important; }
.modal-title { color:#f5d98b !important; }
.btn-close { filter: invert(1); }
.modal-footer { border-top:1px solid rgba(201,168,76,0.15) !important; }

/* List group */
.list-group-item { border:1px solid rgba(201,168,76,0.15) !important; margin-bottom:4px; border-radius:10px !important; }

/* Progress */
.progress { background:rgba(0,0,0,0.1) !important; border-radius:8px !important; }

/* Scrollbar */
::-webkit-scrollbar { width:5px; height:5px; }
::-webkit-scrollbar-track { background:rgba(255,255,255,0.05); }
::-webkit-scrollbar-thumb { background:rgba(201,168,76,0.5); border-radius:5px; }
::-webkit-scrollbar-thumb:hover { background:rgba(201,168,76,0.8); }

/* Danger zone */
.border-danger { border:1px solid rgba(229,85,85,0.5) !important; }

/* Chat bubbles in messages */
.bg-primary.text-white.rounded { background:linear-gradient(135deg,#1a1625,#2d2445) !important; }

/* Welcome card override for agent dashboard */
.welcome-card {
    background: linear-gradient(135deg, rgba(26,22,37,0.92), rgba(45,36,69,0.92)) !important;
    border: 1px solid rgba(212,175,55,0.3) !important;
}
.welcome-content h2 { color:#f5d98b !important; }
.welcome-content p { color:rgba(255,255,255,0.85) !important; }
.date-badge { background:rgba(212,175,55,0.15) !important; color:#f5d98b !important; }

/* Stats cards */
.stats-card { background:rgba(255,255,255,0.93) !important; }
.chart-card, .activity-card, .table-card { background:rgba(255,255,255,0.93) !important; backdrop-filter:blur(14px); }

/* Action quick buttons */
.btn-action { background:rgba(201,168,76,0.1) !important; color:#a8752a !important; }
.btn-action:hover { background:linear-gradient(135deg,#c9a84c,#a8752a) !important; color:#fff !important; }

/* Table row summary cards at bottom of houses.php */
.card.bg-primary { background:linear-gradient(135deg,#1a1625,#2d2445) !important; }
.card.bg-success  { background:linear-gradient(135deg,#06d6a0,#1b9aaa) !important; }
.card.bg-warning  { background:linear-gradient(135deg,#c9a84c,#a8752a) !important; }
.card.bg-info     { background:linear-gradient(135deg,#4cc9f0,#4895ef) !important; }

/* Responsive */
@media (max-width:768px) { body { background-attachment:scroll; } }
</style>

<script>
/* ── Profile JS ── */

// Password strength meter
const newPw = document.querySelector('input[name="new_password"]');
if (newPw) {
    const bar = document.createElement('div');
    bar.style.cssText='height:4px;border-radius:2px;margin-top:6px;display:flex;gap:3px;';
    for(let i=0;i<4;i++){ const s=document.createElement('span'); s.style.cssText='flex:1;border-radius:2px;background:rgba(255,255,255,0.15);transition:background 0.4s;'; bar.appendChild(s); }
    newPw.parentNode.appendChild(bar);
    newPw.addEventListener('input', function(){
        let s=0;
        if(this.value.length>=8)s++;
        if(this.value.length>=12)s++;
        if(/[A-Z]/.test(this.value)&&/[0-9]/.test(this.value))s++;
        if(/[^A-Za-z0-9]/.test(this.value))s++;
        const colors=['#e55','#f97316','#c9a84c','#06d6a0'];
        bar.querySelectorAll('span').forEach((sp,i)=>{ sp.style.background=i<s?(colors[s-1]||'#e8e8e8'):'rgba(255,255,255,0.15)'; });
    });
}

// Password match indicator
const confirmPw = document.querySelector('input[name="confirm_password"]');
if (confirmPw && newPw) {
    const hint = document.createElement('small');
    hint.style.cssText='font-size:11px;margin-top:4px;display:block;';
    confirmPw.parentNode.appendChild(hint);
    confirmPw.addEventListener('input', function(){
        if (!this.value) { hint.textContent=''; return; }
        if (this.value === newPw.value) {
            hint.textContent='✓ Passwords match'; hint.style.color='#06d6a0';
        } else {
            hint.textContent='✗ Passwords do not match'; hint.style.color='#e55';
        }
    });
}

// Avatar initials from name field
const nameField = document.querySelector('input[name="name"]');
const avatar = document.querySelector('.user-avatar, .profile-avatar');
if (nameField) {
    nameField.addEventListener('input', function(){
        if (avatar) avatar.textContent = this.value.trim().split(' ').map(w=>w[0]).join('').toUpperCase().slice(0,2);
    });
}

// Form submit loading
document.querySelector('form').addEventListener('submit', function(){
    const btn = this.querySelector('button[type="submit"]');
    if(btn){ btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin me-1"></i> Saving...'; }
});

// Card entrance
document.querySelectorAll('.card').forEach((card,i)=>{
    card.style.opacity='0'; card.style.transform='translateY(20px)';
    setTimeout(()=>{ card.style.transition='opacity 0.5s, transform 0.5s'; card.style.opacity='1'; card.style.transform='translateY(0)'; }, 100+i*100);
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(a=>{
    setTimeout(()=>{ a.style.transition='opacity 0.6s'; a.style.opacity='0'; setTimeout(()=>a.remove(),600); }, 4000);
});
</script>

<?php include("includes/footer.php"); ?>