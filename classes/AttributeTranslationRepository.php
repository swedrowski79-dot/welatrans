<?php

declare(strict_types=1);

class AttributeTranslationRepository
{
    private const SUPPORTED_LANGUAGES = ['de', 'en', 'fr', 'nl'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByAttributeAndLanguage(string $articleId, string $sortOrder, string $language): ?array
    {
        if ($language === 'de') {
            return $this->findSourceByAttributeAndLanguage($articleId, $sortOrder, $language);
        }

        return $this->findLocalByAttributeAndLanguage($articleId, $sortOrder, $language);
    }

    public function findAllByAttributeKey(string $articleId, string $sortOrder): array
    {
        $rows = [];
        $source = $this->findSourceByAttributeAndLanguage($articleId, $sortOrder, 'de');
        if ($source !== null) {
            $rows['de'] = $source;
        }

        foreach ($this->findAllLocalByAttributeKey($articleId, $sortOrder) as $language => $row) {
            $rows[$language] = $row;
        }

        $sorted = [];
        foreach (self::SUPPORTED_LANGUAGES as $language) {
            if (isset($rows[$language])) {
                $sorted[$language] = $rows[$language];
            }
        }

        return $sorted;
    }

    public function findAttributeBaseData(string $articleId, string $sortOrder): ?array
    {
        $row = $this->findSourceByAttributeAndLanguage($articleId, $sortOrder, 'de');
        if ($row === null) {
            return null;
        }

        return [
            'article_id' => (string) ($row['article_id'] ?? ''),
            'article_number' => (string) ($row['article_number'] ?? ''),
            'sort_order' => (string) ($row['sort_order'] ?? ''),
            'attribute_name' => (string) ($row['attribute_name'] ?? ''),
            'attribute_value' => (string) ($row['attribute_value'] ?? ''),
            'source_directory' => (string) ($row['source_directory'] ?? ''),
            'language' => 'de',
            'status' => 'completed',
            'detected_at' => '',
            'last_checked_at' => '',
        ];
    }

    public function save(array $data): void
    {
        $this->pdo->beginTransaction();

        try {
            $existing = $this->findLocalByAttributeAndLanguage(
                (string) $data['article_id'],
                (string) $data['sort_order'],
                (string) $data['language']
            );

            if ($existing !== null) {
                $statement = $this->pdo->prepare(
                    "UPDATE attribute_translations
                     SET article_id = :article_id,
                         article_number = :article_number,
                         sort_order = :sort_order,
                         language = :language,
                         attribute_name = :attribute_name,
                         attribute_value = :attribute_value,
                         source_directory = :source_directory
                     WHERE id = :id"
                );
                $statement->execute($this->buildPayload($data, (int) $existing['id']));
            } else {
                $nextId = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM attribute_translations')->fetchColumn();
                $statement = $this->pdo->prepare(
                    "INSERT INTO attribute_translations (
                        id,
                        article_id,
                        article_number,
                        sort_order,
                        language,
                        attribute_name,
                        attribute_value,
                        source_directory
                    ) VALUES (
                        :id,
                        :article_id,
                        :article_number,
                        :sort_order,
                        :language,
                        :attribute_name,
                        :attribute_value,
                        :source_directory
                    )"
                );
                $statement->execute($this->buildPayload($data, $nextId));
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    private function findLocalByAttributeAndLanguage(string $articleId, string $sortOrder, string $language): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM attribute_translations
             WHERE article_id = :article_id
               AND sort_order = :sort_order
               AND language = :language
             LIMIT 1'
        );
        $statement->execute([
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
            'language' => $language,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    private function findAllLocalByAttributeKey(string $articleId, string $sortOrder): array
    {
        $statement = $this->pdo->prepare(
            "SELECT *
             FROM attribute_translations
             WHERE article_id = :article_id
               AND sort_order = :sort_order
             ORDER BY FIELD(language, 'de', 'en', 'fr', 'nl'), language"
        );
        $statement->execute([
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
        ]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[(string) $row['language']] = $row;
        }

        return $rows;
    }

    private function findSourceByAttributeAndLanguage(string $articleId, string $sortOrder, string $language): ?array
    {
        if ($language !== 'de') {
            return null;
        }

        foreach ($this->loadSourceAttributeRows() as $row) {
            if ((string) ($row['article_id'] ?? '') !== $articleId) {
                continue;
            }

            if ((string) ($row['sort_order'] ?? '') !== $sortOrder) {
                continue;
            }

            return $row;
        }

        return null;
    }

    private function loadSourceAttributeRows(): array
    {
        $statement = $this->pdo->query(
            "SELECT artikel_id, article_number, source_directory,
                    attribute_name1, attribute_value1,
                    attribute_name2, attribute_value2,
                    attribute_name3, attribute_value3,
                    attribute_name4, attribute_value4
             FROM article_translations
             WHERE language = 'de'"
        );

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $articleId = trim((string) ($row['artikel_id'] ?? ''));
            $articleNumber = trim((string) ($row['article_number'] ?? ''));
            $resolvedId = $articleId !== '' ? $articleId : $articleNumber;
            if ($resolvedId === '') {
                continue;
            }

            for ($index = 1; $index <= 4; $index++) {
                $attributeName = trim((string) ($row['attribute_name' . $index] ?? ''));
                $attributeValue = trim((string) ($row['attribute_value' . $index] ?? ''));
                if ($attributeName === '' && $attributeValue === '') {
                    continue;
                }

                $rows[$this->buildAttributeRowKey($resolvedId, (string) $index)] = [
                    'article_id' => $resolvedId,
                    'article_number' => $articleNumber,
                    'sort_order' => (string) $index,
                    'language' => 'de',
                    'attribute_name' => $attributeName,
                    'attribute_value' => $attributeValue,
                    'source_directory' => (string) ($row['source_directory'] ?? ''),
                ];
            }
        }

        foreach ($this->pdo->query(
            "SELECT article_id, article_number, sort_order, attribute_name, attribute_value, source_directory
             FROM attribute_translations
             WHERE language = 'de'"
        )->fetchAll() as $row) {
            if (!$this->hasAttributeContent($row)) {
                continue;
            }

            $articleId = trim((string) ($row['article_id'] ?? ''));
            $sortOrder = trim((string) ($row['sort_order'] ?? ''));
            if ($articleId === '' || $sortOrder === '') {
                continue;
            }

            $key = $this->buildAttributeRowKey($articleId, $sortOrder);
            if (isset($rows[$key])) {
                continue;
            }

            $rows[$key] = [
                'article_id' => $articleId,
                'article_number' => trim((string) ($row['article_number'] ?? '')),
                'sort_order' => $sortOrder,
                'language' => 'de',
                'attribute_name' => trim((string) ($row['attribute_name'] ?? '')),
                'attribute_value' => trim((string) ($row['attribute_value'] ?? '')),
                'source_directory' => (string) ($row['source_directory'] ?? ''),
            ];
        }

        return array_values($rows);
    }

    private function buildAttributeRowKey(string $articleId, string $sortOrder): string
    {
        return $articleId . '#' . $sortOrder;
    }

    private function hasAttributeContent(array $row): bool
    {
        return trim((string) ($row['attribute_name'] ?? '')) !== ''
            || trim((string) ($row['attribute_value'] ?? '')) !== '';
    }

    private function buildPayload(array $data, int $id): array
    {
        return [
            'id' => $id,
            'article_id' => $data['article_id'],
            'article_number' => $data['article_number'] ?? null,
            'sort_order' => $data['sort_order'],
            'language' => $data['language'],
            'attribute_name' => $data['attribute_name'] ?? null,
            'attribute_value' => $data['attribute_value'] ?? null,
            'source_directory' => $data['source_directory'] ?? null,
        ];
    }
}
