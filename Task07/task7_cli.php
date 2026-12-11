
<?php

require_once __DIR__ . '/database.php';

// Получаем всех мастеров непосредственно из базы данных
$mastersQuery = "
    SELECT id, full_name
    FROM employees
    WHERE position IN ('master', 'senior_master')
    ORDER BY full_name
";

$masters = $pdo->query($mastersQuery)->fetchAll();

echo "=== СПИСОК МАСТЕРОВ СТО ===\n";

foreach ($masters as $master) {
    echo $master['id'] . " - " . $master['full_name'] . "\n";
}

echo "\nВведите номер мастера или нажмите Enter для вывода всех: ";

$masterId = trim(fgets(STDIN));

// Проверяем введённый номер
if ($masterId !== '') {
    if (!ctype_digit($masterId)) {
        exit("Ошибка: номер мастера должен быть целым положительным числом.\n");
    }

    $masterExists = false;

    foreach ($masters as $master) {
        if ((string)$master['id'] === $masterId) {
            $masterExists = true;
            break;
        }
    }

    if (!$masterExists) {
        exit("Ошибка: мастер с таким номером не найден.\n");
    }
}

// Формируем запрос на получение выполненных работ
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

// Подготавливаем заголовки таблицы
$headers = [
    '№ мастера',
    'ФИО',
    'Дата работы',
    'Услуга',
    'Стоимость'
];

// Формируем строки таблицы
$rows = [];

foreach ($works as $work) {
    $rows[] = [
        $work['master_id'],
        $work['full_name'],
        substr($work['completed_at'], 0, 10),
        $work['service_name'],
        number_format((float)$work['revenue'], 2, '.', '') . ' руб.'
    ];
}

// Определяем ширину столбцов
$widths = [];

foreach ($headers as $index => $header) {
    $widths[$index] = mb_strwidth($header, 'UTF-8');
}

foreach ($rows as $row) {
    foreach ($row as $index => $value) {
        $widths[$index] = max(
            $widths[$index],
            mb_strwidth((string)$value, 'UTF-8')
        );
    }
}

// Вывод горизонтальной линии
function printSeparator($widths)
{
    echo '+';

    foreach ($widths as $width) {
        echo str_repeat('-', $width + 2) . '+';
    }

    echo "\n";
}

// Вывод строки таблицы
function printTableRow($row, $widths)
{
    echo '|';

    foreach ($row as $index => $value) {
        $value = (string)$value;

        $padding = $widths[$index]
            - mb_strwidth($value, 'UTF-8');

        echo ' ' . $value . str_repeat(' ', $padding) . ' |';
    }

    echo "\n";
}

// Выводим таблицу
echo "\n=== СПИСОК ОКАЗАННЫХ УСЛУГ ===\n";

printSeparator($widths);

printTableRow($headers, $widths);

printSeparator($widths);

foreach ($rows as $row) {
    printTableRow($row, $widths);
}

printSeparator($widths);

echo "Всего выполненных работ: " . count($works) . "\n";
