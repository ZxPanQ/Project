<?php
$today = date('Y-m-d');
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';
$min_margin_percent = 5.00; // 5% minimum profit margin

// Pass product selling prices to JavaScript via JSON
$product_prices = [];
$prods_js = mysqli_query($conn, "SELECT product_id, unit_price FROM product");
while ($row = mysqli_fetch_assoc($prods_js)) {
    $product_prices[$row['product_id']] = floatval($row['unit_price']);
}

if (isset($_POST['add_purchase'])) {
    $supplier_id = (int)$_POST['supplier_id'];
    $product_id  = (int)$_POST['product_id'];
    $qty         = (int)$_POST['quantity'];
    $cost        = (float)$_POST['unit_cost'];
    $batch_no    = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
    $expiry      = mysqli_real_escape_string($conn, $_POST['expiry_date']);
    $u_id        = $_SESSION['user_id'];
    
    // Fetch product details (unit price) to calculate profit margin
    $prod_res  = mysqli_query($conn, "SELECT product_name, unit_price FROM product WHERE product_id = '$product_id'");
    $prod_data = mysqli_fetch_assoc($prod_res);
    $unit_price = floatval($prod_data['unit_price'] ?? 0);

    // Calculate required minimum selling price for the target profit margin
    $min_required_price = $cost * (1 + ($min_margin_percent / 100));
    $is_low_margin = ($unit_price < $min_required_price);

    // Check if batch number already exists
    $check_batch = mysqli_query($conn, "SELECT batch_id FROM batch WHERE batch_number = '$batch_no'");
    
    if (mysqli_num_rows($check_batch) > 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Batch number '<strong>" . htmlspecialchars($batch_no) . "</strong>' already exists! Please use a unique batch number.</div>";
    } elseif ($expiry < $today) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Expiry date cannot be in the past!</div>";
    } elseif ($is_low_margin && $user_role !== 'admin') {
        // Block non-admin users completely
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'><strong>Margin Error:</strong> The unit cost of Rs. " . number_format($cost, 2) . " with a " . $min_margin_percent . "% margin requires a selling price of at least Rs. " . number_format($min_required_price, 2) . ". Current selling price is Rs. " . number_format($unit_price, 2) . ". Transaction blocked.</div>";
    } else {
        $today_dt  = new DateTime($today);
        $expiry_dt = new DateTime($expiry);
        $shelf_life_days = $today_dt->diff($expiry_dt)->days;
        $max_daily_sales_limit = 50; 
        
        if ($shelf_life_days > 0) {
            $required_daily_sales = $qty / $shelf_life_days;
            if ($shelf_life_days <= 7 && $qty > ($max_daily_sales_limit * $shelf_life_days)) {
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'><strong>High Spoilage Risk Alert:</strong> You are receiving <strong>{$qty} units</strong> with only <strong>{$shelf_life_days} days</strong> until expiry. To avoid waste, you would need to sell <strong>" . ceil($required_daily_sales) . " units/day</strong>. Transaction blocked.</div>";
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
            echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Stock Purchase Logged Successfully!</div>";

        } catch (mysqli_sql_exception $e) {
            // Rollback changes if any query fails
            mysqli_rollback($conn);
            
            if ($e->getCode() == 1062) { // MySQL Duplicate Entry error code
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Batch number '<strong>" . htmlspecialchars($batch_no) . "</strong>' already exists!</div>";
            } else {
                echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error logging purchase: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    }
}
?>

<div class="content-box">
    <h3>Log Stock Purchase & New Batch</h3>
    <form id="purchaseForm" method="POST" style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-top:10px;" onsubmit="return validatePurchase();">
        <div>
            <label>Supplier</label>
            <select name="supplier_id" required style="width:100%; padding:8px;">
                <option value="" disabled selected>Select Supplier</option>
                <?php
                $sups = mysqli_query($conn, "SELECT * FROM supplier");
                if (mysqli_num_rows($sups) == 0) {
                    mysqli_query($conn, "INSERT INTO supplier (supplier_name) VALUES ('Default Local Vendor')");
                    $sups = mysqli_query($conn, "SELECT * FROM supplier");
                }
                while ($s = mysqli_fetch_assoc($sups)) {
                    echo "<option value='{$s['supplier_id']}'>" . htmlspecialchars($s['supplier_name']) . "</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Product</label>
            <select name="product_id" id="product_id" required style="width:100%; padding:8px;">
                <option value="" disabled selected>Select Product</option>
                <?php
                $prods = mysqli_query($conn, "
                    SELECT p.product_id, p.product_name, p.unit_price, COALESCE(SUM(b.quantity_remaining), 0) AS qty_left
                    FROM product p
                    LEFT JOIN batch b ON p.product_id = b.product_id AND b.quantity_remaining > 0
                    GROUP BY p.product_id
                ");
                while ($p = mysqli_fetch_assoc($prods)) {
                    echo "<option value='{$p['product_id']}'>" . htmlspecialchars($p['product_name']) . " (Selling: Rs. " . number_format($p['unit_price'], 2) . " | In Stock: {$p['qty_left']})</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Batch Code/Number</label>
            <input type="text" name="batch_number" placeholder="e.g. BATCH-2026-001" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Quantity Received</label>
            <input type="number" name="quantity" min="1" placeholder="e.g. 100" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Unit Cost (Rs.)</label>
            <input type="number" step="0.01" name="unit_cost" id="unit_cost" placeholder="e.g. 150.00" required style="width:100%; padding:8px;">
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

<script>
const productPrices = <?php echo json_encode($product_prices); ?>;
const minMarginPercent = <?php echo $min_margin_percent; ?>;
const userRole = <?php echo json_encode($user_role); ?>;

function validatePurchase() {
    const productId = document.getElementById('product_id').value;
    const unitCost = parseFloat(document.getElementById('unit_cost').value) || 0;
    
    if (productId && productPrices[productId] !== undefined) {
        const currentSellingPrice = productPrices[productId];
        const minRequiredPrice = unitCost * (1 + (minMarginPercent / 100));
        
        if (currentSellingPrice < minRequiredPrice) {
            if (userRole === 'admin') {
                const confirmed = confirm(
                    "⚠️ WARNING: POTENTIAL LOSS DETECTED!\n\n" +
                    "• Unit Cost: Rs. " + unitCost.toFixed(2) + "\n" +
                    "• Current Selling Price: Rs. " + currentSellingPrice.toFixed(2) + "\n" +
                    "• Minimum Target Price (" + minMarginPercent + "% margin): Rs. " + minRequiredPrice.toFixed(2) + "\n\n" +
                    "Selling at this cost will result in a margin deficit or loss.\n\n" +
                    "Do you want to confirm and proceed anyway?"
                );
                return confirmed; // Returns true if OK, false if Cancel
            }
        }
    }
    return true;
}
</script>