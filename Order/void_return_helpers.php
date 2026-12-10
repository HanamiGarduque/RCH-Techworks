<?php
require_once __DIR__ . '/../Notification/email.php';
// Order/void_return_helpers.php - shared logic for VOID and RETURN/REFUND.
// source 'pos'    => orders / order_items        (key = order_id)
// source 'online' => water_refills / water_refill_items (key = refill_id)

const RETURN_WINDOW_DAYS = 7;

function vr_tables(string $source): array {
    return $source === 'pos'
        ? ['hdr' => 'orders', 'itm' => 'order_items', 'key' => 'order_id']
        : ['hdr' => 'water_refills', 'itm' => 'water_refill_items', 'key' => 'refill_id'];
}

/** Verify the logged-in admin's password (system stores sha256; bcrypt also accepted). */
function vr_verify_admin_password(PDO $db, int $adminId, string $password): bool {
    if ($password === '') return false;
    $s = $db->prepare("SELECT password_hash FROM users WHERE user_id = ? AND role = 'admin' LIMIT 1");
    $s->execute([$adminId]);
    $h = trim((string)$s->fetchColumn());
    if ($h === '') return false;
    if (hash_equals($h, hash('sha256', $password))) return true;
    return (strlen($h) === 60 && $h[0] === '$') ? password_verify($password, $h) : false;
}

/** Load an order header + items. $forUpdate locks rows (call inside a transaction). */
function vr_load_order(PDO $db, string $source, $ref, bool $forUpdate = false, bool $byNumber = false): ?array {
    $t = vr_tables($source);
    $lock = $forUpdate ? ' FOR UPDATE' : '';
    if ($source === 'pos') {
        $sql = "SELECT o.order_id AS id, o.order_number, o.total_amount, o.voided_amount, o.refunded_amount,
                       o.order_status AS status, o.created_at, NULL AS delivery_datetime, NULL AS customer_id,
                       o.customer_name,
                       (DATE(o.created_at) = CURDATE()) AS is_today,
                       (NOW() <= DATE_ADD(o.created_at, INTERVAL 7 DAY)) AS in_window
                FROM orders o WHERE " . ($byNumber ? "o.order_number" : "o.order_id") . " = ? LIMIT 1" . $lock;
    } else {
        $sql = "SELECT r.refill_id AS id, r.order_number, r.total_amount, r.voided_amount, r.refunded_amount,
                       r.order_status AS status, r.created_at, r.delivery_datetime, r.user_id AS customer_id,
                       u.name AS customer_name,
                       (DATE(r.created_at) = CURDATE()) AS is_today,
                       (NOW() <= DATE_ADD(COALESCE(r.delivery_datetime, r.created_at), INTERVAL 7 DAY)) AS in_window
                FROM water_refills r LEFT JOIN users u ON u.user_id = r.user_id
                WHERE " . ($byNumber ? "r.order_number" : "r.refill_id") . " = ? LIMIT 1" . $lock;
    }
    $s = $db->prepare($sql);
    $s->execute([$ref]);
    $o = $s->fetch(PDO::FETCH_ASSOC);
    if (!$o) return null;

    $i = $db->prepare("SELECT x.item_id, x.product_id, x.quantity, x.unit_price, x.subtotal,
                              x.voided_quantity, x.returned_quantity,
                              inv.item_name, inv.category,
                              " . ($source === 'online' ? "x.gallon_size, x.gallon_type" : "NULL AS gallon_size, NULL AS gallon_type") . "
                       FROM {$t['itm']} x LEFT JOIN inventory inv ON inv.item_id = x.product_id
                       WHERE x.{$t['key']} = ? ORDER BY x.item_id" . $lock);
    $i->execute([$o['id']]);
    $items = $i->fetchAll(PDO::FETCH_ASSOC);

    $sum = 0.0;
    foreach ($items as $it) $sum += (float)$it['subtotal'];
    // POS totals can include tax; every line is scaled by total/sum(subtotal).
    $o['ratio'] = $sum > 0 ? ((float)$o['total_amount'] / $sum) : 1.0;
    foreach ($items as &$it) {
        $it['name'] = $it['item_name'] ?: 'Item';
        $it['is_service'] = ($it['category'] === 'services');
        $it['line_unit'] = round((float)$it['unit_price'] * $o['ratio'], 2);
    }
    unset($it);
    $o['items'] = $items;
    $o['source'] = $source;
    return $o;
}

/** Quantity of an item still available to void/return (reserves open return requests). */
function vr_available_qty(PDO $db, string $source, array $item): int {
    $s = $db->prepare("SELECT COALESCE(SUM(ri.quantity),0)
                       FROM order_return_items ri JOIN order_returns r ON r.return_id = ri.return_id
                       WHERE r.source = ? AND ri.source_item_id = ? AND r.status IN ('requested','approved')");
    $s->execute([$source, $item['item_id']]);
    $reserved = (int)$s->fetchColumn();
    return max(0, (int)$item['quantity'] - (int)$item['voided_quantity'] - (int)$item['returned_quantity'] - $reserved);
}

function vr_is_same_day(string $createdAt): bool {
    return date('Y-m-d', strtotime($createdAt)) === date('Y-m-d');
}

function vr_json(array $p): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: application/json');
    echo json_encode($p);
    exit;
}

function vr_notify(PDO $db, int $userId, string $title, string $msg, string $link): void {
    try {
        $db->prepare("INSERT INTO notifications (user_id, title, message, link, status, created_at)
                      VALUES (?, ?, ?, ?, 'unread', NOW())")->execute([$userId, $title, $msg, $link]);
    } catch (Throwable $e) { error_log('vr_notify: ' . $e->getMessage()); }
    // Customers also get an email (admins/riders do not - emailCustomerByUserId only sends to role=customer)
    try {
        if (preg_match('/#?(ORD[0-9A-Za-z]+|POS[0-9A-Za-z]+|RTN[0-9A-Za-z]+)/', $title . ' ' . $msg, $m)) { $ref = $m[1]; } else { $ref = ''; }
        emailCustomerByUserId($db, $userId, $ref, $title, $msg);
    } catch (Throwable $e) { error_log('vr_notify email: ' . $e->getMessage()); }
}

function vr_notify_admins(PDO $db, string $title, string $msg, string $link): void {
    try {
        foreach ($db->query("SELECT user_id FROM users WHERE role='admin'")->fetchAll(PDO::FETCH_COLUMN) as $aid)
            vr_notify($db, (int)$aid, $title, $msg, $link);
    } catch (Throwable $e) { error_log('vr_notify_admins: ' . $e->getMessage()); }
}
