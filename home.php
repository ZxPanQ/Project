<?php
$user_role = $_SESSION['role'] ?? 'staff';

$total_products    = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM product"))['total'];
$total_customers   = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM customer"))['c'];
$today_sales       = (float)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_amount) AS s FROM sales WHERE DATE(sales_date) = CURDATE()"))['s'] ?? 0);
$total_receivables = (float)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_amount - amount_paid) AS r FROM sales WHERE payment_status != 'paid'"))['r'] ?? 0);
$overdue_count     = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS o FROM sales WHERE payment_status != 'paid' AND due_date < CURDATE()"))['o'];

// Per-product stock counts (sellable available stock only)
$low_stock_products = (int)mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) AS c FROM (
        SELECT p.product_id,
               COALESCE(SUM(CASE WHEN b.status='available' AND b.quantity_remaining > 0 AND b.expiry_date >= CURDATE() THEN b.quantity_remaining ELSE 0 END), 0) AS avail_qty
        FROM product p LEFT JOIN batch b ON b.product_id = p.product_id
        GROUP BY p.product_id
        HAVING avail_qty BETWEEN 1 AND 5
    ) t"))['c'];

$out_of_stock_products = (int)mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) AS c FROM (
        SELECT p.product_id,
               COALESCE(SUM(CASE WHEN b.status='available' AND b.quantity_remaining > 0 AND b.expiry_date >= CURDATE() THEN b.quantity_remaining ELSE 0 END), 0) AS avail_qty
        FROM product p LEFT JOIN batch b ON b.product_id = p.product_id
        GROUP BY p.product_id
        HAVING avail_qty = 0
    ) t"))['c'];
?>

<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:20px; margin-bottom:30px;">
    <div class="card" style="border-left:4px solid #2ecc71;">
        <h3>TODAY'S SALES</h3>
        <div class="number" style="color:#2ecc71;">Rs.<?php echo number_format($today_sales, 2); ?></div>
        <div style="font-size:0.8rem; color:#666; margin-top:5px;">Total invoiced today</div>
    </div>
    <div class="card" style="border-left:4px solid #e67e22;">
        <h3>TOTAL RECEIVABLES</h3>
        <div class="number" style="color:#e67e22;">Rs.<?php echo number_format($total_receivables, 2); ?></div>
        <div style="font-size:0.8rem; color:#666; margin-top:5px;">Money owed by customers</div>
    </div>
    <div class="card" style="border-left:4px solid #e74c3c;">
        <h3>OVERDUE INVOICES</h3>
        <div class="number" style="color:#e74c3c;"><?php echo $overdue_count; ?></div>
        <div style="font-size:0.8rem; color:#666; margin-top:5px;">Past due &amp; unpaid</div>
    </div>
    <div class="card" style="border-left:4px solid #f1c40f;">
        <h3>LOW STOCK PRODUCTS</h3>
        <div class="number" style="color:#f1c40f;"><?php echo $low_stock_products; ?></div>
        <div style="font-size:0.8rem; color:#666; margin-top:5px;">5 or fewer units available</div>
    </div>
    <div class="card" style="border-left:4px solid #7f8c8d;">
        <h3>FINISHED / OUT OF STOCK</h3>
        <div class="number" style="color:#7f8c8d;"><?php echo $out_of_stock_products; ?></div>
        <div style="font-size:0.8rem; color:#666; margin-top:5px;">0 units available</div>
    </div>
    <div class="card" style="border-left:4px solid #3498db;">
        <h3>TOTAL PRODUCTS</h3>
        <div class="number" style="color:#3498db;"><?php echo $total_products; ?></div>
    </div>
    <div class="card" style="border-left:4px solid #9b59b6;">
        <h3>TOTAL CUSTOMERS</h3>
        <div class="number" style="color:#9b59b6;"><?php echo $total_customers; ?></div>
    </div>
</div>