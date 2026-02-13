<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';
$error = '';

// Handle Add Slot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_slot'])) {
    $slot_number = trim($_POST['slot_number'] ?? '');
    $floor = intval($_POST['floor'] ?? 0);
    $zone = trim($_POST['zone'] ?? 'A');
    $location = $_POST['location'] ?? 'samakhusi';
    $slot_type = $_POST['slot_type'] ?? 'Standard';
    $hourly_rate = floatval($_POST['hourly_rate'] ?? 50.00);

    if (empty($slot_number) || $hourly_rate <= 0) {
        $error = 'Please fill all fields correctly';
    } else {
        // Check duplicate
        $check = mysqli_prepare($conn, "SELECT id FROM parking_slots WHERE slot_number = ?");
        mysqli_stmt_bind_param($check, 's', $slot_number);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) {
            $error = 'Slot number already exists';
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO parking_slots (slot_number, floor, zone, location, slot_type, hourly_rate, status) VALUES (?, ?, ?, ?, ?, ?, 'Available')");
            mysqli_stmt_bind_param($stmt, 'sisssd', $slot_number, $floor, $zone, $location, $slot_type, $hourly_rate);
            if (mysqli_stmt_execute($stmt)) {
                $message = "✅ Parking slot added successfully!";
            } else {
                $error = 'Error: ' . mysqli_error($conn);
            }
        }
    }
}

// Handle Delete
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

// Handle Toggle Status
if (isset($_GET['toggle_status'])) {
    $slot_id = intval($_GET['toggle_status']);
    $current_status = $_GET['current_status'] ?? '';
    if ($slot_id > 0 && in_array($current_status, ['Available', 'Occupied'])) {
        $new_status = $current_status === 'Available' ? 'Occupied' : 'Available';
        $stmt = mysqli_prepare($conn, "UPDATE parking_slots SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $new_status, $slot_id);
        if (mysqli_stmt_execute($stmt)) {
            $message = "✅ Slot status updated to $new_status";
        } else {
            $error = 'Error updating status';
        }
    }
}

// Filters
$location_filter = $_GET['location'] ?? 'all';
$status_filter = $_GET['status'] ?? 'all';

$query = "SELECT * FROM parking_slots WHERE 1=1";
$types = "";
$params = [];
if ($location_filter !== 'all') {
    $query .= " AND location = ?";
    $types .= "s";
    $params[] = $location_filter;
}
if ($status_filter !== 'all') {
    $query .= " AND status = ?";
    $types .= "s";
    $params[] = $status_filter;
}
$query .= " ORDER BY location, floor, zone, slot_number";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$slots = [];
while ($row = mysqli_fetch_assoc($result)) {
    $slots[] = $row;
}

// Location stats
$location_stats = [];
$stats_res = mysqli_query($conn, "SELECT location, COUNT(*) as total,
                                          SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) as available,
                                          SUM(CASE WHEN status = 'Occupied' THEN 1 ELSE 0 END) as occupied
                                   FROM parking_slots GROUP BY location");
if ($stats_res) {
    while ($row = mysqli_fetch_assoc($stats_res)) {
        $location_stats[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parking Slots - Smart Parking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); min-height: 100vh; }
        .stat-card { transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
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
                    <li><a href="parking_slots.php" class="flex items-center space-x-3 p-3 bg-blue-600 rounded-lg"><i class="fas fa-car"></i><span class="font-medium">Parking Slots</span></a></li>
                    <li><a href="bookings.php" class="flex items-center space-x-3 p-3 hover:bg-gray-800 rounded-lg"><i class="fas fa-receipt"></i><span>Bookings</span></a></li>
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
                    <h1 class="text-3xl font-bold text-gray-800">Parking Slots Management</h1>
                    <p class="text-gray-600">Manage all parking slots across both locations</p>
                </div>
                <div class="flex space-x-4">
                    <!-- Filters -->
                    <select onchange="window.location.href='?location='+this.value+'&status=<?= $status_filter ?>'" class="border rounded-lg px-4 py-2">
                        <option value="all" <?= $location_filter === 'all' ? 'selected' : '' ?>>All Locations</option>
                        <option value="samakhusi" <?= $location_filter === 'samakhusi' ? 'selected' : '' ?>>Samakhusi</option>
                        <option value="budhanikantha" <?= $location_filter === 'budhanikantha' ? 'selected' : '' ?>>Budhanikantha</option>
                    </select>
                    <select onchange="window.location.href='?location=<?= $location_filter ?>&status='+this.value" class="border rounded-lg px-4 py-2">
                        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                        <option value="Available" <?= $status_filter === 'Available' ? 'selected' : '' ?>>Available</option>
                        <option value="Occupied" <?= $status_filter === 'Occupied' ? 'selected' : '' ?>>Occupied</option>
                    </select>
                    <button onclick="document.getElementById('addSlotModal').classList.remove('hidden')" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">
                        <i class="fas fa-plus mr-2"></i>Add New Slot
                    </button>
                </div>
            </div>
            
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <!-- Location Stats -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <?php foreach ($location_stats as $stat): ?>
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-xl font-bold text-gray-800"><?= ucfirst($stat['location']) ?> Location</h3>
                            <p class="text-gray-600">Slot Distribution</p>
                        </div>
                        <span class="text-3xl font-bold"><?= $stat['total'] ?></span>
                    </div>
                    <div class="mt-4 space-y-2">
                        <div class="flex justify-between">
                            <span class="text-green-600">Available</span>
                            <span class="font-bold"><?= $stat['available'] ?></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-green-500 h-2 rounded-full" style="width: <?= $stat['total'] > 0 ? ($stat['available']/$stat['total'])*100 : 0 ?>%"></div>
                        </div>
                        <div class="flex justify-between mt-2">
                            <span class="text-red-600">Occupied</span>
                            <span class="font-bold"><?= $stat['occupied'] ?></span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-red-500 h-2 rounded-full" style="width: <?= $stat['total'] > 0 ? ($stat['occupied']/$stat['total'])*100 : 0 ?>%"></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Parking Slots Table -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="p-6 border-b">
                    <h2 class="text-xl font-bold text-gray-800">All Parking Slots (<?= count($slots) ?>)</h2>
                    <p class="text-gray-600">Showing <?= $location_filter !== 'all' ? ucfirst($location_filter) . ' ' : '' ?><?= $status_filter !== 'all' ? $status_filter . ' ' : '' ?>slots</p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Slot No.</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Location</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Floor</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Zone</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Type</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Rate/Hour</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Status</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($slots)): ?>
                                <tr><td colspan="8" class="py-8 text-center text-gray-500"><i class="fas fa-parking text-4xl opacity-20 mb-2 block"></i>No parking slots found</td></tr>
                            <?php else: ?>
                                <?php foreach ($slots as $slot): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="py-4 px-6">
                                        <div class="font-bold text-gray-800"><?= $slot['slot_number'] ?></div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="px-3 py-1 rounded-full text-xs font-medium <?= $slot['location'] === 'samakhusi' ? 'bg-blue-100 text-blue-800' : 'bg-purple-100 text-purple-800' ?>">
                                            <?= ucfirst($slot['location']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6">Floor <?= $slot['floor'] ?></td>
                                    <td class="py-4 px-6">Zone <?= $slot['zone'] ?></td>
                                    <td class="py-4 px-6">
                                        <span class="px-3 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                            <?= $slot['slot_type'] ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6 font-bold text-green-600">₹<?= number_format($slot['hourly_rate'], 2) ?></td>
                                    <td class="py-4 px-6">
                                        <button onclick="toggleStatus(<?= $slot['id'] ?>, '<?= $slot['status'] ?>')" 
                                                class="px-3 py-1 rounded-full text-xs font-medium <?= $slot['status'] === 'Available' ? 'bg-green-100 text-green-800 hover:bg-green-200' : 'bg-red-100 text-red-800 hover:bg-red-200' ?>">
                                            <?= $slot['status'] ?>
                                        </button>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="flex space-x-2">
                                            <button onclick="editSlot(<?= $slot['id'] ?>)" class="text-blue-600 hover:text-blue-800">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button onclick="deleteSlot(<?= $slot['id'] ?>, '<?= $slot['slot_number'] ?>')" class="text-red-600 hover:text-red-800">
                                                <i class="fas fa-trash"></i>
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

    <!-- Add Slot Modal -->
    <div id="addSlotModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">Add New Parking Slot</h3>
                <button onclick="document.getElementById('addSlotModal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Slot Number *</label>
                        <input type="text" name="slot_number" required class="w-full border rounded-lg px-4 py-2" placeholder="e.g., GF-01">
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Floor</label>
                            <select name="floor" class="w-full border rounded-lg px-4 py-2">
                                <option value="0">Ground Floor</option>
                                <option value="1">First Floor</option>
                                <option value="2">Second Floor</option>
                                <option value="3">Third Floor</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Zone</label>
                            <select name="zone" class="w-full border rounded-lg px-4 py-2">
                                <option value="A">Zone A</option>
                                <option value="B">Zone B</option>
                                <option value="C">Zone C</option>
                                <option value="D">Zone D</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                            <select name="location" class="w-full border rounded-lg px-4 py-2">
                                <option value="samakhusi">Samakhusi</option>
                                <option value="budhanikantha">Budhanikantha</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Slot Type</label>
                            <select name="slot_type" class="w-full border rounded-lg px-4 py-2">
                                <option value="Standard">Standard</option>
                                <option value="Premium">Premium</option>
                                <option value="Handicap">Handicap</option>
                                <option value="EV">EV Charging</option>
                            </select>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Hourly Rate (₹) *</label>
                        <input type="number" name="hourly_rate" step="0.01" min="10" value="50.00" required class="w-full border rounded-lg px-4 py-2">
                    </div>
                </div>
                
                <div class="mt-6 flex space-x-3">
                    <button type="submit" name="add_slot" class="flex-1 bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700">
                        Add Slot
                    </button>
                    <button type="button" onclick="document.getElementById('addSlotModal').classList.add('hidden')" class="flex-1 border border-gray-300 py-2 rounded-lg hover:bg-gray-50">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function toggleStatus(slotId, currentStatus) {
            if (confirm(`Change slot status to ${currentStatus === 'Available' ? 'Occupied' : 'Available'}?`)) {
                window.location.href = `?toggle_status=${slotId}&current_status=${currentStatus}&location=<?= $location_filter ?>&status=<?= $status_filter ?>`;
            }
        }
        
        function deleteSlot(slotId, slotNumber) {
            if (confirm(`Delete slot ${slotNumber}? This action cannot be undone.`)) {
                window.location.href = `?delete=${slotId}&location=<?= $location_filter ?>&status=<?= $status_filter ?>`;
            }
        }
        
        function editSlot(slotId) {
            // You can implement edit functionality here
            alert(`Edit slot ${slotId} - This feature can be implemented with a modal form`);
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('addSlotModal');
            if (event.target == modal) {
                modal.classList.add('hidden');
            }
        }
    </script>
</body>
</html>
