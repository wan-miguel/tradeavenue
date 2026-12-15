<?php
session_start();
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

header('Content-Type: application/json');

$result = $conn->query("
    SELECT COUNT(*) as txn_count, COALESCE(SUM(total_amount), 0) as revenue
    FROM sales
    WHERE DATE(created_at) = CURDATE()
")->fetch_assoc();

echo json_encode([
    'revenue'   => floatval($result['revenue']),
    'txn_count' => intval($result['txn_count'])
]);