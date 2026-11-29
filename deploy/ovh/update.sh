#!/bin/bash
# Mise à jour de Balise : récupère le code depuis GitHub, reconstruit l'image, redémarre.
# Les migrations de base de données s'appliquent au démarrage du conteneur.
set -e
cd /srv/balise

echo "[1/3] Récupération du code..."
if [ -d app/.git ]; then
    git -C app pull --ff-only
else
    echo "  (app/ n'est pas un dépôt git : code laissé tel quel)"
fi

echo "[2/3] Reconstruction de l'image..."
docker compose build app

echo "[3/3] Redémarrage..."
docker compose up -d

echo ""
echo "Mise a jour terminee."
