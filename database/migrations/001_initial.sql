-- Dayakesht internal management panel
-- Money: integer Rial. Dates: Gregorian DATE/DATETIME. Charset: utf8mb4.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  email VARCHAR(190) NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_users_active (is_active)
) ENGINE=InnoDB;

CREATE TABLE roles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(255) NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(100) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  module VARCHAR(60) NOT NULL,
  INDEX idx_permissions_module (module)
) ENGINE=InnoDB;

CREATE TABLE user_roles (
  user_id BIGINT UNSIGNED NOT NULL,
  role_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, role_id),
  CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  successful TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL,
  INDEX idx_login_throttle (username, ip_address, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id BIGINT UNSIGNED NULL,
  old_values JSON NULL,
  new_values JSON NULL,
  description VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_user_date (user_id, created_at),
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE parties (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('person','organization') NOT NULL DEFAULT 'person',
  name VARCHAR(190) NOT NULL,
  family VARCHAR(190) NULL,
  display_name VARCHAR(380) GENERATED ALWAYS AS (TRIM(CONCAT(name, ' ', COALESCE(family, '')))) STORED,
  mobile VARCHAR(30) NULL,
  phone VARCHAR(30) NULL,
  national_id VARCHAR(30) NULL,
  economic_code VARCHAR(40) NULL,
  province VARCHAR(100) NULL,
  city VARCHAR(100) NULL,
  address TEXT NULL,
  description TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_parties_name (name, family),
  INDEX idx_parties_mobile (mobile),
  INDEX idx_parties_active (is_active),
  FULLTEXT KEY ft_parties_search (name, family, mobile, phone, national_id),
  CONSTRAINT fk_parties_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE party_roles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  party_id BIGINT UNSIGNED NOT NULL,
  role_code VARCHAR(50) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_party_role (party_id, role_code),
  INDEX idx_party_role_code (role_code),
  CONSTRAINT fk_pr_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE customer_profiles (
  party_id BIGINT UNSIGNED PRIMARY KEY,
  customer_type VARCHAR(50) NULL,
  price_list_id BIGINT UNSIGNED NULL,
  credit_limit BIGINT NOT NULL DEFAULT 0,
  settlement_terms VARCHAR(255) NULL,
  commercial_notes TEXT NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_cp_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE partner_profiles (
  party_id BIGINT UNSIGNED PRIMARY KEY,
  cooperation_type VARCHAR(80) NULL,
  starts_on DATE NULL,
  ends_on DATE NULL,
  contract_status VARCHAR(50) NOT NULL DEFAULT 'active',
  default_commission_policy ENUM('collection','invoice') NOT NULL DEFAULT 'collection',
  notes TEXT NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_pp_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE supplier_profiles (
  party_id BIGINT UNSIGNED PRIMARY KEY,
  supply_type VARCHAR(190) NULL,
  purchase_terms VARCHAR(255) NULL,
  notes TEXT NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_sp_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE party_addresses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  party_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(100) NOT NULL,
  province VARCHAR(100) NULL,
  city VARCHAR(100) NULL,
  address TEXT NOT NULL,
  postal_code VARCHAR(20) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_pa_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE party_contacts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  party_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  role_title VARCHAR(100) NULL,
  mobile VARCHAR(30) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  CONSTRAINT fk_pc_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE party_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  party_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_pn_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE CASCADE,
  CONSTRAINT fk_pn_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE farms (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  party_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  province VARCHAR(100) NULL,
  city VARCHAR(100) NULL,
  region VARCHAR(150) NULL,
  address TEXT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  area DECIMAL(14,3) NULL,
  area_unit VARCHAR(30) NOT NULL DEFAULT 'hectare',
  crop_type VARCHAR(100) NULL,
  variety VARCHAR(120) NULL,
  tree_age SMALLINT UNSIGNED NULL,
  tree_count INT UNSIGNED NULL,
  irrigation_type VARCHAR(80) NULL,
  description TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_farms_party (party_id),
  INDEX idx_farms_location (province, city),
  CONSTRAINT fk_farms_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_farms_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE farm_activities (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  farm_id BIGINT UNSIGNED NOT NULL,
  activity_type VARCHAR(60) NOT NULL,
  activity_date DATE NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  recommendation TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_farm_activity_date (farm_id, activity_date),
  CONSTRAINT fk_fa_farm FOREIGN KEY (farm_id) REFERENCES farms(id) ON DELETE CASCADE,
  CONSTRAINT fk_fa_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE farm_visits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  farm_id BIGINT UNSIGNED NOT NULL,
  activity_id BIGINT UNSIGNED NULL,
  expert_id BIGINT UNSIGNED NULL,
  visit_date DATE NOT NULL,
  observations TEXT NULL,
  recommendation TEXT NULL,
  next_visit_date DATE NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_fv_farm FOREIGN KEY (farm_id) REFERENCES farms(id) ON DELETE CASCADE,
  CONSTRAINT fk_fv_activity FOREIGN KEY (activity_id) REFERENCES farm_activities(id) ON DELETE SET NULL,
  CONSTRAINT fk_fv_expert FOREIGN KEY (expert_id) REFERENCES parties(id) ON DELETE SET NULL,
  CONSTRAINT fk_fv_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE attachments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(60) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  size BIGINT UNSIGNED NOT NULL,
  uploaded_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_attachment_entity (entity_type, entity_id),
  CONSTRAINT fk_attachment_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE units (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL,
  allows_decimal TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE product_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id BIGINT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pcat_parent FOREIGN KEY (parent_id) REFERENCES product_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NULL,
  code VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  brand VARCHAR(150) NULL,
  manufacturer_party_id BIGINT UNSIGNED NULL,
  description TEXT NULL,
  image_attachment_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_products_name (name),
  INDEX idx_products_category (category_id),
  CONSTRAINT fk_product_category FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_product_manufacturer FOREIGN KEY (manufacturer_party_id) REFERENCES parties(id) ON DELETE SET NULL,
  CONSTRAINT fk_product_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE product_variants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  unit_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(80) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  package_size DECIMAL(14,4) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  INDEX idx_variant_product (product_id),
  CONSTRAINT fk_variant_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
  CONSTRAINT fk_variant_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE price_lists (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE product_prices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id BIGINT UNSIGNED NOT NULL,
  price_list_id BIGINT UNSIGNED NOT NULL,
  price BIGINT NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_price_lookup (variant_id, price_list_id, starts_on, ends_on),
  CONSTRAINT fk_price_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_price_list FOREIGN KEY (price_list_id) REFERENCES price_lists(id) ON DELETE RESTRICT,
  CONSTRAINT fk_price_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_price_nonnegative CHECK (price >= 0),
  CONSTRAINT chk_price_dates CHECK (ends_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB;

CREATE TABLE product_cost_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id BIGINT UNSIGNED NOT NULL,
  cost BIGINT NOT NULL,
  effective_on DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_cost_lookup (variant_id, effective_on),
  CONSTRAINT fk_cost_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cost_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_cost_nonnegative CHECK (cost >= 0)
) ENGINE=InnoDB;

CREATE TABLE document_sequences (
  name VARCHAR(60) PRIMARY KEY,
  prefix VARCHAR(30) NOT NULL DEFAULT '',
  current_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
  padding TINYINT UNSIGNED NOT NULL DEFAULT 5
) ENGINE=InnoDB;

CREATE TABLE accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  type ENUM('asset','liability','equity','income','expense') NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_account_parent FOREIGN KEY (parent_id) REFERENCES accounts(id) ON DELETE RESTRICT,
  INDEX idx_accounts_type (type)
) ENGINE=InnoDB;

CREATE TABLE journal_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NOT NULL UNIQUE,
  event_key VARCHAR(190) NOT NULL UNIQUE,
  entry_date DATE NOT NULL,
  description VARCHAR(500) NOT NULL,
  source_type VARCHAR(60) NOT NULL,
  source_id BIGINT UNSIGNED NULL,
  status ENUM('posted','reversed') NOT NULL DEFAULT 'posted',
  reversal_of BIGINT UNSIGNED NULL,
  posted_at DATETIME NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_journal_date (entry_date),
  INDEX idx_journal_source (source_type, source_id),
  CONSTRAINT fk_je_reversal FOREIGN KEY (reversal_of) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_je_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE journal_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  journal_entry_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  party_id BIGINT UNSIGNED NULL,
  debit BIGINT NOT NULL DEFAULT 0,
  credit BIGINT NOT NULL DEFAULT 0,
  description VARCHAR(255) NULL,
  INDEX idx_jl_account (account_id),
  INDEX idx_jl_party (party_id),
  CONSTRAINT fk_jl_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_jl_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_jl_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT chk_jl_amounts CHECK (debit >= 0 AND credit >= 0 AND NOT (debit > 0 AND credit > 0))
) ENGINE=InnoDB;

CREATE TABLE invoices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NULL UNIQUE,
  party_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('direct','partner','collaboration') NOT NULL DEFAULT 'direct',
  partner_id BIGINT UNSIGNED NULL,
  status ENUM('draft','issued','partial','paid','cancelled') NOT NULL DEFAULT 'draft',
  issue_date DATE NULL,
  due_date DATE NULL,
  subtotal BIGINT NOT NULL DEFAULT 0,
  discount_total BIGINT NOT NULL DEFAULT 0,
  shipping_cost BIGINT NOT NULL DEFAULT 0,
  other_cost BIGINT NOT NULL DEFAULT 0,
  grand_total BIGINT NOT NULL DEFAULT 0,
  cost_total BIGINT NOT NULL DEFAULT 0,
  notes TEXT NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  issued_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  INDEX idx_invoice_party_status (party_id, status),
  INDEX idx_invoice_issue_date (issue_date),
  INDEX idx_invoice_due (due_date, status),
  INDEX idx_invoice_partner (partner_id),
  CONSTRAINT fk_invoice_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_invoice_partner FOREIGN KEY (partner_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_invoice_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_invoice_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoice_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  unit_title VARCHAR(80) NULL,
  unit_price BIGINT NOT NULL,
  cost_price BIGINT NOT NULL DEFAULT 0,
  discount BIGINT NOT NULL DEFAULT 0,
  line_total BIGINT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_item_variant (variant_id),
  CONSTRAINT fk_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE RESTRICT,
  CONSTRAINT chk_item_qty CHECK (quantity > 0),
  CONSTRAINT chk_item_amounts CHECK (unit_price >= 0 AND cost_price >= 0 AND discount >= 0)
) ENGINE=InnoDB;

CREATE TABLE invoice_status_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  description VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_ish_invoice (invoice_id),
  CONSTRAINT fk_ish_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ish_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE credit_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  number VARCHAR(50) NOT NULL UNIQUE,
  amount BIGINT NOT NULL,
  reason VARCHAR(500) NOT NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_cn_invoice (invoice_id),
  CONSTRAINT fk_cn_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cn_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cn_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_cn_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NOT NULL UNIQUE,
  type ENUM('receipt','payment') NOT NULL,
  party_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,
  method ENUM('cash','card','bank_transfer','online','cheque','other') NOT NULL,
  treasury_account_id BIGINT UNSIGNED NULL,
  payment_date DATETIME NOT NULL,
  tracking_number VARCHAR(120) NULL,
  reference_type VARCHAR(60) NULL,
  reference_id BIGINT UNSIGNED NULL,
  duplicate_hash VARCHAR(64) NULL UNIQUE,
  status ENUM('draft','posted','void') NOT NULL DEFAULT 'draft',
  attachment_id BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  posted_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_payment_party_date (party_id, payment_date),
  INDEX idx_payment_reference (reference_type, reference_id),
  INDEX idx_payment_status (status),
  CONSTRAINT fk_payment_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_treasury FOREIGN KEY (treasury_account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_payment_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE payment_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_payment_invoice (payment_id, invoice_id),
  INDEX idx_alloc_invoice (invoice_id),
  CONSTRAINT fk_alloc_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_alloc_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
  CONSTRAINT chk_alloc_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE commission_rules (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  partner_id BIGINT UNSIGNED NULL,
  product_id BIGINT UNSIGNED NULL,
  category_id BIGINT UNSIGNED NULL,
  channel ENUM('direct','partner','collaboration') NULL,
  calculation_type ENUM('percent_sales','percent_profit','fixed_unit','hybrid') NOT NULL,
  rate DECIMAL(9,4) NOT NULL DEFAULT 0,
  fixed_amount BIGINT NOT NULL DEFAULT 0,
  min_amount BIGINT NULL,
  max_amount BIGINT NULL,
  threshold_amount BIGINT NOT NULL DEFAULT 0,
  priority INT NOT NULL DEFAULT 100,
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_commission_match (partner_id, channel, is_active, starts_on, ends_on, priority),
  CONSTRAINT fk_cr_partner FOREIGN KEY (partner_id) REFERENCES parties(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_category FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE commission_rule_conditions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule_id BIGINT UNSIGNED NOT NULL,
  condition_key VARCHAR(80) NOT NULL,
  operator VARCHAR(20) NOT NULL DEFAULT 'equals',
  condition_value VARCHAR(255) NOT NULL,
  CONSTRAINT fk_crc_rule FOREIGN KEY (rule_id) REFERENCES commission_rules(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE commission_calculations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL UNIQUE,
  partner_id BIGINT UNSIGNED NOT NULL,
  rule_id BIGINT UNSIGNED NULL,
  policy ENUM('collection','invoice') NOT NULL DEFAULT 'collection',
  basis_amount BIGINT NOT NULL DEFAULT 0,
  gross_profit BIGINT NOT NULL DEFAULT 0,
  accrued_amount BIGINT NOT NULL DEFAULT 0,
  eligible_amount BIGINT NOT NULL DEFAULT 0,
  paid_amount BIGINT NOT NULL DEFAULT 0,
  adjusted_amount BIGINT NOT NULL DEFAULT 0,
  formula_snapshot JSON NOT NULL,
  status ENUM('calculated','eligible','approved','paid','reversed') NOT NULL DEFAULT 'calculated',
  journal_entry_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  INDEX idx_cc_partner (partner_id, status),
  CONSTRAINT fk_cc_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cc_partner FOREIGN KEY (partner_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cc_rule FOREIGN KEY (rule_id) REFERENCES commission_rules(id) ON DELETE SET NULL,
  CONSTRAINT fk_cc_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE commission_adjustments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  calculation_id BIGINT UNSIGNED NOT NULL,
  type ENUM('increase','decrease') NOT NULL,
  amount BIGINT NOT NULL,
  reason VARCHAR(500) NOT NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_ca_calc FOREIGN KEY (calculation_id) REFERENCES commission_calculations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ca_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ca_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_ca_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE commission_payouts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NOT NULL UNIQUE,
  partner_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,
  status ENUM('draft','posted','void') NOT NULL DEFAULT 'draft',
  payment_id BIGINT UNSIGNED NULL UNIQUE,
  journal_entry_id BIGINT UNSIGNED NULL,
  notes VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  posted_at DATETIME NULL,
  INDEX idx_cp_partner (partner_id),
  CONSTRAINT fk_cp_partner FOREIGN KEY (partner_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cp_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cp_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_cp_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE commission_payout_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payout_id BIGINT UNSIGNED NOT NULL,
  calculation_id BIGINT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,
  UNIQUE KEY uq_payout_calc (payout_id, calculation_id),
  CONSTRAINT fk_cpi_payout FOREIGN KEY (payout_id) REFERENCES commission_payouts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cpi_calc FOREIGN KEY (calculation_id) REFERENCES commission_calculations(id) ON DELETE RESTRICT,
  CONSTRAINT chk_cpi_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE expense_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  account_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_ec_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE expenses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(50) NOT NULL UNIQUE,
  category_id BIGINT UNSIGNED NOT NULL,
  party_id BIGINT UNSIGNED NULL,
  title VARCHAR(190) NOT NULL,
  amount BIGINT NOT NULL,
  expense_date DATE NOT NULL,
  payment_method ENUM('cash','card','bank_transfer','online','cheque','other') NOT NULL,
  treasury_account_id BIGINT UNSIGNED NULL,
  receipt_number VARCHAR(120) NULL,
  attachment_id BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  status ENUM('draft','posted','void') NOT NULL DEFAULT 'draft',
  payment_id BIGINT UNSIGNED NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  posted_at DATETIME NULL,
  INDEX idx_expense_date (expense_date),
  INDEX idx_expense_category (category_id),
  CONSTRAINT fk_expense_category FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON DELETE RESTRICT,
  CONSTRAINT fk_expense_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE SET NULL,
  CONSTRAINT fk_expense_treasury FOREIGN KEY (treasury_account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_expense_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
  CONSTRAINT fk_expense_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_expense_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_expense_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE checks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('received','paid') NOT NULL,
  number VARCHAR(80) NOT NULL,
  sayad_id VARCHAR(40) NULL,
  amount BIGINT NOT NULL,
  issue_date DATE NULL,
  due_date DATE NOT NULL,
  bank VARCHAR(120) NULL,
  branch VARCHAR(120) NULL,
  drawer VARCHAR(190) NULL,
  payee VARCHAR(190) NULL,
  party_id BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NULL,
  payment_id BIGINT UNSIGNED NULL,
  treasury_account_id BIGINT UNSIGNED NULL,
  status ENUM('registered','pending','transferred','cleared','bounced','returned','cancelled') NOT NULL DEFAULT 'registered',
  attachment_id BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_check_identity (type, number, bank, party_id),
  INDEX idx_check_due (due_date, status),
  INDEX idx_check_party (party_id),
  CONSTRAINT fk_check_party FOREIGN KEY (party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_check_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
  CONSTRAINT fk_check_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
  CONSTRAINT fk_check_treasury FOREIGN KEY (treasury_account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_check_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_check_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE check_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  check_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NOT NULL,
  event_date DATETIME NOT NULL,
  description VARCHAR(500) NULL,
  journal_entry_id BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_ce_check (check_id),
  CONSTRAINT fk_ce_check FOREIGN KEY (check_id) REFERENCES checks(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ce_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ce_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(60) NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NULL,
  entity_type VARCHAR(60) NULL,
  entity_id BIGINT UNSIGNED NULL,
  due_at DATETIME NULL,
  event_key VARCHAR(190) NULL UNIQUE,
  created_at DATETIME NOT NULL,
  INDEX idx_notification_due (due_at)
) ENGINE=InnoDB;

CREATE TABLE notification_recipients (
  notification_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  read_at DATETIME NULL,
  PRIMARY KEY (notification_id, user_id),
  CONSTRAINT fk_nr_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
  CONSTRAINT fk_nr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notification_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  notification_id BIGINT UNSIGNED NOT NULL,
  channel VARCHAR(30) NOT NULL DEFAULT 'panel',
  status VARCHAR(30) NOT NULL,
  payload JSON NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_nl_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE idempotency_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  request_key VARCHAR(100) NOT NULL,
  route VARCHAR(190) NOT NULL,
  response_reference VARCHAR(190) NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_idempotency (user_id, request_key, route),
  CONSTRAINT fk_idem_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
