CREATE TABLE IF NOT EXISTS article_translations (
    id INT NOT NULL,
    artikel_id INT DEFAULT NULL,
    article_number VARCHAR(255) DEFAULT NULL,
    master_article_number VARCHAR(255) DEFAULT NULL,
    language VARCHAR(10) DEFAULT NULL,
    article_name VARCHAR(255) DEFAULT NULL,
    intro_text MEDIUMTEXT NULL,
    description MEDIUMTEXT NULL,
    technical_data_html MEDIUMTEXT NULL,
    attribute_name1 VARCHAR(255) DEFAULT NULL,
    attribute_name2 VARCHAR(255) DEFAULT NULL,
    attribute_name3 VARCHAR(255) DEFAULT NULL,
    attribute_name4 VARCHAR(255) DEFAULT NULL,
    attribute_value1 VARCHAR(255) DEFAULT NULL,
    attribute_value2 VARCHAR(255) DEFAULT NULL,
    attribute_value3 VARCHAR(255) DEFAULT NULL,
    attribute_value4 VARCHAR(255) DEFAULT NULL,
    meta_title VARCHAR(255) DEFAULT NULL,
    meta_description MEDIUMTEXT NULL,
    is_master TINYINT DEFAULT NULL,
    source_directory VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_afs_extras_article_translations_artikel_id (artikel_id),
    KEY idx_afs_extras_article_translations_language (language),
    KEY idx_afs_extras_article_translations_article_number (article_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS category_translations (
    id INT NOT NULL,
    warengruppen_id INT DEFAULT NULL,
    original_name VARCHAR(255) DEFAULT NULL,
    language VARCHAR(10) DEFAULT NULL,
    translated_name VARCHAR(255) DEFAULT NULL,
    description MEDIUMTEXT NULL,
    meta_description MEDIUMTEXT NULL,
    meta_title VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_afs_extras_category_translations_warengruppen_id (warengruppen_id),
    KEY idx_afs_extras_category_translations_language (language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS attribute_translations (
    id INT NOT NULL AUTO_INCREMENT,
    source_text VARCHAR(255) NOT NULL,
    normalized_key VARCHAR(255) NOT NULL,
    de VARCHAR(255) DEFAULT NULL,
    en VARCHAR(255) DEFAULT NULL,
    fr VARCHAR(255) DEFAULT NULL,
    nl VARCHAR(255) DEFAULT NULL,
    source_directory VARCHAR(255) DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_attribute_translations_normalized_key (normalized_key),
    KEY idx_attribute_translations_is_active (is_active),
    KEY idx_attribute_translations_source_text (source_text)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS attribute_name_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    attribute_name VARCHAR(255) NOT NULL,
    attribute_value VARCHAR(255) NOT NULL DEFAULT '',
    language VARCHAR(10) NOT NULL,
    translated_name VARCHAR(255) DEFAULT NULL,
    translated_value VARCHAR(255) DEFAULT NULL,
    is_auto_generated TINYINT NOT NULL DEFAULT 1,
    translation_source VARCHAR(50) NOT NULL DEFAULT 'afs_auto',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_afs_extras_attribute_name_translation (attribute_name, attribute_value, language),
    KEY idx_attribute_translations_language (language),
    KEY idx_attribute_translations_name (attribute_name, attribute_value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS missing_article_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id VARCHAR(255) NOT NULL,
    article_number VARCHAR(255) DEFAULT NULL,
    article_name TEXT NULL,
    language VARCHAR(10) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'missing',
    detected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_afs_extras_missing_article_translation (article_id, language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS missing_category_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id VARCHAR(255) NOT NULL,
    category_name TEXT NULL,
    language VARCHAR(10) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'missing',
    detected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_afs_extras_missing_category_translation (category_id, language)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS missing_attribute_translations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    article_id VARCHAR(255) NOT NULL,
    article_number VARCHAR(255) DEFAULT NULL,
    sort_order INT NOT NULL,
    attribute_name VARCHAR(255) DEFAULT NULL,
    attribute_value VARCHAR(255) DEFAULT NULL,
    source_directory VARCHAR(255) DEFAULT NULL,
    language VARCHAR(10) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'missing',
    detected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_afs_extras_missing_attribute_translation (article_id, sort_order, language),
    KEY idx_afs_extras_missing_attribute_translations_article_number (article_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(100) NOT NULL,
    setting_value MEDIUMTEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
