<?php

/**
 * =========================================================================
 * Безопасность кода: экранирование вывода, запись файлов, ZIP, CSRF, ID.
 * =========================================================================
 *
 * Файл содержит чистые помощники и не отправляет заголовки, поэтому его
 * безопасно подключать на фронте, в админке и в CLI-скриптах. Единственное
 * исключение — cms_session_start(): сессию запускает только явный вызов из
 * точки входа (config/config.php, includes/mailer.php).
 *
 * Bootstrap (CSRF-токен, константы) остаётся в config/config.php,
 * аутентификация — в admin_auth.php, журнал — в log.php.
 */

if (!defined('APP_ROOT')) { define('APP_ROOT', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')); }

/**
 * Экранирует строку для безопасного вывода в HTML
 *
 * @param string|null $str Строка для экранирования
 * @return string Экранированная строка
 */
function e(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Запускает сессию с жёсткими настройками безопасности.
 *
 * Нужен изолированным точкам входа (includes/mailer.php), которые не
 * подключают config/config.php: без этих ini_set кука сессии выходит без
 * HttpOnly/SameSite/strict-mode. Повторный вызов безопасен.
 *
 * @return void
 */
function cms_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.cookie_httponly', 1);       // Кука недоступна из JS (защита от XSS-кражи)
    ini_set('session.use_only_cookies', 1);      // ID сессии не передаётся через URL
    ini_set('session.use_strict_mode', 1);       // Отвергает неизвестный session_id (fixation)
    ini_set('session.cookie_samesite', 'Lax');   // Кука не уходит при сторонних подзапросах

    // cookie_secure — автоматически по HTTPS.
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    ini_set('session.cookie_secure', $isHttps ? 1 : 0);

    session_start();
}

/**
 * Атомарная запись файла.
 *
 * Перезапись идёт через временный файл и rename(), дописывание — с flock:
 * читатель не увидит пустой или недописанный файл.
 *
 * @param string $path Путь к файлу
 * @param string $content Содержимое
 * @param bool $append Режим добавления (true) или перезаписи (false)
 * @return bool
 */
function safeFileWrite(string $path, string $content, bool $append = false): bool {
    // Дописывание оставляем как есть: атомарная подмена для него неприменима.
    if ($append) {
        return @file_put_contents($path, $content, FILE_APPEND | LOCK_EX) !== false;
    }

    // Пишем во временный файл рядом с целевым, а затем переименовываем.
    // rename() в пределах одного каталога атомарен: читатель всегда видит
    // либо старую, либо новую версию целиком, а обрыв процесса не оставляет
    // усечённый файл (file_put_contents сначала обнуляет цель).
    try {
        $suffix = bin2hex(random_bytes(8));
    } catch (Exception $e) {
        $suffix = uniqid('', true);
    }

    $tmpPath = $path . '.' . $suffix . '.tmp';
    $handle = @fopen($tmpPath, 'wb');

    if ($handle === false) {
        return false;
    }

    $length = strlen($content);
    $offset = 0;
    $writeOk = true;

    while ($offset < $length) {
        $chunk = @fwrite($handle, substr($content, $offset));

        if ($chunk === false || $chunk === 0) {
            $writeOk = false;
            break;
        }

        $offset += $chunk;
    }

    $flushOk = @fflush($handle);
    @fclose($handle);

    if (!$writeOk || !$flushOk) {
        @unlink($tmpPath);
        return false;
    }

    // Сохраняем права исходного файла: после rename() их задаёт umask.
    if (file_exists($path)) {
        $perms = @fileperms($path);
        if ($perms !== false) {
            @chmod($tmpPath, $perms & 0777);
        }
    }

    if (!@rename($tmpPath, $path)) {
        // Windows: rename() не проходит, если файл в этот момент открыт
        // читателем (PHP открывает без FILE_SHARE_DELETE). Откатываемся
        // на прямую запись с блокировкой: она переживает конкурентное чтение,
        // хотя и теряет атомарность — только в этом аварийном пути.
        $fallback = @file_put_contents($path, $content, LOCK_EX);
        @unlink($tmpPath);
        return $fallback !== false;
    }

    return true;
}

/**
 * Экранирует строку для безопасной вставки в JS-строку внутри HTML-атрибута.
 *
 * @param string|null $str
 * @return string
 */
function escapeJsString(?string $str): string {
    $str = $str ?? '';
    return str_replace(
        ['\\', "'", '"', "\n", "\r", '<', '>', '&'],
        ['\\\\', "\\'", '\\"', '\\n', '\\r', '\\x3C', '\\x3E', '\\x26'],
        $str
    );
}

/**
 * Собирает значение атрибута onclick с подтверждением действия.
 *
 * Сообщение кодируется как JS-литерал (json_encode), а не HTML-сущностями:
 * браузер раскрывает сущности внутри атрибута до разбора JS, поэтому одного
 * e() в одинарных кавычках недостаточно — апостроф в названии ломает строку
 * и даёт stored XSS.
 *
 * @param string $message Текст подтверждения
 * @return string Значение для атрибута onclick (выводить через e())
 */
function confirmOnclick(string $message): string {
    return 'return confirm(' . json_encode($message, JSON_UNESCAPED_UNICODE) . ');';
}

/**
 * Проверяет URL на безопасность (whitelist схем).
 *
 * @param string $url URL для проверки
 * @return string Безопасный URL или '#' при ошибке
 */
function safeUrl(string $url): string {
    // Управляющие символы (табы, переводы строк и пр.) браузер вырезает из URL
    // до разбора: java\tscript: снова становится javascript:. Убираем их заранее.
    $url = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
    $url = trim($url);

    if ($url === '') {
        return '#';
    }

    // Протокол-относительная ссылка //host ведёт на другой хост.
    if (strpos($url, '//') === 0) {
        return '#';
    }

    // Разрешаем: /path, #anchor, mailto:, tel:, http(s)://
    // Запрещаем: javascript:, vbscript:, data:, всё остальное с :

    // Если URL начинается с / или # — ок
    if ($url[0] === '/' || $url[0] === '#') {
        return $url;
    }

    // Если содержит протокол
    if (preg_match('#^([a-z][a-z0-9+\-.]*):#i', $url, $m)) {
        $scheme = strtolower($m[1]);
        $allowed = ['http', 'https', 'mailto', 'tel'];
        if (!in_array($scheme, $allowed, true)) {
            return '#';
        }
    }

    return $url;
}

/**
 * Проверяет HTML на опасные конструкции.
 *
 * @param string $html Проверяемый HTML
 * @return string|null Текст ошибки или null, если всё ок
 */
function validateHtml(string $html): ?string {
    if ($html === '') return null;

    // Браузер раскрывает сущности (в т.ч. вложенные) и вырезает управляющие
    // символы до разбора: java&#x26;#x73;cript: и java\nscript: после одного
    // html_entity_decode не ловятся. Декодируем до стабилизации и убираем
    // управляющие символы, затем проверяем шаблоны.
    $decoded = $html;
    for ($i = 0; $i < 3; $i++) {
        $step = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($step === $decoded) {
            break;
        }
        $decoded = $step;
    }
    $decoded = preg_replace('/[\x00-\x1F\x7F]+/', '', $decoded);

    $dangerous = [
        '/<script/i'               => 'тег <script>',
        '/<iframe/i'               => 'тег <iframe>',
        '/<object/i'               => 'тег <object>',
        '/<embed/i'                => 'тег <embed>',
        '/<form/i'                 => 'тег <form>',
        '/<meta/i'                 => 'тег <meta>',
        '/<link/i'                 => 'тег <link>',
        '/on\w+\s*=/i'             => 'событие on*',
        '/javascript\s*:/i'        => 'javascript:',
        '/vbscript\s*:/i'          => 'vbscript:',
        '/data\s*:\s*text\/html/i' => 'data:text/html',
        '/expression\s*\(/i'       => 'CSS expression',
        '/\\\\x[0-9a-f]{2}/i'      => 'escape \\x',
        '/\\\\u[0-9a-f]{4}/i'      => 'escape \\u',
    ];

    foreach ($dangerous as $pattern => $label) {
        if (preg_match($pattern, $decoded)) {
            return 'Обнаружено недопустимое содержимое: ' . $label;
        }
    }

    return null;
}

/**
 * Очищает HTML — оставляет только безопасные теги.
 *
 * @param string $html Исходный HTML
 * @return string Очищенный HTML
 */
function sanitizeHtml(string $html): string {
    $allowed = ['b', 'i', 'u', 'strong', 'em', 'span', 'ul', 'ol', 'li', 'p', 'br', 'a', 'h1', 'h2', 'h3', 'h4'];
    $html = strip_tags($html, '<' . implode('><', $allowed) . '>');

    // Убираем опасные атрибуты
    $html = preg_replace('/\s(on\w+|style|srcdoc|formaction)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    $html = preg_replace('/javascript\s*:/i', '', $html);

    // Проверяем URL-атрибуты по декодированному значению: java&#x73;cript:
    // не ловится сырым поиском, но браузер декодирует сущности и выполняет.
    // Декодируем в цикле и убираем управляющие символы — вложенные сущности
    // (java&#x26;#x73;cript:) и разрывы слова (java\nscript:) браузер тоже
    // раскрывает до разбора URL.
    $html = preg_replace_callback(
        '/\s(href|src)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i',
        static function (array $m): string {
            $raw = trim($m[2], "\"'");
            $val = $raw;
            for ($i = 0; $i < 3; $i++) {
                $step = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($step === $val) {
                    break;
                }
                $val = $step;
            }
            $val = preg_replace('/[\x00-\x1F\x7F]+/', '', $val);
            return preg_match('/^\s*(javascript|vbscript|data)\s*:/i', $val) ? '' : $m[0];
        },
        $html
    );

    return $html;
}

/**
 * Проверяет содержимое SVG перед сохранением.
 *
 * SVG — это XML с исполняемыми возможностями: скрипты, обработчики событий
 * и внешние ссылки превращают файл в stored XSS. Одного MIME `image/svg+xml`
 * недостаточно, поэтому проверяем разметку.
 *
 * @param string $content Содержимое файла
 * @return string|null Текст ошибки или null, если файл безопасен
 */
function validateSvgContent(string $content): ?string {
    if (trim($content) === '') {
        return 'Файл SVG пуст.';
    }

    // Сущности декодируем: браузер раскрывает java&#x73;cript: в атрибутах.
    // Вложенные сущности и управляющие символы раскрываются/вырезаются тоже,
    // поэтому декодируем в цикле до стабилизации.
    $decoded = $content;
    for ($i = 0; $i < 3; $i++) {
        $step = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($step === $decoded) {
            break;
        }
        $decoded = $step;
    }
    $decoded = preg_replace('/[\x00-\x1F\x7F]+/', '', $decoded);

    $dangerous = [
        '/<\s*script/i'                 => 'тег <script>',
        '/<\s*foreignObject/i'          => 'тег <foreignObject>',
        '/<\s*(iframe|object|embed|frame|frameset|audio|video|canvas)/i' => 'встроенный HTML-элемент',
        '/<\s*!ENTITY/i'                => 'объявление ENTITY',
        '/<\?xml-stylesheet/i'          => 'инструкция xml-stylesheet',
        '/\son[a-z]+\s*=/i'             => 'обработчик события on*',
        '/(javascript|vbscript)\s*:/i'  => 'javascript:/vbscript:',
        '/expression\s*\(/i'            => 'CSS expression',
        '/(href|xlink:href)\s*=\s*["\']?\s*(?:(?:https?:|\/\/)|data:(?!image\/))/i' => 'внешняя ссылка',
    ];

    foreach ($dangerous as $pattern => $label) {
        if (preg_match($pattern, $decoded)) {
            return 'SVG содержит недопустимое содержимое: ' . $label . '.';
        }
    }

    // Должен быть корректным XML. LIBXML_NONET запрещает загрузку по сети.
    if (function_exists('simplexml_load_string')) {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return 'Файл SVG не является корректным XML.';
        }
    }

    return null;
}

/**
 * Проверяет, что данные — настоящий PNG разумного размера.
 *
 * Расширение .png само по себе ничего не гарантирует: в каталог превью
 * модулей не должны попадать произвольные байты. Проверяем сигнатуру,
 * заголовок IHDR и размеры, без GD и без предупреждений парсера.
 *
 * @param string $data     Содержимое файла
 * @param int    $maxBytes Максимальный размер в байтах
 * @return bool
 */
function isValidPngData(string $data, int $maxBytes = 2097152): bool {
    if ($data === '' || strlen($data) > $maxBytes) {
        return false;
    }

    // Сигнатура PNG: \x89PNG\r\n\x1a\n
    if (strncmp($data, "\x89PNG\r\n\x1a\n", 8) !== 0) {
        return false;
    }

    // IHDR идёт сразу после сигнатуры: длина (4) + тип (4) + ширина/высота (8).
    if (strlen($data) < 24 || substr($data, 12, 4) !== 'IHDR') {
        return false;
    }

    $size = unpack('Nwidth/Nheight', substr($data, 16, 8));
    $width  = (int)($size['width'] ?? 0);
    $height = (int)($size['height'] ?? 0);

    return $width > 0 && $height > 0 && $width <= 4096 && $height <= 4096;
}

/**
 * Проверяет архив на ZIP Slip — небезопасные имена файлов.
 *
 * Блокирует: .., абсолютные пути (/...), Windows-пути (C:\...), NUL-байты.
 * Возвращает имя первого небезопасного файла или null, если всё чисто.
 *
 * @param ZipArchive $zip Открытый архив
 * @return string|null Имя небезопасного файла или null
 */
function detectZipSlip(ZipArchive $zip): ?string {
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if ($stat === false) continue;

        $entryName = $stat['name'];
        $normalized = str_replace('\\', '/', $entryName);

        if (
            strpos($normalized, '..') !== false ||
            strpos($normalized, "\0") !== false ||
            strpos($normalized, '/') === 0 ||
            preg_match('#^[a-zA-Z]:#', $normalized) === 1
        ) {
            return $entryName;
        }
    }

    return null;
}

/**
 * Сверяет SHA-256-хеш архива с ожидаемым значением из каталога.
 *
 * Сравнение через hash_equals. Хеш неверного формата считается
 * несовпадением, а не поводом пропустить проверку.
 *
 * @param string $path     Путь к локальному файлу
 * @param string $expected Ожидаемый хеш (hex, 64 символа)
 * @return bool
 */
function verifyArchiveChecksum(string $path, string $expected): bool {
    $expected = strtolower(trim($expected));
    if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1) {
        return false;
    }

    $actual = @hash_file('sha256', $path);
    if ($actual === false) {
        return false;
    }

    return hash_equals($expected, strtolower($actual));
}

/**
 * Проверяет CSRF-токен из запроса.
 *
 * Сравнение через hash_equals, поэтому токен должен быть строкой.
 * Массив вроде csrf_token[] не вызовет TypeError, а вернёт false.
 *
 * @param string|null $token Токен из POST/GET
 * @return bool true, если токен совпадает с токеном сессии
 */
function verifyCsrfToken(?string $token): bool {
    $session = $_SESSION['csrf_token'] ?? '';
    return $session !== '' && is_string($token) && hash_equals($session, $token);
}

/**
 * Проверяет идентификатор (страница, меню, модуль, плагин, запись).
 *
 * Разрешены латиница, цифры, дефис и подчёркивание.
 *
 * @param string $id Идентификатор для проверки
 * @return bool true, если ID валиден
 */
function isValidId(string $id): bool {
    return $id !== '' && preg_match('/^[a-z0-9\-_]+$/i', $id) === 1;
}

/**
 * Проверяет, что строка — корректная SHA-256-сумма (hex, 64 символа).
 *
 * @param string $hash Проверяемое значение
 * @return bool true, если формат верный
 */
function isValidSha256(string $hash): bool {
    return preg_match('/^[a-f0-9]{64}$/', strtolower(trim($hash))) === 1;
}

/**
 * Возвращает pepper-ключ для обратимого шифрования секретов.
 *
 * Файл `config/data/.pepper` общий с паролями администратора: он создаётся
 * при необходимости и закрыт `.htaccess` вместе с каталогом. Без pepper
 * шифрование и расшифровка недоступны — возвращается пустая строка.
 *
 * @return string Pepper или пустая строка при ошибке
 */
function cms_secret_pepper(): string {
    $path = defined('CMS_PEPPER_FILE')
        ? CMS_PEPPER_FILE
        : APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '.pepper';

    if (!is_file($path)) {
        try {
            $random = bin2hex(random_bytes(32));
        } catch (Exception $e) {
            return '';
        }

        if (@file_put_contents($path, $random, LOCK_EX) === false) {
            return '';
        }

        @chmod($path, 0600);
    }

    $pepper = @file_get_contents($path);

    return $pepper === false ? '' : trim($pepper);
}

/**
 * Обратимо шифрует секрет (AES-256-CBC + pepper).
 *
 * Формат совместим с прежним шифрованием паролей бэкапов:
 * `base64(IV . base64(шифртекст))`. Контекст задаёт соль, поэтому разные
 * секреты нельзя расшифровать чужим контекстом. Это защита от случайной
 * утечки (экспорт, файловый менеджер, бэкап), а не от чтения всего диска:
 * pepper лежит рядом с конфигом.
 *
 * @param string $plain   Открытое значение
 * @param string $context Соль-контекст (например, 'cms_backup_secure_salt')
 * @return string Base64-строка или пустая строка при ошибке
 */
function cms_encrypt_secret(string $plain, string $context = 'cms_secret'): string {
    if ($plain === '') {
        return '';
    }

    $pepper = cms_secret_pepper();
    if ($pepper === '') {
        return '';
    }

    $key = hash_hmac('sha256', $context, $pepper);
    $ivLength = openssl_cipher_iv_length('aes-256-cbc');
    $iv = openssl_random_pseudo_bytes($ivLength);
    $encrypted = openssl_encrypt($plain, 'aes-256-cbc', $key, 0, $iv);

    if ($encrypted === false) {
        return '';
    }

    return base64_encode($iv . $encrypted);
}

/**
 * Расшифровывает секрет, созданный cms_encrypt_secret().
 *
 * @param string $encoded Base64-строка из конфига
 * @param string $context Соль-контекст, тот же, что при шифровании
 * @return string Открытое значение или пустая строка при ошибке
 */
function cms_decrypt_secret(string $encoded, string $context = 'cms_secret'): string {
    if ($encoded === '') {
        return '';
    }

    $pepper = cms_secret_pepper();
    if ($pepper === '') {
        return '';
    }

    $data = base64_decode($encoded, true);
    if ($data === false) {
        return '';
    }

    $ivLength = openssl_cipher_iv_length('aes-256-cbc');
    if (strlen($data) <= $ivLength) {
        return '';
    }

    $key = hash_hmac('sha256', $context, $pepper);
    $iv = substr($data, 0, $ivLength);
    $encrypted = substr($data, $ivLength);
    $result = openssl_decrypt($encrypted, 'aes-256-cbc', $key, 0, $iv);

    return $result === false ? '' : $result;
}
