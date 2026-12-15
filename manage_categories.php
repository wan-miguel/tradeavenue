<?php
session_start();
header('Content-Type: application/json');
include("db_connect.php");

function logger($conn, $type, $desc) {
    $user = $_SESSION['full_name'] ?? 'Admin';
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $type, $desc);
    $stmt->execute();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'] ?? 'add';
    $userRole = $_SESSION['role'] ?? '';

    if (!in_array($userRole, ['admin', 'cashier'])) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }

    // --- EDIT ---
    if ($action === 'edit') {
        if ($userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can edit categories.']);
            exit;
        }
        $cat_id = intval($_POST['cat_id'] ?? 0);
        $name   = trim($_POST['cat_name'] ?? '');
        $icon   = $_POST['cat_icon'] ?? 'bx-package';

        if (empty($name)) { echo json_encode(['status' => 'error', 'message' => 'Category name is required.']); exit; }
        if (!$cat_id)     { echo json_encode(['status' => 'error', 'message' => 'Invalid category ID.']);       exit; }

        // Duplicate check — exclude the category being edited
        $check = $conn->prepare("SELECT cat_id FROM categories WHERE LOWER(name) = LOWER(?) AND cat_id != ?");
        $check->bind_param("si", $name, $cat_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            echo json_encode(['status' => 'error', 'message' => "Category \"$name\" already exists."]);
            exit;
        }

        $stmt = $conn->prepare("UPDATE categories SET name = ?, icon = ? WHERE cat_id = ?");
        $stmt->bind_param("ssi", $name, $icon, $cat_id);

        if ($stmt->execute()) {
            logger($conn, "UPDATE", "Updated category ID: $cat_id to \"$name\"");
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        }
        exit;
    }

    // --- DELETE ---
    if ($action === 'delete') {
        if ($userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can delete categories.']);
            exit;
        }
        $cat_id = intval($_POST['cat_id']);

        $getName = $conn->prepare("SELECT name FROM categories WHERE cat_id = ?");
        $getName->bind_param("i", $cat_id);
        $getName->execute();
        $cat_name = $getName->get_result()->fetch_assoc()['name'] ?? "Unknown ID: $cat_id";

        $stmt = $conn->prepare("DELETE FROM categories WHERE cat_id = ?");
        $stmt->bind_param("i", $cat_id);

        if ($stmt->execute()) {
            logger($conn, "DELETE", "Removed category: $cat_name");
            echo json_encode(['status' => 'success']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: Could not delete category.']);
        }
        exit;
    }

    // --- ADD ---
    $name = trim($_POST['cat_name'] ?? '');
    $icon = $_POST['cat_icon'] ?? 'bx-package';

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Category name is required.']);
        exit;
    }

    // Check for duplicate name (case-insensitive)
    $check = $conn->prepare("SELECT cat_id FROM categories WHERE LOWER(name) = LOWER(?)");
    $check->bind_param("s", $name);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => "Category \"$name\" already exists."]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO categories (name, icon) VALUES (?, ?)");
    $stmt->bind_param("ss", $name, $icon);

    if ($stmt->execute()) {
        logger($conn, "UPDATE", "Created new category: $name");
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
}
?>