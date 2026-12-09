<?php
/**
 * Эндпоинт отправки писем из модулей (contacts, lead-form, quiz).
 *
 * Транспорт и SMTP-настройки живут в `config/core/mail.php`; здесь только
 * проверка CSRF, разбор полей формы, сборка письма и JSON-ответ. Формат
 * ответа прежний: `{status, head, message}`.
 */

header('Content-Type: application/json');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$response = ['status' => '', 'head' => '', 'message' => ''];

require_once __DIR__ . '/../config/core/security.php';
require_once __DIR__ . '/../config/core/mail.php';
require_once __DIR__ . '/../config/core/hooks.php';
require_once __DIR__ . '/../config/core/leads.php';

cms_session_start();

/**
 * Проверяет и учитывает отправку письма с IP: не больше 3 за 10 минут.
 *
 * Отметки времени хранятся в config/data/mailer_rate.json (каталог закрыт
 * .htaccess). Старые записи вычищаются при каждом вызове.
 *
 * @param string $ip IP посетителя
 * @return bool true — лимит исчерпан
 */
function mailer_rate_limited(string $ip): bool {
    $path   = APP_ROOT . '/config/data/mailer_rate.json';
    $now    = time();
    $window = 600;
    $limit  = 3;

    $data = [];
    if (is_file($path)) {
        $decoded = json_decode((string)@file_get_contents($path), true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    // Чистим старые отметки по всем IP, чтобы файл не разрастался.
    foreach ($data as $key => $times) {
        if (!is_array($times)) {
            unset($data[$key]);
            continue;
        }
        $fresh = [];
        foreach ($times as $ts) {
            if ((int)$ts > $now - $window) {
                $fresh[] = (int)$ts;
            }
        }
        if (empty($fresh)) {
            unset($data[$key]);
        } else {
            $data[$key] = $fresh;
        }
    }

    $key   = $ip !== '' ? $ip : 'unknown';
    $times = $data[$key] ?? [];

    if (count($times) >= $limit) {
        return true;
    }

    $times[] = $now;
    $data[$key] = $times;

    safeFileWrite($path, json_encode($data, JSON_UNESCAPED_UNICODE));

    return false;
}

/**
 * Дополнительные поля заявки для инбокса: ответы квиза и тип питомца.
 *
 * @param string $module  Модуль формы
 * @param string $answers JSON с ответами квиза
 * @param string $petType Тип питомца (модуль contacts)
 * @return array Плоский набор пар «вопрос => ответ»
 */
function mailer_lead_extra(string $module, string $answers, string $petType): array {
    $extra = [];

    if ($module === 'contacts' && $petType !== '') {
        $extra['Тип питомца'] = $petType;
    }

    if ($module === 'quiz' && $answers !== '') {
        $decoded = json_decode($answers, true);
        if (is_array($decoded)) {
            foreach ($decoded as $question => $answer) {
                $label = str_replace('q', 'Вопрос ', (string)$question);
                $extra[$label] = is_array($answer) ? implode(', ', $answer) : (string)$answer;
            }
        }
    }

    return $extra;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    $response['status'] = 'error';
    $response['head'] = 'Ошибка безопасности!';
    $response['message'] = 'Произошла ошибка при проверке токена безопасности. Попробуйте позже.';
    die(json_encode($response));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Определяем модуль
    $module = trim($_POST['module'] ?? 'contacts');
    $moduleTitle = trim($_POST['module_title'] ?? '');

    // Белый список модулей: неизвестное значение отклоняем.
    if (!in_array($module, ['contacts', 'lead-form', 'quiz'], true)) {
        echo json_encode([
            'status'  => 'error',
            'head'    => 'Ошибка',
            'message' => 'Неизвестный модуль формы.',
        ]);
        exit;
    }

    // Honeypot: скрытое поле заполняют только боты. Отвечаем как при успехе,
    // чтобы не подсказывать, что сработала защита.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        echo json_encode([
            'status'  => 'success',
            'head'    => 'Спасибо за обращение!',
            'message' => 'Ваше обращение успешно отправлено.',
        ]);
        exit;
    }

    // Окно заполнения: метку ставит скрипт при загрузке формы. Прямой POST
    // бота без JS оставляет opened_at = 0.
    $openedAt = (int)($_POST['opened_at'] ?? 0);
    $elapsed  = time() - $openedAt;
    if ($openedAt <= 0 || $elapsed < 2 || $elapsed > 3600) {
        echo json_encode([
            'status'  => 'error',
            'head'    => 'Форма устарела',
            'message' => 'Обновите страницу и попробуйте снова.',
        ]);
        exit;
    }

    // Общие поля
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $message = trim($_POST['message'] ?? '');

    // Для модуля contacts
    $petType = trim($_POST['pet_type'] ?? '');
    $successMessage = trim($_POST['success_message'] ?? '');

    // Для модуля quiz
    $answers = $_POST['answers'] ?? '';
    $quizTitle = trim($_POST['title'] ?? '');

    // Получаем список обязательных полей
    $requiredFields = json_decode($_POST['required_fields'] ?? '[]', true);
    $errors = [];

    if (!empty($requiredFields)) {
        foreach ($requiredFields as $field) {
            if (empty(trim($_POST[$field] ?? ''))) {
                $errors[] = $field;
            }
        }
    } else {
        // Если required_fields не передан — проверяем только для модулей, где email обязателен
        if ($module === 'contacts' || $module === 'lead-form') {
            if (empty($email)) $errors[] = 'email';
        }
    }

    if (!empty($errors)) {
        echo json_encode([
            'status' => 'error',
            'head' => 'Ошибка валидации',
            'message' => 'Заполните обязательные поля: ' . implode(', ', $errors)
        ]);
        exit;
    }

    $siteName = mail_site_name();

    $body = '';
    $subject = '';

    switch ($module) {
        case 'quiz':
            $subject = 'Новая заявка с квиза ' . $siteName . (!empty($quizTitle) ? ' - ' . $quizTitle : '');
            $body = '<h2>Заявка с квиза ' . $siteName . '</h2>';
            if (!empty($quizTitle)) $body .= '<h3>' . htmlspecialchars($quizTitle) . '</h3>';
            $body .= '<hr>';
            if (!empty($name)) $body .= '<p><strong>Имя:</strong> ' . htmlspecialchars($name) . '</p>';
            if (!empty($email)) $body .= '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>';
            if (!empty($phone)) $body .= '<p><strong>Телефон:</strong> ' . htmlspecialchars($phone) . '</p>';
            if (!empty($answers)) {
                $answersData = json_decode($answers, true);
                if (is_array($answersData) && !empty($answersData)) {
                    $body .= '<hr><h3>Ответы на квиз:</h3>';
                    foreach ($answersData as $q => $a) {
                        $label = str_replace('q', 'Вопрос ', $q);
                        $value = is_array($a) ? implode(', ', $a) : $a;
                        $body .= '<p><strong>' . htmlspecialchars($label) . ':</strong> ' . htmlspecialchars($value) . '</p>';
                    }
                }
            }
            if (!empty($message)) {
                $body .= '<hr><p><strong>Дополнительная информация:</strong><br>' . nl2br(htmlspecialchars($message)) . '</p>';
            }
            break;

        case 'contacts':
            $subject = 'Новое сообщение с сайта ' . $siteName . (!empty($moduleTitle) ? ' - ' . $moduleTitle : ' - Контактная форма');
            $body = '<h2>Сообщение с сайта ' . $siteName . '</h2>';
            if (!empty($moduleTitle)) $body .= '<h3>' . htmlspecialchars($moduleTitle) . '</h3>';
            $body .= '<hr>';
            if (!empty($name)) $body .= '<p><strong>Имя:</strong> ' . htmlspecialchars($name) . '</p>';
            if (!empty($email)) $body .= '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>';
            if (!empty($phone)) $body .= '<p><strong>Телефон:</strong> ' . htmlspecialchars($phone) . '</p>';
            if (!empty($petType)) $body .= '<p><strong>Тип питомца:</strong> ' . htmlspecialchars($petType) . '</p>';
            if (!empty($message)) $body .= '<p><strong>Сообщение:</strong><br>' . nl2br(htmlspecialchars($message)) . '</p>';
            break;

        case 'lead-form':
        default:
            $subject = 'Новое сообщение с сайта ' . $siteName . (!empty($moduleTitle) ? ' - ' . $moduleTitle : ' - Форма захвата лидов');
            $body = '<h2>Сообщение с сайта ' . $siteName . '</h2>';
            if (!empty($moduleTitle)) $body .= '<h3>' . htmlspecialchars($moduleTitle) . '</h3>';
            $body .= '<hr>';
            if (!empty($name)) $body .= '<p><strong>Имя:</strong> ' . htmlspecialchars($name) . '</p>';
            if (!empty($email)) $body .= '<p><strong>Email:</strong> ' . htmlspecialchars($email) . '</p>';
            if (!empty($phone)) $body .= '<p><strong>Телефон:</strong> ' . htmlspecialchars($phone) . '</p>';
            if (!empty($message)) $body .= '<p><strong>Сообщение:</strong><br>' . nl2br(htmlspecialchars($message)) . '</p>';
            break;
    }

    // Лимит по IP: 3 письма за 10 минут. Считаем только заявки, прошедшие
    // валидацию: опечатка в поле не должна блокировать посетителя на 10 минут.
    if (mailer_rate_limited((string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
        http_response_code(429);
        echo json_encode([
            'status'  => 'error',
            'head'    => 'Слишком часто',
            'message' => 'Слишком много обращений. Попробуйте позже.',
        ]);
        exit;
    }

    // Заявка сохраняется до отправки письма: при сбое SMTP обращение остаётся
    // в инбоксе, а результат отправки дописывается в ту же запись.
    $leadId = lead_store([
        'source'     => $module,
        'form_title' => $module === 'quiz' && $quizTitle !== '' ? $quizTitle : $moduleTitle,
        'name'       => $name,
        'email'      => $email,
        'phone'      => $phone,
        'message'    => $message,
        'extra'      => mailer_lead_extra($module, $answers, $petType),
        'page'       => lead_request_page(),
        'ip'         => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
    ]);

    $result = send_site_mail($subject, $body, $email, $name);

    if ($leadId !== null) {
        lead_set_mail($leadId, !empty($result['success']), (string)($result['error'] ?? ''));
    }

    if ($result['success']) {
        $response['status'] = 'success';
        $response['head'] = 'Спасибо за обращение!';
        $response['message'] = !empty($successMessage)
            ? $successMessage
            : 'Ваше обращение успешно отправлено. Эксперты компании ' . $siteName . ' свяжутся с вами в ближайшее время.';
    } else {
        // Причина остаётся в админке и журнале, посетителю — понятный текст.
        $response['status'] = 'error';
        $response['head'] = 'Не удалось отправить';
        $response['message'] = 'Сообщение не отправлено. Попробуйте позже или свяжитесь с нами по телефону.';
    }
} else {
    $response['status'] = 'error';
    $response['message'] = 'Неверный метод запроса.';
}

echo json_encode($response);