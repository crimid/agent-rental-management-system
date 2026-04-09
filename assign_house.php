<?php
session_start();
require_once "config/db.php";

// Only agents/admins can access
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$agent_id = $_SESSION['user']['id'];
$user_role = $_SESSION['user']['role'];
$message = '';
$error = '';

// Handle assignment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign'])) {
    $tenant_id = intval($_POST['tenant_id']);
    $house_id = intval($_POST['house_id']);
    $rent_amount = floatval($_POST['rent_amount']);
    $lease_start = $_POST['lease_start'];
    $lease_end = $_POST['lease_end'];
    $payment_due_day = intval($_POST['payment_due_day']);

    // Update tenant with house assignment
    $update = mysqli_prepare($conn, "
        UPDATE tenants 
        SET house_id = ?, rent_amount = ?, lease_start_date = ?, lease_end_date = ?, payment_due_day = ?, status = 'active'
        WHERE id = ?
    ");
    mysqli_stmt_bind_param($update, "idssii", $house_id, $rent_amount, $lease_start, $lease_end, $payment_due_day, $tenant_id);
    
    if (mysqli_stmt_execute($update)) {
        mysqli_query($conn, "UPDATE houses SET status = 'occupied', is_occupied = 1 WHERE id = $house_id");
        $message = "House assigned successfully!";
    } else {
        $error = "Error assigning house: " . mysqli_error($conn);
    }
    mysqli_stmt_close($update);
}

// Get all unassigned tenants
$unassigned_tenants = mysqli_query($conn, "
    SELECT t.*, u.name as user_name, u.email, u.phone
    FROM tenants t
    JOIN users u ON t.user_id = u.id
    WHERE t.house_id IS NULL
    ORDER BY t.created_at DESC
");

// Get all available houses
if ($user_role === 'admin') {
    $available_houses = mysqli_query($conn, "
        SELECT h.*, a.name as apartment_name
        FROM houses h
        LEFT JOIN apartments a ON h.apartment_id = a.id
        WHERE h.status = 'available' AND h.is_occupied = 0
        ORDER BY a.name ASC, h.unit_number ASC
    ");
} else {
    $available_houses = mysqli_query($conn, "
        SELECT h.*, a.name as apartment_name
        FROM houses h
        LEFT JOIN apartments a ON h.apartment_id = a.id
        WHERE h.status = 'available' AND h.is_occupied = 0 AND h.created_by = $agent_id
        ORDER BY a.name ASC, h.unit_number ASC
    ");
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4"><i class="fas fa-hand-pointer"></i> Assign Houses to Tenants</h2>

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

        <div class="row">
            <!-- Unassigned Tenants Column -->
            <div class="col-md-5 mb-4">
                <div class="card assign-card">
                    <div class="card-header">
                        <h5><i class="fas fa-users"></i> Unassigned Tenants</h5>
                        <span class="badge bg-primary"><?= mysqli_num_rows($unassigned_tenants) ?> pending</span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (mysqli_num_rows($unassigned_tenants) == 0): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                <p class="text-muted">No unassigned tenants.</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php while ($tenant = mysqli_fetch_assoc($unassigned_tenants)): ?>
                                    <div class="list-group-item tenant-item" data-tenant-id="<?= $tenant['id'] ?>" data-tenant-name="<?= htmlspecialchars($tenant['user_name']) ?>">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <h6 class="mb-1"><?= htmlspecialchars($tenant['user_name']) ?></h6>
                                                <small class="text-muted">
                                                    <i class="fas fa-envelope"></i> <?= htmlspecialchars($tenant['email']) ?><br>
                                                    <i class="fas fa-phone"></i> <?= htmlspecialchars($tenant['phone'] ?: 'N/A') ?>
                                                </small>
                                            </div>
                                            <div class="tenant-status">
                                                <span class="badge bg-warning">Pending</span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Available Houses Column -->
            <div class="col-md-7 mb-4">
                <div class="card assign-card">
                    <div class="card-header">
                        <h5><i class="fas fa-building"></i> Available Houses/Units</h5>
                        <span class="badge bg-success"><?= mysqli_num_rows($available_houses) ?> available</span>
                    </div>
                    <div class="card-body">
                        <div class="row" id="housesContainer">
                            <?php if (mysqli_num_rows($available_houses) == 0): ?>
                                <div class="col-12">
                                    <div class="text-center py-5">
                                        <i class="fas fa-home fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No available houses/units.</p>
                                        <a href="add_house.php" class="btn btn-sm btn-primary">Add a House</a>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php while ($house = mysqli_fetch_assoc($available_houses)): ?>
                                    <div class="col-md-6 mb-3 house-item" data-house-id="<?= $house['id'] ?>" data-house-name="<?= htmlspecialchars($house['unit_number'] ?: $house['name']) ?>" data-house-rent="<?= $house['rent_amount'] ?>">
                                        <div class="house-card">
                                            <?php if ($house['apartment_name']): ?>
                                                <div class="house-badge"><?= htmlspecialchars($house['apartment_name']) ?></div>
                                            <?php endif; ?>
                                            <div class="house-number">Unit <?= htmlspecialchars($house['unit_number'] ?: $house['house_number']) ?></div>
                                            <div class="house-details">
                                                <span><i class="fas fa-bed"></i> <?= $house['bedrooms'] ?> bd</span>
                                                <span><i class="fas fa-bath"></i> <?= $house['bathrooms'] ?> ba</span>
                                                <span><i class="fas fa-money-bill"></i> KES <?= number_format($house['rent_amount'], 2) ?></span>
                                            </div>
                                            <div class="house-actions">
                                                <button class="btn btn-sm btn-outline-primary select-house-btn">Select Unit</button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Assignment Modal -->
<div class="modal fade" id="assignModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title">Assign House to <span id="modalTenantName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="tenant_id" id="modalTenantId">
                    <input type="hidden" name="house_id" id="modalHouseId">
                    
                    <div class="mb-3">
                        <label>Selected House</label>
                        <input type="text" id="selectedHouseName" class="form-control" readonly>
                    </div>

                    <div class="mb-3">
                        <label>Rent Amount (KES)</label>
                        <input type="number" name="rent_amount" id="rentAmount" class="form-control" required min="0" step="100">
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Lease Start Date</label>
                            <input type="date" name="lease_start" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Lease End Date</label>
                            <input type="date" name="lease_end" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Payment Due Day (1-31)</label>
                        <input type="number" name="payment_due_day" class="form-control" value="5" min="1" max="31" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign" class="btn btn-primary">Assign House</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Assign Card Styles */
.assign-card {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.18);
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 8px 32px rgba(0,0,0,0.15);
}

.assign-card .card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    color: #f5d98b;
    padding: 15px 20px;
    border-bottom: 1px solid rgba(212,175,55,0.3);
}

.assign-card .card-header h5 {
    margin: 0;
    color: #f5d98b;
}

/* Tenant List Styles */
.tenant-item {
    cursor: pointer;
    transition: all 0.3s ease;
    border-left: 3px solid transparent;
}

.tenant-item:hover {
    background: rgba(201,168,76,0.1) !important;
    transform: translateX(5px);
}

.tenant-item.selected {
    background: rgba(201,168,76,0.15) !important;
    border-left-color: #c9a84c;
}

/* House Card Styles */
.house-card {
    background: rgba(255,255,255,0.9);
    border: 2px solid rgba(212,175,55,0.2);
    border-radius: 16px;
    padding: 15px;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.house-card:hover {
    transform: translateY(-5px);
    border-color: #c9a84c;
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
}

.house-card.selected {
    border-color: #28a745;
    background: rgba(40,167,69,0.05);
}

.house-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    background: rgba(201,168,76,0.2);
    color: #a8752a;
    font-size: 10px;
    padding: 3px 8px;
    border-radius: 20px;
}

.house-number {
    font-size: 1.2rem;
    font-weight: bold;
    color: #333;
    margin-bottom: 10px;
}

.house-details {
    display: flex;
    gap: 15px;
    margin-bottom: 15px;
    font-size: 0.85rem;
    color: #666;
}

.house-details i {
    color: #c9a84c;
    width: 16px;
}

.house-actions {
    text-align: center;
}

.select-house-btn {
    width: 100%;
    transition: all 0.3s;
}

.select-house-btn:hover {
    background: linear-gradient(135deg, #c9a84c, #a8752a);
    color: white;
    border-color: transparent;
}

/* Animation Classes */
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.tenant-item, .house-item {
    animation: fadeIn 0.4s ease forwards;
    opacity: 0;
}

.tenant-item:nth-child(1) { animation-delay: 0.05s; }
.tenant-item:nth-child(2) { animation-delay: 0.1s; }
.tenant-item:nth-child(3) { animation-delay: 0.15s; }
.tenant-item:nth-child(4) { animation-delay: 0.2s; }
.tenant-item:nth-child(5) { animation-delay: 0.25s; }

.house-item:nth-child(1) { animation-delay: 0.05s; }
.house-item:nth-child(2) { animation-delay: 0.1s; }
.house-item:nth-child(3) { animation-delay: 0.15s; }
.house-item:nth-child(4) { animation-delay: 0.2s; }

/* Badge styles */
.badge.bg-primary {
    background: linear-gradient(135deg, #1a1625, #2d2445) !important;
    color: #f5d98b !important;
    padding: 5px 10px;
    border-radius: 20px;
}

.badge.bg-success {
    background: linear-gradient(135deg, #28a745, #20c997) !important;
}

.badge.bg-warning {
    background: linear-gradient(135deg, #ffc107, #fd7e14) !important;
    color: #333;
}

/* Responsive */
@media (max-width: 768px) {
    .house-details {
        flex-direction: column;
        gap: 5px;
    }
}
</style>

<script>
let selectedTenantId = null;
let selectedTenantName = null;
let selectedHouseId = null;
let selectedHouseName = null;
let selectedHouseRent = null;

// Handle tenant selection
document.querySelectorAll('.tenant-item').forEach(item => {
    item.addEventListener('click', function() {
        // Remove selected class from all tenants
        document.querySelectorAll('.tenant-item').forEach(t => t.classList.remove('selected'));
        
        // Add selected class to clicked tenant
        this.classList.add('selected');
        
        // Store tenant info
        selectedTenantId = this.getAttribute('data-tenant-id');
        selectedTenantName = this.getAttribute('data-tenant-name');
        
        // Store in modal
        document.getElementById('modalTenantId').value = selectedTenantId;
        document.getElementById('modalTenantName').innerText = selectedTenantName;
        
        // If house already selected, show modal
        if (selectedHouseId) {
            showAssignModal();
        }
    });
});

// Handle house selection
document.querySelectorAll('.select-house-btn').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.stopPropagation();
        const houseItem = this.closest('.house-item');
        
        // Remove selected class from all houses
        document.querySelectorAll('.house-card').forEach(card => card.classList.remove('selected'));
        
        // Add selected class to clicked house
        houseItem.querySelector('.house-card').classList.add('selected');
        
        // Store house info
        selectedHouseId = houseItem.getAttribute('data-house-id');
        selectedHouseName = houseItem.getAttribute('data-house-name');
        selectedHouseRent = houseItem.getAttribute('data-house-rent');
        
        // Update modal fields
        document.getElementById('modalHouseId').value = selectedHouseId;
        document.getElementById('selectedHouseName').value = selectedHouseName;
        document.getElementById('rentAmount').value = selectedHouseRent;
        
        // If tenant already selected, show modal
        if (selectedTenantId) {
            showAssignModal();
        }
    });
});

function showAssignModal() {
    // Set default dates
    let today = new Date();
    let nextYear = new Date();
    nextYear.setFullYear(today.getFullYear() + 1);
    
    document.querySelector('input[name="lease_start"]').value = today.toISOString().split('T')[0];
    document.querySelector('input[name="lease_end"]').value = nextYear.toISOString().split('T')[0];
    
    // Show modal
    new bootstrap.Modal(document.getElementById('assignModal')).show();
}

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});

// Form validation
document.querySelector('form')?.addEventListener('submit', function(e) {
    if (!selectedHouseId) {
        e.preventDefault();
        alert('Please select a house to assign.');
        return false;
    }
    
    const btn = this.querySelector('button[name="assign"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Assigning...';
    }
});
</script>

<?php include("includes/footer.php"); ?>