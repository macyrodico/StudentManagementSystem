<?php

function loadEnv($path)
{
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        } 
        putenv(trim(substr($line, 0, $pos)) . '=' . trim(substr($line, $pos + 1)));
    }
}

function env($name, $default = '')
{
    $value = getenv($name);
    return ($value === false) ? $default : $value;
}

function db()
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME', 'sms_db') . ';charset=utf8mb4';
        $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASSWORD', ''), array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ));
    }
    return $pdo;
}

function runQuery($sql, $params = array())
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function fetchOne($sql, $params = array())
{
    $row = runQuery($sql, $params)->fetch();
    return ($row === false) ? null : $row;
}

function fetchAllRows($sql, $params = array())
{
    return runQuery($sql, $params)->fetchAll();
}

function fetchValue($sql, $params = array())
{
    $row = runQuery($sql, $params)->fetch(PDO::FETCH_NUM);
    return ($row === false) ? 0 : $row[0];
}
