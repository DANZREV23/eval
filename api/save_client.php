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
    $date_hired = '2007-01-01 00:00:00'; // Default value for legacy records without a date_hired

    // Call your upsert/add logic method (using our safe Option 2 controller adjustment from earlier)
    $result = $app->addAdminUser(
        $conn, 
        $_POST['name'], 
        $_POST['email'], 
        $_POST['role'],
        $_POST['position'], 
        $date_hired,
        0
    );
    
    if ($result['success']) {
        $newUserID = $result['inserted_id'];
        
        // Handle background administration audit log tracking
        $metaData = [
            'userId'         => $newUserID,
            'name'           => $_POST['name'],
            'position'       => $_POST['position'],
            'email'          => $_POST['email'],
            'role'           => $_POST['role'],
            'empId'          => 0,   
        ]; 
        
        $sessionUserId = $_SESSION['auth_user']['id'] ?? null;
        $userRole      = $_SESSION['auth_user']['role'] ?? null;

        $description = $result['action'] === 'restored' 
            ? "User profile restored from soft-deleted state." 
            : "New user profile created in the system.";
            
        Logger::log($conn, $sessionUserId, $userRole, 'addUser', 'Employee Management', $sessionUserId, $description, $metaData);

        // Determine the dynamic destination redirect path URL string
        $redirectUrl = isset($_POST['redirect_to_eval']) 
            ? 'index.php?tab=clients' 
            : 'index.php?tab=clients&status=success';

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
            'message' => $result['message']
        ]);
        exit;
    }
}