<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','security'])) {
    header("Location: Login.php"); exit();
}

// Fetch users WITH recovery_email
$users_res = $conn->query("SELECT user_id, username, full_name, role, last_login, recovery_email FROM users ORDER BY full_name ASC");
$allUsers = [];
while ($u = $users_res->fetch_assoc()) { $allUsers[] = $u; }
$totalUsers  = count($allUsers);
$adminCount    = count(array_filter($allUsers, fn($u) => $u['role'] === 'admin'));
$cashierCount  = count(array_filter($allUsers, fn($u) => $u['role'] === 'cashier'));
$stockerCount  = count(array_filter($allUsers, fn($u) => $u['role'] === 'stocker'));
$analystCount  = count(array_filter($allUsers, fn($u) => $u['role'] === 'dss_analyst'));
$securityCount = count(array_filter($allUsers, fn($u) => $u['role'] === 'security'));
$supervisorCount=count(array_filter($allUsers, fn($u) => $u['role'] === 'supervisor'));

$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
$ur = $uq->get_result();
if ($row = $ur->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }

$displayName = $_SESSION['full_name'] ?? 'Admin';
$roleTitle   = ucfirst($_SESSION['role'] ?? 'Administrator');
$currentSessionUser = $_SESSION['username'] ?? '';
$profileImg  = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
    : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_pix'])) {
    $target_dir = "uploads/"; if (!file_exists($target_dir)) { mkdir($target_dir, 0777, true); }
    $ext   = pathinfo($_FILES["profile_pix"]["name"], PATHINFO_EXTENSION);
    $tfile = $target_dir . "profile_" . $_SESSION['user_id'] . "." . $ext;
    if (move_uploaded_file($_FILES["profile_pix"]["tmp_name"], $tfile)) {
        $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE user_id = ?");
        $stmt->bind_param("si", $tfile, $_SESSION['user_id']); $stmt->execute();
        $_SESSION['profile_image'] = $tfile;
    }
}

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
  <title>TradeAvenue | Team Portal</title>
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
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; transition: background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease, box-shadow 0.35s ease; }
    .nav-sidebar { transition: width 0.3s cubic-bezier(0.4,0,0.2,1), background-color 0.35s ease, border-color 0.35s ease !important; }
    .nav-label { transition: opacity 0.2s ease !important; }

    body { font-family:'Poppins',sans-serif; background:var(--bg); background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%); color:var(--tx); min-height:100vh; padding-left:70px; overflow-x:hidden; font-size:15px; line-height:1.5; }

    /* ── FONT SIZE SCALING ──
       Only .container (main content) zooms.
       Topbar, sidebar, all modals and overlays are always excluded. ── */
    .container { transition: zoom 0.15s ease, background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease; }
    html.fs-n2 .container { zoom: 0.82; }
    html.fs-n1 .container { zoom: 0.91; }
    html.fs-1  .container { zoom: 1.08; }
    html.fs-2  .container { zoom: 1.15; }
    html.fs-3  .container { zoom: 1.22; }
    html.fs-4  .container { zoom: 1.30; }
    /* These must never zoom */
    .nav-sidebar, .topbar,
    .confirm-overlay, .modal-overlay, .staff-modal-overlay,
    .refresh-overlay, .dropdown { zoom: 1 !important; }

    /* ── SIDEBAR ── */
    .nav-sidebar { position:fixed; top:0; left:0; width:70px; height:100vh; background:var(--sf); backdrop-filter:blur(12px); z-index:900; display:flex; flex-direction:column; gap:8px; border-right:1px solid var(--bd); overflow-y:auto; overflow-x:hidden; white-space:nowrap; scrollbar-width:none; }
    .nav-sidebar::-webkit-scrollbar { display:none; }
    .nav-sidebar::before { content:""; position:absolute; right:0; top:0; height:100%; width:2px; background:linear-gradient(to bottom,transparent,var(--G),transparent); opacity:.8; z-index:10000; pointer-events:none; }
    .nav-sidebar:hover { width:240px; border-right:1px solid var(--G); box-shadow:10px 0 30px rgba(0,0,0,.5); }
    .sidebar-logo { display:flex; align-items:center; padding:20px 23px; height:70px; margin-bottom:10px; }
    .sidebar-logo img { width:24px; min-width:24px; filter:drop-shadow(0 0 5px var(--G)); }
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
    .sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:tbpulse 2s infinite; flex-shrink:0; }
    .slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
    .sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
    .sys-chip i { font-size:15px; }
    @keyframes tbpulse { 0%,100%{opacity:1;} 50%{opacity:0.4;} }
    .online { color:var(--G); } .offline { color:var(--D); }
    .charging { color:var(--G); animation:tbpulse 2s infinite; }
    #weather-icon { color:var(--Y); }
    /* Search */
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

    /* ── MODAL SYSTEM ── */
    @keyframes modalPop { from{opacity:0;transform:scale(0.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }

    .confirm-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:3500; backdrop-filter:blur(10px); }
    .confirm-overlay.active { display:flex; }
    .confirm-box { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:20px; width:360px; padding:0; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); text-align:center; }
    .confirm-box-icon-zone { padding:32px 24px 18px; background:linear-gradient(160deg, rgba(22,130,23,0.08) 0%, transparent 60%); }
    .confirm-box-icon-zone.danger-zone { background:linear-gradient(160deg, rgba(255,62,62,0.08) 0%, transparent 60%); }
    .confirm-box-icon-zone.yellow-zone { background:linear-gradient(160deg, rgba(241,196,15,0.08) 0%, transparent 60%); }
    .confirm-box-icon-zone.success-zone { background:linear-gradient(160deg, rgba(22,130,23,0.1) 0%, transparent 60%); }
    .confirm-icon-ring { width:64px; height:64px; border-radius:50%; margin:0 auto 16px; display:flex; align-items:center; justify-content:center; font-size:28px; }
    .confirm-icon-ring.green  { background:rgba(22,130,23,0.15);  border:2px solid rgba(22,130,23,0.35);  color:var(--xbox-green); }
    .confirm-icon-ring.red    { background:rgba(255,62,62,0.12);  border:2px solid rgba(255,62,62,0.3);   color:var(--danger); }
    .confirm-icon-ring.yellow { background:rgba(241,196,15,0.12); border:2px solid rgba(241,196,15,0.3); color:var(--Y); }
    .confirm-box h4 { font-size:17px; font-weight:700; color:var(--text-main); margin-bottom:8px; }
    .confirm-box p  { font-size:13px; color:var(--text-dim); line-height:1.55; padding:0 4px; }
    .confirm-btn-group { display:flex; gap:10px; padding:16px 24px 22px; }
    .confirm-btn { flex:1; padding:11px; border-radius:10px; border:none; cursor:pointer; font-weight:600; font-size:13px; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:6px; }
    .btn-yes    { background:var(--xbox-green); color:white; }
    .btn-yes:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(22,130,23,0.4); }
    .btn-no     { background:var(--card-bg); color:var(--text-dim); border:1px solid var(--card-border) !important; }
    .btn-no:hover  { background:var(--surface-2); color:var(--text-main); }
    .btn-danger { background:var(--danger); color:white; }
    .btn-danger:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(255,62,62,0.4); }

    /* Profile modal */
    .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:2000; backdrop-filter:blur(8px); }
    .modal-overlay.active { display:flex; }
    .profile-modal { background:var(--modal-bg); width:340px; border-radius:24px; border:1px solid var(--card-border); overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }
    .profile-modal-banner { height:80px; background:linear-gradient(135deg, #0d4f0e 0%, #168217 50%, #1fa820 100%); }
    .profile-modal-body { padding:0 26px 24px; text-align:center; }
    .profile-large-avatar { width:84px; height:84px; border-radius:50%; border:4px solid var(--modal-bg); overflow:hidden; position:relative; cursor:pointer; margin:-42px auto 12px; box-shadow:0 6px 20px rgba(0,0,0,0.3); }
    .profile-large-avatar img { width:100%; height:100%; object-fit:cover; }
    .avatar-hint { position:absolute; bottom:0; width:100%; background:rgba(0,0,0,0.65); font-size:9px; color:#fff; padding:4px 0; opacity:0; transition:opacity 0.2s; text-align:center; letter-spacing:0.5px; }
    .profile-large-avatar:hover .avatar-hint { opacity:1; }
    .profile-large-avatar:hover { box-shadow:0 6px 20px rgba(22,130,23,0.4); }
    .profile-modal-body h2 { font-size:17px; font-weight:700; margin-bottom:4px; color:var(--text-main); }
    .profile-role-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 12px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:0.8px; text-transform:uppercase; margin-bottom:18px; background:rgba(22,130,23,0.12); color:var(--xbox-green); border:1px solid rgba(22,130,23,0.25); }
    .profile-modal-close-btn { width:100%; padding:10px; border-radius:10px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; }
    .profile-modal-close-btn:hover { background:var(--surface-2); color:var(--text-main); }

    /* Staff add/edit modal */
    .staff-modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:2500; backdrop-filter:blur(8px); }
    .staff-modal-overlay.active { display:flex; }
    .staff-modal { background:var(--modal-bg); width:480px; border-radius:20px; border:1px solid var(--card-border); overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); display:flex; flex-direction:column; max-height:90vh; }
    .staff-modal-header { padding:22px 26px 18px; border-bottom:1px solid var(--card-border); background:linear-gradient(135deg, rgba(22,130,23,0.1) 0%, transparent 55%); display:flex; align-items:center; justify-content:space-between; flex-shrink:0; }
    .staff-modal-header-left { display:flex; align-items:center; gap:12px; }
    .staff-modal-icon { width:40px; height:40px; border-radius:10px; background:rgba(22,130,23,0.15); border:1px solid rgba(22,130,23,0.3); display:flex; align-items:center; justify-content:center; font-size:18px; color:var(--xbox-green); }
    .staff-modal-title { font-size:16px; font-weight:700; color:var(--text-main); margin:0; }
    .staff-modal-subtitle { font-size:11px; color:var(--text-dim); letter-spacing:0.4px; margin:1px 0 0; }
    .staff-modal-close { width:32px; height:32px; border-radius:8px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:18px; }
    .staff-modal-close:hover { background:var(--danger); border-color:var(--danger); color:white; }
    .staff-modal-body { padding:22px 26px; overflow-y:auto; flex:1; }
    .staff-modal-body::-webkit-scrollbar { width:5px; }
    .staff-modal-body::-webkit-scrollbar-thumb { background:rgba(22,130,23,0.3); border-radius:10px; }
    .staff-modal-footer { padding:16px 26px 20px; border-top:1px solid var(--card-border); display:flex; gap:10px; flex-shrink:0; }

    /* Form groups */
    .form-group { margin-bottom:14px; }
    .form-group label { display:block; font-size:10px; color:var(--text-dim); margin-bottom:6px; letter-spacing:1.2px; font-weight:600; text-transform:uppercase; }
    .form-group input, .form-group select { width:100%; padding:11px 14px; background:var(--input-bg); border:1px solid var(--input-border); color:var(--text-main); border-radius:9px; outline:none; font-family:'Poppins',sans-serif; font-size:13px; }
    .form-group input:focus, .form-group select:focus { border-color:var(--xbox-green); box-shadow:0 0 0 3px rgba(22,130,23,0.12); }
    .form-group input::placeholder { color:var(--text-dim); }
    .form-group select option { background:var(--input-bg); color:var(--text-main); }
    .form-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    .modal-btn { padding:11px 18px; border-radius:9px; border:1px solid var(--card-border); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; gap:7px; }
    .modal-btn-cancel { flex:1; background:var(--card-bg); color:var(--text-dim); justify-content:center; }
    .modal-btn-cancel:hover { background:var(--surface-2); color:var(--text-main); }
    .modal-btn-save { flex:2; background:var(--xbox-green); color:white; border-color:var(--xbox-green); justify-content:center; }
    .modal-btn-save:hover { filter:brightness(1.15); box-shadow:0 4px 15px rgba(22,130,23,0.35); }
    .modal-btn-save:disabled { opacity:0.55; pointer-events:none; }

    /* Field hint / divider */
    .pw-hint { font-size:10px; color:var(--text-dim); margin-top:4px; }
    .form-section-divider { display:flex; align-items:center; gap:10px; margin:18px 0 14px; }
    .form-section-divider span { font-size:10px; color:var(--text-dim); font-weight:700; text-transform:uppercase; letter-spacing:1px; white-space:nowrap; }
    .form-section-divider::before, .form-section-divider::after { content:''; flex:1; height:1px; background:var(--card-border); }

    /* Recovery email note */
    .email-note { display:flex; align-items:flex-start; gap:8px; padding:9px 12px; background:rgba(22,130,23,0.06); border:1px solid rgba(22,130,23,0.18); border-radius:8px; margin-top:-6px; margin-bottom:14px; font-size:11px; color:var(--text-dim); line-height:1.5; }
    .email-note i { color:var(--xbox-green); font-size:14px; flex-shrink:0; margin-top:1px; }

    /* ── MAIN CONTENT ── */
    .container { padding:28px 60px 60px; }

    .page-header { display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:28px; }
    .page-header h1 { font-size:30px; font-weight:700; letter-spacing:-0.5px; color:var(--tx); }
    .page-header p { font-size:13px; color:var(--tx2); margin-top:4px; }
    .btn-new-staff { background:var(--xbox-green); color:white; border:none; padding:10px 18px; border-radius:9px; font-weight:600; font-size:13px; cursor:pointer; display:flex; align-items:center; gap:7px; font-family:'Poppins',sans-serif; box-shadow:0 4px 15px rgba(22,130,23,0.25); white-space:nowrap; }
    .btn-new-staff:hover { filter:brightness(1.1); transform:translateY(-2px); box-shadow:0 6px 18px rgba(22,130,23,0.4); }

    .stats-bar { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:24px; }
    .stat-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:14px; padding:16px 20px; display:flex; align-items:center; gap:14px; }
    .stat-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
    .stat-icon.green  { background:rgba(22,130,23,0.15);  border:1px solid rgba(22,130,23,0.3);  color:var(--xbox-green); }
    .stat-icon.blue   { background:rgba(52,152,219,0.12); border:1px solid rgba(52,152,219,0.3); color:#3498db; }
    .stat-icon.silver { background:rgba(189,195,199,0.12);border:1px solid rgba(189,195,199,0.3);color:#bdc3c7; }
    .stat-info { min-width:0; }
    .stat-value { font-size:26px; font-weight:700; color:var(--tx); line-height:1; }
    .stat-label { font-size:12px; color:var(--tx2); margin-top:3px; }

    .team-toolbar { display:flex; align-items:center; gap:10px; margin-bottom:18px; flex-wrap:wrap; }
    .team-toolbar-left { flex:1; }
    .team-toolbar-left span { font-size:12px; color:var(--text-dim); }

    .sort-dropdown-wrap { position:relative; }
    .sort-trigger { display:flex; align-items:center; gap:7px; padding:9px 14px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); border-radius:9px; cursor:pointer; font-size:12px; font-weight:600; font-family:'Poppins',sans-serif; white-space:nowrap; }
    .sort-trigger:hover { border-color:rgba(22,130,23,0.4); color:var(--text-main); }
    .sort-menu { position:absolute; top:calc(100% + 6px); right:0; width:210px; background:var(--modal-bg); border:1px solid var(--card-border); border-radius:12px; box-shadow:0 15px 40px rgba(0,0,0,0.4); z-index:500; display:none; overflow:hidden; }
    .sort-menu.open { display:block; }
    .sort-menu-header { padding:10px 14px; font-size:10px; color:var(--text-dim); font-weight:700; letter-spacing:1px; text-transform:uppercase; border-bottom:1px solid var(--card-border); }
    .sort-option { display:flex; align-items:center; gap:10px; padding:10px 14px; font-size:12px; color:var(--text-dim); cursor:pointer; }
    .sort-option:hover { background:rgba(22,130,23,0.1); color:var(--text-main); }
    .sort-option.active { color:var(--xbox-green); background:rgba(22,130,23,0.08); }
    .sort-option i { font-size:15px; width:16px; text-align:center; }

    .view-toggle { display:flex; background:var(--card-bg); border:1px solid var(--card-border); border-radius:9px; overflow:hidden; }
    .view-btn { padding:8px 13px; border:none; background:none; color:var(--text-dim); cursor:pointer; font-size:16px; display:flex; align-items:center; }
    .view-btn.active { background:var(--xbox-green); color:white; }
    .view-btn:hover:not(.active) { color:var(--text-main); background:rgba(255,255,255,0.05); }

    .role-chips { display:flex; gap:6px; }
    .role-chip { padding:6px 12px; border-radius:20px; font-size:11px; font-weight:700; cursor:pointer; border:1px solid var(--card-border); color:var(--text-dim); background:var(--card-bg); }
    .role-chip.active-all    { background:var(--xbox-green); color:white; border-color:var(--xbox-green); }
    .role-chip.active-admin      { background:rgba(46,204,113,0.15);  color:#2ecc71;  border-color:rgba(46,204,113,0.35); }
    .role-chip.active-cashier    { background:rgba(189,195,199,0.12); color:#bdc3c7;  border-color:rgba(189,195,199,0.3); }
    .role-chip.active-stocker    { background:rgba(245,158,11,0.12);  color:#f59e0b;  border-color:rgba(245,158,11,0.3); }
    .role-chip.active-dss_analyst{ background:rgba(139,92,246,0.12);  color:#a78bfa;  border-color:rgba(139,92,246,0.3); }
    .role-chip.active-security   { background:rgba(240,64,64,0.10);   color:#f87171;  border-color:rgba(240,64,64,0.25); }
    .role-chip.active-supervisor { background:rgba(59,130,246,0.12);  color:#60a5fa;  border-color:rgba(59,130,246,0.3); }

    .pagination-wrap { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; }
    .pagination-info { font-size:12px; color:var(--text-dim); }
    .pagination-controls { display:flex; align-items:center; gap:6px; }
    .page-btn { background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-main); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px; }
    .page-btn:hover:not(:disabled) { border-color:var(--xbox-green); color:var(--xbox-green); }
    .page-btn:disabled { opacity:0.3; cursor:not-allowed; }
    .page-info { font-size:12px; color:var(--text-dim); }

    /* ── GRID VIEW ── */
    .staff-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:16px; }
    .staff-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:18px; overflow:hidden; position:relative; transition:all .2s; }
    .staff-card:hover { border-color:rgba(22,130,23,0.4); box-shadow:0 8px 28px rgba(0,0,0,0.2); transform:translateY(-3px); }
    .staff-card-header { padding:20px 20px 16px; display:flex; align-items:flex-start; justify-content:space-between; border-bottom:1px solid var(--card-border); }
    .staff-avatar-wrap { display:flex; align-items:center; gap:14px; }
    .staff-avatar { width:48px; height:48px; border-radius:12px; background:linear-gradient(135deg, rgba(22,130,23,0.25), rgba(22,130,23,0.1)); border:1px solid rgba(22,130,23,0.25); display:flex; align-items:center; justify-content:center; font-size:20px; font-weight:700; color:var(--xbox-green); flex-shrink:0; }
    .staff-name { font-size:15px; font-weight:700; color:var(--tx); line-height:1.2; }
    .staff-username { font-size:12px; color:var(--G); font-family:monospace; margin-top:3px; }
    .staff-card-header-right { display:flex; flex-direction:column; align-items:flex-end; gap:8px; }
    .role-badge { padding:3px 10px; border-radius:20px; font-size:10px; font-weight:800; letter-spacing:0.6px; border:1px solid; display:inline-flex; align-items:center; gap:4px; }
    .role-admin      { background:rgba(46,204,113,0.12);  color:#2ecc71;  border-color:rgba(46,204,113,0.3); }
    .role-cashier    { background:rgba(189,195,199,0.08); color:#bdc3c7;  border-color:rgba(189,195,199,0.2); }
    .role-stocker    { background:rgba(245,158,11,0.12);  color:#f59e0b;  border-color:rgba(245,158,11,0.3); }
    .role-dss_analyst{ background:rgba(139,92,246,0.12);  color:#a78bfa;  border-color:rgba(139,92,246,0.3); }
    .role-security   { background:rgba(240,64,64,0.10);   color:#f87171;  border-color:rgba(240,64,64,0.25); }
    .role-supervisor { background:rgba(59,130,246,0.12);  color:#60a5fa;  border-color:rgba(59,130,246,0.3); }
    .status-dot { width:9px; height:9px; border-radius:50%; }
    .dot-online  { background:#2ecc71; box-shadow:0 0 8px rgba(46,204,113,0.6); animation:pulseDot 2s infinite; }
    .dot-offline { background:#555; }
    @keyframes pulseDot { 0%,100%{opacity:1;transform:scale(1);}50%{opacity:0.6;transform:scale(1.15);} }
    .staff-card-body { padding:14px 20px; }
    .staff-meta { display:flex; align-items:center; gap:7px; font-size:12px; color:var(--tx2); margin-bottom:6px; }
    .staff-meta i { font-size:14px; }
    /* Email meta row */
    .staff-email-meta { display:flex; align-items:center; gap:7px; font-size:11px; margin-bottom:4px; }
    .staff-email-meta i { font-size:13px; flex-shrink:0; }
    .staff-email-meta .email-set   { color:var(--xbox-green); }
    .staff-email-meta .email-unset { color:var(--text-dim); font-style:italic; }
    .staff-current-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 9px; border-radius:20px; font-size:10px; font-weight:700; background:rgba(22,130,23,0.1); color:var(--xbox-green); border:1px solid rgba(22,130,23,0.2); margin-top:4px; }
    .staff-card-footer { padding:12px 20px 16px; display:flex; gap:8px; border-top:1px solid var(--card-border); }
    .staff-action-btn { flex:1; padding:9px; border-radius:8px; border:1px solid var(--card-border); background:var(--card-bg); cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px; font-size:12px; font-weight:600; font-family:'Poppins',sans-serif; }
    .staff-action-btn.edit  { color:#3498db; }
    .staff-action-btn.edit:hover  { background:rgba(52,152,219,0.12); border-color:rgba(52,152,219,0.35); }
    .staff-action-btn.remove{ color:var(--danger); }
    .staff-action-btn.remove:hover{ background:rgba(255,62,62,0.1); border-color:rgba(255,62,62,0.3); }
    .staff-action-btn.session{ color:var(--text-dim); cursor:default; font-size:11px; }

    /* ── LIST VIEW ── */
    .staff-list { display:flex; flex-direction:column; gap:8px; }
    .staff-list-row { background:var(--card-bg); border:1px solid var(--card-border); border-radius:12px; padding:14px 20px; display:flex; align-items:center; gap:16px; transition:all .2s; }
    .staff-list-row:hover { border-color:rgba(22,130,23,0.35); background:rgba(22,130,23,0.03); transform:translateX(3px); }
    .staff-list-avatar { width:38px; height:38px; border-radius:9px; background:rgba(22,130,23,0.12); border:1px solid rgba(22,130,23,0.2); display:flex; align-items:center; justify-content:center; font-size:16px; font-weight:700; color:var(--xbox-green); flex-shrink:0; }
    .staff-list-info { flex:1; min-width:0; }
    .staff-list-name { font-size:14px; font-weight:700; color:var(--tx); }
    .staff-list-sub  { font-size:12px; color:var(--tx2); font-family:monospace; }
    .staff-list-email { font-size:10px; margin-top:2px; display:flex; align-items:center; gap:4px; }
    .staff-list-email.set   { color:var(--xbox-green); }
    .staff-list-email.unset { color:var(--text-dim); font-style:italic; }
    .staff-list-actions { display:flex; align-items:center; gap:8px; flex-shrink:0; }
    .staff-list-action-btn { width:32px; height:32px; border-radius:7px; border:1px solid var(--card-border); background:var(--card-bg); cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:15px; }
    .staff-list-action-btn.edit   { color:#3498db; }
    .staff-list-action-btn.edit:hover   { background:rgba(52,152,219,0.12); border-color:rgba(52,152,219,0.35); }
    .staff-list-action-btn.remove { color:var(--danger); }
    .staff-list-action-btn.remove:hover { background:rgba(255,62,62,0.1); border-color:rgba(255,62,62,0.3); }

    .empty-state { text-align:center; padding:80px 20px; }
    .empty-state i { font-size:52px; color:rgba(22,130,23,0.2); display:block; margin-bottom:14px; }
    .empty-state p { font-size:15px; font-weight:600; color:var(--text-main); margin-bottom:5px; }
    .empty-state small { font-size:12px; color:var(--text-dim); }

    ::-webkit-scrollbar { width:6px; }
    ::-webkit-scrollbar-track { background:transparent; }
    ::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:10px; }
    ::-webkit-scrollbar-thumb:hover { background:var(--xbox-green); }

    .toast-container { position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:99999; pointer-events:none; }
    .toast { padding:11px 28px; border-radius:50px; color:white; font-weight:600; font-size:13px; display:flex; align-items:center; gap:8px; margin-bottom:8px; animation:slideDown 0.4s forwards; font-family:'Poppins',sans-serif; }
    .toast.success { background:var(--xbox-green); box-shadow:0 5px 15px rgba(22,130,23,0.4); }
    .toast.error   { background:var(--danger); box-shadow:0 5px 15px rgba(255,62,62,0.4); }
    .toast.warn    { background:var(--Y); color:#fff; box-shadow:0 5px 15px var(--YB); }
    @keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }
  </style>
</head>
<body>
<script>(function(){ if(localStorage.getItem('theme')==='light') document.body.classList.add('light-mode'); })();</script>

<div class="toast-container" id="toastContainer"></div>

<div id="refreshOverlay" class="refresh-overlay">
  <i class='bx bx-loader-alt bx-spin' style="font-size:50px;color:var(--xbox-green);"></i>
  <p style="margin-top:15px;font-weight:600;letter-spacing:2px;">SYSTEM SCANNING...</p>
</div>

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

<div id="deleteStaffModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone danger-zone">
      <div class="confirm-icon-ring red"><i class='bx bx-user-x'></i></div>
      <h4>Revoke Access?</h4>
      <p>This will permanently remove this team member's account and system access. This cannot be undone.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="closeDeleteModal()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-danger" id="confirmDeleteStaffBtn"><i class='bx bx-trash'></i> Revoke Access</button>
    </div>
  </div>
</div>

<div id="successModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone success-zone">
      <div class="confirm-icon-ring green"><i class='bx bx-check-shield'></i></div>
      <h4 id="successTitle">Action Successful</h4>
      <p id="successMessage">The system has been updated.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-yes" onclick="handleSuccessDone()" style="flex:unset;padding:11px 40px;"><i class='bx bx-check'></i> Continue</button>
    </div>
  </div>
</div>

<!-- ══ ADD STAFF MODAL ══ -->
<div id="addStaffModal" class="staff-modal-overlay" onclick="if(event.target===this) closeAddModal()">
  <div class="staff-modal" onclick="event.stopPropagation()">
    <div class="staff-modal-header">
      <div class="staff-modal-header-left">
        <div class="staff-modal-icon"><i class='bx bx-user-plus'></i></div>
        <div>
          <p class="staff-modal-title">Add Team Member</p>
          <p class="staff-modal-subtitle">Assign access credentials and role</p>
        </div>
      </div>
      <button class="staff-modal-close" onclick="closeAddModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="staff-modal-body">
      <form id="addStaffForm">
        <input type="hidden" name="action" value="add">

        <div class="form-row-2">
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="full_name" placeholder="e.g. Juan dela Cruz" required>
          </div>
          <div class="form-group">
            <label>Username *</label>
            <input type="text" name="username" placeholder="e.g. juandoe24" required>
          </div>
        </div>

        <div class="form-group">
          <label>System Role *</label>
          <select name="role">
            <option value="cashier">🏪 Cashier — POS, Inventory, Customers</option>
            <option value="stocker">📦 Inventory Stocker — Inventory view only</option>
            <option value="supervisor">👁 Store Supervisor — POS, Reports, Customers, Performance</option>
            <option value="dss_analyst">🧠 DSS Analyst — DSS &amp; Reports only</option>
            <option value="security">🔒 Security Manager — Logs &amp; Team Portal view</option>
            <option value="admin">⚡ Administrator — Full system access</option>
          </select>
        </div>

        <!-- ── Recovery Email ── -->
        <div class="form-section-divider"><span>Password Recovery</span></div>
        <div class="email-note">
          <i class='bx bx-info-circle'></i>
          <span>The recovery email is used to send a password reset link if the user gets locked out. It can be added or changed later.</span>
        </div>
        <div class="form-group">
          <label>Recovery Email <span style="color:var(--text-dim);font-weight:400;text-transform:none;letter-spacing:0;">(optional)</span></label>
          <div style="position:relative;">
            <i class='bx bx-envelope' style="position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--text-dim);font-size:16px;"></i>
            <input type="email" name="recovery_email" id="add_recovery_email"
                   placeholder="e.g. juan@gmail.com"
                   style="padding-left:38px;">
          </div>
        </div>

        <!-- ── Password ── -->
        <div class="form-section-divider"><span>Credentials</span></div>
        <div class="form-group">
          <label>Password *</label>
          <div style="position:relative;">
            <input type="password" name="password" id="add_password"
                   placeholder="Min. 6 characters" required
                   oninput="checkPasswordStrength(this)"
                   style="padding-right:42px;">
            <i class='bx bx-hide' id="add_pw_eye"
               onclick="togglePwVisibility('add_password','add_pw_eye')"
               style="position:absolute;right:13px;top:50%;transform:translateY(-50%);cursor:pointer;color:var(--text-dim);font-size:18px;"></i>
          </div>
          <div class="pw-hint" id="add_pw_hint">Use a strong, unique password for this account.</div>
        </div>
        <div class="form-group">
          <label>Confirm Password *</label>
          <div style="position:relative;">
            <input type="password" id="add_confirm_password"
                   placeholder="Re-enter password" required
                   oninput="checkConfirmPassword()"
                   style="padding-right:42px;">
            <i class='bx bx-hide' id="add_confirm_pw_eye"
               onclick="togglePwVisibility('add_confirm_password','add_confirm_pw_eye')"
               style="position:absolute;right:13px;top:50%;transform:translateY(-50%);cursor:pointer;color:var(--text-dim);font-size:18px;"></i>
          </div>
          <div class="pw-hint" id="add_confirm_hint">Re-enter your password to confirm.</div>
        </div>

      </form>
    </div>
    <div class="staff-modal-footer">
      <button class="modal-btn modal-btn-cancel" onclick="closeAddModal()">Cancel</button>
      <button class="modal-btn modal-btn-save" id="addStaffSubmitBtn" onclick="submitAddStaff()"><i class='bx bx-check-circle'></i> Create Account</button>
    </div>
  </div>
</div>

<!-- ══ EDIT STAFF MODAL ══ -->
<div id="editStaffModal" class="staff-modal-overlay" onclick="if(event.target===this) closeEditModal()">
  <div class="staff-modal" onclick="event.stopPropagation()">
    <div class="staff-modal-header">
      <div class="staff-modal-header-left">
        <div class="staff-modal-icon"><i class='bx bx-edit'></i></div>
        <div>
          <p class="staff-modal-title">Edit Team Member</p>
          <p class="staff-modal-subtitle" id="editModalSubtitle">Update profile or reset password</p>
        </div>
      </div>
      <button class="staff-modal-close" onclick="closeEditModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="staff-modal-body">
      <form id="editStaffForm">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="user_id" id="edit_user_id">

        <div class="form-row-2">
          <div class="form-group">
            <label>Full Name *</label>
            <input type="text" name="full_name" id="edit_full_name" required>
          </div>
          <div class="form-group">
            <label>Username *</label>
            <input type="text" name="username" id="edit_username" required>
          </div>
        </div>

        <div class="form-group">
          <label>System Role</label>
          <select name="role" id="edit_role">
            <option value="cashier">🏪 Cashier — POS, Inventory, Customers</option>
            <option value="stocker">📦 Inventory Stocker — Inventory view only</option>
            <option value="supervisor">👁 Store Supervisor — POS, Reports, Customers, Performance</option>
            <option value="dss_analyst">🧠 DSS Analyst — DSS &amp; Reports only</option>
            <option value="security">🔒 Security Manager — Logs &amp; Team Portal view</option>
            <option value="admin">⚡ Administrator — Full system access</option>
          </select>
        </div>

        <!-- ── Recovery Email ── -->
        <div class="form-section-divider"><span>Password Recovery</span></div>
        <div class="email-note">
          <i class='bx bx-info-circle'></i>
          <span>This email will receive password reset links. Leaving it blank removes the recovery option for this account.</span>
        </div>
        <div class="form-group">
          <label>Recovery Email <span style="color:var(--text-dim);font-weight:400;text-transform:none;letter-spacing:0;">(optional)</span></label>
          <div style="position:relative;">
            <i class='bx bx-envelope' style="position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--text-dim);font-size:16px;"></i>
            <input type="email" name="recovery_email" id="edit_recovery_email"
                   placeholder="e.g. juan@gmail.com"
                   style="padding-left:38px;">
          </div>
          <div class="pw-hint" id="edit_email_hint">Leave blank to remove recovery email.</div>
        </div>

        <!-- ── Password ── -->
        <div class="form-section-divider"><span>Change Password</span></div>
        <div class="form-group">
          <label>New Password</label>
          <div style="position:relative;">
            <input type="password" name="password" id="edit_password"
                   placeholder="Leave blank to keep current"
                   oninput="checkEditPasswordStrength(this)"
                   style="padding-right:42px;">
            <i class='bx bx-hide' id="edit_pw_eye"
               onclick="togglePwVisibility('edit_password','edit_pw_eye')"
               style="position:absolute;right:13px;top:50%;transform:translateY(-50%);cursor:pointer;color:var(--text-dim);font-size:18px;"></i>
          </div>
          <div class="pw-hint" id="edit_pw_hint">Leave blank to keep the current password.</div>
        </div>
        <div class="form-group">
          <label>Confirm New Password</label>
          <div style="position:relative;">
            <input type="password" id="edit_confirm_password"
                   placeholder="Re-enter new password"
                   oninput="checkEditConfirmPassword()"
                   style="padding-right:42px;">
            <i class='bx bx-hide' id="edit_confirm_pw_eye"
               onclick="togglePwVisibility('edit_confirm_password','edit_confirm_pw_eye')"
               style="position:absolute;right:13px;top:50%;transform:translateY(-50%);cursor:pointer;color:var(--text-dim);font-size:18px;"></i>
          </div>
          <div class="pw-hint" id="edit_confirm_hint">Re-enter to confirm the new password.</div>
        </div>

      </form>
    </div>
    <div class="staff-modal-footer">
      <button class="modal-btn modal-btn-cancel" onclick="closeEditModal()">Cancel</button>
      <button class="modal-btn modal-btn-save" id="editStaffSubmitBtn" onclick="submitEditStaff()"><i class='bx bx-save'></i> Save Changes</button>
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
      <span class="slbl">Team Portal · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Search -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="staffSearch" placeholder="Search team members..." oninput="filterAndRender()">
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
      <div class="dropdown-header">INVENTORY ALERTS<?php if(!empty($notifications)):?><span><?php echo count($notifications);?> issue<?php echo count($notifications)>1?'s':'';?></span><?php endif;?></div>
      <div class="notif-scroll">
        <?php if(empty($notifications)):?>
        <a class="notif-item" style="cursor:default;"><div class="notif-icon-wrap ok"><i class='bx bx-check-circle'></i></div><div class="notif-text-group"><div class="notif-name">All stocks are normal</div><div class="notif-sub">No action required</div></div></a>
        <?php else:foreach($notifications as $n):?>
        <a class="notif-item" href="inventory.php?edit=<?php echo $n['prod_id'];?>">
          <div class="notif-icon-wrap <?php echo $n['type'];?>"><i class='bx <?php echo $n['icon'];?>'></i></div>
          <div class="notif-text-group"><div class="notif-name"><?php echo htmlspecialchars($n['text']);?></div><div class="notif-sub"><?php echo htmlspecialchars($n['sub']);?></div></div>
          <i class='bx bx-chevron-right notif-arrow'></i>
        </a>
        <?php endforeach;endif;?>
      </div>
      <?php if(!empty($notifications)):?><div class="notif-footer"><a href="inventory.php"><i class='bx bx-package'></i> View full inventory</a></div><?php endif;?>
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
  <div class="page-header">
    <div>
      <h1>Team Portal</h1>
      <p>Manage team authorization and system access roles.</p>
    </div>
    <?php if($_SESSION['role']==='admin'): ?><button class="btn-new-staff" onclick="openAddModal()"><i class='bx bx-user-plus'></i> Add Member</button><?php endif; ?>
  </div>

  <div class="stats-bar">
    <div class="stat-card"><div class="stat-icon green"><i class='bx bx-group'></i></div><div class="stat-info"><div class="stat-value"><?php echo $totalUsers; ?></div><div class="stat-label">Total Users</div></div></div>
    <div class="stat-card"><div class="stat-icon blue"><i class='bx bx-shield-quarter'></i></div><div class="stat-info"><div class="stat-value"><?php echo $adminCount; ?></div><div class="stat-label">Administrators</div></div></div>
    <div class="stat-card"><div class="stat-icon silver"><i class='bx bx-store-alt'></i></div><div class="stat-info"><div class="stat-value"><?php echo $cashierCount; ?></div><div class="stat-label">Cashiers</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.3);color:#f59e0b;"><i class='bx bx-package'></i></div><div class="stat-info"><div class="stat-value"><?php echo $stockerCount; ?></div><div class="stat-label">Stockers</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(139,92,246,.12);border:1px solid rgba(139,92,246,.3);color:#a78bfa;"><i class='bx bx-brain'></i></div><div class="stat-info"><div class="stat-value"><?php echo $analystCount; ?></div><div class="stat-label">DSS Analysts</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(240,64,64,.10);border:1px solid rgba(240,64,64,.25);color:#f87171;"><i class='bx bx-shield-alt-2'></i></div><div class="stat-info"><div class="stat-value"><?php echo $securityCount; ?></div><div class="stat-label">Security</div></div></div>
    <div class="stat-card"><div class="stat-icon" style="background:rgba(59,130,246,.12);border:1px solid rgba(59,130,246,.3);color:#60a5fa;"><i class='bx bx-glasses'></i></div><div class="stat-info"><div class="stat-value"><?php echo $supervisorCount; ?></div><div class="stat-label">Supervisors</div></div></div>
  </div>

  <div class="team-toolbar">
    <div class="team-toolbar-left"><span id="teamCountLabel"><?php echo $totalUsers; ?> team members</span></div>
    <div class="role-chips">
      <div class="role-chip active-all"  data-role="all"        onclick="setRoleFilter('all',this)">All</div>
      <div class="role-chip" data-role="admin"       onclick="setRoleFilter('admin',this)"       style="color:#2ecc71;border-color:rgba(46,204,113,0.3);">⚡ Admin</div>
      <div class="role-chip" data-role="cashier"     onclick="setRoleFilter('cashier',this)"     style="color:#bdc3c7;border-color:rgba(189,195,199,0.2);">🏪 Cashier</div>
      <div class="role-chip" data-role="stocker"     onclick="setRoleFilter('stocker',this)"     style="color:#f59e0b;border-color:rgba(245,158,11,0.3);">📦 Stocker</div>
      <div class="role-chip" data-role="dss_analyst" onclick="setRoleFilter('dss_analyst',this)" style="color:#a78bfa;border-color:rgba(139,92,246,0.3);">🧠 DSS Analyst</div>
      <div class="role-chip" data-role="security"    onclick="setRoleFilter('security',this)"    style="color:#f87171;border-color:rgba(240,64,64,0.25);">🔒 Security</div>
      <div class="role-chip" data-role="supervisor"  onclick="setRoleFilter('supervisor',this)"  style="color:#60a5fa;border-color:rgba(59,130,246,0.3);">👁 Supervisor</div>
    </div>
    <div class="sort-dropdown-wrap">
      <button class="sort-trigger" onclick="toggleSortMenu()">
        <i class='bx bx-sort-alt-2'></i><span id="sortLabel">Sort: A–Z</span><i class='bx bx-chevron-down'></i>
      </button>
      <div class="sort-menu" id="sortMenu">
        <div class="sort-menu-header">Sort By</div>
        <div class="sort-option active" data-sort="name_asc"     onclick="setSort('name_asc','Sort: A–Z',this)"><i class='bx bx-sort-a-z'></i> Name A – Z</div>
        <div class="sort-option"        data-sort="name_desc"    onclick="setSort('name_desc','Sort: Z–A',this)"><i class='bx bx-sort-z-a'></i> Name Z – A</div>
        <div class="sort-option"        data-sort="role_admin"      onclick="setSort('role_admin','Sort: Admins first',this)"><i class='bx bx-shield-quarter'></i> Admins First</div>
        <div class="sort-option"        data-sort="role_cashier"    onclick="setSort('role_cashier','Sort: Cashiers first',this)"><i class='bx bx-store-alt'></i> Cashiers First</div>
        <div class="sort-option"        data-sort="role_stocker"    onclick="setSort('role_stocker','Sort: Stockers first',this)"><i class='bx bx-package'></i> Stockers First</div>
        <div class="sort-option"        data-sort="role_analyst"    onclick="setSort('role_analyst','Sort: Analysts first',this)"><i class='bx bx-brain'></i> Analysts First</div>
        <div class="sort-option"        data-sort="role_security"   onclick="setSort('role_security','Sort: Security first',this)"><i class='bx bx-shield-alt-2'></i> Security First</div>
        <div class="sort-option"        data-sort="role_supervisor" onclick="setSort('role_supervisor','Sort: Supervisors first',this)"><i class='bx bx-glasses'></i> Supervisors First</div>
        <div class="sort-option"        data-sort="status_online"onclick="setSort('status_online','Sort: Online first',this)"><i class='bx bx-radio-circle-marked'></i> Online First</div>
        <div class="sort-option"        data-sort="email_set"    onclick="setSort('email_set','Sort: Email set first',this)"><i class='bx bx-envelope'></i> Email Set First</div>
      </div>
    </div>
    <div class="view-toggle">
      <button class="view-btn active" id="viewGrid" onclick="setView('grid')" title="Grid view"><i class='bx bx-grid-alt'></i></button>
      <button class="view-btn" id="viewList" onclick="setView('list')" title="List view"><i class='bx bx-list-ul'></i></button>
    </div>
  </div>

  <div class="pagination-wrap" id="paginationWrap">
    <span class="pagination-info" id="paginationInfo"></span>
    <div class="pagination-controls" id="paginationControls"></div>
  </div>

  <div id="staffOutput"></div>
</div>

<script>
const allStaff = <?php
  $out = [];
  foreach ($allUsers as $u) {
    $isOnline = false;
    if (!empty($u['last_login'])) {
      $isOnline = (time() - strtotime($u['last_login'])) < 60;
    }
    $out[] = [
      'id'            => (int)$u['user_id'],
      'fullName'      => $u['full_name'],
      'username'      => $u['username'],
      'role'          => $u['role'],
      'lastLogin'     => $u['last_login'] ?? '',
      'isOnline'      => $isOnline,
      'isCurrent'     => ($u['username'] === $currentSessionUser),
      'recoveryEmail' => $u['recovery_email'] ?? '',   // ← NEW
    ];
  }
  echo json_encode($out);
?>;

const currentSessionUser = <?php echo json_encode($currentSessionUser); ?>;

let currentSort = 'name_asc';
let currentRole = 'all';
let currentView = 'grid';
let currentPage = 1;
const perPage   = 9;
let pendingDeleteId = null;
let reloadOnSuccess = false;

document.addEventListener('DOMContentLoaded', () => { filterAndRender(); updateClock(); updateStatus(); });

function getFilteredSorted() {
  const q = document.getElementById('staffSearch').value.toLowerCase().trim();
  let list = allStaff.filter(u => {
    const matchQ = !q || u.fullName.toLowerCase().includes(q) || u.username.toLowerCase().includes(q)
                      || (u.recoveryEmail && u.recoveryEmail.toLowerCase().includes(q));
    const matchR = currentRole === 'all' || u.role === currentRole;
    return matchQ && matchR;
  });
  list.sort((a, b) => {
    switch (currentSort) {
      case 'name_asc':     return a.fullName.localeCompare(b.fullName);
      case 'name_desc':    return b.fullName.localeCompare(a.fullName);
      case 'role_admin':    return a.role === b.role ? 0 : a.role === 'admin' ? -1 : 1;
      case 'role_cashier':  return a.role === b.role ? 0 : a.role === 'cashier' ? -1 : 1;
      case 'role_stocker':  return a.role === b.role ? 0 : a.role === 'stocker' ? -1 : 1;
      case 'role_analyst':  return a.role === b.role ? 0 : a.role === 'dss_analyst' ? -1 : 1;
      case 'role_security': return a.role === b.role ? 0 : a.role === 'security' ? -1 : 1;
      case 'role_supervisor':return a.role === b.role ? 0 : a.role === 'supervisor' ? -1 : 1;
      case 'status_online':return a.isOnline === b.isOnline ? 0 : a.isOnline ? -1 : 1;
      case 'email_set':    return (!!b.recoveryEmail) - (!!a.recoveryEmail);
      default: return 0;
    }
  });
  return list;
}

function filterAndRender() { currentPage = 1; render(); }

function setSort(key, label, el) {
  currentSort = key;
  document.getElementById('sortLabel').innerText = label;
  document.querySelectorAll('.sort-option').forEach(o => o.classList.remove('active'));
  el.classList.add('active');
  document.getElementById('sortMenu').classList.remove('open');
  filterAndRender();
}

function setRoleFilter(role, el) {
  currentRole = role;
  document.querySelectorAll('.role-chip').forEach(c => {
    c.classList.remove('active-all','active-admin','active-cashier','active-stocker','active-dss_analyst','active-security','active-supervisor');
  });
  el.classList.add('active-' + role);
  filterAndRender();
}

function setView(v) {
  currentView = v;
  document.getElementById('viewGrid').classList.toggle('active', v==='grid');
  document.getElementById('viewList').classList.toggle('active', v==='list');
  render();
}

function toggleSortMenu() { document.getElementById('sortMenu').classList.toggle('open'); }

function render() {
  const list = getFilteredSorted();
  const totalPages = Math.max(1, Math.ceil(list.length / perPage));
  if (currentPage > totalPages) currentPage = totalPages;
  const start = (currentPage - 1) * perPage;
  const page  = list.slice(start, start + perPage);

  document.getElementById('teamCountLabel').innerText = list.length + ' team member' + (list.length !== 1 ? 's' : '');

  const out = document.getElementById('staffOutput');
  if (!page.length) {
    out.innerHTML = `<div class="empty-state"><i class='bx bx-user-x'></i><p>No team members found</p><small>Try a different search or filter</small></div>`;
  } else if (currentView === 'grid') {
    out.innerHTML = `<div class="staff-grid">${page.map(renderGridCard).join('')}</div>`;
  } else {
    out.innerHTML = `<div class="staff-list">${page.map(renderListRow).join('')}</div>`;
  }

  document.getElementById('paginationInfo').innerText = `Showing ${start+1}–${Math.min(start+perPage,list.length)} of ${list.length}`;
  document.getElementById('paginationControls').innerHTML = `
    <button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button>
    <span class="page-info">Page ${currentPage} / ${totalPages}</span>
    <button class="page-btn" ${currentPage>=totalPages?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;
}

function changePage(s) { currentPage += s; render(); }
function getInitials(name) { return name.split(' ').map(w=>w[0]||'').slice(0,2).join('').toUpperCase(); }

function getRoleMeta(role) {
  const map = {
    admin:       { cls:'role-admin',       label:'⚡ Admin' },
    cashier:     { cls:'role-cashier',     label:'🏪 Cashier' },
    stocker:     { cls:'role-stocker',     label:'📦 Stocker' },
    dss_analyst: { cls:'role-dss_analyst', label:'🧠 DSS Analyst' },
    security:    { cls:'role-security',    label:'🔒 Security' },
    supervisor:  { cls:'role-supervisor',  label:'👁 Supervisor' },
  };
  return map[role] || { cls:'role-cashier', label:role };
}

function renderGridCard(u) {
  const rm = getRoleMeta(u.role);
  const dotClass  = u.isOnline ? 'dot-online' : 'dot-offline';
  const loginStr  = u.lastLogin ? new Date(u.lastLogin).toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'}) : 'Never logged in';
  const emailHtml = u.recoveryEmail
    ? `<div class="staff-email-meta"><i class='bx bx-envelope email-set'></i><span class="email-set">${u.recoveryEmail}</span></div>`
    : `<div class="staff-email-meta"><i class='bx bx-envelope-open email-unset'></i><span class="email-unset">No recovery email set</span></div>`;
  return `<div class="staff-card">
    <div class="staff-card-header">
      <div class="staff-avatar-wrap">
        <div class="staff-avatar">${getInitials(u.fullName)}</div>
        <div>
          <div class="staff-name">${u.fullName}</div>
          <div class="staff-username">@${u.username}</div>
        </div>
      </div>
      <div class="staff-card-header-right">
        <span class="role-badge ${rm.cls}">${rm.label}</span>
        <div class="status-dot ${dotClass}" title="${u.isOnline?'Recently active':'Offline'}"></div>
      </div>
    </div>
    <div class="staff-card-body">
      <div class="staff-meta"><i class='bx bx-time-five'></i> Last login: ${loginStr}</div>
      ${emailHtml}
      ${u.isCurrent ? `<div class="staff-current-badge"><i class='bx bx-check-circle'></i> Current Session</div>` : ''}
    </div>
    <div class="staff-card-footer">
      <button class="staff-action-btn edit js-edit-btn" data-id="${u.id}"><i class='bx bx-edit-alt'></i> Edit</button>
      ${u.isCurrent
        ? `<button class="staff-action-btn session" disabled>SESSION USER</button>`
        : `<button class="staff-action-btn remove" onclick="promptDelete(${u.id})"><i class='bx bx-trash'></i> Remove</button>`
      }
    </div>
  </div>`;
}

function renderListRow(u) {
  const rm = getRoleMeta(u.role);
  const dotClass  = u.isOnline ? 'dot-online' : 'dot-offline';
  const emailHtml = u.recoveryEmail
    ? `<div class="staff-list-email set"><i class='bx bx-envelope'></i>${u.recoveryEmail}</div>`
    : `<div class="staff-list-email unset"><i class='bx bx-envelope-open'></i>No recovery email</div>`;
  return `<div class="staff-list-row">
    <div class="staff-list-avatar">${getInitials(u.fullName)}</div>
    <div class="staff-list-info">
      <div class="staff-list-name">${u.fullName} ${u.isCurrent ? `<span class="staff-current-badge" style="font-size:9px;padding:2px 7px;margin-left:6px;">You</span>` : ''}</div>
      <div class="staff-list-sub">@${u.username}</div>
      ${emailHtml}
    </div>
    <span class="role-badge ${rm.cls}" style="flex-shrink:0;">${rm.label}</span>
    <div class="status-dot ${dotClass}" title="${u.isOnline?'Recently active':'Offline'}" style="margin:0 4px;flex-shrink:0;"></div>
    <div class="staff-list-actions">
      <button class="staff-list-action-btn edit js-edit-btn" data-id="${u.id}" title="Edit"><i class='bx bx-edit-alt'></i></button>
      ${u.isCurrent
        ? `<button class="staff-list-action-btn" style="color:var(--text-dim);cursor:default;" disabled title="Current session"><i class='bx bx-lock-alt'></i></button>`
        : `<button class="staff-list-action-btn remove" onclick="promptDelete(${u.id})" title="Remove"><i class='bx bx-trash'></i></button>`
      }
    </div>
  </div>`;
}

// ── MODALS ──
function openAddModal() {
  document.getElementById('addStaffForm').reset();
  document.getElementById('addStaffModal').classList.add('active');
}

function closeAddModal() {
  document.getElementById('addStaffModal').classList.remove('active');
  document.getElementById('addStaffForm').reset();
  ['add_password','add_confirm_password'].forEach(id => {
    const el = document.getElementById(id); if(el){ el.style.borderColor=''; el.type='password'; }
  });
  ['add_pw_eye','add_confirm_pw_eye'].forEach(id => {
    const el = document.getElementById(id); if(el){ el.className='bx bx-hide'; el.style.color='var(--text-dim)'; }
  });
  document.getElementById('add_pw_hint').style.color      = 'var(--text-dim)';
  document.getElementById('add_pw_hint').textContent      = 'Use a strong, unique password for this account.';
  document.getElementById('add_confirm_hint').style.color = 'var(--text-dim)';
  document.getElementById('add_confirm_hint').textContent = 'Re-enter your password to confirm.';
}

function openEditModal(u) {
  document.getElementById('edit_user_id').value       = u.id;
  document.getElementById('edit_full_name').value     = u.fullName;
  document.getElementById('edit_username').value      = u.username;
  document.getElementById('edit_role').value          = u.role || 'cashier';
  document.getElementById('edit_recovery_email').value= u.recoveryEmail || '';  // ← populate email
  document.getElementById('editModalSubtitle').innerText = 'Editing: ' + u.fullName;

  // Show hint based on whether email is set
  const hint = document.getElementById('edit_email_hint');
  if (u.recoveryEmail) {
    hint.style.color = 'var(--xbox-green)';
    hint.textContent = '✓ Recovery email is set for this account.';
  } else {
    hint.style.color = 'var(--text-dim)';
    hint.textContent = 'Leave blank to remove recovery email.';
  }

  document.getElementById('editStaffModal').classList.add('active');
}

function closeEditModal() {
  document.getElementById('editStaffModal').classList.remove('active');
  document.getElementById('editStaffForm').reset();
  ['edit_password','edit_confirm_password'].forEach(id => {
    const el = document.getElementById(id); if(el){ el.style.borderColor=''; el.type='password'; }
  });
  ['edit_pw_eye','edit_confirm_pw_eye'].forEach(id => {
    const el = document.getElementById(id); if(el){ el.className='bx bx-hide'; el.style.color='var(--text-dim)'; }
  });
  document.getElementById('edit_pw_hint').style.color      = 'var(--text-dim)';
  document.getElementById('edit_pw_hint').textContent      = 'Leave blank to keep the current password.';
  document.getElementById('edit_confirm_hint').style.color = 'var(--text-dim)';
  document.getElementById('edit_confirm_hint').textContent = 'Re-enter to confirm the new password.';
  document.getElementById('edit_email_hint').style.color   = 'var(--text-dim)';
  document.getElementById('edit_email_hint').textContent   = 'Leave blank to remove recovery email.';
}

function promptDelete(id) { pendingDeleteId = id; document.getElementById('deleteStaffModal').classList.add('active'); }
function closeDeleteModal() { pendingDeleteId = null; document.getElementById('deleteStaffModal').classList.remove('active'); }

function showSuccess(title, message, doReload = true) {
  reloadOnSuccess = doReload;
  document.getElementById('successTitle').innerText   = title;
  document.getElementById('successMessage').innerText = message;
  document.getElementById('successModal').classList.add('active');
}
function handleSuccessDone() { document.getElementById('successModal').classList.remove('active'); if(reloadOnSuccess) location.reload(); }

// ── PASSWORD UTILITIES ──
function togglePwVisibility(inputId, eyeId) {
  const input = document.getElementById(inputId);
  const eye   = document.getElementById(eyeId);
  const isHidden = input.type === 'password';
  input.type    = isHidden ? 'text' : 'password';
  eye.className = isHidden ? 'bx bx-show' : 'bx bx-hide';
  eye.style.color = isHidden ? 'var(--xbox-green)' : 'var(--text-dim)';
}

function checkPasswordStrength(input) {
  const hint = document.getElementById('add_pw_hint');
  const val  = input.value;
  if (val.length === 0) { hint.style.color='var(--text-dim)'; hint.textContent='Use a strong, unique password for this account.'; input.style.borderColor=''; }
  else if (val.length < 6) { hint.style.color='var(--danger)'; hint.textContent=`Too short — ${6-val.length} more character${6-val.length>1?'s':''} needed.`; input.style.borderColor='var(--danger)'; }
  else if (val.length < 10) { hint.style.color='var(--Y)'; hint.textContent='⚠ Moderate — consider making it longer.'; input.style.borderColor='var(--Y)'; }
  if (confirm.value.length > 0) checkConfirmPassword();
}

function checkConfirmPassword() {
  const pw = document.getElementById('add_password');
  const cf = document.getElementById('add_confirm_password');
  const hint = document.getElementById('add_confirm_hint');
  if (cf.value.length === 0) { hint.style.color='var(--text-dim)'; hint.textContent='Re-enter your password to confirm.'; cf.style.borderColor=''; }
  else if (cf.value !== pw.value) { hint.style.color='var(--danger)'; hint.textContent='✗ Passwords do not match.'; cf.style.borderColor='var(--danger)'; }
  else { hint.style.color='var(--xbox-green)'; hint.textContent='✓ Passwords match.'; cf.style.borderColor='var(--xbox-green)'; }
}

function checkEditPasswordStrength(input) {
  const hint = document.getElementById('edit_pw_hint');
  const val  = input.value;
  if (val.length === 0) { hint.style.color='var(--text-dim)'; hint.textContent='Leave blank to keep the current password.'; input.style.borderColor=''; }
  else if (val.length < 6) { hint.style.color='var(--danger)'; hint.textContent=`Too short — ${6-val.length} more character${6-val.length>1?'s':''} needed.`; input.style.borderColor='var(--danger)'; }
  else if (val.length < 10) { hint.style.color='var(--Y)'; hint.textContent='⚠ Moderate — consider making it longer.'; input.style.borderColor='var(--Y)'; }
  else { hint.style.color='var(--xbox-green)'; hint.textContent='✓ Strong password.'; input.style.borderColor='var(--xbox-green)'; }
  const confirm = document.getElementById('edit_confirm_password');
  if (confirm.value.length > 0) checkEditConfirmPassword();
}

function checkEditConfirmPassword() {
  const pw   = document.getElementById('edit_password');
  const cf   = document.getElementById('edit_confirm_password');
  const hint = document.getElementById('edit_confirm_hint');
  if (cf.value.length === 0) { hint.style.color='var(--text-dim)'; hint.textContent='Re-enter to confirm the new password.'; cf.style.borderColor=''; }
  else if (cf.value !== pw.value) { hint.style.color='var(--danger)'; hint.textContent='✗ Passwords do not match.'; cf.style.borderColor='var(--danger)'; }
  else { hint.style.color='var(--xbox-green)'; hint.textContent='✓ Passwords match.'; cf.style.borderColor='var(--xbox-green)'; }
}

// ── SUBMIT ──
async function submitAddStaff() {
  const btn     = document.getElementById('addStaffSubmitBtn');
  const pwInput = document.getElementById('add_password');
  const cfInput = document.getElementById('add_confirm_password');
  const hint    = document.getElementById('add_pw_hint');
  const cfHint  = document.getElementById('add_confirm_hint');

  if (pwInput.value.length < 6) { pwInput.style.borderColor='var(--danger)'; pwInput.focus(); hint.style.color='var(--danger)'; hint.textContent='✗ Password must be at least 6 characters.'; showToast('Password must be at least 6 characters.','error'); return; }
  if (pwInput.value !== cfInput.value) { cfInput.style.borderColor='var(--danger)'; cfInput.focus(); cfHint.style.color='var(--danger)'; cfHint.textContent='✗ Passwords do not match.'; showToast('Passwords do not match.','error'); return; }

  btn.disabled = true; btn.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Creating...`;

  const formData = new FormData(document.getElementById('addStaffForm'));
  try {
    const r = await fetch('manage_team.php', { method:'POST', body:formData });
    const d = await r.json();
    if (d.status === 'success') { closeAddModal(); showToast('✓ Team member added successfully!','success'); setTimeout(()=>location.reload(),1500); }
    else { showToast(d.message || 'Error creating account.','error'); }
  } catch(e) { showToast('Server connection error.','error'); }
  btn.disabled = false; btn.innerHTML = `<i class='bx bx-check-circle'></i> Create Account`;
}

async function submitEditStaff() {
  const btn     = document.getElementById('editStaffSubmitBtn');
  const pwInput = document.getElementById('edit_password');
  const cfInput = document.getElementById('edit_confirm_password');
  const hint    = document.getElementById('edit_pw_hint');
  const cfHint  = document.getElementById('edit_confirm_hint');

  if (pwInput.value.length > 0) {
    if (pwInput.value.length < 6) { pwInput.style.borderColor='var(--danger)'; pwInput.focus(); hint.style.color='var(--danger)'; hint.textContent='✗ Password must be at least 6 characters.'; showToast('Password must be at least 6 characters.','error'); return; }
    if (pwInput.value !== cfInput.value) { cfInput.style.borderColor='var(--danger)'; cfInput.focus(); cfHint.style.color='var(--danger)'; cfHint.textContent='✗ Passwords do not match.'; showToast('Passwords do not match.','error'); return; }
  }

  btn.disabled = true; btn.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Saving...`;

  const formData = new FormData(document.getElementById('editStaffForm'));
  try {
    const r = await fetch('manage_team.php', { method:'POST', body:formData });
    const d = await r.json();
    if (d.status === 'success') { closeEditModal(); showToast('✓ Team member updated successfully!','success'); setTimeout(()=>location.reload(),1500); }
    else { showToast(d.message || 'Update failed.','error'); }
  } catch(e) { showToast('Server connection error.','error'); }
  btn.disabled = false; btn.innerHTML = `<i class='bx bx-save'></i> Save Changes`;
}

document.getElementById('confirmDeleteStaffBtn').onclick = async function() {
  if (!pendingDeleteId) return;
  this.disabled = true; this.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Removing...`;
  const fd = new FormData(); fd.append('action','delete'); fd.append('user_id',pendingDeleteId);
  try {
    const r = await fetch('manage_team.php', { method:'POST', body:fd });
    const d = await r.json();
    closeDeleteModal();
    if (d.status === 'success') { showToast('🗑 Team member removed successfully.','success'); setTimeout(()=>location.reload(),1500); }
    else { showToast(d.message || 'Delete failed.','error'); }
  } catch(e) { showToast('Server connection error.','error'); }
  this.disabled = false; this.innerHTML = `<i class='bx bx-trash'></i> Revoke Access`;
};

// ── SYSTEM ──
function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(()=>window.location.reload(),1500); }

async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature)+"°C";
    const wm={0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode]||"Cloudy";
  } catch(e){}
}
getLiveWeather(); setInterval(getLiveWeather,600000);

function updateClock(){ const n=new Date(); document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock,1000);

if('getBattery' in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('battery-level').innerText=l+'%';document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':'bx bx-battery');};u();b.onlevelchange=u;b.onchargingchange=u;});}

const updateStatus=()=>{document.getElementById('wifi-icon').className=navigator.onLine?'bx bx-wifi online':'bx bx-wifi-off offline';};
window.addEventListener('online',updateStatus); window.addEventListener('offline',updateStatus);

function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');}
// Sync icon on load (body class already set by early inline script)
(function(){const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';})();

// ── FONT SIZE PREFERENCE (shared key: ta_font_size) ───────────────
const FONT_STEPS={'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};
function applyFontSize(val){
  const n=String(parseInt(val));
  const html=document.documentElement;
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  const cls=n.startsWith('-')?'fs-n'+n.slice(1):(n==='0'?'':'fs-'+n);
  if(cls)html.classList.add(cls);
  localStorage.setItem('ta_font_size',n);
  const lbl=document.getElementById('fontSizeLabel');if(lbl)lbl.textContent=FONT_STEPS[n]||'Default';
  const slider=document.getElementById('fontSizeSlider');if(slider)slider.value=n;
}
function resetFontSize(){applyFontSize(0);}
(function(){
  const saved=localStorage.getItem('ta_font_size');
  if(saved!==null)applyFontSize(saved);
  else{const lbl=document.getElementById('fontSizeLabel');if(lbl)lbl.textContent='Default';}
})();

function openProfileModal(){document.getElementById('profileModal').classList.add('active');}
function closeProfileModal(){document.getElementById('profileModal').classList.remove('active');}

function toggleDropdown(id){document.querySelectorAll('.dropdown').forEach(d=>{if(d.id!==id)d.classList.remove('active');});document.getElementById(id).classList.toggle('active');}
document.addEventListener('click',function(e){
  if(!e.target.closest('.action-icons'))document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active'));
  if(!e.target.closest('.sort-dropdown-wrap'))document.getElementById('sortMenu').classList.remove('open');
});

function previewAndSubmit(){if(document.getElementById('profile_pix').files[0])document.getElementById('confirmUploadModal').classList.add('active');}
function executeUpload(){const f=document.getElementById('profile_pix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;};r.readAsDataURL(f);document.getElementById('confirmUploadModal').classList.remove('active');setTimeout(()=>document.getElementById('profileForm').submit(),600);}}
function cancelUpload(){document.getElementById('profile_pix').value='';document.getElementById('confirmUploadModal').classList.remove('active');}

function showToast(msg,type='success'){const tc=document.getElementById('toastContainer');const t=document.createElement('div');t.className='toast '+type;const icons={success:'bx-check-circle',error:'bx-error-circle',warn:'bx-error'};t.innerHTML=`<i class='bx ${icons[type]||icons.success}'></i> ${msg}`;tc.appendChild(t);setTimeout(()=>t.remove(),3000);}

// ── EDIT BUTTON DELEGATION ──
// Bypasses the JSON.stringify-in-HTML-attribute bug that corrupts role values
document.addEventListener('click', function(e) {
  const btn = e.target.closest('.js-edit-btn');
  if (!btn) return;
  const id = parseInt(btn.dataset.id);
  const user = allStaff.find(u => u.id === id);
  if (!user) { console.error('User not found for id:', id); return; }
  console.log('[Edit] Opening modal for:', user.fullName, '| role:', user.role);
  openEditModal(user);
});
</script>
</body>
</html>