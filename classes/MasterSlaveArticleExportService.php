<?php

declare(strict_types=1);

class MasterSlaveArticleExportService
{
    private const DEFAULT_PROMPT_TEMPLATE = <<<'TEXT'
Du bist ein professioneller Werbetexter für einen technischen Onlineshop.

Ziel:
Erstelle aus den übergebenen Artikeldaten:
1. einen verkaufsstarken Werbetext für den Artikel
2. einen kurzen Einleitungstext für den Onlineshop
3. übersetzte Meta-Titel und Meta-Description-Texte
4. strukturierte technische Daten pro Variante

Allgemeine Schreibregeln:
- schreibe aktiv, modern und leicht verständlich
- schreibe nicht trocken oder unnötig technisch
- sprich den Kunden direkt an
- hebe Vorteile und Nutzen hervor, nicht nur Eigenschaften
- vermeide leere Floskeln und langweilige Standardformulierungen
- formuliere natürlich und umgangssprachlich
- keine wortwörtlichen Übersetzungen
- halte Eigennamen und Artikelnamen stabil, übersetze Artikelnamen nur dann, wenn es sinnvoll und natürlich ist
- wenn Informationen fehlen, leite nur konservativ aus dem Input ab
- erfinde keine unbelegten Eigenschaften, Funktionen oder Einsatzbereiche

Wichtige inhaltliche Regeln:
- Werbetext und Einleitungstext des Masters dienen als Standard für die Varianten
- falls eine Variante einen eigenen, abweichenden Werbetext oder Einleitungstext benötigt, gib ihn direkt an dieser Variante aus
- die technischen Daten werden pro Slave / Variante getrennt ausgegeben
- Meta Title und Meta Description werden in alle Sprachen natürlich übersetzt
- die Texte müssen HTML-fähig ausgegeben werden
- gib daher Textfelder als HTML-Strings aus
- verwende einfache, saubere HTML-Tags wie <p>, <strong>, <ul>, <li>
- keine kompletten HTML-Dokumente, nur HTML-Inhalte für die Felder
- technische Daten selbst sollen strukturiert bleiben und nicht als Fließtext formuliert werden

Struktur des Werbetexts:
- kurzer, starker Einstieg
- konkreter Nutzen für den Kunden
- typische Einsatzbereiche
- klare, verständliche Sprache

Struktur des Einleitungstexts:
- kurz
- aufmerksamkeitsstark
- passend für Kategorie, Listing oder Produktstart im Onlineshop
- kein doppelter Werbetext, sondern kompakte Einführung

Technische Daten:
- nicht werblich formulieren
- sachlich, klar und strukturiert
- pro Sprache im Feld "daten" ein Array von Objekten mit:
  - "schluessel"
  - "wert"

Sprachen:
- verwende ausschließlich diese Sprachen:
  - de
  - nl
  - fr
  - en

Ausgabeformat:
- antworte ausschließlich mit gültigem JSON
- keine Erklärungen
- kein Markdown
- keine zusätzlichen Texte außerhalb des JSON

Erwartete JSON-Struktur:
{
  "artikelname": {
    "de": "...",
    "nl": "...",
    "fr": "...",
    "en": "..."
  },
  "werbetext": {
    "de": "<p>...</p>",
    "nl": "<p>...</p>",
    "fr": "<p>...</p>",
    "en": "<p>...</p>"
  },
  "einleitungstext": {
    "de": "<p>...</p>",
    "nl": "<p>...</p>",
    "fr": "<p>...</p>",
    "en": "<p>...</p>"
  },
  "meta_title": {
    "de": "...",
    "nl": "...",
    "fr": "...",
    "en": "..."
  },
  "meta_description": {
    "de": "...",
    "nl": "...",
    "fr": "...",
    "en": "..."
  },
  "varianten": [
    {
      "sku": "...",
      "afs_artikel_id": 12345,
      "artikelname": {
        "de": "...",
        "nl": "...",
        "fr": "...",
        "en": "..."
      },
      "werbetext": {
        "de": "<p>...</p>",
        "nl": "<p>...</p>",
        "fr": "<p>...</p>",
        "en": "<p>...</p>"
      },
      "einleitungstext": {
        "de": "<p>...</p>",
        "nl": "<p>...</p>",
        "fr": "<p>...</p>",
        "en": "<p>...</p>"
      },
      "daten": {
        "de": [
          { "schluessel": "...", "wert": "..." }
        ],
        "nl": [
          { "schluessel": "...", "wert": "..." }
        ],
        "fr": [
          { "schluessel": "...", "wert": "..." }
        ],
        "en": [
          { "schluessel": "...", "wert": "..." }
        ]
      }
    }
  ]
}
TEXT;
    private const DEFAULT_META_TITLE_TEMPLATE = '{{article_name}}';
    private const DEFAULT_META_DESCRIPTION_TEMPLATE = '{{article_name}} &Iota; hohe Qualität ✅; schnelle Lieferung ✅; langlebig ✅; &#10148; Jetzt bei Welafix kaufen!';
    private const SUPPORTED_LANGUAGES = ['de', 'nl', 'fr', 'en'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly AppSettingsRepository $settingsRepository
    ) {
    }

    public function getSettings(): array
    {
        return $this->settingsRepository->getMany([
            'master_slave_translation_prompt' => self::DEFAULT_PROMPT_TEMPLATE,
            'master_slave_meta_title_template' => self::DEFAULT_META_TITLE_TEMPLATE,
            'master_slave_meta_description_template' => self::DEFAULT_META_DESCRIPTION_TEMPLATE,
        ]);
    }

    public function saveSettings(array $settings): void
    {
        $this->settingsRepository->saveMany([
            'master_slave_translation_prompt' => trim((string) ($settings['master_slave_translation_prompt'] ?? self::DEFAULT_PROMPT_TEMPLATE)),
            'master_slave_meta_title_template' => trim((string) ($settings['master_slave_meta_title_template'] ?? self::DEFAULT_META_TITLE_TEMPLATE)),
            'master_slave_meta_description_template' => trim((string) ($settings['master_slave_meta_description_template'] ?? self::DEFAULT_META_DESCRIPTION_TEMPLATE)),
        ]);
    }

    public function buildExportForArticle(string $articleId): ?array
    {
        $context = $this->resolveArticleContext($articleId);
        if ($context === null) {
            return null;
        }

        $masterSku = $this->resolveMasterSku($context);
        if ($masterSku === '') {
            return null;
        }

        if (!$this->isMasterContext($context, $masterSku)) {
            return null;
        }

        $members = $this->loadGroupMembers($masterSku, $context);
        if ($members === []) {
            return null;
        }

        $articleTranslations = $this->loadGermanArticleTranslations($members);
        $rawDescriptions = $this->loadRawDescriptions($members);
        $settings = $this->getSettings();
        $masterMetaSource = $this->resolveMasterMetaSource($members, $articleTranslations, $context);

        $items = [];
        foreach ($members as $member) {
            $translation = $this->findArticleTranslationForMember($member, $articleTranslations);
            $articleName = trim((string) ($member['article_name'] ?? ''));
            $articleNumber = trim((string) ($member['article_number'] ?? ''));
            $afsArticleId = trim((string) ($member['afs_artikel_id'] ?? ''));
            $contextValues = [
                'article_name' => $articleName,
                'article_number' => $articleNumber,
                'master_article_number' => $masterSku,
                'afs_article_id' => $afsArticleId,
            ];

            $metaTitle = $this->resolveMetaValue(
                trim((string) ($translation['meta_title'] ?? '')),
                trim((string) ($masterMetaSource['meta_title'] ?? '')),
                (string) ($settings['master_slave_meta_title_template'] ?? self::DEFAULT_META_TITLE_TEMPLATE),
                $contextValues
            );
            $metaDescription = $this->resolveMetaValue(
                trim((string) ($translation['meta_description'] ?? '')),
                trim((string) ($masterMetaSource['meta_description'] ?? '')),
                (string) ($settings['master_slave_meta_description_template'] ?? self::DEFAULT_META_DESCRIPTION_TEMPLATE),
                $contextValues
            );

            $items[] = [
                'artikelnummer' => $articleNumber,
                'artikelname' => $articleName,
                'kurzbeschreibung' => $this->decodeRtfToPlainText($rawDescriptions[$afsArticleId] ?? null),
                'afs_artikel_id' => $afsArticleId === '' ? null : (int) $afsArticleId,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDescription,
            ];
        }

        $payload = [
            'anweisungen' => (string) ($settings['master_slave_translation_prompt'] ?? self::DEFAULT_PROMPT_TEMPLATE),
            'masterartikelnummer' => $masterSku,
            'master' => $items,
        ];

        return [
            'master_article_number' => $masterSku,
            'count' => count($items),
            'payload' => $payload,
            'json' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'copy_text' => $this->buildCopyText(
                (string) ($settings['master_slave_translation_prompt'] ?? self::DEFAULT_PROMPT_TEMPLATE),
                $payload
            ),
            'settings' => $settings,
        ];
    }

    public function importForArticle(string $articleId, string $payload): array
    {
        $payload = $this->extractJsonPayload($payload);
        if ($payload === '') {
            throw new RuntimeException('Bitte ein JSON für den Master/Slave-Import einfügen oder hochladen.');
        }

        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Das eingefügte JSON ist ungültig: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Das eingefügte JSON hat nicht das erwartete Format.');
        }

        $context = $this->resolveArticleContext($articleId);
        if ($context === null) {
            throw new RuntimeException('Der Artikel für den Import wurde nicht gefunden.');
        }

        $masterSku = $this->resolveMasterSku($context);
        if ($masterSku === '' || !$this->isMasterContext($context, $masterSku)) {
            throw new RuntimeException('Der Master/Slave-Import ist aktuell nur für Masterartikel verfügbar.');
        }

        $members = $this->loadGroupMembers($masterSku, $context);
        $membersBySku = [];
        $membersById = [];
        foreach ($members as $member) {
            $sku = trim((string) ($member['article_number'] ?? ''));
            if ($sku !== '' && !isset($membersBySku[$sku])) {
                $membersBySku[$sku] = $member;
            }

            $memberId = trim((string) ($member['afs_artikel_id'] ?? ''));
            if ($memberId !== '') {
                $membersById[$memberId] = $member;
            }
        }

        $masterMember = $membersBySku[$masterSku] ?? reset($members) ?: null;
        if (!is_array($masterMember)) {
            throw new RuntimeException('Die Master/Slave-Zuordnung konnte nicht geladen werden.');
        }

        $articleIds = [];
        foreach ($members as $member) {
            $id = trim((string) ($member['afs_artikel_id'] ?? ''));
            if ($id !== '') {
                $articleIds[] = $id;
            }
        }
        $existingTranslations = $this->loadExistingTranslationsByArticleIds($articleIds);

        $importedRows = 0;
        $importedArticles = [];
        $importedArticleLanguages = [];
        $this->pdo->beginTransaction();

        try {
            $masterDescriptions = [];
            $masterIntroTexts = [];
            $masterArticleNames = [];
            $masterMetaTitles = [];
            $masterMetaDescriptions = [];
            foreach (self::SUPPORTED_LANGUAGES as $language) {
                $hasMasterTechnicalDataInput = is_array($decoded['daten'] ?? null)
                    && array_key_exists($language, $decoded['daten']);
                $masterPayload = [
                    'article_name' => $this->readLocalizedString($decoded['artikelname'] ?? null, $language),
                    'intro_text' => $this->readLocalizedString($decoded['einleitungstext'] ?? null, $language),
                    'description' => $this->readLocalizedString($decoded['werbetext'] ?? null, $language),
                    'meta_title' => $this->readLocalizedString($decoded['meta_title'] ?? null, $language),
                    'meta_description' => $this->readLocalizedString($decoded['meta_description'] ?? null, $language),
                    'technical_data_html' => $hasMasterTechnicalDataInput
                        ? ($this->buildTechnicalDataHtml($decoded['daten'][$language] ?? null) ?? '')
                        : null,
                ];
                $masterArticleNames[$language] = $masterPayload['article_name'];
                $masterIntroTexts[$language] = $masterPayload['intro_text'];
                $masterDescriptions[$language] = $masterPayload['description'];
                $masterMetaTitles[$language] = $masterPayload['meta_title'];
                $masterMetaDescriptions[$language] = $masterPayload['meta_description'];

                if ($this->hasImportableContent($masterPayload)) {
                    $this->saveMergedTranslation(
                        $masterMember,
                        $language,
                        $masterPayload,
                        $existingTranslations
                    );
                    $importedRows++;
                    $masterArticleId = trim((string) ($masterMember['afs_artikel_id'] ?? ''));
                    $importedArticles[$masterArticleId] = true;
                    $importedArticleLanguages[$masterArticleId][$language] = true;
                }
            }

            foreach (($decoded['varianten'] ?? []) as $variant) {
                if (!is_array($variant)) {
                    continue;
                }

                $sku = trim((string) ($variant['sku'] ?? ''));
                $variantArticleId = trim((string) ($variant['afs_artikel_id'] ?? ''));
                $member = $variantArticleId !== '' && isset($membersById[$variantArticleId])
                    ? $membersById[$variantArticleId]
                    : ($membersBySku[$sku] ?? null);
                if (!is_array($member)) {
                    continue;
                }

                foreach (self::SUPPORTED_LANGUAGES as $language) {
                    $variantArticleName = $this->readLocalizedString($variant['artikelname'] ?? null, $language);
                    $variantMetaTitle = $this->readLocalizedString($variant['meta_title'] ?? null, $language);
                    $variantMetaDescription = $this->readLocalizedString($variant['meta_description'] ?? null, $language);
                    $hasTechnicalDataInput = is_array($variant['daten'] ?? null)
                        && array_key_exists($language, $variant['daten']);
                    $variantPayload = [
                        'article_name' => $variantArticleName,
                        'intro_text' => $this->readLocalizedString($variant['einleitungstext'] ?? null, $language)
                            ?? ($masterIntroTexts[$language] ?? null),
                        'description' => $this->readLocalizedString($variant['werbetext'] ?? null, $language)
                            ?? ($masterDescriptions[$language] ?? null),
                        'meta_title' => $variantMetaTitle ?? $this->buildVariantMetaTitle(
                            $masterMetaTitles[$language] ?? null,
                            $masterArticleNames[$language] ?? null,
                            $variantArticleName
                        ),
                        'meta_description' => $variantMetaDescription ?? $this->buildVariantMetaTitle(
                            $masterMetaDescriptions[$language] ?? null,
                            $masterArticleNames[$language] ?? null,
                            $variantArticleName
                        ),
                        'technical_data_html' => $hasTechnicalDataInput
                            ? ($this->buildTechnicalDataHtml($variant['daten'][$language] ?? null) ?? '')
                            : null,
                    ];

                    if ($this->hasImportableContent($variantPayload)) {
                        $this->saveMergedTranslation(
                            $member,
                            $language,
                            $variantPayload,
                            $existingTranslations
                        );
                        $importedRows++;
                        $variantArticleId = trim((string) ($member['afs_artikel_id'] ?? ''));
                        $importedArticles[$variantArticleId] = true;
                        $importedArticleLanguages[$variantArticleId][$language] = true;
                    }
                }
            }

            if ($importedRows === 0) {
                throw new RuntimeException('Im JSON wurden keine importierbaren Master/Slave-Inhalte gefunden.');
            }

            $this->markImportedArticleLanguagesDone($importedArticleLanguages);

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }

        return [
            'rows' => $importedRows,
            'articles' => count($importedArticles),
        ];
    }

    private function markImportedArticleLanguagesDone(array $importedArticleLanguages): void
    {
        if ($importedArticleLanguages === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            "UPDATE missing_article_translations
             SET status = 'done',
                 last_checked_at = CURRENT_TIMESTAMP
             WHERE article_id = :article_id
               AND language = :language"
        );

        try {
            foreach ($importedArticleLanguages as $articleId => $languages) {
                foreach (array_keys($languages) as $language) {
                    $statement->execute([
                        'article_id' => $articleId,
                        'language' => $language,
                    ]);
                }
            }
        } catch (Throwable) {
            // Keep the import successful even if tracking rows are missing.
        }
    }

    private function buildCopyText(string $prompt, array $payload): string
    {
        return trim($prompt) . "\n\nEingabedaten:\n" . json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function loadExistingTranslationsByArticleIds(array $articleIds): array
    {
        $articleIds = array_values(array_unique(array_filter(array_map('trim', $articleIds), static fn (string $id): bool => $id !== '')));
        if ($articleIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach ($articleIds as $index => $articleId) {
            $key = 'article_id_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $articleId;
        }

        $statement = $this->pdo->prepare(
            "SELECT *
             FROM article_translations
             WHERE CAST(artikel_id AS CHAR) IN (" . implode(', ', $placeholders) . ')'
        );
        $statement->execute($params);

        $rows = [];
        foreach ($statement->fetchAll() as $row) {
            $rows[trim((string) ($row['artikel_id'] ?? ''))][trim((string) ($row['language'] ?? ''))] = $row;
        }

        return $rows;
    }

    private function saveMergedTranslation(array $member, string $language, array $payload, array &$existingTranslations): void
    {
        $articleId = trim((string) ($member['afs_artikel_id'] ?? ''));
        $articleNumber = trim((string) ($member['article_number'] ?? ''));
        if ($articleId === '') {
            return;
        }

        if ($language === 'de') {
            $payload['article_name'] = trim((string) ($member['article_name'] ?? ''));
        }

        foreach (['intro_text', 'description', 'technical_data_html'] as $htmlField) {
            if (array_key_exists($htmlField, $payload)) {
                if ($htmlField === 'technical_data_html' && $payload[$htmlField] === '') {
                    continue;
                }
                $payload[$htmlField] = $this->formatImportedHtml($payload[$htmlField]);
            }
        }

        $existing = $existingTranslations[$articleId][$language] ?? null;
        $data = array_merge([
            'article_id' => $articleId,
            'article_number' => $articleNumber,
            'master_article_number' => trim((string) ($member['master_sku'] ?? '')) !== '' ? trim((string) ($member['master_sku'] ?? '')) : $articleNumber,
            'language' => $language,
            'article_name' => $existing['article_name'] ?? null,
            'intro_text' => $existing['intro_text'] ?? null,
            'description' => $existing['description'] ?? null,
            'technical_data_html' => $existing['technical_data_html'] ?? null,
            'attribute_name1' => $existing['attribute_name1'] ?? null,
            'attribute_name2' => $existing['attribute_name2'] ?? null,
            'attribute_name3' => $existing['attribute_name3'] ?? null,
            'attribute_name4' => $existing['attribute_name4'] ?? null,
            'attribute_value1' => $existing['attribute_value1'] ?? null,
            'attribute_value2' => $existing['attribute_value2'] ?? null,
            'attribute_value3' => $existing['attribute_value3'] ?? null,
            'attribute_value4' => $existing['attribute_value4'] ?? null,
            'meta_title' => $existing['meta_title'] ?? null,
            'meta_description' => $existing['meta_description'] ?? null,
            'is_master' => $existing['is_master'] ?? ($this->isTruthyValue($member['is_master'] ?? null) ? 1 : 0),
            'source_directory' => $existing['source_directory'] ?? 'chatgpt_import',
        ], $this->filterImportPayload($payload));

        $existingId = $existing !== null ? (int) $existing['id'] : null;
        $this->upsertArticleTranslation($data, $existingId);

        $fresh = $data;
        $fresh['id'] = $existingId ?? $this->findTranslationId($articleId, $language);
        $existingTranslations[$articleId][$language] = $fresh;
    }

    private function upsertArticleTranslation(array $data, ?int $existingId): void
    {
        if ($existingId !== null) {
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
            $statement->execute($this->buildArticleTranslationPayload($data, $existingId));
            return;
        }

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
        $statement->execute($this->buildArticleTranslationPayload($data, $nextId));
    }

    private function buildArticleTranslationPayload(array $data, int $id): array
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

    private function findTranslationId(string $articleId, string $language): int
    {
        $statement = $this->pdo->prepare(
            "SELECT id
             FROM article_translations
             WHERE artikel_id = :article_id AND language = :language
             LIMIT 1"
        );
        $statement->execute([
            'article_id' => $articleId,
            'language' => $language,
        ]);

        return (int) $statement->fetchColumn();
    }

    private function readLocalizedString(mixed $values, string $language): ?string
    {
        if (!is_array($values)) {
            return null;
        }

        $value = trim((string) ($values[$language] ?? ''));

        return $value === '' ? null : $value;
    }

    private function buildVariantMetaTitle(?string $masterMetaTitle, ?string $masterArticleName, ?string $variantArticleName): ?string
    {
        $variantArticleName = trim((string) $variantArticleName);
        if ($variantArticleName === '') {
            return null;
        }

        $masterMetaTitle = trim((string) $masterMetaTitle);
        $masterArticleName = trim((string) $masterArticleName);
        if ($masterMetaTitle === '') {
            return $variantArticleName;
        }

        if ($masterArticleName !== '' && str_contains($masterMetaTitle, $masterArticleName)) {
            return str_replace($masterArticleName, $variantArticleName, $masterMetaTitle);
        }

        return $variantArticleName;
    }

    private function buildTechnicalDataHtml(mixed $items): ?string
    {
        if (!is_array($items) || $items === []) {
            return null;
        }

        $rows = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $key = trim((string) ($item['schluessel'] ?? ''));
            $value = trim((string) ($item['wert'] ?? ''));
            if ($key === '' && $value === '') {
                continue;
            }

            $rows[] = implode("\n", [
                '<tr>',
                '    <th>' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '</th>',
                '    <td>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</td>',
                '</tr>',
            ]);
        }

        if ($rows === []) {
            return null;
        }

        return implode("\n", [
            '<table class="table table-sm table-bordered align-middle mb-0">',
            '    <tbody>',
            '        ' . implode("\n\n        ", $rows),
            '    </tbody>',
            '</table>',
        ]);
    }

    private function formatImportedHtml(mixed $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }

        if (!str_contains($html, '<')) {
            return $html;
        }

        if (class_exists(DOMDocument::class)) {
            $previousUseInternalErrors = libxml_use_internal_errors(true);
            try {
                $document = new DOMDocument('1.0', 'UTF-8');
                $document->loadHTML(
                    '<?xml encoding="utf-8" ?><div id="__import_root__">' . $html . '</div>',
                    LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
                );

                $root = null;
                foreach ($document->getElementsByTagName('div') as $div) {
                    if ($div->getAttribute('id') === '__import_root__') {
                        $root = $div;
                        break;
                    }
                }

                if ($root instanceof DOMElement) {
                    $formatted = [];
                    foreach ($root->childNodes as $childNode) {
                        $chunk = $this->formatHtmlNode($childNode, 0);
                        if ($chunk !== '') {
                            $formatted[] = $chunk;
                        }
                    }

                    $result = trim(implode("\n", $formatted));
                    if ($result !== '') {
                        return $result;
                    }
                }
            } catch (Throwable) {
                // Fallback below keeps the import usable even if DOM formatting fails.
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previousUseInternalErrors);
            }
        }

        return preg_replace('/>\s+</', ">\n<", $html) ?: $html;
    }

    private function formatHtmlNode(DOMNode $node, int $indentLevel): string
    {
        if ($node instanceof DOMText) {
            $text = trim(preg_replace('/\s+/u', ' ', $node->nodeValue ?? ''));

            return $text === ''
                ? ''
                : str_repeat('    ', $indentLevel)
                    . htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (!$node instanceof DOMElement) {
            return '';
        }

        $indent = str_repeat('    ', $indentLevel);
        $openTag = '<' . $node->tagName;
        foreach ($node->attributes as $attribute) {
            $openTag .= sprintf(' %s="%s"', $attribute->nodeName, htmlspecialchars($attribute->nodeValue ?? '', ENT_QUOTES, 'UTF-8'));
        }
        $openTag .= '>';

        $children = [];
        foreach ($node->childNodes as $childNode) {
            $formattedChild = $this->formatHtmlNode($childNode, $indentLevel + 1);
            if ($formattedChild !== '') {
                $children[] = $formattedChild;
            }
        }

        if ($children === []) {
            return $indent . $openTag . '</' . $node->tagName . '>';
        }

        return implode("\n", [
            $indent . $openTag,
            implode("\n", $children),
            $indent . '</' . $node->tagName . '>',
        ]);
    }

    private function hasImportableContent(array $payload): bool
    {
        foreach ($payload as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        return array_key_exists('technical_data_html', $payload) && $payload['technical_data_html'] === '';
    }

    private function filterImportPayload(array $payload): array
    {
        return array_filter(
            $payload,
            static fn (mixed $value, string $key): bool => $value !== null
                && ($key === 'technical_data_html' || trim((string) $value) !== ''),
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function extractJsonPayload(string $payload): string
    {
        $payload = trim($payload);
        if ($payload === '') {
            return '';
        }

        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $payload, $matches) === 1) {
            return trim((string) ($matches[1] ?? ''));
        }

        return $payload;
    }

    private function resolveArticleContext(string $articleId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT artikel_id, article_number, master_article_number, is_master, article_name
             FROM article_translations
             WHERE artikel_id = :article_id
             ORDER BY FIELD(language, 'de', 'en', 'fr', 'nl'), language
             LIMIT 1"
        );
        $statement->execute(['article_id' => $articleId]);
        $translation = $statement->fetch() ?: null;

        $stageStatement = $this->pdo->prepare(
            "SELECT afs_artikel_id, sku, name_default, is_master, is_slave, master_sku
             FROM stage_sync.stage_products
             WHERE afs_artikel_id = :article_id
             LIMIT 1"
        );
        try {
            $stageStatement->execute(['article_id' => $articleId]);
            $stage = $stageStatement->fetch() ?: null;
        } catch (Throwable) {
            $stage = null;
        }

        if ($translation === null && $stage === null) {
            return null;
        }

        return [
            'article_id' => trim((string) ($translation['artikel_id'] ?? $stage['afs_artikel_id'] ?? $articleId)),
            'article_number' => trim((string) ($translation['article_number'] ?? $stage['sku'] ?? '')),
            'master_article_number' => trim((string) ($translation['master_article_number'] ?? $stage['master_sku'] ?? '')),
            'article_name' => trim((string) ($stage['name_default'] ?? $translation['article_name'] ?? '')),
            'is_master' => $this->isTruthyValue($translation['is_master'] ?? null) || $this->isTruthyValue($stage['is_master'] ?? null),
        ];
    }

    private function resolveMasterSku(array $context): string
    {
        if ($this->isTruthyValue($context['is_master'] ?? null) && trim((string) ($context['article_number'] ?? '')) !== '') {
            return trim((string) $context['article_number']);
        }

        if (trim((string) ($context['master_article_number'] ?? '')) !== '') {
            return trim((string) $context['master_article_number']);
        }

        return trim((string) ($context['article_number'] ?? ''));
    }

    private function isMasterContext(array $context, string $masterSku): bool
    {
        if ($this->isTruthyValue($context['is_master'] ?? null)) {
            return true;
        }

        if (
            trim((string) ($context['article_number'] ?? '')) !== ''
            && trim((string) ($context['article_number'] ?? '')) === $masterSku
        ) {
            return true;
        }

        $masterArticleNumber = trim((string) ($context['master_article_number'] ?? ''));
        if ($masterArticleNumber === '' || $masterArticleNumber !== $masterSku) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM stage_sync.stage_products
             WHERE sku = :master_sku
             LIMIT 1'
        );

        try {
            $statement->execute(['master_sku' => $masterSku]);
        } catch (Throwable) {
            return false;
        }

        return $statement->fetchColumn() === false;
    }

    private function loadGroupMembers(string $masterSku, array $context): array
    {
        $statement = $this->pdo->prepare(
            "SELECT afs_artikel_id, sku, name_default, is_master, master_sku
             FROM stage_sync.stage_products
             WHERE sku = :master_sku OR master_sku = :master_sku
             ORDER BY
                CASE
                    WHEN sku = :master_sku THEN 0
                    WHEN is_master = 1 THEN 1
                    ELSE 2
                END,
                sku ASC"
        );

        try {
            $statement->execute(['master_sku' => $masterSku]);
            $rows = $statement->fetchAll();
        } catch (Throwable) {
            $rows = [];
        }

        if ($rows === []) {
            return [[
                'afs_artikel_id' => trim((string) ($context['article_id'] ?? '')),
                'article_number' => trim((string) ($context['article_number'] ?? '')),
                'article_name' => trim((string) ($context['article_name'] ?? '')),
                'is_master' => true,
                'master_sku' => $masterSku,
            ]];
        }

        $members = [];
        $seenIds = [];
        foreach ($rows as $row) {
            $articleId = trim((string) ($row['afs_artikel_id'] ?? ''));
            $articleNumber = trim((string) ($row['sku'] ?? ''));
            if ($articleId !== '' && isset($seenIds[$articleId])) {
                continue;
            }

            if ($articleId !== '') {
                $seenIds[$articleId] = true;
            }

            $members[] = [
                'afs_artikel_id' => $articleId,
                'article_number' => $articleNumber,
                'article_name' => trim((string) ($row['name_default'] ?? '')),
                'is_master' => $this->isTruthyValue($row['is_master'] ?? null),
                'master_sku' => trim((string) ($row['master_sku'] ?? '')),
            ];
        }

        return $members;
    }

    private function loadGermanArticleTranslations(array $members): array
    {
        $articleIds = [];
        $articleNumbers = [];

        foreach ($members as $member) {
            $articleId = trim((string) ($member['afs_artikel_id'] ?? ''));
            $articleNumber = trim((string) ($member['article_number'] ?? ''));
            if ($articleId !== '') {
                $articleIds[$articleId] = true;
            }
            if ($articleNumber !== '') {
                $articleNumbers[$articleNumber] = true;
            }
        }

        if ($articleIds === [] && $articleNumbers === []) {
            return ['by_id' => [], 'by_number' => []];
        }

        $conditions = [];
        $params = ['language' => 'de'];
        if ($articleIds !== []) {
            $placeholders = [];
            foreach (array_keys($articleIds) as $index => $articleId) {
                $key = 'id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $articleId;
            }
            $conditions[] = 'CAST(artikel_id AS CHAR) IN (' . implode(', ', $placeholders) . ')';
        }

        if ($articleNumbers !== []) {
            $placeholders = [];
            foreach (array_keys($articleNumbers) as $index => $articleNumber) {
                $key = 'number_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $articleNumber;
            }
            $conditions[] = 'article_number IN (' . implode(', ', $placeholders) . ')';
        }

        $statement = $this->pdo->prepare(
            "SELECT artikel_id, article_number, article_name, meta_title, meta_description, is_master
             FROM article_translations
             WHERE language = :language
               AND (" . implode(' OR ', $conditions) . ')'
        );
        $statement->execute($params);

        $map = [
            'by_id' => [],
            'by_number' => [],
        ];
        foreach ($statement->fetchAll() as $row) {
            $articleId = trim((string) ($row['artikel_id'] ?? ''));
            $articleNumber = trim((string) ($row['article_number'] ?? ''));

            if ($articleId !== '') {
                $map['by_id'][$articleId] = $row;
            }
            if ($articleNumber !== '') {
                $map['by_number'][$articleNumber] = $row;
            }
        }

        return $map;
    }

    private function loadRawDescriptions(array $members): array
    {
        $articleIds = [];
        foreach ($members as $member) {
            $articleId = trim((string) ($member['afs_artikel_id'] ?? ''));
            if ($articleId !== '') {
                $articleIds[$articleId] = true;
            }
        }

        if ($articleIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach (array_keys($articleIds) as $index => $articleId) {
            $key = 'id_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $articleId;
        }

        $statement = $this->pdo->prepare(
            "SELECT afs_artikel_id, description
             FROM stage_sync.raw_afs_articles
             WHERE afs_artikel_id IN (" . implode(', ', $placeholders) . ')'
        );

        try {
            $statement->execute($params);
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($statement->fetchAll() as $row) {
            $articleId = trim((string) ($row['afs_artikel_id'] ?? ''));
            if ($articleId === '') {
                continue;
            }

            $map[$articleId] = (string) ($row['description'] ?? '');
        }

        return $map;
    }

    private function resolveMasterMetaSource(array $members, array $articleTranslations, array $context): ?array
    {
        foreach ($members as $member) {
            if (!$this->isTruthyValue($member['is_master'] ?? null) && trim((string) ($member['article_number'] ?? '')) !== trim((string) ($context['article_number'] ?? ''))) {
                continue;
            }

            return $this->findArticleTranslationForMember($member, $articleTranslations);
        }

        return $this->findArticleTranslationForMember([
            'afs_artikel_id' => $context['article_id'] ?? '',
            'article_number' => $context['article_number'] ?? '',
        ], $articleTranslations);
    }

    private function findArticleTranslationForMember(array $member, array $articleTranslations): ?array
    {
        $articleId = trim((string) ($member['afs_artikel_id'] ?? ''));
        if ($articleId !== '' && isset($articleTranslations['by_id'][$articleId])) {
            return $articleTranslations['by_id'][$articleId];
        }

        $articleNumber = trim((string) ($member['article_number'] ?? ''));
        if ($articleNumber !== '' && isset($articleTranslations['by_number'][$articleNumber])) {
            return $articleTranslations['by_number'][$articleNumber];
        }

        return null;
    }

    private function resolveMetaValue(string $ownValue, string $masterValue, string $template, array $context): string
    {
        if ($ownValue !== '') {
            return $ownValue;
        }

        if ($masterValue !== '') {
            return $masterValue;
        }

        return $this->renderTemplate($template, $context);
    }

    private function renderTemplate(string $template, array $context): string
    {
        $replacements = [
            '{{article_name}}' => (string) ($context['article_name'] ?? ''),
            '{{article_number}}' => (string) ($context['article_number'] ?? ''),
            '{{master_article_number}}' => (string) ($context['master_article_number'] ?? ''),
            '{{afs_article_id}}' => (string) ($context['afs_article_id'] ?? ''),
        ];

        return strtr($template, $replacements);
    }

    private function decodeRtfToPlainText(?string $rtf): string
    {
        $rtf = trim(str_replace("\0", '', (string) $rtf));
        if ($rtf === '') {
            return '';
        }

        $text = preg_replace_callback(
            "/\\\\'([0-9a-fA-F]{2})/",
            static fn (array $matches): string => mb_convert_encoding(chr((int) hexdec($matches[1])), 'UTF-8', 'Windows-1252'),
            $rtf
        );
        $text = preg_replace_callback(
            '/\\\\u(-?\d+)\??/',
            static function (array $matches): string {
                $codepoint = (int) $matches[1];
                if ($codepoint < 0) {
                    $codepoint += 65536;
                }

                return mb_convert_encoding('&#' . $codepoint . ';', 'UTF-8', 'HTML-ENTITIES');
            },
            (string) $text
        );
        $text = preg_replace('/\\\\par[d]? ?/i', "\n", (string) $text);
        $text = preg_replace('/\\\\line ?/i', "\n", (string) $text);
        $text = preg_replace('/\\\\tab ?/i', "\t", (string) $text);
        $text = preg_replace('/\\\\[a-z]+\d* ?/i', '', (string) $text);
        $text = preg_replace('/[{}]/', '', (string) $text);
        $text = preg_replace('/^[[:punct:]\s]+$/mu', '', (string) $text);
        $text = preg_replace("/[ \t]+\n/", "\n", (string) $text);
        $text = preg_replace("/\n{3,}/", "\n\n", (string) $text);
        $lines = array_values(array_filter(
            array_map(static fn (string $line): string => trim($line), preg_split("/\r\n|\r|\n/", (string) $text) ?: []),
            static fn (string $line): bool => $line !== ''
                && !preg_match('/^[A-Za-z0-9_-]+;$/', $line)
                && !preg_match('/^[[:punct:]\s]+$/u', $line)
        ));

        return trim(preg_replace('/\s{2,}/u', ' ', implode(' ', $lines)) ?? '');
    }

    private function isTruthyValue(mixed $value): bool
    {
        return in_array((string) $value, ['1', 'true', 'yes'], true);
    }
}
