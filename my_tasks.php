<?php
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo "<div class='content-box' style='color:#721c24; background:#f8d7da;'>
            <h3>Access Denied</h3>
            <p>Only administrators can perform My Tasks (QC / Fulfill / Dispatch / Delivery Confirm).</p>
          </div>";
    return;
}

$admin_id = (int)$_SESSION['user_id'];
$error    = '';
$success  = '';

$REASONS = [
    'Damaged in transit', 'Expired or short-dated', 'Wrong item supplied',
    'Short supply', 'Quality issue', 'Packaging broken', 'Other'
];

// ============================================================
// HELPER FUNCTIONS FOR SALES FULFILL / DISPATCH / CONFIRM
// ============================================================
function fulfill_reserve_sale($conn, $sale_id) {
    $items_q = mysqli_query($conn, "SELECT * FROM sales_item WHERE sales_id = $sale_id AND batch_id IS NULL");
    $originals = [];
    while ($row = mysqli_fetch_assoc($items_q)) $originals[] = $row;

    if (empty($originals)) {
        mysqli_query($conn, "UPDATE sales SET delivery_status = 'ready_to_dispatch' WHERE sales_id = $sale_id");
        return;
    }

    mysqli_query($conn, "DELETE FROM sales_item WHERE sales_id = $sale_id AND batch_id IS NULL");

    foreach ($originals as $item) {
        $pid    = (int)$item['product_id'];
        $needed = (int)$item['quantity'];
        $price  = (float)$item['unit_price'];

        $batches_q = mysqli_query($conn,
            "SELECT batch_id, quantity_remaining - reserved_qty AS avail
             FROM batch
             WHERE product_id = $pid
               AND status = 'available'
               AND quantity_remaining > reserved_qty
               AND expiry_date >= CURDATE()
             ORDER BY expiry_date ASC, batch_id ASC");

        $remaining = $needed;
        $allocations = [];
        while ($b = mysqli_fetch_assoc($batches_q)) {
            if ($remaining <= 0) break;
            $avail = (int)$b['avail'];
            if ($avail <= 0) continue;
            $take = min($remaining, $avail);
            $allocations[] = ['batch_id' => (int)$b['batch_id'], 'qty' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new Exception("Insufficient stock for product #$pid (short by $remaining units).");
        }

        foreach ($allocations as $alloc) {
            $bid = $alloc['batch_id'];
            $q   = $alloc['qty'];
            $sub = $q * $price;

            mysqli_query($conn,
                "INSERT INTO sales_item (sales_id, product_id, batch_id, quantity, unit_price, subtotal)
                 VALUES ($sale_id, $pid, $bid, $q, $price, $sub)");
            mysqli_query($conn, "UPDATE batch SET reserved_qty = reserved_qty + $q WHERE batch_id = $bid");
        }
    }

    mysqli_query($conn, "UPDATE sales SET delivery_status = 'ready_to_dispatch' WHERE sales_id = $sale_id");
}

function dispatch_send_sale($conn, $sale_id) {
    $items_q = mysqli_query($conn, "SELECT * FROM sales_item WHERE sales_id = $sale_id AND batch_id IS NOT NULL");
    while ($item = mysqli_fetch_assoc($items_q)) {
        $bid = (int)$item['batch_id'];
        $q   = (int)$item['quantity'];
        mysqli_query($conn,
            "UPDATE batch
             SET quantity_remaining = GREATEST(0, quantity_remaining - $q),
                 reserved_qty = GREATEST(0, reserved_qty - $q)
             WHERE batch_id = $bid");
    }
    mysqli_query($conn, "UPDATE sales SET delivery_status = 'in_transit' WHERE sales_id = $sale_id");
}

function cancel_reservation_sale($conn, $sale_id) {
    $items_q = mysqli_query($conn, "SELECT * FROM sales_item WHERE sales_id = $sale_id AND batch_id IS NOT NULL");
    while ($item = mysqli_fetch_assoc($items_q)) {
        $bid = (int)$item['batch_id'];
        $q   = (int)$item['quantity'];
        mysqli_query($conn, "UPDATE batch SET reserved_qty = GREATEST(0, reserved_qty - $q) WHERE batch_id = $bid");
    }
    mysqli_query($conn, "UPDATE sales_item SET batch_id = NULL WHERE sales_id = $sale_id");
    mysqli_query($conn, "UPDATE sales SET delivery_status = 'backorder' WHERE sales_id = $sale_id");
}

// ============================================================
// HANDLE POST ACTIONS (NO header() redirects — render in place)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---------- 1. INCOMING QC ----------
    if (isset($_POST['batch_id'])) {
        $batch_id = (int)$_POST['batch_id'];
        $decision = ($_POST['decision'] ?? '') === 'reject' ? 'reject' : 'approve';
        $notes    = trim($_POST['notes'] ?? '');
        $reason   = trim($_POST['rejection_reason'] ?? '');

        if ($reason !== '' && !in_array($reason, $REASONS, true)) $reason = 'Other';

        $bq = mysqli_query($conn, "
            SELECT b.*, pi.purchase_item_id, pi.purchase_id AS pi_purchase_id, pi.unit_cost
            FROM batch b
            JOIN purchase_item pi ON pi.purchase_item_id = b.purchase_item_id
            WHERE b.batch_id = $batch_id AND b.status = 'pending_inspection'
        ");
        $batch = mysqli_fetch_assoc($bq);

        if (!$batch) {
            $error = "Batch not found or already inspected.";
        } else {
            $purchase_id  = (int)$batch['pi_purchase_id'];
            $unit_cost    = (float)$batch['unit_cost'];
            $qty_received = (int)$batch['quantity_remaining'];
            $notes_esc    = mysqli_real_escape_string($conn, $notes);

            if ($decision === 'reject') {
                $accepted     = 0;
                $qty_rejected = $qty_received;
                $qc_status    = 'fail';
                if ($reason === '') $reason = 'Rejected by QC';
            } else {
                $qty_rejected = max(0, min($qty_received, (int)($_POST['qty_rejected'] ?? 0)));
                $accepted     = $qty_received - $qty_rejected;
                if ($accepted <= 0) {
                    $accepted = 0; $qty_rejected = $qty_received; $qc_status = 'fail'; $decision = 'reject';
                    if ($reason === '') $reason = 'All units rejected';
                } else {
                    $qc_status = ($qty_rejected > 0) ? 'partial' : 'pass';
                    if ($qty_rejected > 0 && $reason === '') $reason = 'Quality issue';
                }
            }

            $reason_esc   = mysqli_real_escape_string($conn, $reason);
            $new_total    = $accepted * $unit_cost;
            $batch_status = ($accepted > 0) ? 'available' : 'rejected';
            $reason_sql   = ($qty_rejected > 0) ? "'$reason_esc'" : "NULL";
            $notes_sql    = ($notes !== '') ? "'$notes_esc'" : "NULL";

            mysqli_begin_transaction($conn);
            try {
                mysqli_query($conn,
                    "UPDATE batch SET status = '$batch_status', quantity_remaining = $accepted, reserved_qty = 0
                     WHERE batch_id = $batch_id");
                mysqli_query($conn,
                    "UPDATE purchase SET
                        qty_rejected = $qty_rejected, rejection_reason = $reason_sql, condition_notes = $notes_sql,
                        qc_status = '$qc_status', qc_by = $admin_id, qc_date = NOW(), total_amount = $new_total
                     WHERE purchase_id = $purchase_id");
                mysqli_query($conn,
                    "UPDATE purchase_item SET quantity = $accepted WHERE purchase_item_id = {$batch['purchase_item_id']}");

                $pp = mysqli_query($conn, "SELECT COUNT(*) AS c FROM purchase_payment WHERE purchase_id = $purchase_id");
                if ((int)mysqli_fetch_assoc($pp)['c'] > 0) {
                    mysqli_query($conn, "UPDATE purchase_payment SET amount = $new_total WHERE purchase_id = $purchase_id");
                } else {
                    mysqli_query($conn,
                        "INSERT INTO purchase_payment (purchase_id, user_id, amount, payment_date)
                         VALUES ($purchase_id, $admin_id, $new_total, NOW())");
                }
                mysqli_commit($conn);
                $success = "QC completed for batch <strong>" . htmlspecialchars($batch['batch_number'] ?? '') . "</strong> — Accepted <strong>$accepted</strong>, Rejected <strong>$qty_rejected</strong>.";
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $error = "QC failed: " . $e->getMessage();
            }
        }
    }

    // ---------- 2. SALES FULFILL / DISPATCH / DELIVERY CONFIRM ----------
    if (isset($_POST['sale_id']) && isset($_POST['sale_stage'])) {
        $sale_id = (int)$_POST['sale_id'];
        $stage   = $_POST['sale_stage'];
        $act     = $_POST['sale_action'] ?? 'approve';

        try {
            if ($stage === 'fulfill') {
                if ($act === 'approve') {
                    mysqli_begin_transaction($conn);
                    fulfill_reserve_sale($conn, $sale_id);
                    mysqli_commit($conn);
                    $success = "Sale #$sale_id fulfilled — stock reserved and marked <strong>ready to dispatch</strong>.";
                } else {
                    mysqli_query($conn, "UPDATE sales SET delivery_status = 'backorder' WHERE sales_id = $sale_id");
                    $success = "Sale #$sale_id marked as backorder.";
                }
            }
            elseif ($stage === 'dispatch') {
                if ($act === 'approve') {
                    mysqli_begin_transaction($conn);
                    dispatch_send_sale($conn, $sale_id);
                    mysqli_commit($conn);
                    $success = "Sale #$sale_id dispatched — stock deducted and marked <strong>in transit</strong>.";
                } else {
                    mysqli_begin_transaction($conn);
                    cancel_reservation_sale($conn, $sale_id);
                    mysqli_commit($conn);
                    $success = "Sale #$sale_id dispatch cancelled — reserved stock released.";
                }
            }
            elseif ($stage === 'confirm') {
                if ($act === 'approve') {
                    mysqli_query($conn, "UPDATE sales SET delivery_status = 'delivered', delivery_date = NOW() WHERE sales_id = $sale_id");
                    $success = "Sale #$sale_id confirmed received / delivered.";
                } else {
                    mysqli_query($conn, "UPDATE sales SET delivery_status = 'delivery_issue' WHERE sales_id = $sale_id");
                    $success = "Sale #$sale_id marked with delivery issue.";
                }
            }
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Sale action failed: " . $e->getMessage();
        }
    }
}

if ($error)   echo "<div class='alert'>" . htmlspecialchars($error) . "</div>";
if ($success) echo "<div class='alert' style='background:#d4edda; color:#155724;'>$success</div>";

// ============================================================
// LOAD DATA FOR ALL 4 SECTIONS (fresh after POST)
// ============================================================
$qc_q = mysqli_query($conn, "
    SELECT b.*, p.product_name, p.unit_price AS retail_price,
           pi.purchase_item_id, pi.unit_cost,
           pu.purchase_id, pu.qty_ordered, pu.qty_received, pu.qty_rejected, pu.purchase_date,
           sup.supplier_name
    FROM batch b
    JOIN purchase_item pi ON pi.purchase_item_id = b.purchase_item_id
    JOIN purchase pu ON pu.purchase_id = pi.purchase_id
    JOIN product p ON p.product_id = b.product_id
    LEFT JOIN supplier sup ON sup.supplier_id = pu.supplier_id
    WHERE b.status = 'pending_inspection'
    ORDER BY b.batch_id ASC
");
$qc_count = mysqli_num_rows($qc_q);

$fulfill_q = mysqli_query($conn, "
    SELECT s.*, c.business_name AS customer_name, u.full_name AS creator_name
    FROM sales s
    JOIN customer c ON c.customer_id = s.customer_id
    LEFT JOIN user u ON u.user_id = s.user_id
    WHERE s.delivery_status = 'pending'
    ORDER BY s.sales_id ASC
");
$fulfill_count = mysqli_num_rows($fulfill_q);

$dispatch_q = mysqli_query($conn, "
    SELECT s.*, c.business_name AS customer_name
    FROM sales s
    JOIN customer c ON c.customer_id = s.customer_id
    WHERE s.delivery_status = 'ready_to_dispatch'
    ORDER BY s.sales_id ASC
");
$dispatch_count = mysqli_num_rows($dispatch_q);

$confirm_q = mysqli_query($conn, "
    SELECT s.*, c.business_name AS customer_name
    FROM sales s
    JOIN customer c ON c.customer_id = s.customer_id
    WHERE s.delivery_status = 'in_transit'
    ORDER BY s.sales_id ASC
");
$confirm_count = mysqli_num_rows($confirm_q);
?>

<div class="content-box">
    <h3>My Tasks — Admin Control Panel</h3>
    <p style="color:#666; font-size:0.9rem; margin-bottom:15px;">
        Process all operational gates: <strong>1. Incoming QC</strong>, <strong>2. Order Fulfill (Reserve)</strong>, <strong>3. Dispatch (Send)</strong>, and <strong>4. Delivery Confirm (Received)</strong>.
    </p>

    <!-- ================= 1. INCOMING QC ================= -->
    <h4 style="margin:20px 0 10px 0; color:#2c3e50; border-bottom:2px solid #eee; padding-bottom:6px;">
        1. Incoming Quality Check (QC) — <?php echo $qc_count; ?> pending
    </h4>

    <?php if ($qc_count === 0): ?>
        <p style="color:#888; font-size:0.9rem;">No pending QC batches.</p>
    <?php else: while ($t = mysqli_fetch_assoc($qc_q)):
        $qty_in = (int)($t['quantity_remaining'] ?? 0);
        $prod_n = (string)($t['product_name'] ?? '');
        $sup_n  = (string)($t['supplier_name'] ?? '—');
        $bn     = (string)($t['batch_number'] ?? '—');
        $exp    = (string)($t['expiry_date'] ?? '—');
    ?>
        <div style="border:1px solid #ddd; padding:15px; margin-bottom:15px; border-radius:6px; background:#fffdf5;">
            <strong style="font-size:1.05rem;"><?php echo htmlspecialchars($prod_n); ?></strong>
            <p style="font-size:0.88rem; color:#555; margin:6px 0;">
                PO #<?php echo (int)($t['purchase_id'] ?? 0); ?> ·
                Supplier: <?php echo htmlspecialchars($sup_n); ?> ·
                Batch: <strong><?php echo htmlspecialchars($bn); ?></strong> ·
                Received: <strong><?php echo $qty_in; ?></strong> ·
                Expiry: <?php echo htmlspecialchars($exp); ?> ·
                Cost: Rs. <?php echo number_format((float)($t['unit_cost'] ?? 0), 2); ?>
            </p>
            <form method="POST">
                <input type="hidden" name="batch_id" value="<?php echo (int)$t['batch_id']; ?>">
                <label style="font-size:0.82rem; font-weight:bold;">Qty Rejected (max <?php echo $qty_in; ?>):</label>
                <input type="number" name="qty_rejected" min="0" max="<?php echo $qty_in; ?>" value="0" style="padding:6px; width:100px; margin:0 10px 8px 4px;">

                <select name="rejection_reason" style="padding:6px; margin-bottom:8px;">
                    <option value="">-- Reason (if rejecting) --</option>
                    <?php foreach ($REASONS as $r): ?><option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option><?php endforeach; ?>
                </select>

                <input type="text" name="notes" placeholder="Condition notes" style="padding:6px; width:240px; margin-bottom:8px;">

                <div style="margin-top:8px; display:flex; gap:8px;">
                    <button type="submit" name="decision" value="approve" class="btn" style="background:#2ecc71; padding:7px 14px;">✅ Accept Stock</button>
                    <button type="submit" name="decision" value="reject" class="btn" style="background:#e74c3c; padding:7px 14px;" onclick="return confirm('Reject entire batch?');">❌ Reject Batch</button>
                </div>
            </form>
        </div>
    <?php endwhile; endif; ?>

    <!-- ================= 2. ORDER FULFILL ================= -->
    <h4 style="margin:25px 0 10px 0; color:#2c3e50; border-bottom:2px solid #eee; padding-bottom:6px;">
        2. Order Fulfill (Fulfiller) — <?php echo $fulfill_count; ?> pending
    </h4>

    <?php if ($fulfill_count === 0): ?>
        <p style="color:#888; font-size:0.9rem;">No sales awaiting stock reservation.</p>
    <?php else: while ($s = mysqli_fetch_assoc($fulfill_q)):
        $sid = (int)$s['sales_id'];
        $inv_label = !empty($s['invoice_number']) ? $s['invoice_number'] : ('Sale #' . $sid);
        $cust_name = (string)($s['customer_name'] ?? 'Unknown');
        $creator   = (string)($s['creator_name'] ?? '—');
        $addr      = !empty($s['delivery_address']) ? $s['delivery_address'] : '(not set)';

        $itq = mysqli_query($conn, "
            SELECT si.quantity, p.product_name,
                   COALESCE((SELECT SUM(GREATEST(0, b.quantity_remaining - b.reserved_qty))
                             FROM batch b WHERE b.product_id = si.product_id
                             AND b.status='available' AND b.expiry_date >= CURDATE()), 0) AS avail
            FROM sales_item si JOIN product p ON p.product_id = si.product_id
            WHERE si.sales_id = $sid
        ");
        $items_list = [];
        while ($ir = mysqli_fetch_assoc($itq)) {
            $items_list[] = htmlspecialchars((string)($ir['product_name'] ?? '')) . " ×{$ir['quantity']} (Avail: {$ir['avail']})";
        }
    ?>
        <div style="border:1px solid #cce5ff; padding:15px; margin-bottom:15px; border-radius:6px; background:#f8fbff;">
            <strong>Invoice <?php echo htmlspecialchars($inv_label); ?></strong> — <?php echo htmlspecialchars($cust_name); ?>
            <p style="font-size:0.88rem; color:#555; margin:6px 0;">
                Total: Rs. <?php echo number_format((float)$s['total_amount'], 2); ?> ·
                Payment: <?php echo strtoupper((string)($s['payment_status'] ?? 'unpaid')); ?> ·
                By: <?php echo htmlspecialchars($creator); ?><br>
                <strong>Items:</strong> <?php echo implode(', ', $items_list); ?><br>
                <strong>Delivery Address:</strong> <?php echo htmlspecialchars($addr); ?>
            </p>
            <form method="POST" style="display:flex; gap:8px;">
                <input type="hidden" name="sale_id" value="<?php echo $sid; ?>">
                <input type="hidden" name="sale_stage" value="fulfill">
                <button type="submit" name="sale_action" value="approve" class="btn" style="background:#2ecc71; padding:7px 14px;">✅ Fulfill &amp; Reserve Stock</button>
                <button type="submit" name="sale_action" value="reject" class="btn" style="background:#e74c3c; padding:7px 14px;" onclick="return confirm('Mark as backorder?');">❌ Cannot Fulfill / Backorder</button>
            </form>
        </div>
    <?php endwhile; endif; ?>

    <!-- ================= 3. DISPATCH / SEND GOODS ================= -->
    <h4 style="margin:25px 0 10px 0; color:#2c3e50; border-bottom:2px solid #eee; padding-bottom:6px;">
        3. Dispatch / Send Goods (Dispatcher) — <?php echo $dispatch_count; ?> ready
    </h4>

    <?php if ($dispatch_count === 0): ?>
        <p style="color:#888; font-size:0.9rem;">No sales ready to dispatch.</p>
    <?php else: while ($s = mysqli_fetch_assoc($dispatch_q)):
        $sid = (int)$s['sales_id'];
        $inv_label = !empty($s['invoice_number']) ? $s['invoice_number'] : ('Sale #' . $sid);
        $cust_name = (string)($s['customer_name'] ?? 'Unknown');
        $addr      = !empty($s['delivery_address']) ? $s['delivery_address'] : '(not set)';

        $itq = mysqli_query($conn, "
            SELECT si.quantity, si.batch_id, p.product_name, b.batch_number
            FROM sales_item si
            JOIN product p ON p.product_id = si.product_id
            LEFT JOIN batch b ON b.batch_id = si.batch_id
            WHERE si.sales_id = $sid
        ");
        $items_list = [];
        while ($ir = mysqli_fetch_assoc($itq)) {
            $items_list[] = htmlspecialchars((string)($ir['product_name'] ?? '')) . " ×{$ir['quantity']} [Batch: " . htmlspecialchars((string)($ir['batch_number'] ?? '—')) . "]";
        }
    ?>
        <div style="border:1px solid #ffeeba; padding:15px; margin-bottom:15px; border-radius:6px; background:#fffdf5;">
            <strong>Invoice <?php echo htmlspecialchars($inv_label); ?></strong> — <?php echo htmlspecialchars($cust_name); ?>
            <p style="font-size:0.88rem; color:#555; margin:6px 0;">
                Total: Rs. <?php echo number_format((float)$s['total_amount'], 2); ?> ·
                Address: <?php echo htmlspecialchars($addr); ?><br>
                <strong>Reserved Items:</strong> <?php echo implode(', ', $items_list); ?>
            </p>
            <form method="POST" style="display:flex; gap:8px;">
                <input type="hidden" name="sale_id" value="<?php echo $sid; ?>">
                <input type="hidden" name="sale_stage" value="dispatch">
                <button type="submit" name="sale_action" value="approve" class="btn" style="background:#27ae60; padding:7px 14px;">🚚 Dispatch &amp; Send Goods</button>
                <button type="submit" name="sale_action" value="reject" class="btn" style="background:#e74c3c; padding:7px 14px;" onclick="return confirm('Cancel dispatch and release reserved stock?');">❌ Cancel Dispatch</button>
            </form>
        </div>
    <?php endwhile; endif; ?>

    <!-- ================= 4. DELIVERY CONFIRM ================= -->
    <h4 style="margin:25px 0 10px 0; color:#2c3e50; border-bottom:2px solid #eee; padding-bottom:6px;">
        4. Delivery Confirm / Received — <?php echo $confirm_count; ?> in transit
    </h4>

    <?php if ($confirm_count === 0): ?>
        <p style="color:#888; font-size:0.9rem;">No deliveries waiting for confirmation.</p>
    <?php else: while ($s = mysqli_fetch_assoc($confirm_q)):
        $sid = (int)$s['sales_id'];
        $inv_label = !empty($s['invoice_number']) ? $s['invoice_number'] : ('Sale #' . $sid);
        $cust_name = (string)($s['customer_name'] ?? 'Unknown');
        $addr      = !empty($s['delivery_address']) ? $s['delivery_address'] : '(not set)';
    ?>
        <div style="border:1px solid #d4edda; padding:15px; margin-bottom:15px; border-radius:6px; background:#f4fdf7;">
            <strong>Invoice <?php echo htmlspecialchars($inv_label); ?></strong> — <?php echo htmlspecialchars($cust_name); ?>
            <p style="font-size:0.88rem; color:#555; margin:6px 0;">
                Total: Rs. <?php echo number_format((float)$s['total_amount'], 2); ?> ·
                Address: <?php echo htmlspecialchars($addr); ?>
            </p>
            <form method="POST" style="display:flex; gap:8px;">
                <input type="hidden" name="sale_id" value="<?php echo $sid; ?>">
                <input type="hidden" name="sale_stage" value="confirm">
                <button type="submit" name="sale_action" value="approve" class="btn" style="background:#2ecc71; padding:7px 14px;">✅ Confirm Received / Delivered</button>
                <button type="submit" name="sale_action" value="reject" class="btn" style="background:#e67e22; padding:7px 14px;" onclick="return confirm('Mark delivery issue?');">⚠️ Delivery Issue</button>
            </form>
        </div>
    <?php endwhile; endif; ?>

</div>