<?php
session_start();
require 'db.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';
$error = '';

// Handle Add Parking Slot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_slot'])) {
    $slot_number = trim($_POST['slot_number'] ?? '');
    $floor = intval($_POST['floor'] ?? 0);
    $zone = trim($_POST['zone'] ?? 'A');
    $slot_type = $_POST['slot_type'] ?? 'Standard';
    $hourly_rate = floatval($_POST['hourly_rate'] ?? 50.00);

    if (empty($slot_number) || $hourly_rate <= 0) {
        $error = 'Please fill all fields correctly';
    } else {
        // Check if slot number already exists
        $check = mysqli_prepare($conn, "SELECT id FROM parking_slots WHERE slot_number = ?");
        mysqli_stmt_bind_param($check, 's', $slot_number);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);

        if (mysqli_stmt_num_rows($check) > 0) {
            $error = 'Slot number already exists';
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO parking_slots (slot_number, floor, zone, slot_type, hourly_rate, status) VALUES (?, ?, ?, ?, ?, 'Available')");
            mysqli_stmt_bind_param($stmt, 'sissd', $slot_number, $floor, $zone, $slot_type, $hourly_rate);
            if (mysqli_stmt_execute($stmt)) {
                $message = "✅ Parking slot added successfully!";
            } else {
                $error = 'Error adding slot: ' . mysqli_error($conn);
            }
        }
    }
}

// Handle Delete Slot
if (isset($_GET['delete'])) {
    $slot_id = intval($_GET['delete']);
    if ($slot_id > 0) {
        $stmt = mysqli_prepare($conn, "DELETE FROM parking_slots WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $slot_id);
        if (mysqli_stmt_execute($stmt)) {
            $message = "✅ Slot deleted successfully!";
        } else {
            $error = 'Error deleting slot';
        }
    }
}

// Get all parking slots
$slots = [];
$result = mysqli_query($conn, "SELECT * FROM parking_slots ORDER BY floor, slot_number");
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $slots[] = $row;
    }
}

// Get all bookings
$bookings = [];
$query = "SELECT b.*, u.name as user_name, u.vehicle_number, p.slot_number 
          FROM bookings b
          JOIN users u ON b.user_id = u.id
          JOIN parking_slots p ON b.slot_id = p.id
          ORDER BY b.created_at DESC
          LIMIT 20";
$result = mysqli_query($conn, $query);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $bookings[] = $row;
    }
}

// Statistics
$total_slots = count($slots);
$available_slots = 0;
$occupied_slots = 0;
foreach ($slots as $slot) {
    if ($slot['status'] === 'Available') $available_slots++;
    elseif ($slot['status'] === 'Occupied') $occupied_slots++;
}
$total_bookings = count($bookings);
$active_bookings = 0;
foreach ($bookings as $b) {
    if ($b['status'] === 'Active') $active_bookings++;
}

// Dummy revenue data (as in original)
$revenue_data = [
    'Jan' => 45000,
    'Feb' => 52000,
    'Mar' => 48000,
    'Apr' => 61000,
    'May' => 55000,
    'Jun' => 72000,
    'Jul' => 68000
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Parking Admin - Dashboard</title>
    <!-- AdminLTE 3 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .small-box {
            border-radius: 10px;
            position: relative;
            display: block;
            margin-bottom: 20px;
            box-shadow: 0 1px 1px rgba(0,0,0,0.1);
        }
        .small-box>.inner {
            padding: 20px;
        }
        .small-box h3 {
            font-size: 38px;
            font-weight: bold;
            margin: 0 0 10px 0;
            white-space: nowrap;
            padding: 0;
        }
        .small-box p {
            font-size: 15px;
        }
        .small-box .icon {
            position: absolute;
            top: 15px;
            right: 15px;
            z-index: 0;
            font-size: 70px;
            color: rgba(0,0,0,0.15);
        }
        .slot-status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-available { background-color: #d4edda; color: #155724; }
        .status-occupied { background-color: #f8d7da; color: #721c24; }
        .slot-table th { background-color: #f8f9fa; }
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 1px 1px rgba(0,0,0,0.1);
        }
        .info-box {
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 20px;
        }
        .parking-map {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 10px;
            padding: 20px;
            color: white;
            margin-bottom: 20px;
        }
        .slot-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-top: 20px;
        }
        .slot-item {
            background: rgba(255,255,255,0.1);
            border-radius: 5px;
            padding: 10px;
            text-align: center;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini">
<div class="wrapper">

    <!-- Navbar -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <!-- Left navbar links -->
        <ul class="navbar-nav">
            <li class="nav-item">
                <a class="nav-link" data-widget="pushmenu" href="#" role="button">
                    <i class="fas fa-bars"></i>
                </a>
            </li>
            <li class="nav-item d-none d-sm-inline-block">
                <a href="dashboard.php" class="nav-link">Home</a>
            </li>
            <li class="nav-item d-none d-sm-inline-block">
                <a href="contact.php" class="nav-link">Contact</a>
            </li>
        </ul>

        <!-- Right navbar links -->
        <ul class="navbar-nav ml-auto">
            <li class="nav-item dropdown">
                <a class="nav-link" data-toggle="dropdown" href="#">
                    <i class="fas fa-user-circle"></i>
                    <?= htmlspecialchars($_SESSION['user_name']) ?>
                </a>
                <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
                    <a href="logout.php" class="dropdown-item">
                        <i class="fas fa-sign-out-alt mr-2"></i> Logout
                    </a>
                </div>
            </li>
        </ul>
    </nav>

    <!-- Sidebar -->
    <aside class="main-sidebar sidebar-dark-primary elevation-4">
        <!-- Brand Logo -->
        <a href="dashboard.php" class="brand-link">
            <img src="logo.png" alt="Parking Logo" class="brand-image img-circle elevation-3" style="opacity: .8">
            <span class="brand-text font-weight-light">Smart Parking Admin</span>
        </a>

        <!-- Sidebar -->
        <div class="sidebar">
            <!-- Sidebar Menu -->
            <nav class="mt-2">
                <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link active">
                            <i class="nav-icon fas fa-tachometer-alt"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="parking_slots.php" class="nav-link">
                            <i class="nav-icon fas fa-car"></i>
                            <p>
                                Parking Slots
                                <i class="right fas fa-angle-left"></i>
                            </p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="#add-slot" onclick="showTab('add-slot')" class="nav-link">
                                    <i class="far fa-circle nav-icon"></i>
                                    <p>Add New Slot</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="#manage-slots" onclick="showTab('manage-slots')" class="nav-link">
                                    <i class="far fa-circle nav-icon"></i>
                                    <p>Manage Slots</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a href="#view-bookings" onclick="showTab('view-bookings')" class="nav-link">
                            <i class="nav-icon fas fa-receipt"></i>
                            <p>Bookings</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="users.php" class="nav-link">
                            <i class="nav-icon fas fa-users"></i>
                            <p>Users</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <i class="nav-icon fas fa-chart-bar"></i>
                            <p>Reports</p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>

    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <!-- Content Header -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">Dashboard</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active">Dashboard v1</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main content -->
        <div class="content">
            <div class="container-fluid">
                <?php if ($message): ?>
                    <div class="alert alert-success alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <!-- Small boxes (Stat boxes) -->
                <div class="row">
                    <div class="col-lg-3 col-6">
                        <div class="small-box bg-info">
                            <div class="inner">
                                <h3><?= $total_slots ?></h3>
                                <p>Total Slots</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-parking"></i>
                            </div>
                            <a href="#manage-slots" onclick="showTab('manage-slots')" class="small-box-footer">
                                More info <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-6">
                        <div class="small-box bg-success">
                            <div class="inner">
                                <h3><?= $available_slots ?></h3>
                                <p>Available Slots</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <a href="#manage-slots" onclick="showTab('manage-slots')" class="small-box-footer">
                                More info <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-6">
                        <div class="small-box bg-danger">
                            <div class="inner">
                                <h3><?= $occupied_slots ?></h3>
                                <p>Occupied Slots</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <a href="#manage-slots" onclick="showTab('manage-slots')" class="small-box-footer">
                                More info <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="col-lg-3 col-6">
                        <div class="small-box bg-warning">
                            <div class="inner">
                                <h3><?= $total_bookings ?></h3>
                                <p>Total Bookings</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <a href="#view-bookings" onclick="showTab('view-bookings')" class="small-box-footer">
                                More info <i class="fas fa-arrow-circle-right"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Main row -->
                <div class="row">
                    <!-- Left col -->
                    <div class="col-md-8">
                        <!-- Revenue Chart -->
                        <div class="chart-container">
                            <div class="card-header">
                                <h3 class="card-title">Monthly Revenue</h3>
                            </div>
                            <div class="card-body">
                                <canvas id="revenueChart" height="250"></canvas>
                            </div>
                        </div>

                        <!-- Parking Map -->
                        <div class="parking-map">
                            <h4><i class="fas fa-map-marker-alt mr-2"></i> Parking Map Overview</h4>
                            <div class="slot-grid">
                                <?php for ($i = 1; $i <= 8; $i++): ?>
                                    <div class="slot-item">
                                        <div>GF-0<?= $i ?></div>
                                        <small><?= ($i % 3 == 0) ? 'Occupied' : 'Available' ?></small>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Right col -->
                    <div class="col-md-4">
                        <!-- Info Boxes -->
                        <div class="info-box bg-gradient-info">
                            <span class="info-box-icon"><i class="fas fa-rupee-sign"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Today's Revenue</span>
                                <span class="info-box-number">₹8,450</span>
                                <div class="progress">
                                    <div class="progress-bar" style="width: 70%"></div>
                                </div>
                                <span class="progress-description">
                                    70% increase in 30 days
                                </span>
                            </div>
                        </div>

                        <div class="info-box bg-gradient-success">
                            <span class="info-box-icon"><i class="fas fa-user-clock"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">Active Bookings</span>
                                <span class="info-box-number"><?= $active_bookings ?></span>
                                <div class="progress">
                                    <div class="progress-bar" style="width: 40%"></div>
                                </div>
                                <span class="progress-description">
                                    40% of total bookings
                                </span>
                            </div>
                        </div>

                        <!-- Recent Bookings -->
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">Recent Bookings</h3>
                            </div>
                            <div class="card-body p-0">
                                <ul class="products-list product-list-in-card pl-2 pr-2">
                                    <?php foreach (array_slice($bookings, 0, 5) as $booking): ?>
                                    <li class="item">
                                        <div class="product-info">
                                            <a href="javascript:void(0)" class="product-title">
                                                <?= htmlspecialchars($booking['user_name']) ?>
                                                <span class="badge badge-<?= $booking['status'] == 'Active' ? 'success' : 'warning' ?> float-right">
                                                    ₹<?= number_format($booking['total_amount'], 2) ?>
                                                </span>
                                            </a>
                                            <span class="product-description">
                                                Slot <?= $booking['slot_number'] ?> • <?= date('h:i A', strtotime($booking['start_time'])) ?>
                                            </span>
                                        </div>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Content Section -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <ul class="nav nav-pills ml-auto p-2">
                                    <li class="nav-item">
                                        <a class="nav-link active" href="#add-slot" data-toggle="tab" onclick="showTab('add-slot')">
                                            <i class="fas fa-plus-circle mr-1"></i> Add Slot
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" href="#manage-slots" data-toggle="tab" onclick="showTab('manage-slots')">
                                            <i class="fas fa-parking mr-1"></i> Manage Slots
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" href="#view-bookings" data-toggle="tab" onclick="showTab('view-bookings')">
                                            <i class="fas fa-receipt mr-1"></i> View Bookings
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <div class="card-body">
                                <div class="tab-content">
                                    <!-- Add Slot Tab -->
                                    <div class="tab-pane active" id="add-slot">
                                        <h4>Add New Parking Slot</h4>
                                        <form method="POST" class="mt-3">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Slot Number *</label>
                                                        <input type="text" name="slot_number" class="form-control" placeholder="e.g., GF-01" required>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Floor Level</label>
                                                        <select name="floor" class="form-control">
                                                            <option value="0">Ground Floor</option>
                                                            <option value="1">First Floor</option>
                                                            <option value="2">Second Floor</option>
                                                            <option value="3">Third Floor</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Zone</label>
                                                        <select name="zone" class="form-control">
                                                            <option value="A">Zone A</option>
                                                            <option value="B">Zone B</option>
                                                            <option value="C">Zone C</option>
                                                            <option value="D">Zone D</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Slot Type</label>
                                                        <select name="slot_type" class="form-control">
                                                            <option value="Standard">Standard</option>
                                                            <option value="Premium">Premium</option>
                                                            <option value="Handicap">Handicap</option>
                                                            <option value="EV">EV Charging</option>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Hourly Rate (₹) *</label>
                                                        <input type="number" name="hourly_rate" class="form-control" step="0.01" min="10" value="50.00" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <button type="submit" name="add_slot" class="btn btn-primary">
                                                <i class="fas fa-save mr-1"></i> Add Parking Slot
                                            </button>
                                        </form>
                                    </div>

                                    <!-- Manage Slots Tab -->
                                    <div class="tab-pane" id="manage-slots">
                                        <h4>Manage Parking Slots (<?= $total_slots ?>)</h4>
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-hover slot-table">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Slot No.</th>
                                                        <th>Floor</th>
                                                        <th>Zone</th>
                                                        <th>Type</th>
                                                        <th>Rate</th>
                                                        <th>Status</th>
                                                        <th>Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (empty($slots)): ?>
                                                        <tr>
                                                            <td colspan="7" class="text-center text-muted py-4">
                                                                No parking slots found.
                                                            </td>
                                                        </tr>
                                                    <?php else: ?>
                                                        <?php foreach ($slots as $slot): ?>
                                                        <tr>
                                                            <td class="font-weight-bold"><?= $slot['slot_number'] ?></td>
                                                            <td>Floor <?= $slot['floor'] ?></td>
                                                            <td><?= $slot['zone'] ?></td>
                                                            <td><?= $slot['slot_type'] ?></td>
                                                            <td class="text-success font-weight-bold">₹<?= number_format($slot['hourly_rate'], 2) ?></td>
                                                            <td>
                                                                <span class="slot-status status-<?= strtolower($slot['status']) ?>">
                                                                    <?= $slot['status'] ?>
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <button onclick="if(confirm('Delete slot <?= $slot['slot_number'] ?>?')) 
                                                                                window.location='?delete=<?= $slot['id'] ?>'"
                                                                        class="btn btn-sm btn-danger">
                                                                    <i class="fas fa-trash"></i> Delete
                                                                </button>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- View Bookings Tab -->
                                    <div class="tab-pane" id="view-bookings">
                                        <h4>Recent Bookings (<?= $total_bookings ?>)</h4>
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-hover">
                                                <thead class="thead-light">
                                                    <tr>
                                                        <th>Booking ID</th>
                                                        <th>User</th>
                                                        <th>Slot</th>
                                                        <th>Vehicle</th>
                                                        <th>Date & Time</th>
                                                        <th>Amount</th>
                                                        <th>Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php if (empty($bookings)): ?>
                                                        <tr>
                                                            <td colspan="7" class="text-center text-muted py-4">
                                                                No bookings found.
                                                            </td>
                                                        </tr>
                                                    <?php else: ?>
                                                        <?php foreach ($bookings as $booking): ?>
                                                        <tr>
                                                            <td class="font-weight-bold">#<?= $booking['id'] ?></td>
                                                            <td><?= htmlspecialchars($booking['user_name']) ?></td>
                                                            <td><?= $booking['slot_number'] ?></td>
                                                            <td><?= $booking['vehicle_number'] ?></td>
                                                            <td>
                                                                <?= date('d M Y', strtotime($booking['booking_date'])) ?><br>
                                                                <small><?= date('h:i A', strtotime($booking['start_time'])) ?></small>
                                                            </td>
                                                            <td class="text-success font-weight-bold">₹<?= number_format($booking['total_amount'], 2) ?></td>
                                                            <td>
                                                                <span class="slot-status status-<?= strtolower($booking['status']) ?>">
                                                                    <?= $booking['status'] ?>
                                                                </span>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="main-footer">
        <strong>Copyright &copy; <?= date('Y') ?> Smart Parking System.</strong>
        All rights reserved.
    </footer>
</div>

<!-- AdminLTE 3 JS -->
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>

<script>
    // Chart.js for Revenue Chart
    const ctx = document.getElementById('revenueChart').getContext('2d');
    const revenueChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_keys($revenue_data)) ?>,
            datasets: [{
                label: 'Revenue (₹)',
                data: <?= json_encode(array_values($revenue_data)) ?>,
                borderColor: '#007bff',
                backgroundColor: 'rgba(0, 123, 255, 0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₹' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });

    // Tab switching function
    function showTab(tabId) {
        // Hide all tab contents
        document.querySelectorAll('.tab-pane').forEach(tab => {
            tab.classList.remove('active', 'show');
        });
        
        // Remove active class from all nav links
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        
        // Show selected tab
        document.getElementById(tabId).classList.add('active', 'show');
        
        // Activate clicked button
        event.target.classList.add('active');
    }

    // Initialize tooltips
    $(function () {
        $('[data-toggle="tooltip"]').tooltip()
    })
</script>
</body>
</html>