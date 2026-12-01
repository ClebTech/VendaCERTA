# Imagem do PHP com Apache, usada pelo serviço "app" do docker-compose
FROM php:8.2-apache

# Extensão para o PHP conversar com o MySQL (PDO)
RUN docker-php-ext-install pdo_mysql

# O site é servido a partir da pasta /public do projeto
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Fuso horário de Brasília e acentos corretos
RUN echo "date.timezone=America/Sao_Paulo" > /usr/local/etc/php/conf.d/vendacerta.ini \
    && echo "default_charset=UTF-8" >> /usr/local/etc/php/conf.d/vendacerta.ini
