<?php

declare(strict_types=1);

session_start();

$config = require __DIR__ . '/config.php';

spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/../classes/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$database = new Database($config['db']);
$pdo = $database->getConnection();
$appSettingsRepository = new AppSettingsRepository($pdo);

$services = [
    'config' => $config,
    'pdo' => $pdo,
    'view' => new View(__DIR__ . '/../templates'),
    'appSettingsRepository' => $appSettingsRepository,
    'articleTranslationRepository' => $articleTranslationRepository = new ArticleTranslationRepository($pdo),
    'categoryTranslationRepository' => new CategoryTranslationRepository($pdo),
    'attributeTranslationRepository' => new AttributeTranslationRepository($pdo),
    'attributeNameTranslationRepository' => new AttributeNameTranslationRepository($pdo),
    'missingTranslationRepository' => $missingTranslationRepository = new MissingTranslationRepository($pdo),
    'masterSlaveArticleExportService' => $masterSlaveArticleExportService = new MasterSlaveArticleExportService($pdo, $appSettingsRepository),
    'singleArticleTranslationService' => $singleArticleTranslationService = new SingleArticleTranslationService($pdo, $appSettingsRepository, $articleTranslationRepository, $missingTranslationRepository),
    'articleMetaRegenerationService' => new ArticleMetaRegenerationService($pdo, $masterSlaveArticleExportService, $singleArticleTranslationService),
    'translationBackupService' => new TranslationBackupService($pdo, __DIR__ . '/../storage/backups'),
];

function app(string $key): mixed
{
    global $services;

    return $services[$key] ?? null;
}

function config(string $key, mixed $default = null): mixed
{
    $segments = explode('.', $key);
    $value = app('config');

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }

        $value = $value[$segment];
    }

    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function request_query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function request_post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function url(string $page, array $params = []): string
{
    $query = array_filter(array_merge(['page' => $page], $params), static fn ($value) => $value !== '' && $value !== null);
    $basePath = rtrim((string) config('app.base_path', ''), '/');

    return ($basePath === '' ? '' : $basePath) . '/index.php?' . http_build_query($query);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'completed' => 'success',
        'done' => 'success',
        'in_progress' => 'warning text-dark',
        'ignored' => 'secondary',
        default => 'danger',
    };
}
