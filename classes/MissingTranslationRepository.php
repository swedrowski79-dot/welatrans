<?php

declare(strict_types=1);

class MissingTranslationRepository
{
    private const SUPPORTED_LANGUAGES = ['de', 'en', 'fr', 'nl'];
    private const REQUIRED_MISSING_TABLES = [
        'missing_article_translations',
        'missing_category_translations',
    ];
    private bool $attributeTrackingEnsured = false;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getMissingTableNames(): array
    {
        $statement = $this->pdo->query(
            "SELECT table_name
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
               AND table_name IN ('missing_article_translations', 'missing_category_translations', 'missing_attribute_translations')"
        );

        $existing = $statement->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_diff(self::REQUIRED_MISSING_TABLES, $existing));
    }

    public function hasTrackingTables(): bool
    {
        return $this->getMissingTableNames() === [];
    }

    public function getLanguages(): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $sql = "SELECT language
                FROM (
                    SELECT language FROM missing_article_translations
                    UNION
                    SELECT language FROM missing_category_translations
                ) AS languages
                ORDER BY language";

        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDashboardStats(?string $language = null): array
    {
        if (!$this->hasTrackingTables()) {
            return [
                'missing_articles' => 0,
                'missing_categories' => 0,
                'missing_attributes' => 0,
                'done_total' => 0,
            ];
        }

        return [
            'missing_articles' => $this->countByStatus('missing_article_translations', $language, false),
            'missing_categories' => $this->countByStatus('missing_category_translations', $language, false),
            'missing_attributes' => $this->countAttributeStatuses($language, false),
            'done_total' => $this->countByStatus('missing_article_translations', $language, true)
                + $this->countByStatus('missing_category_translations', $language, true)
                + $this->countAttributeStatuses($language, true),
        ];
    }

    public function getMissingArticles(array $filters): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $conditions = [];
        $params = [];

        if ($filters['language'] !== '') {
            $conditions[] = 'language = :language';
            $params['language'] = $filters['language'];
        }

        if ($filters['status'] !== '') {
            $conditions[] = 'status = :status';
            $params['status'] = $filters['status'];
        }

        if ($filters['search'] !== '') {
            $conditions[] = '(article_id LIKE :search OR article_number LIKE :search OR article_name LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        $sql = 'SELECT id, article_id, article_number, article_name, language, status, detected_at, last_checked_at
                FROM missing_article_translations';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY
                    CASE status
                        WHEN \'missing\' THEN 1
                        WHEN \'in_progress\' THEN 2
                        WHEN \'ignored\' THEN 3
                        WHEN \'done\' THEN 4
                        ELSE 5
                    END,
                    detected_at ASC,
                    article_id ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public function getArticleOverview(array $filters): array
    {
        $stageProducts = $this->loadStageProductArticleMap();
        $rows = [];

        foreach ($this->pdo->query(
            "SELECT artikel_id, article_number, master_article_number, is_master, article_name, language, updated_at
             FROM article_translations"
        )->fetchAll() as $translation) {
            $id = (string) $translation['artikel_id'];
            if ($id === '') {
                continue;
            }

            $row = &$rows[$id];
            if (!isset($row)) {
                $row = $this->createArticleOverviewRow($id);
            }

            $row['article_number'] = $row['article_number'] ?: (string) ($translation['article_number'] ?? '');
            $row['master_article_number'] = $row['master_article_number'] ?: (string) ($translation['master_article_number'] ?? '');
            $row['is_master'] = $row['is_master'] || $this->isTruthyValue($translation['is_master'] ?? null);
            $row['article_name'] = $row['article_name'] ?: (string) ($translation['article_name'] ?? '');
            $this->applyStageProductArticleMeta($row, $stageProducts);
            $row['languages'][$translation['language']] = 'completed';
            $row['edit_language'] ??= $translation['language'];
            $row['last_edited_at'] = $this->maxDate($row['last_edited_at'], (string) ($translation['updated_at'] ?? ''));
            unset($row);
        }

        foreach ($this->pdo->query(
            "SELECT article_id, article_number, article_name, language, status, detected_at, last_checked_at
             FROM missing_article_translations"
        )->fetchAll() as $missing) {
            $id = (string) $missing['article_id'];
            $row = &$rows[$id];
            if (!isset($row)) {
                $row = $this->createArticleOverviewRow($id);
            }

            $row['article_number'] = $row['article_number'] ?: (string) ($missing['article_number'] ?? '');
            $row['article_name'] = $row['article_name'] ?: (string) ($missing['article_name'] ?? '');
            $this->applyStageProductArticleMeta($row, $stageProducts);
            $row['detected_at'] = $this->minDate($row['detected_at'], (string) $missing['detected_at']);
            $row['last_checked_at'] = $this->maxDate($row['last_checked_at'], (string) $missing['last_checked_at']);
            $row['languages'][$missing['language']] = (string) $missing['status'];
            $row['edit_language'] ??= $missing['language'];
            unset($row);
        }

        $items = [];
        foreach ($rows as $row) {
            $row['overall_status'] = $this->calculateOverallStatus($row['languages']);
            if (!$this->matchesArticleOnlineFilter($row, $filters)) {
                continue;
            }

            $items[] = $row;
        }

        return $this->groupArticleOverviewItems($items, $filters);
    }

    public function findArticleOverviewItem(string $articleId): ?array
    {
        $articleId = trim($articleId);
        if ($articleId === '') {
            return null;
        }

        $stageProducts = $this->loadStageProductArticleMap();
        $row = $this->createArticleOverviewRow($articleId);
        $found = false;

        $translationStatement = $this->pdo->prepare(
            "SELECT artikel_id, article_number, master_article_number, is_master, article_name, language, updated_at
             FROM article_translations
             WHERE artikel_id = :article_id"
        );
        $translationStatement->execute(['article_id' => $articleId]);

        foreach ($translationStatement->fetchAll() as $translation) {
            $found = true;
            $row['article_number'] = $row['article_number'] ?: (string) ($translation['article_number'] ?? '');
            $row['master_article_number'] = $row['master_article_number'] ?: (string) ($translation['master_article_number'] ?? '');
            $row['is_master'] = $row['is_master'] || $this->isTruthyValue($translation['is_master'] ?? null);
            $row['article_name'] = $row['article_name'] ?: (string) ($translation['article_name'] ?? '');
            $this->applyStageProductArticleMeta($row, $stageProducts);
            $row['languages'][$translation['language']] = 'completed';
            $row['edit_language'] ??= $translation['language'];
            $row['last_edited_at'] = $this->maxDate($row['last_edited_at'], (string) ($translation['updated_at'] ?? ''));
        }

        if ($this->hasTrackingTables()) {
            $missingStatement = $this->pdo->prepare(
                "SELECT article_id, article_number, article_name, language, status, detected_at, last_checked_at
                 FROM missing_article_translations
                 WHERE article_id = :article_id"
            );
            $missingStatement->execute(['article_id' => $articleId]);

            foreach ($missingStatement->fetchAll() as $missing) {
                $found = true;
                $row['article_number'] = $row['article_number'] ?: (string) ($missing['article_number'] ?? '');
                $row['article_name'] = $row['article_name'] ?: (string) ($missing['article_name'] ?? '');
                $this->applyStageProductArticleMeta($row, $stageProducts);
                $row['detected_at'] = $this->minDate($row['detected_at'], (string) ($missing['detected_at'] ?? ''));
                $row['last_checked_at'] = $this->maxDate($row['last_checked_at'], (string) ($missing['last_checked_at'] ?? ''));
                $row['languages'][$missing['language']] = (string) ($missing['status'] ?? 'missing');
                $row['edit_language'] ??= $missing['language'];
            }
        }

        $this->applyStageProductArticleMeta($row, $stageProducts);
        if (!$found && $row['article_number'] === '' && $row['article_name'] === '' && !$row['is_master']) {
            return null;
        }

        $row['overall_status'] = $this->calculateOverallStatus($row['languages']);

        return $row;
    }

    public function getMissingCategories(array $filters): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $conditions = [];
        $params = [];

        if ($filters['language'] !== '') {
            $conditions[] = 'language = :language';
            $params['language'] = $filters['language'];
        }

        if ($filters['status'] !== '') {
            $conditions[] = 'status = :status';
            $params['status'] = $filters['status'];
        }

        if ($filters['search'] !== '') {
            $conditions[] = '(category_id LIKE :search OR category_name LIKE :search)';
            $params['search'] = '%' . $filters['search'] . '%';
        }

        $sql = 'SELECT id, category_id, category_name, language, status, detected_at, last_checked_at
                FROM missing_category_translations';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY
                    CASE status
                        WHEN \'missing\' THEN 1
                        WHEN \'in_progress\' THEN 2
                        WHEN \'ignored\' THEN 3
                        WHEN \'done\' THEN 4
                        ELSE 5
                    END,
                    detected_at ASC,
                    category_id ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public function getCategoryOverview(array $filters): array
    {
        $rows = [];

        foreach ($this->pdo->query(
            "SELECT warengruppen_id, original_name, language
             FROM category_translations"
        )->fetchAll() as $translation) {
            $id = (string) $translation['warengruppen_id'];
            if ($id === '') {
                continue;
            }

            $row = &$rows[$id];
            if (!isset($row)) {
                $row = $this->createCategoryOverviewRow($id);
            }

            $row['category_name'] = $row['category_name'] ?: (string) ($translation['original_name'] ?? '');
            $row['languages'][$translation['language']] = 'completed';
            $row['edit_language'] ??= $translation['language'];
            unset($row);
        }

        foreach ($this->pdo->query(
            "SELECT category_id, category_name, language, status, detected_at, last_checked_at
             FROM missing_category_translations"
        )->fetchAll() as $missing) {
            $id = (string) $missing['category_id'];
            $row = &$rows[$id];
            if (!isset($row)) {
                $row = $this->createCategoryOverviewRow($id);
            }

            $row['category_name'] = $row['category_name'] ?: (string) ($missing['category_name'] ?? '');
            $row['detected_at'] = $this->minDate($row['detected_at'], (string) $missing['detected_at']);
            $row['last_checked_at'] = $this->maxDate($row['last_checked_at'], (string) $missing['last_checked_at']);
            $row['languages'][$missing['language']] = (string) $missing['status'];
            $row['edit_language'] ??= $missing['language'];
            unset($row);
        }

        $items = [];
        foreach ($rows as $row) {
            $row['overall_status'] = $this->calculateOverallStatus($row['languages']);

            if (($filters['category_id'] ?? '') !== '' && stripos($row['category_id'], $filters['category_id']) === false) {
                continue;
            }

            if (($filters['category_name'] ?? '') !== '' && stripos($row['category_name'], $filters['category_name']) === false) {
                continue;
            }

            if (($filters['overall_status'] ?? '') !== '' && $row['overall_status'] !== $filters['overall_status']) {
                continue;
            }

            $items[] = $row;
        }

        usort($items, function (array $left, array $right): int {
            $statusOrder = ['missing' => 1, 'in_progress' => 2, 'completed' => 3];
            $compare = ($statusOrder[$left['overall_status']] ?? 9) <=> ($statusOrder[$right['overall_status']] ?? 9);
            if ($compare !== 0) {
                return $compare;
            }

            return strnatcasecmp($left['category_id'], $right['category_id']);
        });

        return $items;
    }

    public function getAttributeOverview(array $filters): array
    {
        $this->ensureAttributeTrackingRows();

        $rows = [];

        foreach ($this->loadSourceAttributeRows() as $translation) {
            $key = $this->buildAttributeRowKey(
                (string) ($translation['article_id'] ?? ''),
                (string) ($translation['sort_order'] ?? '')
            );
            $row = &$rows[$key];
            if (!isset($row)) {
                $row = $this->createAttributeOverviewRow(
                    (string) ($translation['article_id'] ?? ''),
                    (string) ($translation['sort_order'] ?? '')
                );
            }

            $row['article_number'] = $row['article_number'] ?: (string) ($translation['article_number'] ?? '');
            $row['source_directory'] = $row['source_directory'] ?: (string) ($translation['source_directory'] ?? '');
            $row['attribute_name'] = $row['attribute_name'] ?: (string) ($translation['attribute_name'] ?? '');
            $row['attribute_value'] = $row['attribute_value'] ?: (string) ($translation['attribute_value'] ?? '');
            $row['languages']['de'] = 'completed';
            $row['edit_language'] ??= 'de';
            unset($row);
        }

        foreach ($this->loadSourceAttributeRows() as $translation) {
            $key = $this->buildAttributeRowKey((string) $translation['article_id'], (string) $translation['sort_order']);
            $row = &$rows[$key];
            if (!isset($row)) {
                continue;
            }

            foreach (['en', 'fr', 'nl'] as $language) {
                if ($this->hasCompleteGlossaryTranslation($translation, $language)) {
                    $row['languages'][$language] = 'completed';
                    $row['edit_language'] ??= $language;
                }
            }
            unset($row);
        }

        foreach ($this->pdo->query(
            "SELECT article_id, article_number, sort_order, attribute_name, attribute_value, source_directory, language, status, detected_at, last_checked_at
             FROM missing_attribute_translations"
        )->fetchAll() as $missing) {
            $key = $this->buildAttributeRowKey((string) $missing['article_id'], (string) $missing['sort_order']);
            $row = &$rows[$key];
            if (!isset($row)) {
                $row = $this->createAttributeOverviewRow((string) $missing['article_id'], (string) $missing['sort_order']);
            }

            $row['article_number'] = $row['article_number'] ?: (string) ($missing['article_number'] ?? '');
            $row['attribute_name'] = $row['attribute_name'] ?: (string) ($missing['attribute_name'] ?? '');
            $row['attribute_value'] = $row['attribute_value'] ?: (string) ($missing['attribute_value'] ?? '');
            $row['source_directory'] = $row['source_directory'] ?: (string) ($missing['source_directory'] ?? '');
            $row['detected_at'] = $this->minDate($row['detected_at'], (string) $missing['detected_at']);
            $row['last_checked_at'] = $this->maxDate($row['last_checked_at'], (string) $missing['last_checked_at']);
            $row['languages'][$missing['language']] = (string) $missing['status'];
            if (in_array((string) $missing['status'], ['missing', 'in_progress'], true)) {
                $row['edit_language'] = (string) $missing['language'];
            } else {
                $row['edit_language'] ??= (string) $missing['language'];
            }
            unset($row);
        }

        $items = [];
        foreach ($rows as $row) {
            $row['overall_status'] = $this->calculateOverallStatus($row['languages']);

            if (($filters['overall_status'] ?? '') !== '' && $row['overall_status'] !== $filters['overall_status']) {
                continue;
            }

            if (($filters['attribute_name'] ?? '') !== '' && stripos($row['attribute_name'], (string) $filters['attribute_name']) === false) {
                continue;
            }

            if (($filters['article_id'] ?? '') !== '' && stripos($row['article_id'], (string) $filters['article_id']) === false) {
                continue;
            }

            if (($filters['article_number'] ?? '') !== '' && stripos($row['article_number'], (string) $filters['article_number']) === false) {
                continue;
            }

            $items[] = $row;
        }

        usort($items, function (array $left, array $right): int {
            $statusOrder = ['missing' => 1, 'in_progress' => 2, 'completed' => 3];
            $compare = ($statusOrder[$left['overall_status']] ?? 9) <=> ($statusOrder[$right['overall_status']] ?? 9);
            if ($compare !== 0) {
                return $compare;
            }

            $compare = strnatcasecmp(
                $left['article_number'] !== '' ? $left['article_number'] : $left['article_id'],
                $right['article_number'] !== '' ? $right['article_number'] : $right['article_id']
            );
            if ($compare !== 0) {
                return $compare;
            }

            return ((int) $left['sort_order']) <=> ((int) $right['sort_order']);
        });

        return $items;
    }

    public function findMissingArticle(string $articleId, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $sql = 'SELECT *
                FROM missing_article_translations
                WHERE article_id = :article_id AND language = :language
                LIMIT 1';

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'article_id' => $articleId,
            'language' => $language,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findMissingArticlesById(string $articleId): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $statement = $this->pdo->prepare(
            "SELECT *
             FROM missing_article_translations
             WHERE article_id = :article_id
             ORDER BY FIELD(language, 'de', 'en', 'fr', 'nl'), language"
        );
        $statement->execute(['article_id' => $articleId]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[$row['language']] = $row;
        }

        return $rows;
    }

    public function findMissingCategory(string $categoryId, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $sql = 'SELECT *
                FROM missing_category_translations
                WHERE category_id = :category_id AND language = :language
                LIMIT 1';

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'category_id' => $categoryId,
            'language' => $language,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findMissingCategoriesById(string $categoryId): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $statement = $this->pdo->prepare(
            "SELECT *
             FROM missing_category_translations
             WHERE category_id = :category_id
             ORDER BY FIELD(language, 'de', 'en', 'fr', 'nl'), language"
        );
        $statement->execute(['category_id' => $categoryId]);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[$row['language']] = $row;
        }

        return $rows;
    }

    public function findMissingAttribute(string $articleId, string $sortOrder, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $this->ensureAttributeTrackingRows();

        $statement = $this->pdo->prepare(
            'SELECT *
             FROM missing_attribute_translations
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

    public function findMissingAttributesByKey(string $articleId, string $sortOrder): array
    {
        if (!$this->hasTrackingTables()) {
            return [];
        }

        $this->ensureAttributeTrackingRows();

        $statement = $this->pdo->prepare(
            "SELECT *
             FROM missing_attribute_translations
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
            $rows[$row['language']] = $row;
        }

        return $rows;
    }

    public function updateArticleStatus(string $articleId, string $language, string $status): void
    {
        $this->guardTrackingTables();

        $sql = "UPDATE missing_article_translations
                SET status = :status,
                    last_checked_at = NOW()
                WHERE article_id = :article_id AND language = :language";

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'status' => $status,
            'article_id' => $articleId,
            'language' => $language,
        ]);
    }

    public function updateArticleStatusById(string $articleId, string $status): void
    {
        $this->guardTrackingTables();

        $statement = $this->pdo->prepare(
            "UPDATE missing_article_translations
             SET status = :status,
                 last_checked_at = NOW()
             WHERE article_id = :article_id"
        );
        $statement->execute([
            'status' => $status,
            'article_id' => $articleId,
        ]);
    }

    public function deleteMissingArticlesById(string $articleId): void
    {
        if (!$this->hasTrackingTables()) {
            return;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM missing_article_translations
             WHERE article_id = :article_id'
        );
        $statement->execute(['article_id' => $articleId]);
    }

    public function updateCategoryStatus(string $categoryId, string $language, string $status): void
    {
        $this->guardTrackingTables();

        $sql = "UPDATE missing_category_translations
                SET status = :status,
                    last_checked_at = NOW()
                WHERE category_id = :category_id AND language = :language";

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'status' => $status,
            'category_id' => $categoryId,
            'language' => $language,
        ]);
    }

    public function updateCategoryStatusById(string $categoryId, string $status): void
    {
        $this->guardTrackingTables();

        $statement = $this->pdo->prepare(
            "UPDATE missing_category_translations
             SET status = :status,
                 last_checked_at = NOW()
             WHERE category_id = :category_id"
        );
        $statement->execute([
            'status' => $status,
            'category_id' => $categoryId,
        ]);
    }

    public function deleteMissingCategoriesById(string $categoryId): void
    {
        if (!$this->hasTrackingTables()) {
            return;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM missing_category_translations
             WHERE category_id = :category_id'
        );
        $statement->execute(['category_id' => $categoryId]);
    }

    public function updateAttributeStatus(string $articleId, string $sortOrder, string $language, string $status): void
    {
        $this->guardTrackingTables();
        $this->ensureAttributeTrackingRows();

        $statement = $this->pdo->prepare(
            "UPDATE missing_attribute_translations
             SET status = :status,
                 last_checked_at = NOW()
              WHERE article_id = :article_id
                AND sort_order = :sort_order
                AND language = :language"
        );
        $statement->execute([
            'status' => $status,
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
            'language' => $language,
        ]);
    }

    public function updateAttributeStatusByKey(string $articleId, string $sortOrder, string $status): void
    {
        $this->guardTrackingTables();
        $this->ensureAttributeTrackingRows();

        $statement = $this->pdo->prepare(
            "UPDATE missing_attribute_translations
             SET status = :status,
                 last_checked_at = NOW()
              WHERE article_id = :article_id
                AND sort_order = :sort_order"
        );
        $statement->execute([
            'status' => $status,
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
        ]);
    }

    public function deleteMissingAttributesByKey(string $articleId, string $sortOrder): void
    {
        if (!$this->hasTrackingTables()) {
            return;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM missing_attribute_translations
              WHERE article_id = :article_id
                AND sort_order = :sort_order'
        );
        $statement->execute([
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
        ]);
    }

    public function findNextArticle(string $currentArticleId, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $sql = "SELECT article_id, language
                FROM missing_article_translations
                WHERE language = :language
                  AND article_id <> :article_id
                  AND status IN ('missing', 'in_progress')
                ORDER BY
                    CASE status
                        WHEN 'missing' THEN 1
                        WHEN 'in_progress' THEN 2
                        ELSE 3
                    END,
                    detected_at ASC,
                    article_id ASC
                LIMIT 1";

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'language' => $language,
            'article_id' => $currentArticleId,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findNextCategory(string $currentCategoryId, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $sql = "SELECT category_id, language
                FROM missing_category_translations
                WHERE language = :language
                  AND category_id <> :category_id
                  AND status IN ('missing', 'in_progress')
                ORDER BY
                    CASE status
                        WHEN 'missing' THEN 1
                        WHEN 'in_progress' THEN 2
                        ELSE 3
                    END,
                    detected_at ASC,
                    category_id ASC
                LIMIT 1";

        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'language' => $language,
            'category_id' => $currentCategoryId,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findNextAttribute(string $currentArticleId, string $currentSortOrder, string $language): ?array
    {
        if (!$this->hasTrackingTables()) {
            return null;
        }

        $this->ensureAttributeTrackingRows();

        $statement = $this->pdo->prepare(
            "SELECT article_id, sort_order, language
             FROM missing_attribute_translations
              WHERE language = :language
                AND NOT (article_id = :article_id AND sort_order = :sort_order)
                AND status IN ('missing', 'in_progress')
              ORDER BY
                  CASE status
                     WHEN 'missing' THEN 1
                     WHEN 'in_progress' THEN 2
                     ELSE 3
                 END,
                  detected_at ASC,
                  article_id ASC,
                  sort_order ASC
              LIMIT 1"
        );
        $statement->execute([
            'language' => $language,
            'article_id' => $currentArticleId,
            'sort_order' => $currentSortOrder,
        ]);

        $row = $statement->fetch();

        return $row ?: null;
    }

    public function copyArticleTrackingToId(string $sourceArticleId, string $targetArticleId, ?string $articleNumber = null, ?string $articleName = null): void
    {
        $this->guardTrackingTables();

        foreach ($this->findMissingArticlesById($sourceArticleId) as $language => $row) {
            $statement = $this->pdo->prepare(
                "INSERT INTO missing_article_translations (
                    article_id,
                    article_number,
                    article_name,
                    language,
                    status,
                    detected_at,
                    last_checked_at
                ) VALUES (
                    :article_id,
                    :article_number,
                    :article_name,
                    :language,
                    :status,
                    :detected_at,
                    :last_checked_at
                )
                ON DUPLICATE KEY UPDATE
                    article_number = VALUES(article_number),
                    article_name = VALUES(article_name),
                    status = VALUES(status),
                    last_checked_at = VALUES(last_checked_at)"
            );
            $statement->execute([
                'article_id' => $targetArticleId,
                'article_number' => $articleNumber ?? $row['article_number'],
                'article_name' => $articleName ?? $row['article_name'],
                'language' => $language,
                'status' => $row['status'],
                'detected_at' => $row['detected_at'],
                'last_checked_at' => $row['last_checked_at'],
            ]);
        }
    }

    public function moveArticleTrackingToId(string $sourceArticleId, string $targetArticleId, ?string $articleNumber = null, ?string $articleName = null): void
    {
        if ($sourceArticleId === $targetArticleId) {
            return;
        }

        $this->copyArticleTrackingToId($sourceArticleId, $targetArticleId, $articleNumber, $articleName);

        $statement = $this->pdo->prepare('DELETE FROM missing_article_translations WHERE article_id = :article_id');
        $statement->execute(['article_id' => $sourceArticleId]);
    }

    public function copyCategoryTrackingToId(string $sourceCategoryId, string $targetCategoryId, ?string $categoryName = null): void
    {
        $this->guardTrackingTables();

        foreach ($this->findMissingCategoriesById($sourceCategoryId) as $language => $row) {
            $statement = $this->pdo->prepare(
                "INSERT INTO missing_category_translations (
                    category_id,
                    category_name,
                    language,
                    status,
                    detected_at,
                    last_checked_at
                ) VALUES (
                    :category_id,
                    :category_name,
                    :language,
                    :status,
                    :detected_at,
                    :last_checked_at
                )
                ON DUPLICATE KEY UPDATE
                    category_name = VALUES(category_name),
                    status = VALUES(status),
                    last_checked_at = VALUES(last_checked_at)"
            );
            $statement->execute([
                'category_id' => $targetCategoryId,
                'category_name' => $categoryName ?? $row['category_name'],
                'language' => $language,
                'status' => $row['status'],
                'detected_at' => $row['detected_at'],
                'last_checked_at' => $row['last_checked_at'],
            ]);
        }
    }

    public function moveCategoryTrackingToId(string $sourceCategoryId, string $targetCategoryId, ?string $categoryName = null): void
    {
        if ($sourceCategoryId === $targetCategoryId) {
            return;
        }

        $this->copyCategoryTrackingToId($sourceCategoryId, $targetCategoryId, $categoryName);

        $statement = $this->pdo->prepare('DELETE FROM missing_category_translations WHERE category_id = :category_id');
        $statement->execute(['category_id' => $sourceCategoryId]);
    }

    private function countByStatus(string $table, ?string $language, bool $done): int
    {
        $sql = sprintf('SELECT COUNT(*) AS total FROM %s WHERE status %s \'done\'', $table, $done ? '=' : '<>');
        $params = [];

        if ($language !== null && $language !== '') {
            $sql .= ' AND language = :language';
            $params['language'] = $language;
        }

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function countAttributeStatuses(?string $language, bool $done): int
    {
        $statement = $this->pdo->query(
            'SELECT de, en, fr, nl
             FROM attribute_translations
             WHERE is_active = 1'
        );

        $count = 0;
        foreach ($statement->fetchAll() as $row) {
            $statuses = [
                'de' => trim((string) ($row['de'] ?? '')) !== '' ? 'completed' : 'missing',
                'en' => trim((string) ($row['en'] ?? '')) !== '' ? 'completed' : 'missing',
                'fr' => trim((string) ($row['fr'] ?? '')) !== '' ? 'completed' : 'missing',
                'nl' => trim((string) ($row['nl'] ?? '')) !== '' ? 'completed' : 'missing',
            ];

            if ($language !== null && $language !== '') {
                $isDone = ($statuses[$language] ?? 'missing') === 'completed';
            } else {
                $isDone = ($statuses['en'] ?? 'missing') === 'completed'
                    && ($statuses['fr'] ?? 'missing') === 'completed'
                    && ($statuses['nl'] ?? 'missing') === 'completed';
            }

            if ($done === $isDone) {
                $count++;
            }
        }

        return $count;
    }

    private function guardTrackingTables(): void
    {
        $missingTables = $this->getMissingTableNames();

        if ($missingTables === []) {
            return;
        }

        throw new RuntimeException(
            'Die Tracking-Tabellen für fehlende Übersetzungen fehlen: ' . implode(', ', $missingTables)
        );
    }

    private function createArticleOverviewRow(string $id): array
    {
        return [
            'article_id' => $id,
            'article_number' => '',
            'master_article_number' => '',
            'is_master' => false,
            'is_online' => false,
            'exists_in_stage' => false,
            'article_name' => '',
            'languages' => array_fill_keys(self::SUPPORTED_LANGUAGES, 'missing'),
            'detected_at' => '',
            'last_checked_at' => '',
            'last_edited_at' => '',
            'edit_language' => 'de',
        ];
    }

    private function createCategoryOverviewRow(string $id): array
    {
        return [
            'category_id' => $id,
            'category_name' => '',
            'languages' => array_fill_keys(self::SUPPORTED_LANGUAGES, 'missing'),
            'detected_at' => '',
            'last_checked_at' => '',
            'edit_language' => 'de',
        ];
    }

    private function createAttributeOverviewRow(string $articleId, string $sortOrder): array
    {
        return [
            'article_id' => $articleId,
            'article_number' => '',
            'sort_order' => $sortOrder,
            'attribute_name' => '',
            'attribute_value' => '',
            'source_directory' => '',
            'languages' => array_fill_keys(self::SUPPORTED_LANGUAGES, 'missing'),
            'detected_at' => '',
            'last_checked_at' => '',
            'edit_language' => 'de',
        ];
    }

    private function calculateOverallStatus(array $languages): string
    {
        if (in_array('in_progress', $languages, true)) {
            return 'in_progress';
        }

        foreach (self::SUPPORTED_LANGUAGES as $language) {
            if (($languages[$language] ?? 'missing') !== 'completed' && ($languages[$language] ?? 'missing') !== 'done') {
                return 'missing';
            }
        }

        return 'completed';
    }

    private function minDate(string $current, string $new): string
    {
        if ($current === '') {
            return $new;
        }

        return strcmp($new, $current) < 0 ? $new : $current;
    }

    private function maxDate(string $current, string $new): string
    {
        if ($current === '') {
            return $new;
        }

        return strcmp($new, $current) > 0 ? $new : $current;
    }

    private function groupArticleOverviewItems(array $items, array $filters): array
    {
        $groups = [];

        foreach ($items as $item) {
            $groupKey = $this->resolveArticleGroupKey($item);
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'group_key' => $groupKey,
                    'master_article_number' => $item['master_article_number'] !== '' ? $item['master_article_number'] : $item['article_number'],
                    'master' => null,
                    'slaves' => [],
                ];
            }

            if ($this->isMasterArticleOverviewRow($item)) {
                if ($groups[$groupKey]['master'] === null || !$groups[$groupKey]['master']['is_master']) {
                    if ($groups[$groupKey]['master'] !== null) {
                        $groups[$groupKey]['slaves'][] = $groups[$groupKey]['master'];
                    }

                    $groups[$groupKey]['master'] = $item;
                    continue;
                }
            }

            $groups[$groupKey]['slaves'][] = $item;
        }

        $groupedItems = [];
        foreach ($groups as $group) {
            $master = $group['master'];
            $slaves = $group['slaves'];

            usort($slaves, function (array $left, array $right): int {
                $statusOrder = ['missing' => 1, 'in_progress' => 2, 'completed' => 3];
                $compare = ($statusOrder[$left['overall_status']] ?? 9) <=> ($statusOrder[$right['overall_status']] ?? 9);
                if ($compare !== 0) {
                    return $compare;
                }

                return strnatcasecmp(
                    $left['article_number'] !== '' ? $left['article_number'] : $left['article_id'],
                    $right['article_number'] !== '' ? $right['article_number'] : $right['article_id']
                );
            });

            if ($master === null && $slaves !== []) {
                $master = array_shift($slaves);
            }

            if ($master === null) {
                continue;
            }

            $master['child_count'] = count($slaves);
            $master['incomplete_slave_count'] = $this->countIncompleteSlaveArticles($slaves);
            $master['group_languages'] = $this->calculateArticleGroupLanguages($master, $slaves);
            $master['group_overall_status'] = $this->calculateOverallStatus($master['group_languages']);

            $groupedItems[] = [
                'group_key' => $group['group_key'],
                'master_article_number' => $group['master_article_number'],
                'master' => $master,
                'slaves' => $slaves,
                'expanded' => $slaves !== [] && $this->shouldExpandArticleGroup($filters),
            ];
        }

        $groupedItems = array_values(array_filter(
            $groupedItems,
            fn (array $group): bool => $this->matchesArticleGroupFilters($group, $filters)
        ));

        $sortBy = (string) ($filters['sort_by'] ?? 'overall_status');
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        usort($groupedItems, fn (array $left, array $right): int => $this->compareArticleGroups($left, $right, $sortBy, $sortDir));

        return $groupedItems;
    }

    private function compareArticleGroups(array $left, array $right, string $sortBy, string $sortDir): int
    {
        $leftMaster = $left['master'];
        $rightMaster = $right['master'];

        $extractor = match ($sortBy) {
            'master_article_number' => static fn (array $group, array $master): string => (string) ($group['master_article_number'] ?: $master['article_number']),
            'article_id' => static fn (array $group, array $master): string => (string) $master['article_id'],
            'article_number' => static fn (array $group, array $master): string => (string) $master['article_number'],
            'article_name' => static fn (array $group, array $master): string => (string) $master['article_name'],
            'detected_at' => static fn (array $group, array $master): string => (string) $master['detected_at'],
            'last_checked_at' => static fn (array $group, array $master): string => (string) $master['last_checked_at'],
            'last_edited_at' => static fn (array $group, array $master): string => (string) $master['last_edited_at'],
            default => null,
        };

        if ($sortBy === 'overall_status') {
            $statusOrder = ['missing' => 1, 'in_progress' => 2, 'completed' => 3];
            $compare = ($statusOrder[$leftMaster['group_overall_status']] ?? 9) <=> ($statusOrder[$rightMaster['group_overall_status']] ?? 9);
        } elseif ($extractor !== null) {
            $leftValue = $extractor($left, $leftMaster);
            $rightValue = $extractor($right, $rightMaster);
            $compare = $this->compareSortableValues($leftValue, $rightValue, $sortBy);
        } else {
            $compare = 0;
        }

        if ($compare === 0) {
            $compare = strnatcasecmp(
                (string) ($left['master_article_number'] ?: $leftMaster['article_number']),
                (string) ($right['master_article_number'] ?: $rightMaster['article_number'])
            );
        }

        return $sortDir === 'desc' ? -$compare : $compare;
    }

    private function compareSortableValues(string $leftValue, string $rightValue, string $sortBy): int
    {
        if (in_array($sortBy, ['article_id'], true)) {
            return ((int) $leftValue) <=> ((int) $rightValue);
        }

        if (in_array($sortBy, ['detected_at', 'last_checked_at', 'last_edited_at'], true)) {
            if ($leftValue === '' && $rightValue === '') {
                return 0;
            }
            if ($leftValue === '') {
                return 1;
            }
            if ($rightValue === '') {
                return -1;
            }

            return strcmp($leftValue, $rightValue);
        }

        return strnatcasecmp($leftValue, $rightValue);
    }

    private function resolveArticleGroupKey(array $item): string
    {
        foreach ([$item['master_article_number'], $item['article_number'], $item['article_id']] as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                return $value;
            }
        }

        return 'article-' . $item['article_id'];
    }

    private function isMasterArticleOverviewRow(array $item): bool
    {
        if ($item['is_master']) {
            return true;
        }

        return $item['master_article_number'] !== ''
            && $item['article_number'] !== ''
            && $item['master_article_number'] === $item['article_number'];
    }

    private function shouldExpandArticleGroup(array $filters): bool
    {
        foreach (['article_id', 'article_number', 'article_name'] as $key) {
            if (trim((string) ($filters[$key] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function isTruthyValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'yes'], true);
    }

    private function matchesArticleGroupFilters(array $group, array $filters): bool
    {
        if (($filters['overall_status'] ?? '') !== '' && ($group['master']['group_overall_status'] ?? $group['master']['overall_status']) !== $filters['overall_status']) {
            return false;
        }

        $needles = [
            'article_id' => trim((string) ($filters['article_id'] ?? '')),
            'article_number' => trim((string) ($filters['article_number'] ?? '')),
            'article_name' => trim((string) ($filters['article_name'] ?? '')),
        ];

        foreach ($needles as $field => $needle) {
            if ($needle === '') {
                continue;
            }

            $matched = $this->articleGroupContainsValue($group, $field, $needle);
            if (!$matched) {
                return false;
            }
        }

        return true;
    }

    private function matchesArticleOnlineFilter(array $row, array $filters): bool
    {
        return match ((string) ($filters['online_status'] ?? '')) {
            'online' => !empty($row['exists_in_stage']) && !empty($row['is_online']),
            'offline' => !empty($row['exists_in_stage']) && empty($row['is_online']),
            'not_in_stage' => empty($row['exists_in_stage']),
            default => true,
        };
    }

    private function articleGroupContainsValue(array $group, string $field, string $needle): bool
    {
        $rows = array_merge([$group['master']], $group['slaves']);
        foreach ($rows as $row) {
            if (stripos((string) ($row[$field] ?? ''), $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function calculateArticleGroupLanguages(array $master, array $slaves): array
    {
        $languages = $master['languages'];

        foreach (self::SUPPORTED_LANGUAGES as $language) {
            $statuses = [$master['languages'][$language] ?? 'missing'];
            foreach ($slaves as $slave) {
                $statuses[] = $slave['languages'][$language] ?? 'missing';
            }

            $languages[$language] = $this->aggregateArticleGroupLanguageStatus($statuses);
        }

        return $languages;
    }

    private function aggregateArticleGroupLanguageStatus(array $statuses): string
    {
        $normalized = array_map(
            static fn (mixed $status): string => (string) $status,
            $statuses
        );

        foreach ($normalized as $status) {
            if ($status === 'missing' || $status === 'ignored') {
                return 'missing';
            }
        }

        if (in_array('in_progress', $normalized, true)) {
            return 'in_progress';
        }

        foreach ($normalized as $status) {
            if ($status !== 'completed' && $status !== 'done') {
                return 'missing';
            }
        }

        return 'completed';
    }

    private function countIncompleteSlaveArticles(array $slaves): int
    {
        $count = 0;

        foreach ($slaves as $slave) {
            if (($slave['overall_status'] ?? 'missing') !== 'completed') {
                $count++;
            }
        }

        return $count;
    }

    private function loadStageProductArticleMap(): array
    {
        try {
            $statement = $this->pdo->query(
                "SELECT
                    afs_artikel_id,
                    sku,
                    name_default,
                    is_master,
                    is_slave,
                    master_sku,
                    master_afs_artikel_id,
                    online_flag
                 FROM stage_sync.stage_products"
            );
        } catch (Throwable) {
            return [];
        }

        $map = [
            'by_id' => [],
            'by_sku' => [],
        ];

        foreach ($statement->fetchAll() as $row) {
            $id = trim((string) ($row['afs_artikel_id'] ?? ''));
            $sku = trim((string) ($row['sku'] ?? ''));
            $meta = [
                'article_id' => $id,
                'article_number' => $sku,
                'article_name' => trim((string) ($row['name_default'] ?? '')),
                'is_master' => $this->isTruthyValue($row['is_master'] ?? null),
                'is_slave' => $this->isTruthyValue($row['is_slave'] ?? null),
                'master_article_number' => trim((string) ($row['master_sku'] ?? '')),
                'master_article_id' => trim((string) ($row['master_afs_artikel_id'] ?? '')),
                'is_online' => $this->isTruthyValue($row['online_flag'] ?? null),
            ];

            if ($id !== '') {
                $map['by_id'][$id] = $meta;
            }

            if ($sku !== '') {
                $map['by_sku'][$sku] = $meta;
            }
        }

        return $map;
    }

    private function applyStageProductArticleMeta(array &$row, array $stageProducts): void
    {
        $meta = null;
        $existsInStage = false;
        $articleId = trim((string) ($row['article_id'] ?? ''));
        $articleNumber = trim((string) ($row['article_number'] ?? ''));

        if ($articleId !== '' && isset($stageProducts['by_id'][$articleId])) {
            $meta = $stageProducts['by_id'][$articleId];
            $existsInStage = true;
        } elseif ($articleNumber !== '' && isset($stageProducts['by_sku'][$articleNumber])) {
            $meta = $stageProducts['by_sku'][$articleNumber];
        }

        if ($meta === null) {
            return;
        }

        $row['article_number'] = $row['article_number'] !== '' ? $row['article_number'] : $meta['article_number'];
        $row['article_name'] = $row['article_name'] !== '' ? $row['article_name'] : $meta['article_name'];
        $row['master_article_number'] = $meta['master_article_number'] !== '' ? $meta['master_article_number'] : $row['master_article_number'];
        $row['is_master'] = $row['is_master'] || $meta['is_master'];
        $row['is_online'] = $existsInStage && $meta['is_online'];
        $row['exists_in_stage'] = $existsInStage;
    }

    private function ensureAttributeTrackingRows(): void
    {
        if ($this->attributeTrackingEnsured || !$this->hasTrackingTables()) {
            return;
        }

        $this->attributeTrackingEnsured = true;
        $groups = [];
        foreach ($this->loadSourceAttributeRows() as $row) {
            $articleId = (string) ($row['article_id'] ?? '');
            $sortOrder = (string) ($row['sort_order'] ?? '');
            if ($articleId === '' || $sortOrder === '') {
                continue;
            }

            $key = $this->buildAttributeRowKey($articleId, $sortOrder);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'article_id' => $articleId,
                    'article_number' => (string) ($row['article_number'] ?? ''),
                    'sort_order' => $sortOrder,
                    'attribute_name' => (string) ($row['attribute_name'] ?? ''),
                    'attribute_value' => (string) ($row['attribute_value'] ?? ''),
                    'source_directory' => (string) ($row['source_directory'] ?? ''),
                    'languages' => array_fill_keys(self::SUPPORTED_LANGUAGES, false),
                ];
            }

            $groups[$key]['languages']['de'] = true;
        }

        foreach ($this->loadSourceAttributeRows() as $row) {
            $key = $this->buildAttributeRowKey((string) ($row['article_id'] ?? ''), (string) ($row['sort_order'] ?? ''));
            if (!isset($groups[$key])) {
                continue;
            }

            foreach (['en', 'fr', 'nl'] as $language) {
                if ($this->hasCompleteGlossaryTranslation($row, $language)) {
                    $groups[$key]['languages'][$language] = true;
                }
            }
        }

        $statement = $this->pdo->query(
            "SELECT article_id, sort_order, language
             FROM missing_attribute_translations"
        );
        $existingMissing = [];
        foreach ($statement->fetchAll() as $row) {
            $existingMissing[$this->buildAttributeRowKey((string) $row['article_id'], (string) $row['sort_order'])][(string) $row['language']] = true;
        }

        $insert = $this->pdo->prepare(
            "INSERT INTO missing_attribute_translations (
                article_id,
                article_number,
                sort_order,
                attribute_name,
                attribute_value,
                source_directory,
                language,
                status,
                detected_at,
                last_checked_at
            ) VALUES (
                :article_id,
                :article_number,
                :sort_order,
                :attribute_name,
                :attribute_value,
                :source_directory,
                :language,
                'missing',
                NOW(),
                NOW()
            )
            ON DUPLICATE KEY UPDATE
                attribute_name = VALUES(attribute_name),
                article_number = VALUES(article_number),
                attribute_value = VALUES(attribute_value),
                source_directory = VALUES(source_directory),
                last_checked_at = missing_attribute_translations.last_checked_at"
        );

        $expectedMissing = [];

        foreach ($groups as $key => $group) {
            if (($group['languages']['de'] ?? false) !== true) {
                continue;
            }

            foreach (['en', 'fr', 'nl'] as $language) {
                if (($group['languages'][$language] ?? false)) {
                    continue;
                }

                $expectedMissing[$key][$language] = true;

                if (isset($existingMissing[$key][$language])) {
                    continue;
                }

                $insert->execute([
                    'article_id' => $group['article_id'],
                    'article_number' => $group['article_number'],
                    'sort_order' => $group['sort_order'],
                    'attribute_name' => $group['attribute_name'],
                    'attribute_value' => $group['attribute_value'],
                    'source_directory' => $group['source_directory'],
                    'language' => $language,
                ]);
            }
        }

        $delete = $this->pdo->prepare(
            'DELETE FROM missing_attribute_translations
              WHERE article_id = :article_id
                AND sort_order = :sort_order
                AND language = :language'
        );

        foreach ($existingMissing as $key => $languages) {
            foreach (array_keys($languages) as $language) {
                if (isset($expectedMissing[$key][$language])) {
                    continue;
                }

                [$articleId, $sortOrder] = explode('#', $key, 2) + ['', ''];

                $delete->execute([
                    'article_id' => $groups[$key]['article_id'] ?? $articleId,
                    'sort_order' => $groups[$key]['sort_order'] ?? $sortOrder,
                    'language' => $language,
                ]);
            }
        }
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
                    'attribute_name' => $attributeName,
                    'attribute_value' => $attributeValue,
                    'source_directory' => (string) ($row['source_directory'] ?? ''),
                ];
            }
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

    private function hasCompleteGlossaryTranslation(array $sourceRow, string $language): bool
    {
        if ($language === 'de') {
            return $this->hasAttributeContent($sourceRow);
        }

        $sourceName = trim((string) ($sourceRow['attribute_name'] ?? ''));
        if ($sourceName !== '' && $this->findGlossaryTranslation($sourceName, $language) === '') {
            return false;
        }

        return $sourceName !== '';
    }

    private function findGlossaryTranslation(string $sourceText, string $language): string
    {
        $sourceText = trim($sourceText);
        if ($sourceText === '' || $language === 'de') {
            return $sourceText;
        }

        $normalizedKey = $this->normalizeTextKey($sourceText);
        if ($normalizedKey === '') {
            return '';
        }

        $statement = $this->pdo->prepare(
            'SELECT `' . $language . '`
             FROM attribute_translations
             WHERE normalized_key = :normalized_key
               AND is_active = 1
             LIMIT 1'
        );
        $statement->execute(['normalized_key' => $normalizedKey]);
        $value = $statement->fetchColumn();

        return $value === false ? '' : trim((string) $value);
    }

    private function normalizeTextKey(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }

        return strtolower($value);
    }
}
