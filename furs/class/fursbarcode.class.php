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
     * Return inline SVG barcode images for the given ZOI.
     *
     * @param string $zoi
     * @param string $taxNumber
     * @param string $issueDateTime
     * @return array{record:string,blocks:string[],svg:string[]}
     */
    public static function svg($zoi, $taxNumber, $issueDateTime)
    {
        require_once DOL_DOCUMENT_ROOT . '/includes/tecnickcom/tcpdf/tcpdf_barcodes_1d.php';
        $record = self::dataRecord($zoi, $taxNumber, $issueDateTime);
        $blocks = self::splitForPrint($record);
        $svg = array();
        foreach ($blocks as $block) {
            $barcode = new TCPDFBarcode($block, 'C128C');
            $code = $barcode->getBarcodeSVGcode(1.25, 34, '#000000');
            $code = preg_replace('/^<\?xml[^>]*\?>\s*/', '', $code);
            $code = preg_replace('/^<!DOCTYPE[^>]*>\s*/', '', $code);
            $svg[] = $code;
        }
        return array('record' => $record, 'blocks' => $blocks, 'svg' => $svg);
    }
}
