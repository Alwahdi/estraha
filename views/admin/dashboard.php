<?php $pageTitle = 'الرئيسية'; $activePage = 'dashboard'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تم الحفظ بنجاح</div>
<?php endif; ?>

<div class="page-header">
    <h1>مرحباً، <?= htmlspecialchars($admin_name ?? 'مدير') ?> 👋</h1>
    <p>إليك ملخص نظامك</p>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon blue"><i class="fas fa-folder-open"></i></div>
        <div class="stat-info">
            <div class="label">المسارات النشطة</div>
            <div class="value"><?= $stats['active_paths'] ?? 0 ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon purple"><i class="fas fa-photo-video"></i></div>
        <div class="stat-info">
            <div class="label">إجمالي الملفات</div>
            <div class="value"><?= number_format($stats['total_media'] ?? 0) ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><i class="fas fa-users"></i></div>
        <div class="stat-info">
            <div class="label">المستخدمون</div>
            <div class="value"><?= $stats['total_users'] ?? 0 ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon orange"><i class="fas fa-envelope"></i></div>
        <div class="stat-info">
            <div class="label">رسائل جديدة</div>
            <div class="value"><?= $stats['new_messages'] ?? 0 ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon cyan"><i class="fas fa-database"></i></div>
        <div class="stat-info">
            <div class="label">حجم قاعدة البيانات</div>
            <div class="value"><?= $stats['db_size'] ?? '0 KB' ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red"><i class="fas fa-user-shield"></i></div>
        <div class="stat-info">
            <div class="label">المشرفون</div>
            <div class="value"><?= $stats['total_admins'] ?? 0 ?></div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-bolt" style="color:var(--warning);margin-left:6px;"></i> إجراءات سريعة</div>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap;">
        <a href="/estraha/public/admin/paths" class="btn btn-primary"><i class="fas fa-folder-plus"></i> إضافة مسار</a>
        <a href="/estraha/public/admin/paths/scan" class="btn btn-success"><i class="fas fa-sync-alt"></i> مسح الملفات</a>
        <a href="/estraha/public/admin/settings" class="btn btn-ghost"><i class="fas fa-cog"></i> الإعدادات</a>
        <a href="/estraha/public/" target="_blank" class="btn btn-ghost"><i class="fas fa-external-link-alt"></i> عرض الموقع</a>
    </div>
</div>

<!-- Recent Activity Log -->
<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-history" style="color:var(--info);margin-left:6px;"></i> آخر النشاطات</div>
    </div>
    <?php if (empty($recent_logs)): ?>
        <p style="color:var(--text-muted);font-size:14px;">لا توجد نشاطات بعد</p>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>المستخدم</th>
                        <th>الإجراء</th>
                        <th>التفاصيل</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_logs as $log): ?>
                        <tr>
                            <td><?= htmlspecialchars($log['username'] ?? 'نظام') ?></td>
                            <td>
                                <?php
                                $actionLabels = [
                                    'login' => '<span class="badge badge-success">دخول</span>',
                                    'logout' => '<span class="badge badge-info">خروج</span>',
                                    'settings_update' => '<span class="badge badge-warning">إعدادات</span>',
                                    'path_add' => '<span class="badge badge-success">مسار جديد</span>',
                                    'path_delete' => '<span class="badge badge-danger">حذف مسار</span>',
                                ];
                                echo $actionLabels[$log['action']] ?? '<span class="badge badge-info">' . htmlspecialchars($log['action']) . '</span>';
                                ?>
                            </td>
                            <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($log['details'] ?? '') ?></td>
                            <td style="white-space:nowrap;"><?= $log['created_at'] ?? '' ?></td>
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
