# Siguldas novada sabiedriskais transports - tehniskā specifikācija

Interaktīvs sabiedriskā transporta un skolēnu autobusu saraksts ar karti sadaļai
[sigulda.lv › Sabiedrība › Satiksme › Sabiedriskais transports](https://sigulda.lv/sabiedriba/satiksme/).

- **Strādājošs prototips:** https://kristapsps.github.io/wheelsonthebus-sigulda/
- **Statuss:** funkcionāls prototips ar reāliem datiem. Dokuments paredzēts programmētājam, kurš to ievieš sigulda.lv.
- **Datu stāvoklis:** ielasīti 01.12.2026. VTU saraksts spēkā no 07.12.2026, skolēnu autobusi 2026./27. m.g.
- **Produkcijas arhitektūra (02.12.2026):** Azure serviss ([`azure-service/`](azure-service/)) = API + skolēnu reisu plānotājs + ikdienas GTFS imports;
  WordPress spraudnis ([`wordpress-plugin/`](wordpress-plugin/)) ielasa API reizi diennaktī un kešo `data.json` failā.

---

## 1. Mērķis un lietotāji

**Problēma.** Šobrīd sigulda.lv sarakstus publicē kā ~27 atsevišķus PDF failus. Iedzīvotājam ir grūti atbildēt uz vienkāršiem jautājumiem: *"Kad nākamais autobuss no manas pieturas?"*, *"Kurš autobuss iet no A uz B?"*, *"Kur atrodas pietura?"*.

**Risinājums.** Viens interaktīvs modulis, kas apvieno:
1. **Sabiedrisko transportu** - 17 SIA "VTU Valmiera" maršruti Siguldas novadā.
2. **Pašvaldības skolēnu autobusus** - 39 maršruti (Allaži, Inčukalns, Krimulda, Lēdurga, Mālpils).
3. **Karti** ar pieturām un maršrutu līnijām.

**Lietotāji.** Iedzīvotāji (arī vecāki ar skolēniem), tūristi (Turaida, Krimulda), pašvaldības darbinieki. Liela daļa lietošanas būs **mobilajā tālrunī**.

---

## 2. Funkcionalitāte

### 2.1. Augšējais panelis "Brauciena plānotājs un maršrutu filtri"
| Elements | Uzvedība |
|---|---|
| Statusa birka | Rāda dienu režīmu un laiku, piem. "Darba dienas · tagad, plkst. 14:05" vai "Brīvdienas · no plkst. 08:00". |
| **Laiks + Tagad** | Lauks "Laiks" (HH:MM) - pret to tiek rādīti nākamie reisi, A-B un pieturu logi. "Tagad" atgriež pulksteņa laiku (atjaunojas ik 30 s). Paša izvēlētais laiks netiek pārrakstīts. Izvēloties dienas veidu, kas nav šodiena (piem., brīvdienas darba dienā), laiks automātiski kļūst 05:00, lai redzami visi dienas reisi. Šodienas dienas veidu nosaka pēc nedēļas dienas un `meta.holidays`. |
| **No pieturas / Uz pieturu** | Izvēlnes ar visām aktīvā režīma pieturām (alfabētiski, `localeCompare('lv')`). Izvēloties abas, saraksts filtrējas līdz maršrutiem, kas iet no A uz B **šajā secībā**. |
| ⇄ | Samaina A un B. |
| Notīrīt | Atiestata meklēšanu, dienu, kategoriju, apgabalu un A-B. |
| A-B kopsavilkums | Rāda 3 tuvākos reisus pēc pašreizējā laika: "**14:10**–14:35 (Nr. 6255)". |
| Meklēšana | Meklē maršruta numurā, nosaukumā, pieturās, apgabalā un skolā. Nejūtīga pret diakritiskajām zīmēm ("kakiskalns" atrod "Kaķīškalns"). |
| Dienu filtrs | Visas dienas / Darba dienas (Pr–Pk) / Brīvdienas (S–Sv) / Skolēnu brīvdienas. Loģika 4.2. sadaļā. |
| Kategorijas (tikai sabiedriskajam transportam) | Visi VTU / Pilsēta / Pagasti / Rīga un reģions / Skolas dienu reisi. |

### 2.2. Kreisā kolonna "Pieejamie maršruti"
- **Režīmu pārslēdzējs:** `Sabiedriskais transports (17)` | `Skolēnu autobusi (39)`. Pārslēdzot, tiek atiestatīts maršruts, A-B un apgabals.
- **Skolēnu režīmā** parādās apgabalu filtrs: Visi / Allaži / Inčukalns / Krimulda / Lēdurga / Mālpils (ar skaitu).
- **Maršruta kartīte:** numurs, kategorija vai apgabals, nosaukums, skola (skolēnu režīmā) un **nākamā atiešana** ("● 14:10") vai "Pēc 21:10 vairs nav reisu".
- Krāsas: oranža - kursē visu gadu, zaļa (`--sig-school`) - tikai skolas dienās vai skolēnu autobuss. *(Atvērts jautājums, sk. 9. sadaļu.)*

### 2.3. Maršruta panelis
- Galvene: numurs, pārvadātājs + datu avots, nosaukums, piezīme, saite uz oficiālo PDF.
- **Virzienu cilnes** (ja ir vairāki): piem. "Siguldas AO → Rīgas SAO" / "Rīgas SAO → Siguldas AO". Loka maršrutiem: "Siguldas AO → Laurenči → Siguldas AO".
- **Reisu "čipi":** atiešanas laiks + dienas ("Pr–Pk", "Katru dienu", "S, Sv", "Skolas d."). Pagājušie reisi ir pabalēti. Pēc noklusējuma izvēlēts nākamais reiss.
- **Reisa laika josla:** visas pieturas ar laikiem. Svītra, ja reiss pieturā neapstājas, pelēks laiks, ja aptuvens (`15:--`), "··", ja avotā nav norādīts. Klikšķis uz pieturas iestata to kā "No", otrs klikšķis kā "Uz". Saite **"Kartē ›"** pietuvina karti pieturai un atver tās logu.
- **Pilnā laiku tabula:** pieturas × reisi, pirmā kolonna fiksēta (`position: sticky`), horizontāla ritināšana.
- **Drukāt** - `window.print()` ar drukas stiliem (paslēpj filtrus, karti, sānjoslu).

### 2.4. Karte
- **Leaflet 1.9.4**, OpenStreetMap flīzes ar pieklusinātu filtru, lai atbilstu zīmolam.
- Slāņi: **Izvēlētais maršruts** (līnija + pieturas, auto-iekadrēšana) / **Viss tīkls** (visas aktīvā režīma pieturas un līnijas, izvēlētais maršruts izcelts).
- Pieturas marķieris: `circleMarker`, oranžs (sabiedriskais) vai zaļš (skolēnu), galapunkti lielāki un aizpildīti, izlaistās pieturas caurspīdīgas.
- **Pieturas logs (popup):** pieturas nosaukums un **visi maršruti abos režīmos**, kas iet caur šo pieturu, sagrupēti "Sabiedriskais transports" / "Skolēnu autobusi". Katram: virziens, nākamie 3 laiki (vai "Pirmais reiss: 07:10") un poga **Atvērt**, kas atver maršrutu un vajadzības gadījumā pārslēdz režīmu.
- Saite "Skolēnu autobusi reāllaikā ↗" uz geo.sigulda.lv (GPS).
- Pēc lietotāja lēmuma noņemtas pogas "Iekadrēt maršrutu" un "Tuvākā pietura".
- **Ceļa līnijas:** maršruts tiek zīmēts pa ceļiem no `dir.shapes` (Google polyline). Avoti: ATD GTFS `shapes.txt` (33 virzieni), OSM maršrutēšana caur pieturām (44 virzieni: 3117, 5624, GTFS varianti bez `shape_id`, skolēnu autobusi), turpmāk - plānotājs (Azure Maps). Ja līnijas nav, zīmē taisnes.
- **Mana atrašanās vieta:** pārlūka ģeolokācija → 5 tuvākās aktīvā režīma pieturas ar attālumu, gājiena laiku (~80 m/min), nākamajiem 3 reisiem, "Kartē" un "Braukt no šejienes" (aizpilda "No pieturas"). Koordinātas netiek sūtītas uz serveri. Vajadzīgs HTTPS.

### 2.5. Mobilais skats (≤ 960 px)
- Lipīgs pārslēdzējs **Saraksts | Karte**: saraksts rāda sānjoslu + paneli, karte rāda tikai karti (`invalidateSize()` pēc parādīšanas).
- Plānotāja režģis sakrīt vienā kolonnā (≤ 680 px).

### 2.6. Prototipa josla (ievietojot sigulda.lv - NOŅEMT)
Melnā josla augšā (Datora skats / Mobilais skats / Tikai modulis), sigulda.lv galvene, varoņjosla un kājene ir tikai demonstrācijai. **Ievietojot reālajā lapā, saglabā tikai `<section id="sigulda-transport-app">`, stilu bloku un skriptus.**

---

## 3. Arhitektūra

```
index.html                gatavais prototips (viens fails, ~205 KB)
src/app.js                moduļa loģika (vanilla JS, bez ietvara, IIFE)
src/extra.css             papildu stili + iebūvēti Leaflet pamatstili
src/map_panel.html        kartes paneļa HTML
src/footer.html           kājene + skriptu ielāde
data/data.json            apvienotie dati, ko izmanto app.js (~145 KB, ar ceļu līnijām)
data/gtfs_shapes.txt      ATD shapes.txt izvilkums: numurs|djb2(stop_id virkne)|polyline (DP 12 m)
data/route_shapes.txt     OSM maršrutētas līnijas virzieniem bez GTFS shape: id#virziens|garums_m|polyline
data/pieturas_bez_koordinatam.csv  pieturas bez koordinātām (tools/missing_stops.py)
azure-service/            API + plānotājs + GTFS imports (produkcijas datu avots)
wordpress-plugin/         WordPress spraudnis (modulis + sinhronizācija ar API)
data/gtfs_*.txt           ATD GTFS izvilkums (Siguldas VTU maršruti)
data/school_*.txt/json    skolēnu autobusu dati
tools/school_pdf.py       skolēnu autobusi no PDF (manuāli ievadīti) → school_final.json
tools/build_data.py       GTFS + PDF + skolēnu dati → data.json
```

**Atkārtota datu būve:** `cd tools && python3 school_pdf.py && python3 build_data.py` (Python 3, tikai standarta bibliotēka). Pārbaudīts: no repozitorija datiem tiek uzbūvēts identisks `data.json`.

**Principi:**
- **Autonoms modulis.** Visas klases ar prefiksu `.sig-tr-*`, CSS mainīgie `--sig-*`, JS iekš IIFE, nekādu globālo mainīgo (izņemot `window.L` no Leaflet). Nedrīkst konfliktēt ar sigulda.lv stiliem.
- **Bez ietvara.** Vanilla JS, renderēšana ar `innerHTML` no masīviem. Visas ārējās virknes tiek drošinātas ar `esc()`.
- **Stāvoklis** vienā objektā `S` (`mode, area, day, cat, q, from, to, ref, live, autoEarly, route, dir, trip, view, layer`). Katra izmaiņa izsauc `render()`, kas pārzīmē sarakstu, paneli, A-B un karti.
- **Ārējās atkarības:** Leaflet 1.9.4 (cdnjs), OSM flīzes, Google Fonts Inter. Leaflet CSS ir iebūvēts, lai nebūtu vēl viena ārēja faila.

---

## 4. Datu modelis

### 4.1. `data.json`
```jsonc
{
  "public": [Route],   // 17 VTU maršruti
  "school": [Route],   // 39 skolēnu autobusu maršruti
  "stops":  [Stop],    // 238 apvienotas pieturas kartei
  "meta":   { "holidays": [["2026-12-22","2027-01-03"]] } // skolēnu brīvdienas (no Azure plānotāja)
}
```

**Route**
```jsonc
{
  "id": "3113",                 // unikāls; skolēniem "S-Krimulda-5B"
  "num": "3113",                // rādāmais numurs
  "name": "Sigulda–Kaķīškalns–Institūts–Sigulda",
  "kind": "public" | "school",
  "cat": "city" | "parish" | "regional" | "school",
  "area": "Krimulda",           // tikai skolēniem
  "school": "Krimuldas vidusskola", // tikai skolēniem
  "pdf": "https://sigulda.lv/media/uploads/...pdf",
  "src": "ATD GTFS" | "sigulda.lv PDF" | "sigulda.lv PDF 2026./27.",
  "note": "Saraksts spēkā no 07.12.2026.",
  "dirs": [Direction]
}
```

**Direction** - vienam virzienam apvienoti visi varianti (sk. 5.2.)
```jsonc
{
  "name": "Siguldas AO → Rīgas SAO",
  "stops":  ["Siguldas AO", "Sigulda", ...],  // rādāmie nosaukumi
  "sid":    [0, 14, ...],                     // Stop.id vai null (nav koordinātu)
  "coords": [[57.15351, 24.85465], ...],      // [lat, lng] vai null
  "trips":  [Trip],
  "shapes": ["cwy{IwmuvCQsC..."],              // (neobligāts) ceļa līnijas, Google polyline 1e5
  "shp":    "gtfs" | "osrm" | "azuremaps" | "manual"  // līnijas avots
}
```

**Trip**
```jsonc
{
  "d": "X" | "S" | "H",   // X parasts, S tikai skolas dienās, H tikai skolēnu brīvdienās
  "m": "12345",           // nedēļas dienas: 1=Pr ... 7=Sv
  "from": "20270501",     // (neobligāts) sezonāls reiss, spēkā no datuma
  "lbl": "Pr–Ce",         // (neobligāts) rādāmais dienu nosaukums skolēniem
  "p": true,              // (neobligāts) daļēji vai aptuveni laiki
  "t": ["07:10", null, "15:--", ...] // laiks katrai pieturai, garums = stops.length
}
```
Laika vērtības: `"HH:MM"` precīzs · `"HH:--"` aptuvens (zināma tikai stunda) · `null` neapstājas vai nav norādīts. **Aptuvenos laikus neizmanto** nākamā reisa, A-B un pieturas loga aprēķinos (funkcija `ex()`).

**Stop**
```jsonc
{ "id": 0, "n": "Siguldas AO", "la": 57.15351, "lo": 24.85465, "k": "ps" } // k: p=sabiedriskais, s=skolēnu
```

### 4.2. Dienu loģika (`dayOk`)
| Filtrs | Rāda reisu, ja |
|---|---|
| Visas dienas | vienmēr |
| Darba dienas | `d != 'H'` un `m` satur 1–5 |
| Brīvdienas | `m` satur 6 vai 7 |
| Skolēnu brīvdienas | `d != 'S'` un `m` satur 1–5 |

**Ierobežojums:** prototips **nezina kalendāru**. Tas nezina, vai šodien ir skolas diena, brīvdiena vai svētki, un pēc noklusējuma rāda "Visas dienas". Sk. 7.2.

---

## 5. Datu avoti un apstrāde

### 5.1. Avoti
| Dati | Avots | Formāts | Atjaunošana |
|---|---|---|---|
| VTU maršruti (15 no 17) + pieturu koordinātas | [ATD GTFS](https://data.gov.lv/dati/lv/dataset/atd-gtfs) - `https://www.atd.lv/sites/default/files/GTFS/gtfs-latvia-lv.zip` | GTFS ZIP (~29 MB) | ATD atjauno ik dienu |
| VTU 3117, 5624 | [sigulda.lv PDF](https://sigulda.lv/sabiedriba/satiksme/sabiedriskais-transports-2/) | PDF, manuāli | nav GTFS, jāpieprasa ATD/VTU |
| Skolēnu autobusi | [sigulda.lv 2026./27. m.g. PDF](https://sigulda.lv/sabiedriba/satiksme/skolenu-autobusu-marsruti/) (5 faili) | PDF, manuāli ievadīts `tools/school_pdf.py` | 1× gadā vai pēc izmaiņām |
| Skolēnu pieturu koordinātas | [geo.sigulda.lv/marsruti](https://geo.sigulda.lv/marsruti/) (autors Igors Liberts) | iebūvēts lietotnes JS | **jāsaskaņo** (sk. 8.) |
| Fona karte | © OpenStreetMap | flīzes | - |

### 5.2. GTFS apstrāde (`build_data.py`)
1. `routes.txt`: atlasa `route_short_name` ∈ {3111, 3112, 3113, 5087, 5591, 5607, 5610, 5612, 6251, 6255, 6261, 6321, 6645, 6876, 7175} (aģentūras 22 un 62 = VTU Valmiera).
2. `trips.txt` + `calendar.txt` + `calendar_dates.txt`: ņem servisus ar `end_date ≥ 20261207` (izslēdz vecos līdz 06.12.).
3. **Dienu tips:** maska no `calendar.txt`. `start_date=20270315` + daudz `calendar_dates` pievienojumu → **S** (skolas dienas); `start_date=20261221` → **H** (skolēnu brīvdienas); pārējie → **X**. *Šī heiristika der konkrētajam izvilkumam. Produkcijā jāaprēķina pēc `calendar_dates` (sk. 7.1.).*
4. `stop_times.txt`: reisi sagrupēti pēc pieturu secības (pattern).
5. **Virzienu apvienošana:** patterni ar vienādu nosaukumu ("Pirmā → Pēdējā" vai lokiem "Pirmā → Tālākā → Pēdējā") tiek apvienoti ar **LCS saplūdināšanu**, lai iegūtu vienu pieturu secību. Reisi, kas kādu pieturu izlaiž, saņem `null`.
6. **Pieturu klasterēšana kartei:** vienāds normalizēts nosaukums un attālums < 450 m → viena kartes pietura (abas ceļa puses apvieno). Tas ļauj pieturas logā rādīt visus maršrutus abos režīmos.

### 5.3. Skolēnu autobusi (`school_pdf.py`)
- PDF tabulas ievadītas manuāli: apgabals, nr., skola, dienu maska, pieturas ar laikiem un koordinātu atsauci.
- Koordinātas: `g<id>` = geo.sigulda.lv pietura, `t<id>` = GTFS pietura, `None` = nav zināmas (galvenokārt privātmājas). **282 no 342** pieturām ir koordinātas.
- Divdaļīgi PDF reisi (Krimulda Nr.1, Nr.2) sadalīti kā 1/1A, 2/2A.

---

## 6. Dizains

- **Fonts:** Inter 400/500/600/700.
- **Krāsas (`:root`):** `--sig-brown #463229` (teksts), `--sig-muted #6e5f58`, `--sig-sand #f5f2ed` (fons), `--sig-border #e6dfd7`, `--sig-orange #f36613` (akcents, sabiedriskais), `--sig-school #1f6f64` (skolēnu), `--sig-amber-*` (brīdinājumi), `--sig-green-*` (nākamais reiss).
- **Formas:** paneļi 18 px rādiuss, kartītes 13 px, pogas un birkas pilnībā noapaļotas. Ēnas `--sig-shadow-sm/md`. Pāreja `180ms cubic-bezier(0.22,1,0.36,1)`.
- **Skaitļi:** `font-variant-numeric: tabular-nums` visiem laikiem.
- **Lūzumpunkti:** 1080 px (plānotājs 4 kolonnās), 960 px (1 kolonna + mobilais pārslēdzējs), 680 px (plānotājs 1 kolonnā).
- Logo: oficiālais `sigulda.lv/media/logo/logo.svg`, prototipā iebūvēts kā data URI.

---

## 7. Ieviešana produkcijā - uzdevumi programmētājam

### 7.0. Gatavie komponenti
- [`azure-service/`](azure-service/) - PHP serviss Azure App Service: lasīšanas API (`openapi.yaml`), skolēnu reisu plānotājs darbiniekiem (Entra ID), ikdienas ATD GTFS imports ar ceļu līnijām, MySQL. Galvenais datu avots. Apraksts, kešošanas lēmums, drošība un izvietošanas soļi: [`azure-service/README.md`](azure-service/README.md).
- [`wordpress-plugin/`](wordpress-plugin/) - spraudnis v2.0: modulis + ikdienas sinhronizācija ar Azure API (ETag/304), lokālais kešs uploads mapē, pēdējo labo datu saglabāšana. [`wordpress-plugin/README.md`](wordpress-plugin/README.md).
- [`data/pieturas_bez_koordinatam.csv`](data/pieturas_bez_koordinatam.csv) - 45 pieturas bez koordinātām (maršruti, laiki, kaimiņpieturas, tukšas lat/lng kolonnas). Plānotājā ir tas pats saraksts ar CSV lejupielādi/augšupielādi.

Ar šiem komponentiem 7.1. punkti 1, 2 (ar brīvdienu kalendāru plānotājā), 3 (iestatījums), 4 un 6 ir izpildīti; 5. punktu atrisina plānotājs.

### 7.1. Obligāti
1. **Automātiska datu atjaunošana.** Servera darbs (cron, 1× dienā ~04:00) lejupielādē ATD GTFS ZIP, atlasa Siguldas maršrutus un ģenerē `data.json`. Loģika jau ir `tools/build_data.py`, tā jāpielāgo darbam ar pilnu GTFS ZIP, nevis izvilkumu. `data.json` jāielādē ar `fetch()`, nevis jāiebūvē HTML.
2. **Pareiza dienu klasifikācija no `calendar_dates`.** Jāaizstāj 5.2. 3. punkta heiristika: skolas dienas = serviss nekursē skolēnu brīvdienu periodos. Vēl labāk: aprēķināt konkrētos **datumus**, kuros reiss kursē, un lietotnē rādīt "šodien / rīt kursē".
3. **Flīžu serviss.** OSM bezmaksas flīzes nav paredzētas pašvaldības portāla noslodzei ([politika](https://operations.osmfoundation.org/policies/tiles/)). Varianti: pašvaldības GIS fons, MapTiler vai Stadia (domēna autentifikācija), vai savs flīžu serveris. Maiņa ir vienā rindā: `L.tileLayer(...)` iekš `initMap()`.
4. **Noņemt prototipa joslu, galveni un kājeni** (2.6.). Moduli ievieto sigulda.lv lapas satura zonā.
5. **Skolēnu datu saskaņošana un uzturēšana.** Vienoties ar pašvaldības izglītības nodaļu un GIS par vienu avotu. Ideāli: geo.sigulda.lv datus publicēt kā JSON vai GeoJSON, ko izmanto gan karte, gan šis modulis.
6. **Iztīrīt atlikušo kodu:** `favs`, `toggleFav`, `data-fav` apstrāde (funkcija noņemta no UI), kā arī `.sig-tr-fav-btn` un `.sig-tr-time-btn` stili.

### 7.2. Ieteicami
- Noklusējuma dienu filtrs pēc **šodienas** (darba diena / brīvdiena / skolēnu brīvdienas pēc IZM kalendāra).
- URL stāvoklis (`#3113`, `#S-Krimulda-5B`), lai varētu dalīties ar saiti uz konkrētu maršrutu.
- Maršrutu līnijas pa ceļiem no GTFS `shapes.txt` (prototipā taisnas līnijas starp pieturām).
- Pārvadātāja paziņojumi un izmaiņas (banera vieta pie maršruta).
- GPS reāllaikā no geo.sigulda.lv / Navirec (pašvaldībai jau eksistē).
- Sigulda.lv mobilās lietotnes integrācija ar to pašu `data.json`.

### 7.3. Pieejamība (WCAG 2.1 AA)
- Pašlaik: semantiskas pogas, `aria-label` galvenajiem elementiem, kartītes ar `tabindex` un Enter.
- Jāpapildina: fokusa stāvokļi visām pogām, `aria-pressed` / `aria-selected` pārslēdzējiem, kontrasta pārbaude pelēkajiem tekstiem (`--sig-muted` uz `--sig-sand`), `aria-live` A-B kopsavilkumam. Kartei teksta alternatīva jau ir: pieturu saraksts laika joslā.

### 7.4. Veiktspēja
- Pašlaik ~205 KB HTML (dati iebūvēti). Ar atsevišķu `data.json` + gzip: ~25 KB dati.
- Leaflet ielādēt ar `defer`. Karti inicializēt tikai tad, kad panelis redzams (`IntersectionObserver`), īpaši mobilajā.

---

## 8. Juridiski un saskaņojumi
- **ATD GTFS:** atvērtie dati (data.gov.lv), jānorāda avots.
- **OpenStreetMap:** atribūcija "© OpenStreetMap" kartē (jau ir).
- **geo.sigulda.lv koordinātas:** ņemtas no publiski pieejamas lietotnes. **Pirms publicēšanas jāsaskaņo** ar autoru vai pašvaldības GIS.
- **Privātmāju pieturas** (piem. "Dreimaņi (mājas)"): nosaukumi ir publicēti oficiālajos PDF. To koordinātas netika minētas vai meklētas. Pirms tās liek kartē, jāsaskaņo ar pašvaldību.

---

## 9. Zināmās datu problēmas un atvērtie jautājumi
| # | Problēma | Darbība |
|---|---|---|
| 1 | Maršruti 3117 un 5624 nav ATD GTFS | Pieprasīt VTU/ATD. Pagaidām laiki no PDF, "Anšpēteri" bez koordinātām. |
| 2 | Mālpils 1A: "Admiņu dīķis 08:20" ir pēc pieturas ar 08:25 | Pārbaudīt ar Mālpils vidusskolu. |
| 3 | Lēdurga: reisiem 14:20 un 15:13 PDF nav norādītas dienas (iespējams, piektdiena) | Pārbaudīt ar Lēdurgas skolu. Pagaidām "Pr–Pk" ar piezīmi. |
| 4 | Krimuldas Mūzikas un mākslas skolai nav koordinātu | Iegūt adresi. |
| 5 | 45 pieturām (60 vietās maršrutos) nav koordinātu | Aizpildīt `data/pieturas_bez_koordinatam.csv` vai plānotājā (klikšķis kartē). |
| 6 | Daudzi pēcpusdienas skolēnu laiki ir aptuveni (`15:--`) | Tā ir avotā ("mājās brauc jauktā secībā"). Lapā tie rādīti pelēki ar paskaidrojumu. |
| 7 | **Krāsu nozīme:** zaļu VTU maršrutu (tikai skolas dienās) var sajaukt ar skolēnu autobusu | Ieteikums: visus VTU rādīt oranžus ar birku "Tikai skolas dienās", zaļo atstāt tikai pašvaldības skolēnu autobusiem. Gaida lēmumu. |
| 8 | Sezonāli 3112 reisi (no 01.05.2027) apzīmēti ar "*" | Produkcijā rādīt tikai spēkā esošos (sk. 7.1. 2. punktu). |

---

## 10. Pieņemšanas kritēriji
- [ ] Modulis ievietots sigulda.lv bez stilu konfliktiem ar pārējo lapu (pārbaudīt galveni, kājeni, izvēlni).
- [ ] Dati atjaunojas automātiski no ATD GTFS, `data.json` nav vecāks par 48 h.
- [ ] Visi 17 VTU un 39 skolēnu maršruti atveras, laiki sakrīt ar oficiālajiem avotiem (pārbaudīt vismaz 10 izlases reisus).
- [ ] A-B plānotājs: "Siguldas AO → Rīgas SAO" rāda pareizus tuvākos reisus.
- [ ] Pieturas logs kartē rāda visus maršrutus abos režīmos, un "Atvērt" atver pareizo maršrutu un virzienu.
- [ ] Mobilais skats (375 px): nav horizontālas ritināšanas, Saraksts/Karte pārslēdzas, karte pārzīmējas pareizi.
- [ ] Fona karte ielādējas no produkcijas flīžu servisa.
- [ ] Konsolē nav kļūdu, Lighthouse Accessibility ≥ 90.
- [ ] Drukas skats rāda maršruta laika joslu bez filtriem un kartes.

---

## 11. Kontakti un avotu saites
- Pārvadātājs: SIA "VTU Valmiera", tālr. 80700030, [vtu-valmiera.lv](https://vtu-valmiera.lv/)
- Sarakstu portāls: [1188.lv](https://www.1188.lv/satiksme/pilsetas/sigulda)
- Atvērtie dati: [ATD GTFS](https://data.gov.lv/dati/lv/dataset/atd-gtfs) · [ATD pieturvietas](https://data.gov.lv/dati/eng/dataset/pieturvietas)
- Skolēnu autobusi reāllaikā: [geo.sigulda.lv/marsruti](https://geo.sigulda.lv/marsruti/)
