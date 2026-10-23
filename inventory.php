<?php
$user_role = isset($_SESSION['role']) ? $_SESSION['role'] : 'staff';
$today_dt  = date('Y-m-d');
$soon_dt   = date('Y-m-d', strtotime('+14 days'));

// ============================================================
// ADMIN DELETE BATCH
// ============================================================
if (isset($_POST['delete_batch']) && $user_role === 'admin') {
    $batch_id = (int)$_POST['batch_id'];

    $sales_chk = mysqli_query($conn, "SELECT COUNT(*) AS c FROM sales_item WHERE batch_id = $batch_id");
    $sales_cnt = (int)mysqli_fetch_assoc($sales_chk)['c'];

    if ($sales_cnt > 0) {
        echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>
                Cannot delete this batch: it is referenced by <strong>{$sales_cnt}</strong> sales item(s). Delete is blocked to keep invoice history intact.
              </div>";
    } else {
        mysqli_begin_transaction($conn);
        try {
            $tq = mysqli_query($conn, "SELECT task_id FROM worker_task WHERE reference_type='batch' AND reference_id=$batch_id");
            $task_ids = [];
            while ($tr = mysqli_fetch_assoc($tq)) $task_ids[] = (int)$tr['task_id'];
            if (!empty($task_ids)) {
                $id_list = implode(',', $task_ids);
                mysqli_query($conn, "DELETE FROM task_result WHERE task_id IN ($id_list)");
                mysqli_query($conn, "DELETE FROM worker_task WHERE task_id IN ($id_list)");
            }

            mysqli_query($conn, "DELETE FROM batch WHERE batch_id = $batch_id");
            mysqli_commit($conn);

            echo "<div class='alert' style='background-color:#d4edda; color:#155724; padding:10px; margin-bottom:15px; border-radius:4px;'>
                    Batch deleted successfully.
                  </div>";
        } catch (Exception $e) {
            mysqli_rollback($conn);
            echo "<div class='alert' style='background-color:#f8d7da; color:#721c24; padding:10px; margin-bottom:15px; border-radius:4px;'>
                    Error deleting batch: " . htmlspecialchars($e->getMessage()) . "
                  </div>";
        }
    }
}

$sql = "
    SELECT b.*,
           p.product_name,
           p.unit_price      AS retail_price,
           p.wholesale_price AS wholesale_price,
           c.category_name,
           pi.unit_cost,
           pu.purchase_id,
           pu.purchase_date,
           pu.qty_ordered,
           pu.qty_received,
           pu.qty_rejected,
           pu.qc_status,
           sup.supplier_name,
           (b.quantity_remaining - b.reserved_qty) AS available
    FROM batch b
    JOIN product p ON b.product_id = p.product_id
    LEFT JOIN category c ON p.category_id = c.category_id
    LEFT JOIN purchase_item pi ON pi.purchase_item_id = b.purchase_item_id
    LEFT JOIN purchase pu ON pu.purchase_id = pi.purchase_id
    LEFT JOIN supplier sup ON sup.supplier_id = pu.supplier_id
    ORDER BY b.batch_id DESC
";
$batches = mysqli_query($conn, $sql);
?>

<div class="content-box">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
        <h3 style="margin:0;">Inventory Batches</h3>
        <div style="display:flex; gap:8px;">
            <a href="dashboard.php?page=inventory&print=1" target="_blank"
               class="btn" style="background-color:#8e44ad; text-decoration:none; padding:8px 14px; font-size:0.9rem;">
               📄 View / Print Report
            </a>
            <a href="dashboard.php?page=inventory&download=excel"
               class="btn" style="background-color:#27ae60; text-decoration:none; padding:8px 14px; font-size:0.9rem;">
               ⬇ Download Excel Report
            </a>
        </div>
    </div>
    <table style="width:100%; border-collapse:collapse;">
        <thead>
            <tr style="background:#f8f9fa; border-bottom:2px solid #dee2e6; text-align:left;">
                <th style="padding:10px;">Batch #</th>
                <th style="padding:10px;">Product</th>
                <th style="padding:10px;">Supplier / Bought</th>
                <th style="padding:10px;">Buy Cost</th>
                <th style="padding:10px;">Selling Price</th>
                <th style="padding:10px;">Qty (Rem / Res / Avail)</th>
                <th style="padding:10px;">Expiry</th>
                <th style="padding:10px;">Status</th>
                <?php if ($user_role === 'admin'): ?>
                <th style="padding:10px;">Action</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (mysqli_num_rows($batches) === 0): ?>
                <tr><td colspan="<?php echo $user_role === 'admin' ? '9' : '8'; ?>" style="text-align:center; color:#888; padding:15px;">No batches found.</td></tr>
            <?php else: while ($b = mysqli_fetch_assoc($batches)):
                $qty_rem   = (int)$b['quantity_remaining'];
                $reserved  = (int)$b['reserved_qty'];
                $available = max(0, $qty_rem - $reserved);
                $exp       = $b['expiry_date'];
                $b_status  = $b['status'] ?? 'available';
                $row_style = '';
                $badge_bg  = '#2ecc71';
                $badge_lbl = 'OK';

                if ($b_status === 'pending_inspection') {
                    $row_style = 'background:#fff8e1;';
                    $badge_bg = '#f39c12'; $badge_lbl = 'PENDING QC';
                } elseif ($b_status === 'rejected') {
                    $row_style = 'background:#fdecea;';
                    $badge_bg = '#e74c3c'; $badge_lbl = 'REJECTED';
                } elseif ($qty_rem <= 0 && $reserved <= 0) {
                    $row_style = 'background:#f4f6f9; color:#888;';
                    $badge_bg = '#7f8c8d'; $badge_lbl = 'FINISHED';
                } elseif ($available <= 0 && $reserved > 0) {
                    $row_style = 'background:#fff3e0;';
                    $badge_bg = '#e67e22'; $badge_lbl = 'ALL RESERVED';
                } elseif ($exp < $today_dt) {
                    $row_style = 'background:#fdecea;';
                    $badge_bg = '#e74c3c'; $badge_lbl = 'EXPIRED';
                } elseif ($exp <= $soon_dt) {
                    $row_style = 'background:#fff8e1;';
                    $days = (int)((strtotime($exp) - strtotime($today_dt)) / 86400);
                    $badge_bg = '#f39c12'; $badge_lbl = "EXPIRES IN {$days}d";
                } elseif ($available > 0 && $available <= 5) {
                    $badge_bg = '#3498db'; $badge_lbl = 'LOW STOCK';
                }

                $avail_col = $available > 0 ? '#27ae60' : '#e74c3c';
                $pdate     = $b['purchase_date'] ? date('Y-m-d H:i', strtotime($b['purchase_date'])) : '—';
                $buy_cost  = (float)($b['unit_cost'] ?? 0);
                $retail    = (float)($b['retail_price'] ?? 0);
                $wholesale = (float)($b['wholesale_price'] ?? 0);
            ?>
                <tr style="border-bottom:1px solid #dee2e6; <?php echo $row_style; ?>">
                    <td style="padding:10px;"><?php echo htmlspecialchars($b['batch_number']); ?></td>
                    <td style="padding:10px;">
                        <?php echo htmlspecialchars($b['product_name']); ?>
                        <?php if (!empty($b['category_name'])): ?>
                            <br><small style="color:#888;"><?php echo htmlspecialchars($b['category_name']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td style="padding:10px;">
                        <?php echo htmlspecialchars($b['supplier_name'] ?? '—'); ?>
                        <br><small style="color:#666;"><?php echo $pdate; ?></small>
                    </td>
                    <td style="padding:10px;">Rs. <?php echo number_format($buy_cost, 2); ?></td>
                    <td style="padding:10px;">
                        Retail: Rs. <?php echo number_format($retail, 2); ?><br>
                        <small style="color:#666;">Wholesale: Rs. <?php echo number_format($wholesale, 2); ?></small>
                    </td>
                    <td style="padding:10px;">
                        <?php echo $qty_rem; ?> / <?php echo $reserved; ?> / <strong style="color:<?php echo $avail_col; ?>;"><?php echo $available; ?></strong>
                    </td>
                    <td style="padding:10px;"><?php echo htmlspecialchars($exp); ?></td>
                    <td style="padding:10px;">
                        <span style="background:<?php echo $badge_bg; ?>; color:#fff; padding:3px 8px; border-radius:4px; font-size:0.8rem; font-weight:bold;">
                            <?php echo $badge_lbl; ?>
                        </span>
                    </td>
                    <?php if ($user_role === 'admin'): ?>
                    <td style="padding:10px;">
                        <form method="POST" onsubmit="return confirm('Delete batch <?php echo htmlspecialchars(addslashes($b['batch_number'])); ?> permanently?');" style="margin:0;">
                            <input type="hidden" name="batch_id" value="<?php echo (int)$b['batch_id']; ?>">
                            <button type="submit" name="delete_batch" class="btn" style="background-color:#e74c3c; color:#fff; border:none; padding:5px 10px; cursor:pointer; border-radius:4px;">Delete</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endwhile; endif; ?>
        </tbody>
    </table>
</div>