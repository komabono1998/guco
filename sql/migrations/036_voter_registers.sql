-- 036: voters registers kept as they were issued, one per year and kind, for the report centre.

CREATE TABLE IF NOT EXISTS voter_registers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  year SMALLINT NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'voters',
  title VARCHAR(200) NOT NULL,
  basis VARCHAR(300) NULL,
  as_at DATE NOT NULL,
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_year_kind (year, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS voter_register_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  register_id INT NOT NULL,
  guco_no VARCHAR(20) NULL,
  full_name VARCHAR(220) NOT NULL,
  sex CHAR(1) NULL,
  designation VARCHAR(20) NOT NULL DEFAULT 'alumnus',
  course VARCHAR(200) NULL,
  faculty VARCHAR(150) NULL,
  graduation_series VARCHAR(10) NULL,
  student_reg_no VARCHAR(60) NULL,
  phone VARCHAR(40) NULL,
  KEY idx_register (register_id),
  CONSTRAINT fk_vre_register FOREIGN KEY (register_id) REFERENCES voter_registers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
