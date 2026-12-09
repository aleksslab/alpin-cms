<?php
/**
 * Заявки с сайта: сохранение и чтение.
 *
 * Единое хранилище для форм сайта (`contacts`, `lead-form`, `quiz`) и плагинов
 * (`callback`). Заявка пишется до отправки письма: сбой SMTP больше не теряет
 * обращение. Файлы лежат в `data/leads/{id}.json`, каталог закрыт общим
 * `data/.htaccess`. Интерфейс инбокса — в плагине `leads`.
 */

if (!defined('APP_ROOT')) {
    die('Доступ запрещён');
}

/**
 * Каталог заявок.
 *
 * @return string
 */
function leads_dir(): string {
    // leads.php подключается и напрямую (includes/mailer.php), где DATA_DIR
    // ещё не определена — берём путь от корня сайта.
    $base = defined('DATA_DIR') ? DATA_DIR : APP_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR;

    return $base . 'leads' . DIRECTORY_SEPARATOR;
}

/**
 * Статусы заявки.
 *
 * @return array [ключ => подпись]
 */
function lead_statuses(): array {
    return [
        'new'         => 'Новая',
        'in_progress' => 'В работе',
        'closed'      => 'Закрыта',
    ];
}

/**
 * Источники заявок.
 *
 * @return array [ключ => подпись]
 */
function lead_sources(): array {
    return [
        'contacts'  => 'Контактная форма',
        'lead-form' => 'Форма захвата',
        'quiz'      => 'Квиз',
        'callback'  => 'Обратный звонок',
        'other'     => 'Другое',
    ];
}

/**
 * Создаёт каталог заявок при необходимости.
 *
 * @return bool true, если каталог существует и доступен для записи
 */
function leads_ensure_dir(): bool {
    $dir = leads_dir();

    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }

    return is_writable($dir);
}

/**
 * Обрезает текст до лимита символов.
 *
 * @param string $text  Текст
 * @param int    $limit Максимум символов
 * @return string
 */
function lead_cut(string $text, int $limit): string {
    $text = trim($text);

    if ($text === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $limit, 'UTF-8');
    }

    return substr($text, 0, $limit);
}

/**
 * Нормализует поля заявки: обрезает длины, убирает теги, проверяет значения.
 *
 * @param array $lead Исходные данные
 * @return array Готовая к записи заявка без id, created_at и служебных полей
 */
function lead_normalize(array $lead): array {
    $sources = lead_sources();
    $statuses = lead_statuses();

    $source = (string)($lead['source'] ?? 'other');
    if (!isset($sources[$source])) {
        $source = 'other';
    }

    $status = (string)($lead['status'] ?? 'new');
    if (!isset($statuses[$status])) {
        $status = 'new';
    }

    $extra = $lead['extra'] ?? [];
    if (!is_array($extra)) {
        $extra = [];
    }

    // Ответы квиза и прочие вложенные данные — плоские строки и массивы строк.
    $cleanExtra = [];
    foreach ($extra as $key => $value) {
        $key = lead_cut((string)$key, 60);
        if ($key === '') {
            continue;
        }

        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                if (is_scalar($item)) {
                    $items[] = lead_cut(strip_tags((string)$item), 300);
                }
            }
            $cleanExtra[$key] = array_values(array_filter($items, function($item) {
                return $item !== '';
            }));
        } elseif (is_scalar($value)) {
            $cleanExtra[$key] = lead_cut(strip_tags((string)$value), 300);
        }
    }

    return [
        'source'     => $source,
        'form_title' => lead_cut(strip_tags((string)($lead['form_title'] ?? '')), 160),
        'page'       => lead_cut((string)($lead['page'] ?? ''), 255),
        'name'       => lead_cut(strip_tags((string)($lead['name'] ?? '')), 120),
        'email'      => lead_cut((string)($lead['email'] ?? ''), 120),
        'phone'      => lead_cut((string)($lead['phone'] ?? ''), 40),
        'message'    => lead_cut(strip_tags((string)($lead['message'] ?? '')), 5000),
        'extra'      => $cleanExtra,
        'ip'         => lead_cut((string)($lead['ip'] ?? ''), 45),
        'user_agent' => lead_cut((string)($lead['user_agent'] ?? ''), 255),
        'status'     => $status,
        'note'       => lead_cut((string)($lead['note'] ?? ''), 1000),
    ];
}

/**
 * Проверяет формат ID заявки.
 *
 * @param string $id Идентификатор
 * @return bool
 */
function lead_is_valid_id(string $id): bool {
    return (bool)preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}$/', $id);
}

/**
 * Путь к файлу заявки.
 *
 * @param string $id Идентификатор
 * @return string Путь или пустая строка для невалидного ID
 */
function lead_path(string $id): string {
    if (!lead_is_valid_id($id)) {
        return '';
    }

    return leads_dir() . $id . '.json';
}

/**
 * Сохраняет заявку.
 *
 * @param array $lead Данные заявки (source, name, email, phone, message, extra, page, ip)
 * @return string|null ID заявки или null при ошибке записи
 */
function lead_store(array $lead): ?string {
    if (!leads_ensure_dir()) {
        return null;
    }

    $data = lead_normalize($lead);

    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
    $data['id'] = $id;
    // created_at можно передать при импорте старых заявок.
    $data['created_at'] = !empty($lead['created_at']) && (int)$lead['created_at'] > 0
        ? (int)$lead['created_at']
        : time();
    $data['mail'] = is_array($lead['mail'] ?? null) ? $lead['mail'] : ['sent' => false, 'error' => '', 'at' => 0];

    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false || !safeFileWrite(lead_path($id), $json)) {
        return null;
    }

    do_action('lead_stored', $data);

    return $id;
}

/**
 * Читает заявку по ID.
 *
 * @param string $id Идентификатор
 * @return array|null
 */
function lead_get(string $id): ?array {
    $path = lead_path($id);
    if ($path === '' || !is_file($path)) {
        return null;
    }

    $data = json_decode((string)@file_get_contents($path), true);
    if (!is_array($data) || ($data['id'] ?? '') !== $id) {
        return null;
    }

    return $data;
}

/**
 * Перезаписывает заявку целиком.
 *
 * @param array $lead Данные заявки с id
 * @return bool
 */
function lead_save(array $lead): bool {
    $id = (string)($lead['id'] ?? '');
    $path = lead_path($id);
    if ($path === '') {
        return false;
    }

    $json = json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

    return $json !== false && safeFileWrite($path, $json);
}

/**
 * Обновляет статус и/или заметку заявки.
 *
 * @param string $id     Идентификатор
 * @param array  $patch  Поля: status, note
 * @return bool
 */
function lead_update(string $id, array $patch): bool {
    $lead = lead_get($id);
    if ($lead === null) {
        return false;
    }

    if (isset($patch['status'])) {
        $statuses = lead_statuses();
        $status = (string)$patch['status'];
        if (!isset($statuses[$status])) {
            return false;
        }
        $lead['status'] = $status;
    }

    if (isset($patch['note'])) {
        $lead['note'] = lead_cut((string)$patch['note'], 1000);
    }

    $lead['updated_at'] = time();

    if (!lead_save($lead)) {
        return false;
    }

    do_action('lead_updated', $lead);

    return true;
}

/**
 * Записывает результат отправки письма в заявку.
 *
 * @param string $id     Идентификатор
 * @param bool   $sent   Письмо отправлено
 * @param string $error  Ошибка SMTP
 * @return bool
 */
function lead_set_mail(string $id, bool $sent, string $error = ''): bool {
    $lead = lead_get($id);
    if ($lead === null) {
        return false;
    }

    $lead['mail'] = [
        'sent'  => $sent,
        'error' => lead_cut($error, 500),
        'at'    => time(),
    ];

    return lead_save($lead);
}

/**
 * Удаляет заявку.
 *
 * @param string $id Идентификатор
 * @return bool
 */
function lead_delete(string $id): bool {
    $path = lead_path($id);
    if ($path === '' || !is_file($path)) {
        return false;
    }

    $deleted = @unlink($path);
    if ($deleted) {
        do_action('lead_deleted', $id);
    }

    return $deleted;
}

/**
 * Все заявки, новые сверху.
 *
 * @return array Список заявок
 */
function lead_all(): array {
    $dir = leads_dir();
    if (!is_dir($dir)) {
        return [];
    }

    $items = [];

    foreach (glob($dir . '*.json') as $file) {
        $id = basename($file, '.json');
        if (!lead_is_valid_id($id)) {
            continue;
        }

        $data = json_decode((string)@file_get_contents($file), true);
        if (!is_array($data)) {
            continue;
        }

        $data['id'] = $id;
        $items[] = $data;
    }

    usort($items, function($a, $b) {
        return (int)($b['created_at'] ?? 0) <=> (int)($a['created_at'] ?? 0);
    });

    return $items;
}

/**
 * Сколько заявок с этого IP пришло за указанное окно.
 *
 * Нужна обработчикам форм для лимита отправок: заявки хранятся в одном месте,
 * отдельный файл отметок не требуется.
 *
 * @param string $ip      IP посетителя
 * @param int    $seconds Окно в секундах
 * @return int
 */
function lead_count_recent(string $ip, int $seconds): int {
    if ($ip === '') {
        return 0;
    }

    $minTs = time() - max(1, $seconds);
    $dir = leads_dir();
    if (!is_dir($dir)) {
        return 0;
    }

    $count = 0;

    foreach (glob($dir . '*.json') as $file) {
        // Отсекаем по времени изменения файла: читаем только свежие заявки.
        if ((int)@filemtime($file) < $minTs) {
            continue;
        }

        $lead = json_decode((string)@file_get_contents($file), true);
        if (!is_array($lead)) {
            continue;
        }

        if (($lead['ip'] ?? '') === $ip && (int)($lead['created_at'] ?? 0) >= $minTs) {
            $count++;
        }
    }

    return $count;
}

/**
 * Страница, с которой пришла заявка (по referer).
 *
 * @return string Путь без query-строки
 */
function lead_request_page(): string {
    $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
    $path = $referer !== '' ? (string)parse_url($referer, PHP_URL_PATH) : '';

    if ($path === '') {
        return '';
    }

    return lead_cut((string)preg_replace('/[^\w\-\/.]/', '', $path), 255);
}
