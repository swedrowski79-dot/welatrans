<?php

declare(strict_types=1);

class AttributeTranslationRepository
{
    private const SUPPORTED_LANGUAGES = ['de', 'en', 'fr', 'nl'];
    private const TARGET_LANGUAGES = ['en', 'fr', 'nl'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getOverview(array $filters): array
    {
        $items = [];
        foreach ($this->fetchActiveRows() as $row) {
            $item = $this->mapOverviewRow($row);

            if (($filters['source_text'] ?? '') !== '' && stripos($item['source_text'], (string) $filters['source_text']) === false) {
                continue;
            }

            if (($filters['overall_status'] ?? '') !== '' && $item['overall_status'] !== $filters['overall_status']) {
                continue;
            }

            $items[] = $item;
        }

        usort(
            $items,
            static function (array $left, array $right): int {
                $statusOrder = ['missing' => 1, 'in_progress' => 2, 'completed' => 3];
                $compare = ($statusOrder[$left['overall_status']] ?? 9) <=> ($statusOrder[$right['overall_status']] ?? 9);
                if ($compare !== 0) {
                    return $compare;
                }

                return strnatcasecmp($left['source_text'], $right['source_text']);
            }
        );

        return $items;
    }

    public function countMissing(?string $language = null): int
    {
        $count = 0;
        foreach ($this->fetchActiveRows() as $row) {
            $languages = $this->buildLanguageStatuses($row);
            if ($language !== null && $language !== '') {
                if (($languages[$language] ?? 'missing') !== 'completed') {
                    $count++;
                }
                continue;
            }

            if ($this->calculateOverallStatus($languages) !== 'completed') {
                $count++;
            }
        }

        return $count;
    }

    public function countCompleted(?string $language = null): int
    {
        $count = 0;
        foreach ($this->fetchActiveRows() as $row) {
            $languages = $this->buildLanguageStatuses($row);
            if ($language !== null && $language !== '') {
                if (($languages[$language] ?? 'missing') === 'completed') {
                    $count++;
                }
                continue;
            }

            if ($this->calculateOverallStatus($languages) === 'completed') {
                $count++;
            }
        }

        return $count;
    }

    public function findById(string $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT *
             FROM attribute_translations
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    public function findAllById(string $id): array
    {
        $row = $this->findById($id);
        if ($row === null) {
            return [];
        }

        $rows = [];
        foreach (self::SUPPORTED_LANGUAGES as $language) {
            $rows[$language] = [
                'id' => (string) ($row['id'] ?? ''),
                'language' => $language,
                'attribute_name' => trim((string) ($row[$language] ?? '')),
            ];
        }

        return $rows;
    }

    public function findBaseData(string $id): ?array
    {
        $row = $this->findById($id);
        if ($row === null) {
            return null;
        }

        return $this->mapOverviewRow($row);
    }

    public function save(array $data): void
    {
        $id = trim((string) ($data['id'] ?? ''));
        if ($id === '') {
            throw new RuntimeException('Attribut-ID fehlt.');
        }

        $existing = $this->findById($id);
        if ($existing === null) {
            throw new RuntimeException('Attributeintrag nicht gefunden.');
        }

        $updates = [];
        $params = ['id' => $id];
        foreach (self::SUPPORTED_LANGUAGES as $language) {
            if (!array_key_exists($language, $data)) {
                continue;
            }

            $updates[] = '`' . $language . '` = :' . $language;
            $params[$language] = $this->normalizeNullableText($data[$language]);
        }

        if (isset($data['source_text'])) {
            $sourceText = trim((string) $data['source_text']);
            $updates[] = 'source_text = :source_text';
            $updates[] = 'normalized_key = :normalized_key';
            $params['source_text'] = $sourceText;
            $params['normalized_key'] = $this->normalizeTextKey($sourceText);
        }

        if (isset($data['source_directory'])) {
            $updates[] = 'source_directory = :source_directory';
            $params['source_directory'] = $this->normalizeNullableText($data['source_directory']);
        }

        if ($updates === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            'UPDATE attribute_translations
             SET ' . implode(",\n                 ", $updates) . '
             WHERE id = :id'
        );
        $statement->execute($params);
    }

    public function deleteById(string $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM attribute_translations WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function findNextIncompleteId(string $currentId, string $language): ?array
    {
        $items = $this->getOverview(['overall_status' => '', 'source_text' => '']);
        $filtered = array_values(array_filter(
            $items,
            static fn (array $item): bool => ($item['languages'][$language] ?? 'missing') !== 'completed'
        ));

        foreach ($filtered as $index => $item) {
            if ((string) $item['id'] !== $currentId) {
                continue;
            }

            return $filtered[$index + 1] ?? null;
        }

        return $filtered[0] ?? null;
    }

    public function create(array $data): string
    {
        $sourceText = trim((string) ($data['source_text'] ?? ''));
        if ($sourceText === '') {
            throw new RuntimeException('Der deutsche Attributname darf nicht leer sein.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO attribute_translations (
                source_text,
                normalized_key,
                de,
                en,
                fr,
                nl,
                source_directory,
                is_active
            ) VALUES (
                :source_text,
                :normalized_key,
                :de,
                :en,
                :fr,
                :nl,
                :source_directory,
                :is_active
            )'
        );
        $statement->execute([
            'source_text' => $sourceText,
            'normalized_key' => $this->normalizeTextKey($sourceText),
            'de' => $sourceText,
            'en' => $this->normalizeNullableText($data['en'] ?? null),
            'fr' => $this->normalizeNullableText($data['fr'] ?? null),
            'nl' => $this->normalizeNullableText($data['nl'] ?? null),
            'source_directory' => $this->normalizeNullableText($data['source_directory'] ?? null),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ]);

        return (string) $this->pdo->lastInsertId();
    }

    private function fetchActiveRows(): array
    {
        return $this->pdo->query(
            'SELECT *
             FROM attribute_translations
             WHERE is_active = 1'
        )->fetchAll();
    }

    private function mapOverviewRow(array $row): array
    {
        $languages = $this->buildLanguageStatuses($row);

        return [
            'id' => (string) ($row['id'] ?? ''),
            'source_text' => trim((string) ($row['source_text'] ?? '')),
            'normalized_key' => trim((string) ($row['normalized_key'] ?? '')),
            'source_directory' => trim((string) ($row['source_directory'] ?? '')),
            'languages' => $languages,
            'overall_status' => $this->calculateOverallStatus($languages),
            'edit_language' => $this->resolveEditLanguage($languages),
            'detected_at' => '',
            'last_checked_at' => '',
        ];
    }

    private function buildLanguageStatuses(array $row): array
    {
        $statuses = [];
        foreach (self::SUPPORTED_LANGUAGES as $language) {
            $value = trim((string) ($row[$language] ?? ''));
            $statuses[$language] = $value !== '' ? 'completed' : 'missing';
        }

        return $statuses;
    }

    private function calculateOverallStatus(array $languages): string
    {
        foreach (self::TARGET_LANGUAGES as $language) {
            if (($languages[$language] ?? 'missing') !== 'completed') {
                return 'missing';
            }
        }

        return 'completed';
    }

    private function resolveEditLanguage(array $languages): string
    {
        foreach (self::TARGET_LANGUAGES as $language) {
            if (($languages[$language] ?? 'missing') !== 'completed') {
                return $language;
            }
        }

        return 'de';
    }

    private function normalizeNullableText(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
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
