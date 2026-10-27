<?php
/**
 * client_evaluation_submit.php - Zero-Login Client Evaluation Endpoint
 * Authenticates client and agent targets exclusively using cryptographic URL tokens.
 */

require_once '../config/db.php';
require_once '../classes/SystemController.php';

$app = new SystemController($conn);

// Initialize feedback variables to render cleanly inside our responsive framework below
$renderContent = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Extract token from URL parameter string or POST payload
    $token = $_GET['token'] ?? $_POST['evaluation_token'] ?? null;

    if (!$token) {
        $renderContent = '
        <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
            <div class="w-14 h-14 sm:w-16 sm:h-16 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-rose-100">🛑</div>
            <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Signature Token Missing</h3>
            <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Invalid or missing secure verification parameters. Authentication mapping validation failed.</p>
        </div>';
    } else {
        // 2. Look up token details inside database registry mapping via controller method
        $mappingData = $app->lookupSecureClientToken($conn, $token);

        if (!$mappingData) {
            $renderContent = '
            <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
                <div class="w-14 h-14 sm:w-16 sm:h-16 bg-amber-50 text-amber-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-amber-100">ℹ️</div>
                <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Link Expired or Invalid</h3>
                <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">This evaluation link has already been submitted or has expired. If you believe this is an error, please contact your administrator for assistance.</p>
            </div>';
        } else {
            // 3. Set variables securely directly from database map context
            $evaluatorId      = $mappingData['client_id'];
            $agentId          = $mappingData['agent_id'];
            $role             = 'Client'; 
            $year             = date('Y');
            $scores           = $_POST['score'] ?? [];     
            $comments         = $_POST['comment'] ?? [];   
            $comments_general = $_POST['comment_general'] ?? '';
            $dueType          = $_POST['due_type'] ?? null;
            $evaluation_conduct_rating = $_POST['conduct_category_overall_rating'] ?? '';

            if (empty($scores)) {
                $renderContent = '
                <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
                    <div class="w-14 h-14 sm:w-16 sm:h-16 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-rose-100">⚠️</div>
                    <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Empty Submission</h3>
                    <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Evaluation metrics score fields cannot be blank. Please return to the scorecard form matrix and try again.</p>
                </div>';
            } else {
                // Check for double submissions via controller method
                $duplicateExists = $app->checkDuplicateClientEvaluation($conn, $agentId, $evaluatorId, $role, $dueType, $year);

                if ($duplicateExists) {
                    // Burn token securely via controller method to prevent looping linkage attempts
                    $app->burnSecureClientToken($conn, $token);

                    $renderContent = '
                    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 bg-amber-50 text-amber-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-amber-100">ℹ️</div>
                        <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Submission Restricted</h3>
                        <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Our records indicate that the <span class="font-bold text-slate-700">Client department</span> has already completed the evaluation for this employee during the current cycle. Thank you for your commitment to ensuring timely feedback.</p>
                    </div>';
                } else {
                    // 4. Delegate Secure Transaction Execution Sequence to Controller Method
                    $submitPayload = [
                        'agent_id'         => $agentId,
                        'evaluator_id'     => $evaluatorId,
                        'evaluation_type'  => $dueType,
                        'comments_general' => $comments_general,
                        'scores'           => $scores,
                        'comments'         => $comments,
                        'token'            => $token,
                        'conduct_rating'   => $evaluation_conduct_rating
                    ];

                    $executionSuccess = $app->submitClientAnonymousEvaluation($conn, $submitPayload);

                    if ($executionSuccess) {
                        $renderContent = '
                        <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
                            <div class="w-14 h-14 sm:w-16 sm:h-16 bg-emerald-50 text-emerald-600 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-emerald-100 shadow-sm animate-pulse-subtle">🤝</div>
                            <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Thank you!</h3>
                            <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Your evaluation score sheet has been recorded successfully into our registry pipeline.</p>
                        </div>';
                    } else {
                        $renderContent = '
                        <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
                            <div class="w-14 h-14 sm:w-16 sm:h-16 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-rose-100">✕</div>
                            <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Transaction Rollback Fault</h3>
                            <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Submission execution failed: ' . htmlspecialchars($app->getLastError()) . '</p>
                        </div>';
                    }
                }
            }
        }
    }
} else {
    $renderContent = '
    <div class="bg-white max-w-md w-full rounded-2xl shadow-2xl border border-slate-100 p-6 sm:p-8 text-center animate-fade-in">
        <div class="w-14 h-14 sm:w-16 sm:h-16 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center text-xl sm:text-2xl font-bold mx-auto mb-5 border border-rose-100">🛑</div>
        <h3 class="text-slate-800 font-black text-base sm:text-lg uppercase tracking-wider mb-2">Method Not Allowed</h3>
        <p class="text-slate-500 text-xs sm:text-sm font-medium leading-relaxed">Invalid request framework method mapping. This endpoint requires an active POST submission packet stream.</p>
    </div>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <title>Client Evaluation Portal</title>
    <style>
        @keyframes cardPop {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }
        .animate-fade-in { animation: cardPop 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }

        @keyframes pulseSubtle {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.04); }
        }
        .animate-pulse-subtle {
            animation: pulseSubtle 3s ease-in-out infinite;
        }
    </style>
</head>
<body class="bg-slate-900/40 backdrop-blur-sm min-h-screen flex items-center justify-center p-4 antialiased font-sans">
    
    <div class="w-full flex justify-center items-center">
        <?= $renderContent ?>
    </div>

</body>
</html>