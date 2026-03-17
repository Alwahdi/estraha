<?php $pageTitle = 'المستخدمون'; $activePage = 'clients'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>إدارة المستخدمين</h1>
        <p>إدارة حسابات المستخدمين (Clients)</p>
    </div>
    <button class="btn btn-primary" onclick="openAddModal()">
        <i class="fas fa-user-plus"></i> إضافة مستخدم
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
        <div class="card-title">قائمة المستخدمين</div>
        
        <!-- Search Form -->
        <form method="GET" action="/estraha/public/admin/users/clients" style="display:flex;gap:10px;align-items:center;">
            <div class="search-box">
                <input type="text" name="search" class="form-control" placeholder="بحث بالاسم أو البريد..." value="<?= htmlspecialchars($search ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-ghost"><i class="fas fa-search"></i></button>
            <?php if(!empty($search)): ?>
                <a href="/estraha/public/admin/users/clients" class="btn btn-ghost" title="إلغاء البحث"><i class="fas fa-times"></i></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($users)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">👥</div>
            <p style="color:var(--text-muted);">لا يوجد مستخدمون مطابقون</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>الاسم</th>
                        <th>اسم المستخدم</th>
                        <th>البريد</th>
                        <th>الحالة</th>
                        <th>تاريخ التسجيل</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= $user['id'] ?></td>
                            <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($user['full_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($user['username'] ?? '') ?></td>
                            <td><?= htmlspecialchars($user['email'] ?? '') ?></td>
                            <td>
                                <?php if ($user['status'] === 'active'): ?>
                                    <span class="badge badge-success">نشط</span>
                                <?php elseif ($user['status'] === 'pending'): ?>
                                    <span class="badge badge-warning">معلق</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">محظور</span>
                                <?php endif; ?>
                            </td>
                            <td style="direction:ltr;text-align:right;"><?= substr($user['created_at'] ?? '', 0, 10) ?></td>
                            <td>
                                <div style="display:flex;gap:6px;justify-content:flex-end;">
                                    <button class="btn btn-icon btn-ghost" onclick='openEditModal(<?= json_encode($user) ?>)' title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="/estraha/public/admin/users/clients/toggle?id=<?= $user['id'] ?>" class="btn btn-icon btn-ghost" title="<?= $user['status'] === 'active' ? 'حظر' : 'تفعيل' ?>">
                                        <i class="fas fa-<?= $user['status'] === 'active' ? 'ban' : 'check-circle' ?>"></i>
                                    </a>
                                    <a href="/estraha/public/admin/users/clients/delete?id=<?= $user['id'] ?>" class="btn btn-icon btn-ghost text-danger" style="color:var(--danger);" onclick="return confirm('حذف هذا المستخدم نهائياً؟');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if (($totalPages ?? 1) > 1): ?>
            <div style="display:flex;justify-content:center;gap:5px;margin-top:20px;">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <a href="?page=<?= $p ?>&search=<?= urlencode($search ?? '') ?>" 
                       class="btn <?= ($p == ($page ?? 1)) ? 'btn-primary' : 'btn-ghost' ?>" 
                       style="padding:5px 12px;">
                        <?= $p ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Add Modal -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <h3>إضافة مستخدم جديد</h3>
            <button class="modal-close" onclick="closeModal('addModal')">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/users/clients/add">
            <div class="form-group">
                <label>اسم المستخدم <span style="color:var(--danger);">*</span></label>
                <input type="text" name="username" class="form-control" required>
            </div>
            <div class="form-group">
                <label>الاسم الكامل</label>
                <input type="text" name="full_name" class="form-control">
            </div>
            <div class="form-group">
                <label>البريد الإلكتروني</label>
                <input type="email" name="email" class="form-control">
            </div>
            <div class="form-group">
                <label>كلمة المرور <span style="color:var(--danger);">*</span></label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <div class="form-group">
                <label>الحالة</label>
                <select name="status" class="form-control">
                    <option value="active">نشط</option>
                    <option value="pending">معلق</option>
                    <option value="inactive">غير نشط</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary w-full">حفظ</button>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <div class="modal-header">
            <h3>تعديل مستخدم</h3>
            <button class="modal-close" onclick="closeModal('editModal')">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/users/clients/edit" id="editForm">
            <input type="hidden" name="id" id="edit_id">
            <div class="form-group">
                <label>اسم المستخدم <span style="color:var(--danger);">*</span></label>
                <input type="text" name="username" id="edit_username" class="form-control" required>
            </div>
            <div class="form-group">
                <label>الاسم الكامل</label>
                <input type="text" name="full_name" id="edit_full_name" class="form-control">
            </div>
            <div class="form-group">
                <label>البريد الإلكتروني</label>
                <input type="email" name="email" id="edit_email" class="form-control">
            </div>
            <div class="form-group">
                <label>كلمة المرور <small style="color:var(--text-muted);">(اتركها فارغة لعدم التغيير)</small></label>
                <input type="password" name="password" class="form-control">
            </div>
            <div class="form-group">
                <label>الحالة</label>
                <select name="status" id="edit_status" class="form-control">
                    <option value="active">نشط</option>
                    <option value="pending">معلق</option>
                    <option value="inactive">غير نشط</option>
                    <option value="blocked">محظور</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary w-full">حفظ التعديلات</button>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('addModal').classList.add('active');
}

function openEditModal(user) {
    document.getElementById('edit_id').value = user.id;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_full_name').value = user.full_name;
    document.getElementById('edit_email').value = user.email;
    document.getElementById('edit_status').value = user.status;
    document.getElementById('editModal').classList.add('active');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('active');
}

// Close on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal-overlay')) {
        event.target.classList.remove('active');
    }
}
</script>

    </main>
</body>
</html>
