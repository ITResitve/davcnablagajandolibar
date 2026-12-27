CREATE TABLE llx_furs_operator (
  fk_user integer NOT NULL PRIMARY KEY,
  tax_number varchar(8) DEFAULT NULL,
  foreign_operator tinyint NOT NULL DEFAULT 0,
  date_modification datetime DEFAULT NULL
) ENGINE=InnoDB;
