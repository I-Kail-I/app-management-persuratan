# Fitur Ruang Arsip

Ruang Arsip adalah aplikasi manajemen persuratan berbasis CodeIgniter 4 untuk mengelola surat masuk, surat keluar, dan disposisi dalam satu organisasi.

## Akses dan akun

- Login dan logout dengan sesi terautentikasi serta perlindungan CSRF.
- Pilihan tahun kerja untuk melihat dan mengelola arsip berdasarkan tahun.
- Pembuatan admin pertama melalui konfigurasi environment.
- Admin dapat membuat, mengubah, mengaktifkan, atau menonaktifkan akun pengguna.
- Pembatasan percobaan login berdasarkan username dan alamat IP.
- Pemeriksaan kesehatan aplikasi dan koneksi database melalui endpoint `/health`.

## Dashboard dan pengelolaan surat

- Dashboard statistik surat masuk, surat keluar, dan disposisi untuk tahun kerja.
- Pencatatan surat masuk dengan nomor agenda, nomor surat, tanggal, pengirim, perihal, jenis, klasifikasi, bidang tujuan, catatan, dan visibilitas publik.
- Pencatatan surat keluar dengan nomor surat, tanggal, penerima, perihal, pembuat, jenis, klasifikasi, catatan, dan visibilitas publik.
- Membuat, mengubah, dan menghapus surat melalui API terautentikasi.
- Pencarian, filter tahun, dan tampilan lintas tahun.
- Saran nomor surat keluar berikutnya dan tautan surat keluar ke surat masuk terkait.
- Lampiran surat keluar, termasuk unggah, unduh, dan pengelolaan berkas.
- Impor surat secara massal dari CSV dan XLSX.

## Disposisi dan persetujuan

- Pencatatan disposisi untuk surat masuk: tujuan, instruksi, tanggal, batas waktu, dan status.
- Penugasan disposisi kepada pengguna dan notifikasi browser terkait penerima atau tenggat.
- Alur persetujuan disposisi bertahap yang dapat diatur admin.
- Persetujuan atau penolakan tahap disposisi beserta komentar dan riwayatnya.

## Referensi, laporan, dan audit

- Pengelolaan referensi penerima surat, pembuat surat, bidang/seksi, jenis surat, dan klasifikasi.
- Laporan dan ekspor data surat dalam format CSV.
- Audit trail untuk mencatat aktor, tindakan, waktu, serta perubahan data.

## Halaman publik dan pengaturan instansi

- Halaman publik opsional yang dapat diaktifkan atau dinonaktifkan oleh admin.
- Halaman publik berisi beranda/statistik, surat masuk, surat keluar, disposisi, detail surat/disposisi, dan kontak.
- Hanya surat yang ditandai untuk publik yang ditampilkan; instruksi disposisi internal tidak dibuka.
- Pengaturan nama instansi, alamat, kontak, logo, halaman publik, serta alur persetujuan.
- Unggah logo JPEG, PNG, atau WebP.

## Cadangan dan keamanan data

- Unduh cadangan database SQL.
- Ekspor cadangan ZIP yang mencakup database, logo, dan lampiran surat keluar.
- Kata sandi disimpan dalam bentuk hash; akses API dan halaman administrasi memerlukan autentikasi.
- Berkas unggahan disimpan di direktori `writable/uploads`.

## Data contoh untuk pengembangan

Pada lingkungan selain production, `DatabaseSeeder` menggunakan Faker lokal Indonesia untuk membuat 12 akun operator, 150 surat masuk, 120 surat keluar, dan 90 disposisi. Data contoh tidak dibuat di production dan proses seeding tidak menambahkan ulang data contoh jika arsip surat sudah terisi.
