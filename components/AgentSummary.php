<?php
/**
 * AgentSummary.php - Full Spreadsheet Matrix Presentation Suite
 * Implements granular mathematical models for Client, Supervisor, and HR Grade Sheets.
 * Allows any logged-in user to revoke their own self-created entries.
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

// UI REVISION: Grouping rows by agent_id into a structured roadmap to eliminate duplicate listings
// DEDUPLICATION FIX: Merge cycle entries by agent_id and current_due_type to handle multi-client mappings cleanly
$groupedAgents = [];
if ($agentList) {
    while ($row = $agentList->fetch_assoc()) {
        $agentKey = $row['agent_id'] ?? $row['id'];
        if (!isset($groupedAgents[$agentKey])) {
            $groupedAgents[$agentKey] = [
                'id' => $agentKey,
                'agent_name' => $row['agent_name'] ?? $row['name'],
                'name' => $row['name'] ?? $row['agent_name'],
                'email' => $row['email'],
                'position' => $row['position'],
                'date_hired' => $row['date_hired'],
                'client_name' => $row['client_name'] ?? '---',
                'cycles' => []
            ];
        }

        // Deduplicate cycles per evaluation due type per agent
        $dueType = $row['current_due_type'] ?? 'General Review';
        $cycleKey = $dueType;

        if (!isset($groupedAgents[$agentKey]['cycles'][$cycleKey])) {
            $groupedAgents[$agentKey]['cycles'][$cycleKey] = $row;
        } else {
            // Aggregate client names if agent is assigned to multiple clients
            $existingClient = $groupedAgents[$agentKey]['cycles'][$cycleKey]['client_name'] ?? '';
            $newClient = $row['client_name'] ?? '';
            if (!empty($newClient) && $newClient !== '---' && strpos($existingClient, $newClient) === false) {
                if (!empty($existingClient) && $existingClient !== '---') {
                    $groupedAgents[$agentKey]['cycles'][$cycleKey]['client_name'] .= ', ' . $newClient;
                } else {
                    $groupedAgents[$agentKey]['cycles'][$cycleKey]['client_name'] = $newClient;
                }
            }
            // Retain 'Completed' status or signature flags if present across joined rows
            if (($row['eval_status'] ?? '') === 'Completed') {
                $groupedAgents[$agentKey]['cycles'][$cycleKey]['eval_status'] = 'Completed';
            }
            if (!empty($row['has_hr'])) $groupedAgents[$agentKey]['cycles'][$cycleKey]['has_hr'] = 1;
            if (!empty($row['has_sup'])) $groupedAgents[$agentKey]['cycles'][$cycleKey]['has_sup'] = 1;
            if (!empty($row['has_client'])) $groupedAgents[$agentKey]['cycles'][$cycleKey]['has_client'] = 1;
        }
    }

    // Re-index cycles to numerical array for smooth iteration
    foreach ($groupedAgents as $aId => $aData) {
        $groupedAgents[$aId]['cycles'] = array_values($aData['cycles']);
    }
}

// Prepare Analytics Data for Summary Charts
$cycleDistribution = [
    '3rd Month Probationary' => 0,
    '5th Month Regularization' => 0,
    'Mid-Year Review' => 0,
    'Annual Review' => 0
];
foreach ($groupedAgents as $agentItem) {
    foreach ($agentItem['cycles'] as $cItem) {
        $type = $cItem['current_due_type'] ?? 'Annual Review';
        if (isset($cycleDistribution[$type])) {
            $cycleDistribution[$type]++;
        } else {
            $cycleDistribution['Annual Review']++;
        }
    }
}

?>

<!-- Load Chart.js CDN safely for visual data insights -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    // Global variable requested to retain operational configurations
    // const agentsArrayData = <?= json_encode(array_values($groupedAgents)) ?>;
    // Standardized globally accessible layout execution lifecycle handler hook wrapper
    window.initializeEmployeeListComponent = function() {
        if (window.lucide) {
            lucide.createIcons();
        }

        const rowsPerPage = 7;
        let currentPage = 1;
        let activeStatFilter = <?= json_encode($sidebarFilter) ?>;
        let activeCycleFilter = 'all'; // Interactive Chart Filter Hook

        // UI REVISION: Accordion-aware nested structural filter engine with Chart Filter Support
        function filterAgentTable() {
            const searchValue = $("#agentSearch").val().toLowerCase();
            let visibleRows = [];
            const isDesktopActive = $(".md\\:block").is(":visible");
            const masterSelector = isDesktopActive ? ".agent-master-row" : ".agent-mobile-card";

            $(".agent-master-row, .agent-mobile-card").hide();
            $(".agent-nested-cycle-row").addClass('hidden').hide(); // Keep dropdown child drawers closed during search sorting
            $(".toggle-chevron-arrow").css('transform', 'rotate(0deg)');
            $(".action-dot-btn").removeClass('bg-orange-100 text-[#e07243] border-orange-300').addClass('bg-slate-100 text-slate-500 border-slate-200');

            $(masterSelector).each(function() {
                const masterRow = $(this);
                const searchTargetText = masterRow.text().toLowerCase();
                const matchesSearch = searchTargetText.indexOf(searchValue) > -1;

                // Track sub-cycle filter states
                let matchesStatus = false;
                const childCycleStatuses = masterRow.data('cycle-statuses') ? String(masterRow.data('cycle-statuses')).split('|') : [];

                if (activeStatFilter === 'all') {
                    matchesStatus = true;
                } else {
                    childCycleStatuses.forEach(statusValue => {
                        if (activeStatFilter === 'pending' && (statusValue === 'In Progress' || statusValue === 'Pending')) {
                            matchesStatus = true;
                        } else if (activeStatFilter === 'completed' && statusValue === 'Completed') {
                            matchesStatus = true;
                        } else if (activeStatFilter === 'urgent' && statusValue === 'Urgent') {
                            matchesStatus = true;
                        }
                    });
                }

                // Track cycle type chart filter state
                let matchesCycleType = false;
                const childCycleTypes = masterRow.data('cycle-types') ? String(masterRow.data('cycle-types')).split('|') : [];

                if (activeCycleFilter === 'all') {
                    matchesCycleType = true;
                } else {
                    childCycleTypes.forEach(cycleTypeVal => {
                        if (cycleTypeVal.toLowerCase() === activeCycleFilter.toLowerCase()) {
                            matchesCycleType = true;
                        }
                    });
                }

                if (matchesSearch && matchesStatus && matchesCycleType) {
                    visibleRows.push(this);
                }
            });

            const totalRows = visibleRows.length;
            const totalPages = Math.ceil(totalRows / rowsPerPage) || 1;

            if (currentPage > totalPages) currentPage = totalPages;

            const start = (currentPage - 1) * rowsPerPage;
            const end = start + rowsPerPage;

            $(visibleRows).slice(start, end).show();
            renderPaginationControls(totalPages);
        }

        function renderPaginationControls(totalPages) {
            let controlsHtml = '';
            controlsHtml += `
                <button type="button" id="prevPage" ${currentPage === 1 ? 'disabled' : ''} 
                    class="px-3 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[11px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                    ← Prev
                </button>
            `;

            for (let i = 1; i <= totalPages; i++) {
                controlsHtml += `
                    <button type="button" class="page-num-btn px-3 py-1.5 rounded-lg border font-bold text-[11px] transition-all cursor-pointer 
                        ${currentPage === i ? 'bg-[#0b0d17] text-white border-[#0b0d17]' : 'bg-white text-[#424856] border-[#e2e4e9] hover:bg-[#f0f2f5]'}" 
                        data-page="${i}">
                        ${i}
                    </button>
                `;
            }

            controlsHtml += `
                <button type="button" id="nextPage" ${currentPage === totalPages ? 'disabled' : ''} 
                    class="px-3 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[11px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                    Next →
                </button>
            `;

            $("#paginationWrapper").html(controlsHtml);
        }

        if (activeStatFilter !== 'all') {
            const targetMetricBox = $(`.stat-card[data-filter='${activeStatFilter}']`);
            if (targetMetricBox.length) {
                $('.stat-card').removeClass('ring-2 ring-[#e07243] border-[#e07243]');
                targetMetricBox.addClass('ring-2 ring-[#e07243] border-[#e07243]');
            }
        }

        $(document).on("click", ".page-num-btn", function() {
            currentPage = $(this).data('page');
            filterAgentTable();
        });

        $(document).on("click", "#prevPage", function() {
            if (currentPage > 1) {
                currentPage--;
                filterAgentTable();
            }
        });

        $(document).on("click", "#nextPage", function() {
            currentPage++;
            filterAgentTable();
        });

        $(document).on("keyup", "#agentSearch", function() {
            currentPage = 1;
            filterAgentTable();
        });

        $(document).on('click', '.stat-card', function() {
            const filterType = $(this).data('filter');
            $('.stat-card').removeClass('ring-2 ring-[#e07243] border-[#e07243]');

            if (activeStatFilter === filterType) {
                activeStatFilter = 'all';
                window.history.replaceState({}, document.title, window.location.pathname + "?tab=evaluation");
            } else {
                activeStatFilter = filterType;
                $(this).addClass('ring-2 ring-[#e07243] border-[#e07243]');
                window.history.replaceState({}, document.title, window.location.pathname + `?tab=evaluation&filter=${filterType}`);
            }

            currentPage = 1;
            filterAgentTable();
        });

        filterAgentTable();
        initDashboardSummaryCharts();

        // Initialize Dashboard Interactive Metric Summary Charts
        function initDashboardSummaryCharts() {
            if (typeof Chart === 'undefined') return;

            // Chart A: Evaluation Status Distribution (Clickable Doughnut)
            const statusCtx = document.getElementById('dashboardStatusChart');
            if (statusCtx) {
                if (window.dashboardStatusChartInstance) window.dashboardStatusChartInstance.destroy();
                window.dashboardStatusChartInstance = new Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Completed', 'Pending / In Progress', 'Urgent Reviews'],
                        datasets: [{
                            data: [
                                <?= (int)($dashboardStats[1]['count_completed'] ?? 0) ?>,
                                <?= (int)($dashboardStats[1]['count_in_progress'] ?? 0) ?>,
                                <?= (int)($dashboardStats[1]['count_urgent'] ?? 0) ?>
                            ],
                            backgroundColor: ['#10b981', '#f59e0b', '#f43f5e'],
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        onHover: (evt, activeElements) => {
                            evt.native.target.style.cursor = activeElements && activeElements.length ? 'pointer' : 'default';
                        },
                        onClick: (evt, activeElements) => {
                            if (activeElements && activeElements.length > 0) {
                                const index = activeElements[0].index;
                                const statusMap = ['completed', 'pending', 'urgent'];
                                const selectedFilter = statusMap[index];

                                if (activeStatFilter === selectedFilter) {
                                    activeStatFilter = 'all';
                                    $('.stat-card').removeClass('ring-2 ring-[#e07243] border-[#e07243]');
                                } else {
                                    activeStatFilter = selectedFilter;
                                    $('.stat-card').removeClass('ring-2 ring-[#e07243] border-[#e07243]');
                                    $(`.stat-card[data-filter='${selectedFilter}']`).addClass('ring-2 ring-[#e07243] border-[#e07243]');
                                }
                                currentPage = 1;
                                filterAgentTable();
                                if ($("#agentTableBody").length) {
                                    $('html, body').animate({ scrollTop: $("#agentTableBody").offset().top - 120 }, 300);
                                }
                            }
                        },
                        plugins: {
                            legend: { position: 'bottom', labels: { font: { family: 'Plus Jakarta Sans', size: 10, weight: 'bold' }, boxWidth: 12 } }
                        },
                        cutout: '68%'
                    }
                });
            }

            // Chart B: Evaluation Cycle Breakdown (Clickable Bar Chart)
            const cycleCtx = document.getElementById('dashboardCycleChart');
            if (cycleCtx) {
                if (window.dashboardCycleChartInstance) window.dashboardCycleChartInstance.destroy();
                window.dashboardCycleChartInstance = new Chart(cycleCtx, {
                    type: 'bar',
                    data: {
                        labels: ['3rd Month', '5th Month', 'Mid-Year', 'Annual'],
                        datasets: [{
                            label: 'Active Tracks',
                            data: [
                                <?= (int)($cycleDistribution['3rd Month Probationary'] ?? 0) ?>,
                                <?= (int)($cycleDistribution['5th Month Regularization'] ?? 0) ?>,
                                <?= (int)($cycleDistribution['Mid-Year Review'] ?? 0) ?>,
                                <?= (int)($cycleDistribution['Annual Review'] ?? 0) ?>
                            ],
                            backgroundColor: ['#6366f1', '#0284c7', '#e07243', '#10b981'],
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        onHover: (evt, activeElements) => {
                            evt.native.target.style.cursor = activeElements && activeElements.length ? 'pointer' : 'default';
                        },
                        onClick: (evt, activeElements) => {
                            if (activeElements && activeElements.length > 0) {
                                const index = activeElements[0].index;
                                const cycleMap = ['3rd Month Probationary', '5th Month Regularization', 'Mid-Year Review', 'Annual Review'];
                                const selectedCycle = cycleMap[index];

                                if (activeCycleFilter === selectedCycle) {
                                    activeCycleFilter = 'all';
                                    $('#activeCycleFilterBadge').addClass('hidden');
                                } else {
                                    activeCycleFilter = selectedCycle;
                                    $('#activeCycleFilterName').text(selectedCycle);
                                    $('#activeCycleFilterBadge').removeClass('hidden');
                                }
                                currentPage = 1;
                                filterAgentTable();
                                if ($("#agentTableBody").length) {
                                    $('html, body').animate({ scrollTop: $("#agentTableBody").offset().top - 120 }, 300);
                                }
                            }
                        },
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { family: 'Plus Jakarta Sans', size: 10, weight: 'bold' } } },
                            y: { beginAtZero: true, ticks: { stepSize: 1, font: { family: 'Plus Jakarta Sans', size: 10 } } }
                        }
                    }
                });
            }
        }

        // Global Clear Chart Filter Hook
        window.clearCycleChartFilter = function() {
            activeCycleFilter = 'all';
            $('#activeCycleFilterBadge').addClass('hidden');
            currentPage = 1;
            filterAgentTable();
        };
    }

    $(document).ready(function() {
        lucide.createIcons();

        $(window).on('resize', function() {
            clearTimeout(window.resizeFilterTimeout);
            window.resizeFilterTimeout = setTimeout(function() {
                filterAgentTable();
            }, 150);
        });

        // View Scorecard Initial Launch Button Event
        $(document).on('click', '.view-performance-btn', function() {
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
            let finalTargetYear = baseYear;
            let finalQueryCycle = selectedCycleValue;

            if (selectedCycleValue === "") {
                finalQueryCycle = baseDueType;
                finalTargetYear = baseYear; 
            } else {
                finalTargetYear = baseYear; 
            }

            if(agentId) {
                $('#modalBody').html('<div class="flex flex-col items-center justify-center py-20 gap-3"><div class="animate-spin rounded-full h-10 w-10 border-4 border-[#e07243] border-t-transparent"></div><span class="text-xs font-bold uppercase tracking-wider text-[#e07243] animate-pulse">Switching Cycle Parameters...</span></div>');
                $('#modalPdfBtn').attr('href', `api/export_pdf.php?agent_id=${agentId}&eval_year=${finalTargetYear}&agent_name=${agentName}&due_type=${encodeURIComponent(finalQueryCycle)}`);
                loadAgentData(agentId, finalTargetYear, agentName, finalQueryCycle);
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

        // Safe immediate initialization trigger for server-side index loads
        window.initializeEmployeeListComponent();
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
                        hideLoadingModal();
                        targetBtn.prop('disabled', false).css('display', 'none').html('<i data-lucide="send" class="w-3.5 h-3.5 mr-1"></i> Send Email Link');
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
        let weight_percentage = 0;

        $.each(data.history, function(evaluatorName, entries) {
            let evaluatorRole = entries[0].evaluator_role;
            let roleComment = entries[0].comments || '';
            clientFinalScore = parseFloat(entries[0].client_final_score) || 0;
            weight_percentage = parseFloat(entries[0].weight_percentage) || 0;
            console.log("Evaluator Role:", evaluatorRole, "Entries:", entries);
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
        <div class="bg-white rounded-2xl border border-[#e2e4e9] shadow-sm overflow-hidden mb-6 animate-fade-in">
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

            if (evaluatorRole === 'Client') {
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

        // Calculate final scores for modal
        const conductScoreCalc = parseFloat(conductSummaryScore) || 0;
        const rawTotalCalc = ((Math.round(conductScoreCalc * 100) / 100) + (Math.round(hrCategoryTotalScore * 100) / 100));
        const finalHrCalc = (Math.round((Math.round(rawTotalCalc * 100) / 100) / 2 * 100) / 100);
        const finalCalculatedTotalScore = (((supervisorScore * 0.2) + (clientFinalScore * 0.4) + (finalHrCalc * 0.4))).toFixed(2);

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
            
            <div class="bg-amber-50/50 border border-amber-200 rounded-2xl p-6 shadow-sm space-y-6">
                <div class="text-center">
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
                            ${finalCalculatedTotalScore > 0 ? finalCalculatedTotalScore : '---'}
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
            if (buttonAction && typeof buttonAction === 'function') {
                buttonAction();
            }
        });

        $('#notificationCancelBtn').off('click').on('click', function() {
            closeNotificationModal();
        });

        $("#globalNotificationModal").removeClass("hidden");
    }

    function closeNotificationModal() {
        $("#globalNotificationModal").addClass("hidden");
    }
</script>

<div id="main-container" class="space-y-6">
    <?php if ($app->user['role'] !== 'Agent'): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div data-filter="all" class="stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-[#e2e4e9] cursor-pointer select-none hover:shadow-md hover:border-slate-300 active:scale-[0.99] transition-all group">
            <div class="w-12 h-12 bg-gray-100 border border-[#e2e4e9] text-[#565d6d] rounded-xl flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                <i data-lucide="users" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Employees</p>
                <h3 class="text-2xl font-bold text-[#424856] mt-0.5"><?= str_pad($dashboardStats[0]['total'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-filter="pending" class="stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-[#e2e4e9] cursor-pointer select-none hover:shadow-md hover:border-slate-300 active:scale-[0.99] transition-all group">
            <div class="w-12 h-12 bg-amber-50 border border-amber-100 text-amber-600 rounded-xl flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                <i data-lucide="clock" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pending Review<?= ($dashboardStats[1]['count_in_progress'] > 1) ? 's' : ''; ?></p>
                <h3 class="text-2xl font-bold text-[#424856] mt-0.5"><?=str_pad($dashboardStats[1]['count_in_progress'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-filter="completed" class="stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-[#e2e4e9] cursor-pointer select-none hover:shadow-md hover:border-slate-300 active:scale-[0.99] transition-all group">
            <div class="w-12 h-12 bg-emerald-50 border border-emerald-100 text-emerald-600 rounded-xl flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
            </div>
            <div>
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Completed Review<?= ($dashboardStats[1]['count_completed'] > 1) ? 's' : ''; ?></p>
                <h3 class="text-2xl font-bold text-[#424856] mt-0.5"><?= str_pad($dashboardStats[1]['count_completed'], 2, '0', STR_PAD_LEFT) ?></h3>
            </div>
        </div>

        <div data-filter="urgent" class="stat-card bg-white p-5 rounded-2xl shadow-sm flex items-center gap-4 border border-[#e2e4e9] cursor-pointer select-none hover:shadow-md hover:border-slate-300 active:scale-[0.99] transition-all group">
            <div class="w-12 h-12 bg-rose-50 border border-rose-100 text-rose-500 rounded-xl flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                <i data-lucide="alert-octagon" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0">
                <p class="text-[10px] font-bold text-rose-500 uppercase tracking-wider mb-0.5">Urgent Review<?= ($dashboardStats[1]['count_urgent'] > 1) ? 's' : ''; ?></p>
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <h3 class="text-2xl font-bold text-slate-900 tracking-tight"><?= str_pad($dashboardStats[1]['count_urgent'], 2, '0', STR_PAD_LEFT) ?></h3>
                    <p class="text-[10px] font-bold text-slate-400 border-l border-[#e2e4e9] pl-2 leading-none">
                        <span>3M: <?= str_pad($dashboardStats[0]['probation_3rd_count'], 2, '0', STR_PAD_LEFT) ?></span> | 
                        <span>5M: <?= str_pad($dashboardStats[0]['regularization_5th_count'], 2, '0', STR_PAD_LEFT) ?></span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- DASHBOARD METRIC ANALYTICS CHARTS SECTION (Interactive Click-to-Filter enabled) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 animate-fade-in">
        <div class="lg:col-span-5 bg-white p-5 rounded-2xl border border-[#e2e4e9] shadow-sm flex flex-col justify-between">
            <div class="flex items-center justify-between border-b pb-3 mb-3 border-slate-100">
                <div class="flex items-center gap-2">
                    <i data-lucide="pie-chart" class="w-4 h-4 text-[#e07243]"></i>
                    <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Evaluation Status Insights</h4>
                </div>
                <span class="text-[9px] font-extrabold text-slate-400 uppercase tracking-wider">Year <?= $selectedYear ?></span>
            </div>
            <div class="h-48 relative flex items-center justify-center">
                <canvas id="dashboardStatusChart"></canvas>
            </div>
        </div>

        <div class="lg:col-span-7 bg-white p-5 rounded-2xl border border-[#e2e4e9] shadow-sm flex flex-col justify-between">
            <div class="flex items-center justify-between border-b pb-3 mb-3 border-slate-100">
                <div class="flex items-center gap-2">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-[#e07243]"></i>
                    <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Review Cycle Pipeline Distribution</h4>
                </div>
                <div class="flex items-center gap-2">
                    <span id="activeCycleFilterBadge" class="hidden bg-orange-100 text-[#e07243] text-[9px] font-bold uppercase px-2 py-0.5 rounded-md flex items-center gap-1">
                        <span id="activeCycleFilterName">Filter</span>
                        <button type="button" onclick="clearCycleChartFilter()" class="hover:text-rose-600 font-extrabold cursor-pointer ml-1">✕</button>
                    </span>
                    <span class="text-[9px] font-extrabold text-slate-400 uppercase tracking-wider">Active Employees</span>
                </div>
            </div>
            <div class="h-48 relative">
                <canvas id="dashboardCycleChart"></canvas>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($app->user['role'] !== ''): ?>
        <div class="bg-white rounded-2xl shadow-xl border border-[#e2e4e9] overflow-hidden">
            <div class="p-6 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <span class="bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] p-2 rounded-xl hidden sm:inline-block">
                        <i data-lucide="bar-chart-horizontal" class="w-4 h-4"></i>
                    </span>
                    <div>
                        <h3 class="text-base font-bold text-[#424856]">Evaluation Tracking</h3>
                        <p class="text-xs text-slate-400 mt-0.5">Manage and monitor deployment assessments for <?= $selectedYear ?></p>
                    </div>
                </div>
                <div class="w-full sm:w-auto">
                    <div class="relative w-full sm:w-64">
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
                            <th class="w-12 px-4 py-4 border-b border-[#e2e4e9]"></th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Employee Name</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Position</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Hire Date</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9]">Evaluation Period</th>
                            <th class="px-6 py-4 border-b border-[#e2e4e9] text-right pr-8">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="agentTableBody" class="divide-y divide-[#e2e4e9]">
                        <?php foreach ($groupedAgents as $agentId => $agent):
                            $nameTrimmed = trim($agent['agent_name']);
                            
                            $allStatuses = array_map(function($c) { return $c['eval_status']; }, $agent['cycles']);
                            $allCycleTypes = array_map(function($c) { return $c['current_due_type'] ?? ''; }, $agent['cycles']);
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
                            <!-- MASTER ACCORDION LINE: Exactly one row per employee -->
                            <tr class="h-[60px] bg-white hover:bg-slate-50/50 transition-colors agent-master-row select-none cursor-pointer group" 
                                data-id="<?= $agentId ?>"
                                data-status="all"
                                data-cycle-statuses="<?= htmlspecialchars(implode('|', $allStatuses)) ?>"
                                data-cycle-types="<?= htmlspecialchars(implode('|', $allCycleTypes)) ?>">
                                <td class="px-4 py-4.5 text-center">
                                    <div id="chevron-icon-<?= $agentId ?>" class="text-slate-400 group-hover:text-[#e07243] transition-transform duration-200 toggle-chevron-arrow">
                                        <i data-lucide="chevron-right" class="w-4 h-4"></i>
                                    </div>
                                </td>
                                <td class="px-6 py-4.5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl <?= $selectedAvatarStyle ?> border flex items-center justify-center font-bold text-xs shadow-sm flex-shrink-0">
                                            <?= $initials ?>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="agent-name text-sm font-bold text-[#424856] truncate leading-[18px]"><?= htmlspecialchars($agent['agent_name']) ?></p>
                                            <p class="text-xs font-medium text-slate-400 mt-0.5 truncate"><?= strtolower($agent['email']) ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4.5 text-xs font-semibold text-slate-500 uppercase tracking-wide"><?= htmlspecialchars($agent['position'] ?? '---') ?></td>
                                <td class="px-6 py-4.5 text-xs font-medium text-slate-400"><?= !empty($agent['date_hired']) ? date("M d, Y", strtotime($agent['date_hired'])) : '---' ?></td>
                                <td class="px-6 py-4.5">
                                    <span class="text-[10px] font-black bg-slate-100 text-slate-600 px-2.5 py-1 border border-slate-200/50 rounded-lg uppercase tracking-wider">
                                        <?= count($agent['cycles']) ?> Period Tracks
                                    </span>
                                </td>
                                <td class="px-6 py-4.5 text-right pr-8">
                                    <!-- CLICKABLE ACCORDION TOGGLE BUTTON -->
                                    <button type="button" title="Expand Assessment Roadmap" id="action-dot-btn-<?= $agentId ?>" data-id="<?= $agentId ?>" class="action-dot-btn p-2 rounded-xl bg-slate-100 hover:bg-orange-100 text-slate-500 hover:text-[#e07243] border border-slate-200 hover:border-orange-300 transition-all inline-flex items-center justify-center cursor-pointer shadow-sm">
                                        <i data-lucide="more-horizontal" class="w-4 h-4 pointer-events-none"></i>
                                    </button>
                                </td>
                            </tr>

                            <!-- ACCORDION COMPONENT INNER DRAWER CONTENT PACKET -->
                            <tr id="drawer-agent-<?= $agentId ?>" class="agent-nested-cycle-row bg-slate-50/40 hidden">
                                <td colspan="6" class="p-4 px-12 border-y border-slate-100">
                                    <div class="bg-white rounded-xl border border-[#e2e4e9] shadow-inner divide-y divide-slate-100 overflow-hidden">
                                        <?php foreach ($agent['cycles'] as $cycle): 
                                            $isComplete = ($cycle['eval_status'] === 'Completed');
                                            $lacking = [];
                                            if (!$cycle['has_hr']) $lacking[] = 'HR';
                                            if (!$cycle['has_sup']) $lacking[] = 'Su';
                                            if (!$cycle['has_client']) $lacking[] = 'Cl';

                                            $status = $cycle['eval_status'];
                                            $badgeColor = 'bg-slate-100 text-slate-600 border border-slate-200/60';
                                            if ($status === 'Completed') $badgeColor = 'bg-emerald-50 text-emerald-600 border border-emerald-200/60';
                                            elseif ($status === 'In Progress') $badgeColor = 'bg-amber-50 border border-amber-100 text-amber-600';
                                            elseif ($status === 'Review Required') $badgeColor = 'bg-blue-50 text-blue-600 border border-blue-200/60';
                                            elseif ($status === 'Urgent') $badgeColor = 'bg-rose-50 text-rose-600 border border-rose-200/60 animate-pulse';
                                        ?>
                                            <div class="p-3.5 flex items-center justify-between gap-4 hover:bg-slate-50/40 transition-colors">
                                                <div class="flex items-center gap-3">
                                                    <div class="p-2 bg-orange-50 text-[#e07243] rounded-lg">
                                                        <i data-lucide="calendar" class="w-4 h-4"></i>
                                                    </div>
                                                    <div>
                                                        <p class="text-xs font-bold text-slate-700 uppercase tracking-wide"><?= htmlspecialchars($cycle['current_due_type']) ?></p>
                                                        <p class="text-[10px] font-semibold text-slate-400 uppercase mt-0.5">Assigned Target Client: <span class="text-slate-600 font-extrabold"><?= htmlspecialchars($cycle['client_name'] ?? '---') ?></span></p>
                                                    </div>
                                                </div>

                                                <div class="flex items-center gap-4">
                                                    <span class="text-[9px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider inline-flex items-center gap-1.5 <?= $badgeColor ?>">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                                        <span><?= $status ?></span>
                                                        <?php if (!$isComplete): ?>
                                                            <span class="opacity-60 font-medium text-[9px]"> (<?= implode(' • ', $lacking) ?>)</span>
                                                        <?php endif; ?>
                                                    </span>

                                                    <div class="flex items-center gap-2">
                                                        <button type="button" class="view-performance-btn text-[11px] font-bold text-[#e07243] bg-white border border-[#e2e4e9] hover:bg-orange-50/50 p-1.5 px-3 rounded-lg flex items-center gap-1.5 shadow-sm transition-all cursor-pointer"
                                                            data-id="<?= $cycle['agent_id'] ?? $cycle['id'] ?>" data-year="<?= $selectedYear ?>" data-name="<?= strtoupper($agent['agent_name']) ?>" data-due-type="<?= htmlspecialchars($cycle['current_due_type'] ?? '') ?>">
                                                            <i data-lucide="eye" class="w-3.5 h-3.5"></i> Review Details
                                                        </button>
                                                        <a href="api/export_pdf.php?agent_id=<?= $cycle['agent_id'] ?? $cycle['id'] ?>&eval_year=<?= $selectedYear ?>&due_type=<?= urlencode($cycle['current_due_type'] ?? '') ?>"
                                                            target="_blank"
                                                            class="p-1.5 px-2 bg-slate-50 hover:bg-slate-100 border border-[#e2e4e9] rounded-lg text-slate-500 shadow-sm transition-all">
                                                            <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- MOBILE WORKSPACE LAYOUT -->
            <div class="grid grid-cols-1 gap-4 md:hidden p-4">
                <?php if (empty($groupedAgents)): ?>
                    <p class="text-center py-6 text-xs font-bold text-slate-400 italic">No historical evaluations cataloged.</p>
                <?php else: ?>
                    <?php foreach ($groupedAgents as $agentId => $agent):
                        $allStatuses = array_map(function($c) { return $c['eval_status']; }, $agent['cycles']);
                        $allCycleTypes = array_map(function($c) { return $c['current_due_type'] ?? ''; }, $agent['cycles']);
                    ?>
                        <div class="agent-mobile-card border border-[#e2e4e9] rounded-2xl p-5 bg-white space-y-4 shadow-sm" data-status="all" data-cycle-statuses="<?= htmlspecialchars(implode('|', $allStatuses)) ?>" data-cycle-types="<?= htmlspecialchars(implode('|', $allCycleTypes)) ?>">
                            <div class="flex justify-between items-start gap-2">
                                <div>
                                    <h4 class="text-sm font-bold text-[#424856] leading-tight"><?= htmlspecialchars($agent['name']) ?></h4>
                                    <span class="text-xs font-medium text-slate-400 block mt-1 truncate max-w-[200px]"><?= strtolower($agent['email']) ?></span>
                                </div>
                                <span class="text-[10px] font-black bg-slate-100 text-slate-600 px-2 py-0.5 rounded-md uppercase tracking-wider">
                                    <?= count($agent['cycles']) ?> Tracks
                                </span>
                            </div>
                            
                            <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide border-t border-slate-50 pt-2">
                                Position: <span class="font-bold text-slate-700"><?= htmlspecialchars($agent['position'] ?? '---') ?></span>
                            </div>

                            <!-- Nested Lifecycles Iteration Rows for Mobile Framework -->
                            <div class="space-y-2 border-t border-slate-100 pt-3">
                                <?php foreach ($agent['cycles'] as $cycle): 
                                    $isComplete = ($cycle['eval_status'] === 'Completed');
                                    $status = $cycle['eval_status'];
                                    $badgeColor = 'bg-slate-100 text-slate-600 border border-slate-200/60';
                                    if ($status === 'Completed') $badgeColor = 'bg-emerald-50 text-emerald-600 border border-emerald-200/40';
                                    elseif ($status === 'In Progress') $badgeColor = 'bg-blue-50 text-blue-600 border border-blue-200/40';
                                    elseif ($status === 'Review Required') $badgeColor = 'bg-rose-50 text-rose-600 border border-rose-200/40 animate-pulse';
                                ?>
                                    <div class="bg-slate-50/60 border border-slate-100 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div>
                                            <span class="text-[10px] font-bold text-slate-700 uppercase block"><?= htmlspecialchars($cycle['current_due_type']) ?></span>
                                            <span class="text-[9px] font-bold inline-block mt-1 uppercase tracking-wide px-1.5 py-0.5 rounded <?= $badgeColor ?>"><?= $status ?></span>
                                        </div>
                                        <div class="flex justify-end gap-2 pt-1 sm:pt-0">
                                            <button type="button" class="view-performance-btn text-[11px] font-bold text-white bg-[#e07243] px-2.5 py-1.5 rounded-lg flex items-center gap-1 cursor-pointer shadow-sm"
                                                data-id="<?= $cycle['agent_id'] ?? $cycle['id'] ?>" data-year="<?= $selectedYear ?>" data-name="<?= strtoupper($agent['agent_name']) ?>" data-due-type="<?= htmlspecialchars($cycle['current_due_type'] ?? '') ?>">
                                                <i data-lucide="eye" class="w-3.5 h-3.5"></i> Review
                                            </button>
                                            <a href="api/export_pdf.php?agent_id=<?= $cycle['agent_id'] ?? $cycle['id'] ?>&eval_year=<?= $selectedYear ?>&due_type=<?= urlencode($cycle['current_due_type'] ?? '') ?>" target="_blank" class="text-[11px] font-bold text-[#424856] bg-white border border-[#e2e4e9] p-1.5 rounded-lg flex items-center justify-center">
                                                <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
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
                <i data-lucide="file-spreadsheet" class="w-5 h-5 text-[#e07243]"></i> Scorecard Analysis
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

<!-- ACCORDION INTERCEPT: Explicitly binds both the master row AND the action button to toggle drawers & highlight state icons -->
<script>
    function toggleAgentAccordion(agentId) {
        const drawer = $('#drawer-agent-' + agentId);
        const icon = $('#chevron-icon-' + agentId);
        const actionDotBtn = $('#action-dot-btn-' + agentId);
        
        const isCurrentlyOpen = drawer.is(':visible') && !drawer.hasClass('hidden');

        // Automatically close all open drawers and reset all icons
        $('.agent-nested-cycle-row').addClass('hidden').hide();
        $('.toggle-chevron-arrow').css('transform', 'rotate(0deg)');
        $('.action-dot-btn').removeClass('bg-orange-100 text-[#e07243] border-orange-300').addClass('bg-slate-100 text-slate-500 border-slate-200');

        // Toggle target drawer state
        if (!isCurrentlyOpen) {
            drawer.removeClass('hidden').show();
            icon.css('transform', 'rotate(90deg)');
            actionDotBtn.removeClass('bg-slate-100 text-slate-500 border-slate-200').addClass('bg-orange-100 text-[#e07243] border-orange-300');
        }
    }

    // Row click handler
    $(document).off('click', '.agent-master-row').on('click', '.agent-master-row', function(e) {
        if ($(e.target).closest('.view-performance-btn, a, .action-dot-btn').length) {
            return; // Let nested buttons handle their own click events
        }
        const id = $(this).data('id');
        toggleAgentAccordion(id);
    });

    // Dedicated Dot Action Button click handler
    $(document).off('click', '.action-dot-btn').on('click', '.action-dot-btn', function(e) {
        e.stopPropagation(); // Stop row click bubbling
        const id = $(this).data('id') || $(this).closest('.agent-master-row').data('id');
        toggleAgentAccordion(id);
    });
</script>
<script>
    if (typeof window.initializeEmployeeListComponent === 'function') {
        window.initializeEmployeeListComponent();
    }
</script>