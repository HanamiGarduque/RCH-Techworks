<?php
// Order/customer_cancel_order.php - Customer cancels their OWN order (PENDING only)
ob_start();
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('customer');

require_once '../Database/db_connection.php';
require_once '../Notification/send_notification.php';
require_once '../Notification/email.php';

header('Content-Type: application/json');

function sendJson(array $payload) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    echo json_encode($payload);
    exit;
}

$database = new Database();
$db = $database->getConnect();

$data = json_decode(file_get_contents("php://input"), true);
$orderNumber = $data['order_number'] ?? null;
$reason = trim($data['reason'] ?? '');

if (!$orderNumber) sendJson(['success' => false, 'message' => 'Order number is required.']);
if ($reason === '') sendJson(['success' => false, 'message' => 'Please select a cancellation reason.']);
$reason = mb_substr($reason, 0, 255);

$loggedInUserId = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;
if (!$loggedInUserId) sendJson(['success' => false, 'message' => 'Session expired. Please log in again.']);

try {
    $db->beginTransaction();

    // FOR UPDATE prevents a race with admin assigning a rider at the same moment
    $check = $db->prepare("SELECT r.refill_id, r.order_status, r.rider_id, u.user_id, u.name, u.email
                           FROM water_refills r
                           INNER JOIN users u ON r.user_id = u.user_id
                           WHERE r.order_number = :on AND r.user_id = :uid
                           LIMIT 1 FOR UPDATE");
    $check->execute([':on' => $orderNumber, ':uid' => $loggedInUserId]);
    $order = $check->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $db->rollBack();
        sendJson(['success' => false, 'message' => 'Order not found or not yours.']);
    }

    // PENDING ONLY
    if ($order['order_status'] !== 'pending') {
        $db->rollBack();
        sendJson(['success' => false, 'message' => 'Only pending orders can be cancelled. This order is already "' . str_replace('_', ' ', $order['order_status']) . '".']);
    }

    $upd = $db->prepare("UPDATE water_refills
                         SET order_status = 'cancelled', delay_reason = :reason, rider_id = NULL
                         WHERE order_number = :on AND user_id = :uid AND order_status = 'pending'");
    $upd->execute([':reason' => $reason, ':on' => $orderNumber, ':uid' => $loggedInUserId]);

    if ($upd->rowCount() === 0) {
        $db->rollBack();
        sendJson(['success' => false, 'message' => 'Order can no longer be cancelled.']);
    }

    $db->commit();

    // ---- Everything below must never break the JSON / undo the cancel ----
    try {
        createNotification($db, $order['user_id'], "Order Cancelled - #$orderNumber",
            "Your order #$orderNumber has been cancelled. Reason: $reason",
            "Customer/order_details.php?order_number=" . $orderNumber);

        $admins = $db->query("SELECT user_id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($admins as $admin) {
            createNotification($db, $admin['user_id'], 'Order Cancelled',
                "Order #$orderNumber was cancelled by {$order['name']}. Reason: $reason",
                "Order/order_details.php?order_number=" . $orderNumber);
        }
    } catch (Throwable $e) { error_log('Cancel notification failed: ' . $e->getMessage()); }

    try { notifyCustomerDeliveryCancelled($order['email'], $order['name'], $orderNumber, $reason); }
    catch (Throwable $e) { error_log('Cancel email failed: ' . $e->getMessage()); }

    try { notifyAdminOrderCancelled($order['refill_id'], $orderNumber, $order['name'], $reason); }
    catch (Throwable $e) { error_log('Admin cancel email failed: ' . $e->getMessage()); }

    sendJson(['success' => true, 'message' => 'Order cancelled successfully.']);

} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('customer_cancel_order.php: ' . $e->getMessage());
    sendJson(['success' => false, 'message' => 'An error occurred while cancelling the order.']);
}