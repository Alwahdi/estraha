<?php
$siteName = \App\Helpers\SettingsHelper::get('site_name', 'مكتبة الوسائط');
?>
<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - <?= htmlspecialchars($siteName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/estraha/public/assets/fonts/fontawesome/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap');
        body {
            font-family: 'Tajawal', sans-serif;
            background-color: #020617;
            color: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
        }
        .login-card {
            background: #0f172a;
            border: 1px solid #1e293b;
            border-radius: 16px;
            padding: 2rem;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }
        .input-field {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid #1e293b;
            color: white;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            width: 100%;
            outline: none;
            transition: all 0.3s;
        }
        .input-field:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
        }
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6, #06b6d4);
            color: white;
            padding: 0.75rem;
            border-radius: 8px;
            width: 100%;
            font-weight: bold;
            transition: all 0.3s;
        }
        .btn-primary:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-slate-800 mb-4 text-blue-400">
                <i class="fas fa-lock text-2xl"></i>
            </div>
            <h1 class="text-2xl font-bold mb-2">محتوى محمي</h1>
            <p class="text-slate-400 text-sm">يجب تسجيل الدخول للوصول إلى هذا المجلد</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="bg-red-500/10 border border-red-500/20 text-red-400 p-3 rounded-lg text-sm mb-6 text-center">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect ?? '') ?>">
            
            <div class="mb-4">
                <label class="block text-sm font-medium text-slate-300 mb-2">اسم المستخدم</label>
                <div class="relative">
                    <i class="fas fa-user absolute right-3 top-3 text-slate-500"></i>
                    <input type="text" name="username" class="input-field pr-10" required autofocus placeholder="username">
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-slate-300 mb-2">كلمة المرور</label>
                <div class="relative">
                    <i class="fas fa-key absolute right-3 top-3 text-slate-500"></i>
                    <input type="password" name="password" class="input-field pr-10" required placeholder="••••••••">
                </div>
            </div>

            <button type="submit" class="btn-primary">
                تسجيل الدخول
                <i class="fas fa-arrow-left mr-2"></i>
            </button>
            
            <div class="mt-6 text-center">
                <a href="/estraha/public/" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">
                    <i class="fas fa-home ml-1"></i> العودة للرئيسية
                </a>
            </div>
        </form>
    </div>
</body>
</html>

