<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');
header('Content-Type: application/json');
require_once '../Database/db_connection.php';
require_once '../Notification/send_notification.php';
$db = (new Database())->getConnect();

$decline_id = (int)($_POST['decline_id'] ?? 0);
$action = $_POST['action'] ?? '';
$admin_note = trim($_POST['admin_note'] ?? '');
$admin_id = (int)$_SESSION['id'];

if (!$decline_id || !in_array($action, ['approve','reject'])) { echo json_encode(['success'=>false,'error'=>'Invalid request']); exit; }

// Get decline + order - FIXED: decline_id is the PK, not id
$q = $db->prepare("SELECT * FROM rider_decline_logs WHERE decline_id = ? AND status = 'pending'");
$q->execute([$decline_id]); $d = $q->fetch(PDO::FETCH_ASSOC);
if (!$d) { echo json_encode(['success'=>false,'error'=>'Decline already reviewed']); exit; }

try {
    if ($action === 'approve') {
        // APPROVED: decline counts, order free for reassignment
        $db->prepare("UPDATE rider_decline_logs SET status='approved', admin_note=?, reviewed_by=?, reviewed_at=NOW() WHERE decline_id=?")->execute([$admin_note, $admin_id, $decline_id]);
        $db->prepare("UPDATE water_refills SET rider_id=NULL, order_status='processed' WHERE refill_id=?")->execute([$d['refill_id']]);
        // Notify rider - wrapped so notification failure NEVER blocks the approve
        try { createNotification($db, (int)$d['rider_id'], "Decline Approved - Order #{$d['order_number']}", "Admin approved your decline for order {$d['order_number']}. $admin_note", "/Rider/dashboard.php"); } catch (Exception $e) {}
        echo json_encode(['success'=>true,'message'=>'Decline approved. Order is back in Admin pool.']);
    } else {
        // REJECTED: decline does NOT count, order goes back as ACCEPTED
        // pickup_in_progress = usual status after Accept, so it goes to Pending > For Pickup
        // Rider cannot decline it again because respond_assignment only allows 'assigned'
        $db->prepare("UPDATE rider_decline_logs SET status='rejected', admin_note=?, reviewed_by=?, reviewed_at=NOW() WHERE decline_id=?")->execute([$admin_note, $admin_id, $decline_id]);
        $db->prepare("UPDATE water_refills SET order_status='pickup_in_progress' WHERE refill_id=?")->execute([$d['refill_id']]);
        // Notify rider
        try { createNotification($db, (int)$d['rider_id'], "Decline Rejected - Order #{$d['order_number']}", "Admin rejected your decline for order {$d['order_number']}. Please proceed with this delivery. $admin_note", "/Rider/dashboard.php"); } catch (Exception $e) {}
        echo json_encode(['success'=>true,'message'=>'Decline rejected. Order returned to rider as Accepted.']);
    }
} catch (Exception $e) {
    error_log('review_decline: '.$e->getMessage());
    echo json_encode(['success'=>false,'error'=>'Server error: '.$e->getMessage()]);
}