
<?php

$databasePath = __DIR__ . '/sto.sqlite';

$dsn = 'sqlite:' . $databasePath;

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, null, null, $options);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $exception) {
    die('Database connection error: ' . $exception->getMessage());
}
