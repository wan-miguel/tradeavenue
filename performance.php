<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','supervisor'])) {
    header("Location: Login.php"); exit();
}

$displayName  = $_SESSION['full_name'];
$roleTitle    = "Admin";
$current_page = basename($_SERVER['PHP_SELF']);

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

// ═══════════════════════════════════════════════════════
// PERIOD FILTER
// ═══════════════════════════════════════════════════════
$period = isset($_GET['period']) ? $_GET['period'] : '30';
$periodDays = (int)$period;
if (!in_array($periodDays, [7, 30, 90, 365])) $periodDays = 30;
switch ($periodDays) {
    case 7:   $periodLabel = 'Last 7 Days';  break;
    case 30:  $periodLabel = 'Last 30 Days'; break;
    case 90:  $periodLabel = 'Last 90 Days'; break;
    case 365: $periodLabel = 'Last Year';    break;
    default:  $periodLabel = 'Last 30 Days'; break;
}

// Date range labels for each pill
function pillRange($days) {
    return date('M j', strtotime('-'.($days-1).' days')) . ' – ' . date('M j');
}
$pillRanges = [
    7   => pillRange(7),
    30  => pillRange(30),
    90  => pillRange(90),
    365 => date('M j, Y', strtotime('-364 days')) . ' – ' . date('M j, Y'),
];

// ═══════════════════════════════════════════════════════
// STAFF LIST — all users with role cashier or admin
// ═══════════════════════════════════════════════════════
$staffList = $conn->query("
    SELECT u.user_id, u.full_name, u.role, u.profile_image,
           u.created_at as joined,
           MAX(s.created_at) as last_active
    FROM users u
    LEFT JOIN sales s ON u.user_id = s.user_id
    GROUP BY u.user_id
    ORDER BY u.role ASC, u.full_name ASC
")->fetch_all(MYSQLI_ASSOC);

$totalStaff = count($staffList);

// ═══════════════════════════════════════════════════════
// PER-STAFF PERFORMANCE METRICS
// ═══════════════════════════════════════════════════════
$staffMetrics = [];
foreach ($staffList as $staff) {
    $uid = (int)$staff['user_id'];

    // Sales in period
    $sm = $conn->query("
        SELECT COUNT(s.sale_id) as txn_count,
               COALESCE(SUM(s.total_amount),0) as total_rev,
               COALESCE(AVG(s.total_amount),0) as avg_order,
               COALESCE(SUM(si.quantity),0) as items_sold
        FROM sales s
        LEFT JOIN sale_items si ON s.sale_id = si.sale_id
        WHERE s.user_id = {$uid}
        AND s.created_at >= DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
    ")->fetch_assoc();

    // Best selling hour (peak hour for this staff)
    $ph = $conn->query("
        SELECT HOUR(created_at) as hr, COUNT(*) as cnt
        FROM sales
        WHERE user_id = {$uid}
        AND created_at >= DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
        GROUP BY hr ORDER BY cnt DESC LIMIT 1
    ")->fetch_assoc();

    // Daily revenue trend (last 7 days regardless of period for sparkline)
    $trendRows = $conn->query("
        SELECT DATE(created_at) as d, SUM(total_amount) as t
        FROM sales
        WHERE user_id = {$uid}
        AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at) ORDER BY d ASC
    ")->fetch_all(MYSQLI_ASSOC);
    $trend = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $found = array_filter($trendRows, function($r) use ($d) { return $r['d'] === $d; });
        $trend[] = $found ? (float)array_values($found)[0]['t'] : 0;
    }

    // Previous period for comparison
    $prev = $conn->query("
        SELECT COALESCE(SUM(total_amount),0) as rev
        FROM sales
        WHERE user_id = {$uid}
        AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL ".($periodDays*2)." DAY)
                           AND DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
    ")->fetch_assoc()['rev'] ?? 0;

    $growth = ($prev > 0) ? round((($sm['total_rev'] - $prev) / $prev) * 100, 1) : ($sm['total_rev'] > 0 ? 100 : 0);

    // Top product this staff sold
    $topProd = $conn->query("
        SELECT p.name, SUM(si.quantity) as qty
        FROM sale_items si
        JOIN sales s ON si.sale_id = s.sale_id
        JOIN products p ON si.prod_id = p.prod_id
        WHERE s.user_id = {$uid}
        AND s.created_at >= DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
        GROUP BY si.prod_id ORDER BY qty DESC LIMIT 1
    ")->fetch_assoc();

    // Customer count (distinct customers served)
    $custCount = $conn->query("
        SELECT COUNT(DISTINCT cust_id) as cnt
        FROM sales
        WHERE user_id = {$uid} AND cust_id IS NOT NULL
        AND created_at >= DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
    ")->fetch_assoc()['cnt'] ?? 0;

    $staffMetrics[$uid] = [
        'txn_count'  => (int)$sm['txn_count'],
        'total_rev'  => (float)$sm['total_rev'],
        'avg_order'  => (float)$sm['avg_order'],
        'items_sold' => (int)$sm['items_sold'],
        'peak_hour'  => $ph ? (int)$ph['hr'] : null,
        'trend'      => $trend,
        'growth'     => $growth,
        'top_product'=> $topProd['name'] ?? null,
        'top_qty'    => $topProd['qty'] ?? 0,
        'cust_count' => (int)$custCount,
        'prev_rev'   => (float)$prev,
    ];
}

// ═══════════════════════════════════════════════════════
// TEAM TOTALS
// ═══════════════════════════════════════════════════════
$teamTotalRev    = array_sum(array_column($staffMetrics, 'total_rev'));
$teamTotalTxn    = array_sum(array_column($staffMetrics, 'txn_count'));
$teamTotalItems  = array_sum(array_column($staffMetrics, 'items_sold'));
$teamAvgOrder    = $teamTotalTxn > 0 ? $teamTotalRev / $teamTotalTxn : 0;

// Top performer
usort($staffList, function($a, $b) use ($staffMetrics) { return $staffMetrics[$b['user_id']]['total_rev'] <=> $staffMetrics[$a['user_id']]['total_rev']; });
$topPerformer = $staffList[0] ?? null;

// ═══════════════════════════════════════════════════════
// DAILY TEAM REVENUE — last 7 days for area chart
// ═══════════════════════════════════════════════════════
$teamDailyRows = $conn->query("
    SELECT DATE(created_at) as d, SUM(total_amount) as t
    FROM sales
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at) ORDER BY d ASC
")->fetch_all(MYSQLI_ASSOC);
$teamDailyLabels = []; $teamDailyData = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $found = array_filter($teamDailyRows, function($r) use ($d) { return $r['d'] === $d; });
    $teamDailyLabels[] = date('M j', strtotime($d));
    $teamDailyData[]   = $found ? (float)array_values($found)[0]['t'] : 0;
}

// ═══════════════════════════════════════════════════════
// HOURLY DISTRIBUTION — team-wide heatmap data
// ═══════════════════════════════════════════════════════
$hourlyRows = $conn->query("
    SELECT HOUR(created_at) as hr, COUNT(*) as cnt, SUM(total_amount) as rev
    FROM sales
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$periodDays} DAY)
    GROUP BY hr ORDER BY hr ASC
")->fetch_all(MYSQLI_ASSOC);
$hourlyData = array_fill(0, 24, 0);
foreach ($hourlyRows as $h) $hourlyData[(int)$h['hr']] = (float)$h['rev'];

// ═══════════════════════════════════════════════════════
// NOTIFICATIONS (stock alerts — same as other pages)
// ═══════════════════════════════════════════════════════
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

// ── DATA INTERPRETATION NOTES ──────────────────────────────────────
// KPI summary note
$kpiNote = '';
if ($teamTotalTxn === 0) {
    $kpiNote = "No sales were recorded in this period. Try selecting a wider time range, or check if transactions were processed under a different date.";
} else {
    $avgTxnNote = $teamAvgOrder >= 500 ? "Average order value of <strong>₱".number_format($teamAvgOrder,0)."</strong> is strong — customers are spending well per visit."
                : ($teamAvgOrder >= 200 ? "Average order value of <strong>₱".number_format($teamAvgOrder,0)."</strong> is moderate. Consider upselling to increase basket size."
                : "Average order value of <strong>₱".number_format($teamAvgOrder,0)."</strong> is low — look at bundling products or prompting add-ons at checkout.");
    $kpiNote = "Your team generated <strong>₱".number_format($teamTotalRev,2)."</strong> from <strong>".number_format($teamTotalTxn)."</strong> transactions during <em>$periodLabel</em>. $avgTxnNote";
    if ($topPerformer) {
        $topRev = $staffMetrics[$topPerformer['user_id']]['total_rev'] ?? 0;
        $topShare = $teamTotalRev > 0 ? round(($topRev/$teamTotalRev)*100) : 0;
        $kpiNote .= " <strong>".htmlspecialchars($topPerformer['full_name'])."</strong> leads the team contributing <strong>{$topShare}%</strong> of total revenue.";
    }
}

// Leaderboard note
$lbNote = '';
if ($teamTotalTxn > 0 && count($staffList) >= 2) {
    $revVals = array_column($staffMetrics, 'total_rev');
    $maxR = max($revVals); $minR = min($revVals);
    $gap = $maxR > 0 ? round((($maxR - $minR) / $maxR) * 100) : 0;
    if ($gap >= 70) $lbNote = "There is a <strong>large performance gap ({$gap}%)</strong> between your top and lowest earner. Consider pairing the top performer with lower-ranked staff for coaching.";
    elseif ($gap >= 30) $lbNote = "Performance is <strong>moderately spread ({$gap}% gap)</strong>. Most staff are contributing, but there's room to bring the lower earners closer to the top.";
    else $lbNote = "Performance is <strong>well balanced</strong> — staff are performing at similar levels. This is a good sign of consistent team training and engagement.";
    // Growth insight
    $improvedCount = count(array_filter($staffMetrics, fn($m) => $m['growth'] > 0));
    $lbNote .= " <strong>{$improvedCount} of ".count($staffMetrics)." staff</strong> improved vs the previous period.";
}

// Chart note
$chartNote = '';
$nonZeroDays = count(array_filter($teamDailyData, fn($v) => $v > 0));
if ($nonZeroDays === 0) {
    $chartNote = "No sales in the last 7 days. The chart will populate as new transactions come in.";
} else {
    $bestIdx = array_search(max($teamDailyData), $teamDailyData);
    $bestDay = $teamDailyLabels[$bestIdx] ?? '—';
    $bestAmt = max($teamDailyData);
    $worstNonZero = min(array_filter($teamDailyData, fn($v) => $v > 0));
    $variance = $worstNonZero > 0 ? round(($bestAmt / $worstNonZero), 1) : 0;
    $chartNote = "Best day this week was <strong>{$bestDay}</strong> at <strong>₱".number_format($bestAmt,0)."</strong>. ";
    if ($variance > 3) $chartNote .= "Revenue swings significantly day to day ({$variance}× difference) — consider what drove the best day and replicate it.";
    elseif ($variance > 1.5) $chartNote .= "Some daily variation is normal. Monitor if low days fall on the same day each week — that could signal a scheduling or demand pattern.";
    else $chartNote .= "Revenue is consistent day-to-day, which suggests steady customer traffic and reliable staff performance.";
}

// Heatmap note
$heatNote = '';
$peakHr = array_search(max($hourlyData), $hourlyData);
$peakRevHour = max($hourlyData);
if ($peakRevHour > 0) {
    $peakEnd = $peakHr + 1;
    $ampm = $peakHr < 12 ? 'AM' : 'PM';
    $displayHr = $peakHr > 12 ? $peakHr - 12 : ($peakHr === 0 ? 12 : $peakHr);
    $heatNote = "Peak revenue hour is <strong>{$displayHr}:00 {$ampm}</strong> with ₱".number_format($peakRevHour,0)." generated. Schedule your most experienced staff during and just before this window. Slow hours are opportunities for restocking, staff breaks, or targeted promotions.";
} else {
    $heatNote = "No hourly data for this period yet. Data will appear once transactions are recorded.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TradeAvenue | Staff Performance</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
:root {
  /* ── Primary tokens ── */
  --G:#168217; --GL:rgba(22,130,23,.13); --GB:rgba(22,130,23,.32);
  --bg:#070a07; --sf:#0d110d; --sf2:#161c16;
  --card:rgba(255,255,255,.044); --cardH:rgba(255,255,255,.074);
  --bd:rgba(255,255,255,.085); --bdH:rgba(22,130,23,.50);
  --tx:#f0f0f0; --tx2:rgba(255,255,255,.65); --tx3:rgba(255,255,255,.38);
  --D:#f04040; --DL:rgba(240,64,64,.11);
  --Y:#f59e0b; --YL:rgba(245,158,11,.11);
  --B:#3b82f6; --BL:rgba(59,130,246,.11);
  --P:#8b5cf6; --PL:rgba(139,92,246,.11);
  --mbg:#0d110d; --r:13px; --rs:8px;
  --sh:0 4px 20px rgba(0,0,0,.40); --shl:0 10px 44px rgba(0,0,0,.52);
  /* ── Legacy aliases ── */
  --xbox-green:#168217; --bg-dark:#070a07;
  --card-bg:rgba(255,255,255,0.044); --card-border:rgba(255,255,255,0.085);
  --text-main:#f0f0f0; --text-dim:rgba(255,255,255,0.55);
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
  --D:#c92a2a; --DL:rgba(201,42,42,.09);
  --Y:#a05c00; --YL:rgba(160,92,0,.09);
  --B:#1a47c8; --BL:rgba(26,71,200,.09);
  --P:#5b21b6; --PL:rgba(91,33,182,.09);
  --mbg:#fff; --sh:0 4px 18px rgba(0,0,0,.10); --shl:0 10px 38px rgba(0,0,0,.15);
  /* ── Legacy aliases ── */
  --bg-dark:#eff1ef; --text-main:#0e1a0e; --text-dim:#3a4f3a;
  --card-bg:rgba(0,0,0,.034); --card-border:rgba(0,0,0,.095);
  --bg-gradient-color:rgba(22,130,23,0.05);
  --input-bg:#ffffff; --input-border:rgba(0,0,0,0.15);
  --modal-bg:#ffffff; --surface-1:#e8ece8; --surface-2:#dde2dd; --surface-3:#ccd2cc;
  --danger:#c92a2a;
}

*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; transition:background-color .35s ease,border-color .35s ease,color .35s ease,box-shadow .35s ease; }
.nav-sidebar { transition:width .3s cubic-bezier(.4,0,.2,1),background-color .35s ease !important; }
.nav-label   { transition:opacity .2s ease !important; }

@keyframes modalPop  { from{opacity:0;transform:scale(.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }
@keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }
@keyframes fadeIn    { from{opacity:0;transform:translateY(10px);}to{opacity:1;transform:translateY(0);} }
@keyframes pulse     { 0%,100%{opacity:1;} 50%{opacity:.5;} }
@keyframes spinAnim  { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
@keyframes pulse-ring { 0%{box-shadow:0 0 0 0 rgba(22,130,23,.5);} 70%{box-shadow:0 0 0 10px rgba(22,130,23,0);} 100%{box-shadow:0 0 0 0 rgba(22,130,23,0);} }
@keyframes barGrow   { from{width:0;} }
@keyframes countUp   { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }

body {
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  background-image:radial-gradient(ellipse 55% 38% at 0% 0%, var(--bg-gradient-color) 0%, transparent 68%);
  color:var(--tx); min-height:100vh; overflow-x:hidden; padding-left:70px;
  font-size:15px; line-height:1.5;
}

/* ── FONT SIZE SCALING ──
   Only .page-container zooms. Topbar, sidebar, modals, overlays, dropdowns never zoom. ── */
.page-container { transition: zoom 0.15s ease; }
html.fs-n2 .page-container { zoom: 0.82; }
html.fs-n1 .page-container { zoom: 0.91; }
html.fs-1  .page-container { zoom: 1.08; }
html.fs-2  .page-container { zoom: 1.15; }
html.fs-3  .page-container { zoom: 1.22; }
html.fs-4  .page-container { zoom: 1.30; }
/* Staff cards section never zooms — it has its own fixed layout */
.staff-cards-section { zoom: 1 !important; }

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
.dropdown{position:absolute;top:48px;right:0;width:310px;background:var(--mbg);border:1px solid var(--bd);border-radius:var(--r);display:none;flex-direction:column;z-index:1200;box-shadow:var(--shl);overflow:hidden;}
.dropdown.active{display:flex;}
.dropdown-header{padding:12px 16px;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;border-bottom:1px solid var(--bd);color:var(--tx2);display:flex;align-items:center;justify-content:space-between;}
.dropdown-header span{color:var(--G);}
.dropdown-item{padding:12px 18px;display:flex;align-items:center;gap:11px;color:var(--tx2);text-decoration:none;font-size:14px;font-weight:500;transition:.15s;}
.dropdown-item:hover{background:var(--GL);color:var(--tx);}
.notif-item{display:flex;align-items:center;gap:10px;padding:10px 14px;cursor:pointer;text-decoration:none;border-bottom:1px solid var(--bd);transition:background .15s;}
body.light-mode .notif-item{border-bottom-color:rgba(0,0,0,.05);}
.notif-item:last-child{border-bottom:none;}
.notif-item:hover{background:rgba(255,255,255,.05);}
body.light-mode .notif-item:hover{background:rgba(0,0,0,.04);}
.notif-item:hover .notif-arrow{opacity:1;transform:translateX(0);}
.notif-icon-wrap{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.notif-icon-wrap.critical{background:rgba(255,62,62,.12);border:1px solid rgba(255,62,62,.25);color:var(--D);}
.notif-icon-wrap.low{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.25);color:var(--Y);}
body.light-mode .notif-icon-wrap.low{color:var(--Y);}
.notif-icon-wrap.ok{background:rgba(22,130,23,.12);border:1px solid rgba(22,130,23,.25);color:var(--G);}
.notif-text-group{flex:1;min-width:0;}
.notif-name{font-size:13px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-sub{font-size:11px;color:var(--tx2);margin-top:1px;}
.notif-arrow{font-size:16px;color:var(--tx2);opacity:0;transform:translateX(-4px);transition:opacity .18s,transform .18s;flex-shrink:0;}
.notif-scroll{max-height:300px;overflow-y:auto;}
.notif-scroll::-webkit-scrollbar{width:3px;}
.notif-scroll::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}
.notif-footer{padding:9px 14px;border-top:1px solid var(--bd);}
.notif-footer a{display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;font-weight:600;color:var(--G);text-decoration:none;padding:7px;border-radius:8px;transition:background .18s;}
.notif-footer a:hover{background:var(--GL);}

/* ── MODALS ── */
.confirm-overlay { position:fixed; inset:0; background:rgba(0,0,0,.75); display:none; justify-content:center; align-items:center; z-index:3000; backdrop-filter:blur(10px); }
.confirm-overlay.active { display:flex; }
.confirm-box { background:var(--mbg); border:1px solid var(--bd); border-radius:20px; width:360px; padding:0; overflow:hidden; box-shadow:var(--shl); animation:modalPop .3s cubic-bezier(.34,1.56,.64,1); text-align:center; }
.confirm-box-icon-zone { padding:32px 24px 18px; background:linear-gradient(160deg,rgba(22,130,23,.08) 0%,transparent 60%); }
.confirm-box-icon-zone.yellow-zone { background:linear-gradient(160deg,rgba(241,196,15,.08) 0%,transparent 60%); }
.confirm-icon-ring { width:64px; height:64px; border-radius:50%; margin:0 auto 16px; display:flex; align-items:center; justify-content:center; font-size:28px; }
.confirm-icon-ring.yellow { background:rgba(241,196,15,.12); border:2px solid rgba(241,196,15,.3); color:#f59e0b; }
.confirm-box h4 { font-size:17px; font-weight:700; color:var(--tx); margin-bottom:8px; }
.confirm-box p  { font-size:13px; color:var(--tx2); line-height:1.55; padding:0 4px; }
.confirm-btn-group { display:flex; gap:10px; padding:16px 24px 22px; }
.confirm-btn { flex:1; padding:11px; border-radius:10px; border:none; cursor:pointer; font-weight:600; font-size:13px; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:6px; }
.btn-yes { background:var(--G); color:white; }
.btn-yes:hover { filter:brightness(1.15); box-shadow:0 4px 14px rgba(22,130,23,.4); }
.btn-no  { background:var(--card); color:var(--tx2); border:1px solid var(--bd) !important; }
.btn-no:hover  { background:var(--surface-2); color:var(--tx); }

.modal-overlay { position:fixed; inset:0; background:rgba(0,0,0,.75); display:none; justify-content:center; align-items:center; z-index:2000; backdrop-filter:blur(8px); }
.modal-overlay.active { display:flex; }
.profile-modal { background:var(--mbg); width:340px; border-radius:24px; border:1px solid var(--bd); overflow:hidden; box-shadow:var(--shl); animation:modalPop .3s cubic-bezier(.34,1.56,.64,1); }
.profile-modal-banner { height:80px; background:linear-gradient(135deg,#0d4f0e 0%,#168217 50%,#1fa820 100%); }
.profile-modal-body { padding:0 26px 24px; text-align:center; }
.profile-large-avatar { width:84px; height:84px; border-radius:50%; border:4px solid var(--mbg); overflow:hidden; position:relative; cursor:pointer; margin:-42px auto 12px; box-shadow:0 6px 20px rgba(0,0,0,.3); }
.profile-large-avatar img { width:100%; height:100%; object-fit:cover; }
.avatar-hint { position:absolute; bottom:0; width:100%; background:rgba(0,0,0,.65); font-size:9px; color:#fff; padding:4px 0; opacity:0; transition:opacity .2s; text-align:center; letter-spacing:.5px; }
.profile-large-avatar:hover .avatar-hint { opacity:1; }
.profile-modal-body h2 { font-size:17px; font-weight:700; margin-bottom:4px; color:var(--tx); }
.profile-role-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 12px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:.8px; text-transform:uppercase; margin-bottom:18px; background:var(--GL); color:var(--G); border:1px solid var(--GB); }
.profile-modal-close-btn { width:100%; padding:10px; border-radius:10px; border:1px solid var(--bd); background:var(--card); color:var(--tx2); font-size:13px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; }
.profile-modal-close-btn:hover { background:var(--surface-2); color:var(--tx); }

.toast-container { position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:99999; pointer-events:none; }
.toast { padding:11px 28px; border-radius:50px; color:white; font-weight:600; font-size:14px; display:flex; align-items:center; gap:8px; margin-bottom:8px; animation:slideDown .4s forwards; font-family:'Poppins',sans-serif; white-space:nowrap; }
.toast.success { background:var(--G); box-shadow:0 5px 15px rgba(22,130,23,.4); }
.toast.error   { background:var(--D); box-shadow:0 5px 15px rgba(255,62,62,.4); }
.toast.info    { background:var(--B); box-shadow:0 5px 15px rgba(59,130,246,.4); }

/* ── EXPLANATION NOTES ── */
.explain-note {
  display:flex; align-items:flex-start; gap:10px;
  padding:10px 14px; border-radius:10px; margin-bottom:16px;
  background:rgba(59,130,246,.07); border:1px solid rgba(59,130,246,.18);
  font-size:12px; color:var(--tx2); line-height:1.6;
}
.explain-note i { color:var(--B); font-size:15px; flex-shrink:0; margin-top:1px; }
.explain-note strong { color:var(--tx); font-weight:600; }
body.light-mode .explain-note { background:rgba(26,71,200,.05); border-color:rgba(26,71,200,.15); }

/* ── PAGE LAYOUT ── */
.page-container { padding:28px 36px 50px; }

/* ── PAGE HEADER ── */
.page-header { display:flex; align-items:flex-end; justify-content:space-between; margin-bottom:28px; flex-wrap:wrap; gap:14px; }
.page-header-left h1 { font-size:26px; font-weight:800; letter-spacing:.5px; color:var(--tx); }
.page-header-left p  { font-size:13px; color:var(--tx2); margin-top:3px; }
.period-pills { display:flex; gap:8px; flex-wrap:wrap; }
.pill { padding:8px 16px; border-radius:12px; border:1px solid var(--bd); background:var(--card); color:var(--tx2); cursor:pointer; text-decoration:none; transition:.2s; font-family:'Poppins',sans-serif; display:flex; flex-direction:column; align-items:center; gap:1px; }
.pill:hover { border-color:var(--GB); color:var(--tx); }
.pill.active { background:var(--G); color:#fff; border-color:var(--G); box-shadow:0 0 14px rgba(22,130,23,.3); }
.pill-label { font-size:12px; font-weight:700; line-height:1.3; }
.pill-range { font-size:10px; font-weight:500; opacity:.7; white-space:nowrap; line-height:1.3; }
.pill.active .pill-range { opacity:.9; }

/* ── UNIFIED STAT BOX (same as dss.php) ── */
.stat-box { padding:18px 20px; background:var(--card); border-radius:14px; border:1px solid var(--bd); position:relative; overflow:visible; }
body.light-mode .stat-box { background:var(--sf); border-color:var(--bd); box-shadow:var(--sh); }
.stat-label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:var(--tx2); margin-bottom:6px; }
.stat-val { display:block; font-size:23px; font-weight:700; line-height:1.15; margin-bottom:4px; font-family:'Poppins',sans-serif; animation:countUp .5s ease; }
.stat-sub { display:block; font-size:12px; color:var(--tx2); line-height:1.4; }
.stat-box.green  { border-left:3px solid var(--G); }
.stat-box.yellow { border-left:3px solid var(--Y); }
.stat-box.blue   { border-left:3px solid var(--B); }
.stat-box.purple { border-left:3px solid var(--P); }
.grid-stats-4 { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:24px; }

/* ── SECTION CARD ── */
.section-card { background:var(--card); border:1px solid var(--bd); border-radius:20px; padding:24px; margin-bottom:20px; }
body.light-mode .section-card { background:var(--sf); border-color:var(--bd); box-shadow:var(--sh); }
.section-title { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:var(--G); display:flex; align-items:center; gap:8px; margin-bottom:18px; }

/* ── STAFF LEADERBOARD ── */
.leaderboard { display:flex; flex-direction:column; gap:10px; }
.lb-row { display:flex; align-items:center; gap:14px; padding:14px 16px; background:var(--card); border:1px solid var(--bd); border-radius:14px; transition:.2s; cursor:pointer; position:relative; overflow:hidden; }
body.light-mode .lb-row { background:var(--sf2); }
.lb-row:hover { border-color:var(--GB); box-shadow:var(--sh); }
.lb-row::before { content:""; position:absolute; inset:0; border-radius:14px; background:linear-gradient(90deg,rgba(22,130,23,.04),transparent); opacity:0; transition:.25s; }
.lb-row:hover::before { opacity:1; }
.lb-row:hover { border-color:rgba(22,130,23,.3); transform:translateX(2px); }
.lb-row.rank-1 { border-color:rgba(255,193,7,.25); background:rgba(255,193,7,.03); }
.lb-row.rank-2 { border-color:rgba(160,160,160,.2); }
.lb-row.rank-3 { border-color:rgba(180,100,30,.2); }
.lb-rank-badge { width:28px; height:28px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:800; flex-shrink:0; }
.lb-rank-badge.gold   { background:rgba(255,193,7,.15); color:#ffc107; border:1px solid rgba(255,193,7,.3); }
.lb-rank-badge.silver { background:rgba(160,160,160,.1); color:#aaa; border:1px solid rgba(160,160,160,.25); }
.lb-rank-badge.bronze { background:rgba(180,100,30,.1); color:#c87941; border:1px solid rgba(180,100,30,.25); }
.lb-rank-badge.other  { background:rgba(255,255,255,.05); color:var(--tx2); border:1px solid var(--bd); }
.lb-avatar { width:40px; height:40px; border-radius:50%; object-fit:cover; border:2px solid var(--bd); flex-shrink:0; }
.lb-info { flex:1; min-width:0; }
.lb-name { font-size:14px; font-weight:700; color:var(--tx); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.lb-role { font-size:11px; color:var(--tx2); text-transform:uppercase; letter-spacing:.6px; margin-top:1px; }
.lb-metrics { display:flex; gap:20px; flex-shrink:0; }
.lb-metric { text-align:right; }
.lb-metric-val { font-size:14px; font-weight:700; display:block; }s
.lb-metric-lbl { font-size:11px; color:var(--tx2); }
.lb-bar-col { width:100px; flex-shrink:0; }
.lb-bar-wrap { height:5px; background:rgba(255,255,255,.06); border-radius:10px; overflow:hidden; margin-top:6px; }
body.light-mode .lb-bar-wrap { background:rgba(0,0,0,.08); }
.lb-bar { height:100%; border-radius:10px; animation:barGrow .8s ease; }
.lb-growth { font-size:11px; font-weight:700; padding:2px 8px; border-radius:20px; flex-shrink:0; }
.lb-growth.up   { color:#27ae60; background:rgba(22,130,23,.12); }
.lb-growth.down { color:var(--D); background:var(--DL); }
.lb-growth.flat { color:var(--tx2); background:rgba(255,255,255,.05); }
body.light-mode .lb-growth.flat { background:rgba(0,0,0,.06); }

/* ── STAFF CAROUSEL ── */
.carousel-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; }
.carousel-nav { display:flex; align-items:center; gap:10px; }
.carousel-btn { width:34px; height:34px; border-radius:10px; border:1px solid var(--bd); background:var(--card); color:var(--tx2); display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:18px; transition:.2s; flex-shrink:0; }
.carousel-btn:hover:not(:disabled) { border-color:var(--G); color:var(--G); background:var(--GL); }
.carousel-btn:disabled { opacity:.25; cursor:default; }
.carousel-counter { font-size:12px; color:var(--tx2); font-weight:600; white-space:nowrap; }
.carousel-dots { display:flex; gap:6px; align-items:center; }
.carousel-dot { width:7px; height:7px; border-radius:50%; background:var(--bd); cursor:pointer; transition:.2s; border:none; padding:0; flex-shrink:0; }
.carousel-dot.active { background:var(--G); width:20px; border-radius:4px; }
.carousel-dot:hover:not(.active) { background:var(--GL); }
.carousel-viewport { overflow:hidden; }
.staff-grid { display:grid; grid-template-columns:repeat(4,minmax(200px,1fr)); gap:16px; }
/* Staff card: flex column so all sections stack predictably */
.staff-card {
  background:var(--card); border:1px solid var(--bd); border-radius:18px;
  padding:20px; display:flex; flex-direction:column; gap:0;
  transition:border-color .2s,box-shadow .2s;
}
body.light-mode .staff-card { background:var(--sf); }
.staff-card:hover { border-color:var(--GB); box-shadow:var(--sh); }
/* Fixed-height header — prevents long names from pushing height */
.staff-card-header {
  display:flex; align-items:flex-start; gap:10px;
  margin-bottom:14px; padding-bottom:14px; border-bottom:1px solid var(--bd);
  min-height:72px;
}
.staff-card-avatar { width:40px; height:40px; border-radius:50%; object-fit:cover; border:2px solid var(--bd); flex-shrink:0; margin-top:2px; }
.staff-card-name {
  font-size:13px; font-weight:700; color:var(--tx);
  display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;
  overflow:hidden; line-height:1.35;
}
.staff-card-role { font-size:10px; color:var(--tx2); text-transform:uppercase; letter-spacing:.6px; margin-top:3px; }
/* KPI grid — fixed row heights via equal padding */
.staff-kpi-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:12px; }
.staff-kpi { padding:8px 10px; background:var(--card); border:1px solid var(--bd); border-radius:10px; min-height:58px; display:flex; flex-direction:column; justify-content:space-between; overflow:hidden; }
body.light-mode .staff-kpi { background:var(--sf2); }
.staff-kpi-val { font-size:16px; font-weight:700; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; }
.staff-kpi-lbl { font-size:9px; color:var(--tx2); text-transform:uppercase; letter-spacing:.7px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; }
/* Sparkline fills remaining space */
.sparkline-wrap { margin-top:4px; margin-bottom:12px; position:relative; height:52px; width:100%; overflow:hidden; }
.sparkline-wrap canvas { position:absolute; top:14px; left:0; width:100% !important; height:38px !important; }
.staff-sparkline-lbl { font-size:9px; color:var(--tx2); text-transform:uppercase; letter-spacing:.6px; display:flex; align-items:center; gap:4px; white-space:nowrap; overflow:hidden; }
/* Footer pinned at bottom */
.staff-card-footer {
  display:flex; justify-content:space-between; align-items:flex-end;
  font-size:11px; color:var(--tx2);
  padding-top:12px; border-top:1px solid var(--bd);
  margin-top:auto; gap:6px; overflow:hidden;
}
.staff-footer-product { flex:1; min-width:0; font-size:10px; overflow:hidden; }
.staff-footer-product strong { display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.peak-badge { display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:20px; background:var(--GL); color:var(--G); border:1px solid var(--GB); font-size:10px; font-weight:600; white-space:nowrap; flex-shrink:0; }

/* ── HEATMAP ── */
.heatmap-grid { display:grid; grid-template-columns:repeat(24,1fr); gap:4px; }
.heat-cell { height:32px; border-radius:5px; display:flex; align-items:center; justify-content:center; font-size:9px; color:var(--tx2); font-weight:600; transition:.2s; cursor:default; position:relative; }
.heat-cell:hover { transform:scale(1.15); z-index:10; }
.heat-label { display:grid; grid-template-columns:repeat(24,1fr); gap:4px; margin-top:4px; }
.heat-label span { font-size:10px; color:var(--tx2); text-align:center; }

/* ── CHART BOX ── */
.chart-box { background:var(--card); border:1px solid var(--bd); border-radius:14px; padding:20px; }

/* ── NO DATA STATE ── */
.empty-state { display:flex; flex-direction:column; align-items:center; justify-content:center; padding:40px; text-align:center; color:var(--tx2); }
.empty-state i { font-size:40px; margin-bottom:12px; opacity:.3; }
.empty-state p { font-size:14px; }

/* ── QUESTION MARK TOOLTIPS ── */
.tip-wrap { display:flex; align-items:center; gap:5px; }
.info-tip {
  display:inline-flex; align-items:center; justify-content:center;
  width:14px; height:14px; border-radius:50%;
  background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.14);
  color:rgba(255,255,255,.4); font-size:8px; font-weight:800;
  font-family:'Poppins',sans-serif; font-style:normal;
  cursor:help; position:relative; flex-shrink:0;
  transition:background .2s, border-color .2s, color .2s;
  line-height:1; letter-spacing:0; text-transform:none;
}
body.light-mode .info-tip { background:rgba(0,0,0,.07); border-color:rgba(0,0,0,.15); color:rgba(0,0,0,.4); }
.info-tip:hover { background:var(--GL); border-color:var(--GB); color:var(--G); }
.info-tip .tip-box {
  display:none; position:fixed;
  background:var(--mbg); border:1px solid var(--bd);
  color:var(--tx); font-size:12px; font-weight:400;
  line-height:1.55; padding:9px 13px; border-radius:10px;
  width:220px; white-space:normal; text-align:left;
  pointer-events:none; z-index:999999;
  box-shadow:var(--shl);
  text-transform:none; letter-spacing:0;
}
.info-tip .tip-box::after {
  content:""; position:absolute; top:100%; left:var(--arrow-left, 50%); transform:translateX(-50%);
  border:5px solid transparent; border-top-color:var(--mbg);
}
.info-tip:hover .tip-box { display:block; }

::-webkit-scrollbar { width:5px; }
::-webkit-scrollbar-track { background:transparent; }
::-webkit-scrollbar-thumb { background:var(--bd); border-radius:10px; }
::-webkit-scrollbar-thumb:hover { background:var(--G); }
</style>
</head>
<body>
<script>(function(){ if(localStorage.getItem('theme')==='light') document.body.classList.add('light-mode'); })();</script>

<div class="toast-container" id="toastContainer"></div>

<div id="refreshOverlay" class="refresh-overlay">
  <i class='bx bx-loader-alt bx-spin' style="font-size:50px;color:var(--G);"></i>
  <p style="margin-top:15px;font-weight:600;letter-spacing:2px;">SYSTEM SCANNING...</p>
</div>

<!-- Upload confirm modal -->
<div id="confirmUploadModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone yellow-zone">
      <div class="confirm-icon-ring yellow"><i class='bx bx-cloud-upload'></i></div>
      <h4>Change Profile Photo?</h4>
      <p>This will replace your current profile picture.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no"  onclick="cancelUpload()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-yes" onclick="executeUpload()"><i class='bx bx-check'></i> Confirm</button>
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
  <!-- Left: avatar + name/role -->
  <div class="profile-group">
    <div class="avatar-slot" onclick="openProfileModal()"><img src="<?php echo $profileImg; ?>" alt="Profile"></div>
    <div>
      <div class="pname"><?php echo htmlspecialchars($displayName); ?></div>
      <div class="prole"><?php echo htmlspecialchars($roleTitle); ?></div>
    </div>
  </div>

  <!-- Centre: active-page pill + status chips (exact reports.php order) -->
  <div class="tbc">
    <div class="spill">
      <div class="sdot"></div>
      <span class="slbl">PERFORMANCE · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon" style="color:var(--Y);"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Right: search + action icons -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="staffSearch" placeholder="Search staff member..." oninput="filterStaff()">
    <i class='bx bx-refresh refresh-btn' onclick="handleRefresh(this)"></i>
  </div>
  <div class="action-icons">
    <button class="nav-btn" onclick="toggleTheme()"><i class='bx bx-moon' id="themeIcon"></i></button>
    <?php if(in_array($_SESSION['role']??'', ['admin','cashier','stocker'])): ?><button class="nav-btn" onclick="toggleDropdown('notifDrop')">
      <i class='bx bx-bell'></i>
      <?php if(!empty($notifications)):?><div class="notif-badge"></div><?php endif;?>
    </button><?php endif; ?>
    <button class="nav-btn" onclick="toggleDropdown('settingsDrop')"><i class='bx bx-cog'></i></button>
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

<!-- ═══════════════════ MAIN CONTENT ═══════════════════ -->
<div class="page-container">

  <!-- Page Header -->
  <div class="page-header">
    <div class="page-header-left">
      <h1><i class='bx bx-group' style="color:var(--G);margin-right:10px;"></i>Staff Performance</h1>
      <p><?php echo $periodLabel; ?> · <?php echo $totalStaff; ?> team members tracked</p>
    </div>
    <div class="period-pills">
      <a href="?period=7"   class="pill <?php echo $periodDays==7?'active':''; ?>"><span class="pill-label">7 Days</span><span class="pill-range"><?php echo $pillRanges[7]; ?></span></a>
      <a href="?period=30"  class="pill <?php echo $periodDays==30?'active':''; ?>"><span class="pill-label">30 Days</span><span class="pill-range"><?php echo $pillRanges[30]; ?></span></a>
      <a href="?period=90"  class="pill <?php echo $periodDays==90?'active':''; ?>"><span class="pill-label">90 Days</span><span class="pill-range"><?php echo $pillRanges[90]; ?></span></a>
      <a href="?period=365" class="pill <?php echo $periodDays==365?'active':''; ?>"><span class="pill-label">1 Year</span><span class="pill-range"><?php echo $pillRanges[365]; ?></span></a>
    </div>
  </div>

  <!-- Team KPI Strip -->
  <?php if($kpiNote): ?><div class="explain-note"><i class='bx bx-info-circle'></i><span><?php echo $kpiNote; ?></span></div><?php endif; ?>
  <div class="grid-stats-4">
    <div class="stat-box green">
      <div class="tip-wrap"><span class="stat-label">Team Revenue</span><i class="info-tip tip-right"><span class="tip-box">Total sales revenue generated by all staff combined during the selected period.</span>?</i></div>
      <span class="stat-val" style="color:var(--G);">₱<?php echo number_format($teamTotalRev,2); ?></span>
      <span class="stat-sub"><?php echo $periodLabel; ?></span>
    </div>
    <div class="stat-box blue">
      <div class="tip-wrap"><span class="stat-label">Total Transactions</span><i class="info-tip"><span class="tip-box">Number of completed sales processed by the entire team in this period.</span>?</i></div>
      <span class="stat-val" style="color:var(--B);"><?php echo number_format($teamTotalTxn); ?></span>
      <span class="stat-sub">Across all staff</span>
    </div>
    <div class="stat-box purple">
      <div class="tip-wrap"><span class="stat-label">Avg Order Value</span><i class="info-tip"><span class="tip-box">Average peso amount per transaction across all staff. Higher = bigger basket sizes.</span>?</i></div>
      <span class="stat-val" style="color:var(--P);">₱<?php echo number_format($teamAvgOrder,2); ?></span>
      <span class="stat-sub">Team basket size</span>
    </div>
    <div class="stat-box yellow">
      <div class="tip-wrap"><span class="stat-label">Top Performer</span><i class="info-tip tip-left"><span class="tip-box">Staff member with the highest total revenue in the selected period.</span>?</i></div>
      <span class="stat-val" style="font-size:16px;color:var(--Y);"><?php echo htmlspecialchars($topPerformer['full_name'] ?? 'N/A'); ?></span>
      <span class="stat-sub">₱<?php echo number_format($staffMetrics[$topPerformer['user_id']]['total_rev'] ?? 0, 2); ?> in period</span>
    </div>
  </div>

  <!-- Two-column: Leaderboard + Team Revenue Chart -->
  <?php if($lbNote): ?><div class="explain-note" style="margin-bottom:14px;"><i class='bx bx-bar-chart-alt-2'></i><span><?php echo $lbNote; ?></span></div><?php endif; ?>
  <div style="display:grid;grid-template-columns:1.1fr 1fr;gap:20px;margin-bottom:20px;">

    <!-- Leaderboard -->
    <div class="section-card" style="display:flex;flex-direction:column;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-shrink:0;">
        <div class="section-title" style="margin-bottom:0;"><i class='bx bx-trophy'></i> Revenue Leaderboard <i class="info-tip" style="margin-left:2px;"><span class="tip-box">Staff ranked by total revenue in the selected period. Bar length shows performance relative to the top earner.</span>?</i></div>
        <div style="display:flex;align-items:center;gap:8px;">
          <span id="lbCounter" style="font-size:11px;color:var(--tx2);font-weight:600;"></span>
          <button class="carousel-btn" id="lbPrev" onclick="lbPrev()" disabled><i class='bx bx-chevron-left'></i></button>
          <button class="carousel-btn" id="lbNext" onclick="lbNext()"><i class='bx bx-chevron-right'></i></button>
        </div>
      </div>
      <div class="leaderboard" id="leaderboardList" style="flex:1;">
        <?php
        $maxRev = max(1, max(array_column($staffMetrics, 'total_rev')));
        $rankClasses = ['gold','silver','bronze'];
        $rowClasses  = ['rank-1','rank-2','rank-3'];
        foreach ($staffList as $idx => $staff):
          $m    = $staffMetrics[$staff['user_id']];
          $pct  = round(($m['total_rev'] / $maxRev) * 100);
          $rank = $idx + 1;
          $rankClass = $rankClasses[$idx] ?? 'other';
          $rowClass  = $rowClasses[$idx]  ?? '';
          $growthClass = $m['growth'] > 0 ? 'up' : ($m['growth'] < 0 ? 'down' : 'flat');
          $growthLabel = ($m['growth'] > 0 ? '↑ +' : ($m['growth'] < 0 ? '↓ ' : '→ ')) . abs($m['growth']) . '%';
          $avatar = !empty($staff['profile_image'])
            ? $staff['profile_image']
            : "https://ui-avatars.com/api/?name=".urlencode($staff['full_name'])."&background=168217&color=fff&size=80";
          $display = $idx < 5 ? '' : 'display:none;';
        ?>
        <div class="lb-row <?php echo $rowClass; ?>" data-name="<?php echo strtolower(htmlspecialchars($staff['full_name'])); ?>" data-lbidx="<?php echo $idx; ?>" style="<?php echo $display; ?>">
          <div class="lb-rank-badge <?php echo $rankClass; ?>"><?php echo $rank; ?></div>
          <img src="<?php echo $avatar; ?>" class="lb-avatar" alt="<?php echo htmlspecialchars($staff['full_name']); ?>">
          <div class="lb-info">
            <div class="lb-name"><?php echo htmlspecialchars($staff['full_name']); ?></div>
            <div class="lb-role"><?php echo ucfirst($staff['role']); ?></div>
          </div>
          <div class="lb-bar-col">
            <div style="font-size:10px;color:var(--tx2);text-align:right;margin-bottom:3px;"><?php echo $m['txn_count']; ?> txn</div>
            <div class="lb-bar-wrap">
              <div class="lb-bar" style="width:<?php echo $pct; ?>%;background:<?php echo $rank===1?'#ffc107':($rank===2?'#aaa':'var(--G)'); ?>;"></div>
            </div>
          </div>
          <div class="lb-metric">
            <span class="lb-metric-val" style="color:var(--G);">₱<?php echo number_format($m['total_rev'],0); ?></span>
            <span class="lb-metric-lbl">Revenue</span>
          </div>
          <span class="lb-growth <?php echo $growthClass; ?>" title="Revenue change vs the previous equal-length period"><?php echo $growthLabel; ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Team Revenue Trend Chart -->
    <div class="section-card" style="display:flex;flex-direction:column;">
      <div class="section-title" style="flex-shrink:0;"><i class='bx bx-line-chart'></i> Team Revenue — Last 7 Days <i class="info-tip" style="margin-left:2px;"><span class="tip-box">Combined daily revenue from all staff over the last 7 days. Helps identify weekly patterns and peak selling days.</span>?</i></div>
      <div style="position:relative;width:100%;aspect-ratio:16/7;flex-shrink:0;">
        <canvas id="teamTrendChart" style="display:block;position:absolute;inset:0;width:100%!important;height:100%!important;"></canvas>
      </div>
      <div style="display:flex;justify-content:space-between;margin-top:14px;padding-top:14px;border-top:1px solid var(--bd);flex-shrink:0;">
        <div style="text-align:center;">
          <div style="font-size:19px;font-weight:700;color:var(--G);">₱<?php echo number_format(array_sum($teamDailyData),0); ?></div>
          <div style="font-size:10px;color:var(--tx2);text-transform:uppercase;letter-spacing:.6px;">7-Day Total</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:19px;font-weight:700;color:var(--B);"><?php echo number_format(array_sum($teamDailyData)/7,0); ?></div>
          <div style="font-size:10px;color:var(--tx2);text-transform:uppercase;letter-spacing:.6px;">Daily Average</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:19px;font-weight:700;color:var(--Y);"><?php echo number_format(max($teamDailyData),0); ?></div>
          <div style="font-size:10px;color:var(--tx2);text-transform:uppercase;letter-spacing:.6px;">Best Day</div>
        </div>
      </div>
      <?php if($chartNote): ?><div class="explain-note" style="margin-top:14px;margin-bottom:0;"><i class='bx bx-bulb'></i><span><?php echo $chartNote; ?></span></div><?php endif; ?>
    </div>

  </div>

  <!-- Hourly Heatmap -->
  <div class="section-card" style="margin-bottom:20px;">
    <div class="section-title"><i class='bx bx-time'></i> Sales Activity Heatmap — By Hour (<?php echo $periodLabel; ?>) <i class="info-tip" style="margin-left:2px;"><span class="tip-box">Revenue by hour of day across all staff. Darker green = busier. Hover each cell to see the exact amount.</span>?</i></div>
    <?php if($heatNote): ?><div class="explain-note" style="margin-bottom:14px;"><i class='bx bx-time-five'></i><span><?php echo $heatNote; ?></span></div><?php endif; ?>
    <?php
      $maxHeat = max(1, max($hourlyData));
      $heatColors = [];
      foreach ($hourlyData as $val) {
          $intensity = $val / $maxHeat;
          if ($intensity === 0) $heatColors[] = 'rgba(255,255,255,0.03)';
          elseif ($intensity < 0.25) $heatColors[] = 'rgba(22,130,23,0.15)';
          elseif ($intensity < 0.5)  $heatColors[] = 'rgba(22,130,23,0.35)';
          elseif ($intensity < 0.75) $heatColors[] = 'rgba(22,130,23,0.6)';
          else                       $heatColors[] = 'rgba(22,130,23,0.9)';
      }
    ?>
    <div class="heatmap-grid">
      <?php for ($h = 0; $h < 24; $h++):
        $val = $hourlyData[$h];
        $label = $val > 0 ? '₱'.number_format($val/1000,1).'k' : '';
        $tip = str_pad($h,2,'0',STR_PAD_LEFT).':00 — ₱'.number_format($val,0);
      ?>
      <div class="heat-cell" style="background:<?php echo $heatColors[$h]; ?>;" title="<?php echo $tip; ?>">
        <?php if($val > 0): ?><span style="font-size:8px;"><?php echo $label; ?></span><?php endif; ?>
      </div>
      <?php endfor; ?>
    </div>
    <div class="heat-label" style="margin-top:4px;">
      <?php for ($h = 0; $h < 24; $h++): ?>
      <span><?php echo $h; ?></span>
      <?php endfor; ?>
    </div>
    <div style="display:flex;align-items:center;gap:8px;margin-top:12px;font-size:11px;color:var(--tx2);">
      <span>Low</span>
      <div style="display:flex;gap:3px;">
        <div style="width:18px;height:12px;border-radius:3px;background:rgba(22,130,23,0.15);"></div>
        <div style="width:18px;height:12px;border-radius:3px;background:rgba(22,130,23,0.35);"></div>
        <div style="width:18px;height:12px;border-radius:3px;background:rgba(22,130,23,0.6);"></div>
        <div style="width:18px;height:12px;border-radius:3px;background:rgba(22,130,23,0.9);"></div>
      </div>
      <span>High</span>
    </div>
  </div>

  <!-- Staff Detail Cards -->
  <div class="section-card staff-cards-section" style="overflow-x:auto;">
    <div class="carousel-header">
      <div class="section-title" style="margin-bottom:0;"><i class='bx bx-id-card'></i> Individual Performance Cards <i class="info-tip" style="margin-left:2px;"><span class="tip-box">Detailed breakdown per staff member. Use the search bar above to filter by name. Navigate pages with the arrows.</span>?</i></div>
      <div class="carousel-nav">
        <div class="carousel-dots" id="carouselDots"></div>
        <span class="carousel-counter" id="carouselCounter"></span>
        <button class="carousel-btn" id="prevBtn" onclick="carouselPrev()" disabled><i class='bx bx-chevron-left'></i></button>
        <button class="carousel-btn" id="nextBtn" onclick="carouselNext()"><i class='bx bx-chevron-right'></i></button>
      </div>
    </div>
    <div class="carousel-viewport" id="carouselViewport">
      <div class="staff-grid" id="staffGrid">
      <?php foreach ($staffList as $staff):
        $m   = $staffMetrics[$staff['user_id']];
        $growthColor = $m['growth'] > 0 ? 'var(--G)' : ($m['growth'] < 0 ? 'var(--D)' : 'var(--tx2)');
        $growthIcon  = $m['growth'] > 0 ? 'bx-trending-up' : ($m['growth'] < 0 ? 'bx-trending-down' : 'bx-minus');
        $avatar = !empty($staff['profile_image'])
          ? $staff['profile_image']
          : "https://ui-avatars.com/api/?name=".urlencode($staff['full_name'])."&background=168217&color=fff&size=80";
        $lastActive = $staff['last_active'] ? date('M j, g:ia', strtotime($staff['last_active'])) : 'Never';
        $peakHourStr = $m['peak_hour'] !== null ? str_pad($m['peak_hour'],2,'0',STR_PAD_LEFT).':00–'.str_pad($m['peak_hour']+1,2,'0',STR_PAD_LEFT).':00' : '—';
        $sparkId = 'spark-'.$staff['user_id'];
      ?>
      <div class="staff-card" data-name="<?php echo strtolower(htmlspecialchars($staff['full_name'])); ?>">
        <div class="staff-card-header">
          <img src="<?php echo $avatar; ?>" class="staff-card-avatar" alt="<?php echo htmlspecialchars($staff['full_name']); ?>">
          <div style="flex:1;min-width:0;">
            <div class="staff-card-name"><?php echo htmlspecialchars($staff['full_name']); ?></div>
            <div class="staff-card-role"><?php echo ucfirst($staff['role']); ?></div>
          </div>
          <div style="text-align:right;flex-shrink:0;">
            <div style="font-size:12px;font-weight:700;color:<?php echo $growthColor; ?>;display:flex;align-items:center;gap:3px;justify-content:flex-end;">
              <i class='bx <?php echo $growthIcon; ?>'></i><?php echo ($m['growth'] > 0 ? '+' : '').$m['growth']; ?>%
            </div>
            <div style="font-size:9px;color:var(--tx2);">vs prev period</div>
          </div>
        </div>

        <div class="staff-kpi-grid">
          <div class="staff-kpi" style="border-left:2px solid var(--G);">
            <span class="staff-kpi-val" style="color:var(--G);">₱<?php echo number_format($m['total_rev'],0); ?></span>
            <div class="tip-wrap"><span class="staff-kpi-lbl">Revenue</span><i class="info-tip"><span class="tip-box">Total sales amount processed by this staff member in the selected period.</span>?</i></div>
          </div>
          <div class="staff-kpi" style="border-left:2px solid var(--B);">
            <span class="staff-kpi-val" style="color:var(--B);"><?php echo number_format($m['txn_count']); ?></span>
            <div class="tip-wrap"><span class="staff-kpi-lbl">Transactions</span><i class="info-tip"><span class="tip-box">Number of completed sales this staff member processed.</span>?</i></div>
          </div>
          <div class="staff-kpi" style="border-left:2px solid var(--P);">
            <span class="staff-kpi-val" style="color:var(--P);">₱<?php echo number_format($m['avg_order'],0); ?></span>
            <div class="tip-wrap"><span class="staff-kpi-lbl">Avg Order</span><i class="info-tip"><span class="tip-box">Average value per transaction. Higher means this staff tends to process bigger orders.</span>?</i></div>
          </div>
          <div class="staff-kpi" style="border-left:2px solid var(--Y);">
            <span class="staff-kpi-val" style="color:var(--Y);"><?php echo number_format($m['items_sold']); ?></span>
            <div class="tip-wrap"><span class="staff-kpi-lbl">Items Sold</span><i class="info-tip"><span class="tip-box">Total individual product units sold by this staff member.</span>?</i></div>
          </div>
        </div>

        <!-- 7-day sparkline -->
        <div class="sparkline-wrap">
          <div class="staff-sparkline-lbl">7-Day Revenue Trend <i class="info-tip"><span class="tip-box">Daily revenue for the last 7 days. Always shows the most recent week regardless of the period filter.</span>?</i></div>
          <canvas id="<?php echo $sparkId; ?>"></canvas>
        </div>

        <div class="staff-card-footer">
          <div class="staff-footer-product">
            <?php if ($m['top_product']): ?>
            🏆 <strong><?php echo htmlspecialchars($m['top_product']); ?></strong> (<?php echo $m['top_qty']; ?> units)
            <?php else: ?>
            No sales in period
            <?php endif; ?>
          </div>
          <?php if ($m['peak_hour'] !== null): ?>
          <span class="peak-badge"><i class='bx bx-time-five'></i> <?php echo $peakHourStr; ?></span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div><!-- /staff-grid -->
    </div><!-- /carousel-viewport -->
  </div>

</div><!-- /page-container -->

<script>
// ── PHP → JS DATA ──────────────────────────────────────
const teamDailyLabels = <?php echo json_encode($teamDailyLabels); ?>;
const teamDailyData   = <?php echo json_encode($teamDailyData); ?>;
const staffSparklines = <?php
  $sparks = [];
  foreach ($staffList as $s) {
      $sparks[$s['user_id']] = $staffMetrics[$s['user_id']]['trend'];
  }
  echo json_encode($sparks);
?>;

// ── THEME HELPER ───────────────────────────────────────
function isLight() { return document.body.classList.contains('light-mode'); }
function chartTheme() {
  const l = isLight();
  return {
    tick: l ? '#555' : '#888',
    grid: l ? 'rgba(0,0,0,.06)' : 'rgba(255,255,255,.05)',
    legend: l ? '#444' : '#aaa',
  };
}

// ── INIT ───────────────────────────────────────────────
window.onload = () => {
  initLeaderboard();
  buildTeamTrendChart();
  buildSparklines();
  updateClock();
  updateStatus();
  if(isLight()) setTimeout(refreshChartThemes, 100);
};

// Keyboard arrow navigation for carousel
document.addEventListener('keydown', e => {
  if (e.key === 'ArrowLeft')  carouselPrev();
  if (e.key === 'ArrowRight') carouselNext();
});

// ── TEAM TREND CHART ───────────────────────────────────
let teamTrendChart;
function buildTeamTrendChart() {
  const t   = chartTheme();
  const ctx = document.getElementById('teamTrendChart').getContext('2d');
  const grad = ctx.createLinearGradient(0, 0, 0, 200);
  grad.addColorStop(0, 'rgba(22,130,23,0.35)');
  grad.addColorStop(1, 'rgba(22,130,23,0.00)');
  const maxVal = Math.max(...teamDailyData, 1);
  teamTrendChart = new Chart(ctx, {
    type: 'line',
    data: {
      labels: teamDailyLabels,
      datasets: [{
        label: 'Team Revenue (₱)',
        data: teamDailyData,
        borderColor: '#168217',
        backgroundColor: grad,
        fill: true,
        tension: 0.45,
        pointRadius: 3,
        pointBackgroundColor: '#168217',
        borderWidth: 2,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        y: {
          grid: { color: t.grid },
          ticks: { color: t.tick, maxTicksLimit: 5, callback: v => '₱'+v.toLocaleString() },
          min: 0,
          max: maxVal * 1.25,
        },
        x: { grid: { display: false }, ticks: { color: t.tick } }
      }
    }
  });
}

// ── SPARKLINES ─────────────────────────────────────────
const sparkRefs = {};
function buildSparklines() {
  // Initial call — carousel will handle rendering visible ones
  initCarousel();
}

function rebuildVisibleSparklines() {
  Object.entries(staffSparklines).forEach(([uid, data]) => {
    const canvas = document.getElementById('spark-' + uid);
    if (!canvas) return;
    const card = canvas.closest('.staff-card');
    if (!card || card.style.display === 'none') return;
    // Destroy old instance first to prevent canvas reuse error
    if (sparkRefs[uid]) { try { sparkRefs[uid].destroy(); } catch(e){} delete sparkRefs[uid]; }
    canvas.width  = canvas.parentElement.clientWidth || 280;
    canvas.height = 44;
    const ctx  = canvas.getContext('2d');
    const max  = Math.max(...data, 1);
    const grad = ctx.createLinearGradient(0, 0, 0, 44);
    grad.addColorStop(0, 'rgba(22,130,23,0.3)');
    grad.addColorStop(1, 'rgba(22,130,23,0.0)');
    const hasData = data.some(v => v > 0);
    sparkRefs[uid] = new Chart(ctx, {
      type: 'line',
      data: {
        labels: ['6d','5d','4d','3d','2d','1d','Today'],
        datasets: [{
          data: data,
          borderColor: hasData ? '#168217' : 'rgba(255,255,255,0.1)',
          backgroundColor: hasData ? grad : 'transparent',
          fill: true,
          tension: 0.4,
          pointRadius: 0,
          borderWidth: 1.5,
        }]
      },
      options: {
        responsive: false,
        maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => '₱'+c.raw.toLocaleString() } } },
        scales: {
          y: { display: false, min: 0, max: max * 1.2 },
          x: { display: false }
        }
      }
    });
  });
}

// ── CAROUSEL ───────────────────────────────────────────
const CARDS_PER_PAGE = 4;
let carouselPage = 0;
let filteredCards = [];

function initCarousel() {
  filteredCards = Array.from(document.querySelectorAll('.staff-card'));
  carouselPage  = 0;
  renderCarousel();
}

function renderCarousel() {
  const total      = filteredCards.length;
  const totalPages = Math.max(1, Math.ceil(total / CARDS_PER_PAGE));
  if (carouselPage >= totalPages) carouselPage = totalPages - 1;

  document.querySelectorAll('.staff-card').forEach(c => c.style.display = 'none');
  const start = carouselPage * CARDS_PER_PAGE;
  filteredCards.slice(start, start + CARDS_PER_PAGE).forEach(c => c.style.display = '');

  const showing = Math.min(start + CARDS_PER_PAGE, total);
  document.getElementById('carouselCounter').textContent =
    total === 0 ? 'No results' : `${start + 1}–${showing} of ${total}`;

  document.getElementById('prevBtn').disabled = carouselPage === 0;
  document.getElementById('nextBtn').disabled = carouselPage >= totalPages - 1;

  const dotsEl = document.getElementById('carouselDots');
  dotsEl.innerHTML = '';
  if (totalPages > 1) {
    for (let i = 0; i < totalPages; i++) {
      const d = document.createElement('button');
      d.className = 'carousel-dot' + (i === carouselPage ? ' active' : '');
      d.onclick = () => { carouselPage = i; renderCarousel(); rebuildVisibleSparklines(); };
      dotsEl.appendChild(d);
    }
  }
  rebuildVisibleSparklines();
}

function carouselPrev() { if (carouselPage > 0) { carouselPage--; renderCarousel(); } }
function carouselNext() {
  const totalPages = Math.ceil(filteredCards.length / CARDS_PER_PAGE);
  if (carouselPage < totalPages - 1) { carouselPage++; renderCarousel(); }
}

// ── LEADERBOARD PAGINATION ─────────────────────────────
const LB_PER_PAGE = 5;
let lbPage = 0;
let lbRows = [];

function initLeaderboard() {
  lbRows = Array.from(document.querySelectorAll('#leaderboardList .lb-row'));
  lbPage = 0;
  renderLeaderboard();
}

function renderLeaderboard() {
  const total      = lbRows.length;
  const totalPages = Math.max(1, Math.ceil(total / LB_PER_PAGE));
  if (lbPage >= totalPages) lbPage = totalPages - 1;

  lbRows.forEach(r => r.style.display = 'none');
  const start = lbPage * LB_PER_PAGE;
  lbRows.slice(start, start + LB_PER_PAGE).forEach(r => r.style.display = 'flex');

  const showing = Math.min(start + LB_PER_PAGE, total);
  document.getElementById('lbCounter').textContent = total > LB_PER_PAGE ? `${start + 1}–${showing} of ${total}` : '';
  document.getElementById('lbPrev').disabled = lbPage === 0;
  document.getElementById('lbNext').disabled = lbPage >= totalPages - 1;
}

function lbPrev() { if (lbPage > 0) { lbPage--; renderLeaderboard(); } }
function lbNext() {
  const totalPages = Math.ceil(lbRows.length / LB_PER_PAGE);
  if (lbPage < totalPages - 1) { lbPage++; renderLeaderboard(); }
}
function filterStaff() {
  const q = document.getElementById('staffSearch').value.toLowerCase().trim();
  // Leaderboard: rebuild filtered rows and re-paginate
  const allLb = Array.from(document.querySelectorAll('#leaderboardList .lb-row'));
  lbRows = q ? allLb.filter(r => r.dataset.name.includes(q)) : allLb;
  lbPage = 0;
  allLb.forEach(r => r.style.display = 'none');
  renderLeaderboard();
  // Carousel: filter then re-render from page 0
  const all = Array.from(document.querySelectorAll('.staff-card'));
  filteredCards = q ? all.filter(c => c.dataset.name.includes(q)) : all;
  carouselPage  = 0;
  renderCarousel();
}

// ── THEME REFRESH ──────────────────────────────────────
function refreshChartThemes() {
  const t = chartTheme();
  [teamTrendChart].forEach(chart => {
    if (!chart) return;
    Object.values(chart.options.scales || {}).forEach(ax => {
      if (ax.ticks) ax.ticks.color = t.tick;
      if (ax.grid)  ax.grid.color  = t.grid;
    });
    chart.update('none');
  });
}

// ── STANDARD UTILITIES (same as all other pages) ───────
function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(() => window.location.reload(), 1500); }
function previewAndSubmit() { if(document.getElementById('profile_pix').files[0]) document.getElementById('confirmUploadModal').classList.add('active'); }
function executeUpload() { const f=document.getElementById('profile_pix').files[0]; if(f){ const r=new FileReader(); r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;}; r.readAsDataURL(f); document.getElementById('confirmUploadModal').classList.remove('active'); setTimeout(()=>document.getElementById('profileForm').submit(),600); } }
function cancelUpload() { document.getElementById('profile_pix').value=''; document.getElementById('confirmUploadModal').classList.remove('active'); }
function openProfileModal()  { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }

async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature) + '°C';
    const wm = {0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode] || "Cloudy";
    const h = new Date().getHours(); const i = document.getElementById('weather-icon');
    i.className = h>=6&&h<18 ? 'bx bxs-sun' : 'bx bxs-moon';
    // Let CSS handle coloring — remove any leftover inline color
    i.style.color = '';
  } catch(e) {}
}
getLiveWeather(); setInterval(getLiveWeather, 600000);

function updateClock() { const n=new Date(); document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0'); }
setInterval(updateClock, 1000);

if('getBattery' in navigator){ navigator.getBattery().then(b=>{ const u=()=>{ const l=Math.floor(b.level*100); document.getElementById('battery-level').innerText=l+'%'; document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':l<=60?'bx bx-battery':'bx bx-battery-full'); }; u(); b.addEventListener('levelchange',u); b.addEventListener('chargingchange',u); }); }
const updateStatus = () => { document.getElementById('wifi-icon').className = navigator.onLine ? 'bx bx-wifi online' : 'bx bx-wifi-off offline'; };
window.addEventListener('online', updateStatus); window.addEventListener('offline', updateStatus);

function toggleTheme() { document.body.classList.toggle('light-mode'); const l=document.body.classList.contains('light-mode'); const i=document.getElementById('themeIcon'); if(i) i.className=l?'bx bx-sun':'bx bx-moon'; localStorage.setItem('theme',l?'light':'dark'); setTimeout(refreshChartThemes,50); }
if(localStorage.getItem('theme')==='light'){ document.body.classList.add('light-mode'); const i=document.getElementById('themeIcon'); if(i) i.className='bx bx-sun'; }

// ── FONT SIZE PREFERENCE ──────────────────────────────
const FONT_STEPS={'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};
function applyFontSize(val){
  const n=String(parseInt(val));
  const html=document.documentElement;
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  const cls=n.startsWith('-')?'fs-n'+n.slice(1):(n==='0'?'':'fs-'+n);
  if(cls) html.classList.add(cls);
  localStorage.setItem('ta_font_size',n);
  const lbl=document.getElementById('fontSizeLabel'); if(lbl) lbl.textContent=FONT_STEPS[n]||'Default';
  const slider=document.getElementById('fontSizeSlider'); if(slider) slider.value=n;
}
function resetFontSize(){ applyFontSize(0); }
(function(){
  const saved=localStorage.getItem('ta_font_size');
  if(saved!==null) applyFontSize(saved);
  else { const lbl=document.getElementById('fontSizeLabel'); if(lbl) lbl.textContent='Default'; }
})();

function toggleDropdown(id){ document.querySelectorAll('.dropdown').forEach(d=>{ if(d.id!==id) d.classList.remove('active'); }); document.getElementById(id).classList.toggle('active'); }
window.onclick = e => { if(!e.target.closest('.action-icons')) document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active')); };

function showToast(msg, type='success') { const tc=document.getElementById('toastContainer'); const t=document.createElement('div'); t.className='toast '+type; t.innerHTML=`<i class='bx ${type==='success'?'bx-check-circle':type==='error'?'bx-error-circle':'bx-info-circle'}'></i> ${msg}`; tc.appendChild(t); setTimeout(()=>t.remove(),3200); }

// ── TOOLTIP POSITIONING (fixed, escapes all overflow:hidden) ──
document.querySelectorAll('.info-tip').forEach(tip => {
  const box = tip.querySelector('.tip-box');
  if (!box) return;
  tip.addEventListener('mouseenter', () => {
    const r = tip.getBoundingClientRect();
    const bw = 220, gap = 10;
    let left = r.left + r.width / 2 - bw / 2;
    // clamp to viewport
    if (left < 8) left = 8;
    if (left + bw > window.innerWidth - 8) left = window.innerWidth - bw - 8;
    const top = r.top - gap;
    box.style.left = left + 'px';
    box.style.top  = top + 'px';
    box.style.transform = 'translateY(-100%)';
    // reposition arrow
    const arrowLeft = (r.left + r.width / 2) - left;
    box.style.setProperty('--arrow-left', arrowLeft + 'px');
  });
});
</script>
</body>
</html>