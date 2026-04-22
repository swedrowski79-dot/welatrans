<?php
$fieldDefaults = [
    'attribute_name' => '',
    'attribute_value' => '',
];
?>
<div class="d-flex justify-content-between align-items-start mb-4 gap-3">
    <div>
        <h1 class="h3 mb-1">Attribut bearbeiten</h1>
        <p class="text-muted mb-0">Ein Attribut je Artikel und Sortierung mit allen Sprachversionen.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(url('missing-attributes', ['language' => $activeLanguage])) ?>">Zurück zur Attributliste</a>
</div>

<form method="post">
    <input type="hidden" name="article_id" value="<?= e($item['article_id']) ?>">
    <input type="hidden" name="sort_order" value="<?= e($item['sort_order']) ?>">
    <input type="hidden" name="return_language" value="<?= e($activeLanguage) ?>">
    <input type="hidden" name="article_number" value="<?= e($item['article_number']) ?>">
    <input type="hidden" name="source_directory" value="<?= e($item['source_directory'] ?? '') ?>">

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <strong>Attributdaten</strong>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">AFS-ID</label>
                        <input class="form-control" value="<?= e($item['article_id']) ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Artikelnummer</label>
                        <input class="form-control" value="<?= e($item['article_number']) ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Sortierung</label>
                        <input class="form-control" value="<?= e($item['sort_order']) ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Deutscher Attributname</label>
                        <input class="form-control" value="<?= e($item['attribute_name']) ?>" readonly>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Deutscher Attributwert</label>
                        <input class="form-control" value="<?= e($item['attribute_value']) ?>" readonly>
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
                        <?php $status = $statusRow['status'] ?? (($translationsByLanguage[$languageCode] ?? null) !== null ? 'completed' : 'missing'); ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="fw-semibold text-uppercase"><?= e($languageCode) ?></span>
                            <span class="badge text-bg-<?= e(status_badge_class($status)) ?>">
                                <?= e($statusRow['status'] ?? (($translationsByLanguage[$languageCode] ?? null) !== null ? 'completed' : 'kein Eintrag')) ?>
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
                                <button class="nav-link <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'active' : '' ?>" type="button" data-bs-toggle="pill" data-bs-target="#attribute-language-<?= e($languageCode) ?>">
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
                            <div class="tab-pane fade <?= $activeLanguage === $languageCode || ($activeLanguage === '' && $index === 0) ? 'show active' : '' ?>" id="attribute-language-<?= e($languageCode) ?>">
                                <div class="mb-3">
                                    <label class="form-label" for="attribute_name_<?= e($languageCode) ?>">Attributname</label>
                                    <input class="form-control" id="attribute_name_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][attribute_name]" value="<?= e($values['attribute_name']) ?>">
                                </div>
                                <div class="mb-0">
                                    <label class="form-label" for="attribute_value_<?= e($languageCode) ?>">Attributwert</label>
                                    <input class="form-control" id="attribute_value_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][attribute_value]" value="<?= e($values['attribute_value']) ?>">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button type="submit" name="action" value="save" class="btn btn-primary">Speichern</button>
                <button type="submit" name="action" value="save_next" class="btn btn-success">Speichern und nächstes öffnen</button>
                <button type="submit" name="action" value="mark_in_progress" class="btn btn-warning">Als in Bearbeitung markieren</button>
                <button type="submit" name="action" value="mark_done" class="btn btn-outline-success">Als erledigt markieren</button>
                <button type="submit" name="action" value="mark_ignored" class="btn btn-outline-secondary">Als ignoriert markieren</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('missing-attributes', ['language' => $activeLanguage])) ?>">Zurück zur Liste</a>
            </div>
        </div>
    </div>
</form>
