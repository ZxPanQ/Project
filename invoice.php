<?php
session_start();
require_once 'db_connect.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }

$sales_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$invoice = mysqli_fetch_assoc(mysqli_query($conn, "SELECT s.*, c.business_name, c.address AS customer_address, c.phone AS customer_phone, c.vat_number AS customer_vat, u.full_name AS cashier_name
    FROM sales s JOIN customer c ON s.customer_id = c.customer_id JOIN user u ON s.user_id = u.user_id WHERE s.sales_id = '$sales_id'"));
if (!$invoice) die("Invoice not found.");

$items_q = mysqli_query($conn, "SELECT si.*, p.product_name, b.batch_number
    FROM sales_item si JOIN product p ON si.product_id = p.product_id
    LEFT JOIN batch b ON si.batch_id = b.batch_id WHERE si.sales_id = '$sales_id'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice <?php echo htmlspecialchars($invoice['invoice_number'] ?? 'N/A'); ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        body { background:#f4f6f9; padding:20px; font-family:Arial, sans-serif; }
        .invoice-box { max-width:800px; margin:auto; padding:30px; background:#fff; border-radius:8px; box-shadow:0 4px 10px rgba(0,0,0,0.1); }
        .header { display:flex; justify-content:space-between; border-bottom:2px solid #2c3e50; padding-bottom:20px; margin-bottom:20px; }
        .details { display:flex; justify-content:space-between; margin-bottom:30px; }
        .table-items { width:100%; border-collapse:collapse; margin-bottom:30px; }
        .table-items th, .table-items td { padding:10px; border-bottom:1px solid #ddd; text-align:left; }
        .totals { float:right; width:300px; }
        .totals-row { display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid #eee; }
        .totals-row.grand-total { font-size:1.2rem; font-weight:bold; border-top:2px solid #2c3e50; }
    </style>
</head>
<body>
    <div style="text-align:center; margin-bottom:20px;">
        <button onclick="window.print()" style="background:#8e44ad; color:white; padding:10px 20px; border:none; border-radius:4px; cursor:pointer;">Print</button>
        <button onclick="downloadPDF()" style="background:#2980b9; color:white; padding:10px 20px; border:none; border-radius:4px; cursor:pointer;">Download PDF</button>
        <button onclick="window.close()" style="background:#95a5a6; color:white; padding:10px 20px; border:none; border-radius:4px; cursor:pointer;">Close</button>
    </div>
    <div class="invoice-box" id="invoice-content">
        <div class="header">
            <div><h1>SHOPFLOW WHOLESALE</h1><p>123 Main Street, Kathmandu</p><p>Phone: 01-2345678</p></div>
            <div style="text-align:right;"><h2>INVOICE</h2><p><strong><?php echo htmlspecialchars($invoice['invoice_number'] ?? 'N/A'); ?></strong></p>
            <p>Date: <?php echo date('Y-m-d', strtotime($invoice['sales_date'])); ?></p></div>
        </div>
        <div class="details">
            <div><h4>Billed To:</h4><strong><?php echo htmlspecialchars($invoice['business_name']); ?></strong><br>
            <?php echo htmlspecialchars($invoice['customer_address'] ?? 'No address'); ?><br>
            Phone: <?php echo htmlspecialchars($invoice['customer_phone'] ?? 'N/A'); ?><br>
            VAT/PAN: <?php echo htmlspecialchars($invoice['customer_vat'] ?? 'N/A'); ?></div>
            <div style="text-align:right;"><h4>Payment Details:</h4><strong>Status: <?php echo strtoupper($invoice['payment_status'] ?? 'PAID'); ?></strong><br>
            Cashier: <?php echo htmlspecialchars($invoice['cashier_name']); ?></div>
        </div>
        <table class="table-items">
            <thead><tr><th>Item</th><th>Batch</th><th>Qty</th><th>Unit Price</th><th style="text-align:right;">Amount</th></tr></thead>
            <tbody>
            <?php while ($item = mysqli_fetch_assoc($items_q)): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                    <td><?php echo htmlspecialchars($item['batch_number'] ?? '—'); ?></td>
                    <td><?php echo $item['quantity']; ?></td>
                    <td>Rs. <?php echo number_format($item['unit_price'], 2); ?></td>
                    <td style="text-align:right;">Rs. <?php echo number_format($item['subtotal'], 2); ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
        <div style="overflow:hidden;">
            <div class="totals">
                <div class="totals-row"><span>Subtotal:</span><span>Rs. <?php echo number_format($invoice['subtotal'] ?? 0, 2); ?></span></div>
                <div class="totals-row"><span>VAT (<?php echo $invoice['tax_rate'] ?? 13; ?>%):</span><span>Rs. <?php echo number_format($invoice['tax_amount'] ?? 0, 2); ?></span></div>
                <div class="totals-row grand-total"><span>Total:</span><span>Rs. <?php echo number_format($invoice['total_amount'], 2); ?></span></div>
                <div class="totals-row" style="color:#2ecc71;"><span>Paid:</span><span>Rs. <?php echo number_format($invoice['amount_paid'] ?? 0, 2); ?></span></div>
            </div>
        </div>
    </div>
    <script>
    function downloadPDF() {
        html2pdf().set({ margin:0.5, filename:'Invoice_<?php echo $invoice['invoice_number'] ?? $sales_id; ?>.pdf', html2canvas:{scale:2}, jsPDF:{unit:'in', format:'letter', orientation:'portrait'} }).from(document.getElementById('invoice-content')).save();
    }
    </script>
</body>
</html>