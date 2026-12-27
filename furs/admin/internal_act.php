<?php
/**
 * Generate an internal act PDF from the current company and FURS premises data.
 *
 * URL: /custom/furs/admin/internal_act.php?place=...&act_date=YYYY-MM-DD...
 */

$res=0;
if (! $res && file_exists("../main.inc.php")) $res=@include '../main.inc.php';
if (! $res && file_exists("../../main.inc.php")) $res=@include '../../main.inc.php';
if (! $res && file_exists("../../../main.inc.php")) $res=@include '../../../main.inc.php';
if (! $res && file_exists("../../../../main.inc.php")) $res=@include '../../../../main.inc.php';
if (! $res && file_exists("../../../../../main.inc.php")) $res=@include '../../../../../main.inc.php';
if (! $res && preg_match('/\/custom\//', dirname($_SERVER["PHP_SELF"]))) $res=@include '../../../../main.inc.php';
if (! $res) die("Include of main fails");

if (empty($user->admin)) {
    accessforbidden();
}

require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf.php';
require_once __DIR__ . '/_numbering.php';

function furs_act_h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function furs_act_date($value, $fallback)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
        return $fallback;
    }
    $parts = explode('-', $value);
    if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
        return $fallback;
    }
    return $value;
}

$place = trim(GETPOST('place', 'restricthtml'));
if ($place === '') {
    $place = (string) ($mysoc->town ?? '');
}
$actDate = furs_act_date(GETPOST('act_date', 'none'), date('Y-m-d'));
$startDate = furs_act_date(GETPOST('start_date', 'none'), date('Y-m-d'));
$signer = trim(GETPOST('signer', 'restricthtml'));
if ($signer === '') {
    $signer = trim((string) $user->firstname . ' ' . (string) $user->lastname);
    if ($signer === '') {
        $signer = (string) $user->login;
    }
}
$signerRole = trim(GETPOST('signer_role', 'restricthtml'));
if ($signerRole === '') {
    $signerRole = 'odgovorna oseba';
}
$numberingInfo = furs_numbering_info($db, $conf);
$numbering = $numberingInfo['text'];

$companyTax = preg_replace('/\D+/', '', (string) ($conf->global->MAIN_INFO_TVAINT ?? ($mysoc->tva_intra ?? '')));
if (strlen($companyTax) > 8) {
    $companyTax = substr($companyTax, -8);
}

$premises = array();
$sql = "SELECT * FROM " . MAIN_DB_PREFIX . "furs_premise WHERE tax_number = '" . $db->escape($companyTax) . "' ORDER BY premise_id";
$resql = $db->query($sql);
if ($resql) {
    while ($row = $db->fetch_object($resql)) {
        $premises[] = $row;
    }
}
if (empty($premises)) {
    $fallback = new stdClass();
    $fallback->premise_id = (string) ($conf->global->FURS_BUSINESS_PREMISE_ID ?? '');
    $fallback->premise_type = 'C';
    $fallback->bp_json = '{"PremiseType":"C"}';
    $fallback->validity_date = '';
    $premises[] = $fallback;
}

$typeLabels = array(
    'C' => 'C – posamezna elektronska naprava za izdajanje računov',
    'A' => 'A – premičen objekt (vozilo, premična stojnica)',
    'B' => 'B – objekt na stalni lokaciji (stojnica, kiosk)',
    'RE' => 'nepremični poslovni prostor',
);
$companyAddress = trim((string) ($mysoc->address ?? '') . ', ' . trim((string) ($mysoc->zip ?? '') . ' ' . (string) ($mysoc->town ?? '')), ', ');
$companyName = (string) ($mysoc->name ?? '');
$companyPhone = trim((string) ($mysoc->phone ?? ''));
$companyEmail = trim((string) ($mysoc->email ?? ''));
$companyWeb = trim((string) ($mysoc->url ?? ''));
$actDateDis = date('j. n. Y', strtotime($actDate));
$startDateDis = date('j. n. Y', strtotime($startDate));

$html = '<style>
h1 { text-align:center; font-size:16pt; margin:0 0 8px 0; }
h2 { text-align:center; font-size:12pt; font-weight:normal; margin:0 0 16px 0; }
p { font-size:10pt; line-height:1.35; }
table.border { border-collapse:collapse; width:100%; margin:8px 0 12px 0; }
table.border td, table.border th { border:0.5px solid #666; padding:5px; font-size:9pt; }
table.border th { background-color:#eee; font-weight:bold; }
.small { font-size:8pt; color:#555; }
.sign { width:100%; border-collapse:collapse; margin-top:16px; }
.sign td { width:50%; vertical-align:top; padding:6px 0; font-size:10pt; }
</style>';

$html .= '<h1>INTERNI AKT</h1>';
$html .= '<h2>o popisu poslovnih prostorov, dodelitvi oznak poslovnim prostorom in pravilih za dodeljevanje zaporednih številk računov</h2>';
$html .= '<p>V skladu s šestim odstavkom 5. člena Zakona o davčnem potrjevanju računov (ZDavPR) odgovorna oseba ' . furs_act_h($companyName) . (($companyAddress !== '') ? ', ' . furs_act_h($companyAddress) : '') . ', davčna številka ' . furs_act_h($companyTax) . ', ' . furs_act_h($signer) . ', ' . furs_act_h($signerRole) . ', sprejema</p>';
$html .= '<table class="border"><tr><th style="width:28%">Zavezanec</th><td>' . furs_act_h($companyName) . '</td></tr>';
if ($companyAddress !== '') {
    $html .= '<tr><th>Naslov</th><td>' . furs_act_h($companyAddress) . '</td></tr>';
}
$html .= '<tr><th>Davčna številka</th><td>' . furs_act_h($companyTax) . '</td></tr>';
if ($companyPhone !== '') {
    $html .= '<tr><th>Telefon</th><td>' . furs_act_h($companyPhone) . '</td></tr>';
}
if ($companyEmail !== '') {
    $html .= '<tr><th>E-pošta</th><td>' . furs_act_h($companyEmail) . '</td></tr>';
}
if ($companyWeb !== '') {
    $html .= '<tr><th>Splet</th><td>' . furs_act_h($companyWeb) . '</td></tr>';
}
$html .= '</table>';

$html .= '<p><strong>1. člen</strong><br>S tem internim aktom se ureja popis poslovnih prostorov in dodelitev oznak poslovnim prostorom ter predpisujejo pravila za dodeljevanje zaporednih številk računov v družbi ' . furs_act_h($companyName) . (($companyAddress !== '') ? ', ' . furs_act_h($companyAddress) : '') . ', davčna številka ' . furs_act_h($companyTax) . '.</p>';

$html .= '<p><strong>2. člen</strong><br>Popis poslovnih prostorov z dodeljenimi oznakami, pripadajočimi naslovi in identifikacijskimi oznakami iz registra nepremičnin:</p>';
$html .= '<table class="border"><tr><th>Oznaka poslovnega prostora</th><th>Naslov poslovnega prostora</th><th>Katastrska občina</th><th>Številka stavbe</th><th>Del stavbe</th><th>Vrsta poslovnega prostora</th><th>Veljaven od</th></tr>';
foreach ($premises as $p) {
    $address = '-';
    $cadastral = '-';
    $building = '-';
    $section = '-';
    $bp = json_decode((string) $p->bp_json, true);
    if (is_array($bp) && isset($bp['RealEstateBP'])) {
        $re = $bp['RealEstateBP'];
        $a = $re['Address'] ?? array();
        $address = trim(($a['Street'] ?? '') . ' ' . ($a['HouseNumber'] ?? '') . (!empty($a['HouseNumberAdditional']) ? ' ' . $a['HouseNumberAdditional'] : '') . ', ' . ($a['PostalCode'] ?? '') . ' ' . ($a['City'] ?? ''), ' ,');
        $cadastral = isset($re['PropertyID']['CadastralNumber']) ? (string) $re['PropertyID']['CadastralNumber'] : '-';
        $building = isset($re['PropertyID']['BuildingNumber']) ? (string) $re['PropertyID']['BuildingNumber'] : '-';
        $section = isset($re['PropertyID']['BuildingSectionNumber']) ? (string) $re['PropertyID']['BuildingSectionNumber'] : '-';
    }
    $type = isset($typeLabels[$p->premise_type]) ? $typeLabels[$p->premise_type] : (string) $p->premise_type;
    $validity = !empty($p->validity_date) ? date('j. n. Y', strtotime($p->validity_date)) : '-';
    $html .= '<tr><td>' . furs_act_h($p->premise_id) . '</td><td>' . furs_act_h($address) . '</td><td>' . furs_act_h($cadastral) . '</td><td>' . furs_act_h($building) . '</td><td>' . furs_act_h($section) . '</td><td>' . furs_act_h($type) . '</td><td>' . furs_act_h($validity) . '</td></tr>';
}
$html .= '</table>';

$activePremise = (string) ($conf->global->FURS_BUSINESS_PREMISE_ID ?? '');
$activeDevice = (string) ($conf->global->FURS_ELECTRONIC_DEVICE_ID ?? '');
if ($activePremise === '' && !empty($premises[0]->premise_id)) {
    $activePremise = (string) $premises[0]->premise_id;
}
$html .= '<p><strong>3. člen</strong><br>Oznake elektronskih naprav preko katerih se v posameznem poslovnem prostoru izdajajo računi:</p>';
$html .= '<table class="border"><tr><th>Oznaka poslovnega prostora</th><th>Oznaka elektronske naprave</th></tr><tr><td>' . furs_act_h($activePremise ?: '-') . '</td><td>' . furs_act_h($activeDevice ?: '-') . '</td></tr></table>';

$html .= '<p><strong>4. člen</strong><br>' . nl2br(furs_act_h($numbering)) . '</p>';
$html .= '<p><strong>5. člen</strong><br>Ta akt začne veljati ' . furs_act_h($startDateDis) . '.</p>';

$html .= '<table class="sign"><tr><td>' . furs_act_h($place) . ', dne ' . furs_act_h($actDateDis) . '</td><td>Odgovorna oseba:<br><br>' . furs_act_h($signer) . '<br>' . furs_act_h($signerRole) . '<br><br>Podpis: ______________________________</td></tr></table>';
$html .= '<p class="small">Predloga, ustvarjena iz modula FURS v Dolibarrju. Pred podpisom preverite podatke in jo uskladite z dejanskim poslovanjem. Interni akt hranite in predložite na zahtevo davčnega organa.</p>';

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
$pdf->SetCreator('Dolibarr FURS modul');
$pdf->SetAuthor($companyName);
$pdf->SetTitle('Interni akt – popis poslovnih prostorov in pravila številčenja računov');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(20, 18, 20);
$pdf->SetAutoPageBreak(true, 18);
$pdf->AddPage();
$pdf->SetFont('dejavusans', '', 10);
$pdf->writeHTML($html, true, false, true, false, '');
$pdf->Output('interni-akt.pdf', 'I');
exit;
