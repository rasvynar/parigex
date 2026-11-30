# Parigex: panduan instalasi

Panduan ini untuk memasang Parigex di server client memakai Docker Compose.
Data client (database, RRD, `.env`) disimpan di folder `db/` dan `data/`, di luar image, jadi update tidak menghapus data.

## Prasyarat

- Linux dengan Docker dan Docker Compose v2 (`docker compose version`).
- Port **2607/TCP** bisa diakses dari browser admin (buka di firewall kalau ada).
- Token GitHub (PAT classic, scope `read:packages` saja) dari PT Jamparing Masagi untuk menarik image private.

## 1. Siapkan folder

```bash
mkdir -p /opt/parigex-app && cd /opt/parigex-app
```

Salin `docker-compose.yml` dan `env.example` dari folder `deploy/` ke sini, lalu:

```bash
cp env.example .env
chmod 600 .env
```

`chmod 600` membuat `.env` hanya terbaca oleh pemiliknya, karena nanti berisi password database.

## 2. Isi password database

```bash
sed -i "s|^MYSQL_PASSWORD=.*|MYSQL_PASSWORD=$(openssl rand -hex 16)|; s|^MYSQL_ROOT_PASSWORD=.*|MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)|" .env
```

Perintah ini mengisi dua password dengan nilai acak tanpa menampilkannya di layar. Cek tanpa membuka isinya:

```bash
grep -c -E '^MYSQL_(ROOT_)?PASSWORD=.{32}$' .env   # harus 2
```

Sesuaikan juga `TZ`, `PUID`, `PGID` di `.env` kalau perlu (default `Asia/Jakarta`, 1000, 1000).

## 3. Login ke registry dan tarik image

Token jangan diketik di terminal atau chat. Masukkan lewat file sementara:

```bash
install -m 600 /dev/null /root/.ghcr_pat
nano /root/.ghcr_pat          # tempel token, simpan
docker login ghcr.io -u rasvynar --password-stdin < /root/.ghcr_pat
docker compose pull
shred -u /root/.ghcr_pat
docker logout ghcr.io
```

`--password-stdin` membaca token dari file sehingga tidak tersimpan di riwayat shell. Setelah `pull` selesai, file token dihapus aman (`shred`) dan sesi registry ditutup. Untuk update berikutnya, ulangi langkah ini.

## 4. Jalankan

```bash
docker compose up -d
docker compose ps
```

Tunggu sekitar 30 detik, lalu buka `http://IP-SERVER:2607` dan ikuti wizard install (buat admin).

## 5. Amankan setelah wizard

```bash
chmod 600 data/.env
```

File ini berisi `APP_KEY` dan password database. Dengan folder `data/` dan `db/`, itu data yang wajib dicadangkan.

## 6. Collector UniFi (opsional)

Collector menarik data AP dan client dari controller UniFi untuk halaman **Access Point**.

1. Tambahkan baris `COMPOSE_PROFILES=collector` ke `.env`.
2. Login registry seperti langkah 3, lalu `docker compose pull && docker compose up -d`.
3. Di Parigex (admin), buka **Pengaturan UniFi** dan isi data controller.

Collector berjalan sebagai `PUID:PGID` yang sama dengan Parigex supaya bisa membaca konfigurasi controller. Collector adalah bagian dari repo Parigex dan berlisensi GPLv3 juga.

## Update

```bash
cd /opt/parigex-app
# 1. ganti tag PARIGEX_IMAGE di .env ke versi baru
# 2. login registry (langkah 3), lalu:
docker compose pull && docker compose up -d
```

Backup `data/` dan `db/` dulu sebelum update besar.

## Lisensi

Parigex adalah turunan LibreNMS dan berlisensi GPLv3. Source code setiap rilis tersedia lewat tag git yang sesuai dengan tag image (contoh image `26.10.2-p1` berasal dari tag `26.10.2-p1`). Hubungi PT Jamparing Masagi untuk memintanya.
