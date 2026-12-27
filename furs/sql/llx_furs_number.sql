CREATE TABLE llx_furs_number (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  premise_id varchar(20) NOT NULL,
  device_id varchar(20) NOT NULL,
  period varchar(4) NOT NULL,
  next_number integer NOT NULL DEFAULT 1,
  date_modification datetime DEFAULT NULL
) ENGINE=InnoDB;
