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

// Handle add apartment - PREVENTS DUPLICATES
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_apartment'])) {
    $name = trim($_POST['name']);
    $address = trim($_POST['address']);
    $city = trim($_POST['city']);
    $total_units = intval($_POST['total_units']);
    $description = trim($_POST['description']);
    $amenities = trim($_POST['amenities']);
    $created_by = $agent_id;

    // Check for duplicates - same name AND address
    $check_query = "SELECT id FROM apartments WHERE name = '$name' AND address = '$address'";
    if ($user_role !== 'admin') {
        $check_query .= " AND created_by = $agent_id";
    }
    $check = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check) > 0) {
        $error = "An apartment with this name and address already exists!";
    } elseif (empty($name) || empty($address) || $total_units <= 0) {
        $error = "Please fill all required fields.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO apartments (name, address, city, total_units, description, amenities, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($stmt, "sssissi", $name, $address, $city, $total_units, $description, $amenities, $created_by);
        
        if (mysqli_stmt_execute($stmt)) {
            $message = "Apartment added successfully!";
            // Redirect to prevent form resubmission on refresh
            header("Location: apartments.php?success=1");
            exit();
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

// Handle delete apartment
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    
    // Check if apartment has units before deleting
    $check_units = mysqli_query($conn, "SELECT COUNT(*) as count FROM houses WHERE apartment_id = $delete_id");
    $units_count = mysqli_fetch_assoc($check_units)['count'];
    
    if ($units_count > 0) {
        $error = "Cannot delete apartment with $units_count units. Delete or reassign units first.";
    } else {
        $delete = mysqli_query($conn, "DELETE FROM apartments WHERE id = $delete_id");
        if ($delete) {
            $message = "Apartment deleted successfully!";
            header("Location: apartments.php?deleted=1");
            exit();
        } else {
            $error = "Error deleting apartment.";
        }
    }
}

// Get success message from redirect
if (isset($_GET['success'])) {
    $message = "Apartment added successfully!";
}
if (isset($_GET['deleted'])) {
    $message = "Apartment deleted successfully!";
}

// Fetch apartments for this agent (NO DUPLICATES - using DISTINCT)
if ($user_role === 'admin') {
    $apartments_query = mysqli_query($conn, "
        SELECT DISTINCT a.*, u.name as agent_name,
               (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id) as total_units_added,
               (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id AND is_occupied = 1) as occupied_units
        FROM apartments a
        LEFT JOIN users u ON a.created_by = u.id
        ORDER BY a.created_at DESC
    ");
} else {
    $apartments_query = mysqli_query($conn, "
        SELECT DISTINCT a.*, u.name as agent_name,
               (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id) as total_units_added,
               (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id AND is_occupied = 1) as occupied_units
        FROM apartments a
        LEFT JOIN users u ON a.created_by = u.id
        WHERE a.created_by = $agent_id
        ORDER BY a.created_at DESC
    ");
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="fas fa-building"></i> My Apartments</h2>
                <p class="text-muted">Manage your apartment complexes and their units</p>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addApartmentModal">
                <i class="fas fa-plus"></i> Add Apartment
            </button>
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

        <!-- Statistics Summary -->
        <div class="row g-4 mb-4">
            <?php
            $total_apartments = mysqli_num_rows($apartments_query);
            $total_units_all = 0;
            $total_occupied_all = 0;
            mysqli_data_seek($apartments_query, 0);
            while ($apt = mysqli_fetch_assoc($apartments_query)) {
                $total_units_all += $apt['total_units_added'];
                $total_occupied_all += $apt['occupied_units'];
            }
            mysqli_data_seek($apartments_query, 0);
            ?>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-primary">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $total_apartments ?></h3>
                        <p>Total Apartments</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-success">
                        <i class="fas fa-home"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $total_units_all ?></h3>
                        <p>Total Units</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-info">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $total_occupied_all ?></h3>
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
                        <h3><?= $total_units_all - $total_occupied_all ?></h3>
                        <p>Available Units</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Apartments Grid -->
        <div class="row" id="apartmentsGrid">
            <?php if ($total_apartments > 0): ?>
                <?php while ($apartment = mysqli_fetch_assoc($apartments_query)): ?>
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="apartment-card">
                            <div class="apartment-header">
                                <div>
                                    <h4><?= htmlspecialchars($apartment['name']) ?></h4>
                                    <span class="apartment-location">
                                        <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($apartment['city'] ?: 'Location not set') ?>
                                    </span>
                                </div>
                                <span class="apartment-stats-badge">
                                    <?= $apartment['total_units_added'] ?>/<?= $apartment['total_units'] ?> Units
                                </span>
                            </div>
                            <div class="apartment-body">
                                <p class="apartment-address">
                                    <i class="fas fa-address-card"></i> <?= htmlspecialchars($apartment['address']) ?>
                                </p>
                                
                                <!-- Progress Bar -->
                                <div class="progress-container mb-3">
                                    <div class="progress-label">
                                        <span>Units Added</span>
                                        <span><?= round(($apartment['total_units_added'] / max($apartment['total_units'], 1)) * 100) ?>%</span>
                                    </div>
                                    <div class="progress">
                                        <div class="progress-bar bg-info" style="width: <?= ($apartment['total_units_added'] / max($apartment['total_units'], 1)) * 100 ?>%"></div>
                                    </div>
                                </div>
                                
                                <div class="occupancy-stats">
                                    <div class="stat-item">
                                        <span class="stat-label">Total Units:</span>
                                        <span class="stat-value"><?= $apartment['total_units'] ?></span>
                                    </div>
                                    <div class="stat-item">
                                        <span class="stat-label">Added:</span>
                                        <span class="stat-value text-success"><?= $apartment['total_units_added'] ?></span>
                                    </div>
                                    <div class="stat-item">
                                        <span class="stat-label">Occupied:</span>
                                        <span class="stat-value text-info"><?= $apartment['occupied_units'] ?></span>
                                    </div>
                                    <div class="stat-item">
                                        <span class="stat-label">Available:</span>
                                        <span class="stat-value text-warning"><?= $apartment['total_units_added'] - $apartment['occupied_units'] ?></span>
                                    </div>
                                </div>
                                
                                <?php if ($apartment['description']): ?>
                                    <p class="apartment-description">
                                        <i class="fas fa-file-alt"></i> <?= htmlspecialchars(substr($apartment['description'], 0, 60)) ?>...
                                    </p>
                                <?php endif; ?>
                                
                                <?php if ($apartment['amenities']): ?>
                                    <div class="apartment-amenities">
                                        <i class="fas fa-gem"></i> <?= htmlspecialchars(substr($apartment['amenities'], 0, 40)) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="apartment-footer">
                                <a href="apartment_units.php?id=<?= $apartment['id'] ?>" class="btn btn-primary btn-sm">
                                    <i class="fas fa-eye"></i> View Units
                                </a>
                                <a href="add_units.php?apartment_id=<?= $apartment['id'] ?>" class="btn btn-success btn-sm">
                                    <i class="fas fa-plus"></i> Add Units
                                </a>
                                <button class="btn btn-danger btn-sm" onclick="deleteApartment(<?= $apartment['id'] ?>, '<?= htmlspecialchars($apartment['name']) ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="empty-state">
                        <i class="fas fa-building fa-4x text-muted mb-3"></i>
                        <h4>No Apartments Yet</h4>
                        <p class="text-muted">Click "Add Apartment" to create your first apartment complex.</p>
                        <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addApartmentModal">
                            <i class="fas fa-plus"></i> Add Your First Apartment
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Apartment Modal -->
<div class="modal fade" id="addApartmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" id="apartmentForm">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-building"></i> Add New Apartment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label>Apartment Name *</label>
                            <input type="text" name="name" class="form-control" required>
                            <small class="text-muted">e.g., "Sunset Towers", "Green Acres"</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label>Address *</label>
                            <input type="text" name="address" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>City</label>
                            <input type="text" name="city" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Total Units *</label>
                            <input type="number" name="total_units" class="form-control" min="1" max="500" required>
                            <small class="text-muted">Maximum 500 units per apartment</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Amenities</label>
                            <input type="text" name="amenities" class="form-control" placeholder="e.g., Pool, Gym, Parking, Security">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3" placeholder="Describe the apartment complex..."></textarea>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> After creating the apartment, you'll be able to add individual units.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_apartment" class="btn btn-primary">Create Apartment</button>
                </div>
            </form>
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

/* Page Headings */
.content h2 {
    color: #f5d98b;
    font-weight: 700;
    margin-bottom: 5px;
}

.content h2 i {
    color: #c9a84c;
    margin-right: 10px;
}

.text-muted {
    color: rgba(255,255,255,0.6) !important;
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
    transition: transform 0.3s, box-shadow 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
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
.stat-icon.bg-info { background: linear-gradient(135deg, #17a2b8, #4cc9f0); }
.stat-icon.bg-warning { background: linear-gradient(135deg, #ffc107, #fd7e14); }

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

/* Apartment Card */
.apartment-card {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(14px);
    border-radius: 20px;
    overflow: hidden;
    transition: all 0.3s ease;
    border: 1px solid rgba(212,175,55,0.2);
    box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    height: 100%;
    display: flex;
    flex-direction: column;
}

.apartment-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 20px 40px rgba(0,0,0,0.25);
    border-color: rgba(212,175,55,0.4);
}

.apartment-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    padding: 18px 20px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 1px solid rgba(212,175,55,0.3);
}

.apartment-header h4 {
    margin: 0;
    font-size: 1.2rem;
    font-weight: 700;
    color: #f5d98b;
}

.apartment-location {
    font-size: 0.7rem;
    color: rgba(245,217,139,0.7);
    display: block;
    margin-top: 5px;
}

.apartment-location i {
    margin-right: 3px;
}

.apartment-stats-badge {
    background: rgba(201,168,76,0.2);
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
    color: #f5d98b;
    white-space: nowrap;
}

.apartment-body {
    padding: 18px;
    flex: 1;
}

.apartment-address {
    font-size: 0.85rem;
    color: #555;
    margin-bottom: 12px;
}

.apartment-address i {
    color: #c9a84c;
    width: 18px;
}

.progress-container {
    margin-bottom: 15px;
}

.progress-label {
    display: flex;
    justify-content: space-between;
    font-size: 0.7rem;
    color: #666;
    margin-bottom: 5px;
}

.progress {
    height: 6px;
    border-radius: 10px;
    background: rgba(0,0,0,0.1);
}

.progress-bar {
    border-radius: 10px;
    transition: width 1s ease;
}

.occupancy-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 12px;
}

.stat-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 6px 10px;
    background: rgba(0,0,0,0.03);
    border-radius: 8px;
    font-size: 0.8rem;
}

.stat-label {
    color: #666;
}

.stat-value {
    font-weight: 600;
    color: #333;
}

.stat-value.text-success { color: #28a745; }
.stat-value.text-info { color: #17a2b8; }
.stat-value.text-warning { color: #ffc107; }

.apartment-description {
    font-size: 0.75rem;
    color: #777;
    margin-bottom: 8px;
    line-height: 1.4;
}

.apartment-description i {
    color: #c9a84c;
    margin-right: 5px;
}

.apartment-amenities {
    font-size: 0.7rem;
    color: #c9a84c;
    background: rgba(201,168,76,0.1);
    padding: 5px 10px;
    border-radius: 15px;
    display: inline-block;
}

.apartment-footer {
    padding: 15px 18px;
    border-top: 1px solid rgba(212,175,55,0.15);
    display: flex;
    gap: 10px;
    background: rgba(248,249,250,0.5);
}

.apartment-footer .btn {
    flex: 1;
    font-size: 0.75rem;
    padding: 6px 0;
}

/* Modal Styles */
.modal-content {
    background: rgba(255,255,255,0.98);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.3);
    border-radius: 20px;
}

.modal-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    border-bottom: 1px solid rgba(212,175,55,0.3);
    border-radius: 20px 20px 0 0;
}

.modal-header h5 {
    color: #f5d98b;
}

.modal-header .btn-close {
    filter: invert(1);
}

.modal-body label {
    color: #333;
    font-weight: 500;
    margin-bottom: 5px;
}

.modal-body .form-control {
    background: rgba(255,255,255,0.95);
    border: 1px solid rgba(212,175,55,0.3);
    border-radius: 10px;
}

.modal-body .form-control:focus {
    border-color: #c9a84c;
    box-shadow: 0 0 0 3px rgba(201,168,76,0.2);
}

.modal-footer {
    border-top: 1px solid rgba(212,175,55,0.15);
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: rgba(255,255,255,0.93);
    backdrop-filter: blur(14px);
    border-radius: 20px;
    border: 1px solid rgba(212,175,55,0.2);
}

.empty-state i {
    color: #c9a84c;
    opacity: 0.5;
}

.empty-state h4 {
    color: #f5d98b;
    margin-bottom: 10px;
}

/* Buttons */
.btn-primary {
    background: linear-gradient(135deg, #1a1625, #2d2445);
    border: 1px solid rgba(201,168,76,0.45);
    color: #f5d98b;
    transition: all 0.3s;
}

.btn-primary:hover {
    background: linear-gradient(135deg, #c9a84c, #a8752a);
    color: #1a1625;
    transform: translateY(-2px);
}

.btn-success {
    background: linear-gradient(135deg, #28a745, #20c997);
    border: none;
}

.btn-success:hover {
    transform: translateY(-2px);
}

.btn-danger {
    background: linear-gradient(135deg, #dc3545, #c82333);
    border: none;
}

.btn-danger:hover {
    transform: translateY(-2px);
}

/* Alert Styles */
.alert {
    border-radius: 12px;
    backdrop-filter: blur(14px);
}

.alert-success {
    background: rgba(40,167,69,0.2);
    border: 1px solid rgba(40,167,69,0.4);
    color: #28a745;
}

.alert-danger {
    background: rgba(220,53,69,0.2);
    border: 1px solid rgba(220,53,69,0.4);
    color: #dc3545;
}

/* Animations */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.apartment-card {
    animation: fadeInUp 0.5s ease forwards;
}

/* Responsive */
@media (max-width: 768px) {
    .apartment-header {
        flex-direction: column;
        gap: 10px;
    }
    
    .apartment-stats-badge {
        align-self: flex-start;
    }
    
    .occupancy-stats {
        grid-template-columns: 1fr;
    }
    
    .apartment-footer {
        flex-wrap: wrap;
    }
    
    .apartment-footer .btn {
        min-width: calc(50% - 5px);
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

::-webkit-scrollbar-thumb:hover {
    background: rgba(201,168,76,0.8);
}
</style>

<script>
// Delete apartment with confirmation
function deleteApartment(id, name) {
    if (confirm(`Are you sure you want to delete "${name}"?\n\nThis will also delete all units in this apartment.\nThis action cannot be undone!`)) {
        window.location.href = `apartments.php?delete=${id}`;
    }
}

// Animate progress bars on load
setTimeout(() => {
    document.querySelectorAll('.progress-bar').forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.transition = 'width 1s ease';
            bar.style.width = width;
        }, 100);
    });
}, 200);

// Card entrance animation
document.querySelectorAll('.apartment-card').forEach((card, i) => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(30px)';
    setTimeout(() => {
        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
        card.style.opacity = '1';
        card.style.transform = 'translateY(0)';
    }, 100 + i * 100);
});

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});

// Prevent duplicate form submission
let formSubmitted = false;
document.getElementById('apartmentForm')?.addEventListener('submit', function(e) {
    if (formSubmitted) {
        e.preventDefault();
        return false;
    }
    formSubmitted = true;
    const btn = this.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating...';
});
</script>

<?php include("includes/footer.php"); ?>