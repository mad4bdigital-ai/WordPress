FROM php@sha256:50956f094e90a716d43bea28087d447555ad80510e386ab8c9c10d8c70d781a9
RUN apt-get update -qq && apt-get install -y --no-install-recommends libmemcached-dev libsasl2-dev zlib1g-dev && docker-php-ext-install mysqli && pecl install memcached-3.4.0 && docker-php-ext-enable memcached && rm -rf /var/lib/apt/lists/*
