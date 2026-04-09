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

// Handle delete request
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    // Check if house is occupied
    $check = mysqli_query($conn, "SELECT id FROM tenants WHERE house_id = $id AND status = 'active'");
    if (mysqli_num_rows($check) > 0) {
        $error = "Cannot delete house that is currently occupied.";
    } else {
        $delete = mysqli_prepare($conn, "DELETE FROM houses WHERE id = ?");
        mysqli_stmt_bind_param($delete, "i", $id);
        if (mysqli_stmt_execute($delete)) {
            $message = "House deleted successfully.";
        } else {
            $error = "Error deleting house: " . mysqli_error($conn);
        }
        mysqli_stmt_close($delete);
    }
}

// Handle add/edit form submission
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
    $created_by = $_SESSION['user']['id'];

    if (isset($_POST['id']) && !empty($_POST['id'])) {
        // Update existing house
        $id = intval($_POST['id']);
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
        } else {
            $error = "Error updating house: " . mysqli_error($conn);
        }
        mysqli_stmt_close($update);
    } else {
        // Insert new house
        $insert = mysqli_prepare($conn, "
            INSERT INTO houses (name, house_number, address, city, bedrooms, bathrooms, rent_amount, 
                               security_deposit, description, amenities, status, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($insert, "ssssiiddsssi", 
            $name, $house_number, $address, $city, $bedrooms, $bathrooms, 
            $rent_amount, $security_deposit, $description, $amenities, $status, $created_by
        );
        
        if (mysqli_stmt_execute($insert)) {
            $message = "House added successfully.";
        } else {
            $error = "Error adding house: " . mysqli_error($conn);
        }
        mysqli_stmt_close($insert);
    }
}

// Fetch all houses with tenant count
$houses = mysqli_query($conn, "
    SELECT h.*, 
           COUNT(t.id) as tenant_count,
           GROUP_CONCAT(t.name SEPARATOR ', ') as tenant_names
    FROM houses h
    LEFT JOIN tenants t ON h.id = t.house_id AND t.status = 'active'
    GROUP BY h.id
    ORDER BY h.id DESC
");

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Manage Houses</h2>
            <a href="add_house.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add New House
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

        <!-- Houses Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>House Name</th>
                                <th>Number</th>
                                <th>Location</th>
                                <th>Rent (KES)</th>
                                <th>Bed/Bath</th>
                                <th>Status</th>
                                <th>Tenants</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($houses) > 0): ?>
                                <?php while ($row = mysqli_fetch_assoc($houses)): ?>
                                <tr>
                                    <td>#<?= $row['id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($row['name']) ?></strong>
                                    </td>
                                    <td><?= htmlspecialchars($row['house_number'] ?: '-') ?></td>
                                    <td>
                                        <?= htmlspecialchars($row['address']) ?><br>
                                        <small class="text-muted"><?= htmlspecialchars($row['city']) ?></small>
                                    </td>
                                    <td>
                                        <strong>KES <?= number_format($row['rent_amount'], 2) ?></strong>
                                        <?php if ($row['security_deposit'] > 0): ?>
                                            <br><small class="text-muted">Deposit: KES <?= number_format($row['security_deposit'], 2) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <i class="fas fa-bed"></i> <?= $row['bedrooms'] ?> 
                                        <i class="fas fa-bath ms-2"></i> <?= $row['bathrooms'] ?>
                                    </td>
                                    <td>
                                        <?php
                                        $status_class = [
                                            'available' => 'success',
                                            'occupied' => 'warning',
                                            'maintenance' => 'secondary',
                                            'unavailable' => 'danger'
                                        ];
                                        $status = $row['status'] ?? 'available';
                                        ?>
                                        <span class="badge bg-<?= $status_class[$status] ?? 'secondary' ?>">
                                            <?= ucfirst($status) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($row['tenant_count'] > 0): ?>
                                            <span class="badge bg-info"><?= $row['tenant_count'] ?> tenant(s)</span>
                                            <br>
                                            <small><?= htmlspecialchars(substr($row['tenant_names'] ?? '', 0, 30)) ?>...</small>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">No tenants</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="edit_house.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-info" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="houses.php?delete=<?= $row['id'] ?>" 
                                               class="btn btn-sm btn-danger" 
                                               title="Delete"
                                               onclick="return confirm('Are you sure you want to delete this house?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                            <?php if ($row['status'] == 'available'): ?>
                                                <a href="assign_house.php?house_id=<?= $row['id'] ?>" 
                                                   class="btn btn-sm btn-success" 
                                                   title="Assign to Tenant">
                                                    <i class="fas fa-user-plus"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        <i class="fas fa-home fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No houses found. Click "Add New House" to create one.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row mt-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Houses</h5>
                        <h3><?= mysqli_num_rows($houses) ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5 class="card-title">Available</h5>
                        <?php
                        $available = mysqli_query($conn, "SELECT COUNT(*) as count FROM houses WHERE status = 'available'");
                        $avail_count = mysqli_fetch_assoc($available)['count'];
                        ?>
                        <h3><?= $avail_count ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h5 class="card-title">Occupied</h5>
                        <?php
                        $occupied = mysqli_query($conn, "SELECT COUNT(*) as count FROM houses WHERE status = 'occupied'");
                        $occ_count = mysqli_fetch_assoc($occupied)['count'];
                        ?>
                        <h3><?= $occ_count ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h5 class="card-title">Monthly Revenue</h5>
                        <?php
                        $revenue = mysqli_query($conn, "SELECT COALESCE(SUM(rent_amount),0) as total FROM houses WHERE status = 'occupied'");
                        $rev_total = mysqli_fetch_assoc($revenue)['total'];
                        ?>
                        <h3>KES <?= number_format($rev_total, 2) ?></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Additional styles for the houses page */
.table th {
    background-color: #f8f9fa;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.table td {
    vertical-align: middle;
}

.btn-group .btn {
    margin: 0 2px;
    border-radius: 4px !important;
}

.badge {
    padding: 5px 10px;
    font-size: 0.85rem;
}

.card {
    border: none;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    transition: transform 0.3s;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}
</style>

<script>
// Auto-refresh every 5 minutes (optional)
setTimeout(function() {
    location.reload();
}, 300000);
</script>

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
/* ── Houses JS ── */

// Card entrance
(function(){
    const items = document.querySelectorAll('.card, tr');
    items.forEach((el,i) => {
        el.style.opacity='0'; el.style.transform='translateY(20px)'; el.style.transition='none';
        setTimeout(()=>{ el.style.transition='opacity 0.4s ease, transform 0.4s ease'; el.style.opacity='1'; el.style.transform='translateY(0)'; }, 60*i);
    });
})();

// Live table search
(function(){
    const wrap = document.querySelector('.card .card-body');
    if (!wrap) return;
    const inp = document.createElement('input');
    inp.type='text'; inp.placeholder='🔍  Search houses by name, location, status...';
    inp.className='form-control mb-3';
    inp.style.cssText='font-size:13px; max-width:360px;';
    wrap.prepend(inp);
    inp.addEventListener('input', function(){
        const q = this.value.toLowerCase();
        document.querySelectorAll('tbody tr').forEach(row=>{
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
})();

// Status filter pills
(function(){
    const statuses = ['All','Available','Occupied','Maintenance','Unavailable'];
    const bar = document.createElement('div');
    bar.style.cssText='display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;';
    statuses.forEach(s => {
        const btn = document.createElement('button');
        btn.textContent = s; btn.className='btn btn-sm';
        btn.style.cssText='border-radius:20px;font-size:12px;font-weight:600;border:1.5px solid rgba(201,168,76,0.4);color:#a8752a;background:rgba(201,168,76,0.08);transition:all 0.2s;';
        if (s==='All') { btn.style.background='linear-gradient(135deg,#1a1625,#2d2445)'; btn.style.color='#f5d98b'; btn.style.border='none'; }
        btn.addEventListener('click', function(){
            document.querySelectorAll('[data-filter-btn]').forEach(b=>{ b.style.background='rgba(201,168,76,0.08)'; b.style.color='#a8752a'; b.style.border='1.5px solid rgba(201,168,76,0.4)'; });
            this.style.background='linear-gradient(135deg,#1a1625,#2d2445)'; this.style.color='#f5d98b'; this.style.border='none';
            const filter = s.toLowerCase();
            document.querySelectorAll('tbody tr').forEach(row=>{
                row.style.display = (filter==='all' || row.textContent.toLowerCase().includes(filter)) ? '' : 'none';
            });
        });
        btn.setAttribute('data-filter-btn','');
        bar.appendChild(btn);
    });
    const wrap = document.querySelector('.card .card-body');
    if (wrap) wrap.insertBefore(bar, wrap.firstChild);
})();

// Confirm delete with styled prompt
document.querySelectorAll('a[href*="delete="]').forEach(link => {
    link.addEventListener('click', function(e){
        e.preventDefault();
        if (confirm('⚠️ Delete this house? This cannot be undone.')) {
            window.location.href = this.href;
        }
    });
});

// Animate summary stat cards (count up)
document.querySelectorAll('.card.bg-primary h3, .card.bg-success h3, .card.bg-warning h3, .card.bg-info h3').forEach(el=>{
    const raw = el.textContent.replace(/[^0-9.]/g,'');
    const target = parseFloat(raw); if(isNaN(target)||target===0) return;
    const prefix = el.textContent.includes('KES') ? 'KES ' : '';
    let start=0, dur=1000, t0=null;
    function step(ts){ if(!t0)t0=ts; const p=Math.min((ts-t0)/dur,1), e=1-Math.pow(1-p,3), cur=start+(target-start)*e;
        el.textContent=prefix+(el.textContent.includes('.')?cur.toLocaleString('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2}):Math.floor(cur).toLocaleString());
        if(p<1) requestAnimationFrame(step); }
    setTimeout(()=>requestAnimationFrame(step), 300);
});
</script>

<?php include("includes/footer.php"); ?>