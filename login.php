<?php
require './config/db.php';
require './classes/SystemController.php';
require './classes/SystemLogger.php';

$app = new SystemController($conn);

if ($app->isLoggedIn()) {
    header("Location: index.php");
    exit;
}

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $result = $app->login($conn, $_POST['email'], $_POST['password']);
    
    if ($result === true) {
        header("Location: index.php");
        $userId = $_SESSION['auth_user']['id'] ?? null;
        $userRole = $_SESSION['auth_user']['role'] ?? null;
        $metaData = [
            'userData' => $_SESSION['auth_user'] ?? null,
            'email' => $_POST['email'],
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        Logger::log($conn, $userId, $userRole, 'login', 'Authentication', $userId, "User successfully logged into the system.", $metaData);
        exit;
    } else {
        $error = $result;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forgot_password'])) {
    $result = $app->requestPasswordReset($conn, $_POST['reset_email']);
    if ($result === true) {
        $success = "Recovery instructions sent to your email.";
    } else {
        $error = $result;
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-[#e1e4e9]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | ESPC Evaluation System</title>

    <!-- 🔥 ADDED: Standard Favicon Asset Route Configurations -->
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="assets/images/favicon.ico">

    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-6px); }
            75% { transform: translateX(6px); }
        }
        .animate-shake { animation: shake 0.4s cubic-bezier(.36,.07,.19,.97) both; }
        [x-cloak] { display: none !important; }
        
        /* Custom Orange Soft Shadow to mimic the custom button look */
        .btn-shadow {
            box-shadow: 0 8px 0px 0px rgba(245, 158, 11, 0.15);
        }
    </style>
</head>
<body x-data="{ showReset: false }" class="flex items-center justify-center min-h-screen px-4 font-sans bg-[#e5e8ec] selection:bg-orange-500 selection:text-white">

    <div class="w-full max-w-[460px] z-10 my-8">
        <div class="bg-white rounded-[2rem] shadow-[0_20px_50px_rgba(0,0,0,0.08)] overflow-hidden border border-slate-100">
            
            <div class="relative pt-12 pb-8 text-center bg-[radial-gradient(ellipse_at_top,_var(--tw-gradient-stops))] from-[#fff3d1] via-[#fdecd2] to-white to-85%">
                <h1 class="text-[#5c6470] font-black tracking-tight text-3xl uppercase">
                    ESPC<span class="text-[#e28455]"> EVALUATION SYSTEM</span>
                </h1>
                <p class="text-[#5c6470] text-[10px] font-bold uppercase tracking-widest mt-2">Automated Performance Tracking</p>
            </div>

            <div class="px-10 pb-8 pt-2">
                
                <?php if($error): ?>
                    <div class="mb-6 flex items-start gap-3 bg-rose-50 border border-rose-100 p-4 rounded-xl animate-shake">
                        <i data-lucide="alert-circle" class="w-4 h-4 text-rose-500 mt-0.5 flex-shrink-0"></i>
                        <p class="text-rose-700 text-xs font-semibold leading-tight"><?= htmlspecialchars($error) ?></p>
                    </div>
                <?php endif; ?>

                <?php if($success): ?>
                    <div class="mb-6 flex items-start gap-3 bg-emerald-50 border border-emerald-100 p-4 rounded-xl">
                        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500 mt-0.5 flex-shrink-0"></i>
                        <p class="text-emerald-700 text-xs font-semibold leading-tight"><?= htmlspecialchars($success) ?></p>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-6">
                    <input type="hidden" name="login" value="1">
                    
                    <div>
                        <label class="block text-[11px] font-bold uppercase text-[#4a525d] mb-2 tracking-wider ml-1">Email</label>
                        <div class="relative">
                            <span class="absolute left-4 top-[15px] text-[#df8764]">
                                <i data-lucide="mail" class="w-[18px] h-[18px]"></i>
                            </span>
                            <input type="email" name="email" required placeholder="name@company.com" 
                                class="w-full bg-[#f0f2f5] border border-[#e2e5e9] pl-12 pr-4 py-3.5 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-medium text-slate-700 text-sm placeholder-slate-400">
                        </div>
                    </div>

                    <div>
                        <div class="flex justify-between items-center mb-2 ml-1">
                            <label class="block text-[11px] font-bold uppercase text-[#4a525d] tracking-wider">Password</label>
                            <button type="button" @click="showReset = true" class="text-[11px] font-bold uppercase text-orange-600 hover:text-orange-700 tracking-wider transition-colors outline-none">Forgot?</button>
                        </div>
                        <div class="relative">
                            <span class="absolute left-4 top-[15px] text-[#df8764]">
                                <i data-lucide="lock" class="w-[18px] h-[18px]"></i>
                            </span>
                            <input type="password" name="password" required placeholder="••••••••" 
                                class="w-full bg-[#f0f2f5] border border-[#e2e5e9] pl-12 pr-4 py-3.5 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-medium text-slate-700 text-sm placeholder-slate-400">
                        </div>
                    </div>

                    <div class="pt-4 pb-2">
                        <button type="submit" class="w-full bg-[#e07a5f] hover:bg-[#d66f54] text-white py-4 rounded-xl font-bold uppercase tracking-wider text-sm transition-all active:scale-[0.99] btn-shadow shadow-lg shadow-yellow-500/50 flex items-center justify-center gap-2 group">
                            <span>Sign In</span>
                            <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-0.5 transition-transform"></i>
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white border-t border-slate-100 p-6 text-center">
                <p class="text-[11px] font-bold text-[#4a525d] uppercase tracking-wide leading-relaxed">
                    Authorized Access Only<br>
                    <span class="text-slate-400 font-medium normal-case">System interactions are logged and monitored securely.</span>
                </p>
            </div>
        </div>
        <!-- <p class="text-center mt-6 text-[10px] font-bold text-slate-500 uppercase tracking-[0.3em]">Aov Core Engine v1.1</p> -->
    </div>

    <div x-show="showReset" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/40 backdrop-blur-sm" x-transition:opacity>
        <div @click.away="showReset = false" class="bg-white w-full max-w-[400px] rounded-3xl shadow-2xl overflow-hidden border border-slate-100 transition-all transform">
            <div class="p-6 sm:p-8">
                <div class="flex justify-between items-center mb-5">
                    <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide flex items-center gap-2">
                        <i data-lucide="key-round" class="w-4 h-4 text-orange-500"></i> Account Recovery
                    </h3>
                    <button @click="showReset = false" class="text-slate-400 hover:text-slate-600 transition-colors p-1 rounded-lg hover:bg-slate-100">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
                <p class="text-slate-500 text-xs leading-relaxed mb-6">
                    Enter your registered email below to dispatch entry recovery links and token validation parameters.
                </p>
                <form method="POST" class="space-y-5">
                    <input type="hidden" name="forgot_password" value="1">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-2 tracking-wide ml-1">Email</label>
                        <div class="relative">
                            <span class="absolute left-4 top-4 text-orange-400">
                                <i data-lucide="mail" class="w-4 h-4"></i>
                            </span>
                            <input type="email" name="reset_email" required placeholder="name@company.com" 
                                class="w-full bg-slate-50 border border-slate-200 pl-11 p-3.5 rounded-xl outline-none focus:border-orange-400 focus:bg-white transition-all font-medium text-slate-700 text-sm">
                        </div>
                    </div>
                    <button type="submit" class="w-full bg-[#e07a5f] hover:bg-[#d66f54] text-white py-4 rounded-xl font-bold uppercase tracking-wider text-xs transition-all active:scale-[0.99] shadow-md shadow-orange-600/10 flex items-center justify-center gap-2">
                        <i data-lucide="send" class="w-4 h-4"></i> Dispatch Recovery Link
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>