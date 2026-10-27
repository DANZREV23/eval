/**
 * assets/js/dashboard-engine.js
 * Modular Single Page Application Routing & Async Ledger Processing Engine
 */

$(document).ready(function() {
    // Initialize icons globally on initial layout loading completion
    if (window.lucide) {
        lucide.createIcons();
    }

    // =========================================================================
    // CORE SPA TAB ROUTER AGGREGATION & CONTENT RE-BUFFERING
    // =========================================================================
    $(document).on('click', '.spa-nav-link, a[href^="?tab="]', function(e) {
        if ($(this).hasClass('non-spa-action')) return;
        
        e.preventDefault();
        const targetUrl = $(this).attr('href');
        if (!targetUrl || targetUrl === 'index.php') return;

        const urlParams = new URLSearchParams(targetUrl.split('?')[1]);
        const tabValue = urlParams.get('tab') || 'home';

        loadTabContent(tabValue, targetUrl, true);
    });

    // 🔥 Add this or update the function definition in assets/js/dashboard-engine.js so it is globally exposed:
    window.loadTabContent = function loadTabContent(tabName, fullUrl, pushToHistory = true) {
        const loader = $('#spa-loader');
        const contentArea = $('#main-content-area');
        const headerHeading = $('#page-title-heading');

        loader.removeClass('hidden');

        // Extract all parameters safely from your notification url string payload
        const queryString = fullUrl.indexOf('?') !== -1 ? fullUrl.split('?')[1] : '';
        const requestUrlParams = new URLSearchParams(queryString);
        const requestPayload = { ajax_render: '1', tab: tabName };

        requestUrlParams.forEach((value, key) => {
            if (key !== 'tab') {
                requestPayload[key] = value;
            }
        });

        $.ajax({
            url: window.location.pathname,
            type: 'GET',
            data: requestPayload,
            success: function(responseHtml) {
                contentArea.removeClass('animate-fade-in');
                
                setTimeout(() => {
                    contentArea.html(responseHtml).addClass('animate-fade-in');
                    loader.addClass('hidden');
                    if (window.lucide) lucide.createIcons();

                    if (tabName === 'system_logs' && typeof window.initializeSystemLogsComponent === 'function') {
                        window.initializeSystemLogsComponent();
                    }
                    if (tabName === 'attendance_logs') {
                        if (typeof window.initializeAttendanceUploadHandlers === 'function') {
                            window.initializeAttendanceUploadHandlers();
                        }
                        if (typeof window.initializeAttendanceCalendarView === 'function') {
                            window.initializeAttendanceCalendarView();
                        }
                    }
                    
                    const humanReadableTitle = tabName.replace('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
                    headerHeading.text(humanReadableTitle === 'Home' ? 'ESPC Dashboard' : `ESPC ${humanReadableTitle}`);
                }, 50);

                $('.spa-nav-link').removeClass('sidebar-link-active');
                $(`[data-tab="${tabName}"]`).addClass('sidebar-link-active');

                if (pushToHistory) {
                    history.pushState({ tab: tabName, url: fullUrl }, '', fullUrl);
                }
            },
            error: function() {
                loader.addClass('hidden');
                alert('Component navigation routing layout loading crashed.');
            }
        });
    }

    // =========================================================================
    // SYSTEM ATOMIC ATTENDANCE LOOPS ASYNC DELEGATOR ENGINE
    // =========================================================================
    window.initializeAttendanceUploadHandlers = function() {
        const $dropZone = $('#attendance-drop-zone');
        const $hiddenInput = $('#bulk_attendance_csv_hidden');
        const $stackContainer = $('#manual-files-stack-container');
        const $fileText = $('#attendance-file-text');
        const templateHtml = document.getElementById('manual-row-template')?.innerHTML;

        const $form = $('#attendance-async-upload-form');
        const $submitBtn = $('#attendance-submit-btn');
        const $spinner = $('#attendance-btn-spinner');
        const $btnText = $('#attendance-btn-text');

        const $progressContainer = $('#upload-progress-container');
        const $progressBar = $('#upload-progress-bar');
        const $progressText = $('#progress-status-text');
        const $progressPercent = $('#progress-percentage');

        const $statusModal = $('#attendance-status-modal');
        const $modalBox    = $('#status-modal-box');
        const $modalIconWrapper = $('#modal-status-icon-wrapper');
        const $modalIcon   = $('#modal-status-icon');
        const $modalTitle  = $('#modal-status-title');
        const $modalMsg    = $('#modal-status-message');
        const $modalCloseBtn = $('#modal-status-close-btn');

        let selectedFilesCollection = [];

        if (!$form.length) return;

        $dropZone.off('click').on('click', function(e) {
            if (e.target !== $hiddenInput[0]) { $hiddenInput.click(); }
        });

        $hiddenInput.off('change').on('change', function() {
            processIncomingFileBatch(this.files);
            $(this).val(''); 
        });

        $dropZone.off('dragover dragleave drop');
        $dropZone.on('dragover', function(e) { e.preventDefault(); $dropZone.addClass('border-orange-400 bg-orange-50/20'); });
        $dropZone.on('dragleave', function(e) { e.preventDefault(); $dropZone.removeClass('border-orange-400 bg-orange-50/20'); });
        $dropZone.on('drop', function(e) {
            e.preventDefault();
            $dropZone.removeClass('border-orange-400 bg-orange-50/20');
            processIncomingFileBatch(e.originalEvent.dataTransfer.files);
        });
        // $dropZone.on('dragover', function(e) { e.preventDefault(); $dropZone.addClass('border-orange-400 bg-orange-50/20'); });
        // $dropZone.on('dragleave drop', function(e) { e.preventDefault(); $dropZone.removeClass('border-orange-400 bg-orange-50/20'); });
        // $dropZone.on('drop', function(e) {
        //     e.preventDefault();
        //     $dropZone.removeClass('border-orange-400 bg-orange-50/20');
        //     processIncomingFileBatch(e.originalEvent.dataTransfer.files);
        // });

        $modalCloseBtn.off('click').on('click', function() {
            $statusModal.addClass('hidden').removeClass('flex');
            $modalBox.addClass('scale-95');
        });

        function displayStatusModal(isSuccess, title, msgHtml) {
            $progressContainer.addClass('hidden'); 
            $modalIconWrapper.removeClass('bg-emerald-50 border-emerald-200 text-emerald-500 bg-rose-50 border-rose-200 text-rose-500 bg-amber-50 border-amber-200 text-amber-500');
            $modalCloseBtn.removeClass('bg-emerald-600 hover:bg-emerald-700 border-emerald-600 bg-rose-600 hover:bg-rose-700 border-rose-600 bg-slate-900 border-slate-900 shadow-emerald-100 shadow-rose-100');

            if (isSuccess) {
                $modalIconWrapper.addClass('bg-emerald-50 border-emerald-200 text-emerald-500');
                $modalIcon.attr('data-lucide', 'check-circle2');
                $modalTitle.text(title).removeClass('text-rose-600 text-amber-600').addClass('text-emerald-600');
                $modalCloseBtn.addClass('bg-emerald-600 hover:bg-emerald-700 border-emerald-600 shadow-emerald-100').text('Great, continue');
            } else {
                $modalIconWrapper.addClass('bg-rose-50 border-rose-200 text-rose-500');
                $modalIcon.attr('data-lucide', 'alert-triangle');
                $modalTitle.text(title).removeClass('text-emerald-600 text-amber-600').addClass('text-rose-600');
                $modalCloseBtn.addClass('bg-rose-600 hover:bg-rose-700 border-rose-600 shadow-rose-100').text('Review & Fix errors');
            }

            $modalMsg.html(msgHtml);
            $statusModal.removeClass('hidden').addClass('flex');
            setTimeout(() => { $modalBox.removeClass('scale-95'); }, 10);
            if (window.lucide) lucide.createIcons();
        }

        function processIncomingFileBatch(files) {
            if (files.length === 0 || !templateHtml) return;

            const monthsMap = {
                jan: "1", feb: "2", mar: "3", apr: "4", may: "5", jun: "6", 
                jul: "7", aug: "8", sep: "9", oct: "10", nov: "11", dec: "12"
            };

            Array.from(files).forEach(file => {
                if (!file.name.toLowerCase().endsWith('.csv')) {
                    displayStatusModal(false, 'Invalid File Type', `The file <strong>${file.name}</strong> is not a valid CSV matrix log. Please upload files with .csv extension parameters.`);
                    return;
                }

                const uniqueFileIndexId = Date.now() + Math.random().toString(36).substr(2, 5);
                selectedFilesCollection.push({ id: uniqueFileIndexId, fileObject: file });

                let $newRow = $(templateHtml);
                $newRow.attr('data-file-ref-id', uniqueFileIndexId);
                $newRow.find('.displayed-filename').text(file.name);

                const lowerName = file.name.toLowerCase();
                let detectedMonthCode = "";
                
                Object.keys(monthsMap).forEach(key => {
                    if (lowerName.includes(key)) { detectedMonthCode = monthsMap[key]; }
                });

                if (detectedMonthCode !== "") {
                    $newRow.find('select[name="log_months[]"]').val(detectedMonthCode);
                }

                $newRow.find('.remove-slot-row-btn').on('click', function() {
                    selectedFilesCollection = selectedFilesCollection.filter(f => f.id !== uniqueFileIndexId);
                    $newRow.remove();
                    if ($stackContainer.children().length === 0) {
                        $stackContainer.addClass('hidden');
                        $fileText.text('Drag & Drop Multiple Attendance CSVs Here');
                    }
                });

                $stackContainer.append($newRow).removeClass('hidden');
            });

            if (window.lucide) lucide.createIcons();
            $fileText.html(`Package Initialized: <span class="text-[#e07243] font-bold">${selectedFilesCollection.length} Ledger Slots Active</span>`);
        }

                $form.off('submit').on('submit', function(e) {
                    e.preventDefault();
                    
                    if (selectedFilesCollection.length === 0) {
                        displayStatusModal(false, 'Package Empty', 'Please drop or browse multiple CSV ledger logs to form a transmission matrix packet before attempting execution.');
                        return;
                    }

                    $submitBtn.prop('disabled', true);
                    $spinner.removeClass('hidden');
                    $btnText.text('Uploading Packaged Bundle...');

                    $progressBar.css('width', '0%');
                    $progressPercent.text('0%');
                    $progressContainer.removeClass('hidden');

                    var structuredFormData = new FormData();
                    structuredFormData.append('log_year', $('#upload_year_select').val());

                    $stackContainer.children().each(function() {
                        const referenceId = $(this).attr('data-file-ref-id');
                        const selectedMonth = $(this).find('select[name="log_months[]"]').val();
                        const matchRecord = selectedFilesCollection.find(f => f.id === referenceId);

                        if (matchRecord && selectedMonth) {
                            structuredFormData.append('attendance_csv[]', matchRecord.fileObject);
                            structuredFormData.append('log_months[]', selectedMonth);
                        }
                    });

                    $.ajax({
                        url: window.location.pathname,
                        type: 'POST',
                        data: structuredFormData,
                        dataType: 'json',
                        cache: false,
                        contentType: false,
                        processData: false,
                        xhr: function() {
                            var myXhr = $.ajaxSettings.xhr();
                            if (myXhr.upload) {
                                myXhr.upload.addEventListener('progress', function(e) {
                                    if (e.lengthComputable) {
                                        var progressVal = Math.round((e.loaded * 100) / e.total);
                                        $progressBar.css('width', progressVal + '%');
                                        $progressPercent.text(progressVal + '%');
                                    }
                                }, false);
                            }
                            return myXhr;
                        },
                        success: function(res) {
                            if (res.status === 'success') {
                                displayStatusModal(true, 'Upload Completed Successfully', res.message);
                                $form[0].reset();
                                $stackContainer.html('').addClass('hidden');
                                selectedFilesCollection = [];
                                $fileText.text('Drag & Drop Multiple Attendance CSVs Here');
                            } else {
                                displayStatusModal(false, 'Batch Processing Failed', `<strong>The pipeline execution rejected parameters with the following message:</strong><br><p class="mt-2 text-slate-500 font-mono text-[11px] bg-slate-100 p-2.5 rounded-xl text-left break-all">${res.message}</p>`);
                            }
                        },
                        error: function() {
                            displayStatusModal(false, 'Network Routing Error', 'An unexpected network routing disruption truncated the active form data stream package pipeline transaction.');
                        },
                        complete: function() {
                            $submitBtn.prop('disabled', false);
                            $spinner.addClass('hidden');
                            $btnText.text('Upload Ledger Package');
                        }
                    });
                });
            };

    window.initializeAttendanceUploadHandlers();

    // =========================================================================
    // SYSTEM REVIEWS LOG ACTIVITY PAGINATION & FILTERS MODULE
    // =========================================================================
    let activeLogSectionFilter = 'all';
    const rowsPerPage = 25; 
    let currentLogPage = 1;

    window.initializeSystemLogsComponent = function() {
        if (window.lucide) lucide.createIcons();
        $(document).off('keyup', '#logMasterSearch').on('keyup', '#logMasterSearch', function() { currentLogPage = 1; filterSystemLogsRows(); });
        $(document).off('click', '.log-stat-card').on('click', '.log-stat-card', function() {
            const chosenFilter = $(this).attr('data-log-filter') || $(this).data('log-filter');
            $('.log-stat-card').removeClass('ring-2 ring-[#e07243] border-[#e07243]');
            if (activeLogSectionFilter === chosenFilter) { activeLogSectionFilter = 'all'; } 
            else { activeLogSectionFilter = chosenFilter; $(this).addClass('ring-2 ring-[#e07243] border-[#e07243]'); }
            currentLogPage = 1; filterSystemLogsRows();
        });
        $(document).off('click', '.log-page-num-btn').on('click', '.log-page-num-btn', function() { currentLogPage = $(this).data('log-page'); filterSystemLogsRows(); });
        $(document).off('click', '#logPrevPage').on('click', '#logPrevPage', function() { if (currentLogPage > 1) { currentLogPage--; filterSystemLogsRows(); } });
        $(document).off('click', '#logNextPage').on('click', '#logNextPage', function() { currentLogPage++; filterSystemLogsRows(); });
        $(document).off('click', '.inspect-log-meta-btn').on('click', '.inspect-log-meta-btn', function(e) {
            e.preventDefault();
            const rawData = $(this).attr('data-metadata');
            if (!rawData) return;
            try {
                const parsedObj = typeof rawData === 'string' ? JSON.parse(rawData) : rawData;
                document.getElementById('modalJsonPre').textContent = JSON.stringify(parsedObj, null, 4);
            } catch(err) { document.getElementById('modalJsonPre').textContent = rawData; }
            $('#logMetaInspectorModal').removeClass('hidden').css('display', 'flex');
            if (window.lucide) lucide.createIcons();
        });
        window.closeLogMetaModal = function() { $('#logMetaInspectorModal').addClass('hidden').css('display', 'none'); };
        setTimeout(function() { filterSystemLogsRows(); }, 60);
    };

    function filterSystemLogsRows() {
        const queryTerm = $('#logMasterSearch').val() ? $('#logMasterSearch').val().toLowerCase() : '';
        let visibleRowsArray = [];
        $('#systemLogTableBody tr.log-data-row').hide().each(function() {
            const rowBodyText = $(this).text().toLowerCase();
            const rowModule = $(this).attr('data-module') || $(this).data('module'); 
            if (rowBodyText.indexOf(queryTerm) > -1 && (activeLogSectionFilter === 'all' || rowModule === activeLogSectionFilter)) {
                visibleRowsArray.push(this);
            }
        });
        const totalMatchedLogs = visibleRowsArray.length;
        const totalLogPages = Math.ceil(totalMatchedLogs / rowsPerPage) || 1;
        if (currentLogPage > totalLogPages) currentLogPage = totalLogPages;
        const startIndexOffset = (currentLogPage - 1) * rowsPerPage;
        const endIndexOffset = startIndexOffset + rowsPerPage;
        const itemsToDisplay = $(visibleRowsArray).slice(startIndexOffset, endIndexOffset);
        itemsToDisplay.show();
        $('#logDisplayCount').text(itemsToDisplay.length);
        renderLogPaginationControls(totalLogPages);
    }

    function renderLogPaginationControls(totalLogPages) {
        let controlsHtml = '';
        controlsHtml += `<button type="button" id="logPrevPage" ${currentLogPage === 1 ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[10px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">← Prev</button>`;
        for (let i = 1; i <= totalLogPages; i++) {
            controlsHtml += `<button type="button" class="log-page-num-btn px-2.5 py-1.5 rounded-lg border font-bold text-[10px] transition-all cursor-pointer ${currentLogPage === i ? 'bg-[#0b0d17] text-white border-[#0b0d17]' : 'bg-white text-[#424856] border-[#e2e4e9] hover:bg-[#f0f2f5]'}" data-log-page="${i}">${i}</button>`;
        }
        controlsHtml += `<button type="button" id="logNextPage" ${currentLogPage === totalLogPages ? 'disabled' : ''} class="px-2.5 py-1.5 rounded-lg border border-[#e2e4e9] font-bold text-[10px] uppercase tracking-wider text-[#565d6d] hover:bg-white disabled:opacity-40 disabled:hover:bg-transparent transition-all select-none cursor-pointer">Next →</button>`;
        $("#logPaginationControls").html(controlsHtml);
    }

    window.onpopstate = function(event) {
        if (event.state && event.state.tab) {
            loadTabContent(event.state.tab, event.state.url, false);
        } else {
            const initialParams = new URLSearchParams(window.location.search);
            loadTabContent(initialParams.get('tab') || 'home', window.location.href, false);
        }
    };

    // =========================================================================
    // DYNAMIC HISTORICAL VISUAL CALENDAR GENERATOR
    // =========================================================================
    window.initializeAttendanceCalendarView = function() {
        const $agentSelect = $('#calendar_agent_id');
        const $monthSelect = $('#calendar_month');
        const $yearSelect  = $('#calendar_year');
        const $grid        = $('#calendar-grid-viewport');
        const $overlay     = $('#calendar-overlay');

        if (!$agentSelect.length) return;

        $agentSelect.off('change').on('change', syncCalendarLogs);
        $monthSelect.off('change').on('change', syncCalendarLogs);
        $yearSelect.off('change').on('change', syncCalendarLogs);

        renderBlankCalendar();

        function renderBlankCalendar() {
            const month = parseInt($monthSelect.val());
            const year = parseInt($yearSelect.val());
            
            const firstDayIdx = new Date(year, month - 1, 1).getDay();
            const totalDays = new Date(year, month, 0).getDate();
            
            let gridHtml = '';
            
            for (let i = 0; i < firstDayIdx; i++) {
                gridHtml += `<div class="min-h-[50px] bg-gray-50 border border-gray-100 rounded-xl opacity-30"></div>`;
            }
            
            for (let day = 1; day <= totalDays; day++) {
                gridHtml += `
                    <div class="min-h-[52px] sm:min-h-[60px] border border-gray-200 rounded-xl p-1.5 flex flex-col justify-between bg-white text-slate-700 shadow-sm">
                        <span class="text-[10px] font-bold text-gray-400 leading-none">${day}</span>
                        <div class="text-center font-black text-xs h-5 flex items-center justify-center text-slate-300">-</div>
                    </div>
                `;
            }
            
            $grid.html(gridHtml);
        }

        function syncCalendarLogs() {
            const agentId = $agentSelect.val();
            if (!agentId) {
                renderBlankCalendar();
                return;
            }

            const month = parseInt($monthSelect.val());
            const year = parseInt($yearSelect.val());
            
            $overlay.removeClass('hidden');

            $.ajax({
                url: window.location.pathname,
                type: 'GET',
                data: { fetch_calendar_logs: '1', agent_id: agentId, month: month, year: year },
                dataType: 'json',
                success: function(attendanceLogsMap) {
                    const firstDayIdx = new Date(year, month - 1, 1).getDay();
                    const totalDays = new Date(year, month, 0).getDate();
                    
                    let gridHtml = '';
                    
                    for (let i = 0; i < firstDayIdx; i++) {
                        gridHtml += `<div class="min-h-[50px] bg-gray-50 border border-gray-100 rounded-xl opacity-30"></div>`;
                    }
                    
                    for (let day = 1; day <= totalDays; day++) {
                        const isoDateKey = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                        const statusCodesList = attendanceLogsMap[isoDateKey] || null;
                        
                        let combinedBadgesHtml = '';

                        if (statusCodesList && Array.isArray(statusCodesList)) {
                            statusCodesList.forEach(code => {
                                let badgeStyleClass = "bg-slate-100 text-slate-700 border border-slate-300";
                                switch (code) {
                                    case 'P':    badgeStyleClass = "bg-emerald-500 text-white border border-emerald-600"; break;
                                    case 'L':    badgeStyleClass = "bg-amber-500 text-white border border-amber-600"; break;
                                    case 'A':    badgeStyleClass = "bg-red-500 text-white border border-red-600"; break;
                                    case 'HDL*': 
                                    case 'HD':   badgeStyleClass = "bg-purple-500 text-white border border-purple-600 text-[10px]"; break;
                                    case 'UT':   badgeStyleClass = "bg-indigo-500 text-white border border-indigo-600"; break;
                                    case '--':   badgeStyleClass = "bg-slate-300 text-slate-700 border border-slate-400"; break;
                                }
                                combinedBadgesHtml += `<div class="w-full rounded-md font-extrabold text-[10px] h-5 flex items-center justify-center tracking-tighter ${badgeStyleClass}">${code}</div>`;
                            });
                        } else {
                            combinedBadgesHtml = `<div class="w-full rounded-md font-extrabold text-[11px] h-6 flex items-center justify-center tracking-tighter text-slate-300">-</div>`;
                        }

                        gridHtml += `
                            <div class="min-h-[52px] sm:min-h-[60px] border border-gray-200 rounded-xl p-1.5 flex flex-col justify-between bg-white shadow-sm transition-all hover:border-orange-300">
                                <span class="text-[10px] font-bold text-gray-400 leading-none">${day}</span>
                                <div class="w-full flex flex-col gap-0.5 items-center justify-center mt-1">
                                    ${combinedBadgesHtml}
                                </div>
                            </div>
                        `;
                    }
                    
                    $grid.html(gridHtml);
                },
                complete: function() {
                    $overlay.addClass('hidden');
                }
            });
        }
    };

    window.initializeAttendanceCalendarView();

    // =========================================================================
    // LIVE SCORECARD PACKET SUBMISSION ROUTER LOCKDOWN
    // =========================================================================
    $('#evaluationPerformanceForm').on('submit', function() {
        const $overlay = $('#evaluation-submit-overlay');
        const $submitBtn = $('#evaluationFormSubmitBtn');

        $overlay.removeClass('hidden').addClass('flex animate-fade-in');
        
        $submitBtn.prop('disabled', true)
                  .addClass('opacity-50 cursor-not-allowed')
                  .find('span').text('Transmitting Scorecard...');
                  
        return true; 
    });

    // 🔥 CRITICAL: Force your loadTabContent function into the absolute global browser window scope interface
    window.loadTabContent = loadTabContent;

    // 🔥 GLOBAL WINDOW LISTENER: Intercepts notification triggers securely across framework trees
    window.addEventListener('trigger-spa-route', function(event) {
        const targetData = event.detail;
        if (targetData && typeof window.loadTabContent === 'function') {
            window.loadTabContent(targetData.tab, targetData.url, true);
        }
    });
    $(document).ready(function() {
        const urlBarParams = new URLSearchParams(window.location.search);
        
        // 🔥 NEW: Catch incoming notifications links on immediate load routing
        if (urlBarParams.has('tab') && urlBarParams.has('agent_id')) {
            const currentTab = urlBarParams.get('tab');
            const currentUrl = window.location.search;
            
            // Force-load the component mapping container context directly
            if (typeof loadTabContent === 'function') {
                loadTabContent(currentTab, currentUrl, false);
            }
        }
    });

    // 🔥 REAL-TIME ENGINE: Automatic Background Polling Worker Strategy
    $(document).ready(function() {
        // Only engage engine background tasks if an active notification matrix context layout is rendering
        if ($('#notification-items-container').length === 0) return;

        function pollLiveNotificationFeed() {
            $.ajax({
                url: 'index.php?fetch_live_notifications_feed=1',
                type: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (!response) return;

                    // 1. Hot-swap tracking items template nodes dynamically
                    $('#notification-items-container').html(response.html);
                    
                    // 2. Refresh action labels indicators display
                    $('#notification-action-indicator').text(response.unread_count + ' New');

                    // 3. Update the floating bell red badge layer cleanly
                    const bellButton = $('#notification-badge-count').parent();
                    $('#notification-badge-count').remove(); // Clear old instance configuration

                    if (response.unread_count > 0) {
                        bellButton.append(`
                            <span id="notification-badge-count" class="absolute top-1 right-1 flex h-4 w-4 items-center justify-center rounded-full bg-rose-500 text-[9px] font-black text-white ring-2 ring-white">
                                ${response.unread_count}
                            </span>
                        `);
                    }
                    
                    // Keep UI vectors like Lucide vector SVGs initialized on incoming dynamic updates
                    if (window.lucide) lucide.createIcons();
                },
                error: function() {
                    // Fail silently to avoid breaking active UI user interaction workflows
                }
            });
        }

        // Run interval sequence loops locked cleanly to 10 seconds benchmarks
        setInterval(pollLiveNotificationFeed, 10000);
    });
});

// Ensure helper functions are bound globally to window
window.showLoadingModal = function(
    title = "Processing Request", 
    message = "Please hold while the operation processes...", 
    icon = "loader-2", 
    badgeText = "Transaction Active"
) {
    $("#globalLoadingTitle").text(title);
    $("#globalLoadingMessage").text(message);
    $("#globalLoadingBadge").text(badgeText);
    $("#globalLoadingIcon").html(`<i data-lucide="${icon}" class="w-6 h-6 animate-pulse"></i>`);

    if (window.lucide) {
        lucide.createIcons();
    }

    $("#globalLoadingModal").removeClass("hidden").css("display", "flex");
};

window.hideLoadingModal = function() {
    $("#globalLoadingModal").addClass("hidden").css("display", "none");
};

/**
 * Opens the notification detail modal for HR or Supervisors.
 * @param {number} notifId - The notification ID.
 * @param {string} source - 'notifications' or 'evaluation_notifications'
 */
window.openNotificationDetailsModal = function(notifId, source = 'notifications') {
    if (!notifId) return;

    // Optional: Trigger global loading overlay if available
    if (typeof window.showLoadingModal === 'function') {
        window.showLoadingModal("Loading Details", "Fetching notification log entry...", "bell", "System Registry");
    }
    
    $.ajax({
        url: 'api/get_notification_details.php',
        type: 'GET',
        dataType: 'json',
        data: { notif_id: notifId, source: source },
        success: function(response) {
            if (typeof window.hideLoadingModal === 'function') {
                window.hideLoadingModal();
            }

            if (response.success) {
                const item = response.data;

                $('#notifDetailOrigin').text(item.origin || 'System Registry');
                $('#notifDetailTitle').text(item.title || 'System Notification');
                $('#notifDetailMessage').text(item.message || 'No description provided.');
                $('#notifDetailAgent').text(item.agent_name || 'System User');
                $('#notifDetailCycle').text((item.reference_cycle || 'General') + (item.eval_year ? ` (${item.eval_year})` : ''));
                
                const formattedDate = new Date(item.created_at).toLocaleString('en-US', {
                    month: 'short', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
                });
                $('#notifDetailDate').text(formattedDate);

                // Set dynamic badge & button link according to notification context
                let targetUrl = `index.php?tab=send_evaluation&target_agent=${item.agent_id}&manual_cycle=${encodeURIComponent(item.reference_cycle || '')}`;
                let typeBadgeText = item.notification_type || 'Notice';

                if (item.notification_type === 'scorecard_acknowledged') {
                    typeBadgeText = 'Agent Confirmed Receipt';
                } else if (item.notification_type === 'scorecard_dispatched') {
                    typeBadgeText = 'Email Dispatched';
                }

                $('#notifDetailTypeBadge').text(typeBadgeText.toUpperCase());
                $('#notifDetailActionBtn').attr('href', targetUrl);

                // Render Lucide icons inside modal
                if (window.lucide) lucide.createIcons();

                // Open modal
                $('#notificationDetailsModal').removeClass('hidden').css('display', 'flex');
            } else {
                alert("Error: " + response.message);
            }
        },
        error: function() {
            if (typeof window.hideLoadingModal === 'function') {
                window.hideLoadingModal();
            }
            alert("Failed to communicate with notification details API endpoint.");
        }
    });
};

window.closeNotificationDetailsModal = function() {
    $('#notificationDetailsModal').addClass('hidden').css('display', 'none');
};

window.handleNotificationClick = function(event, el, fallbackUrl, isHR) {
    event.preventDefault();
    event.stopPropagation();

    const targetId = el.getAttribute('data-notif-id');
    const isItemUnread = el.getAttribute('data-unread') === 'true';

    // 1. Mark as read on backend if unread
    if (isItemUnread) {
        $.post('index.php', { mark_notification_read: '1', notification_id: targetId });
        el.setAttribute('data-unread', 'false');
        el.classList.remove('bg-orange-50/40', 'hover:bg-orange-50/70');
        el.classList.add('bg-white', 'hover:bg-slate-50/80');
        $(el).find('.status-dot').removeClass('bg-[#e07243]').addClass('bg-slate-300');
        
        const badge = $('#notification-badge-count');
        if (badge.length) {
            let currentCount = parseInt(badge.text().trim(), 10) || 0;
            currentCount--;
            if (currentCount <= 0) {
                badge.remove();
                $('#notification-action-indicator').text('0 New');
            } else {
                badge.text(currentCount);
                $('#notification-action-indicator').text(currentCount + ' New');
            }
        }
    }

    // 2. HR receives Modal, Supervisor redirects
    if (isHR) {
        if (typeof window.openNotificationDetailsModal === 'function') {
            window.openNotificationDetailsModal(targetId, 'notifications');
        } else {
            console.error('openNotificationDetailsModal is not loaded.');
        }
    } else if (fallbackUrl) {
        window.location.href = fallbackUrl;
    }
};