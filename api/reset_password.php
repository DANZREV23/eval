<?php
require '../config/db.php';
require '../classes/SystemController.php';

$app = new SystemController($conn);
$token = $_GET['token'] ?? null;
$error = null;
$success = null;

// Validate token presence immediately
if (!$token) {
    header("Location: " . $app->getBaseUrl() . "/login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if ($pass !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (strlen($pass) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $result = $app->resetPassword($conn, $token, $pass);
        if ($result === true) {
            $success = "Password updated. Redirecting to login...";
            header("refresh:3;url=" . $app->getBaseUrl() . "/login.php");
        } else {
            $error = $result;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | ESPC Evaluation</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 flex items-center justify-center min-h-screen px-4 relative overflow-hidden">
    
    <div class="absolute top-0 left-0 w-full h-full opacity-20 pointer-events-none">
        <div class="absolute -top-24 -left-24 w-96 h-96 bg-indigo-600 rounded-full blur-[120px]"></div>
        <div class="absolute -bottom-24 -right-24 w-96 h-96 bg-slate-800 rounded-full blur-[120px]"></div>
    </div>

    <div class="w-full max-w-[420px] z-10">
        <div class="text-center mb-8">
            <h1 class="text-white font-black italic text-3xl tracking-tighter uppercase">
                NEW<span class="text-indigo-500">.CREDENTIALS</span>
            </h1>
            <p class="text-slate-500 text-[10px] font-black uppercase tracking-[0.3em] mt-2">Security Protocol Update</p>
        </div>

        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="p-8 sm:p-10">
                
                <?php if($error): ?>
                    <div class="mb-6 bg-red-50 border border-red-100 p-4 rounded-xl flex items-center gap-3">
                        <span class="text-red-500">⚠️</span>
                        <p class="text-red-600 text-xs font-bold"><?= $error ?></p>
                    </div>
                <?php endif; ?>

                <?php if($success): ?>
                    <div class="mb-6 bg-emerald-50 border border-emerald-100 p-4 rounded-xl flex items-center gap-3">
                        <span class="text-emerald-500">✅</span>
                        <p class="text-emerald-600 text-xs font-bold"><?= $success ?></p>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-5" <?= $success ? 'style="display:none"' : '' ?>>
                    <div>
                        <label class="block text-[10px] font-black uppercase text-slate-400 mb-2 tracking-widest ml-1">New Password</label>
                        <input type="password" name="password" required placeholder="••••••••" 
                            class="w-full bg-slate-50 border-2 border-slate-100 p-4 rounded-2xl outline-none focus:ring-8 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all font-medium text-slate-700">
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase text-slate-400 mb-2 tracking-widest ml-1">Confirm Password</label>
                        <input type="password" name="confirm_password" required placeholder="••••••••" 
                            class="w-full bg-slate-50 border-2 border-slate-100 p-4 rounded-2xl outline-none focus:ring-8 focus:ring-indigo-500/10 focus:border-indigo-500 transition-all font-medium text-slate-700">
                    </div>

                    <div class="pt-4">
                        <button type="submit" class="w-full bg-slate-900 hover:bg-black text-white py-4 rounded-2xl font-black uppercase tracking-[0.2em] text-xs transition-all active:scale-95 shadow-xl">
                            Update Password 🔐
                        </button>
                    </div>
                </form>
                
                <?php if($success): ?>
                    <div class="text-center">
                        <a href="login.php" class="text-indigo-600 font-black text-xs uppercase tracking-widest hover:underline">Manual Login →</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <p class="text-center mt-8 text-[10px] font-black text-slate-600 uppercase tracking-[0.4em]">AOV Engine v1.0</p>
    </div>
</body>
</html>