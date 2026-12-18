CREATE TABLE laboratory_results (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  laboratory_request_id BIGINT UNSIGNED NOT NULL,
  entry_type ENUM('result','correction') NOT NULL,
  corrects_result_id BIGINT UNSIGNED NULL,
  reported_on DATE NOT NULL,
  result_text TEXT NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_lab_result_request (laboratory_request_id, id),
  CONSTRAINT fk_lab_result_request FOREIGN KEY (laboratory_request_id) REFERENCES laboratory_requests(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_result_corrects FOREIGN KEY (corrects_result_id) REFERENCES laboratory_results(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_result_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('lab_results.view', 'مشاهده نتایج آزمایش', 'laboratory'),
('lab_results.create', 'ثبت نتیجه یا اصلاحیه آزمایش', 'laboratory');
