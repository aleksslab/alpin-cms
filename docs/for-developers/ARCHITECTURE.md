# Архитектура AlPin CMS

## 📐 Общая схема

```
┌─────────────────────────────────────────────────────────────────┐
│                          HTTP-ЗАПРОС                            │
└────────────────────────────┬────────────────────────────────────┘
                             │
              ┌──────────────┴──────────────┐
              │                             │
       ┌──────▼──────┐              ┌───────▼────────┐
       │  ФРОНТЕНД   │              │    АДМИНКА     │
       │  index.php  │              │ config/index.php│
       └──────┬──────┘              └───────┬────────┘
              │                             │
              │                             │
       ┌──────▼──────┐              ┌───────▼────────┐
       │  Роутинг    │              │  Авторизация   │
       │  $slug      │              │  CSRF          │
       └──────┬──────┘              └───────┬────────┘
              │                             │
       ┌──────▼──────┐              ┌───────▼────────┐
       │  loadPage   │              │  Роутинг       │
       │  шаблон     │              │  по tab        │
       └──────┬──────┘              └───────┬────────┘
              │                             │
       ┌──────▼──────┐              ┌───────▼────────┐
       │  Кеш?       │              │  include       │
       │  HIT / MISS │              │  modules/*.php │
       └──────┬──────┘              └────────────────┘
              │
       ┌──────▼──────┐
       │  Рендер     │
       │  шаблона    │
       │  base.php   │
       └──────┬──────┘
              │
       ┌──────▼──────┐
       │  Хедер      │
       │  Меню       │
       │  Модули     │
       │  Футер      │
       └─────────────┘
```

---

## 📂 Структура папок

### Корень

```
/
├── index.php              # Фронтенд (роутинг + рендер)
├── sitemap.xml            # Генерируется автоматически
├── robots.txt             # Генерируется автоматически
├── .htaccess              # ЧПУ + защита
├── README.md
├── docs/                  # Документация
│
├── config/                # АДМИНКА (защищена .htaccess)
├── data/                  # Пользовательские данные (JSON)
│   └── overrides/         # Переопределения файлов ядра (не в git)
├── cache/                 # Кеш (HTML + объединённые ассеты)
├── modules/               # Публичные модули (выполняются на фронте)
├── templates/             # Шаблоны страниц, хедеров, футеров
├── css/, js/, fonts/, images/  # Статические ассеты
└── includes/              # PHP-вставки (политики, формы)
```

### `config/` (админка)

```
config/
├── index.php              # Точка входа, роутинг по tab
├── config.php             # Константы, сессии, DEBUG
├── login.php              # Форма логина
├── setup.php              # Мастер установки (пока нет credentials.json)
├── .htaccess              # RewriteEngine Off + Options -Indexes
│
├── cron/                  # Эндпоинты для планировщика (хостинг)
│   └── run.php            # Общий запуск задач из реестра (register_cron_task)
|
├── core/
│   ├── functions.php      # ЧТЕНИЕ данных + утилиты (подключает хуки и плагины)
│   ├── security.php       # Чистые помощники: e(), safeUrl(), CSRF, ID, ZIP Slip
│   ├── mail.php           # Почтовый агент: SMTP-конфиг и send_site_mail()
│   ├── hooks.php          # Система хуков (add_action, add_filter, add_route)
│   ├── cron.php           # Реестр фоновых задач (register_cron_task, состояние)
│   ├── log.php            # Реестр действий логирования (register_log_action, группы)
│   ├── overrides.php      # Переопределения: пути, каталог, diff, запись
│   ├── overrides_actions.php # POST-обработчики переопределений
│   ├── plugins.php        # Загрузчик плагинов (syncPluginsData, loadActivePlugins)
│   ├── modules.php        # Установка/обновление/удаление модулей, syncModulesData
│   ├── router.php         # Роутинг фронтенда (вынесен из index.php)
│   ├── virtual_crons.php  # Виртуальные кроны (задачи плагинов, публикация)
│   ├── admin_actions.php  # Обработка POST-запросов админки
│   ├── admin_ajax.php     # Обработка GET/AJAX-запросов админки
│   ├── admin_search.php   # Поиск по админке (страницы, настройки, действия, вкладки)
│   ├── admin_menu.php     # Формирование вкладок сайдбара (включая плагины)
│   ├── admin_auth.php     # Авторизация, brute-force
│   ├── admin_controller.php  # ЗАПИСЬ + логика
│   ├── markdown.php       # Markdown-рендерер для вкладки «Документация»
│   ├── docs.php           # Поиск README плагинов и файлов из docs/
│   ├── media_modal.php       # Медиа-модалка
│   └── icon_modal.php        # Модалка иконок
│
├── plugins/               # Плагины (системные расширения)
│
├── modules/               # Админские модули (вкладки)
│   ├── dashboard.php      # Обзорная вкладка (стартовая)
│   ├── config_vars.php
│   ├── config_vars/       # Секции настроек сайта
│   │   ├── contacts.php
│   │   ├── visual.php
│   │   ├── colors.php
│   │   ├── header.php
│   │   ├── footer.php
│   │   ├── seo.php
│   │   ├── og.php
│   │   ├── social.php
│   │   ├── assets.php
│   │   ├── media.php      
│   │   ├── cache.php
│   │   ├── custom.php
│   │   └── modals.php
│   ├── pages/
│   ├── menu/
│   ├── overrides.php      # Вкладка «Переопределения»
│   ├── plugins.php        # Управление плагинами
│   ├── modules.php
│   ├── security.php
│   ├── docs.php           # Вкладка «Документация»
│   └── module_upload.php
│
├── css/config.css         # Стили админки
├── js/                    # JS админки
├── logs/                  # Логи действий администратора (защищено .htaccess)
│
└── data/                  # Системные данные (защищено)
    ├── credentials.json   # Логин/хеш
    ├── .pepper            # Секрет для пароля
    ├── modules.json       # Список модулей
    ├── plugins.json       # Список плагинов и их статусов
    ├── templates.json     # Список шаблонов
    └── cron_state.json    # Время последних запусков фоновых задач
```

### Переопределения (`data/overrides/`)

Пользовательские копии файлов ядра повторяют путь:

```text
data/overrides/templates/full-width.php
data/overrides/templates/headers/default/header.php
data/overrides/templates/footers/default/footer.php
data/overrides/modules/hero.php
data/overrides/templates/404.php
```

`override_path()` при подключении сначала ищет файл в `data/overrides/`, затем
в ядре. Мастер обновления пропускает `data/overrides/`, список в админке
строится по фактическим файлам (включая созданные вручную).

Переопределяются только шаблоны страниц, хедеры, футеры, модули и страница 404.
`templates/base.php`, `templates/maintenance.php` и файлы `config/core/` не
переопределяются. Вкладка «Переопределения» — создание копии, ace-редактор,
удаление и построчное сравнение с ядром.

---

## 🔄 Поток запроса (фронтенд)

### 1. Запрос попадает в `index.php`

```php
require_once 'config/core/functions.php';
require_once 'config/config.php';

$requestUri = $_SERVER['REQUEST_URI'];
$slug = trim($requestUri, '/');
```

#### Режим технических работ

`index.php` сам режим не проверяет: в начале файла вызывается
`do_action('index_start')`, а плагин `maintenance` на этом хуке:

1. Снимает истёкший режим (`maintenance_until`), пишет `settings.json` через `safeFileWrite()` и сбрасывает кеш настроек.
2. Проверяет `?bypass={token}` и cookie `maintenance_bypass`.
3. Отдаёт 503 с `templates/maintenance.php` или пропускает запрос.

**Важно:** хук срабатывает **до** роутинга и **до** кеша. Иначе `loadPage` / кеш **сработают зря**.

**`config.php`** загружает:
- **DEBUG_SITE**/**DEBUG_ADMIN**.
- **Сессии** (`session_start`).
- **CSRF-токен**.
- **Динамические** константы (`SITE_NAME`, `SITE_PHONE`, ...).
- **`getBaseUrl()`** — хелпер для протокола + хоста.

### 2. Инициализация

```php
$isNewPage = false;
$isPreview = false;
$usedModules = [];
$template = null;
$page = null;
```

Переменные-флаги, которые определяют дальнейшую логику.

### 3. Проверка preview (приоритет)

```php
$previewToken = trim($_GET['preview'] ?? '');

// Предпросмотр включает только активный плагин preview (фильтр preview_enabled)
if (isPreviewEnabled() && $previewToken !== '' && preg_match('/^[a-f0-9]{32}$/i', $previewToken)) {
    // 1. Временный preview (из конструктора)
    $previewData = loadPreviewById($previewToken);

    // 2. Fallback: постоянный preview-токен страницы
    if (!$previewData) {
        $previewData = loadPageByPreviewToken($previewToken);
    }

    if ($previewData) {
        // 301, если slug в URL не совпадает с актуальным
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

        // Preview не индексируется
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
}
```

**Что делает:**
- Работает только при включённом плагине `preview` (`isPreviewEnabled()`): без него `?preview=` игнорируется.
- Ищет preview по токену: **сначала временный, потом постоянный**.
- Если нашли и slug в URL неактуален — **301** на правильный URL.
- Устанавливает `$isPreview = true` — это отключает кеш и включает жёлтую плашку.

### 3.4. Хук `site_before_route`

```php
do_action('site_before_route', $slug, $isPreview);
```

- Ядро не знает о конкретных перехватчиках: вызывает подписчиков и идёт
  дальше, если никто не завершил запрос.
- Срабатывает после preview, но до кастомных маршрутов и страниц.
- Обработчик не выводит ничего до решения, а забрав запрос — отправляет
  заголовки и вызывает `exit`.
- Первый по приоритету обработчик, сделавший `exit`, отменяет остальные.
- Так работает менеджер редиректов плагина `seo-tools`: ядро о таблице
  `config/data/redirects.json` и о самом плагине не знает.

### 3.5. Кастомные маршруты плагинов

```php
if (!$isPreview && $slug !== '' && dispatch_custom_route($slug)) {
    exit;
}
```

- `add_route('/my-page', callback)` регистрирует маршрут при загрузке плагина
  (`hooks.php`).
- Совпадение точное, по slug без ведущего `/`; параметров и wildcard нет.
- Проверка идёт **до** `loadPage()`, поэтому маршрут может занять путь, которого
  нет среди страниц.
- В preview не вызывается — `?preview=` продолжает открывать страницу.
- Callback сам завершает запрос (`exit`), роутер после него тоже делает `exit`.

### 4. Обычный роутинг

```php
if (!$isPreview) {
    $page = loadPage($slug);

    $isPublished = $page && ($page['status'] ?? '') === 'published';

    // loadPage('') идёт через loadPageById() и не проверяет unpublish_at —
    // для главной дату снятия с публикации проверяем здесь.
    if ($isPublished && $slug === '' && !empty($page['unpublish_at'])
        && (int)$page['unpublish_at'] <= time()) {
        $isPublished = false;
    }

    if ($isPublished) {
        $actualSlug = $page['slug'] ?? $page['id'] ?? '';

        // 301, если страница найдена по slug_history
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
```

`resolve_route()` возвращает `cacheAllowed`: `true` только для опубликованной
страницы. Заглушка главной (страницы нет, снята с публикации или наступил
`unpublish_at`) получает `false` — её кеш не читается и не пишется.

**Как работает `loadPage`:**
1. **Прямой путь:** `data/pages/{slug}.json` — если файл есть, читаем.
2. **Fallback:** `findPageBySlugHistory($slug)` — ищем по `slug_history` в других страницах.

**Редирект 301 срабатывает, если:**
- Страница найдена **по истории** (а не по прямому файлу), **и**
- Запрошенный slug **непустой**, **и**
- Запрошенный slug **не совпадает** с актуальным.

### 5. Страница не найдена

```php
if (!$isNewPage) {
    if ($slug !== '') {
        http_response_code(404);
        header('X-Robots-Tag: noindex, follow');

        // Гибрид: страница из настроек → templates/404.php → заглушка в index.php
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
        // Заглушка для главной, если home.json отсутствует
        $page = [
            'id'       => 'home',
            'title'    => 'Главная',
            'template' => 'full-width',
            'status'   => 'published',
            'zones'    => ['main' => ['rows' => []]]
        ];
        $isNewPage = true;
        $template = loadTemplate('full-width');
    }
}
```

**Логика:**
- **Несуществующий slug** (`/nonexistent`) → **404** с `X-Robots-Tag: noindex, follow`.
  Редиректа на главную нет: он подменял код ответа на 200, из-за чего поисковики
  склеивали с главной любой мусорный URL, а битые ссылки не были видны ни в логах,
  ни в панели вебмастера.
- **Источник разметки по приоритету:** страница, выбранная в «Настройки сайта →
  SEO → Страница 404» (рендерится обычным путём) → `templates/404.php` →
  минимальная заглушка в `index.php`.
- **Страница выбирается явно** и читается через `loadPageById()` без проверки
  статуса: администратор сам решает, что отдавать. `isPageNoindex()` исключает
  её из `sitemap.xml` и поискового индекса — плагины `seo-tools` и `search`
  спрашивают это правило у ядра.
- **404 не кешируется** (`cacheAllowed = false`): ключ кеша — произвольный slug
  запроса, иначе любой мусорный URL создавал бы файл в `cache/pages/`.
- **Главная (`/`), но `home.json` отсутствует** → отдаётся заглушка.
- **Главная снята с публикации** (`draft`/`archived` или наступил `unpublish_at`) →
  тоже заглушка, кеш страницы не используется.

### 6. Настройки для хедера и футера

```php
$settings = getSettingsData();
$site_name = $settings['name'] ?? SITE_NAME;
$siteNamePlain = getPlainText($site_name);
// ... и т. д.
```

### 7. Кеш страниц

```php
$cacheEnabled = $settings['cache_enabled'] ?? false;
$cacheTTL = $settings['cache_ttl'] ?? 86400;
$cacheFile = $cacheDir . ($slug ?: 'home') . '.html';

// CSRF-токен у каждого посетителя свой: в кеше лежит заглушка
$csrfPlaceholder = '__ALPIN_CSRF_TOKEN__';

// В preview-режиме кеш ОТКЛЮЧАЕМ; cacheAllowed = false — страница не опубликована
if ($cacheEnabled && !$isPreview && $cacheAllowed && file_exists($cacheFile)) {
    $cacheAge = time() - filemtime($cacheFile);
    if ($cacheTTL === 0 || $cacheAge < $cacheTTL) {
        if (DEBUG_SITE) header('X-Cache: HIT');
        $cachedHtml = file_get_contents($cacheFile);
        if ($cachedHtml !== false) {
            echo str_replace($csrfPlaceholder, $token, $cachedHtml);
            exit;
        }
    }
}

ob_start();  // начало буферизации
```

**Ключевое:**
- **Preview не читает кеш** (`!$isPreview`).
- **Preview не пишет в кеш** — то же условие в конце.
- **Неопубликованная страница не читает и не пишет кеш** (`$cacheAllowed`):
  снятая с публикации или удалённая главная не отдаётся из старого `home.html`.
- В preview `assets_combine` отключается — не создавать временные `cache/assets/{preview_id}.css`.
- **CSRF-токен в кеше не хранится:** вместо него заглушка `__ALPIN_CSRF_TOKEN__`,
  при выдаче она заменяется на токен текущей сессии. Иначе форма с закешированной
  страницы не проходила бы проверку у других посетителей.

### 8. Мета-данные, canonical и JSON-LD

```php
$pageTitle = !empty(SITE_META_TITLE) ? SITE_META_TITLE : ($page['title'] ?? 'Название компании');

// Абсолютный адрес страницы. База — OG_URL (нормализует домен и схему),
// иначе реальный хост запроса.
$currentUrl   = absoluteUrl((string)($page['slug'] ?? $slug));
$canonicalUrl = ($is404 || $isPreview) ? '' : $currentUrl;
$ogUrl        = $is404 ? absoluteUrl() : $currentUrl;
```

**Данные страницы** имеют **приоритет** ниже глобальных настроек — если в настройках SEO указано, оно перекрывает.

**В `<head>` выводится:**
- `rel="canonical"` — адрес конкретной страницы; у 404 и preview не выводится;
- `og:url` — тот же постраничный адрес (раньше сюда всегда попадал корень сайта);
- `og:site_name` (имя без HTML), `og:locale` = `ru_RU`;
- `og:image` / `twitter:image` — абсолютные адреса;
- JSON-LD `Organization` и `WebSite` — на всех страницах, кроме 404 и preview;
- `meta robots` — `noindex, follow` у 404 и noindex-страниц,
  `noindex, nofollow` у preview.

`BreadcrumbList` в JSON-LD не дублируется: `renderBreadcrumbs()` уже размечен
микроразметкой Schema.org со всеми `position`.

### 9. Рендер

```php
$templateFile = APP_ROOT . '/templates/' . ($template['id'] ?? 'full-width') . '.php';
if (file_exists($templateFile)) {
    include $templateFile;
}
```

**`base.php`** включает:
- **Хедер** (`templates/headers/{variant}/header.php`).
- **Зоны шаблона** (`$template['zones']`).
- **Ряды/колонки/модули** (`include modules/{type}.php`).
- **Футер** (`templates/footers/{variant}/footer.php`).

**Валидация перед `include`:**
- Тип модуля из `rows_json` проходит `isValidId()`; иначе файл не подключается,
  а в HTML выводится комментарий через `e()`.
- `header_variant` / `footer_variant` подключаются, только если это валидный ID
  существующего каталога `templates/headers|footers`. Иначе берётся `default`,
  а если нет и его — `includes/header.php` / `includes/footer.php`.

**Анимация появления секций:**
- `base.php` добавляет ряд `<section>` в зонах `main`, `sidebar-left`,
  `sidebar-right` классы `js-reveal js-reveal--{режим}`, если в настройках
  `scroll_animations` не `off`. Режимы: `fade` (по умолчанию), `slide`, `zoom`,
  `flip`, `wipe`, `blur`. Старые значения `true`/`false` читаются как
  `fade`/`off`.
- `js/script.js` раскрывает секции классом `is-visible` через
  `IntersectionObserver`, по одному разу на элемент. При
  `prefers-reduced-motion: reduce` и без `IntersectionObserver` — сразу.
- Эффекты — `css/style.css`: до попадания в кадр анимация стоит на паузе
  (`animation-play-state: paused` + `fill-mode: backwards`), поэтому `from`-кадр
  задаёт скрытое состояние. Конечный кадр не задаётся — анимация идёт к
  собственным стилям секции, и utility-классы (`opacity-80`, `rotate-1`) не
  затираются. «Шторка» держит скрытое состояние только в `opacity`, потому что
  `clip-path` с нулевой видимой областью не попадает в `IntersectionObserver`,
  а сам `clip-path` запускается отдельной анимацией после `is-visible`.
- Без JS работает `<noscript>`-override в `index.php` (`animation: none`), в
  `@media print` скрытое состояние снимается тоже.
- Класс попадает в HTML-кеш: переключение настройки очищает кеш страниц.

### 10. Сохранение в кеш

```php
$html = ob_get_clean();

if ($cacheEnabled && !$isPreview && $cacheAllowed) {
    // В кеш — заглушка вместо CSRF-токена (подмена при выдаче, см. п. 7)
    $cacheHtml = str_replace($token, $csrfPlaceholder, $html);

    // Временный файл + rename(): читатель не увидит недописанный HTML
    $tmpCache = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmpCache, $cacheHtml, LOCK_EX) !== false) {
        @rename($tmpCache, $cacheFile);
    }
} elseif ($cacheEnabled && !$isPreview && file_exists($cacheFile)) {
    // Страница снята с публикации или удалена — старый кеш удаляем
    @unlink($cacheFile);
}

echo $html;
```

**Preview не сохраняется** в кеш — каждый раз генерируется заново.
**Неопубликованная страница** тоже не пишется в кеш, а её старый файл удаляется.

**Сброс кеша:** сохранение страницы чистит только её кеш
(`clearPageCacheById()`), сохранение настроек и любая работа с меню — весь
(`clearPageCache()`): меню рендерится в кешируемый HTML шапки на всех страницах.

### Схема (кратко)

```
HTTP-запрос
    │
    ├─→ ?preview=xxx?
    │       ├─ Да → loadPreviewById / loadPageByPreviewToken
    │       │       ├─ Найдено → 301 при несовпадении slug → рендер
    │       │       └─ Не найдено → обычный роутинг
    │       │
    │       └─ Нет → обычный роутинг
    │               │
    │               ├─ site_before_route(slug, isPreview) → перехват плагином (например, редирект) → 301/302
    │               ├─ dispatch_custom_route(slug) → маршрут плагина
    │               └─ loadPage(slug)
    │                       ├─ Прямой файл → рендер
    │                       ├─ slug_history → 301 → рендер
    │                       └─ Не найдено → 404 (страница CMS → templates/404.php → заглушка)
    │
    ├─→ Кеш (только если !$isPreview)
    │       ├─ HIT → readfile + exit
    │       └─ MISS → ob_start()
    │
    ├─→ Мета + OG + Twitter
    │
    ├─→ Рендер (base.php → хедер → модули → футер)
    │
    └─→ Сохранение в кеш (только если !$isPreview) → echo
```

---

## 🔄 Поток запроса (админка)

### 1. `config/index.php`

```php
require_once 'config.php';
require_once 'core/functions.php';
require_once 'core/admin_auth.php';
```

### 2. Авторизация

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    // Проверка brute-force → verifyAdminCredentials → handleSuccessfulLogin
}
```

### 3. CSRF-защита (для POST)

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        header('HTTP/1.1 403 Forbidden');
        exit('CSRF-токен невалиден');
    }
}
```

### 4. Idle Timeout

Сервер: `checkAdminSessionTimeout($bfData)` в `config/index.php` — при
превышении `session_timeout` сессия уничтожается, редирект на
`index.php?msg=timeout`.

Клиент: `renderSessionNotice()` + `initSessionTimer()` в `config/js/main.js`
показывают sticky-полосу за `min(120, max(10, lifetime / 2))` секунд до конца,
продлевают сессию от активности и на нуле проверяют её через
`index.php?ajax=session_ping` (если жива — синхронизируют таймер).

### 5. Виртуальные кроны

При заходе админа в админку асинхронно дёргаются виртуальные задачи.

**Задачи плагинов.** Ядро проходит по реестру `get_cron_tasks()` и для
включённых задач с флагом `virtual` и подошедшим интервалом атомарно ставит
заявку и запрашивает общий эндпоинт с одноразовым токеном. Ядро не знает, что
делает задача.

```php
foreach (get_cron_tasks() as $id => $task) {
    if (empty($task['virtual']) || empty($task['enabled'])) continue;
    $runToken = mark_cron_pending($id); // pending + pending_token под flock
    if ($runToken === '') continue;
    // GET /config/cron/run.php?task={id}&token={getCronToken()}&run={$runToken}
}
```

**Крон публикации** — задача `publish` из плагина `publish` (без отдельной настройки, не чаще 1 раза в минуту). Ничем не отличается от прочих задач реестра: помечена `virtual`, поэтому её запускает `run_virtual_cron_tasks()`.

**Особенности:**
- Запросы асинхронные (`@file_get_contents` с таймаутом 1 секунда) — страница админки открывается мгновенно.
- Для бэкапа — интервал из настроек (по умолчанию 24 часа).
- Для публикации — фиксированные 60 секунд (опция `interval` задачи `publish`).
- `last_run` пишет эндпоинт при захвате запуска, а не виртуальный крон: повторные вкладки и внешний планировщик получают `Status: Skipped`, дублей нет. Если задача вернула `false`, `last_run` откатывается и ставится пауза 5 минут.

---

### 6. Роутинг по `$_GET['tab']`

```php
if (isset($_GET['ajax']) && $_GET['ajax'] === 'module_settings') {
    handleGetModuleSettings();
    exit;
}
// ... другие AJAX

if (isset($_POST['save_settings'])) {
    $res = handleSaveSettings();
}
// ...
```

### 7. Включение модуля

```php
$adminModuleFile = __DIR__ . '/modules/' . $currentTab . '.php';
if (file_exists($adminModuleFile)) {
    include $adminModuleFile;
}
```

Стартовая вкладка — `dashboard` (`config/modules/dashboard.php`). Если `tab`
не передан или неизвестен, `config/index.php` подставляет `dashboard`.
Вкладка показывает страницы по статусам, новые заявки, размер кеша и его
сброс, плановые задачи, последние записи журнала и систему. Плагины добавляют
свои виджеты фильтром `dashboard_widgets`.

Ядро даёт реестр виджетов, сетку, оболочку карточки и раскладку
(`config/core/dashboard.php`). Плагин передаёт фильтру метаданные и колбэк или
файл с телом карточки. Состав и порядок виджетов хранятся в
`config/data/dashboard.json` (только `id`); файла нет — берётся набор по
умолчанию: сводные карточки, виджеты плагинов с `default => true`, затем блоки
ядра. Выключенный плагин не регистрирует виджеты, но его `id` остаются в файле
и возвращаются на место после включения.

### 8. Вкладка «Документация»

Ядровая вкладка `docs` (`config/modules/docs.php`) показывает README установленных плагинов (включая выключенные) и файлы из `docs/for-users` и `docs/for-developers`. Навигация — обычные ссылки `index.php?tab=docs&doc={источник}:{id}`, JavaScript не нужен; ссылку «Справка» на README плагина ставит таблица в «Плагинах».

| Файл | Назначение |
|------|-----------|
| `core/docs.php` | `docs_catalog()`, `docs_resolve()`, `docs_plugin_readme_path()` — поиск и чтение документов |
| `core/markdown.php` | `markdown_render()` — Markdown в HTML плюс оглавление |

- Пути проверяются `realpath()` внутри `PLUGINS_DIR` и `docs/`, размер файла ограничен `DOCS_MAX_BYTES` (300 КБ).
- Сначала экранирование, потом разметка: сырой HTML из файла не проходит, ссылки — только `http`, `https`, `mailto` и относительные.
- Плагин без `README.md` виден в списке, но без ссылки; картинки не поддерживаются, так как файлы плагина закрыты `.htaccess`.

### 9. Поиск по админке (Ctrl+K)

Кнопка в шапке и `Ctrl+K` (`Cmd+K` на Mac) открывают палитру. Запрос уходит на
`index.php?ajax=admin_search&q=...` — только чтение, после проверки авторизации.

| Файл | Назначение |
|------|-----------|
| `core/admin_search.php` | `admin_search_items()`, `handle_admin_search()` — сбор, оценка и выдача |
| `core/admin_ajax.php` | маршрут `ajax=admin_search` |
| `js/main.js` | `initAdminSearch()` — открытие, debounce, клавиатура, подсветка, недавние |
| `config/index.php` | кнопка в шапке и разметка модалки |
| `modules/config_vars.php` | обёртки `id="section-{id}"` для якорей настроек |
| `js/config_vars.js` | `openSectionFromHash()` — раскрытие секции по `#section-...` |

- Ищутся страницы (`data/pages/*.json`) по заголовку, slug, ID и тексту блоков;
  секции настроек (`settings.json`, `get_plugin_sections()`) — по названию, ID
  и ключевым словам; быстрые действия и вкладки `get_admin_tabs()`.
- Текст страницы собирается рекурсивно из `rows`, технические ключи (`class`,
  `src`, `style`, `icon`, `url` и подобные) пропускаются, HTML срезается,
  объём ограничен 20 000 символов. Совпадение в тексте даёт сниппет.
- Точное совпадение выше начала строки, начало — выше вхождения; при равном
  балле порядок: страницы, настройки, действия, вкладки, затем по алфавиту.
  Лимит — 15.
- Скрытые секции настроек (`config_sections_hidden`) в выдачу не попадают.
  Ссылка на секцию — `?tab=config_vars#section-{id}`, `config_vars.js`
  раскрывает аккордеон и прокручивает к нему.
- Действия только ведут на страницы (`pages&action=create`, `menu&action=create`,
  открытие сайта) и ничего не выполняют: AJAX остаётся read-only.
- Недавние элементы (до 6) хранятся в `localStorage` под ключом
  `alpin_admin_search_recent` и показываются при пустом поле.
- Запрос обрезается до 100 символов, ответ — JSON с `JSON_UNESCAPED_UNICODE`.
- Расширение: фильтры `admin_search_items` (все элементы) и
  `admin_search_actions` (быстрые действия).

---

## 📊 Поток данных

### Чтение

```
data/settings.json  ────┐
data/pages/*.json  ─────┼──► functions.php ──► index.php ──► шаблон
data/menus/*.json  ─────┤    (getData,          (роутинг,    (base.php)
config/data/modules.json│    loadPage,          рендер)
                       │    getMenuItems)
```

**Кеш в памяти** (`$GLOBALS['DATA_CACHE']`) **на время запроса**.

### Запись

```
POST-форма ──► config/index.php ──► admin_controller.php ──► safeFileWrite ──► data/*.json
                       │
                       └──► logAction ──► config/logs/admin.log
```

---

## 🧩 Ядро

### `security.php` — чистые помощники

| Функция | Что делает |
|---------|-----------|
| `e()` | HTML-escape |
| `escapeJsString()` | JS-escape |
| `safeUrl()` | Whitelist схем URL |
| `validateHtml()` | Проверка HTML на опасные теги |
| `sanitizeHtml()` | Очистка HTML (whitelist) |
| `validateSvgContent()` | Проверка SVG перед сохранением (script, on*, внешние href) |
| `safeFileWrite()` | Атомарная запись: temp + rename (append — flock) |
| `detectZipSlip()` | Защита от ZIP Slip |
| `verifyCsrfToken()` | Сравнение CSRF-токена (`hash_equals`) |
| `isValidId()` | Валидация ID (`[a-z0-9\-_]+`, регистр не важен) |

**Правило:** файл **не стартует сессию**, **не ставит заголовки и**
**ничего не пишет**. **Bootstrap** — **в** `config.php`, **авторизация** — **в**
`admin_auth.php`, **журнал** — **в** `log.php`.

### `modules.php` — установка модулей

| Функция | Что делает |
|---------|-----------|
| `saveModulesData()` | Запись `config/data/modules.json` |
| `unpackModule()` | Распаковка из `config/modules/archives/{id}.zip` |
| `unpackModuleArchive()` | Распаковка ZIP с резервной копией старого кода |
| `removeModuleFiles()` | Удалить только код |
| `purgeModule()` | Удалить код, архив, превью и запись |
| `reinstallModule()` | Распаковать архив заново, сохранив старый код до успеха |
| `downloadModuleZip()` | Скачать архив (http(s), 10 МБ) |
| `validateModuleArchive()` | Проверка манифеста, ID и версии |
| `installModuleFromZip()` | Установка/обновление из ZIP (`$unpack` — сразу код или только архив) |
| `syncModulesData()` | Синхронизация реестра с архивами |
| `_moduleStashCode()` / `_moduleRestoreCode()` | Убрать код в `config/modules/_backup/` и вернуть при ошибке |
| `_moduleCleanupRuntime()` | Удалить остатки прерванных распаковок старше часа |

**Почему в `functions.php`:** функция `render_module()` на фронте
**может распаковать модуль при первом использовании**, **а**
`admin_controller.php` **на фронте не подключается**. **Поэтому**
`unpackModule()` **и её зависимости живут в** `config/core/modules.php`
**и доступны всегда**.

**`logAction()`**, `createMinFilesForModule()` **и** `clearPageCache()` **—**
**админские**: **в** `modules.php` **они вызываются только через**
`function_exists()`.

### `functions.php` — чтение + утилиты

| Функция | Что делает |
|---------|-----------|
| `getData()` | Чтение JSON с кешем |
| `getSettingsData()` | Настройки сайта |
| `loadPage()` | Загрузка опубликованной страницы (проверяет `status` + `unpublish_at`) |
| `loadPageById()` | Загрузка страницы по ID (без проверки статуса, для админки) |
| `loadTemplate()` | Загрузка шаблона |
| `getPagesList()`, `getPagesListPaginated()` | Список страниц |
| `getMenuItems()`, `loadMenu()` | Меню |
| `renderMainMenu()`, `renderMobileMenu()` | Рендер меню |
| `render_module()` | Рендер модуля |
| `getModuleAssets()`, `getCombinedAssets()` | Ассеты |
| `loadPreviewById()` | Чтение временного preview |
| `loadPageByPreviewToken()` | Поиск страницы по постоянному токену |
| `isPreviewEnabled()` | Доступен ли предпросмотр (фильтр `preview_enabled`) |
| `syncTemplatesData()` | Дописывает новые раскладки ядра в `templates.json`, правки пользователя сохраняет |
| `isCoreUpdateInProgress()` | Идёт ли обновление ядра (lock `config/data/.updating`, 30 минут) |
| `findPageBySlugHistory()` | Поиск страницы по slug_history |
| `applyPageDefaults()` | Дефолты для страницы |
| `getBaseUrl()` | Протокол + хост сайта |
| `mediaLazyAttrs()` | `loading="lazy" decoding="async"` (или пусто) |
| `mediaImageSrc()` | Подмена `src` на `.webp`, если файл есть |

### `admin_auth.php` — авторизация

| Функция | Что делает |
|---------|-----------|
| `getLoginAttemptsData()` | Чтение login_attempts.json |
| `checkIpBlockStatus()` | Проверка бана IP |
| `verifyAdminCredentials()` | Проверка логина/пароля |
| `handleSuccessfulLogin()` | Успешный вход |
| `handleFailedLogin()` | Неудачная попытка |
| `getAdminSessionTimeoutSeconds()` | Время жизни сессии в секундах |
| `getAdminSessionRemaining()` | Остаток текущей сессии |
| `getAdminSessionWarnSeconds()` | Порог предупреждения |
| `checkAdminSessionTimeout()` | Idle timeout |

### `admin_controller.php` — запись + логика

| Функция | Что делает |
|---------|-----------|
| `saveData()` | Запись JSON |
| `savePageData()` | Запись страницы |
| `saveMenu()` | Запись меню |
| `handleSaveSettings()` | Сохранение настроек |
| `handleSavePage()` | Сохранение страницы |
| `handleDeletePage()` | Удаление страницы |
| `deleteEntityPermanently()` | Окончательное удаление без корзины |
| `isTrashEnabled()` | Доступна ли корзина (фильтр `trash_enabled`) |
| `getDeleteConfirmMessage()` | Текст подтверждения удаления |
| `handleClonePage()` | Клонирование |
| `handleSetHomePage()` | Назначение главной |
| `handleSaveMenu()`, `handleDeleteMenu()` | Меню |
| `handleModuleAction()` | Модули: upload / delete / purge |
| `handleSaveSecurity()` | Настройки безопасности |
| `getCronToken()` | Общий токен для кронов (из `settings.json`) |
| `regenerateCronToken()` | Принудительная перегенерация токена |
| `getPageStatusBadge()` | Метка/класс/иконка бейджа статуса |
| `isPageSchedulingEnabled()` | Доступно ли планирование (фильтр `page_scheduling_enabled`) |
| `clearPageCache()` | Очистка всего кеша |
| `clearPageCacheById()` | Очистка кеша одной страницы |
| `logAction()` | Логирование |

Конвертация WebP, статистика и массовая переработка изображений — в плагине
`media-optimization`; режим техработ — в плагине `maintenance`. В ядре
остаются только `mediaImageSrc()` и `mediaLazyAttrs()`; внутренние функции
плагинов не входят в публичный API.

### Проводник (плагин `filemanager`)

Файловый менеджер вынесен из ядра. Серверная логика, AJAX-диспетчер,
разметка вкладки и ассеты — в `config/plugins/filemanager/`. Вкладка
регистрируется через `admin_tab` в `plugin.json`; в ядре остаются только
загрузчик плагинов и хуки.

Генерация slug — в ядре: `ajax=translit` (`admin_ajax.php`,
`cms_transliterate()`) не зависит от плагинов.

### Мастер обновления ядра

Обновление ядра — плагин `updates`: скачивание архива тега, проверка
zip-slip, бэкап заменяемых файлов, замена пакетами с откатом. Ядро о плагине
не знает и предоставляет только общий lock: `isCoreUpdateInProgress()`
(`config/data/.updating`). Пока lock есть, `index.php` отдаёт `503`,
`config/cron/run.php` — «Status: Skipped»; админка не блокируется, иначе
мастер не смог бы продолжить. Lock старше 30 минут игнорируется.

---

## 🗂 Модули

### Типы

1. **Публичные** (`modules/*.php`) — выполняются на фронте.
2. **Админские** (`config/modules/{id}/module.php`) — форма настроек.

### Структура ZIP-модуля

```
module.zip
├── manifest.json       # Метаданные
├── preview.png         # Превью (опционально)
├── admin/
│   ├── module.php      # Форма настроек
│   ├── style.css       # Стили формы
│   └── script.js       # JS формы
└── site/
    ├── module.php      # Рендер на фронте
    ├── style.css       # Стили
    └── script.js       # JS
```

### После распаковки

```
config/modules/{id}/module.php    # Админский
modules/{id}.php                  # Публичный
css/{id}.css, css/{id}.min.css    # Стили
js/{id}.js, js/{id}.min.js        # JS
config/modules/previews/{id}.png  # Превью
```

---

## 📦 Кеш

### Страницы

`cache/pages/{slug}.html`:
- **Рендер страницы** (**HTML**).
- **При включённом** `cache_enabled`.
- **Только для опубликованных страниц**: при снятии с публикации
  старый файл удаляется, заглушка главной не кешируется.
- **Очистка при сохранении**/**удалении**/**клонировании страницы**.

### Ассеты (объединённые)

`cache/assets/{pageId}.css` **и** `.js`:
- **Склейка всех CSS**/**JS модулей страницы**.
- **При** `assets_combine = true`.
- **Очистка при обновлении модуля**/**настроек**.

### Пользовательский CSS

`css/custom.css` — поле «Пользовательский CSS» из «Настроек сайта»:

- **Пишется при сохранении настроек** (`handleSaveSettings()`) через
  `safeFileWrite()`; пустое значение удаляет файл, чтобы на сайте не остались
  стили, которых в настройках уже нет.
- **`syncCustomCssFile()`** — страховка на рендере: если файла нет (обновление
  со старой версии, файл удалили) или он разошёлся с настройками, функция
  перезаписывает его и возвращает `css/custom.css?v=filemtime`.
- **Инлайн — запасной вариант.** `syncCustomCssFile()` вернула `''` (CSS пуст
  или файл записать нельзя) — CSS выводится в `<style>`, как раньше.
- **Зачем.** Инлайновый `<style>` не кешируется браузером и едет в каждом HTML.
  Отдельный файл отдаётся статикой с `?v=filemtime` и `Cache-Control: immutable`.
- **Тот же файл на `/search`**: страница плагина `search` формирует свой `<head>`,
  поэтому ссылку выводит сама.
- **В git не попадает** — правило `/css/*.css`.

### Tailwind

`js/tailwind.js` — браузерная сборка Tailwind **v3.4.17** (Play CDN), лежит в
репозитории и подключается локально в трёх местах: `index.php`, `config/index.php`
и страница `/search` плагина `search`. Внешних `cdn.tailwindcss.com` в коде нет.

- **Почему не скомпилированный CSS.** Конструктор даёт свободный ввод классов:
  `row-class-input` (`config/modules/pages/row.php`), классы колонок и
  `settings.class` модулей. Статическая сборка молча теряла бы классы, которых
  не было в разметке на момент сборки, — пользователь видел бы класс в HTML
  без стиля и без ошибки.
- **Одна версия на фронт и админку.** До 2.4.2 админка тянула собственную
  копию **v4.3.2** (`config/js/tailwindcss.js`), где `!important` пишется
  суффиксом (`hidden!`), поэтому 260 классов вида `!hidden` в админке не
  применялись. Копия удалена, админка работает на v3.
- **`!important` пишется префиксом после вариантов** — `lg:!grid-cols-3`,
  `sm:!grid-cols-2`. 18 мест в админке и плагинах были записаны в v4-стиле
  (`lg:grid-cols-3!`) и на v3 молча не применялись: сетки оставались в одну
  колонку. При добавлении разметки использовать только префиксную запись.
- **Кеш.** Отдаётся как статика с `?v=filemtime` и `Cache-Control: immutable`.
- **Консоль.** Скрипт печатает своё предупреждение «should not be used in
  production» — это текст внутри самой сборки, на работу не влияет.
- **Если понадобится скорость.** Возможный следующий шаг — скомпилировать CSS
  для штатной разметки и подключать JIT только на страницах, где в
  `settings.class` встретился класс вне манифеста сборки.

### Изображения (WebP)

`images/**/*.webp`:
- **Генерируются рядом с оригиналами** (jpg/jpeg/png).
- **При** `media_webp_enabled = true` — на загрузке (медиа-модалка, проводник).
- **Вручную** — кнопка «Конвертировать существующие».
- **Не кешируются** — отдаются **напрямую** с диска.
- **Не очищаются** — не привязаны к кешу страниц.

---

## 🔐 Безопасность

**См.** [SECURITY.md](SECURITY.md).

---

## 📞 Поддержка

- **Документация:** [docs/](../)
- **API:** [API.md](API.md)
- **Модули:** [MODULES.md](MODULES.md)