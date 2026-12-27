<?php
/**
 * Append a FURS verification page to an already generated Dolibarr invoice PDF.
 *
 * The standard invoice pages are imported unchanged with TCPDI/TCPDF. A final
 * A4 page with EOR, ZOI, operator and the configured ZOI code is appended to
 * the same PDF file.
 */
class FursPdf
{
    /**
     * @param string $file Existing invoice PDF path
     * @param Facture $invoice
     * @param stdClass $log Successful llx_furs_log row
     * @param Conf $conf
     * @return void
     */
    public static function append($file, $invoice, $log, $conf)
    {
        if (!is_file($file)) {
            throw new RuntimeException('PDF računa ne obstaja.');
        }
        $zoi = trim((string) $log->zoi);
        if ($zoi === '') {
            throw new RuntimeException('V dnevniku ni ZOI.');
        }
        $eor = trim((string) $log->eor);
        $eorFormatted = strtoupper($eor);
        if (preg_match('/^([a-f0-9]{8})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{12})$/i', $eor)) {
            $eorFormatted = strtoupper(preg_replace('/^([a-f0-9]{8})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{4})([a-f0-9]{12})$/i', '$1-$2-$3-$4-$5', $eor));
        }
        $taxNumber = trim((string) $log->tax_number);
        $issueDateTime = (string) ($log->issue_datetime ?: $log->date_creation);
        $codeType = strtoupper(trim((string) ($conf->global->FURS_CODE_TYPE ?? 'QR')));
        if (!in_array($codeType, array('QR', 'CODE128'), true)) {
            $codeType = 'QR';
        }

        require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_1d.php';
        require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
        require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
        require_once __DIR__ . '/fursbarcode.class.php';

        $pdf = pdf_getInstance('A4');
        if (!is_object($pdf)) {
            throw new RuntimeException('PDF knjižnice ni mogoče naložiti.');
        }
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);

        $pageCount = $pdf->setSourceFile($file);
        for ($i = 1; $i <= $pageCount; $i++) {
            $template = $pdf->importPage($i);
            if ($template === false) {
                throw new RuntimeException('Strani PDF računa ni mogoče uvoziti.');
            }
            $size = $pdf->getTemplatesize($template);
            $pdf->AddPage((!empty($size['h']) && $size['h'] > $size['w']) ? 'P' : 'L');
            $pdf->useTemplate($template);
        }

        $pdf->AddPage('P', 'A4');
        $pdf->SetMargins(20, 20, 20);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(30, 40, 55);
        $pdf->SetLineWidth(0.3);
        $pdf->SetFont('dejavusans', 'B', 14);
        $pdf->SetXY(20, 20);
        $pdf->Cell(0, 8, 'DAVČNO POTRJEVANJE RAČUNA – FURS', 0, 1, 'L');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->Cell(0, 5, 'Priloga k računu ' . (string) $invoice->ref, 0, 1, 'L');
        $pdf->Ln(3);
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->MultiCell(170, 5, 'Ta priloga je del PDF računa ' . (string) $invoice->ref . '. Račun je bil davčno potrjen pri Finančni upravi Republike Slovenije.', 0, 'L');
        $pdf->Ln(2);

        $lines = array(
            'EOR' => $eorFormatted,
            'ZOI' => strtolower($zoi),
            'Operater' => ($taxNumber !== '' ? $taxNumber : 'tuja oseba brez slovenske davčne številke'),
            'FURS številka' => (string) $log->business_premise_id . '-' . (string) $log->electronic_device_id . '-' . (string) $log->invoice_number,
            'Datum in čas izdaje' => date('d.m.Y H:i:s', strtotime($issueDateTime)),
            'Okolje' => (getDolGlobalString('FURS_ENVIRONMENT', 'test') === 'prod') ? 'Produkcija' : 'Testno okolje VDZ',
        );
        foreach ($lines as $label => $value) {
            $pdf->SetFont('dejavusans', 'B', 9);
            $pdf->Cell(42, 6, $label . ':', 0, 0, 'L');
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->Cell(0, 6, $value, 0, 1, 'L');
        }

        $y = $pdf->GetY() + 8;
        $record = FursBarcode::dataRecord($zoi, $taxNumber, $issueDateTime);
        if ($codeType === 'QR') {
            $barcode = new TCPDF2DBarcode($record, 'QRCODE,M');
            $array = $barcode->getBarcodeArray();
            if (empty($array['num_rows']) || (int) $array['num_rows'] !== 25 || (int) $array['num_cols'] !== 25) {
                throw new RuntimeException('QR koda za PDF ni 25 x 25 modulov.');
            }
            $size = 25.0; // 25 modules at 1 mm; quiet zone is the white page around it.
            $x = (210.0 - $size) / 2.0;
            $pdf->SetFillColor(0, 0, 0);
            for ($row = 0; $row < 25; $row++) {
                for ($col = 0; $col < 25; $col++) {
                    if (!empty($array['bcode'][$row][$col])) {
                        $pdf->Rect($x + $col, $y + $row, 1.0, 1.0, 'F');
                    }
                }
            }
            $y += $size + 4;
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->SetXY(20, $y);
            $pdf->Cell(0, 4, 'QR koda ZOI – 25 × 25 modulov, raven odprave napak M, prazna obroba najmanj 4 mm.', 0, 1, 'C');
        } else {
            $blocks = FursBarcode::splitForPrint($record);
            $width = 80.0;
            $height = 10.0;
            $x = (210.0 - $width) / 2.0;
            $pdf->SetFillColor(0, 0, 0);
            foreach ($blocks as $index => $block) {
                $barcode = new TCPDFBarcode($block, 'C128C');
                $array = $barcode->getBarcodeArray();
                if (empty($array['maxw'])) {
                    throw new RuntimeException('Code 128 za PDF ni mogoče izračunati.');
                }
                $moduleWidth = $width / (float) $array['maxw'];
                $cx = $x;
                $by = $y + $index * ($height + 2.0);
                foreach ($array['bcode'] as $bar) {
                    if (!empty($bar['t'])) {
                        $pdf->Rect($cx, $by, ((float) $bar['w']) * $moduleWidth, $height, 'F');
                    }
                    $cx += ((float) $bar['w']) * $moduleWidth;
                }
            }
            $y += 3 * ($height + 2.0) + 2;
            $pdf->SetFont('dejavusans', '', 7);
            $pdf->SetXY(20, $y);
            $pdf->Cell(0, 4, 'Tri kode Code 128 (3 × 20 podatkovnih mest), prazna obroba najmanj 6 mm.', 0, 1, 'C');
        }

        $pdf->SetFont('dejavusans', '', 7.5);
        $pdf->SetXY(20, max($y + 10, 270));
        $pdf->MultiCell(170, 4, 'Priloga je ustvarjena iz zapisa FURS modula. Za veljavnost mora biti PDF računa celovit, vključno z vsemi prvotnimi stranmi tega dokumenta.', 0, 'L');

        $tmp = $file . '.furs.tmp';
        $pdf->Output($tmp, 'F');
        $pdf->Close();
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Posodobljenega PDF ni bilo mogoče shraniti.');
        }
        @chmod($file, 0664);
    }
}
