<?php
// GallonOwnership/generate_transaction_QR.php
// NEW FILE - Transaction QR (1 per order) - KEEPS Gallon QR untouched
// Reuses EXACT same offline qr_build_png() from generate_QR.php (Version 2-M, ECC M, Mask 0)
// QR content = ONLY order_number, e.g. ORD179637091346211 (18 chars, safe for V2-M ~28 chars)
header('Content-Type: application/json');
require_once '../Database/db_connection.php';
$database = new Database();
$db = $database->getConnect();

$input = json_decode(file_get_contents('php://input'), true);
$orderNumber = trim($input['order_number'] ?? $_GET['order_number'] ?? $_POST['order_number'] ?? '');
if (empty($orderNumber)) { echo json_encode(['success'=>false,'message'=>'Missing order_number']); exit; }

// ---------- Pure-PHP QR Generator (Version 2, ECC M, Byte mode, Mask 0) - COPIED from generate_QR.php ----------
function qr_gf_tables(&$exp, &$log) {
    $exp = array_fill(0, 512, 0); $log = array_fill(0, 256, 0);
    $x = 1;
    for ($i = 0; $i < 255; $i++) { $exp[$i] = $x; $log[$x] = $i; $x <<= 1; if ($x & 0x100) $x ^= 0x11D; }
    for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
}
function qr_gf_mul($a, $b, $exp, $log) { if ($a == 0 || $b == 0) return 0; return $exp[$log[$a] + $log[$b]]; }
function qr_rs_gen($n, $exp, $log) {
    $g = [1];
    for ($i = 0; $i < $n; $i++) { $ng = array_fill(0, count($g) + 1, 0); $ng[0] = $g[0];
        for ($j = 1; $j < count($g); $j++) $ng[$j] = $g[$j] ^ qr_gf_mul($g[$j - 1], $exp[$i], $exp, $log);
        $ng[count($g)] = qr_gf_mul($g[count($g) - 1], $exp[$i], $exp, $log); $g = $ng; }
    return $g;
}
function qr_rs_encode($data, $n, $exp, $log) {
    $gen = qr_rs_gen($n, $exp, $log); $res = array_fill(0, $n, 0);
    foreach ($data as $d) { $f = $d ^ $res[0]; array_shift($res); $res[] = 0;
        for ($i = 0; $i < $n; $i++) $res[$i] ^= qr_gf_mul($gen[$i + 1], $f, $exp, $log); }
    return $res;
}
function qr_build_png($text) {
    qr_gf_tables($exp, $log);
    $bits = '0100' . str_pad(decbin(strlen($text)), 8, '0', STR_PAD_LEFT);
    for ($i = 0; $i < strlen($text); $i++) $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
    $bits .= '0000'; while (strlen($bits) % 8 !== 0) $bits .= '0';
    $data = []; while (strlen($bits) >= 8) { $data[] = bindec(substr($bits, 0, 8)); $bits = substr($bits, 8); }
    $pads = [0xEC, 0x11]; $pi = 0; while (count($data) < 28) { $data[] = $pads[$pi % 2]; $pi++; }
    $ecc = qr_rs_encode($data, 16, $exp, $log); $all = array_merge($data, $ecc);
    $bitstr = ''; foreach ($all as $c) $bitstr .= str_pad(decbin($c), 8, '0', STR_PAD_LEFT);
    $N = 25; $mat = array_fill(0, $N, array_fill(0, $N, null));
    $set = function($r, $c, $v) use (&$mat, $N) { if ($r >= 0 && $r < $N && $c >= 0 && $c < $N) $mat[$r][$c] = $v; };
    $finder = function($r0, $c0) use ($set, $N) {
        $pat = [[1,1,1,1,1,1,1],[1,0,0,0,0,0,1],[1,0,1,1,1,0,1],[1,0,1,1,1,0,1],[1,0,1,1,1,0,1],[1,0,0,0,0,0,1],[1,1,1,1,1,1,1]];
        for ($dr = 0; $dr < 7; $dr++) for ($dc = 0; $dc < 7; $dc++) $set($r0 + $dr, $c0 + $dc, $pat[$dr][$dc]);
        if ($r0 == 0 && $c0 == 0) { for ($i = 0; $i < 8; $i++) { $set(7, $i, 0); $set($i, 7, 0); } }
        if ($r0 == 0 && $c0 == $N - 7) { for ($i = 0; $i < 8; $i++) { $set(7, $N - 8 + $i, 0); $set($i, $N - 8, 0); } }
        if ($r0 == $N - 7 && $c0 == 0) { for ($i = 0; $i < 8; $i++) { $set($N - 8, $i, 0); $set($N - 8 + $i, 7, 0); } }
    };
    $finder(0, 0); $finder(0, $N - 7); $finder($N - 7, 0);
    for ($i = 8; $i < $N - 8; $i++) { $v = ($i % 2 == 0) ? 1 : 0; $set(6, $i, $v); $set($i, 6, $v); }
    for ($dr = -2; $dr <= 2; $dr++) for ($dc = -2; $dc <= 2; $dc++) $set(18 + $dr, 18 + $dc, (max(abs($dr), abs($dc)) != 1) ? 1 : 0);
    $set($N - 8, 8, 1);
    for ($i = 0; $i < 9; $i++) { if ($i != 6) { $set(8, $i, 0); $set($i, 8, 0); } }
    for ($i = 0; $i < 8; $i++) { $set(8, $N - 1 - $i, 0); $set($N - 1 - $i, 8, 0); }
    $idx = 0; $col = $N - 1; $up = true;
    while ($col > 0) { if ($col == 6) $col--; $rows = $up ? range($N - 1, 0, -1) : range(0, $N - 1);
        foreach ($rows as $r) { foreach ([$col, $col - 1] as $c) { if ($mat[$r][$c] === null) {
            $bit = ($idx < strlen($bitstr)) ? intval($bitstr[$idx]) : 0; $idx++; if (($r + $c) % 2 == 0) $bit ^= 1; $mat[$r][$c] = $bit; } } }
        $col -= 2; $up = !$up; }
    $fmt = '101010000010010';
    $pos1 = [[8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],[7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]];
    $pos2 = [[$N-1,8],[$N-2,8],[$N-3,8],[$N-4,8],[$N-5,8],[$N-6,8],[$N-7,8],[8,$N-8],[8,$N-7],[8,$N-6],[8,$N-5],[8,$N-4],[8,$N-3],[8,$N-2],[8,$N-1]];
    for ($i = 0; $i < 15; $i++) { $mat[$pos1[$i][0]][$pos1[$i][1]] = intval($fmt[$i]); $mat[$pos2[$i][0]][$pos2[$i][1]] = intval($fmt[$i]); }
    if (!function_exists('imagecreatetruecolor')) return null;
    $scale = 12; $margin = 4; $size = ($N + $margin * 2) * $scale;
    $img = imagecreatetruecolor($size, $size); $white = imagecolorallocate($img, 255, 255, 255); $black = imagecolorallocate($img, 0, 0, 0);
    imagefilledrectangle($img, 0, 0, $size, $size, $white);
    for ($r = 0; $r < $N; $r++) for ($c = 0; $c < $N; $c++) { if ($mat[$r][$c]) imagefilledrectangle($img, ($c + $margin) * $scale, ($r + $margin) * $scale, ($c + $margin + 1) * $scale - 1, ($r + $margin + 1) * $scale - 1, $black); }
    ob_start(); imagepng($img); $png = ob_get_clean(); imagedestroy($img); return $png;
}
// ---------- End copied QR generator ----------

$stmt = $db->prepare("SELECT transaction_qr_code, transaction_qr_image FROM water_refills WHERE order_number = :on LIMIT 1");
$stmt->execute([':on' => $orderNumber]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) { echo json_encode(['success'=>false,'message'=>'Order not found: '.$orderNumber]); exit; }
if (!empty($order['transaction_qr_image']) && file_exists(__DIR__ . '/' . $order['transaction_qr_image'])) {
    echo json_encode(['success'=>true,'code_value'=>$order['transaction_qr_code'],'image'=>$order['transaction_qr_image'],'already_exists'=>true,'source'=>'Existing Transaction QR']); exit;
}
$codeValue = $orderNumber;
$qrImageData = qr_build_png($codeValue);
if (!$qrImageData || strlen($qrImageData) < 500) { echo json_encode(['success'=>false,'message'=>'QR generator failed. Enable GD in php.ini: extension=gd, then restart Apache.']); exit; }
$folder = __DIR__ . '/qr_codes/';
if (!is_dir($folder)) mkdir($folder, 0755, true);
$filePath = $folder . 'QR-' . $codeValue . '.png';
$relativePath = 'qr_codes/' . basename($filePath);
file_put_contents($filePath, $qrImageData);
$u = $db->prepare("UPDATE water_refills SET transaction_qr_code = :cv, transaction_qr_image = :img WHERE order_number = :on LIMIT 1");
$u->execute([':cv'=>$codeValue, ':img'=>$relativePath, ':on'=>$orderNumber]);
echo json_encode(['success'=>true,'code_value'=>$codeValue,'image'=>$relativePath,'already_exists'=>false,'source'=>'Offline PHP QR']);
exit;
