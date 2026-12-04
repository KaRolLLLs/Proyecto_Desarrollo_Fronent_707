FROM golang:1.25-alpine AS gost-builder

ARG GOST_VERSION=v3.2.5
RUN apk add --no-cache git \
    && git clone --depth 1 --branch ${GOST_VERSION} https://github.com/go-gost/gost.git /tmp/gost \
    && cd /tmp/gost \
    && CGO_ENABLED=0 go build -o /go/bin/gost ./cmd/gost \
    && rm -rf /tmp/gost

FROM php:8.4-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV PORT=10000

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates curl unzip libcurl4-openssl-dev libxml2-dev libzip-dev libonig-dev \
    && install -d -m 0755 /usr/share/keyrings \
    && . /etc/os-release \
    && curl -fsSL "https://pkgs.tailscale.com/stable/debian/${VERSION_CODENAME}.noarmor.gpg" \
        -o /usr/share/keyrings/tailscale-archive-keyring.gpg \
    && printf 'deb [signed-by=/usr/share/keyrings/tailscale-archive-keyring.gpg] https://pkgs.tailscale.com/stable/debian %s main\n' \
        "$VERSION_CODENAME" > /etc/apt/sources.list.d/tailscale.list \
    && apt-get update && apt-get install -y --no-install-recommends tailscale \
    && docker-php-ext-install -j"$(nproc)" bcmath curl mbstring opcache pcntl pdo_mysql xml zip \
    && a2enmod rewrite proxy proxy_http proxy_wstunnel headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=gost-builder /go/bin/gost /usr/local/bin/gost

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY . .

RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/framework/cache/data storage/framework/sessions \
       storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/start-container.sh /usr/local/bin/start-container
RUN chmod +x /usr/local/bin/start-container

EXPOSE 10000
CMD ["/usr/local/bin/start-container"]
