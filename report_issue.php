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

// Get tenant and house
$tenant_query = mysqli_prepare($conn, "SELECT id, house_id FROM tenants WHERE user_id = ?");
mysqli_stmt_bind_param($tenant_query, "i", $user_id);
mysqli_stmt_execute($tenant_query);
$tenant_result = mysqli_stmt_get_result($tenant_query);
$tenant = mysqli_fetch_assoc($tenant_result);
$tenant_id = $tenant['id'] ?? 0;
$house_id = $tenant['house_id'] ?? 0;
mysqli_stmt_close($tenant_query);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $priority = $_POST['priority'];

    if (empty($title) || empty($description)) {
        $error = "Please fill all fields.";
    } elseif (!$tenant_id || !$house_id) {
        $error = "You must be assigned a house to report an issue.";
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO maintenance_requests (tenant_id, house_id, title, description, priority, status, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())
        ");
        mysqli_stmt_bind_param($stmt, "iisss", $tenant_id, $house_id, $title, $description, $priority);
        if (mysqli_stmt_execute($stmt)) {
            $message = "Issue reported successfully.";
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4">Report an Issue</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="post">
                    <div class="mb-3">
                        <label>Title</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="4" required></textarea>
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
                    <button type="submit" class="btn btn-primary">Submit Report</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include("includes/footer.php"); ?>