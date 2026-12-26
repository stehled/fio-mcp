FROM php:8.5-cli-alpine AS base
# icu-data-full carries the transliteration rules, without them names in foreign payments keep their diacritics
RUN apk add --no-cache icu-libs icu-data-full \
	&& apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev \
	&& docker-php-ext-install intl \
	&& apk del .build-deps

FROM base AS build
RUN apk add --no-cache unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json server.php ./
COPY src/ src/
RUN composer install --no-dev --no-progress --prefer-dist --classmap-authoritative && mkdir /data

FROM base AS stdio
COPY --from=build /app /app
COPY --from=build --chown=65532:65532 /data /data
# account cache and fingerprints of sent payments live in the temp directory, a volume keeps them between containers
ENV TMPDIR=/data
USER 65532:65532
WORKDIR /app
VOLUME ["/data"]
ENTRYPOINT ["php", "/app/server.php"]

FROM base AS gateway
RUN apk add --no-cache nodejs npm
WORKDIR /app/docker/supergateway
COPY docker/supergateway/package.json docker/supergateway/package-lock.json ./
RUN npm ci --omit=dev --ignore-scripts --no-audit --no-fund

# read-only server over Streamable HTTP: docker build --target http
FROM stdio AS http
USER root
RUN apk add --no-cache nodejs tini
COPY docker/http-server.php docker/http-entrypoint.sh /app/docker/
COPY --from=gateway /app/docker/supergateway /app/docker/supergateway
USER 65532:65532
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=15s --start-period=15s CMD ["wget", "-q", "-O", "/dev/null", "http://127.0.0.1:8000/healthz"]
ENTRYPOINT ["tini", "--", "sh", "/app/docker/http-entrypoint.sh"]

# the last stage is built by default
FROM stdio
