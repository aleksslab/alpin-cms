<?php

/**
 * =========================================================================
 * Глобальное ядро функций данных
 * =========================================================================
 */

if (!defined('APP_ROOT')) { define('APP_ROOT', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')); }

if (!defined('DATA_DIR')) { define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR); }

// Глобальный массив кэша в памяти
$GLOBALS['DATA_CACHE'] = [];

// Безопасность кода: экранирование, запись файлов, ZIP, CSRF, ID
require_once __DIR__ . '/security.php';

// Почтовый агент: SMTP-конфиг и отправка писем
require_once __DIR__ . '/mail.php';

// Система хуков (Actions, Filters, Routes)
require_once __DIR__ . '/hooks.php';

// Заявки с сайта: единое хранилище data/leads/
require_once __DIR__ . '/leads.php';

// Реестр фоновых задач (кронов)
require_once __DIR__ . '/cron.php';

// Реестр действий логирования
require_once __DIR__ . '/log.php';

// Загрузчик плагинов
require_once __DIR__ . '/plugins.php';

// Установка, обновление и удаление модулей
require_once __DIR__ . '/modules.php';

// Переопределения файлов ядра (data/overrides/)
require_once __DIR__ . '/overrides.php';

// Роутер
require_once __DIR__ . '/router.php';

/**
 * Очищает кэш для указанного файла данных
 *
 * @param string $fileName Имя файла без расширения (например, 'settings')
 * @return void
 */
function clearDataCache(string $fileName): void {
    if (isset($GLOBALS['DATA_CACHE'][$fileName])) {
        unset($GLOBALS['DATA_CACHE'][$fileName]);
    }
}

/**
 * Идёт ли обновление ядра (мастер обновления).
 *
 * Мастер (плагин `updates`) держит `config/data/.updating`, пока заменяет
 * файлы. На это время фронт отвечает 503: иначе запрос может выполниться
 * на полуобновлённом коде. Файл старше 30 минут считается брошенным —
 * процесс мог умереть, и сайт не должен стоять вечно.
 *
 * @return bool true, если обновление идёт прямо сейчас
 */
function isCoreUpdateInProgress(): bool {
    $path = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '.updating';

    if (!is_file($path)) {
        return false;
    }

    $mtime = @filemtime($path);
    if ($mtime === false || (time() - $mtime) > 1800) {
        return false;
    }

    return true;
}

/**
 * Форматирует номер телефона в единый читаемый вид
 *
 * @param string $phone Сырой номер телефона (может содержать любые символы)
 * @return string Отформатированный номер в формате +7 (999) 000-00-00
 */
function formatPhone(string $phone): string {
    $clean = preg_replace('/[^0-9]/', '', $phone);

    if ($clean === '') {
        return '';
    }

    if (strlen($clean) === 11 && ($clean[0] === '7' || $clean[0] === '8')) {
        $clean = substr($clean, 1);
    }

    if (strlen($clean) === 10) {
        return "+7 (" . substr($clean, 0, 3) . ") " . substr($clean, 3, 3) . "-" . substr($clean, 6, 2) . "-" . substr($clean, 8, 2);
    }

    // Локальный/короткий номер — возвращаем как есть, без префиксов
    return $clean;
}

/**
 * Читает JSON-файл и декодирует его в ассоциативный массив
 *
 * @param string $path Полный путь к JSON-файлу
 * @return array Декодированные данные или пустой массив при ошибке
 */
function _jsonToArray($path): array {
    if (!file_exists($path)) { return []; }
    return json_decode(file_get_contents($path), true) ?? [];
}

/**
 * Возвращает базовый URL сайта: {protocol}://{host}.
 * Без слэша на конце.
 *
 * @return string Например, "https://example.com"
 */
function getBaseUrl(): string {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('#^[a-z0-9\-\.]+(:\d+)?$#i', $host)) {
        $host = 'localhost';
    }

    return $protocol . '://' . $host;
}

/**
 * Собирает абсолютный URL из пути относительно корня сайта.
 *
 * База — `OG_URL` из настроек (если задан корректный http(s)-адрес), иначе
 * `getBaseUrl()`. Нужна для canonical, `og:url`, `og:image` и JSON-LD:
 * поисковики и соцсети принимают только абсолютные адреса.
 *
 * @param string $path Путь относительно корня: 'page', '/page', 'uploads/a.jpg'
 * @return string Абсолютный URL без двойных слэшей
 */
function absoluteUrl(string $path = ''): string {
    $base = defined('OG_URL') ? trim((string)OG_URL) : '';
    if ($base === '' || !preg_match('#^https?://#i', $base)) {
        $base = getBaseUrl();
    }

    $base = rtrim($base, '/');
    $path = trim(str_replace('\\', '/', $path), '/');

    return $path === '' ? $base . '/' : $base . '/' . $path;
}

/**
 * Схема `Organization` для JSON-LD.
 *
 * Берёт данные из «Настройки сайта»: имя, адрес, телефон, e-mail, логотип
 * и соцсети (`sameAs`). Возвращает массив, чтобы плагины могли дополнить
 * его своими полями перед выводом.
 *
 * @return array Готовый к `json_encode()` массив схемы
 */
function buildOrganizationSchema(): array {
    $settings = getSettingsData();

    $schema = [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => getPlainText(),
        'url'      => absoluteUrl(),
    ];

    $logo = trim((string)($settings['logo'] ?? ''));
    if ($logo !== '') {
        $schema['logo'] = absoluteUrl($logo);
    }

    $phone = trim((string)($settings['phone'] ?? ''));
    if ($phone !== '') {
        $schema['telephone'] = $phone;
    }

    $email = trim((string)($settings['email'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $schema['email'] = $email;
    }

    $address = trim((string)($settings['address'] ?? ''));
    if ($address !== '') {
        $schema['address'] = [
            '@type'         => 'PostalAddress',
            'streetAddress' => $address,
        ];
    }

    // sameAs — только абсолютные адреса соцсетей
    $sameAs = [];
    foreach (getSavedSocials() as $social) {
        $url = trim((string)($social['url'] ?? ''));
        if ($url !== '' && preg_match('#^https?://#i', $url)) {
            $sameAs[] = $url;
        }
    }
    if (!empty($sameAs)) {
        $schema['sameAs'] = array_values(array_unique($sameAs));
    }

    return $schema;
}

/**
 * Схема `WebSite` для JSON-LD.
 *
 * @return array Готовый к `json_encode()` массив схемы
 */
function buildWebSiteSchema(): array {
    return [
        '@context'   => 'https://schema.org',
        '@type'      => 'WebSite',
        'name'       => getPlainText(),
        'url'        => absoluteUrl(),
        'inLanguage' => 'ru',
    ];
}

/**
 * Выводит массив схемы как `<script type="application/ld+json">`.
 *
 * `JSON_HEX_TAG` превращает `<` и `>` в `\u003C` / `\u003E`, поэтому
 * значение не может закрыть script-блок раньше времени.
 *
 * @param array $data Массив схемы JSON-LD
 * @return string HTML-блок или пустая строка, если схема пуста
 */
function renderJsonLd(array $data): string {
    if (empty($data)) {
        return '';
    }

    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    if ($json === false) {
        return '';
    }

    return '<script type="application/ld+json">' . $json . '</script>' . "\n";
}

/**
 * Синхронизирует `css/custom.css` с полем «Пользовательский CSS» из настроек.
 *
 * Инлайновый `<style>` на каждой странице не кешируется браузером, поэтому
 * пользовательский CSS живёт отдельным файлом и отдаётся с `?v=filemtime`.
 * При сохранении настроек файл пишется сразу, здесь — страховка: файла может
 * не быть после обновления со старой версии или он мог разойтись с настройками.
 *
 * @return string URL файла с версией или '' — тогда вызывающий выводит CSS инлайном
 */
function syncCustomCssFile(): string {
    $settings = getSettingsData();
    $css = (string)($settings['custom_css'] ?? '');

    if (trim($css) === '') {
        return '';
    }

    $path = APP_ROOT . '/css/custom.css';

    if (!is_file($path) || @file_get_contents($path) !== $css) {
        // Не записалось (права, только чтение) — вернём '', вызывающий выведет инлайном
        if (!safeFileWrite($path, $css)) {
            return '';
        }
        clearstatcache(true, $path);
    }

    return 'css/custom.css?v=' . (int)@filemtime($path);
}

/**
 * Возвращает строку с атрибутами lazy-загрузки для <img>.
 * Пустая строка, если lazy отключён в настройках.
 *
 * Использование:
 *   <img src="..." <?php echo mediaLazyAttrs(); ?> alt="...">
 *
 * @return string 'loading="lazy" decoding="async" ' или ''
 */
function mediaLazyAttrs(): string {
    $settings = getSettingsData();
    if (empty($settings['media_lazy_enabled'])) {
        return '';
    }
    return 'loading="lazy" decoding="async" ';
}

/**
 * Подменяет расширение изображения на .webp, если такой файл существует.
 * Работает только для локальных относительных путей.
 *
 * Пропускает:
 * - абсолютные URL (http://, https://, //)
 * - data: URI
 * - уже .webp, .svg, .avif, .ico
 * - файлы, для которых нет .webp-версии
 *
 * Результат кешируется в памяти на время запроса.
 *
 * @param string $url Исходный путь (например, 'images/photo.jpg')
 * @return string Путь к .webp или исходный путь
 */
function mediaImageSrc(string $url): string {
    static $cache = [];

    $url = trim($url);
    if ($url === '') {
        return '';
    }

    if (array_key_exists($url, $cache)) {
        return $cache[$url];
    }

    // Внешние URL и data: не трогаем
    if (preg_match('#^(data:|https?:|//)#i', $url)) {
        return $cache[$url] = $url;
    }

    // Уже оптимизированные форматы — не трогаем
    if (preg_match('#\.(webp|svg|avif|ico)$#i', $url)) {
        return $cache[$url] = $url;
    }

    // Только jpg / jpeg / png / gif
    if (!preg_match('#\.(jpe?g|png|gif)$#i', $url)) {
        return $cache[$url] = $url;
    }

    // Строим путь к .webp
    $webpUrl = preg_replace('#\.(jpe?g|png|gif)$#i', '.webp', $url);
    $absolutePath = APP_ROOT . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $webpUrl), DIRECTORY_SEPARATOR);

    if (is_file($absolutePath)) {
        return $cache[$url] = $webpUrl;
    }

    return $cache[$url] = $url;
}

/**
 * Возвращает ширины респонсивных WebP-версий изображений.
 *
 * Список согласован с плагином «Медиа (WebP)»: рядом с оригиналом
 * создаются файлы вида `photo-320.webp`, `photo-640.webp` и
 * `photo-1024.webp`.
 *
 * @return int[] Ширины в пикселях по возрастанию
 */
function mediaResponsiveWidths(): array {
    return [320, 640, 1024];
}

/**
 * Возвращает строку с атрибутами srcset и sizes для <img>.
 *
 * Кандидаты берутся из уже существующих файлов: респонсивные версии
 * из mediaResponsiveWidths() и полный файл из mediaImageSrc().
 * Если версия в полную ширину оригинала уже есть (например,
 * `photo-1024.webp` для `photo.jpg` 1024 px), полный файл не дублируется.
 * Если респонсивных версий нет, возвращает пустую строку — разметка
 * модуля не меняется.
 *
 * @param string $url   Исходный путь к изображению (например, 'images/photo.jpg')
 * @param string $sizes Значение атрибута sizes (например, '100vw')
 * @return string 'srcset="..." sizes="..." ' или ''
 */
function mediaSrcsetAttrs(string $url, string $sizes = '100vw'): string {
    static $cache = [];

    $url = trim($url);
    $sizes = trim($sizes);
    if ($url === '' || $sizes === '') {
        return '';
    }

    $cacheKey = $url . "\0" . $sizes;
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    // Внешние URL и data: не трогаем
    if (preg_match('#^(data:|https?:|//)#i', $url)) {
        return $cache[$cacheKey] = '';
    }

    // Только локальные растровые форматы, для которых бывают .webp-версии
    if (!preg_match('#\.(jpe?g|png|webp)$#i', $url)) {
        return $cache[$cacheKey] = '';
    }

    $relative = ltrim(str_replace('\\', '/', $url), '/');
    if ($relative === '' || strpos($relative, "\0") !== false) {
        return $cache[$cacheKey] = '';
    }
    foreach (explode('/', $relative) as $segment) {
        if ($segment === '..') {
            return $cache[$cacheKey] = '';
        }
    }

    // Полный вариант — то, что подставил бы mediaImageSrc()
    $fullUrl = mediaImageSrc($url);
    $fullAbs = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim(str_replace('\\', '/', $fullUrl), '/'));
    if (!is_file($fullAbs)) {
        return $cache[$cacheKey] = '';
    }

    $fullSize = @getimagesize($fullAbs);
    if (!is_array($fullSize) || empty($fullSize[0])) {
        return $cache[$cacheKey] = '';
    }
    $fullWidth = (int)$fullSize[0];

    $baseUrl = (string)preg_replace('#\.(jpe?g|png|webp)$#i', '', $url);
    $baseRelative = (string)preg_replace('#\.(jpe?g|png|webp)$#i', '', $relative);

    $widths = mediaResponsiveWidths();
    sort($widths);

    $candidates = [];
    $seenWidths = [];
    foreach ($widths as $width) {
        $width = (int)$width;
        if ($width <= 0 || $width > $fullWidth || isset($seenWidths[$width])) {
            continue;
        }

        $variantUrl = $baseUrl . '-' . $width . '.webp';
        $variantAbs = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $baseRelative . '-' . $width . '.webp');
        if (!is_file($variantAbs)) {
            continue;
        }

        $candidates[] = [
            'url'   => $variantUrl,
            'width' => $width,
        ];
        $seenWidths[$width] = true;
    }

    if (empty($candidates)) {
        return $cache[$cacheKey] = '';
    }

    if (!isset($seenWidths[$fullWidth])) {
        $candidates[] = [
            'url'   => $fullUrl,
            'width' => $fullWidth,
        ];
    }

    $parts = [];
    foreach ($candidates as $candidate) {
        $parts[] = $candidate['url'] . ' ' . $candidate['width'] . 'w';
    }

    return $cache[$cacheKey] = 'srcset="' . e(implode(', ', $parts)) . '" sizes="' . e($sizes) . '" ';
}

/**
 * Возвращает "чистый" текст без HTML-тегов (для alt, title и т.д.)
 *
 * @return string
 */
function getPlainText(): string {
    $settings = getSettingsData();
    $name = $settings['name'] ?? 'Сайт';
    // Удаляем все HTML-теги
    return strip_tags($name);
}

/**
 * Читает данные из JSON-файла с кэшированием в памяти на время одного запроса
 *
 * @param string $fileName Имя файла без расширения (например, 'settings')
 * @param bool $refresh Принудительно перечитать файл с диска, игнорируя кэш
 * @return array Данные из файла в виде ассоциативного массива
 */
function getData(string $fileName, bool $refresh = false): array {
    if ($refresh) { 
        clearDataCache($fileName); 
    }

    if (isset($GLOBALS['DATA_CACHE'][$fileName])) { 
        return $GLOBALS['DATA_CACHE'][$fileName]; 
    }
    
    $path = DATA_DIR . "{$fileName}.json";
    
    if (file_exists($path)) {
        clearstatcache(true, $path);
    }
    
    $GLOBALS['DATA_CACHE'][$fileName] = _jsonToArray($path);
    return $GLOBALS['DATA_CACHE'][$fileName];
}

/**
 * Загружает список модулей из config/data/modules.json
 *
 * Список пропускается через фильтр `modules_data`: плагин может отдать свой
 * модуль, не записывая его в общий реестр. Иначе файл в репозитории менялся бы
 * при каждой правке плагина и попадал в чужие диффы.
 *
 * @return array
 */
function getModulesData(): array {
    $path = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'modules.json';

    if (!file_exists($path)) {
        $data = [];
    } else {
        $data = json_decode(file_get_contents($path), true) ?? [];
    }

    $filtered = apply_filters('modules_data', $data);

    // Сторонний плагин мог вернуть не массив — не роняем конструктор.
    return is_array($filtered) ? $filtered : $data;
}

/**
 * Читает данные шаблонов из config/data/templates.json
 *
 * @return array Данные шаблонов
 */
function getTemplateData(): array {
    $path = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'templates.json';
    if (!file_exists($path)) {
        return ['templates' => []];
    }
    return json_decode(file_get_contents($path), true) ?? ['templates' => []];
}

/**
 * Добавляет в `config/data/templates.json` раскладки из новой версии ядра.
 *
 * Файл редактируемый: пользователь мог переписать названия, зоны или добавить
 * свои раскладки. Поэтому существующие записи и порядок не трогаем — только
 * дописываем в конец те `id`, которых ещё нет. Изменения самих раскладок ядра
 * на уже правленый файл не применяются: это осознанный компромисс, иначе при
 * обновлении пропали бы пользовательские правки.
 *
 * @param array $coreTemplates Список раскладок из архива обновления (поле `templates`)
 * @return array Актуальные данные шаблонов
 */
function syncTemplatesData(array $coreTemplates = []): array {
    $path = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'templates.json';
    $data = getTemplateData();
    $existing = is_array($data['templates'] ?? null) ? $data['templates'] : [];

    $knownIds = [];
    foreach ($existing as $template) {
        if (is_array($template) && !empty($template['id'])) {
            $knownIds[(string)$template['id']] = true;
        }
    }

    $changed = false;

    foreach ($coreTemplates as $template) {
        if (!is_array($template)) {
            continue;
        }

        $id = (string)($template['id'] ?? '');
        if ($id === '' || isset($knownIds[$id])) {
            continue;
        }

        $existing[] = $template;
        $knownIds[$id] = true;
        $changed = true;
    }

    $data['templates'] = $existing;

    if ($changed) {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json !== false) {
            safeFileWrite($path, $json . "\n");
        }
    }

    return $data;
}

/**
 * Возвращает настройки сайта из файла data/settings.json
 *
 * @param bool $refresh Принудительно перечитать файл с диска, игнорируя кэш
 * @return array Настройки с полями name, phone, email, address
 */
function getSettingsData(bool $refresh = false): array { return getData('settings', $refresh); }

/**
 * Возвращает палитру темы (светлую или тёмную) из настроек.
 *
 * Поддерживает две структуры settings.json:
 *   1. Вложенная: theme.light.* / theme.dark.*
 *   2. Плоская:  theme.bg_main, theme.bg_card, ...
 *
 * Для светлой темы при плоской структуре — читает плоские ключи.
 * Для тёмной темы при плоской структуре — возвращает дефолты.
 *
 * Ключи палитры: bg_main, bg_card, bg_section, text_main, text_muted, border_color.
 * primary_color / primary_dark сюда НЕ входят — они общие для обеих тем.
 *
 * @param array  $settings Настройки сайта (из getSettingsData())
 * @param string $mode     'light' или 'dark'
 * @return array Ассоциативный массив с 6 ключами палитры
 */
function getThemePalette(array $settings, string $mode = 'light'): array {
    if (!in_array($mode, ['light', 'dark'], true)) {
        $mode = 'light';
    }

    $theme = $settings['theme'] ?? [];
    if (!is_array($theme)) {
        $theme = [];
    }

    // Дефолты на случай отсутствия ключей
    $defaults = [
        'light' => [
            'bg_main'      => '#FFFFFF',
            'bg_card'      => '#FFFFFF',
            'bg_section'   => '#F8FAFC',
            'text_main'    => '#334155',
            'text_muted'   => '#64748B',
            'border_color' => '#F1F5F9',
        ],
        'dark' => [
            'bg_main'      => '#0F172A',
            'bg_card'      => '#1E293B',
            'bg_section'   => '#1E293B',
            'text_main'    => '#F1F5F9',
            'text_muted'   => '#94A3B8',
            'border_color' => '#334155',
        ],
    ];

    // 1. Вложенная структура: theme.light / theme.dark
    if (isset($theme[$mode]) && is_array($theme[$mode])) {
        $palette = $theme[$mode];
        // Дополняем недостающие ключи дефолтами
        foreach ($defaults[$mode] as $key => $def) {
            if (!isset($palette[$key]) || $palette[$key] === '') {
                $palette[$key] = $def;
            }
        }
        return $palette;
    }

    // 2. Плоская структура (только для светлой)
    if ($mode === 'light') {
        $palette = [];
        foreach ($defaults['light'] as $key => $def) {
            $palette[$key] = (isset($theme[$key]) && $theme[$key] !== '')
                ? $theme[$key]
                : $def;
        }
        return $palette;
    }

    // 3. Тёмная тема при плоской структуре — дефолты
    return $defaults['dark'];
}

/**
 * Возвращает список всех страниц (для админки)
 * 
 * @return array Массив страниц с id, title, slug, status
 */
function getPagesList(): array {
    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        return [];
    }
    
    $pages = [];
    $files = glob($pagesDir . '*.json');
    
    foreach ($files as $file) {
        $page = _jsonToArray($file);
        if (!empty($page['id'])) {
            $pages[] = [
                'id' => $page['id'],
                'title' => $page['title'] ?? $page['id'],
                'slug' => $page['slug'] ?? $page['id'],
                'status' => $page['status'] ?? 'draft'
            ];
        }
    }
    
    return $pages;
}

/**
 * Возвращает список страниц с пагинацией.
 *
 * @param int    $page      Номер страницы (начиная с 1)
 * @param int    $perPage   Количество на страницу
 * @param string $status    Фильтр по статусу: draft, scheduled, published, archived
 * @param string $search    Поиск по заголовку, slug и ID
 * @param string $sort      Сортировка: date (по дате изменения), title (по заголовку), status (по статусу)
 * @param string $order     Направление: asc или desc; пусто — по дате desc, остальные asc
 * @return array ['pages' => [...], 'total' => int, 'page' => int, 'totalPages' => int, 'statusCounts' => array]
 */
function getPagesListPaginated(int $page = 1, int $perPage = 25, string $status = '', string $search = '', string $sort = 'date', string $order = ''): array {
    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        return [
            'pages' => [],
            'total' => 0,
            'page' => 1,
            'totalPages' => 0,
            'statusCounts' => [
                'all'       => 0,
                'published' => 0,
                'draft'     => 0,
                'scheduled' => 0,
                'archived'  => 0,
            ],
        ];
    }

    $allowedStatuses = ['draft', 'scheduled', 'published', 'archived'];
    $status = in_array($status, $allowedStatuses, true) ? $status : '';

    $allowedSorts = ['date', 'title', 'status'];
    $sort = in_array($sort, $allowedSorts, true) ? $sort : 'date';

    $allowedOrders = ['asc', 'desc'];
    if (!in_array($order, $allowedOrders, true)) {
        $order = ($sort === 'date') ? 'desc' : 'asc';
    }

    $search = trim($search);
    if (mb_strlen($search) > 100) {
        $search = mb_substr($search, 0, 100);
    }
    $searchLower = ($search !== '') ? mb_strtolower($search) : '';

    $files = glob($pagesDir . '*.json');
    if (!is_array($files)) {
        $files = [];
    }

    // Читаем все страницы: фильтр по статусу и поиску должен работать
    // до пагинации, иначе счётчики и страницы разъедутся.
    // Заодно считаем статусы всех страниц — список не читает файлы повторно.
    $statusCounts = [
        'all'       => 0,
        'published' => 0,
        'draft'     => 0,
        'scheduled' => 0,
        'archived'  => 0,
    ];
    $filtered = [];
    foreach ($files as $file) {
        $pageData = _jsonToArray($file);
        if (empty($pageData['id'])) {
            continue;
        }

        $pageStatus = (string)($pageData['status'] ?? 'draft');
        $countStatus = isset($statusCounts[$pageStatus]) ? $pageStatus : 'draft';
        $statusCounts['all']++;
        $statusCounts[$countStatus]++;

        if ($status !== '' && $pageStatus !== $status) {
            continue;
        }

        if ($searchLower !== '') {
            $haystack = mb_strtolower(
                (string)($pageData['title'] ?? '') . ' '
                . (string)($pageData['slug'] ?? '') . ' '
                . (string)$pageData['id']
            );

            if (mb_strpos($haystack, $searchLower) === false) {
                continue;
            }
        }

        $filtered[] = [
            'file'  => $file,
            'mtime' => (int)@filemtime($file),
            'data'  => $pageData,
        ];
    }

    $total = count($filtered);

    // Сортировка. По умолчанию: дата — свежие сверху (desc), заголовок — А→Я (asc),
    // статус — опубликованные → запланированные → черновики → снятые (asc).
    $statusOrder = [
        'published' => 0,
        'scheduled' => 1,
        'draft'     => 2,
        'archived'  => 3,
    ];
    $direction = ($order === 'asc') ? 1 : -1;

    usort($filtered, function($a, $b) use ($sort, $statusOrder, $direction) {
        if ($sort === 'title') {
            $titleA = mb_strtolower((string)($a['data']['title'] ?? $a['data']['id'] ?? ''));
            $titleB = mb_strtolower((string)($b['data']['title'] ?? $b['data']['id'] ?? ''));
            $cmp = strcmp($titleA, $titleB);
            if ($cmp !== 0) {
                return $cmp * $direction;
            }
        } elseif ($sort === 'status') {
            $statusA = (string)($a['data']['status'] ?? 'draft');
            $statusB = (string)($b['data']['status'] ?? 'draft');
            $rankA = $statusOrder[$statusA] ?? 99;
            $rankB = $statusOrder[$statusB] ?? 99;
            if ($rankA !== $rankB) {
                return (($rankA < $rankB) ? -1 : 1) * $direction;
            }
        }

        if ($a['mtime'] !== $b['mtime']) {
            if ($sort === 'date') {
                return (($a['mtime'] < $b['mtime']) ? -1 : 1) * $direction;
            }
            // Внутри равных заголовков/статусов — свежие сверху.
            return ($b['mtime'] < $a['mtime']) ? -1 : 1;
        }

        $idCmp = strcmp((string)($a['data']['id'] ?? ''), (string)($b['data']['id'] ?? ''));
        return ($sort === 'date') ? $idCmp * $direction : $idCmp;
    });

    // Пагинация
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    $pages = [];
    foreach (array_slice($filtered, $offset, $perPage) as $item) {
        $pageData = $item['data'];
        $pages[] = [
            'id' => $pageData['id'],
            'title' => $pageData['title'] ?? $pageData['id'],
            'slug' => $pageData['slug'] ?? $pageData['id'],
            'template' => $pageData['template'] ?? 'full-width',
            'status' => $pageData['status'] ?? 'draft',
            'mtime' => (int)$item['mtime'],
        ];
    }

    return [
        'pages' => $pages,
        'total' => $total,
        'page' => $page,
        'totalPages' => $totalPages,
        'statusCounts' => $statusCounts,
    ];
}

/**
 * Считает страницы по статусам для фильтра в списке.
 *
 * @return array ['all' => int, 'published' => int, 'draft' => int, 'scheduled' => int, 'archived' => int]
 */
function getPagesStatusCounts(): array {
    $counts = [
        'all'       => 0,
        'published' => 0,
        'draft'     => 0,
        'scheduled' => 0,
        'archived'  => 0,
    ];

    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        return $counts;
    }

    $files = glob($pagesDir . '*.json');
    if (!is_array($files)) {
        return $counts;
    }

    foreach ($files as $file) {
        $pageData = _jsonToArray($file);
        if (empty($pageData['id'])) {
            continue;
        }

        $status = (string)($pageData['status'] ?? 'draft');
        if (!isset($counts[$status])) {
            $status = 'draft';
        }

        $counts['all']++;
        $counts[$status]++;
    }

    return $counts;
}

/**
 * Возвращает ID главной страницы из data/globals.json
 * Если в настройках не указано, возвращает 'home'
 *
 * @return string ID главной страницы
 */
function getHomePageId(): string {
    $globals = getData('settings');
    return $globals['home_page_id'] ?? 'home';
}

/**
 * Заполняет пропущенные поля страницы значениями по умолчанию.
 * Используется и в прямом чтении, и в fallback по slug_history.
 *
 * @param array $page
 * @return array
 */
function applyPageDefaults(array $page): array {
    if (!isset($page['show_header'])) {
        $page['show_header'] = true;
    }
    if (!isset($page['show_footer'])) {
        $page['show_footer'] = true;
    }
    if (!isset($page['custom_header'])) {
        $page['custom_header'] = '';
    }
    if (!isset($page['custom_footer'])) {
        $page['custom_footer'] = '';
    }
    if (!isset($page['rows'])) {
        $page['rows'] = [];
    }
    return $page;
}

/**
 * Нужно ли закрыть страницу от индексации.
 *
 * Служебная страница 404 и страницы с `meta.noindex` не должны попадать
 * в `sitemap.xml` и поисковый индекс. Правило общее: ядро выводит
 * `<meta name="robots">`, плагины `seo-tools` и `search` его учитывают.
 *
 * @param array $page Данные страницы
 * @return bool true, если страница не индексируется
 */
function isPageNoindex(array $page): bool {
    if (!empty($page['meta']['noindex'])) {
        return true;
    }

    // Страница, выбранная в настройках как 404, — служебная
    $page404Id = (string)(getSettingsData()['page_404_id'] ?? '');

    return $page404Id !== '' && (string)($page['id'] ?? '') === $page404Id;
}

/**
 * Проверяет, доступен ли предпросмотр страниц.
 *
 * Возможность включается плагином через фильтр `preview_enabled`: только он
 * умеет создавать временные preview-файлы и хранить постоянные preview-токены.
 * Пока фильтра нет, параметр `?preview=` игнорируется, а блок предпросмотра в
 * редакторе и кнопка конструктора не выводятся.
 *
 * @return bool true, если активный плагин включил предпросмотр.
 */
function isPreviewEnabled(): bool {
    return (bool) apply_filters('preview_enabled', false);
}

/**
 * Загружает страницу из data/pages/{slug}.json по её ЧПУ (slug)
 * 
 * @param string $slug ЧПУ страницы (пустая строка означает главную)
 * @return array|null Массив с данными страницы или null, если страница не найдена
 */
function loadPage(string $slug): ?array {
    if ($slug !== '') {
        if (!preg_match('#^[a-z0-9\-_/]+$#i', $slug) ||
            strpos($slug, '..') !== false ||
            strpos($slug, '//') !== false) {
            return null;
        }
    }
    
    if ($slug === '') {
        $globals = getData('settings');
        $homeId = $globals['home_page_id'] ?? 'home';
        return loadPageById($homeId);
    }
    
    // 1. Прямой путь: data/pages/{slug}.json
    $filePath = DATA_DIR . 'pages/' . $slug . '.json';
    if (file_exists($filePath)) {
        $page = _jsonToArray($filePath);
        if (empty($page['status']) || $page['status'] !== 'published') {
            return null;
        }
        if (!empty($page['unpublish_at']) && (int)$page['unpublish_at'] <= time()) {
            return null;
        }
        return applyPageDefaults($page);
    }

    // 2. Fallback: поиск в slug_history других страниц
    $page = findPageBySlugHistory($slug);
    if (!$page) {
        return null;
    }

    if (empty($page['status']) || $page['status'] !== 'published') {
        return null;
    }
    if (!empty($page['unpublish_at']) && (int)$page['unpublish_at'] <= time()) {
        return null;
    }

    return applyPageDefaults($page);
}

/**
 * Загружает страницу из data/pages/{id}.json по её ID
 *
 * @param string $id Идентификатор страницы
 * @return array|null Массив с данными страницы или null, если страница не найдена
 */
function loadPageById(string $id): ?array {
    if (!isValidId($id)) {
        return null;
    }

    $filePath = DATA_DIR . 'pages/' . $id . '.json';
    if (!file_exists($filePath)) {
        return null;
    }
    return _jsonToArray($filePath);
}

/**
 * Ищет страницу по slug, сохранённому в slug_history.
 * Возвращает страницу в ЛЮБОМ статусе (проверка статуса — на уровне вызывающего).
 *
 * ВАЖНО: сначала проверяется, что актуальный slug страницы НЕ равен искомому.
 * Это защита от случая «slug вернули к старому значению».
 *
 * @param string $slug Искомый slug (старый)
 * @return array|null Данные страницы или null
 */
function findPageBySlugHistory(string $slug): ?array {
    if ($slug === '') {
        return null;  // пустой slug — только главная, не ищем в истории
    }

    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        return null;
    }

    $files = glob($pagesDir . '*.json');
    if (empty($files)) {
        return null;
    }

    foreach ($files as $file) {
        $page = _jsonToArray($file);
        if (empty($page)) {
            continue;
        }

        // Актуальный slug совпал — не история (значит, страница сама так называется)
        // Это защита от ситуации «slug вернули к старому значению»
        $actualSlug = $page['slug'] ?? $page['id'] ?? '';
        if ($actualSlug === $slug) {
            continue;
        }

        // Проверяем историю
        $history = $page['slug_history'] ?? [];
        if (!is_array($history)) {
            continue;
        }

        if (in_array($slug, $history, true)) {
            return $page;
        }
    }

    return null;
}

/**
 * Ищет страницу по preview_token.
 * Возвращает страницу в ЛЮБОМ статусе (published, draft, scheduled, archived).
 *
 * @param string $token 32 hex-символа
 * @return array|null Данные страницы или null
 */
function loadPageByPreviewToken(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/i', $token)) {
        return null;
    }

    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        return null;
    }

    $files = glob($pagesDir . '*.json');
    if (empty($files)) {
        return null;
    }

    foreach ($files as $file) {
        $page = _jsonToArray($file);
        if (!empty($page['preview_token']) && hash_equals($page['preview_token'], $token)) {
            return $page;
        }
    }

    return null;
}

/**
 * Загружает preview-файл по его ID.
 * Возвращает данные без служебного блока _preview.
 *
 * @param string $previewId 32 hex-символа
 * @return array|null Данные страницы или null
 */
function loadPreviewById(string $previewId): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/i', $previewId)) {
        return null;
    }

    $previewDir = DATA_DIR . 'preview' . DIRECTORY_SEPARATOR;
    $filePath = $previewDir . $previewId . '.json';

    if (!file_exists($filePath)) {
        return null;
    }

    $data = _jsonToArray($filePath);
    if (empty($data) || empty($data['_preview'])) {
        return null;
    }

    // Убираем служебный блок
    unset($data['_preview']);

    return $data;
}

/**
 * Загружает шаблон из config/data/templates.json по его ID
 *
 * @param string $id Идентификатор шаблона
 * @return array|null Массив с данными шаблона или null, если шаблон не найден
 */
function loadTemplate(string $id): ?array {
    $templatesData = getTemplateData();
    if (empty($templatesData['templates'])) return null;
    
    foreach ($templatesData['templates'] as $template) {
        if ($template['id'] === $id) {
            return $template;
        }
    }
    
    return null;
}

/**
 * =========================================================================
 * Функции управления модулями
 * =========================================================================
 */

/**
 * Возвращает путь к архиву модуля
 *
 * @param string $id Идентификатор модуля
 * @return string Полный путь к архиву
 */
function getModuleArchivePath(string $id): string {
    return APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'archives' . DIRECTORY_SEPARATOR . $id . '.zip';
}

/**
 * Возвращает путь к папке с превью модулей
 *
 * @param string $id Идентификатор модуля
 * @return string Полный путь к превью
 */
function getModulePreviewPath(string $id): string {
    return APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'previews' . DIRECTORY_SEPARATOR . $id . '.png';
}

/**
 * Проверяет, распакован ли модуль (есть ли файлы в общих папках)
 *
 * @param string $id Идентификатор модуля
 * @return bool true если распакован, false если нет
 */
function isModuleInstalled(string $id): bool {
    // Для админки: ищем папку с модулем
    $adminPath = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . 'module.php';
    
    // Для сайта: ищем файл модуля
    $sitePath = APP_ROOT . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $id . '.php';
    
    return file_exists($adminPath) && file_exists($sitePath);
}

/**
 * Проверяет, используется ли модуль на каких-либо страницах
 *
 * @param string $id Идентификатор модуля
 * @return array Массив страниц, где используется модуль
 */
function findModuleUsage(string $id): array {
    $pagesDir = APP_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR;
    if (!is_dir($pagesDir)) {
        return [];
    }
    
    $usedIn = [];
    $files = glob($pagesDir . '*.json');
    
    foreach ($files as $file) {
        $page = json_decode(file_get_contents($file), true);
        if (empty($page['rows'])) {
            continue;
        }
        
        foreach ($page['rows'] as $row) {
            foreach ($row['columns'] as $col) {
                foreach ($col['modules'] as $module) {
                    if (($module['type'] ?? '') === $id) {
                        $usedIn[] = $page['id'] ?? basename($file, '.json');
                        break 3;
                    }
                }
            }
        }
    }
    
    return $usedIn;
}

/**
 * Загружает описание модуля из config/modules/modules.json по его ID
 *
 * @param string $id Идентификатор модуля (hero, advantages, text и т.д.)
 * @return array|null Массив с описанием модуля или null, если модуль не найден
 */
function loadModule(string $id): ?array {
    $modulesData = getData('modules');
    if (empty($modulesData[$id])) return null;
    return $modulesData[$id];
}

/**
 * Рендеринг модуля по ID
 * 
 * @param string $moduleId   ID модуля (например: 'social-icons')
 * @param array  $moduleData Данные для модуля
 * @param array  $settings   Дополнительные настройки (class и т.д.)
 * @return string
 */
function render_module($moduleId, $moduleData = [], $settings = []) {
    // Если модуль не установлен — пытаемся распаковать
    if (!isModuleInstalled($moduleId)) {
        $result = unpackModule($moduleId);
        
        if (!$result['success']) {
            return '<!-- Модуль ' . $moduleId . ': ' . $result['message'] . ' -->';
        }
    }
    
    // Путь к файлу модуля: data/overrides/modules/{id}.php или modules/{id}.php
    $moduleFile = override_path('modules/' . $moduleId . '.php');
    
    if ($moduleFile === '' || !file_exists($moduleFile)) {
        return '<!-- Модуль ' . $moduleId . ' не найден -->';
    }
    
    // Извлекаем class из настроек
    $moduleClass = $settings['class'] ?? '';
    
    // Добавляем class в данные модуля
    if (!empty($moduleClass)) {
        $moduleData['settings']['class'] = $moduleClass;
    }
    
    // Буферизация вывода
    ob_start();
    
    // Подключаем файл модуля
    include $moduleFile;
    
    return ob_get_clean();
}

/**
 * Собирает все уникальные ID модулей, используемых на странице
 *
 * @param array $page Массив страницы из pages.json
 * @return array Массив уникальных ID модулей
 */
function getUsedModules(array $page): array {
    $modules = [];
    $rows = $page['rows'] ?? [];
    
    foreach ($rows as $row) {
        foreach ($row['columns'] as $col) {
            foreach ($col['modules'] as $module) {
                $modules[] = $module['type'];
            }
        }
    }
    
    return array_unique($modules);
}

/**
 * =========================================================================
 * Функции управления соцсетями
 * =========================================================================
 */

/**
 * Возвращает список всех доступных соцсетей.
 *
 * @return array Карта `id => ['label' => ...]`
 */
function getSocialNetworks(): array {
    return [
        'vk' => ['label' => 'ВКонтакте'],
        'ok' => ['label' => 'Одноклассники'],
        'telegram' => ['label' => 'Telegram'],
        'tg_channel' => ['label' => 'Telegram-канал'],
        'whatsapp' => ['label' => 'WhatsApp'],
        'instagram' => ['label' => 'Instagram'],
        'facebook' => ['label' => 'Facebook'],
        'twitter' => ['label' => 'Twitter/X'],
        'youtube' => ['label' => 'YouTube'],
        'tiktok' => ['label' => 'TikTok'],
        'github' => ['label' => 'GitHub'],
        'linkedin' => ['label' => 'LinkedIn'],
        'rss' => ['label' => 'RSS'],
    ];
}

/**
 * Возвращает сохранённые соцсети из настроек.
 *
 * Подставляет актуальные подписи из `getSocialNetworks()`.
 *
 * @param bool $refresh Сбросить кеш настроек перед чтением
 * @return array Список соцсетей
 */
function getSavedSocials(bool $refresh = false): array {
    $settings = getSettingsData($refresh);
    $socials = $settings['socials'] ?? [];
    $allNetworks = getSocialNetworks();
    
    foreach ($socials as $key => $social) {
        if (!empty($social['id']) && isset($allNetworks[$social['id']])) {
            $socials[$key]['label'] = $allNetworks[$social['id']]['label'];
        } elseif (empty($social['label'])) {
            $socials[$key]['label'] = $social['id'] ?? '';
        }
    }
    
    return $socials;
}

/**
 * Возвращает ID сохранённых соцсетей.
 *
 * @param bool $refresh Сбросить кеш настроек перед чтением
 * @return array Список ID
 */
function getSavedSocialIds(bool $refresh = false): array {
    $socials = getSavedSocials($refresh);
    return array_column($socials, 'id');
}

/**
 * Возвращает соцсети, которые ещё не сохранены.
 *
 * @param bool $refresh Сбросить кеш настроек перед чтением
 * @return array Карта `id => ['label' => ...]`
 */
function getAvailableSocials(bool $refresh = false): array {
    $allNetworks = getSocialNetworks();
    $savedIds = getSavedSocialIds($refresh);
    $available = [];
    
    foreach ($allNetworks as $id => $data) {
        if (!in_array($id, $savedIds)) {
            $available[$id] = $data;
        }
    }
    
    return $available;
}

/**
 * Возвращает ID основных соцсетей
 *
 * @return array
 */
function getPrimarySocialIds(): array {
    return ['vk', 'ok', 'telegram'];
}

/**
 * =========================================================================
 * Функции управления меню
 * =========================================================================
 */

/**
 * Возвращает список всех меню
 * 
 * @return array Массив меню
 */
function getMenusList(): array {
    $menusDir = DATA_DIR . 'menus/';
    if (!is_dir($menusDir)) {
        return [];
    }
    
    $menus = [];
    $files = glob($menusDir . '*.json');
    
    foreach ($files as $file) {
        $menu = json_decode(file_get_contents($file), true);
        if (!empty($menu['id'])) {
            $menus[] = $menu;
        }
    }
    
    // Сортируем: главное сверху, остальные по имени
    usort($menus, function($a, $b) {
        if (($a['is_main'] ?? false) && !($b['is_main'] ?? false)) return -1;
        if (!($a['is_main'] ?? false) && ($b['is_main'] ?? false)) return 1;
        return strcasecmp($a['name'] ?? '', $b['name'] ?? '');
    });
    
    return $menus;
}

/**
 * Загружает меню по ID
 * 
 * @param string $id ID меню
 * @return array|null Массив с данными меню или null, если не найдено
 */
function loadMenu(string $id): ?array {
    // ID участвует в пути к файлу — проверяем до склейки, иначе через ../
    // можно прочитать произвольный .json из data/
    if (!preg_match('#^[a-z0-9\-_]+$#i', $id)) {
        return null;
    }

    $filePath = DATA_DIR . 'menus/' . $id . '.json';
    if (!file_exists($filePath)) {
        return null;
    }
    return json_decode(file_get_contents($filePath), true);
}

/**
 * Возвращает ID главного меню
 * 
 * @return string|null ID главного меню или null
 */
function getMainMenuId(): ?string {
    $settings = getSettingsData();
    return $settings['main_menu'] ?? null;
}

/**
 * Возвращает пункты меню по ID меню
 * 
 * @param string $menuId ID меню
 * @return array Массив пунктов меню
 */
function getMenuItems(string $menuId): array {
    $menu = loadMenu($menuId);
    if (!$menu) {
        return [];
    }
    return $menu['items'] ?? [];
}

/**
 * Проверяет, включён ли бургер
 * 
 * @return bool True, если бургер включен в настройках, иначе false
 */
function isBurgerEnabled(): bool {
    // Ключа нет — считаем включённым: иначе меню на мобильных прячется,
    // а открыть его нечем. Выключение должно быть осознанным.
    return (bool)(getSettingsData()['burger_enabled'] ?? true);
}

/**
 * Возвращает допустимые значения брейкпоинта бургера.
 *
 * Список совпадает с вариантами в настройках хедера. Значение подставляется
 * в классы Tailwind, поэтому всё остальное отбрасывается.
 *
 * @return array Список допустимых значений
 */
function getBurgerBreakpointOptions(): array {
    return ['sm', 'md', 'lg', 'xl'];
}

/**
 * Возвращает брекпоинт бургера
 *
 * Значение приходит из настроек и попадает в `class`, поэтому значение вне
 * allowlist заменяется на 'md' — иначе кавычка в настройке закрыла бы атрибут.
 *
 * @return string Строковое значение брейкпоинта (например, 'md', 'lg')
 */
function getBurgerBreakpoint(): string {
    $breakpoint = (string)(getSettingsData()['burger_breakpoint'] ?? 'md');

    return in_array($breakpoint, getBurgerBreakpointOptions(), true) ? $breakpoint : 'md';
}

/**
 * Генерирует HTML-разметку главного меню для десктопной версии сайта
 * 
 * @param array $items Массив пунктов меню
 * @return string HTML-код навигации
 */
function renderMainMenu(array $items): string {
    $html = '';
    
    foreach ($items as $item) {
        $type = $item['type'] ?? 'page';
        $label = $item['label'] ?? '';
        $url = $type === 'page' ? ($item['page_id'] ?? '/') : ($item['url'] ?? '#');
        $url = safeUrl($url);

        if ($type === 'divider') {
            continue;
        }

        if ($type === 'dropdown') {
            $children = $item['children'] ?? [];
            if (!empty($children)) {
                $html .= '<div class="relative group h-20 flex items-center">';
                $html .= '<button type="button" class="inline-flex items-center gap-1 text-sm font-semibold tracking-wide text-slate-600 group-hover:text-[var(--primary-color)] transition-colors cursor-pointer">';
                $html .= e($label) . '<span class="icon-chevron-down text-[10px] text-slate-400 group-hover:rotate-180 transition-transform"></span>';
                $html .= '</button>';
                $html .= '<div class="absolute top-20 left-0 hidden group-hover:flex flex-col bg-white border border-slate-100 shadow-xl rounded-xl py-2 min-w-[200px] animate-fade-in">';
                
                foreach ($children as $child) {
                    $childUrl = $child['type'] === 'page' ? ($child['page_id'] ?? '/') : ($child['url'] ?? '#');
                    $childUrl = safeUrl($childUrl);
                    $html .= '<a href="' . e($childUrl) . '" class="px-4 py-2 text-sm text-slate-600 hover:text-[var(--primary-color)] hover:bg-slate-50 transition-colors">' . e($child['label']) . '</a>';
                }
                
                $html .= '</div></div>';
            }
            continue;
        }

        $html .= '<a href="' . e($url) . '" class="text-sm font-semibold tracking-wide text-slate-600 hover:text-[var(--primary-color)] transition-colors cursor-pointer">' . e($label) . '</a>';
    }
    
    return $html;
}

/**
 * Генерирует HTML-разметку мобильного меню с поддержкой закрытых аккордеонов
 * 
 * @param array $items Массив пунктов меню
 * @return string HTML-код мобильной навигации
 */
function renderMobileMenu(array $items): string {
    $html = '';
    
    foreach ($items as $item) {
        $type = $item['type'] ?? 'page';
        $label = $item['label'] ?? '';
        $url = $type === 'page' ? ($item['page_id'] ?? '/') : ($item['url'] ?? '#');
        $url = safeUrl($url);

        if ($type === 'divider') {
            $html .= '<div class="border-t border-slate-100 my-2"></div>';
            continue;
        }

        if ($type === 'dropdown') {
            $children = $item['children'] ?? [];
            if (!empty($children)) {
                $dropdownId = 'mob_drop_' . uniqid();
                
                // Рендерим кнопку дропдауна (внешне как обычный пункт меню, но со стрелочкой)
                $html .= '<div class="flex flex-col">';
                $html .= '<button type="button" onclick="toggleMobileDropdown(\'' . $dropdownId . '\', this)" class="w-full text-left font-semibold text-slate-600 hover:text-[var(--primary-color)] py-2 flex items-center justify-between cursor-pointer transition-colors">';
                $html .= e($label);
                $html .= '<span class="icon-chevron-right text-xs text-slate-400 transition-transform"></span>';
                $html .= '</button>';
                
                // Скрытый контейнер с подпунктами (по умолчанию hidden)
                $html .= '<div id="' . $dropdownId . '" class="hidden flex flex-col pl-4 border-l border-slate-100 mt-1 mb-2 space-y-2">';
                
                foreach ($children as $child) {
                    $childUrl = $child['type'] === 'page' ? ($child['page_id'] ?? '/') : ($child['url'] ?? '#');
                    $childUrl = safeUrl($childUrl);
                    $html .= '<a href="' . e($childUrl) . '" class="text-left text-sm font-medium text-slate-500 hover:text-[var(--primary-color)] py-1.5 transition-colors">' . e($child['label']) . '</a>';
                }
                
                $html .= '</div></div>';
            }
            continue;
        }

        $html .= '<a href="' . e($url) . '" class="text-left font-semibold text-slate-600 hover:text-[var(--primary-color)] py-2 cursor-pointer transition-colors">' . e($label) . '</a>';
    }
    
    return $html;
}

/**
 * Получить список доступных шаблонов хедера.
 *
 * Ядро + `data/overrides/templates/headers/`: override с тем же ID заменяет
 * данные ядра, новые ID добавляются в конец.
 *
 * @return array Массив с ключами: id, name, description, author, preview, override
 */
function getHeaderVariants(): array {
    return overrides_variants('headers');
}

/**
 * Получить список доступных шаблонов футера.
 *
 * Ядро + `data/overrides/templates/footers/`: override с тем же ID заменяет
 * данные ядра, новые ID добавляются в конец.
 *
 * @return array Массив с ключами: id, name, description, author, preview, override
 */
function getFooterVariants(): array {
    return overrides_variants('footers');
}

/**
 * Возвращает пути к CSS и JS файлам для списка модулей
 * 
 * @param array $moduleIds Список ID модулей
 * @param array $settings Настройки сайта (опционально)
 * @param string $pageId ID страницы (для объединённых файлов)
 * @return array ['css' => [url], 'js' => [url]]
 */
function getModuleAssets($moduleIds, $settings = null, $pageId = 'home') {
    if ($settings === null) {
        $settings = getSettingsData();
    }
    
    $combine = $settings['assets_combine'] ?? false;
    
    // Если объединение включено — собираем в один файл
    if ($combine) {
        return getCombinedAssets($moduleIds, $settings, $pageId);
    }
    
    $minify = $settings['assets_minify'] ?? false;
    $exceptions = $settings['minify_exceptions'] ?? [];
    
    // Иначе — по отдельности
    $result = ['css' => [], 'js' => []];
    
    foreach ($moduleIds as $moduleId) {
        $cssUrl = getSingleAssetUrl($moduleId, 'css', $minify, $exceptions);
        if ($cssUrl) {
            $result['css'][] = $cssUrl;
        }
        
        $jsUrl = getSingleAssetUrl($moduleId, 'js', $minify, $exceptions);
        if ($jsUrl) {
            $result['js'][] = $jsUrl;
        }
    }
    
    return $result;
}

/**
 * Возвращает URL одного ассета модуля с версией по времени изменения.
 *
 * Если минификация включена и модуль не в исключениях, сначала ищет
 * `.min`-файл; иначе — обычный.
 *
 * @param string $moduleId ID модуля
 * @param string $type Тип ассета: css или js
 * @param bool $minify Включена ли минификация
 * @param array $exceptions Исключения минификации
 * @return string|null URL с `?v=` или null, если файла нет
 */
function getSingleAssetUrl($moduleId, $type, $minify, $exceptions) {
    $ext = $type === 'css' ? 'css' : 'js';
    $basePath = '/' . $type . '/' . $moduleId;
    
    // Если минификация включена и модуль не в исключениях
    if ($minify && empty($exceptions[$moduleId][$type])) {
        $minFile = $basePath . '.min.' . $ext;
        if (file_exists(APP_ROOT . $minFile)) {
            return $minFile . '?v=' . filemtime(APP_ROOT . $minFile);
        }
    }
    
    // Обычный файл
    $file = $basePath . '.' . $ext;
    if (file_exists(APP_ROOT . $file)) {
        return $file . '?v=' . filemtime(APP_ROOT . $file);
    }
    
    return null;
}

/**
 * Собирает все CSS/JS модулей страницы в один файл
 * Файл сохраняется в /cache/assets/{pageId}.css и /cache/assets/{pageId}.js
 *
 * @param array $moduleIds Список ID модулей на странице
 * @param array $settings Настройки сайта
 * @param string $pageId ID страницы (для имени файла)
 * @return array ['css' => [url], 'js' => [url]]
 */
function getCombinedAssets($moduleIds, $settings, $pageId = 'home') {
    $minify = $settings['assets_minify'] ?? false;
    $exceptions = $settings['minify_exceptions'] ?? [];
    $cacheDir = APP_ROOT . '/cache/assets/';
    
    // Имя файла по ID страницы
    $cssFile = $cacheDir . $pageId . '.css';
    $jsFile = $cacheDir . $pageId . '.js';
    $cssUrl = '/cache/assets/' . $pageId . '.css';
    $jsUrl = '/cache/assets/' . $pageId . '.js';
    
    // Проверяем, есть ли уже собранные файлы
    $cssExists = file_exists($cssFile);
    $jsExists = file_exists($jsFile);
    
    if ($cssExists && $jsExists) {
        return [
            'css' => [$cssUrl . '?v=' . filemtime($cssFile)], 
            'js' => [$jsUrl . '?v=' . filemtime($jsFile)]
        ];
    }
    
    // Собираем CSS
    $cssContent = '';
    foreach ($moduleIds as $moduleId) {
        // Проверяем исключения для CSS
        if (!empty($exceptions[$moduleId]['css'])) {
            continue;
        }
        
        if ($minify && file_exists(APP_ROOT . '/css/' . $moduleId . '.min.css')) {
            $file = '/css/' . $moduleId . '.min.css';
        } else {
            $file = '/css/' . $moduleId . '.css';
        }
        $path = APP_ROOT . $file;
        if (file_exists($path)) {
            $cssContent .= "\n/* === " . $moduleId . " === */\n";
            $cssContent .= file_get_contents($path);
        }
    }
    
    // Собираем JS
    $jsContent = '';
    foreach ($moduleIds as $moduleId) {
        // Проверяем исключения для JS
        if (!empty($exceptions[$moduleId]['js'])) {
            continue;
        }
        
        if ($minify && file_exists(APP_ROOT . '/js/' . $moduleId . '.min.js')) {
            $file = '/js/' . $moduleId . '.min.js';
        } else {
            $file = '/js/' . $moduleId . '.js';
        }
        $path = APP_ROOT . $file;
        if (file_exists($path)) {
            $jsContent .= "\n/* === " . $moduleId . " === */\n";
            $jsContent .= file_get_contents($path);
        }
    }
    
    // Сохраняем
    if (!is_dir($cacheDir)) {
        mkdir($cacheDir, 0755, true);
    }
    
    if (!empty($cssContent)) {
        file_put_contents($cssFile, $cssContent);
    }
    if (!empty($jsContent)) {
        file_put_contents($jsFile, $jsContent);
    }
    
    return [
        'css' => !empty($cssContent) ? [$cssUrl . '?v=' . time()] : [],
        'js' => !empty($jsContent) ? [$jsUrl . '?v=' . time()] : []
    ];
}

/**
 * Рендерит хлебные крошки для текущей страницы.
 *
 * Ищет страницу в главном меню (main_menu) по её slug.
 * Если находит — строит цепочку от корня до текущей страницы.
 * Если не находит — выводит только корень и заголовок текущей страницы.
 *
 * @param array $page Массив данных текущей страницы
 * @return string HTML-код крошек (или пустая строка, если выключены)
 */
function renderBreadcrumbs(array $page): string {
    $settings = getSettingsData();
    
    // 1. Проверка глобального включения
    if (empty($settings['breadcrumbs_enabled'])) {
        return '';
    }

    $homeId = getHomePageId();
    $currentPageId = $page['id'] ?? '';
    
    // 2. Проверка на главную страницу (если крошки на главной выключены)
    if ($currentPageId === $homeId && empty($settings['breadcrumbs_show_on_home'])) {
        return '';
    }

    $homeLabel = $settings['breadcrumbs_home_label'] ?? 'Главная';
    $separator = $settings['breadcrumbs_separator'] ?? '/';
    $showRoot  = !empty($settings['breadcrumbs_show_home_root']);
    
    // 3. Подготовка пути
    $path = []; // Массив: ['label' => '...', 'url' => '...']
    $currentSlug = $page['slug'] ?? '';
    $menuId = getMainMenuId();
    
    if ($menuId) {
        $menuItems = getMenuItems($menuId);
        $foundPath = null;
        
        // Рекурсивный поиск страницы в дереве меню
        $findInMenu = function(array $items, array $currentPath) use (&$findInMenu, $currentSlug) {
            foreach ($items as $item) {
                $itemType = $item['type'] ?? 'page';
                $itemPageId = ltrim($item['page_id'] ?? '', '/'); // Убираем слеш для сравнения
                
                if ($itemType === 'page') {
                    // Если нашли совпадение по slug (или если slug пустой и это главная)
                    if (($currentSlug === '' && $itemPageId === getHomePageId()) || ($currentSlug !== '' && $itemPageId === $currentSlug)) {
                        return $currentPath; // Возвращаем накопленный путь (без текущего)
                    }
                }
                
                if (!empty($item['children'])) {
                    $result = $findInMenu($item['children'], array_merge($currentPath, [[
                        'label' => $item['label'] ?? '',
                        'url'   => $item['url'] ?? ''
                    ]]));
                    if ($result !== null) {
                        return $result;
                    }
                }
            }
            return null;
        };
        
        $foundPath = $findInMenu($menuItems, []);
        
        if ($foundPath !== null) {
            $path = $foundPath;
        }
    }

    // 4. Формирование HTML
    $html = '<nav aria-label="breadcrumb" class="breadcrumbs-nav text-sm text-slate-500 mb-4">';
    $html .= '<ol class="flex flex-wrap items-center gap-2" itemscope itemtype="https://schema.org/BreadcrumbList">';
    
    $position = 1;

    // Корень
    if ($showRoot) {
        $html .= '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';
        $html .= '<a href="/" itemprop="item" class="hover:text-[var(--primary-color)] transition-colors">';
        $html .= '<span itemprop="name">' . e($homeLabel) . '</span></a>';
        $html .= '<meta itemprop="position" content="' . $position++ . '" />';
        $html .= '</li>';
        
        // Разделитель, если есть что-то после корня
        if (!empty($path) || $currentSlug !== '') {
            $html .= '<li class="text-slate-300 select-none" aria-hidden="true">' . e($separator) . '</li>';
        }
    }

    // Промежуточные пункты из меню
    foreach ($path as $index => $crumb) {
        $html .= '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">';
        if (!empty($crumb['url'])) {
            $html .= '<a href="' . e(safeUrl($crumb['url'])) . '" itemprop="item" class="hover:text-[var(--primary-color)] transition-colors">';
            $html .= '<span itemprop="name">' . e($crumb['label']) . '</span></a>';
        } else {
            $html .= '<span itemprop="name">' . e($crumb['label']) . '</span>';
        }
        $html .= '<meta itemprop="position" content="' . $position++ . '" />';
        $html .= '</li>';
        $html .= '<li class="text-slate-300 select-none" aria-hidden="true">' . e($separator) . '</li>';
    }

    // Текущая страница
    if ($currentPageId !== $homeId || !empty($path)) {
        $html .= '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem" class="text-slate-800 font-medium" aria-current="page">';
        $html .= '<span itemprop="name">' . e($page['title'] ?? 'Страница') . '</span>';
        $html .= '<meta itemprop="position" content="' . $position . '" />';
        $html .= '</li>';
    }

    $html .= '</ol>';
    $html .= '</nav>';    

    // Если цепочка пустая (например, главная без корня) — не выводим ничего
    if (!$showRoot && empty($path) && $currentPageId === $homeId) {
        return '';
    }

    return $html;
}

/**
 * Проверяет, какие методы загрузки файлов из сети доступны на сервере.
 *
 * @return array ['curl' => bool, 'fopen' => bool]
 */
function get_download_environment(): array {
    return [
        'curl'  => function_exists('curl_init'),
        'fopen' => ini_get('allow_url_fopen') == '1'
    ];
}

/**
 * Регистрирует настройки плагина для внедрения в существующую секцию.
 *
 * @param array $config [
 *   'tab'      => 'colors',     // ID вкладки (секции)
 *   'position' => 'after',      // 'before' или 'after'
 *   'callback' => 'function',   // Функция, которая выведет HTML
 * ]
 * @return void
 */
function register_plugin_settings(array $config): void {
    if (!isset($GLOBALS['cms_plugin_settings'])) {
        $GLOBALS['cms_plugin_settings'] = [];
    }
    $GLOBALS['cms_plugin_settings'][] = $config;
}

/**
 * Рендерит настройки плагинов для указанной секции.
 *
 * @param string $tab      ID секции (например, 'colors')
 * @param string $position 'before' или 'after'
 * @return void
 */
function render_plugin_settings(string $tab, string $position = 'after'): void {
    if (empty($GLOBALS['cms_plugin_settings'])) {
        return;
    }
    
    foreach ($GLOBALS['cms_plugin_settings'] as $setting) {
        if (($setting['tab'] ?? '') === $tab && ($setting['position'] ?? 'after') === $position) {
            if (is_callable($setting['callback'])) {
                call_user_func($setting['callback']);
            }
        }
    }
}