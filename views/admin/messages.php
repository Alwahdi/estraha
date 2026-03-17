<?php $pageTitle = 'الرسائل'; $activePage = 'messages'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>الرسائل</h1>
        <p>صندوق الرسائل الواردة</p>
    </div>
    <div style="display:flex;gap:8px;">
        <a href="/estraha/public/admin/messages/read-all" class="btn btn-ghost"><i class="fas fa-check-double"></i> تعليم الكل كمقروء</a>
    </div>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تمت العملية بنجاح</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-envelope" style="color:var(--info);margin-left:6px;"></i> الرسائل (<?= count($messages ?? []) ?>)</div>
    </div>
    <?php if (empty($messages)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">📬</div>
            <p style="color:var(--text-muted);">لا توجد رسائل</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th></th>
                        <th>المرسل</th>
                        <th>الموضوع</th>
                        <th>التاريخ</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($messages as $msg): ?>
                        <tr style="<?= $msg['status'] === 'new' ? 'background:rgba(59,130,246,0.05);' : '' ?>">
                            <td style="width:30px;">
                                <?php if ($msg['status'] === 'new'): ?>
                                    <span style="width:8px;height:8px;background:var(--info);border-radius:50%;display:inline-block;"></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight:<?= $msg['status'] === 'new' ? '700' : '400' ?>;color:var(--text-primary);">
                                <?= htmlspecialchars($msg['sender_name'] ?? 'زائر') ?>
                            </td>
                            <td>
                                <a href="/estraha/public/admin/messages/view?id=<?= $msg['id'] ?>" style="color:var(--text-primary);text-decoration:none;font-weight:<?= $msg['status'] === 'new' ? '600' : '400' ?>;">
                                    <?= htmlspecialchars($msg['subject'] ?? 'بدون موضوع') ?>
                                </a>
                                <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">
                                    <?= htmlspecialchars(mb_substr($msg['message'] ?? '', 0, 80)) ?>...
                                </div>
                            </td>
                            <td style="white-space:nowrap;font-size:12px;"><?= $msg['created_at'] ?? '' ?></td>
                            <td>
                                <div style="display:flex;gap:6px;">
                                    <a href="/estraha/public/admin/messages/view?id=<?= $msg['id'] ?>" class="btn btn-icon btn-ghost" title="عرض">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="/estraha/public/admin/messages/delete?id=<?= $msg['id'] ?>" class="btn btn-icon btn-ghost" style="color:var(--danger);" onclick="return confirm('حذف هذه الرسالة؟');" title="حذف">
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
