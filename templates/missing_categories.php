<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-1">Warengruppenübersicht</h1>
        <p class="text-muted mb-0">Eine Zeile pro AFS-ID mit kombiniertem Status aus vorhandenen und fehlenden Übersetzungen.</p>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3">
            <input type="hidden" name="page" value="missing-categories">
            <div class="col-md-2">
                <label for="overall_status" class="form-label">Status</label>
                <select name="overall_status" id="overall_status" class="form-select">
                    <option value="">Alle</option>
                    <option value="completed" <?= $filters['overall_status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="missing" <?= $filters['overall_status'] === 'missing' ? 'selected' : '' ?>>Missing</option>
                    <option value="in_progress" <?= $filters['overall_status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                </select>
            </div>
            <div class="col-md-3">
                <label for="category_id" class="form-label">AFS-ID</label>
                <input type="text" class="form-control" id="category_id" name="category_id" value="<?= e($filters['category_id']) ?>" placeholder="z. B. 225">
            </div>
            <div class="col-md-6">
                <label for="category_name" class="form-label">Warengruppenname</label>
                <input type="text" class="form-control" id="category_name" name="category_name" value="<?= e($filters['category_name']) ?>" placeholder="Warengruppenname">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">OK</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>AFS-ID</th>
                <th>Warengruppenname</th>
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
                    <td colspan="7" class="text-center text-muted py-4">Keine Einträge gefunden.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['category_id']) ?></td>
                    <td><?= e($item['category_name']) ?></td>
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
                        <div class="d-inline-flex gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="<?= e(url('category-edit', ['category_id' => $item['category_id'], 'language' => $item['edit_language']])) ?>">Bearbeiten</a>
                            <form method="post" class="d-inline" onsubmit="return confirm('Warengruppe wirklich löschen?');">
                                <input type="hidden" name="action" value="delete_category">
                                <input type="hidden" name="category_id" value="<?= e($item['category_id']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Löschen</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
