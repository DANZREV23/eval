<?php
/**
 * acknowledge_scorecard.php - Agent Scorecard Receipt Confirmation Endpoint
 * Logs agent email receipt into the notifications database table and displays a thank you UI card.
 */

// 1. BOOTSTRAP SYSTEM & DATABASE
require_once '../config/db.php';
require_once '../classes/SystemController.php';

$app = new SystemController($conn);

// $app = new SystemController($conn);

$agentId   = (int)($_GET['agent_id'] ?? 0);
$evalYear  = (int)($_GET['eval_year'] ?? date('Y'));
$dueType   = trim($_GET['due_type'] ?? '');
$token     = trim($_GET['token'] ?? '');

$alreadyAcknowledged = false;
$successState = false;
$agentName = "Valued Employee";

if ($agentId > 0 && !empty($dueType)) {
    
    // 2. FETCH AGENT INFORMATION
    $agentQuery = $conn->prepare("SELECT CONCAT_WS(' ', first_name, last_name) AS full_name, email FROM users WHERE id = ? LIMIT 1");
    $agentQuery->bind_param("i", $agentId);
    $agentQuery->execute();
    $agentRes = $agentQuery->get_result();
    
    if ($agentRow = $agentRes->fetch_assoc()) {
        $agentName = !empty(trim($agentRow['full_name'])) ? trim($agentRow['full_name']) : $agentRow['email'];
    }

    

    // 3. PREVENT DUPLICATE NOTIFICATION LOGS FOR THE SAME EVALUATION CYCLE
    $checkQuery = $conn->prepare("
        SELECT id FROM notifications 
        WHERE user_id = ? 
          AND notification_type = 'scorecard_acknowledged' 
          AND reference_cycle = ? 
          AND eval_year = ? 
        LIMIT 1
    ");
    
    if ($checkQuery) {
        $checkQuery->bind_param("isi", $agentId, $dueType, $evalYear);
        $checkQuery->execute();
        $checkRes = $checkQuery->get_result();
        if ($checkRes->num_rows > 0) {
            $alreadyAcknowledged = true;
            $successState = true;
        }
    }

    // 4. LOG ACKNOWLEDGEMENT INTO NOTIFICATIONS TABLE (FOR HR VIEW)
    if (!$alreadyAcknowledged) {
        $notificationTitle = "Scorecard Acknowledged by Agent";
        $notificationMessage = "Agent {$agentName} (ID: {$agentId}) has viewed and confirmed receipt of their {$dueType} ({$evalYear}) performance scorecard.";
        $notificationType = "scorecard_acknowledged";
        $targetRole = "HR"; // Signals HR context listeners
        
        // Execute notification payload insert
        $notifStmt = $conn->prepare("
            INSERT INTO notifications (
                user_id, 
                target_role, 
                title, 
                message, 
                notification_type, 
                reference_cycle, 
                eval_year, 
                is_read, 
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, NOW())
        ");

        if ($notifStmt) {
            $notifStmt->bind_param("isssssi", $agentId, $targetRole, $notificationTitle, $notificationMessage, $notificationType, $dueType, $evalYear);
            if ($notifStmt->execute()) {
                $successState = true;
            }
        }

        // OPTIONAL: Update your evaluation track status if you have a receipts tracking column
        // $updateTrack = $conn->prepare("
        //     UPDATE evaluations 
        //     SET agent_acknowledged_at = NOW(), 
        //         acknowledgement_status = 'Acknowledged' 
        //     WHERE agent_id = ? AND evaluation_year = ? AND due_type = ?
        // ");
        // if ($updateTrack) {
        //     $updateTrack->bind_param("iis", $agentId, $evalYear, $dueType);
        //     $updateTrack->execute();
        // }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scorecard Receipt Confirmed</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in {
            animation: fadeIn 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
    </style>
</head>
<body class="bg-[#0b0d17] min-h-screen flex items-center justify-center p-4 font-sans text-slate-200 selection:bg-[#e07243] selection:text-white">

    <div class="max-w-md w-full bg-white/95 backdrop-blur-xl rounded-3xl shadow-2xl border border-white/20 p-8 text-center text-slate-800 animate-fade-in relative overflow-hidden">
        
        <!-- Decorative Header Background Glow -->
        <div class="absolute -top-12 -left-12 w-32 h-32 bg-[#e07243]/20 rounded-full blur-2xl pointer-events-none"></div>
        <div class="absolute -bottom-12 -right-12 w-32 h-32 bg-emerald-500/20 rounded-full blur-2xl pointer-events-none"></div>

        <?php if ($successState): ?>
            <!-- SUCCESS STATE BADGE -->
            <div class="w-16 h-16 bg-emerald-50 border border-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-5 shadow-inner">
                <i data-lucide="check-circle-2" class="w-8 h-8 animate-bounce"></i>
            </div>

            <span class="inline-block bg-emerald-100/70 border border-emerald-200 text-emerald-800 font-extrabold text-[10px] uppercase tracking-widest px-3 py-1 rounded-full mb-3">
                <?= $alreadyAcknowledged ? 'Receipt Already Logged' : 'Confirmation Verified' ?>
            </span>

            <h2 class="text-xl font-black text-[#0b0d17] tracking-tight uppercase">Thank You, <?= htmlspecialchars($agentName) ?>!</h2>
            
            <p class="text-xs font-semibold text-slate-500 mt-2 leading-relaxed">
                Your confirmation of receipt for the <span class="text-[#e07243] font-bold"><?= htmlspecialchars($dueType) ?> (<?= htmlspecialchars($evalYear) ?>)</span> evaluation scorecard has been logged into the registry. HR has been notified automatically.
            </p>

            <div class="mt-6 p-4 bg-[#f0f2f5] border border-[#e2e4e9] rounded-2xl text-left space-y-2">
                <div class="flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-bold uppercase text-[9px]">Evaluation Cycle:</span>
                    <span class="font-bold text-slate-700"><?= htmlspecialchars($dueType) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs border-t border-slate-200/60 pt-2">
                    <span class="text-slate-400 font-bold uppercase text-[9px]">Assessment Year:</span>
                    <span class="font-bold text-slate-700"><?= htmlspecialchars($evalYear) ?></span>
                </div>
                <div class="flex justify-between items-center text-xs border-t border-slate-200/60 pt-2">
                    <span class="text-slate-400 font-bold uppercase text-[9px]">Status:</span>
                    <span class="font-bold text-emerald-600 flex items-center gap-1">
                        <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Synced to HR
                    </span>
                </div>
            </div>

            <!-- <div class="mt-8">
                <a href="../index.php" class="inline-flex items-center justify-center gap-2 w-full py-3.5 bg-[#0b0d17] hover:bg-slate-900 text-white font-bold text-xs uppercase tracking-wider rounded-2xl shadow-xl transition-all border-b-2 border-[#f4d068] active:scale-[0.98]">
                    <i data-lucide="layout-dashboard" class="w-4 h-4 text-[#e07243]"></i>
                    Return to Dashboard
                </a>
            </div> -->

        <?php else: ?>
            <!-- INVALID PARAMETER / ERROR STATE -->
            <div class="w-16 h-16 bg-rose-50 border border-rose-100 text-rose-500 rounded-full flex items-center justify-center mx-auto mb-5 shadow-inner">
                <i data-lucide="alert-triangle" class="w-8 h-8"></i>
            </div>

            <span class="inline-block bg-rose-100/70 border border-rose-200 text-rose-800 font-extrabold text-[10px] uppercase tracking-widest px-3 py-1 rounded-full mb-3">
                Verification Fault
            </span>

            <h2 class="text-xl font-black text-[#0b0d17] tracking-tight uppercase">Invalid Link Parameter</h2>

            <p class="text-xs font-semibold text-slate-500 mt-2 leading-relaxed">
                Unable to confirm scorecard receipt. The dispatch link parameter may be broken or expired. Please check your email inbox again.
            </p>

            <div class="mt-8">
                <a href="index.php" class="inline-flex items-center justify-center gap-2 w-full py-3 bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs uppercase tracking-wider rounded-2xl transition-all">
                    Return to Main Page
                </a>
            </div>
        <?php endif; ?>

    </div>

    <script>
        // Render Lucide SVG Icons
        if (window.lucide) {
            lucide.createIcons();
        }
    </script>
</body>
</html>