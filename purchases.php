<?php
$today = date('Y-m-d');
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';

if (isset($_POST['add_purchase'])) {
    $supplier_id = (int)$_POST['supplier_id'];
    $product_id  = (int)$_POST['product_id'];
    $qty         = (int)$_POST['quantity'];
    $cost        = (float)$_POST['unit_cost'];
    $batch_no    = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
    $expiry      = mysqli_real_escape_string($conn, $_POST['expiry_date']);
    $u_id        = $_SESSION['user_id'];
    
    // Check if batch number already exists before attempting insert
    $check_batch = mysqli_query($conn, "SELECT batch_id FROM batch WHERE batch_number = '$batch_no'");
    
    if (mysqli_num_rows($check_batch) > 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24;'>Error: Batch number '<strong>" . htmlspecialchars($batch_no) . "</strong>' already exists! Please use a unique batch number.</div>";
    } elseif ($expiry < $today) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24;'>Error: Expiry date cannot be in the past!</div>";
    } else {
        $today_dt  = new DateTime($today);
        $expiry_dt = new DateTime($expiry);
        $shelf_life_days = $today_dt->diff($expiry_dt)->days;
        $max_daily_sales_limit = 50; 
        
        if ($shelf_life_days > 0) {
            $required_daily_sales = $qty / $shelf_life_days;
            if ($shelf_life_days <= 7 && $qty > ($max_daily_sales_limit * $shelf_life_days)) {
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px;'><strong>High Spoilage Risk Alert:</strong> You are receiving <strong>{$qty} units</strong> with only <strong>{$shelf_life_days} days</strong> until expiry. To avoid waste, you would need to sell <strong>" . ceil($required_daily_sales) . " units/day</strong>. Transaction blocked.</div>";
                exit();
            }
        }
        
        $total = $qty * $cost;
        
        // Start database transaction
        mysqli_begin_transaction($conn);

        try {
            // 1. Insert purchase record
            mysqli_query($conn, "INSERT INTO purchase (supplier_id, user_id, total_amount) VALUES ('$supplier_id', '$u_id', '$total')");
            $purchase_id = mysqli_insert_id($conn);
            
            // 2. Insert purchase_item record
            mysqli_query($conn, "INSERT INTO purchase_item (purchase_id, product_id, quantity, unit_cost) VALUES ('$purchase_id', '$product_id', '$qty', '$cost')");
            $purchase_item_id = mysqli_insert_id($conn);
            
            // 3. Insert batch record
            mysqli_query($conn, "INSERT INTO batch (product_id, purchase_item_id, batch_number, quantity_remaining, expiry_date) VALUES ('$product_id', '$purchase_item_id', '$batch_no', '$qty', '$expiry')");
            
            // 4. Insert purchase_payment record
            mysqli_query($conn, "INSERT INTO purchase_payment (purchase_id, user_id, amount, payment_date) VALUES ('$purchase_id', '$u_id', '$total', NOW())");
            
            // Commit all queries together
            mysqli_commit($conn);
            echo "<div class='alert' style='background-color:#d4edda; color:#155724;'>Stock Purchase Logged Successfully!</div>";

        } catch (mysqli_sql_exception $e) {
            // Rollback changes if any query fails
            mysqli_rollback($conn);
            
            if ($e->getCode() == 1062) { // MySQL Duplicate Entry error code
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24;'>Error: Batch number '<strong>" . htmlspecialchars($batch_no) . "</strong>' already exists!</div>";
            } else {
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24;'>Error logging purchase: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    }
}
?>

<div class="content-box">
    <h3>Log Stock Purchase & New Batch</h3>
    <form method="POST" style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-top:10px;">
        <div>
            <label>Supplier</label>
            <select name="supplier_id" required style="width:100%; padding:8px;">
                <?php
                $sups = mysqli_query($conn, "SELECT * FROM supplier");
                if (mysqli_num_rows($sups) == 0) {
                    mysqli_query($conn, "INSERT INTO supplier (supplier_name) VALUES ('Default Local Vendor')");
                    $sups = mysqli_query($conn, "SELECT * FROM supplier");
                }
                while ($s = mysqli_fetch_assoc($sups)) {
                    echo "<option value='{$s['supplier_id']}'>{$s['supplier_name']}</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Product</label>
            <select name="product_id" required style="width:100%; padding:8px;">
                <?php
                $prods = mysqli_query($conn, "SELECT * FROM product");
                while ($p = mysqli_fetch_assoc($prods)) {
                    echo "<option value='{$p['product_id']}'>{$p['product_name']}</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Batch Code/Number</label>
            <input type="text" name="batch_number" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Quantity Received</label>
            <input type="number" name="quantity" min="1" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Unit Cost (Rs.)</label>
            <input type="number" step="0.01" name="unit_cost" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Expiry Date</label>
            <input type="date" name="expiry_date" min="<?php echo $today; ?>" required style="width:100%; padding:8px;">
        </div>
        <div style="grid-column: span 2;">
            <button type="submit" name="add_purchase" class="btn">Record Stock Intake</button>
        </div>
    </form>
</div>