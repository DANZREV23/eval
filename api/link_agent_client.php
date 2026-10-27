<?php

//link_agent_client.php 

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear unexpected output buffers and enforce JSON response
if (ob_get_length()) ob_clean();
header('Content-Type: application/json');

// Include database singleton connection parameters
require '../config/db.php';
require '../classes/SystemController.php';
$app = new SystemController($conn);

// Basic Authentication / Request guard layers
if (!isset($_SESSION['auth_user'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed.']);
    exit;
}

// 1. Ingest core operational form fields
$agent_id     = filter_var($_POST['agent_id'] ?? null, FILTER_VALIDATE_INT);
$client_id    = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
$client_name = trim($_POST['client_name'] ?? '');
$company_name= trim($_POST['company_name'] ?? '');
// $c_last_name  = trim($_POST['client_last_name'] ?? '');
$c_hire_date  = trim($_POST['client_hire_date'] ?? '');
$c_email      = filter_var($_POST['client_email'] ?? '', FILTER_VALIDATE_EMAIL);

if (!$agent_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'System Malfunction: Target agent identity is missing.']);
    exit;
}

// =========================================================================
// ANTI-DUPLICATION MIDDLEWARE CHECK: VERIFY IF AGENT IS ALREADY TIED UP
// =========================================================================
$check_stmt = $conn->prepare("SELECT id FROM client_agent_mapping WHERE agent_id = ? AND status != 'deleted' LIMIT 1");
$check_stmt->bind_param("i", $agent_id);
$check_stmt->execute();
$check_stmt->store_result();

if ($check_stmt->num_rows > 0) {
    $check_stmt->close();
    http_response_code(422); // Unprocessable Entity
    echo json_encode([
        'success' => false, 
        'message' => 'Mapping Restricted: This agent is already associated with an active client account.'
    ]);
    exit;
}
$check_stmt->close();

// Begin atomicity transaction wrap
$conn->begin_transaction();

try {
    // 2. Branch Logic: Decide between Existing Client vs. Registering New Client
    if (empty($client_id)) {
        // Validate requirements for registering a brand-new corporate client entity
        if (empty($client_name) || !$c_email) {
            throw new Exception("Please provide a valid client name and email to generate a new account entity.");
        }

        // Check if client email already exists in users table to prevent collision
        $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $email_check->bind_param("s", $c_email);
        $email_check->execute();
        $email_check->store_result();
        if ($email_check->num_rows > 0) {
            throw new Exception("The provided email address is already assigned to a user profile registry entry.");
        }
        $email_check->close();

        // Build a consolidated dynamic display name string matching your schema requirements
        $full_name = trim("$client_name");

        $default_pass = password_hash('password123', PASSWORD_DEFAULT);

        // Insert new client profile registry entry block
        $ins_client = $conn->prepare("INSERT INTO users (name, first_name, email, date_hired, role, position, password) VALUES (?, ?, ?, ?, 'Client', ?, ?)");
        $ins_client->bind_param("ssssss", $full_name, $full_name, $c_email, $c_hire_date, $company_name, $default_pass);
        $ins_client->execute();
        
        // Grab the newly created dynamic client identity key
        $client_id = $conn->insert_id;
        $ins_client->close();
    }

    // 3. Bind the Relationship Matrix
    $ins_mapping = $conn->prepare("INSERT INTO client_agent_mapping (client_id, agent_id) VALUES (?, ?)");
    $ins_mapping->bind_param("ii", $client_id, $agent_id);
    $ins_mapping->execute();
    $ins_mapping->close();

    // Commit changes safely to the database disk storage layer
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Relationship ledger mapping entry generated and locked successfully.'
    ]);
    exit;

} catch (Exception $e) {
    // Something broke down; roll back all table mutations safely to baseline state
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}