<?php 
// db.php 
// Simple and secure MySQLi connection file 

error_reporting(E_ALL); 
ini_set('display_errors', 1); 

// ✅ Database credentials 
$servername = "localhost"; 
$username   = "u987478351_admin";      // Your actual DB username 
$password   = "CasaPelaez123";         // Your actual DB password 
$dbname     = "u987478351_casadb";     // Your database name 

// ✅ Create connection 
$conn = new mysqli($servername, $username, $password, $dbname); 

// ✅ Check connection 
if ($conn->connect_error) { 
    die(json_encode([ 
        'success' => false, 
        'error' => "❌ Database connection failed: " . $conn->connect_error 
    ])); 
} 

// ✅ Ensure proper charset
$conn->set_charset('utf8mb4');

// ✅ Optional: uncomment for quick debugging 
// echo "✅ Database connected successfully!"; 
?>