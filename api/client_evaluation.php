<?php
/**
 * client_evaluation.php - The Public Anonymous Form View
 */
ob_start();
require_once '../config/db.php';
require_once '../classes/SystemController.php'; 
$app = new SystemController($conn); 

$token = $_GET['token'] ?? null;
$clientEvaluationPeriod = $_GET['evaluation_period'] ?? null;

if (!$token) {
    die("
    <div style='font-family:sans-serif; text-align:center; margin-top:100px; padding:20px; color:#1e293b;'>
        <div style='display:inline-flex; padding:16px; background-color:#fef2f2; border:1px solid #fee2e2; border-radius:12px; margin-bottom:16px; color:#ef4444;'>
            <svg xmlns='http://www.w3.org/2000/svg' width='32' height='32' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><circle cx='12' cy='12' r='10'></circle><line x1='12' y1='8' x2='12' y2='12'></line><line x1='12' y1='16' x2='12.01' y2='16'></line></svg>
        </div>
        <h2 style='font-weight:800; font-size:1.5rem; letter-spacing:-0.025em; margin-bottom:8px;'>Access Token Missing</h2>
        <p style='color:#64748b; font-size:0.875rem;'>A secure routing token parameter must be supplied to load this matrix.</p>
    </div>");
}

// 🔥 MOVED TO CONTROLLER: Fetches token validation with dynamic joins
$mappingData = $app->lookupSecureClientMappingWithAgent($conn, $token);

// FIXED: Quotes stripped from SVG linecaps to prevent compilation collision
$linkExpiredMessage = '
<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-200/60 p-8 text-center animate-fade-in animate-popIn">
        <div class="w-14 h-14 bg-amber-50 text-amber-500 border border-amber-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-sm">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
        </div>
        <h3 class="text-slate-800 font-bold text-base uppercase tracking-wider mb-2">Link Expired or Invalid</h3>
        <p class="text-slate-500 text-sm font-medium leading-relaxed">This performance evaluation link asset has already been submitted or has passed its validation expiry boundary ruleset.</p>
    </div>
</div>';

if (!$mappingData) {
    die($linkExpiredMessage);
}

$agentId = $mappingData['agent_id'];
$agentName = $mappingData['agent_name'];
$agentPosition = $mappingData['agent_position'];

// 🔥 MOVED TO CONTROLLER: Evaluation period constraint lookup
$dueType = $app->calculateEvaluationMilestoneType($conn, $agentId, $clientEvaluationPeriod);

$questions = $app->getClientQuestions($conn, $agentId, $mappingData['client_id']);
$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Evaluation Portal</title>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen font-sans text-slate-800 antialiased py-6 sm:py-12 px-4 selection:bg-indigo-500 selection:text-white">

    <div class="max-w-3xl mx-auto bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden animate-fade-in">
       
        <div class="bg-slate-900 p-6 text-white border-b border-slate-800 flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
            <div class="flex items-center gap-3">
                <span class="bg-indigo-600/20 text-indigo-400 p-2.5 rounded-xl border border-indigo-500/20">
                    <i data-lucide="file-signature" class="w-5 h-5"></i>
                </span>
                <div>
                    <h2 class="text-lg font-bold tracking-tight">Performance Feedback</h2>
                    <p class="text-slate-400 text-[10px] uppercase tracking-wider mt-1">Review Cycle Period: <?= $currentYear ?></p>
                </div>
            </div>
            <span class="bg-amber-500 text-slate-950 px-3 py-1 rounded-lg text-[10px] font-bold uppercase tracking-wider self-start sm:self-auto shadow-sm">
                External Client Portal
            </span>
        </div>

        <div class="p-6 bg-slate-50/50 border-b border-slate-200/60 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wide">Evaluating Employee</span>
                <span class="text-base font-bold text-slate-800 block mt-1"><?= htmlspecialchars($agentName) ?></span>
            </div>
            <div>
                <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wide">Evaluation Period</span>
                <span class="text-sm font-bold text-indigo-600 block mt-1.5"><?= $dueType ?></span>
            </div>
        </div>

        <form action="client_evaluation_submit.php?token=<?= htmlspecialchars($token) ?>" method="POST" class="p-6 sm:p-8 space-y-6">
            <input type="hidden" name="evaluation_token" value="<?= htmlspecialchars($token) ?>">
            <input type="hidden" name="due_type" value="<?= htmlspecialchars($dueType) ?>">
           
            <div class="space-y-3">
                <?php if ($questions && $questions->num_rows > 0):
                    $currentCategory = null;
                    $count = 1;
                    while ($q = $questions->fetch_assoc()):
                        if ($currentCategory !== $q['category']):
                            $currentCategory = $q['category'];
                ?>
                            <div class="col-span-full mt-8 mb-4 flex items-center gap-4">
                                <h3 class="flex-shrink-0 text-[11px] font-bold text-indigo-600 uppercase tracking-widest flex items-center gap-2">
                                    <i data-lucide="folder-git-2" class="w-3.5 h-3.5"></i> <?= htmlspecialchars($currentCategory) ?>
                                </h3>
                                <div class="flex-grow h-px bg-slate-100"></div>
                            </div>
                        <?php endif; ?>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 rounded-xl bg-white border border-slate-100 hover:bg-slate-50/50 hover:border-slate-200 transition-all group gap-4">
                            <div class="flex items-start gap-4 flex-1 min-w-0">
                                <span class="flex-shrink-0 bg-slate-100 text-slate-400 text-xs font-bold w-8 h-8 flex items-center justify-center rounded-xl group-hover:bg-indigo-600 group-hover:text-white group-hover:shadow-md transition-all">
                                    <?= str_pad($count++, 2, '0', STR_PAD_LEFT) ?>
                                </span>
                                <div class="space-y-1 flex-1 min-w-0">
                                    <label class="text-sm font-semibold text-slate-700 block leading-snug break-words">
                                        <?= htmlspecialchars($q['question_text']) ?>
                                        <?php if (!empty($q['description'])): ?>
                                            <span title="<?= htmlspecialchars($q['description']) ?>" class="cursor-help text-slate-300 ml-1 inline-block"><i data-lucide="help-circle" class="w-3.5 h-3.5 inline"></i></span>
                                        <?php endif; ?>
                                    </label>
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-wide">Weight Parameter: <?= $q['weight'] ?>%</p>
                                </div>
                            </div>

                            <div class="flex-shrink-0 w-full sm:w-auto">
                                <input type="number" name="score[<?= $q['id'] ?>]" min="70" max="100" placeholder="70-100" step="0.01"
                                    class="w-full sm:w-32 p-3 border border-slate-200 rounded-xl bg-white focus:ring-4 focus:ring-indigo-500/10 focus:border-indigo-500 outline-none text-sm font-bold text-indigo-600 transition-all text-center shadow-sm" required>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>

            <div class="mt-10 pt-6 border-t border-slate-100">
                <div class="flex items-center gap-2 mb-3">
                    <span class="w-2 h-2 rounded-full bg-indigo-500 animate-pulse"></span>
                    <label class="text-[10px] font-bold uppercase text-slate-400 tracking-wider">Client Comments</label>
                </div>
                <textarea name="comment_general" placeholder="Provide general contextualized overview remarks tracking progress variables for this employee lifecycle cycle period..."
                    class="w-full p-4 border border-slate-200 rounded-xl bg-slate-50/50 focus:bg-white focus:ring-4 focus:ring-indigo-500/5 focus:border-indigo-500 outline-none text-sm font-medium leading-relaxed text-slate-600 transition-all min-h-[120px]" required></textarea>
            </div>

            <div class="pt-4 flex justify-end">
                <button type="submit" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-700 text-white py-4 px-10 rounded-xl font-bold text-xs uppercase tracking-wider transition-all active:scale-[0.99] shadow-lg shadow-indigo-600/10 flex items-center justify-center gap-2 group">
                    <i data-lucide="check" class="w-4 h-4 group-hover:scale-110 transition-transform"></i>
                    <span>Submit Score Sheet</span>
                </button>
            </div>
        </form>
    </div>
   
    <style>
        @keyframes popIn {
            from { opacity: 0; transform: scale(0.97) translateY(6px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .animate-fade-in { animation: popIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.lucide) {
                lucide.createIcons();
            }
        });
    </script>
</body>
</html>