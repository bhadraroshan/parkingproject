<?php
// db.php - MySQLi connection

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'parking_zones';

$conn = mysqli_connect($host, $user, $pass, $db);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Set charset to UTF-8
mysqli_set_charset($conn, "utf8mb4");
?>