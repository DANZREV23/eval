<?php
require '../config/db.php';
require '../classes/SystemController.php';
$app = new SystemController($conn);

header('Content-Type: application/json');

$agentId = $_GET['agent_id'] ?? null;
$year = $_GET['eval_year'] ?? date('Y');
$agentName = $_GET['agent_name'] ?? 'Agent';
$dueType = $_GET['due_type'] ?? '';

if ($agentId) {
    $performance = $app->getWeightedPerformance($conn, $agentId, $year, $dueType);
    $result = $app->getPerformanceSummary($conn, $agentId, $year, $dueType);

    $attendanceAssestment = $app->getAgentAttendanceAssessment($conn, $agentId, $dueType);
    
    $groupedData = [];
    while ($row = $result->fetch_assoc()) {
        $groupedData[$row['evaluator_name']][] = $row;
    }

    echo json_encode([
        'success' => true,
        'agent_id' => $agentId,
        'agent_name' => $agentName,
        'performance' => $performance,
        'history' => $groupedData,
        'hr_attendance_assessment' => $attendanceAssestment
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Agent ID missing']);
}