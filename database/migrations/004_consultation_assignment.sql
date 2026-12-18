ALTER TABLE consultations
  ADD COLUMN assigned_user_id BIGINT UNSIGNED NULL,
  ADD INDEX idx_consultation_assignee (assigned_user_id),
  ADD CONSTRAINT fk_consultation_assignee FOREIGN KEY (assigned_user_id) REFERENCES users(id) ON DELETE RESTRICT;

CREATE TABLE consultation_assignment_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  consultation_id BIGINT UNSIGNED NOT NULL,
  from_user_id BIGINT UNSIGNED NULL,
  to_user_id BIGINT UNSIGNED NULL,
  changed_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_consultation_assignment (consultation_id, created_at),
  CONSTRAINT fk_ca_case FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ca_from FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ca_to FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_ca_actor FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('consultations.assign', 'تخصیص کارشناس پرونده مشاوره', 'consultations');
