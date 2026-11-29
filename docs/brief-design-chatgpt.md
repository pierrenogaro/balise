# Brief à coller dans ChatGPT

> Document historique de la phase de design : il décrit l'état du projet à ce moment-là (l'app a depuis gagné les habitudes, l'eau, l'administration, etc.). La référence à jour est le [README](../README.md).

Tu es directeur artistique UI/UX senior, spécialisé dans les applications de sport outdoor (références : Strava, Komoot, WHOOP, TrainingPeaks, Oura). Je développe **Balise**, un coach santé IA pour sportifs outdoor. Un autre assistant (Claude Code) va coder le design : ta mission est de me rédiger **un seul prompt de design, précis et directement exécutable**, que je lui enverrai tel quel.

## 1. Le produit
- **Balise** : app web multi-utilisateurs (avec PWA installable) qui lit les données de la montre via Intervals.icu et donne un score de forme, des conseils de séance, un suivi du sommeil et de la récupération, du sport et de la musculation, de la nutrition (repas décrits ou photographiés) et un coach IA en chat.
- **Cible** : sportifs outdoor (trail, randonnée, alpinisme, musculation), pas forcément à l'aise avec la technique. Interface **en français**.
- **Écrans** : accueil publique (hero, tutoriel vidéo, fonctionnalités, montres compatibles, confiance/RGPD, FAQ, appel final), connexion, inscription, puis l'app : *Aujourd'hui* (score de forme /100, verdict, séance conseillée, 4 chiffres clés avec tendance), *Récup* (sommeil sur 28 nuits en barres, courbes VFC et FC repos), *Sport* (volume hebdomadaire empilé, totaux 7 jours, séances récentes) + onglet *Muscu* (journal, 1RM estimé, progression), *Nutrition*, *Coach* (chat en streaming), *Réglages* (profil, clés API, compte, export et suppression RGPD).

## 2. La direction artistique voulue (par moi)
- **Univers** : montagne, alpinisme, **kaizen** (progresser un tout petit peu chaque jour, « un pas après l'autre »), **blanc neige**. Premium, calme, précis, pro sport.
- **Pas « style IA »** : surtout pas de dégradés violets, de cartes toutes très arrondies, d'emojis, d'illustrations ou de logo générés, de verre dépoli, de textes génériques.
- **Logo** : un logo officiel est fourni par l'équipe (montagne + nom « BALISE » + barre terracotta, fichiers `public/images/logo.png` et `logo-reverse.png`). Ne pas le redessiner, le modifier ni en générer un autre ; pour le reste, pas d'illustration dessinée.
- **Inspirations observées et retenues** :
  - Strava : fond clair neutre, texte noir, un seul accent de couleur, coins peu arrondis (4–8 px), chiffres en ligne (petit libellé gris au-dessus, grosse valeur en dessous, séparateurs fins), navigation en petites capitales.
  - Komoot : photos et vidéo d'ambiance en plein cadre, formulaire de connexion très sobre et centré, ton chaleureux.
  - WHOOP / TrainingPeaks : grandes photos plein cadre, titres condensés en capitales, hiérarchie forte.

## 3. L'existant technique (à respecter)
- Symfony 8 + **Twig** + Stimulus + **Tailwind CSS v4** (AssetMapper, pas de Node, pas de React). Tout est du HTML rendu côté serveur.
- **Polices hébergées en local** : Barlow Condensed (chiffres, titres) et Inter (texte). **4 tailles de texte maximum** : 3,5 rem, 1,25 rem, 1 rem, 0,8125 rem.
- **Couleurs actuelles** (variables CSS, thèmes clair/sombre) : fond #fafafa, surface #fff, texte #1a1a1c, texte secondaire #666670, filet #e1e1e4, **accent rouge balise #d63a1d**, bleu glacier #2f6f93 (courbes, barres), vert « bon » #2a7650.
- **Icônes** : Lucide (licence ISC) via Symfony UX Icons, fichiers SVG servis en local. Trait 2 px.
- **Photos** (Unsplash, libres de droit, hébergées en local) : coureur sur crête herbeuse, randonneur sur sentier de crête, athlète de musculation, silhouette de coureuse au lever du soleil, randonneur en silhouette à l'aube, tente orange de nuit, cordée sur arête enneigée, refuge de montagne, grimpeur sur rochers.
- **Vidéos** : un tutoriel mp4 d'environ 1 minute (connecter la montre à Intervals.icu) ; une vidéo d'ambiance libre de droit (Pexels) d'un coureur en montagne, en boucle, muette, prévue pour le hero.
- **Contraintes** : accessibilité AA, cibles tactiles ≥ 44 px, focus visible, `prefers-reduced-motion` respecté, responsive de 360 px au desktop, barre d'onglets en bas sur mobile et en haut sur desktop, **aucune ressource externe** (pas de CDN, pas de police Google, pas de cookie tiers), vidéo YouTube éventuelle chargée seulement au clic, images légères (WebP/JPEG optimisés).

## 4. Problèmes à corriger (retours de l'utilisateur)
1. Doublon : une page d'accueil **et** une page tutoriel. Il ne doit y en avoir **qu'une** : l'accueil, qui contient le tutoriel vidéo.
2. Les pages **connexion / inscription** sont jugées « horribles ».
3. Le rendu n'est pas assez **montagne / alpinisme / kaizen / blanc neige**.
4. Il faut **plus d'images**, avec du **texte posé dessus**, **une par section** (ex. « Tout ton entraînement, au même endroit »), en variant les formats.
5. Le hero doit avoir une **vidéo d'ambiance** façon Komoot (quelqu'un court en montagne).

## 5. Ce que je te demande
Rédige **un seul prompt, en français**, que Claude Code pourra appliquer **sans me poser de questions**. Il doit contenir, avec des **valeurs précises** (hex, px/rem, ratios, noms de classes Tailwind quand c'est utile) :

1. **Design tokens** : palette « blanc neige » (clair) + variante sombre (rôle de chaque couleur, contrastes AA vérifiés), échelle typographique (tu peux proposer un ajustement des 4 tailles), rayons, bordures, ombres, espacements, grille et largeurs de conteneur.
2. **Iconographie** : bibliothèque conseillée (Lucide convient-elle ? sinon quelle alternative libre), taille et épaisseur de trait, **liste d'icônes par fonction et par écran**, règles d'usage (quand icône seule, quand avec texte).
3. **Photographie** : direction artistique (cadrage, lumière, traitement, voile de lisibilité derrière le texte, ratios par usage), **requêtes de recherche Unsplash/Pexels** pour chaque section, et règles de choix.
4. **Vidéo** : specs du hero en boucle (durée, résolution, poids cible, codec, ratio, point focal), image de repli (poster), comportement avec `prefers-reduced-motion` et sur mobile/données limitées ; placement et traitement du tutoriel vidéo sur l'accueil.
5. **Mise en page écran par écran** (wireframes en texte, version mobile **et** desktop) : accueil (ordre exact des sections, une image par section avec le texte dessus, variations de format), connexion, inscription, Aujourd'hui, Récup, Sport, Muscu, Nutrition, Coach, Réglages.
6. **Composants** : boutons, cartes, rangée de chiffres, onglets, navigation, formulaires, champs, états vide / chargement / erreur, bandeaux d'information.
7. **Micro-copy** : ton kaizen / alpinisme (titres, sous-titres, boutons, messages d'état), sans cliché ni jargon, rassurant (ce sont des données de santé).
8. **Micro-animations** discrètes et utiles (durées, courbes), toutes désactivées si `prefers-reduced-motion`.
9. **Critères d'acceptation vérifiables** et **checklist « anti look IA »** que Claude Code pourra cocher à la fin.

**Format de sortie** : en français, sections numérotées reprenant les points ci-dessus, aucune introduction ni conclusion, pas de code complet (seulement des valeurs et des noms de classes), pas de question pour moi. Si une information te manque, fais le choix le plus raisonnable et indique-le en une ligne.
