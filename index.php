<?php
require_once 'config/core/functions.php';
require_once 'config/config.php';

// Мастер обновления ядра заменяет файлы: на это время фронт отдаёт 503,
// чтобы не выполнить полуобновлённый код. Админка и крон-эндпоинт живы.
if (function_exists('isCoreUpdateInProgress') && isCoreUpdateInProgress()) {
    http_response_code(503);
    header('Retry-After: 30');
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Обновление системы</title></head>'
        . '<body style="font-family:system-ui,sans-serif;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;background:#f8fafc;color:#334155">'
        . '<div style="text-align:center;padding:24px">'
        . '<h1 style="font-size:20px;margin:0 0 8px">Идёт обновление системы</h1>'
        . '<p style="margin:0;color:#64748b">Сайт вернётся через минуту.</p>'
        . '</div></body></html>';
    exit;
}

// Загружаем активные плагины
if (function_exists('loadActivePlugins')) {
    loadActivePlugins();
}

// Точка внедрения для плагинов (например, Технические работы)
do_action('index_start');

// --- РОУТИНГ: Определяем запрошенную страницу ---
$routeData = resolve_route();

$page        = $routeData['page'];
$template    = $routeData['template'];
$isPreview   = $routeData['isPreview'];
$isNewPage   = $routeData['isNewPage'];
$slug        = $routeData['slug'];
$usedModules = $routeData['usedModules'];
$cacheAllowed = $routeData['cacheAllowed'] ?? false;
$is404       = $routeData['is404'] ?? false;

// --- Получаем настройки для хедера и футера ---
$settings = function_exists('getSettingsData') ? getSettingsData() : [];
$site_name = $settings['name'] ?? SITE_NAME;
$siteNamePlain = getPlainText($site_name);
$site_slogan = $settings['slogan'] ?? '';
$site_logo = $settings['logo'] ?? SITE_LOGO;
$site_favicon = $settings['favicon'] ?? SITE_FAVICON;
$phone = $settings['phone'] ?? SITE_PHONE;
$email = $settings['email'] ?? SITE_EMAIL;
$address = $settings['address'] ?? SITE_ADDRESS;
$copyrightText = !empty($settings['footer_copyright']) ? trim($settings['footer_copyright']) : 'Все права защищены.';
$customCss = $settings['custom_css'] ?? SITE_CUSTOM_CSS;
$customJs = $settings['custom_js'] ?? SITE_CUSTOM_JS;

// Пользовательский CSS отдаём отдельным файлом: инлайновый <style> браузер
// не кеширует. Если файл записать нельзя — работает прежний инлайн.
$customCssUrl = syncCustomCssFile();
$customCss = $customCssUrl === '' ? (string)$customCss : '';

// Значения вставляются в <style>/<script> как есть. Закрывающий тег внутри
// кода закрыл бы блок раньше времени и открыл HTML-инъекцию, поэтому
// экранируем его (в CSS/JS обратный слэш перед «/» допустим).
$customCss = is_string($customCss) ? str_ireplace('</style', '<\/style', $customCss) : '';
$customJs  = is_string($customJs) ? str_ireplace('</script', '<\/script', $customJs) : '';

// --- 404: страницы в CMS нет — отдаём templates/404.php ---
// Роутер уже выставил код ответа 404 и noindex. Порядок фолбэков:
// страница "404" из CMS (рендерится ниже обычным путём) → templates/404.php
// → минимальная заглушка без зависимостей от кеша и модулей.
if ($is404 && empty($page)) {
    // 404 можно переопределить в data/overrides/templates/404.php.
    $notFoundTemplate = override_path('templates/404.php');

    if ($notFoundTemplate !== '' && file_exists($notFoundTemplate)) {
        include $notFoundTemplate;
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex, follow">'
        . '<title>Страница не найдена — ' . e($siteNamePlain) . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
        . 'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;'
        . 'background:#f8fafc;color:#334155;text-align:center;padding:24px}'
        . 'h1{font-size:32px;margin:0 0 12px;color:#0f172a}p{margin:0 0 24px}'
        . 'a{color:#10b981;font-weight:600;text-decoration:none}a:hover{text-decoration:underline}</style>'
        . '</head><body><div><h1>404</h1><p>Страница не найдена.</p>'
        . '<a href="/">Вернуться на главную</a></div></body></html>';
    exit;
}

// ===== КЕШИРОВАНИЕ СТРАНИЦ =====
$cacheEnabled = $settings['cache_enabled'] ?? false;
$cacheTTL = $settings['cache_ttl'] ?? 86400;
$cacheDir = APP_ROOT . '/cache/pages/';
$cacheFile = $cacheDir . ($slug ?: 'home') . '.html';

// CSRF-токен у каждого посетителя свой. В кеше он хранится заглушкой,
// а при выдаче подменяется на токен текущей сессии — иначе форма с
// закешированной страницы не проходит проверку.
$csrfPlaceholder = '__ALPIN_CSRF_TOKEN__';

// Проверяем кеш. В preview-режиме кеш ОТКЛЮЧАЕМ полностью.
// cacheAllowed = false — страница не опубликована (или это заглушка главной):
// старый кеш отдавать нельзя, иначе снятая с публикации страница продолжит жить.
if ($cacheEnabled && !$isPreview && $cacheAllowed && file_exists($cacheFile)) {
    $cacheAge = time() - filemtime($cacheFile);
    if ($cacheTTL === 0 || $cacheAge < $cacheTTL) {
        $cachedHtml = @file_get_contents($cacheFile);
        if ($cachedHtml !== false) {
            if (defined('DEBUG_SITE') && DEBUG_SITE) {
                header('X-Cache: HIT');
            }
            echo str_replace($csrfPlaceholder, $token, $cachedHtml);
            exit;
        }
    }
}

// Если кеша нет или он устарел — начинаем буферизацию
ob_start();

// Абсолютный адрес текущей страницы. База — OG_URL из настроек (заодно
// нормализует домен и схему), иначе реальный хост запроса.
$currentUrl = absoluteUrl((string)($page['slug'] ?? $slug));

// canonical для 404 и preview не выводим: такие адреса не для индексации
$canonicalUrl = ($is404 || $isPreview) ? '' : $currentUrl;

// Мета-данные страницы с приоритетом на глобальные настройки
$pageTitle = !empty(SITE_META_TITLE) ? SITE_META_TITLE : ($page['title'] ?? 'Название компании');
// Применяем фильтры плагинов к заголовку
$pageTitle = apply_filters('page_title', $pageTitle, $page);
$pageDesc = !empty(SITE_META_DESCRIPTION) ? SITE_META_DESCRIPTION : ($page['meta']['description'] ?? '');
$pageKeywords = !empty(SITE_META_KEYWORDS) ? SITE_META_KEYWORDS : ($page['meta']['keywords'] ?? '');

// 404: служебный заголовок важнее глобального SEO-шаблона, иначе страница
// «не найдена» уходила бы в выдачу с title и описанием главной.
if ($is404) {
    $pageTitle = $page['title'] ?? 'Страница не найдена';
    $pageDesc = $page['meta']['description'] ?? '';
    $pageKeywords = '';
}

// OG данные с приоритетом на глобальные настройки
$ogTitle = !empty(OG_TITLE) ? OG_TITLE : $pageTitle;
$ogDesc = !empty(OG_DESCRIPTION) ? OG_DESCRIPTION : $pageDesc;
// Соцсети принимают только абсолютный адрес картинки
$ogImage = !empty(OG_IMAGE) ? OG_IMAGE : $site_logo;
$ogImage = $ogImage !== '' ? absoluteUrl($ogImage) : '';
// og:url — адрес конкретной страницы, а не корень сайта
$ogUrl = $is404 ? absoluteUrl() : $currentUrl;

// Twitter данные
$twitterTitle = !empty(TWITTER_TITLE) ? TWITTER_TITLE : $ogTitle;
$twitterDesc = !empty(TWITTER_DESCRIPTION) ? TWITTER_DESCRIPTION : $ogDesc;
$twitterImage = !empty(TWITTER_IMAGE) ? absoluteUrl(TWITTER_IMAGE) : $ogImage;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <?php do_action('render_head_start'); ?>
    
    <!-- Основные SEO -->
    <title><?php echo e($pageTitle); ?></title>
    <meta name="description" content="<?php echo e($pageDesc); ?>">
    <?php if ($isPreview): ?>
        <meta name="robots" content="noindex, nofollow">
    <?php elseif ($is404 || (!empty($page) && isPageNoindex($page))): ?>
        <meta name="robots" content="noindex, follow">
    <?php endif; ?>
    <?php if ($canonicalUrl !== ''): ?>
        <link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
    <?php endif; ?>
    <?php if (!empty($pageKeywords)): ?>
        <meta name="keywords" content="<?php echo e($pageKeywords); ?>">
    <?php endif; ?>
    
    <meta property="og:url" content="<?php echo e($ogUrl); ?>" />
    <meta property="og:title" content="<?php echo e($ogTitle); ?>">
    <meta property="og:description" content="<?php echo e($ogDesc); ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?php echo e($siteNamePlain); ?>">
    <meta property="og:locale" content="ru_RU">
    <?php if (!empty($ogImage)): ?>
        <meta property="og:image" content="<?php echo e($ogImage); ?>">
    <?php endif; ?>
    
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($twitterTitle); ?>">
    <meta name="twitter:description" content="<?php echo e($twitterDesc); ?>">
    <?php if (!empty($twitterImage)): ?>
        <meta name="twitter:image" content="<?php echo e($twitterImage); ?>">
    <?php endif; ?>

    <?php
        // JSON-LD: Organization и WebSite. BreadcrumbList уже размечен
        // микроразметкой в renderBreadcrumbs() — второй формат не дублируем.
        if (!$is404 && !$isPreview) {
            echo renderJsonLd(buildOrganizationSchema());
            echo renderJsonLd(buildWebSiteSchema());
        }
    ?>
    
    <?php if (!empty($site_favicon)): ?>
        <link rel="icon" type="image/png" href="/<?php echo e($site_favicon); ?>">
        <link rel="icon" type="image/svg+xml" sizes="any" href="/<?php echo e($site_favicon); ?>">
        <link rel="apple-touch-icon" href="/<?php echo e($site_favicon); ?>">
    <?php else: ?>
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon.png">
        <link rel="icon" type="image/svg+xml" sizes="any" href="/favicon.svg">
        <link rel="apple-touch-icon" type="image/png" href="/apple-touch-icon.png">
        <link rel="icon" type="image/png" sizes="192x192" href="/favicon-192.png">    
        <link rel="icon" href="/favicon.ico">
    <?php endif; ?>
    
    <?php if (!empty($site_logo)): ?>
        <link rel="image_src" href="/<?php echo e($site_logo); ?>">
    <?php endif; ?>
    
    <link href="css/style.css?v=<?php echo @filemtime(APP_ROOT . '/css/style.css'); ?>" rel="stylesheet" type="text/css"/>
    <link href="css/theme.css?v=<?php echo @filemtime(APP_ROOT . '/css/theme.css'); ?>" rel="stylesheet" type="text/css"/>
    <link href="fonts/lucide.css?v=<?php echo @filemtime(APP_ROOT . '/fonts/lucide.css'); ?>" rel="stylesheet" type="text/css"/>
    <script src="js/tailwind.js?v=<?php echo @filemtime(APP_ROOT . '/js/tailwind.js'); ?>"></script>

    <?php
        // Палитры из настроек. Fallback — если theme.light/theme.dark нет.
        $themeLight = getThemePalette($settings, 'light');
    ?>
    <style>
        :root {
            --primary-color: <?php echo e($settings['theme']['primary_color'] ?? '#10B981'); ?>;
            --primary-dark: <?php echo e($settings['theme']['primary_dark'] ?? '#059669'); ?>;
            --bg-main: <?php echo e($themeLight['bg_main']); ?>;
            --bg-card: <?php echo e($themeLight['bg_card']); ?>;
            --bg-section: <?php echo e($themeLight['bg_section']); ?>;
            --text-main: <?php echo e($themeLight['text_main']); ?>;
            --text-muted: <?php echo e($themeLight['text_muted']); ?>;
            --border-color: <?php echo e($themeLight['border_color']); ?>;
        }
        <?php echo $customCss; ?>
    </style>    
    <?php if ($customCssUrl !== ''): ?>
        <link href="<?php echo e($customCssUrl); ?>" rel="stylesheet" type="text/css"/>
    <?php endif; ?>
    
    <?php  
        // В preview-режиме отключаем объединение ассетов,
        // чтобы не создавать временные cache/assets/{preview_id}.{css,js}
        if ($isPreview) {
            $settings['assets_combine'] = false;
        }
        
        $assets = getModuleAssets($usedModules, $settings, $page['id'] ?? 'home');
    ?>
    <?php foreach ($assets['css'] as $cssUrl): ?>
        <link rel="stylesheet" href="<?php echo $cssUrl; ?>">
    <?php endforeach; ?>

    <?php // Без JS класс js-reveal не раскроется — секции должны остаться видимыми ?>
    <noscript><style>.js-reveal, .js-reveal.is-visible { animation: none !important; opacity: 1 !important; transform: none !important; filter: none !important; clip-path: none !important; }</style></noscript>

    <?php do_action('render_head_end'); ?>

</head>
<body class="flex min-h-screen flex-col">
    <?php do_action('site_preview_banner', $isPreview); ?>
    
    <?php 
    // --- Рендерим страницу через шаблон (override — из data/overrides/) ---
    $templateId = $template['id'] ?? 'full-width';
    $templateFile = override_path('templates/' . $templateId . '.php');
    if ($templateFile !== '' && file_exists($templateFile)) {
        include $templateFile;
    } else {
        echo '<div style="padding: 2rem; text-align: center; color: red;">Шаблон ' . e($templateId) . ' не найден!</div>';
    }
    ?>

    <?php // BACK TO TOP ?>
    <button id="back-to-top" onclick="window.scrollTo({top:0, behavior:'smooth'})" class="fixed bottom-6 right-6 z-50 w-12 h-12 bg-[var(--primary-color)] text-white rounded-full shadow-lg hover:bg-[var(--primary-dark)] hover:-translate-y-1 transition-all hidden items-center justify-center group cursor-pointer">
        <span class="icon-chevron-up text-2xl group-hover:-translate-y-0.5 transition-transform"></span>
    </button>
    
    <?php // POLICY MODAL ?>
    <div id="policy-modal" class="fixed inset-0 z-[9999] hidden items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-2xl overflow-hidden shadow-2xl relative flex flex-col max-h-[90vh]">
            <div class="p-6 md:p-8 border-b border-slate-100 flex items-center justify-between">
                <h2 id="modal-title" class="text-xl md:text-2xl font-bold text-slate-800"></h2>
                <button onclick="closePolicy()" class="text-slate-400 hover:text-slate-600 w-10 h-10 flex items-center justify-center rounded-full hover:bg-slate-100 cursor-pointer">
                    <span class="icon-x text-xl"></span>
                </button>
            </div>
            <div id="modal-body" class="p-6 md:p-8 overflow-y-auto text-slate-600 space-y-4"></div>
            <div class="p-6 md:p-8 border-t border-slate-100 bg-slate-50 flex justify-end">
                <button onclick="closePolicy()" class="btn-primary py-3 px-8">Понятно</button>
            </div>
        </div>
    </div>
    
    <?php if (!empty($customJs)): ?>
        <script><?php echo $customJs; ?></script>
    <?php endif; ?>
    
    <script src="js/script.js?v=<?php echo @filemtime(APP_ROOT . '/js/script.js'); ?>" type="text/javascript"></script>
    <?php do_action('render_body_end'); ?>
    <?php foreach ($assets['js'] as $jsUrl): ?>
        <script src="<?php echo $jsUrl; ?>"></script>
    <?php endforeach; ?>
</body>
</html>

<?php
// ===== СОХРАНЯЕМ КЕШ =====
$html = ob_get_clean();

// В кеш пишем заглушку вместо CSRF-токена (подмена — при выдаче выше).
// В preview-режиме НЕ сохраняем в кеш.
if ($cacheEnabled && !$isPreview && $cacheAllowed) {
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }

    $cacheHtml = str_replace($token, $csrfPlaceholder, $html);

    // Пишем во временный файл и подменяем атомарно: читатель не увидит
    // недописанный HTML, а два параллельных запроса не переплетут вывод.
    $tmpCache = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmpCache, $cacheHtml, LOCK_EX) !== false) {
        if (!@rename($tmpCache, $cacheFile)) {
            @copy($tmpCache, $cacheFile);
            @unlink($tmpCache);
        }
    }
} elseif ($cacheEnabled && !$isPreview && !$is404 && file_exists($cacheFile)) {
    // Страница снята с публикации или удалена — старый кеш больше не нужен.
    @unlink($cacheFile);
}

echo $html;
?>