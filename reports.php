<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$report_type = $_GET['type'] ?? 'daily';
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$location = $_GET['location'] ?? 'all';

$report_data = [];
$chart_labels = [];
$chart_values = [];
$total_revenue = 0;
$total_bookings = 0;

if ($report_type === 'daily') {
    $query = "SELECT DATE(b.booking_date) as date, COUNT(*) as bookings, COALESCE(SUM(b.total_amount), 0) as revenue
              FROM bookings b
              JOIN parking_slots p ON b.slot_id = p.id
              WHERE DATE(b.booking_date) BETWEEN ? AND ?";
    $types = "ss";
    $params = [$start_date, $end_date];
    if ($location !== 'all') {
        $query .= " AND p.location = ?";
        $types .= "s";
        $params[] = $location;
    }
    $query .= " GROUP BY DATE(b.booking_date) ORDER BY DATE(b.booking_date)";
} elseif ($report_type === 'monthly') {
    $query = "SELECT DATE_FORMAT(b.booking_date, '%b %Y') as month, COUNT(*) as bookings, COALESCE(SUM(b.total_amount), 0) as revenue
              FROM bookings b
              JOIN parking_slots p ON b.slot_id = p.id
              WHERE b.booking_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)";
    $types = "";
    $params = [];
    if ($location !== 'all') {
        $query .= " AND p.location = ?";
        $types .= "s";
        $params[] = $location;
    }
    $query .= " GROUP BY YEAR(b.booking_date), MONTH(b.booking_date), DATE_FORMAT(b.booking_date, '%b %Y') ORDER BY YEAR(b.booking_date), MONTH(b.booking_date)";
} elseif ($report_type === 'location') {
    $query = "SELECT p.location, COUNT(*) as bookings, COALESCE(SUM(b.total_amount), 0) as revenue
              FROM bookings b
              JOIN parking_slots p ON b.slot_id = p.id
              WHERE b.booking_date BETWEEN ? AND ?
              GROUP BY p.location
              ORDER BY revenue DESC";
    $types = "ss";
    $params = [$start_date, $end_date];
}

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $report_data[] = $row;
    if ($report_type === 'daily') {
        $chart_labels[] = date('d M', strtotime($row['date']));
    } elseif ($report_type === 'monthly') {
        $chart_labels[] = $row['month'];
    } elseif ($report_type === 'location') {
        $chart_labels[] = ucfirst($row['location']);
    }
    $chart_values[] = floatval($row['revenue']);
    $total_revenue += $row['revenue'];
    $total_bookings += $row['bookings'];
}

// Additional stats
$additional_stats = [];
$stats_query = "SELECT COUNT(DISTINCT user_id) as unique_users, AVG(total_amount) as avg_booking_value, MAX(total_amount) as max_booking_value
                FROM bookings WHERE booking_date BETWEEN ? AND ?";
$stmt2 = mysqli_prepare($conn, $stats_query);
mysqli_stmt_bind_param($stmt2, 'ss', $start_date, $end_date);
mysqli_stmt_execute($stmt2);
$result2 = mysqli_stmt_get_result($stmt2);
$additional_stats = mysqli_fetch_assoc($result2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Smart Parking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); min-height: 100vh; }
        .chart-container { background: white; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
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
                    <li><a href="bookings.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-receipt"></i><span>Bookings</span></a></li>
                    <li><a href="users.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-users"></i><span>Users</span></a></li>
                    <li><a href="reports.php" class="flex items-center space-x-3 p-3 bg-blue-600 rounded-lg"><i class="fas fa-chart-bar"></i><span class="font-medium">Reports</span></a></li>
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
                    <h1 class="text-3xl font-bold text-gray-800">Reports & Analytics</h1>
                    <p class="text-gray-600">Detailed insights about your parking system performance</p>
                </div>
                <div class="flex space-x-4">
                    <button onclick="exportReport()" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
                        <i class="fas fa-download mr-2"></i>Export Report
                    </button>
                </div>
            </div>
            
            <!-- Report Filters -->
            <div class="bg-white p-6 rounded-xl shadow-lg mb-8">
                <h2 class="text-xl font-bold text-gray-800 mb-4">Report Filters</h2>
                <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Report Type</label>
                        <select name="type" class="w-full border rounded-lg px-4 py-2">
                            <option value="daily" <?= $report_type === 'daily' ? 'selected' : '' ?>>Daily Revenue</option>
                            <option value="monthly" <?= $report_type === 'monthly' ? 'selected' : '' ?>>Monthly Revenue</option>
                            <option value="location" <?= $report_type === 'location' ? 'selected' : '' ?>>Location Performance</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Start Date</label>
                        <input type="date" name="start_date" value="<?= $start_date ?>" class="w-full border rounded-lg px-4 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
                        <input type="date" name="end_date" value="<?= $end_date ?>" class="w-full border rounded-lg px-4 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                        <select name="location" class="w-full border rounded-lg px-4 py-2">
                            <option value="all" <?= $location === 'all' ? 'selected' : '' ?>>All Locations</option>
                            <option value="samakhusi" <?= $location === 'samakhusi' ? 'selected' : '' ?>>Samakhusi</option>
                            <option value="budhanikantha" <?= $location === 'budhanikantha' ? 'selected' : '' ?>>Budhanikantha</option>
                        </select>
                    </div>
                    <div class="md:col-span-4 flex space-x-3">
                        <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">
                            Generate Report
                        </button>
                        <button type="button" onclick="window.location.href='reports.php'" class="border border-gray-300 px-6 py-2 rounded-lg hover:bg-gray-50">
                            Reset Filters
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Summary Statistics -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Total Revenue</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1">₹<?= number_format($total_revenue, 2) ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-rupee-sign text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Total Bookings</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $total_bookings ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-receipt text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Unique Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $additional_stats['unique_users'] ?? 0 ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-users text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Avg Booking Value</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1">₹<?= number_format($additional_stats['avg_booking_value'] ?? 0, 2) ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-chart-line text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Chart Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
                <div class="chart-container p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-6">
                        <?= $report_type === 'daily' ? 'Daily Revenue Report' : ($report_type === 'monthly' ? 'Monthly Revenue Report' : 'Location Performance') ?>
                    </h2>
                    <div class="h-80">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
                
                <div class="chart-container p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-6">Booking Statistics</h2>
                    <div class="h-80">
                        <canvas id="bookingChart"></canvas>
                    </div>
                </div>
            </div>
            
            <!-- Detailed Report Table -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="p-6 border-b">
                    <h2 class="text-xl font-bold text-gray-800">Detailed Report Data</h2>
                    <p class="text-gray-600">
                        Period: <?= date('d M Y', strtotime($start_date)) ?> to <?= date('d M Y', strtotime($end_date)) ?>
                        <?= $location !== 'all' ? ' | Location: ' . ucfirst($location) : '' ?>
                    </p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <?php if ($report_type === 'daily'): ?>
                                    <th class="py-3 px-6 text-left text-gray-700 font-semibold">Date</th>
                                <?php elseif ($report_type === 'monthly'): ?>
                                    <th class="py-3 px-6 text-left text-gray-700 font-semibold">Month</th>
                                <?php elseif ($report_type === 'location'): ?>
                                    <th class="py-3 px-6 text-left text-gray-700 font-semibold">Location</th>
                                <?php endif; ?>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Bookings</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Revenue</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Avg/Booking</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">% of Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($report_data)): ?>
                                <tr><td colspan="6" class="py-8 text-center text-gray-500"><i class="fas fa-chart-bar text-4xl opacity-20 mb-2 block"></i>No report data found for selected filters</td></tr>
                            <?php else: ?>
                                <?php foreach ($report_data as $row): ?>
                                <tr class="hover:bg-gray-50">
                                    <?php if ($report_type === 'daily'): ?>
                                        <td class="py-4 px-6 font-medium"><?= date('d M Y', strtotime($row['date'])) ?></td>
                                    <?php elseif ($report_type === 'monthly'): ?>
                                        <td class="py-4 px-6 font-medium"><?= $row['month'] ?></td>
                                    <?php elseif ($report_type === 'location'): ?>
                                        <td class="py-4 px-6">
                                            <span class="px-3 py-1 rounded-full text-sm <?= $row['location'] === 'samakhusi' ? 'bg-blue-100 text-blue-800' : 'bg-purple-100 text-purple-800' ?>">
                                                <?= ucfirst($row['location']) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
                                    <td class="py-4 px-6"><?= $row['bookings'] ?></td>
                                    <td class="py-4 px-6 font-bold text-green-600">₹<?= number_format($row['revenue'], 2) ?></td>
                                    <td class="py-4 px-6">₹<?= number_format($row['revenue'] / max(1, $row['bookings']), 2) ?></td>
                                    <td class="py-4 px-6">
                                        <div class="flex items-center">
                                            <div class="w-full bg-gray-200 rounded-full h-2">
                                                <div class="bg-blue-500 h-2 rounded-full" style="width: <?= $total_revenue > 0 ? ($row['revenue']/$total_revenue)*100 : 0 ?>%"></div>
                                            </div>
                                            <span class="ml-2 text-sm text-gray-600"><?= $total_revenue > 0 ? round(($row['revenue']/$total_revenue)*100, 1) : 0 ?>%</span>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($report_data)): ?>
                        <tfoot class="bg-gray-50">
                            <tr>
                                <td class="py-4 px-6 font-bold">Total</td>
                                <td class="py-4 px-6 font-bold"><?= $total_bookings ?></td>
                                <td class="py-4 px-6 font-bold text-green-600">₹<?= number_format($total_revenue, 2) ?></td>
                                <td class="py-4 px-6 font-bold">₹<?= $total_bookings > 0 ? number_format($total_revenue/$total_bookings, 2) : '0.00' ?></td>
                                <td class="py-4 px-6 font-bold">100%</td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Initialize Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: '<?= $report_type === 'location' ? 'doughnut' : 'bar' ?>',
            data: {
                labels: <?= json_encode($chart_labels) ?>,
                datasets: [{
                    label: 'Revenue (₹)',
                    data: <?= json_encode($chart_values) ?>,
                    backgroundColor: [
                        'rgba(59, 130, 246, 0.7)',
                        'rgba(16, 185, 129, 0.7)',
                        'rgba(245, 158, 11, 0.7)',
                        'rgba(239, 68, 68, 0.7)',
                        'rgba(139, 92, 246, 0.7)',
                        'rgba(14, 165, 233, 0.7)',
                        'rgba(236, 72, 153, 0.7)'
                    ],
                    borderColor: [
                        'rgb(59, 130, 246)',
                        'rgb(16, 185, 129)',
                        'rgb(245, 158, 11)',
                        'rgb(239, 68, 68)',
                        'rgb(139, 92, 246)',
                        'rgb(14, 165, 233)',
                        'rgb(236, 72, 153)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Revenue: ₹' + context.parsed.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        // Initialize Booking Chart (pie chart for booking status)
        const bookingCtx = document.getElementById('bookingChart').getContext('2d');
        const bookingChart = new Chart(bookingCtx, {
            type: 'pie',
            data: {
                labels: ['Active', 'Completed', 'Cancelled'],
                datasets: [{
                    data: [<?= $booking_stats['active_bookings'] ?? 0 ?>, <?= $booking_stats['completed_bookings'] ?? 0 ?>, <?= $booking_stats['cancelled_bookings'] ?? 0 ?>],
                    backgroundColor: [
                        'rgba(16, 185, 129, 0.7)',
                        'rgba(59, 130, 246, 0.7)',
                        'rgba(239, 68, 68, 0.7)'
                    ],
                    borderColor: [
                        'rgb(16, 185, 129)',
                        'rgb(59, 130, 246)',
                        'rgb(239, 68, 68)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });

        function exportReport() {
            // You can implement CSV/PDF export here
            alert('Export feature would generate a CSV/PDF report for the current data');
            
            // Example: Generate CSV
            // const csvContent = "data:text/csv;charset=utf-8,";
            // const encodedUri = encodeURI(csvContent);
            // window.open(encodedUri);
        }
    </script>
</body>
</html>