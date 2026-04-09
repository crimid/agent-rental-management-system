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

// Get tenant id and house id
$tenant_query = mysqli_prepare($conn, "SELECT id, house_id FROM tenants WHERE user_id = ?");
mysqli_stmt_bind_param($tenant_query, "i", $user_id);
mysqli_stmt_execute($tenant_query);
$tenant_result = mysqli_stmt_get_result($tenant_query);
$tenant = mysqli_fetch_assoc($tenant_result);
$tenant_id = $tenant['id'] ?? 0;
$house_id = $tenant['house_id'] ?? 0;
mysqli_stmt_close($tenant_query);

// Handle new request submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_request'])) {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $priority = $_POST['priority'];

    if (empty($title) || empty($description)) {
        $error = "Please fill all fields.";
    } elseif (!$tenant_id || !$house_id) {
        $error = "You must be assigned a house to submit a request.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO maintenance_requests (tenant_id, house_id, title, description, priority, status, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())
        ");
        mysqli_stmt_bind_param($stmt, "iisss", $tenant_id, $house_id, $title, $description, $priority);
        if (mysqli_stmt_execute($stmt)) {
            $message = "Maintenance request submitted successfully.";
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

// Fetch existing requests
$requests = [];
if ($tenant_id) {
    $stmt = mysqli_prepare($conn, "
        SELECT * FROM maintenance_requests
        WHERE tenant_id = ?
        ORDER BY created_at DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $tenant_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $requests[] = $row;
    }
    mysqli_stmt_close($stmt);
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4">Maintenance Requests</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <!-- New Request Form -->
        <div class="card mb-4">
            <div class="card-header">Submit New Request</div>
            <div class="card-body">
                <form method="post">
                    <div class="mb-3">
                        <label>Title</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label>Priority</label>
                        <select name="priority" class="form-select">
                            <option value="low">Low</option>
                            <option value="medium" selected>Medium</option>
                            <option value="high">High</option>
                            <option value="emergency">Emergency</option>
                        </select>
                    </div>
                    <button type="submit" name="submit_request" class="btn btn-primary">Submit Request</button>
                </form>
            </div>
        </div>

        <!-- Existing Requests -->
        <h4>Previous Requests</h4>
        <?php if (empty($requests)): ?>
            <div class="alert alert-info">No maintenance requests found.</div>
        <?php else: ?>
            <div class="card">
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Title</th>
                                <th>Priority</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $r): ?>
                                <tr>
                                    <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                                    <td><?= htmlspecialchars($r['title']) ?></td>
                                    <td><span class="badge bg-<?= $r['priority'] == 'emergency' ? 'danger' : ($r['priority'] == 'high' ? 'warning' : 'info') ?>"><?= ucfirst($r['priority']) ?></span></td>
                                    <td><span class="badge bg-secondary"><?= ucfirst($r['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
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
/* ── Maintenance JS ── */

// Form field character counter for description
const desc = document.querySelector('textarea[name="description"]');
if (desc) {
    const counter = document.createElement('small');
    counter.style.cssText = 'float:right;color:rgba(240,232,208,0.7);font-size:11px;';
    counter.textContent = '0 / 500 characters';
    desc.parentNode.appendChild(counter);
    desc.addEventListener('input', function(){
        const len = this.value.length;
        counter.textContent = len + ' / 500 characters';
        counter.style.color = len > 450 ? '#e55' : 'rgba(240,232,208,0.7)';
        this.style.borderColor = len > 500 ? '#e55' : '';
    });
}

// Priority badge colour preview next to select
const prioritySelect = document.querySelector('select[name="priority"]');
if (prioritySelect) {
    const preview = document.createElement('span');
    preview.style.cssText = 'display:inline-block;margin-left:10px;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600;vertical-align:middle;transition:all 0.3s;';
    prioritySelect.parentNode.appendChild(preview);
    const colors = { low:'linear-gradient(135deg,#4cc9f0,#4895ef)', medium:'linear-gradient(135deg,#c9a84c,#a8752a)', high:'linear-gradient(135deg,#f97316,#ea580c)', emergency:'linear-gradient(135deg,#e55,#c00)' };
    function updatePreview(val){ preview.style.background=colors[val]||colors.medium; preview.style.color='#fff'; preview.textContent=val.charAt(0).toUpperCase()+val.slice(1); }
    prioritySelect.addEventListener('change', ()=>updatePreview(prioritySelect.value));
    updatePreview(prioritySelect.value);
}

// Table row entrance animation
document.querySelectorAll('tbody tr').forEach((row,i)=>{
    row.style.opacity='0'; row.style.transform='translateX(-15px)';
    setTimeout(()=>{ row.style.transition='opacity 0.4s, transform 0.4s'; row.style.opacity='1'; row.style.transform='translateX(0)'; }, 80*i);
});

// Submit button loading state
const form = document.querySelector('form');
if (form) form.addEventListener('submit', function(){
    const btn = this.querySelector('button[type="submit"]');
    if (btn) { btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin me-1"></i> Submitting...'; }
});

// Auto-dismiss alerts after 4s
document.querySelectorAll('.alert').forEach(alert=>{
    setTimeout(()=>{ alert.style.transition='opacity 0.6s'; alert.style.opacity='0'; setTimeout(()=>alert.remove(),600); }, 4000);
});
</script>

<?php include("includes/footer.php"); ?>
