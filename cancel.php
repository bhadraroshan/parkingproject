<?php session_start(); ?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment Cancelled</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f1f5f9; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .card { background: white; border-radius: 32px; padding: 3rem; text-align: center; max-width: 450px; }
        h2 { color: #b45309; }
        .btn { background: #0284c7; color: white; padding: 0.8rem 2rem; border-radius: 60px; text-decoration: none; display: inline-block; margin-top: 1.5rem; }
    </style>
</head>
<body>
    <div class="card">
        <h2>❌ Payment Cancelled</h2>
        <p>You have cancelled the payment. No charges were made.</p>
        <a href="index.php" class="btn">Return to Home</a>
    </div>
</body>
</html>