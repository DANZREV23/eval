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

$agentId  = isset($_POST['agent_id']) ? (int)$_POST['agent_id'] : 0;
$clientId = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;
$taskText = isset($_POST['task_text']) ? trim($_POST['task_text']) : '';

if (empty($taskText) || $agentId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Task description and target agent ID are required.']);
    exit;
}

$conn->begin_transaction();

try {
    // 1. Call controller function to insert question and get the last inserted ID back
    $lastInsertedQuestionId = $app->addQuestion($conn, $taskText, 'Custom Task', 'Custom task assigned from employee view');

    if (!$lastInsertedQuestionId) {
        throw new Exception("Failed to insert custom task question record.");
    }

    // 2. Find target mapping_id in client_agent_mapping
    $mappingId = 0;
    if ($clientId > 0) {
        $stmtMap = $conn->prepare("SELECT id FROM client_agent_mapping WHERE agent_id = ? AND client_id = ? AND status != 'deleted' LIMIT 1");
        $stmtMap->bind_param("ii", $agentId, $clientId);
        $stmtMap->execute();
        $resMap = $stmtMap->get_result()->fetch_assoc();
        $stmtMap->close();
        if ($resMap) {
            $mappingId = (int)$resMap['id'];
        }
    }

    // Fallback if specific client mapping was not provided
    if ($mappingId <= 0) {
        $stmtMap = $conn->prepare("SELECT id FROM client_agent_mapping WHERE agent_id = ? AND status != 'deleted' LIMIT 1");
        $stmtMap->bind_param("i", $agentId);
        $stmtMap->execute();
        $resMap = $stmtMap->get_result()->fetch_assoc();
        $stmtMap->close();
        if ($resMap) {
            $mappingId = (int)$resMap['id'];
        }
    }

    // 3. Insert assignment mapping into question_assignments table using the returned question ID
    if ($mappingId > 0) {
        $stmtAssign = $conn->prepare("INSERT INTO question_assignments (mapping_id, question_id) VALUES (?, ?)");
        $stmtAssign->bind_param("ii", $mappingId, $lastInsertedQuestionId);
        $stmtAssign->execute();
        $stmtAssign->close();
    }

    $conn->commit();

    echo json_encode([
        'success'     => true,
        'message'     => 'Custom task created and assigned successfully.',
        'question_id' => $lastInsertedQuestionId,
        'task_text'   => $taskText,
        'mapping_id'  => $mappingId
    ]);
    exit;

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}