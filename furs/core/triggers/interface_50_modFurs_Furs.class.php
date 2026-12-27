<?php
/**
 * \file htdocs/custom/furs/core/triggers/interface_50_modFurs_Furs.class.php
 * \ingroup furs
 * \brief Trigger for FURS logic
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

class InterfaceFurs extends DolibarrTriggers
{
    public $family = 'furs';
    public $description = "Triggers for FURS module";
    public $version = self::VERSION_DOLIBARR;
    public $picto = 'technic';

    public function __construct($db)
    {
        $this->db = $db;
        $this->name = preg_replace('/^Interface/i', '', get_class($this));
    }

    public function runTrigger($action, $object, $user, $langs, $conf)
    {
        if ($action === 'BILL_VALIDATE') {
            // Check if module is enabled
            if (empty($conf->furs->enabled)) {
                return 1;
            }

            // Check if we need to validate based on settings and payment type
            $mode = empty($conf->global->FURS_VALIDATION_MODE) ? 'cash_only' : $conf->global->FURS_VALIDATION_MODE;

            if ($mode === 'cash_only') {
                // Explicit mapping: each Dolibarr payment mode (llx_c_paiement.id)
                // must be marked as cash (including cards/cheques/direct payments)
                // or non-cash. Never infer this from hard-coded IDs.
                $mapped = json_decode((string) ($conf->global->FURS_CASH_PAYMENT_MODES ?? '[]'), true);
                if (!is_array($mapped)) {
                    $mapped = array();
                }
                $mapped = array_values(array_unique(array_map('intval', $mapped)));
                if (empty($mapped)) {
                    $this->error = 'Način potrjevanja »samo gotovinski« je vklopljen, načini plačila za FURS pa niso mapirani. Odprite FURS nastavitve in označite gotovinske načine plačila.';
                    $this->errors = array($this->error);
                    return -1;
                }
                $paymentModeId = !empty($object->mode_reglement_id) ? (int) $object->mode_reglement_id : 0;
                $is_cash = ($paymentModeId > 0 && in_array($paymentModeId, $mapped, true));
                if (!$is_cash) {
                    // Explicitly mapped non-cash invoice: not sent to FURS.
                    return 1;
                }
            }

            require_once DOL_DOCUMENT_ROOT . '/custom/furs/class/furs.class.php';
            $fursApi = new FursAPI($this->db, $conf, $user);

            $result = $fursApi->validateInvoice($object);
            if ($result < 0) {
                if (!empty($fursApi->lastRetryable)) {
                    $fursApi->queueRetry($object);
                }
                $this->error = $fursApi->error;
                $this->errors = $fursApi->errors;
                return -1; // Block validation
            }
        }

        return 1;
    }
}
