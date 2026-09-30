<?php
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';

if (isset($_POST['add_category']) && $user_role === 'admin') {
    $cat = mysqli_real_escape_string($conn, $_POST['category_name']);
    mysqli_query($conn, "INSERT INTO category (category_name) VALUES ('$cat')");
}

if (isset($_POST['add_product']) && $user_role === 'admin') {
    $name   = mysqli_real_escape_string($conn, $_POST['product_name']);
    $cat_id = (int)$_POST['category_id'];
    $price  = (float)$_POST['unit_price'];

    if ($price > 0) {
        mysqli_query($conn, "INSERT INTO product (category_id, product_name, unit_price) VALUES ('$cat_id', '$name', '$price')");
    } else {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Price must be greater than 0.</div>";
    }
}

if (isset($_POST['update_product']) && $user_role === 'admin') {
    $product_id = (int)$_POST['product_id'];
    $name       = mysqli_real_escape_string($conn, $_POST['product_name']);
    $cat_id     = (int)$_POST['category_id'];
    $price      = (float)$_POST['unit_price'];

    if ($price > 0) {
        mysqli_query($conn, "UPDATE product SET product_name = '$name', category_id = '$cat_id', unit_price = '$price' WHERE product_id = '$product_id'");
    } else {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>Error: Price must be greater than 0.</div>";
    }
}

if (isset($_POST['delete_product']) && $user_role === 'admin') {
    $delete_id = (int)$_POST['product_id'];
    mysqli_query($conn, "DELETE FROM product WHERE product_id = '$delete_id'");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products & Categories</title>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <style>
        .modal {
            display: none; 
            position: fixed; 
            z-index: 1000; 
            left: 0; 
            top: 0; 
            width: 100%; 
            height: 100%; 
            background-color: rgba(0,0,0,0.5); 
        }
        .modal-content {
            background-color: #fff; 
            margin: 5% auto; 
            padding: 20px; 
            border-radius: 5px; 
            width: 450px;
            max-width: 90%;
        }
        .close-btn {
            float: right; 
            font-size: 1.5rem; 
            font-weight: bold; 
            cursor: pointer;
        }
    </style>
</head>
<body>
    <?php if ($user_role === 'admin'): ?>
    <div class="content-box">
        <h3>Add New Category</h3>
        <form method="POST" style="display:flex; gap:10px; margin-top:10px;">
            <input type="text" name="category_name" placeholder="Category Name" required style="padding:8px;">
            <button type="submit" name="add_category" class="btn">Save Category</button>
        </form>
    </div>
    <div class="content-box">
        <h3>Add New Product</h3>
        <form method="POST" style="display:flex; gap:10px; margin-top:10px; flex-wrap:wrap;">
            <input type="text" name="product_name" placeholder="Product Name" required style="padding:8px;">
            <select name="category_id" required style="padding:8px;">
                <option value="">Select Category</option>
                <?php
                $cats = mysqli_query($conn, "SELECT * FROM category");
                while ($c = mysqli_fetch_assoc($cats)) {
                    echo "<option value='{$c['category_id']}'>{$c['category_name']}</option>";
                }
                ?>
            </select>
            <input type="number" step="0.01" min="0.01" name="unit_price" placeholder="Selling Price (Rs.)" required style="padding:8px;">
            <button type="submit" name="add_product" class="btn">Save Product</button>
        </form>
    </div>
    <?php endif; ?>
    <div class="content-box">
        <h3>Product List</h3>
        <table id="productTable" class="display" style="width:100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Qty Left</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $query = "SELECT p.*, c.category_name,
                          COALESCE((SELECT SUM(quantity) FROM purchase_item WHERE product_id = p.product_id), 0) AS total_purchased,
                          COALESCE((SELECT SUM(quantity) FROM sales_item WHERE product_id = p.product_id), 0) AS total_sold,
                          COALESCE((SELECT SUM(quantity * unit_price) FROM sales_item WHERE product_id = p.product_id), 0) AS total_sales_amount,
                          COALESCE((SELECT unit_cost FROM purchase_item WHERE product_id = p.product_id ORDER BY purchase_id DESC LIMIT 1), 0) AS purchase_unit_price
                          FROM product p 
                          JOIN category c ON p.category_id = c.category_id 
                          ORDER BY p.product_id ASC";
                
                $prods = mysqli_query($conn, $query);
                while ($row = mysqli_fetch_assoc($prods)) {
                    $prod_name          = htmlspecialchars($row['product_name'], ENT_QUOTES);
                    $cat_name           = htmlspecialchars($row['category_name'], ENT_QUOTES);
                    $formatted_price    = number_format($row['unit_price'], 2);
                    $purchase_price     = number_format($row['purchase_unit_price'], 2);
                    
                    $purchased          = (int)$row['total_purchased'];
                    $sold               = (int)$row['total_sold'];
                    $qty_left           = $purchased - $sold;
                    $total_sales_money  = number_format($row['total_sales_amount'], 2);

                    echo "<tr>
                            <td data-order='{$row['product_id']}'>{$row['product_id']}</td>
                            <td>{$prod_name}</td>
                            <td>{$cat_name}</td>
                            <td data-order='{$row['unit_price']}'>Rs. {$formatted_price}</td>
                            <td data-order='{$qty_left}'><strong>{$qty_left}</strong></td>
                            <td style='display:flex; gap:5px;'>
                                <button type='button' class='btn' style='background-color:#27ae60; color:white; border:none; padding:5px 10px; cursor:pointer;' 
                                    onclick='openViewModal({$row['product_id']}, \"{$prod_name}\", \"{$cat_name}\", \"{$purchase_price}\", \"{$formatted_price}\", {$purchased}, {$sold}, {$qty_left}, \"{$total_sales_money}\")'>
                                    View
                                </button>";
                    if ($user_role === 'admin') {
                        echo "  <button type='button' class='btn' style='background-color:#3498db; color:white; border:none; padding:5px 10px; cursor:pointer;' 
                                    onclick='openEditModal({$row['product_id']}, \"{$prod_name}\", {$row['category_id']}, {$row['unit_price']})'>
                                    Edit
                                </button>
                                <form method='POST' onsubmit='return confirm(\"Are you sure you want to delete this product?\");' style='margin:0;'>
                                    <input type='hidden' name='product_id' value='{$row['product_id']}'>
                                    <button type='submit' name='delete_product' class='btn' style='background-color:#e74c3c; color:white; border:none; padding:5px 10px; cursor:pointer;'>Delete</button>
                                </form>";
                    }
                    echo "  </td>
                        </tr>";
                }
                ?>
            </tbody>
        </table>
    </div>

    <!-- View Product Details Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <span class="close-btn" onclick="closeViewModal()">&times;</span>
            <h3 style="margin-bottom:15px; border-bottom:2px solid #eee; padding-bottom:10px;">Product Information</h3>
            <div id="printableArea" style="line-height:1.8;">
                <p><strong>Product ID:</strong> <span id="view_product_id"></span></p>
                <p><strong>Product Name:</strong> <span id="view_product_name"></span></p>
                <p><strong>Category:</strong> <span id="view_category_name"></span></p>
                <p><strong>Purchase Unit Price (Bought At):</strong> Rs. <span id="view_purchase_price"></span></p>
                <p><strong>Selling Price:</strong> Rs. <span id="view_unit_price"></span></p>
                <hr style="margin:10px 0; border:0; border-top:1px solid #eee;">
                <p><strong>Total Stock Received (Purchased):</strong> <span id="view_total_purchased"></span></p>
                <p><strong>Total Sales Done:</strong> <span id="view_total_sold"></span></p>
                <p><strong>Total Sales Money (Revenue):</strong> <strong style="color:#2980b9;">Rs. <span id="view_total_sales_money"></span></strong></p>
                <p><strong>Quantity Available (Left):</strong> <strong style="color:#27ae60;" id="view_qty_left"></strong></p>
            </div>
            <div style="margin-top:20px; display:flex; justify-content:flex-end; gap:10px;">
                <button type="button" onclick="printProductDetails()" class="btn" style="background-color:#8e44ad; color:white; padding:8px 15px; border:none; cursor:pointer; font-weight:bold;">
                    Print
                </button>
                <button type="button" onclick="downloadProductDetails()" class="btn" style="background-color:#2980b9; color:white; padding:8px 15px; border:none; cursor:pointer; font-weight:bold;">
                    Download PDF
                </button>
            </div>
        </div>
    </div>

    <?php if ($user_role === 'admin'): ?>
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close-btn" onclick="closeEditModal()">&times;</span>
            <h3 style="margin-bottom:15px;">Edit Product</h3>
            <form method="POST" style="display:flex; flex-direction:column; gap:12px;">
                <input type="hidden" name="product_id" id="edit_product_id">
                <div>
                    <label style="display:block; font-size:0.85rem; margin-bottom:4px;">Product Name</label>
                    <input type="text" name="product_name" id="edit_product_name" required style="width:100%; padding:8px; box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block; font-size:0.85rem; margin-bottom:4px;">Category</label>
                    <select name="category_id" id="edit_category_id" required style="width:100%; padding:8px; box-sizing:border-box;">
                        <?php
                        $cats = mysqli_query($conn, "SELECT * FROM category");
                        while ($c = mysqli_fetch_assoc($cats)) {
                            echo "<option value='{$c['category_id']}'>{$c['category_name']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-size:0.85rem; margin-bottom:4px;">Selling Price (Rs.)</label>
                    <input type="number" step="0.01" min="0.01" name="unit_price" id="edit_unit_price" required style="width:100%; padding:8px; box-sizing:border-box;">
                </div>
                <button type="submit" name="update_product" class="btn" style="background-color:#2ecc71; color:white; padding:10px; border:none; cursor:pointer; font-weight:bold; margin-top:5px;">
                    Update Product
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#productTable').DataTable({
                "order": [[0, "asc"]],
                "columnDefs": [
                    { "type": "num", "targets": [0, 3, 4] },
                    { "orderable": false, "targets": 5 }
                ]
            });
        });

        function openViewModal(id, name, category, purchasePrice, sellingPrice, purchased, sold, qtyLeft, totalSalesMoney) {
            document.getElementById('view_product_id').innerText = id;
            document.getElementById('view_product_name').innerText = name;
            document.getElementById('view_category_name').innerText = category;
            document.getElementById('view_purchase_price').innerText = purchasePrice;
            document.getElementById('view_unit_price').innerText = sellingPrice;
            document.getElementById('view_total_purchased').innerText = purchased;
            document.getElementById('view_total_sold').innerText = sold;
            document.getElementById('view_total_sales_money').innerText = totalSalesMoney;
            document.getElementById('view_qty_left').innerText = qtyLeft;
            document.getElementById('viewModal').style.display = 'block';
        }

        function closeViewModal() {
            document.getElementById('viewModal').style.display = 'none';
        }

        function printProductDetails() {
            var printContent = document.getElementById('printableArea').innerHTML;
            var printWindow = window.open('', '', 'height=500,width=600');
            printWindow.document.write('<html><head><title>Product Summary Report</title>');
            printWindow.document.write('<style>body{font-family:Arial,sans-serif; padding:20px; line-height:1.8;}</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write('<h2>Product Summary Report</h2><hr><br>');
            printWindow.document.write(printContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.print();
        }

        function downloadProductDetails() {
            var productName = document.getElementById('view_product_name').innerText;
            var content = document.getElementById('printableArea');

            var options = {
                margin:       10,
                filename:     'Product_' + productName + '.pdf',
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2 },
                jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
            };

            html2pdf().set(options).from(content).save();
        }

        function openEditModal(id, name, categoryId, price) {
            document.getElementById('edit_product_id').value = id;
            document.getElementById('edit_product_name').value = name;
            document.getElementById('edit_category_id').value = categoryId;
            document.getElementById('edit_unit_price').value = price;
            document.getElementById('editModal').style.display = 'block';
        }

        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        window.onclick = function(event) {
            var editModal = document.getElementById('editModal');
            var viewModal = document.getElementById('viewModal');
            if (event.target == editModal) {
                editModal.style.display = "none";
            }
            if (event.target == viewModal) {
                viewModal.style.display = "none";
            }
        }
    </script>
</body>
</html>