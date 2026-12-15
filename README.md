# Ruang Arsip — Manajemen Persuratan

Aplikasi CodeIgniter 4 dengan container produksi Apache/PHP, MySQL 8.4, dan autentikasi berbasis akun MySQL.

## Jalankan dengan Docker Compose

Persyaratan: 
1. Docker Engine 

1. Salin konfigurasi contoh: `cp .env.example .env`.
2. Ganti semua nilai `REPLACE_WITH_...` dalam `.env`. Gunakan rahasia acak berbeda untuk database dan kata sandi admin. Generate encryption key dengan `php spark key:generate` (perintah ini menulis `encryption.key` ke `.env`). Kata sandi admin harus 14–72 byte.
3. Mulai aplikasi: `docker compose up --build -d`. Compose membaca seluruh variabel dari `.env` melalui `env_file`, jadi tidak perlu mendefinisikan ulang variabel di `docker-compose.yml`.
4. Buka `http://localhost:8080` dan masuk dengan `INITIAL_ADMIN_USERNAME` serta `INITIAL_ADMIN_PASSWORD` yang diatur di `.env`.

Saat container mulai, CodeIgniter menjalankan migrasi dan membuat admin pertama jika belum ada admin. Kata sandi admin di-hash menggunakan `password_hash()`. Hapus rahasia bootstrap dari `.env` setelah akun pertama dibuat; Compose mengizinkan variabel bootstrap kosong setelah admin sudah ada.

Data MySQL disimpan di volume `mysql_data`; folder `writable` juga menggunakan volume agar session dan log tetap tersedia setelah container dibuat ulang. MySQL tidak dipublikasikan ke host. Port aplikasi terikat ke `127.0.0.1`; gunakan reverse proxy TLS untuk akses jaringan. Untuk terminasi TLS proxy, atur `APP_BASE_URL` ke URL HTTPS publik agar cookie ditandai `Secure`. Isi `APP_TRUSTED_PROXIES` dengan IP/CIDR proxy yang benar-benar Anda kelola (pisahkan dengan koma) agar pembatasan login memakai IP klien yang tepat; jangan percaya proxy yang tidak dikendalikan. Biarkan `APP_FORCE_HTTPS=false` kecuali proxy meneruskan skema HTTPS dengan benar dan CodeIgniter mengenalinya.

Perintah umum:

```sh
docker compose logs -f app
docker compose exec app php spark migrate:status
docker compose exec app php spark db:seed DatabaseSeeder
docker compose down
```

`php spark db:seed DatabaseSeeder` menjalankan migrasi tertunda terlebih dahulu, lalu menambahkan referensi bawaan, pengaturan awal, dan akun administrator dari `INITIAL_ADMIN_USERNAME`, `INITIAL_ADMIN_NAME`, serta `INITIAL_ADMIN_PASSWORD` bila belum ada administrator. Kata sandi wajib 14–72 byte dan disimpan sebagai hash. Seeder aman dijalankan ulang: tidak menggandakan referensi atau mengubah pengaturan maupun akun yang sudah ada. Saat container mulai, migrasi dan pembuatan administrator juga dijalankan otomatis.

`docker compose down -v` menghapus volume database dan seluruh data; jangan jalankan kecuali memang ingin menghapus database.

## Fitur dan batasan

- Login/logout, session, perlindungan CSRF, pembatasan login berbasis cache per username/IP dan per alamat IP, pilihan tahun kerja saat login, dan admin awal dari environment.
- Migrasi MySQL untuk akun, surat masuk/keluar, disposisi, referensi, counter nomor agenda, audit trail, tahapan persetujuan, dan pengaturan instansi.
- CRUD surat dan disposisi melalui endpoint terautentikasi, dengan audit aktor/waktu, alur persetujuan disposisi berurutan yang diatur admin, notifikasi browser untuk penerima dan disposisi lewat tenggat, serta impor CSV/XLSX (maksimal 5.000 baris). Surat keluar mendukung lampiran pindaian/PDF (maksimal 10 MB), tautan surat balasan, dan saran nomor berikutnya. Admin mengelola referensi, akun, alur persetujuan, pengaturan, audit, dan backup.
- Dashboard/statistik dan laporan CSV; surat dapat dicari, difilter menurut tahun, atau ditampilkan lintas tahun.
- Halaman publik di `/public` (beranda/statistik, surat masuk/keluar, disposisi, detail, dan kontak). Halaman dapat dimatikan admin dan hanya surat yang ditandai publik yang ditampilkan. Instruksi disposisi internal tidak dibuka kepada publik.
- Nama instansi, alamat, kontak, status halaman publik, alur persetujuan, dan logo JPEG/PNG/WebP (maksimal 2 MB) disimpan di database. Logo dan lampiran disimpan dalam `writable/uploads`. Admin dapat mengunduh SQL atau paket ZIP lengkap melalui menu Pengaturan.
- Kata sandi di-hash; akun nonaktif kehilangan akses pada permintaan berikutnya; health check memverifikasi koneksi database. Kata sandi baru dibatasi maksimal 72 byte karena `PASSWORD_DEFAULT` menggunakan bcrypt pada runtime saat ini.

Backup ZIP admin (`/admin/backup.zip`) mencakup `database.sql`, logo, dan lampiran surat keluar. Simpan arsip di lokasi terenkripsi di luar server karena database memuat hash kata sandi. Backup SQL saja tidak mencakup berkas unggahan.

### Pemulihan backup lengkap

Lakukan pemulihan saat aplikasi berhenti agar tidak ada perubahan database atau unggahan selama restore. Perintah berikut dijalankan dari mesin yang memiliki Docker Compose dan file backup:

```sh
unzip -l ruang-arsip-backup.zip
unzip ruang-arsip-backup.zip -d restore
# Hentikan aplikasi agar tidak ada penulisan selama restore.
docker compose stop app
# Pulihkan SQL ke layanan MySQL; isi kredensial sesuai .env.
docker compose exec -T db sh -c 'exec mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < restore/database.sql
# Salin bucket logo dan lampiran ke volume writable aplikasi.
docker compose run --rm --no-deps --entrypoint sh -v "$PWD/restore/uploads:/restore/uploads:ro" app -c 'cp -a /restore/uploads/. /var/www/html/writable/uploads/'
docker compose start app
rm -rf restore
```

Periksa log aplikasi, jumlah surat, dan contoh logo/lampiran setelah restore. Untuk backup SQL saja, pulihkan database dengan langkah SQL yang sama menggunakan berkas `.sql`; unggahan harus dipulihkan dari salinan terpisah. Deployment tetap perlu HTTPS dan peninjauan keamanan sebelum digunakan untuk arsip sensitif.

