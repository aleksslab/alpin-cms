<?php
require_once 'config.php';
require_once 'core/functions.php';
require_once 'core/admin_auth.php';

// =========================================================================
// SESSION PING (heartbeat таймера сессии)
// =========================================================================
// Обслуживается до синхронизации плагинов и виртуальных кронов: это дешёвый
// запрос, который лишь продлевает сессию и возвращает остаток времени.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === 'session_ping') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');

    if (empty($_SESSION['admin_auth'])) {
        http_response_code(401);
        echo json_encode(['ok' => false]);
        exit;
    }

    $bfDataPing = getLoginAttemptsData();
    checkAdminSessionTimeout($bfDataPing);

    echo json_encode([
        'ok'        => true,
        'remaining' => getAdminSessionRemaining($bfDataPing),
        'lifetime'  => getAdminSessionTimeoutSeconds($bfDataPing),
        'warn'      => getAdminSessionWarnSeconds($bfDataPing),
    ]);
    exit;
}

// Синхронизируем манифесты плагинов с JSON (подхватываем изменения из plugin.json)
if (function_exists('syncPluginsData')) {
    syncPluginsData();
}

// Загружаем активные плагины
if (function_exists('loadActivePlugins')) {
    loadActivePlugins();
}

$error = '';
$generatedHash = '';
$generatedLogin = '';
$successMessage = '';

// =========================================================================
// ЗОНА А: ОТКРЫТЫЕ СЛУЖЕБНЫЕ ДЕЙСТВИЯ (ДОСТУПНЫ ДО АВТОРИЗАЦИИ)
// =========================================================================

// 1. ОБРАБОТКА ВЫХОДА ИЗ ПАНЕЛИ
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    if (isset($_SESSION['admin_auth'])) { 
        require_once 'core/admin_controller.php';
        logAction('auth_logout', 'Выход из админки', 'INFO');
        $_SESSION['admin_auth'] = false; 
    }
    header('Location: index.php');
    exit;
}

// 2. ОБРАБОТКА ВХОДА (ИНТЕЛЛЕКТУАЛЬНАЯ ЗАЩИТА ANTI-BRUTE FORCE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    $login    = trim($_POST['admin_login'] ?? '');
    $password = $_POST['admin_password'] ?? '';
    $userIp   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    // Функция сама знает путь к файлу логов
    $bfData = getLoginAttemptsData();
    
    // Компактный и плоский сценарий вызова
    if (checkIpBlockStatus($userIp, $bfData) && verifyAdminCredentials($login, $password)) {
        $_SESSION['admin_login'] = preg_replace('/[\r\n\t]+/', '', $login);
        handleSuccessfulLogin($userIp, $bfData);
    } else {
        handleFailedLogin($userIp, $bfData);
        $error = admin_error(); // Забираем текст ошибки из центрального реестра
    }
}

// 3. ОБРАБОТКА ГЕНЕРАЦИИ КЛЮЧА НА ЛЕТУ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_submit'])) {    
    // Эндпоинт работает ТОЛЬКО пока нет credentials.json
    if (file_exists(CMS_CREDS_FILE)) {
        header('HTTP/1.1 403 Forbidden');
        exit('Доступ запрещён: система уже настроена.');
    }
    
    $newPassword = $_POST['new_password'] ?? '';
    $newLogin = preg_replace('/[\r\n\t]+/', '', trim((string)($_POST['new_login'] ?? 'admin')));
    if ($newLogin === '') {
        $newLogin = 'admin';
    }
    if (!empty($newPassword)) {
        $generatedHash = handleLiveHashGeneration($newPassword, $newLogin);
        if ($generatedHash === '') {
            $error = admin_error();
        } else {
            $generatedLogin = $newLogin;
        }
    }
}

// =========================================================================
// КРИТИЧЕСКИЙ БАРЬЕР АВТОРИЗАЦИИ
// =========================================================================
$isAuth = !empty($_SESSION['admin_auth']);

if (!$isAuth) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['login_submit']) && !isset($_POST['generate_submit'])) {
        header('HTTP/1.1 403 Forbidden');
        exit('Доступ запрещен: требуется авторизация.');
    }
}

// =========================================================================
// ЗОНА Б: ЗАЩИЩЕННЫЕ ДЕЙСТВИЯ (СЮДА ПОПАДАЕТ ТОЛЬКО АВТОРИЗОВАННЫЙ АДМИН)
// =========================================================================
if ($isAuth) {
    
    // --- ЗАЩИТА ОТ CSRF-АТАК ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('HTTP/1.1 403 Forbidden');
            exit('Критическая ошибка безопасности: CSRF-токен невалиден или устарел. Обновите страницу.');
        }
    }
    
    // --- КОНТРОЛЬ НЕАКТИВНОСТИ СЕССИИ (Idle Timeout) ---
    $bfData = getLoginAttemptsData();
    checkAdminSessionTimeout($bfData);
    $sessionLifetime = getAdminSessionTimeoutSeconds($bfData);

    // После ручного обновления ядра кеш «Обновлений» хранит старую версию —
    // синхронизируем её до отрисовки вкладки и виджета дашборда.
    if (function_exists('normalize_updates_cache_core')) {
        normalize_updates_cache_core();
    }

    require_once 'core/admin_controller.php';    
    
    // --- ВИРТУАЛЬНЫЕ КРОНЫ (БЭКАП И ПУБЛИКАЦИЯ) ---
    require_once __DIR__ . '/core/virtual_crons.php';
    run_virtual_crons();
    
    // =========================================================================
    // ДИСПЕТЧЕРИЗАЦИЯ И ХЕНДЛИНГ ПОСТ-ЗАПРОСОВ (ЯДРО АДМИНИСТРИРОВАНИЯ)
    // =========================================================================
    
    // --- ХУК ДЛЯ ПЛАГИНОВ (ДО ОБРАБОТКИ AJAX) ---
    do_action('admin_init');

    // --- ОБРАБОТКА GET/AJAX ЗАПРОСОВ ---
    require_once __DIR__ . '/core/admin_ajax.php';
    handle_admin_ajax_actions();

    // --- Единый барьер для ВСЕХ POST-запросов в системе (формы и AJAX) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // 1. ЖЕЛЕЗНАЯ ПРОВЕРКА CSRF ТОКЕНА ДЛЯ ЛЮБОГО POST-ДЕЙСТВИЯ
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('HTTP/1.1 403 Forbidden');
            exit('Ошибка безопасности: невалидный CSRF-токен сессии.');
        }

        // 2. ОБРАБОТКА POST-ЗАПРОСОВ (ФОРМЫ И AJAX)
        require_once __DIR__ . '/core/admin_actions.php';
        handle_admin_post_actions();
    }

    $currentTab = $_GET['tab'] ?? 'dashboard';
    $activeBrandIdx = intval($_GET['brand'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Конфигурация системы | <?php echo e(strip_tags(SITE_NAME)); ?></title>
    <link href="css/config.css?v=<?php echo filemtime('css/config.css'); ?>" rel="stylesheet" type="text/css"/>
    <link href="/fonts/lucide.css?v=<?php echo @filemtime(APP_ROOT . '/fonts/lucide.css'); ?>" rel="stylesheet" type="text/css"/>
    <script src="../js/tailwind.js?v=<?php echo @filemtime(APP_ROOT . '/js/tailwind.js'); ?>" type="text/javascript"></script>
    <script>
        // Свёрнутое меню включаем до первой отрисовки, иначе сайдбар «прыгает».
        (function () {
            try {
                if (localStorage.getItem('admin-sidebar-collapsed') === '1') {
                    document.documentElement.classList.add('admin-sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body class="bg-slate-50 min-h-screen text-slate-800">

    <?php if (!$isAuth): ?>
        <?php include 'login.php'; ?>
    <?php else: ?>
        <?php 
            // --- ФОРМИРОВАНИЕ ВКЛАДОК ---
            require_once __DIR__ . '/core/docs.php';
            require_once __DIR__ . '/core/admin_menu.php';
            $tabsData = get_admin_tabs();
            
            $modulesTabs = $tabsData['modules'];
            $systemTabs  = $tabsData['system'];
            $allTabs     = $tabsData['all'];

            // Валидация текущей вкладки
            $allowedModules = array_column($allTabs, 'id');
            if (!in_array($currentTab, $allowedModules)) {
                $currentTab = 'dashboard';
            }
        ?>

        <!-- ГЛОБАЛЬНЫЙ ХЕДЕР АДМИНКИ -->
        <header class="w-full bg-white border-b border-slate-100 shadow-sm sticky top-0 z-50 h-20 flex items-center justify-between px-6">
            <div class="flex items-center gap-4">
                <!-- МОБИЛЬНАЯ КНОПКА БУРГЕРА -->
                <button type="button" id="js-burger-trigger" class="md:hidden w-12 h-12 border border-slate-200 rounded-xl flex items-center justify-center text-slate-500 cursor-pointer bg-slate-50 hover:bg-slate-100 transition-all" title="Открыть меню">
                    <span class="icon-menu text-xl" id="js-burger-icon"></span>
                </button>
                <div class="flex items-center gap-3">
                    <span class="text-lg font-black tracking-tight text-slate-800">AlPin<span class="text-[var(--primary-color)]">CMS</span></span>
                    <span class="hidden sm:inline-block text-xs font-bold px-2.5 py-1 bg-emerald-50 text-[var(--primary-color)] rounded-full border border-emerald-100">CMS Mode</span>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <!-- Поиск по админке (Ctrl+K) -->
                <button type="button" id="js-admin-search-trigger" class="h-10 px-3 border border-slate-200 rounded-xl flex items-center gap-2 text-slate-500 bg-white hover:bg-slate-50 transition-all cursor-pointer" title="Поиск по админке (Ctrl+K)" aria-label="Поиск по админке">
                    <span class="icon-search text-lg"></span>
                    <span class="hidden lg:inline text-sm font-bold">Поиск</span>
                    <span class="hidden lg:inline text-[10px] font-bold text-slate-400 bg-slate-50 border border-slate-200 rounded-md px-1.5 py-0.5">Ctrl K</span>
                </button>
                <!-- Уведомление об обновлениях (хук для плагинов) -->
                <?php do_action('admin_header_notifications'); ?>
                <!-- Переключатель темы -->
                <button type="button" id="js-theme-toggle" class="w-10 h-10 border border-slate-200 rounded-xl flex items-center justify-center text-slate-500 hover:bg-slate-100 transition-all cursor-pointer" title="Переключить тему">
                    <span id="js-theme-icon" class="icon-moon text-lg"></span>
                </button>

                <!-- Выход -->
                <a href="index.php?action=logout" class="text-sm font-bold text-slate-500 hover:text-rose-600 transition-colors flex items-center gap-2">
                    Выйти <span class="icon-log-out text-base"></span>
                </a>
            </div>
        </header>

        <!-- ПОИСК ПО АДМИНКЕ (Ctrl+K) -->
        <div id="js-admin-search" class="fixed inset-0 z-[60] hidden items-start justify-center bg-slate-900/50 px-4 pt-[10vh]" role="dialog" aria-modal="true" aria-labelledby="js-admin-search-title">
            <div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl overflow-hidden">
                <h2 id="js-admin-search-title" class="sr-only">Поиск по админке</h2>
                <div class="flex items-center gap-3 px-5 border-b border-slate-100">
                    <span class="icon-search text-slate-400 text-lg"></span>
                    <input type="text" id="js-admin-search-input" class="flex-1 h-14 bg-transparent text-slate-800 placeholder-slate-400 outline-none text-base" placeholder="Страница, настройка или действие…" autocomplete="off" spellcheck="false" aria-label="Поиск по страницам, настройкам и действиям">
                    <kbd class="hidden sm:inline-block text-[10px] font-bold text-slate-400 bg-slate-50 border border-slate-200 rounded-md px-1.5 py-0.5">Esc</kbd>
                </div>
                <div id="js-admin-search-results" class="max-h-[60vh] overflow-y-auto p-2"></div>
                <div class="px-5 py-3 border-t border-slate-100 text-[11px] text-slate-400 flex items-center gap-4">
                    <span><span class="font-bold">↑</span> <span class="font-bold">↓</span> — выбор</span>
                    <span><span class="font-bold">Enter</span> — открыть</span>
                </div>
            </div>
        </div>

        <?php echo renderSessionNotice($sessionLifetime); ?>

        <!-- МОБИЛЬНЫЙ ТЕМНЫЙ ФОН ПРИ ОТКРЫТИИ МЕНЮ -->
        <div id="js-sidebar-backdrop" class="sidebar-backdrop-overlay"></div>

        <!-- ОСНОВНОЙ ДВУХКОЛОНОЧНЫЙ КАРКАС -->
        <div class="flex flex-row min-h-[calc(100vh-80px)] relative">
            
            <!-- ЛЕВЫЙ САЙДБАР (ПАНЕЛЬ НАВИГАЦИИ С ПОДДЕРЖКОЙ СВОРАЧИВАНИЯ) -->
            <aside id="js-admin-sidebar" class="admin-sidebar-panel">

                <!-- СВОРАЧИВАНИЕ МЕНЮ (ДЕСКТОП) -->
                <button type="button" id="js-sidebar-collapse" class="sidebar-collapse-btn"
                        title="Свернуть меню" aria-label="Свернуть меню"
                        aria-controls="js-admin-sidebar" aria-expanded="true">
                    <span class="icon-panel-left-close" id="js-sidebar-collapse-icon"></span>
                </button>

                <!-- БЛОК 1: МОДУЛИ САЙТА -->
                <?php 
                $isModulesActive = false;
                foreach ($modulesTabs as $t) { if ($currentTab === $t['id']) { $isModulesActive = true; break; } }
                ?>
                <div class="sidebar-menu-group <?php echo $isModulesActive ? 'is-active-group' : ''; ?>">
                    <div class="sidebar-group-title js-group-trigger">
                        <span>Контент и дизайн</span>
                        <span class="icon-chevron-down sidebar-group-chevron"></span>
                    </div>
                    <div class="sidebar-group-content">
                        <?php foreach ($modulesTabs as $tabItem): ?>
                            <?php 
                            $isActive = ($currentTab === $tabItem['id']);
                            $activeClass = $isActive ? 'active' : ''; 
                            $tabDocsId = get_admin_tab_plugin_id($tabItem['id']);
                            $tabHasDocs = docs_plugin_readme_path($tabDocsId) !== null;
                            ?>
                            <div class="sidebar-tab-row">
                                <a href="index.php?tab=<?php echo urlencode($tabItem['id']); ?>" class="sidebar-menu-link <?php echo $activeClass; ?> flex items-center justify-between w-full">
                                    <div class="flex items-center gap-3">
                                        <span class="<?php echo e(is_string($tabItem['icon'] ?? null) ? $tabItem['icon'] : ''); ?> text-base"></span>
                                        <span><?php echo e($tabItem['title']); ?></span>
                                    </div>
                                    <!-- Если модуль отключен, выводим иконку скрытия справа -->
                                    <?php if (!$tabItem['visible']): ?>
                                        <span class="icon-eye-off text-xs text-slate-400/80 ml-auto" title="Модуль скрыт на сайте"></span>
                                    <?php endif; ?>
                                </a>
                                <?php if ($tabHasDocs): ?>
                                    <a href="index.php?tab=docs&amp;doc=<?php echo urlencode('plugin:' . $tabDocsId); ?>"
                                       class="sidebar-tab-help" title="Справка по плагину" aria-label="Справка по плагину">
                                        <span class="icon-book-open text-xs"></span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- РАЗДЕЛИТЕЛЬ -->
                <div class="border-t border-slate-100 my-4"></div>

                <!-- БЛОК 2: СИСТЕМА -->
                <?php 
                // Проверяем, есть ли активный пункт во второй группе
                $isSystemActive = false;
                foreach ($systemTabs as $t) { if ($currentTab === $t['id']) { $isSystemActive = true; break; } }
                ?>
                <div class="sidebar-menu-group <?php echo $isSystemActive ? 'is-active-group' : ''; ?>">
                    <div class="sidebar-group-title js-group-trigger">
                        <span>Система</span>
                        <span class="icon-chevron-down sidebar-group-chevron"></span>
                    </div>
                    <div class="sidebar-group-content">
                        <?php foreach ($systemTabs as $tabItem): ?>
                            <?php 
                            $isActive = ($currentTab === $tabItem['id']);
                            $activeClass = $isActive ? 'active' : '';
                            $tabHasDocs = docs_plugin_readme_path($tabItem['id']) !== null;
                            ?>
                            <div class="sidebar-tab-row">
                                <a href="index.php?tab=<?php echo urlencode($tabItem['id']); ?>" class="sidebar-menu-link <?php echo $activeClass; ?>">
                                    <span class="<?php echo e(is_string($tabItem['icon'] ?? null) ? $tabItem['icon'] : ''); ?> text-base"></span>
                                    <span><?php echo e($tabItem['title']); ?></span>
                                </a>
                                <?php if ($tabHasDocs): ?>
                                    <a href="index.php?tab=docs&amp;doc=<?php echo urlencode('plugin:' . $tabDocsId); ?>"
                                       class="sidebar-tab-help" title="Справка по плагину" aria-label="Справка по плагину">
                                        <span class="icon-book-open text-xs"></span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            </aside>

            <!-- ПРАВАЯ РАБОЧАЯ ОБЛАСТЬ КОНТЕНТА -->
            <main class="flex-1 p-6 md:p-10 max-w-full overflow-hidden">
                <div class="bg-white p-6 md:p-10 rounded-[2.5rem] shadow-[0_10px_40px_rgb(0,0,0,0.01)] border border-slate-100 min-h-[450px]">
                    
                    <?php echo renderFlash(); ?>

                    <?php 
                    // 1. Ищем в стандартных модулях админки
                    $adminModuleFile = __DIR__ . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . "{$currentTab}.php";
                    $adminModuleExists = file_exists($adminModuleFile);
                    
                    // 2. Если нет в модулях — ищем в плагинах
                    $pluginPageFile = null;
                    if (!$adminModuleExists) {
                        $pluginPageFile = PLUGINS_DIR . DIRECTORY_SEPARATOR . $currentTab . DIRECTORY_SEPARATOR . 'admin-page.php';

                        // Дополнительная вкладка плагина: у неё свой файл,
                        // зарегистрированный через add_admin_tab().
                        if (!file_exists($pluginPageFile) && function_exists('get_admin_tab_page')) {
                            $pluginPageFile = get_admin_tab_page($currentTab);
                        }
                    }
                    
                    $isSystemTab = in_array($currentTab, ['sections', 'config_vars', 'security']);
                    ?>

                    <?php if ($adminModuleExists || $pluginPageFile || $isSystemTab): ?>
                        <?php 
                        if ($adminModuleExists) { 
                            include $adminModuleFile; 
                        } elseif ($pluginPageFile && file_exists($pluginPageFile)) {
                            include $pluginPageFile;
                        }
                        ?>
                    <?php else: ?>
                        <div class="text-center py-16 max-w-md mx-auto space-y-6 animate-fade-in">
                            <div class="w-16 h-16 bg-slate-50 border border-slate-100 rounded-2xl flex items-center justify-center mx-auto text-slate-400">
                                <span class="icon-x text-2xl"></span>
                            </div>
                            <div class="space-y-2">
                                <h3 class="text-xl font-bold text-slate-800">Визуальные настройки отсутствуют</h3>
                                <p class="text-sm text-slate-400 leading-relaxed">
                                    Для секции <span class="font-mono bg-slate-50 px-1.5 py-0.5 rounded border border-slate-100 text-slate-600"><?php echo e($currentTab); ?></span> не предусмотрена форма управления в админке. 
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </main>

        </div>
    <?php endif; ?>

    <!-- ПОДКЛЮЧЕНИЕ ЕДИНОГО СКРИПТА АДМИНКИ -->
    <script src="js/main.js?v=<?php echo filemtime('js/main.js'); ?>" type="text/javascript"></script>
</body>
</html>
