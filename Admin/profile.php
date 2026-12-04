<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');

require_once '../Database/db_connection.php';
require_once __DIR__ . '/includes/station.php';

$database = new Database();
$db = $database->getConnect();
$userId = $_SESSION['id'];

// ===== QUICK ACTION LINKS (adjust the POS path to match your project) =====
$DASHBOARD_URL = '../Admin/dashboard.php';
$ORDERS_URL = '../Order/orders_list.php';
$POS_URL = '../Admin/admin_pos.php';

// Helper: check if column exists so it never crashes
function colExistsProfile($db, $table, $col) {
    try {
        $s = $db->prepare("SHOW COLUMNS FROM `$table` LIKE :c");
        $s->execute([':c' => $col]);
        return (bool)$s->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return false; }
}

$hasPhone = colExistsProfile($db, 'users', 'phone_number');
$hasPhone2 = colExistsProfile($db, 'users', 'phone');
$hasCreated = colExistsProfile($db, 'users', 'created_at');
$hasStatus = colExistsProfile($db, 'users', 'status');
$hasRole = colExistsProfile($db, 'users', 'role');

$phoneCol = $hasPhone ? 'phone_number' : ($hasPhone2 ? 'phone' : null);

// ===== Handle update profile =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    header('Content-Type: application/json; charset=utf-8');
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if ($name === '') {
        echo json_encode(['success' => false, 'message' => 'Name is required.']);
        exit;
    }

    try {
        $sets = ["name = :name"];
        $params = [':name' => $name, ':id' => $userId];
        if ($phoneCol) { $sets[] = "$phoneCol = :phone"; $params[':phone'] = $phone; }

        $sql = "UPDATE users SET " . implode(', ', $sets) . " WHERE user_id = :id";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        echo json_encode(['success' => true, 'message' => 'Profile updated successfully.']);
    } catch (Exception $e) {
        error_log('Admin profile update: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Failed to update profile.']);
    }
    exit;
}

// ===== Handle change password (SHA-256, same as signup/login/reset) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    header('Content-Type: application/json; charset=utf-8');
    $old = $_POST['old_password'] ?? '';
    $new = $_POST['new_password'] ?? '';

    if ($old === '' || $new === '') {
        echo json_encode(['success' => false, 'message' => 'Please fill in all password fields.']);
        exit;
    }
    if (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new)
        || !preg_match('/[0-9]/', $new) || !preg_match('/[^A-Za-z0-9]/', $new)) {
        echo json_encode(['success' => false, 'message' => 'Password does not meet all requirements.']);
        exit;
    }

    try {
        $stmt = $db->prepare("SELECT password_hash FROM users WHERE user_id = :id LIMIT 1");
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'User not found.']);
            exit;
        }

        if (!hash_equals($row['password_hash'] ?? '', hash('sha256', $old))) {
            echo json_encode(['success' => false, 'message' => 'Incorrect old password']);
            exit;
        }

        $upd = $db->prepare("UPDATE users SET password_hash = :p WHERE user_id = :id");
        $upd->execute([':p' => hash('sha256', $new), ':id' => $userId]);
        echo json_encode(['success' => true, 'message' => 'Password changed successfully.']);
    } catch (Exception $e) {
        error_log('Admin change password: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Failed to change password.']);
    }
    exit;
}

// ===== Load admin profile =====
try {
    $cols = "user_id, name, email";
    if ($phoneCol) $cols .= ", $phoneCol AS phone";
    if ($hasRole) $cols .= ", role";
    if ($hasStatus) $cols .= ", status";
    if ($hasCreated) $cols .= ", created_at";

    $stmt = $db->prepare("SELECT $cols FROM users WHERE user_id = :id LIMIT 1");
    $stmt->execute([':id' => $userId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$admin) {
        header("Location: ../login.php");
        exit;
    }
} catch (Exception $e) {
    die("Error loading profile: " . $e->getMessage());
}

$adminName = $admin['name'] ?? 'Admin';
$adminEmail = $admin['email'] ?? '';
$adminPhone = $admin['phone'] ?? '';
$adminRole = $admin['role'] ?? 'admin';
$adminStatus = $admin['status'] ?? 'active';
$memberSince = !empty($admin['created_at']) ? date('F d, Y', strtotime($admin['created_at'])) : 'N/A';

// Provide safe station defaults if the station configuration does not define them.
$STATION_NAME = $STATION_NAME ?? 'RCH Water Station';
$STATION_ADDRESS = $STATION_ADDRESS ?? 'MP Casanova St, Tambo, Lipa City, Batangas';
$STATION_PLUS_CODE = $STATION_PLUS_CODE ?? 'W4XM+2HX';
$STATION_LANDMARK = $STATION_LANDMARK ?? 'Beside the First Holy Trinity Village';
$STATION_LAT = $STATION_LAT ?? 13.947893107073183;
$STATION_LNG = $STATION_LNG ?? 121.13389236718267;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>RCH Water - Admin Profile</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            overflow: hidden;
        }

        .custom-scroll::-webkit-scrollbar { width: 3px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        .requirement { display: flex; align-items: center; gap: 8px; font-size: 0.875rem; padding: 6px 0; }
        .requirement-icon {
            width: 20px; height: 20px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.75rem; color: white; transition: all 0.2s ease;
        }
        .requirement.unmet .requirement-icon { background-color: #ef4444; }
        .requirement.met .requirement-icon { background-color: #22c55e; }
        .requirement-text { transition: color 0.2s ease; }
        .requirement.unmet .requirement-text { color: #7f1d1d; }
        .requirement.met .requirement-text { color: #15803d; }

        .password-match-message { min-height: 24px; font-size: 0.875rem; font-weight: 500; margin-top: 8px; padding: 4px 0; }
        .match-success { color: #22c55e; }
        .match-error { color: #ef4444; }

        #stationMap { height: 400px; border-radius: 12px; z-index: 1; }

        .profile-gradient { background: linear-gradient(135deg, #57a1f0ff 0%, #273094ff 100%); }

        .info-card { transition: all 0.3s ease; }
        .info-card:hover { transform: translateY(-2px); box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1); }

        input[type="password"]::-ms-reveal,
        input[type="password"]::-ms-clear { display: none; }
    </style>
</head>

<body class="bg-gray-100">
    <div class="flex min-h-screen">
        <!-- Sidebar -->
        <script src="../Admin/includes/sidebar.js"></script>

        <!-- Main Content -->
        <main class="flex-1 ml-20 bg-gray-50">
            <?php
            $pageTitle = "Admin Profile";
            $pageSubtitle = "Manage your personal information, contact details, and station location";
            include '../Admin/includes/header.php';
            ?>

            <!-- PROFILE PAGE CONTENT (scroll container) -->
            <div class="overflow-y-auto p-8 max-w-7xl mx-auto h-[calc(100vh-120px)] custom-scroll">

                <!-- PROFILE VIEW -->
                <div id="profileView">
                    <!-- Profile Header Card -->
                    <div class="bg-white rounded-2xl shadow-lg overflow-hidden mb-8">
                        <div class="profile-gradient p-8 text-center">
                            <div class="flex justify-center mb-4">
                                <div class="w-32 h-32 bg-white rounded-full flex items-center justify-center shadow-xl">
                                    <i class="bi bi-person text-blue-600 text-7xl"></i>
                                </div>
                            </div>
                            <h2 class="text-3xl font-bold text-white mb-1"><?= htmlspecialchars($adminName) ?></h2>
                            <p class="text-blue-100 text-sm mb-3"><?= htmlspecialchars($adminEmail) ?></p>
                            <div class="flex gap-2 justify-center mb-6">
                                <span class="bg-white/20 text-white px-3 py-1 rounded-full text-xs font-semibold uppercase"><?= htmlspecialchars($adminRole) ?></span>
                                <span class="bg-green-400/90 text-white px-3 py-1 rounded-full text-xs font-semibold uppercase"><?= htmlspecialchars($adminStatus) ?></span>
                            </div>

                            <div class="flex gap-3 justify-center flex-wrap">
                                <button onclick="toggleEditProfile()"
                                    class="px-6 py-3 bg-white text-blue-600 rounded-lg font-semibold hover:bg-gray-50 transition flex items-center gap-2 shadow-md">
                                    <i class="bi bi-pencil"></i> Edit Profile
                                </button>

                                <button onclick="openPasswordModal()"
                                    class="px-6 py-3 bg-gray-800 text-white rounded-lg font-semibold hover:bg-gray-900 transition flex items-center gap-2 shadow-md">
                                    <i class="bi bi-key"></i> Change Password
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Profile Information Grid -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                        <!-- Personal Information -->
                        <div class="bg-white rounded-2xl shadow-sm p-6">
                            <h3 class="text-xl font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <i class="bi bi-person-badge text-blue-600"></i>
                                Personal Information
                            </h3>
                            <div class="space-y-4">
                                <div class="info-card bg-blue-50 rounded-lg p-4 border-l-4 border-blue-600">
                                    <p class="text-gray-600 text-xs font-semibold uppercase mb-1">Full Name</p>
                                    <p class="font-semibold text-gray-800 text-lg"><?= htmlspecialchars($adminName) ?></p>
                                </div>

                                <div class="info-card bg-green-50 rounded-lg p-4 border-l-4 border-green-600">
                                    <p class="text-gray-600 text-xs font-semibold uppercase mb-1">Phone Number</p>
                                    <p class="font-semibold text-gray-800 text-lg"><?= htmlspecialchars($adminPhone ?: 'Not set') ?></p>
                                </div>

                                <div class="info-card bg-purple-50 rounded-lg p-4 border-l-4 border-purple-600">
                                    <p class="text-gray-600 text-xs font-semibold uppercase mb-1">Email</p>
                                    <p class="font-semibold text-gray-800 text-lg"><?= htmlspecialchars($adminEmail) ?></p>
                                </div>
                            </div>
                        </div>

                        <!-- Address Information -->
                        <div class="bg-white rounded-2xl shadow-sm p-6">
                            <h3 class="text-xl font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <i class="bi bi-geo-alt text-red-600"></i>
                                Address Information
                            </h3>
                            <div class="info-card bg-orange-50 rounded-lg p-4 border-l-4 border-orange-600">
                                <p class="text-gray-600 text-xs font-semibold uppercase mb-2">Complete Address</p>
                                <p class="font-semibold text-gray-800 text-base leading-relaxed">
                                    <?= htmlspecialchars($STATION_ADDRESS) ?>
                                </p>
                                <p class="text-xs text-gray-500 mt-1">
                                    Plus Code: <?= htmlspecialchars($STATION_PLUS_CODE) ?>
                                </p>
                            </div>

                            <div class="space-y-4 mt-4">
                                <div class="info-card bg-gray-50 rounded-lg p-4 border-l-4 border-gray-400">
                                    <p class="text-gray-600 text-xs font-semibold uppercase mb-1">Member Since</p>
                                    <p class="font-semibold text-gray-800"><?= htmlspecialchars($memberSince) ?></p>
                                </div>
                            </div>
                        </div>
                    </div> <!-- closes the Profile Information Grid -->

                    <!-- Station Location Section -->
                    <div class="bg-white rounded-2xl shadow-sm p-6 mb-8">
                        <div class="flex justify-between items-center mb-4 flex-wrap gap-3">
                            <h3 class="text-xl font-bold text-gray-800 flex items-center gap-2">
                                <i class="bi bi-map text-indigo-600"></i>
                                Station Location
                            </h3>
                            <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($STATION_PLUS_CODE . ' Lipa City, Batangas') ?>"
                                target="_blank" rel="noopener"
                                class="px-4 py-2 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition flex items-center gap-2">
                                <i class="bi bi-box-arrow-up-right"></i> Open in Google Maps
                            </a>
                        </div>

                        <div class="info-card bg-indigo-50 rounded-lg p-4 border-l-4 border-indigo-600 mb-4">
                            <p class="text-gray-600 text-xs font-semibold uppercase mb-1"><?= htmlspecialchars($STATION_NAME) ?></p>
                            <p class="font-semibold text-gray-800 text-base"><?= htmlspecialchars($STATION_ADDRESS) ?></p>
                            <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($STATION_LANDMARK) ?></p>
                        </div>

                        <div id="stationMap" class="rounded-xl overflow-hidden"></div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="bg-white rounded-2xl shadow-sm p-6 mb-8">
                        <h3 class="text-xl font-bold text-gray-800 mb-4 flex items-center gap-2">
                            <i class="bi bi-lightning-charge text-yellow-500"></i>
                            Quick Actions
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <a href="<?= htmlspecialchars($DASHBOARD_URL) ?>"
                                class="info-card flex items-center gap-3 bg-blue-50 border-l-4 border-blue-600 rounded-lg p-4 text-blue-700 font-semibold hover:bg-blue-100">
                                <i class="bi bi-speedometer2 text-2xl"></i> Go to Dashboard
                            </a>
                            <a href="<?= htmlspecialchars($ORDERS_URL) ?>"
                                class="info-card flex items-center gap-3 bg-green-50 border-l-4 border-green-600 rounded-lg p-4 text-green-700 font-semibold hover:bg-green-100">
                                <i class="bi bi-list-check text-2xl"></i> View Orders
                            </a>
                            <a href="<?= htmlspecialchars($POS_URL) ?>"
                                class="info-card flex items-center gap-3 bg-purple-50 border-l-4 border-purple-600 rounded-lg p-4 text-purple-700 font-semibold hover:bg-purple-100">
                                <i class="bi bi-cash-register text-2xl"></i> Point of Sale
                            </a>
                        </div>
                    </div>
                </div> <!-- closes #profileView -->

                <!-- EDIT PROFILE VIEW -->
                <div id="editProfileView" class="hidden">
                    <div class="bg-white rounded-2xl shadow-lg p-8">
                        <div class="flex items-center gap-3 mb-6 pb-4 border-b">
                            <i class="bi bi-pencil-square text-blue-600 text-3xl"></i>
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800">Edit Profile</h2>
                                <p class="text-gray-600 text-sm">Update your personal information</p>
                            </div>
                        </div>

                        <form id="editProfileForm" class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Full Name <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" id="inputName" required
                                        value="<?= htmlspecialchars($adminName) ?>"
                                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition">
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Phone Number</label>
                                    <input type="text" id="inputPhone" placeholder="09XXXXXXXXX"
                                        value="<?= htmlspecialchars($adminPhone) ?>"
                                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition">
                                </div>
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">Email</label>
                                <input type="email" value="<?= htmlspecialchars($adminEmail) ?>" enabled
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition">
                            </div>

                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    <i class="bi bi-house-door"></i> Address
                                </label>
                                <input type="text" value="<?= htmlspecialchars($STATION_ADDRESS) ?>" disabled
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-gray-100">
                                <p class="text-xs text-gray-400 mt-1">Address is fixed to the station location.</p>
                            </div>

                            <div class="flex gap-4 pt-6">
                                <button type="button" onclick="toggleEditProfile()"
                                    class="flex-1 py-3 bg-gray-600 text-white rounded-lg font-semibold hover:bg-gray-700 transition">
                                    <i class="bi bi-x-circle"></i> Cancel
                                </button>

                                <button type="submit"
                                    class="flex-1 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition">
                                    <i class="bi bi-check-circle"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div> <!-- closes #editProfileView -->

            </div> <!-- closes scroll container -->

            <!-- CHANGE PASSWORD MODAL -->
            <div id="passwordModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
                <div class="bg-white w-full max-w-md rounded-2xl p-8 shadow-2xl max-h-[95vh] overflow-y-auto">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                            <i class="bi bi-shield-lock text-blue-600"></i> Change Password
                        </h3>
                        <button onclick="closePasswordModal()" class="text-gray-400 hover:text-gray-600 text-2xl">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    <form id="passwordForm" class="space-y-5">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">Old Password <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <input type="password" id="oldPassword" required placeholder="Enter your current password"
                                    class="w-full px-4 py-2.5 pr-12 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition">
                                <button type="button" onclick="togglePasswordVisibility('oldPassword')"
                                    class="absolute inset-y-0 right-3 flex items-center text-gray-500 hover:text-gray-700">
                                    <i class="bi bi-eye text-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">New Password <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <input type="password" id="newPassword" required placeholder="Enter new password"
                                    class="w-full px-4 py-2.5 pr-12 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                                    oninput="validatePasswordRequirements()">
                                <button type="button" onclick="togglePasswordVisibility('newPassword')"
                                    class="absolute inset-y-0 right-3 flex items-center text-gray-500 hover:text-gray-700">
                                    <i class="bi bi-eye text-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="bg-gray-50 rounded-lg p-4 space-y-2">
                            <div class="requirement unmet" id="req-length">
                                <div class="requirement-icon"><i class="bi bi-check"></i></div>
                                <span class="requirement-text">Min. 8 characters</span>
                            </div>
                            <div class="requirement unmet" id="req-uppercase">
                                <div class="requirement-icon"><i class="bi bi-check"></i></div>
                                <span class="requirement-text">Uppercase letter (A-Z)</span>
                            </div>
                            <div class="requirement unmet" id="req-lowercase">
                                <div class="requirement-icon"><i class="bi bi-check"></i></div>
                                <span class="requirement-text">Lowercase letter (a-z)</span>
                            </div>
                            <div class="requirement unmet" id="req-number">
                                <div class="requirement-icon"><i class="bi bi-check"></i></div>
                                <span class="requirement-text">Number (0-9)</span>
                            </div>
                            <div class="requirement unmet" id="req-special">
                                <div class="requirement-icon"><i class="bi bi-check"></i></div>
                                <span class="requirement-text">Special character (!@#$)</span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">Confirm Password <span class="text-red-500">*</span></label>
                            <div class="relative">
                                <input type="password" id="confirmPassword" required placeholder="Confirm new password"
                                    class="w-full px-4 py-2.5 pr-12 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition"
                                    oninput="validatePasswordMatch()">
                                <button type="button" onclick="togglePasswordVisibility('confirmPassword')"
                                    class="absolute inset-y-0 right-3 flex items-center text-gray-500 hover:text-gray-700">
                                    <i class="bi bi-eye text-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="password-match-message" id="matchMessage"></div>

                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closePasswordModal()"
                                class="flex-1 py-2.5 bg-gray-600 text-white rounded-lg font-medium hover:bg-gray-700 transition flex items-center justify-center gap-2">
                                <i class="bi bi-x"></i> Cancel
                            </button>

                            <button type="submit"
                                class="flex-1 py-2.5 bg-blue-600 text-white rounded-lg font-medium hover:bg-blue-700 transition flex items-center justify-center gap-2">
                                <i class="bi bi-check"></i> Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>

        </main>
    </div>

    <script>
        const STATION = {
            name: <?= json_encode($STATION_NAME) ?>,
            address: <?= json_encode($STATION_ADDRESS) ?>,
            landmark: <?= json_encode($STATION_LANDMARK) ?>,
            plusCode: <?= json_encode($STATION_PLUS_CODE) ?>,
            lat: <?= json_encode((float)$STATION_LAT) ?>,
            lng: <?= json_encode((float)$STATION_LNG) ?>
        };
        let stationMap;

        function initStationMap() {
            if (stationMap) {
                stationMap.remove();
            }
            stationMap = L.map('stationMap').setView([STATION.lat, STATION.lng], 17);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors'
            }).addTo(stationMap);

            L.marker([STATION.lat, STATION.lng]).addTo(stationMap)
                .bindPopup(`<strong>${STATION.name}</strong><br>${STATION.address}<br><small>${STATION.landmark}</small><br><small>Plus Code: ${STATION.plusCode}</small>`)
                .openPopup();
        }

        document.addEventListener('DOMContentLoaded', initStationMap);

        function toggleEditProfile() {
            document.getElementById("profileView").classList.toggle("hidden");
            document.getElementById("editProfileView").classList.toggle("hidden");

            if (!document.getElementById("profileView").classList.contains("hidden")) {
                setTimeout(initStationMap, 100);
            }
        }

        // Password modal
        function openPasswordModal() {
            document.getElementById("passwordModal").classList.remove("hidden");
            resetPasswordForm();
        }

        function closePasswordModal() {
            document.getElementById("passwordModal").classList.add("hidden");
        }

        function resetPasswordForm() {
            document.getElementById("passwordForm").reset();
            document.querySelectorAll(".requirement").forEach(el => {
                el.classList.remove("met");
                el.classList.add("unmet");
            });
            document.getElementById("matchMessage").textContent = "";
        }

        function togglePasswordVisibility(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.nextElementSibling.querySelector('i');

            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        }

        function validatePasswordRequirements() {
            const password = document.getElementById("newPassword").value;

            const rules = {
                'req-length': /.{8,}/.test(password),
                'req-uppercase': /[A-Z]/.test(password),
                'req-lowercase': /[a-z]/.test(password),
                'req-number': /[0-9]/.test(password),
                'req-special': /[^A-Za-z0-9]/.test(password)
            };

            for (const [id, met] of Object.entries(rules)) {
                const el = document.getElementById(id);
                el.classList.toggle("met", met);
                el.classList.toggle("unmet", !met);
            }

            validatePasswordMatch();
        }

        function validatePasswordMatch() {
            const newPassword = document.getElementById("newPassword").value;
            const confirmPassword = document.getElementById("confirmPassword").value;
            const matchMessage = document.getElementById("matchMessage");

            if (confirmPassword === "") {
                matchMessage.textContent = "";
                return;
            }

            if (newPassword === confirmPassword) {
                matchMessage.textContent = "✓ Great! Your passwords match.";
                matchMessage.className = "password-match-message match-success";
            } else {
                matchMessage.textContent = "✗ Oops! Your passwords don't match.";
                matchMessage.className = "password-match-message match-error";
            }
        }

        function allRequirementsMet() {
            return Array.from(document.querySelectorAll(".requirement")).every(req => req.classList.contains("met"));
        }

        // Edit profile submit
        document.getElementById("editProfileForm").addEventListener("submit", function(e) {
            e.preventDefault();

            const formData = new FormData();
            formData.append('action', 'update_profile');
            formData.append('name', document.getElementById('inputName').value.trim());
            formData.append('phone', document.getElementById('inputPhone').value.trim());

            fetch('profile.php', { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Profile Updated!',
                            text: data.message,
                            confirmButtonColor: '#3b82f6'
                        }).then(() => location.reload());
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: data.message, confirmButtonColor: '#3b82f6' });
                    }
                })
                .catch(() => {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'An error occurred. Please try again.', confirmButtonColor: '#3b82f6' });
                });
        });

        // Change password submit
        document.getElementById("passwordForm").addEventListener("submit", function(e) {
            e.preventDefault();

            const oldPassword = document.getElementById("oldPassword").value;
            const newPassword = document.getElementById("newPassword").value;
            const confirmPassword = document.getElementById("confirmPassword").value;

            if (!oldPassword || !newPassword || !confirmPassword) {
                Swal.fire({ icon: 'error', title: 'Missing Fields', text: 'Please fill in all password fields', confirmButtonColor: '#3b82f6' });
                return;
            }

            if (!allRequirementsMet()) {
                Swal.fire({ icon: 'error', title: 'Weak Password', text: 'Password does not meet all requirements', confirmButtonColor: '#3b82f6' });
                return;
            }

            if (newPassword !== confirmPassword) {
                Swal.fire({ icon: 'error', title: 'Password Mismatch', text: 'New passwords do not match', confirmButtonColor: '#3b82f6' });
                return;
            }

            Swal.fire({
                icon: 'warning',
                title: 'Confirm Password Change',
                text: 'Are you sure you want to change your password?',
                showCancelButton: true,
                confirmButtonColor: '#3b82f6',
                cancelButtonColor: '#dc2626',
                confirmButtonText: 'Yes, change it',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (!result.isConfirmed) return;

                const formData = new FormData();
                formData.append('action', 'change_password');
                formData.append('old_password', oldPassword);
                formData.append('new_password', newPassword);

                fetch('profile.php', { method: 'POST', body: formData })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Password Changed!',
                                text: data.message,
                                confirmButtonColor: '#3b82f6'
                            }).then(() => closePasswordModal());
                        } else {
                            Swal.fire({ icon: 'error', title: 'Error', text: data.message, confirmButtonColor: '#3b82f6' });
                        }
                    })
                    .catch(() => {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'An error occurred. Please try again.', confirmButtonColor: '#3b82f6' });
                    });
            });
        });
    </script>

</body>

</html>