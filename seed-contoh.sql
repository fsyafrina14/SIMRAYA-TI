-- seed-contoh.sql — Data Contoh SIMRAYA v2 (Standar ERP Global)
-- Cara pakai di Laragon (HeidiSQL / phpMyAdmin) atau XAMPP:
-- 1. Impor SIMRAYA-php/database.sql terlebih dahulu.
-- 2. Pilih database `simraya`, lalu impor file `seed-contoh.sql` ini.
-- Menggunakan CURDATE() pada transaksi contoh agar Beranda selalu menampilkan
-- "Total Penjualan Hari Ini: Rp 195.000 (3 transaksi)" saat presentasi/demo.

USE simraya;
SET FOREIGN_KEY_CHECKS=0;

-- 1. mst_outlets (1 baris)
INSERT INTO `mst_outlets` (`outlet_id`, `outlet_name`) VALUES
(1, 'Outlet Utama');

-- 2. mst_users (2 baris: owner / owner123, pegawai / pegawai123)
INSERT INTO `mst_users` (`user_id`, `user_login_name`, `user_full_name`, `user_password_hash`, `user_role_code`, `assigned_outlet_id`) VALUES
(1, 'owner', 'Owner', '$2y$10$xF7Ab4gmvs8zbRZGTblC..3V7ecZV6bvTZ0q/G5Si781rcUsZEyiS', 'owner', NULL),
(2, 'pegawai', 'Pegawai', '$2y$10$sN8rAFJGWluf0E9gdc6PYevYF9V/JsO8Je1IdWM1n2wpBpoawbxZi', 'pegawai', 1);

-- 3. mst_menus (6 baris)
INSERT INTO `mst_menus` (`menu_id`, `menu_outlet_id`, `menu_item_name`, `menu_selling_price`, `menu_is_available`) VALUES
(1, 1, 'Rendang Sapi', 35000, 1),
(2, 1, 'Ayam Pop', 30000, 1),
(3, 1, 'Gulai Ayam', 28000, 1),
(4, 1, 'Dendeng Balado', 35000, 1),
(5, 1, 'Soto Padang', 30000, 1),
(6, 1, 'Es Teh Manis', 8000, 1);

-- 4. inv_stocks (6 baris — saldo setelah dikurangi 3 transaksi contoh di bawah)
INSERT INTO `inv_stocks` (`stock_id`, `stock_outlet_id`, `stock_material_name`, `stock_on_hand_qty`, `stock_uom_code`, `stock_reorder_point`) VALUES
(1, 1, 'Daging Sapi', 19.28, 'kg', 5.00),
(2, 1, 'Ayam', 24.50, 'kg', 5.00),
(3, 1, 'Beras', 49.10, 'kg', 10.00),
(4, 1, 'Santan', 29.35, 'liter', 5.00),
(5, 1, 'Cabai Merah', 9.85, 'kg', 2.00),
(6, 1, 'Bawang Merah', 7.91, 'kg', 2.00);

-- 5. bom_recipes (18 baris)
INSERT INTO `bom_recipes` (`recipe_id`, `recipe_menu_id`, `recipe_stock_id`, `recipe_usage_qty`) VALUES
(1, 1, 1, 0.20),
(2, 1, 4, 0.15),
(3, 1, 5, 0.05),
(4, 1, 6, 0.03),
(5, 1, 3, 0.15),
(6, 2, 2, 0.25),
(7, 2, 4, 0.10),
(8, 2, 3, 0.15),
(9, 3, 2, 0.25),
(10, 3, 4, 0.15),
(11, 3, 5, 0.04),
(12, 3, 3, 0.15),
(13, 4, 1, 0.15),
(14, 4, 5, 0.06),
(15, 4, 6, 0.03),
(16, 4, 3, 0.15),
(17, 5, 1, 0.12),
(18, 5, 3, 0.15);

-- 6. trx_sales_orders (3 baris — memakai CURDATE() agar selalu tampil sebagai penjualan hari ini saat demo)
INSERT INTO `trx_sales_orders` (`sales_tx_id`, `sales_outlet_id`, `sales_posting_date`, `sales_menu_snapshot_name`, `sales_order_qty`, `sales_unit_price_snapshot`, `sales_cashier_user_id`, `sales_payment_method`, `sales_menu_id`) VALUES
(5, 1, CURDATE(), 'Rendang Sapi', 3, 35000, 2, 'Tunai', 1),
(6, 1, CURDATE(), 'Ayam Pop', 2, 30000, 2, 'Tunai', 2),
(7, 1, CURDATE(), 'Soto Padang', 1, 30000, 2, 'Tunai', 5);

SET FOREIGN_KEY_CHECKS=1;
