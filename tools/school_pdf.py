# Skolēnu autobusi 2026./27. m.g. no oficiālajiem sigulda.lv PDF (Allaži, Inčukalns, Lēdurga, Mālpils).
# Krimulda - no geo.sigulda.lv (PDF nav iesniegts).
# Laiku pieraksts: "07:25" precīzs, "15:--" aptuvens (tikai stunda), "" nav norādīts.
# Koordinātas: "g<id>" = geo.sigulda.lv pietura, "t<id>" = ATD GTFS pietura, None = nav zināmas.
import json
import os
B = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'data') + os.sep
geo = {}
for l in open(B + 'school_stops.txt', encoding='utf-8').read().strip().split('\n'):
    i, n, t, ll = l.split('|'); geo['g' + i] = [float(x) for x in ll.split(',')]
for l in open(B + 'gtfs_stops.txt', encoding='utf-8').read().strip().split('\n'):
    i, n, ll = l.split('|'); geo['t' + i] = [float(x) for x in ll.split(',')]

PDF = {'Allaži': 'https://sigulda.lv/media/uploads/Allazu-pamatskolas-pasvaldibas-autobuss.pdf',
       'Inčukalns': 'https://sigulda.lv/media/uploads/Incukalna-pamatskola-autobuss.pdf',
       'Lēdurga': 'https://sigulda.lv/media/uploads/Ledurgas-skola-autobus-1.pdf',
       'Mālpils': 'https://sigulda.lv/media/uploads/Malpils-vidusskolas-autobuss.pdf',
       'Krimulda': 'https://sigulda.lv/media/uploads/Krimudas-vidusskolas-autobusu-saraksts_jaunais-1.pdf'}
MIX = 'Mājās autobuss brauc jauktā secībā, tāpēc daļa laiku norādīti aptuveni.'

# (apgabals, nr, skola, dienu maska, dienu nosaukums, piezīme, [(pietura, laiks, koord)])
R = [
 ('Allaži', '1', 'Allažu pamatskola', '12345', '', '', [
  ('Tumšupe', '07:25', 'g11'), ('Robiņas', '07:35', 'g13'), ('Stirnas', '07:38', 'g14'), ('Nošpēdas', '07:42', 'g15'),
  ('Allažmuiža', '07:45', 'g16'), ('Zemnieki', '07:48', None), ('Bulduri', '07:49', None),
  ('Cēskalni (pagr. uz Zaļais kalns)', '07:50', 'g18'), ('Zaļais kalns (mājas)', '07:55', 'g19'), ('Allažu pamatskola', '08:05', 'g20')]),
 ('Allaži', '2', 'Allažu pamatskola', '12345', '', '', [
  ('Spiģi', '07:16', None), ('Jaunintēni (uz lielā ceļa)', '07:23', None), ('Ancīši', '07:28', 't9226'), ('Bisenieki', '07:33', None),
  ('Pullēni', '07:39', 'g23'), ('Allažu bērnudārzs', '07:43', None), ('Allažu pamatskola', '07:45', 'g20')]),
 ('Allaži', '3', 'Allažu pamatskola', '12345', '', MIX, [
  ('Allažu pamatskola', '15:45', 'g20'), ('Tumšupe', '15:--', 'g11'), ('Robiņi', '15:--', 'g13'), ('Stirnas', '15:--', 'g14'),
  ('Nošpēdas', '15:--', 'g15'), ('Upmalas', '16:--', 'g12'), ('Allažmuiža', '16:--', 'g16'), ('Zaļais kalns (mājas)', '16:--', 'g19'),
  ('Inčukalns', '16:--', None), ('Spiģi', '16:--', None), ('Jaunintēni', '16:--', None)]),
 ('Allaži', 'More', 'Mores skola', '12345', '', 'Maršruts “Mores skola 1”.', [
  ('Meža mieri (Vangažu stacija)', '07:15', 'g29'), ('Inčukalns (Inčukalna stacija)', '07:30', 'g39'), ('Allažu skola', '07:45', 'g20'),
  ('Mālpils (Akmenes)', '08:00', None), ('More', '08:20', 't3420')]),

 ('Inčukalns', '1', 'Inčukalna pamatskola', '12345', '', '', [
  ('Gauja (Ūdens tornis)', '07:52', 'g26'), ('Vangažu vidusskola, Gaujas iela 2', '08:03', 'g32'), ('Vangažu stacija (V99)', '08:15', 'g29'),
  ('DUS Totāls (E77, uz Siguldu)', '08:22', 'g33'), ('Indrāni (pietura)', '08:25', 'g34'), ('Austrumi (māja)', '08:25', 'g35'),
  ('Gauja', '08:35', 'g26'), ('Sēnīte', '08:38', 'g27'), ('Inčukalna pamatskola', '08:45', 'g31')]),
 ('Inčukalns', '2', 'Inčukalna pamatskola', '12345', '', '', [
  ('Egļupe (pietura)', '07:55', 'g36'), ('Cēberes', '08:00', 'g37'), ('Inčukalna pamatskola', '08:05', 'g31'),
  ('Sēnīte (pie A3, savienojums ar Krimuldas vsk)', '08:12', 'g48'), ('Kārļzemnieki (V94, mājas)', '08:20', 'g38'),
  ('Kļavas', '08:30', 'g30'), ('Inčukalna pamatskola', '08:45', 'g31')]),
 ('Inčukalns', '4', 'Inčukalna pamatskola', '12345', '', '', [
  ('Inčukalna pamatskola', '14:40', 'g31'), ('Indrāni (pietura)', '14:45', 'g34'), ('Austrumi', '14:47', 'g35'), ('Gauja', '14:52', 'g26'),
  ('Sēnīte (pie A2 uz Rīgu)', '14:58', 'g27'), ('Sorbas', '15:00', 'g28'), ('Gaujas iela 2, Vangažu vidusskola', '15:05', 'g32'),
  ('Vangažu stacija', '15:15', 'g29'), ('DUS Totāls', '15:25', 'g33'), ('Gauja', '15:38', 'g26')]),
 ('Inčukalns', '4A', 'Inčukalna pamatskola', '12345', '', '', [
  ('Inčukalna pamatskola', '16:25', 'g31'), ('Indrāni (pietura)', '16:30', 'g34'), ('Austrumi (māja)', '16:32', 'g35'), ('Gauja', '16:37', 'g26'),
  ('Sēnīte (pie A2 uz Rīgu)', '16:45', 'g27'), ('Sorbas', '16:46', 'g28'), ('Vangaži (tikai izkāpšana)', '16:52', 't8080'),
  ('Vangažu stacija (V99)', '16:59', 'g29'), ('DUS Totāls', '17:09', 'g33')]),
 ('Inčukalns', '5', 'Inčukalna pamatskola', '12345', '', '', [
  ('Inčukalna pamatskola', '14:40', 'g31'), ('Egļupe (pietura)', '14:50', 'g36'), ('Inčukalna pamatskola', '15:00', 'g31'),
  ('Kārļzemnieki (V94, mājas)', '15:--', 'g38'), ('Kļavas', '15:--', 'g30'), ('Inčukalna pamatskola', '15:--', 'g31')]),
 ('Inčukalns', '5A', 'Inčukalna pamatskola', '12345', '', '', [
  ('Inčukalna pamatskola', '16:25', 'g31'), ('Egļupe (pietura)', '16:35', 'g36'), ('Inčukalna pamatskola', '16:45', 'g31'),
  ('Kārļzemnieki (V94, mājas)', '16:--', 'g38'), ('Kļavas', '16:--', 'g30')]),

 ('Lēdurga', '1', 'Lēdurgas skola', '12345', '', 'Kursē katru skolas dienu.', [
  ('Dreimaņi', '06:50', None), ('Brūžlejas', '07:00', 'g84'), ('Eikaži (V80)', '07:05', 'g86'), ('Inciems (pie veikala)', '07:15', 'g85'),
  ('Kronīši', '07:20', 'g88'), ('Mežapiņi', '07:25', None), ('Lēdurgas skola', '07:35', 'g87'), ('Induļi (mājas)', '07:45', 'g90'),
  ('Centības', '', None), ('Pļavnieki', '', None), ('Grinduļi (mājas, V129)', '07:55', 'g89'), ('Lode (pietura V150)', '08:00', 'g73'),
  ('Ķivkas', '', None), ('Vanagi (pietura, V81)', '08:05', 'g72'), ('Vecurči (māja)', '08:17', 'g92'), ('Kārkliņi (māja)', '08:19', 'g91'),
  ('Lēdurgas skola', '08:25', 'g87'), ('Lēdurgas bērnudārzs (V129)', '08:30', 'g71')]),
 ('Lēdurga', '2', 'Lēdurgas skola', '1234', 'Pr–Ce', '', [
  ('Lēdurgas skola', '15:20', 'g87'), ('Mežapiņi', '15:--', None), ('Kronīši', '15:--', 'g88'), ('Turaidas skola', '15:--', 'g57'),
  ('Dreiliņi', '15:--', None), ('Inciems (pie veikala)', '15:--', 'g85'), ('Eikaži (V80)', '15:--', 'g86'), ('Brūžlejas', '15:--', 'g84'),
  ('Lēdurgas bērnudārzs (V129)', '15:--', 'g71')]),
 ('Lēdurga', '2A', 'Lēdurgas skola', '1234', 'Pr–Ce', '', [
  ('Lēdurgas skola', '16:13', 'g87'), ('Vecurči (māja)', '16:--', 'g92'), ('Kārkliņi (māja)', '16:--', 'g91'), ('Vanagi (pietura, V81)', '16:--', 'g72'),
  ('Lode (pietura V150)', '16:--', 'g73'), ('Grinduļi (mājas, V129)', '16:--', 'g89'), ('Induļi (mājas)', '16:--', 'g90')]),
 ('Lēdurga', '2 (agrais)', 'Lēdurgas skola', '12345', '', 'PDF šim reisam dienas nav norādītas.', [
  ('Lēdurgas skola', '14:20', 'g87'), ('Mežapiņi', '14:--', None), ('Kronīši', '14:--', 'g88'), ('Turaidas skola', '14:--', 'g57'),
  ('Dreiliņi', '14:--', None), ('Inciems (pie veikala)', '14:--', 'g85'), ('Eikaži (V80)', '14:--', 'g86'), ('Brūžlejas', '14:--', 'g84'),
  ('Lēdurgas bērnudārzs (V129)', '14:--', 'g71')]),
 ('Lēdurga', '2A (agrais)', 'Lēdurgas skola', '12345', '', 'PDF šim reisam dienas nav norādītas.', [
  ('Lēdurgas skola', '15:13', 'g87'), ('Vecurči (māja)', '15:--', 'g92'), ('Kārkliņi (māja)', '15:--', 'g91'), ('Vanagi (pietura, V81)', '15:--', 'g72'),
  ('Lode (pietura V150)', '15:--', 'g73'), ('Grinduļi (mājas, V129)', '15:--', 'g89'), ('Induļi (mājas)', '15:--', 'g90')]),
 ('Lēdurga', 'MMS', 'Krimuldas Mūzikas un mākslas skola', '4', 'Ceturtdienās', 'Kursē tikai ceturtdienās.', [
  ('Krimuldas Mūzikas un mākslas skola', '18:20', None), ('Biriņi (P9)', '18:--', 'g79'), ('Vidriži (V128)', '18:--', 'g68'), ('Lēdurga (V128)', '18:--', 't5471')]),

 ('Krimulda', '1', 'Krimuldas vidusskola', '12345', '', '', [
  ('Ģīmji', '07:33', 'g40'), ('Atslēdznieki', '07:37', None), ('Eikaži', '07:42', 'g42'), ('Zutiņi', '07:44', 'g43'), ('Graši', '07:47', 'g44'),
  ('Kālītes', '07:49', 'g45'), ('Līves pietura', '07:50', 'g46'), ('Krimuldas vidusskola', '07:58', 'g47')]),
 ('Krimulda', '1A', 'Krimuldas vidusskola', '12345', '', 'Turpinājums pēc Nr.1 reisa.', [
  ('Zemgaļi', '08:08', None), ('Sējas veikals', '08:11', 'g76'), ('Sējas skola', '08:18', 'g54'), ('Brieždzirnavas', '08:20', 'g52'),
  ('Tiltiņš', '08:21', 'g51'), ('Marijas', '08:22', None), ('Zemitāni', '08:25', 'g50'), ('Krimuldas vidusskola', '08:30', 'g47')]),
 ('Krimulda', '2', 'Krimuldas vidusskola', '12345', '', '', [
  ('Inciems', '07:20', 'g56'), ('Turaidas skola', '07:23', 'g57'), ('Turaidas kapi', '07:25', 'g58'), ('Turaida', '07:26', 't9021'),
  ('Krimuldas sanatorija', '07:32', 'g59'), ('Putniņi', '07:37', 'g60'), ('Viesturi', '07:39', 'g61'), ('Sniķeru kapi', '07:41', 'g62'),
  ('Krimuldas vidusskola', '07:45', 'g47')]),
 ('Krimulda', '2A', 'Krimuldas vidusskola', '12345', '', 'Turpinājums pēc Nr.2 reisa.', [
  ('Vīganti', '08:00', None), ('Murjāņi sporta skola', '08:02', 'g63'), ('Loja', '08:08', 'g64'), ('Kuncīši', '08:08', 'g65'),
  ('Sunīši', '08:15', 'g66'), ('Kapūnas', '08:15', None), ('Krimuldas vidusskola', '08:35', 'g47')]),
 ('Krimulda', '3', 'Krimuldas vidusskola', '12345', '', '', [
  ('Skultes', '07:00', 'g67'), ('Ratnieki (P9)', '07:03', 'g69'), ('Vidriži / Gravas', '07:10', None), ('Vidriži', '07:15', 'g68'),
  ('Lēdurgas bērnudārzs (V129)', '07:25', 'g71'), ('Vanagi (V81)', '07:33', 'g72'), ('Lode (V150)', '07:40', 'g73'),
  ('Skujenieki (V80 un V129 krustojums)', '07:45', None), ('Krimuldas vidusskola', '08:00', 'g47'), ('Dūmlogi', '08:05', 'g75'),
  ('Ķemeri (māja)', '08:10', 'g77'), ('Pabaži', '08:15', 'g78'), ('Bīriņi (P9)', '08:25', 'g79'), ('Lēdurgas pagrieziens', '08:30', 'g80'),
  ('Krimuldas vidusskola', '08:35', 'g47')]),
 ('Krimulda', '4', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '16:40', 'g47'), ('Brieždzirnavas', '16:--', 'g52'), ('Tiltiņš', '16:--', 'g51'), ('Marijas', '16:--', None),
  ('Zvaigznītes', '16:--', None), ('Sēja (pie veikala)', '16:--', 'g76'), ('Ķemeri', '16:--', 'g77'), ('Grīvas 2', '16:--', None), ('Pabaži', '16:--', 'g78')]),
 ('Krimulda', '5', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '15:15', 'g47'), ('Putniņi', '15:--', 'g60'), ('Krimulda (Sanatorija)', '15:--', 'g59'), ('Bušeļi', '15:--', None),
  ('Stenderi', '15:--', None), ('Kālītes (droša A3 šķērsošana)', '15:--', 'g45'), ('Zutiņi (vecā Valmieras šoseja)', '15:--', 'g43'),
  ('Eikaži (V80)', '15:--', 'g86'), ('Atslēdznieki', '15:--', None), ('Ģīmji', '15:--', 'g40'), ('Inciems (veikals)', '15:--', 'g85'),
  ('Turaidas skola', '15:--', 'g57'), ('Turaida (P7)', '15:--', 't9021')]),
 ('Krimulda', '5A', 'Krimuldas vidusskola', '12345', '', 'Sunīši - ja nepieciešams.', [
  ('Krimuldas vidusskola', '16:20', 'g47'), ('Sunīši (ja nepieciešams)', '16:--', 'g66'), ('Loja (pietura, V79)', '16:--', 'g64'),
  ('Kuncīši', '16:--', 'g65'), ('Murjāņu sporta ģimnāzija (pietura)', '16:--', 'g63'), ('Sēnīte (E264, aplis)', '16:--', 'g27'), ('Inčukalns (P10)', '16:--', None)]),
 ('Krimulda', '5B', 'Krimuldas vidusskola', '12345', '', 'Kālītēs šoferis nodrošina bērnu drošu A3 šosejas šķērsošanu.', [
  ('Krimuldas vidusskola', '17:00', 'g47'), ('Putniņi', '17:--', 'g60'), ('Krimulda (Sanatorija)', '17:--', 'g59'), ('Bušeļi', '17:--', None),
  ('Stenderi', '17:--', None), ('Kālītes', '17:--', 'g45'), ('Graši', '17:--', 'g44'), ('Zutiņi (vecā Valmieras šoseja)', '17:--', 'g43'),
  ('Eikaži (V80)', '17:--', 'g86'), ('Sūbri (mājas, V80)', '17:--', 'g41'), ('Inciems pa veco šoseju', '17:--', 'g85'), ('Turaidas skola (P7)', '17:--', 'g57')]),
 ('Krimulda', '6', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '15:30', 'g47'), ('Ziemeļu kapi (P6)', '15:--', 'g81'), ('Dūmlogi (P6)', '15:--', 'g75'), ('Sēja (pie veikala, P6)', '15:--', 'g76'),
  ('Sējas skola', '15:--', 'g54'), ('Brieždzirnavas', '15:--', 'g52')]),
 ('Krimulda', '6A', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '15:15', 'g47'), ('Sunīši (veikals, V92)', '15:20', 'g66'), ('Kapūnas', '15:22', None)]),
 ('Krimulda', '6B', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '16:10', 'g47'), ('Lēdurgas pagrieziens', '16:--', 'g80'), ('Bīriņi (P9)', '16:--', 'g79'), ('Pabaži', '16:--', 'g78'),
  ('Grīvas 2', '16:--', None), ('Ķemeri', '16:--', 'g77')]),
 ('Krimulda', '6C', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '16:40', 'g47'), ('Bīriņi (P9)', '16:--', 'g79'), ('Bīriņu - Eikažu krustojums', '16:--', 'g82'), ('Lode (V150)', '16:--', 'g73'),
  ('Vanagi (V81)', '16:--', 'g72'), ('Lēdurgas bērnudārzs (V129)', '16:--', 'g71'), ('Rentes (V128)', '16:--', 'g83'), ('Vidriži', '17:--', 'g68'),
  ('Ratnieki (P9)', '17:--', 'g69'), ('Skultes', '17:--', 'g67')]),
 ('Krimulda', '7', 'Krimuldas vidusskola', '12345', '', '', [
  ('Krimuldas vidusskola', '16:00', 'g47'), ('Līves', '16:--', 'g46'), ('Kālītes', '16:--', 'g45'), ('Mežvidi', '16:--', None)]),
 ('Krimulda', '8', 'Krimuldas vidusskola', '12345', '', '', [
  ('Inčukalna pamatskola', '08:15', 'g31'), ('Sēnīte', '08:20', 'g27'), ('Krimuldas vidusskola', '08:30', 'g47')]),
 ('Krimulda', '9', 'Inčukalna pamatskola', '12345', '', '', [
  ('Krimuldas Tautas nams', '14:25', None), ('Inčukalna pamatskola', '14:--', 'g31')]),

 ('Mālpils', '1', 'Mālpils vidusskola', '12345', '', '', [
  ('Mednieki (pagr. uz SIA VILSA)', '06:44', 'g99'), ('Krūmiņi', '07:00', 'g97'), ('Allažu pagrieziens', '07:02', 'g98'), ('Kurlēni (mājas)', '07:04', None),
  ('Bukas (V71)', '07:07', 'g96'), ('Sveķi (mājas)', '07:11', 'g93'), ('Pilskalni', '07:15', 'g94'), ('Eglāji (mājas, V62)', '07:21', 'g103'),
  ('Vēveri (mājas)', '07:24', 'g104'), ('Cīrulīši (Vite)', '07:34', 'g101'), ('Mālpils vidusskola', '07:44', 'g100')]),
 ('Mālpils', '1A', 'Mālpils vidusskola', '12345', '', 'PDF Admiņu dīķa laiks (08:20) ir pirms iepriekšējās pieturas - pārbaudiet ar skolu.', [
  ('Mālpils vidusskola', '07:44', 'g100'), ('Kalnasmilgas (mājas)', '07:52', 'g105'), ('Smilšu iela 16 / Baložu māja', '07:54', 'g106'),
  ('Salzemnieki (mājas)', '07:58', 'g107'), ('Bukas ceļgals', '08:05', 'g108'), ('Raspodiņi (mājas)', '08:07', 'g109'),
  ('Salas Rudiņi (mājas)', '08:10', 'g110'), ('Jaunbebri (mājas)', '08:13', 'g111'), ('Mergupītes krustojums', '08:15', 'g112'),
  ('Strazdi (V72, mājas)', '08:18', 'g113'), ('Mālpils vidusskola', '08:25', 'g100'), ('Admiņu dīķis', '08:20', None), ('PII “Mālēpīte”', '08:33', None)]),
 ('Mālpils', '2', 'Mālpils vidusskola', '12345', '', '', [
  ('Mālpils (akmens)', '07:00', None), ('Vildēni', '07:18', None), ('Cekuļi', '07:20', 'g114'), ('Karde', '07:29', 'g115'),
  ('Sidgundas stacija', '07:35', 'g116'), ('Dzilnas (mālu krogs)', '07:38', None), ('Imantas (mājas)', '07:40', 'g117'),
  ('Piereni (mājas)', '07:42', 'g118'), ('Miedriķi (mājas)', '07:43', 'g119'), ('Bandavas', '07:44', None),
  ('Pagr. uz Dravnieki S māju', '07:47', 'g120'), ('Silzemnieki', '07:59', None), ('Sidgunda', '08:03', 'g121'), ('Ausekļi', '08:04', None),
  ('Nīča (Upmalas)', '08:10', 'g122'), ('Slimnīca', '08:14', 'g125'), ('Mālpils vidusskola', '08:20', 'g100'), ('PII “Mālēpīte”', '08:25', None)]),
 ('Mālpils', '3', 'Mālpils vidusskola', '12345', '', '', [
  ('PII Mālēpīte', '15:40', None), ('Mālpils vidusskola', '15:45', 'g100'), ('Mergupītes krustojums', '15:50', 'g112'),
  ('Jaunbebri (mājas)', '15:52', 'g111'), ('Salas Rudiņi (mājas)', '15:55', 'g110'), ('Raspodiņi (mājas)', '15:58', 'g109'),
  ('Bukas ceļgals', '16:00', 'g108'), ('Salzemnieki (mājas)', '16:07', 'g107'), ('Krūmiņi', '16:12', 'g97'),
  ('Mednieki (pietura)', '16:22', 'g99'), ('Mālpils vidusskola', '16:40', 'g100')]),
 ('Mālpils', '3A', 'Mālpils vidusskola', '12345', '', 'Smiltnieki - tikai sazvanot šoferi vai Transporta nodaļu.', [
  ('Mālpils vidusskola', '16:40', 'g100'), ('Cīrulīši (Vite)', '16:49', 'g101'), ('Mežgravas', '16:54', None),
  ('Smiltnieki (pēc pieprasījuma)', '17:01', 'g123'), ('Vēveri (mājas)', '17:06', 'g104'), ('Eglāji', '17:09', 'g103'),
  ('Pilskalni', '17:15', 'g94'), ('Sveķi (mājas)', '17:19', 'g93'), ('Zvirgzdi (V59)', '17:24', 'g124')]),
 ('Mālpils', '3B', 'Mālpils vidusskola', '234', 'Ot, Tr, Ce', 'Kursē otrdienās, trešdienās un ceturtdienās.', [
  ('Mālpils Kultūras centrs', '18:10', None), ('Mālpils vidusskola', '18:15', 'g100'), ('Upmalas (P8)', '', None), ('Sidgunda (P8)', '', 'g121'),
  ('Karde (māja)', '', 'g115'), ('Vite (V73)', '', 'g101'), ('Kniediņi (māja)', '', None), ('Bukas (V71)', '', 'g96'), ('Allažu pagrieziens', '', 'g98')]),
 ('Mālpils', '4', 'Mālpils vidusskola', '12345', '', '', [
  ('Mālpils vidusskola', '16:00', 'g100'), ('Slimnīca', '16:--', 'g125'), ('Nīča (Upmalas)', '16:--', 'g122'), ('Ausekļi', '16:--', None),
  ('Sidgunda', '16:--', 'g121'), ('Dzilnas (mālu krogs)', '16:--', None), ('Cekuļi', '16:--', 'g114'), ('Vildēni', '16:--', None),
  ('Sidgundas stacija', '16:--', 'g116'), ('Karde', '16:--', 'g115'), ('Imantas (mājas)', '16:--', 'g117'), ('Piereni (mājas)', '16:--', 'g118'),
  ('Miedriķi (mājas)', '16:--', 'g119'), ('Bandavas', '16:--', None), ('Pagr. uz Dravnieki S māju', '17:--', 'g120'), ('Silzemnieki', '17:--', None)]),
]

out = []
for area, nr, school, mask, lbl, note, stops in R:
    names = [s[0] for s in stops]
    times = [s[1] or None for s in stops]
    coords = [geo[s[2]] if s[2] else None for s in stops]
    exact = [t for t in times if t and '-' not in t]
    am = exact[0] < '12:00'
    first, last = names[0], names[-1]
    title = first + ' → ' + last if first != last else first + ' (loks)'
    partial = any(t is None or '-' in t for t in times)
    base = ('Rīta reiss uz skolu.' if am else 'Pēcpusdienas reiss.') + (' ' + note if note else '')
    if partial and MIX not in base: base += ' Daļa laiku avotā nav norādīti vai ir aptuveni.'
    out.append({'id': 'S-' + area + '-' + nr, 'num': nr, 'name': title, 'area': area, 'school': school, 'cat': 'school', 'kind': 'school',
                'pdf': PDF[area], 'src': 'sigulda.lv PDF 2026./27.', 'note': base,
                'dirs': [{'name': title, 'stops': names, 'coords': coords,
                          'trips': [{'d': 'S', 'm': mask, 'lbl': lbl or 'Pr–Pk', 't': times, 'p': partial}]}]})

geo_school = json.load(open(B + 'school.json', encoding='utf-8'))
krim = []
for r in krim:
    r['src'] = 'geo.sigulda.lv'
    for t in r['dirs'][0]['trips']: t.setdefault('m', '12345')
order = ['Allaži', 'Inčukalns', 'Krimulda', 'Lēdurga', 'Mālpils']
allr = out + krim
allr.sort(key=lambda r: order.index(r['area']))
json.dump(allr, open(B + 'school_final.json', 'w', encoding='utf-8'), ensure_ascii=False)
from collections import Counter
print(len(allr), Counter(r['area'] for r in allr))
print('bez koordinātām:', sum(1 for r in out for c in r['dirs'][0]['coords'] if c is None), 'no', sum(len(r['dirs'][0]['coords']) for r in out))
