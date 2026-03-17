<?php $pageTitle = 'المتواجدون'; $activePage = 'active_users'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success" style="margin-bottom:20px;">
        <i class="fas fa-check-circle"></i> تم حظر المستخدم بنجاح.
    </div>
<?php endif; ?>

<div class="page-header">
    <h1>المتواجدون الآن</h1>
    <p>الجلسات النشطة خلال آخر 15 دقيقة</p>
</div>

<div class="stats-grid" style="grid-template-columns:repeat(2,1fr);margin-bottom:24px;">
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-signal"></i></div>
        <div class="stat-info">
            <div class="label">متصل حالياً</div>
            <div class="value"><?= count($sessions ?? []) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><i class="fas fa-eye"></i></div>
        <div class="stat-info">
            <div class="label">مشاهدات اليوم</div>
            <div class="value"><?= number_format($today_views ?? 0) ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-signal" style="color:var(--success);margin-left:6px;"></i> الجلسات النشطة</div>
        <button class="btn btn-sm btn-ghost" onclick="location.reload()"><i class="fas fa-sync-alt"></i> تحديث</button>
    </div>
    <?php if (empty($sessions)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">📡</div>
            <p style="color:var(--text-muted);">لا توجد جلسات نشطة حالياً</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>IP</th>
                        <th>المتصفح</th>
                        <th>الصفحة</th>
                        <th>آخر نشاط</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td style="direction:ltr;font-family:monospace;"><?= htmlspecialchars($s['ip_address'] ?? '') ?></td>
                            <td style="max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars($s['user_agent'] ?? '') ?>">
                                <?= htmlspecialchars(substr($s['user_agent'] ?? '', 0, 60)) ?>
                            </td>
                            <td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($s['current_page'] ?? '') ?></td>
                            <td style="white-space:nowrap;"><?= $s['last_activity'] ?? '' ?></td>
                            <td>
                                <form method="POST" action="/estraha/public/admin/blocking/add" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من حظر هذا الـ IP؟');">
                                    <input type="hidden" name="identifier" value="<?= htmlspecialchars($s['ip_address'] ?? '') ?>">
                                    <input type="hidden" name="block_type" value="ip">
                                    <input type="hidden" name="reason" value="تم الحظر من صفحة الجلسات النشطة">
                                    <input type="hidden" name="redirect" value="/estraha/public/admin/users/active?saved=1">
                                    <button type="submit" class="btn btn-sm btn-icon btn-ghost" style="color:var(--danger);" title="حظر">
                                        <i class="fas fa-ban"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
// Auto-refresh every 30 seconds
setTimeout(() => location.reload(), 30000);
</script>

    </main>
</body>
</html>
