<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','dss_analyst','supervisor'])) {
    header("Location: Login.php"); exit();
}

$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
$ur = $uq->get_result();
if ($row = $ur->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }

$displayName = $_SESSION['full_name'] ?? 'Admin';
$roleTitle   = ucfirst($_SESSION['role'] ?? 'Staff');
$current_page = basename($_SERVER['PHP_SELF']);

$profileImg = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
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

// ── DATE FILTER ──
$filter = $_GET['range'] ?? 'today';
switch ($filter) {
    case 'weekly':  $where = "s.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";  $label = "Last 7 Days"; break;
    case 'monthly': $where = "s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"; $label = "Last 30 Days"; break;
    case 'yearly':  $where = "YEAR(s.created_at) = YEAR(CURDATE())";              $label = "This Year"; break;
    default:        $where = "DATE(s.created_at) = CURDATE()";                    $label = "Today"; $filter = 'today';
}

// Custom date range
$customFrom = $_GET['from'] ?? '';
$customTo   = $_GET['to']   ?? '';
if ($customFrom && $customTo) {
    $where  = "DATE(s.created_at) BETWEEN '$customFrom' AND '$customTo'";
    $label  = date('M d', strtotime($customFrom)).' – '.date('M d, Y', strtotime($customTo));
    $filter = 'custom';
}

// ── CSV EXPORT ──
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="Report_'.$filter.'_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Customer','Cashier','Items','Total Amount','Date']);
    $eRes = $conn->query("SELECT u.full_name as cashier, c.name as customer_name, s.total_amount, s.created_at,
        GROUP_CONCAT(p.name SEPARATOR ', ') as item_list
        FROM sales s LEFT JOIN users u ON s.user_id=u.user_id
        LEFT JOIN customers c ON s.cust_id=c.cust_id
        JOIN sale_items si ON s.sale_id=si.sale_id JOIN products p ON si.prod_id=p.prod_id
        WHERE $where GROUP BY s.sale_id ORDER BY s.created_at DESC");
    while ($r = $eRes->fetch_assoc()) {
        fputcsv($out, [$r['customer_name']??'Walk-in',$r['cashier'],$r['item_list'],$r['total_amount'],$r['created_at']]);
    }
    fclose($out); exit();
}

// ── CLEAR SALES (period) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_sales'])) {
    header('Content-Type: application/json');
    // Delete sale_items first (FK), then sales
    $conn->query("DELETE si FROM sale_items si JOIN sales s ON si.sale_id=s.sale_id WHERE $where");
    $conn->query("DELETE s FROM sales s WHERE $where");
    echo json_encode(['success' => true]);
    exit();
}

// ── DATA ──
$fin = $conn->query("SELECT SUM(si.unit_price*si.quantity) as revenue,
    SUM((si.unit_price - p.cost)*si.quantity) as profit, COUNT(DISTINCT s.sale_id) as orders
    FROM sales s JOIN sale_items si ON s.sale_id=si.sale_id JOIN products p ON si.prod_id=p.prod_id
    WHERE $where")->fetch_assoc();

$rev      = $fin['revenue'] ?? 0;
$prof     = $fin['profit']  ?? 0;
$ordCount = $fin['orders']  ?? 0;
$avgOrder = $ordCount > 0 ? $rev / $ordCount : 0;
$dailyGoal   = 50000;
$goalPercent = min(($rev / $dailyGoal) * 100, 100);

$topProducts = $conn->query("SELECT p.name, SUM(si.quantity) as total_qty,
    SUM(si.unit_price*si.quantity) as total_earned
    FROM sale_items si JOIN products p ON si.prod_id=p.prod_id
    JOIN sales s ON si.sale_id=s.sale_id WHERE $where
    GROUP BY si.prod_id ORDER BY total_qty DESC LIMIT 5");

$topCashiers = $conn->query("SELECT u.full_name, COUNT(DISTINCT s.sale_id) as txn_count,
    SUM(s.total_amount) as total_sales
    FROM sales s JOIN users u ON s.user_id=u.user_id
    WHERE $where GROUP BY s.user_id ORDER BY total_sales DESC LIMIT 3");

$recentSales = $conn->query("SELECT s.sale_id, s.total_amount, s.created_at,
    u.full_name as cashier, c.name as customer_name,
    GROUP_CONCAT(CONCAT(p.name,'|||',si.quantity,'|||',si.unit_price) ORDER BY p.name SEPARATOR ';;;') as item_details
    FROM sales s LEFT JOIN users u ON s.user_id=u.user_id
    LEFT JOIN customers c ON s.cust_id=c.cust_id
    JOIN sale_items si ON s.sale_id=si.sale_id JOIN products p ON si.prod_id=p.prod_id
    WHERE $where GROUP BY s.sale_id ORDER BY s.created_at DESC LIMIT 100");
$salesRows = [];
if ($recentSales) { while ($r = $recentSales->fetch_assoc()) { $salesRows[] = $r; } }

$lowStockCount = $conn->query("SELECT COUNT(*) as t FROM products WHERE stock < 10")->fetch_assoc()['t'];

// Low stock items detail for modal
$lowStockItems = $conn->query("
    SELECT p.prod_id, p.name, p.stock, p.price, c.name as cat_name
    FROM products p LEFT JOIN categories c ON p.cat_id=c.cat_id
    WHERE p.stock < 10 ORDER BY p.stock ASC
")->fetch_all(MYSQLI_ASSOC);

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
  <title>TradeAvenue | Reports</title>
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
      --xbox-green:#168217; --xbox-glow:#2ecc71; --bg-dark:#070a07;
      --card-bg:rgba(255,255,255,0.044); --card-border:rgba(255,255,255,0.085);
      --text-main:#f0f0f0; --text-dim:rgba(255,255,255,0.65); --text-muted:rgba(255,255,255,0.38);
      --danger:#f04040; --gold:var(--Y); --bg-gradient-color:rgba(22,130,23,0.09);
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
      --bg-dark:#eff1ef; --xbox-glow:#168217;
      --text-main:#0e1a0e; --text-dim:#3a4f3a; --text-muted:#7a907a;
      --card-bg:rgba(0,0,0,.034); --card-border:rgba(0,0,0,.095);
      --bg-gradient-color:rgba(22,130,23,0.05); --gold:var(--Y);
      --input-bg:#ffffff; --input-border:rgba(0,0,0,0.15);
      --modal-bg:#ffffff; --surface-1:#e8ece8; --surface-2:#dde2dd; --surface-3:#ccd2cc;
    }

    *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; transition:background-color .35s ease,border-color .35s ease,color .35s ease,box-shadow .35s ease; }
    .nav-sidebar { transition:width .3s cubic-bezier(.4,0,.2,1),background-color .35s ease,border-color .35s ease !important; }
    .nav-label { transition:opacity .2s ease !important; }
    @keyframes fadeInUp { from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:translateY(0);} }
    @keyframes modalPop { from{opacity:0;transform:scale(.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }
    @keyframes pulse { 0%,100%{opacity:1;} 50%{opacity:.5;} }
    @keyframes spin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }

    body { font-family:'Poppins',sans-serif; background:var(--bg); background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%); color:var(--tx); min-height:100vh; padding-left:70px; overflow-x:hidden; font-size:15px; line-height:1.5; }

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
    .sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:rptpulse 2s infinite; flex-shrink:0; }
    .slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
    .sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
    .sys-chip i { font-size:15px; }
    @keyframes rptpulse { 0%,100%{opacity:1;} 50%{opacity:.4;} }
    .online { color:var(--G); } .offline { color:var(--D); }
    .charging { color:var(--G); animation:rptpulse 2s infinite; }
    #weather-icon { color:var(--Y); }
    .search-area { flex:0 1 300px; position:relative; }
    .search-area input { width:100%; padding:8px 36px 8px 36px; border-radius:30px; border:1px solid var(--bd); background:var(--card); color:var(--tx); outline:none; font-family:'Poppins',sans-serif; font-size:13px; transition:.2s; }
    .search-area input:focus { border-color:var(--G); background:var(--cardH); }
    body.light-mode .search-area input { background:var(--sf2); }
    .search-area input::placeholder { color:var(--tx3); }
    .search-area i.search-icon { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; }
    .search-area i.refresh-btn { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:var(--tx3); cursor:pointer; transition:.3s; }
    .search-area i.refresh-btn:hover { color:var(--G); }
    .search-area i.refresh-btn.spinning { animation:rpspin 1s linear infinite; color:var(--G); }
    @keyframes rpspin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
    .refresh-overlay { position:fixed; inset:0; background:rgba(0,0,0,.72); display:none; flex-direction:column; justify-content:center; align-items:center; z-index:4000; backdrop-filter:blur(6px); }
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
    .confirm-overlay { position:fixed; inset:0; background:rgba(0,0,0,.75); display:none; justify-content:center; align-items:center; z-index:3000; backdrop-filter:blur(10px); }
    .confirm-overlay.active { display:flex; }
    .confirm-box { background:var(--modal-bg); border:1px solid var(--card-border); border-radius:20px; width:360px; padding:0; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,.5); animation:modalPop .3s cubic-bezier(.34,1.56,.64,1); text-align:center; }
    .confirm-box-icon-zone { padding:32px 24px 18px; background:linear-gradient(160deg,rgba(22,130,23,.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.danger-zone { background:linear-gradient(160deg,rgba(255,62,62,.08) 0%,transparent 60%); }
    .confirm-box-icon-zone.yellow-zone { background:linear-gradient(160deg,rgba(241,196,15,.08) 0%,transparent 60%); }
    .confirm-icon-ring { width:64px; height:64px; border-radius:50%; margin:0 auto 16px; display:flex; align-items:center; justify-content:center; font-size:28px; }
    .confirm-icon-ring.green  { background:rgba(22,130,23,.15);  border:2px solid rgba(22,130,23,.35);  color:var(--xbox-green); }
    .confirm-icon-ring.red    { background:rgba(255,62,62,.12);  border:2px solid rgba(255,62,62,.3);   color:var(--danger); }
    .confirm-icon-ring.yellow { background:rgba(241,196,15,.12); border:2px solid rgba(241,196,15,.3); color:var(--Y); }
    .confirm-box h4 { font-size:17px; font-weight:700; color:var(--text-main); margin-bottom:8px; }
    .confirm-box p  { font-size:13px; color:var(--text-dim); line-height:1.55; padding:0 4px; }
    .confirm-btn-group { display:flex; gap:10px; padding:16px 24px 22px; }
    .confirm-btn { flex:1; padding:11px; border-radius:10px; border:none; cursor:pointer; font-weight:600; font-size:13px; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:6px; }
    .btn-yes    { background:var(--xbox-green); color:white; }
    .btn-yes:hover    { filter:brightness(1.15); box-shadow:0 4px 14px rgba(22,130,23,.4); }
    .btn-no     { background:var(--card-bg); color:var(--text-dim); border:1px solid var(--card-border) !important; }
    .btn-no:hover     { background:var(--surface-2); color:var(--text-main); }
    .btn-danger { background:var(--danger); color:white; }
    .btn-danger:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(255,62,62,.4); }

    /* Profile modal */
    .modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.75); display:none; justify-content:center; align-items:center; z-index:2000; backdrop-filter:blur(8px); }
    .modal-overlay.active { display:flex; }
    .modal-close { display:none; }
    .profile-modal { background:var(--modal-bg); width:340px; border-radius:24px; border:1px solid var(--card-border); overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,.5); animation:modalPop .3s cubic-bezier(.34,1.56,.64,1); }
    .profile-modal-banner { height:80px; background:linear-gradient(135deg,#0d4f0e 0%,#168217 50%,#1fa820 100%); }
    .profile-modal-body { padding:0 26px 24px; text-align:center; }
    .profile-large-avatar { width:84px; height:84px; border-radius:50%; border:4px solid var(--modal-bg); overflow:hidden; position:relative; cursor:pointer; margin:-42px auto 12px; box-shadow:0 6px 20px rgba(0,0,0,.3); }
    .profile-large-avatar img { width:100%; height:100%; object-fit:cover; }
    .avatar-hint { position:absolute; bottom:0; width:100%; background:rgba(0,0,0,.65); font-size:9px; color:#fff; padding:4px 0; opacity:0; transition:opacity .2s; text-align:center; letter-spacing:.5px; }
    .profile-large-avatar:hover .avatar-hint { opacity:1; }
    .profile-large-avatar:hover { box-shadow:0 6px 20px rgba(22,130,23,.4); }
    .profile-modal-body h2 { font-size:17px; font-weight:700; margin-bottom:4px; color:var(--text-main); }
    .profile-role-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 12px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:.8px; text-transform:uppercase; margin-bottom:18px; background:rgba(22,130,23,.12); color:var(--xbox-green); border:1px solid rgba(22,130,23,.25); }
    .profile-modal-close-btn { width:100%; padding:10px; border-radius:10px; border:1px solid var(--card-border); background:var(--card-bg); color:var(--text-dim); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; }
    .profile-modal-close-btn:hover { background:var(--surface-2); color:var(--text-main); }

    /* ── MAIN CONTENT ── */
    .container { padding:28px 60px 60px; }
    /* ── FONT SIZE SCALING ── */
    .container { transition: zoom 0.15s ease; }
    html.fs-n2 .container { zoom: 0.82; }
    html.fs-n1 .container { zoom: 0.91; }
    html.fs-1  .container { zoom: 1.08; }
    html.fs-2  .container { zoom: 1.15; }
    html.fs-3  .container { zoom: 1.22; }
    html.fs-4  .container { zoom: 1.30; }
    .nav-sidebar, .topbar, .dropdown { zoom: 1 !important; }

    /* Page header */
    .page-header { display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px; }
    .page-header h1 { font-size:30px; font-weight:700; letter-spacing:-.5px; color:var(--tx); }
    .page-header p { font-size:13px; color:var(--tx2); margin-top:4px; }
    .header-actions { display:flex; gap:10px; align-items:center; }

    /* Date filter bar */
    .date-filter-bar { display:flex; align-items:center; gap:10px; margin-bottom:24px; flex-wrap:wrap; }
    .filter-pill { padding:9px 20px; border-radius:30px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); text-decoration:none; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.8px; transition:.25s; white-space:nowrap; }
    .filter-pill:hover { border-color:rgba(22,130,23,.4); color:var(--text-main); }
    .filter-pill.active { background:var(--xbox-green); color:white; border-color:var(--xbox-green); box-shadow:0 4px 15px rgba(22,130,23,.3); }
    .filter-divider { width:1px; height:26px; background:var(--card-border); }
    .custom-range { display:flex; align-items:center; gap:8px; }
    .date-input { padding:8px 12px; background:var(--input-bg); border:1px solid var(--input-border); color:var(--text-main); border-radius:8px; font-size:12px; font-family:'Poppins',sans-serif; outline:none; }
    .date-input:focus { border-color:var(--xbox-green); }
    .apply-btn { padding:8px 16px; background:var(--xbox-green); color:white; border:none; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; gap:5px; }
    .apply-btn:hover { filter:brightness(1.1); }

    /* Action buttons */
    .btn-export { display:flex; align-items:center; gap:7px; padding:10px 18px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); border-radius:9px; font-size:13px; font-weight:600; text-decoration:none; font-family:'Poppins',sans-serif; white-space:nowrap; }
    .btn-export:hover { border-color:var(--xbox-green); color:var(--xbox-green); }
    .btn-clear { display:flex; align-items:center; gap:7px; padding:10px 18px; background:rgba(255,62,62,.1); border:1px solid rgba(255,62,62,.25); color:var(--danger); border-radius:9px; font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; white-space:nowrap; }
    .btn-clear:hover { background:rgba(255,62,62,.18); border-color:rgba(255,62,62,.45); }

    /* Stats grid */
    .stats-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:26px; }
    .stat-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:18px; padding:22px 24px; animation:fadeInUp .4s ease backwards; }
    .stat-card:hover { border-color:rgba(22,130,23,.3); transform:translateY(-3px); box-shadow:0 8px 24px rgba(0,0,0,.2); }
    .stat-card-label { font-size:11px; color:var(--text-dim); text-transform:uppercase; letter-spacing:1.4px; font-weight:600; margin-bottom:10px; display:flex; justify-content:space-between; align-items:center; }
    .stat-card-label span { font-size:10px; }
    .stat-card-value { font-size:30px; font-weight:700; color:var(--text-main); line-height:1; margin-bottom:8px; display:flex; align-items:center; gap:8px; }
    .stat-card-value .currency { font-size:20px; color:var(--xbox-glow); }
    .stat-card-desc { font-size:12px; color:var(--text-dim); line-height:1.5; }
    .goal-bar { height:5px; background:rgba(255,255,255,.06); border-radius:10px; overflow:hidden; margin-top:12px; }
    .goal-fill { height:100%; background:linear-gradient(90deg,var(--xbox-green),var(--xbox-glow)); transition:width 1.5s ease-in-out; }

    /* Main grid */
    .main-grid { display:grid; grid-template-columns:1fr 340px; gap:22px; min-width:0; }

    /* Transaction panel */
    .glass-panel { background:var(--card-bg); border:1px solid var(--card-border); border-radius:20px; padding:26px; animation:fadeInUp .5s ease backwards; min-width:0; overflow:hidden; }
    .panel-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px; }
    .panel-title { font-size:13px; font-weight:700; color:var(--xbox-green); text-transform:uppercase; letter-spacing:1px; display:flex; align-items:center; gap:8px; }

    /* Search within transactions */
    .txn-search-wrap { position:relative; }
    .txn-search { padding:8px 14px 8px 34px; background:var(--input-bg); border:1px solid var(--input-border); color:var(--text-main); border-radius:8px; font-size:12px; font-family:'Poppins',sans-serif; outline:none; width:180px; }
    .txn-search:focus { border-color:var(--xbox-green); }
    .txn-search-icon { position:absolute; left:10px; top:50%; transform:translateY(-50%); color:var(--text-dim); font-size:14px; }

    /* Cashier filter chip */
    .cashier-chips { display:flex; gap:6px; flex-wrap:nowrap; margin-bottom:14px; width:100%; overflow-x:auto; overflow-y:hidden; padding-bottom:4px; scrollbar-width:thin; scrollbar-color:rgba(255,255,255,.1) transparent; }
    .cashier-chips::-webkit-scrollbar { height:3px; }
    .cashier-chips::-webkit-scrollbar-thumb { background:rgba(255,255,255,.12); border-radius:4px; }
    .cashier-chips::-webkit-scrollbar-track { background:transparent; }
    .cashier-chip { padding:4px 12px; border-radius:20px; font-size:11px; font-weight:600; cursor:pointer; border:1px solid var(--card-border); color:var(--text-dim); background:var(--card-bg); white-space:nowrap; flex-shrink:0; }
    .cashier-chip.active { background:rgba(22,130,23,.15); color:var(--xbox-green); border-color:rgba(22,130,23,.35); }

    /* Transaction table — hide old, replaced by feed cards */
    .txn-table { display:none; }

    /* ── TRANSACTION FEED CARDS ── */
    .txn-feed { display:flex; flex-direction:column; gap:0; }
    .txn-card {
      display:flex; align-items:flex-start; gap:14px;
      padding:14px 16px; border-radius:12px;
      border-bottom:1px solid var(--card-border);
      cursor:pointer; transition:background .15s, border-color .15s;
      position:relative;
    }
    .txn-card:last-child { border-bottom:none; }
    .txn-card:hover { background:rgba(22,130,23,.05); border-color:transparent; }
    .txn-card:hover .txn-card-arrow { opacity:1; transform:translateX(0); }

    /* Left: order icon */
    .txn-card-icon {
      width:40px; height:40px; border-radius:11px; flex-shrink:0;
      display:flex; align-items:center; justify-content:center;
      font-size:18px; margin-top:1px;
    }
    .txn-icon-member { background:rgba(22,130,23,.14); color:var(--G); border:1px solid rgba(22,130,23,.25); }
    .txn-icon-walkin  { background:rgba(255,255,255,.06); color:var(--tx2); border:1px solid var(--bd); }
    body.light-mode .txn-icon-walkin { background:rgba(0,0,0,.04); }

    /* Middle: customer + items */
    .txn-card-body { flex:1; min-width:0; }
    .txn-card-top { display:flex; align-items:center; gap:8px; margin-bottom:6px; }
    .txn-card-name { font-size:14px; font-weight:700; color:var(--tx); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:200px; }
    .txn-card-time { font-size:11px; color:var(--tx3); white-space:nowrap; margin-left:auto; }
    .txn-card-cashier { font-size:11px; color:var(--tx2); margin-bottom:6px; }

    /* Item chips */
    .txn-item-chips { display:flex; flex-wrap:wrap; gap:5px; }
    .txn-chip {
      display:inline-flex; align-items:center; gap:4px;
      padding:3px 9px; border-radius:20px; font-size:11px; font-weight:600;
      background:var(--card); border:1px solid var(--bd); color:var(--tx2);
      white-space:nowrap;
    }
    .txn-chip-more {
      background:var(--GL); border-color:var(--GB); color:var(--G);
    }

    /* Right: amount */
    .txn-card-right { text-align:right; flex-shrink:0; }
    .txn-card-amount { font-size:15px; font-weight:700; color:var(--tx); white-space:nowrap; }
    .txn-card-status { font-size:10px; color:var(--G); font-weight:700; display:flex; align-items:center; gap:3px; justify-content:flex-end; margin-top:3px; }
    .txn-card-arrow { font-size:16px; color:var(--tx3); margin-left:6px; margin-top:12px; opacity:0; transform:translateX(-4px); transition:.15s; flex-shrink:0; }

    /* ── TRANSACTION DETAIL MODAL ── */
    .txn-modal-overlay {
      position:fixed; inset:0; background:rgba(0,0,0,.65);
      backdrop-filter:blur(6px); z-index:9000;
      display:flex; align-items:center; justify-content:center;
      opacity:0; pointer-events:none; transition:opacity .2s;
    }
    .txn-modal-overlay.open { opacity:1; pointer-events:all; }
    .txn-modal {
      background:var(--sf); border:1px solid var(--bd); border-radius:20px;
      width:min(560px,95vw); max-height:90vh; overflow:hidden;
      display:flex; flex-direction:column;
      transform:scale(.95) translateY(16px); transition:transform .2s;
      box-shadow:0 20px 60px rgba(0,0,0,.5);
    }
    .txn-modal-overlay.open .txn-modal { transform:scale(1) translateY(0); }

    .txn-modal-header {
      padding:22px 24px 18px;
      border-bottom:1px solid var(--bd);
      display:flex; align-items:flex-start; justify-content:space-between; gap:12px;
    }
    .txn-modal-id { font-size:11px; font-weight:700; color:var(--G); text-transform:uppercase; letter-spacing:1px; margin-bottom:4px; }
    .txn-modal-title { font-size:20px; font-weight:700; color:var(--tx); display:flex; align-items:center; gap:10px; }
    .txn-modal-close {
      width:32px; height:32px; border-radius:8px; border:1px solid var(--bd);
      background:none; color:var(--tx2); font-size:18px; cursor:pointer;
      display:flex; align-items:center; justify-content:center; flex-shrink:0;
      transition:.15s;
    }
    .txn-modal-close:hover { background:var(--DL); border-color:var(--D); color:var(--D); }

    .txn-modal-meta {
      display:grid; grid-template-columns:1fr 1fr 1fr; gap:0;
      border-bottom:1px solid var(--bd);
    }
    .txn-meta-item {
      padding:14px 20px; border-right:1px solid var(--bd);
    }
    .txn-meta-item:last-child { border-right:none; }
    .txn-meta-label { font-size:10px; font-weight:700; color:var(--tx3); text-transform:uppercase; letter-spacing:.8px; margin-bottom:4px; }
    .txn-meta-val { font-size:14px; font-weight:700; color:var(--tx); }
    .txn-meta-sub { font-size:11px; color:var(--tx2); margin-top:1px; }

    .txn-modal-body { padding:20px 24px; overflow-y:auto; flex:1; }
    .txn-items-title { font-size:11px; font-weight:700; color:var(--tx3); text-transform:uppercase; letter-spacing:.8px; margin-bottom:12px; }
    .txn-item-row {
      display:flex; align-items:center; gap:12px;
      padding:12px 14px; border-radius:10px; margin-bottom:8px;
      background:var(--card); border:1px solid var(--bd);
    }
    .txn-item-row:last-child { margin-bottom:0; }
    .txn-item-icon {
      width:36px; height:36px; border-radius:9px; flex-shrink:0;
      background:var(--GL); border:1px solid var(--GB);
      display:flex; align-items:center; justify-content:center;
      font-size:16px; color:var(--G);
    }
    .txn-item-name { flex:1; font-size:14px; font-weight:600; color:var(--tx); }
    .txn-item-qty { font-size:12px; color:var(--tx2); margin-top:2px; }
    .txn-item-price { text-align:right; }
    .txn-item-unit { font-size:11px; color:var(--tx2); }
    .txn-item-subtotal { font-size:15px; font-weight:700; color:var(--tx); }

    .txn-modal-footer {
      padding:16px 24px 20px;
      border-top:1px solid var(--bd);
      display:flex; align-items:center; justify-content:space-between;
    }
    .txn-total-label { font-size:12px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.8px; }
    .txn-total-val { font-size:26px; font-weight:700; color:var(--G); }

    /* Clickable stat card hover */
    .stat-card[onclick]:hover { border-color:rgba(245,158,11,.4); box-shadow:0 0 0 3px rgba(245,158,11,.08); }

    /* ── LOW STOCK MODAL ── */
    .ls-modal-overlay {
      position:fixed; inset:0; background:rgba(0,0,0,.65);
      backdrop-filter:blur(6px); z-index:9100;
      display:flex; align-items:center; justify-content:center;
      opacity:0; pointer-events:none; transition:opacity .2s;
    }
    .ls-modal-overlay.open { opacity:1; pointer-events:all; }
    .ls-modal {
      background:var(--sf); border:1px solid var(--bd); border-radius:20px;
      width:min(520px,95vw); max-height:85vh; overflow:hidden;
      display:flex; flex-direction:column;
      transform:scale(.95) translateY(16px); transition:transform .2s;
      box-shadow:0 20px 60px rgba(0,0,0,.5);
    }
    .ls-modal-overlay.open .ls-modal { transform:scale(1) translateY(0); }
    .ls-modal-header {
      padding:20px 24px 16px; border-bottom:1px solid var(--bd);
      display:flex; align-items:center; justify-content:space-between;
    }
    .ls-modal-title { font-size:17px; font-weight:700; color:var(--tx); display:flex; align-items:center; gap:10px; }
    .ls-modal-title i { font-size:22px; color:var(--Y); }
    .ls-modal-sub { font-size:12px; color:var(--tx2); margin-top:3px; }
    .ls-modal-body { overflow-y:auto; flex:1; padding:16px 20px; display:flex; flex-direction:column; gap:8px; }
    .ls-item {
      display:flex; align-items:center; gap:14px;
      padding:12px 16px; border-radius:12px;
      background:var(--card); border:1px solid var(--bd);
      cursor:pointer; transition:.15s; text-decoration:none;
    }
    .ls-item:hover { background:var(--YL); border-color:var(--YB); transform:translateX(3px); }
    .ls-item:hover .ls-arrow { opacity:1; transform:translateX(0); }
    .ls-item-icon {
      width:38px; height:38px; border-radius:10px; flex-shrink:0;
      display:flex; align-items:center; justify-content:center; font-size:18px;
    }
    .ls-icon-out  { background:var(--DL); border:1px solid var(--DB); color:var(--D); }
    .ls-icon-low  { background:var(--YL); border:1px solid var(--YB); color:var(--Y); }
    .ls-item-body { flex:1; min-width:0; }
    .ls-item-name { font-size:14px; font-weight:700; color:var(--tx); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ls-item-meta { font-size:11px; color:var(--tx2); margin-top:2px; }
    .ls-item-stock {
      font-size:13px; font-weight:700; white-space:nowrap; text-align:right;
    }
    .ls-stock-out  { color:var(--D); }
    .ls-stock-low  { color:var(--Y); }
    .ls-arrow { font-size:18px; color:var(--tx3); opacity:0; transform:translateX(-4px); transition:.15s; flex-shrink:0; }
    .ls-restock-hint { font-size:10px; color:var(--tx3); text-align:right; margin-top:1px; }
    .ls-modal-footer { padding:14px 24px; border-top:1px solid var(--bd); }
    .ls-footer-note { font-size:11px; color:var(--tx3); display:flex; align-items:center; gap:6px; }

    /* Pagination */
    .pagination-wrap { display:flex; justify-content:space-between; align-items:center; margin-top:16px; padding-top:14px; border-top:1px solid var(--card-border); }
    .pagination-info { font-size:12px; color:var(--text-dim); }
    .pagination-controls { display:flex; align-items:center; gap:6px; }
    .page-btn { background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-main); padding:6px 10px; border-radius:6px; cursor:pointer; font-size:13px; }
    .page-btn:hover:not(:disabled) { border-color:var(--xbox-green); color:var(--xbox-green); }
    .page-btn:disabled { opacity:.3; cursor:not-allowed; }
    .page-info { font-size:12px; color:var(--text-dim); }

    /* Sidebar panels */
    .sidebar-col { display:flex; flex-direction:column; gap:18px; }
    .side-panel { background:var(--card-bg); border:1px solid var(--card-border); border-radius:20px; padding:22px; animation:fadeInUp .6s ease backwards; }
    .side-panel-title { font-size:12px; font-weight:700; color:var(--xbox-green); text-transform:uppercase; letter-spacing:1px; display:flex; align-items:center; gap:7px; margin-bottom:16px; }

    /* Product rank */
    .product-rank { display:flex; align-items:center; gap:12px; padding:11px 12px; border-radius:12px; background:rgba(255,255,255,.03); margin-bottom:8px; transition:.25s; border:1px solid transparent; }
    .product-rank:last-child { margin-bottom:0; }
    .product-rank:hover { background:rgba(22,130,23,.1); border-color:rgba(22,130,23,.25); transform:translateX(4px); }
    .rank-num { width:28px; height:28px; display:flex; align-items:center; justify-content:center; background:var(--xbox-green); border-radius:8px; font-weight:700; font-size:12px; color:white; flex-shrink:0; }
    .rank-num.gold   { background:linear-gradient(135deg,var(--Y),#e67e22); }
    .rank-num.silver { background:linear-gradient(135deg,#bdc3c7,#95a5a6); }
    .rank-num.bronze { background:linear-gradient(135deg,#cd7f32,#a0522d); }
    .rank-info { flex:1; min-width:0; }
    .rank-name { font-size:13px; font-weight:600; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .rank-qty  { font-size:11px; color:var(--text-dim); margin-top:2px; }
    .rank-earned { font-size:14px; font-weight:700; color:var(--xbox-glow); white-space:nowrap; }

    /* Cashier leaderboard */
    .cashier-row { display:flex; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid var(--card-border); }
    .cashier-row:last-child { border-bottom:none; padding-bottom:0; }
    .cashier-avatar { width:34px; height:34px; border-radius:9px; background:rgba(22,130,23,.15); border:1px solid rgba(22,130,23,.25); display:flex; align-items:center; justify-content:center; font-size:13px; font-weight:700; color:var(--xbox-green); flex-shrink:0; }
    .cashier-info { flex:1; min-width:0; }
    .cashier-name { font-size:13px; font-weight:700; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cashier-txns { font-size:11px; color:var(--text-dim); margin-top:1px; }
    .cashier-total { font-size:14px; font-weight:700; color:var(--xbox-glow); white-space:nowrap; }

    /* No data */
    .no-data { text-align:center; padding:40px 20px; color:var(--text-dim); }
    .no-data i { font-size:40px; display:block; margin-bottom:10px; color:rgba(22,130,23,.2); }

    /* Toast */
    .toast-container { position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:99999; pointer-events:none; }
    .toast { padding:11px 28px; border-radius:50px; color:white; font-weight:600; font-size:13px; display:flex; align-items:center; gap:8px; margin-bottom:8px; animation:slideDown .4s forwards; font-family:'Poppins',sans-serif; }
    .toast.success { background:var(--xbox-green); box-shadow:0 5px 15px rgba(22,130,23,.4); }
    .toast.error   { background:var(--danger);     box-shadow:0 5px 15px rgba(255,62,62,.4); }
    @keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }

    ::-webkit-scrollbar { width:6px; }
    ::-webkit-scrollbar-track { background:transparent; }
    ::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:10px; }
    ::-webkit-scrollbar-thumb:hover { background:var(--xbox-green); }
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

<!-- Clear sales confirm -->
<div id="clearSalesModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone danger-zone">
      <div class="confirm-icon-ring red"><i class='bx bx-trash-alt'></i></div>
      <h4>Clear Sales Data?</h4>
      <p>This will permanently delete all sales records for <strong style="color:var(--text-main);" id="clearPeriodLabel"><?php echo $label; ?></strong>. This cannot be undone.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no" onclick="document.getElementById('clearSalesModal').classList.remove('active')"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-danger" id="confirmClearBtn" onclick="executeClear()"><i class='bx bx-trash'></i> Clear Period</button>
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
      <span class="slbl">Reports · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Search -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="reportSearch" placeholder="Search transactions..." oninput="filterTable()">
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

  <!-- Page header -->
  <div class="page-header">
    <div>
      <h1>Sales Reports</h1>
      <p>Viewing data for: <strong style="color:var(--xbox-green);"><?php echo $label; ?></strong></p>
    </div>
    <div class="header-actions">
      <a href="?range=<?php echo $filter; ?><?php echo $customFrom?'&from='.$customFrom.'&to='.$customTo:''; ?>&export=csv" class="btn-export">
        <i class='bx bx-download'></i> Export CSV
      </a>
      <button class="btn-clear" onclick="document.getElementById('clearSalesModal').classList.add('active')">
        <i class='bx bx-trash-alt'></i> Clear Period
      </button>
    </div>
  </div>

  <!-- Date filter bar -->
  <div class="date-filter-bar">
    <a href="?range=today"   class="filter-pill <?php echo $filter==='today'?'active':''; ?>">Today</a>
    <a href="?range=weekly"  class="filter-pill <?php echo $filter==='weekly'?'active':''; ?>">Last 7 Days</a>
    <a href="?range=monthly" class="filter-pill <?php echo $filter==='monthly'?'active':''; ?>">Last 30 Days</a>
    <a href="?range=yearly"  class="filter-pill <?php echo $filter==='yearly'?'active':''; ?>">This Year</a>
    <div class="filter-divider"></div>
    <div class="custom-range">
      <input type="date" class="date-input" id="fromDate" value="<?php echo htmlspecialchars($customFrom); ?>" placeholder="From">
      <span style="font-size:11px;color:var(--text-dim);">to</span>
      <input type="date" class="date-input" id="toDate" value="<?php echo htmlspecialchars($customTo); ?>" placeholder="To">
      <button class="apply-btn" onclick="applyCustomRange()"><i class='bx bx-check'></i> Apply</button>
    </div>
  </div>

  <!-- Stats grid -->
  <div class="stats-grid">
    <div class="stat-card" style="animation-delay:.05s">
      <div class="stat-card-label">Gross Revenue <span style="color:var(--xbox-glow);"><?php echo round($goalPercent); ?>% OF GOAL</span></div>
      <div class="stat-card-value"><span class="currency">₱</span><?php echo number_format($rev,2); ?></div>
      <div class="stat-card-desc">Target: ₱<?php echo number_format($dailyGoal); ?></div>
      <div class="goal-bar"><div class="goal-fill" style="width:<?php echo $goalPercent; ?>%"></div></div>
    </div>
    <div class="stat-card" style="animation-delay:.1s">
      <div class="stat-card-label">Est. Net Profit</div>
      <div class="stat-card-value" style="color:#3498db;"><span style="font-size:18px;">₱</span><?php echo number_format($prof,2); ?></div>
      <div class="stat-card-desc">Margin: <?php echo $rev>0?round(($prof/$rev)*100,1):0; ?>% after item costs</div>
    </div>
    <div class="stat-card" style="animation-delay:.15s">
      <div class="stat-card-label">Total Orders</div>
      <div class="stat-card-value"><i class='bx bx-shopping-bag' style="font-size:22px;color:var(--gold);"></i><?php echo $ordCount; ?></div>
      <div class="stat-card-desc">Avg. ₱<?php echo number_format($avgOrder,2); ?> per transaction</div>
    </div>
    <div class="stat-card" style="animation-delay:.2s;cursor:pointer;" onclick="openLowStockModal()">
      <div class="stat-card-label">Low Stock Items <span style="font-size:10px;color:var(--tx3);font-weight:500;text-transform:none;letter-spacing:0;">click to view</span></div>
      <div class="stat-card-value"><i class='bx bx-package' style="font-size:22px;color:var(--xbox-glow);"></i><?php echo $lowStockCount; ?></div>
      <div class="stat-card-desc">Products below safety threshold</div>
    </div>
  </div>

  <!-- Main grid: transaction table + sidebar -->
  <div class="main-grid">

    <!-- Transaction feed panel -->
    <div class="glass-panel">
      <div class="panel-header">
        <div class="panel-title"><i class='bx bx-history'></i> Transaction Feed</div>
        <div class="txn-search-wrap">
          <i class='bx bx-search txn-search-icon'></i>
          <input type="text" class="txn-search" id="txnSearch" placeholder="Filter transactions..." oninput="filterTable()">
        </div>
      </div>

      <!-- Cashier filter chips -->
      <?php
        $allCashiers = array_values(array_unique(array_column($salesRows,'cashier')));
        sort($allCashiers);
      ?>
      <?php if(count($allCashiers) > 1): ?>
      <div class="cashier-chips" id="cashierChips">
        <div class="cashier-chip active" data-cashier="" onclick="setCashierFilter('',this)">All</div>
        <?php foreach($allCashiers as $c): ?>
          <div class="cashier-chip" data-cashier="<?php echo htmlspecialchars($c); ?>" onclick="setCashierFilter('<?php echo htmlspecialchars($c); ?>',this)"><?php echo htmlspecialchars($c); ?></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Hidden table kept for JS filter compatibility -->
      <table class="txn-table" style="display:none;"><tbody id="txnTbody"></tbody></table>

      <!-- Transaction Feed Cards -->
      <div class="txn-feed" id="txnFeed">
        <?php foreach($salesRows as $row):
          $isMember = !empty($row['customer_name']);
          $customerDisplay = $isMember ? htmlspecialchars($row['customer_name']) : 'Walk-in Customer';
          $items = [];
          if (!empty($row['item_details'])) {
            foreach(explode(';;;', $row['item_details']) as $it) {
              $parts = explode('|||', $it);
              if(count($parts)===3) $items[] = ['name'=>$parts[0],'qty'=>(int)$parts[1],'price'=>(float)$parts[2]];
            }
          }
          $itemJson  = htmlspecialchars(json_encode($items), ENT_QUOTES);
          $itemSearch = strtolower(implode(' ', array_column($items,'name')));
          $CHIPS_SHOW = 3;
          $extraCount = max(0, count($items) - $CHIPS_SHOW);
        ?>
        <div class="txn-card"
          data-customer="<?php echo strtolower(htmlspecialchars($row['customer_name']??'walk-in')); ?>"
          data-cashier="<?php echo strtolower(htmlspecialchars($row['cashier'])); ?>"
          data-items="<?php echo $itemSearch; ?>"
          data-amount="<?php echo $row['total_amount']; ?>"
          onclick="openTxnModal(this)">

          <!-- encode modal data safely in data attributes -->
          <script type="application/json" class="txn-data"><?php echo json_encode([
            'id'       => $row['sale_id'],
            'customer' => $customerDisplay,
            'isMember' => $isMember,
            'cashier'  => htmlspecialchars($row['cashier']),
            'amount'   => (float)$row['total_amount'],
            'date'     => date('F j, Y', strtotime($row['created_at'])),
            'time'     => date('g:i A', strtotime($row['created_at'])),
            'payment'  => 'Cash',
            'items'    => $items,
          ]); ?></script>

          <div class="txn-card-icon <?php echo $isMember?'txn-icon-member':'txn-icon-walkin'; ?>">
            <i class='bx <?php echo $isMember?'bxs-user-circle':'bx-user'; ?>'></i>
          </div>

          <div class="txn-card-body">
            <div class="txn-card-top">
              <div class="txn-card-name"><?php echo $customerDisplay; ?></div>
              <?php if($isMember): ?>
              <span style="font-size:10px;font-weight:700;padding:2px 7px;border-radius:4px;background:var(--GL);color:var(--G);border:1px solid var(--GB);margin-left:4px;">MEMBER</span>
              <?php endif; ?>
              <div class="txn-card-time"><?php echo date('g:i A', strtotime($row['created_at'])); ?> &middot; <?php echo date('M j', strtotime($row['created_at'])); ?></div>
            </div>
            <div class="txn-card-cashier"><i class='bx bx-user-pin' style="font-size:12px;margin-right:3px;"></i><?php echo htmlspecialchars($row['cashier']); ?> &middot; <?php echo count($items); ?> item<?php echo count($items)!==1?'s':''; ?></div>
            <div class="txn-item-chips">
              <?php foreach(array_slice($items,0,$CHIPS_SHOW) as $it): ?>
              <span class="txn-chip"><i class='bx bx-package' style="font-size:10px;"></i><?php echo htmlspecialchars($it['name']); ?> &times;<?php echo $it['qty']; ?></span>
              <?php endforeach; ?>
              <?php if($extraCount > 0): ?>
              <span class="txn-chip txn-chip-more">+<?php echo $extraCount; ?> more</span>
              <?php endif; ?>
            </div>
          </div>

          <div class="txn-card-right">
            <div class="txn-card-amount">&#8369;<?php echo number_format($row['total_amount'],2); ?></div>
            <div class="txn-card-status"><i class='bx bxs-check-circle'></i> Completed</div>
          </div>
          <i class='bx bx-chevron-right txn-card-arrow'></i>
        </div>
        <?php endforeach; ?>
        <?php if(empty($salesRows)): ?>
        <div style="text-align:center;padding:40px;color:var(--tx2);font-size:13px;">
          <i class='bx bx-receipt' style="font-size:36px;display:block;margin-bottom:10px;color:var(--G);opacity:.4;"></i>
          No transactions for this period.
        </div>
        <?php endif; ?>
      </div>

      <!-- Pagination -->
      <div class="pagination-wrap">
        <span class="pagination-info" id="txnInfo"></span>
        <div class="pagination-controls" id="txnPagination"></div>
      </div>
    </div>

    <!-- Sidebar column -->
    <div class="sidebar-col">

      <!-- Top products -->
      <div class="side-panel">
        <div class="side-panel-title"><i class='bx bx-crown'></i> Top Products</div>
        <?php
          $rank = 1;
          $rankClasses = ['gold','silver','bronze','',''];
          $topProductsArr = [];
          while($tp = $topProducts->fetch_assoc()) { $topProductsArr[] = $tp; }
        ?>
        <?php if(empty($topProductsArr)): ?>
          <div class="no-data"><i class='bx bx-package'></i><p style="font-size:13px;">No sales yet</p></div>
        <?php else: ?>
          <?php foreach($topProductsArr as $i => $tp): ?>
          <div class="product-rank">
            <div class="rank-num <?php echo $rankClasses[$i]??''; ?>"><?php echo $i+1; ?></div>
            <div class="rank-info">
              <div class="rank-name"><?php echo htmlspecialchars($tp['name']); ?></div>
              <div class="rank-qty"><?php echo $tp['total_qty']; ?> units sold</div>
            </div>
            <div class="rank-earned">₱<?php echo number_format($tp['total_earned'],0); ?></div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- Top cashiers -->
      <div class="side-panel">
        <div class="side-panel-title"><i class='bx bx-user-check'></i> Top Cashiers</div>
        <?php
          $cashierRows = [];
          while ($cr = $topCashiers->fetch_assoc()) { $cashierRows[] = $cr; }
        ?>
        <?php if(empty($cashierRows)): ?>
          <div class="no-data"><i class='bx bx-user'></i><p style="font-size:13px;">No cashier data</p></div>
        <?php else: ?>
          <?php foreach($cashierRows as $cr):
            $initials = implode('', array_map(fn($w)=>$w[0]??'', array_slice(explode(' ',$cr['full_name']),0,2)));
          ?>
          <div class="cashier-row">
            <div class="cashier-avatar"><?php echo strtoupper($initials); ?></div>
            <div class="cashier-info">
              <div class="cashier-name"><?php echo htmlspecialchars($cr['full_name']); ?></div>
              <div class="cashier-txns"><?php echo $cr['txn_count']; ?> transactions</div>
            </div>
            <div class="cashier-total">₱<?php echo number_format($cr['total_sales'],0); ?></div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<!-- Transaction Detail Modal -->
<div class="txn-modal-overlay" id="txnModalOverlay" onclick="if(event.target===this)closeTxnModal()">
  <div class="txn-modal">
    <div class="txn-modal-header">
      <div>
        <div class="txn-modal-id" id="tmOrderId">ORDER #—</div>
        <div class="txn-modal-title">
          <div class="txn-card-icon" id="tmIcon" style="width:36px;height:36px;font-size:17px;border-radius:9px;flex-shrink:0;">
            <i class='bx bx-user' id="tmIconI"></i>
          </div>
          <span id="tmCustomer">—</span>
        </div>
      </div>
      <button class="txn-modal-close" onclick="closeTxnModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="txn-modal-meta" style="grid-template-columns:1fr 1fr;">
      <div class="txn-meta-item">
        <div class="txn-meta-label"><i class='bx bx-calendar' style="vertical-align:middle;margin-right:3px;"></i>Date</div>
        <div class="txn-meta-val" id="tmDate">—</div>
        <div class="txn-meta-sub" id="tmTime">—</div>
      </div>
      <div class="txn-meta-item" style="border-right:none;">
        <div class="txn-meta-label"><i class='bx bx-user-pin' style="vertical-align:middle;margin-right:3px;"></i>Cashier</div>
        <div class="txn-meta-val" id="tmCashier">—</div>
        <div class="txn-meta-sub" style="color:var(--G);font-size:11px;font-weight:700;margin-top:3px;"><i class='bx bxs-check-circle'></i> Completed</div>
      </div>
    </div>
    <div class="txn-modal-body">
      <div class="txn-items-title">Items Purchased</div>
      <div id="tmItemsList"></div>
    </div>
    <div class="txn-modal-footer">
      <div>
        <div class="txn-total-label">Total Paid</div>
        <div style="font-size:11px;color:var(--tx3);margin-top:2px;" id="tmItemCount"></div>
      </div>
      <div class="txn-total-val" id="tmTotal">₱0.00</div>
    </div>
  </div>
</div>

<!-- Low Stock Modal -->
<div class="ls-modal-overlay" id="lsModalOverlay" onclick="if(event.target===this)closeLowStockModal()">
  <div class="ls-modal">
    <div class="ls-modal-header">
      <div>
        <div class="ls-modal-title"><i class='bx bx-package'></i> Low Stock Items</div>
        <div class="ls-modal-sub"><?php echo $lowStockCount; ?> product<?php echo $lowStockCount!==1?'s':''; ?> below safety threshold &mdash; click any item to restock</div>
      </div>
      <button class="txn-modal-close" onclick="closeLowStockModal()"><i class='bx bx-x'></i></button>
    </div>
    <div class="ls-modal-body">
      <?php if(empty($lowStockItems)): ?>
      <div style="text-align:center;padding:30px;color:var(--tx2);font-size:13px;">
        <i class='bx bx-check-circle' style="font-size:36px;display:block;margin-bottom:10px;color:var(--G);"></i>
        All products are well-stocked!
      </div>
      <?php else: foreach($lowStockItems as $ls):
        $isOut = $ls['stock'] <= 0;
      ?>
      <a href="inventory.php?edit=<?php echo $ls['prod_id']; ?>" class="ls-item" title="Go to inventory to restock">
        <div class="ls-item-icon <?php echo $isOut?'ls-icon-out':'ls-icon-low'; ?>">
          <i class='bx <?php echo $isOut?'bx-error-circle':'bx-error'; ?>'></i>
        </div>
        <div class="ls-item-body">
          <div class="ls-item-name"><?php echo htmlspecialchars($ls['name']); ?></div>
          <div class="ls-item-meta"><?php echo htmlspecialchars($ls['cat_name']??'—'); ?> &middot; ₱<?php echo number_format($ls['price'],2); ?></div>
        </div>
        <div>
          <div class="ls-item-stock <?php echo $isOut?'ls-stock-out':'ls-stock-low'; ?>">
            <?php echo $isOut ? 'Out of stock' : $ls['stock'].' left'; ?>
          </div>
          <div class="ls-restock-hint">Tap to restock →</div>
        </div>
        <i class='bx bx-chevron-right ls-arrow'></i>
      </a>
      <?php endforeach; endif; ?>
    </div>
    <div class="ls-modal-footer">
      <div class="ls-footer-note">
        <i class='bx bx-info-circle' style="color:var(--G);font-size:14px;"></i>
        Clicking an item takes you directly to its inventory page to update stock.
      </div>
    </div>
  </div>
</div>

<script>
// ── FEED FILTER + PAGINATION ──
let allCards = [], filteredCards = [], currentPage = 1, perPage = 15;
let activeCashier = '';

function initTable() {
  allCards = Array.from(document.querySelectorAll('#txnFeed .txn-card')).map(el => ({
    el,
    customer: el.dataset.customer || '',
    cashier:  el.dataset.cashier  || '',
    items:    el.dataset.items    || '',
    amount:   el.dataset.amount   || '',
  }));
  filteredCards = [...allCards];
  renderFeed();
}

function getFiltered() {
  const q = ((document.getElementById('reportSearch')?.value || '') +
             (document.getElementById('txnSearch')?.value || '')).toLowerCase().trim();
  return allCards.filter(r => {
    const matchQ = !q || r.customer.includes(q) || r.cashier.includes(q) || r.items.includes(q);
    const matchC = !activeCashier || r.cashier === activeCashier.toLowerCase();
    return matchQ && matchC;
  });
}

function filterTable() { currentPage = 1; filteredCards = getFiltered(); renderFeed(); }

function setCashierFilter(name, el) {
  activeCashier = name;
  document.querySelectorAll('.cashier-chip').forEach(c => c.classList.remove('active'));
  el.classList.add('active');
  filterTable();
}

function renderFeed() {
  const feed  = document.getElementById('txnFeed');
  const total = filteredCards.length;
  const pages = Math.max(1, Math.ceil(total / perPage));
  if (currentPage > pages) currentPage = pages;
  const start = (currentPage - 1) * perPage;
  const page  = filteredCards.slice(start, start + perPage);

  // Show/hide cards
  allCards.forEach(r => r.el.style.display = 'none');
  if (page.length) {
    page.forEach(r => r.el.style.display = '');
  } else {
    // show empty state — only if not already there
    let empty = document.getElementById('feedEmpty');
    if (!empty) {
      empty = document.createElement('div');
      empty.id = 'feedEmpty';
      empty.style.cssText = 'text-align:center;padding:40px;color:var(--tx2);font-size:13px;';
      empty.innerHTML = "<i class='bx bx-receipt' style='font-size:36px;display:block;margin-bottom:10px;color:var(--G);opacity:.4;'></i>No transactions found.";
      feed.appendChild(empty);
    }
  }
  const empty = document.getElementById('feedEmpty');
  if (empty) empty.style.display = page.length ? 'none' : '';

  document.getElementById('txnInfo').innerText = total
    ? `Showing ${start+1}–${Math.min(start+perPage,total)} of ${total}`
    : 'No results';
  document.getElementById('txnPagination').innerHTML = `
    <button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button>
    <span class="page-info">Page ${currentPage} / ${pages}</span>
    <button class="page-btn" ${currentPage>=pages?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;
}

function changePage(s) { currentPage += s; renderFeed(); }

// ── TRANSACTION MODAL ──
function openTxnModal(cardEl) {
  const raw  = cardEl.querySelector('.txn-data');
  if (!raw) return;
  const d = JSON.parse(raw.textContent);

  document.getElementById('tmOrderId').textContent  = 'ORDER #' + d.id;
  document.getElementById('tmCustomer').textContent = d.customer;
  document.getElementById('tmDate').textContent     = d.date;
  document.getElementById('tmTime').textContent     = d.time;
  document.getElementById('tmCashier').textContent  = d.cashier;
  document.getElementById('tmTotal').textContent    = '₱' + parseFloat(d.amount).toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});
  document.getElementById('tmItemCount').textContent = d.items.length + ' item' + (d.items.length!==1?'s':'');

  const icon = document.getElementById('tmIcon');
  const iconI = document.getElementById('tmIconI');
  icon.className = 'txn-card-icon ' + (d.isMember ? 'txn-icon-member' : 'txn-icon-walkin');
  icon.style.cssText = 'width:36px;height:36px;font-size:17px;border-radius:9px;flex-shrink:0;';
  iconI.className = 'bx ' + (d.isMember ? 'bxs-user-circle' : 'bx-user');

  const list = document.getElementById('tmItemsList');
  list.innerHTML = d.items.map((it, i) => {
    const subtotal = (it.price * it.qty).toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});
    const unitFmt  = parseFloat(it.price).toLocaleString('en',{minimumFractionDigits:2,maximumFractionDigits:2});
    return `<div class="txn-item-row">
      <div class="txn-item-icon"><i class='bx bx-package'></i></div>
      <div style="flex:1;min-width:0;">
        <div class="txn-item-name">${it.name}</div>
        <div class="txn-item-qty">₱${unitFmt} × ${it.qty}</div>
      </div>
      <div class="txn-item-price">
        <div class="txn-item-subtotal">₱${subtotal}</div>
      </div>
    </div>`;
  }).join('');

  document.getElementById('txnModalOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeTxnModal() {
  document.getElementById('txnModalOverlay').classList.remove('open');
  document.body.style.overflow = '';
}

// ── LOW STOCK MODAL ──
function openLowStockModal() {
  document.getElementById('lsModalOverlay').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeLowStockModal() {
  document.getElementById('lsModalOverlay').classList.remove('open');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { closeTxnModal(); closeLowStockModal(); }
});

// ── CUSTOM DATE RANGE ──
function applyCustomRange() {
  const from = document.getElementById('fromDate').value;
  const to   = document.getElementById('toDate').value;
  if (!from || !to) { showToast('Please select both From and To dates.','error'); return; }
  if (from > to)    { showToast('From date must be before To date.','error'); return; }
  window.location.href = `?from=${from}&to=${to}`;
}

// ── CLEAR SALES ──
async function executeClear() {
  const btn = document.getElementById('confirmClearBtn');
  btn.disabled = true; btn.innerHTML = `<i class='bx bx-loader-alt bx-spin'></i> Clearing...`;
  try {
    const fd = new FormData(); fd.append('clear_sales','1');
    const r = await fetch(window.location.href, { method:'POST', body:fd });
    const d = await r.json();
    document.getElementById('clearSalesModal').classList.remove('active');
    if (d.success) {
      showToast('Sales data cleared successfully.','success');
      setTimeout(() => location.reload(), 1800);
    } else { showToast('Failed to clear data.','error'); }
  } catch(e) { showToast('Server error.','error'); }
  btn.disabled = false; btn.innerHTML = `<i class='bx bx-trash'></i> Clear Period`;
}

// ── SYSTEM ──
document.addEventListener('DOMContentLoaded', () => { initTable(); updateClock(); updateStatus(); });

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

function updateClock(){ const n=new Date(); document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock,1000);

if('getBattery'in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('battery-level').innerText=l+'%';document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':'bx bx-battery');};u();b.onlevelchange=u;b.onchargingchange=u;});}

const updateStatus=()=>{document.getElementById('wifi-icon').className=navigator.onLine?'bx bx-wifi online':'bx bx-wifi-off offline';};
window.addEventListener('online',updateStatus);window.addEventListener('offline',updateStatus);

function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');}
if(localStorage.getItem('theme')==='light'){document.body.classList.add('light-mode');const i=document.getElementById('themeIcon');if(i)i.className='bx bx-sun';}

function openProfileModal()  { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }

function toggleDropdown(id){document.querySelectorAll('.dropdown').forEach(d=>{if(d.id!==id)d.classList.remove('active');});document.getElementById(id).classList.toggle('active');}
document.addEventListener('click',function(e){if(!e.target.closest('.action-icons'))document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active'));});

function previewAndSubmit(){if(document.getElementById('profile_pix').files[0])document.getElementById('confirmUploadModal').classList.add('active');}
function executeUpload(){const f=document.getElementById('profile_pix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;};r.readAsDataURL(f);document.getElementById('confirmUploadModal').classList.remove('active');setTimeout(()=>document.getElementById('profileForm').submit(),600);}}
function cancelUpload(){document.getElementById('profile_pix').value='';document.getElementById('confirmUploadModal').classList.remove('active');}

function showToast(msg,type='success'){const tc=document.getElementById('toastContainer');const t=document.createElement('div');t.className='toast '+type;const icons={success:'bx-check-circle',error:'bx-error-circle'};t.innerHTML=`<i class='bx ${icons[type]||icons.success}'></i> ${msg}`;tc.appendChild(t);setTimeout(()=>t.remove(),3000);}

// ── FONT SIZE PREFERENCE ──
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
</script>
</body>
</html>