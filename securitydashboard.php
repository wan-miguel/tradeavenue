<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'security') { header("Location: Login.php"); exit(); }

$user_id = $_SESSION['user_id'];
$uq = $conn->prepare("SELECT profile_image FROM users WHERE user_id = ?");
$uq->bind_param("i", $user_id); $uq->execute();
if ($row = $uq->get_result()->fetch_assoc()) { $_SESSION['profile_image'] = $row['profile_image']; }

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

$displayName = $_SESSION['full_name'] ?? 'Security';
$roleTitle   = 'Security Manager';
$profileImg  = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
    : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

// Logs data
$totalLogs   = $conn->query("SELECT COUNT(*) as t FROM activity_logs")->fetch_assoc()['t'] ?? 0;
$todayLogs   = $conn->query("SELECT COUNT(*) as t FROM activity_logs WHERE DATE(created_at)=CURDATE()")->fetch_assoc()['t'] ?? 0;
$securityEvents = $conn->query("SELECT COUNT(*) as t FROM activity_logs WHERE action_type='SECURITY'")->fetch_assoc()['t'] ?? 0;
$securityToday  = $conn->query("SELECT COUNT(*) as t FROM activity_logs WHERE action_type='SECURITY' AND DATE(created_at)=CURDATE()")->fetch_assoc()['t'] ?? 0;

$userCount   = $conn->query("SELECT COUNT(*) as t FROM users")->fetch_assoc()['t'] ?? 0;
$activeToday = $conn->query("SELECT COUNT(DISTINCT user_id) as t FROM sales WHERE DATE(created_at)=CURDATE()")->fetch_assoc()['t'] ?? 0;

// Recent security events
$recentSecurity = $conn->query("SELECT user_name, action_type, description, created_at FROM activity_logs WHERE action_type='SECURITY' ORDER BY created_at DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);

// Recent auth events
$recentAuth = $conn->query("SELECT user_name, action_type, description, created_at FROM activity_logs WHERE action_type='AUTH' ORDER BY created_at DESC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

// All users for team portal
$allUsers = $conn->query("SELECT full_name, username, role, last_login FROM users ORDER BY role, full_name")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/><meta name="viewport" content="width=device-width,initial-scale=1.0"/>
<title>TradeAvenue | Security</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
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
  --O:#f97316; --OL:rgba(249,115,22,.11); --OB:rgba(249,115,22,.28);
  --mbg:#0d110d; --r:13px; --rs:8px;
  --sh:0 4px 20px rgba(0,0,0,.40); --shl:0 10px 44px rgba(0,0,0,.52);
}
body.light-mode {
  --bg:#eff1ef; --sf:#fff; --sf2:#edf0ed;
  --card:rgba(0,0,0,.034); --cardH:rgba(0,0,0,.060);
  --bd:rgba(0,0,0,.095); --bdH:rgba(22,130,23,.45);
  --tx:#0e1a0e; --tx2:#3a4f3a; --tx3:#7a907a;
  --D:#c92a2a; --DL:rgba(201,42,42,.09); --DB:rgba(201,42,42,.25);
  --Y:#a05c00; --YL:rgba(160,92,0,.09); --YB:rgba(160,92,0,.25);
  --B:#1a47c8; --BL:rgba(26,71,200,.09); --BB:rgba(26,71,200,.25);
  --P:#5b21b6; --PL:rgba(91,33,182,.09); --PB:rgba(91,33,182,.25);
  --O:#c2410c; --OL:rgba(194,65,12,.09); --OB:rgba(194,65,12,.25);
  --mbg:#fff; --sh:0 4px 18px rgba(0,0,0,.10); --shl:0 10px 38px rgba(0,0,0,.15);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;transition:background-color .28s,border-color .28s,color .28s,box-shadow .28s;}
@keyframes pulse{0%,100%{opacity:1;}50%{opacity:.4;}}
@keyframes mPop{from{opacity:0;transform:scale(.93) translateY(14px);}to{opacity:1;transform:scale(1) translateY(0);}}
body{font-family:'Inter',sans-serif;background:var(--bg);background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(249,115,22,.07) 0%,transparent 68%);color:var(--tx);height:100vh;overflow:hidden;display:flex;flex-direction:column;font-size:15px;line-height:1.5;}
.lft,.rgt{transition:zoom .15s ease,background-color .28s,border-color .28s,color .28s;}
html.fs-n2 .lft,html.fs-n2 .rgt{zoom:0.82;} html.fs-n1 .lft,html.fs-n1 .rgt{zoom:0.91;}
html.fs-1 .lft,html.fs-1 .rgt{zoom:1.08;} html.fs-2 .lft,html.fs-2 .rgt{zoom:1.15;}
html.fs-3 .lft,html.fs-3 .rgt{zoom:1.22;} html.fs-4 .lft,html.fs-4 .rgt{zoom:1.30;}
.topbar,.ov,.rlov,.drop{zoom:1 !important;}
.topbar{display:flex;align-items:center;justify-content:space-between;padding:14px 30px;border-bottom:1px solid var(--bd);background:var(--sf);flex-shrink:0;gap:14px;}
.pg{display:flex;align-items:center;gap:11px;}
.av{width:42px;height:42px;border-radius:50%;background:var(--O);border:2px solid var(--OB);cursor:pointer;overflow:hidden;flex-shrink:0;transition:.2s;}
.av:hover{transform:scale(1.08);border-color:var(--O);}
.av img{width:100%;height:100%;object-fit:cover;}
.pname{font-size:15px;font-weight:700;color:var(--tx);}
.prole{font-size:12px;color:var(--tx2);font-weight:500;margin-top:1px;}
.tbc{display:flex;align-items:center;gap:9px;flex-wrap:nowrap;}
.chip{display:flex;align-items:center;gap:6px;padding:6px 13px;border-radius:30px;background:var(--card);border:1px solid var(--bd);font-size:13px;font-weight:600;color:var(--tx2);white-space:nowrap;}
.chip i{font-size:15px;}
.ai{display:flex;gap:6px;align-items:center;position:relative;}
.nb{background:none;border:1px solid transparent;color:var(--tx2);font-size:20px;cursor:pointer;width:38px;height:38px;border-radius:9px;display:flex;align-items:center;justify-content:center;transition:.18s;position:relative;}
.nb:hover{color:var(--O);background:var(--OL);border-color:var(--OB);}
.nbdg{position:absolute;top:5px;right:5px;width:8px;height:8px;background:var(--D);border-radius:50%;border:2px solid var(--sf);}
.drop{position:absolute;top:44px;right:0;width:306px;background:var(--mbg);border:1px solid var(--bd);border-radius:var(--r);display:none;flex-direction:column;z-index:1200;box-shadow:var(--shl);overflow:hidden;}
.drop.on{display:flex;}
.ddhd{padding:12px 16px;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;border-bottom:1px solid var(--bd);color:var(--tx2);display:flex;align-items:center;justify-content:space-between;}
.ddhd span{color:var(--O);}
.ddi{padding:12px 18px;display:flex;align-items:center;gap:11px;color:var(--tx2);text-decoration:none;font-size:14px;font-weight:500;transition:.15s;}
.ddi:hover{background:var(--OL);color:var(--tx);}
.ov{position:fixed;inset:0;background:rgba(0,0,0,.72);display:none;justify-content:center;align-items:center;z-index:3000;backdrop-filter:blur(8px);} .ov.on{display:flex;}
.mbox{background:var(--mbg);border:1px solid var(--bd);border-radius:18px;width:340px;overflow:hidden;box-shadow:var(--shl);animation:mPop .28s cubic-bezier(.34,1.56,.64,1);text-align:center;}
.miz{padding:28px 22px 14px;background:linear-gradient(160deg,rgba(245,158,11,.07) 0%,transparent 60%);}
.mring{width:56px;height:56px;border-radius:50%;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;font-size:24px;background:var(--YL);border:2px solid var(--YB);color:var(--Y);}
.mbox h4{font-size:17px;font-weight:700;color:var(--tx);margin-bottom:6px;} .mbox p{font-size:14px;color:var(--tx2);line-height:1.5;padding:0 6px;}
.mbtns{display:flex;gap:10px;padding:14px 20px 20px;}
.mb{flex:1;padding:11px;border-radius:9px;border:none;cursor:pointer;font-weight:700;font-size:14px;font-family:'Inter',sans-serif;display:flex;align-items:center;justify-content:center;gap:6px;}
.mby{background:var(--O);color:#fff;} .mby:hover{filter:brightness(1.12);}
.mbn{background:var(--card);color:var(--tx2);border:1px solid var(--bd)!important;} .mbn:hover{background:var(--sf2);color:var(--tx);}
.pmv{background:var(--mbg);width:320px;border-radius:20px;border:1px solid var(--bd);overflow:hidden;box-shadow:var(--shl);animation:mPop .28s cubic-bezier(.34,1.56,.64,1);}
.pmb{height:72px;background:linear-gradient(135deg,#7c2d12 0%,#ea580c 50%,#f97316 100%);}
.pmbody{padding:0 24px 22px;text-align:center;}
.pav{width:78px;height:78px;border-radius:50%;border:4px solid var(--mbg);overflow:hidden;position:relative;cursor:pointer;margin:-39px auto 12px;box-shadow:0 4px 16px rgba(0,0,0,.3);}
.pav img{width:100%;height:100%;object-fit:cover;}
.avh{position:absolute;bottom:0;width:100%;background:rgba(0,0,0,.6);font-size:9px;color:#fff;padding:3px 0;opacity:0;transition:opacity .2s;text-align:center;} .pav:hover .avh{opacity:1;}
.pmbody h2{font-size:17px;font-weight:700;color:var(--tx);margin-bottom:4px;}
.pbdg{display:inline-flex;align-items:center;gap:5px;padding:3px 11px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;margin-bottom:16px;background:var(--OL);color:var(--O);border:1px solid var(--OB);}
.pcl{width:100%;padding:10px;border-radius:9px;border:1px solid var(--bd);background:var(--card);color:var(--tx2);font-size:14px;font-weight:600;cursor:pointer;font-family:'Inter',sans-serif;} .pcl:hover{background:var(--sf2);color:var(--tx);}
.rlov{position:fixed;inset:0;background:rgba(0,0,0,.65);display:none;flex-direction:column;justify-content:center;align-items:center;z-index:4000;backdrop-filter:blur(6px);} .rlov.on{display:flex;}
.dbb{flex:1;min-height:0;display:grid;grid-template-columns:1fr 320px;overflow:hidden;}
.lft{overflow-y:auto;padding:26px 26px 26px 30px;display:flex;flex-direction:column;gap:26px;}
.lft::-webkit-scrollbar{width:4px;} .lft::-webkit-scrollbar-thumb{background:var(--bd);border-radius:4px;}
.rgt{border-left:1px solid var(--bd);overflow-y:auto;padding:22px 20px;display:flex;flex-direction:column;gap:24px;background:var(--sf);}
.rgt::-webkit-scrollbar{width:3px;} .rgt::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}
.sl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:var(--tx2);display:flex;align-items:center;gap:7px;margin-bottom:13px;}
.sl i{font-size:14px;color:var(--O);}
.krow{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;}
.kpi{background:var(--card);border:1px solid var(--bd);border-radius:var(--r);padding:20px;display:flex;flex-direction:column;gap:5px;transition:.2s;} .kpi:hover{background:var(--cardH);border-color:var(--OB);}
.kl{font-size:12px;font-weight:600;color:var(--tx2);text-transform:uppercase;letter-spacing:.7px;}
.kv{font-size:28px;font-weight:800;color:var(--tx);line-height:1.1;}
.ks{font-size:13px;color:var(--tx2);display:flex;align-items:center;gap:4px;}
.ng{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
.csec{grid-column:span 2;background:linear-gradient(135deg,rgba(249,115,22,.14) 0%,rgba(249,115,22,.04) 100%);border:1.5px solid var(--OB);border-radius:var(--r);padding:24px 22px;text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;min-height:178px;position:relative;overflow:hidden;transition:.22s;}
.csec::after{content:'';position:absolute;right:-28px;top:-28px;width:110px;height:110px;border-radius:50%;background:rgba(249,115,22,.06);pointer-events:none;}
.csec:hover{border-color:var(--O);background:linear-gradient(135deg,rgba(249,115,22,.22) 0%,rgba(249,115,22,.08) 100%);transform:translateY(-2px);box-shadow:0 0 0 3px rgba(249,115,22,.09),var(--sh);}
.csec .ci{width:48px;height:48px;border-radius:12px;background:var(--OL);border:1px solid var(--OB);display:flex;align-items:center;justify-content:center;font-size:22px;color:var(--O);margin-bottom:14px;}
.csec h3{font-size:19px;font-weight:800;color:var(--tx);margin-bottom:5px;}
.csec p{font-size:13px;color:var(--tx2);line-height:1.55;}
.csec .arr{display:flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:var(--O);margin-top:14px;text-transform:uppercase;letter-spacing:.5px;}
.nc{background:var(--card);border:1px solid var(--bd);border-radius:var(--r);padding:15px 14px;text-decoration:none;color:inherit;display:flex;align-items:center;gap:12px;transition:.18s;} .nc:hover{background:var(--cardH);border-color:var(--OB);transform:translateY(-1px);}
.nci{width:40px;height:40px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:19px;flex-shrink:0;}
.nh4{font-size:14px;font-weight:700;color:var(--tx);margin-bottom:2px;} .np{font-size:12px;color:var(--tx2);}
.icO{background:var(--OL);border:1px solid var(--OB);color:var(--O);}
.icG{background:var(--GL);border:1px solid var(--GB);color:var(--G);}
.icB{background:var(--BL);border:1px solid var(--BB);color:var(--B);}
.icD{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.11);color:var(--tx2);}
body.light-mode .icD{background:rgba(0,0,0,.05);border-color:rgba(0,0,0,.11);}
.rpl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.1px;color:var(--tx2);display:flex;align-items:center;gap:6px;margin-bottom:10px;} .rpl i{font-size:14px;color:var(--O);}
.rlist{display:flex;flex-direction:column;gap:7px;}
.ri{display:flex;align-items:center;gap:10px;padding:11px 13px;border-radius:var(--rs);background:var(--card);border:1px solid var(--bd);}
.ricon{width:34px;height:34px;border-radius:8px;background:var(--OL);border:1px solid var(--OB);display:flex;align-items:center;justify-content:center;font-size:16px;color:var(--O);flex-shrink:0;}
.ricon.auth{background:var(--GL);border-color:var(--GB);color:var(--G);}
.ricon.sec{background:var(--DL);border-color:var(--DB);color:var(--D);}
.rbody{flex:1;min-width:0;} .rt{font-size:13px;font-weight:700;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;} .rs2{font-size:11px;color:var(--tx2);margin-top:1px;}
.rv{font-size:12px;font-weight:600;color:var(--tx3);flex-shrink:0;}
.nd{font-size:13px;color:var(--tx3);text-align:center;padding:14px 0;font-style:italic;}
/* Role badge */
.rbadge{display:inline-flex;align-items:center;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;}
.rbadge.admin{background:var(--DL);color:var(--D);border:1px solid var(--DB);}
.rbadge.cashier{background:var(--GL);color:var(--G);border:1px solid var(--GB);}
.rbadge.stocker{background:var(--YL);color:var(--Y);border:1px solid var(--YB);}
.rbadge.supervisor{background:var(--BL);color:var(--B);border:1px solid var(--BB);}
.rbadge.dss_analyst{background:var(--PL);color:var(--P);border:1px solid var(--PB);}
.rbadge.security{background:var(--OL);color:var(--O);border:1px solid var(--OB);}
::-webkit-scrollbar{width:4px;}::-webkit-scrollbar-track{background:transparent;}::-webkit-scrollbar-thumb{background:var(--bd);border-radius:4px;}::-webkit-scrollbar-thumb:hover{background:var(--O);}
</style>
</head>
<body>
<script>(function(){ if(localStorage.getItem('theme')==='light') document.body.classList.add('light-mode'); })();</script>

<div id="rlOverlay" class="rlov"><i class='bx bx-loader-alt bx-spin' style="font-size:46px;color:var(--O);"></i><p style="margin-top:13px;font-size:13px;font-weight:700;letter-spacing:2px;color:var(--tx2);">LOADING…</p></div>

<div id="upModal" class="ov">
  <div class="mbox">
    <div class="miz"><div class="mring"><i class='bx bx-cloud-upload'></i></div><h4>Change Profile Photo?</h4><p>This will replace your current profile picture.</p></div>
    <div class="mbtns"><button class="mb mbn" onclick="cancelUpload()"><i class='bx bx-x'></i> Cancel</button><button class="mb mby" onclick="executeUpload()"><i class='bx bx-check'></i> Confirm</button></div>
  </div>
</div>

<div id="profModal" class="ov" onclick="if(event.target===this)closeProfileModal()">
  <div class="pmv" onclick="event.stopPropagation()">
    <div class="pmb"></div>
    <div class="pmbody">
      <form id="pForm" method="POST" action="securitydashboard.php" enctype="multipart/form-data">
        <div class="pav" onclick="document.getElementById('ppix').click()">
          <img id="avPrev" src="<?php echo $profileImg; ?>" alt="Avatar">
          <div class="avh">Change Photo</div>
          <input type="file" name="profile_pix" id="ppix" style="display:none" onchange="previewAndSubmit()">
        </div>
      </form>
      <h2><?php echo htmlspecialchars($displayName); ?></h2>
      <div class="pbdg"><i class='bx bx-lock-alt'></i><?php echo htmlspecialchars($roleTitle); ?></div>
      <button class="pcl" onclick="closeProfileModal()">Close</button>
    </div>
  </div>
</div>

<!-- TOPBAR -->
<div class="topbar">
  <div class="pg">
    <div class="av" onclick="openProfileModal()"><img src="<?php echo $profileImg; ?>" alt="P"></div>
    <div><div class="pname"><?php echo htmlspecialchars($displayName); ?></div><div class="prole"><?php echo htmlspecialchars($roleTitle); ?></div></div>
  </div>
  <div class="tbc">
    <?php if($securityToday > 0): ?>
    <div class="chip" style="background:var(--DL);border-color:var(--DB);color:var(--D);animation:pulse 2s infinite;">
      <i class='bx bx-shield-x'></i><span><?php echo $securityToday; ?> security event<?php echo $securityToday>1?'s':''; ?> today</span>
    </div>
    <?php else: ?>
    <div class="chip" style="background:var(--GL);border-color:var(--GB);color:var(--G);">
      <i class='bx bx-shield-check'></i><span>No threats today</span>
    </div>
    <?php endif; ?>
    <div class="chip"><i class='bx bx-time-five'></i><span id="clk">00:00</span></div>
    <div class="chip"><i class='bx bx-cloud' id="wic" style="color:var(--Y);"></i><span id="tmp">--°C</span><span id="wdesc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="chip"><i class='bx bx-battery' id="batic"></i><span id="batlv">--%</span></div>
    <div class="chip"><i class='bx bx-wifi' id="wific" style="color:var(--G);"></i></div>
  </div>
  <div class="ai">
    <button class="nb" onclick="toggleTheme()"><i class='bx bx-moon' id="thm"></i></button>
    <button class="nb" onclick="tdd('sd')"><i class='bx bx-cog'></i></button>
    <div id="sd" class="drop" style="width:320px;">
      <div class="ddhd">Settings</div>
      <div style="padding:14px 18px 12px;border-bottom:1px solid var(--bd);">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
          <span style="font-size:13px;font-weight:600;color:var(--tx);display:flex;align-items:center;gap:7px;"><i class='bx bx-font-size' style="color:var(--O);"></i> Font Size</span>
          <span id="fontSizeLabel" style="font-size:12px;font-weight:700;color:var(--O);">Default</span>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:11px;color:var(--tx2);">A</span>
          <input type="range" id="fontSizeSlider" min="-2" max="4" step="1" value="0" style="flex:1;accent-color:var(--O);cursor:pointer;" oninput="applyFontSize(this.value)">
          <span style="font-size:15px;color:var(--tx2);font-weight:600;">A</span>
        </div>
        <button onclick="resetFontSize()" style="margin-top:8px;width:100%;padding:6px;background:none;border:1px solid var(--bd);border-radius:7px;color:var(--tx2);font-size:12px;cursor:pointer;font-family:'Inter',sans-serif;transition:.15s;" onmouseover="this.style.borderColor='var(--O)';this.style.color='var(--O)'" onmouseout="this.style.borderColor='var(--bd)';this.style.color='var(--tx2)'">Reset to Default</button>
      </div>
      <a href="javascript:void(0)" onclick="openProfileModal()" class="ddi"><i class='bx bx-user'></i> Profile</a>
      <a href="logout.php" class="ddi"><i class='bx bx-log-out'></i> Log Out</a>
    </div>
  </div>
</div>

<!-- BODY -->
<div class="dbb">
  <div class="lft">

    <!-- KPI -->
    <div>
      <div class="sl"><i class='bx bx-shield-alt-2'></i> Security Overview</div>
      <div class="krow">
        <div class="kpi"><div class="kl">Total Logs</div><div class="kv" style="color:var(--O);"><?php echo number_format($totalLogs); ?></div><div class="ks">All time</div></div>
        <div class="kpi"><div class="kl">Today's Events</div><div class="kv"><?php echo $todayLogs; ?></div><div class="ks">Logged today</div></div>
        <div class="kpi"><div class="kl">Security Alerts</div><div class="kv" style="color:<?php echo $securityEvents>0?'var(--D)':'var(--G)'; ?>"><?php echo $securityEvents; ?></div><div class="ks"><?php echo $securityToday; ?> today</div></div>
        <div class="kpi"><div class="kl">Team Members</div><div class="kv" style="color:var(--B);"><?php echo $userCount; ?></div><div class="ks"><?php echo $activeToday; ?> active today</div></div>
      </div>
    </div>

    <!-- Quick Access -->
    <div>
      <div class="sl"><i class='bx bx-grid-alt'></i> Quick Access</div>
      <div class="ng">
        <a class="csec" href="logs.php">
          <div><div class="ci"><i class='bx bx-history'></i></div><h3>System Logs</h3><p>Review all activity logs, security events, failed login attempts, and audit trails across the entire system.</p></div>
          <div class="arr"><i class='bx bx-right-arrow-alt'></i> Open Logs</div>
        </a>
        <a class="nc" style="flex-direction:column;align-items:flex-start;justify-content:space-between;min-height:178px;padding:20px 18px;" href="team_portal.php">
          <div class="nci icB"><i class='bx bx-buildings'></i></div>
          <div><div class="nh4" style="font-size:15px;margin-bottom:4px;">Team Portal</div><div class="np" style="font-size:13px;"><?php echo $userCount; ?> staff members</div></div>
          <div style="display:flex;align-items:center;gap:4px;font-size:12px;font-weight:700;color:var(--B);text-transform:uppercase;letter-spacing:.5px;"><i class='bx bx-right-arrow-alt'></i> View Team</div>
        </a>
        <a class="nc" href="logs.php?filter=SECURITY"><div class="nci icO"><i class='bx bx-shield-x'></i></div><div><div class="nh4">Security Events</div><div class="np"><?php echo $securityEvents; ?> total</div></div></a>
        <a class="nc" href="logs.php?filter=AUTH"><div class="nci icG"><i class='bx bx-log-in-circle'></i></div><div><div class="nh4">Auth Events</div><div class="np">Login history</div></div></a>
        <a class="nc" href="logs.php?filter=today"><div class="nci icD"><i class='bx bx-calendar-check'></i></div><div><div class="nh4">Today's Logs</div><div class="np"><?php echo $todayLogs; ?> events</div></div></a>
      </div>
    </div>

    <!-- Team roster -->
    <div>
      <div class="sl"><i class='bx bx-buildings'></i> Team Roster</div>
      <div class="rlist">
        <?php foreach($allUsers as $u):
          $lastLogin = $u['last_login'] ? date('M j, g:ia', strtotime($u['last_login'])) : 'Never';
        ?>
        <div class="ri">
          <div class="ricon auth"><i class='bx bx-user'></i></div>
          <div class="rbody">
            <div class="rt"><?php echo htmlspecialchars($u['full_name']); ?></div>
            <div class="rs2">@<?php echo htmlspecialchars($u['username']); ?> &nbsp;·&nbsp; Last login: <?php echo $lastLogin; ?></div>
          </div>
          <span class="rbadge <?php echo htmlspecialchars($u['role']); ?>"><?php echo str_replace('_',' ',$u['role']); ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div><!-- /lft -->

  <div class="rgt">

    <!-- Recent security events -->
    <div>
      <div class="rpl"><i class='bx bx-shield-x'></i> Security Events</div>
      <?php if(empty($recentSecurity)): ?>
        <div class="nd">No security events logged.</div>
      <?php else: ?>
        <div class="rlist">
          <?php foreach($recentSecurity as $log): ?>
          <div class="ri">
            <div class="ricon sec"><i class='bx bx-error-circle'></i></div>
            <div class="rbody">
              <div class="rt"><?php echo htmlspecialchars($log['user_name']); ?></div>
              <div class="rs2" style="white-space:normal;line-height:1.3;"><?php echo htmlspecialchars(substr($log['description'],0,60)).(strlen($log['description'])>60?'…':''); ?></div>
            </div>
            <div class="rv"><?php echo date('g:ia', strtotime($log['created_at'])); ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Recent auth events -->
    <div>
      <div class="rpl"><i class='bx bx-log-in-circle'></i> Recent Logins</div>
      <?php if(empty($recentAuth)): ?>
        <div class="nd">No auth events logged.</div>
      <?php else: ?>
        <div class="rlist">
          <?php foreach($recentAuth as $log): ?>
          <div class="ri">
            <div class="ricon auth"><i class='bx bx-user-check'></i></div>
            <div class="rbody">
              <div class="rt"><?php echo htmlspecialchars($log['user_name']); ?></div>
              <div class="rs2"><?php echo date('M j · g:ia', strtotime($log['created_at'])); ?></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

  </div><!-- /rgt -->
</div>

<script>
function previewAndSubmit(){if(document.getElementById('ppix').files[0])document.getElementById('upModal').classList.add('on');}
function executeUpload(){const f=document.getElementById('ppix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('avPrev').src=e.target.result;};r.readAsDataURL(f);document.getElementById('upModal').classList.remove('on');document.getElementById('pForm').submit();}}
function cancelUpload(){document.getElementById('ppix').value='';document.getElementById('upModal').classList.remove('on');}
function openProfileModal(){document.getElementById('profModal').classList.add('on');}
function closeProfileModal(){document.getElementById('profModal').classList.remove('on');}
async function getLiveWeather(){try{const r=await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");const d=await r.json();document.getElementById('tmp').innerText=Math.round(d.current_weather.temperature)+'°C';const wm={0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};document.getElementById('wdesc').innerText=wm[d.current_weather.weathercode]||"Cloudy";const h=new Date().getHours();const ic=document.getElementById('wic');ic.className=h>=6&&h<18?'bx bxs-sun':'bx bxs-moon';ic.style.color=h>=6&&h<18?'var(--Y)':'#94a3b8';}catch(e){}}
function updateClock(){const n=new Date();document.getElementById('clk').innerText=n.getHours().toString().padStart(2,'0')+':'+n.getMinutes().toString().padStart(2,'0');}
function updateStatus(){const el=document.getElementById('wific');el.className=navigator.onLine?'bx bx-wifi':'bx bx-wifi-off';el.style.color=navigator.onLine?'var(--G)':'var(--D)';}
window.addEventListener('DOMContentLoaded',()=>{getLiveWeather();setInterval(getLiveWeather,600000);updateClock();setInterval(updateClock,1000);updateStatus();window.addEventListener('online',updateStatus);window.addEventListener('offline',updateStatus);if('getBattery'in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('batlv').innerText=l+'%';const ic=document.getElementById('batic');ic.className=b.charging?'bx bx-battery-charging':(l<=20?'bx bx-battery-low':l<=60?'bx bx-battery':'bx bx-battery-full');ic.style.color=b.charging?'var(--O)':(l<=20?'var(--D)':'');};u();b.addEventListener('levelchange',u);b.addEventListener('chargingchange',u);});}});
function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('thm');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');}
(function(){const l=document.body.classList.contains('light-mode');const i=document.getElementById('thm');if(i)i.className=l?'bx bx-sun':'bx bx-moon';})();
const FONT_STEPS={'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};
function applyFontSize(val){const n=String(parseInt(val));const html=document.documentElement;html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');const cls=n.startsWith('-')?'fs-n'+n.slice(1):(n==='0'?'':'fs-'+n);if(cls)html.classList.add(cls);localStorage.setItem('ta_font_size',n);const lbl=document.getElementById('fontSizeLabel');if(lbl)lbl.textContent=FONT_STEPS[n]||'Default';const slider=document.getElementById('fontSizeSlider');if(slider)slider.value=n;}
function resetFontSize(){applyFontSize(0);}
(function(){const saved=localStorage.getItem('ta_font_size');if(saved!==null)applyFontSize(saved);else{const lbl=document.getElementById('fontSizeLabel');if(lbl)lbl.textContent='Default';}})();
function tdd(id){document.querySelectorAll('.drop').forEach(d=>{if(d.id!==id)d.classList.remove('on');});document.getElementById(id).classList.toggle('on');}
window.onclick=e=>{if(!e.target.closest('.ai')&&!e.target.closest('.av'))document.querySelectorAll('.drop').forEach(d=>d.classList.remove('on'));};
</script>
</body>
</html>