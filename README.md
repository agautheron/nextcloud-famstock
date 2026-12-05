# FamStock — inventaire familial pour Nextcloud

Application Nextcloud simple pour gérer le stock d'équipement de la famille :

- 👟 **Chaussures**
- 🚲 **Vélos**
- 🎿 **Skis de descente**
- 🥾 **Chaussures de ski**

Pour chaque article : nom / modèle, marque, **propriétaire** (membre de la famille), **taille / pointure**
(libellé adapté à la catégorie), **quantité**, **emplacement** (garage, cave…), **état** (neuf, bon, usé,
très usé, à donner / vendre), **date et prix d'achat**, notes et **une photo**.

L'interface est pensée pour le téléphone : on prend la photo directement avec l'appareil, la quantité se
règle avec des boutons −/+, et les propriétaires, marques et emplacements déjà saisis sont proposés
automatiquement. Onglets par catégorie, recherche, filtres par propriétaire et par état, **export CSV**
(compatible Excel / LibreOffice).

![FamStock](docs/screenshot.png)

<img src="docs/screenshot-mobile.png" alt="FamStock sur mobile" width="280">

Compatible **Nextcloud 28 à 35**, PHP 8.1+ (selon ce qu'accepte votre version de Nextcloud).

## Installation

```bash
cd /var/www/nextcloud/apps            # dossier apps de votre Nextcloud
git clone https://github.com/agautheron/nextcloud-famstock.git famstock
sudo -u www-data php ../occ app:enable famstock
```

Aucune étape de build : pas de Node, pas de `composer install` nécessaire en production.
L'application apparaît ensuite dans la barre du haut de Nextcloud.

Pour mettre à jour : `git pull` dans le dossier `apps/famstock`, puis `occ upgrade` si la version a changé.

## Qui voit l'inventaire ?

L'inventaire est **commun** : tous les utilisateurs voient et modifient les mêmes articles.
Pour le réserver à un groupe (par exemple « famille ») :

```bash
sudo -u www-data php occ group:add famille
sudo -u www-data php occ group:adduser famille lea
sudo -u www-data php occ config:app:set famstock allowed_group --value=famille
```

Les administrateurs gardent toujours l'accès. Pour supprimer la restriction :
`occ config:app:delete famstock allowed_group`.

## Photos

Les photos sont réduites dans le navigateur avant l'envoi, puis le serveur les normalise en JPEG
(1600 px max + vignette 400 px, orientation EXIF appliquée). Elles sont stockées dans les données de
l'application (`appdata_*/famstock/photos`), pas dans les fichiers des utilisateurs.
Formats acceptés : JPEG, PNG, WebP, GIF (les photos HEIC d'iPhone sont converties en JPEG par Safari
lors de l'envoi).

## API REST

Toutes les routes sont sous `/index.php/apps/famstock/api/items` (session Nextcloud + jeton CSRF,
ou authentification basique avec l'en-tête `OCS-APIRequest: true` sur les versions récentes de Nextcloud).

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/api/items?category=ski` | liste (filtre optionnel `shoes`, `bike`, `ski`, `ski_boots`) |
| POST | `/api/items` | création (JSON) |
| GET / PUT / DELETE | `/api/items/{id}` | lecture, modification partielle, suppression |
| POST | `/api/items/{id}/photo` | envoi de photo (`multipart/form-data`, champ `photo`) |
| GET | `/api/items/{id}/photo?size=thumb` | photo (`full` ou `thumb`) |
| DELETE | `/api/items/{id}/photo` | suppression de la photo |
| GET | `/api/items/export.csv` | export CSV |

## Développement

```bash
composer install
composer test:unit     # tests unitaires (sans serveur Nextcloud)
composer psalm         # analyse statique contre l'API publique de Nextcloud
composer cs:check      # style de code Nextcloud (composer cs:fix pour corriger)

# test de bout en bout contre un Nextcloud qui tourne :
tests/Integration/api-smoke.sh http://localhost:8080 admin admin
```

Structure : `lib/` (PHP : contrôleurs, services, base de données), `js/famstock.js` (interface,
JavaScript sans dépendance), `css/famstock.css`, `templates/`, `appinfo/`.

## Intégration continue

`.github/workflows/ci.yml` s'exécute à chaque push, à chaque pull request, et **chaque lundi** :

- **Matrice automatique** : `.github/scripts/nc_matrix.py` lit `min-version` / `max-version` dans
  `appinfo/info.xml`, liste les branches `stableNN` de Nextcloud et choisit pour chacune la version de PHP
  la plus récente qu'elle accepte (plus la plus ancienne PHP sur la plus ancienne version de Nextcloud).
- **Tests d'intégration** : pour chaque version supportée, un vrai serveur Nextcloud est installé
  (SQLite, plus MariaDB et PostgreSQL sur la version la plus récente), l'app est activée/désactivée puis
  toute l'API est testée (création, validation, photos, export, suppression).
- **Tests unitaires + Psalm** contre l'API publique (`nextcloud/ocp`) de chaque version.
- **Versions à venir** : les branches plus récentes que `max-version` et `master` sont testées à titre
  informatif. Lors du passage hebdomadaire, quand une nouvelle version de Nextcloud sort, une **issue est
  ouverte automatiquement** : « les tests passent, augmenter max-version » ou « incompatible ».
- **Dependabot** met à jour chaque semaine les GitHub Actions et les outils de développement Composer ;
  ses pull requests passent par la même CI.

Pour exiger une CI verte avant fusion, rendez le check **« All required checks »** obligatoire dans
*Settings → Branches* du dépôt.

## Licence

AGPL-3.0-or-later
