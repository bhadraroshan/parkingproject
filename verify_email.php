<?php
session_start();
require 'db.php';

$email = $_GET['email'] ?? '';
$otp = $_GET['otp'] ?? '';
$message = '';
$error = '';

if (!empty($email) && !empty($otp)) {
    $stmt = mysqli_prepare($conn, "SELECT id, verification_otp, otp_expires FROM users WHERE email = ? AND is_verified = 0");
    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    if ($user) {
        if ($user['verification_otp'] == $otp && strtotime($user['otp_expires']) > time()) {
            $update = mysqli_prepare($conn, "UPDATE users SET is_verified = 1, verification_otp = NULL, otp_expires = NULL WHERE id = ?");
            mysqli_stmt_bind_param($update, 'i', $user['id']);
            mysqli_stmt_execute($update);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['is_verified'] = true;
            $message = "🎉 Email verified successfully! You are now logged in.";
            header("refresh:3;url=index.php");
        } else {
            $error = "Invalid or expired verification link.";
        }
    } else {
        $error = "User not found or already verified.";
    }
} else {
    $error = "Invalid verification link.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email - Smart Parking</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="auth-container">
        <div class="auth-header">
            <h2>📧 Email Verification</h2>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?= $error ?></div>
            <p style="text-align: center; margin-top: 20px;">
                <a href="login.php">Go to Login</a> | 
                <a href="index.php">Back to Home</a> | 
                <a href="resend_verification.php">Resend Verification</a>
            </p>
        <?php endif; ?>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?= $message ?>
                <p>Redirecting you to the booking page in a few seconds...</p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>