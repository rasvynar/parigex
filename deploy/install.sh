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
  echo "==> .env sudah ada, tidak ditimpa (hanya versi image yang disamakan)"
  chmod 600 .env
  img=$(grep '^PARIGEX_IMAGE=' env.example)
  sed -i "s|^PARIGEX_IMAGE=.*|${img}|" .env
fi

echo "==> Login ke registry (token tidak akan tampil)"
read -rsp "Token GitHub dari PT Jamparing Masagi: " TOKEN; echo
[ -n "$TOKEN" ] || die "Token kosong"
trap 'docker logout ghcr.io >/dev/null 2>&1 || true' EXIT
printf '%s' "$TOKEN" | docker login ghcr.io -u rasvynar --password-stdin >/dev/null || die "Login gagal, periksa token"
unset TOKEN

echo "==> Mengunduh image"
docker compose pull
docker logout ghcr.io >/dev/null 2>&1 || true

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
