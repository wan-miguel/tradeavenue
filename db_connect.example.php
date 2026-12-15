<?php
// Copy this file to db_connect.php and fill in your own database details.
// db_connect.php is listed in .gitignore and must never be committed.
$conn = mysqli_connect("localhost", "your_db_user", "your_db_password", "dss_db")
    or die("Error in connection: " . mysqli_connect_error());
?>
