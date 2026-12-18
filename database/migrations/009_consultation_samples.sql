CREATE TABLE consultation_samples (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  consultation_id BIGINT UNSIGNED NOT NULL,
  sample_type VARCHAR(30) NOT NULL,
  description VARCHAR(2000) NULL,
  collected_on DATE NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_sample_case (consultation_id, id),
  CONSTRAINT fk_sample_case FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sample_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('samples.view', 'مشاهده نمونه‌های مشاوره', 'samples'),
('samples.create', 'ثبت نمونه مشاوره', 'samples');
