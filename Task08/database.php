<?php
$db = new PDO('sqlite:' . __DIR__ . '/data/clinic.db', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);
queryDb('PRAGMA foreign_keys = ON');

function queryDb(string $sql, array $params = []): PDOStatement
{
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

// SQLite NOCASE не учитывает регистр кириллицы. Сортируем фамилии по русскому алфавиту.
function sortName(string $name): string
{
    $upper = preg_split('//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY);
    $lower = preg_split('//u', 'абвгдеежзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY);
    return strtolower(strtr($name, array_combine($upper, $lower) + ['ё' => 'е']));
}

function doctors(bool $archive): array
{
    $rows = queryDb('SELECT e.*, s.name AS specialty
        FROM employees e JOIN doctors d ON d.employee_id = e.id
        JOIN specialties s ON s.id = d.specialty_id WHERE d.is_archived = ?', [(int)$archive])->fetchAll();
    usort($rows, fn($a, $b) => strcmp(sortName(fullName($a)), sortName(fullName($b))));
    return $rows;
}

function doctorById(int $id): array
{
    $doctor = queryDb('SELECT e.*, d.specialty_id, d.salary_percent, d.is_archived, s.name AS specialty,
        EXISTS(SELECT 1 FROM shifts WHERE doctor_id = e.id) AS has_shifts
        FROM employees e JOIN doctors d ON e.id = d.employee_id
        JOIN specialties s ON s.id = d.specialty_id WHERE e.id = ?', [$id])->fetch();
    if (!$doctor) {
        throw new DomainException('Врач не найден.');
    }
    return $doctor;
}

function shifts(int $doctorId): array
{
    return queryDb('SELECT s.*, (SELECT count(*) FROM appointments a
        WHERE a.doctor_id = s.doctor_id AND a.work_date = s.work_date) AS bookings
        FROM shifts s WHERE doctor_id = ? ORDER BY work_date DESC', [$doctorId])->fetchAll();
}

function performedServices(int $doctorId): array
{
    return queryDb("SELECT a.*, ps.price_kopecks, ps.salary_percent, s.name AS service,
        p.last_name || ' ' || p.first_name AS patient
        FROM performed_services ps JOIN appointments a ON ps.appointment_id = a.id
        JOIN services s ON s.id = a.service_id JOIN patients p ON p.id = a.patient_id
        WHERE a.doctor_id = ? ORDER BY a.work_date DESC, a.start_time DESC", [$doctorId])->fetchAll();
}

function saveDoctor(?array $doctor, array $form): void
{
    global $db;
    $names = [$form['last_name'], $form['first_name'], $form['middle_name'] ?: null];
    if ($names[0] === '' || $names[1] === '') {
        throw new DomainException('Введите фамилию и имя врача.');
    }
    checkDateValue($form['hired_on']);
    if ($form['dismissed_on'] !== '') {
        checkDateValue($form['dismissed_on']);
        if ($form['dismissed_on'] < $form['hired_on']) {
            throw new DomainException('Дата увольнения не может быть раньше даты приёма.');
        }
    }
    $percent = filter_var($form['salary_percent'], FILTER_VALIDATE_INT);
    if ($percent === false || $percent < 0 || $percent > 100) {
        throw new DomainException('Укажите целый процент от 0 до 100.');
    }
    $data = [...$names, $form['hired_on'], $form['dismissed_on'] ?: null];
    if ($doctor) {
        queryDb('UPDATE employees SET last_name=?, first_name=?, middle_name=?, hired_on=?, dismissed_on=?
                 WHERE id=?', [...$data, $doctor['id']]);
        queryDb('UPDATE doctors SET specialty_id=?, salary_percent=? WHERE employee_id=?',
            [$form['specialty_id'], $percent, $doctor['id']]);
    } else {
        queryDb("INSERT INTO employees (last_name, first_name, middle_name, hired_on, dismissed_on, job_title)
                 VALUES (?, ?, ?, ?, ?, 'Врач-стоматолог')", $data);
        queryDb('INSERT INTO doctors (employee_id, specialty_id, salary_percent) VALUES (?, ?, ?)',
            [$db->lastInsertId(), $form['specialty_id'], $percent]);
    }
}

function deleteDoctor(array $doctor): string
{
    $id = $doctor['id'];
    if ($doctor['has_shifts']) {
        queryDb('UPDATE doctors SET is_archived = 1 WHERE employee_id = ?', [$id]);
        return 'Врач перемещён в архив. График и услуги сохранены.';
    }
    queryDb('DELETE FROM doctors WHERE employee_id = ?', [$id]);
    queryDb('DELETE FROM employees WHERE id = ?', [$id]);
    return 'Врач удалён.';
}

function saveShift(int $doctorId, ?array $shift, array $form): void
{
    checkDateValue($form['work_date']);
    checkTimeValue($form['start_time']);
    checkTimeValue($form['end_time']);
    if ($form['start_time'] >= $form['end_time']) {
        throw new DomainException('Конец смены должен быть позже начала.');
    }
    $values = [$form['work_date'], $form['start_time'], $form['end_time'], $doctorId];
    if ($shift) {
        if ($shift['bookings'] && $form['work_date'] !== $shift['work_date']) {
            throw new DomainException('В этой смене есть записи на приём. Можно изменить только часы.');
        }
        queryDb('UPDATE shifts SET work_date=?, start_time=?, end_time=? WHERE doctor_id=? AND work_date=?',
            [...$values, $shift['work_date']]);
    } else {
        queryDb('INSERT INTO shifts (work_date, start_time, end_time, doctor_id) VALUES (?, ?, ?, ?)', $values);
    }
}

function saveService(array $doctor, ?array $original, array $form): void
{
    global $db;
    checkDateValue($form['work_date']);
    checkTimeValue($form['start_time']);
    $service = queryDb('SELECT * FROM services WHERE id = ?', [$form['service_id']])->fetch();
    if (!$service || !queryDb('SELECT id FROM patients WHERE id = ?', [$form['patient_id']])->fetch()) {
        throw new DomainException('Выберите пациента и услугу.');
    }
    $date = $form['work_date'];
    $id = $doctor['id'];
    $price = $form['price'] === '' ? $service['price_kopecks'] : kopecks($form['price']);
    $duration = $original && $original['service_id'] == $service['id']
        ? $original['duration_min'] : $service['duration_min'];
    $values = [$date, $form['start_time'], $form['patient_id'], $service['id'], $duration, $id];

    if ($original) {
        // Исправляем приём и возвращаем отметку о выполнении в одной транзакции.
        // Процент врача берём на дату оказания услуги.
        $appointment = $original['id'];
        queryDb('DELETE FROM performed_services WHERE appointment_id = ?', [$appointment]);
        queryDb('UPDATE appointments SET work_date=?, start_time=?, patient_id=?, service_id=?, duration_min=?
                 WHERE doctor_id=? AND id=?', [...$values, $appointment]);
    } else {
        // Если пациент уже записан, используем его приём без дублирования.
        $appointment = queryDb('SELECT a.id FROM appointments a
            LEFT JOIN performed_services ps ON ps.appointment_id = a.id
            WHERE a.work_date=? AND a.start_time=? AND a.patient_id=? AND a.service_id=?
            AND a.doctor_id=? AND a.is_cancelled=0 AND ps.appointment_id IS NULL',
            [$date, $form['start_time'], $form['patient_id'], $service['id'], $id])->fetchColumn();
        if (!$appointment) {
            queryDb('INSERT INTO appointments (work_date, start_time, patient_id, service_id, duration_min, doctor_id)
                     VALUES (?, ?, ?, ?, ?, ?)', $values);
            $appointment = $db->lastInsertId();
        }
    }
    queryDb('INSERT INTO performed_services (appointment_id, price_kopecks, salary_percent) VALUES (?, ?, ?)',
        [$appointment, $price, $original['salary_percent'] ?? $doctor['salary_percent']]);
}
