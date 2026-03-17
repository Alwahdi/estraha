<?php $pageTitle = 'الحظر'; $activePage = 'blocking'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>إدارة الحظر</h1>
        <p>حظر عناوين IP والأجهزة</p>
    </div>
    <button class="btn btn-danger" onclick="document.getElementById('addModal').classList.add('active')">
        <i class="fas fa-ban"></i> إضافة حظر
    </button>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تمت العملية بنجاح</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-shield-alt" style="color:var(--danger);margin-left:6px;"></i> القائمة السوداء (<?= count($blocked ?? []) ?>)</div>
    </div>
    <?php if (empty($blocked)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">🛡️</div>
            <p style="color:var(--text-muted);">لا توجد عناصر محظورة</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>المعرّف</th>
                        <th>النوع</th>
                        <th>السبب</th>
                        <th>التاريخ</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blocked as $i => $b): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td style="direction:ltr;font-family:monospace;font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($b['identifier'] ?? '') ?></td>
                            <td>
                                <?php
                                $typeLabels = ['ip' => 'IP', 'mac' => 'MAC', 'device' => 'جهاز', 'user_agent' => 'متصفح'];
                                echo '<span class="badge badge-warning">' . ($typeLabels[$b['block_type']] ?? $b['block_type']) . '</span>';
                                ?>
                            </td>
                            <td><?= htmlspecialchars($b['reason'] ?? '') ?></td>
                            <td style="white-space:nowrap;"><?= $b['created_at'] ?? '' ?></td>
                            <td>
                                <a href="/estraha/public/admin/blocking/delete?id=<?= $b['id'] ?>" class="btn btn-icon btn-ghost" style="color:var(--success);" title="إلغاء الحظر" onclick="return confirm('إلغاء حظر هذا العنصر؟');">
                                    <i class="fas fa-unlock"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Add Block Modal -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-ban" style="color:var(--danger);margin-left:8px;"></i> إضافة حظر جديد</h3>
            <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('active')">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/blocking/add">
            <div class="form-group">
                <label>نوع الحظر</label>
                <select name="block_type" class="form-control">
                    <option value="ip">عنوان IP</option>
                    <option value="mac">عنوان MAC</option>
                    <option value="device">معرّف الجهاز</option>
                    <option value="user_agent">User Agent</option>
                </select>
            </div>
            <div class="form-group">
                <label>المعرّف <span style="color:var(--danger);">*</span></label>
                <input type="text" name="identifier" class="form-control" dir="ltr" placeholder="192.168.1.100" required>
                <div class="form-hint">أدخل عنوان IP أو MAC أو معرّف الجهاز</div>
            </div>
            <div class="form-group">
                <label>السبب</label>
                <textarea name="reason" class="form-control" rows="2" placeholder="سبب الحظر (اختياري)"></textarea>
            </div>
            <div style="display:flex;gap:8px;margin-top:24px;">
                <button type="submit" class="btn btn-danger"><i class="fas fa-ban"></i> حظر</button>
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('active')">إلغاء</button>
            </div>
        </form>
    </div>
</div>

    </main>
</body>
</html>
