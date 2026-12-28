# The application on every engine, for one version of PHP. No image is made when an engine gives another answer.
# The stage to build on: php84 or php85. A name holds no dot, which the security scan cannot parse.
ARG STAGE=php84

FROM php:8.4-fpm@sha256:5361cdab417e1b2b01e23634a5e093b12ad3a8c1fbcac4ee9e0e954fad2ba5d7 AS php84
FROM php:8.5-fpm@sha256:e4a0ce80fc551507e3cd4181d23bb29f6fcc7dd1e03421126abe57a5603320a2 AS php85

FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS installed
COPY . /bench
RUN /bench/src/install.sh

FROM ${STAGE}
RUN apt-get update && apt-get install --yes --no-install-recommends valgrind && rm -rf /var/lib/apt/lists/*
RUN mv /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini
COPY php.ini /usr/local/etc/php/conf.d/zz-bench.ini
COPY --from=installed /bench /bench
WORKDIR /bench
RUN for engine in engines/*/; do php src/prepare.php "$(basename "$engine")" || exit 1; done && php src/verify.php
