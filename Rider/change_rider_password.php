<?php
require_once __DIR__ . '/../session.php';
redirectIfRoleMismatch('rider');
require_once '../Database/db_connection.php';

header('Content-Type: application/json');

$user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;
if (!$user_id) { echo json_encode(['success'=>false,'message'=>'Not logged in']); exit; }

$current = $_POST['current_password'] ?? '';
$new = $_POST['new_password'] ?? '';
$confirm = $_POST['confirm_password'] ?? '';

if ($current === '' || $new === '' || $confirm === '') {
    echo json_encode(['success'=>false,'message'=>'Please fill in all password fields.']); exit;
}
if (strlen($new) < 6) { echo json_encode(['success'=>false,'message'=>'New password must be at least 6 characters.']); exit; }
if ($new !== $confirm) { echo json_encode(['success'=>false,'message'=>'New password and confirm password do not match.']); exit; }
if ($new === $current) { echo json_encode(['success'=>false,'message'=>'New password must be different from current password.']); exit; }

$database = new Database();
$db = $database->getConnect();

try {
    $cols = [];
    foreach ($db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_ASSOC) as $row) $cols[] = $row['Field'];
    $passCol = in_array('password', $cols) ? 'password' : (in_array('pass', $cols) ? 'pass' : null);
    if (!$passCol) { echo json_encode(['success'=>false,'message'=>'Password column not found in users table.']); exit; }

    $stmt = $db->prepare("SELECT `$passCol` AS pw FROM users WHERE user_id = :uid LIMIT 1");
    $stmt->execute([':uid'=>$user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) { echo json_encode(['success'=>false,'message'=>'Account not found.']); exit; }

    $stored = (string)$row['pw'];
    $ok = false;
    if (password_verify($current, $stored)) $ok = true;
    elseif (hash_equals($stored, $current)) $ok = true;
    elseif (hash_equals($stored, md5($current))) $ok = true;

    if (!$ok) { echo json_encode(['success'=>false,'message'=>'Current password is incorrect.']); exit; }

    $hash = password_hash($new, PASSWORD_DEFAULT);
    $upd = $db->prepare("UPDATE users SET `$passCol` = :pw WHERE user_id = :uid");
    $upd->execute([':pw'=>$hash, ':uid'=>$user_id]);

    echo json_encode(['success'=>true,'message'=>'Password changed']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Database error: '.$e->getMessage()]);
}
?>