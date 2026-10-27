<div class="max-w-4xl mx-auto">
    <div class="bg-white rounded-2xl shadow-xl border border-[#e2e4e9] overflow-hidden">
        
        <div class="bg-[#0b0d17] p-6 sm:p-8 flex justify-between items-center border-b border-slate-900">
            <div>
                <h2 class="text-xl font-extrabold text-white flex items-center gap-3 uppercase tracking-tight">
                    <span class="bg-[#e07243]/20 text-[#e07243] p-2.5 rounded-xl border border-[#e07243]/10">
                        <i data-lucide="user-plus" class="w-5 h-5"></i>
                    </span> 
                    New Employee Entry
                </h2>
                <p class="text-slate-400 text-[10px] font-bold uppercase tracking-widest mt-2">Personnel Onboarding System</p>
            </div>
            <div class="text-right">
                <span class="text-[#e07243] text-xs font-extrabold uppercase tracking-wider">Step 01</span>
                <p class="text-slate-500 text-[10px] font-bold uppercase tracking-wider mt-0.5">Identity Creation</p>
            </div>
        </div>

        <form method="POST" class="p-6 sm:p-10 space-y-8 bg-white" id="addEmployeeForm">
            
            <div class="space-y-4">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="id-card" class="w-3.5 h-3.5"></i> Personal Information
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">First Name</label>
                        <input type="text" name="first_name" placeholder="First Name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856]" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Middle Name</label>
                        <input type="text" name="middle_name" placeholder="Middle Name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Last Name</label>
                        <input type="text" name="last_name" placeholder="Last Name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856]" required>
                    </div>
                </div>
            </div>

            <div class="space-y-4 pt-4">
                <h3 class="text-[11px] font-bold text-[#e07243] uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i data-lucide="briefcase" class="w-3.5 h-3.5"></i> Position & Contact Details
                </h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Email Address</label>
                        <input type="email" name="email" placeholder="official.email@company.com" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856]" required>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Designation / Position</label>
                        <select name="position" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] cursor-pointer appearance-none" required>
                            <option value="" disabled selected>Select Position</option>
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

                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Date Hired</label>
                        <input type="date" name="date_hired" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856] uppercase" required>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide mb-2">Client / Project Assignment</label>
                        <input type="text" name="client_project" placeholder="Enter Project Name" class="w-full bg-[#f0f2f5] border border-[#e2e4e9] p-3 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-semibold text-[#424856]">
                    </div>
                </div>
            </div>

            <div class="flex pt-6">
                <button type="submit" name="save_employee" class="w-full bg-[#e07243] hover:bg-[#d66333] text-white py-4 rounded-xl font-bold uppercase tracking-wider text-xs shadow-md border-b-4 border-[#f4d068] transition-all active:scale-[0.99] flex items-center justify-center gap-2 group cursor-pointer">
                    <i data-lucide="save" class="w-4 h-4 group-hover:scale-110 transition-transform"></i> Save Record
                </button>
            </div>
        </form>
    </div>
</div>

<div id="globalNotificationModal" class="hidden fixed inset-0 z-[300] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-[#e2e4e9] p-6 sm:p-8 text-center animate-fade-in">
        
        <div id="notificationIconContainer" class="w-14 h-14 bg-amber-50 text-amber-500 border border-amber-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <span id="notificationIcon">
                <i data-lucide="alert-triangle" class="w-6 h-6"></i>
            </span>
        </div>
        
        <h3 id="notificationTitle" class="text-[#565d6d] font-bold text-base uppercase tracking-wider mb-2">System Notice</h3>
        <p id="notificationText" class="text-slate-500 text-sm leading-relaxed mb-6 px-2">Notification payload error text summary container template structural string.</p>
        
        <div class="flex items-center justify-center w-full">
            <button id="notificationButtonText" type="button" class="w-full bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider px-6 py-3 rounded-xl transition-all shadow-md active:scale-95 border-b-2 border-slate-800 cursor-pointer">
                Acknowledge Message
            </button>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Generate SVG Vector icon sets
    lucide.createIcons();

    $("#addEmployeeForm").on("submit", function(e) {
        e.preventDefault(); 
        
        const form = $(this);
        const submitBtn = form.find("button[type='submit']");
        
        submitBtn.prop('disabled', true).html('<i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> SAVING RECORD...');
        lucide.createIcons();

        $.ajax({
            url: 'api/save_employee.php', 
            type: 'POST',
            data: form.serialize(), 
            dataType: 'json',
            success: function(response) {
                submitBtn.prop('disabled', false).html('<i data-lucide="save" class="w-4 h-4"></i> Save Record');
                lucide.createIcons();

                if (response.success) {
                    let modalHeader = response.action === 'restored' ? "🔄 Account Restored" : "✅ New employee added successfully";
                    
                    showNotificationModal(
                        modalHeader, 
                        response.message, 
                        "success", 
                        function() {
                            window.location.href = response.redirect_to; 
                        }
                    );
                    setTimeout(() => {
                        closeNotificationModal(); 
                        window.location.href = response.redirect_to; 
                    }, 2000);
                }
            },
            error: function(xhr) {
                submitBtn.prop('disabled', false).html('<i data-lucide="save" class="w-4 h-4"></i> Save Record');
                lucide.createIcons();
                
                let failureNotice = "Critical Error: System pipeline failed to record entry changes.";
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    failureNotice = xhr.responseJSON.message;
                }

                showNotificationModal(
                    "Submission Dropped", 
                    failureNotice, 
                    "error"
                );
            }
        });
    });
});

function closeEmailModal() {
    $("#emailDispatchModal").addClass("hidden").css('display', 'none');
    $("#emailClientName").val('');
    $("#emailClientAddress").val('');
}

function showNotificationModal(title, text, type = "success", buttonAction = null) {
    $("#notificationTitle").text(title);
    $("#notificationText").text(text);

    if (type === "success") {
        $("#notificationIconContainer")
            .removeClass("bg-rose-50 text-rose-500 border-rose-100")
            .addClass("bg-emerald-50 text-emerald-500 border-emerald-100");
        $("#notificationIcon").html('<i data-lucide="check-circle-2" class="w-6 h-6"></i>');
    } else {
        $("#notificationIconContainer")
            .removeClass("bg-emerald-50 text-emerald-500 border-emerald-100")
            .addClass("bg-rose-50 text-rose-500 border-rose-100");
        $("#notificationIcon").html('<i data-lucide="alert-octagon" class="w-6 h-6"></i>');
    }
    
    lucide.createIcons();

    $('#notificationButtonText').off('click').on('click', function() {
        closeNotificationModal(); 
        if (buttonAction && typeof buttonAction === 'function') {
            buttonAction();
        }
    });
    $("#globalNotificationModal").removeClass("hidden");
}

function closeNotificationModal() {
    $("#globalNotificationModal").addClass("hidden");
}
</script>