#!/bin/bash
# Script de déploiement simplifié pour FavMasToKey

# Créer les répertoires nécessaires
mkdir -p includes css js images

# Définir les permissions
chmod 755 ./ ./includes ./css ./js ./images
chmod 644 ./*.php ./css/*.css ./js/*.js ./.htaccess

# Créer app_data.php
touch includes/app_data.php
chmod 666 includes/app_data.php

echo "Déploiement terminé avec succès!"