# Contribuer à Balise

Merci de ton intérêt ! Balise manipule des données de santé : la sécurité et le respect de la vie privée passent avant tout le reste.

## Mise en route

Voir la section « Développement local » du [README](README.md).

## Avant d'ouvrir une pull request

```bash
php bin/phpunit              # tous les tests doivent passer
php bin/console lint:twig templates
php bin/console lint:container
```

## Règles du projet

1. **Une donnée absente n'est jamais un zéro.** Un champ manquant vaut `null` et s'affiche « n/a ». Les calculs ignorent les composantes manquantes.
2. **Les calculs sont des fonctions pures** dans `src/Scoring/`, avec des tests unitaires. Toute modification d'une formule modifie aussi ses tests.
3. **Toute requête filtre par utilisateur.** Un utilisateur ne doit jamais pouvoir lire ou modifier les données d'un autre. Ajoute un test dans `tests/Controller/AppFlowTest.php` pour toute nouvelle route qui touche aux données.
4. **Toute route POST vérifie le jeton CSRF** (`requireCsrf()`).
5. **Les clés API ne sortent jamais du serveur** : elles sont chiffrées en base (`SecretBox`), jamais affichées, jamais journalisées.
6. **Aucun traceur, aucune ressource externe** (polices, scripts, mesure d'audience) sans discussion préalable.
7. **Accessibilité** : contraste AA, cibles tactiles de 44 px, focus visible, `prefers-reduced-motion` respecté, 4 tailles de texte maximum.
8. **Rien de médical.** Pas de diagnostic ni de promesse thérapeutique dans les textes ou les prompts.
9. **Les migrations doivent passer sur une base vierge** (test `FreshInstallTest`). Une migration qui ne marche qu'en dev, sur une base construite petit à petit, fait planter une nouvelle installation.
10. **L'administration ne montre jamais de contenu de santé** : seulement des comptes, des dates et des nombres (test `AdminTest`). Toute nouvelle page `/admin` garde cette règle.

## Signaler une faille

N'ouvre pas d'issue publique pour une faille de sécurité : contacte directement le mainteneur (adresse dans les mentions légales de l'instance).
