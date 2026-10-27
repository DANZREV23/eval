<?php
/**
 * api/get_notification_details.php
 * Fetches granular notification payload details from either 'notifications' or 'evaluation_notifications'.
 */

header('Content-Type: application/json');
require_once '../config/db.php';
require_once '../classes/SystemController.php';

$app = new SystemController($conn);

session_start();

if (!isset($_SESSION['auth_user'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$notifId = (int)($_GET['notif_id'] ?? 0);
$source  = trim($_GET['source'] ?? 'notifications'); // 'notifications' OR 'evaluation_notifications'

if ($notifId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid notification ID']);
    exit;
}

try {
    if ($source === 'evaluation_notifications') {
        $stmt = $conn->prepare("
            SELECT 
                en.id,
                en.agent_id,
                en.due_type AS reference_cycle,
                en.evaluation_year,
                en.created_at,
                'Pending Evaluation Alert' AS title,
                CONCAT('Evaluation review required for agent ', CONCAT_WS(' ', u.first_name, u.last_name), ' for ', en.due_type, ' cycle.') AS message,
                'evaluation_alert' AS notification_type,
                CONCAT_WS(' ', u.first_name, u.last_name) AS agent_name,
                'Evaluation System Table' AS origin
            FROM evaluation_notifications en
            LEFT JOIN users u ON en.agent_id = u.id
            WHERE en.agent_id = ?
            LIMIT 1
        ");
    } else {
        $stmt = $conn->prepare("
            SELECT 
                n.id,
                n.user_id AS agent_id,
                n.reference_cycle,
                n.eval_year,
                n.created_at,
                n.title,
                n.message,
                n.notification_type,
                COALESCE(CONCAT_WS(' ', u.first_name, u.last_name), 'System User') AS agent_name,
                'General Notifications Table' AS origin
            FROM notifications n
            LEFT JOIN users u ON n.user_id = u.id
            WHERE n.id = ?
            LIMIT 1
        ");
    }

    $stmt->bind_param("i", $notifId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();

    if ($data) {
        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Notification record not found']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}