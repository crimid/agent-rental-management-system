<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $name  = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    if (empty($name) || empty($email)) { $error = "Name and email are required."; }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $error = "Invalid email format."; }
    else {
        $update = mysqli_prepare($conn, "UPDATE users SET name=?, email=?, phone=? WHERE id=?");
        mysqli_stmt_bind_param($update, "sssi", $name, $email, $phone, $user_id);
        if (mysqli_stmt_execute($update)) {
            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['email'] = $email;
            $_SESSION['user']['phone'] = $phone;
            $message = "Profile updated successfully.";
        } else { $error = "Error updating profile."; }
        mysqli_stmt_close($update);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current = $_POST['current_password'];
    $new     = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];
    $pass_query = mysqli_prepare($conn, "SELECT password FROM users WHERE id=?");
    mysqli_stmt_bind_param($pass_query, "i", $user_id);
    mysqli_stmt_execute($pass_query);
    $user_data = mysqli_fetch_assoc(mysqli_stmt_get_result($pass_query));
    mysqli_stmt_close($pass_query);
    if (!password_verify($current, $user_data['password'])) { $error = "Current password is incorrect."; }
    elseif (strlen($new) < 8) { $error = "New password must be at least 8 characters."; }
    elseif ($new !== $confirm) { $error = "New passwords do not match."; }
    else {
        $hashed = password_hash($new, PASSWORD_DEFAULT);
        $upd = mysqli_prepare($conn, "UPDATE users SET password=? WHERE id=?");
        mysqli_stmt_bind_param($upd, "si", $hashed, $user_id);
        mysqli_stmt_execute($upd); mysqli_stmt_close($upd);
        $message = "Password changed successfully.";
    }
}

$uq = mysqli_prepare($conn, "SELECT name, username, email, phone FROM users WHERE id=?");
mysqli_stmt_bind_param($uq, "i", $user_id);
mysqli_stmt_execute($uq);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($uq));
mysqli_stmt_close($uq);

include("includes/header.php");
include("includes/sidebar.php");
?>
<div class="content">
  <div class="container-fluid">
    <h2 class="mb-4"><i class="fas fa-cog me-2"></i>Settings</h2>

    <?php if ($message): ?>
      <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="row g-4">
      <div class="col-lg-6">
        <div class="card">
          <div class="card-header"><h5><i class="fas fa-user me-2"></i>Profile Information</h5></div>
          <div class="card-body">
            <!-- Avatar initials -->
            <div class="text-center mb-4">
              <div id="avatarCircle" style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,#c9a84c,#a8752a);display:flex;align-items:center;justify-content:center;color:#1a1625;font-weight:700;font-size:28px;margin:0 auto 8px;">
                <?= strtoupper(substr($user['name'],0,1)) ?>
              </div>
              <small style="color:#a8752a;font-size:12px;">Your initials update as you type</small>
            </div>
            <form method="post" id="profileForm">
              <div class="mb-3">
                <label>Full Name</label>
                <input type="text" name="name" id="nameField" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
              </div>
              <div class="mb-3">
                <label>Username <small style="color:#aaa;">(cannot be changed)</small></label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled>
              </div>
              <div class="mb-3">
                <label>Email</label>
                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
              </div>
              <div class="mb-3">
                <label>Phone</label>
                <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone']) ?>">
              </div>
              <button type="submit" name="update_profile" class="btn btn-primary w-100">
                <i class="fas fa-save me-1"></i> Save Changes
              </button>
            </form>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card">
          <div class="card-header"><h5><i class="fas fa-lock me-2"></i>Change Password</h5></div>
          <div class="card-body">
            <form method="post" id="passwordForm">
              <div class="mb-3">
                <label>Current Password</label>
                <input type="password" name="current_password" class="form-control" required>
              </div>
              <div class="mb-3">
                <label>New Password</label>
                <input type="password" name="new_password" id="newPw" class="form-control" minlength="8" required>
                <div style="height:4px;border-radius:2px;margin-top:6px;display:flex;gap:3px;" id="strengthBar">
                  <span style="flex:1;border-radius:2px;background:rgba(255,255,255,0.15);transition:background 0.4s;"></span>
                  <span style="flex:1;border-radius:2px;background:rgba(255,255,255,0.15);transition:background 0.4s;"></span>
                  <span style="flex:1;border-radius:2px;background:rgba(255,255,255,0.15);transition:background 0.4s;"></span>
                  <span style="flex:1;border-radius:2px;background:rgba(255,255,255,0.15);transition:background 0.4s;"></span>
                </div>
              </div>
              <div class="mb-3">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" id="confirmPw" class="form-control" minlength="8" required>
                <small id="matchHint" style="font-size:11px;margin-top:4px;display:block;"></small>
              </div>
              <button type="submit" name="change_password" class="btn btn-warning w-100">
                <i class="fas fa-key me-1"></i> Change Password
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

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
.card, .modal-content, .list-group-item {
    background: rgba(255,255,255,0.93) !important;
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.18) !important;
    box-shadow: 0 8px 32px rgba(0,0,0,0.28) !important;
    border-radius: 16px !important;
}
.card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95)) !important;
    color: #f5d98b !important;
    border-bottom: 1px solid rgba(212,175,55,0.3) !important;
    border-radius: 16px 16px 0 0 !important;
    font-weight: 600;
}
.card-header h5, .card-header h4, .card-header h3, .card-header .modal-title { color: #f5d98b !important; }
.container-fluid > h2, .container-fluid > h3, .container-fluid > h4,
.content h2, .content h3, .content h4 {
    color: #f5d98b !important; text-shadow: 0 2px 8px rgba(0,0,0,0.5); font-weight: 700;
}
.btn-primary, .btn-primary:focus {
    background: linear-gradient(135deg, #1a1625, #2d2445) !important;
    border: 1px solid rgba(201,168,76,0.45) !important; color: #f5d98b !important;
    font-weight: 600; transition: all 0.3s; border-radius: 10px !important;
}
.btn-primary:hover {
    background: linear-gradient(135deg, #c9a84c, #f5d98b, #a8752a) !important;
    color: #1a1625 !important; box-shadow: 0 8px 20px rgba(201,168,76,0.4) !important;
    transform: translateY(-1px); border-color: transparent !important;
}
.btn-secondary { background: rgba(255,255,255,0.18) !important; border: 1px solid rgba(255,255,255,0.35) !important; color: #333 !important; border-radius: 10px !important; transition: all 0.3s; }
.btn-secondary:hover { background: rgba(255,255,255,0.35) !important; }
.btn-info, .btn-info:focus { background: linear-gradient(135deg,#4cc9f0,#4895ef) !important; border:none !important; color:#fff !important; border-radius:10px !important; }
.btn-danger, .btn-danger:focus { background: linear-gradient(135deg,#e55,#c00) !important; border:none !important; color:#fff !important; border-radius:10px !important; }
.btn-success, .btn-success:focus { background: linear-gradient(135deg,#06d6a0,#1b9aaa) !important; border:none !important; color:#fff !important; border-radius:10px !important; }
.btn-warning, .btn-warning:focus { background: linear-gradient(135deg,#c9a84c,#a8752a) !important; border:none !important; color:#fff !important; border-radius:10px !important; }
.btn-outline-primary { border-color: rgba(201,168,76,0.6) !important; color: #a8752a !important; border-radius:10px !important; }
.btn-outline-primary:hover { background: linear-gradient(135deg,#c9a84c,#a8752a) !important; color:#fff !important; }
.btn-outline-danger { border-color: rgba(220,53,69,0.6) !important; color: #dc3545 !important; border-radius:10px !important; }
.btn-outline-danger:hover { background:#dc3545 !important; color:#fff !important; }
.form-control, .form-select {
    background: rgba(255,255,255,0.92) !important;
    border: 1.5px solid rgba(201,168,76,0.25) !important;
    border-radius: 10px !important; color: #1a1625 !important; transition: all 0.3s;
}
.form-control:focus, .form-select:focus { border-color: #c9a84c !important; box-shadow: 0 0 0 3px rgba(201,168,76,0.15) !important; background: #fff !important; }
label { color: #f0e8d0 !important; font-weight: 500; font-size: 13px; }
.table thead th { background: rgba(26,22,37,0.08) !important; color: #1a1625 !important; font-weight: 600; font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid rgba(201,168,76,0.25) !important; }
.table tbody tr:hover { background: rgba(201,168,76,0.07) !important; }
.table td { border-bottom: 1px solid rgba(0,0,0,0.06) !important; vertical-align: middle; }
.badge.bg-success { background: linear-gradient(135deg,#06d6a0,#1b9aaa) !important; }
.badge.bg-warning { background: linear-gradient(135deg,#c9a84c,#a8752a) !important; color:#fff !important; }
.badge.bg-danger { background: linear-gradient(135deg,#e55,#c00) !important; }
.badge.bg-info { background: linear-gradient(135deg,#4cc9f0,#4895ef) !important; }
.badge.bg-primary { background: linear-gradient(135deg,#1a1625,#2d2445) !important; color:#f5d98b !important; }
.badge.bg-secondary { background: rgba(100,90,120,0.75) !important; }
.alert { border-radius: 12px !important; }
.alert-success { background:rgba(6,214,160,0.15) !important; border:1px solid rgba(6,214,160,0.4) !important; color:#065f46 !important; }
.alert-danger { background:rgba(229,85,85,0.12) !important; border:1px solid rgba(229,85,85,0.4) !important; color:#7f1d1d !important; }
.alert-warning { background:rgba(201,168,76,0.13) !important; border:1px solid rgba(201,168,76,0.4) !important; color:#78350f !important; }
.alert-info { background:rgba(72,149,239,0.12) !important; border:1px solid rgba(72,149,239,0.35) !important; color:#1e3a5f !important; }
.modal-header { background:linear-gradient(135deg,#1a1625,#2d2445) !important; color:#f5d98b !important; border-bottom:1px solid rgba(212,175,55,0.3) !important; border-radius:16px 16px 0 0 !important; }
.modal-title { color:#f5d98b !important; }
.btn-close { filter: invert(1); }
.modal-footer { border-top:1px solid rgba(201,168,76,0.15) !important; }
.list-group-item { border:1px solid rgba(201,168,76,0.15) !important; margin-bottom:4px; border-radius:10px !important; }
.progress { background:rgba(0,0,0,0.1) !important; border-radius:8px !important; }
::-webkit-scrollbar { width:5px; height:5px; }
::-webkit-scrollbar-track { background:rgba(255,255,255,0.05); }
::-webkit-scrollbar-thumb { background:rgba(201,168,76,0.5); border-radius:5px; }
::-webkit-scrollbar-thumb:hover { background:rgba(201,168,76,0.8); }
.border-danger { border:1px solid rgba(229,85,85,0.5) !important; }
.card.bg-primary { background:linear-gradient(135deg,#1a1625,#2d2445) !important; }
.card.bg-success { background:linear-gradient(135deg,#06d6a0,#1b9aaa) !important; }
.card.bg-warning { background:linear-gradient(135deg,#c9a84c,#a8752a) !important; }
.card.bg-info { background:linear-gradient(135deg,#4cc9f0,#4895ef) !important; }
@media (max-width:768px) { body { background-attachment:scroll; } }
</style>

<script>
// Avatar initials live update
const nameField = document.getElementById('nameField');
const avatar    = document.getElementById('avatarCircle');
if(nameField && avatar){
    nameField.addEventListener('input', function(){
        const parts = this.value.trim().split(' ').filter(Boolean);
        avatar.textContent = parts.map(p=>p[0]).join('').toUpperCase().slice(0,2) || '?';
    });
}

// Password strength
const newPw = document.getElementById('newPw');
if(newPw){
    newPw.addEventListener('input', function(){
        let s=0;
        if(this.value.length>=8)s++;
        if(this.value.length>=12)s++;
        if(/[A-Z]/.test(this.value)&&/[0-9]/.test(this.value))s++;
        if(/[^A-Za-z0-9]/.test(this.value))s++;
        const colors=['#e55','#f97316','#c9a84c','#06d6a0'];
        document.querySelectorAll('#strengthBar span').forEach((sp,i)=>{
            sp.style.background = i<s ? (colors[s-1]) : 'rgba(255,255,255,0.15)';
        });
    });
}

// Password match
const confirmPw = document.getElementById('confirmPw');
if(confirmPw && newPw){
    confirmPw.addEventListener('input', function(){
        const hint = document.getElementById('matchHint');
        if(!this.value){ hint.textContent=''; return; }
        if(this.value===newPw.value){ hint.textContent='✓ Passwords match'; hint.style.color='#06d6a0'; }
        else { hint.textContent='✗ Do not match'; hint.style.color='#e55'; }
    });
}

// Submit loading
['profileForm','passwordForm'].forEach(id=>{
    const f=document.getElementById(id);
    if(f) f.addEventListener('submit',function(){
        const btn=this.querySelector('button[type="submit"]');
        if(btn){ btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin me-1"></i> Saving...'; }
    });
});

// Alert dismiss
document.querySelectorAll('.alert').forEach(a=>{
    setTimeout(()=>{ a.style.transition='opacity 0.6s'; a.style.opacity='0'; setTimeout(()=>a.remove(),600); },4500);
});
// Card entrance
document.querySelectorAll('.card').forEach((c,i)=>{
    c.style.opacity='0'; c.style.transform='translateY(18px)';
    setTimeout(()=>{ c.style.transition='opacity 0.45s, transform 0.45s'; c.style.opacity='1'; c.style.transform='translateY(0)'; },80+i*80);
});
</script>
<?php include("includes/footer.php"); ?>
