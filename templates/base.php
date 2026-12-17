<?php
/**
 * Базовый шаблон
 * Универсальный рендеринг для всех типов шаблонов
 */

$allZones = $template['zones'] ?? ['main' => ['class' => '']];
$templateId = $template['id'] ?? 'full-width';

$showHeader = $page['show_header'] ?? true;
$showFooter = $page['show_footer'] ?? true;

$pageRows = (isset($page['rows']) && is_array($page['rows'])) ? $page['rows'] : [];

// Появление секций при прокрутке: по умолчанию «появление», класс получают
// только зоны контента — строки шапки и подвала не анимируются.
$revealMode = 'fade';
if (isset($settings) && is_array($settings) && array_key_exists('scroll_animations', $settings)) {
    $revealValue = $settings['scroll_animations'];
    if ($revealValue === false || $revealValue === '0' || $revealValue === '' || $revealValue === null) {
        $revealMode = 'off';
    } elseif ($revealValue === 'off') {
        $revealMode = 'off';
    } elseif (is_string($revealValue) && in_array($revealValue, ['fade', 'slide', 'zoom', 'flip', 'wipe', 'blur'], true)) {
        $revealMode = $revealValue;
    }
}
$revealClass = $revealMode === 'off' ? '' : ' js-reveal js-reveal--' . $revealMode;
$revealZones = ['main', 'sidebar-left', 'sidebar-right'];

$hasCustomHeader = false;
$hasCustomFooter = false;
foreach ($pageRows as $row) {
    if (($row['zone'] ?? '') === 'header') {
        $hasCustomHeader = true;
    }
    if (($row['zone'] ?? '') === 'footer') {
        $hasCustomFooter = true;
    }
}

// Определяем зоны с контентом
$zonesWithContent = [];
foreach ($allZones as $zoneName => $zoneConfig) {
    $zoneRows = array_filter($pageRows, function($row) use ($zoneName) {
        return ($row['zone'] ?? 'main') === $zoneName;
    });
    if (!empty($zoneRows)) {
        $zonesWithContent[$zoneName] = $zoneRows;
    }
}

// Проверяем, есть ли контент в сайдбарах
$hasSidebarLeft = isset($zonesWithContent['sidebar-left']) && !empty($zonesWithContent['sidebar-left']);
$hasSidebarRight = isset($zonesWithContent['sidebar-right']) && !empty($zonesWithContent['sidebar-right']);
$hasMain = isset($zonesWithContent['main']) && !empty($zonesWithContent['main']);
$hasSidebar = $hasSidebarLeft || $hasSidebarRight;

if ($showHeader) {
    $headerVariant = $settings['header_variant'] ?? 'default';
    // Вариант подставляется в путь include — только валидный ID существующего
    // каталога (ядро или data/overrides/).
    if (!is_string($headerVariant) || !isValidId($headerVariant)
        || !override_dir_exists('templates/headers/' . $headerVariant)) {
        $headerVariant = 'default';
    }
    $headerFixed = $settings['header_fixed'] ?? true;
    $headerFile = override_path('templates/headers/' . $headerVariant . '/header.php');
    if (file_exists($headerFile)) {
        include $headerFile;
    } else {
        require_once APP_ROOT . '/includes/header.php';
    }
}

// Заглушка главной: страницы ещё нет (свежая установка), модулей в архиве
// тоже нет. Показываем статическое сообщение вместо пустой страницы.
if (empty($pageRows) && !empty($page['stub'])) {
    echo '<section class="py-24 px-6">'
        . '<div class="max-w-3xl mx-auto text-center">'
        . '<h1 class="text-3xl md:text-4xl font-bold text-slate-800 mb-4">Сайт находится в разработке</h1>'
        . '<p class="text-[var(--text-muted)] text-lg">Скоро здесь появится главная страница. Загляните позже.</p>'
        . '</div>'
        . '</section>';
}

if (!empty($pageRows)) {
    
    $flexZones = ['main', 'sidebar-left', 'sidebar-right'];
    $flexOpen = false;
    
    foreach ($allZones as $zoneName => $zoneConfig) {
        $isGlobal = !empty($zoneConfig['global']);
        
        if ($isGlobal) {
            if ($zoneName === 'header' && $showHeader) {
                continue;
            }
            if ($zoneName === 'footer' && $showFooter) {
                continue;
            }
        }
        
        $zoneRows = $zonesWithContent[$zoneName] ?? [];
        if (empty($zoneRows)) {
            continue;
        }
        
        $isFlexZone = in_array($zoneName, $flexZones);
        
        // Открываем flex-контейнер только если есть контент в сайдбаре
        if ($isFlexZone && $hasSidebar && !$flexOpen) {
            echo '<div class="flex flex-wrap">';
            $flexOpen = true;
        }
        
        // Определяем класс зоны
        $zoneClass = $zoneConfig['class'] ?? '';
        
        // Для main, если нет сайдбара и шаблон НЕ boxed — переопределяем класс на w-full
        if ($zoneName === 'main' && !$hasSidebar && $templateId !== 'boxed') {
            $zoneClass = 'w-full';
        }
        
        if (!empty($zoneClass)) {
            echo '<div class="' . e($zoneClass) . '">';
        }
        
        // Хлебные крошки (только в основной зоне)
        if ($zoneName === 'main' && function_exists('renderBreadcrumbs')) {
            echo renderBreadcrumbs($page);
        }
        
        foreach ($zoneRows as $row) {
            $rowId = $row['id'] ?? '';
            $rowClass = $row['settings']['class'] ?? '';

            if ($revealClass !== '' && in_array($zoneName, $revealZones, true)) {
                $rowClass = trim($rowClass . $revealClass);
            }
            
            echo '<section' . (!empty($rowClass) ? ' class="' . e($rowClass) . '"' : '') . (!empty($rowId) ? ' id="' . e($rowId) . '"' : '') . '>';
            
            $columnsCount = count($row['columns']);
            
            if ($columnsCount === 1) {
                $col = $row['columns'][0];
                $colId = $col['id'] ?? '';
                $widthClass = $col['width_class'] ?? 'w-full';
                $colClass = $col['settings']['class'] ?? '';
                
                $colClasses = trim($widthClass . ' ' . $colClass);
                echo '<div' . (!empty($colClasses) ? ' class="' . e($colClasses) . '"' : '') . (!empty($colId) ? ' id="' . e($colId) . '"' : '') . '>';
                
                foreach ($col['modules'] as $module) {
                    $modId = $module['id'] ?? '';
                    $data = $module['data'] ?? [];
                    $moduleData = $data;
                    $moduleClass = $module['settings']['class'] ?? '';
                    // Тип приходит из rows_json: в путь include пускаем только валидный ID.
                    $moduleType = $module['type'] ?? '';
                    $moduleType = is_string($moduleType) && isValidId($moduleType) ? $moduleType : '';
                    $moduleFile = $moduleType !== '' ? override_path('modules/' . $moduleType . '.php') : '';
                    
                    echo '<div' . (!empty($moduleClass) ? ' class="' . e($moduleClass) . '"' : '') . (!empty($modId) ? ' id="' . e($modId) . '"' : '') . '>';
                    if ($moduleType !== '' && file_exists($moduleFile)) {
                        include $moduleFile;
                    } else {
                        echo '<!-- Модуль ' . e($moduleType) . ' не найден -->';
                    }
                    echo '</div>';
                }
                
                echo '</div>';
            } else {
                echo '<div class="flex flex-wrap">';
                foreach ($row['columns'] as $col) {
                    $colId = $col['id'] ?? '';
                    $widthClass = $col['width_class'] ?? 'w-full';
                    $colClass = $col['settings']['class'] ?? '';
                    
                    $colClasses = trim($widthClass . ' ' . $colClass);
                    echo '<div' . (!empty($colClasses) ? ' class="' . e($colClasses) . '"' : '') . (!empty($colId) ? ' id="' . e($colId) . '"' : '') . '>';
                    
                    foreach ($col['modules'] as $module) {
                        $modId = $module['id'] ?? '';
                        $data = $module['data'] ?? [];
                        $moduleData = $data;
                        $moduleClass = $module['settings']['class'] ?? '';
                        // Тип приходит из rows_json: в путь include пускаем только валидный ID.
                        $moduleType = $module['type'] ?? '';
                        $moduleType = is_string($moduleType) && isValidId($moduleType) ? $moduleType : '';
                        $moduleFile = $moduleType !== '' ? override_path('modules/' . $moduleType . '.php') : '';
                        
                        echo '<div' . (!empty($moduleClass) ? ' class="' . e($moduleClass) . '"' : '') . (!empty($modId) ? ' id="' . e($modId) . '"' : '') . '>';
                        if ($moduleType !== '' && file_exists($moduleFile)) {
                            include $moduleFile;
                        } else {
                            echo '<!-- Модуль ' . e($moduleType) . ' не найден -->';
                        }
                        echo '</div>';
                    }
                    
                    echo '</div>';
                }
                echo '</div>';
            }
            
            echo '</section>';
        }
        
        if (!empty($zoneClass)) {
            echo '</div>';
        }
        
        // Закрываем flex-контейнер после последней flex-зоны
        if ($isFlexZone && $flexOpen) {
            $currentIndex = array_search($zoneName, array_keys($allZones));
            $hasMoreFlex = false;
            $zoneKeys = array_keys($allZones);
            for ($i = $currentIndex + 1; $i < count($zoneKeys); $i++) {
                if (in_array($zoneKeys[$i], $flexZones) && isset($zonesWithContent[$zoneKeys[$i]])) {
                    $hasMoreFlex = true;
                    break;
                }
            }
            if (!$hasMoreFlex) {
                echo '</div>';
                $flexOpen = false;
            }
        }
    }
    
    if ($flexOpen) {
        echo '</div>';
    }
}

if ($showFooter) {
    $footerVariant = $settings['footer_variant'] ?? 'default';
    // Вариант подставляется в путь include — только валидный ID существующего
    // каталога (ядро или data/overrides/).
    if (!is_string($footerVariant) || !isValidId($footerVariant)
        || !override_dir_exists('templates/footers/' . $footerVariant)) {
        $footerVariant = 'default';
    }
    $footerFile = override_path('templates/footers/' . $footerVariant . '/footer.php');

    // Прижимаем футер к низу экрана, если контента мало: body — flex-колонка.
    echo '<div class="mt-auto">';
    if (file_exists($footerFile)) {
        include $footerFile;
    } else {
        include APP_ROOT . '/includes/footer.php';
    }
    echo '</div>';
}