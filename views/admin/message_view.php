<?php $pageTitle = 'عرض الرسالة'; $activePage = 'messages'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="breadcrumb">
    <a href="/estraha/public/admin/messages"><i class="fas fa-envelope"></i> الرسائل</a>
    <span>›</span>
    <span>عرض الرسالة</span>
</div>

<div class="card">
    <div class="card-header">
        <div class="card-title"><?= htmlspecialchars($message['subject'] ?? 'بدون موضوع') ?></div>
        <div style="display:flex;gap:8px;">
            <a href="/estraha/public/admin/messages/delete?id=<?= $message['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('حذف هذه الرسالة؟');">
                <i class="fas fa-trash"></i> حذف
            </a>
            <a href="/estraha/public/admin/messages" class="btn btn-sm btn-ghost">
                <i class="fas fa-arrow-right"></i> رجوع
            </a>
        </div>
    </div>
    
    <div style="display:flex;gap:24px;margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid var(--border);">
        <div>
            <span style="color:var(--text-muted);font-size:12px;">المرسل:</span>
            <span style="font-weight:600;margin-right:6px;"><?= htmlspecialchars($message['sender_name'] ?? 'زائر') ?></span>
        </div>
        <?php if (!empty($message['sender_email'])): ?>
            <div>
                <span style="color:var(--text-muted);font-size:12px;">البريد:</span>
                <span style="margin-right:6px;direction:ltr;"><?= htmlspecialchars($message['sender_email']) ?></span>
            </div>
        <?php endif; ?>
        <div>
            <span style="color:var(--text-muted);font-size:12px;">التاريخ:</span>
            <span style="margin-right:6px;"><?= $message['created_at'] ?? '' ?></span>
        </div>
        <?php if (!empty($message['sender_ip'])): ?>
            <div>
                <span style="color:var(--text-muted);font-size:12px;">IP:</span>
                <span style="margin-right:6px;direction:ltr;font-family:monospace;"><?= htmlspecialchars($message['sender_ip']) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <div style="line-height:1.8;font-size:15px;white-space:pre-wrap;"><?= htmlspecialchars($message['message'] ?? '') ?></div>
</div>

    </main>
</body>
</html>
