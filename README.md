# TranslationTool

Ein schlankes PHP-Webprojekt zur Verwaltung fehlender Artikel-, Kategorie- und Attributübersetzungen auf MySQL oder MariaDB.

## Funktionen

- Dashboard mit offenen und erledigten Übersetzungen
- Listen für fehlende Artikel-, Kategorie- und Attributübersetzungen
- Suche sowie Filter nach Sprache und Status
- Bearbeitungsseiten für Artikel-, Kategorie- und Attributübersetzungen
- Artikelbearbeitung inkl. Einleitungstext pro Sprache
- Export/Import-Overlay für Attribute, um Attributnamen als JSON-Batch für ChatGPT zu erzeugen und die Antwort aus einem JSON-Codeblock wieder einzuspielen
- Datei-Export und Datei-Import für komplette Attribut-Batches inklusive ChatGPT-Anweisung
- Master/Slave-JSON-Export und -Import auf Masterartikeln inklusive RAW-Kurzbeschreibung aus `stage_sync.raw_afs_articles`, technischem Datenimport pro Variante und global editierbaren Meta-Vorlagen mit Platzhaltern
- Eigene Settings-Seite für Artikel Translation Master/Slave mit ChatGPT-Prompt, Standard Meta Title und Standard Meta Description
- MySQL-kompatibles Speichern per PDO und `INSERT ... ON DUPLICATE KEY UPDATE`
- Statuslogik mit `missing`, `in_progress`, `done`, `ignored`

## Projektstruktur

```text
TranslationTool/
├── assets/
│   ├── css/
│   │   └── app.css
│   └── js/
├── classes/
│   ├── ArticleTranslationRepository.php
│   ├── AttributeTranslationRepository.php
│   ├── CategoryTranslationRepository.php
│   ├── Database.php
│   ├── MissingTranslationRepository.php
│   └── View.php
├── docker/
│   └── apache-vhost.conf
├── Dockerfile
├── docker-compose.yml
├── config/
│   ├── bootstrap.php
│   └── config.php
├── public/
│   ├── assets/
│   │   └── css/
│   │       └── app.css
│   └── index.php
├── templates/
│   ├── article_edit.php
│   ├── attribute_edit.php
│   ├── category_edit.php
│   ├── dashboard.php
│   ├── error.php
│   ├── layout.php
│   ├── missing_articles.php
│   ├── missing_attributes.php
│   └── missing_categories.php
├── README.md
└── schema.sql
```

## Einrichtung

1. PHP mit aktivierter `pdo_mysql`-Erweiterung installieren.
2. Die MySQL-Tabellen mit `schema.sql` anlegen.
3. Für Attribute wird die deutsche Vorbelegung aus `article_translations` gelesen. Übersetzt wird nur der Attributname, zentral textbasiert in `attribute_translations` mit `source_text`, `normalized_key` und den Sprachspalten `de`, `en`, `fr`, `nl`.
4. Die Datenbankverbindung in `config/config.php` anpassen:
   - `host`
   - `port`
   - `database`
   - `username`
   - `password`
5. Den Webserver so konfigurieren, dass `public/` das Webroot ist.

Alternativ kann alles über Umgebungsvariablen gesetzt werden:

- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- `DB_CHARSET`

## Start

- Browser-Startdatei: `public/index.php`
- Beispiel mit PHP-Entwicklungsserver:

```bash
php -S 127.0.0.1:8000 -t public
```

Dann im Browser aufrufen:

```text
http://127.0.0.1:8000/index.php
```

## Datenbank-Setup

Die Datenbank und Tabellen können per CLI-Script angelegt werden. Das Script nutzt dieselben `DB_*`-Umgebungsvariablen wie die Web-App und importiert anschließend `schema.sql`.

```bash
php scripts/setup-database.php
```

Im Docker-Container:

```bash
docker compose exec translationtool php scripts/setup-database.php
```

Das Script erstellt `DB_NAME`, falls die Datenbank noch nicht existiert. Bestehende Tabellen bleiben erhalten, weil `schema.sql` mit `CREATE TABLE IF NOT EXISTS` arbeitet.

## Master-Artikel einzeln als JSON verarbeiten

Fuer Master-Artikel gibt es ein CLI-Script, das bewusst Datei fuer Datei arbeitet:

```bash
php scripts/master-article-translations.php export-all
php scripts/master-article-translations.php import-dir
```

- `export-all` erstellt pro Master-Artikel genau eine JSON-Datei in `storage/master-slave-batch/`
- `import-dir` liest diese Dateien danach nacheinander einzeln ein und ruft fuer jede Datei separat den Master/Slave-Import auf
- es wird kein Sammel-JSON ueber mehrere Master-Artikel aufgebaut oder importiert

Optional kann ein anderes Verzeichnis uebergeben werden:

```bash
php scripts/master-article-translations.php export-all /pfad/zum/export
php scripts/master-article-translations.php import-dir /pfad/zum/import
```

## Docker

Container starten:

```bash
docker compose up --build
```

Für Datei-Importe ist im Docker-Image ein PHP-Upload-Limit von `32M` hinterlegt.

Die Anwendung ist dann unter folgendem Port erreichbar:

```text
http://0.0.0.0:8082
```

Der Docker-Container nutzt standardmäßig diese DB-Verbindung:

- Host: `mysql`
- Port: `3306`
- Datenbank: `afs_extras`
- Benutzer: `stage`

Wenn du andere Werte brauchst, passe sie in `docker-compose.yml` an.

## Hinweise

- Das Projekt verwendet absichtlich kein Framework.
- Alle SQL-Statements sind auf MySQL oder MariaDB ausgelegt.
- Upserts laufen über `INSERT ... ON DUPLICATE KEY UPDATE`.
- Bei einem `public/`-Webroot liegt die ausgelieferte CSS-Datei unter `public/assets/css/app.css`.
