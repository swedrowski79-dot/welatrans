<?php

declare(strict_types=1);

class AttributeNameTranslationRepository
{
    private const EXPORT_BATCH_SIZE = 200;
    private const TARGET_LANGUAGES = ['en', 'fr', 'nl'];
    private const MANUAL_SOURCES = ['manual', 'chatgpt_import'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function buildChatGptExport(): array
    {
        $allItems = $this->getMissingAttributeItems();
        $items = array_slice($allItems, 0, self::EXPORT_BATCH_SIZE);
        $payload = $this->buildPayload($items);

        return [
            'items' => $items,
            'count' => count($items),
            'total_count' => count($allItems),
            'batch_size' => self::EXPORT_BATCH_SIZE,
            'copy_text' => $this->buildCopyText($payload),
        ];
    }

    public function buildChatGptFileExport(): array
    {
        $items = $this->getMissingAttributeItems();
        $payload = $this->buildPayload($items);

        return [
            'filename' => sprintf('attribute-chatgpt-export-%s.txt', date('Ymd-His')),
            'count' => count($items),
            'content' => $this->buildCopyText($payload),
        ];
    }

    public function importFromJson(string $json): array
    {
        $json = $this->extractJsonPayload(trim($json));
        if ($json === '') {
            throw new RuntimeException('Bitte ein JSON mit Attribut-Übersetzungen einfügen.');
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Das eingefügte JSON ist ungültig: ' . $exception->getMessage(), 0, $exception);
        }

        $entries = $this->normalizeImportEntries($decoded);
        if ($entries === []) {
            throw new RuntimeException('Im JSON wurden keine importierbaren Attribut-Übersetzungen gefunden.');
        }

        $sourceRows = $this->indexSourceAttributeRows();
        $attributeStatement = $this->pdo->prepare(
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
            )
            ON DUPLICATE KEY UPDATE
                article_number = VALUES(article_number),
                attribute_name = VALUES(attribute_name),
                attribute_value = VALUES(attribute_value),
                source_directory = VALUES(source_directory)"
        );
        $nameStatement = $this->pdo->prepare(
            "INSERT INTO attribute_name_translations (
                attribute_name,
                language,
                translated_name,
                is_auto_generated,
                translation_source,
                created_at,
                updated_at,
                last_seen_at
            ) VALUES (
                :attribute_name,
                :language,
                :translated_name,
                0,
                'chatgpt_import',
                NOW(),
                NOW(),
                NOW()
            )
            ON DUPLICATE KEY UPDATE
                translated_name = VALUES(translated_name),
                is_auto_generated = 0,
                translation_source = 'chatgpt_import',
                updated_at = NOW(),
                last_seen_at = NOW()"
        );
        $statusStatement = $this->pdo->prepare(
            "UPDATE missing_attribute_translations
             SET status = :status,
                 last_checked_at = NOW()
             WHERE article_id = :article_id
               AND sort_order = :sort_order
               AND language = :language"
        );

        $importedRows = 0;
        $importedItems = [];

        $this->pdo->beginTransaction();

        try {
            foreach ($entries as $entry) {
                $articleId = trim((string) ($entry['article_id'] ?? ''));
                $sortOrder = trim((string) ($entry['sort_order'] ?? ''));
                if ($articleId === '' || $sortOrder === '') {
                    continue;
                }

                $key = $this->buildAttributeKey($articleId, $sortOrder);
                $source = $sourceRows[$key] ?? null;
                $baseName = trim((string) ($entry['attribute_name'] ?? ($source['attribute_name'] ?? '')));

                $translations = $entry['translations'] ?? [];
                if (!is_array($translations)) {
                    continue;
                }

                foreach (self::TARGET_LANGUAGES as $language) {
                    $translation = $translations[$language] ?? null;
                    if (!is_array($translation)) {
                        continue;
                    }

                    $translatedName = trim((string) ($translation['attribute_name'] ?? ''));
                    $translatedValue = trim((string) ($translation['attribute_value'] ?? ''));
                    if ($translatedName === '' && $translatedValue === '') {
                        continue;
                    }

                    $nextId = $this->findExistingAttributeTranslationId($articleId, $sortOrder, $language)
                        ?? $this->getNextAttributeTranslationId();

                    $attributeStatement->execute([
                        'id' => $nextId,
                        'article_id' => $articleId,
                        'article_number' => $source['article_number'] ?? ($entry['article_number'] ?? null),
                        'sort_order' => $sortOrder,
                        'language' => $language,
                        'attribute_name' => $translatedName !== '' ? $translatedName : null,
                        'attribute_value' => $translatedValue !== '' ? $translatedValue : null,
                        'source_directory' => $source['source_directory'] ?? ($entry['source_directory'] ?? null),
                    ]);

                    if ($baseName !== '' && $translatedName !== '') {
                        $nameStatement->execute([
                            'attribute_name' => $baseName,
                            'language' => $language,
                            'translated_name' => $translatedName,
                        ]);
                    }

                    $statusStatement->execute([
                        'status' => ($translatedName !== '' && $translatedValue !== '') ? 'done' : 'in_progress',
                        'article_id' => $articleId,
                        'sort_order' => $sortOrder,
                        'language' => $language,
                    ]);

                    $importedRows++;
                    $importedItems[$key] = true;
                }
            }

            if ($importedRows === 0) {
                throw new RuntimeException('Im JSON wurden keine gültigen Sprachwerte für Attributname oder Attributwert gefunden.');
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }

        return [
            'rows' => $importedRows,
            'items' => count($importedItems),
        ];
    }

    private function getMissingAttributeItems(): array
    {
        $sourceRows = $this->indexSourceAttributeRows();
        $existingNameTranslations = $this->loadExistingNameTranslations();
        $items = [];

        foreach ($this->loadMissingAttributeRows() as $missingRow) {
            $articleId = trim((string) ($missingRow['article_id'] ?? ''));
            $sortOrder = trim((string) ($missingRow['sort_order'] ?? ''));
            $language = trim((string) ($missingRow['language'] ?? ''));
            $status = trim((string) ($missingRow['status'] ?? ''));

            if ($articleId === '' || $sortOrder === '' || !in_array($language, self::TARGET_LANGUAGES, true)) {
                continue;
            }

            if ($status === 'done') {
                continue;
            }

            $key = $this->buildAttributeKey($articleId, $sortOrder);
            $source = $sourceRows[$key] ?? null;
            if ($source === null) {
                continue;
            }

            if (!isset($items[$key])) {
                $items[$key] = [
                    'article_id' => $articleId,
                    'article_number' => (string) ($source['article_number'] ?? ''),
                    'sort_order' => $sortOrder,
                    'attribute_name' => (string) ($source['attribute_name'] ?? ''),
                    'attribute_value' => (string) ($source['attribute_value'] ?? ''),
                    'missing_languages' => [],
                    'existing_name_translations' => [],
                ];
            }

            $items[$key]['missing_languages'][] = $language;
            $items[$key]['existing_name_translations'] = $this->buildExistingNameTranslations(
                $existingNameTranslations[(string) ($source['attribute_name'] ?? '')] ?? []
            );
        }

        foreach ($items as &$item) {
            $item['missing_languages'] = array_values(array_unique($item['missing_languages']));
            sort($item['missing_languages']);
        }
        unset($item);

        usort(
            $items,
            static function (array $left, array $right): int {
                $compare = strnatcasecmp(
                    $left['article_number'] !== '' ? $left['article_number'] : $left['article_id'],
                    $right['article_number'] !== '' ? $right['article_number'] : $right['article_id']
                );

                if ($compare !== 0) {
                    return $compare;
                }

                return ((int) $left['sort_order']) <=> ((int) $right['sort_order']);
            }
        );

        return array_values($items);
    }

    private function loadMissingAttributeRows(): array
    {
        $statement = $this->pdo->query(
            "SELECT article_id, sort_order, language, status
             FROM missing_attribute_translations"
        );

        return $statement->fetchAll();
    }

    private function indexSourceAttributeRows(): array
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

                $rows[$this->buildAttributeKey($resolvedId, (string) $index)] = [
                    'article_id' => $resolvedId,
                    'article_number' => $articleNumber,
                    'sort_order' => (string) $index,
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

            $key = $this->buildAttributeKey($articleId, $sortOrder);
            if (isset($rows[$key])) {
                continue;
            }

            $rows[$key] = [
                'article_id' => $articleId,
                'article_number' => trim((string) ($row['article_number'] ?? '')),
                'sort_order' => $sortOrder,
                'attribute_name' => trim((string) ($row['attribute_name'] ?? '')),
                'attribute_value' => trim((string) ($row['attribute_value'] ?? '')),
                'source_directory' => (string) ($row['source_directory'] ?? ''),
            ];
        }

        return $rows;
    }

    private function loadExistingNameTranslations(): array
    {
        $statement = $this->pdo->query(
            "SELECT attribute_name, language, translated_name, translation_source
             FROM attribute_name_translations"
        );

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[(string) $row['attribute_name']][(string) $row['language']] = $row;
        }

        return $rows;
    }

    private function buildExistingNameTranslations(array $rows): array
    {
        $translations = [];

        foreach (self::TARGET_LANGUAGES as $language) {
            $row = $rows[$language] ?? null;
            if ($row === null || !$this->isCompletedNonGermanTranslation($row)) {
                continue;
            }

            $translations[$language] = (string) ($row['translated_name'] ?? '');
        }

        return $translations;
    }

    private function isCompletedNonGermanTranslation(?array $row): bool
    {
        if ($row === null) {
            return false;
        }

        $translatedName = trim((string) ($row['translated_name'] ?? ''));
        if ($translatedName === '') {
            return false;
        }

        return in_array((string) ($row['translation_source'] ?? ''), self::MANUAL_SOURCES, true);
    }

    private function buildCopyText(array $payload): string
    {
        $payloadJson = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return implode("\n\n", [
            'Übersetze für jeden Eintrag sowohl den deutschen Attributnamen als auch den deutschen Attributwert in die jeweils fehlenden Sprachen.',
            'Wichtig:',
            '- Antworte nur mit genau einem Markdown-Codeblock vom Typ json.',
            '- Innerhalb des Codeblocks darf nur gültiges JSON stehen.',
            '- article_id und sort_order müssen exakt unverändert bleiben.',
            '- Übersetze nur Sprachen, die in missing_languages stehen.',
            '- Gib pro Sprache immer attribute_name und attribute_value zurück.',
            '- Behalte technische Begriffe, Maßeinheiten und Schreibweisen fachlich korrekt bei.',
            'Erwartetes Antwortformat im json-Codeblock:',
            '```json',
            '{',
            '  "translations": [',
            '    {',
            '      "article_id": "53",',
            '      "sort_order": "1",',
            '      "translations": {',
            '        "en": {',
            '          "attribute_name": "Diameter",',
            '          "attribute_value": "450 mm"',
            '        },',
            '        "fr": {',
            '          "attribute_name": "Diamètre",',
            '          "attribute_value": "450 mm"',
            '        },',
            '        "nl": {',
            '          "attribute_name": "Diameter",',
            '          "attribute_value": "450 mm"',
            '        }',
            '      }',
            '    }',
            '  ]',
            '}',
            '```',
            'Ausgangsdaten:',
            (string) $payloadJson,
        ]);
    }

    private function buildPayload(array $items): array
    {
        return [
            'task' => 'translate_attributes',
            'source_language' => 'de',
            'target_languages' => self::TARGET_LANGUAGES,
            'items' => $items,
        ];
    }

    private function normalizeImportEntries(mixed $decoded): array
    {
        if (is_array($decoded) && isset($decoded['translations']) && is_array($decoded['translations'])) {
            return $decoded['translations'];
        }

        if (is_array($decoded) && array_is_list($decoded)) {
            return $decoded;
        }

        if (is_array($decoded) && isset($decoded['items']) && is_array($decoded['items'])) {
            return $decoded['items'];
        }

        return [];
    }

    private function extractJsonPayload(string $payload): string
    {
        if ($payload === '') {
            return '';
        }

        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $payload, $matches) === 1) {
            return trim((string) ($matches[1] ?? ''));
        }

        return $payload;
    }

    private function findExistingAttributeTranslationId(string $articleId, string $sortOrder, string $language): ?int
    {
        $statement = $this->pdo->prepare(
            "SELECT id
             FROM attribute_translations
             WHERE article_id = :article_id
               AND sort_order = :sort_order
               AND language = :language
             LIMIT 1"
        );
        $statement->execute([
            'article_id' => $articleId,
            'sort_order' => $sortOrder,
            'language' => $language,
        ]);

        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    private function getNextAttributeTranslationId(): int
    {
        return (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM attribute_translations')->fetchColumn();
    }

    private function buildAttributeKey(string $articleId, string $sortOrder): string
    {
        return $articleId . '|' . $sortOrder;
    }

    private function hasAttributeContent(array $row): bool
    {
        return trim((string) ($row['attribute_name'] ?? '')) !== ''
            || trim((string) ($row['attribute_value'] ?? '')) !== '';
    }
}
