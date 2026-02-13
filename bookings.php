<?php
session_start();
require 'db.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';

// Handle booking actions
if (isset($_GET['action'])) {
    $booking_id = intval($_GET['id'] ?? 0);
    $action = $_GET['action'];

    if ($booking_id > 0) {
        mysqli_begin_transaction($conn);

        if ($action === 'cancel') {
            // Get slot_id from booking
            $stmt = mysqli_prepare($conn, "SELECT slot_id FROM bookings WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'i', $booking_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $booking = mysqli_fetch_assoc($result);

            if ($booking) {
                // Update booking status
                $upd1 = mysqli_prepare($conn, "UPDATE bookings SET status = 'Cancelled' WHERE id = ?");
                mysqli_stmt_bind_param($upd1, 'i', $booking_id);
                mysqli_stmt_execute($upd1);

                // Update slot to Available
                $upd2 = mysqli_prepare($conn, "UPDATE parking_slots SET status = 'Available' WHERE id = ?");
                mysqli_stmt_bind_param($upd2, 'i', $booking['slot_id']);
                mysqli_stmt_execute($upd2);

                mysqli_commit($conn);
                $message = "✅ Booking cancelled successfully!";
            } else {
                mysqli_rollback($conn);
                $message = "❌ Booking not found.";
            }
        } elseif ($action === 'complete') {
            // Mark as completed and free slot
            $stmt = mysqli_prepare($conn, "SELECT slot_id FROM bookings WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'i', $booking_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $booking = mysqli_fetch_assoc($result);

            if ($booking) {
                $upd1 = mysqli_prepare($conn, "UPDATE bookings SET status = 'Completed' WHERE id = ?");
                mysqli_stmt_bind_param($upd1, 'i', $booking_id);
                mysqli_stmt_execute($upd1);

                $upd2 = mysqli_prepare($conn, "UPDATE parking_slots SET status = 'Available' WHERE id = ?");
                mysqli_stmt_bind_param($upd2, 'i', $booking['slot_id']);
                mysqli_stmt_execute($upd2);

                mysqli_commit($conn);
                $message = "✅ Booking marked as completed!";
            } else {
                mysqli_rollback($conn);
                $message = "❌ Booking not found.";
            }
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$location_filter = $_GET['location'] ?? 'all';
$date_filter = $_GET['date'] ?? '';

// Build query
$query = "SELECT b.*, u.name as user_name, u.email, u.vehicle_number, 
                 p.slot_number, p.location, p.hourly_rate
          FROM bookings b
          JOIN users u ON b.user_id = u.id
          JOIN parking_slots p ON b.slot_id = p.id
          WHERE 1=1";
$types = "";
$params = [];

if ($status_filter !== 'all') {
    $query .= " AND b.status = ?";
    $types .= "s";
    $params[] = $status_filter;
}
if ($location_filter !== 'all') {
    $query .= " AND p.location = ?";
    $types .= "s";
    $params[] = $location_filter;
}
if (!empty($date_filter)) {
    $query .= " AND DATE(b.booking_date) = ?";
    $types .= "s";
    $params[] = $date_filter;
}
$query .= " ORDER BY b.created_at DESC";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$bookings = [];
while ($row = mysqli_fetch_assoc($result)) {
    $bookings[] = $row;
}

// Get booking statistics
$stats_query = "SELECT 
                    COUNT(*) as total_bookings,
                    SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) as active_bookings,
                    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_bookings,
                    SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled_bookings,
                    COALESCE(SUM(total_amount), 0) as total_revenue
                FROM bookings";
$stats_result = mysqli_query($conn, $stats_query);
$booking_stats = mysqli_fetch_assoc($stats_result);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings - Smart Parking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); min-height: 100vh; }
        .status-badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex">
        <!-- Sidebar -->
        <div class="sidebar w-64 text-white p-6">
            <div class="flex items-center space-x-3 mb-10">
                <div class="w-10 h-10 bg-blue-500 rounded-lg flex items-center justify-center">
                    <i class="fas fa-parking text-white text-xl"></i>
                </div>
                <h1 class="text-2xl font-bold">Smart Parking</h1>
            </div>
            
            <nav>
                <ul class="space-y-2">
                    <li><a href="dashboard.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
                    <li><a href="parking_slots.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-car"></i><span>Parking Slots</span></a></li>
                    <li><a href="bookings.php" class="flex items-center space-x-3 p-3 bg-blue-600 rounded-lg"><i class="fas fa-receipt"></i><span class="font-medium">Bookings</span></a></li>
                    <li><a href="users.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-users"></i><span>Users</span></a></li>
                    <li><a href="reports.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-chart-bar"></i><span>Reports</span></a></li>
                </ul>
            </nav>
            
            <div class="mt-20">
                <div class="bg-gray-800 p-4 rounded-lg">
                    <div class="flex items-center space-x-3 mb-3">
                        <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-white"></i>
                        </div>
                        <div><p class="font-medium"><?= htmlspecialchars($_SESSION['user_name']) ?></p><p class="text-sm text-gray-400">Administrator</p></div>
                    </div>
                    <a href="logout.php" class="block text-center py-2 bg-gray-700 hover:bg-gray-600 rounded-lg transition"><i class="fas fa-sign-out-alt mr-2"></i>Logout</a>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-1 p-8">
            <!-- Header -->
            <div class="flex justify-between items-center mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800">Booking Management</h1>
                    <p class="text-gray-600">View and manage all parking bookings</p>
                </div>
                <div class="flex space-x-4">
                    <!-- Filters -->
                    <form method="GET" class="flex space-x-4">
                        <select name="status" onchange="this.form.submit()" class="border rounded-lg px-4 py-2">
                            <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                            <option value="Active" <?= $status_filter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Completed" <?= $status_filter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="Cancelled" <?= $status_filter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        <select name="location" onchange="this.form.submit()" class="border rounded-lg px-4 py-2">
                            <option value="all" <?= $location_filter === 'all' ? 'selected' : '' ?>>All Locations</option>
                            <option value="samakhusi" <?= $location_filter === 'samakhusi' ? 'selected' : '' ?>>Samakhusi</option>
                            <option value="budhanikantha" <?= $location_filter === 'budhanikantha' ? 'selected' : '' ?>>Budhanikantha</option>
                        </select>
                        <input type="date" name="date" value="<?= $date_filter ?>" onchange="this.form.submit()" class="border rounded-lg px-4 py-2">
                        <button type="button" onclick="window.location.href='bookings.php'" class="border border-gray-300 px-4 py-2 rounded-lg hover:bg-gray-50">
                            Clear Filters
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            
            <!-- Booking Statistics -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Total Bookings</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $booking_stats['total_bookings'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-calendar-alt text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Active Bookings</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $booking_stats['active_bookings'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-car text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Total Revenue</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1">₹<?= number_format($booking_stats['total_revenue'], 2) ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-rupee-sign text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Completion Rate</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1">
                                <?= $booking_stats['total_bookings'] > 0 ? round(($booking_stats['completed_bookings']/$booking_stats['total_bookings'])*100) : 0 ?>%
                            </h3>
                        </div>
                        <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-chart-line text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Bookings Table -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="p-6 border-b">
                    <h2 class="text-xl font-bold text-gray-800">All Bookings (<?= count($bookings) ?>)</h2>
                    <p class="text-gray-600">Showing <?= $status_filter !== 'all' ? $status_filter . ' ' : '' ?>bookings<?= $date_filter ? ' for ' . $date_filter : '' ?></p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Booking ID</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">User</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Slot & Location</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Date & Time</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Vehicle</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Amount</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Status</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($bookings)): ?>
                                <tr><td colspan="8" class="py-8 text-center text-gray-500"><i class="fas fa-receipt text-4xl opacity-20 mb-2 block"></i>No bookings found</td></tr>
                            <?php else: ?>
                                <?php foreach ($bookings as $booking): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="py-4 px-6 font-mono text-sm text-gray-500">#<?= str_pad($booking['id'], 6, '0', STR_PAD_LEFT) ?></td>
                                    <td class="py-4 px-6">
                                        <div class="font-medium text-gray-800"><?= htmlspecialchars($booking['user_name']) ?></div>
                                        <div class="text-sm text-gray-500"><?= $booking['email'] ?></div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="font-bold"><?= $booking['slot_number'] ?></div>
                                        <div class="text-sm">
                                            <span class="px-2 py-1 rounded-full text-xs <?= $booking['location'] === 'samakhusi' ? 'bg-blue-100 text-blue-800' : 'bg-purple-100 text-purple-800' ?>">
                                                <?= ucfirst($booking['location']) ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="font-medium"><?= date('d M Y', strtotime($booking['booking_date'])) ?></div>
                                        <div class="text-sm text-gray-500">
                                            <?= date('h:i A', strtotime($booking['start_time'])) ?>
                                            <?php if ($booking['end_time']): ?>
                                                - <?= date('h:i A', strtotime($booking['end_time'])) ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="text-sm font-medium"><?= $booking['vehicle_number'] ?></div>
                                        <div class="text-xs text-gray-500"><?= $booking['duration_hours'] ?> hours</div>
                                    </td>
                                    <td class="py-4 px-6 font-bold text-green-600">₹<?= number_format($booking['total_amount'], 2) ?></td>
                                    <td class="py-4 px-6">
                                        <?php
                                        $status_colors = [
                                            'Active' => 'bg-green-100 text-green-800',
                                            'Completed' => 'bg-blue-100 text-blue-800',
                                            'Cancelled' => 'bg-red-100 text-red-800'
                                        ];
                                        ?>
                                        <span class="status-badge <?= $status_colors[$booking['status']] ?>">
                                            <?= $booking['status'] ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="flex space-x-2">
                                            <?php if ($booking['status'] === 'Active'): ?>
                                                <button onclick="completeBooking(<?= $booking['id'] ?>)" class="text-blue-600 hover:text-blue-800" title="Mark as Completed">
                                                    <i class="fas fa-check-circle"></i>
                                                </button>
                                                <button onclick="cancelBooking(<?= $booking['id'] ?>)" class="text-red-600 hover:text-red-800" title="Cancel Booking">
                                                    <i class="fas fa-times-circle"></i>
                                                </button>
                                            <?php endif; ?>
                                            <button onclick="viewBooking(<?= $booking['id'] ?>)" class="text-gray-600 hover:text-gray-800" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </div>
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

    <script>
        function completeBooking(bookingId) {
            if (confirm('Mark this booking as completed?')) {
                window.location.href = `?action=complete&id=${bookingId}&status=<?= $status_filter ?>&location=<?= $location_filter ?>&date=<?= $date_filter ?>`;
            }
        }
        
        function cancelBooking(bookingId) {
            if (confirm('Cancel this booking? The slot will be made available again.')) {
                window.location.href = `?action=cancel&id=${bookingId}&status=<?= $status_filter ?>&location=<?= $location_filter ?>&date=<?= $date_filter ?>`;
            }
        }
        
        function viewBooking(bookingId) {
            // You can implement a modal view here
            alert(`View booking #${bookingId} details - This feature can be implemented with a modal`);
        }
    </script>
</body>
</html>