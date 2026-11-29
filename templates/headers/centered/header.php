<?php
$mainMenuId = getMainMenuId();
$menuItems = $mainMenuId ? getMenuItems($mainMenuId) : [];

$mainMenuHTML = renderMainMenu($menuItems);
$burgerMenuHTML = renderMobileMenu($menuItems);

$breakpoint = getBurgerBreakpoint();
$burgerEnabled = isBurgerEnabled();

// Свёрнутое меню выводим только когда есть чем его открыть. При выключенном
// бургере строка меню остаётся видимой на всех ширинах.
$menuRowClass = $burgerEnabled ? 'hidden ' . $breakpoint . ':block' : 'block';

$hasContacts = !empty($phone) || !empty($email);
?>
<header class="<?php echo $headerFixed ? 'sticky top-0 z-50 ' : ''; ?>bg-white/90 backdrop-blur-xl border-b border-slate-100 shadow-sm">
    <!-- Верхняя строка: контакты справа -->
    <?php if ($hasContacts): ?>
    <div class="container mx-auto px-6">
        <div class="flex items-center justify-end h-10 border-b border-slate-100/50">
            <div class="flex items-center gap-4 text-sm">
                <?php if (!empty($phone)): ?>
                    <a href="tel:<?php echo e(preg_replace('/[^0-9+]/', '', $phone)); ?>" class="text-slate-600 hover:text-[var(--primary-color)] transition-colors">
                        <?php echo formatPhone($phone); ?>
                    </a>
                <?php endif; ?>
                <?php if (!empty($phone) && !empty($email)): ?>
                    <span class="text-slate-300">|</span>
                <?php endif; ?>
                <?php if (!empty($email)): ?>
                    <a href="mailto:<?php echo e($email); ?>" class="text-slate-600 hover:text-[var(--primary-color)] transition-colors">
                        <?php echo e($email); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Основная строка -->
    <div class="container mx-auto px-6">
        <div class="flex items-center h-16 relative">
            <!-- Логотип по центру -->
            <a href="/" class="absolute left-1/2 -translate-x-1/2 flex items-center gap-3 group">
                <?php if (!empty($site_logo)): ?>
                    <img src="<?php echo e(mediaImageSrc($site_logo)); ?>" alt="<?php echo e($siteNamePlain); ?>" class="h-10 w-auto">
                <?php else: ?>
                    <span class="text-2xl font-black tracking-tight text-slate-800"><?php echo $site_name; ?></span>
                <?php endif; ?>
            </a>

            <!-- Область действий плагинов в шапке (поиск, корзина, язык) -->
            <?php do_action('render_header_actions'); ?>

            <!-- Переключатель темы и бургер (справа) -->
            <div class="ml-auto flex items-center gap-2">
                <?php if (!empty($settings['theme_toggle_enabled'])): ?>
                <button type="button" id="js-theme-toggle"
                        class="w-10 h-10 border border-slate-200 rounded-xl flex items-center justify-center text-slate-500 hover:bg-slate-100 transition-all cursor-pointer flex-shrink-0"
                        title="Переключить тему" aria-pressed="false">
                    <span id="js-theme-icon" class="icon-moon text-lg"></span>
                </button>
                <?php endif; ?>

                <?php if ($burgerEnabled): ?>
                <div class="<?php echo e($breakpoint); ?>:hidden">
                    <button onclick="toggleMobileMenu()" class="w-10 h-10 bg-slate-50 rounded-xl flex items-center justify-center text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer">
                        <span id="burger-icon" class="icon-menu text-xl"></span>
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Меню под логотипом -->
    <div class="<?php echo e($menuRowClass); ?>">
        <div class="container mx-auto px-6">
            <nav class="flex flex-wrap items-center justify-center gap-x-8 gap-y-2 min-h-12 py-2">
                <?php echo $mainMenuHTML; ?>
            </nav>
        </div>
    </div>

    <!-- Мобильное меню -->
    <?php if ($burgerEnabled): ?>
        <div class="<?php echo e($breakpoint); ?>:hidden">
            <div id="mobile-menu" class="hidden fixed inset-0 top-[calc(80px+1px)] h-[calc(100vh-80px)] w-screen z-50 flex-col">
                <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity cursor-pointer" onclick="toggleMobileMenu()"></div>
                <div class="relative z-10 bg-white border-b border-slate-100 shadow-xl py-4 px-6 flex flex-col max-h-[80vh] overflow-y-auto w-full animate-fade-in space-y-2">
                    
                    <?php echo $burgerMenuHTML; ?>

                    <?php do_action('render_header_mobile_menu'); ?>

                    <?php if ($hasContacts): ?>
                    <div class="mt-2 pt-4 border-t border-slate-100 flex flex-col gap-2">
                        <?php if (!empty($phone)): ?>
                            <a href="tel:<?php echo e(preg_replace('/[^0-9+]/', '', $phone)); ?>" class="flex items-center gap-3 text-slate-800 font-bold">
                                <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center text-[var(--primary-color)]">
                                    <span class="icon-phone text-sm"></span>
                                </div>
                                <?php echo formatPhone($phone); ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($email)): ?>
                            <a href="mailto:<?php echo e($email); ?>" class="flex items-center gap-3 text-slate-600 hover:text-[var(--primary-color)] transition-colors">
                                <div class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center text-[var(--primary-color)]">
                                    <span class="icon-mail text-sm"></span>
                                </div>
                                <?php echo e($email); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php do_action('render_header_end'); ?>
</header>