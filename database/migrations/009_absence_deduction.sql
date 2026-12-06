-- include_absences: this run deducts unexplained absences (chosen when the run is calculated)
-- absent_days: unexplained absence days deducted on a payslip; NULL = not evaluated (run excludes absences, or the employee had no attendance data)
ALTER TABLE payroll_runs ADD COLUMN include_absences TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
ALTER TABLE payslips ADD COLUMN absent_days DECIMAL(5,1) NULL AFTER no_pay_days;
