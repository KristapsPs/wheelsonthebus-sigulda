# Siguldas novada sabiedriskais transports - prototips

Interaktīvs sabiedriskā transporta un skolēnu autobusu saraksts ar karti sadaļai
[sigulda.lv › Sabiedrība › Satiksme](https://sigulda.lv/sabiedriba/satiksme/).

**Apskatīt:** https://kristapsps.github.io/sigulda-transports/

## Iespējas

- Pārslēdzējs **Sabiedriskais transports (17 VTU maršruti) / Skolēnu autobusi (39 maršruti)**
- Filtri pēc dienām, kategorijām un pagastiem, meklēšana, saglabātie maršruti
- Brauciena plānotājs "No pieturas → Uz pieturu" ar tuvākajiem reisiem
- Reisa laika josla un pilnā laiku tabula
- Leaflet karte: maršruta līnija, visu pieturu tīkls, pieturas logs ar visiem maršrutiem un nākamajiem laikiem, tuvākā pietura

## Datu avoti (ielasīti 01.12.2026)

| Dati | Avots |
|---|---|
| VTU maršruti (15 no 17), pieturu koordinātas | [ATD atvērtie dati, GTFS](https://data.gov.lv/dati/lv/dataset/atd-gtfs) - saraksts spēkā no 07.12.2026 |
| VTU 3117, 5624 | [sigulda.lv PDF](https://sigulda.lv/sabiedriba/satiksme/sabiedriskais-transports-2/) (nav ATD datos) |
| Skolēnu autobusi | [sigulda.lv 2026./27. m.g. grafiki](https://sigulda.lv/sabiedriba/satiksme/skolenu-autobusu-marsruti/) |
| Skolēnu pieturu koordinātas | [geo.sigulda.lv/marsruti](https://geo.sigulda.lv/marsruti/) |
| Fona karte | © OpenStreetMap |

Skolēnu autobusu laiki formā `15:--` avotā norādīti aptuveni (autobuss pie mājām brauc jauktā secībā).
Dati ir iebūvēti `index.html` un paši neatjaunojas.

## Tehniski

Viens patstāvīgs `index.html` fails. Moduļa klases ar prefiksu `sig-tr-`, kods neietekmē pārējo lapu.
Ārējās atkarības: Leaflet 1.9.4 (cdnjs), OpenStreetMap flīzes, Google Fonts (Inter).

Produkcijai ieteicams: savs flīžu serviss (OSM bezmaksas flīzes nav paredzētas lielai noslodzei)
un automātiska ATD GTFS datu atjaunošana.
