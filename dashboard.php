<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Get statistics using MySQLi
$total_slots = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) as count FROM parking_slots");
if ($res) $total_slots = mysqli_fetch_assoc($res)['count'];

$available_slots = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) as count FROM parking_slots WHERE status = 'Available'");
if ($res) $available_slots = mysqli_fetch_assoc($res)['count'];

$occupied_slots = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) as count FROM parking_slots WHERE status = 'Occupied'");
if ($res) $occupied_slots = mysqli_fetch_assoc($res)['count'];

$total_bookings = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) as count FROM bookings");
if ($res) $total_bookings = mysqli_fetch_assoc($res)['count'];

$today_revenue = 0;
$res = mysqli_query($conn, "SELECT COALESCE(SUM(total_amount), 0) as revenue FROM bookings WHERE DATE(booking_date) = CURDATE()");
if ($res) $today_revenue = mysqli_fetch_assoc($res)['revenue'];

$active_bookings = 0;
$res = mysqli_query($conn, "SELECT COUNT(*) as count FROM bookings WHERE status = 'Active'");
if ($res) $active_bookings = mysqli_fetch_assoc($res)['count'];

// Monthly revenue for chart (last 7 months)
$monthly_revenue_data = [];
$res = mysqli_query($conn, "SELECT DATE_FORMAT(booking_date, '%b') as month, COALESCE(SUM(total_amount), 0) as revenue
                             FROM bookings 
                             WHERE booking_date >= DATE_SUB(NOW(), INTERVAL 7 MONTH)
                             GROUP BY YEAR(booking_date), MONTH(booking_date), DATE_FORMAT(booking_date, '%b')
                             ORDER BY YEAR(booking_date), MONTH(booking_date)");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $monthly_revenue_data[] = $row;
    }
}

// Recent bookings
$recent_bookings = [];
$res = mysqli_query($conn, "SELECT b.*, u.name as user_name, p.slot_number
                             FROM bookings b
                             JOIN users u ON b.user_id = u.id
                             JOIN parking_slots p ON b.slot_id = p.id
                             ORDER BY b.created_at DESC
                             LIMIT 5");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $recent_bookings[] = $row;
    }
}

// Prepare chart data
$chart_months = [];
$chart_revenues = [];
foreach ($monthly_revenue_data as $data) {
    $chart_months[] = $data['month'];
    $chart_revenues[] = floatval($data['revenue']);
}
if (empty($chart_months)) {
    $chart_months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul'];
    $chart_revenues = [45000, 52000, 48000, 61000, 55000, 72000, 68000];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Smart Parking</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #3b82f6;
            --secondary: #10b981;
            --accent: #f59e0b;
            --danger: #ef4444;
            --dark: #1f2937;
            --light: #f9fafb;
        }
        
        .sidebar {
            background: linear-gradient(180deg, var(--dark) 0%, #111827 100%);
            min-height: 100vh;
        }
        
        .stat-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .progress-bar {
            transition: width 1s ease-in-out;
        }
        
        .chart-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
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
                    <li>
                        <a href="dashboard.php" class="flex items-center space-x-3 p-3 bg-blue-600 rounded-lg">
                            <i class="fas fa-tachometer-alt"></i>
                            <span class="font-medium">Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="parking_slots.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg transition">
                            <i class="fas fa-car"></i>
                            <span>Parking Slots</span>
                        </a>
                    </li>
                    <li>
                        <a href="bookings.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg transition">
                            <i class="fas fa-receipt"></i>
                            <span>Bookings</span>
                        </a>
                    </li>
                    <li>
                        <a href="users.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg transition">
                            <i class="fas fa-users"></i>
                            <span>Users</span>
                        </a>
                    </li>
                    <li>
                        <a href="reports.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg transition">
                            <i class="fas fa-chart-bar"></i>
                            <span>Reports</span>
                        </a>
                    </li>
                </ul>
            </nav>
            
            <div class="mt-20">
                <div class="bg-gray-800 p-4 rounded-lg">
                    <div class="flex items-center space-x-3 mb-3">
                        <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-white"></i>
                        </div>
                        <div>
                            <p class="font-medium"><?= htmlspecialchars($_SESSION['user_name']) ?></p>
                            <p class="text-sm text-gray-400">Administrator</p>
                        </div>
                    </div>
                    <a href="logout.php" class="block text-center py-2 bg-gray-700 hover:bg-gray-600 rounded-lg transition">
                        <i class="fas fa-sign-out-alt mr-2"></i>Logout
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="flex-1 p-8">
            <!-- Header -->
            <div class="flex justify-between items-center mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800">Dashboard</h1>
                    <p class="text-gray-600">Welcome back! Here's what's happening with your parking system.</p>
                </div>
                <div class="relative">
                    <input type="text" placeholder="Search" class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Total Slots -->
                <div class="stat-card bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="text-gray-500 text-sm font-medium">Total Slots</p>
                            <h3 class="text-3xl font-bold text-gray-800 mt-2"><?= $total_slots ?></h3>
                            <div class="flex items-center mt-2">
                                <span class="text-green-500 text-sm">
                                    <i class="fas fa-arrow-up mr-1"></i>2% from last month
                                </span>
                            </div>
                        </div>
                        <div class="w-14 h-14 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-parking text-blue-600 text-2xl"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Available Slots -->
                <div class="stat-card bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="text-gray-500 text-sm font-medium">Available Slots</p>
                            <h3 class="text-3xl font-bold text-gray-800 mt-2"><?= $available_slots ?></h3>
                            <div class="w-full bg-gray-200 rounded-full h-2 mt-3">
                                <div class="bg-green-500 h-2 rounded-full progress-bar" 
                                     style="width: <?= $total_slots > 0 ? ($available_slots/$total_slots)*100 : 0 ?>%"></div>
                            </div>
                        </div>
                        <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Occupied Slots -->
                <div class="stat-card bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="text-gray-500 text-sm font-medium">Occupied Slots</p>
                            <h3 class="text-3xl font-bold text-gray-800 mt-2"><?= $occupied_slots ?></h3>
                            <div class="w-full bg-gray-200 rounded-full h-2 mt-3">
                                <div class="bg-red-500 h-2 rounded-full progress-bar" 
                                     style="width: <?= $total_slots > 0 ? ($occupied_slots/$total_slots)*100 : 0 ?>%"></div>
                            </div>
                        </div>
                        <div class="w-14 h-14 bg-red-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-times-circle text-red-600 text-2xl"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Total Bookings -->
                <div class="stat-card bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-start">
                        <div>
                            <p class="text-gray-500 text-sm font-medium">Total Bookings</p>
                            <h3 class="text-3xl font-bold text-gray-800 mt-2"><?= $total_bookings ?></h3>
                            <div class="mt-4">
                                <a href="bookings.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                    More info <i class="fas fa-arrow-right ml-1"></i>
                                </a>
                            </div>
                        </div>
                        <div class="w-14 h-14 bg-purple-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-calendar-alt text-purple-600 text-2xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Charts and Info Cards -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
                <!-- Monthly Revenue Chart -->
                <div class="lg:col-span-2 chart-container p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">Monthly Revenue</h2>
                        <div class="flex space-x-2">
                            <button class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition">
                                This Month
                            </button>
                            <button class="px-4 py-2 text-sm border border-gray-300 rounded-lg hover:bg-gray-50 transition">
                                Last Month
                            </button>
                        </div>
                    </div>
                    <div class="h-80">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
                
                <!-- Info Cards -->
                <div class="space-y-6">
                    <!-- Today's Revenue -->
                    <div class="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-6 rounded-xl shadow-lg">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-blue-100 text-sm font-medium">Today's Revenue</p>
                                <h3 class="text-3xl font-bold mt-2">₹<?= number_format($today_revenue, 2) ?></h3>
                                <div class="flex items-center mt-4">
                                    <span class="text-green-300 text-sm">
                                        <i class="fas fa-arrow-up mr-1"></i>70% increase in 30 days
                                    </span>
                                </div>
                            </div>
                            <div class="w-14 h-14 bg-white/20 rounded-full flex items-center justify-center">
                                <i class="fas fa-rupee-sign text-2xl"></i>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Active Bookings -->
                    <div class="bg-gradient-to-r from-green-500 to-green-600 text-white p-6 rounded-xl shadow-lg">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-green-100 text-sm font-medium">Active Bookings</p>
                                <h3 class="text-3xl font-bold mt-2"><?= $active_bookings ?></h3>
                                <div class="w-full bg-white/20 rounded-full h-2 mt-4">
                                    <div class="bg-white h-2 rounded-full progress-bar" 
                                         style="width: <?= $total_bookings > 0 ? ($active_bookings/$total_bookings)*100 : 0 ?>%"></div>
                                </div>
                                <p class="text-green-200 text-sm mt-2">
                                    <?= $total_bookings > 0 ? round(($active_bookings/$total_bookings)*100) : 0 ?>% of total bookings
                                </p>
                            </div>
                            <div class="w-14 h-14 bg-white/20 rounded-full flex items-center justify-center">
                                <i class="fas fa-car text-2xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Recent Bookings -->
            <div class="bg-white rounded-xl shadow-lg p-6">
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-xl font-bold text-gray-800">Recent Bookings</h2>
                    <a href="bookings.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                        View all <i class="fas fa-arrow-right ml-1"></i>
                    </a>
                </div>
                
                <div class="space-y-4">
                    <?php if (empty($recent_bookings)): ?>
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-receipt text-4xl mb-3 opacity-20"></i>
                            <p>No recent bookings found</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recent_bookings as $booking): ?>
                        <div class="flex items-center justify-between p-4 hover:bg-gray-50 rounded-lg transition">
                            <div class="flex items-center space-x-4">
                                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-user text-blue-600"></i>
                                </div>
                                <div>
                                    <p class="font-medium text-gray-800"><?= htmlspecialchars($booking['user_name']) ?></p>
                                    <p class="text-sm text-gray-500">
                                        Slot <?= $booking['slot_number'] ?> • <?= date('h:i A', strtotime($booking['start_time'])) ?>
                                    </p>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="font-bold text-gray-800">₹<?= number_format($booking['total_amount'], 2) ?></p>
                                <span class="text-xs px-2 py-1 rounded-full <?= $booking['status'] === 'Active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                    <?= $booking['status'] ?>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="mt-8 text-center text-gray-500 text-sm">
                <p>© 2026 Smart Parking System. All rights reserved.</p>
                <p class="mt-1">24/7 Parking Management Solution</p>
            </div>
        </div>
    </div>

    <script>
        // Initialize Revenue Chart
        const ctx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chart_months) ?>,
                datasets: [{
                    label: 'Revenue (₹)',
                    data: <?= json_encode($chart_revenues) ?>,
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
                    borderWidth: 1,
                    borderRadius: 6,
                    barPercentage: 0.6,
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
                        },
                        grid: {
                            display: true,
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Revenue: ₹' + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                }
            }
        });

        // Animate progress bars on page load
        document.addEventListener('DOMContentLoaded', function() {
            const progressBars = document.querySelectorAll('.progress-bar');
            progressBars.forEach(bar => {
                const width = bar.style.width;
                bar.style.width = '0';
                setTimeout(() => {
                    bar.style.width = width;
                }, 300);
            });
        });

        // Auto-refresh dashboard every 60 seconds
        setInterval(() => {
            // You can implement auto-refresh here
            // window.location.reload();
        }, 60000);
    </script>
</body>
</html>