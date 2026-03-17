<?php
// live/auth/login.php
declare(strict_types=1);
session_start();

require __DIR__ . '/../helper.php';
require __DIR__ . '/../../config/db.php';

// أساس الروابط المطلقة
$APP_BASE = '/' . basename(dirname(__DIR__, 2)) . '/live/';

// دالة للحصول على IP العميل
function getClientIP() {
    $ip_keys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 
                'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
    
    foreach ($ip_keys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (explode(',', $_SERVER[$key]) as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// فحص إذا كان المستخدم مسجل دخول بالفعل
if (isset($_SESSION['status_manager_live']) && $_SESSION['status_manager_live'] === 'in') {
    header('Location: ' . $APP_BASE . 'stream_manager.php');
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = test_input($_POST['user_name'] ?? '');
    $pass = test_input($_POST['password'] ?? '');

    if ($user === '' || $pass === '') {
        $error = 'يرجى ملء جميع الحقول';
    } else {
        $loginSuccess = false;
        
        // المحاولة الأولى: استخدام جدول users
        $tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
        if ($tableCheck && $tableCheck->num_rows > 0) {
            // التحقق من وجود مستخدمين في الجدول
            $userCount = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'] ?? 0;
            
            if ($userCount > 0) {
                $stmt = $conn->prepare("SELECT id, username, password, full_name, role, status FROM users WHERE username = ? AND status = 'active'");
                if ($stmt) {
                    $stmt->bind_param("s", $user);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows === 1) {
                        $userData = $result->fetch_assoc();
                        
                        // التحقق من كلمة المرور (دعم كلمات مرور مشفرة ونص عادي)
                        $passwordValid = false;
                        
                        // محاولة التحقق من كلمة مرور مشفرة (تبدأ بـ $2y$ أو $2a$ أو $2b$)
                        if (!empty($userData['password']) && 
                            (strlen($userData['password']) > 20 || 
                             preg_match('/^\$2[ayb]\$/', $userData['password']))) {
                            $passwordValid = password_verify($pass, $userData['password']);
                        }
                        
                        // إذا فشل التحقق، جرب مقارنة مباشرة (للدعم الخلفي - فقط لكلمات مرور قصيرة)
                        if (!$passwordValid && strlen($userData['password']) < 20 && $pass === $userData['password']) {
                            $passwordValid = true;
                            // تحديث كلمة المرور إلى مشفرة
                            $hashedPass = password_hash($pass, PASSWORD_DEFAULT);
                            $updatePassStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                            if ($updatePassStmt) {
                                $updatePassStmt->bind_param("si", $hashedPass, $userData['id']);
                                $updatePassStmt->execute();
                                $updatePassStmt->close();
                            }
                        }
                        
                        if ($passwordValid) {
                            // نجاح تسجيل الدخول
                            session_regenerate_id(true);
                            $_SESSION['status_manager_live'] = 'in';
                            $_SESSION['live_user'] = [
                                'id' => $userData['id'],
                                'username' => $userData['username'],
                                'full_name' => $userData['full_name'],
                                'role' => $userData['role']
                            ];
                            
                            // تحديث آخر تسجيل دخول و IP
                            $userId = $userData['id'];
                            $ip = getClientIP();
                            $updateStmt = $conn->prepare("UPDATE users SET last_login = NOW(), last_ip = ? WHERE id = ?");
                            if ($updateStmt) {
                                $updateStmt->bind_param("si", $ip, $userId);
                                $updateStmt->execute();
                                $updateStmt->close();
                            }
                            
                            $loginSuccess = true;
                        }
                    }
                    $stmt->close();
                }
            }
        }
        
        // المحاولة الثانية: استخدام settings كخيار احتياطي
        if (!$loginSuccess) {
            $keys = ['usermgr', 'passmgr'];
            $config = getSpecificSettings($keys, $conn);
            if (isset($config['usermgr'], $config['passmgr']) && $user === $config['usermgr'] && $pass === $config['passmgr']) {
                session_regenerate_id(true);
                $_SESSION['status_manager_live'] = 'in';
                $_SESSION['live_user'] = ['username' => $user, 'role' => 'admin'];
                $loginSuccess = true;
            }
        }
        
        if ($loginSuccess) {
            header('Location: ' . $APP_BASE . 'stream_manager.php');
            exit;
        } else {
            $error = 'خطأ في اسم المستخدم أو كلمة المرور. تأكد من وجود المستخدم في قاعدة البيانات أو في إعدادات النظام.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>🔐 تسجيل الدخول — لوحة تحكم البث المباشر</title>

  <!-- Tailwind CSS -->
  <script src="../../assets/js/tailwind.js"></script>
  
  <!-- Font Awesome -->
  <link rel="stylesheet" href="../../assets/fonts/fontawesome/all.min.css" />
  
  <!-- الخطوط المحلية -->
  <link href="../../assets/fonts/google/amiri/font.css" rel="stylesheet">
  <link href="../../assets/fonts/google/tajawal/font.css" rel="stylesheet">

  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            gold: {
              100: '#F9F1D8',
              300: '#EAD69E',
              400: '#D4AF37',
              500: '#C5A059',
              600: '#B48E3D',
              glow: '#FFD700'
            },
            night: {
              900: '#020617',
              800: '#0F172A',
              700: '#1E293B',
              light: '#1e1b4b'
            },
            emerald: {
              deep: '#064E3B'
            },
            primary: '#D4AF37',
            dark: '#0F172A',
            darker: '#020617'
          },
          fontFamily: {
            tajawal: ['"Tajawal"', 'system-ui', 'sans-serif'],
            sans: ['Tajawal', 'sans-serif'],
            serif: ['Amiri', 'serif']
          },
          backgroundImage: {
            'islamic-pattern': "url('../../assets/images/patterns/arabesque.png')",
            'gradient-radial': 'radial-gradient(var(--tw-gradient-stops))',
          },
          animation: {
            'float': 'float 6s ease-in-out infinite',
            'glow': 'glow 2s ease-in-out infinite alternate',
            'slide-in': 'slideIn 0.5s ease-out',
            'fade-in': 'fadeIn 0.6s ease-out',
            'swing': 'swing 3s ease-in-out infinite alternate',
            'twinkle': 'twinkle 4s ease-in-out infinite'
          },
          keyframes: {
            float: {
              '0%, 100%': { transform: 'translateY(0px)' },
              '50%': { transform: 'translateY(-20px)' }
            },
            glow: {
              '0%': { boxShadow: '0 0 20px rgba(59, 130, 246, 0.5)' },
              '100%': { boxShadow: '0 0 40px rgba(59, 130, 246, 0.8)' }
            },
            slideIn: {
              '0%': { transform: 'translateY(30px)', opacity: '0' },
              '100%': { transform: 'translateY(0)', opacity: '1' }
            },
            fadeIn: {
              '0%': { opacity: '0' },
              '100%': { opacity: '1' }
            },
            swing: {
              '0%': { transform: 'rotate(3deg)' },
              '100%': { transform: 'rotate(-3deg)' }
            },
            twinkle: {
              '0%, 100%': { opacity: 0.3 },
              '50%': { opacity: 1 }
            }
          }
        }
      }
    }
  </script>

  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Tajawal', system-ui, sans-serif;
      background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
      min-height: 100vh;
      overflow-x: hidden;
      position: relative;
    }

    /* خلفية متحركة */
    .animated-bg {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      z-index: 0;
      overflow: hidden;
    }

    .animated-bg::before {
      content: '';
      position: absolute;
      width: 500px;
      height: 500px;
      background: radial-gradient(circle, rgba(59, 130, 246, 0.15) 0%, transparent 70%);
      border-radius: 50%;
      top: -250px;
      right: -250px;
      animation: float 8s ease-in-out infinite;
    }

    .animated-bg::after {
      content: '';
      position: absolute;
      width: 400px;
      height: 400px;
      background: radial-gradient(circle, rgba(14, 165, 233, 0.15) 0%, transparent 70%);
      border-radius: 50%;
      bottom: -200px;
      left: -200px;
      animation: float 10s ease-in-out infinite reverse;
    }

    /* تأثيرات النص */
    .gradient-text {
      background: linear-gradient(135deg, #3b82f6 0%, #0ea5e9 50%, #06b6d4 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }

    /* بطاقة تسجيل الدخول */
    .login-card {
      background: rgba(15, 23, 42, 0.8);
      backdrop-filter: blur(20px);
      border: 1px solid rgba(59, 130, 246, 0.2);
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5),
                  0 0 0 1px rgba(59, 130, 246, 0.1) inset;
    }

    /* حقول الإدخال */
    .input-field {
      background: rgba(30, 41, 59, 0.6);
      border: 1px solid rgba(59, 130, 246, 0.2);
      transition: all 0.3s ease;
    }

    .input-field:focus {
      background: rgba(30, 41, 59, 0.9);
      border-color: rgba(59, 130, 246, 0.6);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1),
                  0 0 20px rgba(59, 130, 246, 0.2);
    }

    /* زر تسجيل الدخول */
    .login-btn {
      background: linear-gradient(135deg, #3b82f6 0%, #0ea5e9 100%);
      position: relative;
      overflow: hidden;
    }

    .login-btn::before {
      content: '';
      position: absolute;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
      transition: left 0.5s;
    }

    .login-btn:hover::before {
      left: 100%;
    }

    .login-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 10px 30px rgba(59, 130, 246, 0.4);
    }

    .login-btn:active {
      transform: translateY(0);
    }

    /* أيقونة تسجيل الدخول */
    .login-icon {
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.2) 0%, rgba(14, 165, 233, 0.2) 100%);
      border: 2px solid rgba(59, 130, 246, 0.3);
      box-shadow: 0 10px 30px rgba(59, 130, 246, 0.3);
    }

    /* Toast Notifications */
    .toast {
      animation: slideIn 0.3s ease-out;
    }

    /* Responsive */
    @media (max-width: 640px) {
      .login-card {
        margin: 1rem;
        padding: 1.5rem;
      }
    }
  </style>
</head>
<body>

  <!-- خلفية متحركة -->
  <div class="animated-bg"></div>

  <!-- Toast Container -->
  <div id="toasts" class="fixed top-4 left-1/2 -translate-x-1/2 z-50 w-[clamp(280px,90vw,450px)] space-y-3 pointer-events-none"></div>

  <main class="relative z-10 min-h-screen flex items-center justify-center px-4 py-8">
    <div class="w-full max-w-md animate-fade-in">
      
      <!-- الهيدر -->
      <div class="text-center mb-8 animate-slide-in">
        <div class="login-icon mx-auto mb-6 inline-flex h-24 w-24 items-center justify-center rounded-3xl animate-float">
          <i class="fas fa-broadcast-tower text-5xl text-blue-400"></i>
        </div>
        <h1 class="text-4xl md:text-5xl font-bold mb-3 gradient-text">
          لوحة تحكم البث
        </h1>
        <p class="text-slate-400 text-lg">
          مرحباً بك في نظام البث المباشر
        </p>
        <div class="mt-4 flex items-center justify-center gap-2 text-sm text-slate-500">
          <i class="fas fa-shield-alt"></i>
          <span>نظام آمن ومحمي</span>
        </div>
      </div>

      <!-- بطاقة تسجيل الدخول -->
      <div class="login-card rounded-3xl p-8 md:p-10 animate-slide-in" style="animation-delay: 0.1s">
        <form action="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
              method="post" autocomplete="off" id="loginForm" class="space-y-6">

          <!-- اسم المستخدم -->
          <div class="space-y-2">
            <label for="user" class="block text-sm font-semibold text-slate-300">
              <i class="fas fa-user-circle mr-2 text-blue-400"></i>
              اسم المستخدم
            </label>
            <div class="relative group">
              <div class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-blue-400 transition-colors">
                <i class="fas fa-user"></i>
              </div>
              <input
                class="input-field w-full rounded-xl px-4 py-4 pr-12 text-white placeholder:text-slate-500 outline-none"
                placeholder="أدخل اسم المستخدم"
                type="text"
                id="user"
                name="user_name"
                required
                autocomplete="username"
                autofocus />
            </div>
          </div>

          <!-- كلمة المرور -->
          <div class="space-y-2">
            <label for="pass" class="block text-sm font-semibold text-slate-300">
              <i class="fas fa-lock mr-2 text-blue-400"></i>
              كلمة المرور
            </label>
            <div class="relative group">
              <div class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-blue-400 transition-colors">
                <i class="fas fa-lock"></i>
              </div>
              <input
                class="input-field w-full rounded-xl px-4 py-4 pr-12 text-white placeholder:text-slate-500 outline-none"
                placeholder="••••••••"
                type="password"
                id="pass"
                name="password"
                required
                autocomplete="current-password" />
              <button
                type="button"
                id="togglePass"
                class="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-400 transition-colors focus:outline-none"
                aria-label="إظهار/إخفاء كلمة المرور">
                <i class="fas fa-eye" id="eyeIcon"></i>
              </button>
            </div>
          </div>

          <!-- زر تسجيل الدخول -->
          <button
            id="submitBtn"
            type="submit"
            class="login-btn w-full rounded-xl px-6 py-4 font-bold text-white shadow-xl transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-2 focus:ring-offset-slate-900">
            <span class="relative z-10 inline-flex items-center justify-center gap-3">
              <i class="fas fa-sign-in-alt"></i>
              <span class="btn-text">تسجيل الدخول</span>
              <span class="hidden loading-text items-center gap-2">
                <i class="fas fa-spinner fa-spin"></i>
                <span>جاري التحقق...</span>
              </span>
            </span>
          </button>

          <!-- معلومات إضافية -->
          <div class="pt-4 border-t border-slate-700/50">
            <div class="flex items-center justify-center gap-2 text-xs text-slate-500">
              <i class="fas fa-info-circle"></i>
              <span>تأكد من حفظ بيانات الدخول في مكان آمن</span>
            </div>
          </div>
        </form>
      </div>

      <!-- Footer -->
      <div class="text-center mt-8 text-sm text-slate-500 animate-fade-in" style="animation-delay: 0.2s">
        <p class="flex items-center justify-center gap-2">
          <i class="fas fa-mobile-alt"></i>
          <span>واجهة متجاوبة تدعم جميع الأجهزة</span>
        </p>
      </div>
    </div>
  </main>

  <script>
    // دالة لإظهار Toast
    function escapeHtml(s = '') {
      return s.replace(/[&<>"']/g, m => (
        {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]
      ));
    }

    function toast(type = 'info', message = '') {
      const parent = document.getElementById('toasts');
      const el = document.createElement('div');

      const colors = {
        success: 'bg-emerald-500/20 border-emerald-400/50 text-emerald-100',
        error: 'bg-rose-500/20 border-rose-400/50 text-rose-100',
        info: 'bg-blue-500/20 border-blue-400/50 text-blue-100'
      };
      
      const icons = {
        success: '<i class="fas fa-check-circle"></i>',
        error: '<i class="fas fa-exclamation-circle"></i>',
        info: '<i class="fas fa-info-circle"></i>'
      };

      el.className = 'toast pointer-events-auto rounded-2xl border p-4 text-sm shadow-2xl backdrop-blur-xl ' + (colors[type] || colors.info);

      el.innerHTML = `
        <div class="flex items-start gap-3 text-right" dir="rtl">
          <span class="shrink-0 text-lg leading-none pt-0.5">${icons[type] || icons.info}</span>
          <div class="flex-1 min-w-0">
            <div class="font-medium leading-6 whitespace-pre-line break-words">
              ${escapeHtml(message)}
            </div>
          </div>
          <button type="button"
                  class="shrink-0 mt-0.5 text-slate-300 hover:text-white focus:outline-none transition-colors"
                  aria-label="إغلاق">
            <i class="fas fa-times"></i>
          </button>
        </div>
      `;

      parent.appendChild(el);

      // إظهار Toast
      requestAnimationFrame(() => {
        el.style.opacity = '1';
        el.style.transform = 'translateY(0)';
      });

      // إغلاق Toast
      const close = () => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-10px)';
        setTimeout(() => el.remove(), 300);
      };

      el.querySelector('button').addEventListener('click', close);
      setTimeout(close, 5000);
    }

    // إظهار/إخفاء كلمة المرور
    document.getElementById('togglePass')?.addEventListener('click', function() {
      const input = document.getElementById('pass');
      const icon = document.getElementById('eyeIcon');
      
      if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
      } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
      }
    });

    // معالجة إرسال النموذج
    const form = document.getElementById('loginForm');
    const btn = document.getElementById('submitBtn');
    const btnText = btn?.querySelector('.btn-text');
    const loadingText = btn?.querySelector('.loading-text');

    form?.addEventListener('submit', function(e) {
      if (btn && btnText && loadingText) {
        btn.disabled = true;
        btn.classList.add('cursor-not-allowed', 'opacity-75');
        btnText.classList.add('hidden');
        loadingText.classList.remove('hidden');
        loadingText.classList.add('flex');
      }
    });

    // إظهار رسائل الخطأ/النجاح
    <?php if ($error !== ''): ?>
      document.addEventListener('DOMContentLoaded', () => {
        toast('error', <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>);
      });
    <?php endif; ?>
    
    <?php if ($success !== ''): ?>
      document.addEventListener('DOMContentLoaded', () => {
        toast('success', <?= json_encode($success, JSON_UNESCAPED_UNICODE) ?>);
      });
    <?php endif; ?>
  </script>
</body>
</html>
