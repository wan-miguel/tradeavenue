<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
if (!isset($_SESSION['role'])) { header("Location: Login.php"); exit(); }

$displayName = $_SESSION['full_name'] ?? 'User';
$roleTitle = ucfirst($_SESSION['role'] ?? 'Staff');

function getTier($totalSpent) {
    if ($totalSpent >= 10000) return ['name' => 'GOLD',   'color' => 'var(--Y)', 'bg' => 'var(--YL)', 'border' => 'var(--YB)'];
    if ($totalSpent >= 5000)  return ['name' => 'SILVER', 'color' => '#bdc3c7', 'bg' => 'rgba(189,195,199,0.12)', 'border' => 'rgba(189,195,199,0.3)'];
    if ($totalSpent > 0)      return ['name' => 'BRONZE', 'color' => '#cd7f32', 'bg' => 'rgba(205,127,50,0.12)', 'border' => 'rgba(205,127,50,0.3)'];
    return ['name' => 'NEW', 'color' => '#888', 'bg' => 'rgba(136,136,136,0.1)', 'border' => 'rgba(136,136,136,0.2)'];
}

$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
$ur = $uq->get_result();
if ($row = $ur->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }
$profileImg = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
    : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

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

$sql = "SELECT c.*, COALESCE((SELECT SUM(total_amount) FROM sales s WHERE s.cust_id = c.cust_id), 0) as total_spent FROM customers c ORDER BY c.name ASC";
$result = $conn->query($sql);
$allCustomers = [];
while ($row = $result->fetch_assoc()) { $allCustomers[] = $row; }

$products_q = $conn->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id = c.cat_id ORDER BY p.name ASC");
$productList = [];
while($row = $products_q->fetch_assoc()) { $productList[] = $row; }

if(in_array($_SESSION['role']??'', ['admin','cashier','stocker'])){
$notifications=[];
foreach($productList as $p){
    if($p['stock']<=0) $notifications[]=["icon"=>"bx-error-circle","text"=>$p['name'],"sub"=>"Out of stock","type"=>"critical","prod_id"=>$p['prod_id']];
    elseif($p['stock']<10) $notifications[]=["icon"=>"bx-alarm-exclamation","text"=>$p['name'],"sub"=>$p['stock']." units left","type"=>"low","prod_id"=>$p['prod_id']];
}
} else { $notifications = []; }

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>TradeAvenue | Members</title>
  <link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
  <style>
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
      /* legacy aliases */
      --xbox-green:#168217; --bg-dark:#070a07;
      --card-bg:rgba(255,255,255,0.044); --card-border:rgba(255,255,255,0.085);
      --text-main:#f0f0f0; --text-dim:rgba(255,255,255,0.65); --text-muted:rgba(255,255,255,0.38);
      --danger:#f04040; --bg-gradient-color:rgba(22,130,23,0.09);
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
      --bg-dark:#eff1ef; --text-main:#0e1a0e; --text-dim:#3a4f3a; --text-muted:#7a907a;
      --card-bg:rgba(0,0,0,.034); --card-border:rgba(0,0,0,.095);
      --bg-gradient-color:rgba(22,130,23,0.05);
      --input-bg:#ffffff; --input-border:rgba(0,0,0,0.15);
      --modal-bg:#ffffff; --surface-1:#e8ece8; --surface-2:#dde2dd; --surface-3:#ccd2cc;
      --sidebar-bg:#fff;
    }

    /* Synchronized theme transitions */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; transition: background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease, box-shadow 0.35s ease; }
    .nav-sidebar { transition: width 0.3s cubic-bezier(0.4,0,0.2,1), background-color 0.35s ease, border-color 0.35s ease !important; }
    .nav-label { transition: opacity 0.2s ease !important; }

    body { font-family: 'Poppins', sans-serif; background: var(--bg); background-image: radial-gradient(ellipse 55% 38% at 0% 0%, rgba(22,130,23,.09) 0%, transparent 68%); color: var(--tx); min-height: 100vh; padding-left: 70px; font-size: 15px; line-height: 1.5; }

    /* ── FONT SIZE SCALING ──
       Only .container (the main scrollable content) zooms.
       Topbar, sidebar, and all modals/overlays are always excluded. ── */
    .container { transition: zoom 0.15s ease, background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease; }
    html.fs-n2 .container { zoom: 0.82; }
    html.fs-n1 .container { zoom: 0.91; }
    html.fs-1  .container { zoom: 1.08; }
    html.fs-2  .container { zoom: 1.15; }
    html.fs-3  .container { zoom: 1.22; }
    html.fs-4  .container { zoom: 1.30; }
    /* These must never zoom */
    .nav-sidebar, .topbar,
    .confirm-overlay, .modal-overlay, .cust-modal-overlay,
    .history-modal-overlay, .refresh-overlay, .dropdown { zoom: 1 !important; }

    /* ── SIDEBAR ── */
    .nav-sidebar { position:fixed; top:0; left:0; width:70px; height:100vh; background:var(--sf); backdrop-filter:blur(12px); z-index:900; display:flex; flex-direction:column; gap:8px; border-right:1px solid var(--bd); overflow-y:auto; overflow-x:hidden; white-space:nowrap; scrollbar-width:none; }
.nav-sidebar::-webkit-scrollbar { display:none; }
.nav-sidebar::before { content:""; position:absolute; right:0; top:0; height:100%; width:2px; background:linear-gradient(to bottom,transparent,var(--xbox-green),transparent); opacity:.8; z-index:10000; pointer-events:none; }
.nav-sidebar:hover { width:240px; border-right:1px solid var(--G); box-shadow:10px 0 30px rgba(0,0,0,.5); }
.sidebar-logo { display:flex; align-items:center; padding:20px 23px; height:70px; margin-bottom:10px; }
.sidebar-logo img { width:24px; min-width:24px; filter:drop-shadow(0 0 5px var(--xbox-green)); }
.sidebar-item { width:100%; height:50px; display:flex; align-items:center; padding:0 23px; text-decoration:none; color:var(--tx2); transition:all .2s; position:relative; }
.sidebar-item i { font-size:22px; min-width:24px; text-align:center; }
.nav-label { opacity:0; margin-left:18px; font-size:14px; font-weight:500; letter-spacing:.5px; color:inherit; }
.nav-sidebar:hover .nav-label { opacity:1; }
.sidebar-item.active { color:var(--G); background:var(--GL); }
.sidebar-item.active::after { content:""; position:absolute; left:0; width:3px; height:60%; background:var(--G); box-shadow:0 0 8px var(--GB); border-radius:0 4px 4px 0; }
.sidebar-item:hover { color:var(--G); background:var(--GL); }

    /* ── TOPBAR — POS/Inventory style ── */
    .topbar { display:flex; align-items:center; justify-content:space-between; padding:14px 30px; border-bottom:1px solid var(--bd); background:var(--sf); flex-shrink:0; gap:14px; }
    .profile-group { display:flex; align-items:center; gap:11px; }
    .avatar-slot { width:42px; height:42px; border-radius:50%; background:var(--G); border:2px solid var(--GB); cursor:pointer; overflow:hidden; flex-shrink:0; transition:.2s; }
    .avatar-slot:hover { transform:scale(1.08); border-color:var(--G); }
    .avatar-slot img { width:100%; height:100%; object-fit:cover; }
    .pname { font-size:15px; font-weight:700; color:var(--tx); }
    .prole { font-size:12px; color:var(--tx2); font-weight:500; margin-top:1px; }
    /* Center chip cluster */
    .tbc { display:flex; align-items:center; gap:9px; flex-wrap:nowrap; }
    .spill { display:flex; align-items:center; gap:8px; padding:7px 16px; border-radius:30px; background:var(--GL); border:1px solid var(--GB); }
    .sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:pulse 2s infinite; flex-shrink:0; }
    .slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
    .sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
    .sys-chip i { font-size:15px; }
    @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:0.4;} }
    .online { color:var(--G); } .offline { color:var(--D); }
    .charging { color:var(--G); animation:pulse 2s infinite; }
    #weather-icon { color:var(--Y); }
    /* Search bar */
    .search-area { flex:0 1 300px; position:relative; }
    .search-area input { width:100%; padding:8px 36px 8px 36px; border-radius:30px; border:1px solid var(--bd); background:var(--card); color:var(--tx); outline:none; font-family:'Poppins',sans-serif; font-size:13px; transition:.2s; }
    .search-area input:focus { border-color:var(--G); background:var(--cardH); }
    body.light-mode .search-area input { background:var(--sf2); }
    .search-area input::placeholder { color:var(--tx3); }
    .search-area i.search-icon { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; }
    .search-area i.refresh-btn { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:var(--tx3); cursor:pointer; transition:0.3s; }
    .search-area i.refresh-btn:hover { color:var(--G); }
    .search-area i.refresh-btn.spinning { animation:spin 1s linear infinite; color:var(--G); }
    @keyframes spin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
    .refresh-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.72); display:none; flex-direction:column; justify-content:center; align-items:center; z-index:4000; backdrop-filter:blur(6px); }
    .refresh-overlay.active { display:flex; }
    /* Action buttons */
    .action-icons { display:flex; gap:6px; align-items:center; position:relative; }
    .nav-btn { background:none; border:1px solid transparent; color:var(--tx2); font-size:20px; cursor:pointer; width:38px; height:38px; border-radius:9px; display:flex; align-items:center; justify-content:center; transition:.18s; position:relative; }
    .nav-btn:hover { color:var(--G); background:var(--GL); border-color:var(--GB); }
    .notif-badge { position:absolute; top:5px; right:5px; width:8px; height:8px; background:var(--D); border-radius:50%; border:2px solid var(--sf); }
    
    /* DROPDOWNS */
.dropdown{position:absolute;top:48px;right:0;width:306px;background:var(--mbg);border:1px solid var(--bd);border-radius:var(--r);display:none;flex-direction:column;z-index:1200;box-shadow:var(--shl);overflow:hidden;}
.dropdown.active{display:flex;}
.dropdown-header{padding:12px 16px;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;border-bottom:1px solid var(--bd);color:var(--tx2);display:flex;align-items:center;justify-content:space-between;}
.dropdown-header span{color:var(--G);}
.dropdown-item{padding:12px 18px;display:flex;align-items:center;gap:11px;color:var(--tx2);text-decoration:none;font-size:14px;font-weight:500;transition:.15s;}
.dropdown-item:hover{background:var(--GL);color:var(--tx);}
.notif-item{display:flex;align-items:center;gap:11px;padding:10px 14px;cursor:pointer;text-decoration:none;border-bottom:1px solid var(--bd);transition:background .18s;}
.notif-item:last-child{border-bottom:none;}
.notif-item:hover{background:rgba(255,255,255,.05);}
body.light-mode .notif-item:hover{background:rgba(0,0,0,.04);}
.notif-item:hover .notif-arrow{opacity:1;transform:translateX(0);}
.notif-icon-wrap{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.notif-icon-wrap.critical{background:rgba(255,62,62,.12);border:1px solid rgba(255,62,62,.25);color:var(--D);}
.notif-icon-wrap.low{background:rgba(241,196,15,.1);border:1px solid rgba(241,196,15,.25);color:var(--Y);}
.notif-icon-wrap.ok{background:rgba(22,130,23,.12);border:1px solid rgba(22,130,23,.25);color:var(--G);}
.notif-text-group{flex:1;min-width:0;}
.notif-name{font-size:13px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-sub{font-size:11px;color:var(--tx2);margin-top:1px;}
.notif-arrow{font-size:16px;color:var(--tx2);opacity:0;transform:translateX(-4px);transition:opacity .18s,transform .18s;flex-shrink:0;}
.notif-scroll{max-height:280px;overflow-y:auto;}
.notif-scroll::-webkit-scrollbar{width:3px;}
.notif-scroll::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}
.notif-footer{padding:9px 14px;border-top:1px solid var(--bd);}
.notif-footer a{display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;font-weight:600;color:var(--G);text-decoration:none;padding:7px;border-radius:8px;transition:background .18s;}
.notif-footer a:hover{background:var(--GL);}


    /* ── MODAL SYSTEM (matches inventory.php + pos.php) ── */
    @keyframes modalPop { from{opacity:0;transform:scale(0.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }

    .confirm-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.75); display: none; justify-content: center; align-items: center; z-index: 3000; backdrop-filter: blur(10px); }
    .confirm-overlay.active { display: flex; }
    .confirm-box { background: var(--modal-bg); border: 1px solid var(--card-border); border-radius: 20px; width: 360px; padding: 0; overflow: hidden; box-shadow: 0 30px 80px rgba(0,0,0,0.5); animation: modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); text-align: center; }
    .confirm-box-icon-zone { padding: 32px 24px 18px; background: linear-gradient(160deg, rgba(22,130,23,0.08) 0%, transparent 60%); }
    .confirm-box-icon-zone.danger-zone { background: linear-gradient(160deg, rgba(255,62,62,0.08) 0%, transparent 60%); }
    .confirm-box-icon-zone.yellow-zone { background: linear-gradient(160deg, rgba(241,196,15,0.08) 0%, transparent 60%); }
    .confirm-icon-ring { width: 64px; height: 64px; border-radius: 50%; margin: 0 auto 16px; display: flex; align-items: center; justify-content: center; font-size: 28px; }
    .confirm-icon-ring.green { background: rgba(22,130,23,0.15); border: 2px solid rgba(22,130,23,0.35); color: var(--xbox-green); }
    .confirm-icon-ring.red { background: rgba(255,62,62,0.12); border: 2px solid rgba(255,62,62,0.3); color: var(--danger); }
    .confirm-icon-ring.yellow { background: rgba(241,196,15,0.12); border: 2px solid rgba(241,196,15,0.3); color: var(--Y); }
    .confirm-box h4 { font-size: 17px; font-weight: 700; color: var(--text-main); margin-bottom: 8px; }
    .confirm-box p { font-size: 13px; color: var(--text-dim); line-height: 1.55; padding: 0 4px; }
    .confirm-btn-group { display: flex; gap: 10px; padding: 16px 24px 22px; }
    .confirm-btn { flex: 1; padding: 11px; border-radius: 10px; border: none; cursor: pointer; font-weight: 600; font-size: 13px; font-family: 'Poppins', sans-serif; display: flex; align-items: center; justify-content: center; gap: 6px; }
    .btn-yes { background: var(--xbox-green); color: white; }
    .btn-yes:hover { filter: brightness(1.15); box-shadow: 0 4px 14px rgba(22,130,23,0.4); }
    .btn-no { background: var(--card-bg); color: var(--text-dim); border: 1px solid var(--card-border) !important; }
    .btn-no:hover { background: var(--surface-2); color: var(--text-main); }
    .btn-danger { background: var(--danger); color: white; }
    .btn-danger:hover { filter: brightness(1.15); box-shadow: 0 4px 14px rgba(255,62,62,0.4); }

    /* Profile modal */
    .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.75); display: none; justify-content: center; align-items: center; z-index: 2000; backdrop-filter: blur(8px); }
    .modal-overlay.active { display: flex; }
    .profile-modal { background: var(--modal-bg); width: 340px; border-radius: 24px; border: 1px solid var(--card-border); overflow: hidden; box-shadow: 0 30px 80px rgba(0,0,0,0.5); animation: modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }
    .profile-modal-banner { height: 80px; background: linear-gradient(135deg, #0d4f0e 0%, #168217 50%, #1fa820 100%); }
    .profile-modal-body { padding: 0 26px 24px; text-align: center; }
    .modal-close { display: none; }
    .profile-large-avatar { width: 84px; height: 84px; border-radius: 50%; border: 4px solid var(--modal-bg); overflow: hidden; position: relative; cursor: pointer; margin: -42px auto 12px; box-shadow: 0 6px 20px rgba(0,0,0,0.3); }
    .profile-large-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .avatar-hint { position: absolute; bottom: 0; width: 100%; background: rgba(0,0,0,0.65); font-size: 9px; color: #fff; padding: 4px 0; opacity: 0; transition: opacity 0.2s; text-align: center; letter-spacing: 0.5px; }
    .profile-large-avatar:hover .avatar-hint { opacity: 1; }
    .profile-large-avatar:hover { box-shadow: 0 6px 20px rgba(22,130,23,0.4); }
    .profile-modal-body h2 { font-size: 17px; font-weight: 700; margin-bottom: 4px; color: var(--text-main); }
    .profile-role-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 12px; border-radius: 20px; font-size: 10px; font-weight: 700; letter-spacing: 0.8px; text-transform: uppercase; margin-bottom: 18px; background: rgba(22,130,23,0.12); color: var(--xbox-green); border: 1px solid rgba(22,130,23,0.25); }
    .profile-modal-close-btn { width: 100%; padding: 10px; border-radius: 10px; border: 1px solid var(--card-border); background: var(--card-bg); color: var(--text-dim); font-size: 13px; font-weight: 600; cursor: pointer; font-family: 'Poppins', sans-serif; }
    .profile-modal-close-btn:hover { background: var(--surface-2); color: var(--text-main); }

    /* Member / Edit modal */
    .cust-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.75); display: none; justify-content: center; align-items: center; z-index: 2500; backdrop-filter: blur(8px); }
    .cust-modal-overlay.active { display: flex; }
    .cust-modal { background: var(--modal-bg); width: 480px; border-radius: 20px; border: 1px solid var(--card-border); overflow: hidden; box-shadow: 0 30px 80px rgba(0,0,0,0.5); animation: modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); display: flex; flex-direction: column; }
    .cust-modal-header { padding: 22px 26px 18px; border-bottom: 1px solid var(--card-border); background: linear-gradient(135deg, rgba(22,130,23,0.1) 0%, transparent 55%); display: flex; align-items: center; justify-content: space-between; }
    .cust-modal-header-left { display: flex; align-items: center; gap: 12px; }
    .cust-modal-icon { width: 40px; height: 40px; border-radius: 10px; background: rgba(22,130,23,0.15); border: 1px solid rgba(22,130,23,0.3); display: flex; align-items: center; justify-content: center; font-size: 18px; color: var(--xbox-green); }
    .cust-modal-title { font-size: 16px; font-weight: 700; color: var(--text-main); margin: 0; }
    .cust-modal-subtitle { font-size: 11px; color: var(--text-dim); letter-spacing: 0.4px; margin: 1px 0 0; }
    .cust-modal-close { width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--card-border); background: var(--card-bg); color: var(--text-dim); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 18px; }
    .cust-modal-close:hover { background: var(--danger); border-color: var(--danger); color: white; }
    .cust-modal-body { padding: 22px 26px; overflow-y: auto; flex: 1; }
    .cust-modal-body::-webkit-scrollbar { width: 5px; }
    .cust-modal-body::-webkit-scrollbar-thumb { background: rgba(22,130,23,0.3); border-radius: 10px; }
    .cust-modal-footer { padding: 16px 26px 20px; border-top: 1px solid var(--card-border); display: flex; gap: 10px; }

    /* Form groups */
    .form-group { margin-bottom: 14px; }
    .form-group label { display: block; font-size: 10px; color: var(--text-dim); margin-bottom: 6px; letter-spacing: 1.2px; font-weight: 600; text-transform: uppercase; }
    .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 11px 14px; background: var(--input-bg); border: 1px solid var(--input-border); color: var(--text-main); border-radius: 9px; outline: none; font-family: 'Poppins', sans-serif; font-size: 13px; }
    .form-group input:focus, .form-group select:focus { border-color: var(--xbox-green); box-shadow: 0 0 0 3px rgba(22,130,23,0.12); }
    .form-group input::placeholder { color: var(--text-dim); }
    .modal-btn { padding: 11px 18px; border-radius: 9px; border: 1px solid var(--card-border); font-size: 13px; font-weight: 600; cursor: pointer; font-family: 'Poppins', sans-serif; display: flex; align-items: center; gap: 7px; }
    .modal-btn-cancel { flex: 1; background: var(--card-bg); color: var(--text-dim); }
    .modal-btn-cancel:hover { background: var(--surface-2); color: var(--text-main); }
    .modal-btn-save { flex: 2; background: var(--xbox-green); color: white; border-color: var(--xbox-green); justify-content: center; }
    .modal-btn-save:hover { filter: brightness(1.15); box-shadow: 0 4px 15px rgba(22,130,23,0.35); }

    /* History modal */
    .history-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.75); display: none; justify-content: center; align-items: center; z-index: 2500; backdrop-filter: blur(8px); }
    .history-modal-overlay.active { display: flex; }
    .history-modal { background: var(--modal-bg); width: 760px; max-width: 95vw; border-radius: 20px; border: 1px solid var(--card-border); overflow: hidden; box-shadow: 0 30px 80px rgba(0,0,0,0.5); animation: modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); display: flex; flex-direction: column; max-height: 80vh; }
    .history-modal-header { padding: 22px 26px 18px; border-bottom: 1px solid var(--card-border); background: linear-gradient(135deg, rgba(22,130,23,0.1) 0%, transparent 55%); display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
    .history-modal-body { padding: 20px 24px; overflow-y: auto; flex: 1; }
    .history-modal-body::-webkit-scrollbar { width: 5px; }
    .history-modal-body::-webkit-scrollbar-thumb { background: rgba(22,130,23,0.3); border-radius: 10px; }
    .history-table { width: 100%; border-collapse: collapse; }
    .history-table th { padding: 12px 16px; text-align: left; background: rgba(255,255,255,0.02); color: var(--xbox-green); font-size: 10px; text-transform: uppercase; letter-spacing: 1.2px; border-bottom: 1px solid var(--card-border); }
    .history-table td { padding: 13px 16px; text-align: left; border-bottom: 1px solid var(--card-border); font-size: 13px; color: var(--text-main); }
    .history-table tr:last-child td { border-bottom: none; }
    .history-table tr:hover td { background: rgba(255,255,255,0.02); }
    .history-modal-footer { padding: 14px 26px 18px; border-top: 1px solid var(--card-border); display: flex; justify-content: flex-end; flex-shrink: 0; }

    /* ── MAIN CONTENT ── */
    .container { padding: 28px 60px 60px; }

    /* Toolbar */
    .members-toolbar { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
    .members-toolbar-left { flex: 1; }
    .members-toolbar-left h2 { font-size: 26px; font-weight: 700; color: var(--tx); }
    .members-toolbar-left p { font-size: 13px; color: var(--tx2); margin-top: 3px; }

    .toolbar-controls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }

    /* Sort dropdown */
    .sort-dropdown-wrap { position: relative; }
    .sort-trigger { display: flex; align-items: center; gap: 7px; padding: 9px 14px; background: var(--card-bg); border: 1px solid var(--card-border); color: var(--text-dim); border-radius: 9px; cursor: pointer; font-size: 12px; font-weight: 600; font-family: 'Poppins', sans-serif; white-space: nowrap; }
    .sort-trigger:hover { border-color: rgba(22,130,23,0.4); color: var(--text-main); }
    .sort-trigger i { font-size: 15px; }
    .sort-menu { position: absolute; top: calc(100% + 6px); right: 0; width: 220px; background: var(--modal-bg); border: 1px solid var(--card-border); border-radius: 12px; box-shadow: 0 15px 40px rgba(0,0,0,0.4); z-index: 500; display: none; overflow: hidden; }
    .sort-menu.open { display: block; }
    .sort-menu-header { padding: 10px 14px; font-size: 10px; color: var(--text-dim); font-weight: 700; letter-spacing: 1px; text-transform: uppercase; border-bottom: 1px solid var(--card-border); }
    .sort-option { display: flex; align-items: center; gap: 10px; padding: 10px 14px; font-size: 12px; color: var(--text-dim); cursor: pointer; }
    .sort-option:hover { background: rgba(22,130,23,0.1); color: var(--text-main); }
    .sort-option.active { color: var(--xbox-green); background: rgba(22,130,23,0.08); }
    .sort-option i { font-size: 15px; width: 16px; text-align: center; }

    /* Tier filter chips */
    .tier-chips { display: flex; gap: 6px; flex-wrap: wrap; }
    .tier-chip { padding: 6px 12px; border-radius: 20px; font-size: 11px; font-weight: 700; cursor: pointer; border: 1px solid var(--card-border); color: var(--text-dim); background: var(--card-bg); letter-spacing: 0.3px; }
    .tier-chip.active-all { background: var(--xbox-green); color: white; border-color: var(--xbox-green); }
    .tier-chip.active-gold { background: var(--YL); color: var(--Y); border-color: var(--YB); }
    .tier-chip.active-silver { background: rgba(189,195,199,0.15); color: #bdc3c7; border-color: rgba(189,195,199,0.4); }
    .tier-chip.active-bronze { background: rgba(205,127,50,0.15); color: #cd7f32; border-color: rgba(205,127,50,0.4); }
    .tier-chip.active-new { background: rgba(136,136,136,0.15); color: #aaa; border-color: rgba(136,136,136,0.4); }

    .add-mbr-btn { background: var(--xbox-green); color: white; border: none; padding: 10px 18px; border-radius: 9px; font-weight: 600; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 7px; font-family: 'Poppins', sans-serif; box-shadow: 0 4px 15px rgba(22,130,23,0.25); white-space: nowrap; }
    .add-mbr-btn:hover { filter: brightness(1.1); transform: translateY(-2px); box-shadow: 0 6px 18px rgba(22,130,23,0.4); }

    /* Stats bar */
    .stats-bar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 24px; }
    .stat-card { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 14px; padding: 16px 20px; display: flex; align-items: center; gap: 14px; }
    .stat-icon { width: 42px; height: 42px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    .stat-icon.green { background: rgba(22,130,23,0.15); border: 1px solid rgba(22,130,23,0.3); color: var(--xbox-green); }
    .stat-icon.gold { background: var(--YL); border: 1px solid var(--YB); color: var(--Y); }
    .stat-icon.silver { background: rgba(189,195,199,0.12); border: 1px solid rgba(189,195,199,0.3); color: #bdc3c7; }
    .stat-icon.bronze { background: rgba(205,127,50,0.12); border: 1px solid rgba(205,127,50,0.3); color: #cd7f32; }
    .stat-info { min-width: 0; }
    .stat-value { font-size: 26px; font-weight: 700; color: var(--tx); line-height: 1; }
    .stat-label { font-size: 12px; color: var(--tx2); margin-top: 3px; }

    /* Pagination */
    .pagination-wrap { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
    .pagination-info { font-size: 12px; color: var(--text-dim); }
    .pagination-controls { display: flex; align-items: center; gap: 6px; }
    .page-btn { background: var(--card-bg); border: 1px solid var(--card-border); color: var(--text-main); padding: 6px 10px; border-radius: 6px; cursor: pointer; font-size: 13px; }
    .page-btn:hover:not(:disabled) { border-color: var(--xbox-green); color: var(--xbox-green); }
    .page-btn:disabled { opacity: 0.3; cursor: not-allowed; }
    .page-info { font-size: 12px; color: var(--text-dim); }

    /* Member cards grid */
    .members-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }

    .member-card { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 16px; overflow: hidden; position: relative; }
    .member-card:hover { border-color: rgba(22,130,23,0.4); box-shadow: 0 8px 24px rgba(0,0,0,0.2); transform: translateY(-2px); }
    .member-card-header { padding: 16px 18px 14px; display: flex; align-items: center; gap: 14px; border-bottom: 1px solid var(--card-border); }
    .member-avatar { width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 700; color: white; background: linear-gradient(135deg, #168217, #1fa820); flex-shrink: 0; border: 2px solid rgba(22,130,23,0.3); }
    .member-info { flex: 1; min-width: 0; }
    .member-name { font-size: 15px; font-weight: 700; color: var(--tx); cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .member-name:hover { color: var(--G); text-decoration: underline; }
    .member-contact { font-size: 12px; color: var(--tx2); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tier-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 20px; font-size: 10px; font-weight: 800; letter-spacing: 0.6px; border: 1px solid; flex-shrink: 0; }

    .member-card-body { padding: 14px 18px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .member-stat { }
    .member-stat-label { font-size: 11px; color: var(--tx2); font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase; margin-bottom: 3px; }
    .member-stat-value { font-size: 16px; font-weight: 700; color: var(--tx); }
    .member-stat-value.green { color: var(--G); }
    .member-stat-value.pts { color: var(--Y); }

    .member-card-footer { padding: 10px 18px 14px; display: flex; align-items: center; justify-content: space-between; }
    .member-since { font-size: 11px; color: var(--text-dim); display: flex; align-items: center; gap: 5px; }
    .member-actions { display: flex; gap: 6px; }
    .member-action-btn { width: 30px; height: 30px; border-radius: 7px; border: 1px solid var(--card-border); background: var(--card-bg); cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; }
    .member-action-btn.edit { color: #3498db; }
    .member-action-btn.edit:hover { background: rgba(52,152,219,0.15); border-color: rgba(52,152,219,0.4); }
    .member-action-btn.del { color: var(--danger); }
    .member-action-btn.del:hover { background: rgba(255,62,62,0.12); border-color: rgba(255,62,62,0.3); }

    .empty-state { text-align: center; padding: 80px 20px; color: var(--text-dim); }
    .empty-state i { font-size: 52px; color: rgba(22,130,23,0.2); display: block; margin-bottom: 14px; }
    .empty-state p { font-size: 15px; font-weight: 600; color: var(--text-main); margin-bottom: 5px; }
    .empty-state small { font-size: 12px; }

    ::-webkit-scrollbar { width: 6px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--card-border); border-radius: 10px; }
    ::-webkit-scrollbar-thumb:hover { background: var(--xbox-green); }

    /* Toast */
    .toast-container { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 99999; pointer-events: none; }
    .toast { padding: 11px 28px; border-radius: 50px; color: white; font-weight: 600; font-size: 13px; display: flex; align-items: center; gap: 8px; margin-bottom: 8px; animation: slideDown 0.4s forwards; font-family: 'Poppins', sans-serif; }
    .toast.success { background: var(--xbox-green); box-shadow: 0 5px 15px rgba(22,130,23,0.4); }
    .toast.error { background: var(--danger); box-shadow: 0 5px 15px rgba(255,62,62,0.4); }
    @keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }
  
    .field-error {
    border-color: var(--danger) !important;
    box-shadow: 0 0 0 3px rgba(255,62,62,0.12) !important;
    }
    .field-hint {
      font-size: 10px;
      margin-top: 4px;
      min-height: 14px;
    }
  </style>
</head>
<body>
<script>(function(){ if(localStorage.getItem('theme')==='light') document.body.classList.add('light-mode'); })();</script>

<div class="toast-container" id="toastContainer"></div>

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

<!-- Delete member confirm -->
<div id="deleteMemberModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone danger-zone">
      <div class="confirm-icon-ring red"><i class='bx bx-user-x'></i></div>
      <h4>Remove Member?</h4>
      <p>Sales history for this member will be unlinked. This action cannot be undone.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="closeDeleteModal()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-danger" id="confirmDeleteMemberBtn"><i class='bx bx-trash'></i> Remove</button>
    </div>
  </div>
</div>

<!-- Add/Edit member modal -->
<div id="custModalOverlay" class="cust-modal-overlay" onclick="if(event.target===this) closeCustModal()">
  <div class="cust-modal" onclick="event.stopPropagation()">
    <div class="cust-modal-header">
      <div class="cust-modal-header-left">
        <div class="cust-modal-icon" id="custModalIcon"><i class='bx bx-user-plus'></i></div>
        <div>
          <p class="cust-modal-title" id="custModalTitle">New Member</p>
          <p class="cust-modal-subtitle" id="custModalSubtitle">Fill in the details below</p>
        </div>
      </div>
      <button class="cust-modal-close" onclick="closeCustModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="cust-modal-body">
      <form id="custForm">
        <input type="hidden" id="formCustId">
        <div class="form-group">
          <label>Full Name *</label>
          <input type="text" id="formName" placeholder="e.g. Juan dela Cruz" required>
        </div>
        <div class="form-group">
          <label>Email Address *</label>
          <input type="email" id="formEmail" placeholder="example@email.com"
                oninput="validateEmail(this)" required>
          <div class="field-hint" id="emailHint" style="color:var(--text-dim);"></div>
        </div>
        <div class="form-group">
          <label>Phone Number *</label>
          <input type="text" id="formPhone" placeholder="e.g. 09171234567"
                oninput="validatePhone(this)" maxlength="13" required>
          <div class="field-hint" id="phoneHint" style="color:var(--text-dim);"></div>
        </div>
      </form>
    </div>
    <div class="cust-modal-footer">
      <button class="modal-btn modal-btn-cancel" onclick="closeCustModal()">Cancel</button>
      <button class="modal-btn modal-btn-save" onclick="submitCustForm()"><i class='bx bx-check'></i> Save Member</button>
    </div>
  </div>
</div>

<!-- Purchase history modal -->
<div id="historyModalOverlay" class="history-modal-overlay" onclick="if(event.target===this) closeHistoryModal()">
  <div class="history-modal" onclick="event.stopPropagation()">
    <div class="history-modal-header">
      <div style="display:flex;align-items:center;gap:12px;">
        <div class="cust-modal-icon"><i class='bx bx-receipt'></i></div>
        <div>
          <p class="cust-modal-title" id="historyTitle">Purchase History</p>
          <p class="cust-modal-subtitle" id="historySubtitle">All transactions for this member</p>
        </div>
      </div>
      <button class="cust-modal-close" onclick="closeHistoryModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="history-modal-body">
      <table class="history-table">
        <thead>
          <tr>
            <th>Ref #</th>
            <th>Items Purchased</th>
            <th>Total Amount</th>
            <th>Date / Time</th>
          </tr>
        </thead>
        <tbody id="historyBody">
          <tr><td colspan="4" style="text-align:center;padding:30px;color:var(--text-dim);">Loading...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="history-modal-footer">
      <button class="modal-btn modal-btn-cancel" onclick="closeHistoryModal()">Close</button>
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
<!-- Topbar -->
<div class="topbar">
  <!-- Left: avatar + name -->
  <div class="profile-group">
    <div class="avatar-slot" onclick="openProfileModal()"><img src="<?php echo $profileImg; ?>" alt="Profile"></div>
    <div>
      <div class="pname"><?php echo htmlspecialchars($displayName); ?></div>
      <div class="prole"><?php echo htmlspecialchars($roleTitle); ?></div>
    </div>
  </div>

  <!-- Center chip cluster -->
  <div class="tbc">
    <div class="spill">
      <div class="sdot"></div>
      <span class="slbl">Members · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Search -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="custSearch" placeholder="Search members..." oninput="filterAndRender()">
    <i class='bx bx-refresh refresh-btn' onclick="handleRefresh(this)"></i>
  </div>

  <!-- Right: action buttons -->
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
        <span><?php echo count($notifications);?> issue<?php echo count($notifications)>1?'s':'';?></span>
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
        <?php else:foreach($notifications as $n):?>
        <a class="notif-item" href="inventory.php?edit=<?php echo $n['prod_id'];?>">
          <div class="notif-icon-wrap <?php echo $n['type'];?>"><i class='bx <?php echo $n['icon'];?>'></i></div>
          <div class="notif-text-group">
            <div class="notif-name"><?php echo htmlspecialchars($n['text']);?></div>
            <div class="notif-sub"><?php echo htmlspecialchars($n['sub']);?></div>
          </div>
          <i class='bx bx-chevron-right notif-arrow'></i>
        </a>
        <?php endforeach;endif;?>
      </div>
      <?php if(!empty($notifications)):?>
      <div class="notif-footer"><a href="inventory.php"><i class='bx bx-package'></i> View full inventory</a></div>
      <?php endif;?>
    </div><?php endif; ?>
    <div id="settingsDrop" class="dropdown" style="width:320px;">
      <div class="dropdown-header">Settings</div>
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

<!-- Main content -->
<div class="container">

  <!-- Toolbar -->
  <div class="members-toolbar">
    <div class="members-toolbar-left">
      <h2>Member Directory</h2>
      <p id="memberCountLabel">Loading members...</p>
    </div>
    <div class="toolbar-controls">
      <!-- Tier filter chips -->
      <div class="tier-chips">
        <div class="tier-chip active-all" data-tier="all" onclick="setTierFilter('all',this)">All</div>
        <div class="tier-chip" data-tier="GOLD" onclick="setTierFilter('GOLD',this)" style="color:var(--Y);border-color:var(--YB);">🥇 Gold</div>
        <div class="tier-chip" data-tier="SILVER" onclick="setTierFilter('SILVER',this)" style="color:#bdc3c7;border-color:rgba(189,195,199,0.3);">🥈 Silver</div>
        <div class="tier-chip" data-tier="BRONZE" onclick="setTierFilter('BRONZE',this)" style="color:#cd7f32;border-color:rgba(205,127,50,0.3);">🥉 Bronze</div>
        <div class="tier-chip" data-tier="NEW" onclick="setTierFilter('NEW',this)" style="color:#888;border-color:rgba(136,136,136,0.2);">New</div>
      </div>
      <!-- Sort dropdown -->
      <div class="sort-dropdown-wrap">
        <button class="sort-trigger" onclick="toggleSortMenu()">
          <i class='bx bx-sort-alt-2'></i>
          <span id="sortLabel">Sort: A–Z</span>
          <i class='bx bx-chevron-down' style="margin-left:2px;"></i>
        </button>
        <div class="sort-menu" id="sortMenu">
          <div class="sort-menu-header">Sort By</div>
          <div class="sort-option active" data-sort="name_asc" onclick="setSort('name_asc','Sort: A–Z',this)"><i class='bx bx-sort-a-z'></i> Name A – Z</div>
          <div class="sort-option" data-sort="name_desc" onclick="setSort('name_desc','Sort: Z–A',this)"><i class='bx bx-sort-z-a'></i> Name Z – A</div>
          <div class="sort-option" data-sort="points_desc" onclick="setSort('points_desc','Sort: Points ↓',this)"><i class='bx bx-star'></i> Points: High to Low</div>
          <div class="sort-option" data-sort="points_asc" onclick="setSort('points_asc','Sort: Points ↑',this)"><i class='bx bx-star'></i> Points: Low to High</div>
          <div class="sort-option" data-sort="spent_desc" onclick="setSort('spent_desc','Sort: Spent ↓',this)"><i class='bx bx-trending-up'></i> Spent: High to Low</div>
          <div class="sort-option" data-sort="spent_asc" onclick="setSort('spent_asc','Sort: Spent ↑',this)"><i class='bx bx-trending-down'></i> Spent: Low to High</div>
          <div class="sort-option" data-sort="newest" onclick="setSort('newest','Sort: Newest',this)"><i class='bx bx-calendar-plus'></i> Newest First</div>
          <div class="sort-option" data-sort="oldest" onclick="setSort('oldest','Sort: Oldest',this)"><i class='bx bx-calendar-minus'></i> Oldest First</div>
        </div>
      </div>
      <button class="add-mbr-btn" onclick="openAddModal()"><i class='bx bx-user-plus'></i> New Member</button>
    </div>
  </div>

  <!-- Stats bar -->
  <div class="stats-bar" id="statsBar">
    <div class="stat-card"><div class="stat-icon green"><i class='bx bx-group'></i></div><div class="stat-info"><div class="stat-value" id="statTotal">0</div><div class="stat-label">Total Members</div></div></div>
    <div class="stat-card"><div class="stat-icon gold"><i class='bx bx-medal'></i></div><div class="stat-info"><div class="stat-value" id="statGold">0</div><div class="stat-label">Gold Members</div></div></div>
    <div class="stat-card"><div class="stat-icon silver"><i class='bx bx-medal'></i></div><div class="stat-info"><div class="stat-value" id="statSilver">0</div><div class="stat-label">Silver Members</div></div></div>
    <div class="stat-card"><div class="stat-icon bronze"><i class='bx bx-medal'></i></div><div class="stat-info"><div class="stat-value" id="statBronze">0</div><div class="stat-label">Bronze Members</div></div></div>
  </div>

  <!-- Pagination top -->
  <div class="pagination-wrap" id="paginationWrap">
    <span class="pagination-info" id="paginationInfo"></span>
    <div class="pagination-controls" id="paginationControls"></div>
  </div>

  <!-- Member cards -->
  <div class="members-grid" id="membersGrid"></div>

</div>

<script>
// ── DATA from PHP ──
const allMembers = <?php
  $out = [];
  foreach($allCustomers as $c) {
    $spent = floatval($c['total_spent']);
    $tier = getTier($spent);
    $out[] = [
      'id'         => (int)$c['cust_id'],
      'name'       => $c['name'],
      'email'      => $c['email_address'] ?: '',
      'phone'      => $c['phone'] ?: '',
      'spent'      => $spent,
      'points'     => floor($spent / 100),
      'tier'       => $tier['name'],
      'tierColor'  => $tier['color'],
      'tierBg'     => $tier['bg'],
      'tierBorder' => $tier['border'],
      'created_at' => $c['created_at'],
    ];
  }
  echo json_encode($out);
?>;

// ── STATE ──
let currentSort = 'name_asc';
let currentTier = 'all';
let currentPage = 1;
const perPage = 8;
let pendingDeleteId = null;

// ── INIT ──
document.addEventListener('DOMContentLoaded', () => {
  updateStats();
  filterAndRender();
  updateClock(); updateStatus();
});

// ── SORT & FILTER ──
function getFilteredSorted() {
  const q = document.getElementById('custSearch').value.toLowerCase().trim();
  let list = allMembers.filter(m => {
    const matchQ = !q || m.name.toLowerCase().includes(q) || m.email.toLowerCase().includes(q) || m.phone.includes(q);
    const matchT = currentTier === 'all' || m.tier === currentTier;
    return matchQ && matchT;
  });
  list.sort((a, b) => {
    switch(currentSort) {
      case 'name_asc':    return a.name.localeCompare(b.name);
      case 'name_desc':   return b.name.localeCompare(a.name);
      case 'points_desc': return b.points - a.points;
      case 'points_asc':  return a.points - b.points;
      case 'spent_desc':  return b.spent - a.spent;
      case 'spent_asc':   return a.spent - b.spent;
      case 'newest':      return new Date(b.created_at) - new Date(a.created_at);
      case 'oldest':      return new Date(a.created_at) - new Date(b.created_at);
      default: return 0;
    }
  });
  return list;
}

function filterAndRender() {
  currentPage = 1;
  renderGrid();
}

function setSort(key, label, el) {
  currentSort = key;
  document.getElementById('sortLabel').innerText = label;
  document.querySelectorAll('.sort-option').forEach(o => o.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('sortMenu').classList.remove('open');
  filterAndRender();
}

function setTierFilter(tier, el) {
  currentTier = tier;
  document.querySelectorAll('.tier-chip').forEach(c => {
    c.classList.remove('active-all','active-gold','active-silver','active-bronze','active-new');
  });
  const map = { all:'active-all', GOLD:'active-gold', SILVER:'active-silver', BRONZE:'active-bronze', NEW:'active-new' };
  el.classList.add(map[tier] || 'active-all');
  filterAndRender();
}

function toggleSortMenu() {
  document.getElementById('sortMenu').classList.toggle('open');
}

// ── RENDER ──
function renderGrid() {
  const list = getFilteredSorted();
  const totalPages = Math.max(1, Math.ceil(list.length / perPage));
  if (currentPage > totalPages) currentPage = totalPages;
  const start = (currentPage - 1) * perPage;
  const page = list.slice(start, start + perPage);
  const grid = document.getElementById('membersGrid');

  document.getElementById('memberCountLabel').innerText = list.length + ' member' + (list.length !== 1 ? 's' : '') + ' found';

  if (!page.length) {
    grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1;">
      <i class='bx bx-user-x'></i>
      <p>No members found</p>
      <small>Try a different search or filter</small>
    </div>`;
  } else {
    grid.innerHTML = page.map(m => {
      const initials = m.name.split(' ').map(w=>w[0]||'').slice(0,2).join('').toUpperCase();
      const dateStr = new Date(m.created_at).toLocaleDateString('en-PH', {month:'short', day:'numeric', year:'numeric'});
      return `<div class="member-card">
        <div class="member-card-header">
          <div class="member-avatar">${initials}</div>
          <div class="member-info">
            <div class="member-name" onclick="viewHistory(${m.id},'${m.name.replace(/'/g,"\\'")}','${m.email}')">${m.name}</div>
            <div class="member-contact">${m.email || m.phone || 'No contact info'}</div>
          </div>
          <div class="tier-badge" style="color:${m.tierColor};background:${m.tierBg};border-color:${m.tierBorder};">${m.tier}</div>
        </div>
        <div class="member-card-body">
          <div class="member-stat">
            <div class="member-stat-label">Total Spent</div>
            <div class="member-stat-value green">₱${m.spent.toLocaleString(undefined,{minimumFractionDigits:2})}</div>
          </div>
          <div class="member-stat">
            <div class="member-stat-label">Loyalty Points</div>
            <div class="member-stat-value pts">${m.points.toLocaleString()} pts</div>
          </div>
        </div>
        <div class="member-card-footer">
          <div class="member-since"><i class='bx bx-calendar-alt' style="font-size:13px;"></i> ${dateStr}</div>
          <div class="member-actions">
            <button class="member-action-btn edit" onclick="openEditModal(${m.id},'${m.name.replace(/'/g,"\\'")}','${m.email.replace(/'/g,"\\'")}','${m.phone}')" title="Edit"><i class='bx bx-edit'></i></button>
            <button class="member-action-btn del" onclick="promptDelete(${m.id})" title="Remove"><i class='bx bx-trash'></i></button>
          </div>
        </div>
      </div>`;
    }).join('');
  }

  // Pagination
  document.getElementById('paginationInfo').innerText = `Showing ${start+1}–${Math.min(start+perPage, list.length)} of ${list.length}`;
  const ctrl = document.getElementById('paginationControls');
  ctrl.innerHTML = `
    <button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button>
    <span class="page-info">Page ${currentPage} / ${totalPages}</span>
    <button class="page-btn" ${currentPage>=totalPages?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;
}

function changePage(s) { currentPage += s; renderGrid(); }

// ── STATS ──
function updateStats() {
  document.getElementById('statTotal').innerText = allMembers.length;
  document.getElementById('statGold').innerText = allMembers.filter(m=>m.tier==='GOLD').length;
  document.getElementById('statSilver').innerText = allMembers.filter(m=>m.tier==='SILVER').length;
  document.getElementById('statBronze').innerText = allMembers.filter(m=>m.tier==='BRONZE').length;
}

// ── CRUD MODALS ──
function openAddModal() {
  document.getElementById('custModalTitle').innerText = 'New Member';
  document.getElementById('custModalSubtitle').innerText = 'Fill in the details below';
  document.getElementById('custModalIcon').innerHTML = "<i class='bx bx-user-plus'></i>";
  document.getElementById('formCustId').value = '';
  document.getElementById('custForm').reset();
  document.getElementById('custModalOverlay').classList.add('active');
}
function openEditModal(id, name, email, phone) {
  document.getElementById('custModalTitle').innerText = 'Edit Member';
  document.getElementById('custModalSubtitle').innerText = 'Update member information';
  document.getElementById('custModalIcon').innerHTML = "<i class='bx bx-edit'></i>";
  document.getElementById('formCustId').value = id;
  document.getElementById('formName').value = name;
  document.getElementById('formEmail').value = email;
  document.getElementById('formPhone').value = phone;
  document.getElementById('custModalOverlay').classList.add('active');
}
function closeCustModal() {
  document.getElementById('custModalOverlay').classList.remove('active');
  resetCustFormHints();
}
// ── FIELD VALIDATORS ──
// ── FIELD VALIDATORS ──
function validateEmail(input) {
  const hint = document.getElementById('emailHint');
  const val  = input.value.trim();
  
  if (val.length === 0) {
    input.classList.remove('field-error');
    hint.style.color = 'var(--text-dim)';
    hint.textContent = '';
    return true; // email is optional
  }

  // UPDATED REGEX: Added \.com$ to ensure it ends specifically in .com
  const valid = /^[^\s@]+@[^\s@]+\.com$/.test(val);
  
  if (!valid) {
    input.classList.add('field-error');
    hint.style.color = 'var(--danger)';
    hint.textContent = '✗ Enter a valid .com email (e.g. juan@gmail.com).';
  } else {
    input.classList.remove('field-error');
    hint.style.color = 'var(--xbox-green)';
    hint.textContent = '✓ Valid .com email.';
  }
  return valid;
}

function validatePhone(input) {
  const hint = document.getElementById('phoneHint');
  const val  = input.value.trim();

  if (val.length === 0) {
    input.classList.remove('field-error');
    hint.style.color = 'var(--text-dim)';
    hint.textContent = '';
    return true; // phone is optional
  }

  // Accepts: 09XXXXXXXXX (11 digits) or +639XXXXXXXXX (13 chars)
  const valid = /^(09\d{9}|(\+63)9\d{9})$/.test(val);
  if (!valid) {
    input.classList.add('field-error');
    hint.style.color = 'var(--danger)';
    hint.textContent = '✗ Use 09XXXXXXXXX or +639XXXXXXXXX format.';
  } else {
    input.classList.remove('field-error');
    hint.style.color = 'var(--xbox-green)';
    hint.textContent = '✓ Valid number.';
  }
  return valid;
}

function resetCustFormHints() {
  ['formEmail','formPhone'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.classList.remove('field-error');
  });
  ['emailHint','phoneHint'].forEach(id => {
    const el = document.getElementById(id);
    if (el) { el.textContent = ''; el.style.color = 'var(--text-dim)'; }
  });
}

function submitCustForm() {
  const name    = document.getElementById('formName').value.trim();
  const emailEl = document.getElementById('formEmail');
  const phoneEl = document.getElementById('formPhone');

  if (!name) {
    showToast('Name is required.', 'error');
    document.getElementById('formName').focus();
    return;
  }

  const emailOk = validateEmail(emailEl);
  const phoneOk = validatePhone(phoneEl);
  if (!emailOk) { showToast('Please enter a valid email address.', 'error'); emailEl.focus(); return; }
  if (!phoneOk) { showToast('Please enter a valid Philippine phone number.', 'error'); phoneEl.focus(); return; }

  const isEdit = !!document.getElementById('formCustId').value;
  const data = {
    id:    document.getElementById('formCustId').value,
    name,
    email: emailEl.value.trim(),
    phone: phoneEl.value.trim()
  };

  fetch('manage_customer.php', {
    method:  'POST',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify(data)
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      closeCustModal();
      showToast(isEdit ? '✓ Member updated successfully.' : '✓ New member added!', 'success');
      setTimeout(() => location.reload(), 1500);
    } else {
      showToast(res.message || 'Error saving member.', 'error');
    }
  })
  .catch(() => showToast('Server error.', 'error'));
}

// ── DELETE ──
function promptDelete(id) {
  pendingDeleteId = id;
  document.getElementById('deleteMemberModal').classList.add('active');
}
function closeDeleteModal() {
  pendingDeleteId = null;
  document.getElementById('deleteMemberModal').classList.remove('active');
}
document.getElementById('confirmDeleteMemberBtn').onclick = function() {
  if (!pendingDeleteId) return;
  this.disabled = true;
  this.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Removing...`;

  fetch('manage_customer.php', {
    method:  'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body:    JSON.stringify({ id: pendingDeleteId })
  })
  .then(r => r.json())
  .then(res => {
    closeDeleteModal();
    if (res.success) {
      showToast('🗑 Member removed successfully.', 'success');
      setTimeout(() => location.reload(), 1500);
    } else {
      showToast(res.message || 'Error deleting member.', 'error');
    }
  })
  .catch(() => {
    showToast('Server error.', 'error');
  })
  .finally(() => {
    this.disabled = false;
    this.innerHTML = `<i class='bx bx-trash'></i> Remove`;
  });
};

// ── HISTORY ──
function viewHistory(id, name, email) {
  document.getElementById('historyTitle').innerText = name;
  document.getElementById('historySubtitle').innerText = email || 'Purchase history';
  document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" style="text-align:center;padding:30px;color:var(--text-dim);">Loading...</td></tr>';
  document.getElementById('historyModalOverlay').classList.add('active');
  fetch('get_customer_history.php?cust_id=' + id)
    .then(r => r.text())
    .then(html => { document.getElementById('historyBody').innerHTML = html || '<tr><td colspan="4" style="text-align:center;padding:20px;color:var(--text-dim);">No transactions found.</td></tr>'; });
}
function closeHistoryModal() { document.getElementById('historyModalOverlay').classList.remove('active'); }

// ── SYSTEM ──
function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(()=>window.location.reload(), 1500); }

async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature) + "°C";
    const wm = {0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode] || "Cloudy";
  } catch(e) {}
}
getLiveWeather(); setInterval(getLiveWeather, 600000);

function updateClock() { const n=new Date(); document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock,1000);

if('getBattery' in navigator) { navigator.getBattery().then(b=>{ const u=()=>{ const l=Math.floor(b.level*100); document.getElementById('battery-level').innerText=l+'%'; document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':'bx bx-battery'); }; u(); b.onlevelchange=u; b.onchargingchange=u; }); }

const updateStatus=()=>{ document.getElementById('wifi-icon').className=navigator.onLine?'bx bx-wifi online':'bx bx-wifi-off offline'; };
window.addEventListener('online',updateStatus); window.addEventListener('offline',updateStatus);

function toggleTheme() { document.body.classList.toggle('light-mode'); const l=document.body.classList.contains('light-mode'); const i=document.getElementById('themeIcon'); if(i)i.className=l?'bx bx-sun':'bx bx-moon'; localStorage.setItem('theme',l?'light':'dark'); }
// Sync icon on load (body class already set by early inline script)
(function(){ const l=document.body.classList.contains('light-mode'); const i=document.getElementById('themeIcon'); if(i)i.className=l?'bx bx-sun':'bx bx-moon'; })();

// ── FONT SIZE PREFERENCE (shared key: ta_font_size) ───────────────
const FONT_STEPS={'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};
function applyFontSize(val){
  const n=String(parseInt(val));
  const html=document.documentElement;
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  const cls=n.startsWith('-')?'fs-n'+n.slice(1):(n==='0'?'':'fs-'+n);
  if(cls)html.classList.add(cls);
  localStorage.setItem('ta_font_size',n);
  const lbl=document.getElementById('fontSizeLabel'); if(lbl)lbl.textContent=FONT_STEPS[n]||'Default';
  const slider=document.getElementById('fontSizeSlider'); if(slider)slider.value=n;
}
function resetFontSize(){ applyFontSize(0); }
(function(){
  const saved=localStorage.getItem('ta_font_size');
  if(saved!==null) applyFontSize(saved);
  else { const lbl=document.getElementById('fontSizeLabel'); if(lbl)lbl.textContent='Default'; }
})();

function openProfileModal() { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }

function toggleDropdown(id) { document.querySelectorAll('.dropdown').forEach(d=>{if(d.id!==id)d.classList.remove('active');}); document.getElementById(id).classList.toggle('active'); }
document.addEventListener('click', function(e) {
  if (!e.target.closest('.action-icons')) document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active'));
  if (!e.target.closest('.sort-dropdown-wrap')) document.getElementById('sortMenu').classList.remove('open');
});

function previewAndSubmit() { if(document.getElementById('profile_pix').files[0]) document.getElementById('confirmUploadModal').classList.add('active'); }
function executeUpload() { const f=document.getElementById('profile_pix').files[0]; if(f){ const r=new FileReader(); r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;}; r.readAsDataURL(f); document.getElementById('confirmUploadModal').classList.remove('active'); setTimeout(()=>document.getElementById('profileForm').submit(),600); } }
function cancelUpload() { document.getElementById('profile_pix').value=''; document.getElementById('confirmUploadModal').classList.remove('active'); }

function showToast(msg, type='success') {
  const tc = document.getElementById('toastContainer');
  const t = document.createElement('div');
  t.className = 'toast ' + type;
  t.innerHTML = `<i class='bx ${type==='success'?'bx-check-circle':'bx-error-circle'}'></i> ${msg}`;
  tc.appendChild(t);
  setTimeout(() => t.remove(), 3000);
}

// ── AUTO-OPEN EDIT MODAL FROM NOTIFICATION DEEP-LINK ──
  // Triggered when arriving from dashboard notification: inventory.php?edit=PROD_ID
  (function(){
    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit');
    if(editId){
      const prod = products.find(p => String(p.prod_id) === String(editId));
      if(prod){
        // Small delay so the page renders first
        setTimeout(() => editProduct(prod), 300);
      }
      // Clean the URL so refreshing doesn't re-open the modal
      history.replaceState(null, '', window.location.pathname);
    }
  })();
</script>
</body>
</html>