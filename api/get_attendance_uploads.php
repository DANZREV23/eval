<?php
/**
 * api/get_attendance_uploads.php
 * Fetches and groups uploaded ledger packages filterable by year parameters.
 */
require_once '../config/db.php';
require_once '../classes/SystemController.php';

header('Content-Type: application/json');

// Ensure database connection instance is included here
// require_once '../config.php'; 

$filterYear = isset($_GET['filter_year']) ? (int)$_GET['filter_year'] : (int)date('Y');

try {
    // Query joins the parent table (attendance_uploads) with the child entries table (attendance_logs)
    $query = "SELECT 
                u.id AS upload_id,
                u.log_month,
                u.log_year,
                u.created_at,
                COUNT(l.id) AS row_count
              FROM attendance_monthly_uploads u
              LEFT JOIN daily_attendance_logs l ON u.id = l.upload_id
              WHERE u.log_year = ?
              GROUP BY u.id
              ORDER BY u.log_month DESC, u.created_at DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $filterYear);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    while ($row = $result->fetch_assoc()) {
        $monthName = date('F', mktime(0, 0, 0, (int)$row['log_month'], 1));
        
        $data[] = [
            'upload_id'  => (int)$row['upload_id'],
            'file_name'  => $monthName . "-" . $row['log_year'] . "-TimeLogsDataExport.csv",
            'month_name' => $monthName,
            'row_count'  => (int)$row['row_count']
        ];
    }

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'Pipeline extraction breakdown failure: ' . $e->getMessage()
    ]);
}