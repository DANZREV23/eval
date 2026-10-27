<?php
require '../config/db.php';
require '../classes/SystemController.php';
$app = new SystemController($conn);

header('Content-Type: application/json');

$evalId = $_POST['delete_eval_id'] ?? null;

if ($evalId && $app->deleteEvaluationEntry($conn, $evalId)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Unable to revoke evaluation.']);
}