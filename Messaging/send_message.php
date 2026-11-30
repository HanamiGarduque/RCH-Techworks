
<?php
ob_start();

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$imagePath = null;
$uploadDir = null;

try {
    require_once __DIR__ . '/../Database/db_connection.php';

    // Sender must come from the logged-in session.
    $senderId = (int) ($_SESSION['id'] ?? 0);

    if ($senderId <= 0) {
        http_response_code(401);
        throw new Exception('No active session.');
    }

    $receiverId = (int) ($_POST['receiver_id'] ?? 0);
    $message = trim($_POST['message'] ?? '');

    if ($receiverId <= 0 || $receiverId === $senderId) {
        http_response_code(400);
        throw new Exception('Invalid receiver.');
    }

    if ($message === '' && empty($_FILES['image']['name'])) {
        http_response_code(400);
        throw new Exception('Please enter a message or attach an image.');
    }

    $database = new Database();
    $db = $database->getConnect();

    // Validate receiver account.
    $checkReceiver = $db->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = :receiver_id
          AND status = 'active'
        LIMIT 1
    ");

    $checkReceiver->execute([
        ':receiver_id' => $receiverId
    ]);

    if (!$checkReceiver->fetchColumn()) {
        http_response_code(404);
        throw new Exception('Receiver not found or inactive.');
    }

    // Validate and upload image if provided.
    if (
        isset($_FILES['image']) &&
        $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $file = $_FILES['image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Image upload failed.');
        }

        if ($file['size'] > 5 * 1024 * 1024) {
            throw new Exception('Image must not exceed 5MB.');
        }

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($file['tmp_name']);

        if (!isset($allowedTypes[$mimeType])) {
            throw new Exception('Only JPEG, PNG, GIF, and WebP are allowed.');
        }

        // Use one shared upload directory for all roles.
        $uploadDir = __DIR__ . '/../uploads/messages/';

        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new Exception('Unable to create image directory.');
            }
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
        $targetPath = $uploadDir . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new Exception('Unable to save image.');
        }

        // Relative path shared by Admin, Customer, and Rider.
        $imagePath = '../uploads/messages/' . $fileName;
    }

    // Insert using authenticated sender ID.
    $sql = "
        INSERT INTO messages
            (sender_id, receiver_id, message, image_path, created_at, is_read)
        VALUES
            (:sender_id, :receiver_id, :message, :image_path, NOW(), 0)
    ";

    $stmt = $db->prepare($sql);

    $stmt->execute([
        ':sender_id' => $senderId,
        ':receiver_id' => $receiverId,
        ':message' => $message,
        ':image_path' => $imagePath
    ]);

    $messageId = (int) $db->lastInsertId();

    ob_clean();

    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully.',
        'message_id' => $messageId,
        'image_path' => $imagePath,
        'created_at' => date('Y-m-d H:i:s')
    ]);

} catch (Throwable $e) {
    // Remove uploaded image if database insertion or another step fails.
    if ($imagePath !== null && $uploadDir !== null) {
        $fileToDelete = $uploadDir . basename($imagePath);

        if (is_file($fileToDelete)) {
            unlink($fileToDelete);
        }
    }

    ob_clean();

    if (http_response_code() < 400) {
        http_response_code(500);
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

ob_end_flush();
?>