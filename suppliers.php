<?php
// Handle Add Supplier
if (isset($_POST['add_supplier'])) {
    $sup_name     = mysqli_real_escape_string($conn, trim($_POST['supplier_name']));
    $sup_address  = mysqli_real_escape_string($conn, trim($_POST['supplier_address']));
    $sup_contact  = mysqli_real_escape_string($conn, trim($_POST['supplier_contact']));
    $sup_vat      = mysqli_real_escape_string($conn, trim($_POST['vat_number'] ?? ''));
    $sup_category = mysqli_real_escape_string($conn, trim($_POST['vendor_category'] ?? 'General'));

    if ($sup_name === '') {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Supplier name is required.</div>";
    } else {
        if ($sup_category === '') $sup_category = 'General';
        mysqli_query($conn, "INSERT INTO supplier (supplier_name, address, phone, vat_number, vendor_category) 
                             VALUES ('$sup_name', '$sup_address', '$sup_contact', '$sup_vat', '$sup_category')");
        echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Supplier added successfully!</div>";
    }
}

// Handle Update Supplier
if (isset($_POST['update_supplier'])) {
    $sup_id       = (int)$_POST['supplier_id'];
    $sup_name     = mysqli_real_escape_string($conn, trim($_POST['supplier_name']));
    $sup_address  = mysqli_real_escape_string($conn, trim($_POST['supplier_address']));
    $sup_contact  = mysqli_real_escape_string($conn, trim($_POST['supplier_contact']));
    $sup_vat      = mysqli_real_escape_string($conn, trim($_POST['vat_number'] ?? ''));
    $sup_category = mysqli_real_escape_string($conn, trim($_POST['vendor_category'] ?? 'General'));

    if ($sup_name === '') {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Supplier name is required.</div>";
    } else {
        if ($sup_category === '') $sup_category = 'General';
        mysqli_query($conn, "UPDATE supplier SET 
                                supplier_name='$sup_name', 
                                address='$sup_address', 
                                phone='$sup_contact', 
                                vat_number='$sup_vat', 
                                vendor_category='$sup_category' 
                             WHERE supplier_id='$sup_id'");
        echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Supplier updated successfully!</div>";
    }
}

// Handle Delete Supplier
if (isset($_POST['delete_supplier'])) {
    $supplier_id = (int)$_POST['supplier_id'];

    $delete_query = mysqli_query($conn, "DELETE FROM supplier WHERE supplier_id = '$supplier_id'");
    if ($delete_query) {
        echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>Supplier deleted successfully!</div>";
    } else {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Cannot delete supplier linked to existing purchase records.</div>";
    }
}

// Fetch Supplier for Editing
$edit_supplier = null;
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $res = mysqli_query($conn, "SELECT * FROM supplier WHERE supplier_id = '$edit_id'");
    $edit_supplier = mysqli_fetch_assoc($res);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Management</title>
</head>
<body>
    <div class="content-box">
        <h3><?php echo $edit_supplier ? 'Edit Supplier' : 'Add New Supplier'; ?></h3>
        <form method="POST" action="supplier.php" style="display:grid; grid-template-columns: 1fr 1fr; gap:15px; margin-top:10px;">
            <?php if ($edit_supplier): ?>
                <input type="hidden" name="supplier_id" value="<?php echo $edit_supplier['supplier_id']; ?>">
            <?php endif; ?>

            <div>
                <label>Supplier Name</label>
                <input type="text" name="supplier_name" placeholder="e.g. Sharma Distributors" 
                       value="<?php echo $edit_supplier ? htmlspecialchars($edit_supplier['supplier_name']) : ''; ?>" 
                       required style="width:100%; padding:8px;">
            </div>

            <div>
                <label>Contact (Phone)</label>
                <input type="text" name="supplier_contact" placeholder="e.g. 98XXXXXXXX" 
                       value="<?php echo $edit_supplier ? htmlspecialchars($edit_supplier['phone'] ?? '') : ''; ?>" 
                       required style="width:100%; padding:8px;">
            </div>

            <div>
                <label>VAT / PAN Number</label>
                <input type="text" name="vat_number" placeholder="e.g. 601234567" 
                       value="<?php echo $edit_supplier ? htmlspecialchars($edit_supplier['vat_number'] ?? '') : ''; ?>" 
                       style="width:100%; padding:8px;">
            </div>

            <div>
                <label>Vendor Category</label>
                <input type="text" name="vendor_category" placeholder="e.g. Beverages, Dairy, General" list="vendor_cats"
                       value="<?php echo $edit_supplier ? htmlspecialchars($edit_supplier['vendor_category'] ?? 'General') : 'General'; ?>" 
                       style="width:100%; padding:8px;">
                <datalist id="vendor_cats">
                    <option value="General">
                    <option value="Beverages">
                    <option value="Dairy">
                    <option value="Snacks">
                    <option value="Grains & Pulses">
                    <option value="Household">
                </datalist>
            </div>

            <div style="grid-column: span 2;">
                <label>Address</label>
                <input type="text" name="supplier_address" placeholder="Supplier Address" 
                       value="<?php echo $edit_supplier ? htmlspecialchars($edit_supplier['address'] ?? '') : ''; ?>" 
                       required style="width:100%; padding:8px;">
            </div>

            <div style="grid-column: span 2; display: flex; gap: 10px;">
                <?php if ($edit_supplier): ?>
                    <button type="submit" name="update_supplier" class="btn" style="background-color:#2980b9; color:white;">Update Supplier</button>
                    <a href="supplier.php" class="btn" style="background-color:#95a5a6; color:white; text-decoration:none; padding:8px 15px; display:inline-block;">Cancel</a>
                <?php else: ?>
                    <button type="submit" name="add_supplier" class="btn">Save Supplier</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="content-box">
        <h3>Supplier List</h3>
        <table>
            <tr>
                <th>ID</th>
                <th>Supplier Name</th>
                <th>Contact</th>
                <th>VAT / PAN</th>
                <th>Category</th>
                <th>Address</th>
                <th>Action</th>
            </tr>
            <?php
            $sups = mysqli_query($conn, "SELECT * FROM supplier ORDER BY supplier_name ASC");
            while ($s = mysqli_fetch_assoc($sups)) {
                echo "<tr>
                        <td>{$s['supplier_id']}</td>
                        <td>" . htmlspecialchars($s['supplier_name']) . "</td>
                        <td>" . htmlspecialchars($s['phone'] ?? '') . "</td>
                        <td>" . htmlspecialchars($s['vat_number'] ?? '—') . "</td>
                        <td>" . htmlspecialchars($s['vendor_category'] ?? 'General') . "</td>
                        <td>" . htmlspecialchars($s['address'] ?? '') . "</td>
                        <td style='display:flex; gap:5px;'>
                            <a href='supplier.php?edit_id={$s['supplier_id']}' class='btn' style='background-color:#f39c12; color:white; text-decoration:none; padding:5px 10px; font-size:14px; border-radius:3px;'>Edit</a>
                            <form method='POST' onsubmit='return confirm(\"Are you sure you want to delete this supplier?\");' style='margin:0;'>
                                <input type='hidden' name='supplier_id' value='{$s['supplier_id']}'>
                                <button type='submit' name='delete_supplier' class='btn' style='background-color:#e74c3c; color:white; border:none; padding:5px 10px; cursor:pointer; font-size:14px; border-radius:3px;'>Delete</button>
                            </form>
                        </td>
                      </tr>";
            }
            ?>
        </table>
    </div>
</body>
</html>