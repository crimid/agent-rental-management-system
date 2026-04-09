<?php
session_start();
require_once "config/db.php";

// Check authentication and role
if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] !== 'admin' && $_SESSION['user']['role'] !== 'agent')) {
    header("Location: login.php");
    exit();
}

// Get user info
$user_name = $_SESSION['user']['name'] ?? 'Agent';
$user_role = $_SESSION['user']['role'] ?? 'Agent';
$agent_id = $_SESSION['user']['id'];

// Initialize stats
$stats = [
    'houses' => 0,
    'tenants' => 0,
    'payments' => 0,
    'occupied_houses' => 0,
    'vacant_houses' => 0,
    'monthly_payments' => 0
];

// Get data filtered by this agent
try {
    // Get total houses managed by this agent
    $result = mysqli_query($conn, "SELECT COUNT(*) as total FROM houses WHERE created_by = $agent_id");
    if ($result) {
        $stats['houses'] = mysqli_fetch_assoc($result)['total'];
    }
    
    // Get occupied houses
    $result = mysqli_query($conn, "
        SELECT COUNT(DISTINCT t.house_id) as total 
        FROM tenants t
        JOIN houses h ON t.house_id = h.id
        WHERE h.created_by = $agent_id AND t.status = 'active'
    ");
    if ($result) {
        $stats['occupied_houses'] = mysqli_fetch_assoc($result)['total'];
    }
    $stats['vacant_houses'] = $stats['houses'] - $stats['occupied_houses'];
    
    // Get total tenants
    $result = mysqli_query($conn, "
        SELECT COUNT(*) as total 
        FROM tenants t
        JOIN houses h ON t.house_id = h.id
        WHERE h.created_by = $agent_id AND t.status = 'active'
    ");
    if ($result) {
        $stats['tenants'] = mysqli_fetch_assoc($result)['total'];
    }
    
    // Get total payments
    $result = mysqli_query($conn, "
        SELECT COALESCE(SUM(p.amount), 0) as total 
        FROM payments p
        JOIN houses h ON p.house_id = h.id
        WHERE h.created_by = $agent_id
    ");
    if ($result) {
        $stats['payments'] = mysqli_fetch_assoc($result)['total'];
    }
    
    // Get current month payments
    $result = mysqli_query($conn, "
        SELECT COALESCE(SUM(p.amount), 0) as total 
        FROM payments p
        JOIN houses h ON p.house_id = h.id
        WHERE h.created_by = $agent_id 
        AND MONTH(p.payment_date) = MONTH(CURRENT_DATE()) 
        AND YEAR(p.payment_date) = YEAR(CURRENT_DATE())
    ");
    if ($result) {
        $stats['monthly_payments'] = mysqli_fetch_assoc($result)['total'];
    }
    
    // Get recent payments
    $recent_payments = mysqli_query($conn, "
        SELECT p.*, t.name as tenant_name, h.name as house_number 
        FROM payments p 
        JOIN tenants t ON p.tenant_id = t.id 
        JOIN houses h ON p.house_id = h.id 
        WHERE h.created_by = $agent_id
        ORDER BY p.payment_date DESC 
        LIMIT 5
    ");
    
    // Get recent tenants
    $recent_tenants = mysqli_query($conn, "
        SELECT t.*, h.name as house_number 
        FROM tenants t 
        JOIN houses h ON t.house_id = h.id 
        WHERE h.created_by = $agent_id AND t.status = 'active'
        ORDER BY t.created_at DESC 
        LIMIT 5
    ");
    
} catch (Exception $e) {
    error_log("Dashboard Error: " . $e->getMessage());
}

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="content">
    <div class="container-fluid">
        
        <!-- Page Header with Greeting -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="welcome-card">
                    <div class="welcome-content">
                        <h2>Welcome back, <?php echo htmlspecialchars($user_name); ?>! 👋</h2>
                        <p class="text-muted mb-0">Here's what's happening with your properties today.</p>
                    </div>
                    <div class="welcome-date">
                        <div class="date-badge">
                            <i class="far fa-calendar-alt"></i>
                            <?php echo date('l, F j, Y'); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stats-card primary">
                    <div class="stats-icon">
                        <i class="fas fa-building"></i>
                    </div>
                    <div class="stats-content">
                        <span class="stats-label">My Houses</span>
                        <h3 class="stats-number"><?php echo number_format($stats['houses']); ?></h3>
                        <div class="stats-trend">
                            <span class="trend-badge success">
                                <i class="fas fa-arrow-up"></i> <?php echo $stats['occupied_houses']; ?> Occupied
                            </span>
                        </div>
                    </div>
                    <div class="stats-footer">
                        <a href="houses.php" class="stats-link">
                            View Details <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stats-card success">
                    <div class="stats-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stats-content">
                        <span class="stats-label">My Tenants</span>
                        <h3 class="stats-number"><?php echo number_format($stats['tenants']); ?></h3>
                        <div class="stats-trend">
                            <span class="trend-badge info">
                                <i class="fas fa-user-check"></i> Currently Renting
                            </span>
                        </div>
                    </div>
                    <div class="stats-footer">
                        <a href="tenants.php" class="stats-link">
                            View Details <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stats-card warning">
                    <div class="stats-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="stats-content">
                        <span class="stats-label">Total Revenue</span>
                        <h3 class="stats-number">KES <?php echo number_format($stats['payments'], 2); ?></h3>
                        <div class="stats-trend">
                            <span class="trend-badge success">
                                <i class="fas fa-arrow-up"></i> Lifetime
                            </span>
                        </div>
                    </div>
                    <div class="stats-footer">
                        <a href="payments.php" class="stats-link">
                            View Details <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stats-card info">
                    <div class="stats-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stats-content">
                        <span class="stats-label">This Month</span>
                        <h3 class="stats-number">KES <?php echo number_format($stats['monthly_payments'], 2); ?></h3>
                        <div class="stats-trend">
                            <span class="trend-badge warning">
                                <i class="fas fa-clock"></i> Monthly Revenue
                            </span>
                        </div>
                    </div>
                    <div class="stats-footer">
                        <span class="stats-link">Current Month</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts and Analytics Row -->
        <div class="row g-4 mb-4">
            <!-- Occupancy Chart -->
            <div class="col-xl-6">
                <div class="chart-card">
                    <div class="chart-header">
                        <h5><i class="fas fa-chart-pie me-2"></i>Occupancy Overview</h5>
                        <div class="chart-actions">
                            <button class="btn btn-sm btn-outline-secondary" onclick="refreshChart()">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>
                    </div>
                    <div class="chart-body">
                        <div class="occupancy-stats">
                            <div class="occupancy-item">
                                <div class="occupancy-label">
                                    <span class="dot occupied"></span>
                                    <span>Occupied Houses</span>
                                </div>
                                <div class="occupancy-value">
                                    <strong><?php echo $stats['occupied_houses']; ?></strong>
                                    <span class="text-muted">/ <?php echo $stats['houses']; ?></span>
                                </div>
                            </div>
                            <div class="progress mb-3">
                                <?php 
                                $occupied_percent = $stats['houses'] > 0 ? ($stats['occupied_houses'] / $stats['houses']) * 100 : 0;
                                ?>
                                <div class="progress-bar bg-success" style="width: <?php echo $occupied_percent; ?>%"></div>
                            </div>
                            
                            <div class="occupancy-item">
                                <div class="occupancy-label">
                                    <span class="dot vacant"></span>
                                    <span>Vacant Houses</span>
                                </div>
                                <div class="occupancy-value">
                                    <strong><?php echo $stats['vacant_houses']; ?></strong>
                                    <span class="text-muted">/ <?php echo $stats['houses']; ?></span>
                                </div>
                            </div>
                            <div class="progress">
                                <?php 
                                $vacant_percent = $stats['houses'] > 0 ? ($stats['vacant_houses'] / $stats['houses']) * 100 : 0;
                                ?>
                                <div class="progress-bar bg-warning" style="width: <?php echo $vacant_percent; ?>%"></div>
                            </div>
                        </div>
                        
                        <div class="quick-actions mt-4">
                            <a href="add_house.php" class="action-btn primary">
                                <i class="fas fa-plus-circle"></i>
                                <span>Add House</span>
                            </a>
                            <a href="assign_house.php" class="action-btn success">
                                <i class="fas fa-user-plus"></i>
                                <span>Assign House</span>
                            </a>
                            <a href="payments.php?action=add" class="action-btn info">
                                <i class="fas fa-money-bill"></i>
                                <span>Record Payment</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activities -->
            <div class="col-xl-6">
                <div class="activity-card">
                    <div class="activity-header">
                        <h5><i class="fas fa-bell me-2"></i>Recent Activities</h5>
                        <a href="#" class="view-all">View All <i class="fas fa-chevron-right"></i></a>
                    </div>
                    <div class="activity-body">
                        <?php if (mysqli_num_rows($recent_payments) == 0 && mysqli_num_rows($recent_tenants) == 0): ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox fa-3x text-muted"></i>
                                <p class="text-muted">No recent activities</p>
                            </div>
                        <?php else: ?>
                            <div class="activity-timeline">
                                <?php 
                                $activities = [];
                                while($row = mysqli_fetch_assoc($recent_payments)) {
                                    $activities[] = [
                                        'type' => 'payment',
                                        'icon' => 'fas fa-money-bill-wave text-success',
                                        'title' => 'Payment Received',
                                        'description' => 'KES ' . number_format($row['amount'], 2) . ' from ' . $row['tenant_name'],
                                        'subtitle' => 'House ' . $row['house_number'],
                                        'time' => date('M d, Y', strtotime($row['payment_date']))
                                    ];
                                }
                                while($row = mysqli_fetch_assoc($recent_tenants)) {
                                    $activities[] = [
                                        'type' => 'tenant',
                                        'icon' => 'fas fa-user-plus text-primary',
                                        'title' => 'New Tenant',
                                        'description' => $row['name'] . ' moved in',
                                        'subtitle' => 'House ' . $row['house_number'],
                                        'time' => date('M d, Y', strtotime($row['created_at']))
                                    ];
                                }
                                
                                usort($activities, function($a, $b) {
                                    return strtotime($b['time']) - strtotime($a['time']);
                                });
                                
                                foreach(array_slice($activities, 0, 5) as $activity): 
                                ?>
                                <div class="timeline-item">
                                    <div class="timeline-icon">
                                        <i class="<?php echo $activity['icon']; ?>"></i>
                                    </div>
                                    <div class="timeline-content">
                                        <div class="timeline-title"><?php echo $activity['title']; ?></div>
                                        <div class="timeline-description"><?php echo $activity['description']; ?></div>
                                        <div class="timeline-subtitle"><?php echo $activity['subtitle']; ?></div>
                                    </div>
                                    <div class="timeline-time">
                                        <span class="time-badge"><?php echo $activity['time']; ?></span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Payments Table -->
        <div class="row">
            <div class="col-12">
                <div class="table-card">
                    <div class="table-header">
                        <h5><i class="fas fa-history me-2"></i>Recent Payments</h5>
                        <a href="payments.php" class="btn-view-all">
                            View All Transactions <i class="fas fa-arrow-right ms-2"></i>
                        </a>
                    </div>
                    <div class="table-body">
                        <?php
                        mysqli_data_seek($recent_payments, 0);
                        ?>
                        <div class="table-responsive">
                            <table class="table modern-table">
                                <thead>
                                    <tr>
                                        <th>Tenant</th>
                                        <th>House</th>
                                        <th>Amount</th>
                                        <th>Payment Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($recent_payments) == 0): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4">
                                                <i class="fas fa-receipt fa-2x text-muted mb-2"></i>
                                                <p class="text-muted">No recent payments</p>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php while ($payment = mysqli_fetch_assoc($recent_payments)): ?>
                                            <tr>
                                                <td>
                                                    <div class="user-info">
                                                        <div class="user-avatar bg-soft-primary">
                                                            <?php echo strtoupper(substr($payment['tenant_name'], 0, 2)); ?>
                                                        </div>
                                                        <span><?php echo htmlspecialchars($payment['tenant_name']); ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="house-badge">
                                                        <i class="fas fa-home"></i>
                                                        <?php echo htmlspecialchars($payment['house_number']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="amount-text">
                                                        KES <?php echo number_format($payment['amount'], 2); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="date-text">
                                                        <i class="far fa-calendar-alt me-1"></i>
                                                        <?php echo date('M d, Y', strtotime($payment['payment_date'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="status-badge success">
                                                        <i class="fas fa-check-circle"></i>
                                                        Completed
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <a href="payments.php?view=<?php echo $payment['id']; ?>" class="btn-action" title="View">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <a href="payments.php?edit=<?php echo $payment['id']; ?>" class="btn-action" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
:root {
    --primary: #4361ee;
    --primary-light: #4895ef;
    --secondary: #3f37c9;
    --success: #4cc9f0;
    --warning: #f72585;
    --info: #4895ef;
    --dark: #1e1e2f;
    --light: #f8f9fa;
}

/* ── Premium House Background Theme ── */
body {
    background: #0f0c1a;
    background-image: linear-gradient(rgba(15,12,26,0.70), rgba(15,12,26,0.70)),
        url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
    background-size: cover;
    background-position: center;
    background-attachment: fixed;
    min-height: 100vh;
}

/* Frosted-glass cards */
.card, .modal-content, .list-group-item {
    background: rgba(255,255,255,0.93) !important;
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border: 1px solid rgba(212,175,55,0.18) !important;
    box-shadow: 0 8px 32px rgba(0,0,0,0.28) !important;
    border-radius: 16px !important;
}

/* Card headers — dark navy/gold */
.card-header {
    background: linear-gradient(135deg, rgba(26,22,37,0.95), rgba(45,36,69,0.95)) !important;
    color: #f5d98b !important;
    border-bottom: 1px solid rgba(212,175,55,0.3) !important;
    border-radius: 16px 16px 0 0 !important;
    font-weight: 600;
}
.card-header h5, .card-header h4, .card-header h3,
.card-header .modal-title { color: #f5d98b !important; }

/* Page headings */
.container-fluid > h2,
.container-fluid > h3,
.container-fluid > h4,
.content h2, .content h3, .content h4 {
    color: #f5d98b !important;
    text-shadow: 0 2px 8px rgba(0,0,0,0.5);
    font-weight: 700;
}

/* Welcome Card */
.welcome-card {
    background: linear-gradient(135deg, rgba(26,22,37,0.92), rgba(45,36,69,0.92)) !important;
    border: 1px solid rgba(212,175,55,0.3) !important;
    border-radius: 20px;
    padding: 30px;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 10px 30px rgba(67, 97, 238, 0.2);
}

.welcome-content h2 {
    margin: 0 0 10px;
    font-size: 1.8rem;
    font-weight: 600;
    color: #f5d98b !important;
}

.welcome-content p {
    color: rgba(255,255,255,0.85) !important;
}

.date-badge {
    background: rgba(212,175,55,0.15) !important;
    padding: 10px 20px;
    border-radius: 50px;
    backdrop-filter: blur(10px);
    font-size: 1rem;
    color: #f5d98b !important;
}

.date-badge i {
    margin-right: 10px;
}

/* Stats Cards */
.stats-card {
    background: rgba(255,255,255,0.93) !important;
    border-radius: 20px;
    padding: 25px;
    position: relative;
    overflow: hidden;
    transition: all 0.3s ease;
    box-shadow: 0 5px 20px rgba(0,0,0,0.02);
    border: 1px solid rgba(0,0,0,0.05);
}

.stats-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(0,0,0,0.1);
}

.stats-card.primary .stats-icon { background: linear-gradient(135deg, var(--primary), var(--primary-light)); }
.stats-card.success .stats-icon { background: linear-gradient(135deg, #06d6a0, #1b9aaa); }
.stats-card.warning .stats-icon { background: linear-gradient(135deg, #f72585, #b5179e); }
.stats-card.info .stats-icon { background: linear-gradient(135deg, #4cc9f0, #4895ef); }

.stats-icon {
    width: 60px;
    height: 60px;
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
}

.stats-icon i {
    font-size: 30px;
    color: white;
}

.stats-label {
    color: #6c757d;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stats-number {
    font-size: 2rem;
    font-weight: 700;
    margin: 5px 0 10px;
    color: #2b2b2b;
}

.trend-badge {
    padding: 5px 10px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 500;
}

.trend-badge.success {
    background: rgba(4, 211, 97, 0.1);
    color: #04d361;
}

.trend-badge.warning {
    background: rgba(247, 37, 133, 0.1);
    color: #f72585;
}

.trend-badge.info {
    background: rgba(72, 149, 239, 0.1);
    color: #4895ef;
}

.stats-footer {
    margin-top: 20px;
    padding-top: 15px;
    border-top: 1px solid #eee;
}

.stats-link {
    color: #6c757d;
    text-decoration: none;
    font-size: 0.95rem;
    transition: color 0.3s;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stats-link:hover {
    color: var(--primary);
}

/* Chart Card */
.chart-card, .activity-card, .table-card {
    background: rgba(255,255,255,0.93) !important;
    backdrop-filter: blur(14px);
    border-radius: 20px;
    padding: 25px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.02);
    border: 1px solid rgba(0,0,0,0.05);
    height: 100%;
}

.chart-header, .activity-header, .table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.chart-header h5, .activity-header h5, .table-header h5 {
    margin: 0;
    font-weight: 600;
    color: #2b2b2b;
}

/* Occupancy Stats */
.occupancy-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.occupancy-label {
    display: flex;
    align-items: center;
    gap: 10px;
}

.dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.dot.occupied { background: #04d361; }
.dot.vacant { background: #f72585; }

.progress {
    height: 8px;
    border-radius: 4px;
    background: #f0f0f0;
}

.progress-bar {
    border-radius: 4px;
}

/* Quick Actions */
.quick-actions {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
}

.action-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 15px;
    border-radius: 15px;
    text-decoration: none;
    transition: all 0.3s;
    background: rgba(201,168,76,0.1) !important;
    border: 1px solid #eee;
}

.action-btn:hover {
    transform: translateY(-3px);
    background: linear-gradient(135deg,#c9a84c,#a8752a) !important;
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
}

.action-btn i {
    font-size: 24px;
    margin-bottom: 8px;
}

.action-btn span {
    font-size: 0.85rem;
    font-weight: 500;
}

.action-btn.primary i, .action-btn.primary span { color: var(--primary); }
.action-btn.success i, .action-btn.success span { color: #06d6a0; }
.action-btn.info i, .action-btn.info span { color: #4cc9f0; }

.action-btn:hover i, .action-btn:hover span {
    color: #fff !important;
}

/* Timeline */
.activity-timeline {
    max-height: 350px;
    overflow-y: auto;
    padding-right: 10px;
}

.timeline-item {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #f0f0f0;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(-20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

.timeline-item:last-child {
    border-bottom: none;
}

.timeline-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: #f8f9fa;
    display: flex;
    align-items: center;
    justify-content: center;
}

.timeline-icon i {
    font-size: 20px;
}

.timeline-content {
    flex: 1;
}

.timeline-title {
    font-weight: 600;
    margin-bottom: 3px;
    color: #2b2b2b;
}

.timeline-description {
    font-size: 0.9rem;
    color: #6c757d;
    margin-bottom: 2px;
}

.timeline-subtitle {
    font-size: 0.85rem;
    color: #adb5bd;
}

.timeline-time {
    align-self: center;
}

.time-badge {
    font-size: 0.8rem;
    padding: 4px 8px;
    background: #f8f9fa;
    border-radius: 50px;
    color: #6c757d;
}

/* Modern Table */
.modern-table {
    margin: 0;
}

.modern-table thead th {
    background: #f8f9fa;
    color: #6c757d;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: none;
    padding: 15px;
}

.modern-table tbody td {
    padding: 15px;
    vertical-align: middle;
    border-bottom: 1px solid #f0f0f0;
}

.user-info {
    display: flex;
    align-items: center;
    gap: 10px;
}

.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 14px;
}

.bg-soft-primary {
    background: rgba(67, 97, 238, 0.1);
    color: var(--primary);
}

.house-badge {
    background: #f8f9fa;
    padding: 5px 10px;
    border-radius: 8px;
    font-size: 0.9rem;
}

.amount-text {
    font-weight: 600;
    color: #2b2b2b;
}

.date-text {
    color: #6c757d;
    font-size: 0.9rem;
}

.status-badge {
    padding: 5px 10px;
    border-radius: 50px;
    font-size: 0.85rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.status-badge.success {
    background: rgba(4, 211, 97, 0.1);
    color: #04d361;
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

.view-all {
    color: var(--primary);
    text-decoration: none;
    font-weight: 500;
    transition: all 0.3s;
}

.view-all:hover {
    color: var(--secondary);
}

.btn-view-all {
    padding: 8px 16px;
    background: linear-gradient(135deg, var(--primary), var(--primary-light));
    color: white;
    border-radius: 10px;
    text-decoration: none;
    transition: all 0.3s;
}

.btn-view-all:hover {
    transform: translateX(5px);
    box-shadow: 0 5px 15px rgba(67, 97, 238, 0.3);
    color: white;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
}

/* Scrollbar Styling */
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

/* Responsive */
@media (max-width: 768px) {
    .welcome-card {
        flex-direction: column;
        text-align: center;
        gap: 15px;
    }
    
    .quick-actions {
        grid-template-columns: 1fr;
    }
    
    .stats-card {
        margin-bottom: 15px;
    }
}
</style>

<script>
// Refresh chart function
function refreshChart() {
    alert('Refreshing chart data...');
}

// Auto-refresh data every 5 minutes
setTimeout(function() {
    location.reload();
}, 300000);

// Animated number counters
function animateCounters() {
    document.querySelectorAll('.stats-number').forEach(el => {
        const raw = el.textContent.replace(/[^0-9.]/g, '');
        const target = parseFloat(raw);
        if (isNaN(target) || target === 0) return;
        const prefix = el.textContent.includes('KES') ? 'KES ' : '';
        const isDecimal = el.textContent.includes('.');
        let start = 0, duration = 1200, startTime = null;
        function step(ts) {
            if (!startTime) startTime = ts;
            const progress = Math.min((ts - startTime) / duration, 1);
            const ease = 1 - Math.pow(1 - progress, 3);
            const current = start + (target - start) * ease;
            el.textContent = prefix + (isDecimal ? current.toLocaleString('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2}) : Math.floor(current).toLocaleString());
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    });
}

// Card entrance animation
function animateCards() {
    const cards = document.querySelectorAll('.stats-card, .chart-card, .activity-card, .table-card, .welcome-card');
    cards.forEach((card, i) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(30px)';
        card.style.transition = 'none';
        setTimeout(() => {
            card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, 100 + i * 80);
    });
}

// Live clock in the date badge
function startClock() {
    const badge = document.querySelector('.date-badge');
    if (!badge) return;
    const days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    function tick() {
        const now = new Date();
        const time = now.toLocaleTimeString('en-KE', {hour:'2-digit', minute:'2-digit', second:'2-digit'});
        const date = days[now.getDay()] + ', ' + months[now.getMonth()] + ' ' + now.getDate() + ', ' + now.getFullYear();
        badge.innerHTML = '<i class="far fa-calendar-alt"></i> ' + date + ' &nbsp; <i class="far fa-clock"></i> ' + time;
    }
    tick(); 
    setInterval(tick, 1000);
}

// Table row highlight on click
document.querySelectorAll('.modern-table tbody tr').forEach(row => {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function() {
        document.querySelectorAll('.modern-table tbody tr').forEach(r => r.style.background = '');
        this.style.background = 'rgba(201,168,76,0.12)';
    });
});

// Search filter for payments table
const searchInput = document.createElement('input');
searchInput.type = 'text';
searchInput.placeholder = '🔍  Search payments...';