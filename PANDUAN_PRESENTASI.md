# Panduan Presentasi SIMRAYA v2 (Standar ERP Global)

Dokumen ini disiapkan sebagai panduan presentasi di depan dosen dan rekan kuliah. **SIMRAYA v2** adalah sistem manajemen operasional **Rumah Makan Minang Raya** berbasis web (PHP + MySQL/MariaDB pada Laragon/XAMPP) dengan dua peran pengguna: **Owner** dan **Pegawai Outlet**.

## 1. Masalah yang Diselesaikan Aplikasi

Pencatatan penjualan kasir, stok bahan baku dapur, pengeluaran operasional, dan pengajuan kebutuhan cabang yang terpisah menyulitkan pemantauan dan rawan selisih stok. SIMRAYA v2 mengintegrasikan seluruh data operasional ke dalam satu database relasional dan memotong stok bahan baku secara otomatis berdasarkan resep (*Bill of Materials*) setiap kali transaksi penjualan dicatat.

## 2. Peran & Pembatasan Hak Akses

| Peran | Hak Akses & Kegiatan dalam Aplikasi |
| --- | --- |
| **Owner** | Memantau seluruh outlet (atau memfilter per outlet), mengelola master outlet & pengguna, meninjau (setujui/tolak) pengajuan kebutuhan, mengaudit 100 riwayat perubahan terakhir, dan mengunduh laporan CSV. |
| **Pegawai Outlet** | Mencatat transaksi penjualan (satuan maupun keranjang multi-menu), mengelola menu, resep, stok bahan, pengeluaran, serta mengajukan kebutuhan khusus pada outlet tempatnya ditugaskan (`assigned_outlet_id`). |

Pembatasan akses outlet diverifikasi langsung oleh PHP di sisi server (`functions.php`) pada setiap pembacaan maupun perubahan data.

## 3. Penjelasan Arsitektur Database & ERD (Standar Global untuk Dosen)

Jika dosen menanyakan **"Database ini memakai relasi apa dan standar ERD apa yang digunakan?"**, berikut poin penjelasannya:

1. **Pola Relasi Database (`One-to-Many` & `Many-to-Many` via Tabel Asosiatif)**:
   - **Dominasi One-to-Many (`1:N`)**: Seluruh hubungan induk-anak menggunakan relasi `1:N` (satu cabang di `mst_outlets` memiliki banyak pengguna, banyak menu, banyak stok bahan, banyak transaksi penjualan, banyak pengeluaran, dan banyak pengajuan kebutuhan). Tidak ada relasi `1:1`.
   - **Resolusi Many-to-Many (`M:N`) lewat `bom_recipes`**: Secara bisnis, satu menu membutuhkan banyak bahan baku, dan satu bahan baku dipakai di banyak menu (`M:N`). Dalam database relasional, relasi `M:N` tidak bisa dibuat dengan satu Foreign Key langsung, sehingga dipecah menjadi dua relasi `1:N` melalui tabel asosiatif (*junction table / Bill of Materials*) `bom_recipes`: `mst_menus (1) → (N) bom_recipes (N) ← (1) inv_stocks`.
2. **Notasi ERD Standar Global (*Information Engineering / Crow's Foot*)**:
   - Menggunakan notasi **Crow's Foot** (diperkenalkan Gordon Everest pada IEEE 1976 dan distandarisasi oleh James Martin dalam *Information Engineering*).
   - Setiap ujung garis relasi memiliki **2 simbol** (kardinalitas minimum/opsionalitas di sisi dalam, dan kardinalitas maksimum di sisi luar):
     - `||` (**Mandatory One / Tepat Satu**): Garis ganda berarti Foreign Key bersifat wajib (`NOT NULL`), misalnya setiap baris menu, stok, transaksi, pengeluaran, dan pengajuan wajib memiliki tepat 1 `outlet_id`.
     - `o|` (**Optional One / Nol atau Satu**): Lingkaran + garis berarti Foreign Key boleh `NULL` (*nullable*), misalnya `assigned_outlet_id` pada `mst_users` bernilai `NULL` untuk akun Owner (karena Owner mengelola semua cabang), atau `audit_actor_user_id` pada `sys_audit_trails` yang otomatis menjadi `NULL` (`ON DELETE SET NULL`) bila akun pengguna dihapus.
     - `o<` (**Optional Many / Nol atau Banyak**): Lingkaran + kaki gagak berarti baris induk boleh belum memiliki baris anak (0) atau memiliki banyak baris anak (N).
3. **Standar Penamaan Tabel & Atribut ERP Global (ISO/IEC 11179-5)**:
   - Setiap tabel menggunakan prefiks modul ERP: `mst_` (*Master Data*), `inv_` (*Inventory*), `bom_` (*Bill of Materials*), `trx_` (*Transaction*), `fin_` (*Finance*), `prc_` (*Procurement*), `sys_` (*System Audit*), dan `sec_` (*Security*).
   - Mengikuti pola **ISO/IEC 11179-5** (`[Object Class]_[Property]_[Representation Term]`), seluruh **49 atribut di 10 tabel memiliki nama yang 100% unik**—tidak ada tabel yang memakai nama kolom generik `id`, `name`, `date`, `qty`, `price`, `unit`, atau `status` yang sama.

## 4. Daftar 10 Tabel Database (Standar ERP Global)

| Nama Tabel | Primary Key (PK) | Foreign Key (FK) | Fungsi Bisnis |
| --- | --- | --- | --- |
| `mst_outlets` | `outlet_id` | — | Master data cabang/outlet rumah makan. |
| `mst_users` | `user_id` | `assigned_outlet_id` | Akun pengguna (`owner` = lintas outlet/`NULL`, `pegawai` = terikat 1 outlet). |
| `mst_menus` | `menu_id` | `menu_outlet_id` | Katalog menu, harga jual (`menu_selling_price`), dan status ketersediaan per outlet. |
| `inv_stocks` | `stock_id` | `stock_outlet_id` | Persediaan bahan baku (`stock_on_hand_qty`), satuan (`stock_uom_code`), dan titik minimum (`stock_reorder_point`). |
| `bom_recipes` | `recipe_id` | `recipe_menu_id`, `recipe_stock_id` | Komposisi takaran bahan baku per porsi menu (`recipe_usage_qty`). |
| `trx_sales_orders` | `sales_tx_id` | `sales_outlet_id`, `sales_menu_id`, `sales_cashier_user_id` | Transaksi penjualan kasir beserta metode bayar (`Tunai`/`QRIS`/`Transfer`) dan snapshot nama/harga menu. |
| `fin_expenses` | `expense_id` | `expense_outlet_id`, `expense_recorded_by_user_id` | Pencatatan pengeluaran operasional per outlet. |
| `prc_requisitions` | `req_id` | `req_outlet_id`, `req_requester_user_id` | Pengajuan pengadaan bahan/kebutuhan beserta status persetujuan Owner. |
| `sys_audit_trails` | `audit_log_id` | `audit_actor_user_id` | Jejak audit untuk melacak pelaku, waktu, tabel sasaran, dan detail JSON perubahan data. |
| `sec_login_throttles` | `throttle_attempt_id` | — | Pencatatan percobaan login gagal untuk mencegah *brute-force* (maks. 10x per 15 menit). |

## 5. Struktur File Aplikasi

| File | Fungsi |
| --- | --- |
| `index.html` | Kerangka halaman login, sidebar desktop, navigasi mobile, dan 3 dialog modal. |
| `assets/style.css` | Desain visual bertema Minang Raya (Maroon & Gold) yang responsif untuk desktop dan ponsel. |
| `assets/app.js` | Logika tampilan SPA 10 halaman, filter pencarian, pagination, keranjang multi-menu, dan ekspor CSV. |
| `api.php` | Gerbang API JSON, manajemen sesi 8 jam, proteksi CSRF, pembatas login, dan transaksi database. |
| `functions.php` | Validasi input, otorisasi outlet, kalkulasi stok resep otomatis (`adjust_stock`), dan pencatatan audit. |
| `db.php` & `config.php` | Koneksi PDO MySQL/MariaDB untuk Laragon/XAMPP. |
| `database.sql` & `seed-contoh.sql` | Definisi skema 10 tabel berstandar ERP global dan data contoh siap demo. |
| `setup.php` & `migrate-v2.php` | Utilitas CLI untuk inisialisasi akun via terminal dan pemeriksaan migrasi skema. |
| `tests/check.php` & `tests/test-ui.js` | Skrip pengujian otomatis untuk mengecek 10 tabel database dan logika antarmuka. |

## 6. Urutan Demo 5 Menit di Laragon

1. **Beranda Owner**: Login sebagai `owner` (`owner123`) → tunjukkan **Total Penjualan Hari Ini Rp 195.000** (dari 3 transaksi contoh) dan grafik penjualan 7 hari.
2. **Resep & Pemotongan Stok Otomatis**: Buka **Menu** → klik **Resep** pada *Rendang Sapi* (memakai Daging Sapi 0,20 kg, Santan 0,15 liter, Cabai 0,05 kg, Bawang 0,03 kg, Beras 0,15 kg). Buka **Stok bahan**, perhatikan Daging Sapi = `19,28 kg`. Catat penjualan *Rendang Sapi* x1 → kembali ke **Stok bahan**, tunjukkan Daging Sapi otomatis berkurang menjadi `19,08 kg`.
3. **Uji Kasus Gagal (Atomicity / Rollback)**: Coba jual *Rendang Sapi* x1000 → aplikasi menolak dengan pesan *"Stok Daging Sapi tidak cukup"* dan seluruh bahan tetap utuh tanpa terpotong setengah-setengah.
4. **Keranjang Multi-Menu & Laporan CSV**: Di halaman **Transaksi**, klik **+ Keranjang multi-menu**, masukkan *Ayam Pop* + *Es Teh Manis* dengan metode bayar **QRIS**, lalu simpan. Buka halaman **Laporan**, klik **Unduh CSV**.
5. **Kelola Outlet/Pengguna & Jejak Audit**: Buka **Pengguna**, tambah outlet baru (dropdown outlet di kanan atas langsung bertambah otomatis), lalu buka **Riwayat** untuk memperlihatkan catatan jejak audit dari semua aktivitas tadi.
