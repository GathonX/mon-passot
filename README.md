# Mont Passot — Nosy Be

Site du Mont Passot : site public en HTML, rendu par Laravel, avec une administration
pour modifier les contenus sans changer le design.

## Structure

- `front/` : le site public en HTML (pages, `Css/`, `Follio/`). Le design d'origine ne change pas ;
  les réglages ajoutés sont dans des fichiers à part (`Css/Curseur.css`, `Css/Telephone.css`, voir `HeadTags`).
  La langue choisie par le visiteur est gardée sur son appareil pour toutes les pages (`LanguageMemory`).
- `back/` : Laravel (pages, API, e-mails, base de données).

Laravel lit les pages de `front/` comme des vues : `front/Accueil.html` est servie à l'adresse `/Accueil.html`.

## Lancer en local

Première fois :

```bash
cd back
composer install
cp .env.example .env        # puis renseigner MAIL_PASSWORD
php artisan key:generate
php artisan migrate
```

Ensuite, depuis la racine :

```bash
./dev.sh                    # http://127.0.0.1:8000
```

## Administration

L'admin est sur `/admin` (http://127.0.0.1:8000/admin en local). Créer un compte, ou changer son mot de passe
(une fois connecté, « Mon compte » permet aussi de changer son nom, son adresse e-mail et son mot de passe) :

```bash
cd back
php artisan admin:create adresse@exemple.com --name="Prénom Nom"
```

Les modifications restent en brouillon jusqu'à « Publier » (bouton « Aperçu » pour les vérifier avant).
Sur le site public, l'administrateur connecté voit un bouton « Modifier » qui mène à l'écran de la page regardée
(`front/admin/js/site.js`) ; un visiteur ne télécharge que la vérification (`back/app/Support/AdminButton.php`).
« Historique et sauvegarde » garde l'état de chaque écran avant chaque publication ou annulation (50 par écran,
plus les points de restauration) pour revenir en arrière, et télécharge une copie du contenu (.zip).
Les textes ont une barre de style (gras, italique, couleur, « ne pas traduire », lien, alignement) ; à l'enregistrement,
seule cette mise en forme est gardée (`back/app/Support/Admin/RichText.php`), et seulement là où la page l'accepte
(pas de lien dans un menu, rien dans un titre animé : `TextContexts.php`).
« Visites du site » compte les pages vues, sans cookie ni adresse IP (`back/app/Support/Visits.php` : un petit script
ajouté avant `</body>` des pages publiées ; le pays vient du fuseau horaire de l'appareil). 2 ans sont gardés.
« Aide » et recherche : un champ sur le tableau de bord, le bouton « Rechercher » (ou Ctrl+K) et le bouton « ? » de
chaque écran. Les explications sont dans `back/config/admin_help.php` (un test vérifie que les noms entre « » existent à
l'écran) ; la recherche est dans `back/app/Support/Admin/AdminSearch.php` et mène au champ (`#/s/accueil/textes/clé:en`).
« Notifications » : la cloche de l'admin (nouveau message, e-mail qui n'a pas pu partir) et les adresses qui reçoivent
un e-mail à chaque message (1 à 5, choisies dans l'admin ; aucune : `MAIL_TO_ADDRESS`), avec un e-mail d'essai.
« Messages » a un dossier « Indésirables » : les messages suspects (`back/app/Support/SpamFilter.php`) y sont gardés, sans
e-mail ni notification, et l'admin peut les remettre avec les autres. Le visiteur ne voit aucune différence.
Quand un texte français change, les autres langues sont traduites automatiquement (MyMemory, gratuit) ;
réglage dans `back/.env` : `TRANSLATION_PROVIDER` (`mymemory`, `libretranslate` ou `none`) et
`MYMEMORY_EMAIL` (facultatif, quota plus grand). Seule la vraie traduction automatique est gardée, jamais les phrases
de la mémoire publique du service (sous-titres de films...).
L'écran « Traductions » montre toutes les traductions (textes des pages, circuits, produits) pour les corriger ou les
faire traduire, et la liste des mots jamais traduits (`back/app/Support/Admin/TranslationEntries.php`).

## Envoyer les changements

```bash
./deploy.sh "Message du commit"
```

Chaque envoi sur `develop` lance sur GitHub les tests, puis, s'ils passent, la mise en ligne sur Hostinger
(`.github/workflows/deploy.yml`) : mise à jour du code, des dépendances et de la base. Les contenus modifiés
dans l'admin, les images envoyées et le fichier `.env` du serveur ne sont jamais touchés.

## Mise en ligne sur Hostinger (une seule fois)

Le domaine est `montpassotnosybe.com` ; `u123456789` est l'identifiant SSH du compte Hostinger.
Le site n'a qu'une adresse : `https://montpassotnosybe.com` (la version `www.` et `http` y redirigent,
voir `back/public/.htaccess`). Activer le certificat SSL gratuit dans hPanel › Sécurité › SSL avant la mise en ligne.

**1. hPanel**
- Avancé › Configuration PHP : PHP **8.5** pour le domaine.
- Bases de données › MySQL : créer une base (noter son nom, l'utilisateur et le mot de passe).
- Avancé › Accès SSH : activer SSH (noter l'adresse IP, le port 65002 et l'identifiant).

**2. Clé SSH pour GitHub Actions** (sur votre ordinateur)

```bash
ssh-keygen -t ed25519 -f passot-deploy -N "" -C "github-actions-passot"
```

Ajouter le contenu de `passot-deploy.pub` dans hPanel › Avancé › Accès SSH › Clés SSH.

**3. Installer le site sur le serveur** (connecté en SSH)

```bash
cd ~/domains/montpassotnosybe.com
git clone -b develop https://github.com/GathonX/mon-passot.git passot
cd passot/back
cp .env.example .env
nano .env                   # valeurs de production : voir plus bas
PHP=/opt/alt/php85/usr/bin/php
$PHP "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction --no-scripts
$PHP artisan package:discover
$PHP artisan key:generate
$PHP artisan migrate --force
# Hostinger interdit « artisan storage:link » : on crée les liens à la main
ln -sfn ../storage/app/public public/storage
ln -sfn ../../front/Css public/Css
ln -sfn ../../front/Follio public/Follio
ln -sfn ../../front/admin public/admin
$PHP artisan admin:create adresse@exemple.com --name="Prénom Nom"
cd ~/domains/montpassotnosybe.com
mv public_html public_html.ancien          # l'ancien site est gardé de côté
ln -s passot/back/public public_html
```

Valeurs à changer dans `back/.env` sur le serveur :

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://montpassotnosybe.com
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=u123456789_passot
DB_USERNAME=u123456789_passot
DB_PASSWORD=le-mot-de-passe-de-la-base

MAIL_PASSWORD=le-mot-de-passe-de-la-boite-d-envoi
MAIL_TO_ADDRESS=l-adresse-qui-recoit-les-messages
```

**4. GitHub** (dépôt › Settings › Secrets and variables › Actions)
- Secret `HOSTINGER_SSH_KEY` : le contenu du fichier `passot-deploy` (la clé privée).
- Variables : `HOSTINGER_HOST` (adresse IP), `HOSTINGER_PORT` (65002), `HOSTINGER_USER` (u123456789),
  `HOSTINGER_PATH` (`/home/u123456789/domains/montpassotnosybe.com/passot`), `SITE_URL` (`https://montpassotnosybe.com`).

Ensuite, chaque `./deploy.sh` met le site à jour tout seul (onglet « Actions » du dépôt pour suivre).
