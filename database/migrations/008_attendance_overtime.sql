-- ============================================================
-- TIMEPULSE migration 008: overtime requests + night diff storage
-- ============================================================

ALTER TABLE attendance_adjustments
    MODIFY request_type ENUM('missing_time_out','wrong_time','add_event','void_event','overtime','other') NOT NULL DEFAULT 'other';

ALTER TABLE daily_attendance
    ADD COLUMN night_diff_minutes INT UNSIGNED NOT NULL DEFAULT 0 AFTER undertime_minutes,
    ADD COLUMN overtime_minutes INT UNSIGNED NOT NULL DEFAULT 0 AFTER night_diff_minutes;
