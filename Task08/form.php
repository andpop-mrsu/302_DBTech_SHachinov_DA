<?php
$headings = [
    'doctors' => ['add'=>'Добавить врача', 'edit'=>'Редактировать врача', 'delete'=>'Удалить врача?', 'restore'=>'Восстановить врача?'],
    'shifts' => ['add'=>'Добавить смену', 'edit'=>'Редактировать смену', 'delete'=>'Удалить смену?'],
    'services' => ['add'=>'Добавить оказанную услугу', 'edit'=>'Редактировать услугу', 'delete'=>'Удалить оказанную услугу?']
];
$buttons = ['add'=>'Добавить', 'edit'=>'Сохранить', 'delete'=>'Удалить', 'restore'=>'Восстановить'];
$cancel = $action === 'restore' ? 'index.php?archive=1' : $back;
$blocked = false;
?>
<a href="<?= h($cancel) ?>">← Назад</a>
<h1><?= h($headings[$section][$action]) ?></h1>
<?php if ($doctor && ($section !== 'doctors' || $action !== 'edit')): ?>
    <p class="subtitle"><?= h(fullName($doctor)) ?> · <?= h($doctor['specialty']) ?></p>
<?php endif; ?>
<form method="post">
    <input type="hidden" name="token" value="<?= h($_SESSION['token']) ?>">
    <?php if ($error): ?>
        <p role="alert"><?= h($error) ?></p>
    <?php endif; ?>
    <?php if ($action === 'restore'): ?>
        <p>Врач снова появится в общем списке.</p>
    <?php elseif ($action === 'delete'): ?>
        <?php if ($section === 'doctors' && $doctor['has_shifts']): ?>
            <p>У врача есть график. Карточка переместится в архив, смены и услуги сохранятся.</p>
            <?php $buttons['delete'] = 'В архив'; ?>
        <?php elseif ($section === 'doctors'): ?>
            <p>Карточка врача будет удалена без возможности восстановления.</p>
        <?php elseif ($section === 'shifts'): ?>
            <p><?= h(shortDate($record['work_date'])) ?>, <?= h($record['start_time']) ?>–<?= h($record['end_time']) ?></p>
            <?php if ($record['bookings']): ?>
                <?php $blocked = true; ?>
                <p>В этой смене есть записи на приём, поэтому её нельзя удалить.</p>
            <?php endif; ?>
        <?php else: ?>
            <p><?= h($record['service']) ?>, <?= h(shortDate($record['work_date'])) ?> в <?= h($record['start_time']) ?>.</p>
            <p>Пациент — <?= h($record['patient']) ?>.</p>
            <label><input type="checkbox" name="remove_booking" checked> Удалить и запись на приём</label>
            <small>Снимите отметку, чтобы сохранить запись в графике.</small>
        <?php endif; ?>
    <?php elseif ($section === 'doctors'): ?>
        <label>Фамилия<input name="last_name" required value="<?= h($form['last_name']) ?>"></label>
        <label>Имя<input name="first_name" required value="<?= h($form['first_name']) ?>"></label>
        <label>Отчество<input name="middle_name" value="<?= h($form['middle_name']) ?>"></label>
        <label>Специализация
            <select name="specialty_id" required>
                <option value="">Выберите специализацию</option>
                <?php foreach ($specialties as $specialty): ?>
                    <option value="<?= $specialty['id'] ?>" <?= $specialty['id'] == $form['specialty_id'] ? 'selected' : '' ?>>
                        <?= h($specialty['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Процент от стоимости услуг<input type="number" name="salary_percent" min="0" max="100" required value="<?= h($form['salary_percent']) ?>"></label>
        <div class="pair">
            <label>Дата приёма на работу<input type="date" name="hired_on" required value="<?= h($form['hired_on']) ?>"></label>
            <label>Дата увольнения<input type="date" name="dismissed_on" value="<?= h($form['dismissed_on']) ?>"></label>
        </div>
    <?php elseif ($section === 'shifts'): ?>
        <label>Дата смены<input type="date" name="work_date" required value="<?= h($form['work_date']) ?>"
            <?= !empty($record['bookings']) ? 'readonly' : '' ?>></label>
        <?php if (!empty($record['bookings'])): ?>
            <small>В смене есть записи на приём. Изменить можно только часы.</small>
        <?php endif; ?>
        <div class="pair">
            <label>Начало<input type="time" name="start_time" required value="<?= h($form['start_time']) ?>"></label>
            <label>Конец<input type="time" name="end_time" required value="<?= h($form['end_time']) ?>"></label>
        </div>
    <?php else: ?>
        <label>Дата и часы смены
            <select name="work_date" required>
                <option value="">Выберите смену</option>
                <?php foreach ($schedule as $shift): ?>
                    <option value="<?= h($shift['work_date']) ?>" <?= $shift['work_date'] === $form['work_date'] ? 'selected' : '' ?>>
                        <?= h(shortDate($shift['work_date'])) ?>, <?= h($shift['start_time']) ?>–<?= h($shift['end_time']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Начало приёма<input type="time" name="start_time" required value="<?= h($form['start_time']) ?>"></label>
        <label>Пациент
            <select name="patient_id" required>
                <option value="">Выберите пациента</option>
                <?php foreach ($patients as $patient): ?>
                    <option value="<?= $patient['id'] ?>" <?= $patient['id'] == $form['patient_id'] ? 'selected' : '' ?>>
                        <?= h(fullName($patient)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Услуга
            <select name="service_id" required>
                <option value="">Выберите услугу</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= $service['id'] ?>" <?= $service['id'] == $form['service_id'] ? 'selected' : '' ?>>
                        <?= h($service['name']) ?> · <?= $service['duration_min'] ?> мин · <?= number_format($service['price_kopecks']/100, 2, ',', ' ') ?> ₽
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Стоимость, ₽<input name="price" inputmode="decimal" placeholder="По прайсу" value="<?= h($form['price']) ?>"></label>
    <?php endif; ?>
    <div class="bottom">
        <?php if (!$blocked): ?>
            <button type="submit" class="<?= $action === 'delete' ? 'remove' : '' ?>"><?= h($buttons[$action]) ?></button>
        <?php endif; ?>
        <a href="<?= h($cancel) ?>"><?= $blocked ? 'Вернуться к списку' : 'Отмена' ?></a>
    </div>
</form>
