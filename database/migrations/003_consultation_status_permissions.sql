-- Status operations require explicit server-side permissions.
INSERT IGNORE INTO permissions (code, name, module) VALUES
('consultations.manage_status', 'تغییر وضعیت پرونده مشاوره', 'consultations'),
('consultations.close', 'حل، بستن یا لغو پرونده مشاوره', 'consultations'),
('consultations.reopen', 'بازگشایی پرونده مشاوره', 'consultations');
