<?php
session_start();
require 'db.php';

if (!isset($_GET['booking_id'])) {
    header('Location: index.php');
    exit;
}

$booking_id = intval($_GET['booking_id']);

$stmt = mysqli_prepare($conn, "SELECT b.*, p.slot_number, p.location_name, p.address 
                                FROM bookings b
                                JOIN parking_slots p ON b.slot_id = p.id
                                WHERE b.id = ?");
mysqli_stmt_bind_param($stmt, 'i', $booking_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$booking = mysqli_fetch_assoc($result);

if (!$booking) {
    die('Booking not found.');
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Booking Confirmed</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f0f9ff; padding: 2rem; display: flex; justify-content: center; }
        .confirmation-card { background: white; border-radius: 32px; padding: 2.5rem; max-width: 600px; width: 100%; box-shadow: 0 20px 35px rgba(2,132,199,0.08); }
        .success-icon { color: #10b981; font-size: 3rem; margin-bottom: 1rem; }
        h2 { color: #0369a1; }
        .details { background: #f8fcff; border-radius: 24px; padding: 1.5rem; margin: 1.5rem 0; }
        .row { display: flex; justify-content: space-between; padding: 0.6rem 0; }
        .btn { background: #0284c7; color: white; padding: 1rem; border-radius: 60px; text-decoration: none; display: block; text-align: center; font-weight: 700; }
        .receipt { margin-top: 1rem; text-align: center; }
    </style>
</head>
<body>
    <div class="confirmation-card">
        <div class="success-icon">✅</div>
        <h2>Booking Confirmed!</h2>
        <p>Your parking spot has been reserved. You can access it anytime.</p>
        
        <div class="details">
            <div class="row"><span>Slot:</span> <strong><?= $booking['slot_number'] ?></strong></div>
            <div class="row"><span>Location:</span> <?= $booking['location_name'] ?></div>
            <div class="row"><span>Vehicle:</span> <?= $booking['vehicle_number'] ?></div>
            <div class="row"><span>Start Time:</span> <?= date('M d, Y h:i A', strtotime($booking['start_time'])) ?></div>
            <div class="row"><span>End Time:</span> <?= date('M d, Y h:i A', strtotime($booking['end_time'])) ?></div>
            <div class="row"><span>Total Paid:</span> <strong>NRP <?= number_format($booking['total_price'], 2) ?></strong></div>
        </div>

        <?php if ($booking['receipt_url']): ?>
            <a href="<?= $booking['receipt_url'] ?>" target="_blank" class="btn" style="background: #1e293b; margin-bottom: 1rem;">📄 View Receipt</a>
        <?php endif; ?>

        <a href="mybookings.php" class="btn">View My Bookings</a>
    </div>
</body>
</html>