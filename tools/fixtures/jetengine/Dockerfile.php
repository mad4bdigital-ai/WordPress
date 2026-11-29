# Disposable PHP image used only by the network-disabled JetEngine fixtures.
# This reproduces the runtime capabilities of the locally validated image.
FROM wordpress:php8.5-fpm
RUN pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && php --ri redis | grep -F 'Redis Support => enabled'
