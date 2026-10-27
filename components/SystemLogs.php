<?php
/**
 * components/SystemLogs.php - Granular Security & Audit Trail Presentation Suite
 */

// Fetch parameters from the main SPA router or fall back to native parameters safely
$logSearch = trim($_GET['log_search'] ?? '');
$logTypeFilter = $_GET['log_type'] ?? 'all';
$logLimit = 500; // Increased threshhold capacity to allow proper pagination arrays

// Standardized Query String mapping exactly to your active table schema arrays
$logQueryStr = "
    SELECT id, user_id, user_role, action, module, target_id, description, meta_data, created_at 
    FROM activity_logs 
    WHERE 1=1
";
$params = [];
$types = "";

if (!empty($logSearch)) {
    $logQueryStr .= " AND (description LIKE ? OR action LIKE ? OR module LIKE ?)";
    $searchWildcard = "%" . $logSearch . "%";
    $params[] = &$searchWildcard;
    $params[] = &$searchWildcard;
    $params[] = &$searchWildcard;
    $types .= "sss";
}

if ($logTypeFilter !== 'all') {
    $logQueryStr .= " AND module = ?";
    $params[] = &$logTypeFilter;
    $types .= "s";
}

$logQueryStr .= " ORDER BY created_at DESC LIMIT ?";
$params[] = &$logLimit;
$types .= "i";

$stmt = $conn->prepare($logQueryStr);
if (!empty($types)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logsResult = $stmt->get_result();

$logsArray = [];
$sectionCounts = ['Authentication' => 0, 'Employee Management' => 0, 'Evaluation' => 0, 'Total' => 0];

while ($row = $logsResult->fetch_assoc()) {
    $logsArray[] = $row;
    $sectionCounts['Total']++;
    if (isset($sectionCounts[$row['module']])) {
        $sectionCounts[$row['module']]++;
    }
}
?>
<div class="space-y-6 animate-fade-in">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div data-log-filter="all" class="log-stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-slate-200/60 cursor-pointer select-none hover:shadow-md hover:border-slate-300 transition-all">
            <div class="w-12 h-12 bg-slate-100 text-slate-700 rounded-xl flex items-center justify-center flex-shrink-0">
                <i data-lucide="database" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Cached Trailing Logs</p>
                <h3 class="text-2xl font-bold text-slate-800 mt-0.5"><?= str_pad($sectionCounts['Total'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-log-filter="Authentication" class="log-stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-slate-200/60 cursor-pointer select-none hover:shadow-md hover:border-slate-300 transition-all">
            <div class="w-12 h-12 bg-indigo-50 text-indigo-600 border border-indigo-100/40 rounded-xl flex items-center justify-center flex-shrink-0">
                <i data-lucide="shield-check" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Auth Passports</p>
                <h3 class="text-2xl font-bold text-slate-800 mt-0.5"><?= str_pad($sectionCounts['Authentication'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-log-filter="Employee Management" class="log-stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-slate-200/60 cursor-pointer select-none hover:shadow-md hover:border-slate-300 transition-all">
            <div class="w-12 h-12 bg-emerald-50 text-emerald-600 border border-emerald-100/40 rounded-xl flex items-center justify-center flex-shrink-0">
                <i data-lucide="user-cog" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Registry Personnel Ops</p>
                <h3 class="text-2xl font-bold text-slate-800 mt-0.5"><?= str_pad($sectionCounts['Employee Management'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-log-filter="Evaluation" class="log-stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-slate-200/60 cursor-pointer select-none hover:shadow-md hover:border-slate-300 transition-all">
            <div class="w-12 h-12 bg-amber-50 text-amber-600 border border-amber-100/40 rounded-xl flex items-center justify-center flex-shrink-0">
                <i data-lucide="file-spreadsheet" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Scorecard Matrices committed</p>
                <h3 class="text-2xl font-bold text-slate-800 mt-0.5"><?= str_pad($sectionCounts['Evaluation'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
        <div class="p-6 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <span class="bg-slate-900 text-white p-2.5 rounded-xl">
                    <i data-lucide="history" class="w-4 h-4"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-slate-800">System Activity Audit Trail</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Real-time immutable operation logs and exception monitoring telemetry.</p>
                </div>
            </div>
            <div class="w-full sm:w-auto">
                <div class="relative w-full sm:w-64">
                    <input type="text" id="logMasterSearch" placeholder="Filter audit trail logs..." class="w-full pl-10 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 focus:bg-white outline-none transition-all font-semibold text-slate-700">
                    <span class="absolute left-3.5 top-3 text-slate-400">
                        <i data-lucide="search" class="w-4 h-4"></i>
                    </span>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-separate border-spacing-0">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 font-bold text-[10px] uppercase tracking-wider">
                        <th class="px-6 py-4 border-b border-slate-200/60 w-[20%]">Timestamp</th>
                        <th class="px-6 py-4 border-b border-slate-200/60 w-[20%]">User Profile</th>
                        <th class="px-6 py-4 border-b border-slate-200/60 w-[15%]">Operation Node</th>
                        <th class="px-6 py-4 border-b border-slate-200/60 w-[35%]">Activity Log Statement</th>
                        <th class="px-6 py-4 border-b border-slate-200/60 w-[10%] text-center">Metadata</th>
                    </tr>
                </thead>
                <tbody id="systemLogTableBody" class="divide-y divide-slate-100 text-xs">
                    <?php if (empty($logsArray)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-16 text-slate-400 font-medium italic">
                                No system operations recorded inside the active lookup criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logsArray as $log): 
                            $badgeColor = 'bg-slate-100 text-slate-600 border border-slate-200/60';
                            if ($log['module'] === 'Authentication') $badgeColor = 'bg-indigo-50 text-indigo-600 border border-indigo-100/50';
                            elseif ($log['module'] === 'Employee Management') $badgeColor = 'bg-emerald-50 text-emerald-600 border border-emerald-100/50';
                            elseif ($log['module'] === 'Evaluation') $badgeColor = 'bg-amber-50 text-amber-600 border border-amber-100/50';
                            elseif ($log['module'] === 'Email Dispatch') $badgeColor = 'bg-slate-100 text-slate-600 border border-slate-200/60';
                        ?>
                            <tr class="hover:bg-slate-50/50 transition-colors log-data-row" data-module="<?= htmlspecialchars($log['module']) ?>">
                                <td class="px-6 py-4 font-medium text-slate-400 whitespace-nowrap">
                                    <?= date("M d, Y • H:i:s", strtotime($log['created_at'])) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-700">ID: #<?= $log['user_id'] ?: 'System Guest' ?></div>
                                    <div class="text-[10px] text-slate-400 font-bold uppercase tracking-wide mt-0.5"><?= htmlspecialchars($log['user_role'] ?: 'Public Route Token') ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="text-[9px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider inline-block <?= $badgeColor ?>">
                                        <?= htmlspecialchars($log['module']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 font-medium text-slate-600 leading-normal max-w-xs break-words">
                                    <span class="font-bold text-slate-800 uppercase text-[10px] block mb-0.5">[<?= htmlspecialchars($log['action']) ?>]</span>
                                    <?= htmlspecialchars($log['description']) ?>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <?php if (!empty($log['meta_data'])): ?>
                                        <button type="button" 
                                                data-metadata='<?= htmlspecialchars($log['meta_data'], ENT_QUOTES, 'UTF-8') ?>' 
                                                class="inspect-log-meta-btn inline-flex p-2 text-slate-400 hover:text-indigo-600 hover:bg-slate-100 rounded-xl transition-all">
                                            <i data-lucide="code" class="w-4 h-4"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="text-slate-300 font-bold">---</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-4">
            <div class="text-slate-400 font-semibold text-[10px] uppercase tracking-wide">
                Showing <span id="logDisplayCount" class="text-slate-700 font-bold">0</span> of <span id="logTotalCount" class="text-slate-700 font-bold"><?= count($logsArray) ?></span> total matched operational records
            </div>
            <div id="logPaginationControls" class="flex items-center gap-1"></div>
        </div>
    </div>
</div>

<div id="logMetaInspectorModal" class="hidden fixed inset-0 z-[200] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm animate-fade-in">
    <div class="bg-white w-full max-w-xl rounded-2xl shadow-2xl overflow-hidden border border-slate-200 flex flex-col max-h-[85vh]">
        <div class="bg-slate-900 p-4 px-5 text-white flex justify-between items-center border-b border-slate-800">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2"><i data-lucide="braces" class="w-4 h-4 text-indigo-400"></i> Metadata Context Object</h3>
            <button type="button" onclick="closeLogMetaModal()" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="p-6 overflow-auto flex-1 bg-slate-950 font-mono text-xs text-emerald-400 leading-relaxed rounded-b-2xl shadow-inner">
            <pre id="modalJsonPre" class="whitespace-pre-wrap break-all"></pre>
        </div>
    </div>
</div>

<script>
    if (typeof initializeSystemLogsComponent === 'function') {
        initializeSystemLogsComponent();
    } else {
        // Fallback catch if loaded out-of-bounds
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof initializeSystemLogsComponent === 'function') initializeSystemLogsComponent();
        });
    }
</script>