<?php
/**
 * FURS documentation: internal act and the official customer notice.
 *
 * URL: /custom/furs/admin/docs.php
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
if (!$user->admin) {
    accessforbidden();
}
require_once __DIR__ . '/_nav.php';
require_once __DIR__ . '/_numbering.php';

$numberingInfo = furs_numbering_info($db, $conf);
$defaultSigner = trim((string) $user->firstname . ' ' . (string) $user->lastname);
if ($defaultSigner === '') {
    $defaultSigner = (string) $user->login;
}

llxHeader('', 'FURS dokumentacija');
print load_fiche_titre('Dokumentacija za davčno potrjevanje računov', '<a href="' . DOL_URL_ROOT . '/custom/furs/admin/setup.php">Nastavitve FURS</a>', 'title_setup');
furs_admin_tabs('docs');

print '<div class="info" style="margin-bottom:18px">Stanje predpisov in uradnih obrazcev: 27. 12. 2026. Obvezna interna dokumentacija je <strong>interni akt</strong>; kupecm namenjeno <strong>obvestilo</strong> (pogovorno »zeleni list«) pa je predpisan obrazec, ki ga mora zavezanec objaviti. Interni akt ni javni obrazec in ga ni treba pošiljati FURSU – hraniti ga morate in predložiti na zahtevo v nadzoru.</div>';

print '<h2>1. Interni akt</h2>';
print '<p>Šesti odstavek 5. člena ZDavPR zahteva, da zavezanec predpiše pravila za dodeljevanje zaporednih številk računov, naredi popis poslovnih prostorov in dodeli oznake poslovnim prostorom v internem aktu. Akt mora biti sprejet pred začetkom izdaje računov pri gotovinskem poslovanju. FURS objavlja vzorce, ki vsebujejo popis prostorov, oznake elektronskih naprav in pravila številčenja ter na koncu predvidijo kraj, datum in podpis odgovorne osebe.</p>';
print '<p>Spodaj pripravite PDF predloge iz podatkov modula (podjetje, trenutno prijavljeni poslovni prostori in elektronska naprava). Predloga ni pravno mnenje: preverite jo, prilagodite dejanskemu poslovanju in jo podpišite. Za podpis je odgovorna oseba v podjetju.</p>';
print '<div class="info"><strong>Trenutno pravilo številčenja v sistemu:</strong> ' . dol_escape_htmltag($numberingInfo['text']) . ' <a href="' . DOL_URL_ROOT . '/custom/furs/admin/setup.php">Spremeni v nastavitvah FURS</a>';
if (!empty($numberingInfo['next'])) {
    print '<br><strong>Trenutno stanje zaporedja:</strong> ';
    $parts = array();
    foreach ($numberingInfo['next'] as $sequence) {
        $parts[] = ($sequence->period === 'ALL' ? 'neprekinjeno' : 'leto ' . $sequence->period) . ': naslednja številka ' . $sequence->next_number;
    }
    print dol_escape_htmltag(implode(' · ', $parts));
}
print '</div>';
print '<form method="GET" action="' . DOL_URL_ROOT . '/custom/furs/admin/internal_act.php" target="_blank">';
print '<table class="noborder centpercent">';
print '<tr class="oddeven"><td>Kraj sprejetja</td><td><input type="text" name="place" class="flat" value="' . dol_escape_htmltag($mysoc->town ?? '') . '"></td></tr>';
print '<tr class="oddeven"><td>Datum sprejetja</td><td><input type="date" name="act_date" class="flat" value="' . date('Y-m-d') . '"></td></tr>';
print '<tr class="oddeven"><td>Odgovorna oseba</td><td><input type="text" name="signer" class="flat" value="' . dol_escape_htmltag($defaultSigner) . '"></td></tr>';
print '<tr class="oddeven"><td>Funkcija odgovorne osebe</td><td><input type="text" name="signer_role" class="flat" value="odgovorna oseba"></td></tr>';
print '<tr class="oddeven"><td>Začetek uporabe</td><td><input type="date" name="start_date" class="flat" value="' . date('Y-m-d') . '"></td></tr>';
print '</table>';
print '<div class="tabsAction"><input type="submit" class="button" value="Poglej / natisni interni akt (PDF)"></div>';
print '</form>';

print '<h2 style="margin-top:28px">2. Obvestilo o obveznosti izdaje in prevzema računa (»zeleni list«)</h2>';
print '<p>Zavezanec mora v poslovnem prostoru na vsaki elektronski napravi za izdajanje računov oziroma na drugem vidnem mestu objaviti obvestilo iz 12. člena ZDavPR. Po 18. členu Pravilnika o izvajanju ZDavPR ima obvestilo zelen zgornji del (Pantone 355 C), na katerem je belo besedilo o obveznosti prodajalca, da izda in izroči račun, ter kupca, da ga prevzame in zadrži, skupaj s QR kodo za <code>www.fu.gov.si/blagajne</code>. Spodnji del je črn z besedilom »Vklopi razum, zahtevaj račun!«.</p>';
print '<p><strong>To ni podpisni interni dokument.</strong> Obvestilo je treba natisniti v predpisani velikosti in ga objaviti pred začetkom izdaje gotovinskih računov. Pri spletni prodaji se objavi na spletni strani, kjer kupec opravi nakup. Za fiksni poslovni prostor je minimalni format A5; za premični poslovni prostor je minimalni format A7. FURS dovoljuje A6 in A7 samo za premične prostore. Tiskanje izberite v dejanski velikosti (100 %).</p>';
$noticeBase = DOL_URL_ROOT . '/custom/furs/docs/obvestilo/';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>Format</td><td>Uporaba</td><td>Prenos</td></tr>';
foreach (array('A5' => 'Minimalni format za poslovni prostor', 'A4' => 'Poslovni prostor', 'A3' => 'Poslovni prostor', 'A7' => 'Premični prostor (minimalno)', 'A6' => 'Premični prostor') as $format => $use) {
    $file = $noticeBase . 'obvestilo-' . $format . '.pdf';
    print '<tr class="oddeven"><td><strong>' . $format . '</strong></td><td>' . dol_escape_htmltag($use) . '</td><td><a href="' . dol_escape_htmltag($file) . '" target="_blank" rel="noopener">Odpri PDF</a></td></tr>';
}
print '</table>';
print '<p><small>Uradni obrazci FURS, preneseni 27. 12. 2026. Vir: <a href="https://www.fu.gov.si/nadzor/podrocja/davcne_blagajne_in_vezane_knjige_racunov_vkr/" target="_blank" rel="noopener">FURS – Davčne blagajne in vezane knjige računov</a>.</small></p>';

print '<h2 style="margin-top:28px">3. Kaj še morate hraniti</h2>';
print '<ul>';
print '<li><strong>Interni akt:</strong> hranite podpisan izvod in ga predložite na zahtevo davčnega organa. Ne pošiljajte ga na FURS.</li>';
print '<li><strong>Obvestilo:</strong> objavljeno mora biti ves čas, ne le ob prvem obisku. Če imate več poslovnih prostorov, je treba obvestilo objaviti v vsakem od njih.</li>';
print '<li><strong>Zapiranje poslovnega prostora:</strong> modul tega ne pošilja sam. Za trajno zaprtje v eDavkih na obrazcu za prijavo/spremembo poslovnega prostora oddajte spremembo z <code>ClosingTag=Z</code>. Po zaprtju v tem prostoru ne izdajajte več računov in ga zamenjajte tudi v FURS nastavitvah. Brisanje zapisa v modulu prostora pri FURSU ne zapre.</li>';
print '<li><strong>Računi in evidence:</strong> izdane račune in podatke o njih hranite v skladu z ZDavP-2; dnevnik FURS modula je v tabeli <code>llx_furs_log</code>. Računi so še vedno predmet ZDDV-1 in računovodskih pravil.</li>';
print '<li><strong>Pooblastilo za eDavki:</strong> če dostop do eDavkov prepustite drugi osebi, je to ločeno pooblastilo zunanje osebe; ni obvezni sestavni del blagajniške dokumentacije in v tej predlogi ni vključeno.</li>';
print '</ul>';

llxFooter();
$db->close();
