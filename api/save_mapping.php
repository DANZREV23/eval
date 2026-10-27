<?php
    // 1. ADD THIS TO SEE ERRORS - Remove once it works
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once('../config/db.php');
require_once('../classes/SystemController.php');

// Initialize Controller
$app = new SystemController($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $questionId = intval($_POST['question_id']);
    $mappingIds = $_POST['mapping_ids'] ?? [];

    if ($questionId > 0 && !empty($mappingIds)) {
        try {
            $conn->begin_transaction();

            // 1. (Optional) Clear old specific mappings for this question 
            // if you want the form to act as a "Sync" rather than just "Add"
            // $conn->query("DELETE FROM question_assignments WHERE question_id = $questionId");

            // 2. Prepare the Insert
            $stmt = $conn->prepare("INSERT IGNORE INTO question_assignments (question_id, mapping_id, category) VALUES (?, ?, 'Task')");

            foreach ($mappingIds as $mId) {
                $mId = intval($mId);
                $stmt->bind_param("ii", $questionId, $mId);
                $stmt->execute();
            }

            $conn->commit();
            header("Location: ../index.php?tab=question_mapper&status=mapped");
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            die("Mapping Protocol Failure: " . $e->getMessage());
        }
    } else {
        header("Location: ../index.php?tab=question_mapper&error=missing_data");
        exit;
    }
}
?>