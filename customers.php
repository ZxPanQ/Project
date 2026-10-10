<?php
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';

// ============================================================
// ADD CUSTOMER
// ============================================================
if (isset($_POST['add_customer'])) {
    $bn = mysqli_real_escape_string($conn, trim($_POST['business_name']));
    $cp = mysqli_real_escape_string($conn, trim($_POST['contact_person']));
    $ph = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $em = mysqli_real_escape_string($conn, trim($_POST['email']));
    $ad = mysqli_real_escape_string($conn, trim($_POST['address']));
    $vt = mysqli_real_escape_string($conn, trim($_POST['vat_number']));
    $cl = (float)$_POST['credit_limit'];
    if ($cl < 0) $cl = 0;

    if ($bn === '') {
        echo "<div class='alert'>Business name is required.</div>";
    } else {
        // Duplicate phone check (only when phone given)
        $dup = false;
        if ($ph !== '') {
            if (mysqli_num_rows(mysqli_query($conn, "SELECT customer_id FROM customer WHERE phone = '$ph'")) > 0) $dup = true;
        }
        if ($dup) {
            echo "<div class='alert'>A customer with phone <strong>" . htmlspecialchars($ph) . "</strong> already exists.</div>";
        } else {
            $ph_sql = ($ph === '') ? "NULL" : "'$ph'";
            mysqli_query($conn,
                "INSERT INTO customer (business_name, contact_person, phone, email, address, vat_number, credit_limit)
                 VALUES ('$bn', '$cp', $ph_sql, '$em', '$ad', '$vt', $cl)");
            echo "<div class='alert' style='background:#d4edda; color:#155724;'>Customer added!</div>";
        }
    }
}

// ============================================================
// UPDATE CUSTOMER
// ============================================================
if (isset($_POST['update_customer'])) {
    $cid = (int)$_POST['customer_id'];
    $bn = mysqli_real_escape_string($conn, trim($_POST['business_name']));
    $cp = mysqli_real_escape_string($conn, trim($_POST['contact_person']));
    $ph = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $em = mysqli_real_escape_string($conn, trim($_POST['email']));
    $ad = mysqli_real_escape_string($conn, trim($_POST['address']));
    $vt = mysqli_real_escape_string($conn, trim($_POST['vat_number']));
    $cl = (float)$_POST['credit_limit'];

    // Walk-in Customer (ID 1) is never allowed a credit limit
    if ($cid === 1) {
        $cl = 0.00;
    }
    if ($cl < 0) $cl = 0;

    if ($bn === '') {
        echo "<div class='alert'>Business name is required.</div>";
    } else {
        $dup = false;
        if ($ph !== '') {
            if (mysqli_num_rows(mysqli_query($conn, "SELECT customer_id FROM customer WHERE phone = '$ph' AND customer_id != '$cid'")) > 0) $dup = true;
        }
        if ($dup) {
            echo "<div class='alert'>Another customer already has phone <strong>" . htmlspecialchars($ph) . "</strong>.</div>";
        } else {
            $ph_sql = ($ph === '') ? "NULL" : "'$ph'";
            mysqli_query($conn,
                "UPDATE customer SET
                    business_name = '$bn',
                    contact_person = '$cp',
                    phone = $ph_sql,
                    email = '$em',
                    address = '$ad',
                    vat_number = '$vt',
                    credit_limit = '$cl'
                 WHERE customer_id = '$cid'");
            if ($cid === 1) {
                echo "<div class='alert' style='background:#d4edda; color:#155724;'>Walk-in Customer updated (credit limit stays 0.00).</div>";
            } else {
                echo "<div class='alert' style='background:#d4edda; color:#155724;'>Customer updated!</div>";
            }
        }
    }
}

// ============================================================
// DELETE CUSTOMER (Admin only)
// ============================================================
if (isset($_POST['delete_customer']) && $user_role === 'admin') {
    $cid = (int)$_POST['customer_id'];
    if ($cid === 1) {
        echo "<div class='alert'>Walk-in Customer cannot be deleted.</div>";
    } elseif ((int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM sales WHERE customer_id = '$cid'"))['c'] > 0) {
        echo "<div class='alert'>Cannot delete customer with existing invoices.</div>";
    } else {
        mysqli_query($conn, "DELETE FROM customer WHERE customer_id = '$cid'");
        echo "<div class='alert' style='background:#d4edda; color:#155724;'>Customer deleted!</div>";
    }
}
?>

<div class="content-box">
    <h3>Add New Customer</h3>
    <form method="POST" style="display:grid; grid-template-columns:1fr 1fr; gap:15px; margin-top:10px;">
        <div><label>Business Name *</label><input type="text" name="business_name" required style="width:100%; padding:8px;"></div>
        <div><label>Contact Person</label><input type="text" name="contact_person" style="width:100%; padding:8px;"></div>
        <div><label>Phone (unique)</label><input type="text" name="phone" style="width:100%; padding:8px;"></div>
        <div><label>Email</label><input type="email" name="email" style="width:100%; padding:8px;"></div>
        <div><label>VAT / PAN</label><input type="text" name="vat_number" style="width:100%; padding:8px;"></div>
        <div><label>Credit Limit (Rs.)</label><input type="number" step="0.01" min="0" name="credit_limit" value="0.00" style="width:100%; padding:8px;"></div>
        <div style="grid-column:span 2;"><label>Address</label><textarea name="address" rows="2" style="width:100%; padding:8px;"></textarea></div>
        <div style="grid-column:span 2;"><button type="submit" name="add_customer" class="btn">Save Customer</button></div>
    </form>
</div>

<div class="content-box">
    <h3>Customer List</h3>
    <table>
        <thead>
            <tr>
                <th>ID</th><th>Business Name</th><th>Contact</th><th>Phone</th>
                <th>Credit Limit</th><th>Outstanding</th><th>Available Credit</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $custs = mysqli_query($conn, "
                SELECT c.*,
                       COALESCE((SELECT SUM(total_amount - amount_paid) FROM sales
                                 WHERE customer_id = c.customer_id AND payment_status != 'paid'), 0) AS outstanding
                FROM customer c
                ORDER BY c.customer_id ASC
            ");
            while ($cu = mysqli_fetch_assoc($custs)) {
                $cid = (int)$cu['customer_id'];
                $is_walkin = ($cid === 1);
                $bn  = htmlspecialchars($cu['business_name'], ENT_QUOTES);
                $cp  = htmlspecialchars($cu['contact_person'] ?? '', ENT_QUOTES);
                $ph  = htmlspecialchars($cu['phone'] ?? '', ENT_QUOTES);
                $em  = htmlspecialchars($cu['email'] ?? '', ENT_QUOTES);
                $ad  = htmlspecialchars($cu['address'] ?? '', ENT_QUOTES);
                $vt  = htmlspecialchars($cu['vat_number'] ?? '', ENT_QUOTES);
                $cl  = $is_walkin ? 0.0 : (float)$cu['credit_limit'];
                $out = (float)$cu['outstanding'];
                $avail = $cl - $out;

                echo "<tr>
                    <td>{$cid}</td>
                    <td>{$bn}" . ($is_walkin ? " <small style='color:#888;'>(Walk-in)</small>" : "") . "</td>
                    <td>{$cp}</td>
                    <td>{$ph}</td>";

                if ($is_walkin) {
                    echo "<td><span style='color:#888;'>Rs. 0.00 <small>(no credit)</small></span></td>";
                    echo "<td>—</td>";
                    echo "<td>—</td>";
                } else {
                    echo "<td>Rs. " . number_format($cl, 2) . "</td>";
                    echo "<td><strong>Rs. " . number_format($out, 2) . "</strong></td>";
                    echo "<td>Rs. " . number_format($avail, 2) . "</td>";
                }

                echo "<td style='display:flex; gap:5px;'>
                    <button type='button' class='btn' style='background:#3498db; padding:5px 10px;'
                        onclick='openEditModal({$cid}, \"{$bn}\", \"{$cp}\", \"{$ph}\", \"{$em}\", \"{$vt}\", \"{$ad}\", {$cl})'>Edit</button>";

                if ($user_role === 'admin' && !$is_walkin) {
                    echo "<form method='POST' onsubmit='return confirm(\"Delete this customer?\");' style='margin:0;'>
                            <input type='hidden' name='customer_id' value='{$cid}'>
                            <button type='submit' name='delete_customer' class='btn' style='background:#e74c3c; padding:5px 10px;'>Delete</button>
                          </form>";
                }
                echo "</td></tr>";
            }
            ?>
        </tbody>
    </table>
</div>

<!-- Edit Customer Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close-btn" onclick="closeEditModal()">&times;</span>
        <h3 style="margin-bottom:15px;">Edit Customer</h3>
        <form method="POST" style="display:flex; flex-direction:column; gap:12px;">
            <input type="hidden" name="customer_id" id="edit_customer_id">
            <div><label>Business Name *</label><input type="text" name="business_name" id="edit_business_name" required style="width:100%; padding:8px;"></div>
            <div><label>Contact Person</label><input type="text" name="contact_person" id="edit_contact_person" style="width:100%; padding:8px;"></div>
            <div><label>Phone</label><input type="text" name="phone" id="edit_phone" style="width:100%; padding:8px;"></div>
            <div><label>Email</label><input type="email" name="email" id="edit_email" style="width:100%; padding:8px;"></div>
            <div><label>VAT / PAN</label><input type="text" name="vat_number" id="edit_vat_number" style="width:100%; padding:8px;"></div>
            <div>
                <label>Credit Limit (Rs.)</label>
                <input type="number" step="0.01" min="0" name="credit_limit" id="edit_credit_limit" style="width:100%; padding:8px;">
                <small id="walkin_credit_note" style="color:#888; display:none;">Walk-in Customer cannot have a credit limit.</small>
            </div>
            <div><label>Address</label><textarea name="address" id="edit_address" rows="2" style="width:100%; padding:8px;"></textarea></div>
            <button type="submit" name="update_customer" class="btn" style="background:#2ecc71;">Update Customer</button>
        </form>
    </div>
</div>

<script>
function openEditModal(id, business, contact, phone, email, vat, address, creditLimit) {
    document.getElementById('edit_customer_id').value = id;
    document.getElementById('edit_business_name').value = business;
    document.getElementById('edit_contact_person').value = contact;
    document.getElementById('edit_phone').value = phone;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_vat_number').value = vat;
    document.getElementById('edit_address').value = address;

    var clInput = document.getElementById('edit_credit_limit');
    var note    = document.getElementById('walkin_credit_note');

    if (id === 1) {
        clInput.value = '0.00';
        clInput.readOnly = true;
        clInput.style.background = '#eee';
        note.style.display = 'block';
    } else {
        clInput.value = creditLimit;
        clInput.readOnly = false;
        clInput.style.background = '#fff';
        note.style.display = 'none';
    }

    document.getElementById('editModal').style.display = 'block';
}
function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}
window.onclick = function(event) {
    if (event.target == document.getElementById('editModal')) closeEditModal();
}
</script>