-- Стоматологическая клиника. Запускать в новой базе SQLite.
-- Проверку внешних ключей нужно включать при каждом подключении.
PRAGMA foreign_keys = ON;
BEGIN TRANSACTION;

CREATE TABLE employees (
    id INTEGER PRIMARY KEY,
    last_name TEXT NOT NULL CHECK (trim(last_name) <> ''),
    first_name TEXT NOT NULL CHECK (trim(first_name) <> ''),
    middle_name TEXT,
    job_title TEXT NOT NULL CHECK (trim(job_title) <> ''),
    hired_on TEXT NOT NULL DEFAULT (date('now'))
        CHECK (length(hired_on) = 10 AND date(hired_on, '+0 days') IS hired_on),
    dismissed_on TEXT CHECK (dismissed_on IS NULL OR
        (length(dismissed_on) = 10 AND date(dismissed_on, '+0 days') IS dismissed_on
         AND dismissed_on >= hired_on))
);

CREATE TABLE specialties (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE CHECK (trim(name) <> '')
);

-- У врача есть карточка сотрудника и одна основная специализация.
-- WITHOUT ROWID требует явно указать ключ родительской записи.
CREATE TABLE doctors (
    employee_id INTEGER PRIMARY KEY REFERENCES employees(id) ON DELETE RESTRICT,
    specialty_id INTEGER NOT NULL REFERENCES specialties(id) ON DELETE RESTRICT,
    salary_percent INTEGER NOT NULL DEFAULT 30
        CHECK (typeof(salary_percent) = 'integer' AND salary_percent BETWEEN 0 AND 100)
) WITHOUT ROWID;

-- Одна смена врача в день. Время в пределах суток, формат ЧЧ:ММ.
CREATE TABLE shifts (
    doctor_id INTEGER NOT NULL REFERENCES doctors(employee_id) ON DELETE RESTRICT,
    work_date TEXT NOT NULL
        CHECK (length(work_date) = 10 AND date(work_date, '+0 days') IS work_date),
    start_time TEXT NOT NULL CHECK (strftime('%H:%M', start_time) IS start_time),
    end_time TEXT NOT NULL CHECK (strftime('%H:%M', end_time) IS end_time),
    PRIMARY KEY (doctor_id, work_date),
    CHECK (start_time < end_time AND end_time < '24:00')
);

CREATE TABLE patients (
    id INTEGER PRIMARY KEY,
    last_name TEXT NOT NULL CHECK (trim(last_name) <> ''),
    first_name TEXT NOT NULL CHECK (trim(first_name) <> ''),
    middle_name TEXT,
    phone TEXT NOT NULL CHECK (trim(phone) <> '')
);

CREATE TABLE categories (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE CHECK (trim(name) <> '')
);

-- Денежные суммы храним в целых копейках.
CREATE TABLE services (
    id INTEGER PRIMARY KEY,
    category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE RESTRICT,
    name TEXT NOT NULL UNIQUE CHECK (trim(name) <> ''),
    duration_min INTEGER NOT NULL CHECK (typeof(duration_min) = 'integer'
                                         AND duration_min BETWEEN 1 AND 1439),
    price_kopecks INTEGER NOT NULL CHECK (typeof(price_kopecks) = 'integer' AND price_kopecks >= 0)
);

-- Одна запись соответствует одной процедуре. Длительность фиксируем при записи,
-- чтобы правки в справочнике услуг не сдвигали существующие приёмы.
CREATE TABLE appointments (
    id INTEGER PRIMARY KEY,
    doctor_id INTEGER NOT NULL,
    work_date TEXT NOT NULL,
    patient_id INTEGER NOT NULL REFERENCES patients(id) ON DELETE RESTRICT,
    service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    start_time TEXT NOT NULL CHECK (strftime('%H:%M', start_time) IS start_time),
    duration_min INTEGER NOT NULL CHECK (typeof(duration_min) = 'integer'
                                         AND duration_min BETWEEN 1 AND 1439),
    end_time TEXT GENERATED ALWAYS AS
        (strftime('%H:%M', start_time, '+' || duration_min || ' minutes')) STORED NOT NULL,
    is_cancelled INTEGER NOT NULL DEFAULT 0 CHECK (is_cancelled IN (0, 1)),
    FOREIGN KEY (doctor_id, work_date) REFERENCES shifts(doctor_id, work_date) ON DELETE RESTRICT,
    CHECK (start_time < end_time)
);

CREATE INDEX appointments_by_doctor ON appointments(doctor_id, work_date, start_time);
CREATE INDEX appointments_by_patient ON appointments(patient_id, work_date, start_time);

-- У выполненной процедуры сохраняются фактическая цена и процент врача.
-- Дата, врач, услуга и пациент определяются по записи на приём.
-- Номер записи указывается явно, автоматически подбирать его нельзя.
CREATE TABLE performed_services (
    appointment_id INTEGER PRIMARY KEY REFERENCES appointments(id) ON DELETE RESTRICT,
    price_kopecks INTEGER NOT NULL CHECK (typeof(price_kopecks) = 'integer' AND price_kopecks >= 0),
    salary_percent INTEGER NOT NULL CHECK (typeof(salary_percent) = 'integer'
                                           AND salary_percent BETWEEN 0 AND 100)
) WITHOUT ROWID;

-- Проверяем занятость при создании, переносе и восстановлении записи.
-- Соседние интервалы разрешены. Отменённые записи время не занимают.
CREATE VIEW invalid_appointments AS
SELECT a.id
FROM appointments AS a
JOIN shifts AS s ON s.doctor_id = a.doctor_id AND s.work_date = a.work_date
JOIN employees AS e ON e.id = a.doctor_id
WHERE a.is_cancelled = 0 AND (
    a.work_date < e.hired_on OR a.work_date > e.dismissed_on
    OR a.start_time < s.start_time OR a.end_time > s.end_time
    OR EXISTS (
        SELECT 1 FROM appointments AS b
        WHERE b.id <> a.id AND b.is_cancelled = 0 AND b.work_date = a.work_date
          AND (b.doctor_id = a.doctor_id OR b.patient_id = a.patient_id)
          AND b.start_time < a.end_time AND a.start_time < b.end_time
    )
);

CREATE TRIGGER check_new_appointment
AFTER INSERT ON appointments
WHEN EXISTS (SELECT 1 FROM invalid_appointments WHERE id = NEW.id)
BEGIN
    SELECT RAISE(ABORT, 'Время вне графика или врач либо пациент уже занят');
END;

CREATE TRIGGER check_updated_appointment
AFTER UPDATE ON appointments
WHEN EXISTS (SELECT 1 FROM invalid_appointments WHERE id = NEW.id)
BEGIN
    SELECT RAISE(ABORT, 'Время вне графика или врач либо пациент уже занят');
END;

-- История смен сохраняется. Назначать новые смены можно только
-- в период работы врача, включая последний рабочий день.
CREATE TRIGGER check_new_shift
BEFORE INSERT ON shifts
WHEN EXISTS (
    SELECT 1 FROM employees WHERE id = NEW.doctor_id
      AND (NEW.work_date < hired_on OR NEW.work_date > dismissed_on)
)
BEGIN
    SELECT RAISE(ABORT, 'Смена вне периода работы врача');
END;

CREATE TRIGGER check_shift_date
BEFORE UPDATE OF doctor_id, work_date, start_time, end_time ON shifts
WHEN EXISTS (
    SELECT 1 FROM employees WHERE id = NEW.doctor_id
      AND (NEW.work_date < hired_on OR NEW.work_date > dismissed_on)
)
BEGIN
    SELECT RAISE(ABORT, 'Смена вне периода работы врача');
END;

CREATE TRIGGER check_shift_change
AFTER UPDATE OF start_time, end_time ON shifts
WHEN EXISTS (
    SELECT 1 FROM appointments
    WHERE doctor_id = NEW.doctor_id AND work_date = NEW.work_date AND is_cancelled = 0
      AND (start_time < NEW.start_time OR end_time > NEW.end_time)
)
BEGIN
    SELECT RAISE(ABORT, 'За пределами смены остаются приёмы');
END;

-- При увольнении указывают последний рабочий день, карточку не удаляют.
CREATE TRIGGER check_employment_dates
BEFORE UPDATE OF hired_on, dismissed_on ON employees
WHEN EXISTS (
    SELECT 1 FROM appointments
    WHERE doctor_id = OLD.id AND is_cancelled = 0
      AND (work_date < NEW.hired_on OR work_date > NEW.dismissed_on)
)
BEGIN
    SELECT RAISE(ABORT, 'Есть приёмы за пределами периода работы врача');
END;

CREATE TRIGGER check_performed_service
BEFORE INSERT ON performed_services
WHEN (SELECT is_cancelled FROM appointments WHERE id = NEW.appointment_id) = 1
BEGIN
    SELECT RAISE(ABORT, 'Приём отменён');
END;

CREATE TRIGGER keep_service_appointment
BEFORE UPDATE OF appointment_id ON performed_services
WHEN NEW.appointment_id <> OLD.appointment_id
BEGIN
    SELECT RAISE(ABORT, 'Выполненную процедуру нельзя перенести на другую запись');
END;

CREATE TRIGGER keep_completed_appointment
BEFORE UPDATE ON appointments
WHEN EXISTS (SELECT 1 FROM performed_services WHERE appointment_id = OLD.id)
BEGIN
    SELECT RAISE(ABORT, 'Завершённый приём нельзя изменить или отменить');
END;

-- Начисление за каждую оказанную услугу с округлением до копейки.
CREATE VIEW doctor_earnings AS
SELECT a.doctor_id, a.work_date, a.service_id, a.patient_id,
       p.price_kopecks, p.salary_percent,
       (p.price_kopecks * p.salary_percent + 50) / 100 AS salary_kopecks
FROM performed_services AS p
JOIN appointments AS a ON a.id = p.appointment_id;

INSERT INTO employees (id, last_name, first_name, middle_name, job_title, hired_on, dismissed_on) VALUES
    (1, 'Соколова', 'Анна', 'Игоревна', 'Врач-стоматолог', '2022-03-01', NULL),
    (2, 'Орлов', 'Максим', 'Олегович', 'Врач-стоматолог', '2021-08-16', NULL),
    (3, 'Лебедева', 'Ирина', 'Андреевна', 'Врач-стоматолог', '2024-01-15', NULL),
    (4, 'Белов', 'Артём', 'Павлович', 'Врач-стоматолог', '2020-06-08', '2026-11-30'),
    (5, 'Кузнецова', 'Елена', 'Викторовна', 'Администратор', '2023-02-01', NULL);

INSERT INTO specialties (id, name) VALUES
    (1, 'Терапевт'), (2, 'Хирург'), (3, 'Ортодонт');

INSERT INTO doctors (employee_id, specialty_id, salary_percent) VALUES
    (1, 1, 30), (2, 2, 40), (3, 3, 35), (4, 1, 25);

INSERT INTO shifts (doctor_id, work_date, start_time, end_time) VALUES
    (4, '2026-11-27', '08:00', '16:00'),
    (1, '2026-12-01', '09:00', '17:00'),
    (2, '2026-12-01', '08:00', '14:00'),
    (3, '2026-12-02', '12:00', '19:00'),
    (1, '2026-12-03', '09:00', '17:00'),
    (2, '2026-12-03', '10:00', '18:00'),
    (1, '2026-12-17', '09:00', '17:00'),
    (2, '2026-12-17', '08:00', '14:00'),
    (3, '2026-12-18', '12:00', '19:00');

INSERT INTO patients (id, last_name, first_name, middle_name, phone) VALUES
    (1, 'Крылов', 'Пётр', 'Ильич', '+70000000001'),
    (2, 'Морозова', 'Алиса', 'Ивановна', '+70000000002'),
    (3, 'Волков', 'Денис', 'Олегович', '+70000000003'),
    (4, 'Мельникова', 'Дарья', 'Сергеевна', '+70000000004'),
    (5, 'Смирнов', 'Роман', 'Юрьевич', '+70000000005');

INSERT INTO categories (id, name) VALUES
    (1, 'Терапевтическая стоматология'),
    (2, 'Хирургическая стоматология'),
    (3, 'Имплантация'),
    (4, 'Ортодонтия');

INSERT INTO services (id, category_id, name, duration_min, price_kopecks) VALUES
    (1, 1, 'Осмотр стоматолога-терапевта', 30, 100000),
    (2, 1, 'Лечение кариеса', 60, 450000),
    (3, 2, 'Удаление зуба', 45, 350000),
    (4, 2, 'Снятие швов', 15, 70000),
    (5, 3, 'Установка имплантата', 90, 3000000),
    (6, 4, 'Консультация ортодонта', 30, 150000),
    (7, 4, 'Коррекция брекет-системы', 45, 300000);

-- Запись 9 отменена, на освободившееся время записан другой пациент.
WITH bookings (id, doctor_id, work_date, patient_id, service_id, start_time, is_cancelled) AS (
    VALUES
        (1,  4, '2026-11-27', 1, 2, '10:00', 0),
        (2,  1, '2026-12-01', 2, 1, '09:00', 0),
        (3,  1, '2026-12-01', 3, 2, '09:30', 0),
        (4,  2, '2026-12-01', 4, 3, '09:00', 0),
        (5,  3, '2026-12-02', 5, 6, '12:00', 0),
        (6,  3, '2026-12-02', 1, 7, '13:00', 0),
        (7,  1, '2026-12-03', 2, 2, '11:00', 0),
        (8,  2, '2026-12-03', 3, 5, '14:00', 0),
        (9,  1, '2026-12-17', 3, 1, '10:00', 1),
        (10, 1, '2026-12-17', 4, 2, '10:00', 0),
        (11, 2, '2026-12-17', 3, 4, '11:00', 0),
        (12, 3, '2026-12-18', 5, 7, '15:30', 0)
)
INSERT INTO appointments (id, doctor_id, work_date, patient_id, service_id,
                          start_time, duration_min, is_cancelled)
SELECT b.id, b.doctor_id, b.work_date, b.patient_id, b.service_id,
       b.start_time, s.duration_min, b.is_cancelled
FROM bookings AS b JOIN services AS s ON s.id = b.service_id;

INSERT INTO performed_services (appointment_id, price_kopecks, salary_percent)
SELECT a.id, s.price_kopecks, d.salary_percent
FROM appointments AS a
JOIN services AS s ON s.id = a.service_id
JOIN doctors AS d ON d.employee_id = a.doctor_id
WHERE a.id BETWEEN 1 AND 8;

COMMIT;

-- Пример отчёта за период. Обе границы входят в расчёт.
-- SELECT e.id, e.last_name, e.first_name, e.dismissed_on,
--        count(*) AS procedures, sum(x.price_kopecks) / 100.0 AS revenue_rub,
--        sum(x.salary_kopecks) / 100.0 AS salary_rub
-- FROM doctor_earnings AS x JOIN employees AS e ON e.id = x.doctor_id
-- WHERE x.work_date BETWEEN '2026-11-01' AND '2026-12-31'
-- GROUP BY e.id ORDER BY e.last_name;
