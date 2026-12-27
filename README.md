# davcnablagajandolibar

Implementacija davčnega potrjevanja računov (FURS / davčna blagajna) za Dolibarr.

Različica modula **1.6.0** je preizkušena na Dolibarr **24.0.4**, PHP **8.4** in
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
- omogoča tisk FURS potrjenega računa z EOR, ZOI, časom izdaje in operaterjem;
  pod ZOI privzeto natisne **eno QR kodo**, uporabnik pa lahko izbere tudi
  **1D – tri kode Code 128**.
- pri navadnem PDF računu doda prilogo z EOR, ZOI, operaterjem in izbrano kodo
  v isto PDF datoteko;
- podpira dobropise/stornacije z negativnimi zneski in sklicem na prvotni FURS
  račun;
- omogoča eksplicitno mapiranje Dolibarrovih načinov plačila na gotovinsko
  poslovanje po ZDavPR;
- pri prekinitvi povezave osnutek uvrsti v čakalno vrsto in ga po nastavljenem
  intervalu ponovno poskusi potrditi s cron opravilom.

Obe kodi vsebujeta isti 60-mestni zapis ZOI po poglavju 11 dokumentacije v3.3
(39 števk ZOI v desetiški obliki + 8 števk davčne številke + 12 števk
datuma/časa + kontrolna števka). Dokumentacija dovoljuje QR, PDF417 ali več
Code 128; modul ponuja QR ali Code 128. QR je 25 × 25 modulov, raven odprave
napak M, natisnjen je v velikosti 25 × 25 mm z najmanj 4 mm prazne obrobe in
brez logotipa. Pri 1D različici se 60-mestni zapis razdeli v 3 × 20 podatkovnih
mest s predpono `4` in zaporedno številko kode. Zaporedje je preverjeno z
uradnima primeroma iz dokumentacije (vključno z vodilno ničlo).

## Namestitev

1. Mapo `furs` kopirajte v `htdocs/custom/furs` (priporočeno) ali `htdocs/furs`.
2. V Dolibarrju odprite **Nastavitve > Moduli/Aplikacije** in vklopite
   **Davčno potrjevanje računov (FURS Slovenija)**. Ob vklopu se naloži SQL
   shema modula in ustvari tabela `llx_furs_log`.
3. Odprite nastavitve modula in nastavite:
   - okolje: `Test (VDZ)` ali `Produkcija`;
   - način potrjevanja: vsi računi ali samo gotovinski;
   - `BusinessPremiseID` (poslovni prostor mora biti prijavljen pri FURS – uporabite
     stran **FURS poslovni prostori**);
   - `ElectronicDeviceID` in `NumberingStructure` (`B` ali `C`);
   - **Davčne številke operaterjev** so vezane na posameznega uporabnika Dolibarrja;
     uredite jih na strani **FURS operaterji** (`/custom/furs/admin/operators.php`).
   - **Koda pod ZOI:** `QR` (privzeto, ena QR koda 25 × 25 modulov, raven M)
     ali `1D` (tri kode Code 128);
   - **Številčenje računov (FURS InvoiceNumber):** izberite ID računa Dolibarr
     (`rowid`), letno ponavljajoče se zaporedje po napravi (`yearly`) ali
     neprekinjeno zaporedje po napravi (`continuous`) in začetno številko.
     Izbrano pravilo se uporabi pri pošiljanju in v internem aktu.
   - naložite `.p12` certifikat in vnesite njegovo geslo.
4. V **Nastavitve > Podjetje/Organizacija** morata biti pravilna naziv in davčna
   številka podjetja. Modul preveri, da se davčna številka v certifikatu ujema z
   davčno številko podjetja.

## Davčna številka operaterja

Po tehnični specifikaciji FURS v3.3 (R_3.10–R_3.11) je `OperatorTaxNumber`
davčna številka fizične osebe, ki izda račun na elektronski napravi. Zato mora
vsak uporabnik Dolibarrja, ki potrjuje račune, imeti svojo davčno številko.
Modul jo prebere iz tabele `llx_furs_operator` glede na uporabnika, ki je
račun potrdil; globalna nastavitev operaterja ni več na voljo.

- Uporabnik z 8-mestno slovensko davčno številko: vpišite jo v **FURS
  operaterji**; poslana je kot `OperatorTaxNumber`.
- Operater brez slovenske davčne številke: v **FURS operaterji** označite
  **Tuja oseba**; polje `OperatorTaxNumber` se izpusti in pošlje se
  `ForeignOperator=true`.
- Če uporabnik nima niti davčne številke niti oznake tuje osebe, modul
  potrditev računa zavrne z jasno napako.

Samopostrežna elektronska naprava oziroma izdaja brez prisotne osebe naj bi po
dokumentaciji uporabila davčno številko zavezanca; ta različica zanjo še nima
ločenega načina.

## Poslovni prostor (BusinessPremiseID)

Račun se izda na poslovnem prostoru, ki je prijavljen pri FURSU. Pred prvim
računom s posamezno oznako je treba poslati `BusinessPremiseRequest` na
`/v1/cash_registers/invoices/register`; sicer FURS vrne S006 »Podatki o
poslovnem prostoru niso posredovani«. Modul ima za to stran **FURS poslovni
prostori** (`/custom/furs/admin/premises.php`):

- prikazuje lokalno shranjene prostore in omogoča izbiro prostora, ki se
  uporablja pri računih;
- pošlje prijavo/posodobitev prostora pri FURSU z istim JSON/JWS certifikatom;
- omogoča tipe premičnega prostora `A`, `B`, `C` in nepremični prostor `RE` z
  identifikacijo katastrske občine/stavbe/dela stavbe ter naslovom.

Za nepremični prostor so polja ulica, hišna številka, naselje, pošta in
poštna številka obvezna, prav tako številke katastrske občine, stavbe in dela
stavbe. Za tip C (posamezna elektronska naprava brez drugega prostora) in
premična tipa A/B se lokacija ne vpisuje. Prostori tipa avtomata D/E/F v tej
različici še niso v obrazcu.

## Dokumentacija (zavihek Dokumentacija)

Stran **FURS dokumentacija** (`/custom/furs/admin/docs.php`) je v modulu
dostopna prek zavihkov v administraciji. Vsebuje:

- pojasnilo obveznosti po ZDavPR in Pravilniku o izvajanju ZDavPR;
- obrazec za pripravo **internega akta** iz podatkov modula (naziv, naslov, davčna
  številka, kontaktni podatki podjetja, prijavljeni poslovni prostori, elektronska
  naprava in nastavljeno pravilo številčenja) in prenos PDF;
- uradne PDF-je **Obvestila o obveznosti izdaje, prevzema in zadržanja računa**
  (pogovorno »zeleni list«) v formatih A3, A4, A5, A6 in A7. FURS dovoljuje
  A6/A7 samo za premične prostore; za fiksni prostor je minimalni format A5.

Interni akt je treba sprejeti pred začetkom izdaje računov; hranite ga in
predložite na zahtevo davčnega organa. Ne pošiljajte ga FURSU. Podpiše ga
odgovorna oseba v podjetju. Predlogo iz modula pred podpisom preverite in jo
uskladite z dejanskim poslovanjem – zlasti pravilo številčenja računov.

Obvestilo kupcem (zeleni list) ni podpisni dokument. Natisniti ga je treba v
dejanski velikosti (100 %) in ga objaviti v poslovnem prostoru na vsaki
elektronski napravi oziroma na drugem vidnem mestu pred začetkom izdaje
gotovinskih računov. Pri spletni prodaji se objavi na spletni strani, kjer
kupec opravi nakup. Uradni vir: https://www.fu.gov.si/nadzor/podrocja/davcne_blagajne_in_vezane_knjige_racunov_vkr/

Aktualni javni certifikati FURS so na strani eDavki
(https://edavki.durs.si/EdavkiPortal/OpenPortal/CommonPages/Opdynp/PageD.aspx?category=dpr_teh_spec).
V mapi `furs/certs/furs-ca.pem` je javno korensko in vmesno potrdilo SI-TRUST /
SIGOV-CA2 za preverjanje TLS povezave. Testni in produkcijski osebni `.p12`
certifikat ter njegovo geslo **nikoli ne sodita v git**.

## Izpis s kodo pod ZOI

Po uspešni FURS potrditvi računa odprite:

```
/custom/furs/receipt.php?facid=<ID računa>
```

Stran je namenjena tiskanju (`Natisni račun`). Prikazuje podatke izračuna,
EOR, ZOI, operaterja ter QR kodo oziroma tri črtne kode, izbrane v nastavitvah
(`FURS_CODE_TYPE`). Za primer v testu je to
`/custom/furs/receipt.php?facid=3` za račun `IN2612-0002`.

## Tehnične podrobnosti

- Naslov test: `https://blagajne-test.fu.gov.si:9002/v1/cash_registers/invoices`.
- Naslov produkcija: `https://blagajne.fu.gov.si:9003/v1/cash_registers/invoices`.
- TLS: vzajemni certifikat, TLS 1.2 ali novejši, preverjanje strežnika in
  skupni CA paket; PHP cURL z OpenSSL.
- JWS: `alg=RS256`, `subject_name` in `issuer_name` iz predmetnega certifikata,
  decimalna serijska številka certifikata.
- FURS številka računa se določi po izbrani nastavitvi:
  - `rowid` – numerični ID računa v Dolibarrju (obstoječe vedenje);
  - `yearly` – zaporedje po poslovnem prostoru in elektronski napravi, vsako
    koledarsko leto od začetne številke dalje, stanje v `llx_furs_number`;
  - `continuous` – isto, brez letnega ponovnega začetka.
  Izbrano pravilo mora ustrezati internemu aktu. Za prvo uporabo novega zaporedja
  se šteje od začetne številke oziroma od najvišje že poročane številke + 1.
- ZOI se izračuna iz zneska, datuma/časa in številke v trenutku potrjevanja.
  Podatki se shranijo v `llx_furs_log`, da se tisk lahko ponovi z enakimi
  vrednostmi.
- Uspešen odgovor FURS in EOR sta shranjena v dnevniku; neuspešen poskus se
  zapiše z negativnim statusom in besedilom napake.
- **Načini plačila:** v FURS nastavitvah je seznam vseh načinov plačila iz
  Dolibarrja. Obkljukajte tiste, ki se po ZDavPR štejejo za gotovinsko
  poslovanje (npr. Gotovina, Kreditna kartica, Ček). Če je izbran način
  »samo gotovinski« in mapiranje ni izpolnjeno, modul potrditev zavrne z
  opozorilom. Na testu so označeni ID 4, 6 in 7; Bančni transfer (ID 2) in
  Debetni nalog (ID 3) se ne pošiljata FURSU.
- **Dobropisi in stornacije:** podprt je Dolibarr dobropis tipa 2 (tudi celoten
  storno). Zneski in DDV so negativni, zahtevek pa vsebuje `ReferenceInvoice` s
  prvotnimi FURS identifikatorji in datumom izdaje. Izvirni račun mora biti
  uspešno potrjen in shranjen v `llx_furs_log`.
- **Ponovni poskusi po prekinitvi:** pri napaki povezave ali strežnika (cURL,
  timeout, HTTP 5xx/408/429) se osnutek vpiše v čakalno vrsto
  `llx_furs_retry` (MyISAM, da vpis preživi rollback transakcije). Interval
  določa `FURS_RETRY_MINUTES` (privzeto 5 minut). Cron opravilo
  **FURS – ponovni poskus potrditve neuspešnih računov** teče vsako minuto in
  za vsak due zapis znova pokliče potrditev z izvirnim uporabnikom/operaterjem.
  Potrebna sta vklopljen modul **Cron** in delujoč zagon Dolibarr cron na
  strežniku (`scripts/cron/cron_run_jobs.php` oziroma URL cron z varnostnim
  ključem).
- **ClosingTag=Z:** modul zapiranja prostora ne pošilja. Navodila so na strani
  FURS poslovni prostori in v dokumentaciji: v eDavkih oddajte spremembo
  prostora z oznako zaprtja, nato prostor zamenjajte tudi v nastavitvah modula.

## Trenutne omejitve

- Avtomatski prostori tipa D/E/F in zapiranje prostora s `ClosingTag=Z` še
  nista v obrazcu; nepremični in premični tipi A/B/C so podprti.
- Samopostrežna izdaja brez prisotne osebe (davčna številka zavezanca kot
  operater) še nima ločenega načina.
- Ponovni poskus je uspešen le, če ima uporabnik še vedno veljavno mapiranje
  operaterja in način plačila ustreza takrat veljavni nastavitvi.
