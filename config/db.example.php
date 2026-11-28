<?php
// Copy this file to db.php and enter your local database credentials.
date_default_timezone_set("Asia/Ho_Chi_Minh");

$dbHost = "127.0.0.1";
$dbPort = "3307";
$dbName = "gym_fitness";
$dbUser = "YOUR_DATABASE_USER";
$dbPass = "YOUR_DATABASE_PASSWORD";

$dsn = "mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
];

$pdo = new PDO($dsn, $dbUser, $dbPass, $options);
$pdo->exec("SET time_zone = '+07:00'");
