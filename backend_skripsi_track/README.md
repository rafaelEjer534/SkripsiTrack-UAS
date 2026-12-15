# SkripsiTrack — Backend Laravel 13

REST API untuk aplikasi Flutter SkripsiTrack. Backend mengelola akun admin, dosen, mahasiswa; referensi akademik; jadwal dan dokumen bimbingan; checklist progress; pengajuan sidang; semester; serta notifikasi.

## Persiapan

1. Gunakan PHP 8.3+, Composer, dan MySQL/MariaDB. Laragon v6 dengan PHP 8.3 dapat digunakan.
2. Buat database `skripsi_track`.
3. Salin `.env.example` menjadi `.env` jika file `.env` belum tersedia. Atur koneksi database dan APP_URL.
4. Untuk pengembangan Flutter Web lokal, `CORS_ALLOWED_ORIGINS=*` dapat digunakan sementara. Batasi origin frontend saat produksi.

## Instalasi dan menjalankan

```powershell
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoLoginSeeder
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Jangan menjalankan `php artisan migrate:fresh` pada database berisi data penting. Health check: `http://127.0.0.1:8000/api/health`.

## Endpoint tambahan

- `GET /api/admin/referensi`, `POST /api/admin/referensi/{type}` untuk pilihan program studi/fakultas berbasis database.
- `GET /api/admin/dosen` untuk daftar dosen aktif sebagai pilihan pembimbing.
- `POST /api/password/forgot`, `POST /api/password/reset` untuk reset password seluruh role menggunakan OTP email.
- `GET /api/dokumen/{id}/preview`, `GET /api/dokumen/{id}/download` untuk akses dokumen sesuai hak mahasiswa/dosen.

Lihat `PETUNJUK_REVISI.md` untuk alur lengkap, data akun demo, aturan semester otomatis, serta konfigurasi SMTP. Jangan bagikan `.env` karena berisi konfigurasi rahasia. ZIP kode revisi tidak menyertakan `.env`, log lama, atau file pada `storage/app/private`; pulihkan konfigurasi dan unggahan lokal lama setelah menyalin kode.
