<?php
/**
 * Роутер (определение страницы)
 *
 * Отвечает за разбор URL, поиск страницы, preview-режим и автоматические
 * 301-редиректы по истории slug.
 * Возвращает массив с данными для рендеринга.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

/**
 * Определяет, какую страницу запросил пользователь.
 *
 * @return array [
 *   'page' => array|null,     // Данные страницы
 *   'template' => array|null, // Шаблон
 *   'isPreview' => bool,      // Режим предпросмотра
 *   'isNewPage' => bool,      // Найдена ли страница
 *   'is404' => bool,          // Запрошена несуществующая страница
 *   'slug' => string,         // Текущий slug
 *   'usedModules' => array,   // Используемые модули
 *   'cacheAllowed' => bool    // Можно ли отдавать и писать кеш страницы
 * ]
 */
function resolve_route(): array {
    // Получаем путь из URL (например, /about, /contacts)
    $requestUri = $_SERVER['REQUEST_URI'] ?? '/';

    // Убираем GET-параметры (всё после ?)
    if (strpos($requestUri, '?') !== false) {
        $requestUri = substr($requestUri, 0, strpos($requestUri, '?'));
    }

    // Убираем ведущий и trailing слеши
    $slug = trim($requestUri, '/');

    $isNewPage = false;
    $isPreview = false;
    $is404 = false;
    $usedModules = [];
    $template = null;
    $page = null;
    $cacheAllowed = false;

    // --- PREVIEW MODE ---
    // Включается только активным плагином preview (фильтр preview_enabled).
    $previewToken = trim($_GET['preview'] ?? '');

    if (isPreviewEnabled() && $previewToken !== '' && preg_match('/^[a-f0-9]{32}$/i', $previewToken)) {
        // 1. Временный preview (из конструктора)
        $previewData = loadPreviewById($previewToken);

        // 2. Fallback: постоянный preview-токен страницы
        if (!$previewData) {
            $previewData = loadPageByPreviewToken($previewToken);
        }

        if ($previewData) {
            // Проверка slug: если он не совпадает с актуальным — 301 на правильный
            $actualSlug = $previewData['slug'] ?? '';
            if ($slug !== $actualSlug) {
                $redirectUrl = ($actualSlug !== '' ? '/' . $actualSlug : '/')
                             . '?preview=' . urlencode($previewToken);
                header('Location: ' . $redirectUrl, true, 301);
                exit;
            }

            $page = $previewData;
            $isPreview = true;
            $isNewPage = true;
            $template = loadTemplate($page['template'] ?? 'full-width');
            $usedModules = getUsedModules($page);

            header('X-Robots-Tag: noindex, nofollow, noarchive');
        }
    }

    // --- ХУК ПЕРЕД МАРШРУТИЗАЦИЕЙ ---
    // Плагин может перехватить запрос раньше кастомных маршрутов и страниц:
    // редиректы, закрытые разделы и т. п. Контракт: обработчик не выводит
    // ничего до решения, а если забирает запрос — отправляет заголовки сам
    // и завершает выполнение через exit. Обработчики вызываются по приоритету;
    // после exit остальные не выполняются.
    do_action('site_before_route', $slug, $isPreview);

    // --- КАСТОМНЫЕ МАРШРУТЫ ПЛАГИНОВ ---
    // add_route() регистрирует обработчик, dispatch_custom_route() вызывает его.
    // По контракту из PLUGINS.md callback сам завершает запрос (exit).
    if (!$isPreview && $slug !== '' && dispatch_custom_route($slug)) {
        exit;
    }

    // --- ОБЫЧНЫЙ РОУТИНГ ---
    if (!$isPreview) {
        $page = loadPage($slug);

        $isPublished = $page && ($page['status'] ?? '') === 'published';

        // loadPage('') идёт через loadPageById() и не проверяет unpublish_at,
        // поэтому для главной проверяем дату снятия с публикации здесь.
        if ($isPublished && $slug === '' && !empty($page['unpublish_at'])
            && (int)$page['unpublish_at'] <= time()) {
            $isPublished = false;
        }

        if ($isPublished) {
            // Проверка: страница найдена по старому slug?
            $actualSlug = $page['slug'] ?? $page['id'] ?? '';

            // Если запрошенный slug непустой и не совпадает с актуальным —
            // значит, нашли через slug_history. Редирект на актуальный.
            if ($slug !== '' && $slug !== $actualSlug) {
                header('Location: /' . $actualSlug, true, 301);
                exit;
            }

            $isNewPage = true;
            $cacheAllowed = true;
            $template = loadTemplate($page['template'] ?? 'full-width');
            $usedModules = getUsedModules($page);
        }
    }

    // --- СТРАНИЦА НЕ НАЙДЕНА: НАСТОЯЩИЙ 404 ---
    // Редирект на главную подменял бы код ответа на 200: поисковики
    // склеивали с главной любой мусорный URL, а битые ссылки не были видны
    // ни в логах, ни в панели вебмастера. Отдаём 404 и не кешируем ответ.
    if (!$isNewPage) {
        if ($slug !== '') {
            http_response_code(404);
            header('X-Robots-Tag: noindex, follow');

            // Гибрид: страница из «Настройки сайта → SEO → Страница 404»,
            // затем шаблон templates/404.php, затем минимальная заглушка
            // в index.php. Статус не проверяем: страницу выбирает
            // администратор явно, а isPageNoindex() исключает её из sitemap
            // и поискового индекса.
            $page404Id = (string)(getSettingsData()['page_404_id'] ?? '');
            $notFoundPage = $page404Id !== '' ? loadPageById($page404Id) : null;
            if ($notFoundPage) {
                $page = applyPageDefaults($notFoundPage);
                $template = loadTemplate($page['template'] ?? 'full-width');
                $usedModules = getUsedModules($page);
            }

            $isNewPage = true;
            $is404 = true;
            $cacheAllowed = false;
        } else {
            // Заглушка для главной: главной страницы ещё нет (свежая установка
            // или её удалили). Файл страницы не создаём: шаблон показывает
            // статическое сообщение по флагу `stub`. Заглушку не индексируем.
            $page = [
                'id' => 'home',
                'title' => 'Главная',
                'template' => 'full-width',
                'status' => 'published',
                'meta' => ['noindex' => true],
                'stub' => true,
                'rows' => [],
            ];
            $isNewPage = true;
            $template = loadTemplate('full-width');
        }
    }

    return [
        'page'        => $page,
        'template'    => $template,
        'isPreview'   => $isPreview,
        'isNewPage'   => $isNewPage,
        'is404'       => $is404,
        'slug'        => $slug,
        'usedModules' => $usedModules,
        'cacheAllowed' => $cacheAllowed,
    ];
}