<?php

declare(strict_types=1);

require __DIR__ . '/../config/bootstrap.php';

$command = $argv[1] ?? '';
$directory = $argv[2] ?? (__DIR__ . '/../storage/master-slave-batch');

$missingRepository = app('missingTranslationRepository');
$masterSlaveArticleExportService = app('masterSlaveArticleExportService');

if (!$missingRepository instanceof MissingTranslationRepository || !$masterSlaveArticleExportService instanceof MasterSlaveArticleExportService) {
    fwrite(STDERR, "Services konnten nicht initialisiert werden.\n");
    exit(1);
}

if ($command === '' || in_array($command, ['-h', '--help'], true)) {
    printUsage();
    exit(0);
}

try {
    $groups = loadMasterGroups($missingRepository);

    switch ($command) {
        case 'export-all':
            exportAll($groups, $masterSlaveArticleExportService, $directory);
            exit(0);

        case 'import-dir':
            importDirectory($groups, $masterSlaveArticleExportService, $directory);
            exit(0);

        default:
            fwrite(STDERR, "Unbekannter Befehl: {$command}\n\n");
            printUsage();
            exit(1);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

function printUsage(): void
{
    $script = basename(__FILE__);
    echo <<<TEXT
Verwendung:
  php scripts/{$script} export-all [zielverzeichnis]
  php scripts/{$script} import-dir [quellverzeichnis]

Ablauf:
  - export-all erstellt pro Master-Artikel genau eine JSON-Datei
  - import-dir verarbeitet diese JSON-Dateien nacheinander einzeln

Standardverzeichnis:
  storage/master-slave-batch

TEXT;
}

function loadMasterGroups(MissingTranslationRepository $missingRepository): array
{
    $groups = $missingRepository->getArticleOverview([]);

    usort($groups, static function (array $left, array $right): int {
        $leftKey = (string) ($left['master_article_number'] ?: ($left['master']['article_number'] ?? ''));
        $rightKey = (string) ($right['master_article_number'] ?: ($right['master']['article_number'] ?? ''));

        return strnatcasecmp($leftKey, $rightKey);
    });

    return array_values(array_filter($groups, static function (array $group): bool {
        return ($group['slaves'] ?? []) !== [] || !empty($group['master']['is_master']);
    }));
}

function exportAll(array $groups, MasterSlaveArticleExportService $service, string $directory): void
{
    ensureDirectory($directory);

    $exported = 0;
    foreach ($groups as $group) {
        $master = $group['master'];
        $articleId = trim((string) ($master['article_id'] ?? ''));
        if ($articleId === '') {
            continue;
        }

        $export = $service->buildExportForArticle($articleId);
        if ($export === null) {
            fwrite(STDERR, sprintf("[skip] %s: kein Export verfuegbar\n", describeGroup($group)));
            continue;
        }

        $masterNumber = trim((string) ($export['master_article_number'] ?? ''));
        $filename = buildJsonPath($directory, $masterNumber !== '' ? $masterNumber : describeGroup($group));
        $json = (string) ($export['json'] ?? '');
        if ($json === '') {
            fwrite(STDERR, sprintf("[skip] %s: leeres JSON\n", describeGroup($group)));
            continue;
        }

        file_put_contents($filename, $json);
        $exported++;

        echo sprintf(
            "[%d/%d] exportiert %s -> %s\n",
            $exported,
            count($groups),
            describeGroup($group),
            $filename
        );
    }

    echo sprintf("Fertig. %d JSON-Dateien einzeln erstellt.\n", $exported);
}

function importDirectory(array $groups, MasterSlaveArticleExportService $service, string $directory): void
{
    if (!is_dir($directory)) {
        throw new RuntimeException(sprintf('Verzeichnis nicht gefunden: %s', $directory));
    }

    $processed = 0;
    $importedArticles = 0;
    $importedRows = 0;

    foreach ($groups as $group) {
        $master = $group['master'];
        $articleId = trim((string) ($master['article_id'] ?? ''));
        $masterNumber = trim((string) ($group['master_article_number'] ?? ($master['article_number'] ?? '')));

        if ($articleId === '' || $masterNumber === '') {
            fwrite(STDERR, sprintf("[skip] %s: Artikel-ID oder Masternummer fehlt\n", describeGroup($group)));
            continue;
        }

        $filename = buildJsonPath($directory, $masterNumber);
        if (!is_file($filename)) {
            fwrite(STDERR, sprintf("[skip] %s: Datei fehlt (%s)\n", describeGroup($group), $filename));
            continue;
        }

        $payload = file_get_contents($filename);
        if ($payload === false || trim($payload) === '') {
            fwrite(STDERR, sprintf("[skip] %s: Datei ist leer (%s)\n", describeGroup($group), $filename));
            continue;
        }

        $processed++;
        $result = $service->importForArticle($articleId, $payload);
        $importedArticles += (int) ($result['articles'] ?? 0);
        $importedRows += (int) ($result['rows'] ?? 0);

        echo sprintf(
            "[%d/%d] importiert %s <- %s (%d Artikel, %d Sprachdatensaetze)\n",
            $processed,
            count($groups),
            describeGroup($group),
            $filename,
            (int) ($result['articles'] ?? 0),
            (int) ($result['rows'] ?? 0)
        );
    }

    echo sprintf(
        "Fertig. %d Dateien einzeln verarbeitet, %d Artikel und %d Sprachdatensaetze importiert.\n",
        $processed,
        $importedArticles,
        $importedRows
    );
}

function ensureDirectory(string $directory): void
{
    if (is_dir($directory)) {
        return;
    }

    if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException(sprintf('Verzeichnis konnte nicht erstellt werden: %s', $directory));
    }
}

function buildJsonPath(string $directory, string $name): string
{
    $sanitized = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($name)) ?? '';
    $sanitized = trim($sanitized, '-');
    if ($sanitized === '') {
        $sanitized = 'masterartikel';
    }

    return rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $sanitized . '.json';
}

function describeGroup(array $group): string
{
    $master = $group['master'] ?? [];
    $masterNumber = trim((string) ($group['master_article_number'] ?? ($master['article_number'] ?? '')));
    $articleId = trim((string) ($master['article_id'] ?? ''));

    return $masterNumber !== '' ? $masterNumber . ' [' . $articleId . ']' : $articleId;
}
