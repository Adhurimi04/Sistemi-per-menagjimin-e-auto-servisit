<?php
declare(strict_types=1);

function app_database_setting(string $name, ?string $default = null): ?string
{
    static $localConfig = null;
    if ($localConfig === null) {
        $localConfigPath = __DIR__ . '/db.local.php';
        $localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
        if (!is_array($localConfig)) {
            throw new RuntimeException('backend/config/db.local.php must return an array.');
        }
    }

    $environmentValue = getenv($name);
    if ($environmentValue !== false) {
        return $environmentValue;
    }

    $localValue = $localConfig[$name] ?? null;
    return is_string($localValue) ? $localValue : $default;
}

function app_database_config(): array
{
    $name = app_database_setting('AUTO_PRO_DB_NAME', 'if0_43579833_autopro_db');
    if (!preg_match('/\A[a-zA-Z0-9 _-]{1,64}\z/', $name)) {
        throw new RuntimeException('AUTO_PRO_DB_NAME has an invalid database name.');
    }
    $password = app_database_setting('AUTO_PRO_DB_PASSWORD');
    if ($password === null) {
        throw new RuntimeException('Configure AUTO_PRO_DB_PASSWORD in the server environment or backend/config/db.local.php.');
    }
    $createDatabaseSetting = app_database_setting('AUTO_PRO_CREATE_DATABASE', '0');
    if (!in_array(strtolower($createDatabaseSetting), ['1', '0', 'true', 'false'], true)) {
        throw new RuntimeException('AUTO_PRO_CREATE_DATABASE must be a boolean value.');
    }

    return [
        'host' => app_database_setting('AUTO_PRO_DB_HOST', 'sql309.infinityfree.com'),
        'name' => $name,
        'user' => app_database_setting('AUTO_PRO_DB_USER', 'if0_43579833'),
        'password' => $password,
        'create_database' => filter_var($createDatabaseSetting, FILTER_VALIDATE_BOOLEAN),
    ];
}

function app_tasks_database(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) {
        return $connection;
    }

    $applicationConfig = app_database_config();
    $name = app_database_setting('AUTO_PRO_TASKS_DB_NAME', $applicationConfig['name']);
    if (!preg_match('/\A[a-zA-Z0-9 _-]{1,64}\z/', $name)) {
        throw new RuntimeException('AUTO_PRO_TASKS_DB_NAME has an invalid database name.');
    }

    $host = app_database_setting('AUTO_PRO_TASKS_DB_HOST', $applicationConfig['host']);
    $user = app_database_setting('AUTO_PRO_TASKS_DB_USER', $applicationConfig['user']);
    $password = app_database_setting('AUTO_PRO_TASKS_DB_PASSWORD', $applicationConfig['password']);

    $connection = new mysqli(
        $host,
        $user,
        $password,
        $name
    );
    $connection->set_charset('utf8mb4');

    return $connection;
}