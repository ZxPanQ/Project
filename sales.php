<?php
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';

if (!in_array($user_role, ['admin', 'staff'], true)) {
    echo "<div class='content-box' style='color:#721c24; background:#f8d7da;'>
            <h3>Access Denied</h3><p>Only Admin and Staff can access Sales.</p>
          </div>";
    return;
}

$success_msg = '';
$error_msgs  = [];
$is_admin    = ($user_role === 'admin');

// Active customers
$customers = mysqli_query($conn, "SELECT * FROM customer WHERE is_active = 1 ORDER BY business_name");

// ============================================================
// PROCESS SALE
// ============================================================
if (isset($_POST['process_sale']) && !empty($_POST['product_id']) && is_array($_POST['product_id'])) {
    $u_id             = (int)$_SESSION['user_id'];
    $customer_id      = (int)$_POST['customer_id'];
    $payment_type     = $_POST['payment_type'] ?? 'paid';
    $due_date         = mysqli_real_escape_string($conn, $_POST['due_date'] ?? '');
    $delivery_address = mysqli_real_escape_string($conn, trim($_POST['delivery_address'] ?? ''));
    $admin_bypass     = ($is_admin && isset($_POST['admin_bypass']));

    if ($customer_id <= 0) {
        $error_msgs[] = "Please select a customer.";
    }

    // Walk-in Customer (ID 1) cannot use credit
    if ($payment_type === 'credit' && $customer_id === 1) {
        $error_msgs[] = "Credit is not allowed for Walk-in Customer.";
    }

    $product_ids = $_POST['product_id'];
    $quantities  = $_POST['quantity'] ?? [];

    $grand_subtotal = 0;
    $sale_items     = [];

    foreach ($product_ids as $i => $pid) {
        $product_id = (int)$pid;
        $req_qty    = (int)($quantities[$i] ?? 0);
        if ($product_id == 0 || $req_qty < 1) continue;

        $p_q = mysqli_query($conn,
            "SELECT p.*, COALESCE(SUM(GREATEST(0, b.quantity_remaining - b.reserved_qty)), 0) AS available
             FROM product p
             LEFT JOIN batch b ON p.product_id = b.product_id
                AND b.status = 'available'
                AND b.quantity_remaining > b.reserved_qty
             WHERE p.product_id = '$product_id'
             GROUP BY p.product_id");
        $product = mysqli_fetch_assoc($p_q);

        if (!$product) {
            $error_msgs[] = "Invalid product selected.";
            continue;
        }

        $min_qty = (int)$product['min_order_qty'];
        if ($req_qty < $min_qty) {
            $error_msgs[] = "Minimum order quantity for <strong>" . htmlspecialchars($product['product_name']) . "</strong> is {$min_qty}. You entered {$req_qty}.";
            continue;
        }

        if ((int)$product['available'] < $req_qty) {
            $error_msgs[] = "Not enough available stock for <strong>" . htmlspecialchars($product['product_name']) . "</strong>. Requested: {$req_qty}, Available: {$product['available']}.";
            continue;
        }

        $price = ((float)$product['wholesale_price'] > 0) ? (float)$product['wholesale_price'] : (float)$product['unit_price'];
        $subtotal = $price * $req_qty;
        $grand_subtotal += $subtotal;

        $sale_items[] = [
            'product_id' => $product_id,
            'req_qty'    => $req_qty,
            'unit_price' => $price
        ];
    }

    $tax_rate   = 13.00;
    $tax_amount = $grand_subtotal * ($tax_rate / 100);
    $grand_total = $grand_subtotal + $tax_amount;

    if ($payment_type === 'credit' && empty($error_msgs) && $customer_id !== 1) {
        if (empty($due_date)) {
            $error_msgs[] = "Due date is required for credit sales.";
        } else {
            $customer = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM customer WHERE customer_id = '$customer_id'"));
            $outstanding = (float)mysqli_fetch_assoc(mysqli_query($conn,
                "SELECT COALESCE(SUM(total_amount - amount_paid), 0) AS o
                 FROM sales WHERE customer_id = '$customer_id' AND payment_status != 'paid'"))['o'];
            $available_credit = (float)$customer['credit_limit'] - $outstanding;
            if ($grand_total > $available_credit) {
                $error_msgs[] = "Credit limit exceeded for <strong>" . htmlspecialchars($customer['business_name']) . "</strong>. Available credit: Rs. " . number_format($available_credit, 2) . ", Required: Rs. " . number_format($grand_total, 2);
            }
        }
    }

    // ============================================================
    // CREATE SALE
    // ============================================================
    if (empty($error_msgs) && !empty($sale_items)) {
        $date_prefix = 'INV-' . date('Ymd') . '-';
        $c_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM sales WHERE invoice_number LIKE '{$date_prefix}%'"));
        $invoice_number = $date_prefix . str_pad(((int)$c_row['c'] + 1), 4, '0', STR_PAD_LEFT);

        $amount_paid    = ($payment_type === 'paid') ? $grand_total : 0;
        $payment_status = ($payment_type === 'paid') ? 'paid' : 'unpaid';
        $due_date_sql   = ($payment_type === 'credit' && $due_date !== '') ? "'$due_date'" : "NULL";

        $initial_status     = $admin_bypass ? 'delivered' : 'pending';
        $delivery_date_sql  = $admin_bypass ? 'NOW()' : 'NULL';

        mysqli_begin_transaction($conn);
        try {
            $sql = "INSERT INTO sales
                    (invoice_number, customer_id, user_id, subtotal, tax_rate, tax_amount,
                     total_amount, amount_paid, payment_status, due_date,
                     delivery_status, delivery_date, delivery_address)
                    VALUES
                    ('$invoice_number', '$customer_id', '$u_id', '$grand_subtotal', '$tax_rate', '$tax_amount',
                     '$grand_total', '$amount_paid', '$payment_status', $due_date_sql,
                     '$initial_status', $delivery_date_sql, '$delivery_address')";
            if (!mysqli_query($conn, $sql)) throw new Exception(mysqli_error($conn));
            $sales_id = mysqli_insert_id($conn);

            foreach ($sale_items as $item) {
                $p_id       = (int)$item['product_id'];
                $q          = (int)$item['req_qty'];
                $unit_price = (float)$item['unit_price'];
                $sub        = $q * $unit_price;

                if ($admin_bypass) {
                    // Deduct immediately FIFO
                    $rem = $q;
                    $b_q = mysqli_query($conn,
                        "SELECT * FROM batch
                         WHERE product_id = $p_id AND status = 'available'
                           AND quantity_remaining > reserved_qty
                         ORDER BY expiry_date ASC, batch_id ASC");
                    while ($batch = mysqli_fetch_assoc($b_q)) {
                        if ($rem <= 0) break;
                        $avail = (int)$batch['quantity_remaining'] - (int)$batch['reserved_qty'];
                        if ($avail <= 0) continue;
                        $deduct = min($rem, $avail);
                        $new_qty = (int)$batch['quantity_remaining'] - $deduct;
                        mysqli_query($conn, "UPDATE batch SET quantity_remaining = $new_qty WHERE batch_id = {$batch['batch_id']}");
                        mysqli_query($conn,
                            "INSERT INTO sales_item (sales_id, product_id, batch_id, quantity, unit_price, subtotal)
                             VALUES ($sales_id, $p_id, {$batch['batch_id']}, $deduct, $unit_price, " . ($deduct * $unit_price) . ")");
                        $rem -= $deduct;
                    }
                    if ($rem > 0) throw new Exception("Not enough stock for product ID $p_id.");
                } else {
                    // Pending sale: leave batch_id NULL until Admin fulfills in My Tasks
                    mysqli_query($conn,
                        "INSERT INTO sales_item (sales_id, product_id, batch_id, quantity, unit_price, subtotal)
                         VALUES ($sales_id, $p_id, NULL, $q, $unit_price, $sub)");
                }
            }

            if ($payment_type === 'paid') {
                mysqli_query($conn,
                    "INSERT INTO sales_payment (sales_id, user_id, amount, payment_method, payment_date)
                     VALUES ($sales_id, $u_id, '$grand_total', 'cash', NOW())");
            }

            mysqli_commit($conn);

            $success_msg = "Invoice <strong>$invoice_number</strong> generated! Total: Rs. " . number_format($grand_total, 2);
            if (!$admin_bypass) {
                $success_msg .= "<br><small>Sent to <strong>My Tasks</strong> for Admin Fulfiller / Dispatcher / Delivery Confirm.</small>";
            } else {
                $success_msg .= "<br><small>Admin bypass: stock deducted immediately, marked delivered.</small>";
            }
            $success_msg .= "<br><br><a href='invoice.php?id=$sales_id' target='_blank' class='btn' style='background:#8e44ad;'>View &amp; Print Invoice</a>";
            $_POST = array();
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_msgs[] = "Database error: " . htmlspecialchars($e->getMessage());
        }
    }
}
?>

<div class="content-box">
    <h3>Create Wholesale Invoice</h3>

    <?php if (!empty($success_msg)): ?>
        <div class="alert" style="background:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;">
            <?php echo $success_msg; ?>
        </div>
    <?php endif; ?>

    <?php foreach ($error_msgs as $err): ?>
        <div class="alert" style="padding:10px; margin-bottom:15px; border-radius:4px;">
            <?php echo $err; ?>
        </div>
    <?php endforeach; ?>

    <form method="POST" action="dashboard.php?page=sales" id="posForm">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-bottom:15px;">
            <div>
                <label style="font-weight:bold; display:block; margin-bottom:5px;">Customer</label>
                <select name="customer_id" id="customer_id" required onchange="handleCustomerChange()" style="width:100%; padding:8px;">
                    <option value="">Select Customer</option>
                    <?php
                    mysqli_data_seek($customers, 0);
                    while ($c = mysqli_fetch_assoc($customers)) {
                        $sel = (isset($_POST['customer_id']) && (int)$_POST['customer_id'] === (int)$c['customer_id']) ? 'selected' : '';
                        echo "<option value='{$c['customer_id']}' $sel>" . htmlspecialchars($c['business_name']) . "</option>";
                    }
                    ?>
                </select>
            </div>
            <div>
                <label style="font-weight:bold; display:block; margin-bottom:5px;">Payment Type</label>
                <select name="payment_type" id="payment_type" required onchange="toggleDueDate()" style="width:100%; padding:8px;">
                    <option value="paid">Paid Now</option>
                    <option value="credit" id="credit_option">Credit</option>
                </select>
            </div>
            <div id="due_date_div" style="display:none; grid-column:span 2;">
                <label style="font-weight:bold; display:block; margin-bottom:5px;">Due Date</label>
                <input type="date" name="due_date" id="due_date" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" style="width:100%; padding:8px;">
            </div>
            <div style="grid-column:span 2;">
                <label style="font-weight:bold; display:block; margin-bottom:5px;">Delivery Address</label>
                <textarea name="delivery_address" rows="2" placeholder="Where should the goods be delivered?" style="width:100%; padding:8px; box-sizing:border-box;"></textarea>
            </div>
            <?php if ($is_admin): ?>
            <div style="grid-column:span 2; background:#fff3cd; padding:10px; border-radius:4px; border:1px solid #ffeeba;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;">
                    <input type="checkbox" name="admin_bypass" value="1" style="width:auto;">
                    <span><strong>Admin bypass:</strong> Complete sale immediately (skip My Tasks Fulfiller / Dispatcher / Delivery Confirm and deduct stock now).</span>
                </label>
            </div>
            <?php endif; ?>
        </div>

        <table id="itemsTable" style="width:100%; border-collapse:collapse; margin-bottom:10px;">
            <thead>
                <tr style="background:#f8f9fa; border-bottom:2px solid #dee2e6;">
                    <th style="text-align:left; padding:10px;">Product</th>
                    <th style="text-align:left; padding:10px; width:120px;">Qty</th>
                    <th style="text-align:left; padding:10px; width:120px;">Price (Rs.)</th>
                    <th style="text-align:left; padding:10px; width:120px;">Subtotal</th>
                    <th style="padding:10px; width:50px;"></th>
                </tr>
            </thead>
            <tbody id="itemsBody"></tbody>
        </table>

        <button type="button" onclick="addRow()" class="btn" style="background:#3498db; margin-bottom:15px;">+ Add Item</button>

        <div style="background:#f8f9fa; padding:15px; border-radius:4px; border:1px solid #ddd; margin-bottom:15px; max-width:400px;">
            <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                <span>Subtotal:</span><span>Rs. <span id="lbl_subtotal">0.00</span></span>
            </div>
            <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                <span>VAT (13%):</span><span>Rs. <span id="lbl_tax">0.00</span></span>
            </div>
            <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:1.2rem; border-top:1px solid #ccc; padding-top:5px;">
                <span>Grand Total:</span><span>Rs. <span id="lbl_grand_total">0.00</span></span>
            </div>
        </div>

        <button type="submit" name="process_sale" class="btn" style="background-color:#2ecc71; padding:10px 15px; color:white; font-weight:bold;">
            Generate Invoice
        </button>
    </form>
</div>

<script>
var products = [
    <?php
    $prod_list = [];
    $avail_p = mysqli_query($conn,
        "SELECT p.*, COALESCE(SUM(GREATEST(0, b.quantity_remaining - b.reserved_qty)), 0) AS total_stock
         FROM product p
         JOIN batch b ON p.product_id = b.product_id
         WHERE b.status = 'available' AND b.quantity_remaining > b.reserved_qty
         GROUP BY p.product_id
         HAVING total_stock > 0");
    while ($p = mysqli_fetch_assoc($avail_p)) {
        $price = ((float)$p['wholesale_price'] > 0) ? (float)$p['wholesale_price'] : (float)$p['unit_price'];
        $prod_list[] = json_encode([
            'id'      => (int)$p['product_id'],
            'name'    => htmlspecialchars($p['product_name']),
            'price'   => $price,
            'stock'   => (int)$p['total_stock'],
            'min_qty' => (int)$p['min_order_qty']
        ]);
    }
    echo implode(',', $prod_list);
    ?>
];

function addRow() {
    var tbody = document.getElementById('itemsBody');
    var newRow = document.createElement('tr');
    newRow.className = 'item-row';

    var optionsHtml = '<option value="">Select Product</option>';
    products.forEach(function(p) {
        optionsHtml += `<option value="${p.id}" data-price="${p.price}" data-stock="${p.stock}" data-min="${p.min_qty}">${p.name} (Stock: ${p.stock}) - Rs.${p.price}</option>`;
    });

    newRow.innerHTML = `
        <td style="padding:10px; border-bottom:1px solid #eee;">
            <select name="product_id[]" required onchange="recalcTotal()" style="width:100%; padding:8px;">
                ${optionsHtml}
            </select>
        </td>
        <td style="padding:10px; border-bottom:1px solid #eee;">
            <input type="number" name="quantity[]" min="1" value="1" required oninput="recalcTotal()" style="width:100%; padding:8px;">
            <div class="min-qty-note" style="font-size:0.75rem; color:#e67e22; display:none;"></div>
        </td>
        <td style="padding:10px; border-bottom:1px solid #eee;">
            <input type="text" readonly value="0.00" class="row-price" style="width:100%; padding:8px; background:#eee;">
        </td>
        <td style="padding:10px; border-bottom:1px solid #eee;">
            <input type="text" readonly value="0.00" class="row-subtotal" style="width:100%; padding:8px; background:#eee;">
        </td>
        <td style="padding:10px; border-bottom:1px solid #eee; text-align:center;">
            <button type="button" onclick="removeRow(this)" class="btn" style="background:#e74c3c; color:white; border:none; padding:5px 10px; cursor:pointer;">✕</button>
        </td>
    `;
    tbody.appendChild(newRow);
}

function removeRow(btn) {
    var rows = document.querySelectorAll('.item-row');
    if (rows.length > 1) {
        btn.closest('tr').remove();
        recalcTotal();
    }
}

function handleCustomerChange() {
    var cid       = parseInt(document.getElementById('customer_id').value) || 0;
    var creditOpt = document.getElementById('credit_option');
    var payType   = document.getElementById('payment_type');

    if (cid === 1) {
        creditOpt.disabled = true;
        payType.value = 'paid';
    } else {
        creditOpt.disabled = false;
    }
    toggleDueDate();
}

function toggleDueDate() {
    var type = document.getElementById('payment_type').value;
    var cid  = parseInt(document.getElementById('customer_id').value) || 0;
    var show = (type === 'credit' && cid !== 1);
    document.getElementById('due_date_div').style.display = show ? 'block' : 'none';
    document.getElementById('due_date').required = show;
}

function recalcTotal() {
    var grand_subtotal = 0;
    document.querySelectorAll('.item-row').forEach(function(row) {
        var sel        = row.querySelector('select');
        var qtyInput   = row.querySelector('input[name="quantity[]"]');
        var priceInput = row.querySelector('.row-price');
        var subInput   = row.querySelector('.row-subtotal');
        var minNote    = row.querySelector('.min-qty-note');

        var opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            priceInput.value = '0.00';
            subInput.value   = '0.00';
            minNote.style.display = 'none';
            return;
        }

        var price  = parseFloat(opt.getAttribute('data-price')) || 0;
        var minQty = parseInt(opt.getAttribute('data-min')) || 1;
        var qty    = parseInt(qtyInput.value) || 0;

        if (qty < minQty) {
            minNote.textContent = 'Min order: ' + minQty;
            minNote.style.display = 'block';
            qtyInput.setCustomValidity('Minimum order quantity is ' + minQty);
        } else {
            minNote.style.display = 'none';
            qtyInput.setCustomValidity('');
        }

        var sub = price * qty;
        priceInput.value = price.toFixed(2);
        subInput.value   = sub.toFixed(2);
        grand_subtotal  += sub;
    });

    var tax = grand_subtotal * 0.13;
    document.getElementById('lbl_subtotal').innerText    = grand_subtotal.toFixed(2);
    document.getElementById('lbl_tax').innerText         = tax.toFixed(2);
    document.getElementById('lbl_grand_total').innerText = (grand_subtotal + tax).toFixed(2);
}

window.onload = function() {
    addRow();
    recalcTotal();
    handleCustomerChange();
};
</script>