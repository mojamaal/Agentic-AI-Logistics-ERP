-- =====================================================================
-- CALISHIP - Freight Forwarding ERP
-- Database: caliship-ai
-- Engine: InnoDB, Charset: utf8mb4
--
-- INSTALL:  php database/install.php          (creates DB + schema + demo data)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `caliship-ai` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `caliship-ai`;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- SYSTEM: branches, users, audit, settings, numbering, reference data
-- ---------------------------------------------------------------------
CREATE TABLE `branches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `role` VARCHAR(30) NOT NULL DEFAULT 'operations',
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL COMMENT 'set for customer-portal users',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `login_attempts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`username`, `attempted_at`), INDEX (`ip_address`, `attempted_at`)
) ENGINE=InnoDB;

CREATE TABLE `activity_log` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(40) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT,
  `field_name` VARCHAR(80) DEFAULT NULL,
  `old_value` VARCHAR(255) DEFAULT NULL,
  `new_value` VARCHAR(255) DEFAULT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entity_type`, `entity_id`), INDEX (`user_id`), INDEX (`created_at`), INDEX (`action`)
) ENGINE=InnoDB;

CREATE TABLE `settings` (
  `setting_key` VARCHAR(80) PRIMARY KEY,
  `setting_value` TEXT
) ENGINE=InnoDB;

CREATE TABLE `document_sequences` (
  `seq_key` VARCHAR(60) PRIMARY KEY,
  `next_value` INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `currencies` (
  `code` CHAR(3) PRIMARY KEY,
  `name` VARCHAR(60) NOT NULL,
  `symbol` VARCHAR(8) NOT NULL,
  `rate_to_base` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `is_base` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `tax_codes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(80) NOT NULL,
  `rate` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `ports` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `country` VARCHAR(80) NOT NULL,
  `port_type` ENUM('seaport','airport','inland','city') NOT NULL DEFAULT 'seaport',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `partners` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `partner_type` ENUM('shipping_line','airline','agent','trucking','terminal','customs_broker','insurer','warehouse','other') NOT NULL DEFAULT 'other',
  `country` VARCHAR(80) DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `services` VARCHAR(255) DEFAULT NULL,
  `payment_terms_days` INT NOT NULL DEFAULT 30,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `bank_details` TEXT,
  `rating` TINYINT UNSIGNED DEFAULT NULL COMMENT '1-5 performance score',
  `notes` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`partner_type`)
) ENGINE=InnoDB;

CREATE TABLE `charge_codes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `category` ENUM('freight','origin','destination','customs','transport','warehouse','documentation','insurance','disbursement','other') NOT NULL DEFAULT 'other',
  `basis` ENUM('shipment','kg','cbm','container','package','percent','day') NOT NULL DEFAULT 'shipment',
  `tax_code_id` INT UNSIGNED DEFAULT NULL,
  `rev_account` VARCHAR(10) NOT NULL DEFAULT '4050',
  `cost_account` VARCHAR(10) NOT NULL DEFAULT '5090',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (`tax_code_id`) REFERENCES `tax_codes`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CRM: customers, contacts, agreements, leads
-- ---------------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `customer_type` ENUM('importer','exporter','manufacturer','trading_company','retailer','other') NOT NULL DEFAULT 'importer',
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `country` VARCHAR(80) NOT NULL DEFAULT 'Sri Lanka',
  `reg_no` VARCHAR(60) DEFAULT NULL COMMENT 'business registration no.',
  `tax_no` VARCHAR(60) DEFAULT NULL,
  `billing_address` VARCHAR(255) DEFAULT NULL,
  `billing_email` VARCHAR(150) DEFAULT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `payment_terms_days` INT NOT NULL DEFAULT 0,
  `credit_limit` DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'in base currency; 0 = no credit',
  `owner_id` INT UNSIGNED DEFAULT NULL COMMENT 'account manager',
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`name`),
  FOREIGN KEY (`owner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`branch_id`) REFERENCES `branches`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE `users` ADD FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL;

CREATE TABLE `customer_contacts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `role` VARCHAR(80) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `customer_agreements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `mode` ENUM('sea','air','road') NOT NULL DEFAULT 'sea',
  `origin_port_id` INT UNSIGNED DEFAULT NULL,
  `dest_port_id` INT UNSIGNED DEFAULT NULL,
  `equipment` VARCHAR(10) DEFAULT NULL COMMENT '20GP / 40HC / LCL / AIR ...',
  `charge_code_id` INT UNSIGNED DEFAULT NULL COMMENT 'null = main freight',
  `sell_rate` DECIMAL(14,2) NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `min_charge` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `valid_from` DATE NOT NULL,
  `valid_to` DATE NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`origin_port_id`) REFERENCES `ports`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`dest_port_id`) REFERENCES `ports`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `leads` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `lead_no` VARCHAR(20) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `company_name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `source` VARCHAR(40) DEFAULT NULL,
  `direction` ENUM('import','export') NOT NULL DEFAULT 'import',
  `mode` ENUM('sea','air','road') NOT NULL DEFAULT 'sea',
  `shipment_type` VARCHAR(10) DEFAULT NULL,
  `origin_port_id` INT UNSIGNED DEFAULT NULL,
  `dest_port_id` INT UNSIGNED DEFAULT NULL,
  `cargo_desc` VARCHAR(255) DEFAULT NULL,
  `est_weight_kg` DECIMAL(12,2) DEFAULT NULL,
  `est_cbm` DECIMAL(10,3) DEFAULT NULL,
  `est_value` DECIMAL(14,2) DEFAULT NULL COMMENT 'expected revenue (base currency)',
  `expected_close` DATE DEFAULT NULL,
  `stage` ENUM('new','qualified','quoted','follow_up','won','lost') NOT NULL DEFAULT 'new',
  `lost_reason` VARCHAR(255) DEFAULT NULL,
  `owner_id` INT UNSIGNED DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`stage`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`owner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `lead_activities` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `lead_id` INT UNSIGNED NOT NULL,
  `activity_type` ENUM('note','call','email','meeting','stage') NOT NULL DEFAULT 'note',
  `note` VARCHAR(500) NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- TASKS, APPROVALS, NOTIFICATIONS
-- ---------------------------------------------------------------------
CREATE TABLE `tasks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(200) NOT NULL,
  `description` VARCHAR(500) DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `priority` ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
  `status` ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
  `assigned_user_id` INT UNSIGNED DEFAULT NULL,
  `assigned_role` VARCHAR(30) DEFAULT NULL,
  `entity_type` VARCHAR(40) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `dedupe_key` VARCHAR(120) DEFAULT NULL UNIQUE,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `due_date`), INDEX (`assigned_user_id`), INDEX (`assigned_role`)
) ENGINE=InnoDB;

CREATE TABLE `approval_rules` (
  `rule_key` VARCHAR(40) PRIMARY KEY,
  `label` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `threshold` DECIMAL(12,2) DEFAULT NULL,
  `threshold_unit` VARCHAR(12) DEFAULT NULL,
  `approver_role` VARCHAR(30) NOT NULL DEFAULT 'owner'
) ENGINE=InnoDB;

CREATE TABLE `approvals` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rule_key` VARCHAR(40) NOT NULL,
  `entity_type` VARCHAR(40) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `details` VARCHAR(500) DEFAULT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `requested_by` INT UNSIGNED DEFAULT NULL,
  `approver_role` VARCHAR(30) NOT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `decided_by` INT UNSIGNED DEFAULT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `decision_note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`), INDEX (`entity_type`, `entity_id`)
) ENGINE=InnoDB;

CREATE TABLE `notifications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `role` VARCHAR(30) DEFAULT NULL,
  `title` VARCHAR(200) NOT NULL,
  `body` VARCHAR(500) DEFAULT NULL,
  `link` VARCHAR(255) DEFAULT NULL,
  `severity` ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `dedupe_key` VARCHAR(120) DEFAULT NULL UNIQUE,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`, `is_read`), INDEX (`customer_id`, `is_read`)
) ENGINE=InnoDB;

CREATE TABLE `email_log` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entity_type` VARCHAR(40) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `to_email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `body` TEXT,
  `status` ENUM('sent','queued','failed') NOT NULL DEFAULT 'queued',
  `error` VARCHAR(255) DEFAULT NULL,
  `sent_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entity_type`, `entity_id`)
) ENGINE=InnoDB;

CREATE TABLE `attachments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entity_type` VARCHAR(40) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(40) DEFAULT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `orig_name` VARCHAR(200) NOT NULL,
  `mime` VARCHAR(100) DEFAULT NULL,
  `size` INT UNSIGNED DEFAULT NULL,
  `caption` VARCHAR(200) DEFAULT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entity_type`, `entity_id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- RATES & TARIFFS
-- ---------------------------------------------------------------------
CREATE TABLE `rates` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `partner_id` INT UNSIGNED NOT NULL COMMENT 'shipping line / airline / trucker',
  `mode` ENUM('sea','air','road') NOT NULL,
  `service` VARCHAR(60) DEFAULT NULL,
  `origin_port_id` INT UNSIGNED NOT NULL,
  `dest_port_id` INT UNSIGNED NOT NULL,
  `equipment` VARCHAR(10) NOT NULL COMMENT '20GP,40GP,40HC,LCL,AIR,FTL',
  `basis` ENUM('container','cbm','kg','shipment') NOT NULL DEFAULT 'container',
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `buy_rate` DECIMAL(14,2) NOT NULL,
  `sell_rate` DECIMAL(14,2) NOT NULL,
  `min_charge` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `transit_days` SMALLINT UNSIGNED DEFAULT NULL,
  `valid_from` DATE NOT NULL,
  `valid_to` DATE NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mode`, `origin_port_id`, `dest_port_id`),
  FOREIGN KEY (`partner_id`) REFERENCES `partners`(`id`),
  FOREIGN KEY (`origin_port_id`) REFERENCES `ports`(`id`),
  FOREIGN KEY (`dest_port_id`) REFERENCES `ports`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `rate_breaks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rate_id` INT UNSIGNED NOT NULL,
  `min_qty` DECIMAL(12,2) NOT NULL COMMENT 'e.g. kg threshold for air weight breaks',
  `buy_rate` DECIMAL(14,2) NOT NULL,
  `sell_rate` DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (`rate_id`) REFERENCES `rates`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `rate_surcharges` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rate_id` INT UNSIGNED NOT NULL,
  `charge_code_id` INT UNSIGNED NOT NULL,
  `basis` ENUM('shipment','kg','cbm','container','package','percent','day') NOT NULL DEFAULT 'container',
  `buy_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `sell_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `side` ENUM('origin','freight','destination') NOT NULL DEFAULT 'origin',
  FOREIGN KEY (`rate_id`) REFERENCES `rates`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`charge_code_id`) REFERENCES `charge_codes`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- QUOTATIONS
-- ---------------------------------------------------------------------
CREATE TABLE `quotations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `quote_no` VARCHAR(24) NOT NULL,
  `revision` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `parent_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `lead_id` INT UNSIGNED DEFAULT NULL,
  `direction` ENUM('import','export') NOT NULL DEFAULT 'import',
  `mode` ENUM('sea','air','road') NOT NULL DEFAULT 'sea',
  `shipment_type` ENUM('FCL','LCL','AIR','ROAD') NOT NULL DEFAULT 'FCL',
  `incoterm` VARCHAR(5) DEFAULT NULL,
  `origin_port_id` INT UNSIGNED DEFAULT NULL,
  `dest_port_id` INT UNSIGNED DEFAULT NULL,
  `carrier_id` INT UNSIGNED DEFAULT NULL,
  `rate_id` INT UNSIGNED DEFAULT NULL,
  `cargo_desc` VARCHAR(255) DEFAULT NULL,
  `packages` INT UNSIGNED DEFAULT NULL,
  `gross_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `volume_cbm` DECIMAL(10,3) NOT NULL DEFAULT 0,
  `chargeable_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `equipment_desc` VARCHAR(60) DEFAULT NULL COMMENT 'e.g. 1 x 40HC',
  `is_dg` TINYINT(1) NOT NULL DEFAULT 0,
  `transit_days` SMALLINT UNSIGNED DEFAULT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `validity_date` DATE DEFAULT NULL,
  `payment_terms` VARCHAR(120) DEFAULT NULL,
  `status` ENUM('draft','pending_approval','approved','sent','accepted','rejected','expired','revised','converted') NOT NULL DEFAULT 'draft',
  `total_buy` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_sell` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `margin` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `margin_pct` DECIMAL(7,2) NOT NULL DEFAULT 0,
  `notes` VARCHAR(500) DEFAULT NULL,
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `owner_id` INT UNSIGNED DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`quote_no`), INDEX (`status`), INDEX (`customer_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`lead_id`) REFERENCES `leads`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `quotation_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `quotation_id` INT UNSIGNED NOT NULL,
  `section` ENUM('freight','origin','destination','customs','transport','other') NOT NULL DEFAULT 'freight',
  `charge_code_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `basis` VARCHAR(20) DEFAULT NULL,
  `qty` DECIMAL(12,3) NOT NULL DEFAULT 1,
  `buy_unit` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `sell_unit` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `buy_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `sell_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `sort` SMALLINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`quotation_id`) REFERENCES `quotations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SHIPMENTS (the central job record) and everything hanging off it
-- ---------------------------------------------------------------------
CREATE TABLE `consolidations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `consol_no` VARCHAR(24) NOT NULL UNIQUE,
  `mode` ENUM('sea','air') NOT NULL DEFAULT 'sea',
  `direction` ENUM('import','export') NOT NULL DEFAULT 'import',
  `master_doc_no` VARCHAR(40) DEFAULT NULL COMMENT 'MBL / MAWB',
  `carrier_id` INT UNSIGNED DEFAULT NULL,
  `vessel` VARCHAR(80) DEFAULT NULL,
  `voyage` VARCHAR(30) DEFAULT NULL,
  `flight_no` VARCHAR(20) DEFAULT NULL,
  `origin_port_id` INT UNSIGNED DEFAULT NULL,
  `dest_port_id` INT UNSIGNED DEFAULT NULL,
  `container_id` INT UNSIGNED DEFAULT NULL,
  `etd` DATE DEFAULT NULL, `eta` DATE DEFAULT NULL, `atd` DATE DEFAULT NULL, `ata` DATE DEFAULT NULL,
  `status` ENUM('open','closed','departed','arrived','deconsolidated','cancelled') NOT NULL DEFAULT 'open',
  `alloc_method` ENUM('cbm','kg','equal') NOT NULL DEFAULT 'cbm',
  `capacity_cbm` DECIMAL(10,2) DEFAULT NULL,
  `capacity_kg` DECIMAL(12,2) DEFAULT NULL,
  `deconsolidated_at` DATETIME DEFAULT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `containers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `container_no` VARCHAR(15) NOT NULL UNIQUE,
  `type_code` VARCHAR(10) NOT NULL DEFAULT '40HC',
  `line_id` INT UNSIGNED DEFAULT NULL,
  `seal_no` VARCHAR(30) DEFAULT NULL,
  `condition_status` ENUM('good','damaged','under_repair') NOT NULL DEFAULT 'good',
  `status` ENUM('empty','booked','loaded','in_transit','at_port','delivered','empty_returned') NOT NULL DEFAULT 'booked',
  `location` VARCHAR(120) DEFAULT NULL,
  `gate_in_date` DATE DEFAULT NULL,
  `loaded_date` DATE DEFAULT NULL,
  `discharge_date` DATE DEFAULT NULL COMMENT 'demurrage clock starts',
  `gate_out_date` DATE DEFAULT NULL COMMENT 'detention clock starts',
  `empty_return_date` DATE DEFAULT NULL,
  `free_days_demurrage` SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  `free_days_detention` SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  `demurrage_rate` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `detention_rate` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `rate_currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `consolidation_id` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`consolidation_id`) REFERENCES `consolidations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE `consolidations` ADD FOREIGN KEY (`container_id`) REFERENCES `containers`(`id`) ON DELETE SET NULL;

CREATE TABLE `shipments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_no` VARCHAR(24) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `quotation_id` INT UNSIGNED DEFAULT NULL,
  `consolidation_id` INT UNSIGNED DEFAULT NULL,
  `direction` ENUM('import','export') NOT NULL DEFAULT 'import',
  `mode` ENUM('sea','air','road') NOT NULL DEFAULT 'sea',
  `shipment_type` ENUM('FCL','LCL','AIR','ROAD') NOT NULL DEFAULT 'FCL',
  `incoterm` VARCHAR(5) DEFAULT NULL,
  `status` ENUM('booked','in_progress','in_transit','arrived','delivered','closed','cancelled') NOT NULL DEFAULT 'booked',
  `shipper_name` VARCHAR(150) DEFAULT NULL,
  `shipper_address` VARCHAR(255) DEFAULT NULL,
  `consignee_name` VARCHAR(150) DEFAULT NULL,
  `consignee_address` VARCHAR(255) DEFAULT NULL,
  `notify_party` VARCHAR(200) DEFAULT NULL,
  `origin_port_id` INT UNSIGNED DEFAULT NULL,
  `dest_port_id` INT UNSIGNED DEFAULT NULL,
  `place_of_receipt` VARCHAR(120) DEFAULT NULL,
  `place_of_delivery` VARCHAR(120) DEFAULT NULL,
  `carrier_id` INT UNSIGNED DEFAULT NULL,
  `agent_id` INT UNSIGNED DEFAULT NULL COMMENT 'overseas agent',
  `vessel` VARCHAR(80) DEFAULT NULL,
  `voyage` VARCHAR(30) DEFAULT NULL,
  `flight_no` VARCHAR(20) DEFAULT NULL,
  `booking_ref` VARCHAR(40) DEFAULT NULL COMMENT 'carrier booking confirmation',
  `master_doc_no` VARCHAR(40) DEFAULT NULL COMMENT 'MBL / MAWB',
  `house_doc_no` VARCHAR(40) DEFAULT NULL COMMENT 'HBL / HAWB',
  `cargo_desc` VARCHAR(255) DEFAULT NULL,
  `hs_code` VARCHAR(20) DEFAULT NULL,
  `marks` VARCHAR(255) DEFAULT NULL,
  `packages` INT UNSIGNED NOT NULL DEFAULT 0,
  `package_type` VARCHAR(30) DEFAULT 'Cartons',
  `gross_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `volume_cbm` DECIMAL(10,3) NOT NULL DEFAULT 0,
  `volumetric_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `chargeable_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `declared_value` DECIMAL(14,2) DEFAULT NULL,
  `declared_currency` CHAR(3) DEFAULT 'USD',
  `is_dg` TINYINT(1) NOT NULL DEFAULT 0,
  `dg_class` VARCHAR(10) DEFAULT NULL,
  `dg_un_no` VARCHAR(10) DEFAULT NULL,
  `dg_packing_group` VARCHAR(5) DEFAULT NULL,
  `dg_shipping_name` VARCHAR(150) DEFAULT NULL,
  `dg_status` ENUM('n/a','pending','approved','rejected') NOT NULL DEFAULT 'n/a',
  `cargo_accepted` ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending' COMMENT 'air: acceptance at airline cargo terminal',
  `security_status` ENUM('pending','cleared','hold') NOT NULL DEFAULT 'pending',
  `customs_status` ENUM('not_started','in_progress','cleared') NOT NULL DEFAULT 'not_started',
  `cutoff_date` DATE DEFAULT NULL,
  `etd` DATE DEFAULT NULL, `eta` DATE DEFAULT NULL, `atd` DATE DEFAULT NULL, `ata` DATE DEFAULT NULL,
  `delivery_due` DATE DEFAULT NULL,
  `delivered_at` DATE DEFAULT NULL,
  `owner_id` INT UNSIGNED DEFAULT NULL COMMENT 'job owner',
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `dest_branch_id` INT UNSIGNED DEFAULT NULL COMMENT 'inter-branch handover',
  `notes` VARCHAR(500) DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`status`), INDEX (`customer_id`), INDEX (`mode`), INDEX (`etd`), INDEX (`eta`), INDEX (`created_at`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`quotation_id`) REFERENCES `quotations`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`consolidation_id`) REFERENCES `consolidations`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`owner_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;
ALTER TABLE `quotations` ADD FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE SET NULL;

CREATE TABLE `consol_costs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `consolidation_id` INT UNSIGNED NOT NULL,
  `charge_code_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `partner_id` INT UNSIGNED DEFAULT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `amount` DECIMAL(14,2) NOT NULL,
  `allocated_at` DATETIME DEFAULT NULL,
  FOREIGN KEY (`consolidation_id`) REFERENCES `consolidations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `shipment_packages` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `pieces` INT UNSIGNED NOT NULL DEFAULT 1,
  `package_type` VARCHAR(30) DEFAULT NULL,
  `length_cm` DECIMAL(8,1) DEFAULT NULL,
  `width_cm` DECIMAL(8,1) DEFAULT NULL,
  `height_cm` DECIMAL(8,1) DEFAULT NULL,
  `weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'total for the line',
  `volume_cbm` DECIMAL(10,3) NOT NULL DEFAULT 0,
  `description` VARCHAR(150) DEFAULT NULL,
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `shipment_containers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `container_id` INT UNSIGNED NOT NULL,
  `packages` INT UNSIGNED DEFAULT NULL,
  `weight_kg` DECIMAL(12,2) DEFAULT NULL,
  `volume_cbm` DECIMAL(10,3) DEFAULT NULL,
  UNIQUE KEY (`shipment_id`, `container_id`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`container_id`) REFERENCES `containers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `workflow_steps` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `direction` ENUM('import','export') NOT NULL,
  `mode` ENUM('sea','air','road','all') NOT NULL DEFAULT 'all',
  `seq` SMALLINT UNSIGNED NOT NULL,
  `code` VARCHAR(30) NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `dept` VARCHAR(30) NOT NULL DEFAULT 'operations',
  `anchor` ENUM('booking','etd','eta') NOT NULL DEFAULT 'booking',
  `offset_days` SMALLINT NOT NULL DEFAULT 0,
  `customer_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  INDEX (`direction`, `mode`, `seq`)
) ENGINE=InnoDB;

CREATE TABLE `shipment_milestones` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `seq` SMALLINT UNSIGNED NOT NULL,
  `code` VARCHAR(30) NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `dept` VARCHAR(30) DEFAULT NULL,
  `status` ENUM('pending','in_progress','completed','delayed','skipped') NOT NULL DEFAULT 'pending',
  `expected_date` DATE DEFAULT NULL,
  `actual_date` DATE DEFAULT NULL,
  `responsible_user_id` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `delay_reason` VARCHAR(255) DEFAULT NULL,
  `customer_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `completed_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`shipment_id`, `seq`), INDEX (`status`, `expected_date`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `tracking_events` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `event_time` DATETIME NOT NULL,
  `location` VARCHAR(120) DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `source` ENUM('manual','carrier','api') NOT NULL DEFAULT 'manual',
  `customer_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  INDEX (`shipment_id`, `event_time`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Cost sheet: one row per selling charge (revenue) or buying charge (expense)
CREATE TABLE `shipment_charges` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `side` ENUM('sell','buy') NOT NULL,
  `charge_code_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `partner_id` INT UNSIGNED DEFAULT NULL COMMENT 'supplier (buy side)',
  `qty` DECIMAL(12,3) NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'estimated / billable amount in line currency (excl. tax)',
  `amount_base` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_code_id` INT UNSIGNED DEFAULT NULL,
  `tax_rate` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `actual_amount` DECIMAL(14,2) DEFAULT NULL COMMENT 'buy side: confirmed by supplier invoice',
  `actual_base` DECIMAL(14,2) DEFAULT NULL,
  `status` ENUM('estimated','approved','invoiced','billed','void') NOT NULL DEFAULT 'estimated',
  `is_disbursement` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'paid on behalf of customer',
  `source` ENUM('quotation','manual','consolidation','transport','customs','warehouse','demurrage') NOT NULL DEFAULT 'manual',
  `consol_cost_id` INT UNSIGNED DEFAULT NULL,
  `invoice_id` INT UNSIGNED DEFAULT NULL,
  `bill_id` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`shipment_id`, `side`), INDEX (`status`), INDEX (`invoice_id`), INDEX (`bill_id`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- DOCUMENTS
-- ---------------------------------------------------------------------
CREATE TABLE `documents` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `doc_type` VARCHAR(30) NOT NULL,
  `doc_no` VARCHAR(60) DEFAULT NULL,
  `title` VARCHAR(150) NOT NULL,
  `status` ENUM('draft','pending_approval','approved','issued','received','void') NOT NULL DEFAULT 'draft',
  `version` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `source` ENUM('generated','uploaded') NOT NULL DEFAULT 'generated',
  `file_path` VARCHAR(255) DEFAULT NULL,
  `file_name` VARCHAR(200) DEFAULT NULL,
  `data_json` MEDIUMTEXT DEFAULT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `customer_visible` TINYINT(1) NOT NULL DEFAULT 0,
  `uploaded_via` ENUM('staff','portal') NOT NULL DEFAULT 'staff',
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `issued_at` DATETIME DEFAULT NULL,
  `emailed_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`shipment_id`, `doc_type`), INDEX (`status`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `document_versions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `document_id` INT UNSIGNED NOT NULL,
  `version` SMALLINT UNSIGNED NOT NULL,
  `data_json` MEDIUMTEXT DEFAULT NULL,
  `file_path` VARCHAR(255) DEFAULT NULL,
  `file_name` VARCHAR(200) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`document_id`) REFERENCES `documents`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `document_requirements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `direction` ENUM('import','export') NOT NULL,
  `mode` ENUM('sea','air','road','all') NOT NULL DEFAULT 'all',
  `doc_type` VARCHAR(30) NOT NULL,
  `needed_by` VARCHAR(30) NOT NULL DEFAULT 'departure' COMMENT 'booking | departure | arrival | clearance',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CUSTOMS
-- ---------------------------------------------------------------------
CREATE TABLE `customs_clearances` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `clr_no` VARCHAR(24) NOT NULL UNIQUE,
  `shipment_id` INT UNSIGNED NOT NULL,
  `clr_type` ENUM('import','export') NOT NULL DEFAULT 'import',
  `broker_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('docs_pending','docs_checked','declaration_prepared','submitted','query','examination','duty_assessed','released','cargo_released','cancelled') NOT NULL DEFAULT 'docs_pending',
  `declaration_no` VARCHAR(40) DEFAULT NULL,
  `declaration_date` DATE DEFAULT NULL,
  `hs_code` VARCHAR(20) DEFAULT NULL,
  `customs_value` DECIMAL(14,2) DEFAULT NULL,
  `value_currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `duty_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `vat_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `other_taxes` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `duty_paid` TINYINT(1) NOT NULL DEFAULT 0,
  `query_notes` VARCHAR(500) DEFAULT NULL,
  `released_at` DATE DEFAULT NULL,
  `cargo_released_at` DATE DEFAULT NULL,
  `assigned_to` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`status`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `customs_checklist` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `clearance_id` INT UNSIGNED NOT NULL,
  `doc_type` VARCHAR(40) NOT NULL,
  `item_status` ENUM('missing','received','checked','not_required') NOT NULL DEFAULT 'missing',
  `notes` VARCHAR(255) DEFAULT NULL,
  FOREIGN KEY (`clearance_id`) REFERENCES `customs_clearances`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `customs_log` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `clearance_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(30) NOT NULL,
  `note` VARCHAR(500) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`clearance_id`) REFERENCES `customs_clearances`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- TRANSPORT & FLEET
-- ---------------------------------------------------------------------
CREATE TABLE `vehicles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `reg_no` VARCHAR(20) NOT NULL UNIQUE,
  `vehicle_type` VARCHAR(40) NOT NULL DEFAULT 'Lorry',
  `make_model` VARCHAR(80) DEFAULT NULL,
  `capacity_kg` DECIMAL(10,0) DEFAULT NULL,
  `capacity_cbm` DECIMAL(8,1) DEFAULT NULL,
  `ownership` ENUM('own','third_party') NOT NULL DEFAULT 'own',
  `partner_id` INT UNSIGNED DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('available','on_trip','maintenance','inactive') NOT NULL DEFAULT 'available',
  `odometer` INT UNSIGNED NOT NULL DEFAULT 0,
  `insurance_no` VARCHAR(40) DEFAULT NULL,
  `insurance_expiry` DATE DEFAULT NULL,
  `licence_expiry` DATE DEFAULT NULL COMMENT 'revenue licence',
  `emission_expiry` DATE DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE `drivers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `nic` VARCHAR(20) DEFAULT NULL,
  `licence_no` VARCHAR(30) DEFAULT NULL,
  `licence_class` VARCHAR(20) DEFAULT NULL,
  `licence_expiry` DATE DEFAULT NULL,
  `employment` ENUM('employee','contract') NOT NULL DEFAULT 'employee',
  `partner_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('active','on_leave','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

CREATE TABLE `transport_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `trip_no` VARCHAR(24) NOT NULL UNIQUE,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `trip_type` ENUM('pickup','delivery','transfer','port_haulage') NOT NULL DEFAULT 'delivery',
  `vehicle_id` INT UNSIGNED DEFAULT NULL,
  `driver_id` INT UNSIGNED DEFAULT NULL,
  `partner_id` INT UNSIGNED DEFAULT NULL COMMENT 'outsourced haulier',
  `container_id` INT UNSIGNED DEFAULT NULL,
  `pickup_address` VARCHAR(255) DEFAULT NULL,
  `delivery_address` VARCHAR(255) DEFAULT NULL,
  `scheduled_at` DATETIME DEFAULT NULL,
  `departed_at` DATETIME DEFAULT NULL,
  `arrived_at` DATETIME DEFAULT NULL,
  `delivered_at` DATETIME DEFAULT NULL,
  `status` ENUM('planned','assigned','in_transit','delivered','cancelled','failed') NOT NULL DEFAULT 'planned',
  `cargo_desc` VARCHAR(200) DEFAULT NULL,
  `packages` INT UNSIGNED DEFAULT NULL,
  `distance_km` DECIMAL(8,1) DEFAULT NULL,
  `cost_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `cost_currency` CHAR(3) NOT NULL DEFAULT 'LKR',
  `cost_posted` TINYINT(1) NOT NULL DEFAULT 0,
  `pod_received_by` VARCHAR(100) DEFAULT NULL,
  `pod_notes` VARCHAR(255) DEFAULT NULL,
  `pod_file` VARCHAR(255) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `scheduled_at`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `vehicle_expenses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `trip_id` INT UNSIGNED DEFAULT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `expense_type` ENUM('fuel','maintenance','toll','insurance','licence','tyres','other') NOT NULL DEFAULT 'fuel',
  `expense_date` DATE NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `litres` DECIMAL(8,2) DEFAULT NULL,
  `odometer` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  INDEX (`vehicle_id`, `expense_date`),
  FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `vehicle_maintenance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `service_date` DATE NOT NULL,
  `service_type` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `odometer` INT UNSIGNED DEFAULT NULL,
  `workshop` VARCHAR(100) DEFAULT NULL,
  `next_due_date` DATE DEFAULT NULL,
  `status` ENUM('scheduled','completed') NOT NULL DEFAULT 'completed',
  FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- WAREHOUSE / CFS (customer-owned cargo - not company inventory)
-- ---------------------------------------------------------------------
CREATE TABLE `warehouses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `wh_type` ENUM('warehouse','cfs','yard') NOT NULL DEFAULT 'warehouse',
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `capacity_cbm` DECIMAL(10,1) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `warehouse_locations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `code` VARCHAR(20) NOT NULL,
  `zone` VARCHAR(30) DEFAULT NULL,
  `capacity_cbm` DECIMAL(8,1) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY (`warehouse_id`, `code`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `cargo_receipts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `grn_no` VARCHAR(24) NOT NULL UNIQUE,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `location_id` INT UNSIGNED DEFAULT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `received_at` DATETIME NOT NULL,
  `received_by` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) DEFAULT NULL,
  `packages` INT UNSIGNED NOT NULL,
  `package_type` VARCHAR(30) DEFAULT 'Cartons',
  `weight_kg` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `volume_cbm` DECIMAL(10,3) NOT NULL DEFAULT 0,
  `condition_status` ENUM('good','damaged','short','wet') NOT NULL DEFAULT 'good',
  `condition_notes` VARCHAR(255) DEFAULT NULL,
  `packages_on_hand` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('in_storage','partial','dispatched','loaded') NOT NULL DEFAULT 'in_storage',
  `free_days` SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  `storage_rate` DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'per CBM per day after free days',
  `storage_currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `storage_billed_until` DATE DEFAULT NULL,
  `dispatched_at` DATETIME DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  INDEX (`status`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `warehouse_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `receipt_id` INT UNSIGNED NOT NULL,
  `move_type` ENUM('receive','move','dispatch','load','damage','loss','adjust') NOT NULL,
  `packages` INT NOT NULL DEFAULT 0,
  `from_location_id` INT UNSIGNED DEFAULT NULL,
  `to_location_id` INT UNSIGNED DEFAULT NULL,
  `ref_text` VARCHAR(80) DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`receipt_id`) REFERENCES `cargo_receipts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- INSURANCE & CLAIMS
-- ---------------------------------------------------------------------
CREATE TABLE `cargo_insurance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `policy_no` VARCHAR(40) NOT NULL,
  `shipment_id` INT UNSIGNED NOT NULL,
  `insurer_id` INT UNSIGNED DEFAULT NULL,
  `insured_value` DECIMAL(14,2) NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `premium` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `coverage_type` VARCHAR(60) DEFAULT 'All risks (ICC A)',
  `coverage_from` DATE DEFAULT NULL,
  `coverage_to` DATE DEFAULT NULL,
  `status` ENUM('quoted','active','expired','claimed','cancelled') NOT NULL DEFAULT 'active',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `claims` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `claim_no` VARCHAR(24) NOT NULL UNIQUE,
  `shipment_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `claim_type` ENUM('damage','shortage','loss','delay','other') NOT NULL DEFAULT 'damage',
  `discovered_date` DATE NOT NULL,
  `discovered_location` VARCHAR(120) DEFAULT NULL,
  `description` TEXT,
  `claim_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `responsible_party` VARCHAR(150) DEFAULT NULL,
  `insurance_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('open','investigating','submitted','settled','rejected','closed') NOT NULL DEFAULT 'open',
  `settled_amount` DECIMAL(14,2) DEFAULT NULL,
  `resolution` VARCHAR(500) DEFAULT NULL,
  `resolved_at` DATE DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PORTAL REQUESTS
-- ---------------------------------------------------------------------
CREATE TABLE `portal_requests` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `req_no` VARCHAR(24) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `req_type` ENUM('quote','booking','inquiry') NOT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `details` TEXT,
  `direction` ENUM('import','export') DEFAULT NULL,
  `mode` ENUM('sea','air','road') DEFAULT NULL,
  `origin` VARCHAR(120) DEFAULT NULL,
  `destination` VARCHAR(120) DEFAULT NULL,
  `cargo_desc` VARCHAR(255) DEFAULT NULL,
  `weight_kg` DECIMAL(12,2) DEFAULT NULL,
  `volume_cbm` DECIMAL(10,3) DEFAULT NULL,
  `ready_date` DATE DEFAULT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('new','in_progress','handled','closed') NOT NULL DEFAULT 'new',
  `lead_id` INT UNSIGNED DEFAULT NULL,
  `response` VARCHAR(500) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- FINANCE: AR, AP, GL
-- ---------------------------------------------------------------------
CREATE TABLE `invoices` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_no` VARCHAR(24) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `paid` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `credited` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('draft','issued','partial','paid','void') NOT NULL DEFAULT 'draft',
  `notes` VARCHAR(500) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `issued_by` INT UNSIGNED DEFAULT NULL,
  `emailed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `due_date`), INDEX (`customer_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `invoice_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_id` INT UNSIGNED NOT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `charge_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `qty` DECIMAL(12,3) NOT NULL DEFAULT 1,
  `unit_price` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_rate` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `account_code` VARCHAR(10) NOT NULL DEFAULT '4050',
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `receipt_no` VARCHAR(24) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `pay_date` DATE NOT NULL,
  `method` VARCHAR(20) NOT NULL DEFAULT 'bank_transfer',
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `amount` DECIMAL(14,2) NOT NULL,
  `allocated` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `reference` VARCHAR(80) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `payment_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `credit_notes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cn_no` VARCHAR(24) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `note_date` DATE NOT NULL,
  `currency` CHAR(3) NOT NULL,
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `amount` DECIMAL(14,2) NOT NULL COMMENT 'incl. tax',
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `reason` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_bills` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bill_no` VARCHAR(24) NOT NULL UNIQUE,
  `partner_id` INT UNSIGNED NOT NULL,
  `supplier_ref` VARCHAR(60) DEFAULT NULL COMMENT 'supplier invoice number',
  `bill_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `paid` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('pending_review','approved','partial','paid','disputed','void') NOT NULL DEFAULT 'pending_review',
  `variance_flag` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` VARCHAR(500) DEFAULT NULL,
  `file_path` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `due_date`),
  FOREIGN KEY (`partner_id`) REFERENCES `partners`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_bill_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bill_id` INT UNSIGNED NOT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `charge_id` INT UNSIGNED DEFAULT NULL COMMENT 'matched buy charge on the job cost sheet',
  `charge_code_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(200) NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `expected_amount` DECIMAL(14,2) DEFAULT NULL,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `account_code` VARCHAR(10) NOT NULL DEFAULT '5090',
  FOREIGN KEY (`bill_id`) REFERENCES `supplier_bills`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `supplier_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `pay_no` VARCHAR(24) NOT NULL UNIQUE,
  `partner_id` INT UNSIGNED NOT NULL,
  `pay_date` DATE NOT NULL,
  `method` VARCHAR(20) NOT NULL DEFAULT 'bank_transfer',
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `amount` DECIMAL(14,2) NOT NULL,
  `reference` VARCHAR(80) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`partner_id`) REFERENCES `partners`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_payment_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `bill_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (`payment_id`) REFERENCES `supplier_payments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`bill_id`) REFERENCES `supplier_bills`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `partner_notes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `note_no` VARCHAR(24) NOT NULL UNIQUE,
  `partner_id` INT UNSIGNED NOT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `kind` ENUM('debit','credit') NOT NULL COMMENT 'debit = we charge the partner; credit = we credit the partner',
  `note_date` DATE NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `exchange_rate` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `amount` DECIMAL(14,2) NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('open','settled','void') NOT NULL DEFAULT 'open',
  `created_by` INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`partner_id`) REFERENCES `partners`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `type` ENUM('asset','liability','equity','revenue','cogs','expense') NOT NULL,
  `is_bank` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `bank_reconciliations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `account_code` VARCHAR(10) NOT NULL,
  `statement_date` DATE NOT NULL,
  `statement_balance` DECIMAL(16,2) NOT NULL,
  `cleared_balance` DECIMAL(16,2) NOT NULL,
  `completed_by` INT UNSIGNED DEFAULT NULL,
  `completed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `journal_entries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `je_no` VARCHAR(24) NOT NULL UNIQUE,
  `entry_date` DATE NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `ref_type` VARCHAR(30) DEFAULT NULL,
  `ref_id` INT UNSIGNED DEFAULT NULL,
  `ref_no` VARCHAR(30) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entry_date`), INDEX (`ref_type`, `ref_id`)
) ENGINE=InnoDB;

CREATE TABLE `journal_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entry_id` INT UNSIGNED NOT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `debit` DECIMAL(16,2) NOT NULL DEFAULT 0,
  `credit` DECIMAL(16,2) NOT NULL DEFAULT 0,
  `memo` VARCHAR(255) DEFAULT NULL,
  `reconciled_id` INT UNSIGNED DEFAULT NULL,
  INDEX (`account_id`),
  FOREIGN KEY (`entry_id`) REFERENCES `journal_entries`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `expense_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(80) NOT NULL UNIQUE,
  `account_id` INT UNSIGNED NOT NULL,
  FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `expenses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `exp_no` VARCHAR(24) NOT NULL UNIQUE,
  `category_id` INT UNSIGNED NOT NULL,
  `expense_date` DATE NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `method` VARCHAR(20) NOT NULL DEFAULT 'cash',
  `payee` VARCHAR(120) DEFAULT NULL,
  `reference` VARCHAR(60) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `file_path` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `fixed_assets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `asset_no` VARCHAR(24) NOT NULL UNIQUE,
  `name` VARCHAR(120) NOT NULL,
  `category` VARCHAR(60) DEFAULT NULL,
  `purchase_date` DATE NOT NULL,
  `cost` DECIMAL(14,2) NOT NULL,
  `salvage_value` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `useful_life_months` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `accumulated_dep` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('active','disposed') NOT NULL DEFAULT 'active',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE `asset_depreciation` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `asset_id` INT UNSIGNED NOT NULL,
  `period` CHAR(7) NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  UNIQUE KEY (`asset_id`, `period`),
  FOREIGN KEY (`asset_id`) REFERENCES `fixed_assets`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
