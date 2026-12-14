# AlPin CMS

**Flat-File CMS на PHP 7.4+** — система управления контентом без базы данных.  
Все данные хранятся в JSON-файлах. Модульная архитектура, визуальный конструктор страниц, встроенное кеширование и минификация.

---

## ✨ Возможности

### Контент
- 📄 **Страницы** — неограниченное количество, ЧПУ, 4 статуса (черновик / по расписанию / опубликована / снята с публикации)
- 🗑 **Корзина** — мягкое удаление страниц и меню с возможностью восстановления
- ⏰ **Планирование публикации** — отложенная публикация и автоснятие по датам (через крон)
- 👁 **Предпросмотр** — несохранённые изменения, черновики, постоянные ссылки для согласования
- ↩️ **История изменений** — снапшоты при сохранении, откат на любую версию, дедупликация, лимит версий
- 🧩 **24 модуля** — hero, hero-landing, text, text-media, cards, 
  icons-list, stats, timeline, faq, contacts, lead-form, quiz, 
  calculator, pricing, testimonials, portfolio, carousel, 
  slider-advanced, before-after, brands-marquee, countdown, 
  map-advanced, social-icons, site-menu
- 🏗 **Визуальный конструктор** — ряды, колонки (11 вариантов ширины), модули
- 📋 **Меню** — иерархические, dropdown, назначение главного
- 📱 **Адаптивные хедеры/футеры** — по 4 варианта, легко добавлять свои

### Дизайн
- 🎨 **Две палитры (светлая / тёмная)** — color-picker + text input, независимые настройки для каждой
- 🌓 **Тёмная тема** сайта
- 🌓 **Тёмная тема** админки
- 🎯 **Кастомные CSS/JS** — для тонкой настройки
- 🖼 **Медиа-менеджер** — загрузка, drag-n-drop, превью

### Оптимизация
- ⚡ **Кеширование страниц** — HTML в `/cache/pages/`, TTL настраивается
- 🗜 **Минификация CSS/JS** — `.min.css`/`.min.js` с исключениями по модулям
- 📦 **Объединение ассетов** — все CSS/JS страницы в один файл
- 🚀 **Умная очистка кеша** — при сохранении страницы, обновлении модуля, изменении настроек
- 🖼 **WebP-конвертация** — автогенерация `.webp` при загрузке, подмена на фронте (GD/Imagick)
- 💤 **Lazy loading** — `loading="lazy"` для контентных изображений (кроме hero и хедера)

### Безопасность
- 🔒 **CSRF-защита** для всех POST-запросов
- 🛡 **XSS-защита** — `e()`, `escapeJsString()`, `sanitizeHtml()`
- 🚫 **ZIP Slip** — `detectZipSlip()`
- 🚫 **Path Traversal** — `fmSafePath()`, `fmSafeAbsolute()`
- 🚫 **LFI/RCE** — валидация ID модулей
- 🧱 **Anti-Brute Force** — ограничение попыток, временный/вечный бан по IP
- 🔐 **Сессии** — `SameSite=Lax`, `use_strict_mode`, `httponly`
- 📜 **Логирование** — все действия админа с ротацией
- 💾 **Резервное копирование** — с шифрованием AES-256, авто-бэкапы
- 🗝 **Файловый менеджер** — доступ к файлам через админку с whitelist/blacklist

### Дополнительно
- 🧩 **17 плагинов** — резервное копирование, логи, техработы, обновления,
  предпросмотр, cookie-баннер и cookie-согласие, файловый менеджер, планировщик,
  публикация, SEO, история, корзина, тёмная тема, медиа (WebP), обратный звонок,
  поиск по сайту. Управление в админке, установка через манифест и каталог.
- 🌐 **SEO** — meta, OG, Twitter Card
- 🔍 **Sitemap и robots** — автогенерация по расписанию
- 🔗 **301-редиректы** при смене slug — автоматически
- 🔗 **Соцсети** — 13 сетей, легко расширяется
- 📝 **Логи** — фильтры, поиск, ротация
- 🚧 **Технические работы** — заглушка 503, автоснятие по дате, bypass-ссылка, таймер
- 🧪 **Совместимость** — PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4

---

## 🚀 Быстрый старт

### Требования

- **PHP** 7.4+ (рекомендуется 8.1+)
- **Apache** с `mod_rewrite` и `mod_headers`
- **Права на запись** для `data/`, `config/data/`, `cache/`
- 50+ МБ дискового пространства

### Установка

1. **Скачай** и распакуй архив в корень сайта.
2. **Настрой** права:
   ```
   chmod 755 data/ config/data/ cache/
   ```
3. **Открой** `https://твой-сайт/config/index.php`.
4. **Сгенерируй** логин/пароль:
   - Кнопка «Конфигурация ключей».
   - Введи пароль → получи хеш.
   - Запиши в `config/data/credentials.json`.
5. **Войди** в админку.
6. **Настрой** сайт: `Настройки` → `Контакты`, `Внешний вид`, `Хедер`, `Футер`.

**Подробнее:** [INSTALL.md](docs/for-users/INSTALL.md)

---

## 📚 Документация

### Для пользователей

- [Установка](docs/for-users/INSTALL.md)
- [Обзор админки](docs/for-users/ADMIN_GUIDE.md)
- [Работа с конструктором](docs/for-users/CONSTRUCTOR_GUIDE.md)
- [Настройки сайта](docs/for-users/SETTINGS_GUIDE.md)
- [Резервное копирование](docs/for-users/BACKUPS.md)
- [Настройка на проде](docs/for-users/SECURITY_SETUP.md)
- [FAQ / Проблемы](docs/for-users/FAQ.md)

### Для разработчиков

- [Архитектура](docs/for-developers/ARCHITECTURE.md)
- [API функций](docs/for-developers/API.md)
- [Разработка модулей](docs/for-developers/MODULES.md)
- [Шаблоны хедеров/футеров](docs/for-developers/TEMPLATES.md)
- [Конструктор — как работает](docs/for-developers/CONSTRUCTOR.md)
- [Структуры JSON](docs/for-developers/DATA_STRUCTURE.md)
- [Безопасность](docs/for-developers/SECURITY.md)
- [История версий](docs/for-developers/CHANGELOG.md)

---

## 🏗 Структура проекта

```
/
├── index.php                     # Фронтенд — роутинг и рендеринг
├── sitemap.xml                   # Генерируется плагином seo-tools
├── robots.txt                    # Генерируется плагином seo-tools
├── .htaccess                     # ЧПУ + защита
├── README.md                     # Этот файл
│
├── config/                       # Админка (защищена)
│   ├── index.php                 # Точка входа
│   ├── login.php                 # Форма логина
│   ├── config.php                # Константы, сессии, DEBUG
│   │
│   ├── cron/                     # Крон-эндпоинты
│   │   └── run.php               # Общий запуск задач из реестра
│   │
│   ├── core/
│   │   ├── functions.php         # Чтение данных + утилиты (подключает хуки)
│   │   ├── security.php          # e(), safeUrl(), CSRF, ID, ZIP Slip
│   │   ├── hooks.php             # Система хуков (actions, filters, routes)
│   │   ├── cron.php              # Реестр фоновых задач
│   │   ├── log.php               # Реестр действий логирования
│   │   ├── plugins.php           # Загрузчик плагинов
│   │   ├── modules.php           # Установка/обновление/удаление модулей
│   │   ├── router.php            # Роутинг фронтенда
│   │   ├── virtual_crons.php     # Виртуальные кроны
│   │   ├── admin_actions.php     # POST-обработчики админки
│   │   ├── admin_ajax.php        # GET/AJAX-обработчики админки
│   │   ├── admin_menu.php        # Формирование вкладок
│   │   ├── admin_auth.php        # Авторизация
│   │   ├── admin_controller.php  # Запись + логика
│   │   ├── media_modal.php       
│   │   └── icon_modal.php
│   │
│   ├── plugins/                  # Плагины (системные расширения)
│   │
│   ├── modules/                  # Модули админки
│   │   ├── dashboard.php         # Обзорная вкладка (стартовая)
│   │   ├── pages/
│   │   ├── menu/
│   │   ├── config_vars.php
│   │   ├── modules.php
│   │   ├── plugins.php           # Управление плагинами
│   │   └── security.php
│   │
│   ├── css/config.css            
│   ├── js/                           
│   ├── logs/                  
│   └── data/                     
│       ├── credentials.json      
│       ├── modules.json          
│       ├── plugins.json          # Список плагинов
│       ├── templates.json        
│       └── .pepper               
│
├── data/                         # ПОЛЬЗОВАТЕЛЬСКИЕ ДАННЫЕ
│   ├── menus/*.json              # Меню
│   ├── pages/*.json              # Страницы
│   ├── preview/                  # Временные preview из конструктора
│   ├── trash/                    # Корзина (удалённые страницы и меню)
│   ├── history/                  # История изменений страниц (по history_key)
│   ├── settings.json             # Глобальные настройки
│
├── cache/                        # КЕШ
│   ├── pages/*.html              # HTML-кеш
│   └── assets/                   # Объединённые CSS/JS
│
├── modules/*.php                 # Публичные модули сайта
├── templates/                    # Шаблоны сайта
│   ├── base.php
│   ├── full-width.php
│   ├── sidebar-left.php
│   ├── sidebar-right.php
│   ├── sidebar-both.php
│   ├── boxed.php
│   ├── maintenance.php           # Заглушка 503 (плагин maintenance)
│   ├── headers/{default,centered,minimal,with-cta}/
│   └── footers/{default,minimal,dark,light}/
│
├── css/, js/, fonts/, images/    # Статические ассеты
└── docs/                         # Документация
```

---

## 🧩 Встроенные модули

| Модуль | Назначение |
|--------|------------|
| `hero` | Обложка с фоном и кнопкой |
| `hero-landing` | Hero для лендинга: 2 кнопки, визуал, микро-факты |
| `text` | Произвольный HTML/текст |
| `text-media` | Текст + картинка (слева/справа) |
| `cards` | Сетка карточек |
| `icons-list` | Список с иконками |
| `stats` | Счётчики с анимацией |
| `timeline` | Временная шкала |
| `faq` | Вопрос-ответ (аккордеон) |
| `contacts` | Контакты + форма + карта |
| `lead-form` | Форма захвата лидов |
| `quiz` | Квиз с вопросами |
| `calculator` | Калькулятор корма |
| `pricing` | Тарифная сетка |
| `testimonials` | Отзывы |
| `portfolio` | Портфолио с фильтрами |
| `carousel` | Простой слайдер |
| `slider-advanced` | Продвинутый слайдер |
| `before-after` | Сравнение до/после |
| `brands-marquee` | Бегущая лента логотипов |
| `countdown` | Таймер обратного отсчёта |
| `map-advanced` | Яндекс.Карты с метками |
| `social-icons` | Социальные иконки |
| `site-menu` | Меню на фронте (для футера) |

---

## 🔧 Технологии

- **PHP** 7.4+ (без БД)
- **Tailwind CSS** (CDN на фронте, локально в админке)
- **Ace Editor** (редактор кода)
- **Lucide Icons** (иконки)
- **Apache** + `.htaccess` (ЧПУ, безопасность)

---

## 📋 Требования к хостингу

- **PHP** 7.4+ с расширениями: `json`, `mbstring`, `openssl`, `zip`, `fileinfo`
- **Apache** 2.4+ с `mod_rewrite`, `mod_headers`
- **Права**: `755` для папок, `644` для файлов
- **HTTPS** — рекомендуется (обязательно для прода)

---

## 🛡 Безопасность

**Что уже реализовано:**
- CSRF-токены на всех POST-запросах
- XSS-экранирование (`e()`, `escapeJsString()`, `sanitizeHtml()`)
- Защита от ZIP Slip, Path Traversal, LFI/RCE
- Anti-brute-force с временным/вечным баном
- Сессии с `SameSite=Lax`, `use_strict_mode`
- `.htaccess` защита для `config/`, `data/`, `cache/`, `logs/`
- Логирование всех действий
- Шифрование бэкапов AES-256
- Токен крона (общий для всех крон-задач) в `settings.json` — защита крон-эндпоинтов

**Что настроить на проде:**
- HTTPS
- `DEBUG_SITE = false`, `DEBUG_ADMIN = false`
- Уникальный логин/пароль админа
- Регулярные бэкапы

**Подробнее:** [SECURITY_SETUP.md](docs/for-users/SECURITY_SETUP.md) · [SECURITY.md](docs/for-developers/SECURITY.md)

---

## 📄 Лицензия

Этот проект распространяется под лицензией **GNU General Public License v3.0**.

Вы можете:
- ✅ Использовать бесплатно (в т.ч. коммерчески)
- ✅ Модифицировать
- ✅ Распространять

При условии:
- 📖 Открытый исходный код производных работ
- 📖 Сохранение лицензии GPL v3
- 📖 Указание авторства и изменений

**Полный текст:** [LICENSE.md](LICENSE.md) · [gnu.org/licenses/gpl-3.0](https://www.gnu.org/licenses/gpl-3.0.html)

---

## 👤 Автор

**AlekSSLab** — [GitHub](https://github.com/AlekSSLab)

---

## 📞 Поддержка

- **Документация:** [docs/](docs/)
- **FAQ:** [FAQ.md](docs/for-users/FAQ.md)
- **Issues:** [GitHub Issues](https://github.com/AlekSSLab/alpin-cms/issues)