<div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">Backup-Verwaltung</h1>
        <p class="text-muted mb-0">Sichert und verwaltet die Uebersetzungstabellen im Dateisystem.</p>
    </div>
    <form method="post">
        <input type="hidden" name="action" value="create_backup">
        <button type="submit" class="btn btn-primary">Backup erstellen</button>
    </form>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <h2 class="h5 mb-3">Backup hochladen</h2>
                <form method="post" enctype="multipart/form-data" class="vstack gap-3">
                    <input type="hidden" name="action" value="upload_backup">
                    <div>
                        <label for="backup_file" class="form-label">Backup-Datei</label>
                        <input type="file" class="form-control" id="backup_file" name="backup_file" accept=".jsonl,application/x-ndjson" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary">Datei hochladen</button>
                </form>

                <hr>

                <h2 class="h5 mb-3">Hinweise</h2>
                <ul class="mb-0 ps-3">
                    <li>Es werden maximal 5 Backup-Dateien behalten.</li>
                    <li>Beim Restore werden die vier Uebersetzungstabellen komplett ersetzt.</li>
                    <li>Backup-Pfad: <code><?= e($backupDirectory) ?></code></li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 mb-0">Vorhandene Backups</h2>
                    <span class="text-muted small"><?= e((string) count($backups)) ?> / 5 Dateien</span>
                </div>

                <?php if ($backups === []): ?>
                    <p class="text-muted mb-0">Noch keine Backups vorhanden.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Datei</th>
                                <th>Geaendert</th>
                                <th>Groesse</th>
                                <th class="text-end">Aktionen</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($backups as $backup): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($backup['filename']) ?></div>
                                    </td>
                                    <td><?= e($backup['modified_at']) ?></td>
                                    <td><?= e(number_format(((int) $backup['size']) / 1024, 1, ',', '.')) ?> KB</td>
                                    <td class="text-end">
                                        <div class="d-flex flex-wrap justify-content-end gap-2">
                                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('backups-download', ['file' => $backup['filename']])) ?>">Download</a>
                                            <form method="post" onsubmit="return confirm('Dieses Backup wirklich einspielen? Die aktuellen Uebersetzungsdaten werden ersetzt.');">
                                                <input type="hidden" name="action" value="restore_backup">
                                                <input type="hidden" name="backup_file" value="<?= e($backup['filename']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Einspielen</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
