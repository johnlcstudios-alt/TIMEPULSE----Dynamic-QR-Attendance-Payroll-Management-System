-- ============================================================
-- TIMEPULSE migration 005: Timesheets
-- ============================================================

CREATE TABLE IF NOT EXISTS timesheet_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    cutoff_type ENUM('semi_monthly','monthly','weekly','bi_weekly','custom') NOT NULL DEFAULT 'semi_monthly',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('open','generating','for_approval','approved','locked','closed') NOT NULL DEFAULT 'open',
    generated_at DATETIME NULL,
    generated_by BIGINT UNSIGNED NULL,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    locked_at DATETIME NULL,
    locked_by BIGINT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_tp_org_dates (organization_id, start_date, end_date),
    KEY idx_tp_org_status (organization_id, status),
    CONSTRAINT fk_tp_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timesheet_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    period_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    days_present SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    days_absent SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    days_on_leave_paid SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    days_on_leave_unpaid SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total_work_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    regular_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    late_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    undertime_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    overtime_minutes INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Approved overtime only',
    overtime_minutes_pending INT UNSIGNED NOT NULL DEFAULT 0,
    night_diff_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    holiday_regular_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    holiday_special_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    rest_day_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    break_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    exception_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft','for_approval','approved','rejected') NOT NULL DEFAULT 'draft',
    version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    approved_by BIGINT UNSIGNED NULL,
    approved_at DATETIME NULL,
    rejection_reason VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_te_period_employee (period_id, employee_id, version),
    KEY idx_te_org_employee (organization_id, employee_id),
    KEY idx_te_period_status (period_id, status),
    CONSTRAINT fk_te_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_te_period FOREIGN KEY (period_id) REFERENCES timesheet_periods (id) ON DELETE CASCADE,
    CONSTRAINT fk_te_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timesheet_day_details (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_id BIGINT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    daily_attendance_id BIGINT UNSIGNED NULL,
    day_status VARCHAR(20) NOT NULL,
    worked_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    overtime_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    late_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    night_diff_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    holiday_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    remark VARCHAR(190) NULL,
    PRIMARY KEY (id),
    KEY idx_tdd_entry (entry_id, work_date),
    CONSTRAINT fk_tdd_entry FOREIGN KEY (entry_id) REFERENCES timesheet_entries (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS timesheet_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    period_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NULL,
    action ENUM('submitted','approved','rejected','reopened') NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    actor_role VARCHAR(60) NULL,
    notes VARCHAR(500) NULL,
    acted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ta_period (period_id, acted_at),
    CONSTRAINT fk_ta_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_ta_period FOREIGN KEY (period_id) REFERENCES timesheet_periods (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Leave management
-- ============================================================

CREATE TABLE IF NOT EXISTS leave_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    code VARCHAR(50) NOT NULL,
    is_paid TINYINT(1) NOT NULL DEFAULT 1,
    annual_entitlement_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    accrual_method ENUM('annual_grant','monthly','per_year_of_service','none') NOT NULL DEFAULT 'annual_grant',
    monthly_accrual_days DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    requires_attachment TINYINT(1) NOT NULL DEFAULT 0,
    min_notice_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    max_consecutive_days SMALLINT UNSIGNED NULL,
    convertible_to_cash TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lt_org_code (organization_id, code),
    KEY idx_lt_org (organization_id, status),
    CONSTRAINT fk_lt_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_balances (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    entitled_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    carried_over_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    granted_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    used_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    pending_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    adjusted_days DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_lb_emp_type_year (organization_id, employee_id, leave_type_id, year),
    CONSTRAINT fk_lb_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_lb_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
    CONSTRAINT fk_lb_type FOREIGN KEY (leave_type_id) REFERENCES leave_types (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    days DECIMAL(6,2) NOT NULL,
    reason VARCHAR(500) NULL,
    attachment_path VARCHAR(255) NULL,
    is_paid TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('pending','approved','rejected','cancelled','withdrawn') NOT NULL DEFAULT 'pending',
    submitted_by BIGINT UNSIGNED NOT NULL,
    decided_by BIGINT UNSIGNED NULL,
    decided_at DATETIME NULL,
    decision_notes VARCHAR(500) NULL,
    deducted_balance TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lr_org_employee (organization_id, employee_id),
    KEY idx_lr_org_status (organization_id, status),
    KEY idx_lr_dates (organization_id, start_date, end_date),
    CONSTRAINT fk_lr_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_lr_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
    CONSTRAINT fk_lr_type FOREIGN KEY (leave_type_id) REFERENCES leave_types (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_approvals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    leave_request_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    action ENUM('submitted','approved','rejected','cancelled','withdrawn') NOT NULL,
    notes VARCHAR(500) NULL,
    acted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_la_request (leave_request_id, acted_at),
    CONSTRAINT fk_la_request FOREIGN KEY (leave_request_id) REFERENCES leave_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
