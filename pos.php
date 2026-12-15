<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','cashier','supervisor'])) {
    header("Location: Login.php"); exit();
}
$displayName = $_SESSION['full_name'];
$roleTitle = ucfirst($_SESSION['role']);

$categories_res = $conn->query("SELECT * FROM categories ORDER BY name ASC");
$categories = [];
while($cat = $categories_res->fetch_assoc()){ $categories[] = $cat; }

$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
$ur = $uq->get_result();
if ($row = $ur->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }
$profileImg = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image'] : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_pix'])) {
    $target_dir = "uploads/"; if (!file_exists($target_dir)) { mkdir($target_dir, 0777, true); }
    $ext = pathinfo($_FILES["profile_pix"]["name"], PATHINFO_EXTENSION);
    $tfile = $target_dir . "profile_" . $_SESSION['user_id'] . "." . $ext;
    if (move_uploaded_file($_FILES["profile_pix"]["tmp_name"], $tfile)) {
        $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE user_id = ?");
        $stmt->bind_param("si", $tfile, $_SESSION['user_id']); $stmt->execute();
        $_SESSION['profile_image'] = $tfile;
    }
}

$productList_all = $conn->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id = c.cat_id ORDER BY p.name ASC");
$productList = [];
while($row = $productList_all->fetch_assoc()) { $productList[] = $row; }

$customers_res = $conn->query("SELECT * FROM customers ORDER BY name ASC");
$customers = [];
while($c = $customers_res->fetch_assoc()){ $customers[] = $c; }

$products = $conn->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id = c.cat_id WHERE p.stock > 0 AND p.is_deleted != 1 ORDER BY p.name ASC");

if(in_array($_SESSION['role']??'', ['admin','cashier','stocker'])){
$notifications = [];
foreach($productList as $p) {
    if($p['stock'] <= 0)     $notifications[] = ["icon"=>"bx-error-circle",     "text"=>$p['name'], "sub"=>"Out of stock",           "type"=>"critical", "prod_id"=>$p['prod_id']];
    elseif($p['stock'] < 10) $notifications[] = ["icon"=>"bx-alarm-exclamation","text"=>$p['name'], "sub"=>$p['stock']." units left", "type"=>"low",      "prod_id"=>$p['prod_id']];
}
} else { $notifications = []; }
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/><meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>TradeAvenue | POS</title>
  <link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
  <style>
    /* ══ TOKENS — mirrored from admindashboard ══ */
    :root {
      --G:#168217; --GL:rgba(22,130,23,.13); --GB:rgba(22,130,23,.32);
      --bg:#070a07; --sf:#0d110d; --sf2:#161c16;
      --card:rgba(255,255,255,.044); --cardH:rgba(255,255,255,.074);
      --bd:rgba(255,255,255,.085); --bdH:rgba(22,130,23,.50);
      --tx:#f0f0f0; --tx2:rgba(255,255,255,.65); --tx3:rgba(255,255,255,.38);
      --D:#f04040; --DL:rgba(240,64,64,.11); --DB:rgba(240,64,64,.28);
      --Y:#f59e0b; --YL:rgba(245,158,11,.11); --YB:rgba(245,158,11,.28);
      --B:#3b82f6; --BL:rgba(59,130,246,.11); --BB:rgba(59,130,246,.28);
      --P:#8b5cf6; --PL:rgba(139,92,246,.11); --PB:rgba(139,92,246,.28);
      --mbg:#0d110d; --r:13px; --rs:8px;
      --sh:0 4px 20px rgba(0,0,0,.40); --shl:0 10px 44px rgba(0,0,0,.52);
      /* legacy aliases kept so existing component CSS still works */
      --xbox-green:#168217; --bg-dark:#070a07;
      --card-bg:rgba(255,255,255,0.044); --card-border:rgba(255,255,255,0.085);
      --text-main:#f0f0f0; --text-dim:rgba(255,255,255,0.65);
      --danger:#f04040; --pos-green:#2ecc71;
      --bg-gradient-color:rgba(22,130,23,0.09);
      --input-bg:#161c16; --input-border:rgba(255,255,255,0.12);
      --modal-bg:#0d110d; --surface-1:#161c16; --surface-2:#1e261e; --surface-3:#2a342a;
      --sidebar-bg:#0d110d;
    }
    body.light-mode {
      --G:#168217; --GL:rgba(22,130,23,.10); --GB:rgba(22,130,23,.30);
      --bg:#eff1ef; --sf:#fff; --sf2:#edf0ed;
      --card:rgba(0,0,0,.034); --cardH:rgba(0,0,0,.060);
      --bd:rgba(0,0,0,.095); --bdH:rgba(22,130,23,.45);
      --tx:#0e1a0e; --tx2:#3a4f3a; --tx3:#7a907a;
      --D:#c92a2a; --DL:rgba(201,42,42,.09); --DB:rgba(201,42,42,.25);
      --Y:#a05c00; --YL:rgba(160,92,0,.09); --YB:rgba(160,92,0,.25);
      --B:#1a47c8; --BL:rgba(26,71,200,.09); --BB:rgba(26,71,200,.25);
      --P:#5b21b6; --PL:rgba(91,33,182,.09); --PB:rgba(91,33,182,.25);
      --mbg:#fff; --sh:0 4px 18px rgba(0,0,0,.10); --shl:0 10px 38px rgba(0,0,0,.15);
      --bg-dark:#eff1ef; --text-main:#0e1a0e; --text-dim:#3a4f3a;
      --card-bg:rgba(0,0,0,.034); --card-border:rgba(0,0,0,.095);
      --bg-gradient-color:rgba(22,130,23,0.05);
      --input-bg:#ffffff; --input-border:rgba(0,0,0,0.15);
      --modal-bg:#ffffff; --surface-1:#e8ece8; --surface-2:#dde2dd; --surface-3:#ccd2cc;
      --sidebar-bg:#fff;
    }
    *,*::before,*::after { box-sizing:border-box; margin:0; padding:0; transition:background-color 0.35s ease,border-color 0.35s ease,color 0.35s ease,box-shadow 0.35s ease; }
    .nav-sidebar { transition:width 0.3s cubic-bezier(0.4,0,0.2,1),background-color 0.35s ease,border-color 0.35s ease !important; }
    .nav-label { transition:opacity 0.2s ease !important; }
    .cart-title-icon { transition:transform 0.15s ease,background-color 0.35s ease !important; }

    body { font-family:'Poppins',sans-serif; background:var(--bg); background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%); color:var(--tx); height:100vh; display:flex; flex-direction:column; overflow:hidden; padding-left:70px; font-size:15px; line-height:1.5; }

    /* ── FONT SIZE SCALING — only scales the product panel, cart is always full size ── */
    .product-container { transition:zoom 0.15s ease, background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease; }
    html.fs-n2 .product-container { zoom:0.82; }
    html.fs-n1 .product-container { zoom:0.91; }
    html.fs-1  .product-container { zoom:1.08; }
    html.fs-2  .product-container { zoom:1.15; }
    html.fs-3  .product-container { zoom:1.22; }
    html.fs-4  .product-container { zoom:1.30; }
    /* Sidebar and cart are NEVER zoomed */
    .nav-sidebar, .cart-sidebar { zoom:1 !important; }

    /* ── SIDEBAR ── */
    .nav-sidebar { position:fixed; top:0; left:0; width:70px; height:100vh; background:var(--sf); backdrop-filter:blur(12px); z-index:900; display:flex; flex-direction:column; gap:8px; border-right:1px solid var(--bd); overflow-y:auto; overflow-x:hidden; white-space:nowrap; scrollbar-width:none; }
    .nav-sidebar::-webkit-scrollbar { display:none; }
    .nav-sidebar::before { content:""; position:absolute; right:0; top:0; height:100%; width:2px; background:linear-gradient(to bottom,transparent,var(--xbox-green),transparent); opacity:.8; z-index:10000; pointer-events:none; }
    .nav-sidebar:hover { width:240px; border-right:1px solid var(--G); box-shadow:10px 0 30px rgba(0,0,0,.5); }
    .sidebar-logo { display:flex; align-items:center; padding:20px 23px; height:70px; margin-bottom:10px; }
    .sidebar-logo img { width:24px; min-width:24px; filter:drop-shadow(0 0 5px var(--xbox-green)); }
    .sidebar-item { width:100%; height:50px; display:flex; align-items:center; padding:0 23px; text-decoration:none; color:var(--text-dim); transition:all .2s; position:relative; }
    .sidebar-item i { font-size:22px; min-width:24px; text-align:center; }
    .nav-label { opacity:0; margin-left:18px; font-size:14px; font-weight:500; letter-spacing:.5px; color:inherit; }
    .nav-sidebar:hover .nav-label { opacity:1; }
    .sidebar-item.active { color:var(--G); background:var(--GL); }
    .sidebar-item.active::after { content:""; position:absolute; left:0; width:3px; height:60%; background:var(--G); box-shadow:0 0 8px var(--GB); border-radius:0 4px 4px 0; }
    .sidebar-item:hover { color:var(--G); background:var(--GL); }

    /* ── TOP BAR — exact admindashboard style ── */
    .topbar { display:flex; align-items:center; justify-content:space-between; padding:14px 30px; border-bottom:1px solid var(--bd); background:var(--sf); flex-shrink:0; gap:14px; }
    .profile-group { display:flex; align-items:center; gap:11px; }
    .avatar-slot { width:42px; height:42px; border-radius:50%; background:var(--G); border:2px solid var(--GB); cursor:pointer; overflow:hidden; flex-shrink:0; transition:.2s; }
    .avatar-slot:hover { transform:scale(1.08); border-color:var(--G); }
    .avatar-slot img { width:100%; height:100%; object-fit:cover; }
    .pname { font-size:15px; font-weight:700; color:var(--tx); }
    .prole { font-size:12px; color:var(--tx2); font-weight:500; margin-top:1px; }
    /* Center chip cluster */
    .tbc { display:flex; align-items:center; gap:9px; flex-wrap:nowrap; }
    /* POS activity pill */
    .spill { display:flex; align-items:center; gap:8px; padding:7px 16px; border-radius:30px; background:var(--GL); border:1px solid var(--GB); }
    .sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:pulse 2s infinite; flex-shrink:0; }
    .slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
    /* System status chips — admindashboard .chip */
    .sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
    .sys-chip i { font-size:15px; }
    @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:0.4;} }
    .online { color:var(--G); }
    .offline { color:var(--D); }
    .charging { color:var(--G); animation:pulse 2s infinite; }
    /* Search bar */
    .search-area { flex:0 1 300px; position:relative; }
    .search-area input { width:100%; padding:8px 36px 8px 36px; border-radius:30px; border:1px solid var(--bd); background:var(--sf2); color:var(--tx); outline:none; font-family:'Poppins',sans-serif; font-size:13px; transition:.2s; }
    .search-area input:focus { border-color:var(--G); background:var(--cardH); }
    .search-area input::placeholder { color:var(--tx3); }
    .search-area i.search-icon { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; }
    .search-area i.refresh-btn { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:var(--tx3); cursor:pointer; transition:0.3s; }
    .search-area i.refresh-btn:hover { color:var(--G); }
    .search-area i.refresh-btn.spinning { animation:spin 1s linear infinite; color:var(--G); }
    @keyframes spin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
    .refresh-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.72); display:none; flex-direction:column; justify-content:center; align-items:center; z-index:4000; backdrop-filter:blur(6px); }
    .refresh-overlay.active { display:flex; }
    /* Action buttons — admindashboard .nb */
    .action-icons { display:flex; gap:6px; align-items:center; position:relative; }
    .nav-btn { background:none; border:1px solid transparent; color:var(--tx2); font-size:20px; cursor:pointer; width:38px; height:38px; border-radius:9px; display:flex; align-items:center; justify-content:center; transition:.18s; position:relative; }
    .nav-btn:hover { color:var(--G); background:var(--GL); border-color:var(--GB); }
    .notif-badge { position:absolute; top:5px; right:5px; width:8px; height:8px; background:var(--D); border-radius:50%; border:2px solid var(--sf); }

    /* ── DROPDOWNS ── */
    .dropdown { position:absolute; top:48px; right:0; width:306px; background:var(--mbg); border:1px solid var(--bd); border-radius:var(--r); display:none; flex-direction:column; z-index:1200; box-shadow:var(--shl); overflow:hidden; }
    .dropdown.active { display:flex; }
    .dropdown-header { padding:12px 16px; font-size:11px; font-weight:700; letter-spacing:1.1px; text-transform:uppercase; border-bottom:1px solid var(--bd); color:var(--tx2); display:flex; align-items:center; justify-content:space-between; }
    .dropdown-header span { color:var(--G); }
    .dropdown-item { padding:12px 18px; display:flex; align-items:center; gap:11px; color:var(--tx2); text-decoration:none; font-size:14px; font-weight:500; transition:.15s; }
    .dropdown-item:hover { background:var(--GL); color:var(--tx); }
    .notif-item { display:flex; align-items:center; gap:10px; padding:10px 14px; text-decoration:none; border-bottom:1px solid var(--bd); transition:background .15s; }
    .notif-item:last-child { border-bottom:none; }
    .notif-item:hover { background:var(--card); }
    .notif-item:hover .notif-arrow { opacity:1; transform:translateX(0); }
    .notif-icon-wrap { width:36px; height:36px; border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0; }
    .notif-icon-wrap.critical { background:rgba(255,62,62,.12); border:1px solid rgba(255,62,62,.25); color:var(--danger); }
    .notif-icon-wrap.low { background:rgba(241,196,15,.1); border:1px solid rgba(241,196,15,.25); color:#f1c40f; }
    .notif-icon-wrap.ok { background:rgba(22,130,23,.12); border:1px solid rgba(22,130,23,.25); color:var(--xbox-green); }
    .notif-text-group { flex:1; min-width:0; }
    .notif-name { font-size:13px; font-weight:600; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .notif-sub { font-size:11px; color:var(--text-dim); margin-top:1px; }
    .notif-arrow { font-size:16px; color:var(--text-dim); opacity:0; transform:translateX(-4px); transition:opacity .18s,transform .18s; flex-shrink:0; }
    .notif-scroll { max-height:280px; overflow-y:auto; }
    .notif-scroll::-webkit-scrollbar { width:3px; }
    .notif-scroll::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:3px; }
    .notif-footer { padding:9px 14px; border-top:1px solid var(--card-border); }
    .notif-footer a { display:flex; align-items:center; justify-content:center; gap:6px; font-size:13px; font-weight:600; color:var(--xbox-green); text-decoration:none; padding:7px; border-radius:8px; transition:background .18s; }
    .notif-footer a:hover { background:rgba(22,130,23,.1); }

    /* ── CATEGORY PICKER ── */
    .cat-bar { display:flex; align-items:center; gap:10px; margin-top:14px; margin-bottom:12px; }

    /* Trigger button */
    .cat-trigger { display:flex; align-items:center; gap:8px; padding:7px 16px 7px 12px; border-radius:22px; border:1px solid var(--bd); background:var(--card); color:var(--tx2); font-family:'Poppins',sans-serif; font-size:13px; font-weight:600; cursor:pointer; outline:none; transition:border-color .2s,background .2s,box-shadow .2s,color .2s; white-space:nowrap; flex-shrink:0; }
    .cat-trigger:hover { border-color:var(--GB); background:var(--cardH); color:var(--tx); }
    .cat-trigger.open, .cat-trigger.has-filter { border-color:var(--G); background:var(--GL); color:var(--G); box-shadow:0 0 0 3px var(--GL); }
    .cat-trigger i.ct-icon { font-size:16px; color:var(--G); }
    .cat-trigger i.ct-arrow { font-size:15px; color:var(--tx3); transition:transform .22s; margin-left:2px; }
    .cat-trigger.open i.ct-arrow { transform:rotate(180deg); }
    .cat-trigger-label { max-width:160px; overflow:hidden; text-overflow:ellipsis; }

    /* Clear pill */
    .cat-clear-pill { display:none; align-items:center; gap:5px; padding:5px 11px; border-radius:20px; background:var(--GL); border:1px solid var(--GB); font-size:11px; font-weight:700; color:var(--G); cursor:pointer; white-space:nowrap; transition:background .15s; }
    .cat-clear-pill:hover { background:var(--GB); }
    .cat-clear-pill.visible { display:flex; }
    .cat-clear-pill i { font-size:13px; }

    /* Floating panel */
    .cat-panel { position:absolute; top:calc(100% + 8px); left:0; width:380px; background:var(--mbg); border:1px solid var(--bd); border-radius:16px; box-shadow:0 16px 48px rgba(0,0,0,.55); z-index:3000; overflow:hidden;
      opacity:0; transform:translateY(-6px) scale(0.98); pointer-events:none; transition:opacity .18s ease,transform .18s ease; }
    .cat-panel.open { opacity:1; transform:translateY(0) scale(1); pointer-events:all; }
    .cat-panel-head { padding:14px 16px 10px; border-bottom:1px solid var(--bd); }
    .cat-panel-title { font-size:11px; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:var(--tx3); margin-bottom:9px; }
    .cat-search-wrap { position:relative; }
    .cat-search-wrap i { position:absolute; left:10px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; pointer-events:none; }
    .cat-search { width:100%; padding:7px 10px 7px 32px; border-radius:10px; border:1px solid var(--bd); background:var(--sf2); color:var(--tx); font-family:'Poppins',sans-serif; font-size:12px; outline:none; transition:border-color .18s; }
    .cat-search:focus { border-color:var(--G); }
    .cat-search::placeholder { color:var(--tx3); }

    /* "All Items" banner inside panel */
    .cat-all-tile { display:flex; align-items:center; gap:10px; margin:10px 14px 0; padding:9px 14px; border-radius:10px; border:1px solid var(--bd); cursor:pointer; background:var(--card); transition:background .15s,border-color .15s; }
    .cat-all-tile:hover { background:var(--cardH); border-color:var(--GB); }
    .cat-all-tile.active { background:var(--G); border-color:var(--G); }
    .cat-all-tile.active .cat-all-label, .cat-all-tile.active .cat-all-count { color:#fff; }
    .cat-all-icon { width:32px; height:32px; border-radius:8px; background:var(--GL); display:flex; align-items:center; justify-content:center; font-size:16px; color:var(--G); flex-shrink:0; }
    .cat-all-tile.active .cat-all-icon { background:rgba(255,255,255,.2); color:#fff; }
    .cat-all-label { font-size:13px; font-weight:700; color:var(--tx); flex:1; }
    .cat-all-count { font-size:11px; font-weight:600; color:var(--tx3); background:var(--card); padding:2px 8px; border-radius:10px; }
    .cat-all-tile.active .cat-all-count { background:rgba(255,255,255,.2); color:#fff; }

    /* Grid of category tiles */
    .cat-grid-wrap { padding:10px 14px 14px; max-height:260px; overflow-y:auto; scrollbar-width:thin; scrollbar-color:var(--bd) transparent; }
    .cat-grid-wrap::-webkit-scrollbar { width:4px; }
    .cat-grid-wrap::-webkit-scrollbar-thumb { background:var(--bd); border-radius:4px; }
    .cat-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:7px; }
    .cat-tile { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; padding:10px 6px; border-radius:11px; border:1px solid var(--bd); background:var(--card); cursor:pointer; text-align:center; transition:background .15s,border-color .15s,transform .12s; position:relative; }
    .cat-tile:hover { background:var(--cardH); border-color:var(--GB); transform:translateY(-1px); }
    .cat-tile.active { background:var(--GL); border-color:var(--G); }
    .cat-tile-check { position:absolute; top:5px; right:5px; width:16px; height:16px; border-radius:50%; background:var(--G); display:none; align-items:center; justify-content:center; font-size:9px; color:#fff; }
    .cat-tile.active .cat-tile-check { display:flex; }
    .cat-tile-icon { width:34px; height:34px; border-radius:9px; background:var(--sf2); display:flex; align-items:center; justify-content:center; font-size:17px; color:var(--tx2); flex-shrink:0; transition:background .15s,color .15s; }
    .cat-tile.active .cat-tile-icon { background:var(--G); color:#fff; }
    .cat-tile-name { font-size:10.5px; font-weight:600; color:var(--tx2); line-height:1.3; word-break:break-word; }
    .cat-tile.active .cat-tile-name { color:var(--G); }
    .cat-tile-count { font-size:9.5px; color:var(--tx3); font-weight:500; }
    .cat-tile.active .cat-tile-count { color:var(--G); opacity:.8; }
    .cat-no-results { text-align:center; padding:24px 10px; color:var(--tx3); font-size:12px; }
    /* Multi-select footer inside panel */
    .cat-panel-footer { padding:10px 14px 12px; border-top:1px solid var(--bd); display:flex; align-items:center; justify-content:space-between; gap:8px; }
    .cat-selected-count { font-size:11px; font-weight:700; color:var(--tx3); }
    .cat-selected-count span { color:var(--G); }
    .cat-apply-btn { padding:7px 18px; border-radius:10px; background:var(--G); color:#fff; border:none; font-family:'Poppins',sans-serif; font-size:12px; font-weight:700; cursor:pointer; transition:opacity .15s; }
    .cat-apply-btn:hover { opacity:.85; }
    .cat-clear-sel-btn { padding:7px 12px; border-radius:10px; background:none; color:var(--tx2); border:1px solid var(--bd); font-family:'Poppins',sans-serif; font-size:12px; font-weight:600; cursor:pointer; transition:border-color .15s,color .15s; }
    .cat-clear-sel-btn:hover { border-color:var(--D); color:var(--D); }

    /* Anchor wrapper so panel positions relative to trigger */
    .cat-picker-wrap { position:relative; }

    /* ── TOOLBAR ── */
    .products-toolbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
    .view-toggle { display:flex; gap:4px; }
    .view-btn { background:var(--card); border:1px solid var(--bd); color:var(--tx2); padding:7px 10px; border-radius:7px; cursor:pointer; font-size:16px; display:flex; align-items:center; }
    .view-btn.active,.view-btn:hover { background:var(--G); color:white; border-color:var(--G); }
    .pagination-container { display:flex; align-items:center; gap:6px; }
    .page-btn { background:var(--card); border:1px solid var(--bd); color:var(--tx); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px; }
    .page-btn:hover:not(:disabled) { border-color:var(--G); color:var(--G); }
    .page-btn:disabled { opacity:0.3; cursor:not-allowed; }
    .page-info { font-size:12px; color:var(--text-dim); }

    /* ── PRODUCT GRID ── */
    .product-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(155px,1fr)); gap:10px; width:100%; box-sizing:border-box; }
    .product-card { background:var(--card-bg); border-radius:13px; padding:13px 11px; position:relative; border:1px solid var(--card-border); text-align:center; display:flex; flex-direction:column; justify-content:space-between; cursor:default; }
    .product-card:hover { border-color:rgba(22,130,23,0.45); transform:translateY(-2px); box-shadow:var(--sh); }

    /* Bigger, more visible stock badge */
    .stock-badge { position:absolute; top:8px; right:8px; background:var(--GL); color:var(--G); padding:3px 9px; border-radius:8px; font-size:11px; font-weight:800; border:1px solid var(--GB); letter-spacing:0.2px; }
    .stock-badge.low { background:var(--DL); color:var(--D); border-color:var(--DB); }

    .prod-img-zone { width:56px; height:56px; border-radius:10px; background:var(--surface-1); margin:6px auto 8px; display:flex; align-items:center; justify-content:center; overflow:hidden; border:1px solid var(--card-border); }
    .prod-img-zone img { width:100%; height:100%; object-fit:contain; padding:4px; }
    .prod-img-zone i { font-size:26px; color:var(--text-dim); }
    .product-card h4 { font-size:13px; font-weight:700; color:var(--text-main); margin-bottom:3px; line-height:1.35; }
    .product-card .cat-label { font-size:12px; color:var(--text-dim); margin-bottom:6px; }
    .product-card .price { color:var(--G); font-weight:800; font-size:17px; margin-bottom:8px; }
    .add-to-cart-btn { width:100%; padding:9px; background:var(--GL); border:1px solid var(--GB); border-radius:8px; color:var(--G); font-size:12px; font-weight:700; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:5px; }
    .add-to-cart-btn:hover { background:var(--G); color:white; border-color:var(--G); box-shadow:0 3px 10px rgba(22,130,23,0.3); }

    /* ── LIST VIEW ── */
    .product-grid.view-list { display:grid; grid-template-columns:repeat(2,1fr); gap:7px; }
    .product-grid.view-list .product-card { display:flex; flex-direction:row; align-items:center; padding:10px 12px; text-align:left; gap:9px; border-radius:10px; overflow:hidden; }
    .product-grid.view-list .prod-card-body { flex:1; min-width:0; }
    .product-grid.view-list .product-card h4 { font-size:14px; white-space:normal; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; margin-bottom:2px; line-height:1.25; }
    .product-grid.view-list .cat-label { font-size:12px; }
    .product-grid.view-list .price { font-size:15px; font-weight:800; margin-bottom:0; white-space:nowrap; flex-shrink:1; }
    .product-grid.view-list .add-to-cart-btn { width:auto; padding:8px 14px; white-space:nowrap; flex-shrink:0; border-radius:7px; font-size:12px; }
    .product-grid.view-list .stock-badge { position:static; flex-shrink:0; font-size:11px; padding:3px 8px; }

    /* ── CART SIDEBAR ── */
    .cart-sidebar { background:var(--sf); border-left:1px solid var(--bd); display:flex; flex-direction:column; height:100%; overflow:hidden; min-height:0; }
    .cart-header { padding:14px 16px 11px; border-bottom:1px solid var(--card-border); background:linear-gradient(135deg,var(--GL) 0%,transparent 60%); flex-shrink:0; }
    .cart-items-list { flex:1 1 0; overflow-y:auto; padding:9px 14px; min-height:0; }
    .cart-header-top { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
    .cart-title { display:flex; align-items:center; gap:9px; }
    .cart-title-icon { width:32px; height:32px; border-radius:9px; background:var(--GL); border:1px solid var(--GB); display:flex; align-items:center; justify-content:center; font-size:15px; color:var(--G); }
    .cart-title h2 { font-size:14px; font-weight:700; color:var(--tx); margin:0; }
    .cart-title p { font-size:11px; color:var(--tx2); letter-spacing:0.4px; margin:1px 0 0; }
    .cart-clear-btn { display:flex; align-items:center; gap:4px; padding:5px 9px; border-radius:7px; font-size:11px; font-weight:600; background:var(--DL); border:1px solid var(--DB); color:var(--D); cursor:pointer; font-family:'Poppins',sans-serif; }
    .cart-clear-btn:hover { background:var(--D); color:white; border-color:var(--D); }
    .cart-customer-label { font-size:11px; color:var(--tx2); font-weight:600; letter-spacing:0.5px; text-transform:uppercase; margin-bottom:5px; }
    .cart-customer-zone { position:relative; }
    .cart-customer-input-row { display:flex; gap:5px; }
    .cart-customer-input { flex:1; padding:7px 10px; background:var(--sf2); border:1px solid var(--bd); color:var(--tx); border-radius:8px; outline:none; font-family:'Poppins',sans-serif; font-size:12px; }
    .cart-customer-input:focus { border-color:var(--G); }
    .cart-customer-input::placeholder { color:var(--tx3); }
    .cart-cust-clear { background:var(--sf2); border:1px solid var(--bd); color:var(--tx2); padding:0 10px; border-radius:7px; cursor:pointer; font-size:15px; }
    .cart-cust-clear:hover { color:var(--D); border-color:var(--D); }
    #memberResults { position:absolute; top:calc(100% + 3px); left:0; right:0; background:var(--mbg); border:1px solid var(--bd); border-radius:10px; z-index:100; display:none; max-height:170px; overflow-y:auto; box-shadow:var(--shl); }
    .member-result-item { padding:9px 12px; cursor:pointer; border-bottom:1px solid var(--bd); font-size:13px; }
    .member-result-item:last-child { border-bottom:none; }
    .member-result-item:hover { background:var(--GL); }
    .member-result-item strong { color:var(--tx); display:block; margin-bottom:1px; }
    .member-result-item small { color:var(--tx2); }
    .selected-member-badge { margin-top:5px; font-size:12px; color:var(--tx2); font-weight:600; display:flex; align-items:center; gap:4px; }
    .cart-items-list::-webkit-scrollbar { width:4px; }
    .cart-items-list::-webkit-scrollbar-thumb { background:var(--GB); border-radius:10px; }
    .empty-cart-msg { text-align:center; padding:40px 20px; color:var(--tx2); }
    .empty-cart-msg i { font-size:42px; color:var(--GL); display:block; margin-bottom:10px; }
    .empty-cart-msg p { font-size:14px; font-weight:600; color:var(--tx); margin-bottom:3px; }
    .empty-cart-msg small { font-size:12px; }
    .cart-row { display:flex; align-items:center; gap:8px; padding:9px 11px; border-radius:10px; margin-bottom:6px; background:var(--card); border:1px solid var(--bd); }
    .cart-row:hover { border-color:var(--GB); }
    .cart-row-info { flex:1; min-width:0; }
    .cart-row-info h5 { font-size:14px; font-weight:600; color:var(--tx); margin-bottom:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cart-row-info span { color:var(--G); font-size:13px; font-weight:700; }
    .qty-control { display:flex; align-items:center; gap:4px; flex-shrink:0; }
    .qty-control button { background:var(--sf2); border:1px solid var(--bd); color:var(--tx2); cursor:pointer; font-size:14px; width:24px; height:24px; border-radius:5px; display:flex; align-items:center; justify-content:center; }
    .qty-control button:hover { background:var(--G); color:white; border-color:var(--G); }
    .qty-control input { width:36px; text-align:center; background:var(--sf2); border:1px solid var(--bd); color:var(--tx); border-radius:5px; font-size:12px; padding:2px; font-family:'Poppins',sans-serif; }
    .qty-control input:focus { outline:none; border-color:var(--G); }

    /* ── CART SUMMARY ── */
    .cart-summary { padding:10px 14px 14px; border-top:1px solid var(--bd); flex-shrink:0; background:var(--sf); }
    .summary-row { display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; }
    .summary-label { font-size:12px; color:var(--tx2); font-weight:500; }
    .summary-value { font-size:13px; color:var(--tx); font-weight:600; }
    .summary-input { width:90px; background:var(--sf2); border:1px solid var(--bd); color:var(--tx); padding:5px 8px; border-radius:7px; text-align:right; font-size:13px; font-family:'Poppins',sans-serif; outline:none; }
    .summary-input:focus { border-color:var(--G); box-shadow:0 0 0 2px var(--GL); }
    .summary-divider { height:1px; background:var(--bd); margin:7px 0; }
    .total-row { display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; }
    .total-label { font-size:14px; font-weight:700; color:var(--tx); }
    .total-value { font-size:22px; font-weight:800; color:var(--G); }
    .change-row { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
    .change-label { font-size:12px; color:var(--tx2); }
    .change-value { font-size:15px; font-weight:700; color:var(--G); }
    .btn-complete { width:100%; padding:12px; background:linear-gradient(135deg,#168217,#1ca31d); border:none; border-radius:10px; color:white; font-weight:700; font-size:14px; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:8px; box-shadow:0 4px 14px rgba(22,130,23,0.3); }
    .btn-complete:hover { filter:brightness(1.1); transform:translateY(-2px); box-shadow:0 7px 18px rgba(22,130,23,0.4); }
    .btn-complete:disabled { opacity:0.6; pointer-events:none; }

    ::-webkit-scrollbar { width:5px; }
    ::-webkit-scrollbar-track { background:transparent; }
    ::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:10px; }
    ::-webkit-scrollbar-thumb:hover { background:var(--xbox-green); }
    @keyframes modalPop { from{opacity:0;transform:scale(0.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }
    .confirm-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:3000; backdrop-filter:blur(10px); }
    .confirm-overlay.active { display:flex; }
    .confirm-box { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:20px; width:360px; padding:0; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); text-align:center; }
    .confirm-box-icon-zone { padding:30px 24px 16px; background:linear-gradient(160deg,rgba(22,130,23,0.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.danger-zone { background:linear-gradient(160deg,rgba(255,62,62,0.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.yellow-zone { background:linear-gradient(160deg,rgba(241,196,15,0.08) 0%,transparent 60%); }
    .confirm-icon-ring { width:64px; height:64px; border-radius:50%; margin:0 auto 14px; display:flex; align-items:center; justify-content:center; font-size:28px; }
    .confirm-icon-ring.green { background:rgba(22,130,23,0.15); border:2px solid rgba(22,130,23,0.35); color:var(--xbox-green); }
    .confirm-icon-ring.red { background:rgba(255,62,62,0.12); border:2px solid rgba(255,62,62,0.3); color:var(--danger); }
    .confirm-icon-ring.yellow { background:rgba(241,196,15,0.12); border:2px solid rgba(241,196,15,0.3); color:#f1c40f; }
    .confirm-box h4 { font-size:17px; font-weight:700; color:var(--text-main); margin-bottom:7px; }
    .confirm-box p { font-size:13px; color:var(--text-dim); line-height:1.55; padding:0 4px; }
    .confirm-btn-group { display:flex; gap:10px; padding:16px 24px 22px; }
    .confirm-btn { flex:1; padding:11px; border-radius:10px; border:none; cursor:pointer; font-weight:600; font-size:13px; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:6px; }
    .btn-yes { background:var(--xbox-green); color:white; }
    .btn-yes:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(22,130,23,0.4); }
    .btn-no { background:var(--card-bg); color:var(--text-dim); border:1px solid var(--card-border) !important; }
    .btn-no:hover { background:var(--surface-2); color:var(--text-main); }
    .btn-danger { background:var(--danger); color:white; }
    .btn-danger:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(255,62,62,0.4); }
    .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:2000; backdrop-filter:blur(8px); }
    .modal-overlay.active { display:flex; }
    .profile-modal { background:var(--modal-bg); width:340px; border-radius:24px; border:1px solid var(--card-border); overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }
    .profile-modal-banner { height:80px; background:linear-gradient(135deg,#0d4f0e 0%,#168217 50%,#1fa820 100%); }
    .profile-modal-body { padding:0 26px 24px; text-align:center; }
    .modal-close { display:none; }
    .profile-large-avatar { width:84px; height:84px; border-radius:50%; border:4px solid var(--modal-bg); overflow:hidden; position:relative; cursor:pointer; margin:-42px auto 12px; box-shadow:0 6px 20px rgba(0,0,0,0.3); }
    .profile-large-avatar img { width:100%; height:100%; object-fit:cover; }
    .avatar-hint { position:absolute; bottom:0; width:100%; background:rgba(0,0,0,0.65); font-size:9px; color:#fff; padding:4px 0; opacity:0; transition:opacity 0.2s; text-align:center; letter-spacing:0.5px; }
    .profile-large-avatar:hover .avatar-hint { opacity:1; }
    .profile-large-avatar:hover { box-shadow:0 6px 20px rgba(22,130,23,0.4); }
    .profile-modal-body h2 { font-size:17px; font-weight:700; margin-bottom:4px; color:var(--text-main); }
    .profile-role-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 12px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; margin-bottom:18px; background:rgba(22,130,23,0.12); color:var(--xbox-green); border:1px solid rgba(22,130,23,0.25); }
    .profile-modal-close-btn { width:100%; padding:10px; border-radius:10px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; }
    .profile-modal-close-btn:hover { background:var(--surface-2); color:var(--text-main); }
    .sale-success-modal { background:var(--modal-bg); width:420px; border-radius:20px; border:1px solid var(--card-border); overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }
    .sale-success-header { padding:28px 28px 18px; background:linear-gradient(160deg,rgba(22,130,23,0.12) 0%,transparent 65%); text-align:center; border-bottom:1px solid var(--card-border); }
    .sale-success-icon { width:68px; height:68px; border-radius:50%; margin:0 auto 14px; background:rgba(22,130,23,0.15); border:2px solid rgba(22,130,23,0.35); display:flex; align-items:center; justify-content:center; font-size:30px; color:var(--xbox-green); }
    .sale-success-header h2 { font-size:19px; font-weight:700; color:var(--text-main); margin-bottom:5px; }
    .sale-success-header p { font-size:13px; color:var(--text-dim); }
    .sale-success-body { padding:18px 24px; }
    .sale-summary-card { background:var(--card-bg); border:1px dashed var(--card-border); border-radius:12px; padding:16px 18px; margin-bottom:18px; }
    .sale-summary-line { display:flex; justify-content:space-between; align-items:center; margin-bottom:9px; font-size:13px; }
    .sale-summary-line:last-child { margin-bottom:0; }
    .sale-summary-label { color:var(--text-dim); }
    .sale-summary-value { font-weight:700; color:var(--text-main); }
    .sale-summary-value.green { color:var(--pos-green); }
    .sale-success-footer { display:flex; gap:10px; padding:0 24px 22px; }
    .modal-btn { padding:11px 16px; border-radius:9px; border:1px solid var(--card-border); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; gap:7px; }
    .modal-btn-cancel { flex:1; background:var(--card-bg); color:var(--text-dim); }
    .modal-btn-cancel:hover { background:var(--surface-2); color:var(--text-main); border-color:var(--surface-3); }
    .modal-btn-save { flex:2; background:var(--xbox-green); color:white; border-color:var(--xbox-green); justify-content:center; }
    .modal-btn-save:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(22,130,23,0.35); }

    /* ── POS LAYOUT ── */
    .pos-main { display:grid; grid-template-columns:1fr 385px; flex:1; overflow:hidden; min-height:0; max-width:100%; }
    .product-container { padding:0 22px 18px; overflow-y:auto; overflow-x:hidden; display:flex; flex-direction:column; min-height:0; background:var(--bg); }
    .product-container::-webkit-scrollbar { width:5px; }
    .product-container::-webkit-scrollbar-thumb { background:rgba(22,130,23,0.3); border-radius:10px; }
  </style>
</head>
<body>
<script>(function(){ if(localStorage.getItem('theme')==='light') document.body.classList.add('light-mode'); })();</script>

<!-- Refresh overlay -->
<div id="refreshOverlay" class="refresh-overlay">
  <i class='bx bx-loader-alt bx-spin' style="font-size:50px;color:var(--xbox-green);"></i>
  <p style="margin-top:15px;font-weight:600;letter-spacing:2px;">SYSTEM SCANNING...</p>
</div>

<!-- Upload photo confirm -->
<div id="confirmUploadModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone yellow-zone">
      <div class="confirm-icon-ring yellow"><i class='bx bx-cloud-upload'></i></div>
      <h4>Change Profile Photo?</h4>
      <p>This will replace your current profile picture.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="cancelUpload()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-yes" onclick="executeUpload()"><i class='bx bx-check'></i> Confirm</button>
    </div>
  </div>
</div>

<!-- Clear cart confirm -->
<div id="clearCartModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone danger-zone">
      <div class="confirm-icon-ring red"><i class='bx bx-trash-alt'></i></div>
      <h4>Clear Cart?</h4>
      <p>All items in your current order will be removed. This cannot be undone.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="closeClearModal()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-danger" onclick="confirmClear()"><i class='bx bx-trash'></i> Clear All</button>
    </div>
  </div>
</div>

<!-- Sale success modal -->
<div class="modal-overlay" id="saleSuccessModal">
  <div class="sale-success-modal">
    <div class="sale-success-header">
      <div class="sale-success-icon"><i class='bx bx-check-shield'></i></div>
      <h2>Transaction Complete</h2>
      <p>Sale recorded. Would you like to print a receipt?</p>
    </div>
    <div class="sale-success-body">
      <div class="sale-summary-card">
        <div class="sale-summary-line"><span class="sale-summary-label">Total Amount</span><span class="sale-summary-value" id="displayTotal">₱0.00</span></div>
        <div class="sale-summary-line"><span class="sale-summary-label">Amount Paid</span><span class="sale-summary-value" id="displayPaid">₱0.00</span></div>
        <div class="sale-summary-line"><span class="sale-summary-label">Change Due</span><span class="sale-summary-value green" id="displayChange">₱0.00</span></div>
      </div>
    </div>
    <div class="sale-success-footer">
      <button class="modal-btn modal-btn-cancel" onclick="finishSale()">Done</button>
      <button class="modal-btn modal-btn-save" id="printReceiptBtn"><i class='bx bx-printer'></i> Print Receipt</button>
    </div>
  </div>
</div>

<!-- Profile modal -->
<div id="profileModal" class="modal-overlay" onclick="if(event.target===this) closeProfileModal()">
  <div class="profile-modal" onclick="event.stopPropagation()">
    <div class="profile-modal-banner"></div>
    <div class="profile-modal-body">
      <form id="profileForm" method="POST" enctype="multipart/form-data">
        <div class="profile-large-avatar" onclick="document.getElementById('profile_pix').click()">
          <img id="modalAvatarPreview" src="<?php echo $profileImg; ?>" alt="Avatar">
          <div class="avatar-hint">Change Photo</div>
          <input type="file" name="profile_pix" id="profile_pix" style="display:none" onchange="previewAndSubmit()">
        </div>
      </form>
      <h2><?php echo htmlspecialchars($displayName); ?></h2>
      <div class="profile-role-badge"><i class='bx bx-shield-quarter'></i><?php echo htmlspecialchars($roleTitle); ?></div>
      <button class="profile-modal-close-btn" onclick="closeProfileModal()">Close Profile</button>
    </div>
  </div>
</div>

<!-- Sidebar -->
<div class="nav-sidebar">
    <div class="sidebar-logo"><img src="images/logo_transparent.png" alt="Logo"><span class="nav-label" style="font-weight:700;color:var(--xbox-green);margin-left:15px;">TradeAvenue</span></div>
    <?php
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin')           $dashPage = 'admindashboard.php';
    elseif ($role === 'stocker')     $dashPage = 'stockerdashboard.php';
    elseif ($role === 'cashier')     $dashPage = 'cashierdashboard.php';
    elseif ($role === 'supervisor')  $dashPage = 'supervisordashboard.php';
    elseif ($role === 'dss_analyst') $dashPage = 'dssdashboard.php';
    elseif ($role === 'security')    $dashPage = 'securitydashboard.php';
    else                             $dashPage = 'Login.php';

    $access = [
        'admin'       => ['pos','inventory','dss','customers','team_portal','reports','performance','logs'],
        'cashier'     => ['pos','inventory','customers'],
        'stocker'     => ['inventory'],
        'supervisor'  => ['pos','customers','reports','performance'],
        'dss_analyst' => ['dss','reports'],
        'security'    => ['logs','team_portal'],
    ];
    $allowed = $access[$role] ?? [];

    function renderSidebarItem($href, $key, $icon, $label, $current_page, $allowed) {
        $isActive  = ($current_page === $href) ? 'active' : '';
        if (in_array($key, $allowed)) {
            echo "<a href=\"$href\" class=\"sidebar-item $isActive\"><i class='bx $icon'></i><span class=\"nav-label\">$label</span></a>\n";
        } else {
            echo "<span class=\"sidebar-item\" style=\"opacity:.3;cursor:not-allowed;pointer-events:none;\" title=\"Access restricted\"><i class='bx $icon'></i><span class=\"nav-label\">$label</span></span>\n";
        }
    }
    ?>
    <a href="<?php echo $dashPage; ?>" class="sidebar-item <?php echo($current_page===$dashPage)?'active':''; ?>"><i class='bx bx-home-alt'></i><span class="nav-label">Dashboard</span></a>
    <?php renderSidebarItem('pos.php',         'pos',         'bx-cart',            'POS System',       $current_page, $allowed); ?>
    <?php renderSidebarItem('inventory.php',   'inventory',   'bx-package',         'Inventory',        $current_page, $allowed); ?>
    <?php renderSidebarItem('dss.php',         'dss',         'bx-unite',           'Decision Support', $current_page, $allowed); ?>
    <?php renderSidebarItem('customers.php',   'customers',   'bx-group',           'Members',          $current_page, $allowed); ?>
    <?php renderSidebarItem('team_portal.php', 'team_portal', 'bx-buildings',       'Team Portal',      $current_page, $allowed); ?>
    <?php renderSidebarItem('reports.php',     'reports',     'bx-bar-chart-alt-2', 'Reports',          $current_page, $allowed); ?>
    <?php renderSidebarItem('performance.php', 'performance', 'bx-bulb',            'Staff Performance',$current_page, $allowed); ?>
    <?php renderSidebarItem('logs.php',        'logs',        'bx-history',         'System Logs',      $current_page, $allowed); ?>
</div>
<!-- Topbar — admindashboard style -->
<div class="topbar">
  <!-- Left: avatar + name (matches .pg in admindashboard) -->
  <div class="profile-group">
    <div class="avatar-slot" onclick="openProfileModal()">
      <img src="<?php echo $profileImg; ?>" alt="Profile">
    </div>
    <div>
      <div class="pname"><?php echo htmlspecialchars($displayName); ?></div>
      <div class="prole"><?php echo htmlspecialchars($roleTitle); ?></div>
    </div>
  </div>

  <!-- Center chip cluster (matches .tbc in admindashboard) -->
  <div class="tbc">
    <div class="spill">
      <div class="sdot"></div>
      <span class="slbl">POS · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon" style="color:var(--Y);"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Search -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="invSearch" placeholder="Search products..." oninput="applyFilters()">
    <i class='bx bx-refresh refresh-btn' title="Refresh" onclick="handleRefresh(this)"></i>
  </div>

  <!-- Right: action buttons (matches .ai in admindashboard) -->
  <div class="action-icons">
    <button class="nav-btn" onclick="toggleTheme()" title="Toggle theme"><i class='bx bx-moon' id="themeIcon"></i></button>
    <?php if(in_array($_SESSION['role']??'', ['admin','cashier','stocker'])): ?><button class="nav-btn" onclick="toggleDropdown('notifDrop')" title="Notifications">
      <i class='bx bx-bell'></i>
      <?php if(!empty($notifications)):?><div class="notif-badge"></div><?php endif;?>
    </button><?php endif; ?>
    <button class="nav-btn" onclick="toggleDropdown('settingsDrop')" title="Settings"><i class='bx bx-cog'></i></button>
    <?php if(in_array($_SESSION['role']??'', ['admin','cashier','stocker'])): ?><div id="notifDrop" class="dropdown">
      <div class="dropdown-header">
        INVENTORY ALERTS
        <?php if(!empty($notifications)):?>
        <span><?php echo count($notifications); ?> issue<?php echo count($notifications)>1?'s':''; ?></span>
        <?php endif;?>
      </div>
      <div class="notif-scroll">
        <?php if(empty($notifications)):?>
          <a class="notif-item" style="cursor:default;">
            <div class="notif-icon-wrap ok"><i class='bx bx-check-circle'></i></div>
            <div class="notif-text-group">
              <div class="notif-name">All stocks are normal</div>
              <div class="notif-sub">No action required</div>
            </div>
          </a>
        <?php else: foreach($notifications as $n):?>
          <a class="notif-item" href="inventory.php?edit=<?php echo $n['prod_id']; ?>">
            <div class="notif-icon-wrap <?php echo $n['type']; ?>"><i class='bx <?php echo $n['icon']; ?>'></i></div>
            <div class="notif-text-group">
              <div class="notif-name"><?php echo htmlspecialchars($n['text']); ?></div>
              <div class="notif-sub"><?php echo htmlspecialchars($n['sub']); ?></div>
            </div>
            <i class='bx bx-chevron-right notif-arrow'></i>
          </a>
        <?php endforeach; endif;?>
      </div>
      <?php if(!empty($notifications)):?>
      <div class="notif-footer"><a href="inventory.php"><i class='bx bx-package'></i> View full inventory</a></div>
      <?php endif;?>
    </div><?php endif; ?>
    <div id="settingsDrop" class="dropdown" style="width:320px;">
      <div class="dropdown-header">Settings</div>
      <!-- Font Size Preference -->
      <div style="padding:14px 18px 12px;border-bottom:1px solid var(--bd);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
          <span style="font-size:13px;font-weight:600;color:var(--tx);display:flex;align-items:center;gap:7px;"><i class='bx bx-font-size' style="color:var(--G);"></i> Font Size</span>
          <span id="fontSizeLabel" style="font-size:12px;font-weight:700;color:var(--G);">Default</span>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:11px;color:var(--tx2);">A</span>
          <input type="range" id="fontSizeSlider" min="-2" max="4" step="1" value="0"
            style="flex:1;accent-color:var(--G);cursor:pointer;"
            oninput="applyFontSize(this.value)">
          <span style="font-size:15px;color:var(--tx2);font-weight:600;">A</span>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:10px;color:var(--tx3);margin-top:4px;"><span>Smaller</span><span>Larger</span></div>
        <button onclick="resetFontSize()" style="margin-top:8px;width:100%;padding:6px;background:none;border:1px solid var(--bd);border-radius:7px;color:var(--tx2);font-size:12px;cursor:pointer;font-family:'Poppins',sans-serif;transition:.15s;" onmouseover="this.style.borderColor='var(--G)';this.style.color='var(--G)'" onmouseout="this.style.borderColor='var(--bd)';this.style.color='var(--tx2)'">Reset to Default</button>
      </div>
      <a href="javascript:void(0)" onclick="openProfileModal()" class="dropdown-item"><i class='bx bx-user'></i> Profile</a>
      <a href="logout.php" class="dropdown-item"><i class='bx bx-log-out'></i> Log Out</a>
    </div>
  </div>
</div>

<!-- POS Main -->
<div class="pos-main">
  <!-- Product Panel -->
  <div class="product-container">

    <!-- ── CATEGORY PICKER: custom floating panel ── -->
    <div class="cat-bar">
      <div class="cat-picker-wrap">
        <button class="cat-trigger" id="catTrigger" onclick="toggleCatPanel(event)">
          <i class='bx bx-category ct-icon'></i>
          <span class="cat-trigger-label" id="catTriggerLabel">All Items</span>
          <i class='bx bx-chevron-down ct-arrow'></i>
        </button>
        <div class="cat-panel" id="catPanel" onclick="event.stopPropagation()">
          <div class="cat-panel-head">
            <div class="cat-panel-title">Browse Categories — <em style="font-style:normal;color:var(--G);">select multiple</em></div>
            <div class="cat-search-wrap">
              <i class='bx bx-search'></i>
              <input type="text" class="cat-search" id="catSearch" placeholder="Search categories..." oninput="renderCatGrid(this.value)">
            </div>
          </div>
          <!-- All Items tile -->
          <div class="cat-all-tile" id="catAllTile" onclick="selectCategory('__all__')">
            <div class="cat-all-icon"><i class='bx bx-grid-alt'></i></div>
            <span class="cat-all-label">All Items</span>
            <span class="cat-all-count" id="catAllCount">0</span>
          </div>
          <!-- Category grid -->
          <div class="cat-grid-wrap">
            <div class="cat-grid" id="catGrid"></div>
            <div class="cat-no-results" id="catNoResults" style="display:none;">No categories found</div>
          </div>
          <!-- Footer -->
          <div class="cat-panel-footer">
            <div class="cat-selected-count" id="catSelCount"><span>0</span> selected</div>
            <div style="display:flex;gap:7px;">
              <button class="cat-clear-sel-btn" onclick="clearCatSelection()">Clear</button>
              <button class="cat-apply-btn" onclick="applyCatSelection()">Apply Filter</button>
            </div>
          </div>
        </div>
      </div>
      <!-- Active filter pills -->
      <div id="catActivePills" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;"></div>
    </div>

    <div class="products-toolbar">
      <div class="pagination-container" id="paginationTop"></div>
      <div class="view-toggle">
        <button class="view-btn active" id="viewGrid" onclick="setView('grid')" title="Grid view"><i class='bx bx-grid-alt'></i></button>
        <button class="view-btn" id="viewList" onclick="setView('list')" title="List view"><i class='bx bx-list-ul'></i></button>
      </div>
    </div>

    <div class="product-grid" id="productGrid"></div>
  </div>

  <!-- Cart Sidebar -->
  <div class="cart-sidebar">
    <div class="cart-header">
      <div class="cart-header-top">
        <div class="cart-title">
          <div class="cart-title-icon"><i class='bx bx-cart-alt'></i></div>
          <div><h2>Current Order</h2><p id="cartCountLabel">0 ITEMS</p></div>
        </div>
        <button class="cart-clear-btn" onclick="clearFullCart()"><i class='bx bx-trash-alt'></i> Clear</button>
      </div>
      <div class="cart-customer-zone">
        <p class="cart-customer-label">Customer / Member</p>
        <div class="cart-customer-input-row">
          <input type="text" id="custSearchInput" class="cart-customer-input" placeholder="Type name or phone..." onkeyup="searchMembers(this.value)">
          <button class="cart-cust-clear" onclick="clearCustomer()">×</button>
        </div>
        <input type="hidden" id="selectedCustId" value="0">
        <div id="memberResults"></div>
        <div class="selected-member-badge" id="selectedMemberLabel"><i class='bx bx-walk'></i> Walk-in Customer</div>
      </div>
    </div>
    <div class="cart-items-list" id="cartContainer">
      <div class="empty-cart-msg"><i class='bx bx-cart'></i><p>Your cart is empty</p><small>Add items from the product grid</small></div>
    </div>
    <div class="cart-summary">
      <div class="summary-row"><span class="summary-label">Subtotal</span><span class="summary-value" id="subtotal">₱0.00</span></div>
      <div class="summary-row">
        <span class="summary-label" style="color:var(--danger);">Discount (%)</span>
        <input type="number" id="discountPercent" class="summary-input" placeholder="0" onkeydown="blockMinus(event)" oninput="renderCart()" style="color:var(--danger);">
      </div>
      <div class="summary-row">
        <span class="summary-label">Additional Fee</span>
        <input type="number" id="additionalFee" class="summary-input" placeholder="0.00" onkeydown="blockMinus(event)" oninput="renderCart()">
      </div>
      <div class="summary-divider"></div>
      <div class="total-row"><span class="total-label">Total</span><span class="total-value" id="cartTotal">₱0.00</span></div>
      <div class="summary-row">
        <span class="summary-label" style="color:var(--xbox-green);font-weight:600;">Amount Paid</span>
        <input type="number" id="amountPaid" class="summary-input" placeholder="0.00" onkeydown="blockMinus(event)" oninput="calculateChange()" style="color:var(--xbox-green);">
      </div>
      <div class="change-row"><span class="change-label">Change Due</span><span class="change-value" id="amountChange">₱0.00</span></div>
      <button class="btn-complete" onclick="processSale()"><i class='bx bx-check-circle'></i> Complete Sale</button>
    </div>
  </div>
</div>

<script>
let cart = [], currentTotal = 0, currentPage = 1, currentView = 'grid';
const ippGrid = 12, ippList = 10;

const allProducts = <?php $products->data_seek(0); $pArr=[]; while($r=$products->fetch_assoc()){$pArr[]=$r;} echo json_encode($pArr); ?>;
let filteredProducts = [...allProducts];
const membersList = <?php echo json_encode($customers); ?>;
const allCategories = <?php echo json_encode(array_column($categories,'name')); ?>;

// ── CATEGORY PICKER — multi-select ───────────────────────────────
let activeChipCat = 'all';        // legacy alias used by applyFilters()
let selectedCats  = new Set();    // currently staged (inside open panel)
let appliedCats   = new Set();    // currently applied filter
let catPanelOpen  = false;

const CAT_ICONS = {
  'electronics':'bx-chip','furniture':'bx-chair','food':'bx-food-menu',
  'beverages':'bx-drink','clothing':'bx-t-shirt','shoes':'bx-footnote',
  'hardware supplies':'bx-wrench','hardware':'bx-wrench','tools':'bx-wrench',
  'janitorial supplies':'bx-shower','janitorial':'bx-shower',
  'party supplies':'bx-party','gifts & souvenirs':'bx-gift','gifts':'bx-gift',
  'printing supplies':'bx-printer','printing':'bx-printer',
  'office supplies':'bx-pencil','stationery':'bx-pencil',
  'health':'bx-heart','medicine':'bx-plus-medical',
  'beauty':'bx-spa','toys':'bx-joystick','sports':'bx-football',
  'automotive':'bx-car','books':'bx-book-open',
  'appliances':'bx-devices','kitchen':'bx-dish',
};
function getCatIcon(name) {
  const k = (name||'').toLowerCase();
  for (const [kw,ic] of Object.entries(CAT_ICONS)) { if (k.includes(kw)) return ic; }
  return 'bx-tag';
}
function buildCatCounts() {
  const counts = {};
  allProducts.forEach(p => { const c = p.cat_name||'Uncategorized'; counts[c]=(counts[c]||0)+1; });
  return counts;
}

function renderChipBar() { updateCatUI(); }

function renderCatGrid(q) {
  const grid   = document.getElementById('catGrid');
  const noRes  = document.getElementById('catNoResults');
  const counts = buildCatCounts();
  const query  = (q||'').toLowerCase().trim();
  const list   = query ? allCategories.filter(n => n.toLowerCase().includes(query)) : allCategories;

  if (!list.length) { grid.innerHTML = ''; noRes.style.display='block'; return; }
  noRes.style.display = 'none';

  grid.innerHTML = list.map(name => {
    const isActive = selectedCats.has(name);
    const icon = getCatIcon(name);
    const cnt  = counts[name] || 0;
    return `<div class="cat-tile${isActive?' active':''}" onclick="toggleCatTile('${name.replace(/'/g,"\\'")}')">
      <div class="cat-tile-check"><i class='bx bx-check'></i></div>
      <div class="cat-tile-icon"><i class='bx ${icon}'></i></div>
      <div class="cat-tile-name">${name}</div>
      <div class="cat-tile-count">${cnt} item${cnt!==1?'s':''}</div>
    </div>`;
  }).join('');

  // update footer count
  const sc = document.getElementById('catSelCount');
  if (sc) sc.innerHTML = `<span>${selectedCats.size}</span> selected`;
}

function toggleCatTile(name) {
  if (selectedCats.has(name)) selectedCats.delete(name);
  else selectedCats.add(name);
  // if any specific cat selected, deactivate "all" tile appearance
  const allTile = document.getElementById('catAllTile');
  if (allTile) allTile.classList.toggle('active', selectedCats.size === 0);
  renderCatGrid(document.getElementById('catSearch')?.value||'');
}

function selectCategory(name) {
  if (name === '__all__') {
    selectedCats.clear();
    appliedCats.clear();
    activeChipCat = 'all';
    closeCatPanel();
    updateCatUI();
    applyFilters();
  }
}

function clearCatSelection() {
  selectedCats.clear();
  const allTile = document.getElementById('catAllTile');
  if (allTile) allTile.classList.add('active');
  renderCatGrid(document.getElementById('catSearch')?.value||'');
}

function applyCatSelection() {
  appliedCats = new Set(selectedCats);
  activeChipCat = appliedCats.size === 0 ? 'all' : '__multi__';
  closeCatPanel();
  updateCatUI();
  applyFilters();
}

function updateCatUI() {
  const trigger = document.getElementById('catTrigger');
  const label   = document.getElementById('catTriggerLabel');
  const allCount= document.getElementById('catAllCount');
  const pills   = document.getElementById('catActivePills');

  if (allCount) allCount.textContent = allProducts.length;

  const n = appliedCats.size;
  if (n === 0) {
    if (label)   label.textContent = 'All Items';
    if (trigger) trigger.classList.remove('has-filter');
    if (pills)   pills.innerHTML = '';
  } else if (n === 1) {
    const name = [...appliedCats][0];
    if (label)   label.textContent = name;
    if (trigger) trigger.classList.add('has-filter');
    if (pills)   pills.innerHTML = makePill(name);
  } else {
    if (label)   label.textContent = `${n} categories`;
    if (trigger) trigger.classList.add('has-filter');
    if (pills)   pills.innerHTML = [...appliedCats].map(makePill).join('') +
      `<div class="cat-clear-pill visible" onclick="selectCategory('__all__')" style="display:flex;">
        <i class='bx bx-x-circle'></i> Clear all
      </div>`;
  }

  // Sync "all" tile
  const allTile = document.getElementById('catAllTile');
  if (allTile) allTile.classList.toggle('active', n === 0);
}

function makePill(name) {
  const safeName = name.replace(/'/g, "\\'");
  return `<div class="cat-clear-pill visible" style="display:flex;" onclick="removeCatPill('${safeName}')">
    <i class='bx bx-filter-alt'></i><span>${name}</span><i class='bx bx-x'></i>
  </div>`;
}

function removeCatPill(name) {
  appliedCats.delete(name);
  selectedCats.delete(name);
  activeChipCat = appliedCats.size === 0 ? 'all' : '__multi__';
  updateCatUI();
  applyFilters();
}

function toggleCatPanel(e) {
  e.stopPropagation();
  catPanelOpen ? closeCatPanel() : openCatPanel();
}

function openCatPanel() {
  catPanelOpen = true;
  // Stage current applied cats for editing
  selectedCats = new Set(appliedCats);
  document.getElementById('catPanel').classList.add('open');
  document.getElementById('catTrigger').classList.add('open');
  const s = document.getElementById('catSearch');
  if (s) { s.value=''; renderCatGrid(''); setTimeout(()=>s.focus(),80); }
  updateCatUI();
}

function closeCatPanel() {
  catPanelOpen = false;
  document.getElementById('catPanel').classList.remove('open');
  document.getElementById('catTrigger').classList.remove('open');
}

document.addEventListener('click', e => {
  if (catPanelOpen && !e.target.closest('.cat-picker-wrap')) closeCatPanel();
});

// ── FONT SIZE PREFERENCE ──────────────────────────────────────────
const FONT_STEPS = {'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};

function applyFontSize(val) {
  const n = String(parseInt(val));
  const html = document.documentElement;
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  const cls = n.startsWith('-') ? 'fs-n'+n.slice(1) : (n==='0' ? '' : 'fs-'+n);
  if (cls) html.classList.add(cls);
  localStorage.setItem('ta_font_size', n);
  const lbl = document.getElementById('fontSizeLabel');
  if (lbl) lbl.textContent = FONT_STEPS[n] || 'Default';
  const slider = document.getElementById('fontSizeSlider');
  if (slider) slider.value = n;
}
function resetFontSize() { applyFontSize(0); }
(function(){
  const saved = localStorage.getItem('ta_font_size');
  if (saved !== null) applyFontSize(saved);
  else { const lbl=document.getElementById('fontSizeLabel'); if(lbl) lbl.textContent='Default'; }
})();

// ── SYSTEM ───────────────────────────────────────────────────────
function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(() => window.location.reload(), 1500); }

async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature) + "°C";
    const wm = {0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode] || "Cloudy";
    const h = new Date().getHours();
    const i = document.getElementById('weather-icon');
    i.className = h >= 6 && h < 18 ? 'bx bxs-sun' : 'bx bxs-moon';
    i.style.color = h >= 6 && h < 18 ? '#f1c40f' : '#bdc3c7';
  } catch(e) {}
}
getLiveWeather(); setInterval(getLiveWeather, 600000);

function updateClock() { const n = new Date(); document.getElementById('live-clock').innerText = n.getHours().toString().padStart(2,'0') + ":" + n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock, 1000); updateClock();

if ('getBattery' in navigator) {
  navigator.getBattery().then(b => {
    const u = () => {
      const l = Math.floor(b.level * 100);
      document.getElementById('battery-level').innerText = l + '%';
      document.getElementById('battery-icon').className = b.charging ? 'bx bx-battery-charging charging' : (l <= 20 ? 'bx bx-battery-low' : 'bx bx-battery');
    };
    u(); b.onlevelchange = u; b.onchargingchange = u;
  });
}
const us = () => { document.getElementById('wifi-icon').className = navigator.onLine ? 'bx bx-wifi online' : 'bx bx-wifi-off offline'; };
window.addEventListener('online', us); window.addEventListener('offline', us); us();

function toggleTheme() {
  document.body.classList.toggle('light-mode');
  const l = document.body.classList.contains('light-mode');
  const i = document.getElementById('themeIcon');
  if (i) i.className = l ? 'bx bx-sun' : 'bx bx-moon';
  localStorage.setItem('theme', l ? 'light' : 'dark');
}
// Sync icon on load (body class already set by inline script)
(function(){ const l = document.body.classList.contains('light-mode'); const i = document.getElementById('themeIcon'); if(i) i.className = l ? 'bx bx-sun' : 'bx bx-moon'; })();

function openProfileModal() { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }
function toggleDropdown(id) { document.querySelectorAll('.dropdown').forEach(d => { if(d.id !== id) d.classList.remove('active'); }); document.getElementById(id).classList.toggle('active'); }
document.addEventListener('click', function(e) { if (!e.target.closest('.action-icons')) document.querySelectorAll('.dropdown').forEach(d => d.classList.remove('active')); });

function previewAndSubmit() { if(document.getElementById('profile_pix').files[0]) document.getElementById('confirmUploadModal').classList.add('active'); }
function executeUpload() { const f = document.getElementById('profile_pix').files[0]; if(f) { const r = new FileReader(); r.onload = e => { document.getElementById('modalAvatarPreview').src = e.target.result; }; r.readAsDataURL(f); document.getElementById('confirmUploadModal').classList.remove('active'); setTimeout(() => document.getElementById('profileForm').submit(), 600); } }
function cancelUpload() { document.getElementById('profile_pix').value = ''; document.getElementById('confirmUploadModal').classList.remove('active'); }

// ── VIEW & FILTERS ────────────────────────────────────────────────
function setView(v) { currentView = v; currentPage = 1; document.getElementById('viewGrid').classList.toggle('active', v === 'grid'); document.getElementById('viewList').classList.toggle('active', v === 'list'); renderProductGrid(); }

function applyFilters() {
  const q = document.getElementById('invSearch').value.toLowerCase().trim();
  filteredProducts = allProducts.filter(p => {
    const matchQ   = !q || p.name.toLowerCase().includes(q) || (p.cat_name || '').toLowerCase().includes(q);
    const matchCat = appliedCats.size === 0 || appliedCats.has(p.cat_name);
    return matchQ && matchCat;
  });
  currentPage = 1;
  renderProductGrid();
}

// ── PRODUCT GRID ──────────────────────────────────────────────────
function getIpp() { return currentView === 'list' ? ippList : ippGrid; }

function renderProductGrid() {
  const grid = document.getElementById('productGrid');
  grid.className = 'product-grid' + (currentView === 'list' ? ' view-list' : '');
  const ipp = getIpp();
  const total = Math.max(1, Math.ceil(filteredProducts.length / ipp));
  if (currentPage > total) currentPage = total;
  const start = (currentPage - 1) * ipp;
  const items = filteredProducts.slice(start, start + ipp);

  if (!items.length) {
    grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:50px 20px;color:var(--text-dim);"><i class='bx bx-search-alt' style="font-size:44px;color:rgba(22,130,23,0.2);display:block;margin-bottom:10px;"></i><p style="font-size:13px;font-weight:600;color:var(--text-main);margin-bottom:3px;">No products found</p><small>Try a different search or category</small></div>`;
  } else {
    grid.innerHTML = items.map(p => {
      const low = p.stock < 10;
      const imgH = p.image_path
        ? `<img src="uploads/${p.image_path}" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';" /><i class='bx bx-package' style="display:none;"></i>`
        : `<i class='bx bx-package'></i>`;
      if (currentView === 'list') {
        return `<div class="product-card"><div class="prod-img-zone">${imgH}</div><div class="prod-card-body"><h4>${p.name}</h4><div class="cat-label">${p.cat_name||'Uncategorized'}</div></div><span class="price">₱${parseFloat(p.price).toLocaleString(undefined,{minimumFractionDigits:2})}</span><span class="stock-badge${low?' low':''}">${p.stock}</span><button class="add-to-cart-btn" onclick="addToCart(${p.prod_id},'${p.name.replace(/'/g,"\\'")}',${p.price},${p.stock})"><i class='bx bx-plus'></i> Add</button></div>`;
      } else {
        return `<div class="product-card"><span class="stock-badge${low?' low':''}">${p.stock}</span><div class="prod-img-zone">${imgH}</div><h4>${p.name}</h4><div class="cat-label">${p.cat_name||'Uncategorized'}</div><div class="price">₱${parseFloat(p.price).toLocaleString(undefined,{minimumFractionDigits:2})}</div><button class="add-to-cart-btn" onclick="addToCart(${p.prod_id},'${p.name.replace(/'/g,"\\'")}',${p.price},${p.stock})"><i class='bx bx-cart-add'></i> Add to Cart</button></div>`;
      }
    }).join('');
  }

  const pag = document.getElementById('paginationTop');
  if (pag) pag.innerHTML = `<button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button><span class="page-info">Page ${currentPage} / ${total}</span><button class="page-btn" ${currentPage>=total?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;
}

function changePage(s) { currentPage += s; renderProductGrid(); }

// ── CART ──────────────────────────────────────────────────────────
function addToCart(id, name, price, maxStock) {
  const ex = cart.find(i => i.id === id);
  if (ex) { if (ex.qty < maxStock) ex.qty++; else { showToast("Stock limit reached!", "warn"); return; } }
  else cart.push({id, name, price, qty:1, maxStock});
  renderCart();
  const icon = document.querySelector('.cart-title-icon');
  if (icon) { icon.style.transform = 'scale(1.25)'; setTimeout(() => icon.style.transform = 'scale(1)', 180); }
}
function updateQty(id, d) { const item = cart.find(i => i.id === id); if (!item) return; if (d > 0 && item.qty >= item.maxStock) { showToast("Stock limit reached!", "warn"); return; } item.qty += d; if (item.qty <= 0) cart = cart.filter(i => i.id !== id); renderCart(); }
function manualQty(id, v) { const item = cart.find(i => i.id === id); let q = parseInt(v); if (isNaN(q) || q < 1) q = 1; if (q > item.maxStock) { q = item.maxStock; showToast("Limited to stock: " + q, "warn"); } item.qty = q; renderCart(); }
function blockMinus(e) { if (e.key === '-' || e.key === 'e') e.preventDefault(); }

function renderCart() {
  const container = document.getElementById('cartContainer');
  const cl = document.getElementById('cartCountLabel');
  if (!cart.length) {
    container.innerHTML = `<div class="empty-cart-msg"><i class='bx bx-cart'></i><p>Your cart is empty</p><small>Add items from the product grid</small></div>`;
    document.getElementById('subtotal').innerText = '₱0.00';
    document.getElementById('cartTotal').innerText = '₱0.00';
    if (cl) cl.innerText = '0 ITEMS';
    currentTotal = 0; calculateChange(); return;
  }
  const total = cart.reduce((a, i) => a + i.qty, 0);
  if (cl) cl.innerText = total + ' ITEM' + (total !== 1 ? 'S' : '');
  let raw = 0;
  container.innerHTML = cart.map(item => {
    raw += item.price * item.qty;
    return `<div class="cart-row"><div class="cart-row-info"><h5>${item.name}</h5><span>₱${(item.price*item.qty).toLocaleString(undefined,{minimumFractionDigits:2})}</span></div><div class="qty-control"><button onclick="updateQty(${item.id},-1)"><i class='bx bx-minus'></i></button><input type="number" value="${item.qty}" min="1" max="${item.maxStock}" onchange="manualQty(${item.id},this.value)"><button onclick="updateQty(${item.id},1)"><i class='bx bx-plus'></i></button></div></div>`;
  }).join('');
  let fee = Math.max(0, parseFloat(document.getElementById('additionalFee').value) || 0);
  let disc = Math.min(100, Math.max(0, parseFloat(document.getElementById('discountPercent').value) || 0));
  const bd = raw + fee;
  currentTotal = Math.max(0, bd - (bd * disc / 100));
  document.getElementById('subtotal').innerText = '₱' + raw.toLocaleString(undefined, {minimumFractionDigits:2});
  document.getElementById('cartTotal').innerText = '₱' + currentTotal.toLocaleString(undefined, {minimumFractionDigits:2});
  calculateChange();
}

function calculateChange() {
  const paid = parseFloat(document.getElementById('amountPaid').value) || 0;
  const el = document.getElementById('amountChange');
  const ch = paid - currentTotal;
  if (paid <= 0) { el.innerText = '₱0.00'; el.style.color = 'var(--pos-green)'; }
  else if (ch >= 0) { el.innerText = '₱' + ch.toLocaleString(undefined, {minimumFractionDigits:2}); el.style.color = 'var(--pos-green)'; }
  else { el.innerText = '₱0.00'; el.style.color = 'var(--danger)'; }
}

function clearFullCart() { if (!cart.length) return; document.getElementById('clearCartModal').classList.add('active'); }
function closeClearModal() { document.getElementById('clearCartModal').classList.remove('active'); }
function confirmClear() { cart = []; document.getElementById('amountPaid').value = ''; document.getElementById('additionalFee').value = ''; document.getElementById('discountPercent').value = ''; clearCustomer(); renderCart(); closeClearModal(); }

// ── CUSTOMER SEARCH ───────────────────────────────────────────────
function searchMembers(q) {
  const r = document.getElementById('memberResults');
  if (q.length < 1) { r.style.display = 'none'; return; }
  const f = membersList.filter(m => m.name.toLowerCase().includes(q.toLowerCase()) || (m.phone && m.phone.includes(q))).slice(0, 6);
  if (f.length) {
    r.innerHTML = f.map(m => `<div class="member-result-item" onclick="selectMember(${m.cust_id},'${m.name.replace(/'/g,"\\'")}')"><strong>${m.name}</strong><small>${m.phone||'No Phone'}</small></div>`).join('');
    r.style.display = 'block';
  } else {
    r.innerHTML = '<div class="member-result-item"><small>No member found</small></div>';
    r.style.display = 'block';
  }
}
function selectMember(id, name) { document.getElementById('selectedCustId').value = id; const l = document.getElementById('selectedMemberLabel'); l.innerHTML = `<i class='bx bx-user-check'></i> Member: ${name}`; l.style.color = 'var(--pos-green)'; document.getElementById('custSearchInput').value = name; document.getElementById('memberResults').style.display = 'none'; }
function clearCustomer() { document.getElementById('selectedCustId').value = '0'; const l = document.getElementById('selectedMemberLabel'); l.innerHTML = `<i class='bx bx-walk'></i> Walk-in Customer`; l.style.color = ''; document.getElementById('custSearchInput').value = ''; document.getElementById('memberResults').style.display = 'none'; }

// ── SALE PROCESSING ───────────────────────────────────────────────
function processSale() {
  const paid = parseFloat(document.getElementById('amountPaid').value) || 0;
  if (!cart.length)        { showToast("Add items to cart first.", "warn"); return; }
  if (paid < currentTotal) { showToast("Insufficient payment amount.", "warn"); return; }
  const btn = document.querySelector('.btn-complete');
  btn.disabled = true;
  btn.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Processing...`;
  fetch('process_sale.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      cart,
      cust_id:  document.getElementById('selectedCustId').value,
      total:    currentTotal,
      paid,
      change:   paid - currentTotal,
      discount: parseFloat(document.getElementById('discountPercent').value) || 0,
      fee:      parseFloat(document.getElementById('additionalFee').value)   || 0
    })
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) {
      document.getElementById('displayTotal').innerText  = '₱' + currentTotal.toLocaleString(undefined, {minimumFractionDigits:2});
      document.getElementById('displayPaid').innerText   = '₱' + paid.toLocaleString(undefined, {minimumFractionDigits:2});
      document.getElementById('displayChange').innerText = '₱' + (paid - currentTotal).toLocaleString(undefined, {minimumFractionDigits:2});
      document.getElementById('printReceiptBtn').onclick = () => window.open(`print_receipt.php?id=${data.sale_id}`, 'ReceiptPrint', 'width=400,height=600');
      document.getElementById('saleSuccessModal').classList.add('active');
      showToast('✓ Transaction completed successfully!', 'success');
      cart = [];
      document.getElementById('amountPaid').value      = '';
      document.getElementById('additionalFee').value   = '';
      document.getElementById('discountPercent').value = '';
      clearCustomer();
      renderCart();
    } else {
      showToast("Error: " + (data.message || "Unknown error"), "error");
      btn.disabled  = false;
      btn.innerHTML = `<i class='bx bx-check-circle'></i> Complete Sale`;
    }
  })
  .catch(() => {
    showToast("Server connection failed.", "error");
    btn.disabled  = false;
    btn.innerHTML = `<i class='bx bx-check-circle'></i> Complete Sale`;
  });
}

function finishSale() {
  document.getElementById('saleSuccessModal').classList.remove('active');
  const btn = document.querySelector('.btn-complete');
  btn.disabled  = false;
  btn.innerHTML = `<i class='bx bx-check-circle'></i> Complete Sale`;
  location.reload();
}

// ── TOAST ─────────────────────────────────────────────────────────
function showToast(msg, type='success') {
  const c = {success:'var(--xbox-green)', warn:'#f1c40f', error:'var(--danger)'};
  const t = document.createElement('div');
  t.style.cssText = `position:fixed;top:20px;left:50%;transform:translateX(-50%);background:${c[type]||c.success};color:${type==='warn'?'#000':'white'};padding:10px 24px;border-radius:50px;font-weight:600;font-size:13px;z-index:99999;box-shadow:0 4px 15px rgba(0,0,0,0.3);font-family:'Poppins',sans-serif;`;
  t.innerText = msg;
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 2800);
}

// ── INIT ──────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  renderChipBar();
  renderProductGrid();
  updateClock();
  us();
});
</script>
</body>
</html>