# BOCA SMS demo on Render (or any Docker host).
# Builds the demo Laravel app in /app/demo with the SMS module from /app/packages.
FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# Same folder layout as the repo, so the "../packages/boca/sms" path in demo/composer.json still works.
WORKDIR /app
COPY packages ./packages
COPY demo ./demo

WORKDIR /app/demo
RUN cp .env.example .env \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

COPY docker/start.sh /usr/local/bin/start.sh
# Remove Windows line endings in case the file was saved on Windows.
RUN sed -i 's/\r$//' /usr/local/bin/start.sh && chmod +x /usr/local/bin/start.sh

ENV PORT=10000
EXPOSE 10000
CMD ["/usr/local/bin/start.sh"]
