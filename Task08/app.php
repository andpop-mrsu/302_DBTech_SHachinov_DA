<?php
require __DIR__ . '/database.php';

session_start();
$_SESSION['token'] ??= bin2hex(random_bytes(24));

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fullName(array $person): string
{
    return trim($person['last_name'] . ' ' . $person['first_name'] . ' ' . $person['middle_name']);
}

function shortDate(string $date): string
{
    return implode('.', array_reverse(explode('-', $date)));
}

function checkDateValue(string $value): void
{
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
        throw new DomainException('Укажите дату в формате ГГГГ-ММ-ДД.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new DomainException('Укажите существующую дату.');
    }
}

function checkTimeValue(string $value): void
{
    if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $value)) {
        throw new DomainException('Проверьте время. Используйте формат ЧЧ:ММ.');
    }
}

function kopecks(string $price): int
{
    if (!preg_match('/^([0-9]{1,9})(?:[.,]([0-9]{1,2}))?$/D', $price, $parts)) {
        throw new DomainException('Введите стоимость в рублях с точностью до копейки.');
    }
    return (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
}

function dbMessage(PDOException $e): string
{
    $message = $e->getMessage();
    foreach (['Смена вне периода работы врача', 'За пределами смены остаются приёмы',
              'Есть приёмы за пределами периода работы врача'] as $reason) {
        if (str_contains($message, $reason)) {
            return $reason . '.';
        }
    }
    if (str_contains($message, 'UNIQUE constraint failed: shifts')) {
        return 'На этот день уже есть смена. Измените её часы в графике.';
    }
    if (str_contains($message, 'Время вне графика')) {
        return 'Приём выходит за пределы смены или врач либо пациент уже занят.';
    }
    if (str_contains($message, 'FOREIGN KEY')) {
        return 'Проверьте связанные записи и выбранную смену.';
    }
    error_log($message);
    return 'Не удалось сохранить изменения. Обновите страницу и повторите попытку.';
}

$section = $_GET['section'] ?? 'doctors';
$action = $_GET['action'] ?? 'list';
$doctorId = filter_input(INPUT_GET, 'doctor', FILTER_VALIDATE_INT) ?: 0;
$key = $_GET['key'] ?? '';
$archive = isset($_GET['archive']);
$titles = ['doctors' => 'Врачи клиники', 'shifts' => 'График', 'services' => 'Оказанные услуги'];
$error = '';
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$doctor = $record = null;
$back = 'index.php';

try {
    if (!in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true) ||
        !is_string($section) || !isset($titles[$section]) ||
        ($action === 'restore' && $section !== 'doctors') ||
        ($archive && ($section !== 'doctors' || $action !== 'list')) ||
        !in_array($action, ['list','add','edit','delete','restore'], true)) {
        throw new DomainException('Страница не найдена.');
    }
    $title = $archive ? 'Архив врачей' : $titles[$section];
    if ($section !== 'doctors' || in_array($action, ['edit','delete','restore'], true)) {
        $doctor = doctorById($doctorId);
        if ((bool)$doctor['is_archived'] !== ($action === 'restore')) {
            throw new DomainException('Откройте актуальный список врачей.');
        }
    }
    if ($section === 'doctors') {
        if ($action === 'list') {
            $rows = doctors($archive);
        }
        $record = $doctor;
    } else {
        $back = "index.php?section=$section&doctor=$doctorId";
        $rows = $section === 'shifts' ? shifts($doctorId) : performedServices($doctorId);
        if ($action === 'edit' || $action === 'delete') {
            $column = $section === 'shifts' ? 'work_date' : 'id';
            foreach ($rows as $item) {
                if ((string)$item[$column] === $key) {
                    $record = $item;
                    break;
                }
            }
            if (!$record) {
                throw new DomainException('Запись не найдена у этого врача.');
            }
        }
    }

    $form = $record ?? [];
    if ($action === 'add' || $action === 'edit') {
        if ($section === 'doctors') {
            $specialties = queryDb('SELECT * FROM specialties ORDER BY name')->fetchAll();
            $form += ['last_name'=>'', 'first_name'=>'', 'middle_name'=>'', 'specialty_id'=>'',
                      'salary_percent'=>30, 'hired_on'=>date('Y-m-d'), 'dismissed_on'=>''];
        } elseif ($section === 'shifts') {
            $form += ['work_date'=>'', 'start_time'=>'09:00', 'end_time'=>'17:00'];
        } else {
            $schedule = shifts($doctorId);
            $patients = queryDb('SELECT * FROM patients ORDER BY last_name, first_name')->fetchAll();
            $services = queryDb('SELECT * FROM services ORDER BY name')->fetchAll();
            $form += ['patient_id'=>'', 'service_id'=>'', 'work_date'=>'', 'start_time'=>''];
            $form['price'] = $record ? number_format($record['price_kopecks'] / 100, 2, '.', '') : '';
        }
    }
} catch (DomainException $e) {
    http_response_code(404);
    $title = 'Страница недоступна';
    $error = $e->getMessage();
    $action = 'error';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($action, ['list', 'error'], true)) {
    try {
        if (!is_string($_POST['token'] ?? null) || !hash_equals($_SESSION['token'], $_POST['token'])) {
            throw new DomainException('Форма устарела. Обновите страницу.');
        }
        foreach ($form as $field => $value) {
            if (isset($_POST[$field]) && is_string($_POST[$field])) {
                $form[$field] = trim($_POST[$field]);
            }
        }
        $db->beginTransaction();
        if ($action === 'restore' && $section === 'doctors') {
            queryDb('UPDATE doctors SET is_archived = 0 WHERE employee_id = ?', [$doctorId]);
            $message = 'Врач восстановлен.';
        } elseif ($action === 'delete') {
            if ($section === 'doctors') {
                $message = deleteDoctor($doctor);
            } elseif ($section === 'shifts') {
                if ($record['bookings']) {
                    throw new DomainException('Нельзя удалить смену с записями на приём.');
                }
                queryDb('DELETE FROM shifts WHERE doctor_id=? AND work_date=?', [$doctorId, $key]);
                $message = 'Смена удалена.';
            } else {
                queryDb('DELETE FROM performed_services WHERE appointment_id=?', [$key]);
                if (isset($_POST['remove_booking'])) {
                    queryDb('DELETE FROM appointments WHERE doctor_id=? AND id=?', [$doctorId, $key]);
                }
                $message = 'Оказанная услуга удалена.';
            }
        } elseif ($action === 'add' || $action === 'edit') {
            if ($section === 'doctors') {
                saveDoctor($doctor, $form);
            } elseif ($section === 'shifts') {
                saveShift($doctorId, $record, $form);
            } else {
                saveService($doctor, $record, $form);
            }
            $message = $action === 'add' ? 'Запись добавлена.' : 'Изменения сохранены.';
        } else {
            throw new DomainException('Недоступное действие.');
        }
        $db->commit();
        $_SESSION['notice'] = $message;
        header('Location: ' . $back, true, 303);
        exit;
    } catch (DomainException | PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = $e instanceof PDOException ? dbMessage($e) : $e->getMessage();
    }
}
