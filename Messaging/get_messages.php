
<?php
ob_start();

header('Content-Type: application/json');
ini_set('display_errors', 0);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    require_once __DIR__ . '/../Database/db_connection.php';

    // Always identify the sender through the active session.
    $currentUserId = (int) ($_SESSION['id'] ?? 0);

    if ($currentUserId <= 0) {
        http_response_code(401);
        throw new Exception('No active session.');
    }

    $receiverId = (int) ($_GET['receiver_id'] ?? 0);
    $search = trim($_GET['search'] ?? '');

    if ($receiverId <= 0 || $receiverId === $currentUserId) {
        http_response_code(400);
        throw new Exception('Invalid receiver.');
    }

    $database = new Database();
    $db = $database->getConnect();

    // Confirm that the receiver exists.
    $checkUser = $db->prepare("
        SELECT user_id
        FROM users
        WHERE user_id = :receiver_id
        LIMIT 1
    ");

    $checkUser->execute([
        ':receiver_id' => $receiverId
    ]);

    if (!$checkUser->fetchColumn()) {
        http_response_code(404);
        throw new Exception('Receiver not found.');
    }

    // Retrieve ONLY messages between the logged-in user
    // and the selected receiver.
    $sql = "
        SELECT
            message_id,
            sender_id,
            receiver_id,
            message,
            image_path,
            created_at,
            is_read
        FROM messages
        WHERE (
            (sender_id = :current_sender
             AND receiver_id = :receiver_for_sent)

            OR

            (sender_id = :receiver_for_received
             AND receiver_id = :current_receiver)
        )
    ";

    $params = [
        ':current_sender' => $currentUserId,
        ':receiver_for_sent' => $receiverId,
        ':receiver_for_received' => $receiverId,
        ':current_receiver' => $currentUserId
    ];

    if ($search !== '') {
        $sql .= " AND message LIKE :search";
        $params[':search'] = '%' . $search . '%';
    }

    $sql .= " ORDER BY created_at ASC, message_id ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formattedMessages = [];

    foreach ($messages as $msg) {
        $formattedMessages[] = [
            'message_id' => (int) $msg['message_id'],
            'sender_id' => (int) $msg['sender_id'],
            'receiver_id' => (int) $msg['receiver_id'],
            'message' => $msg['message'],
            'image_path' => $msg['image_path'],
            'created_at' => $msg['created_at'],
            'is_read' => (int) $msg['is_read']
        ];
    }

    ob_clean();

    echo json_encode([
        'success' => true,
        'data' => $formattedMessages,
        'count' => count($formattedMessages)
    ]);

} catch (Throwable $e) {
    ob_clean();

    if (http_response_code() < 400) {
        http_response_code(500);
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'data' => []
    ]);
}

ob_end_flush();
?>