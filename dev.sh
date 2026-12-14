#!/usr/bin/env bash
# Lance le site en local : http://127.0.0.1:8000
# Ctrl+C pour arrêter.
set -e
cd "$(dirname "$0")/back"

# Liens public/Css et public/Follio vers front/ (sans effet s'ils existent déjà)
php artisan storage:link >/dev/null 2>&1 || true

php artisan serve
