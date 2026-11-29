<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/images/logo-reverse.png">
    <img src="public/images/logo.png" alt="Balise" width="340">
  </picture>
</p>

<h3 align="center">Ton coach santé IA, quelle que soit ta montre.<br>Gratuit et open source.</h3>

<p align="center">
  <a href="https://balise.pierrenogaro.com"><strong>Voir le site en ligne</strong></a> ·
  <a href="https://balise.pierrenogaro.com/tuto">Tutoriel</a> ·
  <a href="docs/deploiement.md">Déployer</a> ·
  <a href="CONTRIBUTING.md">Contribuer</a>
</p>

<p align="center">
  <img alt="Licence MIT" src="https://img.shields.io/badge/licence-MIT-blue">
  <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777bb4">
  <img alt="Symfony 8.1" src="https://img.shields.io/badge/Symfony-8.1-000000">
  <img alt="PostgreSQL 16" src="https://img.shields.io/badge/PostgreSQL-16-336791">
</p>

Balise transforme les données de ta montre (Suunto, Garmin, Polar, Coros, Amazfit, Huawei, WHOOP, Oura, Apple Watch…) en coach santé tout-en-un : sommeil, récupération, sport, musculation, nutrition, eau et habitudes du quotidien.

> 🌐 **Instance en ligne : [balise.pierrenogaro.com](https://balise.pierrenogaro.com)** (inscriptions sur invitation pour le moment). Tu peux aussi **héberger ta propre instance** : voir [Installation](#installation-de-production) et [`docs/deploiement.md`](docs/deploiement.md).

## 🎬 Le concept en 1 minute

[![Voir la vidéo : connecter sa montre à son coach en 4 étapes](public/videos/tuto-connexion-montre-poster.webp)](public/videos/tuto-connexion-montre.mp4)

_Clique sur l'image pour lancer la vidéo : de la montre au coach IA, en 4 étapes, grâce à Intervals.icu._

**Identité** : blanc neige, montagne, alpinisme, kaizen (« un pas après l'autre »). Photos réelles, vidéo d'ambiance, et un logo fourni par l'équipe (montagne + nom BALISE + barre terracotta) : il ne doit être ni redessiné ni généré par une IA. Le brief de design est dans [`docs/brief-design-chatgpt.md`](docs/brief-design-chatgpt.md).

## 📸 Aperçu

_Données de démonstration, aucune donnée réelle._

| | |
|---|---|
| ![Aujourd'hui](docs/screenshots/02-aujourdhui.jpg) | ![Eau et habitudes](docs/screenshots/03-eau-habitudes.jpg) |
| ![Habitudes](docs/screenshots/07-habitudes.jpg) | ![Nutrition et bilan d'énergie](docs/screenshots/04-nutrition.jpg) |
| ![Historique](docs/screenshots/05-historique.jpg) | ![Administration](docs/screenshots/06-administration.jpg) |

## Comment ça marche

Les marques gardent tes données dans leur écosystème (Suunto, par exemple, n'ouvre pas son API aux particuliers). [Intervals.icu](https://intervals.icu) est gratuit, se synchronise avec la plupart des montres et offre une API personnelle. Balise s'appuie dessus :

```
Montre → Intervals.icu → Balise (cache PostgreSQL) → Coach IA (Anthropic, OpenAI, Google Gemini ou Mistral, au choix)
```

Chaque utilisateur a **son compte** et **ses propres clés API** (Intervals.icu et le fournisseur d'IA de son choix), saisies dans *Réglages → Connexions* et stockées **chiffrées**.

## Fonctionnalités

| Écran | Ce qu'il fait |
|---|---|
| **Aujourd'hui** | Score de forme /100, verdict (feu vert / allure modérée / récupération), séance conseillée par règles, « conseil du jour » IA, **bilan du jour** (forme, récupération, séances et calories brûlées d'hier, repas d'hier avec macros et écart avec la dépense, eau), eau et habitudes du jour |
| **Récup** | Sommeil sur 28 nuits (cible personnalisable, 8 h par défaut), VFC et FC repos avec moyenne, tableau des 7 dernières nuits |
| **Sport** | Onglet **Outdoor** : volume hebdomadaire sur 8 semaines, totaux 7 jours avec tendance (durée, distance, dénivelé, séances, **calories brûlées**, charge), séances récentes, filtre par sport (trail, rando, vélo…). Onglet **Musculation** : séances (exercices, séries, durée, notes), routines relançables en un geste, séries rapides, 1RM estimé (Epley), progression. Onglet **Historique** du sport |
| **Nutrition** | Repas décrit ou photographié → estimation IA (kcal, macros), avec le **jour et l'heure** du repas (modifiables ensuite). Total du jour vs objectif et **bilan d'énergie** : mangé, brûlé en séances, dépense estimée (base + séances), écart. **Hydratation** : boutons rapides (verre, bouteille, gourde) ou quantité libre, objectif du jour calculé (33 ml par kg + 500 ml par heure de sport, bonus plafonné à 1,5 L) ou choisi dans les réglages |
| **Habitudes** | Une liste d'habitudes à cocher chaque jour, avec la **série de jours d'affilée** et les 7 derniers jours corrigeables. Catalogue de suggestions (sommeil, récupération, mental, mouvement, nutrition, hydratation) avec **pourquoi** et un **exemple** concret, habitudes personnalisées, et **conseils personnalisés de l'IA** qui croisent habitudes, sommeil, sport, repas et eau |
| **Coach** | Chat en streaming qui connaît ton profil, ton poids actuel, ton score, 14 j de santé, 21 j de séances (avec calories), tes séances de muscu, 7 jours d'alimentation et de dépense (repas d'hier et d'aujourd'hui avec l'heure), l'eau bue et tes habitudes avec leur série |
| **Historique** | Un historique par thème (Récup, Sport, Nutrition) et un **Historique total** : graphiques (sommeil, VFC, FC repos, charge, calories brûlées et mangées, eau, habitudes) puis le détail jour par jour sur 30, 60 ou 90 jours (dépliable). Les jours sans donnée sont indiqués, les valeurs absentes affichées « n/a » |
| **Réglages** | Profil, clés API (modifiables/supprimables), compte, export et suppression RGPD |
| **Administration** | `/admin`, réservée aux administrateurs : comptes, activité, suspension, journal, système (voir [plus bas](#administration)) |

### Poids utilisé

Balise n'utilise qu'**un seul poids actuel** : la dernière mesure de la montre (via Intervals.icu) si elle date de moins de 14 jours, sinon le poids saisi dans *Réglages → Profil*. La source est toujours affichée (Réglages et Nutrition). Beaucoup de montres n'envoient pas le poids (il faut une balance connectée) : « 0 / 28 jours » dans *Réglages → Connexions* est alors normal. Code : `src/Health/WeightResolver.php`.

### Score de forme

Moyenne pondérée, les composantes manquantes sont ignorées puis repondérées (jamais comptées comme 0) :

- Sommeil 35 % : score de la montre, sinon heures / objectif de sommeil × 100
- VFC 30 % : `50 + (VFC du jour / moyenne 28 j − 1) × 250`, borné 0–100
- FC repos 15 % : `60 + (moyenne 28 j − FC du jour) × 8`, borné 0–100
- Charge 20 % : ratio `charge 7 j / (charge 28 j / 4)`

Verdicts : ≥ 75 *Feu vert*, 55–74 *Allure modérée*, < 55 *Jour de récupération*. Code : `src/Scoring/`, tests : `tests/Scoring/`.

## Installation de production

Prérequis : un serveur avec Docker, un nom de domaine, un reverse proxy HTTPS (Nginx Proxy Manager, Cloudflare…).

**Guide complet, pas à pas (DNS, reverse proxy, sauvegardes, mises à jour) : [`docs/deploiement.md`](docs/deploiement.md).** En bref, avec le `compose.prod.yaml` du dépôt :

```bash
git clone https://github.com/pierrenogaro/balise.git && cd balise
cp .env.example .env.prod.local     # puis remplis APP_SECRET et POSTGRES_PASSWORD
docker compose -f compose.prod.yaml --env-file .env.prod.local up -d --build
```

Les migrations s'appliquent au démarrage. Crée ensuite ton compte sur la page d'inscription (ou mets `REGISTRATION_OPEN=0` et utilise `docker compose exec app php bin/console app:create-user ton@email.fr`).

Le service `worker` lance la synchronisation Intervals.icu toutes les 15 minutes et le bilan du jour à 7 h 30.

### Pour chaque utilisateur

Le tutoriel (vidéo d'1 minute avec le son + transcription en 4 étapes + guide par marque) est sur la **page d'accueil** (section « Prêt à connecter votre montre ? »), qui renvoie vers la page tutoriel complète `/tuto`. En bref :

1. Créer un compte Intervals.icu et y connecter sa montre (**pas via Strava** : il ne transmet que la date des séances).
2. Intervals.icu → *Paramètres → Paramètres développeur* → générer une clé API, noter l'ID athlète (`i123456`).
3. Créer une clé API chez le fournisseur d'IA de son choix (Anthropic, OpenAI, Google Gemini, Mistral) et fixer une limite de dépense.
4. Balise → *Réglages → Connexions* → coller les clés → *Tester*.

## Administration

Une interface d'administration **faite à la main** (aucune librairie) est disponible sur `/admin` pour les comptes qui ont le rôle `ROLE_ADMIN` :

- **Tableau de bord** : nombre d'utilisateurs, nouveaux, actifs aujourd'hui / 7 j / 30 j, comptes jamais connectés ou suspendus, connexions Intervals.icu et IA, erreurs de synchro, inscriptions par jour, volume de données.
- **Utilisateurs** : liste avec recherche (e-mail, prénom), tri, pagination ; fiche d'un compte (dernière connexion et activité, consentements, état de la synchro, **nombre** d'éléments par type) ; actions : suspendre/réactiver, nommer/retirer admin, supprimer (en retapant l'e-mail).
- **Journal** : qui a fait quoi dans l'administration. **Système** : versions, base de données, file de messages, dernière synchro.

**Confidentialité** : l'admin voit les comptes et l'activité, jamais le contenu de santé (mesures, repas, messages du coach) ni les clés API. Tests : `AdminTest`.

Nommer le premier administrateur (en ligne de commande, il n'y a pas d'autre porte d'entrée) :

```bash
php bin/console app:set-admin ton@email.fr            # donne le rôle
php bin/console app:set-admin ton@email.fr --revoke   # le retire
```

## Développement local

```bash
composer install
docker compose up -d database                      # PostgreSQL sur le port 5434
php bin/console doctrine:migrations:migrate -n
php bin/console app:create-user ton@email.fr       # mot de passe : 12 caractères minimum
php bin/console app:seed-demo                      # 90 jours de données fictives (efface les données du premier compte !)
php bin/console tailwind:build --watch &           # CSS
symfony server:start --no-tls                      # http://127.0.0.1:8000
php bin/phpunit                                    # tests
```

`APP_SECRET` doit être renseigné dans `.env.local`.

## Coûts

Tout est gratuit **sauf l'API d'IA**, facturée à l'usage par le fournisseur choisi sur la clé de chaque utilisateur : quelques euros par mois en usage perso. Il n'y a ni abonnement ni publicité.

## Vie privée et RGPD

Balise traite des **données de santé** (catégorie particulière, RGPD art. 9). Ce que le code met en place :

- **Consentement explicite** et séparé à l'inscription (cases non pré-cochées), date conservée comme preuve.
- **Accès / portabilité** : export JSON de toutes les données (*Réglages → Confidentialité*).
- **Rectification** : profil, e-mail, mot de passe et clés modifiables.
- **Effacement** : effacer uniquement les données de santé, ou **supprimer le compte** (mot de passe + confirmation). Suppression en cascade en base.
- **Clés API chiffrées** (libsodium, clé dérivée de `APP_SECRET`), jamais réaffichées ni envoyées au navigateur.
- **Aucun traceur** : seulement les cookies de session et « se souvenir de moi » (strictement nécessaires). Polices et vidéos hébergées en local, la vidéo du tutoriel ne se charge qu'au clic. Ton thème (clair/sombre) est mémorisé dans ton navigateur uniquement.
- **Données envoyées uniquement** à Intervals.icu (lecture) et au fournisseur d'IA choisi par l'utilisateur (réponses du coach), avec sa clé. Les photos de repas ne sont pas conservées.
- **Administration sans accès au contenu de santé** : l'administrateur voit les comptes et des nombres, jamais les données elles-mêmes. Ses actions sont journalisées.
- Chaque requête est filtrée par utilisateur (testé : `tests/Controller/AppFlowTest.php`).

> ⚠️ **À faire avant d'ouvrir au public** : les pages *Politique de confidentialité*, *CGU* et *Mentions légales* sont des **modèles de bonne foi, pas un conseil juridique**. Fais relire les textes, et vérifie avec la CNIL si ton usage exige des formalités (analyse d'impact, registre des traitements, DPO selon l'ampleur). Non couvert par le code : vérification d'e-mail et « mot de passe oublié » (nécessitent un serveur SMTP).

## Avertissement

Balise **n'est pas un dispositif médical**. Les scores, conseils et estimations nutritionnelles sont indicatifs et générés par une IA. En cas de douleur ou de symptôme inhabituel, consulte un professionnel de santé.

Projet indépendant, **non affilié** à Intervals.icu, aux fournisseurs d'IA ni aux marques de montres citées.

## Architecture

- **Symfony 8** (PHP 8.4), Doctrine, PostgreSQL, Twig, Turbo + Stimulus, Tailwind CSS v4 (AssetMapper, sans Node)
- Sécurité : sessions (formulaire de connexion, CSRF, limitation des tentatives, « se souvenir de moi »), `access_control` fermé par défaut, comptes suspendables (`UserChecker`)
- `src/Intervals/` client API · `src/Health/` synchro, snapshot, poids actuel, démo · `src/Scoring/` calculs purs · `src/Coach/` client d'IA multi-fournisseurs, prompts, contexte, analyse de repas · `src/History/` la « fiche du jour » (santé, sport, repas) · `src/Nutrition/` bilan d'énergie · `src/Hydration/` eau · `src/Habit/` habitudes, séries, catalogue · `src/Strength/` séances de musculation · `src/Admin/` statistiques d'administration · `src/Security/` chiffrement, accès aux clés, suivi d'activité · `src/Account/` export et effacement · `src/Chart/` graphiques SVG
- Pourquoi des sessions et pas de JWT ? Pour une app web rendue côté serveur, un cookie de session HttpOnly est plus sûr qu'un jeton stocké dans le navigateur. Un JWT (LexikJWTAuthenticationBundle) ne se justifie que pour une future app mobile ou une API publique.
- PWA : `public/manifest.webmanifest` + `public/sw.js` (ne met jamais en cache les pages ni les données).
- Design : jetons CSS dans `assets/styles/app.css` (thèmes clair et sombre, contrastes WCAG AA vérifiés), composants Twig dans `templates/components/`, icônes Lucide (Symfony UX Icons).
- Déploiement : [`deploy/ovh/`](deploy/ovh) + [`docs/deploiement.md`](docs/deploiement.md) (Docker, Nginx Proxy Manager, sans CI/CD).
- Médias : photos [Unsplash](https://unsplash.com) (WebP, hébergées en local) et vidéo [Pexels](https://www.pexels.com/video/aerial-footage-of-a-person-running-on-the-mountain-8241449/) du hero (chargée seulement sur grand écran, sans économie de données ni mouvement réduit). Crédits dans le pied de page.

## Feuille de route

- Bilan IA propre à chaque journée, avec une discussion enregistrée
- Modifier une série de musculation ou un repas après coup
- Vérification d'e-mail et réinitialisation du mot de passe (SMTP)
- Connexion OAuth Intervals.icu (plus de clé à copier)
- Candidature aux programmes partenaires des marques (Suunto, Garmin…) pour se passer d'intermédiaire
- Traductions (l'interface est en français, les textes sont isolés dans les templates)
- English README

## Contribuer

Voir [CONTRIBUTING.md](CONTRIBUTING.md). Licence [MIT](LICENSE).
