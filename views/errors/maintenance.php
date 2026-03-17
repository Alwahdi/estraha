<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الموقع قيد الصيانة — <?= htmlspecialchars($siteName ?? 'استراحة') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --bg: #020617;
            --surface: #0f172a;
            --primary: #5D5CDE;
            --text: #f8fafc;
        }
        body {
            background-color: var(--bg);
            color: var(--text);
            font-family: 'Tajawal', sans-serif;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            text-align: center;
        }
        .container {
            max-width: 500px;
            padding: 40px;
            background: var(--surface);
            border-radius: 24px;
            border: 1px solid rgba(255,255,255,0.08);
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
        }
        .icon {
            font-size: 64px;
            color: var(--primary);
            margin-bottom: 24px;
            animation: pulse 2s infinite;
        }
        h1 { font-size: 28px; margin-bottom: 16px; }
        p { color: #94a3b8; line-height: 1.6; margin-bottom: 24px; }
        .footer { font-size: 13px; color: #475569; }
        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="icon"><i class="fas fa-tools"></i></div>
        <h1>الموقع قيد الصيانة</h1>
        <p><?= htmlspecialchars($message) ?></p>
        <div class="footer">
            &copy; <?= date('Y') ?> <?= htmlspecialchars($siteName ?? 'استراحة') ?>
        </div>
    </div>
</body>
</html>
