<?php
// Location/update_rider_location.php - RIDER GPS
// Matches REAL DB in water_delivery_system_3.sql:
// loc_history(rider_id, recorded_at) - NOT user_id / created_at
// map_location has NO UNIQUE on user_id - so we UPDATE first, INSERT if 0 rows
// rider_location_history DOES NOT EXIST - do NOT use it
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../Database/db_connection.php';
$db = new Database();
$conn = $db->getConnect();

$rider_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

$input = json_decode(file_get_contents('php://input'), true);
$lat = isset($input['latitude']) ? trim($input['latitude']) : null;
$lng = isset($input['longitude']) ? trim($input['longitude']) : null;
$post_user_id = isset($input['user_id']) ? intval($input['user_id']) : null;
$order_id = isset($input['order_id']) ? intval($input['order_id']) : 0;

$use_user_id = $rider_id ?: $post_user_id;
if (!$use_user_id || $lat === null || $lng === null || $lat === '' || $lng === '') {
    http_response_code(400);
    echo json_encode(['error' => 'missing data']);
    exit;
}

$lat_f = floatval($lat);
$lng_f = floatval($lng);

if ($lat_f < -90 || $lat_f > 90 || $lng_f < -180 || $lng_f > 180) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid coordinates']);
    exit;
}
if ($lat_f == 0 && $lng_f == 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid GPS fix (0,0)']);
    exit;
}

try {
<<<<<<< HEAD
    // 1. History - CORRECT columns for your DB
    $stmt = $conn->prepare("INSERT INTO loc_history (rider_id, latitude, longitude, recorded_at) VALUES (:uid, :lat, :lng, NOW())");
    $stmt->execute([':uid' => $use_user_id, ':lat' => $lat_f, ':lng' => $lng_f]);

    // 2. map_location - THIS IS WHAT Admin reads
    // Try UPDATE first (because no UNIQUE key, ON DUPLICATE KEY will not work)
    $stmt2 = $conn->prepare("UPDATE map_location SET latitude = :lat, longitude = :lng, updated_at = NOW() WHERE user_id = :uid");
    $stmt2->execute([':lat' => $lat_f, ':lng' => $lng_f, ':uid' => $use_user_id]);

    // If rider had no row yet, INSERT one
    if ($stmt2->rowCount() === 0) {
        $stmt3 = $conn->prepare("INSERT INTO map_location (user_id, latitude, longitude, created_at, updated_at) VALUES (:uid, :lat, :lng, NOW(), NOW())");
        $stmt3->execute([':uid' => $use_user_id, ':lat' => $lat_f, ':lng' => $lng_f]);
=======
    // 1. History table (kept)
    $stmt = $conn->prepare("INSERT INTO loc_history (user_id, latitude, longitude, created_at) VALUES (:uid, :lat, :lng, NOW())");
    $stmt->execute([':uid' => $use_user_id, ':lat' => $lat_f, ':lng' => $lng_f]);

    // 2. Per-order history (kept)
    if ($order_id > 0) {
        $stmt2 = $conn->prepare("INSERT INTO rider_location_history (order_id, latitude, longitude, timestamp) VALUES (:oid, :lat, :lng, NOW())");
        $stmt2->execute([':oid' => $order_id, ':lat' => $lat_f, ':lng' => $lng_f]);
    }

    // 3. LIVE position in map_location - what Admin / Customer pages read
    $chk = $conn->prepare("SELECT loc_id FROM map_location WHERE user_id = :uid LIMIT 1");
    $chk->execute([':uid' => $use_user_id]);
    if ($chk->fetch()) {
        $upd = $conn->prepare("UPDATE map_location SET latitude = :lat, longitude = :lng, updated_at = NOW() WHERE user_id = :uid");
        $upd->execute([':lat' => $lat_f, ':lng' => $lng_f, ':uid' => $use_user_id]);
    } else {
        $ins = $conn->prepare("INSERT INTO map_location (user_id, latitude, longitude, created_at, updated_at) VALUES (:uid, :lat, :lng, NOW(), NOW())");
        $ins->execute([':uid' => $use_user_id, ':lat' => $lat_f, ':lng' => $lng_f]);
>>>>>>> 069409fc6ddfd15ac70791e37635d7dee5011aee
    }

    echo json_encode(['success' => true, 'latitude' => $lat_f, 'longitude' => $lng_f]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}