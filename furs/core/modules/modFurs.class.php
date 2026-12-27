<?php
/**
 *  \file       htdocs/custom/furs/core/modules/modFurs.class.php
 *  \ingroup    furs
 *  \brief      Description and activation file for the module FURS
 */

include_once DOL_DOCUMENT_ROOT .'/core/modules/DolibarrModules.class.php';

class modFurs extends DolibarrModules
{
    /**
     *   Constructor. Define names, constants, directories, boxes, permissions
     *
     *   @param      DoliDB      $db      Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
        $this->numero = 105000;
        $this->rights_class = 'furs';
        $this->family = 'financial';
        $this->module_position = 50;
        $this->name = preg_replace('/^mod/i', '', get_class($this));
        $this->description = "Davčno potrjevanje računov (FURS Slovenija)";
        $this->version = '1.6.0';
        $this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
        $this->picto = 'technic';

        // Data directories to create when module is enabled
        $this->dirs = array("/furs/class", "/furs/admin", "/furs/sql", "/furs/core/triggers");
        // Needed so Dolibarr loads core/triggers/interface_*.class.php from this module.
        $this->module_parts = array(
            'triggers' => 1,
            'hooks' => array('pdfgeneration'),
        );
        $this->config_page_url = array("setup.php@furs");

        $this->depends = array('modFacture');
        $this->requiredby = array();
        $this->phpmin = array(7,4);
        $this->need_dolibarr_version = array(15,0);

        // Constants
        $this->const = array(
            0 => array('FURS_ENVIRONMENT', 'chaine', 'test', 'Test or production environment for FURS', 0),
            1 => array('FURS_VALIDATION_MODE', 'chaine', 'cash_only', 'Validate all or cash_only', 0),
            2 => array('FURS_P12_PASSWORD', 'chaine', '', 'Password for p12 certificate', 0)
        );
        $this->const[] = array('FURS_BUSINESS_PREMISE_ID', 'chaine', '', 'Oznaka poslovnega prostora (BusinessPremiseID)', 0);
        $this->const[] = array('FURS_ELECTRONIC_DEVICE_ID', 'chaine', '', 'Oznaka elektronske naprave (ElectronicDeviceID)', 0);
        $this->const[] = array('FURS_NUMBERING_STRUCTURE', 'chaine', 'B', 'NumberingStructure B ali C', 0);
        $this->const[] = array('FURS_CODE_TYPE', 'chaine', 'QR', 'Koda pod ZOI: QR (25x25, M) ali CODE128 (3 x 20)', 0);
        $this->const[] = array('FURS_SOFTWARE_SUPPLIER_TAX', 'chaine', '', 'Davčna številka ponudnika programske opreme', 0);
        $this->const[] = array('FURS_NUMBERING_MODE', 'chaine', 'rowid', 'Način številčenja: rowid, yearly ali continuous', 0);
        $this->const[] = array('FURS_NUMBERING_START', 'chaine', '1', 'Začetna številka zaporedja', 0);
        $this->const[] = array('FURS_CASH_PAYMENT_MODES', 'chaine', '[]', 'Načini plačila (ID), ki štejejo za gotovinsko poslovanje', 0);
        $this->const[] = array('FURS_RETRY_MINUTES', 'chaine', '5', 'Ponovni poskus neuspešno potrjenih računov po toliko minutah', 0);

        // Cron module job. Runs every minute; FURS_RETRY_MINUTES controls when
        // an individual failed invoice becomes due.
        $this->cronjobs = array(
            0 => array(
                'label' => 'FURS – ponovni poskus potrditve neuspešnih računov',
                'jobtype' => 'method',
                'class' => '/custom/furs/class/furscron.class.php',
                'objectname' => 'FursCron',
                'method' => 'retryPending',
                'parameters' => '',
                'comment' => 'Ponovno poskusi potrditi račune, ki so zaradi povezave ali napake FURS ostali v osnutku.',
                'frequency' => 1,
                'unitfrequency' => 60,
                'status' => 1,
                'test' => 'isModEnabled("furs")',
                'priority' => 50,
            ),
        );

        // Rights
        $this->rights = array();
        $this->rights[1][0] = array('105001', 'Preberi FURS loge', 'r');
        $this->rights[2][0] = array('105002', 'Upravljaj FURS nastavitve', 'm');
    }

    /**
     *  Function called when module is enabled.
     *  Create tables, directories, constants, etc.
     *
     *  @param      string      $options    Options when enabling module ('', 'noboxes')
     *  @return     int                     1 if OK, 0 if KO
     */
    public function init($options = '')
    {
        $result = $this->_load_tables('/furs/sql/');
        if ($result < 0) {
            return -1;
        }
        $sql = array();
        return $this->_init($sql, $options);
    }
}
