<?php
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    echo "<div class='content-box' style='color:#721c24; background:#f8d7da;'><h3>Access Denied</h3></div>";
    return;
}

$from_date = isset($_GET['from']) ? $_GET['from'] : date('Y-m-01');
$to_date   = isset($_GET['to']) ? $_GET['to'] : date('Y-m-d');

$summary = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(sales_id) AS total_invoices, SUM(subtotal) AS total_subtotal, SUM(tax_amount) AS total_tax, SUM(total_amount) AS total_sales, SUM(amount_paid) AS total_paid, SUM(total_amount - amount_paid) AS total_outstanding FROM sales WHERE DATE(sales_date) BETWEEN '$from_date' AND '$to_date'"));

$aging = mysqli_fetch_assoc(mysqli_query($conn, "SELECT
    SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) <= 0 THEN (total_amount - amount_paid) ELSE 0 END) AS current_due,
    SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 1 AND 30 THEN (total_amount - amount_paid) ELSE 0 END) AS days_1_30,
    SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 31 AND 60 THEN (total_amount - amount_paid) ELSE 0 END) AS days_31_60,
    SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 61 AND 90 THEN (total_amount - amount_paid) ELSE 0 END) AS days_61_90,
    SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) > 90 THEN (total_amount - amount_paid) ELSE 0 END) AS days_90_plus
    FROM sales WHERE payment_status != 'paid'"));
?>
<div class="content-box">
    <h3>Sales Summary</h3>
    <form method="GET" action="dashboard.php" style="display:flex; gap:15px; align-items:flex-end; margin-bottom:20px;">
        <input type="hidden" name="page" value="reports">
        <div><label>From</label><input type="date" name="from" value="<?php echo $from_date; ?>" required style="padding:8px;"></div>
        <div><label>To</label><input type="date" name="to" value="<?php echo $to_date; ?>" required style="padding:8px;"></div>
        <div><button type="submit" class="btn">Generate</button></div>
    </form>

    <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:15px;">
        <div class="card" style="border-top:4px solid #3498db;"><h3>TOTAL SALES</h3><div class="number" style="color:#3498db;">Rs. <?php echo number_format($summary['total_sales'] ?? 0, 2); ?></div><small><?php echo $summary['total_invoices'] ?? 0; ?> Invoices</small></div>
        <div class="card" style="border-top:4px solid #9b59b6;"><h3>TOTAL VAT</h3><div class="number" style="color:#9b59b6;">Rs. <?php echo number_format($summary['total_tax'] ?? 0, 2); ?></div></div>
        <div class="card" style="border-top:4px solid #2ecc71;"><h3>COLLECTED</h3><div class="number" style="color:#2ecc71;">Rs. <?php echo number_format($summary['total_paid'] ?? 0, 2); ?></div></div>
        <div class="card" style="border-top:4px solid #e74c3c;"><h3>OUTSTANDING</h3><div class="number" style="color:#e74c3c;">Rs. <?php echo number_format($summary['total_outstanding'] ?? 0, 2); ?></div></div>
    </div>
</div>

<div class="content-box">
    <h3>Accounts Receivable Aging</h3>
    <div style="display:grid; grid-template-columns:repeat(5, 1fr); gap:10px; margin-bottom:20px;">
        <div style="background:#e8f8f5; padding:15px; border-radius:5px; text-align:center;"><div>CURRENT</div><strong>Rs. <?php echo number_format($aging['current_due'] ?? 0, 2); ?></strong></div>
        <div style="background:#fff9e6; padding:15px; border-radius:5px; text-align:center;"><div>1-30 DAYS</div><strong>Rs. <?php echo number_format($aging['days_1_30'] ?? 0, 2); ?></strong></div>
        <div style="background:#fff3cd; padding:15px; border-radius:5px; text-align:center;"><div>31-60 DAYS</div><strong>Rs. <?php echo number_format($aging['days_31_60'] ?? 0, 2); ?></strong></div>
        <div style="background:#f8d7da; padding:15px; border-radius:5px; text-align:center;"><div>61-90 DAYS</div><strong>Rs. <?php echo number_format($aging['days_61_90'] ?? 0, 2); ?></strong></div>
        <div style="background:#e74c3c; color:#fff; padding:15px; border-radius:5px; text-align:center;"><div>90+ DAYS</div><strong>Rs. <?php echo number_format($aging['days_90_plus'] ?? 0, 2); ?></strong></div>
    </div>
</div>