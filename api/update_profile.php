<?php
session_start();
require '../config/db.php';
require '../classes/SystemController.php';



$app = new SystemController($conn);



header('Content-Type: application/json');
// var_dump(); // Debugging line - remove after confirming data structure
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['auth_user']['id'])) {
    $userId     = $_SESSION['auth_user']['id'];
    $first_name = $_POST['first_name'];
    $last_name  = $_POST['last_name'];
    $middle_name= $_POST['middle_name'];
    $email      = $_POST['email'];
    $password   = $_POST['new_password'];

    // // Call the class method
    $result = $app->updateSelfProfile($conn, $userId, $first_name, $middle_name, $last_name, $email, $password);

    if ($result) {
        // DIRECTLY UPDATE THE SESSION
        // Overwrite the old session values with the new ones from the form
        $_SESSION['auth_user']['first_name']  = $_POST['first_name'];
        $_SESSION['auth_user']['last_name']   = $_POST['last_name'];
        $_SESSION['auth_user']['middle_name'] = $_POST['middle_name'];
        $_SESSION['auth_user']['email']  = $_POST['email'];
        
        // If you use a combined 'name' field in your UI
        $_SESSION['auth_user']['name'] = trim($_POST['first_name'] . ' ' . $_POST['last_name']);
        echo json_encode(['success' => true]);
        //var_dump($_SESSION); // Debugging line - remove after confirming data structure
    } else {
        echo json_encode(['success' => false, 'message' => 'Database update failed.']);
    }
    // var_dump($_SESSION); // Debugging line - remove after confirming data structure
} else {
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
}