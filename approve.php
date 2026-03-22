<?php
session_start();
require 'config.php';

if(!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') exit("Access denied");

$id = $_GET['id'];
$action = $_GET['action'];
$status = ($action=='approve') ? 'approved' : 'rejected';

$stmt = $pdo->prepare("UPDATE timesheets SET status=? WHERE id=?");
$stmt->execute([$status,$id]);

header("Location: dashboard.php");
exit;
?>