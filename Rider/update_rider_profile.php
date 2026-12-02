<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('rider');
require_once '../Database/db_connection.php';

header('Content-Type: application/json');

$user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;
if (!$user_id) { echo json_encode(['success'=>false,'message'=>'Not logged in']); exit; }

$name    = trim($_POST['name'] ?? '');
$email   = trim($_POST['email'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$plate   = trim($_POST['license_plate'] ?? '');
$vtype   = trim($_POST['vehicle_type'] ?? '');

if ($name === '' || $email === '' || $phone === '' || $address === '') {
    echo json_encode(['success'=>false,'message'=>'Please fill in name, email, phone and address.']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success'=>false,'message'=>'Please enter a valid email.']);
    exit;
}

$database = new Database();
$db = $database->getConnect();

try {
    $chk = $db->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :uid LIMIT 1");
    $chk->execute([':email'=>$email, ':uid'=>$user_id]);
    if ($chk->fetch()) { echo json_encode(['success'=>false,'message'=>'That email is already used by another account.']); exit; }

    // REAL schema from your get_rider_profile.php: user_id, name, email, phone_number, address
    $stmt = $db->prepare("UPDATE users SET name = :name, email = :email, phone_number = :phone, address = :address WHERE user_id = :uid");
    $stmt->execute([':name'=>$name, ':email'=>$email, ':phone'=>$phone, ':address'=>$address, ':uid'=>$user_id]);
    $_SESSION['name'] = $name;

    // Vehicle: only if you have a vehicle table, otherwise skip
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM);
    $tableNames = array_map(fn($r)=>strtolower($r[0]), $tables);
    foreach (['riders','rider_details','rider_profiles','vehicles','rider_vehicles'] as $t) {
        if (!in_array($t, $tableNames)) continue;
        $vcols = [];
        foreach ($db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $row) $vcols[] = $row['Field'];
        $fk = null;
        foreach (['user_id','rider_id','id'] as $cand) if (in_array($cand, $vcols)) { $fk = $cand; break; }
        if (!$fk) continue;
        $vmap = [];
        if ($plate !== '') {
            if (in_array('license_plate', $vcols)) $vmap['license_plate'] = $plate;
            elseif (in_array('plate_number', $vcols)) $vmap['plate_number'] = $plate;
            elseif (in_array('plate', $vcols)) $vmap['plate'] = $plate;
        }
        if ($vtype !== '') {
            if (in_array('vehicle_type', $vcols)) $vmap['vehicle_type'] = $vtype;
            elseif (in_array('vehicle', $vcols)) $vmap['vehicle'] = $vtype;
        }
        if (empty($vmap)) continue;
        $sets = []; $params = [':uid'=>$user_id];
        foreach ($vmap as $col => $val) { $sets[] = "`$col` = :$col"; $params[":$col"] = $val; }
        $db->prepare("UPDATE `$t` SET ".implode(', ', $sets)." WHERE `$fk` = :uid")->execute($params);
        break;
    }

    echo json_encode(['success'=>true, 'message'=>'Profile updated', 'name'=>$name]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Database error: '.$e->getMessage()]);
}
?>