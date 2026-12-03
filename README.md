# Sistem Informasi Peminjaman dan Monitoring Fasilitas Sekolah

Aplikasi web untuk mengelola peminjaman fasilitas di **SMA Negeri 2 Pontianak**: guru mengajukan peminjaman,
admin menyetujui atau menolak, lalu mencatat pengembalian beserta kondisi barang. Dibuat dengan PHP native
(PDO) dan MySQL.

## Fitur

**Admin**
- Dashboard ringkasan peminjaman dan stok
- Data fasilitas: tambah, ubah, hapus, variasi (jenis budaya/ukuran), stok, foto opsional
- Persetujuan atau penolakan pengajuan (stok berkurang saat disetujui)
- Pencatatan pengembalian per barang (baik, rusak ringan, rusak berat, hilang) dengan foto bukti
- Riwayat peminjaman dan monitoring (peminjaman aktif, keterlambatan, barang bermasalah, stok)
- Data pengguna: tambah akun guru atau admin, ubah data, reset password, **nonaktifkan/aktifkan** akun, dan hapus (hanya yang belum punya riwayat)
- Pengajuan yang diubah guru diberi penanda "Diubah guru"; bila isinya berubah saat admin sedang membukanya, proses setuju/tolak diminta diulang
- Pengaturan akun: ubah nama dan ganti password

**Guru**
- Dashboard ketersediaan fasilitas
- Ajukan peminjaman (banyak barang dalam satu pengajuan)
- Ubah atau batalkan pengajuan yang masih menunggu persetujuan (tanggal, barang, jumlah, keperluan)
- Pinjaman aktif dan riwayat
- Pengaturan akun: ubah nama dan ganti password

## Teknologi

PHP 8.1+ (PDO, session), MySQL/MariaDB, HTML + CSS biasa, tanpa framework. Dikembangkan di Laragon.

## Cara menjalankan (Laragon)

1. Salin folder proyek ke `C:\laragon\www\peminjaman_faslitas_sekolah`.
2. Buka HeidiSQL atau phpMyAdmin, lalu import berurutan:
   1. `database/db_peminjaman_fasilitas.sql`
   2. `database/data_dummy_peminjaman_fasilitas.sql` (opsional, data contoh)
   - Sudah punya database dari versi sebelumnya? Jangan import ulang (data hilang). Cukup jalankan
     `database/migrasi_akun_aktif_dan_edit_pengajuan.sql` (tiga perintah ALTER) satu kali lewat tab Query HeidiSQL.
3. Salin `config/database.example.php` menjadi `config/database.php`, lalu sesuaikan `DB_USER` dan `DB_PASS`.
   File ini tidak ikut ke Git.
4. Pastikan folder `uploads/fasilitas` dan `uploads/pengembalian` ada (sudah disediakan lewat `.gitkeep`).
5. Buka `http://localhost/peminjaman_faslitas_sekolah/`.

### Akun demo

Semua akun pada data dummy memakai password `Demo12345!`.

| Username | Peran |
|----------|-------|
| admin    | Admin |
| andi, siti, budi | Guru |

Untuk mengganti password, buat hash baru lalu update ke database:

```
php database/buat_hash.php "PasswordBaru"
```

```sql
UPDATE users SET password = '<hash dari perintah di atas>' WHERE username = 'admin';
```

## Aturan stok

- Stok tidak berkurang saat guru mengajukan; stok dicek ulang dan dikurangi saat admin **menyetujui**.
- Saat pengembalian, barang **baik** dan **rusak ringan** kembali ke stok tersedia.
- Barang **rusak berat** dan **hilang** dikeluarkan dari stok total, riwayatnya tetap tersimpan.
- Pengecekan stok memakai transaksi dan `SELECT ... FOR UPDATE` agar tidak bentrok saat diproses bersamaan.

## Ubah pengajuan (guru)

- Hanya pengajuan berstatus **menunggu** milik guru itu sendiri yang bisa diubah (tombol "Ubah" di Pinjaman Saya).
- Pengecekan status dilakukan ulang di dalam transaksi dengan `SELECT ... FOR UPDATE`, jadi perubahan dan
  persetujuan admin yang terjadi bersamaan tidak saling menimpa.
- Stok belum dikurangi selama menunggu, sehingga mengubah pengajuan tidak menyentuh stok; stok tetap dicek ulang.
- Setelah disetujui, ditolak, atau selesai, pengajuan tidak bisa diubah. Guru mengajukan yang baru.
- **Batalkan** juga hanya untuk status menunggu. Status berubah jadi `dibatalkan` (data tidak dihapus), tidak menyentuh stok,
  dan muncul di Riwayat Saya (guru) serta Riwayat Peminjaman (admin).

## Nonaktifkan dan hapus akun (admin)

- **Nonaktifkan**: akun tidak bisa login dan sesi yang sedang berjalan langsung diputus (dicek di setiap halaman).
  Riwayat tetap utuh dan akun bisa diaktifkan lagi kapan saja.
- Akun yang masih punya pengajuan menunggu atau sedang dipinjam tidak bisa dinonaktifkan sebelum diselesaikan.
- **Hapus**: hanya untuk akun yang belum punya riwayat apa pun (mis. akun salah buat); tombolnya disembunyikan untuk akun lain.
- Admin tidak bisa menonaktifkan atau menghapus akunnya sendiri, sehingga selalu ada minimal satu admin aktif.

## Struktur folder

```
admin/       halaman admin
guru/        halaman guru
assets/      css dan gambar
config/      koneksi database (database.php tidak ikut Git)
database/    skema, data dummy, dan skrip hash password
includes/    auth, layout, helper, form, upload, peminjaman
uploads/     foto fasilitas dan bukti pengembalian (isi tidak ikut Git)
```

## Keamanan

Password disimpan dengan `password_hash()`, semua query memakai prepared statement, form memakai token CSRF,
dan upload foto dicek isi file, ukuran (maksimal 2 MB), serta diberi nama acak.
