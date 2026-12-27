<?php
/**
 * Shared navigation tabs for FURS administration pages.
 */
if (!function_exists('furs_admin_tabs')) {
    function furs_admin_tabs($active)
    {
        $items = array(
            'setup' => array('Nastavitve', 'setup.php'),
            'premises' => array('Poslovni prostori', 'premises.php'),
            'operators' => array('Operaterji', 'operators.php'),
            'docs' => array('Dokumentacija', 'docs.php'),
        );
        print '<div class="tabs furs-admin-tabs" style="margin:12px 0 18px">';
        foreach ($items as $key => $item) {
            print '<a class="tab' . ($key === $active ? ' active' : '') . '" href="' . DOL_URL_ROOT . '/custom/furs/admin/' . $item[1] . '">' . dol_escape_htmltag($item[0]) . '</a>';
        }
        print '</div>';
    }
}
