<?php
session_start();
require '../config/db.php';
require '../classes/SystemController.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$app = new SystemController($conn);

// Read raw JSON input stream
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

// Fallback to $_POST if JSON payload is empty
if (!$data && !empty($_POST)) {
    $data = $_POST;
}

$assignmentId = isset($data['assignment_id']) ? (int)$data['assignment_id'] : 0;

if ($assignmentId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing question assignment ID.']);
    exit;
}

try {
    if ($app->unlinkQuestion($conn, $assignmentId)) {
        echo json_encode([
            'success' => true,
            'message' => 'Custom task unlinked successfully.',
            'assignment_id' => $assignmentId
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Database execution failed to unlink the assigned custom task.'
        ]);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit;