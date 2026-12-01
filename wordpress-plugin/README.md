# Sigulda Transports - WordPress spraudnis (paraugs)

Siguldas novada sabiedriskā transporta (ATD GTFS) un skolēnu autobusu saraksts ar karti.
Lapā ievieto ar īskodu **`[sigulda_transports]`**.

> **Statuss:** darba paraugs, kas pārbaudīts ar automātiskiem testiem (sk. "Testi"), bet **nav pārbaudīts reālā sigulda.lv WordPress vidē**.
> Pirms produkcijas: uzstādīt testa vidē, pārbaudīt ar sigulda.lv tēmu un veikt neatkarīgu drošības pārbaudi (sk. "Pirms publicēšanas").

## Instalācija
1. Lejupielādējiet `sigulda-transports.zip` (šajā mapē) vai iesaiņojiet mapi `sigulda-transports/`.
2. WP administrācijā: **Spraudņi → Pievienot jaunu → Augšupielādēt spraudni** → aktivizēt.
3. **Iestatījumi → Sabiedriskais transports:**
   - ievadiet **skolēnu brīvdienu periodus** (pēc IZM kalendāra),
   - norādiet produkcijas **flīžu servisa URL**,
   - nospiediet **"Atjaunot datus tagad"**.
4. Lapā ievietojiet īskodu `[sigulda_transports]` (Gutenberg bloks "Īskods").

**Prasības:** WordPress 6.2+, PHP 7.4+ ar `zip` paplašinājumu, izejošs HTTPS uz `www.atd.lv`, ~128 MB `memory_limit` importa laikā.

**Ieteicams:** WP-Cron vietā servera cron, piem. `*/15 * * * * wp cron event run --due-now --path=/var/www/sigulda`.

## Struktūra
```
sigulda-transports/
  sigulda-transports.php           galvenais fails: īskods, resursi, cron, aktivizācija
  uninstall.php                    tīra iestatījumus, cron un ģenerētos failus
  includes/class-sig-tr-settings.php   iestatījumi + stingra sanitizācija
  includes/class-sig-tr-importer.php   ATD GTFS → data.json (PHP versija tools/build_data.py)
  includes/class-sig-tr-admin.php      admin lapa (statuss, iestatījumi, manuāla atjaunošana)
  templates/module.php             moduļa HTML
  assets/sigulda-transports.js     moduļa loģika (ģenerēts ar build/make_js.py)
  assets/sigulda-transports.css    moduļa stili (ģenerēts ar build/make_css.py)
  data/data.json                   sākuma dati (izmanto, līdz notiek pirmais imports)
  data/route-meta.json             VTU maršrutu nosaukumi, kategorijas, PDF saites
  data/manual-routes.json          VTU 3117 un 5624 (nav GTFS)
  data/school-routes.json          skolēnu autobusi 2026./27. m.g.
build/                             skripti JS/CSS ģenerēšanai no ../src
tests/                             importētāja un priekšpuses testi
```

## Kā tas strādā
1. **Ikdienas imports (03:40):** lejupielādē ATD GTFS ZIP (~30 MB) → nolasa tikai vajadzīgos failus no arhīva → atlasa Siguldas maršrutus → nosaka dienu tipus → apvieno ar manuālajiem un skolēnu datiem → validē → atomāri ieraksta `wp-content/uploads/sigulda-transports/data.json`.
2. **Lapa:** īskods izvada HTML, ielādē CSS/JS tikai šajā lapā, JS ielādē `data.json` un attēlo moduli.
3. **Ja imports neizdodas,** paliek iepriekšējie dati, un administrators redz kļūdu un brīdinājumu, ja dati vecāki par 3 dienām.

### Dienu tipi
- **Ar brīvdienu periodiem** (iestatījumos): serviss, kas kursē tikai mācību darba dienās, ir **"Skolas dienās"**. Serviss, kas kursē tikai brīvdienu periodos, ir **"Skolēnu brīvdienās"**.
- **Bez periodiem:** piesardzīga heiristika pēc `calendar_dates`. Ieteicams periodus aizpildīt.
- Tiek rādīti reisi, kas kursē **tuvāko 120 dienu laikā**. Servisi, kas beidzas tuvāko 7 dienu laikā, tiek uzskatīti par aizstātiem ar jaunu sarakstu.

## Drošība
Spraudnis paredzēts pašvaldības vietnei, tāpēc veidots ar minimālu uzbrukuma virsmu.

| Joma | Risinājums |
|---|---|
| Publiskie galapunkti | **Nav.** Nav AJAX, REST vai formu apmeklētājiem. Īskods nepieņem atribūtus. |
| Lietotāja ievade | Tikai admin iestatījumi: `manage_options`, Settings API, `sanitize_callback` ar baltajiem sarakstiem (https URL ar `{z}{x}{y}`, 3-5 ciparu numuri, derīgi datumi). |
| Admin darbības | `admin-post.php` + `current_user_can` + `check_admin_referer` (nonce) + laika ierobežojums 5 min + slēdzene pret vienlaicīgiem importiem. |
| Izvade PHP | Viss caur `esc_html`, `esc_attr`, `esc_url`, `esc_textarea`. Rezultātu paziņojumi no baltā saraksta, nevis no URL. |
| Ārējā lejupielāde | Fiksēta adrese (konstante, nav maināma no admin), tikai `https`, `wp_safe_remote_get`, `redirection = 0`, SSL pārbaude, 80 MB limits, ZIP paraksta pārbaude. |
| ZIP | **Netiek izpakots uz diska** (nav "zip slip"). Nolasa tikai konkrētus failus pēc nosaukuma, katram 50 MB limits (aizsardzība pret ZIP bumbu). |
| Datu integritāte | Struktūras validācija (laiku formāts, masīvu garumi, minimālais apjoms) pirms ierakstīšanas, atomāra `rename`, faila tiesības 0644. |
| Priekšpuse (XSS) | Visi dati no JSON pirms attēlošanas iziet stingru validāciju (laiki `HH:MM`, maskas, https URL), teksts caur `esc()` vai `textContent`. Nav `eval`, nav inline skriptu un `on*` atribūtu. |
| CSP | Konfigurācija caur `data-config` atribūtu, tāpēc nav vajadzīgs `unsafe-inline` skriptiem. Datu URL tiek pieņemts tikai no tās pašas izcelsmes. |
| Trešās puses | Leaflet no cdnjs ar **SRI** (`integrity`) vai lokāla kopija `assets/vendor/leaflet.js`. Google Fonts pēc noklusējuma **izslēgts** (GDPR). |
| Tieša piekļuve | Katrs PHP fails sākas ar `defined( 'ABSPATH' ) \|\| exit;`, katrā mapē `index.php`. |
| Atinstalēšana | Dzēš tikai savus iestatījumus un zināmos failus (nekad rekursīvi). |

### Ieteicamā CSP galvene (ja vietne to izmanto)
```
script-src 'self' https://cdnjs.cloudflare.com;
style-src 'self' 'unsafe-inline';
img-src 'self' data: https://*.tile.openstreetmap.org;   (vai jūsu flīžu serviss)
connect-src 'self';
```
`style-src 'unsafe-inline'` vajadzīgs, jo modulis un Leaflet izmanto `style` atribūtus. Lai to noņemtu, inline stili jāpārceļ uz klasēm.

### Pirms publicēšanas
- [ ] Neatkarīga koda pārbaude: [Plugin Check](https://wordpress.org/plugins/plugin-check/), PHPCS ar `WordPress` standartu, WPScan.
- [ ] Leaflet lokāla kopija `assets/vendor/leaflet.js` (no https://leafletjs.com/download.html, versija 1.9.4), lai nebūtu atkarības no CDN.
- [ ] Produkcijas flīžu serviss (OSM bezmaksas flīzes nav paredzētas lielai noslodzei).
- [ ] Skolēnu brīvdienu periodi ievadīti.
- [ ] `geo.sigulda.lv` koordinātu izmantošana saskaņota (sk. galveno README, 8. sadaļu).

## Izstrāde
- Moduļa pirmkods ir repozitorija `src/`. Pēc izmaiņām: `python3 build/make_js.py && python3 build/make_css.py`.
- Skolēnu dati: `tools/school_pdf.py` → `data/school_final.json` → nokopēt uz `sigulda-transports/data/school-routes.json` (formāts `{"routes": [...]}`).

## Testi
```bash
python3 tests/make_sample_gtfs.py     # GTFS paraugs no reālā ATD izvilkuma
php tests/test-importer.php           # importētājs, kļūdu gadījumi, sanitizācija (23 pārbaudes)
python3 tests/test_frontend.py        # modulis pārlūkā + XSS un citas izcelsmes testi (Playwright)
```
Testi pārbauda:
- importētāja rezultāts sakrīt ar atsauces datiem (visi reisi, laiki un dienu tipi),
- tīkla kļūdas, HTTP 404 vai ne-ZIP atbilde nepārraksta labos datus,
- vienlaicīgs imports tiek bloķēts,
- nedroši iestatījumi tiek noraidīti,
- ļaunprātīgi dati JSON failā (`<script>`, `onerror`, `javascript:`) netiek izpildīti,
- datu URL no cita domēna netiek ielādēts.
