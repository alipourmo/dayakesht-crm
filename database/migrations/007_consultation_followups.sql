CREATE TABLE consultation_followups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  consultation_id BIGINT UNSIGNED NOT NULL,
  description VARCHAR(2000) NOT NULL,
  due_on DATE NOT NULL,
  assigned_user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  completed_by BIGINT UNSIGNED NULL,
  completed_at DATETIME NULL,
  INDEX idx_followup_case (consultation_id, id),
  INDEX idx_followup_due (status, due_on, assigned_user_id),
  CONSTRAINT fk_cf_case FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cf_assignee FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cf_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cf_completer FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('consultations.manage_followups', 'مدیریت پیگیری‌های پرونده مشاوره', 'consultations');
