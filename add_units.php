<?php
session_start();
require_once "config/db.php";

// Only agents/admins can access
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$agent_id = $_SESSION['user']['id'];
$apartment_id = intval($_GET['apartment_id'] ?? 0);
$message = '';
$error = '';

// If no apartment_id is provided, show list of apartments
if ($apartment_id == 0) {
    $apartments_list = mysqli_query($conn, "
        SELECT a.*, 
               (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id) as existing_units
        FROM apartments a
        WHERE a.created_by = $agent_id
        ORDER BY a.name ASC
    ");
    
    include("includes/header.php");
    include("includes/sidebar.php");
    ?>
    <div class="content">
        <div class="container-fluid">
            <h2 class="mb-4"><i class="fas fa-plus-circle"></i> Add Units to Apartment</h2>
            <div class="alert alert-info">Please select an apartment to add units.</div>
            <div class="row">
                <?php if (mysqli_num_rows($apartments_list) > 0): ?>
                    <?php while ($apt = mysqli_fetch_assoc($apartments_list)): 
                        $remaining = $apt['total_units'] - $apt['existing_units'];
                    ?>
                        <div class="col-md-4 mb-4">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h5><?= htmlspecialchars($apt['name']) ?></h5>
                                    <p><?= htmlspecialchars($apt['address']) ?></p>
                                    <p>Units: <?= $apt['existing_units'] ?> / <?= $apt['total_units'] ?></p>
                                    <div class="progress mb-2">
                                        <?php $percent = ($apt['existing_units'] / max($apt['total_units'], 1)) * 100; ?>
                                        <div class="progress-bar bg-success" style="width: <?= $percent ?>%"></div>
                                    </div>
                                    <?php if ($remaining > 0): ?>
                                        <a href="add_units.php?apartment_id=<?= $apt['id'] ?>" class="btn btn-primary">Add Units</a>
                                    <?php else: ?>
                                        <button class="btn btn-secondary" disabled>Full</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="alert alert-warning">No apartments found. <a href="apartments.php">Create an apartment first</a></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    include("includes/footer.php");
    exit();
}

// Get apartment details
$apartment = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT a.*, 
           (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id) as existing_units
    FROM apartments a 
    WHERE a.id = $apartment_id AND a.created_by = $agent_id
"));

if (!$apartment) {
    header("Location: apartments.php");
    exit();
}

$remaining_units = $apartment['total_units'] - $apartment['existing_units'];

// Handle add units
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_units'])) {
    $unit_numbers = $_POST['unit_numbers'];
    $floor_numbers = $_POST['floor_numbers'];
    $rent_amounts = $_POST['rent_amounts'];
    $bedrooms = $_POST['bedrooms'];
    $bathrooms = $_POST['bathrooms'];
    
    $success_count = 0;
    
    for ($i = 0; $i < count($unit_numbers); $i++) {
        $unit = trim($unit_numbers[$i]);
        $floor = intval($floor_numbers[$i] ?? 0);
        $rent = floatval($rent_amounts[$i] ?? 0);
        $bed = intval($bedrooms[$i] ?? 1);
        $bath = floatval($bathrooms[$i] ?? 1);
        
        if (empty($unit)) continue;
        if ($rent <= 0) continue;
        
        // Check if unit already exists
        $check = mysqli_query($conn, "SELECT id FROM houses WHERE apartment_id = $apartment_id AND unit_number = '$unit'");
        if (mysqli_num_rows($check) > 0) {
            $error .= "Unit $unit already exists.<br>";
            continue;
        }
        
        // Prepare insert - using the exact column names from your database
        $house_name = "Unit " . $unit;
        $address = mysqli_real_escape_string($conn, $apartment['address']);
        $city = mysqli_real_escape_string($conn, $apartment['city']);
        
        // Get current timestamp
        $now = date('Y-m-d H:i:s');
        
        $insert_sql = "INSERT INTO houses (apartment_id, name, unit_number, floor_number, bedrooms, bathrooms, 
                        rent_amount, address, city, status, created_by, created_at, is_occupied) 
                        VALUES (
                            $apartment_id, 
                            '$house_name', 
                            '$unit', 
                            $floor, 
                            $bed, 
                            $bath, 
                            $rent, 
                            '$address', 
                            '$city', 
                            'available', 
                            $agent_id, 
                            '$now', 
                            0
                        )";
        
        if (mysqli_query($conn, $insert_sql)) {
            $success_count++;
        } else {
            $error .= "Error adding unit $unit: " . mysqli_error($conn) . "<br>";
        }
    }
    
    if ($success_count > 0) {
        $message = "$success_count unit(s) added successfully!";
        // Refresh apartment data
        $refresh = mysqli_query($conn, "SELECT a.*, (SELECT COUNT(*) FROM houses WHERE apartment_id = a.id) as existing_units FROM apartments a WHERE a.id = $apartment_id");
        $apartment = mysqli_fetch_assoc($refresh);
        $remaining_units = $apartment['total_units'] - $apartment['existing_units'];
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4"><i class="fas fa-plus-circle"></i> Add Units to <?= htmlspecialchars($apartment['name']) ?></h2>
        <p class="text-muted"><?= htmlspecialchars($apartment['address']) ?>, <?= htmlspecialchars($apartment['city'] ?: 'Location not set') ?></p>

        <!-- Progress Summary -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h5>Total Capacity</h5>
                        <h3><?= $apartment['total_units'] ?> units</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h5>Units Added</h5>
                        <h3><?= $apartment['existing_units'] ?> units</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h5>Remaining</h5>
                        <h3><?= $remaining_units ?> units</h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="progress" style="height: 25px;">
                    <?php $percent = ($apartment['existing_units'] / max($apartment['total_units'], 1)) * 100; ?>
                    <div class="progress-bar bg-success" style="width: <?= $percent ?>%">
                        <?= round($percent) ?>% Complete
                    </div>
                </div>
            </div>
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

        <?php if ($remaining_units > 0): ?>
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-layer-group"></i> Add New Units</h5>
                </div>
                <div class="card-body">
                    <form method="post" id="unitsForm">
                        <div class="table-responsive">
                            <table class="table table-bordered" id="unitsTable">
                                <thead>
                                    <tr>
                                        <th>Unit #</th>
                                        <th>Floor</th>
                                        <th>Bedrooms</th>
                                        <th>Bathrooms</th>
                                        <th>Rent (KES)</th>
                                        <th style="width: 80px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr id="row1">
                                        <td><input type="text" name="unit_numbers[]" class="form-control" placeholder="e.g., 101" required></td>
                                        <td><input type="number" name="floor_numbers[]" class="form-control" placeholder="Floor" value="1"></td>
                                        <td><input type="number" name="bedrooms[]" class="form-control" value="1" min="0"></td>
                                        <td><input type="number" name="bathrooms[]" class="form-control" value="1" min="0" step="0.5"></td>
                                        <td><input type="number" name="rent_amounts[]" class="form-control rent-input" required min="0" step="100"></td>
                                        <td><button type="button" class="btn btn-danger btn-sm remove-row"><i class="fas fa-trash"></i></button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="mt-3">
                            <button type="button" class="btn btn-secondary" id="addRowBtn">
                                <i class="fas fa-plus"></i> Add Another Unit
                            </button>
                            <button type="button" class="btn btn-info" id="bulkAddBtn">
                                <i class="fas fa-layer-group"></i> Bulk Add (Range)
                            </button>
                            <button type="button" class="btn btn-warning" id="applyAllRentBtn">
                                <i class="fas fa-money-bill"></i> Apply Same Rent
                            </button>
                        </div>

                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle"></i> 
                            After adding units, they will appear in Apartment Units, Houses page, and be available for tenant assignment.
                        </div>

                        <div class="mt-4">
                            <button type="submit" name="add_units" class="btn btn-primary btn-lg">
                                <i class="fas fa-save"></i> Save All Units
                            </button>
                            <a href="apartment_units.php?id=<?= $apartment_id ?>" class="btn btn-secondary btn-lg">
                                <i class="fas fa-eye"></i> View Units
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-success text-center">
                <i class="fas fa-check-circle fa-3x mb-3"></i>
                <h4>All Units Added!</h4>
                <p>You have successfully added all <?= $apartment['total_units'] ?> units.</p>
                <a href="apartment_units.php?id=<?= $apartment_id ?>" class="btn btn-primary">View All Units</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
body {
    background: #0f0c1a;
    background-image: linear-gradient(rgba(15,12,26,0.70), rgba(15,12,26,0.70)),
        url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
    background-size: cover;
    background-position: center;
    background-attachment: fixed;
    min-height: 100vh;
}

.card {
    background: rgba(255,255,255,0.95);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.2);
    border-radius: 16px;
}

.card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    border-bottom: 1px solid rgba(212,175,55,0.3);
    border-radius: 16px 16px 0 0;
}

.card-header h5 {
    color: #f5d98b;
    margin: 0;
}

.btn-primary {
    background: linear-gradient(135deg, #1a1625, #2d2445);
    border: 1px solid rgba(201,168,76,0.45);
    color: #f5d98b;
}

.btn-primary:hover {
    background: linear-gradient(135deg, #c9a84c, #a8752a);
    color: #1a1625;
}

.btn-save {
    background: linear-gradient(135deg, #28a745, #20c997);
    color: white;
}

.table thead th {
    background: rgba(26,22,37,0.05);
    color: #333;
}
</style>

<script>
// Add row
document.getElementById('addRowBtn').addEventListener('click', function() {
    const tbody = document.querySelector('#unitsTable tbody');
    const newRow = tbody.insertRow();
    newRow.innerHTML = `
        <td><input type="text" name="unit_numbers[]" class="form-control" placeholder="e.g., 101" required></td>
        <td><input type="number" name="floor_numbers[]" class="form-control" placeholder="Floor" value="1"></td>
        <td><input type="number" name="bedrooms[]" class="form-control" value="1" min="0"></td>
        <td><input type="number" name="bathrooms[]" class="form-control" value="1" min="0" step="0.5"></td>
        <td><input type="number" name="rent_amounts[]" class="form-control rent-input" required min="0" step="100"></td>
        <td><button type="button" class="btn btn-danger btn-sm remove-row"><i class="fas fa-trash"></i></button></td>
    `;
    attachRemoveEvents();
});

// Remove row
function attachRemoveEvents() {
    document.querySelectorAll('.remove-row').forEach(btn => {
        btn.onclick = function() {
            if (document.querySelectorAll('#unitsTable tbody tr').length > 1) {
                this.closest('tr').remove();
            } else {
                alert('Keep at least one row');
            }
        };
    });
}

// Bulk add
document.getElementById('bulkAddBtn').addEventListener('click', function() {
    const start = prompt('Starting unit number:', '101');
    const end = prompt('Ending unit number:', '110');
    const rent = prompt('Default rent (KES):', '25000');
    
    if (start && end && rent) {
        const tbody = document.querySelector('#unitsTable tbody');
        tbody.innerHTML = '';
        for (let i = parseInt(start); i <= parseInt(end); i++) {
            const row = tbody.insertRow();
            row.innerHTML = `
                <td><input type="text" name="unit_numbers[]" class="form-control" value="${i}" required></td>
                <td><input type="number" name="floor_numbers[]" class="form-control" value="${Math.floor(i/10)}"></td>
                <td><input type="number" name="bedrooms[]" class="form-control" value="1" min="0"></td>
                <td><input type="number" name="bathrooms[]" class="form-control" value="1" min="0" step="0.5"></td>
                <td><input type="number" name="rent_amounts[]" class="form-control rent-input" value="${rent}" required min="0" step="100"></td>
                <td><button type="button" class="btn btn-danger btn-sm remove-row"><i class="fas fa-trash"></i></button></td>
            `;
        }
        attachRemoveEvents();
        alert(`${parseInt(end)-parseInt(start)+1} units added. Click Save to confirm.`);
    }
});

// Apply same rent to all
document.getElementById('applyAllRentBtn').addEventListener('click', function() {
    const rent = prompt('Enter rent amount to apply to all units (KES):', '25000');
    if (rent && !isNaN(parseFloat(rent)) && parseFloat(rent) > 0) {
        document.querySelectorAll('.rent-input').forEach(input => {
            input.value = rent;
        });
        alert('Rent amount applied to all units!');
    }
});

attachRemoveEvents();
</script>

<?php include("includes/footer.php"); ?>