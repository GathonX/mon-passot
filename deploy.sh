#!/bin/bash
# Envoie les changements sur develop en une seule commande.
# Le déploiement automatique vers Hostinger (GitHub Actions) sera ajouté à l'étape 6.
set -e

message="${1:-Mise à jour}"

git add .
git commit -m "$message"
git push origin develop
