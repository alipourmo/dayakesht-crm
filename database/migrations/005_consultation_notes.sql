CREATE TABLE consultation_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  consultation_id BIGINT UNSIGNED NOT NULL,
  note_type VARCHAR(30) NOT NULL,
  body TEXT NOT NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_consultation_notes (consultation_id, created_at),
  CONSTRAINT fk_cn_case FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT,
  CONSTRAINT fk_cn_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('consultations.edit', 'ثبت بررسی و پیگیری مشاوره', 'consultations'),
('consultations.view_internal_notes', 'مشاهده و ثبت یادداشت داخلی مشاوره', 'consultations');
