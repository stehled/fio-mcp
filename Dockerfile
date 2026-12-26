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

FROM base
COPY --from=build /app /app
COPY --from=build --chown=65532:65532 /data /data
# account cache and fingerprints of sent payments live in the temp directory, a volume keeps them between containers
ENV TMPDIR=/data
USER 65532:65532
WORKDIR /app
VOLUME ["/data"]
ENTRYPOINT ["php", "/app/server.php"]
