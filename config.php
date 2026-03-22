<?php
date_default_timezone_set('Africa/Nairobi'); // Timezone

$host = "localhost";
$db = "timesheet_system";
$user = "root";
$pass = ""; // MySQL password

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>