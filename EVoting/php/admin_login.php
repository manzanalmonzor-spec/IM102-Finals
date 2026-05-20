<?php
session_start();

require_once 'db_connect.php';
require_once 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.html');
    exit;
}

$username = isset($_POST['username']) ? trim($_POST['username']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

if ($username === '' || $password === '') {
    echo "<script>alert('Please enter admin username and password.'); window.location.href='../index.html';</script>";
    exit;
}

$sql = "SELECT admin_id, username, password_plain, full_name, email FROM admins WHERE username = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if (!$result || !$admin = $result->fetch_assoc()) {
    echo "<script>alert('Invalid admin credentials.'); window.location.href='../index.html';</script>";
    exit;
}

if ($password !== $admin['password_plain']) {
    echo "<script>alert('Invalid admin credentials.'); window.location.href='../index.html';</script>";
    exit;
}

$_SESSION['user_role'] = 'admin';
$_SESSION['admin_id'] = $admin['admin_id'];
$_SESSION['admin_username'] = $admin['username'];
$_SESSION['admin_name'] = $admin['full_name'];
$_SESSION['admin_email'] = $admin['email'];

header('Location: admin_dashboard.php');
exit;
?>