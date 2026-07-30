<?php

declare(strict_types=1);

require __DIR__ . '/../config/bootstrap.php';

$view = app('view');
$missingRepository = app('missingTranslationRepository');
$articleRepository = app('articleTranslationRepository');
$categoryRepository = app('categoryTranslationRepository');
$attributeRepository = app('attributeTranslationRepository');
$attributeNameRepository = app('attributeNameTranslationRepository');
$masterSlaveArticleExportService = app('masterSlaveArticleExportService');
$singleArticleTranslationService = app('singleArticleTranslationService');
$articleMetaRegenerationService = app('articleMetaRegenerationService');
$backupService = app('translationBackupService');

$page = request_query('page', 'dashboard');
$flash = get_flash();
$languages = [];
$setupIssues = [];
$statuses = ['missing', 'in_progress', 'done', 'ignored'];
$supportedLanguages = ['de', 'en', 'fr', 'nl'];

$hasTranslationContent = static function (array $translation): bool {
    foreach ($translation as $value) {
        if (trim((string) $value) !== '') {
            return true;
        }
    }

    return false;
};

$formatUploadError = static function (int $errorCode): string {
    return match ($errorCode) {
        UPLOAD_ERR_INI_SIZE => sprintf(
            'Die Import-Datei ist zu groß. Aktuell erlaubt PHP nur %s pro Datei.',
            (string) ini_get('upload_max_filesize')
        ),
        UPLOAD_ERR_FORM_SIZE => 'Die Import-Datei ist größer als das erlaubte Formularlimit.',
        UPLOAD_ERR_PARTIAL => 'Die Import-Datei wurde nur teilweise hochgeladen.',
        UPLOAD_ERR_NO_TMP_DIR => 'Auf dem Server fehlt das temporäre Upload-Verzeichnis.',
        UPLOAD_ERR_CANT_WRITE => 'Die Import-Datei konnte nicht auf den Server geschrieben werden.',
        UPLOAD_ERR_EXTENSION => 'Der Upload wurde durch eine PHP-Erweiterung gestoppt.',
        default => 'Die Import-Datei konnte nicht hochgeladen werden.',
    };
};

$sendJson = static function (array $payload, int $statusCode = 200): never {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    $setupIssues = $missingRepository->getMissingTableNames();
    $languages = $missingRepository->getLanguages();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($page === 'missing-articles' && request_post('action') === 'regenerate_article_meta') {
            $result = $articleMetaRegenerationService->regenerateAll();
            set_flash('success', sprintf(
                'Meta Title und Meta Description für %d Artikel mit %d Sprachdatensätzen neu generiert.',
                $result['articles'],
                $result['rows']
            ));
            redirect(url('missing-articles'));
        }

        if ($page === 'backups') {
            $action = request_post('action');

            if ($action === 'create_backup') {
                $filename = $backupService->createBackup();
                set_flash('success', 'Backup erstellt: ' . $filename);
                redirect(url('backups'));
            }

            if ($action === 'upload_backup') {
                $filename = $backupService->storeUploadedBackup($_FILES['backup_file'] ?? []);
                set_flash('success', 'Backup hochgeladen: ' . $filename);
                redirect(url('backups'));
            }

            if ($action === 'restore_backup') {
                $filename = request_post('backup_file');
                if ($filename === '') {
                    throw new RuntimeException('Bitte ein Backup zum Einspielen auswaehlen.');
                }

                $backupService->restoreBackup($filename);
                set_flash('success', 'Backup eingespielt: ' . $filename);
                redirect(url('backups'));
            }
        }

        if ($page === 'missing-attributes' && request_post('action') === 'import_attribute_name_translations') {
            $importPayload = (string) ($_POST['import_json'] ?? '');

            if (
                $importPayload === ''
                && isset($_FILES['import_file'])
                && (int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            ) {
                if ((int) $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException($formatUploadError((int) $_FILES['import_file']['error']));
                }

                $fileContent = file_get_contents((string) $_FILES['import_file']['tmp_name']);
                if ($fileContent === false) {
                    throw new RuntimeException('Die Import-Datei konnte nicht gelesen werden.');
                }

                $importPayload = $fileContent;
            }

            $result = $attributeNameRepository->importFromJson($importPayload);
            set_flash('success', sprintf(
                '%d Attribute mit %d Übersetzungen importiert.',
                $result['items'],
                $result['rows']
            ));
            redirect(url('missing-attributes'));
        }

        if ($page === 'article-edit') {
            $articleId = request_post('original_article_id');
            $language = request_post('return_language', 'de');
            $action = request_post('action');
            $targetArticleId = request_post('target_article_id');
            $copyTargetId = request_post('copy_target_id');
            $articleNumber = request_post('article_number');
            $articleName = request_post('article_name');
            $postedTranslations = $_POST['translations'] ?? [];

            if ($articleId === '' || $language === '') {
                throw new RuntimeException('Artikel oder Sprache fehlen.');
            }

            if ($action === 'import_master_slave_json') {
                $expectsJson = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

                try {
                    $importPayload = (string) ($_POST['import_json'] ?? '');

                    if (
                        $importPayload === ''
                        && isset($_FILES['import_file'])
                        && (int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                    ) {
                        if ((int) $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
                            throw new RuntimeException($formatUploadError((int) $_FILES['import_file']['error']));
                        }

                        $fileContent = file_get_contents((string) $_FILES['import_file']['tmp_name']);
                        if ($fileContent === false) {
                            throw new RuntimeException('Die Import-Datei konnte nicht gelesen werden.');
                        }

                        $importPayload = $fileContent;
                    }

                    $result = $masterSlaveArticleExportService->importForArticle($articleId, $importPayload);
                    $successMessage = sprintf(
                        '%d Artikel mit %d Sprachdatensätzen importiert.',
                        $result['articles'],
                        $result['rows']
                    );

                    if ($expectsJson) {
                        $sendJson([
                            'ok' => true,
                            'message' => $successMessage,
                            'result' => $result,
                        ]);
                    }

                    set_flash('success', $successMessage);
                    redirect(url('article-edit', [
                        'article_id' => $articleId,
                        'language' => $language,
                    ]));
                } catch (Throwable $exception) {
                    if ($expectsJson) {
                        $sendJson([
                            'ok' => false,
                            'message' => $exception->getMessage(),
                        ], 422);
                    }

                    set_flash('danger', $exception->getMessage());
                    redirect(url('article-edit', [
                        'article_id' => $articleId,
                        'language' => $language,
                        'open_import' => '1',
                    ]));
                }

                redirect(url('article-edit', [
                    'article_id' => $articleId,
                    'language' => $language,
                ]));
            }

            if ($action === 'import_single_article_json') {
                $expectsJson = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
                    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

                try {
                    $importPayload = (string) ($_POST['import_json'] ?? '');

                    if (
                        $importPayload === ''
                        && isset($_FILES['import_file'])
                        && (int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                    ) {
                        if ((int) $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
                            throw new RuntimeException($formatUploadError((int) $_FILES['import_file']['error']));
                        }

                        $fileContent = file_get_contents((string) $_FILES['import_file']['tmp_name']);
                        if ($fileContent === false) {
                            throw new RuntimeException('Die Import-Datei konnte nicht gelesen werden.');
                        }

                        $importPayload = $fileContent;
                    }

                    $result = $singleArticleTranslationService->importForArticle($articleId, $importPayload);
                    $successMessage = sprintf(
                        '%d Artikel mit %d Sprachdatensätzen importiert.',
                        $result['articles'],
                        $result['rows']
                    );

                    if ($expectsJson) {
                        $sendJson([
                            'ok' => true,
                            'message' => $successMessage,
                            'result' => $result,
                        ]);
                    }

                    set_flash('success', $successMessage);
                    redirect(url('article-edit', [
                        'article_id' => $articleId,
                        'language' => $language,
                    ]));
                } catch (Throwable $exception) {
                    if ($expectsJson) {
                        $sendJson([
                            'ok' => false,
                            'message' => $exception->getMessage(),
                        ], 422);
                    }

                    set_flash('danger', $exception->getMessage());
                    redirect(url('article-edit', [
                        'article_id' => $articleId,
                        'language' => $language,
                        'open_import' => '1',
                    ]));
                }
            }

            if ($action === 'delete') {
                $articleRepository->deleteByArticleId($articleId);
                $missingRepository->deleteMissingArticlesById($articleId);
                set_flash('success', 'Artikel wurde gelöscht.');
                redirect(url('missing-articles'));
            }

            if ($targetArticleId === '') {
                throw new RuntimeException('Die Artikel-ID darf nicht leer sein.');
            }

            if (in_array($action, ['save', 'save_next', 'copy_to_new_id'], true)) {
                $workingArticleId = $targetArticleId;

                if ($action === 'copy_to_new_id') {
                    if ($copyTargetId === '') {
                        throw new RuntimeException('Bitte eine neue Ziel-ID zum Kopieren angeben.');
                    }

                    $workingArticleId = $copyTargetId;
                    $missingRepository->copyArticleTrackingToId($articleId, $workingArticleId, $articleNumber, $articleName);
                    $articleRepository->copyToArticleId($articleId, $workingArticleId, $articleNumber);
                } elseif ($articleId !== $targetArticleId) {
                    $missingRepository->moveArticleTrackingToId($articleId, $targetArticleId, $articleNumber, $articleName);
                    $articleRepository->moveToArticleId($articleId, $targetArticleId, $articleNumber);
                }

                foreach ($supportedLanguages as $supportedLanguage) {
                    $translationData = $postedTranslations[$supportedLanguage] ?? [];

                    if (!$hasTranslationContent($translationData)) {
                        continue;
                    }

                    $articleRepository->save([
                        'article_id' => $workingArticleId,
                        'article_number' => $articleNumber,
                        'master_article_number' => $articleNumber,
                        'language' => $supportedLanguage,
                        'article_name' => $translationData['article_name'] ?? null,
                        'intro_text' => $translationData['intro_text'] ?? null,
                        'description' => $translationData['description'] ?? null,
                        'technical_data_html' => $translationData['technical_data_html'] ?? null,
                        'meta_title' => $translationData['meta_title'] ?? null,
                        'meta_description' => $translationData['meta_description'] ?? null,
                    ]);

                    if ($missingRepository->findMissingArticle($workingArticleId, $supportedLanguage) !== null) {
                        $missingRepository->updateArticleStatus($workingArticleId, $supportedLanguage, 'done');
                    }
                }

                if ($action === 'save_next') {
                    $next = $missingRepository->findNextArticle($workingArticleId, $language);

                    set_flash('success', 'Artikelübersetzung gespeichert.');

                    if ($next !== null) {
                        redirect(url('article-edit', [
                            'article_id' => $next['article_id'],
                            'language' => $next['language'],
                        ]));
                    }
                }

                if ($action === 'copy_to_new_id') {
                    set_flash('success', 'Artikel wurde auf eine neue ID kopiert.');
                    redirect(url('article-edit', [
                        'article_id' => $workingArticleId,
                        'language' => $language,
                    ]));
                }

                set_flash('success', 'Artikel wurde gespeichert.');
                redirect(url('article-edit', [
                    'article_id' => $workingArticleId,
                    'language' => $language,
                ]));
            }

            if ($action === 'mark_in_progress' || $action === 'mark_done' || $action === 'mark_ignored') {
                $status = match ($action) {
                    'mark_in_progress' => 'in_progress',
                    'mark_done' => 'done',
                    'mark_ignored' => 'ignored',
                    default => 'missing',
                };

                $missingRepository->updateArticleStatusById($targetArticleId, $status);
                set_flash('success', 'Status aktualisiert.');
                redirect(url('article-edit', [
                    'article_id' => $targetArticleId,
                    'language' => $language,
                ]));
            }
        }

        if ($page === 'settings' && request_post('action') === 'save_article_translation_settings') {
            $masterSlaveArticleExportService->saveSettings([
                'master_slave_translation_prompt' => request_post('master_slave_translation_prompt'),
                'master_slave_meta_title_template' => request_post('master_slave_meta_title_template'),
                'master_slave_meta_description_template' => request_post('master_slave_meta_description_template'),
            ]);
            $singleArticleTranslationService->saveSettings([
                'single_article_translation_prompt' => request_post('single_article_translation_prompt'),
                'single_article_meta_title_template' => request_post('single_article_meta_title_template'),
                'single_article_meta_description_template' => request_post('single_article_meta_description_template'),
            ]);
            set_flash('success', 'Settings gespeichert.');
            redirect(url('settings'));
        }

        if ($page === 'category-edit') {
            $categoryId = request_post('original_category_id');
            $language = request_post('return_language', 'de');
            $action = request_post('action');
            $targetCategoryId = request_post('target_category_id');
            $copyTargetId = request_post('copy_target_id');
            $categoryName = request_post('category_name');
            $postedTranslations = $_POST['translations'] ?? [];

            if ($categoryId === '' || $language === '') {
                throw new RuntimeException('Kategorie oder Sprache fehlen.');
            }

            if ($action === 'delete') {
                $categoryRepository->deleteByCategoryId($categoryId);
                $missingRepository->deleteMissingCategoriesById($categoryId);
                set_flash('success', 'Warengruppe wurde gelöscht.');
                redirect(url('missing-categories'));
            }

            if ($targetCategoryId === '') {
                throw new RuntimeException('Die Warengruppen-ID darf nicht leer sein.');
            }

            if (in_array($action, ['save', 'save_next', 'copy_to_new_id'], true)) {
                $workingCategoryId = $targetCategoryId;

                if ($action === 'copy_to_new_id') {
                    if ($copyTargetId === '') {
                        throw new RuntimeException('Bitte eine neue Ziel-ID zum Kopieren angeben.');
                    }

                    $workingCategoryId = $copyTargetId;
                    $missingRepository->copyCategoryTrackingToId($categoryId, $workingCategoryId, $categoryName);
                    $categoryRepository->copyToCategoryId($categoryId, $workingCategoryId, $categoryName);
                } elseif ($categoryId !== $targetCategoryId) {
                    $missingRepository->moveCategoryTrackingToId($categoryId, $targetCategoryId, $categoryName);
                    $categoryRepository->moveToCategoryId($categoryId, $targetCategoryId, $categoryName);
                }

                foreach ($supportedLanguages as $supportedLanguage) {
                    $translationData = $postedTranslations[$supportedLanguage] ?? [];

                    if (!$hasTranslationContent($translationData)) {
                        continue;
                    }

                    $categoryRepository->save([
                        'category_id' => $workingCategoryId,
                        'category_name' => $categoryName,
                        'original_name' => $categoryName,
                        'language' => $supportedLanguage,
                        'translated_name' => $translationData['translated_name'] ?? null,
                        'description' => $translationData['description'] ?? null,
                        'meta_title' => $translationData['meta_title'] ?? null,
                        'meta_description' => $translationData['meta_description'] ?? null,
                    ]);

                    if ($missingRepository->findMissingCategory($workingCategoryId, $supportedLanguage) !== null) {
                        $missingRepository->updateCategoryStatus($workingCategoryId, $supportedLanguage, 'done');
                    }
                }

                if ($action === 'save_next') {
                    $next = $missingRepository->findNextCategory($workingCategoryId, $language);

                    set_flash('success', 'Kategorieübersetzung gespeichert.');

                    if ($next !== null) {
                        redirect(url('category-edit', [
                            'category_id' => $next['category_id'],
                            'language' => $next['language'],
                        ]));
                    }
                }

                if ($action === 'copy_to_new_id') {
                    set_flash('success', 'Warengruppe wurde auf eine neue ID kopiert.');
                    redirect(url('category-edit', [
                        'category_id' => $workingCategoryId,
                        'language' => $language,
                    ]));
                }

                set_flash('success', 'Warengruppe wurde gespeichert.');
                redirect(url('category-edit', [
                    'category_id' => $workingCategoryId,
                    'language' => $language,
                ]));
            }

            if ($action === 'mark_in_progress' || $action === 'mark_done' || $action === 'mark_ignored') {
                $status = match ($action) {
                    'mark_in_progress' => 'in_progress',
                    'mark_done' => 'done',
                    'mark_ignored' => 'ignored',
                    default => 'missing',
                };

                $missingRepository->updateCategoryStatusById($targetCategoryId, $status);
                set_flash('success', 'Status aktualisiert.');
                redirect(url('category-edit', [
                    'category_id' => $targetCategoryId,
                    'language' => $language,
                ]));
            }
        }

        if ($page === 'attribute-edit') {
            $attributeId = request_post('attribute_id');
            $language = request_post('return_language', 'de');
            $action = request_post('action');
            $sourceText = request_post('source_text');
            $sourceDirectory = request_post('source_directory');
            $postedTranslations = $_POST['translations'] ?? [];

            if ($attributeId === '' || $language === '') {
                throw new RuntimeException('Attribut oder Sprache fehlen.');
            }

            if ($action === 'delete') {
                $attributeRepository->deleteById($attributeId);
                set_flash('success', 'Attribut wurde gelöscht.');
                redirect(url('missing-attributes'));
            }

            if (in_array($action, ['save', 'save_next'], true)) {
                $savePayload = [
                    'id' => $attributeId,
                    'source_text' => $sourceText,
                    'source_directory' => $sourceDirectory,
                ];
                foreach ($supportedLanguages as $supportedLanguage) {
                    $translationData = $postedTranslations[$supportedLanguage] ?? [];

                    $savePayload[$supportedLanguage] = $translationData['attribute_name'] ?? null;
                }
                $attributeRepository->save($savePayload);

                if ($action === 'save_next') {
                    $next = $attributeRepository->findNextIncompleteId($attributeId, $language);

                    set_flash('success', 'Attributübersetzung gespeichert.');

                    if ($next !== null) {
                        redirect(url('attribute-edit', [
                            'id' => $next['id'],
                            'language' => $next['language'],
                        ]));
                    }
                }

                set_flash('success', 'Attribut wurde gespeichert.');
                redirect(url('attribute-edit', [
                    'id' => $attributeId,
                    'language' => $language,
                ]));
            }
        }

        if ($page === 'missing-articles' && request_post('action') === 'delete_article') {
            $articleId = request_post('article_id');
            if ($articleId === '') {
                throw new RuntimeException('Artikel-ID fehlt.');
            }

            $articleRepository->deleteByArticleId($articleId);
            $missingRepository->deleteMissingArticlesById($articleId);
            set_flash('success', 'Artikel wurde gelöscht.');
            redirect(url('missing-articles'));
        }

        if ($page === 'missing-articles' && request_post('action') === 'import_article_json_file') {
            $articleId = request_post('article_id');
            $articleType = request_post('article_type');
            if ($articleId === '') {
                throw new RuntimeException('Artikel-ID fehlt.');
            }

            if (!isset($_FILES['import_file']) || (int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('Bitte eine Import-Datei auswählen.');
            }

            if ((int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                throw new RuntimeException($formatUploadError((int) $_FILES['import_file']['error']));
            }

            $payload = file_get_contents((string) $_FILES['import_file']['tmp_name']);
            if ($payload === false) {
                throw new RuntimeException('Die Import-Datei konnte nicht gelesen werden.');
            }

            $result = $articleType === 'master'
                ? $masterSlaveArticleExportService->importForArticle($articleId, $payload)
                : $singleArticleTranslationService->importForArticle($articleId, $payload);

            set_flash('success', sprintf(
                '%d Artikel mit %d Sprachdatensätzen importiert.',
                $result['articles'],
                $result['rows']
            ));
            redirect(url('missing-articles'));
        }

        if ($page === 'missing-categories' && request_post('action') === 'delete_category') {
            $categoryId = request_post('category_id');
            if ($categoryId === '') {
                throw new RuntimeException('Warengruppen-ID fehlt.');
            }

            $categoryRepository->deleteByCategoryId($categoryId);
            $missingRepository->deleteMissingCategoriesById($categoryId);
            set_flash('success', 'Warengruppe wurde gelöscht.');
            redirect(url('missing-categories'));
        }
    }

    switch ($page) {
        case 'backups':
            $view->render('backups', [
                'page' => $page,
                'title' => 'Backups',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'backups' => $backupService->listBackups(),
                'backupDirectory' => $backupService->getBackupDirectory(),
            ]);
            break;

        case 'backups-download':
            $filename = request_query('file');
            if ($filename === '') {
                throw new RuntimeException('Keine Backup-Datei zum Download angegeben.');
            }

            $download = $backupService->getBackupForDownload($filename);
            header('Content-Type: ' . $download['mime_type']);
            header('Content-Length: ' . (string) $download['size']);
            header('Content-Disposition: attachment; filename="' . $download['filename'] . '"');
            readfile($download['path']);
            exit;

        case 'missing-articles':
            $filters = [
                'article_id' => request_query('article_id'),
                'article_number' => request_query('article_number'),
                'article_name' => request_query('article_name'),
                'overall_status' => request_query('overall_status'),
                'online_status' => request_query('online_status', 'online'),
                'sort_by' => request_query('sort_by', 'overall_status'),
                'sort_dir' => request_query('sort_dir', 'asc'),
            ];
            if (!in_array($filters['online_status'], ['', 'online', 'offline', 'not_in_stage'], true)) {
                $filters['online_status'] = 'online';
            }
            $allowedSortBy = ['master_article_number', 'article_id', 'article_number', 'article_name', 'overall_status', 'detected_at', 'last_checked_at', 'last_edited_at'];
            if (!in_array($filters['sort_by'], $allowedSortBy, true)) {
                $filters['sort_by'] = 'overall_status';
            }
            if (!in_array($filters['sort_dir'], ['asc', 'desc'], true)) {
                $filters['sort_dir'] = 'asc';
            }
            $pageNumber = max(1, (int) request_query('p', '1'));
            $pageSize = request_query('page_size', '20');
            $allowedPageSizes = ['5', '10', '20', '100', 'all'];
            if (!in_array($pageSize, $allowedPageSizes, true)) {
                $pageSize = '20';
            }

            $allItems = $missingRepository->getArticleOverview($filters);
            $totalItems = count($allItems);
            $perPage = $pageSize === 'all' ? $totalItems : (int) $pageSize;
            if ($perPage <= 0) {
                $perPage = max(1, $totalItems);
            }

            $totalPages = $pageSize === 'all' ? 1 : max(1, (int) ceil($totalItems / $perPage));
            $pageNumber = min($pageNumber, $totalPages);
            $offset = $pageSize === 'all' ? 0 : ($pageNumber - 1) * $perPage;
            $pageItems = $pageSize === 'all' ? $allItems : array_slice($allItems, $offset, $perPage);

            $view->render('missing_articles', [
                'page' => $page,
                'title' => 'Artikelübersicht',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'languages' => $languages,
                'statuses' => $statuses,
                'filters' => $filters,
                'items' => $pageItems,
                'pagination' => [
                    'current_page' => $pageNumber,
                    'per_page' => $pageSize === 'all' ? $totalItems : $perPage,
                    'page_size' => $pageSize,
                    'total_items' => $totalItems,
                    'total_pages' => $totalPages,
                    'from' => $totalItems === 0 ? 0 : $offset + 1,
                    'to' => $pageSize === 'all' ? $totalItems : min($offset + $perPage, $totalItems),
                    'allowed_page_sizes' => $allowedPageSizes,
                ],
            ]);
            break;

        case 'missing-categories':
            $filters = [
                'category_id' => request_query('category_id'),
                'category_name' => request_query('category_name'),
                'overall_status' => request_query('overall_status'),
            ];

            $view->render('missing_categories', [
                'page' => $page,
                'title' => 'Warengruppenübersicht',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'languages' => $languages,
                'statuses' => $statuses,
                'filters' => $filters,
                'items' => $missingRepository->getCategoryOverview($filters),
            ]);
            break;

        case 'missing-attributes':
            $filters = [
                'source_text' => request_query('source_text'),
                'overall_status' => request_query('overall_status'),
            ];
            $pageNumber = max(1, (int) request_query('p', '1'));
            $pageSize = request_query('page_size', '20');
            $allowedPageSizes = ['5', '10', '20', '100', 'all'];
            if (!in_array($pageSize, $allowedPageSizes, true)) {
                $pageSize = '20';
            }

            $allItems = $attributeRepository->getOverview($filters);
            $totalItems = count($allItems);
            $perPage = $pageSize === 'all' ? $totalItems : (int) $pageSize;
            if ($perPage <= 0) {
                $perPage = max(1, $totalItems);
            }

            $totalPages = $pageSize === 'all' ? 1 : max(1, (int) ceil($totalItems / $perPage));
            $pageNumber = min($pageNumber, $totalPages);
            $offset = $pageSize === 'all' ? 0 : ($pageNumber - 1) * $perPage;
            $pageItems = $pageSize === 'all' ? $allItems : array_slice($allItems, $offset, $perPage);

            $view->render('missing_attributes', [
                'page' => $page,
                'title' => 'Attributübersicht',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'filters' => $filters,
                'items' => $pageItems,
                'attributeNameExport' => $attributeNameRepository->buildChatGptExport(),
                'pagination' => [
                    'current_page' => $pageNumber,
                    'per_page' => $pageSize === 'all' ? $totalItems : $perPage,
                    'page_size' => $pageSize,
                    'total_items' => $totalItems,
                    'total_pages' => $totalPages,
                    'from' => $totalItems === 0 ? 0 : $offset + 1,
                    'to' => $pageSize === 'all' ? $totalItems : min($offset + $perPage, $totalItems),
                    'allowed_page_sizes' => $allowedPageSizes,
                ],
            ]);
            break;

        case 'attribute-export-file':
            $export = $attributeNameRepository->buildChatGptFileExport();
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Length: ' . (string) strlen($export['content']));
            header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
            echo $export['content'];
            exit;

        case 'article-master-slave-export-download':
            $articleId = request_query('article_id');
            $export = $masterSlaveArticleExportService->buildExportForArticle($articleId);
            if ($export === null) {
                throw new RuntimeException('Für diesen Artikel steht kein Master/Slave-Export zur Verfügung.');
            }

            $filename = trim((string) ($export['master_article_number'] ?? 'masterartikel'));
            if ($filename === '') {
                $filename = 'masterartikel';
            }

            $json = (string) ($export['json'] ?? '{}');
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Length: ' . (string) strlen($json));
            header('Content-Disposition: attachment; filename="' . $filename . '.json"');
            echo $json;
            exit;

        case 'article-single-export-download':
            $articleId = request_query('article_id');
            $export = $singleArticleTranslationService->buildExportForArticle($articleId);
            if ($export === null) {
                throw new RuntimeException('Für diesen Artikel steht kein Einzelartikel-Export zur Verfügung.');
            }

            $filename = trim((string) ($export['article_number'] ?? 'einzelartikel'));
            if ($filename === '') {
                $filename = 'einzelartikel';
            }

            $json = (string) ($export['json'] ?? '{}');
            header('Content-Type: application/json; charset=UTF-8');
            header('Content-Length: ' . (string) strlen($json));
            header('Content-Disposition: attachment; filename="' . $filename . '.json"');
            echo $json;
            exit;

        case 'article-edit':
            $articleId = request_query('article_id');
            $language = request_query('language');
            $missingItem = $missingRepository->findMissingArticle($articleId, $language);
            $missingItems = $missingRepository->findMissingArticlesById($articleId);
            $translationsByLanguage = $articleRepository->findAllByArticleId($articleId);
            $masterSlaveExport = $masterSlaveArticleExportService->buildExportForArticle($articleId);
            $singleArticleExport = $singleArticleTranslationService->buildExportForArticle($articleId);

            if ($missingItem === null && $translationsByLanguage === []) {
                throw new RuntimeException(
                    $setupIssues !== []
                        ? 'Die Tracking-Tabellen für fehlende Artikelübersetzungen fehlen in der aktuell verbundenen Datenbank.'
                        : 'Eintrag für fehlende Artikelübersetzung nicht gefunden.'
                );
            }

            $translation = $articleRepository->findByArticleAndLanguage($articleId, $language);
            $baseItem = $articleRepository->findArticleBaseData($articleId);
            $overviewItem = $missingRepository->findArticleOverviewItem($articleId);
            $fallbackTranslation = $translation;
            if ($fallbackTranslation === null && $translationsByLanguage !== []) {
                $fallbackTranslation = reset($translationsByLanguage) ?: null;
            }

            $item = [
                'article_id' => (string) (
                    $overviewItem['article_id']
                    ?? $baseItem['article_id']
                    ?? $missingItem['article_id']
                    ?? $fallbackTranslation['artikel_id']
                    ?? $articleId
                ),
                'article_number' => (string) (
                    $overviewItem['article_number']
                    ?? $baseItem['article_number']
                    ?? $missingItem['article_number']
                    ?? $fallbackTranslation['article_number']
                    ?? ''
                ),
                'article_name' => (string) (
                    $overviewItem['article_name']
                    ?? $baseItem['article_name']
                    ?? $missingItem['article_name']
                    ?? $fallbackTranslation['article_name']
                    ?? ''
                ),
                'language' => (string) (
                    $missingItem['language']
                    ?? $overviewItem['edit_language']
                    ?? $baseItem['language']
                    ?? $fallbackTranslation['language']
                    ?? $language
                ),
                'status' => (string) ($missingItem['status'] ?? $overviewItem['overall_status'] ?? $baseItem['status'] ?? 'completed'),
                'detected_at' => (string) ($missingItem['detected_at'] ?? $overviewItem['detected_at'] ?? $baseItem['detected_at'] ?? ''),
                'last_checked_at' => (string) ($missingItem['last_checked_at'] ?? $overviewItem['last_checked_at'] ?? $baseItem['last_checked_at'] ?? ''),
                'is_master' => $overviewItem['is_master']
                    ?? $baseItem['is_master']
                    ?? $missingItem['is_master']
                    ?? $fallbackTranslation['is_master']
                    ?? false,
            ];

            if ((bool) ($overviewItem['exists_in_stage'] ?? false)) {
                $translationsByLanguage['de'] = array_merge(
                    $translationsByLanguage['de'] ?? [],
                    ['article_name' => (string) ($overviewItem['article_name'] ?? '')]
                );
            }

            $view->render('article_edit', [
                'page' => $page,
                'title' => 'Artikelübersetzung bearbeiten',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'item' => $item,
                'translation' => $translation,
                'translationsByLanguage' => $translationsByLanguage,
                'missingItemsByLanguage' => $missingItems,
                'supportedLanguages' => $supportedLanguages,
                'activeLanguage' => $language,
                'masterSlaveExport' => $masterSlaveExport,
                'singleArticleExport' => $singleArticleExport,
            ]);
            break;

        case 'settings':
            $view->render('settings', [
                'page' => $page,
                'title' => 'Settings',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'masterSlaveSettings' => $masterSlaveArticleExportService->getSettings(),
                'singleArticleSettings' => $singleArticleTranslationService->getSettings(),
            ]);
            break;

        case 'category-edit':
            $categoryId = request_query('category_id');
            $language = request_query('language');
            $missingItem = $missingRepository->findMissingCategory($categoryId, $language);
            $missingItems = $missingRepository->findMissingCategoriesById($categoryId);
            $translationsByLanguage = $categoryRepository->findAllByCategoryId($categoryId);

            if ($missingItem === null && $translationsByLanguage === []) {
                throw new RuntimeException(
                    $setupIssues !== []
                        ? 'Die Tracking-Tabellen für fehlende Kategorieübersetzungen fehlen in der aktuell verbundenen Datenbank.'
                        : 'Eintrag für fehlende Kategorieübersetzung nicht gefunden.'
                );
            }

            $translation = $categoryRepository->findByCategoryAndLanguage($categoryId, $language);
            $item = $missingItem ?? $categoryRepository->findCategoryBaseData($categoryId);

            $view->render('category_edit', [
                'page' => $page,
                'title' => 'Kategorieübersetzung bearbeiten',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'item' => $item,
                'translation' => $translation,
                'translationsByLanguage' => $translationsByLanguage,
                'missingItemsByLanguage' => $missingItems,
                'supportedLanguages' => $supportedLanguages,
                'activeLanguage' => $language,
            ]);
            break;

        case 'attribute-edit':
            $attributeId = request_query('id');
            $language = request_query('language');
            $translationsByLanguage = $attributeRepository->findAllById($attributeId);

            if ($translationsByLanguage === []) {
                throw new RuntimeException(
                    'Attributeintrag nicht gefunden.'
                );
            }

            $translation = $translationsByLanguage[$language] ?? null;
            $item = $attributeRepository->findBaseData($attributeId);

            $view->render('attribute_edit', [
                'page' => $page,
                'title' => 'Attributübersetzung bearbeiten',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'item' => $item,
                'translation' => $translation,
                'translationsByLanguage' => $translationsByLanguage,
                'supportedLanguages' => $supportedLanguages,
                'activeLanguage' => $language,
            ]);
            break;

        case 'dashboard':
        default:
            $language = request_query('language');
            $view->render('dashboard', [
                'page' => 'dashboard',
                'title' => 'Dashboard',
                'flash' => $flash,
                'setupIssues' => $setupIssues,
                'languages' => $languages,
                'selectedLanguage' => $language,
                'stats' => $missingRepository->getDashboardStats($language !== '' ? $language : null),
                'backupCount' => count($backupService->listBackups()),
            ]);
            break;
    }
} catch (Throwable $exception) {
    http_response_code(500);

    $view->render('error', [
        'page' => $page,
        'title' => 'Fehler',
        'flash' => $flash,
        'setupIssues' => $setupIssues,
        'exception' => $exception,
    ]);
}
