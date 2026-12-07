-- SIMRAYA v2 — Skema Database Standar ERP Global (ISO/IEC 11179)
-- Kompatibel dengan Laragon (MySQL / MariaDB) & XAMPP.
-- Seluruh 10 tabel dan 49 atribut menggunakan penamaan unik (<entitas>_<properti>_<representasi>)
-- tanpa duplikasi nama kolom generik (id, name, date, qty, price, unit, status).

CREATE DATABASE IF NOT EXISTS simraya CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE simraya;

-- 1. Master Cabang / Outlet (mst_outlets)
CREATE TABLE IF NOT EXISTS mst_outlets (
  outlet_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  outlet_name VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- 2. Master Pengguna & Hak Akses (mst_users)
CREATE TABLE IF NOT EXISTS mst_users (
  user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_login_name VARCHAR(100) NOT NULL UNIQUE,
  user_full_name VARCHAR(120) NOT NULL,
  user_password_hash VARCHAR(255) NOT NULL,
  user_role_code ENUM('owner','pegawai') NOT NULL,
  assigned_outlet_id INT UNSIGNED NULL,
  CONSTRAINT fk_users_outlet FOREIGN KEY (assigned_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 3. Master Katalog Menu per Outlet (mst_menus)
CREATE TABLE IF NOT EXISTS mst_menus (
  menu_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  menu_outlet_id INT UNSIGNED NOT NULL,
  menu_item_name VARCHAR(120) NOT NULL,
  menu_selling_price INT UNSIGNED NOT NULL,
  menu_is_available TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_menus_outlet FOREIGN KEY (menu_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT,
  UNIQUE KEY uniq_menu_outlet_name (menu_outlet_id, menu_item_name)
) ENGINE=InnoDB;

-- 4. Inventori Stok Bahan Baku (inv_stocks)
CREATE TABLE IF NOT EXISTS inv_stocks (
  stock_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  stock_outlet_id INT UNSIGNED NOT NULL,
  stock_material_name VARCHAR(120) NOT NULL,
  stock_on_hand_qty DECIMAL(12,2) NOT NULL,
  stock_uom_code VARCHAR(30) NOT NULL,
  stock_reorder_point DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_stocks_outlet FOREIGN KEY (stock_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT,
  UNIQUE KEY uniq_stock_outlet_name (stock_outlet_id, stock_material_name)
) ENGINE=InnoDB;

-- 5. Bill of Materials / Resep Menu per Porsi (bom_recipes)
-- Menyelesaikan relasi Many-to-Many (M:N) antara mst_menus dan inv_stocks menjadi dua relasi 1:N.
CREATE TABLE IF NOT EXISTS bom_recipes (
  recipe_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipe_menu_id INT UNSIGNED NOT NULL,
  recipe_stock_id INT UNSIGNED NOT NULL,
  recipe_usage_qty DECIMAL(12,2) NOT NULL,
  UNIQUE KEY uniq_recipe_menu_stock (recipe_menu_id, recipe_stock_id),
  CONSTRAINT fk_recipes_menu FOREIGN KEY (recipe_menu_id) REFERENCES mst_menus(menu_id) ON DELETE CASCADE,
  CONSTRAINT fk_recipes_stock FOREIGN KEY (recipe_stock_id) REFERENCES inv_stocks(stock_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. Transaksi Penjualan Kasir POS (trx_sales_orders)
CREATE TABLE IF NOT EXISTS trx_sales_orders (
  sales_tx_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sales_outlet_id INT UNSIGNED NOT NULL,
  sales_menu_id INT UNSIGNED NULL,
  sales_cashier_user_id INT UNSIGNED NOT NULL,
  sales_posting_date DATE NOT NULL,
  sales_menu_snapshot_name VARCHAR(120) NOT NULL,
  sales_order_qty INT UNSIGNED NOT NULL,
  sales_unit_price_snapshot INT UNSIGNED NOT NULL,
  sales_payment_method VARCHAR(20) NOT NULL DEFAULT 'Tunai',
  CONSTRAINT fk_sales_outlet FOREIGN KEY (sales_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT,
  CONSTRAINT fk_sales_menu FOREIGN KEY (sales_menu_id) REFERENCES mst_menus(menu_id) ON DELETE SET NULL,
  CONSTRAINT fk_sales_user FOREIGN KEY (sales_cashier_user_id) REFERENCES mst_users(user_id) ON DELETE RESTRICT,
  INDEX idx_tx_outlet_date (sales_outlet_id, sales_posting_date)
) ENGINE=InnoDB;

-- 7. Pencatatan Pengeluaran Operasional (fin_expenses)
CREATE TABLE IF NOT EXISTS fin_expenses (
  expense_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_outlet_id INT UNSIGNED NOT NULL,
  expense_recorded_by_user_id INT UNSIGNED NOT NULL,
  expense_posting_date DATE NOT NULL,
  expense_description VARCHAR(120) NOT NULL,
  expense_total_amount INT UNSIGNED NOT NULL,
  CONSTRAINT fk_expenses_outlet FOREIGN KEY (expense_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT,
  CONSTRAINT fk_expenses_user FOREIGN KEY (expense_recorded_by_user_id) REFERENCES mst_users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8. Pengajuan Kebutuhan Barang / Purchase Requisition (prc_requisitions)
CREATE TABLE IF NOT EXISTS prc_requisitions (
  req_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  req_outlet_id INT UNSIGNED NOT NULL,
  req_requester_user_id INT UNSIGNED NOT NULL,
  req_needed_date DATE NOT NULL,
  req_item_description VARCHAR(120) NOT NULL,
  req_requested_qty DECIMAL(12,2) NOT NULL,
  req_uom_code VARCHAR(30) NOT NULL,
  req_approval_status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  CONSTRAINT fk_reqs_outlet FOREIGN KEY (req_outlet_id) REFERENCES mst_outlets(outlet_id) ON DELETE RESTRICT,
  CONSTRAINT fk_reqs_user FOREIGN KEY (req_requester_user_id) REFERENCES mst_users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 9. Jejak Audit Sistem (sys_audit_trails)
CREATE TABLE IF NOT EXISTS sys_audit_trails (
  audit_log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  audit_actor_user_id INT UNSIGNED NULL,
  audit_actor_username VARCHAR(100) NOT NULL,
  audit_action_verb VARCHAR(50) NOT NULL,
  audit_target_entity VARCHAR(50) NOT NULL,
  audit_target_record_pk INT UNSIGNED NULL,
  audit_payload_json TEXT NULL,
  audit_event_timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (audit_actor_user_id) REFERENCES mst_users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 10. Pembatas Percobaan Login / Rate Limiter (sec_login_throttles)
CREATE TABLE IF NOT EXISTS sec_login_throttles (
  throttle_attempt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  throttle_target_username VARCHAR(100) NOT NULL,
  throttle_attempted_at DATETIME NOT NULL,
  INDEX idx_throttle_lookup (throttle_target_username, throttle_attempted_at)
) ENGINE=InnoDB;
