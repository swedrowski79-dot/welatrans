<?php
$fieldDefaults = [
    'attribute_name' => '',
];
$statusMap = [];
foreach ($supportedLanguages as $languageCode) {
    $statusMap[$languageCode] = trim((string) (($translationsByLanguage[$languageCode]['attribute_name'] ?? ''))) !== ''
        ? 'completed'
        : 'missing';
}
?>
<div class="d-flex justify-content-between align-items-start mb-4 gap-3">
    <div>
        <h1 class="h3 mb-1">Attribut bearbeiten</h1>
        <p class="text-muted mb-0">Bearbeitet wird direkt ein Eintrag aus `attribute_translations` ohne Artikelbezug.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(url('missing-attributes', ['overall_status' => request_query('overall_status')])) ?>">Zurück zur Attributliste</a>
</div>

<form method="post">
    <input type="hidden" name="attribute_id" value="<?= e($item['id']) ?>">
    <input type="hidden" name="return_language" value="<?= e($activeLanguage) ?>">
    <input type="hidden" name="source_directory" value="<?= e($item['source_directory'] ?? '') ?>">

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <strong>Attributdaten</strong>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label" for="source_text">Deutscher Attributname</label>
                        <input class="form-control" id="source_text" name="source_text" value="<?= e($item['source_text']) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">ID</label>
                        <input class="form-control" value="<?= e($item['id']) ?>" readonly>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Normalized Key</label>
                        <input class="form-control" value="<?= e($item['normalized_key']) ?>" readonly>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-4">
                <div class="card-header bg-white">
                    <strong>Sprachstatus</strong>
                </div>
                <div class="card-body">
                    <?php foreach ($supportedLanguages as $languageCode): ?>
                        <?php $status = $statusMap[$languageCode] ?? 'missing'; ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                            <span class="fw-semibold text-uppercase"><?= e($languageCode) ?></span>
                            <span class="badge text-bg-<?= e(status_badge_class($status)) ?>">
                                <?= e($status) ?>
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
                                <div class="mb-0">
                                    <label class="form-label" for="attribute_name_<?= e($languageCode) ?>">Attributname</label>
                                    <input class="form-control" id="attribute_name_<?= e($languageCode) ?>" name="translations[<?= e($languageCode) ?>][attribute_name]" value="<?= e($values['attribute_name']) ?>" <?= $languageCode === 'de' ? 'readonly' : '' ?>>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button type="submit" name="action" value="save" class="btn btn-primary">Speichern</button>
                <button type="submit" name="action" value="save_next" class="btn btn-success">Speichern und nächstes öffnen</button>
                <button type="submit" name="action" value="delete" class="btn btn-outline-danger" onclick="return confirm('Attribut wirklich löschen?');">Löschen</button>
                <a class="btn btn-outline-secondary" href="<?= e(url('missing-attributes')) ?>">Zurück zur Liste</a>
            </div>
        </div>
    </div>
</form>
