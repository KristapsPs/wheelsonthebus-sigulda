# Sigulda Transports - Azure serviss (API + skolēnu reisu plānotājs)

Šis serviss ir **galvenais datu avots** sabiedriskā transporta un skolēnu autobusu modulim sigulda.lv.
WordPress spraudnis tikai ielasa gatavus datus reizi diennaktī un tos kešo.

```
 ATD GTFS (data.gov.lv) ──03:10──► [sigtr-api]  WebJob: bin/import-gtfs.php ─┐
                                                                             ▼
 Darbinieki (Entra ID) ──► [sigtr-admin]  plānotājs ──────────► Azure Database for MySQL
                                                                             │ network_cache (gatava atbilde + ETag)
 sigulda.lv (WordPress) ──03:40, X-Api-Key, If-None-Match──► [sigtr-api] /api/v1/network
        └─► uploads/sigulda-transports/data.json ──► apmeklētāja pārlūks (statisks fails)
```

- **Valoda:** PHP 8.2+, bez composer atkarībām (mazāk piegādes ķēdes risku). Paplašinājumi: pdo_mysql, zip, curl, mbstring, intl (ieteicams).
- **Datubāze:** Azure Database for MySQL Flexible Server 8.0 (`db/schema.mysql.sql`). Testos un lokāli - SQLite.
- **Divas App Service lietotnes no viena koda** (`APP_ROLE`): `sigtr-api` (publisks, ar API atslēgu) un `sigtr-admin` (plānotājs aiz Microsoft Entra ID). Abas izmanto vienu datubāzi.

## 1. API galapunkti

Pilns līgums: [`openapi.yaml`](openapi.yaml). Visiem `/api/v1/*` vajadzīga galvene `X-Api-Key`.

| Galapunkts | Nozīme |
|---|---|
| `GET /api/v1/network` | Viss moduļa saturs vienā atbildē (tas pats formāts, ko lieto pārlūka modulis). ETag + `If-None-Match` → `304`. **Šo izmanto WordPress.** |
| `GET /api/v1/meta` | Datu versija, ETag, skaiti, skolēnu brīvdienas, GTFS importa laiks |
| `GET /api/v1/routes?kind=public\|school` | Maršrutu saraksts (bez reisiem) |
| `GET /api/v1/routes/{id}` | Viens maršruts: virzieni, pieturas, reisi, ceļa līnijas |
| `GET /api/v1/stops` | Kartes pieturas |
| `GET /api/v1/stops/nearest?lat&lng&limit&kind` | Tuvākās pieturas (atrašanās vieta netiek žurnālēta) |
| `GET /api/v1/departures?stop&date&from&limit` | Atiešanas laiki pieturā konkrētā datumā (dienas veids no datuma un brīvdienām) |
| `GET /api/v1/walk?from=lat,lng&to=lat,lng` | Kājāmgājēja ceļš pa ielām līdz pieturai (Azure Maps, `walking`). **Vienīgais galapunkts, ko izsauc apmeklētāja pārlūks:** bez atslēgas, bet tikai no `PUBLIC_ORIGINS`, abi punkti novadā, līdz 3 km, limits 30 pieprasījumi / 10 min uz IP un 5000 dienā kopā. Koordinātas netiek žurnālētas vai saglabātas. |
| `GET /healthz` | Veselības pārbaude (bez atslēgas) |

### Datu mainīgie (`/api/v1/network`)

| Lauks | Tips | Nozīme |
|---|---|---|
| `public[]`, `school[]` | Route | Maršruti. `id` = GTFS numurs vai plānotāja kods `S-Teritorija-Nr` |
| `route.kind` / `cat` | `public\|school` / `city\|parish\|regional\|school` | Veids un kategorija |
| `route.area`, `school` | teksts | Tikai skolēnu maršrutiem |
| `dir.stops[]` | teksts | Pieturu nosaukumi secībā |
| `dir.coords[]` | `[lat,lng]` vai `null` | `null` = pieturai nav koordinātu (netiek rādīta kartē) |
| `dir.sid[]` | int vai `null` | Kartes pieturas ID (`stops[].id`) |
| `dir.shapes[]` | Google polyline (1e5) | Ceļa līnija kartē. Avots `dir.shp`: `gtfs`, `azuremaps`, `osrm`, `manual` |
| `trip.d` | `X\|S\|H` | X - pēc nedēļas dienām, S - tikai skolas dienās, H - tikai skolēnu brīvdienās |
| `trip.m` | `^[1-7]+$` | Nedēļas dienas (1 = pirmdiena) |
| `trip.t[]` | `HH:MM`, `HH:--` vai `null` | Laiks katrā pieturā; `HH:--` = aptuvens; `null` = neapstājas |
| `trip.lbl`, `trip.p`, `trip.from` | | Piezīme; daļējs reiss; spēkā no (GGGGMMDD) |
| `stops[]` | `{id,n,la,lo,k}` | Kartes pieturas; `k` = `p` (sabiedriskais), `s` (skolēnu) vai `ps` |
| `meta.holidays[]` | `[no, līdz]` | Skolēnu brīvdienas - modulis pēc tām nosaka šodienas dienas veidu |

## 2. Plānotājs (darbiniekiem)

`https://sigtr-admin.azurewebsites.net/admin` - pieeja tikai ar pašvaldības Microsoft kontu un tikai lietotājiem no `ADMIN_USERS`.

- **Maršruti:** jauns maršruts / labošana / dzēšana; vairāki virzieni; "Izveidot pretējo virzienu".
- **Reisu tabula:** rindas = pieturas, kolonnas = reisi. Dienu veids (skolas dienās / vienmēr / brīvdienās), nedēļas dienas, piezīme. Reisu var dublēt ar laika nobīdi (piem., +60 min).
- **Pieturas:** bibliotēka ar meklēšanu; koordinātas ievada laukos vai klikšķinot kartē. Saraksts "bez koordinātām" → CSV lejupielāde → aizpilda → CSV augšupielāde atjauno koordinātas pēc ID.
- **Ceļa līnija:** poga "Ģenerēt pa ceļiem" (Azure Maps Route Directions 2025-01-01, ja ir `AZURE_MAPS_KEY`) vai ielīmēta polyline. Bez līnijas karte zīmē taisnes.
- **Validācija serverī:** laiku formāts, pieturu esamība, https PDF saites, koordinātas Latvijas robežās. Laiku secības kļūdas (piem., PDF Mālpils 1A "Admiņu dīķis 08:20") tiek parādītas kā brīdinājums, nevis bloķētas.
- **Pēc katras saglabāšanas** API dati tiek pārbūvēti uzreiz; WordPress tos ielasa nākamajā sinhronizācijā (03:40) vai ar pogu "Sinhronizēt tagad".
- **Izmaiņu žurnāls:** kas, kad, ko mainīja.
- **Iestatījumi:** GTFS maršrutu numuri, skolēnu brīvdienu periodi, "Importēt GTFS tagad".

## 3. Kešošana - datubāzē, failā vai atmiņā?

| Vieta | Lēmums | Kāpēc |
|---|---|---|
| Azure: patiesības avots | **MySQL** | Plānotāja dati ir jārediģē, jāaudita, jādublē (Azure MySQL automātiskās rezerves kopijas). |
| Azure: API atbilde | **MySQL tabula `network_cache` (viena rinda)** | Aprēķins notiek tikai pēc importa vai izmaiņām; pieprasījums tikai nolasa rindu. App Service atmiņa nav kopīga starp instancēm un pazūd pēc restarta. |
| WordPress | **Fails `wp-content/uploads/sigulda-transports/data.json`** | Statiskais fails tiek pasniegts bez PHP (nginx/CDN), pārdzīvo restartus, ir "pēdējais labais" eksemplārs, ja Azure nav pieejams. |
| WordPress: nav ieteicams | `wp_options` / transients / object cache | ~150 KB JSON opcijās palēnina katru lapu (autoload); object cache (Redis) var nebūt un ir zaudējams; transients var izdzēst. |

Metadati (ETag, pēdējās sinhronizācijas laiks, kļūda) glabājas `wp_options` (`sig_tr_state`, bez autoload).

## 4. Drošība

- **Divas lietotnes:** `sigtr-admin` ar App Service Authentication "Require authentication" (Entra ID, "Assignment required" uzņēmuma lietotnē) - neautentificēts pieprasījums lietotni nesasniedz. Lietotne papildus pārbauda `X-MS-CLIENT-PRINCIPAL-NAME` pret `ADMIN_USERS`. `sigtr-api` lietotnē plānotājs ir izslēgts arī tad, ja kāds viltotu Easy Auth galvenes (tests to pārbauda).
- **API atslēga:** serverī glabājas tikai SHA-256 (`API_KEY_SHA256`), salīdzināšana ar `hash_equals`. Atslēgu maiņa bez pārtraukuma: pievieno jaunu jaucējvērtību, nomaina WordPress, izņem veco.
- **Tīkls:** ja kājāmgājēja ceļš (`/api/v1/walk`) ir ieslēgts, `sigtr-api` jābūt sasniedzamam no apmeklētāju pārlūkiem, tāpēc IP ierobežojumu visai lietotnei nevar likt. Pārējos galapunktus aizsargā API atslēga, `/walk` - izcelsmes pārbaude, limiti un dienas kopējais limits (izmaksu griesti). Ja `/walk` nelieto - Access restrictions: tikai sigulda.lv servera IP. Papildu aizsardzībai var likt Azure Front Door ar WAF. MySQL - privātā piekļuve (VNet) vai tikai App Service izejošās IP; TLS obligāts.
- **Noslēpumi:** Key Vault atsauces (DB parole, `APP_SECRET`, `AZURE_MAPS_KEY`); Managed Identity lietotnēm.
- **Plānotāja formas:** CSRF marķieris (HMAC ar `APP_SECRET`) + Origin pārbaude visos POST; stingrs CSP (tikai savi skripti + Leaflet ar SRI), `frame-ancestors 'none'`, `no-store`.
- **Izvade:** HTML vienmēr caur `htmlspecialchars`; dati JS redaktoram - JSON ar `JSON_HEX_*` (nevar izlauzties no `<script>`); redaktors DOM veido ar `textContent`, bez `innerHTML` ar datiem.
- **SQL:** tikai sagatavotie vaicājumi (PDO, `EMULATE_PREPARES=false`).
- **CSV:** eksportā aizsardzība pret formulu injekciju (`=`, `+`, `-`, `@`); importā tiek atjaunotas tikai koordinātas pēc ID, max 1 MB.
- **GTFS imports:** fiksēta ATD https adrese, bez pāradresācijām, izmēra limits, ZIP lasīts straumē (bez izpakošanas), `shapes.txt` - tikai vajadzīgie `shape_id`; kļūdas gadījumā paliek iepriekšējais momentuzņēmums (glabājas pēdējie 7).
- **Ko vēl jāizdara izvietojot:** Defender for App Service vai vismaz App Service žurnāli + Application Insights; MySQL rezerves kopiju glabāšana ≥ 7 dienas; plānotāja lietotāju saraksta pārskatīšana reizi ceturksnī.

## 5. Izvietošana Azure (soļi)

1. **Resursu grupa** `rg-sigtr` (reģions West Europe vai North Europe).
2. **MySQL Flexible Server** 8.0, datubāze `sigtr`, lietotājs `sigtr_app` ar tiesībām tikai uz `sigtr`. TLS obligāts.
3. **App Service plāns** (Linux, Basic B1 pietiek) un **divas lietotnes** PHP 8.3: `sigtr-api`, `sigtr-admin`. Abām:
   - Deployment: zip vai GitHub Actions ar visu `azure-service/` mapi.
   - Startup command: `sh /home/site/wwwroot/deploy/startup.sh` (nginx sakne = `public/`).
   - HTTPS Only = On, minimālais TLS 1.2, FTP = Disabled.
   - Application settings pēc `.env.example` (`APP_ROLE=api` / `APP_ROLE=admin`).
4. **`sigtr-admin` → Authentication:** Microsoft (Entra ID), "Require authentication", "HTTP 302 redirect". Entra ID uzņēmuma lietotnē "Assignment required = Yes" un piešķirt tikai plānotājiem.
5. **`sigtr-api`:** Always On = On (lai WebJob darbojas pēc grafika). Ja `/api/v1/walk` neizmanto - Access restrictions: Allow sigulda.lv servera IP, pārējiem Deny. Ja izmanto - `PUBLIC_ORIGINS=https://sigulda.lv`, `AZURE_MAPS_KEY`, `APP_SECRET` arī šajā lietotnē, un Azure Maps kontā izmaksu brīdinājums.
6. **WebJob** `sigtr-api` lietotnē: zip ar `deploy/webjob-import-gtfs/` (run.sh + settings.job), Type Triggered, grafiks `0 10 3 * * *` (WEBSITE_TIME_ZONE=Europe/Riga).
7. **Sākotnējie dati:** Kudu/SSH konsolē `php bin/seed.php` (skolēnu maršruti un 3117/5624 no esošā prototipa) un `php bin/import-gtfs.php`.
8. **API atslēga:** `php bin/new-api-key.php` → jaucējvērtība uz `API_KEY_SHA256`, atslēga uz sigulda.lv `wp-config.php` (`SIG_TR_API_KEY`).
9. **WordPress:** spraudņa iestatījumos API adrese `https://sigtr-api.azurewebsites.net` → "Sinhronizēt tagad".

Pēc izvietošanas pārbaudiet: `curl -i https://sigtr-api.../api/v1/meta` bez atslēgas → `401`; ar atslēgu → `200`; `https://sigtr-admin.../admin` inkognito logā → Microsoft pieteikšanās.

## 6. Lokāla izstrāde un testi

```bash
python3 tests/make_sample_gtfs.py              # GTFS paraugs ar ceļu līnijām
php tests/run.php                              # 56 testi: imports, API, piekļuve, CSRF, XSS, CSV
DB_DSN=sqlite:var/dev.sqlite php bin/seed.php
DB_DSN=sqlite:var/dev.sqlite php bin/import-gtfs.php tests/sample-gtfs.zip
DB_DSN=sqlite:var/dev.sqlite APP_ENV=development APP_ROLE=all DEV_USER=dev@sigulda.lv \
  APP_SECRET=$(openssl rand -hex 32) php -S 127.0.0.1:8099 -t public tests/dev-router.php
# → http://127.0.0.1:8099/admin
```

## 7. Zināmie ierobežojumi

- 44 plānotāja pieturām vēl nav koordinātu (no PDF nevarēja noteikt) - sk. sarakstu plānotājā vai `data/pieturas_bez_koordinatam.csv`.
- Skolēnu brīvdienu periodi jāievada plānotāja iestatījumos pēc IZM kalendāra (šobrīd tukši - tad GTFS S/H klasifikācija izmanto heuristiku).
- 7 ATD GTFS reisu grupām (5087, 5607, 5612, 6251 varianti) ATD datos nav `shape_id`. To līnijas ir maršrutētas pa OSM ceļiem un saglabātas iestatījumā `shape_overrides` (atslēga "numurs|virziena nosaukums"); ja ATD mainīs virziena pieturas un nosaukums mainīsies, tam virzienam būs taisnes, līdz līniju atjauno.
- Azure Maps `travelMode=driving` (autobusu režīma 2025-01-01 versijā nav); maršruts var atšķirties vietās, kur autobusi brauc citādi - tad līniju var ielīmēt manuāli.
