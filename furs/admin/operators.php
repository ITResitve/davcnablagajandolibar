<?php
/**
 * Per-user operator tax numbers for FURS (OperatorTaxNumber / ForeignOperator).
 *
 * URL: /custom/furs/admin/operators.php
 */

$res=0;
if (! $res && file_exists("../main.inc.php")) $res=@include '../main.inc.php';
if (! $res && file_exists("../../main.inc.php")) $res=@include '../../main.inc.php';
if (! $res && file_exists("../../../main.inc.php")) $res=@include '../../../main.inc.php';
if (! $res && file_exists("../../../../main.inc.php")) $res=@include '../../../../main.inc.php';
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include '../../../../../main.inc.php';
if (! $res && preg_match('/\/custom\//', dirname($_SERVER["PHP_SELF"]))) $res=@include '../../../../main.inc.php';
if (! $res) die("Include of main fails");

$langs->load("admin");
require_once __DIR__ . '/_nav.php';

if (!$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

$userSql = "SELECT rowid, login, firstname, lastname, statut, admin FROM " . MAIN_DB_PREFIX . "user ORDER BY login";
$resql = $db->query($userSql);
$users = array();
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $users[] = $obj;
    }
}

if ($action === 'update') {
    $postedTax = (isset($_POST['operator_tax']) && is_array($_POST['operator_tax'])) ? $_POST['operator_tax'] : array();
    $postedForeign = (isset($_POST['operator_foreign']) && is_array($_POST['operator_foreign'])) ? $_POST['operator_foreign'] : array();

    $db->begin();
    $error = 0;
    foreach ($users as $u) {
        $uid = (int) $u->rowid;
        $tax = isset($postedTax[$uid]) ? preg_replace('/\D+/', '', (string) $postedTax[$uid]) : '';
        $foreign = !empty($postedForeign[$uid]) ? 1 : 0;
        if ($foreign) {
            $tax = '';
        }
        if (!$foreign && $tax !== '' && strlen($tax) !== 8) {
            setEventMessages('Davčna številka operaterja ' . $u->login . ' mora imeti 8 števk (ali označite tujo osebo).', null, 'errors');
            $error++;
            continue;
        }

        if ($foreign || $tax !== '') {
            $sql = "REPLACE INTO " . MAIN_DB_PREFIX . "furs_operator (fk_user, tax_number, foreign_operator, date_modification) VALUES ("
                . $uid . ", "
                . ($tax !== '' ? "'" . $db->escape($tax) . "'" : "NULL") . ", "
                . $foreign . ", "
                . "'" . $db->escape($db->idate(dol_now())) . "')";
        } else {
            $sql = "DELETE FROM " . MAIN_DB_PREFIX . "furs_operator WHERE fk_user = " . $uid;
        }
        if (!$db->query($sql)) {
            $error++;
            setEventMessages('Napaka pri shranjevanju uporabnika ' . $u->login . ': ' . $db->lasterror(), null, 'errors');
        }
    }
    if (!$error) {
        $db->commit();
        setEventMessages('Nastavitve operaterjev so shranjene.', null, 'mesgs');
    } else {
        $db->rollback();
    }
}

$operators = array();
$opSql = "SELECT fk_user, tax_number, foreign_operator FROM " . MAIN_DB_PREFIX . "furs_operator";
$opRes = $db->query($opSql);
if ($opRes) {
    while ($row = $db->fetch_object($opRes)) {
        $operators[(int) $row->fk_user] = $row;
    }
}

llxHeader('', 'FURS operaterji');
$linkback = '<a href="' . DOL_URL_ROOT . '/custom/furs/admin/setup.php">Nazaj na nastavitve FURS</a>';
print load_fiche_titre('Operaterji – davčne številke', $linkback, 'title_setup');
furs_admin_tabs('operators');

print '<div class="info" style="margin-bottom:1em">Po tehnični specifikaciji FURS v3.3 (R_3.10–R_3.11) je <code>OperatorTaxNumber</code> davčna številka fizične osebe, ki izda račun na elektronski napravi. Za vsakega uporabnika Dolibarrja, ki potrjuje račune, vpišite njegovih 8 števk. Če operater nima slovenske davčne številke, označite <strong>Tuja oseba</strong>; polje se v zahtevku izpusti in pošlje se <code>ForeignOperator=true</code>. Davčna številka podjetja se uporabi le pri samopostrežni izdaji brez prisotne osebe, kar ta različica še nima ločenega načina.</div>';

print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>Uporabnik Dolibarrja</td><td>Davčna številka operaterja</td><td>Tuja oseba (brez slovenske davčne številke)</td></tr>';

if (empty($users)) {
    print '<tr class="oddeven"><td colspan="3">Ni uporabnikov.</td></tr>';
}
foreach ($users as $u) {
    $uid = (int) $u->rowid;
    $op = isset($operators[$uid]) ? $operators[$uid] : null;
    $tax = $op && $op->tax_number ? (string) $op->tax_number : '';
    $foreign = $op && !empty($op->foreign_operator);
    $name = trim((string) $u->firstname . ' ' . (string) $u->lastname);
    $label = ($name !== '' ? $name : $u->login) . ' (' . $u->login . ')';
    if (!empty($u->admin)) {
        $label .= ' – admin';
    }
    print '<tr class="oddeven">';
    print '<td>' . dol_escape_htmltag($label) . '</td>';
    print '<td><input type="text" name="operator_tax[' . $uid . ']" value="' . dol_escape_htmltag($tax) . '" class="flat" maxlength="8" inputmode="numeric" pattern="\d{8}" placeholder="8 števk, npr. 12345678"></td>';
    print '<td><label><input type="checkbox" name="operator_foreign[' . $uid . ']" value="1"' . ($foreign ? ' checked' : '') . '> Tuja oseba</label></td>';
    print '</tr>';
}
print '</table>';
print '<div class="tabsAction"><input type="submit" class="button" value="Shrani davčne številke operaterjev"></div>';
print '</form>';

llxFooter();
$db->close();
