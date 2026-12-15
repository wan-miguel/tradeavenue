<?php
session_start();
header('Content-Type: application/json');

include("db_connect.php");

if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'System connection failed']);
    exit();
}

function logger($conn, $name, $type, $desc) {
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $name, $type, $desc);
    $stmt->execute();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user_input = $_POST['username'];
    $pass_input = $_POST['password'];

    $stmt = $conn->prepare("SELECT user_id, password, role, full_name, profile_image FROM users WHERE username = ?");
    $stmt->bind_param("s", $user_input);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        if (password_verify($pass_input, $row['password'])) {

            $updateLogin = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
            $updateLogin->bind_param("i", $row['user_id']);
            $updateLogin->execute();

            $_SESSION['user_id']       = $row['user_id'];
            $_SESSION['username']      = $user_input;
            $_SESSION['role']          = $row['role'];
            $_SESSION['full_name']     = $row['full_name'];
            $_SESSION['profile_image'] = $row['profile_image'] ?? null;

            logger($conn, $row['full_name'], "AUTH", "User logged in successfully.");

            // ── Role → Dashboard map ──────────────────────────────────
            $roleRedirects = [
                'admin'        => 'admindashboard.php',
                'cashier'      => 'cashierdashboard.php',
                'stocker'      => 'stockerdashboard.php',
                'supervisor'   => 'supervisordashboard.php',
                'dss_analyst'  => 'dssanalystdashboard.php',
                'security'     => 'securitydashboard.php',
            ];

            $redirect = $roleRedirects[$row['role']] ?? 'unauthorized.php';
            echo json_encode(['status' => 'success', 'redirect' => $redirect]);

        } else {
            logger($conn, "System", "SECURITY", "Failed login attempt: Invalid password for user '$user_input'");

            if ($pass_input === $row['password']) {
                echo json_encode(['status' => 'error', 'message' => 'Security Update Required: Please ask Admin to reset your password.']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Invalid Password']);
            }
        }
    } else {
        logger($conn, "System", "SECURITY", "Failed login attempt: Username '$user_input' not found.");
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
    }
    exit();
}