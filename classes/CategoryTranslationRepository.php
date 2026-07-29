<?php

declare(strict_types=1);

class CategoryTranslationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByCategoryAndLanguage(string $categoryId, string $language): ?array
    {
        $sql = 'SELECT *
                FROM category_translations
                WHERE warengruppen_id = :category_id AND language = :language';

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'category_id' => $categoryId,
            'language' => $language,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findAllByCategoryId(string $categoryId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM category_translations
             WHERE warengruppen_id = :category_id
             ORDER BY FIELD(language, \'de\', \'en\', \'fr\', \'nl\'), language'
        );
        $statement->execute(['category_id' => $categoryId]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[$row['language']] = $row;
        }

        return $rows;
    }

    public function findCategoryBaseData(string $categoryId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM category_translations
             WHERE warengruppen_id = :category_id
             ORDER BY FIELD(language, \'de\', \'en\', \'fr\', \'nl\'), language
             LIMIT 1'
        );
        $statement->execute(['category_id' => $categoryId]);

        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'category_id' => (string) $row['warengruppen_id'],
            'category_name' => (string) ($row['original_name'] ?? ''),
            'language' => (string) ($row['language'] ?? 'de'),
            'status' => 'completed',
            'detected_at' => '',
            'last_checked_at' => '',
        ];
    }

    public function save(array $data): void
    {
        $this->pdo->beginTransaction();

        try {
            $existing = $this->findByCategoryAndLanguage($data['category_id'], $data['language']);

            if ($existing !== null) {
                $statement = $this->pdo->prepare(
                    "UPDATE category_translations
                     SET warengruppen_id = :category_id,
                         original_name = :original_name,
                         language = :language,
                         translated_name = :translated_name,
                         description = :description,
                         meta_description = :meta_description,
                         meta_title = :meta_title
                     WHERE id = :id"
                );
                $statement->execute($this->buildPayload($data, (int) $existing['id']));
            } else {
                $nextId = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM category_translations')->fetchColumn();
                $statement = $this->pdo->prepare(
                    "INSERT INTO category_translations (
                        id,
                        warengruppen_id,
                        original_name,
                        language,
                        translated_name,
                        description,
                        meta_description,
                        meta_title
                    ) VALUES (
                        :id,
                        :category_id,
                        :original_name,
                        :language,
                        :translated_name,
                        :description,
                        :meta_description,
                        :meta_title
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

    public function copyToCategoryId(string $sourceCategoryId, string $targetCategoryId, ?string $categoryName = null): void
    {
        foreach ($this->findAllByCategoryId($sourceCategoryId) as $language => $translation) {
            $translation['category_id'] = $targetCategoryId;
            $translation['category_name'] = $categoryName ?? $translation['category_name'];
            $translation['language'] = $language;
            $this->save($translation);
        }
    }

    public function moveToCategoryId(string $sourceCategoryId, string $targetCategoryId, ?string $categoryName = null): void
    {
        if ($sourceCategoryId === $targetCategoryId) {
            return;
        }

        $this->copyToCategoryId($sourceCategoryId, $targetCategoryId, $categoryName);
        $this->deleteByCategoryId($sourceCategoryId);
    }

    public function deleteByCategoryId(string $categoryId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM category_translations WHERE warengruppen_id = :category_id');
        $statement->execute(['category_id' => $categoryId]);
    }

    private function buildPayload(array $data, int $id): array
    {
        return [
            'id' => $id,
            'category_id' => $data['category_id'],
            'original_name' => $data['original_name'] ?? ($data['category_name'] ?? null),
            'language' => $data['language'],
            'translated_name' => $data['translated_name'] ?? null,
            'description' => $data['description'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
        ];
    }
}
