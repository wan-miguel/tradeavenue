<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','security'])) {
    header("Location: Login.php"); exit();
}

$displayName = $_SESSION['full_name'] ?? 'Admin';
$roleTitle   = ucfirst($_SESSION['role'] ?? 'Administrator');
$current_page = basename($_SERVER['PHP_SELF']);

// Profile image
$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
$ur = $uq->get_result();
if ($row = $ur->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }
$profileImg = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
    : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

// Profile image upload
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

// Fetch logs — last 500, most recent first
$sql = "SELECT * FROM activity_logs ORDER BY created_at DESC LIMIT 500";
$result = $conn->query($sql);
$allLogs = [];
while ($row = $result->fetch_assoc()) { $allLogs[] = $row; }

// Collect unique users & action types for filter dropdowns
$uniqueUsers = array_values(array_unique(array_column($allLogs, 'user_name')));
sort($uniqueUsers);
$uniqueTypes = array_values(array_unique(array_column($allLogs, 'action_type')));
sort($uniqueTypes);

// Stats
$totalLogs  = count($allLogs);
$saleLogs   = count(array_filter($allLogs, fn($r) => stripos($r['action_type'], 'sale') !== false));
$deleteLogs = count(array_filter($allLogs, fn($r) => stripos($r['action_type'], 'delete') !== false));
$updateLogs = count(array_filter($allLogs, fn($r) => stripos($r['action_type'], 'update') !== false));

// Notifications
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>TradeAvenue | Activity Logs</title>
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

    body { font-family:'Poppins',sans-serif; background:var(--bg); background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%); color:var(--tx); min-height:100vh; padding-left:70px; font-size:15px; line-height:1.5; }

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
    .tbc { display:flex; align-items:center; gap:9px; flex-wrap:nowrap; }
    .spill { display:flex; align-items:center; gap:8px; padding:7px 16px; border-radius:30px; background:var(--GL); border:1px solid var(--GB); }
    .sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:lgpulse 2s infinite; flex-shrink:0; }
    .slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
    .sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
    .sys-chip i { font-size:15px; }
    @keyframes lgpulse { 0%,100%{opacity:1;} 50%{opacity:.4;} }
    .online { color:var(--G); } .offline { color:var(--D); }
    .charging { color:var(--G); animation:lgpulse 2s infinite; }
    #weather-icon { color:var(--Y); }
    .search-area { flex:0 1 300px; position:relative; }
    .search-area input { width:100%; padding:8px 36px 8px 36px; border-radius:30px; border:1px solid var(--bd); background:var(--card); color:var(--tx); outline:none; font-family:'Poppins',sans-serif; font-size:13px; transition:.2s; }
    .search-area input:focus { border-color:var(--G); background:var(--cardH); }
    body.light-mode .search-area input { background:var(--sf2); }
    .search-area input::placeholder { color:var(--tx3); }
    .search-area i.search-icon { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; }
    .search-area i.refresh-btn { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:var(--tx3); cursor:pointer; transition:0.3s; }
    .search-area i.refresh-btn:hover { color:var(--G); }
    .search-area i.refresh-btn.spinning { animation:lgspin 1s linear infinite; color:var(--G); }
    @keyframes lgspin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
    .refresh-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.72); display:none; flex-direction:column; justify-content:center; align-items:center; z-index:4000; backdrop-filter:blur(6px); }
    .refresh-overlay.active { display:flex; }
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

    .confirm-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.75); display:none; justify-content:center; align-items:center; z-index:3000; backdrop-filter:blur(10px); }
    .confirm-overlay.active { display:flex; }
    .confirm-box { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:20px; width:360px; padding:0; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.5); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); text-align:center; }
    .confirm-box-icon-zone { padding:32px 24px 18px; background:linear-gradient(160deg,rgba(22,130,23,0.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.danger-zone { background:linear-gradient(160deg,rgba(255,62,62,0.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.yellow-zone { background:linear-gradient(160deg,rgba(241,196,15,0.08) 0%,transparent 60%); }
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

    /* ── MAIN CONTENT ── */
    .container { padding:28px 60px 60px; }

    /* ── FONT SIZE SCALING ── zoom only .container; sidebar/topbar/modals never zoom ── */
    .container { transition:zoom .15s ease; }
    html.fs-n2 .container { zoom:0.82; }
    html.fs-n1 .container { zoom:0.91; }
    html.fs-1  .container { zoom:1.08; }
    html.fs-2  .container { zoom:1.15; }
    html.fs-3  .container { zoom:1.22; }
    html.fs-4  .container { zoom:1.30; }
    /* Prevent any bleed-out at larger sizes */
    html.fs-1 .container, html.fs-2 .container,
    html.fs-3 .container, html.fs-4 .container { overflow-x:hidden; }
    /* Table view scrolls horizontally instead of breaking */
    .logs-table-wrap { overflow-x:auto; }
    .page-header { display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:26px; }
    .page-header h1 { font-size:30px; font-weight:700; letter-spacing:-0.5px; color:var(--tx); }
    .page-header p { font-size:13px; color:var(--tx2); margin-top:4px; }
    .btn-clear-logs { display:flex; align-items:center; gap:7px; padding:10px 18px; background:rgba(255,62,62,0.1); border:1px solid rgba(255,62,62,0.25); color:var(--danger); border-radius:9px; font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; }
    .btn-clear-logs:hover { background:rgba(255,62,62,0.18); border-color:rgba(255,62,62,0.45); }
    .stats-bar { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; margin-bottom:24px; }
    .stat-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:14px; padding:16px 20px; display:flex; align-items:center; gap:14px; }
    .stat-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
    .stat-icon.green  { background:rgba(22,130,23,0.15);  border:1px solid rgba(22,130,23,0.3);  color:var(--xbox-green); }
    .stat-icon.red    { background:rgba(255,62,62,0.1);   border:1px solid rgba(255,62,62,0.25); color:var(--danger); }
    .stat-icon.yellow { background:var(--YL); border:1px solid var(--YB); color:var(--Y); }
    .stat-icon.blue   { background:rgba(52,152,219,0.1);  border:1px solid rgba(52,152,219,0.25);color:#3498db; }
    .stat-info { min-width:0; }
    .stat-value { font-size:26px; font-weight:700; color:var(--text-main); line-height:1; }
    .stat-label { font-size:12px; color:var(--text-dim); margin-top:3px; }
    .filter-bar { display:flex; align-items:center; gap:10px; margin-bottom:18px; flex-wrap:wrap; background:var(--card-bg); border:1px solid var(--card-border); border-radius:14px; padding:14px 18px; }
    .filter-bar-label { font-size:11px; font-weight:700; color:var(--text-dim); text-transform:uppercase; letter-spacing:0.8px; white-space:nowrap; }
    .filter-select { padding:8px 12px; background:var(--input-bg); border:1px solid var(--input-border); color:var(--text-main); border-radius:8px; font-size:12px; font-family:'Poppins',sans-serif; outline:none; cursor:pointer; }
    .filter-select:focus { border-color:var(--xbox-green); }
    .filter-select option { background:var(--input-bg); }
    .filter-date { padding:8px 12px; background:var(--input-bg); border:1px solid var(--input-border); color:var(--text-main); border-radius:8px; font-size:12px; font-family:'Poppins',sans-serif; outline:none; }
    .filter-date:focus { border-color:var(--xbox-green); }
    .filter-divider { width:1px; height:24px; background:var(--card-border); flex-shrink:0; }
    .filter-reset { padding:8px 14px; background:none; border:1px solid var(--card-border); color:var(--text-dim); border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; gap:5px; }
    .filter-reset:hover { border-color:var(--xbox-green); color:var(--xbox-green); }
    .filter-count { margin-left:auto; font-size:12px; color:var(--text-dim); white-space:nowrap; }
    .type-chips { display:flex; gap:6px; flex-wrap:wrap; }
    .type-chip { padding:5px 12px; border-radius:20px; font-size:10px; font-weight:700; cursor:pointer; border:1px solid var(--card-border); color:var(--text-dim); background:var(--card-bg); letter-spacing:0.3px; text-transform:uppercase; }
    .type-chip.active           { background:rgba(255,255,255,0.1); color:var(--text-main); border-color:rgba(255,255,255,0.2); }
    .type-chip.active-sale      { background:rgba(22,130,23,0.15);  color:var(--xbox-green); border-color:rgba(22,130,23,0.3); }
    .type-chip.active-delete    { background:rgba(255,62,62,0.12);  color:var(--danger);     border-color:rgba(255,62,62,0.3); }
    .type-chip.active-update    { background:var(--YL); color:var(--Y); border-color:var(--YB); }
    .type-chip.active-auth      { background:rgba(52,152,219,0.12); color:#3498db;           border-color:rgba(52,152,219,0.3); }
    .pagination-wrap { display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; }
    .pagination-info { font-size:12px; color:var(--text-dim); }
    .pagination-controls { display:flex; align-items:center; gap:6px; }
    .page-btn { background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-main); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px; }
    .page-btn:hover:not(:disabled) { border-color:var(--xbox-green); color:var(--xbox-green); }
    .page-btn:disabled { opacity:0.3; cursor:not-allowed; }
    .page-info { font-size:12px; color:var(--text-dim); }
    .logs-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
    .log-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:13px; padding:14px 16px; display:flex; flex-direction:column; gap:8px; position:relative; overflow:hidden; }
    .log-card::before { content:""; position:absolute; left:0; top:0; bottom:0; width:3px; border-radius:3px 0 0 3px; }
    .log-card.sale::before   { background:var(--xbox-green); }
    .log-card.delete::before { background:var(--danger); }
    .log-card.update::before { background:var(--Y); }
    .log-card.auth::before   { background:#3498db; }
    .log-card.other::before  { background:rgba(255,255,255,0.2); }
    .log-card:hover { border-color:rgba(255,255,255,0.14); transform:translateY(-1px); box-shadow:0 4px 16px rgba(0,0,0,0.2); }

    /* Clickable cards */
    .log-card.sale   { cursor:pointer; }
    .log-card.sale:hover   { border-color:rgba(22,130,23,0.4);  box-shadow:0 6px 24px rgba(22,130,23,0.14); }
    .log-card.delete { cursor:pointer; }
    .log-card.delete:hover { border-color:rgba(255,62,62,0.4);  box-shadow:0 6px 24px rgba(255,62,62,0.12); }
    .log-card.update { cursor:pointer; }
    .log-card.update:hover { border-color:var(--YB); box-shadow:0 6px 24px var(--YL); }
    .log-card.auth   { cursor:pointer; }
    .log-card.auth:hover   { border-color:rgba(52,152,219,0.4); box-shadow:0 6px 24px rgba(52,152,219,0.1); }
    .sale-click-hint { display:flex; align-items:center; gap:5px; font-size:11px; color:var(--xbox-green); font-weight:600; margin-top:2px; opacity:0.65; transition:opacity 0.2s; }
    .log-card.sale:hover .sale-click-hint { opacity:1; }

    .log-card-top { display:flex; align-items:center; justify-content:space-between; gap:8px; }
    .log-tag { padding:3px 9px; border-radius:20px; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; flex-shrink:0; }
    .tag-sale   { background:rgba(22,130,23,0.15);  color:var(--xbox-green); }
    .tag-delete { background:rgba(255,62,62,0.12);  color:var(--danger); }
    .tag-update { background:var(--YL); color:var(--Y); }
    .tag-auth   { background:rgba(52,152,219,0.12); color:#3498db; }
    .tag-other  { background:rgba(255,255,255,0.07);color:var(--text-dim); }
    .log-timestamp { font-size:11px; color:var(--text-dim); white-space:nowrap; }
    .log-card-mid { display:flex; align-items:center; gap:8px; }
    .log-user-avatar { width:28px; height:28px; border-radius:6px; background:rgba(22,130,23,0.15); border:1px solid rgba(22,130,23,0.2); display:flex; align-items:center; justify-content:center; font-size:11px; font-weight:700; color:var(--xbox-green); flex-shrink:0; }
    .log-user-name { font-size:13px; font-weight:700; color:var(--text-main); }
    .log-desc { font-size:12px; color:var(--text-dim); line-height:1.5; word-break:break-word; }
    /* ── VIEW TOGGLE ── */
    .view-toggle-wrap { display:flex; align-items:center; gap:6px; }
    .view-tog-btn { width:34px; height:34px; border-radius:8px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:17px; transition:.18s; }
    .view-tog-btn.active { background:var(--xbox-green); border-color:var(--xbox-green); color:white; }
    .view-tog-btn:hover:not(.active) { border-color:rgba(22,130,23,.4); color:var(--xbox-green); }

    /* ── TABLE VIEW ── */
    .logs-table-wrap { background:var(--card-bg); border:1px solid var(--card-border); border-radius:16px; overflow-x:auto; overflow-y:hidden; }
    .logs-table { width:100%; border-collapse:collapse; }
    .logs-table thead th { padding:11px 16px; text-align:left; font-size:10px; font-weight:700; color:var(--text-dim); text-transform:uppercase; letter-spacing:1.1px; border-bottom:1px solid var(--card-border); background:rgba(255,255,255,.02); white-space:nowrap; }
    body.light-mode .logs-table thead th { background:rgba(0,0,0,.025); }
    .logs-table tbody tr { border-bottom:1px solid var(--card-border); transition:background .15s; cursor:default; }
    .logs-table tbody tr:last-child { border-bottom:none; }
    .logs-table tbody tr:hover { background:rgba(22,130,23,.05); }
    .logs-table tbody tr.clickable { cursor:pointer; }
    .logs-table tbody td { padding:11px 16px; font-size:13px; color:var(--text-main); vertical-align:middle; }
    .tbl-tag { display:inline-flex; padding:2px 9px; border-radius:20px; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.5px; white-space:nowrap; }
    .tbl-user { display:flex; align-items:center; gap:8px; }
    .tbl-avatar { width:26px; height:26px; border-radius:6px; background:rgba(22,130,23,.15); border:1px solid rgba(22,130,23,.2); display:flex; align-items:center; justify-content:center; font-size:10px; font-weight:700; color:var(--xbox-green); flex-shrink:0; }
    .tbl-desc { font-size:12px; color:var(--text-dim); max-width:340px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .tbl-time { font-size:11px; color:var(--text-dim); white-space:nowrap; }
    .tbl-hint { font-size:10px; color:var(--xbox-green); display:flex; align-items:center; gap:3px; opacity:.7; margin-top:2px; }
    .logs-table tbody tr.clickable:hover .tbl-hint { opacity:1; }

    .empty-state { grid-column:1/-1; text-align:center; padding:60px 20px; }
    .empty-state i { font-size:48px; color:rgba(22,130,23,0.2); display:block; margin-bottom:12px; }
    .empty-state p { font-size:14px; font-weight:600; color:var(--text-main); margin-bottom:4px; }
    .empty-state small { font-size:12px; color:var(--text-dim); }

    /* ══════════════════════════════════════════════════════
       SALE DETAIL MODAL
    ══════════════════════════════════════════════════════ */
    .sale-modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.82); display:none; justify-content:center; align-items:center; z-index:5000; backdrop-filter:blur(14px); padding:20px; }
    .sale-modal-overlay.active { display:flex; }
    .sale-modal { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:22px; width:100%; max-width:540px; max-height:90vh; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 40px 100px rgba(0,0,0,0.7); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }

    .sale-modal-header { padding:22px 24px 18px; background:linear-gradient(135deg,rgba(22,130,23,0.1) 0%,transparent 60%); border-bottom:1px solid var(--card-border); display:flex; align-items:flex-start; justify-content:space-between; gap:12px; }
    .sale-modal-title-group { flex:1; }
    .sale-modal-title { font-size:17px; font-weight:700; color:var(--text-main); margin-bottom:5px; display:flex; align-items:center; gap:8px; }
    .sale-modal-title i { color:var(--xbox-green); font-size:20px; }
    .sale-modal-meta { font-size:11px; color:var(--text-dim); display:flex; flex-wrap:wrap; gap:12px; }
    .sale-modal-meta span { display:flex; align-items:center; gap:4px; }
    .sale-modal-close-btn { width:34px; height:34px; border-radius:9px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); display:flex; align-items:center; justify-content:center; font-size:20px; cursor:pointer; flex-shrink:0; transition:0.2s; }
    .sale-modal-close-btn:hover { background:rgba(255,62,62,0.1); border-color:rgba(255,62,62,0.3); color:var(--danger); }

    .sale-modal-body { flex:1; overflow-y:auto; padding:20px 24px; }
    .sale-modal-body::-webkit-scrollbar { width:5px; }
    .sale-modal-body::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:5px; }

    /* Loading spinner */
    .sale-loading { display:flex; flex-direction:column; align-items:center; justify-content:center; padding:50px 20px; gap:14px; }
    .sale-loading i { font-size:36px; color:var(--xbox-green); animation:spinModal 1s linear infinite; }
    @keyframes spinModal { from{transform:rotate(0deg);}to{transform:rotate(360deg);} }
    .sale-loading p { font-size:13px; color:var(--text-dim); }

    /* Summary pills */
    .sale-summary-row { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:20px; }
    .sale-summary-pill { background:var(--card-bg); border:1px solid var(--card-border); border-radius:12px; padding:12px 14px; text-align:center; }
    .sale-summary-pill .pill-val { font-size:15px; font-weight:700; color:var(--text-main); line-height:1.2; }
    .sale-summary-pill .pill-lbl { font-size:10px; color:var(--text-dim); margin-top:3px; }
    .sale-summary-pill.green-pill { border-color:rgba(22,130,23,0.3); background:rgba(22,130,23,0.07); }
    .sale-summary-pill.green-pill .pill-val { color:var(--xbox-green); }

    /* Section labels */
    .sale-section-label { font-size:10px; font-weight:700; color:var(--text-dim); text-transform:uppercase; letter-spacing:0.8px; margin-bottom:10px; margin-top:20px; display:flex; align-items:center; gap:6px; }
    .sale-section-label:first-of-type { margin-top:0; }

    /* Items table */
    .sale-items-table { width:100%; border-collapse:collapse; }
    .sale-items-table th { font-size:10px; font-weight:700; color:var(--text-dim); text-align:left; padding:6px 10px; border-bottom:1px solid var(--card-border); text-transform:uppercase; letter-spacing:0.5px; }
    .sale-items-table td { font-size:12px; color:var(--text-main); padding:11px 10px; border-bottom:1px solid rgba(255,255,255,0.035); vertical-align:middle; }
    .sale-items-table tr:last-child td { border-bottom:none; }
    .sale-items-table tr:hover td { background:rgba(255,255,255,0.02); }
    .item-name { font-weight:600; }
    .item-cat  { font-size:10px; color:var(--text-dim); margin-top:2px; }
    .item-qty-badge { display:inline-flex; align-items:center; justify-content:center; background:rgba(22,130,23,0.12); border:1px solid rgba(22,130,23,0.2); color:var(--xbox-green); border-radius:6px; padding:2px 9px; font-size:11px; font-weight:700; min-width:28px; }

    /* Total row */
    .sale-subtotal-row { display:flex; justify-content:space-between; align-items:center; padding:8px 10px 0; }
    .sale-subtotal-row span:first-child { font-size:12px; color:var(--text-dim); }
    .sale-subtotal-row span:last-child  { font-size:12px; color:var(--text-dim); }
    .sale-discount-row { display:flex; justify-content:space-between; align-items:center; padding:5px 10px 0; }
    .sale-discount-row span:first-child { font-size:12px; color:var(--Y); }
    .sale-discount-row span:last-child  { font-size:12px; color:var(--Y); }
    .sale-total-row { display:flex; justify-content:space-between; align-items:center; padding:12px 10px 4px; border-top:1px solid var(--card-border); margin-top:8px; }
    .sale-total-label { font-size:13px; font-weight:700; color:var(--text-main); }
    .sale-total-value { font-size:22px; font-weight:700; color:var(--xbox-green); }

    /* Info grid */
    .sale-info-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .sale-info-item { background:var(--card-bg); border:1px solid var(--card-border); border-radius:10px; padding:10px 14px; }
    .sale-info-item .info-lbl { font-size:10px; color:var(--text-dim); margin-bottom:3px; }
    .sale-info-item .info-val { font-size:13px; font-weight:600; color:var(--text-main); }

    /* Payment method badge */
    .pay-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
    .pay-cash  { background:rgba(22,130,23,0.12); color:var(--xbox-green); border:1px solid rgba(22,130,23,0.25); }
    .pay-card  { background:rgba(52,152,219,0.12); color:#3498db; border:1px solid rgba(52,152,219,0.25); }
    .pay-gcash { background:rgba(30,100,220,0.12); color:#4a80f5; border:1px solid rgba(30,100,220,0.25); }
    .pay-other { background:rgba(255,255,255,0.07); color:var(--text-dim); border:1px solid var(--card-border); }

    .sale-modal-footer { padding:14px 24px; border-top:1px solid var(--card-border); display:flex; justify-content:flex-end; }
    .btn-close-sale { padding:10px 22px; border-radius:10px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; transition:0.2s; }
    .btn-close-sale:hover { background:var(--surface-2); color:var(--text-main); }

    /* ══ DELETE / UPDATE DETAIL MODAL ══ */
    .del-modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,0.82); display:none; justify-content:center; align-items:center; z-index:5000; backdrop-filter:blur(14px); padding:20px; }
    .del-modal-overlay.active { display:flex; }
    .del-modal { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:22px; width:100%; max-width:480px; max-height:88vh; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 40px 100px rgba(0,0,0,0.7); animation:modalPop 0.3s cubic-bezier(0.34,1.56,0.64,1); }
    .del-modal-header { padding:20px 24px 16px; display:flex; align-items:flex-start; justify-content:space-between; gap:12px; border-bottom:1px solid var(--card-border); }
    .del-modal-header.is-delete { background:linear-gradient(135deg,rgba(255,62,62,0.1) 0%,transparent 60%); }
    .del-modal-header.is-update { background:linear-gradient(135deg,rgba(241,196,15,0.08) 0%,transparent 60%); }
    .del-modal-header.is-auth   { background:linear-gradient(135deg,rgba(52,152,219,0.08) 0%,transparent 60%); }
    .del-modal-title { font-size:16px; font-weight:700; color:var(--text-main); display:flex; align-items:center; gap:8px; margin-bottom:4px; }
    .del-modal-title i.icon-red    { color:var(--danger); font-size:20px; }
    .del-modal-title i.icon-yellow { color:var(--Y); font-size:20px; }
    .del-modal-title i.icon-blue   { color:#3498db; font-size:20px; }
    .del-modal-title i.icon-green  { color:var(--xbox-green); font-size:20px; }
    .del-modal-meta { font-size:11px; color:var(--text-dim); display:flex; flex-wrap:wrap; gap:10px; }
    .del-modal-meta span { display:flex; align-items:center; gap:4px; }
    .del-modal-close-btn { width:34px; height:34px; border-radius:9px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); display:flex; align-items:center; justify-content:center; font-size:20px; cursor:pointer; flex-shrink:0; transition:0.2s; }
    .del-modal-close-btn:hover { background:rgba(255,62,62,0.1); border-color:rgba(255,62,62,0.3); color:var(--danger); }
    .del-modal-body { flex:1; overflow-y:auto; padding:20px 24px; }
    .del-modal-body::-webkit-scrollbar { width:5px; }
    .del-modal-body::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:5px; }
    .record-type-banner { display:flex; align-items:center; gap:12px; padding:14px 16px; border-radius:14px; margin-bottom:18px; }
    .record-type-banner.t-product  { background:rgba(22,130,23,0.08);  border:1px solid rgba(22,130,23,0.2); }
    .record-type-banner.t-customer { background:rgba(52,152,219,0.08); border:1px solid rgba(52,152,219,0.2); }
    .record-type-banner.t-user     { background:rgba(241,196,15,0.07); border:1px solid rgba(241,196,15,0.2); }
    .record-type-banner.t-category { background:rgba(155,89,182,0.08); border:1px solid rgba(155,89,182,0.2); }
    .record-type-banner.t-note     { background:rgba(52,152,219,0.07); border:1px solid rgba(52,152,219,0.18); }
    .record-type-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
    .record-type-icon.t-product  { background:rgba(22,130,23,0.15);  color:var(--xbox-green); }
    .record-type-icon.t-customer { background:rgba(52,152,219,0.15); color:#3498db; }
    .record-type-icon.t-user     { background:var(--YL); color:var(--Y); }
    .record-type-icon.t-category { background:rgba(155,89,182,0.12); color:#9b59b6; }
    .record-type-icon.t-note     { background:rgba(52,152,219,0.12); color:#3498db; }
    .record-type-name { font-size:15px; font-weight:700; color:var(--text-main); }
    .record-type-sub  { font-size:11px; color:var(--text-dim); margin-top:2px; }
    .detail-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
    .detail-grid.single { grid-template-columns:1fr; }
    .detail-item { background:var(--card-bg); border:1px solid var(--card-border); border-radius:10px; padding:10px 14px; }
    .detail-item .d-lbl { font-size:10px; color:var(--text-dim); margin-bottom:3px; text-transform:uppercase; letter-spacing:0.5px; }
    .detail-item .d-val { font-size:13px; font-weight:600; color:var(--text-main); word-break:break-word; }
    .detail-item .d-val.dv-green  { color:var(--xbox-green); }
    .detail-item .d-val.dv-red    { color:var(--danger); }
    .detail-item .d-val.dv-yellow { color:var(--Y); }
    .detail-item .d-val.dv-blue   { color:#3498db; }
    .detail-item .d-val.dv-purple { color:#9b59b6; }
    .archived-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; background:rgba(255,62,62,0.1); color:var(--danger); border:1px solid rgba(255,62,62,0.25); margin-bottom:14px; }
    .active-badge   { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; background:rgba(22,130,23,0.1); color:var(--xbox-green); border:1px solid rgba(22,130,23,0.25); margin-bottom:14px; }
    .del-modal-footer { padding:14px 24px; border-top:1px solid var(--card-border); display:flex; justify-content:flex-end; }
    .btn-close-del { padding:10px 22px; border-radius:10px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; transition:0.2s; }
    .btn-close-del:hover { background:var(--surface-2); color:var(--text-main); }

    ::-webkit-scrollbar { width:6px; }
    ::-webkit-scrollbar-track { background:transparent; }
    ::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:10px; }
    ::-webkit-scrollbar-thumb:hover { background:var(--xbox-green); }

    .toast-container { position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:99999; pointer-events:none; }
    .toast { padding:11px 28px; border-radius:50px; color:white; font-weight:600; font-size:13px; display:flex; align-items:center; gap:8px; margin-bottom:8px; animation:slideDown 0.4s forwards; font-family:'Poppins',sans-serif; }
    .toast.success { background:var(--xbox-green); box-shadow:0 5px 15px rgba(22,130,23,0.4); }
    .toast.error   { background:var(--danger); box-shadow:0 5px 15px rgba(255,62,62,0.4); }
    @keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }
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

<!-- Clear logs confirm -->
<div id="clearLogsModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone danger-zone">
      <div class="confirm-icon-ring red"><i class='bx bx-trash-alt'></i></div>
      <h4>Clear All Logs?</h4>
      <p>This will permanently delete all activity logs from the system. This action cannot be undone.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="document.getElementById('clearLogsModal').classList.remove('active')"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-danger" onclick="executeClearLogs()"><i class='bx bx-trash'></i> Clear All</button>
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

<!-- ══════════════════════════════════════════════════════════════════ -->
<!--  SALE DETAIL MODAL                                               -->
<!-- ══════════════════════════════════════════════════════════════════ -->
<div id="saleDetailOverlay" class="sale-modal-overlay" onclick="if(event.target===this) closeSaleModal()">
  <div class="sale-modal" onclick="event.stopPropagation()">

    <div class="sale-modal-header">
      <div class="sale-modal-title-group">
        <div class="sale-modal-title">
          <i class='bx bx-receipt'></i>
          <span id="saleModalTitle">Sale Details</span>
        </div>
        <div class="sale-modal-meta" id="saleModalMeta"></div>
      </div>
      <div class="sale-modal-close-btn" onclick="closeSaleModal()"><i class='bx bx-x'></i></div>
    </div>

    <div class="sale-modal-body" id="saleModalBody">
      <!-- Filled dynamically -->
    </div>

    <div class="sale-modal-footer">
      <button class="btn-close-sale" onclick="closeSaleModal()"><i class='bx bx-x'></i> Close</button>
    </div>

  </div>
</div>

<!-- ══════════════════════════════════════════════════════════════════ -->
<!--  DELETE / UPDATE DETAIL MODAL                                    -->
<!-- ══════════════════════════════════════════════════════════════════ -->
<div id="delDetailOverlay" class="del-modal-overlay" onclick="if(event.target===this) closeDelModal()">
  <div class="del-modal" onclick="event.stopPropagation()">

    <div class="del-modal-header is-delete" id="delModalHeader">
      <div style="flex:1;">
        <div class="del-modal-title" id="delModalTitle">
          <i class='bx bx-trash-alt icon-red'></i>
          <span>Log Details</span>
        </div>
        <div class="del-modal-meta" id="delModalMeta"></div>
      </div>
      <div class="del-modal-close-btn" onclick="closeDelModal()"><i class='bx bx-x'></i></div>
    </div>

    <div class="del-modal-body" id="delModalBody">
      <!-- Filled dynamically -->
    </div>

    <div class="del-modal-footer">
      <button class="btn-close-del" onclick="closeDelModal()"><i class='bx bx-x'></i> Close</button>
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
  <div class="profile-group">
    <div class="avatar-slot" onclick="openProfileModal()"><img src="<?php echo $profileImg; ?>" alt="Profile"></div>
    <div>
      <div class="pname"><?php echo htmlspecialchars($displayName); ?></div>
      <div class="prole"><?php echo htmlspecialchars($roleTitle); ?></div>
    </div>
  </div>
  <div class="tbc">
    <div class="spill"><div class="sdot"></div><span class="slbl">Audit Logs · Active</span></div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="logSearch" placeholder="Search logs..." oninput="filterAndRender()">
    <i class='bx bx-refresh refresh-btn' onclick="handleRefresh(this)"></i>
  </div>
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
      <h1>System Audit Trail</h1>
      <p>Last <?php echo $totalLogs; ?> recorded system events</p>
    </div>
    <button class="btn-clear-logs" onclick="document.getElementById('clearLogsModal').classList.add('active')">
      <i class='bx bx-trash-alt'></i> Clear All Logs
    </button>
  </div>

  <div class="stats-bar">
    <div class="stat-card"><div class="stat-icon blue"><i class='bx bx-list-ul'></i></div><div class="stat-info"><div class="stat-value"><?php echo $totalLogs; ?></div><div class="stat-label">Total Events</div></div></div>
    <div class="stat-card"><div class="stat-icon green"><i class='bx bx-receipt'></i></div><div class="stat-info"><div class="stat-value"><?php echo $saleLogs; ?></div><div class="stat-label">Sales Events</div></div></div>
    <div class="stat-card"><div class="stat-icon red"><i class='bx bx-trash'></i></div><div class="stat-info"><div class="stat-value"><?php echo $deleteLogs; ?></div><div class="stat-label">Delete Events</div></div></div>
    <div class="stat-card"><div class="stat-icon yellow"><i class='bx bx-edit'></i></div><div class="stat-info"><div class="stat-value"><?php echo $updateLogs; ?></div><div class="stat-label">Update Events</div></div></div>
  </div>

  <div class="filter-bar">
    <span class="filter-bar-label"><i class='bx bx-filter-alt' style="font-size:14px;vertical-align:middle;"></i> Filter</span>
    <div class="type-chips">
      <div class="type-chip active" data-type="all" onclick="setTypeFilter('all',this)">All</div>
      <div class="type-chip" data-type="sale"   onclick="setTypeFilter('sale',this)"   style="color:var(--xbox-green);border-color:rgba(22,130,23,0.25);">Sale</div>
      <div class="type-chip" data-type="delete" onclick="setTypeFilter('delete',this)" style="color:var(--danger);border-color:rgba(255,62,62,0.25);">Delete</div>
      <div class="type-chip" data-type="update" onclick="setTypeFilter('update',this)" style="color:var(--Y);border-color:var(--YB);">Update</div>
      <div class="type-chip" data-type="auth"   onclick="setTypeFilter('auth',this)"   style="color:#3498db;border-color:rgba(52,152,219,0.25);">Auth</div>
    </div>
    <div class="filter-divider"></div>
    <select class="filter-select" id="filterUser" onchange="filterAndRender()">
      <option value="">All Users</option>
      <?php foreach($uniqueUsers as $u): ?>
        <option value="<?php echo htmlspecialchars($u); ?>"><?php echo htmlspecialchars($u); ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" class="filter-date" id="filterDateFrom" onchange="filterAndRender()" title="From date">
    <span style="font-size:11px;color:var(--text-dim);">to</span>
    <input type="date" class="filter-date" id="filterDateTo" onchange="filterAndRender()" title="To date">
    <button class="filter-reset" onclick="resetFilters()"><i class='bx bx-x'></i> Reset</button>
    <span class="filter-count" id="filterCount"></span>
  </div>

  <div class="pagination-wrap" id="paginationWrap">
    <span class="pagination-info" id="paginationInfo"></span>
    <div style="display:flex;align-items:center;gap:10px;">
      <div class="view-toggle-wrap">
        <button class="view-tog-btn active" id="viewCardBtn" onclick="setView('card')" title="Card view"><i class='bx bx-grid-alt'></i></button>
        <button class="view-tog-btn" id="viewTableBtn" onclick="setView('table')" title="Table view"><i class='bx bx-table'></i></button>
      </div>
      <div class="pagination-controls" id="paginationControls"></div>
    </div>
  </div>

  <div class="logs-grid" id="logsGrid"></div>
  <div class="logs-table-wrap" id="logsTableWrap" style="display:none;">
    <table class="logs-table">
      <thead>
        <tr>
          <th>Type</th>
          <th>User</th>
          <th>Description</th>
          <th>Timestamp</th>
        </tr>
      </thead>
      <tbody id="logsTableBody"></tbody>
    </table>
  </div>

</div>

<script>
// ── DATA from PHP ──
const allLogs = <?php
  $out = [];
  foreach ($allLogs as $r) {
    $type = strtolower($r['action_type']);
    $cat  = 'other';
    if      (strpos($type,'sale')   !== false) $cat = 'sale';
    elseif  (strpos($type,'delete') !== false) $cat = 'delete';
    elseif  (strpos($type,'update') !== false) $cat = 'update';
    elseif  (strpos($type,'login')  !== false || strpos($type,'logout') !== false || strpos($type,'auth') !== false) $cat = 'auth';

    // Extract transaction ID from description or a reference_id column
    $txn_id = null;
    $desc   = $r['description'] ?? '';
    // Matches: "Transaction #45", "TXN-45", "#45", "transaction_id: 45", "txn 45"
    if (preg_match('/(?:transaction[_\s#-]*|txn[_\s#-]*)(\d+)/i', $desc, $m)) {
      $txn_id = (int)$m[1];
    } elseif (preg_match('/#(\d+)/', $desc, $m)) {
      $txn_id = (int)$m[1];
    }
    // Fallback: reference_id column if it exists
    if (!$txn_id && !empty($r['reference_id'])) {
      $txn_id = (int)$r['reference_id'];
    }

    $out[] = [
      'id'         => (int)$r['log_id'],
      'user'       => $r['user_name'],
      'actionType' => $r['action_type'],
      'desc'       => $r['description'],
      'createdAt'  => $r['created_at'],
      'cat'        => $cat,
      'txnId'      => $txn_id,
    ];
  }
  echo json_encode($out);
?>;

// ── STATE ──
let currentType = 'all';
let currentPage = 1;
let currentView = 'card';
const perPage   = 10;

// ── FILTER ──
function getFiltered() {
  const q        = document.getElementById('logSearch').value.toLowerCase().trim();
  const userF    = document.getElementById('filterUser').value;
  const dateFrom = document.getElementById('filterDateFrom').value;
  const dateTo   = document.getElementById('filterDateTo').value;
  return allLogs.filter(l => {
    const matchQ    = !q || l.user.toLowerCase().includes(q) || l.actionType.toLowerCase().includes(q) || l.desc.toLowerCase().includes(q) || l.createdAt.includes(q);
    const matchType = currentType === 'all' || l.cat === currentType;
    const matchUser = !userF || l.user === userF;
    const logDate   = l.createdAt.slice(0,10);
    const matchFrom = !dateFrom || logDate >= dateFrom;
    const matchTo   = !dateTo   || logDate <= dateTo;
    return matchQ && matchType && matchUser && matchFrom && matchTo;
  });
}

function filterAndRender() { currentPage = 1; render(); }

function setTypeFilter(type, el) {
  currentType = type;
  document.querySelectorAll('.type-chip').forEach(c => c.classList.remove('active','active-sale','active-delete','active-update','active-auth'));
  const map = { all:'active', sale:'active-sale', delete:'active-delete', update:'active-update', auth:'active-auth' };
  el.classList.add(map[type] || 'active');
  filterAndRender();
}

function resetFilters() {
  document.getElementById('logSearch').value      = '';
  document.getElementById('filterUser').value     = '';
  document.getElementById('filterDateFrom').value = '';
  document.getElementById('filterDateTo').value   = '';
  currentType = 'all';
  document.querySelectorAll('.type-chip').forEach(c => c.classList.remove('active','active-sale','active-delete','active-update','active-auth'));
  document.querySelector('.type-chip[data-type="all"]').classList.add('active');
  filterAndRender();
}

// ── RENDER ──
function render() {
  const list       = getFiltered();
  const totalPages = Math.max(1, Math.ceil(list.length / perPage));
  if (currentPage > totalPages) currentPage = totalPages;
  const start = (currentPage - 1) * perPage;
  const page  = list.slice(start, start + perPage);

  document.getElementById('filterCount').innerText = list.length + ' event' + (list.length !== 1 ? 's' : '') + ' found';
  document.getElementById('paginationInfo').innerText = `Showing ${start+1}–${Math.min(start+perPage,list.length)} of ${list.length}`;
  document.getElementById('paginationControls').innerHTML = `
    <button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button>
    <span class="page-info">Page ${currentPage} / ${totalPages}</span>
    <button class="page-btn" ${currentPage>=totalPages?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;

  if (currentView === 'table') {
    document.getElementById('logsGrid').style.display = 'none';
    document.getElementById('logsTableWrap').style.display = 'block';
    renderTable(page);
  } else {
    document.getElementById('logsGrid').style.display = 'grid';
    document.getElementById('logsTableWrap').style.display = 'none';
    const grid = document.getElementById('logsGrid');
    grid.innerHTML = page.length
      ? page.map(renderCard).join('')
      : `<div class="empty-state"><i class='bx bx-search-alt'></i><p>No logs found</p><small>Try adjusting your filters or search query</small></div>`;
  }
}

function setView(v) {
  currentView = v;
  document.getElementById('viewCardBtn').classList.toggle('active', v === 'card');
  document.getElementById('viewTableBtn').classList.toggle('active', v === 'table');
  render();
}

function renderTable(page) {
  const tagClass = { sale:'tag-sale', delete:'tag-delete', update:'tag-update', auth:'tag-auth', other:'tag-other' };
  const hintColor = { sale:'var(--xbox-green)', delete:'var(--danger)', update:'var(--Y)', auth:'#3498db' };
  const hintIcon  = { sale:'bx-receipt', delete:'bx-trash-alt', update:'bx-edit-alt', auth:'bx-log-in-circle' };
  const tbody = document.getElementById('logsTableBody');
  if (!page.length) {
    tbody.innerHTML = `<tr><td colspan="4" style="text-align:center;padding:40px;color:var(--text-dim);">No logs found</td></tr>`;
    return;
  }
  tbody.innerHTML = page.map(l => {
    const initials = l.user.split(' ').map(w=>w[0]||'').slice(0,2).join('').toUpperCase() || '?';
    const dt = new Date(l.createdAt);
    const dateStr = dt.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'});
    const timeStr = dt.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',hour12:true});
    const isClick = ['sale','delete','update','auth'].includes(l.cat);
    const dataAttr = isClick ? `data-log='${JSON.stringify(l).replace(/'/g,"&#39;")}'` : '';
    const clickFn  = l.cat === 'sale' ? `onclick="handleSaleCardClick(this)"` : isClick ? `onclick="handleDelCardClick(this)"` : '';
    const hint = isClick ? `<div class="tbl-hint" style="color:${hintColor[l.cat]};"><i class='bx ${hintIcon[l.cat]}'></i> Click to view</div>` : '';
    return `<tr class="${isClick?'clickable':''}" ${dataAttr} ${clickFn}>
      <td><span class="tbl-tag ${tagClass[l.cat]||'tag-other'}">${l.actionType}</span></td>
      <td><div class="tbl-user"><div class="tbl-avatar">${initials}</div><span style="font-size:13px;font-weight:600;">${l.user}</span></div></td>
      <td><div class="tbl-desc">${l.desc}</div>${hint}</td>
      <td class="tbl-time">${dateStr}<br>${timeStr}</td>
    </tr>`;
  }).join('');
}

function changePage(s) {
  currentPage += s;
  render();
  window.scrollTo({ top: document.querySelector('.filter-bar').offsetTop - 20, behavior: 'smooth' });
}

function renderCard(l) {
  const tagClass = { sale:'tag-sale', delete:'tag-delete', update:'tag-update', auth:'tag-auth', other:'tag-other' }[l.cat] || 'tag-other';
  const initials = l.user.split(' ').map(w=>w[0]||'').slice(0,2).join('').toUpperCase() || '?';
  const dt      = new Date(l.createdAt);
  const dateStr = dt.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'});
  const timeStr = dt.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',hour12:true});

  const isSale   = l.cat === 'sale';
  const isDel    = ['delete','update','auth'].includes(l.cat);
  const isClick  = isSale || isDel;

  // Hint text + icon per category
  const hintMap = {
    sale:   { icon:'bx-receipt',       text:'Click to view receipt',  color:'var(--xbox-green)' },
    delete: { icon:'bx-trash-alt',     text:'Click to view details',  color:'var(--danger)'     },
    update: { icon:'bx-edit-alt',      text:'Click to view details',  color:'var(--Y)'           },
    auth:   { icon:'bx-log-in-circle', text:'Click to view details',  color:'#3498db'           },
  };
  const hint     = hintMap[l.cat];
  const hintHtml = isClick && hint
    ? `<div class="sale-click-hint" style="color:${hint.color};"><i class='bx ${hint.icon}'></i> ${hint.text}</div>`
    : '';

  // Clickable cards — sale uses sale handler, everything else uses del handler
  const dataAttr  = isClick ? `data-log='${JSON.stringify(l).replace(/'/g,"&#39;")}'` : '';
  const clickAttr = isSale  ? `onclick="handleSaleCardClick(this)"`
                  : isDel   ? `onclick="handleDelCardClick(this)"` : '';

  // Extra hover cursor style for non-sale clickable cards
  const extraStyle = isDel ? `style="cursor:pointer;"` : '';

  return `<div class="log-card ${l.cat}" ${clickAttr} ${dataAttr} ${extraStyle}>
    <div class="log-card-top">
      <span class="log-tag ${tagClass}">${l.actionType}</span>
      <span class="log-timestamp"><i class='bx bx-time-five' style="font-size:11px;vertical-align:middle;margin-right:2px;"></i>${dateStr}, ${timeStr}</span>
    </div>
    <div class="log-card-mid">
      <div class="log-user-avatar">${initials}</div>
      <span class="log-user-name">${l.user}</span>
    </div>
    <div class="log-desc">${l.desc}</div>
    ${hintHtml}
  </div>`;
}

// ══════════════════════════════════════════════════════════════════
//  SALE DETAIL MODAL
// ══════════════════════════════════════════════════════════════════
function handleSaleCardClick(el) {
  const logData = JSON.parse(el.getAttribute('data-log').replace(/&#39;/g,"'"));
  openSaleModal(logData.txnId, logData);
}

function openSaleModal(txnId, logData) {
  const overlay = document.getElementById('saleDetailOverlay');
  const body    = document.getElementById('saleModalBody');
  const title   = document.getElementById('saleModalTitle');
  const meta    = document.getElementById('saleModalMeta');

  title.textContent = txnId ? `Transaction #${txnId}` : 'Sale Details';
  const dt = new Date(logData.createdAt);
  meta.innerHTML = `
    <span><i class='bx bx-user'></i> ${logData.user}</span>
    <span><i class='bx bx-time-five'></i> ${dt.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'})} ${dt.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',hour12:true})}</span>`;

  body.innerHTML = `<div class="sale-loading"><i class='bx bx-loader-alt'></i><p>Loading transaction details...</p></div>`;
  overlay.classList.add('active');

  if (!txnId) { renderFallback(body, logData); return; }

  fetch(`get_sale_detail.php?txn_id=${txnId}`)
    .then(r => r.json())
    .then(data => {
      if (data.error) { renderFallback(body, logData); return; }
      renderSaleDetail(body, data);
    })
    .catch(() => renderFallback(body, logData));
}

function closeSaleModal() {
  document.getElementById('saleDetailOverlay').classList.remove('active');
}

// Close with Escape key
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeSaleModal(); closeDelModal(); } });

function renderSaleDetail(body, data) {
  const txn   = data.transaction;
  const items = data.items || [];

  const fPHP = n => '₱' + parseFloat(n || 0).toLocaleString('en-PH', { minimumFractionDigits:2, maximumFractionDigits:2 });

  const payMethod  = (txn.payment_method || 'Cash').toLowerCase();
  const payClass   = payMethod.includes('gcash') ? 'pay-gcash'
                   : payMethod.includes('card') || payMethod.includes('credit') || payMethod.includes('debit') ? 'pay-card'
                   : payMethod.includes('cash') ? 'pay-cash' : 'pay-other';

  const itemRows = items.map(i => {
    const uPrice = parseFloat(i.unit_price || i.price || 0);
    const qty    = parseInt(i.quantity || 1);
    return `<tr>
      <td>
        <div class="item-name">${i.product_name || i.name || 'Unknown Item'}</div>
        ${i.category ? `<div class="item-cat">${i.category}</div>` : ''}
      </td>
      <td style="text-align:center;"><span class="item-qty-badge">${qty}</span></td>
      <td style="text-align:right;">${fPHP(uPrice)}</td>
      <td style="text-align:right;font-weight:600;">${fPHP(uPrice * qty)}</td>
    </tr>`;
  }).join('');

  const subtotal      = items.reduce((s,i) => s + parseFloat(i.unit_price||i.price||0) * parseInt(i.quantity||1), 0);
  const discountPct   = parseFloat(txn.discount_percent || 0);
  const discountAmt   = subtotal * (discountPct / 100);
  const additionalFee = parseFloat(txn.additional_fee || 0);
  const total         = parseFloat(txn.total_amount || (subtotal - discountAmt + additionalFee));
  const amtPaid       = parseFloat(txn.amount_paid || total);
  const change        = parseFloat(txn.amount_change || Math.max(0, amtPaid - total));

  body.innerHTML = `
    <!-- Pills -->
    <div class="sale-summary-row">
      <div class="sale-summary-pill green-pill">
        <div class="pill-val">${items.length}</div>
        <div class="pill-lbl">Item${items.length !== 1 ? 's' : ''}</div>
      </div>
      <div class="sale-summary-pill green-pill">
        <div class="pill-val">${fPHP(total)}</div>
        <div class="pill-lbl">Total</div>
      </div>
      <div class="sale-summary-pill">
        <div class="pill-val"><span class="pay-badge ${payClass}">${txn.payment_method || 'Cash'}</span></div>
        <div class="pill-lbl">Payment</div>
      </div>
    </div>

    <!-- Items purchased -->
    <div class="sale-section-label"><i class='bx bx-list-ul'></i> Items Purchased</div>
    ${items.length ? `
    <table class="sale-items-table">
      <thead>
        <tr>
          <th>Product</th>
          <th style="text-align:center;">Qty</th>
          <th style="text-align:right;">Unit Price</th>
          <th style="text-align:right;">Subtotal</th>
        </tr>
      </thead>
      <tbody>${itemRows}</tbody>
    </table>` : `<p style="font-size:12px;color:var(--text-dim);padding:10px 0;">No item details available.</p>`}

    <!-- Totals block -->
    ${(discountPct > 0 || additionalFee > 0) ? `
    <div class="sale-subtotal-row"><span>Subtotal</span><span>${fPHP(subtotal)}</span></div>
    ${discountPct > 0 ? `<div class="sale-discount-row"><span>Discount (${discountPct}%)</span><span>- ${fPHP(discountAmt)}</span></div>` : ''}
    ${additionalFee > 0 ? `<div class="sale-subtotal-row"><span>Additional Fee</span><span>+ ${fPHP(additionalFee)}</span></div>` : ''}` : ''}
    <div class="sale-total-row">
      <span class="sale-total-label">Total</span>
      <span class="sale-total-value">${fPHP(total)}</span>
    </div>

    <!-- Payment info -->
    <div class="sale-section-label" style="margin-top:16px;"><i class='bx bx-wallet'></i> Payment Info</div>
    <div class="sale-info-grid">
      <div class="sale-info-item">
        <div class="info-lbl">Amount Paid</div>
        <div class="info-val">${fPHP(amtPaid)}</div>
      </div>
      <div class="sale-info-item">
        <div class="info-lbl">Change Given</div>
        <div class="info-val" style="color:var(--xbox-green);">${fPHP(change)}</div>
      </div>
      ${txn.customer_name ? `<div class="sale-info-item"><div class="info-lbl">Customer</div><div class="info-val">${txn.customer_name}</div></div>` : ''}
      ${txn.cashier_name || txn.user_name ? `<div class="sale-info-item"><div class="info-lbl">Cashier</div><div class="info-val">${txn.cashier_name || txn.user_name}</div></div>` : ''}
    </div>
  `;
}

function renderFallback(body, logData) {
  body.innerHTML = `
    <div style="padding:6px 0;">
      <div class="sale-section-label"><i class='bx bx-info-circle'></i> Log Description</div>
      <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:10px;padding:16px;font-size:13px;color:var(--text-main);line-height:1.65;">
        ${logData.desc}
      </div>
      <p style="font-size:11px;color:var(--text-dim);margin-top:14px;text-align:center;line-height:1.6;">
        <i class='bx bx-info-circle' style="vertical-align:middle;"></i>
        No linked transaction record found. The sale may have been logged before
        the transaction reference system was in place.
      </p>
    </div>
  `;
}

// ══════════════════════════════════════════════════════════════════
//  DELETE / UPDATE DETAIL MODAL
// ══════════════════════════════════════════════════════════════════

// Which action types should open the detail modal (not just sale)
function isDetailable(cat) {
  return ['delete','update','auth'].includes(cat);
}

function handleDelCardClick(el) {
  const logData = JSON.parse(el.getAttribute('data-log').replace(/&#39;/g,"'"));
  openDelModal(logData);
}

function openDelModal(logData) {
  const overlay = document.getElementById('delDetailOverlay');
  const body    = document.getElementById('delModalBody');
  const header  = document.getElementById('delModalHeader');
  const titleEl = document.getElementById('delModalTitle');
  const meta    = document.getElementById('delModalMeta');

  // Header colour + icon based on category
  const catIconMap = {
    delete: { cls:'is-delete', icon:'bx-trash-alt',      iconcls:'icon-red',    label:'Delete Event'  },
    update: { cls:'is-update', icon:'bx-edit-alt',        iconcls:'icon-yellow', label:'Update Event'  },
    auth:   { cls:'is-auth',   icon:'bx-log-in-circle',   iconcls:'icon-blue',   label:'Auth Event'    },
    other:  { cls:'is-update', icon:'bx-info-circle',     iconcls:'icon-yellow', label:'System Event'  },
  };
  const ci = catIconMap[logData.cat] || catIconMap.other;
  header.className = 'del-modal-header ' + ci.cls;
  titleEl.innerHTML = `<i class='bx ${ci.icon} ${ci.iconcls}'></i><span>${ci.label}</span>`;

  const dt = new Date(logData.createdAt);
  meta.innerHTML = `
    <span><i class='bx bx-user'></i> ${logData.user}</span>
    <span><i class='bx bx-time-five'></i> ${dt.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'})} ${dt.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit',hour12:true})}</span>`;

  body.innerHTML = `<div class="sale-loading"><i class='bx bx-loader-alt'></i><p>Loading details...</p></div>`;
  overlay.classList.add('active');

  // Fetch enriched info from server
  const params = new URLSearchParams({
    desc:        logData.desc,
    action_type: logData.actionType,
  });
  fetch(`get_delete_detail.php?${params}`)
    .then(r => r.json())
    .then(data => renderDelDetail(body, data, logData))
    .catch(() => renderDelFallback(body, logData));
}

function closeDelModal() {
  document.getElementById('delDetailOverlay').classList.remove('active');
}

function renderDelDetail(body, data, logData) {
  const type   = data.type;
  const record = data.record;
  const fPHP   = n => (n !== null && n !== undefined && n !== '—')
                   ? '₱' + parseFloat(n).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})
                   : '—';
  const fDate  = d => d ? new Date(d).toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'}) : '—';

  // ── TYPE: PRODUCT ──────────────────────────────────────────────
  if (type === 'product') {
    if (!record) { renderDelFallback(body, logData); return; }
    const isArchived = record.is_deleted == 1;
    const hasSnapshot = data.from_snapshot;

    // Helper: build a change cell for numeric (₱) fields
    const numCell = (before, after, colorClass, unit = '') => {
      const fmt = n => (n !== null && n !== undefined && n !== '—')
        ? '₱' + parseFloat(n).toLocaleString('en-PH', {minimumFractionDigits:2, maximumFractionDigits:2})
        : '—';
      if (after) return `
        <div class="d-val" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <span style="text-decoration:line-through;color:var(--text-dim);font-size:11px;">${fmt(before)}${unit}</span>
          <span style="color:var(--text-dim);font-size:11px;">→</span>
          <span class="${colorClass}" style="font-size:14px;font-weight:700;">${fmt(after)}${unit}</span>
        </div>`;
      return `<div class="d-val ${colorClass}">${fmt(before)}${unit}</div>`;
    };

    // Helper: build a change cell for text fields
    const txtCell = (before, after, colorClass = '') => {
      if (after) return `
        <div class="d-val" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
          <span style="text-decoration:line-through;color:var(--text-dim);font-size:11px;">${before || '—'}</span>
          <span style="color:var(--text-dim);font-size:11px;">→</span>
          <span class="${colorClass}" style="font-size:14px;font-weight:700;">${after}</span>
        </div>`;
      return `<div class="d-val ${colorClass}">${before || '—'}</div>`;
    };

    // Helper: CHANGED pill
    const changedPill = (color, bg, border) =>
      `<span style="font-size:9px;font-weight:700;color:${color};background:${bg};border:1px solid ${border};padding:1px 6px;border-radius:20px;letter-spacing:.4px;">CHANGED</span>`;

    const stockNum = parseInt(record.stock);
    const stockAfterNum = parseInt(data.stock_after);
    const stockColor = !isNaN(stockNum) ? (stockNum <= 0 ? 'dv-red' : stockNum < 10 ? 'dv-yellow' : 'dv-green') : '';
    const stockAfterColor = !isNaN(stockAfterNum) ? (stockAfterNum <= 0 ? 'dv-red' : stockAfterNum < 10 ? 'dv-yellow' : 'dv-green') : 'dv-green';

    // Stock needs its own renderer (units suffix, no ₱)
    const stockCell = data.stock_after
      ? `<div class="d-val" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
           <span style="text-decoration:line-through;color:var(--text-dim);font-size:11px;">${record.stock} units</span>
           <span style="color:var(--text-dim);font-size:11px;">→</span>
           <span class="${stockAfterColor}" style="font-size:14px;font-weight:700;">${data.stock_after} units</span>
         </div>`
      : `<div class="d-val ${stockColor}">${record.stock} units</div>`;

    body.innerHTML = `
      <div class="record-type-banner t-product">
        <div class="record-type-icon t-product"><i class='bx bx-package'></i></div>
        <div>
          <div class="record-type-name">
            ${data.name_after
              ? `<span style="text-decoration:line-through;color:var(--text-dim);font-size:12px;margin-right:6px;">${record.name}</span>→ ${data.name_after}`
              : record.name}
          </div>
          <div class="record-type-sub">
            ${data.category_after
              ? `<span style="text-decoration:line-through;margin-right:4px;">${record.category_name}</span>→ ${data.category_after}`
              : (record.category_name || 'Uncategorized')}
          </div>
        </div>
      </div>

      ${isArchived
        ? `<div class="archived-badge"><i class='bx bx-archive'></i> Archived / Deleted</div>`
        : `<div class="active-badge"><i class='bx bx-check-circle'></i> Active in Inventory</div>`}

      ${hasSnapshot ? `
      <div style="display:flex;align-items:center;gap:7px;font-size:10px;color:var(--text-dim);margin-bottom:12px;padding:7px 11px;background:rgba(22,130,23,0.06);border:1px solid rgba(22,130,23,0.15);border-radius:8px;">
        <i class='bx bx-history' style="color:var(--xbox-green);font-size:14px;flex-shrink:0;"></i>
        Values shown are from the time this log was recorded
      </div>` : ''}

      <div class="detail-grid">

        <div class="detail-item">
          <div class="d-lbl" style="display:flex;align-items:center;gap:5px;">Price
            ${data.price_after ? changedPill('var(--xbox-green)', 'rgba(22,130,23,0.12)', 'rgba(22,130,23,0.25)') : ''}
          </div>
          ${numCell(record.price, data.price_after, 'dv-green')}
        </div>

        <div class="detail-item">
          <div class="d-lbl" style="display:flex;align-items:center;gap:5px;">Cost
            ${data.cost_after ? changedPill('var(--Y)', 'var(--YL)', 'var(--YB)') : ''}
          </div>
          ${numCell(record.cost, data.cost_after, '')}
        </div>

        <div class="detail-item">
          <div class="d-lbl" style="display:flex;align-items:center;gap:5px;">Stock
            ${data.stock_after ? changedPill('var(--Y)', 'var(--YL)', 'var(--YB)') : ''}
          </div>
          ${stockCell}
        </div>

        <div class="detail-item">
          <div class="d-lbl" style="display:flex;align-items:center;gap:5px;">Supplier
            ${data.supplier_after ? changedPill('#3498db', 'rgba(52,152,219,0.1)', 'rgba(52,152,219,0.25)') : ''}
          </div>
          ${txtCell(record.supplier_name, data.supplier_after)}
        </div>

        <div class="detail-item">
          <div class="d-lbl" style="display:flex;align-items:center;gap:5px;">Category
            ${data.category_after ? changedPill('#9b59b6', 'rgba(155,89,182,0.1)', 'rgba(155,89,182,0.25)') : ''}
          </div>
          ${txtCell(record.category_name, data.category_after, 'dv-purple')}
        </div>

        <div class="detail-item">
          <div class="d-lbl">Product ID</div>
          <div class="d-val">#${record.prod_id}</div>
        </div>

      </div>

      ${record.description ? `
      <div style="margin-top:10px;">
        <div class="detail-item">
          <div class="d-lbl">Description</div>
          <div class="d-val" style="font-weight:400;font-size:12px;line-height:1.6;">${record.description}</div>
        </div>
      </div>` : ''}`;
    return;
  }

  // ── TYPE: CUSTOMER ─────────────────────────────────────────────
  if (type === 'customer') {
    if (!record) { renderDelFallback(body, logData); return; }
    body.innerHTML = `
      <div class="record-type-banner t-customer">
        <div class="record-type-icon t-customer"><i class='bx bx-user'></i></div>
        <div>
          <div class="record-type-name">${record.name}</div>
          <div class="record-type-sub">Member since ${fDate(record.created_at)}</div>
        </div>
      </div>
      <div class="detail-grid">
        <div class="detail-item"><div class="d-lbl">Customer ID</div><div class="d-val">#${record.cust_id}</div></div>
        <div class="detail-item"><div class="d-lbl">Points</div><div class="d-val dv-green">${record.points || 0} pts</div></div>
        <div class="detail-item"><div class="d-lbl">Email</div><div class="d-val" style="font-size:12px;">${record.email_address || '—'}</div></div>
        <div class="detail-item"><div class="d-lbl">Phone</div><div class="d-val">${record.phone || '—'}</div></div>
        <div class="detail-item"><div class="d-lbl">Registered</div><div class="d-val">${fDate(record.created_at)}</div></div>
      </div>`;
    return;
  }

  // ── TYPE: USER ─────────────────────────────────────────────────
  if (type === 'user') {
    const name      = record ? record.full_name : (data.name_hint || 'Unknown User');
    const role      = record ? record.role : (data.role_hint || '—');
    const roleColor = role === 'admin' ? 'dv-red' : 'dv-blue';
    body.innerHTML = `
      <div class="record-type-banner t-user">
        <div class="record-type-icon t-user"><i class='bx bx-shield-quarter'></i></div>
        <div>
          <div class="record-type-name">${name}</div>
          <div class="record-type-sub">${role ? role.charAt(0).toUpperCase()+role.slice(1) : '—'} account</div>
        </div>
      </div>
      ${record ? `
      <div class="detail-grid">
        <div class="detail-item"><div class="d-lbl">Full Name</div><div class="d-val">${record.full_name}</div></div>
        <div class="detail-item"><div class="d-lbl">Username</div><div class="d-val">@${record.username}</div></div>
        <div class="detail-item"><div class="d-lbl">Role</div><div class="d-val ${roleColor}">${record.role}</div></div>
        <div class="detail-item"><div class="d-lbl">Last Login</div><div class="d-val">${record.last_login ? fDate(record.last_login) : 'Never'}</div></div>
        <div class="detail-item"><div class="d-lbl">Account Created</div><div class="d-val">${fDate(record.created_at)}</div></div>
        <div class="detail-item"><div class="d-lbl">User ID</div><div class="d-val">#${record.user_id}</div></div>
      </div>` : `
      <div class="detail-item" style="margin-top:4px;">
        <div class="d-lbl">Note</div>
        <div class="d-val" style="font-weight:400;font-size:12px;line-height:1.6;">This account (${name}) may have already been removed from the system.</div>
      </div>`}`;
    return;
  }

  // ── TYPE: CATEGORY ─────────────────────────────────────────────
  if (type === 'category') {
    const name = record ? record.name : (data.name_hint || 'Unknown Category');
    body.innerHTML = `
      <div class="record-type-banner t-category">
        <div class="record-type-icon t-category"><i class='bx ${record?.icon || 'bx-tag'}'></i></div>
        <div>
          <div class="record-type-name">${name}</div>
          <div class="record-type-sub">Product Category</div>
        </div>
      </div>
      ${record ? `
      <div class="detail-grid">
        <div class="detail-item"><div class="d-lbl">Category Name</div><div class="d-val dv-purple">${record.name}</div></div>
        <div class="detail-item"><div class="d-lbl">Category ID</div><div class="d-val">#${record.cat_id}</div></div>
        <div class="detail-item"><div class="d-lbl">Icon</div><div class="d-val"><i class='bx ${record.icon || 'bx-tag'}' style="font-size:18px;vertical-align:middle;"></i> ${record.icon || '—'}</div></div>
        <div class="detail-item"><div class="d-lbl">Products Under</div><div class="d-val dv-green">${data.product_count} product${data.product_count !== 1 ? 's' : ''}</div></div>
      </div>` : `
      <div class="detail-item" style="margin-top:4px;">
        <div class="d-lbl">Note</div>
        <div class="d-val" style="font-weight:400;font-size:12px;line-height:1.6;">Category "${name}" may have already been removed from the system.</div>
      </div>`}`;
    return;
  }

  // ── TYPE: CALENDAR NOTE ────────────────────────────────────────
  if (type === 'calendar_note') {
    const dateHint = data.date_hint || '—';
    body.innerHTML = `
      <div class="record-type-banner t-note">
        <div class="record-type-icon t-note"><i class='bx bx-calendar'></i></div>
        <div>
          <div class="record-type-name">Calendar Note</div>
          <div class="record-type-sub">${dateHint !== '—' ? new Date(dateHint).toLocaleDateString('en-PH',{month:'long',day:'numeric',year:'numeric'}) : 'Date unknown'}</div>
        </div>
      </div>
      ${record ? `
      <div class="detail-grid single">
        <div class="detail-item"><div class="d-lbl">Date</div><div class="d-val dv-blue">${fDate(record.note_date)}</div></div>
      </div>
      <div class="detail-item" style="margin-top:10px;">
        <div class="d-lbl">Note Content</div>
        <div class="d-val" style="font-weight:400;font-size:13px;line-height:1.65;margin-top:4px;">${record.note_text}</div>
      </div>` : `
      <div class="detail-item" style="margin-top:4px;">
        <div class="d-lbl">Note</div>
        <div class="d-val" style="font-weight:400;font-size:12px;line-height:1.6;">This calendar note may have already been deleted from the system.</div>
      </div>`}`;
    return;
  }

  // ── FALLBACK ───────────────────────────────────────────────────
  renderDelFallback(body, logData);
}

function renderDelFallback(body, logData) {
  body.innerHTML = `
    <div style="padding:6px 0;">
      <div class="sale-section-label"><i class='bx bx-info-circle'></i> Log Description</div>
      <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:10px;padding:16px;font-size:13px;color:var(--text-main);line-height:1.65;">
        ${logData.desc}
      </div>
      <p style="font-size:11px;color:var(--text-dim);margin-top:14px;text-align:center;line-height:1.6;">
        <i class='bx bx-info-circle' style="vertical-align:middle;"></i>
        No additional record details could be found for this log entry.
      </p>
    </div>`;
}

// ── CLEAR LOGS ──
function executeClearLogs() {
  document.getElementById('clearLogsModal').classList.remove('active');
  fetch('clear_logs.php', { method:'POST' })
    .then(r => r.json())
    .then(d => {
      if (d.success) { showToast('All logs cleared successfully.', 'success'); setTimeout(()=>location.reload(), 1800); }
      else           { showToast(d.message || 'Failed to clear logs.', 'error'); }
    })
    .catch(() => showToast('Server error.', 'error'));
}

// ── SYSTEM ──
document.addEventListener('DOMContentLoaded', () => { render(); updateClock(); updateStatus(); });
function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(()=>window.location.reload(),1500); }

async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature)+"°C";
    const wm={0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode]||"Cloudy";
  } catch(e) {}
}
getLiveWeather(); setInterval(getLiveWeather,600000);

function updateClock() { const n=new Date(); document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock,1000);

if('getBattery' in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('battery-level').innerText=l+'%';document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':'bx bx-battery');};u();b.onlevelchange=u;b.onchargingchange=u;});}
const updateStatus=()=>{document.getElementById('wifi-icon').className=navigator.onLine?'bx bx-wifi online':'bx bx-wifi-off offline';};
window.addEventListener('online',updateStatus); window.addEventListener('offline',updateStatus);

function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');}

// ── FONT SIZE PREFERENCE ──────────────────────────────────────────────────────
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
if(localStorage.getItem('theme')==='light'){document.body.classList.add('light-mode');const i=document.getElementById('themeIcon');if(i)i.className='bx bx-sun';}

function openProfileModal()  { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }
function toggleDropdown(id){document.querySelectorAll('.dropdown').forEach(d=>{if(d.id!==id)d.classList.remove('active');});document.getElementById(id).classList.toggle('active');}
document.addEventListener('click',function(e){if(!e.target.closest('.action-icons'))document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active'));});
function previewAndSubmit(){if(document.getElementById('profile_pix').files[0])document.getElementById('confirmUploadModal').classList.add('active');}
function executeUpload(){const f=document.getElementById('profile_pix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;};r.readAsDataURL(f);document.getElementById('confirmUploadModal').classList.remove('active');setTimeout(()=>document.getElementById('profileForm').submit(),600);}}
function cancelUpload(){document.getElementById('profile_pix').value='';document.getElementById('confirmUploadModal').classList.remove('active');}
function showToast(msg,type='success'){const tc=document.getElementById('toastContainer');const t=document.createElement('div');t.className='toast '+type;const icons={success:'bx-check-circle',error:'bx-error-circle'};t.innerHTML=`<i class='bx ${icons[type]||icons.success}'></i> ${msg}`;tc.appendChild(t);setTimeout(()=>t.remove(),3000);}
</script>
</body>
</html>