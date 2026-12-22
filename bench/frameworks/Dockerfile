# Built by run.sh from the root of the checkout.
FROM php:8.5-fpm

RUN apt-get update && apt-get install -y --no-install-recommends nginx unzip git util-linux libssl-dev libcurl4-openssl-dev \
    && docker-php-ext-install -j"$(nproc)" pcntl sockets \
    && (yes '' || true) | pecl install openswoole-26.2.0 \
    && docker-php-ext-enable openswoole --ini-name zz-openswoole.ini \
    && pecl install brotli-0.21.1 zstd && docker-php-ext-enable brotli zstd \
    && rm -rf /var/lib/apt/lists/* /tmp/pear
COPY --from=dunglas/mercure@sha256:c897b2a65b8069a0fdd1c2c6b28da3fc027bf161fa32caafb07ce77514d9d30b /usr/bin/caddy /usr/bin/mercure
COPY bench/frameworks/conf/mercure.Caddyfile /etc/mercure.Caddyfile
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY bench/frameworks/conf/php.ini /usr/local/etc/php/conf.d/zz-bench.ini
COPY bench/frameworks/conf/fpm.conf /usr/local/etc/php-fpm.conf
COPY bench/frameworks/conf/nginx.conf /etc/nginx/nginx.conf

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=production APP_DEBUG=false APP_KEY=base64:YmVuY2htYXJrLW9ubHktYmVuY2htYXJrLW9ubHktMTI= \
    SESSION_DRIVER=file CACHE_STORE=file LOG_CHANNEL=single QUEUE_CONNECTION=sync OCTANE_SERVER=swoole

# Dependencies first, so a change to php-via or an app does not install them again.
COPY composer.json composer.lock* /via/
RUN cd /via && composer install --no-dev --no-scripts --no-autoloader -q
WORKDIR /via/bench/frameworks
COPY bench/frameworks/apps apps
RUN for a in slim symfony laravel livewire; do (cd apps/$a && composer install --no-dev -o -q) || exit 1; done \
    && php apps/symfony/bin/console cache:warmup -q && BENCH_KERNEL=mercure php apps/symfony/bin/console cache:warmup -q \
    && for a in laravel livewire; do (cd apps/$a && php artisan config:cache -q && php artisan route:cache -q \
        && php artisan view:cache -q && php artisan event:cache -q) || exit 1; done
# Laravel keeps its sessions where the others do, in memory.
RUN for a in laravel livewire; do rm -rf apps/$a/storage/framework/sessions && ln -s /tmp/sessions apps/$a/storage/framework/sessions; done
COPY src /via/src
RUN cd /via && composer require twig/twig:^3.10 --no-interaction -q && composer dump-autoload --no-dev -o -q
COPY bench/frameworks/bench.php bench/frameworks/target.sh ./
ENTRYPOINT ["./target.sh"]
