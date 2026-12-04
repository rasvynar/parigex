#!/usr/bin/env bash
# Installer dan updater Parigex. Aman dijalankan ulang: .env dan data tidak ditimpa.
set -euo pipefail
cd "$(dirname "$0")"

die() { echo "ERROR: $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Jalankan sebagai root: sudo bash install.sh"
command -v docker >/dev/null 2>&1 || die "Docker belum terpasang"
docker compose version >/dev/null 2>&1 || die "Docker Compose v2 belum terpasang"
command -v openssl >/dev/null 2>&1 || die "openssl belum terpasang"
[ -f docker-compose.yml ] && [ -f env.example ] || die "docker-compose.yml dan env.example harus ada di folder ini"

if [ ! -f .env ]; then
  echo "==> Membuat .env dengan password acak"
  cp env.example .env
  chmod 600 .env
  sed -i "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=$(openssl rand -hex 16)|; s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)|" .env
  read -rp "Aktifkan collector UniFi untuk halaman Access Point? [y/N] " ans
  case "$ans" in [yY]*) echo "COMPOSE_PROFILES=collector" >> .env ;; esac
else
  echo "==> .env sudah ada, tidak ditimpa"
  chmod 600 .env
fi

echo "==> Mengunduh image"
docker compose pull

echo "==> Menjalankan Parigex"
docker compose up -d

if command -v curl >/dev/null 2>&1; then
  echo "==> Menunggu aplikasi siap (maks 2,5 menit)"
  for _ in $(seq 1 30); do
    code=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:2607/login || true)
    [ "$code" = "200" ] && break
    sleep 5
  done
fi

docker compose ps
ip=$(hostname -I 2>/dev/null | awk '{print $1}')
echo
echo "Selesai. Buka http://${ip:-IP-SERVER}:2607 lalu ikuti wizard install."
echo "Setelah wizard selesai, jalankan: chmod 600 data/.env"
