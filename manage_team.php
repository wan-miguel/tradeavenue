<?php
session_start();
header('Content-Type: application/json');
include("db_connect.php");

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized Access']);
    exit();
}

function logger($conn, $type, $desc) {
    $user = $_SESSION['full_name'] ?? 'Admin';
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $type, $desc);
    $stmt->execute();
}

$ALLOWED_ROLES = ['admin', 'cashier', 'stocker', 'dss_analyst', 'security', 'supervisor'];

$action = $_POST['action'] ?? '';

// --- ACTION: ADD ---
if ($action === 'add') {
    $full_name      = $_POST['full_name']      ?? '';
    $username       = $_POST['username']       ?? '';
    $password       = $_POST['password']       ?? '';
    $role           = $_POST['role']           ?? 'cashier';
    $recovery_email = trim($_POST['recovery_email'] ?? '');

    if (!in_array($role, $ALLOWED_ROLES)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid role.']);
        exit();
    }

    if (empty($full_name) || empty($username) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'All fields are required']);
        exit();
    }

    // Validate recovery email format if provided
    if (!empty($recovery_email) && !filter_var($recovery_email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid recovery email format.']);
        exit();
    }

    // Check if username already exists
    $check = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
    $check->bind_param("s", $username);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Username already taken']);
        exit();
    }

    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $re = !empty($recovery_email) ? $recovery_email : null;

    $stmt = $conn->prepare("INSERT INTO users (full_name, username, password, role, recovery_email) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $full_name, $username, $hashed_password, $role, $re);

    if ($stmt->execute()) {
        logger($conn, "UPDATE", "Created new user account: $username ($role)");
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    }
    exit();
}

// --- ACTION: UPDATE ---
if ($action === 'update') {
    $user_id        = $_POST['user_id']        ?? '';
    $full_name      = $_POST['full_name']      ?? '';
    $username       = $_POST['username']       ?? '';
    $role           = $_POST['role']           ?? '';
    $new_password   = $_POST['password']       ?? '';
    $recovery_email = trim($_POST['recovery_email'] ?? '');

    if (empty($user_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Missing User ID']);
        exit();
    }

    if (!in_array($role, $ALLOWED_ROLES)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid role.']);
        exit();
    }

    // Validate recovery email format if provided
    if (!empty($recovery_email) && !filter_var($recovery_email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid recovery email format.']);
        exit();
    }

    $re = !empty($recovery_email) ? $recovery_email : null;

    if (!empty($new_password)) {
        $hashed_pass = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET full_name=?, username=?, password=?, role=?, recovery_email=? WHERE user_id=?");
        $stmt->bind_param("sssssi", $full_name, $username, $hashed_pass, $role, $re, $user_id);
        $log_msg = "Updated user $username and reset their password.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET full_name=?, username=?, role=?, recovery_email=? WHERE user_id=?");
        $stmt->bind_param("ssssi", $full_name, $username, $role, $re, $user_id);
        $log_msg = "Updated profile information for user: $username.";
    }

    if ($stmt->execute()) {
        logger($conn, "UPDATE", $log_msg);
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Update failed: ' . $conn->error]);
    }
    exit();
}

// --- ACTION: DELETE ---
if ($action === 'delete') {
    $id = $_POST['user_id'] ?? '';

    if (isset($_SESSION['user_id']) && $id == $_SESSION['user_id']) {
        echo json_encode(['status' => 'error', 'message' => 'Security Protocol: You cannot terminate your own account.']);
        exit();
    }

    $name_check = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
    $name_check->bind_param("i", $id);
    $name_check->execute();
    $res = $name_check->get_result()->fetch_assoc();
    $target_name = $res['username'] ?? "ID: $id";

    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        logger($conn, "DELETE", "Terminated user account: $target_name");
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to remove user.']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Invalid Request Action: ' . $action]);
?>