<?php
require_once "config/db.php";

$username = 'sarahagent';
$password = 'password123';

$stmt = mysqli_prepare($conn, "SELECT password FROM users WHERE username = ? AND status = 'active'");
mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

if ($user && password_verify($password, $user['password'])) {
    echo "✅ Login would succeed!";
} else {
    echo "❌ Login would fail – check username, status, or password.";
}
?>