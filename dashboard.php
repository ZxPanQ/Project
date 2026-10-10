<?php
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Allow dismissing alert popup via AJAX/fetch without reloading page
if (isset($_GET['dismiss_alerts'])) {
    $_SESSION['dismissed_alert_hash'] = $_GET['dismiss_alerts'];
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit();
}

$uid = (int)$_SESSION['user_id'];
$fresh_q = mysqli_query($conn, "SELECT role, full_name FROM user WHERE user_id = $uid");
if ($fresh = mysqli_fetch_assoc($fresh_q)) {
    $_SESSION['role']      = $fresh['role'];
    $_SESSION['full_name'] = $fresh['full_name'];
}

$page      = isset($_GET['page']) ? $_GET['page'] : 'home';
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';

// ============================================================
// INVENTORY EXCEL DOWNLOAD & PRINTABLE REPORT (before HTML)
// ============================================================
if ($page === 'inventory') {
    $inv_sql = "
        SELECT b.*, p.product_name, p.unit_price AS retail_price, p.wholesale_price AS wholesale_price,
               c.category_name, pi.unit_cost, pu.purchase_id, pu.purchase_date,
               pu.qty_ordered, pu.qty_received, pu.qty_rejected, pu.qc_status,
               sup.supplier_name, (b.quantity_remaining - b.reserved_qty) AS available
        FROM batch b
        JOIN product p ON b.product_id = p.product_id
        LEFT JOIN category c ON p.category_id = c.category_id
        LEFT JOIN purchase_item pi ON pi.purchase_item_id = b.purchase_item_id
        LEFT JOIN purchase pu ON pu.purchase_id = pi.purchase_id
        LEFT JOIN supplier sup ON sup.supplier_id = pu.supplier_id
        ORDER BY b.batch_id DESC
    ";
    $today_dt = date('Y-m-d');
    $soon_dt  = date('Y-m-d', strtotime('+14 days'));

    $get_state = function($row) use ($today_dt, $soon_dt) {
        $qty_rem   = (int)$row['quantity_remaining'];
        $reserved  = (int)$row['reserved_qty'];
        $available = max(0, $qty_rem - $reserved);
        $exp       = $row['expiry_date'];
        $bs        = $row['status'] ?? 'available';

        if ($bs === 'pending_inspection') return 'PENDING QC';
        if ($bs === 'rejected')           return 'REJECTED';
        if ($qty_rem <= 0 && $reserved <= 0) return 'FINISHED';
        if ($available <= 0 && $reserved > 0) return 'ALL RESERVED';
        if ($exp < $today_dt) return 'EXPIRED';
        if ($exp <= $soon_dt) {
            $d = (int)((strtotime($exp) - strtotime($today_dt)) / 86400);
            return "EXPIRES IN {$d}d";
        }
        if ($available > 0 && $available <= 5) return 'LOW STOCK';
        return 'OK';
    };

    // Excel Download
    if (isset($_GET['download']) && $_GET['download'] === 'excel') {
        $q = mysqli_query($conn, $inv_sql);
        $filename = 'inventory_report_' . date('Y-m-d_H-i') . '.xls';
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo "\xEF\xBB\xBF";
        ?>
        <html><head><meta charset="UTF-8"><style>
            table { border-collapse: collapse; font-family: Arial, sans-serif; font-size: 11pt; }
            th { background: #2c3e50; color: #fff; padding: 8px; border: 1px solid #999; text-align: left; }
            td { padding: 6px 8px; border: 1px solid #ccc; }
            .title { font-size: 16pt; font-weight: bold; }
            .meta { font-size: 10pt; color: #555; margin-bottom: 12px; }
        </style></head><body>
        <div class="title">Local Shop System — Inventory Report</div>
        <div class="meta">Generated <?php echo date('Y-m-d H:i:s'); ?> by <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></div>
        <table><thead><tr>
            <th>Batch #</th><th>Product</th><th>Category</th><th>Batch Status</th><th>Stock State</th>
            <th>Supplier</th><th>PO #</th><th>Bought Date</th><th>Bought Time</th>
            <th>Qty Ordered</th><th>Qty Received</th><th>Qty Rejected</th><th>QC Status</th>
            <th>Buy Cost (Rs)</th><th>Retail Price (Rs)</th><th>Wholesale Price (Rs)</th>
            <th>Total Buy Value (Rs)</th><th>Qty Remaining</th><th>Reserved</th><th>Available</th><th>Expiry Date</th>
        </tr></thead><tbody>
        <?php while ($row = mysqli_fetch_assoc($q)):
            $qty_rem = (int)$row['quantity_remaining']; $reserved = (int)$row['reserved_qty'];
            $available = max(0, $qty_rem - $reserved);
            $pdate = $row['purchase_date'] ? date('Y-m-d', strtotime($row['purchase_date'])) : '—';
            $ptime = $row['purchase_date'] ? date('H:i:s', strtotime($row['purchase_date'])) : '—';
            $buy_cost = (float)($row['unit_cost'] ?? 0);
            $total_val = $buy_cost * (int)($row['qty_received'] ?? 0);
        ?>
            <tr>
                <td><?php echo htmlspecialchars($row['batch_number']); ?></td>
                <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                <td><?php echo htmlspecialchars($row['category_name'] ?? '—'); ?></td>
                <td><?php echo htmlspecialchars($row['status'] ?? 'available'); ?></td>
                <td><?php echo htmlspecialchars($get_state($row)); ?></td>
                <td><?php echo htmlspecialchars($row['supplier_name'] ?? '—'); ?></td>
                <td><?php echo $row['purchase_id'] ? '#' . (int)$row['purchase_id'] : '—'; ?></td>
                <td><?php echo $pdate; ?></td><td><?php echo $ptime; ?></td>
                <td><?php echo (int)($row['qty_ordered'] ?? 0); ?></td>
                <td><?php echo (int)($row['qty_received'] ?? 0); ?></td>
                <td><?php echo (int)($row['qty_rejected'] ?? 0); ?></td>
                <td><?php echo htmlspecialchars($row['qc_status'] ?? '—'); ?></td>
                <td><?php echo number_format($buy_cost, 2); ?></td>
                <td><?php echo number_format((float)$row['retail_price'], 2); ?></td>
                <td><?php echo number_format((float)$row['wholesale_price'], 2); ?></td>
                <td><?php echo number_format($total_val, 2); ?></td>
                <td><?php echo $qty_rem; ?></td><td><?php echo $reserved; ?></td><td><?php echo $available; ?></td>
                <td><?php echo htmlspecialchars($row['expiry_date']); ?></td>
            </tr>
        <?php endwhile; ?>
        </tbody></table></body></html>
        <?php exit();
    }

    // Printable Report
    if (isset($_GET['print'])) {
        $q = mysqli_query($conn, $inv_sql);
        $rows = []; while ($r = mysqli_fetch_assoc($q)) $rows[] = $r;
        ?>
        <!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Inventory Report</title>
        <style>
            body { font-family: Arial, sans-serif; background: #f4f6f9; padding: 20px; }
            .report-box { max-width: 1400px; margin: auto; background: #fff; padding: 25px; border-radius: 8px; }
            .actions { margin-bottom: 15px; display: flex; gap: 10px; }
            .btn { padding: 10px 18px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
            .btn-print { background: #8e44ad; color: #fff; } .btn-close { background: #95a5a6; color: #fff; }
            table { width: 100%; border-collapse: collapse; font-size: 0.85rem; margin-top: 15px; }
            th { background: #2c3e50; color: #fff; padding: 8px; text-align: left; }
            td { padding: 7px 8px; border: 1px solid #ddd; }
            .badge { padding: 3px 8px; border-radius: 4px; color: #fff; font-weight: bold; font-size: 0.75rem; }
            @media print { body { background: #fff; padding: 0; } .actions { display: none; } }
        </style></head><body>
        <div class="report-box">
            <div class="actions">
                <button class="btn btn-print" onclick="window.print()">🖨 Print / Save as PDF</button>
                <button class="btn btn-close" onclick="window.close()">Close</button>
            </div>
            <h2>Local Shop System — Inventory Report</h2>
            <p style="color:#666; font-size:0.9rem;">Generated <?php echo date('Y-m-d H:i:s'); ?> by <?php echo htmlspecialchars($_SESSION['full_name']); ?> · <?php echo count($rows); ?> batch(es)</p>
            <table><thead><tr>
                <th>Batch #</th><th>Product</th><th>Supplier</th><th>Bought Date/Time</th>
                <th>Buy Cost</th><th>Retail</th><th>Wholesale</th><th>Qty Rem/Res/Avail</th><th>Expiry</th><th>State</th>
            </tr></thead><tbody>
            <?php foreach ($rows as $row):
                $qty_rem = (int)$row['quantity_remaining']; $reserved = (int)$row['reserved_qty'];
                $available = max(0, $qty_rem - $reserved);
                $bought = $row['purchase_date'] ? date('Y-m-d H:i', strtotime($row['purchase_date'])) : '—';
                $lbl = $get_state($row);
                $bg = '#2ecc71';
                if (in_array($lbl, ['EXPIRED','REJECTED'])) $bg = '#e74c3c';
                elseif (strpos($lbl, 'EXPIRES') === 0 || $lbl === 'PENDING QC') $bg = '#f39c12';
                elseif ($lbl === 'LOW STOCK') $bg = '#3498db';
                elseif (in_array($lbl, ['FINISHED','ALL RESERVED'])) $bg = '#7f8c8d';
            ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['batch_number']); ?></td>
                    <td><?php echo htmlspecialchars($row['product_name']); ?></td>
                    <td><?php echo htmlspecialchars($row['supplier_name'] ?? '—'); ?></td>
                    <td><?php echo $bought; ?></td>
                    <td>Rs. <?php echo number_format((float)($row['unit_cost'] ?? 0), 2); ?></td>
                    <td>Rs. <?php echo number_format((float)$row['retail_price'], 2); ?></td>
                    <td>Rs. <?php echo number_format((float)$row['wholesale_price'], 2); ?></td>
                    <td><?php echo $qty_rem; ?> / <?php echo $reserved; ?> / <strong><?php echo $available; ?></strong></td>
                    <td><?php echo htmlspecialchars($row['expiry_date']); ?></td>
                    <td><span class="badge" style="background:<?php echo $bg; ?>;"><?php echo $lbl; ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </div></body></html>
        <?php exit();
    }
}

// ============================================================
// BUILD ALERTS FOR HEADER BELL + POPUP
// ============================================================
$stock_alerts = [];
$total_alerts = 0;

// 1. Per-product LOW STOCK / OUT OF STOCK (sellable unreserved stock)
$sa_q = mysqli_query($conn, "
    SELECT p.product_id, p.product_name,
           COALESCE(SUM(CASE WHEN b.status = 'available'
                              AND b.quantity_remaining > 0
                              AND b.expiry_date >= CURDATE()
                             THEN GREATEST(0, b.quantity_remaining - b.reserved_qty)
                             ELSE 0 END), 0) AS avail_qty
    FROM product p
    LEFT JOIN batch b ON b.product_id = p.product_id
    GROUP BY p.product_id
    HAVING avail_qty <= 5
    ORDER BY avail_qty ASC, p.product_name ASC
");
while ($row = mysqli_fetch_assoc($sa_q)) {
    $qty = (int)$row['avail_qty'];
    $stock_alerts[] = [
        'kind'       => ($qty === 0) ? 'out' : 'low',
        'badge'      => ($qty === 0) ? 'OUT OF STOCK / FINISHED' : 'LOW STOCK',
        'color'      => ($qty === 0) ? '#e74c3c' : '#e67e22',
        'product_id' => (int)$row['product_id'],
        'title'      => $row['product_name'],
        'detail'     => ($qty === 0) ? '0 units available — needs reorder' : "Only {$qty} unit(s) left",
        'url'        => 'dashboard.php?page=purchases&product_id=' . (int)$row['product_id']
    ];
    $total_alerts++;
}

// 2. Expired stock
$exp_cnt = (int)mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS c FROM batch WHERE status='available' AND quantity_remaining > 0 AND expiry_date < CURDATE()"))['c'];
if ($exp_cnt > 0) {
    $stock_alerts[] = [
        'kind'   => 'expired',
        'badge'  => 'EXPIRED STOCK',
        'color'  => '#c0392b',
        'title'  => "{$exp_cnt} batch(es) expired and still in stock",
        'detail' => 'Remove or write off expired batches',
        'url'    => 'dashboard.php?page=inventory'
    ];
    $total_alerts++;
}

// 3. Pending operational tasks for Admin (QC + Sales Fulfill/Dispatch/Confirm)
if ($user_role === 'admin') {
    $pend_qc = (int)mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS c FROM batch WHERE status='pending_inspection'"))['c'];
    if ($pend_qc > 0) {
        $stock_alerts[] = [
            'kind'   => 'qc',
            'badge'  => 'PENDING QC',
            'color'  => '#f39c12',
            'title'  => "{$pend_qc} batch(es) awaiting Quality Check",
            'detail' => 'Inspect and approve before selling',
            'url'    => 'dashboard.php?page=my_tasks'
        ];
        $total_alerts++;
    }

    $pend_sales = (int)mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS c FROM sales WHERE delivery_status IN ('pending','ready_to_dispatch','in_transit')"))['c'];
    if ($pend_sales > 0) {
        $stock_alerts[] = [
            'kind'   => 'sales',
            'badge'  => 'SALES TASKS',
            'color'  => '#2980b9',
            'title'  => "{$pend_sales} sale(s) awaiting Fulfill / Dispatch / Received",
            'detail' => 'Process in My Tasks',
            'url'    => 'dashboard.php?page=my_tasks'
        ];
        $total_alerts++;
    }
}

// Compute signature hash so popup re-triggers whenever alerts change or occur again
$sig_parts = [];
foreach ($stock_alerts as $al) {
    $sig_parts[] = $al['kind'] . ':' . ($al['product_id'] ?? '0') . ':' . $al['title'] . ':' . $al['detail'];
}
$alert_hash = md5(implode('|', $sig_parts));

if ($total_alerts === 0) {
    // Reset dismissal when everything is back to normal
    $_SESSION['dismissed_alert_hash'] = null;
}
$show_alert_popup = ($total_alerts > 0 && (($_SESSION['dismissed_alert_hash'] ?? '') !== $alert_hash));

// Page permissions
$admin_only_pages = ['products', 'suppliers', 'payments', 'reports', 'my_tasks'];
$allowed_pages = ['home', 'products', 'inventory', 'sales', 'suppliers', 'purchases',
                  'records', 'customers', 'payments', 'reports', 'my_tasks'];

if (in_array($page, $admin_only_pages) && $user_role !== 'admin') {
    $page = 'access_denied';
}

// Password change
$password_msg = ''; $password_err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password_modal'])) {
    $user_id = $_SESSION['user_id'];
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $password_err = "All fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $password_err = "New passwords do not match.";
    } else {
        $stmt = mysqli_prepare($conn, "SELECT password FROM user WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($user && password_verify($current_password, $user['password'])) {
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $up = mysqli_prepare($conn, "UPDATE user SET password = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($up, "si", $new_hash, $user_id);
            if (mysqli_stmt_execute($up)) $password_msg = "Password updated successfully.";
            else $password_err = "Failed to update password.";
        } else { $password_err = "Incorrect current password."; }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Shop System</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="dashboard-layout">
        <?php include 'sidebar.php'; ?>
        <div class="main-content">
            <header style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                <h1>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></h1>

                <div style="display:flex; align-items:center; gap:12px;">
                    <!-- ALERT BELL -->
                    <div style="position:relative;">
                        <button type="button" onclick="toggleAlertPanel()" title="Stock Alerts"
                                style="background:#fff; border:1px solid #dcdde1; border-radius:20px; padding:8px 14px; cursor:pointer; font-size:1rem; display:flex; align-items:center; gap:6px;">
                            🔔 Alerts
                            <?php if ($total_alerts > 0): ?>
                                <span style="background:#e74c3c; color:#fff; padding:2px 7px; border-radius:10px; font-size:0.75rem; font-weight:bold;">
                                    <?php echo $total_alerts; ?>
                                </span>
                            <?php endif; ?>
                        </button>

                        <!-- ALERT DROPDOWN -->
                        <div id="alertPanel" style="display:none; position:absolute; right:0; top:115%; width:360px; max-height:460px; overflow-y:auto; background:#fff; border:1px solid #e2e8f0; border-radius:8px; box-shadow:0 10px 25px rgba(0,0,0,0.15); z-index:1500;">
                            <div style="padding:12px 15px; background:#2c3e50; color:#fff; font-weight:bold; display:flex; justify-content:space-between; align-items:center;">
                                <span>Stock &amp; System Alerts</span>
                                <span onclick="toggleAlertPanel()" style="cursor:pointer; font-size:1.2rem;">&times;</span>
                            </div>
                            <?php if (empty($stock_alerts)): ?>
                                <div style="padding:18px; text-align:center; color:#27ae60; font-weight:bold;">
                                    ✅ All stock levels are OK
                                </div>
                            <?php else: ?>
                                <?php foreach ($stock_alerts as $al): ?>
                                    <a href="<?php echo htmlspecialchars($al['url']); ?>"
                                       style="display:block; padding:12px 15px; border-bottom:1px solid #f1f2f6; text-decoration:none; color:#333;"
                                       onmouseover="this.style.background='#f8f9fa'" onmouseout="this.style.background='#fff'">
                                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                            <span style="background:<?php echo $al['color']; ?>; color:#fff; padding:2px 7px; border-radius:4px; font-size:0.7rem; font-weight:bold;">
                                                <?php echo htmlspecialchars($al['badge']); ?>
                                            </span>
                                            <span style="color:#3498db; font-size:0.8rem; font-weight:bold;">
                                                <?php echo !empty($al['product_id']) ? 'Reorder →' : 'View →'; ?>
                                            </span>
                                        </div>
                                        <div style="font-weight:bold; font-size:0.95rem;"><?php echo htmlspecialchars($al['title']); ?></div>
                                        <div style="color:#666; font-size:0.82rem;"><?php echo htmlspecialchars($al['detail']); ?></div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- PROFILE DROPDOWN -->
                    <div class="user-dropdown" style="position: relative; display: inline-block;">
                        <button type="button" onclick="toggleProfileDropdown()" style="background: #e2e8f0; color: #333; padding: 8px 14px; border: none; border-radius: 15px; font-size: 0.85rem; font-weight: bold; text-transform: uppercase; cursor: pointer;">
                            Profile (<?php echo htmlspecialchars($user_role); ?>) ▼
                        </button>
                        <div id="profileDropdown" style="display: none; position: absolute; right: 0; top: 110%; background-color: #fff; min-width: 180px; box-shadow: 0 8px 16px rgba(0,0,0,0.15); border-radius: 6px; z-index: 1000; border: 1px solid #e2e8f0;">
                            <a href="javascript:void(0)" onclick="openPasswordModal()" style="color: #333; padding: 10px 15px; text-decoration: none; display: block; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem;">🔑 Change Password</a>
                            <a href="logout.php" onclick="return confirm('Log out?');" style="color: #e74c3c; padding: 10px 15px; text-decoration: none; display: block; font-weight: bold; font-size: 0.9rem;">🚪 Logout</a>
                        </div>
                    </div>
                </div>
            </header>

            <?php
            if ($page === 'access_denied') {
                echo "<div class='content-box' style='color:#721c24; background-color:#f8d7da;'><h3>Access Denied</h3><p>You do not have permission to access this module.</p></div>";
            } elseif (in_array($page, $allowed_pages)) {
                $file = "{$page}.php";
                if (file_exists($file)) include $file;
                else echo "<div class='content-box'><h3>Module missing: {$file}</h3></div>";
            } else {
                echo "<div class='content-box'><h3>Page not found!</h3></div>";
            }
            ?>
        </div>
    </div>

    <!-- ALERT POPUP MODAL -->
    <?php if ($show_alert_popup): ?>
    <div id="alertPopupModal" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.45); display:flex; justify-content:center; align-items:center; z-index:2500;">
        <div style="background:#fff; width:100%; max-width:480px; border-radius:8px; box-shadow:0 10px 30px rgba(0,0,0,0.25); overflow:hidden;">
            <div style="background:#e74c3c; color:#fff; padding:15px 20px; display:flex; justify-content:space-between; align-items:center;">
                <strong style="font-size:1.05rem;">🔔 Stock Alert Notifications (<?php echo $total_alerts; ?>)</strong>
                <button type="button" onclick="dismissAlertPopup()" style="background:none; border:none; color:#fff; font-size:1.5rem; cursor:pointer; line-height:1;">&times;</button>
            </div>
            <div style="max-height:360px; overflow-y:auto;">
                <?php foreach ($stock_alerts as $al): ?>
                    <a href="<?php echo htmlspecialchars($al['url']); ?>"
                       style="display:block; padding:14px 20px; border-bottom:1px solid #eee; text-decoration:none; color:#333;"
                       onmouseover="this.style.background='#f8f9fa'" onmouseout="this.style.background='#fff'">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                            <span style="background:<?php echo $al['color']; ?>; color:#fff; padding:2px 8px; border-radius:4px; font-size:0.72rem; font-weight:bold;">
                                <?php echo htmlspecialchars($al['badge']); ?>
                            </span>
                            <span style="color:#2980b9; font-size:0.82rem; font-weight:bold;">
                                <?php echo !empty($al['product_id']) ? 'Click to Reorder →' : 'View →'; ?>
                            </span>
                        </div>
                        <div style="font-weight:bold; font-size:0.98rem;"><?php echo htmlspecialchars($al['title']); ?></div>
                        <div style="color:#666; font-size:0.85rem;"><?php echo htmlspecialchars($al['detail']); ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div style="padding:12px 20px; background:#f8f9fa; text-align:right;">
                <button type="button" onclick="dismissAlertPopup()" class="btn" style="background:#7f8c8d; padding:7px 16px;">Dismiss</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- PASSWORD MODAL -->
    <div id="passwordModal" style="display: <?php echo (!empty($password_msg) || !empty($password_err)) ? 'flex' : 'none'; ?>; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 2000;">
        <div style="background:#fff; padding:25px; border-radius:8px; width:100%; max-width:400px; position:relative;">
            <span onclick="closePasswordModal()" style="position:absolute; top:12px; right:15px; font-size:20px; cursor:pointer;">&times;</span>
            <h3 style="margin-top:0; margin-bottom:15px;">Change Password</h3>
            <?php if ($password_msg): ?><div class="alert" style="background:#d4edda; color:#155724;"><?php echo htmlspecialchars($password_msg); ?></div><?php endif; ?>
            <?php if ($password_err): ?><div class="alert"><?php echo htmlspecialchars($password_err); ?></div><?php endif; ?>
            <form method="POST" style="display:flex; flex-direction:column; gap:12px;">
                <div><label>Current Password</label><input type="password" name="current_password" required style="width:100%; padding:8px;"></div>
                <div><label>New Password</label><input type="password" name="new_password" required style="width:100%; padding:8px;"></div>
                <div><label>Confirm New Password</label><input type="password" name="confirm_password" required style="width:100%; padding:8px;"></div>
                <div style="display:flex; justify-content:flex-end; gap:10px;">
                    <button type="button" onclick="closePasswordModal()" style="background:#ccc; border:none; padding:8px 15px; border-radius:4px; cursor:pointer;">Cancel</button>
                    <button type="submit" name="update_password_modal" class="btn">Update</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function toggleProfileDropdown() {
        document.getElementById('alertPanel').style.display = 'none';
        var d = document.getElementById('profileDropdown');
        d.style.display = (d.style.display === 'block') ? 'none' : 'block';
    }
    function toggleAlertPanel() {
        document.getElementById('profileDropdown').style.display = 'none';
        var a = document.getElementById('alertPanel');
        a.style.display = (a.style.display === 'block') ? 'none' : 'block';
    }
    function dismissAlertPopup() {
        var m = document.getElementById('alertPopupModal');
        if (m) m.style.display = 'none';
        fetch('dashboard.php?dismiss_alerts=<?php echo urlencode($alert_hash); ?>');
    }
    function openPasswordModal() {
        document.getElementById('profileDropdown').style.display = 'none';
        document.getElementById('passwordModal').style.display = 'flex';
    }
    function closePasswordModal() {
        document.getElementById('passwordModal').style.display = 'none';
    }
    window.onclick = function(e) {
        if (!e.target.closest('.user-dropdown') && !e.target.closest('#alertPanel') && !e.target.closest('button[onclick="toggleAlertPanel()"]')) {
            var d = document.getElementById('profileDropdown');
            if (d) d.style.display = 'none';
            var a = document.getElementById('alertPanel');
            if (a) a.style.display = 'none';
        }
    }
    </script>
</body>
</html>