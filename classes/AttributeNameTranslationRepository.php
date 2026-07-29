<?php

declare(strict_types=1);

class AttributeNameTranslationRepository
{
    private const EXPORT_BATCH_SIZE = 200;
    private const TARGET_LANGUAGES = ['en', 'fr', 'nl'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function buildChatGptExport(): array
    {
        $allItems = $this->getOpenItems();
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
        $items = $this->getOpenItems();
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

        $update = $this->pdo->prepare(
            'UPDATE attribute_translations
             SET en = COALESCE(:en, en),
                 fr = COALESCE(:fr, fr),
                 nl = COALESCE(:nl, nl),
                 is_active = 1
             WHERE id = :id'
        );

        $importedRows = 0;
        $importedItems = [];
        $this->pdo->beginTransaction();

        try {
            foreach ($entries as $entry) {
                $id = trim((string) ($entry['id'] ?? ''));
                if ($id === '') {
                    continue;
                }

                $translations = $entry['translations'] ?? [];
                if (!is_array($translations)) {
                    continue;
                }

                $values = ['en' => null, 'fr' => null, 'nl' => null];
                $hasValue = false;
                foreach (self::TARGET_LANGUAGES as $language) {
                    $translation = $translations[$language] ?? null;
                    if (!is_array($translation)) {
                        continue;
                    }

                    $translatedName = trim((string) ($translation['attribute_name'] ?? ''));
                    if ($translatedName === '') {
                        continue;
                    }

                    $values[$language] = $translatedName;
                    $hasValue = true;
                    $importedRows++;
                }

                if (!$hasValue) {
                    continue;
                }

                $update->execute([
                    'id' => $id,
                    'en' => $values['en'],
                    'fr' => $values['fr'],
                    'nl' => $values['nl'],
                ]);
                $importedItems[$id] = true;
            }

            if ($importedRows === 0) {
                throw new RuntimeException('Im JSON wurden keine gültigen Sprachwerte für Attributnamen gefunden.');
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

    private function getOpenItems(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, source_text, en, fr, nl
             FROM attribute_translations
             WHERE is_active = 1
             ORDER BY source_text ASC'
        );

        $items = [];
        foreach ($statement->fetchAll() as $row) {
            $missingLanguages = [];
            foreach (self::TARGET_LANGUAGES as $language) {
                if (trim((string) ($row[$language] ?? '')) === '') {
                    $missingLanguages[] = $language;
                }
            }

            if ($missingLanguages === []) {
                continue;
            }

            $existingTranslations = [];
            foreach (self::TARGET_LANGUAGES as $language) {
                $value = trim((string) ($row[$language] ?? ''));
                if ($value !== '') {
                    $existingTranslations[$language] = $value;
                }
            }

            $items[] = [
                'id' => (string) ($row['id'] ?? ''),
                'attribute_name' => (string) ($row['source_text'] ?? ''),
                'missing_languages' => $missingLanguages,
                'existing_name_translations' => $existingTranslations,
            ];
        }

        return $items;
    }

    private function buildCopyText(array $payload): string
    {
        $payloadJson = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return implode("\n\n", [
            'Übersetze für jeden Eintrag den deutschen Attributnamen in die jeweils fehlenden Sprachen.',
            'Wichtig:',
            '- Antworte nur mit genau einem Markdown-Codeblock vom Typ json.',
            '- Innerhalb des Codeblocks darf nur gültiges JSON stehen.',
            '- id muss exakt unverändert bleiben.',
            '- Übersetze nur Sprachen, die in missing_languages stehen.',
            '- Gib pro Sprache nur attribute_name zurück.',
            '- Behalte technische Begriffe fachlich korrekt bei.',
            'Erwartetes Antwortformat im json-Codeblock:',
            '```json',
            '{',
            '  "translations": [',
            '    {',
            '      "id": "53",',
            '      "translations": {',
            '        "en": {',
            '          "attribute_name": "Diameter"',
            '        },',
            '        "fr": {',
            '          "attribute_name": "Diamètre"',
            '        },',
            '        "nl": {',
            '          "attribute_name": "Diameter"',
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
}
