-- ============================================================================
-- NEON COSMO — schema + reference data (MySQL 5.7+ / 8, MariaDB 10.3+)
-- Applied by install.php; safe to re-run (drops and recreates tables).
-- CREATE DATABASE / USE are stripped by the installer: shared hosting gives
-- you a database that already exists and forbids creating one (error 1044).
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS journal_lines;
DROP TABLE IF EXISTS journal_entries;
DROP TABLE IF EXISTS accounts;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS stock_adjustment_items;
DROP TABLE IF EXISTS stock_adjustments;
DROP TABLE IF EXISTS bill_items;
DROP TABLE IF EXISTS bills;
DROP TABLE IF EXISTS receipt_items;
DROP TABLE IF EXISTS receipts;
DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS invoice_items;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS quote_items;
DROP TABLE IF EXISTS quotes;
DROP TABLE IF EXISTS stock_moves;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS contacts;
DROP TABLE IF EXISTS doc_counters;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NULL,
  role ENUM('admin','manager','staff') NOT NULL DEFAULT 'staff',
  active TINYINT(1) NOT NULL DEFAULT 1,
  terms_accepted_at DATETIME NULL,
  terms_version VARCHAR(20) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE settings (
  id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
  company_name VARCHAR(150) NOT NULL DEFAULT 'My Company',
  address VARCHAR(255) NULL,
  city VARCHAR(80) NULL,
  country VARCHAR(80) NULL,
  phone VARCHAR(50) NULL,
  email VARCHAR(120) NULL,
  tax_number VARCHAR(60) NULL,
  currency CHAR(3) NOT NULL DEFAULT 'ZMW',
  currency_symbol VARCHAR(8) NOT NULL DEFAULT 'K',
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 16.00,
  invoice_prefix VARCHAR(10) NOT NULL DEFAULT 'INV-',
  quote_prefix VARCHAR(10) NOT NULL DEFAULT 'QT-',
  po_prefix VARCHAR(10) NOT NULL DEFAULT 'PO-',
  bill_prefix VARCHAR(10) NOT NULL DEFAULT 'BILL-',
  receipt_prefix VARCHAR(10) NOT NULL DEFAULT 'GRN-',
  adj_prefix VARCHAR(10) NOT NULL DEFAULT 'ADJ-'
) ENGINE=InnoDB;

CREATE TABLE doc_counters (
  doc_type VARCHAR(20) NOT NULL,
  year SMALLINT NOT NULL,
  last_no INT NOT NULL DEFAULT 0,
  PRIMARY KEY (doc_type, year)
) ENGINE=InnoDB;

CREATE TABLE contacts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('customer','supplier','both') NOT NULL DEFAULT 'customer',
  name VARCHAR(150) NOT NULL,
  company VARCHAR(150) NULL,
  email VARCHAR(120) NULL,
  phone VARCHAR(50) NULL,
  address VARCHAR(255) NULL,
  city VARCHAR(80) NULL,
  country VARCHAR(80) NULL,
  tax_number VARCHAR(60) NULL,
  payment_terms_days SMALLINT NOT NULL DEFAULT 30,
  notes TEXT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_contacts_type (type)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  parent_id INT UNSIGNED NULL,
  CONSTRAINT fk_cat_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(180) NOT NULL,
  category_id INT UNSIGNED NULL,
  unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
  cost_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  sell_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(6,2) NULL,
  track_inventory TINYINT(1) NOT NULL DEFAULT 1,
  reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prod_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Signed quantities: in > 0, out < 0. Stock on hand = SUM(qty).
CREATE TABLE stock_moves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  reason ENUM('invoice','receipt','adjustment','opening') NOT NULL,
  ref_type VARCHAR(20) NULL,
  ref_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_moves_product (product_id),
  CONSTRAINT fk_move_prod FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE quotes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quote_no VARCHAR(30) NOT NULL UNIQUE,
  contact_id INT UNSIGNED NOT NULL,
  issue_date DATE NOT NULL,
  valid_until DATE NULL,
  status ENUM('draft','sent','accepted','rejected','converted','void') NOT NULL DEFAULT 'draft',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_q_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE quote_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quote_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  qty DECIMAL(14,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  discount DECIMAL(5,2) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_qi_quote FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE,
  CONSTRAINT fk_qi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(30) NOT NULL UNIQUE,
  quote_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NOT NULL,
  issue_date DATE NOT NULL,
  due_date DATE NULL,
  status ENUM('draft','sent','partial','paid','void') NOT NULL DEFAULT 'draft',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  amount_paid DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_inv_contact (contact_id),
  KEY idx_inv_status (status),
  CONSTRAINT fk_i_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE invoice_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  qty DECIMAL(14,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  discount DECIMAL(5,2) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
  cost_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_ii_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_ii_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE purchase_orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_no VARCHAR(30) NOT NULL UNIQUE,
  contact_id INT UNSIGNED NOT NULL,
  issue_date DATE NOT NULL,
  expected_date DATE NULL,
  status ENUM('draft','ordered','received','partial','billed','cancelled') NOT NULL DEFAULT 'draft',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_po_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  qty DECIMAL(14,3) NOT NULL DEFAULT 1,
  qty_received DECIMAL(14,3) NOT NULL DEFAULT 0,
  unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_poi_po FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_poi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE receipts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(30) NOT NULL UNIQUE,
  po_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NOT NULL,
  received_date DATE NOT NULL,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_r_po FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE SET NULL,
  CONSTRAINT fk_r_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE receipt_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
  CONSTRAINT fk_ri_receipt FOREIGN KEY (receipt_id) REFERENCES receipts(id) ON DELETE CASCADE,
  CONSTRAINT fk_ri_prod FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE bills (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bill_no VARCHAR(30) NOT NULL UNIQUE,
  po_id INT UNSIGNED NULL,
  receipt_id INT UNSIGNED NULL,
  contact_id INT UNSIGNED NOT NULL,
  bill_date DATE NOT NULL,
  due_date DATE NULL,
  status ENUM('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  amount_paid DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_bill_contact (contact_id),
  CONSTRAINT fk_b_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE bill_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bill_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  qty DECIMAL(14,3) NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,4) NOT NULL DEFAULT 0,
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_bi_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE,
  CONSTRAINT fk_bi_prod FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  direction ENUM('inbound','outbound') NOT NULL,
  contact_id INT UNSIGNED NOT NULL,
  ref_type ENUM('invoice','bill') NOT NULL,
  ref_id INT UNSIGNED NOT NULL,
  payment_date DATE NOT NULL,
  method ENUM('cash','bank','card','transfer','cheque','mobile_money') NOT NULL DEFAULT 'bank',
  account_id INT UNSIGNED NULL,
  amount DECIMAL(14,2) NOT NULL,
  reference VARCHAR(80) NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pay_ref (ref_type, ref_id),
  CONSTRAINT fk_pay_contact FOREIGN KEY (contact_id) REFERENCES contacts(id)
) ENGINE=InnoDB;

CREATE TABLE stock_adjustments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  adjustment_no VARCHAR(30) NOT NULL UNIQUE,
  adjustment_date DATE NOT NULL,
  reason ENUM('damage','count_correction','theft','other') NOT NULL DEFAULT 'count_correction',
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE stock_adjustment_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  adjustment_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  qty_delta DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
  CONSTRAINT fk_sai_adj FOREIGN KEY (adjustment_id) REFERENCES stock_adjustments(id) ON DELETE CASCADE,
  CONSTRAINT fk_sai_prod FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(15) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  type ENUM('asset','liability','equity','income','expense') NOT NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE journal_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entry_date DATE NOT NULL,
  memo VARCHAR(255) NOT NULL,
  ref_type VARCHAR(20) NULL,
  ref_id INT UNSIGNED NULL,
  reversal_of INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_je_ref (ref_type, ref_id),
  KEY idx_je_date (entry_date)
) ENGINE=InnoDB;

CREATE TABLE journal_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entry_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  debit DECIMAL(14,2) NOT NULL DEFAULT 0,
  credit DECIMAL(14,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_jl_entry FOREIGN KEY (entry_id) REFERENCES journal_entries(id) ON DELETE CASCADE,
  CONSTRAINT fk_jl_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  details VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- Reference data
-- ----------------------------------------------------------------------------

INSERT INTO settings (id, company_name, address, city, country, phone, email, tax_number, currency, currency_symbol, tax_rate)
VALUES (1, 'Neon Cosmo Holdings Ltd.', 'Plot 24, Kabelenga Road', 'Lusaka', 'Zambia', '+260 211 555 018', 'accounts@neoncosmo.co.zm', 'TPIN 1001234567 · VAT 1001234567', 'ZMW', 'K', 16.00);

INSERT INTO accounts (code, name, type, is_system) VALUES
('1000', 'Cash on Hand',        'asset',     1),
('1010', 'Bank Account',        'asset',     1),
('1100', 'Accounts Receivable', 'asset',     1),
('1200', 'Inventory',           'asset',     1),
('1300', 'Tax Receivable',      'asset',     1),
('2000', 'Accounts Payable',    'liability', 1),
('2100', 'Tax Payable',         'liability', 1),
('3000', 'Owner Equity',        'equity',    1),
('4000', 'Sales Revenue',       'income',    1),
('4100', 'Other Income',        'income',    0),
('5000', 'Cost of Goods Sold',  'expense',   1),
('6000', 'Salaries Expense',    'expense',   0),
('6010', 'Rent Expense',        'expense',   0),
('6020', 'Utilities Expense',   'expense',   0),
('6030', 'Office Supplies',     'expense',   0),
('6100', 'Inventory Adjustments','expense',  1);

INSERT INTO users (username, password_hash, full_name, email, role) VALUES
('admin', '$2y$10$PLACEHOLDER_HASH', 'System Administrator', 'admin@neoncosmo.co.zm', 'admin');

INSERT INTO categories (name, parent_id) VALUES
('Hardware', NULL), ('Consumables', NULL), ('Services', NULL), ('Electronics', NULL),
('Fasteners', 1), ('Lumber', 1);
