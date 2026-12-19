CREATE TABLE laboratory_deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  laboratory_request_id BIGINT UNSIGNED NOT NULL UNIQUE,
  delivered_on DATE NOT NULL,
  recipient_name VARCHAR(190) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_lab_delivery_request FOREIGN KEY (laboratory_request_id) REFERENCES laboratory_requests(id) ON DELETE RESTRICT,
  CONSTRAINT fk_lab_delivery_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT IGNORE INTO permissions (code, name, module) VALUES
('lab_deliveries.view', 'مشاهده ثبت تحویل نمونه', 'laboratory'),
('lab_deliveries.create', 'ثبت تحویل نمونه', 'laboratory');
