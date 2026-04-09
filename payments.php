<?php
session_start();
require_once "config/db.php";

// Check authentication
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_role = $_SESSION['user']['role'];
$user_id = $_SESSION['user']['id'];
$message = '';
$error = '';

// Get tenant ID if user is tenant
$tenant_id = null;
if ($user_role === 'tenant') {
    $tenant_query = mysqli_query($conn, "SELECT id FROM tenants WHERE user_id = $user_id");
    $tenant_row = mysqli_fetch_assoc($tenant_query);
    $tenant_id = $tenant_row['id'] ?? null;
}

// Handle add payment (Agent only)
if ($user_role !== 'tenant' && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_payment'])) {
    $tenant_id_pay = intval($_POST['tenant_id']);
    $amount = floatval($_POST['amount']);
    $payment_date = $_POST['payment_date'];
    $payment_method = $_POST['payment_method'];
    $transaction_id = trim($_POST['transaction_id']);
    $notes = trim($_POST['notes']);
    $received_by = $_SESSION['user']['id'];

    // Get house_id from tenant
    $house_query = mysqli_query($conn, "SELECT house_id FROM tenants WHERE id = $tenant_id_pay");
    $house_row = mysqli_fetch_assoc($house_query);
    $house_id = $house_row['house_id'] ?? null;

    if (!$house_id) {
        $error = "Tenant has no assigned house.";
    } else {
        // Generate receipt number
        $receipt_number = 'RCPT-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
        
        $insert = mysqli_prepare($conn, "
            INSERT INTO payments (tenant_id, house_id, amount, payment_date, payment_method, 
                                 transaction_id, receipt_number, notes, received_by, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed', NOW())
        ");
        mysqli_stmt_bind_param($insert, "iidsssssi", $tenant_id_pay, $house_id, $amount, $payment_date, 
                              $payment_method, $transaction_id, $receipt_number, $notes, $received_by);
        
        if (mysqli_stmt_execute($insert)) {
            $message = "Payment recorded successfully. Receipt #: $receipt_number";
        } else {
            $error = "Error: " . mysqli_error($conn);
        }
        mysqli_stmt_close($insert);
    }
}

// Fetch payments based on role
if ($user_role === 'tenant') {
    // Tenant sees only their own payments
    $payments_query = mysqli_query($conn, "
        SELECT p.*, h.name as house_name, h.house_number
        FROM payments p
        LEFT JOIN houses h ON p.house_id = h.id
        WHERE p.tenant_id = $tenant_id
        ORDER BY p.payment_date DESC
    ");
} else {
    // Agent sees all payments
    $payments_query = mysqli_query($conn, "
        SELECT p.*, t.name as tenant_name, h.name as house_name, h.house_number, u.name as received_by_name
        FROM payments p
        JOIN tenants t ON p.tenant_id = t.id
        LEFT JOIN houses h ON p.house_id = h.id
        LEFT JOIN users u ON p.received_by = u.id
        ORDER BY p.payment_date DESC
    ");
}

// For agent's add form: get list of tenants with active leases
$tenants_list = null;
if ($user_role !== 'tenant') {
    $tenants_list = mysqli_query($conn, "
        SELECT t.id, t.name, h.name as house_name, h.rent_amount
        FROM tenants t
        LEFT JOIN houses h ON t.house_id = h.id
        WHERE t.status = 'active'
        ORDER BY t.name ASC
    ");
}

// Calculate totals
$total_payments = 0;
$total_amount = 0;
$payments = [];
if ($payments_query && mysqli_num_rows($payments_query) > 0) {
    while ($row = mysqli_fetch_assoc($payments_query)) {
        $payments[] = $row;
        $total_amount += $row['amount'];
        $total_payments++;
    }
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="payments-header">
                    <div>
                        <h2><i class="fas fa-money-bill-wave"></i> Payments</h2>
                        <p class="text-muted">Manage and track all rental payments</p>
                    </div>
                    <?php if ($user_role !== 'tenant'): ?>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                        <i class="fas fa-plus"></i> Record Payment
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-primary">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $total_payments ?></h3>
                        <p>Total Payments</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-success">
                        <i class="fas fa-money-bill"></i>
                    </div>
                    <div class="stat-info">
                        <h3>KES <?= number_format($total_amount, 2) ?></h3>
                        <p>Total Amount</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-info">
                        <i class="fas fa-calendar"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= date('F Y') ?></h3>
                        <p>Current Month</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-icon bg-warning">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="stat-info">
                        <h3>Active</h3>
                        <p>Payment Status</p>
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

        <!-- Payments Table -->
        <div class="card payments-card">
            <div class="card-header">
                <h5><i class="fas fa-history"></i> Payment History</h5>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchPayments" placeholder="Search payments..." class="form-control">
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table payments-table" id="paymentsTable">
                        <thead>
                            <tr>
                                <?php if ($user_role !== 'tenant'): ?>
                                    <th>Tenant</th>
                                <?php endif; ?>
                                <th>House</th>
                                <th>Amount</th>
                                <th>Payment Date</th>
                                <th>Method</th>
                                <th>Receipt #</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($payments)): ?>
                                <tr>
                                    <td colspan="<?= $user_role !== 'tenant' ? '8' : '7' ?>" class="text-center py-5">
                                        <i class="fas fa-receipt fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No payment records found.</p>
                                        <?php if ($user_role !== 'tenant'): ?>
                                            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                                                Record First Payment
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <?php if ($user_role !== 'tenant'): ?>
                                            <td>
                                                <div class="tenant-cell">
                                                    <div class="tenant-avatar-sm">
                                                        <?= strtoupper(substr($payment['tenant_name'], 0, 2)) ?>
                                                    </div>
                                                    <span><?= htmlspecialchars($payment['tenant_name']) ?></span>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <span class="house-badge">
                                                <i class="fas fa-home"></i> <?= htmlspecialchars($payment['house_name'] ?? 'N/A') ?>
                                            </span>
                                        </td>
                                        <td class="amount-cell">KES <?= number_format($payment['amount'], 2) ?></td>
                                        <td><?= date('d M Y', strtotime($payment['payment_date'])) ?></td>
                                        <td>
                                            <span class="method-badge method-<?= $payment['payment_method'] ?>">
                                                <i class="fas <?= $payment['payment_method'] == 'mpesa' ? 'fa-mobile-alt' : ($payment['payment_method'] == 'bank_transfer' ? 'fa-university' : 'fa-money-bill') ?>"></i>
                                                <?= ucfirst($payment['payment_method']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn-receipt" onclick="showReceipt('<?= $payment['receipt_number'] ?>', '<?= $payment['tenant_name'] ?? 'Tenant' ?>', '<?= $payment['amount'] ?>', '<?= $payment['payment_date'] ?>', '<?= $payment['payment_method'] ?>')">
                                                <i class="fas fa-receipt"></i> <?= $payment['receipt_number'] ?>
                                            </button>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $payment['status'] ?>">
                                                <i class="fas <?= $payment['status'] == 'completed' ? 'fa-check-circle' : 'fa-clock' ?>"></i>
                                                <?= ucfirst($payment['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn-action" onclick="printReceipt(<?= $payment['id'] ?>)" title="Print Receipt">
                                                    <i class="fas fa-print"></i>
                                                </button>
                                                <?php if ($user_role !== 'tenant'): ?>
                                                    <a href="edit_payment.php?id=<?= $payment['id'] ?>" class="btn-action" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Payment Modal (Agent only) -->
<?php if ($user_role !== 'tenant' && $tenants_list): ?>
<div class="modal fade" id="addPaymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Record New Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Select Tenant *</label>
                        <select name="tenant_id" class="form-select" required>
                            <option value="">-- Select Tenant --</option>
                            <?php while ($t = mysqli_fetch_assoc($tenants_list)): ?>
                                <option value="<?= $t['id'] ?>" data-rent="<?= $t['rent_amount'] ?>">
                                    <?= htmlspecialchars($t['name']) ?> - <?= htmlspecialchars($t['house_name'] ?? 'No House') ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>Amount (KES) *</label>
                        <input type="number" name="amount" id="paymentAmount" class="form-control" required min="0" step="100">
                    </div>
                    <div class="mb-3">
                        <label>Payment Date *</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Payment Method</label>
                        <select name="payment_method" class="form-select">
                            <option value="cash">💰 Cash</option>
                            <option value="mpesa">📱 M-Pesa</option>
                            <option value="bank_transfer">🏦 Bank Transfer</option>
                            <option value="credit_card">💳 Credit Card</option>
                        </select>
                    </div>
                    <div class="mb-3" id="transactionIdField" style="display: none;">
                        <label>Transaction ID / Reference</label>
                        <input type="text" name="transaction_id" class="form-control" placeholder="M-Pesa confirmation code or bank reference">
                    </div>
                    <div class="mb-3">
                        <label>Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Additional notes about this payment..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_payment" class="btn btn-primary">Record Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Receipt Modal -->
<div class="modal fade" id="receiptModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-receipt"></i> Payment Receipt</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="receiptContent">
                <!-- Receipt content will be injected here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="window.print()">Print Receipt</button>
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

/* Payments Header */
.payments-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 10px;
}

.payments-header h2 {
    color: #f5d98b;
    font-weight: 700;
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
.stat-icon.bg-info { background: linear-gradient(135deg, #17a2b8, #4cc9f0); }
.stat-icon.bg-warning { background: linear-gradient(135deg, #ffc107, #fd7e14); }

.stat-info h3 {
    font-size: 1.5rem;
    font-weight: 700;
    margin: 0;
    color: #333;
}

.stat-info p {
    margin: 0;
    color: #666;
    font-size: 0.8rem;
}

/* Payments Card */
.payments-card {
    background: rgba(255,255,255,0.93);
    backdrop-filter: blur(14px);
    border-radius: 20px;
    border: 1px solid rgba(212,175,55,0.18);
    overflow: hidden;
}

.payments-card .card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95));
    color: #f5d98b;
    padding: 15px 20px;
    border-bottom: 1px solid rgba(212,175,55,0.3);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.payments-card .card-header h5 {
    margin: 0;
    color: #f5d98b;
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

/* Payments Table */
.payments-table {
    margin: 0;
}

.payments-table thead th {
    background: rgba(26,22,37,0.05);
    color: #333;
    font-weight: 600;
    font-size: 0.8rem;
    text-transform: uppercase;
    padding: 12px;
    border-bottom: 2px solid rgba(212,175,55,0.3);
}

.payments-table tbody td {
    padding: 12px;
    vertical-align: middle;
}

.tenant-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}

.tenant-avatar-sm {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: linear-gradient(135deg, #c9a84c, #a8752a);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 12px;
    color: #1a1625;
}

.amount-cell {
    font-weight: 700;
    color: #28a745;
}

.house-badge {
    background: rgba(0,0,0,0.05);
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.8rem;
}

.method-badge {
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.method-mpesa { background: rgba(108, 117, 125, 0.15); color: #6c757d; }
.method-bank_transfer { background: rgba(23, 162, 184, 0.15); color: #17a2b8; }
.method-cash { background: rgba(40, 167, 69, 0.15); color: #28a745; }

.status-badge {
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.status-badge.completed {
    background: rgba(40, 167, 69, 0.15);
    color: #28a745;
}

.status-badge.pending {
    background: rgba(255, 193, 7, 0.15);
    color: #ffc107;
}

.btn-receipt {
    background: none;
    border: none;
    color: #c9a84c;
    cursor: pointer;
    font-size: 0.8rem;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.btn-receipt:hover {
    color: #a8752a;
    text-decoration: underline;
}

.action-buttons {
    display: flex;
    gap: 8px;
}

.btn-action {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: #f8f9fa;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #6c757d;
    text-decoration: none;
    transition: all 0.3s;
    border: none;
    cursor: pointer;
}

.btn-action:hover {
    background: #c9a84c;
    color: white;
}

/* Receipt Content */
.receipt {
    text-align: center;
    padding: 20px;
}

.receipt .company-name {
    font-size: 1.2rem;
    font-weight: 700;
    color: #c9a84c;
    margin-bottom: 5px;
}

.receipt .receipt-title {
    font-size: 0.9rem;
    color: #666;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px dashed #ddd;
}

.receipt .receipt-details {
    text-align: left;
    margin: 15px 0;
}

.receipt .detail-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #f0f0f0;
}

.receipt .detail-label {
    font-weight: 600;
    color: #555;
}

.receipt .detail-value {
    color: #333;
}

.receipt .total-row {
    margin-top: 15px;
    padding-top: 10px;
    border-top: 2px solid #c9a84c;
    font-weight: 700;
    font-size: 1.1rem;
}

/* Responsive */
@media (max-width: 768px) {
    .payments-header {
        flex-direction: column;
        text-align: center;
    }
    
    .payments-card .card-header {
        flex-direction: column;
    }
    
    .search-box {
        width: 100%;
    }
    
    .payments-table {
        font-size: 0.8rem;
    }
    
    .tenant-avatar-sm {
        width: 25px;
        height: 25px;
        font-size: 10px;
    }
}
</style>

<script>
// Show/hide transaction ID field based on payment method
document.querySelector('select[name="payment_method"]')?.addEventListener('change', function() {
    const transactionField = document.getElementById('transactionIdField');
    if (this.value === 'mpesa' || this.value === 'bank_transfer') {
        transactionField.style.display = 'block';
    } else {
        transactionField.style.display = 'none';
    }
});

// Auto-fill amount when tenant is selected
document.querySelector('select[name="tenant_id"]')?.addEventListener('change', function() {
    const selected = this.options[this.selectedIndex];
    const rent = selected.getAttribute('data-rent');
    if (rent) {
        document.getElementById('paymentAmount').value = rent;
    }
});

// Search functionality
document.getElementById('searchPayments')?.addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#paymentsTable tbody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        if (text.includes(searchTerm)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

// Show receipt modal
function showReceipt(receiptNo, tenantName, amount, date, method) {
    const receiptContent = `
        <div class="receipt">
            <div class="company-name">Rental Management System</div>
            <div class="receipt-title">OFFICIAL PAYMENT RECEIPT</div>
            <div class="receipt-details">
                <div class="detail-row">
                    <span class="detail-label">Receipt No:</span>
                    <span class="detail-value">${receiptNo}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Date:</span>
                    <span class="detail-value">${new Date(date).toLocaleDateString()}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Received From:</span>
                    <span class="detail-value">${tenantName}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Amount:</span>
                    <span class="detail-value">KES ${parseFloat(amount).toLocaleString()}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Payment Method:</span>
                    <span class="detail-value">${method.toUpperCase()}</span>
                </div>
                <div class="detail-row total-row">
                    <span class="detail-label">Total Paid:</span>
                    <span class="detail-value">KES ${parseFloat(amount).toLocaleString()}</span>
                </div>
            </div>
            <div class="receipt-footer">
                <small>Thank you for your payment!</small>
            </div>
        </div>
    `;
    
    document.getElementById('receiptContent').innerHTML = receiptContent;
    new bootstrap.Modal(document.getElementById('receiptModal')).show();
}

// Print receipt
function printReceipt(paymentId) {
    // You can implement print functionality here
    alert('Print receipt for payment #' + paymentId);
}

// Auto-dismiss alerts
document.querySelectorAll('.alert').forEach(alert => {
    setTimeout(() => {
        alert.style.transition = 'opacity 0.6s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 600);
    }, 5000);
});

// Card entrance animation
document.querySelectorAll('.stat-card, .payments-card').forEach((card, i) => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(20px)';
    setTimeout(() => {
        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
        card.style.opacity = '1';
        card.style.transform = 'translateY(0)';
    }, 100 + i * 100);
});
</script>

<?php include("includes/footer.php"); ?>