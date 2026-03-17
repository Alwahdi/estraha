<?php $pageTitle = 'المسارات'; $activePage = 'paths'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>إدارة المسارات</h1>
        <p>إضافة وإدارة مجلدات الوسائط</p>
    </div>
    <div style="display:flex;gap:8px;">
        <button class="btn btn-primary" onclick="document.getElementById('addModal').classList.add('active')">
            <i class="fas fa-plus"></i> إضافة مسار
        </button>
        <a href="/estraha/public/admin/paths/scan" class="btn btn-success" id="scanAllBtn" onclick="this.innerHTML='<i class=\'fas fa-spinner fa-spin\'></i> جاري المسح...';">
            <i class="fas fa-sync-alt"></i> مسح جميع المسارات
        </a>
    </div>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تمت العملية بنجاح</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-folder-open" style="color:var(--primary);margin-left:6px;"></i> المسارات المسجلة (<?= count($paths ?? []) ?>)</div>
    </div>

    <?php if (empty($paths)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">📁</div>
            <p style="color:var(--text-muted);margin-bottom:16px;">لا توجد مسارات مسجلة بعد</p>
            <button class="btn btn-primary" onclick="document.getElementById('addModal').classList.add('active')">
                <i class="fas fa-plus"></i> إضافة أول مسار
            </button>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>الاسم</th>
                        <th>المسار</th>
                        <th>الملفات</th>
                        <th>الحالة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paths as $i => $path): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($path['display_name'] ?? '') ?></td>
                            <td style="direction:ltr;text-align:left;font-family:monospace;font-size:12px;max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars($path['real_path']) ?>">
                                <?= htmlspecialchars($path['real_path']) ?>
                            </td>
                            <td>
                                <span class="badge badge-info"><?= number_format($path['media_count'] ?? 0) ?></span>
                            </td>
                            <td>
                                <?php if ($path['is_active']): ?>
                                    <span class="badge badge-success"><i class="fas fa-check-circle"></i> نشط</span>
                                <?php else: ?>
                                    <span class="badge badge-danger"><i class="fas fa-times-circle"></i> معطل</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;">
                                    <a href="/estraha/public/admin/paths/scan?id=<?= $path['id'] ?>" class="btn btn-icon btn-ghost" title="مسح الملفات" onclick="this.innerHTML='<i class=\'fas fa-spinner fa-spin\'></i>';">
                                        <i class="fas fa-sync-alt"></i>
                                    </a>
                                    <a href="/estraha/public/admin/paths/toggle?id=<?= $path['id'] ?>" class="btn btn-icon btn-ghost" title="<?= $path['is_active'] ? 'تعطيل' : 'تفعيل' ?>">
                                        <i class="fas fa-<?= $path['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                    </a>
                                    <a href="/estraha/public/admin/paths/delete?id=<?= $path['id'] ?>" class="btn btn-icon btn-ghost" style="color:var(--danger);" title="حذف" onclick="return confirm('هل أنت متأكد من حذف هذا المسار وجميع ملفاته؟');">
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

<!-- Add Path Modal -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-folder-plus" style="color:var(--primary);margin-left:8px;"></i> إضافة مسار جديد</h3>
            <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('active')">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/paths/add">
            <div class="form-group">
                <label>المسار الكامل <span style="color:var(--danger);">*</span></label>
                <div style="display:flex;gap:8px;">
                    <input type="text" name="real_path" id="real_path_input" class="form-control" placeholder="مثال: C:\Media\افلام" dir="ltr" style="flex:1;" required>
                    <button type="button" class="btn btn-ghost" onclick="openFolderBrowser()"><i class="fas fa-search"></i> استعراض</button>
                </div>
                <div class="form-hint">أدخل المسار الكامل للمجلد الذي يحتوي على ملفات الوسائط</div>
            </div>
            <div class="form-group">
                <label>اسم العرض</label>
                <input type="text" name="display_name" class="form-control" placeholder="مثال: أفلام عربية">
                <div class="form-hint">اسم يظهر في الواجهة الأمامية. إذا تركته فارغاً سيستخدم اسم المجلد</div>
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-start;margin-top:24px;">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> إضافة وحفظ</button>
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('active')">إلغاء</button>
            </div>
        </form>
    </div>
</div>

<!-- Folder Browser Modal -->
<div class="modal-overlay" id="browserModal" style="z-index:9999;">
    <div class="modal" style="max-width:600px; width:90%; max-height:80vh; display:flex; flex-direction:column;">
        <div class="modal-header">
            <h3><i class="fas fa-search" style="color:var(--primary);margin-left:8px;"></i> استعراض المجلدات</h3>
            <button class="modal-close" onclick="document.getElementById('browserModal').classList.remove('active')">✕</button>
        </div>
        <div id="browserBreadcrumbs" style="padding:10px 20px; background:var(--bg-lighter); font-family:monospace; font-size:12px; border-bottom:1px solid var(--border); direction:ltr; overflow-x:auto; white-space:nowrap;">
            Loading...
        </div>
        <div id="browserContent" style="flex:1; overflow-y:auto; padding:10px;">
            <!-- Folder list will appear here -->
        </div>
        <div style="padding:15px; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; background:var(--bg-card);">
            <div id="selectedPathDisplay" style="font-family:monospace; font-size:12px; opacity:0.7; max-width:60%; overflow:hidden; text-overflow:ellipsis;" dir="ltr"></div>
            <div style="display:flex; gap:8px;">
                <button class="btn btn-success btn-sm" onclick="confirmFolderSelection()">تحديد هذا المجلد</button>
                <button class="btn btn-ghost btn-sm" onclick="document.getElementById('browserModal').classList.remove('active')">إلغاء</button>
            </div>
        </div>
    </div>
</div>

<style>
.browser-item {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    transition: background 0.2s;
    gap: 10px;
}
.browser-item:hover {
    background: rgba(255,255,255,0.05);
}
.browser-item i {
    color: var(--primary);
    width: 20px;
    text-align: center;
}
.browser-item.parent {
    color: var(--warning);
    border-bottom: 1px solid var(--border);
    margin-bottom: 5px;
    border-radius: 0;
}
</style>

<script>
let currentBrowserPath = '';

function openFolderBrowser() {
    document.getElementById('browserModal').classList.add('active');
    loadFolders('');
}

async function loadFolders(path) {
    const list = document.getElementById('browserContent');
    const crumbs = document.getElementById('browserBreadcrumbs');
    const selection = document.getElementById('selectedPathDisplay');
    
    list.innerHTML = '<div style="text-align:center;padding:20px;"><i class="fas fa-spinner fa-spin"></i> جارِ التحميل...</div>';
    
    try {
        const response = await fetch('/estraha/public/admin/paths/browse?path=' + encodeURIComponent(path));
        const data = await response.json();
        
        currentBrowserPath = data.current;
        crumbs.innerText = data.current || 'Home / Drives';
        selection.innerText = data.current;
        
        list.innerHTML = '';
        
        // Parent folder link
        if (data.parent !== null) {
            const div = document.createElement('div');
            div.className = 'browser-item parent';
            div.innerHTML = '<i class="fas fa-level-up-alt"></i> .. (المجلد الأعلى)';
            div.onclick = () => loadFolders(data.parent);
            list.appendChild(div);
        }
        
        if (data.folders.length === 0) {
            list.innerHTML += '<div style="text-align:center;padding:20px;opacity:0.5;">لا توجد مجلدات هنا</div>';
        }
        
        data.folders.forEach(f => {
            const div = document.createElement('div');
            div.className = 'browser-item';
            const icon = f.is_drive ? 'fas fa-hdd' : 'fas fa-folder';
            div.innerHTML = `<i class="${icon}"></i> ${f.name}`;
            div.onclick = () => loadFolders(f.path);
            list.appendChild(div);
        });
        
    } catch (e) {
        list.innerHTML = '<div class="alert alert-error">فشل تحميل المجلدات</div>';
    }
}

function confirmFolderSelection() {
    if (currentBrowserPath) {
        document.getElementById('real_path_input').value = currentBrowserPath;
        document.getElementById('browserModal').classList.remove('active');
    }
}
</script>

    </main>
</body>
</html>
