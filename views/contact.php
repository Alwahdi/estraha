<div class="max-w-2xl mx-auto py-8">
    <h1 class="text-3xl font-bold mb-6 text-center section-title">اتصل بنا</h1>
        
        <?php if (isset($success)): ?>
            <div class="bg-green-500/20 border border-green-500 text-green-400 p-4 rounded-xl mb-6 text-center">
                <i class="fas fa-check-circle mr-2"></i> <?= $success ?>
            </div>
        <?php endif; ?>

        <div class="bg-gray-900/40 border border-gray-800 p-8 rounded-2xl backdrop-blur-md">
            <form action="/estraha/public/contact" method="POST" class="space-y-6">
                <div>
                    <label class="block text-gray-400 text-sm mb-2">الاسم (اختياري)</label>
                    <input type="text" name="name" class="w-full bg-black/40 border border-gray-700 rounded-xl px-4 py-2.5 outline-none focus:border-primary transition-colors">
                </div>
                <div>
                    <label class="block text-gray-400 text-sm mb-2">الموضوع (اختياري)</label>
                    <input type="text" name="subject" class="w-full bg-black/40 border border-gray-700 rounded-xl px-4 py-2.5 outline-none focus:border-primary transition-colors">
                </div>
                <div>
                    <label class="block text-gray-400 text-sm mb-2">الرسالة</label>
                    <textarea name="message" rows="5" required class="w-full bg-black/40 border border-gray-700 rounded-xl px-4 py-2.5 outline-none focus:border-primary transition-colors"></textarea>
                </div>
                <button type="submit" class="w-full bg-primary hover:bg-primary/80 text-white font-bold py-3 rounded-xl transition-colors shadow-lg shadow-primary/20">
                    إرسال الرسالة
                </button>
            </form>
        </div>
    </div>
</main>
