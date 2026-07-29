<?php

declare(strict_types=1);

require __DIR__ . '/../config/bootstrap.php';

$command = $argv[1] ?? '';
$directory = $argv[2] ?? (__DIR__ . '/../test/export/missing-online');
$manifestPath = $argv[3] ?? (rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'manifest.json');

$missingRepository = app('missingTranslationRepository');
$masterSlaveService = app('masterSlaveArticleExportService');
$singleArticleService = app('singleArticleTranslationService');

if (
    !$missingRepository instanceof MissingTranslationRepository
    || !$masterSlaveService instanceof MasterSlaveArticleExportService
    || !$singleArticleService instanceof SingleArticleTranslationService
) {
    fwrite(STDERR, "Services konnten nicht initialisiert werden.\n");
    exit(1);
}

if ($command === '' || in_array($command, ['-h', '--help'], true)) {
    printUsage();
    exit(0);
}

try {
    if ($command === 'export') {
        exportMissingOnlineArticles(
            $missingRepository,
            $masterSlaveService,
            $singleArticleService,
            $directory
        );
        exit(0);
    }

    if ($command === 'import-dir') {
        importResults($masterSlaveService, $singleArticleService, $directory, $manifestPath);
        exit(0);
    }

    throw new RuntimeException('Unbekannter Befehl: ' . $command);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

function printUsage(): void
{
    $script = basename(__FILE__);
    echo <<<TEXT
Verwendung:
  php scripts/{$script} export [exportverzeichnis]
  php scripts/{$script} import-dir [ergebnisverzeichnis] [manifest.json]

Der Export enthält ausschließlich Online-Artikelgruppen mit fehlenden Übersetzungen.
Beim Import wird pro Manifest-Eintrag eine <dateiname>-ergebnis.json erwartet.

TEXT;
}

function exportMissingOnlineArticles(
    MissingTranslationRepository $repository,
    MasterSlaveArticleExportService $masterSlaveService,
    SingleArticleTranslationService $singleArticleService,
    string $directory
): void {
    ensureEmptyDirectory($directory);

    $filters = [
        'article_id' => '',
        'article_number' => '',
        'article_name' => '',
        'overall_status' => 'missing',
        'online_status' => 'online',
        'sort_by' => 'article_number',
        'sort_dir' => 'asc',
    ];
    $groups = $repository->getArticleOverview($filters);
    $manifest = [
        'created_at' => gmdate(DATE_ATOM),
        'group_count' => count($groups),
        'entries' => [],
    ];

    foreach ($groups as $index => $group) {
        $master = $group['master'] ?? [];
        $members = array_merge([$master], $group['slaves'] ?? []);
        $missingMembers = array_values(array_filter(
            $members,
            static fn (array $member): bool => ($member['overall_status'] ?? 'missing') !== 'completed'
        ));
        if ($missingMembers === []) {
            continue;
        }

        $articleId = trim((string) ($master['article_id'] ?? ''));
        $groupNumber = trim((string) ($group['master_article_number'] ?? ($master['article_number'] ?? '')));
        $isMasterGroup = ($group['slaves'] ?? []) !== [] || !empty($master['is_master']);
        $export = $isMasterGroup
            ? $masterSlaveService->buildExportForArticle($articleId)
            : $singleArticleService->buildExportForArticle($articleId);

        if ($export === null) {
            throw new RuntimeException(sprintf(
                'Kein Export für %s [%s] verfügbar.',
                $groupNumber,
                $articleId
            ));
        }

        $basename = sanitizeFilename($groupNumber !== '' ? $groupNumber : $articleId);
        $sourceFilename = $basename . '.json';
        $resultFilename = $basename . '-ergebnis.json';
        $json = trim((string) ($export['json'] ?? ''));
        if ($json === '') {
            throw new RuntimeException('Leerer Export für ' . $groupNumber);
        }

        if (file_put_contents($directory . DIRECTORY_SEPARATOR . $sourceFilename, $json . "\n") === false) {
            throw new RuntimeException('Exportdatei konnte nicht geschrieben werden: ' . $sourceFilename);
        }

        $manifest['entries'][] = [
            'type' => $isMasterGroup ? 'master' : 'single',
            'article_id' => $articleId,
            'group_number' => $groupNumber,
            'source_file' => $sourceFilename,
            'result_file' => $resultFilename,
            'missing_articles' => array_map(
                static fn (array $member): array => [
                    'article_id' => (string) ($member['article_id'] ?? ''),
                    'article_number' => (string) ($member['article_number'] ?? ''),
                ],
                $missingMembers
            ),
        ];

        echo sprintf(
            "[%d/%d] %s exportiert (%d fehlende Artikel)\n",
            $index + 1,
            count($groups),
            $sourceFilename,
            count($missingMembers)
        );
    }

    $manifest['missing_article_count'] = array_sum(array_map(
        static fn (array $entry): int => count($entry['missing_articles'] ?? []),
        $manifest['entries']
    ));
    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (
        $manifestJson === false
        || file_put_contents($directory . DIRECTORY_SEPARATOR . 'manifest.json', $manifestJson . "\n") === false
    ) {
        throw new RuntimeException('Manifest konnte nicht geschrieben werden.');
    }

    echo sprintf(
        "Fertig. %d Gruppen mit %d fehlenden Online-Artikeln exportiert.\n",
        count($manifest['entries']),
        $manifest['missing_article_count']
    );
}

function importResults(
    MasterSlaveArticleExportService $masterSlaveService,
    SingleArticleTranslationService $singleArticleService,
    string $directory,
    string $manifestPath
): void {
    if (!is_dir($directory)) {
        throw new RuntimeException('Ergebnisverzeichnis nicht gefunden: ' . $directory);
    }
    if (!is_file($manifestPath)) {
        throw new RuntimeException('Manifest nicht gefunden: ' . $manifestPath);
    }

    $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    $entries = is_array($manifest['entries'] ?? null) ? $manifest['entries'] : [];
    $importedFiles = 0;
    $importedArticles = 0;
    $importedRows = 0;

    foreach ($entries as $entry) {
        $resultFilename = basename((string) ($entry['result_file'] ?? ''));
        $articleId = trim((string) ($entry['article_id'] ?? ''));
        $type = (string) ($entry['type'] ?? '');
        $path = $directory . DIRECTORY_SEPARATOR . $resultFilename;
        if ($resultFilename === '' || !is_file($path)) {
            throw new RuntimeException('Ergebnisdatei fehlt: ' . $path);
        }

        $payload = file_get_contents($path);
        if ($payload === false || trim($payload) === '') {
            throw new RuntimeException('Ergebnisdatei ist leer: ' . $path);
        }

        $result = $type === 'master'
            ? $masterSlaveService->importForArticle($articleId, $payload)
            : $singleArticleService->importForArticle($articleId, $payload);
        $importedFiles++;
        $importedArticles += (int) ($result['articles'] ?? 0);
        $importedRows += (int) ($result['rows'] ?? 0);

        echo sprintf(
            "[%d/%d] %s importiert (%d Artikel, %d Sprachdatensätze)\n",
            $importedFiles,
            count($entries),
            $resultFilename,
            (int) ($result['articles'] ?? 0),
            (int) ($result['rows'] ?? 0)
        );
    }

    echo sprintf(
        "Fertig. %d Dateien, %d Artikel und %d Sprachdatensätze importiert.\n",
        $importedFiles,
        $importedArticles,
        $importedRows
    );
}

function ensureEmptyDirectory(string $directory): void
{
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Verzeichnis konnte nicht erstellt werden: ' . $directory);
    }

    $entries = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*');
    if ($entries !== false && $entries !== []) {
        throw new RuntimeException('Exportverzeichnis ist nicht leer: ' . $directory);
    }
}

function sanitizeFilename(string $value): string
{
    $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($value)) ?? '';
    $value = trim($value, '-');

    return $value !== '' ? $value : 'artikel';
}
