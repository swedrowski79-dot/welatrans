<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Artikelübersicht</h1>
        <p class="text-muted mb-0">Eine Zeile pro Master-Artikel. Slave-Artikel lassen sich über das Plus aufklappen.</p>
    </div>
    <form
        method="post"
        action="<?= e(url('missing-articles')) ?>"
        onsubmit="return confirm('Meta Title und Meta Description wirklich für alle vorhandenen Artikel-Sprachdatensätze überschreiben?');"
    >
        <input type="hidden" name="action" value="regenerate_article_meta">
        <button type="submit" class="btn btn-outline-primary">
            <i class="bi bi-stars me-2"></i>Meta-Daten neu generieren
        </button>
    </form>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3">
            <input type="hidden" name="page" value="missing-articles">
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
                <label for="online_status" class="form-label">Online-Status</label>
                <select name="online_status" id="online_status" class="form-select">
                    <option value="online" <?= ($filters['online_status'] ?? 'online') === 'online' ? 'selected' : '' ?>>Nur online</option>
                    <option value="offline" <?= ($filters['online_status'] ?? '') === 'offline' ? 'selected' : '' ?>>Nicht online</option>
                    <option value="not_in_stage" <?= ($filters['online_status'] ?? '') === 'not_in_stage' ? 'selected' : '' ?>>Nicht im Stage</option>
                    <option value="" <?= ($filters['online_status'] ?? 'online') === '' ? 'selected' : '' ?>>Alle</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="article_id" class="form-label">AFS-ID</label>
                <input type="text" class="form-control" id="article_id" name="article_id" value="<?= e($filters['article_id']) ?>" placeholder="z. B. 319">
            </div>
            <div class="col-md-3">
                <label for="article_number" class="form-label">Artikelnummer</label>
                <input type="text" class="form-control" id="article_number" name="article_number" value="<?= e($filters['article_number']) ?>" placeholder="Artikelnummer">
            </div>
            <div class="col-md-3">
                <label for="article_name" class="form-label">Artikelname</label>
                <input type="text" class="form-control" id="article_name" name="article_name" value="<?= e($filters['article_name']) ?>" placeholder="Artikelname">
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

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <?php
        $buildSortUrl = static function (string $column) use ($filters, $pagination): string {
            $nextDirection = (($filters['sort_by'] ?? 'overall_status') === $column && ($filters['sort_dir'] ?? 'asc') === 'asc') ? 'desc' : 'asc';

            return url('missing-articles', array_merge($filters, [
                'sort_by' => $column,
                'sort_dir' => $nextDirection,
                'p' => 1,
                'page_size' => $pagination['page_size'] ?? '20',
            ]));
        };
        $sortIndicator = static function (string $column) use ($filters): string {
            if (($filters['sort_by'] ?? 'overall_status') !== $column) {
                return '';
            }

            return ($filters['sort_dir'] ?? 'asc') === 'desc' ? ' ↓' : ' ↑';
        };
        $sortableHeader = static function (string $label, string $column) use ($buildSortUrl, $sortIndicator): string {
            return sprintf(
                '<a class="link-dark text-decoration-none d-inline-flex align-items-center gap-1" href="%s"><span>%s</span><span>%s</span></a>',
                e($buildSortUrl($column)),
                e($label),
                e($sortIndicator($column))
            );
        };
        ?>
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th class="article-toggle-column"></th>
                <th><?= $sortableHeader('Master', 'master_article_number') ?></th>
                <th><?= $sortableHeader('AFS-ID', 'article_id') ?></th>
                <th><?= $sortableHeader('Artikelnummer', 'article_number') ?></th>
                <th><?= $sortableHeader('Artikelname', 'article_name') ?></th>
                <th><?= $sortableHeader('Status', 'overall_status') ?></th>
                <th>Sprachen</th>
                <th><?= $sortableHeader('Detected', 'detected_at') ?></th>
                <th><?= $sortableHeader('Last Checked', 'last_checked_at') ?></th>
                <th><?= $sortableHeader('Last edited', 'last_edited_at') ?></th>
                <th class="text-end">Aktion</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($items === []): ?>
                <tr>
                    <td colspan="11" class="text-center text-muted py-4">Keine Einträge gefunden.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($items as $group): ?>
                <?php
                $master = $group['master'];
                $collapseClass = 'article-group-' . md5((string) $group['group_key']);
                $isMasterFlow = $group['slaves'] !== [] || !empty($master['is_master']);
                $overviewArticleType = $isMasterFlow ? 'master' : 'single';
                $overviewDownloadUrl = $isMasterFlow
                    ? url('article-master-slave-export-download', ['article_id' => $master['article_id']])
                    : url('article-single-export-download', ['article_id' => $master['article_id']]);
                ?>
                <tr class="article-master-row">
                    <td class="article-toggle-column">
                        <?php if ($group['slaves'] !== []): ?>
                            <button
                                class="btn btn-sm btn-outline-secondary article-toggle-button <?= $group['expanded'] ? '' : 'collapsed' ?>"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target=".<?= e($collapseClass) ?>"
                                aria-expanded="<?= $group['expanded'] ? 'true' : 'false' ?>"
                                aria-label="Slave-Artikel ein- oder ausblenden"
                            >
                                <span class="article-toggle-icon">+</span>
                            </button>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="fw-semibold"><?= e($group['master_article_number'] !== '' ? $group['master_article_number'] : $master['article_number']) ?></div>
                        <?php if (($master['child_count'] ?? 0) > 0): ?>
                            <small class="text-muted">
                                <?= e((string) $master['child_count']) ?> Slave-Artikel,
                                <?= e((string) ($master['incomplete_slave_count'] ?? 0)) ?> unvollständig
                            </small>
                        <?php else: ?>
                            <small class="text-muted">Kein Slave-Artikel</small>
                        <?php endif; ?>
                    </td>
                    <td><?= e($master['article_id']) ?></td>
                    <td><?= e($master['article_number']) ?></td>
                    <td><?= e($master['article_name']) ?></td>
                    <td><span class="badge text-bg-<?= e(status_badge_class($master['group_overall_status'] ?? $master['overall_status'])) ?>"><?= e($master['group_overall_status'] ?? $master['overall_status']) ?></span></td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (($master['group_languages'] ?? $master['languages']) as $language => $status): ?>
                                <span class="badge text-bg-<?= e(status_badge_class($status)) ?>"><?= e(strtoupper($language)) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td><?= e($master['detected_at']) ?></td>
                    <td><?= e($master['last_checked_at']) ?></td>
                    <td><?= e($master['last_edited_at']) ?></td>
                    <td class="text-end">
                        <div class="d-inline-flex flex-wrap justify-content-end gap-2 overview-actions">
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('article-edit', ['article_id' => $master['article_id'], 'language' => $master['edit_language']])) ?>">Bearbeiten</a>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e($overviewDownloadUrl) ?>">Export</a>
                            <form method="post" enctype="multipart/form-data" class="d-inline-flex gap-2 align-items-center">
                                <input type="hidden" name="action" value="import_article_json_file">
                                <input type="hidden" name="article_id" value="<?= e($master['article_id']) ?>">
                                <input type="hidden" name="article_type" value="<?= e($overviewArticleType) ?>">
                                <input class="form-control form-control-sm overview-file-input" type="file" name="import_file" accept=".json,.txt,.md" required>
                                <button type="submit" class="btn btn-sm btn-outline-success">Import</button>
                            </form>
                            <form method="post" class="d-inline" onsubmit="return confirm('Artikel wirklich löschen?');">
                                <input type="hidden" name="action" value="delete_article">
                                <input type="hidden" name="article_id" value="<?= e($master['article_id']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Löschen</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php foreach ($group['slaves'] as $slave): ?>
                    <tr class="collapse <?= e($collapseClass) ?> <?= $group['expanded'] ? 'show' : '' ?> article-slave-row">
                        <td class="article-toggle-column"></td>
                        <td>
                            <span class="article-slave-label">Slave</span>
                        </td>
                        <td><?= e($slave['article_id']) ?></td>
                        <td><?= e($slave['article_number']) ?></td>
                        <td><?= e($slave['article_name']) ?></td>
                        <td><span class="badge text-bg-<?= e(status_badge_class($slave['overall_status'])) ?>"><?= e($slave['overall_status']) ?></span></td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($slave['languages'] as $language => $status): ?>
                                    <span class="badge text-bg-<?= e(status_badge_class($status)) ?>"><?= e(strtoupper($language)) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td><?= e($slave['detected_at']) ?></td>
                        <td><?= e($slave['last_checked_at']) ?></td>
                        <td><?= e($slave['last_edited_at']) ?></td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-2">
                                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('article-edit', ['article_id' => $slave['article_id'], 'language' => $slave['edit_language']])) ?>">Bearbeiten</a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Artikel wirklich löschen?');">
                                    <input type="hidden" name="action" value="delete_article">
                                    <input type="hidden" name="article_id" value="<?= e($slave['article_id']) ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Löschen</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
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
    return url('missing-articles', array_merge($filters, [
        'p' => $pageNumber,
        'page_size' => $pagination['page_size'] ?? '20',
    ]));
};
?>

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mt-4">
    <div class="text-muted small">
        Zeige <?= e((string) ($pagination['from'] ?? 0)) ?> bis <?= e((string) ($pagination['to'] ?? 0)) ?>
        von <?= e((string) ($pagination['total_items'] ?? 0)) ?> Master-Artikeln
    </div>
    <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
        <nav aria-label="Seitennavigation Artikel">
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
