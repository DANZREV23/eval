<?php
/**
 * EvaluationSummary.php - Cleaned Balanced Scorecard Matrix Suite
 * Displays a unified high-level snapshot overview tracking row parameters.
 */

// 1. DATA PREPARATION
$selectedYear = (int)($_GET['eval_year'] ?? date('Y'));
$displayAgentId = ($app->user['role'] === 'Agent') ? $app->user['id'] : ($_GET['agent_id'] ?? null);

// 2. ROLE-BASED AGENT LISTING
if ($app->user['role'] === 'Client') {
    $agentList = $app->getAvailableAgents($conn);
} else if ($app->user['role'] === 'Agent') {
    $agentList = $app->getUserEvaluations($conn, $app->user['id']);
} else {
    $agentList = $app->getUsersByRoles($conn, 'Agent');
}

// 3. FETCH DASHBOARD STATS
$dashboardStats = $app->getDashboardStats($conn, $app->user['id'], $app->user['role']);

// 4. FETCH DETAILS
$groupedData = [];
$performance = null;
if ($displayAgentId && $app->canViewAgent($conn, $displayAgentId)) {
    $performance = $app->getWeightedPerformance($conn, $displayAgentId, $selectedYear, null);
}

$sidebarFilter = $_GET['filter'] ?? 'all';

echo "<script>
    window.currentUserId = " . json_encode($app->user['id']) . ";
</script>";

// UI REVISION: Pre-compiled flat metrics array mappings to show grades instantly per cycle period without nesting drawer tables
$compiledPeriodTracks = [];
$processedAgentCycles = []; // 🔥 Deduplication tracker to prevent agent row multiplication

/**
 * Processes and loads agent evaluation data parameters synchronously on the backend.
 */
function loadAgentDataInPhp($agentId, $year, $agentName, $dueType) {
    global $app, $conn;
    try {
        $performance = $app->getWeightedPerformance($conn, $agentId, $year, $dueType);
        $result = $app->getPerformanceSummary($conn, $agentId, $year, $dueType);
        $history = [];
        if (method_exists($app, 'getPerformanceSummary') && $result) {
            while ($row = $result->fetch_assoc()) {
                $history[$row['evaluator_name']][] = $row;
            }
        } else {
            $history = $performance['history'] ?? [];
        }
        return [
            'success'     => true,
            'agent_id'    => (int)$agentId,
            'agent_name'  => $agentName,
            'performance' => $performance,
            'history'     => $history
        ];
    } catch (Exception $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

if ($agentList) {
    while ($row = $agentList->fetch_assoc()) {
        $agentId = $row['id'] ?? $row['agent_id'];
        $nameTrimmed = trim($row['agent_name'] ?? $row['name']);
        $cycleType = $row['current_due_type'] ?? 'Annual Review';
        $statusValue = $row['eval_status'] ?? 'In Progress';

        // 🔥 DEDUPLICATION CHECK: Skip if agent + cycle combination has already been compiled
        $dedupKey = $agentId . '_' . $cycleType;
        if (isset($processedAgentCycles[$dedupKey])) {
            continue;
        }
        $processedAgentCycles[$dedupKey] = true;

        // Direct instant extraction loop calculations matching requirements
        $liveWeightCycle = $app->getWeightedPerformance($conn, $agentId, $selectedYear, $cycleType);
        $clientRating = isset($liveWeightCycle['breakdown']['Client']) ? (float)$liveWeightCycle['breakdown']['Client'] : 0;
        $asRating = isset($liveWeightCycle['breakdown']['Supervisor']) ? (float)$liveWeightCycle['breakdown']['Supervisor'] : 0;

        $hrDetailsPayload = loadAgentDataInPhp($agentId, $selectedYear, $nameTrimmed, $cycleType);
        $attendanceTotalWeightedScore = 0;
        $finalWorkplaceConductRating = 0;
        $finalHRGrade = 0;

        if ($hrDetailsPayload && $hrDetailsPayload['success']) {
            $finalGroupedMatrix = [];
            foreach (($hrDetailsPayload['history'] ?? []) as $nameKey => $rows) {
                if (empty($rows) || !is_array($rows)) continue;
                foreach ($rows as $item) {
                    $role = $item['evaluator_role'];
                    $category = $item['category'];
                    if (!isset($finalGroupedMatrix[$role])) $finalGroupedMatrix[$role] = ['categories' => []];
                    if (!isset($finalGroupedMatrix[$role]['categories'][$category])) {
                        $finalGroupedMatrix[$role]['categories'][$category] = ['running_sum' => 0, 'valid_count' => 0];
                    }
                    if ($item['score'] !== 'NA' && $item['score'] !== 'N/A' && is_numeric($item['score'])) {
                        $finalGroupedMatrix[$role]['categories'][$category]['running_sum'] += (float)$item['evaluation_rating_score'];
                        $finalGroupedMatrix[$role]['categories'][$category]['valid_count']++;
                    }
                    if ($role === 'HR' && $category === 'Attendance Assessment') {
                        $nameAttr = strtolower(trim($item['question_text']));
                        $scoreVal = (float)$item['score'];
                        if ($item['score'] === 'NA' || $item['score'] === 'N/A') continue;
                        if ($nameAttr === 'tardiness') $attendanceTotalWeightedScore += $scoreVal * 0.30;
                        if ($nameAttr === 'absences') $attendanceTotalWeightedScore += $scoreVal * 0.50;
                        if ($nameAttr === 'half day') $attendanceTotalWeightedScore += $scoreVal * 0.10;
                        if ($nameAttr === 'undertime') $attendanceTotalWeightedScore += $scoreVal * 0.10;
                    }
                }
            }
            
            if (isset($finalGroupedMatrix['HR']['categories']['Workplace Conduct Assessment']) && $finalGroupedMatrix['HR']['categories']['Workplace Conduct Assessment']['valid_count'] > 0) {
                $finalWorkplaceConductRating = $finalGroupedMatrix['HR']['categories']['Workplace Conduct Assessment']['running_sum'] / $finalGroupedMatrix['HR']['categories']['Workplace Conduct Assessment']['valid_count'];
            }
            if ($attendanceTotalWeightedScore > 0 || $finalWorkplaceConductRating > 0) {
                $finalHRGrade = (number_format($attendanceTotalWeightedScore,2) + number_format($finalWorkplaceConductRating,2)) / 2;
            }
        }

        // Format hire date parameters
        $rawDateHired = $row['date_hired'] ?? '';
        $hireMonthSearchStr = '';
        $hireMonthNum = '';
        if (!empty($rawDateHired) && $rawDateHired !== '---') {
            $timeHired = strtotime($rawDateHired);
            if ($timeHired) {
                $hireMonthSearchStr = strtolower(date("F M m Y-m-d", $timeHired));
                $hireMonthNum = date("m", $timeHired);
            }
        }

        // 🔥 MULTI-CLIENT HANDLING
        $clientSets = $liveWeightCycle['client_sets'] ?? [];

        // 🔥 GROUP MULTI-CLIENT SETS INTO A SINGLE ROW PER AGENT
if (!empty($clientSets)) {
    // 1. Combine client names into a single comma-separated string
    $clientNames = array_column($clientSets, 'client_label');
    $combinedClientNames = implode(', ', array_unique(array_filter(array_map(fn($n) => trim((string)$n, " \t\n\r\0\x0B,"), $clientNames))));
    

    // 2. Aggregate / average the client ratings
    $clientScores = array_map(function($cSet) {
        return (float)($cSet['breakdown']['Client'] ?? 0);
    }, $clientSets);
    // $overallClientRating = count($clientScores) > 0 ? (array_sum($clientScores) / count($clientScores)) : $clientRating;
    $overallClientRating = isset($clientSets[0]['final_score']) && is_numeric($clientSets[0]['final_score'])
        ? (float)$clientSets[0]['final_score']
        : '---';

    // 3. Use pre-calculated final_score from clientSets or calculate using overall client average
    // $cFinalScore = isset($clientSets[0]['final_score']) && is_numeric($clientSets[0]['final_score'])
    //     ? (float)$clientSets[0]['final_score']
    //     : (($overallClientRating * 0.40) + ($asRating * 0.20) + ($finalHRGrade * 0.40));
    $cFinalScore = isset($clientSets[0]['final_score']) && is_numeric($clientSets[0]['final_score'])
        ? (($overallClientRating * 0.40) + ($asRating * 0.20) + ($finalHRGrade * 0.40))
        : '---';

    // 4. Push exactly 1 aggregated record for the agent
    $compiledPeriodTracks[] = [
        'id' => $agentId,
        'agent_name' => $nameTrimmed,
        'email' => $row['email'] ?? '---',
        'position' => $row['position'] ?? '---',
        'date_hired' => $rawDateHired,
        'hire_month_search' => $hireMonthSearchStr,
        'hire_month_num' => $hireMonthNum,
        'client_name' => $combinedClientNames,
        'cycle_type' => $cycleType,
        'status' => $statusValue,
        'client_rating' => number_format($overallClientRating, 2),
        'as_rating' => number_format($asRating, 2),
        'hr_rating' => number_format($finalHRGrade, 2),
        'final_grade' => number_format($cFinalScore, 2),
        'client_sets' => $clientSets // Retains raw individual client sets for modal/drilldown views if needed
    ];
} else {
    // Fallback for single client or unassigned client evaluations
    $finalEvaluationScore = ($clientRating * 0.40) + ($asRating * 0.20) + ($finalHRGrade * 0.40);

    $compiledPeriodTracks[] = [
        'id' => $agentId,
        'agent_name' => $nameTrimmed,
        'email' => $row['email'] ?? '---',
        'position' => $row['position'] ?? '---',
        'date_hired' => $rawDateHired,
        'hire_month_search' => $hireMonthSearchStr,
        'hire_month_num' => $hireMonthNum,
        'client_name' => $row['client_name'] ?? 'Unassigned Client',
        'cycle_type' => $cycleType,
        'status' => $statusValue,
        'client_rating' => number_format($clientRating, 2),
        'as_rating' => number_format($asRating, 2),
        'hr_rating' => number_format($finalHRGrade, 2),
        'final_grade' => number_format($finalEvaluationScore, 2)
    ];
}
    }
}
?>

<script>
    $(document).ready(function() {
        lucide.createIcons();

        $(window).on('resize', function() {
            clearTimeout(window.resizeFilterTimeout);
            window.resizeFilterTimeout = setTimeout(function() {
                filterAgentTable();
            }, 150);
        });

        $(document).on('click', '.view-performance-btn', function(e) {
            const agentId = $(this).data('id');
            const year = parseInt($(this).data('year'));
            const agentName = $(this).data('name');
            const dueType = $(this).data('due-type') || '';
            
            $('#performanceModal').data('agent-id', agentId)
                                  .data('year', year)
                                  .data('name', agentName)
                                  .data('base-due-type', dueType);

            $('#modal-cycle-filter').val('');
            $('#modalPdfBtn').attr('href', `api/export_pdf.php?agent_id=${agentId}&eval_year=${year}&agent_name=${agentName}&due_type=${encodeURIComponent(dueType)}`);
            $('#performanceModal').removeClass('hidden').css('display', 'flex');
            $('#modalBody').html('<div class="flex flex-col items-center justify-center py-20 gap-3"><div class="animate-spin rounded-full h-10 w-10 border-4 border-[#e07243] border-t-transparent"></div><span class="text-xs font-bold uppercase tracking-wider text-[#e07243] animate-pulse">Compiling Matrix...</span></div>');
            
            loadAgentData(agentId, year, agentName, dueType);
        });

        $(document).on('change', '#modal-cycle-filter', function() {
            const modalEl = $('#performanceModal');
            const agentId = modalEl.data('agent-id');
            const agentName = modalEl.data('name');
            const baseYear = parseInt(modalEl.data('year'));
            const baseDueType = modalEl.data('base-due-type');
            
            const selectedCycleValue = $(this).val();
            let finalQueryCycle = selectedCycleValue === "" ? baseDueType : selectedCycleValue;
            
            if(agentId) {
                $('#modalBody').html('<div class="flex flex-col items-center justify-center py-20 gap-3"><div class="animate-spin rounded-full h-10 w-10 border-4 border-[#e07243] border-t-transparent"></div><span class="text-xs font-bold uppercase tracking-wider text-[#e07243] animate-pulse">Switching Cycle Parameters...</span></div>');
                $('#modalPdfBtn').attr('href', `api/export_pdf.php?agent_id=${agentId}&eval_year=${baseYear}&agent_name=${agentName}&due_type=${encodeURIComponent(finalQueryCycle)}`);
                loadAgentData(agentId, baseYear, agentName, finalQueryCycle);
            }
        });

        $(document).on('click', '.revoke-btn', function() {
            const btn = $(this);
            const evalId = btn.data('eval-id');
            const agentId = btn.data('agent-id');
            const agentName = btn.data('agent-name');
            const year = $('#yearSelect').val() || new Date().getFullYear();

            showNotificationModal(
                "Confirm Record Revocation", 
                "Are you sure you want to permanently remove this assessment from history parameters? Live scorecard calculations will shift instantly.", 
                "error", 
                function() {
                    btn.prop('disabled', true).text('...');
                    $.ajax({
                        url: 'api/delete_evaluation.php',
                        type: 'POST',
                        dataType: 'json',
                        data: { delete_eval_id: evalId },
                        success: function(response) {
                            if (response.success) {
                                loadAgentData(agentId, year, agentName);
                                $('#main-container').load(window.location.href + ' #main-container > *', function() {
                                    filterAgentTable();
                                    lucide.createIcons();
                                });
                                showNotificationModal("Revoke Verified", "The performance log row record context has been updated.", "success");
                            } else {
                                showNotificationModal("Revocation Dropped", response.message || "The database pipeline rejected processing changes.", "error");
                            }
                        },
                        error: function() {
                            showNotificationModal("Server Pipeline Fault", "Unable to establish secure handshake with execution endpoints.", "error");
                        }
                    });
                }
            );
        });

        $('#performanceModal').on('click', function(e) {
            if (e.target === this) closeModal();
        });
        $(document).on('keydown', function(e) {
            if (e.key === "Escape") closeModal();
        });
    });

    function updateYear() {
        const year = document.getElementById('yearSelect').value;
        const urlParams = new URLSearchParams(window.location.search);
        urlParams.set('eval_year', year);
        window.location.search = urlParams.toString();
    }

    function closeModal() {
        $('#performanceModal').addClass('hidden').css('display', 'none');
    }

    function loadAgentData(agentId, year, agentName, dueType) {
        $('#modalBody').css('opacity', '0.5');
        $.ajax({
            url: 'api/get_agent_details.php',
            type: 'GET',
            data: {
                agent_id: agentId,
                eval_year: year,
                agent_name: agentName,
                due_type: dueType
            },
            success: function(response) {
                if (response.success) {
                    renderPerformanceModal(response, dueType);
                    $('#modalBody').css('opacity', '1');
                }
            }
        });
    }

    function renderPerformanceModal(data, dueType) {
        let clientScore = parseFloat(data.performance.breakdown.Client) || 0;
        let supervisorScore = parseFloat(data.performance.breakdown.Supervisor) || 0;
        let hrScore = parseFloat(data.performance.breakdown.HR) || 0;
        let totalWeighted = parseFloat(data.performance.total) || 0;
        let asSignatureHtml = '_______________________';
        let hrSignatureHtml = '_______________________';
        let employeeSignatureHtml = '_______________________';

        if (data.agent_name) {
            employeeSignatureHtml = `<span class="underline decoration-slate-300 font-bold text-slate-800">${data.agent_name}</span>`;
        }
        const userIsHR = (<?php echo json_encode($_SESSION['auth_user']['role'] === 'HR'); ?>);
        
        if (userIsHR && clientScore > 0 && supervisorScore > 0 && hrScore > 0) {
            $('#hr-email-action-trigger').removeClass('hidden').addClass('block');
            if (window.lucide) lucide.createIcons();
            
            $('#modalSendAgentEmailBtn').off('click').on('click', function() {
                const activeFilterVal = $('#modal-cycle-filter').val() || '';
                const targetBtn = $(this);
                
                targetBtn.prop('disabled', true).css('opacity', '0.7');
                // targetBtn.find('span').text('Mailing Document Stream...');

                // 🔥 SHOW TRANSPARENT LOADING OVERLAY MODAL INSTANTLY
                // $('#sendingEmailModal').removeClass('hidden').css('display', 'flex');
                showLoadingModal(
                    "Dispatching Scorecard",
                    "Mailing performance document packet via system gateway... Please hold.",
                    "mail",
                    "Transaction Active"
                );
                
                $.ajax({
                    url: 'api/send_agent_scorecard_email.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        agent_id: data.agent_id,
                        eval_year: $('#performanceModal').data('year') || 2026,
                        due_type: dueType
                    },
                    success: function(response) {

                        // 🔥 HIDE MODAL WHEN DONE
                        hideLoadingModal();

                        // targetBtn.prop('hidden', true).css('display', 'none').html('<i data-lucide="send" class="w-3.5 h-3.5 mr-1"></i> Send Email Link');
                        lucide.createIcons();

                        if (response.success) {
                            if (typeof showNotificationModal === 'function') {
                                showNotificationModal("Scorecard Sent", "The dynamic scorecard has been successfully dispatched to the agent.", "success");
                            } else {
                                alert("Mailing transaction complete.");
                            }
                        } else {
                            alert("Error: " + response.message);
                        }
                    },
                    error: function(xhr) {
                        targetBtn.prop('disabled', false).html('<i data-lucide="send" class="w-3.5 h-3.5 mr-1"></i> Dispatch Link Packet');
                        lucide.createIcons();
                        let errorMsg = "Critical breakdown: Unable to establish contact with the email routing pipeline.";
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        showNotificationModal("Pipeline Connection Failed", errorMsg, "error");
                    }
                });
            });
        } else {
            $('#hr-email-action-trigger').removeClass('block').addClass('hidden');
        }

        let html = '';
        let hrEntries = [];
        let clientFinalScore = 0;
        $.each(data.history, function(evaluatorName, entries) {
            let evaluatorRole = entries[0].evaluator_role;
            let roleComment = entries[0].comments || '';
            clientFinalScore = parseFloat(entries[0].client_final_score) || 0;
            weight_percentage = parseFloat(entries[0].weight_percentage) || 0;

            if (evaluatorRole === 'HR') {
                hrEntries = entries;
                return;
            }
            if (evaluatorRole === 'Supervisor') {
                asSignatureHtml = `<span class="underline decoration-slate-300 font-bold text-slate-800">${evaluatorName}</span>`;
            }

            let createdAt = new Date(entries[0].created_at).toLocaleDateString('en-US', {
                month: 'short', day: '2-digit', year: 'numeric'
            });
            let firstInitial = evaluatorName.charAt(0).toUpperCase();

            let revokeBtn = '';
            let myBadge = '';
            if (entries[0].evaluator_id == currentUserId) {
                revokeBtn = `<button type="button" class="revoke-btn bg-rose-50 hover:bg-rose-600 p-1.5 px-3 rounded-lg border border-rose-200 text-rose-500 hover:text-white text-[10px] font-bold uppercase transition-all shadow-sm cursor-pointer" data-eval-id="${entries[0].evaluation_id}" data-agent-id="${data.agent_id}">Revoke</button>`;
                myBadge = `<span class="text-[9px] bg-[#0b0d17] border border-slate-800 text-white px-2 py-0.5 rounded-md font-bold uppercase ml-2 tracking-wide">My Entry</span>`;
            }

            let competenciesRows = [];
            let taskSpecificRows = [];
            let compTotal = 0, compCount = 0;
            let taskTotal = 0, taskCount = 0;

            entries.forEach(row => {
                let scoreValue = parseFloat(row.score);
                if (row.score === 'NA' || row.score === 'N/A' || isNaN(scoreValue)) {
                    scoreValue = null;
                }

                if (row.category && (row.category.toLowerCase().includes('task') || row.category.toLowerCase().includes('specific'))) {
                    taskSpecificRows.push(row);
                    if (scoreValue !== null) {
                        taskTotal += scoreValue;
                        taskCount++;
                    }
                } else {
                    competenciesRows.push(row);
                    if (scoreValue !== null) {
                        compTotal += scoreValue;
                        compCount++;
                    }
                }
            });

            let compAvgVal = compCount > 0 ? (compTotal / compCount) : 0;
            let taskAvgVal = taskCount > 0 ? (taskTotal / taskCount) : 0;

            let compAvg = compCount > 0 ? compAvgVal.toFixed(2) : '---';
            let taskAvg = taskCount > 0 ? taskAvgVal.toFixed(2) : '---';

            let calculatedClientTotal = 0;
            if (compCount > 0 && taskCount > 0) {
                calculatedClientTotal = (compAvgVal + taskAvgVal) / 2;
            } else if (compCount > 0) {
                calculatedClientTotal = compAvgVal;
            } else if (taskCount > 0) {
                calculatedClientTotal = taskAvgVal;
            }

            let calculatedRoleTotal = calculatedClientTotal > 0 ? calculatedClientTotal.toFixed(2) : (parseFloat(data.performance.breakdown[evaluatorRole]) || 0).toFixed(2);

            html += `
        <div class="bg-white rounded-2xl border border border-[#e2e4e9] shadow-sm overflow-hidden mb-6 animate-fade-in">
            <div class="bg-[#0b0d17] p-4 flex justify-between items-center border-b border-slate-900 gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-8 h-8 bg-[#e07243] rounded-lg flex items-center justify-center text-white font-bold text-sm flex-shrink-0 border-b-2 border-[#f4d068]">${firstInitial}</div>
                    <div class="min-w-0">
                        <h3 class="text-xs font-bold text-white uppercase tracking-wider truncate">${evaluatorName} - ${evaluatorRole.split(',').map(role => role.trim()).find(role => role.toLowerCase() === 'client')?.toUpperCase() || 'supervisor'}'S REVIEW ${myBadge}</h3>
                        <p class="text-[9px] text-slate-400 font-semibold uppercase tracking-wide mt-0.5">${createdAt} • Verified Registry Log</p>
                    </div>
                </div>
                <div class="flex-shrink-0">${revokeBtn}</div>
            </div>

            <div class="p-5 space-y-6">
                <div class="overflow-x-auto border border-[#e2e4e9] rounded-xl">
                    <table class="w-full text-left text-xs min-w-[500px]">
                        <thead>
                            <tr class="bg-[#f0f2f5] border-b border-[#e2e4e9] text-[#565d6d] font-bold text-[10px] uppercase tracking-wider">
                                <th class="px-4 py-3 w-[30%]">Competencies</th>
                                <th class="px-4 py-3 w-[55%] border-l border-[#e2e4e9]">Details / Description Criteria</th>
                                <th class="px-4 py-3 w-[15%] text-center border-l border-[#e2e4e9]">Rating</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e2e4e9] text-[#424856] font-medium">
                            ${competenciesRows.map(row => {
                                let isNa = (row.score === 'NA' || row.score === 'N/A');
                                return `
                                <tr class="${isNa ? 'bg-amber-50/40 text-amber-900/70' : ''}">
                                    <td class="px-4 py-3 font-bold text-[#565d6d] uppercase text-[10px]">${row.question_text}</td>
                                    <td class="px-4 py-3 border-l border-[#e2e4e9] text-slate-500 leading-relaxed">${(row.question_desc || 'System benchmark item.').replaceAll('.,', '.<br>').replace(/,$/, '')}</td>
                                    <td class="px-4 py-3 text-center border-l border-[#e2e4e9] font-bold text-sm ${isNa ? 'text-amber-600' : 'text-[#424856]'}"}>${row.score}</td>
                                </tr>`;
                            }).join('')}
                            <tr class="bg-[#0b0d17] text-white font-bold text-[10px] uppercase tracking-wider">
                                <td colspan="2" class="px-4 py-3 text-right">Key Competencies Summary:</td>
                                <td class="px-4 py-3 text-center bg-[#e07243] text-xs font-bold border-t border-[#f4d068]">${compAvg}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>`;

            if (evaluatorRole.split(',').map(role => role.trim()).includes('Client')) {
                html += `
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <div class="lg:col-span-7 overflow-x-auto border border-[#e2e4e9] rounded-xl h-fit">
                    <table class="w-full text-left text-xs min-w-[400px]">
                        <thead>
                            <tr class="bg-[#f0f2f5] border-b border-[#e2e4e9] text-[#565d6d] font-bold text-[10px] uppercase tracking-wider">
                                <th class="px-4 py-3 w-[80%]">Agent's Task Specifics Assessment</th>
                                <th class="px-4 py-3 w-[20%] text-center border-l border-[#e2e4e9]">Rating</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e2e4e9] text-[#424856] font-medium">
                            ${taskSpecificRows.map(row => `
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-[#424856]">${row.question_text}</td>
                                    <td class="px-4 py-3 text-center border-l border-[#e2e4e9] font-bold text-[#424856]">${row.score}</td>
                                </tr>`).join('')}
                            <tr class="bg-[#f0f2f5] text-[#565d6d] font-bold uppercase tracking-wider">
                                <td class="px-4 py-3 text-right">Specific Task Assessment Rating:</td>
                                <td class="px-4 py-3 text-center border-l border-[#e2e4e9] font-bold text-[#424856]">${taskAvg}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="lg:col-span-5 flex flex-col justify-between border border-[#e2e4e9] rounded-xl bg-[#f0f2f5]/50 p-4 space-y-4">
                    <div class="space-y-2.5">
                        <div class="flex justify-between items-center text-xs border-b border-[#e2e4e9] pb-2"><span class="text-slate-400 font-bold uppercase text-[9px] tracking-wide">Key Competencies Score:</span><span class="font-bold text-[#424856]">${compAvg}</span></div>
                        <div class="flex justify-between items-center text-xs border-b border-[#e2e4e9] pb-2"><span class="text-slate-400 font-bold uppercase text-[9px] tracking-wide">Specific Task Score:</span><span class="font-bold text-[#424856]">${taskAvg}</span></div>
                    </div>
                    <div class="bg-[#e07243] rounded-xl p-4 text-center shadow-md border-b-4 border-[#f4d068]">
                        <p class="text-[9px] font-bold uppercase text-white tracking-wider mb-1">CLIENT REVIEW RATING${weight_percentage < 100 ? ` (${weight_percentage}%)` : ''}</p>
                        <h4 class="text-2xl font-extrabold text-white">${calculatedRoleTotal > 0 ? calculatedRoleTotal : '---'}</h4>
                    </div>
                </div>
            </div>`;
            } else {
                html += `
            <div class="flex justify-end">
                <div class="w-full lg:w-1/3 bg-[#e07243] border-b-4 border-[#f4d068] rounded-xl p-4 flex items-center justify-between text-white gap-4 shadow-md">
                    <span class="text-[9px] font-bold uppercase tracking-wider text-white">SUPERVISOR RATING</span>
                    <span class="text-2xl font-extrabold">${calculatedRoleTotal > 0 ? calculatedRoleTotal : '---'}</span>
                </div>
            </div>`;
            }

            html += `
                <div class="bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl p-4 mt-4">
                    <div class="text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-2">Evaluator Comments / Supplementary Information</div>
                    <div class="text-xs italic text-[#424856] bg-white border border-[#e2e4e9] p-3 rounded-xl min-h-[50px] leading-relaxed break-words shadow-inner">
                        ${roleComment ? `"${roleComment}"` : 'No summary notes tracking logged.'}
                    </div>
                </div>
            </div>
        </div>`;
        });
        
        // HR COMPREHENSIVE GRADESHEET
        let groupedCategories = {};
        let hrEvaRatingCategories = {};
        
        hrEntries.forEach(row => {
            let catName = row.category || 'General Assessment';
            if (!groupedCategories[catName]) {
                groupedCategories[catName] = { rows: [], total: 0, count: 0 };
            }
            if (!hrEvaRatingCategories[catName]) {
                hrEvaRatingCategories[catName] = { rows: [], total: 0, count: 0 };
            }
            groupedCategories[catName].rows.push(row);
            if (row.score !== 'NA' && row.score !== 'N/A' && !isNaN(parseFloat(row.score))) {
                groupedCategories[catName].total += parseFloat(row.score);
                groupedCategories[catName].count++;
            }
            hrEvaRatingCategories[catName].rows.push(row);
            if (row.score !== 'NA' && row.score !== 'N/A' && !isNaN(parseFloat(row.evaluation_rating_score))) {
                hrEvaRatingCategories[catName].total += parseFloat(row.evaluation_rating_score);
                hrEvaRatingCategories[catName].count++;
            }
        });
        let attendanceSummaryScore = groupedCategories["Attendance Assessment"] && groupedCategories["Attendance Assessment"].count > 0 ? (groupedCategories["Attendance Assessment"].total / groupedCategories["Attendance Assessment"].count).toFixed(2) : "---";
        let conductSummaryScore = hrEvaRatingCategories["Workplace Conduct Assessment"] && hrEvaRatingCategories["Workplace Conduct Assessment"].count > 0 ? (hrEvaRatingCategories["Workplace Conduct Assessment"].total / hrEvaRatingCategories["Workplace Conduct Assessment"].count).toFixed(2) : "---";

        let hrRevokeBtn = '';
        let hrMyBadge = '';
        let hrCategoryTotalScore = 0;      
        let hrTotalScore = 0;

        $.each(data.history, function(evaluatorName, entries) {
            if (entries[0].evaluator_role === 'HR' && entries[0].evaluator_id === currentUserId) {
                hrRevokeBtn = `<button type="button" class="revoke-btn bg-rose-50 hover:bg-rose-600 p-1.5 px-3 rounded-lg border border-rose-200 text-rose-500 hover:text-white text-[10px] font-bold uppercase transition-all shadow-sm cursor-pointer" data-eval-id="${entries[0].evaluation_id}" data-agent-id="${data.agent_id}">Revoke HR</button>`;
                hrMyBadge = `<span class="text-[9px] bg-[#0b0d17] border border-slate-800 text-white px-2 py-0.5 rounded-md font-bold uppercase ml-2 tracking-wide">My Entry</span>`;
                hrSignatureHtml = `<span class="underline decoration-slate-300 font-bold text-slate-800">${evaluatorName}</span>`;
            } else if (entries[0].evaluator_role === 'HR'){
                hrSignatureHtml = `<span class="underline decoration-slate-300 font-bold text-slate-800">${evaluatorName}</span>`;
            }
        });

        let hrMonthsHead = '';
        for (let m = 1; m <= 12; m++) hrMonthsHead += `<th class="border border-[#e2e4e9] text-center py-1.5 text-[9px] font-bold bg-[#f0f2f5]">${m}</th>`;

        let generateRowMonthsCells = (val) => {
            let cells = '';
            for (let m = 1; m <= 12; m++) cells += `<td class="border border-[#e2e4e9] text-center text-[10px] text-slate-300 font-medium">${val}</td>`;
            return cells;
        };

        let attendanceTableMarkup = '';
        
        if (data.hr_attendance_assessment && data.performance.total > 0) {
            const matrix = data.hr_attendance_assessment.matrix;
            const totalMonths = parseInt(data.hr_attendance_assessment.total_months_span);
            const colSpanVal = totalMonths + 2;
            
            let hrMonthsHead = '';
            for (let m = 1; m <= totalMonths; m++) {
                hrMonthsHead += `<th class="border border-[#e2e4e9] text-center py-1.5 text-[9px] font-bold bg-[#f0f2f5]">${m}</th>`;
            }
            
            const buildRow = (label, weight, matrixRow, score, highlightClass) => {
                let cells = '';
                for (let m = 1; m <= totalMonths; m++) {
                    let val = matrixRow[m];
                    let style = 'text-slate-600';
                    if (val < 100) style = highlightClass;
                    cells += `<td class="border border-[#e2e4e9] text-center text-[10px] font-medium ${style}">${val}</td>`;
                }
                return `<tr class="hover:bg-slate-50/50">
                            <td class="border border-[#e2e4e9] px-3 py-2 text-left font-bold text-[#565d6d] uppercase text-[10px]">${label}</td>
                            <td class="border border-[#e2e4e9] px-2 py-2 text-center text-slate-500 font-bold text-[10px]">${weight}</td>
                            ${cells}
                            <td class="border border-[#e2e4e9] px-3 py-2 text-center font-bold text-sm text-[#e07243]">${score}</td>
                        </tr>`;
            };

            attendanceTableMarkup = `
            <div class="space-y-3 max-w-7xl mx-auto font-sans">
                <div class="bg-white overflow-hidden shadow-sm text-[11px]">
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-center min-w-[700px]">
                            <thead>
                                <tr class="bg-[#f0f2f5]/50 text-[#565d6d] uppercase text-[9px] font-bold">
                                    <th class=" px-3 py-2 text-left">AREAS</th>
                                    <th class=" px-2 py-2 text-center">WEIGHT</th>
                                    ${hrMonthsHead}
                                    <th class=" px-3 py-2 text-center bg-gray-100 text-[#424856]">RATING</th>
                                </tr>
                            </thead>
                            <tbody class="font-medium text-[#424856]">
                                ${buildRow('Tardiness', '30%', matrix.tardiness, data.hr_attendance_assessment.lateness_score, 'text-amber-700 font-bold bg-amber-50/30')}
                                ${buildRow('Absences', '50%', matrix.absences, data.hr_attendance_assessment.absence_score, 'text-red-700 font-bold bg-red-50/30')}
                                ${buildRow('Half Day', '10%', matrix.half_day, data.hr_attendance_assessment.half_day_score, 'text-purple-700 font-bold bg-purple-50/30')}
                                ${buildRow('Undertime', '10%', matrix.undertime, data.hr_attendance_assessment.undertime_score, 'text-blue-700 font-bold bg-blue-50/30')}
                                <tr class="bg-[#0b0d17] text-white font-bold uppercase tracking-wider text-[9px]">
                                    <td colspan="${colSpanVal}" class="px-4 py-2.5 text-right">ATTENDANCE RATING SUMMARY:</td>
                                    <td class="text-center bg-[#e07243] py-2.5 text-xs font-bold">${parseFloat(data.hr_attendance_assessment.attendance_rating).toFixed(2)}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>`;
            
            hrCategoryTotalScore = parseFloat(data.hr_attendance_assessment.attendance_rating);
        } else {
            let hrMonthsHead = '';
            for (let m = 1; m <= 12; m++) hrMonthsHead += `<th class="border border-[#e2e4e9] text-center py-1.5 text-[9px] font-bold bg-[#f0f2f5]">${m}</th>`;

            let generateRowMonthsCells = (val) => {
                let cells = '';
                for (let m = 1; m <= 12; m++) cells += `<td class="border border-[#e2e4e9] text-center text-[10px] text-slate-300 font-medium">${val}</td>`;
                return cells;
            };

            let innerRowsHtml = (groupedCategories["Attendance Assessment"]?.rows || []).map(row => {
                let isNa = (row.score === 'NA' || row.score === 'N/A');
                let displayWeight = 'N/A';
                let calculatedScore = 0;
                if (row.weight) {
                    displayWeight = row.weight < 1 ? (row.weight * 100) + '%' : row.weight + '%';
                } else {
                    if (row.question_text.toLowerCase().includes('tardiness')) displayWeight = '30%' , calculatedScore = row.score * 0.3 || '0';
                    if (row.question_text.toLowerCase().includes('absence')) displayWeight = '50%' , calculatedScore = row.score * 0.5 || '0';
                    if (row.question_text.toLowerCase().includes('half day')) displayWeight = '10%' , calculatedScore = row.score * 0.1 || '0';
                    if (row.question_text.toLowerCase().includes('undertime')) displayWeight = '10%' , calculatedScore = row.score * 0.1 || '0';
                }
                if (!isNa) { hrCategoryTotalScore += calculatedScore; }
                return `<tr class="${isNa ? 'bg-amber-50/40 text-amber-900/70' : ''} hover:bg-[#f0f2f5]/40 transition-colors">
                    <td class=" px-3 py-2 font-bold text-[#565d6d] uppercase text-[10px]">${row.question_text}</td>
                    <td class=" px-2 py-2 text-center text-slate-500 font-bold text-[10px]">${displayWeight}</td>
                        ${generateRowMonthsCells('-')}
                    <td class="px-3 py-2 text-center font-bold text-sm text-[#e07243] ${isNa ? 'text-amber-600' : ''}">   
                        ${row.score}
                    </td>
                </tr>`;
            }).join('');

            attendanceTableMarkup = `
                    <table class="w-full border-collapse text-xs min-w-[700px]">
                        <thead>
                            <tr class="bg-[#f0f2f5]/50 text-[#565d6d] uppercase text-[9px] font-bold">
                                <th class=" px-3 py-2 text-left">AREAS</th>
                                <th class=" px-2 py-2 text-center">WEIGHT</th>
                                ${hrMonthsHead}
                                <th class=" px-3 py-2 text-center bg-gray-100 text-[#424856]">RATING</th>
                            </tr>
                        </thead>
                        <tbody class="font-medium text-[#424856]">
                            ${innerRowsHtml}
                            <tr class="bg-[#0b0d17] text-white font-bold uppercase tracking-wider text-[9px]">
                                <td colspan="14" class="px-4 py-2.5 text-right">ATTENDANCE RATING SUMMARY:</td>
                                <td class="text-center bg-[#e07243] py-2.5 text-xs font-bold">${hrCategoryTotalScore.toFixed(2) || '---'}</td>
                            </tr>
                        </tbody>
                    </table>
            `;
        }
        html += `
    <div class="bg-white rounded-2xl border border-[#e2e4e9] shadow-sm overflow-hidden mb-6 animate-fade-in">
        <div class="bg-[#0b0d17] p-4 border-b border-slate-900 flex justify-between items-center gap-3">
            <div class="w-4"></div> 
            <h3 class="text-xs font-bold text-white uppercase tracking-widest text-center flex-1">FINAL GRADE SHEET ${hrMyBadge}</h3>
            <div class="flex-shrink-0">${hrRevokeBtn}</div>
        </div>
        <div class="p-5 space-y-6">
            <div class="space-y-2">
                <div class="bg-[#f0f2f5] p-2 text-center rounded-t-xl border border-[#e2e4e9]"><span class="text-[10px] font-bold uppercase tracking-wider text-[#565d6d]">ATTENDANCE ASSESSMENT</span></div>
                <div class="overflow-x-auto border border-t-0 border-[#e2e4e9] rounded-b-xl">
                    ${attendanceTableMarkup}
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                <div class="lg:col-span-7 space-y-2">
                    <div class="bg-[#f0f2f5] p-2 text-center rounded-t-xl border border-[#e2e4e9]"><span class="text-[10px] font-bold uppercase tracking-wider text-[#565d6d]">WORKPLACE CONDUCT ASSESSMENT</span></div>
                    <div class="overflow-x-auto border border-t-0 border-[#e2e4e9] rounded-b-xl">
                        <table class="w-full border-collapse text-xs min-w-[450px]">
                            <thead>
                                <tr class="bg-[#f0f2f5]/50 text-[#565d6d] text-[9px] uppercase font-bold">
                                    <th class="border border-[#e2e4e9] px-4 py-2 text-left">AREA</th>
                                    <th class="border border-[#e2e4e9] px-3 py-2 text-center">FREQUENCY</th>
                                    <th class="border border-[#e2e4e9] px-4 py-2 text-center">D.A. ISSUED</th>
                                    <th class="border border-[#e2e4e9] px-4 py-2 text-center">Rating</th>
                                </tr>
                            </thead>
                            <tbody class="font-bold text-[#424856]">
                                ${(() => {
                                                                                                        
                                    const rows = groupedCategories["Workplace Conduct Assessment"]?.rows || [];
                                    const totalRowsCount = rows.length;

                                    return rows.map((row, index) => {
                                        let isNa = (row.score === 'NA' || row.score === 'N/A');
                                        let rowHtml = `
                                        <tr class="${isNa ? 'bg-amber-50/40 text-amber-900/70' : ''} hover:bg-[#f0f2f5]/30 transition-colors">
                                            <td class="border border-[#e2e4e9] px-4 py-2 font-bold text-[#565d6d] text-[10px] uppercase">${row.question_text}</td>
                                            <td class="border border-[#e2e4e9] text-center text-slate-400 font-medium">${row.score}</td>
                                            <td class="border border-[#e2e4e9] text-center text-slate-400 font-medium">${row.feedback}</td>`;

                                        if (index === 0 && totalRowsCount > 0) {
                                            rowHtml += `
                                            <td class="border border-[#e2e4e9] text-center text-[#424856] font-bold bg-white align-middle text-sm w-[15%]" 
                                                rowspan="${totalRowsCount}" 
                                                style="vertical-align: middle; text-align: center;">
                                                ${row.evaluation_rating_score || '---'}
                                            </td>`;
                                        }
                                        rowHtml += `</tr>`;
                                        return rowHtml;
                                    }).join('');
                                })()}
                            </tbody> 
                        </table> 
                    </div>
                </div>
                <div class="lg:col-span-5 flex flex-col justify-between border border-[#e2e4e9] rounded-xl p-4 bg-[#f0f2f5]/50 space-y-4">
                    <div class="space-y-2.5 text-xs">
                        <div class="flex justify-between border-b border-[#e2e4e9] pb-2"> 
                            <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wide">ATTENDANCE SCORE:</span>
                            <span class="font-bold text-[#424856]">${hrCategoryTotalScore.toFixed(2)}</span> 
                        </div>
                        <div class="flex justify-between border-b border-[#e2e4e9] pb-2">
                            <span class="text-slate-400 font-bold uppercase text-[9px] tracking-wide">CONDUCT SCORE:</span>
                            <span class="font-bold text-[#424856]">${conductSummaryScore}</span>
                        </div>
                    </div> 
                    <div class="bg-[#e07243] rounded-xl p-3.5 text-center text-white shadow-md border-b-4 border-[#f4d068]">
                        <p class="text-[9px] font-bold uppercase tracking-wider mb-1">HR REVIEW RATING</p>
                        ${(() => {
                            const rawTotal = ((Math.round(conductSummaryScore * 100) / 100) + (Math.round(hrCategoryTotalScore * 100) / 100));
                            hrTotalScore = (Math.round(rawTotal * 100) / 100) / 2; 
                            finalHrTotalScore = (Math.round(hrTotalScore * 100) / 100);
                            return typeof rawTotal === 'number' && !isNaN(rawTotal) ? '<h4 class="text-2xl font-extrabold">' + finalHrTotalScore + '</h4>' : '<h4 class="text-2xl font-extrabold">0.00</h4>';
                        })()}
                    </div>
                </div>
            </div>
            
            <div class="bg-amber-50/50 border border-amber-200 rounded-2xl p-6 shadow-sm">
                <div class="text-center mb-5">
                    <span class="bg-[#e07243] text-white px-6 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider shadow-sm border-b border-[#f4d068]">WEIGHTED SCORE CALCULATION MATRIX</span>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-4 gap-5 items-center">
                    <div class="lg:col-span-3 space-y-2.5 text-xs font-semibold text-[#424856]">
                        <div class="flex justify-between border-b border-[#e2e4e9] pb-2.5 gap-4">
                            <span>CLIENT REVIEW RATING (40%)</span>
                            <span class="font-bold text-[#424856]">${clientFinalScore > 0 ? clientFinalScore.toFixed(2) : '---'}</span>
                        </div>
                        <div class="flex justify-between border-b border-[#e2e4e9] pb-2.5 gap-4">
                            <span>SUPERVISOR REVIEW RATING (20%)</span>
                            <span class="font-bold text-[#424856]">${supervisorScore > 0 ? supervisorScore.toFixed(2) : '---'}</span>
                        </div>
                        <div class="flex justify-between border-b border-[#e2e4e9] pb-2.5 gap-4">
                            <span>HR REVIEW RATING (40%)</span>
                            <span class="font-bold text-[#424856]">${finalHrTotalScore > 0 ? finalHrTotalScore.toFixed(2) : '---'}</span>
                        </div>
                    </div>
                    <div class="lg:col-span-1 bg-[#e07243] rounded-xl p-4 text-center border-b-4 border-[#f4d068] shadow-md">
                        <p class="text-[9px] font-bold uppercase text-white tracking-wider mb-1">FINAL SCORE</p>
                        <h3 class="text-3xl font-extrabold text-white">
                            ${((parseFloat(supervisorScore) * 0.2) + (parseFloat(clientFinalScore) * 0.4) + (parseFloat(finalHrTotalScore) * 0.4)) > 0 ? (((parseFloat(clientFinalScore) * 0.4) + (parseFloat(supervisorScore) * 0.2) + (parseFloat(finalHrTotalScore) * 0.4)).toFixed(2)) : '---'}
                        </h3>
                    </div>
                </div>
            </div>
            
            <div class="border border-dashed border-[#e2e4e9] rounded-xl p-4 bg-[#f0f2f5]/30 grid grid-cols-1 sm:grid-cols-2 gap-y-4 gap-x-6 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                <div class="border-b border-slate-100 sm:border-b-0 pb-2 sm:pb-0">AS Name & Signature: <span class="text-[#424856] font-bold block sm:inline mt-1 sm:mt-0 sm:ml-2">${asSignatureHtml}</span></div>
                <div class="border-b border-slate-100 sm:border-b-0 pb-2 sm:pb-0">Employee Name & Signature: <span class="text-[#424856] font-bold block sm:inline mt-1 mt-0 sm:ml-2">${employeeSignatureHtml}</span></div>
                <div class="border-b border-slate-100 sm:border-b-0 pb-2 sm:pb-0">HR Name & Signature: <span class="text-[#424856] font-bold block sm:inline mt-1 mt-0 sm:ml-2">${hrSignatureHtml}</span></div>
                <div>Date Summarized: <span class="text-[#424856] font-bold block sm:inline mt-1 sm:mt-0 sm:ml-2">${new Date().toLocaleDateString('en-US', {month: 'long', day: 'numeric', year: 'numeric'})}</span></div>
            </div>
        </div>
    </div>`;

        $('#modalBody').html(html);
        
        const modalEl = $('#performanceModal');
        const activeFilterVal = $('#modal-cycle-filter').val();
        
        const currentQueryCycle = (activeFilterVal === "" || activeFilterVal === null) 
            ? (modalEl.data('base-due-type') || '') 
            : activeFilterVal;
            
        const currentQueryYear = (activeFilterVal === "" || activeFilterVal === null)
            ? (modalEl.data('year') || new Date().getFullYear())
            : (parseInt(modalEl.data('year')));

        $('#modalPdfBtn').attr('href', `api/export_pdf.php?agent_id=${data.agent_id}&eval_year=${currentQueryYear}&agent_name=${encodeURIComponent(data.agent_name)}&due_type=${encodeURIComponent(currentQueryCycle)}`);
    }

    function showNotificationModal(title, text, type = "success", buttonAction = null) {
        $("#notificationTitle").text(title);
        $("#notificationText").text(text);
        if (type === "success") {
            $("#notificationIconContainer").removeClass("bg-rose-50 text-rose-500 border-rose-100").addClass("bg-emerald-50 text-emerald-500 border-emerald-100");
            $("#notificationIcon").html('<i data-lucide="check-circle" class="w-6 h-6"></i>');
            $("#notificationButtonText").text("Acknowledge Message");
            $("#notificationCancelBtn").addClass("hidden");
        } else {
            $("#notificationIconContainer").removeClass("bg-emerald-50 text-emerald-500 border-emerald-100").addClass("bg-rose-50 text-rose-500 border-rose-100");
            $("#notificationIcon").html('<i data-lucide="alert-triangle" class="w-6 h-6"></i>');
            if (buttonAction) {
                $("#notificationButtonText").text("Proceed & Revoke");
                $("#notificationCancelBtn").removeClass("hidden");
            } else {
                $("#notificationButtonText").text("Acknowledge Message");
                $("#notificationCancelBtn").addClass("hidden");
            }
        }
        lucide.createIcons();

        $('#notificationButtonText').off('click').on('click', function() {
            closeNotificationModal(); 
            if (buttonAction && typeof buttonAction === 'function') { buttonAction(); }
        });
        $('#notificationCancelBtn').off('click').on('click', function() { closeNotificationModal(); });
        $("#globalNotificationModal").removeClass("hidden");
    }

    function closeNotificationModal() { $("#globalNotificationModal").addClass("hidden"); }
</script>

<script>
    // Global pagination variables kept available in window namespace scope
    window.rowsPerPageSummary = 7;
    window.currentPageSummary = 1;
    window.activeStatFilterSummary = <?= json_encode($sidebarFilter) ?>;
    window.cyclePeriodFilter = 'all'; // Added cycle period layout filter hook state variable
    window.monthHireFilter = 'all';  // Added hired month dropdown filter hook state variable
    window.viewAllMode = false;      // 🔥 Added view all toggle state indicator

    function filterAgentTable() {
        const searchValue = $("#agentSearch").val().toLowerCase();
        let visibleRows = [];
        const isDesktopActive = $(".md\\:block").is(":visible");
        const masterSelector = isDesktopActive ? ".agent-master-row" : ".agent-mobile-card";

        $(".agent-master-row, .agent-mobile-card").hide();

        $(masterSelector).each(function() {
            const masterRow = $(this);
            const searchTargetText = masterRow.text().toLowerCase();
            const hireMonthText = (masterRow.attr('data-hire-month') || '').toLowerCase();
            
            // Search validation block criteria (including invisible hired month metadata)
            const matchesSearch = searchTargetText.indexOf(searchValue) > -1 || hireMonthText.indexOf(searchValue) > -1;
            
            let matchesStatus = false;
            const childCycleStatuses = masterRow.data('cycle-statuses') ? String(masterRow.data('cycle-statuses')).split('|') : [];

            if (window.activeStatFilterSummary === 'all') {
                matchesStatus = true;
            } else {
                childCycleStatuses.forEach(statusValue => {
                    if (window.activeStatFilterSummary === 'pending' && (statusValue === 'In Progress' || statusValue === 'Pending' || statusValue === 'Review Required')) {
                        matchesStatus = true;
                    } else if (window.activeStatFilterSummary === 'completed' && statusValue === 'Completed') {
                        matchesStatus = true;
                    } else if (window.activeStatFilterSummary === 'urgent' && statusValue === 'Urgent') {
                        matchesStatus = true;
                    }
                });
            }

            // Enforce selection period drop-down filter metrics bounds constraint logic
            let matchesPeriod = false;
            const rowPeriodValue = masterRow.data('cycle-period');
            if (window.cyclePeriodFilter === 'all' || rowPeriodValue === window.cyclePeriodFilter) {
                matchesPeriod = true;
            }

            // MONTH DROPDOWN FILTER LOGIC: Match row's data-hire-month-num attribute against selected month or show all
            let matchesMonth = false;
            const rowHireMonthNum = String(masterRow.attr('data-hire-month-num') || '');
            if (window.monthHireFilter === 'all' || rowHireMonthNum === window.monthHireFilter) {
                matchesMonth = true;
            }

            if (matchesSearch && matchesStatus && matchesPeriod && matchesMonth) {
                visibleRows.push(this);
            }
        });

        const totalRows = visibleRows.length;

        // 🔥 VIEW ALL UNPAGED EXECUTION CONDITION
        if (window.viewAllMode === true) {
            $(visibleRows).show(); // Display every single matching item row without slicing
            renderPaginationControls(1, true);
            return;
        }

        const totalPages = Math.ceil(totalRows / window.rowsPerPageSummary) || 1;

        if (window.currentPageSummary > totalPages) window.currentPageSummary = totalPages;

        const start = (window.currentPageSummary - 1) * window.rowsPerPageSummary;
        const end = start + window.rowsPerPageSummary;

        $(visibleRows).slice(start, end).show();
        renderPaginationControls(totalPages, false);
    }

    function renderPaginationControls(totalPages, isUnpagedView = false) {
        let controlsHtml = '';
        
        if (isUnpagedView) {
            controlsHtml = `
                <button type="button" id="togglePagingBtn" class="px-3 py-1.5 rounded-lg border border-[#e07243] bg-orange-50 font-bold text-[11px] uppercase tracking-wider text-[#e07243] hover:bg-[#e07243] hover:text-white transition-all select-none cursor-pointer">
                    📄 Enable Page Chunking
                </button>
            `;
        } else {
            controlsHtml += `
                <button type="button" id="prevPage" ${window.currentPageSummary === 1 ? 'disabled' : ''} 
                    class="px-3 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[11px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                    &larr; Prev
                </button>
            `;

            for (let i = 1; i <= totalPages; i++) {
                controlsHtml += `
                    <button type="button" class="page-num-btn px-3 py-1.5 rounded-lg border font-bold text-[11px] transition-all cursor-pointer 
                        ${window.currentPageSummary === i ? 'bg-[#0b0d17] text-white border-[#0b0d17]' : 'bg-white text-[#424856] border-[#e2e4e9] hover:bg-[#f0f2f5]'}" 
                        data-page="${i}">
                        ${i}
                    </button>
                `;
            }

            controlsHtml += `
                <button type="button" id="nextPage" ${window.currentPageSummary === totalPages ? 'disabled' : ''} 
                    class="px-3 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[11px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                    Next &rarr;
                </button>
            `;

            controlsHtml += `
                <button type="button" id="toggleViewAllBtn" class="ml-2 px-3 py-1.5 rounded-lg border border-[#e2e4e9] bg-white font-bold text-[11px] uppercase tracking-wider text-[#565d6d] hover:bg-[#0b0d17] hover:text-white transition-all select-none cursor-pointer">
                    👁 View All Records
                </button>
            `;
        }

        $("#paginationWrapper").html(controlsHtml);
    }

    $(document).off("click", ".page-num-btn").on("click", ".page-num-btn", function() {
        window.currentPageSummary = $(this).data('page');
        filterAgentTable();
    });

    $(document).off("click", "#prevPage").on("click", "#prevPage", function() {
        if (window.currentPageSummary > 1) {
            window.currentPageSummary--;
            filterAgentTable();
        }
    });

    $(document).off("click", "#nextPage").on("click", "#nextPage", function() {
        window.currentPageSummary++;
        filterAgentTable();
    });

    // 🔥 VIEW ALL UNPAGED TOGGLE HANDLERS
    $(document).off("click", "#toggleViewAllBtn").on("click", "#toggleViewAllBtn", function() {
        window.viewAllMode = true;
        filterAgentTable();
    });

    $(document).off("click", "#togglePagingBtn").on("click", "#togglePagingBtn", function() {
        window.viewAllMode = false;
        window.currentPageSummary = 1;
        filterAgentTable();
    });

    $(document).off("keyup", "#agentSearch").on("keyup", "#agentSearch", function() {
        window.currentPageSummary = 1;
        filterAgentTable();
    });

    // REGISTER CHANGE HANDLER PACKET: Bind cycle drop-down updates straight onto the filter agent logic loops
    $(document).off("change", "#periodFilterSelect").on("change", "#periodFilterSelect", function() {
        window.cyclePeriodFilter = $(this).val();
        window.currentPageSummary = 1;
        filterAgentTable();
    });

    // REGISTER MONTH DROPDOWN HANDLER PACKET: Bind month selection updates onto table filter
    $(document).off("change", "#monthFilterSelect").on("change", "#monthFilterSelect", function() {
        window.monthHireFilter = $(this).val();
        window.currentPageSummary = 1;
        filterAgentTable();
    });
</script>

<div id="main-container" class="space-y-6">

    <?php if ($app->user['role'] !== ''): ?>
        <div class="bg-white rounded-2xl shadow-xl border border-[#e2e4e9] overflow-hidden">
            <div class="p-6 flex flex-col lg:flex-row lg:justify-between lg:items-center gap-4 border-b border-slate-100">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] p-2 rounded-xl hidden sm:inline-block flex-shrink-0">
                        <i data-lucide="bar-chart-horizontal" class="w-4 h-4"></i>
                    </span>
                    <div class="min-w-0">
                        <h3 class="text-base font-bold text-[#424856] truncate">Evaluation Summary Tracking Matrix</h3>
                        <p class="text-xs text-slate-400 mt-0.5 truncate">High-Level performance breakdown metrics parameter logs for <?= $selectedYear ?></p>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row items-center gap-3 w-full lg:w-auto flex-shrink-0 justify-end">
                    <!-- MONTH FILTER CONTROL dropdown matrix -->
                    <div class="relative w-full sm:w-40">
                        <select id="monthFilterSelect" class="w-full border border-[#e2e4e9] p-2.5 pr-8 bg-[#f0f2f5] text-slate-700 font-bold text-xs rounded-xl outline-none focus:border-orange-400 focus:bg-white appearance-none transition-all cursor-pointer">
                            <option value="all">View All Months</option>
                            <option value="01">January</option>
                            <option value="02">February</option>
                            <option value="03">March</option>
                            <option value="04">April</option>
                            <option value="05">May</option>
                            <option value="06">June</option>
                            <option value="07">July</option>
                            <option value="08">August</option>
                            <option value="09">September</option>
                            <option value="10">October</option>
                            <option value="11">November</option>
                            <option value="12">December</option>
                        </select>
                        <div class="absolute inset-y-0 right-3 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                        </div>
                    </div>
                    <!-- PERIOD FILTER CONTROL dropdown matrix -->
                    <div class="relative w-full sm:w-48">
                        <select id="periodFilterSelect" class="w-full border border-[#e2e4e9] p-2.5 pr-8 bg-[#f0f2f5] text-slate-700 font-bold text-xs rounded-xl outline-none focus:border-orange-400 focus:bg-white appearance-none transition-all cursor-pointer">
                            <option value="all">View All Periods</option>
                            <option value="3rd Month Probationary">3rd Month Probationary</option>
                            <option value="5th Month Regularization">5th Month Regularization</option>
                            <option value="Mid-Year Review">Mid-Year Review</option>
                            <option value="Annual Review">Annual Review</option>
                        </select>
                        <div class="absolute inset-y-0 right-3 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                        </div>
                    </div>
                    <div class="relative w-full sm:w-56">
                        <input type="text" id="agentSearch" placeholder="Search employee..." class="w-full pl-10 pr-4 py-2.5 bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl text-xs focus:outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-slate-700">
                        <span class="absolute left-3.5 top-3.5 text-[#e07243]">
                            <i data-lucide="search" class="w-4 h-4"></i>
                        </span>
                    </div>
                </div>
            </div>

            <!-- DESKTOP WORKSPACE LAYOUT -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left border-separate border-spacing-0">
                    <thead>
                        <tr class="bg-[#f0f2f5] border-b border-[#e2e4e9] text-[#565d6d] font-bold text-[10px] uppercase tracking-wider">
                            <!-- <th class="w-12 px-4 py-4 border-b border-[#e2e4e9]"></th> -->
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Name of Employee</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Client Name</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Evaluation Period</th>
                            <th class="px-4 py-4 border-b border-[#e2e4e9] text-center">Client Score</th>
                            <th class="px-4 py-4 border-b border-[#e2e4e9] text-center">AS Score</th>
                            <th class="px-4 py-4 border-b border-[#e2e4e9] text-center">HR Score</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9] text-center">Final Grade</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9] text-right pr-14">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="agentTableBody" class="divide-y divide-[#e2e4e9]">
                        <?php foreach ($compiledPeriodTracks as $track):
                            $nameTrimmed = trim($track['agent_name']);
                            $avatarColors = ['bg-indigo-600 text-white border-indigo-700', 'bg-emerald-600 text-white border-emerald-700', 'bg-sky-600 text-white border-sky-700', 'bg-amber-600 text-white border-amber-700'];
                            $colorIndex = abs(crc32($nameTrimmed)) % count($avatarColors);
                            $selectedAvatarStyle = $avatarColors[$colorIndex];
                            
                            if (strpos($nameTrimmed, ',') !== false) {
                                $commaParts = explode(',', $nameTrimmed);
                                $initials = strtoupper(substr(trim($commaParts[0]), 0, 1) . substr(trim($commaParts[1]), 0, 1));
                            } else {
                                $nameWords = preg_split('/\s+/', $nameTrimmed);
                                $initials = count($nameWords) >= 2 ? strtoupper(substr($nameWords[0], 0, 1) . substr(end($nameWords), 0, 1)) : strtoupper(substr($nameTrimmed, 0, 2));
                            }
                        ?>
                            <!-- REWROTE ROW PACKET: Render grades instantly straight across the parent layout layer + add data-hire-month for unseen filtering -->
                            <tr class="h-[60px] bg-white hover:bg-slate-50/50 transition-colors agent-master-row select-none" 
                                data-id="<?= $track['id'] ?>"
                                data-status="all"
                                data-hire-month="<?= htmlspecialchars($track['hire_month_search']) ?>"
                                data-hire-month-num="<?= htmlspecialchars($track['hire_month_num']) ?>"
                                data-cycle-period="<?= htmlspecialchars($track['cycle_type']) ?>"
                                data-cycle-statuses="<?= htmlspecialchars($track['status']) ?>">
                                <!-- <td class="px-4 py-4.5 text-center">
                                    <div class="text-slate-300">
                                        <i data-lucide="dot" class="w-4 h-4"></i>
                                    </div>
                                </td> -->
                                <td class="px-6 py-4.5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl <?= $selectedAvatarStyle ?> border flex items-center justify-center font-bold text-xs shadow-sm flex-shrink-0">
                                            <?= $initials ?>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="agent-name text-sm font-bold text-[#424856] truncate leading-[18px]"><?= htmlspecialchars($track['agent_name']) ?></p>
                                            <p class="text-xs font-medium text-slate-400 mt-0.5 truncate max-w-[180px]"><?= strtolower($track['email']) ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4.5">
                                    <div class="flex items-center gap-3">
                                        <div class="min-w-0">
                                            <p class="agent-name text-sm text-[#424856] truncate leading-[18px]"><?= htmlspecialchars($track['client_name']) ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4.5 text-xs text-slate-700 uppercase tracking-wide"><?= htmlspecialchars($track['cycle_type']) ?></td>
                                <td class="px-4 py-4.5 text-center text-xs font-bold text-slate-500"><?= $track['client_rating'] > 0 ? number_format($track['client_rating'], 2) : '---' ?></td>
                                <td class="px-4 py-4.5 text-center text-xs font-bold text-slate-500"><?= $track['as_rating'] > 0 ? number_format($track['as_rating'], 2) : '---' ?></td>
                                <td class="px-4 py-4.5 text-center text-xs font-bold text-slate-500"><?= $track['hr_rating'] > 0 ? number_format($track['hr_rating'], 2) : '---' ?></td>
                                <td class="px-6 py-4.5 text-center">
                                    <span class="text-xs font-black px-3 py-1.5 rounded-xl bg-orange-50 text-[#e07243] border border-orange-200/40 shadow-sm">
                                        <?= $track['final_grade'] > 0 ? number_format($track['final_grade'], 2) : '---' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4.5 text-right pr-14">
                                    <div class="flex items-center justify-end gap-2">
                                        <button type="button" class="view-performance-btn text-[11px] font-bold text-[#e07243] bg-white border border-[#e2e4e9] hover:bg-orange-50/50 p-1.5 px-3 rounded-lg flex items-center gap-1.5 shadow-sm transition-all cursor-pointer"
                                            data-id="<?= $track['id'] ?>" data-year="<?= $selectedYear ?>" data-name="<?= strtoupper($track['agent_name']) ?>" data-due-type="<?= htmlspecialchars($track['cycle_type']) ?>">
                                            <i data-lucide="eye" class="w-3.5 h-3.5"></i> Review
                                        </button>
                                        <a href="api/export_pdf.php?agent_id=<?= $track['id'] ?>&eval_year=<?= $selectedYear ?>&due_type=<?= urlencode($track['cycle_type']) ?>"
                                            target="_blank"
                                            class="p-1.5 px-2 bg-slate-50 hover:bg-slate-100 border border-[#e2e4e9] rounded-lg text-slate-500 shadow-sm transition-all">
                                            <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- MOBILE WORKSPACE LAYOUT -->
            <div class="grid grid-cols-1 gap-4 md:hidden p-4">
                <?php if (empty($compiledPeriodTracks)): ?>
                    <p class="text-center py-6 text-xs font-bold text-slate-400 italic">No historical evaluations cataloged.</p>
                <?php else: ?>
                    <?php foreach ($compiledPeriodTracks as $track): ?>
                        <div class="agent-mobile-card border border-[#e2e4e9] rounded-2xl p-5 bg-white space-y-4 shadow-sm" 
                            data-status="all" 
                            data-hire-month="<?= htmlspecialchars($track['hire_month_search']) ?>"
                            data-hire-month-num="<?= htmlspecialchars($track['hire_month_num']) ?>"
                            data-cycle-period="<?= htmlspecialchars($track['cycle_type']) ?>"
                            data-cycle-statuses="<?= htmlspecialchars($track['status']) ?>">
                            <div class="flex justify-between items-start gap-2 border-b border-slate-100 pb-3">
                                <div>
                                    <h4 class="text-sm font-bold text-[#424856] leading-tight"><?= htmlspecialchars($track['agent_name']) ?></h4>
                                    <span class="text-xs font-semibold text-slate-400 block mt-1"><?= htmlspecialchars($track['cycle_type']) ?></span>
                                </div>
                                <span class="text-xs font-black px-2.5 py-1 rounded-xl bg-orange-50 text-[#e07243] border border-orange-200/40">
                                    Grade: <?= $track['final_grade'] > 0 ? number_format($track['final_grade'], 2) : '---' ?>
                                </span>
                            </div>
                            
                            <div class="grid grid-cols-3 gap-2 text-center text-[11px] font-medium text-slate-600 bg-slate-50 p-2.5 rounded-xl">
                                <div><span class="text-slate-400 block text-[9px] font-bold uppercase">Client</span> <?= $track['client_rating'] > 0 ? number_format($track['client_rating'], 2) : '---' ?></div>
                                <div><span class="text-slate-400 block text-[9px] font-bold uppercase">AS/Sup</span> <?= $track['as_rating'] > 0 ? number_format($track['as_rating'], 2) : '---' ?></div>
                                <div><span class="text-slate-400 block text-[9px] font-bold uppercase">HR</span> <?= $track['hr_rating'] > 0 ? number_format($track['hr_rating'], 2) : '---' ?></div>
                            </div>

                            <div class="pt-2 flex items-center justify-between gap-3 text-xs">
                                <span class="text-[10px] font-bold text-slate-400 truncate uppercase">Client: <?= htmlspecialchars($track['client_name']) ?></span>
                                <div class="flex gap-1.5">
                                    <button type="button" class="view-performance-btn text-[11px] font-bold text-white bg-[#e07243] px-2.5 py-1.5 rounded-lg flex items-center gap-1 cursor-pointer shadow-sm"
                                        data-id="<?= $track['id'] ?>" data-year="<?= $selectedYear ?>" data-name="<?= strtoupper($track['agent_name']) ?>" data-due-type="<?= htmlspecialchars($track['cycle_type']) ?>">
                                        <i data-lucide="eye" class="w-3.5 h-3.5"></i> Review
                                    </button>
                                    <a href="api/export_pdf.php?agent_id=<?= $track['id'] ?>&eval_year=<?= $selectedYear ?>&due_type=<?= urlencode($track['cycle_type']) ?>" target="_blank" class="text-[11px] font-bold text-[#424856] bg-white border border-[#e2e4e9] p-1.5 rounded-lg flex items-center justify-center">
                                        <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="px-6 py-4 bg-[#f0f2f5] border-t border-[#e2e4e9] flex justify-end items-center gap-2" id="paginationWrapper"></div>
        </div>
    <?php endif; ?>
</div>

<div id="performanceModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4 bg-slate-950/40 backdrop-blur-sm" style="display: none;">
    <div class="bg-[#f0f2f5] w-full max-w-5xl max-h-[92vh] rounded-2xl shadow-2xl overflow-hidden flex flex-col border border-[#e2e4e9] animate-fade-in relative">
        <div class="bg-white px-6 py-4 border-b border-[#e2e4e9] flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-4 flex-shrink-0">
            <h3 class="text-base font-bold text-[#565d6d] tracking-tight flex items-center gap-2 uppercase">
                <i data-lucide="file-spreadsheet" class="w-5 h-5 text-[#e07243]"></i> Scorecard Analysis Document Matrix
            </h3>
            <div class="flex flex-wrap items-center gap-3 justify-end">
                <div class="relative w-48 sm:w-56">
                    <select id="modal-cycle-filter" class="w-full border border-[#e2e4e9] p-2 pr-8 bg-slate-50 text-[#424856] font-bold text-xs rounded-xl outline-none focus:border-orange-400 focus:bg-white appearance-none transition-all cursor-pointer">
                        <option value="">✨ Auto-Detect (Current Due Type)</option>
                        <option value="3rd Month Probationary">⏳ 3rd Month Probationary</option>
                        <option value="5th Month Regularization">⏳ 5th Month Regularization</option>
                        <option value="Mid-Year Review">🔄 Mid-Year Review</option>
                        <option value="Annual Review">📅 Annual Review</option>
                    </select>
                    <div class="absolute inset-y-0 right-3 flex items-center pointer-events-none text-slate-400">
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                    </div>
                </div>
                <a id="modalPdfBtn" href="#" target="_blank" class="flex items-center gap-1.5 bg-[#e07243] hover:bg-[#d66333] text-white px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all shadow-md border-b-2 border-[#f4d068] select-none">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Export PDF
                </a>
                <button onclick="closeModal()" class="w-9 h-9 bg-[#f0f2f5] text-slate-400 rounded-xl hover:text-rose-600 hover:bg-rose-50 transition-all flex items-center justify-center border border-[#e2e4e9] cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
        </div>
        <div id="modalBody" class="p-5 sm:p-6 lg:p-8 overflow-y-auto flex-1 bg-transparent pb-24"></div>
        <div id="hr-email-action-trigger" class="hidden absolute bottom-6 right-6 z-50 animate-fade-in">
            <button type="button" id="modalSendAgentEmailBtn" class="flex items-center gap-2.5 bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider pl-5 pr-4 py-3.5 rounded-full shadow-2xl transition-all border-b-2 border-[#f4d068] hover:scale-105 active:scale-95 cursor-pointer select-none group">
                <span>Email Scorecard to Agent</span>
                <div class="w-8 h-8 bg-[#e07243] text-white rounded-full flex items-center justify-center border border-[#f4d068]/30 animate-bounce shadow-md group-hover:bg-[#f4d068] group-hover:text-[#0b0d17] transition-colors">
                    <i data-lucide="mail" class="w-4 h-4"></i>
                </div>
            </button>
        </div>
    </div>
</div>

<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-[#e2e4e9] p-6 sm:p-8 text-center animate-fade-in relative z-[310]">
        <div id="notificationIconContainer" class="w-14 h-14 bg-rose-50 text-rose-500 border border-rose-100 rounded-full flex items-center justify-center mb-4 shadow-sm border">
            <div id="notificationIcon"></div>
        </div>
        <h3 id="notificationTitle" class="text-base font-extrabold uppercase tracking-wide text-slate-800">Title</h3>
        <p id="notificationText" class="text-xs font-medium text-slate-500 mt-2 leading-relaxed">Description...</p>
        <div class="flex items-center justify-center gap-3 mt-6">
            <button type="button" id="notificationCancelBtn" class="hidden flex-1 py-2.5 rounded-xl border border-[#e2e4e9] bg-slate-50 hover:bg-slate-100 text-slate-500 font-bold text-xs uppercase tracking-wider transition-all">Cancel</button>
            <button type="button" id="notificationButtonText" class="flex-1 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider text-white bg-slate-900 border border-slate-900 shadow-sm">Acknowledge</button>
        </div>
    </div>
</div>

<script>
    // Initialize search on load to set defaults
    setTimeout(function() {
        if (typeof filterAgentTable === 'function') filterAgentTable();
    }, 50);
</script>