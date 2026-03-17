<?php $pageTitle = 'النسخ الاحتياطي'; $activePage = 'backup'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>النسخ الاحتياطي</h1>
        <p>إدارة النسخ الاحتياطية واستيراد/تصدير الإعدادات</p>
    </div>
    <a href="/estraha/public/admin/backup/create" class="btn btn-primary">
        <i class="fas fa-plus-circle"></i> إنشاء نسخة جديدة
    </a>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تمت العملية بنجاح</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- DB Info + Quick Actions -->
<div class="stats-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin-bottom:24px;">
    <div class="stat-card">
        <div class="stat-icon blue"><i class="fas fa-database"></i></div>
        <div class="stat-info">
            <div class="label">حجم قاعدة البيانات</div>
            <div class="value"><?= round(($dbSize ?? 0) / 1024, 1) ?> KB</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-archive"></i></div>
        <div class="stat-info">
            <div class="label">النسخ المحفوظة</div>
            <div class="value"><?= count($backups ?? []) ?></div>
        </div>
    </div>
</div>

<!-- Import/Export Settings -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-exchange-alt" style="color:var(--info);margin-left:6px;"></i> استيراد / تصدير الإعدادات</div>
    </div>
    <div style="display:flex;gap:16px;flex-wrap:wrap;padding:20px;">
        <a href="/estraha/public/admin/backup/export-settings" class="btn btn-primary" style="flex:1;min-width:180px;text-align:center;">
            <i class="fas fa-download"></i> تصدير الإعدادات (JSON)
        </a>
        <form method="POST" action="/estraha/public/admin/backup/import-settings" enctype="multipart/form-data" style="flex:1;min-width:180px;display:flex;gap:8px;">
            <input type="file" name="settings_file" accept=".json" class="form-control" style="flex:1;padding:6px 10px;" required>
            <button type="submit" class="btn btn-warning" onclick="return confirm('سيتم استبدال الإعدادات الحالية. متأكد؟');">
                <i class="fas fa-upload"></i> استيراد
            </button>
        </form>
        <div style="flex-grow:1; text-align:left;">
            <a href="/estraha/public/admin/backup/truncate" class="btn btn-ghost" style="color:var(--danger); border-color:var(--danger);" onclick="return confirm('⚠️ تحذير: سيتم حذف جميع المسارات والملفات والسجلات والبيانات. ستبقى فقط حسابات المدير. هل أنت متأكد؟ سيتم أخذ نسخة أمان تلقائياً.');">
                <i class="fas fa-trash-alt"></i> تصفير قاعدة البيانات
            </a>
        </div>
    </div>
</div>

<!-- Backups Table -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-hdd" style="color:var(--success);margin-left:6px;"></i> النسخ الاحتياطية (<?= count($backups ?? []) ?>)</div>
    </div>
    <?php if (empty($backups)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">💾</div>
            <p style="color:var(--text-muted);">لا توجد نسخ احتياطية</p>
            <a href="/estraha/public/admin/backup/create" class="btn btn-primary" style="margin-top:12px;">
                <i class="fas fa-plus"></i> إنشاء أول نسخة
            </a>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>اسم الملف</th>
                        <th>الحجم</th>
                        <th>التاريخ</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($backups as $i => $b): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td style="direction:ltr;font-family:monospace;font-weight:600;color:var(--text-primary);">
                                <i class="fas fa-file-archive" style="color:var(--success);margin-left:6px;"></i>
                                <?= htmlspecialchars($b['name']) ?>
                            </td>
                            <td><?= round(($b['size'] ?? 0) / 1024, 1) ?> KB</td>
                            <td style="white-space:nowrap;"><?= $b['date'] ?? '' ?></td>
                            <td>
                                <div style="display:flex;gap:6px;">
                                    <a href="/estraha/public/admin/backup/download?file=<?= urlencode($b['name']) ?>" class="btn btn-icon btn-ghost" title="تحميل" style="color:var(--info);">
                                        <i class="fas fa-download"></i>
                                    </a>
                                    <a href="/estraha/public/admin/backup/restore?file=<?= urlencode($b['name']) ?>" class="btn btn-icon btn-ghost" title="استعادة" style="color:var(--warning);" onclick="return confirm('سيتم استعادة هذه النسخة وتطبيقها. سيتم حفظ نسخة أمان تلقائياً. متأكد؟');">
                                        <i class="fas fa-undo-alt"></i>
                                    </a>
                                    <a href="/estraha/public/admin/backup/delete?file=<?= urlencode($b['name']) ?>" class="btn btn-icon btn-ghost" title="حذف" style="color:var(--danger);" onclick="return confirm('حذف هذه النسخة الاحتياطية؟');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

    </main>
</body>
</html>
