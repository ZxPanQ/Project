<?php
$today = date('Y-m-d');
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';
$min_margin_percent = 5.00; // 5% minimum profit margin

// Look up the LAST batch number used for each product
$last_batches = [];
$lb_q = mysqli_query($conn, "
    SELECT b1.product_id, b1.batch_number
    FROM batch b1
    INNER JOIN (
        SELECT product_id, MAX(batch_id) AS max_id
        FROM batch
        GROUP BY product_id
    ) b2 ON b1.product_id = b2.product_id AND b1.batch_id = b2.max_id
");
while ($lb = mysqli_fetch_assoc($lb_q)) {
    $last_batches[$lb['product_id']] = $lb['batch_number'];
}

// Pass product selling prices to JavaScript via JSON
$product_prices = [];
$prods_js = mysqli_query($conn, "SELECT product_id, unit_price FROM product");
while ($row = mysqli_fetch_assoc($prods_js)) {
    $product_prices[$row['product_id']] = floatval($row['unit_price']);
}

// Retain form input values across submissions
$form_supplier_id = isset($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : 0;
$form_product_id  = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$form_quantity    = isset($_POST['quantity']) ? htmlspecialchars($_POST['quantity']) : '';
$form_unit_cost   = isset($_POST['unit_cost']) ? htmlspecialchars($_POST['unit_cost']) : '';
$form_expiry      = isset($_POST['expiry_date']) ? htmlspecialchars($_POST['expiry_date']) : '';
$form_batch_no    = isset($_POST['batch_number']) ? htmlspecialchars(trim($_POST['batch_number'])) : '';

// If a product was already selected, default the batch to that product's last used batch
if ($form_batch_no === '' && $form_product_id > 0 && isset($last_batches[$form_product_id])) {
    $form_batch_no = $last_batches[$form_product_id];
}

if (isset($_POST['add_purchase'])) {
    $supplier_id       = (int)$_POST['supplier_id'];
    $product_id        = (int)$_POST['product_id'];
    $qty               = (int)$_POST['quantity'];
    $cost              = (float)$_POST['unit_cost'];
    $expiry            = mysqli_real_escape_string($conn, $_POST['expiry_date']);
    $u_id              = $_SESSION['user_id'];
    $spoilage_override = isset($_POST['spoilage_override']) ? true : false;

    // Batch number: admin can supply one, staff always uses the product's existing batch
    if ($user_role === 'admin') {
        $batch_no = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
    } else {
        // For staff, force the last batch used for this product
        if (isset($last_batches[$product_id])) {
            $batch_no = mysqli_real_escape_string($conn, $last_batches[$product_id]);
        } else {
            $batch_no = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
        }
    }

    // Fetch product details (unit price) to calculate profit margin
    $prod_res  = mysqli_query($conn, "SELECT product_name, unit_price FROM product WHERE product_id = '$product_id'");
    $prod_data = mysqli_fetch_assoc($prod_res);
    $unit_price = floatval($prod_data['unit_price'] ?? 0);

    // Calculate required minimum selling price for target margin
    $min_required_price = $cost * (1 + ($min_margin_percent / 100));
    $is_low_margin = ($unit_price < $min_required_price);

    // Calculate Days Until Expiry
    $today_dt = new DateTime($today);
    $expiry_dt = new DateTime($expiry);
    $days_to_expiry = max(1, $today_dt->diff($expiry_dt)->days);

    if ($batch_no === '') {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Batch number is required.</div>";
    } elseif ($expiry < $today) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Expiry date cannot be in the past!</div>";
    } elseif ($is_low_margin && $user_role !== 'admin') {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'><strong>Margin Error:</strong> The unit cost of Rs. " . number_format($cost, 2) . " with a " . $min_margin_percent . "% margin requires a selling price of at least Rs. " . number_format($min_required_price, 2) . ". Current selling price is Rs. " . number_format($unit_price, 2) . ". Transaction blocked.</div>";
    } else {
        // --- DYNAMIC SPOILAGE & CAPACITY CALCULATION ---

        $sales_q = mysqli_query($conn, "
            SELECT COALESCE(SUM(si.quantity), 0) AS total_sold 
            FROM sales_item si 
            JOIN sales s ON si.sales_id = s.sales_id 
            WHERE si.product_id = '$product_id' 
            AND s.sales_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $sales_data = mysqli_fetch_assoc($sales_q);
        $total_sold_30 = (int)($sales_data['total_sold'] ?? 0);
        $avg_daily_sales = $total_sold_30 / 30;

        $stock_q = mysqli_query($conn, "
            SELECT COALESCE(SUM(quantity_remaining), 0) AS current_stock 
            FROM batch 
            WHERE product_id = '$product_id' 
            AND quantity_remaining > 0 
            AND expiry_date >= '$today'
        ");
        $stock_data = mysqli_fetch_assoc($stock_q);
        $current_stock = (int)($stock_data['current_stock'] ?? 0);

        $expected_demand = $avg_daily_sales * $days_to_expiry;
        $raw_capacity    = $expected_demand - $current_stock;

        $surplus_stock    = ($raw_capacity < 0) ? abs($raw_capacity) : 0;
        $sellable_capacity = max(0, $raw_capacity);
        $tier2_limit       = $sellable_capacity * 1.5;

        $has_no_history           = ($total_sold_30 == 0);
        $is_severe_overpurchase   = (!$has_no_history && $qty > $tier2_limit);
        $is_moderate_overpurchase = (!$has_no_history && ($qty > $sellable_capacity || $surplus_stock > 0));

        if ($is_severe_overpurchase && $user_role !== 'admin') {
            $surplus_alert = ($surplus_stock > 0) 
                ? "<br>⚠️ <strong>Existing Surplus:</strong> Unexpired stock already exceeds projected demand by <strong>" . ceil($surplus_stock) . " units</strong>."
                : "";

            echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:15px; margin-bottom:15px; border-radius:4px;'>
                <strong>Critical Spoilage Block:</strong> Based on 30-day sales velocity (~" . number_format($avg_daily_sales, 1) . " sold/day), maximum projected demand before expiry ({$days_to_expiry} days) is <strong>" . ceil($expected_demand) . " units</strong> against {$current_stock} units currently in stock.{$surplus_alert}<br>Purchasing {$qty} units is severely over capacity. Admin permission required.
            </div>";
        } elseif (($is_moderate_overpurchase || $has_no_history) && !$spoilage_override) {
            $title = $has_no_history ? "No Sales History Warning" : "High Spoilage Risk Warning";

            if ($has_no_history) {
                $message = "This product has 0 sales in the last 30 days. Purchasing <strong>{$qty} units</strong> expiring in {$days_to_expiry} days carries high unsold risk.";
            } elseif ($surplus_stock > 0) {
                $message = "⚠️ <strong>Existing stock already exceeds estimated demand by " . ceil($surplus_stock) . " units!</strong><br>Projected demand before expiry ({$days_to_expiry} days) is <strong>" . ceil($expected_demand) . " units</strong>, but you already have <strong>{$current_stock} units</strong> in stock. Additional purchase of <strong>{$qty} units</strong> is not recommended.";
            } else {
                $message = "Average sales speed is <strong>" . number_format($avg_daily_sales, 1) . " units/day</strong>. Expected demand before expiry ({$days_to_expiry} days) is <strong>" . ceil($expected_demand) . " units</strong>. With {$current_stock} units in stock, maximum safe capacity is <strong>" . ceil($sellable_capacity) . " units</strong>. Purchasing <strong>{$qty} units</strong> may cause excess stock to expire.";
            }

            echo "
            <div class='alert' style='background-color:#fff3cd; color:#856404; padding:15px; margin-bottom:15px; border:1px solid #ffeeba; border-radius:4px;'>
                <h4 style='margin:0 0 8px 0;'>{$title}</h4>
                <p style='margin:0 0 10px 0;'>{$message}</p>
                <form method='POST' style='margin:0;'>
                    <input type='hidden' name='supplier_id' value='{$supplier_id}'>
                    <input type='hidden' name='product_id' value='{$product_id}'>
                    <input type='hidden' name='quantity' value='{$qty}'>
                    <input type='hidden' name='unit_cost' value='{$cost}'>
                    <input type='hidden' name='batch_number' value='" . htmlspecialchars($batch_no) . "'>
                    <input type='hidden' name='expiry_date' value='{$expiry}'>
                    <input type='hidden' name='spoilage_override' value='1'>
                    <label style='display:flex; align-items:center; gap:8px; margin-bottom:10px; cursor:pointer;'>
                        <input type='checkbox' required style='width:auto;'>
                        <span>I understand the spoilage risk and confirm this purchase.</span>
                    </label>
                    <button type='submit' name='add_purchase' class='btn' style='background-color:#d39e00; color:#fff;'>Confirm & Record Intake</button>
                </form>
            </div>";
        } else {
            $total = $qty * $cost;
            mysqli_begin_transaction($conn);

            try {
                mysqli_query($conn, "INSERT INTO purchase (supplier_id, user_id, total_amount) VALUES ('$supplier_id', '$u_id', '$total')");
                $purchase_id = mysqli_insert_id($conn);

                mysqli_query($conn, "INSERT INTO purchase_item (purchase_id, product_id, quantity, unit_cost) VALUES ('$purchase_id', '$product_id', '$qty', '$cost')");
                $purchase_item_id = mysqli_insert_id($conn);

                // Check if this batch already exists for this product
                $existing_batch = mysqli_query($conn, "SELECT batch_id, quantity_remaining FROM batch WHERE batch_number = '$batch_no' AND product_id = '$product_id'");
                
                if (mysqli_num_rows($existing_batch) > 0) {
                    // Restock: add quantity to existing batch
                    $eb = mysqli_fetch_assoc($existing_batch);
                    $new_qty = $eb['quantity_remaining'] + $qty;
                    mysqli_query($conn, "UPDATE batch SET quantity_remaining = '$new_qty' WHERE batch_id = '{$eb['batch_id']}'");
                } else {
                    // New batch for this product (batch number can be duplicated for different products)
                    mysqli_query($conn, "INSERT INTO batch (product_id, purchase_item_id, batch_number, quantity_remaining, expiry_date) VALUES ('$product_id', '$purchase_item_id', '$batch_no', '$qty', '$expiry')");
                }

                mysqli_query($conn, "INSERT INTO purchase_payment (purchase_id, user_id, amount, payment_date) VALUES ('$purchase_id', '$u_id', '$total', NOW())");

                mysqli_commit($conn);
                echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Stock Purchase Logged Successfully! Batch: <strong>" . htmlspecialchars($batch_no) . "</strong></div>";

                $form_supplier_id = 0;
                $form_product_id  = 0;
                $form_quantity    = '';
                $form_unit_cost   = '';
                $form_expiry      = '';
                $form_batch_no    = '';

            } catch (mysqli_sql_exception $e) {
                mysqli_rollback($conn);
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
                <option value="" disabled <?php echo ($form_supplier_id === 0) ? 'selected' : ''; ?>>Select Supplier</option>
                <?php
                $sups = mysqli_query($conn, "SELECT * FROM supplier");
                if (mysqli_num_rows($sups) == 0) {
                    mysqli_query($conn, "INSERT INTO supplier (supplier_name) VALUES ('Default Local Vendor')");
                    $sups = mysqli_query($conn, "SELECT * FROM supplier");
                }
                while ($s = mysqli_fetch_assoc($sups)) {
                    $selected = ($form_supplier_id == $s['supplier_id']) ? 'selected' : '';
                    echo "<option value='{$s['supplier_id']}' {$selected}>" . htmlspecialchars($s['supplier_name']) . "</option>";
                }
                ?>
            </select>
        </div>
        <div>
            <label>Product</label>
            <select name="product_id" id="product_id" required style="width:100%; padding:8px;">
                <option value="" disabled <?php echo ($form_product_id === 0) ? 'selected' : ''; ?>>Select Product</option>
                <?php
                $prods = mysqli_query($conn, "
                    SELECT p.product_id, p.product_name, p.unit_price, COALESCE(SUM(b.quantity_remaining), 0) AS qty_left
                    FROM product p
                    LEFT JOIN batch b ON p.product_id = b.product_id AND b.quantity_remaining > 0
                    GROUP BY p.product_id
                ");
                while ($p = mysqli_fetch_assoc($prods)) {
                    $selected = ($form_product_id == $p['product_id']) ? 'selected' : '';
                    echo "<option value='{$p['product_id']}' {$selected}>" . htmlspecialchars($p['product_name']) . " (Selling: Rs. " . number_format($p['unit_price'], 2) . " | In Stock: {$p['qty_left']})</option>";
                }
                ?>
            </select>
        </div>

        <div>
            <label>Batch Number <?php echo ($user_role !== 'admin') ? '(locked)' : ''; ?></label>
            <input type="text" name="batch_number" id="batch_number"
                   value="<?php echo htmlspecialchars($form_batch_no); ?>"
                   <?php echo ($user_role !== 'admin') ? 'readonly' : ''; ?>
                   required
                   placeholder="Select a product first"
                   style="width:100%; padding:8px; <?php echo ($user_role !== 'admin') ? 'background:#eee; cursor:not-allowed;' : ''; ?>">
        </div>

        <div>
            <label>Quantity Received</label>
            <input type="number" name="quantity" min="1" value="<?php echo $form_quantity; ?>" placeholder="e.g. 100" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Unit Cost (Rs.)</label>
            <input type="number" step="0.01" name="unit_cost" id="unit_cost" value="<?php echo $form_unit_cost; ?>" placeholder="e.g. 150.00" required style="width:100%; padding:8px;">
        </div>
        <div>
            <label>Expiry Date</label>
            <input type="date" name="expiry_date" min="<?php echo $today; ?>" value="<?php echo $form_expiry; ?>" required style="width:100%; padding:8px;">
        </div>
        <div style="grid-column: span 2;">
            <button type="submit" name="add_purchase" class="btn">Record Stock Intake</button>
        </div>
    </form>
</div>

<script>
const productPrices = <?php echo json_encode($product_prices); ?>;
const lastBatches   = <?php echo json_encode($last_batches); ?>;
const minMarginPercent = <?php echo $min_margin_percent; ?>;
const userRole = <?php echo json_encode($user_role); ?>;

// When product changes, pre-fill batch number with that product's last used batch
document.getElementById('product_id').addEventListener('change', function() {
    const pid = this.value;
    const batchField = document.getElementById('batch_number');
    if (lastBatches[pid]) {
        batchField.value = lastBatches[pid];
    } else {
        batchField.value = '';
    }
});

function validatePurchase() {
    const productId = document.getElementById('product_id').value;
    const unitCost = parseFloat(document.getElementById('unit_cost').value) || 0;

    if (productId && productPrices[productId] !== undefined) {
        const currentSellingPrice = productPrices[productId];
        const minRequiredPrice = unitCost * (1 + (minMarginPercent / 100));

        if (currentSellingPrice < minRequiredPrice) {
            if (userRole === 'admin') {
                const confirmed = confirm(
                    "WARNING: POTENTIAL LOSS DETECTED!\n\n" +
                    "• Unit Cost: Rs. " + unitCost.toFixed(2) + "\n" +
                    "• Current Selling Price: Rs. " + currentSellingPrice.toFixed(2) + "\n" +
                    "• Minimum Target Price (" + minMarginPercent + "% margin): Rs. " + minRequiredPrice.toFixed(2) + "\n\n" +
                    "Selling at this cost will result in a margin deficit or loss.\n\n" +
                    "Do you want to confirm and proceed anyway?"
                );
                return confirmed;
            }
        }
    }
    return true;
}
</script>