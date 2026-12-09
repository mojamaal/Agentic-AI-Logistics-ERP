-- =====================================================================
-- Agentic AI layer, HR & commission, collections, rate intelligence.
-- Loaded by install.php after schema.sql (database: caliship-ai).
-- =====================================================================
SET FOREIGN_KEY_CHECKS = 0;

-- ---- Rate intelligence ----------------------------------------------
ALTER TABLE `rates`
  ADD COLUMN `rate_type` ENUM('contract','spot','agent','coloader','local','warehouse','terminal') NOT NULL DEFAULT 'contract' AFTER `mode`,
  ADD COLUMN `free_days_demurrage` SMALLINT UNSIGNED DEFAULT NULL,
  ADD COLUMN `free_days_detention` SMALLINT UNSIGNED DEFAULT NULL;

CREATE TABLE `rate_history` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rate_id` INT UNSIGNED NOT NULL,
  `old_buy` DECIMAL(14,2) NOT NULL, `new_buy` DECIMAL(14,2) NOT NULL,
  `old_sell` DECIMAL(14,2) NOT NULL, `new_sell` DECIMAL(14,2) NOT NULL,
  `old_valid_to` DATE DEFAULT NULL, `new_valid_to` DATE DEFAULT NULL,
  `changed_by` INT UNSIGNED DEFAULT NULL COMMENT 'rate owner',
  `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`rate_id`),
  FOREIGN KEY (`rate_id`) REFERENCES `rates`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TRIGGER `rates_history_au` AFTER UPDATE ON `rates` FOR EACH ROW
INSERT INTO `rate_history` (rate_id, old_buy, new_buy, old_sell, new_sell, old_valid_to, new_valid_to, changed_by)
SELECT NEW.id, OLD.buy_rate, NEW.buy_rate, OLD.sell_rate, NEW.sell_rate, OLD.valid_to, NEW.valid_to, NEW.created_by FROM DUAL
WHERE OLD.buy_rate <> NEW.buy_rate OR OLD.sell_rate <> NEW.sell_rate OR NOT (OLD.valid_to <=> NEW.valid_to);

-- ---- Ocean: transshipment and verified gross mass --------------------
ALTER TABLE `shipments` ADD COLUMN `transship_via` VARCHAR(80) DEFAULT NULL AFTER `voyage`;
ALTER TABLE `shipment_containers` ADD COLUMN `vgm_kg` DECIMAL(10,1) DEFAULT NULL;

-- ---- Credit control & collections -----------------------------------
ALTER TABLE `customers`
  ADD COLUMN `credit_hold` TINYINT(1) NOT NULL DEFAULT 0 AFTER `credit_limit`,
  ADD COLUMN `hold_reason` VARCHAR(255) DEFAULT NULL AFTER `credit_hold`;

CREATE TABLE `payment_promises` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL COMMENT 'base currency',
  `promise_date` DATE NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('open','kept','broken','cancelled') NOT NULL DEFAULT 'open',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `promise_date`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Outgoing messages prepared by staff or agents; nothing leaves until a person sends it.
CREATE TABLE `message_drafts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `kind` ENUM('customer_update','payment_reminder','document_request','pre_alert','rate_request','booking_request','arrival_notice','other') NOT NULL DEFAULT 'other',
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `partner_id` INT UNSIGNED DEFAULT NULL,
  `shipment_id` INT UNSIGNED DEFAULT NULL,
  `to_email` VARCHAR(150) DEFAULT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `body` TEXT NOT NULL,
  `status` ENUM('draft','sent','discarded') NOT NULL DEFAULT 'draft',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at` DATETIME DEFAULT NULL,
  INDEX (`status`)
) ENGINE=InnoDB;

-- ---- HR, payroll & commission ---------------------------------------
CREATE TABLE `employees` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `emp_no` VARCHAR(20) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `department` VARCHAR(40) NOT NULL DEFAULT 'operations',
  `designation` VARCHAR(80) DEFAULT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `joined_on` DATE DEFAULT NULL,
  `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `allowances` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `commission_pct` DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT '% of job gross profit',
  `monthly_target` DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'gross profit target',
  `annual_leave_days` SMALLINT NOT NULL DEFAULT 14,
  `responsibilities` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('active','resigned') NOT NULL DEFAULT 'active',
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `attendance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `work_date` DATE NOT NULL,
  `status` ENUM('present','absent','half_day','leave','holiday') NOT NULL DEFAULT 'present',
  `ot_hours` DECIMAL(4,1) NOT NULL DEFAULT 0,
  UNIQUE KEY (`employee_id`, `work_date`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `leave_requests` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `leave_type` ENUM('annual','casual','medical','no_pay') NOT NULL DEFAULT 'annual',
  `date_from` DATE NOT NULL, `date_to` DATE NOT NULL,
  `days` DECIMAL(4,1) NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `decided_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `payroll_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `period` CHAR(7) NOT NULL UNIQUE,
  `status` ENUM('draft','paid') NOT NULL DEFAULT 'draft',
  `total_net` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_cost` DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'including employer EPF/ETF',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` DATETIME DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE `payroll_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `run_id` INT UNSIGNED NOT NULL,
  `employee_id` INT UNSIGNED NOT NULL,
  `basic` DECIMAL(12,2) NOT NULL, `allowances` DECIMAL(12,2) NOT NULL,
  `ot_amount` DECIMAL(12,2) NOT NULL DEFAULT 0, `commission` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `no_pay` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `epf_employee` DECIMAL(12,2) NOT NULL DEFAULT 0, `epf_employer` DECIMAL(12,2) NOT NULL DEFAULT 0, `etf` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `net` DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (`run_id`) REFERENCES `payroll_runs`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---- AI copilot & agents --------------------------------------------
CREATE TABLE `ai_conversations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL,
  `pinned` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`, `updated_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `ai_messages` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT UNSIGNED NOT NULL,
  `role` ENUM('user','assistant') NOT NULL,
  `content` MEDIUMTEXT NOT NULL,
  `meta` MEDIUMTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`conversation_id`),
  FOREIGN KEY (`conversation_id`) REFERENCES `ai_conversations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `ai_workflows` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `kind` ENUM('shipment_plan','delay_impact') NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `data` MEDIUMTEXT NOT NULL COMMENT 'what each agent found',
  `status` ENUM('open','done') NOT NULL DEFAULT 'open',
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `ai_actions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT UNSIGNED DEFAULT NULL,
  `workflow_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `agent` VARCHAR(30) NOT NULL,
  `tool` VARCHAR(60) NOT NULL,
  `args` TEXT NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `preview` MEDIUMTEXT DEFAULT NULL,
  `risk` ENUM('safe','routine','sensitive') NOT NULL DEFAULT 'sensitive',
  `status` ENUM('pending','running','done','failed','rejected','undone') NOT NULL DEFAULT 'pending',
  `auto` TINYINT(1) NOT NULL DEFAULT 0,
  `result` TEXT DEFAULT NULL,
  `undo` TEXT DEFAULT NULL,
  `decided_by` INT UNSIGNED DEFAULT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`, `status`), INDEX (`workflow_id`)
) ENGINE=InnoDB;

CREATE TABLE `ai_alerts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `dedupe_key` VARCHAR(120) NOT NULL UNIQUE,
  `agent` VARCHAR(30) NOT NULL,
  `perm` VARCHAR(40) NOT NULL,
  `branch_id` INT UNSIGNED DEFAULT NULL,
  `severity` ENUM('critical','warning','info') NOT NULL DEFAULT 'warning',
  `title` VARCHAR(200) NOT NULL,
  `detail` VARCHAR(500) DEFAULT NULL,
  `recommendation` VARCHAR(255) DEFAULT NULL,
  `amount` DECIMAL(14,2) DEFAULT NULL COMMENT 'money at stake, base currency',
  `link` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('open','dismissed','resolved') NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `severity`)
) ENGINE=InnoDB;

CREATE TABLE `ai_doc_extractions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_id` INT UNSIGNED NOT NULL,
  `doc_type` VARCHAR(30) NOT NULL,
  `fields` TEXT NOT NULL,
  `verified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`shipment_id`, `doc_type`),
  FOREIGN KEY (`shipment_id`) REFERENCES `shipments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `ai_preferences` (
  `user_id` INT UNSIGNED PRIMARY KEY,
  `autonomy` ENUM('ask','safe','trusted') NOT NULL DEFAULT 'ask',
  `language` ENUM('auto','en','si','ta') NOT NULL DEFAULT 'auto',
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `ai_memory` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('fact','turn') NOT NULL DEFAULT 'turn',
  `content` VARCHAR(700) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`, `kind`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `ai_usage` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `model` VARCHAR(60) NOT NULL,
  `tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
  `tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
  `ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`created_at`)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
