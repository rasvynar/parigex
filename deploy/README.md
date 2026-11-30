# Parigex: instalasi

Panduan ini untuk server baru (Ubuntu 22.04 / 24.04). Jalankan berurutan dari atas ke bawah.

Kebutuhan: akses internet, port **2607/TCP** bisa dibuka, dan **token GitHub read-only** dari PT Jamparing Masagi (untuk menarik image private).

## 1. Masuk sebagai root

```bash
sudo -i
```

## 2. Pasang paket dasar dan Docker

```bash
apt update
apt install -y git curl ca-certificates openssl docker.io docker-compose-v2
systemctl enable --now docker
```

Cek hasilnya:

```bash
docker --version
docker compose version
systemctl is-active docker
```

Harus tampil versi Docker, versi Compose v2, dan kata `active`.

Kalau `docker-compose-v2` tidak ditemukan, pasang Docker dengan skrip resmi sebagai gantinya:

```bash
curl -fsSL https://get.docker.com | sh
```

## 3. Firewall

Cek apakah firewall aktif:

```bash
ufw status
```

Kalau `inactive`, tidak ada yang perlu dilakukan. Kalau `active`:

```bash
ufw allow 2607/tcp
```

## 4. Ambil file instalasi

```bash
git clone --depth 1 --filter=blob:none --sparse https://github.com/rasvynar/parigex.git /opt/parigex-src
cd /opt/parigex-src
git sparse-checkout set deploy
cd deploy
ls -l
```

Harus tampil empat file: `README.md`, `docker-compose.yml`, `env.example`, `install.sh`.

## 5. Siapkan token

Buat token di GitHub: Settings, Developer settings, Personal access tokens, Tokens (classic). Pilih scope **`read:packages`** saja. Salin tokennya. Jangan kirim token lewat chat atau email.

## 6. Pasang

```bash
bash install.sh
```

Skrip akan:
- membuat `.env` dengan password database acak (izin 600),
- menanyakan apakah collector UniFi diaktifkan (jawab `y` kalau pakai UniFi),
- meminta token (ketikan tidak tampil di layar, itu normal),
- mengunduh image, menjalankan semuanya, lalu menghapus login registry.

## 7. Selesaikan di browser

Buka `http://IP-SERVER:2607` dan ikuti wizard install (buat akun admin). Setelah wizard selesai, jalankan sekali:

```bash
chmod 600 /opt/parigex-src/deploy/data/.env
```

## Update

```bash
cd /opt/parigex-src && git pull
cd deploy && bash install.sh
```

File `.env`, `data/`, dan `db/` tidak ditimpa. Backup `data/` dan `db/` dulu sebelum update besar.

## Collector UniFi (opsional)

Pilih `y` saat ditanya oleh skrip, atau tambahkan `COMPOSE_PROFILES=collector` ke `.env` lalu jalankan ulang `bash install.sh`. Isi data controller di menu **Pengaturan UniFi** (admin).

## Data yang wajib dicadangkan

Folder `data/` (termasuk `data/.env`) dan `db/` di dalam `/opt/parigex-src/deploy`.

## Lisensi

Parigex adalah turunan LibreNMS dan berlisensi GPLv3, termasuk collector. Source setiap rilis ada di repo ini, tag git sama dengan tag image. Lihat `NOTICE`.
