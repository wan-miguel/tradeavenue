<?php
session_start();
date_default_timezone_set('Asia/Manila');
include("db_connect.php");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin','dss_analyst'])) {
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
        $uploadUid = (int)$_SESSION['user_id'];
        $stmt->bind_param("si", $tfile, $uploadUid); $stmt->execute();
        $_SESSION['profile_image'] = $tfile;
    }
}

// ── DSS NOTES — auto-create table if missing, then handle AJAX or load ──
$dss_notes_ok = false;
$conn->query("CREATE TABLE IF NOT EXISTS dss_notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tab_key VARCHAR(40) NOT NULL,
  content TEXT,
  updated_at DATETIME NOT NULL DEFAULT '2000-01-01 00:00:00',
  UNIQUE KEY uq_user_tab (user_id, tab_key)
)");
if ($conn->errno === 0) { $dss_notes_ok = true; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dss_note_action'])) {
    header('Content-Type: application/json');
    if (!$dss_notes_ok) { echo json_encode(['ok'=>false,'msg'=>'Notes table unavailable']); exit(); }
    $tab     = trim($_POST['tab'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $allowed = ['forecast','history','performance','decision-support','profit','whatif'];
    if (!in_array($tab, $allowed)) { echo json_encode(['ok'=>false,'msg'=>'Invalid tab']); exit(); }
    $uid = (int)$_SESSION['user_id'];
    if ($_POST['dss_note_action'] === 'save') {
        $stmt = $conn->prepare("INSERT INTO dss_notes (user_id, tab_key, content, updated_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE content=VALUES(content), updated_at=NOW()");
        if ($stmt) { $stmt->bind_param("iss", $uid, $tab, $content); $ok = $stmt->execute(); echo json_encode(['ok'=>(bool)$ok]); }
        else { echo json_encode(['ok'=>false,'msg'=>$conn->error]); }
    } elseif ($_POST['dss_note_action'] === 'load') {
        $stmt = $conn->prepare("SELECT content, updated_at FROM dss_notes WHERE user_id=? AND tab_key=?");
        if ($stmt) { $stmt->bind_param("is", $uid, $tab); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); echo json_encode(['ok'=>true,'content'=>$row['content']??'','updated_at'=>$row['updated_at']??'']); }
        else { echo json_encode(['ok'=>false,'content'=>'']); }
    }
    exit();
}

// ── LOAD ALL NOTES FOR THIS USER (page load) ──
$allNotesRes = [];
if ($dss_notes_ok) {
    $notesQ = $conn->prepare("SELECT tab_key, content, updated_at FROM dss_notes WHERE user_id=?");
    if ($notesQ) {
        $noteUid = (int)$_SESSION['user_id'];
        $notesQ->bind_param("i", $noteUid); $notesQ->execute();
        $notesResult = $notesQ->get_result();
        while ($nr = $notesResult->fetch_assoc()) { $allNotesRes[$nr['tab_key']] = ['content'=>$nr['content'],'updated_at'=>$nr['updated_at']]; }
    }
}

// ── CSV EXPORT ──
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    // Include db queries needed (already run later but we need them here for export)
    $exp = $conn->query("
        SELECT p.name as Product, c.name as Category, p.stock as Stock,
               p.price as Price, COALESCE(p.cost,p.price*0.6) as Cost,
               COALESCE(SUM(si.quantity),0) as Units_Sold_30d,
               COALESCE(SUM(si.quantity*si.unit_price),0) as Revenue_30d
        FROM products p JOIN categories c ON p.cat_id=c.cat_id
        LEFT JOIN sale_items si ON p.prod_id=si.prod_id
        LEFT JOIN sales s ON si.sale_id=s.sale_id AND s.created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY)
        GROUP BY p.prod_id ORDER BY Revenue_30d DESC
    ");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="TradeAvenue_DSS_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out,['Product','Category','Stock','Selling Price','Unit Cost','Units Sold (30d)','Revenue (30d)','Margin %']);
    while($r=$exp->fetch_assoc()){
        $margin = ($r['Revenue_30d']>0)?round((($r['Revenue_30d']-($r['Units_Sold_30d']*$r['Cost']))/$r['Revenue_30d'])*100,1):0;
        fputcsv($out,[$r['Product'],$r['Category'],$r['Stock'],$r['Price'],$r['Cost'],$r['Units_Sold_30d'],$r['Revenue_30d'],$margin.'%']);
    }
    fclose($out); exit();
}


function getComparison($conn, $days) {
    if ($days === 1) {
        // Today: midnight→now. Yesterday: same hours (midnight→same time yesterday)
        $nowTime = date('H:i:s');
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) = CURDATE()")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY) AND TIME(created_at) <= '{$nowTime}'")->fetch_row()[0] ?? 0);
    } elseif ($days === 7) {
        // This week: Sunday→today. Last week: Sunday→same weekday of last week.
        $thisWeekStart = date('Y-m-d', strtotime('sunday -1 week'));
        $today         = date('Y-m-d');
        $todayDow      = (int)date('w'); // 0=Sun, 6=Sat
        $lastWeekStart = date('Y-m-d', strtotime('sunday -2 weeks'));
        $lastWeekSameDay = date('Y-m-d', strtotime($lastWeekStart . " +{$todayDow} days"));
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$thisWeekStart}' AND '{$today}'")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$lastWeekStart}' AND '{$lastWeekSameDay}'")->fetch_row()[0] ?? 0);
    } elseif ($days === 30) {
        // This month: day 1 → today. Last month: day 1 → same day-of-month last month.
        $thisMonthStart = date('Y-m-01');
        $today          = date('Y-m-d');
        $todayDom       = (int)date('j'); // day of month
        $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
        $lastMonthLastDay = (int)date('t', strtotime($lastMonthStart));
        $lastMonthSameDay = date('Y-m-d', strtotime($lastMonthStart . ' +' . (min($todayDom, $lastMonthLastDay) - 1) . ' days'));
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$thisMonthStart}' AND '{$today}'")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$lastMonthStart}' AND '{$lastMonthSameDay}'")->fetch_row()[0] ?? 0);
    } elseif ($days === 91) {
        // This quarter: start of quarter → today. Last quarter: start → same elapsed days.
        $qStart   = date('Y-m-d', mktime(0,0,0, floor((date('n')-1)/3)*3+1, 1, date('Y')));
        $daysIn   = (int)floor((strtotime('today') - strtotime($qStart)) / 86400);
        $lqStart  = date('Y-m-d', strtotime($qStart . ' -3 months'));
        $lqSameDay = date('Y-m-d', strtotime($lqStart . " +{$daysIn} days"));
        $today    = date('Y-m-d');
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$qStart}' AND '{$today}'")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$lqStart}' AND '{$lqSameDay}'")->fetch_row()[0] ?? 0);
    } elseif ($days === 365) {
        // This year: Jan 1 → today. Last year: Jan 1 → same month+day last year.
        $thisYearStart = date('Y') . '-01-01';
        $today         = date('Y-m-d');
        $lastYearSameDay = (date('Y')-1) . date('-m-d');
        $lastYearStart = (date('Y')-1) . '-01-01';
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$thisYearStart}' AND '{$today}'")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE DATE(created_at) BETWEEN '{$lastYearStart}' AND '{$lastYearSameDay}'")->fetch_row()[0] ?? 0);
    } else {
        $curr = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)")->fetch_row()[0] ?? 0);
        $prev = (float)($conn->query("SELECT SUM(total_amount) FROM sales WHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL " . ($days*2) . " DAY) AND DATE_SUB(NOW(), INTERVAL {$days} DAY)")->fetch_row()[0] ?? 0);
    }
    $diff = $curr - $prev;
    $perc = ($prev > 0) ? round(($diff / $prev) * 100, 1) : ($curr > 0 ? 100 : 0);
    return ['current' => $curr, 'previous' => $prev, 'percentage' => $perc];
}

function getCategoryComparison($conn, $days) {
    if ($days === 1) {
        $currCond = "DATE(s.created_at) = CURDATE()";
        $prevCond = "DATE(s.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
    } elseif ($days === 7) {
        $currStart = date('Y-m-d', strtotime('sunday -1 week'));
        $currEnd   = date('Y-m-d', strtotime('saturday this week'));
        $prevStart = date('Y-m-d', strtotime('sunday -2 weeks'));
        $prevEnd   = date('Y-m-d', strtotime('saturday last week'));
        $currCond  = "DATE(s.created_at) BETWEEN '{$currStart}' AND '{$currEnd}'";
        $prevCond  = "DATE(s.created_at) BETWEEN '{$prevStart}' AND '{$prevEnd}'";
    } elseif ($days === 30) {
        $currStart = date('Y-m-01');
        $currEnd   = date('Y-m-t');
        $prevStart = date('Y-m-01', strtotime('first day of last month'));
        $prevEnd   = date('Y-m-t',  strtotime('last day of last month'));
        $currCond  = "DATE(s.created_at) BETWEEN '{$currStart}' AND '{$currEnd}'";
        $prevCond  = "DATE(s.created_at) BETWEEN '{$prevStart}' AND '{$prevEnd}'";
    } elseif ($days === 91) {
        $qStart  = date('Y-m-d', mktime(0,0,0, floor((date('n')-1)/3)*3+1, 1, date('Y')));
        $lqStart = date('Y-m-d', strtotime($qStart.' -3 months'));
        $lqEnd   = date('Y-m-d', strtotime($qStart.' -1 day'));
        $currCond = "DATE(s.created_at) >= '{$qStart}'";
        $prevCond = "DATE(s.created_at) BETWEEN '{$lqStart}' AND '{$lqEnd}'";
    } elseif ($days === 365) {
        // This calendar year vs last calendar year
        $currStart = date('Y').'-01-01';
        $currEnd   = date('Y').'-12-31';
        $prevStart = (date('Y')-1).'-01-01';
        $prevEnd   = (date('Y')-1).'-12-31';
        $currCond  = "DATE(s.created_at) BETWEEN '{$currStart}' AND '{$currEnd}'";
        $prevCond  = "DATE(s.created_at) BETWEEN '{$prevStart}' AND '{$prevEnd}'";
    } else {
        $d2       = $days * 2;
        $currCond = "s.created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $prevCond = "s.created_at BETWEEN DATE_SUB(NOW(), INTERVAL {$d2} DAY) AND DATE_SUB(NOW(), INTERVAL {$days} DAY)";
    }
    $q = "SELECT c.name as category_name,
            COALESCE(SUM(CASE WHEN {$currCond} THEN si.quantity ELSE 0 END),0) as curr_qty,
            COALESCE(SUM(CASE WHEN {$currCond} THEN si.unit_price * si.quantity ELSE 0 END),0) as curr_rev,
            COALESCE(SUM(CASE WHEN {$prevCond} THEN si.unit_price * si.quantity ELSE 0 END),0) as prev_rev
          FROM categories c
          LEFT JOIN products p ON c.cat_id = p.cat_id
          LEFT JOIN sale_items si ON p.prod_id = si.prod_id
          LEFT JOIN sales s ON si.sale_id = s.sale_id
          GROUP BY c.cat_id HAVING curr_rev > 0 OR prev_rev > 0 ORDER BY curr_rev DESC";
    $res = $conn->query($q); $data = [];
    while($row = $res->fetch_assoc()) { $data[] = $row; }
    return $data;
}

$totalRevRes       = $conn->query("SELECT SUM(quantity * unit_price) as total FROM sale_items");
$totalCompanyRev   = (float)($totalRevRes->fetch_assoc()['total'] ?? 1);

$capRisk = $conn->query("
    SELECT COALESCE(SUM(p.stock * p.price),0) as total
    FROM products p
    WHERE p.prod_id NOT IN (
        SELECT si.prod_id FROM sale_items si
        JOIN sales s ON si.sale_id = s.sale_id
        WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    )")->fetch_assoc()['total'] ?? 0;

$totalInvValue = (float)($conn->query("SELECT COALESCE(SUM(stock * price),0) as v FROM products")->fetch_assoc()['v'] ?? 0);

$championsData = $conn->query("
    SELECT p.prod_id, p.name, p.stock, p.price,
           COALESCE(p.cost, p.price * 0.6) as cost,
           c.name as cat_name,
           COALESCE(SUM(si.quantity),0) as sold,
           COALESCE(SUM(si.quantity * si.unit_price),0) as rev,
           COALESCE(SUM(si.quantity) / NULLIF(DATEDIFF(NOW(), MIN(s.created_at)),0), 0) as daily_velocity
    FROM products p
    JOIN categories c ON p.cat_id = c.cat_id
    LEFT JOIN sale_items si ON p.prod_id = si.prod_id
    LEFT JOIN sales s ON si.sale_id = s.sale_id
    GROUP BY p.prod_id ORDER BY COALESCE(SUM(si.quantity * si.unit_price),0) DESC
")->fetch_all(MYSQLI_ASSOC);

$runningRev = 0;
foreach ($championsData as &$p) {
    $runningRev += $p['rev'];
    $p['abc']       = ($runningRev <= $totalCompanyRev * 0.8) ? 'A' : (($runningRev <= $totalCompanyRev * 0.95) ? 'B' : 'C');
    $p['days_left'] = ($p['daily_velocity'] > 0) ? floor($p['stock'] / $p['daily_velocity']) : 999;
    $p['margin']    = ($p['rev'] > 0) ? round((($p['rev'] - ($p['sold'] * $p['cost'])) / $p['rev']) * 100, 1) : 0;
}
unset($p);

$risksData = $conn->query("
    SELECT p.name, p.stock, c.name as cat_name, p.price,
           COALESCE(DATEDIFF(NOW(),(SELECT MAX(s2.created_at) FROM sales s2 JOIN sale_items si2 ON s2.sale_id=si2.sale_id WHERE si2.prod_id=p.prod_id)),999) as days_stagnant
    FROM products p JOIN categories c ON p.cat_id = c.cat_id
    WHERE p.prod_id NOT IN (
        SELECT prod_id FROM sale_items si JOIN sales s ON si.sale_id=s.sale_id WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ) ORDER BY p.stock DESC
")->fetch_all(MYSQLI_ASSOC);

$historyStats    = ['today'=>getComparison($conn,1),'weekly'=>getComparison($conn,7),'monthly'=>getComparison($conn,30),'quarterly'=>getComparison($conn,91),'yearly'=>getComparison($conn,365)];
$categoryHistory = ['today'=>getCategoryComparison($conn,1),'weekly'=>getCategoryComparison($conn,7),'monthly'=>getCategoryComparison($conn,30),'quarterly'=>getCategoryComparison($conn,91),'yearly'=>getCategoryComparison($conn,365)];

function getPeriodChartData($conn, $period) {
    switch($period) {
        case 'today':
            $curr = []; $prev = [];
            $r = $conn->query("SELECT HOUR(created_at) as h, SUM(total_amount) as t FROM sales WHERE DATE(created_at)=CURDATE() GROUP BY h ORDER BY h");
            while($row=$r->fetch_assoc()) $curr[$row['h']]=(float)$row['t'];
            $r = $conn->query("SELECT HOUR(created_at) as h, SUM(total_amount) as t FROM sales WHERE DATE(created_at)=DATE_SUB(CURDATE(),INTERVAL 1 DAY) GROUP BY h ORDER BY h");
            while($row=$r->fetch_assoc()) $prev[$row['h']]=(float)$row['t'];
            $labels=[]; $cdata=[]; $pdata=[];
            for($h=0;$h<24;$h+=2){ $labels[]=str_pad($h,2,'0',STR_PAD_LEFT).':00'; $cdata[]=$curr[$h]??0; $pdata[]=$prev[$h]??0; }
            return ['labels'=>$labels,'current'=>$cdata,'previous'=>$pdata,'curr_label'=>'Today','prev_label'=>'Yesterday'];
        case 'weekly':
            // This calendar week: Sunday–Saturday vs last calendar week: Sunday–Saturday
            $thisWeekSun = date('Y-m-d', strtotime('sunday -1 week'));
            $lastWeekSun = date('Y-m-d', strtotime('sunday -2 weeks'));
            $curr=[]; $prev=[];
            $r=$conn->query("SELECT DATE(created_at) as d, SUM(total_amount) as t FROM sales WHERE DATE(created_at) BETWEEN '{$thisWeekSun}' AND DATE_ADD('{$thisWeekSun}', INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY d");
            while($row=$r->fetch_assoc()) $curr[$row['d']]=(float)$row['t'];
            $r=$conn->query("SELECT DATE(created_at) as d, SUM(total_amount) as t FROM sales WHERE DATE(created_at) BETWEEN '{$lastWeekSun}' AND DATE_ADD('{$lastWeekSun}', INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY d");
            while($row=$r->fetch_assoc()) $prev[$row['d']]=(float)$row['t'];
            $labels=[]; $cdata=[]; $pdata=[];
            for($i=0;$i<7;$i++){
                $d  = date('Y-m-d', strtotime($thisWeekSun." +{$i} days"));
                $pd = date('Y-m-d', strtotime($lastWeekSun." +{$i} days"));
                $labels[]=date('D', strtotime($d));
                $cdata[]=$curr[$d]??0; $pdata[]=$prev[$pd]??0;
            }
            $thisWeekLabel = date('M j', strtotime($thisWeekSun)).'–'.date('M j', strtotime($thisWeekSun.' +6 days'));
            $lastWeekLabel = date('M j', strtotime($lastWeekSun)).'–'.date('M j', strtotime($lastWeekSun.' +6 days'));
            return ['labels'=>$labels,'current'=>$cdata,'previous'=>$pdata,'curr_label'=>'This Week ('.$thisWeekLabel.')','prev_label'=>'Last Week ('.$lastWeekLabel.')'];
        case 'monthly':
            // This calendar month: Day 1–last day vs last calendar month: Day 1–last day
            $thisMonthStart = date('Y-m-01');
            $thisMonthDays  = (int)date('t');
            $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
            $lastMonthDays  = (int)date('t', strtotime('last day of last month'));
            $maxDays        = max($thisMonthDays, $lastMonthDays);
            $curr=[]; $prev=[];
            $r=$conn->query("SELECT DATE(created_at) as d, SUM(total_amount) as t FROM sales WHERE DATE(created_at) BETWEEN '{$thisMonthStart}' AND LAST_DAY('{$thisMonthStart}') GROUP BY DATE(created_at) ORDER BY d");
            while($row=$r->fetch_assoc()) $curr[$row['d']]=(float)$row['t'];
            $r=$conn->query("SELECT DATE(created_at) as d, SUM(total_amount) as t FROM sales WHERE DATE(created_at) BETWEEN '{$lastMonthStart}' AND LAST_DAY('{$lastMonthStart}') GROUP BY DATE(created_at) ORDER BY d");
            while($row=$r->fetch_assoc()) $prev[$row['d']]=(float)$row['t'];
            $labels=[]; $cdata=[]; $pdata=[];
            for($i=0;$i<$maxDays;$i++){
                $d  = date('Y-m-d', strtotime($thisMonthStart." +{$i} days"));
                $pd = date('Y-m-d', strtotime($lastMonthStart." +{$i} days"));
                // Only include days that exist in each respective month
                if ((int)date('m', strtotime($d))  !== (int)date('m', strtotime($thisMonthStart))) break;
                $labels[]=date('M j', strtotime($d));
                $cdata[]=$curr[$d]??0;
                $pdata[]=(((int)date('m', strtotime($pd)) === (int)date('m', strtotime($lastMonthStart))) ? ($prev[$pd]??0) : 0);
            }
            $thisMonLabel = date('F Y', strtotime($thisMonthStart));
            $lastMonLabel = date('F Y', strtotime($lastMonthStart));
            return ['labels'=>$labels,'current'=>$cdata,'previous'=>$pdata,'curr_label'=>$thisMonLabel,'prev_label'=>$lastMonLabel];
        case 'quarterly':
            $qStart  = date('Y-m-d', mktime(0,0,0, floor((date('n')-1)/3)*3+1, 1, date('Y')));
            $lqStart = date('Y-m-d', strtotime($qStart.' -3 months'));
            $lqEnd   = date('Y-m-d', strtotime($qStart.' -1 day'));
            $curr=[]; $prev=[];
            $r=$conn->query("SELECT DATE_FORMAT(created_at,'%Y-%m') as m, SUM(total_amount) as t FROM sales WHERE DATE(created_at) >= '{$qStart}' GROUP BY m ORDER BY m");
            while($row=$r->fetch_assoc()) $curr[$row['m']]=(float)$row['t'];
            $r=$conn->query("SELECT DATE_FORMAT(created_at,'%Y-%m') as m, SUM(total_amount) as t FROM sales WHERE DATE(created_at) BETWEEN '{$lqStart}' AND '{$lqEnd}' GROUP BY m ORDER BY m");
            while($row=$r->fetch_assoc()) $prev[$row['m']]=(float)$row['t'];
            $labels=[]; $cdata=[]; $pdata=[];
            for($i=0;$i<3;$i++){
                $m  = date('Y-m', strtotime($qStart." +{$i} months"));
                $pm = date('Y-m', strtotime($lqStart." +{$i} months"));
                $labels[]=date('M Y', strtotime($m.'-01'));
                $cdata[]=$curr[$m]??0; $pdata[]=$prev[$pm]??0;
            }
            $qLabel  = 'Q'.ceil(date('n',strtotime($qStart))/3).' '.date('Y',strtotime($qStart));
            $lqLabel = 'Q'.ceil(date('n',strtotime($lqStart))/3).' '.date('Y',strtotime($lqStart));
            return ['labels'=>$labels,'current'=>$cdata,'previous'=>$pdata,'curr_label'=>$qLabel.' (This Quarter)','prev_label'=>$lqLabel.' (Last Quarter)'];
        case 'yearly':
            $curr=[]; $prev=[];
            $thisYearStart=date('Y').'-01-01';
            $lastYearStart=(date('Y')-1).'-01-01';
            $lastYearEnd=(date('Y')-1).'-12-31 23:59:59';
            $r=$conn->query("SELECT DATE_FORMAT(created_at,'%Y-%m') as m, SUM(total_amount) as t FROM sales WHERE created_at>='{$thisYearStart}' GROUP BY m ORDER BY m");
            while($row=$r->fetch_assoc()) $curr[$row['m']]=(float)$row['t'];
            $r=$conn->query("SELECT DATE_FORMAT(created_at,'%Y-%m') as m, SUM(total_amount) as t FROM sales WHERE created_at BETWEEN '{$lastYearStart}' AND '{$lastYearEnd}' GROUP BY m ORDER BY m");
            while($row=$r->fetch_assoc()) $prev[$row['m']]=(float)$row['t'];
            $labels=[]; $cdata=[]; $pdata=[];
            // Always show all 12 months — future months will simply be 0
            for($i=1;$i<=12;$i++){
                $m=date('Y').'-'.str_pad($i,2,'0',STR_PAD_LEFT);
                $pm=(date('Y')-1).'-'.str_pad($i,2,'0',STR_PAD_LEFT);
                $labels[]=date('M',strtotime($m.'-01'));
                $cdata[]=$curr[$m]??0; $pdata[]=$prev[$pm]??0;
            }
            return ['labels'=>$labels,'current'=>$cdata,'previous'=>$pdata,'curr_label'=>date('Y').' (This Year)','prev_label'=>(date('Y')-1).' (Last Year)'];
    }
    return ['labels'=>[],'current'=>[],'previous'=>[],'curr_label'=>'Current','prev_label'=>'Previous'];
}
$periodChartData = [
    'today'     => getPeriodChartData($conn,'today'),
    'weekly'    => getPeriodChartData($conn,'weekly'),
    'monthly'   => getPeriodChartData($conn,'monthly'),
    'quarterly' => getPeriodChartData($conn,'quarterly'),
    'yearly'    => getPeriodChartData($conn,'yearly'),
];

$currentPeriod  = (float)($conn->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetch_row()[0]);
$previousPeriod = (float)($conn->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL 60 DAY) AND DATE_SUB(NOW(), INTERVAL 31 DAY)")->fetch_row()[0]);
$growthRate      = ($previousPeriod > 0) ? (($currentPeriod - $previousPeriod) / $previousPeriod) * 100 : 100;

$historicalSales = [];
// Pull full history for the chart; WMA/accuracy still uses the 60-day slice above
$sq = $conn->query("SELECT DATE(created_at) as sale_date, SUM(total_amount) as daily_total FROM sales GROUP BY DATE(created_at) ORDER BY sale_date ASC");
while ($r = $sq->fetch_assoc()) { $historicalSales[] = ['date'=>$r['sale_date'],'total'=>(float)$r['daily_total']]; }

$count = count($historicalSales);
$averageDaily = 0; $trendFactor = 1; $forecastedTotal = 0; $accuracy = 0;
if ($count > 0) {
    $weights = []; $wSum = 0;
    for ($i = 0; $i < $count; $i++) { $w = $i + 1; $weights[] = $w; $wSum += $w; }
    $wma = 0;
    foreach ($historicalSales as $i => $d) { $wma += ($d['total'] * $weights[$i]); }
    $averageDaily = $wSum > 0 ? $wma / $wSum : 0;
    $half = max(1, floor($count / 2));
    $first  = array_sum(array_slice(array_column($historicalSales,'total'), 0,  $half)) / $half;
    $second = array_sum(array_slice(array_column($historicalSales,'total'), -$half)) / $half;
    $trendFactor = ($first > 0) ? ($second / $first) : 1;
    $trendFactor = max(0.5, min(2.0, $trendFactor));
    $forecastedTotal = $averageDaily * 30 * $trendFactor;
    // ── IMPROVED ACCURACY: Remove outliers first ─────────────────────
// ── ROBUST ACCURACY: Median-based with IQR outlier removal ───────
$allTotals = array_column($historicalSales, 'total');
sort($allTotals);
$cnt = count($allTotals);

// Step 1: Compute median (middle value — not affected by spikes)
$median = ($cnt % 2 === 0)
    ? ($allTotals[$cnt/2 - 1] + $allTotals[$cnt/2]) / 2
    : $allTotals[floor($cnt/2)];

// Step 2: Compute IQR (interquartile range)
$q1 = $allTotals[floor($cnt * 0.25)];
$q3 = $allTotals[floor($cnt * 0.75)];
$iqr = $q3 - $q1;

// Step 3: Filter outliers — keep only values within 1.5x IQR
$cleanVals = array_filter($allTotals,
    fn($v) => $v >= ($q1 - 1.5 * $iqr) && $v <= ($q3 + 1.5 * $iqr)
);
$cleanVals = array_values($cleanVals);

// Step 4: Recompute a clean WMA baseline without outliers
$cleanBaseline = 0; $cleanWSum = 0;
foreach ($cleanVals as $wi => $val) {
    $w = $wi + 1;
    $cleanBaseline += $val * $w;
    $cleanWSum += $w;
}
$cleanBaseline = $cleanWSum > 0 ? $cleanBaseline / $cleanWSum : $averageDaily;

// Step 5: Compute accuracy against clean baseline
$last7 = array_slice($historicalSales, -7);
$errors = [];
foreach ($last7 as $d) {
    // Skip zero days
    if ($d['total'] <= 0) continue;
    
    // Cap individual error at 100% so one bad day can't tank the score
    $err = min(1.0, abs($d['total'] - $cleanBaseline) / $d['total']);
    $errors[] = $err;
}

// Step 6: Calculate final accuracy
if (count($errors) > 0) {
    $mape = (array_sum($errors) / count($errors)) * 100;
    $accuracy = max(0, min(100, round(100 - $mape, 1)));
} else {
    $accuracy = 75; // not enough data default
}
}

// Restock Recommendation — based on last 30 days velocity, not all-time totals
$topProductRes = $conn->query("
    SELECT p.name, p.stock, p.cost,
           COALESCE(SUM(si.quantity), 0) as sold_30d
    FROM sale_items si
    JOIN products p  ON si.prod_id = p.prod_id
    JOIN sales s     ON si.sale_id = s.sale_id
    WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY si.prod_id
    ORDER BY sold_30d DESC
    LIMIT 1
")->fetch_assoc();

// Daily velocity from last 30 days, projected over next 30 days with trend factor
$dailyVelocity   = ($topProductRes['sold_30d'] ?? 0) / 30;
$predictedDemand = round($dailyVelocity * 30 * $trendFactor); // next 30-day projected need
$safetyBuffer    = round($predictedDemand * 0.20);            // 20% safety stock buffer
$reorderTarget   = $predictedDemand + $safetyBuffer;
$currentStock    = (int)($topProductRes['stock'] ?? 0);
$unitsToReorder  = max(0, $reorderTarget - $currentStock);

$forecastPoints = [];
for ($i = 1; $i <= 7; $i++) {
    $forecastPoints[] = round($averageDaily * $trendFactor * (1 + ($i * 0.01 * ($trendFactor - 1))), 2);
}

$profitData = $conn->query("
    SELECT p.name, c.name as cat_name,
           COALESCE(SUM(si.quantity),0) as total_sold,
           COALESCE(SUM(si.quantity * si.unit_price),0) as gross_revenue,
           COALESCE(SUM(si.quantity * COALESCE(p.cost, p.price * 0.6)),0) as total_cost,
           p.price as selling_price,
           COALESCE(p.cost, p.price * 0.6) as unit_cost
    FROM products p
    JOIN categories c ON p.cat_id = c.cat_id
    LEFT JOIN sale_items si ON p.prod_id = si.prod_id
    LEFT JOIN sales s ON si.sale_id = s.sale_id
    GROUP BY p.prod_id
    HAVING COALESCE(SUM(si.quantity * si.unit_price),0) > 0
    ORDER BY (COALESCE(SUM(si.quantity * si.unit_price),0) - COALESCE(SUM(si.quantity * COALESCE(p.cost, p.price * 0.6)),0)) DESC
")->fetch_all(MYSQLI_ASSOC);

$totalGrossRev  = array_sum(array_column($profitData, 'gross_revenue'));
$totalCostOfGoodsSold = array_sum(array_column($profitData, 'total_cost'));
$totalGrossProfit = $totalGrossRev - $totalCostOfGoodsSold;
$overallGrossMargin = ($totalGrossRev > 0) ? round(($totalGrossProfit / $totalGrossRev) * 100, 1) : 0;
$estimatedOpex  = $totalGrossRev * 0.10;
$estimatedNetProfit = $totalGrossProfit - $estimatedOpex;
$netMargin      = ($totalGrossRev > 0) ? round(($estimatedNetProfit / $totalGrossRev) * 100, 1) : 0;

$monthlyProfit = $conn->query("
    SELECT DATE_FORMAT(s.created_at,'%Y-%m') as month_key,
           DATE_FORMAT(s.created_at,'%b %Y') as month_label,
           SUM(si.quantity * si.unit_price) as revenue,
           SUM(si.quantity * COALESCE(p.cost, p.price * 0.6)) as cogs
    FROM sales s
    JOIN sale_items si ON s.sale_id = si.sale_id
    JOIN products p ON si.prod_id = p.prod_id
    WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(s.created_at,'%Y-%m'), DATE_FORMAT(s.created_at,'%b %Y')
    ORDER BY DATE_FORMAT(s.created_at,'%Y-%m') ASC
")->fetch_all(MYSQLI_ASSOC);

$avgOrderVal = $conn->query("SELECT COALESCE(AVG(total_amount),0) as avg FROM sales")->fetch_assoc()['avg'] ?? 0;

$whatifProducts = $conn->query("
    SELECT p.prod_id, p.name, p.price,
           COALESCE(p.cost, p.price * 0.6) as cost,
           COALESCE(SUM(CASE WHEN s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN si.quantity ELSE 0 END),0) as monthly_sold,
           COALESCE(SUM(si.quantity),0) as total_sold,
           MAX(s.created_at) as last_sale
    FROM products p
    LEFT JOIN sale_items si ON p.prod_id = si.prod_id
    LEFT JOIN sales s ON si.sale_id = s.sale_id
    GROUP BY p.prod_id
    HAVING COALESCE(SUM(si.quantity),0) > 0
    ORDER BY last_sale DESC, total_sold DESC
")->fetch_all(MYSQLI_ASSOC);

$lowStock   = $conn->query("SELECT name, stock FROM products WHERE stock > 0 AND stock < 10 ORDER BY stock ASC LIMIT 5")->fetch_all(MYSQLI_ASSOC);
$outOfStock = $conn->query("SELECT name FROM products WHERE stock = 0")->fetch_all(MYSQLI_ASSOC);

// ── NEW: Stock Turnover Rate Ratio (how many times stock sold through in 30 days) ──
// Formula: Units Sold / Average Stock Level. Higher = better (stock moving fast)
$turnoverData = $conn->query("
    SELECT p.prod_id, p.name, p.stock, c.name as cat_name,
           COALESCE(SUM(si.quantity),0) as sold_30d,
           p.price,
           COALESCE(p.cost, p.price*0.6) as cost,
           COALESCE(SUM(si.quantity)/NULLIF(DATEDIFF(NOW(),MIN(s.created_at)),0),0) as daily_vel
    FROM products p
    JOIN categories c ON p.cat_id=c.cat_id
    LEFT JOIN sale_items si ON p.prod_id=si.prod_id
    LEFT JOIN sales s ON si.sale_id=s.sale_id AND s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY p.prod_id
    HAVING p.stock > 0
    ORDER BY (COALESCE(SUM(si.quantity),0)/NULLIF(p.stock,0)) DESC
    LIMIT 20
")->fetch_all(MYSQLI_ASSOC);
foreach($turnoverData as &$t) {
    $t['turnover']     = ($t['stock']>0 && $t['sold_30d']>0) ? round($t['sold_30d']/$t['stock'],2) : 0;
    $t['turnover_lbl'] = $t['turnover'] >= 1 ? 'Fast' : ($t['turnover'] >= 0.3 ? 'Normal' : 'Slow');
    // Break-even: how many units must sell to cover current stock cost
    $t['breakeven_units'] = ($t['price']>$t['cost']) ? ceil(($t['stock']*$t['cost'])/($t['price']-$t['cost'])) : 'N/A';
    // Days of stock remaining at current velocity
    $t['days_remain']  = ($t['daily_vel']>0) ? floor($t['stock']/$t['daily_vel']) : 999;
    // Lead time alert: flag if days_remain < 7 (critically low)
    $t['lead_alert']   = ($t['days_remain'] < 7 && $t['days_remain'] < 999);
}
unset($t);

// ── NEW: Category Profit Margin ──
$catProfitData = $conn->query("
    SELECT c.name as cat_name,
           COALESCE(SUM(si.quantity*si.unit_price),0) as rev,
           COALESCE(SUM(si.quantity*COALESCE(p.cost,p.price*0.6)),0) as cost,
           COALESCE(SUM(si.quantity),0) as units
    FROM categories c
    LEFT JOIN products p ON c.cat_id=p.cat_id
    LEFT JOIN sale_items si ON p.prod_id=si.prod_id
    LEFT JOIN sales s ON si.sale_id=s.sale_id
    GROUP BY c.cat_id HAVING rev>0 ORDER BY rev DESC
")->fetch_all(MYSQLI_ASSOC);
foreach($catProfitData as &$cp) {
    $cp['margin'] = ($cp['rev']>0) ? round((($cp['rev']-$cp['cost'])/$cp['rev'])*100,1) : 0;
    $cp['profit'] = $cp['rev'] - $cp['cost'];
}
unset($cp);

// ── NEW: YoY Monthly Overlay (this year vs last year side by side) ──
$yoyData = [];
for($m=1;$m<=12;$m++){
    $mStr = str_pad($m,2,'0',STR_PAD_LEFT);
    $thisY = date('Y').'-'.$mStr;
    $lastY = (date('Y')-1).'-'.$mStr;
    $curr = (float)($conn->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE_FORMAT(created_at,'%Y-%m')='{$thisY}'")->fetch_row()[0]);
    $prev = (float)($conn->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE_FORMAT(created_at,'%Y-%m')='{$lastY}'")->fetch_row()[0]);
    $yoyData[] = ['month'=>date('M',mktime(0,0,0,$m,1)),'curr'=>$curr,'prev'=>$prev];
}

// ── NEW: Suggested Reorder Quantities (for all low/out products) ──
$restockSuggestions = $conn->query("
    SELECT p.prod_id, p.name, p.stock, p.price,
           COALESCE(p.cost,p.price*0.6) as cost,
           c.name as cat_name,
           COALESCE(SUM(CASE WHEN s.created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY) THEN si.quantity ELSE 0 END),0) as sold_30d,
           COALESCE(SUM(CASE WHEN s.created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN si.quantity ELSE 0 END),0) as sold_7d
    FROM products p
    JOIN categories c ON p.cat_id=c.cat_id
    LEFT JOIN sale_items si ON p.prod_id=si.prod_id
    LEFT JOIN sales s ON si.sale_id=s.sale_id
    WHERE p.stock < 10
    GROUP BY p.prod_id
    ORDER BY p.stock ASC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);
foreach($restockSuggestions as &$rs) {
    $daily = $rs['sold_30d']/30;
    $proj30 = round($daily*30*1.1); // 10% buffer
    $safety = round($proj30*0.2);
    $rs['suggested_qty'] = max(10, $proj30+$safety-$rs['stock']);
    $rs['capital_needed'] = round($rs['suggested_qty']*$rs['cost'],2);
    $rs['days_remain'] = ($daily>0) ? floor($rs['stock']/$daily) : 999;
    $rs['urgency'] = ($rs['stock']<=0)?'Out of Stock':($rs['days_remain']<=3?'Critical':($rs['days_remain']<=7?'Urgent':'Low'));
}
unset($rs);

// ── NEW: Bundle Suggestions (pair slow movers with top sellers) ──
$topSeller = $conn->query("
    SELECT p.name as ts_name, COALESCE(SUM(si.quantity),0) as ts_sold
    FROM products p JOIN sale_items si ON p.prod_id=si.prod_id
    JOIN sales s ON si.sale_id=s.sale_id
    WHERE s.created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY)
    GROUP BY p.prod_id ORDER BY ts_sold DESC LIMIT 1
")->fetch_assoc();
$bundleRecs = $conn->query("
    SELECT p.name, p.stock, p.price, COALESCE(SUM(si.quantity),0) as sold_30d
    FROM products p
    LEFT JOIN sale_items si ON p.prod_id=si.prod_id
    LEFT JOIN sales s ON si.sale_id=s.sale_id AND s.created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY)
    GROUP BY p.prod_id HAVING sold_30d < 3 AND p.stock > 5
    ORDER BY p.stock DESC LIMIT 4
")->fetch_all(MYSQLI_ASSOC);

// ── NEW: Last updated timestamp ──
$lastUpdated = date('M d, Y · g:i A');
$topBuyers  = $conn->query("
    SELECT c.name, COALESCE(SUM(s.total_amount),0) as spent, COUNT(s.sale_id) as visits
    FROM customers c JOIN sales s ON c.cust_id = s.cust_id
    WHERE s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY c.cust_id ORDER BY spent DESC LIMIT 3
")->fetch_all(MYSQLI_ASSOC);
$slowMovers = $conn->query("
    SELECT p.name, COALESCE(SUM(si.quantity),0) as sold, p.stock
    FROM products p LEFT JOIN sale_items si ON p.prod_id = si.prod_id
    LEFT JOIN sales s ON si.sale_id = s.sale_id AND s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY p.prod_id HAVING sold < 3 AND p.stock > 10 ORDER BY p.stock DESC LIMIT 5
")->fetch_all(MYSQLI_ASSOC);
$peakHour = $conn->query("
    SELECT HOUR(created_at) as hr, COUNT(*) as cnt
    FROM sales WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY hr ORDER BY cnt DESC LIMIT 1
")->fetch_assoc();
$peakDay = $conn->query("
    SELECT DAYNAME(created_at) as dn, COUNT(*) as cnt
    FROM sales WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY dn ORDER BY cnt DESC LIMIT 1
")->fetch_assoc();

$products_q = $conn->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.cat_id = c.cat_id ORDER BY p.name ASC");
$productList = [];
while($row = $products_q->fetch_assoc()) { $productList[] = $row; }
$totalProducts  = count($productList);
$outOfStockCnt  = count(array_filter($productList, fn($p)=>$p['stock']<=0));
$lowStockCnt    = count(array_filter($productList, fn($p)=>$p['stock']>0 && $p['stock']<10));
$healthyCnt     = $totalProducts - $outOfStockCnt - $lowStockCnt;

$topSellers = $conn->query("
    SELECT p.name, p.stock, c.name as cat,
           COALESCE(SUM(si.quantity),0) as sold_30d,
           COALESCE(SUM(si.quantity * si.unit_price),0) as rev_30d
    FROM products p
    JOIN categories c ON p.cat_id = c.cat_id
    LEFT JOIN sale_items si ON p.prod_id = si.prod_id
    LEFT JOIN sales s ON si.sale_id = s.sale_id AND s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY p.prod_id
    ORDER BY sold_30d DESC LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

$recentTx = $conn->query("
    SELECT s.sale_id, s.total_amount, s.created_at,
           COALESCE(c.name,'Walk-in') as customer
    FROM sales s
    LEFT JOIN customers c ON s.cust_id = c.cust_id
    ORDER BY s.created_at DESC LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

$catStockHealth = $conn->query("
    SELECT c.name, COUNT(p.prod_id) as total,
           SUM(CASE WHEN p.stock<=0 THEN 1 ELSE 0 END) as out_of_stock,
           SUM(CASE WHEN p.stock>0 AND p.stock<10 THEN 1 ELSE 0 END) as low_stock,
           SUM(CASE WHEN p.stock>=10 THEN 1 ELSE 0 END) as ok_stock
    FROM categories c
    LEFT JOIN products p ON c.cat_id = p.cat_id
    GROUP BY c.cat_id ORDER BY total DESC LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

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
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TradeAvenue | DSS</title>
<link rel="icon" type="image/x-icon" href="images/logo_transparent.png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; transition:background-color .35s ease,border-color .35s ease,color .35s ease,box-shadow .35s ease; }
.nav-sidebar { transition:width .3s cubic-bezier(.4,0,.2,1),background-color .35s ease !important; }
.nav-label   { transition:opacity .2s ease !important; }

@keyframes modalPop  { from{opacity:0;transform:scale(.92) translateY(20px);}to{opacity:1;transform:scale(1) translateY(0);} }
@keyframes slideDown { from{transform:translateY(-40px);opacity:0;}to{transform:translateY(0);opacity:1;} }
@keyframes fadeIn    { from{opacity:0;transform:translateY(10px);}to{opacity:1;transform:translateY(0);} }
@keyframes pulse     { 0%,100%{opacity:1;} 50%{opacity:.5;} }
@keyframes spin      { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
@keyframes pulse-ring { 0%{box-shadow:0 0 0 0 rgba(22,130,23,.5);} 70%{box-shadow:0 0 0 10px rgba(22,130,23,0);} 100%{box-shadow:0 0 0 0 rgba(22,130,23,0);} }

body {
  font-family:'Poppins',sans-serif;
  background:var(--bg);
  background-image:radial-gradient(ellipse 55% 38% at 0% 0%,rgba(22,130,23,.09) 0%,transparent 68%);
  color:var(--tx); min-height:100vh; overflow-x:hidden; padding-left:70px;
  font-size:15px; line-height:1.5;
}

/* ── FONT SIZE SCALING ──
   Target only .dss-main (topbar + content) so the fixed sidebar is never zoomed. ── */
.dss-main { transition: zoom 0.15s ease; }
html.fs-n2 .dss-main { zoom:0.82; }
html.fs-n1 .dss-main { zoom:0.91; }
html.fs-1  .dss-main { zoom:1.08; }
html.fs-2  .dss-main { zoom:1.15; }
html.fs-3  .dss-main { zoom:1.22; }
html.fs-4  .dss-main { zoom:1.30; }
/* Force sidebar to never scale regardless of any parent zoom */
.nav-sidebar { zoom:1 !important; }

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
.sdot { width:7px; height:7px; border-radius:50%; background:var(--G); animation:dsspulse 2s infinite; flex-shrink:0; }
.slbl { font-size:11px; font-weight:700; color:var(--tx2); text-transform:uppercase; letter-spacing:.9px; }
.sys-chip { display:flex; align-items:center; gap:6px; padding:6px 13px; border-radius:30px; background:var(--card); border:1px solid var(--bd); font-size:13px; font-weight:600; color:var(--tx2); white-space:nowrap; }
.sys-chip i { font-size:15px; }
@keyframes dsspulse { 0%,100%{opacity:1;} 50%{opacity:.4;} }
.online { color:var(--G); } .offline { color:var(--D); }
.charging { color:var(--G); animation:dsspulse 2s infinite; }
#weather-icon { color:var(--Y); }
.search-area { flex:0 1 300px; position:relative; }
.search-area input { width:100%; padding:8px 36px 8px 36px; border-radius:30px; border:1px solid var(--bd); background:var(--card); color:var(--tx); outline:none; font-family:'Poppins',sans-serif; font-size:13px; transition:.2s; }
.search-area input:focus { border-color:var(--G); background:var(--cardH); }
body.light-mode .search-area input { background:var(--sf2); }
.search-area input::placeholder { color:var(--tx3); }
.search-area i.search-icon { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--tx3); font-size:14px; }
.search-area i.refresh-btn { position:absolute; right:11px; top:50%; transform:translateY(-50%); color:var(--tx3); cursor:pointer; transition:.3s; }
.search-area i.refresh-btn:hover { color:var(--G); }
.search-area i.refresh-btn.spinning { animation:dssspin 1s linear infinite; color:var(--G); }
@keyframes dssspin { from{transform:translateY(-50%) rotate(0deg);}to{transform:translateY(-50%) rotate(360deg);} }
.refresh-overlay { position:fixed; inset:0; background:rgba(0,0,0,.72); display:none; flex-direction:column; justify-content:center; align-items:center; z-index:9999; backdrop-filter:blur(6px); }
.refresh-overlay.active { display:flex; }
.action-icons { display:flex; gap:6px; align-items:center; position:relative; }
.nav-btn { background:none; border:1px solid transparent; color:var(--tx2); font-size:20px; cursor:pointer; width:38px; height:38px; border-radius:9px; display:flex; align-items:center; justify-content:center; transition:.18s; position:relative; }
.nav-btn:hover { color:var(--G); background:var(--GL); border-color:var(--GB); }
.notif-badge { position:absolute; top:5px; right:5px; width:8px; height:8px; background:var(--D); border-radius:50%; border:2px solid var(--sf); }

/* DROPDOWNS */
.dropdown{position:absolute;top:48px;right:0;width:306px;background:var(--mbg);border:1px solid var(--bd);border-radius:var(--r);display:none;flex-direction:column;z-index:1000;box-shadow:var(--shl);overflow:hidden;}
.dropdown.active{display:flex;}
.dropdown-header{padding:12px 16px;font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;border-bottom:1px solid var(--bd);color:var(--tx2);display:flex;align-items:center;justify-content:space-between;}
.dropdown-header span{color:var(--G);}
.dropdown-item{padding:12px 18px;display:flex;align-items:center;gap:11px;color:var(--tx2);text-decoration:none;font-size:14px;font-weight:500;transition:.15s;}
.dropdown-item:hover{background:var(--GL);color:var(--tx);}
.notif-item{display:flex;align-items:center;gap:11px;padding:10px 14px;cursor:pointer;text-decoration:none;border-bottom:1px solid var(--bd);transition:background .18s;}
.notif-item:last-child{border-bottom:none;}
.notif-item:hover{background:var(--card-bg);}
body.light-mode .notif-item:hover{background:rgba(0,0,0,.04);}
.notif-item:hover .notif-arrow{opacity:1;transform:translateX(0);}
.notif-icon-wrap{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
.notif-icon-wrap.critical{background:rgba(255,62,62,.12);border:1px solid rgba(255,62,62,.25);color:var(--D);}
.notif-icon-wrap.low{background:rgba(241,196,15,.1);border:1px solid rgba(241,196,15,.25);color:var(--Y);}
.notif-icon-wrap.ok{background:rgba(22,130,23,.12);border:1px solid rgba(22,130,23,.25);color:var(--G);}
.notif-text-group{flex:1;min-width:0;}
.notif-name{font-size:14px;font-weight:600;color:var(--tx);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-sub{font-size:12px;color:var(--tx2);margin-top:1px;}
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
.confirm-box-icon-zone.danger-zone  { background:linear-gradient(160deg,rgba(255,62,62,.08) 0%,transparent 60%); }
.confirm-box-icon-zone.yellow-zone  { background:linear-gradient(160deg,rgba(241,196,15,.08) 0%,transparent 60%); }
.confirm-box-icon-zone.blue-zone    { background:linear-gradient(160deg,rgba(52,152,219,.08) 0%,transparent 60%); }
.confirm-icon-ring { width:64px; height:64px; border-radius:50%; margin:0 auto 16px; display:flex; align-items:center; justify-content:center; font-size:28px; }
.confirm-icon-ring.green  { background:rgba(22,130,23,.15);  border:2px solid rgba(22,130,23,.35);  color:var(--xbox-green); }
.confirm-icon-ring.red    { background:rgba(255,62,62,.12);  border:2px solid rgba(255,62,62,.3);   color:var(--danger); }
.confirm-icon-ring.yellow { background:rgba(241,196,15,.12); border:2px solid rgba(241,196,15,.3);  color:var(--Y); }
.confirm-icon-ring.blue   { background:rgba(52,152,219,.12); border:2px solid rgba(52,152,219,.3);  color:#3498db; }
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

.toast-container { position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:99999; pointer-events:none; }
.toast { padding:11px 28px; border-radius:50px; color:white; font-weight:600; font-size:13px; display:flex; align-items:center; gap:8px; margin-bottom:8px; animation:slideDown .4s forwards; font-family:'Poppins',sans-serif; white-space:nowrap; }
.toast.success { background:var(--xbox-green); box-shadow:0 5px 15px rgba(22,130,23,.4); }
.toast.error   { background:var(--danger);     box-shadow:0 5px 15px rgba(255,62,62,.4); }
.toast.info    { background:#3498db;            box-shadow:0 5px 15px rgba(52,152,219,.4); }

/* ── DSS LAYOUT ── */
.dss-container { padding:28px 30px 50px; max-width:100%; overflow-x:hidden; }

/* ── LIVE INVENTORY INTELLIGENCE ── */
.neural-core-wrapper { background:var(--card-bg); border:1px solid var(--card-border); border-radius:20px; margin-bottom:24px; overflow:hidden; }
body.light-mode .neural-core-wrapper { background:var(--sf); }
.nc-header { display:flex; align-items:center; justify-content:space-between; padding:18px 24px; border-bottom:1px solid var(--card-border); background:linear-gradient(90deg,rgba(22,130,23,.06) 0%,transparent 60%); flex-wrap:wrap; gap:12px; }
.nc-header-left { display:flex; align-items:center; gap:14px; }
.nc-pulse-dot { width:10px; height:10px; border-radius:50%; background:var(--xbox-green); box-shadow:0 0 0 3px rgba(22,130,23,.2); animation:pulse-ring 2s infinite; flex-shrink:0; }
.nc-title { font-size:16px; font-weight:800; letter-spacing:1px; color:var(--text-main); }
.nc-subtitle { font-size:12px; color:var(--xbox-green); font-weight:600; letter-spacing:.5px; margin-top:1px; }
.nc-header-stats { display:flex; gap:6px; flex-wrap:wrap; }
.nc-hstat { display:flex; align-items:center; gap:7px; padding:7px 14px; border-radius:30px; background:var(--card-bg); border:1px solid var(--card-border); font-size:12px; }
.nc-hstat i { color:var(--hc); font-size:15px; }
.nc-hstat-val { font-weight:700; color:var(--hc); }
.nc-hstat-lbl { color:var(--text-dim); font-size:12px; }
.nc-body { display:grid; grid-template-columns:1fr 1.1fr 1fr; gap:0; }
@media(max-width:1100px){ .nc-body{ grid-template-columns:1fr 1fr; } .nc-col:nth-child(3){ border-top:1px solid var(--card-border); grid-column:1/-1; } }
@media(max-width:700px) { .nc-body{ grid-template-columns:1fr; } .nc-col,.nc-col:nth-child(3){ border-right:none; border-top:1px solid var(--card-border); } }
.nc-col { padding:20px 22px; border-right:1px solid var(--card-border); }
.nc-col:last-child { border-right:none; }
.nc-col-mid { padding:20px 22px; }
.nc-col-title { font-size:11px; color:var(--xbox-green); font-weight:700; text-transform:uppercase; letter-spacing:.9px; display:flex; align-items:center; gap:7px; margin-bottom:14px; }
.nc-list { display:flex; flex-direction:column; gap:10px; }
.nc-list-item { display:flex; align-items:flex-start; gap:10px; }
.nc-tx-item  { display:flex; align-items:flex-start; gap:10px; }
.nc-rank { width:24px; height:24px; border-radius:6px; background:rgba(22,130,23,.12); border:1px solid rgba(22,130,23,.2); display:flex; align-items:center; justify-content:center; font-size:11px; font-weight:700; color:var(--xbox-green); flex-shrink:0; margin-top:2px; }
.nc-tx-icon { width:34px; height:34px; border-radius:8px; background:rgba(52,152,219,.1); border:1px solid rgba(52,152,219,.2); display:flex; align-items:center; justify-content:center; font-size:16px; color:#3498db; flex-shrink:0; }
.nc-item-body { flex:1; min-width:0; }
.nc-item-top { display:flex; justify-content:space-between; align-items:center; gap:6px; }
.nc-item-name { font-size:13px; font-weight:600; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:130px; }
.nc-item-rev { font-size:13px; font-weight:700; color:var(--text-dim); flex-shrink:0; }
.nc-item-sub { display:flex; justify-content:space-between; font-size:11px; color:var(--text-dim); margin-top:3px; }
.nc-bar-wrap { height:3px; background:var(--bd); border-radius:10px; margin-top:6px; overflow:hidden; }
.nc-bar { height:100%; border-radius:10px; transition:width .8s ease; }
.nc-cat-grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.nc-cat-card { display:flex; align-items:center; gap:10px; padding:10px 12px; background:var(--card-bg); border:1px solid var(--card-border); border-radius:12px; }
.nc-ring-svg { width:44px; height:44px; transform:rotate(-90deg); flex-shrink:0; }
.nc-ring-label { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-size:11px; font-weight:700; color:var(--text-main); }
.nc-cat-ring-wrap { position:relative; width:44px; height:44px; flex-shrink:0; }
.nc-cat-info { flex:1; min-width:0; }
.nc-cat-name { font-size:12px; font-weight:600; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:4px; }
.nc-cat-detail { display:flex; gap:8px; font-size:11px; }

/* ── MATRIX TABS ── */
.matrix-card { background:var(--card-bg); backdrop-filter:blur(15px); border:1px solid var(--card-border); border-radius:20px; padding:24px; }
.matrix-tabs { display:flex; gap:8px; margin-bottom:16px; overflow-x:auto; padding-bottom:8px; scrollbar-width:thin; scrollbar-color:var(--G) var(--bd); flex-shrink:0; }
.matrix-tabs::-webkit-scrollbar { height:5px; display:block; }
.matrix-tabs::-webkit-scrollbar-track { background:var(--bd); border-radius:10px; }
.matrix-tabs::-webkit-scrollbar-thumb { background:var(--G); border-radius:10px; }
.matrix-tab { flex-shrink:0; padding:10px 16px; background:var(--card-bg); border:1px solid var(--card-border); border-radius:12px; color:var(--text-dim); cursor:pointer; white-space:nowrap; font-size:13px; font-family:'Poppins',sans-serif; display:flex; align-items:center; gap:8px; }
.matrix-tab:hover { border-color:rgba(22,130,23,.35); color:var(--text-main); }
.matrix-tab.active { background:var(--xbox-green); color:#fff; border-color:var(--xbox-green); box-shadow:0 0 20px rgba(22,130,23,.3); }
.module-content { display:none; animation:fadeIn .35s ease; width:100%; min-width:0; }
.module-content.active { display:block; }

.stat-box {
  padding: 18px 20px;
  background: var(--card-bg);
  border-radius: 14px;
  border: 1px solid var(--card-border);
  position: relative;
  overflow: hidden;
}
body.light-mode .stat-box { background:var(--sf); }
body.light-mode .chart-box { background:var(--sf); }
body.light-mode .matrix-card { background:var(--sf); }
body.light-mode .ds-card { background:var(--sf); border-color:var(--bd); }
.stat-box::before {
  content:""; position:absolute; inset:0; border-radius:14px; opacity:0; transition:.3s;
}
.stat-box:hover::before { opacity:1; }
.stat-label {
  display: block;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .8px;
  color: var(--text-dim);
  margin-bottom: 6px;
}
.stat-val {
  display: block;
  font-size: 26px;
  font-weight: 700;
  line-height: 1.15;
  margin-bottom: 4px;
  font-family: 'Poppins', sans-serif;
}
.stat-sub {
  display: block;
  font-size: 12px;
  color: var(--text-dim);
  line-height: 1.5;
}
.stat-box.green  { border-left: 3px solid var(--xbox-green); }
.stat-box.yellow { border-left: 3px solid var(--Y); }
.stat-box.blue   { border-left: 3px solid #3498db; }
.stat-box.purple { border-left: 3px solid #9b59b6; }
.stat-box.red    { border-left: 3px solid var(--danger); }
.grid-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; margin-bottom:20px; }
.grid-stats-4 { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:20px; }
@media(max-width:1100px){ .grid-stats-4{ grid-template-columns:repeat(2,1fr); } }
@media(max-width:640px) { .grid-stats-4{ grid-template-columns:1fr; } }
.stat-bar-wrap { height:5px; background:var(--bd); border-radius:10px; margin-top:10px; overflow:hidden; }
.stat-bar { height:100%; border-radius:10px; transition:width 1s ease; }
.period-selector { display:flex; gap:10px; margin-bottom:20px; flex-wrap:wrap; }
.btn-period { background:var(--card-bg); color:var(--text-dim); border:1px solid var(--card-border); padding:10px 20px; border-radius:30px; font-weight:700; font-size:13px; cursor:pointer; transition:.3s; font-family:'Poppins',sans-serif; text-transform:uppercase; letter-spacing:.5px; }
body.light-mode .btn-period { background:var(--sf2); }
body.light-mode .btn-period.active { background:var(--xbox-green); color:#fff; border-color:var(--xbox-green); }
.btn-period:hover { border-color:rgba(22,130,23,.4); color:var(--text-main); }
.btn-period.active { background:var(--xbox-green); color:white; border-color:var(--xbox-green); box-shadow:0 0 15px rgba(22,130,23,.3); }
.diag-table { width:100%; border-collapse:collapse; }
.diag-table th { text-align:left; font-size:11px; color:var(--text-dim); text-transform:uppercase; padding:10px 8px; border-bottom:1px solid var(--card-border); letter-spacing:.7px; }
.diag-table td { padding:12px 8px; border-bottom:1px solid var(--card-border); font-size:14px; }
.diag-table tr:hover td { background:var(--card-bg); }
.diag-table tr:last-child td { border-bottom:none; }
.abc-badge { font-size:10px; padding:2px 8px; border-radius:5px; font-weight:700; letter-spacing:.5px; }
.badge-A { background:rgba(22,130,23,.2); color:var(--xbox-green); border:1px solid rgba(22,130,23,.3); }
.badge-B { background:var(--YL); color:var(--Y); border:1px solid var(--YB); }
.badge-C { background:rgba(255,255,255,.08); color:#888; border:1px solid rgba(255,255,255,.12); }
.btn-nav { background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); border-radius:6px; cursor:pointer; padding:3px 10px; font-size:13px; font-family:'Poppins',sans-serif; }
.btn-nav:hover { background:var(--xbox-green); border-color:var(--xbox-green); color:#fff; }
.ds-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:16px; margin-bottom:20px; }
.ds-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:16px; padding:20px; }
.ds-card-title { font-size:12px; color:var(--text-dim); text-transform:uppercase; letter-spacing:.8px; font-weight:700; display:flex; align-items:center; gap:8px; margin-bottom:14px; }
.ds-pager { display:flex; align-items:center; gap:4px; }
.ds-pager-info { font-size:10px; color:var(--text-dim); font-weight:600; min-width:32px; text-align:center; }
.btn-nav { width:22px; height:22px; border-radius:6px; background:var(--sf); border:1px solid var(--card-border); color:var(--text-dim); font-size:14px; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:.15s; padding:0; }
.btn-nav:hover { background:var(--xbox-green); color:#fff; border-color:var(--xbox-green); }
.btn-nav:disabled { opacity:.3; cursor:default; }
.ds-rec { display:flex; align-items:flex-start; gap:10px; padding:11px 0; border-bottom:1px solid var(--card-border); }
.ds-rec:last-child { border-bottom:none; padding-bottom:0; }
.ds-rec-icon { width:34px; height:34px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; margin-top:1px; }
.ds-rec-text { font-size:13px; color:var(--text-main); line-height:1.55; }
.ds-rec-sub  { font-size:12px; color:var(--text-dim); margin-top:2px; }

/* ── WHAT-IF ── */
.wi-help { display:inline-flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:50%; background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.15); color:var(--text-dim); font-size:10px; font-weight:700; cursor:help; margin-left:6px; position:relative; flex-shrink:0; }
.wi-help:hover { background:rgba(52,152,219,.2); border-color:#3498db; color:#3498db; }
.wi-help .wi-tooltip { display:none; position:absolute; bottom:calc(100% + 8px); left:50%; transform:translateX(-50%); width:240px; background:#1a1a1a; border:1px solid rgba(255,255,255,.12); border-radius:10px; padding:10px 12px; font-size:11px; color:var(--text-dim); line-height:1.6; font-weight:400; z-index:500; pointer-events:none; box-shadow:0 8px 24px rgba(0,0,0,.5); }
.wi-help .wi-tooltip::after { content:""; position:absolute; top:100%; left:50%; transform:translateX(-50%); border:5px solid transparent; border-top-color:#1a1a1a; }
.wi-help:hover .wi-tooltip { display:block; }
body.light-mode .wi-help .wi-tooltip { background:#fff; border-color:rgba(0,0,0,.12); color:#444; box-shadow:0 8px 24px rgba(0,0,0,.15); }
body.light-mode .wi-help .wi-tooltip::after { border-top-color:#fff; }
.sim-result-card { margin-top:16px; padding:16px; border-radius:12px; border:1px solid rgba(22,130,23,.25); background:rgba(22,130,23,.06); animation:fadeIn .35s ease; }
.sim-result-card.loss { border-color:rgba(255,62,62,.25); background:rgba(255,62,62,.05); }
.sim-result-card.neutral { border-color:rgba(52,152,219,.25); background:rgba(52,152,219,.05); }
.sim-kpi-row { display:flex; justify-content:space-between; align-items:center; padding:5px 0; border-bottom:1px solid var(--card-border); font-size:12px; }
.sim-kpi-row:last-child { border-bottom:none; }
.sim-verdict { margin-top:10px; padding:10px 12px; border-radius:8px; font-size:12px; line-height:1.6; }
.sim-verdict.gain   { background:rgba(22,130,23,.1);   color:#6be585; }
.sim-verdict.loss   { background:rgba(255,62,62,.1);   color:#ff8080; }
.sim-verdict.neutral{ background:rgba(52,152,219,.1);  color:#7bbfed; }
.scenario-panel { background:var(--card-bg); border:1px solid var(--card-border); border-radius:16px; padding:22px; }
body.light-mode .scenario-panel { background:var(--sf); }
body.light-mode .wi-panel { background:var(--sf); }
body.light-mode .wi-scenario-btn { background:var(--sf2); }
body.light-mode .turnover-table tr:hover td { background:var(--sf2); }
.input-row { display:flex; align-items:center; gap:10px; margin-bottom:12px; }
.input-row label { font-size:11px; color:var(--text-dim); width:140px; flex-shrink:0; text-transform:uppercase; letter-spacing:.6px; }
.input-row input[type=range] { flex:1; accent-color:var(--xbox-green); }
.input-row .val-badge { min-width:52px; text-align:right; font-size:13px; font-weight:700; color:var(--xbox-green); }
.whatif-result { margin-top:16px; padding:16px; background:rgba(22,130,23,.06); border:1px solid rgba(22,130,23,.2); border-radius:12px; }
.whatif-result-row { display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--card-border); font-size:13px; }
.whatif-result-row:last-child { border-bottom:none; }
.wi-scenario-btn { display:flex; align-items:center; gap:10px; padding:12px 14px; border-radius:12px; border:1px solid var(--card-border); background:var(--card-bg); cursor:pointer; transition:.2s; }
.wi-scenario-btn:hover { border-color:rgba(22,130,23,.3); background:rgba(22,130,23,.04); }
.wi-scenario-btn.active { border-color:var(--xbox-green); background:rgba(22,130,23,.07); box-shadow:0 0 12px rgba(22,130,23,.12); }
.wi-scn-icon { width:32px; height:32px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; }
.wi-scn-name { font-size:12px; font-weight:700; color:var(--text-main); }
.wi-scn-desc { font-size:11px; color:var(--text-dim); margin-top:1px; }
.wi-panel { background:var(--card-bg); border:1px solid var(--card-border); border-radius:16px; padding:22px; animation:fadeIn .25s ease; }
.wi-panel-header { padding-bottom:14px; border-bottom:1px solid var(--card-border); }
.run-btn { width:100%; margin-top:14px; padding:12px; background:var(--xbox-green); color:white; border:none; border-radius:10px; font-weight:700; font-size:13px; cursor:pointer; font-family:'Poppins',sans-serif; display:flex; align-items:center; justify-content:center; gap:8px; }
.run-btn:hover { filter:brightness(1.12); box-shadow:0 4px 14px rgba(22,130,23,.4); }

/* ── PRODUCT SEARCH (Price Simulator) ── */
.wi-search-wrap { position:relative; width:100%; }
.wi-search-input {
  width:100%; background:var(--input-bg); border:1px solid var(--input-border);
  color:var(--text-main); padding:9px 12px 9px 34px; border-radius:8px; outline:none;
  font-family:'Poppins',sans-serif; font-size:12px; box-sizing:border-box; transition:border-color .2s;
}
.wi-search-input:focus { border-color:var(--xbox-green); }
.wi-search-icon {
  position:absolute; left:10px; top:50%; transform:translateY(-50%);
  color:var(--text-dim); font-size:15px; pointer-events:none;
}
.wi-dropdown {
  position:absolute; top:calc(100% + 4px); left:0; right:0;
  background:var(--surface-1); border:1px solid var(--input-border);
  border-radius:8px; max-height:180px; overflow-y:auto; z-index:999;
  display:none; box-shadow:0 6px 20px rgba(0,0,0,.4);
}
body.light-mode .wi-dropdown { background:#fff; box-shadow:0 6px 20px rgba(0,0,0,.15); }
.wi-dropdown.open { display:block; }
.wi-drop-item {
  padding:9px 12px; font-size:12px; color:var(--text-main); cursor:pointer;
  display:flex; justify-content:space-between; align-items:center; gap:8px;
  border-bottom:1px solid var(--card-border); transition:background .15s;
}
body.light-mode .wi-drop-item { border-bottom-color:rgba(0,0,0,.05); }
.wi-drop-item:last-child { border-bottom:none; }
.wi-drop-item:hover, .wi-drop-item.wi-active { background:rgba(22,130,23,.12); color:var(--xbox-green); }
.wi-drop-name { flex:1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.wi-drop-price { font-size:11px; color:var(--text-dim); white-space:nowrap; }
.wi-drop-item:hover .wi-drop-price { color:var(--xbox-green); opacity:.7; }
.wi-drop-empty { padding:10px 12px; font-size:12px; color:var(--text-dim); text-align:center; }

/* ── INVENTORY TURNOVER / BREAK-EVEN TABLE ── */
.turnover-table { width:100%; border-collapse:collapse; }
.turnover-table th { font-size:11px; font-weight:700; color:var(--text-dim); text-transform:uppercase; padding:8px 10px; border-bottom:1px solid var(--card-border); letter-spacing:.8px; text-align:left; }
.turnover-table td { padding:11px 10px; font-size:14px; border-bottom:1px solid var(--card-border); vertical-align:middle; }
.turnover-table tr:last-child td { border-bottom:none; }
.turnover-table tr:hover td { background:var(--card-bg); }
body.light-mode .turnover-table td { border-bottom-color:rgba(0,0,0,.04); }
.tr-badge { display:inline-flex; padding:3px 9px; border-radius:20px; font-size:11px; font-weight:700; }
.tr-fast   { background:rgba(22,130,23,.15);  color:var(--xbox-green); }
.tr-normal { background:rgba(52,152,219,.12); color:#3498db; }
.tr-slow   { background:rgba(255,62,62,.1);   color:var(--danger); }
.lead-alert-badge { display:inline-flex; align-items:center; gap:3px; padding:3px 8px; border-radius:20px; font-size:11px; font-weight:700; background:rgba(255,62,62,.12); color:var(--danger); border:1px solid rgba(255,62,62,.25); animation:dsspulse 1.5s infinite; }

/* ── RESTOCK SUGGESTIONS ── */
.restock-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:14px; padding:14px 16px; margin-bottom:10px; display:flex; align-items:flex-start; gap:14px; }
.restock-card:last-child { margin-bottom:0; }
.restock-urgency { width:9px; height:9px; border-radius:50%; flex-shrink:0; margin-top:6px; }
.urg-critical { background:var(--danger); box-shadow:0 0 6px var(--danger); animation:dsspulse 1.2s infinite; }
.urg-urgent   { background:var(--Y); box-shadow:0 0 6px var(--Y); animation:dsspulse 1.8s infinite; }
.urg-low      { background:#3498db; }
.urg-out      { background:var(--danger); animation:dsspulse .8s infinite; }
.restock-info { flex:1; min-width:0; }
.restock-name { font-size:14px; font-weight:700; color:var(--text-main); margin-bottom:3px; }
.restock-meta { font-size:12px; color:var(--text-dim); margin-bottom:8px; }
.restock-suggest-row { display:flex; gap:10px; flex-wrap:wrap; }
.restock-kpi { background:var(--card-bg); border:1px solid var(--card-border); border-radius:8px; padding:7px 13px; font-size:12px; }
.restock-kpi-val { font-weight:700; font-size:15px; color:var(--text-main); display:block; }
.restock-kpi-lbl { color:var(--text-dim); font-size:11px; }
body.light-mode .restock-kpi { background:rgba(0,0,0,.04); }

/* ── BUNDLE RECOMMENDATIONS ── */
.bundle-card { background:var(--card-bg); border:1px solid var(--card-border); border-radius:13px; padding:14px 16px; display:flex; align-items:center; gap:12px; transition:.2s; }
.bundle-card:hover { border-color:rgba(22,130,23,.3); background:rgba(22,130,23,.04); }
.bundle-icon { width:38px; height:38px; border-radius:9px; background:rgba(155,89,182,.12); border:1px solid rgba(155,89,182,.25); display:flex; align-items:center; justify-content:center; font-size:16px; color:#9b59b6; flex-shrink:0; }
.bundle-body { flex:1; min-width:0; }
.bundle-name { font-size:14px; font-weight:700; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.bundle-sub  { font-size:12px; color:var(--text-dim); margin-top:2px; }
.bundle-tag  { font-size:11px; font-weight:700; padding:3px 10px; border-radius:20px; background:rgba(155,89,182,.12); color:#9b59b6; border:1px solid rgba(155,89,182,.25); white-space:nowrap; }

/* ── YoY OVERLAY ── */
.yoy-note { font-size:12px; color:var(--text-dim); margin-top:8px; padding:8px 12px; background:var(--card-bg); border-radius:8px; line-height:1.5; }
body.light-mode .yoy-note { background:rgba(0,0,0,.03); }

/* ── NOTE FLOATING BUTTON ── */
.note-fab {
  position: fixed;
  right: 28px;
  bottom: 100px;
  z-index: 9998;
  display: none; /* shown per-tab by JS */
}
.note-fab-btn {
  width: 48px; height: 48px; border-radius: 50%;
  background: rgba(22,130,23,.85);
  border: 1.5px solid var(--G);
  color: white; font-size: 20px;
  cursor: pointer; display: flex; align-items: center; justify-content: center;
  box-shadow: 0 4px 16px rgba(22,130,23,.35);
  transition: transform .2s, background .2s;
  position: relative;
}
.note-fab-btn:hover { transform: scale(1.1); background: var(--G); }
.note-fab-btn .note-dot {
  position: absolute; top: 6px; right: 6px;
  width: 8px; height: 8px; border-radius: 50%;
  background: var(--Y); border: 2px solid var(--sf);
  display: none;
}
.note-fab-btn .note-dot.has-note { display: block; }

/* ── NOTE SIDE PANEL ── */
.note-side-panel {
  position: fixed; top: 0; right: -420px; width: 400px; height: 100vh;
  background: var(--sf); border-left: 1px solid var(--bd);
  z-index: 10000; display: flex; flex-direction: column;
  box-shadow: -8px 0 40px rgba(0,0,0,.4);
  transition: right .35s cubic-bezier(.4,0,.2,1);
  overflow: hidden;
}
.note-side-panel.open { right: 0; }
.note-panel-header {
  display: flex; align-items: center; justify-content: space-between;
  padding: 18px 20px; border-bottom: 1px solid var(--bd);
  background: linear-gradient(90deg, rgba(22,130,23,.08), transparent);
  flex-shrink: 0;
}
.note-panel-title { display: flex; align-items: center; gap: 10px; }
.note-panel-title i { color: var(--G); font-size: 18px; }
.note-panel-title span { font-size: 13px; font-weight: 700; color: var(--tx); }
.note-panel-tab { font-size: 10px; color: var(--G); font-weight: 600; letter-spacing: .5px; text-transform: uppercase; margin-top: 1px; }
.note-panel-close {
  width: 32px; height: 32px; border-radius: 8px;
  background: var(--card); border: 1px solid var(--bd);
  color: var(--tx2); font-size: 16px; cursor: pointer;
  display: flex; align-items: center; justify-content: center; transition: .2s;
}
.note-panel-close:hover { background: var(--DL); color: var(--D); border-color: var(--DB); }
.note-panel-body { flex: 1; padding: 20px; display: flex; flex-direction: column; gap: 12px; overflow-y: auto; }
.note-panel-body textarea {
  flex: 1; min-height: 200px;
  background: var(--sf2); border: 1px solid var(--bd);
  color: var(--tx); padding: 12px 14px; border-radius: 12px;
  resize: vertical; font-size: 13px; font-family: 'Poppins', sans-serif;
  outline: none; transition: border-color .2s; line-height: 1.6;
}
.note-panel-body textarea:focus { border-color: var(--G); box-shadow: 0 0 0 3px rgba(22,130,23,.1); }
.note-panel-body textarea::placeholder { color: var(--tx3); }
.note-panel-footer { padding: 14px 20px; border-top: 1px solid var(--bd); display: flex; gap: 8px; align-items: center; flex-shrink: 0; }
.btn-save-note { padding: 8px 18px; background: var(--G); color: white; border: none; border-radius: 9px; font-size: 12px; font-weight: 700; cursor: pointer; font-family: 'Poppins', sans-serif; display: flex; align-items: center; gap: 6px; transition: .2s; }
.btn-save-note:hover { filter: brightness(1.1); box-shadow: 0 3px 10px rgba(22,130,23,.35); }
.btn-clear-note { padding: 8px 14px; background: none; border: 1px solid var(--bd); color: var(--tx2); border-radius: 9px; font-size: 12px; font-weight: 600; cursor: pointer; font-family: 'Poppins', sans-serif; transition: .2s; }
.btn-clear-note:hover { border-color: var(--D); color: var(--D); }
.note-saved-badge { font-size: 11px; color: var(--G); display: flex; align-items: center; gap: 4px; margin-left: auto; opacity: 0; transition: opacity .3s; }
.note-saved-badge.show { opacity: 1; }
.note-panel-backdrop {
  position: fixed; inset: 0; background: rgba(0,0,0,.45);
  z-index: 9999; display: none; backdrop-filter: blur(2px);
}
.note-panel-backdrop.open { display: block; }

/* Legacy — hide old bottom note wraps */
.pinned-note-wrap { display: none; }

/* ── EXPORT BUTTON ── */
.btn-export-csv { display:inline-flex; align-items:center; gap:7px; padding:8px 16px; background:var(--card-bg); border:1px solid var(--card-border); color:var(--text-dim); border-radius:9px; font-size:12px; font-weight:600; cursor:pointer; font-family:'Poppins',sans-serif; text-decoration:none; transition:.2s; }
.btn-export-csv:hover { border-color:var(--xbox-green); color:var(--xbox-green); }

/* ── LAST UPDATED BADGE ── */
.last-updated-badge { display:flex; align-items:center; gap:6px; font-size:11px; color:var(--text-dim); padding:4px 12px; border-radius:20px; background:var(--card-bg); border:1px solid var(--card-border); }
.last-updated-badge i { color:var(--xbox-green); font-size:13px; }

/* ── VELOCITY TREND ── */
.vel-trend { display:inline-flex; align-items:center; gap:3px; font-size:11px; font-weight:700; }
.vel-up   { color:var(--xbox-green); }
.vel-down { color:var(--danger); }
.vel-flat { color:var(--text-dim); }

/* ── CATEGORY MULTI-PRICE SIM ── */
.cat-sim-row { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px solid var(--card-border); font-size:12px; }
.cat-sim-row:last-child { border-bottom:none; }
.cat-sim-name { flex:1; font-weight:600; color:var(--text-main); }
.cat-sim-count { font-size:11px; color:var(--text-dim); }
.cat-sim-impact { font-weight:700; font-size:13px; }

/* ── SEASONAL SLIDER ── */
.season-badge { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:700; }
.season-peak   { background:rgba(22,130,23,.15);  color:var(--xbox-green); }
.season-normal { background:rgba(52,152,219,.12); color:#3498db; }
.season-slow   { background:rgba(255,62,62,.1);   color:var(--danger); }
#ai-chat-window { display:none; position:fixed; bottom:100px; right:30px; width:390px; height:560px; background:rgba(12,12,12,.92); backdrop-filter:blur(24px); border:1px solid rgba(255,255,255,.1); border-radius:24px; flex-direction:column; box-shadow:0 24px 60px rgba(0,0,0,.6); overflow:hidden; z-index:10001; }
.chat-header { background:rgba(22,130,23,.18); padding:18px 20px; display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid rgba(255,255,255,.06); flex-shrink:0; }
.chat-header h4 { margin:0; color:#4ade80; font-size:15px; font-weight:700; display:flex; align-items:center; gap:8px; }
.chat-header-status { width:8px; height:8px; border-radius:50%; background:var(--xbox-green); animation:pulse-ring 2s infinite; }
#ai-chat-messages { flex:1; padding:18px; overflow-y:auto; display:flex; flex-direction:column; gap:12px; scrollbar-width:thin; scrollbar-color:rgba(22,130,23,.4) transparent; }
.msg { padding:11px 16px; border-radius:16px; font-size:13px; line-height:1.55; max-width:82%; word-break:break-word; }
.ai-msg   { background:rgba(255,255,255,.06); color:#e0e0e0; align-self:flex-start; border-bottom-left-radius:4px; border:1px solid rgba(255,255,255,.06); }
.user-msg { background:linear-gradient(135deg,#168217,#0d5c10); color:white; align-self:flex-end; border-bottom-right-radius:4px; box-shadow:0 3px 12px rgba(22,130,23,.3); }
.chat-input-container { padding:16px 18px; background:rgba(0,0,0,.3); display:flex; gap:10px; border-top:1px solid rgba(255,255,255,.06); flex-shrink:0; }
#ai-input { flex:1; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.1); color:white; padding:11px 18px; border-radius:28px; outline:none; font-family:'Poppins',sans-serif; font-size:13px; }
#ai-input:focus { border-color:var(--xbox-green); background:rgba(255,255,255,.09); }
.ai-send-btn { width:42px; height:42px; background:var(--xbox-green); border:none; color:white; border-radius:50%; cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; }
.ai-send-btn:hover { filter:brightness(1.15); }
.chart-box { background:var(--card-bg); border:1px solid var(--card-border); border-radius:14px; padding:20px; }
::-webkit-scrollbar { width:5px; }
::-webkit-scrollbar-track { background:transparent; }
::-webkit-scrollbar-thumb { background:var(--card-border); border-radius:10px; }
::-webkit-scrollbar-thumb:hover { background:var(--xbox-green); }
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
      <button class="confirm-btn btn-no"  onclick="cancelUpload()"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-yes" onclick="executeUpload()"><i class='bx bx-check'></i> Confirm</button>
    </div>
  </div>
</div>

<div id="confirmSimModal" class="confirm-overlay">
  <div class="confirm-box">
    <div class="confirm-box-icon-zone blue-zone">
      <div class="confirm-icon-ring blue"><i class='bx bx-brain'></i></div>
      <h4>Run Scenario?</h4>
      <p id="simConfirmText">This will compute the projected impact of your selected parameters.</p>
    </div>
    <div class="confirm-btn-group">
      <button class="confirm-btn btn-no"  onclick="document.getElementById('confirmSimModal').classList.remove('active')"><i class='bx bx-x'></i> Cancel</button>
      <button class="confirm-btn btn-yes" id="simConfirmBtn"><i class='bx bx-play'></i> Run Simulation</button>
    </div>
  </div>
</div>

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
    elseif ($role === 'dss_analyst') $dashPage = 'dssanalystdashboard.php';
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
<!-- ── MAIN (topbar + content) — font zoom targets this, not the sidebar ── -->
<div class="dss-main">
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
    <div class="spill"><div class="sdot"></div><span class="slbl">DSS · Live</span></div>
    <div class="sys-chip"><i class='bx bx-time-five'></i><span id="live-clock">00:00</span></div>
    <div class="sys-chip"><i class='bx bx-cloud' id="weather-icon"></i><span id="temp-display">--°C</span><span id="weather-desc" style="font-size:12px;color:var(--tx2);margin-left:3px;"></span></div>
    <div class="sys-chip"><i class='bx bx-battery' id="battery-icon"></i><span id="battery-level">--%</span></div>
    <div class="sys-chip"><i class='bx bx-wifi' id="wifi-icon" style="color:var(--G);"></i></div>
  </div>
  <div class="search-area">
    <i class='bx bx-search search-icon'></i>
    <input type="text" id="dssSearch" placeholder="Search product or category..." oninput="filterTable()">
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

<!-- ═══════════════════ MAIN DSS CONTENT ═══════════════════ -->
<div class="dss-container">

  <!-- LIVE INVENTORY INTELLIGENCE -->
  <div class="neural-core-wrapper">
    <div class="nc-header">
      <div class="nc-header-left">
        <div class="nc-pulse-dot"></div>
        <div>
          <div class="nc-title">LIVE INVENTORY INTELLIGENCE</div>
          <div class="nc-subtitle">Tracking <?php echo $totalProducts; ?> products live</div>
        </div>
      </div>
      <div class="nc-header-stats">
        <div class="nc-hstat" style="--hc:var(--xbox-green)"><i class='bx bx-check-circle'></i><span class="nc-hstat-val"><?php echo $healthyCnt; ?></span><span class="nc-hstat-lbl">Healthy</span></div>
        <div class="nc-hstat" style="--hc:var(--Y)"><i class='bx bx-error'></i><span class="nc-hstat-val"><?php echo $lowStockCnt; ?></span><span class="nc-hstat-lbl">Low Stock</span></div>
        <div class="nc-hstat" style="--hc:var(--danger)"><i class='bx bx-x-circle'></i><span class="nc-hstat-val"><?php echo $outOfStockCnt; ?></span><span class="nc-hstat-lbl">Out of Stock</span></div>
        <div class="nc-hstat" style="--hc:#9b59b6"><i class='bx bx-money'></i><span class="nc-hstat-val">₱<?php echo number_format($totalInvValue/1000,1); ?>K</span><span class="nc-hstat-lbl">Inv. Value</span></div>
      </div>
    </div>
    <div class="nc-body">
      <div class="nc-col">
        <div class="nc-col-title"><i class='bx bx-trending-up'></i> Top Sellers (30 Days)</div>
        <div class="nc-list">
          <?php foreach($topSellers as $i=>$ts):
            $pct = $ts['stock']>0 ? min(100, ($ts['stock']/max(1,...array_column($topSellers,'stock')))*100) : 0;
            $barColor = $ts['stock']<=0?'var(--danger)':($ts['stock']<10?'var(--Y)':'var(--xbox-green)');
          ?>
          <div class="nc-list-item">
            <div class="nc-rank"><?php echo $i+1; ?></div>
            <div class="nc-item-body">
              <div class="nc-item-top">
                <span class="nc-item-name"><?php echo htmlspecialchars($ts['name']); ?></span>
                <span class="nc-item-rev">₱<?php echo number_format($ts['rev_30d'],0); ?></span>
              </div>
              <div class="nc-item-sub">
                <span><?php echo $ts['cat']; ?> · <?php echo $ts['sold_30d']; ?> sold</span>
                <span style="color:<?php echo $barColor; ?>"><?php echo $ts['stock']; ?> left</span>
              </div>
              <div class="nc-bar-wrap"><div class="nc-bar" style="width:<?php echo $pct; ?>%;background:<?php echo $barColor; ?>;"></div></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="nc-col nc-col-mid">
        <div class="nc-col-title"><i class='bx bx-category'></i> Category Stock Health</div>
        <div class="nc-cat-grid">
          <?php foreach($catStockHealth as $cat):
            $total = max(1,$cat['total']);
            $okPct  = round(($cat['ok_stock']/$total)*100);
            $status = $cat['out_of_stock']>0?'danger':($cat['low_stock']>0?'warn':'ok');
            $statusColor = $status==='danger'?'var(--danger)':($status==='warn'?'var(--Y)':'var(--xbox-green)');
          ?>
          <div class="nc-cat-card">
            <div class="nc-cat-ring-wrap">
              <svg class="nc-ring-svg" viewBox="0 0 36 36">
                <circle cx="18" cy="18" r="15.9" fill="none" stroke="rgba(255,255,255,.06)" stroke-width="3"/>
                <?php $dash = round($okPct/100*100); ?>
                <circle cx="18" cy="18" r="15.9" fill="none" stroke="<?php echo $statusColor; ?>" stroke-width="3"
                  stroke-dasharray="<?php echo $dash.' '.(100-$dash); ?>" stroke-dashoffset="25" stroke-linecap="round"/>
              </svg>
              <div class="nc-ring-label"><?php echo $okPct; ?>%</div>
            </div>
            <div class="nc-cat-info">
              <div class="nc-cat-name"><?php echo htmlspecialchars($cat['name']); ?></div>
              <div class="nc-cat-detail">
                <span style="color:var(--xbox-green);">✓ <?php echo $cat['ok_stock']; ?></span>
                <span style="color:var(--Y);">⚠ <?php echo $cat['low_stock']; ?></span>
                <span style="color:var(--danger);">✕ <?php echo $cat['out_of_stock']; ?></span>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="nc-col">
        <div class="nc-col-title"><i class='bx bx-receipt'></i> Recent Transactions</div>
        <div class="nc-list">
          <?php foreach($recentTx as $tx): ?>
          <div class="nc-tx-item">
            <div class="nc-tx-icon"><i class='bx bx-shopping-bag'></i></div>
            <div class="nc-item-body">
              <div class="nc-item-top">
                <span class="nc-item-name"><?php echo htmlspecialchars($tx['customer']); ?></span>
                <span class="nc-item-rev" style="color:var(--xbox-green);">₱<?php echo number_format($tx['total_amount'],2); ?></span>
              </div>
              <div class="nc-item-sub">
                <span>Order #<?php echo $tx['sale_id']; ?></span>
                <span><?php echo date('M j · g:ia', strtotime($tx['created_at'])); ?></span>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="nc-col-title" style="margin-top:18px;"><i class='bx bx-pie-chart-alt-2'></i> Overall Stock Status</div>
        <div style="display:flex;align-items:center;gap:16px;margin-top:10px;">
          <div style="position:relative;width:80px;height:80px;flex-shrink:0;"><canvas id="stockDonut" width="80" height="80"></canvas></div>
          <div style="display:flex;flex-direction:column;gap:6px;">
            <div style="display:flex;align-items:center;gap:8px;font-size:12px;"><span style="width:10px;height:10px;border-radius:50%;background:var(--xbox-green);display:inline-block;"></span>Healthy <strong style="margin-left:auto;"><?php echo $healthyCnt; ?></strong></div>
            <div style="display:flex;align-items:center;gap:8px;font-size:12px;"><span style="width:10px;height:10px;border-radius:50%;background:var(--Y);display:inline-block;"></span>Low Stock <strong style="margin-left:auto;"><?php echo $lowStockCnt; ?></strong></div>
            <div style="display:flex;align-items:center;gap:8px;font-size:12px;"><span style="width:10px;height:10px;border-radius:50%;background:var(--danger);display:inline-block;"></span>Out of Stock <strong style="margin-left:auto;"><?php echo $outOfStockCnt; ?></strong></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- MATRIX TABS -->
  <div class="matrix-card">
    <div class="matrix-tabs">
      <div class="matrix-tab active" onclick="switchModule('forecast',this)"><i class='bx bx-trending-up'></i> Sales Forecasting</div>
      <div class="matrix-tab" onclick="switchModule('history',this)"><i class='bx bx-history'></i> Historical Analysis</div>
      <div class="matrix-tab" onclick="switchModule('performance',this)"><i class='bx bx-medal'></i> Product Performance</div>
      <div class="matrix-tab" onclick="switchModule('decision-support',this)"><i class='bx bx-package'></i> Decision Support</div>
      <div class="matrix-tab" onclick="switchModule('profit',this)"><i class='bx bx-money'></i> Profitability</div>
      <div class="matrix-tab" onclick="switchModule('whatif',this)"><i class='bx bx-brain'></i> Price Simulator</div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:20px;">
      <div class="last-updated-badge"><i class='bx bx-refresh'></i> Updated: <?php echo $lastUpdated; ?></div>
      <a href="?export=csv" class="btn-export-csv" title="Download all product data as a spreadsheet you can open in Excel"><i class='bx bx-download'></i> Export CSV</a>
    </div>

    <!-- ══ TAB 1: SALES FORECASTING ══ -->
    <div id="forecast" class="module-content active">
      <div style="padding:10px 16px;background:rgba(22,130,23,.06);border:1px solid rgba(22,130,23,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:var(--xbox-green);font-size:16px;flex-shrink:0;"></i>
        <span>Uses a weighted 60-day moving average to project the next 30 days of revenue. Forecast accuracy (MAPE) reflects how closely past predictions matched actual sales. Reorder recommendations include a 20% safety buffer.</span>
      </div>
      <div class="grid-stats">
        <div class="stat-box green">
          <span class="stat-label">Projected Revenue (Next 30 Days)</span>
          <span class="stat-val" style="color:var(--xbox-green);">₱<?php echo number_format($forecastedTotal,2); ?></span>
          <span class="stat-sub" style="color:<?php echo $trendFactor>=1?'var(--xbox-green)':'var(--danger)';?>">
            <?php echo $trendFactor>=1?'↑':'↓'; ?> <?php echo number_format(abs($trendFactor-1)*100,1); ?>% trend factor
          </span>
        </div>
        <div class="stat-box yellow">
          <span class="stat-label">Forecast Accuracy (MAPE)</span>
          <span class="stat-val" style="color:var(--Y);"><?php echo number_format($accuracy,1); ?>%</span>
          <span class="stat-sub">Weighted 60-day moving average</span>
        </div>
        <div class="stat-box blue">
          <span class="stat-label">Highest-Demand Product</span>
          <span class="stat-val" style="font-size:16px;color:#3498db;"><?php echo htmlspecialchars($topProductRes['name'] ?? 'N/A'); ?></span>
          <span class="stat-sub">Est. <?php echo $reorderTarget; ?> units needed (30d + buffer)</span>
        </div>
        <div class="stat-box purple">
          <span class="stat-label">Daily Avg Revenue</span>
          <span class="stat-val" style="color:#9b59b6;">₱<?php echo number_format($averageDaily,2); ?></span>
          <span class="stat-sub">Weighted 60-day baseline</span>
        </div>
      </div>
      <div class="chart-box" style="margin-bottom:16px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
          <span id="forecast-window-label" style="font-size:11px;color:var(--text-dim);font-weight:600;letter-spacing:.5px;"></span>
          <div style="display:flex;gap:6px;align-items:center;">
            <button id="fc-prev-btn" onclick="shiftForecastWindow(-1)" style="background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);padding:4px 10px;border-radius:6px;cursor:pointer;font-size:12px;font-family:'Poppins',sans-serif;" title="Earlier">&larr;</button>
            <span id="fc-window-page" style="font-size:11px;color:var(--text-dim);min-width:60px;text-align:center;"></span>
            <button id="fc-next-btn" onclick="shiftForecastWindow(1)" style="background:var(--card-bg);border:1px solid var(--card-border);color:var(--text-dim);padding:4px 10px;border-radius:6px;cursor:pointer;font-size:12px;font-family:'Poppins',sans-serif;" title="Latest">&rarr;</button>
          </div>
        </div>
        <canvas id="forecastChart" height="110"></canvas>
      </div>
      <div style="padding:16px 18px;background:rgba(22,130,23,.07);border-radius:12px;border:1px solid rgba(22,130,23,.25);display:flex;align-items:flex-start;gap:14px;">
        <div style="width:40px;height:40px;border-radius:10px;background:rgba(22,130,23,.15);border:1px solid rgba(22,130,23,.3);display:flex;align-items:center;justify-content:center;font-size:20px;color:var(--xbox-green);flex-shrink:0;"><i class='bx bxs-bulb'></i></div>
        <div>
          <strong style="font-size:13px;display:block;margin-bottom:4px;">Restock Recommendation</strong>
          <p style="font-size:12px;color:var(--text-dim);line-height:1.6;">
            Top demand product (last 30 days): <strong style="color:var(--text-main);"><?php echo htmlspecialchars($topProductRes['name'] ?? 'N/A'); ?></strong>
            — selling ~<strong><?php echo round($dailyVelocity, 1); ?> units/day</strong>.
            Projected need next 30 days: <strong><?php echo $predictedDemand; ?> units</strong>
            + <strong><?php echo $safetyBuffer; ?> buffer</strong> = <strong><?php echo $reorderTarget; ?> units total</strong>.
            Current stock: <strong><?php echo $currentStock; ?> units</strong>.
            <?php if($unitsToReorder > 0): ?>
              <span style="color:var(--danger);font-weight:600;"> ⚠ Reorder <?php echo $unitsToReorder; ?> units to meet projected demand with safety buffer.</span>
            <?php else: ?>
              <span style="color:var(--xbox-green);font-weight:600;"> ✓ Stock is sufficient for the next 30 days including safety buffer.</span>
            <?php endif; ?>
            <?php if($trendFactor > 1.05): ?>
              Trend is <strong style="color:var(--xbox-green);">growing <?php echo number_format(($trendFactor-1)*100,0); ?>%</strong> — consider increasing reorder quantities accordingly.
            <?php elseif($trendFactor < 0.95): ?>
              Trend is <strong style="color:var(--danger);">declining <?php echo number_format((1-$trendFactor)*100,0); ?>%</strong> — avoid overstocking; reorder conservatively.
            <?php endif; ?>
          </p>
        </div>
      </div>
      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Sales Forecasting</div>
        <textarea class="pinned-note-input" id="note-forecast" placeholder="e.g. Revenue trending up this month — consider stocking up on top items before peak season..." oninput="autoSaveNote('forecast')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('forecast')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('forecast')">Clear</button>
          <span class="note-saved-badge" id="note-badge-forecast"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>
    </div>

    <!-- ══ TAB 2: HISTORICAL ANALYSIS ══ -->
    <div id="history" class="module-content">
      <div style="padding:10px 16px;background:rgba(52,152,219,.06);border:1px solid rgba(52,152,219,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:#3498db;font-size:16px;flex-shrink:0;"></i>
        <span>Compare revenue across periods using calendar-aligned windows. Category % Share shows each category's contribution to total revenue for the selected period. Quarter-to-Quarter uses current fiscal quarter vs the previous.</span>
      </div>
      <div class="period-selector">
        <button class="btn-period active" onclick="changePeriod('today',this)">Day-to-Day</button>
        <button class="btn-period" onclick="changePeriod('weekly',this)">Week-to-Week</button>
        <button class="btn-period" onclick="changePeriod('monthly',this)">Month-to-Month</button>
        <button class="btn-period" onclick="changePeriod('quarterly',this)">Quarter-to-Quarter</button>
        <button class="btn-period" onclick="changePeriod('yearly',this)">Year-to-Year</button>
      </div>
      <div class="grid-stats" style="grid-template-columns:repeat(3,1fr);">
        <div class="stat-box">
          <span class="stat-label">Revenue Performance</span>
          <span class="stat-val" id="curr-val">₱<?php echo number_format($historyStats['today']['current'],2); ?></span>
          <span class="stat-sub" id="prev-val">vs ₱<?php echo number_format($historyStats['today']['previous'],2); ?> (prev)</span>
        </div>
        <div class="stat-box">
          <span class="stat-label">Period Growth</span>
          <span class="stat-val" id="perc-val" style="color:<?php echo $historyStats['today']['percentage']>=0?'var(--xbox-green)':'var(--danger)';?>">
            <?php echo ($historyStats['today']['percentage']>=0?'+':'').number_format($historyStats['today']['percentage'],1); ?>%
          </span>
          <span class="stat-sub">Comparative index</span>
        </div>
        <div class="stat-box purple">
          <span class="stat-label">Avg. Transaction Value</span>
          <span class="stat-val" style="color:#9b59b6;">₱<?php echo number_format($avgOrderVal,2); ?></span>
          <span class="stat-sub">Historical basket size</span>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 340px;gap:18px;align-items:start;">
        <!-- Left: Chart + Diagnostic + YoY -->
        <div style="display:flex;flex-direction:column;gap:16px;">
          <div class="chart-box" style="height:280px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
              <span style="font-size:11px;color:var(--text-dim);font-weight:700;text-transform:uppercase;letter-spacing:.8px;" id="period-chart-label">Today vs Yesterday</span>
            </div>
            <div style="position:relative;height:220px;"><canvas id="comparisonChart"></canvas></div>
          </div>
          <!-- Period notes / context -->
          <div id="period-context-note" style="padding:10px 14px;background:rgba(52,152,219,.06);border:1px solid rgba(52,152,219,.18);border-radius:10px;font-size:12px;color:var(--text-dim);line-height:1.6;">
            <strong style="color:#3498db;display:block;margin-bottom:3px;"><i class='bx bx-bulb' style="vertical-align:middle;margin-right:4px;"></i><span id="period-note-title">Day-to-Day</span></strong>
            <span id="period-note-body">Compares today's revenue hour-by-hour against yesterday's. Useful for spotting intraday spikes — e.g., lunch rush or after-school traffic. Watch for hours with a consistent drop to adjust staffing or promotions.</span>
          </div>
          <div class="stat-box" style="display:flex;align-items:center;gap:16px;background:linear-gradient(90deg,rgba(22,130,23,.08),transparent);">
            <i class='bx bx-analyse' style="font-size:36px;color:var(--xbox-green);flex-shrink:0;"></i>
            <div>
              <strong style="font-size:13px;display:block;margin-bottom:4px;">Diagnostic Summary</strong>
              <p style="font-size:12px;color:var(--text-dim);line-height:1.55;">
                Rolling 30-day revenue (<?php echo date('M j', strtotime('-30 days')).' &ndash; '.date('M j'); ?>) vs prior 30 days (<?php echo date('M j', strtotime('-60 days')).' &ndash; '.date('M j', strtotime('-31 days')); ?>) shows a <strong style="color:<?php echo $growthRate>=0?'var(--xbox-green)':'var(--danger)';?>"><?php echo number_format($growthRate,1); ?>% <?php echo $growthRate>=0?'uptick':'downturn'; ?></strong>.
                <?php if($growthRate > 10): ?>Strong momentum — maintain current strategy.
                <?php elseif($growthRate > 0): ?>Moderate growth — identify top-performing SKUs and scale.
                <?php elseif($growthRate > -10): ?>Slight decline — monitor closely, consider promotional push.
                <?php else: ?>Significant decline — urgent review of pricing and inventory mix recommended.<?php endif; ?>
              </p>
            </div>
          </div>
          <!-- Year-over-Year chart removed per user request -->
        </div>
        <!-- Right: Revenue by Category (sticky sidebar) -->
        <div class="chart-box" style="max-height:680px;overflow-y:auto;position:sticky;top:20px;">
          <div style="font-size:11px;color:var(--xbox-green);font-weight:700;letter-spacing:1px;text-transform:uppercase;margin-bottom:14px;display:flex;align-items:center;gap:7px;"><i class='bx bx-list-ul'></i> Revenue by Category</div>
          <table style="width:100%;border-collapse:collapse;font-size:12px;">
            <thead><tr style="color:var(--text-dim);">
              <th style="padding:8px 4px;text-align:left;border-bottom:1px solid var(--card-border);">Category</th>
              <th style="text-align:center;">Units</th>
              <th style="text-align:center;">%</th>
              <th style="text-align:right;padding-right:4px;">Rev vs Prev</th>
            </tr></thead>
            <tbody id="category-table-body">
              <?php
              $totalCurrRev = array_sum(array_column($categoryHistory['today'], 'curr_rev')) ?: 1;
              foreach($categoryHistory['today'] as $cat):
                $diff=$cat['curr_rev']-$cat['prev_rev'];
                $gr=($cat['prev_rev']>0)?($diff/$cat['prev_rev'])*100:0;
                $pct = round(($cat['curr_rev']/$totalCurrRev)*100,1);
              ?>
              <tr style="border-bottom:1px solid var(--card-border);">
                <td style="padding:10px 4px;font-weight:600;"><?php echo htmlspecialchars($cat['category_name']); ?></td>
                <td style="text-align:center;"><?php echo number_format($cat['curr_qty']); ?></td>
                <td style="text-align:center;font-weight:700;color:var(--xbox-green);"><?php echo $pct; ?>%</td>
                <td style="text-align:right;padding-right:4px;">
                  <div style="font-weight:600;">₱<?php echo number_format($cat['curr_rev'],2); ?></div>
                  <div style="font-size:12px;color:<?php echo $gr>=0?'var(--xbox-green)':'var(--danger)';?>"><?php echo $gr>=0?'↑':'↓'; ?><?php echo abs(round($gr,1)); ?>%</div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Historical Analysis</div>
        <textarea class="pinned-note-input" id="note-history" placeholder="e.g. Sales dip every Tuesday — adjust staffing. December always our best month..." oninput="autoSaveNote('history')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('history')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('history')">Clear</button>
          <span class="note-saved-badge" id="note-badge-history"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>
    </div>

    <!-- ══ TAB 3: PRODUCT PERFORMANCE ══ -->
    <div id="performance" class="module-content">
      <div style="padding:10px 16px;background:rgba(255,62,62,.05);border:1px solid rgba(255,62,62,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:var(--danger);font-size:16px;flex-shrink:0;"></i>
        <span>Top Products rank all products by all-time sales using ABC analysis. Unsold Stock flags items unsold in 30+ days — <strong style="color:var(--text-main);">Liquidate</strong> (&gt;180 days), <strong style="color:var(--text-main);">Discount&nbsp;/&nbsp;Bundle</strong> (60–180 days), or <strong style="color:var(--text-main);">Monitor</strong> (&lt;60 days). Capital at Risk = value tied in stagnant inventory.</span>
      </div>
      <div class="stat-box red" style="display:flex;align-items:center;gap:14px;margin-bottom:18px;">
        <div style="width:38px;height:38px;border-radius:9px;background:rgba(255,62,62,.12);border:1px solid rgba(255,62,62,.3);display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--danger);flex-shrink:0;"><i class='bx bxs-error-circle'></i></div>
        <div>
          <span class="stat-label">Capital at Risk</span>
          <span class="stat-val" style="color:var(--danger);font-size:18px;">₱<?php echo number_format($capRisk,2); ?> <span style="font-size:11px;font-weight:400;color:#888;">tied in stagnant stock (not sold last 30 days)</span></span>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1.2fr 1fr;gap:18px;">
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;padding:20px;border-top:3px solid var(--xbox-green);">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <h4 style="color:var(--xbox-green);margin:0;font-size:14px;display:flex;align-items:center;gap:8px;"><i class='bx bx-trending-up'></i> Top Products</h4>
            <div style="display:flex;gap:5px;align-items:center;">
              <button onclick="changePerfPage('top',-1)" class="btn-nav">&lsaquo;</button>
              <span id="page-top" style="font-size:11px;color:var(--text-dim);">1/1</span>
              <button onclick="changePerfPage('top',1)" class="btn-nav">&rsaquo;</button>
            </div>
          </div>
          <div style="padding:8px 12px;background:rgba(22,130,23,.06);border:1px solid rgba(22,130,23,.2);border-radius:9px;margin-bottom:12px;font-size:12px;color:var(--text-dim);line-height:1.55;">
            <i class='bx bxs-info-circle' style="color:var(--xbox-green);vertical-align:middle;margin-right:4px;"></i>
            Top-selling products ranked by all-time revenue. <strong style="color:var(--text-main);">Class A</strong> = top 80% of revenue, <strong style="color:var(--text-main);">B</strong> = next 15%, <strong style="color:var(--text-main);">C</strong> = remaining. Margin below 15% needs pricing review.
          </div>
          <table class="diag-table">
            <thead><tr><th>Product</th><th>Class</th><th>Revenue</th><th>Margin</th><th style="text-align:right;">Stock</th></tr></thead>
            <tbody id="top-perf-container"></tbody>
          </table>
        </div>
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;padding:20px;border-top:3px solid var(--danger);">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
            <h4 style="color:var(--danger);margin:0;font-size:14px;display:flex;align-items:center;gap:8px;"><i class='bx bx-package'></i> Unsold Stock</h4>
            <div style="display:flex;gap:5px;align-items:center;">
              <button onclick="changePerfPage('dead',-1)" class="btn-nav">&lsaquo;</button>
              <span id="page-dead" style="font-size:11px;color:var(--text-dim);">1/1</span>
              <button onclick="changePerfPage('dead',1)" class="btn-nav">&rsaquo;</button>
            </div>
          </div>
          <div style="padding:8px 12px;background:rgba(255,62,62,.05);border:1px solid rgba(255,62,62,.2);border-radius:9px;margin-bottom:12px;font-size:12px;color:var(--text-dim);line-height:1.55;">
            <i class='bx bxs-info-circle' style="color:var(--danger);vertical-align:middle;margin-right:4px;"></i>
            Products with no sales in the last 30 days. <strong style="color:var(--text-main);">Liquidate</strong> = over 180 stagnant days — clear immediately. <strong style="color:var(--text-main);">Discount&nbsp;/&nbsp;Bundle</strong> = 60–180 days — consider promotions. <strong style="color:var(--text-main);">Monitor</strong> = under 60 days.
          </div>
          <table class="diag-table">
            <thead><tr><th>Product</th><th>Stagnant</th><th>Stock</th><th style="text-align:right;">Action</th></tr></thead>
            <tbody id="dead-perf-container"></tbody>
          </table>
        </div>
      </div>
      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Product Performance</div>
        <textarea class="pinned-note-input" id="note-performance" placeholder="e.g. Electronics category has best margins. Dead stock in Party Supplies — run a promo next week..." oninput="autoSaveNote('performance')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('performance')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('performance')">Clear</button>
          <span class="note-saved-badge" id="note-badge-performance"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>
    </div>

    <!-- ══ TAB 4: DECISION SUPPORT ══ -->
    <div id="decision-support" class="module-content">
      <div style="padding:10px 16px;background:rgba(22,130,23,.06);border:1px solid rgba(22,130,23,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:var(--xbox-green);font-size:16px;flex-shrink:0;"></i>
        <span>Data-driven recommendations based on live inventory data. Restock Urgency flags out-of-stock and low-stock items. Slow-Moving Items are products with low 30-day sales velocity. Peak Hours & Days reflect historical transaction patterns to guide staffing and promotions.</span>
      </div>
      <div class="ds-grid">

        <!-- RESTOCK URGENCY — paginated -->
        <div class="ds-card" style="border-left:3px solid var(--danger);">
          <div class="ds-card-title" style="color:var(--danger);justify-content:space-between;">
            <span><i class='bx bx-alarm-exclamation'></i> Restock Urgency</span>
            <div class="ds-pager" id="pager-restock">
              <span class="ds-pager-info" id="pager-info-restock"></span>
              <button class="btn-nav" onclick="dsPagerMove('restock',-1)">&#8249;</button>
              <button class="btn-nav" onclick="dsPagerMove('restock',1)">&#8250;</button>
            </div>
          </div>
          <div id="ds-list-restock">
          <?php if(empty($lowStock) && empty($outOfStock)): ?>
            <div class="ds-rec ds-page-item" data-card="restock"><div class="ds-rec-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-check'></i></div><div><div class="ds-rec-text">All products are adequately stocked.</div></div></div>
          <?php else: ?>
            <?php foreach($outOfStock as $p): ?>
            <div class="ds-rec ds-page-item" data-card="restock"><div class="ds-rec-icon" style="background:rgba(255,62,62,.12);color:var(--danger);"><i class='bx bx-x-circle'></i></div><div><div class="ds-rec-text" style="color:var(--danger);font-weight:600;"><?php echo htmlspecialchars($p['name']); ?></div><div class="ds-rec-sub">OUT OF STOCK — Immediate reorder required</div></div></div>
            <?php endforeach; ?>
            <?php foreach($lowStock as $p): ?>
            <div class="ds-rec ds-page-item" data-card="restock"><div class="ds-rec-icon" style="background:rgba(241,196,15,.1);color:var(--Y);"><i class='bx bx-error'></i></div><div><div class="ds-rec-text"><?php echo htmlspecialchars($p['name']); ?></div><div class="ds-rec-sub">Only <?php echo $p['stock']; ?> units left — reorder soon</div></div></div>
            <?php endforeach; ?>
          <?php endif; ?>
          </div>
        </div>

        <!-- SLOW-MOVING ITEMS — paginated -->
        <div class="ds-card" style="border-left:3px solid var(--Y);">
          <div class="ds-card-title" style="color:var(--Y);justify-content:space-between;">
            <span><i class='bx bx-time-five'></i> Slow-Moving Items (30 days)</span>
            <div class="ds-pager" id="pager-slow">
              <span class="ds-pager-info" id="pager-info-slow"></span>
              <button class="btn-nav" onclick="dsPagerMove('slow',-1)">&#8249;</button>
              <button class="btn-nav" onclick="dsPagerMove('slow',1)">&#8250;</button>
            </div>
          </div>
          <div id="ds-list-slow">
          <?php if(empty($slowMovers)): ?>
            <div class="ds-rec ds-page-item" data-card="slow"><div class="ds-rec-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-check'></i></div><div><div class="ds-rec-text">No significant slow-moving stock detected.</div></div></div>
          <?php else: ?>
            <?php foreach($slowMovers as $p): ?>
            <div class="ds-rec ds-page-item" data-card="slow"><div class="ds-rec-icon" style="background:rgba(241,196,15,.1);color:var(--Y);"><i class='bx bx-package'></i></div><div><div class="ds-rec-text"><?php echo htmlspecialchars($p['name']); ?></div><div class="ds-rec-sub"><?php echo $p['sold']; ?> sold · <?php echo $p['stock']; ?> remaining — consider discount or bundle</div></div></div>
            <?php endforeach; ?>
          <?php endif; ?>
          </div>
        </div>

        <!-- PEAK HOURS & DAYS — static, no pagination needed -->
        <div class="ds-card" style="border-left:3px solid var(--xbox-green);">
          <div class="ds-card-title" style="color:var(--xbox-green);"><i class='bx bx-time'></i> Peak Hours & Days</div>
          <?php if($peakHour): ?>
          <div class="ds-rec"><div class="ds-rec-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-time-five'></i></div><div><div class="ds-rec-text">Peak hour: <strong><?php echo str_pad($peakHour['hr'],2,'0',STR_PAD_LEFT).':00'; ?></strong></div><div class="ds-rec-sub">Ensure full staffing during this window</div></div></div>
          <?php endif; ?>
          <?php if($peakDay): ?>
          <div class="ds-rec"><div class="ds-rec-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-calendar'></i></div><div><div class="ds-rec-text">Busiest day: <strong><?php echo $peakDay['dn']; ?></strong></div><div class="ds-rec-sub">Plan promotions and stock checks ahead of <?php echo $peakDay['dn']; ?></div></div></div>
          <?php endif; ?>
          <div class="ds-rec"><div class="ds-rec-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-trending-up'></i></div><div><div class="ds-rec-text">30-day revenue: <strong style="color:var(--xbox-green);">₱<?php echo number_format($currentPeriod,2); ?></strong></div><div class="ds-rec-sub"><?php echo $growthRate>=0?'↑ '.number_format($growthRate,1).'% vs prior period':'↓ '.number_format(abs($growthRate),1).'% vs prior period'; ?></div></div></div>
        </div>

        <!-- TOP CUSTOMERS — paginated -->
        <div class="ds-card" style="border-left:3px solid #9b59b6;">
          <div class="ds-card-title" style="color:#9b59b6;justify-content:space-between;">
            <span><i class='bx bx-crown'></i> Top Customers (30 Days)</span>
            <div class="ds-pager" id="pager-customers">
              <span class="ds-pager-info" id="pager-info-customers"></span>
              <button class="btn-nav" onclick="dsPagerMove('customers',-1)">&#8249;</button>
              <button class="btn-nav" onclick="dsPagerMove('customers',1)">&#8250;</button>
            </div>
          </div>
          <div id="ds-list-customers">
          <?php if(empty($topBuyers)): ?>
            <div class="ds-rec ds-page-item" data-card="customers"><div class="ds-rec-icon" style="background:rgba(155,89,182,.1);color:#9b59b6;"><i class='bx bx-user'></i></div><div><div class="ds-rec-text">No member purchases recorded this month.</div></div></div>
          <?php else: ?>
            <?php $medals=['bxs-medal','bx-medal','bx-star']; foreach($topBuyers as $i=>$b): ?>
            <div class="ds-rec ds-page-item" data-card="customers"><div class="ds-rec-icon" style="background:rgba(155,89,182,.1);color:#9b59b6;"><i class='bx <?php echo $medals[$i]??'bx-user'; ?>'></i></div><div><div class="ds-rec-text"><?php echo htmlspecialchars($b['name']); ?></div><div class="ds-rec-sub">₱<?php echo number_format($b['spent'],2); ?> · <?php echo $b['visits']; ?> visit<?php echo $b['visits']!=1?'s':''; ?></div></div></div>
            <?php endforeach; ?>
          <?php endif; ?>
          </div>
        </div>

      </div>
      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Decision Support</div>
        <textarea class="pinned-note-input" id="note-decision-support" placeholder="e.g. Need to reorder Ethernet Cables by Friday. Peak hour is 2PM — keep staff available..." oninput="autoSaveNote('decision-support')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('decision-support')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('decision-support')">Clear</button>
          <span class="note-saved-badge" id="note-badge-decision-support"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>

    </div>

    <!-- ══ TAB 5: PROFITABILITY ══ -->
    <div id="profit" class="module-content">
      <div style="padding:10px 16px;background:rgba(155,89,182,.06);border:1px solid rgba(155,89,182,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:#9b59b6;font-size:16px;flex-shrink:0;"></i>
        <span>All-time profitability metrics. Gross Profit = Revenue minus Cost of Goods Sold (COGS). Est. Net Profit deducts an estimated 10% operating expense. Product margins below 20% warrant a pricing review. The monthly chart shows revenue vs COGS trends over the last 12 months.</span>
      </div>
      <div class="grid-stats-4" style="margin-bottom:20px;">
        <div class="stat-box green" style="background:rgba(22,130,23,.06);border-color:rgba(22,130,23,.25);">
          <span class="stat-label">Gross Revenue</span>
          <span class="stat-val" style="color:var(--xbox-green);">₱<?php echo number_format($totalGrossRev,2); ?></span>
          <span class="stat-sub">All-time total sales</span>
        </div>
        <div class="stat-box blue" style="background:rgba(52,152,219,.06);border-color:rgba(52,152,219,.25);">
          <span class="stat-label">Gross Profit</span>
          <span class="stat-val" style="color:#3498db;">₱<?php echo number_format($totalGrossProfit,2); ?></span>
          <span class="stat-sub">After cost of goods sold</span>
          <div class="stat-bar-wrap"><div class="stat-bar" style="width:<?php echo min(100,$overallGrossMargin); ?>%;background:#3498db;"></div></div>
        </div>
        <div class="stat-box purple" style="background:rgba(155,89,182,.06);border-color:rgba(155,89,182,.25);">
          <span class="stat-label">Gross Margin</span>
          <span class="stat-val" style="color:#9b59b6;"><?php echo $overallGrossMargin; ?>%</span>
          <span class="stat-sub">Revenue retained after Cost of Goods Sold</span>
          <div class="stat-bar-wrap"><div class="stat-bar" style="width:<?php echo min(100,$overallGrossMargin); ?>%;background:#9b59b6;"></div></div>
        </div>
        <div class="stat-box yellow" style="background:var(--YL);border-color:var(--YB);">
          <span class="stat-label">Est. Net Profit</span>
          <span class="stat-val" style="color:var(--Y);">₱<?php echo number_format($estimatedNetProfit,2); ?></span>
          <span class="stat-sub">After ~10% est. opex</span>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:18px;">
        <div>
          <div class="chart-box" style="margin-bottom:16px;">
            <div class="stat-label" style="margin-bottom:14px;">Monthly Revenue vs Cost of Goods Sold (Last 12 Months)</div>
            <div style="position:relative;height:220px;width:100%;"><canvas id="profitChart"></canvas></div>
          </div>
          <div style="padding:14px 16px;background:rgba(22,130,23,.05);border-radius:10px;border:1px solid rgba(22,130,23,.18);font-size:12px;color:var(--text-dim);line-height:1.6;">
            <strong style="color:var(--text-main);display:block;margin-bottom:4px;"><i class='bx bxs-info-circle' style="color:var(--xbox-green);"></i> Profitability Note</strong>
            The gross margin of <strong style="color:var(--xbox-green);"><?php echo $overallGrossMargin; ?>%</strong>
            <?php if($overallGrossMargin >= 40): ?>is healthy. Focus on maintaining high-margin SKUs and upselling.
            <?php elseif($overallGrossMargin >= 25): ?>is acceptable but has room to improve. Review cost pricing for low-margin items.
            <?php else: ?>is below target. Immediate review of cost structure and pricing recommended.<?php endif; ?>
            Average order value: <strong style="color:var(--text-main);">₱<?php echo number_format($avgOrderVal,2); ?></strong>.
          </div>
        </div>
        <div style="background:var(--card-bg);border:1px solid var(--card-border);border-radius:14px;padding:18px;max-height:420px;overflow-y:auto;">
          <div class="stat-label" style="color:var(--xbox-green);margin-bottom:14px;display:flex;align-items:center;gap:7px;"><i class='bx bx-bar-chart-alt-2'></i> Product Profitability</div>
          <table class="diag-table">
            <thead><tr><th>Product</th><th style="text-align:right;">Revenue</th><th style="text-align:right;">Margin</th></tr></thead>
            <tbody>
              <?php foreach(array_slice($profitData,0,15) as $p):
                $margin = ($p['gross_revenue']>0) ? round((($p['gross_revenue']-$p['total_cost'])/$p['gross_revenue'])*100,1) : 0;
                $mColor = $margin>=40?'var(--xbox-green)':($margin>=20?'var(--Y)':'var(--danger)');
              ?>
              <tr>
                <td><div style="font-weight:600;font-size:12px;"><?php echo htmlspecialchars($p['name']); ?></div><div style="font-size:12px;color:var(--text-dim);"><?php echo $p['total_sold']; ?> sold</div></td>
                <td style="text-align:right;font-weight:600;color:var(--xbox-green);">₱<?php echo number_format($p['gross_revenue'],2); ?></td>
                <td style="text-align:right;"><span style="font-weight:700;color:<?php echo $mColor; ?>;"><?php echo $margin; ?>%</span></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Profitability</div>
        <textarea class="pinned-note-input" id="note-profit" placeholder="e.g. Gross margin improved this quarter. Need to raise prices on low-margin items..." oninput="autoSaveNote('profit')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('profit')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('profit')">Clear</button>
          <span class="note-saved-badge" id="note-badge-profit"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>
    </div>

    <!-- ══ TAB 6: WHAT-IF ENGINE ══ -->
    <div id="whatif" class="module-content">
      <div style="padding:10px 16px;background:rgba(52,152,219,.06);border:1px solid rgba(52,152,219,.2);border-radius:10px;margin-bottom:18px;font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:10px;">
        <i class='bx bx-info-circle' style="color:#3498db;font-size:16px;flex-shrink:0;"></i>
        <span>Simulate business scenarios using your actual sales data. <strong style="color:var(--text-main);">Scenario A</strong> = price change impact. <strong style="color:var(--text-main);">Scenario B</strong> = discount campaign ROI. <strong style="color:var(--text-main);">Scenario C</strong> = optimal reorder timing with lead time and capital required. Adjust sliders and hit <strong style="color:var(--text-main);">Run Simulation</strong>.</span>
      </div>
      <div style="display:grid;grid-template-columns:200px 1fr;gap:16px;align-items:start;">
        <div style="display:flex;flex-direction:column;gap:8px;">
          <div class="wi-scenario-btn active" id="wi-btn-price" onclick="switchWiScenario('price',this)">
            <div class="wi-scn-icon" style="background:rgba(22,130,23,.12);color:var(--xbox-green);"><i class='bx bx-purchase-tag'></i></div>
            <div><div class="wi-scn-name">Price Change</div><div class="wi-scn-desc">Adjust pricing & margins</div></div>
          </div>
          <div class="wi-scenario-btn" id="wi-btn-discount" onclick="switchWiScenario('discount',this)">
            <div class="wi-scn-icon" style="background:rgba(155,89,182,.12);color:#9b59b6;"><i class='bx bx-tag'></i></div>
            <div><div class="wi-scn-name">Discount Campaign</div><div class="wi-scn-desc">Volume lift vs revenue loss</div></div>
          </div>
          <div class="wi-scenario-btn" id="wi-btn-reorder" onclick="switchWiScenario('reorder',this)">
            <div class="wi-scn-icon" style="background:rgba(241,196,15,.12);color:var(--Y);"><i class='bx bx-refresh'></i></div>
            <div><div class="wi-scn-name">Reorder Timing</div><div class="wi-scn-desc">Stock & capital planning</div></div>
          </div>
          <button id="wi-run-btn" class="run-btn" style="margin-top:8px;" onclick="confirmRunSim(activeWiScenario)">
            <i class='bx bx-play'></i> Run Simulation
          </button>
        </div>
        <div>
          <!-- Scenario A -->
          <div id="wi-panel-price" class="wi-panel">
            <div class="wi-panel-header">
              <div style="display:flex;align-items:center;gap:10px;">
                <div style="width:36px;height:36px;border-radius:10px;background:rgba(22,130,23,.12);border:1px solid rgba(22,130,23,.25);display:flex;align-items:center;justify-content:center;color:var(--xbox-green);font-size:18px;"><i class='bx bx-purchase-tag'></i></div>
                <div>
                  <div style="font-size:14px;font-weight:700;color:var(--xbox-green);">Scenario A — Price Change<span class="wi-help">?<span class="wi-tooltip">Adjust a product's price and see how revenue and profit shift. <strong>Price elasticity</strong> controls how much demand drops when price rises — -1.0 means a 10% price increase causes a 10% volume drop. Set closer to 0 for essential/staple goods.</span></span></div>
                  <div style="font-size:11px;color:var(--text-dim);">Adjust price and observe projected revenue & profit impact</div>
                </div>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:18px;">
              <div>
                <!-- SCENARIO A — Product Search Bar -->
                <div class="input-row" style="flex-direction:column;align-items:flex-start;gap:6px;">
                  <label>Product</label>
                  <div class="wi-search-wrap" id="wi-search-wrap-price">
                    <i class='bx bx-search wi-search-icon'></i>
                    <input type="text" id="wi-product-search" class="wi-search-input"
                           placeholder="Search product..." autocomplete="off"
                           oninput="wiFilterProducts('price')"
                           onfocus="wiFilterProducts('price')"
                           onblur="wiHideDropdown('price')">
                    <div class="wi-dropdown" id="wi-dropdown-price"></div>
                  </div>
                  <input type="hidden" id="wi-product-id">
                  <input type="hidden" id="wi-product-price-val">
                  <input type="hidden" id="wi-product-cost-val">
                  <input type="hidden" id="wi-product-sold-val">
                </div>
                <div style="margin-top:14px;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                    <label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Price Change</label>
                    <span class="val-badge" id="wi-price-badge" style="color:var(--xbox-green);">0%</span>
                  </div>
                  <input type="range" id="wi-price-pct" min="-30" max="50" value="0" step="1" style="width:100%;accent-color:var(--xbox-green);" oninput="updatePriceScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>-30%</span><span>+50%</span></div>
                </div>
                <div style="margin-top:14px;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                    <label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Volume Elasticity</label>
                    <span class="val-badge" id="wi-elast-badge" style="color:var(--xbox-green);">-1.0</span>
                  </div>
                  <input type="range" id="wi-elasticity" min="-2" max="0" value="-1" step="0.1" style="width:100%;accent-color:var(--xbox-green);" oninput="updatePriceScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>Elastic (-2.0)</span><span>Inelastic (0)</span></div>
                </div>
              </div>
              <div class="whatif-result" style="margin-top:0;align-self:start;">
                <div style="font-size:11px;color:var(--text-dim);font-weight:700;text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;">Live Preview</div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Current Monthly Revenue</span><span id="wi-curr-rev" style="font-weight:600;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Projected Revenue</span><span id="wi-proj-rev" style="font-weight:700;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Revenue Δ</span><span id="wi-rev-delta" style="font-weight:700;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Gross Profit Δ</span><span id="wi-profit-delta" style="font-weight:700;">—</span></div>
              </div>
            </div>
          </div>

          <!-- Scenario B (no product picker — unchanged) -->
          <div id="wi-panel-discount" class="wi-panel" style="display:none;">
            <div class="wi-panel-header">
              <div style="display:flex;align-items:center;gap:10px;">
                <div style="width:36px;height:36px;border-radius:10px;background:rgba(155,89,182,.12);border:1px solid rgba(155,89,182,.25);display:flex;align-items:center;justify-content:center;color:#9b59b6;font-size:18px;"><i class='bx bx-sale'></i></div>
                <div>
                  <div style="font-size:14px;font-weight:700;color:#9b59b6;">Scenario B — Discount Campaign<span class="wi-help" style="border-color:rgba(155,89,182,.3);">?<span class="wi-tooltip">Simulate a store-wide discount over a period. <strong>Volume lift</strong> = expected increase in transactions from the sale. The <strong>break-even lift</strong> is how much volume must increase just to match baseline revenue.</span></span></div>
                  <div style="font-size:11px;color:var(--text-dim);">Estimate whether your discount generates enough volume to stay profitable</div>
                </div>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:18px;">
              <div>
                <div style="margin-bottom:14px;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;"><label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Discount Rate</label><span class="val-badge" id="wi-discount-badge" style="color:#9b59b6;">10%</span></div>
                  <input type="range" id="wi-discount" min="0" max="50" value="10" step="1" style="width:100%;accent-color:#9b59b6;" oninput="updateDiscountScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>0%</span><span>50% off</span></div>
                </div>
                <div style="margin-bottom:14px;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;"><label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Expected Volume Lift</label><span class="val-badge" id="wi-lift-badge" style="color:#9b59b6;">+20%</span></div>
                  <input type="range" id="wi-volume-lift" min="0" max="100" value="20" step="5" style="width:100%;accent-color:#9b59b6;" oninput="updateDiscountScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>0%</span><span>+100%</span></div>
                </div>
                <div>
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;"><label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Campaign Duration</label><span class="val-badge" id="wi-dur-badge" style="color:#9b59b6;">7d</span></div>
                  <input type="range" id="wi-duration" min="1" max="30" value="7" step="1" style="width:100%;accent-color:#9b59b6;" oninput="updateDiscountScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>1 day</span><span>30 days</span></div>
                </div>
              </div>
              <div class="whatif-result" style="margin-top:0;align-self:start;border-color:rgba(155,89,182,.2);">
                <div style="font-size:11px;color:var(--text-dim);font-weight:700;text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;">Live Preview</div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Baseline Revenue (period)</span><span id="wi-base-rev" style="font-weight:600;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Discounted Revenue</span><span id="wi-disc-rev" style="font-weight:700;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Net Revenue Δ</span><span id="wi-disc-delta" style="font-weight:700;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Break-even Lift Needed</span><span id="wi-breakeven" style="font-weight:700;color:var(--Y);">—</span></div>
              </div>
            </div>
          </div>

          <!-- Scenario C -->
          <div id="wi-panel-reorder" class="wi-panel" style="display:none;">
            <div class="wi-panel-header">
              <div style="display:flex;align-items:center;gap:10px;">
                <div style="width:36px;height:36px;border-radius:10px;background:rgba(241,196,15,.12);border:1px solid rgba(241,196,15,.25);display:flex;align-items:center;justify-content:center;color:var(--Y);font-size:18px;"><i class='bx bx-refresh'></i></div>
                <div>
                  <div style="font-size:14px;font-weight:700;color:var(--Y);">Scenario C — Reorder Timing<span class="wi-help" style="border-color:rgba(241,196,15,.3);">?<span class="wi-tooltip">Plan your next inventory reorder. <strong>Lead time</strong> = days until stock arrives. The <strong>reorder point</strong> includes a 20% safety buffer so you don't run out before delivery arrives.</span></span></div>
                  <div style="font-size:11px;color:var(--text-dim);">Calculate optimal reorder quantity, timing, and capital required</div>
                </div>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:18px;">
              <div>
                <!-- SCENARIO C — Product Search Bar -->
                <div class="input-row" style="flex-direction:column;align-items:flex-start;gap:6px;margin-bottom:14px;">
                  <label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Product</label>
                  <div class="wi-search-wrap" id="wi-search-wrap-reorder">
                    <i class='bx bx-search wi-search-icon'></i>
                    <input type="text" id="wi-reorder-search" class="wi-search-input"
                           placeholder="Search product..." autocomplete="off"
                           oninput="wiFilterProducts('reorder')"
                           onfocus="wiFilterProducts('reorder')"
                           onblur="wiHideDropdown('reorder')">
                    <div class="wi-dropdown" id="wi-dropdown-reorder"></div>
                  </div>
                  <input type="hidden" id="wi-reorder-product-id">
                  <input type="hidden" id="wi-reorder-product-sold">
                  <input type="hidden" id="wi-reorder-product-price">
                  <input type="hidden" id="wi-reorder-product-cost">
                </div>
                <div style="margin-bottom:14px;">
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;"><label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Reorder Quantity</label><span class="val-badge" id="wi-reorder-badge" style="color:var(--Y);">50</span></div>
                  <input type="range" id="wi-reorder-qty" min="10" max="500" value="50" step="10" style="width:100%;accent-color:var(--Y);" oninput="updateReorderScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>10 units</span><span>500 units</span></div>
                </div>
                <div>
                  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;"><label style="font-size:11px;color:var(--text-dim);text-transform:uppercase;letter-spacing:.6px;">Lead Time</label><span class="val-badge" id="wi-lead-badge" style="color:var(--Y);">7d</span></div>
                  <input type="range" id="wi-leadtime" min="1" max="30" value="7" step="1" style="width:100%;accent-color:var(--Y);" oninput="updateReorderScenario()">
                  <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-dim);margin-top:4px;"><span>1 day</span><span>30 days</span></div>
                </div>
              </div>
              <div class="whatif-result" style="margin-top:0;align-self:start;border-color:rgba(241,196,15,.2);background:rgba(241,196,15,.04);">
                <div style="font-size:11px;color:var(--text-dim);font-weight:700;text-transform:uppercase;letter-spacing:.8px;margin-bottom:10px;">Live Preview</div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Avg Daily Sales</span><span id="wi-daily-sales" style="font-weight:600;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Days Until Stockout</span><span id="wi-stockout" style="font-weight:600;">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Reorder Point</span><span id="wi-reorder-point" style="font-weight:700;color:var(--Y);">—</span></div>
                <div class="whatif-result-row"><span style="color:var(--text-dim);">Capital Required</span><span id="wi-capital" style="font-weight:700;color:var(--Y);">—</span></div>
              </div>
            </div>
          </div>

        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1.4fr;gap:16px;margin-top:16px;">
        <div class="scenario-panel" style="padding:20px;">
          <h4 style="color:#3498db;margin-bottom:14px;font-size:13px;"><i class='bx bx-bar-chart-alt-2'></i> Output Chart</h4>
          <div style="position:relative;height:180px;"><canvas id="whatifChart"></canvas></div>
        </div>
        <div id="whatif-summary">
          <div style="height:100%;padding:20px;background:var(--card-bg);border-radius:16px;border:1px dashed var(--card-border);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:var(--text-dim);font-size:12px;min-height:220px;">
            <i class='bx bx-play-circle' style="font-size:36px;display:block;margin-bottom:10px;opacity:.3;"></i>
            <div style="font-weight:600;margin-bottom:4px;">No simulation run yet</div>
            Select a scenario, adjust the sliders, then click <strong style="color:var(--text-main);">Run Simulation</strong>.
          </div>
        </div>
      </div>

      <div class="pinned-note-wrap">
        <div class="pinned-note-header"><i class='bx bx-pin'></i> Your Notes — Price Simulator</div>
        <textarea class="pinned-note-input" id="note-whatif" placeholder="e.g. Tested 15% price increase on Electronics — projected +₱12,400 revenue. Will trial next month..." oninput="autoSaveNote('whatif')"></textarea>
        <div class="pinned-note-actions">
          <button class="btn-save-note" onclick="saveNote('whatif')"><i class='bx bx-save'></i> Save Note</button>
          <button class="btn-clear-note" onclick="clearNote('whatif')">Clear</button>
          <span class="note-saved-badge" id="note-badge-whatif"><i class='bx bx-check'></i> Saved</span>
        </div>
      </div>
    </div>

  </div><!-- /matrix-card -->
</div><!-- /dss-container -->
</div><!-- /dss-main -->

<!-- Note Side Panel Backdrop -->
<div class="note-panel-backdrop" id="notePanelBackdrop" onclick="closeNotePanel()"></div>
<!-- Note Side Panel -->
<div class="note-side-panel" id="noteSidePanel">
  <div class="note-panel-header">
    <div class="note-panel-title">
      <i class='bx bx-note'></i>
      <div><span>Tab Notes</span><div class="note-panel-tab" id="notePanelTabLabel">—</div></div>
    </div>
    <button class="note-panel-close" onclick="closeNotePanel()"><i class='bx bx-x'></i></button>
  </div>
  <div class="note-panel-body">
    <textarea id="note-panel-textarea" placeholder="Write your observations, action items, or reminders here. Notes are saved per tab on this browser only..." oninput="panelAutoSave()"></textarea>
    <div style="font-size:11px;color:var(--tx2);line-height:1.55;padding:8px 12px;background:var(--card);border-radius:8px;border:1px solid var(--bd);"><i class='bx bx-info-circle' style="color:var(--G);vertical-align:middle;margin-right:4px;"></i>Notes are saved to this browser only and never uploaded to the server.</div>
  </div>
  <div class="note-panel-footer">
    <button class="btn-save-note" onclick="panelSaveNote()"><i class='bx bx-save'></i> Save</button>
    <button class="btn-clear-note" onclick="panelClearNote()"><i class='bx bx-trash'></i> Clear</button>
    <span class="note-saved-badge" id="panelSavedBadge"><i class='bx bx-check'></i> Saved!</span>
    <span id="note-panel-timestamp" style="font-size:10px;color:var(--tx3);margin-left:auto;white-space:nowrap;"></span>
  </div>
</div>
<!-- Note FAB -->
<div class="note-fab" id="noteFab">
  <button class="note-fab-btn" onclick="openNotePanel()" title="Notes for this tab">
    <i class='bx bx-note'></i>
    <div class="note-dot" id="noteFabDot"></div>
  </button>
</div>
<!-- Floating AI Chatbot -->
<div id="ai-bubble-container" style="position:fixed;bottom:30px;right:30px;z-index:9999;font-family:'Poppins',sans-serif;">
  <div id="ai-chat-window">
    <div class="chat-header">
      <h4><div class="chat-header-status"></div><i class='bx bx-chip'></i> AI Assistant</h4>
      <button onclick="toggleAIChat()" style="background:none;border:none;color:#888;cursor:pointer;font-size:20px;line-height:1;">&times;</button>
    </div>
    <div id="ai-chat-messages">
      <div class="msg ai-msg">AI Assistant online. Ask me anything about your sales, inventory, products, or performance data.</div>
    </div>
    <div class="chat-input-container">
      <input type="text" id="ai-input" placeholder="Ask about your data..." autocomplete="off">
      <button class="ai-send-btn" onclick="sendToNeuralCore()"><i class='bx bxs-send'></i></button>
    </div>
  </div>
  <div onclick="toggleAIChat()" style="width:58px;height:58px;background:var(--xbox-green);border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 6px 18px rgba(22,130,23,.5);transition:transform .3s;" onmouseover="this.style.transform='scale(1.1)'" onmouseout="this.style.transform='scale(1)'">
    <i class='bx bx-bot' style="font-size:28px;color:white;"></i>
  </div>
</div>

<script>
const products       = <?php echo json_encode($productList); ?>;
const historyData    = <?php echo json_encode($historyStats); ?>;
const categoryHistory= <?php echo json_encode($categoryHistory); ?>;
const periodChartData= <?php echo json_encode($periodChartData); ?>;
const fullTopMovers  = <?php echo json_encode($championsData); ?>;
const fullDeadStock  = <?php echo json_encode($risksData); ?>;
const monthlyProfitData = <?php echo json_encode($monthlyProfit); ?>;
const baseAvgDaily   = <?php echo $averageDaily; ?>;
const historicalSales= <?php echo json_encode($historicalSales); ?>;
const forecastPoints = <?php echo json_encode($forecastPoints); ?>;
const totalGrossRev  = <?php echo $totalGrossRev; ?>;
const avgOrderVal    = <?php echo $avgOrderVal; ?>;
const stockCounts    = { healthy:<?php echo $healthyCnt; ?>, low:<?php echo $lowStockCnt; ?>, out:<?php echo $outOfStockCnt; ?> };
const allNotesFromDB = <?php echo json_encode($allNotesRes); ?>;
const fullTurnoverData = <?php echo json_encode(array_map(function($t){ return ['name'=>$t['name'],'cat_name'=>$t['cat_name'],'turnover'=>$t['turnover'],'turnover_lbl'=>$t['turnover_lbl'],'days_remain'=>(int)$t['days_remain'],'lead_alert'=>(bool)$t['lead_alert'],'breakeven_units'=>$t['breakeven_units']]; }, $turnoverData)); ?>;

// ── What-If product data from PHP ────────────────────────────────────────────
const wiProducts = <?php echo json_encode(array_map(function($wp){
    return [
        'id'    => (int)$wp['prod_id'],
        'name'  => $wp['name'],
        'price' => (float)$wp['price'],
        'cost'  => (float)$wp['cost'],
        'sold'  => (int)$wp['monthly_sold'],
    ];
}, $whatifProducts)); ?>;

let perfPages = { top:1, dead:1 };
const itemsPerPage = 7;
let comparisonChart, profitChart, whatifChart, forecastChart, stockDonutChart;
let pendingSimType = null;
let currentPeriod = 'today';

function isLight() { return document.body.classList.contains('light-mode'); }
function getChartTheme() {
  const light = isLight();
  return {
    tickColor:    light ? '#555' : '#888',
    gridColor:    light ? 'rgba(0,0,0,.06)' : 'rgba(255,255,255,.05)',
    legendColor:  light ? '#444' : '#aaa',
    forecastLine: light ? 'rgba(0,0,0,0.55)' : 'rgba(255,255,255,0.6)',
    forecastPt:   light ? '#333' : '#fff',
    prevBar:      light ? 'rgba(0,0,0,0.12)' : 'rgba(255,255,255,0.08)',
    baselineBar:  light ? 'rgba(0,0,0,0.25)' : 'rgba(255,255,255,0.1)',
  };
}

function updateAllCharts() {
  const t = getChartTheme();
  const applyAxes = (chart) => {
    if(!chart) return;
    Object.values(chart.options.scales||{}).forEach(axis => {
      if(axis.ticks) axis.ticks.color = t.tickColor;
      if(axis.grid)  axis.grid.color  = t.gridColor;
    });
    if(chart.options.plugins?.legend?.labels)
      chart.options.plugins.legend.labels.color = t.legendColor;
    chart.update('none');
  };
  applyAxes(comparisonChart); applyAxes(profitChart); applyAxes(whatifChart); applyAxes(forecastChart);
  if(forecastChart) { forecastChart.data.datasets[1].borderColor = t.forecastLine; forecastChart.data.datasets[1].pointBackgroundColor = t.forecastPt; forecastChart.update('none'); }
  if(comparisonChart) { comparisonChart.data.datasets[1].backgroundColor = t.prevBar; comparisonChart.update('none'); }
  if(whatifChart) { const bg = whatifChart.data.datasets[0].backgroundColor; if(Array.isArray(bg)) { bg[0] = t.baselineBar; whatifChart.update('none'); } }
}

window.onload = () => {
  initStockDonut(); initForecastChart(); initComparisonChart(); initProfitChart(); initWhatifChart();
  dsPagerInit('restock'); dsPagerInit('slow'); dsPagerInit('customers');
  renderPerfList('top'); renderPerfList('dead');
  loadAllNotes();
  // Show FAB for default tab (forecast)
  const fab = document.getElementById('noteFab');
  if (fab) fab.style.display = 'block';
  updateFabDot();
  updateClock(); setInterval(updateClock, 1000);
  updateStatus();
  window.addEventListener('online', updateStatus);
  window.addEventListener('offline', updateStatus);
  getLiveWeather(); setInterval(getLiveWeather, 600000);
  updateDiscountScenario();
  if(wiProducts.length) {
    wiSelectProduct('price',   wiProducts[0]);
    wiSelectProduct('reorder', wiProducts[0]);
  }
  if(isLight()) setTimeout(updateAllCharts, 100);

  // ── Quick Link deep-tab handler ──
  // Reads the tab key written by the dashboard quick links via sessionStorage.
  const openTab = sessionStorage.getItem('dss_open_tab');
  if (openTab) {
    sessionStorage.removeItem('dss_open_tab');
    const tabBtn = document.querySelector(`.matrix-tab[onclick*="'${openTab}'"]`);
    if (tabBtn) {
      switchModule(openTab, tabBtn);
      tabBtn.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }

  // Battery
  if ('getBattery' in navigator) {
    navigator.getBattery().then(b => {
      const updateBattery = () => {
        const l = Math.floor(b.level * 100);
        document.getElementById('battery-level').innerText = l + '%';
        document.getElementById('battery-icon').className = b.charging
          ? 'bx bx-battery-charging charging'
          : (l <= 20 ? 'bx bx-battery-low' : l <= 60 ? 'bx bx-battery' : 'bx bx-battery-full');
      };
      updateBattery();
      b.addEventListener('levelchange', updateBattery);
      b.addEventListener('chargingchange', updateBattery);
    });
  }
};

function initStockDonut() {
  const canvas = document.getElementById('stockDonut'); if(!canvas) return;
  stockDonutChart = new Chart(canvas.getContext('2d'), {
    type:'doughnut',
    data:{ labels:['Healthy','Low Stock','Out of Stock'], datasets:[{data:[stockCounts.healthy,stockCounts.low,stockCounts.out], backgroundColor:['#168217','var(--Y)','#ff3e3e'],borderWidth:0,hoverOffset:4}] },
    options:{ responsive:false, cutout:'72%', plugins:{ legend:{display:false}, tooltip:{callbacks:{label:c=>' '+c.label+': '+c.raw}} } }
  });
}

// ── FORECAST CHART WINDOWING ──
const FORECAST_WINDOW = 60; // days visible at a time
let fcWindowStart = 0; // index into the full historicalSales array

function getForecastWindow() {
  // Full dataset: all historical + 7 forecast points appended
  const allHist   = historicalSales.map(d => d.total);
  const allLabels = historicalSales.map(d => d.date);
  const fcLabels  = ['F+1','F+2','F+3','F+4','F+5','F+6','F+7'];
  const fullData   = [...allHist, ...forecastPoints];
  const fullLabels = [...allLabels, ...fcLabels];

  // Window start: clamp so we always show FORECAST_WINDOW points ending at latest+forecast
  const maxStart = Math.max(0, fullData.length - FORECAST_WINDOW);
  fcWindowStart  = Math.max(0, Math.min(fcWindowStart, maxStart));

  const winData   = fullData.slice(fcWindowStart, fcWindowStart + FORECAST_WINDOW);
  const winLabels = fullLabels.slice(fcWindowStart, fcWindowStart + FORECAST_WINDOW);

  // Forecast overlay: only show dashes for points that are forecast (beyond historicalSales length)
  const histLen = allHist.length;
  const projData = winData.map((v, i) => {
    const absIdx = fcWindowStart + i;
    return absIdx >= histLen - 1 ? v : null; // start line from last actual point
  });
  // Make sure actual line stops at history boundary
  const actualData = winData.map((v, i) => {
    const absIdx = fcWindowStart + i;
    return absIdx < histLen ? v : null;
  });

  return { winLabels, actualData, projData, maxStart };
}

function updateForecastNav(maxStart) {
  const totalWindows = Math.ceil((historicalSales.length + forecastPoints.length) / FORECAST_WINDOW);
  const currWindow   = Math.floor(fcWindowStart / FORECAST_WINDOW) + 1;
  const label = historicalSales.length > 0
    ? historicalSales[fcWindowStart]?.date + ' → ' + (historicalSales[Math.min(fcWindowStart + FORECAST_WINDOW - 1, historicalSales.length - 1)]?.date || 'Forecast')
    : '';
  const el = document.getElementById('forecast-window-label');
  if (el) el.textContent = label;
  const pg = document.getElementById('fc-window-page');
  if (pg) pg.textContent = historicalSales.length > FORECAST_WINDOW ? `Window ${currWindow}` : '';
  const prev = document.getElementById('fc-prev-btn');
  const next = document.getElementById('fc-next-btn');
  if (prev) prev.style.opacity = fcWindowStart <= 0 ? '0.3' : '1';
  if (next) next.style.opacity = fcWindowStart >= maxStart ? '0.3' : '1';
}

function shiftForecastWindow(dir) {
  const { maxStart } = getForecastWindow();
  fcWindowStart = Math.max(0, Math.min(fcWindowStart + dir * FORECAST_WINDOW, maxStart));
  renderForecastWindow();
}

function renderForecastWindow() {
  if (!forecastChart) return;
  const { winLabels, actualData, projData, maxStart } = getForecastWindow();
  forecastChart.data.labels = winLabels;
  forecastChart.data.datasets[0].data = actualData;
  forecastChart.data.datasets[1].data = projData;
  forecastChart.update();
  updateForecastNav(maxStart);
}

function initForecastChart() {
  // Start window at the latest data (end of history)
  fcWindowStart = Math.max(0, historicalSales.length + forecastPoints.length - FORECAST_WINDOW);
  const { winLabels, actualData, projData, maxStart } = getForecastWindow();
  const ctx = document.getElementById('forecastChart').getContext('2d');
  const t   = getChartTheme();
  forecastChart = new Chart(ctx, {
    type:'line',
    data:{ labels: winLabels, datasets:[
      { label:'Actual Revenue (₱)', data: actualData, borderColor:'#168217', backgroundColor:'rgba(22,130,23,0.15)', fill:true, tension:.4, pointRadius:3, borderWidth:2, spanGaps:false },
      { label:'Forecasted Revenue (₱)', data: projData, borderColor:t.forecastLine, borderDash:[6,4], pointRadius:4, pointBackgroundColor:t.forecastPt, tension:.4, borderWidth:2, spanGaps:false }
    ]},
    options:{ responsive:true, plugins:{ legend:{labels:{color:t.legendColor,font:{size:11}}} }, scales:{ y:{grid:{color:t.gridColor},ticks:{color:t.tickColor,callback:v=>'₱'+v.toLocaleString()}}, x:{grid:{display:false},ticks:{color:t.tickColor,maxTicksLimit:15}} } }
  });
  updateForecastNav(maxStart);
}

function initComparisonChart() {
  const ctx = document.getElementById('comparisonChart').getContext('2d');
  const t   = getChartTheme();
  const pd  = periodChartData['today'];
  comparisonChart = new Chart(ctx, {
    type:'bar',
    data:{ labels:pd.labels, datasets:[
      { label:pd.curr_label, data:pd.current,  backgroundColor:'rgba(22,130,23,.65)', borderRadius:4, borderSkipped:false },
      { label:pd.prev_label, data:pd.previous, backgroundColor:t.prevBar,             borderRadius:4, borderSkipped:false }
    ]},
    options:{ responsive:true, maintainAspectRatio:false, plugins:{legend:{labels:{color:t.legendColor,font:{size:11}}}}, scales:{ y:{grid:{color:t.gridColor},ticks:{color:t.tickColor,callback:v=>'₱'+v.toLocaleString()}}, x:{grid:{display:false},ticks:{color:t.tickColor,maxRotation:45,font:{size:10}}} } }
  });
}

function changePeriod(period, btn) {
  currentPeriod = period;
  updatePeriodNote(period);
  document.querySelectorAll('.btn-period').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  const stat = historyData[period]; const catData = categoryHistory[period]||[]; const pd = periodChartData[period]; const t = getChartTheme();
  document.getElementById('curr-val').textContent = '₱'+stat.current.toLocaleString(undefined,{minimumFractionDigits:2});
  document.getElementById('prev-val').textContent = 'vs ₱'+stat.previous.toLocaleString(undefined,{minimumFractionDigits:2})+' (prev)';
  const pe = document.getElementById('perc-val'); pe.textContent = (stat.percentage>=0?'+':'')+stat.percentage.toFixed(1)+'%'; pe.style.color = stat.percentage>=0?'var(--xbox-green)':'var(--danger)';
  const lbl={today:'Today vs Yesterday',weekly:'This Week vs Last Week',monthly:'This Month vs Last Month',quarterly:'This Quarter vs Last Quarter',yearly:'This Year vs Last Year'};
  const el = document.getElementById('period-chart-label'); if(el) el.textContent = lbl[period]||'';
  comparisonChart.data.labels = pd.labels;
  comparisonChart.data.datasets[0].label = pd.curr_label; comparisonChart.data.datasets[0].data = pd.current;
  comparisonChart.data.datasets[1].label = pd.prev_label; comparisonChart.data.datasets[1].data = pd.previous; comparisonChart.data.datasets[1].backgroundColor = t.prevBar;
  comparisonChart.update();
  const tb = document.getElementById('category-table-body');
  if(!catData.length){ tb.innerHTML=`<tr><td colspan="4" style="text-align:center;color:var(--text-dim);padding:20px;">No data for this period.</td></tr>`; return; }
  const totalRev = catData.reduce((s,c)=>s+parseFloat(c.curr_rev),0)||1;
  tb.innerHTML = catData.map(cat=>{ const g=cat.prev_rev>0?((cat.curr_rev-cat.prev_rev)/cat.prev_rev)*100:(cat.curr_rev>0?100:0); const pct=((parseFloat(cat.curr_rev)/totalRev)*100).toFixed(1); return `<tr style="border-bottom:1px solid rgba(128,128,128,.1);"><td style="padding:10px 4px;font-weight:600;">${cat.category_name}</td><td style="text-align:center;">${parseInt(cat.curr_qty).toLocaleString()}</td><td style="text-align:center;font-weight:700;color:var(--xbox-green);">${pct}%</td><td style="text-align:right;padding-right:4px;"><div style="font-weight:600;">₱${parseFloat(cat.curr_rev).toLocaleString(undefined,{minimumFractionDigits:2})}</div><div style="font-size:12px;color:${g>=0?'var(--xbox-green)':'var(--danger)'};">${g>=0?'↑':'↓'}${Math.abs(g).toFixed(1)}%</div></td></tr>`; }).join('');
}

function renderPerfList(type) {
  const data = type==='top' ? fullTopMovers : fullDeadStock;
  const cont = document.getElementById(type==='top'?'top-perf-container':'dead-perf-container');
  const start = (perfPages[type]-1)*itemsPerPage;
  cont.innerHTML = data.slice(start, start+itemsPerPage).map(p => {
    if(type==='top'){
      const ro = p.days_left<10?'var(--danger)':(p.days_left<30?'var(--Y)':'var(--text-dim)');
      // Velocity trend: compare weekly rate (sold_7d*4.3) vs monthly average (sold_30d/30*30)
      // daily_velocity is all-time; use it as baseline to gauge trend direction
      const vel = parseFloat(p.daily_velocity) || 0;
      const recentVel = vel; // already all-time avg — we use days_left as proxy
      // Trend: if days_left < 15 and stock > 0, velocity is high (up); >90 means slow (down)
      const trendClass = p.days_left<15?'vel-up':p.days_left>90?'vel-down':'vel-flat';
      const trendArrow = p.days_left<15?'↑ Accelerating':p.days_left>90?'↓ Slowing':'→ Steady';
      return `<tr>
        <td><div style="font-weight:600;">${p.name}</div><div style="font-size:11px;color:var(--text-dim);">${p.cat_name}</div></td>
        <td><span class="abc-badge badge-${p.abc}" title="A=Top revenue driver, B=Mid-tier, C=Low volume">${p.abc}</span></td>
        <td style="color:var(--xbox-green);font-weight:700;">₱${parseFloat(p.rev).toLocaleString()}</td>
        <td style="font-size:12px;color:${p.margin>=30?'var(--xbox-green)':p.margin>=15?'var(--Y)':'var(--danger)'};">${p.margin}%</td>
        <td style="text-align:right;">
          <div style="font-weight:600;">${p.stock}</div>
          <div style="font-size:11px;color:${ro};">${p.days_left<999?'~'+p.days_left+'d left':'Stable'}</div>
          <span class="vel-trend ${trendClass}" style="font-size:11px;">${trendArrow}</span>
        </td>
      </tr>`;
    } else {
      const urgency=p.days_stagnant>180?'Liquidate':p.days_stagnant>60?'Discount / Bundle':'Monitor';
      const uc=urgency==='Liquidate'?'var(--danger)':urgency==='Discount / Bundle'?'var(--Y)':'var(--text-dim)';
      return `<tr><td><div style="font-weight:600;">${p.name}</div><div style="font-size:11px;color:var(--text-dim);">${p.cat_name}</div></td><td><div style="font-weight:700;">${p.days_stagnant>998?'Never sold':p.days_stagnant+' days'}</div></td><td>${p.stock} units</td><td style="text-align:right;font-weight:700;color:${uc};font-size:11px;">${urgency}</td></tr>`;
    }
  }).join('');
  document.getElementById('page-'+type).textContent = `${perfPages[type]}/${Math.ceil(data.length/itemsPerPage)||1}`;
}
function changePerfPage(type,dir) {
  const max=Math.ceil((type==='top'?fullTopMovers:fullDeadStock).length/itemsPerPage);
  if(perfPages[type]+dir>=1 && perfPages[type]+dir<=max){ perfPages[type]+=dir; renderPerfList(type); }
}

function initProfitChart() {
  const ctx = document.getElementById('profitChart').getContext('2d');
  const t   = getChartTheme();
  const labels = monthlyProfitData.map(m=>m.month_label||m.month_key||m.month||'');
  const rev    = monthlyProfitData.map(m=>parseFloat(m.revenue)||0);
  const cogs   = monthlyProfitData.map(m=>parseFloat(m.cogs)||0);
  const gprofit= rev.map((r,i)=>r-cogs[i]);
  profitChart = new Chart(ctx, {
    type:'bar',
    data:{ labels, datasets:[
      { label:'Revenue', data:rev, backgroundColor:'rgba(22,130,23,.55)', borderRadius:4 },
      { label:'Cost of Goods Sold',    data:cogs, backgroundColor:'rgba(255,62,62,.45)', borderRadius:4 },
      { label:'Gross Profit', data:gprofit, type:'line', fill:false, tension:.4, borderColor:'#3498db', backgroundColor:'rgba(52,152,219,.15)', pointRadius:4, pointBackgroundColor:'#3498db', borderWidth:2 }
    ]},
    options:{ responsive:true, maintainAspectRatio:false, plugins:{legend:{labels:{color:t.legendColor,font:{size:10}}}}, scales:{ y:{grid:{color:t.gridColor},ticks:{color:t.tickColor,callback:v=>'₱'+v.toLocaleString()}}, x:{grid:{display:false},ticks:{color:t.tickColor}} } }
  });
}

function initWhatifChart() {
  const ctx = document.getElementById('whatifChart').getContext('2d');
  const t   = getChartTheme();
  whatifChart = new Chart(ctx, {
    type:'bar',
    data:{ labels:['Baseline','Scenario'], datasets:[{ label:'Revenue (₱)', data:[0,0], backgroundColor:['rgba(128,128,128,.25)','rgba(22,130,23,.55)'], borderRadius:8, borderSkipped:false }]},
    options:{ responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{ y:{grid:{color:t.gridColor},ticks:{color:t.tickColor,callback:v=>'₱'+v.toLocaleString()}}, x:{grid:{display:false},ticks:{color:t.tickColor,font:{size:12,weight:'600'}}} } }
  });
}

// ── NOTES SIDE PANEL SYSTEM (DB-backed) ──────────────────────────────────────
const NOTE_TABS = ['forecast','history','performance','decision-support','profit','whatif'];
const NOTE_TAB_LABELS = {
  'forecast': 'Sales Forecasting',
  'history': 'Historical Analysis',
  'performance': 'Product Performance',
  'decision-support': 'Decision Support',
  'profit': 'Profitability',
  'whatif': 'Price Simulator',
};
let currentNoteTab = 'forecast';
let noteDebounceTimer = null;
// In-memory cache populated from server on load
const noteCache = {};

function loadAllNotes() {
  // Populate cache from server-rendered data
  Object.entries(allNotesFromDB).forEach(([tab, data]) => {
    noteCache[tab] = data.content || '';
  });
}

function openNotePanel() {
  const panel = document.getElementById('noteSidePanel');
  const backdrop = document.getElementById('notePanelBackdrop');
  const textarea = document.getElementById('note-panel-textarea');
  const label = document.getElementById('notePanelTabLabel');
  const ts = document.getElementById('note-panel-timestamp');
  if (!panel) return;
  label.textContent = NOTE_TAB_LABELS[currentNoteTab] || currentNoteTab;
  textarea.value = noteCache[currentNoteTab] || '';
  // Show last saved time if available
  if (ts) {
    const dbEntry = allNotesFromDB[currentNoteTab];
    ts.textContent = dbEntry?.updated_at ? 'Last saved: ' + dbEntry.updated_at : '';
  }
  panel.classList.add('open');
  backdrop.classList.add('open');
  setTimeout(() => textarea.focus(), 350);
}

function closeNotePanel() {
  document.getElementById('noteSidePanel')?.classList.remove('open');
  document.getElementById('notePanelBackdrop')?.classList.remove('open');
}

function panelAutoSave() {
  clearTimeout(noteDebounceTimer);
  noteDebounceTimer = setTimeout(() => panelSaveNote(true), 1200);
}

async function panelSaveNote(silent = false) {
  const textarea = document.getElementById('note-panel-textarea');
  if (!textarea) return;
  const content = textarea.value;
  noteCache[currentNoteTab] = content;
  updateFabDot();
  try {
    const fd = new FormData();
    fd.append('dss_note_action', 'save');
    fd.append('tab', currentNoteTab);
    fd.append('content', content);
    const res = await fetch('', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.ok && !silent) {
      const badge = document.getElementById('panelSavedBadge');
      if (badge) { badge.classList.add('show'); setTimeout(() => badge.classList.remove('show'), 2500); }
    } else if (!data.ok) {
      showToast('Note save failed.', 'error');
    }
  } catch(e) {
    showToast('Could not save note: ' + e.message, 'error');
  }
}

async function panelClearNote() {
  const textarea = document.getElementById('note-panel-textarea');
  if (!textarea) return;
  textarea.value = '';
  noteCache[currentNoteTab] = '';
  updateFabDot();
  try {
    const fd = new FormData();
    fd.append('dss_note_action', 'save');
    fd.append('tab', currentNoteTab);
    fd.append('content', '');
    await fetch('', { method: 'POST', body: fd });
  } catch(e) {}
  showToast('Note cleared.', 'info');
}

function updateFabDot() {
  const dot = document.getElementById('noteFabDot');
  if (!dot) return;
  dot.classList.toggle('has-note', !!(noteCache[currentNoteTab]?.trim()));
}

// Legacy shims — kept for any stray inline calls
function saveNote(tab) {}
function clearNote(tab) {}
function autoSaveNote(tab) {}



// ── WHAT-IF SEARCH / AUTOCOMPLETE ────────────────────────────────────────────
function wiFilterProducts(scenario) {
  const isPrice  = scenario === 'price';
  const inputEl  = document.getElementById(isPrice ? 'wi-product-search' : 'wi-reorder-search');
  const dropEl   = document.getElementById(isPrice ? 'wi-dropdown-price'  : 'wi-dropdown-reorder');
  const query    = inputEl.value.trim().toLowerCase();
  const matches  = query ? wiProducts.filter(p => p.name.toLowerCase().includes(query)) : wiProducts;

  dropEl.innerHTML = '';
  if (!matches.length) {
    dropEl.innerHTML = '<div class="wi-drop-empty">No products found</div>';
  } else {
    matches.forEach(p => {
      const item = document.createElement('div');
      item.className = 'wi-drop-item';
      item.innerHTML = `<span class="wi-drop-name">${p.name}</span><span class="wi-drop-price">₱${p.price.toFixed(2)}</span>`;
      item.addEventListener('mousedown', () => wiSelectProduct(scenario, p));
      dropEl.appendChild(item);
    });
  }
  dropEl.classList.add('open');
}

function wiHideDropdown(scenario) {
  setTimeout(() => {
    const dropEl = document.getElementById(scenario === 'price' ? 'wi-dropdown-price' : 'wi-dropdown-reorder');
    if (dropEl) dropEl.classList.remove('open');
  }, 160);
}

function wiSelectProduct(scenario, p) {
  if (scenario === 'price') {
    document.getElementById('wi-product-search').value    = p.name;
    document.getElementById('wi-product-id').value        = p.id;
    document.getElementById('wi-product-price-val').value = p.price;
    document.getElementById('wi-product-cost-val').value  = p.cost;
    document.getElementById('wi-product-sold-val').value  = p.sold;
    const drop = document.getElementById('wi-dropdown-price');
    if (drop) drop.classList.remove('open');
    updatePriceScenario();
  } else {
    document.getElementById('wi-reorder-search').value         = p.name;
    document.getElementById('wi-reorder-product-id').value     = p.id;
    document.getElementById('wi-reorder-product-sold').value   = p.sold;
    document.getElementById('wi-reorder-product-price').value  = p.price;
    document.getElementById('wi-reorder-product-cost').value   = p.cost;
    const drop = document.getElementById('wi-dropdown-reorder');
    if (drop) drop.classList.remove('open');
    updateReorderScenario();
  }
}

function getSelectedPriceProduct() {
  return {
    price: parseFloat(document.getElementById('wi-product-price-val').value) || 0,
    cost:  parseFloat(document.getElementById('wi-product-cost-val').value)  || 0,
    sold:  parseFloat(document.getElementById('wi-product-sold-val').value)  || 0,
  };
}

function getSelectedReorderProduct() {
  return {
    price: parseFloat(document.getElementById('wi-reorder-product-price').value) || 0,
    cost:  parseFloat(document.getElementById('wi-reorder-product-cost').value)  || 0,
    sold:  parseFloat(document.getElementById('wi-reorder-product-sold').value)  || 0,
  };
}

// ── SCENARIO LOGIC ────────────────────────────────────────────────────────────
let activeWiScenario = 'price';

function switchWiScenario(type, btn) {
  activeWiScenario = type;
  document.querySelectorAll('.wi-scenario-btn').forEach(b=>b.classList.remove('active'));
  btn.classList.add('active');
  ['price','discount','reorder'].forEach(s=>{ const p=document.getElementById('wi-panel-'+s); if(p) p.style.display=(s===type)?'block':'none'; });
  const rb=document.getElementById('wi-run-btn');
  if(rb){ const colors={price:'var(--xbox-green)',discount:'#9b59b6',reorder:'rgba(241,196,15,.85)'}; const tc={price:'white',discount:'white',reorder:'white'}; rb.style.background=colors[type]; rb.style.color=tc[type]; const labels={price:'Run Price Simulation',discount:'Run Discount Simulation',reorder:'Run Reorder Simulation'}; rb.innerHTML=`<i class='bx bx-play'></i> ${labels[type]}`; }
}

function updatePriceScenario() {
  const pricePct   = parseFloat(document.getElementById('wi-price-pct').value);
  const elasticity = parseFloat(document.getElementById('wi-elasticity').value);
  document.getElementById('wi-price-badge').textContent  = (pricePct>=0?'+':'')+pricePct+'%';
  document.getElementById('wi-elast-badge').textContent  = elasticity.toFixed(1);
  const p = getSelectedPriceProduct();
  if (!p.price) return;
  const currRev    = p.price * p.sold;
  const newPrice   = p.price * (1 + pricePct / 100);
  const volChange  = (pricePct / 100) * elasticity;
  const newSold    = Math.max(0, p.sold * (1 + volChange));
  const projRev    = newPrice * newSold;
  const revDelta   = projRev - currRev;
  const profitDelta= (projRev - newSold * p.cost) - (currRev - p.sold * p.cost);
  const dc = revDelta >= 0 ? 'var(--xbox-green)' : 'var(--danger)';
  document.getElementById('wi-curr-rev').textContent     = '₱'+currRev.toLocaleString(undefined,{minimumFractionDigits:2});
  document.getElementById('wi-proj-rev').textContent     = '₱'+projRev.toLocaleString(undefined,{minimumFractionDigits:2});
  document.getElementById('wi-rev-delta').innerHTML      = `<span style="color:${dc}">${revDelta>=0?'+':''}₱${revDelta.toLocaleString(undefined,{minimumFractionDigits:2})}</span>`;
  document.getElementById('wi-profit-delta').innerHTML   = `<span style="color:${profitDelta>=0?'var(--xbox-green)':'var(--danger)'}">${profitDelta>=0?'+':''}₱${profitDelta.toLocaleString(undefined,{minimumFractionDigits:2})}</span>`;
}

function updateDiscountScenario() {
  const disc     = parseFloat(document.getElementById('wi-discount').value);
  const lift     = parseFloat(document.getElementById('wi-volume-lift').value);
  const duration = parseFloat(document.getElementById('wi-duration').value);
  document.getElementById('wi-discount-badge').textContent = disc+'%';
  document.getElementById('wi-lift-badge').textContent     = '+'+lift+'%';
  document.getElementById('wi-dur-badge').textContent      = duration+'d';
  const baseRev  = baseAvgDaily * duration;
  const discRev  = baseRev * (1 - disc/100) * (1 + lift/100);
  const delta    = discRev - baseRev;
  const breakeven= (1 / (1 - disc/100) - 1) * 100;
  const dc = delta >= 0 ? 'var(--xbox-green)' : 'var(--danger)';
  document.getElementById('wi-base-rev').textContent  = '₱'+baseRev.toLocaleString(undefined,{minimumFractionDigits:2});
  document.getElementById('wi-disc-rev').textContent  = '₱'+discRev.toLocaleString(undefined,{minimumFractionDigits:2});
  document.getElementById('wi-disc-delta').innerHTML  = `<span style="color:${dc}">${delta>=0?'+':''}₱${delta.toLocaleString(undefined,{minimumFractionDigits:2})}</span>`;
  document.getElementById('wi-breakeven').textContent = breakeven.toFixed(1)+'% needed';
}

function updateReorderScenario() {
  const p        = getSelectedReorderProduct();
  const qty      = parseFloat(document.getElementById('wi-reorder-qty').value);
  const leadtime = parseFloat(document.getElementById('wi-leadtime').value);
  document.getElementById('wi-reorder-badge').textContent = qty;
  document.getElementById('wi-lead-badge').textContent    = leadtime+'d';
  if (!p.sold && !p.price) return;
  const dailySales  = p.sold / 30;
  const stockoutDays= dailySales > 0 ? Math.round(qty / dailySales) : 999;
  const reorderPt   = Math.ceil(dailySales * leadtime * 1.2);
  const capital     = qty * p.cost;
  document.getElementById('wi-daily-sales').textContent   = dailySales.toFixed(1)+' units/day';
  document.getElementById('wi-stockout').textContent      = stockoutDays >= 999 ? 'No recent sales' : stockoutDays+' days';
  document.getElementById('wi-reorder-point').textContent = reorderPt+' units';
  document.getElementById('wi-capital').textContent       = '₱'+capital.toLocaleString(undefined,{minimumFractionDigits:2});
}

function confirmRunSim(type) {
  pendingSimType = type;
  const msgs = {price:'Compute projected impact of the price change scenario?',discount:'Compute projected impact of the discount campaign?',reorder:'Compute optimal reorder strategy for the selected product?'};
  document.getElementById('simConfirmText').textContent = msgs[type];
  document.getElementById('confirmSimModal').classList.add('active');
  document.getElementById('simConfirmBtn').onclick = () => { document.getElementById('confirmSimModal').classList.remove('active'); runSimulation(type); };
}

function runSimulation(type) {
  let baseline=0, scenario=0, cardClass='', kpiRows='', verdict='', verdictClass='';
  if(type==='price'){
    const p = getSelectedPriceProduct();
    const searchEl = document.getElementById('wi-product-search');
    const prodName = searchEl ? searchEl.value.split(' (₱')[0] : 'Selected Product';
    const pricePct = parseFloat(document.getElementById('wi-price-pct').value);
    const elast    = parseFloat(document.getElementById('wi-elasticity').value);
    baseline  = p.price * p.sold;
    const newPrice = p.price * (1 + pricePct/100);
    const newSold  = Math.max(0, p.sold * (1 + (pricePct/100) * elast));
    scenario  = newPrice * newSold;
    const revDelta  = scenario - baseline;
    const newProfit = scenario - newSold * p.cost;
    const oldProfit = baseline - p.sold * p.cost;
    const profDelta = newProfit - oldProfit;
    cardClass = revDelta >= 0 ? '' : 'loss';
    kpiRows=`<div class="sim-kpi-row"><span style="color:var(--text-dim);">Product</span><span style="font-weight:600;">${prodName}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">New Price</span><span style="font-weight:700;">₱${newPrice.toFixed(2)} <small style="color:var(--text-dim);font-weight:400;">(was ₱${p.price.toFixed(2)})</small></span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Projected Volume</span><span style="font-weight:700;">${Math.round(newSold)} units <small style="color:var(--text-dim);font-weight:400;">(was ${Math.round(p.sold)})</small></span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Revenue Δ</span><span style="font-weight:700;color:${revDelta>=0?'var(--xbox-green)':'var(--danger)'};">${revDelta>=0?'+':''}₱${Math.abs(revDelta).toLocaleString(undefined,{minimumFractionDigits:2})}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Gross Profit Δ</span><span style="font-weight:700;color:${profDelta>=0?'var(--xbox-green)':'var(--danger)'};">${profDelta>=0?'+':''}₱${Math.abs(profDelta).toLocaleString(undefined,{minimumFractionDigits:2})}</span></div>`;
    verdictClass = revDelta>=0&&profDelta>=0?'gain':revDelta<0&&profDelta<0?'loss':'neutral';
    if(revDelta>=0&&profDelta>=0) verdict=`✓ <strong>Recommended.</strong> A ${pricePct>=0?'+':''}${pricePct}% price adjustment on <em>${prodName}</em> is projected to <strong>increase monthly revenue by ₱${Math.abs(revDelta).toLocaleString(undefined,{minimumFractionDigits:2})}</strong> and gross profit by ₱${Math.abs(profDelta).toLocaleString(undefined,{minimumFractionDigits:2})}.`;
    else if(revDelta<0&&profDelta<0) verdict=`⚠ <strong>Not recommended.</strong> At elasticity ${elast}, a ${pricePct}% price change causes enough volume loss to <strong>reduce both revenue and profit</strong>. Consider a smaller change or bundling instead.`;
    else verdict=`◑ <strong>Mixed result.</strong> Revenue ${revDelta>=0?'increases':'decreases'} but profit ${profDelta>=0?'improves':'drops'}. Review your cost structure before proceeding.`;
  } else if(type==='discount'){
    const disc = parseFloat(document.getElementById('wi-discount').value);
    const lift = parseFloat(document.getElementById('wi-volume-lift').value);
    const dur  = parseFloat(document.getElementById('wi-duration').value);
    baseline  = baseAvgDaily * dur;
    scenario  = baseline * (1 - disc/100) * (1 + lift/100);
    const delta    = scenario - baseline;
    const breakeven= (1/(1-disc/100)-1)*100;
    const profitable = lift >= breakeven;
    cardClass = profitable ? '' : 'loss';
    kpiRows=`<div class="sim-kpi-row"><span style="color:var(--text-dim);">Campaign Duration</span><span style="font-weight:600;">${dur} days</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Discount Applied</span><span style="font-weight:700;">${disc}% off</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Expected Volume Lift</span><span style="font-weight:700;">+${lift}%</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Baseline Revenue</span><span style="font-weight:700;">₱${baseline.toLocaleString(undefined,{minimumFractionDigits:2})}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Discounted Revenue</span><span style="font-weight:700;color:${delta>=0?'var(--xbox-green)':'var(--danger)'};">₱${scenario.toLocaleString(undefined,{minimumFractionDigits:2})}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Net Revenue Δ</span><span style="font-weight:700;color:${delta>=0?'var(--xbox-green)':'var(--danger)'};">${delta>=0?'+':''}₱${Math.abs(delta).toLocaleString(undefined,{minimumFractionDigits:2})}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Break-even Lift Needed</span><span style="font-weight:700;color:${lift>=breakeven?'var(--xbox-green)':'var(--Y)'};">${breakeven.toFixed(1)}% ${lift>=breakeven?'✓ met':'⚠ not met'}</span></div>`;
    verdictClass = profitable ? 'gain' : 'loss';
    if(profitable) verdict=`✓ <strong>Profitable campaign.</strong> Your expected +${lift}% volume lift surpasses the ${breakeven.toFixed(1)}% break-even threshold. Proceed with the campaign.`;
    else verdict=`⚠ <strong>Risky campaign.</strong> You need at least <strong>${breakeven.toFixed(1)}% volume lift</strong> to break even on a ${disc}% discount, but you're only projecting +${lift}%. Lower the discount rate or target higher-traffic days.`;
  } else {
    const p       = getSelectedReorderProduct();
    const prodName= document.getElementById('wi-reorder-search') ? document.getElementById('wi-reorder-search').value : 'Selected Product';
    const qty     = parseFloat(document.getElementById('wi-reorder-qty').value);
    const leadtime= parseFloat(document.getElementById('wi-leadtime').value);
    const dailySales  = p.sold / 30;
    const stockoutDays= dailySales > 0 ? Math.round(qty / dailySales) : 999;
    const reorderPt   = Math.ceil(dailySales * leadtime * 1.2);
    const capital     = qty * p.cost;
    baseline  = p.sold * p.price;
    scenario  = Math.min(qty, p.sold * 1.1) * p.price;
    cardClass = 'neutral';
    kpiRows=`<div class="sim-kpi-row"><span style="color:var(--text-dim);">Product</span><span style="font-weight:600;">${prodName}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Order Quantity</span><span style="font-weight:700;">${qty} units</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Avg Daily Sales</span><span style="font-weight:700;">${dailySales.toFixed(1)} units/day</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Days Until Stockout</span><span style="font-weight:700;">${stockoutDays>=999?'N/A (no recent sales)':stockoutDays+' days'}</span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Reorder Point</span><span style="font-weight:700;color:var(--Y);">${reorderPt} units <small style="color:var(--text-dim);font-weight:400;">(incl. 20% safety stock)</small></span></div><div class="sim-kpi-row"><span style="color:var(--text-dim);">Capital Required</span><span style="font-weight:700;color:var(--Y);">₱${capital.toLocaleString(undefined,{minimumFractionDigits:2})}</span></div>`;
    verdictClass = 'neutral';
    if(dailySales<=0) verdict=`⚠ <strong>No recent sales data.</strong> Ordering ${qty} units may increase dead stock risk. Consider clearing existing inventory first.`;
    else verdict=`✓ <strong>Reorder plan ready.</strong> Order <strong>${qty} units</strong> of <em>${prodName}</em> when your stock hits <strong>${reorderPt} units</strong> — accounting for ${leadtime}-day lead time + 20% safety buffer. Cost: <strong>₱${capital.toLocaleString(undefined,{minimumFractionDigits:2})}</strong>, covering ~<strong>${stockoutDays} days</strong> of demand.`;
  }

  if(whatifChart){
    whatifChart.data.datasets[0].data = [baseline, scenario];
    whatifChart.data.datasets[0].backgroundColor = [getChartTheme().baselineBar, type==='reorder'?'rgba(52,152,219,.5)':(scenario>=baseline?'rgba(22,130,23,.5)':'rgba(255,62,62,.5)')];
    whatifChart.update();
  }
  document.getElementById('whatif-summary').innerHTML = `<div class="sim-result-card ${cardClass}"><div style="font-size:11px;color:var(--text-dim);font-weight:700;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;">Simulation Results</div>${kpiRows}<div class="sim-verdict ${verdictClass}">${verdict}</div></div>`;
  showToast('Simulation complete!','success');
}

function switchModule(id, btn) {
  document.querySelectorAll('.module-content').forEach(m => m.classList.remove('active'));
  document.querySelectorAll('.matrix-tab').forEach(t => t.classList.remove('active'));
  document.getElementById(id).classList.add('active');
  btn.classList.add('active');
  // Update note system
  currentNoteTab = id;
  const fab = document.getElementById('noteFab');
  if (fab) fab.style.display = 'block';
  updateFabDot();
  // Close note panel when switching tabs
  closeNotePanel();
}
function filterTable() {
  const q = document.getElementById('dssSearch').value.toLowerCase().trim();
  // Search within performance tab tables
  document.querySelectorAll('#top-perf-container tr, #dead-perf-container tr').forEach(row => {
    row.style.display = (!q || row.textContent.toLowerCase().includes(q)) ? '' : 'none';
  });
  // Also filter top-sellers list
  document.querySelectorAll('.nc-list-item').forEach(item => {
    item.style.display = (!q || item.textContent.toLowerCase().includes(q)) ? '' : 'none';
  });
  // Auto-switch to performance tab if user is searching
  if(q) {
    const perfTab = document.querySelector('.matrix-tab[onclick*="performance"]');
    if(perfTab && !perfTab.classList.contains('active')) {
      switchModule('performance', perfTab);
    }
  }
}

let isProcessing=false;
async function sendToNeuralCore() {
  const input = document.getElementById('ai-input');
  const container = document.getElementById('ai-chat-messages');
  const msg = input.value.trim();
  if (!msg || isProcessing) return;
  isProcessing = true; input.disabled = true;
  const userDiv = document.createElement('div'); userDiv.className='msg user-msg'; userDiv.textContent=msg; container.appendChild(userDiv); input.value='';
  const loadingDiv = document.createElement('div'); loadingDiv.className='msg ai-msg'; loadingDiv.style.opacity='0.6'; loadingDiv.textContent='Thinking...'; container.appendChild(loadingDiv); container.scrollTop=container.scrollHeight;
  try {
    const res = await fetch('ai_query.php', { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({message:msg}) });
    const raw = await res.text(); loadingDiv.remove();
    let data; try { data = JSON.parse(raw); } catch(_) { data = { reply: 'PHP Error:\n' + raw }; }
    displayMessage('ai-chat-messages', data.reply || 'I could not process that request.');
  } catch(e) {
    loadingDiv.remove();
    const errDiv = document.createElement('div'); errDiv.className='msg ai-msg'; errDiv.style.color='var(--danger)'; errDiv.textContent='Fetch failed: ' + e.message; container.appendChild(errDiv);
  } finally { isProcessing=false; input.disabled=false; input.focus(); }
}

async function sendInlineQuery() {
  const input = document.getElementById('inline-ai-input');
  const container = document.getElementById('inline-chat-messages');
  const msg = input.value.trim(); if (!msg) return;
  const userDiv = document.createElement('div'); userDiv.className='msg user-msg'; userDiv.textContent=msg; container.appendChild(userDiv); input.value='';
  const loadingDiv = document.createElement('div'); loadingDiv.className='msg ai-msg'; loadingDiv.style.opacity='0.6'; loadingDiv.textContent='Thinking...'; container.appendChild(loadingDiv); container.scrollTop=container.scrollHeight;
  try {
    const res = await fetch('ai_query.php', { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({message:msg}) });
    const raw = await res.text(); loadingDiv.remove();
    let data; try { data = JSON.parse(raw); } catch(_) { data = { reply: 'PHP Error:\n' + raw }; }
    displayMessage('inline-chat-messages', data.reply || 'I could not process that request.');
  } catch(e) {
    loadingDiv.remove();
    const errDiv = document.createElement('div'); errDiv.className='msg ai-msg'; errDiv.style.color='var(--danger)'; errDiv.textContent='Fetch failed: ' + e.message; container.appendChild(errDiv);
  }
}

document.getElementById('ai-input').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();sendToNeuralCore();}});
const _inlineAiInput = document.getElementById('inline-ai-input');
if (_inlineAiInput) _inlineAiInput.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();sendInlineQuery();}});
function toggleAIChat() { const w=document.getElementById('ai-chat-window'); w.style.display=(w.style.display===''||w.style.display==='none')?'flex':'none'; }

function displayMessage(containerId, text) {
  const container = document.getElementById(containerId);
  const msgDiv = document.createElement('div'); msgDiv.className='msg ai-msg';
  if (text.includes('[CHART_DATA]')) {
    const parts = text.split('[CHART_DATA]');
    const messageText = parts[0].replace(/\*\*(.*?)\*\*/g,'<strong>$1</strong>').replace(/\n/g,'<br>');
    const chartJson   = parts[1].split('[/CHART_DATA]')[0].trim();
    if (messageText.trim()) { msgDiv.innerHTML=messageText; container.appendChild(msgDiv); }
    try {
      const chartConfig = JSON.parse(chartJson);
      const chartWrapper = document.createElement('div'); chartWrapper.className='msg ai-msg'; chartWrapper.style.cssText='padding:12px;background:rgba(255,255,255,0.05);border-radius:10px;';
      const canvas = document.createElement('canvas'); chartWrapper.appendChild(canvas); container.appendChild(chartWrapper);
      new Chart(canvas, chartConfig);
    } catch(e) {
      const errDiv = document.createElement('div'); errDiv.className='msg ai-msg'; errDiv.style.color='var(--danger)'; errDiv.textContent='Chart rendering failed.'; container.appendChild(errDiv);
    }
  } else {
    msgDiv.innerHTML = text.replace(/\*\*(.*?)\*\*/g,'<strong>$1</strong>').replace(/\n/g,'<br>');
    container.appendChild(msgDiv);
  }
  container.scrollTop = container.scrollHeight;
}

function handleRefresh(btn) { btn.classList.add('spinning'); document.getElementById('refreshOverlay').classList.add('active'); setTimeout(()=>window.location.reload(),1500); }
function previewAndSubmit() { if(document.getElementById('profile_pix').files[0]) document.getElementById('confirmUploadModal').classList.add('active'); }
function executeUpload() {
  const f = document.getElementById('profile_pix').files[0];
  if(f){
    // Show preview
    const r = new FileReader();
    r.onload = e => { document.getElementById('modalAvatarPreview').src = e.target.result; };
    r.readAsDataURL(f);
    // Close confirm modal and submit
    document.getElementById('confirmUploadModal').classList.remove('active');
    // Submit immediately — file input already holds the file
    document.getElementById('profileForm').submit();
  }
}
function cancelUpload() { document.getElementById('profile_pix').value=''; document.getElementById('confirmUploadModal').classList.remove('active'); }
function openProfileModal()  { document.getElementById('profileModal').classList.add('active'); }
function closeProfileModal() { document.getElementById('profileModal').classList.remove('active'); }

// ── WEATHER / CLOCK / BATTERY / WIFI ─────────────────────────────
async function getLiveWeather() {
  try {
    const r = await fetch("https://api.open-meteo.com/v1/forecast?latitude=15.13&longitude=120.91&current_weather=true");
    const d = await r.json();
    document.getElementById('temp-display').innerText = Math.round(d.current_weather.temperature) + '°C';
    const wm = {0:"Clear", 1:"Fair", 3:"Cloudy", 61:"Rainy"};
    document.getElementById('weather-desc').innerText = wm[d.current_weather.weathercode] || "Cloudy";
    const h = new Date().getHours();
    const i = document.getElementById('weather-icon');
    i.className = h >= 6 && h < 18 ? 'bx bxs-sun' : 'bx bxs-moon';
    i.style.color = h >= 6 && h < 18 ? 'var(--Y)' : '#bdc3c7';
  } catch(e) {}
}

function updateClock() {
  const n = new Date();
  document.getElementById('live-clock').innerText =
    n.getHours().toString().padStart(2,'0') + ":" +
    n.getMinutes().toString().padStart(2,'0');
}

function updateStatus() {
  document.getElementById('wifi-icon').className =
    navigator.onLine ? 'bx bx-wifi online' : 'bx bx-wifi-off offline';
}

function toggleTheme(){document.body.classList.toggle('light-mode');const l=document.body.classList.contains('light-mode');const i=document.getElementById('themeIcon');if(i)i.className=l?'bx bx-sun':'bx bx-moon';localStorage.setItem('theme',l?'light':'dark');setTimeout(updateAllCharts,50);}
if(localStorage.getItem('theme')==='light'){document.body.classList.add('light-mode');const i=document.getElementById('themeIcon');if(i)i.className='bx bx-sun';}

// ── FONT SIZE PREFERENCE ─────────────────────────────────────────────────────
const FONT_STEPS = { '-2':'Smallest','-1':'Small','0':'Default','1':'Medium','2':'Large','3':'Larger','4':'Largest' };

function applyFontSize(val) {
  const n = String(parseInt(val));
  const html = document.documentElement;
  // Remove all fs classes
  html.classList.remove('fs-n2','fs-n1','fs-0','fs-1','fs-2','fs-3','fs-4');
  // Apply new class (skip for default 0)
  const cls = n.startsWith('-') ? 'fs-n' + n.slice(1) : (n === '0' ? '' : 'fs-' + n);
  if (cls) html.classList.add(cls);
  localStorage.setItem('ta_font_size', n);
  const lbl = document.getElementById('fontSizeLabel');
  if (lbl) lbl.textContent = FONT_STEPS[n] || 'Default';
  const slider = document.getElementById('fontSizeSlider');
  if (slider) slider.value = n;
}
function resetFontSize() { applyFontSize(0); }
// Restore on load — runs before DOM is fully built, class on html is fine
(function(){
  const saved = localStorage.getItem('ta_font_size');
  if (saved !== null) applyFontSize(saved);
  else {
    const lbl = document.getElementById('fontSizeLabel');
    if (lbl) lbl.textContent = 'Default';
  }
})();

function toggleDropdown(id){document.querySelectorAll('.dropdown').forEach(d=>{if(d.id!==id)d.classList.remove('active');});document.getElementById(id).classList.toggle('active');}
window.onclick=e=>{if(!e.target.closest('.action-icons'))document.querySelectorAll('.dropdown').forEach(d=>d.classList.remove('active'));};

// ── INVENTORY HEALTH PAGINATION ──────────────────────────────────────────────
let turnoverPage = 1;
const TURNOVER_PER_PAGE = 7;
let restockPage = 1;
const RESTOCK_PER_PAGE = 4;

function renderTurnoverTable() {
  const tbody = document.getElementById('turnover-table-body');
  if (!tbody) return;
  const total = fullTurnoverData.length;
  const totalPages = Math.max(1, Math.ceil(total / TURNOVER_PER_PAGE));
  turnoverPage = Math.max(1, Math.min(turnoverPage, totalPages));
  const start = (turnoverPage - 1) * TURNOVER_PER_PAGE;
  const slice = fullTurnoverData.slice(start, start + TURNOVER_PER_PAGE);

  if (!slice.length) {
    tbody.innerHTML = `<tr><td colspan="5" style="text-align:center;padding:24px;color:var(--text-dim);font-size:13px;">No turnover data available.</td></tr>`;
  } else {
    tbody.innerHTML = slice.map(t => {
      const daysHtml = t.lead_alert
        ? `<span class="lead-alert-badge"><i class='bx bx-error'></i> ${t.days_remain}d</span>`
        : t.days_remain < 999
          ? `<span style="font-size:12px;color:${t.days_remain<30?'var(--Y)':'var(--text-dim)'};">${t.days_remain} days</span>`
          : `<span style="font-size:12px;color:var(--text-dim);">—</span>`;
      const be = (t.breakeven_units !== 'N/A' && t.breakeven_units !== null)
        ? t.breakeven_units + ' units' : '—';
      return `<tr>
        <td><div style="font-weight:600;font-size:13px;">${t.name}</div><div style="font-size:11px;color:var(--text-dim);">${t.cat_name}</div></td>
        <td><span class="tr-badge tr-${t.turnover_lbl.toLowerCase()}">${t.turnover_lbl}</span></td>
        <td style="font-weight:700;">${t.turnover}×</td>
        <td>${daysHtml}</td>
        <td style="font-size:13px;font-weight:600;">${be}</td>
      </tr>`;
    }).join('');
  }

  const info = document.getElementById('turnover-page-info');
  if (info) info.textContent = totalPages > 1 ? `${turnoverPage}/${totalPages}` : '';
  // show/hide nav buttons
  const prev = document.querySelector('[onclick="changeTurnoverPage(-1)"]');
  const next = document.querySelector('[onclick="changeTurnoverPage(1)"]');
  if (prev) prev.style.display = totalPages > 1 ? '' : 'none';
  if (next) next.style.display = totalPages > 1 ? '' : 'none';
}

function initTurnoverPagination() { renderTurnoverTable(); }

function changeTurnoverPage(dir) {
  const totalPages = Math.max(1, Math.ceil(fullTurnoverData.length / TURNOVER_PER_PAGE));
  turnoverPage = Math.max(1, Math.min(turnoverPage + dir, totalPages));
  renderTurnoverTable();
}

function initRestockPagination() {
  const cards = document.querySelectorAll('[data-restock-item]');
  renderRestockPage(cards);
}

function renderRestockPage(cards) {
  if (!cards) cards = document.querySelectorAll('[data-restock-item]');
  const total = cards.length;
  const totalPages = Math.max(1, Math.ceil(total / RESTOCK_PER_PAGE));
  restockPage = Math.max(1, Math.min(restockPage, totalPages));
  cards.forEach((card, i) => {
    const inPage = i >= (restockPage - 1) * RESTOCK_PER_PAGE && i < restockPage * RESTOCK_PER_PAGE;
    card.style.display = inPage ? '' : 'none';
  });
  const info = document.getElementById('restock-page-info');
  if (info) info.textContent = totalPages > 1 ? `${restockPage}/${totalPages}` : '';
}

function changeRestockPage(dir) {
  const cards = document.querySelectorAll('[data-restock-item]');
  const totalPages = Math.max(1, Math.ceil(cards.length / RESTOCK_PER_PAGE));
  restockPage = Math.max(1, Math.min(restockPage + dir, totalPages));
  renderRestockPage(cards);
}

// ── PERIOD NOTES (contextual annotation per period button) ────────────────────
const PERIOD_NOTES = {
  today: {
    title: 'Day-to-Day',
    body: 'Compares today\'s revenue hour-by-hour against yesterday\'s. Useful for spotting intraday spikes — e.g., lunch rush or after-school traffic. Watch for hours with consistent drops to adjust staffing or promotions.'
  },
  weekly: {
    title: 'Week-to-Week',
    body: 'Compares this calendar week (Sun–Sat) vs the previous week. Great for spotting recurring weekly trends — some businesses see a mid-week slump or weekend spike. Use this to plan stock levels for busy days.'
  },
  monthly: {
    title: 'Month-to-Month',
    body: 'Compares this calendar month vs last month. Ideal for measuring the effect of promotions, price changes, or seasonal shifts. A downtrend here warrants checking which categories are underperforming.'
  },
  quarterly: {
    title: 'Quarter-to-Quarter',
    body: 'Compares this fiscal quarter vs the previous one. Good for tracking medium-term growth and evaluating whether business decisions made last quarter are paying off. Q4 typically spikes near the holidays.'
  },
  yearly: {
    title: 'Year-to-Year',
    body: 'Compares this calendar year vs last year, shown month by month. The best view for identifying true seasonal patterns vs. one-off events. A consistent decline vs. last year signals a structural issue to address.'
  }
};

function updatePeriodNote(period) {
  const note = PERIOD_NOTES[period];
  if (!note) return;
  const titleEl = document.getElementById('period-note-title');
  const bodyEl  = document.getElementById('period-note-body');
  if (titleEl) titleEl.textContent = note.title;
  if (bodyEl)  bodyEl.textContent  = note.body;
}

// ── DECISION SUPPORT CARD PAGINATION ─────────────────────────────────────────
const DS_PAGE_SIZE = 10;
const dsPages = {};

function dsPagerInit(cardId) {
  const items = document.querySelectorAll(`.ds-page-item[data-card="${cardId}"]`);
  if (!items.length) return;
  dsPages[cardId] = 1;
  const totalPages = Math.ceil(items.length / DS_PAGE_SIZE);
  const pagerEl = document.getElementById('pager-' + cardId);
  if (pagerEl) pagerEl.style.display = totalPages <= 1 ? 'none' : 'flex';
  dsPagerRender(cardId);
}

function dsPagerRender(cardId) {
  const items = document.querySelectorAll(`.ds-page-item[data-card="${cardId}"]`);
  if (!items.length) return;
  const page = dsPages[cardId] || 1;
  const totalPages = Math.max(1, Math.ceil(items.length / DS_PAGE_SIZE));
  const start = (page - 1) * DS_PAGE_SIZE;
  const end   = start + DS_PAGE_SIZE;
  items.forEach((el, i) => {
    el.style.display = (i >= start && i < end) ? 'flex' : 'none';
  });
  const info = document.getElementById('pager-info-' + cardId);
  if (info) info.textContent = totalPages > 1 ? `${page}/${totalPages}` : '';
  const pagerEl = document.getElementById('pager-' + cardId);
  if (pagerEl) {
    const btns = pagerEl.querySelectorAll('.btn-nav');
    if (btns[0]) btns[0].disabled = page <= 1;
    if (btns[1]) btns[1].disabled = page >= totalPages;
  }
}

function dsPagerMove(cardId, dir) {
  const items = document.querySelectorAll(`.ds-page-item[data-card="${cardId}"]`);
  const totalPages = Math.max(1, Math.ceil(items.length / DS_PAGE_SIZE));
  dsPages[cardId] = Math.max(1, Math.min((dsPages[cardId] || 1) + dir, totalPages));
  dsPagerRender(cardId);
}

function showToast(msg,type='success'){const tc=document.getElementById('toastContainer');const t=document.createElement('div');t.className='toast '+type;t.innerHTML=`<i class='bx ${type==='success'?'bx-check-circle':type==='error'?'bx-error-circle':'bx-info-circle'}'></i> ${msg}`;tc.appendChild(t);setTimeout(()=>t.remove(),3200);}

(function(){
  const params = new URLSearchParams(window.location.search);
  const editId = params.get('edit');
  if(editId){
    const prod = products.find(p => String(p.prod_id) === String(editId));
    if(prod){ setTimeout(() => editProduct(prod), 300); }
    history.replaceState(null, '', window.location.pathname);
  }
})();
</script>
</body>
</html>