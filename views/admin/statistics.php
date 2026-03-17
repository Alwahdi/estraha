<?php include __DIR__ . '/layout.php'; ?>

<style>
    .stat-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }
    .stat-card-custom {
        background: linear-gradient(135deg, var(--primary), var(--primary-hover));
        border-radius: 16px;
        padding: 24px;
        color: white;
        box-shadow: 0 10px 20px rgba(93, 92, 222, 0.2);
    }
    .stat-card-custom.green { background: linear-gradient(135deg, #10B981, #059669); box-shadow: 0 10px 20px rgba(16, 185, 129, 0.2); }
    .stat-card-custom.purple { background: linear-gradient(135deg, #8B5CF6, #7C3AED); box-shadow: 0 10px 20px rgba(139, 92, 246, 0.2); }
    
    .stat-card-custom h3 {
        font-size: 14px;
        opacity: 0.9;
        margin-bottom: 8px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .stat-card-custom .value {
        font-size: 32px;
        font-weight: 800;
    }
    .table-responsive-custom {
        max-height: 450px;
        overflow-y: auto;
    }
    .grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
    }
    @media (max-width: 1024px) {
        .grid-2 { grid-template-columns: 1fr; }
    }
    .badge-device {
        padding: 4px 10px;
        border-radius: 8px;
        font-size: 11px;
        font-weight: 700;
    }
    .badge-mobile { background: rgba(59, 130, 246, 0.15); color: #3B82F6; }
    .badge-desktop { background: rgba(16, 185, 129, 0.15); color: #10B981; }
    .badge-tablet { background: rgba(139, 92, 246, 0.15); color: #8B5CF6; }
</style>

<div class="page-header" style="display:flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
    <div>
        <h1>الإحصائيات</h1>
        <p>تحليل مفصل لنشاط المستخدمين والمحتوى.</p>
    </div>
    <div style="display:flex; gap: 12px; align-items: center;">
        <select onchange="window.location.href='?days='+this.value" class="form-control" style="width: auto;">
            <option value="7" <?= $days == 7 ? 'selected' : '' ?>>آخر 7 أيام</option>
            <option value="30" <?= $days == 30 ? 'selected' : '' ?>>آخر 30 يوم</option>
            <option value="90" <?= $days == 90 ? 'selected' : '' ?>>آخر 90 يوم</option>
            <option value="365" <?= $days == 365 ? 'selected' : '' ?>>آخر سنة</option>
        </select>
        <button onclick="resetStats()" class="btn btn-danger">
            <i class="fas fa-trash-alt"></i> تصفير
        </button>
    </div>
</div>

<div class="stat-cards">
    <div class="stat-card-custom">
        <h3><i class="fas fa-eye"></i> إجمالي المشاهدات</h3>
        <div class="value"><?= number_format((int)$totalViews) ?></div>
    </div>
    <div class="stat-card-custom green">
        <h3><i class="fas fa-users"></i> زوار فريدون</h3>
        <div class="value"><?= number_format((int)$uniqueVisitors) ?></div>
    </div>
    <div class="stat-card-custom purple">
        <h3><i class="fas fa-file"></i> ملفات فريدة تمت مشاهدتها</h3>
        <div class="value"><?= number_format((int)$uniqueFiles) ?></div>
    </div>
</div>

<div class="grid-2">
    <!-- Most Viewed -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-fire" style="color:var(--danger); margin-left:8px;"></i> الملفات الأكثر مشاهدة</h3>
        </div>
        <div class="table-responsive-custom">
            <table>
                <thead>
                    <tr>
                        <th>الملف</th>
                        <th>النوع</th>
                        <th style="text-align:center;">المشاهدات</th>
                        <th style="text-align:center;">زوار فريدون</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mostViewed)): ?>
                        <tr><td colspan="4" style="text-align:center; color:var(--text-muted);">لا توجد بيانات متاحة</td></tr>
                    <?php else: foreach ($mostViewed as $file): ?>
                        <tr>
                            <td title="<?= htmlspecialchars($file['file_path']) ?>" style="max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                                <?= htmlspecialchars(basename($file['file_path'])) ?>
                            </td>
                            <td><span class="badge badge-info"><?= strtoupper($file['file_type'] ?: 'N/A') ?></span></td>
                            <td style="text-align:center; font-weight:700; color:var(--primary);"><?= number_format($file['views']) ?></td>
                            <td style="text-align:center;"><?= number_format($file['unique_ips']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Stats by Section -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-folder" style="color:var(--warning); margin-left:8px;"></i> إحصائيات الأقسام</h3>
        </div>
        <div class="table-responsive-custom">
            <table>
                <thead>
                    <tr>
                        <th>القسم</th>
                        <th style="text-align:center;">المشاهدات</th>
                        <th style="text-align:center;">زوار فريدون</th>
                        <th style="text-align:center;">ملفات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sectionStats)): ?>
                        <tr><td colspan="4" style="text-align:center; color:var(--text-muted);">لا توجد بيانات متاحة</td></tr>
                    <?php else: foreach ($sectionStats as $section): ?>
                        <tr>
                            <td><?= htmlspecialchars($section['section'] ?: 'الرئيسية') ?></td>
                            <td style="text-align:center; font-weight:700; color:var(--success);"><?= number_format($section['total_views']) ?></td>
                            <td style="text-align:center;"><?= number_format($section['unique_visitors']) ?></td>
                            <td style="text-align:center;"><?= number_format($section['unique_files']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Device Stats -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-mobile-alt" style="color:var(--info); margin-left:8px;"></i> إحصائيات الأجهزة</h3>
        </div>
        <div class="table-responsive-custom">
            <table>
                <thead>
                    <tr>
                        <th>الجهاز</th>
                        <th>المتصفح / نظام التشغيل</th>
                        <th style="text-align:center;">المشاهدات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($deviceStats)): ?>
                        <tr><td colspan="3" style="text-align:center; color:var(--text-muted);">لا توجد بيانات متاحة</td></tr>
                    <?php else: foreach ($deviceStats as $device): ?>
                        <tr>
                            <td>
                                <span class="badge-device badge-<?= $device['device_type'] ?: 'desktop' ?>">
                                    <i class="fas fa-<?= $device['device_type'] === 'mobile' ? 'mobile-alt' : ($device['device_type'] === 'tablet' ? 'tablet-alt' : 'desktop') ?>"></i>
                                    <?= htmlspecialchars($device['device_name'] ?: 'N/A') ?>
                                </span>
                            </td>
                            <td>
                                <div style="font-size:13px; font-weight:600;"><?= htmlspecialchars($device['browser']) ?></div>
                                <div style="font-size:11px; color:var(--text-muted);"><?= htmlspecialchars($device['os']) ?></div>
                            </td>
                            <td style="text-align:center; font-weight:700;"><?= number_format($device['views']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- IP Stats -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-network-wired" style="color:var(--primary); margin-left:8px;"></i> أكثر عناوين IP نشاطاً</h3>
        </div>
        <div class="table-responsive-custom">
            <table>
                <thead>
                    <tr>
                        <th>IP</th>
                        <th style="text-align:center;">المشاهدات</th>
                        <th>الأجهزة المستخدمة</th>
                        <th>آخر زيارة</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ipStats)): ?>
                        <tr><td colspan="4" style="text-align:center; color:var(--text-muted);">لا توجد بيانات متاحة</td></tr>
                    <?php else: foreach ($ipStats as $ip): ?>
                        <tr>
                            <td><code style="background:var(--bg-input); padding:2px 6px; border-radius:4px;"><?= htmlspecialchars($ip['ip_address']) ?></code></td>
                            <td style="text-align:center; font-weight:700;"><?= number_format($ip['views']) ?></td>
                            <td style="font-size:12px; max-width:150px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="<?= htmlspecialchars($ip['devices'] ?: '') ?>">
                                <?= htmlspecialchars($ip['devices'] ?: 'N/A') ?>
                            </td>
                            <td style="font-size:11px; white-space:nowrap;"><?= date('Y-m-d H:i', strtotime($ip['last_visit'])) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function resetStats() {
    if (confirm('هل أنت متأكد من تصفير جميع الإحصائيات؟ لا يمكن التراجع عن هذا الإجراء!')) {
        fetch('/estraha/public/admin/statistics/reset', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('تم تصفير الإحصائيات بنجاح.');
                location.reload();
            } else {
                alert('خطأ: فشل تصفير الإحصائيات.');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('حدث خطأ أثناء تصفير الإحصائيات.');
        });
    }
}
</script>

    </main>
</body>
</html>
