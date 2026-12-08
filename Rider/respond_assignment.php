<?php
session_start();
require_once '../Database/db_connection.php';
require_once '../Notification/send_notification.php';
header('Content-Type: application/json; charset=utf-8');

$rider_id = $_SESSION['id'] ?? null;
if (!$rider_id) { echo json_encode(['success'=>false,'error'=>'Rider not logged in']); exit; }

$order_number = $_POST['order_number'] ?? '';
$action = $_POST['action'] ?? ''; // accept | decline
$reason = trim($_POST['reason'] ?? 'Declined assignment');

if (!$order_number || !in_array($action, ['accept','decline'])) {
    echo json_encode(['success'=>false,'error'=>'Missing order / action']); exit;
}

$db = (new Database())->getConnect();
try {
    $db->beginTransaction();

    // Only the assigned rider can respond, and only while still 'assigned'
    $chk = $db->prepare("SELECT refill_id, user_id, order_status, rider_id FROM water_refills WHERE order_number=:o LIMIT 1");
    $chk->execute([':o'=>$order_number]);
    $order = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$order) { $db->rollBack(); echo json_encode(['success'=>false,'error'=>'Order not found']); exit; }
    if ((int)$order['rider_id'] !== (int)$rider_id) { $db->rollBack(); echo json_encode(['success'=>false,'error'=>'This order is not assigned to you']); exit; }
    if ($order['order_status'] !== 'assigned') { $db->rollBack(); echo json_encode(['success'=>false,'error'=>'Order is already '.$order['order_status']]); exit; }

    if ($action === 'accept') {
        // ACCEPT -> goes to Pending > For Pickup, AND stays in Active
        $upd = $db->prepare("UPDATE water_refills SET order_status='pickup_in_progress' WHERE order_number=:o");
        $upd->execute([':o'=>$order_number]);
        $db->commit();
        echo json_encode(['success'=>true,'new_status'=>'pickup_in_progress','message'=>'Accepted. Order moved to Pending > For Pickup.']);
        exit;
    }

    // DECLINE -> back to processed, rider freed, log it, notify ONLY admin
    $log = $db->prepare("INSERT INTO rider_decline_logs (refill_id, order_number, rider_id, decline_reason) VALUES (:r,:o,:rid,:reason)");
    $log->execute([':r'=>$order['refill_id'], ':o'=>$order_number, ':rid'=>$rider_id, ':reason'=>$reason]);

    $upd = $db->prepare("UPDATE water_refills SET order_status='processed', rider_id=NULL WHERE order_number=:o");
    $upd->execute([':o'=>$order_number]);

    // Notify ONLY admins — not customer, not other riders
    $admins = $db->query("SELECT user_id FROM users WHERE role='admin' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $admin_id) {
        createNotification($db, $admin_id, "Rider declined Order #$order_number", "Rider declined this order. Please reassign a new rider. Reason: $reason", "/Order/order_details.php?order_number=$order_number");
    }
    $db->commit();
    echo json_encode(['success'=>true,'new_status'=>'processed','message'=>'Declined. Recorded in your performance. Admin notified for reassignment.']);
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('respond_assignment: '.$e->getMessage());
    echo json_encode(['success'=>false,'error'=>'Server error']);
}