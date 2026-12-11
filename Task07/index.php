
<?php

require_once __DIR__ . '/database.php';

// Получаем список мастеров
$mastersQuery = "
    SELECT id, full_name
    FROM employees
    WHERE position IN ('master', 'senior_master')
    ORDER BY full_name
";

$masters = $pdo->query($mastersQuery)->fetchAll();

// Получаем выбранный номер мастера
$masterId = $_GET['master_id'] ?? '';

$error = '';

// Проверяем корректность введённого значения
if ($masterId !== '') {
    if (!ctype_digit($masterId)) {
        $error = 'Некорректный номер мастера.';
    } else {
        $masterExists = false;

        foreach ($masters as $master) {
            if ((string)$master['id'] === $masterId) {
                $masterExists = true;
                break;
            }
        }

        if (!$masterExists) {
            $error = 'Выбранный мастер не найден.';
        }
    }
}

// Получаем выполненные работы
$works = [];

if ($error === '') {
    $sql = "
        SELECT
            e.id AS master_id,
            e.full_name,
            w.completed_at,
            s.name AS service_name,
            w.revenue
        FROM work_orders w
        JOIN employees e ON w.employee_id = e.id
        JOIN services s ON w.service_id = s.id
    ";

    if ($masterId !== '') {
        $sql .= " WHERE e.id = :master_id";
    }

    $sql .= "
        ORDER BY e.full_name, w.completed_at
    ";

    $stmt = $pdo->prepare($sql);

    if ($masterId !== '') {
        $stmt->bindValue(':master_id', (int)$masterId, PDO::PARAM_INT);
    }

    $stmt->execute();

    $works = $stmt->fetchAll();
}

?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Оказанные услуги СТО</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background-color: #f4f4f4;
        }

        h1 {
            text-align: center;
        }

        form {
            margin: 25px 0;
            text-align: center;
        }

        select, button {
            padding: 10px;
            font-size: 15px;
        }

        button {
            cursor: pointer;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background-color: white;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 12px;
            text-align: left;
        }

        th {
            background-color: #333;
            color: white;
        }

        tr:nth-child(even) {
            background-color: #eee;
        }

        .error {
            color: red;
            text-align: center;
        }

        .count {
            margin-top: 20px;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <h1>Список оказанных услуг СТО</h1>

    <form method="GET" action="index.php">

        <label for="master_id">Выберите мастера:</label>

        <select name="master_id" id="master_id">

            <option value="">Все мастера</option>

            <?php foreach ($masters as $master): ?>

                <option
                    value="<?= htmlspecialchars((string)$master['id']) ?>"
                    <?= (string)$master['id'] === $masterId ? 'selected' : '' ?>
                >
                    <?= htmlspecialchars($master['full_name']) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button type="submit">Показать</button>

    </form>

    <?php if ($error !== ''): ?>

        <p class="error">
            <?= htmlspecialchars($error) ?>
        </p>

    <?php else: ?>

        <table>

            <thead>
                <tr>
                    <th>№ мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th>Стоимость</th>
                </tr>
            </thead>

            <tbody>

                <?php if (count($works) > 0): ?>

                    <?php foreach ($works as $work): ?>

                        <tr>

                            <td>
                                <?= htmlspecialchars((string)$work['master_id']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($work['full_name']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($work['completed_at']) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($work['service_name']) ?>
                            </td>

                            <td>
                                <?= number_format((float)$work['revenue'], 2, '.', ' ') ?> руб.
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">Выполненные работы не найдены.</td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

        <p class="count">
            Всего выполненных работ: <?= count($works) ?>
        </p>

    <?php endif; ?>

</body>

</html>
