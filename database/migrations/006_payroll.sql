-- ============================================================
-- TIMEPULSE migration 006: Payroll engine
-- ============================================================

CREATE TABLE IF NOT EXISTS payroll_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    pay_date DATE NULL,
    cutoff_type ENUM('semi_monthly','monthly','weekly','bi_weekly','custom') NOT NULL DEFAULT 'semi_monthly',
    timesheet_period_id BIGINT UNSIGNED NULL,
    status ENUM('draft','processing','for_review','for_approval','approved','locked','published','cancelled') NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    locked_at DATETIME NULL,
    locked_by BIGINT UNSIGNED NULL,
    published_at DATETIME NULL,
    cancelled_by BIGINT UNSIGNED NULL,
    cancel_reason VARCHAR(255) NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pp_org_dates (organization_id, start_date, end_date),
    KEY idx_pp_org_status (organization_id, status),
    CONSTRAINT fk_pp_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_pp_timesheet_period FOREIGN KEY (timesheet_period_id) REFERENCES timesheet_periods (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_rule_sets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    name VARCHAR(150) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    status ENUM('draft','approved','retired') NOT NULL DEFAULT 'draft',
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prs_org_version (organization_id, version),
    KEY idx_prs_org_status (organization_id, status, effective_from),
    CONSTRAINT fk_prs_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_set_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(150) NOT NULL,
    category ENUM('earning','deduction','contribution','tax','policy') NOT NULL,
    applies_to ENUM('all','monthly','daily','hourly','custom') NOT NULL DEFAULT 'all',
    calc_type ENUM('fixed','percent_of_base','minutes_based','lookup_table','policy_flag') NOT NULL DEFAULT 'fixed',
    params JSON NOT NULL COMMENT 'Validated calculation parameters (multiplier, rate, brackets...)',
    priority SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    reference_source VARCHAR(255) NULL COMMENT 'Documented source of the rule values',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pr_ruleset_code (rule_set_id, code),
    KEY idx_pr_ruleset_active (rule_set_id, is_active, category),
    CONSTRAINT fk_pr_ruleset FOREIGN KEY (rule_set_id) REFERENCES payroll_rule_sets (id) ON DELETE CASCADE,
    CONSTRAINT fk_pr_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS statutory_contribution_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_set_id BIGINT UNSIGNED NOT NULL,
    organization_id BIGINT UNSIGNED NOT NULL,
    agency ENUM('SSS','PHILHEALTH','PAGIBIG','BIR_TAX') NOT NULL,
    config JSON NOT NULL COMMENT 'Bracket table / rate configuration, validated structure',
    employee_share_note VARCHAR(255) NULL,
    employer_share_note VARCHAR(255) NULL,
    official_reference VARCHAR(255) NULL,
    verified_official TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = rates verified against official source',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_scr_ruleset_agency (rule_set_id, agency),
    CONSTRAINT fk_scr_ruleset FOREIGN KEY (rule_set_id) REFERENCES payroll_rule_sets (id) ON DELETE CASCADE,
    CONSTRAINT fk_scr_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_batches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    period_id BIGINT UNSIGNED NOT NULL,
    batch_number VARCHAR(60) NOT NULL,
    rule_set_id BIGINT UNSIGNED NULL,
    status ENUM('draft','processing','for_review','for_approval','approved','locked','published','cancelled') NOT NULL DEFAULT 'draft',
    employees_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total_gross DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_deductions DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_net DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_employer_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    anomaly_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    processed_by BIGINT UNSIGNED NULL,
    processed_at DATETIME NULL,
    submitted_by BIGINT UNSIGNED NULL,
    submitted_at DATETIME NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    locked_at DATETIME NULL,
    locked_by BIGINT UNSIGNED NULL,
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pb_org_number (organization_id, batch_number),
    KEY idx_pb_period (period_id, status),
    CONSTRAINT fk_pb_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_pb_period FOREIGN KEY (period_id) REFERENCES payroll_periods (id) ON DELETE CASCADE,
    CONSTRAINT fk_pb_ruleset FOREIGN KEY (rule_set_id) REFERENCES payroll_rule_sets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    batch_id BIGINT UNSIGNED NOT NULL,
    period_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    timesheet_entry_id BIGINT UNSIGNED NULL,
    compensation_profile_id BIGINT UNSIGNED NULL,
    rule_set_id BIGINT UNSIGNED NULL,
    gross_pay DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_deductions DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    net_pay DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    employer_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    anomaly_flags VARCHAR(255) NULL,
    snapshot JSON NULL COMMENT 'Immutable calculation snapshot (inputs, versions, config)',
    status ENUM('draft','for_review','approved','locked','published') NOT NULL DEFAULT 'draft',
    computed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pi_batch_employee (batch_id, employee_id),
    KEY idx_pi_period_employee (period_id, employee_id),
    KEY idx_pi_org (organization_id),
    CONSTRAINT fk_pi_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_batch FOREIGN KEY (batch_id) REFERENCES payroll_batches (id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_period FOREIGN KEY (period_id) REFERENCES payroll_periods (id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_earning_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payroll_item_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(150) NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    basis_minutes INT UNSIGNED NULL,
    rate DECIMAL(12,4) NULL,
    meta JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pel_item (payroll_item_id),
    CONSTRAINT fk_pel_item FOREIGN KEY (payroll_item_id) REFERENCES payroll_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_deduction_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payroll_item_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(150) NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    share ENUM('employee','employer') NOT NULL DEFAULT 'employee',
    meta JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pdl_item (payroll_item_id),
    CONSTRAINT fk_pdl_item FOREIGN KEY (payroll_item_id) REFERENCES payroll_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employee_loans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    loan_type ENUM('loan','cash_advance') NOT NULL DEFAULT 'loan',
    description VARCHAR(190) NULL,
    principal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    installment_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    installments_total SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    installments_paid SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    start_date DATE NULL,
    end_date DATE NULL,
    status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_el_org_employee (organization_id, employee_id, status),
    CONSTRAINT fk_el_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_el_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS loan_installments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    loan_id BIGINT UNSIGNED NOT NULL,
    payroll_item_id BIGINT UNSIGNED NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    balance_after DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    paid_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_li_loan (loan_id),
    CONSTRAINT fk_li_loan FOREIGN KEY (loan_id) REFERENCES employee_loans (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_adjustments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    period_id BIGINT UNSIGNED NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    adjustment_type ENUM('bonus','allowance','other_earning','deduction','loan_payment','correction') NOT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reason VARCHAR(500) NOT NULL,
    status ENUM('pending','approved','applied','rejected','cancelled') NOT NULL DEFAULT 'pending',
    requested_by BIGINT UNSIGNED NOT NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    applied_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pa_org_period (organization_id, period_id, status),
    CONSTRAINT fk_pa_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payslips (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    payroll_item_id BIGINT UNSIGNED NOT NULL,
    payslip_number VARCHAR(60) NOT NULL,
    verification_code_hash CHAR(64) NOT NULL,
    file_path VARCHAR(255) NULL,
    published_at DATETIME NULL,
    published_by BIGINT UNSIGNED NULL,
    downloaded_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ps_item (payroll_item_id),
    UNIQUE KEY uq_ps_number (organization_id, payslip_number),
    UNIQUE KEY uq_ps_verify (verification_code_hash),
    CONSTRAINT fk_ps_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_ps_item FOREIGN KEY (payroll_item_id) REFERENCES payroll_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
