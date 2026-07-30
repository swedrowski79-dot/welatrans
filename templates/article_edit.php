<?php
$fieldDefaults = [
    'article_name' => '',
    'intro_text' => '',
    'description' => '',
    'technical_data_html' => '',
    'meta_title' => '',
    'meta_description' => '',
];
$item = array_merge([
    'article_id' => '',
    'article_number' => '',
    'article_name' => '',
    'is_master' => false,
], is_array($item ?? null) ? $item : []);
$masterSlaveExport = $masterSlaveExport ?? null;
$singleArticleExport = $singleArticleExport ?? null;
$articleIsMaster = false;
foreach (($translationsByLanguage ?? []) as $translationRow) {
    if (!empty($translationRow['is_master'])) {
        $articleIsMaster = true;
        break;
    }
}
if (!$articleIsMaster && !empty($item['is_master'])) {
    $articleIsMaster = true;
}
$aiMode = null;
if ($articleIsMaster && $masterSlaveExport !== null) {
    $aiMode = 'master';
} elseif ($singleArticleExport !== null) {
    $aiMode = 'single';
} elseif ($masterSlaveExport !== null) {
    $aiMode = 'master';
}
$aiExport = $aiMode === 'single' ? $singleArticleExport : $masterSlaveExport;
$aiConfig = match ($aiMode) {
    'master' => [
        'card_title' => 'KI-Export Master/Slave',
        'card_text' => 'Exportiert den Masterartikel zusammen mit seinen Varianten für die externe Textbearbeitung.',
        'preview_title' => 'Master/Slave JSON ansehen',
        'import_title' => 'Master/Slave JSON importieren',
        'import_text' => 'Importiert Mastertexte auf den Masterartikel und Variantendaten auf die passenden Slaves.',
        'download_url' => url('article-master-slave-export-download', ['article_id' => $item['article_id']]),
        'download_label' => 'JSON herunterladen',
        'preview_label' => 'JSON ansehen',
        'import_label' => 'JSON importieren',
        'submit_action' => 'import_master_slave_json',
        'submit_label' => 'Import starten',
        'status_hint' => 'Prompt, Meta Title und Meta Description pflegst du unter Settings → Artikel Translation Master/Slave.',
    ],
    'single' => [
        'card_title' => 'KI-Export Einzelartikel',
        'card_text' => 'Exportiert diesen eigenständigen Artikel ohne Master/Slave-Zuordnung für die externe Textbearbeitung.',
        'preview_title' => 'Einzelartikel JSON ansehen',
        'import_title' => 'Einzelartikel JSON importieren',
        'import_text' => 'Importiert die erzeugten Texte direkt auf diesen Einzelartikel.',
        'download_url' => url('article-single-export-download', ['article_id' => $item['article_id']]),
        'download_label' => 'JSON herunterladen',
        'preview_label' => 'JSON ansehen',
        'import_label' => 'JSON importieren',
        'submit_action' => 'import_single_article_json',
        'submit_label' => 'Import starten',
        'status_hint' => 'Prompt, Meta Title und Meta Description pflegst du unter Settings → Artikel Translation nicht Master/Slave.',
    ],
    default => null,
};
?>

<div class="page-hero mb-4">
    <div>
        <h1 class="h3 mb-1">Artikel bearbeiten</h1>
        <p class="text-muted mb-0">Übersichtliche Pflege aller Sprachversionen inklusive KI-Export und KI-Import.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(url('missing-articles', ['language' => $activeLanguage])) ?>">Zurück zur Artikelliste</a>
</div>

<form id="article-edit-form" method="post" enctype="multipart/form-data">
    <input type="hidden" name="original_article_id" value="<?= e($item['article_id']) ?>">
    <input type="hidden" name="return_language" value="<?= e($activeLanguage) ?>">

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <strong>Artikeldaten</strong>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="target_article_id">Artikel-ID</label>
                        <input class="form-control" id="target_article_id" name="target_article_id" value="<?= e($item['article_id']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="article_number">Artikelnummer</label>
                        <input class="form-control" id="article_number" name="article_number" value="<?= e($item['article_number']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="article_name">Artikelname</label>
                        <input class="form-control" id="article_name" name="article_name" value="<?= e($item['article_name']) ?>" readonly>
                        <div class="form-text">Der deutsche Artikelname wird aus <code>stage_products.name_default</code> übernommen.</div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="copy_target_id">In neue ID kopieren</label>
                        <input class="form-control" id="copy_target_id" name="copy_target_id" placeholder="Neue Artikel-ID">
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white">
                    <strong>Sprachstatus</strong>
                </div>
                <div class="card-body">
                    <?php foreach ($supportedLanguages as $languageCode): ?>
                        <?php $statusRow = $missingItemsByLanguage[$languageCode] ?? null; ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="fw-semibold text-uppercase"><?= e($languageCode) ?></span>
                            <span class="badge text-bg-<?= e(status_badge_class($statusRow['status'] ?? 'missing')) ?>">
                                <?= e($statusRow['status'] ?? 'kein Tracking') ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($aiExport !== null && $aiConfig !== null): ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white">
                        <strong><?= e($aiConfig['card_title']) ?></strong>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-3"><?= e($aiConfig['card_text']) ?></p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#articleAiExportModal">
                                <?= e($aiConfig['preview_label']) ?>
                            </button>
                            <a class="btn btn-outline-secondary" href="<?= e($aiConfig['download_url']) ?>">
                                <?= e($aiConfig['download_label']) ?>
                            </a>
                            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#articleAiImportModal">
                                <?= e($aiConfig['import_label']) ?>
                            </button>
                        </div>
                        <div class="form-text mt-3"><?= e($aiConfig['status_hint']) ?></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="col-xl-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <ul class="nav nav-pills card-header-pills gap-2">
                        <?php foreach ($supportedLanguages as $index => $languageCode): ?>
                            <li class="nav-item">
                                <button class="nav-link <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'active' : '' ?>" type="button" data-bs-toggle="pill" data-bs-target="#article-language-<?= e($languageCode) ?>">
                                    <?= strtoupper(e($languageCode)) ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content">
                        <?php foreach ($supportedLanguages as $index => $languageCode): ?>
                            <?php $values = array_merge($fieldDefaults, $translationsByLanguage[$languageCode] ?? []); ?>
                            <?php $isGermanArticleName = $languageCode === 'de'; ?>
                            <div class="tab-pane fade <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'show active' : '' ?>" id="article-language-<?= e($languageCode) ?>">
                                <div class="mb-3">
                                    <label class="form-label" for="article_name_<?= e($languageCode) ?>">Artikelname</label>
                                    <input class="form-control" id="article_name_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][article_name]" value="<?= e($values['article_name']) ?>" <?= $isGermanArticleName ? 'readonly' : '' ?>>
                                    <?php if ($isGermanArticleName): ?>
                                        <div class="form-text">Verbindlicher deutscher Name aus <code>stage_products.name_default</code>.</div>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label d-flex align-items-center justify-content-between" for="description_<?= e($languageCode) ?>">
                                        <span>Beschreibung</span>
                                        <span class="badge text-bg-light border">HTML</span>
                                    </label>
                                    <textarea class="form-control font-monospace" id="description_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][description]" rows="9"><?= e($values['description']) ?></textarea>
                                    <div class="article-html-preview mt-3">
                                        <div class="article-html-preview__header">
                                            <span class="article-html-preview__title">Quick Preview</span>
                                            <span class="badge text-bg-light border"><?= e(strtoupper($languageCode)) ?></span>
                                        </div>
                                        <div class="article-html-preview__body" data-preview-source="description_<?= e($languageCode) ?>"></div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label d-flex align-items-center justify-content-between" for="intro_text_<?= e($languageCode) ?>">
                                        <span>Einleitungstext</span>
                                        <span class="badge text-bg-light border">HTML</span>
                                    </label>
                                    <textarea class="form-control font-monospace" id="intro_text_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][intro_text]" rows="6"><?= e($values['intro_text']) ?></textarea>
                                    <div class="article-html-preview mt-3">
                                        <div class="article-html-preview__header">
                                            <span class="article-html-preview__title">Quick Preview</span>
                                            <span class="badge text-bg-light border"><?= e(strtoupper($languageCode)) ?></span>
                                        </div>
                                        <div class="article-html-preview__body" data-preview-source="intro_text_<?= e($languageCode) ?>"></div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label d-flex align-items-center justify-content-between" for="technical_data_html_<?= e($languageCode) ?>">
                                        <span>Technische Daten</span>
                                        <span class="badge text-bg-light border">HTML</span>
                                    </label>
                                    <textarea class="form-control font-monospace" id="technical_data_html_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][technical_data_html]" rows="9"><?= e($values['technical_data_html']) ?></textarea>
                                    <div class="article-html-preview mt-3">
                                        <div class="article-html-preview__header">
                                            <span class="article-html-preview__title">Quick Preview</span>
                                            <span class="badge text-bg-light border"><?= e(strtoupper($languageCode)) ?></span>
                                        </div>
                                        <div class="article-html-preview__body" data-preview-source="technical_data_html_<?= e($languageCode) ?>"></div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="meta_title_<?= e($languageCode) ?>">Meta Title</label>
                                    <input class="form-control" id="meta_title_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][meta_title]" value="<?= e($values['meta_title']) ?>">
                                </div>
                                <div class="mb-0">
                                    <label class="form-label" for="meta_description_<?= e($languageCode) ?>">Meta Description</label>
                                    <textarea class="form-control" id="meta_description_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][meta_description]" rows="4"><?= e($values['meta_description']) ?></textarea>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body d-flex flex-wrap gap-2">
                    <button type="submit" name="action" value="save" class="btn btn-primary">Speichern</button>
                    <button type="submit" name="action" value="save_next" class="btn btn-success">Speichern und nächsten öffnen</button>
                    <button type="submit" name="action" value="copy_to_new_id" class="btn btn-outline-primary">In neue ID kopieren</button>
                    <button type="submit" name="action" value="mark_in_progress" class="btn btn-warning">Als in Bearbeitung markieren</button>
                    <button type="submit" name="action" value="mark_done" class="btn btn-outline-success">Als erledigt markieren</button>
                    <button type="submit" name="action" value="delete" class="btn btn-outline-danger" onclick="return confirm('Artikel wirklich löschen?');">Löschen</button>
                    <a class="btn btn-outline-secondary ms-lg-auto" href="<?= e(url('missing-articles', ['language' => $activeLanguage])) ?>">Zurück zur Liste</a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const previewEmptyState = <?= json_encode('Keine HTML-Vorschau vorhanden.') ?>;
        const previewTargets = document.querySelectorAll('[data-preview-source]');

        previewTargets.forEach(function (preview) {
            const sourceId = preview.getAttribute('data-preview-source');
            const source = sourceId ? document.getElementById(sourceId) : null;
            if (!source) {
                return;
            }

            const renderPreview = function () {
                const value = source.value.trim();
                preview.innerHTML = value === ''
                    ? '<p class="article-html-preview__empty">' + previewEmptyState + '</p>'
                    : value;
            };

            source.addEventListener('input', renderPreview);
            renderPreview();
        });
    });
</script>

<?php if ($aiExport !== null && $aiConfig !== null): ?>
    <div class="modal fade" id="articleAiExportModal" tabindex="-1" aria-labelledby="articleAiExportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="articleAiExportModalLabel"><?= e($aiConfig['preview_title']) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body">
                    <textarea class="form-control font-monospace" rows="22" readonly><?= e((string) ($aiExport['json'] ?? '')) ?></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Schließen</button>
                    <a class="btn btn-primary" href="<?= e($aiConfig['download_url']) ?>"><?= e($aiConfig['download_label']) ?></a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="articleAiImportModal" tabindex="-1" aria-labelledby="articleAiImportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="articleAiImportModalLabel"><?= e($aiConfig['import_title']) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted"><?= e($aiConfig['import_text']) ?></p>
                    <div class="mb-3">
                        <label class="form-label" for="article_ai_import_json">JSON-Antwort</label>
                        <textarea class="form-control font-monospace" id="article_ai_import_json" name="import_json" form="article-edit-form" rows="18"></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="article_ai_import_file">Oder Datei hochladen</label>
                        <input class="form-control" id="article_ai_import_file" name="import_file" form="article-edit-form" type="file" accept=".json,.txt,.md">
                        <div id="articleAiImportFileStatus" class="form-text">Keine Datei ausgewählt.</div>
                    </div>
                    <div id="articleAiImportStatus" class="alert alert-secondary mt-3 mb-0" role="status">Bereit für den Import.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                    <button type="submit" name="action" value="<?= e($aiConfig['submit_action']) ?>" form="article-edit-form" class="btn btn-success" id="articleAiImportSubmit">
                        <span class="spinner-border spinner-border-sm d-none me-2" id="articleAiImportSpinner" aria-hidden="true"></span>
                        <span id="articleAiImportSubmitLabel"><?= e($aiConfig['submit_label']) ?></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const importModalElement = document.getElementById('articleAiImportModal');
            const form = document.getElementById('article-edit-form');
            const fileInput = document.getElementById('article_ai_import_file');
            const jsonInput = document.getElementById('article_ai_import_json');
            const fileStatus = document.getElementById('articleAiImportFileStatus');
            const statusBox = document.getElementById('articleAiImportStatus');
            const submitButton = document.getElementById('articleAiImportSubmit');
            const submitLabel = document.getElementById('articleAiImportSubmitLabel');
            const spinner = document.getElementById('articleAiImportSpinner');
            const importAction = <?= json_encode((string) $aiConfig['submit_action']) ?>;

            if (!importModalElement || !form || !fileInput || !jsonInput || !fileStatus || !statusBox || !submitButton || !submitLabel || !spinner) {
                return;
            }

            const updateFileStatus = function () {
                fileStatus.textContent = fileInput.files.length > 0
                    ? 'Ausgewählte Datei: ' + fileInput.files[0].name
                    : 'Keine Datei ausgewählt.';
            };

            fileInput.addEventListener('change', updateFileStatus);
            updateFileStatus();

            form.addEventListener('submit', function (event) {
                const submitter = event.submitter;
                if (!submitter || submitter.value !== importAction) {
                    return;
                }

                event.preventDefault();

                if (jsonInput.value.trim() === '' && fileInput.files.length === 0) {
                    statusBox.className = 'alert alert-danger mt-3 mb-0';
                    statusBox.textContent = 'Bitte JSON einfügen oder eine Datei auswählen.';
                    return;
                }

                statusBox.className = 'alert alert-info mt-3 mb-0';
                statusBox.textContent = fileInput.files.length > 0
                    ? 'Import läuft. Datei wird hochgeladen und verarbeitet ...'
                    : 'Import läuft. JSON wird verarbeitet ...';
                spinner.classList.remove('d-none');
                submitButton.disabled = true;
                submitLabel.textContent = 'Import läuft ...';

                const formData = new FormData();
                formData.append('original_article_id', form.querySelector('[name="original_article_id"]').value);
                formData.append('return_language', form.querySelector('[name="return_language"]').value);
                formData.append('action', importAction);
                formData.append('import_json', jsonInput.value);
                if (fileInput.files.length > 0) {
                    formData.append('import_file', fileInput.files[0]);
                }

                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                })
                    .then(async function (response) {
                        const data = await response.json();
                        if (!response.ok || !data.ok) {
                            throw new Error(data.message || 'Der Import konnte nicht abgeschlossen werden.');
                        }

                        statusBox.className = 'alert alert-success mt-3 mb-0';
                        statusBox.textContent = data.message + ' Seite wird neu geladen ...';
                        submitLabel.textContent = 'Import erfolgreich';
                        setTimeout(function () {
                            window.location.reload();
                        }, 1400);
                    })
                    .catch(function (error) {
                        statusBox.className = 'alert alert-danger mt-3 mb-0';
                        statusBox.textContent = error.message;
                        submitButton.disabled = false;
                        submitLabel.textContent = <?= json_encode((string) $aiConfig['submit_label']) ?>;
                        spinner.classList.add('d-none');
                    });
            });

            <?php if (request_query('open_import') === '1'): ?>
            const modal = new bootstrap.Modal(importModalElement);
            modal.show();
            statusBox.className = 'alert alert-danger mt-3 mb-0';
            statusBox.textContent = 'Der letzte Import wurde nicht abgeschlossen. Bitte Meldung oben prüfen und erneut versuchen.';
            <?php endif; ?>
        });
    </script>
<?php endif; ?>
