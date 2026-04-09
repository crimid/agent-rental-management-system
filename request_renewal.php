<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'tenant') {
    header("Location: login.php"); exit();
}

$user_id = $_SESSION['user']['id'];

$tq = mysqli_prepare($conn, "SELECT id FROM tenants WHERE user_id = ?");
mysqli_stmt_bind_param($tq, "i", $user_id);
mysqli_stmt_execute($tq);
$tenant = mysqli_fetch_assoc(mysqli_stmt_get_result($tq));
$tenant_id = $tenant['id'] ?? 0;
mysqli_stmt_close($tq);

$lease = null;
if ($tenant_id) {
    $dq = mysqli_prepare($conn, "SELECT * FROM documents WHERE tenant_id = ? AND document_type = 'lease' ORDER BY created_at DESC LIMIT 1");
    mysqli_stmt_bind_param($dq, "i", $tenant_id);
    mysqli_stmt_execute($dq);
    $lease = mysqli_fetch_assoc(mysqli_stmt_get_result($dq));
    mysqli_stmt_close($dq);
}

include("includes/header.php");
include("includes/sidebar.php");
?>
<div class="content">
  <div class="container-fluid">
    <h2 class="mb-4"><i class="fas fa-sync-alt me-2"></i>Request Lease Renewal</h2>
    <div class="alert alert-info mb-4"><i class="fas fa-info-circle me-2"></i>Your current lease document is shown below. To request renewal, download it and contact your agent via the <a href="contact_agent.php">Contact Agent</a> page.</div>
    <?php if ($lease): ?>
      <div class="card">
        <div class="card-header"><h5><i class="fas fa-file-contract me-2"></i>Lease Agreement</h5></div>
        <div class="card-body">
          <div class="row align-items-center">
            <div class="col-md-8">
              <p class="mb-2"><i class="fas fa-file me-2" style="color:#c9a84c;"></i><strong>Document:</strong> <?= htmlspecialchars($lease['document_name']) ?></p>
              <p class="mb-0"><i class="fas fa-calendar me-2" style="color:#c9a84c;"></i><strong>Uploaded:</strong> <?= date('d M Y', strtotime($lease['created_at'])) ?></p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
              <a href="<?= htmlspecialchars($lease['file_path']) ?>" class="btn btn-primary me-2" target="_blank">
                <i class="fas fa-eye me-1"></i> View
              </a>
              <a href="<?= htmlspecialchars($lease['file_path']) ?>" class="btn btn-success" download>
                <i class="fas fa-download me-1"></i> Download
              </a>
            </div>
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-body text-center py-5">
          <i class="fas fa-file-times fa-3x mb-3" style="color:#c9a84c;opacity:0.6;"></i>
          <h5 style="color:#1a1625;">No lease document found</h5>
          <p class="text-muted">Your agent hasn't uploaded a lease document yet.</p>
          <a href="contact_agent.php" class="btn btn-primary mt-2">
            <i class="fas fa-headset me-1"></i> Contact Agent
          </a>
        </div>
      </div>
    <?php endif; ?>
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
// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(a=>{
    setTimeout(()=>{ a.style.transition='opacity 0.6s'; a.style.opacity='0'; setTimeout(()=>a.remove(),600); },4500);
});
// Card entrance stagger
document.querySelectorAll('.card').forEach((c,i)=>{
    c.style.opacity='0'; c.style.transform='translateY(18px)';
    setTimeout(()=>{ c.style.transition='opacity 0.45s, transform 0.45s'; c.style.opacity='1'; c.style.transform='translateY(0)'; },80+i*80);
});
// Submit button loading state
document.querySelectorAll('form').forEach(form=>{
    form.addEventListener('submit',function(){
        const btn=this.querySelector('button[type="submit"]');
        if(btn && !btn.dataset.noload){ btn.disabled=true; btn.dataset.orig=btn.innerHTML; btn.innerHTML='<i class="fas fa-spinner fa-spin me-1"></i> Please wait...'; }
    });
});
</script>

<?php include("includes/footer.php"); ?>
