<?php
/**
 * Формирование меню админки (вкладок)
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

/**
 * Возвращает файл страницы вкладки, зарегистрированной плагином.
 *
 * Обычная вкладка плагина берётся из config/plugins/{id}/admin-page.php.
 * Если у плагина несколько вкладок, лишние регистрируются через
 * add_admin_tab() с пятым аргументом — путём к своему файлу.
 *
 * @param string $id ID вкладки
 * @return string|null Абсолютный путь или null
 */
function get_admin_tab_page(string $id): ?string {
    $realPlugins = defined('PLUGINS_DIR') ? realpath(PLUGINS_DIR) : false;

    if ($realPlugins === false) {
        return null;
    }

    foreach (($GLOBALS['cms_admin_tabs'] ?? []) as $tab) {
        if ((string)($tab['id'] ?? '') !== $id || empty($tab['page'])) {
            continue;
        }

        $realFile = realpath((string)$tab['page']);

        // Файл обязан лежать внутри папки плагинов: иначе вкладка могла бы
        // подключить произвольный PHP-файл сайта.
        if ($realFile !== false
            && is_file($realFile)
            && strpos($realFile, $realPlugins . DIRECTORY_SEPARATOR) === 0) {
            return $realFile;
        }
    }

    return null;
}

/**
 * Возвращает ID плагина, которому принадлежит вкладка.
 *
 * Обычная вкладка называется так же, как плагин. У дополнительной вкладки
 * ID свой, а файл страницы лежит в папке плагина — по нему и определяем
 * владельца, чтобы кнопка «Справка» вела на README этого плагина.
 *
 * @param string $id ID вкладки
 * @return string ID плагина
 */
function get_admin_tab_plugin_id(string $id): string {
    $realPlugins = defined('PLUGINS_DIR') ? realpath(PLUGINS_DIR) : false;

    if ($realPlugins === false) {
        return $id;
    }

    foreach (($GLOBALS['cms_admin_tabs'] ?? []) as $tab) {
        if ((string)($tab['id'] ?? '') !== $id || empty($tab['page'])) {
            continue;
        }

        $realFile = realpath((string)$tab['page']);
        $prefix   = $realPlugins . DIRECTORY_SEPARATOR;

        if ($realFile === false
            || !is_file($realFile)
            || strpos($realFile, $prefix) !== 0) {
            continue;
        }

        $relative = substr($realFile, strlen($prefix));
        $parts    = explode(DIRECTORY_SEPARATOR, $relative);
        $pluginId = (string)($parts[0] ?? '');

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $pluginId)) {
            return $pluginId;
        }
    }

    return $id;
}

/**
 * Возвращает массив вкладок для сайдбара.
 *
 * @return array [
 *   'modules' => [...],
 *   'system'  => [...],
 *   'all'     => [...]
 * ]
 */
function get_admin_tabs(): array {
    $modulesTabs = [];
    $systemTabs  = [];

    // Группа 1: Модули сайта
    $modulesTabs[] = ['id' => 'dashboard', 'title' => 'Дашборд', 'icon' => 'icon-layout-dashboard', 'visible' => true];
    $modulesTabs[] = ['id' => 'config_vars', 'title' => 'Настройки сайта', 'icon' => 'icon-settings', 'visible' => true];
    $modulesTabs[] = ['id' => 'pages', 'title' => 'Страницы', 'icon' => 'icon-file-text', 'visible' => true];
    $modulesTabs[] = ['id' => 'modules', 'title' => 'Управление модулями', 'icon' => 'icon-box', 'visible' => true];
    $modulesTabs[] = ['id' => 'menu', 'title' => 'Меню сайта', 'icon' => 'icon-menu', 'visible' => true];
    $modulesTabs[] = ['id' => 'overrides', 'title' => 'Переопределения', 'icon' => 'icon-code', 'visible' => true];
    
    // Группа 2: Управление системой
    $systemTabs[] = ['id' => 'plugins', 'title' => 'Плагины', 'icon' => 'icon-puzzle'];
    $systemTabs[] = ['id' => 'security', 'title' => 'Безопасность', 'icon' => 'icon-shield'];
    $systemTabs[] = ['id' => 'docs', 'title' => 'Документация', 'icon' => 'icon-book-open'];

    // Добавляем вкладки от плагинов
    if (!empty($GLOBALS['cms_admin_tabs'])) {
        foreach ($GLOBALS['cms_admin_tabs'] as $pluginTab) {
            if (($pluginTab['group'] ?? 'system') === 'modules') {
                $modulesTabs[] = $pluginTab;
            } else {
                $systemTabs[] = $pluginTab;
            }
        }
    }

    $allTabs = array_merge($modulesTabs, $systemTabs);

    return [
        'modules' => $modulesTabs,
        'system'  => $systemTabs,
        'all'     => $allTabs
    ];
}