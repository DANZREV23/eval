<?php

/**
 * EvalForm.php
 */

if (isset($_GET['unlink_id']) && $_GET['tab'] === 'employee_evaluation') {
    if ($app->unlinkQuestion($conn, $_GET['unlink_id'])) {
        header("Location: index.php?tab=employee_evaluation&target_agent=" . $_GET['target_agent'] . "&status=unlinked");
        exit;
    }
}

$selectedAgentId = $_GET['target_agent'] ?? null;
$dueType = $_GET['due_type'] ?? null;
$manualCycle = $_GET['manual_cycle'] ?? null;
$notification_id = $_GET['notif_id'] ?? null;

// Month Filter Pipeline
$monthFilter = isset($_GET['month_filter']) && $_GET['month_filter'] !== '' ? (int)$_GET['month_filter'] : null;

$agents = $app->getPendingAgents($conn, null, $manualCycle);

// Filter memory collections on the fly by hire month
$filteredAgentsArray = [];
if ($agents) {
    while ($a = $agents->fetch_assoc()) {
        if ($monthFilter !== null && !empty($a['due_month'])) {
            // $hireMonth = (int)date('n', strtotime($a['date_hired']));
            $hireMonth = (int)$a['due_month'];
            if ($hireMonth !== $monthFilter) {
                continue;
            }
        }
        $filteredAgentsArray[] = $a;
    }
}

$agentCount = count($filteredAgentsArray);
$hasAgentsToEvaluate = ($agentCount > 0);

$getAgentsToEvaluate = $app->getPendingAgents($conn, $selectedAgentId, $manualCycle);
$getCurrentDueType = $getAgentsToEvaluate ? $getAgentsToEvaluate->fetch_assoc() : null;

$questions = $selectedAgentId ? $app->getRoleQuestions($conn, $selectedAgentId, $manualCycle) : null;
$allQuestions = $app->getAllQuestions($conn);

$currentYear = date('Y');

$existingUrl = "";
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];
$domainURLs = $protocol . $host . dirname($_SERVER['REQUEST_URI']) . "/api/client_evaluation.php";
$hasValidToken = false;
$isClientCycleComplete = false;

$getClientLists = $app->getClientLists($conn);

// Fetch Multi-Client Assignments for the selected agent
$agentClientMappings = [];
if ($selectedAgentId) {
    $stmtMultiMap = $conn->prepare("
        SELECT cam.client_id, u.name as client_name, u.email as client_email, cam.assigned_hours, cam.client_start_date, cam.weight_percentage, cam.secure_token 
        FROM client_agent_mapping cam
        JOIN users u ON cam.client_id = u.id AND u.status != 'deleted'
        WHERE cam.agent_id = ?
    ");
    $stmtMultiMap->bind_param("i", $selectedAgentId);
    $stmtMultiMap->execute();
    $agentClientMappings = $stmtMultiMap->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtMultiMap->close();
}

// Compute baseline token URL for first mapped client
if ($selectedAgentId && !empty($agentClientMappings)) {
    $clientEvalCheck = $app->clientEvalCheck($conn, $selectedAgentId, $manualCycle);

    if ($clientEvalCheck) {
        $isClientCycleComplete = true;
    } else {
        $firstMapping = $agentClientMappings[0];
        if (!empty($firstMapping['secure_token'])) {
            $hasValidToken = true;
            $existingUrl = $protocol . $host . dirname($_SERVER['REQUEST_URI']) . "/api/client_evaluation.php?token=" . $firstMapping['secure_token'] . "&evaluation_period=" . urlencode($manualCycle);
        }
    }
}

$inputPlaceholder = "Click generate to create unique client evaluation target URL...";
if ($isClientCycleComplete) {
    $inputPlaceholder = "Access Restricted: The Client has already completed this scorecard.";
}

// AUTO-FETCH ATTENDANCE SCORECARD DATA FROM UPLOADED ATTENDANCE LOGS
$attendanceData = null;
if (!empty($selectedAgentId)) {
    $attendanceData = $app->getAgentAttendanceAssessment($conn, $selectedAgentId, $manualCycle);
}

$rawDueType = $getCurrentDueType['current_due_type'] ?? '';
$targetCycle = (!isset($manualCycle) || $manualCycle === '') ? $rawDueType : $manualCycle;
$cleanedCycle = trim($targetCycle);

$checkHrEvaluationExists = $app->checkHrEvaluationExists($conn, $selectedAgentId, $cleanedCycle);

?>

<div class="space-y-6">
    <?php if (!$hasAgentsToEvaluate): ?>
        <div class="bg-[#e07243] rounded-2xl shadow-lg p-6 text-white flex flex-col items-center text-center gap-3 border-b-4 border-[#d06335] animate-fade-in">
            <div class="p-3 bg-white/20 rounded-xl border border-white/20">
                <i data-lucide="award" class="w-8 h-8"></i>
            </div>
            <div>
                <h3 class="text-base sm:text-lg font-bold uppercase tracking-wider">Evaluation Cycle Complete</h3>
                <p class="text-xs text-orange-100 font-medium mt-1 max-w-xl">
                    All eligible agents have been fully processed by the <span class="font-bold underline"><?= $app->user['role'] ?></span> protocol for the year <?= $currentYear ?>.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <div class="bg-white border border-[#e2e4e9] rounded-2xl shadow-xl overflow-hidden <?= !$hasAgentsToEvaluate && $monthFilter === null ? 'opacity-40 grayscale pointer-events-none select-none' : '' ?> transition-all duration-500">

        <!-- HEADER BAR -->
        <div class="bg-[#0b0d17] p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center shadow-sm border-b border-slate-900 gap-4">
            <div class="flex items-center gap-3">
                <span class="bg-[#e07243]/20 text-[#e07243] p-2.5 rounded-xl border border-[#e07243]/30 shadow-inner">
                    <i data-lucide="clipboard-check" class="w-5 h-5"></i>
                </span>
                <div>
                    <h2 class="text-lg font-bold text-white tracking-tight uppercase">Performance Entry</h2>
                    <p class="text-slate-400 text-[10px] font-bold uppercase tracking-wider mt-0.5">Review Cycle Period: <?= $currentYear ?></p>
                </div>
            </div>
            <div class="flex flex-row sm:flex-col items-center sm:items-end gap-2 w-full sm:w-auto justify-between sm:justify-start">
                <span class="bg-[#e07243] border border-[#f4d068]/40 text-white px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm">
                    Role: <?= htmlspecialchars($app->user['role']) ?>
                </span>
                <span class="text-[9px] text-slate-500 font-bold uppercase tracking-wider">Limit: 1 Review Per Agent</span>
            </div>
        </div>

        <div class="p-4 sm:p-6 lg:p-8">
            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-5 pb-6 border-b border-slate-100">

                <form method="GET" action="index.php" class="w-full lg:max-w-2xl grid grid-cols-1 md:grid-cols-3 gap-4 bg-slate-50 p-4 rounded-2xl border border-[#e2e4e9] shadow-sm">
                    <input type="hidden" name="tab" value="employee_evaluation">

                    <div class="min-w-0">
                        <label class="block text-[10px] font-bold uppercase text-slate-500 tracking-wider mb-2 flex items-center gap-1.5 select-none">
                            <i data-lucide="calendar" class="w-3.5 h-3.5 text-[#e07243]"></i> Filter by Due Month
                        </label>
                        <div class="relative w-full">
                            <select name="month_filter" onchange="this.form.submit()" class="w-full border border-[#e2e4e9] p-3 pr-10 rounded-xl bg-white font-bold text-[#424856] text-sm appearance-none focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 outline-none transition-all cursor-pointer shadow-sm">
                                <option value="" <?= $monthFilter === null ? 'selected' : '' ?>>All Months (Show All)</option>
                                <?php
                                $monthsMap = [
                                    1 => 'January',
                                    2 => 'February',
                                    3 => 'March',
                                    4 => 'April',
                                    5 => 'May',
                                    6 => 'June',
                                    7 => 'July',
                                    8 => 'August',
                                    9 => 'September',
                                    10 => 'October',
                                    11 => 'November',
                                    12 => 'December'
                                ];
                                foreach ($monthsMap as $num => $name):
                                ?>
                                    <option value="<?= $num ?>" <?= $monthFilter === $num ? 'selected' : '' ?>><?= $name ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                                <i data-lucide="chevron-down" class="w-4 h-4"></i>
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-[10px] font-bold uppercase text-slate-500 tracking-wider mb-2 flex items-center gap-1.5 select-none">
                            <i data-lucide="user-check" class="w-3.5 h-3.5 text-[#e07243]"></i> Target Employee
                        </label>
                        <div class="relative w-full">
                            <select name="target_agent" onchange="this.form.submit()" class="w-full border border-[#e2e4e9] p-3 pr-10 rounded-xl bg-white font-bold text-[#424856] text-sm appearance-none focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 outline-none transition-all cursor-pointer shadow-sm">
                                <option value="">-- Choose Employee --</option>
                                <?php foreach ($filteredAgentsArray as $a): ?>
                                    <option value="<?= $a['id'] ?>" <?= isset($selectedAgentId) && $selectedAgentId == $a['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($a['agent_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                                <i data-lucide="chevron-down" class="w-4 h-4"></i>
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0">
                        <label class="block text-[10px] font-bold uppercase text-slate-500 tracking-wider mb-2 flex items-center gap-1.5 select-none">
                            <i data-lucide="sliders" class="w-3.5 h-3.5 text-[#e07243]"></i> Evaluation Period
                        </label>
                        <div class="relative w-full">
                            <?php $activeCycle = $_GET['manual_cycle'] ?? ''; ?>
                            <select name="manual_cycle" onchange="this.form.submit()" id="cycle-override-filter" class="w-full border border-[#e2e4e9] p-3 pr-10 rounded-xl bg-white font-bold text-[#424856] text-sm appearance-none focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 outline-none transition-all cursor-pointer shadow-sm">
                                <option value="" <?= $activeCycle === '' ? 'selected' : '' ?>>Auto-Detect (Current Due Type)</option>
                                <option value="3rd Month Probationary" <?= $activeCycle === '3rd Month Probationary' ? 'selected' : '' ?>>3rd Month Probationary</option>
                                <option value="5th Month Regularization" <?= $activeCycle === '5th Month Regularization' ? 'selected' : '' ?>>5th Month Regularization</option>
                                <option value="Mid-Year Review" <?= $activeCycle === 'Mid-Year Review' ? 'selected' : '' ?>>Mid-Year Review</option>
                                <option value="Annual Review" <?= $activeCycle === 'Annual Review' ? 'selected' : '' ?>>Annual Review</option>
                            </select>
                            <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                                <i data-lucide="chevron-down" class="w-4 h-4"></i>
                            </div>
                        </div>
                    </div>
                </form>

                <?php if ($app->user['role'] === 'Supervisor' && $selectedAgentId): ?>
                    <div class="w-full lg:flex-1 flex flex-col gap-3 bg-slate-50/70 p-4 rounded-2xl border border-slate-200 shadow-sm animate-fade-in">

                        <!-- Client Context Switcher Dropdown -->
                        <?php if (!empty($agentClientMappings)): ?>
                            <div class="flex items-center gap-2">
                                <i data-lucide="building-2" class="w-3.5 h-3.5 text-[#e07243]"></i>
                                <label class="text-[10px] font-bold uppercase text-slate-500 tracking-wider">Select Client:</label>
                                <select id="activeClientContextSelect" class="flex-1 border border-[#e2e4e9] p-1.5 px-3 rounded-lg bg-white font-bold text-[#424856] text-xs outline-none focus:border-[#e07243] cursor-pointer shadow-sm">
                                    <?php foreach ($agentClientMappings as $index => $cMap):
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
                                            'token' => $cMap['secure_token'],
                                            'evaluation_period' => $manualCycle
                                        ]);
                                        $cUrl = !empty($cMap['secure_token']) ? "{$protocol}{$host}{$baseDir}/api/client_evaluation.php?{$params}" : '';
                                    ?>
                                        <option value="<?= $cMap['client_id'] ?>"
                                            data-url="<?= htmlspecialchars($cUrl) ?>"
                                            data-name="<?= htmlspecialchars($cMap['client_name']) ?>"
                                            data-email="<?= htmlspecialchars($cMap['client_email']) ?>"
                                            <?= $index === 0 ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cMap['client_name']) ?> (<?= $cMap['weight_percentage'] ?>% Weight)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                            <div class="w-full sm:w-auto flex-shrink-0">
                                <button type="button" id="generateClientLinkBtn"
                                    data-agent-id="<?= $selectedAgentId ?>"
                                    data-manual-cycle="<?= htmlspecialchars($manualCycle) ?>"
                                    class="w-full sm:w-auto bg-[#0b0d17] hover:bg-slate-900 disabled:bg-slate-100 disabled:text-slate-400 text-white py-3 px-4 rounded-xl font-bold uppercase tracking-wider text-[11px] shadow-sm border-b-2 border-[#f4d068] disabled:border-b-0 transition-all flex items-center justify-center gap-2 group cursor-pointer disabled:cursor-not-allowed select-none min-h-[46px]">
                                    <i data-lucide="<?= $isClientCycleComplete ? 'lock' : 'link-2' ?>" class="w-4 h-4 text-[#e07243] group-hover:rotate-45 transition-transform"></i>
                                    <span>
                                        <?php
                                        if ($hasValidToken) echo 'Regenerate Link';
                                        else echo 'Generate Client Link';
                                        ?>
                                    </span>
                                </button>
                            </div>

                            <div class="relative flex-1 min-w-0">
                                <input type="text" id="generatedClientLinkInput" readonly
                                    placeholder="<?= $inputPlaceholder ?>"
                                    value="<?= $isClientCycleComplete ? '' : htmlspecialchars($existingUrl) ?>"
                                    data-agent-id="<?= $selectedAgentId ?>"
                                    data-domain-urls="<?= htmlspecialchars($domainURLs) ?>"
                                    data-agent-name="<?= ($getCurrentDueType['name'] === null || $getCurrentDueType['name'] === '') ? htmlspecialchars($getAgentName['name'] ?? 'Selected Agent') : htmlspecialchars($getCurrentDueType['name']) ?>"
                                    class="w-full h-[46px] border <?= $isClientCycleComplete ? 'border-amber-200 bg-amber-50/40 text-amber-800 italic' : 'border-[#e2e4e9] bg-white text-[#424856] font-bold' ?> pl-4 pr-36 rounded-xl text-xs outline-none truncate shadow-sm">

                                <button type="button" id="copyClientLinkBtn"
                                    style="<?= ($hasValidToken && !$isClientCycleComplete) ? 'display: inline-flex;' : 'display: none;' ?>"
                                    class="absolute right-2 top-2 h-7 items-center gap-1.5 text-white hover:bg-[#d06335] text-[10px] font-bold bg-[#e07243] px-3 shadow-sm rounded-lg transition-colors uppercase tracking-wider cursor-pointer select-none">
                                    <i data-lucide="mail-forward" class="w-3 h-3"></i> Send to Client
                                </button>
                            </div>
                        </div>

                    </div>
                <?php endif; ?>

            </div>
        </div>

        <!-- FORM PERFORMANCE -->
        <form id="evaluationPerformanceForm" action="api/submit_evaluation.php" method="POST" class="p-6 sm:p-8 pt-2">
            <input type="hidden" name="selected_agent" value="<?= $selectedAgentId ?>">
            <input type="hidden" name="selected_agent_emp_id" value="<?= $selectedAgentId ?>">
            <input type="hidden" name="due_type" value="<?= ($manualCycle === null || $manualCycle === '') ? htmlspecialchars($getCurrentDueType['current_due_type'] ?? '') : $manualCycle ?>">
            <input type="hidden" name="manual_cycle_year" value="<?= ($manualCycle === null || $manualCycle === '') ? $currentYear : $currentYear = date('Y') - 1 ?>">
            <input type="hidden" name="notif_id" value="<?= htmlspecialchars($notification_id) ?>">

            <div class="space-y-3 bg-white">

                <!-- ATTENDANCE SUMMARY TABLE -->
                <?php if ($_SESSION['auth_user']["role"] === 'HR' && $attendanceData) : ?>
                    <?php
                    $startDateFormatted = date("M d, Y", strtotime($attendanceData['covered_start_date']));
                    $endDateFormatted = date("M d, Y", strtotime($attendanceData['covered_end_date']));
                    $matrix = $attendanceData['matrix'];
                    $totalMonths = (int)$attendanceData['total_months_span'];
                    $colSpanVal = $totalMonths + 2;
                    ?>
                    <div class="space-y-3 max-w-7xl mx-auto font-sans mt-1 mb-6">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-1 text-[11px] font-bold text-slate-500 uppercase tracking-wide select-none">
                            <div class="flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#e07243]"></span>
                                <span>Evaluation Cycle: <strong class="text-slate-800 font-extrabold"><?= htmlspecialchars($attendanceData['current_evaluation_period']) ?></strong></span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-700"></span>
                                <span>Period Range (<?= $totalMonths ?> Mos): <strong class="text-slate-800 font-extrabold"><?= $startDateFormatted ?> — <?= $endDateFormatted ?></strong></span>
                            </div>
                        </div>

                        <div class="bg-white border border-slate-300 rounded-2xl overflow-hidden shadow-sm text-[11px]">
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-center table-fixed min-w-[650px]">
                                    <thead>
                                        <tr class="bg-slate-900 border-b border-slate-800 text-white font-bold uppercase tracking-wider text-xs">
                                            <th colspan="<?= $totalMonths + 3 ?>" class="p-2.5 text-center text-[11px] uppercase tracking-wide">Attendance Assessment Matrix</th>
                                        </tr>
                                        <tr class="bg-slate-100 border-b border-slate-200 text-[10px] font-bold text-slate-800 uppercase">
                                            <th rowspan="2" class="border-r border-slate-200 p-2 text-center w-28 font-extrabold">Areas</th>
                                            <th rowspan="2" class="border-r border-slate-200 p-2 text-center w-16 font-extrabold">Weight</th>
                                            <th colspan="<?= $totalMonths ?>" class="border-r border-slate-200 p-1 text-center font-extrabold tracking-wider border-b border-slate-200">Months</th>
                                            <th rowspan="2" class="p-2 text-center w-20 font-extrabold">Rating</th>
                                        </tr>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-bold text-slate-800">
                                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                                <th class="border-r border-slate-200 p-1 font-bold"><?= $m ?></th>
                                            <?php endfor; ?>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 text-slate-800 font-medium">
                                        <tr class="hover:bg-slate-50/60">
                                            <td class="border-r border-slate-200 p-2 text-left pl-4 font-normal bg-white">Tardiness</td>
                                            <td class="border-r border-slate-200 p-2 text-center font-normal bg-white">30%</td>
                                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                                <td class="border-r border-slate-200 p-2 <?= $matrix['tardiness'][$m] < 100 ? 'text-amber-700 font-bold bg-amber-50/40' : 'text-slate-600' ?>"><?= $matrix['tardiness'][$m] ?></td>
                                            <?php endfor; ?>
                                            <td class="p-2 bg-white font-bold border-l border-slate-200 text-slate-900"><?= $attendanceData['lateness_score'] ?></td>
                                        </tr>
                                        <tr class="hover:bg-slate-50/60">
                                            <td class="border-r border-slate-200 p-2 text-left pl-4 font-normal bg-white">Absences</td>
                                            <td class="border-r border-slate-200 p-2 text-center font-normal bg-white">50%</td>
                                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                                <td class="border-r border-slate-200 p-2 <?= $matrix['absences'][$m] < 100 ? 'text-red-700 font-bold bg-red-50/40' : 'text-slate-600' ?>"><?= $matrix['absences'][$m] ?></td>
                                            <?php endfor; ?>
                                            <td class="p-2 bg-white font-bold border-l border-slate-200 text-slate-900"><?= $attendanceData['absence_score'] ?></td>
                                        </tr>
                                        <tr class="hover:bg-slate-50/60">
                                            <td class="border-r border-slate-200 p-2 text-left pl-4 font-normal bg-white">Half Day</td>
                                            <td class="border-r border-slate-200 p-2 text-center font-normal bg-white">10%</td>
                                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                                <td class="border-r border-slate-200 p-2 <?= $matrix['half_day'][$m] < 100 ? 'text-purple-700 font-bold bg-purple-50/40' : 'text-slate-600' ?>"><?= $matrix['half_day'][$m] ?></td>
                                            <?php endfor; ?>
                                            <td class="p-2 bg-white font-bold border-l border-slate-200 text-slate-900"><?= $attendanceData['half_day_score'] ?></td>
                                        </tr>
                                        <tr class="hover:bg-slate-50/60">
                                            <td class="border-r border-slate-200 p-2 text-left pl-4 font-normal bg-white">Undertime</td>
                                            <td class="border-r border-slate-200 p-2 text-center font-normal bg-white">10%</td>
                                            <?php for ($m = 1; $m <= $totalMonths; $m++): ?>
                                                <td class="border-r border-slate-200 p-2 <?= $matrix['undertime'][$m] < 100 ? 'text-blue-700 font-bold bg-blue-50/40' : 'text-slate-600' ?>"><?= $matrix['undertime'][$m] ?></td>
                                            <?php endfor; ?>
                                            <td class="p-2 bg-white font-bold border-l border-slate-200 text-slate-900"><?= $attendanceData['undertime_score'] ?></td>
                                        </tr>
                                        <tr class="bg-slate-100 font-bold text-slate-900 border-t border-slate-200">
                                            <td colspan="<?= $colSpanVal ?>" class="p-2 text-center font-bold uppercase tracking-wider text-[10px]">Attendance Rating Summary</td>
                                            <td class="p-2 text-center text-sm font-black border-l border-slate-200 text-[#e07243] shadow-sm"><?= number_format($attendanceData['attendance_rating'], 2) ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($questions && $questions->num_rows > 0):
                    $questionsArray = [];
                    while ($row = $questions->fetch_assoc()) {
                        $questionsArray[] = $row;
                    }

                    $currentCategory = null;
                    $count = 1;
                    $isTableOpen = false;

                    foreach ($questionsArray as $index => $q):
                        if ($currentCategory !== $q['category']):
                            $currentCategory = $q['category'];

                            if ($isTableOpen) {
                                echo '</tbody></table></div></div></div>';
                                $isTableOpen = false;
                            }

                            if ($currentCategory !== 'Workplace Conduct Assessment'):
                ?>
                                <div class="hidden col-span-full mt-8 mb-4 flex items-center gap-4">
                                    <h3 class="flex-shrink-0 text-[11px] font-bold text-[#e07243] uppercase tracking-widest flex items-center gap-2">
                                        <i data-lucide="folder-git-2" class="w-3.5 h-3.5"></i> <?= htmlspecialchars($currentCategory) ?>
                                    </h3>
                                    <div class="flex-grow h-px bg-slate-100"></div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php
                        $inputValue = "";
                        $isAutoCalculated = false;

                        if ($currentCategory === 'Attendance Assessment' && !empty($attendanceData)) {
                            $normalizedQuestion = strtolower(trim($q['question_text']));

                            if (strpos($normalizedQuestion, 'tardiness') !== false || strpos($normalizedQuestion, 'late') !== false) {
                                $inputValue = $attendanceData['lateness_score'] ?? '';
                                $isAutoCalculated = true;
                            } elseif (strpos($normalizedQuestion, 'absence') !== false) {
                                $inputValue = $attendanceData['absence_score'] ?? '';
                                $isAutoCalculated = true;
                            } elseif (strpos($normalizedQuestion, 'undertime') !== false) {
                                $inputValue = $attendanceData['undertime_score'] ?? '';
                                $isAutoCalculated = true;
                            } elseif (strpos($normalizedQuestion, 'half day') !== false || strpos($normalizedQuestion, 'half-day') !== false) {
                                $inputValue = $attendanceData['half_day_score'] ?? '';
                                $isAutoCalculated = true;
                            }
                        }
                        ?>

                        <!-- ATTENDANCE ASSESSMENT CATEGORY RENDER -->
                        <?php if ($currentCategory === 'Attendance Assessment'): ?>
                            <div class="hidden flex flex-col sm:flex-row sm:items-center justify-between p-4 rounded-xl bg-white border <?= $isAutoCalculated ? 'border-orange-200 bg-orange-50/20' : 'border-[#e2e4e9]' ?> hover:border-orange-300 hover:bg-[#f0f2f5]/50 transition-all group gap-4">
                                <div class="flex items-start gap-4 flex-1 min-w-0">
                                    <span class="flex-shrink-0 bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] text-xs font-bold w-8 h-8 flex items-center justify-center rounded-xl group-hover:bg-[#e07243] group-hover:text-white group-hover:border-[#e07243] transition-all">
                                        <?= str_pad($count++, 2, '0', STR_PAD_LEFT) ?>
                                    </span>
                                    <div class="space-y-1 flex-1 min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="text-sm font-semibold text-[#424856] block leading-snug break-words group-hover:text-[#e07243]">
                                                <?= htmlspecialchars($q['question_text']) ?>
                                            </label>
                                            <?php if (!empty($q['description'])): ?>
                                                <span title="<?= htmlspecialchars($q['description']) ?>" class="cursor-help text-slate-300 hover:text-[#f4d068] transition-colors"><i data-lucide="help-circle" class="w-3.5 h-3.5 inline"></i></span>
                                            <?php endif; ?>

                                            <?php if ($isAutoCalculated): ?>
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9px] font-bold uppercase tracking-wider bg-orange-50 text-[#e07243] border border-orange-200">
                                                    <i data-lucide="cpu" class="w-2.5 h-2.5"></i> System Synced
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wide">Weight Parameter: <?= $q['weight'] ?>%</p>
                                    </div>
                                </div>

                                <div class="flex-shrink-0 w-full sm:w-32 relative">
                                    <input type="number"
                                        name="score[<?= $q['id'] ?>]"
                                        min="70"
                                        max="100"
                                        step="0.01" placeholder="70-100"
                                        value="<?= htmlspecialchars($inputValue) ?>"
                                        <?= $isAutoCalculated ? 'readonly class="w-full p-3 border border-orange-200 rounded-xl bg-orange-50/40 outline-none text-sm font-extrabold text-[#e07243] text-center shadow-sm cursor-not-allowed"' : 'class="w-full p-3 border border-[#e2e4e9] rounded-xl bg-[#f0f2f5] focus:shadow-inner focus:border-orange-400 focus:bg-white outline-none text-sm font-extrabold text-[#e07243] transition-all text-center shadow-sm"' ?>
                                        required>
                                    <span class="absolute right-3 top-3.5 text-xs font-bold <?= $isAutoCalculated ? 'text-[#e07243]/70' : 'text-[#e07243]/50' ?>"></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- STANDARD EVALUATION RENDER FOR SUPERVISOR / HR -->
                        <?php if ($currentCategory !== 'Attendance Assessment' && $currentCategory !== 'Workplace Conduct Assessment') : ?>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 rounded-xl bg-white border border-[#e2e4e9] hover:border-orange-300 hover:bg-[#f0f2f5]/50 transition-all group gap-4">
                                <div class="flex items-start gap-4 flex-1 min-w-0">
                                    <span class="flex-shrink-0 bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] text-xs font-bold w-8 h-8 flex items-center justify-center rounded-xl group-hover:bg-[#e07243] group-hover:text-white group-hover:border-[#e07243] transition-all">
                                        <?= str_pad($count++, 2, '0', STR_PAD_LEFT) ?>
                                    </span>
                                    <div class="space-y-1 flex-1 min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="text-sm font-semibold text-[#424856] block leading-snug break-words group-hover:text-[#e07243]">
                                                <?= htmlspecialchars($q['question_text']) ?>
                                            </label>
                                            <?php if (!empty($q['description'])): ?>
                                                <span title="<?= htmlspecialchars($q['description']) ?>" class="cursor-help text-slate-300 hover:text-[#f4d068] transition-colors"><i data-lucide="help-circle" class="w-3.5 h-3.5 inline"></i></span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wide">Weight Parameter: <?= $q['weight'] ?>%</p>
                                    </div>
                                </div>

                                <div class="flex-shrink-0 w-full sm:w-32 relative">
                                    <input type="number"
                                        name="score[<?= $q['id'] ?>]"
                                        min="70"
                                        max="100"
                                        step="0.01" placeholder="70-100"
                                        class="w-full p-3 border border-[#e2e4e9] rounded-xl bg-[#f0f2f5] focus:shadow-inner focus:border-orange-400 focus:bg-white outline-none text-sm font-extrabold text-[#e07243] transition-all text-center shadow-sm"
                                        required>
                                    <span class="absolute right-3 top-3.5 text-xs font-bold text-[#e07243]/50"></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- WORKPLACE CONDUCT ASSESSMENT TABULAR RENDER FOR HR -->
                        <?php if ($app->user['role'] === 'HR' && $currentCategory === 'Workplace Conduct Assessment') : ?>
                            <?php if (!$isTableOpen):
                                $conductRowsCount = 0;
                                foreach ($questionsArray as $subQ) {
                                    if ($subQ['category'] === 'Workplace Conduct Assessment') {
                                        $conductRowsCount++;
                                    }
                                }
                                if ($conductRowsCount === 0) $conductRowsCount = 1;
                            ?>
                                <div class="space-y-6 max-w-7xl mx-auto font-sans text-xs mt-8 mb-4">
                                    <div class="bg-white border border-slate-300 rounded-2xl overflow-hidden shadow-sm">
                                        <div class="overflow-x-auto">
                                            <table class="w-full border-collapse text-center table-fixed min-w-[750px]">
                                                <thead>
                                                    <tr class="bg-slate-900 border-b border-slate-800 text-white font-bold uppercase tracking-wider text-xs">
                                                        <th colspan="4" class="p-3 text-center text-[11px] uppercase tracking-wide">Workplace Conduct Assessment</th>
                                                    </tr>
                                                    <tr class="bg-slate-100 border-b border-slate-200 text-[10px] font-bold text-slate-700 uppercase">
                                                        <th class="border-r border-slate-200 p-2 text-center w-[35%] font-extrabold">Area</th>
                                                        <th class="border-r border-slate-200 p-2 text-center w-[15%] font-extrabold">Frequency</th>
                                                        <th class="border-r border-slate-200 p-2 text-center w-[35%] font-extrabold">D.A. Issued</th>
                                                        <th class="p-2 text-center w-[15%] font-extrabold">Rating</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-200 text-slate-800 font-medium">
                                                <?php $isTableOpen = true;
                                                $firstConductRowProcessed = false;
                                            endif; ?>

                                                <tr class="hover:bg-orange-50/20 transition-colors <?= $isAutoCalculated ? 'bg-orange-50/20' : '' ?>">
                                                    <td class="border-r border-slate-200 p-3 text-left pl-4 font-normal bg-white">
                                                        <div class="flex items-center gap-2 flex-wrap">
                                                            <label class="text-sm font-semibold text-[#424856] leading-snug break-words">
                                                                <?= htmlspecialchars($q['question_text']) ?>
                                                            </label>
                                                            <?php if (!empty($q['description'])): ?>
                                                                <span title="<?= htmlspecialchars($q['description']) ?>" class="cursor-help text-slate-300 hover:text-[#f4d068] transition-colors">
                                                                    <i data-lucide="help-circle" class="w-3.5 h-3.5 inline"></i>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wide mt-1">Weight Parameter: <?= $q['weight'] ?>%</p>
                                                    </td>

                                                    <td class="border-r border-slate-200 p-3 bg-white text-center">
                                                        <div class="relative max-w-[110px] mx-auto">
                                                            <input type="number"
                                                                name="score[<?= $q['id'] ?>]"
                                                                min="0"
                                                                max="100"
                                                                step="0"
                                                                placeholder="0"
                                                                value="0"
                                                                <?= $isAutoCalculated ? 'readonly class="w-full p-2 border border-orange-200 rounded-lg bg-orange-50/40 outline-none text-xs font-bold text-[#e07243] text-center shadow-sm cursor-not-allowed"' : 'class="w-full p-2 border border-[#e2e4e9] rounded-lg bg-[#f0f2f5] focus:shadow-inner focus:border-orange-400 focus:bg-white outline-none text-xs font-bold text-[#e07243] transition-all text-center shadow-sm"' ?>
                                                                required>
                                                            <span class="absolute right-1.5 top-2.5 text-[8px] font-bold <?= $isAutoCalculated ? 'text-[#e07243]/70' : 'text-[#e07243]/50' ?>"></span>
                                                        </div>
                                                    </td>

                                                    <td class="border-r border-slate-200 p-3 bg-white">
                                                        <textarea name="comment[<?= $q['id'] ?>]"
                                                            placeholder="Enter Disciplinary Action Issued..."
                                                            class="w-full p-2 border border-[#e2e4e9] rounded-lg bg-[#f0f2f5] focus:bg-white focus:shadow-inner focus:border-orange-400 outline-none text-xs font-medium leading-normal text-[#424856] transition-all min-h-[50px] resize-y"></textarea>
                                                    </td>

                                                    <?php if (!$firstConductRowProcessed): ?>
                                                        <td class="p-3 bg-white align-middle" rowspan="<?= $conductRowsCount ?>" style="vertical-align: middle;">
                                                            <div class="relative max-w-[110px] mx-auto">
                                                                <input type="number"
                                                                    name="conduct_category_overall_rating"
                                                                    min="70"
                                                                    max="100"
                                                                    step="0.01"
                                                                    placeholder="70-100"
                                                                    class="w-full p-2 border border-slate-300 rounded-lg bg-[#f0f2f5] focus:shadow-inner focus:border-orange-400 focus:bg-white outline-none text-xs font-black text-[#e07243] transition-all text-center shadow-sm"
                                                                    required>
                                                                <span class="absolute right-1.5 top-2.5 text-[8px] font-bold text-[#e07243]/50"></span>
                                                            </div>
                                                        </td>
                                                    <?php $firstConductRowProcessed = true;
                                                    endif; ?>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>

                                        <?php if ($isTableOpen) {
                                            echo '</tbody></table></div></div></div>';
                                        } ?>

                                        <?php if ($app->user['role'] === 'Supervisor') : ?>
                                            <div class="mt-10 pt-6 border-t border-slate-100">
                                                <div class="flex items-center gap-2 mb-3">
                                                    <span class="w-2 h-2 rounded-full bg-[#e07243] animate-pulse"></span>
                                                    <label class="text-[10px] font-bold uppercase text-slate-400 tracking-wider"><?= htmlspecialchars($app->user['role']) ?> Reviewer Comments</label>
                                                </div>
                                                <textarea name="comment_general" placeholder="Enter full comprehensive assessment performance feedback metrics for this record cycle assignment..."
                                                    class="w-full p-4 border border-[#e2e4e9] rounded-xl bg-[#f0f2f5] focus:bg-white focus:shadow-inner focus:border-orange-400 outline-none text-sm font-medium leading-relaxed text-[#424856] transition-all min-h-[120px]"></textarea>
                                            </div>
                                        <?php endif ?>

                                    <?php elseif ($selectedAgentId && (!isset($questionsArray) || count($questionsArray) === 0)): ?>
                                        <div class="p-8 text-center bg-white border border-[#e2e4e9] rounded-2xl max-w-md mx-auto my-6 animate-fade-in flex flex-col items-center gap-3">
                                            <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-500 flex items-center justify-center border border-emerald-100">
                                                <i data-lucide="check-circle" class="w-6 h-6"></i>
                                            </div>
                                            <div>
                                                <h4 class="text-sm font-bold text-[#424856] uppercase tracking-wider">Evaluation Completed</h4>
                                                <p class="text-xs text-slate-400 font-medium mt-1 leading-normal">
                                                    You have already submitted the complete score metrics and feedback documentation for this employee profile during this review timeline.
                                                </p>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="p-8 text-center bg-white border border-[#e2e4e9] rounded-2xl max-w-md mx-auto my-6 flex flex-col items-center gap-3">
                                            <div class="w-12 h-12 rounded-full bg-[#f0f2f5] text-slate-400 flex items-center justify-center border border-[#e2e4e9]">
                                                <i data-lucide="user-check" class="w-6 h-6"></i>
                                            </div>
                                            <div>
                                                <h4 class="text-sm font-bold text-[#424856] uppercase tracking-wider">No Employee Selected</h4>
                                                <p class="text-xs text-slate-400 font-medium mt-1 leading-normal">
                                                    Choose an employee from the selection menu list block matrix layer above to map execution variables and fetch score inputs.
                                                </p>
                                            </div>
                                        </div>
                                    <?php endif; ?>


                                        </div>

                                        <!-- Bottom Form Button Execution Layer -->
                                        <div class="mt-8 pt-6 border-t border-slate-100 flex flex-col sm:flex-row justify-end items-center gap-4 bg-white">
                                            <div class="text-right hidden sm:block">
                                                <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">Review Cycle: <?= $currentYear ?></p>
                                                <p class="text-[10px] font-bold text-emerald-500">System Ready Pipeline</p>
                                            </div>
                                            <button type="submit" id="evaluationFormSubmitBtn" <?= (!isset($questionsArray) || count($questionsArray) === 0 || (!$checkHrEvaluationExists && $_SESSION['auth_user']["role"] != 'HR')) ? 'disabled' : '' ?>
                                                class="w-full sm:w-auto bg-[#e07243] hover:bg-[#d06335] disabled:bg-slate-100 disabled:text-slate-400 text-white py-4 px-8 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-4 disabled:border-b-0 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer disabled:cursor-not-allowed">
                                                <i data-lucide="send" class="w-4 h-4 group-hover:translate-x-0.5 transition-transform"></i>
                                                <span>Send Evaluation</span>
                                            </button>
                                        </div>
        </form>
    </div>
</div>

<!-- EMAIL DISPATCH MODAL -->
<div id="emailDispatchModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm" style="display: none;">
    <div class="bg-[#f0f2f5] w-full max-w-xl rounded-2xl shadow-2xl overflow-hidden flex flex-col border border-[#e2e4e9] animate-fade-in max-h-[90vh]">
        <div class="bg-[#0b0d17] p-5 text-white flex justify-between items-center border-b border-slate-900 flex-shrink-0">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2">
                <i data-lucide="mail" class="w-4 h-4 text-[#e07243]"></i> Send Evaluation Link via Email
            </h3>
            <button type="button" onclick="closeEmailModal()" class="text-slate-400 hover:text-white transition-colors p-1 rounded-lg hover:bg-slate-900 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="emailDispatchForm" class="p-6 sm:p-8 space-y-6 text-xs text-slate-700 overflow-y-auto flex-1 bg-white m-4 rounded-xl border border-[#e2e4e9]">
            <input type="hidden" id="emailAgentId">
            <input type="hidden" id="emailClientId" name="client_id">

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Subject Target Employee</label>
                <input type="text" id="emailAgentName" readonly class="w-full border border-[#e2e4e9] p-3 bg-[#f0f2f5] text-[#565d6d] rounded-xl font-semibold">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-1 gap-4">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Select Client</label>
                    <select id="clientSelect" name="client_name" class="w-full border border-[#e2e4e9] focus:border-[#e07243] focus:bg-white p-3 rounded-xl outline-none transition-all font-semibold text-[#424856] bg-[#f0f2f5]">
                        <option value="" data-id="" data-name="" data-email="">-- Choose Client Assignment --</option>
                        <?php if (!empty($agentClientMappings)): ?>
                            <?php foreach ($agentClientMappings as $cMap) : ?>
                                <option value="<?= $cMap['client_id'] ?>"
                                    data-id="<?= $cMap['client_id'] ?>"
                                    data-name="<?= htmlspecialchars($cMap['client_name']) ?>"
                                    data-email="<?= htmlspecialchars($cMap['client_email']) ?>"
                                    data-secure-token="<?= htmlspecialchars($cMap['secure_token']) ?>"
                                    data-evaluation-period="<?= htmlspecialchars($manualCycle) ?>"
                                    data-main-url="<?= htmlspecialchars($domainURLs) ?>">

                                    <?= htmlspecialchars($cMap['client_name']) ?> (<?= $cMap['weight_percentage'] ?>% Weight)
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($getClientLists as $client) : ?>
                                <option value="<?= $client['id'] ?>" data-id="<?= $client['id'] ?>" data-name="<?= htmlspecialchars($client['name']) ?>" data-email="<?= htmlspecialchars($client['email']) ?>">
                                    <?= htmlspecialchars($client['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Client Full Name</label>
                    <input type="text" id="emailClientName" required placeholder="e.g. John Doe" class="w-full border border-[#e2e4e9] focus:border-[#e07243] focus:bg-white p-3 rounded-xl outline-none transition-all font-semibold text-[#424856] bg-[#f0f2f5]">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Client Email Address</label>
                    <input type="email" id="emailClientAddress" name="emailClientAddress[]" multiple required placeholder="client@company.com, client1@company.com" class="w-full border border-[#e2e4e9] focus:border-[#e07243] focus:bg-white p-3 rounded-xl outline-none transition-all font-semibold text-[#424856] bg-[#f0f2f5]">
                </div>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider mb-2">Secure Access Token Route Container</label>
                <div class="bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl p-3.5 flex items-center justify-between gap-3 shadow-inner relative">
                    <a id="emailClickableUrl" href="#" target="_blank" class="text-[#e07243] hover:text-[#d06335] font-bold underline truncate flex items-center gap-1.5 group">
                        <i data-lucide="external-link" class="w-3.5 h-3.5 flex-shrink-0 text-[#e07243] group-hover:text-[#d06335] transition-colors"></i>
                        <span class="truncate">Launch Secure Verification Form Session</span>
                    </a>
                    <span class="text-[9px] font-bold tracking-wide text-slate-400 uppercase hidden sm:inline absolute right-2 top-2 bg-white px-2 py-1 rounded border border-[#e2e4e9]">Token Protected</span>
                </div>
            </div>

            <!-- DYNAMIC DEEP GROUPED LINKED SUB-TASKS CONTAINER -->
            <div id="deepGroupedWrapper" class="space-y-2 hidden">
                <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wider">Active linked context sub-tasks</label>
                <div id="deepGroupedList" class="grid grid-cols-1 gap-2 max-h-40 overflow-y-auto pr-1">
                    <!-- Populated via jQuery -->
                </div>
            </div>

            <div class="space-y-2 pt-2" id="taskDropdownWrapper">
                <label class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">
                    Select Custom Tasks (Multi-Select Matrix Link)
                </label>
                <div class="relative">
                    <select name="question_ids[]" id="multiQuestionSelect" multiple class="w-full border border-[#e2e4e9] rounded-xl px-3 py-2 text-xs text-[#424856] font-semibold focus:border-[#e07243] focus:bg-white focus:shadow-inner min-h-[120px] bg-[#f0f2f5] appearance-none cursor-pointer">
                        <?php foreach ($allQuestions as $q): ?>
                            <option class="py-1 px-2 rounded font-medium my-0.5" value="<?= $q['id'] ?>"><?= htmlspecialchars($q['question_text']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="text-[10px] text-slate-400 italic leading-snug flex items-center gap-1.5 pt-1">
                    <i data-lucide="info" class="w-3.5 h-3.5 text-slate-300"></i> Hold down <kbd class="bg-white border px-1 rounded font-mono text-[9px] font-bold border-[#e2e4e9]">Ctrl</kbd> / <kbd class="bg-white border px-1 rounded font-mono text-[9px] font-bold border-[#e2e4e9]">Cmd</kbd> to bind multiple selections.
                </p>
            </div>

            <div class="relative flex py-1 items-center" id="taskDivider">
                <div class="flex-grow border-t border-slate-100"></div>
                <span class="flex-shrink mx-3 text-[9px] text-slate-400 font-bold uppercase tracking-wider bg-white px-1">Or Onboard New Custom Task</span>
                <div class="flex-grow border-t border-slate-100"></div>
            </div>

            <div id="customTasksContainer" class="space-y-2">
                <div class="flex items-center gap-2 custom-task-row bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl p-1 relative">
                    <input type="text" name="custom_tasks[]" placeholder="e.g., maintain third-party secure server configurations" class="custom-task-input w-full bg-[#f0f2f5] px-4 py-2 text-xs font-semibold placeholder:text-slate-300 focus:bg-white outline-none rounded-lg focus:shadow-inner focus:border-[#e2e4e9]">
                    <button type="button" class="remove-task-btn hidden text-rose-500 hover:text-rose-700 p-1 transition-colors absolute right-2" title="Remove Task">
                        <i data-lucide="minus-circle" class="w-4 h-4"></i>
                    </button>
                </div>
            </div>

            <div class="pb-2" id="addMoreTasksButtonWrapper">
                <button type="button" id="addMoreTasksBtn" class="inline-flex items-center gap-1.5 text-white bg-[#0b0d17] px-3 py-1.5 rounded-lg text-[10px] font-bold uppercase tracking-wider transition-all shadow-sm cursor-pointer active:scale-95 border-b-2 border-[#f4d068]">
                    <i data-lucide="plus" class="w-3.5 h-3.5 text-[#e07243]"></i> Add Another Task Field
                </button>
            </div>

            <div class="pt-6 border-t border-slate-100 flex justify-end gap-2.5 flex-shrink-0">
                <button type="button" onclick="closeEmailModal()" class="bg-[#f0f2f5] hover:bg-[#e2e4e9] text-[#565d6d] px-5 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="submitDispatchEmailBtn" class="bg-[#e07243] hover:bg-[#d06335] text-white px-5 py-2.5 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-2 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:border-b-0">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Send Email Link
                </button>
            </div>
        </form>
    </div>
</div>

<!-- GLOBAL SYSTEM NOTIFICATION MODAL -->
<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-[#e2e4e9] p-6 sm:p-8 text-center animate-fade-in">
        <div id="notificationIconContainer" class="w-14 h-14 bg-rose-50 text-rose-500 border border-rose-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon"><i data-lucide="alert-triangle" class="w-6 h-6"></i></span>
        </div>
        <h3 id="notificationTitle" class="text-[#565d6d] font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2"></p>
        <button id="notificationButtonText" type="button" onclick="closeNotificationModal()" class="inline-block w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all shadow-md active:scale-95 border-b-2 border-[#f4d068] cursor-pointer">
            Acknowledge Message
        </button>
    </div>
</div>

<script>
    $(document).ready(function() {
        if (window.lucide) {
            lucide.createIcons();
        }

        // Helper function to fetch deepGrouped task assignments dynamically
        function fetchLinkedTasks() {
            const agentId = $('#emailAgentId').val();
            const clientId = $('#emailClientId').val();
            if (!agentId || !clientId) {
                $('#deepGroupedWrapper').addClass('hidden');
                $('#deepGroupedList').empty();
                return;
            }

            $.ajax({
                url: 'api/get_linked_tasks.php',
                type: 'GET',
                dataType: 'json',
                data: {
                    agent_id: agentId,
                    client_id: clientId
                },
                success: function(response) {
                    console.log('Linked tasks fetched:', response.tasks);
                    $('#deepGroupedList').empty();
                    if (response.success && response.tasks && response.tasks.length > 0) {
                        $.each(response.tasks, function(i, task) {
                            const taskHtml = `
                                <div class="group flex justify-between items-center p-2.5 rounded-xl bg-[#f0f2f5] border border-[#e2e4e9] hover:bg-rose-50 hover:border-rose-100 transition-all gap-3">
                                    <div class="flex items-center gap-2 overflow-hidden min-w-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#e07243]/50 flex-shrink-0 group-hover:bg-rose-400"></span>
                                        <span class="text-[11px] font-medium text-[#424856] group-hover:text-rose-800 truncate">${task.question_text}</span>
                                    </div>
                                    <a href="index.php?tab=employee_evaluation&target_agent=${agentId}&unlink_id=${task.assignment_id}"
                                       onclick="return confirm('Completely remove this active task linkage rule?')"
                                       class="text-slate-400 hover:text-rose-600 transition-colors p-1 flex-shrink-0">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </a>
                                </div>
                            `;
                            $('#deepGroupedList').append(taskHtml);
                        });
                        $('#deepGroupedWrapper').removeClass('hidden');
                        if (window.lucide) lucide.createIcons();
                    } else {
                        $('#deepGroupedWrapper').addClass('hidden');
                    }
                },
                error: function() {
                    $('#deepGroupedWrapper').addClass('hidden');
                    $('#deepGroupedList').empty();
                }
            });
        }

        // Active Client Switcher Change Listener
        $('#activeClientContextSelect').on('change', function() {
            const selectedOpt = $(this).find('option:selected');
            const url = selectedOpt.data('url') || '';

            if (url) {
                $('#generatedClientLinkInput').val(url);
                $('#copyClientLinkBtn').css('display', 'inline-flex');
            } else {
                $('#generatedClientLinkInput').val('');
                $('#copyClientLinkBtn').css('display', 'none');
            }
        });

        // Dynamic Client Token Generator trigger
        $("#generateClientLinkBtn").on("click", function() {
            const btn = $(this);
            const agentId = btn.data("agent-id");
            const manualCycle = btn.data("manual-cycle");
            const clientId = $('#activeClientContextSelect').val() || null;

            btn.prop('disabled', true).html('<i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin inline-block mr-1"></i> Generating Packet...');
            if (window.lucide) lucide.createIcons();
            $("#tokenSuccessMsg").addClass("hidden");

            $.ajax({
                url: 'api/generate_client_token.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    agent_id: agentId,
                    client_id: clientId,
                    manual_cycle: manualCycle
                },
                success: function(response) {
                    btn.prop('disabled', false).html('<i data-lucide="link-2" class="w-4 h-4 mr-1"></i> Generate Client Link');
                    if (window.lucide) lucide.createIcons();
                    if (response.success) {
                        $("#emailClickableUrl").attr("href", response.evaluation_url);
                        $("#generatedClientLinkInput").val(response.evaluation_url);
                        $("#copyClientLinkBtn").css('display', 'inline-flex');
                        if (clientId) {
                            $(`#activeClientContextSelect option[value="${clientId}"]`).attr('data-url', response.evaluation_url);
                        }
                    } else {
                        showNotificationModal("Token Generation Fault", response.message, "error",
                            function() {
                                window.location.href = "index.php?tab=employee_evaluation&agent_id=" + agentId;
                            }
                        );
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html('<i data-lucide="link-2" class="w-4 h-4 mr-1"></i> Generate Client Link');
                    if (window.lucide) lucide.createIcons();
                    let errorMessage = "Critical API Router Endpoint connection failure.";
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }
                    showNotificationModal("System Restriction Detected", errorMessage, "error");
                }
            });
        });

        // Copy / Send to Client button click
        $("#copyClientLinkBtn").on("click", function() {
            const inputField = $("#generatedClientLinkInput");
            const agentId = inputField.data("agent-id");
            const agentName = inputField.data("agent-name");
            const targetUrl = inputField.val();

            const activeClientOpt = $('#activeClientContextSelect option:selected');

            $("#emailAgentId").val(agentId);
            $("#emailAgentName").val(agentName);
            $("#emailClickableUrl").attr("href", activeClientOpt.data('url'));

            console.log("targetUrl:", activeClientOpt.data('url'));

            if (activeClientOpt.length && activeClientOpt.val()) {
                const cId = activeClientOpt.val();
                $('#clientSelect').val(cId).trigger('change');
            } else {
                fetchLinkedTasks();
            }

            $('#emailDispatchModal').removeClass('hidden').fadeIn(200).css('display', 'flex');
        });

        // Client selection dropdown inside email modal
        $('#clientSelect').on('change', function() {
            var inputField = $(this).find('option:selected');
            var domainURLs = inputField.data("main-url");
            var selectedOption = $(this).find('option:selected');
            var clientId = selectedOption.data('id');
            var clientName = selectedOption.data('name');
            var clientEmail = selectedOption.data('email');

            var evaluationUrl = selectedOption.data('secure-token') ? domainURLs + '?token=' + selectedOption.data('secure-token') + '&evaluation_period=' + selectedOption.data('evaluation-period') : '';

            $('#emailClientId').val(clientId);
            $('#emailClientName').val(clientName);
            $('#emailClientAddress').val(clientEmail);
            $('#emailClickableUrl').attr('href', evaluationUrl);

            fetchLinkedTasks();
        });

        $("#emailDispatchForm").on("submit", function(e) {
            e.preventDefault();
            const submitBtn = $("#submitDispatchEmailBtn");

            showLoadingModal(
                "Dispatching...",
                "Mailing client evaluation URL via system gateway... Please hold.",
                "mail",
                "Transaction Active"
            );

            if (window.lucide) lucide.createIcons();

            $.ajax({
                url: 'api/send_client_email.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    agent_id: $("#emailAgentId").val(),
                    agent_name: $("#emailAgentName").val(),
                    client_id: $("#emailClientId").val(),
                    client_name: $("#emailClientName").val(),
                    client_email: $("input[name='emailClientAddress[]']").val() ? $("input[name='emailClientAddress[]']").val().split(',').map(function(e) {
                        return e.trim();
                    }) : [],
                    evaluation_url: $("#emailClickableUrl").attr("href"),
                    question_ids: $("#multiQuestionSelect").val(),
                    custom_tasks: $("input[name='custom_tasks[]']").map(function() {
                        return $(this).val();
                    }).get()
                },
                success: function(response) {
                    hideLoadingModal();

                    submitBtn.prop('disabled', false).html('<i data-lucide="send" class="w-3.5 h-3.5 mr-1"></i> Send Email Link');
                    if (window.lucide) lucide.createIcons();

                    if (response.success) {
                        closeEmailModal();
                        showNotificationModal("Send Email Success", response.message, "success");
                        setTimeout(function() {
                            closeNotificationModal();
                            window.location.reload();
                        }, 2000);
                    } else {
                        showNotificationModal(
                            "Email Delivery Paused",
                            response.message || "An unexpected configuration warning halted distribution.",
                            "error"
                        );
                    }
                },
                error: function(xhr) {
                    submitBtn.prop('disabled', false).html('<i data-lucide="send" class="w-3.5 h-3.5 mr-1"></i> Dispatch Link Packet');
                    if (window.lucide) lucide.createIcons();
                    let errorMsg = "Critical breakdown: Unable to establish contact with the email routing pipeline.";
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    showNotificationModal("Pipeline Connection Failed", errorMsg, "error");
                }
            });
        });

        $('#addMoreTasksBtn').on('click', function(e) {
            e.preventDefault();
            if ($('.custom-task-input').first().prop('disabled')) return;

            const newRow = `
            <div class="flex items-center gap-2 custom-task-row dynamic-row hidden bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl p-1 relative">
                <input type="text" name="custom_tasks[]" placeholder="Specify next assignment duty..." class="custom-task-input w-full bg-[#f0f2f5] px-4 py-2 text-xs font-semibold placeholder:text-slate-300 focus:bg-white outline-none rounded-lg focus:shadow-inner">
                <button type="button" class="remove-task-btn text-rose-500 hover:text-rose-700 p-1 absolute right-2" title="Remove Task">
                    <i data-lucide="minus-circle" class="w-4 h-4"></i>
                </button>
            </div>
        `;

            $('#customTasksContainer').append(newRow);
            $('.custom-task-row.dynamic-row').last().slideDown(150, function() {
                if (window.lucide) lucide.createIcons();
            }).removeClass('dynamic-row');
            $('.remove-task-btn').removeClass('hidden');
            $('#addMoreTasksBtn').removeClass('hidden');
        });

        $(document).on('click', '.remove-task-btn', function(e) {
            e.preventDefault();
            const row = $(this).closest('.custom-task-row');
            row.slideUp(150, function() {
                $(this).remove();
                if ($('.custom-task-row').length <= 1) {
                    $('.remove-task-btn').addClass('hidden');
                }
            });
        });
    });

    function closeEmailModal() {
        $("#emailDispatchModal").addClass("hidden").css('display', 'none');
        $("#emailClientId").val('');
        $("#emailClientName").val('');
        $("#emailClientAddress").val('');
        $("#deepGroupedWrapper").addClass("hidden");
        $("#deepGroupedList").empty();
    }

    function showNotificationModal(title, text, type = "success", buttonAction = null) {
        $("#notificationTitle").text(title);
        $("#notificationText").text(text);

        if (type === "success") {
            $("#notificationIconContainer").removeClass("bg-rose-50 text-rose-500 border-rose-100").addClass("bg-emerald-50 text-emerald-500 border-emerald-100");
            $("#notificationIcon").html('<i data-lucide="check-circle" class="w-6 h-6"></i>');
        } else {
            $("#notificationIconContainer").removeClass("bg-emerald-50 text-emerald-500 border-emerald-100").addClass("bg-rose-50 text-rose-500 border-rose-100");
            $("#notificationIcon").html('<i data-lucide="alert-octagon" class="w-6 h-6"></i>');
        }
        if (window.lucide) lucide.createIcons();

        $('#notificationButtonText').off('click').on('click', function() {
            closeNotificationModal();
            if (buttonAction && typeof buttonAction === 'function') {
                buttonAction();
            }
        });
        $("#globalNotificationModal").removeClass("hidden");
    }

    function closeNotificationModal() {
        $("#globalNotificationModal").addClass("hidden");
    }
</script>