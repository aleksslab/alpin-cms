<?php
/**
 * Мастер установки AlPin CMS.
 *
 * Отдельная точка входа: config/index.php перенаправляет сюда, пока нет
 * config/data/credentials.json. Шаги: окружение → администратор → контакты →
 * готово. Пароль в сессии не хранится: на шаге администратора считается
 * готовый хеш, в сессии лежит только он. credentials.json пишется один раз —
 * на финальном шаге, поэтому мастер можно прервать и начать заново.
 *
 * Это единственный путь создания первого администратора: ручной правки
 * credentials.json и генератора ключей больше нет.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/admin_auth.php';

// Мастер живёт только до первого администратора.
if (file_exists(CMS_CREDS_FILE)) {
    header('Location: index.php');
    exit;
}

/**
 * Проверки окружения для первого шага.
 *
 * Критичные замечания блокируют установку: без них не записать ни креды,
 * ни настройки. Свободное место — предупреждение.
 *
 * @return array Список ['name' => ..., 'ok' => bool, 'critical' => bool, 'hint' => ...]
 */
function setup_env_checks(): array {
    $checks = [];

    $checks[] = [
        'name'     => 'PHP ' . PHP_VERSION,
        'ok'       => version_compare(PHP_VERSION, '7.4.0', '>='),
        'critical' => true,
        'hint'     => 'Нужен PHP 7.4 или новее.',
    ];

    foreach (['json', 'mbstring', 'openssl', 'zip', 'fileinfo'] as $ext) {
        $checks[] = [
            'name'     => 'Расширение ' . $ext,
            'ok'       => extension_loaded($ext),
            'critical' => true,
            'hint'     => 'Включите расширение в настройках PHP.',
        ];
    }

    // Папки, в которые ядро пишет данные. Недостающие создаём рекурсивно.
    $dirs = [
        'data'          => 'Страницы, меню, настройки.',
        'config/data'   => 'Учётные данные и системные JSON.',
        'config/logs'   => 'Журналы админки.',
        'cache'         => 'Кеш страниц и ассетов.',
        'cache/pages'   => 'Кеш страниц.',
        'cache/assets'  => 'Кеш ассетов.',
    ];

    foreach ($dirs as $dir => $hint) {
        $abs = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir);

        if (!is_dir($abs)) {
            @mkdir($abs, 0755, true);
        }

        $checks[] = [
            'name'     => $dir . '/',
            'ok'       => is_dir($abs) && is_writable($abs),
            'critical' => true,
            'hint'     => $hint . ' Нужны права на запись.',
        ];
    }

    $free = @disk_free_space(APP_ROOT);
    $checks[] = [
        'name'     => 'Свободное место',
        'ok'       => $free === false || $free >= 50 * 1024 * 1024,
        'critical' => false,
        'hint'     => $free === false
            ? 'Не удалось определить — проверьте вручную.'
            : 'Нужно не меньше 50 МБ.',
    ];

    return $checks;
}

/**
 * Все ли критичные проверки пройдены.
 *
 * @param array $checks Результат setup_env_checks()
 * @return bool
 */
function setup_env_ok(array $checks): bool {
    foreach ($checks as $check) {
        if (!empty($check['critical']) && empty($check['ok'])) {
            return false;
        }
    }

    return true;
}

$error    = '';
$done     = false;
$doneLogin = '';
$warn     = '';
$setupAdmin = $_SESSION['setup_admin'] ?? [];
$adminChecks = setup_env_checks();
$envOk = setup_env_ok($adminChecks);

// Существующие настройки. На свежей установке файла нет — поля покажут
// дефолты. Если администратора пересоздают после аварийного удаления
// credentials.json, контактная информация уже есть: подставляем её, чтобы
// не вводить заново. Остальные ключи settings.json не перезаписываются.
$existingSettings = getSettingsData(true);

/**
 * Значение поля шага «Сайт»: введённое → существующее в settings.json → дефолт.
 *
 * @param array  $settings   Текущие настройки сайта
 * @param string $postKey    Ключ в $_POST
 * @param string $settingKey Ключ в settings.json
 * @param string $default    Значение по умолчанию
 * @return string
 */
function setup_site_value(array $settings, string $postKey, string $settingKey, string $default = ''): string {
    if (isset($_POST[$postKey])) {
        return (string)$_POST[$postKey];
    }

    $value = (string)($settings[$settingKey] ?? '');

    return $value !== '' ? $value : $default;
}

// =========================================================================
// POST: шаги мастера
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF — как у всех форм админки.
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        header('HTTP/1.1 403 Forbidden');
        exit('Ошибка безопасности: невалидный CSRF-токен сессии.');
    }

    $action = (string)($_POST['setup_step'] ?? '');

    // «Начать заново»: забыть введённое, вернуться к проверкам.
    if ($action === 'restart') {
        unset($_SESSION['setup_admin'], $_SESSION['setup_site']);
        header('Location: setup.php');
        exit;
    }

    if ($action === 'admin') {
        if (!$envOk) {
            $error = 'Сначала устраните проблемы окружения.';
        } else {
            $login = trim((string)($_POST['admin_login'] ?? ''));
            $pass1 = (string)($_POST['admin_password'] ?? '');
            $pass2 = (string)($_POST['admin_password2'] ?? '');

            if (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $login)) {
                $error = 'Логин: 3–32 символа, латиница, цифры, точка, дефис или подчёркивание.';
            } elseif (strlen($pass1) < 12) {
                $error = 'Пароль: минимум 12 символов.';
            } elseif ($pass1 !== $pass2) {
                $error = 'Пароли не совпадают.';
            } else {
                // «Перчина» создаётся здесь же, если её ещё нет.
                if (!file_exists(CMS_PEPPER_FILE) || trim((string)@file_get_contents(CMS_PEPPER_FILE)) === '') {
                    safeFileWrite(CMS_PEPPER_FILE, bin2hex(random_bytes(32)));
                }
                $pepper = trim((string)@file_get_contents(CMS_PEPPER_FILE));

                if ($pepper === '') {
                    $error = 'Не удалось создать файл безопасности. Проверьте права на config/data/.';
                } else {
                    // Тот же алгоритм, что при входе: HMAC(пароль, логин + перчина),
                    // затем password_hash(). Хеш и есть то, что попадёт в файл.
                    $secureMix = hash_hmac('sha256', $pass1, $login . $pepper);
                    $hash = password_hash($secureMix, PASSWORD_DEFAULT);

                    if (!is_string($hash) || $hash === '') {
                        $error = 'Не удалось вычислить хеш пароля.';
                    } else {
                        $_SESSION['setup_admin'] = ['login' => $login, 'hash' => $hash];
                        unset($_SESSION['setup_site']);

                        // PRG: после успеха пароль не должен остаться в истории.
                        header('Location: setup.php?step=site');
                        exit;
                    }
                }
            }
        }
    }

    if ($action === 'site') {
        if (empty($_SESSION['setup_admin'])) {
            header('Location: setup.php');
            exit;
        }

        $site = [
            'name'    => trim((string)($_POST['site_name'] ?? '')),
            'slogan'  => trim((string)($_POST['site_slogan'] ?? '')),
            'email'   => trim((string)($_POST['site_email'] ?? '')),
            'phone'   => trim((string)($_POST['site_phone'] ?? '')),
            'address' => trim((string)($_POST['site_address'] ?? '')),
        ];

        if ($site['name'] === '' || mb_strlen($site['name']) > 120) {
            $error = 'Название сайта: от 1 до 120 символов.';
        } elseif (mb_strlen($site['slogan']) > 200 || mb_strlen($site['address']) > 200) {
            $error = 'Слоган и адрес — не длиннее 200 символов.';
        } elseif (mb_strlen($site['phone']) > 40) {
            $error = 'Телефон — не длиннее 40 символов.';
        } elseif ($site['email'] !== '' && !filter_var($site['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Некорректный email.';
        } else {
            // Гонка: второй мастер мог успеть раньше. Тогда ничего не пишем.
            if (file_exists(CMS_CREDS_FILE)) {
                header('Location: index.php');
                exit;
            }

            // 1. Креды: сначала доступ, потом всё остальное.
            $creds = [
                'login'         => (string)$_SESSION['setup_admin']['login'],
                'password_hash' => (string)$_SESSION['setup_admin']['hash'],
            ];
            $credsOk = safeFileWrite(
                CMS_CREDS_FILE,
                json_encode($creds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            );

            if (!$credsOk) {
                $error = 'Не удалось записать credentials.json. Проверьте права на config/data/.';
            } else {
                // 2. Контакты: остальные настройки не трогаем.
                $settings = getSettingsData(true);
                if (!is_array($settings)) {
                    $settings = [];
                }
                foreach ($site as $key => $value) {
                    $settings[$key] = $value;
                }
                $settingsOk = safeFileWrite(
                    DATA_DIR . 'settings.json',
                    json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
                );

                if (!$settingsOk) {
                    $warn = 'Администратор создан, но настройки контактов не сохранились — '
                        . 'проверьте права на data/settings.json и введите их в админке.';
                }

                $doneLogin = (string)$creds['login'];
                unset($_SESSION['setup_admin'], $_SESSION['setup_site']);
                $done = true;
            }
        }
    }
}

// =========================================================================
// Какой шаг показать
// =========================================================================
$stage = 'env';
$stepParam = (string)($_GET['step'] ?? '');

if ($done) {
    $stage = 'done';
} elseif (!empty($setupAdmin)) {
    $stage = 'site';
} elseif ($stepParam === 'admin' || $error !== '') {
    $stage = 'admin';
}

// Без пройденных проверок шаг администратора не открываем.
if ($stage === 'admin' && !$envOk && $error === '') {
    $stage = 'env';
    $error = 'Устраните проблемы окружения, чтобы продолжить.';
}

$csrf = (string)($token ?? ($_SESSION['csrf_token'] ?? ''));
$steps = ['env' => 'Окружение', 'admin' => 'Администратор', 'site' => 'Сайт'];
$stageIndex = array_search($stage, array_keys($steps), true);
if ($stage === 'done') {
    $stageIndex = 3;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Установка | AlPin CMS</title>
    <link href="css/config.css?v=<?php echo filemtime('css/config.css'); ?>" rel="stylesheet" type="text/css"/>
    <link href="/fonts/lucide.css?v=<?php echo @filemtime(APP_ROOT . '/fonts/lucide.css'); ?>" rel="stylesheet" type="text/css"/>
    <script src="../js/tailwind.js?v=<?php echo @filemtime(APP_ROOT . '/js/tailwind.js'); ?>" type="text/javascript"></script>
</head>
<body class="bg-slate-50 min-h-screen text-slate-800">

<div class="login-page-wrapper relative">
    <div class="text-center mb-8 animate-fade-in">
        <div class="text-4xl font-black tracking-tight text-slate-800 select-none">
            AlPin<span class="text-[var(--primary-color)]">CMS</span>
        </div>
        <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-2 bg-slate-200/50 inline-block px-2.5 py-1 rounded-md border border-slate-200/80">Мастер установки</div>
    </div>

    <?php // Индикатор шагов ?>
    <div class="w-full max-w-[600px] mb-6">
        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider">
            <?php $i = 0; foreach ($steps as $key => $label): ?>
                <div class="flex items-center gap-2 <?php echo $i <= $stageIndex ? 'text-[var(--primary-color)]' : 'text-slate-300'; ?>">
                    <span class="w-6 h-6 rounded-full border flex items-center justify-center <?php echo $i <= $stageIndex ? 'bg-[var(--primary-color)] text-white border-transparent' : 'border-slate-200'; ?>"><?php echo $i + 1; ?></span>
                    <span class="hidden sm:inline"><?php echo e($label); ?></span>
                </div>
                <?php if ($i < count($steps) - 1): ?>
                    <span class="flex-1 h-px mx-2 <?php echo $i < $stageIndex ? 'bg-[var(--primary-color)]' : 'bg-slate-200'; ?>"></span>
                <?php endif; ?>
            <?php $i++; endforeach; ?>
        </div>
    </div>

    <div id="login-box" class="bg-white p-8 md:p-10 rounded-[2.5rem] shadow-[0_10px_40px_rgb(0,0,0,0.02)] border border-slate-100 animate-fade-in">
        <?php if ($error !== ''): ?>
            <div class="p-4 mb-4 text-sm text-rose-800 bg-rose-50 border border-rose-100 rounded-xl"><?php echo e($error); ?></div>
        <?php endif; ?>

        <?php if ($warn !== ''): ?>
            <div class="p-4 mb-4 text-sm text-amber-800 bg-amber-50 border border-amber-100 rounded-xl"><?php echo e($warn); ?></div>
        <?php endif; ?>

        <?php if ($stage === 'env'): ?>
            <h2 class="text-2xl font-bold text-slate-800 mb-2">Проверка окружения</h2>
            <p class="text-slate-500 text-sm mb-6">Прежде чем создавать администратора, убедимся, что PHP и права на запись в порядке.</p>

            <ul class="space-y-2 mb-6">
                <?php foreach ($adminChecks as $check): ?>
                    <li class="flex items-start gap-3 p-3 rounded-xl border <?php echo !empty($check['ok']) ? 'border-emerald-100 bg-emerald-50/50' : (!empty($check['critical']) ? 'border-rose-100 bg-rose-50/50' : 'border-amber-100 bg-amber-50/50'); ?>">
                        <span class="mt-0.5 <?php echo !empty($check['ok']) ? 'text-emerald-500 icon-check-circle' : (!empty($check['critical']) ? 'text-rose-500 icon-x-circle' : 'text-amber-500 icon-alert-triangle'); ?>"></span>
                        <span class="flex-1">
                            <span class="block text-sm font-semibold text-slate-700"><?php echo e($check['name']); ?></span>
                            <span class="block text-[11px] text-slate-500"><?php echo e($check['hint']); ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($envOk): ?>
                <a href="setup.php?step=admin" class="block w-full text-center bg-[var(--primary-color)] text-white font-bold py-3 rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer shadow-md shadow-[var(--primary-color)]/10">Продолжить</a>
            <?php else: ?>
                <button type="button" disabled class="w-full bg-slate-200 text-slate-400 font-bold py-3 rounded-xl cursor-not-allowed">Устраните проблемы и обновите страницу</button>
            <?php endif; ?>

        <?php elseif ($stage === 'admin'): ?>
            <h2 class="text-2xl font-bold text-slate-800 mb-2">Администратор</h2>
            <p class="text-slate-500 text-sm mb-6">Первый и единственный администратор сайта. Логин и пароль можно сменить после входа: <strong class="text-slate-700">Безопасность → Учётная запись</strong>.</p>

            <form method="POST" action="setup.php" class="space-y-4" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="setup_step" value="admin">

                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Логин</label>
                    <input type="text" name="admin_login" required minlength="3" maxlength="32" pattern="[A-Za-z0-9_.\-]{3,32}" value="<?php echo e($_POST['admin_login'] ?? 'admin'); ?>" autocomplete="username" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                    <p class="text-[10px] text-slate-400 mt-1">3–32 символа: латиница, цифры, точка, дефис, подчёркивание.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Пароль</label>
                    <input type="password" name="admin_password" required minlength="12" autocomplete="new-password" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                    <p class="text-[10px] text-slate-400 mt-1">Минимум 12 символов. Пароль нигде не сохраняется в открытом виде.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Повторите пароль</label>
                    <input type="password" name="admin_password2" required minlength="12" autocomplete="new-password" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                </div>

                <button type="submit" class="w-full bg-[var(--primary-color)] text-white font-bold py-3 rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer shadow-md shadow-[var(--primary-color)]/10">Продолжить</button>
            </form>

        <?php elseif ($stage === 'site'): ?>
            <h2 class="text-2xl font-bold text-slate-800 mb-2">Сайт</h2>
            <p class="text-slate-500 text-sm mb-6">Контактная информация. Внешний вид, шапку и подвал настроите в админке после входа.</p>

            <form method="POST" action="setup.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="setup_step" value="site">

                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Название сайта</label>
                    <input type="text" name="site_name" required maxlength="120" value="<?php echo e(setup_site_value($existingSettings, 'site_name', 'name', 'Мой сайт')); ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Слоган</label>
                    <input type="text" name="site_slogan" maxlength="200" value="<?php echo e(setup_site_value($existingSettings, 'site_slogan', 'slogan')); ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Email</label>
                        <input type="email" name="site_email" maxlength="120" value="<?php echo e(setup_site_value($existingSettings, 'site_email', 'email')); ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Телефон</label>
                        <input type="text" name="site_phone" maxlength="40" value="<?php echo e(setup_site_value($existingSettings, 'site_phone', 'phone')); ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide mb-2">Адрес</label>
                    <input type="text" name="site_address" maxlength="200" value="<?php echo e(setup_site_value($existingSettings, 'site_address', 'address')); ?>" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" />
                </div>

                <button type="submit" class="w-full bg-[var(--primary-color)] text-white font-bold py-3 rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer shadow-md shadow-[var(--primary-color)]/10">Завершить установку</button>
            </form>

            <div class="text-center mt-6">
                <form method="POST" action="setup.php" class="inline">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="setup_step" value="restart">
                    <button type="submit" class="text-xs font-semibold text-slate-400 hover:text-slate-600 transition-colors cursor-pointer underline">Начать заново</button>
                </form>
            </div>

        <?php else: ?>
            <div class="text-center">
                <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center">
                    <span class="icon-check-circle text-3xl text-emerald-500"></span>
                </div>
                <h2 class="text-2xl font-bold text-slate-800 mb-2">Установка завершена</h2>
                <p class="text-slate-500 text-sm mb-2">Администратор <strong class="text-slate-700"><?php echo e($doneLogin); ?></strong> создан.</p>
                <p class="text-[11px] text-slate-400 mb-6">Главная страница пока пустая — создайте её в конструкторе и наполните модулями. Внешний вид, шапка и подвал — в разделе «Внешний вид».</p>
                <a href="index.php" class="block w-full text-center bg-[var(--primary-color)] text-white font-bold py-3 rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer shadow-md shadow-[var(--primary-color)]/10">Войти в панель</a>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
