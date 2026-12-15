<?php
include("db_connect.php");

if (isset($_GET['cust_id'])) {
    $cust_id = intval($_GET['cust_id']);
    
    // Query to get sales and the items associated with them
    $sql = "SELECT s.sale_id, s.total_amount, s.created_at, 
            GROUP_CONCAT(p.name, ' (x', si.quantity, ')' SEPARATOR ', ') as items
            FROM sales s
            JOIN sale_items si ON s.sale_id = si.sale_id
            JOIN products p ON si.prod_id = p.prod_id
            WHERE s.cust_id = $cust_id
            GROUP BY s.sale_id
            ORDER BY s.created_at DESC";
            
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>#" . $row['sale_id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['items']) . "</td>";
            echo "<td class='spent'>₱" . number_format($row['total_amount'], 2) . "</td>";
            echo "<td>" . date('M d, Y h:i A', strtotime($row['created_at'])) . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='4' style='text-align:center; padding:20px;'>No purchase history found for this member.</td></tr>";
    }
}
?>