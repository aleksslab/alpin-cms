<?php
/**
 * Переопределения файлов ядра.
 *
 * Пользовательские копии шаблонов, хедеров, футеров, модулей и страницы 404
 * лежат в `data/overrides/` и повторяют путь файла ядра. Обновление ядра эту
 * папку не трогает (мастер обновления пропускает `data/overrides/`).
 *
 * Приоритет при подключении: `data/overrides/{путь}` → файл ядра.
 * Список в админке строится по фактическим файлам, поэтому переопределения,
 * созданные вручную по FTP, видны без регистрации.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

/**
 * Корень переопределений с завершающим разделителем.
 *
 * @return string
 */
function overrides_root(): string {
    return DATA_DIR . 'overrides' . DIRECTORY_SEPARATOR;
}

/**
 * Нормализует относительный путь.
 *
 * @param string $relative Путь относительно корня сайта
 * @return string Путь в стиле `/`; '' — недопустимый
 */
function overrides_normalize(string $relative): string {
    $relative = str_replace('\\', '/', trim($relative));
    $relative = ltrim($relative, '/');

    if ($relative === ''
        || strpos($relative, '..') !== false
        || strpos($relative, "\0") !== false
        || !preg_match('#^[A-Za-z0-9_\-./]+$#', $relative)) {
        return '';
    }

    return $relative;
}

/**
 * Разрешён ли путь для переопределения.
 *
 * Только шаблоны страниц, хедеры, футеры, модули и страница 404.
 * `base.php`, `maintenance.php` и служебные файлы не переопределяются.
 *
 * @param string $relative Путь относительно корня сайта
 * @return bool
 */
function overrides_allowed(string $relative): bool {
    $relative = overrides_normalize($relative);
    if ($relative === '') {
        return false;
    }

    if ($relative === 'templates/404.php') {
        return true;
    }

    if (preg_match('#^templates/[a-z0-9_\-]+\.php$#', $relative)) {
        return !in_array(basename($relative), ['base.php', '404.php', 'maintenance.php'], true);
    }

    if (preg_match('#^templates/headers/[a-z0-9_\-]+/header\.php$#', $relative)
        || preg_match('#^templates/footers/[a-z0-9_\-]+/footer\.php$#', $relative)) {
        return true;
    }

    if (preg_match('#^modules/[a-z0-9_\-]+\.php$#', $relative)) {
        return true;
    }

    return false;
}

/**
 * Абсолютный путь файла переопределения.
 *
 * @param string $relative Путь относительно корня сайта
 * @return string
 */
function overrides_abs(string $relative): string {
    return overrides_root() . str_replace('/', DIRECTORY_SEPARATOR, $relative);
}

/**
 * Есть ли файл переопределения.
 *
 * @param string $relative Путь относительно корня сайта
 * @return bool
 */
function override_exists(string $relative): bool {
    $relative = overrides_normalize($relative);

    return $relative !== '' && is_file(overrides_abs($relative));
}

/**
 * Путь для подключения: override, если есть, иначе файл ядра.
 *
 * @param string $relative Путь относительно корня сайта
 * @return string Абсолютный путь; '' — недопустимый путь
 */
function override_path(string $relative): string {
    $relative = overrides_normalize($relative);
    if ($relative === '') {
        return '';
    }

    if (override_exists($relative)) {
        return overrides_abs($relative);
    }

    return APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
}

/**
 * Есть ли папка варианта (хедер/футер) в ядре или в переопределениях.
 *
 * @param string $relative Путь папки относительно корня сайта
 * @return bool
 */
function override_dir_exists(string $relative): bool {
    $relative = overrides_normalize($relative);
    if ($relative === '') {
        return false;
    }

    $core = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (is_dir($core)) {
        return true;
    }

    return is_dir(overrides_abs($relative));
}

/**
 * Названия категорий переопределений.
 *
 * @return array id => label
 */
function overrides_types(): array {
    return [
        'templates' => 'Шаблоны страниц',
        'headers'   => 'Хедеры',
        'footers'   => 'Футеры',
        'modules'   => 'Модули',
        '404'       => 'Страница 404',
    ];
}

/**
 * Читает имя варианта хедера/футера из manifest.json.
 *
 * @param string $dir Абсолютный путь папки
 * @param string $id  ID варианта
 * @return array ['name' => ..., 'description' => ..., 'author' => ...]
 */
function overrides_variant_meta(string $dir, string $id): array {
    $meta = ['name' => $id, 'description' => '', 'author' => ''];

    $manifestPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'manifest.json';
    if (is_file($manifestPath)) {
        $manifest = json_decode((string)@file_get_contents($manifestPath), true);
        if (is_array($manifest)) {
            $meta['name'] = (string)($manifest['name'] ?? $id);
            $meta['description'] = (string)($manifest['description'] ?? '');
            $meta['author'] = (string)($manifest['author'] ?? '');
        }
    }

    return $meta;
}

/**
 * Список вариантов хедера/футера: ядро + переопределения.
 *
 * Override с тем же ID заменяет данные ядра (имя, описание), новые ID
 * добавляются в конец. Превью есть только у ядра: `data/` закрыта от браузера.
 *
 * @param string $kind 'headers' или 'footers'
 * @return array Список: id, name, description, author, preview, override
 */
function overrides_variants(string $kind): array {
    if (!in_array($kind, ['headers', 'footers'], true)) {
        return [];
    }

    $fileName = $kind === 'headers' ? 'header.php' : 'footer.php';
    $coreDir = APP_ROOT . '/templates/' . $kind;
    $overrideDir = overrides_root() . 'templates' . DIRECTORY_SEPARATOR . $kind;
    $variants = [];

    $scan = function (string $dir, bool $isOverride) use (&$variants, $kind, $fileName): void {
        if (!is_dir($dir)) {
            return;
        }

        foreach (glob(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $folder) {
            $id = basename($folder);
            if (!isValidId($id) || !is_file($folder . DIRECTORY_SEPARATOR . $fileName)) {
                continue;
            }

            // Для override метаданные и превью могут остаться в ядре: мы копируем
            // только header.php/footer.php, manifest.json не дублируем.
            $coreFolder = APP_ROOT . '/templates/' . $kind . '/' . $id;
            $metaSource = (is_file($folder . '/manifest.json') || !is_dir($coreFolder)) ? $folder : $coreFolder;
            $meta = overrides_variant_meta($metaSource, $id);

            $preview = '';
            $previewPath = '/templates/' . $kind . '/' . $id . '/preview.png';
            if (is_dir($coreFolder) && is_file(APP_ROOT . $previewPath)) {
                $preview = $previewPath;
            }

            $variants[$id] = [
                'id'          => $id,
                'name'        => $meta['name'],
                'description' => $meta['description'],
                'author'      => $meta['author'],
                'preview'     => $preview,
                'override'    => $isOverride,
            ];
        }
    };

    // Сначала ядро, затем переопределения: override перекрывает по ID.
    $scan($coreDir, false);
    $scan($overrideDir, true);

    return array_values($variants);
}

/**
 * Каталог всех файлов, доступных для переопределения, и текущих override.
 *
 * @return array ['types' => [id => ['label','items']], 'other' => [...]]
 */
function overrides_catalog(): array {
    $types = overrides_types();
    $catalog = [];

    foreach ($types as $type => $label) {
        $catalog[$type] = ['label' => $label, 'items' => []];
    }

    // Шаблоны страниц — из реестра templates.json.
    foreach ((getTemplateData()['templates'] ?? []) as $template) {
        $id = (string)($template['id'] ?? '');
        if ($id === '') {
            continue;
        }
        $relative = 'templates/' . $id . '.php';
        $catalog['templates']['items'][] = [
            'id'       => $id,
            'name'     => (string)($template['name'] ?? $id),
            'relative' => $relative,
            'core'     => is_file(APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative)),
            'override' => override_exists($relative),
        ];
    }

    // Хедеры и футеры — общий сканер, но в каталог попадают только ядровые.
    foreach (['headers', 'footers'] as $kind) {
        foreach (overrides_variants($kind) as $variant) {
            $coreExists = is_dir(APP_ROOT . '/templates/' . $kind . '/' . $variant['id']);

            $fileName = $kind === 'headers' ? 'header.php' : 'footer.php';
            $relative = 'templates/' . $kind . '/' . $variant['id'] . '/' . $fileName;

            $catalog[$kind]['items'][] = [
                'id'       => $variant['id'],
                'name'     => $variant['name'],
                'relative' => $relative,
                'core'     => $coreExists,
                'override' => override_exists($relative),
            ];
        }
    }

    // Модули — все файлы modules/*.php в ядре и переопределениях.
    $moduleItems = [];
    $moduleNames = [];
    foreach ((getModulesData() ?? []) as $moduleId => $module) {
        if (is_array($module) && isset($module['name'])) {
            $moduleNames[$moduleId] = (string)$module['name'];
        }
    }

    $moduleIds = [];
    foreach (glob(APP_ROOT . '/modules/*.php') ?: [] as $file) {
        $moduleIds[basename($file, '.php')] = true;
    }
    foreach (glob(overrides_root() . 'modules' . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
        $moduleIds[basename($file, '.php')] = true;
    }

    foreach (array_keys($moduleIds) as $moduleId) {
        if (!isValidId($moduleId)) {
            continue;
        }
        $relative = 'modules/' . $moduleId . '.php';
        $moduleItems[] = [
            'id'       => $moduleId,
            'name'     => $moduleNames[$moduleId] ?? $moduleId,
            'relative' => $relative,
            'core'     => is_file(APP_ROOT . '/modules/' . $moduleId . '.php'),
            'override' => override_exists($relative),
        ];
    }
    $catalog['modules']['items'] = $moduleItems;

    // 404.
    $relative = 'templates/404.php';
    $catalog['404']['items'][] = [
        'id'       => '404',
        'name'     => 'Страница 404',
        'relative' => $relative,
        'core'     => is_file(APP_ROOT . '/templates/404.php'),
        'override' => override_exists($relative),
    ];

    // Файлы в overrides, не попавшие в известные типы.
    $known = [];
    foreach ($catalog as $type => $group) {
        foreach ($group['items'] as $item) {
            $known[$item['relative']] = true;
        }
    }

    $other = [];
    $root = rtrim(overrides_root(), '/\\');
    if (is_dir($root)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (isset($known[$relative])) {
                continue;
            }
            $other[] = [
                'relative' => $relative,
                'size'     => (int)$file->getSize(),
                'modified' => (int)$file->getMTime(),
            ];
        }
    }
    usort($other, function ($a, $b) {
        return strcmp($a['relative'], $b['relative']);
    });

    return ['types' => $catalog, 'other' => $other];
}

/**
 * Сводка: всего файлов и сколько переопределено (без «прочих»).
 *
 * @param array $catalog Результат overrides_catalog()
 * @return array ['total' => int, 'override' => int]
 */
function overrides_summary(array $catalog): array {
    $total = 0;
    $override = 0;

    foreach ($catalog['types'] as $group) {
        foreach ($group['items'] as $item) {
            $total++;
            if (!empty($item['override'])) {
                $override++;
            }
        }
    }

    return ['total' => $total, 'override' => $override];
}

/**
 * Создаёт переопределение копией файла ядра.
 *
 * @param string $relative Путь относительно корня сайта
 * @return array ['success' => bool, 'error' => string]
 */
function overrides_create(string $relative): array {
    $relative = overrides_normalize($relative);

    if (!overrides_allowed($relative)) {
        return ['success' => false, 'error' => 'Этот файл нельзя переопределить.'];
    }
    if (override_exists($relative)) {
        return ['success' => false, 'error' => 'Переопределение уже существует.'];
    }

    $core = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (!is_file($core)) {
        return ['success' => false, 'error' => 'Файл ядра не найден.'];
    }

    $target = overrides_abs($relative);
    $dir = dirname($target);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['success' => false, 'error' => 'Не удалось создать папку.'];
    }

    $content = @file_get_contents($core);
    if ($content === false) {
        return ['success' => false, 'error' => 'Не удалось прочитать файл ядра.'];
    }

    if (!safeFileWrite($target, $content)) {
        return ['success' => false, 'error' => 'Не удалось записать переопределение.'];
    }

    return ['success' => true, 'error' => ''];
}

/**
 * Удаляет переопределение и пустые папки над ним.
 *
 * @param string $relative Путь относительно корня сайта
 * @return array ['success' => bool, 'error' => string]
 */
function overrides_delete(string $relative): array {
    $relative = overrides_normalize($relative);

    if (!overrides_allowed($relative) || !override_exists($relative)) {
        return ['success' => false, 'error' => 'Переопределение не найдено.'];
    }

    $target = overrides_abs($relative);
    if (!@unlink($target)) {
        return ['success' => false, 'error' => 'Не удалось удалить файл.'];
    }

    // Чистим пустые папки вверх, но не сам корень overrides.
    $dir = dirname($target);
    $root = rtrim(overrides_root(), '/\\');
    while ($dir !== $root && strpos($dir, $root) === 0 && is_dir($dir) && count(scandir($dir)) === 2) {
        @rmdir($dir);
        $dir = dirname($dir);
    }

    return ['success' => true, 'error' => ''];
}

/**
 * Простой построчный diff (LCS) для страницы сравнения.
 *
 * Возвращает строки: type (same|add|del) и text. Ограничение по размеру —
 * чтобы не съесть память на огромных файлах; тогда diff показывается как
 * «файлы отличаются».
 *
 * @param string $old Старое содержимое (ядро)
 * @param string $new Новое содержимое (override)
 * @return array Список ['type' => string, 'text' => string]
 */
function overrides_diff_lines(string $old, string $new): array {
    $oldLines = preg_split('/\R/', $old);
    $newLines = preg_split('/\R/', $new);
    $oldLines = is_array($oldLines) ? $oldLines : [];
    $newLines = is_array($newLines) ? $newLines : [];

    // Убираем хвостовую пустую строку от финального перевода.
    if ($oldLines !== [] && end($oldLines) === '') {
        array_pop($oldLines);
    }
    if ($newLines !== [] && end($newLines) === '') {
        array_pop($newLines);
    }

    $n = count($oldLines);
    $m = count($newLines);

    if ($n * $m > 400000) {
        return [
            ['type' => 'del', 'text' => '— файлы слишком большие для построчного сравнения —'],
        ];
    }

    // LCS: dp[i][j] — длина общей подпоследовательности для суффиксов.
    $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $dp[$i][$j] = $oldLines[$i] === $newLines[$j]
                ? $dp[$i + 1][$j + 1] + 1
                : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
        }
    }

    $result = [];
    $i = 0;
    $j = 0;
    while ($i < $n && $j < $m) {
        if ($oldLines[$i] === $newLines[$j]) {
            $result[] = ['type' => 'same', 'text' => $oldLines[$i]];
            $i++;
            $j++;
        } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
            $result[] = ['type' => 'del', 'text' => $oldLines[$i]];
            $i++;
        } else {
            $result[] = ['type' => 'add', 'text' => $newLines[$j]];
            $j++;
        }
    }
    while ($i < $n) {
        $result[] = ['type' => 'del', 'text' => $oldLines[$i++]];
    }
    while ($j < $m) {
        $result[] = ['type' => 'add', 'text' => $newLines[$j++]];
    }

    return $result;
}

/**
 * Сохраняет содержимое переопределения.
 *
 * Для PHP-файлов проверяет синтаксис через token_get_all(TOKEN_PARSE).
 *
 * @param string $relative Путь относительно корня сайта
 * @param string $content  Новое содержимое
 * @return array ['success' => bool, 'error' => string]
 */
function overrides_save(string $relative, string $content): array {
    $relative = overrides_normalize($relative);

    if (!overrides_allowed($relative) || !override_exists($relative)) {
        return ['success' => false, 'error' => 'Переопределение не найдено.'];
    }

    if (substr($relative, -4) === '.php') {
        try {
            token_get_all($content, TOKEN_PARSE);
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Синтаксическая ошибка: ' . $e->getMessage()];
        }
    }

    if (!safeFileWrite(overrides_abs($relative), $content)) {
        return ['success' => false, 'error' => 'Не удалось записать файл.'];
    }

    return ['success' => true, 'error' => ''];
}
