<?php
session_start();
require 'db.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$slot_id = intval($_GET['slot_id'] ?? 0);
$error = '';
$slot = null;

// Get slot details
if ($slot_id > 0) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM parking_slots WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $slot_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $slot = mysqli_fetch_assoc($result);

    if (!$slot || $slot['status'] !== 'Available') {
        $error = 'Slot not available or does not exist';
    }
} else {
    $error = 'Invalid slot selection';
}

// Handle booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $slot && !$error) {
    $vehicle_number = trim($_POST['vehicle_number'] ?? '');
    $booking_date = $_POST['booking_date'] ?? date('Y-m-d');
    $start_time = $_POST['start_time'] ?? date('H:i');
    $duration = intval($_POST['duration'] ?? 1);

    if (empty($vehicle_number)) {
        $error = 'Please enter vehicle number';
    } elseif ($duration < 1 || $duration > 24) {
        $error = 'Duration must be between 1 and 24 hours';
    } else {
        // Calculate end time and amount
        $start_datetime = $booking_date . ' ' . $start_time;
        $end_datetime = date('Y-m-d H:i:s', strtotime("+{$duration} hours", strtotime($start_datetime)));
        $total_amount = $slot['hourly_rate'] * $duration;

        // Start transaction
        mysqli_begin_transaction($conn);

        // Update slot status
        $update_slot = mysqli_prepare($conn, "UPDATE parking_slots SET status = 'Occupied' WHERE id = ? AND status = 'Available'");
        mysqli_stmt_bind_param($update_slot, 'i', $slot_id);
        mysqli_stmt_execute($update_slot);

        if (mysqli_affected_rows($conn) == 0) {
            mysqli_rollback($conn);
            $error = 'Slot already taken. Please try again.';
        } else {
            // Insert booking
            $insert_booking = mysqli_prepare($conn, "INSERT INTO bookings (user_id, slot_id, vehicle_number, booking_date, start_time, end_time, duration_hours, total_amount, status, payment_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'Paid')");
            mysqli_stmt_bind_param($insert_booking, 'iissssid', $_SESSION['user_id'], $slot_id, $vehicle_number, $booking_date, $start_time, $end_datetime, $duration, $total_amount);
            mysqli_stmt_execute($insert_booking);
            $booking_id = mysqli_insert_id($conn);

            // Optionally insert into payments
            $insert_payment = mysqli_prepare($conn, "INSERT INTO payments (booking_id, amount, payment_method, status) VALUES (?, ?, 'Cash', 'Success')");
            mysqli_stmt_bind_param($insert_payment, 'id', $booking_id, $total_amount);
            mysqli_stmt_execute($insert_payment);

            mysqli_commit($conn);

            // Update user's vehicle if requested
            if (!empty($_POST['save_vehicle'])) {
                $update_user = mysqli_prepare($conn, "UPDATE users SET vehicle_number = ? WHERE id = ?");
                mysqli_stmt_bind_param($update_user, 'si', $vehicle_number, $_SESSION['user_id']);
                mysqli_stmt_execute($update_user);
            }

            $_SESSION['booking_success'] = true;
            header('Location: mybookings.php');
            exit;
        }
    }
}

// Get user's vehicle info
$user_vehicle = '';
if (isset($_SESSION['user_id'])) {
    $stmt = mysqli_prepare($conn, "SELECT vehicle_number FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    $user_vehicle = $user['vehicle_number'] ?? '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Parking Slot - Smart Parking</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .booking-container {
            max-width: 600px;
            margin: 3rem auto;
            background: white;
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        .slot-summary {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            padding: 1.5rem;
            border-radius: 15px;
            margin-bottom: 2rem;
        }
        
        .slot-summary h3 {
            color: #1a2980;
            margin-bottom: 0.5rem;
        }
        
        .amount-display {
            text-align: center;
            padding: 1.5rem;
            background: linear-gradient(135deg, #00b09b 0%, #96c93d 100%);
            color: white;
            border-radius: 15px;
            margin: 1.5rem 0;
        }
        
        .amount-display .label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .amount-display .value {
            font-size: 2rem;
            font-weight: 700;
            margin: 0.5rem 0;
        }
        
        .duration-selector {
            display: flex;
            gap: 0.5rem;
            margin: 1rem 0;
        }
        
        .duration-btn {
            flex: 1;
            padding: 0.8rem;
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            cursor: pointer;
            text-align: center;
            font-weight: 500;
        }
        
        .duration-btn.active {
            background: #1a2980;
            color: white;
            border-color: #1a2980;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="nav-brand">
            <img src="logo.png" alt="Parking Logo" class="logo-img">
            <span>Smart Parking</span>
        </div>
        <div class="nav-links">
            <a href="index.php">🏠 Home</a>
            <a href="mybookings.php">📋 My Bookings</a>
            <span>👋 <?= htmlspecialchars($_SESSION['user_name']) ?></span>
            <a href="logout.php">🚪 Logout</a>
        </div>
    </nav>

    <div class="booking-container">
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <div style="text-align: center; margin-top: 2rem;">
                <a href="index.php" class="auth-btn" style="display: inline-block;">← Back to Parking Slots</a>
            </div>
        <?php elseif ($slot): ?>
            <!-- Slot Summary -->
            <div class="slot-summary">
                <h3>Booking Summary</h3>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <div style="font-weight: 600; color: #1a2980;">Slot Number:</div>
                        <div style="font-size: 1.2rem; font-weight: 700;"><?= $slot['slot_number'] ?></div>
                    </div>
                    <div>
                        <div style="font-weight: 600; color: #1a2980;">Hourly Rate:</div>
                        <div style="font-size: 1.2rem; color: #00b09b; font-weight: 700;">₹<?= number_format($slot['hourly_rate'], 2) ?></div>
                    </div>
                </div>
                <div style="margin-top: 1rem; color: #64748b;">
                    Floor <?= $slot['floor'] ?> | Zone <?= $slot['zone'] ?> | <?= $slot['slot_type'] ?> Slot
                </div>
            </div>
            
            <!-- Booking Form -->
            <form method="POST">
                <div class="form-group">
                    <label for="vehicle_number">Vehicle Number *</label>
                    <input type="text" id="vehicle_number" name="vehicle_number" 
                           value="<?= htmlspecialchars($user['vehicle_number'] ?? '') ?>" 
                           placeholder="e.g., MH12AB1234" required>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="save_vehicle" value="1" checked>
                        Save this vehicle number for future bookings
                    </label>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="booking_date">Booking Date</label>
                        <input type="date" id="booking_date" name="booking_date" 
                               value="<?= date('Y-m-d') ?>" 
                               min="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="start_time">Start Time</label>
                        <input type="time" id="start_time" name="start_time" 
                               value="<?= date('H:i') ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Duration (hours)</label>
                    <div class="duration-selector">
                        <button type="button" class="duration-btn" data-hours="1">1 hr</button>
                        <button type="button" class="duration-btn" data-hours="2">2 hrs</button>
                        <button type="button" class="duration-btn" data-hours="4">4 hrs</button>
                        <button type="button" class="duration-btn" data-hours="8">8 hrs</button>
                    </div>
                    <input type="number" id="duration" name="duration" value="1" min="1" max="24" 
                           style="width: 100%; padding: 0.8rem; border: 2px solid #e0e0e0; border-radius: 10px;">
                </div>
                
                <!-- Amount Display -->
                <div class="amount-display">
                    <div class="label">Total Amount</div>
                    <div class="value" id="total-amount">₹<?= number_format($slot['hourly_rate'], 2) ?></div>
                    <div class="label" id="duration-text">for 1 hour</div>
                </div>
                
                <button type="submit" class="auth-btn" style="width: 100%;">
                    Confirm Booking & Pay ₹<span id="pay-amount"><?= number_format($slot['hourly_rate'], 2) ?></span>
                </button>
                
                <div style="text-align: center; margin-top: 1rem;">
                    <a href="index.php">← Back to Parking Slots</a>
                </div>
            </form>
            
            <script>
                const hourlyRate = <?= $slot['hourly_rate'] ?>;
                const durationInput = document.getElementById('duration');
                const totalAmount = document.getElementById('total-amount');
                const payAmount = document.getElementById('pay-amount');
                const durationText = document.getElementById('duration-text');
                
                function updateAmount() {
                    const hours = parseInt(durationInput.value) || 1;
                    const amount = hourlyRate * hours;
                    totalAmount.textContent = '₹' + amount.toFixed(2);
                    payAmount.textContent = amount.toFixed(2);
                    durationText.textContent = 'for ' + hours + ' hour' + (hours > 1 ? 's' : '');
                }
                
                // Duration buttons
                document.querySelectorAll('.duration-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const hours = parseInt(this.dataset.hours);
                        durationInput.value = hours;
                        updateAmount();
                        
                        // Update button styles
                        document.querySelectorAll('.duration-btn').forEach(b => b.classList.remove('active'));
                        this.classList.add('active');
                    });
                });
                
                // Input change
                durationInput.addEventListener('input', updateAmount);
                durationInput.addEventListener('change', updateAmount);
                
                // Initialize
                updateAmount();
                document.querySelector('.duration-btn[data-hours="1"]').classList.add('active');
            </script>
        <?php endif; ?>
    </div>
</body>
</html>
<?php


require 'db.php';
// require 'stripe.php'; // Stripe initialisation

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php?redirect=book&slot_id=' . $_GET['slot_id']);
    exit;
}

$slot_id = $_GET['slot_id'] ?? null;
if (!$slot_id) {
    die('No slot selected.');
}

// // Fetch slot details
// $stmt = $pdo->prepare("SELECT * FROM parking_slots WHERE id = ? AND status = 'Available'");
// $stmt->execute([$slot_id]);
// $slot = $stmt->fetch();

if (!$slot) {
    die('Slot not available.');
}

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vehicle_number = trim($_POST['vehicle_number']);
    $hours = (int) $_POST['hours'];
    $rate = $slot['hourly_rate'];
    $total_price = $rate * $hours;
    $start_time = date('Y-m-d H:i:s');
    $end_time = date('Y-m-d H:i:s', strtotime("+$hours hours"));

    if (empty($vehicle_number)) {
        $error = 'Please enter your vehicle number.';
    } else {
        try {
            // 1. Create a Stripe Checkout Session
            $checkout_session = \Stripe\Checkout\Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'npr', // or 'usd', 'eur', etc.
                        'product_data' => [
                            'name' => 'Parking Slot ' . $slot['slot_number'],
                            'description' => $slot['location_name'] . ' - ' . $hours . ' hour(s)',
                        ],
                        'unit_amount' => $total_price * 100, // Stripe uses cents
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => 'http://yourdomain.com/success.php?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => 'http://yourdomain.com/cancel.php',
                'metadata' => [
                    'slot_id' => $slot_id,
                    'user_id' => $_SESSION['user_id'],
                    'vehicle_number' => $vehicle_number,
                    'hours' => $hours,
                    'total_price' => $total_price,
                    'start_time' => $start_time,
                    'end_time' => $end_time
                ]
            ]);

            // 2. Store session_id in session temporarily (optional)
            $_SESSION['checkout_session_id'] = $checkout_session->id;

            // 3. Redirect to Stripe Checkout
            header('Location: ' . $checkout_session->url);
            exit;

        } catch (Exception $e) {
            $error = 'Payment initiation failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Book Parking – goPark</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f0f9ff; padding: 2rem; display: flex; justify-content: center; }
        .booking-card { background: white; border-radius: 32px; padding: 2.5rem; max-width: 550px; width: 100%; box-shadow: 0 20px 35px rgba(2,132,199,0.08); }
        h2 { color: #0369a1; margin-bottom: 1.5rem; }
        .slot-detail { display: flex; justify-content: space-between; padding: 0.8rem 0; border-bottom: 1px solid #e2e8f0; }
        .label { color: #475569; font-weight: 600; }
        .value { font-weight: 700; color: #0c4a6e; }
        .price { font-size: 1.8rem; color: #0284c7; font-weight: 800; margin: 1.5rem 0; text-align: center; }
        input, select { width: 100%; padding: 0.9rem; border: 1px solid #cbd5e1; border-radius: 50px; margin-bottom: 1.2rem; font-size: 1rem; }
        .btn { background: #0284c7; color: white; padding: 1rem; border: none; border-radius: 60px; font-weight: 700; width: 100%; cursor: pointer; transition: 0.2s; }
        .btn:hover { background: #0369a1; transform: translateY(-2px); }
        .error { color: #b91c1c; background: #fee2e2; padding: 0.8rem; border-radius: 50px; margin-bottom: 1rem; text-align: center; }
    </style>
</head>
<body>
    <div class="booking-card">
        <h2><i class="fas fa-parking"></i> Complete Your Booking</h2>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="slot-detail"><span class="label">Slot</span><span class="value"><?= $slot['slot_number'] ?></span></div>
        <div class="slot-detail"><span class="label">Location</span><span class="value"><?= $slot['location_name'] ?></span></div>
        <div class="slot-detail"><span class="label">Type</span><span class="value"><?= $slot['slot_type'] ?></span></div>
        <div class="slot-detail"><span class="label">Rate</span><span class="value">NRP <?= number_format($slot['hourly_rate'], 2) ?>/hour</span></div>

        <form method="POST">
            <label style="font-weight: 600; color: #0c4a6e;">Vehicle Number</label>
            <input type="text" name="vehicle_number" placeholder="e.g. BA 1 PA 1234" required>

            <label style="font-weight: 600; color: #0c4a6e;">Duration (hours)</label>
            <select name="hours" required>
                <?php for ($i = 1; $i <= 24; $i++): ?>
                    <option value="<?= $i ?>"><?= $i ?> hour<?= $i > 1 ? 's' : '' ?></option>
                <?php endfor; ?>
            </select>

            <div id="priceDisplay" class="price">NRP <?= number_format($slot['hourly_rate'], 2) ?></div>

            <button type="submit" class="btn"><i class="fas fa-lock"></i> Pay with Card</button>
            <p style="text-align: center; margin-top: 1rem; color: #64748b; font-size: 0.9rem;">
                🔒 Secure payment powered by Stripe
            </p>
        </form>
    </div>

    <script>
        // Live price update
        const rate = <?= $slot['hourly_rate'] ?>;
        const hoursSelect = document.querySelector('select[name="hours"]');
        const priceDisplay = document.getElementById('priceDisplay');
        hoursSelect.addEventListener('change', function() {
            const total = rate * this.value;
            priceDisplay.textContent = 'NRP ' + total.toFixed(2);
        });
    </script>
</body>
</html>
