# Mont Passot — Nosy Be

Site du Mont Passot : site public en HTML, rendu par Laravel, avec une administration
pour modifier les contenus sans changer le design.

## Structure

- `front/` : le site public en HTML (pages, `Css/`, `Follio/`). Le design d'origine ne change pas.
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

L'admin est sur `/admin` (http://127.0.0.1:8000/admin en local). Créer un compte, ou changer son mot de passe :

```bash
cd back
php artisan admin:create adresse@exemple.com --name="Prénom Nom"
```

Les modifications restent en brouillon jusqu'à « Publier » (bouton « Aperçu » pour les vérifier avant).
Quand un texte français change, les autres langues sont traduites automatiquement (MyMemory, gratuit) ;
réglage dans `back/.env` : `TRANSLATION_PROVIDER` (`mymemory`, `libretranslate` ou `none`) et
`MYMEMORY_EMAIL` (facultatif, quota plus grand).

## Envoyer les changements

```bash
./deploy.sh "Message du commit"
```
