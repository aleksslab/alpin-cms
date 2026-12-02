<?php
/**
 * Поиск по админке (Ctrl+K): страницы и вкладки.
 *
 * Логика только читает данные: страницы из data/pages/, вкладки из
 * get_admin_tabs(). Настройки, плагины и модули не индексируются.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещен');
}

// В AJAX-запросе admin_menu.php ещё не подключён — вкладки берём отсюда.
require_once __DIR__ . '/admin_menu.php';

/**
 * Приводит строку к виду для сравнения: обрезает пробелы и нижний регистр.
 *
 * @param string $value Исходная строка
 * @return string
 */
function admin_search_normalize(string $value): string {
    $value = trim($value);

    return mb_strtolower($value, 'UTF-8');
}

/**
 * Оценивает совпадение запроса с набором полей.
 *
 * Чем меньше балл, тем выше результат: точное совпадение — 0,
 * начало строки — 1, вхождение внутри — 10.
 *
 * @param string $needle Нормализованный запрос
 * @param array $fields Поля для сравнения
 * @return int|null Балл или null, если совпадений нет
 */
function admin_search_score(string $needle, array $fields): ?int {
    $best = null;

    foreach ($fields as $field) {
        $value = admin_search_normalize((string)$field);

        if ($value === '') {
            continue;
        }

        if ($value === $needle) {
            $score = 0;
        } elseif (strpos($value, $needle) === 0) {
            $score = 1;
        } elseif (strpos($value, $needle) !== false) {
            $score = 10;
        } else {
            continue;
        }

        if ($best === null || $score < $best) {
            $best = $score;
        }
    }

    return $best;
}

/**
 * Ищет страницы и вкладки админки по запросу.
 *
 * @param string $query Строка поиска
 * @param int $limit Максимальное число результатов
 * @return array Список элементов: type, title, subtitle, url, icon, status
 */
function admin_search_items(string $query, int $limit = 12): array {
    $needle = admin_search_normalize($query);

    if ($needle === '' || $limit < 1) {
        return [];
    }

    $items = [];

    // --- СТРАНИЦЫ ---
    if (function_exists('getPagesList')) {
        foreach (getPagesList() as $page) {
            $id = (string)($page['id'] ?? '');
            $title = (string)($page['title'] ?? '');
            $slug = (string)($page['slug'] ?? '');
            $status = (string)($page['status'] ?? 'draft');

            if ($id === '') {
                continue;
            }

            $score = admin_search_score($needle, [$title, $slug, $id]);

            if ($score === null) {
                continue;
            }

            $displayTitle = $title !== '' ? $title : $id;
            $subtitle = '/' . ($slug !== '' ? $slug : $id);

            if ($id !== $slug) {
                $subtitle .= ' · ' . $id;
            }

            $items[] = [
                'type'         => 'page',
                'title'        => $displayTitle,
                'subtitle'     => $subtitle,
                'url'          => 'index.php?tab=pages&action=edit&id=' . urlencode($id),
                'icon'         => 'icon-file-text',
                'status'       => $status,
                '_score'       => $score,
                '_type'        => 0,
                '_sort_title'  => admin_search_normalize($displayTitle),
            ];
        }
    }

    // --- ВКЛАДКИ ---
    if (function_exists('get_admin_tabs')) {
        $tabs = get_admin_tabs();

        foreach (($tabs['all'] ?? []) as $tab) {
            $id = (string)($tab['id'] ?? '');
            $title = (string)($tab['title'] ?? '');

            if ($id === '' || $title === '') {
                continue;
            }

            $score = admin_search_score($needle, [$title, $id]);

            if ($score === null) {
                continue;
            }

            $items[] = [
                'type'         => 'tab',
                'title'        => $title,
                'subtitle'     => 'Вкладка админки',
                'url'          => 'index.php?tab=' . urlencode($id),
                'icon'         => is_string($tab['icon'] ?? null) ? $tab['icon'] : 'icon-square',
                'status'       => '',
                '_score'       => $score,
                '_type'        => 1,
                '_sort_title'  => admin_search_normalize($title),
            ];
        }
    }

    usort($items, function (array $a, array $b): int {
        if ($a['_score'] !== $b['_score']) {
            return $a['_score'] <=> $b['_score'];
        }

        if ($a['_type'] !== $b['_type']) {
            return $a['_type'] <=> $b['_type'];
        }

        return strcmp($a['_sort_title'], $b['_sort_title']);
    });

    $items = array_slice($items, 0, $limit);

    // Служебные поля наружу не отдаём.
    foreach ($items as &$item) {
        unset($item['_score'], $item['_type'], $item['_sort_title']);
    }
    unset($item);

    return $items;
}

/**
 * Обрабатывает AJAX-запрос поиска и отдаёт JSON.
 *
 * @return void
 */
function handle_admin_search(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');

    if (empty($_SESSION['admin_auth'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'items' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $query = trim((string)($_GET['q'] ?? ''));

    // Защита от гигантских запросов: больше 100 символов не ищем.
    $query = mb_substr($query, 0, 100, 'UTF-8');

    if ($query === '') {
        echo json_encode(['ok' => true, 'items' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $items = admin_search_items($query);

    echo json_encode(
        ['ok' => true, 'items' => $items],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}
