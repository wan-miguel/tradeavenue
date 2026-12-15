<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'cashier') { header("Location: Login.php"); exit(); }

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

$displayName = $_SESSION['full_name'] ?? 'Cashier';
$roleTitle   = 'Cashier';
$profileImg  = !empty($_SESSION['profile_image']) ? $_SESSION['profile_image']
    : "https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

// Today's personal sales
$mySalesQ = $conn->prepare("SELECT COUNT(*) as txn_count, COALESCE(SUM(total_amount),0) as revenue FROM sales WHERE DATE(created_at)=CURDATE() AND user_id=?");
$mySalesQ->bind_param("i", $user_id); $mySalesQ->execute();
$mySales    = $mySalesQ->get_result()->fetch_assoc();
$myRevenue  = floatval($mySales['revenue']);
$myTxnCount = intval($mySales['txn_count']);

// Yesterday's sales for comparison
$yestQ = $conn->prepare("SELECT COALESCE(SUM(total_amount),0) as revenue FROM sales WHERE DATE(created_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY) AND user_id=?");
$yestQ->bind_param("i", $user_id); $yestQ->execute();
$yestRevenue = floatval($yestQ->get_result()->fetch_assoc()['revenue']);
$revDiff = $yestRevenue > 0 ? round((($myRevenue - $yestRevenue) / $yestRevenue) * 100, 1) : null;

// Inventory stats
$totalItems      = $conn->query("SELECT SUM(stock) as t FROM products WHERE is_deleted=0")->fetch_assoc()['t'] ?? 0;
$totalValue      = $conn->query("SELECT SUM(stock*price) as t FROM products WHERE is_deleted=0")->fetch_assoc()['t'] ?? 0;
$lowStockCount   = $conn->query("SELECT COUNT(*) as t FROM products WHERE stock>0 AND stock<10 AND is_deleted=0")->fetch_assoc()['t'] ?? 0;
$outOfStockCount = $conn->query("SELECT COUNT(*) as t FROM products WHERE stock<=0 AND is_deleted=0")->fetch_assoc()['t'] ?? 0;
$memberCount     = $conn->query("SELECT COUNT(*) as t FROM customers")->fetch_assoc()['t'] ?? 0;

// All sales today (store-wide) for context
$storeSalesQ = $conn->query("SELECT COUNT(*) as txn_count, COALESCE(SUM(total_amount),0) as revenue FROM sales WHERE DATE(created_at)=CURDATE()");
$storeSales  = $storeSalesQ->fetch_assoc();
$storeTxn    = intval($storeSales['txn_count']);
$storeRev    = floatval($storeSales['revenue']);

// Notifications (stock alerts)
$products_q  = $conn->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id=c.cat_id WHERE p.is_deleted=0 ORDER BY p.name ASC");
$productList = []; while ($row = $products_q->fetch_assoc()) { $productList[] = $row; }
$notifications = []; $criticalProducts = []; $lowStockProducts = [];
foreach ($productList as $p) {
    if ($p['stock'] <= 0)     { $notifications[] = ["icon"=>"bx-error-circle","text"=>$p['name'],"sub"=>"Out of stock","type"=>"critical","prod_id"=>$p['prod_id']]; $criticalProducts[] = $p['name']; }
    elseif ($p['stock'] < 10) { $notifications[] = ["icon"=>"bx-alarm-exclamation","text"=>$p['name'],"sub"=>$p['stock']." units left","type"=>"low","prod_id"=>$p['prod_id']]; $lowStockProducts[] = $p['name']; }
}
$isCritical = count($criticalProducts) > 0 || count($lowStockProducts) > 0;
$alertCount = count($criticalProducts) + count($lowStockProducts);

// Recent transactions (last 5 by this cashier)
$recentQ = $conn->prepare("SELECT s.sale_id, s.total_amount, s.created_at, COUNT(si.item_id) as items FROM sales s LEFT JOIN sale_items si ON s.sale_id=si.sale_id WHERE s.user_id=? GROUP BY s.sale_id ORDER BY s.created_at DESC LIMIT 5");
$recentQ->bind_param("i", $user_id); $recentQ->execute();
$recentTxns = $recentQ->get_result()->fetch_all(MYSQLI_ASSOC);

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/><meta name="viewport" content="width=device-width,initial-scale=1.0"/>
<title>TradeAvenue | Cashier</title>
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
  --mbg:#fff; --sh:0 4px 18px rgba(0,0,0,.10); --shl:0 10px 38px rgba(0,0,0,.15);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;transition:background-color .28s,border-color .28s,color .28s,box-shadow .28s;}
@keyframes pulse{0%,100%{opacity:1;}50%{opacity:.4;}}
@keyframes mPop{from{opacity:0;transform:scale(.93) translateY(14px);}to{opacity:1;transform:scale(1) translateY(0);}}
@keyframes countUp{from{opacity:0;transform:translateY(6px);}to{opacity:1;transform:translateY(0);}}

body{font-family:'Inter',sans-serif;background:var(--bg);background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%);color:var(--tx);height:100vh;overflow:hidden;display:flex;flex-direction:column;font-size:15px;line-height:1.5;}
.lft,.rgt{transition:zoom .15s ease,background-color .28s,border-color .28s,color .28s;}
html.fs-n2 .lft,html.fs-n2 .rgt{zoom:0.82;}
html.fs-n1 .lft,html.fs-n1 .rgt{zoom:0.91;}
html.fs-1 .lft,html.fs-1 .rgt{zoom:1.08;}
html.fs-2 .lft,html.fs-2 .rgt{zoom:1.15;}
html.fs-3 .lft,html.fs-3 .rgt{zoom:1.22;}
html.fs-4 .lft,html.fs-4 .rgt{zoom:1.30;}
.topbar,.ov,.rlov,.drop{zoom:1 !important;}

/* ── TOPBAR ── */
.topbar{display:flex;align-items:center;justify-content:space-between;padding:14px 30px;border-bottom:1px solid var(--bd);background:var(--sf);flex-shrink:0;gap:14px;}
.pg{display:flex;align-items:center;gap:11px;}
.av{width:42px;height:42px;border-radius:50%;background:var(--G);border:2px solid var(--GB);cursor:pointer;overflow:hidden;flex-shrink:0;transition:.2s;}
.av:hover{transform:scale(1.08);border-color:var(--G);}
.av img{width:100%;height:100%;object-fit:cover;}
.pname{font-size:15px;font-weight:700;color:var(--tx);}
.prole{font-size:12px;color:var(--tx2);font-weight:500;margin-top:1px;}
.tbc{display:flex;align-items:center;gap:9px;flex-wrap:nowrap;}
.spill{display:flex;align-items:center;gap:8px;padding:7px 16px;border-radius:30px;background:var(--GL);border:1px solid var(--GB);}
.sdot{width:7px;height:7px;border-radius:50%;background:var(--G);animation:pulse 2s infinite;flex-shrink:0;}
.slbl{font-size:11px;font-weight:700;color:var(--tx2);text-transform:uppercase;letter-spacing:.9px;}
.chip{display:flex;align-items:center;gap:6px;padding:6px 13px;border-radius:30px;background:var(--card);border:1px solid var(--bd);font-size:13px;font-weight:600;color:var(--tx2);white-space:nowrap;}
.chip i{font-size:15px;}
.ai{display:flex;gap:6px;align-items:center;position:relative;}
.nb{background:none;border:1px solid transparent;color:var(--tx2);font-size:20px;cursor:pointer;width:38px;height:38px;border-radius:9px;display:flex;align-items:center;justify-content:center;transition:.18s;position:relative;}
.nb:hover{color:var(--G);background:var(--GL);border-color:var(--GB);}
.nbdg{position:absolute;top:5px;right:5px;width:8px;height:8px;background:var(--D);border-radius:50%;border:2px solid var(--sf);}

/* ── DROPDOWNS ── */
.drop{position:absolute;top:44px;right:0;width:306px;background:var(--mbg);border:1px solid var(--bd);border-radius:var(--r);display:none;flex-direction:column;z-index:1200;box-shadow:var(--shl);overflow:hidden;}
.drop.on{display:flex;}
.ddhd{padding:12px 16px;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;border-bottom:1px solid var(--bd);color:var(--tx2);display:flex;align-items:center;justify-content:space-between;}
.ddhd span{color:var(--G);}
.ddi{padding:12px 18px;display:flex;align-items:center;gap:11px;color:var(--tx2);text-decoration:none;font-size:14px;font-weight:500;transition:.15s;}
.ddi:hover{background:var(--GL);color:var(--tx);}
.ni{display:flex;align-items:center;gap:10px;padding:10px 14px;text-decoration:none;border-bottom:1px solid var(--bd);transition:background .15s;}
.ni:last-child{border-bottom:none;}
.ni:hover{background:var(--cardH);}
.ni:hover .nia{opacity:1;transform:translateX(0);}
.niw{width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
.niw.critical{background:var(--DL);border:1px solid var(--DB);color:var(--D);}
.niw.low{background:var(--YL);border:1px solid var(--YB);color:var(--Y);}
.niw.ok{background:var(--GL);border:1px solid var(--GB);color:var(--G);}
.nit{flex:1;min-width:0;}
.nin{font-size:13px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.nis{font-size:11px;color:var(--tx2);margin-top:1px;}
.nia{font-size:15px;color:var(--tx3);opacity:0;transform:translateX(-4px);transition:.15s;flex-shrink:0;}
.nscroll{max-height:270px;overflow-y:auto;}
.nscroll::-webkit-scrollbar{width:3px;}
.nscroll::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}
.nft{padding:9px 14px;border-top:1px solid var(--bd);}
.nft a{display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;font-weight:600;color:var(--G);text-decoration:none;padding:7px;border-radius:8px;transition:background .15s;}
.nft a:hover{background:var(--GL);}
.sd-fs{padding:14px 18px 12px;border-bottom:1px solid var(--bd);}

/* ── MODALS ── */
.ov{position:fixed;inset:0;background:rgba(0,0,0,.72);display:none;justify-content:center;align-items:center;z-index:3000;backdrop-filter:blur(8px);}
.ov.on{display:flex;}
.mbox{background:var(--mbg);border:1px solid var(--bd);border-radius:18px;width:340px;overflow:hidden;box-shadow:var(--shl);animation:mPop .28s cubic-bezier(.34,1.56,.64,1);text-align:center;}
.miz{padding:28px 22px 14px;background:linear-gradient(160deg,rgba(245,158,11,.07) 0%,transparent 60%);}
.mring{width:56px;height:56px;border-radius:50%;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;font-size:24px;background:var(--YL);border:2px solid var(--YB);color:var(--Y);}
.mbox h4{font-size:17px;font-weight:700;color:var(--tx);margin-bottom:6px;}
.mbox p{font-size:14px;color:var(--tx2);line-height:1.5;padding:0 6px;}
.mbtns{display:flex;gap:10px;padding:14px 20px 20px;}
.mb{flex:1;padding:11px;border-radius:9px;border:none;cursor:pointer;font-weight:700;font-size:14px;font-family:'Inter',sans-serif;display:flex;align-items:center;justify-content:center;gap:6px;}
.mby{background:var(--G);color:#fff;}
.mby:hover{filter:brightness(1.12);}
.mbn{background:var(--card);color:var(--tx2);border:1px solid var(--bd)!important;}
.mbn:hover{background:var(--sf2);color:var(--tx);}
.pmv{background:var(--mbg);width:320px;border-radius:20px;border:1px solid var(--bd);overflow:hidden;box-shadow:var(--shl);animation:mPop .28s cubic-bezier(.34,1.56,.64,1);}
.pmb{height:72px;background:linear-gradient(135deg,#0d4f0e 0%,#168217 50%,#1fa820 100%);}
.pmbody{padding:0 24px 22px;text-align:center;}
.pav{width:78px;height:78px;border-radius:50%;border:4px solid var(--mbg);overflow:hidden;position:relative;cursor:pointer;margin:-39px auto 12px;box-shadow:0 4px 16px rgba(0,0,0,.3);}
.pav img{width:100%;height:100%;object-fit:cover;}
.avh{position:absolute;bottom:0;width:100%;background:rgba(0,0,0,.6);font-size:9px;color:#fff;padding:3px 0;opacity:0;transition:opacity .2s;text-align:center;}
.pav:hover .avh{opacity:1;}
.pmbody h2{font-size:17px;font-weight:700;color:var(--tx);margin-bottom:4px;}
.pbdg{display:inline-flex;align-items:center;gap:5px;padding:3px 11px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;margin-bottom:16px;background:var(--GL);color:var(--G);border:1px solid var(--GB);}
.pcl{width:100%;padding:10px;border-radius:9px;border:1px solid var(--bd);background:var(--card);color:var(--tx2);font-size:14px;font-weight:600;cursor:pointer;font-family:'Inter',sans-serif;}
.pcl:hover{background:var(--sf2);color:var(--tx);}
.rlov{position:fixed;inset:0;background:rgba(0,0,0,.65);display:none;flex-direction:column;justify-content:center;align-items:center;z-index:4000;backdrop-filter:blur(6px);}
.rlov.on{display:flex;}

/* ── SIDEBAR ── */
.nav-sidebar{position:fixed;top:0;left:0;width:70px;height:100vh;background:var(--sf);backdrop-filter:blur(12px);z-index:900;display:flex;flex-direction:column;gap:8px;border-right:1px solid var(--bd);overflow-y:auto;overflow-x:hidden;white-space:nowrap;scrollbar-width:none;transition:width .3s cubic-bezier(.4,0,.2,1),background-color .28s,border-color .28s!important;}
.nav-sidebar::-webkit-scrollbar{display:none;}
.nav-sidebar::before{content:"";position:absolute;right:0;top:0;height:100%;width:2px;background:linear-gradient(to bottom,transparent,var(--G),transparent);opacity:.8;z-index:10000;pointer-events:none;}
.nav-sidebar:hover{width:240px;border-right:1px solid var(--G);box-shadow:10px 0 30px rgba(0,0,0,.5);}
.sidebar-logo{display:flex;align-items:center;padding:20px 23px;height:70px;margin-bottom:10px;}
.sidebar-logo img{width:24px;min-width:24px;filter:drop-shadow(0 0 5px var(--G));}
.nav-label{opacity:0;margin-left:18px;font-size:14px;font-weight:500;letter-spacing:.5px;color:inherit;transition:opacity .2s ease!important;}
.nav-sidebar:hover .nav-label{opacity:1;}
.sidebar-item{width:100%;height:50px;display:flex;align-items:center;padding:0 23px;text-decoration:none;color:var(--tx2);transition:all .2s;position:relative;}
.sidebar-item i{font-size:22px;min-width:24px;text-align:center;}
.sidebar-item.active{color:var(--G);background:var(--GL);}
.sidebar-item.active::after{content:"";position:absolute;left:0;width:3px;height:60%;background:var(--G);box-shadow:0 0 8px var(--GB);border-radius:0 4px 4px 0;}
.sidebar-item:hover{color:var(--G);background:var(--GL);}

/* ── LAYOUT ── */
.wrap{display:flex;flex:1;min-height:0;padding-left:70px;}
.dbb{flex:1;min-height:0;display:grid;grid-template-columns:1fr 320px;overflow:hidden;}
.lft{overflow-y:auto;padding:26px 26px 26px 30px;display:flex;flex-direction:column;gap:26px;}
.lft::-webkit-scrollbar{width:4px;}
.lft::-webkit-scrollbar-thumb{background:var(--bd);border-radius:4px;}
.rgt{border-left:1px solid var(--bd);overflow-y:auto;padding:22px 20px;display:flex;flex-direction:column;gap:24px;background:var(--sf);}
.rgt::-webkit-scrollbar{width:3px;}
.rgt::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}

/* ── SECTION LABELS ── */
.sl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:var(--tx2);display:flex;align-items:center;gap:7px;margin-bottom:13px;}
.sl i{font-size:14px;color:var(--G);}
.rpl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1.1px;color:var(--tx2);display:flex;align-items:center;gap:6px;margin-bottom:10px;}
.rpl i{font-size:14px;color:var(--G);}

/* ── KPI CARDS ── */
.krow{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;}
.kpi{background:var(--card);border:1px solid var(--bd);border-radius:var(--r);padding:20px;display:flex;flex-direction:column;gap:5px;transition:.2s;}
.kpi:hover{background:var(--cardH);border-color:var(--bdH);}
.kl{font-size:12px;font-weight:600;color:var(--tx2);text-transform:uppercase;letter-spacing:.7px;}
.kv{font-size:28px;font-weight:800;color:var(--tx);line-height:1.1;animation:countUp .5s ease both;}
.ks{font-size:13px;color:var(--tx2);display:flex;align-items:center;gap:4px;}
.ks.up{color:var(--G);}
.ks.dn{color:var(--D);}
.ks.warn{color:var(--Y);}
.ks.crit{color:var(--D);}

/* ── POS HERO CARD ── */
.cpos{grid-column:span 2;background:linear-gradient(135deg,rgba(22,130,23,.18) 0%,rgba(22,130,23,.05) 100%);border:1.5px solid var(--GB);border-radius:var(--r);padding:24px 22px;text-decoration:none;color:inherit;display:flex;flex-direction:column;justify-content:space-between;min-height:178px;position:relative;overflow:hidden;transition:.22s;}
.cpos::after{content:'';position:absolute;right:-28px;top:-28px;width:110px;height:110px;border-radius:50%;background:rgba(22,130,23,.06);pointer-events:none;}
.cpos:hover{border-color:var(--G);background:linear-gradient(135deg,rgba(22,130,23,.28) 0%,rgba(22,130,23,.10) 100%);transform:translateY(-2px);box-shadow:0 0 0 3px rgba(22,130,23,.09),var(--sh);}
.cpos .ci{width:48px;height:48px;border-radius:12px;background:var(--GL);border:1px solid var(--GB);display:flex;align-items:center;justify-content:center;font-size:22px;color:var(--G);margin-bottom:14px;}
.cpos h3{font-size:19px;font-weight:800;color:var(--tx);margin-bottom:5px;}
.cpos p{font-size:13px;color:var(--tx2);line-height:1.55;}
.cpos .arr{display:flex;align-items:center;gap:5px;font-size:12px;font-weight:700;color:var(--G);margin-top:14px;text-transform:uppercase;letter-spacing:.5px;}

/* ── NAV CARDS ── */
.ng{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;}
.nc{background:var(--card);border:1px solid var(--bd);border-radius:var(--r);padding:15px 14px;text-decoration:none;color:inherit;display:flex;align-items:center;gap:12px;transition:.18s;}
.nc:hover{background:var(--cardH);border-color:var(--bdH);transform:translateY(-1px);}
.nci{width:40px;height:40px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:19px;flex-shrink:0;}
.nh4{font-size:14px;font-weight:700;color:var(--tx);margin-bottom:2px;}
.np{font-size:12px;color:var(--tx2);}
.icG{background:var(--GL);border:1px solid var(--GB);color:var(--G);}
.icB{background:var(--BL);border:1px solid var(--BB);color:var(--B);}
.icY{background:var(--YL);border:1px solid var(--YB);color:var(--Y);}
.icR{background:var(--DL);border:1px solid var(--DB);color:var(--D);}
.icD{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.11);color:var(--tx2);}
body.light-mode .icD{background:rgba(0,0,0,.05);border-color:rgba(0,0,0,.11);}

/* ── RIGHT PANEL ── */
.sbn{border-radius:var(--r);padding:14px 16px;display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit;transition:.18s;}
.sbn.alert{background:var(--DL);border:1px solid var(--DB);}
.sbn.ok{background:var(--GL);border:1px solid var(--GB);}
.sbn:hover{filter:brightness(1.06);}
.sbi{font-size:24px;flex-shrink:0;}
.sbi.a{color:var(--D);} .sbi.o{color:var(--G);}
.sbt{font-size:14px;font-weight:700;color:var(--tx);}
.sbs{font-size:12px;color:var(--tx2);margin-top:2px;}
.sba{font-size:20px;color:var(--tx3);margin-left:auto;flex-shrink:0;}
.rlist{display:flex;flex-direction:column;gap:8px;}
.ri{background:var(--card);border:1px solid var(--bd);border-radius:var(--rs);padding:10px 12px;display:flex;align-items:center;gap:10px;transition:.15s;}
.ri:hover{background:var(--cardH);}
.ricon{width:32px;height:32px;border-radius:7px;background:var(--card);border:1px solid var(--bd);display:flex;align-items:center;justify-content:center;font-size:14px;color:var(--tx2);flex-shrink:0;}
.ribody{flex:1;min-width:0;}
.rt{font-size:13px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.rs2{font-size:11px;color:var(--tx2);margin-top:1px;}
.rv{font-size:12px;font-weight:700;flex-shrink:0;padding:2px 8px;border-radius:6px;}
.rv.crit{background:var(--DL);color:var(--D);border:1px solid var(--DB);}
.rv.warn{background:var(--YL);color:var(--Y);border:1px solid var(--YB);}
.rv.ok{background:var(--GL);color:var(--G);border:1px solid var(--GB);}
.nd{font-size:13px;color:var(--tx3);text-align:center;padding:16px 0;}
.sbar-wrap{width:100%;height:4px;background:var(--bd);border-radius:2px;margin-top:6px;overflow:hidden;}
.sbar{height:100%;border-radius:2px;transition:width .4s ease;}

/* ── MY SALES STRIP ── */
.sales-strip{background:linear-gradient(135deg,rgba(22,130,23,.13) 0%,rgba(22,130,23,.04) 100%);border:1.5px solid var(--GB);border-radius:var(--r);padding:20px 22px;display:flex;align-items:center;gap:20px;}
.ss-icon{width:52px;height:52px;border-radius:12px;background:var(--GL);border:1px solid var(--GB);display:flex;align-items:center;justify-content:center;font-size:24px;color:var(--G);flex-shrink:0;}
.ss-body{flex:1;min-width:0;}
.ss-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--tx2);margin-bottom:4px;}
.ss-val{font-size:26px;font-weight:800;color:var(--tx);line-height:1.1;animation:countUp .5s ease both;}
.ss-sub{font-size:13px;color:var(--tx2);margin-top:3px;}
.ss-badge{padding:4px 12px;border-radius:20px;font-size:12px;font-weight:700;flex-shrink:0;}
.ss-badge.up{background:var(--GL);color:var(--G);border:1px solid var(--GB);}
.ss-badge.dn{background:var(--DL);color:var(--D);border:1px solid var(--DB);}
.ss-badge.neu{background:var(--card);color:var(--tx2);border:1px solid var(--bd);}
</style>
</head>
<body>
<?php
// Inline theme script
echo "<script>if(localStorage.getItem('theme')==='light')document.body.classList.add('light-mode');</script>";
?>

<!-- Photo upload confirm modal -->
<div id="upModal" class="ov" onclick="if(event.target===this)cancelUpload()">
  <div class="mbox">
    <div class="miz"><div class="mring"><i class='bx bx-camera'></i></div>
      <h4>Change Profile Photo?</h4><p>This will replace your current profile picture.</p>
    </div>
    <div class="mbtns">
      <button class="mb mbn" onclick="cancelUpload()"><i class='bx bx-x'></i> Cancel</button>
      <button class="mb mby" onclick="executeUpload()"><i class='bx bx-check'></i> Confirm</button>
    </div>
  </div>
</div>

<!-- Profile modal -->
<div id="profModal" class="ov" onclick="if(event.target===this)closeProfileModal()">
  <div class="pmv">
    <div class="pmb"></div>
    <div class="pmbody">
      <form id="pForm" method="POST" enctype="multipart/form-data">
        <div class="pav" onclick="document.getElementById('ppix').click()">
          <img id="avPrev" src="<?php echo $profileImg; ?>" alt="Avatar">
          <div class="avh">Change</div>
          <input type="file" name="profile_pix" id="ppix" style="display:none" onchange="previewAndSubmit()">
        </div>
      </form>
      <h2><?php echo htmlspecialchars($displayName); ?></h2>
      <div class="pbdg"><i class='bx bx-cart'></i> <?php echo htmlspecialchars($roleTitle); ?></div>
      <button class="pcl" onclick="closeProfileModal()">Close Profile</button>
    </div>
  </div>
</div>

<!-- Sidebar -->
<div class="nav-sidebar">
  <div class="sidebar-logo"><img src="images/logo_transparent.png" alt="Logo"><span class="nav-label" style="font-weight:700;color:var(--G);margin-left:15px;">TradeAvenue</span></div>
  <?php
  $role = $_SESSION['role'];
  $dashPage = 'cashierdashboard.php';
  $access = ['pos','inventory','customers'];
  function renderSidebarItem($href,$key,$icon,$label,$current_page,$allowed){
    $isActive = ($current_page===$href)?'active':'';
    if(in_array($key,$allowed)){
      echo "<a href=\"$href\" class=\"sidebar-item $isActive\"><i class='bx $icon'></i><span class=\"nav-label\">$label</span></a>\n";
    } else {
      echo "<span class=\"sidebar-item\" style=\"opacity:.3;cursor:not-allowed;pointer-events:none;\"><i class='bx $icon'></i><span class=\"nav-label\">$label</span></span>\n";
    }
  }
  ?>
  <a href="cashierdashboard.php" class="sidebar-item <?php echo($current_page==='cashierdashboard.php')?'active':''; ?>"><i class='bx bx-home-alt'></i><span class="nav-label">Dashboard</span></a>
  <?php renderSidebarItem('pos.php','pos','bx-cart','POS System',$current_page,$access); ?>
  <?php renderSidebarItem('inventory.php','inventory','bx-package','Inventory',$current_page,$access); ?>
  <?php renderSidebarItem('dss.php','dss','bx-unite','Decision Support',$current_page,$access); ?>
  <?php renderSidebarItem('customers.php','customers','bx-group','Members',$current_page,$access); ?>
  <?php renderSidebarItem('team_portal.php','team_portal','bx-buildings','Team Portal',$current_page,$access); ?>
  <?php renderSidebarItem('reports.php','reports','bx-bar-chart-alt-2','Reports',$current_page,$access); ?>
  <?php renderSidebarItem('performance.php','performance','bx-bulb','Staff Performance',$current_page,$access); ?>
  <?php renderSidebarItem('logs.php','logs','bx-history','System Logs',$current_page,$access); ?>
</div>

<div class="topbar">
  <!-- Left -->
  <div class="pg">
    <div class="av" onclick="openProfileModal()"><img src="<?php echo $profileImg; ?>" alt="P"></div>
    <div><div class="pname"><?php echo htmlspecialchars($displayName); ?></div><div class="prole">Cashier</div></div>
  </div>
  <!-- Center chips -->
  <div class="tbc">
    <div class="spill"><div class="sdot"></div><span class="slbl">Cashier · Active</span></div>
    <div class="chip"><i class='bx bx-time-five'></i><span id="clk">00:00</span></div>
    <div class="chip"><i class='bx bx-cloud' id="wic" style="color:var(--Y);"></i><span id="tmp">--°C</span><span id="wdesc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="chip"><i class='bx bx-battery' id="batic"></i><span id="batlv">--%</span></div>
    <div class="chip"><i class='bx bx-wifi' id="wific" style="color:var(--G);"></i></div>
  </div>
  <!-- Right -->
  <div class="ai">
    <button class="nb" onclick="toggleTheme()"><i class='bx bx-moon' id="thm"></i></button>
    <button class="nb" onclick="tdd('nd')">
      <i class='bx bx-bell'></i>
      <?php if(!empty($notifications)):?><div class="nbdg"></div><?php endif;?>
    </button>
    <div id="nd" class="drop">
      <div class="ddhd">Inventory Alerts<?php if(!empty($notifications)):?><span><?php echo count($notifications); ?> issue<?php echo count($notifications)>1?'s':'';?></span><?php endif;?></div>
      <div class="nscroll">
        <?php if(empty($notifications)):?>
          <a class="ni" style="cursor:default;"><div class="niw ok"><i class='bx bx-check-circle'></i></div><div class="nit"><div class="nin">All stocks are normal</div><div class="nis">No action required</div></div></a>
        <?php else:foreach($notifications as $n):?>
          <a class="ni" href="inventory.php?edit=<?php echo $n['prod_id'];?>"><div class="niw <?php echo $n['type'];?>"><i class='bx <?php echo $n['icon'];?>'></i></div><div class="nit"><div class="nin"><?php echo htmlspecialchars($n['text']);?></div><div class="nis"><?php echo htmlspecialchars($n['sub']);?></div></div><i class='bx bx-chevron-right nia'></i></a>
        <?php endforeach;endif;?>
      </div>
      <?php if(!empty($notifications)):?><div class="nft"><a href="inventory.php"><i class='bx bx-package'></i> View full inventory</a></div><?php endif;?>
    </div>
    <button class="nb" onclick="tdd('sd')"><i class='bx bx-cog'></i></button>
    <div id="sd" class="drop" style="width:320px;">
      <div class="ddhd">Settings</div>
      <div class="sd-fs">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
          <span style="font-size:13px;font-weight:600;color:var(--tx);display:flex;align-items:center;gap:7px;"><i class='bx bx-font-size' style="color:var(--G);"></i> Font Size</span>
          <span id="fontSizeLabel" style="font-size:12px;font-weight:700;color:var(--G);">Default</span>
        </div>
        <div style="display:flex;align-items:center;gap:10px;">
          <span style="font-size:11px;color:var(--tx2);">A</span>
          <input type="range" id="fontSizeSlider" min="-2" max="4" step="1" value="0" style="flex:1;accent-color:var(--G);cursor:pointer;" oninput="applyFontSize(this.value)">
          <span style="font-size:15px;color:var(--tx2);font-weight:600;">A</span>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:10px;color:var(--tx3);margin-top:4px;"><span>Smaller</span><span>Larger</span></div>
        <button onclick="resetFontSize()" style="margin-top:8px;width:100%;padding:6px;background:none;border:1px solid var(--bd);border-radius:7px;color:var(--tx2);font-size:12px;cursor:pointer;font-family:'Inter',sans-serif;transition:.15s;" onmouseover="this.style.borderColor='var(--G)';this.style.color='var(--G)'" onmouseout="this.style.borderColor='var(--bd)';this.style.color='var(--tx2)'">Reset to Default</button>
      </div>
      <a href="javascript:void(0)" onclick="openProfileModal()" class="ddi"><i class='bx bx-user'></i> Profile</a>
      <a href="logout.php" class="ddi"><i class='bx bx-log-out'></i> Log Out</a>
    </div>
  </div>
</div>

<div class="wrap">
<div class="dbb">
  <div class="lft">

    <!-- KPI Row -->
    <div>
      <div class="sl"><i class='bx bx-trending-up'></i> My Performance Today</div>
      <div class="krow">
        <div class="kpi">
          <div class="kl">My Revenue</div>
          <div class="kv" id="kv-rev">₱<?php echo number_format($myRevenue,0); ?></div>
          <div class="ks <?php echo $revDiff===null?'':($revDiff>=0?'up':'dn'); ?>">
            <?php if($revDiff!==null): ?>
              <i class='bx <?php echo $revDiff>=0?'bx-trending-up':'bx-trending-down'; ?>'></i>
              <?php echo ($revDiff>=0?'+':'').number_format($revDiff,1); ?>% vs yesterday
            <?php else: ?>
              <i class='bx bx-minus'></i> No data yesterday
            <?php endif; ?>
          </div>
        </div>
        <div class="kpi">
          <div class="kl">My Transactions</div>
          <div class="kv" id="kv-txn"><?php echo $myTxnCount; ?></div>
          <div class="ks"><i class='bx bx-receipt'></i> today's sales</div>
        </div>
        <div class="kpi">
          <div class="kl">Store Revenue</div>
          <div class="kv">₱<?php echo number_format($storeRev,0); ?></div>
          <div class="ks"><i class='bx bx-store'></i> <?php echo $storeTxn; ?> store txns</div>
        </div>
        <div class="kpi">
          <div class="kl">Stock Alerts</div>
          <div class="kv <?php echo $alertCount>0?'':''; ?>" style="<?php echo $alertCount>0?'color:var(--D);':'color:var(--G);'; ?>"><?php echo $alertCount; ?></div>
          <div class="ks <?php echo $alertCount>0?'crit':''; ?>">
            <i class='bx <?php echo $alertCount>0?'bx-error-circle':'bx-check-shield'; ?>'></i>
            <?php echo $alertCount>0?($outOfStockCount.' out · '.$lowStockCount.' low'):'All stocks OK'; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- My Sales Strip -->
    <div class="sales-strip">
      <div class="ss-icon"><i class='bx bx-receipt'></i></div>
      <div class="ss-body">
        <div class="ss-label">My Sales Today</div>
        <div class="ss-val" id="ss-val">₱<?php echo number_format($myRevenue,2); ?></div>
        <div class="ss-sub" id="ss-sub"><?php echo $myTxnCount; ?> transaction<?php echo $myTxnCount!==1?'s':''; ?> completed</div>
      </div>
      <?php if($revDiff!==null): ?>
      <div class="ss-badge <?php echo $revDiff>=0?'up':'dn'; ?>">
        <i class='bx <?php echo $revDiff>=0?'bx-up-arrow-alt':'bx-down-arrow-alt'; ?>'></i>
        <?php echo ($revDiff>=0?'+':'').number_format($revDiff,1); ?>%
      </div>
      <?php else: ?>
      <div class="ss-badge neu">First day</div>
      <?php endif; ?>
    </div>

    <!-- Quick Access -->
    <div>
      <div class="sl"><i class='bx bx-grid-alt'></i> Quick Access</div>
      <div class="ng">
        <a class="cpos" href="pos.php">
          <div><div class="ci"><i class='bx bx-cart'></i></div><h3>POS System</h3><p>Process transactions, scan items, apply discounts, and manage the checkout flow.</p></div>
          <div class="arr"><i class='bx bx-right-arrow-alt'></i> Open POS</div>
        </a>
        <a class="nc" href="customers.php"><div class="nci icB"><i class='bx bx-group'></i></div><div><div class="nh4">Members</div><div class="np"><?php echo $memberCount; ?> registered</div></div></a>
        <a class="nc" href="inventory.php"><div class="nci icY"><i class='bx bx-package'></i></div><div><div class="nh4">Inventory</div><div class="np"><?php echo number_format($totalItems); ?> units</div></div></a>
        <a class="nc" href="inventory.php?filter=low" style="<?php echo $isCritical?'border-color:var(--DB);background:var(--DL);':''; ?>">
          <div class="nci icR"><i class='bx bx-error-circle'></i></div>
          <div><div class="nh4">Stock Alerts</div><div class="np"><?php echo $alertCount>0?$alertCount.' item'.($alertCount!==1?'s':'').' need attention':'All good'; ?></div></div>
        </a>
        <a class="nc" href="pos.php?new=1"><div class="nci icG"><i class='bx bx-plus-circle'></i></div><div><div class="nh4">New Sale</div><div class="np">Start transaction</div></div></a>
      </div>
    </div>

  </div><!-- /lft -->

  <div class="rgt">

    <!-- Stock Status -->
    <div>
      <div class="rpl"><i class='bx bx-package'></i> Stock Status</div>
      <a href="inventory.php" class="sbn <?php echo $isCritical?'alert':'ok'; ?>">
        <i class='bx <?php echo $isCritical?'bx-error-circle':'bx-check-shield'; ?> sbi <?php echo $isCritical?'a':'o'; ?>'></i>
        <div>
          <?php if($isCritical): ?>
            <div class="sbt"><?php echo $alertCount; ?> Stock Alert<?php echo $alertCount>1?'s':''; ?></div>
            <div class="sbs"><?php echo $outOfStockCount; ?> out &nbsp;·&nbsp; <?php echo $lowStockCount; ?> low</div>
          <?php else: ?>
            <div class="sbt">All Stocks Healthy</div>
            <div class="sbs">No action required &nbsp;·&nbsp; ₱<?php echo number_format($totalValue,0); ?> value</div>
          <?php endif; ?>
        </div>
        <i class='bx bx-chevron-right sba'></i>
      </a>
    </div>

    <!-- Recent Transactions -->
    <div>
      <div class="rpl"><i class='bx bx-receipt'></i> My Recent Transactions</div>
      <?php if(empty($recentTxns)): ?>
        <div class="nd">No transactions yet today.</div>
      <?php else: ?>
        <div class="rlist">
          <?php foreach($recentTxns as $txn):
            $t = new DateTime($txn['created_at']);
          ?>
          <div class="ri">
            <div class="ricon icG" style="background:var(--GL);border-color:var(--GB);color:var(--G);"><i class='bx bx-receipt'></i></div>
            <div class="ribody">
              <div class="rt">Sale #<?php echo $txn['sale_id']; ?></div>
              <div class="rs2"><?php echo $txn['items']; ?> item<?php echo $txn['items']!=1?'s':''; ?> · <?php echo $t->format('h:i A'); ?></div>
            </div>
            <div class="rv ok">₱<?php echo number_format($txn['total_amount'],0); ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Inventory Value -->
    <div>
      <div class="rpl"><i class='bx bx-dollar-circle'></i> Inventory Summary</div>
      <div class="rlist">
        <div class="ri">
          <div class="ricon" style="background:var(--GL);border-color:var(--GB);color:var(--G);"><i class='bx bx-package'></i></div>
          <div class="ribody"><div class="rt">Total Units</div><div class="rs2">across all products</div></div>
          <div class="rv ok"><?php echo number_format($totalItems); ?></div>
        </div>
        <div class="ri">
          <div class="ricon" style="background:var(--BL);border-color:var(--BB);color:var(--B);"><i class='bx bx-money'></i></div>
          <div class="ribody"><div class="rt">Inventory Value</div><div class="rs2">total stock worth</div></div>
          <div class="rv ok" style="background:var(--BL);color:var(--B);border-color:var(--BB);">₱<?php echo number_format($totalValue,0); ?></div>
        </div>
        <div class="ri">
          <div class="ricon" style="background:var(--BL);border-color:var(--BB);color:var(--B);"><i class='bx bx-group'></i></div>
          <div class="ribody"><div class="rt">Members</div><div class="rs2">registered customers</div></div>
          <div class="rv ok" style="background:var(--BL);color:var(--B);border-color:var(--BB);"><?php echo number_format($memberCount); ?></div>
        </div>
        <?php if($lowStockCount>0): ?>
        <div class="ri">
          <div class="ricon" style="background:var(--YL);border-color:var(--YB);color:var(--Y);"><i class='bx bx-alarm-exclamation'></i></div>
          <div class="ribody"><div class="rt">Low Stock</div><div class="rs2">below 10 units</div></div>
          <div class="rv warn"><?php echo $lowStockCount; ?></div>
        </div>
        <?php endif; ?>
        <?php if($outOfStockCount>0): ?>
        <div class="ri">
          <div class="ricon" style="background:var(--DL);border-color:var(--DB);color:var(--D);"><i class='bx bx-error-circle'></i></div>
          <div class="ribody"><div class="rt">Out of Stock</div><div class="rs2">needs restocking</div></div>
          <div class="rv crit"><?php echo $outOfStockCount; ?></div>
        </div>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /rgt -->
</div>
</div>

<script>
function previewAndSubmit(){if(document.getElementById('ppix').files[0])document.getElementById('upModal').classList.add('on');}
function executeUpload(){const f=document.getElementById('ppix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('avPrev').src=e.target.result;};r.readAsDataURL(f);document.getElementById('upModal').classList.remove('on');document.getElementById('pForm').submit();}}
function cancelUpload(){document.getElementById('ppix').value='';document.getElementById('upModal').classList.remove('on');}
function openProfileModal(){document.getElementById('profModal').classList.add('on');}
function closeProfileModal(){document.getElementById('profModal').classList.remove('on');}

// Live sales refresh
function refreshSales(){
  fetch('get_my_sales.php').then(r=>r.json()).then(d=>{
    const rev=parseFloat(d.revenue)||0;
    const txn=parseInt(d.txn_count)||0;
    const fmt=v=>v.toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});
    document.getElementById('kv-rev').innerText='₱'+rev.toLocaleString('en-PH',{maximumFractionDigits:0});
    document.getElementById('kv-txn').innerText=txn;
    document.getElementById('ss-val').innerText='₱'+fmt(rev);
    document.getElementById('ss-sub').innerText=txn+' transaction'+(txn!==1?'s':'')+' completed';
  }).catch(()=>{});
}
setInterval(refreshSales,60000);

async function getLiveWeather(){try{const r=await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");const d=await r.json();document.getElementById('tmp').innerText=Math.round(d.current_weather.temperature)+'°C';const wm={0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};document.getElementById('wdesc').innerText=wm[d.current_weather.weathercode]||"Cloudy";const h=new Date().getHours();const ic=document.getElementById('wic');ic.className=h>=6&&h<18?'bx bxs-sun':'bx bxs-moon';ic.style.color=h>=6&&h<18?'var(--Y)':'#94a3b8';}catch(e){}}
function updateClock(){const n=new Date();document.getElementById('clk').innerText=n.getHours().toString().padStart(2,'0')+':'+n.getMinutes().toString().padStart(2,'0');}
function updateStatus(){const el=document.getElementById('wific');el.className=navigator.onLine?'bx bx-wifi':'bx bx-wifi-off';el.style.color=navigator.onLine?'var(--G)':'var(--D)';}
window.addEventListener('DOMContentLoaded',()=>{
  getLiveWeather();setInterval(getLiveWeather,600000);
  updateClock();setInterval(updateClock,1000);
  updateStatus();window.addEventListener('online',updateStatus);window.addEventListener('offline',updateStatus);
  if('getBattery'in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('batlv').innerText=l+'%';const ic=document.getElementById('batic');ic.className=b.charging?'bx bx-battery-charging':(l<=20?'bx bx-battery-low':l<=60?'bx bx-battery':'bx bx-battery-full');ic.style.color=b.charging?'var(--G)':(l<=20?'var(--D)':'');};u();b.addEventListener('levelchange',u);b.addEventListener('chargingchange',u);});}
});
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