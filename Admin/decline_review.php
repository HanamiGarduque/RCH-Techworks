<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');
require_once '../Database/db_connection.php';
$db = (new Database())->getConnect();

// List all pending declines
// FIXED: declined_at (not created_at), decline_reason (not reason), decline_id (not id)
$q = $db->query("
  SELECT d.*, u.name AS rider_name, w.order_status, w.pickup_datetime, w.delivery_datetime
  FROM rider_decline_logs d
  LEFT JOIN users u ON u.user_id = d.rider_id
  LEFT JOIN water_refills w ON w.refill_id = d.refill_id
  WHERE d.status = 'pending'
  ORDER BY d.declined_at DESC
");
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RCH Water - Decline Review</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="bg-gray-50 overflow-hidden">
    <div class="flex h-screen">

        <!-- Sidebar -->
        <script src="../Admin/includes/sidebar.js"></script>

        <!-- Main Content -->
        <div class="flex-1 ml-20 group-hover:ml-64 transition-all duration-300 ease-in-out">
            <div class="flex flex-col h-screen">
                <!-- Header -->
                <div class="flex-shrink-0">
                    <?php
                    $pageTitle = "Decline Review";
                    $pageSubtitle = "Review rider declines. Approve to return the order to the Admin pool, or reject to return it to the same rider.";
                    include '../Admin/includes/header.php';
                    ?>
                </div>

                <!-- Content Area -->
                <div class="flex-1 overflow-y-auto overflow-x-hidden p-8 space-y-8">

                    <!-- Decline Review Section -->
                    <div class="bg-blue-50 rounded-lg p-6 border border-blue-200 shadow-sm">
                        <h2 class="text-lg font-bold text-blue-600 mb-6 flex items-center gap-2">
                            <i class="fas fa-user-xmark text-blue-600 text-lg"></i>
                            Decline Review - Waiting for Admin
                        </h2>

                        <?php if (!$rows): ?>
                            <div class="bg-white rounded-lg p-6 border border-gray-200 shadow-sm text-center">
                                <i class="fas fa-circle-check text-green-500 text-2xl mb-2"></i>
                                <p class="text-gray-500">No pending declines.</p>
                            </div>
                        <?php endif; ?>

                        <div class="space-y-4">
                            <?php foreach ($rows as $r): ?>
                                <div class="bg-white rounded-lg p-6 border border-gray-200 shadow-sm">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <p class="font-semibold text-gray-700 flex items-center gap-2">
                                                <i class="fas fa-receipt text-blue-500"></i>
                                                <?= htmlspecialchars($r['order_number'] ?? '') ?>
                                            </p>
                                            <p class="text-sm text-gray-600 mt-1 flex items-center gap-2">
                                                <i class="fas fa-motorcycle text-gray-400"></i>
                                                <?= htmlspecialchars($r['rider_name'] ?? 'Unknown rider') ?>
                                            </p>
                                        </div>
                                        <span class="px-3 py-1 bg-yellow-100 text-yellow-700 rounded-full text-xs font-medium flex-shrink-0">Pending Review</span>
                                    </div>

                                    <div class="mt-4 bg-gray-50 rounded-lg p-4">
                                        <p class="text-xs font-semibold text-gray-500 mb-1">DECLINE REASON</p>
                                        <p class="text-sm text-gray-700"><?= htmlspecialchars($r['decline_reason'] ?? '') ?></p>
                                    </div>

                                    <p class="text-xs text-gray-400 mt-3 flex items-center gap-2">
                                        <i class="fas fa-clock"></i>
                                        <?= htmlspecialchars($r['declined_at'] ?? '') ?>
                                    </p>

                                    <div class="flex gap-2 mt-4">
                                        <button onclick="reviewDecline(<?= (int)$r['decline_id'] ?>,'approve')" class="flex-1 px-4 py-2 bg-green-600 text-white rounded-full text-sm font-medium hover:bg-green-700 transition flex items-center justify-center gap-2">
                                            <i class="fas fa-check"></i> Approve Decline
                                        </button>
                                        <button onclick="reviewDecline(<?= (int)$r['decline_id'] ?>,'reject')" class="flex-1 px-4 py-2 bg-red-500 text-white rounded-full text-sm font-medium hover:bg-red-600 transition flex items-center justify-center gap-2">
                                            <i class="fas fa-xmark"></i> Reject Decline
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

<script>
function reviewDecline(id, action) {
  Swal.fire({
    title: action === 'approve' ? 'Approve this decline?' : 'Reject this decline?',
    text: action === 'approve' ? 'Order will go back to Admin pool for reassignment.' : 'Order will go back to the SAME rider. Decline will NOT count.',
    icon: action === 'approve' ? 'question' : 'warning',
    input: 'textarea', inputPlaceholder: 'Admin note (optional)',
    showCancelButton: true,
    confirmButtonText: action === 'approve' ? 'Yes, Approve' : 'Yes, Reject',
    confirmButtonColor: action === 'approve' ? '#16a34a' : '#dc2626'
  }).then(r => {
    if (!r.isConfirmed) return;
    const fd = new FormData();
    fd.append('decline_id', id); fd.append('action', action); fd.append('admin_note', r.value || '');
    fetch('review_decline_backend.php', { method: 'POST', body: fd }).then(x => x.text()).then(t => {
      let d; try { d = JSON.parse(t); } catch(e) { throw new Error('Backend did not return JSON. Got: ' + t.slice(0,200)); }
      if (d.success) { Swal.fire({icon:'success', title:'Done', text:d.message}).then(()=>location.reload()); }
      else Swal.fire({icon:'error', title:'Error', text:d.error || 'Failed'});
    }).catch(err => {
      Swal.fire({icon:'error', title:'Request failed', text: err.message});
    });
  });
}
</script>

</body>
</html>