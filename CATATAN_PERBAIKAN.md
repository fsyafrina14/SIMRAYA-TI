# Catatan Perbaikan & Pembaruan SIMRAYA v2 (Edisi Laragon & Standar ERP Global)

Dokumen ini merangkum seluruh perbaikan bug, fitur baru v2, serta standarisasi skema database dan ERD untuk kebutuhan presentasi tugas kuliah.

## 1. Perbaikan Bug & Temuan Audit Kode

1. **Sinkronisasi Otomatis Dropdown Outlet (`assets/app.js`)**:
   - *Masalah*: Sebelumnya fungsi `setOutletOptions()` hanya dipanggil saat login (`enterApp()`), sehingga ketika Owner menambah, mengubah nama, atau menghapus outlet di halaman **Pengguna**, dropdown pemilih outlet di kanan atas (`#outlet-select`) belum berubah sebelum halaman di-refresh.
   - *Perbaikan*: `setOutletOptions()` kini dipanggil secara otomatis di dalam `saveAction()` setiap kali mutasi data selesai, dan otomatis kembali ke pilihan pertama (`Semua outlet`) bila outlet yang sedang dipilih diubah namanya atau dihapus.
2. **Tanggal Dinamis `CURDATE()` pada Data Contoh (`seed-contoh.sql`)**:
   - *Masalah*: Sebelumnya `seed-contoh.sql` menggunakan tanggal statis `'2026-10-31'`, sehingga kartu **Total Penjualan Hari Ini** dan grafik **7 Hari Terakhir** di Beranda menampilkan `Rp 0` apabila diuji pada tanggal setelahnya.
   - *Perbaikan*: Ketiga transaksi contoh di `seed-contoh.sql` kini memakai `CURDATE()` sehingga Beranda selalu menampilkan **Rp 195.000 (3 transaksi)** kapan pun file seed diimpor untuk demo.
3. **Standarisasi Penamaan Tabel & Atribut Database Sesuai ERP Global (`database.sql`, `api.php`, `functions.php`, `setup.php`)**:
   - *Masalah*: Skema awal menggunakan nama kolom generik yang berulang di hampir semua tabel (`id`, `name`, `date`, `qty`, `price`, `unit`, `status`) serta belum mendeklarasikan `FOREIGN KEY` eksplisit pada `transactions.menu_id`.
   - *Perbaikan*: Seluruh 10 tabel dan 49 kolom telah diperbarui mengikuti standar **ISO/IEC 11179-5** (`mst_outlets`, `mst_users`, `mst_menus`, `inv_stocks`, `bom_recipes`, `trx_sales_orders`, `fin_expenses`, `prc_requisitions`, `sys_audit_trails`, `sec_login_throttles`) dengan nama Primary Key dan atribut yang 100% unik, ditambah constraint `FOREIGN KEY (sales_menu_id) REFERENCES mst_menus(menu_id) ON DELETE SET NULL`.
4. **Sesi 8 Jam Penuh (`api.php`)**:
   - Menambahkan `ini_set('session.gc_maxlifetime', '28800')` sebelum `session_start()` agar garbage collector PHP tidak menghapus sesi idle setelah 24 menit.
5. **Validasi Tanggal Searah Konteks Bisnis (`functions.php`)**:
   - Transaksi penjualan dan pengeluaran (`date_value()`) menolak tanggal masa depan.
   - Pengajuan kebutuhan (`request_date_value()`) menolak tanggal masa lalu dan mengizinkan hari ini maupun masa depan.
6. **Pencegahan Duplikasi & Penghapusan Ilegal (`functions.php` & `database.sql`)**:
   - Nama menu dan bahan baku dijaga oleh `check_duplicate()` serta `UNIQUE KEY` per outlet di database.
   - Bahan baku yang masih digunakan di dalam resep (`bom_recipes`) dilindungi oleh `ON DELETE RESTRICT` agar tidak ada resep yang menggantung.
   - Outlet yang masih memiliki data operasional atau pengguna yang sudah memiliki riwayat transaksi dilindungi dari penghapusan dengan pesan peringatan yang spesifik.

## 2. Ringkasan Fitur Utama v2

- **Resep (`bom_recipes`) & Pengurangan Stok Otomatis (`adjust_stock`)**: Penjualan memotong stok bahan baku sesuai takaran per porsi; koreksi jumlah transaksi menyesuaikan selisih stok; penghapusan transaksi mengembalikan stok bahan baku. Seluruhnya berjalan di dalam transaksi database (`beginTransaction`) dengan kunci baris `FOR UPDATE`.
- **Keranjang Multi-Menu (`transaction_batch`) & Metode Bayar**: Kasir dapat menginput banyak menu sekaligus dengan pilihan metode bayar `Tunai`, `QRIS`, atau `Transfer`.
- **Manajemen Pengguna & Outlet via Web UI**: Owner dapat menambah, mengubah nama, dan menghapus outlet, menambah/menghapus pengguna, serta mengganti password langsung dari antarmuka web.
- **Jejak Audit (`sys_audit_trails`)**: Mencatat setiap aktivitas login, penambahan, perubahan, persetujuan/penolakan, dan penghapusan data beserta ringkasan JSON sebelum/sesudah perubahan.
- **Pencarian, Filter, Pagination & Ekspor CSV**: Halaman Menu dan Transaksi dilengkapi pencarian instan (tanpa kehilangan fokus kursor), filter metode bayar, pagination 10 baris per halaman, dan ekspor laporan periode ke format CSV.
