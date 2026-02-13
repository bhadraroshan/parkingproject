<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$message = '';

// Handle actions
if (isset($_GET['action'])) {
    $user_id = intval($_GET['id'] ?? 0);
    $action = $_GET['action'];

    if ($user_id > 0) {
        if ($action === 'delete') {
            // Check if user has bookings
            $check = mysqli_prepare($conn, "SELECT COUNT(*) as cnt FROM bookings WHERE user_id = ?");
            mysqli_stmt_bind_param($check, 'i', $user_id);
            mysqli_stmt_execute($check);
            $res = mysqli_stmt_get_result($check);
            $row = mysqli_fetch_assoc($res);
            if ($row['cnt'] > 0) {
                $message = "❌ Cannot delete user with active bookings";
            } else {
                $del = mysqli_prepare($conn, "DELETE FROM users WHERE id = ? AND role != 'admin'");
                mysqli_stmt_bind_param($del, 'i', $user_id);
                if (mysqli_stmt_execute($del) && mysqli_affected_rows($conn) > 0) {
                    $message = "✅ User deleted successfully!";
                } else {
                    $message = "❌ Cannot delete admin user";
                }
            }
        } elseif ($action === 'toggle_verification') {
            $upd = mysqli_prepare($conn, "UPDATE users SET is_verified = NOT is_verified WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'i', $user_id);
            if (mysqli_stmt_execute($upd)) {
                $message = "✅ User verification status updated!";
            } else {
                $message = "❌ Error updating verification";
            }
        }
    }
}

// Filters
$role_filter = $_GET['role'] ?? 'all';
$verification_filter = $_GET['verified'] ?? 'all';

$query = "SELECT * FROM users WHERE 1=1";
$types = "";
$params = [];
if ($role_filter !== 'all') {
    $query .= " AND role = ?";
    $types .= "s";
    $params[] = $role_filter;
}
if ($verification_filter !== 'all') {
    $query .= " AND is_verified = ?";
    $types .= "i";
    $params[] = ($verification_filter === 'yes') ? 1 : 0;
}
$query .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$users = [];
while ($row = mysqli_fetch_assoc($result)) {
    $users[] = $row;
}

// User stats
$stats_query = "SELECT COUNT(*) as total_users,
                       SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_users,
                       SUM(CASE WHEN role = 'user' THEN 1 ELSE 0 END) as regular_users,
                       SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_users,
                       SUM(CASE WHEN is_verified = 0 THEN 1 ELSE 0 END) as unverified_users
                FROM users";
$stats_res = mysqli_query($conn, $stats_query);
$user_stats = mysqli_fetch_assoc($stats_res);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - Smart Parking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar { background: linear-gradient(180deg, #1f2937 0%, #111827 100%); min-height: 100vh; }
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
                    <li><a href="users.php" class="flex items-center space-x-3 p-3 bg-blue-600 rounded-lg"><i class="fas fa-users"></i><span class="font-medium">Users</span></a></li>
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
                    <h1 class="text-3xl font-bold text-gray-800">User Management</h1>
                    <p class="text-gray-600">Manage all registered users of the system</p>
                </div>
                <div class="flex space-x-4">
                    <!-- Filters -->
                    <form method="GET" class="flex space-x-4">
                        <select name="role" onchange="this.form.submit()" class="border rounded-lg px-4 py-2">
                            <option value="all" <?= $role_filter === 'all' ? 'selected' : '' ?>>All Roles</option>
                            <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="user" <?= $role_filter === 'user' ? 'selected' : '' ?>>Regular Users</option>
                        </select>
                        <select name="verified" onchange="this.form.submit()" class="border rounded-lg px-4 py-2">
                            <option value="all" <?= $verification_filter === 'all' ? 'selected' : '' ?>>All Verification</option>
                            <option value="yes" <?= $verification_filter === 'yes' ? 'selected' : '' ?>>Verified Only</option>
                            <option value="no" <?= $verification_filter === 'no' ? 'selected' : '' ?>>Unverified Only</option>
                        </select>
                        <button type="button" onclick="window.location.href='users.php'" class="border border-gray-300 px-4 py-2 rounded-lg hover:bg-gray-50">
                            Clear Filters
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            
            <!-- User Statistics -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-6 mb-8">
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Total Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $user_stats['total_users'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-users text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Admin Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $user_stats['admin_users'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-user-shield text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Regular Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $user_stats['regular_users'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-green-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Verified Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $user_stats['verified_users'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-purple-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-check-circle text-purple-600 text-xl"></i>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-xl shadow-lg">
                    <div class="flex justify-between items-center">
                        <div>
                            <p class="text-gray-500 text-sm">Unverified Users</p>
                            <h3 class="text-2xl font-bold text-gray-800 mt-1"><?= $user_stats['unverified_users'] ?></h3>
                        </div>
                        <div class="w-12 h-12 bg-yellow-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-clock text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Users Table -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="p-6 border-b">
                    <h2 class="text-xl font-bold text-gray-800">All Users (<?= count($users) ?>)</h2>
                    <p class="text-gray-600">Showing <?= $role_filter !== 'all' ? $role_filter . ' ' : '' ?>users<?= $verification_filter !== 'all' ? ' (' . $verification_filter . ' verified)' : '' ?></p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">User ID</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Name & Email</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Phone & Vehicle</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Registration Date</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Role</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Verification</th>
                                <th class="py-3 px-6 text-left text-gray-700 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($users)): ?>
                                <tr><td colspan="7" class="py-8 text-center text-gray-500"><i class="fas fa-users text-4xl opacity-20 mb-2 block"></i>No users found</td></tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="py-4 px-6 font-mono text-sm text-gray-500">#<?= str_pad($user['id'], 6, '0', STR_PAD_LEFT) ?></td>
                                    <td class="py-4 px-6">
                                        <div class="font-medium text-gray-800"><?= htmlspecialchars($user['name']) ?></div>
                                        <div class="text-sm text-gray-500"><?= $user['email'] ?></div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="text-sm"><?= $user['phone'] ?: 'N/A' ?></div>
                                        <div class="text-xs text-gray-500">
                                            <?= $user['vehicle_number'] ?: 'No vehicle' ?>
                                            <?php if ($user['vehicle_type']): ?> (<?= $user['vehicle_type'] ?>)<?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="text-sm"><?= date('d M Y', strtotime($user['created_at'])) ?></div>
                                        <div class="text-xs text-gray-500">
                                            <?= date('h:i A', strtotime($user['created_at'])) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="px-3 py-1 rounded-full text-xs font-medium <?= $user['role'] === 'admin' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' ?>">
                                            <?= ucfirst($user['role']) ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <?php if ($user['is_verified']): ?>
                                            <span class="px-3 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="fas fa-check-circle mr-1"></i> Verified
                                            </span>
                                        <?php else: ?>
                                            <span class="px-3 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                <i class="fas fa-clock mr-1"></i> Unverified
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-6">
                                        <div class="flex space-x-2">
                                            <?php if ($user['role'] !== 'admin'): ?>
                                                <button onclick="toggleVerification(<?= $user['id'] ?>, <?= $user['is_verified'] ?>)" 
                                                        class="text-<?= $user['is_verified'] ? 'yellow' : 'green' ?>-600 hover:text-<?= $user['is_verified'] ? 'yellow' : 'green' ?>-800"
                                                        title="<?= $user['is_verified'] ? 'Mark as Unverified' : 'Mark as Verified' ?>">
                                                    <i class="fas <?= $user['is_verified'] ? 'fa-clock' : 'fa-check-circle' ?>"></i>
                                                </button>
                                                <button onclick="deleteUser(<?= $user['id'] ?>, '<?= htmlspecialchars($user['name']) ?>')" 
                                                        class="text-red-600 hover:text-red-800" title="Delete User">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                            <button onclick="viewUser(<?= $user['id'] ?>)" class="text-blue-600 hover:text-blue-800" title="View Details">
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
        function toggleVerification(userId, isVerified) {
            if (confirm(`Mark user as ${isVerified ? 'unverified' : 'verified'}?`)) {
                window.location.href = `?action=toggle_verification&id=${userId}&role=<?= $role_filter ?>&verified=<?= $verification_filter ?>`;
            }
        }
        
        function deleteUser(userId, userName) {
            if (confirm(`Delete user "${userName}"? This action cannot be undone.`)) {
                window.location.href = `?action=delete&id=${userId}&role=<?= $role_filter ?>&verified=<?= $verification_filter ?>`;
            }
        }
        
        function viewUser(userId) {
            // You can implement a modal view here
            alert(`View user #${userId} details - This feature can be implemented with a modal`);
        }
    </script>
</body>
</html>