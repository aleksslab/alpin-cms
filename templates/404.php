<?php
/**
 * Шаблон страницы 404 — резервный вариант.
 *
 * Подключается из index.php, когда запрошен несуществующий slug,
 * а страницы с ID "404" в CMS нет. Если страница "404" создана,
 * она рендерится обычным путём и этот файл не используется.
 *
 * Доступные переменные (из index.php):
 * - $settings      (array)  — настройки сайта
 * - $site_name     (string) — название сайта (может содержать разметку)
 * - $siteNamePlain (string) — название без разметки
 * - $site_logo     (string) — путь к логотипу
 * - $site_slogan   (string) — слоган
 * - $phone         (string) — телефон
 * - $email         (string) — e-mail
 * - $address       (string) — адрес
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

$notFoundName = trim((string)($siteNamePlain ?? ''));
if ($notFoundName === '') {
    $notFoundName = defined('SITE_NAME') ? (string)SITE_NAME : 'Сайт';
}

$notFoundLogo = trim((string)($site_logo ?? ''));
$notFoundLogoUrl = $notFoundLogo !== '' ? '/' . ltrim($notFoundLogo, '/') : '';

$notFoundPhone = trim((string)($phone ?? ''));
$notFoundEmail = trim((string)($email ?? ''));
$notFoundAddress = trim((string)($address ?? ''));

$hasContacts = $notFoundPhone !== '' || $notFoundEmail !== '' || $notFoundAddress !== '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, follow">
    <title>Страница не найдена — <?php echo e($notFoundName); ?></title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: #f8fafc;
            color: #334155;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            line-height: 1.6;
        }
        .nf-card {
            max-width: 560px;
            width: 100%;
            background: #fff;
            border-radius: 24px;
            padding: 48px 40px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.04);
            border: 1px solid #f1f5f9;
            text-align: center;
        }
        .nf-logo { margin-bottom: 28px; display: inline-block; }
        .nf-logo img { max-height: 56px; width: auto; display: block; }
        .nf-logo-text { font-size: 26px; font-weight: 900; color: #0f172a; letter-spacing: -0.02em; }
        .nf-code {
            font-size: 92px;
            font-weight: 900;
            line-height: 1;
            letter-spacing: -0.04em;
            color: #10b981;
            margin: 0 0 8px;
        }
        .nf-title { font-size: 26px; font-weight: 800; color: #0f172a; margin: 0 0 12px; line-height: 1.25; }
        .nf-text { color: #64748b; font-size: 16px; margin: 0 0 32px; }
        .nf-action {
            display: inline-block;
            background: #10b981;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 15px;
            padding: 14px 32px;
            border-radius: 12px;
            transition: background-color 0.2s ease, transform 0.2s ease;
        }
        .nf-action:hover { background: #059669; transform: translateY(-1px); }
        .nf-action:focus-visible { outline: 3px solid #a7f3d0; outline-offset: 2px; }
        .nf-contacts {
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px solid #f1f5f9;
            font-size: 14px;
            color: #64748b;
        }
        .nf-contacts a { color: #10b981; text-decoration: none; font-weight: 600; }
        .nf-contacts a:hover { text-decoration: underline; }
        .nf-contacts div + div { margin-top: 8px; }
        @media (max-width: 480px) {
            .nf-card { padding: 32px 24px; }
            .nf-code { font-size: 72px; }
            .nf-title { font-size: 22px; }
        }
    </style>
</head>
<body>
    <main class="nf-card">
        <div class="nf-logo">
            <?php if ($notFoundLogoUrl !== ''): ?>
                <img src="<?php echo e($notFoundLogoUrl); ?>" alt="<?php echo e($notFoundName); ?>">
            <?php else: ?>
                <div class="nf-logo-text"><?php echo e($notFoundName); ?></div>
            <?php endif; ?>
        </div>

        <p class="nf-code">404</p>
        <h1 class="nf-title">Страница не найдена</h1>
        <p class="nf-text">
            Возможно, страница переехала или была удалена.
            Проверьте адрес или начните с главной.
        </p>

        <a class="nf-action" href="/">Вернуться на главную</a>

        <?php if ($hasContacts): ?>
            <div class="nf-contacts">
                <?php if ($notFoundAddress !== ''): ?>
                    <div><?php echo e($notFoundAddress); ?></div>
                <?php endif; ?>
                <?php if ($notFoundPhone !== ''): ?>
                    <div><a href="tel:<?php echo e(preg_replace('/[^0-9+]/', '', $notFoundPhone)); ?>"><?php echo e($notFoundPhone); ?></a></div>
                <?php endif; ?>
                <?php if ($notFoundEmail !== ''): ?>
                    <div><a href="mailto:<?php echo e($notFoundEmail); ?>"><?php echo e($notFoundEmail); ?></a></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
