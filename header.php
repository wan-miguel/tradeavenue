<?php
session_start();

// 1. Force the browser to NEVER store this page in memory
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 26 Jul 1997 05:00:00 GMT"); // A date in the past

// 2. The Bouncer: If no session, go to login
if (!isset($_SESSION['role'])) {
    header("Location: Login.php");
    exit();
}
?>