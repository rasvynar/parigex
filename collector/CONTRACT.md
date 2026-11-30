# Kontrak data: collector dan Parigex

Collector (folder collector/ di repo Parigex, GPLv3) berjalan sebagai program terpisah dari aplikasi web Parigex (fork LibreNMS, GPLv3). Keduanya hanya bertukar dua file JSON di volume yang sama (`./data` di host, `/data` di container).

| File | Ditulis oleh | Dibaca oleh |
|------|--------------|-------------|
| `unifi_config.json` | Parigex (halaman Pengaturan UniFi) | collector |
| `unifi_clients.json` | collector | Parigex (halaman Access Point, Ping/Traceroute) |

## unifi_config.json

    {"controllers": [
      {"id": "c1", "name": "Kantor", "url": "https://host:8443", "user": "...", "pass": "...",
       "site": "default", "verify_tls": false, "enabled": true}
    ]}

- `enabled`: default true; controller dengan false dilewati.
- `verify_tls`: boolean. false berarti sertifikat controller tidak diperiksa (umum untuk sertifikat self-signed).
- Berisi kredensial teks biasa. Parigex menulisnya dengan izin 0600, jadi collector harus jalan sebagai UID:GID yang sama dengan container Parigex (`PUID:PGID`).
- Format lama (satu controller, tanpa key `controllers`) masih dibaca sebagai controller `c1`.
- File belum ada berarti belum ada controller. Collector tetap menulis `unifi_clients.json` dengan daftar kosong.

## unifi_clients.json

    {
      "updated": "2026-11-30T14:05:11+07:00",
      "controllers": [{"id": "c1", "name": "Kantor", "src": "gui", "user": "...", "url": "...",
                       "site": "default", "ok": true, "stale": false, "error": null,
                       "aps": 3, "clients": 41}],
      "aps": [{"name": "AP-Lobby", "mac": "...", "ip": "...", "clients": 12, "controller": "Kantor",
               "download_bps": 0, "upload_bps": 0, "total_bps": 0}],
      "clients": [{"hostname": "...", "ip": "...", "mac": "...", "user": "", "ap_mac": "...",
                   "controller": "Kantor", "download_bps": 0, "upload_bps": 0, "total_bps": 0}]
    }

- `updated`: ISO 8601 dengan offset zona waktu container (diatur lewat `TZ`).
- `controllers[]`: status tiap controller pada putaran terakhir. `stale` true berarti putaran ini gagal dan data yang tampil adalah hasil sukses terakhir yang disimpan di memori collector (hilang saat restart). `error` berisi teks maksimal 200 karakter, atau null. Password tidak pernah ditulis.
- `aps[]`: satu entri per AP UniFi. `clients` adalah jumlah client Wi-Fi di AP itu, dan angka `*_bps` adalah jumlah dari client-nya.
- `clients[]`: hanya client nirkabel. `ap_mac` merujuk ke `aps[].mac`. `user` saat ini selalu string kosong.
- Satuan `*_bps`: bit per detik (integer). `download_bps` adalah arah AP ke client, `upload_bps` arah client ke AP.
- `aps` dan `clients` diurutkan menurun berdasarkan `total_bps`.
- Penulisan atomik: ke `unifi_clients.json.tmp`, lalu rename, izin 0644. Pembaca aman membaca kapan saja. Interval polling default 15 detik.

## Aturan kompatibilitas

- Menambah field baru boleh. Pembaca harus mengabaikan field yang tidak dikenal.
- Mengubah nama, tipe, atau arti field, atau memindahkan path file, adalah perubahan besar: naikkan versi mayor collector dan rilis bersamaan dengan fork.
- Path tetap: `/data/unifi_config.json` dan `/data/unifi_clients.json`.
