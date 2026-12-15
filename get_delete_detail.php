<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['error' => 'Unauthorized']); exit();
}

include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

$desc        = $_GET['desc']        ?? '';
$action_type = strtoupper($_GET['action_type'] ?? '');

// ══════════════════════════════════════════════════════════════════════════════
//  HELPERS
// ══════════════════════════════════════════════════════════════════════════════

function arrowPattern() {
    return '(?:\xe2\x86\x92|→|->)';
}

// BEFORE numeric value (left of arrow, or plain value)
function extractField($desc, $fieldNames) {
    $arrow = arrowPattern();
    foreach ((array)$fieldNames as $field) {
        $p = '/' . preg_quote($field, '/') . '[:\s]+[^\d]*([\d,]+\.?\d*)\s*' . $arrow . '/iu';
        if (preg_match($p, $desc, $m)) return str_replace(',', '', $m[1]);
        $p2 = '/' . preg_quote($field, '/') . '[:\s]+[^\d]*([\d,]+\.?\d*)/iu';
        if (preg_match($p2, $desc, $m)) return str_replace(',', '', $m[1]);
    }
    return null;
}

// AFTER numeric value (right of arrow)
function extractFieldAfter($desc, $fieldNames) {
    $arrow = arrowPattern();
    foreach ((array)$fieldNames as $field) {
        $p = '/' . preg_quote($field, '/') . '[:\s]+[^\d]*[\d,]+\.?\d*\s*' . $arrow . '\s*[^\d]*([\d,]+\.?\d*)/iu';
        if (preg_match($p, $desc, $m)) return str_replace(',', '', $m[1]);
    }
    return null;
}

// BEFORE text value (left of arrow, or plain text — stops at | or newline)
function extractText($desc, $fieldNames) {
    $arrow = arrowPattern();
    foreach ((array)$fieldNames as $field) {
        // Has arrow — take left side
        $p = '/' . preg_quote($field, '/') . '[:\s]+(.+?)\s*' . $arrow . '/iu';
        if (preg_match($p, $desc, $m)) {
            $val = trim($m[1]);
            if ($val !== '') return $val;
        }
        // No arrow — plain value, stop at | or newline
        $p2 = '/' . preg_quote($field, '/') . '[:\s]+([^|\n]+)/iu';
        if (preg_match($p2, $desc, $m)) {
            $val = trim($m[1]);
            if ($val !== '') return $val;
        }
    }
    return null;
}

// AFTER text value (right of arrow)
function extractTextAfter($desc, $fieldNames) {
    $arrow = arrowPattern();
    foreach ((array)$fieldNames as $field) {
        $p = '/' . preg_quote($field, '/') . '[:\s]+.+?\s*' . $arrow . '\s*([^|\n]+)/iu';
        if (preg_match($p, $desc, $m)) {
            $val = trim($m[1]);
            if ($val !== '') return $val;
        }
    }
    return null;
}

// ══════════════════════════════════════════════════════════════════════════════
//  PRODUCT
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/product/i', $desc)) {

    $prod_id = null;
    if (preg_match('/\(ID[:\s#]*(\d+)\)/i', $desc, $m)) {
        $prod_id = (int)$m[1];
    } elseif (preg_match('/(?:product\s+)?(?:id|#)[:\s#-]*(\d+)/i', $desc, $m)) {
        $prod_id = (int)$m[1];
    }

    $prod_name_hint = null;
    if (preg_match('/(?:product|Archived product|Modified product|Updated product|Added new product|Permanently deleted product|Restored product)[:\s]+([^(|]+?)(?:\s*[\(|]|$)/iu', $desc, $m)) {
        $candidate = trim($m[1]);
        if (!preg_match('/^(id|#|\d)/i', $candidate) && strlen($candidate) > 1) {
            $prod_name_hint = $candidate;
        }
    }

    // Parse every mutable field — before and after
    $snap_price       = extractField($desc,      ['Price', 'Unit Price', 'Selling Price']);
    $snap_price_to    = extractFieldAfter($desc, ['Price', 'Unit Price', 'Selling Price']);
    $snap_cost        = extractField($desc,      ['Cost', 'Cost Price']);
    $snap_cost_to     = extractFieldAfter($desc, ['Cost', 'Cost Price']);
    $snap_stock       = extractField($desc,      ['Stock', 'Qty', 'Quantity', 'Initial Stock']);
    $snap_stock_to    = extractFieldAfter($desc, ['Stock', 'Qty', 'Quantity']);
    $snap_supplier    = extractText($desc,       ['Supplier']);
    $snap_supplier_to = extractTextAfter($desc,  ['Supplier']);
    $snap_category    = extractText($desc,       ['Category', 'Cat']);
    $snap_category_to = extractTextAfter($desc,  ['Category', 'Cat']);
    $snap_name_to     = extractTextAfter($desc,  ['Name']);

    // Fetch live record for immutable fields only (name, image, description, is_deleted)
    $live = null;
    if ($prod_id) {
        $stmt = $conn->prepare("
            SELECT p.prod_id, p.name, p.description, p.image_path, p.is_deleted,
                   c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.cat_id = c.cat_id
            WHERE p.prod_id = ? LIMIT 1
        ");
        $stmt->bind_param("i", $prod_id);
        $stmt->execute();
        $live = $stmt->get_result()->fetch_assoc();
    }
    if (!$live && $prod_name_hint) {
        $stmt = $conn->prepare("
            SELECT p.prod_id, p.name, p.description, p.image_path, p.is_deleted,
                   c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON p.cat_id = c.cat_id
            WHERE p.name LIKE ? LIMIT 1
        ");
        $like = '%' . $prod_name_hint . '%';
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $live = $stmt->get_result()->fetch_assoc();
    }

    // Mutable fields ALWAYS from snapshot — never from live DB
    $product = [
        'prod_id'       => $live['prod_id']    ?? $prod_id,
        'name'          => $live['name']        ?? $prod_name_hint ?? 'Unknown Product',
        'description'   => $live['description'] ?? null,
        'image_path'    => $live['image_path']  ?? null,
        'is_deleted'    => $live['is_deleted']  ?? null,
        'price'         => $snap_price          ?? '—',
        'cost'          => $snap_cost           ?? '—',
        'stock'         => $snap_stock !== null ? (int)$snap_stock : '—',
        'supplier_name' => $snap_supplier       ?? '—',
        'category_name' => $snap_category       ?? ($live['category_name'] ?? '—'),
    ];

    echo json_encode([
        'type'           => 'product',
        'record'         => $product,
        'desc'           => $desc,
        'price_after'    => $snap_price_to,
        'cost_after'     => $snap_cost_to,
        'stock_after'    => $snap_stock_to,
        'supplier_after' => $snap_supplier_to,
        'category_after' => $snap_category_to,
        'name_after'     => $snap_name_to,
        'from_snapshot'  => ($snap_price !== null || $snap_stock !== null),
    ]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  CUSTOMER / MEMBER
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/customer|member/i', $desc)) {

    $cust_id = null; $cust_name = null;
    if (preg_match('/\(ID[:\s#]*(\d+)\)/i', $desc, $m))                        $cust_id = (int)$m[1];
    elseif (preg_match('/(?:customer|member)\s+id[:\s#-]+(\d+)/i', $desc, $m)) $cust_id = (int)$m[1];
    elseif (preg_match('/id[:\s#]+(\d+)/i', $desc, $m))                        $cust_id = (int)$m[1];
    if (preg_match('/(?:member|customer)[:\s]+([^(|]+?)(?:\s*[\(|]|$)/i', $desc, $m)) {
        $candidate = trim($m[1]);
        if (!preg_match('/^(id|#|\d)/i', $candidate) && strlen($candidate) > 1) $cust_name = $candidate;
    }

    $snap_email  = extractText($desc,  ['Email']);
    $snap_phone  = extractText($desc,  ['Phone', 'Contact']);
    $snap_points = extractField($desc, ['Points']);

    $customer = null;
    if ($cust_id) { $stmt = $conn->prepare("SELECT * FROM customers WHERE cust_id = ? LIMIT 1"); $stmt->bind_param("i", $cust_id); $stmt->execute(); $customer = $stmt->get_result()->fetch_assoc(); }
    if (!$customer && $cust_name) { $stmt = $conn->prepare("SELECT * FROM customers WHERE name LIKE ? LIMIT 1"); $like = '%'.$cust_name.'%'; $stmt->bind_param("s", $like); $stmt->execute(); $customer = $stmt->get_result()->fetch_assoc(); }

    if (!$customer) {
        $customer = ['cust_id' => $cust_id, 'name' => $cust_name ?? 'Unknown Member', 'email_address' => $snap_email, 'phone' => $snap_phone, 'points' => $snap_points, 'created_at' => null];
    } else {
        if ($snap_email  !== null) $customer['email_address'] = $snap_email;
        if ($snap_phone  !== null) $customer['phone']         = $snap_phone;
        if ($snap_points !== null) $customer['points']        = $snap_points;
    }

    echo json_encode(['type' => 'customer', 'record' => $customer, 'desc' => $desc]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  USER ACCOUNT
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/user\s+account|user account/i', $desc)) {

    $user_name_extracted = null;
    if (preg_match('/user\s+account[:\s]+([^(|]+?)(?:\s*[\(|]|$)/i', $desc, $m)) $user_name_extracted = trim($m[1]);
    $role_hint = null;
    if (preg_match('/\((\w+)\)/', $desc, $m)) $role_hint = $m[1];

    $user = null;
    if ($user_name_extracted) {
        $stmt = $conn->prepare("SELECT user_id, username, full_name, role, last_login, created_at FROM users WHERE full_name LIKE ? OR username LIKE ? LIMIT 1");
        $like = '%'.$user_name_extracted.'%';
        $stmt->bind_param("ss", $like, $like);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    }

    echo json_encode(['type' => 'user', 'record' => $user, 'name_hint' => $user_name_extracted, 'role_hint' => $role_hint, 'desc' => $desc]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  CATEGORY
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/categor/i', $desc)) {

    $cat_name = null;
    if (preg_match('/categor[y\w]*[:\s]+([^(|]+?)(?:\s*[\(|]|$)/i', $desc, $m)) $cat_name = trim($m[1]);

    $category = null;
    if ($cat_name) {
        $stmt = $conn->prepare("SELECT * FROM categories WHERE name LIKE ? LIMIT 1");
        $like = '%'.$cat_name.'%';
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $category = $stmt->get_result()->fetch_assoc();
    }

    $product_count = 0;
    if ($category) {
        $stmt2 = $conn->prepare("SELECT COUNT(*) as cnt FROM products WHERE cat_id = ?");
        $stmt2->bind_param("i", $category['cat_id']);
        $stmt2->execute();
        $product_count = (int)$stmt2->get_result()->fetch_assoc()['cnt'];
    }

    echo json_encode(['type' => 'category', 'record' => $category, 'product_count' => $product_count, 'name_hint' => $cat_name, 'desc' => $desc]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  CALENDAR NOTE
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/note|calendar/i', $desc)) {

    $note_date = null;
    if (preg_match('/(\d{4}-\d{2}-\d{2})/', $desc, $m)) $note_date = $m[1];

    $note = null;
    if ($note_date) {
        $stmt = $conn->prepare("SELECT * FROM calendar_notes WHERE note_date = ? LIMIT 1");
        $stmt->bind_param("s", $note_date);
        $stmt->execute();
        $note = $stmt->get_result()->fetch_assoc();
    }

    echo json_encode(['type' => 'calendar_note', 'record' => $note, 'date_hint' => $note_date, 'desc' => $desc]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  PROFILE UPDATE
// ══════════════════════════════════════════════════════════════════════════════
if (preg_match('/profile/i', $desc)) {

    $user_name_extracted = null;
    if (preg_match('/for\s+user[:\s]+([^.|]+)/i', $desc, $m)) $user_name_extracted = trim($m[1]);

    $user = null;
    if ($user_name_extracted) {
        $stmt = $conn->prepare("SELECT user_id, username, full_name, role, last_login, created_at FROM users WHERE full_name LIKE ? OR username LIKE ? LIMIT 1");
        $like = '%'.$user_name_extracted.'%';
        $stmt->bind_param("ss", $like, $like);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
    }

    echo json_encode(['type' => 'user', 'record' => $user, 'name_hint' => $user_name_extracted, 'desc' => $desc]);
    exit();
}

// ══════════════════════════════════════════════════════════════════════════════
//  FALLBACK
// ══════════════════════════════════════════════════════════════════════════════
echo json_encode(['type' => 'unknown', 'record' => null, 'desc' => $desc]);