<?php
/**
 * api/send_client_email.php - Asynchronous Mail Processing Service
 */

// 1. Session and Database Initialization
session_start();
require_once '../config/db.php';
require_once '../classes/SystemLogger.php';

// Manually include the files (No Composer Autoloader required!)
require '../phpmailer/Exception.php';
require '../phpmailer/PHPMailer.php';
require '../phpmailer/SMTP.php';

require '../classes/SystemController.php';

// Initialize the controller
$app = new SystemController($conn);

// 2. Access Guard Check
// Ensure only logged-in Supervisor users can access this execution pipeline
if (!isset($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] !== 'Supervisor') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized Access. Administrative validation failed.']);
    exit;
}

// 3. Request Method Verification
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed. Expected a secure POST request.']);
    exit;
}

// Set header response format explicitly to JSON for the AJAX receiver
header('Content-Type: application/json');

// 4. Capture and Sanitize Incoming POST Parameters
$agentId       = isset($_POST['agent_id']) ? (int)$_POST['agent_id'] : null;
$agentName     = isset($_POST['agent_name']) ? trim($_POST['agent_name']) : 'Employee';
$clientName    = isset($_POST['client_name']) ? trim($_POST['client_name']) : 'Valued Client';
$evaluationUrl = isset($_POST['evaluation_url']) ? trim($_POST['evaluation_url']) : null;
$client_id   = isset($_POST['client_id']) ? (int)$_POST['client_id'] : null;

// Ingest parameters safely
$task_ids      = $_POST['question_ids'] ?? [];
$custom_tasks  = $_POST['custom_tasks'] ?? [];

// Sanitize email inputs from incoming payload array
$rawEmails     = $_POST['client_email'] ?? [];
$clientEmails  = [];

if (is_array($rawEmails)) {
    foreach ($rawEmails as $email) {
        $cleanEmail = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
        if (filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            $clientEmails[] = $cleanEmail;
        }
    }
}

// 5. Data Validation Guard Layer
if (!$agentId || empty($clientEmails) || !$evaluationUrl) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Bad Request. Missing parameters or invalid client email configurations.']);
    exit;
}

$allMappingsResult = $conn->query("
    SELECT cam.id as mapping_id, c.name as client_name, a.name as agent_name 
    FROM client_agent_mapping cam
    JOIN users c ON cam.client_id = c.id
    JOIN users a ON cam.agent_id = a.id
    WHERE cam.agent_id = $agentId  AND cam.client_id = $client_id
    LIMIT 1
");

$allMappings = [];
while($m = $allMappingsResult->fetch_assoc()) { $allMappings[] = $m; }

if (!empty($allMappings)) {
    
    // =========================================================================
    // BRANCH 1: PROCESS THE ARRAY OF EXISTING CHOSEN TASK/QUESTION IDs
    // =========================================================================
    if (!empty($task_ids) && is_array($task_ids)) {
        
        // Prepare the lookup ledger mapping statement once
        $existing_stmt = $conn->prepare("INSERT INTO question_assignments (question_id, mapping_id, category) VALUES (?, ?, 'Task')");
        
        foreach ($task_ids as $t_id) {
            $t_id = filter_var($t_id, FILTER_VALIDATE_INT);
            if (!$t_id) continue; // Skip unexpected corrupted data structures
            
            // Map the existing task key row right to the agent profile sheet
            $existing_stmt->bind_param("ii", $t_id, $allMappings[0]['mapping_id']);
            $existing_stmt->execute();
        }
        $existing_stmt->close();
    }

    // =========================================================================
    // BRANCH 2: PROCESS THE ARRAY OF NEW DYNAMICALLY ADDED TEXT TASKS
    // =========================================================================
    if (!empty($custom_tasks) && is_array($custom_tasks)) {
        
        // Prepare queries once outside the text loop for optimal engine speed
        $task_stmt       = $conn->prepare("INSERT INTO questions (question_text, target_role, category) VALUES (?, 'Custom Task', 'Task')");
        $assignment_stmt = $conn->prepare("INSERT INTO question_assignments (question_id, mapping_id) VALUES (?, ?)");

        foreach ($custom_tasks as $task_text) {
            $task_text = trim($task_text);
            if (empty($task_text)) continue; // Skip empty repeater inputs safely

            // Save the raw text to generate a fresh master database question row
            $task_stmt->bind_param("s", $task_text);
            $task_stmt->execute();

            // CAPTURE THE LAST INSERTED ID GENERATED DURING THIS ITERATION
            $new_task_id = $conn->insert_id; 

            // Map the newly registered question row entry token directly to your mapping ledger
            if ($new_task_id) {
                $assignment_stmt->bind_param("ii", $new_task_id, $allMappings[0]['mapping_id']);
                $assignment_stmt->execute();
            }
        }
        $task_stmt->close();
        $assignment_stmt->close();
    }
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'System error: Active assignment map context missing.']);
    exit;
}

// Log execution track markers 
$emailMetaData = [
    'agentId' => $agentId,
    'agentName' => $agentName,
    'clientName' => $clientName,
    'clientEmails' => $clientEmails,
    'evaluationUrl' => $evaluationUrl
];
Logger::log($conn, $_SESSION['auth_user']['id'] ?? null, $_SESSION['auth_user']['role'] ?? null, 'sendClientEmail', 'Email Dispatch', $agentId, "Initiated performance evaluation email dispatch to multi-client setup.", $emailMetaData);

// Instantiate PHPMailer core configuration layers
$mail = new \PHPMailer\PHPMailer\PHPMailer(true);

try {
    // Compile matching direct action url parameters
    $systemAppUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI'], 2);

    // Instantiate PHPMailer via the newly created reusable factory method
    $mail = $app->getMailer();

    $mail->Subject = "Performance Evaluation Request: " . $agentName;

    $qrGenerationUrl = "https://quickchart.io/chart?cht=qr&chs=180x180&chl=" . urlencode($evaluationUrl) . "&choe=UTF-8&chld=L|2&centerImageUrl=" . urlencode("http://groundwork.org/eval/images/aov_templogo_2020.png") . "&centerImageSizeRatio=0.75";

    // --- HTML DESIGN LAYOUT ASSIGNMENT ---
    $mail->Body = "
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #334155; line-height: 1.6; margin: 0; padding: 0; background-color: #f8fafc; }
            .wrapper { max-width: 700px; margin: 40px auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
            .header { background-color: #0b0d17; padding: 32px; text-align: center; border-bottom: 4px solid #f4d068; }
            .header h2 { color: #ffffff; margin: 0; font-size: 18px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; }
            .content { padding: 40px; }
            .content p { margin: 0 0 16px 0; font-size: 14px; color: #475569; font-weight: 500; }
            .highlight { font-weight: 700; color: #0f172a; }
            .cycle-badge { background-color: #e07243; color: #ffffff; padding: 4px 12px; font-size: 11px; font-weight: 700; border-radius: 9999px; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 16px; }
            .score-table { width: 100%; border-collapse: collapse; margin: 24px 0; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
            .score-table th { background-color: #f0f2f5; color: #565d6d; font-size: 11px; font-weight: 700; text-transform: uppercase; padding: 10px 14px; text-align: left; }
            .score-table td { padding: 12px 14px; font-size: 13px; border-bottom: 1px solid #e2e8f0; color: #424856; font-weight: 600; }
            .score-table .final-row { background-color: #e07243; color: #ffffff !important; font-weight: 800; }
            .score-table .final-row td { color: #ffffff !important; }
            .cta-container { text-align: center; margin: 32px 0; }
            .cta-button { background-color: #e07243; color: #ffffff !important; padding: 14px 32px; text-decoration: none; font-size: 13px; font-weight: 700; border-radius: 10px; display: inline-block; letter-spacing: 0.5px; box-shadow: 0px 3px #f4d068; }
            .footer { background-color: #f8fafc; padding: 24px 40px; border-top: 1px dashed #e2e8f0; }
            .footer p { margin: 0; font-size: 11px; color: #94a3b8; line-height: 1.5; font-weight: 500; }
            .url-fallback { color: #6366f1; word-break: break-all; font-weight: 600; }
        </style>
    </head>
    <body>
        <div class='wrapper'>
            <div class='header'>
                <h2>Performance Evaluation Request</h2>
            </div>
            <div class='content'>
                <p>Dear <span class='highlight'>" . htmlspecialchars($clientName) . "</span>,</p>
                <p>As part of our commitment to maintaining service quality and operational excellence, Agents of Value requests your feedback regarding your assigned agent, <span class='highlight'>" . htmlspecialchars($agentName) . "</span>.</p>
                <p>Please take a moment to evaluate their performance for the current review cycle. Your insights are essential for tracking employee development and alignment with project milestones.</p>
                <div class='cta-container'>
                    <div class='qr-card' style='text-align: -webkit-center;'>
                        <div class='qr-image'>
                            <img src='" . $qrGenerationUrl . "' width='180' height='180' alt='Evaluation Access QR Code' style='display: block;'>
                        </div>
                        <span class='qr-caption'>📱 Scan with mobile camera to review instantly</span>
                    </div>
                    <br>
                    <a href='" . $evaluationUrl . "' target='_blank' class='cta-button' style='color: #ffffff;'>
                        Complete Performance Evaluation
                    </a>
                </div>
                <p>For security, this form is accessible securely without credentials. No account generation or system login is required.</p>
                <p>Thank you for your time and continued partnership.</p>
            </div>
            <div class='footer' style='display: -webkit-box; display: -ms-flexbox; display: flex; -webkit-box-align: start; -ms-flex-align: start; align-items: flex-start; gap: 16px;'>
                <!-- Left-aligned logo placeholder asset constraint -->
                <div style='-ms-flex-negative: 0; flex-shrink: 0;'>
                    <img src='assets/images/espc_logo.png' alt='Eversun Software Phil. Corp.' style='width: 90px; height: 90px; object-fit: contain; display: block;' width='90' height='90' />
                </div>
                
                <!-- Text body component mapping layout -->
                <div style='-webkit-box-flex: 1; -ms-flex-positive: 1; flex-grow: 1;'>
                    <p style='margin-top: 0; margin-bottom: 8px;'>
                        <strong>Security Notice:</strong> This link is strictly single-use and tied contextually to this assessment loop. It will lock automatically once submitted or expire after 14 days.
                    </p>
                    <p style='margin-bottom: 0;'>
                        If the button or QR code above does not load, copy and paste this URL into your browser:<br>
                        <span class='url-fallback'>" . $evaluationUrl . "</span>
                    </p>
                </div>
            </div>
        </div>
    </body>
    </html>";
    $mail->AltBody = "Hello {$clientName}. Please complete the performance review for {$agentName} by visiting this secure URL: {$evaluationUrl}";

    // --- TRANSMIT PROCESSING QUEUE (MULTI-RECIPIENTS LOOP) ---
    $successfulDispatches = [];
    
    foreach ($clientEmails as $emailAddress) {
        $mail->addAddress($emailAddress, $clientName);
        
        if ($mail->send()) {
            $successfulDispatches[] = $emailAddress;
        }
        
        // Clear recipient list immediately to avoid mixing data up on the next cycle
        $mail->clearAddresses();
    }

    if (ob_get_length()) ob_clean(); 
    
    echo json_encode([
        'success' => true,
        'message' => 'The invitations have been processed successfully. Dispatched to: ' . implode(', ', $successfulDispatches)
    ]);
    exit;

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An internal server system fault occurred: ' . $e->getMessage()]);
    exit;
}