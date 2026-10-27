<?php
// 1. ADD ACTION (Updated with Position and Date Hired)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $full_name = $_POST['name'];
    $email = $_POST['email'];
    $role = $_POST['role'];
    $position = $_POST['position']; // New
    $date_hired = $_POST['date_hired']; // New

    if ($app->addAdminUser($conn, $full_name, $email, $role, $position, $date_hired)) {
        echo "<script>window.location.href='index.php?tab=clients';</script>";
    } else {
        echo "<script>alert('Error: Email endpoint might already exist in registry.');</script>";
    }
}

// NEW SAVE EDIT ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_edit'])) {
    $editUserId = $_POST['edit_user_id'];
    $full_name = $_POST['first_name'] . ' ' . $_POST['middle_name'] . ' ' . $_POST['last_name'];
    $first_name = $_POST['first_name'];
    $middle_name = $_POST['middle_name'];
    $last_name = $_POST['last_name'];
    $email = $_POST['email'];
    $position = $_POST['position'];
    $role = $_POST['role'];
    $date_hired = $_POST['date_hired'];

    if ($app->editAdminUser($conn, $editUserId, $full_name, $first_name, $middle_name, $last_name, $email, $role, $position, $date_hired)) {
        echo "<script>window.location.href='index.php?tab=clients&status=updated';</script>";
    }
}

// 2. DELETE ACTION
if (isset($_GET['delete_user_id'])) {
    if ($app->deleteUser($conn, $_GET['delete_user_id'])) {
        echo "<script>window.location.href='index.php?tab=clients';</script>";
    } else {
        echo "<script>alert('Access Denied: You cannot purge your own active session.'); window.location.href='index.php?tab=users';</script>";
    }
}

$usersResult = $app->getAllUsers($conn);
?>

<div class="bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
    <div class="bg-slate-800 p-6 flex justify-between items-center">
        <div>
            <h2 class="text-xl font-bold text-white flex items-center gap-2">
                <span>🆔</span> Identity Registry
            </h2>
            <p class="text-slate-400 text-xs uppercase tracking-widest mt-1">Access Control & Directory</p>
        </div>
        <div class="bg-indigo-500 text-white px-3 py-1 rounded-full text-[10px] font-black shadow-lg uppercase">
            System Auth
        </div>
    </div>

    <div class="p-5">
        <form method="POST" class="mb-8 bg-slate-50 p-5 rounded-xl border border-slate-200 shadow-inner">
            <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1 tracking-widest">Full Identity</label>
                    <input name="name" placeholder="Name" class="w-full border border-slate-200 p-2 rounded-lg outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all text-sm font-bold text-slate-700" required />
                </div>

                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1 tracking-widest">Job Position</label>
                    <input name="position" placeholder="e.g. Senior Agent" class="w-full border border-slate-200 p-2 rounded-lg outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all text-sm font-bold text-slate-700" required />
                </div>

                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1 tracking-widest">Date Hired</label>
                    <input name="date_hired" type="date" class="w-full border border-slate-200 p-2 rounded-lg outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all text-sm font-bold text-slate-700 uppercase" required />
                </div>

                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1 tracking-widest">Email Endpoint</label>
                    <input name="email" type="email" placeholder="Email" class="w-full border border-slate-200 p-2 rounded-lg outline-none focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all text-sm font-bold text-slate-700" required />
                </div>

                <div class="flex flex-col gap-1">
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1 tracking-widest">Protocol Role</label>
                    <div class="flex gap-2">
                        <select name="role" class="flex-grow border border-slate-200 p-2 rounded-lg bg-white text-sm font-bold text-slate-700 cursor-pointer">
                            <option value="HR">HR</option>
                            <option value="Supervisor">Supervisor</option>
                            <option value="Client">Client</option>
                            <option value="Admin">Admin</option>
                        </select>
                        <button name="add_user" type="submit" class="bg-slate-800 hover:bg-black text-white px-4 rounded-lg transition-all active:scale-95 shadow-lg">
                            <span>➕</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-100">
            <table class="w-full border-separate border-spacing-0">
                <thead>
                    <tr class="bg-slate-50">
                        <th class="p-4 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-left">User Identity</th>
                        <th class="p-4 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-left">Company</th>
                        <th class="p-4 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-left">Agents</th>
                        <th class="p-4 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-slate-100 text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php while ($u = $usersResult->fetch_assoc()): ?>
                        <tr class="hover:bg-indigo-50/30 transition-colors group">
                            <td class="p-4">
                                <div class="flex flex-col">
                                    <span class="text-sm font-bold text-slate-700 group-hover:text-indigo-900 transition-colors"><?= htmlspecialchars($u['name']) ?></span>
                                    <span class="text-[10px] text-slate-400"><?= htmlspecialchars($u['email']) ?></span>
                                </div>
                            </td>
                            <td class="p-4">
                                <div class="flex flex-col">
                                    <span class="text-xs font-bold text-slate-600"><?= htmlspecialchars($u['position'] ?? 'Not Specified') ?></span>
                                    <span class="text-[9px] text-slate-400 font-bold uppercase tracking-tighter">Hired: <?= !empty($u['date_hired']) ? date("M d, Y", strtotime($u['date_hired'])) : '---' ?></span>
                                </div>
                            </td>
                            <td class="p-4">
                                <span class="px-3 py-1 rounded-md text-[10px] font-black uppercase tracking-widest inline-block 
                                    <?= $u['role'] === 'Agent' ? 'bg-orange-100 text-orange-600' : 'bg-indigo-100 text-indigo-600' ?>">
                                    <?= $u['role'] ?>
                                </span>
                            </td>
                            <td class="p-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <button
                                        type="button"
                                        onclick='openEditModal(<?= json_encode($u) ?>)'
                                        class="text-slate-300 hover:text-indigo-600 transition-colors p-2"
                                        title="Edit User">
                                        <span>✏️</span>
                                    </button>

                                    <?php if ($u['id'] != $app->user['id']): ?>
                                        <a href="index.php?tab=users&delete_user_id=<?= $u['id'] ?>"
                                            onclick="return confirm('Purge user?')"
                                            class="text-slate-300 hover:text-red-600 transition-colors p-2">
                                            <span>🗑️</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-slate-50 p-3 text-center border-t border-slate-100">
        <!-- <p class="text-[9px] font-black text-slate-300 uppercase tracking-[0.4em]">IAM Directory v1.0.5</p> -->
    </div>
</div>

<div id="editUserModal" class="hidden fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white w-full max-w-md rounded-2xl shadow-2xl overflow-hidden">
        <div class="bg-slate-800 p-4 text-white flex justify-between items-center">
            <h3 class="text-sm font-black uppercase tracking-widest">Update Identity</h3>
            <button onclick="closeEditModal()" class="hover:text-red-400">✕</button>
        </div>
        
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="edit_user_id" id="edit_id">
            
            <div>
                <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">First Name</label>
                <input name="first_name" id="edit_first_name" class="w-full border p-2 rounded-lg text-sm font-bold" required>
            </div>
            <div>
                <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Middle Name</label>
                <input name="middle_name" id="edit_middle_name" class="w-full border p-2 rounded-lg text-sm font-bold" required>
            </div>
            <div>
                <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Last Name</label>
                <input name="last_name" id="edit_last_name" class="w-full border p-2 rounded-lg text-sm font-bold" required>
            </div>
            
            <div>
                <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Position</label>
                <input name="position" id="edit_position" class="w-full border p-2 rounded-lg text-sm font-bold" required>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Role</label>
                    <select name="role" id="edit_role" class="w-full border p-2 rounded-lg text-sm font-bold">
                        <option value="Agent">Agent</option>
                        <option value="HR">HR</option>
                        <option value="Supervisor">Supervisor</option>
                        <option value="Client">Client</option>
                        <option value="Admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Date Hired</label>
                    <input name="date_hired" type="date" id="edit_date" class="w-full border p-2 rounded-lg text-sm font-bold">
                </div>
            </div>

            <div>
                <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Email</label>
                <input name="email" type="email" id="edit_email" class="w-full border p-2 rounded-lg text-sm font-bold" required>
            </div>

            <button name="save_edit" type="submit" class="w-full bg-indigo-600 text-white py-3 rounded-xl font-black uppercase text-[10px] tracking-widest hover:bg-indigo-700 transition-all">
                Save Changes
            </button>
        </form>
    </div>
</div>

<script>
function openEditModal(user) {
    document.getElementById('edit_id').value = user.id;
    document.getElementById('edit_first_name').value = user.first_name;
    document.getElementById('edit_middle_name').value = user.middle_name;
    document.getElementById('edit_last_name').value = user.last_name;
    document.getElementById('edit_email').value = user.email;
    document.getElementById('edit_role').value = user.role;
    document.getElementById('edit_position').value = user.position || '';
    document.getElementById('edit_date').value = user.date_hired.split(' ')[0] || '';
    document.getElementById('editUserModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editUserModal').classList.add('hidden');
}

// Close modal on outside click
window.onclick = function(event) {
    let modal = document.getElementById('editUserModal');
    if (event.target == modal) closeEditModal();
}
</script>