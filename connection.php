<?php
// Database connection for SpendWise
$server = 'sql107.ezyro.com';
$dbUsername = 'ezyro_41856908';
$dbPassword = '8b6bc7f8bb';
$database = 'ezyro_41856908_spendwise';

$connection = mysqli_connect($server, $dbUsername, $dbPassword, $database);

if (!$connection) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($connection, 'utf8mb4');
