<?php
/**
 * Printable FURS-verified receipt for an invoice.
 * URL: /custom/furs/receipt.php?facid=<invoice id>
 */

require_once '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
require_once __DIR__ . '/class/fursbarcode.class.php';

if (empty($user->id)) {
    header('Location: ' . DOL_URL_ROOT . '/index.php');
    exit;
}
if (!$user->hasRight('facture', 'lire')) {
    accessforbidden();
}

$facid = GETPOST('facid', 'int');
$invoice = new Facture($db);
if ($facid <= 0 || $invoice->fetch($facid) <= 0) {
    http_response_code(404);
    exit('Račun ne obstaja.');
}
if (method_exists($invoice, 'fetch_thirdparty')) {
    $invoice->fetch_thirdparty();
}
$invoice->fetch_lines();

$fursLog = null;
$sql = "SELECT * FROM " . MAIN_DB_PREFIX . "furs_log WHERE fk_facture = " . (int) $invoice->id . " AND status = 1 ORDER BY rowid DESC LIMIT 1";
$resql = $db->query($sql);
if ($resql) {
    $fursLog = $db->fetch_object($resql);
}
if (!$fursLog) {
    http_response_code(404);
    exit('Ta račun še ni davčno potrjen pri FURS.');
}

$zoi = (string) $fursLog->zoi;
$eor = (string) $fursLog->eor;
$taxNumber = (string) ($fursLog->tax_number ?: preg_replace('/\D+/', '', (string) ($mysoc->tva_intra ?? '')));
$issueDateTime = (string) ($fursLog->issue_datetime ?: $fursLog->date_creation);
$isCreditNote = ((int) $invoice->type === 2);
$documentTitle = $isCreditNote ? 'Davčno potrjen dobropis / storno' : 'Davčno potrjen gotovinski račun';
$codeType = strtoupper(trim(getDolGlobalString('FURS_CODE_TYPE', 'QR')));
if (!in_array($codeType, array('QR', 'CODE128'), true)) {
    $codeType = 'QR';
}
$barcode = FursBarcode::render($zoi, $taxNumber, $issueDateTime, $codeType);
$isQr = ($barcode['kind'] === 'QR');
$eorDisplay = preg_replace('/^([a-f0-9]{8})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{12})$/i', '$1-$2-$3-$4-$5', $eor);
$environment = getDolGlobalString('FURS_ENVIRONMENT', 'test') === 'prod' ? 'Produkcija' : 'Testno okolje VDZ';
function furs_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="sl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>FURS račun <?php echo furs_h($invoice->ref); ?></title>
<style>
body { margin:0; padding:24px; background:#f2f4f6; color:#17202a; font:14px/1.45 Arial, sans-serif; }
.furs-actions { max-width:760px; margin:0 auto 16px; display:flex; justify-content:space-between; gap:12px; align-items:center; }
.furs-actions button { border:0; border-radius:6px; padding:10px 16px; background:#263c5c; color:#fff; font:inherit; cursor:pointer; }
.furs-paper { box-sizing:border-box; width:100%; max-width:760px; margin:0 auto; padding:28px 32px; background:#fff; border:1px solid #d8dde3; }
.furs-head { display:flex; justify-content:space-between; gap:24px; border-bottom:2px solid #17202a; padding-bottom:14px; }
.furs-head h1 { margin:0 0 5px; font-size:22px; }
.furs-head p { margin:2px 0; }
.furs-meta { text-align:right; }
.furs-title { margin:22px 0 8px; font-size:19px; }
.furs-party { margin:0 0 16px; white-space:pre-line; }
table.furs-lines { width:100%; border-collapse:collapse; margin-top:14px; font-size:13px; }
.furs-lines th, .furs-lines td { padding:6px 4px; border-bottom:1px solid #88939e; text-align:left; vertical-align:top; }
.furs-lines th:last-child, .furs-lines td:last-child, .furs-lines th:nth-child(2), .furs-lines td:nth-child(2), .furs-lines th:nth-child(3), .furs-lines td:nth-child(3) { text-align:right; }
.furs-totals { margin:12px 0 0 auto; width:290px; border-collapse:collapse; }
.furs-totals td { padding:3px 0; }
.furs-totals td:last-child { text-align:right; }
.furs-totals .total { padding-top:8px; border-top:2px solid #17202a; font-size:18px; font-weight:bold; }
.furs-confirm { margin-top:24px; padding-top:12px; border-top:2px solid #17202a; }
.furs-confirm h2 { font-size:16px; margin:0 0 8px; }
.furs-code { margin:5px 0; font:14px/1.5 "Courier New", monospace; }
.furs-code strong { display:inline-block; min-width:42px; }
.furs-code code { word-break:break-all; font:inherit; }
.furs-barcodes { margin-top:14px; }
.furs-barcodes .bc { box-sizing:border-box; margin:5px 0; padding:0 6mm; overflow:hidden; background:#fff; }
.furs-barcodes svg { display:block; width:auto; max-width:100%; height:auto; margin:0 auto; }
.furs-barcodes .bc--qr { padding:4mm; }
.furs-barcodes .bc--qr svg { width:25mm; height:25mm; max-width:none; }
.furs-foot { margin-top:24px; font-size:11px; color:#555; }
@media print {
  body { padding:0; background:#fff; }
  .furs-actions { display:none; }
  .furs-paper { max-width:100%; border:0; padding:0; }
}
</style>
</head>
<body>
<div class="furs-actions">
  <span>FURS izpis za račun <?php echo furs_h($invoice->ref); ?> · <?php echo furs_h($environment); ?></span>
  <button type="button" onclick="window.print();return false;">Natisni račun</button>
</div>
<article class="furs-paper">
  <div class="furs-head">
    <div>
      <h1><?php echo furs_h($mysoc->name); ?></h1>
      <p><?php echo furs_h($mysoc->address); ?></p>
      <p><?php echo furs_h(trim(($mysoc->zip ?? '') . ' ' . ($mysoc->town ?? ''))); ?></p>
      <p>Davčna številka: <?php echo furs_h($taxNumber); ?><?php if (!empty($mysoc->tva_intra)) { echo ' · ID za DDV: ' . furs_h($mysoc->tva_intra); } ?></p>
    </div>
    <div class="furs-meta">
      <p><strong>Račun:</strong> <?php echo furs_h($invoice->ref); ?></p>
      <p><strong>Datum izdaje:</strong> <?php echo furs_h(date('d.m.Y', strtotime($issueDateTime))); ?></p>
      <p><strong>Čas izdaje:</strong> <?php echo furs_h(date('H:i', strtotime($issueDateTime))); ?></p>
      <p><strong>FURS št.:</strong> <?php echo furs_h(($fursLog->business_premise_id ?: '') . '-' . ($fursLog->electronic_device_id ?: '') . '-' . ($fursLog->invoice_number ?: '')); ?></p>
    </div>
  </div>

  <h2 class="furs-title"><?php echo furs_h($documentTitle); ?></h2>
  <p class="furs-party"><strong>Kupec:</strong> <?php
    $customerName = '';
    if (!empty($invoice->thirdparty)) {
        $customerName = $invoice->thirdparty->name;
        if (!empty($invoice->thirdparty->address)) { $customerName .= "\n" . $invoice->thirdparty->address; }
        if (!empty($invoice->thirdparty->zip) || !empty($invoice->thirdparty->town)) { $customerName .= "\n" . trim(($invoice->thirdparty->zip ?? '') . ' ' . ($invoice->thirdparty->town ?? '')); }
    }
    echo furs_h($customerName ?: 'Gotovinski kupec');
  ?></strong></p>

  <table class="furs-lines">
    <thead><tr><th>Opis</th><th>Kol.</th><th>Cena</th><th>DDV</th><th>Skupaj</th></tr></thead>
    <tbody>
    <?php foreach ($invoice->lines as $line) : ?>
      <?php
        $label = $line->label ?: ($line->product_label ?: $line->desc);
        $vatRate = isset($line->tva_tx) ? (float) $line->tva_tx : 0;
        $lineTotal = isset($line->total_ttc) ? $line->total_ttc : ($line->total_ht + $line->total_tva);
      ?>
      <tr>
        <td><?php echo furs_h($label); ?></td>
        <td><?php echo furs_h($line->qty); ?></td>
        <td><?php echo furs_h(number_format((float) $line->subprice, 2, ',', '.')); ?> €</td>
        <td><?php echo furs_h(number_format($vatRate, 2, ',', '.')); ?> %</td>
        <td><?php echo furs_h(number_format((float) $lineTotal, 2, ',', '.')); ?> €</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <table class="furs-totals">
    <tr><td>Skupaj brez DDV</td><td><?php echo furs_h(number_format((float) $invoice->total_ht, 2, ',', '.')); ?> €</td></tr>
    <tr><td>DDV</td><td><?php echo furs_h(number_format((float) $invoice->total_tva, 2, ',', '.')); ?> €</td></tr>
    <tr class="total"><td>Skupaj za plačilo</td><td><?php echo furs_h(number_format((float) $invoice->total_ttc, 2, ',', '.')); ?> €</td></tr>
  </table>

  <div class="furs-confirm">
    <h2>Davčno potrjevanje pri FURS</h2>
    <p>Ta račun je bil potrjen pri Finančni upravi Republike Slovenije (<?php echo furs_h($environment); ?>).</p>
    <p class="furs-code"><strong>EOR</strong> <code><?php echo furs_h($eorDisplay); ?></code></p>
    <p class="furs-code"><strong>ZOI</strong> <code><?php echo furs_h($zoi); ?></code></p>
    <p class="furs-code"><strong>Operater</strong> <code><?php echo furs_h($fursLog->operator_tax_number); ?></code></p>
    <div class="furs-barcodes" aria-label="<?php echo $isQr ? 'QR koda ZOI' : 'Črtne kode ZOI'; ?>">
      <?php foreach ($barcode['svg'] as $svg) : ?>
        <div class="bc <?php echo $isQr ? 'bc--qr' : 'bc--1d'; ?>"><?php echo $svg; // SVG generated locally from our numeric record ?></div>
      <?php endforeach; ?>
    </div>
  </div>

  <p class="furs-foot"><?php echo furs_h($environment); ?> · izpis je ustvarjen iz računa <?php echo furs_h($invoice->ref); ?> in zapisa FURS. <?php echo $isQr ? 'QR koda predstavlja' : 'Črtne kode predstavljajo'; ?> 60-mestni zapis ZOI po tehnični specifikaciji FURS v3.3.</p>
</article>
</body>
</html>
<?php
$db->close();
