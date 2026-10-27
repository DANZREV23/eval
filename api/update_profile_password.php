<?php
session_start();
require '../config/db.php';
require '../classes/SystemController.php';



$app = new SystemController($conn);



header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['auth_user']['id'])) {
    $userId     = $_SESSION['auth_user']['id'];
    $password   = $_POST['new_password'];

    // // Call the class method
    $result = $app->updateSelfProfilePassword($conn, $userId, $password);
    // var_dump($result); // Debugging line - remove after confirming data structure
    if ($result) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database update failed.']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
}