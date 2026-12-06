# Database schema (ERD)

```mermaid
erDiagram
  roles ||--o{ users : has
  roles }o--o{ permissions : role_permissions
  users ||--o| employees : "linked to"
  users ||--o{ notifications : receives
  users ||--o{ api_tokens : owns
  departments ||--o{ employees : contains
  designations ||--o{ employees : labels
  employees ||--o{ employees : "manager_id"
  employees ||--o{ employee_documents : has
  employees ||--o{ leave_balances : has
  employees ||--o{ leave_requests : submits
  leave_types ||--o{ leave_balances : "per type"
  leave_types ||--o{ leave_requests : "of type"
  employees ||--o{ attendance : "daily"
  employees ||--o{ salary_components : "allowances/deductions"
  employees ||--o{ onboarding_tasks : "checklist"
  onboarding_templates ||--o{ onboarding_template_tasks : defines
  payroll_runs ||--o{ payslips : contains
  employees ||--o{ payslips : receives
```

Design notes
- `leave_balances.used` only changes on final HR approval; pending requests are *reserved* by subtracting them at read time.
- `payroll_runs.period` is unique, so a month can only have one run; approved/locked runs are immutable.
- `audit_log.details` is JSON so each action records what it needs without schema changes.
- `api_tokens` stores SHA-256 hashes only.
