SIMRAYA v2 — SISTEM MANAJEMEN OPERASIONAL RM MINANG RAYA (LARAGON & XAMPP)

YANG BARU DI VERSI 2 (STANDAR ERP GLOBAL):
1. Skema Database Berstandar ERP Global (ISO/IEC 11179):
   - Seluruh 10 tabel diberi prefiks modul (`mst_outlets`, `mst_users`, `mst_menus`, `inv_stocks`,
     `bom_recipes`, `trx_sales_orders`, `fin_expenses`, `prc_requisitions`, `sys_audit_trails`,
     `sec_login_throttles`) dan ke-49 kolom memiliki nama unik (tidak ada duplikasi nama kolom
     generik seperti `id`, `name`, `date`, `qty`, `price`, `unit`, atau `status`).
2. Resep per Menu (Bill of Materials) & Pengurangan Stok Otomatis:
   - Tabel asosiatif `bom_recipes` memotong stok di `inv_stocks` secara otomatis saat penjualan,
     menyesuaikan selisih saat transaksi diubah, dan mengembalikan stok saat transaksi dihapus.
   - Bila satu bahan saja tidak cukup, transaksi ditolak secara utuh (database transaction rollback).
3. Keranjang Multi-Menu, Metode Bayar & Ekspor CSV:
   - Mendukung input banyak menu sekaligus (`transaction_batch`), pilihan metode bayar
     (Tunai / QRIS / Transfer), pencarian menu/transaksi, pagination 10 baris/halaman, dan unduh CSV.
4. Validasi Tanggal Searah Konteks Bisnis:
   - Transaksi penjualan & pengeluaran menolak tanggal masa depan (hari ini & masa lalu diperbolehkan).
   - Pengajuan kebutuhan menolak tanggal masa lalu (hari ini & masa depan diperbolehkan).
5. Kelola Pengguna & Outlet Langsung dari Web UI (Halaman Pengguna — Khusus Owner):
   - Tambah, ubah nama, dan hapus outlet (outlet yang masih punya data dilindungi Foreign Key).
   - Dropdown pemilih outlet di kanan atas langsung diperbarui otomatis saat outlet ditambah/diubah/dihapus.
   - Tambah & hapus pengguna, serta fitur ganti password di halaman Profil.
6. Jejak Audit Sistem (`sys_audit_trails`):
   - Halaman Riwayat (khusus Owner) mencatat 100 aktivitas terakhir (login, tambah, ubah, hapus,
     setujui/tolak) beserta ringkasan JSON data sebelum/sesudah perubahan.

PERSYARATAN
- Laragon (direkomendasikan) atau XAMPP dengan Apache/Nginx, PHP 7.4+ (atau PHP 8.x), dan MySQL/MariaDB.
- Ekstensi PHP `pdo_mysql` aktif (sudah aktif secara bawaan di Laragon dan XAMPP).

CARA PASANG CEPAT DI LARAGON
1. Salin folder `SIMRAYA-php` ke `C:\laragon\www\SIMRAYA-php`.
2. Buka Laragon dan klik **Start All**.
3. Buka Terminal Laragon dan jalankan:
     mysql -u root < C:\laragon\www\SIMRAYA-php\database.sql
     mysql -u root < C:\laragon\www\SIMRAYA-php\seed-contoh.sql
   (Atau impor `database.sql` lalu `seed-contoh.sql` melalui HeidiSQL / phpMyAdmin).
4. Buka `http://localhost/SIMRAYA-php/` atau `http://simraya-php.test/`.
5. Login dengan akun demo:
   - Owner   : `owner` / `owner123`
   - Pegawai : `pegawai` / `pegawai123`

CEK KONEKSI DATABASE & SINTAKS
Dari Terminal Laragon di folder `C:\laragon\www\SIMRAYA-php`:
   php tests/check.php
   php -l api.php
   php -l functions.php
   node tests/test-ui.js

DOKUMENTASI PRESENTASI
- Lihat `PANDUAN_PRESENTASI.md` untuk penjelasan arsitektur, ERD berstandar global, dan alur demo.
- Lihat `CATATAN_PERBAIKAN.md` untuk daftar lengkap perbaikan bug dan peningkatan fitur v2.
