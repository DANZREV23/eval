<?php

/**
 * QuestionMapper.php
 */

// 1. HANDLE UNLINK ACTION
if (isset($_GET['unlink_id']) && $_GET['tab'] === 'agent_task') {
    if ($app->unlinkQuestion($conn, $_GET['unlink_id'])) {
        header("Location: index.php?tab=agent_task&status=unlinked");
        exit;
    }
}

// 2. DATA FETCH & JS LOOKUP LOGIC
$allQuestions = $app->getAllQuestions($conn);
$allMappingsResult = $conn->query("
    SELECT cam.id, c.name as client_name, a.name as agent_name 
    FROM client_agent_mapping cam
    JOIN users c ON cam.client_id = c.id AND c.status != 'deleted'
    JOIN users a ON cam.agent_id = a.id AND a.status != 'deleted'
");
$allMappings = [];
while($m = $allMappingsResult->fetch_assoc()) { $allMappings[] = $m; }

// 3. NESTED GROUPING LOGIC
$rawAssignments = $app->getActiveQuestionAssignments($conn);
$existingLinks = []; 
$deepGrouped = []; 

while($row = $rawAssignments->fetch_assoc()) {
    $qId = $row['question_id']; 
    $mId = $row['mapping_id'];
    
    if (!empty($qId)) {
        $existingLinks[$qId][] = (string)$mId;
    }

    $deepGrouped[$row['client_name']][$row['agent_name']][] = $row;
}
?>

<div class="space-y-6">
    <!-- FORM SECTION -->
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
        <div class="bg-slate-900 p-6 border-b border-slate-800 flex justify-between items-center">
            <h3 class="text-xs font-extrabold text-white uppercase tracking-wider flex items-center gap-2">
                <span class="bg-[#e07243]/20 text-[#e07243] p-2 rounded-xl border border-[#e07243]/30 shadow-inner">
                    <i data-lucide="git-merge" class="w-4 h-4"></i>
                </span>
                Direct Relationship Assignment
            </h3>
            <span class="bg-slate-800 border border-slate-700 text-[#e07243] px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm">
                Precision Link
            </span>
        </div>

        <div class="p-6 sm:p-8">
            <form method="POST" action="api/save_mapping.php" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 lg:gap-8">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-2 tracking-wide">Step 1: Select Metric</label>
                        <div class="relative w-full">
                            <select id="metricSelector" name="question_id" onchange="checkExistingMappings()" class="w-full border border-slate-200 p-3.5 pr-10 rounded-xl font-bold text-slate-700 text-sm outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all bg-slate-50 focus:bg-white cursor-pointer appearance-none shadow-sm">
                                <option value="">-- Select Question / Metric --</option>
                                <?php foreach($allQuestions as $q): ?>
                                    <option value="<?= $q['id'] ?>"><?= htmlspecialchars($q['question_text']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                                <i data-lucide="chevron-down" class="w-4 h-4"></i>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase mb-2 tracking-wide">Step 2: Assign to Pair</label>
                        <div class="space-y-1.5 max-h-48 overflow-y-auto p-3 border border-slate-200 rounded-xl bg-slate-50 shadow-inner scrollbar-thin">
                            <?php foreach($allMappings as $m): ?>
                                <label class="mapping-label flex items-center gap-3 p-2.5 hover:bg-white rounded-xl cursor-pointer transition-all border border-transparent hover:border-slate-200 hover:shadow-sm group" data-mapping-id="<?= $m['id'] ?>">
                                    <input type="checkbox" name="mapping_ids[]" value="<?= $m['id'] ?>" class="mapping-checkbox w-4 h-4 rounded text-[#e07243] border-slate-300 focus:ring-[#e07243] transition-all">
                                    <div class="text-xs font-semibold text-slate-600 group-hover:text-slate-900 transition-colors flex items-center gap-1.5">
                                        <span class="text-[#e07243] font-bold"><?= htmlspecialchars($m['client_name']) ?></span> 
                                        <i data-lucide="move-right" class="w-3.5 h-3.5 text-slate-300 group-hover:text-[#e07243] transition-all"></i> 
                                        <span class="text-slate-700 font-medium"><?= htmlspecialchars($m['agent_name']) ?></span>
                                    </div>
                                    <span class="already-mapped hidden text-[9px] font-bold text-amber-600 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md uppercase ml-auto tracking-wide flex items-center gap-1">
                                        <i data-lucide="info" class="w-3 h-3"></i> Assigned
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <button type="submit" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white py-3.5 rounded-xl font-bold uppercase text-xs tracking-wider shadow-md shadow-orange-500/20 border-b-2 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer">
                    <i data-lucide="git-merge" class="w-4 h-4 group-hover:scale-105 transition-transform"></i> Deploy Assignment to Relationship
                </button>
            </form>
        </div>
    </div>

    <!-- MATRIX DISPLAY SECTION -->
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 p-6 sm:p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="flex items-center gap-2">
                <i data-lucide="network" class="w-4 h-4 text-[#e07243]"></i>
                <h3 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Active Metric Distribution (Client &rarr; Agent Matrix)</h3>
            </div>

            <div class="relative min-w-[240px]">
                <input type="text" id="mapperSearchInput" placeholder="Filter matrix, client, or metric..." class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#e07243] transition-all">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
            </div>
        </div>
        
        <?php if (empty($deepGrouped)): ?>
            <div class="py-16 text-center border border-dashed border-slate-200 rounded-2xl flex flex-col items-center gap-2 bg-slate-50/50">
                <i data-lucide="git-branch-plus" class="w-8 h-8 text-slate-300 animate-pulse"></i>
                <p class="text-slate-400 text-xs font-bold uppercase tracking-wide">No custom metrics mappings currently deployed.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 gap-6" id="mapperMatrixGrid">
                <?php foreach ($deepGrouped as $clientName => $agents): 
                    // Build search indexing token for Client Block
                    $allClientSearchTokens = strtolower($clientName);
                    foreach ($agents as $aName => $mList) {
                        $allClientSearchTokens .= ' ' . $aName;
                        foreach ($mList as $mItem) {
                            $allClientSearchTokens .= ' ' . $mItem['question_text'];
                        }
                    }
                ?>
                    <div class="client-matrix-card bg-slate-50 rounded-2xl border border-slate-200 shadow-sm overflow-hidden transition-all" data-search-text="<?= htmlspecialchars($allClientSearchTokens) ?>">
                        <div class="bg-slate-900 p-4 px-5 flex justify-between items-center border-b border-slate-800">
                            <span class="text-xs font-bold text-white uppercase tracking-wider flex items-center gap-2.5">
                                <span class="bg-[#e07243]/20 text-[#e07243] p-1.5 rounded-lg border border-[#e07243]/30">
                                    <i data-lucide="building-2" class="w-3.5 h-3.5"></i>
                                </span> 
                                Client Account: <span class="text-[#e07243] font-extrabold"><?= htmlspecialchars($clientName) ?></span>
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($agents as $agentName => $metrics): ?>
                                <div class="bg-white rounded-xl border border-slate-200 shadow-sm flex flex-col hover:border-orange-200 hover:shadow-md transition-all">
                                    <div class="p-3 bg-slate-50/50 border-b border-slate-100 flex justify-between items-center px-4">
                                        <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wide flex items-center gap-1"><i data-lucide="arrow-right-left" class="w-3 h-3"></i> Targeting:</span>
                                        <span class="text-xs font-bold text-[#e07243] uppercase tracking-wide"><?= htmlspecialchars($agentName) ?></span>
                                    </div>
                                    
                                    <div class="p-3 space-y-2 flex-1">
                                        <?php foreach ($metrics as $as): ?>
                                            <div class="group flex justify-between items-center p-2 px-3 rounded-xl bg-slate-50/50 hover:bg-rose-50/50 border border-slate-100 hover:border-rose-200 transition-all gap-3">
                                                <div class="flex items-center gap-2 overflow-hidden min-w-0">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 group-hover:bg-rose-400 transition-colors flex-shrink-0"></span>
                                                    <span class="text-xs font-semibold text-slate-600 truncate group-hover:text-slate-800 transition-colors"><?= htmlspecialchars($as['question_text']) ?></span>
                                                </div>
                                                <a href="index.php?tab=agent_task&unlink_id=<?= $as['assignment_id'] ?>" 
                                                   class="friendly-unlink-metric text-slate-400 hover:text-rose-600 md:opacity-0 group-hover:opacity-100 transition-all p-1 flex-shrink-0 cursor-pointer"
                                                   title="Unlink Criterion">
                                                    <i data-lucide="x-circle" class="w-3.5 h-3.5"></i>
                                                </a>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- EMPTY SEARCH NOTICE -->
                <div id="noMapperSearchNotice" class="hidden text-center py-12 bg-slate-50 border border-dashed border-slate-200 rounded-2xl">
                    <i data-lucide="search-x" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">No matching metric mappings found</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- GLOBAL SYSTEM NOTIFICATION MODAL -->
<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-200/60 p-6 sm:p-8 text-center animate-fade-in animate-popIn">
        <div id="notificationIconContainer" class="w-14 h-14 bg-rose-50 text-rose-500 border border-rose-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon"></span>
        </div>
        
        <h3 id="notificationTitle" class="text-slate-800 font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2"></p>
        
        <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 w-full">
            <button type="button" id="notificationButtonText" class="w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all shadow-md active:scale-95 border-b-2 border-[#f4d068] cursor-pointer">
                Acknowledge Message
            </button>
            <button type="button" id="notificationCancelBtn" class="hidden w-full bg-slate-100 hover:bg-slate-200 text-slate-500 font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all active:scale-95 border border-slate-200/40 cursor-pointer">
                Cancel
            </button>
        </div>
    </div>
</div>

<style>
    @keyframes popIn {
        from { opacity: 0; transform: scale(0.97) translateY(6px); }
        to { opacity: 1; transform: scale(1) translateY(0); }
    }
    .animate-fade-in { animation: popIn 0.25s cubic-bezier(0.4, 0, 0.2, 1) forwards; }
    .animate-popIn { animation: popIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
</style>

<script>
// Preserve local JSON mapping registries safely
const existingLinks = <?= json_encode($existingLinks) ?>;

$(document).ready(function() {
    if (window.lucide) {
        lucide.createIcons();
    }

    // Dynamic Live Search Engine for Matrix Grid
    $('#mapperSearchInput').on('keyup input', function() {
        const query = $(this).val().toLowerCase().trim();
        let visibleCount = 0;

        $('.client-matrix-card').each(function() {
            const text = $(this).data('search-text');
            if (!query || text.indexOf(query) > -1) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        });

        if (visibleCount === 0) {
            $('#noMapperSearchNotice').removeClass('hidden');
        } else {
            $('#noMapperSearchNotice').addClass('hidden');
        }
    });

    // Capture explicit status parameters sent via url re-routing routines
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('status') === 'unlinked') {
        showNotificationModal("Metric Unlinked", "The specific skill requirement linkage rule has been successfully decoupled from the relationship mapping index.", "success");
        cleanURLParams(urlParams);
    }

    function cleanURLParams(paramsObj) {
        if (window.history.replaceState) {
            paramsObj.delete('status');
            let cleanUrl = window.location.pathname + (paramsObj.toString() ? '?' + paramsObj.toString() : '');
            window.history.replaceState(null, '', cleanUrl);
        }
    }

    // Custom Modal confirmation handler binding for Unlinking specific criteria assignments
    $(document).on('click', '.friendly-unlink-metric', function(e) {
        e.preventDefault();
        const targetUrl = $(this).attr('href');
        
        showNotificationModal(
            "Decouple Criterion Link", 
            "Are you completely sure you want to drop this task specific evaluation metric allocation ruleset? Scoring configurations loaded for this client endpoint will update instantly.", 
            "error", 
            function() {
                window.location.href = targetUrl;
            }
        );
    });

    // Core Global Notification Engine Module Method Routine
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
                $("#notificationButtonText").text("Proceed & Unlink");
                $("#notificationCancelBtn").removeClass("hidden");
            } else {
                $("#notificationButtonText").text("Acknowledge Message");
                $("#notificationCancelBtn").addClass("hidden");
            }
        }
        if (window.lucide) {
            lucide.createIcons();
        }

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
});

function checkExistingMappings() {
    const selector = document.getElementById('metricSelector');
    const selectedQid = selector.value;
    if (!selectedQid) { resetCheckboxes(); return; }
    const currentAssignments = (existingLinks[selectedQid] || []).map(id => String(id));
    document.querySelectorAll('.mapping-label').forEach(label => {
        const mid = String(label.getAttribute('data-mapping-id'));
        const checkbox = label.querySelector('.mapping-checkbox');
        const statusTag = label.querySelector('.already-mapped');
        if (currentAssignments.includes(mid)) {
            label.classList.add('opacity-40', 'bg-slate-100/70', 'cursor-not-allowed', 'hover:border-transparent', 'hover:shadow-none');
            checkbox.disabled = true;
            checkbox.checked = false; 
            statusTag.classList.remove('hidden');
        } else {
            label.classList.remove('opacity-40', 'bg-slate-100/70', 'cursor-not-allowed', 'hover:border-transparent', 'hover:shadow-none');
            checkbox.disabled = false;
            statusTag.classList.add('hidden');
        }
    });
}

function resetCheckboxes() {
    document.querySelectorAll('.mapping-label').forEach(label => {
        label.classList.remove('opacity-40', 'bg-slate-100/70', 'cursor-not-allowed', 'hover:border-transparent', 'hover:shadow-none');
        label.querySelector('.mapping-checkbox').disabled = false;
        label.querySelector('.already-mapped').classList.add('hidden');
    });
}

document.addEventListener('DOMContentLoaded', checkExistingMappings);
</script>