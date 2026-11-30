# LMS SMAN 2 Pangkep

Aplikasi Learning Management System berbasis PHP 8 dan MySQL/MariaDB, dirancang untuk dijalankan secara lokal menggunakan XAMPP.

## Menjalankan aplikasi

1. Salin folder proyek ke `C:\xampp\htdocs\Latihan_LMS`.
2. Jalankan **Apache** dan **MySQL** melalui XAMPP Control Panel.
3. Buka `http://localhost/Latihan_LMS/`.
4. Database `lms_sman2pangkep` dan tabel-tabel aplikasi dibuat otomatis saat pertama kali dibuka. Akun contoh, kelas, materi, dan tugas awal juga disiapkan otomatis.

Konfigurasi standar XAMPP adalah MySQL `127.0.0.1:3306`, pengguna `root`, tanpa password. Jika konfigurasi berbeda, atur variabel lingkungan `LMS_DB_HOST`, `LMS_DB_PORT`, `LMS_DB_NAME`, `LMS_DB_USER`, dan `LMS_DB_PASSWORD` sebelum menjalankan Apache.

## Akun demo

| Peran | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Guru | `guru01` | `guru123` |
| Siswa | `siswa01` | `siswa123` |

Ganti password contoh sebelum aplikasi digunakan untuk data sekolah yang sebenarnya melalui formulir **Ganti password** di Dashboard. Untuk membuat akun baru, masuk sebagai admin, lalu buka **Pengguna**.

## Fitur

- **Admin:** membuat akun admin/guru/siswa, membuat kelas, memilih guru pengampu, mendaftarkan siswa ke kelas, serta melihat ringkasan seluruh LMS.
- **Guru:** membagikan materi dan lampiran, membuat tugas, memeriksa dan mengunduh pengumpulan, memberi nilai dan umpan balik, mencatat kehadiran, serta melihat rekap kehadiran kumulatif siswa di kelas binaan.
- **Siswa:** melihat materi kelas, mengirim atau memperbarui pengumpulan tugas, memeriksa nilai dan umpan balik, serta melihat riwayat kehadiran.
- Password disimpan sebagai hash; formulir menggunakan token CSRF; unggahan dibatasi 8 MB dan format umum dokumen/gambar. File unggahan hanya dapat diunduh oleh pengguna yang berhak.

Lampiran disimpan pada folder `uploads`. Pastikan Apache memiliki izin tulis ke folder tersebut. Maksimum ukuran unggahan PHP juga harus mengizinkan 8 MB.
