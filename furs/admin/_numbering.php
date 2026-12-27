<?php
/**
 * Human-readable description of the configured FURS invoice numbering rule.
 */
if (!function_exists('furs_numbering_info')) {
    function furs_numbering_info($db, $conf)
    {
        $mode = strtolower(trim((string) ($conf->global->FURS_NUMBERING_MODE ?? 'rowid')));
        if (!in_array($mode, array('rowid', 'yearly', 'continuous'), true)) {
            $mode = 'rowid';
        }
        $start = max(1, (int) ($conf->global->FURS_NUMBERING_START ?? 1));
        if ($mode === 'yearly') {
            $text = 'Zaporedne številke računov si vsako koledarsko leto, od 1. januarja do 31. decembra, sledijo v neprekinjenem zaporedju od začetne številke ' . $start . ' do »n«, po posamezni elektronski napravi za izdajanje računov v poslovnem prostoru. Številčenje se začne znova vsako koledarsko leto.';
        } elseif ($mode === 'continuous') {
            $text = 'Zaporedne številke računov si po posamezni elektronski napravi za izdajanje računov v poslovnem prostoru sledijo v neprekinjenem zaporedju od začetne številke ' . $start . ' do »n«. Številčenje se ne začne znova vsako koledarsko leto.';
        } else {
            $text = 'Zaporedna številka računa je numerični ID računa v Dolibarrju (rowid), ki se dodeljuje samodejno. Je enolična in naraščajoča. Številčenje se ne začne znova vsako koledarsko leto.';
        }
        $next = array();
        $table = MAIN_DB_PREFIX . 'furs_number';
        $activePremise = (string) ($conf->global->FURS_BUSINESS_PREMISE_ID ?? '');
        $activeDevice = (string) ($conf->global->FURS_ELECTRONIC_DEVICE_ID ?? '');
        if ($mode !== 'rowid' && $activePremise !== '' && $activeDevice !== '') {
            $resql = $db->query("SELECT period, next_number FROM " . $table . " WHERE premise_id = '" . $db->escape($activePremise) . "' AND device_id = '" . $db->escape($activeDevice) . "' ORDER BY period");
            if ($resql) {
                while ($row = $db->fetch_object($resql)) {
                    $next[] = $row;
                }
            }
        }
        return array('mode' => $mode, 'start' => $start, 'text' => $text, 'next' => $next);
    }
}
