FROM php:8.3-apache-bookworm@sha256:e17c5a8006e8d155507c48655ea9a293cd7e5a17f4c5035f1e3e9bb9f5066af0

# Full release and SHA-256 from https://simplesamlphp.org/download/.
RUN set -eu; \
    archive=/tmp/simplesamlphp.tar.gz; \
    curl --fail --silent --show-error --location --retry 3 \
        --output "$archive" \
        https://github.com/simplesamlphp/simplesamlphp/releases/download/v2.5.6/simplesamlphp-2.5.6-full.tar.gz; \
    printf '%s  %s\n' b99ae702f1af5b0645e13ddecf11e7e9954e24988d30c4e34014327d81e55dc3 "$archive" | sha256sum --check; \
    mkdir -p /opt/simplesamlphp; \
    tar -xzf "$archive" --strip-components=1 --no-same-owner -C /opt/simplesamlphp; \
    rm "$archive"; \
    a2enmod ssl; \
    a2dissite 000-default; \
    install -d /var/www/cse722 /etc/cse722/simplesamlphp /srv/cse722/app \
        /run/cse722/tls /run/cse722/saml /run/cse722/metadata; \
    install -d -o www-data -g www-data -m 0700 /var/lib/cse722/sessions /var/cache/simplesamlphp

COPY deploy/apache/ports.conf /etc/apache2/ports.conf
COPY deploy/apache/common.conf /opt/cse722/apache/common.conf
COPY deploy/simplesamlphp/common.php /opt/cse722/simplesamlphp/common.php

ENV SIMPLESAMLPHP_CONFIG_DIR=/etc/cse722/simplesamlphp
EXPOSE 443
