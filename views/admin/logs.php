<?php $pageTitle = 'السجلات'; $activePage = 'logs'; ?>
<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header" style="display:flex;align-items:center;justify-content:space-between;">
    <div>
        <h1>سجل النشاطات</h1>
        <p>تتبع جميع الإجراءات والأحداث</p>
    </div>
    <a href="/estraha/public/admin/logs/clear" class="btn btn-danger" onclick="return confirm('هل تريد مسح جميع السجلات؟');">
        <i class="fas fa-eraser"></i> مسح الكل
    </a>
</div>

<?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> تمت العملية بنجاح</div>
<?php endif; ?>

<!-- Filters -->
<div class="card" style="padding:16px;">
    <form method="GET" action="/estraha/public/admin/logs" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;">
        <div class="form-group" style="margin-bottom:0;flex:1;min-width:200px;">
            <label>بحث</label>
            <input type="text" name="search" class="form-control" style="padding:8px 12px;" value="<?= htmlspecialchars($search ?? '') ?>" placeholder="بحث في التفاصيل، اسم المستخدم، IP...">
        </div>
        <div class="form-group" style="margin-bottom:0;min-width:150px;">
            <label>الإجراء</label>
            <select name="action_filter" class="form-control" style="padding:8px 12px;">
                <option value="">الكل</option>
                <?php foreach ($actions ?? [] as $act): ?>
                    <option value="<?= htmlspecialchars($act) ?>" <?= ($action_filter ?? '') === $act ? 'selected' : '' ?>><?= htmlspecialchars($act) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm" style="padding:8px 16px;"><i class="fas fa-search"></i> بحث</button>
        <a href="/estraha/public/admin/logs" class="btn btn-ghost btn-sm" style="padding:8px 16px;"><i class="fas fa-times"></i> مسح</a>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <div class="card-title"><i class="fas fa-history" style="color:var(--warning);margin-left:6px;"></i> السجلات (<?= number_format($total ?? 0) ?>)</div>
        <span style="color:var(--text-muted);font-size:12px;">صفحة <?= $page ?? 1 ?> من <?= $total_pages ?? 1 ?></span>
    </div>

    <?php if (empty($logs)): ?>
        <div style="text-align:center;padding:40px;">
            <div style="font-size:48px;margin-bottom:12px;opacity:0.3;">📋</div>
            <p style="color:var(--text-muted);">لا توجد سجلات</p>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>المستخدم</th>
                        <th>الإجراء</th>
                        <th>التفاصيل</th>
                        <th>IP</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td style="font-weight:600;color:var(--text-primary);"><?= htmlspecialchars($log['username'] ?? 'نظام') ?></td>
                            <td>
                                <?php
                                $actionColors = [
                                    'login' => 'badge-success', 'logout' => 'badge-info',
                                    'settings_update' => 'badge-warning', 'path_add' => 'badge-success',
                                    'path_delete' => 'badge-danger', 'user_add' => 'badge-success',
                                    'user_delete' => 'badge-danger', 'block_add' => 'badge-danger',
                                    'block_remove' => 'badge-success', 'logs_cleared' => 'badge-warning',
                                ];
                                $cls = $actionColors[$log['action']] ?? 'badge-info';
                                ?>
                                <span class="badge <?= $cls ?>"><?= htmlspecialchars($log['action']) ?></span>
                            </td>
                            <td style="max-width:350px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars($log['details'] ?? '') ?>">
                                <?= htmlspecialchars($log['details'] ?? '') ?>
                            </td>
                            <td style="direction:ltr;font-family:monospace;font-size:12px;"><?= htmlspecialchars($log['ip_address'] ?? '') ?></td>
                            <td style="white-space:nowrap;font-size:12px;"><?= $log['created_at'] ?? '' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if (($total_pages ?? 1) > 1): ?>
            <div style="display:flex;gap:6px;justify-content:center;margin-top:20px;padding-top:16px;border-top:1px solid var(--border);">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search ?? '') ?>&action_filter=<?= urlencode($action_filter ?? '') ?>" class="btn btn-sm btn-ghost"><i class="fas fa-chevron-right"></i></a>
                <?php endif; ?>
                
                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= urlencode($search ?? '') ?>&action_filter=<?= urlencode($action_filter ?? '') ?>" class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>"><?= $i ?></a>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search ?? '') ?>&action_filter=<?= urlencode($action_filter ?? '') ?>" class="btn btn-sm btn-ghost"><i class="fas fa-chevron-left"></i></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

    </main>
</body>
</html>
