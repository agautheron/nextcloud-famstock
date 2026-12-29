# Stock — inventaire familial pour Nextcloud

Application Nextcloud simple pour gérer le stock d'équipement de la famille. Catégories par défaut :

- 👟 **Chaussures**
- 🚲 **Vélos**
- 🎿 **Skis de descente**
- 🥾 **Chaussures de ski**
- 📚 **Livres**
- 📦 **Autre** : reçoit les articles importés dont la catégorie est inconnue ; on peut la renommer mais
  pas la supprimer.

Chaque membre de la famille peut en **ajouter d'autres** (rollers, trottinettes, casques…) avec le
bouton **+** des onglets, depuis le web ou l'application Android. Renommer, réordonner ou supprimer une
catégorie reste réservé aux administrateurs (*Paramètres d'administration → Stock*).

Pour chaque article : nom / modèle, marque, **propriétaire** (membre de la famille), **taille / pointure**
(libellé adapté à la catégorie), **quantité**, **emplacement** (garage, cave…), **état** (neuf, bon, usé,
très usé, à donner / vendre), **date et prix d'achat**, notes et **une photo**.

**Informations supplémentaires par catégorie** : chaque catégorie peut avoir ses propres champs
(texte, nombre, date, oui / non, **liste de choix**), par exemple « Numéro de cadre » et « Date de
révision » pour les vélos, « Longueur (cm) » et « Réglage des fixations » pour les skis. Les chaussures
ont d'office un **Type** (Sport, Ville, Randonnée, Plage) et une **Saison** (Été, Hiver, Mi-saison,
Toutes saisons), les livres un **Type** (Roman, Livre de poche, Roman graphique, Bande dessinée, Manga,
Jeunesse, Documentaire) ; ces listes se modifient avec le bouton *Champs* de l'administration ou,
pour un administrateur, dans l'application Android. Dans un onglet, chaque liste de choix devient un filtre.

**Prêts et emprunts** : on note à qui un article est **prêté** (ou de qui il est **emprunté**), depuis
quand, la date de retour prévue et un contact facultatif ; les noms déjà saisis sont proposés. Un
filtre montre les articles prêtés, empruntés, **en retard** ou rendus, chaque fiche garde
l'**historique des prêts**, et la personne qui a enregistré un prêt reçoit une **notification
Nextcloud** quand la date de retour est dépassée (tâche de fond toutes les 6 h ; nécessite l'app
*Notifications* et un cron Nextcloud). Un objet emprunté puis rendu est masqué de la liste par défaut.

L'interface est pensée pour le téléphone : on prend la photo directement avec l'appareil, la quantité se
règle avec des boutons −/+, et les propriétaires, marques et emplacements déjà saisis sont proposés
automatiquement. Onglets par catégorie, recherche, filtres par propriétaire et par état, affichage en
**cartes ou en liste** (tableau compact) avec **tri** par nom, propriétaire, taille, catégorie,
emplacement, état, date d'achat, prix ou dernière modification (croissant ou décroissant, mémorisé sur
l'appareil), **export CSV** (compatible Excel / LibreOffice), **import** depuis un tableur, **étiquettes QR** à imprimer et coller sur les skis ou les boîtes à
chaussures : les scanner ouvre directement la fiche de l'article.

**Import depuis un tableur** (bouton *Importer*) : fichier CSV, Excel (.xlsx) ou LibreOffice (.ods),
une ligne d'en-tête puis un article par ligne. Les colonnes sont reconnues d'après leur nom (en français
ou en anglais, les mêmes que l'export CSV, y compris les champs supplémentaires) et peuvent être
réaffectées ; un **aperçu** signale les erreurs ligne par ligne avant d'importer. Les dates (`2025-12-06`,
`06/12/2025` ou cellules date), les prix (`12,50 €`) et les états (« Neuf », « Usé »…) sont convertis ;
une catégorie inconnue va dans **Autre**. L'import ajoute toujours de nouveaux articles, il ne modifie
jamais les existants (2000 lignes au plus par fichier).

Interface en **anglais et en français** (selon la langue de l'utilisateur). Une application Android
(**Nextcloud Stock** : hors ligne, plusieurs comptes, scan des étiquettes) est disponible dans
[nextcloud-famstock-android](https://github.com/agautheron/nextcloud-famstock-android).

![Stock](docs/screenshot.png)

<img src="docs/screenshot-mobile.png" alt="Stock sur mobile" width="280">

![Vue liste triable, filtres Type et Saison](docs/screenshot-list.png)

![Champs supplémentaires et prêt en retard](docs/screenshot-loan.png)

![Administration des catégories](docs/screenshot-admin.png)

L'app s'appelait auparavant *FamStock* ; son identifiant technique reste `famstock` (dossier
`custom_apps/famstock`, commandes `occ app:enable famstock`, URL et API inchangées).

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

## Administration

*Paramètres d'administration → Stock* (ou le bouton ⚙️ dans l'app pour un administrateur) :

- **Catégories** : nom, icône (emoji), libellé de la taille (« Pointure EU », « Longueur (cm) »…) et
  exemple, ordre des onglets, **champs supplémentaires** (bouton *Champs*). Une catégorie ne peut être
  supprimée que si elle est vide ; retirer un champ le masque sans effacer les valeurs déjà saisies. Les
  catégories par défaut sont créées à l'installation dans la langue du serveur (`default_language`).
- **Qui voit l'inventaire ?** L'inventaire est **commun** : tous les utilisateurs voient et modifient
  les mêmes articles. On peut le réserver à un groupe (par exemple « famille ») ; les administrateurs
  gardent toujours l'accès.

En ligne de commande, l'équivalent du groupe autorisé :

```bash
sudo -u www-data php occ config:app:set famstock allowed_group --value=famille
sudo -u www-data php occ config:app:delete famstock allowed_group   # retirer la restriction
```

## Photos

Les photos sont réduites dans le navigateur avant l'envoi, puis le serveur les normalise en JPEG
(1600 px max + vignette 400 px, orientation EXIF appliquée). Elles sont stockées dans les données de
l'application (`appdata_*/famstock/photos`), pas dans les fichiers des utilisateurs.
Formats acceptés : JPEG, PNG, WebP, GIF (les photos HEIC d'iPhone sont converties en JPEG par Safari
lors de l'envoi).

## API

### API OCS (applications mobiles, scripts)

Base : `/ocs/v2.php/apps/famstock/api/v1`, authentification basique (de préférence un
**mot de passe d'application**), en-têtes `OCS-APIRequest: true` et `Accept: application/json`.

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/categories` | catégories (clé, nom, icône, libellé de taille, `fields`) |
| POST | `/categories` | création d'une catégorie par un utilisateur (`name`, `icon`, `sizeLabel`, `sizeHint`, `fields`) |
| PUT | `/categories/{id}` | modification partielle d'une catégorie, réservée aux administrateurs (depuis la 1.4) ; `fields` remplace toute la liste, renvoyer la `key` des champs conservés |
| GET | `/items?since=<serverTime>` | synchro : `items`, `deleted` (ids supprimés), `categories`, `features`, `serverTime`, `full` |
| POST | `/items` | création (JSON) |
| GET / PUT / DELETE | `/items/{id}` | lecture, modification partielle, suppression |
| POST / GET / DELETE | `/items/{id}/photo` | photo (`multipart/form-data`, champ `photo` ; `?size=thumb`) |

**Synchro hors ligne** : sans `since`, tout est renvoyé (`full: true`). Le client garde `serverTime`
et le renvoie comme `since` la fois suivante pour ne recevoir que les changements et les suppressions.
Chaque article a une `revision` ; en envoyant `baseRevision` (corps JSON pour PUT, paramètre pour
DELETE), le serveur répond **409** avec `current` (la version actuelle) si l'article a été modifié
entre-temps. La capability `famstock` (`/ocs/v2.php/cloud/capabilities`) indique que l'app est
installée, la version de l'API, les fonctions disponibles (`features` : `create-categories`, `fields`,
`loans` depuis la 1.2, `edit-categories` pour les administrateurs depuis la 1.4) et si l'utilisateur y a accès.

Depuis la 1.2, un article contient aussi `extra` (objet `clé du champ → valeur texte`, `"1"` pour oui)
et `loans` (historique complet, du plus ancien au plus récent) :

```json
{"id": "a1b2c3", "direction": "lent", "person": "Paul", "contact": "06…", "start": "2026-11-01",
 "due": "2026-11-15", "returned": null, "notes": "", "by": "lea"}
```

`direction` vaut `lent` (prêté) ou `borrowed` (emprunté) ; un seul prêt peut être en cours
(`returned` à `null`). Le client renvoie la liste entière ; `by` (qui recevra le rappel) est fixé par
le serveur. Les catégories ont `fields` : `[{"key": "frame", "label": "Numéro de cadre", "type": "text"}]`
avec `type` parmi `text`, `number`, `date`, `bool`.

```bash
curl -u lea:MOT-DE-PASSE-APP -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
  https://cloud.example.org/ocs/v2.php/apps/famstock/api/v1/items
```

### API web

Utilisée par l'interface (session Nextcloud + jeton CSRF) sous `/index.php/apps/famstock/api/items`,
mêmes routes que ci-dessus, plus `GET /api/items/export.csv`, `POST /api/items/import/read` (fichier
`file` → colonnes, lignes et correspondance proposée) et `POST /api/items/import` (`rows`, `mapping`,
`dryRun`). Gestion des catégories (administrateurs) :
`/index.php/apps/famstock/admin/categories`.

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
JavaScript sans dépendance) et `js/famstock-admin.js` (page d'administration), `css/`, `templates/`,
`appinfo/`, `l10n/` (traductions générées).

### Traductions

Les textes sont écrits en anglais dans le code (`$l->t()` en PHP, `t()` en JavaScript) ; les
traductions françaises sont dans `tools/l10n_fr.py`. Après avoir modifié un texte :

```bash
python3 tools/l10n.py           # régénère l10n/fr.json et l10n/fr.js
python3 tools/l10n.py --check   # (CI) échoue si une chaîne n'est pas traduite
```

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

## Publication sur le store Nextcloud

Pousser un tag `vX.Y.Z` correspondant à `<version>` de `appinfo/info.xml` déclenche
`.github/workflows/release.yml` : archive `famstock.tar.gz` (`tools/package.sh`), release GitHub
avec les notes de `CHANGELOG.md`, puis signature et publication sur
[apps.nextcloud.com](https://apps.nextcloud.com).

Étapes à faire **une seule fois** (elles demandent votre compte) :

1. Rendre le dépôt GitHub **public** (le store télécharge l'archive depuis la release).
2. Générer la clé et la demande de certificat :
   ```bash
   openssl req -nodes -newkey rsa:4096 -keyout famstock.key -out famstock.csr -subj "/CN=famstock"
   ```
   puis ouvrir une pull request avec `famstock.csr` sur
   [nextcloud/app-certificate-requests](https://github.com/nextcloud/app-certificate-requests).
3. Une fois le certificat `famstock.crt` reçu, **enregistrer l'app** sur
   [apps.nextcloud.com/developer/apps/new](https://apps.nextcloud.com/developer/apps/new) (certificat +
   signature de l'identifiant : `echo -n "famstock" | openssl dgst -sha512 -sign famstock.key | openssl base64`).
4. Dans *Settings → Secrets and variables → Actions* du dépôt, ajouter `APP_PRIVATE_KEY` (contenu de
   `famstock.key`) et `APPSTORE_TOKEN` (jeton API de votre compte apps.nextcloud.com).
5. Publier : mettre à jour `CHANGELOG.md`, puis `git tag v1.1.0 && git push origin v1.1.0`.

Ne commitez jamais `famstock.key`.

## Usage de l'IA

La majeure partie du code de cette application a été écrite avec un assistant d'IA (Claude, d'Anthropic).

*AI disclosure: most of the code of this app was written with an AI assistant (Claude, by Anthropic).*

## Licence

AGPL-3.0-or-later
