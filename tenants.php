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

// Handle delete tenant
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    // Check if tenant has payments or maintenance requests
    $check_payments = mysqli_query($conn, "SELECT id FROM payments WHERE tenant_id = $id LIMIT 1");
    $check_maintenance = mysqli_query($conn, "SELECT id FROM maintenance_requests WHERE tenant_id = $id LIMIT 1");
    
    if (mysqli_num_rows($check_payments) > 0 || mysqli_num_rows($check_maintenance) > 0) {
        $error = "Cannot delete tenant with existing payments or maintenance requests. Consider deactivating instead.";
    } else {
        $delete = mysqli_prepare($conn, "DELETE FROM tenants WHERE id = ?");
        mysqli_stmt_bind_param($delete, "i", $id);
        if (mysqli_stmt_execute($delete)) {
            $message = "Tenant deleted successfully.";
        } else {
            $error = "Error deleting tenant: " . mysqli_error($conn);
        }
        mysqli_stmt_close($delete);
    }
}

// Handle status update (activate/deactivate)
if (isset($_GET['toggle']) && isset($_GET['status'])) {
    $id = intval($_GET['toggle']);
    $new_status = $_GET['status'] == 'active' ? 'active' : 'inactive';
    
    $update = mysqli_prepare($conn, "UPDATE tenants SET status = ? WHERE id = ?");
    mysqli_stmt_bind_param($update, "si", $new_status, $id);
    if (mysqli_stmt_execute($update)) {
        $message = "Tenant status updated to " . $new_status . ".";
    } else {
        $error = "Error updating status: " . mysqli_error($conn);
    }
    mysqli_stmt_close($update);
}

// Fetch all tenants with related information
$query = "
    SELECT 
        t.*,
        u.username,
        u.email as user_email,
        u.phone as user_phone,
        h.name as house_name,
        h.house_number,
        h.rent_amount as house_rent,
        (SELECT COUNT(*) FROM payments p WHERE p.tenant_id = t.id) as payment_count,
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE tenant_id = t.id) as total_paid,
        (SELECT MAX(payment_date) FROM payments WHERE tenant_id = t.id) as last_payment
    FROM tenants t
    JOIN users u ON t.user_id = u.id
    LEFT JOIN houses h ON t.house_id = h.id
    ORDER BY 
        CASE WHEN t.house_id IS NULL THEN 0 ELSE 1 END,
        t.created_at DESC
";

$result = mysqli_query($conn, $query);

// Check if query failed
if (!$result) {
    $error = "Database error: " . mysqli_error($conn);
    $tenants = [];
} else {
    $tenants = mysqli_fetch_all($result, MYSQLI_ASSOC);
}

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_tenants,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_tenants,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_tenants,
        SUM(CASE WHEN house_id IS NULL THEN 1 ELSE 0 END) as unassigned_tenants
    FROM tenants
";
$stats_result = mysqli_query($conn, $stats_query);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : [
    'total_tenants' => 0,
    'active_tenants' => 0,
    'pending_tenants' => 0,
    'unassigned_tenants' => 0
];

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Manage Tenants</h2>
            <div>
                <a href="register.php?role=tenant" class="btn btn-primary me-2">
                    <i class="fas fa-user-plus"></i> Add New Tenant
                </a>
                <a href="assign_house.php" class="btn btn-success">
                    <i class="fas fa-home"></i> Assign House
                </a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5 class="card-title">Total Tenants</h5>
                        <h3><?= $stats['total_tenants'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5 class="card-title">Active</h5>
                        <h3><?= $stats['active_tenants'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h5 class="card-title">Pending</h5>
                        <h3><?= $stats['pending_tenants'] ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h5 class="card-title">Unassigned</h5>
                        <h3><?= $stats['unassigned_tenants'] ?></h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tenants Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Tenant Name</th>
                                <th>Contact</th>
                                <th>House</th>
                                <th>Rent</th>
                                <th>Payments</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($tenants)): ?>
                                <?php foreach ($tenants as $tenant): ?>
                                <tr class="<?= $tenant['house_id'] ? '' : 'table-warning' ?>">
                                    <td>#<?= $tenant['id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($tenant['name']) ?></strong>
                                        <br>
                                        <small class="text-muted">@<?= htmlspecialchars($tenant['username']) ?></small>
                                    </td>
                                    <td>
                                        <i class="fas fa-envelope"></i> <?= htmlspecialchars($tenant['user_email']) ?>
                                        <br>
                                        <i class="fas fa-phone"></i> <?= htmlspecialchars($tenant['user_phone'] ?: 'N/A') ?>
                                    </td>
                                    <td>
                                        <?php if ($tenant['house_id']): ?>
                                            <strong><?= htmlspecialchars($tenant['house_name']) ?></strong>
                                            <br>
                                            <small class="text-muted"><?= htmlspecialchars($tenant['house_number']) ?></small>
                                        <?php else: ?>
                                            <span class="badge bg-warning">Not Assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($tenant['house_rent'] > 0): ?>
                                            KES <?= number_format($tenant['house_rent'], 2) ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div>Paid: <strong>KES <?= number_format($tenant['total_paid'] ?? 0, 2) ?></strong></div>
                                        <small class="text-muted">
                                            <?= $tenant['payment_count'] ?? 0 ?> payments
                                        </small>
                                        <?php if ($tenant['last_payment']): ?>
                                            <br>
                                            <small>Last: <?= date('d M Y', strtotime($tenant['last_payment'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $status_colors = [
                                            'active' => 'success',
                                            'inactive' => 'secondary',
                                            'pending' => 'warning',
                                            'former' => 'danger'
                                        ];
                                        $color = $status_colors[$tenant['status']] ?? 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $color ?>">
                                            <?= ucfirst($tenant['status']) ?>
                                        </span>
                                        <?php if (!$tenant['house_id'] && $tenant['status'] == 'active'): ?>
                                            <br>
                                            <span class="badge bg-warning mt-1">Needs House</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="view_tenant.php?id=<?= $tenant['id'] ?>" 
                                               class="btn btn-sm btn-info" 
                                               title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            
                                            <?php if (!$tenant['house_id']): ?>
                                                <a href="assign_house.php?tenant_id=<?= $tenant['id'] ?>" 
                                                   class="btn btn-sm btn-success" 
                                                   title="Assign House">
                                                    <i class="fas fa-home"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <?php if ($tenant['status'] == 'active'): ?>
                                                <a href="?toggle=<?= $tenant['id'] ?>&status=inactive" 
                                                   class="btn btn-sm btn-warning" 
                                                   title="Deactivate"
                                                   onclick="return confirm('Deactivate this tenant?')">
                                                    <i class="fas fa-ban"></i>
                                                </a>
                                            <?php else: ?>
                                                <a href="?toggle=<?= $tenant['id'] ?>&status=active" 
                                                   class="btn btn-sm btn-success" 
                                                   title="Activate"
                                                   onclick="return confirm('Activate this tenant?')">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                            <?php endif; ?>
                                            
                                            <a href="?delete=<?= $tenant['id'] ?>" 
                                               class="btn btn-sm btn-danger" 
                                               title="Delete"
                                               onclick="return confirm('Are you sure you want to delete this tenant? This action cannot be undone.')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5">
                                        <i class="fas fa-users fa-4x text-muted mb-3"></i>
                                        <h5 class="text-muted">No Tenants Found</h5>
                                        <p class="text-muted">Click "Add New Tenant" to create your first tenant.</p>
                                        <a href="register.php?role=tenant" class="btn btn-primary">
                                            <i class="fas fa-user-plus"></i> Add New Tenant
                                        </a>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Additional styles */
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

.table-warning {
    background-color: #fff3cd !important;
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

<?php include("includes/footer.php"); ?>