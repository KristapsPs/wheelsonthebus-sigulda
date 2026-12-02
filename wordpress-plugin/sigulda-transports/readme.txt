=== Sigulda Transports ===
Contributors: biznesakods
Tags: transport, timetable, gtfs, map, school bus
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later

Siguldas novada sabiedriskā transporta (ATD GTFS) un skolēnu autobusu saraksts ar karti. Īskods: [sigulda_transports]

== Description ==
Dati no pašvaldības Azure servisa (ATD GTFS + skolēnu reisu plānotājs), ikdienas sinhronizācija ar lokālo kešu,
brauciena plānotājs, laika izvēle, "Mana atrašanās vieta" un Leaflet karte ar maršrutiem pa ceļiem. Sīkāk: README.md repozitorijā.

== Changelog ==
= 2.0.0 =
* Dati no Azure API (ETag/304), lokālais kešs uploads mapē, pēdējo labo datu saglabāšana.
* GTFS imports un skolēnu dati pārcelti uz Azure servisu (plānotājs).
* Ceļu līnijas kartē, laika izvēle neatkarīgi no pulksteņa, tuvākās pieturas pēc atrašanās vietas.

= 1.0.0 =
* Pirmā versija (paraugs).
