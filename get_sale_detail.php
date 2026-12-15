<?php
/**
 * get_sale_detail.php
 * Returns JSON with transaction header + items for a given sale ID.
 * Called by logs.php via fetch("get_sale_detail.php?txn_id=X")
 */

session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['error' => 'Unauthorized']); exit();
}

include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

$sale_id = isset($_GET['txn_id']) ? (int)$_GET['txn_id'] : 0;
if (!$sale_id) {
    echo json_encode(['error' => 'Invalid sale ID']); exit();
}

// ── 1. Fetch sale header ───────────────────────────────────────────────────
$stmt = $conn->prepare("
    SELECT
        s.sale_id,
        s.total_amount,
        s.discount_percent,
        s.additional_fee,
        s.amount_paid,
        s.amount_change,
        s.created_at,
        u.full_name   AS cashier_name,
        c.name        AS customer_name
    FROM sales s
    LEFT JOIN users     u ON s.user_id = u.user_id
    LEFT JOIN customers c ON s.cust_id = c.cust_id
    WHERE s.sale_id = ?
    LIMIT 1
");

if (!$stmt) {
    echo json_encode(['error' => 'Query error: ' . $conn->error]); exit();
}

$stmt->bind_param("i", $sale_id);
$stmt->execute();
$sale = $stmt->get_result()->fetch_assoc();

if (!$sale) {
    echo json_encode(['error' => 'Sale not found']); exit();
}

// ── 2. Fetch line items ────────────────────────────────────────────────────
$stmt2 = $conn->prepare("
    SELECT
        si.quantity,
        si.unit_price,
        p.name  AS product_name,
        c.name  AS category
    FROM sale_items si
    JOIN products   p ON si.prod_id  = p.prod_id
    LEFT JOIN categories c ON p.cat_id = c.cat_id
    WHERE si.sale_id = ?
    ORDER BY si.item_id ASC
");

if (!$stmt2) {
    echo json_encode(['error' => 'Items query error: ' . $conn->error]); exit();
}

$stmt2->bind_param("i", $sale_id);
$stmt2->execute();
$result = $stmt2->get_result();

$items = [];
while ($row = $result->fetch_assoc()) {
    $items[] = $row;
}

// ── 3. Build payment_method label from amount_paid vs amount_change ────────
// Your sales table has no payment_method column, so we label it generically.
// If you add a payment_method column later, just add it to the SELECT above.
$sale['payment_method'] = 'Cash';   // default — update if you track this

echo json_encode([
    'transaction' => $sale,
    'items'       => $items,
]);
?>