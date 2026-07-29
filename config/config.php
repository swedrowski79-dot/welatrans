<?php

declare(strict_types=1);

function env_value(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);

    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

return [
    'app' => [
        'name' => env_value('APP_NAME', 'TranslationTool'),
        'base_path' => env_value('APP_BASE_PATH', ''),
    ],
    'db' => [
        'host' => env_value('DB_HOST', '10.0.1.151'),
        'port' => env_value('DB_PORT', '3306'),
        'database' => env_value('DB_NAME', 'afs_extras'),
        'username' => env_value('DB_USER', 'stage'),
        'password' => env_value('DB_PASS', 'stage'),
        'charset' => env_value('DB_CHARSET', 'utf8mb4'),
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    ],
];
