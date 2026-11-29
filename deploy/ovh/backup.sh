#!/bin/bash
# Sauvegarde quotidienne de la base Balise (même principe que les autres projets : 7 jours gardés).
set -e
BACKUP_DIR=/srv/balise/backups
DATE=$(date +%Y%m%d_%H%M%S)
FILE=$BACKUP_DIR/balisedb_$DATE.sql

docker compose -f /srv/balise/docker-compose.yml exec -T database \
    pg_dump -U balise balise > "$FILE"
chmod 600 "$FILE"

find $BACKUP_DIR -name "balisedb_*.sql" -mtime +7 -delete

echo "Backup OK : $FILE"
