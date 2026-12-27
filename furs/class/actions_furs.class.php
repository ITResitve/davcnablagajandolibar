<?php
/**
 * Dolibarr hooks for the FURS module.
 */
require_once __DIR__ . '/furspdf.class.php';

class ActionsFurs
{
    /** @var string */
    public $error = '';
    /** @var string[] */
    public $errors = array();
    /** @var string */
    public $resprints = '';

    /**
     * Add the FURS verification page to the ordinary invoice PDF after the
     * standard PDF model has generated it.
     */
    public function afterPDFCreation($parameters, &$pdfhandler, &$action)
    {
        global $db, $conf;

        if (empty($parameters['file']) || empty($parameters['object'])) {
            return 0;
        }
        $object = $parameters['object'];
        if (!is_object($object) || empty($object->id) || empty($object->element) || $object->element !== 'facture') {
            return 0;
        }
        if (function_exists('isModEnabled') && !isModEnabled('furs')) {
            return 0;
        }

        $sql = "SELECT * FROM " . MAIN_DB_PREFIX . "furs_log WHERE fk_facture = " . ((int) $object->id)
            . " AND status = 1 ORDER BY rowid DESC LIMIT 1";
        $resql = $db->query($sql);
        $log = $resql ? $db->fetch_object($resql) : null;
        if (!$log) {
            return 0; // Draft or not fiscally verified: leave the normal invoice PDF untouched.
        }
        try {
            FursPdf::append($parameters['file'], $object, $log, $conf);
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            dol_syslog('FursPdf afterPDFCreation: ' . $e->getMessage(), LOG_ERR);
            if (is_object($pdfhandler) && property_exists($pdfhandler, 'warnings')) {
                $pdfhandler->warnings[] = $this->error;
            }
        }
        return 0;
    }
}
