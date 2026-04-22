<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Attributübersicht</h1>
        <p class="text-muted mb-0">Eine Zeile pro Artikelattribut. Nur Deutsch wird aus AFS vorbefüllt, alle anderen Sprachen bleiben unvollständig bis zur manuellen Pflege.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#attributeNameExportModal">
            Attribute exportieren
        </button>
        <a class="btn btn-outline-dark" href="<?= e(url('attribute-export-file')) ?>">
            Alle als Datei exportieren
        </a>
        <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#attributeNameImportModal">
            Attribute importieren
        </button>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3">
            <input type="hidden" name="page" value="missing-attributes">
            <input type="hidden" name="p" value="1">
            <div class="col-md-2">
                <label for="overall_status" class="form-label">Status</label>
                <select name="overall_status" id="overall_status" class="form-select">
                    <option value="">Alle</option>
                    <option value="completed" <?= $filters['overall_status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="missing" <?= $filters['overall_status'] === 'missing' ? 'selected' : '' ?>>Missing</option>
                    <option value="in_progress" <?= $filters['overall_status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                </select>
            </div>
            <div class="col-md-2">
                <label for="article_id" class="form-label">AFS-ID</label>
                <input type="text" class="form-control" id="article_id" name="article_id" value="<?= e($filters['article_id']) ?>" placeholder="z. B. 53">
            </div>
            <div class="col-md-3">
                <label for="article_number" class="form-label">Artikelnummer</label>
                <input type="text" class="form-control" id="article_number" name="article_number" value="<?= e($filters['article_number']) ?>" placeholder="Artikelnummer">
            </div>
            <div class="col-md-2">
                <label for="attribute_name" class="form-label">Attributname</label>
                <input type="text" class="form-control" id="attribute_name" name="attribute_name" value="<?= e($filters['attribute_name']) ?>" placeholder="z. B. Durchmesser">
            </div>
            <div class="col-md-3">
                <label for="attribute_value" class="form-label">Attributwert</label>
                <input type="text" class="form-control" id="attribute_value" name="attribute_value" value="<?= e($filters['attribute_value']) ?>" placeholder="z. B. 450mm">
            </div>
            <div class="col-md-2">
                <label for="page_size" class="form-label">Pro Seite</label>
                <select name="page_size" id="page_size" class="form-select">
                    <?php foreach (($pagination['allowed_page_sizes'] ?? ['5', '10', '20', '100', 'all']) as $size): ?>
                        <option value="<?= e($size) ?>" <?= (($pagination['page_size'] ?? '20') === $size) ? 'selected' : '' ?>>
                            <?= $size === 'all' ? 'Alle' : e($size) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary w-100">OK</button>
            </div>
        </form>
    </div>
</div>

<?php $attributeNameExport = $attributeNameExport ?? ['count' => 0, 'total_count' => 0, 'batch_size' => 200, 'copy_text' => '']; ?>
<div class="modal fade" id="attributeNameExportModal" tabindex="-1" aria-labelledby="attributeNameExportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="attributeNameExportModalLabel">ChatGPT-Export für Attribute</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">
                    Es werden aktuell <strong><?= e((string) ($attributeNameExport['count'] ?? 0)) ?></strong> von insgesamt
                    <strong><?= e((string) ($attributeNameExport['total_count'] ?? 0)) ?></strong> offenen Attributen exportiert
                    (Batch-Größe: <?= e((string) ($attributeNameExport['batch_size'] ?? 200)) ?>).
                    Kopiere diesen kompletten Block, füge ihn in ChatGPT ein und füge danach den JSON-Codeblock aus der Antwort unten wieder ein.
                </p>
                <p class="text-muted mb-3">
                    Für alle offenen Attribute kannst du stattdessen oben <strong>Alle als Datei exportieren</strong> verwenden.
                    Die Datei enthält bereits die komplette Anweisung für ChatGPT und alle offenen Einträge.
                </p>
                <div class="mb-0">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0" for="attribute-name-chatgpt-copy-text">Block für ChatGPT</label>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-copy-target="attribute-name-chatgpt-copy-text">Kopieren</button>
                    </div>
                    <textarea class="form-control font-monospace" id="attribute-name-chatgpt-copy-text" rows="28" readonly><?= e((string) ($attributeNameExport['copy_text'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="attributeNameImportModal" tabindex="-1" aria-labelledby="attributeNameImportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="attributeNameImportModalLabel">ChatGPT-JSON für Attribute importieren</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="import_attribute_name_translations">
                    <p class="text-muted">
                        Füge hier den JSON-Codeblock von ChatGPT ein. Importiert werden Attributname und Attributwert.
                    </p>
                    <label class="form-label" for="attribute-name-import-json">JSON-Antwort</label>
                    <textarea class="form-control font-monospace" id="attribute-name-import-json" name="import_json" rows="20" placeholder='```json
{"translations":[{"article_id":"53","sort_order":"1","translations":{"en":{"attribute_name":"Diameter","attribute_value":"450 mm"},"fr":{"attribute_name":"Diamètre","attribute_value":"450 mm"},"nl":{"attribute_name":"Diameter","attribute_value":"450 mm"}}}]}
```'></textarea>
                    <div class="form-text mb-3">Optional kannst du statt Einfügen auch direkt eine Antwortdatei von ChatGPT hochladen.</div>
                    <label class="form-label" for="attribute-name-import-file">Antwortdatei</label>
                    <input class="form-control" id="attribute-name-import-file" name="import_file" type="file" accept=".txt,.md,.json">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Abbrechen</button>
                    <button type="submit" class="btn btn-success">Übersetzungen importieren</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function copyFieldValue(field) {
    field.focus();
    field.select();
    field.setSelectionRange(0, field.value.length);

    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(field.value).catch(function () {
            if (!document.execCommand('copy')) {
                throw new Error('copy_failed');
            }
        });
    }

    if (!document.execCommand('copy')) {
        return Promise.reject(new Error('copy_failed'));
    }

    return Promise.resolve();
}

document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-copy-target]');
    if (!button) {
        return;
    }

    var targetId = button.getAttribute('data-copy-target');
    var field = document.getElementById(targetId);
    if (!field) {
        return;
    }

    copyFieldValue(field).then(function () {
        var originalText = button.textContent;
        button.textContent = 'Kopiert';
        window.setTimeout(function () {
            button.textContent = originalText;
        }, 1200);
    });
});
</script>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>AFS-ID</th>
                <th>Artikelnummer</th>
                <th>Sortierung</th>
                <th>Attributname (DE)</th>
                <th>Attributwert (DE)</th>
                <th>Status</th>
                <th>Sprachen</th>
                <th>Detected</th>
                <th>Last Checked</th>
                <th class="text-end">Aktion</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($items === []): ?>
                <tr>
                    <td colspan="10" class="text-center text-muted py-4">Keine Einträge gefunden.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['article_id']) ?></td>
                    <td><?= e($item['article_number']) ?></td>
                    <td><?= e($item['sort_order']) ?></td>
                    <td><?= e($item['attribute_name']) ?></td>
                    <td><?= e($item['attribute_value']) ?></td>
                    <td><span class="badge text-bg-<?= e(status_badge_class($item['overall_status'])) ?>"><?= e($item['overall_status']) ?></span></td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach ($item['languages'] as $language => $status): ?>
                                <span class="badge text-bg-<?= e(status_badge_class($status)) ?>"><?= e(strtoupper($language)) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td><?= e($item['detected_at']) ?></td>
                    <td><?= e($item['last_checked_at']) ?></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('attribute-edit', [
                            'article_id' => $item['article_id'],
                            'sort_order' => $item['sort_order'],
                            'language' => $item['edit_language'],
                        ])) ?>">Bearbeiten</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$currentPage = (int) ($pagination['current_page'] ?? 1);
$totalPages = (int) ($pagination['total_pages'] ?? 1);
$pageStart = max(1, $currentPage - 2);
$pageEnd = min($totalPages, $currentPage + 2);
if ($pageEnd - $pageStart < 4) {
    if ($pageStart === 1) {
        $pageEnd = min($totalPages, $pageStart + 4);
    } elseif ($pageEnd === $totalPages) {
        $pageStart = max(1, $pageEnd - 4);
    }
}
$buildPageUrl = static function (int $pageNumber) use ($filters, $pagination): string {
    return url('missing-attributes', array_merge($filters, [
        'p' => $pageNumber,
        'page_size' => $pagination['page_size'] ?? '20',
    ]));
};
?>

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mt-4">
    <div class="text-muted small">
        Zeige <?= e((string) ($pagination['from'] ?? 0)) ?> bis <?= e((string) ($pagination['to'] ?? 0)) ?>
        von <?= e((string) ($pagination['total_items'] ?? 0)) ?> Attributen
    </div>
    <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
        <nav aria-label="Seitennavigation Attribute">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $currentPage <= 1 ? '#' : e($buildPageUrl($currentPage - 1)) ?>"<?= $currentPage <= 1 ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Zurück</a>
                </li>
                <?php if ($pageStart > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= e($buildPageUrl(1)) ?>">1</a>
                    </li>
                    <?php if ($pageStart > 2): ?>
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                <?php endif; ?>
                <?php for ($pageNumber = $pageStart; $pageNumber <= $pageEnd; $pageNumber++): ?>
                    <li class="page-item <?= $pageNumber === $currentPage ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl($pageNumber)) ?>"><?= e((string) $pageNumber) ?></a>
                    </li>
                <?php endfor; ?>
                <?php if ($pageEnd < $totalPages): ?>
                    <?php if ($pageEnd < $totalPages - 1): ?>
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    <?php endif; ?>
                    <li class="page-item">
                        <a class="page-link" href="<?= e($buildPageUrl($totalPages)) ?>"><?= e((string) $totalPages) ?></a>
                    </li>
                <?php endif; ?>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $currentPage >= $totalPages ? '#' : e($buildPageUrl($currentPage + 1)) ?>"<?= $currentPage >= $totalPages ? ' tabindex="-1" aria-disabled="true"' : '' ?>>Weiter</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>
