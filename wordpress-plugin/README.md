# Sigulda Transports - WordPress spraudnis (paraugs)

Siguldas novada sabiedriskā transporta (ATD GTFS) un skolēnu autobusu saraksts ar karti.
Lapā ievieto ar īskodu **`[sigulda_transports]`**.

> **Statuss:** darba paraugs, kas pārbaudīts ar automātiskiem testiem (sk. "Testi"), bet **nav pārbaudīts reālā sigulda.lv WordPress vidē**.
> Pirms produkcijas: uzstādīt testa vidē, pārbaudīt ar sigulda.lv tēmu un veikt neatkarīgu drošības pārbaudi (sk. "Pirms publicēšanas").

## Instalācija
1. Lejupielādējiet `sigulda-transports.zip` (šajā mapē) vai iesaiņojiet mapi `sigulda-transports/`.
2. WP administrācijā: **Spraudņi → Pievienot jaunu → Augšupielādēt spraudni** → aktivizēt.
3. `wp-config.php` pievienojiet API atslēgu (izveido Azure pusē ar `php bin/new-api-key.php`):
   `define( 'SIG_TR_API_KEY', 'sigtr_...' );`
4. **Iestatījumi → Sabiedriskais transports:** Azure API adrese (piem. `https://sigtr-api.azurewebsites.net`), produkcijas flīžu URL → **"Sinhronizēt tagad"**.
5. Lapā ievietojiet īskodu `[sigulda_transports]` (Gutenberg bloks "Īskods").

**Prasības:** WordPress 6.2+, PHP 7.4+, izejošs HTTPS uz Azure API. Servera IP jāpievieno Azure API "Access restrictions".

**Ieteicams:** WP-Cron vietā servera cron, piem. `*/15 * * * * wp cron event run --due-now --path=/var/www/sigulda`.

## Struktūra
```
sigulda-transports/
  sigulda-transports.php           galvenais fails: īskods, resursi, cron, aktivizācija
  uninstall.php                    tīra iestatījumus, atslēgu, cron un ģenerētos failus
  includes/class-sig-tr-settings.php   iestatījumi + stingra sanitizācija (API adrese, atslēga, flīzes)
  includes/class-sig-tr-sync.php       Azure API → validācija → data.json (lokālais kešs)
  includes/class-sig-tr-admin.php      admin lapa (statuss, iestatījumi, "Sinhronizēt tagad")
  templates/module.php             moduļa HTML
  assets/sigulda-transports.js     moduļa loģika (ģenerēts ar build/make_js.py)
  assets/sigulda-transports.css    moduļa stili (ģenerēts ar build/make_css.py)
  data/data.json                   sākuma dati (izmanto, līdz notiek pirmā sinhronizācija)
build/                             skripti JS/CSS ģenerēšanai no ../src
tests/                             sinhronizācijas un priekšpuses testi
```
GTFS imports, skolēnu reisu plānotājs un maršrutu dati tagad ir Azure servisā: [`../azure-service/`](../azure-service/).

## Kā tas strādā
1. **Ikdienas sinhronizācija (03:40):** `GET {API}/api/v1/network` ar `X-Api-Key` un `If-None-Match`. `304` = nekas nav mainījies. `200` = dati tiek pārbaudīti, pārrakstīti tikai ar zināmiem laukiem un atomāri ierakstīti `wp-content/uploads/sigulda-transports/data.json`.
2. **Lapa:** īskods izvada HTML, ielādē CSS/JS tikai šajā lapā, JS ielādē `data.json` (statisks fails - bez PHP katram apmeklētājam).
3. **Ja sinhronizācija neizdodas** (Azure nav pieejams, nepareiza atslēga, pārāk maz datu), paliek pēdējie labie dati; administrators redz kļūdu un brīdinājumu, ja dati vecāki par 3 dienām.

### Kāpēc fails, nevis datubāze vai atmiņa
Statisku failu pasniedz tīmekļa serveris vai CDN bez PHP un datubāzes vaicājumiem, tas pārdzīvo restartus un kalpo kā "pēdējā labā" kopija. ~150 KB JSON `wp_options` tabulā palēninātu lapas, bet object cache (Redis) var nebūt un tiek iztīrīts. Datubāzē glabājas tikai metadati (`sig_tr_state`: ETag, laiki, kļūda; bez autoload).

### Dienu tipi
Skolēnu brīvdienas ievada Azure plānotājā; tās nonāk `meta.holidays` un nosaka gan GTFS reisu "Skolas dienās / Brīvdienās" klasifikāciju, gan šodienas dienas veidu modulī.

## Drošība
Spraudnis paredzēts pašvaldības vietnei, tāpēc veidots ar minimālu uzbrukuma virsmu.

| Joma | Risinājums |
|---|---|
| Publiskie galapunkti | **Nav.** Nav AJAX, REST vai formu apmeklētājiem. Īskods nepieņem atribūtus. |
| Lietotāja ievade | Tikai admin iestatījumi: `manage_options`, Settings API, `sanitize_callback` ar baltajiem sarakstiem (https flīžu URL ar `{z}{x}{y}`, API adrese tikai `https://resursdators[:ports]`, atslēga `[A-Za-z0-9_-]{20,200}`). |
| Admin darbības | `admin-post.php` + `current_user_can` + `check_admin_referer` (nonce) + laika ierobežojums 1 min + slēdzene pret vienlaicīgām sinhronizācijām. |
| Izvade PHP | Viss caur `esc_html`, `esc_attr`, `esc_url`, `esc_textarea`. Rezultātu paziņojumi no baltā saraksta, nevis no URL. |
| API pieprasījums | Tikai `https`, `wp_safe_remote_get` (`reject_unsafe_urls` - nav pieprasījumu uz iekšējiem IP), `redirection = 0`, TLS pārbaude, 10 MB limits, 30 s taimauts. |
| API atslēga | Ieteicams `wp-config.php` konstante (nav datubāzē). Rezerves variants - atsevišķa opcija bez autoload; admin formā netiek atkārtoti rādīta. |
| Saņemtie dati | Pārrakstīti tikai zināmi lauki ar pārbaudītu formātu (laiki, maskas, https saites, koordinātas, polyline rakstzīmes), nezināmie izmesti; minimālā apjoma pārbaude. |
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
img-src 'self' data: https://tile.openstreetmap.org;   (vai jūsu flīžu serviss)
connect-src 'self' https://sigtr-api.azurewebsites.net;   (tikai, ja ieslēgts "Ceļš līdz pieturai")
```
Funkcijai "Mana atrašanās vieta" vietne nedrīkst aizliegt ģeolokāciju: ja tiek sūtīta `Permissions-Policy` galvene, tajā jābūt `geolocation=(self)`.

`style-src 'unsafe-inline'` vajadzīgs, jo modulis un Leaflet izmanto `style` atribūtus. Lai to noņemtu, inline stili jāpārceļ uz klasēm.

### Pirms publicēšanas
- [ ] Neatkarīga koda pārbaude: [Plugin Check](https://wordpress.org/plugins/plugin-check/), PHPCS ar `WordPress` standartu, WPScan.
- [ ] Leaflet lokāla kopija `assets/vendor/leaflet.js` (no https://leafletjs.com/download.html, versija 1.9.4), lai nebūtu atkarības no CDN.
- [ ] Produkcijas flīžu serviss (OSM bezmaksas flīzes nav paredzētas lielai noslodzei).
- [ ] Skolēnu brīvdienu periodi ievadīti Azure plānotājā.
- [ ] Azure API "Access restrictions" atļauj tikai sigulda.lv servera IP.
- [ ] `geo.sigulda.lv` koordinātu izmantošana saskaņota (sk. galveno README, 8. sadaļu).

## Izstrāde
- Moduļa pirmkods ir repozitorija `src/`. Pēc izmaiņām: `python3 build/make_js.py && python3 build/make_css.py`.

## Testi
```bash
php tests/test-sync.php               # sinhronizācija, kļūdu gadījumi, sanitizācija (24 pārbaudes)
python3 tests/test_frontend.py        # modulis pārlūkā + XSS un citas izcelsmes testi (Playwright)
```
Testi pārbauda:
- nedroši iestatījumi (http, lietotājvārds URL, ceļš/vaicājums, nederīga atslēga) tiek noraidīti,
- pieprasījums: pareizs galapunkts, atslēga galvenē, bez pāradresācijām, TLS, izmēra limits, `If-None-Match` → `304`,
- ļaunprātīgi lauki (`javascript:` saites, nederīgi laiki un polyline, nezināmi lauki) netiek saglabāti,
- 401, ne-JSON, tīkla kļūda vai pārāk maz datu nepārraksta labos datus; paralēla sinhronizācija tiek bloķēta,
- pārlūkā: ļaunprātīgi dati (`<script>`, `onerror`, `javascript:`) netiek izpildīti, datu URL no cita domēna netiek ielādēts.
