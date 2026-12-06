INSERT INTO onboarding_templates (id, title) VALUES (1, 'Standard new-joiner checklist');
INSERT INTO onboarding_template_tasks (template_id, title, assignee, due_days) VALUES
 (1, 'Collect signed contract, NIC copy and certificates', 'hr', 1),
 (1, 'Create email and system accounts', 'admin', 1),
 (1, 'Complete profile and bank details', 'employee', 3),
 (1, 'Welcome meeting and assign an onboarding buddy', 'manager', 2),
 (1, 'Register for EPF / ETF', 'hr', 5),
 (1, '30-day check-in conversation', 'manager', 30);
