<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

$allowedRoles = ['admin','cashier','stocker'];
if(!isset($_SESSION['role'])||!in_array($_SESSION['role'],$allowedRoles)){header("Location: Login.php");exit();}

$displayName=$_SESSION['full_name']; $userRole=$_SESSION['role']; $roleTitle=ucfirst($userRole);
$totalItems=$conn->query("SELECT SUM(stock) as t FROM products WHERE is_deleted=0")->fetch_assoc()['t']??0;
$lowStockCount=$conn->query("SELECT COUNT(*) as c FROM products WHERE stock<10 AND is_deleted=0")->fetch_assoc()['c'];
$totalValue=$conn->query("SELECT SUM(stock*price) as v FROM products WHERE is_deleted=0")->fetch_assoc()['v']??0;

$user_id=$_SESSION['user_id'];
$uq=$conn->prepare("SELECT profile_image FROM users WHERE user_id=?");
$uq->bind_param("i",$user_id); $uq->execute();
if($ur=$uq->get_result()->fetch_assoc()) $_SESSION['profile_image']=$ur['profile_image'];
$profileImg=!empty($_SESSION['profile_image'])?$_SESSION['profile_image']:"https://ui-avatars.com/api/?name=".urlencode($displayName)."&background=168217&color=fff";

if($_SERVER['REQUEST_METHOD']=='POST'&&isset($_FILES['profile_pix'])){
    $td="uploads/"; if(!file_exists($td)) mkdir($td,0777,true);
    $ext=pathinfo($_FILES["profile_pix"]["name"],PATHINFO_EXTENSION);
    $tf=$td."profile_".$_SESSION['user_id'].".".$ext;
    if(move_uploaded_file($_FILES["profile_pix"]["tmp_name"],$tf)){
        $s=$conn->prepare("UPDATE users SET profile_image=? WHERE user_id=?");
        $s->bind_param("si",$tf,$_SESSION['user_id']); $s->execute();
        $_SESSION['profile_image']=$tf;
    }
}

$categories=$conn->query("SELECT * FROM categories ORDER BY name ASC");
$products=$conn->query("SELECT p.*,c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id=c.cat_id WHERE p.is_deleted=0 ORDER BY p.name ASC");
$productList=[]; while($r=$products->fetch_assoc()) $productList[]=$r;

$archivedProducts=$conn->query("SELECT p.*,c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id=c.cat_id WHERE p.is_deleted=1 ORDER BY p.name ASC");
$archiveList=[]; while($r=$archivedProducts->fetch_assoc()) $archiveList[]=$r;

$notifications=[];
foreach($productList as $p){
    if($p['stock']<=0) $notifications[]=["icon"=>"bx-error-circle","text"=>$p['name'],"sub"=>"Out of stock","type"=>"critical","prod_id"=>$p['prod_id']];
    elseif($p['stock']<10) $notifications[]=["icon"=>"bx-alarm-exclamation","text"=>$p['name'],"sub"=>$p['stock']." units left","type"=>"low","prod_id"=>$p['prod_id']];
}

$current_page=basename($_SERVER['PHP_SELF']);
$calendarNotesJson='{}';
$notesResult=$conn->query("SELECT note_date,note_text FROM calendar_notes");
$notesArr=[];
if($notesResult){ while($r=$notesResult->fetch_assoc()) $notesArr[$r['note_date']]=$r['note_text']; $calendarNotesJson=json_encode($notesArr); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TradeAvenue | Inventory</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<style>
:root{
  /* ── Shared design tokens (mirrors POS / admindashboard) ── */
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
  /* Legacy aliases so existing component CSS keeps working */
  --xbox-green:#168217;
  --bg-dark:#070a07;
  --card-bg:rgba(255,255,255,0.044); --card-border:rgba(255,255,255,0.085);
  --text-main:#f0f0f0; --text-dim:rgba(255,255,255,0.65); --text-muted:rgba(255,255,255,0.38);
  --danger:#f04040; --bg-gradient-color:rgba(22,130,23,0.09);
  --input-bg:#161c16; --input-border:rgba(255,255,255,0.12);
  --modal-bg:#0d110d; --surface-1:#161c16; --surface-2:#1e261e; --surface-3:#2a342a;
  --sidebar-bg:#0d110d; --cal-day-bg:rgba(255,255,255,0.02);
  --font-display:'Poppins',sans-serif;
  --font-body:'Poppins',sans-serif;
  --font-mono:'Poppins',sans-serif;
}
body.light-mode{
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
  /* Legacy aliases */
  --bg-dark:#eff1ef;
  --card-bg:rgba(0,0,0,.034); --card-border:rgba(0,0,0,.095);
  --text-main:#0e1a0e; --text-dim:#3a4f3a; --text-muted:#7a907a;
  --danger:#c92a2a; --bg-gradient-color:rgba(22,130,23,0.05);
  --input-bg:#ffffff; --input-border:rgba(0,0,0,0.15);
  --modal-bg:#ffffff; --surface-1:#e8ece8; --surface-2:#dde2dd; --surface-3:#ccd2cc;
  --sidebar-bg:#fff; --cal-day-bg:rgba(0,0,0,0.03);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;transition:background-color .35s ease,border-color .35s ease,color .35s ease,box-shadow .35s ease;}
.archive-drawer{transition:transform .4s cubic-bezier(.4,0,.2,1),background-color .35s ease!important;}
.archive-card{transition:border-color .35s ease,transform .2s,box-shadow .2s,background-color .35s ease!important;}
.product-card{transition:background-color .35s ease,border-color .35s ease,box-shadow .2s!important;}
.product-card .card-img-container img{transition:transform .3s ease!important;}
.toast{transition:none!important;}
body{
  font-family:var(--font-body);
  background:var(--bg);
  background-image:radial-gradient(ellipse 55% 38% at 0% 0%,var(--bg-gradient-color) 0%,transparent 68%);
  color:var(--text-main);min-height:100vh;overflow-x:hidden;padding-left:70px;
}

/* ── FONT SIZE SCALING ──
   Only the content-wrapper (product grid + stat cards) zooms.
   Sidebar filter, topbar, nav, and all modals are always unaffected. ── */
.content-wrapper { transition:zoom 0.15s ease, background-color 0.35s ease, border-color 0.35s ease, color 0.35s ease; }
html.fs-n2 .content-wrapper { zoom:0.82; }
html.fs-n1 .content-wrapper { zoom:0.91; }
html.fs-1  .content-wrapper { zoom:1.08; }
html.fs-2  .content-wrapper { zoom:1.15; }
html.fs-3  .content-wrapper { zoom:1.22; }
html.fs-4  .content-wrapper { zoom:1.30; }
/* These must never zoom */
.nav-sidebar, .side-filter, .topbar,
.modal, .modal-overlay, .confirm-overlay, #archiveModal,
.calendar-modal, #archiveSuccessModal { zoom:1 !important; }
.modal-content,.confirm-box,.profile-modal,.calendar-window{background:var(--modal-bg)!important;color:var(--text-main)!important;border:1px solid var(--card-border)!important;}
.modal-content input,.modal-content textarea,.modal-content select,.calendar-window textarea{background:var(--input-bg)!important;color:var(--text-main)!important;border:1px solid var(--input-border)!important;}
.product-card h3{width:80%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;pointer-events:none;}
.action-buttons{position:relative;z-index:10;}
.action-buttons i{cursor:pointer;padding:5px;}

/* ── SIDEBAR ── */
.nav-sidebar{position:fixed;top:0;left:0;width:70px;height:100vh;background:var(--sf);backdrop-filter:blur(12px);z-index:900;display:flex;flex-direction:column;gap:8px;border-right:1px solid var(--bd);overflow-y:auto;overflow-x:hidden;white-space:nowrap;scrollbar-width:none;}
.nav-sidebar::-webkit-scrollbar{display:none;}
.nav-sidebar::before{content:"";position:absolute;right:0;top:0;height:100%;width:2px;background:linear-gradient(to bottom,transparent,var(--xbox-green),transparent);opacity:.8;z-index:10000;pointer-events:none;}
.nav-sidebar:hover{width:240px;border-right:1px solid var(--G);box-shadow:10px 0 30px rgba(0,0,0,.5);}
.sidebar-logo{display:flex;align-items:center;padding:20px 23px;height:70px;margin-bottom:10px;}
.sidebar-logo img{width:24px;min-width:24px;filter:drop-shadow(0 0 5px var(--xbox-green));}
.sidebar-item{width:100%;height:50px;display:flex;align-items:center;padding:0 23px;text-decoration:none;color:var(--tx2);transition:all .2s;position:relative;}
.sidebar-item i{font-size:22px;min-width:24px;text-align:center;}
.nav-label{opacity:0;margin-left:18px;font-size:14px;font-weight:500;letter-spacing:.5px;color:inherit;}
.nav-sidebar:hover .nav-label{opacity:1;}
.sidebar-item.active{color:var(--G);background:var(--GL);}
.sidebar-item.active::after{content:"";position:absolute;left:0;width:3px;height:60%;background:var(--G);box-shadow:0 0 8px var(--GB);border-radius:0 4px 4px 0;}
.sidebar-item:hover{color:var(--G);background:var(--GL);}

/* ── TOPBAR — POS style ── */
.topbar{display:flex;align-items:center;justify-content:space-between;padding:14px 30px;border-bottom:1px solid var(--bd);background:var(--sf);flex-shrink:0;gap:14px;}
.profile-group{display:flex;align-items:center;gap:11px;}
.avatar-slot{width:42px;height:42px;border-radius:50%;background:var(--G);border:2px solid var(--GB);cursor:pointer;overflow:hidden;flex-shrink:0;transition:.2s;}
.avatar-slot:hover{transform:scale(1.08);border-color:var(--G);}
.avatar-slot img{width:100%;height:100%;object-fit:cover;}
.profile-name{font-size:15px;font-weight:700;color:var(--tx);}
.profile-role{font-size:12px;color:var(--tx2);font-weight:500;margin-top:1px;}
/* Center chip cluster */
.tbc{display:flex;align-items:center;gap:9px;flex-wrap:nowrap;}
/* Inventory activity pill */
.spill{display:flex;align-items:center;gap:8px;padding:7px 16px;border-radius:30px;background:var(--GL);border:1px solid var(--GB);}
.sdot{width:7px;height:7px;border-radius:50%;background:var(--G);animation:pulse 2s infinite;flex-shrink:0;}
.slbl{font-size:11px;font-weight:700;color:var(--tx2);text-transform:uppercase;letter-spacing:.9px;}
/* System status chips */
.sys-chip{display:flex;align-items:center;gap:6px;padding:6px 13px;border-radius:30px;background:var(--card);border:1px solid var(--bd);font-size:13px;font-weight:600;color:var(--tx2);white-space:nowrap;}
.sys-chip i{font-size:15px;}
@keyframes pulse{0%,100%{opacity:1;}50%{opacity:0.4;}}
.online{color:var(--G);}.offline{color:var(--D);}.charging{color:var(--G);animation:pulse 2s infinite;}
/* Weather icon — uses token so no yellow in light mode */
#weather-icon{color:var(--Y);}
/* Search bar */
.search-area{flex:0 1 300px;position:relative;}
.search-area input{width:100%;padding:8px 36px 8px 36px;border-radius:30px;border:1px solid var(--bd);background:var(--card);color:var(--tx);outline:none;font-family:'Poppins',sans-serif;font-size:13px;transition:.2s;}
.search-area input:focus{border-color:var(--G);background:var(--cardH);}
body.light-mode .search-area input{background:var(--sf2);}
.search-area input::placeholder{color:var(--tx3);}
.search-area i.search-icon{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--tx3);font-size:14px;}
.search-area i.refresh-btn{position:absolute;right:11px;top:50%;transform:translateY(-50%);color:var(--tx3);cursor:pointer;transition:0.3s;}
.search-area i.refresh-btn:hover{color:var(--G);}
.search-area i.refresh-btn.spinning{animation:spin 1s linear infinite;color:var(--G);}
@keyframes spin{from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);}}
/* Action buttons */
.action-icons{display:flex;gap:6px;align-items:center;position:relative;}
.nav-btn{background:none;border:1px solid transparent;color:var(--tx2);font-size:20px;cursor:pointer;width:38px;height:38px;border-radius:9px;display:flex;align-items:center;justify-content:center;transition:.18s;position:relative;}
.nav-btn:hover{color:var(--G);background:var(--GL);border-color:var(--GB);}
.notif-badge{position:absolute;top:5px;right:5px;width:8px;height:8px;background:var(--D);border-radius:50%;border:2px solid var(--sf);}
.nav-btn .cal-badge{position:absolute;top:4px;right:4px;width:8px;height:8px;background:var(--D);border-radius:50%;border:2px solid var(--sf);display:none;}

.refresh-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.72);display:none;flex-direction:column;justify-content:center;align-items:center;z-index:4000;backdrop-filter:blur(6px);}
.refresh-overlay.active{display:flex;}

/* ── DROPDOWNS ── */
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
.notif-icon-wrap{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;}
.notif-icon-wrap.critical{background:rgba(255,62,62,.12);border:1px solid rgba(255,62,62,.25);color:var(--danger);}
.notif-icon-wrap.low{background:rgba(241,196,15,.1);border:1px solid rgba(241,196,15,.25);color:var(--Y);}
.notif-icon-wrap.ok{background:rgba(22,130,23,.12);border:1px solid rgba(22,130,23,.25);color:var(--xbox-green);}
.notif-text-group{flex:1;min-width:0;}
.notif-name{font-size:12px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-sub{font-size:10px;color:var(--tx2);margin-top:1px;}
.notif-arrow{font-size:16px;color:var(--tx2);opacity:0;transform:translateX(-4px);transition:opacity .18s,transform .18s;flex-shrink:0;}
.notif-scroll{max-height:280px;overflow-y:auto;}
.notif-scroll::-webkit-scrollbar{width:3px;}
.notif-scroll::-webkit-scrollbar-thumb{background:var(--bd);border-radius:3px;}
.notif-footer{padding:9px 14px;border-top:1px solid var(--bd);}
.notif-footer a{display:flex;align-items:center;justify-content:center;gap:6px;font-size:13px;font-weight:600;color:var(--G);text-decoration:none;padding:7px;border-radius:8px;transition:background .18s;}
.notif-footer a:hover{background:var(--GL);}

/* ── PROFILE MODAL ── */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.75);display:none;justify-content:center;align-items:center;z-index:2000;backdrop-filter:blur(8px);}
.modal-overlay.active{display:flex;}
.profile-modal{background:var(--modal-bg);width:340px;border-radius:24px;border:1px solid var(--card-border);overflow:hidden;box-shadow:0 30px 80px rgba(0,0,0,0.5);animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);}
.profile-modal-banner{height:80px;background:linear-gradient(135deg,#0d4f0e 0%,#168217 50%,#1fa820 100%);}
.profile-modal-body{padding:0 26px 24px;text-align:center;}
.modal-close{display:none;}
.profile-large-avatar{width:84px;height:84px;border-radius:50%;border:4px solid var(--modal-bg);overflow:hidden;position:relative;cursor:pointer;margin:-42px auto 12px;box-shadow:0 6px 20px rgba(0,0,0,0.3);}
.profile-large-avatar img{width:100%;height:100%;object-fit:cover;}
.avatar-hint{position:absolute;bottom:0;width:100%;background:rgba(0,0,0,0.65);font-size:9px;color:#fff;padding:4px 0;opacity:0;transition:opacity .2s;text-align:center;letter-spacing:.5px;}
.profile-large-avatar:hover .avatar-hint{opacity:1;}
.profile-large-avatar:hover{box-shadow:0 6px 20px rgba(22,130,23,0.4);}
.profile-modal-body h2{font-family:var(--font-display);font-size:18px;font-weight:700;margin-bottom:4px;}
.profile-role-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 12px;border-radius:20px;font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;margin-bottom:18px;background:rgba(22,130,23,0.12);color:var(--xbox-green);border:1px solid rgba(22,130,23,0.25);}
.profile-modal-close-btn{width:100%;padding:10px;border-radius:10px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-dim);font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font-body);}
.profile-modal-close-btn:hover{background:var(--surface-2);color:var(--text-main);}

/* ── CONFIRM OVERLAY ── */
.confirm-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.75);display:none;justify-content:center;align-items:center;z-index:3000;backdrop-filter:blur(10px);}
.confirm-overlay.active{display:flex;}
.confirm-box{background:var(--modal-bg);border:1px solid var(--card-border);border-radius:20px;width:360px;padding:0;overflow:hidden;box-shadow:0 30px 80px rgba(0,0,0,0.5);animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);text-align:center;}
.confirm-box-icon-zone{padding:32px 24px 18px;background:linear-gradient(160deg,rgba(22,130,23,0.08) 0%,transparent 60%);}
.confirm-box-icon-zone.danger-zone{background:linear-gradient(160deg,rgba(255,62,62,0.08) 0%,transparent 60%);}
.confirm-box-icon-zone.yellow-zone{background:linear-gradient(160deg,rgba(241,196,15,0.08) 0%,transparent 60%);}
.confirm-icon-ring{width:64px;height:64px;border-radius:50%;margin:0 auto 16px;display:flex;align-items:center;justify-content:center;font-size:28px;}
.confirm-icon-ring.green{background:rgba(22,130,23,0.15);border:2px solid rgba(22,130,23,0.35);color:var(--xbox-green);}
.confirm-icon-ring.red{background:rgba(255,62,62,0.12);border:2px solid rgba(255,62,62,0.3);color:var(--danger);}
.confirm-icon-ring.yellow{background:rgba(241,196,15,0.12);border:2px solid rgba(241,196,15,0.3);color:var(--Y);}
.confirm-box h4{font-family:var(--font-display);font-size:17px;font-weight:700;color:var(--text-main);margin-bottom:8px;}
.confirm-box p{font-size:13px;color:var(--text-dim);line-height:1.55;padding:0 4px;}
.confirm-btn-group{display:flex;gap:10px;padding:16px 24px 22px;}
.confirm-btn{flex:1;padding:11px;border-radius:10px;border:none;cursor:pointer;font-weight:600;font-size:13px;font-family:var(--font-body);display:flex;align-items:center;justify-content:center;gap:6px;}
.btn-yes{background:var(--xbox-green);color:white;}.btn-yes:hover{filter:brightness(1.15);box-shadow:0 4px 14px rgba(22,130,23,0.4);}
.btn-no{background:var(--card-bg);color:var(--text-dim);border:1px solid var(--card-border)!important;}.btn-no:hover{background:var(--surface-2);color:var(--text-main);}
.btn-danger{background:var(--danger);color:white;}.btn-danger:hover{filter:brightness(1.15);box-shadow:0 4px 14px rgba(255,62,62,0.4);}

/* ── LAYOUT ── */
.layout-container{display:flex;min-height:calc(100vh - 71px);align-items:flex-start;}
.side-filter{width:270px;flex-shrink:0;background:transparent;border-right:1px solid var(--card-border);padding:28px 24px;position:sticky;top:0;min-height:calc(100vh - 71px);overflow-y:auto;align-self:flex-start;}
.filter-section{margin-bottom:30px;}
.filter-section h4{font-family:var(--font-display);font-size:10px;font-weight:700;letter-spacing:1.8px;color:var(--text-muted);margin-bottom:14px;text-transform:uppercase;}
.price-slider{width:100%;accent-color:var(--xbox-green);}
.cat-option{display:flex;align-items:center;gap:10px;margin-bottom:10px;font-size:13px;cursor:pointer;color:var(--text-dim);transition:0.2s;}
.cat-option:hover{color:var(--text-main);}
.cat-option input{accent-color:var(--xbox-green);}
.sort-btn{display:block;width:100%;text-align:left;padding:10px 12px;background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);border-radius:8px;margin-bottom:8px;cursor:pointer;font-size:12px;font-family:var(--font-body);transition:0.2s;}
.sort-btn:hover{border-color:rgba(22,130,23,.4);color:var(--text-main);}
.sort-btn.active{background:var(--xbox-green);color:white;border-color:var(--xbox-green);}
.content-wrapper{flex:1;padding:28px 48px 60px;}
.inv-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:28px;}
.inv-header h1{font-family:var(--font-display);font-size:28px;font-weight:700;letter-spacing:-.5px;color:var(--text-main);line-height:1.1;}
.inv-header p{font-size:13px;color:var(--text-dim);margin-top:4px;}
.btn-add{background:var(--xbox-green);color:white;border:none;padding:10px 20px;border-radius:9px;font-weight:600;font-size:13px;font-family:var(--font-body);cursor:pointer;display:flex;align-items:center;gap:7px;transition:0.3s;}
.btn-add:hover{transform:translateY(-2px);box-shadow:0 5px 15px rgba(22,130,23,0.4);}

/* ── STAT CARDS ── */
.stats-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:36px;}
.stat-box{
  background:var(--card-bg);padding:22px 24px;border-radius:16px;border:1px solid var(--card-border);
  position:relative;overflow:hidden;
}
.stat-box::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(22,130,23,.06) 0%,transparent 60%);pointer-events:none;}
.stat-box-label{
  font-family:var(--font-display);
  font-size:10px;font-weight:700;letter-spacing:1.8px;text-transform:uppercase;
  color:var(--text-muted);margin-bottom:10px;display:flex;align-items:center;gap:6px;
}
.stat-box-label i{font-size:13px;}
.stat-box-value{
  font-family:var(--font-mono);
  font-size:36px;font-weight:600;line-height:1;
  color:var(--xbox-green);
  letter-spacing:-1px;
}
.stat-box-value.yellow{color:var(--Y);}
.stat-box-sub{font-size:11px;color:var(--text-muted);margin-top:8px;font-family:var(--font-body);}

/* Low stock clickable */
.stat-box.low-stock-card{
  cursor:pointer;
  transition:background-color .35s ease,border-color .35s ease,box-shadow .2s,transform .2s!important;
}
.stat-box.low-stock-card:hover{
  border-color:var(--YB);
  background:var(--YL);
  transform:translateY(-2px);
  box-shadow:0 8px 24px var(--YL);
}
.stat-box.low-stock-card.filter-active{
  border-color:var(--Y);
  background:var(--YL);
  box-shadow:0 0 0 2px var(--YB);
}
.stat-box.low-stock-card .stat-hint{
  display:flex;align-items:center;gap:4px;
  font-size:10px;color:var(--Y);
  opacity:0.8;
  margin-top:8px;font-family:var(--font-body);
  font-weight:600;letter-spacing:.4px;text-transform:uppercase;
}
body.light-mode .stat-box.low-stock-card:hover{border-color:var(--YB);background:var(--YL);}

/* Low stock filter badge */
.low-stock-active-bar{
  display:none;align-items:center;gap:10px;
  padding:10px 16px;border-radius:10px;margin-bottom:16px;
  background:var(--YL);border:1px solid var(--YB);
  font-size:13px;font-weight:600;color:var(--Y);
}
.low-stock-active-bar.visible{display:flex;}
.low-stock-active-bar button{
  margin-left:auto;padding:4px 12px;border-radius:6px;border:1px solid var(--YB);
  background:transparent;color:var(--Y);font-size:11px;font-weight:600;cursor:pointer;
  font-family:var(--font-body);transition:.2s;
}
.low-stock-active-bar button:hover{background:var(--Y);color:#fff;}

/* ── PRODUCT GRID ── */
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(185px,1fr));gap:14px;}
.product-grid.view-list{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.product-grid.view-list .product-card{display:flex;align-items:center;gap:12px;padding:11px 16px;border-radius:10px;width:100%;min-width:0;}
.product-grid.view-list .card-img-container{width:48px;height:48px;min-width:48px;border-radius:8px;margin-bottom:0;flex-shrink:0;}
.product-grid.view-list .product-card h3{margin:0!important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px!important;max-width:180px;}
.product-grid.view-list .list-meta{display:flex;align-items:center;gap:20px;margin-left:auto;font-size:12px;flex-shrink:0;}
.view-btn{background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);padding:8px 10px;border-radius:8px;cursor:pointer;font-size:17px;transition:0.2s;display:flex;align-items:center;}
.view-btn.active,.view-btn:hover{background:var(--xbox-green);color:white;border-color:var(--xbox-green);}

.product-card{background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;padding:13px;transition:0.3s;position:relative;}
.product-card:hover{border-color:rgba(22,130,23,.35);box-shadow:0 6px 24px rgba(0,0,0,.25);}
.card-img-container{width:100%;height:120px;border-radius:10px;overflow:hidden;background:var(--surface-1);margin-bottom:11px;display:flex;align-items:center;justify-content:center;}
.card-img-container img{width:100%;height:100%;object-fit:contain;object-position:center;padding:5px;transition:transform .3s ease;}
.product-card:hover .card-img-container img{transform:scale(1.08);}

/* Category label */
.prod-cat-label{font-family:var(--font-display);font-size:9px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:var(--xbox-green);margin-bottom:3px;}
/* Product name */
.product-card h3{
  font-family:var(--font-display)!important;
  font-size:14px!important;font-weight:600!important;
  letter-spacing:-.1px;
  color:var(--text-main);
  margin:2px 0 6px!important;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
  width:90%;
}
/* Cost */
.cost-tag{font-family:var(--font-mono);font-size:10px;color:var(--text-muted);margin-bottom:2px;letter-spacing:.3px;}
/* Price */
.price-tag{font-family:var(--font-mono);font-size:17px;font-weight:600;color:var(--xbox-green);letter-spacing:-.3px;}
body.light-mode .price-tag{color:#0a6b0a;}

/* ── STOCK BADGE ── */
.stock-row{display:flex;justify-content:space-between;align-items:center;margin-top:10px;}
.stock-label-txt{font-family:var(--font-display);font-size:10px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:var(--text-muted);}
.stock-badge{
  font-family:var(--font-mono);
  font-size:15px;font-weight:600;
  padding:3px 10px;border-radius:8px;
  letter-spacing:-.3px;
  background:rgba(22,130,23,.12);
  border:1px solid rgba(22,130,23,.25);
  color:var(--xbox-green);
}
.stock-badge.low{
  background:var(--YL);
  border-color:var(--YB);
  color:var(--Y);
  animation:stockPulse 2.5s ease-in-out infinite;
}
.stock-badge.critical{
  background:rgba(255,62,62,.1);
  border-color:rgba(255,62,62,.3);
  color:var(--danger);
  animation:stockPulse 1.8s ease-in-out infinite;
}
@keyframes stockPulse{0%,100%{opacity:1;}50%{opacity:.55;}}
body.light-mode .stock-badge{background:rgba(22,130,23,.08);border-color:rgba(22,130,23,.2);color:#0a6b0a;}
body.light-mode .stock-badge.low{background:rgba(160,92,0,.08);border-color:rgba(160,92,0,.25);color:#a05c00;}
body.light-mode .stock-badge.critical{background:rgba(201,42,42,.08);border-color:rgba(201,42,42,.25);color:#c92a2a;}

/* List view stock */
.list-stock-badge{
  font-family:var(--font-mono);
  font-size:14px;font-weight:600;
  padding:3px 10px;border-radius:7px;
  letter-spacing:-.3px;
  min-width:50px;text-align:center;
}

/* ── PRODUCT MODAL ── */
.modal{position:fixed;inset:0;background:rgba(0,0,0,0.75);display:none;justify-content:center;align-items:center;z-index:2000;backdrop-filter:blur(8px);}
@keyframes modalPop{from{opacity:0;transform:scale(0.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);}}

#prodModal .modal-content{
  background:var(--modal-bg);width:520px;max-height:92vh;border-radius:20px;
  border:1px solid var(--card-border);
  display:flex;flex-direction:column;
  box-shadow:0 30px 80px rgba(0,0,0,0.5);
  animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);
  position:relative;overflow:hidden;padding:0;
}
#saveConfirmOverlay{
  position:absolute;inset:0;z-index:20;border-radius:20px;overflow:hidden;display:none;
  background:rgba(8,8,8,0.93);backdrop-filter:blur(8px);
  justify-content:center;align-items:center;
}
#saveConfirmOverlay .sco-inner{display:flex;flex-direction:column;align-items:center;padding:40px 32px;text-align:center;width:100%;}
#saveConfirmOverlay .sco-ring{width:68px;height:68px;border-radius:50%;flex-shrink:0;margin-bottom:18px;background:rgba(22,130,23,0.2);border:2px solid rgba(22,130,23,0.55);display:flex;align-items:center;justify-content:center;font-size:32px;color:#3ddc5a;}
#saveConfirmOverlay h3{font-family:var(--font-display);color:#ffffff;font-size:18px;font-weight:700;margin-bottom:10px;}
#saveConfirmOverlay p{color:rgba(255,255,255,0.48);font-size:13px;line-height:1.65;margin-bottom:32px;max-width:300px;}
#saveConfirmOverlay .sco-btns{display:flex;gap:12px;width:100%;max-width:340px;}
#saveConfirmOverlay .sco-review{flex:1;padding:12px 16px;border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;font-family:var(--font-body);display:flex;align-items:center;justify-content:center;gap:7px;background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.14);color:rgba(255,255,255,0.72);transition:background .2s;}
#saveConfirmOverlay .sco-review:hover{background:rgba(255,255,255,0.13);}
#saveConfirmOverlay .sco-confirm{flex:2;padding:12px 16px;border-radius:10px;cursor:pointer;font-size:13px;font-weight:600;font-family:var(--font-body);display:flex;align-items:center;justify-content:center;gap:7px;background:var(--xbox-green);border:none;color:white;transition:filter .2s,box-shadow .2s;}
#saveConfirmOverlay .sco-confirm:hover{filter:brightness(1.15);box-shadow:0 4px 16px rgba(22,130,23,0.45);}

#productSuccessOverlay{position:absolute;inset:0;z-index:21;border-radius:20px;overflow:hidden;display:none;background:rgba(8,8,8,0.96);backdrop-filter:blur(8px);justify-content:center;align-items:center;}
#productSuccessOverlay .pso-inner{display:flex;flex-direction:column;align-items:center;padding:40px 32px;text-align:center;width:100%;}
#productSuccessOverlay .pso-ring{width:74px;height:74px;border-radius:50%;flex-shrink:0;margin-bottom:18px;background:rgba(22,130,23,0.2);border:2px solid rgba(22,130,23,0.6);display:flex;align-items:center;justify-content:center;font-size:36px;color:#3ddc5a;animation:psoRingPop .4s cubic-bezier(.34,1.56,.64,1);}
@keyframes psoRingPop{from{transform:scale(0.5);opacity:0;}to{transform:scale(1);opacity:1;}}
#productSuccessOverlay h3{font-family:var(--font-display);color:#ffffff;font-size:18px;font-weight:700;margin-bottom:8px;animation:psoFadeUp .35s .1s both ease;}
#productSuccessOverlay p{color:rgba(255,255,255,0.45);font-size:13px;line-height:1.6;animation:psoFadeUp .35s .18s both ease;}
@keyframes psoFadeUp{from{transform:translateY(10px);opacity:0;}to{transform:translateY(0);opacity:1;}}

#archiveSuccessModal{position:fixed;inset:0;background:rgba(0,0,0,0.75);display:none;justify-content:center;align-items:center;z-index:9998;backdrop-filter:blur(10px);}
#archiveSuccessModal.active{display:flex;}
#archiveSuccessModal .asm-box{background:#111;border:1px solid rgba(22,130,23,0.4);border-radius:20px;width:340px;padding:0;overflow:hidden;text-align:center;box-shadow:0 0 40px rgba(22,130,23,0.2);animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);}
#archiveSuccessModal .asm-inner{padding:36px 28px 28px;}
#archiveSuccessModal .asm-ring{width:68px;height:68px;border-radius:50%;margin:0 auto 16px;background:rgba(22,130,23,0.15);border:2px solid rgba(22,130,23,0.4);display:flex;align-items:center;justify-content:center;font-size:32px;color:#3ddc5a;animation:psoRingPop .4s cubic-bezier(.34,1.56,.64,1);}
#archiveSuccessModal h4{font-family:var(--font-display);color:#fff;font-size:17px;font-weight:700;margin-bottom:8px;}
#archiveSuccessModal p{color:rgba(255,255,255,0.45);font-size:13px;line-height:1.6;margin-bottom:24px;}
#archiveSuccessModal .asm-btn{width:100%;padding:11px;border-radius:9px;border:none;background:var(--xbox-green);color:white;font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font-body);}
#archiveSuccessModal .asm-btn:hover{filter:brightness(1.12);}

/* ── MODAL HEADER / BODY / FOOTER ── */
.prod-modal-header{padding:20px 24px 16px;border-bottom:1px solid var(--card-border);background:linear-gradient(135deg,rgba(22,130,23,0.1) 0%,transparent 55%);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;}
.prod-modal-header-left{display:flex;align-items:center;gap:12px;}
.prod-modal-icon{width:40px;height:40px;border-radius:10px;background:rgba(22,130,23,0.15);border:1px solid rgba(22,130,23,0.3);display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--xbox-green);}
.prod-modal-title{font-family:var(--font-display);font-size:16px;font-weight:700;color:var(--text-main);margin:0;}
.prod-modal-subtitle{font-size:10px;color:var(--text-dim);letter-spacing:1px;margin:2px 0 0;text-transform:uppercase;}
.prod-modal-close{width:32px;height:32px;border-radius:8px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-dim);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:18px;transition:0.2s;}
.prod-modal-close:hover{background:var(--danger);border-color:var(--danger);color:white;}
.prod-modal-body{padding:20px 24px;overflow-y:auto;flex:1;}
.prod-modal-body::-webkit-scrollbar{width:5px;}
.prod-modal-body::-webkit-scrollbar-thumb{background:rgba(22,130,23,0.3);border-radius:10px;}
.prod-modal-footer{padding:14px 24px 18px;border-top:1px solid var(--card-border);display:flex;gap:10px;flex-shrink:0;}

/* ── IMAGE UPLOAD ── */
.img-upload-zone{width:100%;height:120px;border-radius:12px;border:2px dashed var(--card-border);background:var(--card-bg);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;cursor:pointer;transition:0.25s;position:relative;overflow:hidden;margin-bottom:16px;}
.img-upload-zone:hover{border-color:var(--xbox-green);background:rgba(22,130,23,0.05);}
.img-upload-zone i{font-size:26px;color:var(--text-dim);transition:0.2s;}
.img-upload-zone:hover i{color:var(--xbox-green);}
.img-upload-zone span{font-size:12px;color:var(--text-dim);}
.img-upload-zone small{font-size:10px;color:var(--text-dim);opacity:0.6;}
.img-upload-preview{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;padding:8px;}
.img-upload-overlay{position:absolute;inset:0;background:rgba(0,0,0,0.55);display:flex;align-items:center;justify-content:center;gap:6px;opacity:0;transition:0.2s;font-size:12px;color:white;font-weight:600;}
.img-upload-zone:hover .img-upload-overlay{opacity:1;}

/* ── FORM ── */
.form-group{margin-bottom:13px;}
.form-group label{display:block;font-family:var(--font-display);font-size:9px;color:var(--text-muted);margin-bottom:6px;letter-spacing:1.5px;font-weight:700;text-transform:uppercase;}
.form-group input,.form-group select,.form-group textarea{width:100%;padding:10px 13px;background:var(--input-bg);border:1px solid var(--input-border);color:var(--text-main);border-radius:9px;outline:none;font-family:var(--font-body);font-size:13px;transition:border-color .2s,box-shadow .2s;}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--xbox-green);box-shadow:0 0 0 3px rgba(22,130,23,0.12);}
.form-group select option{background:var(--input-bg);color:var(--text-main);}
.form-row-2{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.profit-badge{display:flex;align-items:center;gap:6px;padding:8px 12px;border-radius:8px;margin-bottom:13px;background:rgba(22,130,23,0.08);border:1px solid rgba(22,130,23,0.2);font-size:12px;color:var(--xbox-green);font-weight:600;}
.profit-badge.loss{background:rgba(255,62,62,0.08);border-color:rgba(255,62,62,0.2);color:var(--danger);}
.modal-btn{padding:10px 16px;border-radius:9px;border:1px solid var(--card-border);font-size:13px;font-weight:600;cursor:pointer;transition:0.2s;font-family:var(--font-body);display:flex;align-items:center;gap:7px;}
.modal-btn-cancel{flex:1;background:var(--card-bg);color:var(--text-dim);}
.modal-btn-cancel:hover{background:var(--surface-2);color:var(--text-main);border-color:var(--surface-3);}
.modal-btn-save{flex:2;background:var(--xbox-green);color:white;border-color:var(--xbox-green);}
.modal-btn-save:hover{filter:brightness(1.15);box-shadow:0 4px 15px rgba(22,130,23,0.35);}
.modal-btn-save:disabled{opacity:0.55;pointer-events:none;}
.modal-content{background:var(--modal-bg);padding:30px;border-radius:20px;width:480px;border:1px solid var(--card-border);}

/* ── TOASTS ── */
.toast-container{position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:99999;pointer-events:none;}
.toast{padding:11px 28px;border-radius:50px;color:white;font-weight:600;font-size:13px;display:flex;align-items:center;gap:10px;margin-bottom:10px;animation:slideDown .4s forwards;}
.toast.success{background:var(--xbox-green);box-shadow:0 5px 15px rgba(22,130,23,0.4);}
.toast.cancel{background:var(--danger);box-shadow:0 5px 15px rgba(255,62,62,0.4);}
@keyframes slideDown{from{transform:translateY(-50px);opacity:0;}to{transform:translateY(0);opacity:1;}}

/* ── ICON GRID ── */
.icon-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-top:10px;max-height:150px;overflow-y:auto;padding:10px;background:var(--input-bg);border-radius:8px;border:1px solid var(--input-border);}
.icon-option{display:flex;align-items:center;justify-content:center;padding:10px;font-size:24px;color:var(--text-dim);cursor:pointer;border-radius:6px;transition:0.2s;}
.icon-option:hover{background:var(--surface-3);color:var(--text-main);}
.icon-option.selected{background:var(--xbox-green);color:white;}

/* ── ARCHIVE DRAWER ── */
#archiveModal{position:fixed;inset:0;z-index:9999;display:none;justify-content:flex-end;background:rgba(0,0,0,0);transition:background .35s ease;}
#archiveModal.active{display:flex;background:rgba(0,0,0,0.6);backdrop-filter:blur(6px);}
.archive-drawer{width:520px;max-width:95vw;height:100vh;background:var(--bg-dark);border-left:1px solid var(--xbox-green);box-shadow:-20px 0 60px rgba(0,0,0,0.6);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .4s cubic-bezier(.4,0,.2,1);overflow:hidden;}
#archiveModal.active .archive-drawer{transform:translateX(0);}
.archive-drawer-header{padding:24px 24px 18px;border-bottom:1px solid var(--card-border);background:linear-gradient(135deg,rgba(22,130,23,0.12) 0%,transparent 60%);flex-shrink:0;}
.archive-drawer-header-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;}
.archive-drawer-title{display:flex;align-items:center;gap:12px;}
.archive-drawer-icon{width:42px;height:42px;border-radius:10px;background:rgba(22,130,23,0.15);border:1px solid rgba(22,130,23,0.3);display:flex;align-items:center;justify-content:center;font-size:20px;color:var(--xbox-green);}
.archive-drawer-title h2{font-family:var(--font-display);font-size:17px;font-weight:700;color:var(--text-main);margin:0;}
.archive-drawer-title p{font-size:10px;color:var(--text-dim);margin:2px 0 0;letter-spacing:.7px;text-transform:uppercase;}
.archive-close-btn{width:34px;height:34px;border-radius:8px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-dim);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:20px;transition:0.2s;flex-shrink:0;}
.archive-close-btn:hover{background:var(--danger);border-color:var(--danger);color:white;}
.archive-search-wrap{position:relative;}
.archive-search-wrap i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-dim);font-size:16px;pointer-events:none;}
.archive-search{width:100%;padding:10px 12px 10px 38px;background:var(--card-bg);border:1px solid var(--card-border);border-radius:8px;color:var(--text-main);font-size:13px;outline:none;font-family:var(--font-body);transition:border-color .2s;}
.archive-search:focus{border-color:var(--xbox-green);}
.archive-search::placeholder{color:var(--text-dim);}
.archive-stats{display:flex;gap:8px;margin-top:12px;}
.archive-stat-chip{padding:4px 10px;border-radius:20px;font-size:11px;font-weight:600;background:rgba(22,130,23,0.1);border:1px solid rgba(22,130,23,0.2);color:var(--xbox-green);}
#archiveContainer{flex:1;overflow-y:auto;padding:14px 18px;}
#archiveContainer::-webkit-scrollbar{width:5px;}
#archiveContainer::-webkit-scrollbar-thumb{background:rgba(22,130,23,0.4);border-radius:10px;}
.archive-card{display:flex;align-items:flex-start;gap:12px;padding:12px 14px;border-radius:12px;border:1px solid var(--card-border);background:var(--card-bg);margin-bottom:8px;animation:archiveSlideIn .3s ease both;}
@keyframes archiveSlideIn{from{opacity:0;transform:translateX(20px);}to{opacity:1;transform:translateX(0);}}
.archive-card:hover{border-color:rgba(22,130,23,0.4);transform:translateX(-3px);box-shadow:4px 0 15px rgba(22,130,23,0.1);}
.archive-card-img{width:44px;height:44px;min-width:44px;border-radius:8px;background:var(--surface-1);overflow:hidden;display:flex;align-items:center;justify-content:center;border:1px solid var(--card-border);}
.archive-card-img img{width:100%;height:100%;object-fit:contain;padding:3px;}
.archive-card-body{flex:1;min-width:0;}
.archive-card-name{font-family:var(--font-display);font-size:13px;font-weight:600;color:var(--text-main);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:3px;}
.archive-card-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.archive-tag{font-size:10px;padding:2px 7px;border-radius:4px;font-weight:600;letter-spacing:.3px;}
.archive-tag-cat{background:rgba(22,130,23,0.12);color:var(--xbox-green);border:1px solid rgba(22,130,23,0.2);}
.archive-tag-price{background:var(--card-bg);color:var(--text-dim);border:1px solid var(--card-border);}
.archive-tag-stock{background:rgba(255,62,62,0.08);color:var(--danger);border:1px solid rgba(255,62,62,0.2);}
.archive-restore-btn{flex-shrink:0;display:flex;align-items:center;gap:6px;padding:6px 12px;border-radius:8px;border:1px solid rgba(22,130,23,0.4);background:rgba(22,130,23,0.08);color:var(--xbox-green);font-size:12px;font-weight:600;cursor:pointer;transition:0.2s;font-family:var(--font-body);}
.archive-restore-btn:hover{background:var(--xbox-green);color:white;border-color:var(--xbox-green);box-shadow:0 4px 12px rgba(22,130,23,0.3);}
.archive-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:60px 20px;text-align:center;color:var(--text-dim);}
.archive-empty i{font-size:52px;color:rgba(22,130,23,0.3);margin-bottom:14px;}
.archive-empty p{font-family:var(--font-display);font-size:14px;margin-bottom:6px;color:var(--text-main);font-weight:600;}
.archive-drawer-footer{padding:14px 18px;border-top:1px solid var(--card-border);flex-shrink:0;background:var(--bg-dark);}
.archive-footer-close{width:100%;padding:11px;border-radius:9px;border:1px solid var(--card-border);background:var(--card-bg);color:var(--text-dim);font-size:13px;font-weight:600;cursor:pointer;transition:0.2s;font-family:var(--font-body);}
.archive-footer-close:hover{border-color:var(--text-dim);color:var(--text-main);}
body.light-mode .archive-drawer{background:#f5f5f5;}
body.light-mode .archive-card{background:#ffffff;border-color:rgba(0,0,0,0.08);}
body.light-mode .archive-card-img{background:#eeeeee;}
body.light-mode .archive-drawer-footer{background:#f5f5f5;}
body.light-mode .archive-search{background:#ffffff;border-color:rgba(0,0,0,0.12);color:#121212;}
body.light-mode .archive-footer-close{background:#eeeeee;color:#555;border-color:#ddd;}

#confirmDeleteProdModal .confirm-box,#confirmPermDeleteModal .confirm-box{border:1px solid var(--danger);box-shadow:0 0 20px rgba(255,62,62,0.2);}

/* ── PAGINATION ── */
.pagination-container{display:flex;justify-content:flex-end;align-items:center;gap:10px;margin:14px 0;}
.page-btn{background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-main);padding:6px 12px;border-radius:6px;cursor:pointer;font-size:13px;transition:0.2s;}
.page-btn:hover:not(:disabled){border-color:var(--xbox-green);color:var(--xbox-green);}
.page-btn:disabled{opacity:0.3;cursor:not-allowed;}
.page-info{font-family:var(--font-mono);font-size:12px;color:var(--text-dim);}

/* ── CALENDAR ── */
.calendar-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.75);justify-content:center;align-items:center;z-index:10000;backdrop-filter:blur(10px);}
.calendar-modal.active{display:flex;}
.calendar-window{background:var(--modal-bg);width:420px;border-radius:20px;border:1px solid var(--card-border);box-shadow:0 30px 80px rgba(0,0,0,0.5);overflow:hidden;animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);}
.calendar-header{padding:16px 18px;background:linear-gradient(135deg,rgba(22,130,23,0.12) 0%,transparent 60%);display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--card-border);}
.calendar-month-nav{display:flex;align-items:center;gap:10px;}
.calendar-month-title{font-family:var(--font-display);font-size:15px;font-weight:700;color:var(--text-main);min-width:150px;text-align:center;}
.calendar-weekdays{display:grid;grid-template-columns:repeat(7,1fr);padding:12px 14px 2px;}
.cal-weekday{text-align:center;font-family:var(--font-display);font-size:9px;font-weight:700;color:var(--text-dim);letter-spacing:.8px;text-transform:uppercase;padding:4px 0;}
.calendar-grid{display:grid;grid-template-columns:repeat(7,1fr);padding:4px 14px 14px;gap:3px;}
.cal-day{aspect-ratio:1;display:flex;flex-direction:column;align-items:center;justify-content:center;cursor:pointer;border-radius:8px;font-family:var(--font-mono);font-size:13px;color:var(--text-dim);position:relative;background:transparent;}
.cal-day:hover{background:rgba(22,130,23,0.15);color:var(--text-main);}
.cal-day.today{background:rgba(22,130,23,0.15);border:1px solid var(--xbox-green);color:var(--xbox-green);font-weight:700;}
.cal-day.has-note::after{content:'';position:absolute;bottom:4px;width:4px;height:4px;background:var(--danger);border-radius:50%;}
.cal-day.cal-past{opacity:0.22;cursor:not-allowed;text-decoration:line-through;}
.cal-day.cal-past:hover{background:transparent!important;color:var(--text-dim)!important;}
.cal-day.selected-active{background:var(--xbox-green)!important;color:white!important;border:none!important;font-weight:700;box-shadow:0 4px 12px rgba(22,130,23,0.4);}
.cal-day.selected-active.has-note::after{background:white;}
.cal-nav-btn{background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-main);width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;cursor:pointer;}
.cal-nav-btn:hover{background:var(--xbox-green);color:white;border-color:var(--xbox-green);}
.cal-nav-btn i{font-size:20px;}
.note-section{padding:14px 18px 18px;border-top:1px solid var(--card-border);}
.note-date-label{font-family:var(--font-display);font-size:11px;color:var(--xbox-green);margin-bottom:8px;font-weight:700;letter-spacing:.5px;display:flex;align-items:center;gap:5px;}
.note-section textarea{width:100%;background:var(--input-bg);border:1px solid var(--input-border);color:var(--text-main);padding:10px 12px;border-radius:10px;resize:none;font-size:12px;outline:none;font-family:var(--font-body);line-height:1.5;}
.note-section textarea:focus{border-color:var(--xbox-green);box-shadow:0 0 0 3px rgba(22,130,23,0.12);}
.nav-btn .cal-badge{position:absolute;top:-2px;right:-2px;width:9px;height:9px;background:var(--danger);border-radius:50%;border:2px solid var(--bg-dark);display:none;}
.btn-clear{padding:8px 14px;margin-top:8px;border:1px solid rgba(255,62,62,0.4);border-radius:9px;background:rgba(255,62,62,0.08);color:var(--danger);font-size:12px;cursor:pointer;font-family:var(--font-body);display:flex;align-items:center;gap:5px;}
.btn-clear:hover{background:var(--danger);color:white;border-color:var(--danger);}
.btn-save-note{flex:1;padding:8px 14px;margin-top:8px;border:1px solid rgba(22,130,23,0.4);border-radius:9px;background:rgba(22,130,23,0.1);color:var(--xbox-green);font-size:12px;cursor:pointer;font-family:var(--font-body);display:flex;align-items:center;justify-content:center;gap:5px;}
.btn-save-note:hover{background:var(--xbox-green);color:white;border-color:var(--xbox-green);}

/* ── RESTORE CAT ROW ── */
.restore-cat-row{display:flex;align-items:center;gap:8px;margin-top:8px;padding-top:8px;border-top:1px solid var(--card-border);}
.restore-cat-label{font-family:var(--font-display);font-size:10px;color:var(--text-dim);white-space:nowrap;font-weight:700;letter-spacing:.4px;text-transform:uppercase;}
.restore-cat-select{flex:1;padding:6px 10px;border-radius:7px;background:var(--input-bg);border:1px solid var(--input-border);color:var(--text-main);font-size:12px;outline:none;font-family:var(--font-body);cursor:pointer;}
.restore-cat-select:focus{border-color:var(--xbox-green);}
</style>
</head>
<body id="mainBody">
<script>(function(){if(localStorage.getItem('theme')==='light')document.body.classList.add('light-mode');})();</script>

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

<!-- SIDEBAR -->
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
<div class="toast-container" id="toastContainer"></div>

<!-- TOPBAR -->
<div class="topbar">
  <!-- Left: avatar + name -->
  <div class="profile-group">
    <div class="avatar-slot" onclick="openProfileModal()"><img src="<?php echo $profileImg;?>" alt="Profile"></div>
    <div>
      <div class="profile-name"><?php echo htmlspecialchars($displayName);?></div>
      <div class="profile-role"><?php echo htmlspecialchars($roleTitle);?></div>
    </div>
  </div>

  <!-- Center chip cluster -->
  <div class="tbc">
    <div class="spill">
      <div class="sdot"></div>
      <span class="slbl">Inventory · Active</span>
    </div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>

  <!-- Search -->
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="invSearch" placeholder="Search products…" oninput="applyFilters()">
    <i class='bx bx-refresh refresh-btn' title="Refresh" onclick="handleRefresh(this)"></i>
  </div>

  <!-- Right: action buttons -->
  <div class="action-icons">
    <button class="nav-btn" onclick="openCalendar()" title="Calendar" style="position:relative;"><i class='bx bx-calendar'></i><div id="calBadge" class="cal-badge"></div></button>
    <button class="nav-btn" onclick="toggleTheme()" title="Toggle theme"><i class='bx bx-moon' id="themeIcon"></i></button>
    <button class="nav-btn" onclick="toggleDropdown('notifDrop')" title="Notifications">
      <i class='bx bx-bell'></i>
      <?php if(!empty($notifications)):?><div class="notif-badge"></div><?php endif;?>
    </button>
    <button class="nav-btn" onclick="toggleDropdown('settingsDrop')" title="Settings"><i class='bx bx-cog'></i></button>

    <div id="notifDrop" class="dropdown">
      <div class="dropdown-header">Inventory Alerts
        <?php if(!empty($notifications)):?><span><?php echo count($notifications);?> issue<?php echo count($notifications)>1?'s':'';?></span><?php endif;?>
      </div>
      <div class="notif-scroll">
        <?php if(empty($notifications)):?>
        <a class="notif-item" style="cursor:default;">
          <div class="notif-icon-wrap ok"><i class='bx bx-check-circle'></i></div>
          <div class="notif-text-group"><div class="notif-name">All stocks are normal</div><div class="notif-sub">No action required</div></div>
        </a>
        <?php else:foreach($notifications as $n):?>
        <a class="notif-item" href="inventory.php?edit=<?php echo $n['prod_id'];?>">
          <div class="notif-icon-wrap <?php echo $n['type'];?>"><i class='bx <?php echo $n['icon'];?>'></i></div>
          <div class="notif-text-group"><div class="notif-name"><?php echo htmlspecialchars($n['text']);?></div><div class="notif-sub"><?php echo htmlspecialchars($n['sub']);?></div></div>
          <i class='bx bx-chevron-right notif-arrow'></i>
        </a>
        <?php endforeach;endif;?>
      </div>
      <?php if(!empty($notifications)):?><div class="notif-footer"><a href="inventory.php"><i class='bx bx-package'></i> View full inventory</a></div><?php endif;?>
    </div>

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

<!-- LAYOUT -->
<div class="layout-container">
    <div class="side-filter">
        <div class="filter-section">
            <h4>Price Range</h4>
            <input type="range" class="price-slider" id="priceRange" min="0" max="100000" value="100000" oninput="updatePrice(this.value)">
            <div style="display:flex;justify-content:space-between;font-size:11px;margin-top:10px;color:var(--xbox-green);font-family:var(--font-mono)"><span>₱0</span><span id="priceVal">₱100,000</span></div>
        </div>
        <div class="filter-section">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
                <h4 style="margin-bottom:0;">Categories</h4>
                <div style="display:flex;align-items:center;gap:6px;" id="catPageNav">
                    <button id="catPrevBtn" onclick="changeCatPage(-1)" style="background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);width:22px;height:22px;border-radius:5px;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:13px;padding:0;" title="Previous"><i class='bx bx-chevron-left'></i></button>
                    <span id="catPageLabel" style="font-family:var(--font-mono);font-size:10px;color:var(--text-dim);font-weight:600;white-space:nowrap;"></span>
                    <button id="catNextBtn" onclick="changeCatPage(1)" style="background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);width:22px;height:22px;border-radius:5px;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:13px;padding:0;" title="Next"><i class='bx bx-chevron-right'></i></button>
                </div>
            </div>
            <label class="cat-option"><input type="checkbox" class="cat-check" id="catAll" value="all" checked onchange="toggleAllCats(this)"><i class='bx bx-grid-alt' style="margin:0 8px;color:var(--xbox-green);"></i> All</label>
            <div id="catListContainer"></div>
        </div>
        <div class="filter-section">
            <h4>Sort by Stock</h4>
            <button class="sort-btn" id="sortLow" onclick="setSort('low')">Low to High</button>
            <button class="sort-btn" id="sortHigh" onclick="setSort('high')">High to Low</button>
        </div>
        <div class="filter-section">
            <h4>Sort by Price</h4>
            <button class="sort-btn" id="sortPriceLow" onclick="setSort('price_low')">Low to High</button>
            <button class="sort-btn" id="sortPriceHigh" onclick="setSort('price_high')">High to Low</button>
        </div>
        <button class="sort-btn" style="border-color:var(--danger);color:var(--danger);text-align:center;" onclick="clearFilters()"><i class='bx bx-refresh'></i> Clear Filters</button>
    </div>

    <div class="content-wrapper">
        <div class="inv-header">
            <div>
              <h1>Inventory Control</h1>
              <p>Manage your products and stock levels.</p>
            </div>
            <div style="display:flex;gap:10px;align-items:center;">
                <div style="display:flex;gap:4px;margin-right:6px;">
                    <button class="view-btn active" id="viewGrid" onclick="setView('grid')" title="Grid View"><i class='bx bx-grid-alt'></i></button>
                    <button class="view-btn" id="viewList" onclick="setView('list')" title="List View"><i class='bx bx-list-ul'></i></button>
                </div>
                <?php if(in_array($_SESSION['role'],['admin','cashier','stocker'])): ?><button class="btn-add" onclick="openArchiveModal()" style="background:#444;"><i class='bx bx-archive-in'></i> Archives</button><?php endif; ?>
                <?php if(in_array($_SESSION['role'],['admin','stocker'])): ?><button class="btn-add" onclick="openCatModal()" style="background:#444;"><i class='bx bx-folder-plus'></i> New Category</button><?php endif; ?>
                <?php if(in_array($_SESSION['role'],['admin','stocker'])): ?><button class="btn-add" onclick="openModal()"><i class='bx bx-plus'></i> New Product</button><?php endif; ?>
            </div>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid">
            <div class="stat-box">
                <div class="stat-box-label"><i class='bx bx-package'></i> Total Units</div>
                <div class="stat-box-value"><?php echo number_format($totalItems);?></div>
                <div class="stat-box-sub">units across all products</div>
            </div>
            <div class="stat-box low-stock-card" id="lowStockCard" onclick="toggleLowStockFilter()" title="Click to filter low stock products">
                <div class="stat-box-label" style="color:var(--Y);"><i class='bx bx-alarm-exclamation'></i> Low Stock</div>
                <div class="stat-box-value yellow"><?php echo $lowStockCount;?></div>
                <div class="stat-box-sub">products below 10 units</div>
                <div class="stat-hint"><i class='bx bx-filter-alt'></i> Click to filter</div>
            </div>
            <div class="stat-box">
                <div class="stat-box-label"><i class='bx bx-dollar-circle'></i> Valuation</div>
                <div class="stat-box-value" style="font-size:28px;">₱<?php echo number_format($totalValue,0);?></div>
                <div class="stat-box-sub">total inventory value</div>
            </div>
        </div>

        <!-- Low stock active bar -->
        <div class="low-stock-active-bar" id="lowStockBar">
            <i class='bx bx-alarm-exclamation'></i>
            Showing low stock products only
            <button onclick="toggleLowStockFilter()"><i class='bx bx-x'></i> Clear filter</button>
        </div>

        <div id="paginationTop" class="pagination-container" style="margin-bottom:18px;"></div>
        <div class="product-grid" id="invGrid"></div>
    </div>
</div>

<!-- DELETE CATEGORY CONFIRM -->
<div id="confirmDeleteModal" class="confirm-overlay">
    <div class="confirm-box">
        <div class="confirm-box-icon-zone danger-zone"><div class="confirm-icon-ring red"><i class='bx bx-folder-minus'></i></div><h4>Delete Category?</h4><p id="deleteModalMsg">Are you sure? Products in this category will become uncategorized.</p></div>
        <div class="confirm-btn-group">
            <button class="confirm-btn btn-no" onclick="closeDeleteModal()"><i class='bx bx-x'></i> Cancel</button>
            <button class="confirm-btn btn-danger" id="confirmDeleteBtn"><i class='bx bx-trash'></i> Delete</button>
        </div>
    </div>
</div>

<!-- PRODUCT MODAL -->
<div class="modal" id="prodModal" onclick="if(event.target===this)closeModal()">
    <div class="modal-content">
        <div id="saveConfirmOverlay">
            <div class="sco-inner">
                <div class="sco-ring"><i class='bx bx-check-shield'></i></div>
                <h3>Save this product?</h3>
                <p>Double-check the details before saving.<br>This will update the inventory.</p>
                <div class="sco-btns">
                    <button type="button" onclick="hideSaveConfirm()" class="sco-review"><i class='bx bx-arrow-back'></i> Review</button>
                    <button type="button" onclick="executeSubmit()" class="sco-confirm"><i class='bx bx-check'></i> Confirm Save</button>
                </div>
            </div>
        </div>
        <div id="productSuccessOverlay">
            <div class="pso-inner">
                <div class="pso-ring"><i class='bx bx-check-double'></i></div>
                <h3 id="psoTitle">Product Added!</h3>
                <p id="psoSubtitle">Your product has been saved to the inventory.</p>
            </div>
        </div>
        <div class="prod-modal-header">
            <div class="prod-modal-header-left">
                <div class="prod-modal-icon"><i class='bx bx-package' id="modalHeaderIcon"></i></div>
                <div><p class="prod-modal-title" id="modalTitle">Add Product</p><p class="prod-modal-subtitle" id="modalSubtitle">Fill in product details below</p></div>
            </div>
            <button class="prod-modal-close" onclick="closeModal()"><i class='bx bx-x'></i></button>
        </div>
        <div class="prod-modal-body">
            <form id="prodForm">
                <input type="hidden" name="prod_id" id="form_prod_id">
                <div class="img-upload-zone" id="imgUploadZone" onclick="document.getElementById('form_image').click()">
                    <img class="img-upload-preview" id="imgPreview" src="" style="display:none;">
                    <div class="img-upload-overlay"><i class='bx bx-camera'></i> Change Photo</div>
                    <i class='bx bx-image-add' id="imgPlaceholderIcon"></i>
                    <span id="imgPlaceholderText">Click to upload product image</span>
                    <small>PNG, JPG up to 5MB</small>
                </div>
                <input type="file" name="image" id="form_image" accept="image/*" style="display:none" onchange="previewProductImage(this)">
                <div class="form-group"><label>Product Name</label><input type="text" name="name" id="form_name" placeholder="e.g. Coca-Cola 1.5L" required></div>
                <div class="form-group"><label>Description</label><textarea name="description" id="form_description" rows="2" placeholder="Brief product description (optional)" style="resize:none;"></textarea></div>
                <div class="form-row-2">
                    <div class="form-group"><label>Supplier</label><input type="text" name="supplier_name" id="form_supplier" placeholder="e.g. ABC Trading"></div>
                    <div class="form-group"><label>Category</label>
                        <select name="cat_id" id="form_cat" required><option value="">-- Select --</option>
                        <?php $categories->data_seek(0);while($cat=$categories->fetch_assoc()):?><option value="<?php echo $cat['cat_id'];?>"><?php echo htmlspecialchars($cat['name']);?></option><?php endwhile;?>
                        </select>
                    </div>
                </div>
                <div class="form-row-2">
                    <div class="form-group"><label>Cost (₱)</label><input type="number" step="0.01" name="cost" id="form_cost" placeholder="0.00" required oninput="updateProfitBadge()"></div>
                    <div class="form-group"><label>Selling Price (₱)</label><input type="number" step="0.01" name="price" id="form_price" placeholder="0.00" required oninput="updateProfitBadge()"></div>
                </div>
                <div class="profit-badge" id="profitBadge" style="display:none;"><i class='bx bx-trending-up'></i><span id="profitBadgeText">—</span></div>
                <div class="form-group"><label>Stock Qty</label><input type="number" name="stock" id="form_stock" placeholder="0" required></div>
            </form>
        </div>
        <div class="prod-modal-footer">
            <button type="button" onclick="closeModal()" class="modal-btn modal-btn-cancel"><i class='bx bx-x'></i> Cancel</button>
            <button type="button" onclick="showSaveConfirm()" id="saveBtn" class="modal-btn modal-btn-save"><i class='bx bx-save'></i> Save Product</button>
        </div>
    </div>
</div>

<!-- CATEGORY MODAL -->
<div class="modal" id="catModal" onclick="if(event.target===this)closeCatModal()" style="z-index:9999;">
    <div class="modal-content" style="padding:0;border-radius:20px;overflow:hidden;display:flex;flex-direction:column;max-height:90vh;animation:modalPop .3s cubic-bezier(.34,1.56,.64,1);">
        <div style="padding:20px 24px 16px;border-bottom:1px solid var(--card-border);background:linear-gradient(135deg,rgba(22,130,23,0.1) 0%,transparent 55%);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;">
            <div style="display:flex;align-items:center;gap:12px;">
                <div style="width:38px;height:38px;border-radius:10px;background:rgba(22,130,23,0.15);border:1px solid rgba(22,130,23,0.3);display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--xbox-green);"><i class='bx bx-folder-plus'></i></div>
                <div><p style="font-family:var(--font-display);font-size:15px;font-weight:700;color:var(--text-main);margin:0;">New Category</p><p style="font-size:10px;color:var(--text-dim);letter-spacing:.8px;margin:2px 0 0;text-transform:uppercase;">Choose a name and icon</p></div>
            </div>
            <button onclick="closeCatModal()" class="prod-modal-close"><i class='bx bx-x'></i></button>
        </div>
        <div style="padding:20px 24px;overflow-y:auto;flex:1;">
            <form id="catForm">
                <div class="form-group"><label>Category Name</label><input type="text" name="cat_name" placeholder="e.g. Beverages, Electronics…" required></div>
                <div class="form-group"><label>Select Icon</label>
                    <input type="hidden" name="cat_icon" id="selectedIconInput" value="bx-package">
                    <div class="icon-grid">
                        <?php $icons=[['bx-package','General'],['bx-store','Shop'],['bx-purchase-tag','Promo'],['bxs-drink','Drinks'],['bx-coffee','Coffee'],['bx-bowl-hot','Meals'],['bx-baguette','Bread'],['bx-fridge','Frozen'],['bx-leaf','Produce'],['bx-mobile-alt','Phones'],['bx-plug','Appliances'],['bx-headphone','Audio'],['bx-wrench','Tools'],['bx-home-alt','Houseware'],['bx-closet','Furniture'],['bx-paint-roll','Construction'],['bxs-watch','Watches'],['bx-brush','Beauty'],['bx-first-aid','Pharmacy'],['bx-spray-can','Cleaning'],['bx-pencil','Stationery'],['bx-book','Books'],['bx-football','Sports'],['bx-gift','Gifts']];
                        foreach($icons as $idx=>$ico):?><div class="icon-option <?php echo $idx===0?'selected':'';?>" data-icon="<?php echo $ico[0];?>" onclick="selectIcon(this)" title="<?php echo $ico[1];?>"><i class='bx <?php echo $ico[0];?>'></i></div><?php endforeach;?>
                    </div>
                </div>
        </div>
        <div style="padding:14px 24px 20px;border-top:1px solid var(--card-border);display:flex;gap:10px;flex-shrink:0;">
                <button type="button" onclick="closeCatModal()" class="modal-btn modal-btn-cancel"><i class='bx bx-x'></i> Cancel</button>
                <button type="submit" id="catSaveBtn" class="modal-btn modal-btn-save"><i class='bx bx-check'></i> Save Category</button>
        </div>
            </form>
    </div>
</div>

<!-- PROFILE MODAL -->
<div id="profileModal" style="z-index:9999;" class="modal-overlay" onclick="if(event.target===this)closeProfileModal()">
    <div class="profile-modal" onclick="event.stopPropagation()">
        <div class="profile-modal-banner"></div>
        <div class="profile-modal-body">
            <form id="profileForm" method="POST" enctype="multipart/form-data">
                <div class="profile-large-avatar" onclick="document.getElementById('profile_pix').click()">
                    <img id="modalAvatarPreview" src="<?php echo $profileImg;?>" alt="Avatar">
                    <div class="avatar-hint">Change Photo</div>
                    <input type="file" name="profile_pix" id="profile_pix" style="display:none" onchange="previewAndSubmit()">
                </div>
            </form>
            <h2><?php echo htmlspecialchars($displayName);?></h2>
            <div class="profile-role-badge"><i class='bx bx-shield-quarter'></i> <?php echo htmlspecialchars($roleTitle);?></div>
            <button class="profile-modal-close-btn" onclick="closeProfileModal()">Close Profile</button>
        </div>
    </div>
</div>

<!-- ARCHIVE DRAWER -->
<div id="archiveModal" onclick="if(event.target===this)closeArchiveModal()">
    <div class="archive-drawer">
        <div class="archive-drawer-header">
            <div class="archive-drawer-header-top">
                <div class="archive-drawer-title"><div class="archive-drawer-icon"><i class='bx bx-archive'></i></div><div><h2>Archived Products</h2><p>Restore to make active again</p></div></div>
                <button class="archive-close-btn" onclick="closeArchiveModal()"><i class='bx bx-x'></i></button>
            </div>
            <div class="archive-search-wrap"><i class='bx bx-search'></i><input type="text" class="archive-search" id="archiveSearch" placeholder="Search archived products…" oninput="filterArchive(this.value)"></div>
            <div class="archive-stats" id="archiveStats"></div>
        </div>
        <div id="archiveContainer"></div>
        <div class="archive-drawer-footer"><button class="archive-footer-close" onclick="closeArchiveModal()"><i class='bx bx-chevron-right' style="margin-right:5px;"></i> Close Archive</button></div>
    </div>
</div>

<!-- ARCHIVE PRODUCT CONFIRM -->
<div id="confirmDeleteProdModal" class="confirm-overlay" style="z-index:9999;">
    <div class="confirm-box">
        <div class="confirm-box-icon-zone danger-zone"><div class="confirm-icon-ring red"><i class='bx bx-archive-in'></i></div><h4>Archive Product?</h4><p id="confirmDeleteMsg">This will move the product to archives.</p></div>
        <div class="confirm-btn-group">
            <button class="confirm-btn btn-no" onclick="closeDeleteProdModal()"><i class='bx bx-x'></i> Cancel</button>
            <button id="executeDeleteBtn" class="confirm-btn btn-danger"><i class='bx bx-archive-in'></i> Archive</button>
        </div>
    </div>
</div>

<!-- ARCHIVE SUCCESS MODAL -->
<div id="archiveSuccessModal">
    <div class="asm-box">
        <div class="asm-inner">
            <div class="asm-ring"><i class='bx bx-archive-in'></i></div>
            <h4>Product Archived</h4>
            <p>The product has been moved to archives and removed from active inventory.</p>
            <button class="asm-btn" onclick="closeArchiveSuccess()"><i class='bx bx-check'></i> Got it</button>
        </div>
    </div>
</div>

<!-- PERMANENT DELETE CONFIRM -->
<div id="confirmPermDeleteModal" class="confirm-overlay" style="z-index:10000;">
    <div class="confirm-box">
        <div class="confirm-box-icon-zone danger-zone"><div class="confirm-icon-ring red"><i class='bx bx-error'></i></div><h4>Permanently Delete?</h4><p id="permDeleteMsg">This cannot be undone.</p></div>
        <div class="confirm-btn-group">
            <button class="confirm-btn btn-no" onclick="closePermDeleteModal()"><i class='bx bx-x'></i> Cancel</button>
            <button id="executePermDeleteBtn" class="confirm-btn btn-danger"><i class='bx bx-trash'></i> Delete Forever</button>
        </div>
    </div>
</div>

<!-- CALENDAR MODAL -->
<div id="calendarModal" class="calendar-modal" onclick="if(event.target==this)closeCalendar()">
    <div class="calendar-window">
        <div class="calendar-header">
            <div class="calendar-month-nav">
                <button onclick="changeMonth(-1)" class="cal-nav-btn"><i class='bx bx-chevron-left'></i></button>
                <span id="calMonthLabel" class="calendar-month-title"></span>
                <button onclick="changeMonth(1)" class="cal-nav-btn"><i class='bx bx-chevron-right'></i></button>
            </div>
            <button onclick="closeCalendar()" class="prod-modal-close"><i class='bx bx-x'></i></button>
        </div>
        <div class="calendar-weekdays"><div class="cal-weekday">Su</div><div class="cal-weekday">Mo</div><div class="cal-weekday">Tu</div><div class="cal-weekday">We</div><div class="cal-weekday">Th</div><div class="cal-weekday">Fr</div><div class="cal-weekday">Sa</div></div>
        <div class="calendar-grid" id="calendarGrid"></div>
        <div class="note-section">
            <div class="note-date-label" id="noteDateLabel"><i class='bx bx-calendar-event'></i> Select a date to add a note</div>
            <textarea id="calNoteInput" rows="3" placeholder="Enter delivery notes or reminders…"></textarea>
            <div style="display:flex;gap:8px;margin-top:0;">
                <button class="btn-clear" onclick="clearNote()"><i class='bx bx-trash'></i> Clear</button>
                <button class="btn-save-note" onclick="saveNote()"><i class='bx bx-save'></i> Save Note</button>
            </div>
        </div>
    </div>
</div>

<script>
const archives=<?php echo json_encode($archiveList);?>;
const products=<?php echo json_encode($productList);?>;
const userRole="<?php echo $userRole;?>";
const allCategories=<?php $categories->data_seek(0);$catArr=[];while($c=$categories->fetch_assoc())$catArr[]=['cat_id'=>$c['cat_id'],'name'=>$c['name'],'icon'=>(!empty($c['icon'])?$c['icon']:'bx-package')];echo json_encode($catArr);?>;

// ── CATEGORY SIDEBAR PAGINATION ──
const CATS_PER_PAGE = 6;
let catPage = 0;

function renderCatList() {
    const container = document.getElementById('catListContainer');
    const prevBtn = document.getElementById('catPrevBtn');
    const nextBtn = document.getElementById('catNextBtn');
    const label = document.getElementById('catPageLabel');
    if (!container) return;
    const totalPages = Math.max(1, Math.ceil(allCategories.length / CATS_PER_PAGE));
    if (catPage >= totalPages) catPage = totalPages - 1;
    if (catPage < 0) catPage = 0;
    const pageItems = allCategories.slice(catPage * CATS_PER_PAGE, (catPage + 1) * CATS_PER_PAGE);
    container.innerHTML = pageItems.map(cat => {
        const isAdmin = userRole === 'admin';
        const checkedCats = Array.from(document.querySelectorAll('.cat-item:checked')).map(c => c.value);
        const isChecked = checkedCats.includes(cat.name) ? 'checked' : '';
        return `<div class="cat-option-wrapper" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <label class="cat-option" style="flex-grow:1;margin-bottom:0;display:flex;align-items:center;">
                <input type="checkbox" class="cat-check cat-item" value="${cat.name.replace(/"/g,'&quot;')}" ${isChecked} onchange="onCatItemChange(this)">
                <i class='bx ${cat.icon}' style="margin:0 8px;font-size:17px;color:var(--text-dim);min-width:20px;text-align:center;"></i>
                <span style="font-size:13px;">${cat.name}</span>
            </label>
            ${isAdmin ? `<i class='bx bx-trash' style="cursor:pointer;color:var(--danger);font-size:15px;opacity:0.5;transition:0.2s;padding-left:5px;" onclick="openDeleteModal(${cat.cat_id},'${cat.name.replace(/'/g,"\\'")}');" onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.5'"></i>` : ''}
        </div>`;
    }).join('');
    label.textContent = `${catPage + 1} / ${totalPages}`;
    prevBtn.disabled = catPage === 0;
    prevBtn.style.opacity = catPage === 0 ? '0.3' : '1';
    prevBtn.style.cursor = catPage === 0 ? 'not-allowed' : 'pointer';
    nextBtn.disabled = catPage >= totalPages - 1;
    nextBtn.style.opacity = catPage >= totalPages - 1 ? '0.3' : '1';
    nextBtn.style.cursor = catPage >= totalPages - 1 ? 'not-allowed' : 'pointer';
    const nav = document.getElementById('catPageNav');
    if (nav) nav.style.visibility = totalPages <= 1 ? 'hidden' : 'visible';
}
function changeCatPage(dir){catPage+=dir;renderCatList();}
function onCatItemChange(el){if(el.checked)document.getElementById('catAll').checked=false;applyFilters();}

let currentSort=null,currentView='grid',currentPage=1,filteredItems=[...products];
let lowStockFilterActive=false;
const rowsPerPageGrid=10,rowsPerPageList=12;
function getRowsPerPage(){return currentView==='list'?rowsPerPageList:rowsPerPageGrid;}

// ── LOW STOCK FILTER TOGGLE ──
function toggleLowStockFilter(){
    lowStockFilterActive=!lowStockFilterActive;
    const card=document.getElementById('lowStockCard');
    const bar=document.getElementById('lowStockBar');
    if(lowStockFilterActive){
        card.classList.add('filter-active');
        bar.classList.add('visible');
    } else {
        card.classList.remove('filter-active');
        bar.classList.remove('visible');
    }
    applyFilters();
}

// ── HELPERS ──
function handleRefresh(btn){btn.classList.add('spinning');document.getElementById('refreshOverlay').classList.add('active');setTimeout(()=>location.reload(),1500);}
function showToast(msg,type){const c=document.getElementById('toastContainer');const t=document.createElement('div');t.className=`toast ${type}`;t.innerHTML=`<i class='bx bx-${type==='success'?'check-circle':'x-circle'}'></i> ${msg}`;c.appendChild(t);setTimeout(()=>t.remove(),3000);}
function toggleDropdown(id){document.querySelectorAll('.dropdown').forEach(d=>d.id!==id&&d.classList.remove('active'));document.getElementById(id).classList.toggle('active');}
function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');}
// Sync icon on load (body class already set by early inline script)
(function(){const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';})();

// ── FONT SIZE PREFERENCE ──────────────────────────────────────────
const FONT_STEPS={'-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest'};
function applyFontSize(val){
  const n=String(parseInt(val));
  const html=document.documentElement;
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  const cls=n.startsWith('-')?'fs-n'+n.slice(1):(n==='0'?'':'fs-'+n);
  if(cls)html.classList.add(cls);
  localStorage.setItem('ta_font_size',n);
  const lbl=document.getElementById('fontSizeLabel');
  if(lbl)lbl.textContent=FONT_STEPS[n]||'Default';
  const slider=document.getElementById('fontSizeSlider');
  if(slider)slider.value=n;
}
function resetFontSize(){applyFontSize(0);}
(function(){
  const saved=localStorage.getItem('ta_font_size');
  if(saved!==null)applyFontSize(saved);
  else{const lbl=document.getElementById('fontSizeLabel');if(lbl)lbl.textContent='Default';}
})();
const updateClock=()=>{const n=new Date();document.getElementById('live-clock').innerText=n.getHours().toString().padStart(2,'0')+":"+n.getMinutes().toString().padStart(2,'0');};
setInterval(updateClock,1000);updateClock();
if('getBattery'in navigator){navigator.getBattery().then(b=>{const u=()=>{const l=Math.floor(b.level*100);document.getElementById('battery-level').innerText=l+'%';document.getElementById('battery-icon').className=b.charging?'bx bx-battery-charging charging':(l<=20?'bx bx-battery-low':'bx bx-battery');};u();b.onlevelchange=u;b.onchargingchange=u;});}
const updateStatus=()=>{document.getElementById('wifi-icon').className=navigator.onLine?'bx bx-wifi online':'bx bx-wifi-off offline';};
window.addEventListener('online',updateStatus);window.addEventListener('offline',updateStatus);updateStatus();
async function getLiveWeather(){try{const r=await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");const d=await r.json();document.getElementById('temp-display').innerText=Math.round(d.current_weather.temperature)+"°C";const wm={0:"Clear",1:"Fair",3:"Cloudy",61:"Rainy"};document.getElementById('weather-desc').innerText=wm[d.current_weather.weathercode]||"Cloudy";}catch(e){}}
getLiveWeather();setInterval(getLiveWeather,600000);

// ── PROFILE ──
function openProfileModal(){document.getElementById('profileModal').classList.add('active');}
function closeProfileModal(){document.getElementById('profileModal').classList.remove('active');}
function previewAndSubmit(){if(document.getElementById('profile_pix').files[0])document.getElementById('confirmUploadModal').classList.add('active');}
function executeUpload(){const f=document.getElementById('profile_pix').files[0];if(f){const r=new FileReader();r.onload=e=>{document.getElementById('modalAvatarPreview').src=e.target.result;};r.readAsDataURL(f);document.getElementById('confirmUploadModal').classList.remove('active');setTimeout(()=>document.getElementById('profileForm').submit(),600);}}
function cancelUpload(){document.getElementById('profile_pix').value="";document.getElementById('confirmUploadModal').classList.remove('active');}

// ── VIEW TOGGLE ──
function setView(v){currentView=v;currentPage=1;const g=document.getElementById('invGrid');g.classList.remove('view-list');if(v==='list')g.classList.add('view-list');document.querySelectorAll('.view-btn').forEach(b=>b.classList.remove('active'));document.getElementById('view'+v.charAt(0).toUpperCase()+v.slice(1)).classList.add('active');renderProducts(filteredItems);}

// ── ARCHIVE DRAWER ──
function openArchiveModal(){document.getElementById('archiveModal').classList.add('active');document.getElementById('archiveSearch').value='';renderArchiveList(archives);}
function closeArchiveModal(){document.getElementById('archiveModal').classList.remove('active');}
function filterArchive(q){const f=q.toLowerCase().trim();renderArchiveList(f?archives.filter(p=>p.name.toLowerCase().includes(f)||(p.cat_name||'').toLowerCase().includes(f)):archives);}
function renderArchiveList(list){
    const c=document.getElementById('archiveContainer'),s=document.getElementById('archiveStats');
    const total=archives.length,cats=[...new Set(archives.map(p=>p.cat_name||'General'))].length;
    s.innerHTML=`<span class="archive-stat-chip"><i class='bx bx-package' style="margin-right:4px;"></i>${total} archived</span><span class="archive-stat-chip"><i class='bx bx-grid-alt' style="margin-right:4px;"></i>${cats} categories</span>`;
    if(!list.length){c.innerHTML=`<div class="archive-empty"><i class='bx bx-box-open'></i><p>${archives.length===0?'Nothing archived yet':'No results found'}</p><small>${archives.length===0?'Archived products will appear here':'Try a different search term'}</small></div>`;return;}
    const catOpts=allCategories.map(x=>`<option value="${x.cat_id}">${x.name}</option>`).join('');
    c.innerHTML=list.map((p,i)=>`
        <div class="archive-card" style="animation-delay:${i*.04}s">
            <div class="archive-card-img"><img src="uploads/${p.image_path||'default.png'}" onerror="this.style.display='none';this.parentElement.innerHTML='<i class=\'bx bx-package\' style=\'font-size:22px;color:var(--text-dim);\'></i>';"></div>
            <div class="archive-card-body" style="flex:1;min-width:0;">
                <div class="archive-card-name" title="${p.name}">${p.name}</div>
                <div class="archive-card-meta">
                    <span class="archive-tag archive-tag-cat">${p.cat_name||'General'}</span>
                    <span class="archive-tag archive-tag-price">₱${parseFloat(p.price).toLocaleString()}</span>
                    <span class="archive-tag archive-tag-stock">Stock: ${p.stock}</span>
                </div>
                <div class="restore-cat-row">
                    <span class="restore-cat-label">Restore to:</span>
                    <select class="restore-cat-select" id="restoreCat_${p.prod_id}"><option value="${p.cat_id||''}">${p.cat_name||'Original'}</option>${catOpts}</select>
                    <button class="archive-restore-btn" onclick="restoreProduct(${p.prod_id})"><i class='bx bx-undo'></i> Restore</button>
                    <button class="archive-restore-btn" onclick="confirmPermDelete(${p.prod_id},'${p.name.replace(/'/g,"\\'")}');" style="background:rgba(255,62,62,0.08);border-color:rgba(255,62,62,0.4);color:var(--danger);" title="Permanently Delete"><i class='bx bx-trash'></i></button>
                </div>
            </div>
        </div>`).join('');
}

// ── PAGINATION & RENDERING ──
function updatePaginationControls(totalPages,totalItems){
    const h=`<span class="page-info">Showing ${totalItems} items</span><button class="page-btn" ${currentPage===1?'disabled':''} onclick="changePage(-1)"><i class='bx bx-chevron-left'></i></button><span class="page-info">Page ${currentPage} of ${totalPages||1}</span><button class="page-btn" ${currentPage>=totalPages||!totalPages?'disabled':''} onclick="changePage(1)"><i class='bx bx-chevron-right'></i></button>`;
    const el=document.getElementById("paginationTop");if(el)el.innerHTML=h;
}
function changePage(s){currentPage+=s;renderProducts(filteredItems);window.scrollTo({top:0,behavior:'smooth'});}
function handleEditClick(id){const p=products.find(p=>p.prod_id==id);if(p)editProduct(p);}

function getStockClass(stock){
    if(stock<=0) return 'critical';
    if(stock<10) return 'low';
    return '';
}

function renderProducts(items){
    const grid=document.getElementById('invGrid');
    const rpp=getRowsPerPage(),total=Math.ceil(items.length/rpp);
    if(currentPage>total)currentPage=total||1;
    const start=(currentPage-1)*rpp,paged=items.slice(start,start+rpp);
    if(!items.length){
        grid.innerHTML=`<div style="grid-column:1/-1;text-align:center;padding:60px 20px;color:var(--text-dim);">
            <i class='bx bx-package' style="font-size:52px;opacity:.2;display:block;margin-bottom:12px;"></i>
            <p style="font-family:var(--font-display);font-size:16px;font-weight:600;color:var(--text-main);margin-bottom:4px;">No products found</p>
            <small>Try adjusting your filters or search</small>
        </div>`;
        updatePaginationControls(total,items.length);return;
    }
    const admin=userRole==='admin'||userRole==='stocker';
    if(currentView==='list'){
        grid.innerHTML=paged.map(p=>{
            const sc=getStockClass(p.stock);
            return `<div class="product-card">
                <div class="card-img-container"><img src="uploads/${p.image_path||'default.png'}" onerror="this.style.display='none';this.parentElement.innerHTML='<i class=\'bx bx-package\' style=\'font-size:28px;color:var(--text-main);opacity:.6;\'></i>';"></div>
                <div style="display:flex;flex-direction:column;min-width:0;flex:1;">
                    <small class="prod-cat-label">${p.cat_name||'General'}</small>
                    <h3 title="${p.name}">${p.name}</h3>
                    ${p.supplier_name?`<small style="color:var(--text-muted);font-size:10px;font-family:var(--font-body);">Supplier: ${p.supplier_name}</small>`:''}
                </div>
                <div class="list-meta">
                    <div style="text-align:right;">
                        <div class="cost-tag">Cost: ₱${parseFloat(p.cost||0).toLocaleString()}</div>
                        <div class="price-tag">₱${parseFloat(p.price).toLocaleString()}</div>
                    </div>
                    <div style="text-align:center;min-width:60px;">
                        <div style="font-family:var(--font-display);font-size:9px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:var(--text-muted);margin-bottom:3px;">Stock</div>
                        <span class="list-stock-badge ${sc?'stock-badge '+sc:''}" style="${!sc?'background:rgba(22,130,23,.1);border:1px solid rgba(22,130,23,.25);color:var(--xbox-green);border-radius:8px;':''}">${p.stock}</span>
                    </div>
                    ${admin?`<div style="display:flex;gap:8px;align-items:center;"><i class='bx bx-edit-alt' style="cursor:pointer;font-size:17px;color:var(--text-dim);" onclick="handleEditClick(${p.prod_id})" title="Edit"></i><i class='bx bx-trash' style="cursor:pointer;color:var(--danger);font-size:17px;" onclick="deleteProduct(${p.prod_id})" title="Archive"></i></div>`:''}
                </div>
            </div>`;
        }).join('');
    } else {
        grid.innerHTML=paged.map(p=>{
            const sc=getStockClass(p.stock);
            return `<div class="product-card">
                <div class="card-img-container"><img src="uploads/${p.image_path||'default.png'}" onerror="this.style.display='none';this.parentElement.innerHTML='<i class=\'bx bx-package\' style=\'font-size:45px;color:var(--text-main);opacity:.5;\'></i>';"></div>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2px;">
                    <span class="prod-cat-label">${p.cat_name||'General'}</span>
                    ${admin?`<div style="display:flex;gap:6px;font-size:15px;"><i class='bx bx-edit-alt' style="cursor:pointer;color:var(--text-dim);" onclick="handleEditClick(${p.prod_id})" title="Edit"></i><i class='bx bx-trash' style="cursor:pointer;color:var(--danger);" onclick="deleteProduct(${p.prod_id})" title="Archive"></i></div>`:''}
                </div>
                <h3 title="${p.name}">${p.name}</h3>
                <div class="cost-tag">Cost: ₱${parseFloat(p.cost||0).toLocaleString()}</div>
                <div class="price-tag">₱${parseFloat(p.price).toLocaleString()}</div>
                <div class="stock-row">
                    <span class="stock-label-txt">Stock</span>
                    <span class="stock-badge${sc?' '+sc:''}">${p.stock}</span>
                </div>
            </div>`;
        }).join('');
    }
    updatePaginationControls(total,items.length);
}

// ── FILTERS & SORT ──
function applyFilters(){
    currentPage=1;
    const s=document.getElementById('invSearch').value.toLowerCase();
    const mp=parseFloat(document.getElementById('priceRange').value);
    const allChk=document.getElementById('catAll').checked;
    const selCats=Array.from(document.querySelectorAll('.cat-item:checked')).map(c=>c.value);
    filteredItems=products.filter(p=>{
        const matchQ=p.name.toLowerCase().includes(s)&&parseFloat(p.price)<=mp;
        const matchCat=allChk||selCats.includes(p.cat_name);
        const matchLow=!lowStockFilterActive||(p.stock<10);
        return matchQ&&matchCat&&matchLow;
    });
    filteredItems.sort((a,b)=>a.name.localeCompare(b.name,undefined,{sensitivity:'base'}));
    if(currentSort==='low')filteredItems.sort((a,b)=>a.stock-b.stock);
    if(currentSort==='high')filteredItems.sort((a,b)=>b.stock-a.stock);
    if(currentSort==='price_low')filteredItems.sort((a,b)=>parseFloat(a.price)-parseFloat(b.price));
    if(currentSort==='price_high')filteredItems.sort((a,b)=>parseFloat(b.price)-parseFloat(a.price));
    renderProducts(filteredItems);
}
function clearFilters(){
    document.getElementById('invSearch').value='';
    document.getElementById('priceRange').value=100000;
    document.getElementById('priceVal').innerText='₱100,000';
    document.getElementById('catAll').checked=true;
    document.querySelectorAll('.cat-item').forEach(c=>c.checked=false);
    currentSort=null;
    document.querySelectorAll('.sort-btn').forEach(b=>b.classList.remove('active'));
    catPage=0;renderCatList();
    // also clear low stock filter
    if(lowStockFilterActive) toggleLowStockFilter();
    else applyFilters();
}
function updatePrice(v){document.getElementById('priceVal').innerText=`₱${parseInt(v).toLocaleString()}`;applyFilters();}
function setSort(t){currentSort=t;document.querySelectorAll('.sort-btn').forEach(b=>b.classList.remove('active'));const ids={low:'sortLow',high:'sortHigh',price_low:'sortPriceLow',price_high:'sortPriceHigh'};if(document.getElementById(ids[t]))document.getElementById(ids[t]).classList.add('active');applyFilters();}
function toggleAllCats(el){if(el.checked)document.querySelectorAll('.cat-item').forEach(c=>c.checked=false);applyFilters();}
document.querySelectorAll('.cat-item').forEach(item=>item.addEventListener('change',function(){if(this.checked)document.getElementById('catAll').checked=false;applyFilters();}));
renderCatList();

// ── CATEGORY CRUD ──
function selectIcon(el){document.querySelectorAll('.icon-option').forEach(o=>o.classList.remove('selected'));el.classList.add('selected');document.getElementById('selectedIconInput').value=el.getAttribute('data-icon');}
let categoryToDelete=null;
function openDeleteModal(id,name){categoryToDelete=id;document.getElementById('deleteModalMsg').innerText=`Are you sure you want to delete "${name}"? This action cannot be undone.`;document.getElementById('confirmDeleteModal').classList.add('active');document.getElementById('confirmDeleteBtn').onclick=executeCategoryDelete;}
function closeDeleteModal(){document.getElementById('confirmDeleteModal').classList.remove('active');categoryToDelete=null;}
function executeCategoryDelete(){
    if(!categoryToDelete||userRole!=='admin')return;
    const btn=document.getElementById('confirmDeleteBtn');btn.disabled=true;btn.innerText="Processing…";
    const fd=new FormData();fd.append('action','delete');fd.append('cat_id',categoryToDelete);
    fetch('manage_categories.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{if(d.status==='success'){showToast("Category Removed","success");setTimeout(()=>location.reload(),800);}else{showToast(d.message||"Error","cancel");btn.disabled=false;btn.innerText="Delete";}});
}
document.getElementById('catForm').onsubmit=function(e){e.preventDefault();const btn=document.getElementById('catSaveBtn');btn.disabled=true;fetch('manage_categories.php',{method:'POST',body:new FormData(this)}).then(r=>r.json()).then(d=>{if(d.status==='success')location.reload();else{showToast(d.message,"cancel");btn.disabled=false;}});};

// ── PRODUCT MODAL ──
function openModal(){document.getElementById('prodForm').reset();document.getElementById('form_prod_id').value='';document.getElementById('modalTitle').innerText="Add Product";document.getElementById('modalSubtitle').innerText="Fill in product details below";document.getElementById('modalHeaderIcon').className='bx bx-plus';document.getElementById('imgPreview').style.display='none';document.getElementById('imgPlaceholderIcon').style.display='';document.getElementById('imgPlaceholderText').style.display='';document.getElementById('profitBadge').style.display='none';document.getElementById('prodModal').style.display='flex';}
function closeModal(){document.getElementById('prodModal').style.display='none';hideSaveConfirm();document.getElementById('prodForm').reset();document.getElementById('imgPreview').style.display='none';document.getElementById('imgPlaceholderIcon').style.display='';document.getElementById('imgPlaceholderText').style.display='';document.getElementById('profitBadge').style.display='none';}
function openCatModal(){document.getElementById('catModal').style.display='flex';}
function closeCatModal(){document.getElementById('catModal').style.display='none';}
function previewProductImage(input){if(input.files&&input.files[0]){const r=new FileReader();r.onload=e=>{const p=document.getElementById('imgPreview');p.src=e.target.result;p.style.display='block';document.getElementById('imgPlaceholderIcon').style.display='none';document.getElementById('imgPlaceholderText').style.display='none';};r.readAsDataURL(input.files[0]);}}
function updateProfitBadge(){
    const cost=parseFloat(document.getElementById('form_cost').value)||0;
    const price=parseFloat(document.getElementById('form_price').value)||0;
    const badge=document.getElementById('profitBadge'),text=document.getElementById('profitBadgeText');
    if(!cost&&!price){badge.style.display='none';return;}
    badge.style.display='flex';
    const margin=price-cost,pct=cost>0?((margin/cost)*100).toFixed(1):0;
    badge.className=margin>=0?'profit-badge':'profit-badge loss';
    badge.querySelector('i').className=margin>=0?'bx bx-trending-up':'bx bx-trending-down';
    text.innerText=margin>=0?`Margin: ₱${margin.toLocaleString(undefined,{minimumFractionDigits:2})} · ${pct}% markup`:`Loss: ₱${Math.abs(margin).toLocaleString(undefined,{minimumFractionDigits:2})} · Price below cost!`;
}
function editProduct(p){
    if(userRole!=='admin'&&userRole!=='stocker'){showToast("Only admins can edit products.","cancel");return;}
    openModal();
    document.getElementById('modalTitle').innerText="Edit Product";
    document.getElementById('modalSubtitle').innerText="Modifying existing product";
    document.getElementById('modalHeaderIcon').className='bx bx-edit-alt';
    document.getElementById('form_prod_id').value=p.prod_id;
    document.getElementById('form_name').value=p.name;
    document.getElementById('form_description').value=p.description||'';
    document.getElementById('form_supplier').value=p.supplier_name||'';
    document.getElementById('form_cat').value=p.cat_id;
    document.getElementById('form_cost').value=p.cost;
    document.getElementById('form_price').value=p.price;
    document.getElementById('form_stock').value=p.stock;
    if(p.image_path){const prev=document.getElementById('imgPreview');prev.src='uploads/'+p.image_path;prev.style.display='block';document.getElementById('imgPlaceholderIcon').style.display='none';document.getElementById('imgPlaceholderText').style.display='none';}
    updateProfitBadge();
}
function showSaveConfirm(){const f=document.getElementById('prodForm');if(!f.checkValidity()){f.reportValidity();return;}document.getElementById('saveConfirmOverlay').style.display='flex';}
function hideSaveConfirm(){document.getElementById('saveConfirmOverlay').style.display='none';}
function executeSubmit(){document.getElementById('prodForm').dispatchEvent(new Event('submit',{cancelable:true,bubbles:true}));hideSaveConfirm();}

document.getElementById('prodForm').onsubmit=function(e){
    e.preventDefault();
    const saveBtn=document.getElementById('saveBtn');
    const fd=new FormData(this);
    const action=fd.get('prod_id')!==""?'edit':'add';
    if(userRole!=='admin'&&userRole!=='stocker'&&action==='edit'){showToast("Only admins can edit products.","cancel");return;}
    saveBtn.disabled=true;fd.append('action',action);
    fetch('manage_inventory.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.status==='success'){
            document.getElementById('psoTitle').innerText=action==='add'?'Product Added!':'Product Updated!';
            document.getElementById('psoSubtitle').innerText=action==='add'?'Your new product is now live in inventory.':'The product details have been updated.';
            document.getElementById('productSuccessOverlay').style.display='flex';
            setTimeout(()=>location.reload(),1800);
        } else {showToast(d.message,"cancel");saveBtn.disabled=false;}
    });
};

// ── ARCHIVE / DELETE ──
let productToArchive=null;
function deleteProduct(id){if(userRole!=='admin')return;productToArchive=id;document.getElementById('confirmDeleteProdModal').classList.add('active');document.getElementById('executeDeleteBtn').onclick=executeArchive;}
function closeDeleteProdModal(){document.getElementById('confirmDeleteProdModal').classList.remove('active');}
function executeArchive(){
    const btn=document.getElementById('executeDeleteBtn');
    btn.disabled=true;btn.innerHTML=`<i class='bx bx-loader-alt bx-spin'></i> Archiving…`;
    const fd=new FormData();fd.append('action','delete');fd.append('prod_id',productToArchive);
    fetch('manage_inventory.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        closeDeleteProdModal();
        if(d.status==='success'){document.getElementById('archiveSuccessModal').classList.add('active');}
        else{showToast(d.message||'Error','cancel');btn.disabled=false;btn.innerHTML=`<i class='bx bx-archive-in'></i> Archive`;}
    });
}
function closeArchiveSuccess(){document.getElementById('archiveSuccessModal').classList.remove('active');location.reload();}

let productToPermDelete=null;
function confirmPermDelete(id,name){productToPermDelete=id;document.getElementById('permDeleteMsg').innerText=`"${name}" will be permanently erased. This cannot be undone.`;document.getElementById('confirmPermDeleteModal').classList.add('active');document.getElementById('executePermDeleteBtn').onclick=executePermDelete;}
function closePermDeleteModal(){document.getElementById('confirmPermDeleteModal').classList.remove('active');productToPermDelete=null;}
function executePermDelete(){
    if(!productToPermDelete)return;
    const btn=document.getElementById('executePermDeleteBtn');
    btn.disabled=true;btn.innerHTML=`<i class='bx bx-loader-alt bx-spin'></i> Deleting…`;
    const fd=new FormData();fd.append('action','perm_delete');fd.append('prod_id',productToPermDelete);
    fetch('manage_inventory.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.status==='success'){const idx=archives.findIndex(p=>p.prod_id==productToPermDelete);if(idx>-1)archives.splice(idx,1);closePermDeleteModal();renderArchiveList(archives);showToast('🗑 Product permanently deleted.','success');}
        else showToast(d.message||'Delete failed.','cancel');
    }).catch(()=>showToast('Server error.','cancel'))
    .finally(()=>{btn.disabled=false;btn.innerHTML=`<i class='bx bx-trash'></i> Delete Forever`;});
}
function restoreProduct(id){
    const sel=document.getElementById('restoreCat_'+id);
    const fd=new FormData();fd.append('action','restore');fd.append('prod_id',id);if(sel&&sel.value)fd.append('cat_id',sel.value);
    const prod=archives.find(p=>p.prod_id==id);
    fetch('manage_inventory.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.status==='success'){const idx=archives.findIndex(p=>p.prod_id==id);if(idx>-1)archives.splice(idx,1);renderArchiveList(archives);showToast(`✓ "${prod?prod.name:'Product'}" restored to inventory.`,'success');}
        else showToast(d.message||"Restore failed","cancel");
    });
}
document.addEventListener('click',function(e){
    if(!e.target.closest('.nav-btn[onclick*="toggleDropdown"]')&&!e.target.closest('.dropdown'))document.querySelectorAll('.dropdown.active').forEach(d=>d.classList.remove('active'));
    if(e.target===document.getElementById('profileModal'))closeProfileModal();
    if(e.target===document.getElementById('calendarModal'))closeCalendar();
    ['confirmDeleteModal','confirmDeleteProdModal','confirmUploadModal'].forEach(id=>{const el=document.getElementById(id);if(el&&e.target===el)el.classList.remove('active');});
});

// ── CALENDAR ──
let calendarNotes=<?php echo $calendarNotesJson;?>;
let selectedDate=new Date().toISOString().split('T')[0];
let currentViewDate=new Date();
function openCalendar(){currentViewDate=new Date();document.getElementById('calendarModal').classList.add('active');renderCalendar();}
function closeCalendar(){document.getElementById('calendarModal').classList.remove('active');}
function changeMonth(s){currentViewDate.setMonth(currentViewDate.getMonth()+s);renderCalendar();}
function renderCalendar(){
    const grid=document.getElementById('calendarGrid');
    const year=currentViewDate.getFullYear(),month=currentViewDate.getMonth();
    const now=new Date(),todayC=new Date();todayC.setHours(0,0,0,0);
    document.getElementById('calMonthLabel').innerText=currentViewDate.toLocaleString('default',{month:'long',year:'numeric'});
    const firstDay=new Date(year,month,1).getDay(),dim=new Date(year,month+1,0).getDate();
    grid.innerHTML='';
    for(let i=0;i<firstDay;i++)grid.innerHTML+='<div></div>';
    for(let d=1;d<=dim;d++){
        const ds=`${year}-${String(month+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
        const iD=new Date(year,month,d);
        const isPast=iD<todayC?'cal-past':'';
        const isToday=(d===now.getDate()&&month===now.getMonth()&&year===now.getFullYear())?'today':'';
        const hasNote=calendarNotes[ds]?'has-note':'';
        grid.innerHTML+=`<div class="cal-day ${isToday} ${hasNote} ${isPast}" onclick="selectDate('${ds}')">${d}</div>`;
    }
    if(selectedDate){const a=document.querySelector(`.cal-day[onclick="selectDate('${selectedDate}')"]`);if(a)a.classList.add('selected-active');}
    checkNotifications();
}
function selectDate(date){
    const today=new Date();today.setHours(0,0,0,0);
    const sel=new Date(date);sel.setHours(0,0,0,0);
    if(sel<today){showToast("Cannot add notes for past dates","cancel");return;}
    selectedDate=date;
    document.querySelectorAll('.cal-day').forEach(el=>el.classList.remove('selected-active'));
    document.querySelectorAll('.cal-day').forEach(day=>{if(day.getAttribute('onclick')&&day.getAttribute('onclick').includes(date))day.classList.add('selected-active');});
    document.getElementById('noteDateLabel').innerText="Note for: "+date;
    document.getElementById('calNoteInput').value=calendarNotes[date]||'';
    document.getElementById('calNoteInput').disabled=false;
}
function clearNote(){if(!selectedDate)return showToast("Select a date first","cancel");document.getElementById('calNoteInput').value='';saveNote();}
function saveNote(){
    if(!selectedDate)return showToast("Select a date first","cancel");
    const text=document.getElementById('calNoteInput').value.trim();
    const btn=document.querySelector('.btn-save-note');
    if(btn){btn.innerText="Saving…";btn.style.pointerEvents="none";}
    const fd=new FormData();fd.append('action','save_calendar_note');fd.append('note_date',selectedDate);fd.append('note_text',text);
    fetch('manage_inventory.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
        if(d.status==='success'){if(text===""){delete calendarNotes[selectedDate];showToast("Note Cleared","success");}else{calendarNotes[selectedDate]=text;showToast("Note Saved!","success");}renderCalendar();checkNotifications();}
        else showToast("Error: "+d.message,"cancel");
    }).catch(()=>showToast("Server Connection Failed","cancel")).finally(()=>{if(btn){btn.innerText="Save Note";btn.style.pointerEvents="auto";}});
}
function checkNotifications(){
    const today=new Date(),tomorrow=new Date();tomorrow.setDate(today.getDate()+1);
    const tStr=today.toISOString().split('T')[0],tmStr=tomorrow.toISOString().split('T')[0];
    const badge=document.getElementById('calBadge');
    if(badge)badge.style.display=(calendarNotes[tStr]||calendarNotes[tmStr])?'block':'none';
}
document.addEventListener('DOMContentLoaded',checkNotifications);
// ── Quick Link: auto-open Add Product modal if ?action=add ──
(function(){
  const params = new URLSearchParams(window.location.search);
  if (params.get('action') === 'add') {
    // Remove the param from URL without reloading so refresh doesn't re-open
    const clean = window.location.pathname;
    history.replaceState(null, '', clean);
    openModal();
  }
})();
renderProducts(products);

// ── AUTO-OPEN EDIT MODAL FROM DEEP-LINK ──
(function(){
    const params=new URLSearchParams(window.location.search);
    const editId=params.get('edit');
    if(editId){
        const prod=products.find(p=>String(p.prod_id)===String(editId));
        if(prod) setTimeout(()=>editProduct(prod),300);
        history.replaceState(null,'',window.location.pathname);
    }
})();
</script>
</body>
</html>