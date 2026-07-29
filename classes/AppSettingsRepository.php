<?php

declare(strict_types=1);

class AppSettingsRepository
{
    private bool $schemaEnsured = false;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getMany(array $defaults): array
    {
        $this->ensureSchema();

        if ($defaults === []) {
            return [];
        }

        $keys = array_keys($defaults);
        $placeholders = implode(', ', array_fill(0, count($keys), '?'));
        $statement = $this->pdo->prepare(
            sprintf('SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN (%s)', $placeholders)
        );
        $statement->execute($keys);

        $values = $defaults;
        foreach ($statement->fetchAll() as $row) {
            $values[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }

        return $values;
    }

    public function saveMany(array $settings): void
    {
        $this->ensureSchema();

        if ($settings === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            "INSERT INTO app_settings (setting_key, setting_value, updated_at)
             VALUES (:setting_key, :setting_value, NOW())
             ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = NOW()"
        );

        foreach ($settings as $key => $value) {
            $statement->execute([
                'setting_key' => $key,
                'setting_value' => $value,
            ]);
        }
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $this->schemaEnsured = true;
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL,
                setting_value MEDIUMTEXT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }
}
