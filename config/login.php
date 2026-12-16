<div class="login-page-wrapper relative">
    <div class="text-center mb-8 animate-fade-in">
        <div class="text-4xl font-black tracking-tight text-slate-800 select-none">
            AlPin<span class="text-[var(--primary-color)]">CMS</span>
        </div>
        <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-2 bg-slate-200/50 inline-block px-2.5 py-1 rounded-md border border-slate-200/80">Панель управления</div>
    </div>
    
    
    <?php // КАРТОЧКА: Вход в систему; ?>
    <div id="login-box" class="bg-white p-8 md:p-10 rounded-[2.5rem] shadow-[0_10px_40px_rgb(0,0,0,0.02)] border border-slate-100 animate-fade-in">
        <h2 class="text-2xl font-bold text-slate-800 mb-2">Вход в систему</h2>
        <p class="text-slate-500 text-sm mb-6">Введите доступы для конфигурации.</p>
        
        <?php if (!empty($error)): ?>
            <div class="p-4 mb-4 text-sm text-rose-800 bg-rose-50 border border-rose-100 rounded-xl"><?php echo e($error); ?></div>
        <?php endif; ?>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'timeout'): ?>
            <div class="p-4 mb-4 text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-xl">Сессия завершена из-за неактивности. Войдите снова, чтобы продолжить.</div>
        <?php endif; ?>

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'security_failed'): ?>
            <div class="p-4 mb-4 text-sm text-rose-800 bg-rose-50 border border-rose-100 rounded-xl">Неверный текущий пароль. Сессия завершена из соображений безопасности. Войдите снова.</div>
        <?php endif; ?>
            
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'updated'): ?>
            <div class="p-4 mb-4 text-sm text-emerald-800 bg-emerald-50 border border-emerald-100 rounded-xl">Доступы успешно изменены! Войдите, используя новые учетные данные.</div>
        <?php endif; ?>

        <form method="POST" action="index.php" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Имя пользователя</label>
                <input type="text" name="admin_login" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Пароль</label>
                <input type="password" name="admin_password" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
            </div>
            <button type="submit" name="login_submit" class="w-full bg-[var(--primary-color)] text-white font-bold py-3 rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer shadow-md shadow-[var(--primary-color)]/10">Войти</button>
        </form>
    </div>
    
</div>
