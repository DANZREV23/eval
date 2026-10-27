<?php
/**
 * AssignmentManager.php
 * Controller-led logic handling for Assignments with Client Tenure & Hours Scenario Integration
 */

// 1. ADD ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_agent'])) {
    try {
        $clientId      = $_POST['client_id'] ?? null;
        $agentId       = $_POST['agent_id'] ?? null;
        $startDate     = ($_POST['client_start_date']) == "" ? "0000-00-00" : $_POST['client_start_date'];
        $assignedHours = (float)($_POST['assigned_hours'] ?? 4.00);

        // Compute Scenario Rating Weight % based on 8-hr standard shift
        switch ((int)$assignedHours) {
            case 1: $weightPct = 20.0; break;
            case 2: $weightPct = 30.0; break;
            case 3: $weightPct = 40.0; break;
            case 4: $weightPct = 50.0; break;
            case 5: $weightPct = 60.0; break;
            case 6: $weightPct = 70.0; break;
            case 7: $weightPct = 80.0; break;
            default: $weightPct = ($assignedHours / 8.00) * 100; break;
        }

        // Execute assignment insertion with extra parameters if supported by backend controller
        if (method_exists($app, 'assignAgentExtended')) {
            $success = $app->assignAgentExtended($conn, $clientId, $agentId, $assignedHours, $startDate, $weightPct);
        } else {
            $success = $app->assignAgent($conn, $clientId, $agentId);
        }

        if ($success) {
            echo "<script>window.location.href='index.php?tab=assign_management&status=success';</script>";
            exit;
        }
    } catch (Exception $e) {
        echo "<script>window.location.href='index.php?tab=assign_management&status=duplicate_error';</script>";
        exit;
    }
}

// 2. REMOVE ACTION
if (isset($_GET['remove_mapping_id'])) {
    if ($app->removeAssignment($conn, $_GET['remove_mapping_id'])) {
        echo "<script>window.location.href='index.php?tab=assign_management&status=removed';</script>";
        exit;
    }
}

// 3. DATA FETCH
$clients = $app->getUsersByRoles($conn, 'Client');
$agents  = $app->getUsersByRoles($conn, 'Agent');
$grouped_mappings = $app->getGroupedAssignments($conn);
$linkAvailableAgents = $app->linkAvailableAgents($conn);
?>

<div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
    <!-- HEADER BAR -->
    <div class="bg-slate-900 p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b border-slate-800">
        <div class="flex items-center gap-3">
            <span class="bg-[#e07243]/20 text-[#e07243] p-2.5 rounded-xl border border-[#e07243]/30 shadow-inner">
                <i data-lucide="git-pull-request" class="w-5 h-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-bold text-white tracking-tight">Assignment Management</h2>
                <p class="text-slate-400 text-[10px] uppercase tracking-wider mt-0.5">Map Deployment Relations Between Agents & Clients</p>
            </div>
        </div>
        
        <div class="flex items-center gap-2">
            <span class="bg-slate-800 border border-slate-700 text-slate-300 px-3 py-1.5 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                Admin Mode
            </span>
        </div>
    </div>

    <div class="p-6 sm:p-8 space-y-8">
        <!-- LINK AGENT FORM -->
        <form method="POST" action="index.php?tab=assign_management" class="bg-slate-50 border border-slate-200 p-6 rounded-2xl shadow-sm transition-all">
            <div class="flex items-center gap-2 border-b border-slate-200/80 pb-3 mb-5">
                <i data-lucide="link-2" class="w-4 h-4 text-[#e07243]"></i>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Connect Client & Agent Relationship</h3>
            </div>

            <!-- UPDATED FORM GRID: 4-Column Layout with Client Tenure Start Date & Scenario Weights -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5 items-end">
                <!-- 1. Target Client Selection -->
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Target Client</label>
                    <div class="relative w-full">
                        <select name="client_id" class="w-full border border-slate-200 p-3 pr-10 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm cursor-pointer appearance-none shadow-sm" required>
                            <option value="">-- Select Client --</option>
                            <?php 
                            if ($clients) {
                                $clients->data_seek(0);
                                while($c = $clients->fetch_assoc()):
                            ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['agent_name']) ?></option>
                            <?php 
                                endwhile; 
                            }
                            ?>
                        </select>
                        <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-4 h-4"></i>
                        </div>
                    </div>
                </div>

                <!-- 2. Assign Agent Selection -->
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Assign Agent</label>
                    <div class="relative w-full">
                        <select name="agent_id" class="w-full border border-slate-200 p-3 pr-10 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm cursor-pointer appearance-none shadow-sm" required>
                            <option value="">-- Select Agent --</option>
                            <?php 
                            if ($linkAvailableAgents) {
                                $linkAvailableAgents->data_seek(0);
                                while($a = $linkAvailableAgents->fetch_assoc()): 
                            ?>
                                    <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['name']) ?></option>
                            <?php 
                                endwhile; 
                            }
                            ?>
                        </select>
                        <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-4 h-4"></i>
                        </div>
                    </div>
                </div>

                <!-- 3. Client Tenure Start Date -->
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Client Tenure Start Date</label>
                    <input type="date" name="client_start_date" value="" class="w-full border border-slate-200 p-3 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm shadow-sm cursor-pointer" />
                </div>

                <!-- 4. Assigned Hours & Scenario Weight Option -->
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Assigned Hours & Rating Weight</label>
                    <div class="relative w-full">
                        <select name="assigned_hours" class="w-full border border-slate-200 p-3 pr-10 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm cursor-pointer appearance-none shadow-sm" required>
                            <option value="1.00">1 Hr with Client (20% Weight)</option>
                            <option value="2.00">2 Hrs with Client (30% Weight)</option>
                            <option value="3.00">3 Hrs with Client (40% Weight)</option>
                            <option value="4.00">4 Hrs with Client (50% Weight)</option>
                            <option value="5.00">5 Hrs with Client (60% Weight)</option>
                            <option value="6.00">6 Hrs with Client (70% Weight)</option>
                            <option value="7.00">7 Hrs with Client (80% Weight)</option>
                            <option value="8.00" selected>8 Hrs with Client (100% Weight)</option>
                        </select>
                        <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-4 h-4"></i>
                        </div>
                    </div>
                </div>

                <!-- Submit Button Block -->
                <div class="md:col-span-2 lg:col-span-4 mt-2">
                    <button type="submit" name="assign_agent" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white py-3.5 rounded-xl font-bold uppercase tracking-wider text-xs transition-all active:scale-[0.99] shadow-md shadow-orange-500/20 border-b-2 border-[#f4d068] flex items-center justify-center gap-2 group cursor-pointer">
                        <i data-lucide="link-2" class="w-4 h-4 group-hover:rotate-45 transition-transform duration-200"></i> Create Connection Link
                    </button>
                </div>
            </div>
        </form>

        <!-- ACTIVE GROUPS SECTION HEADER & SEARCH -->
        <div class="space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div class="flex items-center gap-2">
                    <i data-lucide="layers" class="w-4 h-4 text-[#e07243]"></i>
                    <h3 class="font-extrabold text-slate-800 uppercase text-xs tracking-wider">Active Assignment Groups</h3>
                </div>

                <div class="flex items-center gap-3">
                    <div class="relative min-w-[220px]">
                        <input type="text" id="assignmentSearchInput" placeholder="Filter groups or agents..." class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#e07243] transition-all">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
                    </div>
                    <span class="bg-orange-50 border border-orange-200/60 text-[#e07243] text-[10px] px-3 py-1.5 rounded-xl font-bold uppercase tracking-wider hidden sm:inline-block flex-shrink-0">Live Mappings</span>
                </div>
            </div>

            <!-- GROUPS GRID -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5" id="assignmentGroupsGrid">
                <?php if (empty($grouped_mappings)): ?>
                    <div class="lg:col-span-2 text-center py-16 bg-slate-50/50 rounded-2xl border border-dashed border-slate-200/80 flex flex-col items-center gap-2">
                        <i data-lucide="unplug" class="w-8 h-8 text-slate-300"></i>
                        <p class="text-slate-400 font-bold uppercase text-[10px] tracking-wide">No active client-agent links found inside directory maps.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($grouped_mappings as $clientGroup): 
                        $agentListString = implode(' ', array_column($clientGroup['agents'], 'agent_name'));

                        if (!$agentListString == '') :
                    ?>
                        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden flex flex-col hover:border-orange-300 transition-all client-group-card" 
                             data-client-id="<?= htmlspecialchars($clientGroup['client_id']) ?>"
                             data-search-text="<?= strtolower(htmlspecialchars($clientGroup['full_name'] . ' ' . $agentListString)) ?>">
                            
                            <div class="bg-slate-50 px-5 py-3.5 border-b border-slate-200/60 flex justify-between items-center gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-7 h-7 rounded-lg bg-slate-200/70 text-slate-700 font-extrabold text-[11px] flex items-center justify-center uppercase flex-shrink-0">
                                        <?= substr($clientGroup['full_name'], 0, 1) ?>
                                    </div>
                                    <span class="font-bold text-slate-800 uppercase text-xs tracking-wide truncate client-title-string"><?= htmlspecialchars($clientGroup['full_name']) ?></span>
                                </div>
                                <span class="text-[10px] bg-[#0b0d17] text-white px-2.5 py-0.5 rounded-md font-bold shadow-sm flex-shrink-0"><?= count($clientGroup['agents']) ?></span>
                            </div>

                            <div class="p-2 flex-1">
                                <ul class="space-y-1">
                                    <?php foreach ($clientGroup['agents'] as $agent): 
                                        // Compute Tenure formatted display string
                                        $cStartDate = $agent['client_start_date'] ?? null;
                                        $tenureFormatted = 'New';
                                        if (!empty($cStartDate) && $cStartDate !== '0000-00-00') {
                                            $sObj = new DateTime($cStartDate);
                                            $nObj = new DateTime();
                                            $diff = $sObj->diff($nObj);
                                            $tenureFormatted = ($diff->y > 0 ? $diff->y . 'y ' : '') . $diff->m . 'm';
                                        }
                                        $assignedHoursVal = (float)($agent['assigned_hours'] ?? 4.00);
                                        $weightPctVal = (float)($agent['weight_percentage'] ?? 50.00);
                                    ?>
                                        <li class="agent-item-row group flex justify-between items-center px-4 py-2.5 rounded-xl hover:bg-orange-50/40 transition-colors gap-4">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <span class="text-xs font-semibold text-slate-700 group-hover:text-[#e07243] transition-colors truncate"><?= htmlspecialchars($agent['agent_name']) ?></span>
                                                <span class="text-[9px] bg-orange-50 text-[#e07243] border border-orange-200/50 font-bold px-1.5 py-0.5 rounded flex-shrink-0"><?= $weightPctVal ?>% Wt</span>
                                                <span class="text-[10px] text-slate-400 font-semibold flex-shrink-0">(<?= $tenureFormatted ?>)</span>
                                            </div>
                                            <a href="index.php?tab=assign_management&remove_mapping_id=<?= $agent['id'] ?>" 
                                               class="friendly-unlink-relation md:opacity-0 group-hover:opacity-100 text-rose-500 hover:text-rose-700 text-[10px] font-bold uppercase tracking-wider transition-all flex items-center gap-1 cursor-pointer">
                                                <i data-lucide="unlink-2" class="w-3.5 h-3.5"></i> Unlink
                                            </a>
                                        </li>
                                    <?php endforeach;?>
                                    <?php if (count($clientGroup['agents']) === 0): ?>
                                        <li class="px-4 py-3 text-center text-xs text-slate-400 italic">No agents currently linked.</li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; endforeach; ?>
                <?php endif; ?>

                <!-- EMPTY SEARCH NOTICE -->
                <div id="noAssignmentSearchNotice" class="hidden lg:col-span-2 text-center py-12 bg-slate-50 border border-dashed border-slate-200 rounded-2xl">
                    <i data-lucide="search-x" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">No matching assignment groups found</p>
                </div>
            </div>
        </div>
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
    .animate-popIn { animation: popIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
</style>

<script>
$(document).ready(function() {
    if (window.lucide) {
        lucide.createIcons();
    }

    // Dynamic Live Search Engine for Assignment Groups
    $('#assignmentSearchInput').on('keyup input', function() {
        const query = $(this).val().toLowerCase().trim();
        let visibleCount = 0;

        $('.client-group-card').each(function() {
            const text = $(this).data('search-text');
            if (!query || text.indexOf(query) > -1) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        });

        if (visibleCount === 0) {
            $('#noAssignmentSearchNotice').removeClass('hidden');
        } else {
            $('#noAssignmentSearchNotice').addClass('hidden');
        }
    });

    const urlParams = new URLSearchParams(window.location.search);
    const status = urlParams.get('status');
    
    if (status === 'duplicate_error') {
        showNotificationModal("Connection Blocked", "Protocol Exception: This relationship connection already exists inside system registry matrices.", "error");
        cleanURLParams(urlParams);
    } else if (status === 'removed') {
        showNotificationModal("Connection Terminated", "The selected account relationship connection has been safely unlinked and removed from database indexes.", "success");
        cleanURLParams(urlParams);
    } else if (status === 'success') {
        showNotificationModal("Link Success", "The deployment relation parameters have been successfully mapped and committed to system storage registers.", "success");
        cleanURLParams(urlParams);
    }

    function cleanURLParams(paramsObj) {
        if (window.history.replaceState) {
            paramsObj.delete('status');
            let cleanUrl = window.location.pathname + (paramsObj.toString() ? '?' + paramsObj.toString() : '');
            window.history.replaceState(null, '', cleanUrl);
        }
    }

    // Dynamic focus highlighting matching target dropdown selections to respective grid view groups
    // $('select[name="client_id"]').on('change', function() {
    //     const activeClientId = $(this).val();
    //     $('.client-group-card').removeClass('ring-2 ring-[#e07243] border-[#e07243] bg-orange-50/10');
        
    //     if(activeClientId) {
    //         const matchedCard = $(`.client-group-card[data-client-id="${activeClientId}"]`);
    //         if(matchedCard.length) {
    //             matchedCard.addClass('ring-2 ring-[#e07243] border-[#e07243] bg-orange-50/10');
    //             matchedCard[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    //         }
    //     }
    // });

    $(document).on('click', '.friendly-unlink-relation', function(e) {
        e.preventDefault();
        const targetUrl = $(this).attr('href');
        
        showNotificationModal(
            "Terminate Assignment Link", 
            "Are you completely sure you want to drop this deployment relationship rule? This action will break evaluation routing dependencies tied to this client node.", 
            "error", 
            function() {
                window.location.href = targetUrl;
            }
        );
    });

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
</script>