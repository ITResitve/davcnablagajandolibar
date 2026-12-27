CREATE TABLE llx_furs_retry (
  rowid integer AUTO_INCREMENT PRIMARY KEY,
  fk_facture integer NOT NULL,
  fk_user integer NOT NULL,
  attempts integer NOT NULL DEFAULT 1,
  status smallint NOT NULL DEFAULT 0,
  next_attempt datetime NOT NULL,
  date_creation datetime NOT NULL,
  date_last_attempt datetime DEFAULT NULL,
  last_error text
) ENGINE=MyISAM;
