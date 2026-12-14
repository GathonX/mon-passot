#!/bin/bash
# Envoie les changements sur develop en une seule commande.
# GitHub Actions lance ensuite les tests puis la mise en ligne sur Hostinger (.github/workflows/deploy.yml).
set -e

message="${1:-Mise à jour}"

git add .
git commit -m "$message"
git push origin develop
