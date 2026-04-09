<?php
// assumes session is started and $_SESSION['user'] is set
$role = $_SESSION['user']['role'] ?? 'tenant';
$current_page = basename($_SERVER['PHP_SELF']);

// Gold accent color for active item
$gold = '#c9a84c';
?>

<style>
#sidebar {
    min-width: 250px;
    max-width: 250px;
    background: linear-gradient(180deg, #0f0c1a 0%, #1a1625 60%, #2d2445 100%);
    color: #fff;
    transition: all 0.3s;
    position: sticky;
    top: 0;
    height: 100vh;
    overflow-y: auto;
    box-shadow: 4px 0 24px rgba(0,0,0,0.4);
    border-right: 1px solid rgba(212,175,55,0.15);
    z-index: 100;
}

#sidebar.active { margin-left: -250px; }

#sidebar .sidebar-header {
    padding: 28px 20px 20px;
    text-align: center;
    border-bottom: 1px solid rgba(212,175,55,0.15);
    margin-bottom: 10px;
}

#sidebar .sidebar-header h3 {
    font-size: 22px;
    font-weight: 700;
    color: #f5d98b;
    margin: 0 0 4px;
    letter-spacing: 1px;
}

#sidebar .sidebar-header p {
    font-size: 11px;
    color: rgba(212,175,55,0.6);
    margin: 0;
    letter-spacing: 0.5px;
    text-transform: uppercase;
}

#sidebar ul.components { padding: 10px 0; list-style: none; margin: 0; }

#sidebar ul li a {
    padding: 11px 20px;
    font-size: 14px;
    display: flex;
    align-items: center;
    color: rgba(255,255,255,0.72);
    text-decoration: none;
    transition: all 0.25s;
    border-left: 3px solid transparent;
    margin: 2px 0;
}

#sidebar ul li a i {
    margin-right: 12px;
    width: 18px;
    font-size: 15px;
    text-align: center;
    color: rgba(201,168,76,0.6);
    transition: color 0.25s;
}

#sidebar ul li a:hover {
    background: rgba(201,168,76,0.08);
    color: #f5d98b;
    border-left-color: rgba(201,168,76,0.4);
    padding-left: 24px;
}

#sidebar ul li a:hover i { color: #c9a84c; }

#sidebar ul li.active > a {
    background: rgba(201,168,76,0.14);
    color: #f5d98b;
    border-left-color: #c9a84c;
    font-weight: 600;
}

#sidebar ul li.active > a i { color: #c9a84c; }

#sidebar ul li.section-title {
    padding: 14px 20px 4px;
    font-size: 10px;
    font-weight: 700;
    color: rgba(212,175,55,0.45);
    text-transform: uppercase;
    letter-spacing: 1.5px;
}

#sidebar ul li.logout-item a {
    color: rgba(229,85,85,0.8);
    margin-top: 4px;
    border-top: 1px solid rgba(255,255,255,0.06);
    padding-top: 14px;
}
#sidebar ul li.logout-item a i { color: rgba(229,85,85,0.6); }
#sidebar ul li.logout-item a:hover { background: rgba(229,85,85,0.1); color: #ef4444; border-left-color: #ef4444; }
#sidebar ul li.logout-item a:hover i { color: #ef4444; }

.sidebar-footer {
    padding: 14px 20px;
    border-top: 1px solid rgba(212,175,55,0.1);
    text-align: center;
}
.sidebar-footer small { color: rgba(212,175,55,0.4); font-size: 11px; line-height: 1.6; }

/* Sidebar user badge */
.sidebar-user-badge {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 16px;
    background: rgba(201,168,76,0.08);
    border-radius: 10px;
    margin: 10px 16px 14px;
    border: 1px solid rgba(201,168,76,0.15);
}
.sidebar-user-avatar {
    width: 36px; height: 36px;
    border-radius: 50%;
    background: linear-gradient(135deg,#c9a84c,#a8752a);
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 13px; color: #1a1625;
    flex-shrink: 0;
}
.sidebar-user-info { overflow: hidden; }
.sidebar-user-name { font-size: 13px; font-weight: 600; color: #f5d98b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sidebar-user-role { font-size: 11px; color: rgba(212,175,55,0.55); text-transform: capitalize; }

@media (max-width: 768px) {
    #sidebar { min-width: 200px; max-width: 200px; margin-left: -200px; position: fixed; }
    #sidebar.active { margin-left: 0; }
}
</style>

<!-- Sidebar -->
<nav id="sidebar">
    <div class="sidebar-header">
        <h3><i class="fas fa-building"></i> RMS</h3>
        <p>Rental Management</p>
    </div>

    <?php
    $initials = strtoupper(substr($_SESSION['user']['name'] ?? 'U', 0, 1));
    $fullname  = $_SESSION['user']['name'] ?? 'User';
    $role_label = ucfirst($role);
    ?>
    <div class="sidebar-user-badge">
        <div class="sidebar-user-avatar"><?= $initials ?></div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name"><?= htmlspecialchars($fullname) ?></div>
            <div class="sidebar-user-role"><?= $role_label ?></div>
        </div>
    </div>

    <ul class="list-unstyled components">

        <?php if ($role === 'tenant'): ?>
            <!-- ── TENANT NAVIGATION ── -->
            <li class="section-title">Main</li>
            <li class="<?= $current_page == 'tenant_dashboard.php' ? 'active' : '' ?>">
                <a href="tenant_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            </li>
            <li class="<?= $current_page == 'my_house.php' ? 'active' : '' ?>">
                <a href="my_house.php"><i class="fas fa-home"></i> My House</a>
            </li>

            <li class="section-title">Finance</li>
            <li class="<?= $current_page == 'payments.php' ? 'active' : '' ?>">
                <a href="payments.php"><i class="fas fa-money-bill-wave"></i> Payments</a>
            </li>

            <li class="section-title">Services</li>
            <li class="<?= $current_page == 'maintenance.php' ? 'active' : '' ?>">
                <a href="maintenance.php"><i class="fas fa-tools"></i> Maintenance</a>
            </li>
            <li class="<?= $current_page == 'documents.php' ? 'active' : '' ?>">
                <a href="documents.php"><i class="fas fa-file-alt"></i> Documents</a>
            </li>
            <li class="<?= $current_page == 'view_lease.php' ? 'active' : '' ?>">
                <a href="view_lease.php"><i class="fas fa-file-contract"></i> View Lease</a>
            </li>
            <li class="<?= $current_page == 'request_renewal.php' ? 'active' : '' ?>">
                <a href="request_renewal.php"><i class="fas fa-sync-alt"></i> Request Renewal</a>
            </li>
            <li class="<?= $current_page == 'messages.php' ? 'active' : '' ?>">
                <a href="messages.php"><i class="fas fa-envelope"></i> Messages</a>
            </li>
            <li class="<?= $current_page == 'contact_agent.php' ? 'active' : '' ?>">
                <a href="contact_agent.php"><i class="fas fa-headset"></i> Contact Agent</a>
            </li>

            <li class="section-title">Account</li>
            <li class="<?= $current_page == 'profile.php' ? 'active' : '' ?>">
                <a href="profile.php"><i class="fas fa-user-cog"></i> My Profile</a>
            </li>

        <?php elseif ($role === 'agent' || $role === 'admin'): ?>
            <!-- ── AGENT / ADMIN NAVIGATION ── -->
            <li class="section-title">Main</li>
            <li class="<?= $current_page == 'agent_dashboard.php' ? 'active' : '' ?>">
                <a href="agent_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            </li>

            <!-- Apartments Section (NEW) -->
            <li class="section-title">Apartments</li>
            <li class="<?= $current_page == 'apartments.php' ? 'active' : '' ?>">
                <a href="apartments.php"><i class="fas fa-building"></i> My Apartments</a>
            </li>
            <li class="<?= $current_page == 'apartment_units.php' ? 'active' : '' ?>">
                <a href="apartment_units.php"><i class="fas fa-th-large"></i> View Units</a>
            </li>
            <li class="<?= $current_page == 'add_units.php' ? 'active' : '' ?>">
                <a href="add_units.php"><i class="fas fa-plus-circle"></i> Add Units</a>
            </li>

            <li class="section-title">Properties</li>
            <li class="<?= $current_page == 'houses.php' ? 'active' : '' ?>">
                <a href="houses.php"><i class="fas fa-home"></i> Houses</a>
            </li>
            <li class="<?= $current_page == 'add_house.php' ? 'active' : '' ?>">
                <a href="add_house.php"><i class="fas fa-plus-circle"></i> Add House</a>
            </li>
            <li class="<?= $current_page == 'assign_house.php' ? 'active' : '' ?>">
                <a href="assign_house.php"><i class="fas fa-hand-pointer"></i> Assign House</a>
            </li>

            <li class="section-title">People</li>
            <li class="<?= $current_page == 'tenants.php' ? 'active' : '' ?>">
                <a href="tenants.php"><i class="fas fa-users"></i> Tenants</a>
            </li>

            <li class="section-title">Finance</li>
            <li class="<?= $current_page == 'payments.php' ? 'active' : '' ?>">
                <a href="payments.php"><i class="fas fa-money-bill-wave"></i> Payments</a>
            </li>
            <li class="<?= $current_page == 'reports.php' ? 'active' : '' ?>">
                <a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
            </li>

            <li class="section-title">Account</li>
            <li class="<?= $current_page == 'settings.php' ? 'active' : '' ?>">
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
            </li>

        <?php endif; ?>

        <!-- Logout — common for all roles -->
        <li class="logout-item">
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </li>
    </ul>

    <div class="sidebar-footer">
        <small>&copy; <?= date('Y') ?> RMS &mdash; Version 1.0</small>
    </div>
</nav>