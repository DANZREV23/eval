<?php
// Database Configuration Parameters
// $host   = '100.86.22.107';
// $user   = 'adminuser';
// $pass   = '6id9q6_Sdn01'; 
// $dbname = 'aov_evaluation';

$host   = 'localhost';
$user   = 'root';
$pass   = ''; 
$dbname = 'aov_evaluation';

// Enable mysqli exception reporting for better debugging
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Initialize connection
    $conn = new mysqli($host, $user, $pass, $dbname);

    /** * Set Charset to utf8mb4 
     * This is the recommended charset for MariaDB to support all emojis and special characters.
     */
    $conn->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {
    // Handle connection errors gracefully without exposing sensitive server paths
    error_log("Database Connection Error: " . $e->getMessage());
    die("The system is currently undergoing maintenance. Please try again later.");
}
?>

<?php
// $conn = new mysqli("100.86.22.107", "adminuser", "6id9q6_Sdn01", "aov_evaluation");
// if ($conn->connect_error) {
//     die("Database Connection Failed: " . $conn->connect_error);
// }
?>