<?php
/**
 * \file htdocs/custom/furs/admin/setup.php
 * \ingroup furs
 * \brief Setup page for FURS module
 */

$res=0;
if (! $res && file_exists("../main.inc.php")) $res=@include '../main.inc.php';
if (! $res && file_exists("../../main.inc.php")) $res=@include '../../main.inc.php';
if (! $res && file_exists("../../../main.inc.php")) $res=@include '../../../main.inc.php';
if (! $res && file_exists("../../../../main.inc.php")) $res=@include '../../../../main.inc.php';
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include '../../../../../main.inc.php';
if (! $res && preg_match('/\/custom\//', dirname($_SERVER["PHP_SELF"]))) $res=@include '../../../../main.inc.php';
if (! $res) die("Include of main fails");

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

$langs->load("admin");

if (!$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

if ($action == 'update') {
    $furs_env = GETPOST('furs_env', 'alpha');
    $furs_val_mode = GETPOST('furs_val_mode', 'alpha');
    $furs_pwd = GETPOST('furs_pwd', 'none');
    $premise = GETPOST('furs_business_premise_id', 'aZ09');
    $device = GETPOST('furs_electronic_device_id', 'aZ09');
    $structure = GETPOST('furs_numbering_structure', 'alpha');
    $operator = GETPOST('furs_operator_tax_number', 'alpha');
    $codeType = strtoupper(GETPOST('furs_code_type', 'aZ09'));

    if (!in_array($furs_env, array('test', 'prod'), true)) {
        $furs_env = 'test';
    }
    if (!in_array($furs_val_mode, array('cash_only', 'all'), true)) {
        $furs_val_mode = 'all';
    }
    if (!in_array($structure, array('B', 'C'), true)) {
        $structure = 'B';
    }
    if (!preg_match('/^[0-9A-Za-z]{1,20}$/', $premise)) {
        setEventMessages('Oznaka poslovnega prostora sme vsebovati le črke in številke (največ 20 znakov).', null, 'errors');
        $premise = '';
    }
    if (!preg_match('/^[0-9A-Za-z]{1,20}$/', $device)) {
        setEventMessages('Oznaka elektronske naprave sme vsebovati le črke in številke (največ 20 znakov).', null, 'errors');
        $device = '';
    }
    if ($operator !== '' && !preg_match('/^\d{8}$/', $operator)) {
        setEventMessages('Davčna številka operaterja mora imeti 8 števk.', null, 'errors');
        $operator = '';
    }
    if (!in_array($codeType, array('QR', 'CODE128'), true)) {
        $codeType = 'QR';
    }

    $db->begin();
    $error = 0;

    $res = dolibarr_set_const($db, "FURS_ENVIRONMENT", $furs_env, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_VALIDATION_MODE", $furs_val_mode, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_BUSINESS_PREMISE_ID", $premise, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_ELECTRONIC_DEVICE_ID", $device, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_NUMBERING_STRUCTURE", $structure, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_OPERATOR_TAX_NUMBER", $operator, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_CODE_TYPE", $codeType, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;

    if (!empty($furs_pwd) || $furs_pwd === '0') {
        $res = dolibarr_set_const($db, "FURS_P12_PASSWORD", $furs_pwd, 'chaine', 0, '', $conf->entity);
        if (!$res) $error++;
    }

    if (!empty($_FILES['furs_cert']['name'])) {
        $upload_dir = DOL_DATA_ROOT . '/furs';
        if (!dol_is_dir($upload_dir)) {
            dol_mkdir($upload_dir);
        }
        $target_file = $upload_dir . '/furs_cert.p12';
        if (move_uploaded_file($_FILES['furs_cert']['tmp_name'], $target_file)) {
            @chmod($target_file, 0600);
            setEventMessages("Certifikat uspešno naložen.", null, 'mesgs');
        } else {
            setEventMessages("Napaka pri nalaganju certifikata.", null, 'errors');
            $error++;
        }
    }

    if (!$error) {
        $db->commit();
        setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
    } else {
        $db->rollback();
        setEventMessages($langs->trans("Error"), null, 'errors');
    }
}

llxHeader('', "FURS Setup");

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre("Nastavitve modula FURS", $linkback, 'title_setup');

print '<div class="info" style="margin-bottom:1em">Tehnične specifikacije FURS: uporablja se protokol JSON/JWS in testno (VDZ) ali produkcijsko okolje. Za vsak račun se izračuna ZOI in iz odgovora FURS prebere EOR. Brez veljavnega EOR se račun ne potrdi.</div>';

print '<form action="' . $_SERVER["PHP_SELF"] . '" method="POST" enctype="multipart/form-data">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>Nastavitev</td><td>Vrednost</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Okolje (Test / Produkcija)</td>';
print '<td><select name="furs_env" class="flat">';
print '<option value="test"' . (empty($conf->global->FURS_ENVIRONMENT) || $conf->global->FURS_ENVIRONMENT == 'test' ? ' selected' : '') . '>Test (VDZ)</option>';
print '<option value="prod"' . ($conf->global->FURS_ENVIRONMENT == 'prod' ? ' selected' : '') . '>Produkcija</option>';
print '</select></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Način potrjevanja<br><small>Pozor: V primeru "Samo gotovinski" morajo imeti negotovinski računi drugačno masko številčenja!</small></td>';
print '<td><select name="furs_val_mode" class="flat">';
print '<option value="cash_only"' . (empty($conf->global->FURS_VALIDATION_MODE) || $conf->global->FURS_VALIDATION_MODE == 'cash_only' ? ' selected' : '') . '>Samo gotovinski računi</option>';
print '<option value="all"' . ($conf->global->FURS_VALIDATION_MODE == 'all' ? ' selected' : '') . '>Vsi računi (gotovinski in negotovinski)</option>';
print '</select></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Oznaka poslovnega prostora (BusinessPremiseID)</td>';
print '<td><input type="text" name="furs_business_premise_id" value="' . dol_escape_htmltag($conf->global->FURS_BUSINESS_PREMISE_ID ?? '') . '" class="flat" maxlength="20" pattern="[0-9A-Za-z]{1,20}"></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Oznaka elektronske naprave (ElectronicDeviceID)</td>';
print '<td><input type="text" name="furs_electronic_device_id" value="' . dol_escape_htmltag($conf->global->FURS_ELECTRONIC_DEVICE_ID ?? '') . '" class="flat" maxlength="20" pattern="[0-9A-Za-z]{1,20}"></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Način številčenja (NumberingStructure)</td>';
print '<td><select name="furs_numbering_structure" class="flat">';
print '<option value="B"' . ((empty($conf->global->FURS_NUMBERING_STRUCTURE) || ($conf->global->FURS_NUMBERING_STRUCTURE ?? '') == 'B') ? ' selected' : '') . '>B – po elektronski napravi</option>';
print '<option value="C"' . (($conf->global->FURS_NUMBERING_STRUCTURE ?? '') == 'C' ? ' selected' : '') . '>C – centralno na poslovnem prostoru</option>';
print '</select></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Davčna številka operaterja (OperatorTaxNumber)</td>';
print '<td><input type="text" name="furs_operator_tax_number" value="' . dol_escape_htmltag($conf->global->FURS_OPERATOR_TAX_NUMBER ?? '') . '" class="flat" maxlength="8" pattern="\d{8}" placeholder="8 števk, npr. 12345678"></td>';
print '</tr>';

$codeType = strtoupper($conf->global->FURS_CODE_TYPE ?? 'QR');
print '<tr class="oddeven">';
print '<td>Koda pod ZOI</td>';
print '<td><select name="furs_code_type" class="flat">';
print '<option value="QR"' . ($codeType !== 'CODE128' ? ' selected' : '') . '>QR – ena koda 25 × 25 modulov, raven M (privzeto)</option>';
print '<option value="CODE128"' . ($codeType === 'CODE128' ? ' selected' : '') . '>1D – tri kode Code 128 (3 × 20 mest)</option>';
print '</select><br><small>QR je enakovredna alternativa po poglavju 11 dokumentacije FURS v3.3. Koda se natisne pod tekstovnim ZOI.</small></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Geslo za .p12 certifikat</td>';
print '<td><input type="password" name="furs_pwd" value="" class="flat" autocomplete="new-password" placeholder="' . (!empty($conf->global->FURS_P12_PASSWORD) ? 'Geslo je nastavljeno – pustite prazno, če ga ne spreminjate' : 'Vnesite geslo certifikata') . '">';
print '<br><small>Geslo se shrani kot konstanta v bazi in se ne prikaže več. Ne vpisujte ga v git.</small></td>';
print '</tr>';

$certPath = DOL_DATA_ROOT . '/furs/furs_cert.p12';
print '<tr class="oddeven">';
print '<td>Naloži certifikat (.p12)</td>';
print '<td><input type="file" name="furs_cert" class="flat" accept=".p12">';
print '<br><small>' . (is_file($certPath) ? 'Certifikat je naložen (' . dol_escape_htmltag(date('d.m.Y H:i', filemtime($certPath))) . ').' : 'Certifikat še ni naložen.') . '</small></td>';
print '</tr>';

print '</table>';

print '<div class="tabsAction">';
print '<input type="submit" class="button" value="' . $langs->trans("Save") . '">';
print '</div>';

print '</form>';

llxFooter();
$db->close();
