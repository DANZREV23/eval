<?php

/**
 * ClientManager.php
 * Controller-led Logic handling for Questions
 */

// NEW SAVE EDIT ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_edit'])) {
    $editUserId = $_POST['edit_user_id'];
    $full_name = $_POST['first_name'] . ' ' . $_POST['middle_name'] . ' ' . $_POST['last_name'];
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'];
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $position = $_POST['position'];
    $role = 'Client'; 
    $date_hired = '2007-01-01'; 

    if ($app->editAdminUser($conn, $editUserId, $full_name, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired)) {
        echo "<script>window.location.href='index.php?tab=clients&status=updated';</script>";
        exit;
    }
}

// 2. DELETE ACTION
if (isset($_GET['delete_user_id'])) {
    if ($app->deleteUser($conn, $_GET['delete_user_id'])) {
        echo "<script>window.location.href='index.php?tab=clients&status=deleted';</script>";
        exit;
    } else {
        echo "<script>window.location.href='index.php?tab=clients&status=purge_denied';</script>";
        exit;
    }
}

$usersResult = $app->getAllClients($conn);
$grouped_mappings = $app->getGroupedAssignments($conn);
?>

<div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
    <!-- HEADER BAR -->
    <div class="bg-slate-900 p-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-b border-slate-800">
        <div class="flex items-center gap-3">
            <span class="bg-[#e07243]/20 text-[#e07243] p-2.5 rounded-xl border border-[#e07243]/30 shadow-inner">
                <i data-lucide="building-2" class="w-5 h-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-bold text-white tracking-tight">List of Clients</h2>
                <p class="text-slate-400 text-[10px] uppercase tracking-wider mt-0.5">Manage External Corporate Accounts</p>
            </div>
        </div>
        
        <div class="flex items-center gap-2">
            <span class="bg-slate-800 border border-slate-700 text-slate-300 px-3 py-1.5 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                Admin Mode
            </span>
        </div>
    </div>

    <div class="p-6 sm:p-8 space-y-6">
        <!-- ADD CLIENT FORM -->
        <form method="POST" id="clientAddForm" class="bg-slate-50 border border-slate-200 p-6 rounded-2xl shadow-sm transition-all">
            <div class="flex items-center gap-2 border-b border-slate-200/80 pb-3 mb-5">
                <i data-lucide="user-plus" class="w-4 h-4 text-[#e07243]"></i>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Onboard New Client Account</h3>
            </div>

            <input type="hidden" name="role" value="Client">
            <div class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                <div class="md:col-span-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Client Name</label>
                    <input name="name" placeholder="Name" class="w-full border border-slate-200 p-2.5 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all text-sm font-semibold text-slate-700 shadow-sm" required />
                </div>

                <div class="md:col-span-1">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Company</label>
                    <input name="position" placeholder="e.g., Company Name" class="w-full border border-slate-200 p-2.5 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all text-sm font-semibold text-slate-700 shadow-sm" required />
                </div>

                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide">Email</label>
                    <input name="email" type="email" placeholder="client@company.com" class="w-full border border-slate-200 p-2.5 rounded-xl bg-white outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] transition-all text-sm font-semibold text-slate-700 shadow-sm" required />
                </div>
                
                <div class="md:col-span-1">
                    <div class="flex gap-2">
                        <button name="add_user" id="add-user-btn" type="submit" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white py-2.5 px-4 rounded-xl font-bold transition-all active:scale-[0.98] shadow-md shadow-orange-500/20 border-b-2 border-[#f4d068] flex items-center justify-center cursor-pointer">
                            <i data-lucide="plus" class="w-5 h-5"></i>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- TABLE TOOLBAR & SEARCH -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2">
            <div class="flex items-center gap-2">
                <i data-lucide="users" class="w-4 h-4 text-[#e07243]"></i>
                <h3 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Registered Corporate Clients</h3>
            </div>
            
            <div class="relative min-w-[240px]">
                <input type="text" id="clientSearchInput" placeholder="Search clients, company, or agents..." class="w-full pl-9 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#e07243] transition-all">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
            </div>
        </div>

        <!-- CLIENTS TABLE -->
        <div class="overflow-x-auto rounded-2xl border border-slate-200/80 shadow-sm">
            <table class="w-full border-separate border-spacing-0" id="clientsTable">
                <thead>
                    <tr class="bg-slate-50 text-slate-500 font-bold text-[10px] uppercase tracking-wider">
                        <th class="w-[28%] p-4 text-left border-b border-slate-200/80">Client Information</th>
                        <th class="p-4 text-left border-b border-slate-200/80">Company</th>
                        <th class="w-[38%] p-4 text-left border-b border-slate-200/80">Assigned Agents</th>
                        <th class="p-4 text-center border-b border-slate-200/80">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <?php foreach ($grouped_mappings as $clientGroup): ?>
                        <tr class="client-row hover:bg-orange-50/20 transition-colors group" data-search-text="<?= strtolower(htmlspecialchars($clientGroup['full_name'] . ' ' . $clientGroup['email'] . ' ' . $clientGroup['company'] . ' ' . implode(' ', array_column($clientGroup['agents'], 'agent_name')))) ?>">
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200/70 text-slate-600 font-extrabold text-xs flex items-center justify-center uppercase group-hover:bg-[#e07243] group-hover:text-white group-hover:border-[#f4d068] transition-all flex-shrink-0">
                                        <?= substr($clientGroup['full_name'], 0, 1) ?>
                                    </div>
                                    <div class="flex flex-col min-w-0">
                                        <span class="text-sm font-bold text-slate-800 group-hover:text-[#e07243] transition-colors truncate"><?= htmlspecialchars($clientGroup['full_name']) ?></span>
                                        <span class="text-xs text-slate-400 font-medium truncate"><?= htmlspecialchars($clientGroup['email']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td class="p-4">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold bg-slate-100 px-3 py-1 border border-slate-200/60 rounded-lg text-slate-700">
                                    <i data-lucide="building" class="w-3 h-3 text-slate-400"></i>
                                    <?= htmlspecialchars($clientGroup['company']) ?>
                                </span>
                            </td>
                            <td class="p-4">
                                <div class="flex flex-wrap items-center gap-1">
                                    <?php 
                                    $totalAgents = count($clientGroup['agents']);
                                    $currentIndex = 0;

                                    foreach ($clientGroup['agents'] as $agent): 
                                        $currentIndex++;
                                    ?>
                                        <span class="text-xs font-semibold <?= ($agent['role'] ?? 'Agent') === 'Agent' ? 'text-slate-600' : 'text-amber-600 font-bold' ?>">
                                            <?= htmlspecialchars($agent['agent_name']) ?>
                                        </span>
                                        <?php if ($currentIndex < $totalAgents): ?>
                                            <span class="text-slate-300 font-medium mr-1">,</span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if ($totalAgents === 0): ?>
                                        <span class="text-xs text-slate-400 italic flex items-center gap-1">
                                            <i data-lucide="minus-circle" class="w-3 h-3"></i> No agents linked
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="p-4 text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <button
                                        type="button"
                                        onclick='openEditModal(<?= json_encode($clientGroup) ?>)'
                                        class="p-2 text-slate-500 hover:text-[#e07243] hover:bg-orange-50 rounded-xl transition-all border border-transparent hover:border-orange-200 cursor-pointer"
                                        title="Edit Client Information">
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>

                                    <?php if ($clientGroup['client_id'] != $app->user['id']): ?>
                                        <a href="index.php?tab=clients&delete_user_id=<?= $clientGroup['client_id'] ?>"
                                           class="friendly-delete-client p-2 text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-xl transition-all border border-transparent hover:border-rose-200 cursor-pointer"
                                           title="Purge Client Account">
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- EMPTY SEARCH RESULTS NOTICE -->
            <div id="noClientSearchNotice" class="hidden p-12 text-center bg-slate-50">
                <i data-lucide="search-x" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">No matching clients found</p>
            </div>
        </div>
    </div>
</div>

<!-- EDIT CLIENT MODAL -->
<div id="editUserModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden border border-slate-200/60 max-h-[92vh] flex flex-col animate-fade-in animate-popIn">
        <div class="bg-slate-900 p-5 text-white flex justify-between items-center border-b border-slate-800 flex-shrink-0">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2">
                <i data-lucide="user-cog" class="w-4 h-4 text-[#e07243]"></i> Update Client Identity
            </h3>
            <button onclick="closeEditModal()" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        
        <form method="POST" class="p-6 space-y-4 overflow-y-auto flex-1 text-slate-700">
            <input type="hidden" name="edit_user_id" id="edit_id">
            
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-2">First Name</label>
                <input name="first_name" id="edit_first_name" class="w-full border border-slate-200 p-2.5 rounded-xl bg-slate-50 font-semibold text-sm outline-none focus:bg-white focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 transition-all" required>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-2">Middle Name</label>
                <input name="middle_name" id="edit_middle_name" class="w-full border border-slate-200 p-2.5 rounded-xl bg-slate-50 font-semibold text-sm outline-none focus:bg-white focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 transition-all">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-2">Last Name</label>
                <input name="last_name" id="edit_last_name" class="w-full border border-slate-200 p-2.5 rounded-xl bg-slate-50 font-semibold text-sm outline-none focus:bg-white focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 transition-all" required>
            </div>
            
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-2">Company / Corporate Assignment</label>
                <input name="position" id="edit_position" class="w-full border border-slate-200 p-2.5 rounded-xl bg-slate-50 font-semibold text-sm outline-none focus:bg-white focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 transition-all" required>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-2">Email Address</label>
                <input name="email" type="email" id="edit_email" class="w-full border border-slate-200 p-2.5 rounded-xl bg-slate-50 font-semibold text-sm outline-none focus:bg-white focus:border-[#e07243] focus:ring-4 focus:ring-orange-500/10 transition-all" required>
            </div>

            <button name="save_edit" type="submit" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white py-3.5 rounded-xl font-bold uppercase text-xs tracking-wider shadow-md shadow-orange-500/20 border-b-2 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 cursor-pointer">
                <i data-lucide="save" class="w-4 h-4"></i> Save Profile Details
            </button>
        </form>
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

    // Live search filter for client table rows
    $('#clientSearchInput').on('keyup input', function() {
        const query = $(this).val().toLowerCase().trim();
        let visibleCount = 0;

        $('.client-row').each(function() {
            const text = $(this).data('search-text');
            if (!query || text.indexOf(query) > -1) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        });

        if (visibleCount === 0) {
            $('#noClientSearchNotice').removeClass('hidden');
        } else {
            $('#noClientSearchNotice').addClass('hidden');
        }
    });

    // Capture explicit routing flags from index parameters to throw modern alerts
    const urlParams = new URLSearchParams(window.location.search);
    const status = urlParams.get('status');
    
    if (status === 'purge_denied') {
        showNotificationModal("Access Denied", "Security Protocol Exception: You cannot delete your own active administrative session profile from the live database system context.", "error");
        cleanURLParams(urlParams);
    } else if (status === 'deleted') {
        showNotificationModal("Client Deleted", "The selected client corporate account profile has been successfully deleted from system storage registries.", "success");
        cleanURLParams(urlParams);
    } else if (status === 'updated') {
        showNotificationModal("Profile successfully updated", "", "success");
        cleanURLParams(urlParams);
    }

    function cleanURLParams(paramsObj) {
        if (window.history.replaceState) {
            paramsObj.delete('status');
            let cleanUrl = window.location.pathname + (paramsObj.toString() ? '?' + paramsObj.toString() : '');
            window.history.replaceState(null, '', cleanUrl);
        }
    }

    // Custom Interceptor for Client Deletions
    $(document).on('click', '.friendly-delete-client', function(e) {
        e.preventDefault();
        const targetUrl = $(this).attr('href');
        
        showNotificationModal(
            "Confirm Account Deletion", 
            "Are you completely sure you want to drop this client corporate registry profile? This will break any dynamic active mappings mapped to database agents.", 
            "error", 
            function() {
                window.location.href = targetUrl;
            }
        );
    });

    // Onboarding Client Interception Routine
    $('#add-user-btn').on('click', function(e) {
        e.preventDefault(); 
        
        const targetForm = $('#clientAddForm');
        if(!targetForm[0].checkValidity()) {
            targetForm[0].reportValidity();
            return;
        }

        const formData = new FormData(targetForm[0]); 
        const formObject = Object.fromEntries(formData);
        const btn = $(this);
        
        btn.prop('disabled', true).html('<i data-lucide="loader-2" class="w-5 h-5 animate-spin"></i>');
        if (window.lucide) lucide.createIcons();

        $.ajax({
            url: 'api/save_client.php',
            type: 'POST',
            data: formObject, 
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    showNotificationModal("Connection Success", res.message, "success");
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i data-lucide="plus" class="w-5 h-5"></i>');
                if (window.lucide) lucide.createIcons();
                
                let errorMsg = "An unexpected server fault occurred.";
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    errorMsg = xhr.responseJSON.message;
                }
                showNotificationModal("Adding Client Rejected", errorMsg, "error");
            }
        });
    });
});

function openEditModal(user) {
    document.getElementById('edit_id').value = user.client_id;
    document.getElementById('edit_first_name').value = user.first_name || '';
    document.getElementById('edit_middle_name').value = user.middle_name || '';
    document.getElementById('edit_last_name').value = user.last_name || '';
    document.getElementById('edit_email').value = user.email || '';
    document.getElementById('edit_position').value = user.company || '';
    
    $('#editUserModal').removeClass('hidden');
    if (window.lucide) lucide.createIcons();
}

function closeEditModal() {
    document.getElementById('editUserModal').classList.add('hidden');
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
            $("#notificationButtonText").text("Proceed & Delete");
            $("#notificationCancelBtn").removeClass("hidden");
        } else {
            $("#notificationButtonText").text("Acknowledge Message");
            $("#notificationCancelBtn").addClass("hidden");
        }
    }
    if (window.lucide) lucide.createIcons();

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

window.onclick = function(event) {
    let modal = document.getElementById('editUserModal');
    if (event.target == modal) closeEditModal();
}
</script>