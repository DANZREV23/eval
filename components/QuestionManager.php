<?php
/**
 * QuestionManager.php
 * Controller-led Logic handling for Questions
 */

$editData = null;
if (isset($_GET['edit_id'])) {
    $editData = $app->getQuestionById($conn, $_GET['edit_id']);
}

// 1. ADD / UPDATE ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_question'])) {
    $qText = trim($_POST['question_text']);
    $tRole = $_POST['target_role'];
    $qDesc = trim($_POST['description']);
    $qId   = $_POST['question_id'] ?? null;

    if (!empty($qText)) {
        $success = false;
        if ($qId) {
            $success = $app->updateQuestion($conn, $qId, $qText, $tRole, $qDesc);
            $status = "updated";
        } else {
            $success = $app->addQuestion($conn, $qText, $tRole, $qDesc);
            $status = "added";
        }

        if ($success) {
            if (ob_get_length()) ob_clean(); 
            header("Location: index.php?tab=questions&status=$status");
            echo "<script>window.location.href='index.php?tab=questions&status=$status';</script>";
            exit;
        }
    }
}

// 2. DELETE ACTION
if (isset($_GET['delete_id']) && isset($_GET['tab']) && $_GET['tab'] === 'questions') {
    if ($app->deleteQuestion($conn, $_GET['delete_id'])) {
        if (ob_get_length()) ob_clean();
        header("Location: index.php?tab=questions&status=deleted");
        echo "<script>window.location.href='index.php?tab=questions&status=deleted';</script>";
        exit;
    }
}

$questions = $app->getAllQuestions($conn, $qmanager = true);
?>

<div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
    <!-- HEADER BAR -->
    <div class="bg-slate-900 p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b border-slate-800">
        <div class="flex items-center gap-3">
            <span class="bg-[#e07243]/20 text-[#e07243] p-2.5 rounded-xl border border-[#e07243]/30 shadow-inner">
                <i data-lucide="sliders-horizontal" class="w-5 h-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-bold text-white tracking-tight">Criteria Configuration</h2>
                <p class="text-slate-400 text-[10px] uppercase tracking-wider mt-0.5">Define Evaluation Metrics & Core Skills</p>
            </div>
        </div>
        
        <div class="flex items-center gap-2">
            <span class="bg-slate-800 border border-slate-700 text-slate-300 px-3 py-1.5 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full <?= $editData ? 'bg-amber-400 animate-pulse' : 'bg-emerald-400' ?>"></span>
                <?= $editData ? 'Editing Mode' : 'Admin Mode' ?>
            </span>
        </div>
    </div>

    <div class="p-6 sm:p-8 space-y-8">
        <?php if(isset($_GET['status'])): ?>
            <div class="p-4 rounded-xl text-xs font-bold uppercase tracking-wide flex items-center justify-between gap-2.5 border transition-all animate-fade-in <?= $_GET['status'] === 'deleted' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="<?= $_GET['status'] === 'deleted' ? 'alert-octagon' : 'check-circle' ?>" class="w-4 h-4 flex-shrink-0"></i>
                    <span><?= strtoupper($_GET['status']) ?>: Action successfully committed to registry.</span>
                </div>
                <button type="button" onclick="$(this).parent().fadeOut();" class="text-current opacity-60 hover:opacity-100 p-1">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
        <?php endif; ?>

        <!-- CREATION / EDIT FORM -->
        <form method="POST" action="index.php?tab=questions" class="bg-slate-50 border <?= $editData ? 'border-orange-300 ring-2 ring-orange-500/10' : 'border-slate-200' ?> p-6 rounded-2xl relative shadow-sm transition-all">
            
            <div class="flex items-center justify-between border-b border-slate-200/80 pb-4 mb-6">
                <div class="flex items-center gap-2">
                    <i data-lucide="<?= $editData ? 'edit-3' : 'plus-circle' ?>" class="w-4 h-4 text-[#e07243]"></i>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                        <?= $editData ? 'Update Task Details' : 'Save New Task' ?>
                    </h3>
                </div>
                <?php if($editData): ?>
                    <a href="index.php?tab=questions" class="inline-flex items-center gap-1 bg-white border border-rose-200 text-rose-600 hover:bg-rose-50 px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider transition-all shadow-sm">
                        <i data-lucide="x" class="w-3 h-3"></i> Cancel Edit
                    </a>
                <?php endif; ?>
            </div>

            <?php if($editData): ?>
                <input type="hidden" name="question_id" value="<?= $editData['id'] ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Skill / Question Text</label>
                    <input 
                        type="text"
                        name="question_text"
                        value="<?= htmlspecialchars($editData['question_text'] ?? '') ?>"
                        required
                        class="w-full border border-slate-200 p-3 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm shadow-sm"
                        placeholder="e.g., Technical Knowledge"
                    />
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Evaluator Protocol</label>
                    <div class="relative w-full">
                        <select name="target_role" class="w-full border border-slate-200 p-3 pr-10 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all font-semibold text-slate-700 text-sm appearance-none cursor-pointer shadow-sm">
                            <?php $roles = ['All', 'HR', 'Supervisor', 'Client', 'Custom Task']; 
                            foreach($roles as $role): ?>
                                <option value="<?= $role ?>" <?= (isset($editData['target_role']) && $editData['target_role'] == $role) ? 'selected' : '' ?>>
                                    <?= $role === 'All' ? 'Everyone (Global)' : $role . ' Only' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none text-slate-400">
                            <i data-lucide="chevron-down" class="w-4 h-4"></i>
                        </div>
                    </div>
                </div>
                <div class="md:col-span-3">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Description / Instructions</label>
                    <textarea 
                        name="description" 
                        rows="2"
                        class="w-full border border-slate-200 p-3 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all text-xs font-medium text-slate-600 leading-relaxed shadow-sm placeholder:text-slate-300"
                        placeholder="Briefly describe what the evaluator should look for when scoring this skill..."
                    ><?= htmlspecialchars($editData['description'] ?? '') ?></textarea>
                </div>
                <div class="md:col-span-3">
                    <!-- 🔥 UPDATED MAIN ACTION BUTTON TO ORANGE THEME -->
                    <button type="submit" name="save_question" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white py-3.5 rounded-xl font-bold uppercase tracking-wider text-xs transition-all active:scale-[0.99] flex items-center justify-center gap-2 shadow-lg shadow-orange-500/20 border-b-2 border-[#f4d068] group cursor-pointer">
                        <i data-lucide="<?= $editData ? 'save' : 'plus-circle' ?>" class="w-4 h-4 group-hover:scale-110 transition-transform"></i>
                        <span><?= $editData ? 'Save Changes' : 'Deploy New Task' ?></span>
                    </button>
                </div>
            </div>
        </form>

        <!-- LIBRARY FILTER & SEARCH CONTROLS -->
        <div class="space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-slate-100 pb-3">
                <div class="flex items-center gap-2">
                    <i data-lucide="library" class="w-4 h-4 text-[#e07243]"></i>
                    <h3 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Active Criteria Library</h3>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    <!-- ROLE TABS FILTER -->
                    <div class="flex items-center bg-slate-100 p-1 rounded-xl border border-slate-200/80 overflow-x-auto" id="roleFilterTabs">
                        <button type="button" data-filter="all" class="criteria-tab-btn px-3 py-1.5 rounded-lg text-[10px] font-extrabold uppercase tracking-wider bg-white text-slate-800 shadow-sm transition-all cursor-pointer">All</button>
                        <button type="button" data-filter="HR" class="criteria-tab-btn px-3 py-1.5 rounded-lg text-[10px] font-extrabold uppercase tracking-wider text-slate-500 hover:text-slate-800 transition-all cursor-pointer">HR</button>
                        <button type="button" data-filter="Supervisor" class="criteria-tab-btn px-3 py-1.5 rounded-lg text-[10px] font-extrabold uppercase tracking-wider text-slate-500 hover:text-slate-800 transition-all cursor-pointer">Supervisor</button>
                        <button type="button" data-filter="Client" class="criteria-tab-btn px-3 py-1.5 rounded-lg text-[10px] font-extrabold uppercase tracking-wider text-slate-500 hover:text-slate-800 transition-all cursor-pointer">Client</button>
                        <button type="button" data-filter="Custom Task" class="criteria-tab-btn px-3 py-1.5 rounded-lg text-[10px] font-extrabold uppercase tracking-wider text-slate-500 hover:text-slate-800 transition-all cursor-pointer">Custom Task</button>
                    </div>

                    <!-- SEARCH INPUT -->
                    <div class="relative min-w-[200px]">
                        <input type="text" id="criteriaSearchInput" placeholder="Search criteria..." class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#e07243] transition-all">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
                    </div>
                </div>
            </div>
            
            <!-- CRITERIA CARDS CONTAINER -->
            <div class="grid gap-3" id="criteriaListContainer">
                <?php 
                $questionCount = 0;
                while($q = $questions->fetch_assoc()): 
                    $questionCount++;
                    $role = $q['target_role'];
                    
                    // Dynamic badge styling based on target role
                    $badgeStyle = "bg-slate-100 text-slate-700 border-slate-200";
                    if ($role === 'HR') $badgeStyle = "bg-purple-50 text-purple-700 border-purple-200";
                    elseif ($role === 'Supervisor') $badgeStyle = "bg-amber-50 text-amber-700 border-amber-200";
                    elseif ($role === 'Client') $badgeStyle = "bg-emerald-50 text-emerald-700 border-emerald-200";
                    elseif ($role === 'Custom Task') $badgeStyle = "bg-sky-50 text-sky-700 border-sky-200";
                ?>
                    <div class="criterion-card group flex flex-col md:flex-row justify-between items-start md:items-center p-4 sm:p-5 border border-slate-200/80 rounded-2xl bg-white hover:border-orange-300 hover:shadow-md transition-all gap-4"
                         data-role="<?= htmlspecialchars($role) ?>"
                         data-search-text="<?= strtolower(htmlspecialchars($q['question_text'] . ' ' . $q['description'] . ' ' . $role)) ?>">
                        
                        <div class="flex-1 min-w-0 space-y-1">
                            <div class="flex items-center flex-wrap gap-2">
                                <span class="text-[9px] font-extrabold border px-2.5 py-0.5 rounded-md uppercase tracking-wider flex items-center gap-1.5 <?= $badgeStyle ?>">
                                    <i data-lucide="user-check" class="w-3 h-3"></i> Target: <?= htmlspecialchars($role) ?>
                                </span>
                                <span class="text-[10px] text-slate-400 font-bold tracking-wide">ID: #<?= $q['id'] ?></span>
                            </div>
                            
                            <h4 class="text-sm font-bold text-slate-800 group-hover:text-[#e07243] transition-colors break-words pt-1">
                                <?= htmlspecialchars($q['question_text']) ?>
                            </h4>
                            
                            <?php if(!empty($q['description'])): ?>
                                <p class="text-xs text-slate-500 leading-relaxed font-medium pt-0.5"><?= htmlspecialchars($q['description']) ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="flex items-center gap-2 self-end md:self-center flex-shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-slate-100 w-full md:w-auto justify-end">
                            <a href="index.php?tab=questions&edit_id=<?= $q['id'] ?>" class="inline-flex items-center gap-1.5 px-3 py-2 text-slate-500 hover:text-[#e07243] hover:bg-orange-50 rounded-xl text-xs font-bold transition-all border border-slate-200/60 hover:border-orange-200 shadow-sm" title="Edit Metrics Row">
                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                <span>Edit</span>
                            </a>
                            <a href="index.php?tab=questions&delete_id=<?= $q['id'] ?>" class="friendly-delete-criterion inline-flex items-center gap-1.5 px-3 py-2 text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-xl text-xs font-bold transition-all border border-slate-200/60 hover:border-rose-200 shadow-sm" title="Purge Record">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                <span>Delete</span>
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>

                <!-- EMPTY SEARCH/FILTER STATE -->
                <div id="emptyCriteriaNotice" class="hidden p-12 text-center bg-slate-50 border border-dashed border-slate-200 rounded-2xl">
                    <i data-lucide="search-x" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">No matching criteria found</p>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-200/60 p-6 sm:p-8 text-center animate-fade-in animate-popIn">
        <div id="notificationIconContainer" class="w-14 h-14 bg-rose-50 text-rose-500 border border-rose-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon"><i data-lucide="alert-triangle" class="w-6 h-6"></i></span>
        </div>
        
        <h3 id="notificationTitle" class="text-slate-800 font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2"></p>
        
        <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 w-full">
            <button type="button" id="notificationButtonText" class="w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all shadow-md active:scale-95 cursor-pointer border-b-2 border-[#f4d068]">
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

    // Dynamic Client-side Filtering & Search Engine
    let activeRoleFilter = 'all';

    function filterCriteriaList() {
        const query = $('#criteriaSearchInput').val().toLowerCase().trim();
        let visibleCount = 0;

        $('.criterion-card').each(function() {
            const cardRole = $(this).data('role');
            const searchText = $(this).data('search-text');

            const matchesRole = (activeRoleFilter === 'all') || (cardRole === activeRoleFilter);
            const matchesSearch = !query || searchText.indexOf(query) > -1;

            if (matchesRole && matchesSearch) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        });

        if (visibleCount === 0) {
            $('#emptyCriteriaNotice').removeClass('hidden');
        } else {
            $('#emptyCriteriaNotice').addClass('hidden');
        }
    }

    // Role Tab Handler
    $('.criteria-tab-btn').on('click', function() {
        $('.criteria-tab-btn')
            .removeClass('bg-white text-slate-800 shadow-sm')
            .addClass('text-slate-500 hover:text-slate-800');
        
        $(this)
            .removeClass('text-slate-500 hover:text-slate-800')
            .addClass('bg-white text-slate-800 shadow-sm');

        activeRoleFilter = $(this).data('filter');
        filterCriteriaList();
    });

    // Real-time Search Handler
    $('#criteriaSearchInput').on('keyup input', function() {
        filterCriteriaList();
    });

    // Friendly Intercept for Deleting Criteria Elements
    $(document).on('click', '.friendly-delete-criterion', function(e) {
        e.preventDefault();
        const targetUrl = $(this).attr('href');
        
        showNotificationModal(
            "Confirm Deletion", 
            "Are you entirely sure you want to permanently drop this calculation metric row task? Active scorecards tied to this rule map context dynamically.", 
            "error", 
            function() {
                window.location.href = targetUrl;
            }
        );
    });

    // Core Framework Modal Utility Engine Definition Wrapper Layer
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
                $("#notificationButtonText").text("Proceed & Delete");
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