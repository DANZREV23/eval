<?php
    // 1. ADD THIS TO SEE ERRORS - Remove once it works
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once('../config/db.php');
require_once('../classes/SystemController.php');
require_once('../classes/SystemLogger.php');

// Initialize Controller
$app = new SystemController($conn);
// Ensure no stray HTML or spaces throw off the JSON encoding engine
ob_start();
header('Content-Type: application/json');

// Only proceed if it is a valid POST transaction
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Combine names cleanly
    $fullName = trim($_POST['first_name'] . ' ' . $_POST['middle_name'] . ' ' . $_POST['last_name']);

    // Call your upsert/add logic method (using our safe Option 2 controller adjustment from earlier)
    $result = $app->addUser(
        $conn, 
        $_POST['first_name'], 
        $_POST['middle_name'], 
        $_POST['last_name'], 
        $_POST['email'], 
        'Agent', 
        $_POST['position'], 
        $_POST['date_hired'], 
        $_POST['client_project'],
        null
    );
    if ($result['success']) {
        $newUserID = $result['inserted_id'];
        
        // Handle background administration audit log tracking
        $metaData = [
            'userId'         => $newUserID,
            'first_name'     => $_POST['first_name'],
            'middle_name'    => $_POST['middle_name'],
            'last_name'      => $_POST['last_name'],
            'email'          => $_POST['email'],
            'position'       => $_POST['position'],
            'date_hired'     => $_POST['date_hired'],
            'client_project' => $_POST['client_project'] ?? null
        ]; 
        
        $sessionUserId = $_SESSION['auth_user']['id'] ?? null;
        $userRole      = $_SESSION['auth_user']['role'] ?? null;

        $description = $result['action'] === 'restored' 
            ? "User profile restored from soft-deleted state." 
            : "New user profile created in the system.";
            
        Logger::log($conn, $sessionUserId, $userRole, 'addUser', 'Employee Management', $sessionUserId, $description, $metaData);

        // Determine the dynamic destination redirect path URL string
        $redirectUrl = isset($_POST['redirect_to_eval']) 
            ? 'index.php?tab=new_employee&new_user=true' 
            : 'index.php?tab=new_employee&status=success';

        // Clear output buffer safely and respond with structural data parameters
        ob_clean();
        echo json_encode([
            'success'     => true,
            'action'      => $result['action'], // 'created' or 'restored'
            'message'     => $result['message'],
            'redirect_to' => $redirectUrl
        ]);
        exit;
    } else {
        ob_clean();
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $result['message'] ?? 'Database transaction rejected.'
        ]);
        exit;
    }
}