<?php
$fieldDefaults = [
    'translated_name' => '',
    'description' => '',
    'meta_title' => '',
    'meta_description' => '',
];
?>
<div class="d-flex justify-content-between align-items-start mb-4 gap-3">
    <div>
        <h1 class="h3 mb-1">Warengruppe bearbeiten</h1>
        <p class="text-muted mb-0">Eine Warengruppe mit allen Sprachversionen, ID-Änderung und Kopierfunktion.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(url('missing-categories', ['language' => $activeLanguage])) ?>">Zurück zur Warengruppenliste</a>
</div>

<form method="post">
    <input type="hidden" name="original_category_id" value="<?= e($item['category_id']) ?>">
    <input type="hidden" name="return_language" value="<?= e($activeLanguage) ?>">

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <strong>Warengruppendaten</strong>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="target_category_id">Warengruppen-ID</label>
                        <input class="form-control" id="target_category_id" name="target_category_id" value="<?= e($item['category_id']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="category_name">Warengruppenname</label>
                        <input class="form-control" id="category_name" name="category_name" value="<?= e($item['category_name']) ?>">
                    </div>
                    <div class="mb-0">
                        <label class="form-label" for="copy_target_id">In neue ID kopieren</label>
                        <input class="form-control" id="copy_target_id" name="copy_target_id" placeholder="Neue Warengruppen-ID">
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-4">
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
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <ul class="nav nav-pills card-header-pills">
                        <?php foreach ($supportedLanguages as $index => $languageCode): ?>
                            <li class="nav-item">
                                <button class="nav-link <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'active' : '' ?>" type="button" data-bs-toggle="pill" data-bs-target="#category-language-<?= e($languageCode) ?>">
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
                            <div class="tab-pane fade <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'show active' : '' ?>" id="category-language-<?= e($languageCode) ?>">
                                <div class="mb-3">
                                    <label class="form-label" for="translated_name_<?= e($languageCode) ?>">Übersetzter Name</label>
                                    <input class="form-control" id="translated_name_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][translated_name]" value="<?= e($values['translated_name']) ?>">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="description_<?= e($languageCode) ?>">Beschreibung</label>
                                    <textarea class="form-control font-monospace" id="description_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][description]" rows="9"><?= e($values['description']) ?></textarea>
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

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button type="submit" name="action" value="save" class="btn btn-primary">Speichern</button>
                <button type="submit" name="action" value="save_next" class="btn btn-success">Speichern und nächsten öffnen</button>
                <button type="submit" name="action" value="copy_to_new_id" class="btn btn-outline-primary">In neue ID kopieren</button>
                <button type="submit" name="action" value="mark_in_progress" class="btn btn-warning">Als in Bearbeitung markieren</button>
                <button type="submit" name="action" value="mark_done" class="btn btn-outline-success">Als erledigt markieren</button>
                <button type="submit" name="action" value="delete" class="btn btn-outline-danger" onclick="return confirm('Warengruppe wirklich löschen?');">Löschen</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('missing-categories', ['language' => $activeLanguage])) ?>">Zurück zur Liste</a>
            </div>
        </div>
    </div>
</form>
