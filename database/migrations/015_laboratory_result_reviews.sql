CREATE TABLE laboratory_result_reviews (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  result_id BIGINT UNSIGNED NOT NULL UNIQUE,
  note VARCHAR(500) NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_lab_review_result FOREIGN KEY (result_id) REFERENCES laboratory_results(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_review_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('lab_results.review', 'ثبت بررسی داخلی نتیجه آزمایش', 'laboratory');
