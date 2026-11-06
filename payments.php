<?php
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    echo "<div class='content-box' style='color:#721c24; background:#f8d7da;'><h3>Access Denied</h3></div>";
    return;
}

$selected_customer = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;
$success_msg = ''; $error_msg = '';

if (isset($_POST['record_payment'])) {
    $sales_id = (int)$_POST['sales_id'];
    $amount   = (float)$_POST['amount'];
    $method   = mysqli_real_escape_string($conn, $_POST['payment_method']);
    $notes    = mysqli_real_escape_string($conn, trim($_POST['notes']));
    $u_id     = $_SESSION['user_id'];

    $inv = mysqli_fetch_assoc(mysqli_query($conn, "SELECT total_amount, amount_paid FROM sales WHERE sales_id = '$sales_id'"));
    if (!$inv) $error_msg = "Invoice not found.";
    else {
        $remaining = $inv['total_amount'] - $inv['amount_paid'];
        if ($amount <= 0) $error_msg = "Amount must be > 0.";
        elseif ($amount > $remaining) $error_msg = "Amount exceeds remaining balance of Rs. " . number_format($remaining, 2);
        else {
            mysqli_query($conn, "INSERT INTO sales_payment (sales_id, user_id, amount, payment_method, notes, payment_date) VALUES ('$sales_id', '$u_id', '$amount', '$method', '$notes', NOW())");
            $new_paid = $inv['amount_paid'] + $amount;
            $new_status = ($new_paid >= $inv['total_amount']) ? 'paid' : 'partial';
            mysqli_query($conn, "UPDATE sales SET amount_paid = '$new_paid', payment_status = '$new_status' WHERE sales_id = '$sales_id'");
            $success_msg = "Payment of Rs. " . number_format($amount, 2) . " recorded!";
        }
    }
}
?>
<div class="content-box">
    <h3>Record Customer Payment</h3>
    <?php if ($success_msg): ?><div class="alert" style="background:#d4edda; color:#155724;"><?php echo $success_msg; ?></div><?php endif; ?>
    <?php if ($error_msg): ?><div class="alert"><?php echo $error_msg; ?></div><?php endif; ?>
    <form method="GET" action="dashboard.php" style="margin-bottom:20px;">
        <input type="hidden" name="page" value="payments">
        <div style="display:flex; gap:10px; align-items:flex-end;">
            <div style="flex:1;">
                <label>Select Customer</label>
                <select name="customer_id" required style="width:100%; padding:8px;" onchange="this.form.submit()">
                    <option value="">-- Choose Customer --</option>
                    <?php $custs = mysqli_query($conn, "SELECT customer_id, business_name FROM customer ORDER BY business_name");
                    while ($c = mysqli_fetch_assoc($custs)) {
                        $sel = ($selected_customer == $c['customer_id']) ? 'selected' : '';
                        echo "<option value='{$c['customer_id']}' $sel>" . htmlspecialchars($c['business_name']) . "</option>";
                    } ?>
                </select>
            </div>
            <div><button type="submit" class="btn">Load Invoices</button></div>
        </div>
    </form>

    <?php if ($selected_customer > 0):
        $invoices = mysqli_query($conn, "SELECT * FROM sales WHERE customer_id='$selected_customer' AND payment_status!='paid' ORDER BY sales_id ASC");
        if (mysqli_num_rows($invoices) == 0) echo "<p style='color:#27ae60; font-weight:bold;'>No outstanding invoices.</p>";
        else { ?>
            <form method="POST" action="dashboard.php?page=payments&customer_id=<?php echo $selected_customer; ?>">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
                    <div style="grid-column:span 2;">
                        <label>Select Invoice</label>
                        <select name="sales_id" required id="invoice_select" onchange="updateRemaining()" style="width:100%; padding:8px;">
                            <option value="" data-remaining="0">-- Select Invoice --</option>
                            <?php while ($inv = mysqli_fetch_assoc($invoices)) {
                                $rem = $inv['total_amount'] - $inv['amount_paid'];
                                echo "<option value='{$inv['sales_id']}' data-remaining='{$rem}'>" . htmlspecialchars($inv['invoice_number'] ?? 'N/A') . " | Remaining: Rs. " . number_format($rem, 2) . "</option>";
                            } ?>
                        </select>
                    </div>
                    <div>
                        <label>Amount Paying (Rs.)</label>
                        <input type="number" step="0.01" min="0.01" name="amount" id="amount_input" required style="width:100%; padding:8px;">
                        <small id="remaining_hint" style="color:#666;"></small>
                    </div>
                    <div>
                        <label>Payment Method</label>
                        <select name="payment_method" required style="width:100%; padding:8px;">
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                            <option value="esewa">eSewa / Khalti</option>
                        </select>
                    </div>
                    <div style="grid-column:span 2;"><label>Notes / Ref</label><input type="text" name="notes" style="width:100%; padding:8px;"></div>
                    <div style="grid-column:span 2;"><button type="submit" name="record_payment" class="btn" style="background:#2ecc71;">Record Payment</button></div>
                </div>
            </form>
            <script>
            function updateRemaining() {
                var sel = document.getElementById('invoice_select');
                var opt = sel.options[sel.selectedIndex];
                var rem = parseFloat(opt.getAttribute('data-remaining')) || 0;
                var amt = document.getElementById('amount_input');
                var hint = document.getElementById('remaining_hint');
                if (rem > 0) { amt.value = rem.toFixed(2); amt.max = rem; hint.innerText = 'Max: Rs. ' + rem.toFixed(2); }
                else { amt.value = ''; amt.removeAttribute('max'); hint.innerText = ''; }
            }
            </script>
        <?php }
    endif; ?>
</div>

<div class="content-box">
    <h3>Recent Payments</h3>
    <table>
        <thead><tr><th>Date</th><th>Customer</th><th>Invoice #</th><th>Amount Paid</th><th>Method</th><th>Recorded By</th></tr></thead>
        <tbody>
        <?php
        $recent = mysqli_query($conn, "SELECT sp.*, s.invoice_number, c.business_name, u.full_name
            FROM sales_payment sp JOIN sales s ON sp.sales_id = s.sales_id
            JOIN customer c ON s.customer_id = c.customer_id JOIN user u ON sp.user_id = u.user_id
            ORDER BY sp.payment_id DESC LIMIT 20");
        while ($r = mysqli_fetch_assoc($recent)) {
            echo "<tr>
                <td>" . date('Y-m-d H:i', strtotime($r['payment_date'])) . "</td>
                <td>" . htmlspecialchars($r['business_name'] ?? 'Unknown') . "</td>
                <td>" . htmlspecialchars($r['invoice_number'] ?? 'N/A') . "</td>
                <td style='color:#27ae60; font-weight:bold;'>Rs. " . number_format($r['amount'], 2) . "</td>
                <td>" . strtoupper($r['payment_method'] ?? 'CASH') . "</td>
                <td>" . htmlspecialchars($r['full_name'] ?? 'Unknown') . "</td>
            </tr>";
        }
        ?>
        </tbody>
    </table>
</div>