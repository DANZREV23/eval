<?php

// 1. ADD THIS TO SEE ERRORS - Remove once it works
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

session_start();
require_once '../config/db.php'; // Ensure this points correctly to your DB connection file

// Manually include the files (No Composer Autoloader required!)
require '../phpmailer/Exception.php';
require '../phpmailer/PHPMailer.php';
require '../phpmailer/SMTP.php';
require '../classes/SystemController.php';

// Initialize the controller
$app = new SystemController($conn);

// Inside api/submit_evaluation.php (Logical snippet)
$role = $_SESSION['auth_user']['role'];
$agentId = $_POST['selected_agent'];
$year = date('Y');
$manualCycle = $_POST['manual_cycle'] ?? null; // Optional manual cycle input

// 1. Security Check: Only logged-in users who aren't 'Agent' can submit
if (!isset($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] === 'Agent') {
    die("Unauthorized access.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $evaluatorId = $_SESSION['auth_user']['id'];
    $agentId = $_POST['selected_agent'] ?? null;
    $scores = $_POST['score'] ?? [];     // This is an array [question_id => value]
    $comments = $_POST['comment'] ?? []; // This is an array [question_id => text]
    $comments_general = $_POST['comment_general'] ?? '';
    $evaluation_conduct_rating = $_POST['conduct_category_overall_rating'] ?? '';
    $dueType = $_POST['due_type'] ?? null;
    $notificationId = $_POST['notif_id'] ?? null; // Optional notification ID for marking as read
    // var_dump($_POST); // Debugging line - remove after confirming data structure

    if ($role !== 'Client') {
        $check = $conn->prepare("SELECT e.id FROM evaluations e JOIN users u ON e.evaluator_id = u.id WHERE e.agent_id = ? AND u.role = ? AND YEAR(e.created_at) = ? AND e.evaluation_type = ?");
        $check->bind_param("isis", $agentId, $role, $year, $dueType);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            die("Error: This agent has already been evaluated by the $role department for this cycle.");
        }
    }

    if (!$agentId || empty($scores)) {
        die("Error: Missing agent selection or evaluation scores.");
    }

    // 2. Start Database Transaction
    // This ensures if one insert fails, nothing is saved (data integrity)
    $conn->begin_transaction();

    try {
        // 3. Insert the Main Evaluation Record
        $stmt = $conn->prepare("INSERT INTO evaluations (agent_id, evaluator_id, evaluation_type, comments, status) VALUES (?, ?, ?, ?, 'completed-".$role."')");
        $stmt->bind_param("iiss", $agentId, $evaluatorId, $dueType, $comments_general);
        $stmt->execute();
        
        $evaluationId = $conn->insert_id; // Get the ID of the evaluation we just created

        // 4. Insert the individual scores for each dynamic question
        $resStmt = $conn->prepare("INSERT INTO evaluation_results (evaluation_id, question_id, score, comment) VALUES (?, ?, ?, ?)");

        $evlr = $conn->prepare("INSERT INTO evaluation_rating (evaluation_id, score) VALUES (?, ?)");
        $evlr->bind_param("id", $evaluationId, $evaluation_conduct_rating);
        $evlr->execute();

        foreach ($scores as $questionId => $scoreValue) {
            $comment = $comments[$questionId] ?? '';
            
            // Clean inputs
            // $questionId = (int)$questionId;
            // $scoreValue = (int)$scoreValue;
            $questionId = (int)$questionId;
            $scoreValue = (float)$scoreValue;

            $resStmt->bind_param("iids", $evaluationId, $questionId, $scoreValue, $comment);
            $resStmt->execute();
        }

        // 4. Mark the notification as read (if provided) or update the evaluation_notifications table to reflect that this evaluation has been completed
        if ($notificationId) {
            $notifUpdateStmt = $conn->prepare("UPDATE evaluation_notifications SET is_evaluated = 1 WHERE id = ?");
            $notifUpdateStmt->bind_param("i", $notificationId);
            $notifUpdateStmt->execute();
        }else{
            $notifUpdateStmt = $conn->prepare("UPDATE evaluation_notifications SET is_evaluated = 1 WHERE id = ?");
            $notifUpdateStmt->bind_param("i", $notificationId);
            $notifUpdateStmt->execute();
        }

        // 5. Commit all changes to the database
        $conn->commit();

        // =========================================================================
        // NEW ADDITION: PHPMAILER AUTOMATED BATCH ALERT FOR SUPERVISORS
        // =========================================================================
        if ($role === 'HR') {
            // Fetch the evaluated Agent's name context parameter
            $agentQuery = $conn->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
            $agentQuery->bind_param("i", $agentId);
            $agentQuery->execute();
            $agentData = $agentQuery->get_result()->fetch_assoc();
            $agentQuery->close();
            
            $agentName = $agentData ? $agentData['name'] : 'Selected Employee';

            // Fetch all active accounts marked as Supervisors (Including ID for the notification link query mapping)
            $supQuery = $conn->prepare("SELECT sup.id, sup.name, sup.email
                                        FROM users AS u 
                                        LEFT JOIN as_agent_mapping AS aam ON u.id = aam.agent_id
                                        LEFT JOIN users AS sup ON aam.as_id = sup.id
                                        WHERE u.id = " . $agentId);
            $supQuery->execute();
            $supervisorsList = $supQuery->get_result();
            $supQuery->close();

            if ($supervisorsList && $supervisorsList->num_rows > 0) {
                // Compile matching direct action url parameters
                $systemAppUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI'], 2);
                $evaluationUrl = $systemAppUrl . "/index.php?tab=evaluate&target_agent=" . $agentId . "&manual_cycle=" . urlencode($dueType);

                // Instantiate PHPMailer via the newly created reusable factory method
                $mail = $app->getMailer();

                $mail->Subject = "Action Required: Scorecard Ready for Supervisor Review - " . $agentName;

                $qrGenerationUrl = "https://quickchart.io/chart?cht=qr&chs=180x180&chl=" . urlencode($evaluationUrl) . "&choe=UTF-8&chld=L|2&centerImageUrl=" . urlencode("http://groundwork.org/eval/images/aov_templogo_2020.png") . "&centerImageSizeRatio=0.75";

                // Prepare the secure system notification logger transaction parameters
                $currentYearIndex = (int)date('Y');
                $notifQuery = $conn->prepare("
                    INSERT INTO evaluation_notifications (evaluation_id, supervisor_id, agent_id, evaluation_year, due_type, evaluation_url, is_read, is_evaluated) 
                    VALUES (?, ?, ?, ?, ?, ?, 0, 0)
                    ON DUPLICATE KEY UPDATE evaluation_url = VALUES(evaluation_url), is_read = 0, is_evaluated = 0
                ");

                // --- TRANSMIT PROCESSING QUEUE (ALL REGISTERED SUPERVISORS) ---
                while ($supervisor = $supervisorsList->fetch_assoc()) {
                    $supId    = $supervisor['id'];
                    $supEmail = $supervisor['email'];
                    $supName  = $supervisor['name'];

                    // 🔥 NEW: Insert or reset the notification metrics row tracking mapping inside the database system
                    if ($notifQuery) {
                        $notifQuery->bind_param("iiiiss", $evaluationId, $supId, $agentId, $currentYearIndex, $dueType, $evaluationUrl);
                        $notifQuery->execute();
                    }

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
                            .wrapper .highlight { font-weight: 700; color: #0f172a; }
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
                                <h2>Supervisor Evaluation Pending</h2>
                            </div>
                            <div class='content'>
                                <p>Dear <span class='highlight'>" . htmlspecialchars($supName) . "</span>,</p>
                                <p>This is to inform you that the Human Resources department has completed their tracking entry metric validations for agent <span class='highlight'>" . htmlspecialchars($agentName) . "</span> regarding the active evaluation loop cycle (<strong>" . htmlspecialchars($dueType) . "</strong>).</p>
                                <p>As the next step in our quality consensus operations, the workspace parameters are now open for your structural Supervisor evaluation component entry.</p>
                                <div class='cta-container'>
                                    <div class='qr-card' style='text-align: -webkit-center;'>
                                        <div class='qr-image'>
                                            <img src='" . $qrGenerationUrl . "' width='180' height='180' alt='Evaluation Access QR Code' style='display: block;'>
                                        </div>
                                        <span class='qr-caption' style='font-size:11px; color:#94a3b8;'>📱 Scan with mobile camera to review instantly</span>
                                    </div>
                                    <br>
                                    <a href='" . $evaluationUrl . "' target='_blank' class='cta-button' style='color: #ffffff;'>
                                        Evaluate Assigned Agent
                                    </a>
                                </div>
                                <p>Please take a moment to complete your evaluation matrix. Your insights are essential for tracking employee development and alignment with project milestones.</p>
                                <p>Thank you for your time and continued leadership.</p>
                            </div>
                            <div class='footer' style='display: -webkit-box; display: -ms-flexbox; display: flex; -webkit-box-align: start; -ms-flex-align: start; align-items: flex-start; gap: 16px;'>
                                <!-- Dynamic left-aligned logo placeholder asset link -->
                                <div style='-ms-flex-negative: 0; flex-shrink: 0; padding: 0 10px'>
                                    <img src='assets/images/espc_logo.png' alt='Eversun Software Phil. Corp.' style='width: 90px; height: 90px; object-fit: contain; display: block;' width='90' height='90' />
                                </div>
                                
                                <!-- Text body content block -->
                                <div style='-webkit-box-flex: 1; -ms-flex-positive: 1; flex-grow: 1;'>
                                    <p style='margin-top: 0; margin-bottom: 8px;'>
                                        <strong>Confidentiality Notice:</strong> This link is contextually tied to this assessment loop. Please protect your system account credentials carefully.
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
                    
                    $mail->AltBody = "Hello {$supName}. HR has finished evaluating {$agentName} for the {$dueType} cycle. Please complete the supervisor review by visiting this secure URL: {$evaluationUrl}";

                    $mail->addAddress($supEmail, $supName);
                    
                    // Fire transmission silently to avoid breaking synchronous loop execution
                    try {
                        $mail->send();
                    } catch (Exception $mailError) {
                        // Suppress background mailing delivery exceptions to ensure redirection runs cleanly
                    }
                    
                    // Clear recipient list immediately to avoid mixing data up on the next cycle
                    $mail->clearAddresses();
                }

                if ($notifQuery) {
                    $notifQuery->close();
                }
            }
        }

        // Redirect back to summary with success message
        if($role === 'Supervisor') {
            header("Location: ../index.php?tab=evaluate&target_agent=$agentId&success=1");
            exit;
        }else{
            header("Location: ../index.php?tab=summary&success=1");
            exit;
        }
    } catch (Exception $e) {
        // Redirect back to summary with success message
        if($role === 'Supervisor') {
            header("Location: ../index.php?tab=evaluate&target_agent=$agentId&success=1&mail_error=1");
            exit;
        }else{
            header("Location: ../index.php?tab=summary&success=1");
            exit;
        }
        // // If anything goes wrong, undo everything
        // $conn->rollback();
        // echo "Submission failed: " . $e->getMessage();
    }
} else {
    header("Location: ../index.php");
    exit;
}