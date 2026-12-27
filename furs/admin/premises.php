<?php
/**
 * Business premises (BusinessPremiseID) management and registration at FURS.
 *
 * URL: /custom/furs/admin/premises.php
 */

$res=0;
if (! $res && file_exists("../main.inc.php")) $res=@include '../main.inc.php';
if (! $res && file_exists("../../main.inc.php")) $res=@include '../../main.inc.php';
if (! $res && file_exists("../../../main.inc.php")) $res=@include '../../../main.inc.php';
if (! $res && file_exists("../../../../main.inc.php")) $res=@include '../../../../main.inc.php';
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include '../../../../../main.inc.php';
if (! $res && preg_match('/\/custom\//', dirname($_SERVER["PHP_SELF"]))) $res=@include '../../../../main.inc.php';
if (! $res) die("Include of main fails");

require_once DOL_DOCUMENT_ROOT . '/custom/furs/class/furs.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once __DIR__ . '/_nav.php';

$langs->load("admin");
if (!$user->admin) {
    accessforbidden();
}

function furs_premise_type_label($type)
{
    $labels = array(
        'C' => 'C – posamezna elektronska naprava (brez drugega poslovnega prostora)',
        'A' => 'A – premičen objekt (vozilo, premična stojnica)',
        'B' => 'B – objekt na stalni lokaciji (stojnica, kiosk)',
        'RE' => 'RE – nepremični poslovni prostor (stavba + naslov)',
    );
    return isset($labels[$type]) ? $labels[$type] : $type;
}

$action = GETPOST('action', 'aZ09');
$companyTax = preg_replace('/\D+/', '', (string) ($mysoc->tva_intra ?? ($conf->global->MAIN_INFO_TVAINT ?? '')));
if (strlen($companyTax) > 8) {
    $companyTax = substr($companyTax, -8);
}

if ($action === 'use') {
    $rid = GETPOST('id', 'int');
    $sql = "SELECT premise_id FROM " . MAIN_DB_PREFIX . "furs_premise WHERE rowid = " . $rid;
    $resql = $db->query($sql);
    $row = $resql ? $db->fetch_object($resql) : null;
    if ($row) {
        if (dolibarr_set_const($db, 'FURS_BUSINESS_PREMISE_ID', $row->premise_id, 'chaine', 0, '', $conf->entity)) {
            setEventMessages('Poslovni prostor ' . $row->premise_id . ' je zdaj uporabljen pri računih.', null, 'mesgs');
        } else {
            setEventMessages('Aktivnega prostora ni bilo mogoče shraniti: ' . $db->lasterror(), null, 'errors');
        }
    } else {
        setEventMessages('Poslovnega prostora ni mogoče najti.', null, 'errors');
    }
}

if ($action === 'register') {
    $premiseId = GETPOST('premise_id', 'aZ09');
    $premiseType = GETPOST('premise_type', 'alpha');
    $validity = GETPOST('validity_date', 'none');
    $softwareSupplier = GETPOST('software_supplier_tax', 'none');
    $specialNotes = GETPOST('special_notes', 'restricthtml');

    $errors = array();
    if (!preg_match('/^[0-9A-Za-z]{1,20}$/', $premiseId)) {
        $errors[] = 'Oznaka poslovnega prostora sme imeti 1–20 črk ali števk.';
    }
    if (!in_array($premiseType, array('A', 'B', 'C', 'RE'), true)) {
        $errors[] = 'Izberite veljaven tip poslovnega prostora.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validity)) {
        $errors[] = 'Datum veljavnosti mora biti v obliki YYYY-MM-DD.';
    } else {
        $parts = explode('-', $validity);
        if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            $errors[] = 'Datum veljavnosti ni veljaven.';
        }
    }
    if (!preg_match('/^\d{8}$/', $softwareSupplier)) {
        $errors[] = 'Davčna številka ponudnika programske opreme mora imeti 8 števk.';
    }
    if (function_exists('mb_strlen') ? mb_strlen($specialNotes) > 1000 : strlen($specialNotes) > 1000) {
        $errors[] = 'Opombe so predolge (največ 1000 znakov).';
    }

    $bpIdentifier = array();
    if ($premiseType === 'RE') {
        $cadastral = (int) GETPOST('cadastral_number', 'int');
        $building = (int) GETPOST('building_number', 'int');
        $section = (int) GETPOST('building_section_number', 'int');
        $street = trim(GETPOST('street', 'restricthtml'));
        $houseNumber = trim(GETPOST('house_number', 'aZ09'));
        $houseAdd = trim(GETPOST('house_number_additional', 'aZ09'));
        $community = trim(GETPOST('community', 'restricthtml'));
        $city = trim(GETPOST('city', 'restricthtml'));
        $postcode = trim(GETPOST('postal_code', 'aZ09'));

        if ($cadastral < 0 || $cadastral > 9999 || $building < 0 || $building > 99999 || $section < 0 || $section > 9999) {
            $errors[] = 'Številke katastrske občine, stavbe in dela stavbe morajo biti v predpisanih mejah.';
        }
        if ($street === '' || $houseNumber === '' || $community === '' || $city === '' || !preg_match('/^\d{4}$/', $postcode)) {
            $errors[] = 'Za nepremični prostor vpišite ulico, hišno številko, naselje, pošto in 4-mestno poštno številko.';
        }
        $address = array(
            'Street' => $street,
            'HouseNumber' => $houseNumber,
            'Community' => $community,
            'City' => $city,
            'PostalCode' => $postcode,
        );
        if ($houseAdd !== '') {
            $address['HouseNumberAdditional'] = $houseAdd;
        }
        $bpIdentifier = array('RealEstateBP' => array(
            'PropertyID' => array(
                'CadastralNumber' => $cadastral,
                'BuildingNumber' => $building,
                'BuildingSectionNumber' => $section,
            ),
            'Address' => $address,
        ));
    } else {
        $bpIdentifier = array('PremiseType' => $premiseType);
    }

    if (empty($errors)) {
        $businessPremise = array(
            'BusinessPremiseID' => $premiseId,
            'BPIdentifier' => $bpIdentifier,
            'ValidityDate' => $validity,
            'SoftwareSupplier' => array(array('TaxNumber' => (int) $softwareSupplier)),
        );
        if ($specialNotes !== '') {
            $businessPremise['SpecialNotes'] = $specialNotes;
        }

        $api = new FursAPI($db, $conf, $user);
        $result = $api->registerPremise($businessPremise);
        if ($result > 0) {
            $bpJson = json_encode($bpIdentifier, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $now = $db->idate(dol_now());
            $table = MAIN_DB_PREFIX . 'furs_premise';
            $esc = array(
                'pid' => $db->escape($premiseId),
                'tax' => $db->escape($companyTax),
                'type' => $db->escape($premiseType),
                'json' => $db->escape($bpJson),
                'valid' => $db->escape($validity),
                'supplier' => $db->escape($softwareSupplier),
                'notes' => $db->escape($specialNotes),
                'now' => $db->escape($now),
            );
            $sel = $db->query("SELECT rowid FROM " . $table . " WHERE premise_id = '" . $esc['pid'] . "' AND tax_number = '" . $esc['tax'] . "'");
            $old = $sel ? $db->fetch_object($sel) : null;
            if ($old) {
                $sql = "UPDATE " . $table . " SET premise_type='" . $esc['type'] . "', bp_json='" . $esc['json'] . "', validity_date='" . $esc['valid'] . "', software_supplier_tax='" . $esc['supplier'] . "', special_notes='" . $esc['notes'] . "', registered=1, date_registration='" . $esc['now'] . "', date_modification='" . $esc['now'] . "', last_error=NULL WHERE rowid=" . ((int) $old->rowid);
            } else {
                $sql = "INSERT INTO " . $table . " (premise_id, tax_number, premise_type, bp_json, validity_date, software_supplier_tax, special_notes, registered, date_registration, date_modification) VALUES ('" . $esc['pid'] . "', '" . $esc['tax'] . "', '" . $esc['type'] . "', '" . $esc['json'] . "', '" . $esc['valid'] . "', '" . $esc['supplier'] . "', '" . $esc['notes'] . "', 1, '" . $esc['now'] . "', '" . $esc['now'] . "')";
            }
            if (!$db->query($sql)) {
                setEventMessages('Prostor je pri FURSU prijavljen, lokalni zapis pa ni uspel: ' . $db->lasterror(), null, 'errors');
            } else {
                dolibarr_set_const($db, 'FURS_SOFTWARE_SUPPLIER_TAX', $softwareSupplier, 'chaine', 0, '', $conf->entity);
                setEventMessages('Poslovni prostor ' . $premiseId . ' je prijavljen / posodobljen pri FURSU.', null, 'mesgs');
            }
        } else {
            setEventMessages('Napaka pri prijavi prostora: ' . $api->error, null, 'errors');
        }
    } else {
        foreach ($errors as $e) {
            setEventMessages($e, null, 'errors');
        }
    }
}

$premises = array();
$list = $db->query("SELECT * FROM " . MAIN_DB_PREFIX . "furs_premise ORDER BY premise_id");
if ($list) {
    while ($row = $db->fetch_object($list)) {
        $premises[] = $row;
    }
}
$activePremise = (string) ($conf->global->FURS_BUSINESS_PREMISE_ID ?? '');
$defaultLegacy = $conf->global->FURS_SOFTWARE_SUPPLIER_TAX ?? '';

llxHeader('', 'FURS poslovni prostori');
$linkback = '<a href="' . DOL_URL_ROOT . '/custom/furs/admin/setup.php">Nazaj na nastavitve FURS</a>';
print load_fiche_titre('Poslovni prostori – BusinessPremiseID', $linkback, 'title_setup');
furs_admin_tabs('premises');

print '<div class="info" style="margin-bottom:1em">Po tehnični specifikaciji FURS v3.3 je treba poslovni prostor pred pošiljanjem računov prijaviti z <code>BusinessPremiseRequest</code> na <code>/v1/cash_registers/invoices/register</code>. Brez prijave FURS vrne napako S006 »Podatki o poslovnem prostoru niso posredovani«. Trenutno uporabljen prostor: <strong>' . dol_escape_htmltag($activePremise ?: 'ni izbran') . '</strong>.</div>';
print '<div class="warning" style="margin-bottom:1em"><strong>Zapiranje prostora (ClosingTag=Z):</strong> modul zapiranja še ne pošilja. Če želite poslovni prostor trajno zapreti, odprite <a href="https://edavki.durs.si" target="_blank" rel="noopener">eDavke</a>, v obrazcu za prijavo/spremembo poslovnega prostora vnesite njegovo oznako in oddajte spremembo z oznako zaprtja (<code>ClosingTag=Z</code>). Po zaprtju v tem prostoru ne izdajajte več računov in ga v FURS nastavitvah zamenjajte z drugim odprtim prostorom. Brisanje zapisa v modulu ne zapre prostora pri FURSU.</div>';

print '<h3>Prijavljeni prostori</h3>';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>BusinessPremiseID</td><td>Tip</td><td>Veljaven od</td><td>Uporaba</td></tr>';
if (empty($premises)) {
    print '<tr class="oddeven"><td colspan="4">V modulu še ni shranjenih prostorov. Spodaj prijavite prvega.</td></tr>';
}
foreach ($premises as $p) {
    $useUrl = $_SERVER['PHP_SELF'] . '?action=use&id=' . ((int) $p->rowid) . '&token=' . urlencode(newToken());
    print '<tr class="oddeven">';
    print '<td><strong>' . dol_escape_htmltag($p->premise_id) . '</strong></td>';
    print '<td>' . dol_escape_htmltag(furs_premise_type_label($p->premise_type)) . '</td>';
    print '<td>' . dol_escape_htmltag($p->validity_date) . '</td>';
    print '<td>' . ((string) $p->premise_id === $activePremise ? 'Trenutno uporabljen' : '<a href="' . dol_escape_htmltag($useUrl) . '">Uporabi pri računih</a>') . '</td>';
    print '</tr>';
}
print '</table>';

print '<h3 style="margin-top:24px">Prijava / posodobitev poslovnega prostora</h3>';
print '<p>Za tip C (posamezna elektronska naprava brez drugega prostora) in premična tipa A/B ni treba vpisovati naslova. Za nepremični prostor izberite RE in izpolnite identifikacijo stavbe ter naslov.</p>';
print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="register">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven"><td>Oznaka poslovnega prostora (BusinessPremiseID) *</td><td><input type="text" name="premise_id" class="flat" maxlength="20" pattern="[0-9A-Za-z]{1,20}" required></td></tr>';
print '<tr class="oddeven"><td>Tip prostora *</td><td><select name="premise_type" id="furs_premise_type" class="flat" onchange="furs_toggle_bp_fields();">';
foreach (array('C', 'A', 'B', 'RE') as $t) {
    print '<option value="' . $t . '">' . dol_escape_htmltag(furs_premise_type_label($t)) . '</option>';
}
print '</select></td></tr>';
print '<tr class="oddeven"><td>Veljaven od *</td><td><input type="date" name="validity_date" class="flat" value="' . dol_escape_htmltag(date('Y-m-d')) . '" required></td></tr>';
print '<tr class="oddeven"><td>Davčna številka ponudnika programske opreme *</td><td><input type="text" name="software_supplier_tax" class="flat" maxlength="8" pattern="\d{8}" value="' . dol_escape_htmltag((string) $defaultLegacy) . '" required></td></tr>';

print '<tr id="furs_realestate" class="oddeven"><td colspan="2"><strong>Podatki za nepremični poslovni prostor (samo tip RE)</strong>';
print '<table class="noborder centpercent">';
print '<tr><td>Katastrska občina (številka)</td><td><input type="number" name="cadastral_number" min="0" max="9999" class="flat"></td><td>Številka stavbe</td><td><input type="number" name="building_number" min="0" max="99999" class="flat"></td><td>Številka dela stavbe</td><td><input type="number" name="building_section_number" min="0" max="9999" class="flat"></td></tr>';
print '<tr><td>Ulica</td><td><input type="text" name="street" maxlength="100" class="flat"></td><td>Hišna številka</td><td><input type="text" name="house_number" maxlength="10" class="flat"></td><td>Dodatek</td><td><input type="text" name="house_number_additional" maxlength="10" class="flat"></td></tr>';
print '<tr><td>Naselje</td><td><input type="text" name="community" maxlength="100" class="flat"></td><td>Pošta</td><td><input type="text" name="city" maxlength="40" class="flat"></td><td>Poštna številka</td><td><input type="text" name="postal_code" maxlength="4" pattern="\d{4}" class="flat"></td></tr>';
print '</table></td></tr>';
print '<tr class="oddeven"><td>Opombe (neobvezno)</td><td><textarea name="special_notes" rows="2" maxlength="1000" class="flat" style="width:100%"></textarea></td></tr>';
print '</table>';
print '<div class="tabsAction"><input type="submit" class="button" value="Prijavi / posodobi pri FURSU"></div>';
print '</form>';
?>
<script>
function furs_toggle_bp_fields() {
    var t = document.getElementById('furs_premise_type');
    var r = document.getElementById('furs_realestate');
    if (t && r) { r.style.display = (t.value === 'RE') ? '' : 'none'; }
}
if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', furs_toggle_bp_fields); } else { furs_toggle_bp_fields(); }
</script>
<?php
llxFooter();
$db->close();
