<?php require __DIR__ . '/../app.php'; ?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · Стоматология</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <a href="index.php"><span aria-hidden="true">+</span> Стоматологическая клиника</a>
</header>
<main>
    <?php if ($action === 'error'): ?>
        <h1><?= h($title) ?></h1>
        <p role="alert"><?= h($error) ?></p>
        <a href="index.php">К списку врачей</a>
    <?php elseif ($action === 'list'): ?>
        <?php if ($section !== 'doctors' || $archive): ?>
            <a href="index.php">← Все врачи</a>
        <?php endif; ?>
        <h1><?= h($title) ?></h1>
        <?php if ($doctor): ?>
            <p class="subtitle"><?= h(fullName($doctor)) ?> · <?= h($doctor['specialty']) ?></p>
        <?php endif; ?>
        <?php if ($notice): ?>
            <p role="status"><?= h($notice) ?></p>
        <?php endif; ?>
        <?php if (!$rows): ?>
            <p class="empty">Список пуст.</p>
        <?php else: ?>
            <div class="scroll">
            <table>
                <thead>
                <tr>
                    <?php if ($section === 'doctors'): ?>
                        <th>Фамилия, имя, отчество</th><th>Специализация</th>
                    <?php elseif ($section === 'shifts'): ?>
                        <th>Дата</th><th>Начало</th><th>Конец</th>
                    <?php else: ?>
                        <th>Дата и время</th><th>Услуга</th><th>Пациент</th><th>Стоимость</th>
                    <?php endif; ?>
                    <th>Действия</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                    <?php if ($section === 'doctors'): ?>
                        <td>
                            <strong><?= h(fullName($row)) ?></strong>
                            <?php if ($row['dismissed_on']): ?>
                                <small>Дата увольнения — <?= h(shortDate($row['dismissed_on'])) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= h($row['specialty']) ?></td>
                        <td><div class="actions">
                            <?php if ($archive): ?>
                                <a href="?action=restore&amp;doctor=<?= $row['id'] ?>">Восстановить</a>
                            <?php else: ?>
                                <a href="?section=shifts&amp;doctor=<?= $row['id'] ?>">График</a>
                                <a href="?section=services&amp;doctor=<?= $row['id'] ?>">Оказанные услуги</a>
                                <a href="?action=edit&amp;doctor=<?= $row['id'] ?>">Редактировать</a>
                                <a class="danger" href="?action=delete&amp;doctor=<?= $row['id'] ?>">Удалить</a>
                            <?php endif; ?>
                        </div></td>
                    <?php else: ?>
                        <?php if ($section === 'shifts'): ?>
                            <td><?= h(shortDate($row['work_date'])) ?></td>
                            <td data-label="Начало"><?= h($row['start_time']) ?></td>
                            <td data-label="Конец"><?= h($row['end_time']) ?></td>
                        <?php else: ?>
                            <td><?= h(shortDate($row['work_date'])) ?> <?= h($row['start_time']) ?></td>
                            <td><?= h($row['service']) ?></td>
                            <td><?= h($row['patient']) ?></td>
                            <td class="price"><?= number_format($row['price_kopecks'] / 100, 2, ',', ' ') ?> ₽</td>
                        <?php endif; ?>
                        <?php $key = $section === 'shifts' ? $row['work_date'] : $row['id']; ?>
                        <td><div class="actions">
                            <a href="<?= h($back) ?>&amp;action=edit&amp;key=<?= h($key) ?>">Редактировать</a>
                            <a class="danger" href="<?= h($back) ?>&amp;action=delete&amp;key=<?= h($key) ?>">Удалить</a>
                        </div></td>
                    <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
        <?php if (!$archive): ?>
            <div class="bottom">
                <a class="button" href="<?= h($back) ?><?= $doctor ? '&amp;' : '?' ?>action=add">Добавить</a>
                <?php if ($section === 'doctors'): ?>
                    <a href="?archive=1">Архив врачей</a>
                <?php elseif ($section === 'shifts'): ?>
                    <a href="?section=services&amp;doctor=<?= $doctorId ?>">Оказанные услуги</a>
                <?php else: ?>
                    <a href="?section=shifts&amp;doctor=<?= $doctorId ?>">График</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php elseif ($section === 'services' && $action === 'add' && !$schedule): ?>
        <a href="<?= h($back) ?>">← Назад</a>
        <h1>Добавить оказанную услугу</h1>
        <p class="subtitle"><?= h(fullName($doctor)) ?> · <?= h($doctor['specialty']) ?></p>
        <p>Сначала добавьте смену в график врача.</p>
        <a href="?section=shifts&amp;doctor=<?= $doctorId ?>&amp;action=add">Добавить смену</a>
    <?php else: ?>
        <?php require __DIR__ . '/../form.php'; ?>
    <?php endif; ?>
</main>
</body>
</html>
