# davcnablagajandolibar

Implementacija davčnega potrjevanja računov (FURS / davčna blagajna) za Dolibarr.

Različica modula **1.1.1** je preizkušena na Dolibarr **24.0.4**, PHP **8.4** in
MariaDB **10.6** v testnem okolju VDZ. Uporablja aktualno tehnično dokumentacijo
FURS **v3.3 (24. 11. 2026)** in protokol **JSON/JWS**. Stari SOAP/XML način,
nadomestni EOR (`mock_eor`) in napačen naslov `blagajne.test.fu.gov.si` se ne
uporabljajo več.

## Kaj modul naredi

- ob potrditvi računa sestavi zahtevek `InvoiceRequest` po shemi FURS v3.3;
- davčno osnovo in DDV izračuna iz **vrstic računa** in ju združi po dejanskih
  stopnjah (`tva_tx`) v `TaxesPerSeller["VAT"]` – 22 % ni več vgrajenih;
- izračuna ZOI iz davčne številke, datuma/časa izdaje, številke računa,
  poslovnega prostora, naprave in zneska ter ga podpiše z RSA-SHA256;
- pošlje JWS na testni ali produkcijski naslov FURS z vzajemnim TLS
  certifikatom;
- preveri podpis odgovora FURS in EOR shrani v `llx_furs_log`;
- če odgovor ne vsebuje veljavnega EOR, potrditev računa zavrne;
- omogoča tisk FURS potrjenega računa z EOR, ZOI, časom izdaje, operaterjem in
  tremi črtnimi kodami Code 128 pod ZOI.

Črtna koda je izračunana iz 60-mestnega zapisa ZOI po poglavju 11 dokumentacije
v3.3 (39 števk ZOI v desetiški obliki + 8 števk davčne številke + 12 števk
datuma/časa + kontrolna števka). Za tisk 3 × 20 podatkovnih mest se uporabi
predpona `4` in zaporedna številka kode. Zaporedje je preverjeno z uradnima
primeroma iz dokumentacije (vključno z vodilno ničlo).

## Namestitev

1. Mapo `furs` kopirajte v `htdocs/custom/furs` (priporočeno) ali `htdocs/furs`.
2. V Dolibarrju odprite **Nastavitve > Moduli/Aplikacije** in vklopite
   **Davčno potrjevanje računov (FURS Slovenija)**. Ob vklopu se naloži SQL
   shema modula in ustvari tabela `llx_furs_log`.
3. Odprite nastavitve modula in nastavite:
   - okolje: `Test (VDZ)` ali `Produkcija`;
   - način potrjevanja: vsi računi ali samo gotovinski;
   - `BusinessPremiseID` (poslovni prostor mora biti prijavljen pri FURS);
   - `ElectronicDeviceID` in `NumberingStructure` (`B` ali `C`);
   - `OperatorTaxNumber` (8-mestna davčna številka operaterja);
   - naložite `.p12` certifikat in vnesite njegovo geslo.
4. V **Nastavitve > Podjetje/Organizacija** morata biti pravilna naziv in davčna
   številka podjetja. Modul preveri, da se davčna številka v certifikatu ujema z
   davčno številko podjetja.

Aktualni javni certifikati FURS so na strani eDavki
(https://edavki.durs.si/EdavkiPortal/OpenPortal/CommonPages/Opdynp/PageD.aspx?category=dpr_teh_spec).
V mapi `furs/certs/furs-ca.pem` je javno korensko in vmesno potrdilo SI-TRUST /
SIGOV-CA2 za preverjanje TLS povezave. Testni in produkcijski osebni `.p12`
certifikat ter njegovo geslo **nikoli ne sodita v git**.

## Izpis z črtno kodo

Po uspešni FURS potrditvi računa odprite:

```
/custom/furs/receipt.php?facid=<ID računa>
```

Stran je namenjena tiskanju (`Natisni račun`). Prikazuje podatke izračuna,
EOR, ZOI, operaterja in črtne kode. Za primer v testu je to
`/custom/furs/receipt.php?facid=3` za račun `IN2612-0002`.

## Tehnične podrobnosti

- Naslov test: `https://blagajne-test.fu.gov.si:9002/v1/cash_registers/invoices`.
- Naslov produkcija: `https://blagajne.fu.gov.si:9003/v1/cash_registers/invoices`.
- TLS: vzajemni certifikat, TLS 1.2 ali novejši, preverjanje strežnika in
  skupni CA paket; PHP cURL z OpenSSL.
- JWS: `alg=RS256`, `subject_name` in `issuer_name` iz predmetnega certifikata,
  decimalna serijska številka certifikata.
- FURS številka računa je numerični ID računa (rowid) v tej različici; zato mora
  biti številčenje v produkciji usklajeno s poslovno prakso in prijavo poslovnega
  prostora. Za produkcijo je treba urediti tudi ustrezno mapiranje poslovnega
  prostora in naprave.
- ZOI se izračuna iz zneska, datuma/časa in številke v trenutku potrjevanja.
  Podatki se shranijo v `llx_furs_log`, da se tisk lahko ponovi z enakimi
  vrednostmi.
- Uspešen odgovor FURS in EOR sta shranjena v dnevniku; neuspešen poskus se
  zapiše z negativnim statusom in besedilom napake.

## Trenutne omejitve

- Podprti so pozitivni računi; dobropisi in stornacije se zavrnejo z jasno
  napako (niso še implementirani s sklicem na originalni račun).
- Modul ne prijavlja poslovnega prostora sam; to je treba storiti pri FURS.
- Ob prekinitvi povezave se potrditev računa zavrne; poznejše potrjevanje po
  postopku ZDavPR še ni avtomatizirano.
- To je tiskani FURS izpis modula, ne poseg v standardni Dolibarr PDF model
  računa.
- Način »samo gotovinski« trenutno uporablja poenostavljeno prepoznavanje po
  načinu plačila; za produkcijo je treba načine plačila eksplicitno preslikati.
