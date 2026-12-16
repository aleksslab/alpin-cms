<?php
/**
 * Загрузчик плагинов
 *
 * Читает config/data/plugins.json, сканирует папку config/plugins/
 * и подключает файлы plugin.php для активных плагинов.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

/**
 * Проверяет, удовлетворяет ли ядро требованию `min_core` расширения.
 *
 * Поле `min_core` объявляют плагины и модули, которые используют функции
 * конкретной версии ядра. Пустое значение означает «совместимо со всеми».
 *
 * @param string $minCore     Минимальная версия ядра из манифеста
 * @param string $coreVersion Версия ядра для проверки (по умолчанию CMS_VERSION)
 * @return bool true, если установленное ядро не ниже требуемого
 */
function isMinCoreSatisfied(string $minCore, string $coreVersion = ''): bool {
    $minCore = trim($minCore);

    if ($minCore === '') {
        return true;
    }

    if ($coreVersion === '') {
        $coreVersion = defined('CMS_VERSION') ? (string)CMS_VERSION : '0.0.0';
    }

    return version_compare($coreVersion, $minCore, '>=');
}

/**
 * Готовый текст ошибки о несовместимой версии ядра.
 *
 * @param string $name    Название плагина или модуля
 * @param string $minCore Требуемая версия ядра
 * @param string $kind    «Плагин» или «Модуль»
 * @return string
 */
function minCoreRequirementError(string $name, string $minCore, string $kind = 'Плагин'): string {
    $coreVersion = defined('CMS_VERSION') ? (string)CMS_VERSION : 'неизвестна';

    return $kind . ' "' . e($name) . '" требует ядро ' . e($minCore) . ' или новее. '
        . 'Установлено ' . e($coreVersion) . ' — сначала обновите ядро CMS.';
}

/**
 * Проверяет, активен ли конкретный плагин.
 *
 * @param string $id ID плагина (имя папки)
 * @return bool true, если плагин включен, иначе false
 */
function isPluginActive(string $id): bool {
    $data = getPluginsData();
    return !empty($data[$id]['active']);
}

/**
 * Путь к файлу реестра плагинов.
 *
 * @return string
 */
function getPluginsJsonPath(): string {
    return CONFIG_DIR . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'plugins.json';
}

/**
 * Возвращает список всех установленных плагинов из plugins.json.
 *
 * @return array
 */
function getPluginsData(): array {
    $path = getPluginsJsonPath();
    if (!file_exists($path)) {
        return [];
    }
    $data = json_decode(file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

/**
 * Сохраняет список плагинов в plugins.json.
 *
 * @param array $data
 * @return bool
 */
function savePluginsData(array $data): bool {
    return safeFileWrite(getPluginsJsonPath(), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * Сканирует папку PLUGINS_DIR и находит все плагины,
 * у которых есть файл plugin.json.
 * 
 * @return array Массив [id => данные_из_plugin_json]
 */
function scanPluginsDir(): array {
    if (!is_dir(PLUGINS_DIR)) {
        return [];
    }
    
    $found = [];
    $items = scandir(PLUGINS_DIR);
    
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        
        // Валидация ID плагина (защита от опасных имен папок)
        if (!isValidId($item)) continue;
        
        $pluginDir = PLUGINS_DIR . DIRECTORY_SEPARATOR . $item;
        if (!is_dir($pluginDir)) continue;
        
        $manifestFile = $pluginDir . DIRECTORY_SEPARATOR . 'plugin.json';
        if (!file_exists($manifestFile)) continue;
        
        $manifest = json_decode(file_get_contents($manifestFile), true);
        if (!is_array($manifest)) continue;
        
        // Принудительно ставим ID из имени папки
        $manifest['id'] = $item;
        
        $found[$item] = $manifest;
    }
    
    return $found;
}

/**
 * Синхронизирует папку плагинов с plugins.json.
 * Добавляет новые плагины (выключенными) и удаляет несуществующие.
 *
 * @return array Актуальный список плагинов
 */
function syncPluginsData(): array {
    $currentData = getPluginsData();
    $scanned = scanPluginsDir();
    
    $newData = [];
    $changed = false;
    
    foreach ($scanned as $id => $manifest) {
        if (isset($currentData[$id])) {
            // Берем все данные из манифеста, но сохраняем статус active
            $newManifest = $manifest;
            $newManifest['active'] = !empty($currentData[$id]['active']);
            
            // Если данные отличаются — помечаем как измененные
            if ($newManifest != $currentData[$id]) {
                $changed = true;
            }
            $newData[$id] = $newManifest;
        } else {
            $manifest['active'] = false;
            $newData[$id] = $manifest;
            $changed = true;
        }
    }
    
    if (count($newData) !== count($currentData)) {
        $changed = true;
    }
    
    if ($changed) {
        savePluginsData($newData);
    }
    
    return $newData;
}

/**
 * Подключает активные плагины.
 * Вызывается один раз при старте приложения.
 *
 * @return void
 */
function loadActivePlugins(): void {
    $plugins = getPluginsData();
    $realDir  = realpath(PLUGINS_DIR);
    
    if (!$realDir) return; // Папки нет — плагинов нет
    
    foreach ($plugins as $id => $data) {
        if (empty($data['active'])) continue;
        
        // Валидация ID
        if (!isValidId($id)) continue;

        // Плагин требует ядро новее установленного: не подключаем, иначе
        // вызов несуществующих функций положит и фронт, и админку.
        $minCore = is_string($data['min_core'] ?? null) ? $data['min_core'] : '';
        if (!isMinCoreSatisfied($minCore)) {
            continue;
        }
        
        // Если в манифесте указана вкладка — добавляем её автоматически
        if (!empty($data['admin_tab']) && is_array($data['admin_tab'])) {
            $tab = $data['admin_tab'];
            if (!empty($tab['title'])) {
                add_admin_tab(
                    $id, // Берем ID из папки/манифеста
                    (string)$tab['title'],
                    (string)($tab['icon'] ?? 'icon-puzzle'),
                    (string)($tab['group'] ?? 'system')
                );
            }
        }

        $pluginFile = $realDir . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . 'plugin.php';
        
        // Безопасность: realpath и проверка, что файл внутри папки плагинов
        $realFile = realpath($pluginFile);
        
        if ($realFile && strpos($realFile, $realDir) === 0 && is_file($realFile)) {
            require_once $realFile;
        }
    }
}

/**
 * Безопасно обновляет настройки плагина в общем массиве settings.
 * 
 * Если форма плагина не отправлялась (поле $triggerField отсутствует в POST),
 * возвращает старые значения из settings.json. Это защищает от затирания 
 * настроек плагина при сохранении настроек самого сайта.
 *
 * @param array  $newSettings   Массив новых настроек (передается по ссылке)
 * @param string $triggerField  Имя поля, наличие которого в POST означает, что форма плагина отправлена
 * @param array  $defaults      Значения по умолчанию. Ключ — путь настройки в settings;
 *                              поддерживается вложенность через точку ('theme.dark.bg_main')
 * @param array  $fields        Поля для сохранения. Формат элемента:
 *                              - 'field'                 → $_POST['field'] пишется в настройку 'field';
 *                              - 'post_field' => 'a.b.c' → $_POST['post_field'] пишется в настройку a[b][c].
 * @return bool true, если форма плагина была отправлена
 */
function save_plugin_settings(array &$newSettings, string $triggerField, array $defaults = [], array $fields = []): bool {
    $currentSettings = getSettingsData();
    $submitted = isset($_POST[$triggerField]);

    foreach ($fields as $key => $value) {
        // Числовой ключ — имя поля в POST совпадает с путём настройки
        $postName = is_int($key) ? $value : $key;
        $path     = $value;
        // Дефолт можно задать и плоско ('log_settings.log_enabled'), и вложенно
        $default  = array_key_exists($path, $defaults)
            ? $defaults[$path]
            : _settings_path_get($defaults, $path);

        // Форма плагина не отправлялась — сохраняем текущее значение настройки
        if (!$submitted) {
            _settings_path_set($newSettings, $path, _settings_path_get($currentSettings, $path, $default));
            continue;
        }

        $val = $_POST[$postName] ?? $default;

        // Чекбокс: hidden '0' + checkbox '1'. Приведение по типу значения по умолчанию
        if (is_bool($default)) {
            $val = ($val == '1');
        } elseif (is_int($default)) {
            $val = intval($val);
        }

        _settings_path_set($newSettings, $path, $val);
    }

    return $submitted;
}

/**
 * Читает значение настройки по пути с вложенностью через точку.
 *
 * @param array  $data     Массив настроек
 * @param string $path     Путь, например 'theme.dark.bg_main'
 * @param mixed  $fallback Значение, если путь не найден
 * @return mixed
 */
function _settings_path_get(array $data, string $path, $fallback = null) {
    $cursor = $data;
    foreach (explode('.', $path) as $segment) {
        if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
            return $fallback;
        }
        $cursor = $cursor[$segment];
    }
    return $cursor;
}

/**
 * Пишет значение настройки по пути с вложенностью через точку,
 * создавая недостающие уровни.
 *
 * @param array  $data  Массив настроек (передается по ссылке)
 * @param string $path  Путь, например 'theme.dark.bg_main'
 * @param mixed  $value Значение
 * @return void
 */
function _settings_path_set(array &$data, string $path, $value): void {
    $cursor = &$data;
    foreach (explode('.', $path) as $segment) {
        if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
            $cursor[$segment] = [];
        }
        $cursor = &$cursor[$segment];
    }
    $cursor = $value;
}

/**
 * Скачивает ZIP-архив плагина по URL во временный файл.
 *
 * Если передан ожидаемый SHA-256 (из каталога), архив сверяется после
 * скачивания. Пустая строка означает «хеша нет, проверять нечего».
 *
 * @param string      $url            URL архива
 * @param string      $id             ID плагина (для имени файла)
 * @param string      $expectedSha256 Ожидаемый SHA-256 из каталога ('' — без проверки)
 * @param string|null $error          Причина ошибки (заполняется при неудаче)
 * @return string|null Путь к временному файлу или null
 */
function downloadPluginZip(string $url, string $id, string $expectedSha256 = '', ?string &$error = null): ?string {
    // ID приходит из запроса и участвует в пути: не даём выйти за data/
    if (!isValidId($id)) {
        $error = 'Недопустимый ID плагина.';
        return null;
    }

    // Только http(s): file://, php://, ftp:// и прочие схемы недопустимы
    if (!in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        $error = 'Разрешены только адреса http:// и https://.';
        return null;
    }

    $env = [
        'curl' => function_exists('curl_init'),
        'fopen' => ini_get('allow_url_fopen') == '1'
    ];
    
    if (!$env['curl'] && !$env['fopen']) {
        $error = 'На сервере недоступны ни cURL, ни allow_url_fopen.';
        return null;
    }
    
    $maxSize = 10 * 1024 * 1024; // 10 МБ
    $tempFile = DATA_DIR . 'plugin_' . $id . '.zip';
    $success = false;
    
    if ($env['curl']) {
        $fp = fopen($tempFile, 'w');
        if ($fp === false) {
            $error = 'Не удалось создать временный файл.';
            return null;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        // Редирект только на http(s): иначе 30x уводит cURL на file:// и т.п.
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_MAXFILESIZE, $maxSize);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AlPin-CMS-Updater/1.0');
        $success = curl_exec($ch);
        curl_close($ch);
        fclose($fp);
    } elseif ($env['fopen']) {
        $success = @copy($url, $tempFile);
    }
    
    if (!$success || !file_exists($tempFile) || filesize($tempFile) === 0 || filesize($tempFile) > $maxSize) {
        @unlink($tempFile);
        $error = 'Не удалось скачать архив по указанному адресу.';
        return null;
    }

    // Хеш передан — архив обязан совпасть. Пустой хеш оставлен для вызовов
    // вне каталога; установка из каталога всегда передаёт его.
    if ($expectedSha256 !== '' && !verifyArchiveChecksum($tempFile, $expectedSha256)) {
        @unlink($tempFile);
        $error = 'Контрольная сумма архива не совпала с каталогом. Установка отменена.';
        return null;
    }
    
    return $tempFile;
}

/**
 * Устанавливает плагин из ZIP-архива.
 *
 * @param string $zipPath Путь к ZIP-архиву
 * @param string $id ID плагина
 * @return array ['success' => bool, 'message' => string]
 */
function installPluginFromZip(string $zipPath, string $id): array {
    // Валидация ID
    if (!isValidId($id)) {
        return ['success' => false, 'message' => 'Невалидный ID плагина.'];
    }
    
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['success' => false, 'message' => 'Не удалось открыть ZIP-архив.'];
    }
    
    // Защита от ZIP Slip (функция из config/core/security.php)
    $zipSlip = detectZipSlip($zip);
    if ($zipSlip !== null) {
        $zip->close();
        return ['success' => false, 'message' => 'ZIP Slip: архив содержит опасные пути (' . e($zipSlip) . ').'];
    }

    // Манифест и совместимость с ядром проверяются до распаковки: старый
    // архив с min_core новее установленного ядра не должен трогать диск.
    $manifestJson = $zip->getFromName('plugin.json');
    $manifest = json_decode((string)$manifestJson, true);

    if (!is_array($manifest)) {
        $zip->close();
        return ['success' => false, 'message' => 'В архиве отсутствует или повреждён plugin.json.'];
    }

    $minCore = is_string($manifest['min_core'] ?? null) ? $manifest['min_core'] : '';
    if (!isMinCoreSatisfied($minCore)) {
        $zip->close();
        return [
            'success' => false,
            'message' => minCoreRequirementError((string)($manifest['name'] ?? $id), $minCore, 'Плагин'),
        ];
    }

    $targetDir = PLUGINS_DIR . DIRECTORY_SEPARATOR . $id;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    
    $zip->extractTo($targetDir);
    
    // Копируем публичные ассеты (если есть папка site/)
    $siteDir = $targetDir . DIRECTORY_SEPARATOR . 'site';
    if (is_dir($siteDir)) {
        // CSS
        if (file_exists($siteDir . DIRECTORY_SEPARATOR . 'style.css')) {
            copy($siteDir . DIRECTORY_SEPARATOR . 'style.css', APP_ROOT . '/css/' . $id . '.css');
        }
        // JS
        if (file_exists($siteDir . DIRECTORY_SEPARATOR . 'script.js')) {
            copy($siteDir . DIRECTORY_SEPARATOR . 'script.js', APP_ROOT . '/js/' . $id . '.js');
        }
    }
    
    // Копируем ассеты админки (если есть папка admin/)
    $adminDir = $targetDir . DIRECTORY_SEPARATOR . 'admin';
    if (is_dir($adminDir)) {
        // CSS
        if (file_exists($adminDir . DIRECTORY_SEPARATOR . 'style.css')) {
            copy($adminDir . DIRECTORY_SEPARATOR . 'style.css', CONFIG_DIR . '/css/' . $id . '.css');
        }
        // JS
        if (file_exists($adminDir . DIRECTORY_SEPARATOR . 'script.js')) {
            copy($adminDir . DIRECTORY_SEPARATOR . 'script.js', CONFIG_DIR . '/js/' . $id . '.js');
        }
    }
    
    $zip->close();
    
    // Синхронизируем plugins.json
    if (!syncPluginsData()) {
        return ['success' => false, 'message' => 'Файлы распакованы, но не удалось обновить список плагинов (проверьте права на config/data/).'];
    }
    
    return ['success' => true, 'message' => 'Плагин "' . e($id) . '" успешно установлен!'];
}

/**
 * Скачивает каталог расширений с GitHub.
 *
 * @param string      $url   Адрес JSON-каталога
 * @param string|null $error Причина ошибки (заполняется при неудаче)
 * @return array|null
 */
function fetch_catalog(string $url, ?string &$error = null): ?array {
    $error = null;

    // Каталог может быть задан в настройках: разрешаем только http(s)
    if (!in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
        $error = 'URL каталога должен начинаться с http:// или https://';
        return null;
    }

    $env = [
        'curl' => function_exists('curl_init'),
        'fopen' => ini_get('allow_url_fopen') == '1'
    ];

    if (!$env['curl'] && !$env['fopen']) {
        $error = 'На сервере недоступны cURL и allow_url_fopen';
        return null;
    }

    $json = false;
    if ($env['curl']) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        // Редирект только на http(s): иначе 30x уводит cURL на file:// и т.п.
        curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AlPin-CMS-Core/1.0');
        $json = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($json === false || $httpCode !== 200) {
            if ($curlError !== '') {
                $error = 'cURL: ' . $curlError;
            } elseif ($httpCode === 404) {
                $error = 'HTTP 404 — каталог не найден по указанному URL';
            } else {
                $error = 'HTTP ' . $httpCode;
            }
            return null;
        }
    } elseif ($env['fopen']) {
        $context = stream_context_create([
            'http' => ['timeout' => 10, 'user_agent' => 'AlPin-CMS-Core/1.0']
        ]);
        $json = @file_get_contents($url, false, $context);

        if ($json === false) {
            $error = 'file_get_contents: не удалось получить ответ';
            return null;
        }

        // file_get_contents не возвращает код ответа — разбираем заголовки
        $httpCode = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
                $httpCode = (int)$m[1];
            }
        }
        if ($httpCode !== 0 && $httpCode !== 200) {
            $error = ($httpCode === 404)
                ? 'HTTP 404 — каталог не найден по указанному URL'
                : 'HTTP ' . $httpCode;
            return null;
        }
    }

    if ($json === false) {
        $error = 'Не удалось получить ответ';
        return null;
    }

    $data = json_decode($json, true);
    if (!is_array($data)) {
        $error = 'Ответ каталога не является корректным JSON';
        return null;
    }

    return $data;
}

/**
 * Синхронизирует блок ядра в кеше обновлений с установленной версией.
 *
 * После ручного обновления (распаковка архива поверх) в
 * data/updates_cache.json остаётся прежняя версия ядра, и вкладка
 * «Обновления» продолжает предлагать уже установленную версию.
 * Правим только блок ядра: списки плагинов и модулей не трогаем,
 * следующий «Проверить сейчас» всё равно пересоберёт кеш целиком.
 *
 * @return void
 */
function normalize_updates_cache_core(): void {
    if (!defined('CMS_VERSION')) {
        return;
    }

    $cacheFile = DATA_DIR . 'updates_cache.json';
    if (!is_file($cacheFile)) {
        return;
    }

    $raw = @file_get_contents($cacheFile);
    $cache = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($cache) || empty($cache['data']['core']) || !is_array($cache['data']['core'])) {
        return;
    }

    $cachedCore = (string)($cache['data']['core']['current'] ?? '');
    if ($cachedCore === CMS_VERSION) {
        return;
    }

    $cache['data']['core']['current'] = CMS_VERSION;
    $latest = (string)($cache['data']['core']['latest'] ?? '');
    $cache['data']['core']['update_available'] = $latest !== ''
        && version_compare($latest, CMS_VERSION, '>');

    safeFileWrite($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/**
 * Скачивает каталог, сравнивает с установленными и обновляет кеш.
 *
 * @param string      $catalogUrl URL каталога
 * @param string|null $error      Причина ошибки (заполняется при неудаче)
 * @return array|false Данные каталога или false при ошибке
 */
function refresh_updates_cache(string $catalogUrl, ?string &$error = null) {
    $catalog = fetch_catalog($catalogUrl, $error);
    if (!$catalog) return false;
    
    $installedPlugins = getPluginsData();
    $installedModules = getModulesData();
    
    $new = [];
    $updates = [];
    
    if (!empty($catalog['extensions'])) {
        foreach ($catalog['extensions'] as $extId => $extInfo) {
            $type = $extInfo['type'] ?? 'plugin';
            $name = $extInfo['name'] ?? $extId;
            $description = is_string($extInfo['description'] ?? null) ? $extInfo['description'] : '';

            // Каталог отдаёт несколько версий одного расширения: верхний уровень
            // — сборка для старых ядер, `versions` — остальные. Старое ядро
            // массив игнорирует и ставит совместимую сборку, новое выбирает
            // максимальную версию, которую поддерживает.
            $candidates = [[
                'version'      => is_string($extInfo['version'] ?? null) ? $extInfo['version'] : '0.0.0',
                'min_core'     => is_string($extInfo['min_core'] ?? null) ? $extInfo['min_core'] : '',
                'download_url' => is_string($extInfo['download_url'] ?? null) ? $extInfo['download_url'] : '#',
                'sha256'       => is_string($extInfo['sha256'] ?? null) ? $extInfo['sha256'] : '',
            ]];

            if (!empty($extInfo['versions']) && is_array($extInfo['versions'])) {
                foreach ($extInfo['versions'] as $versionInfo) {
                    if (!is_array($versionInfo) || empty($versionInfo['version'])) {
                        continue;
                    }

                    $candidates[] = [
                        'version'      => (string)$versionInfo['version'],
                        'min_core'     => is_string($versionInfo['min_core'] ?? null) ? $versionInfo['min_core'] : '',
                        'download_url' => is_string($versionInfo['download_url'] ?? null) ? $versionInfo['download_url'] : '#',
                        'sha256'       => is_string($versionInfo['sha256'] ?? null) ? $versionInfo['sha256'] : '',
                    ];
                }
            }

            $best = null;
            foreach ($candidates as $candidate) {
                if (!isMinCoreSatisfied($candidate['min_core'])) {
                    continue;
                }

                if ($best === null || version_compare($candidate['version'], $best['version'], '>')) {
                    $best = $candidate;
                }
            }

            // Совместимой версии нет — расширение не предлагаем.
            if ($best === null) {
                continue;
            }

            $latestVersion = $best['version'];
            $url = $best['download_url'];
            $sha256 = $best['sha256'];
            
            $installedVersion = null;
            if ($type === 'module') {
                $isInstalled = function_exists('isModuleInstalled') ? isModuleInstalled($extId) : false;
                $hasArchive = function_exists('getModuleArchivePath') ? file_exists(getModuleArchivePath($extId)) : false;

                if ($isInstalled || $hasArchive) {
                    $installedVersion = $installedModules[$extId]['version'] ?? '0.0.0';
                }
                if (isset($installedModules[$extId]['name'])) {
                    $name = $installedModules[$extId]['name'];
                }
            } elseif ($type === 'plugin' && isset($installedPlugins[$extId])) {
                $installedVersion = $installedPlugins[$extId]['version'] ?? '0.0.0';
                $name = $installedPlugins[$extId]['name'] ?? $name;
            }
            
            if ($installedVersion === null) {
                $new[$extId] = [
                    'name' => $name,
                    'description' => $description,
                    'version' => $latestVersion,
                    'type' => $type,
                    'url' => $url,
                    'sha256' => $sha256
                ];
            } elseif (version_compare($latestVersion, $installedVersion, '>')) {
                $updates[$extId] = [
                    'name' => $name,
                    'current' => $installedVersion,
                    'latest' => $latestVersion,
                    'type' => $type,
                    'url' => $url,
                    'sha256' => $sha256
                ];
            }
        }
    }
    
    // Ядро
    $currentCoreVersion = defined('CMS_VERSION') ? CMS_VERSION : '1.0.0';
    $coreData = ['update_available' => false];
    if (!empty($catalog['core'])) {
        $latestCore = $catalog['core']['version'] ?? '';
        $coreData = [
            'update_available' => version_compare($latestCore, $currentCoreVersion, '>'),
            'current' => $currentCoreVersion,
            'latest' => $latestCore,
            'url' => $catalog['core']['download_url'] ?? '#',
            // Source-ZIP тега — для мастера обновления в плагине `updates`.
            'archive_url' => $catalog['core']['archive_url'] ?? ''
        ];
    }
    
    // Формируем результат
    $result = [
        'last_check' => time(),
        'data' => [
            'core' => $coreData,
            'new' => $new,
            'updates' => $updates
        ]
    ];
    
    // Сохраняем в кеш
    $cacheFile = DATA_DIR . 'updates_cache.json';
    safeFileWrite($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    
    return $catalog;
}