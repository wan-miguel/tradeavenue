<?php
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$sale_id = intval($_GET['id'] ?? 0);
if (!$sale_id) die("Invalid receipt.");

// 1. Sale header — includes discount, fee, paid, change
$stmt = $conn->prepare("
    SELECT s.*, 
           u.full_name AS cashier, 
           c.name      AS customer_name,
           c.phone     AS customer_phone,
           c.email_address AS customer_email
    FROM sales s
    LEFT JOIN users     u ON s.user_id  = u.user_id
    LEFT JOIN customers c ON s.cust_id  = c.cust_id
    WHERE s.sale_id = ?
");
$stmt->bind_param("i", $sale_id);
$stmt->execute();
$sale = $stmt->get_result()->fetch_assoc();
if (!$sale) die("Transaction not found.");

// 2. Sale items
$item_stmt = $conn->prepare("
    SELECT si.quantity, si.unit_price, p.name AS product_name, p.image_path
    FROM sale_items si
    JOIN products p ON si.prod_id = p.prod_id
    WHERE si.sale_id = ?
");
$item_stmt->bind_param("i", $sale_id);
$item_stmt->execute();
$items = $item_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. Derived values
$subtotal       = array_sum(array_map(fn($i) => $i['unit_price'] * $i['quantity'], $items));
$total          = floatval($sale['total_amount']);
$paid           = floatval($sale['amount_paid']);
$change         = floatval($sale['amount_change']);
$discount_pct   = floatval($sale['discount_percent']);
$additional_fee = floatval($sale['additional_fee']);
$discount_amt   = round($subtotal * ($discount_pct / 100), 2);

// If you store discount/fee columns directly, use these instead:
// $discount_pct = floatval($sale['discount_percent'] ?? 0);
// $additional_fee = floatval($sale['additional_fee'] ?? 0);

$is_member      = !empty($sale['cust_id']) && $sale['cust_id'] > 0;
$points_earned  = $is_member ? floor($total / 100) : 0;
$item_count     = array_sum(array_column($items, 'quantity'));
$ref_no         = str_pad($sale_id, 8, '0', STR_PAD_LEFT);
$date_str       = date('F d, Y  h:i A', strtotime($sale['created_at']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Receipt #<?php echo $ref_no; ?></title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Courier New', Courier, monospace;
      background: #f0f0f0;
      display: flex;
      justify-content: center;
      align-items: flex-start;
      min-height: 100vh;
      padding: 30px 10px;
    }

    .receipt-wrap {
      background: #fff;
      width: 320px;
      padding: 0;
      border-radius: 4px;
      box-shadow: 0 4px 24px rgba(0,0,0,0.15);
      overflow: hidden;
    }

    /* ── Header band ── */
    .receipt-header {
      background: #168217;
      color: #fff;
      text-align: center;
      padding: 18px 16px 14px;
    }
    .receipt-header .brand {
      font-size: 13px;
      font-weight: 700;
      letter-spacing: 0.5px;
      line-height: 1.4;
      text-transform: uppercase;
    }
    .receipt-header .tagline {
      font-size: 9px;
      opacity: 0.8;
      letter-spacing: 1.5px;
      margin-top: 3px;
      text-transform: uppercase;
    }

    /* ── Body ── */
    .receipt-body { padding: 14px 16px; }

    /* Meta info */
    .meta-grid {
      display: grid;
      grid-template-columns: auto 1fr;
      gap: 2px 8px;
      font-size: 10.5px;
      margin-bottom: 10px;
    }
    .meta-grid .meta-key { color: #666; }
    .meta-grid .meta-val { color: #111; font-weight: 600; text-align: right; }

    /* Divider */
    .dash { border: none; border-top: 1px dashed #bbb; margin: 10px 0; }

    /* Items table */
    .items-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .items-table thead tr th {
      color: #555;
      font-size: 9.5px;
      letter-spacing: 0.8px;
      text-transform: uppercase;
      padding-bottom: 5px;
      border-bottom: 1px solid #ddd;
    }
    .items-table thead tr th:first-child { text-align: left; }
    .items-table thead tr th:not(:first-child) { text-align: right; }
    .items-table tbody tr td {
      padding: 5px 0;
      vertical-align: top;
      border-bottom: 1px dotted #eee;
    }
    .items-table tbody tr:last-child td { border-bottom: none; }
    .item-name { font-weight: 600; color: #111; line-height: 1.3; }
    .item-unit-price { font-size: 9.5px; color: #888; margin-top: 1px; }
    .item-qty  { text-align: right; color: #555; padding-right: 8px; }
    .item-total{ text-align: right; font-weight: 700; color: #168217; }

    /* Summary rows */
    .summary-table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .summary-table td { padding: 3px 0; }
    .summary-table .s-label { color: #555; }
    .summary-table .s-value { text-align: right; font-weight: 600; color: #111; }
    .summary-table .s-value.red    { color: #e74c3c; }
    .summary-table .s-value.green  { color: #168217; }

    /* Total band */
    .total-band {
      background: #f8f8f8;
      border: 1px dashed #ccc;
      border-radius: 6px;
      padding: 10px 14px;
      margin: 10px 0;
    }
    .total-band .t-main {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 15px;
      font-weight: 700;
      color: #111;
      margin-bottom: 6px;
    }
    .total-band .t-main .amount { color: #168217; font-size: 17px; }
    .total-band .t-sub {
      display: flex;
      justify-content: space-between;
      font-size: 10.5px;
      color: #666;
      margin-bottom: 2px;
    }
    .total-band .t-sub .val { font-weight: 600; color: #333; }

    /* Member / points zone */
    .member-zone {
      background: rgba(22,130,23,0.06);
      border: 1px solid rgba(22,130,23,0.2);
      border-radius: 6px;
      padding: 8px 12px;
      font-size: 10.5px;
      margin-bottom: 10px;
    }
    .member-zone .mz-row {
      display: flex;
      justify-content: space-between;
      margin-bottom: 2px;
    }
    .member-zone .mz-label { color: #555; }
    .member-zone .mz-val   { font-weight: 700; color: #168217; }

    /* Ref / barcode zone */
    .ref-zone {
      text-align: center;
      padding: 10px 0 4px;
    }
    .ref-zone .ref-num {
      font-size: 18px;
      letter-spacing: 6px;
      font-weight: 700;
      color: #111;
    }
    .ref-zone .ref-label {
      font-size: 9px;
      color: #aaa;
      letter-spacing: 2px;
      text-transform: uppercase;
      margin-top: 2px;
    }
    /* Fake barcode stripes */
    .barcode {
      display: flex;
      justify-content: center;
      align-items: flex-end;
      height: 36px;
      gap: 1.5px;
      margin: 8px auto 4px;
    }
    .barcode span {
      display: inline-block;
      background: #111;
      border-radius: 1px;
    }

    /* Footer */
    .receipt-footer {
      background: #168217;
      color: #fff;
      text-align: center;
      padding: 12px 16px;
      font-size: 10px;
      letter-spacing: 0.5px;
    }
    .receipt-footer .thanks {
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 1px;
      text-transform: uppercase;
      margin-bottom: 3px;
    }
    .receipt-footer .sub-msg { opacity: 0.8; font-size: 9px; }

    /* Reprint button */
    .no-print {
      padding: 14px 16px;
      background: #fff;
      border-top: 1px dashed #ddd;
    }
    .btn-reprint {
      width: 100%;
      padding: 10px;
      background: #168217;
      color: white;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-family: 'Courier New', monospace;
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 0.5px;
    }
    .btn-reprint:hover { background: #1a9e1b; }

    @page {
  margin: 0;
  size: 80mm auto;
}
@media print {
  body { background: #fff; padding: 0; }
  .receipt-wrap { box-shadow: none; border-radius: 0; }
  .no-print { display: none; }
}
  </style>
</head>
<body onload="window.print(); window.onafterprint = function(){ window.close(); }">

<div class="receipt-wrap">

  <!-- Header -->
  <div class="receipt-header">
    <div class="brand">TradeAvenue<br>Consumer Goods Trading</div>
    <div class="tagline">Official Receipt</div>
  </div>

  <div class="receipt-body">

    <!-- Meta -->
    <div class="meta-grid">
      <span class="meta-key">Ref No.</span>
      <span class="meta-val">#<?php echo $ref_no; ?></span>

      <span class="meta-key">Date</span>
      <span class="meta-val"><?php echo $date_str; ?></span>

      <span class="meta-key">Cashier</span>
      <span class="meta-val"><?php echo htmlspecialchars($sale['cashier']); ?></span>

      <span class="meta-key">Customer</span>
      <span class="meta-val">
        <?php echo $is_member
          ? htmlspecialchars($sale['customer_name'])
          : 'Walk-in Customer'; ?>
      </span>
    </div>

    <hr class="dash">

    <!-- Items -->
    <table class="items-table">
      <thead>
        <tr>
          <th>Item</th>
          <th style="text-align:right;padding-right:8px;">Qty</th>
          <th style="text-align:right;">Amount</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $row):
          $line_total = $row['unit_price'] * $row['quantity'];
        ?>
        <tr>
          <td>
            <div class="item-name"><?php echo htmlspecialchars($row['product_name']); ?></div>
            <div class="item-unit-price">@ ₱<?php echo number_format($row['unit_price'], 2); ?> each</div>
          </td>
          <td class="item-qty"><?php echo $row['quantity']; ?></td>
          <td class="item-total">₱<?php echo number_format($line_total, 2); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <hr class="dash">

    <!-- Summary -->
    <table class="summary-table">
      <tr>
        <td class="s-label">Subtotal (<?php echo $item_count; ?> item<?php echo $item_count !== 1 ? 's' : ''; ?>)</td>
        <td class="s-value">₱<?php echo number_format($subtotal, 2); ?></td>
      </tr>
      <?php if ($discount_pct > 0): ?>
      <tr>
        <td class="s-label">Discount (<?php echo $discount_pct; ?>%)</td>
        <td class="s-value red">- ₱<?php echo number_format($discount_amt, 2); ?></td>
      </tr>
      <?php endif; ?>
      <?php if ($additional_fee > 0): ?>
      <tr>
        <td class="s-label">Additional Fee</td>
        <td class="s-value">+ ₱<?php echo number_format($additional_fee, 2); ?></td>
      </tr>
      <?php endif; ?>
    </table>

    <!-- Total band -->
    <div class="total-band">
      <div class="t-main">
        <span>TOTAL</span>
        <span class="amount">₱<?php echo number_format($total, 2); ?></span>
      </div>
      <div class="t-sub">
        <span>Cash Paid</span>
        <span class="val">₱<?php echo number_format($paid, 2); ?></span>
      </div>
      <div class="t-sub">
        <span>Change</span>
        <span class="val">₱<?php echo number_format($change, 2); ?></span>
      </div>
    </div>

    <!-- Member loyalty zone (only shown for members) -->
    <?php if ($is_member): ?>
    <div class="member-zone">
      <div class="mz-row">
        <span class="mz-label">Member</span>
        <span class="mz-val"><?php echo htmlspecialchars($sale['customer_name']); ?></span>
      </div>
      <?php if (!empty($sale['customer_phone'])): ?>
      <div class="mz-row">
        <span class="mz-label">Phone</span>
        <span class="mz-val"><?php echo htmlspecialchars($sale['customer_phone']); ?></span>
      </div>
      <?php endif; ?>
      <div class="mz-row">
        <span class="mz-label">Points Earned</span>
        <span class="mz-val">+<?php echo $points_earned; ?> pts</span>
      </div>
    </div>
    <?php endif; ?>

    <!-- Ref / Barcode -->
    <div class="ref-zone">
      <div class="ref-num"><?php echo $ref_no; ?></div>
      <div class="ref-label">Transaction Reference</div>
      <div class="barcode" id="barcode"></div>
    </div>

  </div><!-- /receipt-body -->

  <!-- Footer -->
  <div class="receipt-footer">
    <div class="thanks">Thank You!</div>
    <div class="sub-msg">Please keep this receipt for your records.</div>
    <div class="sub-msg" style="margin-top:4px;">TradeAvenue &mdash; Your Trusted Store</div>
  </div>

  <!-- Reprint button (hidden on print) -->
  <div class="no-print">
    <button class="btn-reprint" onclick="window.print()">[ REPRINT RECEIPT ]</button>
  </div>

</div><!-- /receipt-wrap -->

<script>
// Generate a fake barcode from the ref number
(function() {
  const bc   = document.getElementById('barcode');
  const seed = '<?php echo $ref_no; ?>';
  const widths = [1,2,1,3,2,1,2,1,3,1,2,3,1,1,2,3,1,2,1,2,3,1,1,2,1,3,2,1,2,3,1,1,2,1,2,3];
  const heights= [28,36,28,44,28,44,36,28,44,28,36,44,28,36,44,36,28,44,28,36,44,28,44,36,28,44,36,28,36,44,28,36,28,44,36,44];
  for (let i = 0; i < widths.length; i++) {
    const bar = document.createElement('span');
    bar.style.width  = widths[i]  + 'px';
    bar.style.height = heights[i] + 'px';
    bc.appendChild(bar);
  }
})();
</script>
</body>
</html>