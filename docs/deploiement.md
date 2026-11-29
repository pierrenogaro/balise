# Déployer Balise sur un serveur

Ce guide décrit le déploiement utilisé pour l'instance de Balise : un serveur Linux avec **Docker**, un reverse proxy **Nginx Proxy Manager** (HTTPS Let's Encrypt), et **aucune CI/CD** : l'image est construite directement sur le serveur à partir du code Git.

```
Internet ──► Nginx Proxy Manager (80/443, HTTPS)
                  │  réseau Docker « proxy »
                  ▼
             balise-app-1 (FrankenPHP, port 80) ──► balise-database-1 (PostgreSQL)
             balise-worker-1 (synchro Intervals.icu toutes les 15 min, bilan du jour à 7 h 30)
```

Les fichiers prêts à l'emploi sont dans [`deploy/ovh/`](../deploy/ovh) (aucun secret dedans).

## Prérequis

- Un serveur avec Docker + Docker Compose et Nginx Proxy Manager déjà en route, sur un réseau Docker externe nommé `proxy` (`docker network create proxy`).
- Un nom de domaine : un enregistrement DNS **A** `balise.example.com` → IP du serveur.
- Git sur le serveur.

## Première installation

```bash
# 1. Le code, dans /srv/balise/app
sudo mkdir -p /srv/balise/backups && sudo chown -R "$USER": /srv/balise && cd /srv/balise
git clone https://github.com/pierrenogaro/balise.git app

# 2. Les fichiers de déploiement
cp app/deploy/ovh/docker-compose.yml app/deploy/ovh/update.sh app/deploy/ovh/backup.sh .
chmod +x update.sh backup.sh

# 3. La configuration (secrets générés sur le serveur, jamais dans Git)
cp app/deploy/ovh/.env.example .env && chmod 600 .env
sed -i "s/^APP_SECRET=.*/APP_SECRET=$(openssl rand -hex 32)/; s/^POSTGRES_PASSWORD=.*/POSTGRES_PASSWORD=$(openssl rand -hex 24)/" .env
nano .env        # DEFAULT_URI, LEGAL_*, REGISTRATION_OPEN…

# 4. Construire et démarrer (les migrations s'appliquent au démarrage)
docker compose build app && docker compose up -d
docker compose ps                         # les 3 conteneurs doivent être « Up » (app : healthy)

# 5. Ton compte, puis le rôle administrateur
docker compose exec app php bin/console app:create-user ton@email.fr        # mot de passe : 12 caractères minimum
docker compose exec app php bin/console app:set-admin ton@email.fr
```

## Brancher le reverse proxy (Nginx Proxy Manager)

*Hosts → Proxy Hosts → Add Proxy Host* :

| Champ | Valeur |
|---|---|
| Domain Names | `balise.example.com` |
| Scheme / Forward Hostname / Port | `http` / `balise-app-1` / `80` |
| Block Common Exploits | activé |
| SSL → Certificate | *Request a new Certificate with Let's Encrypt* |
| Force SSL, HTTP/2 Support | activés |

> ℹ️ Selon la version de NPM, « Force SSL » et « HTTP/2 » peuvent ne pas être enregistrés au moment de la demande de certificat : rouvre le Proxy Host et vérifie (`curl -I http://balise.example.com` doit répondre `301` vers `https://`).

## Variables d'environnement

| Variable | Rôle |
|---|---|
| `APP_SECRET` | Secret de l'application. **Sert aussi à chiffrer les clés API des utilisateurs** : ne le change pas après la mise en service. |
| `POSTGRES_PASSWORD` | Mot de passe de la base. |
| `DEFAULT_URI` | URL publique de l'instance. |
| `REGISTRATION_OPEN` | `1` = inscriptions ouvertes, `0` = fermées (comptes créés en ligne de commande). |
| `LEGAL_*` | Éditeur et hébergeur affichés dans les mentions légales et la politique de confidentialité. |
| `ANTHROPIC_MODEL_COACH`, `ANTHROPIC_MODEL_MEAL` | Modèles par défaut (chaque utilisateur peut choisir le sien). |

## Mettre à jour

```bash
/srv/balise/update.sh      # git pull → reconstruit l'image → redémarre → migrations
```

Le site est indisponible quelques secondes pendant le redémarrage. Les migrations de base de données sont rejouées automatiquement ; elles doivent toujours passer sur une base vierge (test `FreshInstallTest`).

## Sauvegarde et restauration

`backup.sh` écrit un export SQL dans `/srv/balise/backups/` et garde 7 jours. Programme-le (ex. `crontab -e` en root) :

```cron
0 2 * * * bash /srv/balise/backup.sh >> /srv/balise/backups/backup.log 2>&1
```

Restaurer un export :

```bash
cd /srv/balise
docker compose exec -T database psql -U balise balise < backups/balisedb_AAAAMMJJ_HHMMSS.sql
```

> ⚠️ Les sauvegardes sont sur le même disque que la base : copie-les régulièrement ailleurs (autre serveur, stockage objet).

## Sécurité : à vérifier

- **Ne publie pas le port 81** de Nginx Proxy Manager sur Internet (Docker contourne `ufw`) : lie-le à `127.0.0.1:81` et accède-y par un tunnel SSH.
- **Relis les pages légales** (confidentialité, CGU, mentions) avant d'ouvrir les inscriptions (`REGISTRATION_OPEN=1`) : Balise traite des données de santé. Pour fermer l'instance, mets `REGISTRATION_OPEN=0` puis `docker compose up -d app`.
- **Pas de « mot de passe oublié »** (il faudrait un serveur SMTP) : pour réinitialiser un mot de passe, utilise `docker compose exec app php bin/console app:create-user email@exemple.fr` (il met à jour le compte existant).
- Mets le serveur à jour (`apt upgrade`, redémarrage après une mise à jour du noyau) et active `fail2ban`.
- Après la première connexion, **change ton mot de passe** (Réglages → Compte).
