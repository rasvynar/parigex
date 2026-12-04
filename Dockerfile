FROM librenms/librenms:26.10.2

LABEL org.opencontainers.image.title="Parigex" \
      org.opencontainers.image.description="Fork LibreNMS dengan fitur custom" \
      org.opencontainers.image.source="https://github.com/rasvynar/parigex"

# Controller (baru + GlobeController) dan view (baru + yang diubah)
COPY --chown=librenms:librenms app/Http/Controllers/ /opt/librenms/app/Http/Controllers/
COPY --chown=librenms:librenms resources/views/ /opt/librenms/resources/views/
COPY --chown=librenms:librenms lang/en/ /opt/librenms/lang/en/

# File tunggal yang diubah atau ditambah
COPY --chown=librenms:librenms routes/web.php /opt/librenms/routes/web.php
COPY --chown=librenms:librenms includes/html/graphs/generic_data.inc.php /opt/librenms/includes/html/graphs/generic_data.inc.php
COPY --chown=librenms:librenms resources/definitions/config_definitions.json /opt/librenms/resources/definitions/config_definitions.json
COPY --chown=librenms:librenms scripts/bulk_worker.php /opt/librenms/scripts/bulk_worker.php

# Tema dan logo Parigex
COPY --chown=librenms:librenms html/images/parigex* /opt/librenms/html/images/
COPY --chown=librenms:librenms html/images/favicon-16x16.png html/images/favicon-32x32.png html/images/apple-touch-icon.png html/images/favicon.ico /opt/librenms/html/images/
COPY --chown=librenms:librenms html/images/favicon.ico /opt/librenms/html/favicon.ico

# Cache route bawaan image dibuat dari web.php upstream, hapus supaya route Parigex terbaca
RUN rm -f /opt/librenms/bootstrap/cache/routes-v7.php
