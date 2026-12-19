CREATE TABLE laboratory_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  sample_id BIGINT UNSIGNED NOT NULL,
  laboratory_party_id BIGINT UNSIGNED NOT NULL,
  requested_tests VARCHAR(2000) NOT NULL,
  requested_on DATE NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_lab_request_sample (sample_id, id),
  INDEX idx_lab_request_laboratory (laboratory_party_id, id),
  CONSTRAINT fk_lab_request_sample FOREIGN KEY (sample_id) REFERENCES consultation_samples(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_request_party FOREIGN KEY (laboratory_party_id) REFERENCES parties(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_request_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('lab_requests.view', 'مشاهده درخواست‌های آزمایش', 'laboratory'),
('lab_requests.create', 'ثبت درخواست آزمایش', 'laboratory');
