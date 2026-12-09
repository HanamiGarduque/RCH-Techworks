<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('rider');
date_default_timezone_set('Asia/Manila');
header('Content-Type: application/json');
require_once '../Database/db_connection.php';

$database = new Database();
$db = $database->getConnect();
$rider_id = (int)($_SESSION['id'] ?? 0);

if (!$rider_id) { echo json_encode(['success'=>false,'error'=>'Not logged in']); exit; }

try {
    // --- COMPLETED: delivered by this rider ---
    $q = $db->prepare("SELECT COUNT(*) FROM water_refills WHERE rider_id = ? AND order_status = 'delivered'");
    $q->execute([$rider_id]); $completed = (int)$q->fetchColumn();

    // --- ACTIVE: still on rider's plate ---
    $q = $db->prepare("SELECT COUNT(*) FROM water_refills WHERE rider_id = ? AND order_status IN ('assigned','pickup_in_progress','picked_up','on_delivery','pickup_delayed','delivery_delayed')");
    $q->execute([$rider_id]); $active = (int)$q->fetchColumn();

    // --- PENDING: waiting for acceptance + waiting for pickup ---
    // assigned = waiting for Accept/Decline, pickup_in_progress = accepted, waiting for pickup
    $q = $db->prepare("SELECT COUNT(*) FROM water_refills WHERE rider_id = ? AND order_status IN ('assigned','pickup_in_progress')");
    $q->execute([$rider_id]); $pending = (int)$q->fetchColumn();

    // --- DECLINED: THIS is what was missing ---
    $declined = 0;
    try {
        $q = $db->prepare("SELECT COUNT(*) FROM rider_decline_logs WHERE rider_id = ? AND status = 'approved'");
        $q->execute([$rider_id]); $declined = (int)$q->fetchColumn();
    } catch (Exception $e) {
        $declined = 0; // table doesn't exist yet = 0 declines, don't crash
    }

    // --- COMPLETION RATE: declines pull it down ---
    // If you never declined, 100% if you completed at least 1, else 0%
    $decided = $completed + $declined;
    $completion_rate = $decided > 0 ? round(($completed / $decided) * 100) : 0;

    // --- RATING: starts 5.0, -0.2 per decline, floor 1.0 ---
    // So 1 decline = 4.8, 5 declines = 4.0, 10+ declines = 3.0
    $rating = $decided > 0 ? max(1.0, round(5.0 - ($declined * 0.2), 1)) : 5.0;
    // If you want rating to also drop on 0 completed but many declines, this already does it.

    // --- WEEKLY: delivered this week Mon-Sun ---
    // FIXED: Do NOT use delivered_at - that column doesn't exist reliably,
    // so the query threw an error and weekly always became [0,0,0,0,0,0,0].
    // Use delivery_datetime first (Admin-style, always exists),
    // then pickup_datetime, then updated_at, then created_at.
    $weekly = [0,0,0,0,0,0,0];
    $weekly_counts = [0,0,0,0,0,0,0];
    try {
        $q = $db->prepare("
                       SELECT DAYOFWEEK(COALESCE(delivery_datetime, pickup_datetime, created_at)) AS dow, COUNT(*) AS c
            FROM water_refills
            WHERE rider_id = ? AND order_status = 'delivered'
              AND YEARWEEK(COALESCE(delivery_datetime, pickup_datetime, created_at), 1) = YEARWEEK(CURDATE(), 1)
            GROUP BY dow
        ");
        $q->execute([$rider_id]);
        $max = 1;
        $raw = [];
        while ($row = $q->fetch(PDO::FETCH_ASSOC)) { $raw[(int)$row['dow']] = (int)$row['c']; $max = max($max, (int)$row['c']); }
        // MySQL DAYOFWEEK: 1=Sun, 2=Mon ... 7=Sat -> reorder to Mon..Sun
        $order = [2,3,4,5,6,7,1];
        foreach ($order as $i => $dow) {
            $count = $raw[$dow] ?? 0;
            $weekly_counts[$i] = $count;
            // Keep a minimum visible height if count > 0, so 1 delivery is not invisible
            $weekly[$i] = $count > 0 ? max(15, round(($count / $max) * 100)) : 0;
        }
    } catch (Exception $e) { $weekly = [0,0,0,0,0,0,0]; $weekly_counts = [0,0,0,0,0,0,0]; }

    echo json_encode([
        'success' => true,
        'completed' => $completed,
        'active' => $active,
        'pending' => $pending,
        'declined' => $declined,
        'rating' => $rating,
        'completion_rate' => $completion_rate,
        'weekly' => $weekly,
        'weekly_counts' => $weekly_counts,
        'achievements' => []
    ]);
} catch (Exception $e) {
    echo json_encode(['success'=>false,'error'=>$e->getMessage()]);
}