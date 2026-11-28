-- ============================================================
-- TIMEPULSE migration 003: Work schedules & holidays
-- ============================================================

CREATE TABLE IF NOT EXISTS work_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    schedule_type ENUM('regular','night','rotating','flexible','split') NOT NULL DEFAULT 'regular',
    grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    undertime_grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    description VARCHAR(255) NULL,
    status ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ws_org_name (organization_id, name),
    KEY idx_ws_org (organization_id, status),
    CONSTRAINT fk_ws_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS work_schedule_days (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id BIGINT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT '0=Sunday .. 6=Saturday',
    is_working_day TINYINT(1) NOT NULL DEFAULT 1,
    shift_start TIME NULL,
    shift_end TIME NULL,
    -- Optional second window for split shifts.
    shift2_start TIME NULL,
    shift2_end TIME NULL,
    break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wsd_schedule_day (schedule_id, day_of_week),
    CONSTRAINT fk_wsd_schedule FOREIGN KEY (schedule_id) REFERENCES work_schedules (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schedule_breaks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id BIGINT UNSIGNED NOT NULL,
    schedule_day_id BIGINT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL DEFAULT 'Break',
    start_time TIME NULL,
    end_time TIME NULL,
    is_paid TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_sb_schedule (schedule_id),
    CONSTRAINT fk_sb_schedule FOREIGN KEY (schedule_id) REFERENCES work_schedules (id) ON DELETE CASCADE,
    CONSTRAINT fk_sb_day FOREIGN KEY (schedule_day_id) REFERENCES work_schedule_days (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employee_schedule_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    schedule_id BIGINT UNSIGNED NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 1,
    assigned_by BIGINT UNSIGNED NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_esa_org_employee (organization_id, employee_id),
    KEY idx_esa_current (employee_id, is_current, effective_from),
    CONSTRAINT fk_esa_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_esa_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
    CONSTRAINT fk_esa_schedule FOREIGN KEY (schedule_id) REFERENCES work_schedules (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schedule_exceptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,
    exception_date DATE NOT NULL,
    schedule_id BIGINT UNSIGNED NULL,
    shift_start TIME NULL,
    shift_end TIME NULL,
    is_working_day TINYINT(1) NOT NULL DEFAULT 1,
    reason VARCHAR(255) NULL,
    approved_by BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sx_emp_date (organization_id, employee_id, exception_date),
    CONSTRAINT fk_sx_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    CONSTRAINT fk_sx_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS holidays (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id BIGINT UNSIGNED NOT NULL,
    holiday_date DATE NOT NULL,
    name VARCHAR(190) NOT NULL,
    holiday_type ENUM('regular','special_non_working','special_working') NOT NULL DEFAULT 'regular',
    location_id BIGINT UNSIGNED NULL,
    is_recurring_yearly TINYINT(1) NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_holidays_org_date_name (organization_id, holiday_date, name),
    KEY idx_holidays_org_date (organization_id, holiday_date),
    CONSTRAINT fk_holidays_org FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
