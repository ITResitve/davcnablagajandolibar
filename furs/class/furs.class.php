<?php
/**
 * FURS API client for Dolibarr.
 *
 * Implements the JSON/JWS protocol from the FURS Technical specifications
 * v3.3 (chapters 3, 7, 8 and 11) using the dedicated test/production
 * certificate. No SOAP/XML or mock values are used.
 */

class FursAPI
{
    /** @var DoliDB */
    public $db;
    /** @var Conf */
    public $conf;
    /** @var User|null */
    public $user;
    /** @var string */
    public $error = '';
    /** @var string[] */
    public $errors = array();
    /** @var string */
    public $lastEor = '';
    /** @var string */
    public $lastZoi = '';
    /** @var string */
    public $lastMessageId = '';
    /** @var string */
    public $lastIssueDateTime = '';
    /** @var string */
    public $lastRequest = '';
    /** @var string */
    public $lastResponse = '';
    /** @var bool True when the last failure may succeed on retry (network/server) */
    public $lastRetryable = false;

    private $notBeforeIssue = 0;

    public function __construct($db, $conf, $user = null)
    {
        $this->db = $db;
        $this->conf = $conf;
        $this->user = $user;
    }

    /**
     * Validate and fiscally verify one positive customer invoice.
     *
     * @param Facture $object Invoice
     * @return int 1 if verified, -1 on error
     */
    public function validateInvoice($object)
    {
        $this->error = '';
        $this->errors = array();
        $this->lastEor = '';
        $this->lastZoi = '';
        $this->lastMessageId = '';
        $this->lastRequest = '';
        $this->lastResponse = '';
        $this->lastRetryable = false;

        $issueTimestamp = dol_now();
        $zoi = '';
        $messageId = $this->uuidv4();
        $this->lastMessageId = $messageId;
        $issueDateTime = date('Y-m-d\TH:i:s', $issueTimestamp);
        $this->lastIssueDateTime = $issueDateTime;

        try {
            if (!is_object($object) || empty($object->id)) {
                throw new Exception('Ni veljavnega računa za davčno potrjevanje.');
            }

            // Dolibarr credit notes have negative amounts and reference the
            // original invoice. FURS calls this a storno/dobropis and requires
            // the original FURS identifiers and issue date in ReferenceInvoice.
            $isCreditNote = ((int) $object->type === 2);

            $settings = $this->getSettings();
            $certificate = $this->loadCertificate($settings['cert_path'], $settings['cert_password']);
            $taxNumber = $this->getTaxNumberFromCertificate($certificate['parsed']);
            $this->assertCompanyTaxNumber($taxNumber);

            $premiseId = trim((string) ($this->conf->global->FURS_BUSINESS_PREMISE_ID ?? ''));
            $deviceId = trim((string) ($this->conf->global->FURS_ELECTRONIC_DEVICE_ID ?? ''));
            $numberingStructure = strtoupper(trim((string) ($this->conf->global->FURS_NUMBERING_STRUCTURE ?? 'B')));

            if ($premiseId === '' || !preg_match('/^[0-9A-Za-z]{1,20}$/', $premiseId)) {
                throw new Exception('Oznaka poslovnega prostora (FURS_BUSINESS_PREMISE_ID) ni pravilno nastavljena.');
            }
            if ($deviceId === '' || !preg_match('/^[0-9A-Za-z]{1,20}$/', $deviceId)) {
                throw new Exception('Oznaka elektronske naprave (FURS_ELECTRONIC_DEVICE_ID) ni pravilno nastavljena.');
            }
            if (!in_array($numberingStructure, array('B', 'C'), true)) {
                throw new Exception('NumberingStructure mora biti B ali C.');
            }

            // FURS: OperatorTaxNumber is the tax number of the natural person
            // (operator) issuing the invoice on the electronic device. It is
            // per Dolibarr user, not a company-wide setting. A foreign operator
            // (no Slovenian tax number) omits the field and sends ForeignOperator=true.
            $operatorUserId = (int) ($this->user->id ?? 0);
            $operator = $this->getOperatorForUser($operatorUserId);
            if ($operator === null) {
                $login = !empty($this->user->login) ? ' (' . $this->user->login . ')' : '';
                throw new Exception('Uporabnik' . $login . ' nima vpisane davčne številke operaterja. Nastavite jo v FURS operaterjih.');
            }
            $operatorTaxNumber = trim((string) ($operator['tax_number'] ?? ''));
            $foreignOperator = !empty($operator['foreign_operator']);
            if ($foreignOperator) {
                $operatorTaxNumber = '';
            } elseif (!preg_match('/^\d{8}$/', $operatorTaxNumber)) {
                throw new Exception('Davčna številka operaterja mora imeti 8 števk.');
            }

            $numberingMode = strtolower(trim((string) ($this->conf->global->FURS_NUMBERING_MODE ?? 'rowid')));
            if (!in_array($numberingMode, array('rowid', 'yearly', 'continuous'), true)) {
                $numberingMode = 'rowid';
            }
            $numberingStart = max(1, (int) ($this->conf->global->FURS_NUMBERING_START ?? 1));
            if ($numberingMode === 'rowid') {
                $invoiceNumber = (string) ((int) $object->id);
            } else {
                $invoiceNumber = $this->allocateInvoiceNumber($object, $premiseId, $deviceId, $issueTimestamp, $numberingMode, $numberingStart);
            }
            if ($invoiceNumber === '0') {
                throw new Exception('Manjka številka računa za FURS.');
            }

            $vatGroups = $this->getVatGroups($object);
            $totalTtc = round((float) $object->total_ttc, 2);
            $invoiceAmount = $totalTtc;
            $paymentAmount = $totalTtc;
            if ($isCreditNote) {
                $invoiceAmount = -abs($invoiceAmount);
                $paymentAmount = -abs($paymentAmount);
                foreach ($vatGroups as $key => $vatGroup) {
                    $vatGroups[$key]['TaxableAmount'] = -abs($vatGroup['TaxableAmount']);
                    $vatGroups[$key]['TaxAmount'] = -abs($vatGroup['TaxAmount']);
                }
            }

            $zoiDateTime = date('d.m.Y H:i:s', $issueTimestamp);
            $zoiBase = $taxNumber . $zoiDateTime . $invoiceNumber . $premiseId . $deviceId . number_format($invoiceAmount, 2, '.', '');
            if (!openssl_sign($zoiBase, $zoiSignature, $certificate['certs']['pkey'], OPENSSL_ALGO_SHA256)) {
                throw new Exception('ZOI ni bilo mogoče podpisati s certifikatom.');
            }
            $zoi = md5($zoiSignature);
            $this->lastZoi = $zoi;

            $invoice = array(
                'TaxNumber'          => (int) $taxNumber,
                'IssueDateTime'      => $issueDateTime,
                'NumberingStructure' => $numberingStructure,
                'InvoiceIdentifier'  => array(
                    'BusinessPremiseID'   => $premiseId,
                    'ElectronicDeviceID'  => $deviceId,
                    'InvoiceNumber'       => $invoiceNumber,
                ),
                'InvoiceAmount'      => $invoiceAmount,
                'PaymentAmount'      => $paymentAmount,
                'TaxesPerSeller'     => array(
                    array('VAT' => $vatGroups),
                ),
                'ProtectedID'        => $zoi,
            );
            if ($foreignOperator) {
                $invoice['ForeignOperator'] = true;
            } else {
                $invoice['OperatorTaxNumber'] = (int) $operatorTaxNumber;
            }
            if ($isCreditNote) {
                $referenceInvoice = $this->getReferenceInvoice($object);
                $invoice['ReferenceInvoice'] = array(array(
                    'ReferenceInvoiceIdentifier' => array(
                        'BusinessPremiseID' => (string) $referenceInvoice->business_premise_id,
                        'ElectronicDeviceID' => (string) $referenceInvoice->electronic_device_id,
                        'InvoiceNumber' => (string) $referenceInvoice->invoice_number,
                    ),
                    'ReferenceInvoiceIssueDateTime' => date('Y-m-d\TH:i:s', strtotime((string) $referenceInvoice->issue_datetime)),
                ));
            }

            $payload = array(
                'InvoiceRequest' => array(
                    'Header'  => array('MessageID' => $messageId, 'DateTime' => $issueDateTime),
                    'Invoice' => $invoice,
                ),
            );
            $jwsHeader = $this->buildJwsHeader($certificate['parsed']);
            $jws = $this->signJws($jwsHeader, $payload, $certificate['certs']['pkey']);

            $body = json_encode(array('token' => $jws), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->lastRequest = json_encode(array('payload' => $payload, 'token' => $jws), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $response = $this->httpPost($settings['invoice_url'], $body, $settings['cert_path'], $settings['cert_password'], $settings['ca_file']);
            $this->lastResponse = $response;

            $responsePayload = $this->verifyAndDecodeResponse($response);
            if (!isset($responsePayload['InvoiceResponse']) || !is_array($responsePayload['InvoiceResponse'])) {
                throw new Exception('FURS odgovor ne vsebuje InvoiceResponse.');
            }
            if (!empty($responsePayload['InvoiceResponse']['Error'])) {
                $err = $responsePayload['InvoiceResponse']['Error'];
                throw new Exception('FURS napaka ' . ($err['ErrorCode'] ?? '') . ': ' . ($err['ErrorMessage'] ?? 'Neznana napaka'));
            }
            $eor = (string) ($responsePayload['InvoiceResponse']['UniqueInvoiceID'] ?? '');
            if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $eor)) {
                throw new Exception('FURS odgovor ne vsebuje veljavnega EOR.');
            }

            $this->lastEor = $eor;
            $logged = $this->saveLog($object, $issueTimestamp, $zoi, $eor, 1, $messageId, $taxNumber, $premiseId, $deviceId, $invoiceNumber, $operatorTaxNumber, $vatGroups, '');
            if (!$logged) {
                throw new Exception('FURS je potrdil račun, vendar zapisa v dnevnik ni bilo mogoče shraniti.');
            }
            return 1;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->errors[] = $this->error;
            // Best effort audit trail. Never turn an error into a successful EOR.
            if (!empty($object) && is_object($object) && !empty($object->id)) {
                $this->saveLog(
                    $object,
                    $issueTimestamp,
                    $zoi,
                    '',
                    -1,
                    $messageId,
                    isset($taxNumber) ? $taxNumber : (isset($settings['tax_number']) ? $settings['tax_number'] : ''),
                    isset($premiseId) ? $premiseId : '',
                    isset($deviceId) ? $deviceId : '',
                    isset($invoiceNumber) ? $invoiceNumber : (string) ((int) $object->id),
                    isset($operatorTaxNumber) ? $operatorTaxNumber : '',
                    isset($vatGroups) ? $vatGroups : array(),
                    $this->error
                );
            }
            return -1;
        }
    }

    /**
     * Register or update a business premise (BusinessPremiseRequest) at FURS.
     *
     * The premise must exist and be open at FURS before invoices carrying its
     * BusinessPremiseID are sent. The request uses the same JSON/JWS transport
     * and certificate as invoice validation.
     *
     * @param array $businessPremise BusinessPremise without TaxNumber (it is read from the certificate)
     * @return int 1 on success, -1 on error
     */
    public function registerPremise($businessPremise)
    {
        $this->error = '';
        $this->errors = array();
        $this->lastRequest = '';
        $this->lastResponse = '';
        try {
            if (!is_array($businessPremise) || empty($businessPremise['BusinessPremiseID'])) {
                throw new Exception('Ni oznake poslovnega prostora.');
            }
            $settings = $this->getSettings();
            $certificate = $this->loadCertificate($settings['cert_path'], $settings['cert_password']);
            $taxNumber = $this->getTaxNumberFromCertificate($certificate['parsed']);
            $this->assertCompanyTaxNumber($taxNumber);

            $premise = array('TaxNumber' => (int) $taxNumber);
            foreach (array('BusinessPremiseID', 'BPIdentifier', 'ValidityDate', 'SoftwareSupplier', 'SpecialNotes', 'ClosingTag') as $key) {
                if (array_key_exists($key, $businessPremise) && $businessPremise[$key] !== '' && $businessPremise[$key] !== null) {
                    $premise[$key] = $businessPremise[$key];
                }
            }
            if (empty($premise['BusinessPremiseID']) || empty($premise['BPIdentifier']) || empty($premise['ValidityDate']) || empty($premise['SoftwareSupplier'])) {
                throw new Exception('Prijava poslovnega prostora ni popolna (oznaka, tip, veljavnost in ponudnik programske opreme).');
            }

            $issueDateTime = date('Y-m-d\TH:i:s', dol_now());
            $payload = array(
                'BusinessPremiseRequest' => array(
                    'Header' => array('MessageID' => $this->uuidv4(), 'DateTime' => $issueDateTime),
                    'BusinessPremise' => $premise,
                ),
            );
            $jws = $this->signJws($this->buildJwsHeader($certificate['parsed']), $payload, $certificate['certs']['pkey']);
            $this->lastRequest = json_encode(array('payload' => $payload, 'token' => $jws), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $body = json_encode(array('token' => $jws), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $response = $this->httpPost($settings['register_url'], $body, $settings['cert_path'], $settings['cert_password'], $settings['ca_file']);
            $this->lastResponse = $response;
            $responsePayload = $this->verifyAndDecodeResponse($response);
            if (!isset($responsePayload['BusinessPremiseResponse'])) {
                throw new Exception('FURS odgovor ne vsebuje BusinessPremiseResponse.');
            }
            if (!empty($responsePayload['BusinessPremiseResponse']['Error'])) {
                $err = $responsePayload['BusinessPremiseResponse']['Error'];
                throw new Exception('FURS napaka ' . ($err['ErrorCode'] ?? '') . ': ' . ($err['ErrorMessage'] ?? 'Neznana napaka'));
            }
            return 1;
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->errors[] = $this->error;
            return -1;
        }
    }

    /**
     * Persist a failed invoice validation for a later background retry.
     *
     * The retry queue uses MyISAM so the row survives the rollback of the
     * surrounding Dolibarr invoice-validation transaction. Only transient
     * network/server failures are queued; business/data errors are not retried.
     *
     * @param Facture $object
     * @return bool
     */
    public function queueRetry($object)
    {
        if (!$this->lastRetryable || empty($object) || empty($object->id)) {
            return false;
        }
        $minutes = max(1, (int) ($this->conf->global->FURS_RETRY_MINUTES ?? 5));
        $now = dol_now();
        $next = $now + $minutes * 60;
        $table = MAIN_DB_PREFIX . 'furs_retry';
        $fk = (int) $object->id;
        $userId = (int) ($this->user->id ?? 0);
        $error = $this->db->escape(substr((string) $this->error, 0, 1000));
        $sel = $this->db->query("SELECT rowid FROM " . $table . " WHERE fk_facture = " . $fk . " AND status = 0 LIMIT 1");
        if (!$sel) {
            return false;
        }
        $row = $this->db->fetch_object($sel);
        if ($row) {
            $sql = "UPDATE " . $table . " SET attempts = attempts + 1, fk_user = " . $userId
                . ", next_attempt = '" . $this->db->escape($this->db->idate($next)) . "'"
                . ", date_last_attempt = '" . $this->db->escape($this->db->idate($now)) . "'"
                . ", last_error = '" . $error . "' WHERE rowid = " . ((int) $row->rowid);
        } else {
            $sql = "INSERT INTO " . $table . " (fk_facture, fk_user, attempts, status, next_attempt, date_creation, date_last_attempt, last_error) VALUES ("
                . $fk . ", " . $userId . ", 1, 0, '" . $this->db->escape($this->db->idate($next)) . "', '"
                . $this->db->escape($this->db->idate($now)) . "', '" . $this->db->escape($this->db->idate($now)) . "', '" . $error . "')";
        }
        return (bool) $this->db->query($sql);
    }

    /**
     * Allocate the numeric FURS InvoiceNumber according to the configured rule.
     *
     * The number is independent of the human-readable Dolibarr invoice reference.
     * The counter is keyed by BusinessPremiseID + ElectronicDeviceID and either
     * by calendar year (yearly) or by ALL (continuous). The current transaction
     * of invoice validation rolls the counter back when FURS rejects the invoice.
     *
     * @param Facture $object
     * @param string $premiseId
     * @param string $deviceId
     * @param int $issueTimestamp
     * @param string $mode
     * @param int $startNumber
     * @return string
     */
    private function allocateInvoiceNumber($object, $premiseId, $deviceId, $issueTimestamp, $mode, $startNumber)
    {
        $table = MAIN_DB_PREFIX . 'furs_number';
        $period = ($mode === 'yearly') ? date('Y', $issueTimestamp) : 'ALL';
        $pid = $this->db->escape($premiseId);
        $did = $this->db->escape($deviceId);
        $sql = "SELECT rowid, next_number FROM " . $table . " WHERE premise_id = '" . $pid . "' AND device_id = '" . $did . "' AND period = '" . $this->db->escape($period) . "' LIMIT 1";
        $resql = $this->db->query($sql);
        if (!$resql) {
            throw new Exception('Tabele za številčenje ni mogoče prebrati. Znova vklopite modul, da se ustvari.');
        }
        $row = $this->db->fetch_object($resql);
        $now = $this->db->escape($this->db->idate(dol_now()));
        if ($row) {
            $number = max($startNumber, (int) $row->next_number);
            $sql = "UPDATE " . $table . " SET next_number = " . ($number + 1) . ", date_modification = '" . $now . "' WHERE rowid = " . ((int) $row->rowid);
            if (!$this->db->query($sql)) {
                throw new Exception('Naslednje številke računa ni bilo mogoče shraniti.');
            }
            return (string) $number;
        }

        // First use for this premise/device/period. Continue after the highest
        // already reported numeric invoice number to avoid duplicates.
        $max = 0;
        $sqlMax = "SELECT MAX(CAST(invoice_number AS UNSIGNED)) AS maxnum FROM " . MAIN_DB_PREFIX . "furs_log"
            . " WHERE business_premise_id = '" . $pid . "' AND electronic_device_id = '" . $did . "'"
            . " AND invoice_number REGEXP '^[0-9]+$'";
        if ($mode === 'yearly') {
            $sqlMax .= " AND YEAR(issue_datetime) = " . ((int) date('Y', $issueTimestamp));
        }
        $resMax = $this->db->query($sqlMax);
        if ($resMax) {
            $maxRow = $this->db->fetch_object($resMax);
            $max = (int) ($maxRow->maxnum ?? 0);
        }
        $number = max($startNumber, $max + 1);
        $sql = "INSERT INTO " . $table . " (premise_id, device_id, period, next_number, date_modification) VALUES ('"
            . $pid . "', '" . $did . "', '" . $this->db->escape($period) . "', " . ($number + 1) . ", '" . $now . "')";
        if (!$this->db->query($sql)) {
            throw new Exception('Številke računa ni bilo mogoče shraniti.');
        }
        return (string) $number;
    }

    /**
     * @param Facture $object
     * @return array<int,array{TaxRate:float,TaxableAmount:float,TaxAmount:float}>
     */
    private function getVatGroups($object)
    {
        if (empty($object->lines) || !is_array($object->lines)) {
            throw new Exception('Račun nima vrstic za obračun DDV.');
        }
        $groups = array();
        $sumHt = 0.0;
        $sumTva = 0.0;
        foreach ($object->lines as $line) {
            $rate = round((float) $line->tva_tx, 2);
            $base = round((float) $line->total_ht, 2);
            $tax = round((float) $line->total_tva, 2);
            $key = number_format($rate, 2, '.', '');
            if (!isset($groups[$key])) {
                $groups[$key] = array('rate' => $rate, 'base' => 0.0, 'tax' => 0.0);
            }
            $groups[$key]['base'] += $base;
            $groups[$key]['tax'] += $tax;
            $sumHt += $base;
            $sumTva += $tax;
        }
        if (abs($sumHt - (float) $object->total_ht) > 0.05 || abs($sumTva - (float) $object->total_tva) > 0.05) {
            throw new Exception('Seštevki DDV po vrsticah se ne ujemajo s skupnim zneskom računa.');
        }
        ksort($groups, SORT_NUMERIC);
        $out = array();
        foreach ($groups as $g) {
            $out[] = array(
                'TaxRate'       => round($g['rate'], 2),
                'TaxableAmount' => round($g['base'], 2),
                'TaxAmount'     => round($g['tax'], 2),
            );
        }
        if (empty($out)) {
            throw new Exception('Ni davčnih skupin za FURS.');
        }
        return $out;
    }

    private function getSettings()
    {
        $environment = trim((string) ($this->conf->global->FURS_ENVIRONMENT ?? 'test'));
        if ($environment === 'prod' || $environment === 'production') {
            $base = 'https://blagajne.fu.gov.si:9003/v1/cash_registers';
        } else {
            $base = 'https://blagajne-test.fu.gov.si:9002/v1/cash_registers';
        }
        $ca = dirname(__DIR__) . '/certs/furs-ca.pem';
        if (!is_file($ca)) {
            throw new Exception('Manjka CA certifikat FURS v modulu (certs/furs-ca.pem).');
        }
        $password = (string) ($this->conf->global->FURS_P12_PASSWORD ?? '');
        $certPath = DOL_DATA_ROOT . '/furs/furs_cert.p12';
        if (!is_file($certPath)) {
            throw new Exception('FURS certifikat ne obstaja na poti ' . $certPath . '. Naložite ga v nastavitvah modula.');
        }
        if ($password === '') {
            throw new Exception('Geslo za .p12 certifikat ni nastavljeno.');
        }
        return array(
            'environment' => $environment,
            'invoice_url' => $base . '/invoices',
            'register_url' => $base . '/invoices/register',
            'cert_path' => $certPath,
            'cert_password' => $password,
            'ca_file' => $ca,
        );
    }

    private function loadCertificate($path, $password)
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new Exception('Certifikata ni mogoče prebrati.');
        }
        $certs = array();
        if (!openssl_pkcs12_read($content, $certs, $password)) {
            throw new Exception('Napaka pri branju .p12 certifikata (napačno geslo ali poškodovana datoteka).');
        }
        $parsed = openssl_x509_parse($certs['cert']);
        if (!$parsed || empty($certs['pkey'])) {
            throw new Exception('Certifikat ali zasebni ključ ni veljaven.');
        }
        if (!empty($parsed['validTo_time_t']) && time() > $parsed['validTo_time_t']) {
            throw new Exception('Certifikat je potekel.');
        }
        return array('certs' => $certs, 'parsed' => $parsed);
    }

    private function getTaxNumberFromCertificate($certData)
    {
        $taxNumber = '';
        $ous = isset($certData['subject']['OU']) ? (array) $certData['subject']['OU'] : array();
        foreach ($ous as $ou) {
            $digits = preg_replace('/\D+/', '', (string) $ou);
            if (strlen($digits) === 8) {
                $taxNumber = $digits;
                break;
            }
        }
        if ($taxNumber === '') {
            $companyTax = preg_replace('/\D+/', '', (string) ($this->conf->global->MAIN_INFO_TVAINT ?? ''));
            if (strlen($companyTax) >= 8) {
                $taxNumber = substr($companyTax, -8);
            }
        }
        if (!preg_match('/^\d{8}$/', $taxNumber)) {
            throw new Exception('Davčna številka ni najdena v certifikatu.');
        }
        return $taxNumber;
    }

    private function assertCompanyTaxNumber($taxNumber)
    {
        $companyTax = preg_replace('/\D+/', '', (string) ($this->conf->global->MAIN_INFO_TVAINT ?? ''));
        if (strlen($companyTax) > 8) {
            $companyTax = substr($companyTax, -8);
        }
        if (strlen($companyTax) === 8 && $companyTax !== $taxNumber) {
            throw new Exception('Davčna številka podjetja (' . $companyTax . ') se ne ujema z davčno številko v certifikatu (' . $taxNumber . ').');
        }
    }

    /**
     * Return the FURS operator record for a Dolibarr user.
     *
     * @param int $userId
     * @return array{tax_number:string,foreign_operator:int}|null
     */
    private function getOperatorForUser($userId)
    {
        if ((int) $userId <= 0) {
            return null;
        }
        $table = MAIN_DB_PREFIX . 'furs_operator';
        $sql = "SELECT tax_number, foreign_operator FROM " . $table . " WHERE fk_user = " . ((int) $userId);
        $resql = $this->db->query($sql);
        if (!$resql) {
            throw new Exception('Tabele za davčne številke operaterjev ni mogoče prebrati.');
        }
        $row = $this->db->fetch_object($resql);
        if (!$row) {
            return null;
        }
        return array(
            'tax_number' => (string) ($row->tax_number ?? ''),
            'foreign_operator' => !empty($row->foreign_operator) ? 1 : 0,
        );
    }

    /**
     * Return the successful FURS record of the invoice a credit note refers to.
     *
     * @param Facture $object Credit note
     * @return stdClass
     */
    private function getReferenceInvoice($object)
    {
        $sourceId = (int) ($object->fk_facture_source ?? 0);
        if ($sourceId <= 0) {
            throw new Exception('Dobropis ni povezan z izvirnim računom (fk_facture_source).');
        }
        $sql = "SELECT business_premise_id, electronic_device_id, invoice_number, issue_datetime FROM "
            . MAIN_DB_PREFIX . "furs_log WHERE fk_facture = " . $sourceId
            . " AND status = 1 ORDER BY rowid DESC LIMIT 1";
        $resql = $this->db->query($sql);
        if (!$resql) {
            throw new Exception('Ni mogoče prebrati podatkov izvirnega računa za dobropis.');
        }
        $row = $this->db->fetch_object($resql);
        if (!$row) {
            throw new Exception('Izvirni račun ni davčno potrjen pri FURSU; dobropisa ni mogoče poslati.');
        }
        if (empty($row->invoice_number) || empty($row->issue_datetime)) {
            throw new Exception('Izvirni račun nima popolnih podatkov FURS za sklic.');
        }
        return $row;
    }

    private function buildJwsHeader($certData)
    {
        $subject = $this->buildDnFromParsedName($certData['name'] ?? '');
        $issuer = $this->buildDnFromArray($certData['issuer'] ?? array());
        $serial = isset($certData['serialNumberHex']) ? hexdec($certData['serialNumberHex']) : 0;
        return array('alg' => 'RS256', 'subject_name' => $subject, 'issuer_name' => $issuer, 'serial' => $serial);
    }

    /**
     * Convert OpenSSL's "/C=SI/O=.../CN=..." subject name to the RFC 2253-like
     * form expected in the JWS header. Attribute values are not reordered
     * inside a multi-valued RDN (none is used here).
     */
    private function buildDnFromParsedName($name)
    {
        $name = trim((string) $name, '/');
        $rdns = $name === '' ? array() : explode('/', $name);
        $rdns = array_reverse($rdns);
        $out = array();
        foreach ($rdns as $rdn) {
            $pos = strpos($rdn, '=');
            if ($pos === false) {
                continue;
            }
            $key = substr($rdn, 0, $pos);
            $value = substr($rdn, $pos + 1);
            if ($key === 'serialNumber') {
                $out[] = '2.5.4.5=#' . $this->derStringHex($value);
            } else {
                $out[] = $key . '=' . $this->escapeDnValue($value);
            }
        }
        return implode(',', $out);
    }

    private function buildDnFromArray($subject)
    {
        $items = array();
        foreach ($subject as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $v) {
                    $items[] = array($key, $v);
                }
            } else {
                $items[] = array($key, $value);
            }
        }
        $items = array_reverse($items);
        $out = array();
        foreach ($items as $item) {
            if ($item[0] === 'serialNumber') {
                $out[] = '2.5.4.5=#' . $this->derStringHex((string) $item[1]);
            } else {
                $out[] = $item[0] . '=' . $this->escapeDnValue((string) $item[1]);
            }
        }
        return implode(',', $out);
    }

    private function escapeDnValue($value)
    {
        $value = (string) $value;
        $value = preg_replace('/([\\\\,+"<>;=])/', '\\\\$1', $value);
        if ($value !== '' && ($value[0] === ' ' || $value[0] === '#')) {
            $value = '\\' . $value;
        }
        if ($value !== '' && substr($value, -1) === ' ') {
            $value = substr($value, 0, -1) . '\\ ';
        }
        return $value;
    }

    /** Minimal DER TLV encoder for the certificate serialNumber attribute. */
    private function derStringHex($value)
    {
        $value = (string) $value;
        $tag = preg_match('/^[A-Za-z0-9 \'()+,\-.\/:=\?]*$/', $value) ? 0x13 : 0x0C;
        $len = strlen($value);
        $tl = '';
        if ($len < 128) {
            $tl = chr($tag) . chr($len);
        } else {
            $tmp = ltrim(pack('N', $len), "\0");
            $tl = chr($tag) . chr(0x80 | strlen($tmp)) . $tmp;
        }
        return bin2hex($tl . $value);
    }

    private function signJws($header, $payload, $privateKey)
    {
        $h = $this->b64url(json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $p = $this->b64url(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        if (!openssl_sign($h . '.' . $p, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new Exception('JWS podpisa ni bilo mogoče ustvariti.');
        }
        return $h . '.' . $p . '.' . $this->b64url($signature);
    }

    private function verifyAndDecodeResponse($rawResponse)
    {
        $json = json_decode($rawResponse, true);
        if (!is_array($json) || empty($json['token'])) {
            throw new Exception('FURS je vrnil neveljaven odgovor brez podpisanega žetona.');
        }
        $parts = explode('.', (string) $json['token']);
        if (count($parts) !== 3) {
            throw new Exception('FURS odgovor ni veljaven JWS.');
        }
        $header = json_decode($this->b64urlDecode($parts[0]), true);
        if (!is_array($header) || empty($header['x5c'][0])) {
            throw new Exception('FURS odgovor ne vsebuje certifikata za preverjanje podpisa.');
        }
        $der = base64_decode($header['x5c'][0]);
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
        $public = openssl_pkey_get_public($pem);
        if (!$public) {
            throw new Exception('Javnega ključa za preverjanje FURS odgovora ni mogoče prebrati.');
        }
        $signature = $this->b64urlDecode($parts[2]);
        $ok = openssl_verify($parts[0] . '.' . $parts[1], $signature, $public, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new Exception('Podpis FURS odgovora ni veljaven.');
        }
        $payload = json_decode($this->b64urlDecode($parts[1]), true);
        if (!is_array($payload)) {
            throw new Exception('FURS odgovor vsebuje neveljaven JSON.');
        }
        return $payload;
    }

    private function httpPost($url, $body, $certPath, $password, $caFile)
    {
        if (!function_exists('curl_init')) {
            throw new Exception('Razširitev PHP cURL ni na voljo.');
        }
        $ch = curl_init($url);
        $this->lastRetryable = false;
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json; charset=UTF-8', 'Expect:'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSLCERTTYPE => 'P12',
            CURLOPT_SSLCERT => $certPath,
            CURLOPT_SSLCERTPASSWD => $password,
            CURLOPT_CAINFO => $caFile,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
        ));
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $this->lastResponse = (string) $response;
        if ($errno) {
            $this->lastRetryable = true;
            throw new Exception('cURL napaka: ' . $error);
        }
        if ($httpCode !== 200) {
            if ($httpCode >= 500 || $httpCode === 408 || $httpCode === 429) {
                $this->lastRetryable = true;
            }
            throw new Exception('FURS HTTP napaka: ' . $httpCode . ' ' . substr(strip_tags((string) $response), 0, 500));
        }
        return (string) $response;
    }

    private function saveLog($object, $issueTimestamp, $zoi, $eor, $status, $messageId, $taxNumber, $premiseId, $deviceId, $invoiceNumber, $operatorTaxNumber, $vatGroups, $errorMessage)
    {
        $table = MAIN_DB_PREFIX . 'furs_log';
        $sql = 'INSERT INTO ' . $table . ' (fk_facture, zoi, eor, date_creation, issue_datetime, message_id, tax_number, business_premise_id, electronic_device_id, invoice_number, operator_tax_number, vat_json, request_xml, response_xml, status, error_message) VALUES ('
            . ((int) $object->id) . ', '
            . "'" . $this->db->escape((string) $zoi) . "', "
            . ($eor !== '' ? "'" . $this->db->escape($eor) . "'" : 'NULL') . ', '
            . "'" . $this->db->escape($this->db->idate($issueTimestamp)) . "', "
            . "'" . $this->db->escape($this->db->idate($issueTimestamp)) . "', "
            . "'" . $this->db->escape((string) $messageId) . "', "
            . "'" . $this->db->escape((string) $taxNumber) . "', "
            . "'" . $this->db->escape((string) $premiseId) . "', "
            . "'" . $this->db->escape((string) $deviceId) . "', "
            . "'" . $this->db->escape((string) $invoiceNumber) . "', "
            . "'" . $this->db->escape((string) $operatorTaxNumber) . "', "
            . "'" . $this->db->escape(json_encode($vatGroups, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "', "
            . "'" . $this->db->escape((string) $this->lastRequest) . "', "
            . "'" . $this->db->escape((string) $this->lastResponse) . "', "
            . ((int) $status) . ', '
            . "'" . $this->db->escape((string) $errorMessage) . "')";
        return (bool) $this->db->query($sql);
    }

    private function uuidv4()
    {
        $d = random_bytes(16);
        $d[6] = chr((ord($d[6]) & 0x0f) | 0x40);
        $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
    }

    private function b64url($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function b64urlDecode($data)
    {
        $data = strtr((string) $data, '-_', '+/');
        return base64_decode($data . str_repeat('=', (4 - strlen($data) % 4) % 4));
    }
}
