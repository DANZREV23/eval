<?php
/**
 * api/delete_attendance_upload.php
 * Handles cascade deletion of upload packets inside transaction boundaries safely.
 */

require_once '../config/db.php';
require_once '../classes/SystemController.php';

header('Content-Type: application/json');

// Ensure database connection instance is included here
// require_once '../config.php'; 

$uploadId = isset($_POST['remove_upload_id']) ? (int)$_POST['remove_upload_id'] : 0;

if (!$uploadId) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing target upload identification token.']);
    exit;
}

// Open atomic transaction state bounds
$conn->begin_transaction();

try {
    // 1. Purge dependent detail rows from the child sheet log ledger entries matrix
    $deleteLogsQuery = "DELETE FROM daily_attendance_logs WHERE upload_id = ?";
    $stmt1 = $conn->prepare($deleteLogsQuery);
    $stmt1->bind_param("i", $uploadId);
    $stmt1->execute();

    // 2. Purge the parent file assignment tracking line row context parameters
    $deleteUploadQuery = "DELETE FROM attendance_monthly_uploads WHERE id = ?";
    $stmt2 = $conn->prepare($deleteUploadQuery);
    $stmt2->bind_param("i", $uploadId);
    $stmt2->execute();

    // Commit changes synchronously
    $conn->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    // Rollback completely on unexpected constraint handshakes faults
    $conn->rollback();
    echo json_encode([
        'success' => false, 
        'message' => 'Database cascade operations dropped: ' . $e->getMessage()
    ]);
}