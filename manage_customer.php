<?php
session_start();
include("db_connect.php");
$method = $_SERVER['REQUEST_METHOD'];
$data = json_decode(file_get_contents('php://input'), true);

function logger($conn, $type, $desc) {
    $user = $_SESSION['full_name'] ?? 'System';
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $type, $desc);
    $stmt->execute();
}

if ($method === 'POST') {
    $id = $data['id'];
    $name = $data['name'];
    $email = $data['email']; // Dinagdag ito para makuha ang email mula sa frontend
    $phone = $data['phone'];

    if ($id) { // Update existing member
        $stmt = $conn->prepare("UPDATE customers SET name=?, email_address=?, phone=? WHERE cust_id=?");
        $stmt->bind_param("sssi", $name, $email, $phone, $id);
        $action_text = "Updated member details: $name (ID: $id)";
    } else { // Insert new member
        $stmt = $conn->prepare("INSERT INTO customers (name, email_address, phone) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $name, $email, $phone);
        $action_text = "Registered new member: $name";
    }
    
    if($stmt->execute()) {
        logger($conn, "UPDATE", $action_text);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => $conn->error]);
    }

} elseif ($method === 'DELETE') {
    $id = $data['id'];
    logger($conn, "DELETE", "Removed customer ID: $id from directory");
    $conn->query("DELETE FROM customers WHERE cust_id = $id");
    echo json_encode(['success' => true]);
}
?>