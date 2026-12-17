<?php
/**
 * POST-обработчики переопределений (вкладка «Переопределения»).
 *
 * Вызываются из handle_admin_post_actions() после проверки CSRF.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

/**
 * Создаёт переопределение копией файла ядра.
 *
 * @return void
 */
function handleOverrideCreate(): void {
    $relative = overrides_normalize((string)($_POST['relative'] ?? ''));
    $result = overrides_create($relative);

    if ($result['success']) {
        logAction('override_create', 'Создано переопределение: ' . $relative, 'INFO');
        setFlash('Переопределение создано: ' . $relative);
    } else {
        setFlash('Ошибка: ' . $result['error'], 'error');
    }

    header('Location: ?tab=overrides');
    exit;
}

/**
 * Сохраняет содержимое переопределения.
 *
 * @return void
 */
function handleOverrideSave(): void {
    $relative = overrides_normalize((string)($_POST['relative'] ?? ''));
    $content = (string)($_POST['content'] ?? '');
    $result = overrides_save($relative, $content);

    $back = '?tab=overrides&action=edit&rel=' . rawurlencode($relative);

    if ($result['success']) {
        logAction('override_save', 'Сохранено переопределение: ' . $relative, 'INFO');
        setFlash('Сохранено: ' . $relative);
    } else {
        setFlash('Ошибка: ' . $result['error'], 'error');
    }

    header('Location: ' . $back);
    exit;
}

/**
 * Удаляет переопределение (возврат к файлу ядра).
 *
 * @return void
 */
function handleOverrideDelete(): void {
    $relative = overrides_normalize((string)($_POST['relative'] ?? ''));
    $result = overrides_delete($relative);

    if ($result['success']) {
        logAction('override_delete', 'Удалено переопределение: ' . $relative, 'INFO');
        setFlash('Переопределение удалено: ' . $relative);
    } else {
        setFlash('Ошибка: ' . $result['error'], 'error');
    }

    header('Location: ?tab=overrides');
    exit;
}
