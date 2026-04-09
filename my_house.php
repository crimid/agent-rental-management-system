<?php
session_start();
require_once "config/db.php";

// Check tenant authentication
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'tenant') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$message = '';
$error = '';

// Fetch tenant and house info
$query = mysqli_prepare($conn, "
    SELECT t.*, h.name AS house_name, h.house_number, h.address, h.city, h.bedrooms, h.bathrooms,
           h.rent_amount, h.security_deposit, h.description, h.amenities, h.status AS house_status,
           h.created_by AS agent_id, u.name AS agent_name
    FROM tenants t
    LEFT JOIN houses h ON t.house_id = h.id
    LEFT JOIN users u ON h.created_by = u.id
    WHERE t.user_id = ?
");
mysqli_stmt_bind_param($query, "i", $user_id);
mysqli_stmt_execute($query);
$result = mysqli_stmt_get_result($query);
$tenant = mysqli_fetch_assoc($result);
mysqli_stmt_close($query);

// If tenant has no house_id, set defaults
if (!$tenant || !$tenant['house_id']) {
    $tenant = [
        'house_id' => null,
        'house_name' => 'Not Assigned',
        'house_address' => '',
        'house_rent' => 0,
        'agent_id' => null,
        'agent_name' => null
    ];
}

// Fetch ALL available houses (from ALL agents - no filtering)
$available_houses = mysqli_query($conn, "
    SELECT h.*, u.name AS agent_name, u.email AS agent_email, u.phone AS agent_phone
    FROM houses h
    LEFT JOIN users u ON h.created_by = u.id
    WHERE h.status = 'available'
    ORDER BY h.rent_amount ASC
");

// Count available houses
$available_count = mysqli_num_rows($available_houses);

// Fetch all agents (for direct contact)
$agents = mysqli_query($conn, "
    SELECT id, name, email, phone
    FROM users
    WHERE role = 'agent' OR role = 'admin'
    ORDER BY name ASC
");

// Handle request assignment (if tenant clicks "Request")
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['request_house'])) {
    $house_id = intval($_POST['house_id']);
    $agent_id = intval($_POST['agent_id']);
    $message_text = trim($_POST['message']);

    if (empty($message_text)) {
        $message_text = "I am interested in renting this house. Please assign me.";
    }

    // Send message to agent
    $subject = "House Assignment Request";
    $stmt = mysqli_prepare($conn, "
        INSERT INTO messages (sender_id, receiver_id, subject, message, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");
    mysqli_stmt_bind_param($stmt, "iiss", $user_id, $agent_id, $subject, $message_text);
    if (mysqli_stmt_execute($stmt)) {
        $message = "Your request has been sent to the agent. They will contact you soon.";
    } else {
        $error = "Failed to send request. Please try again.";
    }
    mysqli_stmt_close($stmt);
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <h2 class="mb-4"><i class="fas fa-home"></i> My House</h2>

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

        <?php if ($tenant['house_id']): ?>
            <!-- Show assigned house details -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-building"></i> Your Assigned House: <?= htmlspecialchars($tenant['house_name']) ?></h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong><i class="fas fa-map-marker-alt"></i> Address:</strong> <?= htmlspecialchars($tenant['address']) ?>, <?= htmlspecialchars($tenant['city']) ?></p>
                            <p><strong><i class="fas fa-bed"></i> Bedrooms:</strong> <?= $tenant['bedrooms'] ?></p>
                            <p><strong><i class="fas fa-bath"></i> Bathrooms:</strong> <?= $tenant['bathrooms'] ?></p>
                            <p><strong><i class="fas fa-money-bill-wave"></i> Rent:</strong> KES <?= number_format($tenant['rent_amount'], 2) ?></p>
                            <p><strong><i class="fas fa-shield-alt"></i> Security Deposit:</strong> KES <?= number_format($tenant['security_deposit'] ?? 0, 2) ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong><i class="fas fa-calendar-alt"></i> Lease Start:</strong> <?= $tenant['lease_start_date'] ? date('d M Y', strtotime($tenant['lease_start_date'])) : 'N/A' ?></p>
                            <p><strong><i class="fas fa-calendar-check"></i> Lease End:</strong> <?= $tenant['lease_end_date'] ? date('d M Y', strtotime($tenant['lease_end_date'])) : 'N/A' ?></p>
                            <p><strong><i class="fas fa-calendar-day"></i> Payment Due Day:</strong> <?= $tenant['payment_due_day'] ?>th of each month</p>
                            <p><strong><i class="fas fa-info-circle"></i> House Status:</strong> <?= ucfirst($tenant['house_status'] ?? 'Unknown') ?></p>
                            <p><strong><i class="fas fa-user-tie"></i> Your Agent:</strong> <?= htmlspecialchars($tenant['agent_name'] ?? 'Not assigned') ?></p>
                        </div>
                    </div>
                    <hr>
                    <h6><i class="fas fa-file-alt"></i> Description</h6>
                    <p><?= nl2br(htmlspecialchars($tenant['description'] ?? 'No description')) ?></p>
                    <h6><i class="fas fa-gem"></i> Amenities</h6>
                    <p><?= nl2br(htmlspecialchars($tenant['amenities'] ?? 'None')) ?></p>
                </div>
            </div>
        <?php else: ?>
            <!-- No house assigned: show available houses -->
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> You have not been assigned a house yet. Browse available houses below and request assignment.
            </div>

            <!-- Available Houses Section -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5><i class="fas fa-list"></i> Available Houses (<?= $available_count ?> available)</h5>
                    <small>Showing all houses from all agents</small>
                </div>
                <div class="card-body">
                    <?php if ($available_count > 0): ?>
                        <div class="row">
                            <?php while ($house = mysqli_fetch_assoc($available_houses)): ?>
                                <div class="col-md-6 mb-3">
                                    <div class="card h-100 house-card">
                                        <div class="card-body">
                                            <h5 class="card-title"><?= htmlspecialchars($house['name']) ?></h5>
                                            <p class="card-text">
                                                <strong><i class="fas fa-map-marker-alt"></i> Location:</strong> <?= htmlspecialchars($house['address']) ?>, <?= htmlspecialchars($house['city']) ?><br>
                                                <strong><i class="fas fa-bed"></i> Bedrooms:</strong> <?= $house['bedrooms'] ?><br>
                                                <strong><i class="fas fa-bath"></i> Bathrooms:</strong> <?= $house['bathrooms'] ?><br>
                                                <strong><i class="fas fa-money-bill-wave"></i> Rent:</strong> KES <?= number_format($house['rent_amount'], 2) ?><br>
                                                <strong><i class="fas fa-user-tie"></i> Agent:</strong> <?= htmlspecialchars($house['agent_name'] ?: 'Not assigned') ?>
                                            </p>
                                            <button class="btn btn-primary btn-sm request-btn" data-bs-toggle="modal" data-bs-target="#requestModal"
                                                data-house-id="<?= $house['id'] ?>"
                                                data-house-name="<?= htmlspecialchars($house['name']) ?>"
                                                data-agent-id="<?= $house['created_by'] ?>"
                                                data-agent-name="<?= htmlspecialchars($house['agent_name']) ?>">
                                                <i class="fas fa-hand-point-right"></i> Request Assignment
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-home fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No houses available at the moment. Please check back later.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Agents List for Direct Contact -->
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-user-tie"></i> Contact an Agent Directly</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Agent Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($agent = mysqli_fetch_assoc($agents)): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($agent['name']) ?></td>
                                        <td><?= htmlspecialchars($agent['email']) ?></td>
                                        <td><?= htmlspecialchars($agent['phone'] ?: 'N/A') ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-outline-primary" onclick="location.href='messages.php?agent=<?= $agent['id'] ?>'">
                                                <i class="fas fa-envelope"></i> Message
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Request Modal -->
<div class="modal fade" id="requestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-home"></i> Request House Assignment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="house_id" id="modalHouseId">
                    <input type="hidden" name="agent_id" id="modalAgentId">
                    <div class="mb-3">
                        <label>You are requesting:</label>
                        <p class="fw-bold text-primary" id="modalHouseName"></p>
                    </div>
                    <div class="mb-3">
                        <label>Agent:</label>
                        <p class="fw-bold" id="modalAgentName"></p>
                    </div>
                    <div class="mb-3">
                        <label>Additional Message (optional):</label>
                        <textarea name="message" class="form-control" rows="3" 
                                  placeholder="I would like to be assigned to this house. Please let me know the next steps."></textarea>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> The agent will receive your request and contact you shortly.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="request_house" class="btn btn-primary">Send Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
/* Additional styles for house cards */
.house-card {
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    cursor: pointer;
}

.house-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(0,0,0,0.2) !important;
}

.request-btn {
    transition: all 0.3s ease;
}

.request-btn:hover {
    transform: translateX(5px);
}

/* Agent table hover effect */
.table tbody tr:hover {
    background: rgba(201,168,76,0.1) !important;
    cursor: pointer;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .house-card .card-title {
        font-size: 1.1rem;
    }
    
    .house-card .card-text {
        font-size: 0.85rem;
    }
}
</style>

<script>
/* ── My House JS ── */

// Pass data into request modal
const requestModal = document.getElementById('requestModal');
if (requestModal) {
    requestModal.addEventListener('show.bs.modal', function(event) {
        const btn = event.relatedTarget;
        document.getElementById('modalHouseId').value = btn.getAttribute('data-house-id');
        document.getElementById('modalHouseName').innerText = btn.getAttribute('data-house-name');
        document.getElementById('modalAgentId').value = btn.getAttribute('data-agent-id');
        document.getElementById('modalAgentName').innerText = btn.getAttribute('data-agent-name');
    });
}

// Card entrance stagger animation
document.querySelectorAll('.card').forEach((c, i) => {
    c.style.opacity = '0';
    c.style.transform = 'translateY(24px)';
    setTimeout(() => {
        c.style.transition = 'opacity 0.5s, transform 0.5s';
        c.style.opacity = '1';
        c.style.transform = 'translateY(0)';
    }, 100 + i * 120);
});

// Textarea auto-resize in modal
const ta = document.querySelector('#requestModal textarea');
if (ta) {
    ta.style.minHeight = '80px';
    ta.style.resize = 'none';
    ta.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = this.scrollHeight + 'px';
    });
}

// Submit loading state for forms
document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', function() {
        const btn = this.querySelector('button[type="submit"]:not([data-bs-dismiss])');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Sending...';
        }
    });
});

// Auto-dismiss alerts after 5 seconds
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});

// Click on table row to go to message agent
document.querySelectorAll('.table tbody tr').forEach(row => {
    row.addEventListener('click', function() {
        const msgBtn = this.querySelector('.btn-outline-primary');
        if (msgBtn) {
            msgBtn.click();
        }
    });
});
</script>

<?php include("includes/footer.php"); ?>