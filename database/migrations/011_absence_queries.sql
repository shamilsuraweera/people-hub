-- Employees can query an unexplained absence before payroll is approved; HR resolves it (usually by correcting attendance).
CREATE TABLE absence_queries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id INT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  note VARCHAR(255) NOT NULL,
  status ENUM('open','resolved') NOT NULL DEFAULT 'open',
  resolution VARCHAR(255) NULL,
  resolved_by INT UNSIGNED NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_absq (employee_id, work_date),
  KEY idx_absq_status (status, work_date),
  CONSTRAINT fk_absq_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE payroll_runs ADD COLUMN absence_notice_at DATETIME NULL AFTER include_absences;
