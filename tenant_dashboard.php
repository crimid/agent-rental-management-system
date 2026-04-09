<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'tenant') {
    header("Location: login.php");
    exit();
}

$user    = $_SESSION['user'];
$user_id = $user['id'];

// Tenant + house info
$tq = mysqli_prepare($conn, "
    SELECT t.*, h.name AS house_name, h.address AS house_address,
           h.rent_amount AS house_rent, h.bedrooms, h.bathrooms, h.amenities
    FROM tenants t
    LEFT JOIN houses h ON t.house_id = h.id
    WHERE t.user_id = ?
");
mysqli_stmt_bind_param($tq, "i", $user_id);
mysqli_stmt_execute($tq);
$tenant = mysqli_fetch_assoc(mysqli_stmt_get_result($tq));
mysqli_stmt_close($tq);

if (!$tenant) {
    $tenant = ['id'=>null,'name'=>$user['name'],'email'=>$user['email'],'phone'=>$user['phone']??'',
               'house_id'=>null,'house_name'=>'Not Assigned','house_address'=>'','house_rent'=>0,
               'lease_start_date'=>null,'lease_end_date'=>null,'payment_due_day'=>5,'status'=>'pending'];
}
$tenant_id = $tenant['id'];

// Recent payments
$pq = mysqli_prepare($conn, "SELECT * FROM payments WHERE tenant_id=? ORDER BY payment_date DESC LIMIT 5");
mysqli_stmt_bind_param($pq, "i", $tenant_id);
mysqli_stmt_execute($pq);
$payments_result = mysqli_stmt_get_result($pq);
mysqli_stmt_close($pq);

// Total paid
$total_paid = 0;
if ($tenant_id) {
    $ts = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount),0) as total FROM payments WHERE tenant_id=? AND status='completed'");
    mysqli_stmt_bind_param($ts, "i", $tenant_id);
    mysqli_stmt_execute($ts);
    $total_paid = mysqli_fetch_assoc(mysqli_stmt_get_result($ts))['total'];
    mysqli_stmt_close($ts);
}

// Last payment
$last_payment_date = 'Never';
if ($tenant_id) {
    $ls = mysqli_prepare($conn, "SELECT payment_date FROM payments WHERE tenant_id=? AND status='completed' ORDER BY payment_date DESC LIMIT 1");
    mysqli_stmt_bind_param($ls, "i", $tenant_id);
    mysqli_stmt_execute($ls);
    if ($lr = mysqli_fetch_assoc(mysqli_stmt_get_result($ls))) {
        $last_payment_date = date('M d, Y', strtotime($lr['payment_date']));
    }
    mysqli_stmt_close($ls);
}

// Maintenance requests
$maintenance_result = null;
if ($tenant_id) {
    $ms = mysqli_prepare($conn, "SELECT * FROM maintenance_requests WHERE tenant_id=? ORDER BY created_at DESC LIMIT 5");
    mysqli_stmt_bind_param($ms, "i", $tenant_id);
    mysqli_stmt_execute($ms);
    $maintenance_result = mysqli_stmt_get_result($ms);
    mysqli_stmt_close($ms);
}

// Lease days remaining
$days_remaining = null;
if ($tenant['lease_end_date']) {
    $days_remaining = (int)ceil((strtotime($tenant['lease_end_date']) - time()) / 86400);
}

// Next payment date
$next_payment_amount = $tenant['house_rent'] ?? 0;
$next_payment_date = date('Y-m-d', strtotime('first day of next month + ' . (($tenant['payment_due_day']??5)-1) . ' days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tenant Dashboard — RMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
    *{ margin:0; padding:0; box-sizing:border-box; }
    body{
        font-family:'Inter',sans-serif;
        background:#0f0c1a;
        background-image: linear-gradient(rgba(15,12,26,0.68),rgba(15,12,26,0.68)),
            url('https://images.unsplash.com/photo-1560518883-ce09059eeffa?w=1600&q=80');
        background-size:cover; background-position:center; background-attachment:fixed; min-height:100vh;
    }
    .wrapper{ display:flex; width:100%; align-items:stretch; }

    /* ── Sidebar ── */
    .sidebar{
        min-width:260px; max-width:260px;
        background:linear-gradient(180deg,#0f0c1a 0%,#1a1625 60%,#2d2445 100%);
        color:#fff; position:sticky; top:0; height:100vh; overflow-y:auto;
        box-shadow:4px 0 24px rgba(0,0,0,0.5);
        border-right:1px solid rgba(212,175,55,0.15);
        transition:all 0.3s;
    }
    .sidebar-header{ padding:26px 20px 18px; text-align:center; border-bottom:1px solid rgba(212,175,55,0.12); margin-bottom:8px; }
    .tenant-avatar{ width:72px; height:72px; background:linear-gradient(135deg,#c9a84c,#a8752a); border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 12px; font-size:28px; color:#1a1625; font-weight:700; border:3px solid rgba(212,175,55,0.3); }
    .tenant-name{ font-size:15px; font-weight:600; color:#f5d98b; margin-bottom:4px; }
    .tenant-role{ font-size:11px; color:rgba(212,175,55,0.55); background:rgba(201,168,76,0.1); padding:3px 12px; border-radius:20px; display:inline-block; text-transform:uppercase; letter-spacing:1px; }

    .nav-section{ padding:12px 18px 4px; font-size:10px; font-weight:700; color:rgba(212,175,55,0.4); text-transform:uppercase; letter-spacing:1.5px; }
    .nav-menu{ list-style:none; padding:0 0 10px; margin:0; }
    .nav-item{ margin:1px 0; }
    .nav-link{ display:flex; align-items:center; padding:10px 18px; color:rgba(255,255,255,0.7); text-decoration:none; border-left:3px solid transparent; transition:all 0.25s; font-size:14px; }
    .nav-link i{ width:22px; font-size:14px; text-align:center; color:rgba(201,168,76,0.55); margin-right:11px; transition:color 0.25s; }
    .nav-link:hover{ background:rgba(201,168,76,0.08); color:#f5d98b; border-left-color:rgba(201,168,76,0.35); padding-left:22px; }
    .nav-link:hover i{ color:#c9a84c; }
    .nav-link.active{ background:rgba(201,168,76,0.14); color:#f5d98b; border-left-color:#c9a84c; font-weight:600; }
    .nav-link.active i{ color:#c9a84c; }
    .nav-link.logout{ color:rgba(229,85,85,0.8); margin-top:6px; border-top:1px solid rgba(255,255,255,0.06); padding-top:13px; }
    .nav-link.logout i{ color:rgba(229,85,85,0.5); }
    .nav-link.logout:hover{ background:rgba(229,85,85,0.1); color:#ef4444; border-left-color:#ef4444; }
    .sidebar-footer{ padding:12px 18px; border-top:1px solid rgba(212,175,55,0.1); text-align:center; }
    .sidebar-footer small{ color:rgba(212,175,55,0.35); font-size:10px; }

    /* ── Main ── */
    .main-content{ flex:1; padding:28px; overflow-x:hidden; }

    /* Top bar */
    .top-bar{ display:flex; justify-content:space-between; align-items:center; margin-bottom:26px; background:rgba(255,255,255,0.92); backdrop-filter:blur(14px); padding:16px 24px; border-radius:16px; box-shadow:0 8px 32px rgba(0,0,0,0.2); border:1px solid rgba(212,175,55,0.15); }
    .page-title h2{ font-size:20px; font-weight:700; color:#1a1625; margin:0; }
    .page-title p{ color:#888; font-size:13px; margin:3px 0 0; }
    .user-menu{ display:flex; align-items:center; gap:18px; }
    .notif-btn{ background:rgba(201,168,76,0.1); border:none; width:38px; height:38px; border-radius:10px; display:flex; align-items:center; justify-content:center; color:#a8752a; font-size:16px; cursor:pointer; position:relative; transition:all 0.2s; }
    .notif-btn:hover{ background:rgba(201,168,76,0.2); }
    .notif-dot{ position:absolute; top:6px; right:6px; width:8px; height:8px; background:#ef4444; border-radius:50%; border:2px solid #fff; }
    .user-pill{ display:flex; align-items:center; gap:10px; background:rgba(201,168,76,0.08); padding:6px 14px 6px 6px; border-radius:30px; border:1px solid rgba(201,168,76,0.2); }
    .user-pill-avatar{ width:32px; height:32px; border-radius:50%; background:linear-gradient(135deg,#c9a84c,#a8752a); display:flex; align-items:center; justify-content:center; font-weight:700; font-size:13px; color:#1a1625; }
    .user-pill-name{ font-size:13px; font-weight:600; color:#1a1625; }

    /* Welcome banner */
    .welcome-banner{
        background:linear-gradient(135deg,rgba(26,22,37,0.92),rgba(45,36,69,0.92));
        border:1px solid rgba(212,175,55,0.25);
        border-radius:20px; padding:32px 36px; margin-bottom:26px;
        position:relative; overflow:hidden;
        box-shadow:0 8px 32px rgba(0,0,0,0.3);
    }
    .welcome-banner::before{ content:''; position:absolute; top:-60px; right:-60px; width:220px; height:220px; background:rgba(201,168,76,0.06); border-radius:50%; }
    .welcome-banner::after{ content:''; position:absolute; bottom:-40px; left:-40px; width:160px; height:160px; background:rgba(201,168,76,0.04); border-radius:50%; }
    .welcome-banner h1{ font-size:26px; font-weight:700; color:#f5d98b; margin-bottom:6px; position:relative; }
    .welcome-banner p{ color:rgba(255,255,255,0.75); font-size:14px; margin-bottom:14px; position:relative; }
    .house-pill{ display:inline-flex; align-items:center; gap:8px; background:rgba(201,168,76,0.15); border:1px solid rgba(201,168,76,0.3); padding:8px 18px; border-radius:30px; font-size:13px; color:#f5d98b; position:relative; }

    /* Stat cards */
    .stats-grid{ display:grid; grid-template-columns:repeat(4,1fr); gap:18px; margin-bottom:26px; }
    .stat-card{ background:rgba(255,255,255,0.93); backdrop-filter:blur(14px); border-radius:16px; padding:22px; border:1px solid rgba(212,175,55,0.15); box-shadow:0 6px 24px rgba(0,0,0,0.18); transition:all 0.3s; }
    .stat-card:hover{ transform:translateY(-4px); box-shadow:0 14px 36px rgba(0,0,0,0.25); }
    .stat-icon{ width:52px; height:52px; border-radius:14px; display:flex; align-items:center; justify-content:center; margin-bottom:16px; font-size:24px; }
    .si-gold{ background:linear-gradient(135deg,#c9a84c,#a8752a); color:#fff; }
    .si-teal{ background:linear-gradient(135deg,#06d6a0,#1b9aaa); color:#fff; }
    .si-purple{ background:linear-gradient(135deg,#667eea,#764ba2); color:#fff; }
    .si-navy{ background:linear-gradient(135deg,#1a1625,#2d2445); color:#f5d98b; }
    .stat-label{ color:#888; font-size:12px; text-transform:uppercase; letter-spacing:0.5px; font-weight:600; }
    .stat-value{ font-size:22px; font-weight:700; color:#1a1625; margin:4px 0 6px; }
    .stat-sub{ font-size:12px; color:#a8752a; display:flex; align-items:center; gap:5px; }

    /* Cards grid */
    .cards-grid{ display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px; }
    .panel{ background:rgba(255,255,255,0.93); backdrop-filter:blur(14px); border-radius:16px; padding:22px; border:1px solid rgba(212,175,55,0.15); box-shadow:0 6px 24px rgba(0,0,0,0.18); }
    .panel-header{ display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; }
    .panel-header h5{ font-size:15px; font-weight:700; color:#1a1625; margin:0; }
    .panel-header a{ color:#a8752a; text-decoration:none; font-size:12px; font-weight:600; }
    .panel-header a:hover{ color:#c9a84c; }
    .item-list{ list-style:none; padding:0; margin:0; }
    .list-item{ display:flex; align-items:center; padding:12px 0; border-bottom:1px solid rgba(0,0,0,0.06); }
    .list-item:last-child{ border-bottom:none; }
    .list-item-icon{ width:40px; height:40px; border-radius:10px; background:rgba(201,168,76,0.1); display:flex; align-items:center; justify-content:center; margin-right:13px; color:#a8752a; font-size:16px; flex-shrink:0; }
    .list-item-body{ flex:1; }
    .list-item-title{ font-weight:600; color:#1a1625; font-size:14px; margin-bottom:2px; }
    .list-item-sub{ font-size:12px; color:#888; }
    .list-item-right{ font-weight:700; color:#06d6a0; font-size:14px; }
    .sbadge{ padding:4px 10px; border-radius:20px; font-size:11px; font-weight:600; }
    .sbadge-pending{ background:rgba(201,168,76,0.15); color:#a8752a; }
    .sbadge-completed{ background:rgba(6,214,160,0.12); color:#06d6a0; }
    .sbadge-in_progress{ background:rgba(72,149,239,0.12); color:#4895ef; }

    /* Quick actions */
    .quick-actions{ display:grid; grid-template-columns:repeat(4,1fr); gap:14px; }
    .qa-btn{ display:flex; flex-direction:column; align-items:center; padding:18px 10px; border-radius:14px; text-decoration:none; transition:all 0.3s; background:rgba(255,255,255,0.93); border:1px solid rgba(212,175,55,0.15); box-shadow:0 4px 16px rgba(0,0,0,0.12); }
    .qa-btn:hover{ transform:translateY(-3px); box-shadow:0 10px 28px rgba(0,0,0,0.2); border-color:rgba(201,168,76,0.35); }
    .qa-btn i{ font-size:22px; margin-bottom:8px; color:#a8752a; }
    .qa-btn span{ font-size:12px; font-weight:600; color:#1a1625; text-align:center; }

    /* Responsive */
    @media(max-width:1200px){ .stats-grid{grid-template-columns:repeat(2,1fr);} .quick-actions{grid-template-columns:repeat(2,1fr);} }
    @media(max-width:900px){ .sidebar{min-width:70px;max-width:70px;padding:10px 5px;} .tenant-name,.tenant-role,.nav-link span,.nav-section,.sidebar-footer{display:none;} .nav-link{justify-content:center;padding:12px;} .nav-link i{margin:0;font-size:20px;width:auto;} .main-content{padding:16px;} }
    @media(max-width:768px){ .stats-grid{grid-template-columns:1fr;} .cards-grid{grid-template-columns:1fr;} .top-bar{flex-direction:column;gap:12px;text-align:center;} .welcome-banner{padding:22px;} }
    </style>
</head>
<body>
<div class="wrapper">
  <!-- Sidebar -->
  <div class="sidebar">
    <div class="sidebar-header">
      <div class="tenant-avatar"><?= strtoupper(substr($tenant['name']??$user['name'],0,1)) ?></div>
      <div class="tenant-name"><?= htmlspecialchars($tenant['name']??$user['name']) ?></div>
      <div class="tenant-role">Tenant</div>
    </div>

    <?php $cp = basename($_SERVER['PHP_SELF']); ?>
    <p class="nav-section">Main</p>
    <ul class="nav-menu">
      <li class="nav-item"><a href="tenant_dashboard.php" class="nav-link <?= $cp=='tenant_dashboard.php'?'active':'' ?>"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
      <li class="nav-item"><a href="my_house.php" class="nav-link <?= $cp=='my_house.php'?'active':'' ?>"><i class="fas fa-home"></i><span>My House</span></a></li>
    </ul>

    <p class="nav-section">Finance</p>
    <ul class="nav-menu">
      <li class="nav-item"><a href="payments.php" class="nav-link <?= $cp=='payments.php'?'active':'' ?>"><i class="fas fa-money-bill-wave"></i><span>Payments</span></a></li>
    </ul>

    <p class="nav-section">Services</p>
    <ul class="nav-menu">
      <li class="nav-item"><a href="maintenance.php" class="nav-link <?= $cp=='maintenance.php'?'active':'' ?>"><i class="fas fa-tools"></i><span>Maintenance</span></a></li>
      <li class="nav-item"><a href="documents.php" class="nav-link <?= $cp=='documents.php'?'active':'' ?>"><i class="fas fa-file-alt"></i><span>Documents</span></a></li>
      <li class="nav-item"><a href="view_lease.php" class="nav-link <?= $cp=='view_lease.php'?'active':'' ?>"><i class="fas fa-file-contract"></i><span>View Lease</span></a></li>
      <li class="nav-item"><a href="request_renewal.php" class="nav-link <?= $cp=='request_renewal.php'?'active':'' ?>"><i class="fas fa-sync-alt"></i><span>Renewal Request</span></a></li>
      <li class="nav-item"><a href="messages.php" class="nav-link <?= $cp=='messages.php'?'active':'' ?>"><i class="fas fa-envelope"></i><span>Messages</span></a></li>
      <li class="nav-item"><a href="contact_agent.php" class="nav-link <?= $cp=='contact_agent.php'?'active':'' ?>"><i class="fas fa-headset"></i><span>Contact Agent</span></a></li>
    </ul>

    <p class="nav-section">Account</p>
    <ul class="nav-menu">
      <li class="nav-item"><a href="profile.php" class="nav-link <?= $cp=='profile.php'?'active':'' ?>"><i class="fas fa-user-cog"></i><span>My Profile</span></a></li>
      <li class="nav-item"><a href="logout.php" class="nav-link logout"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a></li>
    </ul>

    <div class="sidebar-footer"><small>&copy; <?= date('Y') ?> RMS v1.0</small></div>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Top Bar -->
    <div class="top-bar">
      <div class="page-title">
        <h2>Tenant Dashboard</h2>
        <p id="liveClock">Loading...</p>
      </div>
      <div class="user-menu">
        <button class="notif-btn" title="Notifications">
          <i class="fas fa-bell"></i>
          <span class="notif-dot"></span>
        </button>
        <div class="user-pill">
          <div class="user-pill-avatar"><?= strtoupper(substr($user['name'],0,1)) ?></div>
          <span class="user-pill-name"><?= htmlspecialchars($user['name']) ?></span>
        </div>
      </div>
    </div>

    <!-- Welcome Banner -->
    <div class="welcome-banner">
      <h1>Hello, <?= htmlspecialchars($tenant['name']??$user['name']) ?>! 👋</h1>
      <p>Welcome to your personal rental portal. Everything you need is right here.</p>
      <?php if ($tenant['house_id']): ?>
        <div class="house-pill">
          <i class="fas fa-map-marker-alt"></i>
          <span><?= htmlspecialchars($tenant['house_name']) ?> — <?= htmlspecialchars($tenant['house_address']) ?></span>
        </div>
      <?php else: ?>
        <div class="house-pill" style="border-color:rgba(239,68,68,0.4);background:rgba(239,68,68,0.1);">
          <i class="fas fa-exclamation-triangle" style="color:#ef4444;"></i>
          <span style="color:#fca5a5;">No house assigned yet — contact your agent</span>
        </div>
      <?php endif; ?>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon si-gold"><i class="fas fa-home"></i></div>
        <div class="stat-label">My House</div>
        <div class="stat-value" style="font-size:16px;"><?= htmlspecialchars($tenant['house_name']??'Not Assigned') ?></div>
        <div class="stat-sub"><i class="fas fa-circle" style="font-size:8px;color:<?= $tenant['house_id']?'#06d6a0':'#ef4444'; ?>;"></i><?= ucfirst($tenant['status']??'pending') ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-teal"><i class="fas fa-money-bill-wave"></i></div>
        <div class="stat-label">Monthly Rent</div>
        <div class="stat-value">KES <?= number_format($tenant['house_rent']??0,2) ?></div>
        <div class="stat-sub"><i class="fas fa-calendar-day"></i> Due <?= $tenant['payment_due_day']??5 ?>th each month</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-purple"><i class="fas fa-credit-card"></i></div>
        <div class="stat-label">Total Paid</div>
        <div class="stat-value" id="totalPaidCounter">KES <?= number_format($total_paid,2) ?></div>
        <div class="stat-sub"><i class="fas fa-arrow-up"></i> Lifetime total</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-navy"><i class="fas fa-calendar-alt"></i></div>
        <div class="stat-label">Lease Expires</div>
        <div class="stat-value" style="font-size:16px;">
          <?php if ($days_remaining !== null): ?>
            <?= $days_remaining > 0 ? $days_remaining.' days' : 'Expired' ?>
          <?php else: ?>
            N/A
          <?php endif; ?>
        </div>
        <div class="stat-sub"><i class="fas fa-clock"></i>
          <?= $tenant['lease_end_date'] ? date('M d, Y', strtotime($tenant['lease_end_date'])) : 'No lease' ?>
        </div>
      </div>
    </div>

    <!-- Cards Grid -->
    <div class="cards-grid">
      <!-- Recent Payments -->
      <div class="panel">
        <div class="panel-header">
          <h5><i class="fas fa-history me-2" style="color:#c9a84c;"></i>Recent Payments</h5>
          <a href="payments.php">View All <i class="fas fa-arrow-right"></i></a>
        </div>
        <ul class="item-list">
          <?php if ($payments_result && mysqli_num_rows($payments_result)>0): ?>
            <?php while($p=mysqli_fetch_assoc($payments_result)): ?>
              <li class="list-item">
                <div class="list-item-icon"><i class="fas fa-receipt"></i></div>
                <div class="list-item-body">
                  <div class="list-item-title">Rent Payment</div>
                  <div class="list-item-sub"><?= date('M d, Y', strtotime($p['payment_date'])) ?></div>
                </div>
                <div class="list-item-right">KES <?= number_format($p['amount'],2) ?></div>
              </li>
            <?php endwhile; ?>
          <?php else: ?>
            <li class="list-item"><div class="list-item-body" style="text-align:center;color:#aaa;padding:20px 0;">No payments on record yet</div></li>
          <?php endif; ?>
        </ul>
      </div>

      <!-- Next Payment / No House -->
      <div class="panel">
        <div class="panel-header">
          <h5><i class="fas fa-calendar-check me-2" style="color:#c9a84c;"></i>Next Payment Due</h5>
          <span class="sbadge sbadge-pending">Upcoming</span>
        </div>
        <?php if ($tenant['house_id']): ?>
          <div class="text-center py-3">
            <div style="font-size:32px;font-weight:700;color:#c9a84c;margin-bottom:8px;">
              KES <?= number_format($next_payment_amount,2) ?>
            </div>
            <p style="color:#888;font-size:13px;margin-bottom:20px;">Due <?= date('M d, Y', strtotime($next_payment_date)) ?></p>
            <div style="display:flex;gap:12px;justify-content:center;">
              <a href="payments.php" class="qa-btn" style="padding:12px 20px;flex-direction:row;gap:8px;">
                <i class="fas fa-credit-card"></i><span>Pay Now</span>
              </a>
              <a href="payments.php" class="qa-btn" style="padding:12px 20px;flex-direction:row;gap:8px;">
                <i class="fas fa-history"></i><span>History</span>
              </a>
            </div>
          </div>
        <?php else: ?>
          <div class="text-center py-4">
            <i class="fas fa-home fa-3x mb-3" style="color:rgba(201,168,76,0.3);"></i>
            <p style="color:#888;">You haven't been assigned a house yet.</p>
            <a href="contact_agent.php" class="qa-btn" style="display:inline-flex;flex-direction:row;gap:8px;padding:10px 20px;margin-top:8px;">
              <i class="fas fa-headset"></i><span>Contact Agent</span>
            </a>
          </div>
        <?php endif; ?>
      </div>

      <!-- Maintenance Requests -->
      <div class="panel">
        <div class="panel-header">
          <h5><i class="fas fa-tools me-2" style="color:#c9a84c;"></i>Maintenance Requests</h5>
          <a href="maintenance.php">View All <i class="fas fa-arrow-right"></i></a>
        </div>
        <ul class="item-list">
          <?php if ($maintenance_result && mysqli_num_rows($maintenance_result)>0): ?>
            <?php while($r=mysqli_fetch_assoc($maintenance_result)): ?>
              <li class="list-item">
                <div class="list-item-icon"><i class="fas fa-wrench"></i></div>
                <div class="list-item-body">
                  <div class="list-item-title"><?= htmlspecialchars($r['title']) ?></div>
                  <div class="list-item-sub"><?= date('M d, Y', strtotime($r['created_at'])) ?></div>
                </div>
                <span class="sbadge sbadge-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span>
              </li>
            <?php endwhile; ?>
          <?php else: ?>
            <li class="list-item">
              <div class="list-item-body" style="text-align:center;color:#aaa;padding:20px 0;">No maintenance requests</div>
            </li>
          <?php endif; ?>
        </ul>
      </div>

      <!-- Lease Info -->
      <div class="panel">
        <div class="panel-header">
          <h5><i class="fas fa-file-contract me-2" style="color:#c9a84c;"></i>Lease Summary</h5>
          <a href="view_lease.php">View Lease <i class="fas fa-arrow-right"></i></a>
        </div>
        <?php if ($tenant['house_id']): ?>
          <ul class="item-list">
            <li class="list-item">
              <div class="list-item-icon"><i class="fas fa-calendar-plus"></i></div>
              <div class="list-item-body"><div class="list-item-title">Lease Start</div></div>
              <div style="font-size:13px;color:#1a1625;font-weight:600;"><?= $tenant['lease_start_date']?date('M d, Y',strtotime($tenant['lease_start_date'])):'N/A' ?></div>
            </li>
            <li class="list-item">
              <div class="list-item-icon"><i class="fas fa-calendar-times"></i></div>
              <div class="list-item-body"><div class="list-item-title">Lease End</div></div>
              <div style="font-size:13px;color:#1a1625;font-weight:600;"><?= $tenant['lease_end_date']?date('M d, Y',strtotime($tenant['lease_end_date'])):'N/A' ?></div>
            </li>
            <li class="list-item">
              <div class="list-item-icon"><i class="fas fa-shield-alt"></i></div>
              <div class="list-item-body"><div class="list-item-title">Security Deposit</div></div>
              <div style="font-size:13px;color:#c9a84c;font-weight:700;">KES <?= number_format($tenant['security_deposit']??0,2) ?></div>
            </li>
            <?php if ($days_remaining!==null): ?>
            <li class="list-item">
              <div class="list-item-icon" style="background:<?= $days_remaining<30?'rgba(239,68,68,0.1)':'rgba(6,214,160,0.1)'; ?>;color:<?= $days_remaining<30?'#ef4444':'#06d6a0' ?>;">
                <i class="fas fa-hourglass-half"></i>
              </div>
              <div class="list-item-body"><div class="list-item-title">Days Remaining</div></div>
              <div style="font-size:13px;font-weight:700;color:<?= $days_remaining<30?'#ef4444':'#06d6a0' ?>;"><?= $days_remaining > 0 ? $days_remaining.' days' : 'Expired' ?></div>
            </li>
            <?php endif; ?>
          </ul>
        <?php else: ?>
          <div class="text-center py-4">
            <i class="fas fa-file-times fa-2x mb-3" style="color:rgba(201,168,76,0.3);"></i>
            <p style="color:#888;font-size:13px;">No lease information available.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Quick Actions -->
    <div class="panel">
      <div class="panel-header"><h5><i class="fas fa-bolt me-2" style="color:#c9a84c;"></i>Quick Actions</h5></div>
      <div class="quick-actions">
        <a href="maintenance.php" class="qa-btn"><i class="fas fa-tools"></i><span>Report Issue</span></a>
        <a href="contact_agent.php" class="qa-btn"><i class="fas fa-headset"></i><span>Contact Agent</span></a>
        <a href="view_lease.php" class="qa-btn"><i class="fas fa-file-contract"></i><span>View Lease</span></a>
        <a href="request_renewal.php" class="qa-btn"><i class="fas fa-sync-alt"></i><span>Request Renewal</span></a>
        <a href="messages.php" class="qa-btn"><i class="fas fa-envelope"></i><span>Messages</span></a>
        <a href="documents.php" class="qa-btn"><i class="fas fa-file-alt"></i><span>Documents</span></a>
        <a href="payments.php" class="qa-btn"><i class="fas fa-money-bill-wave"></i><span>Payments</span></a>
        <a href="profile.php" class="qa-btn"><i class="fas fa-user-cog"></i><span>My Profile</span></a>
      </div>
    </div>
  </div><!-- /main-content -->
</div><!-- /wrapper -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Live clock
function tick(){
    const now=new Date();
    const days=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    const months=['January','February','March','April','May','June','July','August','September','October','November','December'];
    const t=now.toLocaleTimeString('en-KE',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
    document.getElementById('liveClock').textContent=days[now.getDay()]+', '+months[now.getMonth()]+' '+now.getDate()+', '+now.getFullYear()+' \u00b7 '+t;
}
tick(); setInterval(tick,1000);

// Stat card entrance
document.querySelectorAll('.stat-card, .panel, .welcome-banner, .top-bar').forEach((el,i)=>{
    el.style.opacity='0'; el.style.transform='translateY(20px)';
    setTimeout(()=>{ el.style.transition='opacity 0.5s ease, transform 0.5s ease'; el.style.opacity='1'; el.style.transform='translateY(0)'; },60+i*70);
});

// Animated total paid counter
(function(){
    const el=document.getElementById('totalPaidCounter');
    if(!el) return;
    const raw=parseFloat(el.textContent.replace(/[^0-9.]/g,''))||0;
    let t0=null;
    function step(ts){
        if(!t0)t0=ts;
        const p=Math.min((ts-t0)/1200,1);
        const ease=1-Math.pow(1-p,3);
        el.textContent='KES '+(raw*ease).toLocaleString('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2});
        if(p<1) requestAnimationFrame(step);
    }
    setTimeout(()=>requestAnimationFrame(step),400);
})();

// Lease expiry warning toast
<?php if ($days_remaining !== null && $days_remaining <= 30 && $days_remaining > 0): ?>
setTimeout(()=>{
    const t=document.createElement('div');
    t.innerHTML='⚠️ &nbsp; Your lease expires in <strong><?= $days_remaining ?> days</strong>. Consider requesting renewal.';
    t.style.cssText='position:fixed;bottom:24px;right:24px;z-index:9999;padding:14px 20px;border-radius:12px;font-size:13px;color:#78350f;background:rgba(201,168,76,0.18);border:1px solid rgba(201,168,76,0.5);box-shadow:0 8px 24px rgba(0,0,0,0.2);max-width:320px;';
    document.body.appendChild(t);
    setTimeout(()=>{ t.style.transition='opacity 0.5s'; t.style.opacity='0'; setTimeout(()=>t.remove(),500); },6000);
},1500);
<?php endif; ?>

// QA button hover pulse
document.querySelectorAll('.qa-btn').forEach(btn=>{
    btn.addEventListener('mouseenter',function(){ this.style.borderColor='rgba(201,168,76,0.4)'; });
    btn.addEventListener('mouseleave',function(){ this.style.borderColor='rgba(212,175,55,0.15)'; });
});
</script>
</body>
</html>
