<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('rider');
date_default_timezone_set('Asia/Manila');

require_once '../Database/db_connection.php';

$database = new Database();
$db = $database->getConnect();

$user_id = $_SESSION['id'] ?? null;
$rider_name = $_SESSION['name'] ?? 'Rider';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile | RCH Water</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        body { font-family: 'Poppins', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .stat-card { animation: slideIn 0.3s ease-out forwards; }
        .progress-ring { transform: rotate(-90deg); }
        .progress-ring-circle { transition: stroke-dashoffset 0.5s ease; }
        .loading-skeleton { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 200% 100%; animation: loading 1.5s infinite; }
        @keyframes loading { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
        /* FIX: modal styles */
        .modal-overlay { display: none; position: absolute; inset: 0; background: rgba(0,0,0,0.5); z-index: 100; align-items: flex-end; justify-content: center; }
        .modal-overlay.open { display: flex; }
        .modal-box { background: #fff; width: 100%; max-height: 88%; overflow-y: auto; border-radius: 20px 20px 0 0; padding: 20px; animation: slideIn .25s ease-out; }
        .field { width: 100%; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 12px; font-size: 13px; outline: none; }
        .field:focus { border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59,130,246,.15); }
        .lbl { font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 4px; display: block; }
    </style>
</head>

<body class="bg-white min-h-screen flex justify-center items-center relative">

    <!-- Fixed-width container wrapper -->
    <div class="bg-white w-[375px] h-[750px] mx-auto relative rounded-3xl overflow-hidden border shadow-lg flex flex-col">

        <!-- Header -->
        <div class="bg-gradient-to-br from-blue-400 to-blue-600 text-white sticky top-0 z-50 w-full px-4 py-3">
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-lg font-bold tracking-tight">My Profile</h2>
                    <div id="datetime" class="text-xs text-blue-100 font-medium"></div>
                </div>
                <div class="flex items-center gap-3">
                    <a href="../Notification/rider_notifications.php" class="relative text-white text-lg hover:scale-110 transition-transform duration-200">
                        <i class="bi bi-bell"></i>
                    </a>
                     <a href="../Messaging/rider_messages.php"
                        class="text-white text-lg hover:scale-110 transition-transform duration-200">
                         <i class="bi bi-chat-dots"></i>
                    </a>
                    <a href="dashboard.php"
                        class="text-white text-lg hover:scale-110 transition-transform duration-200">
                        <i class="bi bi-arrow-left-circle"></i>
                        </a>
                </div>
            </div>
        </div>

        <!-- Profile Section Tabs -->
        <div class="bg-white sticky top-16 z-40 w-full px-5 py-4">
            <div class="grid grid-cols-2 gap-3">
                <button onclick="showSection('profile-info', this)" class="section-btn bg-blue-600 text-white font-semibold py-2 px-4 rounded-3xl text-xs shadow-sm transition-all duration-200">Profile</button>
                <button onclick="showSection('stats-info', this)" class="section-btn bg-blue-100 text-blue-600 font-semibold py-2 px-4 rounded-3xl text-xs shadow-sm transition-all duration-200">Statistics</button>
            </div>
        </div>

        <!-- PROFILE INFO SECTION -->
        <div class="px-5 pb-5 overflow-y-auto custom-scrollbar flex-1 min-h-0" id="profile-info">
            <!-- Profile Card -->
            <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-2xl p-5 mb-4 border border-blue-200 shadow-sm">
                <div class="flex flex-col items-center">
                    <div class="w-24 h-24 bg-gradient-to-br from-blue-500 to-blue-700 rounded-full flex items-center justify-center text-white font-bold text-3xl mb-3 shadow-lg border-4 border-white">
                        <span id="profile-initials">R</span>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800" id="profile-name">Loading...</h3>
                    <p class="text-sm text-blue-600 font-medium mb-1" id="profile-email">rider@example.com</p>
                    <span class="text-xs bg-green-100 text-green-700 px-3 py-1 rounded-full font-semibold flex items-center gap-1">
                        <i class="bi bi-circle-fill text-green-500" style="font-size: 0.4rem;"></i>
                        <span id="profile-status">Active Rider</span>
                    </span>
                </div>
            </div>

            <!-- Contact Information -->
            <div class="bg-white rounded-2xl p-4 mb-4 border border-gray-200 shadow-sm">
                <h4 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="bi bi-info-circle text-blue-500"></i>
                    Contact Information
                </h4>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <i class="bi bi-telephone text-blue-500 mt-1"></i>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500">Phone Number</p>
                            <p class="text-sm font-semibold text-gray-800" id="profile-phone">Loading...</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-geo-alt text-blue-500 mt-1"></i>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500">Address</p>
                            <p class="text-sm font-semibold text-gray-800" id="profile-address">Loading...</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-calendar text-blue-500 mt-1"></i>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500">Member Since</p>
                            <p class="text-sm font-semibold text-gray-800" id="profile-joined">Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Vehicle Information -->
            <div class="bg-white rounded-2xl p-4 mb-4 border border-gray-200 shadow-sm">
                <h4 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="bi bi-motorcycle text-orange-500"></i>
                    Vehicle Information
                </h4>
                <div class="space-y-3">
                    <div class="flex items-start gap-3">
                        <i class="bi bi-card-text text-orange-500 mt-1"></i>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500">License Plate</p>
                            <p class="text-sm font-semibold text-gray-800" id="vehicle-plate">Loading...</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3">
                        <i class="bi bi-tools text-orange-500 mt-1"></i>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500">Vehicle Type</p>
                            <p class="text-sm font-semibold text-gray-800" id="vehicle-type">Loading...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
                <h4 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="bi bi-gear text-gray-600"></i>
                    Quick Actions
                </h4>
                <div class="space-y-2">
                    <!-- FIX: added onclick -->
                    <button onclick="openEditProfile()" class="w-full flex items-center justify-between p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition">
                        <span class="text-sm font-medium text-gray-700 flex items-center gap-2">
                            <i class="bi bi-pencil-square text-blue-500"></i>
                            Edit Profile
                        </span>
                        <i class="bi bi-chevron-right text-gray-400"></i>
                    </button>
                    <!-- FIX: added onclick -->
                    <button onclick="openChangePassword()" class="w-full flex items-center justify-between p-3 bg-gray-50 hover:bg-gray-100 rounded-lg transition">
                        <span class="text-sm font-medium text-gray-700 flex items-center gap-2">
                            <i class="bi bi-shield-lock text-green-500"></i>
                            Change Password
                        </span>
                        <i class="bi bi-chevron-right text-gray-400"></i>
                    </button>
                    <button onclick="logout()" class="w-full flex items-center justify-between p-3 bg-red-50 hover:bg-red-100 rounded-lg transition">
                        <span class="text-sm font-medium text-red-600 flex items-center gap-2">
                            <i class="bi bi-box-arrow-right"></i>
                            Logout
                        </span>
                        <i class="bi bi-chevron-right text-red-400"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- STATISTICS SECTION -->
        <div class="px-5 pb-5 overflow-y-auto custom-scrollbar flex-1 min-h-0 hidden" id="stats-info">
            <div class="grid grid-cols-2 gap-3 mb-4">
                <div class="stat-card bg-gradient-to-br from-green-400 to-green-600 rounded-2xl p-4 text-white shadow-md" style="animation-delay: 0.1s">
                    <div class="flex items-center justify-between mb-2">
                        <i class="bi bi-check-circle text-2xl"></i>
                        <span class="text-xs bg-white bg-opacity-20 px-2 py-1 rounded-full">Total</span>
                    </div>
                    <p class="text-2xl font-bold" id="total-completed">0</p>
                    <p class="text-xs font-medium opacity-90">Completed</p>
                </div>
                <div class="stat-card bg-gradient-to-br from-blue-400 to-blue-600 rounded-2xl p-4 text-white shadow-md" style="animation-delay: 0.2s">
                    <div class="flex items-center justify-between mb-2">
                        <i class="bi bi-truck text-2xl"></i>
                        <span class="text-xs bg-white bg-opacity-20 px-2 py-1 rounded-full">Active</span>
                    </div>
                    <p class="text-2xl font-bold" id="total-active">0</p>
                    <p class="text-xs font-medium opacity-90">In Progress</p>
                </div>
                <div class="stat-card bg-gradient-to-br from-orange-400 to-orange-600 rounded-2xl p-4 text-white shadow-md" style="animation-delay: 0.3s">
                    <div class="flex items-center justify-between mb-2">
                        <i class="bi bi-clock-history text-2xl"></i>
                        <span class="text-xs bg-white bg-opacity-20 px-2 py-1 rounded-full">Pending</span>
                    </div>
                    <p class="text-2xl font-bold" id="total-pending">0</p>
                    <p class="text-xs font-medium opacity-90">Waiting</p>
                </div>
                <div class="stat-card bg-gradient-to-br from-red-400 to-red-600 rounded-2xl p-4 text-white shadow-md" style="animation-delay: 0.35s">
                    <div class="flex items-center justify-between mb-2">
                        <i class="bi bi-x-circle text-2xl"></i>
                        <span class="text-xs bg-white bg-opacity-20 px-2 py-1 rounded-full">Declined</span>
                    </div>
                    <p class="text-2xl font-bold" id="total-declined">0</p>
                    <p class="text-xs font-medium opacity-90">Declined</p>
                </div>
                <div class="stat-card bg-gradient-to-br from-purple-400 to-purple-600 rounded-2xl p-4 text-white shadow-md" style="animation-delay: 0.4s">
                    <div class="flex items-center justify-between mb-2">
                        <i class="bi bi-star text-2xl"></i>
                        <span class="text-xs bg-white bg-opacity-20 px-2 py-1 rounded-full">Rating</span>
                    </div>
                    <p class="text-2xl font-bold" id="rating-score">5.0</p>
                    <p class="text-xs font-medium opacity-90">Average</p>
                </div>
            </div>

            <div class="stat-card bg-white rounded-2xl p-4 mb-4 border border-gray-200 shadow-sm" style="animation-delay: 0.5s">
                <h4 class="font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <i class="bi bi-graph-up text-blue-500"></i>
                    Weekly Performance
                </h4>
                <div class="flex items-end justify-between gap-2 h-32">
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-mon" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Mon</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-tue" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Tue</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-wed" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Wed</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-thu" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Thu</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-fri" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Fri</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-sat" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Sat</p></div>
                    <div class="flex-1 flex flex-col items-center"><div class="w-full bg-gray-200 rounded-t-lg overflow-hidden flex flex-col-reverse" style="height: 100%;"><div class="bg-gradient-to-t from-blue-500 to-blue-400 rounded-t-lg transition-all duration-500" id="bar-sun" style="height: 0%;"></div></div><p class="text-xs text-gray-500 mt-2 font-medium">Sun</p></div>
                </div>
            </div>

            <div class="stat-card bg-white rounded-2xl p-4 mb-4 border border-gray-200 shadow-sm" style="animation-delay: 0.6s">
                <h4 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <i class="bi bi-pie-chart text-green-500"></i>
                    Completion Rate
                </h4>
                <div class="flex items-center justify-center">
                    <div class="relative w-32 h-32"[STRIPPED 37 bytes]"w-32 h-32 progress-ring">
                            <circle cx="64" cy="64" r="56" stroke="#e5e7eb" stroke-width="8" fill="none" />
                            <circle id="progress-circle" cx="64" cy="64" r="56" stroke="#10b981" stroke-width="8" fill="none"
                                stroke-dasharray="351.858" stroke-dashoffset="351.858" class="progress-ring-circle" />
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <p class="text-3xl font-bold text-gray-800" id="completion-rate">0%</p>
                            <p class="text-xs text-gray-500">Success</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ===== FIX: EDIT PROFILE MODAL ===== -->
        <div id="editModal" class="modal-overlay" onclick="if(event.target===this) closeEditProfile()">
            <div class="modal-box">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-bold text-gray-800 text-base">Edit Profile</h3>
                    <button onclick="closeEditProfile()" class="text-gray-400 text-xl leading-none">&times;</button>
                </div>
                <form id="editProfileForm" class="space-y-3">
                    <div><label class="lbl">Full Name</label><input id="edit-name" name="name" class="field" required></div>
                    <div><label class="lbl">Email</label><input id="edit-email" name="email" type="email" class="field" required></div>
                    <div><label class="lbl">Phone Number</label><input id="edit-phone" name="phone" class="field" required></div>
                    <div><label class="lbl">Address</label><textarea id="edit-address" name="address" rows="2" class="field" required></textarea></div>
                    <div class="border-t pt-3">
                        <p class="text-xs font-bold text-gray-500 mb-2">VEHICLE INFORMATION</p>
                        <div><label class="lbl">License Plate</label><input id="edit-plate" name="license_plate" class="field"></div>
                        <div class="mt-3"><label class="lbl">Vehicle Type</label>
                            <select id="edit-vehicle-type" name="vehicle_type" class="field">
                                <option value="Motorcycle">Motorcycle</option>
                                <option value="Tricycle">Tricycle</option>
                                <option value="Van">Van</option>
                                <option value="Truck">Truck</option>
                                <option value="Bicycle">Bicycle</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex gap-2 pt-2">
                        <button type="button" onclick="closeEditProfile()" class="flex-1 py-2.5 rounded-xl bg-gray-100 text-gray-700 text-sm font-semibold">Cancel</button>
                        <button type="submit" class="flex-1 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-semibold">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ===== FIX: CHANGE PASSWORD MODAL ===== -->
        <div id="passwordModal" class="modal-overlay" onclick="if(event.target===this) closeChangePassword()">
            <div class="modal-box">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="font-bold text-gray-800 text-base">Change Password</h3>
                    <button onclick="closeChangePassword()" class="text-gray-400 text-xl leading-none">&times;</button>
                </div>
                <form id="changePasswordForm" class="space-y-3">
                    <div><label class="lbl">Current Password</label><input id="current-password" name="current_password" type="password" class="field" required autocomplete="current-password"></div>
                    <div><label class="lbl">New Password</label><input id="new-password" name="new_password" type="password" class="field" required minlength="6" autocomplete="new-password"><p class="text- text-gray-400 mt-1">At least 6 characters.</p></div>
                    <div><label class="lbl">Confirm New Password</label><input id="confirm-password" name="confirm_password" type="password" class="field" required autocomplete="new-password"></div>
                    <div class="flex gap-2 pt-2">
                        <button type="button" onclick="closeChangePassword()" class="flex-1 py-2.5 rounded-xl bg-gray-100 text-gray-700 text-sm font-semibold">Cancel</button>
                        <button type="submit" class="flex-1 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-semibold">Update Password</button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <script>
        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];

        function updateDateTime() {
            const now = new Date();
            const month = monthNames[now.getMonth()];
            const day = String(now.getDate()).padStart(2, '0');
            const year = now.getFullYear();
            let hours = now.getHours();
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12;
            const hoursFormatted = String(hours).padStart(2, '0');
            document.getElementById('datetime').innerText = `${month} ${day}, ${year} • ${hoursFormatted}:${minutes} ${ampm}`;
        }
        updateDateTime();
        setInterval(updateDateTime, 60000);

        function showSection(sectionId, button) {
            const sections = ['profile-info', 'stats-info'];
            sections.forEach(id => { document.getElementById(id).classList.add('hidden'); });
            document.getElementById(sectionId).classList.remove('hidden');
            document.querySelectorAll('.section-btn').forEach(btn => {
                btn.classList.remove('bg-blue-600', 'text-white');
                btn.classList.add('bg-blue-100', 'text-blue-600');
            });
            button.classList.remove('bg-blue-100', 'text-blue-600');
            button.classList.add('bg-blue-600', 'text-white');
        }

        // ===== FIX: Edit / Password modal open-close + submit =====
        let cachedProfile = null;
        function openEditProfile() {
            // Pre-fill from what is already shown on screen (or last fetch)
            document.getElementById('edit-name').value = document.getElementById('profile-name').textContent.trim() === 'Loading...' ? '' : document.getElementById('profile-name').textContent.trim();
            document.getElementById('edit-email').value = document.getElementById('profile-email').textContent.trim() === 'rider@example.com' ? '' : document.getElementById('profile-email').textContent.trim();
            document.getElementById('edit-phone').value = document.getElementById('profile-phone').textContent.trim() === 'Loading...' ? '' : document.getElementById('profile-phone').textContent.trim();
            document.getElementById('edit-address').value = document.getElementById('profile-address').textContent.trim() === 'Loading...' ? '' : document.getElementById('profile-address').textContent.trim();
            document.getElementById('edit-plate').value = document.getElementById('vehicle-plate').textContent.trim() === 'Loading...' ? '' : document.getElementById('vehicle-plate').textContent.trim();
            const vt = document.getElementById('vehicle-type').textContent.trim();
            const sel = document.getElementById('edit-vehicle-type');
            if ([...sel.options].some(o => o.value === vt)) sel.value = vt;
            document.getElementById('editModal').classList.add('open');
        }
        function closeEditProfile() { document.getElementById('editModal').classList.remove('open'); }
        function openChangePassword() {
            document.getElementById('changePasswordForm').reset();
            document.getElementById('passwordModal').classList.add('open');
        }
        function closeChangePassword() { document.getElementById('passwordModal').classList.remove('open'); }

        document.getElementById('editProfileForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const fd = new FormData(this);
            fetch('update_rider_profile.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        closeEditProfile();
                        Swal.fire({ icon: 'success', title: 'Saved!', text: 'Profile updated successfully.', confirmButtonColor: '#3b82f6' });
                        loadProfileData();
                        if (data.name) { try { /* session name refresh on next reload */ } catch(e){} }
                    } else {
                        Swal.fire({ icon: 'error', title: 'Failed', text: data.message || data.error || 'Could not save profile.', confirmButtonColor: '#3b82f6' });
                    }
                })
                .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Could not connect to server.', confirmButtonColor: '#3b82f6' }));
        });

        document.getElementById('changePasswordForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const np = document.getElementById('new-password').value;
            const cp = document.getElementById('confirm-password').value;
            if (np.length < 6) { Swal.fire({ icon: 'warning', title: 'Too short', text: 'New password must be at least 6 characters.', confirmButtonColor: '#3b82f6' }); return; }
            if (np !== cp) { Swal.fire({ icon: 'warning', title: 'Mismatch', text: 'New password and confirm password do not match.', confirmButtonColor: '#3b82f6' }); return; }
            const fd = new FormData(this);
            fetch('change_rider_password.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        closeChangePassword();
                        Swal.fire({ icon: 'success', title: 'Updated!', text: 'Password changed successfully.', confirmButtonColor: '#3b82f6' });
                    } else {
                        Swal.fire({ icon: 'error', title: 'Failed', text: data.message || data.error || 'Could not change password.', confirmButtonColor: '#3b82f6' });
                    }
                })
                .catch(() => Swal.fire({ icon: 'error', title: 'Error', text: 'Could not connect to server.', confirmButtonColor: '#3b82f6' }));
        });

        function loadProfileData() {
            fetch('get_rider_profile.php')
                .then(res => { if (!res.ok) throw new Error('Failed to load profile'); return res.json(); })
                .then(data => {
                    if (data.success) {
                        const profile = data.profile;
                        const vehicle = data.vehicle;
                        cachedProfile = data;
                        document.getElementById('profile-name').textContent = profile.name;
                        document.getElementById('profile-email').textContent = profile.email;
                        document.getElementById('profile-phone').textContent = profile.phone;
                        document.getElementById('profile-address').textContent = profile.address;
                        document.getElementById('profile-joined').textContent = profile.joined;
                        document.getElementById('profile-initials').textContent = profile.initials;
                        document.getElementById('profile-status').textContent = profile.status === 'active' ? 'Active Rider' : 'Inactive';
                        document.getElementById('vehicle-plate').textContent = vehicle.license_plate;
                        document.getElementById('vehicle-type').textContent = vehicle.vehicle_type;
                    } else { throw new Error(data.error || 'Unknown error'); }
                })
                .catch(err => {
                    console.error('Error loading profile:', err);
                    Swal.fire({ icon: 'error', title: 'Error', text: 'Failed to load profile data', confirmButtonColor: '#3b82f6' });
                });
        }

        function loadStatistics() {
            fetch('get_rider_stats.php')
                .then(res => { if (!res.ok) throw new Error('Failed to load statistics'); return res.json(); })
                .then(data => {
                    if (data.success) {
                        document.getElementById('total-completed').textContent = data.completed;
                        document.getElementById('total-active').textContent = data.active;
                        document.getElementById('total-pending').textContent = data.pending;
                        document.getElementById('total-declined').textContent = data.declined ?? 0;
                        document.getElementById('rating-score').textContent = data.rating;
                        const completionRate = data.completion_rate;
                        document.getElementById('completion-rate').textContent = completionRate + '%';
                        const circle = document.getElementById('progress-circle');
                        const circumference = 2 * Math.PI * 56;
                        const offset = circumference - (completionRate / 100) * circumference;
                        setTimeout(() => { circle.style.strokeDashoffset = offset; }, 100);
                        if (data.weekly && data.weekly.length === 7) {
                            const days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
                            days.forEach((day, index) => { setTimeout(() => { const el = document.getElementById(`bar-${day}`); el.style.height = data.weekly[index] + '%'; el.title = (data.weekly_counts ? data.weekly_counts[index] : 0) + ' delivered'; }, 100 + (index * 50)); });
                        }
                        if (data.achievements && data.achievements.length > 0) {
                            const container = document.getElementById('achievements-container');
                            if (container) {
                                container.innerHTML = '';
                                data.achievements.forEach(achievement => {
                                    const colorMap = { 'yellow': 'bg-yellow-50 text-yellow-500 bg-yellow-100', 'blue': 'bg-blue-50 text-blue-500 bg-blue-100', 'green': 'bg-green-50 text-green-500 bg-green-100', 'red': 'bg-red-50 text-red-500 bg-red-100' };
                                    const colors = colorMap[achievement.color] || 'bg-gray-50 text-gray-500 bg-gray-100';
                                    const [bgColor, iconColor, badgeColor] = colors.split(' ');
                                    container.innerHTML += `<div class="flex items-center gap-3 p-3 ${bgColor} rounded-lg"><div class="w-10 h-10 ${badgeColor} rounded-full flex items-center justify-center"><i class="bi bi-${achievement.icon} ${iconColor}"></i></div><div class="flex-1"><p class="text-sm font-semibold text-gray-800">${achievement.title}</p><p class="text-xs text-gray-500">${achievement.description}</p></div></div>`;
                                });
                            }
                        }
                    } else { throw new Error(data.error || 'Unknown error'); }
                })
                .catch(err => {
                    console.error('Error loading stats:', err);
                    document.getElementById('total-completed').textContent = '0';
                    document.getElementById('total-active').textContent = '0';
                    document.getElementById('total-pending').textContent = '0';
                    document.getElementById('total-declined').textContent = '0';
                    document.getElementById('rating-score').textContent = '0.0';
                });
        }

        function logout() {
            Swal.fire({ title: 'Logout?', text: 'Are you sure you want to logout?', icon: 'question', showCancelButton: true, confirmButtonColor: '#ef4444', cancelButtonColor: '#6b7280', confirmButtonText: 'Yes, logout', cancelButtonText: 'Cancel' })
            .then((result) => { if (result.isConfirmed) { window.location.href = '../logout.php'; } });
        }

        document.addEventListener('DOMContentLoaded', () => { loadProfileData(); loadStatistics(); setInterval(loadStatistics, 10000); });
        document.addEventListener('visibilitychange', () => { if (!document.hidden) loadStatistics(); });
    </script>

</body>
</html>