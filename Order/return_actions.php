<?php
// Order/return_actions.php - RETURN / REFUND API (customers + admin).
// JSON body for everything, except action=create_customer which is multipart (photos).
//   Customer: meta, eligible, create_customer, my_list, detail, cancel
//   Admin   : meta, lookup, create_walkin, list, detail, approve, reject, complete
ob_start();
require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/../Database/db_connection.php';
require_once __DIR__ . '/void_return_helpers.php';

const RETURN_REASONS = [
    'Received Damaged Item(s)'   => ['Damaged item', 'Product is defective or does not work', 'Leaking gallon / bottle', 'Broken or missing seal / cap'],
    'Received Incorrect Item(s)' => ['Wrong item received', 'Wrong size or gallon type', 'Wrong quantity delivered'],
    'Missing Part of the Order'  => ['Missing part of the order (e.g. faucet, cap)', 'Missing item or accessory', 'Fewer gallons than ordered'],
    'Water Quality Issue'        => ['Water is not clean (dirt or particles)', 'Water has a bad smell or taste', 'Water is cloudy or discolored'],
    'Others'                     => ['Others'],
];

$role = $_SESSION['role'] ?? '';
$uid  = (int)($_SESSION['id'] ?? 0);
if (!$uid || !in_array($role, ['admin', 'customer'], true)) vr_json(['success' => false, 'message' => 'Session expired. Please log in again.']);

$isMultipart = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
$data   = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
$action = $data['action'] ?? '';

function need_admin()    { global $role; if ($role !== 'admin')    vr_json(['success' => false, 'message' => 'Admin access only.']); }
function need_customer() { global $role; if ($role !== 'customer') vr_json(['success' => false, 'message' => 'Customer access only.']); }

/** Eligibility of an order for a new return. Returns [ok, message]. */
function return_eligibility(array $o): array {
    if ($o['status'] === 'voided' || $o['status'] === 'cancelled') return [false, 'This order was ' . $o['status'] . '.'];
    if ($o['source'] === 'online') {
        if ($o['status'] !== 'delivered') return [false, 'Only delivered orders can be returned.'];
        $ref = $o['delivery_datetime'] ?: $o['created_at'];
    } else {
        if ($o['status'] !== 'completed') return [false, 'Only completed sales can be returned.'];
        $ref = $o['created_at'];
    }
    if (!(int)$o['in_window'])
        return [false, 'The ' . RETURN_WINDOW_DAYS . '-day return window has passed.'];
    return [true, ''];
}

function items_payload(PDO $db, string $source, array $o): array {
    $out = [];
    foreach ($o['items'] as $it) {
        $out[] = ['item_id' => (int)$it['item_id'], 'name' => $it['name'], 'quantity' => (int)$it['quantity'],
                  'unit_price' => (float)$it['unit_price'], 'line_unit' => $it['line_unit'],
                  'available' => vr_available_qty($db, $source, $it), 'is_service' => $it['is_service']];
    }
    return $out;
}

function validate_reason(string $cat, string $reason, string $desc): ?string {
    if (!isset(RETURN_REASONS[$cat]) || !in_array($reason, RETURN_REASONS[$cat], true)) return 'Please select a valid reason.';
    if (($reason === 'Others' || $cat === 'Others') && mb_strlen(trim($desc)) < 5) return 'Please describe the problem.';
    return null;
}

/** Build return items from [{item_id, qty}] against a locked order. Returns [rows, refundTotal] or throws. */
function build_return_items(PDO $db, array $o, array $reqItems): array {
    $req = [];
    foreach ($reqItems as $r) { $q = (int)($r['qty'] ?? 0); if ($q > 0) $req[(int)($r['item_id'] ?? 0)] = $q; }
    if (!$req) throw new RuntimeException('Select at least one item to return.');
    $rows = []; $total = 0.0;
    foreach ($o['items'] as $it) {
        $id = (int)$it['item_id'];
        if (!isset($req[$id])) continue;
        $avail = vr_available_qty($db, $o['source'], $it);
        if ($req[$id] > $avail) throw new RuntimeException("Only {$avail} x {$it['name']} can still be returned.");
        $amt = round($it['line_unit'] * $req[$id], 2);
        $total += $amt;
        $rows[] = [$it, $req[$id], $amt];
    }
    if (!$rows) throw new RuntimeException('Selected items were not found in this order.');
    return [$rows, round($total, 2)];
}

function insert_return(PDO $db, array $o, array $f, array $rows, float $refund): int {
    $num = null;
    for ($try = 0; $try < 5; $try++) {
        $candidate = 'RTN' . date('ymd') . random_int(1000, 9999);
        $c = $db->prepare('SELECT 1 FROM order_returns WHERE return_number = ?'); $c->execute([$candidate]);
        if (!$c->fetch()) {
            $num = $candidate;
            break;
        }
    }
    if ($num === null) throw new RuntimeException('Could not generate a unique return number.');
    $db->prepare("INSERT INTO order_returns (return_number, source, order_id, order_number, customer_id, customer_name, request_type,
                    category, reason, description, resolution, status, refund_amount, receipt_checked, admin_id, approved_at)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
       ->execute([$num, $o['source'], $o['id'], $o['order_number'], $o['customer_id'], $o['customer_name'], $f['request_type'],
                  $f['category'], $f['reason'], $f['description'], $f['resolution'], $f['status'],
                  $f['resolution'] === 'refund' ? $refund : 0, $f['receipt_checked'] ?? 0, $f['admin_id'] ?? null,
                  $f['status'] === 'approved' ? date('Y-m-d H:i:s') : null]);
    $rid = (int)$db->lastInsertId();
    $ins = $db->prepare("INSERT INTO order_return_items (return_id, source_item_id, product_id, item_name, quantity, unit_price, amount, item_condition)
                         VALUES (?,?,?,?,?,?,?,?)");
    foreach ($rows as [$it, $q, $amt])
        $ins->execute([$rid, $it['item_id'], $it['product_id'], $it['name'], $q, $it['unit_price'], $amt, $it['is_service'] ? 'not_applicable' : 'pending']);
    return $rid;
}

/** Finalise an approved return: update stock/damaged, mark items returned, record refund. Runs inside caller's transaction. */
function complete_return(PDO $db, int $returnId, array $conditions, int $adminId): array {
    $s = $db->prepare('SELECT * FROM order_returns WHERE return_id = ? FOR UPDATE'); $s->execute([$returnId]);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    if (!$r) throw new RuntimeException('Return not found.');
    if ($r['status'] !== 'approved') throw new RuntimeException('Only approved returns can be completed.');

    $o = vr_load_order($db, $r['source'], $r['order_id'], true);
    if (!$o) throw new RuntimeException('Original order not found.');
    $t = vr_tables($r['source']);

    $its = $db->prepare('SELECT * FROM order_return_items WHERE return_id = ?'); $its->execute([$returnId]);
    $byId = [];
    foreach ($o['items'] as $it) $byId[(int)$it['item_id']] = $it;

    $updItem = $db->prepare("UPDATE {$t['itm']} SET returned_quantity = returned_quantity + ? WHERE item_id = ?");
    $setCond = $db->prepare('UPDATE order_return_items SET item_condition = ?, restocked = ? WHERE return_item_id = ?');
    $restock = $db->prepare("UPDATE inventory SET total_quantity = total_quantity + ? WHERE item_id = ? AND category <> 'services'");
    $damage  = $db->prepare("UPDATE inventory SET damaged_quantity = damaged_quantity + ? WHERE item_id = ? AND category <> 'services'");
    $deduct  = $db->prepare("UPDATE inventory SET total_quantity = total_quantity - ? WHERE item_id = ? AND category <> 'services' AND total_quantity >= ?");

    foreach ($its->fetchAll(PDO::FETCH_ASSOC) as $ri) {
        $src = $byId[(int)$ri['source_item_id']] ?? null;
        if (!$src) throw new RuntimeException('An item of this return no longer exists in the order.');
        $q = (int)$ri['quantity'];
        if ($q > (int)$src['quantity'] - (int)$src['voided_quantity'] - (int)$src['returned_quantity'])
            throw new RuntimeException("{$ri['item_name']} was already voided/returned.");

        if ($src['is_service']) { $cond = 'not_applicable'; $stocked = 0; }
        else {
            $cond = $conditions[(int)$ri['return_item_id']] ?? '';
            if (!in_array($cond, ['resellable', 'damaged'], true))
                throw new RuntimeException("Choose Resellable or Damaged for {$ri['item_name']}.");
            $stocked = 0;
            if ($cond === 'resellable') { $restock->execute([$q, $ri['product_id']]); $stocked = 1; }
            else                        { $damage->execute([$q, $ri['product_id']]); }
            if ($r['resolution'] === 'replacement') {      // customer gets a fresh unit from stock
                $deduct->execute([$q, $ri['product_id'], $q]);
                if ($deduct->rowCount() === 0) throw new RuntimeException("Not enough stock to replace {$ri['item_name']}.");
            }
        }
        $setCond->execute([$cond, $stocked, $ri['return_item_id']]);
        $updItem->execute([$q, $ri['source_item_id']]);
    }

    if ($r['resolution'] === 'refund' && (float)$r['refund_amount'] > 0)
        $db->prepare("UPDATE {$t['hdr']} SET refunded_amount = refunded_amount + ? WHERE {$t['key']} = ?")->execute([$r['refund_amount'], $o['id']]);

    $db->prepare("UPDATE order_returns SET status='completed', completed_at = NOW(), admin_id = ? WHERE return_id = ?")->execute([$adminId, $returnId]);
    return $r;
}

function notify_customer_return(PDO $db, array $r, string $title, string $msg): void {
    if (!empty($r['customer_id']))
        vr_notify($db, (int)$r['customer_id'], $title, $msg, 'Customer/my_orders.php#returns');
}

try {
    $db = (new Database())->getConnect();

    if ($action === 'meta') vr_json(['success' => true, 'reasons' => RETURN_REASONS, 'window_days' => RETURN_WINDOW_DAYS]);

    // ---------------------------------------------------------------- CUSTOMER
    if ($action === 'eligible') {
        need_customer();
        $o = vr_load_order($db, 'online', (string)($data['order_number'] ?? ''), false, true);
        if (!$o || (int)$o['customer_id'] !== $uid) vr_json(['success' => false, 'message' => 'Order not found.']);
        [$ok, $why] = return_eligibility($o);
        vr_json(['success' => true, 'eligible' => $ok, 'message' => $why, 'order_number' => $o['order_number'],
                 'total' => (float)$o['total_amount'], 'items' => items_payload($db, 'online', $o)]);
    }

    if ($action === 'create_customer') {
        need_customer();
        $cat = trim($data['category'] ?? ''); $reason = trim($data['reason'] ?? ''); $desc = trim($data['description'] ?? '');
        $resolution = ($data['resolution'] ?? '') === 'replacement' ? 'replacement' : 'refund';
        if ($err = validate_reason($cat, $reason, $desc)) vr_json(['success' => false, 'message' => $err]);
        if (mb_strlen($desc) < 5) vr_json(['success' => false, 'message' => 'Please describe the problem you faced.']);

        // photos: required for customers, max 6, images only, 5MB each
        $files = [];
        if (!empty($_FILES['photos']['name'])) {
            foreach ((array)$_FILES['photos']['name'] as $i => $n) {
                if ($_FILES['photos']['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                $files[] = ['tmp' => $_FILES['photos']['tmp_name'][$i], 'err' => $_FILES['photos']['error'][$i], 'size' => $_FILES['photos']['size'][$i]];
            }
        }
        if (!$files) vr_json(['success' => false, 'message' => 'Please add at least one clear photo as proof.']);
        if (count($files) > 6) vr_json(['success' => false, 'message' => 'You can upload up to 6 photos only.']);
        $fi = new finfo(FILEINFO_MIME_TYPE); $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        foreach ($files as &$f) {
            if ($f['err'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) vr_json(['success' => false, 'message' => 'Each photo must be 5MB or smaller.']);
            $mime = $fi->file($f['tmp']);
            if (!isset($extMap[$mime]) || !@getimagesize($f['tmp'])) vr_json(['success' => false, 'message' => 'Only JPG, PNG or WEBP photos are allowed.']);
            $f['ext'] = $extMap[$mime];
        }
        unset($f);

        $items = json_decode($data['items'] ?? '[]', true) ?: [];
        $db->beginTransaction();
        $o = vr_load_order($db, 'online', (string)($data['order_number'] ?? ''), true, true);
        if (!$o || (int)$o['customer_id'] !== $uid) { $db->rollBack(); vr_json(['success' => false, 'message' => 'Order not found.']); }
        [$ok, $why] = return_eligibility($o);
        if (!$ok) { $db->rollBack(); vr_json(['success' => false, 'message' => $why]); }
        try { [$rows, $refund] = build_return_items($db, $o, $items); }
        catch (RuntimeException $e) { $db->rollBack(); vr_json(['success' => false, 'message' => $e->getMessage()]); }

        $rid = insert_return($db, $o, ['request_type' => 'customer', 'category' => $cat, 'reason' => $reason, 'description' => mb_substr($desc, 0, 2000),
                                       'resolution' => $resolution, 'status' => 'requested'], $rows, $refund);
        $dir = __DIR__ . '/../Uploads/returns';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $insM = $db->prepare('INSERT INTO order_return_media (return_id, file_path) VALUES (?,?)');
        $saved = [];
        foreach ($files as $f) {
            $name = "ret_{$rid}_" . bin2hex(random_bytes(6)) . '.' . $f['ext'];
            if (!move_uploaded_file($f['tmp'], "$dir/$name")) { foreach ($saved as $p) @unlink($p); $db->rollBack(); vr_json(['success' => false, 'message' => 'Could not save the photos. Please try again.']); }
            $saved[] = "$dir/$name";
            $insM->execute([$rid, "Uploads/returns/$name"]);
        }
        $db->commit();
        $num = $db->query("SELECT return_number FROM order_returns WHERE return_id = $rid")->fetchColumn();
        vr_notify_admins($db, 'New Return/Refund Request', "{$o['customer_name']} requested a return for order #{$o['order_number']} ($num).", 'Order/void_returns.php?tab=returns&return_id=' . $rid);
        vr_json(['success' => true, 'message' => 'Your return request was submitted.', 'return_number' => $num]);
    }

    if ($action === 'my_list') {
        need_customer();
        $s = $db->prepare("SELECT return_id, return_number, order_number, reason, resolution, status, refund_amount, admin_note, created_at
                           FROM order_returns WHERE customer_id = ? ORDER BY created_at DESC");
        $s->execute([$uid]);
        vr_json(['success' => true, 'returns' => $s->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($action === 'cancel') {
        need_customer();
        $u = $db->prepare("UPDATE order_returns SET status='cancelled' WHERE return_id = ? AND customer_id = ? AND status = 'requested'");
        $u->execute([(int)($data['return_id'] ?? 0), $uid]);
        vr_json($u->rowCount() ? ['success' => true, 'message' => 'Return request cancelled.'] : ['success' => false, 'message' => 'Only requests that are still waiting for review can be cancelled.']);
    }

    // -------------------------------------------------------- SHARED: detail
    if ($action === 'detail') {
        $s = $db->prepare('SELECT * FROM order_returns WHERE return_id = ?'); $s->execute([(int)($data['return_id'] ?? 0)]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r || ($role === 'customer' && (int)$r['customer_id'] !== $uid)) vr_json(['success' => false, 'message' => 'Return not found.']);
        $i = $db->prepare('SELECT ri.*, COALESCE(inv.category, "") AS category FROM order_return_items ri LEFT JOIN inventory inv ON inv.item_id = ri.product_id WHERE ri.return_id = ?');
        $i->execute([$r['return_id']]);
        $m = $db->prepare('SELECT file_path FROM order_return_media WHERE return_id = ? ORDER BY media_id'); $m->execute([$r['return_id']]);
        vr_json(['success' => true, 'return' => $r, 'items' => $i->fetchAll(PDO::FETCH_ASSOC), 'photos' => $m->fetchAll(PDO::FETCH_COLUMN)]);
    }

    // ------------------------------------------------------------------ ADMIN
    need_admin();

    if ($action === 'lookup') {
        $num = trim($data['order_number'] ?? '');
        if ($num === '') vr_json(['success' => false, 'message' => 'Enter the transaction/order number from the receipt.']);
        $o = vr_load_order($db, 'pos', $num, false, true) ?: vr_load_order($db, 'online', $num, false, true);
        if (!$o) vr_json(['success' => false, 'message' => 'No order found with that number.']);
        [$ok, $why] = return_eligibility($o);
        vr_json(['success' => true, 'eligible' => $ok, 'message' => $why, 'source' => $o['source'], 'order_number' => $o['order_number'],
                 'customer_name' => $o['customer_name'], 'date' => $o['created_at'], 'total' => (float)$o['total_amount'],
                 'items' => items_payload($db, $o['source'], $o)]);
    }

    if ($action === 'create_walkin') {
        $cat = trim($data['category'] ?? ''); $reason = trim($data['reason'] ?? ''); $desc = trim($data['description'] ?? '');
        $resolution = ($data['resolution'] ?? '') === 'replacement' ? 'replacement' : 'refund';
        if ($err = validate_reason($cat, $reason, $desc)) vr_json(['success' => false, 'message' => $err]);
        if (empty($data['receipt_checked'])) vr_json(['success' => false, 'message' => 'Please confirm that the customer presented the receipt (printed or emailed).']);
        $db->beginTransaction();
        $o = null;
        foreach (['pos', 'online'] as $src) { $o = vr_load_order($db, $src, trim($data['order_number'] ?? ''), true, true); if ($o) break; }
        if (!$o) { $db->rollBack(); vr_json(['success' => false, 'message' => 'Order not found.']); }
        [$ok, $why] = return_eligibility($o);
        if (!$ok) { $db->rollBack(); vr_json(['success' => false, 'message' => $why]); }
        try {
            [$rows, $refund] = build_return_items($db, $o, $data['items'] ?? []);
            $rid = insert_return($db, $o, ['request_type' => 'walk_in', 'category' => $cat, 'reason' => $reason, 'description' => mb_substr($desc, 0, 2000),
                                           'resolution' => $resolution, 'status' => 'approved', 'receipt_checked' => 1, 'admin_id' => $uid], $rows, $refund);
            $conds = [];
            $q = $db->prepare('SELECT return_item_id, source_item_id FROM order_return_items WHERE return_id = ?'); $q->execute([$rid]);
            $map = $data['conditions'] ?? [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $conds[(int)$row['return_item_id']] = $map[$row['source_item_id']] ?? '';
            complete_return($db, $rid, $conds, $uid);
        } catch (RuntimeException $e) { $db->rollBack(); vr_json(['success' => false, 'message' => $e->getMessage()]); }
        $db->commit();
        vr_json(['success' => true, 'message' => 'Return processed. Inventory updated.', 'refund' => $resolution === 'refund' ? $refund : 0]);
    }

    if ($action === 'list') {
        $st = $data['status'] ?? '';
        $sql = "SELECT r.return_id, r.return_number, r.order_number, r.source, r.customer_name, r.request_type, r.reason, r.resolution,
                       r.status, r.refund_amount, r.created_at,
                       (SELECT COALESCE(SUM(quantity),0) FROM order_return_items WHERE return_id = r.return_id) AS qty
                FROM order_returns r" . ($st ? ' WHERE r.status = ?' : '') . ' ORDER BY r.created_at DESC LIMIT 300';
        $s = $db->prepare($sql); $s->execute($st ? [$st] : []);
        vr_json(['success' => true, 'returns' => $s->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $note = trim($data['note'] ?? '');
        if ($action === 'reject' && $note === '') vr_json(['success' => false, 'message' => 'Please give a rejection reason.']);
        $db->beginTransaction();
        $s = $db->prepare('SELECT * FROM order_returns WHERE return_id = ? FOR UPDATE'); $s->execute([(int)($data['return_id'] ?? 0)]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['status'] !== 'requested') { $db->rollBack(); vr_json(['success' => false, 'message' => 'This request was already reviewed.']); }
        $res = in_array($data['resolution'] ?? '', ['refund', 'replacement'], true) ? $data['resolution'] : $r['resolution'];
        if ($action === 'approve') {
            $db->prepare("UPDATE order_returns SET status='approved', resolution=?, refund_amount = IF(?='refund', (SELECT COALESCE(SUM(amount),0) FROM order_return_items WHERE return_id = ?), 0),
                          admin_id=?, admin_note=?, approved_at=NOW() WHERE return_id=?")->execute([$res, $res, $r['return_id'], $uid, $note ?: null, $r['return_id']]);
        } else {
            $db->prepare("UPDATE order_returns SET status='rejected', admin_id=?, admin_note=? WHERE return_id=?")->execute([$uid, $note, $r['return_id']]);
        }
        $db->commit();
        notify_customer_return($db, $r, $action === 'approve' ? "Return Approved - {$r['return_number']}" : "Return Rejected - {$r['return_number']}",
            $action === 'approve' ? "Your return request for order #{$r['order_number']} was approved. We will " . ($res === 'refund' ? 'refund you in cash' : 'replace your order') . ' when the item is collected.'
                                  : "Your return request for order #{$r['order_number']} was rejected. Reason: $note");
        vr_json(['success' => true, 'message' => $action === 'approve' ? 'Return approved.' : 'Return rejected.']);
    }

    if ($action === 'complete') {
        $db->beginTransaction();
        try { $r = complete_return($db, (int)($data['return_id'] ?? 0), array_map('strval', $data['conditions'] ?? []), $uid); }
        catch (RuntimeException $e) { $db->rollBack(); vr_json(['success' => false, 'message' => $e->getMessage()]); }
        $db->commit();
        notify_customer_return($db, $r, "Return " . ($r['resolution'] === 'refund' ? 'Refunded' : 'Replaced') . " - {$r['return_number']}",
            $r['resolution'] === 'refund' ? "Your return for order #{$r['order_number']} is complete. Refund: ₱" . number_format((float)$r['refund_amount'], 2) . ' (cash).'
                                          : "Your return for order #{$r['order_number']} is complete. Your replacement has been arranged.");
        vr_json(['success' => true, 'message' => 'Return completed. Inventory updated.']);
    }

    vr_json(['success' => false, 'message' => 'Unknown action.']);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('return_actions.php: ' . $e->getMessage());
    vr_json(['success' => false, 'message' => 'An error occurred. Please try again.']);
}
