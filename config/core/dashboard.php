<?php
/**
 * =========================================================================
 * Дашборд: реестр виджетов, раскладка и рендер
 * =========================================================================
 *
 * Ядро даёт реестр и оболочку карточки, плагины объявляют свои виджеты
 * фильтром `dashboard_widgets`. Раскладка (порядок и состав) хранится
 * в `config/data/dashboard.json`.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещён');
}

/**
 * Путь к файлу раскладки дашборда.
 *
 * @return string
 */
function dashboard_layout_path(): string {
    $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : APP_ROOT . DIRECTORY_SEPARATOR . 'config';

    return $configDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'dashboard.json';
}

/**
 * Рекурсивно считает размер папки в байтах.
 *
 * @param string $dir Путь к папке
 * @return int
 */
function dashboard_dir_size(string $dir): int {
    $dir = rtrim($dir, '/\\');

    if ($dir === '' || !is_dir($dir)) {
        return 0;
    }

    $size = 0;

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += (int)$file->getSize();
            }
        }
    } catch (Throwable $e) {
        return $size;
    }

    return $size;
}

/**
 * Форматирует размер для дашборда.
 *
 * @param int $bytes Размер в байтах
 * @return string
 */
function dashboard_format_size(int $bytes): string {
    if (function_exists('formatSize')) {
        return formatSize($bytes);
    }

    if ($bytes < 1024) {
        return $bytes . ' B';
    }

    $units = ['KB', 'MB', 'GB', 'TB'];
    $value = $bytes / 1024;

    foreach ($units as $unit) {
        if ($value < 1024 || $unit === 'TB') {
            return round($value, 1) . ' ' . $unit;
        }

        $value /= 1024;
    }

    return $bytes . ' B';
}

/**
 * Читает последние записи журнала действий.
 *
 * @param int $limit Количество строк
 * @return array Свежие записи сверху
 */
function dashboard_read_log(int $limit = 8): array {
    if (!defined('CMS_LOGS_DIR')) {
        return [];
    }

    $file = CMS_LOGS_DIR . 'admin.log';
    if (!is_file($file)) {
        return [];
    }

    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }

    $lines = array_slice($lines, -max(1, $limit));

    $entries = [];
    foreach ($lines as $line) {
        if (preg_match('/^\[([^\]]+)\]\s+\[([^\]]+)\]\s+\[([^\]]*)\]\s+\[([^\]]*)\]\s+([a-zA-Z0-9_\-]+):\s*(.*)$/u', $line, $m)) {
            $entries[] = [
                'time'    => $m[1],
                'level'   => $m[2],
                'user'    => $m[3],
                'ip'      => $m[4],
                'action'  => $m[5],
                'message' => $m[6],
            ];
        } else {
            $entries[] = [
                'time'    => '',
                'level'   => '',
                'user'    => '',
                'ip'      => '',
                'action'  => '',
                'message' => $line,
            ];
        }
    }

    return array_reverse($entries);
}

/**
 * Форматирует дату и время для дашборда.
 *
 * @param int $timestamp Unix timestamp
 * @return string
 */
function dashboard_datetime(int $timestamp): string {
    if ($timestamp <= 0) {
        return '—';
    }

    return date('d.m.Y H:i', $timestamp);
}

/**
 * Есть ли в админке вкладка с указанным ID.
 *
 * @param string $id ID вкладки
 * @return bool
 */
function dashboard_has_tab(string $id): bool {
    if (!function_exists('get_admin_tabs')) {
        return false;
    }

    $tabs = get_admin_tabs();

    return in_array($id, array_column($tabs['all'] ?? [], 'id'), true);
}

/**
 * Описывает виджеты ядра.
 *
 * @return array [id => описание]
 */
function dashboard_core_widgets(): array {
    return [
        'pages_summary' => [
            'title'       => 'Страницы',
            'description' => 'Всего страниц, опубликовано и черновиков',
            'icon'        => 'icon-file-text',
            'size'        => 'small',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_pages_summary',
        ],
        'leads_summary' => [
            'title'       => 'Заявки',
            'description' => 'Новые обращения и заявки за 7 дней',
            'icon'        => 'icon-inbox',
            'size'        => 'small',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_leads_summary',
        ],
        'cache_summary' => [
            'title'       => 'Кеш',
            'description' => 'Размер кеша страниц и ассетов, сброс',
            'icon'        => 'icon-database',
            'size'        => 'small',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_cache_summary',
        ],
        'disk_summary' => [
            'title'       => 'Диск',
            'description' => 'Свободное место и размер данных сайта',
            'icon'        => 'icon-hard-drive',
            'size'        => 'small',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_disk_summary',
        ],
        'pages_status' => [
            'title'       => 'Страницы по статусам',
            'description' => 'Полосы с количеством по каждому статусу',
            'icon'        => 'icon-bar-chart',
            'size'        => 'medium',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_pages_status',
        ],
        'cron_tasks' => [
            'title'       => 'Плановые задачи',
            'description' => 'Задачи, последний и следующий запуск',
            'icon'        => 'icon-clock',
            'size'        => 'medium',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_cron_tasks',
            'body_class'  => 'p-0',
        ],
        'recent_log' => [
            'title'       => 'Последние действия',
            'description' => 'Свежие записи журнала админки',
            'icon'        => 'icon-activity',
            'size'        => 'large',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_recent_log',
            'body_class'  => 'p-0',
        ],
        'system' => [
            'title'       => 'Система',
            'description' => 'Версия CMS и PHP, размеры данных и журнала',
            'icon'        => 'icon-server',
            'size'        => 'large',
            'group'       => 'Ядро',
            'default'     => true,
            'callback'    => 'dashboard_widget_system',
            'body_class'  => 'p-0',
        ],
    ];
}

/**
 * Возвращает доступные виджеты: ядро плюс зарегистрированные плагинами.
 *
 * Плагин передаёт фильтру массив:
 *   'id' => [
 *       'title', 'description', 'icon', 'size', 'group', 'default',
 *       'callback' => 'function_name' или 'file' => __DIR__ . '/widget.php',
 *       'body_class' => 'p-4',
 *   ]
 *
 * @return array [id => описание]
 */
function dashboard_available_widgets(): array {
    $widgets = dashboard_core_widgets();

    foreach ($widgets as $id => &$widget) {
        $widget['id']     = (string)$id;
        $widget['source'] = 'core';
    }
    unset($widget);

    $extra = apply_filters('dashboard_widgets', []);
    if (!is_array($extra)) {
        return $widgets;
    }

    $pluginsReal = defined('PLUGINS_DIR') ? realpath(PLUGINS_DIR) : false;

    foreach ($extra as $id => $widget) {
        if (!is_string($id) || !preg_match('/^[a-z0-9_\-]{1,64}$/', $id)) {
            continue;
        }

        if (!is_array($widget) || isset($widgets[$id])) {
            continue;
        }

        $title = trim((string)($widget['title'] ?? ''));
        if ($title === '') {
            continue;
        }

        $callback = is_string($widget['callback'] ?? null) ? $widget['callback'] : '';
        if ($callback !== '' && !is_callable($callback)) {
            $callback = '';
        }

        $file = is_string($widget['file'] ?? null) ? $widget['file'] : '';
        if ($file !== '') {
            $fileReal = realpath($file);

            if ($fileReal === false
                || $pluginsReal === false
                || stripos($fileReal, $pluginsReal) !== 0
                || !is_file($fileReal)
            ) {
                $file = '';
            } else {
                $file = $fileReal;
            }
        }

        if ($callback === '' && $file === '') {
            continue;
        }

        $size = (string)($widget['size'] ?? 'medium');
        if (!in_array($size, ['small', 'medium', 'large'], true)) {
            $size = 'medium';
        }

        $icon = (string)($widget['icon'] ?? 'icon-box');
        if (!preg_match('/^icon-[a-z0-9\-]+$/', $icon)) {
            $icon = 'icon-box';
        }

        $widgets[$id] = [
            'id'          => $id,
            'title'       => $title,
            'description' => trim((string)($widget['description'] ?? '')),
            'icon'        => $icon,
            'size'        => $size,
            'group'       => trim((string)($widget['group'] ?? 'Плагины')),
            'default'     => !empty($widget['default']),
            'callback'    => $callback,
            'file'        => $file,
            'body_class'  => (string)($widget['body_class'] ?? 'p-4'),
            'source'      => 'plugin',
        ];
    }

    return $widgets;
}

/**
 * Раскладка по умолчанию: сводные карточки, виджеты плагинов, затем блоки ядра.
 *
 * @return array Список ID
 */
function dashboard_default_layout(): array {
    $widgets = dashboard_available_widgets();
    $layout  = [];

    $summary = ['pages_summary', 'leads_summary', 'cache_summary', 'disk_summary'];
    foreach ($summary as $id) {
        if (isset($widgets[$id])) {
            $layout[] = $id;
        }
    }

    foreach ($widgets as $id => $widget) {
        if (($widget['source'] ?? '') === 'plugin' && !empty($widget['default'])) {
            $layout[] = $id;
        }
    }

    $blocks = ['pages_status', 'cron_tasks', 'recent_log', 'system'];
    foreach ($blocks as $id) {
        if (isset($widgets[$id])) {
            $layout[] = $id;
        }
    }

    return $layout;
}

/**
 * Текущая раскладка дашборда.
 *
 * @return array Список ID
 */
function dashboard_get_layout(): array {
    $path = dashboard_layout_path();

    if (!is_file($path)) {
        return dashboard_default_layout();
    }

    $data = json_decode((string)@file_get_contents($path), true);
    if (!is_array($data) || !isset($data['widgets']) || !is_array($data['widgets'])) {
        return dashboard_default_layout();
    }

    $layout = [];
    foreach ($data['widgets'] as $id) {
        if (is_string($id)
            && preg_match('/^[a-z0-9_\-]{1,64}$/', $id)
            && !in_array($id, $layout, true)
        ) {
            $layout[] = $id;
        }
    }

    return $layout;
}

/**
 * Сохраняет раскладку дашборда.
 *
 * @param array $ids Список ID в нужном порядке
 * @return bool
 */
function dashboard_save_layout(array $ids): bool {
    $clean = [];

    foreach ($ids as $id) {
        if (!is_string($id)) {
            continue;
        }

        $id = trim($id);

        if ($id === ''
            || !preg_match('/^[a-z0-9_\-]{1,64}$/', $id)
            || in_array($id, $clean, true)
        ) {
            continue;
        }

        $clean[] = $id;

        if (count($clean) >= 60) {
            break;
        }
    }

    $json = json_encode([
        'version'    => 1,
        'widgets'    => $clean,
        'updated_at' => time(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        return false;
    }

    return safeFileWrite(dashboard_layout_path(), $json);
}

/**
 * Удаляет сохранённую раскладку — дашборд вернётся к набору по умолчанию.
 *
 * @return bool
 */
function dashboard_reset_layout(): bool {
    $path = dashboard_layout_path();

    if (!is_file($path)) {
        return true;
    }

    return @unlink($path);
}

/**
 * HTML-класс сетки для размера виджета.
 *
 * @param string $size small | medium | large
 * @return string
 */
function dashboard_widget_size_class(string $size): string {
    if ($size === 'small') {
        return 'md:col-span-1 xl:col-span-1';
    }

    if ($size === 'large') {
        return 'md:col-span-2 xl:col-span-4';
    }

    return 'md:col-span-2 xl:col-span-2';
}

/**
 * Тело виджета: колбэк или файл плагина.
 *
 * @param array $widget Описание виджета
 * @return string HTML
 */
function dashboard_widget_body(array $widget): string {
    try {
        if (!empty($widget['callback']) && is_callable($widget['callback'])) {
            $body = call_user_func($widget['callback']);

            return is_string($body) ? $body : '';
        }

        if (!empty($widget['file']) && is_file($widget['file'])) {
            $dashboardWidget = $widget;

            ob_start();
            include $widget['file'];

            return (string)ob_get_clean();
        }
    } catch (Throwable $e) {
        return '<div class="text-xs text-rose-600">Виджет недоступен.</div>';
    }

    return '';
}

/**
 * Рендерит карточку виджета.
 *
 * @param array $widget    Описание виджета
 * @param bool  $removable Показывать кнопку «убрать»
 * @return string HTML
 */
function dashboard_render_widget(array $widget, bool $removable = true): string {
    $id        = (string)($widget['id'] ?? '');
    $bodyClass = (string)($widget['body_class'] ?? 'p-4');

    $remove = '';
    if ($removable && $id !== '') {
        $remove = '<button type="button" data-dashboard-remove="' . e($id) . '"'
                . ' class="w-7 h-7 rounded-lg flex items-center justify-center text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"'
                . ' title="Убрать с дашборда" aria-label="Убрать виджет «' . e((string)($widget['title'] ?? '')) . '»">'
                . '<span class="icon-x text-sm"></span></button>';
    }

    return '<section class="bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden '
         . dashboard_widget_size_class((string)($widget['size'] ?? 'medium')) . '"'
         . ' data-dashboard-card="' . e($id) . '">'
         . '<div class="flex items-center justify-between gap-2 px-4 py-3 border-b border-slate-100">'
         . '<h2 class="text-sm font-bold text-slate-700 flex items-center gap-2 min-w-0">'
         . '<span class="' . e((string)($widget['icon'] ?? 'icon-box')) . ' text-slate-400"></span>'
         . '<span class="truncate">' . e((string)($widget['title'] ?? '')) . '</span></h2>'
         . $remove
         . '</div>'
         . '<div class="' . e($bodyClass) . '">' . dashboard_widget_body($widget) . '</div>'
         . '</section>';
}

/**
 * Рендерит строку виджета для модалки настройки.
 *
 * @param array $widget Описание виджета
 * @return string HTML
 */
function dashboard_render_widget_row(array $widget): string {
    $id     = (string)($widget['id'] ?? '');
    $desc   = (string)($widget['description'] ?? '');
    $group  = (string)($widget['group'] ?? '');
    $icon   = (string)($widget['icon'] ?? 'icon-box');
    $title  = (string)($widget['title'] ?? '');

    $button = 'w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 bg-white text-slate-500 hover:bg-slate-50 transition-colors cursor-pointer';

    return '<div class="js-dashboard-widget-row flex items-center gap-3 p-3 border border-slate-200 rounded-xl bg-white"'
         . ' data-widget-id="' . e($id) . '">'
         . '<span class="' . e($icon) . ' text-slate-400"></span>'
         . '<div class="min-w-0 flex-1">'
         . '<div class="flex items-center gap-2">'
         . '<span class="text-xs font-bold text-slate-700 truncate">' . e($title) . '</span>'
         . ($group !== '' ? '<span class="text-[9px] font-bold uppercase tracking-wider text-slate-400">' . e($group) . '</span>' : '')
         . '</div>'
         . ($desc !== '' ? '<div class="text-[10px] text-slate-400 truncate">' . e($desc) . '</div>' : '')
         . '</div>'
         . '<div class="js-dashboard-current-actions flex items-center gap-1">'
         . '<button type="button" class="js-dashboard-up ' . $button . '" title="Выше" aria-label="Поднять виджет «' . e($title) . '»">'
         . '<span class="icon-chevron-up text-sm"></span></button>'
         . '<button type="button" class="js-dashboard-down ' . $button . '" title="Ниже" aria-label="Опустить виджет «' . e($title) . '»">'
         . '<span class="icon-chevron-down text-sm"></span></button>'
         . '<button type="button" class="js-dashboard-remove ' . $button . ' hover:!text-rose-600 hover:!bg-rose-50" title="Убрать" aria-label="Убрать виджет «' . e($title) . '»">'
         . '<span class="icon-x text-sm"></span></button>'
         . '</div>'
         . '<div class="js-dashboard-add-actions hidden">'
         . '<button type="button" class="js-dashboard-add px-3 py-1.5 rounded-lg bg-[var(--primary-color)] text-white text-[10px] font-bold hover:bg-[var(--primary-dark)] transition-colors cursor-pointer">Добавить</button>'
         . '</div>'
         . '</div>';
}

/**
 * Виджет «Страницы»: всего, опубликовано, черновики.
 *
 * @return string
 */
function dashboard_widget_pages_summary(): string {
    $counts = getPagesStatusCounts();

    return '<a href="?tab=pages" class="block group">'
         . '<div class="text-3xl font-black text-slate-800 group-hover:text-[var(--primary-color)] transition-colors">'
         . (int)$counts['all'] . '</div>'
         . '<div class="text-[11px] text-slate-400 mt-1">'
         . 'Опубликовано: ' . (int)$counts['published'] . ', черновиков: ' . (int)$counts['draft']
         . '</div></a>';
}

/**
 * Виджет «Заявки»: новые и за 7 дней.
 *
 * @return string
 */
function dashboard_widget_leads_summary(): string {
    $leads = function_exists('lead_all') ? lead_all() : [];
    $new   = 0;
    $week  = 0;
    $weekAgo = time() - 7 * 86400;

    foreach ($leads as $lead) {
        if (!is_array($lead)) {
            continue;
        }

        if ((string)($lead['status'] ?? 'new') === 'new') {
            $new++;
        }

        if ((int)($lead['created_at'] ?? 0) >= $weekAgo) {
            $week++;
        }
    }

    $html = '<div class="text-3xl font-black text-slate-800">' . $new . '</div>'
          . '<div class="text-[11px] text-slate-400 mt-1">Новых. За 7 дней: ' . $week;

    if (dashboard_has_tab('leads')) {
        $html .= ' · <a href="?tab=leads" class="font-bold text-[var(--primary-color)] hover:underline">Открыть</a>';
    }

    return $html . '</div>';
}

/**
 * Виджет «Кеш»: размер страниц и ассетов, сброс.
 *
 * @return string
 */
function dashboard_widget_cache_summary(): string {
    $pages  = dashboard_dir_size(APP_ROOT . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'pages');
    $assets = dashboard_dir_size(APP_ROOT . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'assets');

    return '<div class="text-3xl font-black text-slate-800" id="dashboard-cache-size">'
         . e(dashboard_format_size($pages)) . '</div>'
         . '<div class="flex items-center justify-between gap-2 mt-1">'
         . '<span class="text-[11px] text-slate-400">Ассеты: <span id="dashboard-cache-assets">'
         . e(dashboard_format_size($assets)) . '</span></span>'
         . '<button type="button" onclick="window.dashboardClearCache()"'
         . ' class="text-[10px] font-bold text-rose-600 hover:text-rose-800 transition-colors cursor-pointer">'
         . 'Сбросить</button></div>';
}

/**
 * Виджет «Диск»: свободное место и размер данных.
 *
 * @return string
 */
function dashboard_widget_disk_summary(): string {
    $free  = @disk_free_space(APP_ROOT);
    $total = @disk_total_space(APP_ROOT);

    $free  = ($free === false) ? 0 : (int)$free;
    $total = ($total === false) ? 0 : (int)$total;
    $data  = dashboard_dir_size(DATA_DIR);

    return '<div class="text-3xl font-black text-slate-800">' . e(dashboard_format_size($free)) . '</div>'
         . '<div class="text-[11px] text-slate-400 mt-1">'
         . 'Свободно' . ($total > 0 ? ' из ' . e(dashboard_format_size($total)) : '') . '. '
         . 'Данные сайта: ' . e(dashboard_format_size($data))
         . '</div>';
}

/**
 * Виджет «Страницы по статусам».
 *
 * @return string
 */
function dashboard_widget_pages_status(): string {
    $counts = getPagesStatusCounts();

    $rows = [
        'published' => ['label' => 'Опубликованы',  'class' => 'bg-emerald-500'],
        'draft'     => ['label' => 'Черновики',     'class' => 'bg-amber-500'],
        'scheduled' => ['label' => 'Запланированы', 'class' => 'bg-blue-500'],
        'archived'  => ['label' => 'Сняты',         'class' => 'bg-slate-400'],
    ];

    $max = max(
        1,
        (int)$counts['published'],
        (int)$counts['draft'],
        (int)$counts['scheduled'],
        (int)$counts['archived']
    );

    $html = '<div class="space-y-3">';

    foreach ($rows as $key => $row) {
        $count = (int)($counts[$key] ?? 0);
        $width = (int)round($count / $max * 100);

        $html .= '<a href="?tab=pages&amp;status=' . urlencode($key) . '" class="block group">'
               . '<div class="flex items-center justify-between text-xs mb-1">'
               . '<span class="font-semibold text-slate-600 group-hover:text-slate-900">' . e($row['label']) . '</span>'
               . '<span class="font-bold text-slate-700">' . $count . '</span></div>'
               . '<div class="h-2 rounded-full bg-slate-100 overflow-hidden">'
               . '<div class="h-2 rounded-full ' . e($row['class']) . '" style="width: ' . $width . '%"></div>'
               . '</div></a>';
    }

    return $html . '</div>';
}

/**
 * Виджет «Плановые задачи».
 *
 * @return string
 */
function dashboard_widget_cron_tasks(): string {
    $tasks = function_exists('get_cron_tasks') ? get_cron_tasks() : [];

    if (empty($tasks)) {
        return '<div class="px-4 py-6 text-center text-xs text-slate-400">Задачи не зарегистрированы.</div>';
    }

    $html = '<div class="divide-y divide-slate-100">';

    foreach ($tasks as $task) {
        $id       = (string)($task['id'] ?? '');
        $lastRun  = function_exists('get_cron_last_run') ? (int)get_cron_last_run($id) : 0;
        $interval = (int)($task['interval'] ?? 0);
        $enabled  = !empty($task['enabled']);
        $nextRun  = ($lastRun > 0 && $interval > 0) ? $lastRun + $interval : 0;
        $overdue  = ($enabled && $nextRun > 0 && $nextRun < time());

        $html .= '<div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2">'
               . '<div class="min-w-0">'
               . '<div class="text-xs font-semibold text-slate-700 truncate">'
               . e((string)($task['label'] ?? $id)) . '</div>'
               . '<div class="text-[10px] text-slate-400 mt-0.5">'
               . 'Интервал: ' . ($interval > 0 ? (int)round($interval / 60) . ' мин' : 'ручной запуск')
               . (!empty($task['virtual']) ? ' · виртуальный' : '')
               . '</div></div>'
               . '<div class="text-right text-[10px] whitespace-nowrap">';

        if (!$enabled) {
            $html .= '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-bold">выключена</span>';
        } else {
            $html .= '<div class="text-slate-500">Последний: ' . e(dashboard_datetime($lastRun)) . '</div>';

            if ($nextRun > 0) {
                $html .= '<div class="' . ($overdue ? 'text-amber-600 font-bold' : 'text-slate-400') . '">'
                       . 'Следующий: ' . e(dashboard_datetime($nextRun)) . '</div>';
            }
        }

        $html .= '</div></div>';
    }

    return $html . '</div>';
}

/**
 * Виджет «Последние действия».
 *
 * @return string
 */
function dashboard_widget_recent_log(): string {
    $entries = dashboard_read_log(6);

    if (empty($entries)) {
        return '<div class="px-4 py-6 text-center text-xs text-slate-400">Записей пока нет.</div>';
    }

    $labels = function_exists('get_log_actions') ? get_log_actions() : [];
    $levels = [
        'INFO'    => 'bg-emerald-50 text-emerald-700',
        'WARNING' => 'bg-amber-50 text-amber-700',
        'ERROR'   => 'bg-rose-50 text-rose-700',
    ];

    $html = '<div class="divide-y divide-slate-100">';

    foreach ($entries as $entry) {
        $level       = (string)($entry['level'] ?? '');
        $levelClass  = $levels[$level] ?? 'bg-slate-100 text-slate-600';
        $actionLabel = $labels[$entry['action']] ?? (string)$entry['action'];

        $html .= '<div class="px-4 py-2.5 flex flex-wrap items-start gap-x-3 gap-y-1 text-xs">'
               . '<span class="text-[10px] font-mono text-slate-400 whitespace-nowrap">' . e((string)$entry['time']) . '</span>'
               . '<span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase ' . e($levelClass) . '">' . e($level) . '</span>'
               . '<span class="font-semibold text-slate-600">' . e((string)$actionLabel) . '</span>'
               . '<span class="text-slate-500 min-w-0 break-words">' . e((string)$entry['message']) . '</span>'
               . '</div>';
    }

    return $html . '</div>';
}

/**
 * Виджет «Система».
 *
 * @return string
 */
function dashboard_widget_system(): string {
    $logFile = (defined('CMS_LOGS_DIR') && is_file(CMS_LOGS_DIR . 'admin.log'))
        ? (int)filesize(CMS_LOGS_DIR . 'admin.log')
        : 0;

    $items = [
        ['label' => 'CMS',          'value' => defined('CMS_VERSION') ? CMS_VERSION : '—'],
        ['label' => 'PHP',          'value' => PHP_VERSION],
        ['label' => 'Данные сайта', 'value' => dashboard_format_size(dashboard_dir_size(DATA_DIR))],
        ['label' => 'Журнал',       'value' => dashboard_format_size($logFile)],
    ];

    $html = '<div class="grid grid-cols-2 sm:grid-cols-4 divide-x divide-slate-100">';

    foreach ($items as $item) {
        $html .= '<div class="p-4">'
               . '<div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">' . e($item['label']) . '</div>'
               . '<div class="text-sm font-bold text-slate-700 mt-1">' . e((string)$item['value']) . '</div>'
               . '</div>';
    }

    return $html . '</div>';
}
