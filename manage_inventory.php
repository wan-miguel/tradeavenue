<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
include("db_connect.php");

// --- LOGGER FUNCTION ---
function logger($conn, $type, $desc) {
    $user = $_SESSION['full_name'] ?? 'Admin';
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_name, action_type, description) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $user, $type, $desc);
    $stmt->execute();
}

// --- HELPER: fetch current product snapshot BEFORE any mutation ---
function getProductSnapshot($conn, $prod_id) {
    $stmt = $conn->prepare("
        SELECT p.*, c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON p.cat_id = c.cat_id
        WHERE p.prod_id = ? LIMIT 1
    ");
    $stmt->bind_param("i", $prod_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

$action   = $_POST['action'] ?? '';
$userRole = $_SESSION['role'] ?? '';
$response = ['status' => 'error', 'message' => 'Action failed'];

if (!in_array($userRole, ['admin', 'cashier'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

try {

    // ── ADD / EDIT ──────────────────────────────────────────────────────────
    if ($action == 'add' || $action == 'edit') {

        if ($action == 'edit' && $userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can edit products.']);
            exit;
        }

        $name          = $_POST['name'];
        $cat_id        = (int)$_POST['cat_id'];
        $description   = $_POST['description'] ?? '';
        $cost          = $_POST['cost'];
        $price         = $_POST['price'];
        $stock         = (int)$_POST['stock'];
        $supplier_name = $_POST['supplier_name'] ?? '';
        $prod_id       = !empty($_POST['prod_id']) ? (int)$_POST['prod_id'] : null;

        $image_name = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $target_dir = "uploads/";
            if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
            $ext        = pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION);
            $image_name = time() . "_" . uniqid() . "." . $ext;
            move_uploaded_file($_FILES["image"]["tmp_name"], $target_dir . $image_name);
        }

        if ($action == 'add') {
            $stmt = $conn->prepare("INSERT INTO products (cat_id, name, description, supplier_name, price, cost, stock, image_path, is_deleted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");
            $img  = $image_name ?? 'default_prod.png';
            $stmt->bind_param("isssssis", $cat_id, $name, $description, $supplier_name, $price, $cost, $stock, $img);

            if ($stmt->execute()) {
                $new_id = $conn->insert_id;
                $desc = "Added new product: $name (ID: $new_id) | Price: ₱$price | Cost: ₱$cost | Stock: $stock | Supplier: $supplier_name";
                logger($conn, "UPDATE", $desc);
                $response = ['status' => 'success'];
            }

        } else {
            // ── Fetch OLD values BEFORE the update ──
            $old = getProductSnapshot($conn, $prod_id);

            if ($image_name) {
                $stmt = $conn->prepare("UPDATE products SET cat_id=?, name=?, description=?, supplier_name=?, price=?, cost=?, stock=?, image_path=? WHERE prod_id=?");
                $stmt->bind_param("issssdisi", $cat_id, $name, $description, $supplier_name, $price, $cost, $stock, $image_name, $prod_id);
            } else {
                $stmt = $conn->prepare("UPDATE products SET cat_id=?, name=?, description=?, supplier_name=?, price=?, cost=?, stock=? WHERE prod_id=?");
                $stmt->bind_param("issssdii", $cat_id, $name, $description, $supplier_name, $price, $cost, $stock, $prod_id);
            }

            if ($stmt->execute()) {
                $parts = ["Modified product: $name (ID: $prod_id)"];

                if ($old) {

                    // ── Price ──
                    if ((float)$old['price'] != (float)$price)
                        $parts[] = "Price: ₱{$old['price']} → ₱$price";
                    else
                        $parts[] = "Price: ₱$price";

                    // ── Cost ──
                    if ((float)$old['cost'] != (float)$cost)
                        $parts[] = "Cost: ₱{$old['cost']} → ₱$cost";
                    else
                        $parts[] = "Cost: ₱$cost";

                    // ── Stock ──
                    if ((int)$old['stock'] != (int)$stock)
                        $parts[] = "Stock: {$old['stock']} → $stock";
                    else
                        $parts[] = "Stock: $stock";

                    // ── Supplier ──
                    $oldSupplier = trim($old['supplier_name'] ?? '');
                    $newSupplier = trim($supplier_name);
                    if ($oldSupplier !== $newSupplier && ($oldSupplier !== '' || $newSupplier !== ''))
                        $parts[] = "Supplier: {$oldSupplier} → {$newSupplier}";
                    else
                        $parts[] = "Supplier: $newSupplier";

                    // ── Category ──
                    $oldCatName = trim($old['category_name'] ?? 'Unknown');
                    $catStmt = $conn->prepare("SELECT name FROM categories WHERE cat_id = ? LIMIT 1");
                    $catStmt->bind_param("i", $cat_id);
                    $catStmt->execute();
                    $catRow     = $catStmt->get_result()->fetch_assoc();
                    $newCatName = trim($catRow['name'] ?? 'Unknown');
                    if ($oldCatName !== $newCatName)
                        $parts[] = "Category: {$oldCatName} → {$newCatName}";
                    else
                        $parts[] = "Category: $newCatName";

                    // ── Name (only log if it changed) ──
                    $oldName = trim($old['name']);
                    $newName = trim($name);
                    if ($oldName !== $newName)
                        $parts[] = "Name: {$oldName} → {$newName}";

                } else {
                    // Fallback if snapshot unavailable
                    $parts[] = "Price: ₱$price";
                    $parts[] = "Cost: ₱$cost";
                    $parts[] = "Stock: $stock";
                    $parts[] = "Supplier: $supplier_name";
                }

                logger($conn, "UPDATE", implode(" | ", $parts));
                $response = ['status' => 'success'];
            }
        }
    }

    // ── ARCHIVE (soft delete) ───────────────────────────────────────────────
    if ($action == 'delete') {
        if ($userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can archive products.']);
            exit;
        }
        $prod_id = (int)$_POST['prod_id'];

        $old  = getProductSnapshot($conn, $prod_id);
        $stmt = $conn->prepare("UPDATE products SET is_deleted = 1 WHERE prod_id = ?");
        $stmt->bind_param("i", $prod_id);

        if ($stmt->execute()) {
            $pname = $old['name'] ?? 'Unknown';
            $desc  = "Archived product: $pname (ID: $prod_id) | Price: ₱{$old['price']} | Cost: ₱{$old['cost']} | Stock: {$old['stock']} | Supplier: " . ($old['supplier_name'] ?? '—') . " | Category: " . ($old['category_name'] ?? '—');
            logger($conn, "DELETE", $desc);
            $response = ['status' => 'success'];
        }
    }

    // ── CALENDAR NOTE ───────────────────────────────────────────────────────
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_calendar_note') {
        $noteDate = $_POST['note_date'];
        $noteText = trim($_POST['note_text']);

        if (empty($noteText)) {
            $stmt = $conn->prepare("DELETE FROM calendar_notes WHERE note_date = ?");
            $stmt->bind_param("s", $noteDate);
        } else {
            $stmt = $conn->prepare("INSERT INTO calendar_notes (note_date, note_text) VALUES (?, ?)
                                    ON DUPLICATE KEY UPDATE note_text = VALUES(note_text)");
            $stmt->bind_param("ss", $noteDate, $noteText);
        }

        echo json_encode($stmt->execute() ? ['status' => 'success'] : ['status' => 'error', 'message' => $conn->error]);
        exit;
    }

    // ── RESTORE ─────────────────────────────────────────────────────────────
    if ($action == 'restore') {
        if ($userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can restore archived products.']);
            exit;
        }
        $prod_id = (int)$_POST['prod_id'];
        $cat_id  = !empty($_POST['cat_id']) ? (int)$_POST['cat_id'] : null;

        $old = getProductSnapshot($conn, $prod_id);

        $updateStmt = $conn->prepare("UPDATE products SET is_deleted = 0, cat_id = COALESCE(?, cat_id) WHERE prod_id = ?");
        $updateStmt->bind_param("ii", $cat_id, $prod_id);

        if ($updateStmt->execute()) {
            $pname = $old['name'] ?? 'Unknown';
            $desc  = "Restored product: $pname (ID: $prod_id) from archives | Price: ₱{$old['price']} | Cost: ₱{$old['cost']} | Stock: {$old['stock']}";
            logger($conn, "UPDATE", $desc);
            $response = ['status' => 'success'];
        }
    }

    // ── PERMANENT DELETE ────────────────────────────────────────────────────
    if ($action == 'perm_delete') {
        if ($userRole !== 'admin') {
            echo json_encode(['status' => 'error', 'message' => 'Only admins can permanently delete products.']);
            exit;
        }
        $prod_id = (int)$_POST['prod_id'];

        $old = getProductSnapshot($conn, $prod_id);

        $imgStmt = $conn->prepare("SELECT image_path FROM products WHERE prod_id = ?");
        $imgStmt->bind_param("i", $prod_id);
        $imgStmt->execute();
        $imgRow = $imgStmt->get_result()->fetch_assoc();

        if (!empty($imgRow['image_path']) && $imgRow['image_path'] !== 'default_prod.png') {
            $filePath = "uploads/" . $imgRow['image_path'];
            if (file_exists($filePath)) unlink($filePath);
        }

        $stmt = $conn->prepare("DELETE FROM products WHERE prod_id = ?");
        $stmt->bind_param("i", $prod_id);

        if ($stmt->execute()) {
            $pname = $old['name'] ?? 'Unknown';
            $desc  = "Permanently deleted product: $pname (ID: $prod_id) | Price: ₱{$old['price']} | Cost: ₱{$old['cost']} | Stock: {$old['stock']} | Supplier: " . ($old['supplier_name'] ?? '—') . " | Category: " . ($old['category_name'] ?? '—');
            logger($conn, "DELETE", $desc);
            $response = ['status' => 'success'];
        }
    }

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

header('Content-Type: application/json');
echo json_encode($response);