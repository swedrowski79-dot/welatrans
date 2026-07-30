<?php

declare(strict_types=1);

class ArticleTranslationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->ensureUpdatedAtColumn();
    }

    public function findByArticleAndLanguage(string $articleId, string $language): ?array
    {
        $sql = 'SELECT *
                FROM article_translations
                WHERE artikel_id = :article_id AND language = :language';

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'article_id' => $articleId,
            'language' => $language,
        ]);

        $row = $statement->fetch();

        return $row === false ? null : $this->applyStageDefaultArticleName($row);
    }

    public function findAllByArticleId(string $articleId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM article_translations
             WHERE artikel_id = :article_id
             ORDER BY FIELD(language, \'de\', \'en\', \'fr\', \'nl\'), language'
        );
        $statement->execute(['article_id' => $articleId]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $row = $this->applyStageDefaultArticleName($row);
            $rows[$row['language']] = $row;
        }

        return $rows;
    }

    public function findArticleBaseData(string $articleId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM article_translations
             WHERE artikel_id = :article_id
             ORDER BY FIELD(language, \'de\', \'en\', \'fr\', \'nl\'), language
             LIMIT 1'
        );
        $statement->execute(['article_id' => $articleId]);

        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        $stageDefaultName = $this->findStageDefaultArticleName($articleId);

        return [
            'article_id' => (string) $row['artikel_id'],
            'article_number' => (string) ($row['article_number'] ?? ''),
            'article_name' => $stageDefaultName ?? (string) ($row['article_name'] ?? ''),
            'language' => (string) ($row['language'] ?? 'de'),
            'status' => 'completed',
            'detected_at' => '',
            'last_checked_at' => '',
        ];
    }

    public function save(array $data): void
    {
        if (($data['language'] ?? '') === 'de') {
            $stageDefaultName = $this->findStageDefaultArticleName((string) $data['article_id']);
            if ($stageDefaultName !== null) {
                $data['article_name'] = $stageDefaultName;
            }
        }

        $this->pdo->beginTransaction();

        try {
            $existing = $this->findByArticleAndLanguage($data['article_id'], $data['language']);

            if ($existing !== null) {
                $statement = $this->pdo->prepare(
                    "UPDATE article_translations
                     SET artikel_id = :article_id,
                         article_number = :article_number,
                         master_article_number = :master_article_number,
                         language = :language,
                         article_name = :article_name,
                         intro_text = :intro_text,
                         description = :description,
                         technical_data_html = :technical_data_html,
                         attribute_name1 = :attribute_name1,
                         attribute_name2 = :attribute_name2,
                         attribute_name3 = :attribute_name3,
                         attribute_name4 = :attribute_name4,
                         attribute_value1 = :attribute_value1,
                         attribute_value2 = :attribute_value2,
                         attribute_value3 = :attribute_value3,
                         attribute_value4 = :attribute_value4,
                         meta_title = :meta_title,
                         meta_description = :meta_description,
                         is_master = :is_master,
                         source_directory = :source_directory
                     WHERE id = :id"
                );
                $statement->execute($this->buildPayload($data, (int) $existing['id']));
            } else {
                $nextId = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM article_translations')->fetchColumn();
                $statement = $this->pdo->prepare(
                    "INSERT INTO article_translations (
                        id,
                        artikel_id,
                        article_number,
                        master_article_number,
                        language,
                        article_name,
                        intro_text,
                        description,
                        technical_data_html,
                        attribute_name1,
                        attribute_name2,
                        attribute_name3,
                        attribute_name4,
                        attribute_value1,
                        attribute_value2,
                        attribute_value3,
                        attribute_value4,
                        meta_title,
                        meta_description,
                        is_master,
                        source_directory
                    ) VALUES (
                        :id,
                        :article_id,
                        :article_number,
                        :master_article_number,
                        :language,
                        :article_name,
                        :intro_text,
                        :description,
                        :technical_data_html,
                        :attribute_name1,
                        :attribute_name2,
                        :attribute_name3,
                        :attribute_name4,
                        :attribute_value1,
                        :attribute_value2,
                        :attribute_value3,
                        :attribute_value4,
                        :meta_title,
                        :meta_description,
                        :is_master,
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

    public function copyToArticleId(string $sourceArticleId, string $targetArticleId, ?string $articleNumber = null): void
    {
        foreach ($this->findAllByArticleId($sourceArticleId) as $language => $translation) {
            $translation['article_id'] = $targetArticleId;
            $translation['article_number'] = $articleNumber ?? $translation['article_number'];
            $translation['language'] = $language;
            $this->save($translation);
        }
    }

    public function moveToArticleId(string $sourceArticleId, string $targetArticleId, ?string $articleNumber = null): void
    {
        if ($sourceArticleId === $targetArticleId) {
            return;
        }

        $this->copyToArticleId($sourceArticleId, $targetArticleId, $articleNumber);
        $this->deleteByArticleId($sourceArticleId);
    }

    public function deleteByArticleId(string $articleId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM article_translations WHERE artikel_id = :article_id');
        $statement->execute(['article_id' => $articleId]);
    }

    private function buildPayload(array $data, int $id): array
    {
        return [
            'id' => $id,
            'article_id' => $data['article_id'],
            'article_number' => $data['article_number'] ?? null,
            'master_article_number' => $data['master_article_number'] ?? ($data['article_number'] ?? null),
            'language' => $data['language'],
            'article_name' => $data['article_name'] ?? null,
            'intro_text' => $data['intro_text'] ?? null,
            'description' => $data['description'] ?? null,
            'technical_data_html' => $data['technical_data_html'] ?? null,
            'attribute_name1' => $data['attribute_name1'] ?? null,
            'attribute_name2' => $data['attribute_name2'] ?? null,
            'attribute_name3' => $data['attribute_name3'] ?? null,
            'attribute_name4' => $data['attribute_name4'] ?? null,
            'attribute_value1' => $data['attribute_value1'] ?? null,
            'attribute_value2' => $data['attribute_value2'] ?? null,
            'attribute_value3' => $data['attribute_value3'] ?? null,
            'attribute_value4' => $data['attribute_value4'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'is_master' => $data['is_master'] ?? null,
            'source_directory' => $data['source_directory'] ?? null,
        ];
    }

    private function applyStageDefaultArticleName(array $row): array
    {
        if (($row['language'] ?? '') !== 'de') {
            return $row;
        }

        $stageDefaultName = $this->findStageDefaultArticleName((string) ($row['artikel_id'] ?? ''));
        if ($stageDefaultName !== null) {
            $row['article_name'] = $stageDefaultName;
        }

        return $row;
    }

    private function findStageDefaultArticleName(string $articleId): ?string
    {
        $articleId = trim($articleId);
        if ($articleId === '') {
            return null;
        }

        try {
            $statement = $this->pdo->prepare(
                'SELECT name_default
                 FROM stage_sync.stage_products
                 WHERE afs_artikel_id = :article_id
                 LIMIT 1'
            );
            $statement->execute(['article_id' => $articleId]);
            $value = $statement->fetchColumn();
        } catch (Throwable) {
            return null;
        }

        return $value === false ? null : trim((string) $value);
    }

    private function ensureUpdatedAtColumn(): void
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name = 'article_translations'
               AND column_name = 'updated_at'"
        );
        $statement->execute();

        if ((int) $statement->fetchColumn() > 0) {
            return;
        }

        $this->pdo->exec(
            "ALTER TABLE article_translations
             ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
        );
    }
}
