<?php
session_start();
header('Content-Type: application/json');
include("db_connect.php");

function logger($conn, $type, $desc) {
    $user = $_SESSION['full_name'] ?? 'System';
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $type, $desc);
    $stmt->execute();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data         = json_decode(file_get_contents('php://input'), true);
    $cart         = $data['cart'];
    $totalAmount  = $data['total'];
    $amountPaid   = $data['paid']     ?? 0;
    $amountChange = $data['change']   ?? 0;
    $discountPct  = $data['discount'] ?? 0;   // ← NEW
    $additionalFee= $data['fee']      ?? 0;   // ← NEW

    $userId = $_SESSION['user_id'] ?? null;
    $custId = (isset($data['cust_id']) && $data['cust_id'] > 0) ? $data['cust_id'] : null;

    $conn->begin_transaction();

    try {
        $stmt = $conn->prepare("
            INSERT INTO sales 
                (user_id, cust_id, total_amount, discount_percent, additional_fee, amount_paid, amount_change, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("iiddddd",
            $userId,
            $custId,
            $totalAmount,
            $discountPct,    // ← NEW
            $additionalFee,  // ← NEW
            $amountPaid,
            $amountChange
        );
        $stmt->execute();
        $saleId = $conn->insert_id;

        foreach ($cart as $item) {
            $stmtItem = $conn->prepare("INSERT INTO sale_items (sale_id, prod_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
            $stmtItem->bind_param("iiid", $saleId, $item['id'], $item['qty'], $item['price']);
            $stmtItem->execute();

            $stmtUpdate = $conn->prepare("UPDATE products SET stock = stock - ? WHERE prod_id = ?");
            $stmtUpdate->bind_param("ii", $item['qty'], $item['id']);
            $stmtUpdate->execute();
        }

        $discountLog = $discountPct > 0 ? ", Discount: {$discountPct}%" : "";
        $feeLog      = $additionalFee > 0 ? ", Fee: ₱" . number_format($additionalFee, 2) : "";
        logger($conn, "SALE", "Completed Sale #$saleId. Total: ₱" . number_format($totalAmount, 2) . $discountLog . $feeLog);

        $conn->commit();
        echo json_encode(['success' => true, 'message' => 'Sale completed!', 'sale_id' => $saleId]);

    } catch (Exception $e) {
        $conn->rollback();
        logger($conn, "ERROR", "Sale failed: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
}
?>