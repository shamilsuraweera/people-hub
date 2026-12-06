INSERT IGNORE INTO permissions (code, label) VALUES ('holidays.manage', 'Manage the holiday calendar');
-- Existing installs: grant to admin and HR. On a fresh install roles do not exist yet; bin/seed.php grants it.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code='holidays.manage' WHERE r.name IN ('admin','hr');
