<?php

declare(strict_types=1);

class ArticleMetaRegenerationService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly MasterSlaveArticleExportService $masterSlaveService,
        private readonly SingleArticleTranslationService $singleArticleService
    ) {
    }

    public function regenerateAll(): array
    {
        return $this->processAll(true);
    }

    public function previewAll(): array
    {
        return $this->processAll(false);
    }

    private function processAll(bool $persist): array
    {
        $masterSettings = $this->masterSlaveService->getSettings();
        $singleSettings = $this->singleArticleService->getSettings();
        $rows = $this->loadArticleTranslationRows();
        $updatedArticles = [];
        $updatedRows = 0;
        $sample = null;

        $updateStatement = null;
        if ($persist) {
            $updateStatement = $this->pdo->prepare(
                'UPDATE article_translations
                 SET meta_title = :meta_title,
                     meta_description = :meta_description
                 WHERE id = :id'
            );
            $this->pdo->beginTransaction();
        }

        try {
            foreach ($rows as $row) {
                $context = $this->buildContext($row);
                $isMasterSlave = $this->isMasterSlaveArticle($row, $context);
                $titleTemplate = $isMasterSlave
                    ? (string) ($masterSettings['master_slave_meta_title_template'] ?? '')
                    : (string) ($singleSettings['single_article_meta_title_template'] ?? '');
                $descriptionTemplate = $isMasterSlave
                    ? (string) ($masterSettings['master_slave_meta_description_template'] ?? '')
                    : (string) ($singleSettings['single_article_meta_description_template'] ?? '');

                $metaTitle = $this->truncateUtf8($this->renderTemplate($titleTemplate, $context), 255);
                $metaDescription = $this->renderTemplate($descriptionTemplate, $context);

                if ($persist && $updateStatement !== null) {
                    $updateStatement->execute([
                        'id' => (int) $row['id'],
                        'meta_title' => $metaTitle,
                        'meta_description' => $metaDescription,
                    ]);
                }

                $articleId = trim((string) ($row['artikel_id'] ?? ''));
                $updatedArticles[$articleId !== '' ? $articleId : 'row-' . (string) $row['id']] = true;
                $updatedRows++;

                if ($sample === null) {
                    $sample = [
                        'article_id' => $articleId,
                        'language' => (string) ($row['language'] ?? ''),
                        'article_type' => $isMasterSlave ? 'master_slave' : 'single',
                        'article_name' => $context['article_name'],
                        'meta_title' => $metaTitle,
                        'meta_description' => $metaDescription,
                    ];
                }
            }

            if ($persist) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($persist && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }

        return [
            'rows' => $updatedRows,
            'articles' => count($updatedArticles),
            'sample' => $sample,
        ];
    }

    private function loadArticleTranslationRows(): array
    {
        return $this->pdo->query(
            "SELECT
                article_translations.id,
                article_translations.artikel_id,
                article_translations.article_number,
                article_translations.master_article_number,
                article_translations.language,
                article_translations.article_name,
                article_translations.is_master AS translation_is_master,
                stage_products.afs_artikel_id AS stage_article_id,
                stage_products.sku AS stage_sku,
                stage_products.name_default,
                stage_products.is_master AS stage_is_master,
                stage_products.is_slave AS stage_is_slave,
                stage_products.master_sku AS stage_master_sku
             FROM article_translations
             LEFT JOIN stage_sync.stage_products
               ON stage_products.afs_artikel_id = article_translations.artikel_id
             ORDER BY article_translations.id"
        )->fetchAll();
    }

    private function buildContext(array $row): array
    {
        $articleNumber = trim((string) ($row['article_number'] ?? $row['stage_sku'] ?? ''));
        $masterArticleNumber = trim((string) ($row['master_article_number'] ?? $row['stage_master_sku'] ?? ''));
        if ($masterArticleNumber === '') {
            $masterArticleNumber = $articleNumber;
        }

        $hasStageProduct = ($row['stage_article_id'] ?? null) !== null;
        $articleName = (string) ($row['article_name'] ?? '');
        if (($row['language'] ?? '') === 'de' && $hasStageProduct) {
            $articleName = (string) ($row['name_default'] ?? '');
        }

        return [
            'article_name' => trim($articleName),
            'article_number' => $articleNumber,
            'master_article_number' => $masterArticleNumber,
            'afs_article_id' => trim((string) ($row['artikel_id'] ?? '')),
        ];
    }

    private function isMasterSlaveArticle(array $row, array $context): bool
    {
        if (
            $this->isTruthyValue($row['stage_is_master'] ?? null)
            || $this->isTruthyValue($row['stage_is_slave'] ?? null)
            || $this->isTruthyValue($row['translation_is_master'] ?? null)
        ) {
            return true;
        }

        $articleNumber = (string) ($context['article_number'] ?? '');
        $masterArticleNumber = (string) ($context['master_article_number'] ?? '');

        return $articleNumber !== ''
            && $masterArticleNumber !== ''
            && $articleNumber !== $masterArticleNumber;
    }

    private function renderTemplate(string $template, array $context): string
    {
        return strtr($template, [
            '{{article_name}}' => (string) ($context['article_name'] ?? ''),
            '{{article_number}}' => (string) ($context['article_number'] ?? ''),
            '{{master_article_number}}' => (string) ($context['master_article_number'] ?? ''),
            '{{afs_article_id}}' => (string) ($context['afs_article_id'] ?? ''),
        ]);
    }

    private function truncateUtf8(string $value, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $length);
        }

        if (function_exists('iconv_substr')) {
            $truncated = iconv_substr($value, 0, $length, 'UTF-8');
            if ($truncated !== false) {
                return $truncated;
            }
        }

        return substr($value, 0, $length);
    }

    private function isTruthyValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'yes'], true);
    }
}
