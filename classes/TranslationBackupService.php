<?php

declare(strict_types=1);

class TranslationBackupService
{
    private const BACKUP_LIMIT = 5;
    private const TABLES = [
        'article_translations',
        'attribute_name_translations',
        'attribute_translations',
        'category_translations',
        'missing_article_translations',
        'missing_attribute_translations',
        'missing_category_translations',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $backupDirectory
    ) {
        if (!is_dir($this->backupDirectory) && !mkdir($concurrentDirectory = $this->backupDirectory, 0775, true) && !is_dir($concurrentDirectory)) {
            throw new RuntimeException('Backup-Verzeichnis konnte nicht erstellt werden: ' . $this->backupDirectory);
        }
    }

    public function listBackups(): array
    {
        $backups = [];

        foreach ($this->listBackupPaths() as $path) {
            $backups[] = [
                'filename' => basename($path),
                'size' => filesize($path) ?: 0,
                'modified_at' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
            ];
        }

        usort(
            $backups,
            static fn (array $left, array $right): int => strcmp($right['modified_at'], $left['modified_at'])
        );

        return $backups;
    }

    public function createBackup(): string
    {
        $this->guardTablesExist();

        $filename = $this->nextBackupFilename('translations-backup');
        $path = $this->backupDirectory . '/' . $filename;
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Backup-Datei konnte nicht geschrieben werden.');
        }

        try {
            $this->writeBackupLine($handle, [
                'type' => 'meta',
                'created_at' => date('c'),
                'database' => (string) $this->pdo->query('SELECT DATABASE()')->fetchColumn(),
                'tables' => self::TABLES,
            ]);

            foreach (self::TABLES as $table) {
                $statement = $this->pdo->query('SELECT * FROM `' . $table . '` ORDER BY id ASC');
                while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                    $this->writeBackupLine($handle, [
                        'type' => 'row',
                        'table' => $table,
                        'data' => $row,
                    ]);
                }
            }
        } catch (Throwable $exception) {
            fclose($handle);
            @unlink($path);
            throw $exception;
        }

        fclose($handle);
        $this->pruneBackups();

        return $filename;
    }

    public function storeUploadedBackup(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload fehlgeschlagen.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Keine gueltige Upload-Datei gefunden.');
        }

        $filename = $this->nextBackupFilename(
            'translations-upload-' . $this->sanitizeFilename(pathinfo((string) ($file['name'] ?? 'backup'), PATHINFO_FILENAME))
        );
        $path = $this->backupDirectory . '/' . $filename;

        if (!move_uploaded_file($tmpName, $path)) {
            throw new RuntimeException('Upload-Datei konnte nicht gespeichert werden.');
        }

        try {
            $this->validateBackupFile($path);
        } catch (Throwable $exception) {
            @unlink($path);
            throw $exception;
        }

        $this->pruneBackups();

        return $filename;
    }

    public function restoreBackup(string $filename): void
    {
        $path = $this->resolveBackupPath($filename);
        $this->guardTablesExist();
        $this->validateBackupFile($path);

        $this->pdo->beginTransaction();

        try {
            foreach (array_reverse(self::TABLES) as $table) {
                $this->pdo->exec('DELETE FROM `' . $table . '`');
            }

            $this->processBackupFile(
                $path,
                function (array $entry): void {
                    if (($entry['type'] ?? '') !== 'row') {
                        return;
                    }

                    $table = (string) ($entry['table'] ?? '');
                    $data = $entry['data'] ?? null;
                    if (!in_array($table, self::TABLES, true) || !is_array($data)) {
                        throw new RuntimeException('Backup-Datei enthaelt ungueltige Datensaetze.');
                    }

                    $this->insertRow($table, $data);
                }
            );

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function getBackupForDownload(string $filename): array
    {
        $path = $this->resolveBackupPath($filename);

        return [
            'path' => $path,
            'filename' => basename($path),
            'mime_type' => 'application/x-ndjson',
            'size' => filesize($path) ?: 0,
        ];
    }

    public function getBackupDirectory(): string
    {
        return $this->backupDirectory;
    }

    private function validateBackupFile(string $path): void
    {
        $foundMeta = false;
        $seenTables = [];

        $this->processBackupFile(
            $path,
            static function (array $entry) use (&$foundMeta, &$seenTables): void {
                $type = $entry['type'] ?? '';

                if ($type === 'meta') {
                    $tables = $entry['tables'] ?? null;
                    if (!is_array($tables)) {
                        throw new RuntimeException('Backup-Datei enthaelt keine gueltigen Metadaten.');
                    }

                    $missing = array_values(array_diff(self::TABLES, $tables));
                    if ($missing !== []) {
                        throw new RuntimeException('Backup-Datei enthaelt nicht alle benoetigten Tabellen.');
                    }

                    $foundMeta = true;
                    return;
                }

                if ($type !== 'row') {
                    throw new RuntimeException('Backup-Datei enthaelt einen ungueltigen Eintragstyp.');
                }

                $table = (string) ($entry['table'] ?? '');
                $data = $entry['data'] ?? null;
                if (!in_array($table, self::TABLES, true) || !is_array($data)) {
                    throw new RuntimeException('Backup-Datei enthaelt ungueltige Tabellendaten.');
                }

                $seenTables[$table] = true;
            }
        );

        if (!$foundMeta) {
            throw new RuntimeException('Backup-Datei enthaelt keine Metazeile.');
        }

        $missingTables = array_values(array_diff(self::TABLES, array_keys($seenTables)));
        if (count($missingTables) === count(self::TABLES)) {
            return;
        }
    }

    private function processBackupFile(string $path, callable $callback): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Backup-Datei konnte nicht gelesen werden.');
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                $entry = json_decode($line, true);
                if (!is_array($entry)) {
                    throw new RuntimeException('Backup-Datei hat kein gueltiges NDJSON-Format.');
                }

                $callback($entry);
            }
        } finally {
            fclose($handle);
        }
    }

    private function writeBackupLine($handle, array $payload): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($json === false || fwrite($handle, $json . PHP_EOL) === false) {
            throw new RuntimeException('Backup-Datei konnte nicht geschrieben werden.');
        }
    }

    private function insertRow(string $table, array $row): void
    {
        if ($row === []) {
            return;
        }

        $columns = array_keys($row);
        $columnList = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));
        $placeholders = implode(', ', array_map(static fn (string $column): string => ':' . $column, $columns));
        $statement = $this->pdo->prepare(
            sprintf('INSERT INTO `%s` (%s) VALUES (%s)', $table, $columnList, $placeholders)
        );

        $statement->execute($row);
    }

    private function resolveBackupPath(string $filename): string
    {
        $basename = basename($filename);
        if ($basename === '' || !preg_match('/^[A-Za-z0-9._-]+\.jsonl$/', $basename)) {
            throw new RuntimeException('Ungueltiger Backup-Dateiname.');
        }

        $path = $this->backupDirectory . '/' . $basename;
        if (!is_file($path)) {
            throw new RuntimeException('Backup-Datei nicht gefunden.');
        }

        return $path;
    }

    private function pruneBackups(): void
    {
        $paths = $this->listBackupPaths();
        usort(
            $paths,
            static fn (string $left, string $right): int => (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0)
        );

        foreach (array_slice($paths, self::BACKUP_LIMIT) as $path) {
            @unlink($path);
        }
    }

    private function listBackupPaths(): array
    {
        return glob($this->backupDirectory . '/*.jsonl') ?: [];
    }

    private function nextBackupFilename(string $prefix): string
    {
        $timestamp = date('Ymd-His');
        $filename = sprintf('%s-%s.jsonl', $prefix, $timestamp);
        $path = $this->backupDirectory . '/' . $filename;
        $suffix = 1;

        while (is_file($path)) {
            $filename = sprintf('%s-%s-%d.jsonl', $prefix, $timestamp, $suffix++);
            $path = $this->backupDirectory . '/' . $filename;
        }

        return $filename;
    }

    private function guardTablesExist(): void
    {
        $statement = $this->pdo->query(
            "SELECT table_name
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name IN (
                   'article_translations',
                   'attribute_name_translations',
                   'attribute_translations',
                   'category_translations',
                   'missing_article_translations',
                   'missing_attribute_translations',
                   'missing_category_translations'
               )"
        );
        $existing = $statement->fetchAll(PDO::FETCH_COLUMN);
        $missing = array_values(array_diff(self::TABLES, $existing));

        if ($missing !== []) {
            throw new RuntimeException('Nicht alle Backup-Tabellen sind vorhanden: ' . implode(', ', $missing));
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?? 'backup';
        $sanitized = trim($sanitized, '-_.');

        return $sanitized !== '' ? $sanitized : 'backup';
    }
}
