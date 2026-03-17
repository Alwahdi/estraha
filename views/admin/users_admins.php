<?php $pageTitle = 'المشرفون'; $activePage = 'users'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>إدارة المشرفين</h1>
        <p>إضافة وإدارة حسابات المشرفين</p>
    </div>
    <button class="btn btn-primary" onclick="document.getElementById('addModal').classList.add('active')">
        <i class="fas fa-user-plus"></i> إضافة مشرف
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
        <div class="card-title"><i class="fas fa-users-cog" style="color:var(--primary);margin-left:6px;"></i> المشرفون (<?= count($users ?? []) ?>)</div>
    </div>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>اسم المستخدم</th>
                    <th>الاسم الكامل</th>
                    <th>الدور</th>
                    <th>الحالة</th>
                    <th>آخر دخول</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $i => $user): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($user['username']) ?></td>
                        <td><?= htmlspecialchars($user['full_name'] ?? '') ?></td>
                        <td>
                            <?php if ($user['role'] === 'admin'): ?>
                                <span class="badge badge-danger">مدير</span>
                            <?php else: ?>
                                <span class="badge badge-info">مشرف</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['status'] === 'active'): ?>
                                <span class="badge badge-success">نشط</span>
                            <?php else: ?>
                                <span class="badge badge-danger">معطل</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap;"><?= $user['last_login'] ?? 'لم يدخل بعد' ?></td>
                        <td>
                            <?php if ($user['id'] != ($_SESSION['admin_id'] ?? 0)): ?>
                                <a href="/estraha/public/admin/users/admins/delete?id=<?= $user['id'] ?>" class="btn btn-icon btn-ghost" style="color:var(--danger);" onclick="return confirm('هل أنت متأكد من حذف هذا المشرف؟');">
                                    <i class="fas fa-trash"></i>
                                </a>
                            <?php else: ?>
                                <span style="color:var(--text-muted);font-size:12px;">أنت</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Admin Modal -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-user-plus" style="color:var(--primary);margin-left:8px;"></i> إضافة مشرف جديد</h3>
            <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('active')">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/users/admins/add">
            <div class="form-group">
                <label>اسم المستخدم <span style="color:var(--danger);">*</span></label>
                <input type="text" name="username" class="form-control" required>
            </div>
            <div class="form-group">
                <label>كلمة المرور <span style="color:var(--danger);">*</span></label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <div class="form-group">
                <label>الاسم الكامل</label>
                <input type="text" name="full_name" class="form-control">
            </div>
            <div class="form-group">
                <label>الدور</label>
                <select name="role" class="form-control">
                    <option value="moderator">مشرف</option>
                    <option value="admin">مدير</option>
                </select>
            </div>
            <div style="display:flex;gap:8px;margin-top:24px;">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> إضافة</button>
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('active')">إلغاء</button>
            </div>
        </form>
    </div>
</div>

    </main>
</body>
</html>
