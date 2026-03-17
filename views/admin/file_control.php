<?php include __DIR__ . '/layout.php'; ?>

<div class="page-header">
    <h1>التحكم بالملفات</h1>
    <p>إدارة امتدادات الملفات المسموح بتشغيلها والمسموح بتحميلها مباشرة.</p>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">إعدادات الامتدادات</h3>
            </div>
            
            <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> تم حفظ الإعدادات بنجاح
            </div>
            <?php endif; ?>

            <form action="/estraha/public/admin/file-control" method="POST">
                
                <div class="form-group">
                    <label>امتدادات التشغيل (Playable Extensions)</label>
                    <textarea name="playable_extensions" class="form-control" rows="3" dir="ltr"><?= htmlspecialchars($playable) ?></textarea>
                    <div class="form-hint">هذه الملفات ستفتح في المشغل (Player). افصل بين الامتدادات بفاصلة (,).</div>
                </div>

                <div class="form-group">
                    <label>امتدادات التحميل المباشر (Direct Download Extensions)</label>
                    <textarea name="downloadable_extensions" class="form-control" rows="3" dir="ltr"><?= htmlspecialchars($downloadable) ?></textarea>
                    <div class="form-hint">هذه الملفات سيتم تحميلها مباشرة عند الضغط عليها ولن تفتح في المشغل. مثال: apk, exe, pdf</div>
                </div>

                <div class="form-group" style="margin-top: 24px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ التغييرات
                    </button>
                </div>

            </form>
        </div>
        
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            <strong>ملاحظة:</strong> أي ملف لا يندرج تحت القائمتين سيتم التعامل معه بناءً على إعدادات المتصفح الافتراضية.
        </div>
    </div>
</div>

    </main>
</body>
</html>
