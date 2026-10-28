<?php
ob_start();
session_start();
require __DIR__ . '/config/db.php';
require __DIR__ . '/classes/SystemController.php';
require __DIR__ . '/classes/SystemLogger.php';

// Initialize the controller
$app = new SystemController($conn);

// =========================================================================
// INTERCEPT REAL-TIME BACKEND NOTIFICATION STATUS DISMISSAL ALERTS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_notification_read'])) {
    header('Content-Type: application/json');
    
    $notificationId = (int)($_POST['notification_id'] ?? 0);
    $supervisorId = $_SESSION['auth_user']['id'] ?? 0;
    $userRole = $_SESSION['auth_user']['role'] ?? '';

    if (($notificationId > 0 && $supervisorId > 0) && $userRole === 'Supervisor') {
        $updateQuery = $conn->prepare("
            UPDATE evaluation_notifications 
            SET is_read = 1, is_evaluated = 1 
            WHERE id = ? AND (supervisor_id = ? OR ? = 'HR')
        ");
        $updateQuery->bind_param("iis", $notificationId, $supervisorId, $userRole);
        $updateQuery->execute();
        $updateQuery->close();
        
        echo json_encode(['status' => 'success', 'dismissed_id' => $notificationId]);
        exit;
    }

    if (($notificationId > 0 && $supervisorId > 0) && $userRole === 'HR') {
        $updateQuery = $conn->prepare("
            UPDATE notifications 
            SET is_read = 1 
            WHERE id = ?
        ");
        $updateQuery->bind_param("i", $notificationId);
        $updateQuery->execute();
        $updateQuery->close();
        
        echo json_encode(['status' => 'success', 'dismissed_id' => $notificationId]);
        exit;
    }
    
    echo json_encode(['status' => 'error', 'message' => 'Invalid structural payload criteria parameters.']);
    exit;
}

// =========================================================================
// REAL-TIME AJAX LIVE NOTIFICATION POLLING REFRESH ENDPOINT
// =========================================================================
if (isset($_GET['fetch_live_notifications_feed'])) {
    header('Content-Type: application/json');
    
    $supervisorId = $_SESSION['auth_user']['id'] ?? 0;
    $userRole = $_SESSION['auth_user']['role'] ?? '';
    if ($supervisorId <= 0) {
        echo json_encode(['unread_count' => 0, 'html' => '']);
        exit;
    }

    if ($userRole === 'HR' && method_exists($app, 'getAllHRNotifications')) {
        $allNotifications = $app->getAllHRNotifications($conn, $supervisorId);
    } else {
        $allNotifications = $app->getAllSupervisorNotifications($conn, $supervisorId);
    }
    
    $unreadCount = 0;
    foreach ($allNotifications as $n) {
        if ($n['is_read'] == 0) $unreadCount++;
    }

    ob_start();
    if (!empty($allNotifications)) {
        foreach ($allNotifications as $notif) {
            $tabName = "evaluate";
            $fallbackTargetUrl = "index.php?tab=" . $tabName . "&target_agent=" . $notif['agent_id'] . "&manual_cycle=" . urlencode($notif['due_type']) . "&notif_id=" . $notif['id'];
            
            $isUnread = ($notif['is_read'] == 0);
            $rowBgColor = $isUnread ? 'bg-orange-50/40 hover:bg-orange-50/70' : 'bg-white hover:bg-slate-50/80';
            $dotIndicator = $isUnread ? 'bg-[#e07243]' : 'bg-slate-300';

            $currentUserRole = $_SESSION['auth_user']['role'] ?? '';
            $isHrRole = ($currentUserRole === 'HR');
            ?>
            
                <a href="javascript:void(0);" 
                   data-notif-id="<?= $notif['id'] ?>"
                   data-unread="<?= $isUnread ? 'true' : 'false' ?>"
                   class="notification-item-row block p-3.5 transition-all <?= $rowBgColor ?>"
                   @click="notifyOpen = false;"
                   onclick="
                        event.preventDefault();
                        const targetId = this.getAttribute('data-notif-id');
                        const isItemUnread = this.getAttribute('data-unread') === 'true';
                        const isHR = <?= json_encode($isHrRole) ?>;

                        if (isItemUnread) {
                            $.post('index.php', { mark_notification_read: '1', notification_id: targetId });
                            this.setAttribute('data-unread', 'false');
                            this.classList.remove('bg-orange-50/40', 'hover:bg-orange-50/70');
                            this.classList.add('bg-white', 'hover:bg-slate-50/80');
                            $(this).find('.status-dot').removeClass('bg-[#e07243]').addClass('bg-slate-300');
                            
                            const badge = $('#notification-badge-count');
                            if (badge.length) {
                                let currentCount = parseInt(badge.text().trim(), 10) || 0;
                                currentCount--;
                                if (currentCount <= 0) {
                                    badge.remove();
                                    $('#notification-action-indicator').text('0 New');
                                } else {
                                    badge.text(currentCount);
                                    $('#notification-action-indicator').text(currentCount + ' New');
                                }
                            }
                        }

                        if (isHR) {
                            if (typeof openNotificationDetailsModal === 'function') {
                                openNotificationDetailsModal(targetId, 'notifications');
                            } else {
                                console.error('openNotificationDetailsModal is not defined');
                            }
                        } else {
                            window.location.href = '<?= $fallbackTargetUrl ?>';
                        }
                   ">
                    <div class="flex items-start gap-2.5">
                        <div class="status-dot w-2 h-2 rounded-full <?= $dotIndicator ?> mt-1.5 flex-shrink-0"></div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-700 leading-snug group-hover:text-[#e07243] transition-colors truncate">
                                <?= htmlspecialchars($notif['agent_name']) ?>
                            </p>
                            <p class="text-[10px] text-slate-400 font-medium mt-0.5">
                                Assigned Cycle: <span class="font-bold text-slate-600"><?= htmlspecialchars($notif['due_type']) ?></span>
                            </p>
                        </div>
                    </div>
                </a>
            <?php
        }
    } else {
        ?>
        <div class="p-6 text-center text-slate-400 flex flex-col items-center gap-2">
            <i data-lucide="check-circle" class="w-8 h-8 text-emerald-500 bg-emerald-50 p-1.5 rounded-full"></i>
            <p class="text-xs font-medium">All clear! No pending agent logs found.</p>
        </div>
        <?php
    }
    $renderedHtml = ob_get_clean();

    echo json_encode([
        'unread_count' => $unreadCount,
        'html' => $renderedHtml
    ]);
    exit;
}

// =========================================================================
// INTERCEPT CALENDAR LOG DATA QUERY FETCH REQUESTS
// =========================================================================
if (isset($_GET['fetch_calendar_logs'])) {
    header('Content-Type: application/json');
    
    $agentId = trim($_GET['agent_id'] ?? '');
    $month   = (int)($_GET['month'] ?? date('n'));
    $year    = (int)($_GET['year'] ?? date('Y'));
    
    if (empty($agentId)) {
        echo json_encode([]);
        exit;
    }
    
    $logQuery = $conn->prepare("
        SELECT 
            dal.id,
            dal.log_date,
            dal.attendance_status AS primary_status,
            GROUP_CONCAT(dai.infraction_type SEPARATOR ',') AS all_infractions
        FROM daily_attendance_logs dal
        LEFT JOIN daily_attendance_infractions dai ON dal.id = dai.attendance_log_id
        WHERE dal.user_id = ? AND MONTH(log_date) = ? AND YEAR(log_date) = ?
        GROUP BY dal.id, dal.log_date
    ");
    $logQuery->bind_param("sii", $agentId, $month, $year);
    $logQuery->execute();
    $rows = $logQuery->get_result()->fetch_all(MYSQLI_ASSOC);
    $logQuery->close();
    
    $calendarGridData = [];
    foreach ($rows as $row) {
        $dateKey = $row['log_date'];
        if (!empty($row['all_infractions'])) {
            $calendarGridData[$dateKey] = explode(',', $row['all_infractions']);
        } else {
            $calendarGridData[$dateKey] = [$row['primary_status']];
        }
    }
    
    echo json_encode($calendarGridData);
    exit;
}

// =========================================================================
// INTERCEPT BATCH ATTENDANCE UPLOADS
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['attendance_csv']) && isset($_POST['log_months'])) {
    header('Content-Type: application/json');
    
    $logYear = (int)$_POST['log_year'];
    $uploadedBy = $_SESSION['auth_user']['id'] ?? 1;
    $logMonths = $_POST['log_months'];
    $uploadedFiles = $_FILES['attendance_csv'];
    
    $successMessages = [];
    $conn->begin_transaction();
    
    try {
        foreach ($uploadedFiles['name'] as $i => $fileName) {
            if (empty($fileName)) continue;
            
            $assignedMonth = (int)$logMonths[$i];
            if ($assignedMonth < 1 || $assignedMonth > 12) {
                throw new Exception("Slot index $i has an invalid target month configuration.");
            }

            if ($uploadedFiles['error'][$i] !== UPLOAD_ERR_OK) {
                throw new Exception("File '$fileName' upload error code: " . $uploadedFiles['error'][$i]);
            }
            
            $filePath = $uploadedFiles['tmp_name'][$i];
            $fileHandle = fopen($filePath, 'r');
            if ($fileHandle === false) {
                throw new Exception("Failed to open file stream for '$fileName'.");
            }
            
            $headers = fgetcsv($fileHandle);
            if (!$headers) {
                fclose($fileHandle);
                continue;
            }
            
            $headers = array_map(function($h) { return trim($h, " \t\n\r\0\x0B\""); }, $headers);
            
            $dayColumns = [];
            foreach ($headers as $index => $headerTitle) {
                if (preg_match('/[A-Za-z]+\s+(\d+)/', $headerTitle, $matches)) {
                    $dayColumns[$index] = (int)$matches[1];
                }
            }
            
            if (empty($dayColumns)) {
                fclose($fileHandle);
                throw new Exception("No valid daily calendar columns found in '$fileName'.");
            }
            
            $metaQuery = "INSERT INTO attendance_monthly_uploads (log_month, log_year, uploaded_by) 
                          VALUES (?, ?, ?) 
                          ON DUPLICATE KEY UPDATE uploaded_by = VALUES(uploaded_by), id = LAST_INSERT_ID(id)";
            $stmtMeta = $conn->prepare($metaQuery);
            $stmtMeta->bind_param("iii", $assignedMonth, $logYear, $uploadedBy);
            $stmtMeta->execute();
            $uploadId = $conn->insert_id;
            $stmtMeta->close();
            
            $logInsertQuery = "INSERT INTO daily_attendance_logs (upload_id, user_id, log_date, attendance_status) 
                               VALUES (?, ?, ?, ?) 
                               ON DUPLICATE KEY UPDATE attendance_status = VALUES(attendance_status), upload_id = VALUES(upload_id)";
            $stmtLog = $conn->prepare($logInsertQuery);
            
            while (($row = fgetcsv($fileHandle)) !== false) {
                if (empty($row) || !isset($row[0])) continue;
                
                $employeeId = trim($row[0]);
                if ($employeeId === '' || $employeeId === 'EMPLOYEE ID') continue;
                
                foreach ($dayColumns as $colIndex => $dayNumber) {
                    if (!isset($row[$colIndex])) continue;
                    
                    $rawValue = strtoupper(trim($row[$colIndex]));
                    $formattedDate = sprintf("%04d-%02d-%02d", $logYear, $assignedMonth, $dayNumber);
                    
                    $trimmedRaw = trim($rawValue);
                    $codes = preg_split('/\s+/', $trimmedRaw);

                    $parsedStatus = [];
                    if (count(array_intersect($codes, ['HDL*', 'HD'])) > 0) { $parsedStatus[] = 'HDL*'; }
                    if (in_array('L', $codes, true)) { $parsedStatus[] = 'L'; }
                    if (in_array('UT', $codes, true)) { $parsedStatus[] = 'UT'; }

                    if (empty($parsedStatus)) {
                        if ($trimmedRaw === '* --' || $trimmedRaw === '*--' || $trimmedRaw === 'A') {
                            $parsedStatus[] = 'A';
                        } elseif (in_array('--', $codes, true)) {
                            $parsedStatus[] = '--';
                        } else {
                            $parsedStatus[] = 'P';
                        }
                    }

                    $primaryDisplayStatus = $parsedStatus[0];
                    $stmtLog->bind_param("isss", $uploadId, $employeeId, $formattedDate, $primaryDisplayStatus);
                    $stmtLog->execute();

                    $logIdQuery = $conn->prepare("SELECT id FROM daily_attendance_logs WHERE user_id = ? AND log_date = ?");
                    $logIdQuery->bind_param("ss", $employeeId, $formattedDate);
                    $logIdQuery->execute();
                    $logIdResult = $logIdQuery->get_result()->fetch_assoc();
                    $targetLogId = $logIdResult['id'] ?? null;
                    $logIdQuery->close();

                    if ($targetLogId) {
                        $deleteOldInfractions = $conn->prepare("DELETE FROM daily_attendance_infractions WHERE attendance_log_id = ?");
                        $deleteOldInfractions->bind_param("i", $targetLogId);
                        $deleteOldInfractions->execute();
                        $deleteOldInfractions->close();

                        if (!empty($parsedStatus)) {
                            $subQuery = $conn->prepare("INSERT INTO daily_attendance_infractions (attendance_log_id, infraction_type) VALUES (?, ?)");
                            foreach ($parsedStatus as $infraction) {
                                if ($infraction === 'P' || $infraction === '--') continue;
                                $subQuery->bind_param("is", $targetLogId, $infraction);
                                $subQuery->execute();
                            }
                            $subQuery->close();
                        }
                    }
                }
            }
            
            $stmtLog->close();
            fclose($fileHandle);
            
            $monthName = date('F', mktime(0, 0, 0, $assignedMonth, 1));
            $successMessages[] = "Mapped <strong>$fileName</strong> cleanly to <strong>$monthName $logYear</strong>.";
        }
        
        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => "<strong>Success! Package committed:</strong><br>" . implode('<br>', $successMessages)]);
        exit;
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}

// Helper component resolver for safe includes (prevents 500 crashes on Linux hosts)
function resolveComponentFile($tabKey) {
    $componentMap = [
        'evaluate'            => 'components/EvalForm.php',
        'questions'           => 'components/QuestionManager.php',
        'agent_task'          => 'components/QuestionMapper.php',
        'profile'             => 'components/Profile.php',
        'employee_evaluation' => 'components/EvalForm.php',
        'new_employee'        => 'components/EmployeeManager.php',
        'settings'            => 'components/Settings.php',
        'employee_list'       => 'components/ListOfEmployee.php',
        'users'               => 'components/UserManager.php',
        'clients'             => 'components/ClientManager.php',
        'assign_management'   => 'components/AssignmentManager.php',
        'attendance_logs'     => 'components/AttendanceLogs.php',
        'system_logs'         => 'components/SystemLogs.php',
        'evaluation_summary'  => 'components/EvaluationSummary.php',
        'evaluation'          => 'components/AgentSummary.php',
        'home'                => 'components/AgentSummary.php',
    ];

    $targetFile = $componentMap[$tabKey] ?? $componentMap['home'];
    $componentDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'components';
    $resolvedTargetFile = __DIR__ . DIRECTORY_SEPARATOR . str_replace(
        '/',
        DIRECTORY_SEPARATOR,
        $targetFile
    );

    if (is_file($resolvedTargetFile)) {
        return $resolvedTargetFile;
    }

    // Case-insensitive fallback lookup for Linux server filesystems
    if (is_dir($componentDirectory)) {
        $targetName = strtolower(basename($resolvedTargetFile));
        foreach (scandir($componentDirectory) as $f) {
            if (strtolower($f) === $targetName) {
                return $componentDirectory . DIRECTORY_SEPARATOR . $f;
            }
        }
    }

    return false;
}

// =========================================================================
// INTERCEPT AJAX ROUTER CALLS TO DELIVER RAWDOC SUB-COMPONENTS
// =========================================================================
if (isset($_GET['ajax_render']) && $_GET['ajax_render'] === '1') {
    $tab = $_GET['tab'] ?? 'home';
    $resolvedFile = resolveComponentFile($tab);

    if ($resolvedFile !== false) {
        try {
            include $resolvedFile;
        } catch (Throwable $e) {
            http_response_code(500);
            echo "<div class='p-6 bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl text-xs font-bold'>
                    <strong>Component Render Exception:</strong> " . htmlspecialchars($e->getMessage()) . "
                  </div>";
        }
    } else {
        http_response_code(404);
        echo "<div class='p-6 bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl text-xs font-bold'>
                Error: Component file for '{$tab}' not found on server.
              </div>";
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-[#e2e4eb]">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ESPC Dashboard | Evaluation System</title>
    
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/favicon.ico">

    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .sidebar-link-active {
            background-color: rgba(224, 114, 67, 0.12) !important;
            color: #ffffff !important;
            border-left: 4px solid #e07243;
            padding-left: 12px !important;
        }
        .sidebar-link-active i { color: #e07243 !important; }
        .sidebar-brand-glow {
            background: radial-gradient(circle at top center, rgba(253, 186, 116, 0.25) 0%, rgba(255, 255, 255, 0) 70%);
        }
        .animate-fade-in { animation: fadeIn 0.25s cubic-bezier(0.4, 0, 0.2, 1) forwards; }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        [x-cloak] { display: none !important; }
        .spinner-donut {
            width: 18px; height: 18px;
            border: 2px solid rgba(255,255,255,0.25);
            border-top-color: #ffffff;
            border-radius: 50%;
            animation: spinCircle 0.75s linear infinite;
            display: inline-block;
        }
        @keyframes spinCircle { to { transform: rotate(360deg); } }
    </style>
</head>

<body x-data="{ mobileMenuOpen: false }" class="min-h-screen text-[#424856] bg-[#f0f2f5] antialiased relative selection:bg-orange-500 selection:text-white">

    <div x-show="mobileMenuOpen" 
         x-transition:opacity
         x-cloak
         @click="mobileMenuOpen = false" 
         class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm z-40 lg:hidden">
    </div>

    <aside :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="w-72 bg-[#0b0d17] text-gray-400 flex flex-col fixed h-full shadow-2xl z-50 transition-transform duration-300 ease-in-out border-r border-slate-900">
        
        <div class="relative p-6 flex flex-col flex-1 overflow-y-auto">
            <div class="absolute top-0 left-0 right-0 h-32 sidebar-brand-glow pointer-events-none"></div>

            <div class="flex items-center justify-between mb-8 z-10">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-[#e07243] rounded-xl flex items-center justify-center text-white font-extrabold shadow-md shadow-orange-500/20 uppercase tracking-wider text-xs border-b-2 border-[#f4d068]">
                        <?= substr($app->user['role'], 0, 2) ?>
                    </div>
                    <div>
                        <h1 class="text-sm font-extrabold tracking-tight leading-none text-white uppercase">
                            ESPC <span class="text-[#e07243]">EVALUATION SYSTEM</span>
                        </h1>
                        <p class="text-[9px] text-[#7d675b] font-bold uppercase tracking-wider mt-1">Automated Tracking</p>
                    </div>
                </div>
                <button @click="mobileMenuOpen = false" class="lg:hidden text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-900 transition-colors cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            
            <nav class="space-y-1.5 z-10" @click="if(window.innerWidth < 1024) mobileMenuOpen = false">
                <div>
                    <a href="?tab=home" class="spa-nav-link group block">
                        <div class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-bold text-slate-300 hover:bg-slate-900/60 hover:text-white transition-all">
                            <i data-lucide="layout-dashboard" class="w-4 h-4 text-slate-400 group-hover:text-[#e07243] transition-colors"></i>
                            <span>Dashboard</span>
                        </div>
                    </a>
                    <hr class="my-4 border-slate-900">
                </div>
                
                <p class="px-4 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-2">Main Menu</p>
                
                <?php if ($app->hasAdminPower): ?>
                    <a href="?tab=new_employee" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'new_employee' ? 'sidebar-link-active' : '' ?>" data-tab="new_employee">
                        <i data-lucide="user-plus" class="w-4 h-4"></i> Create New Account
                    </a>
                    <a href="?tab=employee_list" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'employee_list' ? 'sidebar-link-active' : '' ?>" data-tab="employee_list">
                        <i data-lucide="users" class="w-4 h-4"></i> List of Employees
                    </a>
                <?php endif; ?>
                
                <?php if ($app->hasEntryPower): ?>
                    <a href="?tab=employee_evaluation" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'employee_evaluation' ? 'sidebar-link-active' : '' ?>" data-tab="employee_evaluation">
                        <i data-lucide="send" class="w-4 h-4"></i> Send Evaluation
                    </a>
                <?php endif; ?>

                <div x-data="{ open: false }" class="relative">
                    <div class="flex items-center group">
                        <a href="?tab=evaluation" class="spa-nav-link flex-1 flex items-center gap-3 px-4 py-2.5 rounded-l-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'home' || $app->activeTab === 'evaluation' ? 'sidebar-link-active' : '' ?>" data-tab="evaluation">
                            <i data-lucide="bar-chart-3" class="w-4 h-4"></i> View Evaluation
                        </a>
                        <button @click="open = !open" class="px-3 py-[13px] rounded-r-lg hover:bg-slate-900 text-slate-400 hover:text-white transition-colors bg-transparent border-l border-slate-900">
                            <i data-lucide="chevron-down" :class="open ? 'rotate-180' : ''" class="w-3.5 h-3.5 transition-transform duration-200"></i>
                        </button>
                    </div>

                    <div x-show="open"
                         @click.away="open = false"
                         x-transition:enter="transition ease-out duration-100"
                         x-transition:enter-start="transform opacity-0 scale-95"
                         x-transition:enter-end="transform opacity-100 scale-100"
                         class="absolute left-4 right-0 mt-1 bg-slate-950 rounded-lg shadow-2xl z-50 overflow-hidden border border-slate-900">
                        <a href="?tab=evaluation&filter=completed" class="spa-nav-link block px-4 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-300 hover:bg-[#e07243] hover:text-white transition-all" data-tab="evaluation">
                            <span class="inline-block w-2 h-2 rounded-full bg-emerald-500 mr-2"></span> Completed
                        </a>
                        <a href="?tab=evaluation&filter=pending" class="spa-nav-link block px-4 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-300 hover:bg-[#e07243] hover:text-white transition-all border-t border-slate-900" data-tab="evaluation">
                            <span class="inline-block w-2 h-2 rounded-full bg-amber-500 mr-2"></span> In Progress
                        </a>
                    </div>
                </div>
                <?php if ($_SESSION['auth_user']['role'] === 'HR' || $_SESSION['auth_user']['role'] === 'Admin'): ?>
                <hr class="my-4 border-slate-900">
                        <a href="?tab=attendance_logs" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'attendance_logs' ? 'sidebar-link-active' : '' ?>" data-tab="attendance_logs">
                            <i data-lucide="calendar" class="w-4 h-4"></i> Attendance Logs
                        </a>  
                        <a href="?tab=evaluation_summary" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'evaluation_summary' ? 'sidebar-link-active' : '' ?>" data-tab="evaluation_summary">
                            <i data-lucide="clipboard-check" class="w-4 h-4"></i> Evaluation Summary
                        </a>    
                <?php endif; ?>
                <?php if ($app->hasAdminPower): ?>
                    <p class="px-4 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider mb-2 mt-6">Administration</p>

                    <a href="?tab=profile" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'profile' ? 'sidebar-link-active' : '' ?>" data-tab="profile">
                        <i data-lucide="user" class="w-4 h-4"></i> Profile
                    </a>
                    <a href="?tab=settings" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'settings' ? 'sidebar-link-active' : '' ?>" data-tab="settings">
                        <i data-lucide="sliders" class="w-4 h-4"></i> Settings
                    </a>
                    
                    <?php if ($_SESSION['auth_user']['role'] === 'Supervisor' || $_SESSION['auth_user']['role'] === 'Admin'): ?>
                        <hr class="my-4 border-slate-900">
                        <a href="?tab=questions" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'questions' ? 'sidebar-link-active' : '' ?>" data-tab="questions">
                            <i data-lucide="activity" class="w-4 h-4"></i> Evaluation Metrics
                        </a>
                        <a href="?tab=clients" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'clients' ? 'sidebar-link-active' : '' ?>" data-tab="clients">
                            <i data-lucide="building-2" class="w-4 h-4"></i> Add client
                        </a>
                        <a href="?tab=assign_management" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'assign_management' ? 'sidebar-link-active' : '' ?>" data-tab="assign_management">
                            <i data-lucide="link-2" class="w-4 h-4"></i> Link Agents to Client
                        </a>
                        <a href="?tab=agent_task" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'agent_task' ? 'sidebar-link-active' : '' ?>" data-tab="agent_task">
                            <i data-lucide="git-commit" class="w-4 h-4"></i> Agent's Specific Task
                        </a>
                        <hr class="my-4 border-slate-900">
                        <a href="?tab=system_logs" class="spa-nav-link flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-slate-400 hover:bg-slate-900/60 hover:text-white transition-all <?= $app->activeTab === 'system_logs' ? 'sidebar-link-active' : '' ?>" data-tab="system_logs">
                            <i data-lucide="terminal" class="w-4 h-4"></i> System Activity Logs
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>
        </div>

        <div class="mt-auto p-4 border-t border-slate-900 bg-slate-950/40">
            <a href="logout.php" class="flex items-center gap-3 px-4 py-3 text-sm font-bold text-rose-400 hover:bg-rose-500/10 rounded-xl transition-all group cursor-pointer">
                <i data-lucide="log-out" class="w-4 h-4 text-rose-400 group-hover:translate-x-0.5 transition-transform"></i> Logout
            </a>
        </div>
    </aside>

    <div class="flex-1 lg:ml-72 flex flex-col min-h-screen">

        <header class="bg-white border-b border-[#e2e4e9] h-20 flex items-center justify-between px-6 sm:px-8 lg:px-10 shadow-sm sticky top-0 z-30">
    <div class="flex items-center gap-4">
        <button @click="mobileMenuOpen = !mobileMenuOpen" class="lg:hidden p-2 text-slate-600 hover:bg-[#f0f2f5] rounded-xl transition-colors cursor-pointer">
            <i data-lucide="menu" class="w-6 h-6"></i>
        </button>
        <h2 id="page-title-heading" class="text-base sm:text-lg font-extrabold text-[#565d6d] tracking-tight transition-all uppercase">AoV Dashboard</h2>
    </div>

    <div class="flex items-center gap-4">
        <?php if ($_SESSION['auth_user']['role'] === 'Supervisor' || $_SESSION['auth_user']['role'] === 'HR'): 
            $userRole = $_SESSION['auth_user']['role'];
            $userId = $_SESSION['auth_user']['id'];

            if ($userRole === 'HR' && method_exists($app, 'getAllHRNotifications')) {
                $allNotifications = $app->getAllHRNotifications($conn, $userId);
            } else {
                $allNotifications = $app->getAllSupervisorNotifications($conn, $userId);
            }
            
            $unreadCount = 0;
            foreach ($allNotifications as $n) {
                if ($n['is_read'] == 0) $unreadCount++;
            }
        ?>
            <div x-data="{ notifyOpen: false }" class="relative flex items-center">
                <button @click="notifyOpen = !notifyOpen" class="relative p-2 text-slate-400 hover:text-[#e07243] hover:bg-f0f2f5 rounded-xl transition-all cursor-pointer focus:outline-none">
                    <i data-lucide="bell" class="w-5 h-5"></i>
                    <?php if ($unreadCount > 0): ?>
                        <span id="notification-badge-count" class="absolute top-1 right-1 flex h-4 w-4 items-center justify-center rounded-full bg-rose-500 text-[9px] font-black text-white ring-2 ring-white">
                            <?= $unreadCount ?>
                        </span>
                    <?php endif; ?>
                </button>

                <div x-show="notifyOpen" 
                     @click.away="notifyOpen = false" 
                     x-cloak 
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="transform opacity-0 scale-95 translate-y-1"
                     x-transition:enter-end="transform opacity-100 scale-100 translate-y-0"
                     class="absolute right-0 top-full mt-2 w-80 bg-white rounded-2xl shadow-xl border border-[#e2e4e9] z-50 overflow-hidden animate-fade-in">
                    
                    <div class="p-4 bg-slate-50 border-b border-gray-100 flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Evaluation Feed</span>
                        <span id="notification-action-indicator" class="text-[10px] font-extrabold bg-orange-100 text-[#e07243] px-2 py-0.5 rounded-md uppercase"><?= $unreadCount ?> New</span>
                    </div>

                    <div class="max-h-64 overflow-y-auto divide-y divide-gray-100" id="notification-items-container">
                        <?php if (!empty($allNotifications)): ?>
                            <?php foreach ($allNotifications as $notif): 
                                $tabName = "employee_evaluation";
                                $fallbackTargetUrl = "index.php?tab=" . $tabName . "&target_agent=" . $notif['agent_id'] . "&manual_cycle=" . urlencode($notif['due_type']) . "&notif_id=" . $notif['id'];
                                
                                $isUnread = ($notif['is_read'] == 0);
                                $rowBgColor = $isUnread ? 'bg-orange-50/40 hover:bg-orange-50/70' : 'bg-white hover:bg-slate-50/80';
                                $dotIndicator = $isUnread ? 'bg-[#e07243]' : 'bg-slate-300';

                                $currentUserRole = $_SESSION['auth_user']['role'] ?? '';
                                $isHrRole = ($currentUserRole === 'HR');
                            ?>
                                <a href="javascript:void(0);" 
                                    data-notif-id="<?= $notif['id'] ?>"
                                    data-unread="<?= $isUnread ? 'true' : 'false' ?>"
                                    class="notification-item-row block p-3.5 transition-all <?= $rowBgColor ?>"
                                    @click="notifyOpen = false;"
                                    onclick="handleNotificationClick(event, this, '<?= htmlspecialchars($fallbackTargetUrl) ?>', <?= json_encode($isHrRole) ?>);">
                                    
                                    <div class="flex items-start gap-2.5">
                                        <div class="status-dot w-2 h-2 rounded-full <?= $dotIndicator ?> mt-1.5 flex-shrink-0"></div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-slate-700 leading-snug group-hover:text-[#e07243] transition-colors truncate">
                                                <?= htmlspecialchars($notif['agent_name']) ?>
                                            </p>
                                            <p class="text-[10px] text-slate-400 font-medium mt-0.5">
                                                Assigned Cycle: <span class="font-bold text-slate-600"><?= htmlspecialchars($notif['due_type']) ?></span>
                                            </p>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="p-6 text-center text-slate-400 flex flex-col items-center gap-2">
                                <i data-lucide="check-circle" class="w-8 h-8 text-emerald-500 bg-emerald-50 p-1.5 rounded-full"></i>
                                <p class="text-xs font-medium">All clear! No pending agent logs found.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="flex items-center gap-3 border-l pl-4 border-[#e2e4e9]">
            <div class="text-right hidden sm:block">
                <p class="text-sm font-bold text-[#424856] leading-none"><?= htmlspecialchars($app->user['name']) ?></p>
                <p class="text-[9px] font-extrabold text-[#e07243] uppercase tracking-widest mt-1.5"><?= $app->user['role'] ?></p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-[#f0f2f5] border border-[#e2e4e9] shadow-sm flex items-center justify-center text-[#565d6d] font-bold uppercase select-none transition-transform hover:scale-105">
                <?= substr($app->user['name'], 0, 1) ?>
            </div>
        </div>
    </div>
</header>

        <main class="px-6 sm:px-8 lg:px-10 py-8 flex-1 relative max-w-7xl w-full mx-auto">
            
            <div id="spa-loader" class="hidden absolute inset-0 bg-[#f0f2f5]/80 backdrop-blur-[2px] z-50 flex items-center justify-center transition-all duration-200">
                <div class="flex flex-col items-center gap-3">
                    <div class="w-12 h-12 border-4 border-[#e07243] border-t-transparent rounded-full animate-spin shadow-sm"></div>
                    <span class="text-[11px] font-bold tracking-wider text-[#e07243] uppercase animate-pulse">Loading View...</span>
                </div>
            </div>

            <div id="main-content-area" class="animate-fade-in" style="display: contents;">
                <?php
                $mainResolvedFile = resolveComponentFile($app->activeTab);
                if ($mainResolvedFile !== false) {
                    try {
                        include $mainResolvedFile;
                    } catch (Throwable $e) {
                        echo "<div class='p-6 bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl text-xs font-bold'>
                                <strong>Component Load Error:</strong> " . htmlspecialchars($e->getMessage()) . "
                              </div>";
                    }
                } else {
                    echo "<div class='p-6 bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl text-xs font-bold'>
                            Error loading component for tab '{$app->activeTab}'. File missing or unreadable on server.
                          </div>";
                }
                ?>
            </div>
        </main>
    </div>
    
    <?php include __DIR__ . '/footer.php'; ?>

    <script src="assets/js/dashboard-engine.js"></script>
</body>

<div id="globalLoadingModal" class="hidden fixed inset-0 z-[400] flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-md transition-all">
    <div class="bg-white/90 backdrop-blur-xl border border-white/40 shadow-2xl rounded-3xl p-8 max-w-sm w-full text-center flex flex-col items-center gap-4 animate-fade-in">
        <div class="relative w-16 h-16 flex items-center justify-center">
            <div class="absolute inset-0 rounded-full bg-[#e07243]/20 animate-ping"></div>
            <div class="w-16 h-16 border-4 border-slate-200 border-t-[#e07243] rounded-full animate-spin"></div>
            <div id="globalLoadingIcon" class="absolute inset-0 flex items-center justify-center text-[#e07243]">
                <i data-lucide="loader-2" class="w-6 h-6 animate-pulse"></i>
            </div>
        </div>
        
        <div>
            <h4 id="globalLoadingTitle" class="text-sm font-extrabold uppercase tracking-wider text-slate-800">Processing Request</h4>
            <p id="globalLoadingMessage" class="text-xs font-medium text-slate-500 mt-1 leading-relaxed">
                Please wait while the transaction is being executed...
            </p>
        </div>

        <div class="flex items-center gap-1.5 px-3 py-1 bg-orange-50 border border-orange-200/60 rounded-full text-[10px] font-bold text-[#e07243] uppercase tracking-wider">
            <span class="w-2 h-2 rounded-full bg-[#e07243] animate-ping"></span>
            <span id="globalLoadingBadge">Transaction Active</span>
        </div>
    </div>
</div>

<div id="notificationDetailsModal" class="hidden fixed inset-0 z-[500] flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm transition-all" style="display: none;">
    <div class="bg-white max-w-lg w-full rounded-3xl shadow-2xl border border-[#e2e4e9] overflow-hidden animate-fade-in relative">
        
        <div class="p-6 bg-[#0b0d17] border-b border-slate-900 flex justify-between items-center text-white">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-[#e07243] flex items-center justify-center text-white shadow-md border-b-2 border-[#f4d068]">
                    <i data-lucide="bell" class="w-5 h-5"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold uppercase tracking-wider text-white">Notification Log Details</h3>
                    <p class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider mt-0.5" id="notifDetailOrigin">System Registry</p>
                </div>
            </div>
            <button onclick="closeNotificationDetailsModal()" class="w-8 h-8 rounded-xl bg-slate-800 hover:bg-rose-600 text-slate-400 hover:text-white transition-all flex items-center justify-center border border-slate-700 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="p-6 space-y-4 bg-white">
            <div class="flex justify-between items-start gap-3 border-b border-slate-100 pb-3">
                <div>
                    <span id="notifDetailTypeBadge" class="text-[9px] font-extrabold px-2.5 py-1 rounded-md uppercase tracking-wider bg-orange-50 text-[#e07243] border border-orange-200/60 inline-block mb-1.5">Notice</span>
                    <h4 id="notifDetailTitle" class="text-sm font-extrabold text-[#424856] leading-snug">Title...</h4>
                </div>
                <span id="notifDetailDate" class="text-[10px] font-bold text-slate-400 flex-shrink-0">---</span>
            </div>

            <div class="bg-[#f0f2f5] border border-[#e2e4e9] p-4 rounded-2xl space-y-1">
                <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400 block">Logged Description / Message:</span>
                <p id="notifDetailMessage" class="text-xs font-semibold text-slate-700 leading-relaxed whitespace-pre-line">Message description goes here...</p>
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div class="bg-slate-50 border border-slate-100 p-3 rounded-xl">
                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">Target Agent / User:</span>
                    <span id="notifDetailAgent" class="font-extrabold text-[#424856] block mt-0.5 truncate">---</span>
                </div>
                <div class="bg-slate-50 border border-slate-100 p-3 rounded-xl">
                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block">Cycle & Year:</span>
                    <span id="notifDetailCycle" class="font-extrabold text-[#424856] block mt-0.5 truncate">---</span>
                </div>
            </div>

        </div>

        <div class="p-4 bg-slate-50 border-t border-[#e2e4e9] flex justify-end items-center gap-2">
            <button onclick="closeNotificationDetailsModal()" type="button" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs uppercase tracking-wider rounded-xl transition-all cursor-pointer">
                Close
            </button>
            <a id="notifDetailActionBtn" href="#" class="px-5 py-2 bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider rounded-xl shadow-md transition-all border-b-2 border-[#f4d068] inline-flex items-center gap-1.5">
                <i data-lucide="external-link" class="w-3.5 h-3.5 text-[#e07243]"></i> Go to Action
            </a>
        </div>

    </div>
</div>
</html>