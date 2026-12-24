<?php
/**
 * Обработчик POST-запросов админки
 *
 * Вызывается из config/index.php после проверки CSRF.
 * Распределяет запросы по соответствующим функциям.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

require_once __DIR__ . '/overrides_actions.php';

/**
 * Обрабатывает POST-запросы в админке.
 *
 * @return void
 */
function handle_admin_post_actions(): void {
    $res = ['success' => '', 'error' => ''];
    $securityRedirect = false;

    // --- НАСТРОЙКИ И СТРАНИЦЫ ---
    if (isset($_POST['save_settings']))       { $res = handleSaveSettings(); }
    elseif (isset($_POST['export_settings'])) { handleExportSettings(); }
    elseif (isset($_POST['import_settings'])) {
        $res = handleImportSettings();
        if (!empty($res['success'])) {
            setFlash($res['success']);
        } elseif (!empty($res['error'])) {
            setFlash($res['error'], 'error', 8);
        }
        header('Location: index.php?tab=config_vars');
        exit;
    }
    elseif (isset($_POST['save_menu']))       { $res = handleSaveMenu(); }
    elseif (isset($_POST['save_page']))       { $res = handleSavePage(); }
    elseif (isset($_POST['export_page']))     { handleExportPage(); exit; }
    elseif (isset($_POST['import_page'])) {
        $res = handleImportPage();
        if (!empty($res['success'])) {
            setFlash($res['success']);
            $target = !empty($res['id'])
                ? '?tab=pages&action=edit&id=' . rawurlencode((string)$res['id'])
                : '?tab=pages';
            header('Location: ' . $target);
        } else {
            setFlash(!empty($res['error']) ? $res['error'] : 'Не удалось импортировать страницу.', 'error', 8);
            header('Location: ?tab=pages');
        }
        exit;
    }
    
    // --- ДАШБОРД ---
    elseif (isset($_POST['dashboard_save_widgets']))  { handleSaveDashboardWidgets(); exit; }
    elseif (isset($_POST['dashboard_reset_widgets'])) { handleResetDashboardWidgets(); exit; }

    // --- УДАЛЕНИЕ И КЛОНИРОВАНИЕ ---
    elseif (isset($_POST['bulk_pages_action'])) { handleBulkPagesAction(); exit; }
    elseif (isset($_POST['page_delete']))   { handleDeletePage(); exit; }
    elseif (isset($_POST['page_clone']))    { handleClonePage(); exit; }
    elseif (isset($_POST['page_set_home'])) { handleSetHomePage(); exit; }
    elseif (isset($_POST['page_unset_home'])) { handleUnsetHomePage(); exit; }

    // --- ПЕРЕОПРЕДЕЛЕНИЯ ---
    elseif (isset($_POST['override_create'])) { handleOverrideCreate(); exit; }
    elseif (isset($_POST['override_save']))   { handleOverrideSave(); exit; }
    elseif (isset($_POST['override_delete'])) { handleOverrideDelete(); exit; }
    
    elseif (isset($_POST['menu_delete']))    { handleDeleteMenu(); exit; }
    elseif (isset($_POST['menu_set_main']))  { handleSetMainMenu(); exit; }
    
    // --- МОДУЛИ И МИНИФИКАЦИЯ ---
    elseif (isset($_POST['unpack_module']))    { echo json_encode(unpackModule($_POST['module_id'] ?? '')); exit; }
    elseif (isset($_POST['rebuild_min']))      { handleRebuildModuleMin($_POST['module_id'] ?? ''); exit; }
    elseif (isset($_POST['rebuild_min_all']))  { handleRebuildAllMin($_POST['minify_exclude_css'] ?? [], $_POST['minify_exclude_js'] ?? []); exit; }
    elseif (isset($_POST['delete_min_all']))   { handleDeleteAllMin(); exit; }
    elseif (isset($_POST['clear_cache']))      { clearPageCache(); echo json_encode(['success' => true, 'message' => 'Кеш очищен']); exit; }
    
    // --- БЕЗОПАСНОСТЬ ---
    // Подтверждение из модалки: проверка пароля и выдача одноразового токена.
    elseif (isset($_POST['security_confirm']))   { echo json_encode(handleSecurityConfirmation()); exit; }
    elseif (isset($_POST['action_unban']))        { $res = handleActionUnban();      $securityRedirect = true; }
    elseif (isset($_POST['action_manual_ban']))   { $res = handleActionManualBan(); $securityRedirect = true; }
    elseif (isset($_POST['save_security']))       { $res = handleSaveSecurity();    $securityRedirect = true; }
    elseif (isset($_POST['ajax_upload_carousel_img'])) { $res = handleAjaxImageUpload(); }
    
    // --- БЭКАПЫ ---
    // Обрабатываются плагином backups на admin_init.

    // --- МОДУЛИ (ДЕЙСТВИЯ) ---
    elseif (isset($_POST['module_action'])) {
        $res = handleModuleAction();
        header('Location: index.php?tab=modules');
        exit;
    }
    
    // --- ПЛАГИНЫ (ДЕЙСТВИЯ) ---
    elseif (isset($_POST['plugin_action'])) {
        $res = handlePluginAction();
        
        // Если это AJAX-запрос (из модалки) — возвращаем JSON
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            if (!empty($res['success'])) {
                echo json_encode(['success' => true, 'message' => $res['success']]);
            } elseif (!empty($res['error'])) {
                echo json_encode(['success' => false, 'error' => $res['error']]);
            }
            exit;
        }
        
        // Обычный POST — делаем редирект с флешем
        if (!empty($res['success'])) {
            setFlash($res['success']);
        } elseif (!empty($res['error'])) {
            setFlash($res['error'], 'error');
        }
        header('Location: index.php?tab=plugins');
        exit;
    }
    
    // --- PRG ДЛЯ ВКЛАДКИ «БЕЗОПАСНОСТЬ» ---
    // Без редиректа F5 повторно отправляет POST: действие выполняется заново,
    // а флеш появляется после каждого обновления страницы.
    if ($securityRedirect) {
        if (!empty($res['success'])) {
            setFlash($res['success']);
        } elseif (!empty($res['error'])) {
            setFlash($res['error'], 'error');
        }
        header('Location: index.php?tab=security');
        exit;
    }

    // --- ФЛЭШ-СООБЩЕНИЯ ---
    if (!empty($res['success'])) {
        setFlash($res['success'], 'success');
    } elseif (!empty($res['error'])) {
        setFlash($res['error'], 'error');
    }
}