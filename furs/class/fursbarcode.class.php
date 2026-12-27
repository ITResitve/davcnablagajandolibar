<?php
/**
 * FURS ZOI print barcode helper.
 *
 * The barcode is NOT the EOR. Per the FURS technical specification (chapter 11)
 * it encodes a 60-digit record derived from the ZOI, the issuer's tax number,
 * the issue date and a checksum. Code 128 is printed below the textual ZOI.
 */
class FursBarcode
{
    /**
     * Convert a 32 character hex ZOI to a zero padded 39 digit decimal string.
     *
     * @param string $zoi
     * @return string
     */
    public static function zoiToDecimal($zoi)
    {
        $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', (string) $zoi));
        if (strlen($hex) !== 32) {
            throw new InvalidArgumentException('ZOI mora imeti 32 šestnajstiških znakov.');
        }
        $decimal = '0';
        for ($i = 0; $i < strlen($hex); $i++) {
            $carry = hexdec($hex[$i]);
            $out = '';
            for ($j = strlen($decimal) - 1; $j >= 0; $j--) {
                $value = (int) $decimal[$j] * 16 + $carry;
                $out = (string) ($value % 10) . $out;
                $carry = intdiv($value, 10);
            }
            while ($carry > 0) {
                $out = (string) ($carry % 10) . $out;
                $carry = intdiv($carry, 10);
            }
            $decimal = ltrim($out, '0');
            if ($decimal === '') {
                $decimal = '0';
            }
        }
        return str_pad($decimal, 39, '0', STR_PAD_LEFT);
    }

    /**
     * Build the 60 digit FURS data record.
     *
     * @param string $zoi
     * @param string $taxNumber Eight digits, without SI.
     * @param string $issueDateTime Local issue date/time (Y-m-d H:i:s).
     * @return string
     */
    public static function dataRecord($zoi, $taxNumber, $issueDateTime)
    {
        $decimal = self::zoiToDecimal($zoi);
        $tax = preg_replace('/\D+/', '', (string) $taxNumber);
        if (strlen($tax) !== 8) {
            throw new InvalidArgumentException('Davčna številka za črtno kodo mora imeti 8 števk.');
        }
        $ts = strtotime((string) $issueDateTime);
        if (!$ts) {
            throw new InvalidArgumentException('Datum izdaje za črtno kodo ni veljaven.');
        }
        $dateTime = date('ymdHis', $ts);
        $record = $decimal . $tax . $dateTime;
        if (strlen($record) !== 59) {
            throw new InvalidArgumentException('Podatkovni zapis za črtno kodo ni dolg 59 števk.');
        }
        $sum = 0;
        for ($i = 0; $i < 59; $i++) {
            $sum += (int) $record[$i];
        }
        return $record . (string) ($sum % 10);
    }

    /**
     * Split the 60-digit record into three Code 128 blocks (3 x 20 data places).
     * Prefix "4" + sequence is required for the 3-code variant.
     *
     * @param string $record
     * @return string[]
     */
    public static function splitForPrint($record)
    {
        if (strlen($record) !== 60) {
            throw new InvalidArgumentException('Zapis črtne kode mora imeti 60 števk.');
        }
        $out = array();
        $chunks = str_split($record, 20);
        foreach ($chunks as $i => $chunk) {
            $out[] = '4' . (string) ($i + 1) . $chunk;
        }
        return $out;
    }

    /**
     * Return inline SVG code images for the given ZOI.
     *
     * Allowed print types per FURS v3.3 chapter 11:
     *  - QR: one 25 x 25 module QR code, error correction M, same 60 digit record;
     *  - CODE128: three Code 128-C codes (3 x 20 data positions).
     *
     * The QR variant intentionally has no logo. Its quiet zone and physical
     * size are enforced by the receipt CSS (25 mm code, 4 mm padding).
     *
     * @param string $zoi
     * @param string $taxNumber
     * @param string $issueDateTime
     * @param string $type 'QR' or 'CODE128'
     * @return array{record:string,kind:string,blocks:string[],svg:string[]}
     */
    public static function render($zoi, $taxNumber, $issueDateTime, $type = 'QR')
    {
        $record = self::dataRecord($zoi, $taxNumber, $issueDateTime);
        $type = strtoupper(trim((string) $type));

        if (in_array($type, array('QR', 'QRCODE', 'QR_CODE'), true)) {
            require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
            $barcode = new TCPDF2DBarcode($record, 'QRCODE,M');
            $array = $barcode->getBarcodeArray();
            if (empty($array['num_rows']) || empty($array['num_cols'])
                || (int) $array['num_rows'] !== 25 || (int) $array['num_cols'] !== 25) {
                throw new RuntimeException('FURS QR koda ni 25 x 25 modulov z ravnijo odprave napak M.');
            }
            if (($array['code'] ?? '') !== $record) {
                throw new RuntimeException('QR koda ne vsebuje celotnega 60-mestnega zapisa ZOI.');
            }
            $code = $barcode->getBarcodeSVGcode(1, 1, '#000000');
            $code = self::cleanSvg($code);
            // TCPDF emits width="25" height="25" without a viewBox. Add one so
            // the receipt CSS can scale the 25 modules to 25 mm printable size.
            $code = preg_replace(
                '/<svg\s+/',
                '<svg viewBox="0 0 25 25" preserveAspectRatio="xMidYMid meet" ',
                $code,
                1
            );
            return array('record' => $record, 'kind' => 'QR', 'blocks' => array($record), 'svg' => array($code));
        }

        if ($type !== 'CODE128' && $type !== 'C128' && $type !== '1D') {
            throw new InvalidArgumentException('Neznana vrsta kode za ZOI: ' . $type);
        }
        require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_1d.php';
        $blocks = self::splitForPrint($record);
        $svg = array();
        foreach ($blocks as $block) {
            $barcode = new TCPDFBarcode($block, 'C128C');
            $svg[] = self::cleanSvg($barcode->getBarcodeSVGcode(1.25, 34, '#000000'));
        }
        return array('record' => $record, 'kind' => 'CODE128', 'blocks' => $blocks, 'svg' => $svg);
    }

    /**
     * Backwards compatible alias. Code 128 remains available for configs that
     * explicitly select it; new installations default to QR in the receipt.
     *
     * @param string $zoi
     * @param string $taxNumber
     * @param string $issueDateTime
     * @param string $type
     * @return array{record:string,kind:string,blocks:string[],svg:string[]}
     */
    public static function svg($zoi, $taxNumber, $issueDateTime, $type = 'CODE128')
    {
        return self::render($zoi, $taxNumber, $issueDateTime, $type);
    }

    private static function cleanSvg($code)
    {
        $code = preg_replace('/^<\?xml[^>]*\?>\s*/', '', (string) $code);
        return preg_replace('/^<!DOCTYPE[^>]*>\s*/', '', (string) $code);
    }
}
