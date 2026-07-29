<?php

declare(strict_types=1);

class SingleArticleTranslationService
{
    private const DEFAULT_PROMPT_TEMPLATE = <<<'TEXT'
Du bist ein professioneller Werbetexter für einen technischen Onlineshop.

Ziel:
Erstelle aus den übergebenen Artikeldaten:
1. einen verkaufsstarken Werbetext für den Artikel
2. einen kurzen Einleitungstext für den Onlineshop
3. übersetzte Meta-Titel und Meta-Description-Texte
4. strukturierte technische Daten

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
- die Beschreibung bezieht sich auf genau diesen Einzelartikel
- Meta Title und Meta Description werden in alle Sprachen natürlich übersetzt
- die Texte müssen HTML-fähig ausgegeben werden
- gib daher Textfelder als HTML-Strings aus
- verwende einfache, saubere HTML-Tags wie <p>, <strong>, <ul>, <li>
- keine kompletten HTML-Dokumente, nur HTML-Inhalte für die Felder
- technische Daten selbst sollen strukturiert bleiben und nicht als Fließtext formuliert werden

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
TEXT;
    private const DEFAULT_META_TITLE_TEMPLATE = '{{article_name}}';
    private const DEFAULT_META_DESCRIPTION_TEMPLATE = '{{article_name}} &Iota; hohe Qualität ✅; schnelle Lieferung ✅; langlebig ✅; &#10148; Jetzt bei Welafix kaufen!';
    private const SUPPORTED_LANGUAGES = ['de', 'nl', 'fr', 'en'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly AppSettingsRepository $settingsRepository,
        private readonly ArticleTranslationRepository $articleRepository,
        private readonly MissingTranslationRepository $missingRepository
    ) {
    }

    public function getSettings(): array
    {
        return $this->settingsRepository->getMany([
            'single_article_translation_prompt' => self::DEFAULT_PROMPT_TEMPLATE,
            'single_article_meta_title_template' => self::DEFAULT_META_TITLE_TEMPLATE,
            'single_article_meta_description_template' => self::DEFAULT_META_DESCRIPTION_TEMPLATE,
        ]);
    }

    public function saveSettings(array $settings): void
    {
        $this->settingsRepository->saveMany([
            'single_article_translation_prompt' => trim((string) ($settings['single_article_translation_prompt'] ?? self::DEFAULT_PROMPT_TEMPLATE)),
            'single_article_meta_title_template' => trim((string) ($settings['single_article_meta_title_template'] ?? self::DEFAULT_META_TITLE_TEMPLATE)),
            'single_article_meta_description_template' => trim((string) ($settings['single_article_meta_description_template'] ?? self::DEFAULT_META_DESCRIPTION_TEMPLATE)),
        ]);
    }

    public function buildExportForArticle(string $articleId): ?array
    {
        $context = $this->resolveArticleContext($articleId);
        if ($context === null || !$this->isSingleArticleContext($context)) {
            return null;
        }

        $translation = $this->loadGermanArticleTranslation($context);
        $settings = $this->getSettings();
        $rawDescription = $this->loadRawDescription($context['article_id']);
        $contextValues = [
            'article_name' => trim((string) ($translation['article_name'] ?? $context['article_name'] ?? '')),
            'article_number' => trim((string) ($context['article_number'] ?? '')),
            'master_article_number' => trim((string) ($context['master_article_number'] ?? '')),
            'afs_article_id' => trim((string) ($context['article_id'] ?? '')),
        ];

        $payload = [
            'anweisungen' => (string) ($settings['single_article_translation_prompt'] ?? self::DEFAULT_PROMPT_TEMPLATE),
            'artikel' => [
                'artikelnummer' => $contextValues['article_number'],
                'artikelname' => $contextValues['article_name'],
                'kurzbeschreibung' => $this->decodeRtfToPlainText($rawDescription),
                'afs_artikel_id' => $contextValues['afs_article_id'] === '' ? null : (int) $contextValues['afs_article_id'],
                'meta_title' => $this->resolveMetaValue(
                    trim((string) ($translation['meta_title'] ?? '')),
                    (string) ($settings['single_article_meta_title_template'] ?? self::DEFAULT_META_TITLE_TEMPLATE),
                    $contextValues
                ),
                'meta_description' => $this->resolveMetaValue(
                    trim((string) ($translation['meta_description'] ?? '')),
                    (string) ($settings['single_article_meta_description_template'] ?? self::DEFAULT_META_DESCRIPTION_TEMPLATE),
                    $contextValues
                ),
            ],
        ];

        return [
            'article_number' => $contextValues['article_number'],
            'payload' => $payload,
            'json' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'settings' => $settings,
        ];
    }

    public function importForArticle(string $articleId, string $payload): array
    {
        $payload = $this->extractJsonPayload($payload);
        if ($payload === '') {
            throw new RuntimeException('Bitte ein JSON für den Einzelartikel-Import einfügen oder hochladen.');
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
        if ($context === null || !$this->isSingleArticleContext($context)) {
            throw new RuntimeException('Der Einzelartikel-Import ist nur für nicht zugeordnete Einzelartikel verfügbar.');
        }

        $existingTranslations = $this->articleRepository->findAllByArticleId($context['article_id']);
        $importedRows = 0;

        foreach (self::SUPPORTED_LANGUAGES as $language) {
            $hasTechnicalDataInput = is_array($decoded['daten'] ?? null)
                && array_key_exists($language, $decoded['daten']);
            $importData = [
                'article_name' => $this->readLocalizedString($decoded['artikelname'] ?? null, $language),
                'intro_text' => $this->readLocalizedString($decoded['einleitungstext'] ?? null, $language),
                'description' => $this->readLocalizedString($decoded['werbetext'] ?? null, $language),
                'meta_title' => $this->readLocalizedString($decoded['meta_title'] ?? null, $language),
                'meta_description' => $this->readLocalizedString($decoded['meta_description'] ?? null, $language),
                'technical_data_html' => $hasTechnicalDataInput
                    ? ($this->buildTechnicalDataHtml($decoded['daten'][$language] ?? null) ?? '')
                    : null,
            ];

            if (!$this->hasImportableContent($importData)) {
                continue;
            }

            foreach (['intro_text', 'description', 'technical_data_html'] as $htmlField) {
                if ($htmlField === 'technical_data_html' && $importData[$htmlField] === '') {
                    continue;
                }
                $importData[$htmlField] = $this->formatImportedHtml($importData[$htmlField] ?? null);
            }

            $existing = $existingTranslations[$language] ?? null;
            $merged = array_merge([
                'article_id' => $context['article_id'],
                'article_number' => $context['article_number'],
                'master_article_number' => $existing['master_article_number'] ?? ($context['master_article_number'] !== '' ? $context['master_article_number'] : $context['article_number']),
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
                'is_master' => 0,
                'source_directory' => $existing['source_directory'] ?? 'chatgpt_import',
            ], $this->filterImportPayload($importData));

            $this->articleRepository->save($merged);
            if ($this->missingRepository->findMissingArticle($context['article_id'], $language) !== null) {
                $this->missingRepository->updateArticleStatus($context['article_id'], $language, 'done');
            }

            $importedRows++;
        }

        if ($importedRows === 0) {
            throw new RuntimeException('Im JSON wurden keine importierbaren Einzelartikel-Inhalte gefunden.');
        }

        return [
            'rows' => $importedRows,
            'articles' => 1,
        ];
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
            'article_name' => trim((string) ($translation['article_name'] ?? $stage['name_default'] ?? '')),
            'is_master' => $this->isTruthyValue($translation['is_master'] ?? null) || $this->isTruthyValue($stage['is_master'] ?? null),
            'is_slave' => $this->isTruthyValue($stage['is_slave'] ?? null),
        ];
    }

    private function isSingleArticleContext(array $context): bool
    {
        if ($this->isTruthyValue($context['is_master'] ?? null) || $this->isTruthyValue($context['is_slave'] ?? null)) {
            return false;
        }

        $masterArticleNumber = trim((string) ($context['master_article_number'] ?? ''));
        $articleNumber = trim((string) ($context['article_number'] ?? ''));

        return $masterArticleNumber === '' || $masterArticleNumber === $articleNumber;
    }

    private function loadGermanArticleTranslation(array $context): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT article_name, meta_title, meta_description
             FROM article_translations
             WHERE artikel_id = :article_id
               AND language = 'de'
             LIMIT 1"
        );
        $statement->execute(['article_id' => $context['article_id']]);

        return $statement->fetch() ?: null;
    }

    private function loadRawDescription(string $articleId): ?string
    {
        if ($articleId === '') {
            return null;
        }

        $statement = $this->pdo->prepare(
            "SELECT description
             FROM stage_sync.raw_afs_articles
             WHERE afs_artikel_id = :article_id
             LIMIT 1"
        );

        try {
            $statement->execute(['article_id' => $articleId]);
        } catch (Throwable) {
            return null;
        }

        $value = $statement->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    private function readLocalizedString(mixed $values, string $language): ?string
    {
        if (!is_array($values)) {
            return null;
        }

        $value = trim((string) ($values[$language] ?? ''));

        return $value === '' ? null : $value;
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

    private function resolveMetaValue(string $ownValue, string $template, array $context): string
    {
        if ($ownValue !== '') {
            return $ownValue;
        }

        return $this->renderTemplate($template, $context);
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
