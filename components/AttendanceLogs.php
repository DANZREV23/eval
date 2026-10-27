<?php

/**
 * AttendanceLogs.php
 * Fully unrolled presentation grid layout supporting file array stream imports, 
 * live grid matrix rendering lookups, year-filterable log registries, and dynamic revokes.
 */
?>
<!-- UI RESTRUCTURE CONTAINER: Auto-adjusts layout to fill 100% of dashboard screen width cleanly -->
<div class="flex flex-col xl:flex-row gap-6 w-full items-start">

    <!-- LEFT PACKET PANEL FRAMEWORK COLUMN -->
    <div class="flex flex-col gap-6 w-full xl:w-[460px] xxl:w-[500px] flex-shrink-0">

        <!-- COMPONENT MATRIX A: Upload Attendance Logs Component Matrix -->
        <div class="bg-white rounded-2xl border border-[#e2e4e9] p-6 sm:p-8 shadow-sm w-full flex-shrink-0">
            <div class="flex items-center gap-3 mb-6 border-b pb-4 border-slate-100">
                <div class="p-2.5 bg-orange-50 border border-orange-200/80 rounded-2xl text-[#e07243] flex-shrink-0">
                    <i data-lucide="upload-cloud" class="w-6 h-6"></i>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-800">Upload Attendance Logs</h3>
                    <p class="text-xs text-slate-500 font-medium">Drag and drop or browse multiple CSV files.</p>
                </div>
            </div>

            <form id="attendance-async-upload-form">
                <div class="grid grid-cols-1 gap-4 mb-5">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Target Cycle Year</label>
                        <select aria-placeholder="Year" required name="log_year" id="upload_year_select" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-[#e07243] focus:bg-white focus:ring-4 focus:ring-orange-500/10 transition-all font-semibold text-slate-700 shadow-sm cursor-pointer">
                            <option value="">Select Year</option>
                            <option value="2025">2025</option>
                            <option value="2026">2026</option>
                            <option value="2027">2027</option>
                            <option value="2028">2028</option>
                        </select>
                    </div>
                </div>

                <div class="mb-6">
                    <div id="attendance-drop-zone" class="border-2 border-dashed border-orange-200 bg-orange-50/10 hover:bg-orange-50/30 hover:border-[#e07243] rounded-2xl p-8 text-center cursor-pointer transition-all duration-200 group shadow-inner">
                        <div class="w-12 h-12 bg-white rounded-xl shadow-sm border border-slate-200/80 flex items-center justify-center mx-auto mb-3 text-[#e07243] group-hover:scale-110 transition-transform">
                            <i data-lucide="files" class="w-6 h-6"></i>
                        </div>
                        <span id="attendance-file-text" class="text-sm font-bold text-slate-700 block">Drag and drop</span>
                        <span class="text-xs text-slate-400 mt-1 block font-medium">or browse multiple CSV files</span>
                    </div>
                    <input type="file" id="bulk_attendance_csv_hidden" accept=".csv" multiple class="hidden">
                </div>

                <div id="manual-files-stack-container" class="hidden flex flex-col gap-3 mb-6"></div>

                <div id="upload-progress-container" class="hidden mb-6 p-4 bg-slate-50 border border-slate-200 rounded-2xl shadow-inner">
                    <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-2">
                        <span id="progress-status-text" class="flex items-center gap-1.5">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5 animate-spin text-[#e07243]"></i>
                            Streaming data block arrays...
                        </span>
                        <span id="progress-percentage" class="text-[#e07243] font-extrabold">0%</span>
                    </div>
                    <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden">
                        <div id="upload-progress-bar" class="bg-[#e07243] h-full w-0 rounded-full transition-all duration-100 ease-out"></div>
                    </div>
                </div>

                <button type="submit" id="attendance-submit-btn" class="w-full bg-[#e07243] hover:bg-[#d06335] text-white font-bold text-xs py-3.5 px-4 rounded-xl shadow-md shadow-orange-500/20 transition-all duration-150 flex items-center justify-center gap-2.5 disabled:opacity-50 disabled:cursor-not-allowed uppercase tracking-wider border-b-2 border-[#f4d068] active:scale-[0.99] cursor-pointer">
                    <div id="attendance-btn-spinner" class="spinner-donut hidden"></div>
                    <span id="attendance-btn-text">Upload Ledger Package</span>
                </button>
            </form>
        </div>

        <!-- REGISTRY PANEL SUMMARY MATRIX: Year Filtered Upload History Manifest Tracker -->
        <div class="bg-white rounded-2xl border border-[#e2e4e9] p-6 shadow-sm w-full animate-fade-in select-none">
            <div class="flex items-center justify-between gap-4 border-b pb-4 border-slate-100 mb-4">
                <div class="flex items-center gap-2">
                    <span class="p-1.5 bg-orange-50 border border-orange-200/60 text-[#e07243] rounded-lg">
                        <i data-lucide="history" class="w-4 h-4"></i>
                    </span>
                    <h3 class="text-xs font-black uppercase tracking-wider text-slate-700">Upload Registry History</h3>
                </div>
                <div class="w-24">
                    <select id="registry_filter_year" class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold text-slate-600 outline-none focus:border-[#e07243] focus:bg-white cursor-pointer shadow-sm">
                        <option value="2025">2025</option>
                        <option value="2026" selected>2026</option>
                        <option value="2027">2027</option>
                        <option value="2028">2028</option>
                    </select>
                </div>
            </div>

            <div class="relative max-h-[280px] overflow-y-auto pr-1" id="registry-history-viewport">
                <!-- Dynamic asynchronous table list records load inside this container -->
                <div class="flex flex-col items-center justify-center py-12 text-center text-slate-400 gap-2">
                    <i data-lucide="folder-open" class="w-5 h-5 opacity-60"></i>
                    <p class="text-[10px] uppercase font-bold tracking-wider">Compiling manifest historical parameters...</p>
                </div>
            </div>
        </div>

    </div>

    <!-- RIGHT PANEL: Attendance Log Tracker Matrix Calendar View -->
    <div class="bg-white rounded-2xl border border-[#e2e4e9] p-6 sm:p-8 shadow-sm flex-1 w-full min-w-0 animate-fade-in">
        <div>
            <h3 class="text-base font-bold text-slate-800">Attendance Log</h3>
            <p class="text-xs text-slate-500 font-medium mt-0.5 mb-3.5">Select an agent profile and calendar target.</p>
        </div>
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b pb-6 border-slate-100">


            <div class="flex flex-wrap items-center gap-3 w-full md:w-auto">
                <div class="w-full sm:w-60">
                    <select id="calendar_agent_id" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-[#e07243] focus:bg-white focus:ring-4 focus:ring-orange-500/10 transition-all font-semibold text-slate-700 shadow-sm cursor-pointer">
                        <option value="">-- Choose Agent Profile --</option>
                        <?php
                        $agentsQ = $conn->query("SELECT employee_id, name, CONCAT_WS(', ', NULLIF(TRIM(last_name), ', '), NULLIF(TRIM(first_name), '')) as agent_name FROM users WHERE role = 'Agent' AND status != 'deleted' ORDER BY last_name ASC");
                        while ($ag = $agentsQ->fetch_assoc()) {
                            echo "<option value='" . htmlspecialchars($ag['employee_id']) . "'>" . htmlspecialchars($ag['agent_name']) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="w-full sm:w-32">
                    <select id="calendar_month" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-[#e07243] focus:bg-white focus:ring-4 focus:ring-orange-500/10 transition-all font-semibold text-slate-700 shadow-sm cursor-pointer">
                        <?php
                        for ($m = 1; $m <= 12; $m++) {
                            $selected = ($m == date('n')) ? 'selected' : '';
                            echo "<option value='$m' $selected>" . date('F', mktime(0, 0, 0, $m, 1)) . "</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="w-full sm:w-24">
                    <select id="calendar_year" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-[#e07243] focus:bg-white focus:ring-4 focus:ring-orange-500/10 transition-all font-semibold text-slate-700 shadow-sm cursor-pointer">
                        <option value="2025">2025</option>
                        <option value="2026" selected>2026</option>
                        <option value="2027">2027</option>
                        <option value="2028">2028</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-3 my-4 p-3 bg-slate-50 border border-slate-200/80 rounded-2xl justify-center text-[10px] font-bold uppercase tracking-wider text-slate-600 shadow-sm">
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-emerald-500 border border-emerald-600 block shadow-sm"></span> Present (P)</div>
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-amber-500 border border-amber-600 block shadow-sm"></span> Late (L)</div>
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-red-500 border border-red-600 block shadow-sm"></span> Absent (A, *--)</div>
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-purple-500 border border-purple-600 block shadow-sm"></span> Half Day (HDL*, HD)</div>
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-indigo-500 border border-indigo-600 block shadow-sm"></span> Undertime (UT)</div>
            <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-slate-300 border border-slate-400 block shadow-sm"></span> Day Off (--)</div>
        </div>

        <div class="relative min-h-[250px]">
            <div id="calendar-overlay" class="hidden absolute inset-0 bg-white/80 backdrop-blur-[1px] z-20 flex items-center justify-center rounded-2xl">
                <div class="flex flex-col items-center gap-2">
                    <div class="w-8 h-8 border-3 border-[#e07243] border-t-transparent rounded-full animate-spin"></div>
                    <span class="text-[10px] font-bold tracking-wider text-[#e07243] uppercase">Fetching Matrix Logs...</span>
                </div>
            </div>

            <div class="grid grid-cols-7 gap-1.5 text-center text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
                <div>Sun</div>
                <div>Mon</div>
                <div>Tue</div>
                <div>Wed</div>
                <div>Thu</div>
                <div>Fri</div>
                <div>Sat</div>
            </div>

            <div id="calendar-grid-viewport" class="grid grid-cols-7 gap-1.5"></div>
        </div>
    </div>
</div>

<div id="attendance-status-modal" class="hidden fixed inset-0 bg-slate-950/60 backdrop-blur-sm z-[100] flex items-center justify-center p-4 animate-fade-in">
    <div class="bg-white rounded-2xl border border-[#e2e4e9] p-6 w-full max-w-md shadow-2xl flex flex-col items-center text-center transform scale-95 transition-transform duration-200" id="status-modal-box">
        <div id="modal-status-icon-wrapper" class="w-14 h-14 rounded-full flex items-center justify-center mb-4 shadow-sm border">
            <div id="modal-status-icon-container">
                <i id="modal-status-icon" class="w-6 h-6"></i>
            </div>
        </div>
        <h3 id="modal-status-title" class="text-base font-extrabold uppercase tracking-wide text-slate-800">Status Title</h3>
        <div id="modal-status-message" class="text-xs font-medium text-slate-500 mt-2 leading-relaxed max-h-48 overflow-y-auto w-full px-2">
            Status description logs render here...
        </div>
        <!-- Split actions layer for confirmation switches -->
        <div id="modal-action-buttons-wrapper" class="w-full mt-6 flex items-center gap-3">
            <button type="button" id="modal-status-cancel-btn" class="hidden flex-1 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider border border-slate-200 bg-slate-50 text-slate-500 hover:bg-slate-100 transition-all select-none cursor-pointer">
                Cancel
            </button>
            <button type="button" id="modal-status-close-btn" class="flex-1 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider border text-white transition-all shadow-sm cursor-pointer border-b-2 border-[#f4d068]">
                Acknowledge & Close
            </button>
        </div>
    </div>
</div>

<template id="manual-row-template">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between bg-slate-50 border border-slate-200 rounded-2xl sm:rounded-full p-3 sm:p-2 sm:pl-4 pr-4 shadow-sm animate-fade-in gap-3 group hover:border-orange-300 transition-all">
        <div class="flex flex-col sm:flex-row sm:items-center gap-3 flex-1 min-w-0">
            <div class="w-full sm:w-44 flex-shrink-0">
                <select name="log_months[]" required class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded-xl sm:rounded-full text-xs font-bold uppercase tracking-wider text-[#e07243] outline-none focus:border-[#e07243] transition-all cursor-pointer">
                    <option value="" disabled selected>Assign Month</option>
                    <option value="1">January</option>
                    <option value="2">February</option>
                    <option value="3">March</option>
                    <option value="4">April</option>
                    <option value="5">May</option>
                    <option value="6">June</option>
                    <option value="7">July</option>
                    <option value="8">August</option>
                    <option value="9">September</option>
                    <option value="10">October</option>
                    <option value="11">November</option>
                    <option value="12">December</option>
                </select>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 px-4 py-1.5 bg-emerald-50/60 border border-solid border-emerald-200 text-emerald-800 rounded-full text-xs font-semibold truncate shadow-sm">
                    <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600 flex-shrink-0"></i>
                    <span class="displayed-filename truncate text-slate-600">filename.csv</span>
                </div>
            </div>
        </div>
        <div class="flex items-center justify-end flex-shrink-0">
            <button type="button" class="remove-slot-row-btn p-1.5 text-slate-400 hover:text-rose-500 hover:bg-rose-50 rounded-full transition-all cursor-pointer">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
            </button>
        </div>
    </div>
</template>

<!-- DELEGATED CORE JQUERY EVENTS EXTENSION: Manages dynamic log queries and record revokes smoothly -->
<script>
    // Asynchronously queries data from logs endpoint using current year boundaries selection
    function fetchUploadedRegistryHistory() {
        const targetYear = $("#registry_filter_year").val() || 2026;
        const viewport = $("#registry-history-viewport");

        viewport.css("opacity", "0.6");

        $.ajax({
            url: "api/get_attendance_uploads.php",
            type: "GET",
            data: {
                filter_year: targetYear
            },
            dataType: "json",
            success: function(response) {
                viewport.css("opacity", "1");
                if (response.success && response.data && response.data.length > 0) {
                    let itemsHtml = '<div class="flex flex-col gap-2">';

                    response.data.forEach(function(log) {
                        itemsHtml += `
                            <div class="flex items-center justify-between border border-slate-100 bg-white p-3 rounded-xl shadow-sm hover:border-orange-200 transition-all gap-4">
                                <div class="min-w-0">
                                    <h5 class="text-xs font-bold text-slate-700 truncate">${log.file_name}</h5>
                                    <p class="text-[10px] font-semibold text-slate-400 uppercase mt-0.5 tracking-wide">
                                        Period: <span class="text-[#e07243] font-bold">${log.month_name}</span> • Logs: ${log.row_count} rows
                                    </p>
                                </div>
                                <button type="button" class="delete-uploaded-log-btn text-slate-400 hover:text-rose-600 p-2 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer" data-id="${log.upload_id}">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </div>`;
                    });

                    itemsHtml += '</div>';
                    viewport.html(itemsHtml);
                } else {
                    viewport.html(`
                        <div class="flex flex-col items-center justify-center py-14 text-center text-slate-400 gap-1.5">
                            <i data-lucide="info" class="w-5 h-5 opacity-60 text-slate-300"></i>
                            <p class="text-[10px] uppercase font-bold tracking-wider">No files uploaded for target year.</p>
                        </div>`);
                }
                if (window.lucide) lucide.createIcons();
            },
            error: function() {
                viewport.css("opacity", "1").html(`
                    <div class="text-center py-10 text-[10px] font-bold text-rose-500 uppercase tracking-wide">
                        Handshake with logging parameters endpoint dropped.
                    </div>`);
            }
        });
    }

    // Helper method to safely configure the display state parameters of the layout status modal block
    function launchAttendanceStatusModal(title, text, styleMode, actionCallback = null) {
        $("#modal-status-title").text(title);
        $("#modal-status-message").text(text);

        const wrapper = $("#modal-status-icon-wrapper");
        const confirmBtn = $("#modal-status-close-btn");
        const cancelBtn = $("#modal-status-cancel-btn");

        // Clean trailing stylistic configuration rulesets
        wrapper.removeClass("bg-rose-50 text-rose-500 border-rose-100 bg-emerald-50 text-emerald-500 border-emerald-100 bg-amber-50 text-amber-500 border-amber-100");
        confirmBtn.removeClass("bg-[#0b0d17] bg-slate-900 border-slate-900 bg-rose-600 border-rose-600 bg-emerald-600 border-emerald-600 hover:bg-rose-700 hover:bg-emerald-700");

        if (styleMode === "confirm_danger") {
            wrapper.addClass("bg-amber-50 text-amber-500 border-amber-100");
            $("#modal-status-icon-container").html('<i id="modal-status-icon" data-lucide="alert-triangle" class="w-6 h-6"></i>');
            confirmBtn.addClass("bg-rose-600 border-rose-600 hover:bg-rose-700").text("Proceed & Delete");
            cancelBtn.removeClass("hidden");
        } else if (styleMode === "success") {
            wrapper.addClass("bg-emerald-50 text-emerald-500 border-emerald-100");
            $("#modal-status-icon-container").html('<i id="modal-status-icon" data-lucide="check-circle" class="w-6 h-6"></i>');
            confirmBtn.addClass("bg-emerald-600 border-emerald-600 hover:bg-emerald-700").text("Acknowledge & Close");
            cancelBtn.addClass("hidden");
        } else {
            wrapper.addClass("bg-rose-50 text-rose-500 border-rose-100");
            $("#modal-status-icon-container").html('<i id="modal-status-icon" data-lucide="x-circle" class="w-6 h-6"></i>');
            confirmBtn.addClass("bg-[#0b0d17] border-slate-900").text("Acknowledge & Close");
            cancelBtn.addClass("hidden");
        }

        if (window.lucide) lucide.createIcons();

        confirmBtn.off("click").on("click", function() {
            $("#attendance-status-modal").addClass("hidden");
            if (actionCallback) actionCallback();
        });

        cancelBtn.off("click").on("click", function() {
            $("#attendance-status-modal").addClass("hidden");
        });

        $("#attendance-status-modal").removeClass("hidden");
    }

    // Attach immortal body delegated dynamic event handlers
    $(document).off("change", "#registry_filter_year").on("change", "#registry_filter_year", function() {
        fetchUploadedRegistryHistory();
    });

    $(document).off("click", ".delete-uploaded-log-btn").on("click", ".delete-uploaded-log-btn", function() {
        const btn = $(this);
        const uploadId = btn.data("id");

        // Alerts confirm loop now fully routed across our custom dynamic HTML status modal mapping structure
        launchAttendanceStatusModal(
            "Confirm Deletion",
            "Are you sure you want to permanently remove this attendance log sheet registry? Dynamic matrix scorecard totals will update instantly across active targets.",
            "confirm_danger",
            function() {
                // This payload block triggers only when clicking "Proceed & Delete"
                btn.prop("disabled", true).css("opacity", "0.5");

                $.ajax({
                    url: "api/delete_attendance_upload.php",
                    type: "POST",
                    data: {
                        remove_upload_id: uploadId
                    },
                    dataType: "json",
                    success: function(res) {
                        if (res.success) {
                            fetchUploadedRegistryHistory();
                            if ($("#calendar_agent_id").val() && typeof fetchCalendarAttendanceMatrix === "function") {
                                fetchCalendarAttendanceMatrix();
                            }

                            // Show the dynamic success message status container modal map
                            launchAttendanceStatusModal("Purge Record Verified", "The file log entries tracking indexes have been unlinked successfully.", "success");

                            // Enforce automated close lifecycle timeline window constraint timeout loop at exactly 3000 milliseconds
                            setTimeout(function() {
                                $("#attendance-status-modal").addClass("hidden");
                            }, 3000);

                        } else {
                            launchAttendanceStatusModal("Transaction Failed", res.message || "The server rejected processing file revokes.", "error");
                            btn.prop("disabled", false).css("opacity", "1");
                        }
                    },
                    error: function() {
                        launchAttendanceStatusModal("Pipeline Connection Fault", "Handshake failure: Unable to establish secure communication with revocation endpoint.", "error");
                        btn.prop("disabled", false).css("opacity", "1");
                    }
                });
            }
        );
    });

    // Close buttons binding routine logic hook definitions
    $(document).on("click", "#modal-status-close-btn", function() {
        $("#attendance-status-modal").addClass("hidden");
    });

    // Run active lookups sequence automatically on initial template rendering injection
    $(document).ready(function() {
        fetchUploadedRegistryHistory();
    });
</script>

<script>
    if (typeof window.initializeAttendanceUploadHandlers === 'function') {
        window.initializeAttendanceUploadHandlers();
    }
    if (typeof window.initializeAttendanceCalendarView === 'function') {
        window.initializeAttendanceCalendarView();
    }
</script>