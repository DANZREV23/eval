<?php

session_start();
require_once '../config/db.php';
require_once '../classes/SystemController.php';

$app = new SystemController($conn);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$app = new SystemController($conn);

$conn->begin_transaction();

try {
    $input = json_decode(file_get_contents('php://input'), true);

    $userId = isset($input['user_id'])
        ? (int)$input['user_id']
        : 0;

    $action = strtolower(trim($input['action'] ?? ''));

    if ($userId <= 0) {
        throw new Exception('Invalid user ID.');
    }

    if (!in_array($action, ['add', 'remove'], true)) {
        throw new Exception('Invalid role action.');
    }

    $currentRole = $app->agentCurrentRole($conn, $userId);

    $roles = array_filter(
        array_map(
            'trim',
            explode(',', $currentRole)
        ),
        function ($role) {
            return $role !== '';
        }
    );

    $normalizedRoles = [];

    foreach ($roles as $role) {
        $key = strtolower($role);

        if (!isset($normalizedRoles[$key])) {
            $normalizedRoles[$key] = $role;
        }
    }

    $roles = array_values($normalizedRoles);

    /*
     * ADD TEAM LEADER
     */
    if ($action === 'add') {

        $hasTeamLeader = false;

        foreach ($roles as $role) {
            if (strcasecmp($role, 'Team Leader') === 0) {
                $hasTeamLeader = true;
                break;
            }
        }

        if (!$hasTeamLeader) {
            $roles[] = 'Client';
        }

        $message = 'Team Leader role added successfully.';

    }else {

        $roles = array_values(
            array_filter(
                $roles,
                function ($role) {
                    return strcasecmp($role, 'Client') !== 0;
                }
            )
        );

        $message = 'Team Leader role removed successfully.';
    }

    $newRole = implode(',', $roles);

    $app->updateAgentRole($conn, $userId, $newRole);


    $conn->commit();

    echo json_encode([
        'success'     => true,
        'message'     => $message,
        'user_id'     => $userId,
        'role' => $newRole
    ]);
    exit;

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}
