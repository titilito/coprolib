# Utilisation de l'image PHP avec Apache
FROM php:8.2-apache

# Activation des modules Apache nécessaires
RUN a2enmod rewrite

# Installation des extensions PHP (ajuste selon tes besoins)
RUN docker-php-ext-install pdo pdo_mysql

# Copie des fichiers du site dans le conteneur
COPY . /var/www/html/

# Définition des permissions correctes
RUN chown -R www-data:www-data /var/www/html

# Exposer le port 80
EXPOSE 80

# Lancement d'Apache en mode foreground
CMD ["apache2-foreground"]
