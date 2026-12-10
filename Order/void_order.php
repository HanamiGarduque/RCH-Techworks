<?php
// Order/void_order.php - ADMIN ONLY. Voids a whole sale or individual items (same day only).
//   action=load : returns items + eligibility
//   action=void : needs admin_password, items:[{item_id, qty}]
ob_start();
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('admin');
require_once __DIR__ . '/../Database/db_connection.php';
require_once __DIR__ . '/void_return_helpers.php';

$data   = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $data['action'] ?? '';
$source = $data['source'] ?? '';
$orderRef = $data['order_id'] ?? null;
$adminId  = (int)($_SESSION['id'] ?? 0);

if (!in_array($source, ['pos', 'online'], true) || !$orderRef) vr_json(['success' => false, 'message' => 'Invalid request.']);

function void_eligibility(array $o): array {
    if ($o['status'] === 'voided')    return [false, 'This order is already voided.'];
    if ($o['status'] === 'cancelled') return [false, 'This order was cancelled.'];
    if ($o['source'] === 'pos' && $o['status'] !== 'completed')
        return [false, 'Only completed POS sales can be voided.'];
    if ($o['source'] === 'online') {
        if ($o['status'] === 'pending') return [false, 'Pending orders must be cancelled, not voided.'];
        if (!in_array($o['status'], ['processed', 'delivered'], true))
            return [false, 'Only processed or delivered online orders can be voided.'];
    }
    if (!(int)$o['is_today']) return [false, 'Void is only allowed on the same day the order was made.'];
    return [true, ''];
}

try {
    $db = (new Database())->getConnect();
    $byNumber = !ctype_digit((string)$orderRef);

    if ($action === 'load') {
        $o = vr_load_order($db, $source, $orderRef, false, $byNumber);
        if (!$o) vr_json(['success' => false, 'message' => 'Order not found.']);
        [$ok, $why] = void_eligibility($o);
        $items = [];
        foreach ($o['items'] as $it) {
            $items[] = [
                'item_id' => (int)$it['item_id'], 'name' => $it['name'], 'unit_price' => (float)$it['unit_price'],
                'line_unit' => $it['line_unit'], 'quantity' => (int)$it['quantity'],
                'available' => vr_available_qty($db, $source, $it), 'is_service' => $it['is_service'],
            ];
        }
        vr_json(['success' => true, 'can_void' => $ok, 'message' => $why, 'order' => [
            'id' => (int)$o['id'], 'order_number' => $o['order_number'], 'total' => (float)$o['total_amount'],
            'voided' => (float)$o['voided_amount'], 'status' => $o['status']], 'items' => $items]);
    }

    if ($action !== 'void') vr_json(['success' => false, 'message' => 'Unknown action.']);

    if (!vr_verify_admin_password($db, $adminId, (string)($data['admin_password'] ?? '')))
        vr_json(['success' => false, 'message' => 'Incorrect admin password.']);

    $req = [];
    foreach (($data['items'] ?? []) as $r) {
        $q = (int)($r['qty'] ?? 0);
        if ($q > 0) $req[(int)$r['item_id']] = $q;
    }
    if (!$req) vr_json(['success' => false, 'message' => 'Select at least one item to void.']);

    $t = vr_tables($source);
    $db->beginTransaction();
    $o = vr_load_order($db, $source, $orderRef, true, $byNumber);
    if (!$o) { $db->rollBack(); vr_json(['success' => false, 'message' => 'Order not found.']); }
    [$ok, $why] = void_eligibility($o);
    if (!$ok) { $db->rollBack(); vr_json(['success' => false, 'message' => $why]); }

    $voidTotal = 0.0; $lines = [];
    foreach ($o['items'] as $it) {
        $id = (int)$it['item_id'];
        if (!isset($req[$id])) continue;
        $q = $req[$id];
        if ($q > vr_available_qty($db, $source, $it)) {
            $db->rollBack();
            vr_json(['success' => false, 'message' => "Cannot void {$q} x {$it['name']}: only " . vr_available_qty($db, $source, $it) . " available (some may be returned or have an open return request)."]);
        }
        $amount = round($it['line_unit'] * $q, 2);
        $voidTotal += $amount;
        $lines[] = [$it, $q, $amount];
    }
    $voidTotal = round($voidTotal, 2);
    if (!$lines) { $db->rollBack(); vr_json(['success' => false, 'message' => 'Selected items were not found in this order.']); }

    $updItem = $db->prepare("UPDATE {$t['itm']} SET voided_quantity = voided_quantity + ? WHERE item_id = ?");
    $inv     = $db->prepare("UPDATE inventory SET total_quantity = total_quantity + ? WHERE item_id = ? AND category <> 'services'");
    $logItem = $db->prepare("INSERT INTO order_void_items (void_id, source_item_id, product_id, item_name, quantity, unit_price, amount, restocked)
                             VALUES (?,?,?,?,?,?,?,?)");

    $db->prepare("INSERT INTO order_voids (source, order_id, order_number, voided_by, void_amount, is_full_void) VALUES (?,?,?,?,0,0)")
       ->execute([$source, $o['id'], $o['order_number'], $adminId]);
    $voidId = (int)$db->lastInsertId();

    foreach ($lines as [$it, $q, $amount]) {
        $updItem->execute([$q, $it['item_id']]);
        $restock = 0;
        if (!$it['is_service']) { $inv->execute([$q, $it['product_id']]); $restock = $inv->rowCount() > 0 ? 1 : 0; }
        $logItem->execute([$voidId, $it['item_id'], $it['product_id'], $it['name'], $q, $it['unit_price'], $amount, $restock]);
    }

    // Fully voided? (every unit voided or already returned)
    $chk = $db->prepare("SELECT COUNT(*) FROM {$t['itm']} WHERE {$t['key']} = ? AND quantity - voided_quantity - returned_quantity > 0");
    $chk->execute([$o['id']]);
    $full = ((int)$chk->fetchColumn() === 0);

    $newVoided = round((float)$o['voided_amount'] + $voidTotal, 2);
    $db->prepare("UPDATE {$t['hdr']} SET voided_amount = ?" . ($full ? ", order_status = 'voided'" : '') . " WHERE {$t['key']} = ?")
       ->execute([$newVoided, $o['id']]);
    $db->prepare("UPDATE order_voids SET void_amount = ?, is_full_void = ? WHERE void_id = ?")
       ->execute([$voidTotal, $full ? 1 : 0, $voidId]);

    $db->commit();

    if ($source === 'online' && $o['customer_id']) {
        vr_notify($db, (int)$o['customer_id'], "Order Voided - #{$o['order_number']}",
            ($full ? 'Your order' : 'Part of your order') . " #{$o['order_number']} was voided by the station (₱" . number_format($voidTotal, 2) . ').',
            'Customer/order_details.php?order_number=' . rawurlencode($o['order_number']));
    }
    vr_json(['success' => true, 'message' => ($full ? 'Order voided.' : 'Selected items voided.') . ' Inventory updated.',
             'void_amount' => $voidTotal, 'full' => $full]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('void_order.php: ' . $e->getMessage());
    vr_json(['success' => false, 'message' => 'An error occurred while voiding.']);
}
