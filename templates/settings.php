<?php
$masterSlaveSettings = $masterSlaveSettings ?? [
    'master_slave_translation_prompt' => '',
    'master_slave_meta_title_template' => '{{article_name}}',
    'master_slave_meta_description_template' => '{{article_name}} &Iota; hohe Qualität ✅; schnelle Lieferung ✅; langlebig ✅; &#10148; Jetzt bei Welafix kaufen!',
];
$singleArticleSettings = $singleArticleSettings ?? [
    'single_article_translation_prompt' => '',
    'single_article_meta_title_template' => '{{article_name}}',
    'single_article_meta_description_template' => '{{article_name}} &Iota; hohe Qualität ✅; schnelle Lieferung ✅; langlebig ✅; &#10148; Jetzt bei Welafix kaufen!',
];
?>

<div class="page-hero mb-4">
    <div>
        <h1 class="h3 mb-1">Settings</h1>
        <p class="text-muted mb-0">Globale Vorgaben für KI-gestützte Artikelübersetzungen, sauber getrennt nach Master/Slave und Einzelartikeln.</p>
    </div>
</div>

<form method="post" class="row g-4">
    <input type="hidden" name="action" value="save_article_translation_settings">

    <div class="col-12 col-xl-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white">
                <strong>Artikel Translation Master/Slave</strong>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-4">Wird für Masterartikel mit Varianten verwendet.</p>

                <div class="mb-4">
                    <label class="form-label" for="master_slave_translation_prompt">Prompt</label>
                    <textarea class="form-control font-monospace" id="master_slave_translation_prompt" name="master_slave_translation_prompt" rows="20"><?= e((string) ($masterSlaveSettings['master_slave_translation_prompt'] ?? '')) ?></textarea>
                    <div class="form-text">Dieser Text wird dem Export für Masterartikel vorangestellt.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="master_slave_meta_title_template">Standard Meta Title</label>
                    <input class="form-control" id="master_slave_meta_title_template" name="master_slave_meta_title_template" value="<?= e((string) ($masterSlaveSettings['master_slave_meta_title_template'] ?? '')) ?>">
                </div>

                <div class="mb-0">
                    <label class="form-label" for="master_slave_meta_description_template">Standard Meta Description</label>
                    <textarea class="form-control" id="master_slave_meta_description_template" name="master_slave_meta_description_template" rows="5"><?= e((string) ($masterSlaveSettings['master_slave_meta_description_template'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white">
                <strong>Artikel Translation nicht Master/Slave</strong>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-4">Wird für eigenständige Einzelartikel ohne Master/Slave-Zuordnung verwendet.</p>

                <div class="mb-4">
                    <label class="form-label" for="single_article_translation_prompt">Prompt</label>
                    <textarea class="form-control font-monospace" id="single_article_translation_prompt" name="single_article_translation_prompt" rows="20"><?= e((string) ($singleArticleSettings['single_article_translation_prompt'] ?? '')) ?></textarea>
                    <div class="form-text">Dieser Text wird dem Export für Einzelartikel vorangestellt.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="single_article_meta_title_template">Standard Meta Title</label>
                    <input class="form-control" id="single_article_meta_title_template" name="single_article_meta_title_template" value="<?= e((string) ($singleArticleSettings['single_article_meta_title_template'] ?? '')) ?>">
                </div>

                <div class="mb-0">
                    <label class="form-label" for="single_article_meta_description_template">Standard Meta Description</label>
                    <textarea class="form-control" id="single_article_meta_description_template" name="single_article_meta_description_template" rows="5"><?= e((string) ($singleArticleSettings['single_article_meta_description_template'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-body d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div class="text-muted small">
                    Verfügbare Platzhalter: <code>{{article_name}}</code>, <code>{{article_number}}</code>, <code>{{master_article_number}}</code>, <code>{{afs_article_id}}</code>
                </div>
                <button type="submit" class="btn btn-primary">Settings speichern</button>
            </div>
        </div>
    </div>
</form>
