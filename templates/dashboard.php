<?php
$selectedLanguageLabel = $selectedLanguage !== '' ? strtoupper($selectedLanguage) : 'ALLE';
$openTotal = (int) ($stats['missing_articles'] ?? 0) + (int) ($stats['missing_categories'] ?? 0) + (int) ($stats['missing_attributes'] ?? 0);
$doneTotal = (int) ($stats['done_total'] ?? 0);
$trackedTotal = max(1, $openTotal + $doneTotal);
$completionRate = (int) round(($doneTotal / $trackedTotal) * 100);
$monitorRows = [
    [
        'icon' => 'bi-box-seam',
        'label' => 'Artikel',
        'count' => (int) ($stats['missing_articles'] ?? 0),
        'detail' => 'Einzelartikel und Master/Slave',
        'url' => url('missing-articles', ['language' => $selectedLanguage]),
    ],
    [
        'icon' => 'bi-diagram-3-fill',
        'label' => 'Warengruppen',
        'count' => (int) ($stats['missing_categories'] ?? 0),
        'detail' => 'Kategoriestruktur und Metadaten',
        'url' => url('missing-categories', ['language' => $selectedLanguage]),
    ],
    [
        'icon' => 'bi-sliders2',
        'label' => 'Attribute',
        'count' => (int) ($stats['missing_attributes'] ?? 0),
        'detail' => 'Attributnamen aus dem Übersetzungsglossar',
        'url' => url('missing-attributes', ['language' => $selectedLanguage]),
    ],
];
?>

<section class="dashboard-hero mb-4">
    <div class="dashboard-hero__content">
        <span class="dashboard-hero__eyebrow">Translation Dashboard</span>
        <h1 class="dashboard-hero__title">Übersetzungen, offene Aufgaben und Workflows auf einen Blick.</h1>
        <p class="dashboard-hero__text mb-0">
            Eine ruhige Admin-Übersicht für Artikel, Warengruppen und Attribute mit direktem Zugriff auf die wichtigsten Arbeitsbereiche.
        </p>
        <div class="dashboard-progress" aria-label="Fortschritt <?= e((string) $completionRate) ?> Prozent">
            <div class="dashboard-progress__meta">
                <span>Fortschritt</span>
                <strong><?= e((string) $completionRate) ?>%</strong>
            </div>
            <div class="dashboard-progress__track">
                <div class="dashboard-progress__bar" style="width: <?= e((string) $completionRate) ?>%"></div>
            </div>
        </div>
    </div>

    <div class="dashboard-hero__side">
        <div class="dashboard-highlight-card">
            <span class="dashboard-highlight-card__label">Aktiver Filter</span>
            <div class="dashboard-highlight-card__value"><?= e($selectedLanguageLabel) ?></div>
            <div class="dashboard-highlight-card__meta"><?= $selectedLanguage === '' ? 'Alle Sprachen im Blick' : 'Gefiltert auf eine Sprache' ?></div>
        </div>

        <div class="dashboard-highlight-card">
            <span class="dashboard-highlight-card__label">Completion Rate</span>
            <div class="dashboard-highlight-card__value"><?= e((string) $completionRate) ?>%</div>
            <div class="dashboard-highlight-card__meta"><?= e((string) $doneTotal) ?> erledigt / <?= e((string) $openTotal) ?> offen</div>
        </div>

        <form method="get" class="dashboard-filter-card">
            <input type="hidden" name="page" value="dashboard">
            <label for="language" class="form-label fw-semibold mb-2">Dashboard filtern</label>
            <select name="language" id="language" class="form-select mb-3">
                <option value="">Alle</option>
                <?php foreach ($languages as $language): ?>
                    <option value="<?= e($language) ?>" <?= $selectedLanguage === $language ? 'selected' : '' ?>><?= e(strtoupper($language)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-arrow-repeat me-2"></i>Ansicht aktualisieren
            </button>
        </form>
    </div>
</section>

<section class="row g-4 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="dashboard-metric-card dashboard-metric-card--articles h-100">
            <div class="dashboard-metric-card__icon"><i class="bi bi-box-seam"></i></div>
            <span class="dashboard-metric-card__label">Fehlende Artikel</span>
            <div class="dashboard-metric-card__value"><?= e((string) ($stats['missing_articles'] ?? 0)) ?></div>
            <p class="dashboard-metric-card__text">Offene Artikelübersetzungen mit direktem Einstieg in die Artikelliste.</p>
            <a class="btn btn-light" href="<?= e(url('missing-articles', ['language' => $selectedLanguage])) ?>">
                Artikel öffnen <i class="bi bi-arrow-right-short ms-1"></i>
            </a>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="dashboard-metric-card dashboard-metric-card--categories h-100">
            <div class="dashboard-metric-card__icon"><i class="bi bi-diagram-3-fill"></i></div>
            <span class="dashboard-metric-card__label">Fehlende Warengruppen</span>
            <div class="dashboard-metric-card__value"><?= e((string) ($stats['missing_categories'] ?? 0)) ?></div>
            <p class="dashboard-metric-card__text">Alle offenen Kategorieübersetzungen mit einem Klick erreichbar.</p>
            <a class="btn btn-light" href="<?= e(url('missing-categories', ['language' => $selectedLanguage])) ?>">
                Warengruppen öffnen <i class="bi bi-arrow-right-short ms-1"></i>
            </a>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="dashboard-metric-card dashboard-metric-card--attributes h-100">
            <div class="dashboard-metric-card__icon"><i class="bi bi-sliders2"></i></div>
            <span class="dashboard-metric-card__label">Fehlende Attribute</span>
            <div class="dashboard-metric-card__value"><?= e((string) ($stats['missing_attributes'] ?? 0)) ?></div>
            <p class="dashboard-metric-card__text">Zentrale Attributnamen mit direkter Bearbeitung im Übersetzungsglossar.</p>
            <a class="btn btn-light" href="<?= e(url('missing-attributes', ['language' => $selectedLanguage])) ?>">
                Attribute öffnen <i class="bi bi-arrow-right-short ms-1"></i>
            </a>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="dashboard-metric-card dashboard-metric-card--done h-100">
            <div class="dashboard-metric-card__icon"><i class="bi bi-check2-circle"></i></div>
            <span class="dashboard-metric-card__label">Erledigte Einträge</span>
            <div class="dashboard-metric-card__value"><?= e((string) $doneTotal) ?></div>
            <p class="dashboard-metric-card__text">Summe aller bereits abgeschlossenen Übersetzungszeilen.</p>
            <span class="dashboard-metric-card__footer">Aktuell offen: <?= e((string) $openTotal) ?></span>
        </div>
    </div>
</section>

<section class="row g-4">
    <div class="col-12 col-xxl-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">
                    <div>
                        <span class="dashboard-section-label">Übersetzungsmonitor</span>
                        <h2 class="h4 mb-1">Bereiche im Überblick</h2>
                        <p class="text-muted mb-0">Klare Priorisierung der offenen Bereiche inklusive direktem Sprung in die jeweilige Liste.</p>
                    </div>
                    <span class="badge rounded-pill text-bg-light border">Sprache: <?= e($selectedLanguageLabel) ?></span>
                </div>

                <div class="table-responsive">
                    <table class="table dashboard-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Bereich</th>
                                <th>Details</th>
                                <th class="text-end">Offen</th>
                                <th class="text-end">Aktion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monitorRows as $row): ?>
                                <tr>
                                    <td>
                                        <div class="dashboard-table__entity">
                                            <span class="dashboard-table__icon"><i class="bi <?= e($row['icon']) ?>"></i></span>
                                            <span class="fw-semibold"><?= e($row['label']) ?></span>
                                        </div>
                                    </td>
                                    <td class="text-muted"><?= e($row['detail']) ?></td>
                                    <td class="text-end fw-semibold"><?= e((string) $row['count']) ?></td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= e($row['url']) ?>">Öffnen</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xxl-4">
        <div class="row g-4">
            <div class="col-12">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-4">
                        <span class="dashboard-section-label">Betrieb</span>
                        <h2 class="h4 mb-3">Systemstatus</h2>

                        <div class="dashboard-status-list">
                            <div class="dashboard-status-item">
                                <div>
                                    <div class="dashboard-status-item__title">Backups</div>
                                    <div class="dashboard-status-item__text">Dateibasierte Sicherungen mit Upload, Download und Restore.</div>
                                </div>
                                <div class="dashboard-status-item__value"><?= e((string) ($backupCount ?? 0)) ?></div>
                            </div>

                            <div class="dashboard-status-item">
                                <div>
                                    <div class="dashboard-status-item__title">Master/Slave KI</div>
                                    <div class="dashboard-status-item__text">Export- und Importstrecke für Variantenartikel ist aktiv.</div>
                                </div>
                                <div class="dashboard-status-item__badge text-bg-success">Aktiv</div>
                            </div>

                            <div class="dashboard-status-item">
                                <div>
                                    <div class="dashboard-status-item__title">Einzelartikel KI</div>
                                    <div class="dashboard-status-item__text">Separater Workflow für nicht gruppierte Artikel ist aktiv.</div>
                                </div>
                                <div class="dashboard-status-item__badge text-bg-success">Aktiv</div>
                            </div>
                        </div>

                        <a class="btn btn-outline-primary mt-4" href="<?= e(url('backups')) ?>">
                            Zur Backup-Verwaltung <i class="bi bi-arrow-right-short ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-4">
                        <span class="dashboard-section-label">Schnellzugriffe</span>
                        <h2 class="h4 mb-3">Wichtige Aktionen</h2>

                        <div class="dashboard-quicklinks">
                            <a class="dashboard-quicklink" href="<?= e(url('missing-articles', ['language' => $selectedLanguage])) ?>">
                                <span class="dashboard-quicklink__title">Artikelübersicht</span>
                                <span class="dashboard-quicklink__text">Mit Sortierung, Last edited sowie Import/Export je Artikeltyp.</span>
                            </a>
                            <a class="dashboard-quicklink" href="<?= e(url('settings')) ?>">
                                <span class="dashboard-quicklink__title">KI-Settings</span>
                                <span class="dashboard-quicklink__text">Prompts und Meta-Templates getrennt für beide Artikel-Flows.</span>
                            </a>
                            <a class="dashboard-quicklink" href="<?= e(url('backups')) ?>">
                                <span class="dashboard-quicklink__title">Backup Center</span>
                                <span class="dashboard-quicklink__text">Backups erzeugen, hochladen und wieder einspielen.</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
