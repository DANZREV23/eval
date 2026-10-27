<?php
require '../config/db.php';
require '../classes/SystemController.php';
$app = new SystemController($conn);

header('Content-Type: application/json');

$agentId = $_GET['agent_id'] ?? null;
$clientId = $_GET['client_id'] ?? null;

if (!$agentId || !$clientId) {
    echo json_encode(['success' => false, 'tasks' => [], 'message' => 'Agent ID or Client ID missing']);
    exit;
}else {
    $attendanceAssestment = $app->getActiveQuestionAssignmentsForUser($conn, $agentId, $clientId);

    echo json_encode([
        'success' => true,
        'agent_id' => $agentId,
        'client_id' => $clientId,
        'tasks' => $attendanceAssestment
    ]);
}