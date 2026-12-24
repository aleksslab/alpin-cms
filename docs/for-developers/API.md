# API функций AlPin CMS

## 🛠 Утилиты

### `e(?string $str): string`

**HTML-escape** для безопасного вывода.

```php
echo e($page['title']);  // &lt;script&gt; → &amp;lt;script&amp;gt;
```

**Использует** `htmlspecialchars` с `ENT_QUOTES | UTF-8`.

---

### `escapeJsString(?string $str): string`

**JS-escape** для безопасной вставки в строку внутри HTML-атрибута.

```php
<button onclick="deleteModule('<?php echo e(escapeJsString($id)); ?>')">
```

**Заменяет:** `\`, `'`, `"`, `\n`, `\r`, `<`, `>`, `&`.

**Почему двойное экранирование:** `escapeJsString()` защищает JS-строку, `e()` — сам
HTML-атрибут. Обратный слэш в HTML не работает, поэтому без `e()` кавычка `"`
закрывает `onclick` раньше времени. Внутри `<script>` нужен только
`escapeJsString()` — HTML-сущности там не раскрываются.

---

### `confirmOnclick(string $message): string`

**Готовый `onclick` для подтверждения действия.** Сообщение кодируется
через `json_encode()` и подставляется как JS-литерал, поэтому кавычки,
апострофы и переводы строк в названии страницы или меню не ломают атрибут.

```php
$onclick = confirmOnclick('Удалить страницу «О нас»?');
// 'return confirm("Удалить страницу «О нас»?");'
```

```php
<button type="submit" onclick="<?php echo e($onclick); ?>">Удалить</button>
```

**Всегда** выводить через `e()`: атрибут остаётся HTML-контекстом, даже если
сам JS-литерал уже экранирован. Не собирать `return confirm('...')` вручную —
один апостроф в тексте открывает XSS.

---

### `safeUrl(string $url): string`

**Whitelist схем URL.** Возвращает `#` при опасной схеме.

```php
$url = safeUrl('javascript:alert(1)');  // '#'
$url = safeUrl('/about');               // '/about'
$url = safeUrl('https://google.com');   // 'https://google.com'
```

**Разрешает:** `/path`, `#anchor`, `http(s)://`, `mailto:`, `tel:`.  
**Запрещает:** `javascript:`, `data:`, `vbscript:`.

**Перед проверкой** удаляются управляющие символы и пробелы
(`\x00-\x20`, `\x7F`), поэтому `java\tscript:` и `java\nscript:` попадают
под запрет, а не проходят как «неизвестная схема». Значение, начинающееся с
`//` (протокол-относительный переход на чужой хост), тоже заменяется на `#`.

---

### `validateHtml(string $html): ?string`

**Проверка HTML** на опасные конструкции.  
Возвращает **текст ошибки** или `null`.

```php
$error = validateHtml('<script>alert(1)</script>');
// 'Обнаружено недопустимое содержимое: тег <script>'
```

**Проверяет после** `html_entity_decode` (**защита от обфускации**):
- `<script>`, `<iframe>`, `<object>`, `<embed>`, `<form>`, `<meta>`, `<link>`
- `on*="..."` (**события**)
- `javascript:`, `vbscript:`, `data:text/html`
- `expression(...)`
- `\x..`, `\u....`

Сущности раскрываются **до трёх раз** подряд, поэтому двойное кодирование
(`java&#x26;#9;script:`) не обходит проверку. Управляющие символы
(`\x00-\x08`, `\x0B`, `\x0C`, `\x0E-\x1F`, `\x7F`) вырезаются перед проверкой —
иначе `java\tscript:` распадается на «обычный текст».

---

### `sanitizeHtml(string $html): string`

**Очистка HTML** — **whitelist тегов**.

```php
$clean = sanitizeHtml('<p>OK</p><script>bad</script>');
// '<p>OK</p>'
```

**Разрешает:** `b, i, u, strong, em, span, ul, ol, li, p, br, a, h1-h4`.  
**Убирает опасные атрибуты** (`on*`, `style`, `srcdoc`, `formaction`).

У `href` и `src` сущности раскрываются в цикле (до трёх раз) и удаляются
управляющие символы, затем значение проверяется по схеме. Так
`href="java&#x26;#9;script:..."` не превращается в рабочую ссылку после
повторного раскодирования браузером.

---

### `validateSvgContent(string $content): ?string`

**Проверка содержимого SVG** перед сохранением. Возвращает **текст ошибки** или `null`.

```php
$error = validateSvgContent($svg);
if ($error !== null) {
    // файл отклонён
}
```

**Проверяет после** `html_entity_decode` (**сущности раскрываются в цикле,
до трёх раз** — защита от двойного кодирования):
- `<script>`, `on*="..."`, `<foreignObject>`
- встроенные HTML-элементы: `iframe`, `object`, `embed`, `frame`, `audio`, `video`, `canvas`
- `<!ENTITY>`, `<?xml-stylesheet?>`
- `javascript:`, `vbscript:`, CSS `expression(...)`
- внешние `href` / `xlink:href`; `data:image/...` разрешён

Дополнительно файл должен быть **корректным XML** (SimpleXML + `LIBXML_NONET`). SVG — XML с исполняемыми возможностями, поэтому одного MIME `image/svg+xml` недостаточно.

---

### `isValidPngData(string $data, int $maxBytes = 2097152): bool`

**Проверка, что данные — настоящий PNG** разумного размера: сигнатура, заголовок `IHDR`, ширина и высота до 4096 px, размер до 2 МБ по умолчанию. Используется при сохранении `preview.png` из ZIP модуля (загрузка через админку и установка из каталога).

```php
if (!isValidPngData($previewData)) {
    // превью не сохраняем
}
```

---

### `formatPhone(string $phone): string`

**Форматирует номер в читаемый вид**.

```php
echo formatPhone('79001234567');  // +7 (900) 123-45-67
echo formatPhone('+7 900 123 45 67');  // +7 (900) 123-45-67
```

---

### `safeFileWrite(string $path, string $content, bool $append = false): bool`

**Атомарная запись файла.**

```php
safeFileWrite($path, $json, false);  // перезапись
safeFileWrite($logFile, $line, true);  // append
```

**Как работает:**
- перезапись — временный файл рядом с целевым, `fwrite` + `fflush`, затем `rename()`.
  Читатель всегда видит либо старую, либо новую версию целиком, а обрыв процесса
  не оставляет усечённый файл; права исходного файла сохраняются;
- если `rename()` не проходит (на Windows целевой файл в этот момент открыт
  читателем), запись повторяется напрямую через `file_put_contents(..., LOCK_EX)`:
  данные не теряются, атомарность не гарантируется только в этом аварийном случае;
- `$append = true` — `file_put_contents(..., FILE_APPEND | LOCK_EX)`, блокировка
  держится на время записи.

---

### `verifyCsrfToken(?string $token): bool`

**Сравнение CSRF-токена из запроса с** `$_SESSION['csrf_token']`
**через** `hash_equals()`. **Пустая сессия или пустой токен** →
`false`.

```php
if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    die('CSRF');
}
```

---

### `cms_session_start(): void`

**Запуск сессии с теми же жёсткими настройками для любой точки входа.**
Повторный вызов безопасен: если сессия уже активна, функция ничего не делает.

```php
require_once __DIR__ . '/config/core/security.php';
cms_session_start();
```

**Зачем:** `includes/mailer.php` — изолированный эндпоинт, он не подключает
`config/config.php`. Без общего помощника его кука выходила бы без
`HttpOnly`/`SameSite`/strict-mode. `config/config.php` вызывает эту же
функцию, поэтому настройки сессии не расходятся между точками входа.

---

### `isValidId(string $id): bool`

**Проверка ID** (**модуль**, **плагин**, **страница**, **файл**) — **только**
`[a-z0-9\-_]+` **в любом регистре**: **без точек и слэшей**.
**Защищает от path traversal**.

```php
isValidId('hero');        // true
isValidId('../etc');      // false
isValidId('Hero');        // true
```

---

### `detectZipSlip(ZipArchive $zip): ?string`

**Проверка имён файлов в ZIP до** `extractTo()`. **Возвращает**
**имя опасной записи или** `null`.

**Блокирует:** `..`, **абсолютные пути** (`/`, `C:\`), **NUL-байты**.

```php
$entry = detectZipSlip($zip);
if ($entry !== null) {
    $zip->close();
    // установка отменяется
}
```

`verifyCsrfToken()`, `isValidId()`, `detectZipSlip()`,
`verifyArchiveChecksum()`, `isValidPngData()`, `cms_encrypt_secret()` и
`cms_decrypt_secret()` **живут в**
`config/core/security.php`. **Файл подключается из** `config.php` **и**
`functions.php`; **сессию и заголовки он не трогает**, **только**
**чистые помощники**.

---

### `verifyArchiveChecksum(string $path, string $expected): bool`

**Сверка SHA-256 скачанного архива с хешем из**
`catalog.json`. **Сравнение** — `hash_equals()`, **ожидаемый формат** —
`^[a-f0-9]{64}$`.

```php
if (!verifyArchiveChecksum($zipPath, $sha256)) {
    @unlink($zipPath);
    // установка отменяется
}
```

**Неверный формат хеша**, **нечитаемый файл и несовпадение** —
`false`. **Хеш неверного формата не означает** «проверку
пропустить».

**Пустая строка** — `false`: **функция не пропускает
проверку**. **Установка из каталога без** `sha256` **не начинается**:
интерфейс показывает «Скачать», архив ставят вручную из ZIP. **Решение**
**принимает загрузчик**, **а не эта функция**.

---

### `cms_encrypt_secret(string $plain, string $context = 'cms_secret'): string`

**Обратимое шифрование секрета**: AES-256-CBC, ключ —
`hash_hmac('sha256', $context, pepper)`, IV на каждое сохранение. Формат —
`base64(IV . base64(шифртекст))`, совместим с прежним форматом паролей
бэкапов. `$context` — соль: значение, зашифрованное одним контекстом, не
расшифруется другим.

```php
$enc = cms_encrypt_secret($smtpPassword, 'cms_mail_smtp');
// в JSON пишем только $enc
```

Pepper лежит в `config/data/.pepper` и создаётся при необходимости. Это
защита от случайной утечки (экспорт, файловый менеджер, бэкап), а не от
чтения всего диска: pepper хранится рядом с конфигом.

### `cms_decrypt_secret(string $encoded, string $context = 'cms_secret'): string`

**Расшифровка** значения, созданного `cms_encrypt_secret()`. **Пустая**
**строка** — при **неверном контексте**, **повреждённых данных**,
**отсутствии pepper или ошибке OpenSSL**.

```php
$password = cms_decrypt_secret($config['password_enc'], 'cms_mail_smtp');
if ($password === '') {
    // секрет недоступен — отправка отменяется
}
```

---

## 📖 Чтение данных

### `getData(string $fileName, bool $refresh = false): array`

**Читает** JSON **из** `data/{fileName}.json` **с кешем в памяти**.

```php
$settings = getData('settings');
$pages = getData('pages');
```

**Кеш** — **`$GLOBALS['DATA_CACHE']`** (**сброс при** `$refresh = true`).

---

### `getSettingsData(bool $refresh = false): array`

**Обёртка** `getData('settings')`.

---

### `getThemePalette(array $settings, string $mode = 'light'): array`

**Возвращает палитру темы** (светлую или тёмную) из настроек.

```php
$themeLight = getThemePalette($settingsData, 'light');
// ['bg_main' => '#FFFFFF', 'bg_card' => '#FFFFFF', ...]

$themeDark = getThemePalette($settingsData, 'dark');
// ['bg_main' => '#0F172A', 'bg_card' => '#1E293B', ...]
```

**Поддерживает две структуры `settings.json`:**
1. Вложенная: `theme.light.*` / `theme.dark.*`.
2. Плоская: `theme.bg_main`, `theme.bg_card`, ... — fallback для светлой темы. Для тёмной — дефолты.

**Ключи палитры:** `bg_main`, `bg_card`, `bg_section`, `text_main`, `text_muted`, `border_color`.  
**`primary_color` / `primary_dark`** — сюда **не входят** (общие для обеих тем, берутся отдельно из `$settings['theme']`).

---

### `getModulesData(): array`

**Читает** `config/data/modules.json` (**список модулей**) **и пропускает его через фильтр** `modules_data`.

Фильтр получает массив реестра и возвращает его же — так плагин **может добавить
свой модуль, не записывая файл**:

```php
add_filter('modules_data', function ($modules) {
    $modules['my-module'] = [/* name, icon, description, has_settings, version, author */];
    return $modules;
});
```

Запись живёт, только пока плагин активен: файл реестра остаётся неизменным.

---

### `getTemplateData(): array`

**Читает** `config/data/templates.json`.

---

### `syncTemplatesData(array $coreTemplates = []): array`

**Дописывает раскладки из новой версии ядра в** `config/data/templates.json`.

Файл редактируемый: пользователь мог переписать названия и зоны или добавить
свои раскладки. Существующие записи и порядок не трогаются — добавляются
только `id`, которых ещё нет. Изменения встроенных раскладок на уже
правленый файл не применяются (иначе пропали бы правки пользователя).
Возвращает актуальные данные; запись — только если что-то добавилось.

```php
$core = $archiveTemplates; // templates из config/data/templates.json архива
syncTemplatesData($core);
```

Полезно после ручного обновления (распаковка поверх): вызывается с массивом
`templates` из `config/data/templates.json` архива. Повторный вызов безопасен.

---

### `loadModule(string $id): ?array`

**Загружает описание модуля из** `config/data/modules.json`.

---

## 📄 Загрузка контента

### `loadPage(string $slug): ?array`

**Загружает страницу по slug**.

```php
$page = loadPage('about');
```

**Валидация slug** (**regex**, **без** `..`).  
**Проверка** `status === 'published'`.  
**Проверка** `unpublish_at`: если задан и уже наступил — возвращает `null` (подстраховка от задержки cron).

---

### `loadPageById(string $id): ?array`

**Загружает страницу по ID** (**без проверки статуса**).

---

### `loadTemplate(string $id): ?array`

**Загружает шаблон из** `templates.json`.

---

### `getPagesList(): array`

**Все страницы** (**для меню**, **селектов**).

---

### `getPagesListPaginated(int $page, int $perPage, string $status = '', string $search = '', string $sort = 'date', string $order = ''): array`

**С пагинацией.** `$status` — фильтр по статусу (`draft`, `scheduled`,
`published`, `archived`), пустая строка — все. `$search` — поиск по заголовку,
slug и ID (до 100 символов). `$sort` — порядок: `date` (по дате изменения),
`title` (по заголовку), `status` (опубликованные → запланированные →
черновики → снятые). `$order` — направление `asc` / `desc`; пустая строка —
по дате `desc` (свежие сверху), для остальных `asc`. Внутри равных
заголовков и статусов — свежие сверху. Фильтры и сортировка применяются
до пагинации. В каждой странице возвращается `mtime` (метка изменения),
а в `statusCounts` — счётчики всех страниц по статусам (как у
`getPagesStatusCounts()`), посчитанные за один проход.

```php
$result = getPagesListPaginated(1, 25);
// ['pages' => [...], 'total' => 100, 'page' => 1, 'totalPages' => 4,
//  'statusCounts' => ['all' => 100, 'published' => 80, ...]]

$result = getPagesListPaginated(1, 25, 'published', 'доставка', 'title', 'asc');
```

---

### `getPagesStatusCounts(): array`

**Количество страниц по статусам** — для фильтра в списке страниц и дашборда.

```php
$counts = getPagesStatusCounts();
// ['all' => 9, 'published' => 8, 'draft' => 1, 'scheduled' => 0, 'archived' => 0]
```

---

### `getMenusList(): array`

**Все меню из** `data/menus/*.json`.

---

### `loadMenu(string $id): ?array`

**Загружает меню по ID**.

---

### `getMenuItems(string $menuId): array`

**Пункты меню**.

---

### `getMainMenuId(): ?string`

**ID главного меню**.

---

### `getHomePageId(): string`

**ID главной страницы**.

---

### `getUsedModules(array $page): array`

**Уникальные ID модулей на странице**.

---

### `isModuleInstalled(string $id): bool`

**Установлен ли модуль** (**распакован**).

---

### `findModuleUsage(string $id): array`

**Где используется модуль** (**список страниц**).

---

## 🪝 Хуки и Плагины

### Список доступных хуков

| Хук | Тип | Где срабатывает | Аргументы |
|-----|-----|-----------------|-----------|
| `index_start` | action | В начале `index.php` | — |
| `admin_init` | action | В админке, после авторизации | — |
| `admin_header_notifications` | action | В хедере админки | — |
| `admin_settings_sections` | action | В Настройках сайта | — |
| `render_head_start` | action | В `<head>` (до SEO) | — |
| `render_head_end` | action | В `<head>` (перед `</head>`) | — |
| `render_body_end` | action | Перед `</body>` | — |
| `render_header_actions` | action | В шапке сайта, перед контролами (тема/бургер) | — |
| `render_header_mobile_menu` | action | В бургер-меню, после пунктов меню | — |
| `render_header_end` | action | В шапке сайта, перед `</header>` | — |
| `after_file_upload` | action | После загрузки файла (проводник / медиа) | `$filePath` |
| `admin_login_success` | action | После успешного входа в админку | `$userIp` |
| `plugin_before_toggle` | action | Перед вкл/выкл плагина | `$id`, `$active` |
| `plugin_after_toggle` | action | После вкл/выкл плагина | `$id`, `$active` |
| `plugin_before_delete` | action | До удаления плагина | `$id` |
| `plugin_after_delete` | action | После удаления плагина | `$id` |
| `plugin_before_update` | action | Перед обновлением плагина | `$id`, `$newVersion` |
| `plugin_after_update` | action | После обновления плагина | `$id`, `$newVersion` |
| `plugin_after_install` | action | После установки плагина | `$id` |
| `page_title` | filter | Заголовок страницы | `$title`, `$page` |
| `preview_enabled` | filter | Доступен ли предпросмотр. По умолчанию `false`: `?preview=` игнорируется, блок в редакторе и кнопка конструктора скрыты | `$enabled` |
| `edit_page_preview_block` | action | Блок preview в форме редактирования страницы | `$page`, `$pageId` |
| `edit_page_scripts` | action | Скрипты редактора страницы (create и edit) | `$pageId`, `$isEdit` |
| `site_preview_banner` | action | Баннер предпросмотра на фронте | `$isPreview` |
| `site_before_route` | action | В `resolve_route()` после preview, до кастомных маршрутов и страниц | `$slug`, `$isPreview` |
| `dashboard_widgets` | filter | Виджеты на вкладке «Дашборд» | `$items` |
| `save_settings_data` | filter | Массив настроек перед сохранением (при полном сохранении — собранный из POST, при сохранении из плагина — текущий `settings.json`) | `$newSettings` |
| `page_scheduling_enabled` | filter | Доступно ли планирование публикации. По умолчанию `false`: статус «По расписанию» и поля дат в редакторе не показываются | `$enabled` |
| `trash_enabled` | filter | Доступна ли корзина. По умолчанию `false`: удаление окончательное, кнопки и модалки нет | `$enabled` |
| `trash_entity_result` | filter | Результат перемещения страницы/меню в корзину | `$result`, `$type`, `$id` |
| `trash_button` | action | Кнопка «Корзина» в шапке списка | `$type`, `$returnUrl` |
| `trash_modal` | action | Модалка корзины | `$type`, `$returnUrl` |
| `lead_stored` | action | После сохранения заявки в `data/leads/` | `$lead` |
| `lead_updated` | action | После смены статуса или заметки заявки | `$lead` |
| `lead_deleted` | action | После удаления заявки | `$id` |
| `mail_sent` | action | После попытки отправки письма (успех и ошибка) | `$to`, `$subject`, `$sent`, `$error` |

#### `site_before_route($slug, $isPreview)`

Единственная точка, где плагин перехватывает запрос раньше кастомных
маршрутов и страниц — например, отдаёт `301`/`302`. Вызывается всегда,
включая предпросмотр: `$isPreview` приходит вторым аргументом.

Контракт:

- ничего не выводить до решения: после любого `echo` `headers_sent()` станет
  `true`, и `Location` уже не отправить;
- забрал запрос — отправь заголовки и заверши выполнение через `exit`;
- после `exit` остальные обработчики не выполняются, поэтому порядок задаёт
  приоритет `add_action(..., 1)`.

```php
add_action('site_before_route', function ($slug, $isPreview) {
    if ($isPreview) {
        return;
    }

    // header('Location: /new', true, 301);
    // exit;
}, 1);
```

#### `isPageSchedulingEnabled(): bool`

**Возвращает** `true`, если активный плагин включил фильтр `page_scheduling_enabled`. Ядро по умолчанию считает возможность выключенной: без обработчика фильтра страницу со статусом `scheduled` публиковать некому. Функция — в `config/core/admin_controller.php`.

```php
if (isPageSchedulingEnabled()) {
    // статус «По расписанию» и даты доступны
}
```

Влияет на:

- `config/modules/pages/edit.php` — радиокнопка «По расписанию» и поля `publish_at` / `unpublish_at`;
- `handleSavePage()` — отклоняет `status = scheduled`, если возможность выключена;
- `config/js/pages.js` — нет полей дат, подсветка статусов продолжает работать.

`loadPage()` проверяет `unpublish_at` независимо от фильтра: это страховка фронта, а не часть планировщика.

---

## 🧩 Дашборд

Дашборд — стартовая вкладка `dashboard`. Ядро даёт реестр виджетов, сетку,
оболочку карточки и раскладку; плагин объявляет виджеты фильтром
`dashboard_widgets`, а ядро рисует заголовок, иконку, размер и кнопку «убрать».

### `dashboard_widgets` (filter)

Фильтр получает пустой массив и возвращает `id => описание`:

```php
add_filter('dashboard_widgets', function (array $items): array {
    $items['my_status'] = [
        'title'       => 'Мой виджет',
        'description' => 'Что показывает',
        'icon'        => 'icon-box',
        'size'        => 'small',          // small | medium | large
        'group'       => 'Плагины',
        'default'     => true,             // попасть в набор по умолчанию
        'callback'    => 'my_widget_body', // или 'file' => __DIR__ . '/widget.php'
    ];

    return $items;
});
```

- `id` — латиница, цифры, `_` и `-`, до 64 символов; ядровые `id` не перекрываются.
- `callback` возвращает HTML **тела** карточки. Вместо него можно указать
  `file`: файл подключается так же и получает `$dashboardWidget` с описанием.
  Файл должен лежать внутри `PLUGINS_DIR`.
- Ошибка или исключение в рендере не роняет страницу: карточка показывает
  «Виджет недоступен», остальные продолжают работать.
- `default => true` добавляет виджет в набор при первом запуске, пока нет
  `config/data/dashboard.json`.
- Внутри тела виджет экранирует свои данные сам; заголовки, иконки и размер
  проверяет и экранирует ядро.

### Раскладка

`config/data/dashboard.json` хранит только `id` виджетов в нужном порядке.
Файла нет — берётся набор по умолчанию. Неизвестный `id` (плагин выключен или
удалён) не рисуется, но остаётся в файле: после включения плагина виджет
вернётся на своё место.

Функции ядра — в `config/core/dashboard.php`:

| Функция | Назначение |
|---------|-----------|
| `dashboard_available_widgets()` | Ядровые и плагинные виджеты после фильтра |
| `dashboard_get_layout()` | Текущий список `id` с учётом файла раскладки |
| `dashboard_save_layout($ids)` | Сохраняет состав и порядок |
| `dashboard_reset_layout()` | Удаляет файл — возврат к набору по умолчанию |
| `dashboard_render_widget($widget)` | Оболочка карточки и тело виджета |

---

## 📨 Заявки

Хранилище общее для форм сайта (`contacts`, `lead-form`, `quiz`) и плагина
`callback`. Файлы лежат в `data/leads/{id}.json`, каталог закрыт
`data/.htaccess`. Заявка пишется **до** отправки письма: сбой SMTP её не теряет.

ID имеет вид `ГГГГММДД-ЧЧММСС-xxxxxxxx` и проверяется по регулярке, поэтому
подставить путь через ID нельзя.

### `lead_store(array $lead): ?string`

Сохраняет заявку и возвращает её ID (или `null`, если каталог недоступен).

```php
$leadId = lead_store([
    'source'     => 'lead-form',     // contacts | lead-form | quiz | callback | other
    'form_title' => 'Заявка с лендинга',
    'name'       => $name,
    'email'      => $email,
    'phone'      => $phone,
    'message'    => $message,
    'extra'      => ['Вопрос 1' => 'Да'],  // плоские пары «подпись → значение»
    'page'       => lead_request_page(),   // путь страницы из referer
    'ip'         => $_SERVER['REMOTE_ADDR'] ?? '',
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
]);
```

Что делает нормализация:

- `source` и `status` — только из `lead_sources()` / `lead_statuses()`, иначе `other` / `new`;
- текстовые поля обрезаются (`name` 120, `email` 120, `phone` 40, `message` 5000),
  теги вырезаются;
- `extra` — скаляры и массивы скаляров, не больше 300 символов на значение;
- `created_at` можно передать явно — это нужно при импорте старых журналов.

### `lead_get(string $id): ?array` · `lead_all(): array`

Чтение одной заявки и всего списка (новые сверху).

### `lead_update(string $id, array $patch): bool`

Меняет `status` (только из `lead_statuses()`) и/или `note` (до 1000 символов).
Неизвестный статус — `false`, файл не переписывается.

### `lead_set_mail(string $id, bool $sent, string $error = ''): bool`

Дописывает результат отправки письма в блок `mail`: `sent`, `error`, `at`.

### `lead_delete(string $id): bool`

Удаляет файл заявки. Срабатывает `lead_deleted`.

### `lead_count_recent(string $ip, int $seconds): int`

Сколько заявок с IP пришло за окно. Используется обработчиками форм для лимита
отправок (у `includes/mailer.php` — 3 за 10 минут, у `callback` — 3 в час).

### `lead_sources(): array` · `lead_statuses(): array`

Справочники «ключ → подпись»: `contacts`, `lead-form`, `quiz`, `callback`,
`other`; `new`, `in_progress`, `closed`.

### `lead_request_page(): string`

Путь страницы из `HTTP_REFERER` без query-строки — только безопасные символы.

---

## 📧 Журнал исходящей почты

Каждая попытка `send_site_mail()` оставляет запись в `config/data/mail_log.json`.
Журнал нужен потому, что письма уходят и с фронта (`includes/mailer.php`,
плагин `callback`), где `logAction()` и `admin_controller.php` недоступны.

### `mail_log_append(string $toEmail, string $subject, bool $sent, string $error = ''): void`

Дописывает запись `{time, to, subject, sent, error}`. Хранятся последние 200 —
старые вытесняются.

### `mail_log_entries(int $limit = 100): array`

Читает журнал, новые сверху. `$limit = 0` — все записи.

### `mail_log_clear(): bool`

Очищает журнал. Вызывается из вкладки «Логи системы» (плагин `logs`),
действие пишется в журнал как `mail_log_clear`.

---

## 🎨 Рендер

### `renderBreadcrumbs(array $page): string`

**Рендерит хлебные крошки** для текущей страницы.

```php
echo renderBreadcrumbs($page);
```

**Логика:**
1. Проверяет `breadcrumbs_enabled` в настройках.
2. Если текущая страница — главная, проверяет `breadcrumbs_show_on_home` (если выключено — возвращает пустую строку).
3. Ищет страницу в `main_menu` (рекурсивно по `children`).
4. Если находит — строит цепочку от корня. Если нет — `[Корень] → Заголовок страницы`.
5. Учитывает настройки: показывать ли корень (`breadcrumbs_show_home_root`), текст корня (`breadcrumbs_home_label`), разделитель (`breadcrumbs_separator`).
6. Возвращает HTML с микроразметкой Schema.org (`BreadcrumbList`).

**Важно:** если цепочка пустая (например, на главной при выключенном корне) — возвращает пустую строку.

---

### `render_module(string $moduleId, array $moduleData = [], array $settings = []): string`

**Рендерит модуль на фронте**.

```php
echo render_module('hero', ['title' => 'Hello']);
```

**`include` файла** `modules/{moduleId}.php` **с буферизацией**.

---

### `renderMainMenu(array $items): string`

**HTML главного меню** (**desktop**).

**Использует** `safeUrl()` **и** `e()`.

---

### `renderMobileMenu(array $items): string`

**HTML мобильного меню** (**бургер**).

---

### `getModuleAssets(array $moduleIds, ?array $settings, string $pageId): array`

**URLs CSS**/**JS модулей** (**или объединённых**).

```php
$assets = getModuleAssets(['hero', 'faq'], $settings, 'home');
// ['css' => [...], 'js' => [...]]
```

**Важно:** в возвращённых URL уже подставлен `?v=filemtime(...)`. В корневом
`.htaccess` для CSS/JS включён годовой `immutable`, поэтому свои ассеты (плагин,
модуль, шаблон) подключайте только с версией:

```php
$v = @filemtime(APP_ROOT . '/css/my.css');
echo '<link href="css/my.css?v=' . $v . '" rel="stylesheet" type="text/css"/>';
```

Без `?v=` правка файла не дойдёт до посетителя с прогретым кешем. Админские
ресурсы (`config/`) перекрыты в `config/.htaccess` — там час и `must-revalidate`.

---

### `getCombinedAssets(array $moduleIds, array $settings, string $pageId): array`

**Объединённые CSS**/**JS в** `/cache/assets/{pageId}.{css,js}`.

---

## 💾 Запись данных

### `saveData(string $fileName, array $data): bool`

**Сохраняет** JSON **в** `data/{fileName}.json`.

---

### `savePageData(string $id, array $data): bool`

**Сохраняет страницу**.

---

### `saveMenu(string $id, array $data): bool`

**Сохраняет меню**.

---

### `saveModulesData(array $data): bool`

**Сохраняет** `config/data/modules.json` **через** `safeFileWrite()`.

**Формат** — **объект**, **ключ** — **ID модуля**:

```json
{
    "hero": {
        "name": "Герой (Hero)",
        "icon": "icon-layout-dashboard",
        "description": "Полноэкранный блок",
        "has_settings": true,
        "auto_unpack": false,
        "version": "1.0.0",
        "author": "AlekSSLab"
    }
}
```

**Порядок ключей** — **порядок вывода в админке**.
`syncModulesData()` **сохраняет его и добавляет новые модули**
**в конец**.

---

### `handleSaveSettings(): array`

**Сохраняет настройки сайта**.

```php
$res = handleSaveSettings();
// ['success' => '...', 'error' => '']
```

**Валидация** `name`/`slogan`/`footer_copyright` (**санитайзер**).  
**Валидация** `email`.  
**Сброс кеша:** любое успешное сохранение вызывает `clearPageCache()` — настройки
(контакты, логотип, `custom_css`, варианты шаблонов, ассеты) влияют на все страницы.

**Режим сохранения** определяется скрытым полем `settings_full`:

- `settings_full=1` — форма «Настроек сайта» (`config/modules/config_vars.php`): `$newSettings` **пересобирается с нуля** из POST. Ключи, которых нет в форме (настройки выключенных плагинов, пользовательские поля), при этом **сохраняются** из текущего `settings.json`.
- поля нет — форма плагина (например, вкладка «Логи»): берётся текущий `settings.json`, поверх которого фильтр `save_settings_data` записывает только присланные плагином поля. Настройки сайта не затираются.

Форма плагина `settings_full` **не добавляет**. Сохранение своих полей плагин оформляет через `save_plugin_settings()` (см. `PLUGINS.md`).

---

### `handleExportSettings(): void`

**Скачивает текущие настройки сайта** одним JSON-файлом (`data/settings.json`,
`Content-Disposition: attachment`). Вызывается POST-полем `export_settings`;
CSRF проверяется общим барьером `config/index.php`. Повреждённый
`settings.json` не экспортируется — админ возвращается с ошибкой.

---

### `handleImportSettings(): array`

**Восстанавливает настройки из загруженного JSON-файла**. Поля POST:
`import_settings=1` и `settings_file` (multipart, до 1 МБ). Принимает только
JSON-объект верхнего уровня (UTF-8, BOM допускается); проверяет HTML-поля
`name`/`slogan`/`footer_copyright` и типы массиво-объектных полей (`theme`,
`socials`, `minify_exceptions`, `config_sections_order`,
`config_sections_hidden`, `log_settings`, `search`).

**Последствия импорта:** `settings.json` заменяется целиком, вызываются
`settings_before_save` и `settings_saved`, синхронизируется `css/custom.css`,
при включении минификации создаются `.min`, сбрасывается кеш страниц.
Данные вне `settings.json` (почта, настройки плагинов) не затрагиваются.

---

### `applyCustomCssFromSettings(array $settings): void`

Записывает `custom_css` в `css/custom.css` или удаляет файл при пустом
значении. Общий помощник для обычного сохранения и импорта настроек.

---

### `handleSavePage(): array`

**Сохраняет страницу** (**создание**/**редактирование**).

**Валидация** `title`, `slug`, `template`, `status` (4 значения: `draft` / `scheduled` / `published` / `archived`).  
**Валидация дат:**
- `scheduled` требует `publish_at` в будущем.
- `unpublish_at` (если задан) — в будущем и позже `publish_at`.
- Даты в прошлом → ошибка.

**Очистка дат по статусу:**
- `draft` / `archived` → обе даты обнуляются.
- `published` → `publish_at` обнуляется, `unpublish_at` сохраняется.

**Сохранение** `rows`/`columns`/`modules`.  
**Сброс кеша** страницы через `clearPageCacheById($id)`.

---

### `handleExportPage(): void`

**Экспортирует страницу** в JSON-конверт (`Content-Disposition: attachment`).
Вызывается POST-полями `export_page=1` и `id`; CSRF проверяется общим барьером.
Формат: `format: "alpin-page"`, `format_version: 1`, `cms_version`,
`exported_at`, `dependencies.modules` (`id => {name, version}`) и `page`.
Перед экспортом `stripPageServiceFields()` убирает `history_key`,
`preview_token`, `slug_history` и служебные `_jsId`; зависимости собирает
`collectPageModuleDependencies()`.

---

### `handleImportPage(): array`

**Импортирует страницу** из поля `page_file` (multipart, `.json`, до 2 МБ),
POST-поле `import_page=1`. Принимает конверт `alpin-page` версии 1 или «сырой»
JSON страницы. `parseImportedPage()` проверяет JSON, `title`, `meta` и структуру
`rows → columns → modules`; требования по версиям модулей берутся из конверта
и объединяются с модулями из `rows` (`mergePageModuleDependencies()`).
`validatePageModuleDependencies()` требует, чтобы модуль был установлен
(`isModuleInstalled()`) и его версия была не ниже требуемой.

Страница создаётся черновиком с новым ID/slug (`generateImportedPageId()`:
`{slug}-import`, затем `-import-2` и далее); `buildImportedPageData()` сбрасывает
статус, даты публикации, историю и preview-токен, неизвестный шаблон заменяет
на `full-width`. Сохранение идёт по контракту ядра: `page_data_before_save` →
`page_before_save` → `savePageData()` → `clearPageCacheById()` → `page_saved`
(`$oldPage = null`). Возвращает `['success' => string, 'error' => string, 'id' => string]`.

---

### `handleDeletePage(): void`

**Удаляет страницу**. **Редирект на список**. Использует `deletePageById()`.

---

### `deletePageById(string $pageId): array`

**Удаляет страницу** — в корзину, если плагин корзины активен, иначе
окончательно. Единый путь для одиночного и массового удаления: проверяет ID,
защищает главную, вызывает `page_before_delete`, фильтр `trash_entity_result`,
`page_deleted` и сбрасывает кеш.

```php
$result = deletePageById('about');
// ['success' => true, 'error' => '', 'permanent' => false, 'title' => 'О нас']
```

---

### `setPageStatusById(string $pageId, string $status): array`

**Меняет статус страницы без редактирования контента.** Допустимые статусы:
`published`, `archived`. При публикации обнуляется `publish_at`, при снятии —
обе даты. Проходит те же хуки, что и обычное сохранение
(`page_data_before_save`, `page_before_save`, `page_saved`) и сбрасывает кеш.

```php
$result = setPageStatusById('about', 'archived');
// ['success' => true, 'error' => '']
```

---

### `handleBulkPagesAction(): void`

**Массовые действия со страницами**: `publish`, `unpublish`, `trash`. Принимает
`ids[]` (до 200), логирует одну запись на операцию и возвращает к тем же
фильтрам списка. Удаление идёт через `deletePageById()` — с корзиной и хуками.

---

### `handleClonePage(): void`

**Клонирует страницу в** `{id}-copy`.

---

### `handleSetHomePage(): void`

**Назначает главную страницу**.

---

### `handleSaveMenu(): array`

**Сохраняет меню**.

---

### `handleDeleteMenu(): void`

**Удаляет меню**.

---

### `handleSetMainMenu(): void`

**Назначает главное меню**.

---

### `handleModuleAction(): array`

**Управление модулями** (POST `module_action`):
- `upload` — загрузка ZIP из формы.
- `delete` — удалить **только код** (архив и запись в реестре остаются).
- `purge` — удалить **полностью**: код, архив, превью и запись в
  `config/data/modules.json`.

**Распаковка** — отдельный POST `unpack_module=1` (`admin_actions.php` →
`unpackModule()`).

**Валидация** `manifest.id` и `isValidId()`.  
**`detectZipSlip` перед распаковкой**.  
**Проверка** `findModuleUsage()`: используемый на страницах модуль удалить
нельзя.  
**Flash** — через `setFlash()`/`renderFlash()`.

---

### `unpackModule(string $moduleId): array`

**Распаковывает модуль из** `config/modules/archives/{id}.zip`
**в** `config/modules/{id}/`, `modules/{id}.php`, `css/{id}.css`,
`js/{id}.js`.

**Валидация** `$moduleId` (**`isValidId`**).  
**`detectZipSlip`**.

`unpackModule()` **доступна на фронте**: **определена в**
`config/core/modules.php`, **подключается через** `functions.php`.

---

### `unpackModuleArchive(string $zipPath, string $moduleId): array`

**Внутренняя распаковка произвольного ZIP во временную**
**папку** `config/modules/_temp/{id}/`, **затем копирование** `admin/` **и**
`site/` **по местам**.

**Перед копированием старый код переносится в**
`config/modules/_backup/` (`_moduleStashCode()`). **Если копирование**
**сорвалось**, **новые файлы удаляются**, **старый код**
**возвращается** (`_moduleRestoreCode()`). **При успехе резервная**
**копия удаляется**.

**`.min`-файлы и кеш обновляются только в админке**
(**через** `function_exists()`). **Остатки прерванных распаковок**
**в** `config/modules/_backup/` **и** `_temp/` **старше часа удаляются**
`_moduleCleanupRuntime()`.

---

### `removeModuleFiles(string $moduleId): array`

**Удаляет распакованный код модуля**: `config/modules/{id}/`,
`modules/{id}.php`, `css/{id}.css`, `css/{id}.min.css`, `js/{id}.js`,
`js/{id}.min.js`.

**Возвращает:** `['success' => bool, 'message' => string, 'deleted' => int]`.  
**Архив и запись в** `modules.json` **остаются** — **для этого**
**есть** `purgeModule()`.

---

### `purgeModule(string $moduleId): array`

**Полное удаление**: `removeModuleFiles()` + архив
`config/modules/archives/{id}.zip` + превью
`config/modules/previews/{id}.png` + запись в `modules.json`.

---

### `reinstallModule(string $moduleId): array`

**Удаляет код и распаковывает архив заново**.

---

### `validateModuleArchive(string $zipPath, string $moduleId): array`

**Проверка ZIP перед установкой**:

- `manifest.json` **в корне**;
- `id` **в манифесте совпадает с** `$moduleId`;
- **нет** `plugin.json` (**это не плагин**);
- **есть** `site/module.php`;
- **версия не ниже установленной** (**запрет даунгрейда**);
- **нет ZIP Slip**.

**Возвращает:** `['success' => bool, 'message' => string, 'manifest' => array]`.

---

### `installModuleFromZip(string $zipPath, string $id, bool $replace = false, bool $unpack = true): array`

**Установка или обновление модуля из ZIP**:

1. `validateModuleArchive()`;
2. **если модуль уже установлен и** `$replace = false` — **отказ**;
3. **копия архива в** `config/modules/archives/{id}.zip`;
4. **превью из** `preview.png` **в** `config/modules/previews/{id}.png`;
5. **если** `$unpack = true` — `unpackModuleArchive()` **с резервной**
   **копией старого кода**;
6. **если** `$unpack = false` **и модуль был установлен** —
   `removeModuleFiles()`: **старый код не должен отдаваться**
   **вместо нового**, **он распакуется при добавлении на**
   **страницу**;
7. **запись в** `modules.json`.

**Порядок вызова**:

- **новый модуль из каталога** — `$unpack = false` (**код не**
  **нужен**, **пока модуль не добавлен**);
- **обновление из каталога** — `$unpack = isModuleInstalled($id) &&
  !empty(findModuleUsage($id))`;
- **ручная загрузка ZIP** — **решает** `admin_controller.php`:
  `auto_unpack` **или использование на страницах**.

**Используется вкладкой** «Модули», **AJAX**
`module_install_from_url` **и плагином** `updates`.

---

### `downloadModuleZip(string $url, string $id, string $expectedSha256 = '', ?string &$error = null): ?string`

**Скачивает архив модуля во временный файл**
`data/module_{id}.zip`.

**Ограничения: только** `http(s)://`, **не более 10 МБ**, **таймаут**
**30 с**. **Возвращает** `null` **при ошибке** — **файл удаляется**,
**причина кладётся в** `$error`.

**Если** `$expectedSha256` **не пуст**, **архив сверяется через**
`verifyArchiveChecksum()`; **несовпадение удаляет файл и**
**отменяет установку**. **Пустая строка** — **проверки нет** (**ручная
установка**); **установка из каталога всегда передаёт хеш**.

**Та же сигнатура у** `downloadPluginZip()`**.**

---

### `syncModulesData(): array`

**Синхронизирует** `config/data/modules.json` **с архивами в**
`config/modules/archives/`.

- **существующие записи обновляются на месте**, **порядок**
  **сохраняется**;
- **новые архивы добавляются в конец**;
- **записи без архива удаляются**.

**Возвращает актуальный список модулей**.

---

### `handleSaveSecurity(): array`

**Сохраняет настройки безопасности.**

**Валидация** `From:` (**Host Header Injection**).

**Сохранение формы требует текущий пароль всегда, даже если**
**меняются только лимиты брутфорса или таймаут сессии.**
**Пароль приходит одноразовым подтверждением из модалки**
(`requireSecurityConfirmation('save', ...)`) **либо аварийным полем**
`sec_current_password`, **если JavaScript отключён. Сверка идёт**
**с текущим логином из** `credentials.json` (**пароль привязан**
**к логину через** `hash_hmac`).

**Неверный пароль учитывается отдельным счётчиком**
(`security_attempts`, **лимит** — **константы** `SECURITY_FORM_MAX_ATTEMPTS`
**и** `SECURITY_FORM_LOCKOUT_MINUTES`), **а не счётчиком входа.**
**После третьей ошибки сессия уничтожается и выполняется**
**переход на** `index.php?msg=security_failed`. **До окончания паузы**
**действие возвращает ошибку с числом минут. Верный текущий**
**пароль снимает серию ошибок. При успехе подтверждение**
**снимается** `consumeSecurityConfirmation('save')`.

Вызывается диспетчером `handle_admin_post_actions()` по схеме
Post/Redirect/Get: флеш ставится там же, затем редирект на
`index.php?tab=security`. Так же обрабатываются `action_unban` и
`action_manual_ban` — **оба требуют подтверждения своего типа**
(`unban` / `ban`). **При успешной смене логина или пароля** — **выход,**
**редирект на** `index.php?msg=updated`.

---

### `handleSecurityConfirmation(): array`

**AJAX-действие** `security_confirm=1` (`POST`). **Проверяет текущий пароль**
**из модалки и выдаёт одноразовое подтверждение:**

```php
$_POST = [
    'security_confirm'     => '1',
    'confirm_action'       => 'save', // save | unban | ban
    'sec_current_password' => '...',
];

// Ответ:
// {"ok": true,  "error": "", "logout": false}
// {"ok": false, "error": "...", "logout": true} — третья ошибка, сессия уничтожена
```

**Тип действия проверяется по белому списку**; `requireSecurityConfirmation()`
**принимает только токен своего типа. Поле пароля нигде**
**не сохраняется.**

---

### `verifySecurityPassword(string $password): array`

**Общая проверка текущего пароля для модалки и аварийного**
**поля. Порядок: пауза** → **пустой пароль** → `hash_hmac` + `password_verify`
**с текущим логином. Возвращает** `['ok' => bool, 'error' => string,
'logout' => bool]`. **Счётчик** `security_attempts` **и лимит** — **те же,**
**что у формы.**

---

### `issueSecurityConfirmation(string $action): void`

**Кладёт в сессию** `security_confirmation` **вида** `{action, at}`.
**Срок жизни** — `SECURITY_CONFIRM_TTL` (300 **секунд**).

---

### `hasSecurityConfirmation(string $action): bool`

**Проверяет тип действия и срок. Просроченное подтверждение**
**удаляет.**

---

### `consumeSecurityConfirmation(string $action): void`

**Снимает подтверждение после успешного действия. Ошибка**
**валидации (например, кривой IP) подтверждение не сжигает.**

---

### `requireSecurityConfirmation(string $action, string $password = ''): ?array`

**Требует подтверждение для обычной POST-формы. Возвращает**
`null`, **если действие разрешено, или массив ошибки для флеша.**
**Принимает токен из модалки либо пароль из** `sec_current_password`
**(аварийный путь без JavaScript). Третья ошибка пароля** —
`endAdminSession()` **и редирект на** `index.php?msg=security_failed`.

---

### Резервное копирование

Функциональность резервного копирования вынесена в плагин `backups` и в ядре
не документируется. Плагин использует только публичный API ядра:
`safeFileWrite()`, `detectZipSlip()`, `logAction()`, `setFlash()` и реестр
фоновых задач (`register_cron_task()`).

---

### `clearPageCache(): void`

**Очистка кеша страниц** + **объединённых ассетов**.

Вызывается при любом успешном сохранении настроек сайта или плагина
(`handleSaveSettings()`): настройки влияют на все страницы, поэтому кеш
сбрасывается целиком.

---

### `clearPageCacheById(string $id): void`

**Очистка кеша одной страницы** (HTML + объединённые ассеты).

Отличие от `clearPageCache()`: чистит **только** страницу с указанным ID, а не весь кеш. Используется при сохранении одной страницы или при её публикации/архивации — чтобы не сбрасывать кеш всего сайта.

```php
clearPageCacheById('about');
// Удаляет cache/pages/about.html
// Удаляет cache/assets/about.css, cache/assets/about.js
```

**Особенность:** для главной страницы (getHomePageId()) ключ кеша — home, а не реальный ID. Учитывается автоматически.

**Используется в:**

handleSavePage() — при сохранении страницы.

Плагин `publish` (cron-задача) — при автопубликации / архивации.

---

## 🗑 Корзина

Корзина реализована плагином `trash` (`config/plugins/trash/`). Ядро знает
только возможность и контракт; функции перемещения, восстановления и очистки
в ядро не входят. Обе функции ниже — в `config/core/admin_controller.php`:
корзина относится к админке и на фронте не нужна.

### `isTrashEnabled(): bool`

**Проверяет, доступна ли корзина.** Возвращает результат фильтра
`trash_enabled` (по умолчанию `false`).

```php
if (isTrashEnabled()) {
    // плагин активен: удаление идёт в корзину
}
```

Плагин включает возможность в своём `plugin.php`:

```php
add_filter('trash_enabled', function () {
    return true;
});
```

---

### `getDeleteConfirmMessage(string $type, string $title): string`

**Возвращает текст подтверждения удаления** для `confirm()`.

- корзина доступна — «Переместить страницу/меню «…» в корзину?»;
- корзина отключена — предупреждение об окончательном удалении.

```php
$message = getDeleteConfirmMessage('page', $page['title']);
```

---

### Хуки корзины

| Хук | Тип | Что делает |
|---|---|---|
| `trash_enabled` | filter | Включает корзину. По умолчанию `false` |
| `trash_entity_result` | filter | Ядро передаёт `null, $type, $id`; плагин возвращает результат перемещения в корзину или `null` |
| `trash_button` | action | Вывод кнопки «Корзина» в шапке списка. Аргументы: `$type`, `$returnUrl` |
| `trash_modal` | action | Вывод модалки корзины. Аргументы: `$type`, `$returnUrl` |

**Поведение ядра:**

- `handleDeletePage()` / `handleDeleteMenu()` вызывают
  `apply_filters('trash_entity_result', null, $type, $id)`;
- плагин вернул массив — ядро пишет `page_trash` / `menu_trash`, сбрасывает
  кеш страницы и показывает «перемещено в корзину»;
- вернулся `null` — ядро удаляет файл окончательно, пишет `page_delete` /
  `menu_delete` и вызывает `trash_item_purged` с блоком `_trash`, чтобы
  плагины (например, `history`) почистили связанные данные.

---

### Контракт событий

Плагин `trash` вызывает события, на которые подписываются другие плагины:

- `page_before_delete($id)`, `page_deleted($id)`;
- `page_before_restore($originalId)`, `page_restored($newId)`;
- `trash_item_purged($trashData)` — данные файла корзины с блоком `_trash`.

`trash_item_purged` также вызывается ядром при окончательном удалении, когда
корзина отключена.

---

## 👁 Предпросмотр

Предпросмотр реализован плагином `preview` (`config/plugins/preview/`). Ядро
оставляет режим рендера и публичные функции чтения; создание, токены, UI и
очистка — в плагине.

### `isPreviewEnabled(): bool`

**Проверяет, доступен ли предпросмотр.** Возвращает результат фильтра
`preview_enabled` (по умолчанию `false`). Функция — в `config/core/functions.php`.

```php
if (isPreviewEnabled()) {
    // ?preview= и блок в редакторе доступны
}
```

Плагин включает возможность в `plugin.php`:

```php
add_filter('preview_enabled', function () {
    return true;
});
```

Пока фильтра нет:

- `?preview={token}` игнорируется, старые ссылки не открывают страницы;
- блок «Ссылка для согласования» и кнопка «Предпросмотр» не выводятся;
- AJAX-эндпоинты preview не отвечают.

### `loadPreviewById(string $previewId): ?array`

Читает временный preview-файл `data/preview/{id}.json`, **убирает** служебный
блок `_preview`. **Живёт в `functions.php`** — нужна фронту.

### `loadPageByPreviewToken(string $token): ?array`

Ищет страницу по `preview_token` в `data/pages/*.json`. Возвращает страницу в
**любом** статусе. **Живёт в `functions.php`.**

### Создание временного preview

Создание и перезапись временных preview, а также генерация постоянных токенов —
внутри плагина (обработчики на `admin_init`). Ядро своих preview-эндпоинтов не
регистрирует. Внешний контракт для других плагинов — только чтение через
`loadPreviewById()` и `loadPageByPreviewToken()`.

### Запись preview_token

`preview_token` записывается в `data/pages/{id}.json` **только при сохранении
страницы**: плагин ловит `page_data_before_save` и читает hidden-поле
`preview_token`. Пустое значение удаляет токен. При создании страницы токен не
пишется. `handleClonePage()` не копирует `preview_token` — защита от дублей.

### Хуки предпросмотра

| Хук | Где | Что делает |
|---|---|---|
| `preview_enabled` (фильтр) | `functions.php` | Включает предпросмотр |
| `admin_login_success` | `admin_auth.php` | Событие входа (плагин чистит временные preview) |
| `edit_page_preview_block` | `pages/edit.php` | Блок в форме редактирования страницы |
| `edit_page_scripts` | `pages/edit.php` | Скрипты редактора (create и edit) |
| `site_preview_banner` | корневой `index.php` | Баннер предпросмотра |

### Данные

- `data/preview/{preview_id}.json` — временные preview (32 hex), `.htaccess` рядом;
- `data/pages/{id}.json` → `preview_token` — постоянная ссылка для согласования.

Файлы данных остаются на месте при выключении и удалении плагина.

---

## 🚧 Технические работы

Режим техработ — плагин `maintenance` (`config/plugins/maintenance/`).
В ядре остаётся только шаблон `templates/maintenance.php`: плагин подключает
его при 503, тему можно переопределить.

- Настройки (`maintenance_enabled`, `maintenance_message`, `maintenance_until`,
  `maintenance_bypass_token`, `maintenance_show_timer`) — в `settings.json`.
- Bypass-токен генерируется в админке на клиенте (`crypto.getRandomValues`)
  и сохраняется вместе с формой. Отдельного AJAX-эндпоинта в ядре нет.
- Автоснятие по `maintenance_until` выполняет плагин на `index_start`.
- Заголовки 503, `Retry-After`, `X-Robots-Tag` и bypass-cookie — в плагине.

---

## 🖼 Медиа

### Хелперы для фронта (`functions.php`)

#### `mediaLazyAttrs(): string`

Возвращает строку с атрибутами lazy-загрузки для `<img>`.

```php
// media_lazy_enabled = true:
// → 'loading="lazy" decoding="async" '
// media_lazy_enabled = false:
// → ''
```

**Использование:**
```php
<img src="..." <?php echo mediaLazyAttrs(); ?>alt="...">
```

**Не применять** к hero, carousel, slider-advanced и логотипу в хедере (LCP).

---

#### `mediaImageSrc(string $url): string`

Подменяет `src` на `.webp`, если такой файл **существует** рядом с оригиналом.

```php
mediaImageSrc('images/photo.jpg');   // 'images/photo.webp' (если есть)
mediaImageSrc('images/photo.jpg');   // 'images/photo.jpg' (если .webp нет)
mediaImageSrc('images/photo.webp');  // 'images/photo.webp' (не трогает)
mediaImageSrc('images/logo.svg');    // 'images/logo.svg' (не трогает)
mediaImageSrc('https://cdn.com/a.jpg'); // без изменений
mediaImageSrc('data:image/png;base64,...'); // без изменений
```

**Пропускает:** `data:`, `http(s)://`, `//`, `.webp`, `.svg`, `.avif`, `.ico`.

**Примечание:** Функция только **читает** наличие `.webp`. Сами `.webp` создаются плагином «Медиа (WebP)» (см. `PLUGINS.md`).

**Результат кешируется** в памяти на время запроса (`static $cache`).

**Использование:**
```php
<img src="<?php echo e(mediaImageSrc($url)); ?>" <?php echo mediaLazyAttrs(); ?>alt="...">
```

---

#### `mediaResponsiveWidths(): array`

Возвращает ширины респонсивных WebP-версий: `[320, 640, 1024]`. Список
согласован с плагином «Медиа (WebP)»: рядом с оригиналом создаются файлы
`photo-320.webp`, `photo-640.webp` и `photo-1024.webp`. Версия 1024 px для
jpg/png создаётся, только если полного `photo.webp` нет; для нативных
`.webp` — только версии меньше исходной ширины.

```php
mediaResponsiveWidths(); // [320, 640, 1024]
```

---

#### `mediaSrcsetAttrs(string $url, string $sizes = '100vw'): string`

Возвращает строку с атрибутами `srcset` и `sizes` для `<img>`. Кандидаты
берутся только из **существующих** файлов: респонсивные версии из
`mediaResponsiveWidths()` и полный файл из `mediaImageSrc()`. Ширина полного
файла читается через `getimagesize()` и кешируется в памяти. Если ни одной
версии нет — возвращает пустую строку, и разметка модуля не меняется.

```php
mediaSrcsetAttrs('images/photo.jpg', '(max-width: 640px) 100vw, 50vw');
// srcset="images/photo-320.webp 320w, images/photo-640.webp 640w, images/photo-1024.webp 1024w, images/photo.webp 1280w" sizes="(max-width: 640px) 100vw, 50vw "
mediaSrcsetAttrs('images/logo.svg');        // ''
mediaSrcsetAttrs('https://cdn.com/a.jpg');  // ''
```

**Пропускает:** `data:`, `http(s)://`, `//`, пути с `..`, форматы кроме
`jpg`/`jpeg`/`png`/`webp`. Не создаёт версии шире оригинала (без апскейла).
Для `.webp`-оригиналов полным кандидатом остаётся сам `.webp`. Если версия
в полную ширину jpg/png (`photo-1024.webp` при исходнике 1024 px) уже есть,
она заменяет полный jpg-кандидат — в `srcset` не попадают два URL с
одинаковым `1024w`.

**Использование:**
```php
<img src="<?php echo e(mediaImageSrc($url)); ?>" <?php echo mediaLazyAttrs(); ?><?php echo mediaSrcsetAttrs($url, '100vw'); ?>alt="...">
```

**Примечание:** функции только **читают** наличие файлов. Версии создаются
плагином «Медиа (WebP)» (см. `PLUGINS.md`).

---

### Медиа (WebP)

Конвертация, статистика, респонсив-версии и массовая переработка
изображений — в плагине `media-optimization`
(`config/plugins/media-optimization/`). Внутренние функции плагина
(`getImageFiles()`, `isWebpSupported()`, `convertToWebp()`,
`getWebpStats()`, `deleteAllWebp()`, `countImagesWithoutWebp()`,
`processImageWebp()`, `convertExistingImagesBatch()` и обработчики) не входят
в публичный API ядра. Ядро оставляет только `mediaImageSrc()`,
`mediaLazyAttrs()`, `mediaResponsiveWidths()` и `mediaSrcsetAttrs()` —
см. выше.

---

## 🕘 История изменений

Функциональность вынесена в плагин **История изменений** (`history`).
Ядро оставляет только хуки, через которые плагин получает события
(см. `PLUGINS.md`); формат файлов `data/history/` — в `DATA_STRUCTURE.md`.

---

## 🔍 SEO

### `findPageBySlugHistory(string $slug): ?array`

Ищет страницу по slug в `slug_history` других страниц.

**Живёт в `functions.php`.**

```php
$page = findPageBySlugHistory('about');  // находит страницу с актуальным slug 'o-kompanii', если в её истории есть 'about'
```

**Возвращает страницу в любом статусе** — проверка статуса на уровне вызывающего (`loadPage`).

---

### `applyPageDefaults(array $page): array`

Заполняет пропущенные поля страницы значениями по умолчанию. **Живёт в `functions.php`.**

---

### `isPageNoindex(array $page): bool`

Возвращает `true`, если страница не должна индексироваться: у неё включён
`meta.noindex` или она выбрана как «Страница 404» в настройках сайта
(`page_404_id`). Правило общее — ядро выводит `<meta name="robots">`,
плагины `seo-tools` и `search` исключают такие страницы из `sitemap.xml`
и индекса. **Живёт в `functions.php`.**

```php
if (isPageNoindex($page)) {
    // не индексируем
}
```

---

### `getBaseUrl(): string`

Возвращает `{protocol}://{host}` без слэша на конце. **Живёт в `functions.php`.**

```php
$baseUrl = getBaseUrl();  // 'https://alpincms.ru'
```

---

### `absoluteUrl(string $path = ''): string`

Собирает абсолютный URL из пути относительно корня. База — `OG_URL` из настроек
(если задан корректный `http(s)`-адрес, он же нормализует домен и схему), иначе
`getBaseUrl()`. Нужна для canonical, `og:url`, картинок OG и JSON-LD: поисковики
и соцсети принимают только абсолютные адреса. **Живёт в `functions.php`.**

```php
absoluteUrl();            // 'https://alpincms.ru/'
absoluteUrl('about');     // 'https://alpincms.ru/about'
absoluteUrl('/img/a.png'); // 'https://alpincms.ru/img/a.png'
```

---

### `buildOrganizationSchema(): array`

Схема `Organization` для JSON-LD из «Настроек сайта»: имя (без HTML), `url`,
`logo`, `telephone`, `email`, `address` (`PostalAddress`) и `sameAs` из соцсетей.
Пустые поля в схему не попадают. Возвращает массив — плагин может дополнить
его своими полями перед выводом. **Живёт в `functions.php`.**

### `buildWebSiteSchema(): array`

Схема `WebSite`: имя, `url`, `inLanguage: ru`. **Живёт в `functions.php`.**

### `renderJsonLd(array $data): string`

Выводит схему как `<script type="application/ld+json">`. `JSON_HEX_TAG`
превращает `<` и `>` в `\u003C` / `\u003E`, поэтому значение не может закрыть
script-блок раньше времени. На пустом массиве возвращает пустую строку.
**Живёт в `functions.php`.**

```php
echo renderJsonLd(buildWebSiteSchema());
```

Ядро выводит `Organization` и `WebSite` в `<head>` на всех страницах, кроме 404
и preview. `BreadcrumbList` отдельно не дублируется: `renderBreadcrumbs()` уже
отдаёт его микроразметкой.

---

### `syncCustomCssFile(): string`

Пишет поле `custom_css` из настроек в `css/custom.css` и возвращает URL
`css/custom.css?v=filemtime`. Файл перезаписывается, только если отсутствует
или отличается по содержимому. Возвращает `''`, когда CSS пуст или файл
записать нельзя, — тогда вызывающий выводит стили инлайном. Плагин со своей
страницей (как `search`) вызывает её сам. **Живёт в `functions.php`.**

```php
$customCssUrl = syncCustomCssFile();
if ($customCssUrl !== '') {
    echo '<link href="' . e($customCssUrl) . '" rel="stylesheet">';
}
```

---

## ⏰ Реестр фоновых задач

Ядро хранит список зарегистрированных задач и состояние их запуска
(`last_run`, заявка виртуального крона, пауза после ошибки). Оно не знает,
какой плагин какую задачу добавил и что эта задача делает.

Виртуальный и внешний планировщик делят состояние `config/data/cron_state.json`,
поэтому задача выполняется ровно один раз за `interval`, даже если включены оба.

### `register_cron_task(string $id, callable $callback, array $options = []): void`

**Регистрирует** задачу в общем реестре. `$options`:

- `interval` — минимальный интервал между запусками в секундах (`0` — только ручной запуск);
- `virtual` — участвовать ли в виртуальном кроне (запуск при входе админа);
- `enabled` — активна ли задача (по умолчанию `true`). Только включённые задачи показываются в разделе «Интеграция с планировщиком» Настроек сайта (секция плагина `scheduler`);
- `log` — писать `cron_run` при успешном запуске (по умолчанию `true`). Для частых задач, которые сами логируют результат, ставьте `false` — ошибки всё равно попадут в журнал;
- `label` — человекочитаемое название.

```php
register_cron_task('my-task', 'my_task_callback', [
    'interval' => 3600,
    'virtual'  => true,
    'enabled'  => true,
    'label'    => 'Моя задача',
]);
```

### `get_cron_tasks(): array`

**Возвращает** все зарегистрированные задачи (ключ — `id`).

### `run_cron_task(string $id): bool`

**Выполняет** задачу по `id`. Возвращает `false`, если задача не найдена или
вернула `false`/бросила исключение. Задача не должна сама вызывать
`set_cron_last_run()` и менять состояние крона.

### `get_cron_state(): array`

**Читает** состояние кронов из `config/data/cron_state.json`.

### `set_cron_last_run(string $id, int $timestamp): void`

**Сохраняет** время последнего запуска задачи, не затирая остальные поля
записи. Для ручных операций, которые должны сдвинуть расписание (например,
ручной бэкап); из задачи крона не вызывается.

### `get_cron_last_run(string $id): int`

**Возвращает** время последнего запуска задачи (`0` — не запускалась).

### Захват запуска

Эти функции используют `config/cron/run.php` и виртуальный крон; плагинам
вызывать их не нужно.

- `mark_cron_pending(string $id): string` — атомарно ставит заявку виртуального
  крона и возвращает одноразовый токен (`''` — запуск не нужен: интервал не
  подошёл, жива чужая заявка или действует пауза).
- `claim_cron_task_run(string $id, string $token = ''): bool` — атомарно
  захватывает запуск: по токену — пока заявка жива (`CRON_PENDING_TTL`, 900 с),
  без токена — когда подошёл интервал и нет живой заявки.
- `confirm_cron_task_run(string $id): void` — подтверждает успех и убирает
  служебные поля захвата.
- `release_cron_task_run(string $id): void` — при ошибке откатывает `last_run`
  и ставит паузу `CRON_RETRY_COOLDOWN` (300 с).

### Крон `config/cron/run.php`

URL: `/config/cron/run.php?task={id}&token=xxx[&run=yyy]`.

Единая точка входа для задач плагинов. Ядро проверяет `token` через
`getCronToken()`, валидирует `id` по regex, проверяет `enabled`, захватывает
запуск и вызывает `run_cron_task()`.

Ответы plain-text:

- `Status: OK` — задача выполнена (`cron_run` пишется, если у задачи не отключён `log`);
- `Status: Skipped` (`200`) — задача выключена, интервал не подошёл или запуск
  уже захвачен; в лог не пишется;
- `403` — неверный токен, `400` — невалидный `id`, `404` — неизвестная задача,
  `500` — задача вернула `false` (пишется `cron_run` с уровнем `ERROR`).

Виртуальный крон (`run_virtual_crons()` в `config/core/virtual_crons.php`)
проходит по включённым задачам с флагом `virtual`, ставит заявку и вызывает
`run.php` по HTTP с одноразовым `run`-токеном.

---

## ⏰ Cron-публикация

Логика публикации/архивации вынесена в плагин `publish` (задача `publish`).
Ядро вызывает её через общий эндпоинт `config/cron/run.php?task=publish&token=...`.
Расписание задаёт опция `interval` (60 секунд), флаг `virtual` включает запуск
при заходе админа в админку. Переходы статусов, сброс кеша и логирование
(`page_publish` / `page_archive`) — внутри плагина.

Поля страниц `publish_at` / `unpublish_at` и ручное управление статусами
остаются в ядре (редактор страницы, `handleSavePage()`).

---

### `getCronToken(): string`
**Возвращает общий токен** для всех крон-эндпоинтов в `config/cron/` (в т.ч. `run.php`).
Если в settings.json токена нет — генерирует bin2hex(random_bytes(16)) и сохраняет.

Если `settings.json` существует, но не читается как JSON (BOM, обрыв записи,
ручная правка), токен **не сохраняется** — иначе файл остался бы с одним
`cron_token`. Возвращается временный токен, администратор получает
предупреждение; настройки нужно восстановить из резервной копии.

```php
$token = getCronToken();
```
---

### `regenerateCronToken(): string`
**Принудительно генерирует новый токен** и сохраняет в settings.json.
**Внимание:** сломает все настроенные внешние крон-задачи.

Повреждённый `settings.json` не перезаписывается: функция возвращает новый
токен без записи, файл остаётся для восстановления.

```php
$newToken = regenerateCronToken();
```
**Вызывается** из раздела «Интеграция с планировщиком» в Настройках сайта (секция плагина `scheduler`). Новый токен генерируется в браузере (`crypto.getRandomValues`) и попадает в форму через hidden-поле; в `settings.json` он записывается только при сохранении.

---

## 📧 Почта

Почтовый агент — ядро (`config/core/mail.php`). Конфиг хранится отдельно от
`settings.json`: `config/data/mail_config.json`, пароль — только в
зашифрованном виде (`password_enc`, контекст `cms_mail_smtp`). Эндпоинт
`includes/mailer.php` принимает POST от модулей и вызывает `send_site_mail()`.

### `get_mail_config(bool $refresh = false): array`

Возвращает конфиг с подстановкой значений по умолчанию: `enabled`, `host`,
`port`, `encryption` (`tls` / `ssl` / `none`), `auth`, `username`,
`password_enc`, `from_email`, `from_name`, `to_email`, `timeout`,
`last_test_at`, `last_error`.

```php
$config = get_mail_config();
```

### `save_mail_config(array $config): bool`

Пишет `config/data/mail_config.json` через `safeFileWrite()`.

### `mail_agent_is_configured(?array $config = null): bool`

`true`, если агент включён, задан хост, порт и есть e-mail отправителя
(пустой `from_email` заменяется e-mail сайта при проверке).

```php
if (!mail_agent_is_configured()) {
    // формы, которым нужна только почта, на сайте не выводим
}
```

### `mail_dependent_modules(): array`

Список модулей, которым нужен почтовый агент, — читается из реестра
`config/data/modules.json`. Туда флаг `requires_mail` из `manifest.json`
модуля попадает при установке и обновлении: `form` — без почты скрывается
только форма, `module` — модуль не выводится целиком.

```php
$modules = mail_dependent_modules();
// ['contacts' => 'form', 'lead-form' => 'module', ...]

if (isset($modules[$id]) && !mail_agent_is_configured()) {
    // предупреждение в админке
}
```

Ядро использует её на вкладке «Модули» и в `handleGetModuleSettings()`.

**Фильтр `mail_dependent_modules`** — для расширений, которым нужно объявить
зависимость без установки модуля через каталог:

```php
add_filter('mail_dependent_modules', function (array $modules): array {
    $modules['my-form'] = 'module';
    return $modules;
});
```

### `send_site_mail(string $subject, string $htmlBody, string $replyToEmail = '', string $replyToName = '', ?array $config = null): array`

Отправляет письмо через SMTP. Пятый аргумент — конфиг для проверки или
тестового письма без сохранения.

```php
$result = send_site_mail('Заявка с сайта', '<p>Текст письма</p>', 'user@mail.ru', 'Имя');
if (!$result['success']) {
    // $result['error'] — причина для админки
}
```

**Возвращает** `['success' => bool, 'error' => string]`. Посетителю текст
ошибки не показывается: `includes/mailer.php` отдаёт общее сообщение,
детали остаются в админке и журнале (`mail_test`).

---

## 🔐 Безопасность

### `verifyAdminCredentials(string $login, string $password): bool`

**Проверка логина**/**пароля** (**с `hash_equals` и `password_verify`**).

```php
if (verifyAdminCredentials($login, $password)) { ... }
```

---

### `checkIpBlockStatus(string $userIp, array $bfData): bool`

**Проверка бана IP**.

---

### `handleSuccessfulLogin(string $userIp, array $bfData): void`

**Успешный вход** (**regenerate session**, **очистка attempts**).

---

### `handleFailedLogin(string $userIp, array $bfData): void`

**Неудачная попытка** (**инкремент счётчика**, **бан**).

---

### `getSecurityFormLockoutMinutes(string $userIp, array $bfData): int`

**Сколько минут осталось до конца паузы подтверждения**
**текущим паролем. 0** — **можно пробовать. Считает по**
`security_attempts` **и жёстким константам** `SECURITY_FORM_MAX_ATTEMPTS` /
`SECURITY_FORM_LOCKOUT_MINUTES`, **настройки брутфорса не использует.**

---

### `endAdminSession(): void`

**Полностью завершает сессию администратора: очищает** `$_SESSION`,
**удаляет cookie сессии и вызывает** `session_destroy()`. **Используется**
**при третьей ошибке пароля и по idle timeout.**

---

### `registerSecurityFormFailure(string $userIp, array $bfData): int`

**Учитывает неверный текущий пароль. Пишет только**
`security_attempts[$ip]`, **не трогая** `attempts`, **историю банов и**
`permanent`. **Возвращает номер попытки в серии; на**
`SECURITY_FORM_MAX_ATTEMPTS` **вызывающий код завершает сессию.**

---

### `checkAdminSessionTimeout(array $bfData): void`

**Idle timeout** — уничтожение сессии при неактивности. При каждом вызове
обновляет `$_SESSION['last_activity']`.

### `getAdminSessionTimeoutSeconds(array $bfData): int`

Время жизни сессии в секундах (`session_timeout * 60`, минимум 60).

### `getAdminSessionRemaining(array $bfData): int`

Остаток текущей сессии в секундах (`0` — истекла).

### `getAdminSessionWarnSeconds(array $bfData): int`

Порог предупреждения: `min(120, max(10, lifetime / 2))`.

### `renderSessionNotice(int $lifetime): string`

HTML скрытой sticky-полосы предупреждения. Данные для JS —
`data-lifetime`, `data-warn`, `data-ping-url`, `data-login-url`.

### `index.php?ajax=session_ping`

GET-эндпоинт таймера. Продлевает сессию и отдаёт JSON
`{ok, remaining, lifetime, warn}`; без авторизации — `401`.

### `index.php?ajax=translit`

POST-эндпоинт генератора slug. Принимает `text` и `csrf_token`, отдаёт
`{"transliterated":"..."}`. Обрабатывается ядром (`admin_ajax.php`,
`cms_transliterate()`) и не зависит от плагинов.

---

## 📁 Файловый менеджер

Проводник вынесен в плагин `filemanager` (`config/plugins/filemanager/`).
Его функции (`fmSafePath()`, `fmSafeAbsolute()`, `fmIsBlacklisted()`,
`fmIsAllowedExtension()`, `fmIsSensitiveFile()`) не входят в публичный API
ядра.

Плагины могут запретить доступ к своим служебным файлам через фильтр
`sensitive_files` (см. `PLUGINS.md`).

---

## 📝 Логирование

### `logAction(string $action, string $message, string $level = 'INFO', ?string $user = null): void`

**Запись в** `config/logs/admin.log` (**по умолчанию**; путь настраивается в плагине `logs`).

```php
logAction('page_save', 'Страница сохранена', 'INFO');
logAction('auth_failed', 'Неудачная попытка', 'WARNING');
```

**Уровни:** `INFO`, `WARNING`, `ERROR`, `CRITICAL`.

**Проверки:** `log_enabled = false` → не пишет; действие отключено в `log_actions` → не пишет (список действий — из реестра, см. `register_log_action()`); небезопасный `storage_path` → fallback на `CMS_LOGS_DIR` (`config/logs/`).

**Константа:** `CMS_LOGS_DIR` определена в `config.php`.

---

### `rotateLog(string $logDir): void`

**Ротация лога при превышении размера**.

---

### `getLogSettings(): array`

Настройки логирования из `settings.json` (`log_settings`). Список `log_actions`
собирается из реестра: **новые действия включены по умолчанию**, сохранённый
выбор пользователя приоритетнее.

---

### `register_log_action(string $action, string $label, string $group = 'Прочее', string $icon = 'activity'): void`

**Регистрирует** действие для системы логирования. Реестр — `config/core/log.php`.
Ядро регистрирует свои действия, плагины — свои (на верхнем уровне `plugin.php`).

```php
register_log_action('backup_create', 'Создание бэкапа', 'Бэкапы', 'database-backup');
```

---

### `get_log_actions(): array`

**Возвращает** плоский список зарегистрированных действий: `[action => label]`.

---

### `get_log_action_groups(): array`

**Возвращает** действия, сгруппированные для UI:
`[group => ['icon' => ..., 'actions' => [action => label]]]`.
Порядок групп — порядок регистрации.

---

### `ensureLogsDir(): void`

**Создаёт** папку логов и `.htaccess` (если папка внутри сайта) по пути из
настроек или `CMS_LOGS_DIR`. Вызывается на `admin_init`. Защита папки не зависит
от плагина `logs`.

---

## 🌐 Меню

### `isBurgerEnabled(): bool`

**Включён ли бургер**. Если ключа `burger_enabled` в настройках нет,
считается включённым: иначе меню на мобильных прячется, а открыть его нечем.
Выключение — осознанный выбор пользователя.

---

### `getBurgerBreakpoint(): string`

**Брейкпоинт бургера**: `sm`, `md`, `lg`, `xl`. Значение вне списка
(и пустое) заменяется на `md` — оно подставляется в классы Tailwind.

```php
$breakpoint = getBurgerBreakpoint();
// <nav class="hidden <?php echo e($breakpoint); ?>:flex">
```

Список допустимых значений — `getBurgerBreakpointOptions(): array`.

---

### `getPlainText(): string`

**Название сайта без HTML-тегов**.

---

## 🏷 Статусы страниц

### `getPageStatusBadge(array $page): array`

**Возвращает** метку, CSS-классы и иконку для бейджа статуса страницы.

```php
$badge = getPageStatusBadge($page);
// ['label' => 'Опубликована', 'class' => 'text-emerald-800 bg-emerald-50', 'icon' => 'icon-circle-check']
```

**Логика:**

| Условие | Label | Класс |
|---------|-------|-------|
| `draft` | Черновик | amber |
| `scheduled` | Запланирована | blue |
| `published` + `unpublish_at` в будущем | Снятие запланировано | orange |
| `published` (без `unpublish_at` или оно в прошлом) | Опубликована | emerald |
| `archived` | Снята с публикации | slate |

**Используется** в `pages.php` — и в десктопной таблице, и в мобильных карточках.

---

## ⬆️ Обновление ядра

Мастер обновления — плагин `updates`. Пока он заменяет файлы, в
`config/data/.updating` лежит lock-файл; фронт отвечает `503`, чтобы запрос
не выполнился на полуобновлённом коде. Админка и крон-эндпоинт при этом живы:
мастеру нужно продолжать работу, а пропущенная задача догонит по расписанию.

### `isCoreUpdateInProgress(): bool`

**Проверяет, идёт ли обновление ядра.** Функция — в `config/core/functions.php`;
вызывается в `index.php` (фронт) и `config/cron/run.php`.

```php
if (isCoreUpdateInProgress()) {
    // фронт уже отдал 503, крон ответил «Status: Skipped»
}
```

Lock старше 30 минут считается брошенным (процесс мог умереть) и не блокирует
сайт. Мастер снимает файл сам, в том числе при откате.

### Где мастер хранит состояние

| Что | Путь |
|---|---|
| Шаг, очередь файлов, список созданных и заменённых | `config/data/core_update.json` |
| Скачанный архив (до завершения) | `{папка копий}/alpin-cms-{version}.zip` |
| Резервная копия заменяемых файлов | `{папка копий}/safety-{from}-to-{to}-{дата}.zip` |
| Lock на время замены | `config/data/.updating` |

Папку копий админ выбирает в настройках плагина («Папка для резервных
копий»); по умолчанию `config/backups/update`. Путь относительный — от корня
сайта, допускается абсолютный. Папка создаётся сама; если она внутри сайта, в
неё пишется `.htaccess` с `Require all denied`.

Сколько копий хранить, задаёт настройка «Сколько копий хранить» (по умолчанию 2,
`0` — все). Чистка идёт при создании новой копии: удаляются только
`safety-*.zip` сверх лимита, свежая копия не удаляется.

`config/data/core_update.json` и папка копий — рабочие файлы плагина, в git не
входят (`/config/data/*.json`, `/config/backups/update/`).
Ядро их не читает: единственная точка соприкосновения — `isCoreUpdateInProgress()`.

### Что мастер не заменяет

`config/plugins/`, `config/backups/`, `config/logs/`, `cache/`, `images/`,
`data/` (страницы, меню, история, корзина, заявки), рабочие JSON в
`config/data/` и существующие `.htaccess`. Реестр модулей после замены
пересобирается `syncModulesData()`, а в `templates.json` дописываются только
новые `id` — правки и порядок пользователя сохраняются.

---

## 📞 Поддержка

- **Архитектура:** [ARCHITECTURE.md](ARCHITECTURE.md)
- **Модули:** [MODULES.md](MODULES.md)
- **Безопасность:** [SECURITY.md](SECURITY.md)
