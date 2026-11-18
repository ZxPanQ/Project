<?php
$current_page = isset($_GET['page']) ? $_GET['page'] : 'home';
$user_role    = $_SESSION['role'] ?? 'staff';

// Admin badge: count pending QC batches (not worker_application)
$pending_qc_count = 0;
if ($user_role === 'admin') {
    $pq = mysqli_query($conn, "SELECT COUNT(*) AS c FROM batch WHERE status = 'pending_inspection'");
    $pending_qc_count = (int)mysqli_fetch_assoc($pq)['c'];
}
?>
<style>
.sidebar nav a {
    display: block;
    padding: 10px 15px;
    color: white;
    text-decoration: none;
    border-radius: 4px;
    margin-bottom: 5px;
    transition: background-color 0.2s, color 0.2s;
}
.sidebar nav a:hover { background-color: #3498db; }
.sidebar nav a.active { background-color: #3498db; color: #ffffff; font-weight: bold; }
</style>

<div class="sidebar">
    <h2>Local Shop System</h2>
    <nav>
        <a href="dashboard.php?page=home" class="<?php echo ($current_page === 'home') ? 'active' : ''; ?>">Dashboard Home</a>

        <?php if ($user_role === 'admin'): ?>
            <a href="dashboard.php?page=products" class="<?php echo ($current_page === 'products') ? 'active' : ''; ?>">Products and Categories</a>
        <?php endif; ?>

        <a href="dashboard.php?page=inventory" class="<?php echo ($current_page === 'inventory') ? 'active' : ''; ?>">Inventory and Batches</a>
        <a href="dashboard.php?page=sales" class="<?php echo ($current_page === 'sales') ? 'active' : ''; ?>">Sales / POS</a>
        <a href="dashboard.php?page=customers" class="<?php echo ($current_page === 'customers') ? 'active' : ''; ?>">Customers</a>

        <?php if ($user_role === 'admin'): ?>
            <a href="dashboard.php?page=payments" class="<?php echo ($current_page === 'payments') ? 'active' : ''; ?>">Payments</a>
            <a href="dashboard.php?page=suppliers" class="<?php echo ($current_page === 'suppliers') ? 'active' : ''; ?>">Suppliers</a>
        <?php endif; ?>

        <a href="dashboard.php?page=purchases" class="<?php echo ($current_page === 'purchases') ? 'active' : ''; ?>">Purchases</a>
        <a href="dashboard.php?page=records" class="<?php echo ($current_page === 'records') ? 'active' : ''; ?>">Records Log</a>

        <?php if ($user_role === 'admin'): ?>
            <a href="dashboard.php?page=reports" class="<?php echo ($current_page === 'reports') ? 'active' : ''; ?>">Reports &amp; Aging</a>
            <a href="dashboard.php?page=my_tasks" class="<?php echo ($current_page === 'my_tasks') ? 'active' : ''; ?>">
                My Tasks (QC)
                <?php if ($pending_qc_count > 0): ?>
                    <span style="background:#e74c3c; color:#fff; padding:2px 7px; border-radius:10px; font-size:0.75rem; margin-left:6px;"><?php echo $pending_qc_count; ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
    </nav>
</div>