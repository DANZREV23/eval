<?php
// LissOfEmployee.php

// 1. SAVE EDIT ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_employee'])) {
    $edit_id = $_POST['edit_user_id'];
    $emailstring = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $fullName = trim($_POST['first_name'] . ' ' . $_POST['last_name']);

    // 1. Defensively check if the email belongs to ANOTHER user account before running the update
    $emailCheck = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
    $emailCheck->bind_param("si", $emailstring, $edit_id);
    $emailCheck->execute();
    $emailResult = $emailCheck->get_result();
    $emailCheck->close();

    if ($emailResult->num_rows > 0) {
        // Email belongs to someone else, immediately route to the denial landing spot
        echo "<script>window.location.href='index.php?tab=employee_list&status=update_denied&error=email_already_exists';</script>";
        exit;
    }

    // 2. Proceed with the update safely if no duplicate email conflict is detected
    $userUpdatedSuccess = $app->editUser(
        $conn,
        $edit_id,
        $_POST['employee_id'],
        $_POST['agent_supervisor'],
        $_POST['first_name'],
        $_POST['middle_name'],
        $_POST['last_name'],
        $emailstring,
        $_POST['position'],
        $_POST['date_hired'],
        $_POST['client_project'] ?? null,
        $fullName
    );

    if (is_array($userUpdatedSuccess) && isset($userUpdatedSuccess['success']) && $userUpdatedSuccess['success'] === true) {
        echo "<script>window.location.href='index.php?tab=employee_list&status=updated';</script>";
        exit; 
    } else {
        echo "<script>window.location.href='index.php?tab=employee_list&status=update_denied';</script>";
        exit; 
    }
}

// 2. UPDATED DELETE ACTION
if (isset($_GET['delete_user_id'])) {
    if ($app->deleteUser($conn, $_GET['delete_user_id'])) {
        $userId = $_SESSION['auth_user']['id'] ?? null;
        $userRole = $_SESSION['auth_user']['role'] ?? null;

        $metaData = [
            'deleted_user_id' => $_GET['delete_user_id']
        ];
        Logger::log($conn, $userId, $userRole, 'deleteUser', 'Employee Management', $userId, "Employee successfully deleted.", $metaData);

        echo "<script>window.location.href='index.php?tab=employee_list&status=deleted';</script>";
        exit;
    } else {
        echo "<script>window.location.href='index.php?tab=employee_list&status=delete_denied';</script>";
        exit;
    }
}

$usersResult = $app->getAllEmployees($conn);
$clients = $app->getUsersByRoles($conn, 'Client');
$supervisor = $app->getAllSeupervisor($conn, 'Supervisor');

$employeesList = [];
while ($row = $usersResult->fetch_assoc()) {
    $employeesList[] = $row;
}
?>

<div class="bg-white rounded-2xl shadow-xl border border-[#e2e4e9] overflow-hidden">
    <div class="bg-[#0b0d17] p-6 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 border-b border-slate-900">
        <div>
            <h2 class="text-xl font-extrabold text-white flex items-center gap-3 uppercase tracking-tight">
                <span class="bg-[#e07243]/20 text-[#e07243] p-2 rounded-xl border border-[#e07243]/10">
                    <i data-lucide="users" class="w-5 h-5"></i>
                </span>
                List of Employees
            </h2>
            <p class="text-slate-400 text-[10px] uppercase font-bold tracking-widest mt-1.5">Employee Directory System</p>
        </div>
        
        <!-- 🔥 NEW REGISTRY FILTERS FIELD: Responsive tracking search bar asset box -->
        <div class="w-full sm:w-auto flex-shrink-0">
            <div class="relative w-full sm:w-72">
                <input type="text" id="employeeSearchInput" placeholder="Search by name, position, email, hire date..." class="w-full pl-10 pr-4 py-2.5 bg-slate-800/40 border border-slate-700/60 rounded-xl text-xs focus:outline-none focus:border-[#e07243] focus:bg-slate-800 text-white font-semibold transition-all">
                <span class="absolute left-3 top-3 text-[#e07243]">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </span>
            </div>
        </div>
    </div>

    <div class="p-4 sm:p-6">
        <div class="hidden md:block overflow-x-auto rounded-xl border border-[#e2e4e9]">
            <table class="w-full border-separate border-spacing-0">
                <thead>
                    <tr class="bg-[#f0f2f5] border-b border-[#e2e4e9] text-[#565d6d]">
                        <th class="p-4 text-[10px] font-bold uppercase tracking-wider text-left border-b border-[#e2e4e9]">Name</th>
                        <th class="p-4 text-[10px] font-bold uppercase tracking-wider text-left border-b border-[#e2e4e9]">Email</th>
                        <th class="p-4 text-[10px] font-bold uppercase tracking-wider text-left border-b border-[#e2e4e9]">Position</th>
                        <th class="p-4 text-[10px] font-bold uppercase tracking-wider text-left border-b border-[#e2e4e9]">Hired Date</th>
                        <th class="p-4 text-[10px] font-bold uppercase tracking-wider text-center border-b border-[#e2e4e9]">Actions</th>
                    </tr>
                </thead>
                <tbody id="employeeTableBody" class="divide-y divide-[#e2e4e9]">
                    <?php foreach ($employeesList as $u): 
                        // 🔥 UI FEATURE: Extract initials from first word and the word after the comma
                        $nameTrimmed = trim($u['agent_name']);
                        if (strpos($nameTrimmed, ',') !== false) {
                            $commaParts = explode(',', $nameTrimmed);
                            $beforeCommaWords = preg_split('/\s+/', trim($commaParts[0]));
                            $afterCommaWords = preg_split('/\s+/', trim($commaParts[1]));
                            
                            $firstInitial = substr($beforeCommaWords[0], 0, 1);
                            $secondInitial = isset($afterCommaWords[0]) ? substr($afterCommaWords[0], 0, 1) : '';
                            $initials = strtoupper($firstInitial . $secondInitial);
                        } else {
                            $nameWords = preg_split('/\s+/', $nameTrimmed);
                            if (count($nameWords) >= 2) {
                                $initials = strtoupper(substr($nameWords[0], 0, 1) . substr(end($nameWords), 0, 1));
                            } else {
                                $initials = strtoupper(substr($nameTrimmed, 0, 2));
                            }
                        }

                        // 🔥 UI FEATURE: Consistent deterministic background color hashing based on agent name string parameters
                        $avatarColors = [
                            'bg-indigo-600 text-white border-indigo-700',
                            'bg-emerald-600 text-white border-emerald-700',
                            'bg-sky-600 text-white border-sky-700',
                            'bg-amber-600 text-white border-amber-700',
                            'bg-purple-600 text-white border-purple-700',
                            'bg-rose-600 text-white border-rose-700',
                            'bg-teal-600 text-white border-teal-700',
                            'bg-fuchsia-600 text-white border-fuchsia-700'
                        ];
                        $colorIndex = abs(crc32($nameTrimmed)) % count($avatarColors);
                        $selectedAvatarStyle = $avatarColors[$colorIndex];

                        $searchHiredDate = !empty($u['date_hired']) ? date("M d, Y", strtotime($u['date_hired'])) : '';
                    ?>
                        <!-- 🔥 ADDED METADATA ATTRS: Embedded field vectors onto lines to assist query matches seamlessly -->
                        <tr class="employee-desktop-row hover:bg-[#f0f2f5]/50 odd:bg-white even:bg-[#f0f2f5]/30 transition-colors group"
                            data-search-lastname="<?= htmlspecialchars(strtolower($u['last_name'] ?? '')) ?>"
                            data-search-position="<?= htmlspecialchars(strtolower($u['position'] ?? '')) ?>"
                            data-search-email="<?= htmlspecialchars(strtolower($u['email'] ?? '')) ?>"
                            data-search-hired="<?= htmlspecialchars(strtolower($searchHiredDate)) ?>"
                            data-search-fullname="<?= htmlspecialchars(strtolower($u['agent_name'] ?? '')) ?>">
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl <?= $selectedAvatarStyle ?> border flex items-center justify-center font-bold text-xs select-none flex-shrink-0 group-hover:scale-105 transition-transform shadow-sm">
                                        <?= $initials ?>
                                    </div>
                                    <span class="text-sm font-bold text-[#424856] group-hover:text-[#e07243] transition-colors"><?= htmlspecialchars($u['agent_name']) ?></span>
                                </div>
                            </td>
                            <td class="p-4">
                                <span class="text-xs font-medium text-slate-500 inline-flex items-center gap-2">
                                    <i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400"></i>
                                    <?= htmlspecialchars($u['email']) ?>
                                </span>
                            </td>
                            <td class="p-4">
                                <span class="px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider inline-flex items-center gap-1.5 bg-[#f0f2f5] text-[#565d6d] border border-[#e2e4e9]">
                                    <i data-lucide="briefcase" class="w-3 h-3 text-slate-500"></i>
                                    <?= !empty($u['position']) ? htmlspecialchars($u['position']) : '---' ?>
                                </span>
                            </td>
                            <td class="p-4">
                                <span class="text-xs font-semibold text-slate-500 inline-flex items-center gap-2">
                                    <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                                    <?= !empty($u['date_hired']) ? date("M d, Y", strtotime($u['date_hired'])) : '---' ?>
                                </span>
                            </td>
                            <td class="p-4 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    <!-- 🔥 NEW ACTION ICON: View Employee Modal Launcher -->
                                    <button type="button" class="view-employee-btn p-2 text-slate-400 hover:text-sky-600 hover:bg-sky-50 rounded-lg transition-all cursor-pointer" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>' title="View Employee Profile">
                                        <i data-lucide="eye" class="w-4 h-4"></i>
                                    </button>
                                    <button type="button" class="link-client-btn p-2 text-slate-400 hover:text-[#e07243] hover:bg-[#f0f2f5] rounded-lg transition-all cursor-pointer" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>' title="Link Agent to Client">
                                        <i data-lucide="link" class="w-4 h-4"></i>
                                    </button>
                                    <button type="button" class="edit-employee-btn p-2 text-slate-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-all cursor-pointer" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>' title="Edit Employee">
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>
                                    <?php if ($u['id'] != $app->user['id']): ?>
                                        <a href="index.php?tab=employee_list&delete_user_id=<?= $u['id'] ?>" class="friendly-delete-btn text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all p-2" title="Delete Employee">
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div id="employeeMobileCardsBody" class="grid grid-cols-1 gap-4 md:hidden">
            <?php if (empty($employeesList)): ?>
                <p class="text-center py-6 text-xs font-bold text-slate-400 italic">No employees found in directory.</p>
            <?php else: ?>
                <?php foreach ($employeesList as $u): 
                    $searchHiredDate = !empty($u['date_hired']) ? date("M d, Y", strtotime($u['date_hired'])) : '';
                ?>
                    <!-- 🔥 ADDED METADATA ATTRS: Embedded field vectors onto cards to assist query matches seamlessly -->
                    <div class="employee-mobile-card border border-[#e2e4e9] rounded-2xl p-5 bg-white space-y-4 shadow-sm hover:border-slate-300 transition-colors"
                        data-search-lastname="<?= htmlspecialchars(strtolower($u['last_name'] ?? '')) ?>"
                        data-search-position="<?= htmlspecialchars(strtolower($u['position'] ?? '')) ?>"
                        data-search-email="<?= htmlspecialchars(strtolower($u['email'] ?? '')) ?>"
                        data-search-hired="<?= htmlspecialchars(strtolower($searchHiredDate)) ?>"
                        data-search-fullname="<?= htmlspecialchars(strtolower($u['first_name'] . ' ' . $u['last_name'])) ?>">
                        <div>
                            <h4 class="text-sm font-bold text-[#424856] leading-tight"><?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?></h4>
                            <span class="text-xs font-medium text-slate-400 block mt-1"><?= htmlspecialchars($u['email']) ?></span>
                        </div>
                        
                        <div class="flex flex-wrap gap-2 pt-1">
                            <span class="px-2.5 py-1 rounded-md text-[9px] font-bold uppercase tracking-wider bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] flex items-center gap-1.5">
                                <i data-lucide="briefcase" class="w-3 h-3 text-slate-400"></i> <?= !empty($u['position']) ? htmlspecialchars($u['position']) : 'Unspecified' ?>
                            </span>
                            <span class="px-2.5 py-1 rounded-md text-[9px] font-bold uppercase tracking-wider bg-[#f0f2f5] border border-[#e2e4e9] text-[#565d6d] flex items-center gap-1.5">
                                <i data-lucide="calendar" class="w-3 h-3 text-slate-400"></i> <?= !empty($u['date_hired']) ? date("M d, Y", strtotime($u['date_hired'])) : '---' ?>
                            </span>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-3 flex-wrap">
                            <!-- 🔥 NEW ACTION BUTTON (MOBILE): View Employee Profile -->
                            <button type="button" class="view-employee-btn text-xs font-bold text-sky-600 bg-sky-50 px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer border border-sky-200 shadow-sm" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>'>
                                <i data-lucide="eye" class="w-3.5 h-3.5"></i> View
                            </button>
                            <button type="button" class="link-client-btn text-xs font-bold text-white bg-[#e07243] px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer shadow-sm" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>'>
                                <i data-lucide="link" class="w-3.5 h-3.5"></i> Assign
                            </button>
                            <button type="button" class="edit-employee-btn text-xs font-bold text-amber-600 bg-amber-50 px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer border border-amber-200 shadow-sm" data-user='<?= htmlspecialchars(json_encode($u), ENT_QUOTES, 'UTF-8') ?>'>
                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i> Edit
                            </button>
                            <?php if ($u['id'] != $app->user['id']): ?>
                                <a href="index.php?tab=employee_list&delete_user_id=<?= $u['id'] ?>" class="friendly-delete-btn text-xs font-bold text-rose-600 bg-rose-50 px-3 py-1.5 rounded-lg flex items-center gap-1.5">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Delete
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="mt-6 flex flex-col sm:flex-row justify-between items-center gap-4 pt-4 border-t border-slate-100">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                Showing <span id="empDisplayCount" class="text-slate-700 font-extrabold">0</span> of <span id="empTotalCount" class="text-slate-700 font-extrabold"><?= count($employeesList) ?></span> employees directory records
            </div>
            <div id="employeePaginationWrapper" class="flex items-center gap-1.5"></div>
        </div>
    </div>
</div>

<!-- 🔥 NEW MODAL: View Employee Read-Only Overview Dialog + Assigned Clients & Custom Tasks Section -->
<div id="viewEmployeeModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm" style="display: none;">
    <div class="bg-[#f0f2f5] w-full max-w-2xl lg:max-w-4xl rounded-2xl shadow-2xl overflow-hidden max-h-[90vh] flex flex-col border border-[#e2e4e9]">
        <div class="bg-[#0b0d17] p-4 sm:p-5 text-white flex items-center gap-3 border-b border-slate-900 flex-shrink-0">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2 min-w-0 flex-1">
                <i data-lucide="eye" class="w-4 h-4 text-[#e07243] flex-shrink-0"></i>
                <span class="truncate">Employee Profile Details</span>
            </h3>

            <!-- Compact Team Leader control: kept in the header to avoid adding another large footer action. -->
            <div class="flex items-center gap-2 flex-shrink-0" title="Enable or disable the Team Leader function">
                <span class="hidden sm:inline text-[9px] font-bold uppercase tracking-wider text-slate-400">Team Leader</span>
                <span id="teamLeaderRoleBtnText" class="text-[9px] font-bold uppercase tracking-wider text-slate-400 min-w-[40px] text-right">Disabled</span>
                <label class="relative inline-flex items-center cursor-pointer" aria-label="Toggle Team Leader function">
                    <input type="checkbox" id="teamLeaderRoleToggle" class="sr-only peer" onchange="toggleTeamLeaderRole(this.checked)">
                    <span class="w-9 h-5 bg-slate-600 rounded-full peer peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-[#f4d068]/50 peer-checked:bg-[#f4d068] transition-all"></span>
                    <span class="absolute left-0.5 top-0.5 w-4 h-4 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4"></span>
                </label>
            </div>

            <button type="button" onclick="closeViewModal()" aria-label="Close employee profile" class="text-slate-400 hover:text-white transition-colors p-1.5 rounded-lg hover:bg-slate-900 cursor-pointer flex-shrink-0">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="p-6 sm:p-8 space-y-6 overflow-y-auto flex-1 bg-white m-4 rounded-xl border border-[#e2e4e9]">
            <!-- RESPONSIVE GRID LAYOUT: Left (Details), Right (Assigned Clients & Custom Tasks) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                
                <!-- Left Column: Personal Identification & Employment Details -->
                <div class="lg:col-span-7 space-y-6">
                    <div class="space-y-4">
                        <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                            <i data-lucide="id-card" class="w-3.5 h-3.5"></i> Personal Identification
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Employee ID</label>
                                <p id="view_employee_id" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Agent Supervisor</label>
                                <p id="view_agent_supervisor" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">First Name</label>
                                <p id="view_first_name" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Middle Name</label>
                                <p id="view_middle_name" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Last Name</label>
                                <p id="view_last_name" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4 pt-2">
                        <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                            <i data-lucide="briefcase" class="w-3.5 h-3.5"></i> Employment & Metric Assignments
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Email Address</label>
                                <p id="view_email" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9] truncate">---</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Position</label>
                                <p id="view_position" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Date Hired</label>
                                <p id="view_date" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-1">Client / Project</label>
                                <p id="view_client_project" class="text-xs font-bold text-[#424856] bg-[#f0f2f5] p-3 rounded-xl border border-[#e2e4e9]">---</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Assigned Clients Section & Custom Assigned Tasks Section -->
                <div class="lg:col-span-5 space-y-6 border-t lg:border-t-0 lg:border-l border-slate-100 pt-6 lg:pt-0 lg:pl-6">
                    
                    <!-- 🔥 EYE-CATCHING SECTION: Assigned Client Accounts Listing -->
                    <div class="space-y-3">
                        <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                            <i data-lucide="building-2" class="w-3.5 h-3.5"></i> Assigned Client Accounts
                        </h3>
                        <div id="view_assigned_clients_list" class="space-y-2 max-h-40 overflow-y-auto pr-1">
                            <!-- Populated dynamically via JS -->
                        </div>
                    </div>

                    <!-- Custom Assigned Tasks Section -->
                    <div class="space-y-4 pt-2 border-t border-slate-100">
                        <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                            <i data-lucide="check-square" class="w-3.5 h-3.5"></i> Custom Assigned Tasks
                        </h3>
                        
                        <!-- Current Custom Tasks List -->
                        <div class="space-y-2">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Current Custom Tasks</label>
                            <div id="view_custom_tasks_list" class="space-y-2 max-h-44 overflow-y-auto pr-1">
                                <!-- Populated dynamically via JS -->
                            </div>
                        </div>

                        <!-- Add New Custom Task Input Field with Multi-Client Assignment Support -->
                        <div class="pt-2 space-y-2">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Add Custom Task for Client</label>
                            <div>
                                <select id="view_custom_task_client_select" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-2.5 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-xs appearance-none cursor-pointer">
                                    <option value="">-- Select Client Context (Multi-Client Assignment) --</option>
                                </select>
                            </div>
                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                <input type="text" id="new_custom_task_input" placeholder="Specify custom task description..." class="flex-1 bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-xs">
                                <button type="button" id="addCustomTaskBtn" class="bg-[#e07243] hover:bg-[#d06335] text-white px-4 py-3 rounded-xl text-xs font-bold uppercase tracking-wider transition-all shadow-md border-b-2 border-[#f4d068] flex items-center justify-center gap-1.5 cursor-pointer flex-shrink-0 active:scale-95">
                                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Add Task
                                </button>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <!-- Compact footer: keep only the primary profile actions here. -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                <button type="button" onclick="switchToEditModal()" class="bg-[#e07243] hover:bg-[#d06335] text-white px-5 py-2.5 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-2 border-[#f4d068] transition-all cursor-pointer flex items-center gap-1.5 active:scale-95">
                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i> Update Profile
                </button>
                <button type="button" onclick="closeViewModal()" class="bg-[#0b0d17] hover:bg-slate-900 text-white px-6 py-2.5 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-2 border-slate-800 transition-all cursor-pointer">
                    Close Profile
                </button>
            </div>
        </div>
    </div>
</div>

<div id="editEmployeeModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm" style="display: none;">
    <div class="bg-[#f0f2f5] w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden max-h-[90vh] flex flex-col border border-[#e2e4e9]">
        <div class="bg-[#0b0d17] p-5 text-white flex justify-between items-center border-b border-slate-900 flex-shrink-0">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2">
                <i data-lucide="user-cog" class="w-4 h-4 text-[#e07243]"></i> Update Employee Identity
            </h3>
            <button type="button" onclick="closeEditModal()" class="text-slate-400 hover:text-white transition-colors p-1 rounded-lg hover:bg-slate-900 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form method="POST" class="p-6 sm:p-8 space-y-6 overflow-y-auto flex-1 bg-white m-4 rounded-xl border border-[#e2e4e9]">
            <input type="hidden" name="edit_user_id" id="edit_id">
            <div class="space-y-4">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="id-card" class="w-3.5 h-3.5"></i> Personal Details
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Employee ID</label>
                        <input id="edit_employee_id" type="text" name="employee_id" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Agent Supervisor</label>
                        <div class="relative flex items-center">
                            <select id="edit_agent_supervisor" name="agent_supervisor" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm appearance-none cursor-pointer" required>
                                <option value="">Select Supervisor</option>
                                <?php 
                                    $supervisor->data_seek(0);
                                    while($as = $supervisor->fetch_assoc()): ?>
                                        <option value="<?= $as['id'] ?>"><?= htmlspecialchars($as['name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">First Name</label>
                        <input id="edit_first_name" type="text" name="first_name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Middle Name</label>
                        <input id="edit_middle_name" type="text" name="middle_name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Last Name</label>
                        <input id="edit_last_name" type="text" name="last_name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm" required>
                    </div>
                </div>
            </div>

            <div class="space-y-4 pt-2">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="briefcase" class="w-3.5 h-3.5"></i> Deployment Metric Assignments
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Email Address</label>
                        <input id="edit_email" type="email" name="email" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Position</label>
                        <div class="relative flex items-center">
                            <select id="edit_position" name="position" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm appearance-none cursor-pointer" required>
                                <option value="Link Builder">Link Builder</option>
                                <option value="Virtual Assistant">Virtual Assistant</option>
                                <option value="Web Developer">Web Developer</option>
                                <option value="Web Content Writer">Web Content Writer</option>
                                <option value="Client Support Specialist">Client Support Specialist</option>
                                <option value="Web Designer">Web Designer</option>
                                <option value="SEO Specialist">SEO Specialist</option>
                                <option value="QA Associate">QA Associate</option>
                                <option value="QA Engineer">QA Engineer</option>
                                <option value="Digital Marketing Specialist">Digital Marketing Specialist</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Date Hired</label>
                        <input id="edit_date" type="date" name="date_hired" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Client / Project</label>
                        <input id="edit_client_project" type="text" name="client_project" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm">
                    </div>
                </div>
            </div>

            <div class="pt-4 flex-shrink-0">
                <button type="submit" name="edit_employee" class="w-full bg-[#e07243] hover:bg-[#d66333] text-white py-3.5 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-4 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer">
                    <i data-lucide="save" class="w-4 h-4 group-hover:scale-110 transition-transform"></i> Update Profile Record
                </button>
            </div>
        </form>
    </div>
</div>

<div id="linkAgentModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm" style="display: none;">
    <div class="bg-[#f0f2f5] w-full max-w-2xl rounded-2xl shadow-2xl overflow-hidden max-h-[90vh] flex flex-col border border-[#e2e4e9]">
        <div class="bg-[#0b0d17] p-5 text-white flex justify-between items-center border-b border-slate-900 flex-shrink-0">
            <h3 class="text-xs font-bold uppercase tracking-wider flex items-center gap-2">
                <i data-lucide="git-commit" class="w-4 h-4 text-[#e07243]"></i> Link Agent to Client Account
            </h3>
            <button type="button" onclick="closeLinkAgentModal()" class="text-slate-400 hover:text-white transition-colors p-1 rounded-lg hover:bg-slate-900 cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="linkAgentClientForm" method="POST" class="p-6 sm:p-8 space-y-6 overflow-y-auto flex-1 bg-white m-4 rounded-xl border border-[#e2e4e9]">
            <input type="hidden" name="agent_id" id="link_user_id">
            <input id="role" type="hidden" name="role" value="Client">
            <input id="client_hire_date" type="hidden" name="client_hire_date" value="2007-05-01">      
            <input id="login_role" type="hidden" name="login_role" value="<?= $app->user['role'] ?>">                                    
            
            <div class="space-y-4">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="user-check" class="w-3.5 h-3.5"></i> Target Selected Agent
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">First Name</label>
                        <input id="link_first_name" type="text" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none font-semibold text-slate-500 text-sm" disabled>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Middle Name</label>
                        <input id="link_middle_name" type="text" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none font-semibold text-slate-500 text-sm" disabled>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-2">Last Name</label>
                        <input id="link_last_name" type="text" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none font-semibold text-slate-500 text-sm" disabled>
                    </div>
                </div>
            </div>

            <div class="space-y-4 pt-2">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="building-2" class="w-3.5 h-3.5"></i> Map to Active Registered Client
                </h3>
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <select id="clientDropdownSelect" name="client_id" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm appearance-none cursor-pointer">
                            <option value="" selected>Select Pre-existing Client</option>
                            <?php 
                            $clients->data_seek(0);
                            while($c = $clients->fetch_assoc()): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['first_name']) . ' ' . htmlspecialchars($c['last_name']) . '->' . htmlspecialchars($c['email']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="space-y-4 pt-2">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Establish & Dynamic Onboard New Client
                </h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[10px] font-bold text-[#565d6d] uppercase mb-2">Client Name</label>
                            <input id="client_name" type="text" name="client_name" class="new-client-input w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-[#565d6d] uppercase mb-2">Company</label>
                            <input id="company_name" type="text" name="company_name" class="new-client-input w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#565d6d] uppercase mb-2">Email Address</label>
                        <input id="client_email" type="email" name="client_email" class="new-client-input w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] text-sm">
                    </div>
                </div>
            </div>

            <div class="pt-4 flex-shrink-0">
                <button id="submitLinkButton" type="submit" name="add_new_client" class="w-full bg-[#e07243] hover:bg-[#d66333] text-white py-3.5 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-4 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer">
                    <i data-lucide="git-commit" class="w-4 h-4 group-hover:rotate-45 transition-transform duration-200"></i> Create Connection Link
                </button>
            </div>
        </form>
    </div>
</div>

<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-[#e2e4e9] p-6 sm:p-8 text-center animate-fade-in">
        <div id="notificationIconContainer" class="w-14 h-14 bg-rose-50 text-rose-500 border border-rose-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon"></span>
        </div>
        
        <h3 id="notificationTitle" class="text-[#565d6d] font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2"></p>
        
        <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 w-full">
            <button type="button" id="notificationButtonText" class="w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all shadow-md active:scale-95 border-b-2 border-slate-800 cursor-pointer">
                Acknowledge Message
            </button>
            <button type="button" id="notificationCancelBtn" class="hidden w-full bg-white hover:bg-[#f0f2f5] text-slate-500 font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all active:scale-95 border border-[#e2e4e9] cursor-pointer">
                Cancel
            </button>
        </div>
    </div>
</div>

<script>
    // Configuration constants for clean client-side dynamic content chunk segmentation
    // Applied to match EvaluationSummary.php paging behavior without removing existing functions/UI.
    const rowsPerPage = 7;
    let currentEmployeePage = 1;
    let employeeViewAllMode = false;
    let mockCustomTasksMap = {}; // Storage map for user custom tasks
    window.currentViewingAgentId = null;
    window.currentViewingAgentRole = null;
    window.currentViewingClientId = null;
    window.currentViewingUserObj = null; // Stored user profile context for modal switching

    // Helper method to transition from View Modal directly to Edit Modal
    window.switchToEditModal = function() {
        if (!window.currentViewingUserObj) return;
        const user = window.currentViewingUserObj;

        closeViewModal();

        $('#edit_id').val(user.id);
        $('#edit_first_name').val(user.first_name || '');
        $('#edit_middle_name').val(user.middle_name || '');
        $('#edit_last_name').val(user.last_name || '');
        $('#edit_email').val(user.email || '');
        $('#edit_position').val(user.position || '');
        $('#edit_client_project').val(user.project || '');
        $('#edit_employee_id').val(user.employee_id || '');
        $('#edit_agent_supervisor').val(user.supervisor_id || '');

        if (user.date_hired) {
            $('#edit_date').val(user.date_hired.split(' ')[0]);
        }

        $('#editEmployeeModal').removeClass('hidden').fadeIn(200).css('display', 'flex');
        if (window.lucide) lucide.createIcons();
    };

    // Helper method to render assigned client cards in view employee modal
    function renderViewAssignedClients(assignedClients) {
        const listContainer = $('#view_assigned_clients_list');
        listContainer.empty();

        if (!Array.isArray(assignedClients) || assignedClients.length === 0) {
            listContainer.html('<p class="text-xs italic text-slate-400 p-3 bg-[#f0f2f5] rounded-xl border border-[#e2e4e9]">No clients currently mapped.</p>');
            return;
        }

        assignedClients.forEach(c => {
            if (c && (c.client_id || c.client_name)) {
                const cName = c.client_name ? c.client_name : ('Client #' + c.client_id);
                let startDateFormatted = '---';
                if (c.start_date) {
                    const parsedDate = new Date(c.start_date);
                    if (!isNaN(parsedDate.getTime())) {
                        startDateFormatted = parsedDate.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
                    } else {
                        startDateFormatted = c.start_date;
                    }
                }

                const clientCardHtml = `
                    <div class="flex items-center justify-between p-2.5 bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl gap-2 hover:border-sky-300 transition-colors shadow-sm">
                        <div class="flex items-center gap-2.5 truncate min-w-0">
                            <div class="w-8 h-8 bg-sky-100 border border-sky-200 text-sky-700 rounded-lg flex items-center justify-center flex-shrink-0 font-bold text-xs">
                                <i data-lucide="building-2" class="w-4 h-4"></i>
                            </div>
                            <div class="truncate">
                                <p class="text-xs font-bold text-[#424856] truncate">${cName}</p>
                                <p class="text-[9px] font-semibold text-slate-400 uppercase">Start Date: <span class="text-slate-600">${startDateFormatted}</span></p>
                            </div>
                        </div>
                        <span class="text-[9px] font-black uppercase tracking-wider bg-emerald-50 text-emerald-600 border border-emerald-200/60 px-2 py-0.5 rounded-md flex-shrink-0">
                            Active
                        </span>
                    </div>
                `;
                listContainer.append(clientCardHtml);
            }
        });

        if (window.lucide) lucide.createIcons();
    }

    // Helper method to render custom tasks list in view employee modal
    function renderViewCustomTasks(userId) {
        const listContainer = $('#view_custom_tasks_list');
        listContainer.empty();

        if (!mockCustomTasksMap[userId]) {
            mockCustomTasksMap[userId] = [];
        }

        const tasks = mockCustomTasksMap[userId];

        if (tasks.length === 0) {
            listContainer.html('<p class="text-xs italic text-slate-400 p-3 bg-[#f0f2f5] rounded-xl border border-[#e2e4e9]">No custom tasks currently assigned.</p>');
            return;
        }

        tasks.forEach((taskObj, index) => {
            const taskText = (typeof taskObj === 'object' && taskObj !== null) ? (taskObj.text || taskObj.question || '') : String(taskObj);
            const assignmentId = (typeof taskObj === 'object' && taskObj !== null) ? (taskObj.assignment_id || taskObj.question_assignment_id || '') : '';

            const taskHtml = `
                <div class="flex items-center justify-between p-2.5 bg-[#f0f2f5] border border-[#e2e4e9] rounded-xl gap-2 group hover:border-orange-200 transition-colors">
                    <span class="text-xs font-semibold text-[#424856] flex items-center gap-2 truncate min-w-0">
                        <i data-lucide="check-circle2" class="w-3.5 h-3.5 text-[#e07243] flex-shrink-0"></i>
                        <span class="truncate">${taskText}</span>
                    </span>
                    <button type="button" class="remove-mock-task-btn p-1 text-slate-400 hover:text-rose-600 rounded-lg transition-colors flex-shrink-0 cursor-pointer" data-index="${index}" data-assignment-id="${assignmentId}" title="Remove Task">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
            `;
            listContainer.append(taskHtml);
        });

        if (window.lucide) lucide.createIcons();
    }

    // Standardized globally accessible layout execution lifecycle handler hook wrapper
    window.initializeEmployeeListComponent = function() {
        if (window.lucide) {
            lucide.createIcons();
        }

        const urlParams = new URLSearchParams(window.location.search);
        const status = urlParams.get('status');
        const error = urlParams.get('error');
        
        if (status === 'delete_denied') {
            showNotificationModal(
                "Access Denied", 
                "Security Protocol Exception: You cannot delete your own active administrative session profile from the live database system context.",
                "error"
            );
        } else if (status === 'deleted') {
            showNotificationModal("Record Deleted", "The selected employee record has been successfully deleted from system storage registries.", "success");
            cleanURLParams(urlParams);
        } else if (status === 'updated') {
            showNotificationModal("Record Updated", "The selected employee record has been successfully updated from system storage registries.", "success");
        } else if (status === 'update_denied') {
            showNotificationModal(error, "Please use email that are valid and not already in use.", "error");
        }

        function cleanURLParams(paramsObj) {
            if (window.history.replaceState) {
                paramsObj.delete('status');
                let cleanUrl = window.location.pathname + (paramsObj.toString() ? '?' + paramsObj.toString() : '');
                window.history.replaceState(null, '', cleanUrl);
            }
        }

        // --- 🔥 INTEGRATED DYNAMIC FILTERING & PAGINATION ROUTINE ---
        // Mirrors EvaluationSummary.php: search first, then page the matching records.
        // Also supports View All Records / Enable Page Chunking.
        function renderEmployeePagination() {
            const isDesktopActive = $("#employeeTableBody").is(":visible");
            const activeRowSelector = isDesktopActive ? ".employee-desktop-row" : ".employee-mobile-card";
            const queryToken = $("#employeeSearchInput").val().toLowerCase().trim();

            const allRows = $(activeRowSelector);
            const matchingRows = [];

            // Hide all employee representations before applying the current filter/page.
            $(".employee-desktop-row, .employee-mobile-card").hide();

            // First pass: search/filter all records.
            allRows.each(function() {
                const row = $(this);
                const matchLastName = row.attr("data-search-lastname") || "";
                const matchPosition = row.attr("data-search-position") || "";
                const matchEmail    = row.attr("data-search-email") || "";
                const matchHired    = row.attr("data-search-hired") || "";
                const matchFullName = row.attr("data-search-fullname") || "";

                const passed = queryToken === "" ||
                    matchLastName.indexOf(queryToken) > -1 ||
                    matchPosition.indexOf(queryToken) > -1 ||
                    matchEmail.indexOf(queryToken) > -1 ||
                    matchHired.indexOf(queryToken) > -1 ||
                    matchFullName.indexOf(queryToken) > -1;

                row.data("search-passed", passed);
                if (passed) matchingRows.push(this);
            });

            const totalMatchingRows = matchingRows.length;

            // EvaluationSummary-style View All mode: show every matching record.
            if (employeeViewAllMode === true) {
                $(matchingRows).show();
                $("#empDisplayCount").text(totalMatchingRows);
                $("#empTotalCount").text(totalMatchingRows);
                buildPaginationControls(1, true);
                return;
            }

            const totalPages = Math.ceil(totalMatchingRows / rowsPerPage) || 1;
            if (currentEmployeePage > totalPages) currentEmployeePage = totalPages;
            if (currentEmployeePage < 1) currentEmployeePage = 1;

            const startIndex = (currentEmployeePage - 1) * rowsPerPage;
            const endIndex = startIndex + rowsPerPage;
            const currentPageRows = matchingRows.slice(startIndex, endIndex);

            $(currentPageRows).show();

            $("#empDisplayCount").text(currentPageRows.length);
            $("#empTotalCount").text(totalMatchingRows);
            buildPaginationControls(totalPages, false);
        }

        function buildPaginationControls(totalPages, isViewAllMode = false) {
            let controlsHtml = '';

            if (isViewAllMode) {
                controlsHtml = `
                    <button type="button" id="toggleEmployeePagingBtn"
                        class="px-2.5 py-1.5 rounded-lg border border-[#e07243] bg-orange-50 font-bold text-[10px] uppercase tracking-wider text-[#e07243] hover:bg-[#e07243] hover:text-white transition-all select-none cursor-pointer">
                        📄 Enable Page Chunking
                    </button>
                `;
            } else {
                controlsHtml += `
                    <button type="button" id="empPrevPage" ${currentEmployeePage === 1 ? 'disabled' : ''}
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[10px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                        &larr; Prev
                    </button>
                `;

                for (let i = 1; i <= totalPages; i++) {
                    controlsHtml += `
                        <button type="button" class="emp-page-num-btn px-2.5 py-1.5 rounded-lg border font-bold text-[10px] transition-all cursor-pointer
                            ${currentEmployeePage === i ? 'bg-[#0b0d17] text-white border-[#0b0d17]' : 'bg-white text-[#424856] border-[#e2e4e9] hover:bg-[#f0f2f5]'}"
                            data-page="${i}">
                            ${i}
                        </button>
                    `;
                }

                controlsHtml += `
                    <button type="button" id="empNextPage" ${currentEmployeePage === totalPages ? 'disabled' : ''}
                        class="px-2.5 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[10px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">
                        Next &rarr;
                    </button>
                `;

                controlsHtml += `
                    <button type="button" id="toggleEmployeeViewAllBtn"
                        class="ml-2 px-2.5 py-1.5 rounded-lg border border-[#e2e4e9] bg-white font-bold text-[10px] uppercase tracking-wider text-[#565d6d] hover:bg-[#0b0d17] hover:text-white transition-all select-none cursor-pointer">
                        👁 View All Records
                    </button>
                `;
            }

            $("#employeePaginationWrapper").html(controlsHtml);
        }

        // Search: always return to page 1, just like EvaluationSummary.php.
        $(document).off("input", "#employeeSearchInput").on("input", "#employeeSearchInput", function() {
            currentEmployeePage = 1;
            renderEmployeePagination();
        });

        // Numbered pages.
        $(document).off("click", ".emp-page-num-btn").on("click", ".emp-page-num-btn", function() {
            currentEmployeePage = parseInt($(this).data('page'), 10) || 1;
            renderEmployeePagination();
        });

        // Previous page.
        $(document).off("click", "#empPrevPage").on("click", "#empPrevPage", function() {
            if (currentEmployeePage > 1) {
                currentEmployeePage--;
                renderEmployeePagination();
            }
        });

        // Next page.
        $(document).off("click", "#empNextPage").on("click", "#empNextPage", function() {
            const isDesktopActive = $("#employeeTableBody").is(":visible");
            const activeRowSelector = isDesktopActive ? ".employee-desktop-row" : ".employee-mobile-card";
            const queryToken = $("#employeeSearchInput").val().toLowerCase().trim();
            let matchingCount = 0;

            $(activeRowSelector).each(function() {
                const row = $(this);
                const matches = queryToken === "" ||
                    (row.attr("data-search-lastname") || "").indexOf(queryToken) > -1 ||
                    (row.attr("data-search-position") || "").indexOf(queryToken) > -1 ||
                    (row.attr("data-search-email") || "").indexOf(queryToken) > -1 ||
                    (row.attr("data-search-hired") || "").indexOf(queryToken) > -1 ||
                    (row.attr("data-search-fullname") || "").indexOf(queryToken) > -1;
                if (matches) matchingCount++;
            });

            const totalPages = Math.ceil(matchingCount / rowsPerPage) || 1;
            if (currentEmployeePage < totalPages) {
                currentEmployeePage++;
                renderEmployeePagination();
            }
        });

        // View All Records.
        $(document).off("click", "#toggleEmployeeViewAllBtn").on("click", "#toggleEmployeeViewAllBtn", function() {
            employeeViewAllMode = true;
            renderEmployeePagination();
        });

        // Return from View All to normal page chunking.
        $(document).off("click", "#toggleEmployeePagingBtn").on("click", "#toggleEmployeePagingBtn", function() {
            employeeViewAllMode = false;
            currentEmployeePage = 1;
            renderEmployeePagination();
        });

        $(document).off('click', '.friendly-delete-btn').on('click', '.friendly-delete-btn', function(e) {
            e.preventDefault();
            const targetUrl = $(this).attr('href');
            
            showNotificationModal(
                "Confirm Deletion", 
                "Are you sure you want to completely delete this employee's record? This operation cannot be reversed once finalized.", 
                "error", 
                function() {
                    window.location.href = targetUrl;
                }
            );
        });

        // 🔥 NEW ACTION HANDLER: View Employee Details
        $(document).off('click', '.view-employee-btn').on('click', '.view-employee-btn', function(e) {
            e.preventDefault();
            const rawData = $(this).attr('data-user');

            if (!rawData) return;

            try {
                const user = JSON.parse(rawData);
                
                window.currentViewingAgentId = user.id;
                window.currentViewingAgentRole = user.role || null;
                window.currentViewingClientId = user.client_id || 0;
                window.currentViewingUserObj = user; // Retain current viewing user object

                // Sync the Team Leader toggle only after the selected employee context is set.
                updateTeamLeaderButton(user.role);

                $('#view_employee_id').text(user.employee_id || '---');
                $('#view_first_name').text(user.first_name || '---');
                $('#view_middle_name').text(user.middle_name || '---');
                $('#view_last_name').text(user.last_name || '---');
                $('#view_email').text(user.email || '---');
                $('#view_position').text(user.position || '---');
                $('#view_client_project').text(user.project || user.client_name || '---');
                
                // Set supervisor display name
                const supervisorText = user.supervisor_name || user.supervisor || '---';
                $('#view_agent_supervisor').text(supervisorText);

                if (user.date_hired) {
                    const hiredDateObj = new Date(user.date_hired);
                    if (!isNaN(hiredDateObj.getTime())) {
                        $('#view_date').text(hiredDateObj.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' }));
                    } else {
                        $('#view_date').text(user.date_hired.split(' ')[0]);
                    }
                } else {
                    $('#view_date').text('---');
                }

                // 🔥 Extract assigned_clients from user object
                let assignedClients = user.assigned_clients;
                if (typeof assignedClients === 'string') {
                    try {
                        assignedClients = JSON.parse(assignedClients);
                    } catch (err) {
                        assignedClients = [];
                    }
                }

                // 🔥 Render Assigned Clients List above Custom Tasks
                renderViewAssignedClients(assignedClients);

                // 🔥 Populate Client Dropdown for Custom Task based ONLY on user.assigned_clients
                const clientSelect = $('#view_custom_task_client_select');
                clientSelect.html('<option value="">-- Select Client Context (Multi-Client Assignment) --</option>');

                if (Array.isArray(assignedClients) && assignedClients.length > 0) {
                    assignedClients.forEach(c => {
                        if (c && c.client_id) {
                            const cName = c.client_name ? c.client_name : ('Client #' + c.client_id);
                            clientSelect.append(`<option value="${c.client_id}">${cName}</option>`);
                        }
                    });

                    // Pre-select if single assigned client or matches current client
                    if (assignedClients.length === 1) {
                        clientSelect.val(assignedClients[0].client_id);
                    } else if (user.client_id) {
                        clientSelect.val(user.client_id);
                    }
                }

                // 🔥 Extract assigned_questions from user object
                if (!mockCustomTasksMap[user.id]) {
                    let initialTasks = [];
                    if (user.assigned_questions) {
                        let rawQ = user.assigned_questions;
                        if (typeof rawQ === 'string') {
                            try {
                                rawQ = JSON.parse(rawQ);
                            } catch (err) {
                                rawQ = [];
                            }
                        }
                        if (Array.isArray(rawQ)) {
                            initialTasks = rawQ.map(item => {
                                if (typeof item === 'object' && item !== null) {
                                    return {
                                        assignment_id: item.question_assignment_id || item.assignment_id || item.mapping_id || null,
                                        text: item.question || item.question_text || ''
                                    };
                                }
                                return { assignment_id: null, text: String(item) };
                            }).filter(t => t.text && t.text.trim() !== '');
                        }
                    }
                    mockCustomTasksMap[user.id] = initialTasks;
                }

                // Render Custom Tasks for this user
                renderViewCustomTasks(user.id);
                $('#new_custom_task_input').val('');

                $('#viewEmployeeModal').removeClass('hidden').fadeIn(200).css('display', 'flex');
                if (window.lucide) lucide.createIcons();
                console.log('User data loaded for viewing:', user['assigned_clients'] || []);
            } catch (err) {
                console.error("JSON Error:", err);
            }
        });

        // 🔥 UPDATED ACTION HANDLER: Add Custom Task via API Endpoint (Supports Multi-Client Select)
        $(document).off('click', '#addCustomTaskBtn').on('click', '#addCustomTaskBtn', function(e) {
            e.preventDefault();
            const btn = $(this);
            const input = $('#new_custom_task_input');
            const taskText = input.val().trim();
            const userId = window.currentViewingAgentId;
            const selectedClientVal = $('#view_custom_task_client_select').val();
            const clientId = selectedClientVal ? selectedClientVal : window.currentViewingClientId;

            console.log('Attempting to add custom task:', { taskText, userId, clientId });

            if (taskText && userId && clientId) {
                btn.prop('disabled', true).css('opacity', '0.7');

                $.ajax({
                    url: 'api/add_custom_task.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        agent_id: userId,
                        client_id: clientId,
                        task_text: taskText
                    },
                    success: function(response) {
                        btn.prop('disabled', false).css('opacity', '1');
                        if (response.success) {
                            if (!mockCustomTasksMap[userId]) {
                                mockCustomTasksMap[userId] = [];
                            }
                            mockCustomTasksMap[userId].push({
                                assignment_id: response.assignment_id || response.question_assignment_id || null,
                                text: response.task_text
                            });
                            input.val('');
                            renderViewCustomTasks(userId);
                        } else {
                            showNotificationModal("Custom Task Alert", response.message || "Unable to save custom task.", "error");
                        }
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).css('opacity', '1');
                        let errorMsg = "Network pipeline error encountered while adding custom task.";
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        showNotificationModal("API Execution Error", errorMsg, "error");
                    }
                });
            }else {
                showNotificationModal("Input Validation", "Please enter a valid custom task and ensure a client context is selected.", "error");
            }
        });

        // 🔥 UPDATED ACTION HANDLER: Remove Custom Task via API Endpoint or In-Memory Unlink
        $(document).off('click', '.remove-mock-task-btn').on('click', '.remove-mock-task-btn', function(e) {
            e.preventDefault();
            const btn = $(this);
            const index = btn.data('index');
            const assignmentId = btn.data('assignment-id');
            const userId = window.currentViewingAgentId;

            if (assignmentId) {
                btn.prop('disabled', true).css('opacity', '0.5');

                $.ajax({
                    url: 'api/unlink_custom_task.php',
                    type: 'POST',
                    contentType: 'application/json',
                    dataType: 'json',
                    data: JSON.stringify({
                        assignment_id: assignmentId
                    }),
                    success: function(response) {
                        btn.prop('disabled', false).css('opacity', '1');
                        if (response.success) {
                            if (userId && mockCustomTasksMap[userId]) {
                                mockCustomTasksMap[userId].splice(index, 1);
                                renderViewCustomTasks(userId);
                            }
                        } else {
                            showNotificationModal("Unlink Task Fault", response.message || "Failed to remove custom task assignment.", "error");
                        }
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).css('opacity', '1');
                        let errorMsg = "Network pipeline error encountered while unlinking task.";
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg = xhr.responseJSON.message;
                        }
                        showNotificationModal("API Error", errorMsg, "error");
                    }
                });
            } else {
                if (userId && mockCustomTasksMap[userId]) {
                    mockCustomTasksMap[userId].splice(index, 1);
                    renderViewCustomTasks(userId);
                }
            }
        });

        $(document).off('click', '.edit-employee-btn').on('click', '.edit-employee-btn', function(e) {
            e.preventDefault();
            const rawData = $(this).attr('data-user');
            if (!rawData) return;

            try {
                const user = JSON.parse(rawData);
                $('#edit_id').val(user.id);
                $('#edit_first_name').val(user.first_name || '');
                $('#edit_middle_name').val(user.middle_name || '');
                $('#edit_last_name').val(user.last_name || '');
                $('#edit_email').val(user.email || '');
                $('#edit_position').val(user.position || '');
                $('#edit_client_project').val(user.project || '');
                $('#edit_employee_id').val(user.employee_id || '');

                $('#edit_agent_supervisor').val(user.supervisor_id || '');

                if (user.date_hired) {
                    $('#edit_date').val(user.date_hired.split(' ')[0]);
                }

                $('#editEmployeeModal').removeClass('hidden').fadeIn(200).css('display', 'flex');
            } catch (err) {
                console.error("JSON Error:", err);
            }
        });

        $(document).off('click', '.link-client-btn').on('click', '.link-client-btn', function(e) {
            e.preventDefault();
            const rawData = $(this).attr('data-user');
            if (!rawData) return;

            try {
                const user = JSON.parse(rawData);
                $('#link_user_id').val(user.id);
                $('#link_first_name').val(user.first_name || '');
                $('#link_middle_name').val(user.middle_name || '');
                $('#link_last_name').val(user.last_name || '');
                $('#link_email').val(user.email || '');
                $('#link_position').val(user.position || '');
                $('#link_client_project').val(user.project || '');

                if (user.date_hired) {
                    $('#link_date').val(user.date_hired.split(' ')[0]);
                }

                $('#linkAgentModal').removeClass('hidden').fadeIn(200).css('display', 'flex');
            } catch (err) {
                console.error("JSON Error:", err);
            }
        });

        $(document).off('change', '#clientDropdownSelect').on('change', '#clientDropdownSelect', function() {
            if ($(this).val() !== "") {
                $('.new-client-input').val('').prop('disabled', true).addClass('bg-[#f0f2f5] opacity-60');
            } else {
                $('.new-client-input').prop('disabled', false).removeClass('bg-[#f0f2f5] opacity-60');
            }
        });

        $(document).off('input', '.new-client-input').on('input', '.new-client-input', function() {
            let hasContent = false;
            $('.new-client-input').each(function() {
                if ($(this).val().trim() !== "") hasContent = true;
            });
            
            if (hasContent) {
                $('#clientDropdownSelect').val('').prop('disabled', true).addClass('bg-[#f0f2f5] opacity-60');
            } else {
                $('#clientDropdownSelect').prop('disabled', false).removeClass('bg-[#f0f2f5] opacity-60');
            }
        });

        $(document).off('click', '#submitLinkButton').on('click', '#submitLinkButton', function(e) {
            e.preventDefault(); 
            const targetForm = $('#linkAgentClientForm');
            const formData = new FormData(targetForm[0]); 
            const formObject = Object.fromEntries(formData);

            if ($('#link_user_id').val() === formObject.link_user_id) {
                showNotificationModal("Error", "Target agent profile selection context missing.", "error");
                return false;
            }

            const btn = $(this);
            btn.prop('disabled', true).html('<i class="w-4 h-4 animate-spin inline-block mr-1" data-lucide="loader-2"></i> Processing Request...');
            lucide.createIcons();

            $.ajax({
                url: 'api/link_agent_client.php',
                type: 'POST',
                data: formObject, 
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        showNotificationModal("Connection Success", res.message, "success");
                        setTimeout(() => {
                            if (formObject.login_role === 'Supervisor') {
                                window.location.href = 'index.php?tab=evaluate&target_agent=' + formObject.agent_id;
                            } else {
                                window.location.reload();
                            }
                        }, 2000);
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html('<i class="w-4 h-4 inline-block mr-1" data-lucide="git-commit"></i> Create Connection');
                    lucide.createIcons();
                    let errorMsg = "An unexpected server fault occurred.";
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    showNotificationModal("Mapping Rejected", errorMsg, "error");
                }
            });
        });

        // Recalculate the active desktop/mobile pagination view when the viewport changes.
        $(window).off('resize.employeePagination').on('resize.employeePagination', function() {
            clearTimeout(window.employeePaginationResizeTimeout);
            window.employeePaginationResizeTimeout = setTimeout(function() {
                currentEmployeePage = 1;
                renderEmployeePagination();
            }, 150);
        });

        // Safe execution buffer to calculate rows and establish canvas page boundaries
        setTimeout(function() {
            renderEmployeePagination();
        }, 60);
    };

    $(document).ready(function() {
        // Safe immediate initialization trigger for server-side index loads
        window.initializeEmployeeListComponent();

        window.closeViewModal = function() {
            $('#viewEmployeeModal').fadeOut(200, function() {
                $(this).addClass('hidden');
            });
        };
        window.closeEditModal = function() {
            $('#editEmployeeModal').fadeOut(200, function() {
                $(this).addClass('hidden');
            });
        };
        window.closeLinkAgentModal = function() {
            $('#linkAgentModal').fadeOut(200, function() {
                $(this).addClass('hidden');
            });
        };

        $(window).on('click', function(e) {
            if ($(e.target).is('#viewEmployeeModal')) closeViewModal();
            if ($(e.target).is('#editEmployeeModal')) closeEditModal();
            if ($(e.target).is('#linkAgentModal')) closeLinkAgentModal();
        });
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
                $("#notificationButtonText").text("Proceed & Delete");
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

<script>
    if (typeof window.initializeEmployeeListComponent === 'function') {
        window.initializeEmployeeListComponent();
    }

    function getRoleList(roleString) {
        if (Array.isArray(roleString)) {
            return roleString
                .map(role => String(role).trim())
                .filter(role => role !== '');
        }

        return String(roleString || '')
            .split(',')
            .map(role => role.trim())
            .filter(role => role !== '');
    }

    function hasRole(roleString, targetRole) {
        const roles = getRoleList(roleString);

        return roles.some(
            role => role.toLowerCase() === targetRole.toLowerCase()
        );
    }

    function updateTeamLeaderButton(roleString) {
        const toggle = document.getElementById('teamLeaderRoleToggle');
        const toggleText = document.getElementById('teamLeaderRoleBtnText');

        if (!toggle || !toggleText) {
            return;
        }

        // The existing Team Leader API represents the enabled Team Leader
        // state through the Client role. Keep that contract unchanged.
        const isTeamLeader = hasRole(roleString, 'Client');
        toggle.checked = isTeamLeader;
        toggleText.textContent = isTeamLeader ? 'Enabled' : 'Disabled';
        toggleText.classList.toggle('text-emerald-600', isTeamLeader);
        toggleText.classList.toggle('text-slate-400', !isTeamLeader);
    }

    async function toggleTeamLeaderRole(checkedState) {
        const userId = window.currentViewingAgentId;

        if (!userId) {
            alert('Unable to determine the selected employee.');
            return;
        }

        const toggle = document.getElementById('teamLeaderRoleToggle');
        const toggleText = document.getElementById('teamLeaderRoleBtnText');
        const previousState = !checkedState;
        const action = checkedState ? 'add' : 'remove';
        const confirmationMessage = checkedState
            ? 'Enable the Team Leader function for this employee?'
            : 'Disable the Team Leader function for this employee?';

        // Confirm before changing the role. If cancelled, restore the checkbox.
        // if (!confirm(confirmationMessage)) {
        //     if (toggle) toggle.checked = previousState;
        //     return;
        // }

        try {
            if (toggle) {
                toggle.disabled = true;
                toggle.classList.add('opacity-50', 'cursor-not-allowed');
            }

            if (toggleText) {
                toggleText.textContent = 'Updating...';
                toggleText.classList.remove('text-emerald-600', 'text-slate-400');
            }

            const response = await fetch('api/update_user_team_leader_role.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    user_id: userId,
                    action: action
                })
            });

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || 'Failed to update Team Leader role.'
                );
            }

            // Keep the currently opened employee object synchronized.
            const freshRole = result.role || (checkedState ? 'Client' : '');
            window.currentViewingAgentRole = freshRole;

            if (window.currentViewingUserObj) {
                window.currentViewingUserObj.role = freshRole;
            }

            // IMPORTANT: update the employee row data used to reopen the modal.
            // The modal is opened from .view-employee-btn[data-user], so leaving
            // that JSON unchanged would make the next open show the old status.
            const viewingAgentId = String(userId);
            $('.view-employee-btn').each(function() {
                const button = $(this);
                const rawUser = button.attr('data-user');

                if (!rawUser) return;

                try {
                    const rowUser = JSON.parse(rawUser);

                    if (String(rowUser.id) === viewingAgentId) {
                        rowUser.role = freshRole;
                        button.attr(
                            'data-user',
                            JSON.stringify(rowUser)
                        );
                    }
                } catch (e) {
                    console.warn('Could not synchronize Team Leader status for employee row:', e);
                }
            });

            // Sync the checkbox from the API response rather than assuming success.
            updateTeamLeaderButton(freshRole);

            // alert(result.message || (checkedState
            //     ? 'Team Leader function enabled.'
            //     : 'Team Leader function disabled.'));

        } catch (error) {
            console.error('Team Leader role update error:', error);

            // Restore the exact state the employee had before the attempted change.
            if (toggle) toggle.checked = previousState;
            updateTeamLeaderButton(previousState ? 'Client' : '');

            alert(
                error.message ||
                'An error occurred while updating the Team Leader role.'
            );
        } finally {
            if (toggle) {
                toggle.disabled = false;
                toggle.classList.remove('opacity-50', 'cursor-not-allowed');
            }
        }
    }
</script>