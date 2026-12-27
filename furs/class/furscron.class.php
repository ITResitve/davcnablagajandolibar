<?php
/**
 * Dolibarr cron job: retry FURS validation for invoices left in draft after a
 * transient connection or FURS server failure.
 */
require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

class FursCron
{
    /** @var DoliDB */
    public $db;
    /** @var string */
    public $error = '';
    /** @var string[] */
    public $errors = array();

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Called by Dolibarr's Cron module. Return 0 on success (Dolibarr cron
     * convention), non-zero on an infrastructure error.
     *
     * @return int
     */
    public function retryPending()
    {
        global $conf;

        $table = MAIN_DB_PREFIX . 'furs_retry';
        $now = dol_now();
        $minutes = max(1, (int) ($conf->global->FURS_RETRY_MINUTES ?? 5));

        $sql = "SELECT rowid, fk_facture, fk_user, attempts FROM " . $table
            . " WHERE status = 0 AND next_attempt <= '" . $this->db->escape($this->db->idate($now)) . "'"
            . " ORDER BY next_attempt ASC, rowid ASC LIMIT 20";
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = 'Čakalne vrste FURS ni mogoče prebrati: ' . $this->db->lasterror();
            $this->errors[] = $this->error;
            return -1;
        }
        $rows = array();
        while ($obj = $this->db->fetch_object($resql)) {
            $rows[] = $obj;
        }

        foreach ($rows as $row) {
            $invoice = new Facture($this->db);
            $loaded = $invoice->fetch((int) $row->fk_facture, '', '', 1);
            if ($loaded <= 0 || (int) $invoice->status !== 0) {
                // Already validated elsewhere, abandoned, or deleted: leave the queue.
                $this->db->query("UPDATE " . $table . " SET status = 1, date_last_attempt = '" . $this->db->escape($this->db->idate($now)) . "', last_error = NULL WHERE rowid = " . ((int) $row->rowid));
                continue;
            }
            $user = new User($this->db);
            if ($user->fetch((int) $row->fk_user) <= 0 || empty($user->id)) {
                $this->updateFailure($row, $now, $minutes, 'Operater za ponovni poskus ne obstaja več.');
                continue;
            }
            // fetch() does not load permissions in a cron context; validate()
            // calls User::hasRight('facture', 'creer'), so load them explicitly.
            $user->loadRights();
            $GLOBALS['user'] = $user;

            $result = $invoice->validate($user);
            if ($result > 0) {
                $this->db->query("UPDATE " . $table . " SET status = 1, attempts = " . (((int) $row->attempts) + 1) . ", date_last_attempt = '" . $this->db->escape($this->db->idate($now)) . "', last_error = NULL WHERE rowid = " . ((int) $row->rowid));
            } else {
                $err = !empty($invoice->error) ? $invoice->error : 'Ponovna potrditev ni uspela.';
                $this->updateFailure($row, $now, $minutes, $err);
            }
        }
        return 0;
    }

    private function updateFailure($row, $now, $minutes, $error)
    {
        $table = MAIN_DB_PREFIX . 'furs_retry';
        $sql = "UPDATE " . $table . " SET attempts = " . (((int) $row->attempts) + 1)
            . ", next_attempt = '" . $this->db->escape($this->db->idate($now + $minutes * 60)) . "'"
            . ", date_last_attempt = '" . $this->db->escape($this->db->idate($now)) . "'"
            . ", last_error = '" . $this->db->escape(substr((string) $error, 0, 1000)) . "'"
            . " WHERE rowid = " . ((int) $row->rowid);
        $this->db->query($sql);
    }
}
