<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إنشاء حساب — <?= htmlspecialchars($siteName ?? 'استراحة') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Tajawal', sans-serif;
            background: #020617;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        body::before {
            content: '';
            position: fixed;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 40%, rgba(93, 92, 222, 0.15), transparent 50%),
                        radial-gradient(circle at 70% 60%, rgba(79, 70, 229, 0.1), transparent 50%),
                        radial-gradient(circle at 50% 80%, rgba(99, 102, 241, 0.08), transparent 40%);
            animation: bgShift 20s ease infinite;
            z-index: -1;
        }
        @keyframes bgShift {
            0%, 100% { transform: translate(0, 0); }
            50% { transform: translate(-2%, -3%); }
        }
        .login-container { width: 100%; max-width: 480px; padding: 20px; }
        .login-card {
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 20px;
            padding: 40px 36px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.4);
        }
        .logo-section { text-align: center; margin-bottom: 24px; }
        .logo-icon {
            width: 64px; height: 64px;
            background: linear-gradient(135deg, #10B981, #059669);
            border-radius: 16px;
            display: inline-flex; align-items: center; justify-content: center;
            margin-bottom: 16px; box-shadow: 0 8px 24px rgba(16, 185, 129, 0.3);
        }
        .logo-icon i { font-size: 28px; color: white; }
        .logo-section h1 { color: #F1F5F9; font-size: 22px; font-weight: 700; margin-bottom: 4px; }
        .logo-section p { color: #64748B; font-size: 14px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .form-group { margin-bottom: 16px; }
        .form-group-full { grid-column: span 2; }
        .form-group label { display: block; color: #94A3B8; font-size: 13px; font-weight: 500; margin-bottom: 8px; }
        .input-wrapper { position: relative; }
        .input-wrapper i { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: #475569; font-size: 16px; }
        .form-control {
            width: 100%; padding: 12px 40px 12px 12px;
            background: rgba(30, 41, 59, 0.6); border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 12px; color: #F1F5F9; font-family: 'Tajawal', sans-serif;
            font-size: 14px; outline: none; transition: all 0.3s;
        }
        .form-control:focus { border-color: #10B981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.15); }
        .btn-login {
            width: 100%; padding: 14px;
            background: linear-gradient(135deg, #10B981, #059669);
            color: white; border: none; border-radius: 12px;
            font-family: 'Tajawal', sans-serif; font-size: 16px; font-weight: 700;
            cursor: pointer; transition: all 0.3s; margin-top: 8px;
        }
        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(16, 185, 129, 0.35); }
        .error-msg {
            background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.25); color: #FCA5A5;
            padding: 12px 16px; border-radius: 10px; font-size: 13px; margin-bottom: 20px;
            display: flex; align-items: center; gap: 8px;
            grid-column: span 2;
        }
        .login-link { text-align: center; margin-top: 24px; color: #64748B; font-size: 14px; }
        .login-link a { color: #10B981; text-decoration: none; font-weight: 700; margin-right: 4px; }
        @media (max-width: 480px) { .form-grid { grid-template-columns: 1fr; } .form-group-full { grid-column: span 1; } }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="logo-section">
                <div class="logo-icon"><i class="fas fa-user-plus"></i></div>
                <h1>إنشاء حساب جديد</h1>
                <p>انضم إلينا في <?= htmlspecialchars($siteName ?? 'استراحة') ?></p>
            </div>

            <form method="POST" action="/estraha/public/register" autocomplete="off" class="form-grid">
                <?php if (!empty($error)): ?>
                    <div class="error-msg">
                        <i class="fas fa-exclamation-circle"></i>
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <div class="form-group form-group-full">
                    <label>الاسم الكامل</label>
                    <div class="input-wrapper">
                        <input type="text" name="full_name" class="form-control" placeholder="أدخل اسمك الكامل" value="<?= htmlspecialchars($data['full_name'] ?? '') ?>" required autofocus>
                        <i class="fas fa-id-card"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label>اسم المستخدم</label>
                    <div class="input-wrapper">
                        <input type="text" name="username" class="form-control" placeholder="username" value="<?= htmlspecialchars($data['username'] ?? '') ?>" required>
                        <i class="fas fa-user"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label>البريد الإلكتروني</label>
                    <div class="input-wrapper">
                        <input type="email" name="email" class="form-control" placeholder="example@mail.com" value="<?= htmlspecialchars($data['email'] ?? '') ?>" required>
                        <i class="fas fa-envelope"></i>
                    </div>
                </div>

                <div class="form-group form-group-full">
                    <label>كلمة المرور</label>
                    <div class="input-wrapper">
                        <input type="password" name="password" class="form-control" placeholder="أدخل كلمة المرور" required>
                        <i class="fas fa-lock"></i>
                    </div>
                </div>

                <div class="form-group-full">
                    <button type="submit" class="btn-login">إنشاء الحساب</button>
                </div>
            </form>

            <div class="login-link">
                لديك حساب بالفعل؟ <a href="/estraha/public/login">تسجيل الدخول</a>
            </div>
        </div>
    </div>
</body>
</html>
