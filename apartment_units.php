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
$apartment_id = intval($_GET['id'] ?? 0);
$message = '';
$error = '';

// Get apartment details
$apartment = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT a.*, u.name as agent_name
    FROM apartments a
    LEFT JOIN users u ON a.created_by = u.id
    WHERE a.id = $apartment_id
"));

if (!$apartment) {
    header("Location: apartments.php");
    exit();
}

// Get all units in this apartment
$units_query = mysqli_query($conn, "
    SELECT h.*, t.name as tenant_name, t.id as tenant_id, t.phone as tenant_phone
    FROM houses h
    LEFT JOIN tenants t ON h.id = t.house_id AND t.status = 'active'
    WHERE h.apartment_id = $apartment_id
    ORDER BY CAST(h.unit_number AS UNSIGNED) ASC
");

$total_units = mysqli_num_rows($units_query);
$occupied_count = 0;
$available_count = 0;
$total_rent = 0;

$units = [];
while ($unit = mysqli_fetch_assoc($units_query)) {
    if ($unit['is_occupied'] || $unit['tenant_id']) {
        $occupied_count++;
    } else {
        $available_count++;
    }
    $total_rent += $unit['rent_amount'];
    $units[] = $unit;
}

$occupancy_rate = $total_units > 0 ? round(($occupied_count / $total_units) * 100, 1) : 0;

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <!-- Header with Apartment Info -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="apartment-header-card">
                    <div class="apartment-header-content">
                        <div>
                            <div class="apartment-badge">Apartment Complex</div>
                            <h1 class="apartment-title"><?= htmlspecialchars($apartment['name']) ?></h1>
                            <p class="apartment-address">
                                <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($apartment['address']) ?>, <?= htmlspecialchars($apartment['city']) ?>
                            </p>
                            <div class="apartment-meta">
                                <span class="meta-item"><i class="fas fa-building"></i> <?= $apartment['total_units'] ?> Total Units</span>
                                <span class="meta-item"><i class="fas fa-user-tie"></i> Managed by: <?= htmlspecialchars($apartment['agent_name'] ?: 'You') ?></span>
                                <span class="meta-item"><i class="fas fa-calendar"></i> Created: <?= date('M d, Y', strtotime($apartment['created_at'])) ?></span>
                            </div>
                        </div>
                        <div class="apartment-actions">
                            <a href="add_units.php?apartment_id=<?= $apartment_id ?>" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Add Units
                            </a>
                            <a href="apartments.php" class="btn btn-outline-primary">
                                <i class="fas fa-arrow-left"></i> Back
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-primary">
                        <i class="fas fa-home"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $total_units ?></h3>
                        <p>Total Units</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-success">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $occupied_count ?></h3>
                        <p>Occupied Units</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-warning">
                        <i class="fas fa-door-open"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $available_count ?></h3>
                        <p>Available Units</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-info">
                        <i class="fas fa-percent"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $occupancy_rate ?>%</h3>
                        <p>Occupancy Rate</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Occupancy Progress -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="progress-card">
                    <div class="progress-header">
                        <span><i class="fas fa-chart-line"></i> Overall Occupancy</span>
                        <span class="progress-percentage"><?= $occupancy_rate ?>%</span>
                    </div>
                    <div class="progress mt-2">
                        <div class="progress-bar bg-success" style="width: <?= $occupancy_rate ?>%">
                            <?= $occupancy_rate ?>%
                        </div>
                    </div>
                    <div class="progress-stats mt-3">
                        <div class="stat">
                            <span class="stat-dot occupied"></span>
                            <span>Occupied: <strong><?= $occupied_count ?></strong> units</span>
                        </div>
                        <div class="stat">
                            <span class="stat-dot available"></span>
                            <span>Available: <strong><?= $available_count ?></strong> units</span>
                        </div>
                        <div class="stat">
                            <span class="stat-dot total"></span>
                            <span>Total Monthly Rent: <strong>KES <?= number_format($total_rent, 2) ?></strong></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Units Grid/Layout Toggle -->
        <div class="row mb-3">
            <div class="col-12">
                <div class="view-toggle">
                    <button class="btn btn-sm btn-primary active" id="gridViewBtn" onclick="viewAsGrid()">
                        <i class="fas fa-th"></i> Grid View
                    </button>
                    <button class="btn btn-sm btn-outline-primary" id="listViewBtn" onclick="viewAsList()">
                        <i class="fas fa-list"></i> List View
                    </button>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="unitSearch" placeholder="Search units..." class="form-control">
                    </div>
                </div>
            </div>
        </div>

        <!-- Grid View -->
        <div id="gridView" class="units-grid">
            <?php if (empty($units)): ?>
                <div class="empty-state">
                    <i class="fas fa-building fa-3x text-muted mb-3"></i>
                    <h5>No Units Yet</h5>
                    <p class="text-muted">Click "Add Units" to add units to this apartment.</p>
                    <a href="add_units.php?apartment_id=<?= $apartment_id ?>" class="btn btn-primary">Add Units</a>
                </div>
            <?php else: ?>
                <?php foreach ($units as $unit): ?>
                    <div class="unit-card <?= $unit['is_occupied'] ? 'occupied' : 'available' ?>" data-unit-number="<?= $unit['unit_number'] ?>">
                        <div class="unit-card-header">
                            <span class="unit-number">Unit <?= htmlspecialchars($unit['unit_number']) ?></span>
                            <span class="unit-status-badge <?= $unit['is_occupied'] ? 'bg-danger' : 'bg-success' ?>">
                                <?= $unit['is_occupied'] ? 'Occupied' : 'Available' ?>
                            </span>
                        </div>
                        <div class="unit-card-body">
                            <div class="unit-details">
                                <div class="detail-item">
                                    <i class="fas fa-layer-group"></i>
                                    <span>Floor <?= $unit['floor_number'] ?: 'G' ?></span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-bed"></i>
                                    <span><?= $unit['bedrooms'] ?> bd</span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-bath"></i>
                                    <span><?= $unit['bathrooms'] ?> ba</span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-money-bill-wave"></i>
                                    <span>KES <?= number_format($unit['rent_amount'], 0) ?></span>
                                </div>
                            </div>
                            <?php if ($unit['is_occupied'] && $unit['tenant_name']): ?>
                                <div class="tenant-info">
                                    <i class="fas fa-user-circle"></i>
                                    <span><?= htmlspecialchars($unit['tenant_name']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="unit-card-footer">
                            <?php if (!$unit['is_occupied']): ?>
                                <a href="assign_house.php?house_id=<?= $unit['id'] ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-user-plus"></i> Assign Tenant
                                </a>
                            <?php else: ?>
                                <a href="view_tenant.php?id=<?= $unit['tenant_id'] ?>" class="btn btn-sm btn-info">
                                    <i class="fas fa-eye"></i> View Tenant
                                </a>
                            <?php endif; ?>
                            <a href="edit_house.php?id=<?= $unit['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- List View (hidden by default) -->
        <div id="listView" style="display: none;">
            <div class="table-card">
                <div class="table-responsive">
                    <table class="table units-table">
                        <thead>
                            <tr>
                                <th>Unit #</th>
                                <th>Floor</th>
                                <th>Bedrooms</th>
                                <th>Bathrooms</th>
                                <th>Rent (KES)</th>
                                <th>Status</th>
                                <th>Tenant</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($units as $unit): ?>
                                <tr>
                                    <td><strong><?= $unit['unit_number'] ?></strong></td>
                                    <td><?= $unit['floor_number'] ?: 'G' ?></td>
                                    <td><?= $unit['bedrooms'] ?></td>
                                    <td><?= $unit['bathrooms'] ?></td>
                                    <td>KES <?= number_format($unit['rent_amount'], 2) ?></td>
                                    <td>
                                        <span class="status-badge <?= $unit['is_occupied'] ? 'occupied' : 'available' ?>">
                                            <?= $unit['is_occupied'] ? 'Occupied' : 'Available' ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($unit['tenant_name'] ?: '-') ?></td>
                                    <td>
                                        <div class="table-actions">
                                            <?php if (!$unit['is_occupied']): ?>
                                                <a href="assign_house.php?house_id=<?= $unit['id'] ?>" class="btn-action" title="Assign Tenant">
                                                    <i class="fas fa-user-plus"></i>
                                                </a>
                                            <?php endif; ?>
                                            <a href="edit_house.php?id=<?= $unit['id'] ?>" class="btn-action" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                     </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Premium Background */
body {
    background: #0f0c1a;
    background-image: linear-gradient(rgba(15,12,26,0.70), rgba(15,12,26,0.70)),
        url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
    background-size: cover;
    background-position: center;
    background-attachment: fixed;
    min-height: 100vh;
}

/* Apartment Header Card */
.apartment-header-card {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    border-radius: 20px;
    padding: 25px 30px;
    border: 1px solid rgba(212,175,55,0.3);
    backdrop-filter: blur(14px);
    box-shadow: 0 8px 32px rgba(0,0,0,0.2);
}

.apartment-header-content {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 20px;
}

.apartment-badge {
    background: rgba(201,168,76,0.2);
    color: #f5d98b;
    font-size: 0.75rem;
    padding: 4px 12px;
    border-radius: 20px;
    display: inline-block;
    margin-bottom: 10px;
}

.apartment-title {
    color: #f5d98b;
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 8px;
}

.apartment-address {
    color: rgba(245,217,139,0.7);
    margin-bottom: 12px;
}

.apartment-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
}

.meta-item {
    font-size: 0.85rem;
    color: rgba(255,255,255,0.6);
}

.meta-item i {
    color: #c9a84c;
    margin-right: 5px;
}

.apartment-actions {
    display: flex;
    gap: 10px;
}

/* Stat Cards */
.stat-card {
    background: rgba(255,255,255,0.93);
    backdrop-filter: blur(14px);
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    border: 1px solid rgba(212,175,55,0.18);
    transition: transform 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-icon {
    width: 55px;
    height: 55px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: white;
}

.stat-icon.bg-primary { background: linear-gradient(135deg, #4361ee, #4895ef); }
.stat-icon.bg-success { background: linear-gradient(135deg, #28a745, #20c997); }
.stat-icon.bg-warning { background: linear-gradient(135deg, #ffc107, #fd7e14); }
.stat-icon.bg-info { background: linear-gradient(135deg, #17a2b8, #4cc9f0); }

.stat-info h3 {
    font-size: 1.8rem;
    font-weight: 700;
    margin: 0;
    color: #333;
}

.stat-info p {
    margin: 0;
    color: #666;
    font-size: 0.85rem;
}

/* Progress Card */
.progress-card {
    background: rgba(255,255,255,0.93);
    backdrop-filter: blur(14px);
    border-radius: 16px;
    padding: 20px;
    border: 1px solid rgba(212,175,55,0.18);
}

.progress-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
    color: #333;
    font-weight: 500;
}

.progress-percentage {
    font-weight: 700;
    color: #28a745;
}

.progress {
    height: 10px;
    border-radius: 10px;
    background: rgba(0,0,0,0.1);
}

.progress-bar {
    border-radius: 10px;
    transition: width 1s ease;
}

.progress-stats {
    display: flex;
    gap: 30px;
    flex-wrap: wrap;
}

.progress-stats .stat {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.85rem;
    color: #555;
}

.stat-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.stat-dot.occupied { background: #28a745; }
.stat-dot.available { background: #ffc107; }
.stat-dot.total { background: #17a2b8; }

/* View Toggle */
.view-toggle {
    display: flex;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
}

.search-box {
    position: relative;
    width: 250px;
}

.search-box i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #999;
}

.search-box input {
    padding-left: 35px;
    border-radius: 10px;
    background: rgba(255,255,255,0.9);
    border: 1px solid rgba(212,175,55,0.25);
}

/* Units Grid */
.units-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.unit-card {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(14px);
    border-radius: 16px;
    overflow: hidden;
    transition: transform 0.3s, box-shadow 0.3s;
    border: 1px solid rgba(212,175,55,0.2);
}

.unit-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(0,0,0,0.2);
}

.unit-card.available {
    border-left: 4px solid #28a745;
}

.unit-card.occupied {
    border-left: 4px solid #dc3545;
}

.unit-card-header {
    padding: 15px;
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.unit-number {
    font-size: 1.2rem;
    font-weight: bold;
    color: #f5d98b;
}

.unit-status-badge {
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
    color: white;
}

.unit-card-body {
    padding: 15px;
}

.unit-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 12px;
}

.detail-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.85rem;
    color: #555;
}

.detail-item i {
    color: #c9a84c;
    width: 20px;
}

.tenant-info {
    background: rgba(201,168,76,0.1);
    padding: 8px 12px;
    border-radius: 10px;
    font-size: 0.8rem;
    color: #333;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tenant-info i {
    color: #c9a84c;
}

.unit-card-footer {
    padding: 12px 15px;
    border-top: 1px solid rgba(212,175,55,0.15);
    display: flex;
    gap: 10px;
    background: rgba(248,249,250,0.5);
}

.unit-card-footer .btn {
    flex: 1;
}

/* Table Card */
.table-card {
    background: rgba(255,255,255,0.93);
    backdrop-filter: blur(14px);
    border-radius: 16px;
    padding: 20px;
    border: 1px solid rgba(212,175,55,0.18);
    margin-top: 20px;
}

.units-table {
    margin: 0;
}

.units-table thead th {
    background: rgba(26,22,37,0.05);
    color: #333;
    font-weight: 600;
    font-size: 0.85rem;
    text-transform: uppercase;
    padding: 12px;
}

.units-table tbody td {
    padding: 12px;
    vertical-align: middle;
}

.status-badge {
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.status-badge.occupied {
    background: rgba(220,53,69,0.15);
    color: #dc3545;
}

.status-badge.available {
    background: rgba(40,167,69,0.15);
    color: #28a745;
}

.table-actions {
    display: flex;
    gap: 8px;
}

.btn-action {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #f8f9fa;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #6c757d;
    text-decoration: none;
    transition: all 0.3s;
}

.btn-action:hover {
    background: var(--primary);
    color: white;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: rgba(255,255,255,0.93);
    border-radius: 20px;
    backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.18);
}

/* Responsive */
@media (max-width: 768px) {
    .apartment-header-content {
        flex-direction: column;
    }
    
    .apartment-actions {
        width: 100%;
    }
    
    .apartment-actions .btn {
        flex: 1;
        text-align: center;
    }
    
    .units-grid {
        grid-template-columns: 1fr;
    }
    
    .progress-stats {
        flex-direction: column;
        gap: 10px;
    }
    
    .view-toggle {
        flex-direction: column;
    }
    
    .search-box {
        width: 100%;
    }
}

/* Scrollbar */
::-webkit-scrollbar {
    width: 5px;
}

::-webkit-scrollbar-track {
    background: rgba(255,255,255,0.05);
}

::-webkit-scrollbar-thumb {
    background: rgba(201,168,76,0.5);
    border-radius: 5px;
}
</style>

<script>
// View toggle functions
function viewAsGrid() {
    document.getElementById('gridView').style.display = 'grid';
    document.getElementById('listView').style.display = 'none';
    document.getElementById('gridViewBtn').classList.add('active');
    document.getElementById('gridViewBtn').classList.remove('btn-outline-primary');
    document.getElementById('gridViewBtn').classList.add('btn-primary');
    document.getElementById('listViewBtn').classList.remove('btn-primary');
    document.getElementById('listViewBtn').classList.add('btn-outline-primary');
}

function viewAsList() {
    document.getElementById('gridView').style.display = 'none';
    document.getElementById('listView').style.display = 'block';
    document.getElementById('listViewBtn').classList.add('active');
    document.getElementById('listViewBtn').classList.remove('btn-outline-primary');
    document.getElementById('listViewBtn').classList.add('btn-primary');
    document.getElementById('gridViewBtn').classList.remove('btn-primary');
    document.getElementById('gridViewBtn').classList.add('btn-outline-primary');
}

// Search functionality
document.getElementById('unitSearch')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    
    // Grid view search
    document.querySelectorAll('.unit-card').forEach(card => {
        const unitNumber = card.getAttribute('data-unit-number')?.toLowerCase() || '';
        if (unitNumber.includes(searchTerm)) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
    
    // List view search
    document.querySelectorAll('#listView tbody tr').forEach(row => {
        const text = row.textContent.toLowerCase();
        if (text.includes(searchTerm)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

// Animate progress bar on load
setTimeout(() => {
    const progressBar = document.querySelector('.progress-bar');
    if (progressBar) {
        const width = progressBar.style.width;
        progressBar.style.width = '0%';
        setTimeout(() => {
            progressBar.style.transition = 'width 1s ease';
            progressBar.style.width = width;
        }, 100);
    }
}, 200);

// Card entrance animation
document.querySelectorAll('.unit-card').forEach((card, i) => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(20px)';
    setTimeout(() => {
        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
        card.style.opacity = '1';
        card.style.transform = 'translateY(0)';
    }, 100 + i * 50);
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});
</script>

<?php include("includes/footer.php"); ?>