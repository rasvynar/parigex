# Parigex: instalasi

Prasyarat: Linux dengan Docker dan Docker Compose v2, port 2607/TCP terbuka, dan token GitHub (read-only) dari PT Jamparing Masagi.

## Pasang

```bash
tar xzf parigex-deploy.tar.gz
cd parigex-deploy
sudo bash install.sh
```

Skrip akan meminta token (tidak tampil di layar), lalu memasang semuanya. Setelah selesai, buka `http://IP-SERVER:2607` dan ikuti wizard install (buat admin). Lalu jalankan sekali:

```bash
chmod 600 data/.env
```

## Update

Ganti isi folder dengan `parigex-deploy.tar.gz` versi baru (file `.env`, `data/`, dan `db/` jangan dihapus), lalu:

```bash
sudo bash install.sh
```

Backup `data/` dan `db/` dulu sebelum update besar.

## Collector UniFi (opsional)

Pilih `y` saat ditanya oleh skrip, atau tambahkan `COMPOSE_PROFILES=collector` ke `.env` lalu jalankan ulang `install.sh`. Isi data controller di menu **Pengaturan UniFi** (admin).

## Data yang wajib dicadangkan

`data/` (termasuk `data/.env`) dan `db/`.

## Lisensi

Parigex adalah turunan LibreNMS dan berlisensi GPLv3, termasuk collector. Source setiap rilis tersedia atas permintaan lewat tag git yang sama dengan tag image. Lihat `NOTICE`.
