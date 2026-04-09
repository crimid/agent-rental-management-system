<?php
session_start();
require_once "config/db.php";

// Only agents/admins can access
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

$agent_id = $_SESSION['user']['id'];
$selected_year = $_GET['year'] ?? date('Y');
$selected_month = $_GET['month'] ?? date('m');
$report_type = $_GET['type'] ?? 'overview';

// Get available years for filter
$years_query = mysqli_query($conn, "SELECT DISTINCT YEAR(payment_date) as year FROM payments ORDER BY year DESC");
$years = [];
while ($row = mysqli_fetch_assoc($years_query)) {
    $years[] = $row['year'];
}
if (empty($years)) {
    $years[] = date('Y');
}

// Get monthly revenue data for chart
$monthly_revenue = [];
for ($m = 1; $m <= 12; $m++) {
    $query = "SELECT COALESCE(SUM(amount), 0) as total FROM payments 
              WHERE YEAR(payment_date) = $selected_year AND MONTH(payment_date) = $m AND status = 'completed'";
    $result = mysqli_query($conn, $query);
    $data = mysqli_fetch_assoc($result);
    $monthly_revenue[$m] = $data['total'];
}

// Get payment methods breakdown
$payment_methods = mysqli_query($conn, "
    SELECT payment_method, COUNT(*) as count, SUM(amount) as total
    FROM payments
    WHERE YEAR(payment_date) = $selected_year
    GROUP BY payment_method
");

// Get occupancy data
$occupancy = mysqli_query($conn, "
    SELECT 
        COUNT(*) as total_houses,
        SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) as occupied,
        SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available,
        SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) as maintenance
    FROM houses
");
$occ_data = mysqli_fetch_assoc($occupancy);

// Get top tenants by payment
$top_tenants = mysqli_query($conn, "
    SELECT 
        t.name,
        COUNT(p.id) as payment_count,
        SUM(p.amount) as total_paid,
        MAX(p.payment_date) as last_payment
    FROM tenants t
    JOIN payments p ON t.id = p.tenant_id
    WHERE YEAR(p.payment_date) = $selected_year
    GROUP BY t.id, t.name
    ORDER BY total_paid DESC
    LIMIT 5
");

// Get monthly report for selected month
$monthly_report = mysqli_query($conn, "
    SELECT 
        DATE_FORMAT(payment_date, '%Y-%m-%d') as date,
        t.name as tenant_name,
        h.name as house_name,
        p.amount,
        p.payment_method,
        p.status
    FROM payments p
    JOIN tenants t ON p.tenant_id = t.id
    JOIN houses h ON p.house_id = h.id
    WHERE YEAR(p.payment_date) = $selected_year AND MONTH(payment_date) = $selected_month
    ORDER BY p.payment_date DESC
");

// Get outstanding payments (tenants who haven't paid this month)
$outstanding = mysqli_query($conn, "
    SELECT 
        t.name as tenant_name,
        h.name as house_name,
        h.rent_amount,
        t.payment_due_day,
        DATEDIFF(CURDATE(), DATE(CONCAT($selected_year, '-', $selected_month, '-', t.payment_due_day))) as days_overdue
    FROM tenants t
    JOIN houses h ON t.house_id = h.id
    WHERE t.status = 'active'
    AND NOT EXISTS (
        SELECT 1 FROM payments p 
        WHERE p.tenant_id = t.id 
        AND YEAR(p.payment_date) = $selected_year 
        AND MONTH(payment_date) = $selected_month
    )
    ORDER BY t.payment_due_day
");

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Reports & Analytics</h2>
            <div>
                <button class="btn btn-success" onclick="exportToPDF()">
                    <i class="fas fa-file-pdf"></i> Export PDF
                </button>
                <button class="btn btn-info" onclick="exportToExcel()">
                    <i class="fas fa-file-excel"></i> Export Excel
                </button>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Report Type</label>
                        <select name="type" class="form-select">
                            <option value="overview" <?= $report_type == 'overview' ? 'selected' : '' ?>>Overview</option>
                            <option value="financial" <?= $report_type == 'financial' ? 'selected' : '' ?>>Financial</option>
                            <option value="occupancy" <?= $report_type == 'occupancy' ? 'selected' : '' ?>>Occupancy</option>
                            <option value="tenants" <?= $report_type == 'tenants' ? 'selected' : '' ?>>Tenants</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Year</label>
                        <select name="year" class="form-select">
                            <?php foreach ($years as $year): ?>
                                <option value="<?= $year ?>" <?= $selected_year == $year ? 'selected' : '' ?>><?= $year ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Month</label>
                        <select name="month" class="form-select">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= sprintf('%02d', $m) ?>" <?= $selected_month == sprintf('%02d', $m) ? 'selected' : '' ?>>
                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary d-block w-100">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Revenue (<?= $selected_year ?>)</h6>
                        <?php
                        $total_revenue = array_sum($monthly_revenue);
                        ?>
                        <h3>KES <?= number_format($total_revenue, 2) ?></h3>
                        <small><?= date('F', mktime(0, 0, 0, $selected_month, 1)) ?>: KES <?= number_format($monthly_revenue[intval($selected_month)], 2) ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title">Occupancy Rate</h6>
                        <?php 
                        $occ_rate = $occ_data['total_houses'] > 0 
                            ? round(($occ_data['occupied'] / $occ_data['total_houses']) * 100, 1) 
                            : 0;
                        ?>
                        <h3><?= $occ_rate ?>%</h3>
                        <small><?= $occ_data['occupied'] ?> occupied / <?= $occ_data['total_houses'] ?> total</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h6 class="card-title">Active Tenants</h6>
                        <?php
                        $active_tenants = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM tenants WHERE status = 'active'"));
                        ?>
                        <h3><?= $active_tenants['count'] ?></h3>
                        <small>Currently renting</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h6 class="card-title">Outstanding</h6>
                        <h3><?= mysqli_num_rows($outstanding) ?></h3>
                        <small>Pending payments this month</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5>Monthly Revenue <?= $selected_year ?></h5>
                    </div>
                    <div class="card-body">
                        <canvas id="revenueChart" height="300"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5>Payment Methods</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="paymentChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detailed Reports -->
        <div class="row">
            <!-- Monthly Transactions -->
            <div class="col-md-8">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Transactions - <?= date('F Y', strtotime("$selected_year-$selected_month-01")) ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Tenant</th>
                                        <th>House</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($monthly_report) > 0): ?>
                                        <?php while ($row = mysqli_fetch_assoc($monthly_report)): ?>
                                            <tr>
                                                <td><?= date('d M Y', strtotime($row['date'])) ?></td>
                                                <td><?= htmlspecialchars($row['tenant_name']) ?></td>
                                                <td><?= htmlspecialchars($row['house_name']) ?></td>
                                                <td>KES <?= number_format($row['amount'], 2) ?></td>
                                                <td><?= ucfirst($row['payment_method']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= $row['status'] == 'completed' ? 'success' : 'warning' ?>">
                                                        <?= ucfirst($row['status']) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center">No transactions for this period</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Outstanding Payments -->
            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-warning text-white">
                        <h5>Outstanding Payments - <?= date('F Y', strtotime("$selected_year-$selected_month-01")) ?></h5>
                    </div>
                    <div class="card-body">
                        <?php if (mysqli_num_rows($outstanding) > 0): ?>
                            <ul class="list-group">
                                <?php while ($row = mysqli_fetch_assoc($outstanding)): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong><?= htmlspecialchars($row['tenant_name']) ?></strong>
                                            <br>
                                            <small><?= htmlspecialchars($row['house_name']) ?></small>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-danger">KES <?= number_format($row['rent_amount'], 2) ?></span>
                                            <?php if ($row['days_overdue'] > 0): ?>
                                                <br>
                                                <small class="text-danger"><?= $row['days_overdue'] ?> days overdue</small>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endwhile; ?>
                            </ul>
                        <?php else: ?>
                            <p class="text-muted text-center">No outstanding payments!</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Tenants & Occupancy Details -->
        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Top Tenants by Payment (<?= $selected_year ?>)</h5>
                    </div>
                    <div class="card-body">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Tenant</th>
                                    <th>Payments</th>
                                    <th>Total Paid</th>
                                    <th>Last Payment</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = mysqli_fetch_assoc($top_tenants)): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['name']) ?></td>
                                        <td><?= $row['payment_count'] ?></td>
                                        <td>KES <?= number_format($row['total_paid'], 2) ?></td>
                                        <td><?= date('d M Y', strtotime($row['last_payment'])) ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Occupancy Details</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label>Occupied Houses (<?= $occ_data['occupied'] ?>)</label>
                            <div class="progress mb-2" style="height: 25px;">
                                <div class="progress-bar bg-success" style="width: <?= ($occ_data['occupied'] / $occ_data['total_houses']) * 100 ?>%">
                                    <?= round(($occ_data['occupied'] / $occ_data['total_houses']) * 100, 1) ?>%
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label>Available Houses (<?= $occ_data['available'] ?>)</label>
                            <div class="progress mb-2" style="height: 25px;">
                                <div class="progress-bar bg-info" style="width: <?= ($occ_data['available'] / $occ_data['total_houses']) * 100 ?>%">
                                    <?= round(($occ_data['available'] / $occ_data['total_houses']) * 100, 1) ?>%
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label>Maintenance (<?= $occ_data['maintenance'] ?>)</label>
                            <div class="progress mb-2" style="height: 25px;">
                                <div class="progress-bar bg-warning" style="width: <?= ($occ_data['maintenance'] / $occ_data['total_houses']) * 100 ?>%">
                                    <?= round(($occ_data['maintenance'] / $occ_data['total_houses']) * 100, 1) ?>%
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts JavaScript -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// Revenue Chart
const ctx1 = document.getElementById('revenueChart').getContext('2d');
new Chart(ctx1, {
    type: 'bar',
    data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        datasets: [{
            label: 'Revenue (KES)',
            data: [
                <?php 
                for ($m = 1; $m <= 12; $m++) {
                    echo $monthly_revenue[$m] . ',';
                }
                ?>
            ],
            backgroundColor: 'rgba(54, 162, 235, 0.5)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return 'KES ' + value.toLocaleString();
                    }
                }
            }
        }
    }
});

// Payment Methods Chart
const ctx2 = document.getElementById('paymentChart').getContext('2d');
<?php
$methods = [];
$method_totals = [];
mysqli_data_seek($payment_methods, 0);
while ($row = mysqli_fetch_assoc($payment_methods)) {
    $methods[] = ucfirst($row['payment_method']);
    $method_totals[] = $row['total'];
}
?>
new Chart(ctx2, {
    type: 'pie',
    data: {
        labels: <?= json_encode($methods) ?>,
        datasets: [{
            data: <?= json_encode($method_totals) ?>,
            backgroundColor: [
                'rgba(255, 99, 132, 0.5)',
                'rgba(54, 162, 235, 0.5)',
                'rgba(255, 206, 86, 0.5)',
                'rgba(75, 192, 192, 0.5)'
            ]
        }]
    }
});

// Export functions
function exportToPDF() {
    window.print();
}

function exportToExcel() {
    let csv = [];
    let rows = document.querySelectorAll('table tr');
    for (let i = 0; i < rows.length; i++) {
        let row = [];
        let cols = rows[i].querySelectorAll('td, th');
        for (let j = 0; j < cols.length; j++) {
            row.push('"' + cols[j].innerText.replace(/"/g, '""') + '"');
        }
        csv.push(row.join(','));
    }
    let csvContent = csv.join('\n');
    let blob = new Blob([csvContent], { type: 'text/csv' });
    let url = window.URL.createObjectURL(blob);
    let a = document.createElement('a');
    a.href = url;
    a.download = 'rental_report_<?= $selected_year ?>_<?= $selected_month ?>.csv';
    a.click();
}
</script>

<style>
.card {
    border: none;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    margin-bottom: 20px;
}

.card-header {
    background-color: #f8f9fa;
    border-bottom: 1px solid #eee;
    padding: 15px 20px;
}

.card-header h5 {
    margin: 0;
    font-weight: 600;
}

.table th {
    background-color: #f8f9fa;
    font-weight: 600;
    font-size: 0.9rem;
}

.progress {
    border-radius: 10px;
}

.progress-bar {
    border-radius: 10px;
    font-weight: 600;
}

.list-group-item {
    border-left: none;
    border-right: none;
    padding: 12px 15px;
}

.list-group-item:first-child {
    border-top: none;
}

.list-group-item:last-child {
    border-bottom: none;
}

@media print {
    .sidebar, .btn, .navbar, .footer {
        display: none !important;
    }
    .main-content {
        margin-left: 0 !important;
    }
}
</style>

<?php include("includes/footer.php"); ?>