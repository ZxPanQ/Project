<?php
$current_page = isset($_GET['page']) ? $_GET['page'] : 'home';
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

.sidebar nav a:hover {
    background-color: #3498db;
}

/* Active link styling */
.sidebar nav a.active {
    background-color: #3498db;
    color: #ffffff;
    font-weight: bold;
}
</style>

<div class="sidebar">
    <h2>Local Shop System</h2>
    <nav>
        <a href="dashboard.php?page=home" class="<?php echo ($current_page === 'home') ? 'active' : ''; ?>">Dashboard Home</a>
        <a href="dashboard.php?page=products" class="<?php echo ($current_page === 'products') ? 'active' : ''; ?>">Products and Categories</a>
        <a href="dashboard.php?page=inventory" class="<?php echo ($current_page === 'inventory') ? 'active' : ''; ?>">Inventory and Batches</a>
        <a href="dashboard.php?page=sales" class="<?php echo ($current_page === 'sales') ? 'active' : ''; ?>">Sales / POS</a>
        <a href="dashboard.php?page=suppliers" class="<?php echo ($current_page === 'suppliers') ? 'active' : ''; ?>">Suppliers</a>
        <a href="dashboard.php?page=purchases" class="<?php echo ($current_page === 'purchases') ? 'active' : ''; ?>">Purchases</a>
        <a href="dashboard.php?page=records" class="<?php echo ($current_page === 'records') ? 'active' : ''; ?>">Records Log</a>
    </nav>
</div>