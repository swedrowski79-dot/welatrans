<?php

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
$db = $config['db'];

$host = (string) ($db['host'] ?? '127.0.0.1');
$port = (string) ($db['port'] ?? '3306');
$database = (string) ($db['database'] ?? '');
$username = (string) ($db['username'] ?? '');
$password = (string) ($db['password'] ?? '');
$charset = (string) ($db['charset'] ?? 'utf8mb4');
$options = $db['options'] ?? [];

if ($database === '') {
    fwrite(STDERR, "DB_NAME darf nicht leer sein.\n");
    exit(1);
}

$schemaPath = __DIR__ . '/../schema.sql';
if (!is_file($schemaPath)) {
    fwrite(STDERR, "schema.sql wurde nicht gefunden: {$schemaPath}\n");
    exit(1);
}

try {
    $serverDsn = sprintf('mysql:host=%s;port=%s;charset=%s', $host, $port, $charset);
    $pdo = new PDO($serverDsn, $username, $password, $options);

    $databaseExists = databaseExists($pdo, $database);
    if (!$databaseExists) {
        $pdo->exec(sprintf(
            'CREATE DATABASE `%s` CHARACTER SET %s COLLATE %s',
            str_replace('`', '``', $database),
            validateMysqlName($charset, 'DB_CHARSET'),
            resolveCollation($pdo, $charset)
        ));
        output("Datenbank erstellt: {$database}");
    } else {
        output("Datenbank existiert bereits: {$database}");
    }

    $pdo->exec(sprintf('USE `%s`', str_replace('`', '``', $database)));

    $schema = file_get_contents($schemaPath);
    if ($schema === false) {
        throw new RuntimeException('schema.sql konnte nicht gelesen werden.');
    }

    importSchema($pdo, normalizeSchema($pdo, $schema, $charset));
    output('Tabellen aus schema.sql wurden angelegt/aktualisiert.');
    output('Setup abgeschlossen.');
} catch (Throwable $exception) {
    fwrite(STDERR, 'Setup fehlgeschlagen: ' . $exception->getMessage() . "\n");
    exit(1);
}

function databaseExists(PDO $pdo, string $database): bool
{
    $statement = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = :database');
    $statement->execute(['database' => $database]);

    return $statement->fetchColumn() !== false;
}

function resolveCollation(PDO $pdo, string $charset): string
{
    $preferred = $charset === 'utf8mb4' ? 'utf8mb4_0900_ai_ci' : '';
    if ($preferred !== '' && collationExists($pdo, $preferred)) {
        return validateMysqlName($preferred, 'Collation');
    }

    $fallback = $charset === 'utf8mb4' ? 'utf8mb4_unicode_ci' : '';
    if ($fallback !== '' && collationExists($pdo, $fallback)) {
        return validateMysqlName($fallback, 'Collation');
    }

    return validateMysqlName($charset . '_general_ci', 'Collation');
}

function collationExists(PDO $pdo, string $collation): bool
{
    $statement = $pdo->prepare('SELECT COLLATION_NAME FROM INFORMATION_SCHEMA.COLLATIONS WHERE COLLATION_NAME = :collation');
    $statement->execute(['collation' => $collation]);

    return $statement->fetchColumn() !== false;
}

function normalizeSchema(PDO $pdo, string $schema, string $charset): string
{
    if ($charset !== 'utf8mb4' || collationExists($pdo, 'utf8mb4_0900_ai_ci')) {
        return $schema;
    }

    return str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $schema);
}

function importSchema(PDO $pdo, string $schema): void
{
    $statement = '';
    $length = strlen($schema);
    $quote = null;

    for ($i = 0; $i < $length; $i++) {
        $char = $schema[$i];
        $next = $schema[$i + 1] ?? '';

        if ($quote === null && $char === '-' && $next === '-') {
            while ($i < $length && $schema[$i] !== "\n") {
                $i++;
            }
            continue;
        }

        if ($quote === null && $char === '/' && $next === '*') {
            $i += 2;
            while ($i < $length && !($schema[$i] === '*' && ($schema[$i + 1] ?? '') === '/')) {
                $i++;
            }
            $i++;
            continue;
        }

        if (($char === '\'' || $char === '"' || $char === '`') && ($i === 0 || $schema[$i - 1] !== '\\')) {
            $quote = $quote === $char ? null : ($quote ?? $char);
        }

        if ($char === ';' && $quote === null) {
            executeStatement($pdo, $statement);
            $statement = '';
            continue;
        }

        $statement .= $char;
    }

    executeStatement($pdo, $statement);
}

function executeStatement(PDO $pdo, string $statement): void
{
    $statement = trim($statement);
    if ($statement === '') {
        return;
    }

    $pdo->exec($statement);
}

function validateMysqlName(string $value, string $label): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $value)) {
        throw new RuntimeException($label . ' enthaelt ungueltige Zeichen.');
    }

    return $value;
}

function output(string $message): void
{
    fwrite(STDOUT, $message . "\n");
}
