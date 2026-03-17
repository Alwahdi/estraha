<?php $pageTitle = 'المسارات المقفلة'; $activePage = 'locked_paths'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>المسارات المقفلة</h1>
        <p>إدارة وتحديد صلاحيات الوصول للمجلدات</p>
    </div>
    <button class="btn btn-primary" onclick="openModal()">
        <i class="fas fa-lock"></i> قفل مسار جديد
    </button>
</div>

<?php if (!empty($saved)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تم الحفظ بنجاح</div>
<?php endif; ?>
<?php if (!empty($error)): ?>
    <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <div class="card-title">المسارات المحمية (<?= count($paths ?? []) ?>)</div>
    </div>

    <?php if (empty($paths)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">🔒</div>
            <p style="color:var(--text-muted);">لا توجد مسارات مقفلة حالياً</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>المسار</th>
                        <th>الاسم</th>
                        <th>المستخدمين المصرح لهم</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paths as $path): ?>
                        <tr>
                            <td style="direction:ltr;text-align:left;font-family:monospace;"><?= htmlspecialchars($path['path']) ?></td>
                            <td><?= htmlspecialchars($path['name']) ?></td>
                            <td>
                                <span class="badge badge-info"><?= $path['user_count'] ?> مستخدم</span>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;">
                                    <button class="btn btn-icon btn-ghost" onclick='openEditModal(<?= json_encode($path) ?>)' title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <a href="/estraha/public/admin/locked-paths/delete?id=<?= $path['id'] ?>" class="btn btn-icon btn-ghost text-danger" onclick="return confirm('حذف القفل عن هذا المسار؟');">
                                        <i class="fas fa-unlock"></i>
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

<!-- Modal -->
<div class="modal-overlay" id="pathModal">
    <div class="modal" style="width:600px;max-width:95%;">
        <div class="modal-header">
            <h3 id="modalTitle">قفل مسار جديد</h3>
            <button class="modal-close" onclick="closeModal()">✕</button>
        </div>
        <form method="POST" action="/estraha/public/admin/locked-paths/save" id="pathForm">
            <input type="hidden" name="id" id="path_id">
            
            <div class="form-group">
                <label>مسار المجلد <span style="color:var(--danger);">*</span></label>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-ghost" onclick="openBrowser()" title="استعراض المجلدات" style="border:1px solid var(--border);color:var(--text-primary);"><i class="fas fa-folder-open"></i></button>
                    <!-- Input with Datalist -->
                    <input type="text" name="path" id="path_input" list="paths_list" class="form-control" placeholder="اكتب المسار أو اختر..." dir="ltr" required>
                    <datalist id="paths_list">
                        <?php foreach (($availablePaths ?? []) as $ap): ?>
                            <option value="<?= htmlspecialchars($ap) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="form-hint">يمكنك اختيار مسار رئيسي أو كتابة مسار فرعي يدوياً</div>
            </div>

            <div class="form-group">
                <label>اسم للعرض (اختياري)</label>
                <input type="text" name="name" id="name_input" class="form-control" placeholder="مثال: ملفات خاصة">
            </div>
            
            <div class="form-group">
                <label>وصف (اختياري)</label>
                <textarea name="description" id="desc_input" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-group">
                <label>المستخدمين المصرح لهم</label>
                <div style="background:var(--bg-input);border:1px solid var(--border);border-radius:10px;padding:12px;">
                    <div style="margin-bottom:8px;border-bottom:1px solid var(--border);padding-bottom:8px;">
                        <input type="text" id="user_search" class="form-control" placeholder="بحث عن مستخدم..." style="font-size:12px;padding:6px;">
                    </div>
                    <div id="users_container" style="max-height:180px;overflow-y:auto;display:flex;flex-direction:column;gap:4px;">
                        <?php if(empty($users)): ?>
                            <div style="padding:10px;text-align:center;color:var(--text-muted);">لا يوجد مستخدمين مضافين</div>
                        <?php else: ?>
                            <?php foreach($users as $u): ?>
                                <label class="form-check" style="cursor:pointer;padding:6px;border-radius:6px;transition:background 0.2s;">
                                    <input type="checkbox" name="users[]" value="<?= $u['id'] ?>" class="user-checkbox" id="user_<?= $u['id'] ?>">
                                    <span class="user-name"><?= htmlspecialchars($u['full_name'] ?: $u['username']) ?></span>
                                    <small style="opacity:0.6;margin-right:auto;font-family:monospace;">(<?= htmlspecialchars($u['username']) ?>)</small>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-full">حفظ</button>
        </form>
    </div>
</div>

<script>
// Filter Users
const userSearch = document.getElementById('user_search');
if(userSearch){
    userSearch.addEventListener('input', function(e){
        const term = e.target.value.toLowerCase();
        document.querySelectorAll('.form-check').forEach(row => {
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(term) ? 'flex' : 'none';
        });
    });
}

function openModal() {
    document.getElementById('modalTitle').innerText = 'قفل مسار جديد';
    document.getElementById('pathForm').reset();
    document.getElementById('path_id').value = '';
    // Uncheck all users
    document.querySelectorAll('.user-checkbox').forEach(cb => cb.checked = false);
    document.getElementById('pathModal').classList.add('active');
}

async function openEditModal(path) {
    document.getElementById('modalTitle').innerText = 'تعديل قفل المسار';
    document.getElementById('path_id').value = path.id;
    document.getElementById('path_input').value = path.path;
    document.getElementById('name_input').value = path.name;
    document.getElementById('desc_input').value = path.description;
    
    // Reset Checkboxes
    document.querySelectorAll('.user-checkbox').forEach(cb => cb.checked = false);
    
    try {
        const res = await fetch('/estraha/public/admin/locked-paths/users?id=' + path.id);
        const userIds = await res.json();
        console.log('Assigned Users:', userIds);
        
        // Check assigned users
        userIds.forEach(uid => {
            // Note: API returns array of strings or ints, handle both
            const cb = document.getElementById('user_' + uid);
            if(cb) {
                cb.checked = true;
                // Move checked to top?
                // cb.parentElement.parentElement.prepend(cb.parentElement);
            }
        });
    } catch(e) { console.error('Error fetching users:', e); }

    document.getElementById('pathModal').classList.add('active');
}

function closeModal() {
    document.getElementById('pathModal').classList.remove('active');
}

function togglePathMode() {
    const input = document.getElementById('path_input');
    if (input.getAttribute('list')) {
        input.removeAttribute('list');
        input.placeholder = "اكتب المسار يدوياً...";
    } else {
        input.setAttribute('list', 'paths_list');
        input.placeholder = "اكتب لتتم البحث أو اختر...";
    }
}

// AJAX Autocomplete
const pathInput = document.getElementById('path_input');
const pathsList = document.getElementById('paths_list');
let searchTimeout;

if(pathInput){
    pathInput.addEventListener('input', function(e){
        const val = e.target.value;
        if(val.length < 2) return;
        
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(async () => {
            try {
                const res = await fetch('/estraha/public/admin/paths/search?q=' + encodeURIComponent(val));
                const folders = await res.json();
                
                pathsList.innerHTML = '';
                // Add Root Paths back? Maybe not needed if searching
                
                if(folders.length > 0){
                   folders.forEach(f => {
                       const opt = document.createElement('option');
                       opt.value = f;
                       pathsList.appendChild(opt);
                   });
                }
            } catch(e) {}
        }, 300); // Debounce 300ms
    });
}


// --- Folder Browser Logic ---
let currentBrowserPath = '';

function openBrowser() {
    document.getElementById('browserModal').classList.add('active');
    loadPath('');
}

function closeBrowser() {
    document.getElementById('browserModal').classList.remove('active');
}

async function loadPath(path) {
    const list = document.getElementById('browser_list');
    const pathDisplay = document.getElementById('browser_current_path');
    
    list.innerHTML = '<div style="padding:20px;text-align:center;color:var(--text-muted);"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div>';
    
    try {
        const res = await fetch('/estraha/public/admin/paths/browse?path=' + encodeURIComponent(path));
        const data = await res.json();
        
        currentBrowserPath = data.current || '';
        pathDisplay.innerText = currentBrowserPath || 'This PC';
        
        list.innerHTML = '';

        // Up Button
        if (data.parent) { // Only show dotdot if parent exists
             const item = document.createElement('div');
             item.className = 'browser-item';
             item.innerHTML = '<i class="fas fa-level-up-alt" style="color:var(--warning);"></i> <span>.. (للخلف)</span>';
             item.onclick = () => loadPath(data.parent);
             list.appendChild(item);
        } else if (currentBrowserPath && currentBrowserPath.length > 3) {
             // Fallback for Windows roots (e.g. C:\ -> go to Drive List empty path)
             const item = document.createElement('div');
             item.className = 'browser-item';
             item.innerHTML = '<i class="fas fa-desktop" style="color:var(--info);"></i> <span>الأقراص</span>';
             item.onclick = () => loadPath('');
             list.appendChild(item);
        }

        if (data.folders && data.folders.length > 0) {
            data.folders.forEach(f => {
                const item = document.createElement('div');
                item.className = 'browser-item';
                const icon = f.is_drive ? 'hdd' : 'folder';
                const color = f.is_drive ? 'var(--info)' : 'var(--warning)';
                item.innerHTML = `<i class="fas fa-${icon}" style="color:${color};"></i> <span>${f.name}</span>`;
                item.onclick = () => loadPath(f.path);
                list.appendChild(item);
            });
        } else {
             list.innerHTML += '<div style="padding:20px;text-align:center;color:var(--text-muted);">لا توجد مجلدات</div>';
        }

    } catch(e) {
        list.innerHTML = '<div style="padding:10px;color:var(--danger);">خطأ في التحميل: ' + e.message + '</div>';
    }
}

function selectCurrentPath() {
    if (!currentBrowserPath) {
        alert('الرجاء اختيار مجلد');
        return;
    }
    document.getElementById('path_input').value = currentBrowserPath;
    closeBrowser();
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal-overlay')) {
        event.target.classList.remove('active');
    }
}
</script>

<!-- Folder Browser Modal -->
<div class="modal-overlay" id="browserModal" style="z-index:200;">
    <div class="modal" style="width:500px;height:600px;display:flex;flex-direction:column;">
        <div class="modal-header">
            <h3>استعراض المجلدات</h3>
            <button class="modal-close" onclick="closeBrowser()">✕</button>
        </div>
        <div style="background:var(--bg-input);padding:8px;border-radius:6px;margin-bottom:10px;font-family:monospace;direction:ltr;text-align:left;border:1px solid var(--border);" id="browser_current_path">
            ...
        </div>
        <div id="browser_list" style="flex:1;overflow-y:auto;border:1px solid var(--border);border-radius:8px;margin-bottom:15px;">
            <!-- Items -->
        </div>
        <div style="display:flex;gap:10px;">
            <button class="btn btn-primary" onclick="selectCurrentPath()" style="flex:1;">اختر هذا المجلد</button>
            <button class="btn btn-ghost" onclick="closeBrowser()">إلغاء</button>
        </div>
    </div>
</div>

<style>
.browser-item {
    padding: 10px 12px;
    border-bottom: 1px solid var(--border);
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: background 0.2s;
}
.browser-item:hover {
    background: rgba(255,255,255,0.05);
}
.browser-item:last-child { border-bottom: none; }
</style>
