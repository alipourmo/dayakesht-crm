CREATE TABLE laboratory_delivery_corrections (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  delivery_id BIGINT UNSIGNED NOT NULL,
  delivered_on DATE NOT NULL,
  recipient_name VARCHAR(190) NOT NULL,
  reason VARCHAR(500) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_delivery_correction (delivery_id, id),
  CONSTRAINT fk_lab_delivery_correction_delivery FOREIGN KEY (delivery_id) REFERENCES laboratory_deliveries(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_delivery_correction_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('lab_deliveries.correct', 'ثبت اصلاحیه تحویل نمونه', 'laboratory');
