<?php
declare(strict_types=1);

function app_database_config(): array
{
    $name = getenv('AUTO_PRO_DB_NAME') ?: 'auto pro';
    if (!preg_match('/\A[a-zA-Z0-9 _-]{1,64}\z/', $name)) {
        throw new RuntimeException('AUTO_PRO_DB_NAME has an invalid database name.');
    }

    $password = getenv('AUTO_PRO_DB_PASSWORD');

    return [
        'host' => getenv('AUTO_PRO_DB_HOST') ?: '127.0.0.1',
        'name' => $name,
        'user' => getenv('AUTO_PRO_DB_USER') ?: 'root',
        'password' => $password === false ? '' : $password,
    ];
}

function app_tasks_database(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) {
        return $connection;
    }

    $applicationConfig = app_database_config();
    $name = getenv('AUTO_PRO_TASKS_DB_NAME') ?: 'autopro_db';
    if (!preg_match('/\A[a-zA-Z0-9 _-]{1,64}\z/', $name)) {
        throw new RuntimeException('AUTO_PRO_TASKS_DB_NAME has an invalid database name.');
    }

    $host = getenv('AUTO_PRO_TASKS_DB_HOST') ?: $applicationConfig['host'];
    $user = getenv('AUTO_PRO_TASKS_DB_USER');
    $password = getenv('AUTO_PRO_TASKS_DB_PASSWORD');

    $connection = new mysqli(
        $host,
        $user === false ? $applicationConfig['user'] : $user,
        $password === false ? $applicationConfig['password'] : $password,
        $name
    );
    $connection->set_charset('utf8mb4');

    return $connection;
}
