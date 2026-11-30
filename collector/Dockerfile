FROM python:3.13-alpine

LABEL org.opencontainers.image.title="Parigex UniFi Collector" \
      org.opencontainers.image.source="https://github.com/rasvynar/parigex"

# tzdata supaya TZ dari compose (mis. Asia/Jakarta) berlaku untuk timestamp di log dan JSON
RUN apk add --no-cache tzdata

ENV PYTHONUNBUFFERED=1 \
    UNIFI_OUT=/data/unifi_clients.json \
    UNIFI_CONF=/data/unifi_config.json

WORKDIR /app
COPY unifi_collector.py .

# Jalan sebagai non-root: UID/GID diset dari compose (user: "${PUID}:${PGID}")
CMD ["python3", "unifi_collector.py", "15"]
