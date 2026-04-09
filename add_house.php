<?php
session_start();
require_once "config/db.php";

// Only agents/admins can access
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$agent_id = $_SESSION['user']['id'];
$message = '';
$error = '';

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
    $status = 'available';
    $created_by = $agent_id; // Automatically assign to the logged-in agent

    if (empty($name) || empty($address) || $rent_amount <= 0) {
        $error = "Please fill all required fields.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO houses (name, house_number, address, city, bedrooms, bathrooms, rent_amount, 
                               security_deposit, description, amenities, status, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        mysqli_stmt_bind_param($stmt, "ssssiiddsssi", 
            $name, $house_number, $address, $city, $bedrooms, $bathrooms, 
            $rent_amount, $security_deposit, $description, $amenities, $status, $created_by
        );
        
        if (mysqli_stmt_execute($stmt)) {
            $message = "House added successfully!";
            echo '<script>setTimeout(function(){ window.location.href = "houses.php"; }, 1500);</script>';
        } else {
            $error = "Error adding house: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4">Add New House</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>House Name *</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>House Number</label>
                            <input type="text" name="house_number" class="form-control">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Address *</label>
                        <input type="text" name="address" class="form-control" required>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>City</label>
                            <input type="text" name="city" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Bedrooms</label>
                            <input type="number" name="bedrooms" class="form-control" value="1" min="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Bathrooms</label>
                            <input type="number" name="bathrooms" class="form-control" value="1" min="0" step="0.5">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Rent Amount (KES) *</label>
                            <input type="number" name="rent_amount" class="form-control" required min="0" step="100">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Security Deposit (KES)</label>
                            <input type="number" name="security_deposit" class="form-control" value="0" min="0" step="100">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="mb-3">
                        <label>Amenities</label>
                        <input type="text" name="amenities" class="form-control" placeholder="WiFi, Parking, Security, Pool">
                    </div>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> This house will be automatically assigned to you as the managing agent.
                    </div>

                    <button type="submit" class="btn btn-primary">Add House</button>
                    <a href="houses.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include("includes/footer.php"); ?>