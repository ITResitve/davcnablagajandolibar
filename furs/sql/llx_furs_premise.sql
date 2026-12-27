CREATE TABLE llx_furs_premise (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  premise_id varchar(20) NOT NULL,
  tax_number varchar(8) NOT NULL,
  premise_type varchar(4) NOT NULL,
  bp_json text NOT NULL,
  validity_date date NOT NULL,
  software_supplier_tax varchar(8) DEFAULT NULL,
  special_notes varchar(1000) DEFAULT NULL,
  registered smallint NOT NULL DEFAULT 0,
  date_registration datetime DEFAULT NULL,
  date_modification datetime DEFAULT NULL,
  last_error text
) ENGINE=InnoDB;
