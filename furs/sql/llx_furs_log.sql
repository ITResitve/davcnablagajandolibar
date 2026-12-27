CREATE TABLE llx_furs_log (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  fk_facture integer NOT NULL,
  zoi varchar(32) NOT NULL DEFAULT '',
  eor varchar(36) DEFAULT NULL,
  date_creation datetime NOT NULL,
  issue_datetime datetime DEFAULT NULL,
  message_id varchar(36) DEFAULT NULL,
  tax_number varchar(8) DEFAULT NULL,
  business_premise_id varchar(20) DEFAULT NULL,
  electronic_device_id varchar(20) DEFAULT NULL,
  invoice_number varchar(20) DEFAULT NULL,
  operator_tax_number varchar(8) DEFAULT NULL,
  vat_json text,
  request_xml longtext,
  response_xml longtext,
  status smallint NOT NULL DEFAULT 0,
  error_message text
) ENGINE=InnoDB;
