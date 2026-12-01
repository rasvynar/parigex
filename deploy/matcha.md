# Parigex: instalasi (image public, tanpa token)

Panduan ini untuk server baru (Ubuntu 22.04 / 24.04). Jalankan berurutan dari atas ke bawah.
Tidak perlu token GitHub. Versi dengan token ada di `README.md`.

Kebutuhan: akses internet dan port **2607/TCP** bisa dibuka.


## 0. Kalo miror lambat lakukan ini

```bash
cp /etc/apt/sources.list.d/ubuntu.sources /etc/apt/sources.list.d/ubuntu.sources.bak
sed -i 's|http://id.archive.ubuntu.com/ubuntu/|http://archive.ubuntu.com/ubuntu/|' /etc/apt/sources.list.d/ubuntu.sources
diff /etc/apt/sources.list.d/ubuntu.sources.bak /etc/apt/sources.list.d/ubuntu.sources
```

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
Kalau `docker-compose-v2` tidak ditemukan, pasang Docker dengan skrip resmi:

```bash
curl -fsSL https://get.docker.com | sh
```

## 3. Firewall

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

Harus tampil file `docker-compose.yml` dan `env.example` (plus `README.md`, `matcha.md`, `install.sh`).

## 5. Buat file .env dengan password acak

```bash
cp env.example .env
chmod 600 .env
sed -i "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=$(openssl rand -hex 16)|; s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)|" .env
grep -c -E '^MYSQL_(ROOT_)?PASSWORD=.{32}$' .env
```

Angka terakhir harus `2`. Sesuaikan `TZ`, `PUID`, `PGID` di `.env` kalau perlu (default `Asia/Jakarta`, 1000, 1000).

Kalau memakai UniFi, aktifkan collector (opsional):

```bash
echo 'COMPOSE_PROFILES=collector' >> .env
```

## 6. Jalankan

```bash
docker compose up -d
sleep 30
docker compose ps
```

Semua container harus `Up`.

## 7. Selesaikan di browser

Buka `http://IP-SERVER:2607` dan ikuti wizard install (buat akun admin). Setelah wizard selesai:

```bash
chmod 600 /opt/parigex-src/deploy/data/.env
```

## Update

```bash
cd /opt/parigex-src && git pull
cd deploy
docker compose pull
docker compose up -d
```

File `.env`, `data/`, dan `db/` tidak ditimpa. Backup `data/` dan `db/` dulu sebelum update besar.

## Collector UniFi

Aktifkan dengan `COMPOSE_PROFILES=collector` di `.env`, lalu `docker compose up -d`. Isi data controller di menu **Pengaturan UniFi** (admin).

## Data yang wajib dicadangkan

Folder `data/` (termasuk `data/.env`) dan `db/` di dalam `/opt/parigex-src/deploy`.

## Lisensi

Parigex adalah turunan LibreNMS dan berlisensi GPLv3, termasuk collector. Source setiap rilis ada di repo ini, tag git sama dengan tag image. Lihat `NOTICE`.
