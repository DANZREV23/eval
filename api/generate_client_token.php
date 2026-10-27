<?php
/**
 * api/generate_client_token.php - Secure AJAX Token Engine Router (Multi-Client Enabled)
 */
session_start();
require_once '../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['auth_user']) || $_SESSION['auth_user']['role'] !== 'Supervisor') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized Administrator validation failure.']);
    exit;
}

$agentId     = $_POST['agent_id'] ?? null;
$clientId    = $_POST['client_id'] ?? null;
$manualCycle = $_POST['manual_cycle'] ?? null;

if (!$agentId) {
    echo json_encode(['success' => false, 'message' => 'Missing selected agent identifier.']);
    exit;
}

try {
    // 1. Generate secure tracking signatures
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+14 days')); // Token remains active for 2 weeks

    // 2. Map token dynamically into client_agent_mapping record
    if (!empty($clientId)) {
        // Specific client context
        $stmt = $conn->prepare("
            UPDATE client_agent_mapping 
            SET secure_token = ?, token_expires_at = ? 
            WHERE agent_id = ? AND client_id = ? AND status != 'deleted'
        ");
        $stmt->bind_param("ssii", $token, $expiresAt, $agentId, $clientId);
    } else {
        // Fallback for first mapped client if no client_id specified
        $stmt = $conn->prepare("
            UPDATE client_agent_mapping 
            SET secure_token = ?, token_expires_at = ? 
            WHERE agent_id = ? AND status != 'deleted'
            LIMIT 1
        ");
        $stmt->bind_param("ssi", $token, $expiresAt, $agentId);
    }

    $stmt->execute();

    if ($stmt->affected_rows === 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'Configuration Mismatch: No active client mapping was found for the selected agent. Please configure the Client-Agent assignment matrix before generating a token.'
        ]);
        exit;
    }

    // 3. Assemble and deploy domain link structure

    // 1. Detect Protocol (including reverse proxies/Cloudflare)
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $protocol = $isHttps ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];

    // 2. Extract path without query parameters & normalize separators
    $uriPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $baseDir = str_replace('\\', '/', dirname($uriPath, 2));
    $baseDir = rtrim($baseDir, '/'); // Remove trailing slash to prevent '//'

    // 3. Build URL parameters safely
    $params = http_build_query([
        'token' => $token,
        'evaluation_period' => $manualCycle
    ]);

    // 4. Clean Final URL
    $evaluationUrl = "{$protocol}{$host}{$baseDir}/api/client_evaluation.php?{$params}";

    echo json_encode([
        'success'        => true, 
        'client_id'      => $clientId,
        'evaluation_url' => $evaluationUrl
    ]);
    exit;

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}