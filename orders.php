<!-- <?php
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';
$today = date('Y-m-d');

// Place New Order
if (isset($_POST['place_order'])) {
    $supplier_id       = (int)$_POST['supplier_id'];
    $product_id        = (int)$_POST['product_id'];
    $qty_ordered       = (int)$_POST['qty_ordered'];
    $unit_cost         = (float)$_POST['unit_cost'];
    $expected_delivery = mysqli_real_escape_string($conn, $_POST['expected_delivery']);
    $u_id              = $_SESSION['user_id'];

    if ($supplier_id <= 0 || $product_id <= 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Please select a supplier and product.</div>";
    } elseif ($qty_ordered <= 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Quantity must be greater than zero.</div>";
    } elseif ($unit_cost <= 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Unit cost must be greater than zero.</div>";
    } elseif ($expected_delivery < $today) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Expected delivery date cannot be in the past.</div>";
    } else {
        $sql = "INSERT INTO purchase 
                (supplier_id, user_id, total_amount, qty_ordered, qty_received, qty_rejected, status, expected_delivery)
                VALUES 
                ('$supplier_id', '$u_id', 0, '$qty_ordered', 0, 0, 'pending', '$expected_delivery')";

        if (mysqli_query($conn, $sql)) {
            $purchase_id = mysqli_insert_id($conn);
            mysqli_query($conn, "INSERT INTO purchase_item (purchase_id, product_id, quantity, unit_cost) 
                                 VALUES ('$purchase_id', '$product_id', '$qty_ordered', '$unit_cost')");
            echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Order placed successfully! Order #{$purchase_id} is pending delivery.</div>";
        } else {
            echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error placing order.</div>";
        }
    }
}

// Cancel Order (admin only)
if (isset($_POST['cancel_order']) && $user_role === 'admin') {
    $purchase_id = (int)$_POST['purchase_id'];
    if (mysqli_query($conn, "UPDATE purchase SET status = 'cancelled' WHERE purchase_id = '$purchase_id' AND status = 'pending'")) {
        echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Order cancelled.</div>";
    }
}
?>

<div class="content-box">
    <h3>Place New Purchase Order</h3>
    <form method="POST" style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-top:10px;">
        <div>
            <label>Supplier</label>
            <select name="supplier_id" required style="width:100%; padding:8px;">
                <option value="">Select Supplier</option>
                <?php
                $sups = mysqli_query($conn, "SELECT * FROM supplier ORDER BY supplier_name");
                while ($s = mysqli_fetch_assoc($sups)) {
                    echo "<option value='{$s['supplier_id']}'>" . htmlspecialchars($s['supplier_name']) . "</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Product</label>
            <select name="product_id" required style="width:100%; padding:8px;">
                <option value="">Select Product</option>
                <?php
                $prods = mysqli_query($conn, "SELECT product_id, product_name FROM product ORDER BY product_name");
                while ($p = mysqli_fetch_assoc($prods)) {
                    echo "<option value='{$p['product_id']}'>" . htmlspecialchars($p['product_name']) . "</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Quantity to Order</label>
            <input type="number" name="qty_ordered" min="1" placeholder="e.g. 100" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Expected Unit Cost (Rs.)</label>
            <input type="number" step="0.01" min="0.01" name="unit_cost" placeholder="e.g. 150.00" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Expected Delivery Date</label>
            <input type="date" name="expected_delivery" min="<?php echo $today; ?>" required style="width:100%; padding:8px;">
        </div>
        <div style="grid-column: span 2;">
            <button type="submit" name="place_order" class="btn">Place Order</button>
        </div>
    </form>
</div>

<div class="content-box">
    <h3>Pending Orders (Awaiting Delivery)</h3>
    <table style="width:100%; border-collapse:collapse; margin-top:10px;">
        <thead>
            <tr style="background:#f8f9fa; border-bottom:2px solid #dee2e6; text-align:left;">
                <th style="padding:10px;">Order #</th>
                <th style="padding:10px;">Supplier</th>
                <th style="padding:10px;">Product</th>
                <th style="padding:10px;">Qty Ordered</th>
                <th style="padding:10px;">Unit Cost</th>
                <th style="padding:10px;">Expected Delivery</th>
                <th style="padding:10px;">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $pending = mysqli_query($conn, "
                SELECT p.purchase_id, p.qty_ordered, p.expected_delivery,
                       s.supplier_name, pr.product_name, pi.unit_cost
                FROM purchase p
                JOIN supplier s ON p.supplier_id = s.supplier_id
                JOIN purchase_item pi ON p.purchase_id = pi.purchase_id
                JOIN product pr ON pi.product_id = pr.product_id
                WHERE p.status = 'pending'
                ORDER BY p.purchase_id DESC
            ");

            if (mysqli_num_rows($pending) == 0) {
                echo "<tr><td colspan='7' style='padding:15px; text-align:center; color:#888;'>No pending orders.</td></tr>";
            } else {
                while ($po = mysqli_fetch_assoc($pending)) {
                    $overdue = ($po['expected_delivery'] < $today);
                    $date_color = $overdue ? '#e74c3c' : '#333';

                    echo "<tr style='border-bottom:1px solid #dee2e6;'>
                            <td style='padding:10px;'>#{$po['purchase_id']}</td>
                            <td style='padding:10px;'>" . htmlspecialchars($po['supplier_name']) . "</td>
                            <td style='padding:10px;'>" . htmlspecialchars($po['product_name']) . "</td>
                            <td style='padding:10px;'>{$po['qty_ordered']}</td>
                            <td style='padding:10px;'>Rs. " . number_format($po['unit_cost'], 2) . "</td>
                            <td style='padding:10px; color:{$date_color};'>" . $po['expected_delivery'] . ($overdue ? ' (overdue)' : '') . "</td>
                            <td style='padding:10px;'>
                                <a href='dashboard.php?page=purchases&receive={$po['purchase_id']}' class='btn' style='background-color:#27ae60; color:white; padding:5px 10px; text-decoration:none; border-radius:4px;'>Receive</a>";
                    if ($user_role === 'admin') {
                        echo "<form method='POST' style='display:inline; margin-left:5px;' onsubmit='return confirm(\"Cancel this order?\");'>
                                <input type='hidden' name='purchase_id' value='{$po['purchase_id']}'>
                                <button type='submit' name='cancel_order' class='btn' style='background-color:#e74c3c; color:white; border:none; padding:5px 10px; cursor:pointer; border-radius:4px;'>Cancel</button>
                              </form>";
                    }
                    echo "  </td>
                          </tr>";
                }
            }
            ?>
        </tbody>
    </table>
</div>

<div class="content-box">
    <h3>Order History</h3>
    <table style="width:100%; border-collapse:collapse; margin-top:10px;">
        <thead>
            <tr style="background:#f8f9fa; border-bottom:2px solid #dee2e6; text-align:left;">
                <th style="padding:10px;">Order #</th>
                <th style="padding:10px;">Supplier</th>
                <th style="padding:10px;">Product</th>
                <th style="padding:10px;">Ordered</th>
                <th style="padding:10px;">Received</th>
                <th style="padding:10px;">Status</th>
                <th style="padding:10px;">Date</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $history = mysqli_query($conn, "
                SELECT p.purchase_id, p.qty_ordered, p.qty_received, p.qty_rejected, 
                       p.status, p.purchase_date, p.qc_status,
                       s.supplier_name, pr.product_name
                FROM purchase p
                JOIN supplier s ON p.supplier_id = s.supplier_id
                JOIN purchase_item pi ON p.purchase_id = pi.purchase_id
                JOIN product pr ON pi.product_id = pr.product_id
                WHERE p.status != 'pending'
                ORDER BY p.purchase_id DESC
                LIMIT 50
            ");

            if (mysqli_num_rows($history) == 0) {
                echo "<tr><td colspan='7' style='padding:15px; text-align:center; color:#888;'>No order history yet.</td></tr>";
            } else {
                while ($h = mysqli_fetch_assoc($history)) {
                    // Status color
                    if ($h['status'] == 'received') {
                        $status_color = 'background:#d4edda; color:#155724;';
                    } elseif ($h['status'] == 'partial') {
                        $status_color = 'background:#fff3cd; color:#856404;';
                    } elseif ($h['status'] == 'cancelled') {
                        $status_color = 'background:#f8d7da; color:#721c24;';
                    } else {
                        $status_color = 'background:#e2e3e5; color:#333;';
                    }

                    echo "<tr style='border-bottom:1px solid #dee2e6;'>
                            <td style='padding:10px;'>#{$h['purchase_id']}</td>
                            <td style='padding:10px;'>" . htmlspecialchars($h['supplier_name']) . "</td>
                            <td style='padding:10px;'>" . htmlspecialchars($h['product_name']) . "</td>
                            <td style='padding:10px;'>{$h['qty_ordered']}</td>
                            <td style='padding:10px;'>" . ($h['qty_received'] > 0 ? $h['qty_received'] - $h['qty_rejected'] . " (rejected: {$h['qty_rejected']})" : "—") . "</td>
                            <td style='padding:10px;'><span style='{$status_color} padding:3px 8px; border-radius:4px; font-weight:bold; font-size:0.85rem;'>" . strtoupper($h['status']) . "</span></td>
                            <td style='padding:10px;'>" . date('Y-m-d', strtotime($h['purchase_date'])) . "</td>
                          </tr>";
                }
            }
            ?>
        </tbody>
    </table>
</div> -->