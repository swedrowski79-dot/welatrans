#!/bin/sh
set -u

echo "[entrypoint] Prüfe Datenbankschema ..."
php /var/www/html/scripts/setup-database.php || echo "[entrypoint] WARNUNG: Datenbank-Setup meldete einen Fehler. Apache startet trotzdem."

exec apache2-foreground
