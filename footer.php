<footer class="mt-20 border-t border-slate-200 bg-white p-6 text-xs font-bold text-slate-400">
    <div class="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-center gap-4">
        
        <div class="flex flex-col sm:flex-row items-center gap-2 sm:gap-4 text-center sm:text-left">
            <span class="text-slate-800 font-black tracking-wider uppercase flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-indigo-600"></span>
                Performance Review Ledger
            </span>
            <span class="hidden sm:inline text-slate-200">|</span>
            <p class="font-medium text-[11px]">
                &copy; <?= date('Y') ?> ESPC EVALUATION SYSTEM - Automated Tracking. All rights reserved.
            </p>
        </div>

        <div class="flex flex-wrap justify-center items-center gap-3 text-[10px] tracking-wider uppercase font-black">
            <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1 text-slate-600 shadow-sm">
                <span class="text-indigo-500">📅</span> Cycle: <?= date('Y') ?>
            </div>
            
            <div class="flex items-center gap-1.5 bg-emerald-50/60 border border-emerald-100 rounded-lg px-2.5 py-1 text-emerald-700 shadow-sm">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                DB Synced
            </div>

            <!-- <div class="flex items-center gap-1 bg-slate-100 text-slate-500 border border-slate-200 rounded-lg px-2 py-1">
                v1.0.0-test-build
            </div> -->
        </div>

    </div>

    <!-- <div class="max-w-7xl mx-auto mt-4 pt-4 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center text-[10px] font-medium text-slate-400 gap-2">
        <p class="text-center sm:text-left leading-relaxed">
            Security Warning: This application handles protected human resource evaluations. Unauthorized data extraction protocols are strictly logged.
        </p>
        <div class="flex gap-4 font-bold text-slate-500 whitespace-nowrap">
            <a href="#" class="hover:text-indigo-600 transition-colors">Privacy Policy</a>
            <a href="#" class="hover:text-indigo-600 transition-colors">System Support</a>
        </div>
    </div> -->
</footer>
<script>
    $(document).ready(function() {
        $(document).on('click', '.nav-link', function(e) {
            e.preventDefault();
            const url = $(this).attr('href');

            // UI Feedback
            $('.nav-link').removeClass('sidebar-link-active');
            $(this).addClass('sidebar-link-active');

            $('#main-content-area').fadeOut(150, function() {
                $(this).load(url + ' #main-content-area > *', function() {
                    $(this).fadeIn(200);
                    window.history.pushState(null, '', url);
                });
            });
        });

        // Handle Back Button
        window.onpopstate = function() {
            location.reload();
        };
    });
    
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            // Force redirect to the main summary tab without an agent ID
            window.location.href = 'index.php?tab=summary';
        }
    });

    // If you are using Alpine, ensure x-cloak is handled in your CSS 
    // to prevent the modal from "flashing" on load
    document.head.insertAdjacentHTML('beforeend', '<style>[x-cloak] { display: none !important; }</style>');
</script>