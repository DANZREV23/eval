<?php

/**
 * Settings.php
 */

?>

<div class="p-1 max-w-4xl mx-auto">
    <!-- HEADER BAR -->
    <div class="mb-8 flex items-center gap-4">
        <div class="w-12 h-12 bg-orange-50 border border-orange-200/80 text-[#e07243] rounded-2xl flex items-center justify-center shadow-sm flex-shrink-0">
            <i data-lucide="shield-check" class="w-6 h-6"></i>
        </div>
        <div>
            <h2 class="text-2xl font-black text-slate-800 tracking-tight uppercase">Security Settings</h2>
            <p class="text-slate-500 text-xs font-medium mt-0.5">Update your personal account password and system security credentials.</p>
        </div>
    </div>

    <!-- SECURITY SETTINGS FORM -->
    <form id="profileForm" class="space-y-6">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200/80 overflow-hidden">
            <div class="bg-slate-900 p-5 border-b border-slate-800 flex justify-between items-center">
                <h3 class="text-xs font-bold uppercase tracking-wider text-white flex items-center gap-2">
                    <span class="bg-[#e07243]/20 text-[#e07243] p-1.5 rounded-lg border border-[#e07243]/30">
                        <i data-lucide="lock" class="w-4 h-4"></i>
                    </span>
                    Update Password Credentials
                </h3>
                <span class="bg-slate-800 border border-slate-700 text-[#e07243] px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider shadow-sm">
                    Account Security
                </span>
            </div>
            
            <div class="p-6 sm:p-8">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-2">New Password</label>
                        <input type="password" id="new_pass" name="new_password" placeholder="••••••••" class="w-full bg-slate-50 border border-slate-200 p-3 rounded-xl outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] focus:bg-white transition-all font-semibold text-slate-700 text-sm shadow-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-2">Confirm Password</label>
                        <input type="password" id="confirm_pass" placeholder="••••••••" class="w-full bg-slate-50 border border-slate-200 p-3 rounded-xl outline-none focus:ring-4 focus:ring-orange-500/10 focus:border-[#e07243] focus:bg-white transition-all font-semibold text-slate-700 text-sm shadow-sm">
                    </div>
                </div>
            </div>
        </div>

        <!-- ACTION BUTTON -->
        <div class="flex justify-end">
            <button type="submit" id="saveBtn" class="w-full sm:w-auto bg-[#e07243] hover:bg-[#d06335] text-white px-10 py-4 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md shadow-orange-500/20 border-b-2 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer">
                <i data-lucide="key-round" class="w-4 h-4 group-hover:rotate-45 transition-transform duration-250"></i> Update Password
            </button>
        </div>
    </form>
</div>

<!-- GLOBAL SYSTEM NOTIFICATION MODAL -->
<div id="globalNotificationModal" class="hidden fixed inset-0 w-screen h-screen z-[9999] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-200/60 p-8 text-center animate-fade-in relative z-10">
        <div id="notificationIconContainer" class="w-14 h-14 bg-emerald-50 text-emerald-500 border border-emerald-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon"></span>
        </div>

        <h3 id="notificationTitle" class="text-slate-800 font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2"></p>

        <button type="button" onclick="closeNotificationModal()" class="w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider py-3.5 rounded-xl transition-all shadow-md active:scale-95 border-b-2 border-[#f4d068] cursor-pointer">
            Close Dialog
        </button>
    </div>
</div>

<!-- TOAST NOTIFICATION MESSAGE -->
<div id="toastMessage" class="hidden fixed top-6 left-1/2 -translate-x-1/2 z-[10000] flex items-center gap-3 bg-[#0b0d17] text-white text-xs font-semibold px-5 py-4 rounded-2xl shadow-2xl border border-slate-800/80 animate-slide-down">
    <span class="flex h-2.5 w-2.5 relative">
        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
    </span>
    <span id="toastText" class="tracking-wide text-slate-200">Changes saved successfully.</span>
</div>

<style>
    @keyframes popIn {
        from { opacity: 0; transform: scale(0.97) translateY(6px); }
        to { opacity: 1; transform: scale(1) translateY(0); }
    }
    @keyframes slideDown {
        from { opacity: 0; transform: translate(-50%, -12px); }
        to { opacity: 1; transform: translate(-50%, 0); }
    }
    .animate-slide-down { animation: slideDown 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .animate-fade-in { animation: popIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
</style>

<script>
    $(document).ready(function() {
        if (window.lucide) {
            lucide.createIcons();
        }

        $('#profileForm').on('submit', function(e) {
            e.preventDefault();

            const nPass = $('#new_pass').val();
            const cPass = $('#confirm_pass').val();

            if (nPass !== "" && nPass !== cPass) {
                showNotificationModal(
                    "Password Update Failed",
                    "New passwords do not match!",
                    "error"
                );
                return;
            }

            if (nPass.length < 6) {
                showNotificationModal(
                    "Password Update Failed",
                    "New password must be at least 6 characters long!",
                    "error"
                );
                return;
            }

            const btn = $('#saveBtn');
            btn.prop('disabled', true).html('<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Saving...');
            if (window.lucide) lucide.createIcons();

            $.ajax({
                url: 'api/update_profile_password.php',
                type: 'POST',
                data: $(this).serialize(), // Correctly points to active form session scope context
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        showNotificationModal(
                            "Password Updated",
                            res.message || "New security password has been saved.",
                            "success"
                        );

                        window.closeNotificationModal = function() {
                            $("#globalNotificationModal").addClass("hidden");
                            window.location.href = 'index.php?tab=settings&status=success';
                        };
                    } else {
                        btn.prop('disabled', false).html('<i data-lucide="key-round" class="w-4 h-4"></i> Update Password');
                        if (window.lucide) lucide.createIcons();
                        showNotificationModal("Update Failed", res.message, "error");
                    }
                },
                error: function(xhr) {
                    btn.prop('disabled', false).html('<i data-lucide="key-round" class="w-4 h-4"></i> Update Password');
                    if (window.lucide) lucide.createIcons();

                    let errorMsg = "An unexpected server fault occurred.";
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMsg = xhr.responseJSON.message;
                    }
                    showNotificationModal("System Error", errorMsg, "error");
                }
            });
        });
        
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('status') === 'success') {
            $("#toastMessage").removeClass("hidden");
            setTimeout(() => {
                $("#toastMessage").addClass("hidden");
            }, 4000);
        }
    });

    function showNotificationModal(title, text, type = "success") {
        $("#notificationTitle").text(title);
        $("#notificationText").text(text);

        const iconContainer = $("#notificationIconContainer");
        const iconSpark = $("#notificationIcon");

        if (type === "success") {
            iconContainer
                .removeClass("bg-rose-50 text-rose-500 border-rose-100")
                .addClass("bg-emerald-50 text-emerald-500 border-emerald-100");
            iconSpark.html('<i data-lucide="check-circle" class="w-5 h-5"></i>');
        } else {
            iconContainer
                .removeClass("bg-emerald-50 text-emerald-500 border-emerald-100")
                .addClass("bg-rose-50 text-rose-500 border-rose-100");
            iconSpark.html('<i data-lucide="alert-octagon" class="w-5 h-5"></i>');
        }
        
        if (window.lucide) lucide.createIcons();
        $("#globalNotificationModal").removeClass("hidden");
    }

    function closeNotificationModal() {
        $("#globalNotificationModal").addClass("hidden");
    }
</script>