<?php
session_start();
require 'db.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
$form_data = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'vehicle_number' => '',
    'vehicle_type' => 'Car'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_data['name'] = trim($_POST['name'] ?? '');
    $form_data['email'] = trim($_POST['email'] ?? '');
    $form_data['phone'] = trim($_POST['phone'] ?? '');
    $form_data['vehicle_number'] = trim($_POST['vehicle_number'] ?? '');
    $form_data['vehicle_type'] = $_POST['vehicle_type'] ?? 'Car';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Basic validation
    if (empty($form_data['name']) || empty($form_data['email']) || empty($password)) {
        $error = 'Please fill in all required fields';
    } elseif (!filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } else {
        // Check if email already exists
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($check, 's', $form_data['email']);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);

        if (mysqli_stmt_num_rows($check) > 0) {
            $error = 'Email already registered. Please login.';
        } else {
            // Insert new user with plain password, is_verified = 1
            $stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password, phone, vehicle_number, vehicle_type, role, is_verified) VALUES (?, ?, ?, ?, ?, ?, 'user', 1)");
            mysqli_stmt_bind_param($stmt, 'ssssss', $form_data['name'], $form_data['email'], $password, $form_data['phone'], $form_data['vehicle_number'], $form_data['vehicle_type']);

            if (mysqli_stmt_execute($stmt)) {
                $success = 'Registration successful! You can now login.';
                $form_data = array_fill_keys(array_keys($form_data), ''); // clear form
            } else {
                $error = 'Registration failed: ' . mysqli_error($conn);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Smart Parking</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .auth-container { max-width: 450px; margin: 2rem auto; }
        .alert { padding: 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert-error { background: #f8d7da; color: #721c24; }
        .alert-success { background: #d4edda; color: #155724; }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-header">
            <h2>Create Account</h2>
            <p>Join Smart Parking today</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="name" value="<?= htmlspecialchars($form_data['name']) ?>" required>
            </div>
            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" value="<?= htmlspecialchars($form_data['email']) ?>" required>
            </div>
            <div class="form-group">
                <label>Phone</label>
                <input type="tel" name="phone" value="<?= htmlspecialchars($form_data['phone']) ?>">
            </div>
            <div class="form-group">
                <label>Vehicle Number</label>
                <input type="text" name="vehicle_number" value="<?= htmlspecialchars($form_data['vehicle_number']) ?>" placeholder="e.g., ABC123">
            </div>
            <div class="form-group">
                <label>Vehicle Type</label>
                <select name="vehicle_type">
                    <option value="Car" <?= $form_data['vehicle_type'] === 'Car' ? 'selected' : '' ?>>Car</option>
                    <option value="Bike" <?= $form_data['vehicle_type'] === 'Bike' ? 'selected' : '' ?>>Bike</option>
                    <option value="SUV" <?= $form_data['vehicle_type'] === 'SUV' ? 'selected' : '' ?>>SUV</option>
                    <option value="EV" <?= $form_data['vehicle_type'] === 'EV' ? 'selected' : '' ?>>Electric Vehicle</option>
                </select>
            </div>
            <div class="form-group">
                <label>Password *</label>
                <input type="password" name="password" required minlength="6">
            </div>
            <div class="form-group">
                <label>Confirm Password *</label>
                <input type="password" name="confirm_password" required>
            </div>
            <button type="submit" class="auth-btn">Register</button>
        </form>

        <p style="text-align: center; margin-top: 1rem;">
            Already have an account? <a href="login.php">Login here</a>
        </p>
        <p style="text-align: center;">
            <a href="index.php">← Back to Home</a>
        </p>
    </div>
</body>
</html>