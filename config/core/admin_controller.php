<?php

// Прямой веб-доступ запрещён: файл подключается только из ядра.
if (!defined('APP_ROOT')) {
    http_response_code(404);
    exit;
}

// Самодостаточность: подтягиваем functions.php, если ещё не подключён
if (!function_exists('getSettingsData')) {
    require_once __DIR__ . '/functions.php';
}

// Реестр виджетов дашборда: нужен POST-обработчикам раскладки
require_once __DIR__ . '/dashboard.php';

// --- Контроллер контента и настроек ---
/**
 * 1. ГЛОБАЛЬНЫЕ ФУНКЦИИ
 */
/**
 * Транслитерирует кириллицу в латиницу для slug и имён файлов.
 *
 * @param string $text Исходный текст
 * @return string Латиница; пробелы заменяются на `_`
 */
function cms_transliterate(string $text): string {
    $cyr = [
        'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п',
        'р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
        'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П',
        'Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
        ' '
    ];
    $lat = [
        'a','b','v','g','d','e','io','zh','z','i','y','k','l','m','n','o','p',
        'r','s','t','u','f','kh','ts','ch','sh','shch','','y','','e','yu','ya',
        'A','B','V','G','D','E','Io','Zh','Z','I','Y','K','L','M','N','O','P',
        'R','S','T','U','F','Kh','Ts','Ch','Sh','Shch','','Y','','E','Yu','Ya',
        '_'
    ];
    return str_replace($cyr, $lat, $text);
}

/**
 * Возвращает общий токен для кронов (бэкапы + автопубликация страниц).
 * Если токен отсутствует в settings.json — генерирует и сохраняет.
 *
 * @return string 32-символьный hex-токен
 */
function getCronToken(): string {
    $settings = getSettingsData();
    if (!empty($settings['cron_token'])) {
        return (string)$settings['cron_token'];
    }

    // Файл существует, но не читается как JSON (BOM, обрыв записи, ручная
    // правка). Перегенерация затёрла бы settings.json одним cron_token,
    // поэтому токен не сохраняем — настройки останутся для восстановления.
    if (isSettingsFileBroken()) {
        notifySettingsBroken();
        return bin2hex(random_bytes(16));
    }

    return regenerateCronToken();
}

/**
 * Проверяет, что data/settings.json существует, но не является корректным JSON.
 *
 * @return bool true, если файл есть, но прочитать его нельзя
 */
function isSettingsFileBroken(): bool {
    $path = DATA_DIR . 'settings.json';
    if (!file_exists($path)) {
        return false;
    }

    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return false;
    }

    json_decode($raw, true);
    return json_last_error() !== JSON_ERROR_NONE;
}

/**
 * Предупреждает администратора о повреждённом settings.json.
 * Показывается один раз за сессию и пишется в журнал сервера.
 *
 * @return void
 */
function notifySettingsBroken(): void {
    if (session_status() !== PHP_SESSION_ACTIVE || !empty($_SESSION['settings_broken_notified'])) {
        return;
    }

    $_SESSION['settings_broken_notified'] = 1;
    error_log('AlPin CMS: data/settings.json повреждён — настройки не перезаписаны');

    if (function_exists('setFlash')) {
        setFlash(
            'Файл data/settings.json повреждён. Настройки не перезаписаны — восстановите файл из резервной копии.',
            'error',
            0
        );
    }
}

/**
 * Принудительно перегенерирует токен крона и сохраняет его в settings.json.
 * Внимание: сломает все существующие внешние крон-задачи.
 *
 * @return string Новый токен
 */
function regenerateCronToken(): string {
    $token = bin2hex(random_bytes(16));

    // Повреждённый settings.json не перезаписываем: иначе в файле останется
    // только cron_token, а все настройки сайта будут потеряны.
    if (isSettingsFileBroken()) {
        notifySettingsBroken();
        return $token;
    }

    $settings = getSettingsData();
    $settings['cron_token'] = $token;
    saveData('settings', $settings);
    return $token;
}

/**
 * Сохраняет данные в JSON-файл с красивым форматированием
 *
 * @param string $fileName Имя файла без расширения (например, 'settings')
 * @param array $data Данные для сохранения в виде ассоциативного массива
 * @return bool true при успешной записи, false при ошибке
 */
function saveData(string $fileName, array $data): bool {
    $path = DATA_DIR . "{$fileName}.json";
    $jsonString = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
    $result = safeFileWrite($path, $jsonString);
    
    if ($result) {
        clearDataCache($fileName);
    }
    return $result;
}

/**
 * Сохраняет данные страницы в файл data/pages/{id}.json
 *
 * @param string $id Идентификатор страницы
 * @param array $data Данные страницы для сохранения
 * @return bool true при успешной записи, false при ошибке
 */
function savePageData(string $id, array $data): bool {
    $filePath = DATA_DIR . 'pages/' . $id . '.json';
    $jsonString = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return safeFileWrite($filePath, $jsonString);
}

/**
 * Сохраняет меню
 * 
 * @param string $id ID меню
 * @param array $data Данные меню
 * @return bool true при успешной записи, false при ошибке
 */
function saveMenu(string $id, array $data): bool {
    $filePath = DATA_DIR . 'menus/' . $id . '.json';
    $jsonString = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return safeFileWrite($filePath, $jsonString);
}

/**
 * Сохраняет ID главного меню в settings.json
 * 
 * @param string|null $menuId ID главного меню
 * @return bool True в случае успешного сохранения, иначе false
 */
function setMainMenuId(?string $menuId): bool {
    $settings = getSettingsData();
    $settings['main_menu'] = $menuId;
    return saveData('settings', $settings);
}

/**
 * =========================================================================
 * Функции для flash-сообщений (тосты)
 * =========================================================================
 */

/**
 * Добавляет flash-сообщение в очередь сессии
 *
 * @param string $message Текст сообщения
 * @param string $type Тип: success, error, warning, info
 * @param int $duration Секунды до автозакрытия (0 = бесконечно)
 * @return void
 */
function setFlash(string $message, string $type = 'success', int $duration = 5): void {
    if (!isset($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }

    $_SESSION['flash_messages'][] = [
        'message' => $message,
        'type' => $type,
        'duration' => $duration
    ];
}

/**
 * Получает очередное flash-сообщение из сессии и удаляет его из очереди
 *
 * @return array|null Массив с message, type, duration или null
 */
function getFlash(): ?array {
    if (empty($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        unset($_SESSION['flash_messages']);
        return null;
    }

    $flash = array_shift($_SESSION['flash_messages']);
    if (empty($_SESSION['flash_messages'])) {
        unset($_SESSION['flash_messages']);
    }

    if (!is_array($flash)) {
        return null;
    }

    return [
        'message' => (string)($flash['message'] ?? ''),
        'type' => (string)($flash['type'] ?? 'success'),
        'duration' => intval($flash['duration'] ?? 5)
    ];
}

/**
 * Рендерит общий контейнер тостов, все flash-сообщения и клиентский API
 *
 * @return string HTML-код контейнера с тостами и скриптом
 */
function renderFlash(): string {
    static $rendered = false;

    if ($rendered) {
        return '';
    }
    $rendered = true;

    $typeClasses = [
        'success' => 'text-emerald-800 bg-emerald-50 border-emerald-100',
        'error'   => 'text-rose-800 bg-rose-50 border-rose-100',
        'warning' => 'text-amber-800 bg-amber-50 border-amber-100',
        'info'    => 'text-blue-800 bg-blue-50 border-blue-100'
    ];

    $iconClasses = [
        'success' => 'icon-circle-check',
        'error'   => 'icon-circle-x',
        'warning' => 'icon-circle-alert',
        'info'    => 'icon-info'
    ];

    $toasts = '';

    while ($flash = getFlash()) {
        $type = $flash['type'] ?? 'success';
        $duration = intval($flash['duration'] ?? 5);
        $isAutoClose = $duration > 0;

        $typeClass = $typeClasses[$type] ?? $typeClasses['success'];
        $iconClass = $iconClasses[$type] ?? $iconClasses['success'];
        $toastId = 'toast-' . uniqid();

        $toasts .= '<div id="' . $toastId . '" role="status"
         class="pointer-events-auto bg-white border rounded-xl shadow-xl p-5 animate-slide-in ' . $typeClass . '"
         data-toast-item="1"
         data-duration="' . $duration . '"
         data-autoclose="' . ($isAutoClose ? 'true' : 'false') . '">';

        $toasts .= '<div class="flex items-center gap-4">';
        $toasts .= '<div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center bg-white/50">';
        $toasts .= '<span class="' . $iconClass . ' !text-4xl"></span>';
        $toasts .= '</div>';
        $toasts .= '<div class="flex-1 min-w-0">';
        $toasts .= '<p class="text-sm font-medium">' . e($flash['message']) . '</p>';
        $toasts .= '</div>';
        $toasts .= '<button type="button" data-toast-close="1" aria-label="Закрыть уведомление" class="flex-shrink-0 w-8 h-8 rounded-lg flex items-center justify-center text-current opacity-50 hover:opacity-80 hover:bg-white/20 transition-all cursor-pointer">';
        $toasts .= '<span class="icon-x text-lg"></span>';
        $toasts .= '</button>';
        $toasts .= '</div>';

        if ($isAutoClose) {
            $toasts .= '<div class="mt-3 w-full h-1 bg-white/30 rounded-full overflow-hidden">';
            $toasts .= '<div class="toast-progress h-full rounded-full" style="width: 100%;"></div>';
            $toasts .= '</div>';
        }

        $toasts .= '</div>';
    }

    $html = '<div id="js-toast-container" class="fixed top-24 right-4 md:right-6 z-[9999] flex flex-col gap-3 w-[calc(100%_-_2rem)] max-w-md pointer-events-none" aria-live="polite" aria-atomic="false">';
    $html .= $toasts;
    $html .= '</div>';
    $html .= getToastScript();

    return $html;
}

/**
 * Возвращает скрипт и стили общего стека тостов (только один раз).
 *
 * @param bool $force Вывести повторно, даже если уже выводили
 * @return string HTML/JS или пустая строка при повторном вызове
 */
function getToastScript(bool $force = false): string {
    static $loaded = false;
    if ($loaded && !$force) {
        return '';
    }
    $loaded = true;

    return <<<'HTML'
<style>
    @keyframes toastProgress {
        from { width: 100%; }
        to { width: 0%; }
    }
    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(100px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    .animate-slide-in {
        animation: slideIn 0.3s ease forwards;
    }
    .toast-progress {
        background-color: currentColor;
        opacity: 0.5;
    }
    @media (prefers-reduced-motion: reduce) {
        .animate-slide-in {
            animation: none;
        }
        .toast-progress {
            animation: none !important;
        }
    }
</style>
<script>
    (function() {
        "use strict";

        if (window.AlpinToast) {
            return;
        }

        var typeClasses = {
            success: "text-emerald-800 bg-emerald-50 border-emerald-100",
            error:   "text-rose-800 bg-rose-50 border-rose-100",
            warning: "text-amber-800 bg-amber-50 border-amber-100",
            info:    "text-blue-800 bg-blue-50 border-blue-100"
        };

        var iconClasses = {
            success: "icon-circle-check",
            error:   "icon-circle-x",
            warning: "icon-circle-alert",
            info:    "icon-info"
        };

        function getContainer() {
            var container = document.getElementById("js-toast-container");
            if (container) {
                return container;
            }

            container = document.createElement("div");
            container.id = "js-toast-container";
            container.className = "fixed top-24 right-4 md:right-6 z-[9999] flex flex-col gap-3 w-[calc(100%_-_2rem)] max-w-md pointer-events-none";
            container.setAttribute("aria-live", "polite");
            container.setAttribute("aria-atomic", "false");
            document.body.appendChild(container);

            return container;
        }

        function scheduleAutoClose(toast, duration) {
            if (!toast || !(duration > 0)) {
                return;
            }

            var progressBar = toast.querySelector(".toast-progress");
            if (progressBar) {
                progressBar.style.animation = "toastProgress " + duration + "s linear forwards";
            }

            toast._alpinToastTimer = window.setTimeout(function() {
                closeToast(toast);
            }, duration * 1000);
        }

        function closeToast(target) {
            if (!target) {
                return;
            }

            var toast = target.nodeType === 1 && target.matches && target.matches("[data-toast-item]")
                ? target
                : (target.closest ? target.closest("[data-toast-item]") : null);

            if (!toast || toast._alpinToastClosing) {
                return;
            }

            toast._alpinToastClosing = true;
            if (toast._alpinToastTimer) {
                window.clearTimeout(toast._alpinToastTimer);
                toast._alpinToastTimer = null;
            }

            toast.style.transition = "all 0.3s ease";
            toast.style.opacity = "0";
            toast.style.transform = "translateX(100px)";

            window.setTimeout(function() {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 300);
        }

        function showToast(message, type, duration) {
            type = type || "success";
            duration = (duration === undefined || duration === null || duration === "") ? 5 : Number(duration);
            if (!isFinite(duration)) {
                duration = 5;
            }

            var typeClass = typeClasses[type] || typeClasses.success;
            var iconClass = iconClasses[type] || iconClasses.success;

            var toast = document.createElement("div");
            toast.setAttribute("role", "status");
            toast.setAttribute("data-toast-item", "1");
            toast.setAttribute("data-duration", String(duration));
            toast.setAttribute("data-autoclose", duration > 0 ? "true" : "false");
            toast.className = "pointer-events-auto bg-white border rounded-xl shadow-xl p-5 animate-slide-in " + typeClass;

            toast.innerHTML = '<div class="flex items-center gap-4">'
                + '<div class="flex-shrink-0 w-12 h-12 rounded-full flex items-center justify-center bg-white/50">'
                + '<span class="' + iconClass + ' !text-4xl"></span>'
                + '</div>'
                + '<div class="flex-1 min-w-0"><p class="text-sm font-medium"></p></div>'
                + '<button type="button" data-toast-close="1" aria-label="Закрыть уведомление" class="flex-shrink-0 w-8 h-8 rounded-lg flex items-center justify-center text-current opacity-50 hover:opacity-80 hover:bg-white/20 transition-all cursor-pointer">'
                + '<span class="icon-x text-lg"></span>'
                + '</button>'
                + '</div>';

            if (duration > 0) {
                toast.innerHTML += '<div class="mt-3 w-full h-1 bg-white/30 rounded-full overflow-hidden">'
                    + '<div class="toast-progress h-full rounded-full" style="width: 100%;"></div>'
                    + '</div>';
            }

            toast.querySelector("p").textContent = message === null || message === undefined ? "" : String(message);
            getContainer().appendChild(toast);
            scheduleAutoClose(toast, duration);

            return toast;
        }

        document.addEventListener("click", function(event) {
            var closeButton = event.target && event.target.closest
                ? event.target.closest("[data-toast-close]")
                : null;
            if (!closeButton) {
                return;
            }
            event.preventDefault();
            closeToast(closeButton);
        });

        document.querySelectorAll("[data-toast-item][data-autoclose=\"true\"]").forEach(function(toast) {
            var duration = parseInt(toast.getAttribute("data-duration"), 10);
            scheduleAutoClose(toast, duration > 0 ? duration : 5);
        });

        window.AlpinToast = {
            show: showToast,
            close: closeToast
        };
        window.closeToast = closeToast;
    })();
</script>
HTML;
}

/**
 * Рендерит скрытую sticky-полосу предупреждения об истечении сессии.
 * Показывается клиентским таймером (config/js/main.js) за N секунд до конца.
 *
 * @param int $lifetime Время жизни сессии в секундах.
 * @return string HTML-код полосы.
 */
function renderSessionNotice(int $lifetime): string {
    $lifetime = max(60, $lifetime);
    $warn = min(120, max(10, intdiv($lifetime, 2)));

    $html  = '<div id="js-session-notice" class="hidden sticky top-20 z-30 animate-fade-in" role="status" aria-live="polite"';
    $html .= ' data-lifetime="' . $lifetime . '"';
    $html .= ' data-warn="' . $warn . '"';
    $html .= ' data-ping-url="index.php?ajax=session_ping"';
    $html .= ' data-login-url="index.php?msg=timeout">';
    $html .= '<div class="border-b border-amber-200 bg-amber-50 px-4 md:px-6 py-3">';
    $html .= '<div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4">';
    $html .= '<span class="icon-clock text-lg text-amber-700 flex-shrink-0"></span>';
    $html .= '<p class="flex-1 text-sm text-amber-900">';
    $html .= 'Сессия истекает через <span class="font-mono font-bold" data-session-countdown aria-live="off">' . gmdate('i:s', $warn) . '</span>. ';
    $html .= '<span class="text-amber-700/80">Несохранённые изменения будут потеряны.</span>';
    $html .= '</p>';
    $html .= '<button type="button" class="js-session-extend flex-shrink-0 bg-amber-700 hover:bg-amber-800 text-white text-sm font-bold px-4 py-2 rounded-xl transition-colors cursor-pointer">Продолжить сессию</button>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    return $html;
}

/**
 * 2. ОБРАБОТКА СОХРАНЕНИЯ НАСТРОЕК САЙТА
 */

/**
 * Значение чекбокса из POST: '1' — включён, отсутствие или '0' — выключен.
 * Единая замена повторяющемуся isset($_POST[x]) && $_POST[x] == '1'.
 *
 * @param string $name Имя поля
 * @return bool
 */
function post_flag(string $name): bool {
    return isset($_POST[$name]) && $_POST[$name] == '1';
}

/**
 * Синхронизирует css/custom.css с полем custom_css из настроек.
 *
 * Пустое значение удаляет файл: иначе на сайте остались бы старые стили,
 * которых в настройках уже нет.
 *
 * @param array $settings Настройки сайта
 * @return void
 */
function applyCustomCssFromSettings(array $settings): void {
    $customCssFile = APP_ROOT . '/css/custom.css';
    $customCssValue = (string)($settings['custom_css'] ?? '');

    if (trim($customCssValue) !== '') {
        if (!safeFileWrite($customCssFile, $customCssValue)) {
            logAction('settings_save', 'Не удалось записать css/custom.css', 'ERROR');
        }
    } elseif (is_file($customCssFile) && !@unlink($customCssFile)) {
        logAction('settings_save', 'Не удалось удалить css/custom.css', 'ERROR');
    }
}

/**
 * Скачивает текущие настройки сайта одним JSON-файлом.
 *
 * Отдаёт data/settings.json в формате pretty print с заголовком
 * Content-Disposition: attachment. Вызывается только после проверки CSRF.
 *
 * @return void
 */
function handleExportSettings(): void {
    if (isSettingsFileBroken()) {
        setFlash('Файл data/settings.json повреждён — экспорт невозможен. Восстановите его из резервной копии.', 'error', 8);
        header('Location: index.php?tab=config_vars');
        exit;
    }

    if (!is_file(DATA_DIR . 'settings.json')) {
        setFlash('Файл data/settings.json не найден — экспортировать нечего.', 'error', 8);
        header('Location: index.php?tab=config_vars');
        exit;
    }

    $settings = getSettingsData(true);
    if (empty($settings)) {
        setFlash('Файл data/settings.json пуст — экспортировать нечего.', 'error', 8);
        header('Location: index.php?tab=config_vars');
        exit;
    }

    $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        logAction('settings_save', 'Ошибка экспорта настроек сайта в JSON', 'ERROR');
        setFlash('Не удалось сформировать JSON настроек.', 'error', 8);
        header('Location: index.php?tab=config_vars');
        exit;
    }

    logAction('settings_save', 'Настройки сайта экспортированы в JSON', 'INFO');

    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="alpin-cms-settings-' . date('Ymd-His') . '.json"');
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: no-store, max-age=0, must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . strlen($json));

    echo $json;
    exit;
}

/**
 * Разбирает и проверяет JSON, загруженный для импорта настроек.
 *
 * Ожидается объект верхнего уровня. HTML-поля проверяются теми же
 * правилами, что и при обычном сохранении из формы.
 *
 * @param string $raw Содержимое загруженного файла
 * @return array ['settings' => array|null, 'error' => string]
 */
function parseImportedSettings(string $raw): array {
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }

    $raw = trim($raw);
    if ($raw === '') {
        return ['settings' => null, 'error' => 'Файл пуст.'];
    }

    $decoded = json_decode($raw);
    if (json_last_error() !== JSON_ERROR_NONE || !($decoded instanceof stdClass)) {
        return ['settings' => null, 'error' => 'Файл не является корректным JSON-объектом настроек.'];
    }

    $settings = json_decode($raw, true);
    if (!is_array($settings)) {
        return ['settings' => null, 'error' => 'Не удалось прочитать настройки из файла.'];
    }
    if (empty($settings)) {
        return ['settings' => null, 'error' => 'Файл не содержит настроек.'];
    }

    $htmlFields = [
        'name'            => 'Название компании',
        'slogan'          => 'Слоган',
        'footer_copyright' => 'Текст копирайта',
    ];
    foreach ($htmlFields as $key => $label) {
        if (!array_key_exists($key, $settings)) {
            continue;
        }
        if (!is_string($settings[$key])) {
            return ['settings' => null, 'error' => 'Поле "' . $label . '" должно быть строкой.'];
        }
        $error = validateHtml($settings[$key]);
        if ($error !== null) {
            return ['settings' => null, 'error' => 'Поле "' . $label . '": ' . $error];
        }
        $settings[$key] = sanitizeHtml($settings[$key]);
    }

    $arrayFields = [
        'theme',
        'socials',
        'minify_exceptions',
        'config_sections_order',
        'config_sections_hidden',
        'log_settings',
        'search',
    ];
    foreach ($arrayFields as $key) {
        if (array_key_exists($key, $settings) && !is_array($settings[$key])) {
            return ['settings' => null, 'error' => 'Поле "' . $key . '" должно быть объектом или массивом.'];
        }
    }

    return ['settings' => $settings, 'error' => ''];
}

/**
 * Восстанавливает настройки сайта из загруженного JSON-файла.
 *
 * Полностью заменяет settings.json, синхронизирует custom.css, вызывает
 * хуки сохранения и сбрасывает кеш страниц.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleImportSettings(): array {
    if (empty($_FILES['settings_file']) || !is_array($_FILES['settings_file'])) {
        return ['success' => '', 'error' => 'Файл настроек не выбран.'];
    }

    $file = $_FILES['settings_file'];
    $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'Файл превышает допустимый размер загрузки на сервере.',
            UPLOAD_ERR_FORM_SIZE  => 'Файл слишком большой.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен не полностью.',
            UPLOAD_ERR_NO_FILE    => 'Файл настроек не выбран.',
            UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет временной папки для загрузки.',
            UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск сервера.',
            UPLOAD_ERR_EXTENSION  => 'Загрузка файла остановлена расширением PHP.',
        ];
        $message = $uploadErrors[$errorCode] ?? 'Не удалось загрузить файл настроек.';
        return ['success' => '', 'error' => $message];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['success' => '', 'error' => 'Файл не был загружен через форму.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        return ['success' => '', 'error' => 'Файл пуст.'];
    }
    if ($size > 1024 * 1024) {
        return ['success' => '', 'error' => 'Файл слишком большой: максимум 1 МБ.'];
    }

    $raw = @file_get_contents($tmpName);
    if ($raw === false) {
        return ['success' => '', 'error' => 'Не удалось прочитать загруженный файл.'];
    }

    $parsed = parseImportedSettings($raw);
    if ($parsed['error'] !== '' || !is_array($parsed['settings'])) {
        return ['success' => '', 'error' => $parsed['error'] ?: 'Некорректный файл настроек.'];
    }

    $newSettings = $parsed['settings'];
    $oldSettings = getSettingsData(true);

    // Хук «до сохранения настроек» — как при обычном сохранении формы.
    do_action('settings_before_save', $newSettings);

    if (!saveData('settings', $newSettings)) {
        logAction('settings_save', 'Ошибка импорта настроек сайта из JSON', 'ERROR');
        return ['success' => '', 'error' => 'Не удалось записать data/settings.json.'];
    }

    logAction('settings_save', 'Настройки сайта импортированы из JSON', 'INFO');
    applyCustomCssFromSettings($newSettings);

    // Секция «Почта» и прочие данные плагинов лежат вне settings.json —
    // импорт их не затрагивает, но сбрасываем кеш страниц целиком.
    clearPageCache();

    $oldMinify = !empty($oldSettings['assets_minify']);
    $newMinify = !empty($newSettings['assets_minify']);
    if (!$oldMinify && $newMinify) {
        createMinFilesForAllModules($newSettings);
    }

    do_action('settings_saved', $oldSettings, $newSettings);

    return ['success' => 'Настройки сайта импортированы из JSON.', 'error' => ''];
}

/**
 * Сохраняет настройки сайта из формы «Настройки».
 *
 * Валидирует HTML-поля, собирает `settings.json`, применяет фильтры
 * плагинов и пишет файл через `safeFileWrite()`.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleSaveSettings(): array {
    $cleanPhone = preg_replace('/[^0-9+]/', '', $_POST['set_phone'] ?? '');
    // Если остались только символы «+» без цифр — считаем пустым
    if (preg_replace('/[^0-9]/', '', $cleanPhone) === '') {
        $cleanPhone = '';
    }
    
    // === ВАЛИДАЦИЯ HTML-ПОЛЕЙ ===
    $name = trim($_POST['set_name'] ?? '');
    $slogan = trim($_POST['set_slogan'] ?? '');
    $footerCopyright = trim($_POST['footer_copyright'] ?? '');
    
    $htmlFields = [
        'Название компании' => $name,
        'Слоган' => $slogan,
        'Текст копирайта' => $footerCopyright,
    ];
    
    foreach ($htmlFields as $label => $value) {
        $error = validateHtml($value);
        if ($error !== null) {
            logAction('settings_save', 'Недопустимый HTML в поле "' . $label . '": ' . $error, 'ERROR');
            return ['success' => '', 'error' => 'Поле "' . $label . '": ' . $error];
        }
    }
    
    // Санитизация
    $name = sanitizeHtml($name);
    $slogan = sanitizeHtml($slogan);
    $footerCopyright = sanitizeHtml($footerCopyright);
    
    // === ВАЛИДАЦИЯ EMAIL ===
    $email = trim($_POST['set_email'] ?? '');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        logAction('settings_save', 'Некорректный email: ' . $email, 'ERROR');
        return ['success' => '', 'error' => 'Некорректный email.'];
    }
    
    // Социальные сети (массив)
    $socials = [];
    if (isset($_POST['socials']) && is_array($_POST['socials'])) {
        foreach ($_POST['socials'] as $id => $url) {
            $url = trim($url);
            if (!empty($url)) {
                $socials[] = ['id' => $id, 'url' => $url];
            }
        }
    }
    
    // Читаем исключения из скрытого поля
    $exceptionsJson = $_POST['minify_exceptions_hidden'] ?? '{}';
    $exceptionsData = json_decode($exceptionsJson, true);
    
    $modules = getModulesData();
    $minifyExceptions = [];
    foreach (array_keys($modules) as $id) {
        $cssKey = 'minify_exclude_css[' . $id . ']';
        $jsKey = 'minify_exclude_js[' . $id . ']';
        
        $minifyExceptions[$id] = [
            'css' => isset($exceptionsData[$cssKey]) && $exceptionsData[$cssKey] == '1',
            'js' => isset($exceptionsData[$jsKey]) && $exceptionsData[$jsKey] == '1'
        ];
    }
    
    // Полное сохранение приходит только из формы сайта (settings_full=1).
    // Форма плагина шлёт лишь свои поля, её POST ядро из нуля не пересобирает.
    $isFullSave = post_flag('settings_full');

    // Брейкпоинт бургера подставляется в классы Tailwind — только allowlist.
    $burgerBreakpoint = trim($_POST['burger_breakpoint'] ?? 'md');
    if (!in_array($burgerBreakpoint, getBurgerBreakpointOptions(), true)) {
        $burgerBreakpoint = 'md';
    }

    // Вариант шапки/подвала подставляется в путь include — только существующий каталог.
    $headerVariant = $_POST['header_variant'] ?? 'default';
    if (!is_string($headerVariant) || !isValidId($headerVariant)
        || !is_dir(APP_ROOT . '/templates/headers/' . $headerVariant)) {
        $headerVariant = 'default';
    }

    $footerVariant = $_POST['footer_variant'] ?? 'default';
    if (!is_string($footerVariant) || !isValidId($footerVariant)
        || !is_dir(APP_ROOT . '/templates/footers/' . $footerVariant)) {
        $footerVariant = 'default';
    }

    // Страница 404: пусто — отдавать встроенный шаблон templates/404.php
    $page404Id = trim((string)($_POST['set_page_404_id'] ?? ''));
    if ($page404Id !== '' && (!isValidId($page404Id) || !loadPageById($page404Id))) {
        $page404Id = '';
    }

    // Хлебные крошки: подпись корня и разделитель — только из allowlist.
    // Подпись выводится через e(), поэтому HTML здесь не нужен.
    $breadcrumbsLabel = trim((string)($_POST['breadcrumbs_home_label'] ?? ''));
    if ($breadcrumbsLabel === '' || mb_strlen($breadcrumbsLabel) > 60) {
        $breadcrumbsLabel = 'Главная';
    }

    $breadcrumbsSeparator = (string)($_POST['breadcrumbs_separator'] ?? '/');
    if (!in_array($breadcrumbsSeparator, ['/', '>', '→', '•', '|'], true)) {
        $breadcrumbsSeparator = '/';
    }

    // Анимация секций: режим из allowlist. Старые значения true/false читаются
    // в base.php как fade/off, поэтому здесь допускаем только известные режимы.
    $scrollAnimationModes = ['off', 'fade', 'slide', 'zoom', 'flip', 'wipe', 'blur'];
    $scrollAnimationMode = (string)($_POST['scroll_animations'] ?? 'fade');
    if (!in_array($scrollAnimationMode, $scrollAnimationModes, true)) {
        $scrollAnimationMode = 'fade';
    }

    $siteSettings = [
        // БЛОК 1: Контактная информация
        'name'    => $name,
        'slogan'  => $slogan,
        'phone'   => $cleanPhone,
        'email'   => $email,
        'address' => trim($_POST['set_address'] ?? ''),
        
        // БЛОК 2: Визуальные элементы
        'logo'    => trim($_POST['set_logo'] ?? ''),
        'favicon' => trim($_POST['set_favicon'] ?? ''),
        'scroll_animations' => $scrollAnimationMode,

        // БЛОК 2.1: Хлебные крошки (поля были в форме, но не сохранялись)
        'breadcrumbs_enabled'        => post_flag('breadcrumbs_enabled'),
        'breadcrumbs_show_on_home'   => post_flag('breadcrumbs_show_on_home'),
        'breadcrumbs_show_home_root' => post_flag('breadcrumbs_show_home_root'),
        'breadcrumbs_home_label'     => $breadcrumbsLabel,
        'breadcrumbs_separator'      => $breadcrumbsSeparator,
        
        // БЛОК 3: Цветовая схема (ТОЛЬКО СВЕТЛАЯ)
        'theme' => [
            'primary_color' => trim($_POST['theme_primary_color'] ?? '#10B981'),
            'primary_dark' => trim($_POST['theme_primary_dark'] ?? '#059669'),
            'light' => [
                'bg_main' => trim($_POST['theme_light_bg_main'] ?? '#FFFFFF'),
                'bg_card' => trim($_POST['theme_light_bg_card'] ?? '#FFFFFF'),
                'bg_section' => trim($_POST['theme_light_bg_section'] ?? '#F8FAFC'),
                'text_main' => trim($_POST['theme_light_text_main'] ?? '#334155'),
                'text_muted' => trim($_POST['theme_light_text_muted'] ?? '#64748B'),
                'border_color' => trim($_POST['theme_light_border_color'] ?? '#F1F5F9'),
            ],
        ],
        
        // БЛОК 4: Настройки хедера (БЕЗ theme_toggle_enabled)
        'header_variant' => $headerVariant,
        'header_fixed' => post_flag('header_fixed'),
        'burger_enabled' => post_flag('burger_enabled'),
        'burger_breakpoint' => $burgerBreakpoint,
                
        // БЛОК 5: Настройки футера
        'footer_variant' => $footerVariant,
        'footer_copyright' => $footerCopyright,
        
        // БЛОК 6: SEO настройки
        'meta_title'       => trim($_POST['set_meta_title'] ?? ''),
        'meta_description' => trim($_POST['set_meta_description'] ?? ''),
        'meta_keywords'    => trim($_POST['set_meta_keywords'] ?? ''),
        'page_404_id'      => $page404Id,
        
        // БЛОК 7: Расширенные SEO (Open Graph + Twitter)
        'og_title'            => trim($_POST['set_og_title'] ?? ''),
        'og_description'      => trim($_POST['set_og_description'] ?? ''),
        'og_image'            => trim($_POST['set_og_image'] ?? ''),
        'og_url'              => trim($_POST['set_og_url'] ?? ''),
        'twitter_title'       => trim($_POST['set_twitter_title'] ?? ''),
        'twitter_description' => trim($_POST['set_twitter_description'] ?? ''),
        'twitter_image'       => trim($_POST['set_twitter_image'] ?? ''),
        
        // БЛОК 8: Социальные сети (массив)
        'socials' => $socials,
        
        // БЛОК 9: Произвольный код
        'custom_css' => trim($_POST['set_custom_css'] ?? ''),
        'custom_js'  => trim($_POST['set_custom_js'] ?? ''),
    
        // БЛОК 10: Минификация
        'assets_minify' => post_flag('assets_minify'),
        'assets_combine' => post_flag('assets_combine'),
        'minify_exceptions' => $minifyExceptions,
        
        // БЛОК 11: Кеширование страниц
        'cache_enabled' => post_flag('cache_enabled'),
        'cache_ttl' => intval($_POST['cache_ttl'] ?? 86400),

        // БЛОК 12: Порядок и видимость секций
        'config_sections_order' => json_decode($_POST['config_sections_order_json'] ?? '[]', true) ?: [],
        'config_sections_hidden' => json_decode($_POST['config_sections_hidden_json'] ?? '[]', true) ?: [],
        
        // === СОХРАНЯЕМ ПОЛЯ, КОТОРЫЕ НЕ В ФОРМЕ ===
        'home_page_id' => getHomePageId(),
        'main_menu'    => getMainMenuId(),
        'cron_token'   => (function() {
            $posted = trim($_POST['cron_token'] ?? '');
            if (preg_match('/^[a-f0-9]{32}$/i', $posted)) {
                return $posted;
            }
            return getCronToken();
        })(),
    ];

    // Форма сайта — пересобираем настройки ядра из POST.
    // Форма плагина — берём текущие настройки и меняем только присланные поля.
    $currentSettings = getSettingsData(true);
    $newSettings = $isFullSave ? $siteSettings : $currentSettings;

    // Ключи, которых нет в форме сайта (настройки выключенных плагинов, кастомные
    // поля), сохраняем как есть — иначе полное сохранение их удалит.
    if ($isFullSave) {
        foreach ($currentSettings as $key => $value) {
            if (!array_key_exists($key, $newSettings)) {
                $newSettings[$key] = $value;
            }
        }
    }

    // Даем плагинам возможность добавить/изменить свои настройки
    $newSettings = apply_filters('save_settings_data', $newSettings);
    
    $oldSettings = $currentSettings;

    // Источник сохранения (сайт или плагин) — для флеша и записи в лог, включая ветку ошибки
    $source = $_POST['settings_source'] ?? 'сайта';
    // Валидация: только кириллица, пробелы и дефис (защита от инъекций)
    if (!preg_match('#^[а-яё\s\-]+$#iu', $source)) {
        $source = 'сайта';
    }
    $source = trim($source);

    // Хук «до сохранения настроек» (для будущих плагинов)
    do_action('settings_before_save', $newSettings);

    if (saveData('settings', $newSettings)) {
        logAction('settings_save', 'Настройки сайта обновлены', 'INFO');

        // Пользовательский CSS — отдельным файлом: инлайновый <style> браузер
        // не кеширует.
        applyCustomCssFromSettings($newSettings);

        // Плагины: настройки сохранены (SEO, кеш, .min и т.п.)
        do_action('settings_saved', $oldSettings, $newSettings);

        // Секция «Почта»: свои поля форма сайта шлёт сюда, но живут они
        // в отдельном mail_config.json, а не в settings.json.
        $mailError = '';
        if (post_flag('mail_config_section')) {
            $mailResult = mail_save_from_post($_POST);
            if (empty($mailResult['success'])) {
                $mailError = (string)($mailResult['error'] ?? 'не удалось сохранить настройки почты');
            }
        }

        // Настройки влияют на все страницы (контакты, логотип, custom_css,
        // варианты хедера и футера, настройки ассетов) — сбрасываем кеш
        // целиком, иначе он отдаёт старую вёрстку до истечения TTL.
        clearPageCache();

        // === АВТОМАТИЧЕСКОЕ СОЗДАНИЕ .min ПРИ ВКЛЮЧЕНИИ ===
        $oldMinify = $oldSettings['assets_minify'] ?? false;
        $newMinify = $newSettings['assets_minify'] ?? false;
        
        if (!$oldMinify && $newMinify) {
            createMinFilesForAllModules($newSettings);
        }
        
        if ($mailError !== '') {
            setFlash('Настройки ' . $source . ' сохранены, но почта: ' . $mailError, 'warning', 8);
        } else {
            setFlash('Настройки ' . $source . ' успешно сохранены!');
        }
        
        // Проверяем, откуда пришел запрос (для возврата на нужную вкладку
        // и открытую секцию настроек)
        $returnUrl = $_POST['return_url'] ?? 'index.php?tab=config_vars';
        // Валидация URL (защита от Open Redirect): только admin-вкладка
        // и якорь секции настроек
        if (!preg_match('~^index\.php\?tab=[a-z_]+(?:#section-[a-z0-9_-]+)?$~i', $returnUrl)) {
            $returnUrl = 'index.php?tab=config_vars';
        }
        
        header('Location: ' . $returnUrl);
        exit;
    }
    logAction('settings_save', 'Ошибка сохранения настроек ' . $source, 'ERROR');
    return ['success' => '', 'error' => 'Ошибка записи на диск.'];
}

// ===== 3. ОБРАБОТКА ИЗМЕНЕНИЙ БЕЗОПАСНОСТИ, НАСТРОЕК БРУТФОРСА И IP-ЛОГОВ =====

/**
 * Проверяет текущий пароль из модалки и выдаёт подтверждение действия.
 *
 * Вызывается AJAX-запросом (`security_confirm`) до отправки основной формы.
 * Пароль никуда не сохраняется; при третьей ошибке возвращает `logout`,
 * и клиент уводит администратора на страницу входа.
 *
 * @return array ['ok' => bool, 'error' => string, 'logout' => bool]
 */
function handleSecurityConfirmation(): array {
    header('Content-Type: application/json');

    $action = (string)($_POST['confirm_action'] ?? '');
    $allowed = ['save', 'unban', 'ban'];

    if (!in_array($action, $allowed, true)) {
        return ['ok' => false, 'error' => 'Неизвестное действие для подтверждения.', 'logout' => false];
    }

    $check = verifySecurityPassword((string)($_POST['sec_current_password'] ?? ''));
    if (empty($check['ok'])) {
        if (!empty($check['logout'])) {
            endAdminSession();
        }
        return $check;
    }

    issueSecurityConfirmation($action);

    return ['ok' => true, 'error' => '', 'logout' => false];
}

/**
 * Снимает блокировку IP из журнала попыток входа.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleActionUnban(): array {
    $confirmError = requireSecurityConfirmation('unban');
    if ($confirmError !== null) { return $confirmError; }

    $unbanIp = trim($_POST['unban_ip'] ?? '');
    if ($unbanIp === '') { return ['success' => '', 'error' => '']; }

    // Под блокировкой: параллельная неудачная попытка не должна затереться
    // при перезаписи файла.
    $found = false;
    $saved = updateLoginAttempts(function (array &$bfData) use ($unbanIp, &$found): bool {
        if (!isset($bfData['attempts'][$unbanIp])) {
            return false;
        }
        $found = true;
        unset($bfData['attempts'][$unbanIp]);
        return true;
    });

    if ($found && $saved) {
        consumeSecurityConfirmation('unban');
        return ['success' => "IP-адрес {$unbanIp} успешно разблокирован!", 'error' => ''];
    }
    return ['success' => '', 'error' => 'Ошибка при сохранении лога блокировок.'];
}

/**
 * Заносит IP в постоянный чёрный список вручную.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleActionManualBan(): array {
    $confirmError = requireSecurityConfirmation('ban');
    if ($confirmError !== null) { return $confirmError; }

    $manualIp = trim($_POST['manual_ban_ip'] ?? '');
    if (!filter_var($manualIp, FILTER_VALIDATE_IP)) {
        return ['success' => '', 'error' => 'Некорректный формат IP-адреса!'];
    }

    $saved = updateLoginAttempts(function (array &$bfData) use ($manualIp): bool {
        if (!isset($bfData['attempts'])) { $bfData['attempts'] = []; }
        if (!isset($bfData['settings'])) {
            $bfData['settings'] = ['max_attempts' => 5, 'lockout_time' => 15, 'permanent_trigger_count' => 3, 'permanent_trigger_period' => 24];
        }

        $bfData['attempts'][$manualIp] = [
            'count'        => intval($bfData['settings']['max_attempts']),
            'last_time'    => time(),
            'bans_count'   => intval($bfData['attempts'][$manualIp]['bans_count'] ?? 0) + 1,
            'bans_history' => $bfData['attempts'][$manualIp]['bans_history'] ?? [],
            'permanent'    => true
        ];
        return true;
    });

    if ($saved) {
        consumeSecurityConfirmation('ban');
        return ['success' => "IP-адрес {$manualIp} успешно занесен в вечный черный список!", 'error' => ''];
    }
    return ['success' => '', 'error' => 'Ошибка при записи в черный список.'];
}

/**
 * Сохраняет логин, пароль и параметры защиты от брутфорса.
 *
 * Сохранение формы требует текущий пароль: иначе украденная сессия поднимает
 * `max_attempts` и ослабляет защиту входа. При смене логина или пароля
 * завершает сессию и уводит на повторный вход.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleSaveSecurity(): array {
    $newLogin    = trim($_POST['sec_login'] ?? '');
    $newPass     = $_POST['sec_password'] ?? '';
    $currentPass = $_POST['sec_current_password'] ?? '';
    
    $pepper = file_exists(CMS_PEPPER_FILE) ? trim(file_get_contents(CMS_PEPPER_FILE)) : '';
    $currentCreds = file_exists(CMS_CREDS_FILE) ? (json_decode(file_get_contents(CMS_CREDS_FILE), true) ?? []) : [];
    
    if (empty($pepper) || empty($currentCreds)) { 
        return ['success' => '', 'error' => 'Системная ошибка безопасности. Запись невозможна.']; 
    }
    if ($newLogin === '') { 
        return ['success' => '', 'error' => 'Логин администратора не может быть пустым!']; 
    }
    
    $currentLogin = (string)($currentCreds['login'] ?? '');
    $loginChanged = $newLogin !== $currentLogin;
    $passChanged  = $newPass !== '';
    
    if ($loginChanged && !$passChanged) {
        return ['success' => '', 'error' => 'При изменении имени пользователя необходимо обязательно указать новый пароль!'];
    }

    // Настройки безопасности — это и учётные данные, и лимиты брутфорса.
    // Сохранение формы всегда требует текущий пароль: иначе украденная сессия
    // поднимает max_attempts и снимает блокировку входа.
    $bfPosted = [
        'max_attempts'             => max(1, intval($_POST['bf_max_attempts'] ?? 5)),
        'lockout_time'             => max(1, intval($_POST['bf_lockout_time'] ?? 15)),
        'permanent_trigger_count'  => max(1, intval($_POST['bf_perm_count'] ?? 3)),
        'permanent_trigger_period' => max(1, intval($_POST['bf_perm_period'] ?? 24)),
        'session_timeout'          => max(1, min(1440, intval($_POST['bf_session_timeout'] ?? 20)))
    ];

    // Пароль пришёл либо подтверждением из модалки, либо аварийным полем
    // формы (JavaScript отключён). Ошибка валидации полей выше подтверждение
    // не сжигает: его можно использовать после исправления.
    $confirmError = requireSecurityConfirmation('save', (string)$currentPass);
    if ($confirmError !== null) {
        return $confirmError;
    }

    // Проверка пароля уже выполнена в requireSecurityConfirmation().
    if ($passChanged) {
        $secureMix = hash_hmac('sha256', $newPass, $newLogin . $pepper);
        $finalHash = password_hash($secureMix, PASSWORD_DEFAULT);
    } else {
        $finalHash = $currentCreds['password_hash'];
    }
    
    $newCredsData = ['login' => $newLogin, 'password_hash' => $finalHash];
    if (!safeFileWrite(CMS_CREDS_FILE, json_encode($newCredsData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))) {
        logAction('security_save', 'Ошибка сохранения настроек учетной записи', 'ERROR');
        return ['success' => '', 'error' => 'Ошибка системы при сохранении данных доступа.'];
    }
    logAction('security_save', 'Настройки учетной записи обновлены (логин: ' . $newLogin . ')', 'INFO');

    // Лимиты уже проверены и нормализованы выше. Снимок читаем здесь, после
    // подтверждения: в аварийном пути без JS оно снимает серию ошибок, и старый
    // снимок вернул бы её обратно. Запись под блокировкой, чтобы не затереть
    // параллельно записанную попытку входа.
    updateLoginAttempts(function (array &$bfData) use ($bfPosted): bool {
        $bfData['settings'] = $bfPosted;
        if (!isset($bfData['attempts'])) { $bfData['attempts'] = []; }
        return true;
    });

    // Действие выполнено — одноразовое подтверждение больше не нужно.
    consumeSecurityConfirmation('save');
    
    $to = SITE_EMAIL;
    $subject = "=?utf-8?B?" . base64_encode("Оповещение безопасности | " . strip_tags(SITE_NAME)) . "?=";
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Неизвестен';
    $date = date('d.m.Y H:i:s');
    $message = "Внимание! На сайте " . strip_tags(SITE_NAME) . " были изменены настройки безопасности панели конфигурации.\n\n"
             . "Детали операции:\n"
             . "• Дата и время: {$date} (время сервера)\n"
             . "• IP-адрес: {$ip}\n"
             . "• Изменение логина: " . ($loginChanged ? "ДА (Новый логин: {$newLogin})" : "НЕТ") . "\n"
             . "• Изменение пароля: " . ($passChanged ? "ДА" : "НЕТ") . "\n"
             . "• Лимиты брутфорса: СОХРАНЕНЫ\n\n";
    
    $safeHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (!preg_match('#^[a-z0-9\-\.]+(:\d+)?$#i', $safeHost)) {
        $safeHost = 'localhost';
    }
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\nFrom: security@" . $safeHost . "\r\n";
    @mail($to, $subject, $message, $headers);

    if ($loginChanged || $passChanged) {
        $_SESSION['admin_auth'] = false;
        header('Location: index.php?msg=updated');
        exit;
    }
    logAction('security_save', 'Настройки безопасности успешно обновлены', 'INFO');
    return ['success' => 'Настройки учетной записи и параметры брутфорса успешно сохранены!', 'error' => ''];
}

/**
 * Проверяет, что IP-адрес является публичным (не локальным и не служебным).
 *
 * Нужен для загрузки изображений по ссылке: запрещаем SSRF на localhost,
 * приватные сети, loopback, link-local и IPv4-mapped IPv6.
 *
 * @param string $ip IP-адрес IPv4 или IPv6 (можно в квадратных скобках)
 * @return bool true, если адрес публичный
 */
function isPublicRemoteImageIp(string $ip): bool {
    $ip = trim($ip, "[] \t\n\r\0\x0B");
    if ($ip === '') {
        return false;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return false;
        }

        // IPv4-mapped (::ffff:a.b.c.d) и IPv4-compatible (::a.b.c.d):
        // filter_var считает такие адреса публичными, поэтому проверяем
        // вложенный IPv4 отдельно.
        $first12 = substr($packed, 0, 12);
        if ($first12 === "\0\0\0\0\0\0\0\0\0\0\xFF\xFF" || $first12 === str_repeat("\0", 12)) {
            $v4 = @inet_ntop(substr($packed, 12));
            if ($v4 === false) {
                return false;
            }
            return filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    return false;
}

/**
 * Проверяет URL для скачивания изображения.
 *
 * Разрешены только http/https без логина и пароля. Домен резолвится,
 * и все полученные адреса обязаны быть публичными.
 *
 * @param string      $url   Проверяемый URL
 * @param string|null $error Причина отказа (заполняется при ошибке)
 * @return bool
 */
function validateRemoteImageUrl(string $url, ?string &$error = null): bool {
    $error = null;

    if ($url === '' || strlen($url) > 2048) {
        $error = 'Некорректная ссылка на изображение.';
        return false;
    }

    if (preg_match('/[\x00-\x20\x7F]/', $url)) {
        $error = 'Ссылка содержит недопустимые символы.';
        return false;
    }

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        $error = 'Некорректная ссылка на изображение.';
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        $error = 'Некорректная ссылка на изображение.';
        return false;
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        $error = 'Разрешены только ссылки http:// и https://.';
        return false;
    }

    if (isset($parts['user']) || isset($parts['pass'])) {
        $error = 'Ссылки с логином и паролем не поддерживаются.';
        return false;
    }

    $host = strtolower(trim((string)($parts['host'] ?? '')));
    if ($host === '') {
        $error = 'Некорректная ссылка на изображение.';
        return false;
    }

    if ($host[0] === '[' && substr($host, -1) === ']') {
        $host = substr($host, 1, -1);
    }
    $host = rtrim($host, '.');

    if ($host === '' || $host === 'localhost' || substr($host, -10) === '.localhost') {
        $error = 'Ссылки на локальные и служебные адреса запрещены.';
        return false;
    }

    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        if (!isPublicRemoteImageIp($host)) {
            $error = 'Ссылки на локальные и служебные адреса запрещены.';
            return false;
        }
        return true;
    }

    $ips = [];
    $v4 = @gethostbynamel($host);
    if (is_array($v4)) {
        $ips = $v4;
    }

    if (function_exists('dns_get_record')) {
        $v6Records = @dns_get_record($host, DNS_AAAA);
        if (is_array($v6Records)) {
            foreach ($v6Records as $record) {
                if (!empty($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
    }

    $ips = array_values(array_unique($ips));
    if (empty($ips)) {
        $error = 'Не удалось определить адрес сайта по ссылке.';
        return false;
    }

    foreach ($ips as $ip) {
        if (!isPublicRemoteImageIp($ip)) {
            $error = 'Ссылки на локальные и служебные адреса запрещены.';
            return false;
        }
    }

    return true;
}

/**
 * Собирает абсолютный URL для редиректа относительно текущего адреса.
 *
 * @param string $baseUrl  Текущий URL
 * @param string $location Значение заголовка Location
 * @return string Абсолютный URL или пустая строка при ошибке
 */
function resolveRemoteRedirectUrl(string $baseUrl, string $location): string {
    $location = trim($location);
    if ($location === '') {
        return '';
    }

    if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $location)) {
        return preg_match('#^https?://#i', $location) ? $location : '';
    }

    $base = parse_url($baseUrl);
    if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
        return '';
    }

    $scheme = (string)$base['scheme'];
    $authority = (string)$base['host'];
    if (!empty($base['port'])) {
        $authority .= ':' . $base['port'];
    }

    if (strpos($location, '//') === 0) {
        return $scheme . ':' . $location;
    }

    $fragmentPos = strpos($location, '#');
    if ($fragmentPos !== false) {
        $location = substr($location, 0, $fragmentPos);
    }
    if ($location === '') {
        return '';
    }

    if ($location[0] === '/') {
        return $scheme . '://' . $authority . $location;
    }

    $basePath = (string)($base['path'] ?? '/');
    if ($basePath === '') {
        $basePath = '/';
    }

    if ($location[0] === '?') {
        return $scheme . '://' . $authority . $basePath . $location;
    }

    $query = '';
    $queryPos = strpos($location, '?');
    if ($queryPos !== false) {
        $query = substr($location, $queryPos);
        $location = substr($location, 0, $queryPos);
    }

    $dir = preg_replace('#/[^/]*$#', '/', $basePath);
    if ($dir === null || $dir === '') {
        $dir = '/';
    }

    $segments = explode('/', $dir . $location);
    $normalized = [];
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.') {
            continue;
        }
        if ($segment === '..') {
            array_pop($normalized);
            continue;
        }
        $normalized[] = $segment;
    }

    return $scheme . '://' . $authority . '/' . implode('/', $normalized) . $query;
}

/**
 * Выполняет один HTTP-запрос за изображением без автоматических редиректов.
 *
 * Размер тела ограничивается на лету, чтобы не держать в памяти большой ответ.
 *
 * @param string      $url     Проверенный URL
 * @param int         $maxSize Максимальный размер в байтах
 * @param string|null $error   Причина ошибки (заполняется при неудаче)
 * @return array{status:int,location:string,body:string}|null
 */
function fetchRemoteImageOnce(string $url, int $maxSize, ?string &$error = null): ?array {
    $error = null;

    if (function_exists('curl_init')) {
        $body = '';
        $tooLarge = false;
        $location = '';

        $ch = curl_init($url);
        if ($ch === false) {
            $error = 'Не удалось инициализировать запрос за изображением.';
            return null;
        }

        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_USERAGENT, 'AlPin-CMS-Media/1.0');
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $header) use (&$location) {
            $line = trim($header);
            if (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            }
            return strlen($header);
        });
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $chunk) use (&$body, &$tooLarge, $maxSize) {
            $chunkLength = strlen($chunk);
            if (strlen($body) + $chunkLength > $maxSize) {
                $tooLarge = true;
                return 0;
            }
            $body .= $chunk;
            return $chunkLength;
        });

        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($tooLarge || (defined('CURLE_FILESIZE_EXCEEDED') && $errno === CURLE_FILESIZE_EXCEEDED)) {
            $error = 'Изображение по ссылке больше допустимого лимита (' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' МБ).';
            return null;
        }
        if ($ok === false) {
            $error = 'Не удалось скачать изображение по ссылке.';
            return null;
        }

        return ['status' => $status, 'location' => $location, 'body' => $body];
    }

    if (ini_get('allow_url_fopen') != '1') {
        $error = 'На сервере недоступны ни cURL, ни allow_url_fopen.';
        return null;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: AlPin-CMS-Media/1.0\r\nAccept: image/*,*/*;q=0.8\r\n",
            'timeout' => 20,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    unset($http_response_header);
    $fp = @fopen($url, 'rb', false, $context);
    if ($fp === false) {
        $error = 'Не удалось скачать изображение по ссылке.';
        return null;
    }

    $headers = isset($http_response_header) ? $http_response_header : [];
    $body = @stream_get_contents($fp, $maxSize + 1);
    fclose($fp);

    $status = 0;
    $location = '';
    foreach ($headers as $header) {
        $line = trim((string)$header);
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches)) {
            $status = (int)$matches[1];
            $location = '';
            continue;
        }
        if (stripos($line, 'Location:') === 0) {
            $location = trim(substr($line, 9));
        }
    }

    if ($status === 0) {
        $error = 'Сервер по ссылке не вернул HTTP-ответ.';
        return null;
    }
    if (!is_string($body)) {
        $error = 'Не удалось прочитать ответ сервера.';
        return null;
    }
    if (strlen($body) > $maxSize) {
        $error = 'Изображение по ссылке больше допустимого лимита (' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' МБ).';
        return null;
    }

    return ['status' => $status, 'location' => $location, 'body' => $body];
}

/**
 * Скачивает изображение по URL во временный файл.
 *
 * Редиректы обрабатываются вручную: каждый следующий адрес снова проходит
 * проверку схемы и публичности IP. Лимит размера — MAX_UPLOAD_SIZE.
 *
 * @param string      $url   URL изображения
 * @param string|null $error Причина ошибки (заполняется при неудаче)
 * @return string|null Путь к временному файлу или null
 */
function downloadRemoteImage(string $url, ?string &$error = null): ?string {
    $error = null;
    $currentUrl = trim($url);
    $maxRedirects = 5;

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        if (!validateRemoteImageUrl($currentUrl, $error)) {
            return null;
        }

        $response = fetchRemoteImageOnce($currentUrl, MAX_UPLOAD_SIZE, $error);
        if ($response === null) {
            return null;
        }

        $status = (int)$response['status'];
        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            $location = (string)$response['location'];
            if ($location === '') {
                $error = 'Сервер вернул перенаправление без адреса.';
                return null;
            }
            if ($hop === $maxRedirects) {
                $error = 'Слишком много перенаправлений по ссылке.';
                return null;
            }
            $nextUrl = resolveRemoteRedirectUrl($currentUrl, $location);
            if ($nextUrl === '') {
                $error = 'Сервер вернул некорректное перенаправление.';
                return null;
            }
            $currentUrl = $nextUrl;
            continue;
        }

        if ($status < 200 || $status >= 300) {
            $error = 'Сервер по ссылке вернул ошибку (код ' . $status . ').';
            return null;
        }

        $body = (string)$response['body'];
        if ($body === '') {
            $error = 'По ссылке получен пустой файл.';
            return null;
        }

        $tmpPath = @tempnam(sys_get_temp_dir(), 'alpin_img_');
        if ($tmpPath === false) {
            $error = 'Не удалось создать временный файл для изображения.';
            return null;
        }
        if (!safeFileWrite($tmpPath, $body)) {
            @unlink($tmpPath);
            $error = 'Не удалось сохранить скачанное изображение.';
            return null;
        }

        return $tmpPath;
    }

    $error = 'Слишком много перенаправлений по ссылке.';
    return null;
}

/**
 * Определяет папку назначения для загрузки из медиа-модалки.
 *
 * @param string $rawSubFolder  Папка из data-folder (санируется)
 * @param bool   $uploadToRoot  Загружать в корень сайта
 * @return array{dir:string,relative_base:string,sub_folder:string}
 */
function resolveMediaUploadTarget(string $rawSubFolder, bool $uploadToRoot): array {
    $subFolder = preg_replace('/[^a-z0-9_-]/i', '', $rawSubFolder);

    if ($uploadToRoot) {
        $targetDir = APP_ROOT;
        $relativeBase = '';
    } else {
        $targetDir = APP_ROOT . DIRECTORY_SEPARATOR . 'images';
        if ($subFolder !== '') {
            $targetDir .= DIRECTORY_SEPARATOR . $subFolder;
        }
        $relativeBase = 'images/' . ($subFolder !== '' ? $subFolder . '/' : '');
    }

    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0755, true);
    }

    return ['dir' => $targetDir, 'relative_base' => $relativeBase, 'sub_folder' => (string)$subFolder];
}

/**
 * Подбирает свободное имя для загружаемого изображения.
 *
 * @param string $targetDir    Папка назначения
 * @param string $originalName Исходное имя без расширения
 * @param string $ext          Расширение из белого списка
 * @param string $prefix       Запасное имя (папка или img)
 * @return string Имя файла
 */
function generateUploadedImageName(string $targetDir, string $originalName, string $ext, string $prefix): string {
    $translitName = cms_transliterate($originalName);
    $cleanName = preg_replace('/[^a-z0-9._-]/i', '', $translitName);
    $cleanName = preg_replace('/_+/', '_', $cleanName);
    $cleanName = trim($cleanName, '_');

    if ($cleanName === '' || mb_strlen($cleanName) > 50) {
        $cleanName = $prefix;
    }

    $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', $ext));
    $candidate = $cleanName . '.' . $ext;
    if (!file_exists($targetDir . DIRECTORY_SEPARATOR . $candidate)) {
        return $candidate;
    }

    for ($i = 0; $i < 5; $i++) {
        $candidate = $cleanName . '_' . bin2hex(random_bytes(2)) . '.' . $ext;
        if (!file_exists($targetDir . DIRECTORY_SEPARATOR . $candidate)) {
            return $candidate;
        }
    }

    return $cleanName . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
}

/**
 * Принимает изображение из медиа-модалки и сохраняет его в `images/` или корень.
 *
 * Проверяет размер, расширение, MIME и содержимое SVG, очищает имя файла.
 * Отвечает JSON `{success, url}` или `{success, error}`.
 *
 * @return void
 */
function handleAjaxImageUpload(): void {
    header('Content-Type: application/json');
    
    // 1. Проверяем CSRF-токен
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        echo json_encode(['success' => false, 'error' => 'Ошибка безопасности: невалидный CSRF-токен.']);
        exit;
    }

    // 1a. Загрузка по ссылке (медиа-модалка)
    if (array_key_exists('image_url', $_POST)) {
        $rawUrl = is_string($_POST['image_url']) ? $_POST['image_url'] : '';
        handleAjaxImageUploadFromUrl($rawUrl);
        exit;
    }

    // 2. Проверяем файл
    if (!isset($_FILES['carousel_file']) || $_FILES['carousel_file']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'error' => 'Файл не загружен сервером или превышен лимит размера.']);
        exit;
    }
    if ($_FILES['carousel_file']['size'] > MAX_UPLOAD_SIZE) {
        echo json_encode(['success' => false, 'error' => 'Размер файла превышает допустимый лимит (' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' МБ).']);
        exit;
    }
    
    // 3. Определяем папку назначения
    $rawFolder = isset($_POST['target_folder']) && is_string($_POST['target_folder']) ? $_POST['target_folder'] : '';
    $uploadToRoot = isset($_POST['upload_to_root']) && $_POST['upload_to_root'] === '1';
    $target = resolveMediaUploadTarget($rawFolder, $uploadToRoot);
    $targetDir = $target['dir'];
    $subFolder = $target['sub_folder'];
    
    if (!is_dir($targetDir)) {
        echo json_encode(['success' => false, 'error' => 'Не удалось создать папку для загрузки. Проверьте права на запись.']);
        exit;
    }
    
    // 4. Обработка файла
    $file = $_FILES['carousel_file'];
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg', 'ico'], true)) {
        echo json_encode(['success' => false, 'error' => 'Запрещенный формат! Разрешены только JPG, PNG, WEBP, SVG, ICO.']);
        exit;
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if (stripos((string)$mime, 'image/') !== 0) {
        echo json_encode(['success' => false, 'error' => 'Файл не является валидным изображением.']);
        exit;
    }

    // SVG — XML с исполняемыми возможностями: одного MIME недостаточно
    if ($ext === 'svg') {
        $svgContent = file_get_contents($file['tmp_name']);
        $svgError = validateSvgContent($svgContent === false ? '' : $svgContent);
        if ($svgError !== null) {
            echo json_encode(['success' => false, 'error' => $svgError]);
            exit;
        }
    }
    
    // 5. Генерация имени и сохранение
    $prefix = $subFolder !== '' ? $subFolder : 'img';
    $originalName = pathinfo((string)$file['name'], PATHINFO_FILENAME);
    $finalName = generateUploadedImageName($targetDir, $originalName, $ext, $prefix);
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $finalName;
    $relativeUrl = $target['relative_base'] . $finalName;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        // Сообщаем ядру, что файл загружен
        do_action('after_file_upload', $targetPath);
        
        echo json_encode(['success' => true, 'url' => $relativeUrl]);
        exit;
    }
    
    echo json_encode(['success' => false, 'error' => 'Не удалось сохранить файл. Проверьте права на запись.']);
    exit;
}

/**
 * Скачивает изображение по ссылке и сохраняет его как обычную загрузку.
 *
 * MIME определяется по содержимому, расширение — по MIME, а не по URL.
 * Для SVG дополнительно вызывается validateSvgContent().
 *
 * @param string $url Ссылка на изображение
 * @return void
 */
function handleAjaxImageUploadFromUrl(string $url): void {
    $url = trim($url);
    if ($url === '') {
        echo json_encode(['success' => false, 'error' => 'Укажите ссылку на изображение.']);
        return;
    }

    $error = null;
    $tmpPath = downloadRemoteImage($url, $error);
    if ($tmpPath === null) {
        echo json_encode(['success' => false, 'error' => $error ?: 'Не удалось скачать изображение по ссылке.']);
        return;
    }

    $content = @file_get_contents($tmpPath);
    if ($content === false || $content === '') {
        @unlink($tmpPath);
        echo json_encode(['success' => false, 'error' => 'Не удалось прочитать скачанное изображение.']);
        return;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? strtolower((string)finfo_file($finfo, $tmpPath)) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
        'image/svg' => 'svg',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
        'image/ico' => 'ico',
        'image/icon' => 'ico',
    ];

    $ext = $mimeMap[$mime] ?? null;

    // Некоторые сборки fileinfo отдают для SVG text/plain или text/xml.
    // Тогда тип определяем по корневому элементу, а безопасность проверяем ниже.
    if ($ext === null && preg_match('#^\s*(?:<\?xml[^>]*\?>\s*)?(?:<!--.*?-->\s*)*<svg[\s>]#is', $content)) {
        $ext = 'svg';
    }

    if ($ext === null) {
        @unlink($tmpPath);
        echo json_encode(['success' => false, 'error' => 'Файл по ссылке не является изображением разрешённого формата (JPG, PNG, WEBP, SVG, ICO).']);
        return;
    }

    if ($ext === 'svg') {
        $svgError = validateSvgContent($content);
        if ($svgError !== null) {
            @unlink($tmpPath);
            echo json_encode(['success' => false, 'error' => $svgError]);
            return;
        }
    }

    $rawFolder = isset($_POST['target_folder']) && is_string($_POST['target_folder']) ? $_POST['target_folder'] : '';
    $uploadToRoot = isset($_POST['upload_to_root']) && $_POST['upload_to_root'] === '1';
    $target = resolveMediaUploadTarget($rawFolder, $uploadToRoot);
    $targetDir = $target['dir'];
    $subFolder = $target['sub_folder'];

    if (!is_dir($targetDir)) {
        @unlink($tmpPath);
        echo json_encode(['success' => false, 'error' => 'Не удалось создать папку для загрузки. Проверьте права на запись.']);
        return;
    }

    $urlPath = (string)(parse_url($url, PHP_URL_PATH) ?? '');
    $decodedBase = rawurldecode(basename($urlPath));
    $originalName = pathinfo($decodedBase, PATHINFO_FILENAME);
    $prefix = $subFolder !== '' ? $subFolder : 'img';
    $finalName = generateUploadedImageName($targetDir, $originalName, $ext, $prefix);
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $finalName;

    if (!safeFileWrite($targetPath, $content)) {
        @unlink($tmpPath);
        echo json_encode(['success' => false, 'error' => 'Не удалось сохранить файл. Проверьте права на запись.']);
        return;
    }

    @unlink($tmpPath);
    do_action('after_file_upload', $targetPath);

    echo json_encode(['success' => true, 'url' => $target['relative_base'] . $finalName]);
}


/**
 * Проверяет, доступно ли планирование публикации страниц.
 *
 * Возможность включается плагином через фильтр `page_scheduling_enabled`:
 * именно он регистрирует cron-задачу, которая переводит `scheduled` в
 * `published`. Пока фильтра нет, статус «По расписанию» и поля дат в
 * редакторе не показываются: опубликовать такую страницу всё равно некому.
 *
 * @return bool true, если расписание поддерживается активным плагином.
 */
function isPageSchedulingEnabled(): bool {
    return (bool) apply_filters('page_scheduling_enabled', false);
}

/**
 * Создаёт или обновляет страницу из формы редактора.
 *
 * Санирует ID и slug, собирает данные страницы, вызывает хуки
 * `page_data_before_save` / `page_before_save` / `page_saved`.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleSavePage(): array {    
    $action = $_POST['page_action'] ?? 'create';
    $pageId = trim($_POST['page_id'] ?? '');
    
    // Жесткая санация ID страницы от Path Traversal
    $pageId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $pageId);
    
    $title = trim($_POST['title'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $template = trim($_POST['template'] ?? 'full-width');
    $status = trim($_POST['status'] ?? 'draft');
    $allowedStatuses = ['draft', 'scheduled', 'published', 'archived'];
    if (!in_array($status, $allowedStatuses, true)) {
        $status = 'draft';
    }
    // Планирование доступно только при активном плагине автопубликации:
    // без него статус `scheduled` никто не переведёт в `published`.
    // Защита от устаревшей открытой вкладки и подделанного POST.
    if ($status === 'scheduled' && !isPageSchedulingEnabled()) {
        return ['success' => '', 'error' => 'Автопубликация отключена. Выберите другой статус страницы.'];
    }
    $metaDescription = trim($_POST['meta_description'] ?? '');
    $metaKeywords = trim($_POST['meta_keywords'] ?? '');
    $showHeader = isset($_POST['show_header']) ? true : false;
    $showFooter = isset($_POST['show_footer']) ? true : false;
    
    // Получаем rows из POST (если есть)
    $rowsJson = $_POST['rows_json'] ?? '';
    $rows = [];
    if (!empty($rowsJson)) {
        $rows = json_decode($rowsJson, true);
        if (!is_array($rows)) {
            $rows = [];
        }
    }
    
    // Валидация
    if (empty($title)) {
        return ['success' => '', 'error' => 'Заголовок страницы обязателен для заполнения.'];
    }
    
    $pagesDir = DATA_DIR . 'pages/';
    if (!is_dir($pagesDir)) {
        mkdir($pagesDir, 0755, true);
    }
    
    // Определяем ID страницы и управляем именами файлов
    if ($action === 'create') {
        if (empty($slug)) {
            return ['success' => '', 'error' => 'ЧПУ (slug) обязательно для заполнения.'];
        }
        if (!preg_match('/^[a-z0-9\-_]*$/', $slug)) {
            return ['success' => '', 'error' => 'ЧПУ может содержать только латиницу, цифры, дефис и подчёркивание.'];
        }
        if (file_exists($pagesDir . $slug . '.json')) {
            return ['success' => '', 'error' => 'Страница с таким ЧПУ уже существует.'];
        }
        $id = $slug;
    } else {
        // Редактирование
        if (empty($pageId) || !file_exists($pagesDir . $pageId . '.json')) {
            return ['success' => '', 'error' => 'Страница не найдена.'];
        }
        $id = $pageId;
        
        $homeId = getHomePageId();
        if ($id === $homeId) {
            $slug = '';
        } else {
            if (empty($slug)) {
                return ['success' => '', 'error' => 'ЧПУ (slug) обязательно для заполнения.'];
            }
            if (!preg_match('/^[a-z0-9\-_]*$/', $slug)) {
                return ['success' => '', 'error' => 'ЧПУ может содержать только латиницу, цифры, дефис и подчёркивание.'];
            }
            
            // Если администратор МЕНЯЕТ ЧПУ (новое имя не совпадает со старым ID файла)
            if ($slug !== $id) {
                $targetFile = $pagesDir . $slug . '.json';
                $oldFile = $pagesDir . $id . '.json';

                // Проверяем, не занято ли новое ЧПУ кем-то другим
                if (file_exists($targetFile)) {
                    return ['success' => '', 'error' => 'Страница с таким ЧПУ уже существует.'];
                }

                // Загружаем старую версию страницы, чтобы взять оттуда актуальный slug
                // (не $id, а именно поле slug — они могут различаться)
                $oldPage = _jsonToArray($oldFile);
                $oldSlug = $oldPage['slug'] ?? $id;

                // Восстанавливаем историю slug'ов из старого JSON
                // (чтобы не потерять её при перезаписи)
                if (!isset($rows) || !is_array($rows)) {
                    $rows = [];
                }
                $slugHistory = $oldPage['slug_history'] ?? [];
                if (!is_array($slugHistory)) {
                    $slugHistory = [];
                }

                // Физически переименовываем файл на диске
                if (file_exists($oldFile)) {
                    if (!rename($oldFile, $targetFile)) {
                        return ['success' => '', 'error' => 'Не удалось переименовать файл страницы. Проверьте права.'];
                    }
                }

                // Обновляем текущий ID на новое ЧПУ
                $id = $slug;

                // === РАБОТА С ИСТОРИЕЙ SLUG'ОВ ===

                // 1. Удаляем новый slug из истории, если он там был раньше (циклическая смена)
                $slugHistory = array_values(array_filter($slugHistory, function($s) use ($slug) {
                    return $s !== $slug;
                }));

                // 2. Добавляем старый slug в историю, если:
                //    - он непустой (не главная страница)
                //    - его там ещё нет
                //    - он отличается от нового
                if ($oldSlug !== '' && $oldSlug !== $slug && !in_array($oldSlug, $slugHistory, true)) {
                    $slugHistory[] = $oldSlug;
                }

                // 3. Ограничиваем историю (защита от роста)
                if (count($slugHistory) > 50) {
                    $slugHistory = array_slice($slugHistory, -50);
                }

                // Сохраняем для последующей записи в $pageData
                $computedSlugHistory = $slugHistory;
            } else {
                // Slug не менялся — сохраняем существующую историю
                $existingPage = _jsonToArray($pagesDir . $id . '.json');
                $computedSlugHistory = $existingPage['slug_history'] ?? [];
                if (!is_array($computedSlugHistory)) {
                    $computedSlugHistory = [];
                }
            }
        }
    }
    
    
    // Даты
    $publishAtRaw   = trim($_POST['publish_at'] ?? '');
    $unpublishAtRaw = trim($_POST['unpublish_at'] ?? '');
    $publishAt   = $publishAtRaw !== '' ? strtotime($publishAtRaw) : null;
    $unpublishAt = $unpublishAtRaw !== '' ? strtotime($unpublishAtRaw) : null;
    $now = time();
    
    // Валидация дат
    if ($publishAtRaw !== '' && $publishAt === false) {
        return ['success' => '', 'error' => 'Некорректный формат даты публикации.'];
    }
    if ($unpublishAtRaw !== '' && $unpublishAt === false) {
        return ['success' => '', 'error' => 'Некорректный формат даты снятия с публикации.'];
    }

    // Логика по статусу
    if ($status === 'scheduled') {
        if ($publishAt === null) {
            return ['success' => '', 'error' => 'Для запланированной публикации укажите дату и время.'];
        }
        if ($publishAt <= $now) {
            return ['success' => '', 'error' => 'Дата публикации уже прошла. Выберите будущую дату или смените статус на «Опубликована».'];
        }
    }

    if ($unpublishAt !== null) {
        if ($unpublishAt <= $now) {
            return ['success' => '', 'error' => 'Дата снятия с публикации уже прошла. Выберите будущую дату.'];
        }
        if ($publishAt !== null && $unpublishAt <= $publishAt) {
            return ['success' => '', 'error' => 'Дата снятия с публикации должна быть позже даты публикации.'];
        }
    }
    
    // Очистка неактуальных дат в зависимости от статуса
    if ($status === 'draft' || $status === 'archived') {
        $publishAt = null;
        $unpublishAt = null;
    }
    if ($status === 'published') {
        $publishAt = null;  // не нужна для уже опубликованной
        // unpublish_at оставляем — может пригодиться (автоснятие)
    }

    // Формируем структуру страницы
    $pageData = [
        'id' => $id,
        'title' => $title,
        'slug' => $slug,
        'template' => $template,
        'status' => $status,
        'publish_at' => $publishAt,
        'unpublish_at' => $unpublishAt,
        'meta' => [
            'description' => $metaDescription,
            'keywords' => $metaKeywords
        ],
        'show_header' => $showHeader,
        'show_footer' => $showFooter,
        'rows' => $rows
    ];

    // Slug history (для 301-редиректов)
    if (!empty($computedSlugHistory)) {
        $pageData['slug_history'] = $computedSlugHistory;
    }

    // Версия страницы на диске до перезаписи (null при создании)
    $oldPage = ($action === 'create') ? null : loadPageById($id);

    // Плагины: правка данных перед записью (history_key, preview_token, служебные поля)
    $pageData = apply_filters('page_data_before_save', $pageData, $id, $oldPage);

    // Хук «до сохранения страницы» (для плагинов: история, превью)
    do_action('page_before_save', $id, $pageData, $oldPage);

    // Сохраняем файл через безопасную атомарную функцию ядра
    if (savePageData($id, $pageData) !== false) {
        // Удаляем кеш страницы (HTML + объединённые ассеты)
        clearPageCacheById($id);

        // Плагины: страница сохранена (SEO, история, превью)
        do_action('page_saved', $id, $pageData, $oldPage);
        
        $msg = 'Страница "' . $title . '" успешно ' . ($action === 'create' ? 'создана' : 'обновлена');
        logAction('page_save', $msg . ' (ID: ' . $id . ')', 'INFO');

        // Кнопки баннера на странице редактирования: форма уже сохранена,
        // теперь меняем главную — без потери несохранённых правок.
        // Действие лежит в hidden `home_action`: pages.js при пустом slug
        // вызывает form.submit(), и name кнопки при этом теряется.
        $homeAction = (string)($_POST['home_action'] ?? '');
        if ($homeAction === 'set' || $homeAction === 'unset') {
            // Главной может быть только опубликованная страница: сохранение
            // не роняем, а подсказываем, что сделать.
            if ($homeAction === 'set' && $status !== 'published') {
                setFlash($msg . '! Главной можно сделать только опубликованную страницу.');
            } else {
                $_POST['id'] = $id;
                if ($homeAction === 'set') {
                    handleSetHomePage();
                } else {
                    handleUnsetHomePage();
                }
            }
        } else {
            setFlash($msg . '!');
        }
        header('Location: ?tab=pages&action=edit&id=' . $id);
        exit;
    }
    logAction('page_save', 'Ошибка сохранения страницы "' . $title . '" (ID: ' . $id . ')', 'ERROR');
    return ['success' => '', 'error' => 'Ошибка при сохранении файла. Проверьте права на запись.'];
}

/**
 * Возвращает метку, CSS-классы и иконку для бейджа статуса страницы.
 * Используется в списке страниц (pages.php).
 *
 * @param array $page Данные страницы (нужны status, publish_at, unpublish_at)
 * @return array ['label' => string, 'class' => string, 'icon' => string]
 */
function getPageStatusBadge(array $page): array {
    $status = $page['status'] ?? 'draft';
    $now = time();

    switch ($status) {
        case 'published':
            if (!empty($page['unpublish_at']) && (int)$page['unpublish_at'] > $now) {
                return [
                    'label' => 'Снятие запланировано',
                    'class' => 'text-orange-700 bg-orange-50',
                    'icon' => 'icon-clock'
                ];
            }
            return [
                'label' => 'Опубликована',
                'class' => 'text-emerald-800 bg-emerald-50',
                'icon' => 'icon-circle-check'
            ];

        case 'scheduled':
            return [
                'label' => 'Запланирована',
                'class' => 'text-blue-700 bg-blue-50',
                'icon' => 'icon-calendar-clock'
            ];

        case 'archived':
            return [
                'label' => 'Снята с публикации',
                'class' => 'text-slate-600 bg-slate-100',
                'icon' => 'icon-archive'
            ];

        case 'draft':
        default:
            return [
                'label' => 'Черновик',
                'class' => 'text-amber-700 bg-amber-50',
                'icon' => 'icon-file-edit'
            ];
    }
}

/**
 * Назначает страницу главной и сбрасывает кеш старой и новой главной.
 *
 * @return void
 */
function handleSetHomePage(): void {
    $pageId = $_POST['id'] ?? '';
    if (empty($pageId)) {
        setFlash('Ошибка: ID страницы не указан.', 'error');
        header('Location: ?tab=pages');
        exit;
    }
    
    $page = loadPageById($pageId);
    if (!$page) {
        setFlash('Ошибка: страница не найдена.', 'error');
        header('Location: ?tab=pages');
        exit;
    }
    
    if ($page['status'] !== 'published') {
        setFlash('Ошибка: страница должна быть опубликована.', 'error');
        header('Location: ?tab=pages');
        exit;
    }
    
    // Получаем текущую главную страницу
    $oldHomeId = getHomePageId();
    $oldHome = loadPageById($oldHomeId);
    
    // Хук «до смены главной страницы» (для будущих плагинов)
    do_action('home_before_change', $oldHomeId, $pageId);

    // Обновляем globals.json
    $globals = getData('settings');
    $globals['home_page_id'] = $pageId;
    saveData('settings', $globals);
    
    // У старой главной восстанавливаем slug
    if ($oldHome && $oldHome['id'] !== $pageId) {
        $oldHome['slug'] = $oldHome['id'];
        savePageData($oldHome['id'], $oldHome);
    }
    
    // У новой главной slug = ''
    $page['slug'] = '';
    savePageData($pageId, $page);
    
    // Сбрасываем кеш старой и новой главной
    clearPageCacheById($oldHomeId);  // было home.html
    clearPageCacheById($pageId);     // станет home.html

    // Плюс: общий кеш главной (/)
    $homeCacheFile = APP_ROOT . '/cache/pages/home.html';
    if (file_exists($homeCacheFile)) {
        @unlink($homeCacheFile);
    }
    
    // Плагины: главная страница сменилась
    do_action('home_changed', $pageId);
    
    logAction('page_set_home', 'Страница "' . $page['title'] . '" назначена главной (ID: ' . $pageId . ')', 'INFO');
    setFlash('Страница "' . $page['title'] . '" теперь главная!');
    header('Location: ?tab=pages');
    exit;
}

/**
 * Снимает пометку главной со страницы.
 *
 * Главная не обязательна: сайт-визитка или лендинг может жить без адреса `/`.
 * После снятия адрес `/` показывает заглушку, а странице возвращается адрес
 * по её ID (например, `/about`).
 *
 * @return void
 */
function handleUnsetHomePage(): void {
    $pageId = (string)($_POST['id'] ?? '');
    if ($pageId === '') {
        setFlash('Ошибка: ID страницы не указан.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    $page = loadPageById($pageId);
    if (!$page) {
        setFlash('Ошибка: страница не найдена.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    if (getHomePageId() !== $pageId) {
        setFlash('Эта страница не главная.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    do_action('home_before_change', $pageId, '');

    // Пустая строка, а не удаление ключа: `getHomePageId()` вернёт '',
    // иначе могла бы «стать главной» случайная страница с ID «home».
    $globals = getData('settings');
    $globals['home_page_id'] = '';
    saveData('settings', $globals);

    // Возвращаем странице адрес по её ID.
    $page['slug'] = $pageId;
    savePageData($pageId, $page);

    clearPageCacheById($pageId);
    $homeCacheFile = APP_ROOT . '/cache/pages/home.html';
    if (file_exists($homeCacheFile)) {
        @unlink($homeCacheFile);
    }

    do_action('home_changed', '');

    logAction('page_unset_home', 'Страница "' . $page['title'] . '" снята с главной (ID: ' . $pageId . ')', 'INFO');
    setFlash('Страница "' . $page['title'] . '" больше не главная. Адрес / покажет заглушку.');
    header('Location: ?tab=pages');
    exit;
}

/**
 * Сохраняет раскладку дашборда: состав и порядок виджетов.
 *
 * Виджеты выключенных плагинов в POST не попадают — сохраняем их в конце,
 * чтобы после включения плагина они вернулись на дашборд.
 *
 * @return void
 */
function handleSaveDashboardWidgets(): void {
    $raw = $_POST['widgets'] ?? '';
    $ids = is_string($raw) ? explode(',', $raw) : [];

    $submitted = [];
    foreach ($ids as $id) {
        $id = trim($id);

        if ($id !== ''
            && preg_match('/^[a-z0-9_\-]{1,64}$/', $id)
            && !in_array($id, $submitted, true)
        ) {
            $submitted[] = $id;
        }
    }

    // Виджеты, которых нет среди доступных (плагин выключен), не теряем
    $available = dashboard_available_widgets();
    foreach (dashboard_get_layout() as $id) {
        if (!isset($available[$id]) && !in_array($id, $submitted, true)) {
            $submitted[] = $id;
        }
    }

    if (dashboard_save_layout($submitted)) {
        setFlash('Раскладка дашборда сохранена.');
    } else {
        setFlash('Не удалось сохранить раскладку дашборда.', 'error');
    }

    header('Location: index.php?tab=dashboard');
    exit;
}

/**
 * Сбрасывает раскладку дашборда к стандартной.
 *
 * @return void
 */
function handleResetDashboardWidgets(): void {
    if (dashboard_reset_layout()) {
        setFlash('Раскладка дашборда сброшена к стандартной.');
    } else {
        setFlash('Не удалось сбросить раскладку дашборда.', 'error');
    }

    header('Location: index.php?tab=dashboard');
    exit;
}

/**
 * Клонирует страницу в черновик с новым ID.
 *
 * @return void
 */
function handleClonePage(): void {
    $pageId = $_POST['id'] ?? '';
    if (empty($pageId)) {
        setFlash('Ошибка: ID страницы не указан.', 'error');
        header('Location: ?tab=pages');
        exit;
    }
    
    $page = loadPageById($pageId);
    if (!$page) {
        setFlash('Ошибка: страница не найдена.', 'error');
        header('Location: ?tab=pages');
        exit;
    }
    
    // Генерируем новый ID и slug
    $baseId = $page['id'];
    $newId = $baseId . '-copy';
    $counter = 1;
    while (file_exists(DATA_DIR . 'pages/' . $newId . '.json')) {
        $newId = $baseId . '-copy-' . ++$counter;
    }
    
    // Копируем данные страницы
    $newPage = $page;
    $newPage['id'] = $newId;
    $newPage['title'] = $page['title'] . ' (копия)';
    $newPage['slug'] = $newId;
    $newPage['status'] = 'draft'; // Копия создаётся как черновик

    // Slug history НЕ копируем — клон это новая страница.
    // При публикации клона старые URL должны вести на оригинал, не на копию.
    unset($newPage['slug_history']);

    // Preview-токен тоже не копируем
    unset($newPage['preview_token']);
    
    // Хук «до клонирования страницы» (для будущих плагинов)
    do_action('page_before_clone', $pageId);

    // Сохраняем новую страницу
    if (savePageData($newId, $newPage)) {
        // Плагины: страница клонирована
        do_action('page_cloned', $pageId, $newId);
        
        logAction('page_clone', 'Страница "' . $page['title'] . '" клонирована как "' . $newPage['title'] . '" (ID: ' . $newId . ')', 'INFO');
        setFlash('Страница "' . $newPage['title'] . '" успешно создана!');
    } else {
        logAction('page_clone', 'Ошибка клонирования страницы "' . $page['title'] . '"', 'ERROR');
        setFlash('Ошибка при клонировании страницы.', 'error');
    }
    
    header('Location: ?tab=pages');
    exit;
}

/**
 * Убирает из данных страницы служебные поля перед экспортом и импортом.
 *
 * Не переносятся история slug, ключ истории, preview-токен и временные
 * идентификаторы конструктора `_jsId` (они генерируются заново).
 *
 * @param array $page Данные страницы
 * @return array Очищенные данные
 */
function stripPageServiceFields(array $page): array {
    unset($page['history_key'], $page['preview_token'], $page['slug_history']);

    if (isset($page['rows']) && is_array($page['rows'])) {
        $stripJsIds = function ($value) use (&$stripJsIds) {
            if (!is_array($value)) {
                return $value;
            }
            foreach ($value as $key => $item) {
                if ($key === '_jsId') {
                    unset($value[$key]);
                    continue;
                }
                if (is_array($item)) {
                    $value[$key] = $stripJsIds($item);
                }
            }
            return $value;
        };
        $page['rows'] = $stripJsIds($page['rows']);
    }

    return $page;
}

/**
 * Собирает зависимости страницы по модулям из её рядов.
 *
 * Возвращает карту `id модуля => [name, version]`, отсортированную по ID.
 * Версия берётся из установленного модуля на момент экспорта.
 *
 * @param array $rows Ряды конструктора страницы
 * @return array Карта зависимостей
 */
function collectPageModuleDependencies(array $rows): array {
    $modulesData = getModulesData();
    $dependencies = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $columns = $row['columns'] ?? [];
        if (!is_array($columns)) {
            continue;
        }
        foreach ($columns as $column) {
            if (!is_array($column)) {
                continue;
            }
            $modules = $column['modules'] ?? [];
            if (!is_array($modules)) {
                continue;
            }
            foreach ($modules as $module) {
                if (!is_array($module)) {
                    continue;
                }
                $type = isset($module['type']) && is_string($module['type']) ? trim($module['type']) : '';
                if ($type === '' || isset($dependencies[$type])) {
                    continue;
                }
                $meta = isset($modulesData[$type]) && is_array($modulesData[$type]) ? $modulesData[$type] : [];
                $dependencies[$type] = [
                    'name' => (string)($meta['name'] ?? $type),
                    'version' => (string)($meta['version'] ?? ''),
                ];
            }
        }
    }

    ksort($dependencies);
    return $dependencies;
}

/**
 * Проверяет, что все модули из импортируемой страницы установлены
 * и их версии не ниже требуемых.
 *
 * @param array $dependencies Карта `id => [name, version]`
 * @return string Текст ошибки или пустая строка, если всё подходит
 */
function validatePageModuleDependencies(array $dependencies): string {
    if (empty($dependencies)) {
        return '';
    }

    $modulesData = getModulesData();
    $missing = [];
    $outdated = [];

    foreach ($dependencies as $type => $dependency) {
        $requiredVersion = is_array($dependency) ? (string)($dependency['version'] ?? '') : '';
        $exportedName = is_array($dependency) ? trim((string)($dependency['name'] ?? '')) : '';
        $installed = isset($modulesData[$type]) && is_array($modulesData[$type]) ? $modulesData[$type] : null;

        if ($installed === null || !isModuleInstalled($type)) {
            $missing[] = $exportedName !== '' ? $exportedName . ' (' . $type . ')' : $type;
            continue;
        }

        $installedVersion = (string)($installed['version'] ?? '');
        if ($requiredVersion !== '' && ($installedVersion === '' || version_compare($installedVersion, $requiredVersion, '<'))) {
            $name = trim((string)($installed['name'] ?? $exportedName));
            $label = $name !== '' ? $name . ' (' . $type . ')' : $type;
            $outdated[] = $label . ': установлена ' . ($installedVersion !== '' ? $installedVersion : 'не указана')
                . ', требуется ' . $requiredVersion;
        }
    }

    $errors = [];
    if (!empty($missing)) {
        $errors[] = 'Не установлены модули: ' . implode(', ', $missing) . '. Установите их и повторите импорт.';
    }
    if (!empty($outdated)) {
        $errors[] = 'Нужно обновить модули: ' . implode('; ', $outdated) . '.';
    }

    return implode(' ', $errors);
}

/**
 * Разбирает и проверяет JSON страницы для импорта.
 *
 * Принимает конверт `format: alpin-page` (версия 1) или «сырой» JSON
 * страницы. Проверяет заголовок и структуру `rows → columns → modules`.
 *
 * @param string $raw Содержимое загруженного файла
 * @return array ['page' => array|null, 'error' => string]
 */
function parseImportedPage(string $raw): array {
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }

    $raw = trim($raw);
    if ($raw === '') {
        return ['page' => null, 'error' => 'Файл пуст.'];
    }

    $decoded = json_decode($raw);
    if (json_last_error() !== JSON_ERROR_NONE || !($decoded instanceof stdClass)) {
        return ['page' => null, 'error' => 'Файл не является корректным JSON-объектом.'];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['page' => null, 'error' => 'Не удалось прочитать данные страницы из файла.'];
    }

    // Требования из конверта: id модуля => [name, version].
    // Используются только для проверки при импорте, данные страницы важнее.
    $requiredDependencies = [];
    if (isset($data['dependencies']) && is_array($data['dependencies'])) {
        $modules = $data['dependencies']['modules'] ?? [];
        if (is_array($modules)) {
            foreach ($modules as $moduleId => $dependency) {
                if (!is_string($moduleId) || !isValidId($moduleId)) {
                    continue;
                }
                $dependency = is_array($dependency) ? $dependency : [];
                $name = isset($dependency['name']) && is_string($dependency['name'])
                    ? trim($dependency['name'])
                    : $moduleId;
                $version = isset($dependency['version']) && is_string($dependency['version'])
                    ? trim($dependency['version'])
                    : '';
                $requiredDependencies[$moduleId] = [
                    'name' => $name,
                    'version' => $version,
                ];
            }
        }
    }

    if (array_key_exists('format', $data)) {
        if ($data['format'] !== 'alpin-page') {
            return ['page' => null, 'error' => 'Неизвестный формат файла: ожидается экспорт страницы AlPin CMS.'];
        }
        $formatVersion = $data['format_version'] ?? 1;
        if (!is_int($formatVersion) && !(is_string($formatVersion) && ctype_digit($formatVersion))) {
            return ['page' => null, 'error' => 'Некорректная версия формата файла.'];
        }
        if ((int)$formatVersion !== 1) {
            return ['page' => null, 'error' => 'Версия формата файла не поддерживается.'];
        }
        if (!isset($data['page']) || !is_array($data['page'])) {
            return ['page' => null, 'error' => 'Файл не содержит данных страницы.'];
        }
        $page = $data['page'];
    } else {
        $page = $data;
    }

    $title = isset($page['title']) && is_string($page['title']) ? trim($page['title']) : '';
    if ($title === '') {
        return ['page' => null, 'error' => 'В файле не указан заголовок страницы (title).'];
    }

    if (isset($page['meta']) && !is_array($page['meta'])) {
        return ['page' => null, 'error' => 'Поле meta должно быть объектом.'];
    }

    if (!isset($page['rows']) || !is_array($page['rows'])) {
        return ['page' => null, 'error' => 'Структура страницы повреждена: отсутствует массив rows.'];
    }

    $rowNumber = 0;
    foreach ($page['rows'] as $row) {
        $rowNumber++;
        if (!is_array($row)) {
            return ['page' => null, 'error' => 'Строка ' . $rowNumber . ' повреждена: ожидается объект.'];
        }
        if (!isset($row['columns']) || !is_array($row['columns'])) {
            return ['page' => null, 'error' => 'Строка ' . $rowNumber . ' повреждена: отсутствует массив columns.'];
        }

        $columnNumber = 0;
        foreach ($row['columns'] as $column) {
            $columnNumber++;
            if (!is_array($column)) {
                return ['page' => null, 'error' => 'Колонка ' . $columnNumber . ' в строке ' . $rowNumber . ' повреждена: ожидается объект.'];
            }
            if (!isset($column['modules']) || !is_array($column['modules'])) {
                return ['page' => null, 'error' => 'Колонка ' . $columnNumber . ' в строке ' . $rowNumber . ' повреждена: отсутствует массив modules.'];
            }

            $moduleNumber = 0;
            foreach ($column['modules'] as $module) {
                $moduleNumber++;
                if (!is_array($module)) {
                    return ['page' => null, 'error' => 'Модуль ' . $moduleNumber . ' в строке ' . $rowNumber . ' повреждён: ожидается объект.'];
                }
                $type = isset($module['type']) && is_string($module['type']) ? trim($module['type']) : '';
                if ($type === '' || !isValidId($type)) {
                    return ['page' => null, 'error' => 'Модуль ' . $moduleNumber . ' в строке ' . $rowNumber . ' имеет некорректный тип.'];
                }
            }
        }
    }

    return ['page' => $page, 'error' => '', 'dependencies' => $requiredDependencies];
}

/**
 * Объединяет зависимости из rows с требованиями из конверта экспорта.
 *
 * Версии из конверта считаются минимально допустимыми; для модулей, которых
 * в конверте нет, требование по версии не задаётся. Состав берётся по rows,
 * поэтому лишние записи из конверта не блокируют импорт.
 *
 * @param array $pageDependencies     Зависимости, найденные в rows
 * @param array $requiredDependencies Требования из конверта
 * @return array Карта `id => [name, version]`
 */
function mergePageModuleDependencies(array $pageDependencies, array $requiredDependencies): array {
    $dependencies = [];

    foreach ($pageDependencies as $type => $dependency) {
        $required = isset($requiredDependencies[$type]) && is_array($requiredDependencies[$type])
            ? $requiredDependencies[$type]
            : [];

        $name = trim((string)($required['name'] ?? ''));
        if ($name === '') {
            $name = trim((string)($dependency['name'] ?? $type));
        }

        $dependencies[$type] = [
            'name' => $name !== '' ? $name : $type,
            'version' => trim((string)($required['version'] ?? '')),
        ];
    }

    return $dependencies;
}

/**
 * Подбирает уникальный ID и slug для импортированной страницы.
 *
 * База берётся из slug или ID исходной страницы, результат получает
 * суффикс `-import` (при занятости — `-import-2`, `-import-3` и т. д.).
 *
 * @param array $page Данные импортируемой страницы
 * @return string Свободный ID для новой страницы
 */
function generateImportedPageId(array $page): string {
    $source = '';
    foreach (['slug', 'id'] as $key) {
        if (isset($page[$key]) && is_string($page[$key]) && trim($page[$key]) !== '') {
            $source = trim($page[$key]);
            break;
        }
    }

    $base = strtolower($source);
    $base = preg_replace('/[^a-z0-9_-]+/', '-', $base);
    $base = trim((string)$base, '-_');
    if (strlen($base) > 60) {
        $base = rtrim(substr($base, 0, 60), '-_');
    }
    if ($base === '') {
        $base = 'page';
    }

    $candidate = $base . '-import';
    $suffix = 2;
    while (file_exists(DATA_DIR . 'pages/' . $candidate . '.json')) {
        $candidate = $base . '-import-' . $suffix;
        $suffix++;
    }

    return $candidate;
}

/**
 * Собирает данные новой страницы из импортированного JSON.
 *
 * Страница всегда создаётся черновиком с новым ID/slug; даты публикации,
 * история и preview-токен не переносятся. Неизвестный шаблон заменяется
 * на `full-width`.
 *
 * @param array  $source Исходные данные из файла
 * @param string $newId  Новый ID и slug страницы
 * @return array Данные для savePageData()
 */
function buildImportedPageData(array $source, string $newId): array {
    $template = isset($source['template']) && is_string($source['template']) ? trim($source['template']) : 'full-width';
    if ($template === '' || !isValidId($template) || loadTemplate($template) === null) {
        $template = 'full-width';
    }

    $meta = isset($source['meta']) && is_array($source['meta']) ? $source['meta'] : [];
    if (!isset($meta['description']) || !is_string($meta['description'])) {
        $meta['description'] = '';
    }
    if (!isset($meta['keywords']) || !is_string($meta['keywords'])) {
        $meta['keywords'] = '';
    }
    $meta['description'] = trim($meta['description']);
    $meta['keywords'] = trim($meta['keywords']);

    $showHeader = array_key_exists('show_header', $source) ? (bool)$source['show_header'] : true;
    $showFooter = array_key_exists('show_footer', $source) ? (bool)$source['show_footer'] : true;

    $page = [
        'id' => $newId,
        'title' => trim((string)$source['title']),
        'slug' => $newId,
        'template' => $template,
        'status' => 'draft',
        'publish_at' => null,
        'unpublish_at' => null,
        'meta' => $meta,
        'show_header' => $showHeader,
        'show_footer' => $showFooter,
        'rows' => isset($source['rows']) && is_array($source['rows']) ? $source['rows'] : [],
    ];

    foreach (['custom_header', 'custom_footer'] as $key) {
        if (isset($source[$key]) && is_string($source[$key]) && $source[$key] !== '') {
            $page[$key] = $source[$key];
        }
    }

    return stripPageServiceFields($page);
}

/**
 * Экспортирует страницу в JSON-конверт с зависимостями.
 *
 * Отдаёт файл с заголовком Content-Disposition: attachment. Вызывается
 * POST-полем `export_page` и `id`; CSRF проверяется общим барьером.
 *
 * @return void
 */
function handleExportPage(): void {
    $pageId = isset($_POST['id']) && is_string($_POST['id']) ? trim($_POST['id']) : '';
    if ($pageId === '' || !isValidId($pageId)) {
        setFlash('Ошибка: неверный ID страницы.', 'error', 8);
        header('Location: index.php?tab=pages');
        exit;
    }

    $page = loadPageById($pageId);
    if (!$page) {
        setFlash('Ошибка: страница не найдена.', 'error', 8);
        header('Location: index.php?tab=pages');
        exit;
    }

    $cleanPage = stripPageServiceFields($page);
    $dependencies = collectPageModuleDependencies(isset($page['rows']) && is_array($page['rows']) ? $page['rows'] : []);
    $payload = [
        'format' => 'alpin-page',
        'format_version' => 1,
        'cms_version' => defined('CMS_VERSION') ? CMS_VERSION : '',
        'exported_at' => gmdate('c'),
        'dependencies' => [
            'modules' => empty($dependencies) ? new stdClass() : $dependencies,
        ],
        'page' => $cleanPage,
    ];

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        logAction('page_export', 'Ошибка экспорта страницы в JSON (ID: ' . $pageId . ')', 'ERROR');
        setFlash('Не удалось сформировать JSON страницы.', 'error', 8);
        header('Location: index.php?tab=pages');
        exit;
    }

    $fileBase = preg_replace('/[^a-z0-9_-]+/i', '-', (string)($page['id'] ?? $pageId));
    $fileBase = trim((string)$fileBase, '-_');
    if ($fileBase === '') {
        $fileBase = 'page';
    }
    $filename = 'alpin-page-' . $fileBase . '-' . date('Ymd-His') . '.json';

    logAction('page_export', 'Страница "' . ($page['title'] ?? $pageId) . '" экспортирована в JSON (ID: ' . $pageId . ')', 'INFO');

    while (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: no-store, max-age=0, must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . strlen($json));

    echo $json;
    exit;
}

/**
 * Импортирует страницу из загруженного JSON-файла.
 *
 * Создаёт черновик с уникальным ID/slug, проверяет установку и версии
 * модулей из rows, проходит хуки сохранения страницы и сбрасывает кеш.
 *
 * @return array ['success' => string, 'error' => string, 'id' => string]
 */
function handleImportPage(): array {
    if (empty($_FILES['page_file']) || !is_array($_FILES['page_file'])) {
        return ['success' => '', 'error' => 'Файл страницы не выбран.', 'id' => ''];
    }

    $file = $_FILES['page_file'];
    $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'Файл превышает допустимый размер загрузки на сервере.',
            UPLOAD_ERR_FORM_SIZE  => 'Файл слишком большой.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен не полностью.',
            UPLOAD_ERR_NO_FILE    => 'Файл страницы не выбран.',
            UPLOAD_ERR_NO_TMP_DIR => 'На сервере нет временной папки для загрузки.',
            UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск сервера.',
            UPLOAD_ERR_EXTENSION  => 'Загрузка файла остановлена расширением PHP.',
        ];
        return [
            'success' => '',
            'error' => $uploadErrors[$errorCode] ?? 'Не удалось загрузить файл страницы.',
            'id' => '',
        ];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['success' => '', 'error' => 'Файл не был загружен через форму.', 'id' => ''];
    }

    $originalName = (string)($file['name'] ?? '');
    if (strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION)) !== 'json') {
        return ['success' => '', 'error' => 'Файл должен быть в формате JSON (.json).', 'id' => ''];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        return ['success' => '', 'error' => 'Файл пуст.', 'id' => ''];
    }
    if ($size > 2 * 1024 * 1024) {
        return ['success' => '', 'error' => 'Файл слишком большой: максимум 2 МБ.', 'id' => ''];
    }

    $raw = @file_get_contents($tmpName);
    if ($raw === false) {
        return ['success' => '', 'error' => 'Не удалось прочитать загруженный файл.', 'id' => ''];
    }

    $parsed = parseImportedPage($raw);
    if ($parsed['error'] !== '' || !is_array($parsed['page'])) {
        $message = $parsed['error'] !== '' ? $parsed['error'] : 'Некорректный файл страницы.';
        logAction('page_import', 'Ошибка импорта страницы: ' . $message, 'ERROR');
        return ['success' => '', 'error' => $message, 'id' => ''];
    }

    $sourcePage = $parsed['page'];
    $requiredDependencies = isset($parsed['dependencies']) && is_array($parsed['dependencies'])
        ? $parsed['dependencies']
        : [];
    $pageDependencies = collectPageModuleDependencies($sourcePage['rows']);
    $dependencies = mergePageModuleDependencies($pageDependencies, $requiredDependencies);
    $dependencyError = validatePageModuleDependencies($dependencies);
    if ($dependencyError !== '') {
        logAction('page_import', 'Импорт страницы отклонён: ' . $dependencyError, 'ERROR');
        return ['success' => '', 'error' => $dependencyError, 'id' => ''];
    }

    $newId = generateImportedPageId($sourcePage);
    $newPage = buildImportedPageData($sourcePage, $newId);

    // Те же хуки, что и при обычном создании страницы (oldPage = null).
    $newPage = apply_filters('page_data_before_save', $newPage, $newId, null);
    do_action('page_before_save', $newId, $newPage, null);

    if (!savePageData($newId, $newPage)) {
        logAction('page_import', 'Ошибка записи импортированной страницы (ID: ' . $newId . ')', 'ERROR');
        return ['success' => '', 'error' => 'Не удалось сохранить импортированную страницу. Проверьте права на запись.', 'id' => ''];
    }

    clearPageCacheById($newId);
    do_action('page_saved', $newId, $newPage, null);

    logAction('page_import', 'Страница "' . $newPage['title'] . '" импортирована из JSON (ID: ' . $newId . ')', 'INFO');

    return [
        'success' => 'Страница "' . $newPage['title'] . '" импортирована как черновик (ID: ' . $newId . ').',
        'error' => '',
        'id' => $newId,
    ];
}

/**
 * Проверяет, доступна ли корзина для страниц и меню.
 *
 * Возможность включается плагином через фильтр `trash_enabled`: только он
 * умеет перемещать файлы в data/trash/ и восстанавливать их. Пока фильтра
 * нет, удаление выполняется окончательно, а кнопка и модалка корзины не
 * выводятся.
 *
 * @return bool true, если активный плагин включил корзину.
 */
function isTrashEnabled(): bool {
    return (bool) apply_filters('trash_enabled', false);
}

/**
 * Возвращает текст подтверждения удаления страницы или меню.
 *
 * @param string $type  'page' | 'menu'
 * @param string $title Название страницы или меню
 * @return string Текст для confirm()
 */
function getDeleteConfirmMessage(string $type, string $title): string {
    $enabled = isTrashEnabled();

    if ($type === 'menu') {
        return $enabled
            ? 'Переместить меню «' . $title . '» в корзину?'
            : 'Плагин «Корзина» отключён. Меню «' . $title . '» будет удалено окончательно, восстановить его не получится. Удалить?';
    }

    return $enabled
        ? 'Переместить страницу «' . $title . '» в корзину?'
        : 'Плагин «Корзина» отключён. Страница «' . $title . '» будет удалена окончательно, восстановить её не получится. Удалить?';
}

/**
 * Окончательно удаляет страницу или меню, когда корзина отключена.
 *
 * Читает данные до удаления, чтобы плагины (например, history) получили
 * history_key и метаданные через `trash_item_purged`.
 *
 * @param string $type      'page' | 'menu'
 * @param string $id        ID сущности
 * @param string $sourceDir Папка-источник (с trailing separator)
 * @return array ['success' => bool, 'error' => string]
 */
function deleteEntityPermanently(string $type, string $id, string $sourceDir): array {
    if (!in_array($type, ['page', 'menu'], true)) {
        return ['success' => false, 'error' => 'Неизвестный тип сущности.'];
    }
    if (!isValidId($id)) {
        return ['success' => false, 'error' => 'Невалидный ID.'];
    }

    $sourceFile = $sourceDir . $id . '.json';
    if (!file_exists($sourceFile)) {
        return ['success' => false, 'error' => 'Файл не найден.'];
    }

    $data = json_decode((string)file_get_contents($sourceFile), true);
    if (!is_array($data)) {
        return ['success' => false, 'error' => 'Повреждённый JSON.'];
    }

    $sizeBytes = (int)@filesize($sourceFile);

    if (!@unlink($sourceFile)) {
        return ['success' => false, 'error' => 'Не удалось удалить файл.'];
    }

    // Плагины: элемент удалён окончательно (история, превью)
    $data['_trash'] = [
        'type'        => $type,
        'original_id' => $id,
        'deleted_at'  => time(),
        'deleted_by'  => $_SESSION['admin_login'] ?? 'system',
        'size_bytes'  => $sizeBytes,
    ];
    do_action('trash_item_purged', $data);

    return ['success' => true, 'error' => ''];
}

/**
 * Удаляет страницу: в корзину, если плагин активен, иначе окончательно.
 *
 * Вынесено из handleDeletePage(), чтобы массовое удаление использовало
 * тот же путь с хуками, корзиной и сбросом кеша.
 *
 * @param string $pageId ID страницы
 * @return array ['success' => bool, 'error' => string, 'permanent' => bool, 'title' => string]
 */
function deletePageById(string $pageId): array {
    if (!isValidId($pageId)) {
        return ['success' => false, 'error' => 'Невалидный ID страницы.', 'permanent' => false, 'title' => ''];
    }

    if ($pageId === getHomePageId()) {
        return ['success' => false, 'error' => 'Нельзя удалить главную страницу.', 'permanent' => false, 'title' => ''];
    }

    $page = loadPageById($pageId);
    if (!$page) {
        return ['success' => false, 'error' => 'Страница не найдена.', 'permanent' => false, 'title' => ''];
    }

    $title = (string)($page['title'] ?? $pageId);

    // Хук «до удаления страницы» (для будущих плагинов)
    do_action('page_before_delete', $pageId);

    // Корзина живёт в плагине. null — плагин не активен, удаляем окончательно.
    $result = apply_filters('trash_entity_result', null, 'page', $pageId);
    $permanent = ($result === null);

    if ($permanent) {
        $result = deleteEntityPermanently('page', $pageId, DATA_DIR . 'pages' . DIRECTORY_SEPARATOR);
    } elseif (!is_array($result)) {
        $result = ['success' => false, 'error' => 'Некорректный ответ плагина корзины.'];
    }

    if ($result['success']) {
        clearPageCacheById($pageId);

        // Плагины: страница удалена (в корзину или окончательно)
        do_action('page_deleted', $pageId);
    }

    return [
        'success'   => (bool)$result['success'],
        'error'     => (string)($result['error'] ?? ''),
        'permanent' => $permanent,
        'title'     => $title,
    ];
}

/**
 * Меняет статус страницы без редактирования контента.
 *
 * @param string $pageId ID страницы
 * @param string $status 'published' | 'archived'
 * @return array ['success' => bool, 'error' => string]
 */
function setPageStatusById(string $pageId, string $status): array {
    $allowed = ['published', 'archived'];

    if (!isValidId($pageId)) {
        return ['success' => false, 'error' => 'Невалидный ID страницы.'];
    }

    if (!in_array($status, $allowed, true)) {
        return ['success' => false, 'error' => 'Недопустимый статус.'];
    }

    $oldPage = loadPageById($pageId);
    if (!$oldPage) {
        return ['success' => false, 'error' => 'Страница не найдена.'];
    }

    $page = $oldPage;
    $page['status'] = $status;

    if ($status === 'published') {
        $page['publish_at'] = null;
    } else {
        $page['publish_at'] = null;
        $page['unpublish_at'] = null;
    }

    // Те же хуки, что и при обычном сохранении страницы.
    $page = apply_filters('page_data_before_save', $page, $pageId, $oldPage);
    do_action('page_before_save', $pageId, $page, $oldPage);

    if (!savePageData($pageId, $page)) {
        return ['success' => false, 'error' => 'Не удалось сохранить страницу.'];
    }

    clearPageCacheById($pageId);
    do_action('page_saved', $pageId, $page, $oldPage);

    return ['success' => true, 'error' => ''];
}

/**
 * Массовые действия со страницами: публикация, снятие с публикации, удаление.
 *
 * @return void
 */
function handleBulkPagesAction(): void {
    $action = (string)($_POST['bulk_action'] ?? '');
    $allowedActions = ['publish', 'unpublish', 'trash'];

    if (!in_array($action, $allowedActions, true)) {
        setFlash('Неизвестное массовое действие.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    $rawIds = $_POST['ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }

    $ids = [];
    foreach ($rawIds as $rawId) {
        if (!is_string($rawId)) {
            continue;
        }

        $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $rawId);
        if ($id !== '') {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);

    if (empty($ids)) {
        setFlash('Не выбрано ни одной страницы.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    if (count($ids) > 200) {
        setFlash('За один раз можно обработать не более 200 страниц.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    $done = 0;
    $skipped = [];
    $failed = [];
    $permanent = null;

    foreach ($ids as $id) {
        if ($action === 'trash') {
            $result = deletePageById($id);
            if ($result['success']) {
                if ($permanent === null) {
                    $permanent = $result['permanent'];
                }
            } elseif ($id === getHomePageId()) {
                $skipped[] = 'главная страница';
            } else {
                $failed[] = ($result['title'] !== '' ? $result['title'] : $id) . ': ' . $result['error'];
            }
        } else {
            $status = ($action === 'publish') ? 'published' : 'archived';
            $result = setPageStatusById($id, $status);

            if ($result['success']) {
                $done++;
            } else {
                $failed[] = $id . ': ' . $result['error'];
            }
        }

        if ($action === 'trash' && $result['success']) {
            $done++;
        }
    }

    // Одно действие на всю операцию, без простыни ID
    if ($action === 'publish') {
        $logLabel = 'Массовая публикация страниц';
        $message = 'Опубликовано страниц: ' . $done . '.';
        $logAction = 'page_save';
    } elseif ($action === 'unpublish') {
        $logLabel = 'Массовое снятие страниц с публикации';
        $message = 'Снято с публикации страниц: ' . $done . '.';
        $logAction = 'page_save';
    } else {
        $isPermanent = ($permanent === true);
        $logLabel = $isPermanent ? 'Массовое удаление страниц' : 'Массовое перемещение страниц в корзину';
        $message = $isPermanent
            ? 'Удалено страниц: ' . $done . '.'
            : 'Перемещено в корзину страниц: ' . $done . '.';
        $logAction = $isPermanent ? 'page_delete' : 'page_trash';
    }

    if (!empty($skipped)) {
        $message .= ' Пропущено: ' . implode(', ', $skipped) . '.';
    }

    if (!empty($failed)) {
        $message .= ' Не удалось: ' . implode('; ', array_slice($failed, 0, 5)) . '.';
        if (count($failed) > 5) {
            $message .= ' Ещё ошибок: ' . (count($failed) - 5) . '.';
        }
    }

    logAction($logAction, $logLabel . ': ' . $done . ' из ' . count($ids), $done > 0 ? 'INFO' : 'ERROR');
    setFlash($message, $done > 0 ? '' : 'error');

    // Возвращаемся к тем же фильтрам списка
    $redirectParams = ['tab' => 'pages'];

    $redirectStatus = (string)($_POST['redirect_status'] ?? '');
    if (in_array($redirectStatus, ['draft', 'scheduled', 'published', 'archived'], true)) {
        $redirectParams['status'] = $redirectStatus;
    }

    $redirectQuery = trim((string)($_POST['redirect_q'] ?? ''));
    if ($redirectQuery !== '') {
        $redirectParams['q'] = mb_substr($redirectQuery, 0, 100);
    }

    $redirectSort = (string)($_POST['redirect_sort'] ?? 'date');
    if (!in_array($redirectSort, ['date', 'title', 'status'], true)) {
        $redirectSort = 'date';
    }
    $redirectDir = (string)($_POST['redirect_dir'] ?? '');
    if (!in_array($redirectDir, ['asc', 'desc'], true)) {
        $redirectDir = ($redirectSort === 'date') ? 'desc' : 'asc';
    }
    if ($redirectSort !== 'date' || $redirectDir !== 'desc') {
        $redirectParams['sort'] = $redirectSort;
    }
    $defaultRedirectDir = ($redirectSort === 'date') ? 'desc' : 'asc';
    if ($redirectDir !== $defaultRedirectDir) {
        $redirectParams['dir'] = $redirectDir;
    }

    header('Location: index.php?' . http_build_query($redirectParams));
    exit;
}

/**
 * Удаляет страницу: в корзину, если плагин активен, иначе окончательно.
 *
 * @return void
 */
function handleDeletePage(): void {
    $pageId = $_POST['id'] ?? '';

    if (empty($pageId) || !is_string($pageId)) {
        setFlash('Ошибка: ID страницы не указан.', 'error');
        header('Location: ?tab=pages');
        exit;
    }

    $result = deletePageById($pageId);

    if ($result['success']) {
        if ($result['permanent']) {
            logAction('page_delete', 'Страница "' . $result['title'] . '" удалена окончательно (ID: ' . $pageId . ')', 'INFO');
            setFlash('Страница "' . $result['title'] . '" удалена окончательно.');
        } else {
            logAction('page_trash', 'Страница "' . $result['title'] . '" перемещена в корзину (ID: ' . $pageId . ')', 'INFO');
            setFlash('Страница "' . $result['title'] . '" перемещена в корзину.');
        }
    } else {
        $action = $result['permanent'] ? 'page_delete' : 'page_trash';
        $verb   = $result['permanent'] ? 'удаления' : 'перемещения в корзину';
        logAction($action, 'Ошибка ' . $verb . ' "' . $result['title'] . '" (ID: ' . $pageId . '): ' . $result['error'], 'ERROR');
        setFlash('Ошибка: ' . $result['error'], 'error');
    }

    header('Location: ?tab=pages');
    exit;
}

/**
 * Отдаёт HTML-форму настроек модуля для конструктора.
 *
 * Проверяет CSRF, валидирует ID модуля и подключает
 * `config/modules/{id}/module.php`.
 *
 * @return void
 */
function handleGetModuleSettings(): void {
    // Проверяем CSRF-токен (для POST-запросов)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            header('HTTP/1.1 403 Forbidden');
            echo json_encode(['success' => false, 'error' => 'Критическая ошибка безопасности: CSRF-токен невалиден или устарел. Обновите страницу.']);
            exit;
        }
    }
    
    $moduleType = $_POST['module_type'] ?? $_GET['module'] ?? '';
    if (empty($moduleType)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Не указан модуль']);
        exit;
    }
    
    $moduleData = [];
    $moduleSettings = [];

    // === ВАЛИДАЦИЯ ID МОДУЛЯ ===
    if (!isValidId($moduleType)) {
        logAction('module_settings', 'Невалидный module_type: ' . $moduleType, 'ERROR');
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Невалидный ID модуля']);
        exit;
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['data'])) {
        $payload = json_decode($_POST['data'], true);
        $moduleData = $payload['data'] ?? [];
        $moduleSettings = $payload['settings'] ?? [];
        if (!empty($moduleSettings)) {
            $moduleData['settings'] = $moduleSettings;
        }
        
    } else {
        $moduleData = json_decode($_GET['data'] ?? '{}', true);
    }
    
    header('Content-Type: application/json');
    
    if (!$moduleType) {
        echo json_encode(['success' => false, 'error' => 'Не указан модуль']);
        exit;
    }
    
    $moduleDir = APP_ROOT . '/config/modules/' . $moduleType . '/';
    $moduleFile = $moduleDir . 'module.php';
    
    if (!file_exists($moduleFile)) {
        echo json_encode(['success' => false, 'error' => 'Модуль не найден: ' . e($moduleType)]);
        exit;
    }
    
    // Передаём данные и настройки в файл
    $moduleData = $moduleData;
    $moduleSettings = $moduleSettings;
    
    // Зависимость от почты модуль объявляет сам (`requires_mail` в манифесте),
    // ядро читает её из реестра и не держит список ID. Модуль, который без
    // почты исчезает целиком, настраивать нечего — вместо полей показываем
    // предупреждение. Если скрывается только форма, настройки остаются
    // рабочими, сверху добавляем пометку.
    $mailMode = '';
    $mailAgentMissing = false;

    if (function_exists('mail_dependent_modules') && function_exists('mail_agent_is_configured')) {
        $mailDependentModules = mail_dependent_modules();
        $mailMode = isset($mailDependentModules[$moduleType]) ? (string)$mailDependentModules[$moduleType] : '';
        $mailAgentMissing = $mailMode !== '' && !mail_agent_is_configured();
    }

    // Буферизация HTML
    ob_start();

    if ($mailAgentMissing && $mailMode === 'module') {
        echo '<div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3">';
        echo '<p class="text-sm font-bold text-amber-800 flex items-center gap-2">';
        echo '<span class="icon-triangle-alert text-amber-500 leading-none"></span>';
        echo 'Почтовый агент не настроен</p>';
        echo '<p class="text-xs text-amber-700 mt-1">Модуль не выводится на сайте, пока не настроена почта. ';
        echo 'Настройте почту в «Настройках сайта» → «Почта (SMTP)», и поля вернутся.</p>';
        echo '</div>';

        $html = ob_get_clean();
        echo json_encode(['success' => true, 'locked' => true, 'html' => $html]);
        exit;
    }

    if ($mailAgentMissing && $mailMode === 'form') {
        echo '<div class="mb-4 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3">';
        echo '<p class="text-sm font-bold text-amber-800 flex items-center gap-2">';
        echo '<span class="icon-triangle-alert text-amber-500 leading-none"></span>';
        echo 'Почтовый агент не настроен</p>';
        echo '<p class="text-xs text-amber-700 mt-1">Форма на сайте не выводится, остальное содержимое модуля остаётся. ';
        echo 'Остальные настройки работают как обычно.</p>';
        echo '</div>';
    }

    // Подключаем CSS (если есть)
    if (file_exists($moduleDir . 'style.css')) {
        echo '<link rel="stylesheet" href="/config/modules/' . $moduleType . '/style.css">';
    }

    // Основной файл модуля
    include $moduleFile;
    
    // Подключаем JS (если есть)
    if (file_exists($moduleDir . 'script.js')) {
        echo '<script src="/config/modules/' . $moduleType . '/script.js"></script>';
    }
    
    $html = ob_get_clean();
    
    echo json_encode(['success' => true, 'html' => $html]);
    exit;
}

/**
 * Обрабатывает действия с модулями: установка, обновление, удаление, очистка.
 *
 * @return array ['success' => bool] или результат AJAX-ответа
 */
function handleModuleAction(): array {
    $action = $_POST['module_action'] ?? '';
    $moduleId = $_POST['module_id'] ?? '';

    if (($action === 'delete' || $action === 'purge') && $moduleId) {
        if (!isValidId($moduleId)) {
            logAction('module_delete', 'Попытка удаления модуля с невалидным ID: ' . $moduleId, 'ERROR');
            setFlash('Невалидный ID модуля.', 'error');
            return ['success' => false];
        }

        // Проверяем использование
        $usedIn = findModuleUsage($moduleId);
        if (!empty($usedIn)) {
            logAction('module_delete', 'Модуль "' . $moduleId . '" используется. Удалите модуль со страниц, чтобы удалить его.', 'ERROR');
            setFlash('Модуль используется на страницах: ' . implode(', ', $usedIn) . '. Удалите модуль со страниц, чтобы удалить его.', 'error');
            return ['success' => false];
        }

        if ($action === 'purge') {
            $result = purgeModule($moduleId);
            logAction('module_purge', 'Модуль "' . $moduleId . '" удалён полностью. Удалено файлов: ' . $result['deleted'], 'INFO');
            setFlash('Модуль "' . $moduleId . '" удалён полностью. Удалено файлов: ' . $result['deleted']);
            return ['success' => true];
        }

        // Удаляем только распакованные файлы
        $result = removeModuleFiles($moduleId);
        logAction('module_delete', 'Модуль "' . $moduleId . '" удалён. Удалено файлов: ' . $result['deleted'], 'INFO');
        setFlash('Модуль "' . $moduleId . '" удалён. Удалено файлов: ' . $result['deleted']);
        return ['success' => true];
    }
    
    if ($action === 'upload') {
        // Проверяем CSRF
        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            echo json_encode(['success' => false, 'error' => 'Ошибка безопасности: CSRF-токен невалиден']);
            exit;
        }

        // Проверяем файл
        if (!isset($_FILES['module_archive']) || $_FILES['module_archive']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'Ошибка загрузки файла. Код: ' . ($_FILES['module_archive']['error'] ?? 'неизвестно')]);
            exit;
        }

        $file = $_FILES['module_archive'];

        // Лимит размера архива — 10 МБ
        if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
            echo json_encode(['success' => false, 'error' => 'Архив больше 10 МБ']);
            exit;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($ext !== 'zip') {
            echo json_encode(['success' => false, 'error' => 'Допустимы только ZIP-архивы']);
            exit;
        }

        // Читаем manifest.json из архива
        $zip = new ZipArchive();
        $openResult = $zip->open($file['tmp_name']);
        if ($openResult !== true) {
            echo json_encode(['success' => false, 'error' => 'Не удалось открыть архив. Код: ' . $openResult]);
            exit;
        }

        $manifestContent = $zip->getFromName('manifest.json');
        $previewData = $zip->getFromName('preview.png');
        $zip->close();

        if (!$manifestContent) {
            echo json_encode(['success' => false, 'error' => 'В архиве отсутствует manifest.json']);
            exit;
        }

        $manifest = json_decode($manifestContent, true);
        if (!is_array($manifest)) {
            echo json_encode(['success' => false, 'error' => 'manifest.json имеет неверный формат']);
            exit;
        }
        $moduleId = (string)($manifest['id'] ?? '');
        
        if (empty($moduleId)) {
            echo json_encode(['success' => false, 'error' => 'В manifest.json отсутствует поле "id"']);
            exit;
        }

        // Валидация ID модуля: только латиница, цифры, дефис, подчёркивание
        if (!isValidId($moduleId)) {
            logAction('module_install', 'Попытка установки модуля с невалидным ID: ' . $moduleId, 'ERROR');
            echo json_encode(['success' => false, 'error' => 'Невалидный ID модуля. Разрешены только латиница, цифры, дефис и подчёркивание.']);
            exit;
        }
        
        $archivePath = APP_ROOT . '/config/modules/archives/' . $moduleId . '.zip';
        $archiveDir = dirname($archivePath);
        if (!is_dir($archiveDir)) {
            mkdir($archiveDir, 0755, true);
        }

        // Проверяем, существует ли уже модуль
        $modules = getModulesData();
        $isUpdate = isset($modules[$moduleId]);

        // Повторная загрузка той же версии не должна трогать рабочий код:
        // иначе он удаляется как «ненужный» и модуль пропадает со страниц.
        if ($isUpdate && _moduleHasCode($moduleId)) {
            $currentVersion = (string)($modules[$moduleId]['version'] ?? '0.0.0');
            $uploadedVersion = (string)($manifest['version'] ?? '1.0.0');

            if (version_compare($uploadedVersion, $currentVersion, '==')) {
                echo json_encode([
                    'success' => false,
                    'error' => 'Модуль "' . ($manifest['name'] ?? $moduleId) . '" уже установлен (версия ' . $currentVersion . '). Обновление не требуется.'
                ]);
                exit;
            }
        }

        if ($isUpdate) {
            // === ОБНОВЛЕНИЕ МОДУЛЯ ===
            // Старый код не удаляем: распаковка уберёт его в резервную копию
            // и вернёт, если что-то пойдёт не так.
            if (file_exists($archivePath)) {
                $attempt = 0;
                while ($attempt < 5 && !@unlink($archivePath)) {
                    $attempt++;
                    usleep(100000);
                }
            }
            $oldPreview = APP_ROOT . '/config/modules/previews/' . $moduleId . '.png';
            if (file_exists($oldPreview)) {
                unlink($oldPreview);
            }
        }

        // Сохраняем новый архив
        if (!move_uploaded_file($file['tmp_name'], $archivePath)) {
            logAction('module_install', 'Модуль "' . $moduleId . '" не загружен. Проверьте права на запись', 'ERROR');
            echo json_encode(['success' => false, 'error' => 'Не удалось сохранить архив. Проверьте права на запись.']);
            exit;
        }

        // Сохраняем превью
        if ($previewData && isValidPngData((string)$previewData)) {
            $previewDir = APP_ROOT . '/config/modules/previews/';
            if (!is_dir($previewDir)) {
                mkdir($previewDir, 0755, true);
            }
            $previewPath = $previewDir . $moduleId . '.png';
            file_put_contents($previewPath, $previewData);
        }

        // Проверяем auto_unpack
        $autoUnpack = $manifest['auto_unpack'] ?? false;

        // Обновляем modules.json
        $modules[$moduleId] = [
            'name' => $manifest['name'] ?? $moduleId,
            'icon' => $manifest['icon'] ?? 'icon-box',
            'description' => $manifest['description'] ?? '',
            'has_settings' => $manifest['has_settings'] ?? false,
            'auto_unpack' => $autoUnpack,
            'version' => $manifest['version'] ?? '1.0.0',
            'author' => $manifest['author'] ?? ''
        ];
        saveModulesData($modules);

        $usedIn = findModuleUsage($moduleId);
        $shouldUnpack = $autoUnpack || !empty($usedIn);

        if ($shouldUnpack) {
            // Старый код уйдёт в резервную копию и вернётся при ошибке
            $unpackResult = unpackModuleArchive($archivePath, $moduleId);
            if (!$unpackResult['success']) {
                logAction('module_install', 'Модуль "' . $moduleId . '" загружен, но не распакован: ' . $unpackResult['message'], 'ERROR');
                echo json_encode([
                    'success' => false,
                    'error' => 'Модуль загружен, но не распакован: ' . $unpackResult['message']
                ]);
                exit;
            }
            logAction('module_install', 'Модуль "' . $moduleId . '" установлен/обновлён и распакован', 'INFO');
            echo json_encode([
                'success' => true,
                'message' => $isUpdate
                    ? 'Модуль "' . ($manifest['name'] ?? $moduleId) . '" обновлён и распакован!'
                    : 'Модуль "' . ($manifest['name'] ?? $moduleId) . '" успешно установлен и распакован!'
            ]);
        } else {
            // Не используется и auto_unpack выключен: код не нужен,
            // он распакуется при добавлении модуля на страницу.
            if ($isUpdate) {
                removeModuleFiles($moduleId);
            }
            $message = $isUpdate
                ? 'Модуль "' . ($manifest['name'] ?? $moduleId) . '" обновлён! Код распакуется при добавлении на страницу.'
                : 'Модуль "' . ($manifest['name'] ?? $moduleId) . '" добавлен в библиотеку! Код распакуется при добавлении на страницу.';
            logAction('module_install', $message, 'INFO');
            echo json_encode(['success' => true, 'message' => $message]);
        }
        exit;
    }
    
    $_SESSION['module_error'] = 'Неизвестное действие';
    return ['success' => false];
}

/**
 * Сохраняет меню: создаёт новое, редактирует или переименовывает ID.
 *
 * @return array ['success' => string, 'error' => string]
 */
function handleSaveMenu(): array {
    $isEdit = isset($_POST['menu_id_original']) && !empty($_POST['menu_name']);
    $menuName = trim($_POST['menu_name'] ?? '');
    $menuId = trim($_POST['menu_id'] ?? '');

    // Жесткая санация ID меню от Path Traversal (разрешаем только латиницу, цифры, дефис и подчёркивание)
    $menuId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $menuId);
    $menuIdOriginal = isset($_POST['menu_id_original']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['menu_id_original']) : '';

    if (empty($menuName)) {
        return ['success' => '', 'error' => 'Название меню обязательно для заполнения.'];
    }
    if (empty($menuId)) {
        return ['success' => '', 'error' => 'Идентификатор (ID) меню обязателен для заполнения.'];
    }

    $menusDir = DATA_DIR . 'menus/';
    if (!is_dir($menusDir)) {
        mkdir($menusDir, 0755, true);
    }
    // Управление файловой структурой меню
    if (!$isEdit) {
        // Режим создания: проверяем, не занят ли ID
        if (file_exists($menusDir . $menuId . '.json')) {
            return ['success' => '', 'error' => 'Меню с таким идентификатором уже существует.'];
        }
        $id = $menuId;
    } else {
        // Режим редактирования
        $id = $menuIdOriginal;
        if (!file_exists($menusDir . $id . '.json')) {
            return ['success' => '', 'error' => 'Редактируемое меню не найдено.'];
        }

        // Если администратор изменил ID меню
        if ($menuId !== $id) {
            if (file_exists($menusDir . $menuId . '.json')) {
                return ['success' => '', 'error' => 'Новый идентификатор меню уже занят другим меню.'];
            }

            // Переименовываем старый файл на диске
            if (!rename($menusDir . $id . '.json', $menusDir . $menuId . '.json')) {
                return ['success' => '', 'error' => 'Не удалось переименовать файл меню. Проверьте права.'];
            }

            // Если это меню было главным в настройках сайта — обновляем его ID в globals/settings
            if ($id === getMainMenuId()) {
                setMainMenuId($menuId);
            }

            $id = $menuId; // Обновляем рабочий ID на новый
        }
    }
    // Получаем структурированный JSON пунктов меню с фронтенда
    $itemsJson = $_POST['menu_items_json'] ?? '[]';
    $items = json_decode($itemsJson, true);
    if (!is_array($items)) {
        $items = [];
    }

    // Формируем чистый иерархический массив данных для JSON-базы
    $menuData = [
        'id' => $id,
        'name' => $menuName,
        'items' => $items
    ];

    // Сохраняем файл через встроенную атомарную функцию ядра
    if (saveMenu($id, $menuData)) {
        logAction('menu_save', 'Меню "' . $menuName . '" сохранено (ID: ' . $id . ')', 'INFO');
        // Меню рендерится в кешируемый HTML страниц — иначе правка
        // появится на сайте только после истечения TTL.
        clearPageCache();
        setFlash('Меню "' . $menuName . '" успешно сохранено!');
        // Перенаправляем на актуальный ID (в случае переименования он будет новым)
        header('Location: ?tab=menu&action=edit&id=' . $id);
        exit;
    }
    logAction('menu_save', 'Ошибка сохранения меню "' . $menuName . '" (ID: ' . $id . ')', 'ERROR');
    return ['success' => '', 'error' => 'Ошибка при записи файла меню на диск.'];
}

/**
 * Назначает меню главным или снимает этот статус.
 *
 * @return void
 */
function handleSetMainMenu(): void {
    $menuId = $_POST['id'] ?? '';
    if (empty($menuId)) {
        setFlash('Ошибка: ID меню не указан.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    // ID пойдёт в settings.main_menu и в лог — вырезаем всё, кроме разрешённых символов
    $menuId = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$menuId);
    if ($menuId === '') {
        setFlash('Ошибка: ID меню не указан.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    
    $menu = loadMenu($menuId);
    if (!$menu) {
        setFlash('Ошибка: меню не найдено.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    
    $settings = getSettingsData();
    $currentMain = $settings['main_menu'] ?? null;
    
    if ($currentMain === $menuId) {
        unset($settings['main_menu']);
        logAction('menu_set_main', 'Статус главного меню снят с "' . $menu['name'] . '" (ID: ' . $menuId . ')', 'INFO');
        setFlash('Статус главного меню снят с "' . $menu['name'] . '".', 'info');
    } else {
        $settings['main_menu'] = $menuId;
        logAction('menu_set_main', 'Меню "' . $menu['name'] . '" назначено главным (ID: ' . $menuId . ')', 'INFO');
        setFlash('Меню "' . $menu['name'] . '" теперь главное!');
    }
    
    saveData('settings', $settings);
    // Главное меню выводится в шапке на всех страницах — сбрасываем кеш целиком.
    clearPageCache();
    header('Location: ?tab=menu');
    exit;
}

/**
 * Удаляет меню: в корзину, если плагин активен, иначе окончательно.
 *
 * @return void
 */
function handleDeleteMenu(): void {
    $menuId = $_POST['id'] ?? '';
    if (empty($menuId)) {
        setFlash('Ошибка: ID меню не указан.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    
    // Проверяем, не главное ли это меню
    $settings = getSettingsData();
    $mainMenuId = $settings['main_menu'] ?? null;
    
    if ($menuId === $mainMenuId) {
        setFlash('Ошибка: нельзя удалить главное меню.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    
    $menu = loadMenu($menuId);
    if (!$menu) {
        setFlash('Ошибка: меню не найдено.', 'error');
        header('Location: ?tab=menu');
        exit;
    }
    
    // Корзина живёт в плагине. null — плагин не активен, удаляем окончательно.
    $result = apply_filters('trash_entity_result', null, 'menu', $menuId);
    $permanent = ($result === null);

    if ($permanent) {
        $result = deleteEntityPermanently('menu', $menuId, DATA_DIR . 'menus' . DIRECTORY_SEPARATOR);
    } elseif (!is_array($result)) {
        $result = ['success' => false, 'error' => 'Некорректный ответ плагина корзины.'];
    }

    if ($result['success']) {
        if ($permanent) {
            logAction('menu_delete', 'Меню "' . $menu['name'] . '" удалено окончательно (ID: ' . $menuId . ')', 'INFO');
            setFlash('Меню "' . $menu['name'] . '" удалено окончательно.');
        } else {
            logAction('menu_trash', 'Меню "' . $menu['name'] . '" перемещено в корзину (ID: ' . $menuId . ')', 'INFO');
            setFlash('Меню "' . $menu['name'] . '" перемещено в корзину.');
        }
        // Удалённое меню всё ещё может быть в кеше, а его пункты — в шапке.
        clearPageCache();
    } else {
        $action = $permanent ? 'menu_delete' : 'menu_trash';
        $verb   = $permanent ? 'удаления' : 'перемещения в корзину';
        logAction($action, 'Ошибка ' . $verb . ' "' . $menu['name'] . '" (ID: ' . $menuId . '): ' . $result['error'], 'ERROR');
        setFlash('Ошибка: ' . $result['error'], 'error');
    }

    header('Location: ?tab=menu');
    exit;
}

/**
 * 14. СИСТЕМА ЛОГГИРОВАНИЯ
 */

/**
 * Запись в лог (только для админки)
 *
 * @param string $action   Действие (page_save, file_delete, backup_create и т.д.)
 * @param string $message  Сообщение
 * @param string $level    Уровень: INFO, WARNING, ERROR, CRITICAL
 * @param string|null $user Имя пользователя (если не указан — берётся из сессии)
 * @return void
 */
function logAction(string $action, string $message, string $level = 'INFO', ?string $user = null): void {
    $settings = getLogSettings();

    // Проверка 1: логирование выключено — не пишем
    if (empty($settings['log_enabled'])) {
        return;
    }

    // Проверка 2: действие отключено в настройках — не пишем
    $allowedActions = $settings['log_actions'] ?? [];
    if (empty($allowedActions[$action])) {
        return;
    }

    // Проверка 3: путь к логам (пустая строка → fallback на CMS_LOGS_DIR)
    $logDir = trim($settings['storage_path'] ?? '') ?: CMS_LOGS_DIR;

    // Нормализуем слэши для кросс-платформенного сравнения
    $normalizedLogDir    = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $logDir);
    $normalizedConfigDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, CONFIG_DIR);
    $normalizedDataDir   = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, DATA_DIR);

    // Абсолютный путь (Linux/Mac: /... | Windows: C:\... или C:/...)
    $isAbsolute = preg_match('#^(/|[a-zA-Z]:[\\\\/])#', $logDir) === 1;

    // Внутри сайта (config/ или data/) — регистронезависимо (Windows)
    $isInsideSite = stripos($normalizedLogDir, $normalizedConfigDir) === 0
                 || stripos($normalizedLogDir, $normalizedDataDir) === 0;

    // Разрешены: абсолютные пути и пути внутри config/ или data/
    // Всё остальное (относительные пути вне сайта) — fallback на дефолт
    if (!$isAbsolute && !$isInsideSite) {
        $logDir = CMS_LOGS_DIR;
    }

    // Нормализуем trailing separator
    $logDir = rtrim($logDir, '/\\') . DIRECTORY_SEPARATOR;

    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    
    $logFile = $logDir . 'admin.log';
    
    $user = $user ?? ($_SESSION['admin_login'] ?? 'system');
    $user = str_replace(["\r", "\n"], ' ', $user);
    $ip = str_replace(["\r", "\n"], ' ', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $timestamp = date('Y-m-d H:i:s');
    $level = strtoupper($level);

    // CR/LF и управляющие символы подделывают строки журнала (log injection)
    $action  = str_replace(["\r", "\n"], ' ', $action);
    $message = str_replace(["\r", "\n"], ' ', $message);
    $level   = str_replace(["\r", "\n"], ' ', $level);
    
    $line = sprintf(
        "[%s] [%s] [%s] [%s] %s: %s\n",
        $timestamp,
        $level,
        $user,
        $ip,
        $action,
        $message
    );
    
    safeFileWrite($logFile, $line, true);
    
    // Ротация по размеру
    $maxSize = $settings['max_size'] ?? 5 * 1024 * 1024; // 5 MB по умолчанию
    if (file_exists($logFile) && filesize($logFile) > $maxSize) {
        rotateLog($logDir);
    }
}

/**
 * Ротирует лог-файл и удаляет старые архивы сверх лимита.
 *
 * @param string $logDir Папка с `admin.log`
 * @return void
 */
function rotateLog(string $logDir): void {
    $logFile = $logDir . 'admin.log';
    if (!file_exists($logFile)) return;
    
    $date = date('Y-m-d_H-i-s');
    $archiveDir = $logDir . 'archive/';
    if (!is_dir($archiveDir)) {
        @mkdir($archiveDir, 0755, true);
    }
    
    $archiveFile = $archiveDir . 'admin-' . $date . '.log';
    @rename($logFile, $archiveFile);
    
    // Оставляем только последние N архивов
    $settings = getLogSettings();
    $keepCount = $settings['keep_count'] ?? 10;
    
    $archives = glob($archiveDir . 'admin-*.log');
    usort($archives, function($a, $b) {
        return filemtime($a) - filemtime($b);
    });
    
    while (count($archives) > $keepCount) {
        $oldest = array_shift($archives);
        if (file_exists($oldest)) {
            @unlink($oldest);
        }
    }
}

/**
 * Гарантирует существование папки логов (по пути из настроек или CMS_LOGS_DIR) + .htaccess.
 * Вызывается на admin_init; защита папки не зависит от плагина logs.
 *
 * @return void
 */
function ensureLogsDir(): void {
    $settings = getLogSettings();
    $logDir = trim($settings['storage_path'] ?? '') ?: CMS_LOGS_DIR;

    // Нормализуем trailing separator
    $logDir = rtrim($logDir, '/\\') . DIRECTORY_SEPARATOR;

    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    // .htaccess — только если папка внутри сайта (вне сайта не нужно)
    $realRoot = realpath(APP_ROOT);
    $realLogs = realpath($logDir);
    if ($realRoot !== false && $realLogs !== false && strpos($realLogs, $realRoot) === 0) {
        $htaccess = $logDir . '.htaccess';
        if (!file_exists($htaccess)) {
            $data = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                  . "<IfModule !mod_authz_core.c>\n    Order Deny,Allow\n    Deny from all\n</IfModule>\n";
            @file_put_contents($htaccess, $data);
        }
    }
}

/**
 * Возвращает настройки логирования с дефолтами.
 *
 * Список действий берётся из `get_log_actions()`; сохранённый выбор
 * приоритетнее. Новые действия включены по умолчанию.
 *
 * @return array Настройки `log_enabled`, `log_levels`, `storage_path`, `max_size`, `keep_count`, `log_actions`
 */
function getLogSettings(): array {
    $settings = getData('settings');

    // Список действий берётся из реестра: все по умолчанию включены
    $logActions = [];
    foreach (get_log_actions() as $action => $label) {
        $logActions[$action] = true;
    }

    $defaults = [
        'log_enabled' => true,
        'log_levels' => ['INFO', 'WARNING', 'ERROR', 'CRITICAL'],
        'storage_path' => CMS_LOGS_DIR,
        'max_size' => 5 * 1024 * 1024, // 5 MB
        'keep_count' => 10,
        'log_actions' => $logActions,
    ];

    $saved  = $settings['log_settings'] ?? [];
    $result = array_merge($defaults, $saved);

    // Новые действия включаются по умолчанию; сохранённый выбор приоритетнее
    if (isset($saved['log_actions']) && is_array($saved['log_actions'])) {
        $result['log_actions'] = array_merge($logActions, $saved['log_actions']);
    }

    return $result;
}

add_action('admin_init', 'ensureLogsDir');

/**
 * =========================================================================
 * МИНИФИКАЦИЯ АССЕТОВ
 * =========================================================================
 */

/**
 * Минифицирует CSS: убирает BOM, комментарии и лишние пробелы.
 *
 * @param string $css Исходный CSS
 * @return string Минифицированный CSS
 */
function minifyCss($css) {
    // Удаляем BOM
    $css = preg_replace('/^\xEF\xBB\xBF/', '', $css);
    
    // Удаляем многострочные комментарии /* ... */
    $css = preg_replace('/\/\*.*?\*\//s', '', $css);
    
    // Удаляем однострочные комментарии // (но не трогаем http://)
    $css = preg_replace('/\/\/[^\n]*/', '', $css);
    
    // Удаляем пробелы в начале и конце строк
    $css = preg_replace('/^\s+|\s+$/m', '', $css);
    
    // Удаляем лишние пробелы и переносы
    $css = preg_replace('/\s+/', ' ', $css);
    
    // Удаляем пробелы вокруг { } : ; ,
    $css = preg_replace('/\s*([{}:;,])\s*/', '$1', $css);
    
    // Удаляем пробелы вокруг > и +
    $css = preg_replace('/\s*([>+])\s*/', '$1', $css);
    
    // Удаляем последнюю точку с запятой в блоке
    $css = preg_replace('/;}/', '}', $css);
    
    // Удаляем пробел после ( и перед )
    $css = preg_replace('/\(\s+/', '(', $css);
    $css = preg_replace('/\s+\)/', ')', $css);
    
    return trim($css);
}

/**
 * Минифицирует JS: убирает BOM, комментарии и лишние пробелы.
 *
 * @param string $js Исходный JS
 * @return string Минифицированный JS
 */
function minifyJs($js) {
    // Удаляем BOM
    $js = preg_replace('/^\xEF\xBB\xBF/', '', $js);
    
    // Удаляем многострочные комментарии /* ... */
    $js = preg_replace('/\/\*.*?\*\//s', '', $js);
    
    // Удаляем однострочные комментарии // (но не трогаем http://)
    $js = preg_replace('/\/\/[^\n]*/', '', $js);
    
    // Удаляем пробелы в начале и конце строк
    $js = preg_replace('/^\s+|\s+$/m', '', $js);
    
    // Удаляем лишние пробелы и переносы
    $js = preg_replace('/\s+/', ' ', $js);
    
    // Удаляем пробелы вокруг { } ; , ( )
    $js = preg_replace('/\s*([{}();:,])\s*/', '$1', $js);
    
    // Удаляем пробелы вокруг операторов
    $js = preg_replace('/\s*([!<>=])\s*/', '$1', $js);
    
    return trim($js);
}

/**
 * Создаёт `.min.css` / `.min.js` для одного модуля.
 *
 * @param string $moduleId ID модуля
 * @return array Список созданных файлов относительно корня
 */
function createMinFilesForModule($moduleId) {
    // ID попадает в путь файла: невалидный (в т.ч. с ../) не обрабатываем.
    if (!is_string($moduleId) || !isValidId($moduleId)) {
        return [];
    }

    $baseDir = APP_ROOT;
    $created = [];
    
    // CSS
    $cssFile = $baseDir . '/css/' . $moduleId . '.css';
    if (file_exists($cssFile)) {
        $minCssFile = $baseDir . '/css/' . $moduleId . '.min.css';
        $content = file_get_contents($cssFile);
        $minContent = minifyCss($content);
        if (file_put_contents($minCssFile, $minContent) !== false) {
            $created[] = 'css/' . $moduleId . '.min.css';
        }
    }
    
    // JS
    $jsFile = $baseDir . '/js/' . $moduleId . '.js';
    if (file_exists($jsFile)) {
        $minJsFile = $baseDir . '/js/' . $moduleId . '.min.js';
        $content = file_get_contents($jsFile);
        $minContent = minifyJs($content);
        if (file_put_contents($minJsFile, $minContent) !== false) {
            $created[] = 'js/' . $moduleId . '.min.js';
        }
    }
    
    return $created;
}

/**
 * Создаёт .min файлы для всех модулей
 * 
 * @param array $settings Настройки сайта (опционально)
 * @return array Список созданных файлов
 */
function createMinFilesForAllModules($settings = null) {
    if ($settings === null) {
        $settings = getSettingsData();
    }
    
    if (empty($settings['assets_minify'])) {
        return [];
    }
    
    $modules = getModulesData();
    $exceptions = $settings['minify_exceptions'] ?? [];
    $created = [];
    
    foreach (array_keys($modules) as $moduleId) {
        // Проверяем исключения: если модуль в исключениях по CSS и JS — пропускаем
        if (!empty($exceptions[$moduleId]['css']) && !empty($exceptions[$moduleId]['js'])) {
            continue;
        }
        $result = createMinFilesForModule($moduleId);
        $created = array_merge($created, $result);
    }
    
    return $created;
}

/**
 * Получить статистику минификации.
 *
 * @param array|null $exceptions Исключения; null — взять из настроек
 * @return array ['css' => [...], 'js' => [...]]
 */
function getMinifyStats($exceptions = null): array {
    $modules = getModulesData();
    $settings = getSettingsData();
    $minifyEnabled = $settings['assets_minify'] ?? false;
    
    // Если исключения не переданы — берём из настроек
    if ($exceptions === null) {
        $exceptions = $settings['minify_exceptions'] ?? [];
    }
    
    $stats = [
        'css' => ['total' => 0, 'minified' => 0, 'ratio' => 0, 'original_size' => 0, 'minified_size' => 0],
        'js' => ['total' => 0, 'minified' => 0, 'ratio' => 0, 'original_size' => 0, 'minified_size' => 0]
    ];
    
    foreach (array_keys($modules) as $id) {
        // CSS
        $cssFile = APP_ROOT . '/css/' . $id . '.css';
        $minCssFile = APP_ROOT . '/css/' . $id . '.min.css';
        if (file_exists($cssFile)) {
            $stats['css']['total']++;
            $stats['css']['original_size'] += filesize($cssFile);
            
            $isExcluded = !empty($exceptions[$id]['css']);
            if ($minifyEnabled && !$isExcluded && file_exists($minCssFile)) {
                $stats['css']['minified']++;
                $stats['css']['minified_size'] += filesize($minCssFile);
            }
        }
        
        // JS
        $jsFile = APP_ROOT . '/js/' . $id . '.js';
        $minJsFile = APP_ROOT . '/js/' . $id . '.min.js';
        if (file_exists($jsFile)) {
            $stats['js']['total']++;
            $stats['js']['original_size'] += filesize($jsFile);
            
            $isExcluded = !empty($exceptions[$id]['js']);
            if ($minifyEnabled && !$isExcluded && file_exists($minJsFile)) {
                $stats['js']['minified']++;
                $stats['js']['minified_size'] += filesize($minJsFile);
            }
        }
    }
    
    // Вычисляем соотношение
    foreach (['css', 'js'] as $type) {
        if ($stats[$type]['total'] > 0) {
            $stats[$type]['ratio'] = $stats[$type]['minified'] / $stats[$type]['total'];
        } else {
            $stats[$type]['ratio'] = 0;
        }
    }
    
    return $stats;
}

/**
 * Форматирует размер файла в читаемый вид.
 *
 * @param int $bytes Размер в байтах
 * @return string Например, `12.4 KB`
 */
function formatSize($bytes): string {
    if ($bytes === 0) {
        return '0 B';
    }
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes, 1024));
    return round($bytes / pow(1024, $i), 1) . ' ' . $units[$i];
}

/**
 * Отдаёт статистику минификации в JSON (AJAX).
 *
 * @return void
 */
function handleGetMinifyStats(): void {
    $excludeCss = $_GET['minify_exclude_css'] ?? [];
    $excludeJs = $_GET['minify_exclude_js'] ?? [];
    
    $exceptions = null;
    if (!empty($excludeCss) || !empty($excludeJs)) {
        $modules = getModulesData();
        $exceptions = [];
        foreach (array_keys($modules) as $id) {
            $exceptions[$id] = [
                'css' => isset($excludeCss[$id]) && $excludeCss[$id] == '1',
                'js' => isset($excludeJs[$id]) && $excludeJs[$id] == '1'
            ];
        }
    }
    
    $stats = getMinifyStats($exceptions);
    echo json_encode(['success' => true, 'stats' => $stats]);
    exit;
}

/**
 * Сохраняет исключения минификации из обычной формы и редиректит.
 *
 * @return void
 */
function handleSaveMinifyExceptions(): void {
    $exceptions = [];
    $excludeCss = $_POST['exclude_css'] ?? [];
    $excludeJs = $_POST['exclude_js'] ?? [];
    
    $modules = getModulesData();
    foreach (array_keys($modules) as $id) {
        $exceptions[$id] = [
            'css' => isset($excludeCss[$id]) && $excludeCss[$id] == '1',
            'js' => isset($excludeJs[$id]) && $excludeJs[$id] == '1'
        ];
    }
    
    $settings = getSettingsData();
    $settings['minify_exceptions'] = $exceptions;
    
    if (saveData('settings', $settings)) {
        setFlash('Настройки исключений минификации сохранены!', 'success');
    } else {
        setFlash('Ошибка сохранения исключений', 'error');
    }
    
    header('Location: index.php?tab=config_vars');
    exit;
}

/**
 * Создаёт `.min`-файлы для всех модулей с учётом переданных исключений.
 *
 * @param array $settings Настройки сайта
 * @param array $exceptions Исключения `[moduleId => ['css' => bool, 'js' => bool]]`
 * @return array Список созданных файлов
 */
function createMinFilesForAllModulesWithExceptions($settings, $exceptions) {
    if (empty($settings['assets_minify'])) {
        return [];
    }
    
    $modules = getModulesData();
    $created = [];
    
    foreach (array_keys($modules) as $moduleId) {
        // Проверяем исключения из переданных данных
        if (!empty($exceptions[$moduleId]['css']) && !empty($exceptions[$moduleId]['js'])) {
            continue;
        }
        $result = createMinFilesForModule($moduleId);
        $created = array_merge($created, $result);
    }
    
    return $created;
}

/**
 * Пересобирает `.min` для всех модулей (AJAX).
 *
 * @param array $excludeCss Модули, исключённые для CSS
 * @param array $excludeJs Модули, исключённые для JS
 * @return void
 */
function handleRebuildAllMin($excludeCss = [], $excludeJs = []): void {
    $settings = getSettingsData();
    
    if (empty($settings['assets_minify'])) {
        echo json_encode(['success' => false, 'error' => 'Минификация выключена в настройках']);
        exit;
    }
    
    // Формируем исключения из переданных данных
    $exceptions = [];
    $modules = getModulesData();
    foreach (array_keys($modules) as $id) {
        $exceptions[$id] = [
            'css' => isset($excludeCss[$id]) && $excludeCss[$id] == '1',
            'js' => isset($excludeJs[$id]) && $excludeJs[$id] == '1'
        ];
    }
    
    // Удаляем все .min файлы
    $minFiles = glob(APP_ROOT . '/css/*.min.css');
    foreach ($minFiles as $file) {
        @unlink($file);
    }
    $minFiles = glob(APP_ROOT . '/js/*.min.js');
    foreach ($minFiles as $file) {
        @unlink($file);
    }
    
    // Создаём заново с учётом переданных исключений
    $result = createMinFilesForAllModulesWithExceptions($settings, $exceptions);
    
    echo json_encode(['success' => true, 'message' => 'Пересобрано .min файлов: ' . count($result)]);
    exit;
}

/**
 * Пересобирает `.min` для одного модуля (AJAX).
 *
 * @param string $moduleId ID модуля
 * @return void
 */
function handleRebuildModuleMin($moduleId): void {
    if (!is_string($moduleId) || !isValidId($moduleId)) {
        echo json_encode(['success' => false, 'error' => 'Не указан или неверный ID модуля']);
        exit;
    }
    
    $settings = getSettingsData();
    
    if (empty($settings['assets_minify'])) {
        echo json_encode(['success' => false, 'error' => 'Минификация выключена в настройках']);
        exit;
    }
    
    // Читаем исключения из настроек
    $exceptions = $settings['minify_exceptions'] ?? [];
    
    // Проверяем, не в исключениях ли модуль
    $cssExcluded = !empty($exceptions[$moduleId]['css']);
    $jsExcluded = !empty($exceptions[$moduleId]['js']);
    
    // Если оба в исключениях — ничего не делаем
    if ($cssExcluded && $jsExcluded) {
        echo json_encode(['success' => false, 'error' => 'Модуль полностью в исключениях минификации']);
        exit;
    }
    
    $created = [];
    
    // CSS — если не в исключениях
    if (!$cssExcluded) {
        $cssFile = APP_ROOT . '/css/' . $moduleId . '.css';
        $minCssFile = APP_ROOT . '/css/' . $moduleId . '.min.css';
        if (file_exists($cssFile)) {
            if (file_exists($minCssFile)) {
                @unlink($minCssFile);
            }
            $content = file_get_contents($cssFile);
            $minContent = minifyCss($content);
            if (file_put_contents($minCssFile, $minContent) !== false) {
                $created[] = 'css/' . $moduleId . '.min.css';
            }
        }
    }
    
    // JS — если не в исключениях
    if (!$jsExcluded) {
        $jsFile = APP_ROOT . '/js/' . $moduleId . '.js';
        $minJsFile = APP_ROOT . '/js/' . $moduleId . '.min.js';
        if (file_exists($jsFile)) {
            if (file_exists($minJsFile)) {
                @unlink($minJsFile);
            }
            $content = file_get_contents($jsFile);
            $minContent = minifyJs($content);
            if (file_put_contents($minJsFile, $minContent) !== false) {
                $created[] = 'js/' . $moduleId . '.min.js';
            }
        }
    }
    
    echo json_encode(['success' => true, 'message' => 'Пересобрано .min файлов: ' . count($created)]);
    exit;
}

/**
 * Удаляет все `.min`-файлы (AJAX).
 *
 * @return void
 */
function handleDeleteAllMin(): void {
    $deleted = 0;
    
    // CSS
    $minFiles = glob(APP_ROOT . '/css/*.min.css');
    foreach ($minFiles as $file) {
        if (unlink($file)) {
            $deleted++;
        }
    }
    
    // JS
    $minFiles = glob(APP_ROOT . '/js/*.min.js');
    foreach ($minFiles as $file) {
        if (unlink($file)) {
            $deleted++;
        }
    }
    
    echo json_encode(['success' => true, 'message' => 'Удалено .min файлов: ' . $deleted]);
    exit;
}

/**
 * Сохраняет исключения минификации через AJAX.
 *
 * @return void
 */
function handleSaveMinifyExceptionsAjax(): void {
    // Проверка CSRF
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        echo json_encode(['success' => false, 'error' => 'Ошибка безопасности: CSRF-токен невалиден']);
        exit;
    }
    
    $exceptions = [];
    $excludeCss = $_POST['exclude_css'] ?? [];
    $excludeJs = $_POST['exclude_js'] ?? [];
    
    $modules = getModulesData();
    foreach (array_keys($modules) as $id) {
        $exceptions[$id] = [
            'css' => isset($excludeCss[$id]) && $excludeCss[$id] == '1',
            'js' => isset($excludeJs[$id]) && $excludeJs[$id] == '1'
        ];
    }
    
    $settings = getSettingsData();
    $settings['minify_exceptions'] = $exceptions;
    
    if (saveData('settings', $settings)) {
        echo json_encode(['success' => true, 'message' => 'Исключения сохранены']);
    } else {
        echo json_encode(['success' => false, 'error' => 'Ошибка сохранения']);
    }
    exit;
}

/**
 * Очищает кеш страниц и объединённых ассетов.
 *
 * @return void
 */
function clearPageCache(): void {
    // Очищаем кеш страниц
    $cacheDir = APP_ROOT . '/cache/pages/';
    if (is_dir($cacheDir)) {
        $files = glob($cacheDir . '*.html');
        foreach ($files as $file) {
            @unlink($file);
        }
    }
    
    // Очищаем кеш объединённых ассетов
    $assetsDir = APP_ROOT . '/cache/assets/';
    if (is_dir($assetsDir)) {
        $files = glob($assetsDir . '*.{css,js}', GLOB_BRACE);
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}

/**
 * Сбрасывает кеш страницы по её ID: HTML-кеш + объединённые ассеты.
 * Учитывает, что главная страница кешируется как home.html.
 *
 * @param string $id ID страницы
 * @return void
 */
function clearPageCacheById(string $id): void {
    if ($id === '') {
        return;
    }

    $cacheKey = ($id === getHomePageId()) ? 'home' : $id;

    // HTML-кеш страницы
    $cacheFile = APP_ROOT . '/cache/pages/' . $cacheKey . '.html';
    if (file_exists($cacheFile)) {
        @unlink($cacheFile);
    }

    // Объединённые ассеты страницы
    $files = glob(APP_ROOT . '/cache/assets/' . $cacheKey . '.{css,js}', GLOB_BRACE);
    if (is_array($files)) {
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}

/**
 * ПЛАГИНЫ
 */
/**
 * Обработчик загрузки и установки плагина из ZIP (POST).
 *
 * @return array ['success' => string, 'error' => string]
 */
function handlePluginUpload(): array {
    if (!isset($_FILES['plugin_zip']) || $_FILES['plugin_zip']['error'] !== UPLOAD_ERR_OK) {
        return ['success' => '', 'error' => 'Ошибка загрузки файла.'];
    }
    
    $tempFile = $_FILES['plugin_zip']['tmp_name'];
    
    // Проверяем, что это ZIP
    $zip = new ZipArchive();
    if ($zip->open($tempFile) !== true) {
        return ['success' => '', 'error' => 'Файл не является ZIP-архивом.'];
    }
    
    // Читаем манифест (строго в корне архива)
    $manifestJson = $zip->getFromName('plugin.json');
    
    if (!$manifestJson) {
        $zip->close();
        return ['success' => '', 'error' => 'В корне архива отсутствует plugin.json. Убедитесь, что вы упаковали файлы плагина, а не папку с ними.'];
    }
    
    $zip->close();
    
    $manifest = json_decode($manifestJson, true);
    $id = $manifest['id'] ?? '';
    
    // Валидация ID
    if (empty($id) || !isValidId($id)) {
        return ['success' => '', 'error' => 'В plugin.json отсутствует или невалидное поле "id".'];
    }
    
     // Читаем версию из нового манифеста
    $newVersion = $manifest['version'] ?? '1.0.0';
    
    // Проверка: не установлен ли уже
    $plugins = getPluginsData();
    if (isset($plugins[$id])) {
        $currentVersion = $plugins[$id]['version'] ?? '0.0.0';
        
        // Если версии совпадают — пропускаем
        if (version_compare($newVersion, $currentVersion, '==')) {
            return ['success' => '', 'error' => 'Плагин с ID "' . e($id) . '" уже установлен (версия ' . e($currentVersion) . '). Обновление не требуется.'];
        }
        
        // Если новая версия ниже текущей — предупреждаем
        if (version_compare($newVersion, $currentVersion, '<')) {
            return ['success' => '', 'error' => 'Установленная версия плагина (' . e($currentVersion) . ') выше загруженной (' . e($newVersion) . ').'];
        }
        
        // Если новая версия выше — это обновление, продолжаем
        
        // Хук ПЕРЕД обновлением
        do_action('plugin_before_update', $id, $newVersion);
    }
    
    // Устанавливаем (с перезаписью)
    require_once __DIR__ . '/plugins.php';
    $result = installPluginFromZip($tempFile, $id);
    if ($result['success']) {
        if (isset($plugins[$id])) {
            do_action('plugin_after_update', $id, $newVersion);
            logAction('plugin_update', 'Плагин "' . $id . '" обновлён до версии ' . $newVersion, 'INFO');
            $msg = 'Плагин "' . e($id) . '" успешно обновлен до версии ' . e($newVersion) . '!';
        } else {
            do_action('plugin_after_install', $id);
            logAction('plugin_install', 'Установлен плагин "' . $id . '" (версия ' . $newVersion . ')', 'INFO');
            $msg = $result['message'];
        }
        return ['success' => $msg, 'error' => ''];
    }
}

/**
 * Обрабатывает все POST-действия с плагинами (загрузка, вкл/выкл, удаление).
 *
 * @return array ['success' => string, 'error' => string]
 */
function handlePluginAction(): array {
    $action = $_POST['plugin_action'] ?? '';
    $pluginId = $_POST['plugin_id'] ?? '';
    
    // --- УСТАНОВКА (UPLOAD) ---
    if ($action === 'upload') {
        return handlePluginUpload(); // Функция, которую мы уже написали
    }
    
    // --- УДАЛЕНИЕ ---
    if ($action === 'delete' && $pluginId) {
        if (!isValidId($pluginId)) {
            return ['success' => '', 'error' => 'Невалидный ID плагина.'];
        }
        
        $plugins = getPluginsData();
        if (!isset($plugins[$pluginId])) {
            return ['success' => '', 'error' => 'Плагин не найден.'];
        }
        
        // Хук ДО удаления (пока код плагина еще доступен)
        do_action('plugin_before_delete', $pluginId);
        
        // Удаляем папку плагина
        $pluginDir = PLUGINS_DIR . DIRECTORY_SEPARATOR . $pluginId;
        if (is_dir($pluginDir)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($pluginDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                if ($file->isDir()) {
                    rmdir($file->getRealPath());
                } else {
                    unlink($file->getRealPath());
                }
            }
            rmdir($pluginDir);
        }
        
        // Удаляем публичные ассеты (css и js)
        $cssFile = APP_ROOT . '/css/' . $pluginId . '.css';
        if (file_exists($cssFile)) {
            @unlink($cssFile);
        }
        
        $jsFile = APP_ROOT . '/js/' . $pluginId . '.js';
        if (file_exists($jsFile)) {
            @unlink($jsFile);
        }
        
        // Удаляем минифицированные версии, если были
        $cssMinFile = APP_ROOT . '/css/' . $pluginId . '.min.css';
        if (file_exists($cssMinFile)) {
            @unlink($cssMinFile);
        }
        
        $jsMinFile = APP_ROOT . '/js/' . $pluginId . '.min.js';
        if (file_exists($jsMinFile)) {
            @unlink($jsMinFile);
        }
        
        // Удаляем ассеты админки (css и js)
        $adminCssFile = CONFIG_DIR . '/css/' . $pluginId . '.css';
        if (file_exists($adminCssFile)) {
            @unlink($adminCssFile);
        }
        
        $adminCssMinFile = CONFIG_DIR . '/css/' . $pluginId . '.min.css';
        if (file_exists($adminCssMinFile)) {
            @unlink($adminCssMinFile);
        }
        
        $adminJsFile = CONFIG_DIR . '/js/' . $pluginId . '.js';
        if (file_exists($adminJsFile)) {
            @unlink($adminJsFile);
        }
        
        $adminJsMinFile = CONFIG_DIR . '/js/' . $pluginId . '.min.js';
        if (file_exists($adminJsMinFile)) {
            @unlink($adminJsMinFile);
        }
        
        // Удаляем из JSON
        // Имя плагина — ДО unset
        $pluginName = $plugins[$pluginId]['name'] ?? $pluginId;

        unset($plugins[$pluginId]);
        savePluginsData($plugins);
        do_action('plugin_after_delete', $pluginId);
        logAction('plugin_delete', 'Удалён плагин "' . $pluginId . '"' . ($pluginName !== $pluginId ? ' (' . $pluginName . ')' : ''), 'INFO');

        // Чистим кеш
        $cacheFile = DATA_DIR . 'updates_cache.json';
        if (file_exists($cacheFile)) {
            $cache = json_decode(file_get_contents($cacheFile), true);
            unset($cache['data']['new'][$pluginId]);
            safeFileWrite($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        
        return ['success' => 'Плагин "' . e($pluginName) . '" успешно удален.', 'error' => ''];
    }
    
    // --- ПЕРЕКЛЮЧЕНИЕ СТАТУСА ---
    if ($action === 'toggle' && $pluginId) {
        if (!isValidId($pluginId)) {
            return ['success' => '', 'error' => 'Невалидный ID плагина.'];
        }
        
        $plugins = getPluginsData();
        if (!isset($plugins[$pluginId])) {
            return ['success' => '', 'error' => 'Плагин не найден.'];
        }
        
        $active = ($_POST['plugin_active'] ?? '0') === '1';
        
        // Хук ДО переключения
        do_action('plugin_before_toggle', $pluginId, $active);
        
        $plugins[$pluginId]['active'] = $active;
        savePluginsData($plugins);
        
        // Хук ПОСЛЕ переключения
        do_action('plugin_after_toggle', $pluginId, $active);

        $pluginName = $plugins[$pluginId]['name'] ?? $pluginId;
        logAction('plugin_toggle', 'Плагин "' . $pluginId . '" ' . ($active ? 'включён' : 'выключен') . ($pluginName !== $pluginId ? ' (' . $pluginName . ')' : ''), 'INFO');

        return [
            'success' => 'Плагин "' . e($pluginName) . '" ' . ($active ? 'включен' : 'выключен') . '.',
            'error' => ''
        ];
    }
    
    return ['success' => '', 'error' => 'Неизвестное действие.'];
}