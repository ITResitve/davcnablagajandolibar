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
require_once __DIR__ . '/_nav.php';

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
    $codeType = strtoupper(GETPOST('furs_code_type', 'aZ09'));
    $numberingMode = strtolower(GETPOST('furs_numbering_mode', 'alpha'));
    $numberingStart = (int) GETPOST('furs_numbering_start', 'int');
    $retryMinutes = (int) GETPOST('furs_retry_minutes', 'int');
    $cashModes = array();
    if (!empty($_POST['furs_cash_modes']) && is_array($_POST['furs_cash_modes'])) {
        foreach ($_POST['furs_cash_modes'] as $cashModeId) {
            $cashModeId = (int) $cashModeId;
            if ($cashModeId > 0) {
                $cashModes[] = $cashModeId;
            }
        }
    }
    $cashModes = array_values(array_unique($cashModes));
    sort($cashModes);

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
    if (!in_array($codeType, array('QR', 'CODE128'), true)) {
        $codeType = 'QR';
    }
    if (!in_array($numberingMode, array('rowid', 'yearly', 'continuous'), true)) {
        $numberingMode = 'rowid';
    }
    if ($numberingStart < 1) {
        $numberingStart = 1;
    }
    if ($retryMinutes < 1) {
        $retryMinutes = 5;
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
    $res = dolibarr_set_const($db, "FURS_CODE_TYPE", $codeType, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_NUMBERING_MODE", $numberingMode, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_NUMBERING_START", (string) $numberingStart, 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_CASH_PAYMENT_MODES", json_encode($cashModes), 'chaine', 0, '', $conf->entity);
    if (!$res) $error++;
    $res = dolibarr_set_const($db, "FURS_RETRY_MINUTES", (string) $retryMinutes, 'chaine', 0, '', $conf->entity);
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
furs_admin_tabs('setup');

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
print '<td>Davčne številke operaterjev</td>';
print '<td>OperatorTaxNumber je davčna številka fizične osebe, ki izda račun. Vpisana je za vsakega uporabnika Dolibarrja posebej. <a href="' . DOL_URL_ROOT . '/custom/furs/admin/operators.php">Uredi operaterje</a></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>Poslovni prostori pri FURSU</td>';
print '<td>Poslovni prostor mora biti prijavljen pri FURSU, preden se uporabi njegova oznaka na računu. <a href="' . DOL_URL_ROOT . '/custom/furs/admin/premises.php">Prijavi / uredi poslovne prostore</a></td>';
print '</tr>';

$codeType = strtoupper($conf->global->FURS_CODE_TYPE ?? 'QR');
print '<tr class="oddeven">';
print '<td>Koda pod ZOI</td>';
print '<td><select name="furs_code_type" class="flat">';
print '<option value="QR"' . ($codeType !== 'CODE128' ? ' selected' : '') . '>QR – ena koda 25 × 25 modulov, raven M (privzeto)</option>';
print '<option value="CODE128"' . ($codeType === 'CODE128' ? ' selected' : '') . '>1D – tri kode Code 128 (3 × 20 mest)</option>';
print '</select><br><small>QR je enakovredna alternativa po poglavju 11 dokumentacije FURS v3.3. Koda se natisne pod tekstovnim ZOI.</small></td>';
print '</tr>';

$numberingMode = strtolower($conf->global->FURS_NUMBERING_MODE ?? 'rowid');
$numberingStart = max(1, (int) ($conf->global->FURS_NUMBERING_START ?? 1));
print '<tr class="oddeven">';
print '<td>Številčenje računov (FURS InvoiceNumber)</td>';
print '<td><select name="furs_numbering_mode" class="flat">';
print '<option value="rowid"' . ($numberingMode === 'rowid' ? ' selected' : '') . '>ID računa v Dolibarrju (obstoječe, neprekinjeno)</option>';
print '<option value="yearly"' . ($numberingMode === 'yearly' ? ' selected' : '') . '>Letno po elektronski napravi (1. 1.–31. 12.)</option>';
print '<option value="continuous"' . ($numberingMode === 'continuous' ? ' selected' : '') . '>Neprekinjeno po elektronski napravi</option>';
print '</select><br><small>Izbira določa FURS InvoiceNumber in opis v internem aktu. Za vsako napravo/leto se začne pri začetni številki; obstoječe zaporedje se nadaljuje.</small></td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>Začetna številka zaporedja</td>';
print '<td><input type="number" name="furs_numbering_start" min="1" class="flat" value="' . $numberingStart . '"><br><small>Uporabi se ob prvem zagonu novega zaporedja. Če je za prostor/napravo že shranjeno stanje, se nadaljuje od njega.</small></td>';
print '</tr>';

$cashModesSaved = json_decode((string) ($conf->global->FURS_CASH_PAYMENT_MODES ?? '[]'), true);
if (!is_array($cashModesSaved)) {
    $cashModesSaved = array();
}
$cashModesSaved = array_map('intval', $cashModesSaved);
print '<tr class="oddeven">';
print '<td>Načini plačila, ki štejejo za gotovinsko poslovanje</td>';
print '<td><em>Obkljukajte načine, ki se po ZDavPR štejejo za gotovino (npr. gotovina, plačilne kartice, ček). Bank transfer in direktna obremenitev praviloma nista gotovinsko plačilo. To mapiranje se uporabi samo v načinu »samo gotovinski«.</em><br>';
$paymentRes = $db->query("SELECT id, code, libelle FROM " . MAIN_DB_PREFIX . "c_paiement ORDER BY id");
if ($paymentRes) {
    while ($pay = $db->fetch_object($paymentRes)) {
        print '<label style="display:block;margin:3px 0"><input type="checkbox" name="furs_cash_modes[]" value="' . ((int) $pay->id) . '"' . (in_array((int) $pay->id, $cashModesSaved, true) ? ' checked' : '') . '> ' . dol_escape_htmltag($pay->libelle) . ' <span class="opacitymedium">(' . dol_escape_htmltag($pay->code) . ', ID ' . ((int) $pay->id) . ')</span></label>';
    }
} else {
    print '<span class="error">Načinov plačila ni mogoče prebrati iz baze.</span>';
}
print '<br><small>Če je izbran način »samo gotovinski« in noben način ni obkljukan, bo modul potrditev zavrnil z opozorilom (da ne bi neopazno izpustil računov).</small></td>';
print '</tr>';

$retryMinutes = max(1, (int) ($conf->global->FURS_RETRY_MINUTES ?? 5));
print '<tr class="oddeven">';
print '<td>Ponovni poskus po prekinitvi povezave</td>';
print '<td><input type="number" name="furs_retry_minutes" min="1" max="10080" class="flat" value="' . $retryMinutes . '"> minut<br><small>Velja za račune v osnutku, pri katerih je FURS klic odpovedal zaradi povezave ali strežniške napake. Potrebuje vklopljen modul Cron in delujoč Dolibarr cron (periodično opravilo FURS – ponovni poskus).</small></td>';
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
