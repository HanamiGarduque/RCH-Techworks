<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../session.php';
require_once '../Database/db_connection.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit;
}
$order_id = (int)($_GET['order_id'] ?? 0);
if (!$order_id) { echo json_encode(['success'=>false,'error'=>'order_id required']); exit; }
try {
    $db = (new Database())->getConnect();
    // orders table from Order/pos_backend.php:
    // order_id, user_id(admin), order_number (= POS transaction_number), total_amount,
    // order_status, transaction_type, customer_name, amount_paid, change_amount, created_at
    $q = $db->prepare("SELECT o.order_id, o.order_number AS transaction_number, o.customer_name, o.total_amount, o.amount_paid, o.change_amount, o.created_at, o.transaction_type, o.order_status, u.name AS cashier_name FROM orders o LEFT JOIN users u ON u.user_id = o.user_id WHERE o.order_id = :id LIMIT 1");
    $q->execute([':id'=>$order_id]);
    $order = $q->fetch(PDO::FETCH_ASSOC);
    if (!$order) { echo json_encode(['success'=>false,'error'=>'Order not found']); exit; }
    // order_items + inventory for names
    $it = $db->prepare("SELECT oi.product_id, oi.quantity, oi.unit_price, oi.subtotal, COALESCE(i.item_name,'Item') AS item_name FROM order_items oi LEFT JOIN inventory i ON i.item_id = oi.product_id WHERE oi.order_id = :id ORDER BY oi.order_item_id ASC");
    // Fallback if order_items has no order_item_id column: order by product_id
    try { $it->execute([':id'=>$order_id]); $items = $it->fetchAll(PDO::FETCH_ASSOC); }
    catch (Exception $e) {
        $it = $db->prepare("SELECT oi.product_id, oi.quantity, oi.unit_price, oi.subtotal, COALESCE(i.item_name,'Item') AS item_name FROM order_items oi LEFT JOIN inventory i ON i.item_id = oi.product_id WHERE oi.order_id = :id ORDER BY oi.product_id ASC");
        $it->execute([':id'=>$order_id]); $items = $it->fetchAll(PDO::FETCH_ASSOC);
    }
    $subtotal = 0; foreach ($items as $r) $subtotal += (float)$r['subtotal'];
    echo json_encode(['success'=>true,'order'=>$order,'items'=>$items,'subtotal'=>$subtotal,'item_count'=>count($items)]);
} catch (Exception $e) {
    error_log('walkin_receipt_backend: '.$e->getMessage());
    echo json_encode(['success'=>false,'error'=>'Database error']);
}
