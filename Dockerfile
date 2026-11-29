FROM php:8.2-apache

# Habilita módulos necessários para .htaccess e headers de segurança
RUN a2enmod rewrite headers

# Permite .htaccess em /var/www/html e desabilita listagem de diretórios
RUN printf '<Directory /var/www/html>\n\tOptions -Indexes +FollowSymLinks\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' \
    > /etc/apache2/conf-available/panel-allowoverride.conf \
    && a2enconf panel-allowoverride

# Configurações PHP recomendadas pelo painel (uploads até 5 MB + timezone)
RUN printf 'upload_max_filesize = 6M\npost_max_size = 6M\ndate.timezone = America/Sao_Paulo\ndisplay_errors = Off\nexpose_php = Off\n' \
    > /usr/local/etc/php/conf.d/panel.ini

WORKDIR /var/www/html
COPY . /var/www/html/

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]
