<?php
/**
 * Поиск по админке (Ctrl+K): страницы, настройки, действия и вкладки.
 *
 * Логика только читает данные: страницы из data/pages/, секции настроек
 * из settings.json и get_plugin_sections(), вкладки из get_admin_tabs().
 * Настройки, плагины и модули не изменяются.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

// В AJAX-запросе admin_menu.php ещё не подключён — вкладки берём отсюда.
require_once __DIR__ . '/admin_menu.php';

/**
 * Приводит строку к виду для сравнения: обрезает пробелы и нижний регистр.
 *
 * @param string $value Исходная строка
 * @return string
 */
function admin_search_normalize(string $value): string {
    $value = trim($value);

    return mb_strtolower($value, 'UTF-8');
}

/**
 * Оценивает совпадение запроса с набором полей.
 *
 * Чем меньше балл, тем выше результат: точное совпадение — 0,
 * начало строки — 1, вхождение внутри — 10.
 *
 * @param string $needle Нормализованный запрос
 * @param array $fields Поля для сравнения
 * @return int|null Балл или null, если совпадений нет
 */
function admin_search_score(string $needle, array $fields): ?int {
    $best = null;

    foreach ($fields as $field) {
        $value = admin_search_normalize((string)$field);

        if ($value === '') {
            continue;
        }

        if ($value === $needle) {
            $score = 0;
        } elseif (strpos($value, $needle) === 0) {
            $score = 1;
        } elseif (strpos($value, $needle) !== false) {
            $score = 10;
        } else {
            continue;
        }

        if ($best === null || $score < $best) {
            $best = $score;
        }
    }

    return $best;
}

/**
 * Ключи, которые не считаются текстом страницы.
 *
 * Технические поля модулей (классы, ссылки, цвета, размеры) в поиск
 * по содержимому не попадают: иначе запрос «flex» находил бы любую страницу.
 *
 * @return array
 */
function admin_search_skip_keys(): array {
    return [
        'id', 'slug', 'type', 'class', 'style', 'src', 'href', 'url', 'link',
        'icon', 'color', 'background', 'bg', 'image', 'img', 'video', 'file',
        'alt', 'target', 'rel', 'width', 'height', 'size', 'font', 'align',
        'layout', 'column', 'columns', 'padding', 'margin', 'border', 'radius',
        'shadow', 'effect', 'animation', 'position', 'order', 'status',
        'template', 'preview_token', 'history_key', 'publish_at', 'unpublish_at',
        'show_header', 'show_footer', 'meta',
    ];
}

/**
 * Рекурсивно собирает текстовые значения из данных страницы.
 *
 * @param mixed $value Значение любого типа
 * @param array $parts Накопитель текстовых фрагментов
 * @param array $skip Ключи, которые пропускаются
 * @param int $depth Текущая глубина вложенности
 * @return void
 */
function admin_search_collect_text($value, array &$parts, array $skip, int $depth = 0): void {
    if ($depth > 12) {
        return;
    }

    if (is_string($value)) {
        $text = strip_tags($value);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        if ($text !== '') {
            $parts[] = mb_substr($text, 0, 5000, 'UTF-8');
        }

        return;
    }

    if (!is_array($value)) {
        return;
    }

    foreach ($value as $key => $item) {
        if (is_string($key) && in_array($key, $skip, true)) {
            continue;
        }

        admin_search_collect_text($item, $parts, $skip, $depth + 1);
    }
}

/**
 * Собирает текст страницы для поиска по содержимому.
 *
 * @param array $page Данные страницы из data/pages/
 * @return string
 */
function admin_search_page_text(array $page): string {
    $parts = [];

    $meta = is_array($page['meta'] ?? null) ? $page['meta'] : [];
    foreach (['description', 'keywords'] as $key) {
        if (!empty($meta[$key]) && is_string($meta[$key])) {
            $parts[] = $meta[$key];
        }
    }

    $skip = admin_search_skip_keys();
    if (!empty($page['rows'])) {
        admin_search_collect_text($page['rows'], $parts, $skip);
    }

    $text = trim((string)preg_replace('/\s+/u', ' ', implode(' ', $parts)));

    return mb_substr($text, 0, 20000, 'UTF-8');
}

/**
 * Вырезает фрагмент текста вокруг найденного слова.
 *
 * @param string $text Текст страницы
 * @param string $needle Нормализованный запрос
 * @param int $length Длина фрагмента
 * @return string Сниппет или пустая строка
 */
function admin_search_snippet(string $text, string $needle, int $length = 140): string {
    if ($text === '' || $needle === '') {
        return '';
    }

    $haystack = mb_strtolower($text, 'UTF-8');
    $position = mb_strpos($haystack, $needle);

    if ($position === false) {
        return '';
    }

    $start = max(0, $position - 45);
    $slice = mb_substr($text, $start, $length, 'UTF-8');
    $slice = trim((string)preg_replace('/\s+/u', ' ', $slice));

    if ($slice === '') {
        return '';
    }

    $prefix = $start > 0 ? '… ' : '';
    $suffix = ($start + $length) < mb_strlen($text, 'UTF-8') ? ' …' : '';

    return $prefix . $slice . $suffix;
}

/**
 * Возвращает элементы-страницы.
 *
 * @param string $needle Нормализованный запрос
 * @return array
 */
function admin_search_page_items(string $needle): array {
    $pagesDir = DATA_DIR . 'pages/';

    if (!is_dir($pagesDir)) {
        return [];
    }

    $items = [];
    $files = glob($pagesDir . '*.json');

    if (!is_array($files)) {
        return [];
    }

    foreach ($files as $file) {
        $page = _jsonToArray($file);
        $id = (string)($page['id'] ?? '');

        if ($id === '') {
            continue;
        }

        $title = (string)($page['title'] ?? '');
        $slug = (string)($page['slug'] ?? '');
        $status = (string)($page['status'] ?? 'draft');
        $text = admin_search_page_text($page);

        $score = admin_search_score($needle, [$title, $slug, $id]);

        if ($score === null) {
            // Заголовок, адрес и ID не совпали — проверяем текст страницы.
            $score = admin_search_score($needle, [$text]);

            if ($score === null) {
                continue;
            }
        }

        $displayTitle = $title !== '' ? $title : $id;
        $subtitle = '/' . ($slug !== '' ? $slug : $id);

        if ($id !== $slug) {
            $subtitle .= ' · ' . $id;
        }

        $items[] = [
            'type'        => 'page',
            'title'       => $displayTitle,
            'subtitle'    => $subtitle,
            'snippet'     => admin_search_snippet($text, $needle),
            'url'         => 'index.php?tab=pages&action=edit&id=' . urlencode($id),
            'icon'        => 'icon-file-text',
            'status'      => $status,
            '_score'      => $score,
            '_type'       => 0,
            '_sort_title' => admin_search_normalize($displayTitle),
        ];
    }

    return $items;
}

/**
 * Возвращает секции настроек сайта для поиска.
 *
 * Порядок и скрытие секций задаются в settings.json, поэтому ссылки
 * на скрытые секции не выдаются: их всё равно нет на странице.
 *
 * @param string $needle Нормализованный запрос
 * @return array
 */
function admin_search_settings_items(string $needle): array {
    $sections = [
        'contacts' => ['Контактная информация', ['контакты', 'телефон', 'адрес', 'email', 'почта']],
        'mail'     => ['Почта (SMTP)', ['почта', 'письма', 'отправка', 'smtp', 'хост', 'порт', 'пароль']],
        'visual'   => ['Визуальные элементы', ['визуальные', 'отступы', 'контейнер', 'ширина', 'стиль']],
        'colors'   => ['Цветовая схема', ['цвета', 'палитра', 'тема', 'оформление', 'primary']],
        'header'   => ['Настройки хедера', ['шапка', 'хедер', 'логотип', 'меню']],
        'footer'   => ['Настройки футера', ['подвал', 'футер', 'копирайт']],
        'seo'      => ['SEO настройки', ['seo', 'мета', 'title', 'description', 'robots', 'индексация']],
        'og'       => ['Open Graph & Twitter', ['open graph', 'og', 'twitter', 'превью', 'карточка']],
        'social'   => ['Социальные сети', ['соцсети', 'вконтакте', 'telegram', 'youtube', 'instagram']],
        'assets'   => ['Минификация', ['минификация', 'css', 'js', 'сжатие', 'объединение']],
        'cache'    => ['Кеширование страниц', ['кеш', 'кеширование', 'ttl', 'скорость', 'производительность']],
        'custom'   => ['Произвольный код', ['произвольный код', 'скрипты', 'аналитика', 'head', 'body']],
    ];

    $hidden = [];
    if (function_exists('getSettingsData')) {
        $settings = getSettingsData();
        $savedHidden = $settings['config_sections_hidden'] ?? [];
        $hidden = is_array($savedHidden) ? $savedHidden : [];
    }

    $items = [];

    foreach ($sections as $id => $data) {
        if (in_array($id, $hidden, true)) {
            continue;
        }

        $title = $data[0];
        $keywords = $data[1];
        $score = admin_search_score($needle, array_merge([$title, $id], $keywords));

        if ($score === null) {
            continue;
        }

        $items[] = [
            'type'        => 'setting',
            'title'       => $title,
            'subtitle'    => 'Настройки сайта',
            'snippet'     => '',
            'url'         => 'index.php?tab=config_vars#section-' . urlencode($id),
            'icon'        => 'icon-settings',
            'status'      => '',
            '_score'      => $score,
            '_type'       => 1,
            '_sort_title' => admin_search_normalize($title),
        ];
    }

    // Секции плагинов: ищем по названию и ID.
    if (function_exists('get_plugin_sections')) {
        foreach (get_plugin_sections() as $id => $section) {
            $id = (string)$id;

            if ($id === '' || in_array($id, $hidden, true)) {
                continue;
            }

            $title = (string)($section['title'] ?? $id);
            $score = admin_search_score($needle, [$title, $id]);

            if ($score === null) {
                continue;
            }

            $items[] = [
                'type'        => 'setting',
                'title'       => $title,
                'subtitle'    => 'Настройки сайта · плагин',
                'snippet'     => '',
                'url'         => 'index.php?tab=config_vars#section-' . urlencode($id),
                'icon'        => 'icon-settings',
                'status'      => '',
                '_score'      => $score,
                '_type'       => 1,
                '_sort_title' => admin_search_normalize($title),
            ];
        }
    }

    return $items;
}

/**
 * Возвращает быстрые действия админки.
 *
 * Действия только ведут на нужную страницу: палитра не выполняет
 * никаких операций и не меняет данные.
 *
 * @param string $needle Нормализованный запрос
 * @return array
 */
function admin_search_action_items(string $needle): array {
    $actions = [
        [
            'id'       => 'create_page',
            'title'    => 'Создать страницу',
            'keywords' => ['новая страница', 'добавить страницу', 'create page'],
            'url'      => 'index.php?tab=pages&action=create',
            'icon'     => 'icon-plus',
            'target'   => '',
        ],
        [
            'id'       => 'create_menu',
            'title'    => 'Создать пункт меню',
            'keywords' => ['меню', 'навигация', 'добавить пункт', 'create menu'],
            'url'      => 'index.php?tab=menu&action=create',
            'icon'     => 'icon-menu',
            'target'   => '',
        ],
        [
            'id'       => 'open_site',
            'title'    => 'Открыть сайт',
            'keywords' => ['сайт', 'фронт', 'просмотр', 'open site'],
            'url'      => '../',
            'icon'     => 'icon-external-link',
            'target'   => '_blank',
        ],
    ];

    if (function_exists('apply_filters')) {
        $filtered = apply_filters('admin_search_actions', $actions);

        if (is_array($filtered)) {
            $actions = $filtered;
        }
    }

    $items = [];

    foreach ($actions as $action) {
        if (!is_array($action)) {
            continue;
        }

        $title = (string)($action['title'] ?? '');
        $url = (string)($action['url'] ?? '');
        $keywords = is_array($action['keywords'] ?? null) ? $action['keywords'] : [];

        if ($title === '' || $url === '') {
            continue;
        }

        $score = admin_search_score($needle, array_merge([$title], $keywords));

        if ($score === null) {
            continue;
        }

        $items[] = [
            'type'        => 'action',
            'title'       => $title,
            'subtitle'    => 'Быстрое действие',
            'snippet'     => '',
            'url'         => $url,
            'icon'        => (string)($action['icon'] ?? 'icon-zap'),
            'status'      => '',
            'target'      => (string)($action['target'] ?? ''),
            '_score'      => $score,
            '_type'       => 2,
            '_sort_title' => admin_search_normalize($title),
        ];
    }

    return $items;
}

/**
 * Возвращает вкладки админки.
 *
 * @param string $needle Нормализованный запрос
 * @return array
 */
function admin_search_tab_items(string $needle): array {
    if (!function_exists('get_admin_tabs')) {
        return [];
    }

    $items = [];
    $tabs = get_admin_tabs();

    foreach (($tabs['all'] ?? []) as $tab) {
        $id = (string)($tab['id'] ?? '');
        $title = (string)($tab['title'] ?? '');

        if ($id === '' || $title === '') {
            continue;
        }

        $score = admin_search_score($needle, [$title, $id]);

        if ($score === null) {
            continue;
        }

        $items[] = [
            'type'        => 'tab',
            'title'       => $title,
            'subtitle'    => 'Вкладка админки',
            'snippet'     => '',
            'url'         => 'index.php?tab=' . urlencode($id),
            'icon'        => is_string($tab['icon'] ?? null) ? $tab['icon'] : 'icon-square',
            'status'      => '',
            '_score'      => $score,
            '_type'       => 3,
            '_sort_title' => admin_search_normalize($title),
        ];
    }

    return $items;
}

/**
 * Ищет страницы, настройки, действия и вкладки по запросу.
 *
 * @param string $query Строка поиска
 * @param int $limit Максимальное число результатов
 * @return array Список элементов: type, title, subtitle, snippet, url, icon, status
 */
function admin_search_items(string $query, int $limit = 15): array {
    $needle = admin_search_normalize($query);

    if ($needle === '' || $limit < 1) {
        return [];
    }

    $items = array_merge(
        admin_search_page_items($needle),
        admin_search_settings_items($needle),
        admin_search_action_items($needle),
        admin_search_tab_items($needle)
    );

    // Плагины могут добавить свои элементы.
    if (function_exists('apply_filters')) {
        $filtered = apply_filters('admin_search_items', $items, $query);

        if (is_array($filtered)) {
            $items = $filtered;
        }
    }

    usort($items, function (array $a, array $b): int {
        if ($a['_score'] !== $b['_score']) {
            return $a['_score'] <=> $b['_score'];
        }

        if ($a['_type'] !== $b['_type']) {
            return $a['_type'] <=> $b['_type'];
        }

        return strcmp($a['_sort_title'], $b['_sort_title']);
    });

    $items = array_slice($items, 0, $limit);

    // Служебные поля наружу не отдаём.
    foreach ($items as &$item) {
        unset($item['_score'], $item['_type'], $item['_sort_title']);
    }
    unset($item);

    return $items;
}

/**
 * Обрабатывает AJAX-запрос поиска и отдаёт JSON.
 *
 * @return void
 */
function handle_admin_search(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');

    if (empty($_SESSION['admin_auth'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'items' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $query = trim((string)($_GET['q'] ?? ''));

    // Защита от гигантских запросов: больше 100 символов не ищем.
    $query = mb_substr($query, 0, 100, 'UTF-8');

    if ($query === '') {
        echo json_encode(['ok' => true, 'items' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $items = admin_search_items($query);

    echo json_encode(
        ['ok' => true, 'items' => $items],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}
