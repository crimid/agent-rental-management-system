<?php
session_start();
require_once "config/db.php";

// Only agents/admins can access
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$message = '';
$error = '';

// Get house ID from URL
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch house data
$query = mysqli_query($conn, "SELECT * FROM houses WHERE id = $id");
$house = mysqli_fetch_assoc($query);

// If house not found, redirect to houses page
if (!$house) {
    header("Location: houses.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = trim($_POST['name']);
    $house_number = trim($_POST['house_number']);
    $address = trim($_POST['address']);
    $city = trim($_POST['city']);
    $bedrooms = intval($_POST['bedrooms']);
    $bathrooms = floatval($_POST['bathrooms']);
    $rent_amount = floatval($_POST['rent_amount']);
    $security_deposit = floatval($_POST['security_deposit'] ?? 0);
    $description = trim($_POST['description']);
    $amenities = trim($_POST['amenities']);
    $status = $_POST['status'];

    // Validation
    if (empty($name) || empty($address) || $rent_amount <= 0) {
        $error = "Please fill all required fields.";
    } else {
        $update = mysqli_prepare($conn, "
            UPDATE houses 
            SET name=?, house_number=?, address=?, city=?, bedrooms=?, bathrooms=?, 
                rent_amount=?, security_deposit=?, description=?, amenities=?, status=?
            WHERE id=?
        ");
        mysqli_stmt_bind_param($update, "ssssiiddsssi", 
            $name, $house_number, $address, $city, $bedrooms, $bathrooms, 
            $rent_amount, $security_deposit, $description, $amenities, $status, $id
        );
        
        if (mysqli_stmt_execute($update)) {
            $message = "House updated successfully.";
            // Refresh house data
            $query = mysqli_query($conn, "SELECT * FROM houses WHERE id = $id");
            $house = mysqli_fetch_assoc($query);
        } else {
            $error = "Error updating house: " . mysqli_error($conn);
        }
        mysqli_stmt_close($update);
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Edit House: <?= htmlspecialchars($house['name']) ?></h2>
            <a href="houses.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Houses
            </a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>House Name *</label>
                            <input type="text" name="name" class="form-control" 
                                   value="<?= htmlspecialchars($house['name']) ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>House Number</label>
                            <input type="text" name="house_number" class="form-control" 
                                   value="<?= htmlspecialchars($house['house_number']) ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Address *</label>
                        <input type="text" name="address" class="form-control" 
                               value="<?= htmlspecialchars($house['address']) ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>City</label>
                            <input type="text" name="city" class="form-control" 
                                   value="<?= htmlspecialchars($house['city']) ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Bedrooms</label>
                            <input type="number" name="bedrooms" class="form-control" 
                                   value="<?= $house['bedrooms'] ?>" min="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Bathrooms</label>
                            <input type="number" name="bathrooms" class="form-control" step="0.5"
                                   value="<?= $house['bathrooms'] ?>" min="0">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Rent Amount (KES) *</label>
                            <input type="number" name="rent_amount" class="form-control" 
                                   value="<?= $house['rent_amount'] ?>" required min="0" step="100">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Security Deposit (KES)</label>
                            <input type="number" name="security_deposit" class="form-control" 
                                   value="<?= $house['security_deposit'] ?>" min="0" step="100">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($house['description']) ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label>Amenities (comma separated)</label>
                        <input type="text" name="amenities" class="form-control" 
                               value="<?= htmlspecialchars($house['amenities']) ?>" 
                               placeholder="WiFi, Parking, Security, Pool">
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Status</label>
                            <select name="status" class="form-select">
                                <option value="available" <?= $house['status'] == 'available' ? 'selected' : '' ?>>Available</option>
                                <option value="occupied" <?= $house['status'] == 'occupied' ? 'selected' : '' ?>>Occupied</option>
                                <option value="maintenance" <?= $house['status'] == 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                <option value="unavailable" <?= $house['status'] == 'unavailable' ? 'selected' : '' ?>>Unavailable</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Created</label>
                            <input type="text" class="form-control" 
                                   value="<?= date('d M Y', strtotime($house['created_at'])) ?>" disabled>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update House
                    </button>
                    <a href="houses.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>

        <!-- Danger Zone -->
        <?php if ($house['status'] != 'occupied'): ?>
        <div class="card mt-4 border-danger">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0">Danger Zone</h5>
            </div>
            <div class="card-body">
                <p>Once you delete a house, there is no going back. Please be certain.</p>
                <a href="houses.php?delete=<?= $house['id'] ?>" 
                   class="btn btn-outline-danger"
                   onclick="return confirm('Are you sure you want to delete this house? This action cannot be undone.')">
                    <i class="fas fa-trash"></i> Delete House
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.card {
    border: none;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.card-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #eee;
    padding: 15px 20px;
}

.card-header h5 {
    margin: 0;
    font-weight: 600;
}

.form-label {
    font-weight: 500;
    color: #495057;
}

.border-danger {
    border: 1px solid #dc3545 !important;
}
</style>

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
/* ── Edit House JS ── */

// Rent vs deposit sanity check
const rentField=document.querySelector('input[name="rent_amount"]');
const depositField=document.querySelector('input[name="security_deposit"]');
if(rentField && depositField){
    function checkDeposit(){
        const rent=parseFloat(rentField.value)||0;
        const dep=parseFloat(depositField.value)||0;
        let hint=document.getElementById('deposit-hint');
        if(!hint){ hint=document.createElement('small'); hint.id='deposit-hint'; hint.style.cssText='display:block;margin-top:4px;font-size:11px;'; depositField.parentNode.appendChild(hint); }
        if(dep>0 && rent>0){
            const months=(dep/rent).toFixed(1);
            hint.textContent='💡 Equals ' + months + ' month(s) rent';
            hint.style.color='#a8752a';
        }
    }
    rentField.addEventListener('input',checkDeposit);
    depositField.addEventListener('input',checkDeposit);
    checkDeposit();
}

// Amenities tag pills
const amenitiesField=document.querySelector('input[name="amenities"]');
if(amenitiesField){
    const pillWrap=document.createElement('div');
    pillWrap.style.cssText='display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;';
    amenitiesField.parentNode.appendChild(pillWrap);
    function renderPills(){
        pillWrap.innerHTML='';
        amenitiesField.value.split(',').map(s=>s.trim()).filter(Boolean).forEach(tag=>{
            const pill=document.createElement('span');
            pill.textContent=tag;
            pill.style.cssText='padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:linear-gradient(135deg,rgba(201,168,76,0.15),rgba(168,117,42,0.1));border:1px solid rgba(201,168,76,0.35);color:#a8752a;';
            pillWrap.appendChild(pill);
        });
    }
    amenitiesField.addEventListener('input',renderPills);
    renderPills();
}

// Submit loading
document.querySelector('form').addEventListener('submit',function(){
    const btn=this.querySelector('button[type="submit"]');
    if(btn){ btn.disabled=true; btn.innerHTML='<i class="fas fa-spinner fa-spin me-1"></i> Saving...'; }
});

// Card entrance
document.querySelectorAll('.card').forEach((c,i)=>{
    c.style.opacity='0'; c.style.transform='translateY(20px)';
    setTimeout(()=>{ c.style.transition='opacity 0.5s, transform 0.5s'; c.style.opacity='1'; c.style.transform='translateY(0)'; }, 100+i*100);
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(a=>{
    setTimeout(()=>{ a.style.transition='opacity 0.6s'; a.style.opacity='0'; setTimeout(()=>a.remove(),600); },4000);
});
</script>

<?php include("includes/footer.php"); ?>